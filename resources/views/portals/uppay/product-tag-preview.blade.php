<p class="uppay-combined">{{ __('uppay_catalog.preview_summary', [
    'ready' => count($names), 'skipped' => $skipped, 'failed' => $failed, 'new' => count($newTags), 'categories' => count($newCategories),
]) }}</p>
@if($newCategories)
    <details><summary>{{ __('uppay_catalog.new_categories') }}</summary>{{ implode(' · ', $newCategories) }}</details>
@endif
@if($attached)
    <details><summary>{{ __('uppay_catalog.attached') }}</summary>{{ implode(' · ', $attached) }}</details>
@endif
@if($newTags)
    <details><summary>{{ __('uppay_catalog.new_tags') }}</summary>{{ implode(' · ', $newTags) }}</details>
@endif
<div class="flt-table-scroll uppay-insights">
    <table>
        <thead><tr>
            @foreach(['line', 'code', 'previous', 'category', 'tag', 'result'] as $field)
                <th>{{ __('uppay_catalog.'.$field) }}</th>
            @endforeach
        </tr></thead>
        <tbody data-preview-rows></tbody>
    </table>
</div>
<div class="uppay-unit">
    <button type="button" class="flt-btn" data-preview-step="-1">{{ __('uppay_products.previous') }}</button>
    <span data-preview-page></span>
    <button type="button" class="flt-btn" data-preview-step="1">{{ __('uppay_products.next') }}</button>
</div>
