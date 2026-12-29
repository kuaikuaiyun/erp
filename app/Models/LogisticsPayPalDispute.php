<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LogisticsPayPalDispute extends Model
{
    private const QUERY_LIFE_CYCLE_STAGE = 'INQUIRY';

    protected $table = 'logistics_paypal_disputes';

    protected $fillable = [
        'logistics_paypal_account_id', 'logistics_order_id', 'dispute_id',
        'disputed_transaction_id', 'reason', 'status', 'dispute_state',
        'life_cycle_stage', 'channel', 'dispute_amount_usd', 'original_amount',
        'currency_code', 'dispute_created_at', 'dispute_updated_at',
        'seller_response_due_at', 'outcome_code', 'raw_payload', 'synced_at',
        'subscription_cancelled', 'add_on_cancelled', 'first_handled_at',
        'first_handled_by', 'first_handled_by_name',
        'event_logistics_status', 'event_tracking_number', 'event_shipped',
        'event_logistics_captured_at',
    ];

    public function __construct(array $attributes = [])
    {
        $this->setConnection(config('admin.database.connection') ?: config('database.default'));
        parent::__construct($attributes);
    }

    protected function casts(): array
    {
        return [
            'dispute_amount_usd' => 'decimal:4',
            'original_amount' => 'decimal:4',
            'dispute_created_at' => 'datetime',
            'dispute_updated_at' => 'datetime',
            'seller_response_due_at' => 'datetime',
            'subscription_cancelled' => 'boolean',
            'add_on_cancelled' => 'boolean',
            'first_handled_at' => 'datetime',
            'event_shipped' => 'boolean',
            'event_logistics_captured_at' => 'datetime',
            'synced_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(LogisticsPayPalAccount::class, 'logistics_paypal_account_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(LogisticsOrder::class, 'logistics_order_id');
    }

    public function refundLinks(): HasMany
    {
        return $this->hasMany(LogisticsPayPalDisputeRefund::class, 'logistics_paypal_dispute_id');
    }

    public function operations(): HasMany
    {
        return $this->hasMany(LogisticsPayPalDisputeOperation::class, 'logistics_paypal_dispute_id');
    }

    public static function typeKeyFor(mixed $channel, mixed $lifeCycleStage = null): string
    {
        $channel = strtoupper(trim((string) ($channel ?? '')));
        $lifeCycleStage = strtoupper(trim((string) ($lifeCycleStage ?? '')));

        if ($channel === 'ALERT') {
            return 'ALERT';
        }

        if ($lifeCycleStage === self::QUERY_LIFE_CYCLE_STAGE) {
            return self::QUERY_LIFE_CYCLE_STAGE;
        }

        return $channel;
    }

    public static function typeLabelFor(mixed $channel, mixed $lifeCycleStage = null): string
    {
        $type = self::typeKeyFor($channel, $lifeCycleStage);

        return $type === self::QUERY_LIFE_CYCLE_STAGE
            ? self::enumLabel('stages', $type, 'unknown_type')
            : self::enumLabel('channels', $type, 'unknown_type');
    }

    public static function reasonLabelFor(mixed $reason): string
    {
        return self::enumLabel('reasons', $reason, 'unknown_reason');
    }

    public static function statusLabelFor(mixed $status): string
    {
        return self::enumLabel('statuses', $status, 'unknown_status');
    }

    public static function outcomeLabelFor(mixed $outcome): string
    {
        return self::enumLabel('outcomes', $outcome, 'unknown_outcome');
    }

    public function typeLabel(): string
    {
        return self::typeLabelFor($this->channel, $this->life_cycle_stage);
    }

    public function reasonLabel(): string
    {
        return self::reasonLabelFor($this->reason);
    }

    public function statusLabel(): string
    {
        return self::statusLabelFor($this->status);
    }

    public function outcomeLabel(): string
    {
        $outcomeCode = strtoupper(trim((string) $this->outcome_code));

        if ($outcomeCode !== '' && $outcomeCode !== 'NONE') {
            if ($outcomeCode === 'RESOLVED_WITH_PAYOUT' && $this->isPaypalRepresentedResolution()) {
                return self::outcomeLabelFor('RESOLVED_SELLER_FAVOUR');
            }
            return self::outcomeLabelFor($outcomeCode);
        }

        return __(match (strtoupper(trim((string) $this->status))) {
            'UNDER_REVIEW' => 'logistics.paypal_dispute.awaiting_ruling',
            'RESOLVED' => 'logistics.paypal_dispute.unknown_outcome',
            default => 'logistics.paypal_dispute.pending_outcome',
        });
    }

    private function isPaypalRepresentedResolution(): bool
    {
        if (strtoupper(trim((string) $this->outcome_code)) !== 'RESOLVED_WITH_PAYOUT') {
            return false;
        }

        $rawPayload = $this->raw_payload;
        if (is_string($rawPayload)) {
            $rawPayload = json_decode($rawPayload, true);
        }
        return strtoupper(trim((string) data_get($rawPayload, 'dispute_outcome.outcome_reason'))) === 'REPRESENTED_BY_PAYPAL';
    }

    public function sellerSettlementDebitSummary(): ?string
    {
        $rawPayload = $this->raw_payload;

        if (is_string($rawPayload)) {
            $rawPayload = json_decode($rawPayload, true);
        }

        if (!is_array($rawPayload)) {
            return null;
        }

        $movements = array_merge(
            is_array($rawPayload['money_movements'] ?? null) ? $rawPayload['money_movements'] : [],
            is_array($rawPayload['fund_movements'] ?? null) ? $rawPayload['fund_movements'] : [],
        );

        $debits = [];
        foreach ($movements as $movement) {
            if (!is_array($movement)) {
                continue;
            }

            $reason = strtoupper(trim((string) ($movement['reason'] ?? '')));
            $type = strtoupper(trim((string) ($movement['type'] ?? '')));
            $party = strtoupper(trim((string) ($movement['affected_party'] ?? $movement['party'] ?? '')));

            if ($reason === 'DISPUTE_SETTLEMENT' && $type === 'DEBIT' && in_array($party, ['SELLER', 'RECEIVER'], true)) {
                $currency = strtoupper(trim((string) data_get($movement, 'amount.currency_code')));
                $amount = trim((string) data_get($movement, 'amount.value'));
                // The same debit can be present in both movement arrays.
                $key = implode('|', [$movement['initiated_time'] ?? '', $currency, $amount]);
                $debits[$key] = $currency !== '' && is_numeric($amount)
                    ? $currency.' '.$amount
                    : __('logistics.paypal_dispute.settlement_debit_amount_unavailable');
            }
        }

        return $debits === [] ? null : implode(' / ', $debits);
    }

    private static function enumLabel(string $group, mixed $value, string $unknownKey): string
    {
        $value = strtoupper(trim((string) ($value ?? '')));
        if ($value === '') {
            return __('logistics.common.not_available');
        }

        $translationKey = 'logistics.paypal_dispute.'.$group.'.'.$value;
        $label = __($translationKey);

        return $label === $translationKey
            ? __('logistics.paypal_dispute.'.$unknownKey)
            : $label;
    }
}
