<?php

namespace App\Portals\Uppay;

use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class ProductCatalog
{
    private readonly Connection $db;

    public function __construct(private readonly ProductAnalysisStore $store)
    {
        $this->db = $store->db();
    }

    private function change(?int $id, int $user, string $action, array $payload): int
    {
        return $this->db->table('uppay_product_changes')->insertGetId([
            'product_id' => $id, 'actor_id' => $user, 'action' => $action,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
        ]);
    }

    private function check(bool $valid, string $error = 'changed'): void
    {
        if (!$valid) {
            throw ValidationException::withMessages(['catalog' => __('uppay_catalog.'.$error)]);
        }
    }

    public function saveTag(?int $id, string $name, int $user): void
    {
        $this->db->transaction(function () use ($id, $name, $user) {
            $tags = $this->db->table('uppay_product_tags');
            $original = $id ? (clone $tags)->where('id', $id)->lockForUpdate()->first() : null;
            $this->check(!$id || $original !== null);
            if ($original?->name === $name) {
                return;
            }
            $this->check(!(clone $tags)->where('name', $name)->when($id, fn ($q) => $q->where('id', '<>', $id))->exists(), 'duplicate_tag');
            if ($id) {
                $tags->where('id', $id)->update(['name' => $name]);
            } else {
                $id = $tags->insertGetId(['name' => $name]);
            }
            $this->change(null, $user, 'tag', ['id' => $id, 'before' => $original?->name, 'after' => $name]);
            $this->store->invalidate();
        }, 3);
    }

    private function tagsFor(array $names, int $user): Collection
    {
        $requested = array_unique(array_filter($names, fn ($name) => $name !== ''));
        if (!$requested) {
            return collect();
        }
        $table = $this->db->table('uppay_product_tags');
        $existing = (clone $table)->orderBy('id')->lockForUpdate()->pluck('id', 'name');
        $normalized = $existing->mapWithKeys(fn ($id, $name) => [mb_strtolower((string) $name) => $id]);
        $new = [];
        foreach ($requested as $name) {
            $key = mb_strtolower($name);
            if (!$normalized->has($key)) {
                $new[$key] ??= ['name' => $name];
            }
        }
        foreach (array_chunk($new, 500) as $chunk) {
            $table->insertOrIgnore($chunk);
            $created = (clone $table)->whereIn('name', array_column($chunk, 'name'))->pluck('id', 'name');
            $logs = [];
            foreach ($created as $name => $id) {
                $normalized->put(mb_strtolower((string) $name), $id);
                $logs[] = [
                    'product_id' => null, 'actor_id' => $user, 'action' => 'tag',
                    'payload' => json_encode(['id' => $id, 'after' => $name], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ];
            }
            $this->db->table('uppay_product_changes')->insert($logs);
        }
        $tags = collect();
        foreach ($requested as $name) {
            $id = $normalized->get(mb_strtolower($name));
            $this->check($id !== null, 'duplicate_tag');
            $tags->put($name, $id);
        }

        return $tags;
    }

    private function lockRoots(array $ids): Collection
    {
        $roots = $this->db->table('uppay_products')->whereIntegerInRaw('id', $ids)
            ->whereNull('merged_into')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $this->check($roots->count() === count($ids));

        return $roots;
    }

    public function assign(array $names, int $user, array $expected = []): int
    {
        return $this->db->transaction(function () use ($names, $user, $expected) {
            $roots = $this->lockRoots(array_keys($names));
            $tags = $this->tagsFor($names, $user);
            $updates = [];
            $logs = [];
            foreach ($roots as $id => $product) {
                $this->check(!$expected || $expected[$id] === (int) $product->revision);
                $tag = $tags->get($names[$id]);
                if ($product->tag_id === $tag) {
                    continue;
                }
                $updates[$tag ?? 0][] = $id;
                $logs[] = [
                    'product_id' => $id, 'actor_id' => $user, 'action' => 'assign',
                    'payload' => json_encode(['before' => $product->tag_id, 'after' => $tag, 'name' => $names[$id]], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ];
            }
            foreach ($updates as $tag => $ids) {
                $this->db->table('uppay_products')->whereIntegerInRaw('id', $ids)
                    ->update(['tag_id' => $tag ?: null, 'revision' => $this->db->raw('revision + 1')]);
            }
            foreach (array_chunk($logs, 150) as $chunk) {
                $this->db->table('uppay_product_changes')->insert($chunk);
            }
            if ($logs) {
                $this->store->invalidate();
            }

            return count($logs);
        }, 3);
    }

    public function preview(array $ids): array
    {
        $rows = $this->store->selected($ids)->sortByDesc('order_count');
        $this->check($rows->count() === count($ids));
        $totals = $this->store->combined($ids);
        $version = hash('sha256', json_encode($rows->sortKeys()->values(), JSON_THROW_ON_ERROR));

        return compact('rows', 'totals', 'version');
    }

    public function merge(array $data, int $user): void
    {
        $this->db->transaction(function () use ($data, $user) {
            $ids = array_map('intval', $data['ids']);
            $main = (int) $data['main'];
            $image = (int) $data['image'];
            $this->check(in_array($main, $ids, true) && in_array($image, $ids, true));
            $roots = $this->lockRoots($ids);
            $preview = $this->preview($ids);
            $this->check(hash_equals($preview['version'], $data['version']));
            $name = $data['tag_name'] ?? '';
            $this->check(trim($name) !== '' || $roots->whereNotNull('tag_id')->isEmpty(), 'choose_tag');
            $tag = $this->tagsFor([$name], $user)->get($name);
            $members = $this->db->table('uppay_products')->whereIn('merged_into', $ids)
                ->orderBy('id')->lockForUpdate()->pluck('merged_into', 'id');
            // Flatten the read path while retaining the previous tree for undo.
            $snapshot = [
                'main' => $main, 'ids' => $ids, 'members' => $members,
                'previous' => (array) $roots[$main], 'name' => $name, 'title' => $data['title'],
            ];
            $event = $this->change($main, $user, 'merge', $snapshot);
            $others = array_diff($ids, [$main]);
            $this->db->table('uppay_products')->whereIn('id', $others)->orWhereIn('merged_into', $others)
                ->update(['merged_into' => $main, 'revision' => $this->db->raw('revision + 1')]);
            $this->db->table('uppay_products')->where('id', $main)->update([
                'title' => $data['title'], 'image_url' => $preview['rows'][$image]->image_url,
                'tag_id' => $tag, 'last_merge_id' => $event, 'revision' => $this->db->raw('revision + 1'),
            ]);
            $this->store->invalidate();
        }, 3);
    }

    public function undo(int $id, int $event, int $revision, int $user): void
    {
        $this->db->transaction(function () use ($id, $event, $revision, $user) {
            $root = $this->lockRoots([$id])[$id];
            $this->check((int) $root->last_merge_id === $event && (int) $root->revision === $revision);
            $data = $this->db->table('uppay_product_changes')->where('id', $event)
                ->where('product_id', $id)->where('action', 'merge')->value('payload');
            $this->check($data !== null);
            $snapshot = json_decode($data, true, flags: JSON_THROW_ON_ERROR);
            $previous = array_intersect_key($snapshot['previous'], array_flip(['tag_id', 'title', 'image_url', 'last_merge_id']));
            $revisionUpdate = ['revision' => $this->db->raw('revision + 1')];
            $this->db->table('uppay_products')->where('id', $id)->update($previous + $revisionUpdate);
            $this->db->table('uppay_products')->whereIn('id', $snapshot['ids'])->where('merged_into', $id)
                ->update(['merged_into' => null] + $revisionUpdate);
            foreach (collect($snapshot['members'])->groupBy(fn ($parent) => $parent, preserveKeys: true) as $parent => $children) {
                $this->db->table('uppay_products')->whereIntegerInRaw('id', $children->keys()->all())
                    ->update(['merged_into' => $parent] + $revisionUpdate);
            }
            $this->change($id, $user, 'undo', ['ids' => $snapshot['ids'], 'event' => $event]);
            $this->store->invalidate();
        }, 3);
    }
}
