@php($binding = $reviewStores[$report->getKey()][$loop->index])
<span>{{ $binding['domain'] ?: '未绑定' }}</span>
@if($binding['project'] !== '' || $binding['warning'])
    <small style="display:block;margin-top:3px;line-height:1.5;white-space:normal;color:{{ $binding['warning'] ? '#b6382c' : '#216995' }}">
        店铺项目：{{ $binding['project'] ?: $binding['warning'] }}
        @if($binding['project'] && $binding['warning'])
            <strong>（{{ $binding['warning'] }}）</strong>
        @endif
    </small>
@endif
