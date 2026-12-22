<?php
/**
 * Internationalization & Localization Loader
 *
 * Defaults to English (en_US) for global compatibility while supporting
 * WordPress locale auto-detection and standard gettext text domain loading.
 *
 * @package QuickGrid_Product_Editor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Available interface languages for the plugin settings dropdown.
 *
 * @return array<string, string>
 */
function qgpe_get_available_languages() {
    return array(
        'auto'  => __('Auto (Match WordPress Site Language)', 'quickgrid-product-editor'),
        'en_US' => 'English (US)',
        'nl_NL' => 'Nederlands (Dutch)',
        'de_DE' => 'Deutsch (German)',
        'es_ES' => 'Español (Spanish)',
        'fr_FR' => 'Français (French)',
        'it_IT' => 'Italiano (Italian)',
        'pt_BR' => 'Português (Brasil)',
        'pl_PL' => 'Polski (Polish)',
        'tr_TR' => 'Türkçe (Turkish)',
        'ja'    => '日本語 (Japanese)',
        'zh_CN' => '简体中文 (Chinese)',
        'ko_KR' => '한국어 (Korean)',
        'ar'    => 'العربية (Arabic)',
        'fa_IR' => 'فارسی (Persian)',
    );
}

/**
 * Resolve the active language code from supported built-in dictionaries.
 *
 * @param string $lang_code Optional explicit language code.
 * @return string
 */
function qgpe_get_resolved_language($lang_code = '') {
    if (empty($lang_code)) {
        $lang_code = get_option('_qgpe_plugin_language', 'auto');
    }

    if ($lang_code === 'auto') {
        $wp_locale = function_exists('get_user_locale') ? get_user_locale() : get_locale();
        if (is_string($wp_locale)) {
            $prefix_map = array(
                'nl' => 'nl_NL',
                'de' => 'de_DE',
                'es' => 'es_ES',
                'fr' => 'fr_FR',
                'pt' => 'pt_BR',
                'it' => 'it_IT',
                'pl' => 'pl_PL',
                'tr' => 'tr_TR',
                'ja' => 'ja',
                'zh' => 'zh_CN',
                'ko' => 'ko_KR',
                'ar' => 'ar',
                'fa' => 'fa_IR',
            );
            $prefix = strtolower(substr($wp_locale, 0, 2));
            if (isset($prefix_map[$prefix])) {
                return $prefix_map[$prefix];
            }
        }
        return 'en_US';
    }

    $allowed = array(
        'en_US',
        'nl_NL',
        'de_DE',
        'es_ES',
        'fr_FR',
        'pt_BR',
        'it_IT',
        'pl_PL',
        'tr_TR',
        'ja',
        'zh_CN',
        'ko_KR',
        'ar',
        'fa_IR',
    );
    if (!in_array($lang_code, $allowed, true)) {
        return 'en_US';
    }

    return $lang_code;
}

/**
 * Determine whether the active plugin interface should render RTL.
 *
 * @return bool
 */
function qgpe_is_plugin_rtl() {
    $resolved = qgpe_get_resolved_language();
    if (in_array($resolved, array('fa_IR', 'ar'), true)) {
        return true;
    }
    $saved = get_option('_qgpe_plugin_language', 'auto');
    if ($saved === 'auto' && function_exists('is_rtl')) {
        return is_rtl();
    }
    return false;
}

/**
 * Load localized dictionary strings with English fallback for any missing key.
 *
 * @param string $lang_code Optional explicit language code.
 * @return array<string, mixed>
 */
function qgpe_get_i18n_strings($lang_code = '') {
    static $cache = array();

    $resolved = qgpe_get_resolved_language($lang_code);

    if (isset($cache[$resolved])) {
        return $cache[$resolved];
    }

    $en_path = QGPE_PLUGIN_DIR . 'languages/en_US.php';
    $base    = file_exists($en_path) ? include $en_path : array();
    if (!is_array($base)) {
        $base = array();
    }

    if ($resolved === 'en_US') {
        $cache[$resolved] = $base;
        return $base;
    }

    $file_path = QGPE_PLUGIN_DIR . 'languages/' . sanitize_file_name($resolved) . '.php';
    if (file_exists($file_path)) {
        $localized = include $file_path;
        if (is_array($localized)) {
            $cache[$resolved] = array_merge($base, $localized);
            return $cache[$resolved];
        }
    }

    $cache[$resolved] = $base;
    return $base;
}
