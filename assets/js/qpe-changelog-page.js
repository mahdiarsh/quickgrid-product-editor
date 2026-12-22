(function ($) {
    'use strict';

    var QPE = window.QPE || {};

    $(document).ready(function () {
        if (!$('#qpe-history-tbody').length || typeof qgpe_vars === 'undefined') {
            return;
        }

        var nonce = qgpe_vars.history_nonce;
        var currentPage = 1;

        var fieldLabels = {
            product_created:    QPE.getI18n('field_product_created', 'Product Created'),
            product_duplicated: QPE.getI18n('field_product_duplicated', 'Product Duplicated'),
            product_trashed:    QPE.getI18n('field_product_trashed', 'Moved to Trash'),
            product_restored:   QPE.getI18n('field_product_restored', 'Restored from Trash'),
            product_deleted:    QPE.getI18n('field_product_deleted', 'Permanently Deleted'),
            regular_price:      QPE.getI18n('field_regular_price', 'Regular Price'),
            sale_price:         QPE.getI18n('field_sale_price', 'Sale Price'),
            stock:              QPE.getI18n('field_stock', 'Stock Quantity'),
            stock_status:       QPE.getI18n('field_stock_status', 'Stock Status'),
            manage_stock:       QPE.getI18n('field_manage_stock', 'Manage Stock'),
            backorders:         QPE.getI18n('field_backorders', 'Backorders'),
            low_stock:          QPE.getI18n('field_low_stock', 'Low Stock Threshold'),
            sold_individually:  QPE.getI18n('field_sold_individually', 'Sold Individually'),
            title:              QPE.getI18n('field_title', 'Product Title'),
            sku:                QPE.getI18n('field_sku', 'SKU'),
            post_status:        QPE.getI18n('field_post_status', 'Status'),
            product_type:       QPE.getI18n('field_product_type', 'Product Type'),
            categories:         QPE.getI18n('field_categories', 'Categories'),
            tags:               QPE.getI18n('field_tags', 'Tags'),
            brand:              QPE.getI18n('field_brand', 'Brand'),
            weight:             QPE.getI18n('field_weight', 'Weight'),
            dimensions:         QPE.getI18n('field_dimensions', 'Dimensions'),
            shipping_class:     QPE.getI18n('field_shipping_class', 'Shipping Class'),
            visibility:         QPE.getI18n('field_visibility', 'Catalog Visibility'),
            reviews_allowed:    QPE.getI18n('field_reviews_allowed', 'Reviews'),
            slug:               QPE.getI18n('field_slug', 'Slug'),
            password:           QPE.getI18n('field_password', 'Password'),
            post_date:          QPE.getI18n('field_post_date', 'Publish Date'),
            virtual:            QPE.getI18n('field_virtual', 'Virtual'),
            downloadable:       QPE.getI18n('field_downloadable', 'Downloadable'),
            gtin:               QPE.getI18n('field_gtin', 'GTIN / Barcode'),
            image_id:           QPE.getI18n('field_image_id', 'Featured Image'),
            gallery_ids:        QPE.getI18n('field_gallery_ids', 'Product Gallery'),
            short_desc:         QPE.getI18n('field_short_desc', 'Short Description'),
            full_desc:          QPE.getI18n('field_full_desc', 'Full Description'),
            attributes:         QPE.getI18n('field_attributes', 'Attributes'),
            variation_created:  QPE.getI18n('field_variation_created', 'Variation Added'),
            variation_deleted:  QPE.getI18n('field_variation_deleted', 'Variation Deleted'),
            seo_title:          QPE.getI18n('field_seo_title', 'SEO Title'),
            seo_desc:           QPE.getI18n('field_seo_desc', 'SEO Meta Description'),
            seo_keyword:        QPE.getI18n('field_seo_keyword', 'Focus Keyword'),
            sale_date_from:     QPE.getI18n('field_sale_date_from', 'Sale Start Date'),
            sale_date_to:       QPE.getI18n('field_sale_date_to', 'Sale End Date'),
            locked_discount_pct: QPE.getI18n('field_locked_discount', 'Locked Discount %')
        };

        var stockStatusLabels = {
            instock:     { label: QPE.getI18n('instock', 'In Stock'), color: '#16a34a' },
            outofstock:  { label: QPE.getI18n('outofstock', 'Out of Stock'), color: '#dc2626' },
            onbackorder: { label: QPE.getI18n('onbackorder', 'On Backorder'), color: '#d97706' }
        };

        var postStatusLabels = {
            publish:             { label: QPE.getI18n('status_publish', 'Published'), color: '#16a34a' },
            draft:               { label: QPE.getI18n('status_draft', 'Draft'), color: '#d97706' },
            private:             { label: QPE.getI18n('status_private', 'Private'), color: '#6366f1' },
            trash:               { label: QPE.getI18n('status_trash', 'Trash'), color: '#dc2626' },
            permanently_deleted: { label: QPE.getI18n('field_product_deleted', 'Permanently Deleted'), color: '#991b1b' }
        };

        var visibilityLabels = {
            visible: QPE.getI18n('vis_visible', 'Shop & Search'),
            catalog: QPE.getI18n('vis_catalog', 'Shop Only'),
            search:  QPE.getI18n('vis_search', 'Search Only'),
            hidden:  QPE.getI18n('vis_hidden', 'Hidden')
        };

        var backorderLabels = {
            no:     QPE.getI18n('backorder_no', 'Do not allow'),
            notify: QPE.getI18n('backorder_notify', 'Allow, but notify customer'),
            yes:    QPE.getI18n('backorder_yes', 'Allow')
        };

        function formatLogVal(val, field, symbol) {
            if (val === null || val === undefined || val === '') {
                return '<span style="color:#94a3b8;">&mdash;</span>';
            }

            var strVal = String(val);

            if (field === 'regular_price' || field === 'sale_price') {
                var formatted = typeof QPE.formatNumber === 'function' ? QPE.formatNumber(strVal) : QPE.escapeHtml(strVal);
                var safeSymbol = QPE.escapeHtml(symbol || '');
                return QPE.escapeHtml(formatted) + (safeSymbol ? ' <small style="font-weight:normal; font-size:11px; color:#64748b;">' + safeSymbol + '</small>' : '');
            }

            if (field === 'stock_status') {
                var st = stockStatusLabels[strVal];
                if (st) {
                    return '<span style="color:' + st.color + '; font-weight:600;">' + QPE.escapeHtml(st.label) + '</span>';
                }
            }

            if (field === 'post_status' || field === 'product_trashed' || field === 'product_restored' || field === 'product_deleted' || field === 'product_duplicated') {
                var ps = postStatusLabels[strVal];
                if (ps) {
                    return '<span style="color:' + ps.color + '; font-weight:600;">' + QPE.escapeHtml(ps.label) + '</span>';
                }
            }

            if (field === 'visibility' && visibilityLabels[strVal]) {
                return QPE.escapeHtml(visibilityLabels[strVal]);
            }

            if (field === 'backorders' && backorderLabels[strVal]) {
                return QPE.escapeHtml(backorderLabels[strVal]);
            }

            if (field === 'manage_stock' || field === 'reviews_allowed' || field === 'virtual' || field === 'downloadable' || field === 'sold_individually') {
                if (strVal === 'yes') {
                    return '<span style="color:#16a34a; font-weight:600;">' + QPE.escapeHtml(QPE.getI18n('history_val_yes', 'Yes')) + '</span>';
                }
                if (strVal === 'no') {
                    return '<span style="color:#64748b; font-weight:600;">' + QPE.escapeHtml(QPE.getI18n('history_val_no', 'No')) + '</span>';
                }
            }

            if (field === 'stock') {
                var intNum = parseInt(strVal, 10);
                if (!isNaN(intNum)) {
                    var unit = QPE.escapeHtml(QPE.getI18n('history_unit_qty', 'units'));
                    return QPE.escapeHtml(intNum.toLocaleString()) + ' <small style="font-weight:normal; font-size:11px; color:#64748b;">' + unit + '</small>';
                }
            }

            if (strVal.length > 70) {
                return '<span title="' + QPE.escapeHtml(strVal) + '">' + QPE.escapeHtml(strVal.substring(0, 67)) + '&hellip;</span>';
            }

            return QPE.escapeHtml(strVal);
        }

        function buildPaginationHtml(page, totalPages) {
            if (totalPages <= 1) return '';
            var items = [];
            var delta = 2;
            var left = Math.max(2, page - delta);
            var right = Math.min(totalPages - 1, page + delta);

            items.push(1);
            if (left > 2) items.push('...');
            for (var i = left; i <= right; i++) items.push(i);
            if (right < totalPages - 1) items.push('...');
            if (totalPages > 1) items.push(totalPages);

            var html = '';
            items.forEach(function (item) {
                if (item === '...') {
                    html += '<span class="qpe-hist-pagination-dots">&hellip;</span>';
                } else {
                    html += '<button type="button" class="qpe-hist-pagination-btn' + (item === page ? ' active' : '') + '" data-page="' + item + '">' + item + '</button>';
                }
            });
            return html;
        }

        function updateUsagePill(totalAll, maxRecords) {
            var count = parseInt(totalAll, 10) || 0;
            var cap = parseInt(maxRecords, 10) || 0;
            if (cap > 0) {
                $('#qpe-history-usage-text').text(count.toLocaleString() + ' / ' + cap.toLocaleString());
                $('#qpe-retention-max-input').val(cap);
            } else {
                $('#qpe-history-usage-text').text(count.toLocaleString());
            }
            var $pill = $('#qpe-history-usage-pill');
            $pill.toggleClass('is-near-limit', cap > 0 && (count / cap) >= 0.8);
        }

        function loadHistory(page) {
            currentPage = page || 1;
            var userId = $('#qpe-hist-filter-user').val();
            var fieldName = $('#qpe-hist-filter-field').val();
            var searchVal = $('#qpe-hist-search-product').val();

            $.ajax({
                url: qgpe_vars.ajaxurl,
                type: 'GET',
                data: {
                    action: 'qgpe_get_change_log',
                    nonce: nonce,
                    user_id: userId,
                    field_name: fieldName,
                    s: searchVal,
                    paged: currentPage
                },
                success: function (resp) {
                    if (!resp || !resp.success) return;
                    var d = resp.data;
                    var batchCounts = d.batch_counts || {};
                    var batchRollbackable = d.batch_rollbackable || {};
                    var rollbackableFields = Array.isArray(d.rollbackable_fields) ? d.rollbackable_fields : [];

                    updateUsagePill(d.total_all, d.max_records);

                    // Populate user filter once
                    if ($('#qpe-hist-filter-user option').length <= 1 && d.users) {
                        var $userSelect = $('#qpe-hist-filter-user');
                        $.each(d.users, function (i, u) {
                            $userSelect.append($('<option>', {
                                value: u.user_id,
                                text: u.user_login
                            }));
                        });
                    }

                    var html = '';
                    if (!d.rows || d.rows.length === 0) {
                        html = '<tr><td colspan="8" style="text-align:center; padding:30px; color:#94a3b8;">' +
                            QPE.escapeHtml(QPE.getI18n('history_no_records', 'No change history recorded yet.')) +
                            '</td></tr>';
                    } else {
                        var rollbackLabel = QPE.escapeHtml(QPE.getI18n('history_rollback_btn', 'Rollback'));
                        var batchRollbackLabel = QPE.escapeHtml(QPE.getI18n('history_rollback_batch_btn', 'Rollback Batch'));
                        var editBase = (qgpe_vars.admin_url || '/wp-admin/') + 'post.php?action=edit&post=';

                        $.each(d.rows, function (i, row) {
                            var rowId = parseInt(row.id, 10) || 0;
                            var prodId = parseInt(row.product_id, 10) || 0;
                            var safeField = String(row.field_name || '').replace(/[^a-z0-9_]/gi, '');
                            var rawFieldName = String(row.field_name || '');
                            var displayField = fieldLabels[rawFieldName] || (rawFieldName.indexOf('meta:') === 0 ? ('Meta: ' + rawFieldName.substring(5)) : rawFieldName);
                            var fieldLabel = QPE.escapeHtml(displayField);
                            var oldFormatted = formatLogVal(row.old_value, row.field_name, d.currency_symbol);
                            var newFormatted = formatLogVal(row.new_value, row.field_name, d.currency_symbol);
                            var batchId = row.batch_id ? String(row.batch_id) : '';
                            var batchCount = batchId && batchCounts[batchId] ? batchCounts[batchId] : 0;
                            var canRollbackRow = rollbackableFields.length > 0 && (rollbackableFields.indexOf(rawFieldName) !== -1 || rawFieldName.indexOf('meta:') === 0);
                            var canRollbackBatch = batchId && batchCount > 1 && batchRollbackable[batchId] && batchRollbackable[batchId] > 0;

                            var batchMeta = '';
                            if (row.batch_label) {
                                batchMeta = '<span class="qpe-hist-batch-badge" title="' + QPE.escapeHtml(batchId || row.batch_label) + '">' +
                                    QPE.escapeHtml(row.batch_label) +
                                    (batchCount > 1 ? ' (' + batchCount + ')' : '') +
                                    '</span>';
                            }

                            var actionsHtml = '<div class="qpe-hist-action-btns">';
                            if (canRollbackRow) {
                                actionsHtml += '<button type="button" class="qpe-hist-rollback-btn" data-log-id="' + rowId + '">&#8630; ' + rollbackLabel + '</button>';
                            }
                            if (canRollbackBatch) {
                                actionsHtml += '<button type="button" class="qpe-hist-rollback-batch-btn" data-batch-id="' + QPE.escapeHtml(batchId) + '" title="' + batchRollbackLabel + ' (' + batchCount + ')">&#8634; ' + batchRollbackLabel + '</button>';
                            }
                            if (!canRollbackRow && !canRollbackBatch) {
                                actionsHtml += '<span style="color:#94a3b8; font-size:12px;">&mdash;</span>';
                            }
                            actionsHtml += '</div>';

                            var productCell = '';
                            if (row.field_name === 'product_deleted' || row.field_name === 'variation_deleted') {
                                productCell = '<span style="color:#64748b; font-weight:600; text-decoration:line-through;">' + QPE.escapeHtml(row.product_name) + '</span><br><small style="color:#94a3b8;">#' + prodId + '</small>';
                            } else {
                                productCell = '<a href="' + QPE.escapeHtml(editBase + prodId) + '" target="_blank" rel="noopener noreferrer" style="color:#2563eb; font-weight:600;">' + QPE.escapeHtml(row.product_name) + '</a><br><small style="color:#94a3b8;">#' + prodId + '</small>';
                            }

                            html += '<tr data-log-id="' + rowId + '">';
                            html += '<td style="color:#94a3b8; font-size:11px;">#' + rowId + '</td>';
                            html += '<td style="font-size:12px; color:#475569;">' + QPE.escapeHtml(row.changed_at) + (batchMeta ? '<br>' + batchMeta : '') + '</td>';
                            html += '<td>' + productCell + '</td>';
                            html += '<td><span class="qpe-hist-field-badge qpe-hist-field-' + safeField + '">' + fieldLabel + '</span></td>';
                            html += '<td style="color:#dc2626; font-weight:600; word-break:break-word;">' + oldFormatted + '</td>';
                            html += '<td style="color:#16a34a; font-weight:600; word-break:break-word;">' + newFormatted + '</td>';
                            html += '<td>' + QPE.escapeHtml(row.user_login) + '</td>';
                            html += '<td>' + actionsHtml + '</td>';
                            html += '</tr>';
                        });
                    }

                    $('#qpe-history-tbody').html(html);

                    var totalPages = Math.ceil((d.total || 0) / (d.per_page || 30));
                    $('#qpe-history-pagination').html(buildPaginationHtml(currentPage, totalPages));
                },
                error: function () {
                    $('#qpe-history-tbody').html(
                        '<tr><td colspan="8" style="text-align:center; padding:30px; color:#dc2626;">' +
                        QPE.escapeHtml(QPE.getI18n('js_server_error', 'Unable to reach the server.')) +
                        '</td></tr>'
                    );
                }
            });
        }

        loadHistory(1);

        $('#qpe-hist-search-btn').on('click', function () { loadHistory(1); });
        $('#qpe-hist-search-product').on('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                loadHistory(1);
            }
        });
        $('#qpe-hist-filter-user, #qpe-hist-filter-field').on('change', function () { loadHistory(1); });

        $(document).on('click', '.qpe-hist-pagination-btn', function () {
            loadHistory(parseInt($(this).data('page'), 10) || 1);
        });

        // Single-entry Rollback
        $(document).on('click', '.qpe-hist-rollback-btn', function () {
            if (!confirm(QPE.getI18n('history_rollback_confirm', 'Revert this field back to its previous value?'))) {
                return;
            }
            var $btn = $(this);
            var origHtml = $btn.html();
            var logId = $btn.data('log-id');
            $btn.prop('disabled', true).text('...');

            $.ajax({
                url: qgpe_vars.ajaxurl,
                type: 'POST',
                data: { action: 'qgpe_rollback_change', nonce: nonce, log_id: logId },
                success: function (resp) {
                    if (resp && resp.success) {
                        $btn.closest('tr').css('background', '#dcfce7');
                        setTimeout(function () { loadHistory(currentPage); }, 600);
                    } else {
                        alert((resp && resp.data) || QPE.getI18n('js_server_error', 'Error'));
                        $btn.prop('disabled', false).html(origHtml);
                    }
                },
                error: function () {
                    alert(QPE.getI18n('js_server_error', 'Unable to reach the server.'));
                    $btn.prop('disabled', false).html(origHtml);
                }
            });
        });

        // Full Batch Rollback
        $(document).on('click', '.qpe-hist-rollback-batch-btn', function () {
            if (!confirm(QPE.getI18n('history_rollback_batch_confirm', 'Revert ALL changes from this bulk operation?'))) {
                return;
            }
            var $btn = $(this);
            var origHtml = $btn.html();
            var batchId = $btn.attr('data-batch-id');
            $btn.prop('disabled', true).text('...');

            $.ajax({
                url: qgpe_vars.ajaxurl,
                type: 'POST',
                data: { action: 'qgpe_rollback_batch', nonce: nonce, batch_id: batchId },
                success: function (resp) {
                    if (resp && resp.success) {
                        alert(resp.data || QPE.getI18n('history_rollback_done', 'Batch rolled back.'));
                        loadHistory(1);
                    } else {
                        alert((resp && resp.data) || QPE.getI18n('js_server_error', 'Error'));
                        $btn.prop('disabled', false).html(origHtml);
                    }
                },
                error: function () {
                    alert(QPE.getI18n('js_server_error', 'Unable to reach the server.'));
                    $btn.prop('disabled', false).html(origHtml);
                }
            });
        });

        // Open Selective Cleanup & Retention Modal
        $('#qpe-hist-clear-btn').on('click', function () {
            $('#qpe-cleanup-modal').css('display', 'flex');
        });

        $(document).on('click', '.qpe-cleanup-modal-close', function () {
            $('#qpe-cleanup-modal').hide();
        });

        $('#qpe-cleanup-modal').on('click', function (e) {
            if (e.target === this) {
                $(this).hide();
            }
        });

        // Switch cleanup mode cards
        $(document).on('change', 'input[name="qgpe_cleanup_mode"]', function () {
            var mode = $(this).val();
            $('.qpe-cleanup-option-card').removeClass('is-selected');
            $(this).closest('.qpe-cleanup-option-card').addClass('is-selected');
            $('.qpe-cleanup-controls').hide();
            $('.qpe-cleanup-controls[data-controls="' + mode + '"]').show();
        });

        // Quick preset chips inside cleanup modal
        $(document).on('click', '.qpe-cleanup-chip', function () {
            var $chip = $(this);
            var target = $chip.data('target');
            var val = $chip.data('val');
            $chip.siblings('.qpe-cleanup-chip').removeClass('is-active');
            $chip.addClass('is-active');
            $(target).val(val);
        });

        // Execute Selective Cleanup
        $('#qpe-cleanup-execute-btn').on('click', function () {
            var mode = $('input[name="qgpe_cleanup_mode"]:checked').val() || 'keep_latest';
            var payload = {
                action: 'qgpe_clear_old_logs',
                nonce: nonce,
                mode: mode
            };
            var confirmMsg = '';

            if (mode === 'keep_latest') {
                var keepCount = parseInt($('#qpe-cleanup-keep-input').val(), 10) || 0;
                if (keepCount < 1) {
                    alert(QPE.getI18n('msg_invalid_input', 'Invalid input.'));
                    return;
                }
                payload.keep_count = keepCount;
                confirmMsg = QPE.getI18n('history_cleanup_confirm_keep', 'Delete older records and keep only the latest %s logs?').replace('%s', keepCount.toLocaleString());
            } else if (mode === 'older_than_days') {
                var days = parseInt($('#qpe-cleanup-days-input').val(), 10) || 0;
                if (days < 1) {
                    alert(QPE.getI18n('msg_invalid_input', 'Invalid input.'));
                    return;
                }
                payload.days = days;
                confirmMsg = QPE.getI18n('history_cleanup_confirm_days', 'Delete all logs older than %s days?').replace('%s', days);
            } else {
                confirmMsg = QPE.getI18n('history_clear_confirm', 'Are you sure you want to clear ALL change history logs?');
            }

            if (!confirm(confirmMsg)) {
                return;
            }

            var $btn = $(this);
            var origText = $btn.text();
            $btn.prop('disabled', true).text(QPE.getI18n('history_clearing', 'Clearing...'));

            $.ajax({
                url: qgpe_vars.ajaxurl,
                type: 'POST',
                data: payload,
                success: function (resp) {
                    $btn.prop('disabled', false).text(origText);
                    if (resp && resp.success) {
                        $('#qpe-cleanup-modal').hide();
                        alert(resp.data || QPE.getI18n('history_cleared', 'Logs cleared.'));
                        loadHistory(1);
                    } else {
                        alert((resp && resp.data) || QPE.getI18n('history_clear_error', 'Error clearing logs.'));
                    }
                },
                error: function () {
                    $btn.prop('disabled', false).text(origText);
                    alert(QPE.getI18n('js_server_error', 'Unable to reach the server.'));
                }
            });
        });

        // Save Automatic Max Retention Cap (default 50,000)
        $('#qpe-save-retention-btn').on('click', function () {
            var maxVal = parseInt($('#qpe-retention-max-input').val(), 10) || 0;
            if (maxVal < 100 || maxVal > 1000000) {
                alert(QPE.getI18n('msg_invalid_input', 'Please enter a number between 100 and 1,000,000.'));
                return;
            }

            var $btn = $(this);
            var origText = $btn.text();
            $btn.prop('disabled', true).text('...');

            $.ajax({
                url: qgpe_vars.ajaxurl,
                type: 'POST',
                data: {
                    action: 'qgpe_save_log_retention',
                    nonce: nonce,
                    max_records: maxVal
                },
                success: function (resp) {
                    $btn.prop('disabled', false).text(origText);
                    if (resp && resp.success) {
                        alert((resp.data && resp.data.message) || QPE.getI18n('settings_saved', 'Saved.'));
                        loadHistory(1);
                    } else {
                        alert((resp && resp.data) || QPE.getI18n('js_server_error', 'Error'));
                    }
                },
                error: function () {
                    $btn.prop('disabled', false).text(origText);
                    alert(QPE.getI18n('js_server_error', 'Unable to reach the server.'));
                }
            });
        });
    });
})(jQuery);
