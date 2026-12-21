<?php

namespace App\Console\Commands;

use App\Models\ProductRequest;
use App\Models\ProductRequestLinkSku;
use Illuminate\Console\Command;

class SplitProductRequestSkus extends Command
{
    protected $signature = 'pcl:split-skus {report : 需要恢复的原提报编号} {--apply : 确认执行拆分}';
    protected $description = '按采购确认记录预览或拆分同一 1688 链接下混合的 PCL 商品';

    public function handle(): int
    {
        return (new ProductRequestLinkSku)->getConnection()->transaction(function () {
            $report = ProductRequest::query()->where('report_no', $this->argument('report'))->firstOrFail();
            $hash = $report->supplier_url_hash;
            $pcl = trim((string) $report->pcl_product_no);
            if (!$hash || !$pcl || !$report->inspected_at || !$report->procurement_skus || !$report->standard_chinese_name) {
                return $this->refuse('原提报缺少检验信息。');
            }
            $rows = ProductRequestLinkSku::query()->where('supplier_url_hash', $hash)->lockForUpdate()->get();
            if ($rows->count() !== 1 || $rows->first()->source !== 'system') {
                return $this->refuse('仅支持尚未拆分的单条系统记录。');
            }
            $row = $rows->first();
            if (!$row->pcl_product_no || strcasecmp($row->pcl_product_no, $pcl) === 0 || !$row->is_runnable) {
                return $this->refuse('当前编号相同、缺失或涉及禁跑记录，请人工核对。');
            }

            $owners = [];
            $requests = ProductRequest::query()->where('supplier_url_hash', $hash)
                ->whereNotNull('inspected_at')->lockForUpdate()->get();
            foreach ($requests as $request) {
                foreach ($this->skus($request->procurement_skus) as $sku) {
                    $owners[$sku][trim((string) $request->pcl_product_no)] = true;
                }
            }
            $move = $keep = [];
            foreach ($this->skus($row->skus) as $sku) {
                $codes = array_keys($owners[$sku] ?? []);
                if ($codes === [$pcl]) {
                    $move[] = $sku;
                } elseif ($codes === [$row->pcl_product_no]) {
                    $keep[] = $sku;
                } else {
                    return $this->refuse("SKU {$sku} 无法唯一归属到这两个 PCL。");
                }
            }
            $values = $row->sku_values ?? [];
            if (!$move || !$keep || array_diff_key($values, array_flip(array_merge($move, $keep)))
                || array_diff($this->skus($report->procurement_skus), $move)) {
                return $this->refuse('SKU 或价格重量数据不完整，请人工核对。');
            }
            $this->line("保留 {$row->pcl_product_no}  ".implode(', ', $keep));
            $this->line("恢复 {$pcl} {$report->standard_chinese_name}  ".implode(', ', $move));
            $this->warn('实拍图和仓库审核信息保留在原记录，拆分后需人工复查。');
            if (!$this->option('apply')) {
                $this->info('仅预览，未写入。');
                return self::SUCCESS;
            }
            ProductRequestLinkSku::query()->create([
                'supplier_url_hash' => $hash,
                'supplier_url' => $row->supplier_url,
                'pcl_product_no' => $pcl,
                'product_name' => $report->standard_chinese_name,
                'product_image' => $report->attachments()->where('stage', 'operation')->orderBy('sort')->value('path'),
                'source' => 'system',
                'review_status' => 'pending',
                'skus' => implode(',', $move),
                'sku_values' => array_intersect_key($values, array_flip($move)) ?: null,
            ]);
            $row->update([
                'skus' => implode(',', $keep),
                'sku_values' => array_intersect_key($values, array_flip($keep)) ?: null,
                'review_status' => 'pending',
            ]);
            $this->info('已拆分，两条记录均标记为待复查。');
            return self::SUCCESS;
        });
    }

    private function skus(?string $value): array
    {
        return array_unique(array_filter(array_map('trim', explode(',', (string) $value)), 'strlen'));
    }

    private function refuse(string $message): int
    {
        $this->error($message);
        return self::FAILURE;
    }
}
