<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FashionLogisticsOrder extends Model
{
    protected $fillable = [
        'assistant_domain_store_id', 'source_platform', 'store_name', 'source_domain', 'marketing_source', 'external_order_id', 'order_number',
        'status', 'payment_status', 'fulfillment_status', 'currency', 'total_amount', 'shipping_amount', 'discount_amount', 'tax_amount',
        'payment_method', 'payment_method_title', 'transaction_id', 'customer_id', 'customer_name',
        'customer_email', 'customer_phone', 'shipping_country', 'shipping_state', 'shipping_city',
        'shipping_address', 'customer_note', 'source_order_created_at', 'source_order_timezone', 'order_created_at_utc', 'order_created_at', 'order_modified_at', 'paid_at', 'paid_at_utc',
        'completed_at', 'source_payload', 'source_synced_at',
    ];

    public function __construct(array $attributes = [])
    {
        $this->setConnection(config('admin.database.connection') ?: config('database.default'));
        parent::__construct($attributes);
    }

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:4', 'shipping_amount' => 'decimal:4', 'discount_amount' => 'decimal:4',
            'tax_amount' => 'decimal:4', 'source_payload' => 'array', 'source_order_created_at' => 'datetime', 'order_created_at_utc' => 'datetime', 'order_created_at' => 'datetime',
            'order_modified_at' => 'datetime', 'paid_at' => 'datetime', 'paid_at_utc' => 'datetime', 'completed_at' => 'datetime',
            'source_synced_at' => 'datetime',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(AssistantDomainStore::class, 'assistant_domain_store_id');
    }

    public static function usesNbcTransactionAmount(string $projectCode): bool
    {
        return in_array($projectCode, ['danbao-general', 'baokuan-general'], true);
    }

    /** 百货项目的 NBC / ShopYY 订单总额可能未扣优惠。缺少交易金额时保留订单，不计入营业额。 */
    public static function reportRevenueSql(string $projectCode, bool $aliased = false): string
    {
        $prefix = $aliased ? 'orders.' : '';
        if (! self::usesNbcTransactionAmount($projectCode)) {
            return $prefix.'total_amount';
        }

        $payload = $prefix.'source_payload';
        $amount = "TRIM(JSON_UNQUOTE(JSON_EXTRACT({$payload}, '$.transaction.amount')))";

        return "CASE WHEN LOWER(TRIM({$prefix}source_platform)) IN ('nbc', 'shopyy') THEN
                    CASE WHEN JSON_VALID({$payload}) THEN
                        CASE WHEN {$amount} REGEXP '^-?[0-9]+([.][0-9]+)?$'
                            THEN CAST({$amount} AS DECIMAL(20,4)) END
                    END
                ELSE {$prefix}total_amount END";
    }

    public function items(): HasMany
    {
        return $this->hasMany(FashionLogisticsOrderItem::class);
    }
}
