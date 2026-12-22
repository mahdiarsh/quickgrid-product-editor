(function ($) {
    'use strict';

    if (window.qpeBarcodeLabelsInitialized) {
        return;
    }
    window.qpeBarcodeLabelsInitialized = true;

    function getSelectedIds() {
        var ids = [];
        $('.qpe-select-product:checked').each(function () {
            var id = parseInt($(this).val(), 10);
            if (id > 0) ids.push(id);
        });
        return ids;
    }

    function showStatus(msg, isError) {
        $('#qpe-bc-status-box')
            .css({
                background: isError ? '#fef2f2' : '#f0fdf4',
                border: '1px solid ' + (isError ? '#fecaca' : '#86efac'),
                color: isError ? '#991b1b' : '#166534'
            })
            .text(msg)
            .fadeIn(150);
    }

    function updateSkuPreview() {
        var tpl = ($('#qpe-sku-pattern').val() || '{CAT}-{ID}-{ATTR}').trim();
        var caseMode = $('#qpe-sku-case').val() || 'upper';
        var sample = tpl
            .replace(/\{CAT\}/g, 'SHOE')
            .replace(/\{ID\}/g, '1042')
            .replace(/\{PID\}/g, '1040')
            .replace(/\{SLUG\}/g, 'RUNNER')
            .replace(/\{ATTR\}/g, 'BLK-42')
            .replace(/\{RAND\}/g, '4821')
            .replace(/-{2,}/g, '-')
            .replace(/^-|-$/g, '');
        if (caseMode === 'lower') sample = sample.toLowerCase();
        else sample = sample.toUpperCase();
        $('#qpe-sku-pattern-preview').text(sample || 'SKU-1042');
    }

    $(document).ready(function () {
        $(document).on('click', '#qpe-open-barcode-modal-btn', function () {
            $('#qpe-bc-status-box').hide();
            updateSkuPreview();
            $('#qpe-barcode-modal').css('display', 'flex');
        });

        $(document).on('click', '.qpe-barcode-modal-close', function () {
            $('#qpe-barcode-modal').hide();
        });

        $(document).on('click', '.qpe-bc-tab-btn', function () {
            var tab = $(this).data('tab');
            $('.qpe-bc-tab-btn').removeClass('button-primary').addClass('button-secondary');
            $(this).removeClass('button-secondary').addClass('button-primary');
            $('.qpe-bc-panel').hide();
            $('#qpe-bc-panel-' + tab).show();
            $('#qpe-bc-status-box').hide();
        });

        $(document).on('input change', '#qpe-sku-pattern, #qpe-sku-case', updateSkuPreview);

        $(document).on('change', '#qpe-lbl-copies-mode', function () {
            $('#qpe-lbl-copies').prop('disabled', $(this).val() === 'stock');
        });

        $(document).on('click', '#qpe-run-generate-barcodes-btn', function () {
            var ids = getSelectedIds();
            if (!ids.length) {
                showStatus((window.qgpe_vars && qgpe_vars.i18n && qgpe_vars.i18n.msg_select_at_least_one) || 'Please select at least one product row.', true);
                return;
            }
            var $btn = $(this);
            $btn.prop('disabled', true);
            $.post(qgpe_vars.ajaxurl, {
                action: 'qgpe_generate_barcodes',
                nonce: qgpe_vars.barcode_nonce,
                product_ids: ids,
                prefix: $('#qpe-bc-prefix').val() || '200',
                include_vars: $('#qpe-bc-include-vars').is(':checked') ? 1 : 0,
                overwrite: $('#qpe-bc-overwrite').is(':checked') ? 1 : 0,
                copy_to_sku: $('#qpe-bc-copy-to-sku').is(':checked') ? 1 : 0
            }, function (res) {
                $btn.prop('disabled', false);
                if (res && res.success) {
                    showStatus(res.data.message || 'Done!', false);
                    if (res.data && res.data.items) {
                        $.each(res.data.items, function (pid, newGtin) {
                            $('#product-row-' + pid).find('.qpe-gtin').val(newGtin);
                        });
                    }
                    if (res.data && res.data.sku_items) {
                        $.each(res.data.sku_items, function (pid, newSku) {
                            $('#product-row-' + pid).find('.qpe-sku').val(newSku);
                        });
                    }
                } else {
                    showStatus((res && res.data) || 'Error generating barcodes.', true);
                }
            }).fail(function () {
                $btn.prop('disabled', false);
                showStatus('Server error.', true);
            });
        });

        $(document).on('click', '#qpe-run-generate-skus-btn', function () {
            var ids = getSelectedIds();
            if (!ids.length) {
                showStatus((window.qgpe_vars && qgpe_vars.i18n && qgpe_vars.i18n.msg_select_at_least_one) || 'Please select at least one product row.', true);
                return;
            }
            var $btn = $(this);
            $btn.prop('disabled', true);
            $.post(qgpe_vars.ajaxurl, {
                action: 'qgpe_generate_skus',
                nonce: qgpe_vars.barcode_nonce,
                product_ids: ids,
                pattern: $('#qpe-sku-pattern').val() || '{CAT}-{ID}-{ATTR}',
                case_mode: $('#qpe-sku-case').val() || 'upper',
                include_vars: $('#qpe-sku-include-vars').is(':checked') ? 1 : 0,
                overwrite: $('#qpe-sku-overwrite').is(':checked') ? 1 : 0
            }, function (res) {
                $btn.prop('disabled', false);
                if (res && res.success) {
                    showStatus(res.data.message || 'Done!', false);
                    if (res.data && res.data.items) {
                        $.each(res.data.items, function (pid, newSku) {
                            $('#product-row-' + pid).find('.qpe-sku').val(newSku);
                        });
                    }
                } else {
                    showStatus((res && res.data) || 'Error generating SKUs.', true);
                }
            }).fail(function () {
                $btn.prop('disabled', false);
                showStatus('Server error.', true);
            });
        });

        $(document).on('click', '#qpe-open-print-labels-btn', function () {
            var ids = getSelectedIds();
            if (!ids.length) {
                showStatus((window.qgpe_vars && qgpe_vars.i18n && qgpe_vars.i18n.msg_select_at_least_one) || 'Please select at least one product row.', true);
                return;
            }
            var params = $.param({
                page: 'quickgrid-main',
                qgpe_print_labels: 1,
                _wpnonce: qgpe_vars.barcode_nonce,
                ids: ids.join(','),
                size: $('#qpe-lbl-size').val() || '50x30',
                copies_mode: $('#qpe-lbl-copies-mode').val() || 'fixed',
                copies: $('#qpe-lbl-copies').val() || 1,
                show_store: $('#qpe-lbl-show-store').is(':checked') ? 1 : 0,
                show_title: $('#qpe-lbl-show-title').is(':checked') ? 1 : 0,
                show_price: $('#qpe-lbl-show-price').is(':checked') ? 1 : 0,
                show_sku: $('#qpe-lbl-show-sku').is(':checked') ? 1 : 0,
                include_vars: $('#qpe-lbl-include-vars').is(':checked') ? 1 : 0,
                auto_ean: $('#qpe-lbl-auto-ean').is(':checked') ? 1 : 0,
                prefix: $('#qpe-bc-prefix').val() || '200'
            });
            window.open(qgpe_vars.admin_url + 'admin.php?' + params, '_blank', 'noopener');
        });

        /* ==================================================================
           SINGLE PRODUCT INSTANT BARCODE PREVIEW POPUP (PURE JS SVG EAN-13)
           ================================================================== */
        var EAN_L = ['0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011'];
        var EAN_G = ['0100111', '0110011', '0011011', '0100001', '0011101', '0111001', '0000101', '0010001', '0001001', '0010111'];
        var EAN_R = ['1110010', '1100110', '1101100', '1000010', '1011100', '1001110', '1010000', '1000100', '1001000', '1110100'];
        var EAN_PARITY = ['LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG', 'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL'];

        function isValidEan13(code) {
            var c = String(code || '').replace(/\D/g, '');
            if (c.length !== 13) return false;
            var sum = 0;
            for (var i = 0; i < 12; i++) {
                var d = parseInt(c.charAt(i), 10);
                sum += (i % 2 === 0) ? d : (d * 3);
            }
            var check = (10 - (sum % 10)) % 10;
            return check === parseInt(c.charAt(12), 10);
        }

        function renderEan13Svg(code, barH) {
            var c = String(code || '').replace(/\D/g, '');
            if (c.length !== 13) return '';
            barH = barH || 66;
            var parity = EAN_PARITY[parseInt(c.charAt(0), 10)];
            var bits = '101';
            for (var i = 1; i <= 6; i++) {
                var d = parseInt(c.charAt(i), 10);
                bits += (parity.charAt(i - 1) === 'G') ? EAN_G[d] : EAN_L[d];
            }
            bits += '01010';
            for (var j = 7; j <= 12; j++) {
                bits += EAN_R[parseInt(c.charAt(j), 10)];
            }
            bits += '101';

            var modW = 2;
            var quiet = 18;
            var guardExtra = 9;
            var totalW = (bits.length * modW) + (quiet * 2);
            var totalH = barH + 22;
            var rects = '';
            for (var b = 0; b < bits.length; b++) {
                if (bits.charAt(b) === '1') {
                    var isGuard = (b < 3 || (b >= 45 && b < 50) || b >= 92);
                    var h = isGuard ? (barH + guardExtra) : barH;
                    rects += '<rect x="' + (quiet + b * modW) + '" y="4" width="' + modW + '" height="' + h + '" fill="#000"/>';
                }
            }
            var textY = barH + 18;
            var g1 = c.charAt(0);
            var g2 = c.substring(1, 7);
            var g3 = c.substring(7, 13);
            return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + totalW + ' ' + totalH + '" width="' + Math.round(totalW * 1.15) + '" height="' + Math.round(totalH * 1.15) + '" style="max-width:100%;height:auto;display:block;background:#fff;">'
                + '<rect width="100%" height="100%" fill="#fff"/>'
                + rects
                + '<text x="' + (quiet - 11) + '" y="' + textY + '" font-family="monospace" font-size="13" font-weight="700" fill="#000">' + g1 + '</text>'
                + '<text x="' + (quiet + 24 * modW) + '" y="' + textY + '" text-anchor="middle" font-family="monospace" font-size="13" font-weight="700" fill="#000" letter-spacing="1.8">' + g2 + '</text>'
                + '<text x="' + (quiet + 71 * modW) + '" y="' + textY + '" text-anchor="middle" font-family="monospace" font-size="13" font-weight="700" fill="#000" letter-spacing="1.8">' + g3 + '</text>'
                + '</svg>';
        }

        var activeSingleBc = { id: 0, code: '', svg: '' };

        function renderSingleBarcodePopup(pid, title, sku, code) {
            var isFa = (window.qgpe_vars && qgpe_vars.language === 'fa_IR');
            var clean = String(code || '').trim();
            var digits = clean.replace(/\D/g, '');
            activeSingleBc = { id: pid, code: clean, svg: '' };

            $('#qpe-single-bc-title').text(title || ('#' + pid));
            $('#qpe-single-bc-meta').text('ID #' + pid + (sku ? ('  •  SKU: ' + sku) : ''));

            if (!clean) {
                $('#qpe-single-bc-svg-box').html('<div style="color:#64748b; font-size:13px; padding:12px;">' + (isFa ? 'این محصول هنوز بارکد ندارد.' : 'This product does not have a barcode yet.') + '</div>');
                $('#qpe-single-bc-badge')
                    .css({ background: '#fef3c7', color: '#92400e', border: '1px solid #fde68a' })
                    .text(isFa ? 'برای ساخت بارکد استاندارد روی دکمه زیر کلیک کنید' : 'Click Generate below to create a valid EAN-13 barcode');
                $('#qpe-single-bc-gen-btn').show();
                $('#qpe-single-bc-download-btn, #qpe-single-bc-copy-btn').hide();
            } else if (digits.length === 13 && isValidEan13(digits)) {
                var svg = renderEan13Svg(digits, 68);
                activeSingleBc.code = digits;
                activeSingleBc.svg = svg;
                $('#qpe-single-bc-svg-box').html(svg);
                $('#qpe-single-bc-badge')
                    .css({ background: '#f0fdf4', color: '#166534', border: '1px solid #bbf7d0' })
                    .text(isFa ? '✓ بارکد استاندارد EAN-13 معتبر (آماده اسکن)' : '✓ Valid GS1 EAN-13 Barcode (Scanner Ready)');
                $('#qpe-single-bc-gen-btn').hide();
                $('#qpe-single-bc-download-btn, #qpe-single-bc-copy-btn').show();
            } else {
                $('#qpe-single-bc-svg-box').html('<div style="font-family:monospace; font-size:20px; font-weight:700; letter-spacing:2px; color:#0f172a;">' + $('<div>').text(clean).html() + '</div>');
                $('#qpe-single-bc-badge')
                    .css({ background: '#fff7ed', color: '#9a3412', border: '1px solid #fed7aa' })
                    .text(isFa ? 'کد فعلی فرمت ۱۳ رقمی EAN-13 معتبر ندارد (GTIN/کد دلخواه)' : 'Current value is not a valid 13-digit EAN-13 (custom GTIN/UPC)');
                $('#qpe-single-bc-gen-btn').show();
                $('#qpe-single-bc-download-btn').hide();
                $('#qpe-single-bc-copy-btn').show();
            }

            $('#qpe-single-barcode-popup').css('display', 'flex');
        }

        $(document).on('click', '.qpe-view-barcode-btn', function () {
            var $row = $(this).closest('tr');
            var pid = parseInt($(this).data('id') || $row.data('id'), 10);
            if (!pid) return;
            var code = $row.find('.qpe-gtin').val() || '';
            var sku = $row.find('.qpe-sku').val() || '';
            var title = $row.find('.qpe-title').length
                ? $row.find('.qpe-title').val()
                : ($row.find('.qpe-var-subrow-label strong').text() || ('#' + pid));
            renderSingleBarcodePopup(pid, title, sku, code);
        });

        $(document).on('click', '.qpe-single-bc-close', function () {
            $('#qpe-single-barcode-popup').hide();
        });

        $(document).on('click', '#qpe-single-barcode-popup', function (e) {
            if (e.target === this) {
                $(this).hide();
            }
        });

        $(document).on('keydown', function (e) {
            if (e.key === 'Escape' && $('#qpe-single-barcode-popup').is(':visible')) {
                $('#qpe-single-barcode-popup').hide();
            }
        });

        $(document).on('click', '#qpe-single-bc-gen-btn', function () {
            if (!activeSingleBc.id) return;
            var $btn = $(this);
            $btn.prop('disabled', true);
            $.post(qgpe_vars.ajaxurl, {
                action: 'qgpe_generate_barcodes',
                nonce: qgpe_vars.barcode_nonce,
                product_ids: [activeSingleBc.id],
                prefix: $('#qpe-bc-prefix').val() || (qgpe_vars.language === 'fa_IR' ? '626' : '200'),
                include_vars: 0,
                overwrite: 1,
                copy_to_sku: 0
            }, function (res) {
                $btn.prop('disabled', false);
                if (res && res.success && res.data && res.data.items && res.data.items[activeSingleBc.id]) {
                    var newCode = res.data.items[activeSingleBc.id];
                    var $row = $('#product-row-' + activeSingleBc.id);
                    $row.find('.qpe-gtin').val(newCode);
                    var sku = $row.find('.qpe-sku').val() || '';
                    var title = $row.find('.qpe-title').length
                        ? $row.find('.qpe-title').val()
                        : ($row.find('.qpe-var-subrow-label strong').text() || ('#' + activeSingleBc.id));
                    renderSingleBarcodePopup(activeSingleBc.id, title, sku, newCode);
                }
            }).fail(function () {
                $btn.prop('disabled', false);
            });
        });

        $(document).on('click', '#qpe-single-bc-print-btn', function () {
            if (!activeSingleBc.id) return;
            var params = $.param({
                page: 'quickgrid-main',
                qgpe_print_labels: 1,
                _wpnonce: qgpe_vars.barcode_nonce,
                ids: String(activeSingleBc.id),
                size: $('#qpe-lbl-size').val() || '50x30',
                copies_mode: 'fixed',
                copies: 1,
                show_store: 1,
                show_title: 1,
                show_price: 1,
                show_sku: 1,
                include_vars: 0,
                auto_ean: 1,
                prefix: $('#qpe-bc-prefix').val() || (qgpe_vars.language === 'fa_IR' ? '626' : '200')
            });
            window.open(qgpe_vars.admin_url + 'admin.php?' + params, '_blank', 'noopener');
        });

        $(document).on('click', '#qpe-single-bc-download-btn', function () {
            if (!activeSingleBc.svg || !activeSingleBc.code) return;
            var blob = new Blob([activeSingleBc.svg], { type: 'image/svg+xml;charset=utf-8' });
            var url = URL.createObjectURL(blob);
            var a = document.createElement('a');
            a.href = url;
            a.download = 'barcode-' + activeSingleBc.code + '.svg';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            setTimeout(function () { URL.revokeObjectURL(url); }, 500);
        });

        $(document).on('click', '#qpe-single-bc-copy-btn', function () {
            if (!activeSingleBc.code) return;
            var $btn = $(this);
            var origText = $btn.html();
            var isFa = (window.qgpe_vars && qgpe_vars.language === 'fa_IR');
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(activeSingleBc.code);
            } else {
                var tmp = $('<input>').val(activeSingleBc.code).appendTo('body').select();
                document.execCommand('copy');
                tmp.remove();
            }
            $btn.text(isFa ? '✓ کپی شد' : '✓ Copied');
            setTimeout(function () { $btn.html(origText); }, 1400);
        });

        /* ==================================================================
           SINGLE PRODUCT INSTANT QR CODE POPUP (OFFLINE SVG + PNG + PRINT)
           ================================================================== */
        var activeSingleQr = { id: 0, title: '', url: '', encodedUrl: '', svg: '' };

        function openSingleQrPopup(pid, title, sku, url) {
            var cleanUrl = String(url || '').trim();
            if (!cleanUrl && window.qgpe_vars && qgpe_vars.site_url) {
                cleanUrl = qgpe_vars.site_url.replace(/\/+$/, '') + '/?p=' + pid;
            }

            // If UTF-8 permalink exceeds QR v10 capacity (~260 bytes), encode clean WordPress shortlink
            var encodedUrl = cleanUrl;
            if (window.QPEQrMini && typeof QPEQrMini.utf8Length === 'function' && QPEQrMini.utf8Length(cleanUrl) > 260 && window.qgpe_vars && qgpe_vars.site_url) {
                encodedUrl = qgpe_vars.site_url.replace(/\/+$/, '') + '/?p=' + pid;
            }

            var svg = (window.QPEQrMini && typeof QPEQrMini.renderSvg === 'function')
                ? QPEQrMini.renderSvg(encodedUrl, 204)
                : '';

            activeSingleQr = { id: pid, title: title || ('#' + pid), url: cleanUrl, encodedUrl: encodedUrl, svg: svg };

            $('#qpe-single-qr-title').text(activeSingleQr.title);
            $('#qpe-single-qr-meta').text('ID #' + pid + (sku ? ('  •  SKU: ' + sku) : ''));
            $('#qpe-single-qr-svg-box').html(svg || '<span style="color:#991b1b;">QR generator unavailable</span>');
            $('#qpe-single-qr-url-link').attr('href', cleanUrl).text(cleanUrl).attr('title', cleanUrl);
            $('#qpe-single-qr-popup').css('display', 'flex');
        }

        $(document).on('click', '.qpe-view-qr-btn', function () {
            var $row = $(this).closest('tr');
            var pid = parseInt($(this).data('id') || $row.data('id'), 10);
            if (!pid) return;
            var url = $(this).attr('data-url') || '';
            var sku = $row.find('.qpe-sku').val() || '';
            var title = $row.find('.qpe-title').length
                ? $row.find('.qpe-title').val()
                : ($row.find('.qpe-var-subrow-label strong').text() || ('#' + pid));
            openSingleQrPopup(pid, title, sku, url);
        });

        $(document).on('click', '.qpe-single-qr-close', function () {
            $('#qpe-single-qr-popup').hide();
        });

        $(document).on('click', '#qpe-single-qr-popup', function (e) {
            if (e.target === this) {
                $(this).hide();
            }
        });

        $(document).on('keydown', function (e) {
            if (e.key === 'Escape' && $('#qpe-single-qr-popup').is(':visible')) {
                $('#qpe-single-qr-popup').hide();
            }
        });

        $(document).on('click', '#qpe-single-qr-svg-btn', function () {
            if (!activeSingleQr.svg) return;
            var blob = new Blob([activeSingleQr.svg], { type: 'image/svg+xml;charset=utf-8' });
            var url = URL.createObjectURL(blob);
            var a = document.createElement('a');
            a.href = url;
            a.download = 'qr-product-' + activeSingleQr.id + '.svg';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            setTimeout(function () { URL.revokeObjectURL(url); }, 500);
        });

        $(document).on('click', '#qpe-single-qr-png-btn', function () {
            if (!activeSingleQr.svg) return;
            var svgBlob = new Blob([activeSingleQr.svg], { type: 'image/svg+xml;charset=utf-8' });
            var url = URL.createObjectURL(svgBlob);
            var img = new Image();
            img.onload = function () {
                var size = 512;
                var canvas = document.createElement('canvas');
                canvas.width = size;
                canvas.height = size;
                var ctx = canvas.getContext('2d');
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, size, size);
                ctx.imageSmoothingEnabled = false;
                ctx.drawImage(img, 0, 0, size, size);
                URL.revokeObjectURL(url);
                var a = document.createElement('a');
                a.href = canvas.toDataURL('image/png');
                a.download = 'qr-product-' + activeSingleQr.id + '.png';
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
            };
            img.src = url;
        });

        $(document).on('click', '#qpe-single-qr-print-btn', function () {
            if (!activeSingleQr.svg) return;
            var w = window.open('', '_blank', 'width=480,height=560');
            if (!w) return;
            var safeTitle = $('<div>').text(activeSingleQr.title).html();
            var safeUrl = $('<div>').text(activeSingleQr.url).html();
            w.document.open();
            w.document.write('<!doctype html><html><head><meta charset="utf-8"><title>QR #' + activeSingleQr.id + '</title>' +
                '<style>body{font-family:Tahoma,Arial,sans-serif;text-align:center;padding:28px;color:#0f172a;} .card{display:inline-block;border:1.5px solid #cbd5e1;border-radius:14px;padding:20px 24px;max-width:340px;} h2{font-size:16px;margin:0 0 12px;} .url{font-size:11px;color:#475569;word-break:break-all;margin-top:10px;direction:ltr;} @media print{button{display:none;}}</style></head>' +
                '<body><div class="card"><h2>' + safeTitle + '</h2>' + activeSingleQr.svg + '<div class="url">' + safeUrl + '</div></div>' +
                '<script>window.onload=function(){window.print();};<\/script></body></html>');
            w.document.close();
        });

        $(document).on('click', '#qpe-single-qr-copy-btn', function () {
            if (!activeSingleQr.url) return;
            var $btn = $(this);
            var origText = $btn.html();
            var copiedTxt = (window.qgpe_vars && qgpe_vars.i18n && qgpe_vars.i18n.qr_copied) || '✓ Copied';
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(activeSingleQr.url);
            } else {
                var tmp = $('<input>').val(activeSingleQr.url).appendTo('body').select();
                document.execCommand('copy');
                tmp.remove();
            }
            $btn.text(copiedTxt);
            setTimeout(function () { $btn.html(origText); }, 1400);
        });
    });
})(jQuery);
