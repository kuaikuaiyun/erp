@extends('portal.layout')
@section('page_title', '采购/续费处理')
@include('portals.assistant.daily-submissions.partials.template-assets')

@push('styles')
<style>
.purchase-review-page .content-header { padding-bottom: 14px; }
.purchase-review-page .content-header h1 { font-weight: 600; }
.purchase-review-page .content-header small { margin-left: 8px; color: #7b8ea1; }
.purchase-review-card { border: 0; border-radius: 10px; box-shadow: 0 4px 16px rgba(31, 67, 98, .08); overflow: hidden; }
.purchase-filter-grid { display: grid; grid-template-columns: repeat(6, minmax(145px, 1fr)); gap: 14px; align-items: end; }
.purchase-filter-grid .filter-field label { display: block; margin-bottom: 6px; color: #34495e; font-weight: 600; }
.purchase-filter-grid .form-control { height: 38px; border-color: #cad9e5; border-radius: 5px; }
.purchase-filter-actions { display: flex; gap: 8px; align-items: center; grid-column: 1 / -1; }
.purchase-filter-actions .btn { min-width: 72px; border-radius: 5px; }
.purchase-list-header { display: flex; align-items: center; justify-content: space-between; padding: 15px 18px; }
.purchase-list-header .box-title { font-weight: 600; }
.purchase-list-total { color: #7790a5; font-size: 13px; }
.purchase-review-table { min-width: 1320px; margin-bottom: 0; }
.purchase-review-table thead th { padding: 12px 10px; background: #eaf3f9; color: #29465d; text-align: center; white-space: nowrap; border-color: #d8e5ee; }
.purchase-review-table tbody td { padding: 13px 10px; vertical-align: middle; border-color: #e2ebf1; line-height: 1.55; }
.purchase-review-table tbody tr:nth-child(even) { background: #f8fbfd; }
.purchase-review-table tbody tr:hover { background: #eef7fc; }
.purchase-review-table .cell-muted { color: #7890a3; }
.purchase-review-table .item-name { color: #173f5f; }
.request-type { display: inline-block; min-width: 48px; padding: 4px 10px; border-radius: 13px; text-align: center; font-size: 12px; }
.request-type.purchase { color: #176b45; background: #e1f4ea; }
.request-type.renewal { color: #29639a; background: #e4f0fb; }
.status-pill { display: inline-block; padding: 4px 10px; border-radius: 13px; font-size: 12px; }
.status-pill.pending { color: #9a6500; background: #fff0cc; }
.status-pill.processing { color: #17659b; background: #dcefff; }
.status-pill.processed { color: #16823c; background: #dff5e6; }
.status-pill.rejected { color: #b42318; background: #fde2e2; }
.reply-text { display: block; margin-top: 6px; color: #60788c; white-space: pre-wrap; }
.purchase-action-cell { min-width: 250px; }
.purchase-action-cell form { display: inline-block; margin: 0 5px 5px 0; }
.purchase-action-cell .decision-actions { display: inline-flex; gap: 5px; flex-wrap: wrap; }
.purchase-action-cell .btn { border-radius: 4px; }
@media (max-width: 1500px) { .purchase-filter-grid { grid-template-columns: repeat(3, minmax(180px, 1fr)); } }
@media (max-width: 900px) { .purchase-filter-grid { grid-template-columns: 1fr; } }
</style>
@endpush

@section('content')
<div class="purchase-review-page daily-submission-template-page">
    <section class="content-header">
        <h1>采购/续费处理 <small>处理运营提交的采购和续费需求</small></h1>
    </section>
    <section class="content">
        @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

        <div class="box purchase-review-card">
            <div class="box-body">
                <form class="purchase-filter-grid" method="get">
                    <div class="filter-field">
                        <label>业务部门</label>
                        <select class="form-control" name="operation_department_ids[]" multiple data-filter-multiselect data-placeholder="全部部门" data-search-placeholder="输入部门名称搜索" data-select-all-text="全选" data-clear-text="清空选择">
                            @foreach($departments as $department)
                                <option value="{{ $department->id }}" @selected(in_array((string)$department->id, array_map('strval', $filters['operation_department_ids'] ?? []), true))>{{ $department->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="filter-field">
                        <label>项目</label>
                        <select class="form-control" name="assistant_project_id"><option value="">全部项目</option>@foreach($projects as $project)<option value="{{ $project->id }}" @selected((string)($filters['assistant_project_id'] ?? '') === (string)$project->id)>{{ $project->name }}</option>@endforeach</select>
                    </div>
                    <div class="filter-field">
                        <label>类型</label>
                        <select class="form-control" name="request_type"><option value="">全部类型</option><option value="purchase" @selected(($filters['request_type'] ?? '') === 'purchase')>采购</option><option value="renewal" @selected(($filters['request_type'] ?? '') === 'renewal')>续费</option></select>
                    </div>
                    <div class="filter-field">
                        <label>采购/续费类型</label>
                        <select class="form-control" name="item_name"><option value="">全部类型</option>@foreach($items as $name)<option value="{{ $name }}" @selected(($filters['item_name'] ?? '') === $name)>{{ $name }}</option>@endforeach</select>
                    </div>
                    <div class="filter-field">
                        <label>状态</label>
                        <select class="form-control" name="status"><option value="">全部状态</option><option value="pending" @selected(($filters['status'] ?? '') === 'pending')>未处理</option><option value="processing" @selected(($filters['status'] ?? '') === 'processing')>处理中</option><option value="processed" @selected(($filters['status'] ?? '') === 'processed')>已处理</option><option value="rejected" @selected(($filters['status'] ?? '') === 'rejected')>已驳回</option></select>
                    </div>
                    <div class="filter-field">
                        <label>运营人员</label>
                        <input class="form-control" name="operator" value="{{ $filters['operator'] ?? '' }}" placeholder="输入姓名搜索">
                    </div>
                    <div class="purchase-filter-actions">
                        <button class="btn btn-primary"><i class="fa fa-search"></i> 查询</button>
                        <a class="btn btn-default" href="{{ route('assistant.daily-submissions.purchase-renewals.index') }}"><i class="fa fa-refresh"></i> 重置</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="box purchase-review-card">
            <div class="box-header with-border purchase-list-header">
                <h3 class="box-title"><i class="fa fa-list-alt text-light-blue"></i> 需求列表</h3>
                <span class="purchase-list-total">共 {{ $submissions->total() }} 条需求</span>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered table-hover purchase-review-table">
                    <thead><tr><th>提交时间</th><th>运营部门/人员</th><th>项目</th><th>类型</th><th>采购/续费类型</th><th>备注</th><th>状态/回复</th><th>处理人/时间</th><th>操作</th></tr></thead>
                    <tbody>
                    @forelse($submissions as $item)
                        <tr>
                            <td>{{ $item->created_at?->copy()->timezone('Asia/Shanghai')->format('Y-m-d H:i') }}</td>
                            <td>{{ $item->operation_department_name ?: '—' }}<br><small class="cell-muted">{{ $item->operator_name }}</small></td>
                            <td>{{ $item->project_name ?: '—' }}</td>
                            <td class="text-center"><span class="request-type {{ $item->request_type }}">{{ $item->typeLabel() }}</span></td>
                            <td><strong class="item-name">{{ $item->item_name }}</strong></td>
                            <td style="white-space:pre-wrap">{{ $item->remark ?: '—' }}</td>
                            <td><span class="status-pill {{ $item->status }}">{{ $item->statusLabel() }}</span><span class="reply-text">{{ $item->response_text ?: '—' }}</span></td>
                            <td>{{ $item->processed_by_name ?: '—' }}@if($item->processed_at)<br><small class="cell-muted">{{ $item->processed_at->copy()->timezone('Asia/Shanghai')->format('Y-m-d H:i') }}</small>@endif</td>
                            <td class="purchase-action-cell">
                                @if($item->status === 'pending')
                                    <form method="post" action="{{ route('assistant.daily-submissions.purchase-renewals.processing', $item) }}">@csrf @method('PATCH')<button class="btn btn-xs btn-info" onclick="return confirm('确认标记为处理中？')"><i class="fa fa-hourglass-half"></i> 处理中</button></form>
                                @endif
                                @if(in_array($item->status, ['pending', 'processing'], true))
                                    <form method="post" action="{{ route('assistant.daily-submissions.purchase-renewals.process', $item) }}" class="daily-response-form" data-loading="off">@csrf @method('PATCH')<input type="hidden" name="response_text" value=""><input type="hidden" name="decision" value=""><div class="decision-actions"><button type="button" class="btn btn-xs btn-success daily-response-trigger" data-decision="processed"><i class="fa fa-check"></i> 回复并标记已处理</button><button type="button" class="btn btn-xs btn-danger daily-response-trigger" data-decision="rejected"><i class="fa fa-times"></i> 驳回</button></div></form>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center text-muted" style="padding:45px 0"><i class="fa fa-inbox fa-2x"></i><br><br>暂无采购/续费需求</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @include('portals.assistant.partials.advertising-template-pagination', ['paginator' => $submissions, 'unit' => '条需求'])
        </div>
    </section>
</div>
@include('portals.assistant.daily-submissions.partials.response-modal')
@endsection
