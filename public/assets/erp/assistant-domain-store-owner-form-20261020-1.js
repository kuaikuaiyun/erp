(function (window, document) {
    'use strict';

    if (window.ErpAssistantOwnerFormLoaded) return;
    window.ErpAssistantOwnerFormLoaded = true;

    function appendOption(ownerSelect, value, text, selected, team) {
        var option = document.createElement('option');
        option.value = String(value || '');
        option.textContent = text || '';
        option.selected = Boolean(selected);
        if (team) option.dataset.storeTeam = team;
        ownerSelect.appendChild(option);
    }

    function candidateLabel(candidate, translations) {
        var label = String(candidate.name || candidate.username || '');
        var distinctUsername = candidate.username && String(candidate.username) !== label;

        if (candidate.is_disabled) {
            label += ' [' + translations.disabled + ']';
        }
        if (distinctUsername) {
            label += ' (' + candidate.username + ')';
        }

        if (candidate.departments) {
            label += ' - ' + candidate.departments;
        }

        return label;
    }

    function formConfig(form) {
        var configNode = form ? form.querySelector('[data-owner-form-config]') : null;

        if (configNode) {
            try {
                return JSON.parse(configNode.textContent || '{}');
            } catch (error) {
                return {};
            }
        }

        return window.ErpAssistantDomainStoreOwnerForm || {};
    }

    function populateOwners(form, departmentSelect, ownerSelect) {
        var config = formConfig(form);
        var candidates = config.candidates || {};
        var translations = config.translations || {};
        var departmentId = String(departmentSelect.value || '');
        var initialDepartmentId = config.selectedDepartmentId === null || config.selectedDepartmentId === undefined
            ? ''
            : String(config.selectedDepartmentId);
        var initialOwnerId = config.selectedOwnerId === null || config.selectedOwnerId === undefined
            ? ''
            : String(config.selectedOwnerId);
        var edit = form.querySelector('[data-stored-owner-effective-at]');
        var storedDepartmentId = String(config.storedDepartmentId ?? '');
        var restoringDepartment = edit && departmentId === storedDepartmentId;
        var selectedOwnerId = restoringDepartment ? String(config.storedOwnerId ?? '')
            : (departmentId === initialDepartmentId ? initialOwnerId : '');
        var rows = candidates[departmentId] || [];
        var outside = restoringDepartment ? config.storedOwnerOutsideScope : null;
        var isReserve = departmentId === 'reserve';
        var requiredMarker = form.querySelector('[data-owner-required-marker]');
        if (requiredMarker) requiredMarker.hidden = isReserve;

        if (isReserve) {
            ownerSelect.innerHTML = '';
            appendOption(ownerSelect, '', translations.reserve, true);
            ownerSelect.disabled = true;
            return;
        }

        ownerSelect.innerHTML = '';
        appendOption(ownerSelect, '', departmentId && !rows.length ? translations.empty : translations.chooseOwner, !selectedOwnerId);

        rows.forEach(function (candidate) {
            appendOption(ownerSelect, candidate.id, candidateLabel(candidate, translations), String(candidate.id) === String(selectedOwnerId || ''), candidate.team);
        });
        if (outside) {
            appendOption(ownerSelect, outside.id, candidateLabel(outside, translations) + ' - ' + translations.outsideScope, true);
        }

        ownerSelect.disabled = !outside && (!departmentId || rows.length === 0);
    }

    function updateEffectiveTime(form, departmentSelect, ownerSelect, config) {
        var time = form.querySelector('[data-stored-owner-effective-at]');
        if (!time) return;

        var changed = departmentSelect.value !== String(config.storedDepartmentId ?? '')
            || ownerSelect.value !== String(config.storedOwnerId ?? '');
        time.readOnly = !changed;
        time.required = changed;
        time.value = changed ? '' : time.dataset.storedOwnerEffectiveAt;
        var requiredMarker = form.querySelector('[data-owner-time-required]');
        if (requiredMarker) requiredMarker.hidden = !changed;
        time.dispatchEvent(new Event('change', {bubbles: true}));
    }

    document.addEventListener('change', function (event) {
        var departmentSelect = event.target.closest('[data-owner-operation-department]');
        var changedOwnerSelect = event.target.closest('[data-owner-user]');

        if (!departmentSelect && !changedOwnerSelect) {
            return;
        }

        var form = (departmentSelect || changedOwnerSelect).closest('.assistant-domain-store-form');
        var ownerSelect = form ? form.querySelector('[data-owner-user]') : null;

        if (!form || !ownerSelect) {
            return;
        }

        var config = formConfig(form);
        if (departmentSelect) {
            var effectiveAt = form.querySelector('[name="owner_effective_at"]');
            if (effectiveAt && !effectiveAt.hasAttribute('data-stored-owner-effective-at')
                && (departmentSelect.value === 'reserve' || config.selectedDepartmentId === 'reserve')) {
                effectiveAt.value = '';
            }
            populateOwners(form, departmentSelect, ownerSelect);
        }
        var selectedDepartment = form.querySelector('[data-owner-operation-department]');
        updateEffectiveTime(form, selectedDepartment, ownerSelect, config);

        var teamPreview = form.querySelector('[data-store-team-preview]');
        if (teamPreview) {
            var option = ownerSelect.options[ownerSelect.selectedIndex];
            teamPreview.value = (option && option.dataset.storeTeam) || teamPreview.dataset.teamFallback;
            var region = form.querySelector('[data-store-region]');
            if (region) {
                if (!region.disabled) region.dataset.manualValue = region.value;
                var departmentOption = selectedDepartment.options[selectedDepartment.selectedIndex];
                var isManual = departmentOption?.hasAttribute('data-manual-region');
                var regionByTeam = config.regionByTeam || {};
                var automaticRegion = Object.prototype.hasOwnProperty.call(regionByTeam, teamPreview.value)
                    ? regionByTeam[teamPreview.value]
                    : (teamPreview.value === teamPreview.dataset.teamFallback ? config.regionFallback : '');
                region.disabled = !isManual;
                region.options[0].textContent = isManual ? config.translations.regionChoose : config.translations.regionUnset;
                region.value = (isManual ? region.dataset.manualValue : automaticRegion) || '';
            }
        }
    });
})(window, document);
