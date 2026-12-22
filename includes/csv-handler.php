<?php
/**
 * Standard UTF-8 CSV Import / Export Handler (Free Core)
 *
 * Exports and imports standard product columns as formula-safe UTF-8 BOM CSV.
 * Fires `qgpe_before_export_dispatch` and `qgpe_before_import_dispatch` so QuickGrid Pro
 * can handle streaming native Excel (.xlsx), variation rows, ACF/Wholesale/Currency
 * custom meta columns, and detailed formula diagnostics cleanly.
 *
 * @package QuickGrid_Product_Editor
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_init', 'qgpe_maybe_trigger_csv_export');
function qgpe_maybe_trigger_csv_export() {
    if (isset($_GET['action']) && sanitize_key(wp_unslash($_GET['action'])) === 'qgpe_export_csv') {
        qgpe_handle_csv_export();
    }
}

/**
 * Paginated, formula-safe UTF-8 CSV Export Handler (Free Core).
 */
function qgpe_handle_csv_export() {
    if (!current_user_can('manage_woocommerce')) {
        wp_die(esc_html__('You do not have permission to export products.', 'quickgrid-product-editor'), 403);
    }

    check_admin_referer('qgpe_export_csv_nonce', 'qgpe_export_nonce');

    /**
     * Allow QuickGrid Pro to take over export for native .xlsx, variations & custom meta.
     */
    do_action('qgpe_before_export_dispatch');

    if (ob_get_length()) {
        ob_end_clean();
    }

    $selected_cat    = isset($_GET['export_cat']) ? sanitize_text_field(wp_unslash($_GET['export_cat'])) : '';
    $selected_stock  = isset($_GET['export_stock']) ? sanitize_text_field(wp_unslash($_GET['export_stock'])) : '';
    $selected_status = isset($_GET['export_status']) ? sanitize_text_field(wp_unslash($_GET['export_status'])) : '';

    $raw_cols = isset($_GET['export_cols']) && is_array($_GET['export_cols'])
        ? array_map('sanitize_key', wp_unslash($_GET['export_cols']))
        : array('id', 'sku', 'name', 'regular_price', 'sale_price', 'stock', 'stock_status');

    $base_args = array(
        'limit'    => 250,
        'paginate' => true,
    );

    $allowed_statuses = array('publish', 'draft', 'private');
    $base_args['status'] = (!empty($selected_status) && in_array($selected_status, $allowed_statuses, true))
        ? array($selected_status)
        : $allowed_statuses;

    if (!empty($selected_cat) && $selected_cat !== '0' && $selected_cat !== '-1') {
        if (is_numeric($selected_cat)) {
            $term = get_term_by('id', absint($selected_cat), 'product_cat');
            if ($term && !is_wp_error($term)) {
                $base_args['category'] = array($term->slug);
            }
        } else {
            $base_args['category'] = array($selected_cat);
        }
    }

    if (!empty($selected_stock) && in_array($selected_stock, array('instock', 'outofstock', 'onbackorder'), true)) {
        $base_args['stock_status'] = $selected_stock;
    }

    $column_map = array(
        'id'            => 'ID',
        'sku'           => 'SKU',
        'name'          => 'Product Name',
        'regular_price' => 'Regular Price',
        'sale_price'    => 'Sale Price',
        'stock'         => 'Stock Quantity',
        'stock_status'  => 'Stock Status',
        'categories'    => 'Categories',
        'tags'          => 'Tags',
        'short_desc'    => 'Short Description',
        'full_desc'     => 'Full Description',
        'status'        => 'Status',
    );

    $header_row  = array();
    $active_keys = array();
    foreach ($raw_cols as $col_raw) {
        $col_key = sanitize_key((string) $col_raw);
        if (isset($column_map[$col_key])) {
            $header_row[]  = $column_map[$col_key];
            $active_keys[] = $col_key;
        }
    }
    if (empty($active_keys)) {
        $active_keys = array('id', 'sku', 'name', 'regular_price', 'sale_price', 'stock', 'stock_status');
        foreach ($active_keys as $k) {
            $header_row[] = $column_map[$k];
        }
    }

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="quickgrid-products-' . wp_date('Y-m-d_H-i-s') . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $format_csv_line = function ($fields) {
        $escaped = array();
        foreach ((array) $fields as $cell) {
            $str = (string) $cell;
            if (strpos($str, ',') !== false || strpos($str, '"') !== false || strpos($str, "\n") !== false || strpos($str, "\r") !== false) {
                $str = '"' . str_replace('"', '""', $str) . '"';
            }
            $escaped[] = $str;
        }
        return implode(',', $escaped) . "\r\n";
    };

    echo "\xEF\xBB\xBF"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    echo $format_csv_line($header_row); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

    $page = 1;
    do {
        $args         = $base_args;
        $args['page'] = $page;
        $results      = wc_get_products($args);
        $products     = !empty($results->products) ? $results->products : array();

        if (empty($products)) {
            break;
        }

        $page_ids = array_map(function ($p) {
            return $p->get_id();
        }, $products);
        update_object_term_cache($page_ids, 'product');

        foreach ($products as $product) {
            $row = array();
            $pid = $product->get_id();
            foreach ($active_keys as $k) {
                switch ($k) {
                    case 'id':
                        $row[] = $pid;
                        break;
                    case 'sku':
                        $row[] = qgpe_escape_csv_cell($product->get_sku());
                        break;
                    case 'name':
                        $row[] = qgpe_escape_csv_cell($product->get_name());
                        break;
                    case 'regular_price':
                        $row[] = $product->is_type('variable') ? '' : $product->get_regular_price();
                        break;
                    case 'sale_price':
                        $row[] = $product->is_type('variable') ? '' : $product->get_sale_price();
                        break;
                    case 'stock':
                        $row[] = $product->get_stock_quantity() !== null ? $product->get_stock_quantity() : '';
                        break;
                    case 'stock_status':
                        $row[] = $product->get_stock_status();
                        break;
                    case 'categories':
                        $cats  = wp_get_post_terms($pid, 'product_cat', array('fields' => 'names'));
                        $row[] = is_wp_error($cats) ? '' : qgpe_escape_csv_cell(implode(', ', $cats));
                        break;
                    case 'tags':
                        $tags  = wp_get_post_terms($pid, 'product_tag', array('fields' => 'names'));
                        $row[] = is_wp_error($tags) ? '' : qgpe_escape_csv_cell(implode(', ', $tags));
                        break;
                    case 'short_desc':
                        $row[] = qgpe_escape_csv_cell($product->get_short_description());
                        break;
                    case 'full_desc':
                        $row[] = qgpe_escape_csv_cell($product->get_description());
                        break;
                    case 'status':
                        $row[] = $product->get_status();
                        break;
                }
            }
            echo $format_csv_line($row); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }

        $max_pages = isset($results->max_num_pages) ? (int) $results->max_num_pages : 1;
        $page++;
    } while ($page <= $max_pages);

    exit;
}

/**
 * Standard UTF-8 CSV Import Handler (Free Core).
 *
 * @return string Result status message.
 */
function qgpe_handle_csv_import() {
    $pro_result = apply_filters('qgpe_handle_pro_import', null);
    if (is_string($pro_result)) {
        return $pro_result;
    }

    $i18n = qgpe_get_i18n_strings();
    if (!current_user_can('manage_woocommerce')) {
        return $i18n['msg_access_denied'];
    }
    if (empty($_FILES['qgpe_csv_file']['tmp_name']) || !is_uploaded_file($_FILES['qgpe_csv_file']['tmp_name'])) {
        return $i18n['csv_select_file_err'];
    }

    $max_size  = 15 * 1024 * 1024;
    $file_size = isset($_FILES['qgpe_csv_file']['size']) ? (int) $_FILES['qgpe_csv_file']['size'] : 0;
    $file_name = isset($_FILES['qgpe_csv_file']['name']) ? sanitize_file_name(wp_unslash($_FILES['qgpe_csv_file']['name'])) : '';
    $ext       = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

    if ($file_size <= 0 || $file_size > $max_size || !in_array($ext, array('csv', 'txt'), true)) {
        return $i18n['csv_invalid_type_err'];
    }

    $raw_content = file_get_contents($_FILES['qgpe_csv_file']['tmp_name']);
    if ($raw_content === false) {
        return $i18n['csv_file_read_err'];
    }

    if (substr($raw_content, 0, 3) === "\xEF\xBB\xBF") {
        $raw_content = substr($raw_content, 3);
    } elseif (!mb_check_encoding($raw_content, 'UTF-8')) {
        $raw_content = mb_convert_encoding($raw_content, 'UTF-8', 'auto');
    }

    $first_nl   = strpos($raw_content, "\n");
    $first_line = ($first_nl !== false) ? substr($raw_content, 0, $first_nl) : $raw_content;
    $delimiter  = ',';
    if (is_string($first_line)) {
        if (strpos($first_line, "\t") !== false) {
            $delimiter = "\t";
        } elseif (strpos($first_line, ';') !== false && strpos($first_line, ',') === false) {
            $delimiter = ';';
        }
    }

    // Pure-PHP RFC 4180 CSV parser (supports multiline quoted cells without fopen/fwrite/fclose)
    $all_rows  = array();
    $cur_row   = array();
    $cur_field = '';
    $in_quotes = false;
    $len       = strlen($raw_content);
    for ($i = 0; $i < $len; $i++) {
        $ch = $raw_content[$i];
        if ($in_quotes) {
            if ($ch === '"') {
                if (($i + 1) < $len && $raw_content[$i + 1] === '"') {
                    $cur_field .= '"';
                    $i++;
                } else {
                    $in_quotes = false;
                }
            } else {
                $cur_field .= $ch;
            }
        } else {
            if ($ch === '"') {
                $in_quotes = true;
            } elseif ($ch === $delimiter) {
                $cur_row[] = $cur_field;
                $cur_field = '';
            } elseif ($ch === "\r" || $ch === "\n") {
                if ($ch === "\r" && ($i + 1) < $len && $raw_content[$i + 1] === "\n") {
                    $i++;
                }
                $cur_row[] = $cur_field;
                $cur_field = '';
                if (count($cur_row) > 1 || trim((string) $cur_row[0]) !== '') {
                    $all_rows[] = $cur_row;
                }
                $cur_row = array();
            } else {
                $cur_field .= $ch;
            }
        }
    }
    if ($cur_field !== '' || !empty($cur_row)) {
        $cur_row[]  = $cur_field;
        $all_rows[] = $cur_row;
    }

    if (count($all_rows) < 2) {
        return $i18n['csv_file_read_err'];
    }

    $header_row = array_shift($all_rows);
    $col_map    = array();
    foreach ((array) $header_row as $idx => $col_name) {
        $norm = mb_strtolower(str_replace(array('-', '_', ' ', '‌'), '', trim((string) $col_name)));
        if (in_array($norm, array('id', 'productid', 'شناسه'), true)) {
            $col_map['id'] = $idx;
        } elseif (in_array($norm, array('sku', 'productsku', 'کدمحصول'), true)) {
            $col_map['sku'] = $idx;
        } elseif (in_array($norm, array('productname', 'name', 'title', 'ناممحصول'), true)) {
            $col_map['name'] = $idx;
        } elseif (in_array($norm, array('regularprice', 'price', 'قیمتعادی'), true)) {
            $col_map['regular_price'] = $idx;
        } elseif (in_array($norm, array('saleprice', 'قیمتویژه'), true)) {
            $col_map['sale_price'] = $idx;
        } elseif (in_array($norm, array('stockquantity', 'stock', 'qty', 'موجودی'), true)) {
            $col_map['stock'] = $idx;
        } elseif (in_array($norm, array('stockstatus', 'وضعیتموجودی'), true)) {
            $col_map['stock_status'] = $idx;
        } elseif (in_array($norm, array('status', 'وضعیت'), true)) {
            $col_map['status'] = $idx;
        }
    }
    if (!isset($col_map['id']) && !isset($col_map['sku'])) {
        $col_map['id'] = 0;
    }

    $batch_id      = function_exists('qgpe_generate_batch_id') ? qgpe_generate_batch_id('csv') : '';
    $updated_count = 0;

    foreach ($all_rows as $row) {
        if (!is_array($row) || empty($row)) {
            continue;
        }
        $product = null;
        if (isset($col_map['id'], $row[$col_map['id']])) {
            $id_val = absint(trim(qgpe_to_english_digits((string) $row[$col_map['id']])));
            if ($id_val > 0) {
                $product = wc_get_product($id_val);
            }
        }
        if (!$product && isset($col_map['sku'], $row[$col_map['sku']])) {
            $sku_val = sanitize_text_field(trim((string) $row[$col_map['sku']]));
            if ($sku_val !== '') {
                $pid = wc_get_product_id_by_sku($sku_val);
                if ($pid > 0) {
                    $product = wc_get_product($pid);
                }
            }
        }
        if (!$product || $product->is_type('variation')) {
            continue;
        }

        $before  = function_exists('qgpe_capture_product_snapshot') ? qgpe_capture_product_snapshot($product, true) : array();
        $changed = false;

        if (isset($col_map['name'], $row[$col_map['name']])) {
            $n = sanitize_text_field(trim((string) $row[$col_map['name']]));
            if ($n !== '' && $n !== $product->get_name()) {
                $product->set_name($n);
                $changed = true;
            }
        }
        if (!$product->is_type('variable') && isset($col_map['regular_price'], $row[$col_map['regular_price']])) {
            $rp = qgpe_sanitize_price_input($row[$col_map['regular_price']]);
            if ($rp !== '' && $rp !== $product->get_regular_price()) {
                $product->set_regular_price($rp);
                $changed = true;
            }
        }
        if (!$product->is_type('variable') && isset($col_map['sale_price'], $row[$col_map['sale_price']])) {
            $sp      = qgpe_sanitize_price_input($row[$col_map['sale_price']]);
            $eff_reg = (float) qgpe_sanitize_price_input($product->get_regular_price());
            if (($sp === '' || ($eff_reg > 0 && (float) $sp < $eff_reg)) && $sp !== $product->get_sale_price()) {
                $product->set_sale_price($sp);
                $changed = true;
            }
        }
        if (isset($col_map['stock'], $row[$col_map['stock']])) {
            $st = trim(qgpe_to_english_digits((string) $row[$col_map['stock']]));
            if ($st !== '' && is_numeric($st) && intval($st) !== $product->get_stock_quantity()) {
                $product->set_manage_stock(true);
                $product->set_stock_quantity(intval($st));
                $changed = true;
            }
        }
        if (isset($col_map['stock_status'], $row[$col_map['stock_status']])) {
            $ss = strtolower(trim((string) $row[$col_map['stock_status']]));
            if (in_array($ss, array('instock', 'outofstock', 'onbackorder'), true) && $ss !== $product->get_stock_status()) {
                $product->set_stock_status($ss);
                $changed = true;
            }
        }
        if (isset($col_map['status'], $row[$col_map['status']])) {
            $ps = strtolower(trim((string) $row[$col_map['status']]));
            if (in_array($ps, array('publish', 'draft', 'private'), true) && $ps !== $product->get_status()) {
                $product->set_status($ps);
                $changed = true;
            }
        }

        if ($changed) {
            $product->save();
            if (function_exists('qgpe_capture_product_snapshot') && function_exists('qgpe_log_product_diff')) {
                qgpe_log_product_diff($product->get_id(), $product->get_name(), $before, qgpe_capture_product_snapshot($product, true), $batch_id, 'CSV Import');
            }
            $updated_count++;
        }
    }

    return sprintf($i18n['csv_import_success'], $updated_count);
}
