@php
    $t = fn (string $key, array $parameters = []): string => __('assistant.domain_stores.team_mapping.'.$key, $parameters);
    $regionText = fn (?string $code): string => $regionLabels[$code] ?? __('assistant.domain_stores.regions.unset');
    $selectedRegion = $preview === null ? $regions->get($team) : $preview['region'];
    $companyBindings = $mappings->groupBy(fn (string $name) => $name, preserveKeys: true);
@endphp

<div data-team-mapping-content>
    <p class="text-muted">{{ $t('instructions') }}</p>

    @if (isset($notice))
        <div class="alert alert-success" role="status">{{ $notice }}</div>
    @endif

    <details class="flt-guidance assistant-team-create">
        <summary><i class="fa fa-plus" aria-hidden="true"></i> {{ $t('add_team') }}</summary>
        <form method="post" data-loading="off" action="{{ route('assistant.domain-stores.teams.update') }}">
            @csrf
            <input type="hidden" name="action" value="create">
            <div class="form-group">
                <label for="store-new-team-name">{{ $t('team') }}</label>
                <input class="form-control" id="store-new-team-name" name="team" maxlength="100" required>
            </div>
            <button type="submit" class="flt-btn flt-primary">{{ $t('save_team') }}</button>
        </form>
    </details>

    <form method="post" data-loading="off" action="{{ route('assistant.domain-stores.teams.update') }}">
        @csrf
        <input type="hidden" name="action" value="preview">
        <div class="assistant-team-mapping-fields">
            <div class="form-group">
                <label for="store-team-name">{{ $t('team') }}</label>
                <select class="form-control" id="store-team-name" name="team" data-team-mapping-picker data-filter-multiselect
                    data-placeholder="{{ $t('choose_team') }}" data-search-placeholder="{{ $t('search_team') }}"
                    data-no-results="{{ __('frontend_list_template.no_options') }}" required>
                    <option value="">{{ $t('choose_team') }}</option>
                    @foreach ($teamNames as $name)
                        <option value="{{ $name }}" @selected($name === $team)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="store-team-companies">{{ $t('companies') }}</label>
                @if ($team === '')
                    <input id="store-team-companies" class="form-control" value="{{ $t('choose_team') }}" disabled>
                @else
                    <select id="store-team-companies" name="company_ids[]" class="form-control" multiple data-filter-multiselect
                        data-placeholder="{{ $t('choose_companies') }}" data-search-placeholder="{{ $t('search_companies') }}"
                        data-no-results="{{ __('frontend_list_template.no_options') }}" data-select-all-text="{{ __('frontend_list_template.select_all_options') }}"
                        data-clear-text="{{ __('frontend_list_template.clear_choice') }}">
                        @foreach ($companies as $id => $name)
                            @php
                                $otherTeam = $mappings->has($id) && $mappings[$id] !== $team;
                            @endphp
                            <option value="{{ $id }}" @selected(in_array((int) $id, $selected, true)) @disabled($otherTeam)>
                                {{ $name }}@if ($otherTeam) · {{ $t('bound_to_team', ['team' => $mappings[$id]]) }}@endif
                            </option>
                        @endforeach
                    </select>
                @endif
            </div>
            @if ($team !== '')
                <div class="form-group">
                    <label for="store-team-region">{{ __('assistant.domain_stores.regions.default') }}</label>
                    @if ($team === $manualRegionTeam)
                        <input id="store-team-region" class="form-control" value="{{ __('assistant.domain_stores.regions.manual') }}" readonly>
                    @else
                        <select id="store-team-region" name="region" class="form-control">
                            <option value="">{{ __('assistant.domain_stores.regions.unset') }}</option>
                            @foreach ($regionLabels as $code => $label)
                                <option value="{{ $code }}" @selected($selectedRegion === $code)>{{ $label }}</option>
                            @endforeach
                        </select>
                    @endif
                </div>
            @endif
        </div>
        <div class="flt-filter-actions">
            <button type="submit" class="flt-btn flt-primary" @disabled($team === '')>{{ $t('preview') }}</button>
        </div>
    </form>

    @if ($preview !== null)
        @php
            $removedIds = $mappings->filter(fn ($name) => $name === $team)->keys()->diff($selected);
        @endphp
        <div class="box" data-team-mapping-preview>
            <div class="box-header with-border">
                <h3 class="box-title">{{ $t('preview_summary', ['team' => $team, 'count' => $preview['count']]) }}</h3>
            </div>
            <div class="box-body">
                @if ($removedIds->isNotEmpty())
                    <p>{{ $t('removed_companies', ['companies' => $removedIds->map(fn ($id) => $companyNames[$id] ?? '#'.$id)->implode('、')]) }}</p>
                @endif
                @if ($preview['count'] > count($preview['changes']))
                    <p>{{ $t('preview_limit', ['count' => count($preview['changes'])]) }}</p>
                @endif
                @if ($preview['count'] === 0)
                    <p>{{ $t('preview_no_changes') }}</p>
                @endif
                @if ($preview['changes'] !== [])
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>{{ __('assistant.domain_stores.fields.shop_name') }}</th>
                                    <th>{{ __('assistant.domain_stores.fields.domain') }}</th>
                                    <th>{{ $t('previous_team') }}</th>
                                    <th>{{ $t('new_team') }}</th>
                                    <th>{{ __('assistant.domain_stores.regions.previous') }}</th>
                                    <th>{{ __('assistant.domain_stores.regions.new') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($preview['changes'] as $change)
                                    <tr>
                                        <td>{{ $change['store']->shop_name }}</td>
                                        <td>{{ $change['store']->domain }}</td>
                                        <td>{{ $change['before'] ?: $t('unassigned') }}</td>
                                        <td>{{ $team }}</td>
                                        <td>{{ $regionText($change['before_region']) }}</td>
                                        <td>{{ $regionText($change['new_region']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                @if ($preview['unmapped']->isNotEmpty())
                    <p><strong>{{ $t('unmapped_companies') }}</strong></p>
                    <ul>
                        @foreach ($preview['unmapped'] as $id => $count)
                            <li>{{ $companyNames[$id] ?? '#'.$id }} · {{ $t('store_count', ['count' => $count]) }}</li>
                        @endforeach
                    </ul>
                @endif
                <form method="post" data-loading="off" action="{{ route('assistant.domain-stores.teams.update') }}">
                    @csrf
                    <input type="hidden" name="team" value="{{ $team }}">
                    <input type="hidden" name="action" value="apply">
                    <input type="hidden" name="revision" value="{{ $preview['revision'] }}">
                    @if ($team !== $manualRegionTeam)
                        <input type="hidden" name="region" value="{{ $selectedRegion }}">
                    @endif
                    @foreach ($selected as $id)
                        <input type="hidden" name="company_ids[]" value="{{ $id }}">
                    @endforeach
                    <button type="submit" class="flt-btn flt-primary">{{ $t('apply') }}</button>
                </form>
            </div>
        </div>
    @endif

    <section class="assistant-team-bindings" aria-labelledby="assistant-team-bindings-title">
        <h3 id="assistant-team-bindings-title">{{ $t('current') }}</h3>
        <ul class="assistant-team-bindings-list">
            @forelse ($companyBindings->keys()->merge($regions->keys())->unique() as $name)
                @php($mapping = $companyBindings->get($name, collect()))
                <li class="assistant-team-binding-row{{ $name === $team ? ' is-selected' : '' }}">
                    <div class="assistant-team-binding-name">
                        <strong>{{ $name }}</strong>
                        <span>{{ $t('company_count', ['count' => $mapping->count()]) }}</span>
                        <span>{{ $name === $manualRegionTeam ? __('assistant.domain_stores.regions.manual') : $regionText($regions->get($name)) }}</span>
                    </div>
                    <div class="assistant-team-binding-departments">
                        @foreach ($mapping->keys() as $id)
                            <span>{{ $companyNames[$id] ?? '#'.$id }}</span>
                        @endforeach
                    </div>
                    <button type="button" class="flt-btn assistant-team-binding-edit" data-team-mapping-select="{{ $name }}"
                        aria-label="{{ $t('edit_team_bindings', ['team' => $name]) }}">
                        <i class="fa fa-pencil" aria-hidden="true"></i> {{ $t('edit_bindings') }}
                    </button>
                </li>
            @empty
                <li class="assistant-team-bindings-empty text-muted">{{ $t('no_mappings') }}</li>
            @endforelse
        </ul>
    </section>

    @if ($legacyMappings->isNotEmpty())
        <details class="flt-guidance assistant-team-create">
            <summary>{{ $t('legacy_department_mappings') }}</summary>
            <ul class="assistant-team-bindings-list">
                @foreach ($legacyMappings->groupBy(fn (string $name) => $name, preserveKeys: true) as $name => $mapping)
                    <li class="assistant-team-binding-row">
                        <div class="assistant-team-binding-name"><strong>{{ $name }}</strong></div>
                        <div class="assistant-team-binding-departments">
                            @foreach ($mapping->keys() as $id)
                                <span>{{ $departmentNames[$id] ?? '#'.$id }}</span>
                            @endforeach
                        </div>
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
</div>
