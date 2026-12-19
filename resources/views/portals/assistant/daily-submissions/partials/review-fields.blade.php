@switch($kind)
    @case('shopline')
        <div><small>续费内容</small><strong>{{ $item->item_name }}</strong></div>
        <div><small>店铺</small>{{ $item->store_name }}</div>
        <div><small>域名</small><span style="overflow-wrap:anywhere">{{ $item->domain }}</span></div>
        <div><small>所属项目</small>{{ $item->project_name }}</div>
        @break
    @case('purchase')
        <div><small>需求类型</small><span class="dr-tag {{ $item->request_type }}"><i class="fa {{ $item->request_type === 'renewal' ? 'fa-refresh' : 'fa-shopping-cart' }}"></i>{{ $item->typeLabel() }}</span></div>
        <div><small>采购/续费内容</small><strong>{{ $item->item_name }}</strong></div>
        <div><small>所属项目</small>{{ $item->project_name ?: '—' }}</div>
        @break
    @case('opening')
        <div><small>项目</small><strong>{{ $item->project_name ?: '—' }}</strong></div>
        <div><small>广告代理 / 社媒</small>{{ $item->agency_name ?: '—' }} · <strong>{{ $item->media }}</strong></div>
        <div><small>数量</small><b class="dr-quantity">{{ $item->quantity }}</b></div>
        <div><small>邮箱</small>{{ $item->email ?: '—' }}</div>
        @if(filled($item->domain))
            <div><small>域名</small><span style="overflow-wrap:anywhere">{{ $item->domain }}</span></div>
        @endif
        <div><small>BCID</small>{{ $item->bcid ?: '—' }}</div>
        @if(filled($item->profile_link))
            <div class="dr-wide"><small>个号链接</small><div class="dr-text">{{ $item->profile_link }}</div></div>
        @endif
        @break
    @case('launch')
        <div><small>项目</small><strong>{{ $item->project_name ?: '—' }}</strong></div>
        <div><small>建站系统</small><strong>{{ $item->website_system_name ?: '—' }}</strong></div>
        <div><small>邮箱</small>{{ $item->email ?: '—' }}</div>
        @break
    @case('auth')
        <div><small>广告代理 / 社媒</small>{{ $item->agency_name }} · {{ $item->media_name ?: '—' }}</div>
        <div><small>广告账号</small><strong>{{ $item->account_name }}</strong><div>{{ $item->account_number }}</div></div>
        <div><small>新邮箱</small><strong>{{ $item->new_email ?: '—' }}</strong></div>
        <div><small>旧邮箱</small>{{ $item->old_email ?: '—' }}</div>
        <div><small>旧邮箱弃用</small><b class="{{ $item->old_email && $item->old_email_abandoned ? 'dr-danger' : '' }}">{{ $item->old_email ? ($item->old_email_abandoned ? '是' : '否') : '—' }}</b></div>
        @break
    @case('transfer')
        <div><small>对象 / 方式</small>{{ $item->targetLabel() }} <span class="dr-tag {{ $item->action_type }}">{{ $item->actionLabel() }}</span></div>
        @if($item->target_type === 'account')
            <div><small>广告代理 / 社媒</small>{{ $item->agency_name }} · {{ $item->media_name }}</div>
            <div><small>广告账号</small><strong>{{ $item->account_name }}</strong><div>{{ $item->account_number }}</div></div>
        @else
            <div><small>项目 / 建站系统</small>{{ $item->project_name }} · {{ $item->website_system_name }}</div>
            <div><small>域名</small><strong>{{ $item->store_domain }}</strong></div>
        @endif
        <div class="dr-wide">
            <small>理由</small><div class="dr-text">{{ $item->reason ?: '—' }}</div>
            @if(!empty($item->reason_images))
                <div class="dr-images">
                    @foreach($item->reason_images as $imageIndex => $reasonImage)
                        <div>
                            <a href="{{ route($reviewRoute.'.images.view', [$item, $imageIndex]) }}" target="_blank" rel="noopener" title="查看原图">
                                <img loading="lazy" src="{{ route($reviewRoute.'.images.view', [$item, $imageIndex]) }}" alt="理由图片 {{ $imageIndex + 1 }}">
                            </a>
                            <a href="{{ route($reviewRoute.'.images.download', [$item, $imageIndex]) }}"><i class="fa fa-download"></i> 下载</a>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
        @break
@endswitch
@if($kind !== 'transfer' && filled($item->remark))
    <div class="dr-wide"><small>备注</small><div class="dr-text">{{ $item->remark }}</div></div>
@endif
