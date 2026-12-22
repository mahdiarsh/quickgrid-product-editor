var QPE = window.QPE || {};

if (!window.qpeModalInitialized) {
    window.qpeModalInitialized = true;

    (function ($) {
        'use strict';

        var seoModalInterval = null;
        var $activeColorTargetInput = null;
        var seoTitleUserEdited = false;
        var seoDescUserEdited = false;

        /**
         * Safely append a new tag chip using jQuery DOM construction (XSS-safe).
         */
        QPE.addTagChip = function (tagText) {
            tagText = String(tagText || '').replace(/,|،/g, '').trim();
            if (tagText === '') return;

            var exists = false;
            $('.qpe-tag-chip').each(function () {
                if (String($(this).attr('data-tag') || '').toLowerCase() === tagText.toLowerCase()) {
                    exists = true;
                }
            });

            if (!exists) {
                var $chip = $('<span>', {
                    'class': 'qpe-tag-chip',
                    'data-tag': tagText,
                    css: {
                        background: '#e2e8f0',
                        color: '#334155',
                        padding: '2px 8px',
                        borderRadius: '4px',
                        fontSize: '11px',
                        display: 'inline-flex',
                        alignItems: 'center',
                        gap: '4px',
                        margin: '2px'
                    }
                });
                $chip.append(document.createTextNode(tagText + ' '));
                $chip.append($('<span>', {
                    'class': 'qpe-tag-chip-remove',
                    css: { cursor: 'pointer', fontWeight: 'bold' },
                    html: '&times;'
                }));
                $chip.insertBefore('#qpe-tag-input-field');
            }
            $('#qpe-tag-input-field').val('');
        };

        /**
         * Compute the Cartesian product across multiple attribute arrays.
         * Example: [ {key:'Color', vals:['Red','Blue']}, {key:'Size', vals:['S','M']} ]
         * -> [ {Color:'Red', Size:'S'}, {Color:'Red', Size:'M'}, ... ]
         */
        function cartesianProductAttributes(attrDefs) {
            var results = [{}];
            attrDefs.forEach(function (def) {
                var next = [];
                results.forEach(function (combo) {
                    def.values.forEach(function (val) {
                        var copy = $.extend({}, combo);
                        copy[def.key] = val;
                        next.push(copy);
                    });
                });
                results = next;
            });
            return results;
        }

        /**
         * Update the variation counter badge & empty message visibility.
         */
        function refreshVariationCounter() {
            var count = $('#qpe-variations-list-container').children('.qpe-variation-row-wrapper, .qpe-var-card').length;
            $('.qpe-var-count').text(count);
            if (count > 0) {
                $('#qpe-no-vars-msg').hide();
            } else {
                $('#qpe-no-vars-msg').show();
            }
        }

        /**
         * Check whether an attribute name represents a color attribute across all supported languages.
         */
        function isColorAttrName(name) {
            var lower = String(name || '').trim().toLowerCase();
            if (!lower) {
                return false;
            }
            var keywords = ['color', 'colour', 'farbe', 'couleur', 'colore', 'لون', 'رنگ'];
            for (var i = 0; i < keywords.length; i++) {
                if (lower.indexOf(keywords[i]) !== -1) {
                    return true;
                }
            }
            return lower === 'cor' || /(^|[\s_\-\/])cor($|[\s_\-\/])/.test(lower);
        }

        /**
         * Build a safe attribute spec row.
         */
        function buildSpecRowHtml(keyVal) {
            var showColorBtn = isColorAttrName(keyVal) ? '' : 'display:none;';
            return '<div class="qpe-spec-row" style="border-radius:8px; display:flex; gap:10px; align-items:center; margin-bottom:10px;">' +
                '<span class="dashicons dashicons-menu qpe-drag-handle" title="' + QPE.escapeHtml(QPE.getI18n('move_lbl', 'Drag to reorder')) + '"></span>' +
                '<div style="flex:1;">' +
                    '<input type="text" class="qpe-spec-key widefat" list="qpe-global-attrs-list" value="' + QPE.escapeHtml(keyVal || '') + '" placeholder="' + QPE.escapeHtml(QPE.getI18n('modal_spec_name_ph', 'Attribute Name')) + '" style="border-radius:8px;" />' +
                '</div>' +
                '<div style="flex:2; display:flex; align-items:center; gap:6px;">' +
                    '<input type="text" class="qpe-spec-val widefat" placeholder="' + QPE.escapeHtml(QPE.getI18n('modal_spec_val_ph', 'Values separated by |')) + '" style="flex:1; border-radius:8px;" />' +
                    '<button type="button" class="button button-secondary qpe-magic-color-btn" title="' + QPE.escapeHtml(QPE.getI18n('color_picker_btn_tip', 'Select preset colors')) + '" style="' + showColorBtn + ' padding:0 8px; height:32px; line-height:30px;">&#127912;</button>' +
                '</div>' +
                '<div style="display:flex; gap:6px; align-items:center;">' +
                    '<label style="font-size:11px; display:flex; align-items:center; gap:3px; cursor:pointer;" title="' + QPE.escapeHtml(QPE.getI18n('use_for_vars_lbl', 'Use for variations')) + '">' +
                        '<input type="checkbox" class="qpe-spec-variation" value="yes" style="border-radius:4px;" /> ' + QPE.escapeHtml(QPE.getI18n('variable_lbl', 'Variable')) +
                    '</label>' +
                    '<button type="button" class="button button-secondary qpe-spec-move-up" title="' + QPE.escapeHtml(QPE.getI18n('up_lbl', 'Move Up')) + '" style="border-radius:6px;">&#9650;</button>' +
                    '<button type="button" class="button button-secondary qpe-spec-move-down" title="' + QPE.escapeHtml(QPE.getI18n('down_lbl', 'Move Down')) + '" style="border-radius:6px;">&#9660;</button>' +
                    '<button type="button" class="qpe-remove-spec-btn" title="' + QPE.escapeHtml(QPE.getI18n('delete_lbl', 'Remove')) + '" style="border-radius:6px;">&times;</button>' +
                '</div>' +
            '</div>';
        }

        /**
         * Build dynamic <select> dropdowns for a variation row from checked Variable attributes.
         */
        function buildVariationSelectsHtml(preselectedMap) {
            var html = '';
            var phTpl = QPE.getI18n('select_attr_ph', 'Select %s...');
            $('#qpe-specs-container .qpe-spec-row').each(function () {
                if (!$(this).find('.qpe-spec-variation').is(':checked')) return;
                var key = $.trim($(this).find('.qpe-spec-key').val());
                var rawVals = ($(this).find('.qpe-spec-val').val() || '').split(/[|،,]/);
                if (!key) return;

                var chosen = preselectedMap && preselectedMap[key] ? preselectedMap[key] : '';
                html += '<select data-attr-key="' + QPE.escapeHtml(key) + '" style="width:140px; height:32px!important; font-size:12px!important; border-radius:6px!important;">';
                html += '<option value="">' + QPE.escapeHtml(phTpl.replace('%s', key)) + '</option>';
                for (var i = 0; i < rawVals.length; i++) {
                    var val = $.trim(rawVals[i]);
                    if (!val) continue;
                    var selAttr = (chosen && chosen.toLowerCase() === val.toLowerCase()) ? ' selected="selected"' : '';
                    html += '<option value="' + QPE.escapeHtml(val) + '"' + selAttr + '>' + QPE.escapeHtml(val) + '</option>';
                }
                html += '</select>';
            });
            return html;
        }

        /**
         * Read current short or full description from TinyMCE or textarea.
         */
        function getEditorContent(editorId) {
            if (typeof tinymce !== 'undefined' && tinymce.get(editorId)) {
                return tinymce.get(editorId).getContent() || '';
            }
            var $el = $('#' + editorId);
            return $el.length ? ($el.val() || '') : '';
        }

        /**
         * Resolve SEO title template tokens (%%title%%, %%brand%%, %%sep%%, %%sitename%%, %%category%%, %%sku%%).
         */
        function resolveModalSeoTitle(template, fallbackTitle) {
            var $tab = $('#tab-seo');
            var sep = ($tab.attr('data-sep') || '-').trim() || '-';
            var sitename = ($tab.attr('data-sitename') || '').trim();
            var brand = ($tab.attr('data-brand') || '').trim();
            var category = ($tab.attr('data-category') || '').trim();
            var sku = $.trim($('#qpe-modal-sku').val() || $tab.attr('data-sku') || '');
            var defaultTpl = ($tab.attr('data-default-tpl') || '%%title%% %%sep%% %%brand%% %%sep%% %%sitename%%').trim();
            var raw = $.trim(template || '');
            if (!raw) {
                raw = defaultTpl || fallbackTitle || '';
            }
            var out = raw
                .replace(/%%title%%|%title%/gi, fallbackTitle || '')
                .replace(/%%brand%%|%brand%/gi, brand)
                .replace(/%%sitename%%|%sitename%/gi, sitename)
                .replace(/%%sep%%|%sep%/gi, sep)
                .replace(/%%category%%|%category%/gi, category)
                .replace(/%%sku%%|%sku%/gi, sku);
            var escSep = sep.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            out = out
                .replace(/\s+/g, ' ')
                .replace(new RegExp('(\\s*' + escSep + '\\s*){2,}', 'g'), ' ' + sep + ' ')
                .replace(new RegExp('^\\s*' + escSep + '\\s*|\\s*' + escSep + '\\s*$', 'g'), '')
                .trim();
            return out || fallbackTitle || '';
        }

        /**
         * Unified 12-rule 100-point SEO Analyzer (mirrors post-seo-manager.php identically)
         * + SEO Tab Live Counters + SERP Preview.
         */
        QPE.updateModalSeoAll = function () {
            var $circle = $('#mg_score_circle_modal');
            if (!$circle.length) return;

            var $tab = $('#tab-seo');
            var title = $.trim($('#qpe-modal-title').val() || '');
            var slugRaw = $.trim($('#qpe-modal-slug-input').val() || '');
            var excerptRaw = getEditorContent('qpe-modal-short-desc');
            var contentRaw = getEditorContent('qpe-modal-full-desc');

            var rawSeoTitle = $('#qpe-seo-title').val() || '';
            var rawSeoDesc = $('#qpe-seo-metadesc').val() || '';
            var rawSeoKw = $('#qpe-seo-focuskw').val() || '';

            var cleanExcerpt = $.trim(QPE.stripHtml(excerptRaw));
            var cleanContent = $.trim(QPE.stripHtml(contentRaw));

            var effectiveTitle = resolveModalSeoTitle(rawSeoTitle, title);
            var seoDescTrim = $.trim(rawSeoDesc);
            var effectiveDesc = seoDescTrim !== '' ? seoDescTrim : (cleanExcerpt || cleanContent.substring(0, 160));
            var seoKwTrim = $.trim(rawSeoKw);
            var kwLower = seoKwTrim.toLowerCase();

            var seoTitleLen = effectiveTitle.length;
            var seoDescLen = seoDescTrim.length;

            var rawWords = cleanContent ? cleanContent.split(/\s+/).filter(function (w) { return w.length > 1; }) : [];
            var wordsCount = rawWords.length;

            // Extract headings, links, images from HTML
            var hasHeadings = false;
            var headingsText = '';
            var linksCount = 0;
            var contentImgs = 0;
            var missingAlt = 0;
            var mainImgId = parseInt($('#qpe-modal-main-image-id').val() || '0', 10);
            var hasFeatured = mainImgId > 0 || ($tab.attr('data-has-thumbnail') === '1');

            if (contentRaw) {
                try {
                    var doc = new DOMParser().parseFromString(String(contentRaw), 'text/html');
                    var hs = doc.querySelectorAll('h2, h3');
                    if (hs.length > 0) {
                        hasHeadings = true;
                        var hParts = [];
                        for (var hi = 0; hi < hs.length; hi++) hParts.push(hs[hi].textContent || '');
                        headingsText = hParts.join(' ').toLowerCase();
                    }
                    var ls = doc.querySelectorAll('a[href]');
                    for (var li = 0; li < ls.length; li++) {
                        if ($.trim(ls[li].getAttribute('href') || '') !== '') linksCount++;
                    }
                    var imgs = doc.querySelectorAll('img');
                    contentImgs = imgs.length;
                    for (var ii = 0; ii < imgs.length; ii++) {
                        if ($.trim(imgs[ii].getAttribute('alt') || '') === '') missingAlt++;
                    }
                } catch (err) {
                    hasHeadings = /<h[23][^>]*>/i.test(contentRaw);
                    linksCount = (contentRaw.match(/<a\s[^>]*href=["'][^"']+["']/gi) || []).length;
                }
            }
            var imagesCount = contentImgs + (hasFeatured ? 1 : 0);

            // Unified 12-rule 100-point rubric
            var score = 0;
            var rules = {
                kw_title: 'fail', kw_desc: 'fail', kw_slug: 'fail',
                kw_intro: 'fail', kw_content: 'fail', kw_headings: 'fail',
                title_len: 'fail', desc_len: 'fail', word_count: 'fail',
                headings: 'fail', links: 'fail', media_alt: 'fail'
            };

            if (kwLower !== '') {
                if (effectiveTitle.toLowerCase().indexOf(kwLower) !== -1) {
                    rules.kw_title = 'pass'; score += 12;
                }
                if (effectiveDesc.toLowerCase().indexOf(kwLower) !== -1) {
                    rules.kw_desc = 'pass'; score += 8;
                }
                var slugNorm = slugRaw.toLowerCase().replace(/[-_]/g, ' ');
                var kwNorm = kwLower.replace(/[-_]/g, ' ');
                var kwDashed = kwLower.replace(/\s+/g, '-');
                if (slugNorm !== '' && (slugNorm.indexOf(kwNorm) !== -1 || slugRaw.toLowerCase().indexOf(kwDashed) !== -1)) {
                    rules.kw_slug = 'pass'; score += 5;
                }
                var introText = rawWords.slice(0, 150).join(' ').toLowerCase();
                if (introText !== '' && introText.indexOf(kwLower) !== -1) {
                    rules.kw_intro = 'pass'; score += 8;
                }
                var escKw = kwLower.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                var kwCount = cleanContent ? (cleanContent.match(new RegExp(escKw, 'gi')) || []).length : 0;
                var kwDensity = (wordsCount > 0 && kwCount > 0) ? ((kwCount / wordsCount) * 100) : 0;
                if (kwCount > 0) {
                    if (wordsCount > 100 && kwDensity > 4.5) {
                        rules.kw_content = 'warn'; score += 5;
                    } else {
                        rules.kw_content = 'pass'; score += 10;
                    }
                }
                if (headingsText !== '' && headingsText.indexOf(kwLower) !== -1) {
                    rules.kw_headings = 'pass'; score += 5;
                }
            } else {
                rules.kw_title = 'warn';
                rules.kw_desc = 'warn';
                rules.kw_slug = 'warn';
                rules.kw_intro = 'warn';
                rules.kw_content = 'warn';
                rules.kw_headings = 'warn';
            }

            if (seoTitleLen >= 30 && seoTitleLen <= 65) { rules.title_len = 'pass'; score += 12; }
            else if (seoTitleLen > 0) { rules.title_len = 'warn'; score += 5; }

            if (seoDescLen >= 120 && seoDescLen <= 160) { rules.desc_len = 'pass'; score += 12; }
            else if (seoDescLen > 0) { rules.desc_len = 'warn'; score += 6; }

            if (wordsCount >= 300) { rules.word_count = 'pass'; score += 10; }
            else if (wordsCount >= 150) { rules.word_count = 'warn'; score += 5; }
            else if (wordsCount >= 50) { rules.word_count = 'warn'; score += 2; }

            if (hasHeadings) { rules.headings = 'pass'; score += 6; }
            if (linksCount > 0) { rules.links = 'pass'; score += 6; }
            if (imagesCount > 0) {
                if (missingAlt === 0) { rules.media_alt = 'pass'; score += 6; }
                else { rules.media_alt = 'warn'; score += 3; }
            }

            score = Math.max(0, Math.min(100, score));

            var passIcon = '\u2705 ';
            var warnIcon = '\u26A0\uFE0F ';
            var failIcon = '\u274C ';

            function setRule($el, state, okKey, failKey, fallback) {
                if (!$el.length) return;
                var icon = state === 'pass' ? passIcon : (state === 'warn' ? warnIcon : failIcon);
                var color = state === 'pass' ? '#16a34a' : (state === 'warn' ? '#d97706' : '#64748b');
                var key = state === 'pass' ? okKey : failKey;
                $el.text(icon + QPE.getI18n(key, QPE.getI18n(okKey, fallback))).css('color', color);
            }

            setRule($('#rule_kw_title_modal'), rules.kw_title, 'post_seo_rule_kw_title_ok', 'post_seo_rule_kw_title_fail', 'Focus keyword in SEO title');
            setRule($('#rule_kw_desc_modal'), rules.kw_desc, 'post_seo_rule_kw_desc_ok', 'post_seo_rule_kw_desc_fail', 'Focus keyword in meta description');
            setRule($('#rule_kw_slug_modal'), rules.kw_slug, 'post_seo_rule_kw_slug_ok', 'post_seo_rule_kw_slug_fail', 'Focus keyword in URL slug');
            setRule($('#rule_kw_intro_modal'), rules.kw_intro, 'post_seo_rule_kw_intro_ok', 'post_seo_rule_kw_intro_fail', 'Focus keyword in introduction');
            setRule($('#rule_kw_content_modal'), rules.kw_content, 'post_seo_rule_kw_content_ok', 'post_seo_rule_kw_content_fail', 'Focus keyword in content');
            setRule($('#rule_kw_headings_modal'), rules.kw_headings, 'post_seo_rule_kw_headings_ok', 'post_seo_rule_kw_headings_fail', 'Focus keyword in H2/H3');
            setRule($('#rule_title_len_modal'), rules.title_len, 'post_seo_rule_title_len', 'post_seo_rule_title_len_warn', 'SEO title length (30–65 chars)');
            setRule($('#rule_desc_len_modal'), rules.desc_len, 'post_seo_rule_desc_len', (seoDescLen === 0 ? 'post_seo_rule_desc_missing' : 'post_seo_rule_desc_len_warn'), 'Meta description (120–160 chars)');
            setRule($('#rule_word_count_modal'), rules.word_count, 'post_seo_rule_words', 'post_seo_rule_words_low', 'Content length (300+ words)');
            setRule($('#rule_headings_modal'), rules.headings, 'post_seo_rule_headings', 'post_seo_rule_headings_fail', 'Uses H2 / H3 subheadings');
            setRule($('#rule_links_modal'), rules.links, 'post_seo_rule_links', 'post_seo_rule_links_fail', 'Internal or external links');
            setRule($('#rule_media_alt_modal'), rules.media_alt, 'post_seo_rule_media', (imagesCount > 0 ? 'post_seo_rule_media_warn' : 'post_seo_rule_media_fail'), 'Images with Alt text');

            $circle.text(score + '%');
            var circleColor = score < 50 ? '#dc2626' : (score < 80 ? '#d97706' : '#16a34a');
            $circle.css({ borderColor: circleColor, color: circleColor });

            // 2. SEO Tab Character Bars
            $('#qpe-seo-title-label').text(seoTitleLen + ' / 60');
            var tPct = Math.min(100, Math.round((seoTitleLen / 65) * 100));
            var tColor = (seoTitleLen >= 30 && seoTitleLen <= 65) ? '#16a34a' : (seoTitleLen > 65 ? '#ef4444' : '#f59e0b');
            $('#qpe-seo-title-bar').css({ width: tPct + '%', backgroundColor: tColor });

            $('#qpe-seo-metadesc-label').text(seoDescLen + ' / 155');
            var dPct = Math.min(100, Math.round((seoDescLen / 160) * 100));
            var dColor = (seoDescLen >= 120 && seoDescLen <= 160) ? '#16a34a' : (seoDescLen > 160 ? '#ef4444' : '#f59e0b');
            $('#qpe-seo-metadesc-bar').css({ width: dPct + '%', backgroundColor: dColor });

            // 3. Google SERP Preview (text() only — XSS-safe)
            $('#qpe-serp-title').text(effectiveTitle || QPE.getI18n('seo_serp_sample_title', 'Sample Product Title'));
            $('#qpe-serp-desc').text(effectiveDesc || QPE.getI18n('seo_serp_sample_desc', 'No meta description set yet.'));

            // 4. SEO Tab Checklist (XSS-safe text / escaped strong)
            if (seoTitleLen >= 30 && seoTitleLen <= 65) {
                $('#qpe-seo-check-title').text(passIcon + QPE.getI18n('seo_check_title_ok', 'Optimal SEO title length (30–65 chars)')).css('color', '#16a34a');
            } else if (seoTitleLen > 65) {
                $('#qpe-seo-check-title').text(failIcon + QPE.getI18n('seo_check_title_long', 'SEO title is too long (over 65 chars)')).css('color', '#ef4444');
            } else {
                $('#qpe-seo-check-title').text(warnIcon + QPE.getI18n('seo_check_title_short', 'SEO title is short (aim for 30–65 chars)')).css('color', '#f59e0b');
            }

            if (seoDescLen >= 120 && seoDescLen <= 160) {
                $('#qpe-seo-check-desc').text(passIcon + QPE.getI18n('seo_check_desc_ok', 'Optimal meta description length (120–160 chars)')).css('color', '#16a34a');
            } else if (seoDescLen > 160) {
                $('#qpe-seo-check-desc').text(failIcon + QPE.getI18n('seo_check_desc_long', 'Meta description exceeds 160 characters')).css('color', '#ef4444');
            } else {
                $('#qpe-seo-check-desc').text(warnIcon + QPE.getI18n('seo_check_desc_short', 'Meta description is short (aim for 120–160 chars)')).css('color', '#f59e0b');
            }

            if (seoKwTrim !== '') {
                $('#qpe-seo-check-kw')
                    .empty()
                    .append(document.createTextNode(passIcon + QPE.getI18n('seo_check_kw_set', 'Focus keyword:') + ' '))
                    .append($('<strong>').text(seoKwTrim))
                    .css('color', '#16a34a');
            } else {
                $('#qpe-seo-check-kw').text('\u25FB ' + QPE.getI18n('seo_check_kw_missing', 'No focus keyword set yet')).css('color', '#64748b');
            }
        };

        /**
         * Clean up editors and live interval when closing the full modal.
         */
        function teardownModalResources() {
            if (seoModalInterval) {
                clearInterval(seoModalInterval);
                seoModalInterval = null;
            }
            if (typeof wp !== 'undefined' && wp.editor && typeof wp.editor.remove === 'function') {
                try { wp.editor.remove('qpe-modal-short-desc'); } catch (err) {}
                try { wp.editor.remove('qpe-modal-full-desc'); } catch (err) {}
            }
        }

        /**
         * Initialize editors, sortable lists, and SEO listeners once after AJAX modal load.
         */
        function initLoadedModal() {
            if (typeof QPE.initPriceFormat === 'function') {
                QPE.initPriceFormat();
            }

            if ($.fn.sortable) {
                $('#qpe-specs-container').sortable({
                    handle: '.qpe-drag-handle',
                    axis: 'y',
                    placeholder: 'ui-state-highlight'
                });
                $('.qpe-variations-list').sortable({
                    handle: '.qpe-drag-handle',
                    axis: 'y',
                    cursor: 'grabbing',
                    opacity: 0.85
                });
            }

            // Track manual edits on SEO fields
            seoTitleUserEdited = (!!$('#qpe-seo-title').val() && !!$('#qpe-modal-title').val() && $('#qpe-seo-title').val() !== $('#qpe-modal-title').val());
            seoDescUserEdited = (!!$('#qpe-seo-metadesc').val() && !!$('#qpe-modal-short-desc').val() && $.trim($('#qpe-seo-metadesc').val()) !== $.trim(QPE.stripHtml($('#qpe-modal-short-desc').val())));

            // Single clean TinyMCE initialization
            if (typeof wp !== 'undefined' && wp.editor && typeof wp.editor.initialize === 'function') {
                setTimeout(function () {
                    try { wp.editor.remove('qpe-modal-short-desc'); } catch (err) {}
                    try { wp.editor.remove('qpe-modal-full-desc'); } catch (err) {}

                    var baseTiny = {
                        wpautop: true,
                        plugins: 'charmap colorpicker hr lists paste tabfocus textcolor wordpress wpautoresize wpeditimage wpemoji wpgallery wplink wptextpattern',
                        toolbar1: 'formatselect,bold,italic,bullist,numlist,blockquote,alignleft,aligncenter,alignright,link,unlink,wp_adv',
                        toolbar2: 'strikethrough,hr,forecolor,pastetext,removeformat,charmap,outdent,indent,undo,redo'
                    };

                    if ($('#qpe-modal-short-desc').length) {
                        wp.editor.initialize('qpe-modal-short-desc', {
                            tinymce: $.extend({}, baseTiny, { height: 170 }),
                            quicktags: true,
                            mediaButtons: true
                        });
                    }
                    if ($('#qpe-modal-full-desc').length) {
                        wp.editor.initialize('qpe-modal-full-desc', {
                            tinymce: $.extend({}, baseTiny, { height: 340 }),
                            quicktags: true,
                            mediaButtons: true
                        });
                    }
                }, 60);
            }

            if (seoModalInterval) {
                clearInterval(seoModalInterval);
                seoModalInterval = null;
            }
            if ($('#tab-seo').length || $('#mg_score_circle_modal').length) {
                QPE.updateModalSeoAll();
                seoModalInterval = setInterval(QPE.updateModalSeoAll, 1500);
            }
        }

        /**
         * Open the Quick Color Picker popup scoped cleanly to the clicked attribute row.
         */
        function openQuickColorPicker($valInput) {
            $activeColorTargetInput = $valInput;
            var colors = (typeof qgpe_vars !== 'undefined' && Array.isArray(qgpe_vars.preset_colors)) ? qgpe_vars.preset_colors : [];

            if (!$('#qpe-color-picker-overlay').length) {
                var dirAttr = (typeof qgpe_vars !== 'undefined' && qgpe_vars.is_rtl) ? 'rtl' : 'ltr';
                var html = '<div id="qpe-color-picker-overlay" dir="' + dirAttr + '" style="position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(15,23,42,0.6); z-index:999999; display:flex; align-items:center; justify-content:center; padding:20px; box-sizing:border-box;">' +
                    '<div style="background:#ffffff; width:100%; max-width:720px; border-radius:12px; box-shadow:0 15px 35px rgba(0,0,0,0.3); overflow:hidden; font-family:inherit;">' +
                        '<div style="background:#1e293b; color:#ffffff; padding:14px 20px; display:flex; justify-content:space-between; align-items:center;">' +
                            '<span style="font-size:15px; font-weight:bold;">&#127912; ' + QPE.escapeHtml(QPE.getI18n('color_picker_title', 'Quick Color Picker')) + '</span>' +
                            '<span id="qpe-close-color-popup" style="cursor:pointer; font-size:22px; font-weight:bold; color:#94a3b8;">&times;</span>' +
                        '</div>' +
                        '<div style="padding:20px; max-height:70vh; overflow-y:auto;">' +
                            '<div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(130px, 1fr)); gap:10px;">';

                colors.forEach(function (item) {
                    var border = (item.hex === '#ffffff' || item.hex === '#fef08a') ? 'border:1px solid #cbd5e1;' : 'border:1px solid transparent;';
                    html += '<button type="button" class="qpe-popup-color-item" data-color-name="' + QPE.escapeHtml(item.name) + '" style="display:flex; align-items:center; gap:10px; padding:10px 12px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; font-size:13px; color:#0f172a; cursor:pointer; font-family:inherit; font-weight:500;">' +
                        '<span style="width:16px; height:16px; border-radius:50%; background-color:' + QPE.escapeHtml(item.hex) + '; ' + border + ' display:inline-block; flex-shrink:0;"></span>' +
                        '<span>' + QPE.escapeHtml(item.name) + '</span>' +
                    '</button>';
                });

                html += '</div></div>' +
                    '<div style="background:#f1f5f9; padding:12px 20px; text-align:end; border-top:1px solid #e2e8f0;">' +
                        '<button id="qpe-done-color-popup" type="button" class="button button-primary" style="padding:6px 20px;">' + QPE.escapeHtml(QPE.getI18n('modal_close', 'Close')) + '</button>' +
                    '</div>' +
                '</div></div>';

                $('body').append(html);
            } else {
                $('#qpe-color-picker-overlay').fadeIn(150);
            }
        }

        $(document).ready(function () {
            // TAB SWITCHING INSIDE FULL EDIT MODAL
            $(document).on('click', '.qpe-tab-link', function (e) {
                e.preventDefault();
                var targetTab = $(this).data('tab');
                $('.qpe-tab-link').removeClass('active');
                $(this).addClass('active');
                $('.qpe-modal-tab-content').removeClass('active');
                $('#' + targetTab).addClass('active');

                if (targetTab === 'tab-descriptions' && typeof tinymce !== 'undefined') {
                    setTimeout(function () {
                        if (tinymce.get('qpe-modal-short-desc')) tinymce.get('qpe-modal-short-desc').execCommand('wpAutoResize');
                        if (tinymce.get('qpe-modal-full-desc')) tinymce.get('qpe-modal-full-desc').execCommand('wpAutoResize');
                    }, 50);
                }
            });

            // PRODUCT TYPE TOGGLE
            $(document).on('change', '#qpe-modal-product-type', function () {
                if ($(this).val() === 'variable') {
                    $('.qpe-tab-variations-link').show();
                    $('.qpe-simple-prices-row').hide();
                } else {
                    $('.qpe-tab-variations-link').hide();
                    $('.qpe-simple-prices-row').show();
                }
            });

            // INVENTORY MANAGE STOCK TOGGLE
            $(document).on('change', '#qpe-modal-manage-stock', function () {
                if ($(this).is(':checked')) {
                    $('.qpe-stock-qty-wrap, .qpe-stock-managed-fields').slideDown(200);
                } else {
                    $('.qpe-stock-qty-wrap, .qpe-stock-managed-fields').slideUp(200);
                }
            });

            // REMOVE IMAGES
            $(document).on('click', '#qpe-remove-main-img-btn', function (e) {
                e.preventDefault();
                e.stopPropagation();
                $('#qpe-modal-main-img-id').val('0');
                $('#qpe-modal-main-img-preview').attr('src', (qgpe_vars && qgpe_vars.placeholder_img) ? qgpe_vars.placeholder_img : '');
            });

            $(document).on('click', '.qpe-remove-gallery-img-btn', function (e) {
                e.preventDefault();
                e.stopPropagation();
                var wrap = $(this).closest('.qpe-gallery-item-wrap');
                var removeId = String(wrap.data('id'));
                wrap.remove();
                var currentIds = $('#qpe-modal-gallery-ids').val() ? $('#qpe-modal-gallery-ids').val().split(',') : [];
                $('#qpe-modal-gallery-ids').val(currentIds.filter(function (id) { return id !== removeId; }).join(','));
            });

            // OPEN FULL EDIT MODAL
            $(document).on('click', '.qpe-open-modal', function () {
                var productId = $(this).data('id');
                teardownModalResources();
                $('#qpe-full-modal').css('display', 'flex');

                $('#qpe-modal-header-title').text(
                    productId == 0
                        ? QPE.getI18n('modal_add_title', 'Add New Product')
                        : QPE.getI18n('modal_edit_title', 'Full Product Editor')
                );

                $('#qpe-modal-body-content').html('<p style="text-align:center; padding:30px;"><span class="qpe-spinner"></span> ' + QPE.escapeHtml(QPE.getI18n('modal_loading', 'Loading...')) + '</p>');

                $.post(qgpe_vars.ajaxurl, {
                    action: 'qgpe_get_full_product',
                    nonce: qgpe_vars.modal_nonce,
                    product_id: productId
                }, function (response) {
                    if (response && response.success) {
                        $('#qpe-modal-body-content').html(response.data);
                        initLoadedModal();
                    } else {
                        alert((response && response.data) || QPE.getI18n('js_server_error', 'Error loading product.'));
                        $('#qpe-full-modal').hide();
                    }
                }).fail(function () {
                    alert(QPE.getI18n('js_server_error', 'Unable to reach the server. Please try again.'));
                    $('#qpe-full-modal').hide();
                });
            });

            // CLOSE FULL EDIT MODAL
            $(document).on('click', '.qpe-full-modal-close', function (e) {
                e.preventDefault();
                e.stopPropagation();
                teardownModalResources();
                $('#qpe-full-modal').hide();
            });

            // SLUG INLINE EDIT
            $(document).on('click', '.qpe-edit-slug-trigger', function () {
                $('#qpe-slug-display-container').hide();
                $('#qpe-slug-edit-container').css('display', 'flex');
                $('#qpe-modal-slug-input').focus();
            });

            $(document).on('click', '#qpe-save-slug-btn', function () {
                var newSlug = $.trim($('#qpe-modal-slug-input').val());
                var baseUrl = $('#qpe-permalink-text').data('base-url') || '';
                if (newSlug !== '') {
                    var newFullUrl = baseUrl + newSlug + '/';
                    $('#qpe-permalink-text').text(newFullUrl);
                    $('.qpe-permalink-link').attr('href', newFullUrl);
                }
                $('#qpe-slug-edit-container').hide();
                $('#qpe-slug-display-container').css('display', 'flex');
            });

            // TAG CHIPS
            $(document).on('keydown', '#qpe-tag-input-field', function (e) {
                if (e.key === 'Enter' || e.key === ',' || e.key === '،') {
                    e.preventDefault();
                    QPE.addTagChip($(this).val());
                }
            });
            $(document).on('blur', '#qpe-tag-input-field', function () { QPE.addTagChip($(this).val()); });
            $(document).on('click', '.qpe-tags-wrapper', function (e) {
                if (!$(e.target).hasClass('qpe-tag-chip-remove')) $('#qpe-tag-input-field').focus();
            });
            $(document).on('click', '.qpe-tag-chip-remove', function (e) {
                e.stopPropagation();
                $(this).closest('.qpe-tag-chip').remove();
            });

            // WORDPRESS MEDIA FRAMES
            var qpeMainMediaFrame = null;
            var qpeGalleryMediaFrame = null;
            var qpeVarMediaFrame = null;
            var qpeVarTargetImg = null;
            var qpeVarTargetInput = null;
            var qpeVarTargetRemoveBtn = null;

            $(document).on('click', '#qpe-change-main-img-btn', function (e) {
                e.preventDefault();
                if (qpeMainMediaFrame) { qpeMainMediaFrame.open(); return; }
                qpeMainMediaFrame = wp.media({
                    title: QPE.getI18n('modal_main_img', 'Featured Image'),
                    button: { text: QPE.getI18n('modal_confirm', 'Apply') },
                    multiple: false
                });
                qpeMainMediaFrame.on('select', function () {
                    var attachment = qpeMainMediaFrame.state().get('selection').first().toJSON();
                    $('#qpe-modal-main-img-id').val(parseInt(attachment.id, 10) || 0);
                    $('#qpe-modal-main-img-preview').attr('src', attachment.url || '');
                });
                qpeMainMediaFrame.open();
            });

            $(document).on('click', '#qpe-add-gallery-btn', function (e) {
                e.preventDefault();
                if (qpeGalleryMediaFrame) { qpeGalleryMediaFrame.open(); return; }
                qpeGalleryMediaFrame = wp.media({
                    title: QPE.getI18n('modal_gallery_img', 'Product Gallery'),
                    button: { text: QPE.getI18n('modal_confirm', 'Apply') },
                    multiple: true
                });
                qpeGalleryMediaFrame.on('select', function () {
                    var selection = qpeGalleryMediaFrame.state().get('selection');
                    var currentIds = $('#qpe-modal-gallery-ids').val() ? $('#qpe-modal-gallery-ids').val().split(',') : [];

                    selection.map(function (attachment) {
                        attachment = attachment.toJSON();
                        var attId = parseInt(attachment.id, 10) || 0;
                        if (attId > 0 && currentIds.indexOf(String(attId)) === -1) {
                            currentIds.push(String(attId));
                            var $wrap = $('<div>', { 'class': 'qpe-img-box-wrap qpe-gallery-item-wrap', 'data-id': attId, css: { borderRadius: '8px' } });
                            $wrap.append($('<img>', { src: attachment.url || '', alt: '', 'class': 'qpe-gallery-thumb', css: { borderRadius: '8px' } }));
                            $wrap.append($('<button>', {
                                type: 'button',
                                'class': 'qpe-remove-img-cross qpe-remove-gallery-img-btn',
                                title: QPE.getI18n('title_remove_image', 'Remove image'),
                                html: '&times;'
                            }));
                            $('.qpe-gallery-preview').append($wrap);
                        }
                    });
                    $('#qpe-modal-gallery-ids').val(currentIds.join(','));
                });
                qpeGalleryMediaFrame.open();
            });

            $(document).on('click', '.qpe-var-img-preview, .qpe-img-box-wrap', function (e) {
                if ($(e.target).hasClass('qpe-remove-var-img-btn') || $(e.target).hasClass('qpe-remove-img-cross') || $(e.target).hasClass('qpe-gallery-thumb')) {
                    return;
                }
                var wrap = $(this).closest('.qpe-img-box-wrap');
                if (!wrap.length) wrap = $(this);
                if (wrap.hasClass('qpe-gallery-item-wrap') || $(this).attr('id') === 'qpe-modal-main-img-preview') {
                    return;
                }

                qpeVarTargetInput = wrap.find('.qpe-var-img-id, .qpe-qv-img-id');
                if (!qpeVarTargetInput.length) return;

                e.preventDefault();
                e.stopImmediatePropagation();

                qpeVarTargetImg = wrap.find('.qpe-var-img-preview');
                if (!qpeVarTargetImg.length && $(this).is('img')) qpeVarTargetImg = $(this);
                qpeVarTargetRemoveBtn = wrap.find('.qpe-remove-var-img-btn');

                if (qpeVarMediaFrame) { qpeVarMediaFrame.open(); return; }
                qpeVarMediaFrame = wp.media({
                    title: QPE.getI18n('modal_change_img', 'Select Variation Image'),
                    button: { text: QPE.getI18n('modal_confirm', 'Apply') },
                    multiple: false
                });
                qpeVarMediaFrame.on('select', function () {
                    var attachment = qpeVarMediaFrame.state().get('selection').first().toJSON();
                    if (qpeVarTargetInput && qpeVarTargetInput.length) qpeVarTargetInput.val(parseInt(attachment.id, 10) || 0);
                    if (qpeVarTargetImg && qpeVarTargetImg.length) qpeVarTargetImg.attr('src', attachment.url || '');
                    if (qpeVarTargetRemoveBtn && qpeVarTargetRemoveBtn.length) qpeVarTargetRemoveBtn.show();
                });
                qpeVarMediaFrame.open();
            });

            $(document).on('click', '.qpe-remove-var-img-btn', function (e) {
                e.preventDefault();
                e.stopPropagation();
                e.stopImmediatePropagation();
                var wrap = $(this).closest('.qpe-img-box-wrap');
                var fallbackSrc = $('#qpe-modal-main-img-preview').attr('src') || (qgpe_vars ? qgpe_vars.placeholder_img : '');
                wrap.find('.qpe-var-img-id, .qpe-qv-img-id').val('0');
                wrap.find('.qpe-var-img-preview').attr('src', fallbackSrc);
                $(this).hide();
            });

            // ATTRIBUTES & SPECS HANDLERS + QUICK COLOR PICKER
            $(document).on('input change', '.qpe-spec-key', function () {
                var $btn = $(this).closest('.qpe-spec-row').find('.qpe-magic-color-btn');
                if (isColorAttrName($(this).val())) {
                    $btn.show();
                } else {
                    $btn.hide();
                }
            });

            $(document).on('click', '.qpe-magic-color-btn', function (e) {
                e.preventDefault();
                openQuickColorPicker($(this).closest('.qpe-spec-row').find('.qpe-spec-val'));
            });

            $(document).on('click', '.qpe-popup-color-item', function (e) {
                e.preventDefault();
                var colorName = $(this).attr('data-color-name') || '';
                if (!$activeColorTargetInput || !$activeColorTargetInput.length || !colorName) return;

                var currentVal = $.trim($activeColorTargetInput.val());
                if (currentVal === '') {
                    $activeColorTargetInput.val(colorName).trigger('input');
                } else {
                    var parts = currentVal.split(/[|،,]/).map(function (s) { return $.trim(s).toLowerCase(); });
                    if (parts.indexOf(colorName.toLowerCase()) === -1) {
                        $activeColorTargetInput.val(currentVal + ' | ' + colorName).trigger('input');
                    }
                }
                var $btn = $(this);
                $btn.css({ backgroundColor: '#dcfce7', borderColor: '#22c55e' });
                setTimeout(function () { $btn.css({ backgroundColor: '#f8fafc', borderColor: '#e2e8f0' }); }, 200);
            });

            $(document).on('click', '#qpe-close-color-popup, #qpe-done-color-popup, #qpe-color-picker-overlay', function (e) {
                if ($(e.target).is('#qpe-close-color-popup, #qpe-done-color-popup, #qpe-color-picker-overlay')) {
                    $('#qpe-color-picker-overlay').fadeOut(150);
                }
            });

            $(document).on('change', '.qpe-spec-variation', function () {
                if ($(this).is(':checked')) {
                    $('#qpe-modal-product-type').val('variable').trigger('change');
                    $('.qpe-tab-variations-link').show();
                }
            });

            $(document).on('click', '#qpe-add-spec-row', function () {
                $('#qpe-specs-container').append(buildSpecRowHtml(''));
            });

            $(document).on('click', '.qpe-spec-move-up', function (e) {
                e.preventDefault();
                var row = $(this).closest('.qpe-spec-row');
                var prev = row.prev('.qpe-spec-row');
                if (prev.length) row.insertBefore(prev);
            });

            $(document).on('click', '.qpe-spec-move-down', function (e) {
                e.preventDefault();
                var row = $(this).closest('.qpe-spec-row');
                var next = row.next('.qpe-spec-row');
                if (next.length) row.insertAfter(next);
            });

            $(document).on('click', '.qpe-remove-spec-btn', function () {
                $(this).closest('.qpe-spec-row').remove();
            });

            $(document).on('click', '#qpe-load-preset-specs', function () {
                if ($('#qpe-specs-container .qpe-spec-row').length > 0) {
                    if (!confirm(QPE.getI18n('js_preset_confirm', 'Append preset attributes?'))) return;
                }
                var presetKeys = qgpe_vars.preset_specs || [];
                if (presetKeys.length === 0) {
                    alert(QPE.getI18n('js_no_presets', 'No presets configured.'));
                    return;
                }
                presetKeys.forEach(function (key) {
                    $('#qpe-specs-container').append(buildSpecRowHtml(key));
                });
            });

            // VARIATIONS: MANUAL ADD, COLLAPSE/EXPAND, DELETE, BULK DELETE ALL, CARTESIAN AUTO-GENERATE
            $(document).on('click', '.qpe-add-variation-manual-btn', function (e) {
                e.preventDefault();
                var templateHtml = $('#qpe-manual-row-template').html();
                if (!templateHtml) return;
                var $newRow = $(templateHtml);
                $newRow.find('.qpe-var-selects').html(buildVariationSelectsHtml({}));
                $('#qpe-variations-list-container').append($newRow);
                $newRow.fadeIn(200);
                refreshVariationCounter();
            });

            $(document).on('click', '.qpe-var-edit', function (e) {
                e.preventDefault();
                $(this).closest('.qpe-variation-row-wrapper').find('.qpe-var-edit-panel').slideToggle(180);
            });

            $(document).on('click', '.qpe-var-delete, .qpe-remove-var-btn', function (e) {
                e.preventDefault();
                if (!confirm(QPE.getI18n('js_confirm_remove_var', 'Are you sure you want to remove this variation?'))) return;
                var $row = $(this).closest('.qpe-variation-row-wrapper, .qpe-var-card');
                $row.fadeOut(200, function () {
                    $(this).remove();
                    refreshVariationCounter();
                });
            });

            $(document).on('change', '#qpe-var-bulk-action-select', function () {
                var val = $(this).val();
                $(this).val('');
                if (val === 'delete_all') {
                    if (!confirm(QPE.getI18n('js_confirm_delete_all_vars', 'Are you sure you want to remove all variations?'))) return;
                    $('#qpe-variations-list-container').children('.qpe-variation-row-wrapper, .qpe-var-card').remove();
                    refreshVariationCounter();
                }
            });

            // True Multi-Attribute Cartesian Product Variation Generator
            $(document).on('click', '#qpe-generate-variations-btn', function (e) {
                e.preventDefault();
                var attrDefs = [];

                $('#qpe-specs-container .qpe-spec-row').each(function () {
                    var isVar = $(this).find('.qpe-spec-variation').is(':checked');
                    var key = $.trim($(this).find('.qpe-spec-key').val());
                    var rawVal = $.trim($(this).find('.qpe-spec-val').val());

                    if (isVar && rawVal !== '') {
                        var vals = rawVal.split(/[|،,]/).map(function (v) { return $.trim(v); }).filter(function (v) { return v !== ''; });
                        if (vals.length > 0) {
                            attrDefs.push({
                                key: key || QPE.getI18n('default_attr_label', 'Attribute'),
                                values: vals
                            });
                        }
                    }
                });

                if (attrDefs.length === 0) {
                    alert(QPE.getI18n('err_check_var', 'Please check the Variable option on at least one attribute with values.'));
                    return;
                }

                var combos = cartesianProductAttributes(attrDefs);
                if (combos.length > 100) {
                    alert(QPE.getI18n('js_too_many_variations', 'Only the first 100 combinations will be generated.').replace('%d', combos.length));
                    combos = combos.slice(0, 100);
                }

                // Collect existing combination signatures so we don't duplicate existing variations
                var existingSigs = {};
                $('#qpe-variations-list-container .qpe-variation-row-wrapper').each(function () {
                    var sigParts = [];
                    $(this).find('.qpe-var-selects select').each(function () {
                        var k = ($(this).attr('data-attr-key') || '').toLowerCase();
                        var v = ($(this).val() || '').toLowerCase();
                        if (k && v) sigParts.push(k + '=' + v);
                    });
                    if (sigParts.length) existingSigs[sigParts.sort().join('|')] = true;
                });

                var templateHtml = $('#qpe-manual-row-template').html();
                if (!templateHtml) return;

                combos.forEach(function (combo) {
                    var sig = Object.keys(combo).map(function (k) {
                        return k.toLowerCase() + '=' + combo[k].toLowerCase();
                    }).sort().join('|');

                    if (existingSigs[sig]) return;
                    existingSigs[sig] = true;

                    var $newRow = $(templateHtml);
                    $newRow.find('.qpe-var-selects').html(buildVariationSelectsHtml(combo));
                    $newRow.show();
                    $('#qpe-variations-list-container').append($newRow);
                });

                refreshVariationCounter();
                if (typeof QPE.initPriceFormat === 'function') QPE.initPriceFormat();
            });

            // Bulk Apply Variation Price (single clean binding)
            $(document).on('click', '#qpe-apply-var-bulk-price-btn', function (e) {
                e.preventDefault();
                var regPrice = $('#qpe-var-bulk-reg-price').val();
                var salePrice = $('#qpe-var-bulk-sale-price').val();

                if (regPrice !== '') {
                    $('.qpe-var-reg-price').val(QPE.formatNumber(regPrice)).trigger('change');
                }
                if (salePrice !== '') {
                    $('.qpe-var-sale-price').val(QPE.formatNumber(salePrice)).trigger('change');
                }

                var $btn = $(this);
                var originalText = QPE.getI18n('var_apply_prices_btn', 'Apply to All');
                $btn.css({ backgroundColor: '#dcfce7', borderColor: '#22c55e', color: '#16a34a' }).text('\u2713 ' + QPE.getI18n('var_applied_msg', 'Applied!'));
                setTimeout(function () {
                    $btn.css({ backgroundColor: '', borderColor: '', color: '' }).text(originalText);
                }, 1500);
            });

            // SETTINGS PAGE: PRESET SPECS LIST CONTROLS
            $(document).on('click', '#qpe-add-setting-spec-btn', function () {
                var rowHtml = '<div class="qpe-setting-spec-row">' +
                    '<span class="dashicons dashicons-menu qpe-drag-handle" title="' + QPE.escapeHtml(QPE.getI18n('title_drag_handle', 'Drag to reorder')) + '"></span>' +
                    '<input type="text" name="preset_keys[]" class="widefat" value="" placeholder="' + QPE.escapeHtml(QPE.getI18n('preset_item_ph', 'Attribute title...')) + '" />' +
                    '<div class="qpe-row-actions">' +
                        '<button type="button" class="button button-secondary qpe-move-up-btn" title="' + QPE.escapeHtml(QPE.getI18n('title_move_up', 'Move Up')) + '">&#9650;</button>' +
                        '<button type="button" class="button button-secondary qpe-move-down-btn" title="' + QPE.escapeHtml(QPE.getI18n('title_move_down', 'Move Down')) + '">&#9660;</button>' +
                        '<button type="button" class="button button-secondary qpe-remove-setting-spec-btn" title="' + QPE.escapeHtml(QPE.getI18n('title_remove_row', 'Remove')) + '">&times;</button>' +
                    '</div>' +
                '</div>';
                $('#qpe-setting-specs-list').append(rowHtml);
            });
            $(document).on('click', '.qpe-remove-setting-spec-btn', function () { $(this).closest('.qpe-setting-spec-row').remove(); });
            $(document).on('click', '.qpe-move-up-btn', function () {
                var row = $(this).closest('.qpe-setting-spec-row');
                var prev = row.prev('.qpe-setting-spec-row');
                if (prev.length) row.insertBefore(prev);
            });
            $(document).on('click', '.qpe-move-down-btn', function () {
                var row = $(this).closest('.qpe-setting-spec-row');
                var next = row.next('.qpe-setting-spec-row');
                if (next.length) row.insertAfter(next);
            });

            // LIVE SEO SYNC & INPUT HANDLERS (SINGLE DELEGATED BINDING — ZERO LEAKS)
            $(document).on('input', '#qpe-seo-title', function () {
                seoTitleUserEdited = true;
                QPE.updateModalSeoAll();
            });
            $(document).on('input', '#qpe-modal-title', function () {
                QPE.updateModalSeoAll();
            });
            $(document).on('click', '.qpe-seo-token-chip', function () {
                var token = $(this).attr('data-token') || '';
                var $target = $($(this).attr('data-target') || '#qpe-seo-title');
                if (!$target.length || !token) return;
                var cur = $target.val() || '';
                var sepSpace = (cur.length > 0 && !/\s$/.test(cur)) ? ' ' : '';
                $target.val(cur + sepSpace + token).trigger('input').focus();
            });
            $(document).on('click', '.qpe-seo-apply-tpl-btn', function () {
                var tpl = $(this).attr('data-tpl') || '%%title%% %%sep%% %%brand%% %%sep%% %%sitename%%';
                var $target = $($(this).attr('data-target') || '#qpe-seo-title');
                if (!$target.length) return;
                $target.val(tpl).trigger('input').focus();
            });
            $(document).on('input', '#qpe-seo-metadesc', function () {
                seoDescUserEdited = true;
                QPE.updateModalSeoAll();
            });
            $(document).on('input', '#qpe-modal-short-desc', function () {
                QPE.updateModalSeoAll();
            });
            $(document).on('input keyup change', '#qpe-seo-focuskw, #qpe-modal-slug-input, #qpe-modal-sku', function () {
                QPE.updateModalSeoAll();
            });

            // SAVE FULL PRODUCT MODAL
            $(document).on('click', '#qpe-save-modal-btn', function () {
                var btn = $(this);
                var productId = $('#qpe-modal-product-id').val();

                if ($('#qpe-tag-input-field').length) {
                    QPE.addTagChip($('#qpe-tag-input-field').val());
                }

                var categories = [];
                $('.qpe-modal-cat-checkbox:checked').each(function () {
                    categories.push($(this).val());
                });

                var tags = [];
                $('.qpe-tag-chip').each(function () {
                    tags.push($(this).attr('data-tag'));
                });

                var specs = [];
                $('#qpe-specs-container .qpe-spec-row').each(function () {
                    var key = $.trim($(this).find('.qpe-spec-key').val());
                    var val = $.trim($(this).find('.qpe-spec-val').val());
                    var isVar = $(this).find('.qpe-spec-variation').is(':checked') ? 'yes' : 'no';
                    if (key !== '') {
                        specs.push({ key: key, val: val, variation: isVar });
                    }
                });

                var variationsData = [];
                $('#qpe-variations-list-container').children('.qpe-variation-row-wrapper, .qpe-var-card').each(function () {
                    var row = $(this);
                    var varId = 0;
                    var attrs = {};

                    if (row.hasClass('qpe-var-card')) {
                        varId = parseInt(row.attr('data-var-id'), 10) || 0;
                        var aKey = row.attr('data-attr-key') || QPE.getI18n('default_attr_label', 'Attribute');
                        var aVal = row.attr('data-attr-val') || '';
                        if (aVal) attrs[aKey] = aVal;
                    } else {
                        var idText = row.find('.qpe-var-id').text() || '';
                        varId = parseInt(idText.replace(/\D/g, ''), 10) || 0;
                        row.find('.qpe-var-selects select').each(function () {
                            var attrKey = $(this).attr('data-attr-key');
                            var attrVal = $(this).val();
                            if (attrKey && attrVal) {
                                attrs[attrKey] = attrVal;
                            }
                        });
                    }

                    variationsData.push({
                        id: varId,
                        reg_price: QPE.cleanNumber(row.find('.qpe-var-reg-price').val()),
                        sale_price: QPE.cleanNumber(row.find('.qpe-var-sale-price').val()),
                        sku: row.find('.qpe-var-sku').val() || '',
                        stock: row.find('.qpe-var-stock').val() || '',
                        image_id: row.find('.qpe-var-img-id').val() || 0,
                        attributes: attrs
                    });
                });

                var data = {
                    action: 'qgpe_save_full_product',
                    nonce: qgpe_vars.modal_nonce,
                    product_id: productId,
                    product_type: $('#qpe-modal-product-type').val(),
                    title: $('#qpe-modal-title').val(),
                    sku: $('#qpe-modal-sku').val(),
                    gtin: $('#qpe-modal-gtin').val(),
                    status: $('#qpe-modal-status').val(),
                    password: $('#qpe-modal-password').val(),
                    brand_id: $('#qpe-modal-brand').val(),
                    manage_stock: $('#qpe-modal-manage-stock').prop('checked') ? 'yes' : 'no',
                    stock_status: $('#qpe-modal-stock-status').val(),
                    stock: $('#qpe-modal-stock').val(),
                    backorders: $('#qpe-modal-backorders').val(),
                    low_stock_amount: $('#qpe-modal-low-stock-amount').val(),
                    sold_individually: $('#qpe-modal-sold-individually').prop('checked') ? 'yes' : 'no',
                    slug: $('#qpe-modal-slug-input').val(),
                    regular_price: QPE.cleanNumber($('#qpe-modal-reg-price').val()),
                    sale_price: QPE.cleanNumber($('#qpe-modal-sale-price').val()),
                    weight: $('#qpe-modal-weight').val(),
                    length: $('#qpe-modal-length').val(),
                    width: $('#qpe-modal-width').val(),
                    height: $('#qpe-modal-height').val(),
                    shipping_class: $('#qpe-modal-shipping-class').val(),
                    visibility: $('#qpe-modal-visibility').val(),
                    reviews_allowed: $('#qpe-modal-reviews').prop('checked') ? 'yes' : 'no',
                    date: $('#qpe-modal-date').val(),
                    categories: categories,
                    tags: tags.join(','),
                    short_desc: getEditorContent('qpe-modal-short-desc'),
                    full_desc: getEditorContent('qpe-modal-full-desc'),
                    main_image_id: $('#qpe-modal-main-img-id').val(),
                    gallery_ids: $('#qpe-modal-gallery-ids').val(),
                    specs: JSON.stringify(specs),
                    variations_data: JSON.stringify(variationsData),
                    seo_title: $('#qpe-seo-title').val() || '',
                    seo_description: $('#qpe-seo-metadesc').val() || '',
                    focus_keyword: $('#qpe-seo-focuskw').val() || ''
                };

                var saveLabel = QPE.getI18n('modal_save_changes', 'Save Changes');
                btn.prop('disabled', true).html('<span class="qpe-spinner" style="border-top-color:#fff;"></span> ' + QPE.escapeHtml(QPE.getI18n('js_saving', 'Saving...')));

                $.post(qgpe_vars.ajaxurl, data, function (response) {
                    btn.prop('disabled', false).text(saveLabel);
                    if (response && response.success) {
                        teardownModalResources();
                        $('#qpe-full-modal').hide();
                        if (typeof QPE.fetchFilteredTable === 'function') QPE.fetchFilteredTable(1);
                    } else {
                        alert((response && response.data) || QPE.getI18n('js_save_error', 'Error saving product.'));
                    }
                }).fail(function () {
                    btn.prop('disabled', false).text(saveLabel);
                    alert(QPE.getI18n('js_server_error', 'Unable to reach the server. Please try again.'));
                });
            });

            // INSTANT SEO SAVE BUTTON INSIDE SEO TAB
            $(document).on('click', '#qpe-seo-save-btn', function (e) {
                e.preventDefault();
                var btn = $(this);
                var productId = $('#qpe-modal-product-id').val();
                if (!productId || productId === '0') {
                    alert(QPE.getI18n('js_save_product_first', 'Please save the new product first before saving SEO metadata separately.'));
                    return;
                }

                var origText = btn.text();
                btn.prop('disabled', true).html('<span class="qpe-spinner" style="border-top-color:#fff; margin:0;"></span>');

                $.post(qgpe_vars.ajaxurl, {
                    action: 'qgpe_save_seo_meta',
                    nonce: qgpe_vars.modal_nonce,
                    product_id: productId,
                    seo_title: $('#qpe-seo-title').val() || '',
                    seo_metadesc: $('#qpe-seo-metadesc').val() || '',
                    seo_focuskw: $('#qpe-seo-focuskw').val() || ''
                }, function (res) {
                    btn.prop('disabled', false).text(origText);
                    if (res && res.success) {
                        btn.css({ background: '#16a34a', borderColor: '#16a34a' }).text('\u2713 ' + QPE.getI18n('seo_saved_msg', 'Saved'));
                        setTimeout(function () {
                            btn.css({ background: '#2563eb', borderColor: '#2563eb' }).text(origText);
                        }, 2000);
                    } else {
                        alert((res && res.data) || QPE.getI18n('js_save_error', 'Error saving SEO data.'));
                    }
                }).fail(function () {
                    btn.prop('disabled', false).text(origText);
                    alert(QPE.getI18n('js_server_error', 'Unable to reach the server. Please try again.'));
                });
            });
        });
    })(jQuery);
}
