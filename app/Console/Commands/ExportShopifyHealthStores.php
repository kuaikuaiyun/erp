<?php

namespace App\Console\Commands;

use App\Models\AssistantDomainStore;
use App\Models\LogisticsShopifyConnection;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use RuntimeException;

class ExportShopifyHealthStores extends Command
{
    protected $signature = 'logistics:export-shopify-health-stores
        {--output=storage/app/private/shopify-stores-health.json : 输出 JSON 文件路径}';

    protected $description = '导出 Shopify 店铺健康检查所需的配置，不导出现有 Access Token';

    public function handle(): int
    {
        $output = (string) $this->option('output');
        $path = Str::startsWith($output, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\\\\\/]/', $output)
            ? $output
            : base_path($output);
        $directory = dirname($path);

        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('无法创建导出目录：'.$directory);
        }

        $stores = AssistantDomainStore::query()
            ->where('site_builder', 'shopify')
            ->with('shopifyConnection')
            ->orderBy('id')
            ->get();

        $rows = $stores->map(static function (AssistantDomainStore $store): array {
            $connection = $store->shopifyConnection;

            return [
                'store_id' => (int) $store->getKey(),
                'store_name' => (string) ($store->shop_name ?: ''),
                'domain' => (string) ($store->domain ?: ''),
                'shop_login_url' => (string) ($store->shop_login_url ?: ''),
                'shop_status' => (string) ($store->shop_status ?: ''),
                'client_id' => (string) ($store->shopify_client_id ?: ''),
                'client_secret' => (string) ($store->shopify_client_secret ?: ''),
                'connection_status' => $connection instanceof LogisticsShopifyConnection
                    ? (string) ($connection->status ?: '')
                    : null,
                'token_expires_at' => $connection?->token_expires_at?->toIso8601String(),
                'webhook_status' => $connection?->webhook_status,
                'webhook_last_error' => $connection?->webhook_last_error,
                'webhook_url' => (string) config('logistics.shopify.webhook_url'),
                'api_version' => (string) config('logistics.shopify.api_version'),
            ];
        })->values()->all();

        $json = json_encode([
            'generated_at' => now()->toIso8601String(),
            'warning' => '此文件含有 Shopify Client Secret，请仅在本地安全环境使用，测试完成后删除。',
            'stores' => $rows,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;

        if (file_put_contents($path, $json, LOCK_EX) === false) {
            throw new RuntimeException('无法写入导出文件：'.$path);
        }
        @chmod($path, 0600);

        $this->info('已导出 '.count($rows).' 家 Shopify 店铺。');
        $this->line('文件：'.$path);
        $this->warn('文件包含 Client Secret，请不要提交 Git 或发送给他人。');

        return self::SUCCESS;
    }
}
