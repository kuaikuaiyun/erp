(function () {
    'use strict';

    function parsePositionAvailability(departmentSelect) {
        var selected = departmentSelect && departmentSelect.options[departmentSelect.selectedIndex];
        var raw = selected ? selected.getAttribute('data-position-availability') : '';

        if (!raw) {
            return {};
        }

        try {
            return JSON.parse(raw);
        } catch (error) {
            return {};
        }
    }

    function setPositionAvailability(departmentSelect, positionInputs, notice, noAvailableMessage) {
        if (!departmentSelect || !positionInputs.length) {
            return;
        }

        var selected = departmentSelect.options[departmentSelect.selectedIndex];
        var hasDepartment = Boolean(departmentSelect.value);
        var availability = parsePositionAvailability(departmentSelect);
        var availableCount = 0;

        Array.prototype.forEach.call(positionInputs, function (input) {
            var state = availability[input.value] || {};
            var enabled = !hasDepartment || state.enabled !== false;
            var choice = input.closest('[data-membership-position-choice]');

            input.disabled = !enabled;

            if (choice) {
                choice.classList.toggle('is-disabled', !enabled);
            }

            if (enabled) {
                availableCount += 1;
            }
        });

        var selectedInput = Array.prototype.filter.call(positionInputs, function (input) {
            return input.checked && !input.disabled;
        })[0];

        if (!selectedInput && availableCount > 0) {
            Array.prototype.filter.call(positionInputs, function (input) {
                return !input.disabled;
            })[0].checked = true;
        }

        departmentSelect.setCustomValidity(hasDepartment && availableCount === 0 ? noAvailableMessage : '');

        if (notice) {
            notice.textContent = hasDepartment && selected ? (selected.getAttribute('data-position-notice') || '') : '';
        }
    }

    function syncAccountPositionControls(scope) {
        Array.prototype.forEach.call(scope.querySelectorAll('[data-membership-row]'), function (row) {
            setPositionAvailability(
                row.querySelector('[data-membership-department]'),
                row.querySelectorAll('[data-membership-position]'),
                row.querySelector('[data-membership-position-notice]'),
                row.getAttribute('data-no-available-position-message') || ''
            );
        });
    }

    function initialiseAccountSection(section) {
        if (section.getAttribute('data-organization-ready') === '1') {
            return;
        }

        var form = section.closest('form');
        var list = section.querySelector('[data-membership-list]');
        var template = section.querySelector('[data-membership-template]');
        var nextIndex = list ? list.querySelectorAll('[data-membership-row]').length : 0;

        if (!form) {
            return;
        }

        section.setAttribute('data-organization-ready', '1');

        syncAccountPositionControls(form);

        form.addEventListener('change', function (event) {
            if (event.target.matches('[data-membership-department]')) {
                syncAccountPositionControls(form);
            }
        });

        var addButton = section.querySelector('[data-add-membership]');
        if (addButton && list && template) {
            addButton.addEventListener('click', function () {
                var wrapper = document.createElement('div');
                wrapper.innerHTML = template.innerHTML.replace(/__INDEX__/g, String(nextIndex));
                nextIndex += 1;
                list.appendChild(wrapper.firstElementChild);
                syncAccountPositionControls(form);
            });
        }

        section.addEventListener('click', function (event) {
            var removeButton = event.target.closest('[data-remove-membership]');
            if (removeButton) {
                var row = removeButton.closest('[data-membership-row]');
                if (row) {
                    row.remove();
                }
            }
        });
    }

    function setDissolutionPositionAvailability(targetSelect, positionSelect, notice, noAvailableMessage) {
        if (!targetSelect || !positionSelect) {
            return;
        }

        var selectedTarget = targetSelect.options[targetSelect.selectedIndex];
        var isTransfer = Boolean(targetSelect.value) && targetSelect.value !== 'remove';

        if (!isTransfer) {
            positionSelect.disabled = true;
            positionSelect.required = false;
            targetSelect.setCustomValidity('');

            if (notice) {
                notice.textContent = '';
            }

            return;
        }

        var availability = parsePositionAvailability(targetSelect);
        var availableCount = 0;

        Array.prototype.forEach.call(positionSelect.options, function (option) {
            var state = availability[option.value] || {};
            var enabled = state.enabled !== false;
            option.disabled = !enabled;

            if (enabled) {
                availableCount += 1;
            }
        });

        if (positionSelect.options[positionSelect.selectedIndex].disabled && availableCount > 0) {
            positionSelect.value = Array.prototype.filter.call(positionSelect.options, function (option) {
                return !option.disabled;
            })[0].value;
        }

        positionSelect.disabled = false;
        positionSelect.required = true;
        targetSelect.setCustomValidity(availableCount === 0 ? noAvailableMessage : '');

        if (notice) {
            notice.textContent = selectedTarget ? (selectedTarget.getAttribute('data-position-notice') || '') : '';
        }
    }

    function syncDissolutionPositionControls(scope) {
        Array.prototype.forEach.call(scope.querySelectorAll('[data-dissolution-row]'), function (row) {
            setDissolutionPositionAvailability(
                row.querySelector('[data-dissolution-target]'),
                row.querySelector('[data-dissolution-position]'),
                row.querySelector('[data-dissolution-position-notice]'),
                row.getAttribute('data-no-available-position-message') || ''
            );
        });
    }

    function initialiseDissolutionForm(marker) {
        if (marker.getAttribute('data-organization-ready') === '1') {
            return;
        }

        var form = marker.closest('form');

        if (!form) {
            return;
        }

        marker.setAttribute('data-organization-ready', '1');
        syncDissolutionPositionControls(form);

        form.addEventListener('change', function (event) {
            if (event.target.matches('[data-dissolution-target]')) {
                syncDissolutionPositionControls(form);
            }
        });

        form.addEventListener('reset', function () {
            window.setTimeout(function () {
                syncDissolutionPositionControls(form);
            }, 0);
        });
    }

    function initialiseDepartmentTrees() {
        Array.prototype.forEach.call(document.querySelectorAll('table'), function (table) {
            if (!table.querySelector('.organization-tree-node') || table.getAttribute('data-organization-tree-ready') === '1') {
                return;
            }

            table.setAttribute('data-organization-tree-ready', '1');
            table.classList.add('organization-department-grid');

            Array.prototype.forEach.call(table.querySelectorAll('.organization-tree-root'), function (node) {
                var row = node.closest('tr');
                if (row) {
                    row.classList.add('organization-tree-root-row');
                }
            });
            Array.prototype.forEach.call(table.querySelectorAll('.organization-tree-child'), function (node) {
                var row = node.closest('tr');
                if (row) {
                    row.classList.add('organization-tree-child-row', 'organization-tree-row-collapsed');
                }
            });

            Array.prototype.forEach.call(table.querySelectorAll('[data-department-tree-toggle]'), function (toggle) {
                toggle.setAttribute('aria-expanded', 'false');
                toggle.setAttribute('title', toggle.getAttribute('data-expand-label'));
                var icon = toggle.querySelector('.fa');
                if (icon) icon.className = 'fa fa-chevron-right';
            });

            table.addEventListener('click', function (event) {
                var toggle = event.target.closest('[data-department-tree-toggle]');

                if (!toggle || !table.contains(toggle)) {
                    return;
                }

                var departmentId = toggle.getAttribute('data-tree-department-id');
                var expanded = toggle.getAttribute('aria-expanded') === 'true';
                var childNodes = table.querySelectorAll('[data-tree-child-of="' + departmentId + '"]');

                Array.prototype.forEach.call(childNodes, function (node) {
                    var row = node.closest('tr');
                    if (row) {
                        row.classList.toggle('organization-tree-row-collapsed', expanded);
                    }
                });

                toggle.setAttribute('aria-expanded', expanded ? 'false' : 'true');
                toggle.setAttribute('title', expanded ? toggle.getAttribute('data-expand-label') : toggle.getAttribute('data-collapse-label'));
                var icon = toggle.querySelector('.fa');
                if (icon) {
                    icon.className = expanded ? 'fa fa-chevron-right' : 'fa fa-chevron-down';
                }
            });
        });
    }

    function initialisePermissionSection(section) {
        if (section.getAttribute('data-organization-ready') === '1') {
            return;
        }

        var form = section.closest('form');
        var tree = section.querySelector('[data-page-tree]');
        if (!tree) {
            return;
        }

        section.setAttribute('data-organization-ready', '1');

        function toggleNode(node, expanded) {
            var children = node.querySelector(':scope > [data-tree-children]');
            var toggle = node.querySelector('[data-tree-toggle]');
            if (!children || !toggle) {
                return;
            }
            children.classList.toggle('is-collapsed', !expanded);
            toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
            var icon = toggle.querySelector('.fa');
            if (icon) {
                icon.className = expanded ? 'fa fa-angle-down' : 'fa fa-angle-right';
            }
        }

        Array.prototype.forEach.call(tree.querySelectorAll('[data-tree-toggle]'), function (button) {
            button.addEventListener('click', function () {
                var node = button.closest('[data-tree-node]');
                toggleNode(node, button.getAttribute('aria-expanded') !== 'true');
            });
        });

        // Open every branch that contains a directly assigned or inherited
        // permission so the current authorization is visible immediately.
        Array.prototype.forEach.call(tree.querySelectorAll('[data-permission-checkbox]:checked'), function (checkbox) {
            var node = checkbox.closest('[data-tree-node]');
            while (node && tree.contains(node)) {
                toggleNode(node, true);
                var parentChildren = node.parentElement ? node.parentElement.closest('[data-tree-children]') : null;
                node = parentChildren ? parentChildren.closest('[data-tree-node]') : null;
            }
        });

        var expandAll = section.querySelector('[data-expand-all]');
        var collapseAll = section.querySelector('[data-collapse-all]');
        if (expandAll) {
            expandAll.addEventListener('click', function () {
                Array.prototype.forEach.call(tree.querySelectorAll('[data-tree-node]'), function (node) { toggleNode(node, true); });
            });
        }
        if (collapseAll) {
            collapseAll.addEventListener('click', function () {
                Array.prototype.forEach.call(tree.querySelectorAll('[data-tree-node]'), function (node) { toggleNode(node, false); });
            });
        }

        var selectAll = section.querySelector('[data-select-all]');
        var invertAll = section.querySelector('[data-invert-all]');
        var clearAll = section.querySelector('[data-clear-all]');
        function setCheckbox(checkbox, checked) {
            checkbox.checked = checked;
            var select = checkbox.closest('[data-permission-row]').parentElement.querySelector('[data-scope-select]');
            if (select) { select.disabled = !checked; }
        }
        if (selectAll) {
            selectAll.addEventListener('click', function () {
                Array.prototype.forEach.call(tree.querySelectorAll('[data-permission-checkbox]:not(:disabled)'), function (checkbox) {
                    setCheckbox(checkbox, true);
                });
            });
        }
        if (invertAll) {
            invertAll.addEventListener('click', function () {
                Array.prototype.forEach.call(tree.querySelectorAll('[data-permission-checkbox]:not(:disabled)'), function (checkbox) {
                    setCheckbox(checkbox, !checkbox.checked);
                });
            });
        }
        if (clearAll) {
            clearAll.addEventListener('click', function () {
                Array.prototype.forEach.call(tree.querySelectorAll('[data-permission-checkbox]:not(:disabled)'), function (checkbox) {
                    setCheckbox(checkbox, false);
                });
            });
        }

        tree.addEventListener('click', function (event) {
            var button = event.target.closest('[data-select-group], [data-clear-group]');
            if (!button) { return; }
            event.preventDefault();
            event.stopPropagation();
            var node = button.closest('[data-tree-node]');
            var checked = button.hasAttribute('data-select-group');
            Array.prototype.forEach.call(node.querySelectorAll('[data-permission-checkbox]:not(:disabled)'), function (checkbox) {
                setCheckbox(checkbox, checked);
            });
            refreshPermissions();
        });

        var search = section.querySelector('[data-permission-search]');
        var activeFilter = 'all';
        var tabs = section.querySelectorAll('[data-permission-filter]');
        var roots = tree.querySelectorAll(':scope > [data-tree-node]');
        var rows = Array.from(tree.querySelectorAll('[data-permission-checkbox]'), function (checkbox) {
            var row = checkbox.closest('.organization-native-tree-row');
            var scope = row.querySelector('[data-scope-select]');
            return {
                checkbox: checkbox, scope: scope, initialScope: scope.value,
                state: row.querySelector('[data-permission-state]'),
                note: row.querySelector('[data-scope-note]'),
                node: row.closest('[data-tree-node]')
            };
        });

        function filterTree() {
            var keyword = search.value.trim().toLowerCase();
            var filtering = keyword !== '' || activeFilter !== 'all';
            function visit(node, parentMatches) {
                var matches = parentMatches || node.dataset.searchName.includes(keyword);
                var visible = matches && (activeFilter === 'all' || node.dataset.state === activeFilter);
                var childMatch = false;
                node.querySelectorAll(':scope > [data-tree-children] > [data-tree-node]').forEach(function (child) {
                    if (visit(child, matches)) childMatch = true;
                });
                node.hidden = !visible && !childMatch;
                if (filtering && childMatch) toggleNode(node, true);
                return !node.hidden;
            }
            roots.forEach(function (node) { visit(node, false); });
            section.querySelector('[data-filter-note]').hidden = !filtering;
            section.querySelector('[data-permission-empty]').hidden = !roots.length || Array.from(roots).some(function (node) { return !node.hidden; });
        }

        function refreshPermissions() {
            var counts = { all: rows.length, direct: 0, inherited: 0, none: 0 };
            var dirty = false;
            rows.forEach(function (item) {
                var box = item.checkbox;
                var direct = box.checked && !box.disabled;
                var inherited = item.state.dataset.inherited === '1';
                var state = direct ? 'direct' : (inherited ? 'inherited' : 'none');
                counts[state]++;
                item.node.dataset.state = state;
                item.state.textContent = direct ? (inherited ? '直接 + 继承' : '直接授权') : (inherited ? '继承上级' : '未授权');
                item.note.textContent = inherited ? '由上级管理' : '—';
                item.scope.disabled = !direct;
                if (box.checked !== box.defaultChecked || (direct && item.scope.value !== item.initialScope)) dirty = true;
            });
            tree.querySelectorAll('[data-group-count]').forEach(function (badge) {
                var node = badge.closest('[data-tree-node]');
                var total = node.querySelectorAll('[data-permission-checkbox]').length;
                var granted = node.querySelectorAll('[data-state="direct"], [data-state="inherited"]').length;
                if (node.dataset.state && node.dataset.state !== 'none') granted++;
                badge.textContent = '已授权 ' + granted + '/' + total;
            });
            tabs.forEach(function (tab) { tab.querySelector('b').textContent = counts[tab.dataset.permissionFilter]; });
            section.querySelector('[data-permission-total]').textContent = '已授权 ' + (counts.direct + counts.inherited) + ' / ' + counts.all + ' 页';
            section.querySelector('[data-permission-pending]').hidden = !dirty;
            filterTree();
        }

        tabs.forEach(function (tab) {
            tab.addEventListener('click', function () {
                activeFilter = tab.dataset.permissionFilter;
                tabs.forEach(function (button) { button.setAttribute('aria-pressed', String(button === tab)); });
                filterTree();
            });
        });
        search.addEventListener('input', filterTree);
        tree.addEventListener('change', refreshPermissions);
        section.addEventListener('click', function (event) {
            if (event.target.closest('[data-select-all],[data-clear-all],[data-invert-all]')) {
                refreshPermissions();
            }
        }, false);
        if (form) form.addEventListener('reset', function () {
            setTimeout(function () {
                activeFilter = 'all';
                tabs.forEach(function (tab) { tab.setAttribute('aria-pressed', String(tab.dataset.permissionFilter === 'all')); });
                refreshPermissions();
            }, 0);
        });
        refreshPermissions();
    }

    function initialiseOrganizationWorkspace() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-organization-account-form], [data-organization-department-form], [data-permission-form], [data-organization-dissolution-form]'), function (marker) {
            var form = marker.closest('form');
            if (form) {
                form.classList.add('organization-form-footer-right');
            }
        });
        Array.prototype.forEach.call(document.querySelectorAll('[data-organization-account-section]'), initialiseAccountSection);
        Array.prototype.forEach.call(document.querySelectorAll('[data-organization-dissolution-form]'), initialiseDissolutionForm);
        Array.prototype.forEach.call(document.querySelectorAll('[data-permission-form]'), initialisePermissionSection);
        initialiseDepartmentTrees();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialiseOrganizationWorkspace);
    } else {
        initialiseOrganizationWorkspace();
    }

    if (window.jQuery) {
        window.jQuery(document).on('pjax:end', initialiseOrganizationWorkspace);
    }
})();
