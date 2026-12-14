@php
    $storeId = data_get($record, 'assistant_domain_store_id');
    $domain = trim((string) data_get($record, 'store_domain'));
    if (!$storeId && $domain !== '') {
        $matches = $operatorStores->filter(fn ($store) => strcasecmp(trim($store['domain']), $domain) === 0);
        if ($matches->count() === 1) $storeId = $matches->first()['id'];
    }
    $selected = old("{$group}.{$index}.assistant_domain_store_id", $storeId);
    $required = $storeId || $domain !== '';
@endphp
<td>
    <select class="form-control" name="{{ $group }}[{{ $index }}][assistant_domain_store_id]" @required($required)>
        <option value="">{{ $required ? '请重新选择绑定店铺' : '未绑定店铺' }}</option>
        @foreach($operatorStores as $store)
            <option value="{{ $store['id'] }}" data-project-error="{{ $store['project_error'] }}"
                @selected((int) $selected === (int) $store['id'])>{{ $store['domain'] }} · {{ $store['project'] ?: '未设置项目' }}</option>
        @endforeach
    </select>
</td>
