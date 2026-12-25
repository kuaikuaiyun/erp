<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LogisticsOrder extends Model
{
    public const PROCUREMENT_ALIEXPRESS = 'aliexpress';
    public const PROCUREMENT_TONGTU = 'tongtu';

    public const SHOPIFY_COLLECTION_ACCOUNT_ALIAS_KEY = 'yx_payment_alias';
    public const SHOPIFY_COLLECTION_ACCOUNT_ALTERNATE_ALIAS_KEY = 'yx_payments_alias';

    public const MANUAL_DELIVERY_FILTERS = [
        'yes' => 'marked',
        'no' => 'unmarked',
        'cancelled' => 'cancelled',
    ];

    public const MEDIA_SOURCE_OTHER = '其他';

    public const MEDIA_SOURCES = [
        'mintegral' => 'Mintegral',
        'applovin' => 'AppLovin',
        'google' => 'Google',
        'snapchat' => 'Snapchat',
        'mediago' => 'MediaGo',
        'smartnews' => 'SmartNews',
        'pinterest' => 'Pinterest',
        'brainx' => 'BrainX',
        'bigo' => 'Bigo',
        'newsbreak' => 'NewsBreak',
        'facebook' => 'Facebook',
        'tiktok' => 'TikTok',
    ];

    public const STATUS_PENDING_AUTHORIZATION = '待授权';
    public const STATUS_PENDING_TONGTU = '已同步待匹配';
    public const STATUS_NORMAL = '正常数据';
    public const STATUS_SKU_EXCEPTION = 'SKU异常';
    public const STATUS_TONGTU_NOT_FOUND = '通途未找到';
    public const STATUS_TONGTU_FAILED = '通途匹配失败';
    public const STATUS_SHOPIFY_FAILED = 'Shopify同步失败';
    public const STATUS_STORE_UNMATCHED = '店铺匹配失败';
    public const STATUS_STORE_CONFIG_EXCEPTION = '店铺配置异常';

    public const TRACKING_PENDING = '待匹配';
    public const TRACKING_SYNCED = '已同步';
    public const TRACKING_EMPTY = '通途无跟踪单号';
    public const TRACKING_NOT_FOUND = '通途未找到订单';
    public const TRACKING_FAILED = '通途查询失败';

    public const LOGISTICS_PENDING = '待发货';
    public const LOGISTICS_SHIPPED = '已发货';
    public const LOGISTICS_DELIVERED = '已签收';
    public const LOGISTICS_EXCEPTION = '物流异常';
    public const LOGISTICS_WAITING_QUERY = '待查询';
    public const LOGISTICS_COURIER_UNMATCHED = '物流商待匹配';
    public const LOGISTICS_COURIER_UNSUPPORTED = '物流商暂不支持';
    public const LOGISTICS_INFORMATION_RECEIVED = '信息已预录';
    public const LOGISTICS_IN_TRANSIT = '运输中';
    public const LOGISTICS_NO_INFORMATION = '暂无物流信息';
    public const LOGISTICS_EXPIRED = '查询过期';

    protected $fillable = [
        'assistant_domain_store_id', 'source_shop_domain', 'shopify_order_id', 'shopify_order_number', 'tongtu_order_number', 'procurement_channel',
        'store_name', 'department_name', 'operator_name', 'assigned_owner_user_id', 'assigned_owner_name',
        'owner_assignment_effective_from', 'owner_assignment_resolved_at', 'group_names', 'staff_status', 'media_source',
        'buyer_name', 'buyer_email', 'buyer_phone', 'is_add_on', 'subscription_type',
        'subscription_origin_order_id', 'subscription_status', 'tongtu_sku', 'tongtu_product_code', 'tongtu_product_name',
        'sale_quantity', 'sale_product_weight', 'payment_status', 'payment_method', 'payment_gateway', 'payment_type', 'paid_amount_usd',
        'paid_at', 'total_shipping_usd',
        'channel_refund_amount_usd', 'shopify_refund_amount_usd', 'refunded_at', 'refund_reason',
        'collection_account',
        'collection_account_email', 'transaction_id', 'bill_number', 'destination', 'shipping_company',
        'tracking_number', 'tracking_sync_status', 'order_created_at', 'data_status',
        'sku_exception_reason', 'time_zone', 'shopify_checkout_id', 'shopify_cart_token',
        'payment_gateway_order_id', 'paypal_merchant_id', 'page_source', 'shopify_payload', 'tongtu_payload',
        'shopify_customer_id', 'shopify_customer_order_count', 'subscription_link_source', 'subscription_link_status',
        'logistics_status', 'fulfillment_payload', 'first_fulfilled_at',
        'tracking_courier_code', 'tracking_courier_name', 'tracking_api_status', 'tracking_api_substatus',
        'tracking_latest_event', 'tracking_latest_checkpoint_at', 'tracking_signed_by', 'tracking_registered_at',
        'tracking_last_checked_at', 'tracking_next_sync_at', 'tracking_attempts', 'tracking_last_error',
        'tracking_raw_payload', 'tracking_status_source',
        'sku_fingerprint', 'sku_exception_fingerprint',
        'paypal_account_id', 'paypal_association_source', 'paypal_associated_at',
    ];

    public function __construct(array $attributes = [])
    {
        $this->setConnection(config('admin.database.connection') ?: config('database.default'));

        parent::__construct($attributes);
    }

    public function usesAliExpressProcurement(): bool
    {
        return $this->procurement_channel === self::PROCUREMENT_ALIEXPRESS;
    }

    public function collectionAccountAlias(): ?string
    {
        $account = trim((string) $this->collection_account);
        if ($account !== '') {
            return $account;
        }

        $payload = $this->shopify_payload;
        $payload = is_string($payload) ? json_decode($payload, true) : $payload;
        if (!is_array($payload)) {
            return null;
        }

        foreach ([self::SHOPIFY_COLLECTION_ACCOUNT_ALIAS_KEY, self::SHOPIFY_COLLECTION_ACCOUNT_ALTERNATE_ALIAS_KEY] as $alias) {
            foreach (['customAttributes' => 'key', 'note_attributes' => 'name'] as $field => $key) {
                foreach ((array) ($payload[$field] ?? []) as $attribute) {
                    if (!is_array($attribute) || ($attribute[$key] ?? null) !== $alias) {
                        continue;
                    }

                    $value = $attribute['value'] ?? null;
                    if (is_scalar($value) && trim((string) $value) !== '') {
                        return trim((string) $value);
                    }
                }
            }
        }

        return null;
    }

    public static function paymentTypeFromTags(mixed $tags): ?string
    {
        $tags = is_string($tags) ? explode(',', $tags) : (array) $tags;
        $hasPayPal = false;
        $hasApplePay = false;

        foreach ($tags as $tag) {
            if (!is_string($tag)) {
                continue;
            }

            $tag = strtolower($tag);
            if (str_contains($tag, 'credit_card') || str_contains($tag, 'creditcardby')) {
                return 'credit_card';
            }
            $hasPayPal = $hasPayPal || str_contains($tag, 'paypal');
            $hasApplePay = $hasApplePay || str_contains($tag, 'applepayby');
        }

        return match (true) {
            $hasPayPal => 'paypal',
            $hasApplePay => 'apple_pay',
            default => null,
        };
    }

    /** @param list<string>|null $sources */
    public static function mediaSourceFromTags(mixed $tags, ?array $sources = null): string
    {
        $values = [];
        $append = function (mixed $value) use (&$append, &$values): void {
            if (is_array($value) || is_object($value)) {
                foreach ((array) $value as $nested) {
                    $append($nested);
                }
                return;
            }
            if (is_scalar($value)) {
                // Shopify 历史数据可能把多个 tag 保存为逗号分隔字符串；先还原 tag 边界，
                // 避免把整串内容拼接后进行子串匹配。
                foreach (preg_split('/[,，;；|]+/u', (string) $value) ?: [] as $tag) {
                    $tag = trim($tag);
                    if ($tag !== '') $values[] = $tag;
                }
            }
        };
        $append($tags);

        $normalisedTags = array_map(
            static fn (string $tag): string => mb_strtolower((string) preg_replace('/[^\pL\pN]+/u', '', $tag)),
            $values,
        );

        $sources ??= array_values(array_unique([
            ...array_values(self::MEDIA_SOURCES),
            ...AssistantAdvertisingMedia::enabledNames(),
        ]));
        foreach ($sources as $label) {
            if ($label === self::MEDIA_SOURCE_OTHER) continue;
            $needle = mb_strtolower((string) preg_replace('/[^\pL\pN]+/u', '', $label));
            foreach ($normalisedTags as $normalised) {
                // 忽略大小写、空格和标点，但必须是完整 tag，禁止 Google Pay
                // 之类的标签仅因包含 "google" 而被识别为 Google。
                if ($normalised !== '' && hash_equals($normalised, $needle)) {
                    return $label;
                }
            }
        }

        return self::MEDIA_SOURCE_OTHER;
    }

    protected function casts(): array
    {
        $decimalFields = [
            'paid_amount_usd', 'total_shipping_usd', 'channel_refund_amount_usd', 'shopify_refund_amount_usd',
        ];

        return array_merge(
            array_fill_keys($decimalFields, 'decimal:4'),
            [
                'paid_at' => 'datetime',
                'refunded_at' => 'datetime',
                'order_created_at' => 'datetime',
                'owner_assignment_effective_from' => 'datetime',
                'owner_assignment_resolved_at' => 'datetime',
                'first_fulfilled_at' => 'datetime',
                'paypal_associated_at' => 'datetime',
                'tracking_latest_checkpoint_at' => 'datetime',
                'tracking_registered_at' => 'datetime',
                'tracking_last_checked_at' => 'datetime',
                'tracking_next_sync_at' => 'datetime',
                'manual_delivery_marked_at' => 'datetime',
                'created_at' => 'datetime',
                'updated_at' => 'datetime',
            ],
        );
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(AssistantDomainStore::class, 'assistant_domain_store_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(LogisticsSyncLog::class, 'logistics_order_id');
    }

    public function manualDeliveryCancellations(): HasMany
    {
        return $this->logs()
            ->where('source', 'manual')
            ->where('action', 'manual_delivery_clear')
            ->where('status', 'success');
    }

    public function scopeManualDelivery(Builder $query, string $status): Builder
    {
        return match ($status) {
            'yes' => $query->whereNotNull('manual_delivery_marked_at'),
            'no' => $query->whereNull('manual_delivery_marked_at')->whereDoesntHave('manualDeliveryCancellations'),
            'cancelled' => $query->whereNull('manual_delivery_marked_at')->whereHas('manualDeliveryCancellations'),
            default => $query,
        };
    }

    public function manualDeliveryStatusLabel(): string
    {
        return __(match (true) {
            $this->manual_delivery_marked_at !== null => 'logistics.manual_delivery.label',
            (bool) $this->manual_delivery_was_cancelled => 'logistics.manual_delivery.cancelled_label',
            default => 'logistics.manual_delivery.unmarked',
        });
    }

    public function items(): HasMany
    {
        return $this->hasMany(LogisticsOrderItem::class, 'logistics_order_id');
    }

    public function abnormalRecord(): HasOne
    {
        return $this->hasOne(AbnormalOrderRecord::class, 'logistics_order_id');
    }

    public function refundDetails(): HasMany
    {
        return $this->hasMany(LogisticsRefundDetail::class, 'logistics_order_id');
    }

    public function activeRefundDetails(): HasMany
    {
        return $this->refundDetails()->where('is_void', false);
    }

    public function paypalAccount(): BelongsTo
    {
        return $this->belongsTo(LogisticsPayPalAccount::class, 'paypal_account_id');
    }

    public function paypalRefunds(): HasMany
    {
        return $this->hasMany(LogisticsPayPalRefund::class, 'logistics_order_id');
    }

    public function paypalTransactions(): HasMany
    {
        return $this->hasMany(LogisticsPayPalTransaction::class, 'logistics_order_id');
    }

    public function paypalDisputes(): HasMany
    {
        return $this->hasMany(LogisticsPayPalDispute::class, 'logistics_order_id');
    }

    public function creditCardRefunds(): HasMany
    {
        return $this->hasMany(LogisticsCreditCardRefund::class, 'logistics_order_id');
    }

    public function paymentReferences(): HasMany
    {
        return $this->hasMany(LogisticsOrderPaymentReference::class, 'logistics_order_id');
    }

    /** @return array<string, string> */
    public static function dataStatusOptions(): array
    {
        return [
            self::STATUS_PENDING_AUTHORIZATION => self::STATUS_PENDING_AUTHORIZATION,
            self::STATUS_PENDING_TONGTU => self::STATUS_PENDING_TONGTU,
            self::STATUS_NORMAL => self::STATUS_NORMAL,
            self::STATUS_SKU_EXCEPTION => self::STATUS_SKU_EXCEPTION,
            self::STATUS_TONGTU_NOT_FOUND => self::STATUS_TONGTU_NOT_FOUND,
            self::STATUS_TONGTU_FAILED => self::STATUS_TONGTU_FAILED,
            self::STATUS_SHOPIFY_FAILED => self::STATUS_SHOPIFY_FAILED,
            self::STATUS_STORE_UNMATCHED => self::STATUS_STORE_UNMATCHED,
            self::STATUS_STORE_CONFIG_EXCEPTION => self::STATUS_STORE_CONFIG_EXCEPTION,
        ];
    }

    /** @return array<string, string> */
    public static function trackingStatusOptions(): array
    {
        return [
            self::TRACKING_PENDING => self::TRACKING_PENDING,
            self::TRACKING_SYNCED => self::TRACKING_SYNCED,
            self::TRACKING_EMPTY => self::TRACKING_EMPTY,
            self::TRACKING_NOT_FOUND => self::TRACKING_NOT_FOUND,
            self::TRACKING_FAILED => self::TRACKING_FAILED,
        ];
    }

    /** @return array<string, string> */
    public static function logisticsStatusOptions(): array
    {
        return [
            self::LOGISTICS_PENDING => self::LOGISTICS_PENDING,
            self::LOGISTICS_SHIPPED => self::LOGISTICS_SHIPPED,
            self::LOGISTICS_DELIVERED => self::LOGISTICS_DELIVERED,
            self::LOGISTICS_EXCEPTION => self::LOGISTICS_EXCEPTION,
            self::LOGISTICS_WAITING_QUERY => self::LOGISTICS_WAITING_QUERY,
            self::LOGISTICS_COURIER_UNMATCHED => self::LOGISTICS_COURIER_UNMATCHED,
            self::LOGISTICS_COURIER_UNSUPPORTED => self::LOGISTICS_COURIER_UNSUPPORTED,
            self::LOGISTICS_INFORMATION_RECEIVED => self::LOGISTICS_INFORMATION_RECEIVED,
            self::LOGISTICS_IN_TRANSIT => self::LOGISTICS_IN_TRANSIT,
            self::LOGISTICS_NO_INFORMATION => self::LOGISTICS_NO_INFORMATION,
            self::LOGISTICS_EXPIRED => self::LOGISTICS_EXPIRED,
        ];
    }

    public function logisticsStatusClass(): string
    {
        return match ($this->logistics_status) {
            self::LOGISTICS_SHIPPED, self::LOGISTICS_IN_TRANSIT => 'label-primary',
            self::LOGISTICS_DELIVERED => 'label-success',
            self::LOGISTICS_EXCEPTION => 'label-danger',
            self::LOGISTICS_COURIER_UNSUPPORTED, self::LOGISTICS_COURIER_UNMATCHED, self::LOGISTICS_EXPIRED => 'label-warning',
            default => 'label-default',
        };
    }

    public function statusClass(): string
    {
        return match ($this->data_status) {
            self::STATUS_NORMAL => 'label-success',
            self::STATUS_SKU_EXCEPTION, self::STATUS_TONGTU_FAILED, self::STATUS_SHOPIFY_FAILED,
            self::STATUS_STORE_UNMATCHED, self::STATUS_STORE_CONFIG_EXCEPTION => 'label-danger',
            self::STATUS_TONGTU_NOT_FOUND => 'label-warning',
            default => 'label-default',
        };
    }

    public function trackingStatusClass(): string
    {
        return match ($this->tracking_sync_status) {
            self::TRACKING_SYNCED => 'label-success',
            self::TRACKING_EMPTY, self::TRACKING_NOT_FOUND => 'label-warning',
            self::TRACKING_FAILED => 'label-danger',
            default => 'label-default',
        };
    }

    public function hasFailureRow(): bool
    {
        $dataStatus = trim((string) $this->data_status);
        $logisticsStatus = trim((string) $this->logistics_status);
        $trackingStatus = trim((string) $this->tracking_sync_status);

        return in_array($dataStatus, [
            self::STATUS_SKU_EXCEPTION,
            self::STATUS_TONGTU_NOT_FOUND,
            self::STATUS_TONGTU_FAILED,
            self::STATUS_SHOPIFY_FAILED,
            self::STATUS_STORE_UNMATCHED,
            self::STATUS_STORE_CONFIG_EXCEPTION,
        ], true)
            || $logisticsStatus === self::LOGISTICS_EXCEPTION
            || $trackingStatus === self::TRACKING_FAILED;
    }
}
