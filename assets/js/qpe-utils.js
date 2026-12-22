var QPE = window.QPE || {};

(function ($) {
    'use strict';

    /**
     * Get localized UI string safely.
     */
    QPE.getI18n = function (key, fallback) {
        if (typeof qgpe_vars !== 'undefined' && qgpe_vars.i18n && qgpe_vars.i18n[key] !== undefined) {
            return qgpe_vars.i18n[key];
        }
        return fallback !== undefined ? fallback : '';
    };

    /**
     * Escape HTML entities to prevent DOM XSS when inserting dynamic text.
     */
    QPE.escapeHtml = function (str) {
        if (str === null || str === undefined) {
            return '';
        }
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    };

    /**
     * Safely strip HTML tags using DOMParser (never executes inline event handlers).
     */
    QPE.stripHtml = function (html) {
        if (!html) {
            return '';
        }
        try {
            var doc = new DOMParser().parseFromString(String(html), 'text/html');
            return (doc.body && doc.body.textContent) ? doc.body.textContent : '';
        } catch (err) {
            return String(html).replace(/<[^>]*>/g, ' ');
        }
    };

    /**
     * Escape regex special characters.
     */
    QPE.escapeRegExp = function (str) {
        return String(str).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    };

    /**
     * Convert Persian and Arabic numerals to ASCII digits.
     */
    QPE.toEnglishDigits = function (str) {
        if (str === null || str === undefined) {
            return '';
        }
        return String(str)
            .replace(/[۰-۹]/g, function (d) { return d.charCodeAt(0) - 1776; })
            .replace(/[٠-٩]/g, function (d) { return d.charCodeAt(0) - 1632; });
    };

    /**
     * Get WooCommerce number separators and decimal precision localized from server.
     * Guards against misconfigured WooCommerce sites where thousand_sep === decimal_sep.
     */
    QPE.getNumberSeparators = function () {
        var dec = (typeof qgpe_vars !== 'undefined' && qgpe_vars.decimal_sep !== undefined) ? String(qgpe_vars.decimal_sep) : '.';
        var thou = (typeof qgpe_vars !== 'undefined' && qgpe_vars.thousand_sep !== undefined) ? String(qgpe_vars.thousand_sep) : ',';
        var decimals = (typeof qgpe_vars !== 'undefined' && qgpe_vars.price_decimals !== undefined) ? parseInt(qgpe_vars.price_decimals, 10) : 2;
        if (isNaN(decimals) || decimals < 0) {
            decimals = 2;
        }
        // Guard: if WooCommerce admin accidentally set thousand_sep === decimal_sep (e.g. both ','),
        // never let the thousand separator be misinterpreted as a decimal point.
        if (thou && dec && thou === dec) {
            dec = (thou === ',') ? '.' : ',';
        }
        return { dec: dec || '.', thou: thou || ',', decimals: decimals };
    };

    /**
     * Clean a localized price input into a canonical dot-decimal numeric string for WooCommerce.
     * Never misinterprets thousand separators (e.g. "500,000,000" or "500.000.000") as decimals,
     * even when WooCommerce has 0 decimals or mismatched/duplicate separators.
     */
    QPE.cleanNumber = function (val) {
        if (val === null || val === undefined || val === '') {
            return '';
        }

        var seps = QPE.getNumberSeparators();
        var str = QPE.toEnglishDigits(val)
            .replace(/[\s\u00A0]+/g, '')
            .replace(/[،٬]/g, '')
            .replace(/٫/g, '.');

        if (str === '') {
            return '';
        }

        // Handle custom non-standard decimal separator (e.g. '/' in Persian WooCommerce)
        if (seps.dec !== '.' && seps.dec !== ',' && str.indexOf(seps.dec) !== -1) {
            str = str.split(',').join('').split('.').join('');
            str = str.split(seps.dec).join('.');
        }

        var hasComma = str.indexOf(',') !== -1;
        var hasDot = str.indexOf('.') !== -1;

        if (hasComma && hasDot) {
            // Whichever separator appears last is the decimal separator (if it appears only once)
            var lastComma = str.lastIndexOf(',');
            var lastDot = str.lastIndexOf('.');
            if (lastDot > lastComma) {
                str = str.split(',').join('');
                if (str.split('.').length > 2) {
                    str = str.split('.').join('');
                }
            } else {
                str = str.split('.').join('');
                var cParts = str.split(',');
                if (cParts.length > 2) {
                    str = cParts.join('');
                } else {
                    str = cParts[0] + '.' + cParts[1];
                }
            }
        } else if (hasComma) {
            var commaParts = str.split(',');
            if (commaParts.length > 2) {
                // Multiple commas (e.g. "500,000,000") are ALWAYS thousand separators
                str = commaParts.join('');
            } else {
                var afterComma = commaParts[1] || '';
                // Single comma: only treat as decimal when locale decimal_sep is ',' AND decimals > 0 AND it's not a 3-digit thousand group
                if (seps.dec === ',' && seps.decimals > 0 && afterComma.length > 0 && afterComma.length <= seps.decimals && afterComma.length !== 3) {
                    str = commaParts[0] + '.' + afterComma;
                } else {
                    str = commaParts.join('');
                }
            }
        } else if (hasDot) {
            var dotParts = str.split('.');
            if (dotParts.length > 2) {
                // Multiple dots (e.g. "500.000.000") are ALWAYS thousand separators
                str = dotParts.join('');
            } else {
                var afterDot = dotParts[1] || '';
                // Single dot followed by 3 digits on 0-decimal or dot-thousand locales (e.g. "500.000") is a thousand separator
                if (afterDot.length === 3 && (seps.thou === '.' || seps.decimals === 0)) {
                    str = dotParts.join('');
                }
            }
        }

        str = str.replace(/[^0-9.]/g, '');
        if (str === '' || str === '.') {
            return '';
        }

        // Safety: if multiple dots somehow survived, strip all of them
        var finalParts = str.split('.');
        if (finalParts.length > 2) {
            str = finalParts.join('');
        } else if (finalParts.length === 2 && seps.decimals === 0 && /^0+$/.test(finalParts[1])) {
            // Strip redundant trailing ".00" from canonical DB floats on 0-decimal stores
            str = finalParts[0];
        }

        // Strip leading zeros on integer part (keep single "0")
        var normParts = str.split('.');
        normParts[0] = (normParts[0] || '0').replace(/^0+(?=\d)/, '');
        return normParts.length > 1 ? (normParts[0] + '.' + normParts[1]) : normParts[0];
    };

    /**
     * Format a numeric price with WooCommerce thousand & decimal separators.
     * Preserves decimals cleanly (e.g. "1299.99" -> "1,299.99" for USD, "1.299,99" for EUR)
     * and never corrupts large integer prices (e.g. "500,000,000").
     */
    QPE.formatNumber = function (val) {
        var clean = QPE.cleanNumber(val);
        if (clean === '') {
            return '';
        }

        var seps = QPE.getNumberSeparators();
        var parts = clean.split('.');
        var intPart = parts[0] || '0';
        var formattedInt = seps.thou ? intPart.replace(/\B(?=(\d{3})+(?!\d))/g, seps.thou) : intPart;

        if (parts.length > 1 && parts[1] !== '') {
            return formattedInt + seps.dec + parts[1];
        }

        return formattedInt;
    };

    /**
     * Format all price input elements currently in the DOM.
     */
    QPE.initPriceFormat = function () {
        $('.qpe-formatted-price').each(function () {
            var currentVal = $(this).val();
            if (currentVal !== '' && currentVal !== undefined) {
                $(this).val(QPE.formatNumber(currentVal));
            }
        });
    };

    /**
     * Format a price input live as the user types (inserting thousand separators every 3 digits
     * even when inserting or deleting digits in the middle) while keeping exact caret position.
     */
    QPE.formatLivePriceInput = function (input) {
        if (!input || input.readOnly || input.disabled) {
            return;
        }

        var seps = QPE.getNumberSeparators();
        var thouChar = seps.thou || ',';
        var decChar = seps.dec || '.';
        var isPctBulk = (input.id === 'qpe-bulk-value' && $('#qpe-bulk-calc-type').is(':visible') && $('#qpe-bulk-calc-type').val() === 'percentage');
        var allowDecimals = (seps.decimals > 0) || isPctBulk;

        var rawVal = String(input.value || '');
        if (rawVal === '') {
            return;
        }

        var selStart = (typeof input.selectionStart === 'number') ? input.selectionStart : rawVal.length;
        var asciiVal = QPE.toEnglishDigits(rawVal).replace(/٫/g, decChar);

        // Identify single decimal separator index when decimals are allowed
        var decIndex = -1;
        if (allowDecimals) {
            var candidateDec = (decChar !== thouChar && asciiVal.indexOf(decChar) !== -1)
                ? decChar
                : (thouChar !== '.' && asciiVal.indexOf('.') !== -1 ? '.' : '');
            if (candidateDec !== '') {
                var partsCheck = asciiVal.split(candidateDec);
                var maxDecLen = Math.max(seps.decimals, 2);
                // Treat as decimal only when it appears once and fractional part is within decimal precision
                if (partsCheck.length === 2 && partsCheck[1].length <= maxDecLen) {
                    decIndex = asciiVal.indexOf(candidateDec);
                }
            }
        }

        // Count meaningful characters (digits + the single decimal separator) before caret
        var meaningfulBefore = 0;
        for (var i = 0; i < selStart && i < asciiVal.length; i++) {
            var ch = asciiVal.charAt(i);
            if ((ch >= '0' && ch <= '9') || (allowDecimals && i === decIndex)) {
                meaningfulBefore++;
            }
        }

        // Extract clean integer and optional decimal parts
        var intDigits = '';
        var decDigits = '';
        var hasDec = false;
        if (allowDecimals && decIndex !== -1) {
            hasDec = true;
            intDigits = asciiVal.slice(0, decIndex).replace(/[^0-9]/g, '');
            decDigits = asciiVal.slice(decIndex + 1).replace(/[^0-9]/g, '');
        } else {
            intDigits = asciiVal.replace(/[^0-9]/g, '');
        }

        if (intDigits === '' && !hasDec) {
            if (input.value !== '') {
                input.value = '';
            }
            return;
        }

        var formattedInt = intDigits.replace(/\B(?=(\d{3})+(?!\d))/g, thouChar);
        var formatted = hasDec ? (formattedInt + decChar + decDigits) : formattedInt;

        if (formatted === rawVal) {
            return;
        }

        input.value = formatted;

        // Restore caret right after the same count of meaningful characters
        var newCaret = 0;
        if (meaningfulBefore > 0) {
            var seen = 0;
            for (var j = 0; j < formatted.length; j++) {
                var fch = formatted.charAt(j);
                if ((fch >= '0' && fch <= '9') || (hasDec && fch === decChar)) {
                    seen++;
                }
                if (seen >= meaningfulBefore) {
                    newCaret = j + 1;
                    break;
                }
            }
            if (seen < meaningfulBefore) {
                newCaret = formatted.length;
            }
        }

        try {
            input.setSelectionRange(newCaret, newCaret);
        } catch (e) {}
    };

    $(document).ready(function () {
        QPE.initPriceFormat();

        // Smooth Backspace/Delete across thousand separators without getting stuck on a comma
        $(document).on('keydown', '.qpe-formatted-price', function (e) {
            var input = this;
            if (input.readOnly || input.disabled) {
                return;
            }
            if (e.key !== 'Backspace' && e.key !== 'Delete') {
                return;
            }
            if (typeof input.selectionStart !== 'number' || input.selectionStart !== input.selectionEnd) {
                return;
            }

            var seps = QPE.getNumberSeparators();
            var thouChar = seps.thou || ',';
            var val = input.value || '';
            var pos = input.selectionStart;

            if (e.key === 'Backspace' && pos >= 2 && val.charAt(pos - 1) === thouChar) {
                e.preventDefault();
                input.value = val.slice(0, pos - 2) + val.slice(pos);
                try { input.setSelectionRange(pos - 2, pos - 2); } catch (err) {}
                QPE.formatLivePriceInput(input);
                $(input).trigger('input');
            } else if (e.key === 'Delete' && val.charAt(pos) === thouChar && pos + 1 < val.length) {
                e.preventDefault();
                input.value = val.slice(0, pos) + val.slice(pos + 2);
                try { input.setSelectionRange(pos, pos); } catch (err) {}
                QPE.formatLivePriceInput(input);
                $(input).trigger('input');
            }
        });

        // Live 3-digit thousand separator formatting while typing (works at end or middle of number)
        $(document).on('input', '.qpe-formatted-price', function () {
            QPE.formatLivePriceInput(this);
        });

        // Normalize leading zeros and final formatting cleanly on blur
        $(document).on('blur', '.qpe-formatted-price', function () {
            var val = $(this).val();
            if (val !== '') {
                $(this).val(QPE.formatNumber(val));
            }
        });
    });
})(jQuery);
