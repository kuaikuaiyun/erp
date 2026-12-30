<?php

namespace App\Portals\Logistics;

use App\Models\LogisticsCreditCardRefund;
use App\Models\LogisticsOrder;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CreditCardAnalysisExportService
{
    public function __construct(private readonly CreditCardAnalysisService $analysis) {}

    public function download(Builder $query, string $paymentType = LogisticsCreditCardRefund::CREDIT_CARD): StreamedResponse
    {
        $filename = $paymentType === LogisticsCreditCardRefund::APPLE_PAY ? 'apple-pay-analysis' : 'credit-card-analysis';
        $fields = ['store_id','collection_account','refund_reference','bill_number','customer_email','shopify_order_number',
            'date','order_date','refund_amount','order_amount','category','reason','subscription_type','post_upsell','repurchase',
            'subscription_cancelled','add_on_cancelled','logistics_status','manual_delivery','shipped','tracking_number','tongtu_order_number',
            'sku','product_name','handled','first_handled_at','first_handled_by','latest_note','imported_at','imported_by','handling_progress'];
        if ($paymentType === LogisticsCreditCardRefund::APPLE_PAY) {
            array_splice($fields, 4, 0, ['payment_gateway_order_id']);
        }
        return response()->streamDownload(function () use ($query,$fields,$paymentType): void {
            set_time_limit(0);
            $output = fopen('php://output','wb');
            try {
                fwrite($output,"\xEF\xBB\xBF");
                fputcsv($output, array_map(fn ($key) => __(match ($key) {
                    'manual_delivery' => 'logistics.manual_delivery.export_status',
                    'handling_progress' => 'logistics.common.handling_progress',
                    default => 'credit_card_analysis.fields.'.$key,
                }), $fields), escape: '');
                $query->with(CreditCardAnalysisService::RELATIONS)
                    ->with('order', function ($order) use ($paymentType): void {
                        $order->select(explode(',', CreditCardAnalysisService::ORDER_COLUMNS))
                            ->addSelect('manual_delivery_marked_at')
                            ->withExists('manualDeliveryCancellations as manual_delivery_was_cancelled');
                        if ($paymentType === LogisticsCreditCardRefund::APPLE_PAY) {
                            $order->addSelect('bill_number', 'payment_gateway_order_id')
                                ->with('paymentReferences:id,logistics_order_id,reference_number,reference_type,gateway_order_id');
                        }
                    })
                    ->reorder()->chunkById(300, function ($records) use ($output, $paymentType): void {
                    foreach ($records as $record) {
                        $order = $record->order;
                        $items = $order?->items ?? collect();
                        $shipped = $order && in_array($order->logistics_status,[LogisticsOrder::LOGISTICS_IN_TRANSIT,LogisticsOrder::LOGISTICS_IN_TRANSIT,LogisticsOrder::LOGISTICS_DELIVERED],true);
                        $row = [
                            $order?->store_name,$order?->collectionAccountAlias(),$record->refund_reference,$record->bill_number,$order?->buyer_email,$order?->shopify_order_number,
                            $this->date($record->occurred_at),$this->date($order?->order_created_at),$this->money($record->refund_amount_usd),$this->money($order?->paid_amount_usd),
                            __('credit_card_analysis.categories.'.$this->analysis->category($record->refund_reason)),$record->refund_reason,$order?->subscription_type,
                            $order ? $this->flag($order->is_add_on === '已加购') : '',$order ? $this->flag(filled($order->subscription_origin_order_id)) : '',
                            $this->flag($record->subscription_cancelled),$this->flag($record->add_on_cancelled),$order?->logistics_status,
                            $order?->manualDeliveryStatusLabel() ?? __('logistics.manual_delivery.unmatched_order'), $order ? $this->flag($shipped) : '',
                            $order?->tracking_number,$order?->tongtu_order_number,$items->pluck('tongtu_sku')->filter()->unique()->implode(' | '),
                            $items->map(fn ($item) => $item->tongtu_product_name ?: $item->product_title)->filter()->unique()->implode(' | '),
                            __($record->first_handled_at ? 'credit_card_analysis.handled' : 'credit_card_analysis.unhandled'),
                            $this->date($record->first_handled_at),$record->first_handled_by_name,$this->analysis->latestNote($record),
                            $this->date($record->last_imported_at),$record->imported_by_name,
                            $record->operations->pluck('payload.note')->filter(fn ($note) => filled($note))->implode("\n"),
                        ];
                        if ($paymentType === LogisticsCreditCardRefund::APPLE_PAY) {
                            array_splice($row, 4, 0, [$this->analysis->gatewayOrderId($record)]);
                        }
                        fputcsv($output, array_map([$this,'safeText'],$row), escape: '');
                    }
                });
            } finally { fclose($output); }
        },$filename.'-'.now('Asia/Shanghai')->format('Ymd-His').'.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }

    private function date(mixed $value): string { return $value ? $value->copy()->timezone('Asia/Shanghai')->format('Y-m-d H:i:s') : ''; }
    private function money(mixed $value): string { return $value === null ? '' : number_format((float) $value,2,'.','').' USD'; }
    private function flag(?bool $value): string { return __($value === null ? 'credit_card_analysis.unhandled' : ($value ? 'credit_card_analysis.yes' : 'credit_card_analysis.no')); }
    private function safeText(mixed $value): string
    {
        $value = (string) ($value ?? '');
        return preg_match('/^[\s\x00-\x20]*[=+\-@]/u',$value) || preg_match('/^[\t\r\n]/',$value) ? "'".$value : $value;
    }
}
