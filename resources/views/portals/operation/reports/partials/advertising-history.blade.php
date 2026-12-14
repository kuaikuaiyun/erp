<section class="flt flt-card sr-history" id="submitted-reports">
    <header class="sr-bar">
        <h2>提交记录 <small>共 {{ $history->total() }} 条</small></h2>
        <a href="#operation-report-form"><i class="fa fa-angle-up"></i> 广告信息填写</a>
    </header>
    <div class="sr-grid sr-labels">
        <span>提报日期 / 提交时间</span><span>运营</span><span>广告社媒 / 账号</span>
        <span class="sr-money">实际广告费</span><span>审核状态</span><span>操作</span>
    </div>
    @forelse($history as $item)
        @php($entries = collect($item->advertising_rows ?: []))
        @php($channels = $entries->pluck('media_source')->filter()->unique()->join(' / '))
        <article class="sr-record">
            <div class="sr-grid">
                <div class="sr-when">
                    <strong>{{ $item->report_date->format('Y-m-d') }}</strong>
                    <small>{{ $item->submitted_at?->format('Y-m-d H:i') ?: '—' }}</small>
                </div>
                <div class="sr-person">{{ $item->operator_name }}</div>
                <div class="sr-media">
                    <strong>{{ $channels ?: '—' }}</strong>
                    <small>{{ $entries->first()['account_number'] ?? '—' }}@if($entries->count() > 1) 等 {{ $entries->count() }} 条@endif</small>
                </div>
                <strong class="sr-money">${{ number_format($item->actual_ad_spend, 2) }}</strong>
                <div class="sr-status"><span class="op-status {{ $item->status }}">{{ $item->statusLabel() }}</span></div>
                <div class="sr-links">
                    <a class="sr-link" href="{{ route('operation.advertising-reports.show',$item) }}"><i class="fa fa-eye"></i> 查看广告</a>
                    <a class="sr-link" href="{{ route('operation.advertising-reports.index', array_filter(['reuse_report'=>$item->id, 'operator_user_id'=>$isBoss ? $item->operator_user_id : null])) }}"><i class="fa fa-copy"></i> 复用</a>
                    @if(in_array($item->status,['pending','rejected'],true))
                        <a class="sr-link" href="{{ route('operation.advertising-reports.index',['edit_report'=>$item->id]) }}"><i class="fa fa-edit"></i> 编辑</a>
                        <form method="post" action="{{ route('operation.advertising-reports.destroy',$item) }}" onsubmit="return confirm('确认删除这条广告费提报？')">@csrf @method('DELETE')<button class="sr-link" data-action="delete"><i class="fa fa-trash"></i> 删除</button></form>
                    @endif
                </div>
            </div>
            @if($item->status === 'rejected' && $item->review_reason)
                <div class="sr-reason"><b>审核不通过原因</b>　{{ $item->review_reason }}</div>
            @endif
            @if($entries->isNotEmpty())
                <details class="sr-details">
                    <summary><i class="fa fa-angle-down"></i> 广告提交明细（{{ $entries->count() }}）</summary>
                    <div class="sr-breakdown">
                        @foreach($entries as $entry)
                            <div class="sr-line">
                                <div><small>广告代理 / 社媒</small>{{ $entry['agency'] ?? '—' }} · {{ $entry['media_source'] ?? '—' }}</div>
                                <div><small>广告账号名称</small>{{ $entry['account_name'] ?? '—' }}</div>
                                <div><small>广告账号编号</small>{{ $entry['account_number'] ?? '—' }}</div>
                                <div><small>绑定店铺</small>{{ ($entry['store_domain'] ?? '') ?: '—' }}</div>
                                <div><small>时区</small>{{ !empty($entry['timezone']) ? 'UTC'.$entry['timezone'] : '—' }}</div>
                                <div class="sr-money"><small>实际广告费</small>{{ isset($entry['actual_spend']) ? '$'.number_format((float)$entry['actual_spend'], 2) : '—' }}</div>
                            </div>
                        @endforeach
                    </div>
                </details>
            @else
                <small>没有广告信息</small>
            @endif
        </article>
    @empty
        <div class="sr-empty"><i class="fa fa-inbox"></i>暂无提交记录</div>
    @endforelse
    @include('portals.operation.reports.partials.advertising-history-pagination', ['history' => $history])
</section>
