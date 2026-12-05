@if($order?->manual_delivery_marked_at !== null)
    <span class="label label-info logistics-tag">{{ __('logistics.manual_delivery.label') }}</span>
@elseif($order?->manual_delivery_was_cancelled)
    <span class="label label-default logistics-tag">{{ __('logistics.manual_delivery.cancelled_label') }}</span>
@endif
