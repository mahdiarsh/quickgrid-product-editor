/**
 * Free Core Bulk Price Operations Controller
 *
 * Handles Increase, Decrease, Set Fixed Regular/Sale, Clear Regular, and Clear Sale
 * on selected rows. Skipped cleanly when QuickGrid Pro registers its full bulk controller.
 */
var QPE = window.QPE || {};

if (!window.qpeBulkInitialized) {
    window.qpeBulkInitialized = true;

    (function ($) {
        'use strict';

        function syncFreeBulkControls() {
            var actionType = $('#qpe-bulk-action-type').val();
            var isClear = (actionType === 'clear_sale' || actionType === 'clear_regular');
            var isFixed = (actionType === 'set_fixed');

            $('#qpe-bulk-calc-type').toggle(!isClear && !isFixed);
            $('#qpe-bulk-target-price').toggle(!isClear && !isFixed);
            $('#qpe-bulk-value').toggle(!isClear);
            $('#qpe-bulk-sale-value').toggle(isFixed);

            if (isFixed) {
                $('#qpe-bulk-value').attr('placeholder', QPE.getI18n('bulk_set_fixed_ph', 'Regular price (optional)'));
            } else {
                $('#qpe-bulk-value').attr('placeholder', QPE.getI18n('bulk_placeholder', 'Amount or %'));
            }
        }

        $(document).ready(function () {
            $(document).on('change', '#qpe-bulk-action-type', syncFreeBulkControls);
            syncFreeBulkControls();

            $(document).on('click', '#qpe-apply-bulk-price', function () {
                var selectedIds = [];
                $('.qpe-select-product:checked').each(function () {
                    selectedIds.push($(this).val());
                });
                if (!selectedIds.length) {
                    alert(QPE.getI18n('js_select_at_least', 'Please select at least one product.'));
                    return;
                }

                var actionType = $('#qpe-bulk-action-type').val();
                var cleanedVal = QPE.cleanNumber($('#qpe-bulk-value').val());
                var cleanedSaleVal = (actionType === 'set_fixed') ? QPE.cleanNumber($('#qpe-bulk-sale-value').val()) : '';

                if ((actionType === 'increase' || actionType === 'decrease') && (!cleanedVal || parseFloat(cleanedVal) <= 0)) {
                    alert(QPE.getI18n('js_valid_amount', 'Please enter a valid positive number.'));
                    return;
                }
                if (actionType === 'set_fixed') {
                    var hasReg = (cleanedVal !== '' && parseFloat(cleanedVal) >= 0);
                    var hasSale = (cleanedSaleVal !== '' && parseFloat(cleanedSaleVal) >= 0);
                    if (!hasReg && !hasSale) {
                        alert(QPE.getI18n('js_valid_amount', 'Please enter a valid positive number.'));
                        return;
                    }
                    if (hasReg && hasSale && parseFloat(cleanedVal) > 0 && parseFloat(cleanedSaleVal) >= parseFloat(cleanedVal)) {
                        alert(QPE.getI18n('bulk_err_sale_gt_reg', 'Sale price must be less than regular price.'));
                        return;
                    }
                }

                var $btn = $(this);
                var origHtml = $btn.html();
                $btn.prop('disabled', true).text(QPE.getI18n('js_saving', 'Processing...'));

                $.post(qgpe_vars.ajaxurl, {
                    action: 'qgpe_bulk_update_price',
                    nonce: qgpe_vars.bulk_nonce,
                    action_type: actionType,
                    calc_type: $('#qpe-bulk-calc-type').val(),
                    target_price: $('#qpe-bulk-target-price').val(),
                    value: cleanedVal,
                    sale_value: cleanedSaleVal,
                    product_ids: selectedIds
                }, function (response) {
                    $btn.prop('disabled', false).html(origHtml);
                    if (response && response.success && response.data) {
                        var d = response.data;
                        if (d.updated_products) {
                            $.each(d.updated_products, function (id, vals) {
                                var $row = $('#product-row-' + id);
                                if (!$row.length) return;
                                if (vals.regular_price_formatted !== undefined) {
                                    $row.find('.qpe-regular-price').val(vals.regular_price_formatted);
                                }
                                if (vals.sale_price_formatted !== undefined) {
                                    $row.find('.qpe-sale-price').val(vals.sale_price_formatted);
                                }
                                $row.addClass('qpe-row-success');
                                setTimeout(function () { $row.removeClass('qpe-row-success'); }, 2200);
                            });
                        }
                        $('#qpe-bulk-value').val('');
                        $('#qpe-bulk-sale-value').val('');
                        alert((d.message || QPE.getI18n('msg_prices_updated', 'Done!')) + ' (' + (d.updated_count || 0) + ')');
                    } else {
                        alert((response && response.data) || QPE.getI18n('js_price_update_error', 'Operation failed.'));
                    }
                }).fail(function () {
                    $btn.prop('disabled', false).html(origHtml);
                    alert(QPE.getI18n('js_server_error', 'Unable to reach the server. Please try again.'));
                });
            });
        });
    })(jQuery);
}
