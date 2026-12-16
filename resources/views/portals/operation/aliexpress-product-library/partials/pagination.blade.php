<nav class="flt-pagination" aria-label="{{ __('frontend_list_template.pagination') }}" data-loading="region" data-loading-target="#ae-records">
    <form method="get" action="{{ $action }}" data-loading="region" data-loading-target="#ae-records">
        @foreach ($filters as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        <label>{{ __('frontend_list_template.per_page') }}
            <select name="per_page" data-page-size aria-label="{{ __('frontend_list_template.page_size') }}">
                @foreach ([20, 50, 100] as $size)
                    <option @selected($size === $perPage)>{{ $size }}</option>
                @endforeach
            </select>
        </label>
    </form>
    @if ($products->onFirstPage())
        <button type="button" class="flt-btn" disabled>{{ __('frontend_list_template.previous') }}</button>
    @else
        <a class="flt-btn" href="{{ $products->previousPageUrl() }}">{{ __('frontend_list_template.previous') }}</a>
    @endif
    <strong>{{ __('frontend_list_template.page_label', ['page' => $products->currentPage(), 'pages' => $products->lastPage()]) }}</strong>
    @if ($products->hasMorePages())
        <a class="flt-btn" href="{{ $products->nextPageUrl() }}">{{ __('frontend_list_template.next') }}</a>
    @else
        <button type="button" class="flt-btn" disabled>{{ __('frontend_list_template.next') }}</button>
    @endif
    <form method="get" action="{{ $action }}" data-loading="region" data-loading-target="#ae-records">
        @foreach ($filters as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        <input type="hidden" name="per_page" value="{{ $perPage }}">
        <label>{{ __('frontend_list_template.jump_to') }}
            <input type="number" name="page" min="1" max="{{ $products->lastPage() }}" step="1" required aria-label="{{ __('frontend_list_template.page_placeholder') }}">
        </label>
        <button type="submit" class="flt-btn flt-primary">{{ __('frontend_list_template.jump') }}</button>
    </form>
</nav>
