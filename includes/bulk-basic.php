<?php
/**
 * Basic Bulk Price Operations (Free Core)
 *
 * Handles Increase, Decrease, Set Fixed Regular/Sale Price, Clear Regular, and Clear Sale
 * on currently selected product rows. When QuickGrid Pro is active, Pro unhooks this handler
 * and registers its full chunked bulk engine (all-filtered, rounding, variations, timers,
 * ACF/Wholesale/Currency calculations).
 *
 * @package QuickGrid_Product_Editor
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('wp_ajax_qgpe_bulk_update_price', 'qgpe_bulk_update_price_free_callback', 20);
function qgpe_bulk_update_price_free_callback() {
    check_ajax_referer('qgpe_bulk_nonce', 'nonce');
    $i18n = qgpe_get_i18n_strings();

    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error($i18n['msg_access_denied']);
    }

    $action_type    = isset($_POST['action_type']) ? sanitize_key(wp_unslash($_POST['action_type'])) : '';
    $calc_type      = isset($_POST['calc_type']) ? sanitize_key(wp_unslash($_POST['calc_type'])) : 'flat';
    $target_price   = isset($_POST['target_price']) ? sanitize_key(wp_unslash($_POST['target_price'])) : 'regular';
    $raw_value      = isset($_POST['value']) ? qgpe_sanitize_price_input(sanitize_text_field(wp_unslash($_POST['value']))) : '';
    $value          = $raw_value !== '' ? (float) $raw_value : 0.0;
    $raw_sale_value = isset($_POST['sale_value']) ? qgpe_sanitize_price_input(sanitize_text_field(wp_unslash($_POST['sale_value']))) : '';
    $sale_value     = $raw_sale_value !== '' ? (float) $raw_sale_value : 0.0;
    $product_ids    = isset($_POST['product_ids']) && is_array($_POST['product_ids'])
        ? array_values(array_unique(array_filter(array_map('absint', $_POST['product_ids']))))
        : array();

    if (empty($product_ids)) {
        wp_send_json_error($i18n['js_select_at_least']);
    }

    $allowed_actions = array('increase', 'decrease', 'set_fixed', 'relative_sale', 'sale_from_regular', 'clear_regular', 'clear_sale');
    if (!in_array($action_type, $allowed_actions, true)) {
        wp_send_json_error($i18n['msg_invalid_input']);
    }

    if (in_array($action_type, array('increase', 'decrease', 'relative_sale', 'sale_from_regular'), true) && $value <= 0) {
        wp_send_json_error($i18n['js_valid_amount']);
    }
    if ($action_type === 'set_fixed') {
        $has_reg  = ($raw_value !== '' && $value >= 0);
        $has_sale = ($raw_sale_value !== '' && $sale_value >= 0);
        if (!$has_reg && !$has_sale) {
            wp_send_json_error($i18n['js_valid_amount']);
        }
        if ($has_reg && $has_sale && $value > 0 && $sale_value >= $value) {
            wp_send_json_error(!empty($i18n['bulk_err_sale_gt_reg']) ? $i18n['bulk_err_sale_gt_reg'] : 'Sale price must be less than regular price.');
        }
    }

    $batch_id         = function_exists('qgpe_generate_batch_id') ? qgpe_generate_batch_id('bulk_price') : '';
    $batch_label      = 'Bulk ' . ucfirst(str_replace('_', ' ', $action_type));
    $decimals         = function_exists('wc_get_price_decimals') ? absint(wc_get_price_decimals()) : 2;
    $updated_products = array();
    $updated_count    = 0;

    foreach ($product_ids as $pid) {
        $product = wc_get_product($pid);
        if (!$product || $product->is_type('variable')) {
            continue;
        }

        $old_reg_raw  = (string) $product->get_regular_price();
        $old_sale_raw = (string) $product->get_sale_price();
        $old_reg      = $old_reg_raw !== '' ? (float) qgpe_sanitize_price_input($old_reg_raw) : 0.0;
        $old_sale     = $old_sale_raw !== '' ? (float) qgpe_sanitize_price_input($old_sale_raw) : 0.0;
        $changed      = false;

        if ($action_type === 'clear_regular') {
            if ($old_reg_raw !== '') {
                $product->set_regular_price('');
                $changed = true;
                if (function_exists('qgpe_log_change')) {
                    qgpe_log_change($pid, $product->get_name(), 'regular_price', $old_reg_raw, '', $batch_id, $batch_label);
                }
            }
            if ($old_sale_raw !== '') {
                $product->set_sale_price('');
                $changed = true;
                if (function_exists('qgpe_log_change')) {
                    qgpe_log_change($pid, $product->get_name(), 'sale_price', $old_sale_raw, '', $batch_id, $batch_label);
                }
            }
        } elseif ($action_type === 'clear_sale') {
            if ($old_sale_raw !== '') {
                $product->set_sale_price('');
                $changed = true;
                if (function_exists('qgpe_log_change')) {
                    qgpe_log_change($pid, $product->get_name(), 'sale_price', $old_sale_raw, '', $batch_id, $batch_label);
                }
            }
        } elseif ($action_type === 'set_fixed') {
            if ($raw_value !== '' && $value >= 0) {
                $new_reg_str = wc_format_decimal($value, $decimals);
                if ($new_reg_str !== $old_reg_raw) {
                    $product->set_regular_price($new_reg_str);
                    $changed = true;
                    if (function_exists('qgpe_log_change')) {
                        qgpe_log_change($pid, $product->get_name(), 'regular_price', $old_reg_raw, $new_reg_str, $batch_id, $batch_label);
                    }
                }
            }
            if ($raw_sale_value !== '' && $sale_value >= 0) {
                $eff_reg = ($raw_value !== '' && $value > 0) ? $value : $old_reg;
                if ($eff_reg > 0 && $sale_value < $eff_reg) {
                    $new_sale_str = wc_format_decimal($sale_value, $decimals);
                    if ($new_sale_str !== $old_sale_raw) {
                        $product->set_sale_price($new_sale_str);
                        $changed = true;
                        if (function_exists('qgpe_log_change')) {
                            qgpe_log_change($pid, $product->get_name(), 'sale_price', $old_sale_raw, $new_sale_str, $batch_id, $batch_label);
                        }
                    }
                }
            }
        } elseif ($action_type === 'relative_sale' || $action_type === 'sale_from_regular') {
            if ($old_reg > 0 && $value > 0) {
                $new_sale = ($calc_type === 'percentage') ? ($old_reg * (1 - ($value / 100))) : ($old_reg - $value);
                if ($new_sale > 0 && $new_sale < $old_reg) {
                    $new_str = wc_format_decimal(round($new_sale, $decimals), $decimals);
                    if ($new_str !== $old_sale_raw) {
                        $product->set_sale_price($new_str);
                        $changed = true;
                        if (function_exists('qgpe_log_change')) {
                            qgpe_log_change($pid, $product->get_name(), 'sale_price', $old_sale_raw, $new_str, $batch_id, $batch_label);
                        }
                    }
                }
            }
        } elseif ($action_type === 'increase' || $action_type === 'decrease') {
            if (($target_price === 'regular' || $target_price === 'both') && $old_reg > 0) {
                $delta   = ($calc_type === 'percentage') ? ($old_reg * $value) / 100 : $value;
                $new_reg = ($action_type === 'increase') ? ($old_reg + $delta) : max(0.0, $old_reg - $delta);
                $new_str = wc_format_decimal(round($new_reg, $decimals), $decimals);
                if ($new_str !== $old_reg_raw) {
                    $product->set_regular_price($new_str);
                    $changed = true;
                    if (function_exists('qgpe_log_change')) {
                        qgpe_log_change($pid, $product->get_name(), 'regular_price', $old_reg_raw, $new_str, $batch_id, $batch_label);
                    }
                }
            }
            if (($target_price === 'sale' || $target_price === 'both') && $old_sale > 0) {
                $delta    = ($calc_type === 'percentage') ? ($old_sale * $value) / 100 : $value;
                $new_sale = ($action_type === 'increase') ? ($old_sale + $delta) : max(0.0, $old_sale - $delta);
                $eff_reg  = (float) qgpe_sanitize_price_input($product->get_regular_price());
                if ($eff_reg <= 0 || $new_sale < $eff_reg) {
                    $new_str = wc_format_decimal(round($new_sale, $decimals), $decimals);
                    if ($new_str !== $old_sale_raw) {
                        $product->set_sale_price($new_str);
                        $changed = true;
                        if (function_exists('qgpe_log_change')) {
                            qgpe_log_change($pid, $product->get_name(), 'sale_price', $old_sale_raw, $new_str, $batch_id, $batch_label);
                        }
                    }
                }
            }
        }

        if ($changed) {
            $product->save();
            $updated_count++;
            $updated_products[$pid] = array(
                'regular_price'           => $product->get_regular_price(),
                'regular_price_formatted' => qgpe_format_price($product->get_regular_price()),
                'sale_price'              => $product->get_sale_price(),
                'sale_price_formatted'    => qgpe_format_price($product->get_sale_price()),
            );
        }
    }

    wp_send_json_success(array(
        'updated_count'    => $updated_count,
        'updated_products' => $updated_products,
        'batch_id'         => $batch_id,
        'page'             => 1,
        'max_pages'        => 1,
        'has_more'         => false,
        'message'          => $i18n['msg_prices_updated'],
    ));
}
