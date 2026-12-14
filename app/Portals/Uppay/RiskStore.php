<?php

namespace App\Portals\Uppay;

use App\Models\AdminUser;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class RiskStore
{
    public const PERIODS = [10, 20, 30, 60, 90];
    public const GRANT_COLUMNS = ['regions' => 'region_ids', 'teams' => 'team_ids', 'projects' => 'project_ids', 'domains' => 'domain_ids'];

    public static function grantScopes(?object $grant): array
    {
        return array_map(fn ($column) => json_decode($grant->{$column} ?? '[]', true, flags: JSON_THROW_ON_ERROR), self::GRANT_COLUMNS);
    }

    public function database(): Connection
    {
        return DB::connection(config('admin.database.connection') ?: config('database.default'));
    }

    public function batches(): Builder
    {
        return $this->database()->table('uppay_risk_batches');
    }

    public function displaySnapshots(): Builder
    {
        return $this->database()->table('uppay_risk_display_snapshots');
    }

    public function publishDisplay(int $period, string $revision, array $accounts): string
    {
        $checkId = $accounts[0]['check']['id'] ?? null;
        $query = $this->displaySnapshots()->where('period', $period);
        $current = (clone $query)->first();
        if ($current->revision === $revision) return 'duplicate';
        if ($current->check_id > $checkId) return 'superseded';

        $this->registerDisplayCatalogues($accounts);
        $json = json_encode($accounts, JSON_THROW_ON_ERROR);

        return $this->database()->transaction(function () use ($query, $period, $revision, $accounts, $json, $checkId): string {
            $current = (clone $query)->lockForUpdate()->first();
            if ($current->revision === $revision) return 'duplicate';
            if ($current->check_id > $checkId) return 'superseded';
            if (! app(RiskRemediation::class)->recordPublication($period, $revision, $accounts, currentChannelOnly: true)) return 'duplicate';

            $query->update(['check_id' => $checkId, 'revision' => $revision, 'accounts' => $json]);

            return 'published';
        }, 3);
    }

    private function registerDisplayCatalogues(array $accounts): void
    {
        $catalogues = ['project' => [], 'domain' => [], 'region' => [], 'team' => []];
        foreach ($accounts as $account) {
            foreach ($account['check']['rows'] ?? [] as $row) {
                $catalogues['project'][$row['project']] = true;
                if ($row['dimension'] === 'domain') $catalogues['domain'][$row['domain']] = true;
                foreach ($row['links'] as $link) {
                    foreach (['domain', 'region', 'team'] as $field) {
                        if (filled($link[$field] ?? null)) $catalogues[$field][$link[$field]] = true;
                    }
                }
            }
        }

        $this->publishRegions(array_map('strval', array_diff(array_keys($catalogues['region']), $this->regions()->where('is_verified', true)->pluck('label')->all())));
        $this->publishTeams(array_map('strval', array_diff(array_keys($catalogues['team']), $this->teams()->where('is_verified', true)->pluck('label')->all())));
        foreach (['project' => 'projects', 'domain' => 'domains'] as $field => $type) {
            $table = $this->database()->table('uppay_risk_'.$type);
            foreach (array_chunk(array_map('strval', array_keys($catalogues[$field])), 500) as $labels) {
                $missing = array_diff($labels, (clone $table)->whereIn('label', $labels)->pluck('label')->all());
                if ($missing !== []) $this->registerLabels($type, $missing);
            }
        }
    }

    public function grants(): Builder
    {
        return $this->database()->table('uppay_risk_grants');
    }

    public function regions(): Builder
    {
        return $this->database()->table('uppay_risk_regions');
    }

    public function teams(): Builder
    {
        return $this->database()->table('uppay_risk_teams');
    }

    public function dataScopeFor(AdminUser $user): array
    {
        return self::grantScopes($this->grants()->where('user_id', $user->getKey())->first());
    }

    public function visibleAlerts(AdminUser $user, int $period, ?array $grant = null): Builder
    {
        $query = $this->database()->table('uppay_risk_alerts as alerts')
            ->leftJoin('uppay_risk_regions as regions', fn ($join) => $join
                ->on('regions.id', '=', 'alerts.region_id')->where('regions.is_verified', true))
            ->leftJoin('uppay_risk_teams as teams', fn ($join) => $join
                ->on('teams.id', '=', 'alerts.team_scope_id')->where('teams.is_verified', true))
            ->select('alerts.*', 'regions.label as region_label', 'teams.label as team_name')
            ->where('alerts.period', $period);
        if ($user->isAdministrator()) return $query;

        $grant ??= $this->dataScopeFor($user);
        if (! array_filter($grant)) return $query->whereRaw('1 = 0');
        if ($grant['regions'] !== []) $query->whereIn('regions.id', $grant['regions']);
        if ($grant['teams'] !== []) $query->whereIn('teams.id', $grant['teams']);
        if ($grant['projects'] !== []) {
            $query->whereIn('alerts.project', $this->database()->table('uppay_risk_projects')
                ->select('label')->whereIn('id', $grant['projects']));
        }
        if ($grant['domains'] !== []) {
            $allowedDomains = $this->database()->table('uppay_risk_domains')->select('label')->whereIn('id', $grant['domains']);
            $members = $this->database()->table('uppay_risk_alert_domains')->selectRaw('1')->whereColumn('alert_id', 'alerts.id');
            $query->where(fn (Builder $scope) => $scope
                ->where(fn (Builder $direct) => $direct->where('alerts.dimension', 'domain')
                    ->whereIn('alerts.domain', $allowedDomains))
                ->orWhere(fn (Builder $aggregate) => $aggregate->where('alerts.dimension', '<>', 'domain')
                    ->whereExists(clone $members)
                    ->whereNotExists($members->whereNotIn('domain_id', $grant['domains']))));
        }

        return $query;
    }

    public function publish(int $period, array $payload): string
    {
        $db = $this->database();
        $digest = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
        return $db->transaction(function () use ($db, $period, $payload, $digest): string {
            $batch = $this->batches()->where('period', $period)->lockForUpdate()->first();
            $sourceId = (int) $payload['source_id'];
            if ($sourceId < $batch->source_id) return 'superseded';
            if ($sourceId === (int) $batch->source_id) {
                return hash_equals($batch->payload_hash, $digest) ? 'duplicate' : 'conflict';
            }

            $now = now();
            $regions = $this->publishRegions($payload['regions']);
            $teams = $this->publishTeams($payload['teams']);
            $this->registerLabels('projects', [...($payload['projects'] ?? []), ...array_column($payload['alerts'], 'project')]);
            $domainLabels = $payload['domains'] ?? [];
            foreach ($payload['alerts'] as $alert) {
                array_push($domainLabels, ...$alert['domains']);
                if ($alert['dimension'] === 'domain') $domainLabels[] = $alert['domain'];
            }
            $domainIds = $this->registerLabels('domains', $domainLabels);

            $table = $db->table('uppay_risk_alerts');
            (clone $table)->where('period', $period)->delete();
            foreach (array_chunk($payload['alerts'], 200) as $alerts) {
                $rows = [];
                $links = [];
                foreach ($alerts as $alert) {
                    $row = [
                        'period' => $period, 'region_id' => $regions[$alert['region']] ?? null,
                        'team_label' => $alert['team'],
                        'team_scope_id' => $teams[$alert['team']] ?? null,
                        'domains' => json_encode($alert['domains'], JSON_THROW_ON_ERROR),
                    ] + array_intersect_key($alert, array_flip([
                        'dimension', 'domain', 'owner', 'project', 'currency', 'account', 'status', 'orders', 'settled', 'ratio',
                        'yellow_line', 'red_line', 'peers', 'median', 'trimmed_mean',
                    ]));
                    if ($alert['dimension'] === 'domain' || $alert['domains'] === [] || in_array('', $alert['domains'], true)) {
                        $rows[] = $row;
                        continue;
                    }

                    $alertId = $table->insertGetId($row);
                    foreach (array_unique($alert['domains']) as $domain) {
                        $links[] = ['alert_id' => $alertId, 'domain_id' => $domainIds[$domain]];
                    }
                }
                $table->insert($rows);
                foreach (array_chunk($links, 500) as $chunk) {
                    $db->table('uppay_risk_alert_domains')->insert($chunk);
                }
            }
            $this->batches()->where('period', $period)->update([
                'source_id' => $sourceId, 'payload_hash' => $digest, 'orders_from' => $payload['orders_from'],
                'orders_to' => $payload['orders_to'], 'received_at' => $now,
                'check_id' => $payload['check_id'] ?? null, 'checked_at' => $payload['checked_at'] ?? null,
            ]);

            return 'published';
        }, 3);
    }

    private function registerLabels(string $type, array $labels): array
    {
        $labels = array_unique(array_filter($labels, fn ($label) => $label !== ''));
        sort($labels, SORT_STRING);
        $table = $this->database()->table('uppay_risk_'.$type);
        $ids = [];
        foreach (array_chunk($labels, 500) as $chunk) {
            $table->insertOrIgnore(array_map(fn ($label) => ['label' => $label], $chunk));
            $ids += (clone $table)->whereIn('label', $chunk)->pluck('id', 'label')->all();
        }

        return $ids;
    }

    private function publishRegions(array $labels): array
    {
        if ($labels === []) return [];
        $labels = array_values(array_unique($labels));
        sort($labels, SORT_STRING);
        $this->regions()->upsert(array_map(fn ($label) => ['label' => $label, 'is_verified' => true], $labels),
            ['label'], ['is_verified']);

        return $this->regions()->whereIn('label', $labels)->pluck('id', 'label')->all();
    }

    private function publishTeams(array $labels): array
    {
        if ($labels === []) return [];
        $labels = array_values(array_unique($labels));
        sort($labels, SORT_STRING);
        $keys = array_map(fn ($label) => 'group:'.hash('sha256', $label), $labels);
        $rows = array_map(fn ($key, $label) => ['scope_key' => $key, 'label' => $label, 'is_verified' => true], $keys, $labels);
        $this->teams()->upsert($rows, ['scope_key'], ['is_verified']);
        $ids = $this->teams()->whereIn('scope_key', $keys)->pluck('id', 'scope_key');

        return array_combine($labels, array_map(fn ($key) => $ids[$key], $keys));
    }
}
