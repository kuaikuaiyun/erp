@extends('portal.layout')

@section('page_title', '组长配置')

@push('styles')
<style>
.ai-leaders{padding:22px;color:#203e56;font-size:14px}
.ai-leaders [hidden]{display:none!important}
.ai-leaders .al-heading,.ai-leaders .al-toolbar,.ai-leaders .al-person,.ai-leaders .al-tabs{display:flex;align-items:center;gap:10px}
.ai-leaders .al-heading{margin-bottom:18px;gap:13px}
.ai-leaders .al-heading>i{width:46px;line-height:46px;border-radius:12px;text-align:center;background:#dceefa;color:#167cb5;font-size:20px}
.ai-leaders h1,.ai-leaders h2{color:#183852;font-weight:600;margin:0}
.ai-leaders h1{font-size:22px;margin-bottom:5px}
.ai-leaders h2{font-size:16px;border-left:3px solid #218dcc;padding-left:10px}
.ai-leaders .al-heading small,.ai-leaders .al-account{color:#62798e;font-size:13px}
.ai-leaders .al-panel{background:white;border:1px solid #dfe8f0;border-radius:12px;box-shadow:0 3px 10px #18385208;overflow:hidden}
.ai-leaders .al-controls{padding:18px 22px;margin-bottom:16px}
.ai-leaders .al-filters{display:grid;grid-template-columns:1fr 1fr auto;gap:16px;align-items:end}
.ai-leaders label{display:block;font-size:13px;font-weight:600;margin:0 0 7px}
.ai-leaders .al-input{position:relative}
.ai-leaders .al-input i{position:absolute;left:13px;top:13px;color:#7794ab;pointer-events:none}
.ai-leaders .al-input .form-control{width:100%;height:40px;border:1px solid #cddce8;border-radius:7px;padding-left:36px;color:#20405b}
.ai-leaders .al-input .form-control:focus{border-color:#268eca;box-shadow:0 0 0 3px #228fcc16}
.ai-leaders .al-note{margin-top:15px;border-radius:6px;background:#f1f8fe;padding:10px 14px;font-size:13px;line-height:1.7;color:#41637d;display:flex;gap:9px}
.ai-leaders .al-note i{color:#218aca;margin-top:4px}
.ai-leaders .al-toolbar{padding:14px 22px;flex-wrap:wrap;justify-content:space-between}
.ai-leaders .al-tabs{gap:3px;background:#eff4f9;border-radius:8px;padding:4px}
.ai-leaders .al-tabs button{background:transparent;color:#506b83;border:0;border-radius:6px;padding:6px 14px;font-size:13px}
.ai-leaders .al-tabs button[aria-pressed=true]{background:white;color:#116fa9;box-shadow:0 1px 4px #193b571c;font-weight:600}
.ai-leaders .al-tabs b{margin-left:5px;font-variant-numeric:tabular-nums}
.ai-leaders table{width:100%;table-layout:fixed}
.ai-leaders th,.ai-leaders td{padding:12px 22px;border-top:1px solid #e7eef5;vertical-align:middle;overflow-wrap:anywhere}
.ai-leaders th{background:#f5f9fc;color:#506981;font-size:13px;font-weight:600}
.ai-leaders th:nth-child(3){width:16%}
.ai-leaders th:nth-child(4){width:25%}
.ai-leaders th:last-child,.ai-leaders td:last-child{text-align:right;width:150px}
.ai-leaders tr:hover td{background:#f6fbff}
.ai-leaders .al-avatar{background:#e9f3fc;color:#2679aa;border-radius:50%;flex:0 0 32px;line-height:32px;text-align:center;font-weight:600}
.ai-leaders .al-role{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;background:#f0f4f8;color:#546b80;border-radius:20px;font-size:12px;font-weight:600}
.ai-leaders .al-lead .al-role,.ai-leaders .al-lead .al-avatar{color:#08775d;background:#dcf6ed}
.ai-leaders .al-action{font-size:13px;padding:6px 12px;color:#116ea7;border:1px solid #bfdef3;border-radius:6px;background:#f0f8ff;white-space:nowrap}
.ai-leaders .al-action i{margin-right:6px}
.ai-leaders .al-action:hover{background:#157eb7;color:white;border-color:#157eb7}
.ai-leaders .al-lead .al-action,.ai-leaders .al-reset{background:white;color:#48637b;border-color:#d0deea}
.ai-leaders .al-reset{height:40px;padding-inline:18px}
.ai-leaders .al-lead .al-action:hover{color:#b73f36;background:#fff6f4;border-color:#ebc2be}
.ai-leaders .al-empty{padding:45px 12px;text-align:center;color:#72869a}
@media(max-width:960px){
    .ai-leaders{padding:14px}
    .ai-leaders th,.ai-leaders td{padding:12px}
    .ai-leaders .al-controls,.ai-leaders .al-toolbar{padding:14px}
}
@media(max-width:760px){
    .ai-leaders .al-filters{grid-template-columns:minmax(0,1fr) auto;gap:12px}
    .ai-leaders .al-filters form{grid-column:1/-1}
    .ai-leaders .al-tabs button{padding:6px 8px}
    .ai-leaders table,.ai-leaders tbody{display:block}
    .ai-leaders thead{display:none}
    .ai-leaders tbody tr{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:5px 8px;padding:13px 14px;border-top:1px solid #e5edf4}
    .ai-leaders tbody td,.ai-leaders tbody td:last-child{width:auto;padding:0;border:0}
    .ai-leaders td:nth-child(2){grid-area:2/1;padding-left:42px}
    .ai-leaders td:nth-child(3){grid-area:1/2;text-align:right}
    .ai-leaders td:nth-child(4){grid-area:3/1;font-size:13px;color:#526b80}
    .ai-leaders td:last-child{grid-area:3/2}
    .ai-leaders .al-empty{display:block}
}
</style>
@endpush

@section('content')
<section class="ai-leaders">
    <header class="al-heading">
        <i class="fa fa-users" aria-hidden="true"></i>
        <div><h1>组长配置</h1><small>单包百货 · AI 开品</small></div>
    </header>
    @if(session('success'))
        <div class="alert alert-success" role="status">{{ session('success') }}</div>
    @endif
    <div class="al-panel al-controls">
        <div class="al-filters">
            <form method="get">
                <label for="leader-dept">运营部门</label>
                <div class="al-input">
                    <i class="fa fa-sitemap" aria-hidden="true"></i>
                    <select id="leader-dept" class="form-control" name="department_id" onchange="this.form.submit()">
                        @foreach($departments as $id => $name)
                            <option value="{{ $id }}" @selected($id == $departmentId)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
            </form>
            <div>
                <label for="leader-search">搜索成员</label>
                <div class="al-input">
                    <i class="fa fa-search" aria-hidden="true"></i>
                    <input class="form-control" type="search" id="leader-search" placeholder="输入姓名或账号">
                </div>
            </div>
            <button type="button" class="al-action al-reset" id="leader-reset"><i class="fa fa-undo"></i>重置筛选</button>
        </div>
        <div class="al-note"><i class="fa fa-info-circle" aria-hidden="true"></i><span>每个部门可设置多名组长。组长可查看单包百货全部已发布的 AI 产品和对应投放测评，并可向本部门成员分配产品。推送和组长配置权限不变。取消组长后保留原有产品分配。</span></div>
    </div>
    <div class="al-panel">
        <div class="al-toolbar">
            <h2>部门成员</h2>
            <div class="al-tabs" role="group" aria-label="筛选成员">
                <button type="button" data-scope="all" aria-pressed="true">全部成员<b>{{ $members->count() }}</b></button>
                <button type="button" data-scope="leaders" aria-pressed="false">组长<b>{{ $members->where('leader', true)->count() }}</b></button>
            </div>
        </div>
        <table>
            <thead><tr><th>姓名</th><th>账号</th><th>身份</th><th>产品查看权限</th><th>操作</th></tr></thead>
            <tbody>
            @foreach($members as $member)
                <tr data-member="{{ $member['name'].' '.$member['username'] }}" @class(['al-lead' => $member['leader']])>
                    <td><div class="al-person"><span class="al-avatar" aria-hidden="true">{{ mb_substr($member['name'] ?: $member['username'], 0, 1) }}</span><strong>{{ $member['name'] ?: $member['username'] }}</strong></div></td>
                    <td class="al-account">{{ $member['username'] }}</td>
                    <td><span class="al-role">@if($member['leader'])<i class="fa fa-star"></i>组长@else 成员 @endif</span></td>
                    <td>{{ $member['leader'] ? '全部已发布产品' : '按原有权限' }}</td>
                    <td>
                        <form method="post" action="{{ route('danbao-general.ai-product-reference.leaders.update') }}">
                            @csrf
                            <input type="hidden" name="department_id" value="{{ $departmentId }}">
                            <input type="hidden" name="user_id" value="{{ $member['id'] }}">
                            <input type="hidden" name="enabled" value="{{ $member['leader'] ? 0 : 1 }}">
                            <button class="al-action"><i class="fa {{ $member['leader'] ? 'fa-minus' : 'fa-plus' }}"></i>{{ $member['leader'] ? '取消组长' : '设为组长' }}</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div id="leader-empty" class="al-empty" role="status" @if($members->isNotEmpty()) hidden @endif>当前部门暂无可配置的成员</div>
    </div>
</section>
<script>
(() => {
    const page = document.querySelector('.ai-leaders');
    const search = page.querySelector('#leader-search');
    const tabs = page.querySelectorAll('[data-scope]');
    const rows = page.querySelectorAll('[data-member]');
    const empty = page.querySelector('#leader-empty');
    let scope = 'all';

    function filter() {
        const keyword = search.value.trim().toLowerCase();
        let found = false;
        rows.forEach(row => {
            row.hidden = (scope === 'leaders' && !row.classList.contains('al-lead'))
                || !row.dataset.member.toLowerCase().includes(keyword);
            if (!row.hidden) found = true;
        });
        tabs.forEach(tab => tab.setAttribute('aria-pressed', String(tab.dataset.scope === scope)));
        empty.hidden = found;
        if (!found) empty.textContent = keyword ? '没有匹配的成员，请尝试其他姓名或账号'
            : scope === 'leaders' ? '当前部门尚未设置组长' : '当前部门暂无可配置的成员';
    }
    search.addEventListener('input', filter);
    tabs.forEach(tab => tab.addEventListener('click', () => {
        scope = tab.dataset.scope;
        filter();
    }));
    page.querySelector('#leader-reset').addEventListener('click', () => {
        scope = 'all';
        search.value = '';
        filter();
    });
})();
</script>
@endsection
