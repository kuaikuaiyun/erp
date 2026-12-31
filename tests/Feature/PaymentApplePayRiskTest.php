<?php

namespace Tests\Feature;

use App\Portals\Logistics\LogisticsCreditCardRefundReason;
use App\Portals\Payment\PaymentCreditCardRiskService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PaymentApplePayRiskTest extends TestCase
{
    public function test_apple_pay_summary_uses_apple_orders_and_apple_refund_scope(): void
    {
        Schema::create('logistics_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('shopify_order_number');
            $table->string('tongtu_order_number')->nullable();
            $table->string('store_name')->nullable();
            $table->string('payment_gateway')->nullable();
            $table->string('payment_type')->nullable();
            $table->string('payment_method')->nullable();
            $table->string('bill_number')->nullable();
            $table->text('shopify_payload')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->decimal('paid_amount_usd', 12, 2);
        });
        Schema::create('logistics_order_payment_references', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('logistics_order_id');
            $table->string('reference_number');
            $table->string('reference_type')->nullable();
        });
        Schema::create('logistics_credit_card_refunds', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('logistics_order_id');
            $table->string('refund_payment_type')->nullable();
            $table->string('payment_gateway_order_id')->default('');
            $table->string('bill_number')->default('');
            $table->string('refund_reason')->nullable();
            $table->decimal('refund_amount_usd', 12, 2);
            $table->dateTime('occurred_at');
        });

        $paidAt = '2026-12-20 12:00:00';
        DB::table('logistics_orders')->insert([
            ['id' => 1, 'shopify_order_number' => 'APPLE-1', 'payment_gateway' => 'Apple Gateway', 'payment_type' => 'apple_pay', 'payment_method' => 'AP', 'paid_at' => $paidAt, 'paid_amount_usd' => 80],
            ['id' => 2, 'shopify_order_number' => 'CARD-1', 'payment_gateway' => 'Card Gateway', 'payment_type' => 'credit_card', 'payment_method' => 'CC', 'paid_at' => $paidAt, 'paid_amount_usd' => 100],
            ['id' => 3, 'shopify_order_number' => 'APPLE-2', 'payment_gateway' => 'Apple Gateway', 'payment_type' => 'apple_pay', 'payment_method' => 'AP', 'paid_at' => $paidAt, 'paid_amount_usd' => 50],
        ]);
        DB::table('logistics_credit_card_refunds')->insert([
            ['logistics_order_id' => 1, 'refund_payment_type' => 'apple_pay', 'refund_reason' => '取消订单', 'refund_amount_usd' => 8, 'occurred_at' => $paidAt],
            ['logistics_order_id' => 1, 'refund_payment_type' => 'credit_card', 'refund_reason' => '错误渠道记录', 'refund_amount_usd' => 20, 'occurred_at' => $paidAt],
            ['logistics_order_id' => 2, 'refund_payment_type' => 'apple_pay', 'refund_reason' => '不应计入苹果支付', 'refund_amount_usd' => 30, 'occurred_at' => $paidAt],
            ['logistics_order_id' => 3, 'refund_payment_type' => 'apple_pay', 'refund_reason' => LogisticsCreditCardRefundReason::DISPUTE[0], 'refund_amount_usd' => 7, 'occurred_at' => $paidAt],
        ]);

        $filters = ['period_start' => '2026-12-20', 'period_end' => '2026-12-20', 'date_mode' => 'order', 'reasons' => [], 'page' => 1, 'per_page' => 50];
        $dashboard = app(PaymentCreditCardRiskService::class)->dashboard($filters, PaymentCreditCardRiskService::PAYMENT_TYPE_APPLE_PAY);

        self::assertSame('apple_pay', $dashboard['module']);
        self::assertSame(['orders' => 2, 'paid_amount' => 130.0, 'refund_orders' => 1, 'refund_amount' => 8.0, 'dispute_orders' => 1, 'dispute_amount' => 7.0], $dashboard['summary']);
        self::assertSame(['APPLE-2', 'APPLE-1'], $dashboard['rows']->pluck('order_number')->all());
        self::assertNotContains('错误渠道记录', $dashboard['reason_options']);
        self::assertNotContains('不应计入苹果支付', $dashboard['reason_options']);
    }
}
