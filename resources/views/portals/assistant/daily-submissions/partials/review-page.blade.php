@include('portals.assistant.daily-submissions.partials.template-assets')
@include('portals.assistant.partials.legacy-operation-department-multi-upgrade')
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/assistant-daily-review.css') }}?v=20261214-2">
@endpush

<section class="content daily-submission-template-page dr-page dr-{{ $kind }}" data-expand="{{ __('daily_review.expand') }}" data-collapse="{{ __('daily_review.collapse') }}">
    <header class="dr-heading">
        <span class="dr-icon"><i class="fa fa-{{ $icon }}" aria-hidden="true"></i></span>
        <div><h1>@yield('page_title')</h1><p>{{ $subtitle }}</p></div>
    </header>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <form class="dr-panel dr-search" method="get" id="dailyReviewFilters">
        @yield('daily_filters')
        <div class="dr-buttons">
            <button class="btn btn-primary" type="submit"><i class="fa fa-search"></i> 查询</button>
            <a class="btn btn-default" href="{{ route($reviewRoute.'.index') }}"><i class="fa fa-refresh"></i> 重置</a>
        </div>
    </form>

    <div class="dr-panel dr-list">
        <div class="dr-bar">
            <div class="dr-tabs" role="group" aria-label="状态">
                @foreach(['' => '全部', 'pending' => '未处理', 'processing' => '处理中', 'processed' => '已处理', 'rejected' => '已驳回'] as $value => $label)
                    <label class="dr-tab {{ $value }}">
                        <input type="radio" name="status" form="dailyReviewFilters" value="{{ $value }}" @checked(($filters['status'] ?? '') === $value)>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
            </div>
            <span class="dr-count">共 <b>{{ $submissions->total() }}</b> 条记录</span>
        </div>
        @forelse($submissions as $item)
            @php
                $submitted = $item->created_at?->copy()->timezone('Asia/Shanghai')->format('Y-m-d H:i');
                $subject = match ($kind) {
                    'shopline' => $item->item_name.' · '.$item->store_name.' / '.$item->domain,
                    'purchase' => $item->project_name.' / '.$item->typeLabel().' · '.$item->item_name,
                    'opening' => $item->project_name.' / '.$item->media.' × '.$item->quantity,
                    'launch' => $item->project_name.' / '.$item->website_system_name,
                    'auth' => $item->account_name.' / '.$item->account_number,
                    'transfer' => $item->actionLabel().' / '.($item->target_type === 'account' ? $item->account_number : $item->store_domain),
                };
                $showHandler = $kind !== 'purchase' && $item->status === 'processing';
                $canProcess = in_array($item->status, ['pending', 'processing'], true);
                $canDiscuss = in_array($kind, ['launch', 'opening'], true) && $item->canDiscussProgress();
            @endphp
            <article class="dr-entry">
                <div class="dr-meta">
                    <span class="dr-state {{ $item->status }}">
                        {{ $item->statusLabel() }}
                        @if($showHandler)
                            · 处理人：{{ $item->processed_by_name ?: '未记录' }}
                        @endif
                    </span>
                    <strong>{{ $item->operator_name }}</strong>
                    <span class="dr-team">{{ $item->operation_department_name ?: '—' }}</span>
                    <time><i class="fa fa-clock-o"></i> {{ $submitted }}</time>
                </div>
                <div class="dr-main">
                    <div class="dr-info">
                        @include('portals.assistant.daily-submissions.partials.review-fields')
                    </div>
                    @if($canProcess || $canDiscuss)
                        <div class="dr-actions">
                            @if($canDiscuss)
                                @include('portals.shared.store-launch-comments', ['commentRoute' => $reviewRoute.'.comments'])
                            @endif
                            @if($item->status === 'pending')
                                <form method="post" action="{{ route($reviewRoute.'.processing', $item) }}" class="mark-processing-form">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn dr-progress" data-confirm="{{ __('daily_review.confirm') }}">
                                        <i class="fa fa-hourglass-half"></i> 标记处理中
                                    </button>
                                </form>
                            @endif
                            @if($canProcess)
                                <form method="post" action="{{ route($reviewRoute.'.process', $item) }}" class="daily-response-form"
                                      data-loading="off" data-context="{{ $item->operator_name }} · {{ $submitted }} · {{ $subject }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="decision" value="">
                                    <input type="hidden" name="response_text" value="">
                                    <button type="button" class="btn dr-complete daily-response-trigger" data-decision="processed"><i class="fa fa-check"></i> 回复并标记已处理</button>
                                    <button type="button" class="btn dr-reject daily-response-trigger" data-decision="rejected"><i class="fa fa-times"></i> 驳回</button>
                                </form>
                            @endif
                        </div>
                    @endif
                </div>
                @if($item->response_text || $item->processed_at || (!$showHandler && $item->processed_by_name))
                    <div class="dr-feedback {{ $item->status }}">
                        <div class="dr-text"><b>{{ $item->status === 'rejected' ? '驳回原因' : '回复内容' }}</b>　{{ $item->response_text ?: '—' }}</div>
                        <small>{{ $item->processed_by_name }} {{ $item->processed_at?->copy()->timezone('Asia/Shanghai')->format('Y-m-d H:i') }}</small>
                    </div>
                @endif
            </article>
        @empty
            <div class="dr-empty"><i class="fa fa-inbox"></i>{{ $emptyMessage }}</div>
        @endforelse
        @include('portals.assistant.partials.advertising-template-pagination', ['paginator' => $submissions, 'unit' => '条记录'])
    </div>
</section>

@include('portals.assistant.daily-submissions.partials.response-modal')
@push('scripts')
    <script src="{{ asset('js/assistant-daily-review.js') }}?v=20261214"></script>
@endpush
