/**
 * "Sensitive categories" (IRIOS Media → General → Privacy): the folding tree of checkboxes rendered by
 * Irios\Media\Block\Adminhtml\System\Config\SensitiveCategories. Started by data-mage-init with (config, element).
 *
 * - "Show categories" / "Hide categories" unfolds the tree; the one-line summary above it is always visible.
 * - Each branch folds on its own.
 * - Checking a category shows its whole subtree checked and disabled ("included by …"), because a marked category
 *   covers it; unchecking restores what each one had. Disabled checkboxes are not submitted, so only the explicit
 *   marks are stored. data-own keeps each category's own mark while it is included.
 * - The filter shows the categories whose name matches (with their path) and the branches above them, unfolded;
 *   clearing it brings back the folding as it was.
 *
 * The same file works with RequireJS (the admin) and without it (the tests: window.IriosCategoryTree).
 */
(function (root, factory) {
    'use strict';
    if (typeof define === 'function' && define.amd) {
        define([], factory);
    } else {
        root.IriosCategoryTree = factory();
    }
}(this, function () {
    'use strict';

    function children(element, className) {
        return Array.prototype.filter.call(element.children, function (child) {
            return child.classList.contains(className);
        });
    }

    function itemsOf(list) {
        return list ? children(list, 'irios-tree__item') : [];
    }

    function partsOf(item) {
        var row = children(item, 'irios-tree__row')[0];
        return {
            row: row,
            fold: row.querySelector('.irios-tree__fold'),
            check: row.querySelector('.irios-tree__check'),
            included: row.querySelector('.irios-tree__included'),
            path: row.querySelector('.irios-tree__path'),
            group: children(item, 'irios-tree__group')[0] || null
        };
    }

    function format(text) {
        var args = Array.prototype.slice.call(arguments, 1);
        return text.replace(/%(\d+)/g, function (match, n) {
            return args[n - 1] === undefined ? match : String(args[n - 1]);
        });
    }

    /** Lowercase and without accents, so that "creme" finds "Crème". */
    function normalize(text) {
        return String(text).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
    }

    return function (config, element) {
        if (!element || element.dataset.iriosReady === '1') {
            return;
        }
        element.dataset.iriosReady = '1';
        var texts = (config && config.texts) || {};
        var readOnly = !!element.querySelector('input[type="hidden"][disabled]');
        var list = element.querySelector('.irios-tree__list');
        var panel = element.querySelector('.irios-tree__panel');
        var toggle = element.querySelector('.irios-tree__toggle');
        var summary = element.querySelector('.irios-tree__summary');
        var filter = element.querySelector('.irios-tree__filter');
        var status = element.querySelector('.irios-tree__status');

        /** Checked, disabled and "included by" of every category from the own marks; returns the summary paths. */
        function refresh() {
            var paths = [];
            (function walk(items, includedBy) {
                items.forEach(function (item) {
                    var parts = partsOf(item);
                    var own = parts.check.dataset.own === '1';
                    var name = item.dataset.name;
                    parts.check.checked = own || includedBy !== null;
                    parts.check.disabled = readOnly || includedBy !== null;
                    parts.included.hidden = includedBy === null;
                    parts.included.textContent = includedBy === null ? '' : format(texts.includedBy || '%1', includedBy);
                    if (own && includedBy === null) {
                        paths.push(parts.path.textContent);
                    }
                    walk(itemsOf(parts.group), includedBy !== null ? includedBy : (own ? name : null));
                });
            }(itemsOf(list), null));
            var text = paths.length === 0 ? texts.none
                : paths.length === 1 ? format(texts.one, paths[0])
                    : format(texts.many, paths.length, paths.join(', '));
            if (text !== undefined) {
                summary.textContent = text;
                summary.title = text;
            }
            return paths;
        }

        function setPanel(open) {
            panel.hidden = !open;
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (texts.show && texts.hide) {
                toggle.textContent = open ? texts.hide : texts.show;
            }
        }

        function setFold(item, open) {
            var parts = partsOf(item);
            if (parts.fold && parts.group) {
                parts.fold.setAttribute('aria-expanded', open ? 'true' : 'false');
                parts.group.hidden = !open;
            }
        }

        /** Shows only the matches (with their path) and the branches above them, unfolded; '' shows everything. */
        function applyFilter(query) {
            var wanted = normalize(query);
            var matches = 0;
            element.classList.toggle('is-filtering', wanted !== '');
            (function walk(items) {
                var any = false;
                items.forEach(function (item) {
                    var parts = partsOf(item);
                    var match = wanted !== '' && normalize(item.dataset.name).indexOf(wanted) !== -1;
                    var below = walk(itemsOf(parts.group));
                    if (wanted === '') {
                        item.hidden = false;
                        parts.path.hidden = true;
                        if (item.dataset.fold !== undefined) {
                            setFold(item, item.dataset.fold === '1');
                            delete item.dataset.fold;
                        }
                        return;
                    }
                    if (item.dataset.fold === undefined && parts.fold) {
                        item.dataset.fold = parts.fold.getAttribute('aria-expanded') === 'true' ? '1' : '0';
                    }
                    item.hidden = !match && !below;
                    parts.path.hidden = !match;
                    setFold(item, below);
                    matches += match ? 1 : 0;
                    any = any || match || below;
                });
                return any;
            }(itemsOf(list)));
            if (status) {
                status.textContent = wanted === '' ? ''
                    : matches === 0 ? (texts.noMatch || '')
                        : matches === 1 ? (texts.oneMatch || '') : format(texts.matches || '', matches);
            }
        }

        element.addEventListener('click', function (event) {
            var target = event.target;
            if (target === toggle) {
                setPanel(panel.hidden);
                if (!panel.hidden && filter) {
                    filter.focus();
                }
            } else if (target.classList && target.classList.contains('irios-tree__fold')) {
                setFold(target.closest('.irios-tree__item'), target.getAttribute('aria-expanded') !== 'true');
            }
        });
        element.addEventListener('change', function (event) {
            var target = event.target;
            if (target.classList && target.classList.contains('irios-tree__check') && !target.disabled) {
                target.dataset.own = target.checked ? '1' : '0';
                refresh();
            }
        });
        if (filter) {
            filter.addEventListener('input', function () {
                applyFilter(filter.value);
            });
            // Enter in the filter must not submit the whole configuration form
            filter.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                }
            });
        }
        refresh();
        setPanel(false);
        return {refresh: refresh, filter: applyFilter, setPanel: setPanel};
    };
}));
