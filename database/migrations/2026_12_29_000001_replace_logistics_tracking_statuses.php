<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        if (!$schema->hasTable('logistics_orders')) {
            return;
        }

        $now = now();
        DB::connection($connection)
            ->table('logistics_orders')
            ->orderBy('id')
            ->chunkById(500, function ($orders) use ($connection, $now): void {
                foreach ($orders as $order) {
                    $trackingNumber = trim((string) ($order->tracking_number ?? ''));
                    $rawStatus = trim((string) ($order->logistics_status ?? ''));
                    $registered = !empty($order->tracking_registered_at);

                    if ($trackingNumber === '') {
                        $status = '待登记';
                        $nextSyncAt = null;
                    } elseif ($rawStatus === '已签收') {
                        $status = '已签收';
                        $nextSyncAt = null;
                    } elseif (in_array($rawStatus, ['已发货', '运输中'], true)) {
                        $status = '运输中';
                        $nextSyncAt = $order->tracking_courier_code ? $now : null;
                    } elseif (in_array($rawStatus, ['物流异常', '物流商待匹配', '物流商暂不支持', '查询过期'], true)) {
                        $status = '物流异常';
                        $nextSyncAt = $order->tracking_courier_code ? $now : null;
                    } elseif (in_array($rawStatus, ['待查询', '信息已预录', '暂无物流信息'], true)) {
                        $status = $registered ? '待查询' : '待登记';
                        $nextSyncAt = $order->tracking_courier_code ? $now : null;
                    } else {
                        $status = $registered ? '待查询' : '待登记';
                        $nextSyncAt = $order->tracking_courier_code ? $now : null;
                    }

                    DB::connection($connection)
                        ->table('logistics_orders')
                        ->where('id', $order->id)
                        ->update([
                            'logistics_status' => $status,
                            'tracking_next_sync_at' => $nextSyncAt,
                            'tracking_status_source' => '51tracking',
                            'updated_at' => $now,
                        ]);
                }
            });

        if (!$schema->hasTable('logistics_tracking_sync_tasks')) {
            return;
        }

        $taskTable = DB::connection($connection)->table('logistics_tracking_sync_tasks');
        $activeStatuses = ['queued', 'processing', 'waiting'];
        $seenOrders = [];

        $taskTable->whereIn('status', $activeStatuses)
            ->orderBy('id')
            ->chunkById(500, function ($tasks) use (&$seenOrders, $connection, $activeStatuses, $now): void {
                foreach ($tasks as $task) {
                    $orderId = (int) $task->logistics_order_id;
                    if (isset($seenOrders[$orderId])) {
                        DB::connection($connection)
                            ->table('logistics_tracking_sync_tasks')
                            ->where('id', $task->id)
                            ->update([
                                'status' => 'skipped',
                                'last_error' => '新物流流程切换时清理重复活动任务。',
                                'completed_at' => $now,
                                'updated_at' => $now,
                            ]);
                        continue;
                    }
                    $seenOrders[$orderId] = true;
                }
            });

        $deliveredIds = DB::connection($connection)
            ->table('logistics_orders')
            ->where('logistics_status', '已签收')
            ->pluck('id');
        if ($deliveredIds->isNotEmpty()) {
            DB::connection($connection)
                ->table('logistics_tracking_sync_tasks')
                ->whereIn('logistics_order_id', $deliveredIds->all())
                ->whereIn('status', $activeStatuses)
                ->update([
                    'status' => 'skipped',
                    'last_error' => '已签收订单不再进入自动物流查询。',
                    'completed_at' => $now,
                    'updated_at' => $now,
                ]);
        }
    }

    public function down(): void
    {
        // 物流状态迁移属于数据整理，不回滚到已经移除的旧状态。
    }
};
