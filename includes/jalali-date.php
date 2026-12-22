<?php
/**
 * Lightweight Jalali (Shamsi) & Gregorian Date Utilities
 *
 * Zero-dependency calendar conversion supporting both Persian (Jalali) and
 * Gregorian date formatting and parsing for Sale Timers and Last Price Updated badges.
 *
 * @package QuickGrid_Product_Editor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Convert Gregorian date (Y, M, D) to Jalali (Shamsi) date [jy, jm, jd].
 *
 * @param int $g_y Gregorian year.
 * @param int $g_m Gregorian month (1-12).
 * @param int $g_d Gregorian day (1-31).
 * @return array{0:int,1:int,2:int}
 */
function qgpe_gregorian_to_jalali($g_y, $g_m, $g_d) {
    $g_y = (int) $g_y;
    $g_m = (int) $g_m;
    $g_d = (int) $g_d;

    $g_days_in_month = array(31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31);
    $j_days_in_month = array(31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29);

    $gy = $g_y - 1600;
    $gm = $g_m - 1;
    $gd = $g_d - 1;

    $g_day_no = 365 * $gy + (int) (($gy + 3) / 4) - (int) (($gy + 99) / 100) + (int) (($gy + 399) / 400);

    for ($i = 0; $i < $gm; ++$i) {
        $g_day_no += $g_days_in_month[$i];
    }
    if ($gm > 1 && (($gy % 4 === 0 && $gy % 100 !== 0) || ($gy % 400 === 0))) {
        ++$g_day_no;
    }
    $g_day_no += $gd;

    $j_day_no = $g_day_no - 79;
    $j_np     = (int) ($j_day_no / 12053);
    $j_day_no %= 12053;

    $jy = 979 + 33 * $j_np + 4 * (int) ($j_day_no / 1461);
    $j_day_no %= 1461;

    if ($j_day_no >= 366) {
        $jy       += (int) (($j_day_no - 1) / 365);
        $j_day_no = ($j_day_no - 1) % 365;
    }

    for ($i = 0; $i < 11 && $j_day_no >= $j_days_in_month[$i]; ++$i) {
        $j_day_no -= $j_days_in_month[$i];
    }
    $jm = $i + 1;
    $jd = $j_day_no + 1;

    return array($jy, $jm, $jd);
}

/**
 * Convert Jalali (Shamsi) date (Y, M, D) to Gregorian date [gy, gm, gd].
 *
 * @param int $j_y Jalali year (e.g. 1405).
 * @param int $j_m Jalali month (1-12).
 * @param int $j_d Jalali day (1-31).
 * @return array{0:int,1:int,2:int}
 */
function qgpe_jalali_to_gregorian($j_y, $j_m, $j_d) {
    $j_y = (int) $j_y;
    $j_m = (int) $j_m;
    $j_d = (int) $j_d;

    $g_days_in_month = array(31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31);
    $j_days_in_month = array(31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29);

    $jy = $j_y - 979;
    $jm = $j_m - 1;
    $jd = $j_d - 1;

    $j_day_no = 365 * $jy + (int) ($jy / 33) * 8 + (int) ((($jy % 33) + 3) / 4);
    for ($i = 0; $i < $jm; ++$i) {
        $j_day_no += $j_days_in_month[$i];
    }
    $j_day_no += $jd;

    $g_day_no = $j_day_no + 79;
    $gy       = 1600 + 400 * (int) ($g_day_no / 146097);
    $g_day_no %= 146097;

    $leap = true;
    if ($g_day_no >= 36525) {
        --$g_day_no;
        $gy       += 100 * (int) ($g_day_no / 36524);
        $g_day_no %= 36524;

        if ($g_day_no >= 365) {
            ++$g_day_no;
        } else {
            $leap = false;
        }
    }

    $gy       += 4 * (int) ($g_day_no / 1461);
    $g_day_no %= 1461;

    if ($g_day_no >= 366) {
        $leap      = false;
        --$g_day_no;
        $gy       += (int) ($g_day_no / 365);
        $g_day_no %= 365;
    }

    for ($i = 0; $g_day_no >= $g_days_in_month[$i] + ($i === 1 && $leap ? 1 : 0); ++$i) {
        $g_day_no -= $g_days_in_month[$i] + ($i === 1 && $leap ? 1 : 0);
    }
    $gm = $i + 1;
    $gd = $g_day_no + 1;

    return array($gy, $gm, $gd);
}

/**
 * Convert Persian/Arabic digits to ASCII digits.
 *
 * @param string $str Input string.
 * @return string
 */
function qgpe_normalize_digits($str) {
    $persian = array('۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹');
    $arabic  = array('٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩');
    $english = array('0', '1', '2', '3', '4', '5', '6', '7', '8', '9');
    return str_replace($arabic, $english, str_replace($persian, $english, (string) $str));
}

/**
 * Convert ASCII digits to Persian digits.
 *
 * @param string $str Input string.
 * @return string
 */
function qgpe_to_persian_digits($str) {
    $english = array('0', '1', '2', '3', '4', '5', '6', '7', '8', '9');
    $persian = array('۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹');
    return str_replace($english, $persian, (string) $str);
}

/**
 * Determine whether Jalali calendar should be used for display.
 *
 * @param string $context 'admin' or 'frontend'.
 * @return bool
 */
function qgpe_should_use_jalali($context = 'admin') {
    if ($context === 'frontend') {
        $locale = function_exists('get_locale') ? (string) get_locale() : '';
        if (strpos($locale, 'fa') === 0) {
            return true;
        }
    }
    if (function_exists('qgpe_get_resolved_language')) {
        return qgpe_get_resolved_language() === 'fa_IR';
    }
    return false;
}

/**
 * Format a Unix timestamp into localized date/time string (Jalali for Persian, Gregorian otherwise).
 *
 * @param int    $timestamp   Unix timestamp.
 * @param bool   $with_time   Include H:i time.
 * @param string $context     'admin' or 'frontend'.
 * @param bool   $persian_num Use Persian numerals when Jalali.
 * @return string
 */
function qgpe_format_timestamp_localized($timestamp, $with_time = true, $context = 'admin', $persian_num = false) {
    $ts = (int) $timestamp;
    if ($ts <= 0) {
        return '';
    }

    $tz = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
    try {
        $dt = new DateTimeImmutable('@' . $ts);
        $dt = $dt->setTimezone($tz);
    } catch (Exception $e) {
        return '';
    }

    if (qgpe_should_use_jalali($context)) {
        $gy = (int) $dt->format('Y');
        $gm = (int) $dt->format('n');
        $gd = (int) $dt->format('j');
        list($jy, $jm, $jd) = qgpe_gregorian_to_jalali($gy, $gm, $gd);

        $formatted = sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
        if ($with_time) {
            $formatted .= ' ' . $dt->format('H:i');
        }
        return $persian_num ? qgpe_to_persian_digits($formatted) : $formatted;
    }

    $fmt = $with_time ? 'Y-m-d H:i' : 'Y-m-d';
    return $dt->format($fmt);
}

/**
 * Parse a user-entered date/time string (either Jalali like 1405/09/15 23:59 or Gregorian 2026-12-06 23:59)
 * into a Unix timestamp using the WordPress site timezone.
 *
 * @param string $input       Raw date string.
 * @param bool   $end_of_day  When no time is supplied, default to 23:59:59 (true) or 00:00:00 (false).
 * @return int Unix timestamp, or 0 if empty/invalid.
 */
function qgpe_parse_flexible_date_to_timestamp($input, $end_of_day = false) {
    $raw = trim(qgpe_normalize_digits((string) $input));
    if ($raw === '') {
        return 0;
    }

    // Already a pure numeric Unix timestamp
    if (ctype_digit($raw) && strlen($raw) >= 9) {
        return (int) $raw;
    }

    // Match YYYY-MM-DD or YYYY/MM/DD with optional HH:MM(:SS) or T separator
    if (preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})(?:[T\s]+(\d{1,2}):(\d{1,2})(?::(\d{1,2}))?)?$/', $raw, $m)) {
        $y   = (int) $m[1];
        $mo  = (int) $m[2];
        $d   = (int) $m[3];
        $has_time = isset($m[4]) && $m[4] !== '';
        $h   = $has_time ? (int) $m[4] : ($end_of_day ? 23 : 0);
        $min = $has_time ? (int) $m[5] : ($end_of_day ? 59 : 0);
        $sec = (isset($m[6]) && $m[6] !== '') ? (int) $m[6] : ($end_of_day && !$has_time ? 59 : 0);

        // Years 1300-1599 are treated as Jalali (Shamsi)
        if ($y >= 1300 && $y <= 1599) {
            if ($mo < 1 || $mo > 12 || $d < 1 || $d > 31) {
                return 0;
            }
            list($y, $mo, $d) = qgpe_jalali_to_gregorian($y, $mo, $d);
        }

        if (!checkdate($mo, $d, $y)) {
            return 0;
        }

        $h   = max(0, min(23, $h));
        $min = max(0, min(59, $min));
        $sec = max(0, min(59, $sec));

        $tz = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
        try {
            $dt = new DateTimeImmutable(sprintf('%04d-%02d-%02d %02d:%02d:%02d', $y, $mo, $d, $h, $min, $sec), $tz);
            return $dt->getTimestamp();
        } catch (Exception $e) {
            return 0;
        }
    }

    // Fallback to strtotime in site timezone
    $tz = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
    try {
        $dt = new DateTimeImmutable($raw, $tz);
        return $dt->getTimestamp();
    } catch (Exception $e) {
        return 0;
    }
}
