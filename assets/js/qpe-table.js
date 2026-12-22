var QPE = window.QPE || {};

if (!window.qpeTableInitialized) {
    window.qpeTableInitialized = true;

    (function ($) {
        'use strict';

        var COL_STORAGE_KEY = 'qgpe_visible_columns_v3';
        var TOOL_STORAGE_KEY = 'qgpe_visible_tools_v1';

        /**
         * Save active tools/sections visibility preferences to localStorage.
         */
        QPE.saveToolPrefs = function () {
            try {
                var prefs = {};
                $('.qpe-tool-toggler').each(function () {
                    prefs[$(this).data('tool')] = $(this).is(':checked');
                });
                window.localStorage.setItem(TOOL_STORAGE_KEY, JSON.stringify(prefs));
            } catch (e) {}
        };

        /**
         * Restore saved tools/sections visibility preferences and apply to Bulk Tabs & Filter Bar.
         */
        QPE.applyToolVisibility = function (loadFromStorage) {
            if (!$('.qpe-tool-toggler').length) {
                return;
            }
            if (loadFromStorage) {
                try {
                    var raw = window.localStorage.getItem(TOOL_STORAGE_KEY);
                    if (raw) {
                        var prefs = JSON.parse(raw);
                        if (prefs && typeof prefs === 'object') {
                            $('.qpe-tool-toggler').each(function () {
                                var key = $(this).data('tool');
                                if (prefs[key] !== undefined) {
                                    $(this).prop('checked', !!prefs[key]);
                                }
                            });
                        }
                    }
                } catch (e) {}
            }

            var hasBulkTabs = $('.qpe-bulk-tab-btn').length > 0;
            var visibleBulkTabs = 0;

            $('.qpe-tool-toggler').each(function () {
                var tool = String($(this).data('tool') || '');
                var checked = $(this).is(':checked');

                if (tool.indexOf('tab-') === 0) {
                    var tabName = tool.substring(4);
                    var $btn = $('.qpe-bulk-tab-btn[data-tab="' + tabName + '"]');
                    if ($btn.length) {
                        if (checked) {
                            $btn.show();
                            visibleBulkTabs++;
                        } else {
                            $btn.hide();
                        }
                    } else if (!hasBulkTabs && tabName === 'price') {
                        if (checked) {
                            visibleBulkTabs++;
                        }
                    }
                } else if (tool === 'btn-barcode') {
                    var $bcBtn = $('#qpe-open-barcode-modal-btn');
                    if ($bcBtn.length) {
                        if (checked) {
                            $bcBtn.show();
                        } else {
                            $bcBtn.hide();
                        }
                    }
                } else if (tool === 'bulk-attr-filter') {
                    var $attrFilter = $('#qpe-bulk-attr-filter');
                    if ($attrFilter.length) {
                        if (checked) {
                            $attrFilter.show();
                        } else {
                            $attrFilter.val('').hide();
                        }
                    }
                } else if (tool === 'section-filters') {
                    var $filterEl = $('#qpe-filter-form').closest('.qpe-filter-card, .qpe-filter-bar');
                    if (!$filterEl.length) {
                        $filterEl = $('#qpe-filter-form');
                    }
                    if (checked) {
                        $filterEl.show();
                    } else {
                        $filterEl.hide();
                    }
                }
            });

            var $bulkSuite = $('.qpe-bulk-card.qpe-bulk-suite');
            if ($bulkSuite.length) {
                if (visibleBulkTabs === 0) {
                    $bulkSuite.hide();
                } else {
                    $bulkSuite.show();
                    if (hasBulkTabs) {
                        var $activeVisible = $('.qpe-bulk-tab-btn.is-active:visible');
                        if (!$activeVisible.length) {
                            var $firstVisible = $('.qpe-bulk-tab-btn:visible').first();
                            if ($firstVisible.length) {
                                $firstVisible.trigger('click');
                            }
                        }
                    }
                }
            }
        };

        /**
         * Save active column visibility preferences to localStorage.
         */
        QPE.saveColumnPrefs = function () {
            try {
                var prefs = {};
                $('.qpe-col-toggler').each(function () {
                    prefs[$(this).data('target')] = $(this).is(':checked');
                });
                window.localStorage.setItem(COL_STORAGE_KEY, JSON.stringify(prefs));
            } catch (e) {}
        };

        /**
         * Restore saved column visibility preferences from localStorage and apply to table.
         */
        QPE.applyColumnVisibility = function (loadFromStorage) {
            if (loadFromStorage) {
                try {
                    var raw = window.localStorage.getItem(COL_STORAGE_KEY);
                    if (raw) {
                        var prefs = JSON.parse(raw);
                        if (prefs && typeof prefs === 'object') {
                            $('.qpe-col-toggler').each(function () {
                                var key = $(this).data('target');
                                if (prefs[key] !== undefined) {
                                    $(this).prop('checked', !!prefs[key]);
                                }
                            });
                        }
                    }
                } catch (e) {}
            }

            $('.qpe-col-toggler').each(function () {
                var targetClass = '.' + $(this).data('target');
                if ($(this).is(':checked')) {
                    $(targetClass).show();
                } else {
                    $(targetClass).hide();
                }
            });

            // Keep empty-state row colspan strictly synced with visible header columns
            var visibleCols = $('#qpe-sortable-table thead th:visible').length;
            if (visibleCols > 0) {
                $('#qpe-sortable-table tbody td.qpe-empty-row-cell').attr('colspan', visibleCols);
            }
        };

        /**
         * Update the status tab badges (All / Published / Draft / Private / Trash) live.
         */
        QPE.updateStatusCounts = function (counts) {
            if (!counts || typeof counts !== 'object') {
                return;
            }
            $.each(counts, function (statusKey, num) {
                var $badge = $('.qpe-status-tab-btn[data-status="' + statusKey + '"] .count');
                if ($badge.length) {
                    $badge.text('(' + (parseInt(num, 10) || 0) + ')');
                }
            });
        };

        /**
         * Update footer bulk action buttons cleanly based on active post_status tab (Trash vs Active).
         */
        QPE.syncFooterButtons = function (status) {
            var isTrash = (status === 'trash');
            if (isTrash) {
                $('#qpe-save-all-table-btn').hide();
                $('#qpe-bulk-restore-btn').show();
                $('#qpe-bulk-delete-btn').text(QPE.getI18n('perm_delete_btn', 'Delete Permanently'));
            } else {
                $('#qpe-save-all-table-btn').show();
                $('#qpe-bulk-restore-btn').hide();
                $('#qpe-bulk-delete-btn').text(QPE.getI18n('bulk_delete_btn', 'Trash Selected'));
            }
        };

        /**
         * Instant AJAX table filtering & pagination without page refresh.
         */
        QPE.fetchFilteredTable = function (paged) {
            paged = paged || 1;
            var tableBody = $('#qpe-sortable-table tbody');
            tableBody.css('opacity', '0.4');

            var searchTerm = $('#qpe-table-quick-filter').val();
            if (searchTerm === undefined) {
                searchTerm = '';
            }

            var currentStatus = $('#qpe-post-status-field').length ? $('#qpe-post-status-field').val() : 'all';

            var filterData = {
                action: 'qgpe_filter_table_products',
                nonce: qgpe_vars.save_nonce,
                paged: paged,
                s: searchTerm,
                product_cat: $('#qpe-filter-form select[name="product_cat"]').val(),
                stock_status: $('#qpe-filter-form select[name="stock_status"]').val(),
                brand_filter: $('#qpe-filter-form select[name="brand_filter"]').val(),
                product_type: $('#qpe-filter-form select[name="product_type"]').val() || '',
                missing_filter: $('#qpe-filter-form select[name="missing_filter"]').val() || '',
                min_price: $('#qgpe-filter-min-price').val() || '',
                max_price: $('#qgpe-filter-max-price').val() || '',
                post_status: currentStatus,
                per_page: $('#qpe-filter-form select[name="per_page"]').val()
            };

            $.post(qgpe_vars.ajaxurl, filterData, function (response) {
                tableBody.css('opacity', '1');
                if (response && response.success) {
                    tableBody.html(response.data.rows);
                    $('#qpe-pagination-container').html(response.data.pagination || '');
                    $('#qpe-select-all').prop('checked', false);

                    if (response.data.total !== undefined) {
                        $('#qpe-bulk-filtered-count').text(response.data.total);
                    }

                    QPE.syncFooterButtons(currentStatus);
                    QPE.applyColumnVisibility(false);

                    if (response.data.counts) {
                        QPE.updateStatusCounts(response.data.counts);
                    }

                    if (typeof QPE.initPriceFormat === 'function') {
                        QPE.initPriceFormat();
                    }

                    if (QPE.undoStack) QPE.undoStack = [];
                    if (QPE.redoStack) QPE.redoStack = [];
                    if (typeof QPE.updateUndoRedoButtons === 'function') QPE.updateUndoRedoButtons();
                    if (typeof QPE.captureTableState === 'function') QPE.currentStateSnapshot = QPE.captureTableState();
                } else {
                    alert((response && response.data) || QPE.getI18n('js_server_error', 'Unable to load products.'));
                }
            }).fail(function () {
                tableBody.css('opacity', '1');
                alert(QPE.getI18n('js_server_error', 'Unable to reach the server. Please try again.'));
            });
        };

        $(document).ready(function () {
            if (!$('#qpe-sortable-table').length) {
                return;
            }

            QPE.applyColumnVisibility(true);
            QPE.applyToolVisibility(true);
            QPE.syncFooterButtons($('#qpe-post-status-field').val() || 'all');

            $(document).on('click', '.qpe-status-tab-btn', function (e) {
                e.preventDefault();
                var status = $(this).data('status');
                $('.qpe-status-tab-btn').removeClass('current');
                $(this).addClass('current');
                $('#qpe-post-status-field').val(status);
                QPE.fetchFilteredTable(1);
            });

            $(document).on('change', '#qpe-filter-form select', function (e) {
                e.preventDefault();
                QPE.fetchFilteredTable(1);
            });

            $(document).on('click', '.qpe-pagination a.page-numbers', function (e) {
                e.preventDefault();
                var href = $(this).attr('href') || '';
                var pageMatches = href.match(/page-(\d+)/) || href.match(/paged=(\d+)/) || href.match(/\/page\/(\d+)/) || href.match(/(\d+)/);
                var paged = pageMatches ? parseInt(pageMatches[1], 10) : 1;
                QPE.fetchFilteredTable(paged);
            });

            $(document).on('submit', '#qpe-filter-form', function (e) {
                e.preventDefault();
                QPE.fetchFilteredTable(1);
            });

            $(document).on('change', '#qpe-select-all', function () {
                $('.qpe-select-product').prop('checked', $(this).prop('checked'));
            });

            if ($.fn.resizable) {
                var resizeHandle = (typeof qgpe_vars !== 'undefined' && qgpe_vars.is_rtl) ? 'w' : 'e';
                $('#qpe-sortable-table th').resizable({
                    handles: resizeHandle,
                    start: function (e, ui) {
                        ui.element.css({ width: ui.element.width() });
                    }
                });
            }

            var qpeSearchTimer = null;
            $(document).on('keyup', '#qpe-table-quick-filter', function () {
                clearTimeout(qpeSearchTimer);
                qpeSearchTimer = setTimeout(function () {
                    QPE.fetchFilteredTable(1);
                }, 500);
            });

            $(document).on('click', '#qpe-toggle-cols-btn', function (e) {
                e.stopPropagation();
                $('#qpe-tools-dropdown').hide();
                $('#qpe-cols-dropdown').toggle();
            });

            $(document).on('click', '#qpe-toggle-tools-btn', function (e) {
                e.stopPropagation();
                $('#qpe-cols-dropdown').hide();
                $('#qpe-tools-dropdown').toggle();
            });

            $(document).on('click', function (e) {
                if (!$(e.target).closest('.qpe-column-toggle-wrap').length) {
                    $('#qpe-cols-dropdown, #qpe-tools-dropdown').hide();
                }
            });

            $(document).on('change', '.qpe-col-toggler', function () {
                QPE.applyColumnVisibility(false);
                QPE.saveColumnPrefs();
            });

            $(document).on('change', '.qpe-tool-toggler', function () {
                QPE.applyToolVisibility(false);
                QPE.saveToolPrefs();
            });

            // Expand / Collapse inline variation sub-rows inside the main table
            QPE.toggleVariationSubrows = function ($btn, forceExpand) {
                var productId = $btn.data('product-id');
                var $parentRow = $btn.closest('tr');
                var isExpanded = String($btn.attr('data-expanded')) === '1';

                if (forceExpand === true && isExpanded) {
                    return;
                }
                if (forceExpand === false && !isExpanded) {
                    return;
                }

                if (isExpanded) {
                    $('tr.qpe-variation-subrow[data-parent-id="' + productId + '"]').remove();
                    $btn.attr('data-expanded', '0').removeClass('is-expanded');
                    return;
                }

                $btn.prop('disabled', true).addClass('is-loading');
                $.post(qgpe_vars.ajaxurl, {
                    action: 'qgpe_get_variation_subrows',
                    nonce: qgpe_vars.save_nonce,
                    product_id: productId
                }, function (response) {
                    $btn.prop('disabled', false).removeClass('is-loading');
                    if (response && response.success && response.data && response.data.html) {
                        $('tr.qpe-variation-subrow[data-parent-id="' + productId + '"]').remove();
                        $parentRow.after(response.data.html);
                        $btn.attr('data-expanded', '1').addClass('is-expanded');
                        QPE.applyColumnVisibility(false);
                        if (typeof QPE.initPriceFormat === 'function') {
                            QPE.initPriceFormat();
                        }
                    }
                }).fail(function () {
                    $btn.prop('disabled', false).removeClass('is-loading');
                });
            };

            $(document).on('click', '.qpe-expand-vars-btn', function (e) {
                e.preventDefault();
                QPE.toggleVariationSubrows($(this));
            });

            $(document).on('click', '#qpe-expand-all-vars-btn', function (e) {
                e.preventDefault();
                var $btn = $(this);
                var expandAll = String($btn.attr('data-all-expanded')) !== '1';
                $('.qpe-expand-vars-btn').each(function () {
                    QPE.toggleVariationSubrows($(this), expandAll);
                });
                $btn.attr('data-all-expanded', expandAll ? '1' : '0');
                $btn.find('.qpe-expand-all-label').text(
                    expandAll
                        ? QPE.getI18n('btn_collapse_all_vars', 'Collapse Variations')
                        : QPE.getI18n('btn_expand_all_vars', 'Expand All Variations')
                );
            });
        });
    })(jQuery);
}
