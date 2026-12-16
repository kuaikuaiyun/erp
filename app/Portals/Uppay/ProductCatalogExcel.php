<?php

namespace App\Portals\Uppay;

use App\Portals\Logistics\StreamedXlsxWriter;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ProductCatalogExcel
{
    public function __construct(
        private readonly ProductAnalysisStore $store,
        private readonly StreamedXlsxWriter $writer,
    ) {}

    private function columns(array $labels): array
    {
        return array_map(fn ($label) => ['label' => $label, 'width' => 22], $labels);
    }

    private function row(array $values): array
    {
        return ['cells' => array_map(fn ($value) => ['value' => (string) $value], $values)];
    }

    public function export(string $scope, array $ids, array $filters): StreamedResponse
    {
        $report = $scope === 'report';
        $tagsView = $report && ($filters['view'] ?? '') === 'tags';
        $query = $this->store->report($report ? $filters : ['view' => $scope === 'pending' ? 'pending' : 'products']);
        if ($scope === 'selected') {
            $query->whereIntegerInRaw('products.group_id', $ids);
        }
        $query->orderBy($filters['sort'] ?? 'order_count', $filters['direction'] ?? 'desc')
            ->orderByDesc('products.representative_id');
        $headings = $tagsView ? [__('uppay_catalog.tag'), __('uppay_products.product_count')] : __('uppay_catalog.headers');
        $otherSheets = [];
        if ($report) {
            array_push($headings, __('uppay_catalog.store_count'), __('uppay_products.order_count'),
                __('uppay_products.dispute_count'), __('uppay_products.dispute_rate'));
        } else {
            $otherSheets[] = [__('uppay_catalog.tag_sheet'), $this->columns([__('uppay_catalog.tag')]), function () {
                foreach ($this->store->db()->table('uppay_product_tags')->orderBy('name')->cursor() as $tag) {
                    yield $this->row([$tag->name]);
                }
            }];
        }
        $columns = $this->columns($headings);
        $columns[$tagsView ? 0 : 1]['width'] = 60;
        $rows = function () use ($query, $tagsView, $report) {
            foreach ($query->cursor() as $item) {
                $values = $tagsView
                    ? [$item->tag_name ?? __('uppay_catalog.untagged'), $item->product_count]
                    : [ProductAnalysisStore::code($item->group_id), $item->product_name, $item->tag_name];
                if ($report) {
                    array_push($values, $item->store_count, $item->order_count, $item->dispute_count,
                        number_format($item->dispute_rate, 2).'%');
                }
                yield $this->row($values);
            }
        };

        return $this->writer->response(__('uppay_catalog.'.($report ? 'report_file' : 'ai_file')).'.xlsx',
            __('uppay_catalog.sheet'), $columns, $rows, additionalSheets: $otherSheets, streamDirectly: true);
    }

    private function read(UploadedFile $file): array
    {
        try {
            $reader = new Xlsx();
            $path = $file->getPathname();
            $sheet = $reader->listWorksheetInfo($path)[0] ?? null;
            if (!$sheet || $sheet['totalColumns'] !== 3 || $sheet['totalRows'] < 2 || $sheet['totalRows'] > 20001) {
                throw new \UnexpectedValueException();
            }
            $reader->setReadDataOnly(true)->setLoadSheetsOnly($sheet['worksheetName']);
            $book = $reader->load($path);
            $rows = $book->getSheet(0)->toArray(null, false, false);
            $header = array_map('trim', array_shift($rows));
            if ($header !== __('uppay_catalog.headers', [], 'zh-CN') && $header !== __('uppay_catalog.headers', [], 'en')) {
                throw new \UnexpectedValueException();
            }

            return $rows;
        } catch (\Throwable) {
            throw ValidationException::withMessages(['file' => __('uppay_catalog.bad_file')]);
        } finally {
            if (isset($book)) {
                $book->disconnectWorksheets();
            }
        }
    }

    public function review(UploadedFile $file, bool $overwrite): array
    {
        $rows = [];
        $counts = [];
        foreach ($this->read($file) as $index => [$code, $title, $name]) {
            $code = strtoupper(trim((string) $code));
            $name = trim((string) $name);
            if ($code === '' && $name === '' && trim((string) $title) === '') {
                continue;
            }
            $id = preg_match('/^UP[0-9]{6,18}$/D', $code) ? (int) substr($code, 2) : 0;
            $counts[$id] = ($counts[$id] ?? 0) + 1;
            $rows[] = ['line' => $index + 2, 'code' => $code, 'name' => $name, 'id' => $id];
        }
        if (!$rows) {
            throw ValidationException::withMessages(['file' => __('uppay_catalog.bad_file')]);
        }
        $products = $this->store->db()->table('uppay_products')->whereIntegerInRaw('id', array_keys($counts))
            ->get(['id', 'merged_into', 'tag_id', 'revision'])->keyBy('id');
        $tags = $this->store->db()->table('uppay_product_tags')->pluck('name', 'id');
        $existing = $tags->mapWithKeys(fn ($name) => [mb_strtolower($name) => true]);
        $names = $expected = $newTags = [];
        $failed = $skipped = 0;
        foreach ($rows as &$row) {
            $id = $row['id'];
            $name = $row['name'];
            $product = $products->get($id);
            $row['previous'] = $tags->get($product?->tag_id);
            $row['status'] = match (true) {
                !$product || ProductAnalysisStore::code($id) !== $row['code'] => 'unknown',
                $counts[$id] > 1 => 'duplicate',
                $product->merged_into !== null => 'alias',
                $name === '' || mb_strlen($name) > 80 || preg_match('/^[=+]|\p{C}/u', $name) === 1 => 'invalid',
                $product->tag_id !== null && (!$overwrite || $row['previous'] === $name) => 'skip',
                default => 'ready',
            };
            if ($row['status'] === 'ready') {
                $names[$id] = $name;
                $expected[$id] = (int) $product->revision;
                if (!$existing->has(mb_strtolower($name))) {
                    $newTags[mb_strtolower($name)] = $name;
                }
            } elseif ($row['status'] === 'skip') {
                $skipped++;
            } else {
                $failed++;
            }
        }
        unset($row);
        $version = hash('sha256', json_encode([$rows, $expected, $newTags, $overwrite], JSON_THROW_ON_ERROR));

        return compact('rows', 'names', 'expected', 'newTags', 'failed', 'skipped', 'version');
    }
}
