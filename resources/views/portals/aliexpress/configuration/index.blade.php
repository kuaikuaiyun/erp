@extends('portal.layout')

@php
    $page = 'aliexpress_procurement_configuration';
    $title = __('aliexpress.menus.'.$page);
    $action = route('aliexpress.configuration.index');
    $lastPage = max(1, $accounts->lastPage());
    $blank = __('aliexpress.hints.blank');
@endphp
@section('page_title', $title)

@push('styles')
    <link rel="stylesheet" href="{{ request()->getSchemeAndHttpHost() }}/css/frontend-list-template.css?v=20261125-1">
    <link rel="stylesheet" href="{{ asset('css/procurement-configuration.css') }}?v=20261218-2">
@endpush

@section('content')
<section class="content-header"><h1>{{ $title }} <small>海外货盘</small></h1></section>
<section class="content flt ae-configuration" data-aliexpress>
    @if (session('success'))
        <div class="ac-notice" role="status" data-save-notice>
            <i class="fa fa-check-circle"></i> {{ session('success') }}
            <button type="button" aria-label="关闭提示">×</button>
        </div>
    @endif
    @php
        $memo = $application?->orderMemo();
        $configured = filled($application?->app_key) && filled($application?->app_secret);
        $filtered = $keyword !== '' || $status !== '';
    @endphp
    <section class="flt-card" aria-label="应用配置">
        <div class="ac-heading">
            <h3>应用配置</h3>
            <button type="button" class="flt-btn" data-ae-form-url="{{ route('aliexpress.configuration.application.edit') }}"
                data-ae-title="{{ __('aliexpress.configuration.'.($application ? 'edit_application' : 'create_application')) }}">
                <i class="fa fa-pencil"></i> {{ __('aliexpress.configuration.'.($application ? 'edit_application' : 'create_application')) }}
            </button>
        </div>
        <div class="ac-overview">
            <div>
                <h4><i class="fa fa-key"></i> 应用凭据</h4>
                <strong>{{ $configured ? '已配置' : '待配置' }}</strong>
                <p>{{ $configured ? 'App Key  ·  •••• '.substr($application->app_key, -4) : '请先填写 App Key 和 App Secret' }}</p>
            </div>
            <div>
                <h4><i class="fa fa-calculator"></i> {{ __('aliexpress.configuration.fields.reference_tax_rate') }}</h4>
                <strong>{{ $application?->reference_tax_rate ?? \App\Models\AliExpressProcurementApp::DEFAULT_REFERENCE_TAX_RATE }}%</strong>
                <p>预估税费 =（商品原价 + 运费）× 参考税率</p>
            </div>
            <div>
                <h4><i class="fa fa-commenting-o"></i> 自动附带采购备注</h4>
                <strong>{{ $memo ? '已启用' : ($application ? '已停用' : '待配置') }}</strong>
                @if ($memo)
                    <p>英文 + 中文 <button class="ac-link" type="button" aria-expanded="false" aria-controls="ac-preview" data-preview-toggle>预览备注</button></p>
                @else
                    <p>{{ $application ? '下单时不发送备注' : '保存应用配置后生效' }}</p>
                @endif
            </div>
        </div>
        @if ($memo)
            <div id="ac-preview" class="ac-preview" hidden>{{ $memo }}</div>
        @endif
    </section>
    <section class="flt-card" aria-label="采购账号">
        <div class="ac-heading">
            <h3>采购账号 <small>{{ $accounts->total() }} 个{{ $filtered ? '匹配结果' : '账号' }}</small></h3>
            <button type="button" class="flt-btn flt-primary" data-ae-form-url="{{ route('aliexpress.configuration.accounts.create') }}" data-ae-title="{{ __('aliexpress.configuration.create_account') }}">
                <i class="fa fa-plus" aria-hidden="true"></i> {{ __('aliexpress.configuration.create_account') }}
            </button>
        </div>
        <form class="ac-search" method="get" action="{{ $action }}">
            <input type="hidden" name="per_page" value="{{ $perPage }}">
            <input type="search" name="keyword" value="{{ $keyword }}" maxlength="191" aria-label="搜索账号" placeholder="搜索账号名称或买家标识">
            <select name="status" aria-label="账号状态">
                <option value="">全部状态</option>
                @foreach (['enabled', 'disabled'] as $option)
                    <option value="{{ $option }}" @selected($status === $option)>{{ __('aliexpress.configuration.'.$option) }}</option>
                @endforeach
            </select>
            <button type="submit" class="flt-btn flt-primary"><i class="fa fa-search"></i> 查询</button>
            <a class="flt-btn" href="{{ $action }}">重置</a>
            <small><i class="fa fa-clock-o"></i> 到期时间均为北京时间</small>
        </form>
        @if ($accounts->isNotEmpty())
            <div class="flt-table-scroll" tabindex="0" aria-label="采购账号授权信息">
                <table>
                    <thead><tr>
                        <th scope="col">账号名称 / 买家标识</th>
                        <th scope="col">Access Token</th>
                        <th scope="col">Refresh Token</th>
                        <th scope="col">账号状态</th>
                        <th scope="col">操作</th>
                    </tr></thead>
                    <tbody>
                    @foreach ($accounts as $account)
                        <tr>
                            <td><b>{{ \App\Portals\Operation\AliExpressProductDetailService::catalogText($account->name) }}</b><small>{{ $account->buyer_identifier }}</small></td>
                            @foreach (['access_token', 'refresh_token'] as $field)
                                @php
                                    $expiry = $account->{$field.'_expires_at'};
                                    [$tone, $state] = match (true) {
                                        blank($account->$field) => ['muted', '未配置'],
                                        !$expiry => ['muted', '已配置'],
                                        $expiry->lte(now()) => ['danger', '已过期'],
                                        $expiry->lte(now()->addDays(7)) => ['warn', '7 天内到期'],
                                        default => ['ok', '未到期'],
                                    };
                                @endphp
                                <td>
                                    <span class="ac-state ac-{{ $tone }}">{{ $state }}</span>
                                    @if (filled($account->$field))
                                        <small>{{ $expiry?->copy()->timezone('Asia/Shanghai')->format('Y-m-d H:i') ?? '未设置到期时间' }}</small>
                                    @endif
                                </td>
                            @endforeach
                            <td><span class="flt-status" data-status="{{ $account->is_enabled ? 'active' : 'disabled' }}">{{ __('aliexpress.configuration.'.($account->is_enabled ? 'enabled' : 'disabled')) }}</span></td>
                            <td><button type="button" class="flt-row-action" data-ae-form-url="{{ route('aliexpress.configuration.accounts.edit', $account) }}"
                                data-ae-title="{{ __('aliexpress.configuration.edit_account') }}"><i class="fa fa-pencil"></i> 编辑</button></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="ac-empty"><i class="fa fa-{{ $filtered ? 'search' : 'user-plus' }}"></i>
                <h4>{{ $filtered ? '没有匹配的采购账号' : '尚未添加采购账号' }}</h4>
                @if ($filtered)<a href="{{ $action }}">清除筛选</a>@else 点击右上角「新增采购账号」填写授权信息。 @endif
            </div>
        @endif
        @if ($lastPage > 1 || $accounts->total() > 20 || $accounts->currentPage() > 1)
        <nav class="flt-pagination" aria-label="{{ __('frontend_list_template.pagination') }}">
            <form method="get" action="{{ $action }}">
                <input type="hidden" name="keyword" value="{{ $keyword }}"><input type="hidden" name="status" value="{{ $status }}">
                <label>{{ __('frontend_list_template.per_page') }}
                    <select name="per_page" aria-label="{{ __('frontend_list_template.page_size') }}" onchange="this.form.requestSubmit()">
                        @foreach ([20, 50, 100] as $size)<option @selected($perPage === $size)>{{ $size }}</option>@endforeach
                    </select>
                </label>
            </form>
            @if ($accounts->onFirstPage())<button type="button" class="flt-btn" disabled>{{ __('frontend_list_template.previous') }}</button>@else<a class="flt-btn" href="{{ $accounts->previousPageUrl() }}">{{ __('frontend_list_template.previous') }}</a>@endif
            <strong>{{ __('frontend_list_template.page_label', ['page' => $accounts->currentPage(), 'pages' => $lastPage]) }}</strong>
            @if ($accounts->hasMorePages())<a class="flt-btn" href="{{ $accounts->nextPageUrl() }}">{{ __('frontend_list_template.next') }}</a>@else<button type="button" class="flt-btn" disabled>{{ __('frontend_list_template.next') }}</button>@endif
            <form method="get" action="{{ $action }}">
                <input type="hidden" name="keyword" value="{{ $keyword }}"><input type="hidden" name="status" value="{{ $status }}"><input type="hidden" name="per_page" value="{{ $perPage }}">
                <label>{{ __('frontend_list_template.jump_to') }} <input type="number" name="page" min="1" max="{{ $lastPage }}" step="1" required aria-label="{{ __('frontend_list_template.page_placeholder') }}"></label>
                <button type="submit" class="flt-btn flt-primary">{{ __('frontend_list_template.jump') }}</button>
            </form>
        </nav>
        @endif
    </section>

    <dialog class="flt-dialog" aria-labelledby="ae-configuration-dialog-title" data-ae-dialog
        data-loading-text="{{ __('frontend_list_template.loading') }}" data-load-failed="{{ __('aliexpress.messages.form_load_failed') }}"
        data-save-failed="{{ __('aliexpress.messages.form_save_failed') }}">
        <header>
            <h3 id="ae-configuration-dialog-title" data-ae-dialog-title></h3>
            <button type="button" class="flt-icon-close" data-ae-close aria-label="{{ __('frontend_list_template.close') }}">×</button>
        </header>
        <div class="flt-dialog-content ae-dialog-status" data-ae-dialog-status aria-live="polite" hidden>
            <span class="flt-spinner" data-ae-dialog-spinner aria-hidden="true" hidden></span>
            <span data-ae-dialog-message></span>
            <button type="button" class="flt-btn" data-ae-retry hidden>{{ __('aliexpress.messages.form_retry') }}</button>
        </div>
        <div data-ae-dialog-content></div>
    </dialog>
</section>
@endsection

@push('scripts')
    <script src="{{ request()->getSchemeAndHttpHost() }}/js/aliexpress-selection.js?v=19"></script>
@endpush
