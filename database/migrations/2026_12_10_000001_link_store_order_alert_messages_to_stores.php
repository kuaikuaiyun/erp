<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        Schema::connection($connection)->table('internal_messages', function (Blueprint $table): void {
            $table->unsignedBigInteger('order_alert_store_id')->nullable()->index();
        });

        $database = DB::connection($connection);
        // Match the exact text used before notices carried a store ID.
        $templates = [
            '店铺出单待设置归属' => [
                '店铺「',
                '」已出单，当前仍为备用归属。请到域名与店铺信息管理页筛选「出单待归属」，设置正式归属人并核对归属生效时间。',
            ],
            'Store orders awaiting owner assignment' => [
                'Store “',
                '” has received orders and still has a reserve assignment. In Domain & Store Information, filter for Orders awaiting assignment, select the store owner, and verify the effective time.',
            ],
        ];

        $database->table('internal_messages')
            ->where('sender_user_id', 0)->where('sender_portal_code', 'zhuli')->where('kind', 'notice')
            ->whereIn('title', array_keys($templates))->select(['id', 'title', 'content'])
            ->chunkById(250, function ($messages) use ($database, $templates): void {
                foreach ($messages as $message) {
                    if (!isset($templates[$message->title]) || !is_string($message->content)) {
                        continue;
                    }
                    [$prefix, $suffix] = $templates[$message->title];
                    if (!str_starts_with($message->content, $prefix) || !str_ends_with($message->content, $suffix)) {
                        continue;
                    }

                    $shopName = substr($message->content, strlen($prefix), -strlen($suffix));
                    $matches = $database->table('assistant_domain_stores')->where('shop_name', $shopName)
                        ->limit(2)->get(['id', 'shop_name']);
                    if ($matches->count() === 1 && $matches->first()->shop_name === $shopName) {
                        $database->table('internal_messages')->where('id', $message->id)
                            ->update(['order_alert_store_id' => $matches->first()->id]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::connection(config('admin.database.connection') ?: config('database.default'))
            ->table('internal_messages', function (Blueprint $table): void {
                $table->dropIndex(['order_alert_store_id']);
                $table->dropColumn('order_alert_store_id');
            });
    }
};
