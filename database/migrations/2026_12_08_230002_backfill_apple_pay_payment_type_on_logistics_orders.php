<?php

use App\Models\LogisticsOrder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $orders = DB::connection($connection)->table('logistics_orders');

        (clone $orders)->select(['id', 'shopify_payload'])
            ->whereNull('payment_type')
            ->whereRaw('LOWER(shopify_payload) LIKE ?', ['%applepayby%'])
            ->chunkById(500, function ($batch) use ($orders): void {
                foreach ($batch as $order) {
                    $payload = json_decode((string) $order->shopify_payload, true);
                    if (LogisticsOrder::paymentTypeFromTags($payload['tags'] ?? []) !== 'apple_pay') {
                        continue;
                    }

                    (clone $orders)->where('id', $order->id)
                        ->whereNull('payment_type')
                        ->where('shopify_payload', $order->shopify_payload)
                        ->update(['payment_type' => 'apple_pay']);
                }
            });
    }

    public function down(): void
    {
        // Order sync can set the same classification after the backfill.
    }
};
