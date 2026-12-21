@php
    use App\Models\AssistantDomainStore;
    use App\Portals\FashionLogistics\FashionOrderListFilters;

    $selectedRegion = $filters['region'] ?? '';
    $selectedTimezone = $filters['timezone'] ?? FashionOrderListFilters::DEFAULT_TIMEZONE;
@endphp
<div class="form-group">
    <label for="{{ $filterPrefix }}-region">{{ $listText('region') }}</label>
    <select data-fashion-searchable class="form-control" id="{{ $filterPrefix }}-region" name="region">
        <option value="">{{ $listText('all_regions') }}</option>
        @foreach(AssistantDomainStore::regionLabels() as $value => $label)
            <option value="{{ $value }}" @selected($selectedRegion === $value)>{{ $label }}</option>
        @endforeach
        <option value="{{ FashionOrderListFilters::UNSET_REGION }}" @selected($selectedRegion === FashionOrderListFilters::UNSET_REGION)>{{ $listText('unset_region') }}</option>
    </select>
</div>
<div class="form-group">
    <label for="{{ $filterPrefix }}-timezone">{{ $listText('timezone') }}</label>
    <select data-fashion-searchable class="form-control" id="{{ $filterPrefix }}-timezone" name="timezone">
        @foreach(FashionOrderListFilters::timezones() as $value)
            <option value="{{ $value }}" @selected($selectedTimezone === $value)>{{ $listText($value === FashionOrderListFilters::DEFAULT_TIMEZONE ? 'beijing_timezone' : 'utc_timezone', ['offset' => $value]) }}</option>
        @endforeach
    </select>
</div>
<div class="flt-time-range" role="group" aria-label="{{ $listText('paid_date_range') }}">
    @foreach(['date_from' => 'paid_date_from', 'date_to' => 'paid_date_to'] as $name => $label)
        <div class="form-group">
            <label for="{{ $filterPrefix }}-{{ $name }}">{{ $listText($label) }}</label>
            <input class="form-control" type="date" id="{{ $filterPrefix }}-{{ $name }}" name="{{ $name }}" value="{{ $filters[$name] ?? '' }}">
        </div>
    @endforeach
</div>
