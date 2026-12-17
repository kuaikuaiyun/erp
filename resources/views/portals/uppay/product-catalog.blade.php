<datalist id="uppay-tag-options">
    @foreach($tags as $id => $tag)
        <option value="{{ $tag }}" data-category="{{ $categories->get($parents[$id])?->name }}">{{ $categories->get($parents[$id])?->name }}</option>
    @endforeach
</datalist>
<template data-category-field>
    <label>{{ __('uppay_catalog.category') }}
        <select name="category_name">
            <option value="">{{ __('uppay_catalog.category_hint') }}</option>
            @foreach($categories as $category)<option value="{{ $category->name }}">{{ $category->name }}</option>@endforeach
        </select>
    </label>
</template>
<dialog class="flt-dialog uppay-catalog" data-catalog-dialog aria-labelledby="uppay-catalog-heading"
    data-error="{{ __('uppay_products.request_failed') }}" data-merge-limit="{{ __('uppay_catalog.merge_limit') }}"
    data-loading-label="{{ __('uppay_products.detail_loading') }}" data-preview-label="{{ __('uppay_catalog.preview') }}"
    data-confirm-label="{{ __('uppay_catalog.save') }}">
    <form method="post" data-loading="off">
        <header>
            <h3 id="uppay-catalog-heading"></h3>
            <button type="button" class="flt-icon-close" data-catalog-close aria-label="{{ __('uppay_products.close') }}">×</button>
        </header>
        <div class="flt-dialog-content">
            <div data-catalog-fields></div>
        </div>
        <footer>
            <button type="button" class="flt-btn" data-catalog-close>{{ __('uppay_products.close') }}</button>
            <button type="submit" class="flt-btn flt-primary">{{ __('uppay_catalog.save') }}</button>
        </footer>
    </form>
</dialog>
<template data-catalog-template="category" data-url="{{ route('uppay.product-analysis.catalog.tag') }}">
    <input type="hidden" name="level" value="category">
    <label>{{ __('uppay_catalog.category') }}
        <select name="category_id">
            <option value="">{{ __('uppay_catalog.new_category') }}</option>
            @foreach($categories as $id => $category)
                <option value="{{ $id }}" data-service="{{ (int) $category->is_service }}">{{ $category->name }}</option>
            @endforeach
        </select>
    </label>
    <label>{{ __('uppay_catalog.category_name') }}<input type="text" name="tag_name" required maxlength="80"></label>
    <label class="uppay-inline"><input type="checkbox" name="is_service" value="1">{{ __('uppay_catalog.service_flag') }}</label>
    <p>{{ __('uppay_catalog.category_help') }}</p>
</template>
<template data-catalog-template="tag" data-url="{{ route('uppay.product-analysis.catalog.tag') }}">
    <input type="hidden" name="level" value="tag">
    <label>{{ __('uppay_catalog.manage') }}
        <select name="tag_id">
            <option value="">{{ __('uppay_catalog.new_tag') }}</option>
            @foreach($tags as $id => $tag)<option value="{{ $id }}" data-parent="{{ $parents[$id] }}">{{ $tag }}</option>@endforeach
        </select>
    </label>
    <label>{{ __('uppay_catalog.tag_name') }}<input type="text" name="tag_name" required maxlength="80"></label>
    <label>{{ __('uppay_catalog.category') }}
        <select name="category_id" required>
            <option value="">{{ __('uppay_catalog.category_hint') }}</option>
            @foreach($categories as $id => $category)<option value="{{ $id }}">{{ $category->name }}</option>@endforeach
        </select>
    </label>
    <p>{{ __('uppay_catalog.category_help') }}</p>
</template>
<template data-catalog-template="assign" data-url="{{ route('uppay.product-analysis.catalog.assign') }}">
    <label>{{ __('uppay_catalog.tag') }}
        <input name="tag_name" list="uppay-tag-options" required maxlength="80" placeholder="{{ __('uppay_catalog.type_tag') }}">
    </label>
    <label class="uppay-inline"><input type="checkbox" name="clear" value="1" data-clear-tag>{{ __('uppay_catalog.clear_tag') }}</label>
</template>
<template data-catalog-template="merge" data-url="{{ route('uppay.product-analysis.catalog.merge') }}"></template>
<template data-catalog-template="undo" data-url="{{ route('uppay.product-analysis.catalog.undo') }}">
    <p>{{ __('uppay_catalog.undo_help') }}</p>
</template>
<template data-catalog-template="export" data-url="{{ route('uppay.product-analysis.export') }}">
    <p>{{ __('uppay_catalog.export_help') }}</p>
    @foreach(['pending', 'all', 'selected'] as $scope)
        <label class="flt-export-choice">
            <input type="radio" name="scope" value="{{ $scope }}" @checked($scope === 'pending')>
            {{ __('uppay_catalog.scopes.'.$scope) }}
        </label>
    @endforeach
</template>
<template data-catalog-template="import" data-url="{{ route('uppay.product-analysis.catalog.import') }}">
    <label>{{ __('uppay_catalog.import_help') }}
        <input type="file" name="file" accept=".xlsx" required>
    </label>
    <label class="uppay-inline"><input type="checkbox" name="overwrite" value="1">{{ __('uppay_catalog.overwrite') }}</label>
    <div data-tag-preview></div>
</template>
