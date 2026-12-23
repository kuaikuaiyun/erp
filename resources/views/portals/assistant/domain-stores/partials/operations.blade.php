@php($op = __('assistant.operations') + ['disabled' => __('assistant.domain_stores.form.owner_disabled')])
<dialog id="store-operations" aria-labelledby="operation-title">
    <script type="application/json" data-labels>@json($op)</script>
    <header>
        <strong id="operation-title">{{ $op['title'] }} · <span data-shop></span></strong>
        <button type="button" data-close class="close" aria-label="{{ $op['close'] }}">×</button>
    </header>
    <div class="op-body">
        <div class="op-bar">
            <span>{{ $op['before'] }}</span>
            <button type="button" class="btn btn-sm btn-primary" data-add hidden>{{ $op['add'] }}</button>
        </div>
        <p data-message role="status"></p>
        <form hidden data-loading="off">
            @csrf
            <fieldset>
                <div class="op-fields assistant-domain-stores-page">
                    <label>{{ $op['fields']['effective_from'] }} *
                        <input class="form-control" name="effective_from" type="datetime-local" step="1" required>
                    </label>
                    @foreach (['shop_name', 'domain'] as $field)
                        <label>{{ $op['fields'][$field] }} *
                            <input class="form-control" name="{{ $field }}" maxlength="{{ $field === 'domain' ? 191 : 100 }}" required>
                        </label>
                    @endforeach
                    @foreach (['project', 'operation_department_id', 'owner_user_id', 'region'] as $field)
                        <div>
                            <label for="op-{{ $field }}">{{ $op['fields'][$field] }} <span @if($field === 'region') data-op-required hidden @endif>*</span></label>
                            <select id="op-{{ $field }}" class="form-control" name="{{ $field }}" @required($field !== 'region')
                                data-placeholder="{{ __('assistant.domain_stores.form.picker_choose') }}"
                                data-search-placeholder="{{ __('assistant.domain_stores.form.picker_search', ['field' => $op['fields'][$field]]) }}"
                                data-no-results="{{ __('assistant.domain_stores.form.picker_empty') }}"
                                data-clear-text="{{ __('assistant.domain_stores.form.picker_clear') }}"></select>
                        </div>
                    @endforeach
                    <label>{{ $op['fields']['team'] }}
                        <input class="form-control" name="team" readonly>
                    </label>
                </div>
                <div class="text-danger" role="status" data-location-warning hidden>{{ $op['location_unresolved'] }}</div>
                <label class="op-reason">{{ $op['note'] }} *
                    <input class="form-control" name="reason" maxlength="255" required>
                </label>
                <div class="op-preview" aria-live="polite" hidden></div>
                <div class="text-right">
                    <button class="btn btn-sm btn-default" type="button" data-cancel>{{ $op['cancel'] }}</button>
                    <button class="btn btn-sm btn-primary" type="submit">{{ $op['preview'] }}</button>
                </div>
            </fieldset>
        </form>
        <div class="op-table">
            <table>
                <thead><tr>
                    <th>{{ $op['status'] }}</th>
                    <th>{{ $op['period'] }}</th>
                    <th>{{ $op['fields']['shop_name'] }} / {{ $op['fields']['domain'] }}</th>
                    @foreach (['operation_department_id', 'owner_user_id', 'team', 'region', 'project'] as $key)
                        <th>{{ $op['fields'][$key] }}</th>
                    @endforeach
                    <th>{{ $op['actions'] }}</th>
                </tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</dialog>
