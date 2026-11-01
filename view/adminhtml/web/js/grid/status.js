/**
 * SMCstylus_Rma – status badge column: label bound as text, colours only from the validated server value.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-rma
 */
define(['Magento_Ui/js/grid/columns/select'], function (Select) {
    'use strict';

    return Select.extend({
        defaults: {
            bodyTmpl: 'SMCstylus_Rma/grid/status'
        },

        /**
         * @param {Object} row
         * @returns {String} server escaped-free plain text, bound with text:
         */
        badgeLabel: function (row) {
            return String(row.status_label || this.getLabel(row));
        },

        /**
         * @param {Object} row
         * @returns {Object} background and color from the server's validated "background:#x;color:#y"
         */
        badgeStyle: function (row) {
            var m = /^background:(#[0-9a-f]{6});color:(#[0-9a-f]{6})$/.exec(String(row.status_style || ''));

            return m ? {background: m[1], color: m[2]} : {};
        }
    });
});
