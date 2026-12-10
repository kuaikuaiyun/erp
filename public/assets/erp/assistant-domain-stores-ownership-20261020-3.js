(function (window, document) {
    'use strict';

    var config = window.ErpAssistantDomainStoreOwnership || {};
    var translations = config.translations || {};
    var ownerTrigger = document.getElementById('assistant-batch-owner-trigger');
    var ownerForm = document.getElementById('assistant-batch-owner-form');

    if (!ownerTrigger || !ownerForm) {
        return;
    }

    var ownerSelect = document.getElementById('assistant-owner-user-select');
    var ownerOperationDepartmentSelect = document.getElementById('assistant-owner-operation-department-select');
    var ownerSubmit = ownerForm.querySelector('[data-owner-submit]');
    var ownerField = ownerForm.querySelector('[data-owner-user-field]');
    var regionSelect = ownerForm.querySelector('[name="region"]');
    var summary = ownerForm.querySelector('[data-owner-selection-summary]');
    var candidateRequestId = 0;

    function selectedIds() {
        return Array.prototype.slice.call(document.querySelectorAll('.assistant-row-selector[aria-pressed="true"]'))
            .map(function (button) { return String(button.getAttribute('data-store-id') || ''); })
            .filter(Boolean);
    }

    function interpolate(template, count) {
        return String(template || '').replace('__count__', String(count));
    }

    function syncTrigger() {
        ownerTrigger.hidden = selectedIds().length === 0;
    }

    function fillSelectedInputs(container, ids) {
        container.innerHTML = '';
        ids.forEach(function (id) {
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'selected_ids[]';
            input.value = id;
            container.appendChild(input);
        });
    }

    function errorMessage(payload) {
        if (payload && payload.errors) {
            var keys = Object.keys(payload.errors);
            if (keys.length && payload.errors[keys[0]] && payload.errors[keys[0]][0]) {
                return payload.errors[keys[0]][0];
            }
        }

        return payload && payload.message ? payload.message : (translations.loadFailed || 'Unable to load owners.');
    }

    function syncOwnerSubmit() {
        var ids = selectedIds();
        var canAssign = ownerSelect
            && ownerSelect.getAttribute('data-candidates-ready') === '1'
            && Boolean(ownerSelect.value);

        ownerSubmit.disabled = ids.length === 0 || (ownerOperationDepartmentSelect.value !== 'reserve' && !canAssign);
    }

    function syncOwnerControls() {
        var isReserve = ownerOperationDepartmentSelect.value === 'reserve';
        ownerField.hidden = isReserve;
        ownerSelect.required = !isReserve;
        ownerSelect.disabled = isReserve || ownerSelect.getAttribute('data-candidates-ready') !== '1';
        ownerForm.querySelector('[data-owner-submit-text]').textContent =
            ownerForm.getAttribute(isReserve ? 'data-reserve-label' : 'data-assign-label');
        summary.textContent = isReserve
            ? interpolate(translations.clearConfirm, selectedIds().length)
            : interpolate(translations.selectionCount, selectedIds().length);

        if (!regionSelect.disabled) regionSelect.dataset.manualValue = regionSelect.value;
        var department = ownerOperationDepartmentSelect.options[ownerOperationDepartmentSelect.selectedIndex];
        var manual = department?.hasAttribute('data-manual-region');
        var owner = ownerSelect.options[ownerSelect.selectedIndex];
        regionSelect.disabled = !manual;
        regionSelect.options[0].textContent = manual ? translations.keepManualRegion
            : (owner?.dataset.regionVaries === '1' ? translations.regionVaries : translations.regionUnset);
        regionSelect.value = (manual ? regionSelect.dataset.manualValue : owner?.dataset.region) || '';
        syncOwnerSubmit();
    }

    function resetOwnerCandidates(message) {
        candidateRequestId++;
        ownerSelect.removeAttribute('data-candidates-ready');
        ownerSelect.innerHTML = '';
        ownerSelect.disabled = true;

        var option = document.createElement('option');
        option.value = '';
        option.textContent = message || translations.chooseDepartmentFirst || '';
        ownerSelect.appendChild(option);
        syncOwnerControls();
    }

    function loadCandidates(ids, operationDepartmentId) {
        var params = new URLSearchParams();
        var requestId = ++candidateRequestId;

        ownerSelect.removeAttribute('data-candidates-ready');
        ownerSelect.innerHTML = '';
        ownerSelect.disabled = true;
        var loadingOption = document.createElement('option');
        loadingOption.value = '';
        loadingOption.textContent = translations.loading || 'Loading...';
        ownerSelect.appendChild(loadingOption);

        ids.forEach(function (id) { params.append('selected_ids[]', id); });
        params.append('operation_department_id', operationDepartmentId);
        syncOwnerControls();

        window.fetch(config.optionsUrl + '?' + params.toString(), {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (payload) {
                if (!response.ok) {
                    throw new Error(errorMessage(payload));
                }
                return payload;
            });
        }).then(function (payload) {
            if (requestId !== candidateRequestId) {
                return;
            }

            var users = payload.users || [];
            ownerSelect.innerHTML = '';

            var placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = users.length
                ? (translations.chooseOwner || '')
                : (translations.empty || '');
            ownerSelect.appendChild(placeholder);

            users.forEach(function (user) {
                var option = document.createElement('option');
                option.value = String(user.id);
                option.textContent = user.name
                    + (user.is_disabled ? ' [' + translations.disabled + ']' : '')
                    + (user.username ? ' (' + user.username + ')' : '')
                    + (user.departments ? ' - ' + user.departments : '');
                if (user.region) option.dataset.region = user.region;
                if (user.region_varies) option.dataset.regionVaries = '1';
                ownerSelect.appendChild(option);
            });

            if (users.length) {
                ownerSelect.setAttribute('data-candidates-ready', '1');
            }

            syncOwnerControls();
        }).catch(function (error) {
            if (requestId !== candidateRequestId) {
                return;
            }

            ownerSelect.innerHTML = '';
            var option = document.createElement('option');
            option.value = '';
            option.textContent = error.message || translations.loadFailed || '';
            ownerSelect.appendChild(option);
            ownerSelect.removeAttribute('data-candidates-ready');
            syncOwnerControls();
        });
    }

    function initializeScopeTree() {
        Array.prototype.forEach.call(document.querySelectorAll('.assistant-owner-scope-card'), function (card) {
            var inputs = Array.prototype.slice.call(card.querySelectorAll('[data-owner-scope-checkbox]'));
            var inputById = {};

            inputs.forEach(function (input) {
                inputById[String(input.getAttribute('data-department-id') || '')] = input;
            });

            function childrenOf(input) {
                var id = String(input.getAttribute('data-department-id') || '');
                return inputs.filter(function (candidate) {
                    return String(candidate.getAttribute('data-parent-id') || '') === id;
                });
            }

            function setDescendants(input, checked) {
                childrenOf(input).forEach(function (child) {
                    child.checked = checked;
                    child.indeterminate = false;
                    setDescendants(child, checked);
                });
            }

            function updateAncestor(input) {
                var parent = inputById[String(input.getAttribute('data-parent-id') || '')];
                if (!parent) {
                    return;
                }

                var children = childrenOf(parent);
                var allChecked = children.length > 0 && children.every(function (child) {
                    return child.checked && !child.indeterminate;
                });
                var anyChecked = children.some(function (child) {
                    return child.checked || child.indeterminate;
                });

                parent.checked = allChecked;
                parent.indeterminate = !allChecked && anyChecked;
                updateAncestor(parent);
            }

            inputs.forEach(function (input) {
                if (input.checked) {
                    setDescendants(input, true);
                }
            });
            inputs.slice().reverse().forEach(updateAncestor);

            card.addEventListener('change', function (event) {
                var input = event.target.closest('[data-owner-scope-checkbox]');
                if (!input || !card.contains(input)) {
                    return;
                }

                input.indeterminate = false;
                setDescendants(input, input.checked);
                updateAncestor(input);
            });
        });

        var form = document.querySelector('[data-owner-scope-form]');
        if (!form) {
            return;
        }

        form.addEventListener('submit', function (event) {
            if (form.getAttribute('data-submitting') === '1') {
                event.preventDefault();
                return;
            }

            form.setAttribute('data-submitting', '1');
            var submit = form.querySelector('[data-owner-scope-submit]');
            var text = form.querySelector('[data-owner-scope-submit-text]');
            if (submit) {
                submit.disabled = true;
            }
            if (text) {
                text.textContent = translations.scopeSaving || 'Saving...';
            }
        });
    }

    document.addEventListener('click', function (event) {
        if (event.target.closest('.assistant-row-selector, .assistant-select-all')) {
            window.setTimeout(syncTrigger, 0);
        }
    });

    ownerSelect.addEventListener('change', syncOwnerControls);
    ownerOperationDepartmentSelect.addEventListener('change', function () {
        if (!ownerOperationDepartmentSelect.value || ownerOperationDepartmentSelect.value === 'reserve') {
            resetOwnerCandidates(translations.chooseDepartmentFirst || '');
            return;
        }

        loadCandidates(selectedIds(), ownerOperationDepartmentSelect.value);
    });

    ownerForm.addEventListener('submit', function (event) {
        fillSelectedInputs(ownerForm.querySelector('[data-owner-selected-inputs]'), selectedIds());
        syncOwnerSubmit();
        if (ownerSubmit.disabled) {
            event.preventDefault();
        }
    });

    if (window.jQuery) {
        window.jQuery('#assistant-batch-owner-modal').on('show.bs.modal', function () {
            var ids = selectedIds();
            fillSelectedInputs(ownerForm.querySelector('[data-owner-selected-inputs]'), ids);
            ownerOperationDepartmentSelect.value = '';
            ownerForm.elements.owner_effective_at.value = '';
            regionSelect.value = '';
            regionSelect.dataset.manualValue = '';
            resetOwnerCandidates(translations.chooseDepartmentFirst || '');
        });
    }

    syncTrigger();
    syncOwnerControls();
    initializeScopeTree();
})(window, document);
