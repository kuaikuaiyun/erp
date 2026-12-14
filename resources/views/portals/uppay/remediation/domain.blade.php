@extends('portals.uppay.remediation.layout')

@section('remediation_content')
<section class="risk-panel">
    <header class="risk-task-heading">
        <div class="risk-task-title"><h2>{{ $domain }}</h2></div>
        <a class="btn btn-default" href="{{ route('uppay.risk.remediation.index') }}">返回台账</a>
    </header>
    <div class="risk-content">
        <section class="risk-section" aria-labelledby="remediation-current">
            <h3 id="remediation-current">本轮整改</h3>
            @include('portals.uppay.remediation.rounds', ['rounds' => $openRounds, 'empty' => '当前没有未结案的整改。'])
        </section>
        <section class="risk-section" aria-labelledby="remediation-history">
            <h3 id="remediation-history">历史整改</h3>
            @include('portals.uppay.remediation.rounds', ['rounds' => $closedRounds, 'empty' => '暂无已结案的整改记录。'])
        </section>
    </div>
</section>
@endsection
