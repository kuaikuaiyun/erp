@extends('portal.layout')

@section('page_title', __('internal_message_preview.title'))

@push('styles')
    <link rel="stylesheet" href="/css/frontend-list-template.css?v=20261125-1">
    <link rel="stylesheet" href="/css/internal-message-preview.css?v=1">
@endpush

@section('content')
@php
    $listRoute = 'operation.internal-messages.preview';
    $recordsAnchor = '#message-preview-records';
    $returnUrl = $recipients->url($recipients->currentPage());
    $formatTime = static fn ($time) => $time?->copy()->timezone('Asia/Shanghai')->format('Y-m-d H:i') ?? __('internal_message_preview.missing_value');
    $statStyles = [
        'total' => ['blue', 'list-alt'],
        'unread' => ['cyan', 'envelope-o'],
        'read' => ['green', 'check'],
        'pending' => ['orange', 'clock-o'],
        'completed' => ['gray', 'check-square-o'],
    ];
@endphp
<section class="content-header">
    <h1>{{ __('internal_message_preview.title') }}</h1>
</section>
<section class="content flt internal-message-preview">
    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="get" action="{{ route($listRoute) }}" class="flt-card flt-filters" data-loading="region" data-loading-target="#message-preview-records"
        data-logistics-filters data-search-options="{{ __('frontend_list_template.search_options') }}"
        data-no-options="{{ __('frontend_list_template.no_options') }}" data-clear-choice="{{ __('frontend_list_template.clear_choice') }}">
        <input type="hidden" name="per_page" value="{{ $recipients->perPage() }}">
        <div class="flt-filter-grid">
            <div>
                <label class="flt-field-label" for="message-preview-source">{{ __('internal_message_preview.fields.source') }}</label>
                <select id="message-preview-source" name="source" data-filter-searchable>
                    <option value="">{{ __('frontend_list_template.all') }}</option>
                    @foreach ($sources as $code => $name)
                        <option value="{{ $code }}" @selected(($filters['source'] ?? '') === (string) $code)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            @foreach (['read_state' => ['unread', 'read'], 'work_state' => ['pending', 'completed']] as $field => $choices)
                <div>
                    <label class="flt-field-label" for="message-preview-{{ $field }}">{{ __('internal_message_preview.fields.'.$field) }}</label>
                    <select id="message-preview-{{ $field }}" name="{{ $field }}">
                        <option value="">{{ __('frontend_list_template.all') }}</option>
                        @foreach ($choices as $value)
                            <option value="{{ $value }}" @selected(($filters[$field] ?? '') === $value)>{{ __('internal_message_preview.'.$value) }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
            <label>{{ __('internal_message_preview.attributes.keyword') }}
                <input name="keyword" type="search" maxlength="100" value="{{ $filters['keyword'] ?? '' }}" placeholder="{{ __('internal_message_preview.keyword_placeholder') }}">
            </label>
        </div>
        <div class="flt-filter-actions">
            <button class="flt-btn flt-primary" type="submit"><i class="fa fa-search" aria-hidden="true"></i> {{ __('frontend_list_template.query') }}</button>
            <a class="flt-btn" href="{{ route($listRoute, ['per_page' => $recipients->perPage()]) }}" data-loading="region" data-loading-target="#message-preview-records">{{ __('frontend_list_template.reset') }}</a>
        </div>
    </form>

    <section class="flt-stat-grid" aria-label="{{ __('internal_message_preview.stats_title') }}">
        @foreach ($stats as $key => $count)
            <article class="flt-stat" data-stat-tone="{{ $statStyles[$key][0] }}">
                <div><h3>{{ __('internal_message_preview.'.$key) }}</h3><p><strong>{{ $count }}</strong><span>{{ __('frontend_list_template.stats_unit') }}</span></p></div>
                <span class="flt-stat-icon"><i class="fa fa-{{ $statStyles[$key][1] }}" aria-hidden="true"></i></span>
            </article>
        @endforeach
    </section>

    <section class="flt-card flt-records" id="message-preview-records">
        <div class="flt-toolbar">
            <div class="flt-selection">
                <span>{{ __('frontend_list_template.records', ['count' => $recipients->total()]) }}</span>
                <span class="flt-toolbar-divider" aria-hidden="true"></span>
                <span>{{ __('internal_message_preview.preview_hint') }}</span>
            </div>
            <div class="flt-toolbar-actions">
                <a class="flt-btn" href="{{ route('operation.internal-messages.index', ['status' => 'all']) }}">{{ __('internal_message_preview.original_inbox') }}</a>
            </div>
        </div>
        <div class="flt-table-region">
            <div class="flt-table-scroll {{ $recipients->isEmpty() ? 'is-empty' : '' }}" tabindex="0" role="region" aria-label="{{ __('internal_message_preview.title') }}">
                <table>
                    <caption class="flt-sr-only">{{ __('internal_message_preview.title') }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ __('frontend_list_template.columns.id') }}</th>
                            @foreach (['title', 'source', 'sender', 'published_at', 'read_state', 'work_state', 'action'] as $column)
                                <th scope="col" class="message-preview-column-{{ $column }}">{{ __('internal_message_preview.fields.'.$column) }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recipients as $recipient)
                            @php($message = $recipient->message)
                            <tr data-message-id="{{ $message->getKey() }}">
                                <td>{{ $message->getKey() }}</td>
                                <td class="flt-name"><strong>{{ $message->title }}</strong></td>
                                <td>{{ $message->sender_portal_name }}</td>
                                <td>{{ $message->sender_name }}</td>
                                <td class="flt-time">{{ $formatTime($message->published_at) }}</td>
                                <td><span class="flt-status" data-status="{{ $recipient->read_at ? 'disabled' : 'unread' }}">{{ __('internal_message_preview.'.($recipient->read_at ? 'read' : 'unread')) }}</span></td>
                                <td><span class="flt-status" data-status="{{ $recipient->processed_at ? 'active' : 'pending' }}">{{ __('internal_message_preview.'.($recipient->processed_at ? 'completed' : 'pending')) }}</span></td>
                                <td><a class="flt-row-action" id="message-preview-link-{{ $message->getKey() }}"
                                    href="{{ route($listRoute, [...$filters, 'page' => $recipients->currentPage(), 'message' => $message->getKey()]) }}"
                                    aria-label="{{ __('internal_message_preview.open_detail', ['title' => $message->title]) }}">{{ __('frontend_list_template.view') }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($recipients->isEmpty())
                <div class="flt-empty">
                    <i class="fa fa-search" aria-hidden="true"></i>
                    <h4>{{ __('internal_message_preview.empty_title') }}</h4>
                    <p>{{ __('internal_message_preview.empty_hint') }}</p>
                </div>
            @endif
        </div>

        <nav class="flt-pagination" aria-label="{{ __('frontend_list_template.pagination') }}" data-loading="region" data-loading-target="#message-preview-records">
            <form method="get" action="{{ route($listRoute).$recordsAnchor }}">
                @foreach (Illuminate\Support\Arr::except($filters, ['per_page']) as $field => $value)
                    <input type="hidden" name="{{ $field }}" value="{{ $value }}">
                @endforeach
                <label>{{ __('frontend_list_template.per_page') }}
                    <select name="per_page" aria-label="{{ __('frontend_list_template.page_size') }}" onchange="this.form.requestSubmit()">
                        @foreach ($pageSizes as $size)
                            <option value="{{ $size }}" @selected($recipients->perPage() === $size)>{{ $size }}</option>
                        @endforeach
                    </select>
                </label>
            </form>
            @if ($recipients->onFirstPage())
                <button class="flt-btn" type="button" disabled>{{ __('frontend_list_template.previous') }}</button>
            @else
                <a class="flt-btn" href="{{ $recipients->previousPageUrl().$recordsAnchor }}">{{ __('frontend_list_template.previous') }}</a>
            @endif
            <strong>{{ __('frontend_list_template.page_label', ['page' => $recipients->currentPage(), 'pages' => $recipients->lastPage()]) }}</strong>
            @if ($recipients->hasMorePages())
                <a class="flt-btn" href="{{ $recipients->nextPageUrl().$recordsAnchor }}">{{ __('frontend_list_template.next') }}</a>
            @else
                <button class="flt-btn" type="button" disabled>{{ __('frontend_list_template.next') }}</button>
            @endif
            <form method="get" action="{{ route($listRoute).$recordsAnchor }}">
                @foreach ($filters as $field => $value)
                    <input type="hidden" name="{{ $field }}" value="{{ $value }}">
                @endforeach
                <label>{{ __('frontend_list_template.jump_to') }}
                    <input name="page" type="number" min="1" max="{{ $recipients->lastPage() }}" step="1" required placeholder="{{ __('frontend_list_template.page_placeholder') }}">
                </label>
                <button class="flt-btn flt-primary" type="submit">{{ __('frontend_list_template.jump') }}</button>
            </form>
        </nav>
    </section>

    @if ($detail)
        @php($message = $detail->message)
        <dialog class="flt-dialog message-preview-dialog" open data-message-preview-dialog data-message-id="{{ $message->getKey() }}"
            data-return-url="{{ $returnUrl }}" aria-labelledby="message-preview-dialog-title">
            <header>
                <h3 id="message-preview-dialog-title">{{ __('internal_message_preview.detail') }}</h3>
                <a class="flt-icon-close" href="{{ $returnUrl }}" aria-label="{{ __('frontend_list_template.close') }}">&times;</a>
            </header>
            <div class="flt-dialog-content">
                <h4>{{ $message->title }}</h4>
                <dl>
                    <dt>{{ __('internal_message_preview.fields.source') }}</dt><dd>{{ $message->sender_portal_name }}</dd>
                    <dt>{{ __('internal_message_preview.fields.sender') }}</dt><dd>{{ $message->sender_name }}</dd>
                    <dt>{{ __('internal_message_preview.fields.published_at') }}</dt><dd>{{ $formatTime($message->published_at) }}</dd>
                    <dt>{{ __('internal_message_preview.fields.read_state') }}</dt><dd>{{ __('internal_message_preview.'.($detail->read_at ? 'read' : 'unread')) }}</dd>
                    <dt>{{ __('internal_message_preview.fields.read_at') }}</dt><dd>{{ $formatTime($detail->read_at) }}</dd>
                    <dt>{{ __('internal_message_preview.fields.work_state') }}</dt><dd>{{ __('internal_message_preview.'.($detail->processed_at ? 'completed' : 'pending')) }}</dd>
                    @if ($detail->processed_at)
                        <dt>{{ __('internal_message_preview.fields.processed_at') }}</dt><dd>{{ $formatTime($detail->processed_at) }}</dd>
                        <dt>{{ __('internal_message_preview.fields.processed_by') }}</dt><dd>{{ $detail->processedByUser?->name ?: ($detail->processedByUser?->username ?: __('internal_message_preview.missing_value')) }}</dd>
                    @endif
                </dl>
                @if (filled($message->content))
                    <div class="message-preview-body">{{ $message->content }}</div>
                @elseif ($message->images->isEmpty())
                    <p class="message-preview-body">{{ __('internal_message_preview.no_text') }}</p>
                @endif
                @if ($message->images->isNotEmpty())
                    <div class="message-preview-images">
                        @foreach ($message->images as $image)
                            @php($imageUrl = route('internal-messages.images.show', [$message, $image]))
                            <a href="{{ $imageUrl }}" target="_blank" rel="noopener"
                                aria-label="{{ __('internal_message_preview.image_link', ['name' => $image->original_name]) }}">
                                <img src="{{ $imageUrl }}" alt="{{ $image->original_name }}" loading="lazy">
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
            <footer><a class="flt-btn" href="{{ $returnUrl }}">{{ __('frontend_list_template.close') }}</a></footer>
        </dialog>
    @endif
</section>
@endsection

@push('scripts')
    <script src="/assets/erp/shopify-orders-filters.js?v=3" defer></script>
    @if ($detail)
        <script>
            (function () {
                const dialog = document.querySelector('[data-message-preview-dialog]');
                if (typeof dialog?.showModal !== 'function') return;

                dialog.removeAttribute('open');
                dialog.showModal();
                dialog.addEventListener('close', function () {
                    window.history.replaceState(window.history.state, '', dialog.dataset.returnUrl);
                    document.getElementById('message-preview-link-' + dialog.dataset.messageId)?.focus();
                });
            })();
        </script>
    @endif
@endpush
