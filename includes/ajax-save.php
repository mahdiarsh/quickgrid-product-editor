<?php
/**
 * High-Performance AJAX Handlers – Product Saving Engine, Bulk Price & Variations Saver
 *
 * @package QuickGrid_Product_Editor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Helper: Detect active product brand taxonomy.
 *
 * @return string
 */
function qgpe_get_brand_taxonomy() {
    if (taxonomy_exists('product_brand')) {
        return 'product_brand';
    }
    $taxonomies = get_object_taxonomies('product', 'names');
    if (is_array($taxonomies)) {
        foreach ($taxonomies as $tax) {
            if (is_string($tax) && strpos(strtolower($tax), 'brand') !== false) {
                return $tax;
            }
        }
    }
    return '';
}

/**
 * Parse Jalali or Gregorian date/time string and apply it cleanly to a WC_Product's date_created.
 *
 * @param WC_Product $product  Product instance.
 * @param string     $raw_date Raw date string (Jalali YYYY/MM/DD HH:MM or Gregorian YYYY-MM-DDTHH:MM).
 */
function qgpe_apply_product_date_created($product, $raw_date) {
    $clean = trim(sanitize_text_field((string) $raw_date));
    if ($clean === '') {
        return;
    }
    if (function_exists('qgpe_parse_flexible_date_to_timestamp')) {
        $ts = qgpe_parse_flexible_date_to_timestamp($clean, false);
        if ($ts > 0) {
            $product->set_date_created($ts);
            return;
        }
    }
    $product->set_date_created($clean);
}

/**
 * Validate and apply regular & sale prices onto a WC_Product cleanly,
 * keeping active _price synced and preventing WooCommerce from silently wiping sale_price.
 *
 * @param WC_Product           $product  Product or variation instance.
 * @param bool                 $has_reg  Whether regular_price was supplied in request.
 * @param mixed                $raw_reg  Raw regular price value.
 * @param bool                 $has_sale Whether sale_price was supplied in request.
 * @param mixed                $raw_sale Raw sale price value.
 * @param array<string,string> $i18n     Localized strings.
 * @return true|WP_Error
 */
function qgpe_apply_validated_product_prices($product, $has_reg, $raw_reg, $has_sale, $raw_sale, $i18n = array()) {
    if (!$has_reg && !$has_sale) {
        return true;
    }

    $reg_val  = $has_reg ? qgpe_sanitize_price_input($raw_reg) : (string) $product->get_regular_price('edit');
    $sale_val = $has_sale ? qgpe_sanitize_price_input($raw_sale) : (string) $product->get_sale_price('edit');

    if ($sale_val !== '') {
        if ($reg_val === '' || (float) $sale_val >= (float) $reg_val) {
            $err_msg = !empty($i18n['bulk_err_sale_gt_reg'])
                ? $i18n['bulk_err_sale_gt_reg']
                : __('Sale price must be less than regular price.', 'quickgrid-product-editor');
            return new WP_Error('qgpe_invalid_sale_price', $err_msg);
        }
    }

    if ($has_reg) {
        $product->set_regular_price($reg_val);
    }
    if ($has_sale) {
        $product->set_sale_price($sale_val);
    }

    // Sync active _price immediately respecting any scheduled sale window
    $sale_active = ($sale_val !== '' && $reg_val !== '' && (float) $sale_val < (float) $reg_val);
    if ($sale_active) {
        $now       = time();
        $date_from = $product->get_date_on_sale_from('edit');
        $date_to   = $product->get_date_on_sale_to('edit');
        if ($date_from && $date_from->getTimestamp() > $now) {
            $sale_active = false;
        }
        if ($date_to && $date_to->getTimestamp() < $now) {
            $sale_active = false;
        }
    }
    $product->set_price($sale_active ? $sale_val : $reg_val);

    return true;
}

/**
 * Save quick inline changes for a single table row.
 */
add_action('wp_ajax_qgpe_save_product', 'qgpe_save_product_callback');
function qgpe_save_product_callback() {
    check_ajax_referer('qgpe_save_nonce', 'nonce');
    $i18n = qgpe_get_i18n_strings();

    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error($i18n['msg_access_denied']);
    }

    $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
    $product    = $product_id ? wc_get_product($product_id) : false;
    if (!$product) {
        wp_send_json_error($i18n['msg_product_not_found']);
    }

    $before_snapshot  = function_exists('qgpe_capture_product_snapshot') ? qgpe_capture_product_snapshot($product, false) : array();
    $old_short_desc   = trim(wp_strip_all_tags((string) $product->get_short_description()));
    $old_full_desc    = trim(wp_strip_all_tags((string) $product->get_description()));
    $product_name_log = $product->get_name();

    if (isset($_POST['title'])) {
        $product->set_name(sanitize_text_field(wp_unslash($_POST['title'])));
    }
    if (isset($_POST['sku'])) {
        try {
            $product->set_sku(sanitize_text_field(wp_unslash($_POST['sku'])));
        } catch (Exception $e) {
            // Keep existing SKU on conflict
        }
    }
    if (isset($_POST['gtin'])) {
        $gtin_val = sanitize_text_field(wp_unslash($_POST['gtin']));
        if (method_exists($product, 'set_global_unique_id')) {
            try {
                $product->set_global_unique_id($gtin_val);
            } catch (Exception $e) {
                update_post_meta($product_id, '_global_unique_id', $gtin_val);
            }
        } else {
            update_post_meta($product_id, '_global_unique_id', $gtin_val);
        }
    }
    if (isset($_POST['short_desc'])) {
        $short_desc = wp_kses_post(wp_unslash($_POST['short_desc']));
        $product->set_short_description($short_desc);
    }
    if (isset($_POST['full_desc'])) {
        $full_desc = wp_kses_post(wp_unslash($_POST['full_desc']));
        $product->set_description($full_desc);
    }

    if ($product->get_type() !== 'variable') {
        $price_res = qgpe_apply_validated_product_prices(
            $product,
            isset($_POST['regular_price']),
            isset($_POST['regular_price']) ? sanitize_text_field(wp_unslash($_POST['regular_price'])) : '',
            isset($_POST['sale_price']),
            isset($_POST['sale_price']) ? sanitize_text_field(wp_unslash($_POST['sale_price'])) : '',
            $i18n
        );
        if (is_wp_error($price_res)) {
            wp_send_json_error($price_res->get_error_message());
        }
    }

    if (isset($_POST['manage_stock'])) {
        $manage_stock_checked = sanitize_key(wp_unslash($_POST['manage_stock'])) === 'yes';
        $product->set_manage_stock($manage_stock_checked);

        if ($manage_stock_checked && isset($_POST['stock']) && $_POST['stock'] !== '') {
            $stock_int = intval(qgpe_to_english_digits(sanitize_text_field(wp_unslash($_POST['stock']))));
            $product->set_stock_quantity($stock_int);
        } else {
            $product->set_stock_quantity('');
        }
    }

    if (isset($_POST['stock_status'])) {
        $status_val = sanitize_text_field(wp_unslash($_POST['stock_status']));
        if (in_array($status_val, array('instock', 'outofstock', 'onbackorder'), true)) {
            $product->set_stock_status($status_val);
        }
    }

    if (isset($_POST['weight'])) {
        $product->set_weight(sanitize_text_field(wp_unslash($_POST['weight'])));
    }
    if (isset($_POST['length'])) {
        $product->set_length(sanitize_text_field(wp_unslash($_POST['length'])));
    }
    if (isset($_POST['width'])) {
        $product->set_width(sanitize_text_field(wp_unslash($_POST['width'])));
    }
    if (isset($_POST['height'])) {
        $product->set_height(sanitize_text_field(wp_unslash($_POST['height'])));
    }

    if (isset($_POST['shipping_class'])) {
        $sc_slug = sanitize_text_field(wp_unslash($_POST['shipping_class']));
        $sc_term = $sc_slug !== '' ? get_term_by('slug', $sc_slug, 'product_shipping_class') : false;
        $product->set_shipping_class_id($sc_term ? $sc_term->term_id : 0);
    }

    if (isset($_POST['visibility'])) {
        $vis = sanitize_text_field(wp_unslash($_POST['visibility']));
        if (in_array($vis, array('visible', 'catalog', 'search', 'hidden'), true)) {
            $product->set_catalog_visibility($vis);
        }
    }
    if (isset($_POST['reviews_allowed'])) {
        $product->set_reviews_allowed(sanitize_key(wp_unslash($_POST['reviews_allowed'])) === 'yes');
    }
    if (isset($_POST['date']) && !empty($_POST['date'])) {
        qgpe_apply_product_date_created($product, sanitize_text_field(wp_unslash($_POST['date'])));
    }
    if (isset($_POST['password'])) {
        $product->set_post_password(sanitize_text_field(wp_unslash($_POST['password'])));
    }
    if (isset($_POST['status'])) {
        $post_status = sanitize_text_field(wp_unslash($_POST['status']));
        if (in_array($post_status, array('publish', 'draft', 'private'), true)) {
            $product->set_status($post_status);
        }
    }
    if (isset($_POST['tax_status'])) {
        $ts = sanitize_key(wp_unslash($_POST['tax_status']));
        if (in_array($ts, array('taxable', 'shipping', 'none'), true)) {
            $product->set_tax_status($ts);
        }
    }
    if (isset($_POST['tax_class'])) {
        $product->set_tax_class(sanitize_text_field(wp_unslash($_POST['tax_class'])));
    }
    if (isset($_POST['backorders']) && !$product->is_type('variable')) {
        $bo = sanitize_key(wp_unslash($_POST['backorders']));
        if (in_array($bo, array('no', 'notify', 'yes'), true)) {
            $product->set_backorders($bo);
        }
    }

    // Apply Inline Locked Discount % BEFORE save so single $product->save() handles it cleanly without stale meta
    $locked_disc_old = null;
    $locked_disc_new = null;
    if (isset($_POST['locked_discount_pct']) && $product->get_type() !== 'variable') {
        $locked_disc_old = (string) get_post_meta($product_id, '_qgpe_locked_discount_pct', true);
        $raw_locked      = qgpe_sanitize_price_input(wp_unslash($_POST['locked_discount_pct']));
        $num_locked      = $raw_locked !== '' ? (float) $raw_locked : 0.0;
        $locked_disc_new = ($num_locked > 0 && $num_locked < 100) ? wc_format_decimal($num_locked, 2) : '';
        if ($locked_disc_new === '') {
            $product->delete_meta_data('_qgpe_locked_discount_pct');
        } else {
            $product->update_meta_data('_qgpe_locked_discount_pct', $locked_disc_new);
        }
    }

    $product->save();
    if (function_exists('wc_delete_product_transients')) {
        wc_delete_product_transients($product_id);
    }

    if ($locked_disc_old !== null && $locked_disc_old !== $locked_disc_new && function_exists('qgpe_log_change')) {
        qgpe_log_change($product_id, $product->get_name(), 'locked_discount_pct', $locked_disc_old, (string) $locked_disc_new);
    }

    // Sync parent variable product when saving an inline variation sub-row
    if ($product->is_type('variation') && $product->get_parent_id() > 0 && class_exists('WC_Product_Variable')) {
        WC_Product_Variable::sync($product->get_parent_id());
        if (function_exists('wc_delete_product_transients')) {
            wc_delete_product_transients($product->get_parent_id());
        }
    }

    // Inline Sale Dates (Jalali or Gregorian, WoodMart/Discount Rules friendly)
    $sale_dates_touched = false;
    if (isset($_POST['sale_date_from']) && function_exists('qgpe_parse_flexible_date_to_timestamp')) {
        $old_from = (string) get_post_meta($product_id, '_sale_price_dates_from', true);
        $raw_from = sanitize_text_field(wp_unslash($_POST['sale_date_from']));
        $ts_from  = qgpe_parse_flexible_date_to_timestamp($raw_from, false);
        $new_from = $ts_from > 0 ? (string) $ts_from : '';
        if ($new_from !== '') {
            update_post_meta($product_id, '_sale_price_dates_from', $new_from);
        } else {
            delete_post_meta($product_id, '_sale_price_dates_from');
        }
        if ($old_from !== $new_from) {
            $sale_dates_touched = true;
            if (function_exists('qgpe_log_change')) {
                qgpe_log_change($product_id, $product->get_name(), 'sale_date_from', $old_from, $new_from);
            }
        }
    }
    if (isset($_POST['sale_date_to']) && function_exists('qgpe_parse_flexible_date_to_timestamp')) {
        $old_to = (string) get_post_meta($product_id, '_sale_price_dates_to', true);
        $raw_to = sanitize_text_field(wp_unslash($_POST['sale_date_to']));
        $ts_to  = qgpe_parse_flexible_date_to_timestamp($raw_to, true);
        $new_to = $ts_to > 0 ? (string) $ts_to : '';
        if ($new_to !== '') {
            update_post_meta($product_id, '_sale_price_dates_to', $new_to);
        } else {
            delete_post_meta($product_id, '_sale_price_dates_to');
        }
        if ($old_to !== $new_to) {
            $sale_dates_touched = true;
            if (function_exists('qgpe_log_change')) {
                qgpe_log_change($product_id, $product->get_name(), 'sale_date_to', $old_to, $new_to);
            }
        }
    }
    if ($sale_dates_touched && function_exists('wc_delete_product_transients')) {
        wc_delete_product_transients($product_id);
    }

    if (isset($_POST['custom_meta']) && is_array($_POST['custom_meta'])) {
        $sanitized_custom_meta = array();
        foreach (wp_unslash($_POST['custom_meta']) as $cm_key => $cm_val) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            $clean_cm_key = sanitize_key((string) $cm_key);
            if ($clean_cm_key !== '') {
                $sanitized_custom_meta[$clean_cm_key] = is_array($cm_val)
                    ? array_map('sanitize_text_field', $cm_val)
                    : sanitize_text_field((string) $cm_val);
            }
        }
        do_action('qgpe_save_product_custom_meta', $product_id, $sanitized_custom_meta, '', '', $product->get_name());
    }

    $extra_fields = array();
    if (isset($_POST['featured'])) {
        $extra_fields['featured'] = sanitize_key(wp_unslash($_POST['featured']));
    }
    if (isset($_POST['menu_order'])) {
        $extra_fields['menu_order'] = sanitize_text_field(wp_unslash($_POST['menu_order']));
    }
    do_action('qgpe_save_product_extra_fields', $product_id, $product, $extra_fields, '', '');

    $brand_tax = qgpe_get_brand_taxonomy();
    if (isset($_POST['brand_id']) && $brand_tax !== '' && !$product->is_type('variation')) {
        $brand_id = absint($_POST['brand_id']);
        wp_set_object_terms($product_id, $brand_id > 0 ? array($brand_id) : array(), $brand_tax);
    }

    if (function_exists('qgpe_capture_product_snapshot') && function_exists('qgpe_log_product_diff')) {
        $after_snapshot = qgpe_capture_product_snapshot($product, false);
        qgpe_log_product_diff($product_id, $product->get_name() !== '' ? $product->get_name() : $product_name_log, $before_snapshot, $after_snapshot);

        if (isset($_POST['short_desc'])) {
            $new_short = trim(wp_strip_all_tags((string) $product->get_short_description()));
            qgpe_log_change($product_id, $product->get_name(), 'short_desc', $old_short_desc, $new_short);
        }
        if (isset($_POST['full_desc'])) {
            $new_full = trim(wp_strip_all_tags((string) $product->get_description()));
            qgpe_log_change($product_id, $product->get_name(), 'full_desc', $old_full_desc, $new_full);
        }
    }

    wp_send_json_success($i18n['msg_product_saved']);
}

/**
 * Save Full Product Modal Data (including inventory thresholds, backorders, attributes, variations, and SEO).
 */
add_action('wp_ajax_qgpe_save_full_product', 'qgpe_save_full_product_callback');
function qgpe_save_full_product_callback() {
    check_ajax_referer('qgpe_modal_nonce', 'nonce');
    $i18n = qgpe_get_i18n_strings();

    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error($i18n['msg_access_denied']);
    }

    try {
        $product_id   = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
        $product_type = isset($_POST['product_type']) ? sanitize_text_field(wp_unslash($_POST['product_type'])) : 'simple';

        $allowed_types = array('simple', 'variable', 'grouped', 'external');
        if (!in_array($product_type, $allowed_types, true)) {
            $product_type = 'simple';
        }

        if ($product_id > 0) {
            $product = wc_get_product($product_id);
            if ($product && $product->get_type() !== $product_type) {
                $classname = WC_Product_Factory::get_product_classname($product_id, $product_type);
                if (class_exists($classname)) {
                    $product = new $classname($product_id);
                }
            }
        } else {
            switch ($product_type) {
                case 'variable':
                    $product = new WC_Product_Variable();
                    break;
                case 'grouped':
                    $product = new WC_Product_Grouped();
                    break;
                case 'external':
                    $product = new WC_Product_External();
                    break;
                default:
                    $product = new WC_Product_Simple();
                    break;
            }
        }

        if (!$product) {
            wp_send_json_error($i18n['msg_product_not_found']);
        }

        $is_new_product  = ($product_id === 0);
        $before_snapshot = (!$is_new_product && function_exists('qgpe_capture_product_snapshot'))
            ? qgpe_capture_product_snapshot($product, true)
            : array();
        $product_name_log = $product->get_name();

        if (isset($_POST['title'])) {
            $new_title = sanitize_text_field(wp_unslash($_POST['title']));
            $product->set_name($new_title);
            if ($product_name_log === '') {
                $product_name_log = $new_title;
            }
        }
        if (isset($_POST['sku'])) {
            try {
                $product->set_sku(sanitize_text_field(wp_unslash($_POST['sku'])));
            } catch (Exception $e) {
                // Keep existing SKU on duplicate conflict
            }
        }

        $gtin_fallback_val = null;
        if (isset($_POST['gtin'])) {
            $gtin_val = sanitize_text_field(wp_unslash($_POST['gtin']));
            if (method_exists($product, 'set_global_unique_id')) {
                $product->set_global_unique_id($gtin_val);
            } else {
                $gtin_fallback_val = $gtin_val;
            }
        }

        if (isset($_POST['is_virtual'])) {
            $product->set_virtual(sanitize_key(wp_unslash($_POST['is_virtual'])) === 'yes');
        }
        if (isset($_POST['is_downloadable'])) {
            $product->set_downloadable(sanitize_key(wp_unslash($_POST['is_downloadable'])) === 'yes');
        }
        if (isset($_POST['slug']) && !empty($_POST['slug'])) {
            $product->set_slug(sanitize_title(wp_unslash($_POST['slug'])));
        }

        if ($product_type !== 'variable') {
            $price_res = qgpe_apply_validated_product_prices(
                $product,
                isset($_POST['regular_price']),
                isset($_POST['regular_price']) ? sanitize_text_field(wp_unslash($_POST['regular_price'])) : '',
                isset($_POST['sale_price']),
                isset($_POST['sale_price']) ? sanitize_text_field(wp_unslash($_POST['sale_price'])) : '',
                $i18n
            );
            if (is_wp_error($price_res)) {
                wp_send_json_error($price_res->get_error_message());
            }
        }

        $manage_stock = isset($_POST['manage_stock']) && sanitize_key(wp_unslash($_POST['manage_stock'])) === 'yes';
        $product->set_manage_stock($manage_stock);

        if ($manage_stock && isset($_POST['stock']) && $_POST['stock'] !== '') {
            $stock_int = intval(qgpe_to_english_digits(sanitize_text_field(wp_unslash($_POST['stock']))));
            $product->set_stock_quantity($stock_int);
        } else {
            $product->set_stock_quantity('');
        }

        if (isset($_POST['backorders'])) {
            $backorders = sanitize_text_field(wp_unslash($_POST['backorders']));
            if (in_array($backorders, array('no', 'notify', 'yes'), true)) {
                $product->set_backorders($backorders);
            }
        }
        if (isset($_POST['low_stock_amount'])) {
            $raw_low = sanitize_text_field(wp_unslash($_POST['low_stock_amount']));
            $product->set_low_stock_amount($raw_low !== '' ? absint(qgpe_to_english_digits($raw_low)) : '');
        }

        if (isset($_POST['stock_status'])) {
            $st_val = sanitize_text_field(wp_unslash($_POST['stock_status']));
            if (in_array($st_val, array('instock', 'outofstock', 'onbackorder'), true)) {
                $product->set_stock_status($st_val);
            }
        }
        if (isset($_POST['sold_individually'])) {
            $product->set_sold_individually(sanitize_key(wp_unslash($_POST['sold_individually'])) === 'yes');
        }

        if (isset($_POST['weight'])) {
            $product->set_weight(sanitize_text_field(wp_unslash($_POST['weight'])));
        }
        if (isset($_POST['length'])) {
            $product->set_length(sanitize_text_field(wp_unslash($_POST['length'])));
        }
        if (isset($_POST['width'])) {
            $product->set_width(sanitize_text_field(wp_unslash($_POST['width'])));
        }
        if (isset($_POST['height'])) {
            $product->set_height(sanitize_text_field(wp_unslash($_POST['height'])));
        }

        if (isset($_POST['shipping_class'])) {
            $sc_slug = sanitize_text_field(wp_unslash($_POST['shipping_class']));
            $sc_term = $sc_slug !== '' ? get_term_by('slug', $sc_slug, 'product_shipping_class') : false;
            $product->set_shipping_class_id($sc_term ? $sc_term->term_id : 0);
        }

        if (isset($_POST['visibility'])) {
            $vis = sanitize_text_field(wp_unslash($_POST['visibility']));
            if (in_array($vis, array('visible', 'catalog', 'search', 'hidden'), true)) {
                $product->set_catalog_visibility($vis);
            }
        }
        if (isset($_POST['reviews_allowed'])) {
            $product->set_reviews_allowed(sanitize_key(wp_unslash($_POST['reviews_allowed'])) === 'yes');
        }
        if (isset($_POST['date']) && !empty($_POST['date'])) {
            qgpe_apply_product_date_created($product, sanitize_text_field(wp_unslash($_POST['date'])));
        }
        if (isset($_POST['password'])) {
            $product->set_post_password(sanitize_text_field(wp_unslash($_POST['password'])));
        }
        if (isset($_POST['status'])) {
            $post_status = sanitize_text_field(wp_unslash($_POST['status']));
            if (in_array($post_status, array('publish', 'draft', 'private'), true)) {
                $product->set_status($post_status);
            }
        }

        if (isset($_POST['short_desc'])) {
            $short_desc = wp_kses_post(wp_unslash($_POST['short_desc']));
            $product->set_short_description($short_desc);
        }
        if (isset($_POST['full_desc'])) {
            $full_desc = wp_kses_post(wp_unslash($_POST['full_desc']));
            $product->set_description($full_desc);
        }
        if (isset($_POST['main_image_id'])) {
            $product->set_image_id(absint($_POST['main_image_id']));
        }
        if (isset($_POST['gallery_ids'])) {
            $g_raw = sanitize_text_field(wp_unslash($_POST['gallery_ids']));
            $g_ids = array_filter(array_map('absint', explode(',', $g_raw)));
            $product->set_gallery_image_ids($g_ids);
        }

        $saved_specs = array();
        if (isset($_POST['specs'])) {
            $specs_json    = sanitize_textarea_field(wp_unslash($_POST['specs']));
            $specs_raw     = json_decode($specs_json, true);
            $wc_attributes = array();

            if (is_array($specs_raw)) {
                $position = 0;
                foreach ($specs_raw as $spec) {
                    if (!is_array($spec)) {
                        continue;
                    }
                    $key          = isset($spec['key']) ? sanitize_text_field(trim((string) $spec['key'])) : '';
                    $val          = isset($spec['val']) ? sanitize_text_field(trim((string) $spec['val'])) : '';
                    $is_variation = isset($spec['variation']) && sanitize_key((string) $spec['variation']) === 'yes';

                    if ($key !== '' && $val !== '') {
                        $saved_specs[] = array(
                            'key'       => $key,
                            'val'       => $val,
                            'variation' => $is_variation ? 'yes' : 'no',
                        );

                        $options = array_values(array_filter(array_map('trim', preg_split('/[|،,]/u', $val))));

                        $attribute = new WC_Product_Attribute();
                        $attribute->set_id(0);
                        $attribute->set_name($key);
                        $attribute->set_options($options);
                        $attribute->set_position($position);
                        $attribute->set_visible(true);
                        $attribute->set_variation($is_variation);

                        $attr_key = sanitize_title($key);
                        if ($attr_key === '') {
                            $attr_key = 'attr_' . $position;
                        }

                        $wc_attributes[$attr_key] = $attribute;
                        $position++;
                    }
                }
            }
            $product->set_attributes($wc_attributes);
        }

        $saved_id = $product->save();
        if ($saved_id && function_exists('wc_delete_product_transients')) {
            wc_delete_product_transients($saved_id);
        }

        if ($saved_id && $gtin_fallback_val !== null) {
            update_post_meta($saved_id, '_global_unique_id', $gtin_fallback_val);
        }

        $modal_batch_id = function_exists('qgpe_generate_batch_id') ? qgpe_generate_batch_id('modal_edit') : '';

        if ($saved_id && $product_type === 'variable' && isset($_POST['variations_data'])) {
            $variations_json = sanitize_textarea_field(wp_unslash($_POST['variations_data']));
            $variations_raw  = json_decode($variations_json, true);
            if (is_array($variations_raw)) {
                $existing_vars   = $product->get_children();
                $updated_var_ids = array();

                foreach ($variations_raw as $v_data) {
                    if (!is_array($v_data)) {
                        continue;
                    }
                    $var_id    = isset($v_data['id']) ? absint($v_data['id']) : 0;
                    $is_existing_var = ($var_id > 0 && in_array($var_id, $existing_vars, true));
                    $variation = $is_existing_var
                        ? new WC_Product_Variation($var_id)
                        : new WC_Product_Variation();
                    $variation->set_parent_id($saved_id);

                    $old_v_reg   = $is_existing_var ? (string) $variation->get_regular_price() : '';
                    $old_v_sale  = $is_existing_var ? (string) $variation->get_sale_price() : '';
                    $old_v_sku   = $is_existing_var ? (string) $variation->get_sku() : '';
                    $old_v_stock = $is_existing_var && $variation->get_stock_quantity() !== null ? (string) $variation->get_stock_quantity() : '';
                    $old_v_img   = $is_existing_var && $variation->get_image_id() ? (string) $variation->get_image_id() : '';

                    $reg_val  = isset($v_data['reg_price']) ? qgpe_sanitize_price_input($v_data['reg_price']) : '';
                    $sale_val = isset($v_data['sale_price']) ? qgpe_sanitize_price_input($v_data['sale_price']) : '';

                    if ($reg_val !== '') {
                        $variation->set_regular_price($reg_val);
                        if ($sale_val !== '' && (float) $sale_val < (float) $reg_val) {
                            $variation->set_sale_price($sale_val);
                            $variation->set_price($sale_val);
                        } else {
                            $sale_val = '';
                            $variation->set_sale_price('');
                            $variation->set_price($reg_val);
                        }
                    } else {
                        $sale_val = '';
                        $variation->set_regular_price('');
                        $variation->set_sale_price('');
                        $variation->set_price('');
                    }

                    if (isset($v_data['sku']) && trim((string) $v_data['sku']) !== '') {
                        try {
                            $variation->set_sku(sanitize_text_field((string) $v_data['sku']));
                        } catch (Exception $ex) {
                            // Ignore duplicate SKU on variation
                        }
                    }

                    $new_v_stock = '';
                    if (isset($v_data['stock']) && $v_data['stock'] !== '') {
                        $variation->set_manage_stock(true);
                        $v_stock_int = intval($v_data['stock']);
                        $variation->set_stock_quantity($v_stock_int);
                        $new_v_stock = (string) $v_stock_int;
                    } else {
                        $variation->set_manage_stock(false);
                        $variation->set_stock_quantity('');
                    }

                    $new_v_img = $old_v_img;
                    if (isset($v_data['image_id'])) {
                        $img_v = absint($v_data['image_id']);
                        $variation->set_image_id($img_v);
                        $new_v_img = $img_v ? (string) $img_v : '';
                    }

                    if (isset($v_data['attributes']) && is_array($v_data['attributes'])) {
                        $v_attrs = array();
                        foreach ($v_data['attributes'] as $attr_k => $attr_v) {
                            if ($attr_v !== '' && $attr_v !== null) {
                                $raw_k = trim((string) $attr_k);
                                $slug  = sanitize_title($raw_k);
                                $slug  = preg_replace('/^(select[-_]|entekhab[-_])/i', '', $slug);

                                if (strpos($slug, 'attribute_') === 0) {
                                    $v_attrs[$slug] = sanitize_text_field((string) $attr_v);
                                } elseif (taxonomy_exists('pa_' . $slug)) {
                                    $v_attrs['attribute_pa_' . $slug] = sanitize_text_field((string) $attr_v);
                                } else {
                                    $v_attrs['attribute_' . $slug] = sanitize_text_field((string) $attr_v);
                                }
                            }
                        }
                        if (!empty($v_attrs)) {
                            $variation->set_attributes($v_attrs);
                        }
                    }

                    $v_saved_id = $variation->save();
                    if ($v_saved_id) {
                        $updated_var_ids[] = $v_saved_id;
                        if (function_exists('qgpe_log_change')) {
                            $v_name = $variation->get_name() !== '' ? $variation->get_name() : ($product->get_name() . ' #' . $v_saved_id);
                            if (!$is_existing_var) {
                                qgpe_log_change($v_saved_id, $v_name, 'variation_created', '', $reg_val !== '' ? $reg_val : 'created', $modal_batch_id, 'Modal Edit', true);
                            } else {
                                qgpe_log_change($v_saved_id, $v_name, 'regular_price', $old_v_reg, $reg_val, $modal_batch_id, 'Modal Edit');
                                qgpe_log_change($v_saved_id, $v_name, 'sale_price', $old_v_sale, $sale_val, $modal_batch_id, 'Modal Edit');
                                qgpe_log_change($v_saved_id, $v_name, 'sku', $old_v_sku, (string) $variation->get_sku(), $modal_batch_id, 'Modal Edit');
                                qgpe_log_change($v_saved_id, $v_name, 'stock', $old_v_stock, $new_v_stock, $modal_batch_id, 'Modal Edit');
                                qgpe_log_change($v_saved_id, $v_name, 'image_id', $old_v_img, $new_v_img, $modal_batch_id, 'Modal Edit');
                            }
                        }
                    }
                }

                foreach ($existing_vars as $old_v_id) {
                    if (!in_array($old_v_id, $updated_var_ids, true)) {
                        $old_v = wc_get_product($old_v_id);
                        if ($old_v) {
                            $old_v_name = $old_v->get_name();
                            $old_v_sku  = (string) $old_v->get_sku();
                            $old_v->delete(true);
                            if (function_exists('qgpe_log_change')) {
                                qgpe_log_change($old_v_id, $old_v_name, 'variation_deleted', $old_v_sku !== '' ? 'SKU: ' . $old_v_sku : '#' . $old_v_id, 'permanently_deleted', $modal_batch_id, 'Modal Edit', true);
                            }
                        }
                    }
                }
            }

            $data_store = WC_Data_Store::load('product-variable');
            $data_store->sync_price($product);
            $data_store->sync_regular_price($product);
            $data_store->sync_sale_price($product);
            $data_store->sync_manage_stock($product);
            wc_delete_product_transients($saved_id);
        }

        if ($saved_id) {
            $brand_tax = qgpe_get_brand_taxonomy();
            if (isset($_POST['brand_id']) && $brand_tax !== '') {
                $brand_id = absint($_POST['brand_id']);
                wp_set_object_terms($saved_id, $brand_id > 0 ? array($brand_id) : array(), $brand_tax);
            }

            if (isset($_POST['categories']) && is_array($_POST['categories'])) {
                $cat_ids = array_map('absint', $_POST['categories']);
                wp_set_object_terms($saved_id, $cat_ids, 'product_cat');
            }

            if (isset($_POST['tags'])) {
                $tags_raw   = sanitize_text_field(wp_unslash($_POST['tags']));
                $tags_array = array_filter(array_map('trim', explode(',', $tags_raw)));
                wp_set_object_terms($saved_id, $tags_array, 'product_tag');
            }

            if (!empty($saved_specs)) {
                update_post_meta($saved_id, '_qgpe_specs', $saved_specs);
            } else {
                delete_post_meta($saved_id, '_qgpe_specs');
            }

            do_action('qgpe_modal_save_extra_data', $saved_id, $product);

            // Log product creation or full diff of all changed fields
            if (function_exists('qgpe_log_change')) {
                $final_name = $product->get_name() !== '' ? $product->get_name() : $product_name_log;
                if ($is_new_product) {
                    $meta_parts = array($product_type);
                    if ($product->get_sku() !== '') {
                        $meta_parts[] = 'SKU: ' . $product->get_sku();
                    }
                    if ($product->get_regular_price() !== '') {
                        $meta_parts[] = $product->get_regular_price();
                    }
                    qgpe_log_change($saved_id, $final_name, 'product_created', '', implode(' | ', $meta_parts), '', '', true);
                } elseif (function_exists('qgpe_capture_product_snapshot') && function_exists('qgpe_log_product_diff')) {
                    $fresh_product  = wc_get_product($saved_id);
                    $after_snapshot = qgpe_capture_product_snapshot($fresh_product ? $fresh_product : $product, true);
                    qgpe_log_product_diff($saved_id, $final_name, $before_snapshot, $after_snapshot, $modal_batch_id, 'Modal Edit');
                }
            }
        }

        wp_send_json_success($i18n['msg_product_saved']);
    } catch (Exception $e) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('QuickGrid QPE save error: ' . $e->getMessage()); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
        wp_send_json_error($i18n['msg_save_exception']);
    }
}

/**
 * Duplicate a WooCommerce product as Draft.
 */
add_action('wp_ajax_qgpe_duplicate_product', 'qgpe_duplicate_product_callback');
function qgpe_duplicate_product_callback() {
    check_ajax_referer('qgpe_duplicate_nonce', 'nonce');
    $i18n = qgpe_get_i18n_strings();

    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error($i18n['msg_access_denied']);
    }

    $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
    $product    = $product_id ? wc_get_product($product_id) : false;
    if (!$product) {
        wp_send_json_error($i18n['msg_product_not_found']);
    }

    if (!class_exists('WC_Admin_Duplicate_Product')) {
        include_once WC_ABSPATH . 'includes/admin/class-wc-admin-duplicate-product.php';
    }

    $duplicator = new WC_Admin_Duplicate_Product();
    $duplicate  = $duplicator->product_duplicate($product);

    if (is_wp_error($duplicate) || !$duplicate) {
        wp_send_json_error($i18n['msg_invalid_input']);
    }

    $duplicate->set_status('draft');
    $duplicate->save();

    if (function_exists('qgpe_log_change')) {
        qgpe_log_change(
            $duplicate->get_id(),
            $duplicate->get_name(),
            'product_duplicated',
            '#' . $product_id . ' ' . $product->get_name(),
            'draft',
            '',
            '',
            true
        );
    }

    wp_send_json_success($i18n['msg_product_saved']);
}

/**
 * Add a new Brand taxonomy term (supports WooCommerce core product_brand and third-party brand taxonomies).
 */
add_action('wp_ajax_qgpe_add_brand', 'qgpe_add_brand_callback');
function qgpe_add_brand_callback() {
    check_ajax_referer('qgpe_modal_nonce', 'nonce');
    $i18n = qgpe_get_i18n_strings();

    $brand_taxonomy = qgpe_get_brand_taxonomy();
    if (!current_user_can('manage_woocommerce') || $brand_taxonomy === '') {
        wp_send_json_error($i18n['msg_access_denied']);
    }

    $brand_name = isset($_POST['brand_name']) ? sanitize_text_field(wp_unslash($_POST['brand_name'])) : '';
    if ($brand_name === '') {
        wp_send_json_error($i18n['msg_invalid_brand']);
    }

    $term = wp_insert_term($brand_name, $brand_taxonomy);
    if (is_wp_error($term)) {
        if (isset($term->error_data['term_exists'])) {
            $existing_id   = (int) $term->error_data['term_exists'];
            $existing_term = get_term($existing_id, $brand_taxonomy);
            wp_send_json_success(array(
                'term_id' => $existing_id,
                'name'    => $existing_term && !is_wp_error($existing_term) ? $existing_term->name : $brand_name,
            ));
        }
        wp_send_json_error($term->get_error_message());
    }

    wp_send_json_success(array(
        'term_id' => (int) $term['term_id'],
        'name'    => $brand_name,
    ));
}

/**
 * Add a new Product Category term with optional parent support.
 */
add_action('wp_ajax_qgpe_add_category', 'qgpe_add_category_callback');
function qgpe_add_category_callback() {
    check_ajax_referer('qgpe_modal_nonce', 'nonce');
    $i18n = qgpe_get_i18n_strings();

    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error($i18n['msg_access_denied']);
    }

    $cat_name  = isset($_POST['cat_name']) ? sanitize_text_field(wp_unslash($_POST['cat_name'])) : '';
    $parent_id = isset($_POST['parent_id']) ? absint($_POST['parent_id']) : 0;

    if ($cat_name === '') {
        wp_send_json_error($i18n['msg_invalid_cat']);
    }

    $term_args = array();
    if ($parent_id > 0) {
        $term_args['parent'] = $parent_id;
    }

    $term = wp_insert_term($cat_name, 'product_cat', $term_args);
    if (is_wp_error($term)) {
        if (isset($term->error_data['term_exists'])) {
            $existing_id   = (int) $term->error_data['term_exists'];
            $existing_term = get_term($existing_id, 'product_cat');
            wp_send_json_success(array(
                'term_id'   => $existing_id,
                'name'      => $existing_term && !is_wp_error($existing_term) ? $existing_term->name : $cat_name,
                'parent_id' => $parent_id,
            ));
        }
        wp_send_json_error($term->get_error_message());
    }

    wp_send_json_success(array(
        'term_id'   => (int) $term['term_id'],
        'name'      => $cat_name,
        'parent_id' => $parent_id,
    ));
}

/**
 * Bulk Save Selected Table Rows (chunked from JS, grouped under a shared batch ID).
 */
add_action('wp_ajax_qgpe_save_all_products', 'qgpe_save_all_products_callback');
function qgpe_save_all_products_callback() {
    check_ajax_referer('qgpe_save_nonce', 'nonce');
    $i18n = qgpe_get_i18n_strings();

    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error($i18n['msg_access_denied']);
    }

    $products_json = isset($_POST['products_json']) ? wp_unslash($_POST['products_json']) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON payload; every decoded field is explicitly sanitized below.
    if (!is_string($products_json) || $products_json === '') {
        wp_send_json_error($i18n['msg_no_data_received']);
    }

    $products_data = json_decode($products_json, true);
    if (!is_array($products_data)) {
        wp_send_json_error($i18n['msg_invalid_data_format']);
    }

    $batch_id = isset($_POST['batch_id']) && $_POST['batch_id'] !== ''
        ? sanitize_text_field(wp_unslash($_POST['batch_id']))
        : (function_exists('qgpe_generate_batch_id') ? qgpe_generate_batch_id('bulk_save') : '');

    $brand_tax       = qgpe_get_brand_taxonomy();
    $parents_to_sync = array();

    foreach ($products_data as $p_data) {
        if (!is_array($p_data)) {
            continue;
        }
        $product_id = isset($p_data['id']) ? absint($p_data['id']) : 0;
        $product    = $product_id ? wc_get_product($product_id) : false;
        if (!$product) {
            continue;
        }

        $before_snapshot  = function_exists('qgpe_capture_product_snapshot') ? qgpe_capture_product_snapshot($product, false) : array();
        $old_short_desc   = trim(wp_strip_all_tags((string) $product->get_short_description()));
        $old_full_desc    = trim(wp_strip_all_tags((string) $product->get_description()));
        $product_name_log = $product->get_name();

        if (isset($p_data['title'])) {
            $product->set_name(sanitize_text_field((string) $p_data['title']));
        }
        if (isset($p_data['sku'])) {
            try {
                $product->set_sku(sanitize_text_field((string) $p_data['sku']));
            } catch (Exception $e) {
                // Keep existing SKU on duplicate conflict
            }
        }
        if (isset($p_data['gtin'])) {
            $gtin_val = sanitize_text_field((string) $p_data['gtin']);
            if (method_exists($product, 'set_global_unique_id')) {
                try {
                    $product->set_global_unique_id($gtin_val);
                } catch (Exception $e) {
                    update_post_meta($product_id, '_global_unique_id', $gtin_val);
                }
            } else {
                update_post_meta($product_id, '_global_unique_id', $gtin_val);
            }
        }
        if (isset($p_data['short_desc'])) {
            $product->set_short_description(wp_kses_post((string) $p_data['short_desc']));
        }
        if (isset($p_data['full_desc'])) {
            $product->set_description(wp_kses_post((string) $p_data['full_desc']));
        }

        if ($product->get_type() !== 'variable') {
            $price_res = qgpe_apply_validated_product_prices(
                $product,
                isset($p_data['regular_price']),
                isset($p_data['regular_price']) ? sanitize_text_field((string) $p_data['regular_price']) : '',
                isset($p_data['sale_price']),
                isset($p_data['sale_price']) ? sanitize_text_field((string) $p_data['sale_price']) : '',
                $i18n
            );
            if (is_wp_error($price_res)) {
                wp_send_json_error($product_name_log . ': ' . $price_res->get_error_message());
            }
        }

        if (isset($p_data['manage_stock'])) {
            $manage_stock_checked = $p_data['manage_stock'] === 'yes';
            $product->set_manage_stock($manage_stock_checked);

            if ($manage_stock_checked && isset($p_data['stock']) && $p_data['stock'] !== '') {
                $stock_int = intval(qgpe_to_english_digits(sanitize_text_field((string) $p_data['stock'])));
                $product->set_stock_quantity($stock_int);
            } else {
                $product->set_stock_quantity('');
            }
        }

        if (isset($p_data['stock_status'])) {
            $status_val = sanitize_text_field((string) $p_data['stock_status']);
            if (in_array($status_val, array('instock', 'outofstock', 'onbackorder'), true)) {
                $product->set_stock_status($status_val);
            }
        }

        if (isset($p_data['weight'])) {
            $product->set_weight(sanitize_text_field((string) $p_data['weight']));
        }
        if (isset($p_data['length'])) {
            $product->set_length(sanitize_text_field((string) $p_data['length']));
        }
        if (isset($p_data['width'])) {
            $product->set_width(sanitize_text_field((string) $p_data['width']));
        }
        if (isset($p_data['height'])) {
            $product->set_height(sanitize_text_field((string) $p_data['height']));
        }

        if (isset($p_data['shipping_class'])) {
            $sc_slug = sanitize_text_field((string) $p_data['shipping_class']);
            $sc_term = $sc_slug !== '' ? get_term_by('slug', $sc_slug, 'product_shipping_class') : false;
            $product->set_shipping_class_id($sc_term ? $sc_term->term_id : 0);
        }

        if (isset($p_data['visibility'])) {
            $vis = sanitize_text_field((string) $p_data['visibility']);
            if (in_array($vis, array('visible', 'catalog', 'search', 'hidden'), true)) {
                $product->set_catalog_visibility($vis);
            }
        }
        if (isset($p_data['reviews_allowed'])) {
            $product->set_reviews_allowed($p_data['reviews_allowed'] === 'yes');
        }
        if (isset($p_data['date']) && !empty($p_data['date'])) {
            qgpe_apply_product_date_created($product, sanitize_text_field((string) $p_data['date']));
        }
        if (isset($p_data['password'])) {
            $product->set_post_password(sanitize_text_field((string) $p_data['password']));
        }
        if (isset($p_data['status'])) {
            $post_status = sanitize_text_field((string) $p_data['status']);
            if (in_array($post_status, array('publish', 'draft', 'private'), true)) {
                $product->set_status($post_status);
            }
        }
        if (isset($p_data['tax_status'])) {
            $ts = sanitize_key((string) $p_data['tax_status']);
            if (in_array($ts, array('taxable', 'shipping', 'none'), true)) {
                $product->set_tax_status($ts);
            }
        }
        if (isset($p_data['tax_class'])) {
            $product->set_tax_class(sanitize_text_field((string) $p_data['tax_class']));
        }
        if (isset($p_data['backorders']) && !$product->is_type('variable')) {
            $bo = sanitize_key((string) $p_data['backorders']);
            if (in_array($bo, array('no', 'notify', 'yes'), true)) {
                $product->set_backorders($bo);
            }
        }

        // Inline Locked Discount % BEFORE save
        $locked_old_b = null;
        $locked_new_b = null;
        if (isset($p_data['locked_discount_pct']) && $product->get_type() !== 'variable') {
            $locked_old_b = (string) get_post_meta($product_id, '_qgpe_locked_discount_pct', true);
            $raw_locked   = qgpe_sanitize_price_input($p_data['locked_discount_pct']);
            $num_locked   = $raw_locked !== '' ? (float) $raw_locked : 0.0;
            $locked_new_b = ($num_locked > 0 && $num_locked < 100) ? wc_format_decimal($num_locked, 2) : '';
            if ($locked_new_b === '') {
                $product->delete_meta_data('_qgpe_locked_discount_pct');
            } else {
                $product->update_meta_data('_qgpe_locked_discount_pct', $locked_new_b);
            }
        }

        $product->save();
        if (function_exists('wc_delete_product_transients')) {
            wc_delete_product_transients($product_id);
        }

        if ($locked_old_b !== null && $locked_old_b !== $locked_new_b && function_exists('qgpe_log_change')) {
            qgpe_log_change($product_id, $product->get_name(), 'locked_discount_pct', $locked_old_b, (string) $locked_new_b, $batch_id, 'Bulk Table Save');
        }

        if ($product->is_type('variation') && $product->get_parent_id() > 0) {
            $parents_to_sync[$product->get_parent_id()] = $product->get_parent_id();
        }

        // Inline Sale Dates
        $dates_changed_b = false;
        if (isset($p_data['sale_date_from']) && function_exists('qgpe_parse_flexible_date_to_timestamp')) {
            $old_from = (string) get_post_meta($product_id, '_sale_price_dates_from', true);
            $ts_from  = qgpe_parse_flexible_date_to_timestamp(sanitize_text_field((string) $p_data['sale_date_from']), false);
            $new_from = $ts_from > 0 ? (string) $ts_from : '';
            if ($new_from !== '') {
                update_post_meta($product_id, '_sale_price_dates_from', $new_from);
            } else {
                delete_post_meta($product_id, '_sale_price_dates_from');
            }
            if ($old_from !== $new_from) {
                $dates_changed_b = true;
                if (function_exists('qgpe_log_change')) {
                    qgpe_log_change($product_id, $product->get_name(), 'sale_date_from', $old_from, $new_from, $batch_id, 'Bulk Table Save');
                }
            }
        }
        if (isset($p_data['sale_date_to']) && function_exists('qgpe_parse_flexible_date_to_timestamp')) {
            $old_to = (string) get_post_meta($product_id, '_sale_price_dates_to', true);
            $ts_to  = qgpe_parse_flexible_date_to_timestamp(sanitize_text_field((string) $p_data['sale_date_to']), true);
            $new_to = $ts_to > 0 ? (string) $ts_to : '';
            if ($new_to !== '') {
                update_post_meta($product_id, '_sale_price_dates_to', $new_to);
            } else {
                delete_post_meta($product_id, '_sale_price_dates_to');
            }
            if ($old_to !== $new_to) {
                $dates_changed_b = true;
                if (function_exists('qgpe_log_change')) {
                    qgpe_log_change($product_id, $product->get_name(), 'sale_date_to', $old_to, $new_to, $batch_id, 'Bulk Table Save');
                }
            }
        }
        if ($dates_changed_b && function_exists('wc_delete_product_transients')) {
            wc_delete_product_transients($product_id);
        }

        if (isset($p_data['custom_meta']) && is_array($p_data['custom_meta'])) {
            $sanitized_bulk_meta = array();
            foreach ($p_data['custom_meta'] as $cm_key => $cm_val) {
                $clean_cm_key = sanitize_key((string) $cm_key);
                if ($clean_cm_key !== '') {
                    $sanitized_bulk_meta[$clean_cm_key] = is_array($cm_val)
                        ? array_map('sanitize_text_field', $cm_val)
                        : sanitize_text_field((string) $cm_val);
                }
            }
            do_action('qgpe_save_product_custom_meta', $product_id, $sanitized_bulk_meta, $batch_id, 'Bulk Table Save', $product->get_name());
        }

        $bulk_extra_fields = array();
        if (isset($p_data['featured'])) {
            $bulk_extra_fields['featured'] = sanitize_key((string) $p_data['featured']);
        }
        if (isset($p_data['menu_order'])) {
            $bulk_extra_fields['menu_order'] = sanitize_text_field((string) $p_data['menu_order']);
        }
        do_action('qgpe_save_product_extra_fields', $product_id, $product, $bulk_extra_fields, $batch_id, 'Bulk Table Save');

        if (isset($p_data['brand_id']) && $brand_tax !== '' && !$product->is_type('variation')) {
            $brand_id = absint($p_data['brand_id']);
            wp_set_object_terms($product_id, $brand_id > 0 ? array($brand_id) : array(), $brand_tax);
        }

        if (function_exists('qgpe_capture_product_snapshot') && function_exists('qgpe_log_product_diff')) {
            $after_snapshot = qgpe_capture_product_snapshot($product, false);
            $log_name       = $product->get_name() !== '' ? $product->get_name() : $product_name_log;
            qgpe_log_product_diff($product_id, $log_name, $before_snapshot, $after_snapshot, $batch_id, 'Bulk Table Save');

            if (isset($p_data['short_desc'])) {
                $new_short = trim(wp_strip_all_tags((string) $product->get_short_description()));
                qgpe_log_change($product_id, $log_name, 'short_desc', $old_short_desc, $new_short, $batch_id, 'Bulk Table Save');
            }
            if (isset($p_data['full_desc'])) {
                $new_full = trim(wp_strip_all_tags((string) $product->get_description()));
                qgpe_log_change($product_id, $log_name, 'full_desc', $old_full_desc, $new_full, $batch_id, 'Bulk Table Save');
            }
        }
    }

    if (!empty($parents_to_sync) && class_exists('WC_Product_Variable')) {
        foreach ($parents_to_sync as $parent_id) {
            WC_Product_Variable::sync($parent_id);
            if (function_exists('wc_delete_product_transients')) {
                wc_delete_product_transients($parent_id);
            }
        }
    }

    wp_send_json_success($i18n['msg_all_saved']);
}

// Note: Extended Pro AJAX handlers (SEO Suite, Chunked Bulk, Excel, Custom Meta) live in QuickGrid Pro.
