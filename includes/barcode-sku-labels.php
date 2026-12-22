<?php
/**
 * Free Core Module: Auto EAN-13 Barcode (GTIN) Generator, Auto SKU Generator
 * & Pure-SVG Thermal Barcode Label Printer.
 *
 * Zero external libraries — generates standard GS1/EAN-13 modulo-10 checksums,
 * crisp 95-module SVG vector barcodes ready for 203/300 DPI thermal printers,
 * pattern-based SKUs, and a clean print-ready thermal/A4 label sheet.
 *
 * @package QuickGrid_Product_Editor
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ==========================================================================
   1. GS1 / EAN-13 CHECKSUM, GENERATOR & PURE-SVG VECTOR RENDERER
   ========================================================================== */

/**
 * Compute the standard GS1 EAN-13 check digit for a 12-digit numeric string.
 *
 * @param string $digits12 Exactly 12 ASCII digits.
 * @return string Single check digit ('0'–'9').
 */
function qgpe_compute_ean13_check_digit($digits12) {
    $digits = preg_replace('/\D/', '', (string) $digits12);
    $digits = str_pad(substr($digits, 0, 12), 12, '0', STR_PAD_LEFT);
    $sum    = 0;
    for ($i = 0; $i < 12; $i++) {
        $d    = (int) $digits[$i];
        $sum += ($i % 2 === 0) ? $d : ($d * 3);
    }
    return (string) ((10 - ($sum % 10)) % 10);
}

/**
 * Validate whether a string is a mathematically valid 13-digit EAN-13 barcode.
 *
 * @param string $code Candidate barcode.
 * @return bool
 */
function qgpe_is_valid_ean13($code) {
    $clean = preg_replace('/\D/', '', (string) $code);
    if (strlen($clean) !== 13) {
        return false;
    }
    return qgpe_compute_ean13_check_digit(substr($clean, 0, 12)) === $clean[12];
}

/**
 * Generate a unique valid EAN-13 barcode for a product or variation.
 *
 * Uses a 3-digit GS1 prefix (default '200' for in-store internal retail barcodes,
 * or '626' for Iran), embeds the product ID deterministically with random salt fallback
 * to guarantee uniqueness across _global_unique_id.
 *
 * @param int    $product_id Product or variation ID.
 * @param string $prefix3    3-digit prefix (defaults to '200').
 * @return string Valid 13-digit EAN-13 barcode.
 */
function qgpe_generate_unique_ean13($product_id, $prefix3 = '200') {
    global $wpdb;

    $prefix = preg_replace('/\D/', '', (string) $prefix3);
    if (strlen($prefix) < 3) {
        $prefix = str_pad($prefix !== '' ? $prefix : '200', 3, '0', STR_PAD_RIGHT);
    }
    $prefix = substr($prefix, 0, 3);

    $pid_str = str_pad((string) absint($product_id), 9, '0', STR_PAD_LEFT);
    if (strlen($pid_str) > 9) {
        $pid_str = substr($pid_str, -9);
    }

    for ($attempt = 0; $attempt < 15; $attempt++) {
        if ($attempt === 0) {
            $body12 = $prefix . $pid_str;
        } else {
            $rand_tail = str_pad((string) wp_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT);
            $body12    = $prefix . $rand_tail;
        }
        $ean13 = $body12 . qgpe_compute_ean13_check_digit($body12);

        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_global_unique_id' AND meta_value = %s AND post_id != %d LIMIT 1",
            $ean13,
            absint($product_id)
        ));
        if (!$exists) {
            return $ean13;
        }
    }

    $fallback12 = $prefix . substr((string) time(), -5) . str_pad((string) wp_rand(0, 9999), 4, '0', STR_PAD_LEFT);
    return $fallback12 . qgpe_compute_ean13_check_digit($fallback12);
}

/**
 * Render a razor-sharp, specification-compliant 95-module EAN-13 SVG vector barcode.
 *
 * @param string $ean13  13-digit EAN-13 string.
 * @param int    $height Bar height in SVG units.
 * @return string Inline SVG markup.
 */
function qgpe_render_ean13_svg($ean13, $height = 46) {
    $code = preg_replace('/\D/', '', (string) $ean13);
    if (strlen($code) === 12) {
        $code .= qgpe_compute_ean13_check_digit($code);
    }
    if (strlen($code) !== 13) {
        return '<div style="font-family:monospace;font-size:11px;letter-spacing:1px;">' . esc_html((string) $ean13) . '</div>';
    }

    $l_codes = array(
        '0' => '0001101', '1' => '0011001', '2' => '0010011', '3' => '0111101', '4' => '0100011',
        '5' => '0110001', '6' => '0101111', '7' => '0111011', '8' => '0110111', '9' => '0001011',
    );
    $g_codes = array(
        '0' => '0100111', '1' => '0110011', '2' => '0011011', '3' => '0100001', '4' => '0011101',
        '5' => '0111001', '6' => '0000101', '7' => '0010001', '8' => '0001001', '9' => '0010111',
    );
    $r_codes = array(
        '0' => '1110010', '1' => '1100110', '2' => '1101100', '3' => '1000010', '4' => '1011100',
        '5' => '1001110', '6' => '1010000', '7' => '1000100', '8' => '1001000', '9' => '1110100',
    );
    $parities = array(
        '0' => 'LLLLLL', '1' => 'LLGLGG', '2' => 'LLGGLG', '3' => 'LLGGGL', '4' => 'LGLLGG',
        '5' => 'LGGLLG', '6' => 'LGGGLL', '7' => 'LGLGLG', '8' => 'LGLGGL', '9' => 'LGGLGL',
    );

    $first  = $code[0];
    $parity = $parities[$first];
    $bits   = '101'; // Left guard (modules 0..2)

    for ($i = 1; $i <= 6; $i++) {
        $d     = $code[$i];
        $bits .= ($parity[$i - 1] === 'L') ? $l_codes[$d] : $g_codes[$d];
    }
    $bits .= '01010'; // Center guard (modules 45..49)
    for ($i = 7; $i <= 12; $i++) {
        $bits .= $r_codes[$code[$i]];
    }
    $bits .= '101'; // Right guard (modules 92..94)

    $quiet_l   = 11;
    $quiet_r   = 7;
    $total_w   = $quiet_l + 95 + $quiet_r;
    $bar_h     = max(26, absint($height));
    $guard_h   = $bar_h + 5;
    $total_h   = $bar_h + 15;
    $rects     = '';
    $bit_len   = strlen($bits);

    for ($m = 0; $m < $bit_len; $m++) {
        if ($bits[$m] !== '1') {
            continue;
        }
        $is_guard = ($m < 3 || ($m >= 45 && $m < 50) || $m >= 92);
        $h        = $is_guard ? $guard_h : $bar_h;
        $x        = $quiet_l + $m;
        $rects   .= '<rect x="' . $x . '" y="0" width="1" height="' . $h . '" fill="#000"/>';
    }

    $text_y = $bar_h + 12;
    $svg    = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $total_w . ' ' . $total_h . '" style="width:100%;height:auto;max-height:62px;display:block;" aria-label="' . esc_attr($code) . '">'
        . '<rect x="0" y="0" width="' . $total_w . '" height="' . $total_h . '" fill="#fff"/>'
        . $rects
        . '<text x="5" y="' . $text_y . '" font-family="monospace" font-size="10" font-weight="700" text-anchor="middle" fill="#000">' . esc_html($code[0]) . '</text>'
        . '<text x="35" y="' . $text_y . '" font-family="monospace" font-size="10" font-weight="700" text-anchor="middle" fill="#000">' . esc_html(substr($code, 1, 6)) . '</text>'
        . '<text x="82" y="' . $text_y . '" font-family="monospace" font-size="10" font-weight="700" text-anchor="middle" fill="#000">' . esc_html(substr($code, 7, 6)) . '</text>'
        . '</svg>';

    return $svg;
}

/* ==========================================================================
   2. AUTO SKU PATTERN GENERATOR
   ========================================================================== */

/**
 * Sanitize a string segment into clean ASCII/alphanumeric SKU token.
 *
 * @param string $raw Raw text.
 * @param int    $max Max length.
 * @return string
 */
function qgpe_sku_slug_token($raw, $max = 6) {
    $raw   = remove_accents((string) $raw);
    $clean = preg_replace('/[^A-Za-z0-9]+/', '', $raw);
    if ($clean === '') {
        $clean = strtoupper(substr(md5((string) $raw), 0, min(4, $max)));
    }
    return strtoupper(substr($clean, 0, max(1, $max)));
}

/**
 * Generate a unique pattern-based SKU for a product or variation.
 *
 * Supported tokens:
 * - {CAT}  : First 4 alphanumeric chars of primary category (or PRD)
 * - {ID}   : Product / Variation ID
 * - {PID}  : Parent ID (or own ID for simple products)
 * - {SLUG} : First 6 chars of product slug/name
 * - {ATTR} : Variation attributes short code (e.g. BLK-XL)
 * - {RAND} : 4-digit random code
 *
 * @param WC_Product $product Product or variation instance.
 * @param string     $pattern Pattern template (default '{CAT}-{ID}-{ATTR}').
 * @param string     $case    'upper' or 'lower'.
 * @return string Unique SKU string.
 */
function qgpe_generate_product_sku($product, $pattern = '{CAT}-{ID}-{ATTR}', $case = 'upper') {
    $pid       = $product->get_id();
    $is_var    = $product->is_type('variation');
    $parent_id = $is_var ? $product->get_parent_id() : $pid;

    $cat_token = 'PRD';
    $cats      = wp_get_post_terms($parent_id, 'product_cat', array('fields' => 'slugs'));
    if (!is_wp_error($cats) && !empty($cats)) {
        $cat_token = qgpe_sku_slug_token($cats[0], 4);
    }

    $base_slug  = $is_var && $parent_id ? get_post_field('post_name', $parent_id) : $product->get_slug();
    $slug_token = qgpe_sku_slug_token($base_slug !== '' ? $base_slug : $product->get_name(), 6);

    $attr_parts = array();
    if ($is_var) {
        foreach ((array) $product->get_variation_attributes() as $av) {
            if ($av !== '' && $av !== null) {
                $attr_parts[] = qgpe_sku_slug_token(urldecode((string) $av), 4);
            }
        }
    }
    $attr_token = implode('-', $attr_parts);

    $tpl = trim((string) $pattern);
    if ($tpl === '') {
        $tpl = '{CAT}-{ID}';
    }

    $sku = str_replace(
        array('{CAT}', '{ID}', '{PID}', '{SLUG}', '{ATTR}', '{RAND}'),
        array($cat_token, (string) $pid, (string) $parent_id, $slug_token, $attr_token, (string) wp_rand(1000, 9999)),
        $tpl
    );

    // Clean duplicate or trailing dashes
    $sku = preg_replace('/[^A-Za-z0-9\-_]+/', '-', $sku);
    $sku = trim((string) preg_replace('/-{2,}/', '-', (string) $sku), '-_');
    if ($sku === '') {
        $sku = 'SKU-' . $pid;
    }

    $sku = ($case === 'lower') ? strtolower($sku) : strtoupper($sku);

    // Guarantee uniqueness
    $candidate = $sku;
    $suffix    = 1;
    while (true) {
        $existing_id = wc_get_product_id_by_sku($candidate);
        if (!$existing_id || (int) $existing_id === (int) $pid) {
            return $candidate;
        }
        $candidate = $sku . '-' . $suffix;
        $suffix++;
        if ($suffix > 99) {
            return $sku . '-' . wp_rand(100, 999);
        }
    }
}

/* ==========================================================================
   3. AJAX HANDLERS: GENERATE BARCODES (EAN-13) & AUTO SKUS
   ========================================================================== */

add_action('wp_ajax_qgpe_generate_barcodes', 'qgpe_generate_barcodes_callback');
function qgpe_generate_barcodes_callback() {
    check_ajax_referer('qgpe_barcode_nonce', 'nonce');
    $i18n = qgpe_get_i18n_strings();

    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error($i18n['msg_access_denied']);
    }

    $raw_ids = isset($_POST['product_ids']) && is_array($_POST['product_ids'])
        ? array_values(array_unique(array_filter(array_map('absint', $_POST['product_ids']))))
        : array();

    $barcode_ctx = array(
        'scope'        => isset($_POST['scope']) ? sanitize_key(wp_unslash($_POST['scope'])) : 'selected',
        'product_ids'  => $raw_ids,
        'prefix'       => isset($_POST['prefix']) ? sanitize_text_field(wp_unslash($_POST['prefix'])) : '200',
        'overwrite'    => !empty($_POST['overwrite']),
        'include_vars' => !empty($_POST['include_vars']),
    );
    $ids = array_values(array_unique(array_filter(array_map('absint', (array) apply_filters('qgpe_barcode_resolve_ids', $raw_ids, $barcode_ctx)))));
    if (empty($ids)) {
        wp_send_json_error($i18n['msg_select_at_least_one']);
    }

    $prefix       = isset($_POST['prefix']) ? sanitize_text_field(wp_unslash($_POST['prefix'])) : '200';
    $overwrite    = !empty($_POST['overwrite']);
    $include_vars = !empty($_POST['include_vars']);
    $copy_to_sku  = !empty($_POST['copy_to_sku']);
    $batch_id     = function_exists('qgpe_generate_batch_id') ? qgpe_generate_batch_id('auto_ean13') : '';
    $updated      = 0;
    $skipped      = 0;
    $sku_copied   = 0;
    $items        = array();
    $sku_items    = array();

    foreach ($ids as $pid) {
        $prod = wc_get_product($pid);
        if (!$prod) {
            continue;
        }
        $targets = array($prod);
        if ($include_vars && $prod->is_type('variable')) {
            foreach ($prod->get_children() as $vid) {
                $v = wc_get_product($vid);
                if ($v && $v->is_type('variation')) {
                    $targets[] = $v;
                }
            }
        }

        foreach ($targets as $item) {
            $item_id  = $item->get_id();
            $old_gtin = method_exists($item, 'get_global_unique_id')
                ? (string) $item->get_global_unique_id()
                : (string) get_post_meta($item_id, '_global_unique_id', true);

            $active_ean = $old_gtin;
            if ($old_gtin !== '' && !$overwrite) {
                $skipped++;
            } else {
                $new_ean    = qgpe_generate_unique_ean13($item_id, $prefix);
                $active_ean = $new_ean;
                if (method_exists($item, 'set_global_unique_id')) {
                    try {
                        $item->set_global_unique_id($new_ean);
                        $item->save();
                    } catch (Exception $e) {
                        update_post_meta($item_id, '_global_unique_id', $new_ean);
                    }
                } else {
                    update_post_meta($item_id, '_global_unique_id', $new_ean);
                }

                if (function_exists('qgpe_log_change')) {
                    qgpe_log_change($item_id, $item->get_name(), 'gtin', $old_gtin, $new_ean, $batch_id, 'Auto EAN-13 Barcode');
                }

                $items[$item_id] = $new_ean;
                $updated++;
            }

            if ($copy_to_sku && $active_ean !== '') {
                $current_sku = (string) $item->get_sku();
                if ($current_sku === '') {
                    try {
                        $item->set_sku($active_ean);
                        $item->save();
                        if (function_exists('qgpe_log_change')) {
                            qgpe_log_change($item_id, $item->get_name(), 'sku', '', $active_ean, $batch_id, 'Auto EAN-13 Barcode -> SKU');
                        }
                        $sku_items[$item_id] = $active_ean;
                        $sku_copied++;
                    } catch (Exception $e) {
                        // Skip SKU copy if duplicate conflict
                    }
                }
            }
        }
    }

    $is_fa = (function_exists('qgpe_get_resolved_language') ? qgpe_get_resolved_language() : get_option('_qgpe_plugin_language', 'en_US')) === 'fa_IR';
    if ($copy_to_sku) {
        $msg = $is_fa
            ? sprintf('بارکد معتبر EAN-13 برای %d محصول ساخته شد (%d رد شد) و در SKU برای %d محصول خالی کپی شد.', $updated, $skipped, $sku_copied)
            : sprintf('Generated EAN-13 barcodes for %d items (%d skipped) and copied to %d empty SKUs.', $updated, $skipped, $sku_copied);
    } else {
        $msg = $is_fa
            ? sprintf('بارکد معتبر EAN-13 برای %d محصول ساخته شد (%d مورد از قبل بارکد داشت و رد شد).', $updated, $skipped)
            : sprintf('Generated valid EAN-13 barcodes for %d items (%d skipped because already set).', $updated, $skipped);
    }

    wp_send_json_success(array(
        'message'    => $msg,
        'updated'    => $updated,
        'skipped'    => $skipped,
        'sku_copied' => $sku_copied,
        'items'      => $items,
        'sku_items'  => $sku_items,
    ));
}

add_action('wp_ajax_qgpe_generate_skus', 'qgpe_generate_skus_callback');
function qgpe_generate_skus_callback() {
    check_ajax_referer('qgpe_barcode_nonce', 'nonce');
    $i18n = qgpe_get_i18n_strings();

    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error($i18n['msg_access_denied']);
    }

    $raw_ids = isset($_POST['product_ids']) && is_array($_POST['product_ids'])
        ? array_values(array_unique(array_filter(array_map('absint', $_POST['product_ids']))))
        : array();

    $sku_ctx = array(
        'scope'        => isset($_POST['scope']) ? sanitize_key(wp_unslash($_POST['scope'])) : 'selected',
        'product_ids'  => $raw_ids,
        'pattern'      => isset($_POST['pattern']) ? sanitize_text_field(wp_unslash($_POST['pattern'])) : '{CAT}-{ID}-{ATTR}',
        'case_mode'    => isset($_POST['case_mode']) ? sanitize_key(wp_unslash($_POST['case_mode'])) : 'upper',
        'overwrite'    => !empty($_POST['overwrite']),
        'include_vars' => !empty($_POST['include_vars']),
    );
    $ids = array_values(array_unique(array_filter(array_map('absint', (array) apply_filters('qgpe_sku_resolve_ids', $raw_ids, $sku_ctx)))));
    if (empty($ids)) {
        wp_send_json_error($i18n['msg_select_at_least_one']);
    }

    $pattern      = isset($_POST['pattern']) ? sanitize_text_field(wp_unslash($_POST['pattern'])) : '{CAT}-{ID}-{ATTR}';
    $case         = (isset($_POST['case_mode']) && sanitize_key(wp_unslash($_POST['case_mode'])) === 'lower') ? 'lower' : 'upper';
    $overwrite    = !empty($_POST['overwrite']);
    $include_vars = !empty($_POST['include_vars']);
    $batch_id     = function_exists('qgpe_generate_batch_id') ? qgpe_generate_batch_id('auto_sku') : '';
    $updated      = 0;
    $skipped      = 0;
    $items        = array();

    foreach ($ids as $pid) {
        $prod = wc_get_product($pid);
        if (!$prod) {
            continue;
        }
        $targets = array($prod);
        if ($include_vars && $prod->is_type('variable')) {
            foreach ($prod->get_children() as $vid) {
                $v = wc_get_product($vid);
                if ($v && $v->is_type('variation')) {
                    $targets[] = $v;
                }
            }
        }

        foreach ($targets as $item) {
            $item_id = $item->get_id();
            $old_sku = (string) $item->get_sku();
            if ($old_sku !== '' && !$overwrite) {
                $skipped++;
                continue;
            }

            $new_sku = qgpe_generate_product_sku($item, $pattern, $case);
            try {
                $item->set_sku($new_sku);
                $item->save();
            } catch (Exception $e) {
                $skipped++;
                continue;
            }

            if (function_exists('qgpe_log_change')) {
                qgpe_log_change($item_id, $item->get_name(), 'sku', $old_sku, $new_sku, $batch_id, 'Auto SKU');
            }

            $items[$item_id] = $new_sku;
            $updated++;
        }
    }

    $is_fa = (function_exists('qgpe_get_resolved_language') ? qgpe_get_resolved_language() : get_option('_qgpe_plugin_language', 'en_US')) === 'fa_IR';
    $msg   = $is_fa
        ? sprintf('کد محصول (SKU) برای %d مورد ساخته شد (%d مورد رد شد).', $updated, $skipped)
        : sprintf('Generated SKUs for %d items (%d skipped).', $updated, $skipped);

    wp_send_json_success(array(
        'message' => $msg,
        'updated' => $updated,
        'skipped' => $skipped,
        'items'   => $items,
    ));
}

/* ==========================================================================
   4. PRINT-READY THERMAL & A4 BARCODE LABEL SHEET
   ========================================================================== */

add_action('admin_init', 'qgpe_maybe_render_barcode_labels_page');
function qgpe_maybe_render_barcode_labels_page() {
    if (!isset($_GET['qgpe_print_labels']) || sanitize_key(wp_unslash($_GET['qgpe_print_labels'])) !== '1') {
        return;
    }
    if (!current_user_can('manage_woocommerce')) {
        wp_die(esc_html__('You do not have permission to print labels.', 'quickgrid-product-editor'), 403);
    }
    check_admin_referer('qgpe_barcode_nonce', '_wpnonce');

    $raw_ids = isset($_GET['ids']) ? sanitize_text_field(wp_unslash($_GET['ids'])) : '';
    $ids     = array_values(array_unique(array_filter(array_map('absint', explode(',', $raw_ids)))));
    if (empty($ids)) {
        wp_die(esc_html__('No products selected for barcode labels.', 'quickgrid-product-editor'));
    }

    $size         = isset($_GET['size']) ? sanitize_key(wp_unslash($_GET['size'])) : '50x30';
    $copies_mode  = isset($_GET['copies_mode']) ? sanitize_key(wp_unslash($_GET['copies_mode'])) : 'fixed';
    $copies_fixed = isset($_GET['copies']) ? max(1, min(100, absint($_GET['copies']))) : 1;
    $show_store   = !empty($_GET['show_store']);
    $show_title   = !empty($_GET['show_title']);
    $show_price   = !empty($_GET['show_price']);
    $show_sku     = !empty($_GET['show_sku']);
    $include_vars = !empty($_GET['include_vars']);
    $auto_ean     = !empty($_GET['auto_ean']);
    $prefix       = isset($_GET['prefix']) ? sanitize_text_field(wp_unslash($_GET['prefix'])) : '200';

    $size_presets = array(
        '40x25' => array('w' => '40mm', 'h' => '25mm', 'grid' => false, 'font' => '8px',  'bar_h' => 30),
        '50x30' => array('w' => '50mm', 'h' => '30mm', 'grid' => false, 'font' => '9px',  'bar_h' => 38),
        '60x40' => array('w' => '60mm', 'h' => '40mm', 'grid' => false, 'font' => '10px', 'bar_h' => 48),
        'a4'    => array('w' => '64mm', 'h' => '34mm', 'grid' => true,  'font' => '9.5px','bar_h' => 38),
    );
    $preset     = isset($size_presets[$size]) ? $size_presets[$size] : $size_presets['50x30'];
    $store_name = get_bloginfo('name');
    $currency   = wp_strip_all_tags(html_entity_decode(qgpe_get_active_currency_symbol(), ENT_QUOTES, 'UTF-8'));
    $is_rtl     = qgpe_is_plugin_rtl();
    $is_fa      = (function_exists('qgpe_get_resolved_language') ? qgpe_get_resolved_language() : get_option('_qgpe_plugin_language', 'en_US')) === 'fa_IR';

    $labels = array();
    foreach ($ids as $pid) {
        $prod = wc_get_product($pid);
        if (!$prod) {
            continue;
        }
        $targets = array();
        if ($include_vars && $prod->is_type('variable')) {
            foreach ($prod->get_children() as $vid) {
                $v = wc_get_product($vid);
                if ($v && $v->is_type('variation')) {
                    $targets[] = $v;
                }
            }
            if (empty($targets)) {
                $targets[] = $prod;
            }
        } else {
            $targets[] = $prod;
        }

        foreach ($targets as $item) {
            $item_id = $item->get_id();
            $gtin    = method_exists($item, 'get_global_unique_id')
                ? (string) $item->get_global_unique_id()
                : (string) get_post_meta($item_id, '_global_unique_id', true);

            if ($gtin === '' && $auto_ean) {
                $gtin = qgpe_generate_unique_ean13($item_id, $prefix);
                if (method_exists($item, 'set_global_unique_id')) {
                    try {
                        $item->set_global_unique_id($gtin);
                        $item->save();
                    } catch (Exception $e) {
                        update_post_meta($item_id, '_global_unique_id', $gtin);
                    }
                } else {
                    update_post_meta($item_id, '_global_unique_id', $gtin);
                }
            }
            if ($gtin === '') {
                $gtin = qgpe_generate_unique_ean13($item_id, $prefix);
            }

            $price_raw = $item->get_sale_price() !== '' ? $item->get_sale_price() : $item->get_regular_price();
            $price_fmt = $price_raw !== '' ? (qgpe_format_price($price_raw) . ' ' . $currency) : '';

            $count = $copies_fixed;
            if ($copies_mode === 'stock') {
                $qty   = (int) $item->get_stock_quantity();
                $count = max(1, min(100, $qty > 0 ? $qty : 1));
            }

            for ($c = 0; $c < $count; $c++) {
                $labels[] = array(
                    'title' => $item->get_name(),
                    'sku'   => (string) $item->get_sku(),
                    'gtin'  => $gtin,
                    'price' => $price_fmt,
                );
                if (count($labels) >= 500) {
                    break 3;
                }
            }
        }
    }

    header('Content-Type: text/html; charset=UTF-8');
    ?>
    <!DOCTYPE html>
    <html dir="<?php echo $is_rtl ? 'rtl' : 'ltr'; ?>">
    <head>
        <meta charset="UTF-8" />
        <title><?php echo esc_html($is_fa ? 'چاپ لیبل بارکد QuickGrid' : 'QuickGrid Barcode Labels'); ?></title>
        <style>
            * { box-sizing: border-box; }
            body { margin: 0; padding: 16px; background: #f1f5f9; font-family: Tahoma, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; color: #0f172a; }
            .qpe-print-bar { max-width: 900px; margin: 0 auto 18px; background: #fff; border: 1px solid #cbd5e1; border-radius: 10px; padding: 12px 18px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
            .qpe-print-btn { background: #2563eb; color: #fff; border: none; border-radius: 8px; padding: 9px 22px; font-weight: 700; font-size: 13px; cursor: pointer; }
            .qpe-labels-sheet { display: flex; flex-wrap: wrap; gap: 6px; justify-content: center; max-width: <?php echo $preset['grid'] ? '210mm' : '100%'; ?>; margin: 0 auto; }
            .qpe-label-card {
                width: <?php echo esc_attr($preset['w']); ?>;
                height: <?php echo esc_attr($preset['h']); ?>;
                background: #fff;
                border: 1px dashed #94a3b8;
                padding: 2mm 2.5mm;
                display: flex;
                flex-direction: column;
                justify-content: space-between;
                align-items: center;
                text-align: center;
                overflow: hidden;
                page-break-inside: avoid;
                break-inside: avoid;
            }
            .qpe-lbl-store { font-size: 7.5px; font-weight: 700; color: #334155; text-transform: uppercase; line-height: 1.1; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%; }
            .qpe-lbl-title { font-size: <?php echo esc_attr($preset['font']); ?>; font-weight: 700; line-height: 1.2; max-height: 2.4em; overflow: hidden; width: 100%; }
            .qpe-lbl-barcode { width: 92%; max-width: 100%; margin: 1px auto; }
            .qpe-lbl-meta { width: 100%; display: flex; justify-content: space-between; align-items: center; font-size: 8px; font-weight: 700; gap: 4px; }
            @media print {
                body { background: #fff; padding: 0; margin: 0; }
                .qpe-print-bar { display: none !important; }
                .qpe-labels-sheet { gap: <?php echo $preset['grid'] ? '3mm' : '0'; ?>; margin: 0; max-width: none; }
                .qpe-label-card { border: none; <?php echo $preset['grid'] ? '' : 'page-break-after: always; break-after: page;'; ?> }
                <?php if (!$preset['grid']) : ?>
                @page { size: <?php echo esc_attr($preset['w'] . ' ' . $preset['h']); ?>; margin: 0; }
                <?php else : ?>
                @page { size: A4 portrait; margin: 8mm; }
                <?php endif; ?>
            }
        </style>
    </head>
    <body>
        <div class="qpe-print-bar">
            <div>
                <strong><?php echo esc_html($is_fa ? 'پیش‌نمایش چاپ لیبل بارکد (EAN-13)' : 'Thermal / A4 Barcode Label Preview'); ?></strong>
                <span style="color:#64748b; font-size:12px; margin-inline-start:10px;">
                    <?php echo esc_html(sprintf($is_fa ? '%d لیبل آماده چاپ (%s)' : '%d labels ready (%s)', count($labels), strtoupper($size))); ?>
                </span>
            </div>
            <div style="display:flex; gap:8px;">
                <button type="button" class="qpe-print-btn" onclick="window.print();">&#128424; <?php echo esc_html($is_fa ? 'چاپ لیبل‌ها / ذخیره PDF' : 'Print Labels / Save PDF'); ?></button>
            </div>
        </div>
        <div class="qpe-labels-sheet">
            <?php foreach ($labels as $lbl) : ?>
                <div class="qpe-label-card">
                    <?php if ($show_store) : ?>
                        <div class="qpe-lbl-store"><?php echo esc_html($store_name); ?></div>
                    <?php endif; ?>
                    <?php if ($show_title) : ?>
                        <div class="qpe-lbl-title"><?php echo esc_html($lbl['title']); ?></div>
                    <?php endif; ?>
                    <div class="qpe-lbl-barcode">
                        <?php echo qgpe_render_ean13_svg($lbl['gtin'], $preset['bar_h']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </div>
                    <?php if ($show_sku || $show_price) : ?>
                        <div class="qpe-lbl-meta">
                            <span><?php echo $show_sku && $lbl['sku'] !== '' ? esc_html('SKU: ' . $lbl['sku']) : ''; ?></span>
                            <span><?php echo $show_price && $lbl['price'] !== '' ? esc_html($lbl['price']) : ''; ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </body>
    </html>
    <?php
    exit;
}

/* ==========================================================================
   5. RENDER MODAL FOR AUTO BARCODE (EAN-13), AUTO SKU & LABEL PRINTING
   ========================================================================== */

add_action('qgpe_main_page_after_modals', 'qgpe_render_barcode_sku_modal', 10, 3);
function qgpe_render_barcode_sku_modal($i18n, $rtl_class, $dir_attr) {
    $is_fa = (function_exists('qgpe_get_resolved_language') ? qgpe_get_resolved_language() : get_option('_qgpe_plugin_language', 'en_US')) === 'fa_IR';
    ?>
    <div class="qpe-modal-overlay<?php echo esc_attr($rtl_class); ?>" id="qpe-barcode-modal" dir="<?php echo esc_attr($dir_attr); ?>" style="z-index: 999998;">
        <div class="qpe-modal-box" style="max-width: 640px;">
            <div class="qpe-modal-header" style="background: #f8fafc;">
                <h2 style="margin: 0; font-size: 15px;">&#128203; <?php echo esc_html($is_fa ? 'تولید بارکد EAN-13، ساخت خودکار SKU و چاپ لیبل' : 'Auto Barcode (EAN-13), Auto SKU & Thermal Label Print'); ?></h2>
                <button type="button" class="qpe-barcode-modal-close qpe-modal-close">&times;</button>
            </div>

            <div class="qpe-modal-body" style="padding: 18px 22px;">
                <div style="display: flex; gap: 6px; margin-bottom: 16px; border-bottom: 1px solid #e2e8f0; padding-bottom: 10px; flex-wrap: wrap;">
                    <button type="button" class="button button-primary qpe-bc-tab-btn" data-tab="ean13"><?php echo esc_html($is_fa ? 'بارکد EAN-13' : 'Auto EAN-13'); ?></button>
                    <button type="button" class="button button-secondary qpe-bc-tab-btn" data-tab="sku"><?php echo esc_html($is_fa ? 'ساخت خودکار SKU' : 'Auto SKU'); ?></button>
                    <button type="button" class="button button-secondary qpe-bc-tab-btn" data-tab="labels"><?php echo esc_html($is_fa ? 'چاپ لیبل بارکد' : 'Print Labels'); ?></button>
                </div>

                <div id="qpe-bc-status-box" style="display:none; padding: 10px 14px; border-radius: 8px; margin-bottom: 14px; font-size: 12.5px; font-weight: 600;"></div>

                <!-- TAB 1: AUTO EAN-13 -->
                <div class="qpe-bc-panel" id="qpe-bc-panel-ean13">
                    <p style="margin: 0 0 12px; color: #475569; font-size: 12.5px;">
                        <?php echo esc_html($is_fa ? 'برای ردیف‌های انتخاب‌شده در جدول، بارکد ۱۳ رقمی استاندارد EAN-13 با رقم کنترلی معتبر تولید و در فیلد GTIN/بارکد ووکامرس ذخیره می‌کند.' : 'Generates mathematically valid GS1 EAN-13 barcodes with modulo-10 checksums into WooCommerce native GTIN/Barcode field for selected rows.'); ?>
                    </p>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                        <div>
                            <label style="font-weight: 600; font-size: 12px; display: block; margin-bottom: 4px;"><?php echo esc_html($is_fa ? 'پیشوند ۳ رقمی بارکد (Prefix)' : '3-Digit Prefix'); ?></label>
                            <input type="text" id="qpe-bc-prefix" value="<?php echo esc_attr($is_fa ? '626' : '200'); ?>" maxlength="3" class="widefat" style="direction: ltr;" />
                            <span style="font-size: 11px; color: #64748b;"><?php echo esc_html($is_fa ? '۲۰۰: داخلی فروشگاه | ۶۲۶: ایران' : '200–299: In-store internal | 626: Iran'); ?></span>
                        </div>
                        <div style="display: flex; flex-direction: column; justify-content: center; gap: 8px; padding-top: 10px;">
                            <label style="font-size: 12px;"><input type="checkbox" id="qpe-bc-include-vars" value="1" checked /> <?php echo esc_html($is_fa ? 'شامل متغیرهای محصول' : 'Include Variations'); ?></label>
                            <label style="font-size: 12px;"><input type="checkbox" id="qpe-bc-overwrite" value="1" /> <?php echo esc_html($is_fa ? 'بازنویسی بارکدهای موجود' : 'Overwrite existing barcodes'); ?></label>
                            <label style="font-size: 12px;"><input type="checkbox" id="qpe-bc-copy-to-sku" value="1" /> <?php echo esc_html($is_fa ? 'کپی بارکد در فیلد SKU (در صورت خالی بودن)' : 'Copy barcode to SKU (if SKU is empty)'); ?></label>
                        </div>
                    </div>
                    <button type="button" id="qpe-run-generate-barcodes-btn" class="button button-primary qpe-btn-custom" style="width:100%; justify-content:center;">
                        <?php echo esc_html($is_fa ? 'تولید بارکد EAN-13 برای انتخاب‌شده‌ها' : 'Generate EAN-13 Barcodes for Selected'); ?>
                    </button>
                </div>

                <!-- TAB 2: AUTO SKU -->
                <div class="qpe-bc-panel" id="qpe-bc-panel-sku" style="display: none;">
                    <p style="margin: 0 0 12px; color: #475569; font-size: 12.5px;">
                        <?php echo esc_html($is_fa ? 'تولید خودکار و یکتای کد محصول (SKU) بر اساس الگوی دلخواه.' : 'Generate unique, clean SKUs automatically using your custom pattern.'); ?>
                    </p>
                    <div style="margin-bottom: 12px;">
                        <label style="font-weight: 600; font-size: 12px; display: block; margin-bottom: 4px;"><?php echo esc_html($is_fa ? 'الگوی SKU' : 'SKU Pattern'); ?></label>
                        <input type="text" id="qpe-sku-pattern" value="{CAT}-{ID}-{ATTR}" class="widefat" style="direction: ltr; font-family: monospace;" />
                        <span style="font-size: 11px; color: #64748b; display: block; margin-top: 4px;">
                            <?php echo esc_html($is_fa ? 'متغیرهای مجاز: {CAT} دسته، {ID} شناسه، {PID} شناسه والد، {SLUG} نام، {ATTR} ویژگی متغیر، {RAND} تصادفی' : 'Tokens: {CAT} category, {ID} ID, {PID} parent ID, {SLUG} name, {ATTR} variation attrs, {RAND} random'); ?>
                        </span>
                        <div style="margin-top: 6px; font-size: 11.5px; color: #1e40af; background: #eff6ff; padding: 6px 10px; border-radius: 6px;">
                            <?php echo esc_html($is_fa ? 'نمونه خروجی:' : 'Preview:'); ?> <code id="qpe-sku-pattern-preview">SHOE-1042-BLK</code>
                        </div>
                    </div>
                    <div style="display: flex; gap: 16px; flex-wrap: wrap; margin-bottom: 14px; font-size: 12px;">
                        <label><input type="checkbox" id="qpe-sku-include-vars" value="1" checked /> <?php echo esc_html($is_fa ? 'شامل متغیرها' : 'Include Variations'); ?></label>
                        <label><input type="checkbox" id="qpe-sku-overwrite" value="1" /> <?php echo esc_html($is_fa ? 'بازنویسی SKUهای موجود' : 'Overwrite existing SKUs'); ?></label>
                        <select id="qpe-sku-case" style="font-size: 12px;">
                            <option value="upper">UPPERCASE</option>
                            <option value="lower">lowercase</option>
                        </select>
                    </div>
                    <button type="button" id="qpe-run-generate-skus-btn" class="button button-primary qpe-btn-custom" style="width:100%; justify-content:center;">
                        <?php echo esc_html($is_fa ? 'ساخت خودکار SKU برای انتخاب‌شده‌ها' : 'Generate Auto SKUs for Selected'); ?>
                    </button>
                </div>

                <!-- TAB 3: THERMAL LABEL PRINT -->
                <div class="qpe-bc-panel" id="qpe-bc-panel-labels" style="display: none;">
                    <p style="margin: 0 0 12px; color: #475569; font-size: 12.5px;">
                        <?php echo esc_html($is_fa ? 'چاپ لیبل بارکد وکتور SVG آماده پرینترهای حرارتی (لیبل‌زن) و کاغذ A4.' : 'Print crisp SVG vector barcode labels ready for thermal label printers and A4 sheets.'); ?>
                    </p>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                        <div>
                            <label style="font-weight: 600; font-size: 12px; display: block; margin-bottom: 4px;"><?php echo esc_html($is_fa ? 'سایز لیبل' : 'Label Size'); ?></label>
                            <select id="qpe-lbl-size" class="widefat">
                                <option value="50x30" selected>50 × 30 mm (Thermal Standard)</option>
                                <option value="40x25">40 × 25 mm (Thermal Compact)</option>
                                <option value="60x40">60 × 40 mm (Thermal Large)</option>
                                <option value="a4">A4 Sheet (3-Column Grid)</option>
                            </select>
                        </div>
                        <div>
                            <label style="font-weight: 600; font-size: 12px; display: block; margin-bottom: 4px;"><?php echo esc_html($is_fa ? 'تعداد نسخه از هر کالا' : 'Copies per Item'); ?></label>
                            <div style="display:flex; gap:6px;">
                                <select id="qpe-lbl-copies-mode" style="flex:1;">
                                    <option value="fixed"><?php echo esc_html($is_fa ? 'تعداد ثابت' : 'Fixed count'); ?></option>
                                    <option value="stock"><?php echo esc_html($is_fa ? 'به تعداد موجودی انبار' : 'Match stock qty'); ?></option>
                                </select>
                                <input type="number" id="qpe-lbl-copies" value="1" min="1" max="100" style="width: 64px;" />
                            </div>
                        </div>
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; background: #f8fafc; padding: 10px 12px; border: 1px solid #e2e8f0; border-radius: 8px; margin-bottom: 14px; font-size: 12px;">
                        <label><input type="checkbox" id="qpe-lbl-show-store" value="1" checked /> <?php echo esc_html($is_fa ? 'نام فروشگاه' : 'Store Name'); ?></label>
                        <label><input type="checkbox" id="qpe-lbl-show-title" value="1" checked /> <?php echo esc_html($is_fa ? 'نام محصول' : 'Product Title'); ?></label>
                        <label><input type="checkbox" id="qpe-lbl-show-price" value="1" checked /> <?php echo esc_html($is_fa ? 'قیمت' : 'Price'); ?></label>
                        <label><input type="checkbox" id="qpe-lbl-show-sku" value="1" checked /> <?php echo esc_html($is_fa ? 'کد محصول (SKU)' : 'SKU'); ?></label>
                        <label><input type="checkbox" id="qpe-lbl-include-vars" value="1" checked /> <?php echo esc_html($is_fa ? 'چاپ لیبل برای متغیرها' : 'Include Variations'); ?></label>
                        <label><input type="checkbox" id="qpe-lbl-auto-ean" value="1" checked /> <?php echo esc_html($is_fa ? 'ساخت خودکار EAN-13 اگر نداشت' : 'Auto-create EAN-13 if missing'); ?></label>
                    </div>
                    <button type="button" id="qpe-open-print-labels-btn" class="button button-primary qpe-btn-custom" style="width:100%; justify-content:center; background:#0f172a !important; border-color:#0f172a !important;">
                        &#128424; <?php echo esc_html($is_fa ? 'باز کردن صفحه چاپ لیبل بارکد' : 'Open Printable Barcode Labels'); ?>
                    </button>
                </div>
            </div>

            <div class="qpe-modal-footer">
                <button type="button" class="button button-secondary qpe-barcode-modal-close"><?php echo esc_html($i18n['modal_close']); ?></button>
            </div>
        </div>
    </div>

    <!-- SINGLE PRODUCT BARCODE PREVIEW POPUP -->
    <div class="qpe-modal-overlay<?php echo esc_attr($rtl_class); ?>" id="qpe-single-barcode-popup" dir="<?php echo esc_attr($dir_attr); ?>" style="z-index: 999999; display: none;">
        <div class="qpe-modal-box" style="max-width: 440px;">
            <div class="qpe-modal-header" style="background: #f8fafc;">
                <h2 style="margin: 0; font-size: 14.5px; display:flex; align-items:center; gap:7px;">
                    <svg width="18" height="14" viewBox="0 0 18 14" fill="currentColor" aria-hidden="true"><rect x="0" y="0" width="2" height="14"/><rect x="3" y="0" width="1" height="14"/><rect x="5" y="0" width="2" height="14"/><rect x="8" y="0" width="1" height="14"/><rect x="10" y="0" width="3" height="14"/><rect x="14" y="0" width="1" height="14"/><rect x="16" y="0" width="2" height="14"/></svg>
                    <span><?php echo esc_html($is_fa ? 'پیش‌نمایش بارکد محصول' : 'Product Barcode Preview'); ?></span>
                </h2>
                <button type="button" class="qpe-single-bc-close qpe-modal-close">&times;</button>
            </div>
            <div class="qpe-modal-body" style="padding: 18px 20px; text-align: center;">
                <div id="qpe-single-bc-title" style="font-weight: 700; font-size: 14px; color: #0f172a; margin-bottom: 4px;"></div>
                <div id="qpe-single-bc-meta" style="font-size: 12px; color: #64748b; margin-bottom: 14px;"></div>

                <div id="qpe-single-bc-svg-box" style="background: #ffffff; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 18px 14px; margin-bottom: 12px; display:flex; align-items:center; justify-content:center; min-height: 118px; direction: ltr;"></div>

                <div id="qpe-single-bc-badge" style="font-size: 12px; margin-bottom: 14px; padding: 6px 10px; border-radius: 8px; display: inline-block;"></div>

                <div style="display: flex; gap: 8px; flex-wrap: wrap; justify-content: center;">
                    <button type="button" id="qpe-single-bc-gen-btn" class="button button-primary qpe-btn-custom" style="display:none;">
                        <?php echo esc_html($is_fa ? 'ساخت بارکد EAN-13' : 'Generate EAN-13'); ?>
                    </button>
                    <button type="button" id="qpe-single-bc-print-btn" class="button button-primary qpe-btn-custom" style="background:#0f172a !important; border-color:#0f172a !important;">
                        &#128424; <?php echo esc_html($is_fa ? 'چاپ لیبل' : 'Print Label'); ?>
                    </button>
                    <button type="button" id="qpe-single-bc-download-btn" class="button button-secondary qpe-btn-custom">
                        &#11015; <?php echo esc_html($is_fa ? 'دانلود SVG' : 'Download SVG'); ?>
                    </button>
                    <button type="button" id="qpe-single-bc-copy-btn" class="button button-secondary qpe-btn-custom">
                        &#128203; <?php echo esc_html($is_fa ? 'کپی کد' : 'Copy Code'); ?>
                    </button>
                </div>
            </div>
            <div class="qpe-modal-footer">
                <button type="button" class="button button-secondary qpe-single-bc-close"><?php echo esc_html($i18n['modal_close']); ?></button>
            </div>
        </div>
    </div>

    <!-- SINGLE PRODUCT QR CODE POPUP (PRODUCT PERMALINK) -->
    <div class="qpe-modal-overlay<?php echo esc_attr($rtl_class); ?>" id="qpe-single-qr-popup" dir="<?php echo esc_attr($dir_attr); ?>" style="z-index: 999999; display: none;">
        <div class="qpe-modal-box" style="max-width: 440px;">
            <div class="qpe-modal-header" style="background: #f8fafc;">
                <h2 style="margin: 0; font-size: 14.5px; display:flex; align-items:center; gap:7px;">
                    <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M1 1h5v5H1V1zm1.5 1.5v2h2v-2h-2zM10 1h5v5h-5V1zm1.5 1.5v2h2v-2h-2zM1 10h5v5H1v-5zm1.5 1.5v2h2v-2h-2zM8 8h2v2H8V8zm2 2h2v2h-2v-2zm2-2h3v2h-3V8zm-4 4h2v3H8v-3zm4 0h3v3h-3v-3z"/></svg>
                    <span><?php echo esc_html(!empty($i18n['qr_popup_title']) ? $i18n['qr_popup_title'] : 'Product QR Code'); ?></span>
                </h2>
                <button type="button" class="qpe-single-qr-close qpe-modal-close">&times;</button>
            </div>
            <div class="qpe-modal-body" style="padding: 18px 20px; text-align: center;">
                <div id="qpe-single-qr-title" style="font-weight: 700; font-size: 14px; color: #0f172a; margin-bottom: 4px;"></div>
                <div id="qpe-single-qr-meta" style="font-size: 12px; color: #64748b; margin-bottom: 12px;"></div>

                <div id="qpe-single-qr-svg-box" style="background: #ffffff; border: 1.5px solid #e2e8f0; border-radius: 14px; padding: 16px; margin: 0 auto 12px; display:inline-flex; align-items:center; justify-content:center; min-width: 224px; min-height: 224px;"></div>

                <div style="margin-bottom: 14px;">
                    <a id="qpe-single-qr-url-link" href="#" target="_blank" rel="noopener noreferrer" style="display:inline-block; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; direction: ltr; font-size: 11.5px; color: #2563eb; background: #eff6ff; padding: 5px 10px; border-radius: 8px; text-decoration: none;"></a>
                </div>

                <div style="display: flex; gap: 7px; flex-wrap: wrap; justify-content: center;">
                    <button type="button" id="qpe-single-qr-print-btn" class="button button-primary qpe-btn-custom" style="background:#0f172a !important; border-color:#0f172a !important;">
                        &#128424; <?php echo esc_html(!empty($i18n['qr_print']) ? $i18n['qr_print'] : 'Print QR'); ?>
                    </button>
                    <button type="button" id="qpe-single-qr-png-btn" class="button button-primary qpe-btn-custom">
                        &#11015; <?php echo esc_html(!empty($i18n['qr_download_png']) ? $i18n['qr_download_png'] : 'Download PNG'); ?>
                    </button>
                    <button type="button" id="qpe-single-qr-svg-btn" class="button button-secondary qpe-btn-custom">
                        &#11015; <?php echo esc_html(!empty($i18n['qr_download_svg']) ? $i18n['qr_download_svg'] : 'Download SVG'); ?>
                    </button>
                    <button type="button" id="qpe-single-qr-copy-btn" class="button button-secondary qpe-btn-custom">
                        &#128279; <?php echo esc_html(!empty($i18n['qr_copy_link']) ? $i18n['qr_copy_link'] : 'Copy Link'); ?>
                    </button>
                </div>
            </div>
            <div class="qpe-modal-footer">
                <button type="button" class="button button-secondary qpe-single-qr-close"><?php echo esc_html($i18n['modal_close']); ?></button>
            </div>
        </div>
    </div>
    <?php
}
