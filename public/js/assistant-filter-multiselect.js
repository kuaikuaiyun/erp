(function () {
    'use strict';

    function element(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    var nextPickerId = 0;

    function initialise(select, config) {
        if (select.dataset.filterPickerReady === '1') return;
        select.dataset.filterPickerReady = '1';

        var pickerId = nextPickerId++;
        var multiple = select.multiple;
        var tree = select.hasAttribute('data-filter-tree');
        var field = select.closest('.form-group');
        var fieldLabel = field && field.querySelector('label') ? field.querySelector('label').textContent.trim() : '选项';
        var placeholder = select.dataset.placeholder || (select.options[0] ? select.options[0].text.trim() : '全部');
        var searchPlaceholder = select.dataset.searchPlaceholder || ('搜索' + fieldLabel);
        var noResults = select.dataset.noResults || '没有找到匹配选项';
        var clearText = select.dataset.clearText || '清空选择';
        var selectAllText = select.dataset.selectAllText || '全选';
        var options = Array.prototype.slice.call(select.options);
        var expandedGroups = new Set();
        if (tree) {
            options.forEach(function (option) {
                if (option.selected && option.parentElement.tagName === 'OPTGROUP') {
                    expandedGroups.add(option.parentElement);
                }
            });
        }
        var details = element('details', 'flt-picker assistant-filter-multiselect ' + (multiple ? 'is-multiple' : 'is-single'));
        var summary = element('summary', '', placeholder);
        var panel = element('div', 'flt-picker-panel');
        var search = element('input', 'assistant-filter-multiselect-search');
        var list = element('div', 'flt-picker-options');
        if (tree) list.classList.add('flt-picker-tree');
        var actions = element('div', 'flt-picker-actions');
        var selectAll = multiple ? element('button', 'flt-picker-select-all', selectAllText) : null;
        var clear = element('button', 'flt-picker-clear', clearText);

        summary.id = 'assistant-filter-multiselect-' + pickerId;
        search.type = 'search';
        search.placeholder = searchPlaceholder;
        search.setAttribute('aria-label', searchPlaceholder);
        if (selectAll) {
            selectAll.type = 'button';
            actions.append(selectAll);
        }
        clear.type = 'button';
        actions.append(clear);
        panel.append(search, list, actions);
        details.append(summary, panel);
        select.insertAdjacentElement('afterend', details);
        select.hidden = true;

        function selectedOptions() {
            return options.filter(function (option) { return option.selected; });
        }

        function visibleOptions() {
            var keyword = search.value.trim().toLocaleLowerCase();
            return options.filter(function (option) {
                if (!tree && option.disabled) return false;
                if (!keyword || option.text.toLocaleLowerCase().includes(keyword)) return true;
                return tree && option.parentElement.tagName === 'OPTGROUP'
                    && option.parentElement.label.toLocaleLowerCase().includes(keyword);
            });
        }

        function updateSummary() {
            var selected = selectedOptions();
            if (!selected.length) {
                summary.textContent = placeholder;
                summary.title = placeholder;
                details.classList.remove('has-selection');
                return;
            }
            var labels = selected.map(function (option) { return option.text.trim(); });
            summary.title = labels.join(select.dataset.separator || '、');
            summary.textContent = labels.length === 1 ? labels[0]
                : select.dataset.selectedText ? select.dataset.selectedText.replace(':count', labels.length)
                : '已选择 ' + labels.length + ' 项：' + summary.title;
            details.classList.toggle('has-selection', multiple || selected.some(function (option) { return option.value !== ''; }));
        }

        function optionLabel(option) {
            var label = element('label');
            var checkbox = element('input');
            checkbox.type = multiple ? 'checkbox' : 'radio';
            checkbox.name = 'assistant-filter-picker-' + pickerId;
            checkbox.checked = option.selected;
            checkbox.disabled = option.disabled;
            checkbox.value = option.value;
            checkbox.addEventListener('change', function () {
                if (multiple) {
                    option.selected = checkbox.checked;
                } else {
                    options.forEach(function (item) { item.selected = item === option; });
                    search.value = '';
                    details.open = false;
                }
                select.dispatchEvent(new Event('change', { bubbles: true }));
            });
            label.append(checkbox, element('span', '', option.text.trim()));
            return config && config.renderOption ? config.renderOption(select, option, label) : label;
        }

        function createTreeGroup(group, position) {
            var button = element('button', 'flt-picker-tree-toggle', group.label);
            var children = element('div', 'flt-picker-tree-children');
            var branch = element('div', 'flt-picker-tree-group');
            var searching = search.value.trim() !== '';
            button.type = 'button';
            children.id = 'assistant-picker-group-' + pickerId + '-' + position;
            button.setAttribute('aria-controls', children.id);

            function setExpanded(open) {
                children.hidden = !open;
                button.setAttribute('aria-expanded', String(open));
            }

            setExpanded(searching || expandedGroups.has(group));
            button.addEventListener('click', function () {
                var open = children.hidden;
                setExpanded(open);
                if (!searching) {
                    if (open) expandedGroups.add(group);
                    else expandedGroups.delete(group);
                }
            });
            branch.append(button, children);
            list.appendChild(branch);
            return children;
        }

        function draw() {
            if (config && config.dynamic) options = Array.from(select.options);
            var visible = visibleOptions();
            var active = document.activeElement;
            var focusedValue = tree && list.contains(active) && active.matches('input') ? active.value : null;
            list.replaceChildren();
            if (!visible.length) {
                list.appendChild(element('p', '', noResults));
                return;
            }
            var groups = new Map();
            visible.forEach(function (option) {
                var group = option.parentElement;
                if (tree && group.tagName === 'OPTGROUP') {
                    if (!groups.has(group)) groups.set(group, createTreeGroup(group, groups.size));
                    groups.get(group).appendChild(optionLabel(option));
                } else {
                    list.appendChild(optionLabel(option));
                }
            });
            if (focusedValue !== null) {
                var replacement = Array.from(list.querySelectorAll('input')).find(function (input) {
                    return input.value === focusedValue;
                });
                if (replacement) replacement.focus({preventScroll: true});
            }
        }

        search.addEventListener('input', draw);
        if (selectAll) {
            selectAll.addEventListener('click', function () {
                visibleOptions().forEach(function (option) {
                    if (!option.disabled) option.selected = true;
                });
                draw();
                updateSummary();
                select.dispatchEvent(new Event('change', { bubbles: true }));
                search.focus();
            });
        }
        clear.addEventListener('click', function () {
            if (multiple) {
                options.forEach(function (option) { option.selected = false; });
            } else {
                var fallback = options.find(function (option) { return option.value === ''; }) || options[0];
                options.forEach(function (option) { option.selected = option === fallback; });
            }
            search.value = '';
            draw();
            updateSummary();
            select.dispatchEvent(new Event('change', { bubbles: true }));
            if (multiple) search.focus();
            else details.open = false;
        });
        details.addEventListener('toggle', function () {
            if (!details.open) return;
            document.querySelectorAll('.assistant-filter-multiselect[open]').forEach(function (picker) {
                if (picker !== details) picker.open = false;
            });
            draw();
            window.setTimeout(function () { search.focus(); }, 0);
        });
        select.addEventListener('change', function () { draw(); updateSummary(); });
        draw();
        updateSummary();
    }

    function initialize(root, config) {
        root.querySelectorAll('select[data-filter-multiselect], .assistant-review-filter-card select.form-control:not([multiple])').forEach(function (select) {
            initialise(select, config);
        });
    }

    function start() {
        initialize(document);
        document.addEventListener('click', function (event) {
            document.querySelectorAll('.assistant-filter-multiselect[open]').forEach(function (picker) {
                if (!picker.contains(event.target)) picker.open = false;
            });
        });
        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape') return;
            document.querySelectorAll('.assistant-filter-multiselect[open]').forEach(function (picker) { picker.open = false; });
        });
    }

    window.ErpAssistantFilterMultiselect = {initialize: initialize};
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
