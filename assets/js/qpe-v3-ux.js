/**
 * QuickGrid v3.0 Core UX Controller
 *
 * Powers:
 * - Live Bulk Price Preview modal (dry-run before applying)
 * - Binded Editing (propagate cell edits across all checked rows)
 * - Saved Column & Filter Profiles (save / apply / delete)
 * - Bulk Set / Clear Featured Image
 * - Single-Product AI Generator inside Full Product Modal
 * - Tax Status, Tax Class & Backorders row save payload wiring
 */
(function ($) {
    'use strict';

    if (window.qgpeV3UxInitialized) {
        return;
    }
    window.qgpeV3UxInitialized = true;

    function getSelectedProductIds() {
        var ids = [];
        $('.qpe-select-product:checked').each(function () {
            var id = parseInt($(this).val(), 10) || parseInt($(this).closest('tr').data('id'), 10);
            if (id > 0) ids.push(id);
        });
        return ids;
    }

    // 1. Inject Tax Status, Tax Class & Backorders into row save payload
    $(document).on('qpe:collectRowPayload', function (e, row, data) {
        if (row.find('.qpe-tax-status').length) {
            data.tax_status = row.find('.qpe-tax-status').val();
        }
        if (row.find('.qpe-tax-class').length) {
            data.tax_class = row.find('.qpe-tax-class').val();
        }
        if (row.find('.qpe-backorders').length) {
            data.backorders = row.find('.qpe-backorders').val();
        }
    });

    // 2. Collapsible Advanced Filters Drawer
    $(document).on('click', '#qgpe-adv-filters-toggle', function () {
        $(this).toggleClass('is-open');
        $('#qgpe-adv-filters-drawer').slideToggle(140);
    });

    // 3. Per-field & Full-section AI Suggest buttons inside Full Product Edit Modal
    function flashAiField($el) {
        if (!$el || !$el.length) return;
        $el.addClass('qgpe-ai-filled-flash');
        setTimeout(function () { $el.removeClass('qgpe-ai-filled-flash'); }, 1100);
    }

    $(document).on('click', '.qgpe-ai-field-btn', function () {
        var $btn = $(this);
        var field = String($btn.data('ai-field') || 'all_copy');
        var pid = parseInt($('#qpe-modal-product-id').val(), 10) || 0;
        var title = $('#qpe-modal-title').val() || '';
        var sku = $('#qpe-modal-sku').val() || '';
        var focusKw = $('#qpe-seo-focuskw').val() || '';
        var shortDesc = $('#qpe-modal-short-desc').val() || '';
        var origHtml = $btn.html();

        $btn.prop('disabled', true).html('⏳ ...');
        $.post(qgpe_vars.ajaxurl, {
            action: 'qgpe_ai_generate_single',
            nonce: qgpe_vars.save_nonce,
            product_id: pid,
            field: field,
            title: title,
            sku: sku,
            focus_kw: focusKw,
            short_desc: shortDesc
        }, function (res) {
            $btn.prop('disabled', false).html(origHtml);
            if (!res || !res.success || !res.data) {
                alert((res && res.data) || 'AI generation failed. Check QuickGrid → Settings → AI & MCP.');
                return;
            }
            var d = res.data;

            if (d.title) {
                var $t = $('#qpe-modal-title');
                $t.val(d.title).trigger('input');
                flashAiField($t);
            }
            if (d.short_description) {
                var $short = $('#qpe-modal-short-desc');
                $short.val(d.short_description).trigger('input');
                if (typeof tinyMCE !== 'undefined' && tinyMCE.get('qpe-modal-short-desc')) {
                    tinyMCE.get('qpe-modal-short-desc').setContent(d.short_description);
                }
                flashAiField($short);
            }
            if (d.description) {
                var $desc = $('#qpe-modal-full-desc');
                $desc.val(d.description).trigger('input');
                if (typeof tinyMCE !== 'undefined' && tinyMCE.get('qpe-modal-full-desc')) {
                    tinyMCE.get('qpe-modal-full-desc').setContent(d.description);
                }
                flashAiField($desc);
            }
            if (d.seo_focuskw) {
                var $kw = $('#qpe-seo-focuskw');
                $kw.val(d.seo_focuskw).trigger('input');
                flashAiField($kw);
            }
            if (d.seo_title) {
                var $st = $('#qpe-seo-title');
                $st.val(d.seo_title).trigger('input');
                flashAiField($st);
            }
            if (d.seo_metadesc) {
                var $md = $('#qpe-seo-metadesc');
                $md.val(d.seo_metadesc).trigger('input');
                flashAiField($md);
            }
            if (d.specs && d.specs.length && $('#qpe-specs-container').length) {
                var $container = $('#qpe-specs-container');
                d.specs.forEach(function (sp) {
                    var keyEsc = $('<div/>').text(sp.key || '').html();
                    var valEsc = $('<div/>').text(sp.value || '').html();
                    $container.append(
                        '<div class="qpe-spec-row qgpe-ai-filled-flash" style="border-radius:8px; display:flex; gap:10px; align-items:center; margin-bottom:10px;">' +
                            '<span class="dashicons dashicons-menu qpe-drag-handle"></span>' +
                            '<div style="flex:1;"><input type="text" class="qpe-spec-key widefat" value="' + keyEsc + '" style="border-radius:8px;" /></div>' +
                            '<div style="flex:2; display:flex; align-items:center; gap:6px;"><input type="text" class="qpe-spec-val widefat" value="' + valEsc + '" style="flex:1; border-radius:8px;" /></div>' +
                            '<div style="display:flex; gap:6px; align-items:center;">' +
                                '<label style="font-size:11px; display:flex; align-items:center; gap:3px; cursor:pointer;"><input type="checkbox" class="qpe-spec-variation" value="yes" /> Var</label>' +
                                '<button type="button" class="qpe-remove-spec-btn" style="border-radius:6px;">&times;</button>' +
                            '</div>' +
                        '</div>'
                    );
                });
            }
        }).fail(function () {
            $btn.prop('disabled', false).html(origHtml);
            alert('Network error contacting AI provider.');
        });
    });

    // Trigger filter reload on Min/Max price change (debounced)
    var priceTimer = null;
    $(document).on('keyup change', '#qgpe-filter-min-price, #qgpe-filter-max-price', function () {
        clearTimeout(priceTimer);
        priceTimer = setTimeout(function () {
            if (window.QPE && QPE.fetchFilteredTable) {
                QPE.fetchFilteredTable(1);
            }
        }, 500);
    });

    // 7. Settings -> AI & MCP tab controls (enqueued cleanly without inline <script> tags)
    $(document).ready(function () {
        var $wrap = $('#qgpe-ai-mcp-settings-wrap');
        if (!$wrap.length) {
            return;
        }
        var nonce = $wrap.data('nonce') || '';
        var endpoint = (typeof qgpe_vars !== 'undefined' && qgpe_vars.ajaxurl) ? qgpe_vars.ajaxurl : window.ajaxurl;

        $('#qgpe-ai-provider-sel').on('change', function () {
            $('#qgpe-ai-custom-url-wrap').toggle($(this).val() === 'custom');
        });
        $('#qgpe-copy-mcp-url').on('click', function () {
            if (navigator.clipboard) navigator.clipboard.writeText($('#qgpe-mcp-endpoint-url').val());
            $(this).text('✓');
        });
        $('#qgpe-copy-mcp-token').on('click', function () {
            if (navigator.clipboard) navigator.clipboard.writeText($('#qgpe-mcp-new-token-val').val());
            $(this).text('✓');
        });
        $('#qgpe-mcp-enable-toggle').on('change', function () {
            $.post(endpoint, {
                action: 'qgpe_mcp_manage_token',
                nonce: nonce,
                op: 'toggle',
                enabled: $(this).is(':checked') ? 'yes' : 'no'
            }, function () {
                window.location.reload();
            });
        });
        $('#qgpe-mcp-gen-btn').on('click', function () {
            var $btn = $(this).prop('disabled', true);
            $.post(endpoint, { action: 'qgpe_mcp_manage_token', nonce: nonce, op: 'generate' }, function (res) {
                $btn.prop('disabled', false);
                if (res && res.success && res.data && res.data.token) {
                    $('#qgpe-mcp-new-token-val').val(res.data.token);
                    $('#qgpe-mcp-new-token-box').slideDown(150);
                    $('#qgpe-mcp-enable-toggle').prop('checked', true);
                    var cfgText = $('#qgpe-mcp-config-json').val().replace('YOUR_QUICKGRID_MCP_TOKEN', res.data.token);
                    $('#qgpe-mcp-config-json').val(cfgText);
                }
            });
        });
        $('#qgpe-mcp-revoke-btn').on('click', function () {
            if (!window.confirm('Revoke current MCP token? Connected AI clients will lose access immediately.')) {
                return;
            }
            $.post(endpoint, { action: 'qgpe_mcp_manage_token', nonce: nonce, op: 'revoke' }, function () {
                window.location.reload();
            });
        });
        $('#qgpe-ai-test-btn').on('click', function () {
            var $st = $('#qgpe-ai-test-status').css('color', '#475569').text('Testing...');
            $.post(endpoint, { action: 'qgpe_ai_test_connection', nonce: nonce }, function (res) {
                if (res && res.success) {
                    $st.css('color', '#16a34a').text('✓ ' + res.data.message);
                } else {
                    $st.css('color', '#dc2626').text('✕ ' + (res && res.data ? res.data : 'Connection failed'));
                }
            });
        });
    });
})(jQuery);
