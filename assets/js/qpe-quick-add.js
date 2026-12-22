var QPE = window.QPE || {};

if (!window.qpeQuickAddInitialized) {
    window.qpeQuickAddInitialized = true;

    (function ($) {
        'use strict';

        $(document).ready(function () {
            // QUICK ADD BRAND MODAL HANDLERS
            $(document).on('click', '#qpe-add-brand-quick-btn', function (e) {
                e.preventDefault();
                e.stopPropagation();
                $('#qpe-quick-brand-name').val('');
                $('#qpe-quick-brand-modal').css('display', 'flex');
                $('#qpe-quick-brand-name').focus();
            });

            $(document).on('click', '.qpe-quick-brand-close', function (e) {
                e.preventDefault();
                e.stopPropagation();
                $('#qpe-quick-brand-modal').hide();
            });

            $(document).on('click', '#qpe-save-quick-brand-btn', function (e) {
                e.preventDefault();
                e.stopPropagation();
                var brandName = $.trim($('#qpe-quick-brand-name').val());

                if (!brandName) {
                    alert(QPE.getI18n('js_prompt_brand', 'Please enter a brand name.'));
                    return;
                }

                var btn = $(this);
                var submitLabel = QPE.getI18n('quick_brand_submit_btn', 'Add Brand');
                btn.prop('disabled', true).html('<span class="qpe-spinner" style="border-top-color:#fff;"></span> ' + QPE.escapeHtml(QPE.getI18n('js_adding_text', 'Adding...')));

                $.post(qgpe_vars.ajaxurl, {
                    action: 'qgpe_add_brand',
                    nonce: qgpe_vars.modal_nonce,
                    brand_name: brandName
                }, function (response) {
                    btn.prop('disabled', false).text(submitLabel);

                    if (response && response.success) {
                        $('#qpe-quick-brand-modal').hide();
                        var $select = $('#qpe-modal-brand');
                        if (!$select.find('option[value="' + parseInt(response.data.term_id, 10) + '"]').length) {
                            $select.append($('<option>', {
                                value: parseInt(response.data.term_id, 10),
                                text: response.data.name
                            }));
                        }
                        $select.val(parseInt(response.data.term_id, 10));
                    } else {
                        alert((response && response.data) || QPE.getI18n('js_server_error', 'Error adding brand.'));
                    }
                }).fail(function () {
                    btn.prop('disabled', false).text(submitLabel);
                    alert(QPE.getI18n('js_server_error', 'Unable to reach the server. Please try again.'));
                });
            });

            // QUICK ADD CATEGORY MODAL HANDLERS
            $(document).on('click', '#qpe-add-cat-quick-btn', function (e) {
                e.preventDefault();
                e.stopPropagation();
                $('#qpe-quick-cat-name').val('');
                $('#qpe-quick-cat-parent').val('0');
                $('#qpe-quick-cat-modal').css('display', 'flex');
                $('#qpe-quick-cat-name').focus();
            });

            $(document).on('click', '.qpe-quick-cat-close', function (e) {
                e.preventDefault();
                e.stopPropagation();
                $('#qpe-quick-cat-modal').hide();
            });

            $(document).on('click', '#qpe-save-quick-cat-btn', function (e) {
                e.preventDefault();
                e.stopPropagation();
                var catName = $.trim($('#qpe-quick-cat-name').val());
                var parentId = $('#qpe-quick-cat-parent').val();

                if (!catName) {
                    alert(QPE.getI18n('js_prompt_cat', 'Please enter a category name.'));
                    return;
                }

                var btn = $(this);
                var submitLabel = QPE.getI18n('quick_cat_submit_btn', 'Add Category');
                btn.prop('disabled', true).html('<span class="qpe-spinner" style="border-top-color:#fff;"></span> ' + QPE.escapeHtml(QPE.getI18n('js_adding_text', 'Adding...')));

                $.post(qgpe_vars.ajaxurl, {
                    action: 'qgpe_add_category',
                    nonce: qgpe_vars.modal_nonce,
                    cat_name: catName,
                    parent_id: parentId
                }, function (response) {
                    btn.prop('disabled', false).text(submitLabel);

                    if (response && response.success) {
                        $('#qpe-quick-cat-modal').hide();

                        var termId = parseInt(response.data.term_id, 10) || 0;
                        var hasParent = (parseInt(response.data.parent_id, 10) || 0) > 0;
                        var prefix = hasParent ? '— ' : '';

                        var $item = $('<div>', {
                            'class': 'qpe-cat-item',
                            css: {
                                display: 'flex',
                                alignItems: 'center',
                                gap: '6px',
                                marginBottom: '4px',
                                paddingInlineStart: hasParent ? '14px' : '0px'
                            }
                        });
                        $item.append($('<input>', {
                            type: 'checkbox',
                            'class': 'qpe-modal-cat-checkbox',
                            value: termId,
                            checked: true
                        }));
                        $item.append($('<span>', {
                            css: { fontSize: '12px', color: '#334155' },
                            text: prefix + response.data.name
                        }));

                        $('#qpe-categories-list-box').prepend($item);
                        $('#qpe-quick-cat-parent').append($('<option>', {
                            value: termId,
                            text: response.data.name
                        }));
                    } else {
                        alert((response && response.data) || QPE.getI18n('js_server_error', 'Error adding category.'));
                    }
                }).fail(function () {
                    btn.prop('disabled', false).text(submitLabel);
                    alert(QPE.getI18n('js_server_error', 'Unable to reach the server. Please try again.'));
                });
            });
        });
    })(jQuery);
}
