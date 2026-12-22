<?php
/**
 * Comprehensive Change History Log System
 *
 * Tracks all product changes and lifecycle events (create, duplicate, edit, trash,
 * restore, permanent delete, variation & SEO updates) with single-row & full-batch
 * rollback, automatic 50,000-record retention pruning, and selective log cleanup.
 *
 * @package QuickGrid_Product_Editor
 */

if (!defined('ABSPATH')) {
    exit;
}

define('QGPE_CHANGELOG_DB_VERSION', '2.2');
define('QGPE_DEFAULT_MAX_LOG_RECORDS', 0);

/**
 * Runtime guard to avoid duplicate logging when QuickGrid triggers WP trash/restore/delete hooks.
 *
 * @param bool|null $set Optional state to set.
 * @return bool
 */
function qgpe_is_internal_log_guard_active($set = null) {
    static $active = false;
    if ($set !== null) {
        $active = (bool) $set;
    }
    return $active;
}

/**
 * Get the configured maximum log retention count (0 = unlimited).
 *
 * @return int
 */
function qgpe_get_max_log_records() {
    $raw   = get_option('_qgpe_max_log_records', QGPE_DEFAULT_MAX_LOG_RECORDS);
    $limit = absint(apply_filters('qgpe_max_log_records', $raw));
    return $limit;
}

/**
 * Create or upgrade the change log database table.
 */
function qgpe_create_change_log_table() {
    global $wpdb;

    $table_name      = $wpdb->prefix . 'qgpe_change_log';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE {$table_name} (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        batch_id VARCHAR(64) NOT NULL DEFAULT '',
        batch_label VARCHAR(200) NOT NULL DEFAULT '',
        product_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
        product_name VARCHAR(500) NOT NULL DEFAULT '',
        field_name VARCHAR(100) NOT NULL DEFAULT '',
        old_value VARCHAR(500) NOT NULL DEFAULT '',
        new_value VARCHAR(500) NOT NULL DEFAULT '',
        user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
        user_login VARCHAR(60) NOT NULL DEFAULT '',
        changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY batch_id (batch_id),
        KEY product_changed (product_id, changed_at),
        KEY field_name (field_name),
        KEY user_id (user_id),
        KEY changed_at (changed_at)
    ) {$charset_collate};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);

    update_option('_qgpe_changelog_db_version', QGPE_CHANGELOG_DB_VERSION, false);
}

/**
 * Ensure the change log schema is up to date (runs dbDelta only on version change).
 */
add_action('admin_init', 'qgpe_ensure_change_log_table_exists');
function qgpe_ensure_change_log_table_exists() {
    if (get_option('_qgpe_changelog_db_version') !== QGPE_CHANGELOG_DB_VERSION) {
        qgpe_create_change_log_table();
    }
}

/**
 * Generate a unique batch identifier for bulk operations.
 *
 * @param string $prefix Short operation prefix (e.g., 'bulk_price', 'bulk_save', 'csv', 'bulk_trash').
 * @return string
 */
function qgpe_generate_batch_id($prefix = 'batch') {
    $clean_prefix = preg_replace('/[^a-z0-9_]/i', '', (string) $prefix);
    return strtolower($clean_prefix) . '_' . gmdate('YmdHis') . '_' . strtolower(wp_generate_password(6, false, false));
}

/**
 * Prune oldest records so at most $keep_count newest records remain.
 * Uses the clustered PRIMARY KEY index (id DESC) for fast O(1) range deletion.
 *
 * @param int $keep_count Number of most recent records to keep (0 deletes all).
 * @return int Number of deleted rows.
 */
function qgpe_prune_change_log_to_limit($keep_count) {
    global $wpdb;
    qgpe_ensure_change_log_table_exists();

    $table      = $wpdb->prefix . 'qgpe_change_log';
    $keep_count = absint($keep_count);

    if ($keep_count === 0) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $deleted = $wpdb->query("DELETE FROM `{$table}`");
        return $deleted !== false ? (int) $deleted : 0;
    }

    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $cutoff_id = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM `{$table}` ORDER BY id DESC LIMIT 1 OFFSET %d",
        $keep_count - 1
    ));

    if (!$cutoff_id) {
        return 0;
    }

    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $deleted = $wpdb->query($wpdb->prepare(
        "DELETE FROM `{$table}` WHERE id < %d",
        absint($cutoff_id)
    ));

    return $deleted !== false ? (int) $deleted : 0;
}

/**
 * Schedule automatic retention pruning once at the end of a request that wrote logs.
 */
function qgpe_schedule_log_retention_prune() {
    static $scheduled = false;
    if (!$scheduled) {
        $scheduled = true;
        add_action('shutdown', 'qgpe_run_scheduled_log_retention_prune');
    }
}

/**
 * Shutdown callback: enforce optional user-configured max record retention (0 = unlimited).
 */
function qgpe_run_scheduled_log_retention_prune() {
    $max_records = qgpe_get_max_log_records();
    if ($max_records > 0) {
        qgpe_prune_change_log_to_limit($max_records);
    }
}

/**
 * Get configured automatic time-based log retention in days (0 = keep forever).
 *
 * @return int
 */
function qgpe_get_log_retention_days() {
    return max(0, min(3650, absint(get_option('_qgpe_log_retention_days', 0))));
}

/**
 * Prune change log records older than the specified number of days.
 *
 * @param int $days Number of days to retain (0 = do nothing).
 * @return int Deleted row count.
 */
function qgpe_prune_change_log_older_than_days($days) {
    $days = absint($days);
    if ($days <= 0) {
        return 0;
    }

    global $wpdb;
    qgpe_ensure_change_log_table_exists();

    $table  = $wpdb->prefix . 'qgpe_change_log';
    $cutoff = wp_date('Y-m-d H:i:s', time() - ($days * DAY_IN_SECONDS));

    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $deleted = $wpdb->query($wpdb->prepare(
        "DELETE FROM `{$table}` WHERE changed_at < %s",
        $cutoff
    ));

    return $deleted !== false ? (int) $deleted : 0;
}

/**
 * Synchronize the daily WP-Cron schedule for time-based log retention.
 */
function qgpe_sync_log_retention_cron() {
    $days = qgpe_get_log_retention_days();
    if ($days > 0) {
        if (!wp_next_scheduled('qgpe_daily_log_retention_cron')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'qgpe_daily_log_retention_cron');
        }
    } else {
        wp_clear_scheduled_hook('qgpe_daily_log_retention_cron');
    }
}

add_action('admin_init', 'qgpe_sync_log_retention_cron');
add_action('qgpe_daily_log_retention_cron', function () {
    $days = qgpe_get_log_retention_days();
    if ($days > 0) {
        qgpe_prune_change_log_older_than_days($days);
    }
    $max_records = qgpe_get_max_log_records();
    if ($max_records > 0) {
        qgpe_prune_change_log_to_limit($max_records);
    }
});

/**
 * Truncate a log value cleanly to fit the VARCHAR(500) column.
 *
 * @param mixed $val Raw value.
 * @return string
 */
function qgpe_trim_log_value($val) {
    $str = sanitize_text_field((string) $val);
    if (function_exists('mb_strlen') && mb_strlen($str) > 480) {
        return mb_substr($str, 0, 477) . '...';
    }
    if (strlen($str) > 480) {
        return substr($str, 0, 477) . '...';
    }
    return $str;
}

/**
 * Log a single product field change or lifecycle event.
 *
 * @param int    $product_id   Product or variation ID.
 * @param string $product_name Human-readable product name.
 * @param string $field_name   Field or event key.
 * @param mixed  $old_value    Previous value.
 * @param mixed  $new_value    New value.
 * @param string $batch_id     Optional batch ID grouping bulk changes.
 * @param string $batch_label  Optional human-readable batch label.
 * @param bool   $force        Force logging even if old_value === new_value (for lifecycle events).
 */
function qgpe_log_change($product_id, $product_name, $field_name, $old_value, $new_value, $batch_id = '', $batch_label = '', $force = false) {
    $old_str = qgpe_trim_log_value($old_value);
    $new_str = qgpe_trim_log_value($new_value);

    if (!$force && $old_str === $new_str) {
        return;
    }

    global $wpdb;
    qgpe_ensure_change_log_table_exists();

    $current_user = wp_get_current_user();
    $user_id      = ($current_user && $current_user->ID) ? absint($current_user->ID) : 0;
    $user_login   = ($current_user && !empty($current_user->user_login)) ? sanitize_user($current_user->user_login) : 'system';

    $inserted = $wpdb->insert(
        $wpdb->prefix . 'qgpe_change_log',
        array(
            'batch_id'     => sanitize_text_field((string) $batch_id),
            'batch_label'  => sanitize_text_field((string) $batch_label),
            'product_id'   => absint($product_id),
            'product_name' => qgpe_trim_log_value($product_name),
            'field_name'   => sanitize_text_field((string) $field_name),
            'old_value'    => $old_str,
            'new_value'    => $new_str,
            'user_id'      => $user_id,
            'user_login'   => $user_login,
            'changed_at'   => current_time('mysql'),
        ),
        array('%s', '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s')
    );

    if ($inserted) {
        qgpe_schedule_log_retention_prune();
    }
}

/**
 * Capture a normalized snapshot of all trackable product fields before or after editing.
 *
 * @param WC_Product $product Product object.
 * @param bool       $include_extended Include full modal fields (terms, SEO, descriptions, images, etc.).
 * @return array<string, string>
 */
function qgpe_capture_product_snapshot($product, $include_extended = false) {
    if (!$product || !is_a($product, 'WC_Product')) {
        return array();
    }

    $pid = $product->get_id();

    $len = trim((string) $product->get_length());
    $wid = trim((string) $product->get_width());
    $hei = trim((string) $product->get_height());
    $dims = ($len !== '' || $wid !== '' || $hei !== '') ? ($len . ' x ' . $wid . ' x ' . $hei) : '';

    $brand_name = '';
    $brand_tax  = function_exists('qgpe_get_brand_taxonomy') ? qgpe_get_brand_taxonomy() : '';
    if ($pid && $brand_tax !== '') {
        $b_terms = wp_get_post_terms($pid, $brand_tax, array('fields' => 'names'));
        if (!is_wp_error($b_terms) && !empty($b_terms)) {
            $brand_name = implode(', ', $b_terms);
        }
    }

    $snap = array(
        'title'           => (string) $product->get_name(),
        'sku'             => (string) $product->get_sku(),
        'gtin'            => method_exists($product, 'get_global_unique_id')
            ? (string) $product->get_global_unique_id()
            : ($pid ? (string) get_post_meta($pid, '_global_unique_id', true) : ''),
        'post_status'     => (string) $product->get_status(),
        'manage_stock'    => $product->get_manage_stock() ? 'yes' : 'no',
        'stock'           => $product->get_stock_quantity() !== null ? (string) $product->get_stock_quantity() : '',
        'stock_status'    => (string) $product->get_stock_status(),
        'weight'          => (string) $product->get_weight(),
        'dimensions'      => $dims,
        'shipping_class'  => (string) $product->get_shipping_class(),
        'visibility'      => (string) $product->get_catalog_visibility(),
        'reviews_allowed' => $product->get_reviews_allowed() ? 'yes' : 'no',
        'password'        => (string) $product->get_post_password(),
        'post_date'       => $product->get_date_created() ? $product->get_date_created()->date('Y-m-d H:i') : '',
        'brand'           => $brand_name,
    );

    if ($product->get_type() !== 'variable') {
        $snap['regular_price'] = (string) $product->get_regular_price();
        $snap['sale_price']    = (string) $product->get_sale_price();
    }

    if ($include_extended) {
        $snap['product_type']      = (string) $product->get_type();
        $snap['slug']              = (string) $product->get_slug();
        $snap['virtual']           = $product->is_virtual() ? 'yes' : 'no';
        $snap['downloadable']      = $product->is_downloadable() ? 'yes' : 'no';
        $snap['backorders']        = (string) $product->get_backorders();
        $snap['low_stock']         = (string) $product->get_low_stock_amount();
        $snap['sold_individually'] = $product->get_sold_individually() ? 'yes' : 'no';
        $snap['image_id']          = $product->get_image_id() ? (string) $product->get_image_id() : '';
        $gallery                   = $product->get_gallery_image_ids();
        $snap['gallery_ids']       = !empty($gallery) ? implode(',', array_map('absint', $gallery)) : '';

        $snap['short_desc'] = trim(wp_strip_all_tags((string) $product->get_short_description()));
        $snap['full_desc']  = trim(wp_strip_all_tags((string) $product->get_description()));

        $cats = $pid ? wp_get_post_terms($pid, 'product_cat', array('fields' => 'names')) : array();
        $tags = $pid ? wp_get_post_terms($pid, 'product_tag', array('fields' => 'names')) : array();
        $snap['categories'] = (!is_wp_error($cats) && !empty($cats)) ? implode(', ', $cats) : '';
        $snap['tags']       = (!is_wp_error($tags) && !empty($tags)) ? implode(', ', $tags) : '';

        // Attributes summary
        $attr_parts = array();
        foreach ($product->get_attributes() as $attr) {
            if (is_a($attr, 'WC_Product_Attribute')) {
                $attr_parts[] = $attr->get_name() . ': ' . implode('|', (array) $attr->get_options());
            }
        }
        $snap['attributes'] = implode(' ; ', $attr_parts);
    }

    return (array) apply_filters('qgpe_capture_product_snapshot', $snap, $product, $include_extended);
}

/**
 * Compare two product snapshots and log every field that changed.
 *
 * @param int                   $product_id   Product ID.
 * @param string                $product_name Product title for display in log.
 * @param array<string, string> $before       Snapshot before edit.
 * @param array<string, string> $after        Snapshot after edit.
 * @param string                $batch_id     Optional batch ID.
 * @param string                $batch_label  Optional batch label.
 * @return int Number of logged changes.
 */
function qgpe_log_product_diff($product_id, $product_name, $before, $after, $batch_id = '', $batch_label = '') {
    $count = 0;
    foreach ($after as $field => $new_val) {
        if (!array_key_exists($field, $before)) {
            continue;
        }
        $old_val = $before[$field];
        if ((string) $old_val !== (string) $new_val) {
            qgpe_log_change($product_id, $product_name, $field, $old_val, $new_val, $batch_id, $batch_label);
            $count++;
        }
    }
    return $count;
}

/**
 * List of field keys that support automated rollback (populated by QuickGrid Pro add-on).
 *
 * @return array<int, string>
 */
function qgpe_get_rollbackable_fields() {
    return (array) apply_filters('qgpe_rollbackable_fields', array());
}

/* ==========================================================================
   NATIVE WORDPRESS PRODUCT LIFECYCLE HOOKS (Trash / Restore / Delete)
   Captures actions even when triggered outside QuickGrid's Quick Editor UI.
   ========================================================================== */

add_action('wp_trash_post', 'qgpe_hook_log_wp_trash_product', 10, 2);
function qgpe_hook_log_wp_trash_product($post_id, $previous_status = '') {
    if (qgpe_is_internal_log_guard_active() || get_post_type($post_id) !== 'product') {
        return;
    }
    $post = get_post($post_id);
    if (!$post) {
        return;
    }
    $prev = $previous_status !== '' ? $previous_status : $post->post_status;
    qgpe_log_change($post_id, $post->post_title, 'product_trashed', $prev, 'trash', '', 'WP Admin', true);
}

add_action('untrashed_post', 'qgpe_hook_log_wp_untrash_product', 10, 2);
function qgpe_hook_log_wp_untrash_product($post_id, $previous_status = '') {
    if (qgpe_is_internal_log_guard_active() || get_post_type($post_id) !== 'product') {
        return;
    }
    $post = get_post($post_id);
    if (!$post) {
        return;
    }
    qgpe_log_change($post_id, $post->post_title, 'product_restored', 'trash', $post->post_status, '', 'WP Admin', true);
}

add_action('before_delete_post', 'qgpe_hook_log_wp_delete_product', 10, 2);
function qgpe_hook_log_wp_delete_product($post_id, $post = null) {
    if (qgpe_is_internal_log_guard_active()) {
        return;
    }
    if (!$post) {
        $post = get_post($post_id);
    }
    if (!$post || $post->post_type !== 'product') {
        return;
    }
    $sku  = (string) get_post_meta($post_id, '_sku', true);
    $info = $post->post_status . ($sku !== '' ? ' | SKU: ' . $sku : '');
    qgpe_log_change($post_id, $post->post_title, 'product_deleted', $info, 'permanently_deleted', '', 'WP Admin', true);
}

/* ==========================================================================
   AJAX HANDLERS: QUERY, ROLLBACK, SELECTIVE CLEANUP, RETENTION & CSV EXPORT
   ========================================================================== */

/**
 * AJAX: Fetch change log records with optional filters + pagination + storage stats.
 */
add_action('wp_ajax_qgpe_get_change_log', 'qgpe_get_change_log_callback');
function qgpe_get_change_log_callback() {
    check_ajax_referer('qgpe_history_nonce', 'nonce');
    $i18n = qgpe_get_i18n_strings();

    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error($i18n['msg_access_denied']);
    }

    global $wpdb;
    qgpe_ensure_change_log_table_exists();
    $table = $wpdb->prefix . 'qgpe_change_log';

    $product_id   = isset($_GET['product_id']) ? absint($_GET['product_id']) : 0;
    $user_id      = isset($_GET['user_id']) ? absint($_GET['user_id']) : 0;
    $field_name   = isset($_GET['field_name']) ? sanitize_text_field(wp_unslash($_GET['field_name'])) : '';
    $search_query = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
    $page         = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
    $per_page     = 30;
    $offset       = ($page - 1) * $per_page;

    $where  = 'WHERE 1=1';
    $values = array();

    if ($product_id > 0) {
        $where   .= ' AND product_id = %d';
        $values[] = $product_id;
    }
    if ($search_query !== '') {
        if (is_numeric($search_query)) {
            $where   .= ' AND (product_id = %d OR product_name LIKE %s)';
            $values[] = absint($search_query);
            $values[] = '%' . $wpdb->esc_like($search_query) . '%';
        } else {
            $where   .= ' AND (product_name LIKE %s OR batch_label LIKE %s OR old_value LIKE %s OR new_value LIKE %s)';
            $like     = '%' . $wpdb->esc_like($search_query) . '%';
            $values[] = $like;
            $values[] = $like;
            $values[] = $like;
            $values[] = $like;
        }
    }
    if ($user_id > 0) {
        $where   .= ' AND user_id = %d';
        $values[] = $user_id;
    }
    if ($field_name !== '') {
        $where   .= ' AND field_name = %s';
        $values[] = $field_name;
    }

    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $total_all_records = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$table}`");

    if (!empty($values)) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `{$table}` {$where}", ...$values));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $rows  = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM `{$table}` {$where} ORDER BY id DESC LIMIT %d OFFSET %d",
            ...array_merge($values, array($per_page, $offset))
        ));
    } else {
        $total = $total_all_records;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows  = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM `{$table}` ORDER BY id DESC LIMIT %d OFFSET %d",
            $per_page,
            $offset
        ));
    }

    $batch_counts        = array();
    $batch_rollbackable  = array();
    $batch_ids           = array();
    $allow_rollback      = (bool) apply_filters('qgpe_allow_history_rollback', false);
    $rollbackable_fields = $allow_rollback ? qgpe_get_rollbackable_fields() : array();

    if (!empty($rows)) {
        foreach ($rows as $row) {
            if (!empty($row->batch_id)) {
                $batch_ids[] = $row->batch_id;
            }
        }
        $batch_ids = array_values(array_unique($batch_ids));
        if (!empty($batch_ids)) {
            $placeholders = implode(', ', array_fill(0, count($batch_ids), '%s'));
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $counts_res = $wpdb->get_results($wpdb->prepare(
                "SELECT batch_id, COUNT(*) AS cnt FROM `{$table}` WHERE batch_id IN ({$placeholders}) GROUP BY batch_id",
                ...$batch_ids
            ));
            foreach ($counts_res as $cr) {
                $batch_counts[$cr->batch_id] = (int) $cr->cnt;
            }

            if ($allow_rollback && !empty($rollbackable_fields)) {
                $rb_placeholders = implode(', ', array_fill(0, count($rollbackable_fields), '%s'));
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $rb_res = $wpdb->get_results($wpdb->prepare(
                    "SELECT batch_id, COUNT(*) AS cnt FROM `{$table}` WHERE batch_id IN ({$placeholders}) AND (field_name IN ({$rb_placeholders}) OR field_name LIKE %s) GROUP BY batch_id",
                    ...array_merge($batch_ids, $rollbackable_fields, array('meta:%'))
                ));
                foreach ($rb_res as $rr) {
                    $batch_rollbackable[$rr->batch_id] = (int) $rr->cnt;
                }
            }
        }
    }

    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $users = $wpdb->get_results("SELECT DISTINCT user_id, user_login FROM `{$table}` ORDER BY user_login ASC");
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $fields = $wpdb->get_col("SELECT DISTINCT field_name FROM `{$table}` ORDER BY field_name ASC");

    wp_send_json_success(array(
        'rows'                => $rows,
        'batch_counts'        => $batch_counts,
        'batch_rollbackable'  => $batch_rollbackable,
        'rollbackable_fields' => $rollbackable_fields,
        'total'               => $total,
        'total_all'           => $total_all_records,
        'max_records'         => qgpe_get_max_log_records(),
        'per_page'            => $per_page,
        'page'                => $page,
        'users'               => $users,
        'fields'              => $fields,
        'currency_symbol'     => wp_strip_all_tags(html_entity_decode(qgpe_get_active_currency_symbol(), ENT_QUOTES, 'UTF-8')),
    ));
}

/**
 * AJAX: Export change log as CSV (streamed in chunks, formula-safe).
 */
add_action('wp_ajax_qgpe_export_change_log', 'qgpe_export_change_log_callback');
function qgpe_export_change_log_callback() {
    check_ajax_referer('qgpe_history_nonce', 'nonce');
    $i18n = qgpe_get_i18n_strings();

    if (!current_user_can('manage_woocommerce')) {
        wp_die(esc_html($i18n['msg_access_denied']), 403);
    }

    global $wpdb;
    qgpe_ensure_change_log_table_exists();
    $table = $wpdb->prefix . 'qgpe_change_log';

    if (ob_get_length()) {
        ob_end_clean();
    }

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="quickgrid-change-log-' . wp_date('Y-m-d') . '.csv"');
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

    // UTF-8 BOM for Excel
    echo "\xEF\xBB\xBF"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    $header_csv = $format_csv_line(array(
        'ID',
        'Batch ID',
        'Batch Label',
        $i18n['history_col_date'],
        $i18n['history_col_product'],
        'Product ID',
        $i18n['history_col_field'],
        $i18n['history_col_old'],
        $i18n['history_col_new'],
        $i18n['history_col_user'],
        'User ID',
    ));
    echo $header_csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

    $batch_size = 500;
    $offset     = 0;

    while (true) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM `{$table}` ORDER BY id DESC LIMIT %d OFFSET %d", $batch_size, $offset),
            ARRAY_A
        );
        if (empty($rows)) {
            break;
        }

        foreach ($rows as $row) {
            $row_csv = $format_csv_line(array(
                $row['id'],
                qgpe_escape_csv_cell($row['batch_id']),
                qgpe_escape_csv_cell($row['batch_label']),
                $row['changed_at'],
                qgpe_escape_csv_cell($row['product_name']),
                $row['product_id'],
                qgpe_escape_csv_cell($row['field_name']),
                qgpe_escape_csv_cell($row['old_value']),
                qgpe_escape_csv_cell($row['new_value']),
                qgpe_escape_csv_cell($row['user_login']),
                $row['user_id'],
            ));
            echo $row_csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }

        $offset += $batch_size;
        if (count($rows) < $batch_size) {
            break;
        }
    }

    exit;
}

/**
 * Render the Change History admin page (assets are enqueued via qpe-changelog-page.js & quickgrid-style.css).
 */
function qgpe_render_history_page() {
    if (!current_user_can('manage_woocommerce')) {
        wp_die(esc_html__('You do not have permission to access this page.', 'quickgrid-product-editor'));
    }

    $i18n        = qgpe_get_i18n_strings();
    $rtl_class   = qgpe_is_plugin_rtl() ? ' qpe-rtl' : ' qpe-ltr';
    $nonce       = wp_create_nonce('qgpe_history_nonce');
    $max_records = qgpe_get_max_log_records();
    ?>
    <div class="wrap qpe-container qpe-history-wrap<?php echo esc_attr($rtl_class); ?>" dir="<?php echo qgpe_is_plugin_rtl() ? 'rtl' : 'ltr'; ?>">
        <div class="qpe-history-header-row">
            <h1 class="wp-heading-inline"><?php echo esc_html($i18n['history_page_title']); ?></h1>
            <span class="qpe-history-usage-pill" id="qpe-history-usage-pill" title="<?php echo esc_attr($i18n['history_retention_tip']); ?>">
                <span class="dashicons dashicons-database"></span>
                <span id="qpe-history-usage-text"><?php echo $max_records > 0 ? '0 / ' . esc_html(number_format_i18n($max_records)) : '0'; ?></span>
            </span>
        </div>
        <hr class="wp-header-end">

        <div class="qpe-history-toolbar">
            <div class="qpe-history-filters">
                <input type="text" id="qpe-hist-search-product" placeholder="<?php echo esc_attr($i18n['history_filter_product']); ?>" class="regular-text" />
                <select id="qpe-hist-filter-user">
                    <option value=""><?php echo esc_html($i18n['history_all_users']); ?></option>
                </select>
                <select id="qpe-hist-filter-field">
                    <option value=""><?php echo esc_html($i18n['history_all_fields']); ?></option>
                    <optgroup label="<?php echo esc_attr($i18n['history_grp_lifecycle']); ?>">
                        <option value="product_created"><?php echo esc_html($i18n['field_product_created']); ?></option>
                        <option value="product_duplicated"><?php echo esc_html($i18n['field_product_duplicated']); ?></option>
                        <option value="product_trashed"><?php echo esc_html($i18n['field_product_trashed']); ?></option>
                        <option value="product_restored"><?php echo esc_html($i18n['field_product_restored']); ?></option>
                        <option value="product_deleted"><?php echo esc_html($i18n['field_product_deleted']); ?></option>
                    </optgroup>
                    <optgroup label="<?php echo esc_attr($i18n['history_grp_pricing_stock']); ?>">
                        <option value="regular_price"><?php echo esc_html($i18n['field_regular_price']); ?></option>
                        <option value="sale_price"><?php echo esc_html($i18n['field_sale_price']); ?></option>
                        <option value="stock"><?php echo esc_html($i18n['field_stock']); ?></option>
                        <option value="stock_status"><?php echo esc_html($i18n['field_stock_status']); ?></option>
                        <option value="manage_stock"><?php echo esc_html($i18n['field_manage_stock']); ?></option>
                        <option value="backorders"><?php echo esc_html($i18n['field_backorders']); ?></option>
                        <option value="low_stock"><?php echo esc_html($i18n['field_low_stock']); ?></option>
                    </optgroup>
                    <optgroup label="<?php echo esc_attr($i18n['history_grp_details']); ?>">
                        <option value="title"><?php echo esc_html($i18n['field_title']); ?></option>
                        <option value="sku"><?php echo esc_html($i18n['field_sku']); ?></option>
                        <option value="post_status"><?php echo esc_html($i18n['field_post_status']); ?></option>
                        <option value="product_type"><?php echo esc_html($i18n['field_product_type']); ?></option>
                        <option value="categories"><?php echo esc_html($i18n['field_categories']); ?></option>
                        <option value="tags"><?php echo esc_html($i18n['field_tags']); ?></option>
                        <option value="brand"><?php echo esc_html($i18n['field_brand']); ?></option>
                        <option value="weight"><?php echo esc_html($i18n['field_weight']); ?></option>
                        <option value="dimensions"><?php echo esc_html($i18n['field_dimensions']); ?></option>
                        <option value="shipping_class"><?php echo esc_html($i18n['field_shipping_class']); ?></option>
                        <option value="visibility"><?php echo esc_html($i18n['field_visibility']); ?></option>
                        <option value="reviews_allowed"><?php echo esc_html($i18n['field_reviews_allowed']); ?></option>
                        <option value="slug"><?php echo esc_html($i18n['field_slug']); ?></option>
                        <option value="password"><?php echo esc_html($i18n['field_password']); ?></option>
                        <option value="post_date"><?php echo esc_html($i18n['field_post_date']); ?></option>
                        <option value="image_id"><?php echo esc_html($i18n['field_image_id']); ?></option>
                        <option value="gallery_ids"><?php echo esc_html($i18n['field_gallery_ids']); ?></option>
                        <option value="short_desc"><?php echo esc_html($i18n['field_short_desc']); ?></option>
                        <option value="full_desc"><?php echo esc_html($i18n['field_full_desc']); ?></option>
                        <option value="attributes"><?php echo esc_html($i18n['field_attributes']); ?></option>
                        <option value="variation_created"><?php echo esc_html($i18n['field_variation_created']); ?></option>
                        <option value="variation_deleted"><?php echo esc_html($i18n['field_variation_deleted']); ?></option>
                        <option value="gtin"><?php echo esc_html($i18n['field_gtin']); ?></option>
                    </optgroup>
                    <?php do_action('qgpe_history_filter_extra_fields', $i18n); ?>
                </select>
                <button type="button" class="button qpe-btn-custom" id="qpe-hist-search-btn">
                    <span class="dashicons dashicons-search"></span>
                </button>
            </div>
            <div class="qpe-history-actions">
                <form method="post" action="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" style="display:inline;">
                    <input type="hidden" name="action" value="qgpe_export_change_log" />
                    <input type="hidden" name="nonce" value="<?php echo esc_attr($nonce); ?>" />
                    <button type="submit" class="button button-secondary qpe-btn-custom">
                        <span class="dashicons dashicons-download"></span>
                        <span><?php echo esc_html($i18n['history_export_csv']); ?></span>
                    </button>
                </form>
                <?php do_action('qgpe_history_toolbar_actions', $i18n, $nonce); ?>
                <?php if (!qgpe_is_pro_active()) :
                    $is_fa = function_exists('qgpe_get_resolved_language') && qgpe_get_resolved_language() === 'fa_IR';
                    ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=quickgrid-pro')); ?>" class="button button-secondary qpe-btn-custom" style="border-color:#86efac;color:#15803d;font-weight:600;">
                        <span>&#9733; <?php echo esc_html($is_fa ? 'بازگردانی یک‌کلیکی و اسنپ‌شات کاتالوگ در Pro' : 'One-Click Rollback & Snapshots in Pro'); ?> &rarr;</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <div id="qpe-history-table-wrap" class="qpe-table-scroll">
            <table class="wp-list-table widefat striped qpe-history-table">
                <thead>
                    <tr>
                        <th style="width:60px;">#</th>
                        <th style="width:165px;"><?php echo esc_html($i18n['history_col_date']); ?></th>
                        <th><?php echo esc_html($i18n['history_col_product']); ?></th>
                        <th style="width:150px;"><?php echo esc_html($i18n['history_col_field']); ?></th>
                        <th style="width:160px;"><?php echo esc_html($i18n['history_col_old']); ?></th>
                        <th style="width:160px;"><?php echo esc_html($i18n['history_col_new']); ?></th>
                        <th style="width:110px;"><?php echo esc_html($i18n['history_col_user']); ?></th>
                        <th style="width:165px;"><?php echo esc_html($i18n['history_col_actions']); ?></th>
                    </tr>
                </thead>
                <tbody id="qpe-history-tbody">
                    <tr>
                        <td colspan="8" style="text-align:center; padding:30px; color:#64748b;">
                            <?php echo esc_html($i18n['modal_loading']); ?>
                        </td>
                    </tr>
                </tbody>
            </table>
            <div id="qpe-history-pagination" class="qpe-history-pagination"></div>
        </div>

        <?php do_action('qgpe_history_after_table', $i18n, $max_records); ?>
    </div>
    <?php
}
