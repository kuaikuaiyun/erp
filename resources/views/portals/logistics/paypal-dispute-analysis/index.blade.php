@extends('portal.layout')

@section('page_title', 'Paypal争议分析')

@php
    $origin = rtrim(request()->getSchemeAndHttpHost(), '/');
    $fields = __('logistics.paypal_dispute_analysis.fields');
    $unmatched = __('logistics.paypal_dispute_analysis.unmatched');
    $unrecorded = __('logistics.paypal_dispute_analysis.unrecorded');
    $notAvailable = __('logistics.common.not_available');
    $yes = __('logistics.paypal_dispute_analysis.yes');
    $no = __('logistics.paypal_dispute_analysis.no');
    $text = static fn ($value): string => filled($value) ? (string) $value : $notAvailable;
    $date = static fn ($value): string => $value ? $value->timezone('Asia/Shanghai')->format('Y-m-d H:i:s') : '';
    $flag = static fn ($value): string => $value === null ? __('logistics.paypal_dispute_analysis.unhandled') : ($value ? $yes : $no);
    $amount = static fn ($value, $currency): string => $value === null || $value === '' ? $notAvailable : number_format((float) $value, 2).' '.($currency ?: '');
    $parseMessageTime = static function (mixed $value): ?\Carbon\CarbonImmutable {
        if (!is_string($value) || blank($value)) {
            return null;
        }

        try {
            return \Carbon\CarbonImmutable::parse($value);
        } catch (\Exception) {
            return null;
        }
    };
    $resolutionTime = static function (mixed $timeline): ?string {
        if (!is_array($timeline) || !array_is_list($timeline)) {
            return null;
        }

        $latest = null;
        foreach ($timeline as $event) {
            if (!is_array($event) || ($event['name'] ?? null) !== 'RESOLVED') {
                continue;
            }

            $value = $event['time'] ?? null;
            if (!is_string($value) || !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)\z/i', $value)) {
                return null;
            }

            try {
                $time = new \DateTimeImmutable($value);
            } catch (\Exception) {
                return null;
            }
            if (\DateTimeImmutable::getLastErrors() !== false) {
                return null;
            }
            if ($latest === null || $time > $latest) {
                $latest = $time;
            }
        }

        return $latest?->setTimezone(new \DateTimeZone('Asia/Shanghai'))->format('Y-m-d H:i:s');
    };
    $hasFilters = collect($filters)->except('per_page')->contains(fn ($value) => $value !== '' && $value !== []);
    $disputeStatuses = ['OPEN' => '处理中', 'WAITING_FOR_BUYER_RESPONSE' => '等待买家回复', 'WAITING_FOR_SELLER_RESPONSE' => '等待卖家回复', 'UNDER_REVIEW' => '审核中', 'RESOLVED' => '已解决'];
    $disputeTypes = ['INTERNAL' => '索偿', 'EXTERNAL' => '撤销付款', 'ALERT' => '预警', 'INQUIRY' => '查询'];
    $reasonOptions = __('logistics.paypal_dispute.reasons');
    $outcomeOptions = __('logistics.paypal_dispute.outcomes');
    $logisticsStatuses = \App\Models\LogisticsOrder::logisticsStatusOptions();
    $operationChoice = static function ($value): string {
        if ($value === true || $value === 'yes') return '是';
        if ($value === false || $value === 'no') return '否';

        return '未修改';
    };
@endphp

@push('styles')
<link rel="stylesheet" href="{{ $origin }}/css/frontend-list-template.css?v=20261123-19">
    <link rel="stylesheet" href="{{ $origin }}/assets/erp/logistics.css?v=20261109-1">
    <link rel="stylesheet" href="{{ $origin }}/assets/erp/paypal-dispute-analysis.css?v=20261209-1">
    <link rel="stylesheet" href="{{ $origin }}/assets/erp/logistics-horizontal-slider.css?v=1">
@endpush

@section('content')
    <section class="content-header"><h1>Paypal争议分析 <small>PayPal 争议、订单与物流关联明细</small></h1></section>
    <section class="content paypal-dispute-analysis-page">
        @if(session('success'))<div class="alert alert-success"><i class="fa fa-check-circle"></i> {{ session('success') }}</div>@endif
        <div class="flt pd-list-ui">
<div class="flt-card flt-filter-card logistics-filter-box">
            <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-filter"></i> {{ __('logistics.orders.list.filters') }}</h3></div>
            <div class="box-body">
                <form method="get" action="{{ route('logistics.paypal-dispute-analysis.index') }}" data-logistics-filters data-search-options="{{ __('frontend_list_template.search_options') }}" data-no-options="{{ __('frontend_list_template.no_options') }}" data-clear-choice="{{ __('frontend_list_template.clear_choice') }}" data-selected-options="{{ __('frontend_list_template.selected_options', ['names' => '__names__', 'count' => '__count__']) }}" data-loading="region" data-loading-target="#pd-records" class="logistics-filter-form">
                    <input type="hidden" name="per_page" value="{{ $filters['per_page'] }}">
                    <div class="pd-filter-sections">
                        <div class="pd-filter-section"><h4>基本信息</h4><div class="logistics-filter-grid flt-filter-grid"><div class="logistics-filter-field"><label for="pd-filter-account_id">PP账户</label><select id="pd-filter-account_id" class="form-control" name="account_id" data-filter-searchable><option value="">全部账户</option>@foreach($accounts as $account)<option value="{{ $account->id }}" @selected((string) $filters['account_id'] === (string) $account->id)>{{ $account->account_name }}</option>@endforeach</select></div><div class="logistics-filter-field"><label>事件 / 交易 ID</label><div class="pd-clearable"><input id="paypal-dispute-keyword" class="form-control" name="keyword" value="{{ $filters['keyword'] }}" placeholder="事件ID、交易ID、账户"><button id="paypal-dispute-keyword-clear" class="pd-clear-input" type="button" aria-label="清空事件或交易 ID" title="清空"><i class="fa fa-times"></i></button></div></div><div class="logistics-filter-field"><label for="pd-filter-matched">订单关联</label><select id="pd-filter-matched" class="form-control" name="matched"><option value="">全部</option><option value="yes" @selected($filters['matched'] === 'yes')>已匹配</option><option value="no" @selected($filters['matched'] === 'no')>未匹配</option></select></div></div></div>
                        <div class="pd-filter-section"><div class="logistics-filter-grid flt-filter-grid"><div class="logistics-filter-field"><label>客户邮箱</label><input class="form-control" name="customer_email" value="{{ $filters['customer_email'] }}" placeholder="输入客户邮箱"></div></div></div>
                        <div class="pd-filter-section"><h4>金额信息</h4><div class="logistics-filter-grid flt-filter-grid"><div class="logistics-filter-field pd-amount-range"><label>申诉金额</label><div><input class="form-control" type="number" step="0.01" min="0" name="dispute_amount_min" value="{{ $filters['dispute_amount_min'] }}" placeholder="最低"><span>至</span><input class="form-control" type="number" step="0.01" min="0" name="dispute_amount_max" value="{{ $filters['dispute_amount_max'] }}" placeholder="最高"></div></div><div class="logistics-filter-field pd-amount-range"><label>订单金额</label><div><input class="form-control" type="number" step="0.01" min="0" name="order_amount_min" value="{{ $filters['order_amount_min'] }}" placeholder="最低"><span>至</span><input class="form-control" type="number" step="0.01" min="0" name="order_amount_max" value="{{ $filters['order_amount_max'] }}" placeholder="最高"></div></div><div class="logistics-filter-field pd-amount-range"><label>退款金额（单笔）</label><div><input class="form-control" type="number" step="0.01" min="0" name="refund_amount_min" value="{{ $filters['refund_amount_min'] }}" placeholder="最低"><span>至</span><input class="form-control" type="number" step="0.01" min="0" name="refund_amount_max" value="{{ $filters['refund_amount_max'] }}" placeholder="最高"></div></div><div class="logistics-filter-field"><label for="pd-filter-currency">币种</label><select id="pd-filter-currency" class="form-control" name="currency"><option value="">全部币种</option>@foreach($currencies as $currency)<option value="{{ $currency }}" @selected($filters['currency'] === $currency)>{{ $currency }}</option>@endforeach</select></div></div></div>
                        <div class="pd-filter-section"><h4>订阅、纠纷与处理</h4><div class="logistics-filter-grid flt-filter-grid"><div class="logistics-filter-field"><label for="pd-filter-subscription_type">订阅/定期</label><select id="pd-filter-subscription_type" class="form-control" name="subscription_type[]" multiple data-filter-searchable><option value="" disabled>全部</option>@foreach($subscriptionTypes as $subscriptionType)<option value="{{ $subscriptionType }}" @selected(in_array($subscriptionType, $filters['subscription_type'], true))>{{ $subscriptionType }}</option>@endforeach</select></div><div class="logistics-filter-field"><label for="pd-filter-post_upsell">PostUpsell</label><select id="pd-filter-post_upsell" class="form-control" name="post_upsell"><option value="">全部</option><option value="yes" @selected($filters['post_upsell'] === 'yes')>是</option><option value="no" @selected($filters['post_upsell'] === 'no')>否</option></select></div><div class="logistics-filter-field"><label for="pd-filter-repurchase">是否复购单</label><select id="pd-filter-repurchase" class="form-control" name="repurchase"><option value="">全部</option><option value="yes" @selected($filters['repurchase'] === 'yes')>是</option><option value="no" @selected($filters['repurchase'] === 'no')>否</option></select></div><div class="logistics-filter-field"><label for="pd-filter-subscription_cancelled">取消订阅</label><select id="pd-filter-subscription_cancelled" class="form-control" name="subscription_cancelled"><option value="">全部</option><option value="yes" @selected($filters['subscription_cancelled'] === 'yes')>是</option><option value="no" @selected($filters['subscription_cancelled'] === 'no')>否</option></select></div><div class="logistics-filter-field"><label for="pd-filter-add_on_cancelled">取消加购</label><select id="pd-filter-add_on_cancelled" class="form-control" name="add_on_cancelled"><option value="">全部</option><option value="yes" @selected($filters['add_on_cancelled'] === 'yes')>是</option><option value="no" @selected($filters['add_on_cancelled'] === 'no')>否</option></select></div><div class="logistics-filter-field"><label for="pd-filter-type">类型</label><select id="pd-filter-type" class="form-control" name="type"><option value="">全部类型</option>@foreach($disputeTypes as $key => $label)<option value="{{ $key }}" @selected($filters['type'] === $key)>{{ $label }}</option>@endforeach</select></div><div class="logistics-filter-field"><label for="pd-filter-reason">纠纷理由</label><select id="pd-filter-reason" class="form-control" name="reason" data-filter-searchable><option value="">全部理由</option>@foreach($reasonOptions as $key => $label)<option value="{{ $key }}" @selected($filters['reason'] === $key)>{{ $label }}</option>@endforeach</select></div><div class="logistics-filter-field"><label for="pd-filter-outcome">解决方案</label><select id="pd-filter-outcome" class="form-control" name="outcome" data-filter-searchable><option value="">全部方案</option>@foreach($outcomeOptions as $key => $label)<option value="{{ $key }}" @selected($filters['outcome'] === $key)>{{ $label }}</option>@endforeach</select></div><div class="logistics-filter-field"><label for="pd-filter-status">状态</label><select id="pd-filter-status" class="form-control" name="status" data-filter-searchable><option value="">全部状态</option>@foreach($disputeStatuses as $key => $label)<option value="{{ $key }}" @selected($filters['status'] === $key)>{{ $label }}</option>@endforeach</select></div><div class="logistics-filter-field"><label for="pd-filter-handled">人工处理</label><select id="pd-filter-handled" class="form-control" name="handled"><option value="">全部</option><option value="yes" @selected($filters['handled'] === 'yes')>已处理</option><option value="no" @selected($filters['handled'] === 'no')>未处理</option></select></div></div></div>
                        <div class="pd-filter-section"><h4>物流与商品</h4><div class="logistics-filter-grid flt-filter-grid"><div class="logistics-filter-field"><label for="pd-filter-shipped">是否发货</label><select id="pd-filter-shipped" class="form-control" name="shipped"><option value="">全部</option><option value="yes" @selected($filters['shipped'] === 'yes')>是</option><option value="no" @selected($filters['shipped'] === 'no')>否</option></select></div><div class="logistics-filter-field"><label for="pd-filter-logistics_status">物流状态</label><select id="pd-filter-logistics_status" class="form-control" name="logistics_status"><option value="">全部状态</option>@foreach($logisticsStatuses as $key => $label)<option value="{{ $key }}" @selected($filters['logistics_status'] === $key)>{{ $label }}</option>@endforeach</select></div>
                        <div class="logistics-filter-field">
                            <label for="pd-filter-manual-delivery">{{ __('logistics.manual_delivery.label') }}</label>
                            <select id="pd-filter-manual-delivery" class="form-control" name="manual_delivery">
                                <option value="">{{ __('logistics.common.all') }}</option>
                                @foreach(\App\Models\LogisticsOrder::MANUAL_DELIVERY_FILTERS as $value => $label)
                                    <option value="{{ $value }}" @selected($filters['manual_delivery'] === $value)>{{ __('logistics.manual_delivery.'.$label) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="logistics-filter-field"><label>物流单号</label><input class="form-control" name="tracking_number" value="{{ $filters['tracking_number'] }}" placeholder="输入物流单号"></div><div class="logistics-filter-field"><label>通途订单号</label><input class="form-control" name="tongtu_order_number" value="{{ $filters['tongtu_order_number'] }}" placeholder="输入通途订单号"></div><div class="logistics-filter-field"><label>通途 SKU / 中文品名</label><input class="form-control" name="item_keyword" value="{{ $filters['item_keyword'] }}" placeholder="输入SKU或中文品名"></div></div></div>
                        <div class="pd-filter-section"><div class="logistics-filter-grid flt-filter-grid"><div class="logistics-filter-field"><label for="paypal-dispute-note">{{ __('logistics.paypal_dispute_analysis.note_filter') }}</label><input id="paypal-dispute-note" class="form-control" name="note" value="{{ $filters['note'] }}" placeholder="{{ __('logistics.paypal_dispute_analysis.note_placeholder') }}"></div></div></div>
                        <div class="pd-filter-date-row"><div class="logistics-filter-field logistics-date-range"><label>发起日期</label><div><input type="date" class="form-control" name="date_from" value="{{ $filters['date_from'] }}"><span>至</span><input type="date" class="form-control" name="date_to" value="{{ $filters['date_to'] }}"></div></div><div class="logistics-filter-field logistics-date-range"><label>首次处理日期</label><div><input type="date" class="form-control" name="handled_from" value="{{ $filters['handled_from'] }}"><span>至</span><input type="date" class="form-control" name="handled_to" value="{{ $filters['handled_to'] }}"></div></div><div class="logistics-filter-field logistics-date-range"><label>下单日期</label><div><input type="date" class="form-control" name="order_from" value="{{ $filters['order_from'] }}"><span>至</span><input type="date" class="form-control" name="order_to" value="{{ $filters['order_to'] }}"></div></div></div>
                    </div>
                    <div class="flt-filter-actions"><button class="flt-btn flt-primary" type="submit"><i class="fa fa-search"></i> {{ __('logistics.common.search') }}</button>@if($hasFilters)<a class="flt-btn" href="{{ route('logistics.paypal-dispute-analysis.index', ['per_page' => $filters['per_page']]) }}">{{ __('logistics.common.reset') }}</a>@endif</div>
                </form>
            </div>
        </div>

        <div class="flt-card flt-records" id="pd-records">
            <div class="flt-toolbar">
                <div class="flt-selection">{{ __('frontend_list_template.records', ['count' => $disputes->total()]) }}</div>
                <div class="flt-toolbar-actions"><button class="flt-btn flt-primary" type="button" data-toggle="modal" data-target="#paypal-dispute-export-modal"><i class="fa fa-download" aria-hidden="true"></i> {{ __('logistics.common.export') }}</button></div>
            </div>
            <div id="paypal-dispute-table-scroll" class="box-body table-responsive no-padding flt-table-scroll paypal-dispute-scroll" data-logistics-list-scrollbars tabindex="0">
                <table class="table table-hover logistics-table paypal-dispute-table">
                    <thead><tr><th class="pd-dispute-select-cell"><input id="paypal-dispute-check-all" type="checkbox" aria-label="全选当前页"></th><th>基本信息</th><th>订单信息</th><th>客户留言</th><th>金额信息</th><th>订阅信息</th><th>纠纷信息</th><th>物流信息</th><th>商品信息</th><th>处理结果</th><th>操作</th></tr></thead>
                    <tbody>@forelse($disputes as $dispute)
                        @php
                            $order = $dispute->order;
                            $payment = $transactions->get((int) $dispute->logistics_paypal_account_id.'|'.trim((string) $dispute->disputed_transaction_id));
                            $orderAmount = $payment?->original_amount ?? $order?->paid_amount_usd;
                            $orderCurrency = $payment?->currency_code ?? ($orderAmount !== null ? 'USD' : '');
                            $refunds = $dispute->refundLinks->map(fn ($link) => $link->refund)->filter();
                            $refundCurrency = $refunds->pluck('currency_code')->filter()->unique()->count() === 1 ? $refunds->pluck('currency_code')->filter()->first() : '';
                            $refundAmount = $refunds->sum(fn ($refund) => (float) ($refund->original_amount ?? $refund->refund_amount_usd ?? 0));
                            $items = $order?->items ?? collect();
                            $latestOperation = $dispute->operations->first(fn ($operation) => filled($operation->payload['note'] ?? null));
                            $latestNote = $latestOperation ? ($latestOperation->payload['note'] ?? null) : null;
                            $rawPayload = json_decode((string) $dispute->raw_payload, true);
                            $isResolved = strtoupper((string) $dispute->status) === 'RESOLVED';
                            $resolvedTime = $isResolved ? $resolutionTime($rawPayload['timeline'] ?? null) : null;
                            $buyerMessages = collect($rawPayload['messages'] ?? [])
                                ->filter(static fn ($message) => is_array($message)
                                    && is_string($message['posted_by'] ?? null)
                                    && strtoupper(trim($message['posted_by'])) === 'BUYER'
                                    && is_string($message['content'] ?? null) && filled($message['content']))
                                ->map(static fn (array $message) => [
                                    'content' => $message['content'],
                                    'time' => $parseMessageTime($message['time_posted'] ?? null),
                                    'is_note' => false,
                                ]);
                            $buyerNotes = collect($rawPayload['evidences'] ?? [])
                                ->filter(static fn ($evidence) => is_array($evidence)
                                    && ($evidence['source'] ?? null) === 'SUBMITTED_BY_BUYER'
                                    && is_string($evidence['notes'] ?? null) && filled($evidence['notes']))
                                ->map(static fn (array $evidence) => [
                                    'content' => $evidence['notes'],
                                    'time' => $parseMessageTime($evidence['date'] ?? null),
                                    'is_note' => true,
                                ]);
                            $buyerEntries = $buyerMessages->concat($buyerNotes)
                                ->sortBy(static fn (array $entry) => $entry['time']?->format('U.u') ?? INF, SORT_NUMERIC);
                        @endphp
                        <tr data-logistics-handling-row="{{ $dispute->id }}" class="{{ $isResolved ? 'pd-dispute-resolved' : '' }}">
                            <td class="pd-dispute-select-cell"><input class="paypal-dispute-check" type="checkbox" value="{{ $dispute->id }}" aria-label="选择事件 {{ $dispute->dispute_id }}"></td>
                            <td><dl class="pd-block">
                                <dt>{{ $fields['account'] }}</dt><dd>{{ $text($dispute->account?->account_name) }}</dd>
                                <dt>{{ __('logistics.orders.list.field_collection_account') }}：</dt><dd>{{ $text($order?->collectionAccountAlias()) }}</dd>
                                <dt>{{ $fields['dispute_id'] }}</dt><dd>
                                    <span class="pd-mono">{{ $text($dispute->dispute_id) }}</span>
                                    <button class="pd-copy-button" type="button" data-copy-value="{{ $dispute->dispute_id }}" title="{{ __('logistics.paypal_dispute_analysis.copy_dispute_id') }}" aria-label="{{ __('logistics.paypal_dispute_analysis.copy_dispute_id') }}"><i class="fa fa-copy"></i></button>
                                </dd>
                                <dt>{{ $fields['transaction_id'] }}</dt><dd>
                                    <span class="pd-mono">{{ $text($dispute->disputed_transaction_id) }}</span>
                                    <button class="pd-copy-button" type="button" data-copy-value="{{ $dispute->disputed_transaction_id }}" title="{{ __('logistics.paypal_dispute_analysis.copy_transaction_id') }}" aria-label="{{ __('logistics.paypal_dispute_analysis.copy_transaction_id') }}"><i class="fa fa-copy"></i></button>
                                </dd>
                            </dl></td>
                            <td><dl class="pd-block">
                                <dt>{{ $fields['customer_email'] }}</dt>
                                <dd>
                                    <span class="pd-copyable-email">
                                        <span>{{ $text($order?->buyer_email ?: $unmatched) }}</span>
                                        @if(filled($order?->buyer_email))
                                            <button class="pd-copy-button" type="button" data-copy-value="{{ trim($order->buyer_email) }}" title="{{ __('logistics.common.copy_customer_email') }}" aria-label="{{ __('logistics.common.copy_customer_email') }}"><i class="fa fa-copy" aria-hidden="true"></i></button>
                                        @endif
                                    </span>
                                </dd>
                                <dt>{{ $fields['dispute_date'] }}</dt><dd>{{ $date($dispute->dispute_created_at) ?: $notAvailable }}</dd>
                                <dt>{{ $fields['order_date'] }}</dt><dd>{{ $date($order?->order_created_at) ?: $unmatched }}</dd>
                                <dt>{{ $fields['resolution'] }}</dt><dd>
                                    @if($resolvedTime !== null)
                                        {{ __('logistics.paypal_dispute_analysis.resolved_with_time', ['time' => $resolvedTime]) }}
                                    @elseif($isResolved)
                                        {{ __('logistics.paypal_dispute_analysis.resolved') }}
                                    @else
                                        {{ __('logistics.paypal_dispute_analysis.unresolved') }}
                                    @endif
                                </dd>
                            </dl></td>
                            <td class="pd-customer-message-cell">
                                <div class="pd-customer-messages">
                                    @forelse($buyerEntries as $entry)
                                        <div class="pd-customer-message">
                                            <div class="pd-customer-message-head">
                                                <b>{{ $entry['is_note'] ? __('logistics.paypal_dispute_analysis.buyer_note') : __('logistics.paypal_dispute_analysis.buyer_message', ['number' => $loop->iteration]) }}</b>
                                                @if($entry['time'] !== null)
                                                    <time datetime="{{ $entry['time']->toIso8601String() }}">{{ $date($entry['time']) }}</time>
                                                @endif
                                            </div>
                                            <div class="pd-customer-message-content">{{ $entry['content'] }}</div>
                                        </div>
                                    @empty
                                        <span class="pd-customer-messages-empty">{{ __('logistics.paypal_dispute_analysis.no_buyer_messages') }}</span>
                                    @endforelse
                                </div>
                            </td>
                            <td><dl class="pd-block">
                                <dt>{{ $fields['dispute_amount'] }}</dt><dd>{{ $amount($dispute->original_amount ?? $dispute->dispute_amount_usd, $dispute->currency_code) }}</dd>
                                <dt>{{ $fields['order_amount'] }}</dt><dd>{{ $amount($orderAmount, $orderCurrency) }}</dd>
                                <dt>{{ $fields['refund_amount'] }}</dt><dd>{{ $refunds->isEmpty() ? $notAvailable : $amount($refundAmount, $refundCurrency) }}</dd>
                                <dt>{{ $fields['dispute_fee'] }}</dt><dd>{{ $notAvailable }}</dd>
                            </dl></td>
                            <td><dl class="pd-block">
                                <dt>{{ $fields['subscription_type'] }}</dt><dd>{{ $text($order?->subscription_type ?: $unmatched) }}</dd>
                                <dt>{{ $fields['post_upsell'] }}</dt><dd>{{ $order ? ($order->is_add_on === '已加购' ? $yes : $no) : $unmatched }}</dd>
                                <dt>{{ $fields['repurchase'] }}</dt><dd>{{ $order ? (filled($order->subscription_origin_order_id) ? $yes : $no) : $unmatched }}</dd>
                                <dt>{{ $fields['subscription_cancelled'] }}</dt><dd class="pd-manual">{{ $flag($dispute->subscription_cancelled) }}</dd>
                                <dt>{{ $fields['add_on_cancelled'] }}</dt><dd class="pd-manual">{{ $flag($dispute->add_on_cancelled) }}</dd>
                            </dl></td>
                            <td><dl class="pd-block">
                                <dt>{{ $fields['type'] }}</dt><dd>{{ $dispute->typeLabel() }}</dd>
                                <dt>{{ $fields['reason'] }}</dt><dd>{{ $dispute->reasonLabel() }}</dd>
                            </dl></td>
                            <td><dl class="pd-block">
                                <dt>{{ $fields['event_logistics_status'] }}</dt><dd>{{ $dispute->event_logistics_captured_at ? $text($dispute->event_logistics_status ?: __('logistics.paypal_dispute_analysis.pending_shipment')) : $unrecorded }}</dd>
                                <dt>{{ $fields['event_shipped'] }}</dt><dd>{{ $dispute->event_logistics_captured_at ? ($dispute->event_shipped ? $yes : $no) : $unrecorded }}</dd>
                                <dt>{{ $fields['event_tracking_number'] }}</dt><dd class="pd-mono">{{ $dispute->event_logistics_captured_at ? $text($dispute->event_tracking_number ?: __('logistics.paypal_dispute_analysis.no_tracking_number')) : $unrecorded }}</dd>
                                <dt class="pd-field-divider">{{ $fields['logistics_status'] }}</dt>
                                <dd class="pd-field-divider">
                                    {{ $text($order?->logistics_status ?: $unmatched) }}
                                    @include('portals.logistics.orders.partials.manual-delivery-label', ['order' => $order])
                                </dd>
                                <dt>{{ $fields['shipped'] }}</dt><dd>{{ $order ? (in_array($order->logistics_status, [\App\Models\LogisticsOrder::LOGISTICS_IN_TRANSIT, \App\Models\LogisticsOrder::LOGISTICS_DELIVERED, \App\Models\LogisticsOrder::LOGISTICS_IN_TRANSIT], true) ? $yes : $no) : $unmatched }}</dd>
                                <dt>{{ $fields['tracking_number'] }}</dt><dd class="pd-mono">{{ $text($order?->tracking_number ?: $unmatched) }}</dd>
                            </dl></td>
                            <td><dl class="pd-block">
                                <dt>{{ $fields['tongtu_order_number'] }}</dt><dd>{{ $text($order?->tongtu_order_number ?: $unmatched) }}</dd>
                                @forelse($items as $item)
                                    <dt class="pd-field-divider">{{ $fields['tongtu_sku'] }}</dt><dd class="pd-field-divider">{{ $text($item->tongtu_sku) }}</dd>
                                    <dt>{{ $fields['product_name'] }}</dt><dd>{{ $text($item->tongtu_product_name ?: $item->product_title) }}</dd>
                                @empty
                                    <dt class="pd-field-divider">{{ $fields['tongtu_sku'] }}</dt><dd class="pd-field-divider">{{ $unmatched }}</dd>
                                    <dt>{{ $fields['product_name'] }}</dt><dd>{{ $unmatched }}</dd>
                                @endforelse
                            </dl></td>
                            <td><dl class="pd-block">
                                <dt>{{ $fields['outcome'] }}</dt><dd>{{ $dispute->outcomeLabel() }}</dd>
                                <dt>{{ $fields['status'] }}</dt><dd>{{ $dispute->statusLabel() }}</dd>
                                @if(($settlementDebit = $dispute->sellerSettlementDebitSummary()) !== null)
                                    <dt>{{ __('logistics.paypal_dispute.settlement_debit') }}：</dt><dd>{{ $settlementDebit }}</dd>
                                @endif
                                @if($dispute->first_handled_by_name)
                                    <dt>{{ $fields['first_handler'] }}</dt><dd>{{ $dispute->first_handled_by_name }}</dd>
                                @endif
                                @if(filled($latestNote))
                                    <dt class="pd-field-divider">{{ $fields['latest_note'] }}</dt><dd class="pd-field-divider pd-latest-note">{{ $latestNote }}</dd>
                                @endif
                            </dl></td>
                            <td><button class="btn btn-primary btn-sm" type="button" data-toggle="modal" data-target="#handle-dispute-{{ $dispute->id }}" data-logistics-handling-open><i class="fa fa-pencil"></i> 处理 / 查看</button><button class="pd-operation-history-link" type="button" data-toggle="modal" data-target="#dispute-history-{{ $dispute->id }}">{{ $dispute->operations->count() }} 条处理记录</button></td>
                        </tr>
                    @empty<tr><td colspan="11" class="text-center text-muted">暂无 PayPal 争议记录</td></tr>@endforelse</tbody>
                </table>
            </div>
            @if($disputes->isNotEmpty())
                <input class="logistics-horizontal-slider" type="range" min="0" max="0" value="0" aria-controls="paypal-dispute-table-scroll" aria-label="{{ __('logistics.paypal_dispute_analysis.horizontal_scroll') }}" hidden>
            @endif
            <div class="flt-pagination pd-pagination">
                <span class="pd-pagination-summary">{{ __('logistics.orders.list.page_summary', ['first' => $disputes->firstItem() ?? 0, 'last' => $disputes->lastItem() ?? 0, 'total' => $disputes->total()]) }}</span>
                <div class="pd-pagination-actions">
                    <form method="get" action="{{ route('logistics.paypal-dispute-analysis.index') }}" data-loading="region" data-loading-target="#pd-records">
                        @foreach ($filters as $filterName => $filterValue)
                            @if ($filterName !== 'per_page')
                                @foreach ((array) $filterValue as $value)
                                    <input type="hidden" name="{{ $filterName }}{{ is_array($filterValue) ? '[]' : '' }}" value="{{ $value }}">
                                @endforeach
                            @endif
                        @endforeach
                        <label>{{ __('logistics.orders.list.per_page') }}
                            <select name="per_page" onchange="this.form.submit()">
                                @foreach ([20, 50, 100] as $option)
                                    <option value="{{ $option }}" @selected($filters['per_page'] === $option)>{{ $option }}</option>
                                @endforeach
                            </select>
                        </label>
                    </form>
                    <nav class="pd-page-links" aria-label="{{ __('logistics.orders.list.pagination') }}">
                        @if ($disputes->previousPageUrl())
                            <a class="flt-btn" href="{{ $disputes->previousPageUrl() }}" data-loading="region" data-loading-target="#pd-records">{{ __('logistics.orders.list.previous') }}</a>
                        @else
                            <button class="flt-btn" type="button" disabled>{{ __('logistics.orders.list.previous') }}</button>
                        @endif
                        <span>{{ $disputes->currentPage() }} / {{ $disputes->lastPage() }}</span>
                        @if ($disputes->nextPageUrl())
                            <a class="flt-btn" href="{{ $disputes->nextPageUrl() }}" data-loading="region" data-loading-target="#pd-records">{{ __('logistics.orders.list.next') }}</a>
                        @else
                            <button class="flt-btn" type="button" disabled>{{ __('logistics.orders.list.next') }}</button>
                        @endif
                    </nav>
                    <form method="get" action="{{ route('logistics.paypal-dispute-analysis.index') }}" data-loading="region" data-loading-target="#pd-records">
                        @foreach ($filters as $filterName => $filterValue)
                            @foreach ((array) $filterValue as $value)
                                <input type="hidden" name="{{ $filterName }}{{ is_array($filterValue) ? '[]' : '' }}" value="{{ $value }}">
                            @endforeach
                        @endforeach
                        <label><span class="flt-sr-only">{{ __('logistics.orders.list.page') }}</span><input type="number" name="page" min="1" max="{{ $disputes->lastPage() }}" required placeholder="{{ __('logistics.orders.list.page') }}"></label>
                        <button type="submit" class="flt-btn flt-primary">{{ __('logistics.orders.list.jump') }}</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

        <div class="modal fade" id="paypal-dispute-export-modal" tabindex="-1" role="dialog" aria-labelledby="paypal-dispute-export-title">
            <div class="modal-dialog" role="document"><form id="paypal-dispute-export-form" class="modal-content" method="post" action="{{ route('logistics.paypal-dispute-analysis.export') }}" data-loading="download">
                @csrf
                @foreach ($filters as $name => $filterValue)
                    @foreach ((array) $filterValue as $value)
                        <input type="hidden" name="{{ $name }}{{ is_array($filterValue) ? '[]' : '' }}" value="{{ $value }}">
                    @endforeach
                @endforeach
                <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="关闭"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="paypal-dispute-export-title"><i class="fa fa-download"></i> 导出 Paypal 争议分析</h4></div>
                <div class="modal-body">
                    <div class="alert alert-info logistics-export-notice"><i class="fa fa-info-circle"></i> 导出文件包含当前争议分析展示字段，请仅在受控环境中使用和保管。</div>
                    <h5 class="logistics-modal-section-title">导出范围</h5>
                    <label class="logistics-export-scope"><input type="radio" name="scope" value="selected" checked> <strong>导出当前页已选记录</strong><small id="paypal-dispute-selected-count">当前已选择 0 条记录。</small></label>
                    <label class="logistics-export-scope"><input type="radio" name="scope" value="filtered"> <strong>导出当前筛选结果全部记录</strong><small>当前筛选结果共 {{ $disputes->total() }} 条记录。</small></label>
                    <div id="paypal-dispute-selected-inputs"></div>
                    @error('scope')<p class="text-danger m-t-sm"><i class="fa fa-exclamation-circle"></i> {{ $message }}</p>@enderror
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">取消</button><button type="submit" class="btn btn-primary"><i class="fa fa-download"></i> 确认导出</button></div>
            </form></div>
        </div>

        @foreach($disputes as $dispute)
            <div class="modal fade" id="handle-dispute-{{ $dispute->id }}" tabindex="-1"><div class="modal-dialog"><form class="modal-content" method="post" action="{{ route('logistics.paypal-dispute-analysis.handle', $dispute) }}" data-logistics-handling-form="{{ $dispute->id }}">@csrf
                <div class="modal-header"><button type="button" class="close" data-dismiss="modal">×</button><h4 class="modal-title">处理争议：{{ $dispute->dispute_id }}</h4></div>
                @php
                    $latestOperation = $dispute->operations->first(fn ($operation) => filled($operation->payload['note'] ?? null));
                    $latestNote = $latestOperation ? ($latestOperation->payload['note'] ?? '') : '';
                @endphp
                <div class="modal-body"><input type="hidden" name="return_to" value="{{ request()->fullUrl() }}"><p class="text-muted">首次保存人工处理信息时，系统自动写入首次处理日期和操作人，之后不会覆盖。</p><div class="form-group"><label>是否取消订阅</label><select class="form-control" name="subscription_cancelled"><option value="">不修改</option><option value="yes" @selected($dispute->subscription_cancelled === true)>是</option><option value="no" @selected($dispute->subscription_cancelled === false)>否</option></select></div><div class="form-group"><label>是否取消加购</label><select class="form-control" name="add_on_cancelled"><option value="">不修改</option><option value="yes" @selected($dispute->add_on_cancelled === true)>是</option><option value="no" @selected($dispute->add_on_cancelled === false)>否</option></select></div><div class="form-group"><label>处理备注</label><textarea class="form-control" rows="3" name="note" maxlength="1000" placeholder="可选，保存后写入处理记录">{{ $latestNote }}</textarea></div></div>
                <div class="modal-footer"><button class="btn btn-default" type="button" data-dismiss="modal">关闭</button><button class="btn btn-primary" type="submit">保存处理信息</button></div>
            </form></div></div>
            <div class="modal fade" id="dispute-history-{{ $dispute->id }}" tabindex="-1"><div class="modal-dialog modal-lg"><div class="modal-content">
                <div class="modal-header"><button type="button" class="close" data-dismiss="modal">×</button><h4 class="modal-title">处理历史 <small>事件 ID：{{ $dispute->dispute_id }}</small></h4></div>
                <div class="modal-body pd-history-modal-body"><div class="table-responsive"><table class="table pd-history-table"><thead><tr><th>处理时间</th><th>操作人</th><th>是否取消订阅</th><th>是否取消加购</th><th>处理备注</th></tr></thead><tbody>@forelse($dispute->operations as $operation)<tr><td>{{ $date($operation->created_at) }}</td><td>{{ $operation->operator_name ?: '系统' }}</td><td>{{ $operationChoice($operation->payload['subscription_cancelled'] ?? null) }}</td><td>{{ $operationChoice($operation->payload['add_on_cancelled'] ?? null) }}</td><td class="pd-history-note">{{ filled($operation->payload['note'] ?? null) ? $operation->payload['note'] : '未填写备注' }}</td></tr>@empty<tr><td colspan="5" class="text-center text-muted">暂无处理历史</td></tr>@endforelse</tbody></table></div></div>
                <div class="modal-footer"><button class="btn btn-default" type="button" data-dismiss="modal">关闭</button></div>
            </div></div></div>
        @endforeach
    </section>
@endsection

@push('scripts')
    <script src="{{ $origin }}/assets/erp/logistics-list-scrollbars.js?v=5" defer></script>
    <script src="{{ $origin }}/assets/erp/logistics-horizontal-slider.js?v=1" defer></script>
<script src="{{ $origin }}/assets/erp/shopify-orders-filters.js?v=7" defer></script>
<script>
    (function () {
        var form = document.getElementById('paypal-dispute-export-form');
        var selectAll = document.getElementById('paypal-dispute-check-all');
        var selectedInputs = document.getElementById('paypal-dispute-selected-inputs');
        var selectedCount = document.getElementById('paypal-dispute-selected-count');
        var keyword = document.getElementById('paypal-dispute-keyword');
        var clearKeyword = document.getElementById('paypal-dispute-keyword-clear');

        if (keyword && clearKeyword) {
            var refreshKeywordClear = function () { clearKeyword.classList.toggle('is-visible', keyword.value.length > 0); };
            keyword.addEventListener('input', refreshKeywordClear);
            clearKeyword.addEventListener('click', function () { keyword.value = ''; keyword.focus(); refreshKeywordClear(); });
            refreshKeywordClear();
        }

        function copyText(value) {
            if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(value);
            return new Promise(function (resolve, reject) {
                var helper = document.createElement('textarea');
                helper.value = value; helper.setAttribute('readonly', ''); helper.style.position = 'fixed'; helper.style.opacity = '0';
                document.body.appendChild(helper); helper.select();
                try { document.execCommand('copy') ? resolve() : reject(); } catch (error) { reject(error); }
                document.body.removeChild(helper);
            });
        }
        document.addEventListener('click', function (event) {
            var button = event.target.closest('.pd-copy-button');
            if (!button) return;
            var value = button.getAttribute('data-copy-value') || '';
            if (!value) return;
            var icon = button.querySelector('.fa');
            copyText(value).then(function () {
                button.classList.add('is-copied'); button.title = @json(__('logistics.common.copied'));
                if (icon) { icon.classList.remove('fa-copy'); icon.classList.add('fa-check'); }
                window.setTimeout(function () { button.classList.remove('is-copied'); button.title = button.getAttribute('aria-label'); if (icon) { icon.classList.remove('fa-check'); icon.classList.add('fa-copy'); } }, 1200);
            }).catch(function () { button.title = @json(__('logistics.common.copy_failed')); });
        });

        if (!form || !selectAll || !selectedInputs || !selectedCount) return;

        function checks() { return Array.prototype.slice.call(document.querySelectorAll('.paypal-dispute-check')); }
        function selected() { return checks().filter(function (item) { return item.checked; }); }
        function refresh() {
            var selectedItems = selected();
            selectedCount.textContent = '当前已选择 ' + selectedItems.length + ' 条记录。';
            selectAll.checked = checks().length > 0 && selectedItems.length === checks().length;
            selectAll.indeterminate = selectedItems.length > 0 && selectedItems.length < checks().length;
            form.querySelector('input[name="scope"][value="selected"]').disabled = selectedItems.length === 0;
            if (selectedItems.length === 0) form.querySelector('input[name="scope"][value="filtered"]').checked = true;
        }
        selectAll.addEventListener('change', function () { checks().forEach(function (item) { item.checked = selectAll.checked; }); refresh(); });
        document.addEventListener('change', function (event) { if (event.target.classList.contains('paypal-dispute-check')) refresh(); });
        form.addEventListener('submit', function (event) {
            selectedInputs.innerHTML = '';
            if (form.querySelector('input[name="scope"]:checked').value !== 'selected') return;
            var selectedItems = selected();
            if (selectedItems.length === 0) { event.preventDefault(); refresh(); return; }
            selectedItems.forEach(function (item) { var input = document.createElement('input'); input.type = 'hidden'; input.name = 'selected_ids[]'; input.value = item.value; selectedInputs.appendChild(input); });
        });
        if (window.jQuery) $('#paypal-dispute-export-modal').on('show.bs.modal', refresh);
        refresh();
        @if($errors->has('scope'))
        if (window.jQuery) $('#paypal-dispute-export-modal').modal('show');
        @endif
    }());
</script>
@endpush

@include('portals.partials.report-responsive')
