var QPE = window.QPE || {};

if (!window.qpeActionsInitialized) {
    window.qpeActionsInitialized = true;

    (function ($) {
        'use strict';

        $(document).ready(function () {
            // Enable / disable stock input when toggling inline Manage Stock checkbox
            $(document).on('change', '.qpe-manage-stock-checkbox', function () {
                var row = $(this).closest('tr');
                var stockInput = row.find('.qpe-stock');
                if ($(this).is(':checked')) {
                    stockInput.prop('disabled', false);
                } else {
                    stockInput.prop('disabled', true).val('');
                }
            });

            /**
             * Collect custom meta / ACF / Wholesale input values from a table row.
             */
            function collectRowCustomMeta(row) {
                var meta = {};
                var hasAny = false;
                row.find('.qpe-custom-meta-input').each(function () {
                    var $el = $(this);
                    if ($el.prop('disabled')) return;
                    var key = $el.data('meta-key');
                    var type = $el.data('meta-type');
                    if (!key) return;
                    if (type === 'checkbox') {
                        meta[key] = $el.is(':checked') ? '1' : '0';
                    } else if (type === 'price') {
                        meta[key] = QPE.cleanNumber($el.val());
                    } else {
                        meta[key] = $el.val();
                    }
                    hasAny = true;
                });
                return hasAny ? meta : undefined;
            }

            // Quick single-row save (supports both simple products & inline variation sub-rows)
            $(document).on('click', '.qpe-save-btn', function () {
                var btn = $(this);
                var row = btn.closest('tr');
                var productId = btn.data('id');
                var originalHtml = btn.html();

                var data = {
                    action: 'qgpe_save_product',
                    nonce: qgpe_vars.save_nonce,
                    product_id: productId,
                    title: row.find('.qpe-title').length ? row.find('.qpe-title').val() : undefined,
                    sku: row.find('.qpe-sku').length ? row.find('.qpe-sku').val() : undefined,
                    gtin: row.find('.qpe-gtin').length ? row.find('.qpe-gtin').val() : undefined,
                    status: row.find('.qpe-status').length ? row.find('.qpe-status').val() : undefined,
                    password: row.find('.qpe-password').length ? row.find('.qpe-password').val() : undefined,
                    brand_id: row.find('.qpe-brand').length ? row.find('.qpe-brand').val() : undefined,
                    regular_price: row.find('.qpe-regular-price').length ? QPE.cleanNumber(row.find('.qpe-regular-price').val()) : undefined,
                    sale_price: row.find('.qpe-sale-price').length ? QPE.cleanNumber(row.find('.qpe-sale-price').val()) : undefined,
                    stock: row.find('.qpe-stock').length ? row.find('.qpe-stock').val() : undefined,
                    manage_stock: row.find('.qpe-manage-stock-checkbox').length ? (row.find('.qpe-manage-stock-checkbox').is(':checked') ? 'yes' : 'no') : undefined,
                    stock_status: row.find('.qpe-stock-status').length ? row.find('.qpe-stock-status').val() : undefined,
                    weight: row.find('.qpe-weight').length ? row.find('.qpe-weight').val() : undefined,
                    length: row.find('.qpe-length').length ? row.find('.qpe-length').val() : undefined,
                    width: row.find('.qpe-width').length ? row.find('.qpe-width').val() : undefined,
                    height: row.find('.qpe-height').length ? row.find('.qpe-height').val() : undefined,
                    shipping_class: row.find('.qpe-shipping-class').length ? row.find('.qpe-shipping-class').val() : undefined,
                    visibility: row.find('.qpe-visibility').length ? row.find('.qpe-visibility').val() : undefined,
                    reviews_allowed: row.find('.qpe-reviews').length ? (row.find('.qpe-reviews').prop('checked') ? 'yes' : 'no') : undefined,
                    date: row.find('.qpe-date').length ? row.find('.qpe-date').val() : undefined,
                    locked_discount_pct: row.find('.qpe-locked-discount').length ? QPE.cleanNumber(row.find('.qpe-locked-discount').val()) : undefined,
                    sale_date_from: (row.find('.qpe-sale-date-from').length && row.find('.qpe-sale-date-from').val() !== (row.find('.qpe-sale-date-from').attr('data-orig') || '')) ? row.find('.qpe-sale-date-from').val() : undefined,
                    sale_date_to: (row.find('.qpe-sale-date-to').length && row.find('.qpe-sale-date-to').val() !== (row.find('.qpe-sale-date-to').attr('data-orig') || '')) ? row.find('.qpe-sale-date-to').val() : undefined,
                    custom_meta: collectRowCustomMeta(row)
                };
                $(document).trigger('qpe:collectRowPayload', [row, data]);

                btn.prop('disabled', true).html('<span class="qpe-spinner" style="border-top-color:#fff; margin:0;"></span>');

                $.post(qgpe_vars.ajaxurl, data, function (response) {
                    btn.prop('disabled', false).html(originalHtml);
                    if (response && response.success) {
                        row.addClass('qpe-row-success');
                        setTimeout(function () { row.removeClass('qpe-row-success'); }, 2000);
                        var newSearchText = ((row.find('.qpe-title').val() || '') + ' ' + productId + ' ' + (row.find('.qpe-sku').val() || '') + ' ' + (row.find('.qpe-gtin').val() || '')).toLowerCase();
                        row.attr('data-search-text', newSearchText);
                    } else {
                        alert((response && response.data) || QPE.getI18n('js_save_error', 'Error saving changes.'));
                    }
                }).fail(function () {
                    btn.prop('disabled', false).html(originalHtml);
                    alert(QPE.getI18n('js_server_error', 'Unable to reach the server. Please try again.'));
                });
            });

            // Chunked Bulk Save Selected Rows (with shared batch_id for one-click Batch Rollback)
            $(document).on('click', '#qpe-save-all-table-btn', function () {
                var btn = $(this);
                var productsData = [];

                $('.qpe-select-product:checked').each(function () {
                    var row = $(this).closest('tr');
                    var pId = row.data('id');
                    if (!pId) return;

                    var rowPayload = {
                        id: pId,
                        title: row.find('.qpe-title').length ? row.find('.qpe-title').val() : undefined,
                        sku: row.find('.qpe-sku').length ? row.find('.qpe-sku').val() : undefined,
                        gtin: row.find('.qpe-gtin').length ? row.find('.qpe-gtin').val() : undefined,
                        status: row.find('.qpe-status').length ? row.find('.qpe-status').val() : undefined,
                        password: row.find('.qpe-password').length ? row.find('.qpe-password').val() : undefined,
                        brand_id: row.find('.qpe-brand').length ? row.find('.qpe-brand').val() : undefined,
                        regular_price: row.find('.qpe-regular-price').length ? QPE.cleanNumber(row.find('.qpe-regular-price').val()) : undefined,
                        sale_price: row.find('.qpe-sale-price').length ? QPE.cleanNumber(row.find('.qpe-sale-price').val()) : undefined,
                        stock: row.find('.qpe-stock').length ? row.find('.qpe-stock').val() : undefined,
                        manage_stock: row.find('.qpe-manage-stock-checkbox').length ? (row.find('.qpe-manage-stock-checkbox').is(':checked') ? 'yes' : 'no') : undefined,
                        stock_status: row.find('.qpe-stock-status').length ? row.find('.qpe-stock-status').val() : undefined,
                        weight: row.find('.qpe-weight').length ? row.find('.qpe-weight').val() : undefined,
                        length: row.find('.qpe-length').length ? row.find('.qpe-length').val() : undefined,
                        width: row.find('.qpe-width').length ? row.find('.qpe-width').val() : undefined,
                        height: row.find('.qpe-height').length ? row.find('.qpe-height').val() : undefined,
                        shipping_class: row.find('.qpe-shipping-class').length ? row.find('.qpe-shipping-class').val() : undefined,
                        visibility: row.find('.qpe-visibility').length ? row.find('.qpe-visibility').val() : undefined,
                        reviews_allowed: row.find('.qpe-reviews').length ? (row.find('.qpe-reviews').prop('checked') ? 'yes' : 'no') : undefined,
                        date: row.find('.qpe-date').length ? row.find('.qpe-date').val() : undefined,
                        locked_discount_pct: row.find('.qpe-locked-discount').length ? QPE.cleanNumber(row.find('.qpe-locked-discount').val()) : undefined,
                        sale_date_from: (row.find('.qpe-sale-date-from').length && row.find('.qpe-sale-date-from').val() !== (row.find('.qpe-sale-date-from').attr('data-orig') || '')) ? row.find('.qpe-sale-date-from').val() : undefined,
                        sale_date_to: (row.find('.qpe-sale-date-to').length && row.find('.qpe-sale-date-to').val() !== (row.find('.qpe-sale-date-to').attr('data-orig') || '')) ? row.find('.qpe-sale-date-to').val() : undefined,
                        custom_meta: collectRowCustomMeta(row)
                    };
                    $(document).trigger('qpe:collectRowPayload', [row, rowPayload]);
                    productsData.push(rowPayload);
                });

                if (productsData.length === 0) {
                    alert(QPE.getI18n('js_select_to_save', 'Please select at least one product row to save.'));
                    return;
                }

                $('#qpe-global-loading-overlay').css('display', 'flex');
                btn.prop('disabled', true);

                var sharedBatchId = 'bulk_save_' + Date.now();
                var chunkSize = 10;
                var chunks = [];
                for (var i = 0; i < productsData.length; i += chunkSize) {
                    chunks.push(productsData.slice(i, i + chunkSize));
                }

                var currentChunkIndex = 0;

                function processNextChunk() {
                    if (currentChunkIndex >= chunks.length) {
                        $('#qpe-global-loading-overlay').hide();
                        btn.prop('disabled', false);
                        $('.qpe-select-product:checked').closest('tr').addClass('qpe-row-success');
                        setTimeout(function () {
                            $('.qpe-select-product:checked').closest('tr').removeClass('qpe-row-success');
                            $('.qpe-select-product, #qpe-select-all').prop('checked', false);
                        }, 2000);
                        return;
                    }

                    $.post(qgpe_vars.ajaxurl, {
                        action: 'qgpe_save_all_products',
                        nonce: qgpe_vars.save_nonce,
                        batch_id: sharedBatchId,
                        products_json: JSON.stringify(chunks[currentChunkIndex])
                    }, function (response) {
                        if (response && response.success) {
                            currentChunkIndex++;
                            processNextChunk();
                        } else {
                            $('#qpe-global-loading-overlay').hide();
                            btn.prop('disabled', false);
                            alert(QPE.getI18n('js_save_error', 'Error saving changes:') + ' ' + ((response && response.data) || ''));
                        }
                    }).fail(function () {
                        $('#qpe-global-loading-overlay').hide();
                        btn.prop('disabled', false);
                        var chunkMsg = QPE.getI18n('js_chunk_error', 'Server connection interrupted while saving batch #%d.');
                        alert(chunkMsg.replace('%d', currentChunkIndex + 1));
                    });
                }

                processNextChunk();
            });

            // Single Restore from Trash
            $(document).on('click', '.qpe-restore-btn', function (e) {
                e.preventDefault();
                var btn = $(this);
                var productId = btn.data('id');
                if (!productId) return;

                var originalHtml = btn.html();
                btn.prop('disabled', true).html('<span class="qpe-spinner" style="border-top-color:#16a34a; margin:0; width:12px; height:12px;"></span>');

                $.post(qgpe_vars.ajaxurl, {
                    action: 'qgpe_restore_product',
                    nonce: qgpe_vars.delete_nonce,
                    product_ids: [productId]
                }, function (response) {
                    if (response && response.success) {
                        QPE.fetchFilteredTable(1);
                    } else {
                        btn.prop('disabled', false).html(originalHtml);
                        alert((response && response.data) || QPE.getI18n('js_server_error', 'Error restoring product.'));
                    }
                }).fail(function () {
                    btn.prop('disabled', false).html(originalHtml);
                    alert(QPE.getI18n('js_server_error', 'Unable to reach the server. Please try again.'));
                });
            });

            // Bulk Restore Selected Products from Trash
            $(document).on('click', '#qpe-bulk-restore-btn', function () {
                var selectedIds = [];
                $('.qpe-select-product:checked').each(function () {
                    selectedIds.push($(this).val());
                });

                if (selectedIds.length === 0) {
                    alert(QPE.getI18n('js_select_at_least', 'Please select at least one product.'));
                    return;
                }

                if (!confirm(QPE.getI18n('js_confirm_bulk_restore', 'Restore the selected products from Trash?'))) {
                    return;
                }

                var btn = $(this);
                btn.prop('disabled', true);
                $('#qpe-global-loading-overlay').css('display', 'flex');

                $.post(qgpe_vars.ajaxurl, {
                    action: 'qgpe_restore_product',
                    nonce: qgpe_vars.delete_nonce,
                    product_ids: selectedIds
                }, function (response) {
                    $('#qpe-global-loading-overlay').hide();
                    btn.prop('disabled', false);
                    if (response && response.success) {
                        QPE.fetchFilteredTable(1);
                        $('#qpe-select-all').prop('checked', false);
                    } else {
                        alert((response && response.data) || QPE.getI18n('js_server_error', 'Error restoring products.'));
                    }
                }).fail(function () {
                    $('#qpe-global-loading-overlay').hide();
                    btn.prop('disabled', false);
                    alert(QPE.getI18n('js_server_error', 'Unable to reach the server. Please try again.'));
                });
            });

            // Bulk Delete Selected Products
            $(document).on('click', '#qpe-bulk-delete-btn', function () {
                var selectedIds = [];
                $('.qpe-select-product:checked').each(function () {
                    selectedIds.push($(this).val());
                });

                if (selectedIds.length === 0) {
                    alert(QPE.getI18n('js_select_at_least', 'Please select at least one product.'));
                    return;
                }

                if (!confirm(QPE.getI18n('js_confirm_bulk_delete', 'Are you sure you want to delete/trash the selected products?'))) {
                    return;
                }

                var btn = $(this);
                btn.prop('disabled', true);
                $('#qpe-global-loading-overlay').css('display', 'flex');

                $.post(qgpe_vars.ajaxurl, {
                    action: 'qgpe_bulk_delete_products',
                    nonce: qgpe_vars.delete_nonce,
                    product_ids: selectedIds
                }, function (response) {
                    $('#qpe-global-loading-overlay').hide();
                    btn.prop('disabled', false);
                    if (response && response.success) {
                        QPE.fetchFilteredTable(1);
                        $('#qpe-select-all').prop('checked', false);
                    } else {
                        alert((response && response.data) || QPE.getI18n('js_server_error', 'Error deleting products.'));
                    }
                }).fail(function () {
                    $('#qpe-global-loading-overlay').hide();
                    btn.prop('disabled', false);
                    alert(QPE.getI18n('js_server_error', 'Unable to reach the server. Please try again.'));
                });
            });

            // Trigger single delete confirmation modal
            $(document).on('click', '.qpe-trigger-delete', function () {
                $('#qpe-delete-product-id').val($(this).data('id'));
                $('#qpe-delete-product-title').text($(this).data('title'));
                $('#qpe-delete-modal').css('display', 'flex');
            });

            $(document).on('click', '.qpe-delete-modal-close', function (e) {
                e.preventDefault();
                e.stopPropagation();
                $('#qpe-delete-modal').hide();
            });

            $(document).on('click', '#qpe-confirm-delete-btn', function () {
                var btn = $(this);
                var productId = $('#qpe-delete-product-id').val();
                var confirmLabel = QPE.getI18n('delete_confirm_btn', 'Yes, Delete');

                btn.prop('disabled', true).html('<span class="qpe-spinner" style="border-top-color:#fff;"></span> ' + QPE.escapeHtml(QPE.getI18n('js_deleting', 'Deleting...')));

                $.post(qgpe_vars.ajaxurl, {
                    action: 'qgpe_delete_product',
                    nonce: qgpe_vars.delete_nonce,
                    product_id: productId
                }, function (response) {
                    btn.prop('disabled', false).text(confirmLabel);
                    if (response && response.success) {
                        $('#qpe-delete-modal').hide();
                        $('#product-row-' + productId).fadeOut(250, function () { $(this).remove(); });
                        QPE.fetchFilteredTable(1);
                    } else {
                        alert((response && response.data) || QPE.getI18n('js_server_error', 'Error deleting product.'));
                    }
                }).fail(function () {
                    btn.prop('disabled', false).text(confirmLabel);
                    alert(QPE.getI18n('js_server_error', 'Unable to reach the server. Please try again.'));
                });
            });

            // Duplicate product
            $(document).on('click', '.qpe-duplicate-btn', function (e) {
                e.preventDefault();
                e.stopPropagation();
                var btn = $(this);
                var productId = btn.attr('data-id') || btn.data('id');
                if (!productId) return;

                var originalHtml = btn.html();
                btn.prop('disabled', true).html('<span class="qpe-spinner" style="border-top-color:#2563eb; border-left-color:transparent; width:12px; height:12px; border-width:2px; margin:0; display:inline-block; vertical-align:middle;"></span>');

                $.post(qgpe_vars.ajaxurl, {
                    action: 'qgpe_duplicate_product',
                    nonce: qgpe_vars.duplicate_nonce,
                    product_id: productId
                }, function (response) {
                    if (response && response.success) {
                        QPE.fetchFilteredTable(1);
                    } else {
                        btn.prop('disabled', false).html(originalHtml);
                        alert((response && response.data) || QPE.getI18n('js_duplicate_error', 'Error duplicating product.'));
                    }
                }).fail(function () {
                    btn.prop('disabled', false).html(originalHtml);
                    alert(QPE.getI18n('js_server_error', 'Unable to reach the server. Please try again.'));
                });
            });

            // Bulk price, stock & sale timer operations are handled by assets/js/qpe-bulk.js

            /* ==================================================================
               QUICK VARIABLE PRICE & STOCK POPUP HANDLERS (SINGLE CLEAN BINDING)
               ================================================================== */
            $(document).on('change', '#qpe-qv-master-stock-toggle', function () {
                var isChecked = $(this).is(':checked');
                $('.qpe-qv-manage-stock').prop('checked', isChecked).trigger('change');
            });

            $(document).on('click', '#qpe-qv-set-instock-all', function (e) {
                e.preventDefault();
                $('.qpe-qv-stock-status').val('instock');
            });

            $(document).on('click', '#qpe-qv-set-outofstock-all', function (e) {
                e.preventDefault();
                $('.qpe-qv-stock-status').val('outofstock');
            });

            $(document).on('change', '.qpe-qv-manage-stock', function () {
                var $stockInput = $(this).closest('.qpe-quick-var-item').find('.qpe-qv-stock');
                if ($(this).is(':checked')) {
                    $stockInput.prop('disabled', false);
                } else {
                    $stockInput.prop('disabled', true).val('');
                }
            });

            $(document).on('click', '.qpe-quick-var-price-trigger', function (e) {
                e.preventDefault();
                var productId = $(this).data('product-id');

                $('#qpe-quick-var-modal-overlay').css('display', 'flex').hide().fadeIn(150);
                $('#qpe-qv-modal-body').html('<div style="text-align:center; padding:30px; color:#64748b;">' + QPE.escapeHtml(QPE.getI18n('modal_loading', 'Loading...')) + '</div>');

                $.post(qgpe_vars.ajaxurl, {
                    action: 'qgpe_get_quick_var_prices',
                    nonce: qgpe_vars.modal_nonce,
                    product_id: productId
                }, function (response) {
                    if (response && response.success) {
                        $('#qpe-qv-modal-body').html(response.data);
                        if (typeof QPE.initPriceFormat === 'function') QPE.initPriceFormat();
                    } else {
                        $('#qpe-qv-modal-body').html('<p style="color:#dc2626; text-align:center; padding:20px;">' + QPE.escapeHtml((response && response.data) || QPE.getI18n('js_server_error', 'Error loading variations.')) + '</p>');
                    }
                }).fail(function () {
                    $('#qpe-qv-modal-body').html('<p style="color:#dc2626; text-align:center; padding:20px;">' + QPE.escapeHtml(QPE.getI18n('js_server_error', 'Unable to reach the server.')) + '</p>');
                });
            });

            $(document).on('click', '#qpe-qv-close-btn, #qpe-qv-cancel-btn, #qpe-quick-var-modal-overlay', function (e) {
                if ($(e.target).is('#qpe-quick-var-modal-overlay, #qpe-qv-close-btn, #qpe-qv-cancel-btn')) {
                    $('#qpe-quick-var-modal-overlay').fadeOut(150);
                }
            });

            $(document).on('click', '#qpe-qv-save-btn', function () {
                var variationsData = [];
                $('.qpe-quick-var-item').each(function () {
                    variationsData.push({
                        id: $(this).data('var-id'),
                        reg_price: QPE.cleanNumber($(this).find('.qpe-qv-reg').val()),
                        sale_price: QPE.cleanNumber($(this).find('.qpe-qv-sale').val()),
                        manage_stock: $(this).find('.qpe-qv-manage-stock').is(':checked') ? 'yes' : 'no',
                        stock: $(this).find('.qpe-qv-stock').val(),
                        stock_status: $(this).find('.qpe-qv-stock-status').val(),
                        image_id: $(this).find('.qpe-qv-img-id').val() || 0
                    });
                });

                var $btn = $(this);
                var saveLabel = QPE.getI18n('modal_save_changes', 'Save Changes');
                $btn.prop('disabled', true).text(QPE.getI18n('js_saving', 'Saving...'));

                $.post(qgpe_vars.ajaxurl, {
                    action: 'qgpe_save_quick_var_prices',
                    nonce: qgpe_vars.modal_nonce,
                    variations: variationsData
                }, function (response) {
                    $btn.prop('disabled', false).text(saveLabel);
                    if (response && response.success) {
                        $('#qpe-quick-var-modal-overlay').fadeOut(150);
                        if (typeof QPE.fetchFilteredTable === 'function') {
                            QPE.fetchFilteredTable(1);
                        }
                    } else {
                        alert((response && response.data) || QPE.getI18n('js_save_error', 'Error saving changes.'));
                    }
                }).fail(function () {
                    $btn.prop('disabled', false).text(saveLabel);
                    alert(QPE.getI18n('js_server_error', 'Unable to reach the server. Please try again.'));
                });
            });

            /* ==================================================================
               SETTINGS PAGE: BATCHED BULK IMAGE ALT TEXT REPAIR TOOL
               ================================================================== */
            $(document).on('click', '#qpe-btn-fix-all-alts', function (e) {
                e.preventDefault();
                var $btn = $(this);
                var origHtml = $btn.html();
                var totalFixed = 0;

                $btn.prop('disabled', true).html('<span class="qpe-spinner" style="border-top-color:#fff; margin:0 6px;"></span> ' + QPE.escapeHtml(QPE.getI18n('seo_btn_fixing_alts', 'Scanning & repairing images...')));
                $('#qpe-alt-repair-status-box').hide();

                function runAltBatch(page) {
                    $.post(qgpe_vars.ajaxurl, {
                        action: 'qgpe_fix_missing_alts',
                        nonce: qgpe_vars.general_nonce,
                        page: page
                    }, function (res) {
                        if (res && res.success && res.data) {
                            totalFixed += parseInt(res.data.fixed_count, 10) || 0;
                            if (res.data.has_more) {
                                runAltBatch(page + 1);
                            } else {
                                $btn.prop('disabled', false).html(origHtml);
                                $('#qpe-alt-repair-status-box').css({ background: '#f0fdf4', borderColor: '#86efac', color: '#166534' }).fadeIn();
                                $('#qpe-alt-repair-msg').text(QPE.getI18n('seo_fix_alts_done', 'Images repaired successfully.') + ' (' + totalFixed + ')');
                            }
                        } else {
                            $btn.prop('disabled', false).html(origHtml);
                            $('#qpe-alt-repair-status-box').css({ background: '#fef2f2', borderColor: '#fca5a5', color: '#991b1b' }).fadeIn();
                            $('#qpe-alt-repair-msg').text((res && res.data) || QPE.getI18n('seo_fix_alts_error', 'Error repairing image alt texts.'));
                        }
                    }).fail(function () {
                        $btn.prop('disabled', false).html(origHtml);
                        $('#qpe-alt-repair-status-box').css({ background: '#fef2f2', borderColor: '#fca5a5', color: '#991b1b' }).fadeIn();
                        $('#qpe-alt-repair-msg').text(QPE.getI18n('js_server_error', 'Unable to reach the server. Please try again.'));
                    });
                }

                runAltBatch(1);
            });
        });
    })(jQuery);
}
