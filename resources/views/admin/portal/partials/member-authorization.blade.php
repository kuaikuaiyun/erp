<div class="portal-side-note">
    <i class="fa fa-info-circle" aria-hidden="true"></i>
    <p>{{ __('portal.management.member_authorization_hint') }}</p>
</div>

@if ($memberOptions->isNotEmpty())
    <input type="search" class="form-control" data-portal-member-search
           placeholder="{{ __('portal.management.member_search') }}" aria-label="{{ __('portal.management.member_search') }}">
    <div class="portal-department-options">
        @foreach ($memberOptions as $member)
            @php
                $selected = in_array((int) $member->getKey(), $selectedMemberIds, true);
                $departmentNames = $member->departments->pluck('name')->join(' / ');
            @endphp
            <label class="portal-department-option @if ($selected) is-selected @endif" data-portal-member-option>
                <span class="portal-department-option-main">
                    <input type="checkbox" name="member_ids[]" value="{{ $member->getKey() }}" @checked($selected)>
                    <span class="portal-department-option-name">{{ __('portal.management.member_label', ['name' => $member->name, 'username' => $member->username]) }}</span>
                </span>
                @if ($departmentNames || (int) $member->status !== \App\Models\AdminUser::STATUS_ACTIVE)
                    <small>{{ $departmentNames }} @if ((int) $member->status !== \App\Models\AdminUser::STATUS_ACTIVE){{ __('portal.management.member_inactive') }}@endif</small>
                @endif
            </label>
        @endforeach
    </div>
    <p class="text-muted portal-department-empty" data-portal-member-no-match hidden>{{ __('portal.management.member_no_match') }}</p>
@else
    <p class="text-muted portal-department-empty">{{ __('portal.management.member_empty') }}</p>
@endif

@error('member_ids')
    <span class="help-block text-red">{{ $message }}</span>
@enderror
@error('member_ids.*')
    <span class="help-block text-red">{{ $message }}</span>
@enderror
