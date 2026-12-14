<?php

namespace Tests\Feature;

use App\Jobs\ProcessShopifyWebhookJob;
use App\Models\LogisticsShopifyConnection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ShopifyWebhookRetirementTest extends TestCase
{
    public function test_retired_transaction_delivery_is_authenticated_and_acknowledged_without_queueing_an_order(): void
    {
        config([
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'admin.database.connection' => null,
        ]);
        Schema::create('logistics_shopify_connections', function (Blueprint $table): void {
            $table->id();
            $table->string('shop_domain');
            $table->string('webhook_secret');
            $table->timestamps();
        });
        Schema::create('logistics_webhook_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->string('webhook_id')->unique();
            $table->string('shop_domain');
            $table->string('topic');
            $table->string('status');
            $table->text('message')->nullable();
            $table->dateTime('received_at');
            $table->timestamps();
        });
        Queue::fake();
        LogisticsShopifyConnection::query()->create([
            'shop_domain' => 'test-shop.myshopify.com', 'webhook_secret' => 'fixture-secret',
        ]);

        $payload = '{"order_id":123}';
        $signature = base64_encode(hash_hmac('sha256', $payload, 'fixture-secret', true));
        $deliver = fn (string $topic, string $hmac, string $id) => $this->call('POST', '/shopify/webhooks/orders', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SHOPIFY_SHOP_DOMAIN' => 'test-shop.myshopify.com',
            'HTTP_X_SHOPIFY_WEBHOOK_ID' => $id,
            'HTTP_X_SHOPIFY_HMAC_SHA256' => $hmac,
            'HTTP_X_SHOPIFY_TOPIC' => $topic,
        ], $payload);

        $deliver('order_transactions/create', 'invalid', 'retired')->assertUnauthorized();
        $deliver('order_transactions/create', $signature, 'retired')->assertOk();
        $this->assertDatabaseCount('logistics_webhook_deliveries', 0);
        Queue::assertNothingPushed();

        $deliver('orders/updated', $signature, 'current')->assertOk();
        $this->assertDatabaseHas('logistics_webhook_deliveries', ['webhook_id' => 'current', 'status' => 'queued']);
        Queue::assertPushedOn('logistics-shopify', ProcessShopifyWebhookJob::class, fn ($job) => $job->topic === 'orders/updated');
    }
}
