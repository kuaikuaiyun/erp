@unless ($inDialog)
<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ __('message_center.title') }}</title>
    <link rel="stylesheet" href="/vendor/laravel-admin/font-awesome/css/font-awesome.min.css">
    <link rel="stylesheet" href="/assets/erp/system-font.css?v=20260928-1">
    <link rel="stylesheet" href="/css/frontend-list-template.css?v=20261125-1">
    <link rel="stylesheet" href="/css/message-center.css?v=7">
</head>
<body class="erp-message-page">
    <header class="erp-message-page-header">
        <a href="{{ $returnUrl }}">{{ __('message_center.back') }}</a>
        <ul>@include('message-center.bell', ['messageUser' => $user])</ul>
    </header>
@endunless
    <main class="flt erp-message-main" data-mc-history-fragment>
        @unless ($inDialog)<h1>{{ __('message_center.title') }}</h1>@endunless
        @php
            $currentUrl = $records->url($records->currentPage());
            $formatTime = static fn ($time) => $time?->copy()->timezone('Asia/Shanghai')->format('Y-m-d H:i');
        @endphp
        @if ($errors->any())
            <p role="alert">{{ $errors->first() }}</p>
        @endif
        @if (!$inDialog && session('message_center_success'))
            <p role="status">{{ session('message_center_success') }}</p>
        @endif
        @if ($detail)
            <section class="flt-card erp-message-detail" id="message-detail" aria-labelledby="message-detail-title">
                <div class="erp-message-detail-head">
                    <div>
                        <h2 id="message-detail-title">{{ $detail->title }}</h2>
                        <p class="erp-message-meta">
                            <span>{{ $detail->sender_portal_name }}</span>
                            <span>{{ $detail->sender_name }}</span>
                            @if ($detail->published_at)
                                <time datetime="{{ $detail->published_at->toIso8601String() }}">{{ $formatTime($detail->published_at) }}</time>
                            @endif
                        </p>
                    </div>
                    @if ($receipt?->processed_at)
                        <span class="erp-message-detail-processed">
                            {{ __('message_center.tabs.processed') }}
                            <time datetime="{{ $receipt->processed_at->toIso8601String() }}">{{ $formatTime($receipt->processed_at) }}</time>
                        </span>
                    @endif
                </div>

                <div class="erp-message-detail-content">
                    @if ($detail->content)<p class="erp-message-body">{{ $detail->content }}</p>@endif
                    @if ($detail->images->isNotEmpty())
                        <div class="erp-message-attachment-list">
                            @foreach ($detail->images as $image)
                                @php($imageUrl = route('message-center.image', [$detail, $image], false))
                                <a class="erp-message-thumbnail" href="{{ $imageUrl }}" target="_blank" rel="noopener" data-mc-image-link
                                    aria-label="{{ __('message_center.open_image', ['name' => $image->original_name]) }}">
                                    <img src="{{ $imageUrl }}" alt="{{ $image->original_name }}" loading="lazy">
                                </a>
                            @endforeach
                        </div>
                    @endif
                    @if ($sent)
                        <h3>{{ __('message_center.recipients') }}</h3>
                        <ul class="erp-message-detail-recipients">
                            @foreach ($detail->recipients as $recipient)
                                <li>{{ $recipient->recipientUser?->name ?: ($recipient->recipientUser?->username ?: $recipient->recipient_user_id) }} · {{ __('message_center.tabs.'.($recipient->read_at ? 'read' : 'unread')) }}</li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($listingAction === 'assign')
                        <div class="erp-message-assignment">
                            @if ($assignees->isNotEmpty())
                                <form method="post" action="{{ route('message-center.assign', $detail) }}"
                                    data-loading="off" data-mc-confirm="{{ __('message_center.confirm_assignment') }}">@csrf
                                    <label class="erp-message-assignee">
                                        <span>{{ __('message_center.assignee') }}</span>
                                        <select name="assignee_id" required>
                                            <option value="">{{ __('message_center.choose_assignee') }}</option>
                                            @foreach ($assignees as $assignee)
                                                <option value="{{ $assignee->id }}">{{ $assignee->name }} · {{ $assignee->username }}</option>
                                            @endforeach
                                            <option value="all">{{ __('message_center.assign_all', ['count' => $assignees->count()]) }}</option>
                                        </select>
                                    </label>
                                    <button class="flt-btn flt-primary" type="submit">{{ __('message_center.assign') }}</button>
                                </form>
                            @else
                                <p class="erp-message-meta">{{ __('message_center.no_assignees') }}</p>
                            @endif
                        </div>
                    @endif
                </div>

                <div class="erp-message-detail-footer">
                    <a class="flt-btn" href="{{ $currentUrl }}">
                        <i class="fa fa-angle-left" aria-hidden="true"></i>{{ __('message_center.back_list') }}
                    </a>
                    <div class="erp-message-detail-actions">
                        @if ($receipt && !$receipt->read_at)
                            <form method="post" action="{{ route('message-center.read', $detail) }}" data-loading="off" data-mc-history-read>@csrf
                                <button class="flt-btn" type="submit">{{ __('message_center.acknowledge') }}</button>
                            </form>
                        @endif
                        @if ($canProcess)
                            <form method="post" action="{{ route('message-center.process', $detail) }}" data-loading="off"
                                data-mc-confirm="{{ __('message_center.confirm_processing') }}">@csrf
                                <button class="flt-btn flt-primary" type="submit">{{ __('message_center.process') }}</button>
                            </form>
                        @endif
                        @if ($businessUrl)
                            <a class="flt-btn flt-primary" href="{{ $businessUrl }}">{{ __('message_center.'.($listingAction === 'publish' ? 'go_publish' : 'go_order')) }}</a>
                        @endif
                    </div>
                </div>
            </section>
        @endif
        @unless ($inDialog && $detail)
        <nav class="erp-message-history-tabs" data-mc-history-tabs aria-label="{{ __('message_center.status') }}">
            @foreach ($tabs as $option)
                <a class="flt-btn {{ $tab === $option ? 'erp-message-active' : '' }}" @if ($tab === $option) aria-current="page" @endif
                    href="{{ route('message-center.index', [...$filters, 'tab' => $option]) }}">{{ __('message_center.tabs.'.$option) }}</a>
            @endforeach
        </nav>
        <form method="get" action="{{ route('message-center.index') }}" class="flt-card flt-filters erp-message-filters" data-mc-history-filters data-loading="off"
            data-logistics-filters data-search-options="{{ __('frontend_list_template.search_options') }}"
            data-no-options="{{ __('frontend_list_template.no_options') }}" data-clear-choice="{{ __('frontend_list_template.clear_choice') }}">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="flt-filter-grid">
                <label>{{ __('message_center.source') }}
                    <select id="message-center-source" name="source" data-filter-searchable>
                        <option value="">{{ __('frontend_list_template.all') }}</option>
                        @foreach ($sources as $code => $name)
                            <option value="{{ $code }}" @selected(($filters['source'] ?? null) === (string) $code)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>{{ __('message_center.attributes.keyword') }}
                    <input type="search" name="keyword" maxlength="100" value="{{ $keyword }}" placeholder="{{ __('message_center.keyword') }}">
                </label>
            </div>
            <input type="hidden" name="per_page" value="{{ $records->perPage() }}">
            <div class="flt-filter-actions">
                <button class="flt-btn flt-primary" type="submit">{{ __('frontend_list_template.query') }}</button>
                <a class="flt-btn" data-mc-history-reset href="{{ route('message-center.index', ['tab' => $tab]) }}">{{ __('frontend_list_template.reset') }}</a>
            </div>
        </form>
        <section class="flt-card flt-records" data-mc-history-results>
            <div class="flt-toolbar">
                <span role="status">{{ __('frontend_list_template.records', ['count' => $records->total()]) }}</span>
            </div>
            <div class="flt-table-scroll {{ $records->isEmpty() ? 'is-empty' : '' }}" tabindex="0" role="region" aria-label="{{ __('message_center.title') }}">
                <table>
                    <thead><tr>
                        @foreach (['subject', 'source', 'sender', 'time', 'status'] as $column)<th scope="col">{{ __('message_center.'.$column) }}</th>@endforeach
                        <th scope="col">{{ __('frontend_list_template.columns.actions') }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($records as $record)
                            @php($message = $sent ? $record : $record->message)
                            <tr>
                                <td class="flt-name"><strong>{{ $message->title }}</strong></td><td>{{ $message->sender_portal_name }}</td>
                                <td>{{ $message->sender_name }}</td><td class="flt-time">{{ $formatTime($message->published_at) }}</td>
                                <td>
                                    @if ($sent)
                                        {{ __('message_center.read_progress', ['read' => $message->read_count, 'total' => $message->recipients_count]) }}
                                    @else
                                        <span class="flt-status" data-status="{{ $record->read_at ? 'disabled' : 'active' }}">{{ __('message_center.tabs.'.($record->read_at ? 'read' : 'unread')) }}</span>
                                        @unless ($message->isNotice())
                                            <span class="flt-status" data-status="{{ $record->processed_at ? 'active' : 'pending' }}">{{ __('message_center.tabs.'.($record->processed_at ? 'processed' : 'pending')) }}</span>
                                        @endunless
                                    @endif
                                </td>
                                <td><a class="flt-row-action" href="{{ route('message-center.index', [...$filters, 'page' => $records->currentPage(), 'message' => $message->getKey()]).'#message-detail' }}">{{ __('frontend_list_template.view') }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($records->isEmpty())<div class="flt-empty">{{ __('message_center.empty') }}</div>@endif
            <nav class="flt-pagination erp-message-pagination" aria-label="{{ __('frontend_list_template.pagination') }}">
                <form method="get" action="{{ route('message-center.index') }}" data-loading="off">
                    @foreach (\Illuminate\Support\Arr::except($filters, ['per_page']) as $field => $value)
                        <input type="hidden" name="{{ $field }}" value="{{ $value }}">
                    @endforeach
                    <label>{{ __('frontend_list_template.per_page') }}
                        <select name="per_page" onchange="this.form.requestSubmit()">
                            @foreach ([20, 50, 100] as $size)<option value="{{ $size }}" @selected($records->perPage() === $size)>{{ $size }}</option>@endforeach
                        </select>
                    </label>
                </form>
                @if ($records->previousPageUrl())<a class="flt-btn" href="{{ $records->previousPageUrl() }}">{{ __('frontend_list_template.previous') }}</a>@endif
                <strong>{{ __('frontend_list_template.page_label', ['page' => $records->currentPage(), 'pages' => $records->lastPage()]) }}</strong>
                @if ($records->nextPageUrl())<a class="flt-btn" href="{{ $records->nextPageUrl() }}">{{ __('frontend_list_template.next') }}</a>@endif
                <form method="get" action="{{ route('message-center.index') }}" data-loading="off">
                    @foreach ($filters as $field => $value)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endforeach
                    <label>{{ __('frontend_list_template.jump_to') }}<input name="page" type="number" min="1" max="{{ $records->lastPage() }}" required></label>
                    <button class="flt-btn flt-primary" type="submit">{{ __('frontend_list_template.jump') }}</button>
                </form>
            </nav>
        </section>
        @endunless
    </main>
@unless ($inDialog)
    <script src="/assets/erp/shopify-orders-filters.js?v=3" defer></script>
</body>
</html>
@endunless
