<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LogisticsCreditCardRefund extends Model
{
    public const CREDIT_CARD = 'credit_card';
    public const APPLE_PAY = 'apple_pay';

    protected $table = 'logistics_credit_card_refunds';

    protected $fillable = [
        'logistics_order_id', 'bill_number', 'payment_gateway_order_id', 'refund_payment_type', 'refund_reference', 'refund_amount_usd', 'refund_reason', 'occurred_at',
        'imported_by', 'imported_by_name', 'last_updated_by', 'last_updated_by_name', 'last_imported_at',
    ];

    public function __construct(array $attributes = [])
    {
        $this->setConnection(config('admin.database.connection') ?: config('database.default'));

        parent::__construct($attributes);
    }

    protected function casts(): array
    {
        return [
            'refund_amount_usd' => 'decimal:4',
            'occurred_at' => 'datetime',
            'last_imported_at' => 'datetime',
            'subscription_cancelled' => 'boolean',
            'add_on_cancelled' => 'boolean',
            'first_handled_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function scopeForAnalysisPaymentType(Builder $query, string $type): Builder
    {
        return $query->where(function (Builder $refunds) use ($type): void {
            $refunds->where('refund_payment_type', $type)->orWhere(function (Builder $legacy) use ($type): void {
                $legacy->whereNull('refund_payment_type')->where(function (Builder $untyped) use ($type): void {
                    if ($type === self::APPLE_PAY) {
                        // The gateway ID on a refund was written only by the Apple Pay importer.
                        $untyped->where('payment_gateway_order_id', '<>', '')->orWhere(function (Builder $primary): void {
                            $this->matchLegacyPrimaryPayment($primary, self::APPLE_PAY);
                        });
                        return;
                    }
                    $this->matchLegacyPrimaryPayment($untyped, self::CREDIT_CARD);
                });
            });
        });
    }

    private function matchLegacyPrimaryPayment(Builder $refunds, string $type): void
    {
        $refunds->where('payment_gateway_order_id', '')
            ->where($this->qualifyColumn('bill_number'), '<>', '')
            ->whereHas('order', function (Builder $order) use ($type): void {
                $order->whereColumn('logistics_orders.bill_number', $this->qualifyColumn('bill_number'))
                    ->whereDoesntHave('paymentReferences', fn (Builder $payment) => $payment
                        ->whereColumn('reference_number', 'logistics_orders.bill_number')
                        ->where('reference_type', LogisticsOrderPaymentReference::TYPE_UPSELL))
                    ->where(function (Builder $evidence) use ($type): void {
                        // Both the primary bill and its method come from the same checkout attributes.
                        $method = $evidence->raw("LOWER(TRIM(COALESCE(payment_method, '')))");
                        $methods = $type === self::APPLE_PAY ? ['ap', 'ap_pay', 'apple_pay'] : ['cc', 'credit_card'];
                        $evidence->whereIn($method, $methods)->orWhere(function (Builder $singlePayment) use ($type, $method): void {
                            $singlePayment->whereNotIn($method, ['ap', 'ap_pay', 'apple_pay', 'cc', 'credit_card', 'pp', 'paypal'])
                                ->where('payment_type', $type)
                                ->where(fn (Builder $addOn) => $addOn->whereNull('is_add_on')->orWhere('is_add_on', '<>', '已加购'))
                                ->whereDoesntHave('paymentReferences', fn (Builder $payments) => $payments
                                    ->where(fn (Builder $other) => $other->where('reference_type', LogisticsOrderPaymentReference::TYPE_UPSELL)
                                        ->orWhereColumn('reference_number', '<>', 'logistics_orders.bill_number')));

                            // Order-level tags are usable here only for a single, unambiguous payment.
                            $conflicts = $type === self::APPLE_PAY ? ['creditcardby', 'credit_card', 'paypal'] : ['applepayby', 'paypal'];
                            foreach ($conflicts as $tag) {
                                $singlePayment->whereRaw("LOWER(COALESCE(shopify_payload, '')) NOT LIKE ?", ['%'.$tag.'%']);
                            }
                        });
                    });
            });
    }

    public function scopePendingAnalysisPaymentType(Builder $query): Builder
    {
        $id = $this->qualifyColumn($this->getKeyName());

        return $query->whereNotIn($id, self::query()->forAnalysisPaymentType(self::APPLE_PAY)->select($id))
            ->whereNotIn($id, self::query()->forAnalysisPaymentType(self::CREDIT_CARD)->select($id));
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(LogisticsOrder::class, 'logistics_order_id');
    }

    public function operations(): HasMany
    {
        return $this->hasMany(LogisticsCreditCardRefundOperation::class, 'logistics_credit_card_refund_id')->orderByDesc('id');
    }
}
