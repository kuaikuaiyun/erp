@extends('portal.layout')
@section('page_title', '预警详情')

@section('content')
<section class="content-header"><h1>{{ $row->domain }}</h1></section>
<section class="content">
    <div class="box box-primary"><div class="box-body">
        <dl class="dl-horizontal">
            <dt>预警状态</dt><dd>{{ $row->status === 'red' ? '红色异常' : '黄色关注' }}</dd>
            <dt>项目</dt><dd>{{ $row->project }} · {{ $row->currency }}</dd>
            <dt>地区</dt><dd>{{ $row->region_label ?: '—' }}</dd>
            <dt>团队</dt><dd>{{ $row->team_name ?: '—' }}</dd>
            <dt>成功订单</dt><dd>{{ number_format($row->orders) }}</dd>
            <dt>已结算订单</dt><dd>{{ number_format($row->settled) }}</dd>
            <dt>损耗率</dt><dd>{{ number_format($row->ratio * 100, 2) }}%</dd>
            <dt>P75 黄线</dt><dd>{{ number_format($row->yellow_line * 100, 2) }}%</dd>
            <dt>P85 红线</dt><dd>{{ number_format($row->red_line * 100, 2) }}%</dd>
        </dl>
        <a class="btn btn-default" href="{{ route('uppay.risk.index', ['period' => $period]) }}">返回{{ $period }}天</a>
    </div></div>
</section>
@endsection
