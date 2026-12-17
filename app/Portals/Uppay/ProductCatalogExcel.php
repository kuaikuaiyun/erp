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
        private readonly ProductCatalog $catalog,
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
        $view = $report ? ($filters['view'] ?? 'products') : ($scope === 'pending' ? 'pending' : 'products');
        $services = $filters['services'] ?? 'exclude';
        $query = $this->store->report($report ? $filters : compact('view', 'services'));
        if ($scope === 'selected') {
            $query->whereIntegerInRaw('products.group_id', $ids);
        }
        $query->orderBy($filters['sort'] ?? 'order_count', $filters['direction'] ?? 'desc')
            ->orderByDesc('products.representative_id');
        $headings = match ($view) {
            'categories' => [__('uppay_catalog.category'), __('uppay_catalog.tag_count'), __('uppay_products.product_count')],
            'tags' => [__('uppay_catalog.category'), __('uppay_catalog.tag'), __('uppay_products.product_count')],
            default => __('uppay_catalog.headers'),
        };
        $otherSheets = [];
        if ($report) {
            array_push($headings, __('uppay_catalog.store_count'), __('uppay_products.order_count'),
                __('uppay_products.dispute_count'), __('uppay_products.dispute_rate'));
        } else {
            $otherSheets[] = [__('uppay_catalog.tag_sheet'), $this->columns([__('uppay_catalog.category'), __('uppay_catalog.tag')]), function () {
                $pairs = $this->store->db()->table('uppay_product_tags as t')
                    ->leftJoin('uppay_product_categories as c', 'c.id', '=', 't.category_id')
                    ->select('c.name as category', 't.name')->orderBy('c.name')->orderBy('t.name');
                foreach ($pairs->cursor() as $pair) {
                    yield $this->row([$pair->category, $pair->name]);
                }
            }];
        }
        $columns = $this->columns($headings);
        if (!in_array($view, ['categories', 'tags'], true)) {
            $columns[1]['width'] = 60;
        }
        $rows = function () use ($query, $view, $report) {
            foreach ($query->cursor() as $item) {
                $category = $item->category_name ?? ($report ? __('uppay_catalog.uncategorized') : '');
                $tag = $item->tag_name ?? ($report ? __('uppay_catalog.untagged') : '');
                $values = match ($view) {
                    'categories' => [$category, $item->tag_count, $item->product_count],
                    'tags' => [$category, $tag, $item->product_count],
                    default => [ProductAnalysisStore::code($item->group_id), $item->product_name, $category, $tag],
                };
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
            $info = $reader->listWorksheetInfo($path);
            $sheet = $info[0] ?? null;
            if (!$sheet || !in_array($sheet['totalColumns'], [3, 4], true) || $sheet['totalRows'] < 2 || $sheet['totalRows'] > 20001) {
                throw new \UnexpectedValueException();
            }
            $legacy = $sheet['totalColumns'] === 3;
            $load = [$sheet['worksheetName']];
            // The earlier graded workbook has static assignments in B6:C… of its mapping sheet.
            // Never evaluate uploaded formulas or load its derived detail/summary sheets.
            $mapping = __('uppay_catalog.mapping_sheet', [], 'zh-CN');
            if ($legacy && ($map = collect($info)->firstWhere('worksheetName', $mapping))) {
                if ($map['totalColumns'] !== 4 || $map['totalRows'] > 20005) {
                    throw new \UnexpectedValueException();
                }
                $load[] = $mapping;
            }
            $reader->setReadDataOnly(true)->setLoadSheetsOnly($load);
            $book = $reader->load($path);
            $rows = $book->getSheet(0)->toArray(null, false, false);
            $header = array_map('trim', array_shift($rows));
            $key = 'uppay_catalog.'.($legacy ? 'legacy_headers' : 'headers');
            if ($header !== __($key, [], 'zh-CN') && $header !== __($key, [], 'en')) {
                throw new \UnexpectedValueException();
            }
            $links = [];
            if (count($load) > 1) {
                $data = $book->getSheetByName($mapping)->toArray(null, false, false);
                if (array_slice($data[4] ?? [], 1, 2) !== __('uppay_catalog.mapping_headers', [], 'zh-CN')) {
                    throw new \UnexpectedValueException();
                }
                foreach (array_slice($data, 5) as [, $tag, $category]) {
                    $key = mb_strtolower(trim((string) $tag));
                    if ($key === '' || isset($links[$key])) {
                        throw new \UnexpectedValueException();
                    }
                    $links[$key] = trim((string) $category);
                }
            }

            return [$rows, $legacy, $links, count($load) > 1];
        } catch (\Throwable) {
            throw ValidationException::withMessages(['file' => __('uppay_catalog.bad_file')]);
        } finally {
            if (isset($book)) {
                $book->disconnectWorksheets();
            }
        }
    }

    private function valid(string $value): bool
    {
        return $value !== '' && mb_strlen($value) <= 80 && !preg_match('/^[=+]|\p{C}/u', $value);
    }

    public function review(UploadedFile $file, bool $overwrite): array
    {
        [$input, $legacy, $links, $mapped] = $this->read($file);
        $rows = $counts = $groups = [];
        foreach ($input as $index => $values) {
            $code = strtoupper(trim((string) $values[0]));
            $name = trim((string) $values[$legacy ? 2 : 3]);
            $key = mb_strtolower($name);
            $category = ProductCatalog::categoryName((string) ($legacy ? ($links[$key] ?? '') : $values[2]));
            if ($code === '' && $name === '' && $category === '' && trim((string) $values[1]) === '') {
                continue;
            }
            $id = preg_match('/^UP[0-9]{6,18}$/D', $code) ? (int) substr($code, 2) : 0;
            $counts[$id] = ($counts[$id] ?? 0) + 1;
            $groups[$key][mb_strtolower($category)] = true;
            $rows[] = ['line' => $index + 2, 'code' => $code, 'category' => $category, 'name' => $name, 'id' => $id];
        }
        unset($input);
        if (!$rows) {
            throw ValidationException::withMessages(['file' => __('uppay_catalog.bad_file')]);
        }
        $products = $this->store->db()->table('uppay_products')->whereIntegerInRaw('id', array_keys($counts))
            ->get(['id', 'merged_into', 'tag_id', 'revision'])->keyBy('id');
        ['categories' => $categories, 'tags' => $tags, 'fingerprint' => $fingerprint] = $this->catalog->dictionary();
        $byName = fn ($item) => mb_strtolower($item->name);
        $existing = $tags->keyBy($byName);
        $known = $categories->keyBy($byName);
        $serviceNames = ProductCatalog::serviceNames();
        $parents = $names = $expected = $newTags = $newCategories = $attached = [];
        $failed = $skipped = 0;
        foreach ($rows as &$row) {
            $id = $row['id'];
            $product = $products->get($id);
            $prior = $tags->get($product?->tag_id);
            $row['previous'] = $prior?->name;
            $row['previous_category'] = $categories->get($prior?->category_id)?->name;
            $name = $row['name'];
            $key = mb_strtolower($name);
            $target = $existing->get($key);
            $parent = $categories->get($target?->category_id);
            if ($legacy && !$mapped) {
                $row['category'] = $parent?->name ?? (in_array($key, $serviceNames, true)
                    ? __('uppay_catalog.service_category', [], 'zh-CN') : '');
            }
            $category = $row['category'];
            $parentKey = mb_strtolower($category);
            $same = $prior !== null && $target?->id === $prior->id;
            $row['status'] = match (true) {
                !$product || ProductAnalysisStore::code($id) !== $row['code'] => 'unknown',
                $counts[$id] > 1 => 'duplicate',
                $product->merged_into !== null => 'alias',
                !$this->valid($name) || ((!$legacy || $mapped) && !$this->valid($category)) => 'invalid',
                count($groups[$key]) > 1 || ($parent && $byName($parent) !== $parentKey) => 'conflict',
                $same && ($parent || $category === '') => 'skip',
                !$same && $prior && !$overwrite => 'skip',
                default => 'ready',
            };
            if ($row['status'] === 'ready') {
                $names[$id] = $name;
                $expected[$id] = (int) $product->revision;
                $parents[$key] = $category;
                if (!$target) {
                    $newTags[$key] = $name;
                } elseif (!$parent && $category !== '') {
                    $attached[$key] = $name.' → '.$category;
                }
                if ($category !== '' && !$known->has($parentKey)) {
                    $newCategories[$parentKey] = $category;
                }
            } elseif ($row['status'] === 'skip') {
                $skipped++;
            } else {
                $failed++;
            }
        }
        unset($row);
        $version = hash('sha256', json_encode([$rows, $expected, $fingerprint, $overwrite], JSON_THROW_ON_ERROR));

        return compact('rows', 'names', 'expected', 'parents', 'fingerprint', 'newTags', 'newCategories', 'attached', 'failed', 'skipped', 'version');
    }
}
