@extends('portal.layout')
@section('page_title', '权限配置')
@section('body_class', 'uppay-risk-page')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/erp/uppay-domain-risk.css') }}?v={{ substr(hash_file('sha256', public_path('assets/erp/uppay-domain-risk.css')), 0, 12) }}">
@endpush
@push('scripts')
<script defer src="{{ asset('assets/erp/uppay-risk-permissions.js') }}?v={{ substr(hash_file('sha256', public_path('assets/erp/uppay-risk-permissions.js')), 0, 12) }}"></script>
@endpush

@section('content')
<section class="content-header"><h1>权限配置 <small>域名风控</small></h1></section>
<section class="content finance-content domain-risk risk-permissions">
    @php
        $editing = $selected && !$selected->isAdministrator();
        $listUrl = route('uppay.risk.permissions', ['q' => $search !== '' ? $search : null, 'page' => $accounts->currentPage()]);
    @endphp
    @if(session('success'))<p class="alert alert-success" role="status">{{ session('success') }}</p>@endif
    @if(!$editing && $errors->any())<p class="alert alert-danger" role="alert">{{ $errors->first() }}</p>@endif

    <section class="risk-panel risk-content" aria-labelledby="risk-staff-heading">
        <div class="risk-permissions-toolbar">
            <h2 id="risk-staff-heading">人员授权</h2>
            <form class="risk-form" method="get" action="{{ route('uppay.risk.permissions') }}">
                <div class="form-group">
                    <label for="risk-staff-search" class="sr-only">姓名或登录账号</label>
                    <input class="form-control" type="search" id="risk-staff-search" name="q" value="{{ $search }}" placeholder="姓名或登录账号" maxlength="120">
                </div>
                <button class="btn btn-primary" type="submit"><i class="fa fa-search" aria-hidden="true"></i> 查询</button>
                @if($search !== '')<a class="btn btn-default" href="{{ route('uppay.risk.permissions') }}">重置</a>@endif
            </form>
        </div>
        <div class="finance-table-wrap risk-results">
            <table class="table risk-table">
                <thead><tr>
                    <th scope="col">ID</th>
                    <th scope="col">{{ __('organization.accounts.username') }}</th>
                    <th scope="col">{{ __('organization.accounts.name') }}</th>
                    <th scope="col">{{ __('portal.uppay.data_permission') }}</th>
                    @foreach($options as $option)<th scope="col">授权{{ $option['label'] }}</th>@endforeach
                    <th scope="col">操作</th>
                </tr></thead>
                <tbody>
                @forelse($accounts as $account)
                    @php
                        $staffGrant = $grants->get($account->id);
                        $administrator = $account->isAdministrator();
                    @endphp
                    <tr @class(['risk-permissions-selected' => $editing && $selected->id === $account->id])>
                        <td>{{ $account->id }}</td>
                        <td>{{ $account->username }}</td>
                        <td><strong>{{ $account->name }}</strong></td>
                        <td><span @class(['risk-level', 'risk-granted' => $administrator || $staffGrant])>{{ $administrator ? '系统管理员' : ($staffGrant ? '已授权' : '未授权') }}</span></td>
                        @foreach($options as $scope => ['label' => $label, 'values' => $values])
                            <td class="risk-permission-summary">
                                @if($administrator || ($staffGrant && $staffGrant[$scope] === []))
                                    全部{{ $label }}
                                @elseif($staffGrant)
                                    {{ $values->only($staffGrant[$scope])->implode('、') ?: '需重新配置' }}
                                @else
                                    —
                                @endif
                            </td>
                        @endforeach
                        <td>
                            @unless($administrator)
                                <a href="{{ route('uppay.risk.permissions', ['user_id' => $account->id, 'q' => $search !== '' ? $search : null, 'page' => $accounts->currentPage()]) }}"
                                    @if($editing && $selected->id === $account->id) data-risk-permissions-trigger @endif aria-label="配置 {{ $account->name }} 的权限">配置权限 <i class="fa fa-angle-right" aria-hidden="true"></i></a>
                            @else
                                <span class="risk-muted">全部数据</span>
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9">{{ $search === '' ? '暂无启用的人员账号' : '没有匹配的人员' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="risk-footer">
            <span class="risk-muted">显示 {{ $accounts->firstItem() ?? 0 }}–{{ $accounts->lastItem() ?? 0 }} 人，共 {{ $accounts->total() }} 人</span>
            @if($accounts->hasPages())
                <nav class="finance-numbered-pages" aria-label="人员分页">
                    @if($accounts->previousPageUrl())<a class="btn btn-default" href="{{ $accounts->previousPageUrl() }}">上一页</a>@endif
                    <strong aria-current="page">第 {{ $accounts->currentPage() }} / {{ $accounts->lastPage() }} 页</strong>
                    @if($accounts->nextPageUrl())<a class="btn btn-default" href="{{ $accounts->nextPageUrl() }}">下一页</a>@endif
                </nav>
            @endif
        </div>
    </section>

    @if($editing)
        @php
            $selectedGrant = $grants->get($selected->id, []);
            $hasOldScope = collect(['regions', 'teams'])->contains(fn ($scope) =>
                array_diff($selectedGrant[$scope] ?? [], $options[$scope]['values']->keys()->all()) !== []);
        @endphp
        <dialog class="risk-task-dialog risk-permissions-dialog" id="risk-permissions-editor" open
            aria-labelledby="risk-editor-heading" aria-describedby="risk-permissions-help" data-risk-permissions-dialog>
            <form method="post" action="{{ route('uppay.risk.permissions.save') }}">
                @csrf
                <input type="hidden" name="user_id" value="{{ $selected->id }}">
                <input type="hidden" name="q" value="{{ $search }}">
                <input type="hidden" name="page" value="{{ $accounts->currentPage() }}">

                <header class="risk-task-heading">
                    <div class="risk-task-title">
                        <h2 id="risk-editor-heading" tabindex="-1" autofocus>配置权限</h2>
                        <small>{{ $selected->name }}（{{ $selected->username }}）</small>
                    </div>
                    <a class="btn btn-default risk-permissions-close" href="{{ $listUrl }}" data-risk-permissions-close
                        aria-label="关闭配置权限"><i class="fa fa-times" aria-hidden="true"></i></a>
                </header>

                <div class="risk-permissions-body">
                    @if($errors->any())<p class="alert alert-danger" role="alert">{{ $errors->first() }}</p>@endif
                    @if($hasOldScope)<p class="alert alert-warning">这个账号有旧的地区或团队授权，请按当前选项重新确认范围后保存。</p>@endif
                    <p id="risk-permissions-help">{{ __('portal.uppay.data_scope_help') }}</p>
                    <div class="risk-permissions-scopes">
                        @foreach($options as $field => ['label' => $label, 'values' => $values])
                            @php($checkedIds = old('user_id') ? (array) old($field, []) : ($selectedGrant[$field] ?? []))
                            <fieldset class="risk-permission-scope" data-risk-scope>
                                <legend>授权{{ $label }}</legend>
                                @if($values->isNotEmpty() && in_array($field, ['teams', 'domains'], true))
                                    <input class="form-control risk-permission-search" type="search" data-risk-scope-search
                                        placeholder="搜索{{ $label }}" aria-label="搜索{{ $label }}">
                                @endif
                                <div class="risk-permissions-options">
                                    @forelse($values as $id => $name)
                                        <label data-risk-scope-option><input type="checkbox" name="{{ $field }}[]" value="{{ $id }}" @checked(in_array($id, $checkedIds))> <span>{{ $name }}</span></label>
                                    @empty
                                        <p class="risk-muted">暂无可授权选项</p>
                                    @endforelse
                                    <p class="risk-muted" data-risk-scope-empty hidden>没有匹配的{{ $label }}</p>
                                </div>
                            </fieldset>
                        @endforeach
                    </div>
                </div>

                <input type="hidden" name="scope_form_complete" value="1">
                <footer class="risk-permissions-actions">
                    <a class="btn btn-default" href="{{ $listUrl }}" data-risk-permissions-close>取消</a>
                    <button class="btn btn-primary" type="submit">保存权限</button>
                </footer>
            </form>
        </dialog>
    @endif
</section>
@endsection

