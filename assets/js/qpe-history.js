var QPE = window.QPE || {};

(function ($) {
    'use strict';

    QPE.undoStack = [];
    QPE.redoStack = [];
    QPE.maxHistorySize = 20;
    QPE.isPerformingUndoRedo = false;
    QPE.activeInputTimer = null;
    QPE.currentStateSnapshot = [];

    // Capture current table inputs state (including SKU, status, brand, manage_stock)
    QPE.captureTableState = function () {
        var state = [];
        $('#qpe-sortable-table tbody tr').each(function () {
            var row = $(this);
            var pId = row.data('id');
            if (!pId) return;

            state.push({
                id: pId,
                title: row.find('.qpe-title').val(),
                sku: row.find('.qpe-sku').length ? row.find('.qpe-sku').val() : '',
                status: row.find('.qpe-status').length ? row.find('.qpe-status').val() : '',
                brand: row.find('.qpe-brand').length ? row.find('.qpe-brand').val() : '',
                reg_price: row.find('.qpe-regular-price').length ? row.find('.qpe-regular-price').val() : '',
                sale_price: row.find('.qpe-sale-price').length ? row.find('.qpe-sale-price').val() : '',
                stock: row.find('.qpe-stock').length ? row.find('.qpe-stock').val() : '',
                manage_stock: row.find('.qpe-manage-stock-checkbox').length ? row.find('.qpe-manage-stock-checkbox').prop('checked') : false,
                stock_status: row.find('.qpe-stock-status').length ? row.find('.qpe-stock-status').val() : '',
                password: row.find('.qpe-password').length ? row.find('.qpe-password').val() : '',
                weight: row.find('.qpe-weight').length ? row.find('.qpe-weight').val() : '',
                length: row.find('.qpe-length').length ? row.find('.qpe-length').val() : '',
                width: row.find('.qpe-width').length ? row.find('.qpe-width').val() : '',
                height: row.find('.qpe-height').length ? row.find('.qpe-height').val() : '',
                shipping_class: row.find('.qpe-shipping-class').length ? row.find('.qpe-shipping-class').val() : '',
                visibility: row.find('.qpe-visibility').length ? row.find('.qpe-visibility').val() : '',
                reviews: row.find('.qpe-reviews').length ? row.find('.qpe-reviews').prop('checked') : false,
                date: row.find('.qpe-date').length ? row.find('.qpe-date').val() : '',
                locked_discount: row.find('.qpe-locked-discount').length ? row.find('.qpe-locked-discount').val() : '',
                sale_date_from: row.find('.qpe-sale-date-from').length ? row.find('.qpe-sale-date-from').val() : '',
                sale_date_to: row.find('.qpe-sale-date-to').length ? row.find('.qpe-sale-date-to').val() : '',
                custom_meta: (function () {
                    var cm = {};
                    row.find('.qpe-custom-meta-input').each(function () {
                        var k = $(this).data('meta-key');
                        if (!k) return;
                        cm[k] = $(this).attr('type') === 'checkbox' ? $(this).prop('checked') : $(this).val();
                    });
                    return cm;
                })()
            });
        });
        return state;
    };

    // Apply state to table DOM with cell-specific visual feedback
    QPE.applyTableState = function (state) {
        QPE.isPerformingUndoRedo = true;
        state.forEach(function (item) {
            var row = $('#product-row-' + item.id);
            if (!row.length) return;

            var fields = [
                { el: row.find('.qpe-title'), val: item.title },
                { el: row.find('.qpe-sku'), val: item.sku },
                { el: row.find('.qpe-status'), val: item.status },
                { el: row.find('.qpe-brand'), val: item.brand },
                { el: row.find('.qpe-regular-price'), val: item.reg_price },
                { el: row.find('.qpe-sale-price'), val: item.sale_price },
                { el: row.find('.qpe-stock'), val: item.stock },
                { el: row.find('.qpe-stock-status'), val: item.stock_status },
                { el: row.find('.qpe-password'), val: item.password },
                { el: row.find('.qpe-weight'), val: item.weight },
                { el: row.find('.qpe-length'), val: item.length },
                { el: row.find('.qpe-width'), val: item.width },
                { el: row.find('.qpe-height'), val: item.height },
                { el: row.find('.qpe-shipping-class'), val: item.shipping_class },
                { el: row.find('.qpe-visibility'), val: item.visibility },
                { el: row.find('.qpe-date'), val: item.date },
                { el: row.find('.qpe-locked-discount'), val: item.locked_discount },
                { el: row.find('.qpe-sale-date-from'), val: item.sale_date_from },
                { el: row.find('.qpe-sale-date-to'), val: item.sale_date_to }
            ];

            fields.forEach(function (f) {
                if (f.el.length && f.el.val() !== f.val) {
                    f.el.val(f.val).addClass('qpe-cell-success');
                    setTimeout(function () { f.el.removeClass('qpe-cell-success'); }, 1500);
                }
            });

            if (item.custom_meta && typeof item.custom_meta === 'object') {
                $.each(item.custom_meta, function (mk, mv) {
                    var $mi = row.find('.qpe-custom-meta-input[data-meta-key="' + mk + '"]');
                    if (!$mi.length) return;
                    if ($mi.attr('type') === 'checkbox') {
                        if ($mi.prop('checked') !== !!mv) {
                            $mi.prop('checked', !!mv).addClass('qpe-cell-success');
                            setTimeout(function () { $mi.removeClass('qpe-cell-success'); }, 1500);
                        }
                    } else if ($mi.val() !== mv) {
                        $mi.val(mv).addClass('qpe-cell-success');
                        setTimeout(function () { $mi.removeClass('qpe-cell-success'); }, 1500);
                    }
                });
            }

            var ms = row.find('.qpe-manage-stock-checkbox');
            if (ms.length && ms.prop('checked') !== item.manage_stock) {
                ms.prop('checked', item.manage_stock).addClass('qpe-cell-success');
                row.find('.qpe-stock').prop('disabled', !item.manage_stock);
                setTimeout(function () { ms.removeClass('qpe-cell-success'); }, 1500);
            }

            var rev = row.find('.qpe-reviews');
            if (rev.length && rev.prop('checked') !== item.reviews) {
                rev.prop('checked', item.reviews).addClass('qpe-cell-success');
                setTimeout(function () { rev.removeClass('qpe-cell-success'); }, 1500);
            }
        });
        QPE.isPerformingUndoRedo = false;
        QPE.updateUndoRedoButtons();
    };

    QPE.updateUndoRedoButtons = function () {
        $('#qpe-undo-btn').prop('disabled', QPE.undoStack.length === 0);
        $('#qpe-redo-btn').prop('disabled', QPE.redoStack.length === 0);
    };

    /**
     * Immediately commit a programmatic batch table change (such as Excel Ctrl+V multi-cell paste)
     * into the client-side Undo/Redo history stack.
     */
    QPE.recordHistoryChange = function () {
        if (QPE.isPerformingUndoRedo) return;
        var newState = QPE.captureTableState();
        if (JSON.stringify(QPE.currentStateSnapshot) !== JSON.stringify(newState)) {
            QPE.undoStack.push(QPE.currentStateSnapshot);
            if (QPE.undoStack.length > QPE.maxHistorySize) {
                QPE.undoStack.shift();
            }
            QPE.redoStack = [];
            QPE.currentStateSnapshot = newState;
            QPE.updateUndoRedoButtons();
        }
    };

    QPE.performUndo = function () {
        if (QPE.undoStack.length === 0) return;
        $('#qpe-sortable-table input:focus, #qpe-sortable-table select:focus').blur();
        var currentState = QPE.captureTableState();
        QPE.redoStack.push(currentState);
        var previousState = QPE.undoStack.pop();
        QPE.applyTableState(previousState);
        QPE.currentStateSnapshot = QPE.captureTableState();
    };

    QPE.performRedo = function () {
        if (QPE.redoStack.length === 0) return;
        $('#qpe-sortable-table input:focus, #qpe-sortable-table select:focus').blur();
        var currentState = QPE.captureTableState();
        QPE.undoStack.push(currentState);
        var nextState = QPE.redoStack.pop();
        QPE.applyTableState(nextState);
        QPE.currentStateSnapshot = QPE.captureTableState();
    };

    $(document).ready(function () {
        if (!$('#qpe-sortable-table').length) {
            return;
        }

        QPE.currentStateSnapshot = QPE.captureTableState();

        $(document).on('focusin', '#qpe-sortable-table input, #qpe-sortable-table select', function () {
            QPE.currentStateSnapshot = QPE.captureTableState();
        });

        $(document).on('input change', '#qpe-sortable-table input:not(.qpe-select-product), #qpe-sortable-table select', function () {
            if (QPE.isPerformingUndoRedo) return;

            clearTimeout(QPE.activeInputTimer);
            QPE.activeInputTimer = setTimeout(function () {
                var newState = QPE.captureTableState();
                if (JSON.stringify(QPE.currentStateSnapshot) !== JSON.stringify(newState)) {
                    QPE.undoStack.push(QPE.currentStateSnapshot);
                    if (QPE.undoStack.length > QPE.maxHistorySize) {
                        QPE.undoStack.shift();
                    }
                    QPE.redoStack = [];
                    QPE.currentStateSnapshot = newState;
                    QPE.updateUndoRedoButtons();
                }
            }, 400);
        });

        $(document).on('mousedown', '#qpe-undo-btn, #qpe-redo-btn', function (e) { e.preventDefault(); });
        $('#qpe-undo-btn').on('click', function (e) { e.preventDefault(); QPE.performUndo(); });
        $('#qpe-redo-btn').on('click', function (e) { e.preventDefault(); QPE.performRedo(); });

        // Only intercept Ctrl+Z / Ctrl+Y when no modal is open and focus is not inside non-table inputs
        $(document).on('keydown', function (e) {
            if (!(e.ctrlKey || e.metaKey) || e.altKey) {
                return;
            }
            if ($('#qpe-full-modal').is(':visible') ||
                $('#qpe-quick-var-modal-overlay').is(':visible') ||
                $('#qpe-quick-cat-modal').is(':visible') ||
                $('#qpe-quick-brand-modal').is(':visible')) {
                return;
            }

            var $target = $(e.target);
            if ($target.is('input, textarea, select, [contenteditable="true"]') && !$target.closest('#qpe-sortable-table').length) {
                return;
            }

            var key = (e.key || '').toLowerCase();
            if (key === 'z') {
                if (e.shiftKey) {
                    if (QPE.redoStack.length > 0) {
                        e.preventDefault();
                        QPE.performRedo();
                    }
                } else if (QPE.undoStack.length > 0) {
                    e.preventDefault();
                    QPE.performUndo();
                }
            } else if (key === 'y' && QPE.redoStack.length > 0) {
                e.preventDefault();
                QPE.performRedo();
            }
        });
    });
})(jQuery);
