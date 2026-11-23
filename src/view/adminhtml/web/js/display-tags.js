/**
 * "Placements" table (IRIOS Media → Display): suggests the Tag of a placement from its position. Started by
 * data-mage-init on the element around the table (Irios\Media\Block\Adminhtml\System\Config\Display) with
 * (config, element); config.names is the name of each position in the common catalog, e.g. category_before_products
 * → plp-top.
 *
 * - The ad unit of a position in IRIOS Media is named like the position, with -mobile for the mobile one. When a
 *   position is chosen and the row's Tag is empty, the Tag gets that name (plp-top, or plp-top-mobile when the
 *   row's device is Mobile), so the placement and its ad unit are easy to match.
 * - A Tag the admin typed is never changed. A suggested one follows the row's position and device until it is edited.
 * - Rows added later with "Add placement" work the same (one listener on the whole table).
 *
 * The same file works with RequireJS (the admin) and without it (the tests: window.IriosDisplayTags).
 */
(function (root, factory) {
    'use strict';
    if (typeof define === 'function' && define.amd) {
        define([], factory);
    } else {
        root.IriosDisplayTags = factory();
    }
}(this, function () {
    'use strict';

    function field(row, column) {
        return row.querySelector('[name$="[' + column + ']"]');
    }

    /** The name of the row's position for its device, or '' for Manual only. */
    function suggestion(names, row) {
        var position = field(row, 'position');
        var device = field(row, 'device');
        var name = position && Object.prototype.hasOwnProperty.call(names, position.value) ? names[position.value] : '';
        return name && device && device.value === 'mobile' ? name + '-mobile' : name;
    }

    return function (config, element) {
        var names = (config && config.names) || {};

        element.addEventListener('change', function (event) {
            var target = event.target;
            var name = target && target.name;
            if (!name || !/\[(position|device)\]$/.test(name)) {
                return;
            }
            var row = target.closest('tr') || target.parentNode;
            var tag = row && field(row, 'tag');
            if (!tag) {
                return;
            }
            var suggested = tag.getAttribute('data-irios-suggested');
            if (tag.value.trim() !== '' && tag.value !== suggested) {
                return; // typed by the admin
            }
            var value = suggestion(names, row);
            if (!value && tag.value === '') {
                return;
            }
            tag.value = value;
            tag.setAttribute('data-irios-suggested', value);
            tag.dispatchEvent(new Event('change', {bubbles: true}));
        });
        return {suggestion: function (row) { return suggestion(names, row); }};
    };
}));
