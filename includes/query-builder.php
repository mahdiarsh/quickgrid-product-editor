<?php
/**
 * Core Product Search & Query Builder
 *
 * Searches across Product ID, Variation ID -> Parent ID, Title, Content, Excerpt,
 * Parent SKU, Variation SKU, and GTIN, and builds standardized wc_get_products() arguments.
 *
 * @package QuickGrid_Product_Editor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Resolve matching parent product IDs for a search term across ID, Title, SKU, Variation SKU & GTIN.
 *
 * @param string             $search_query Search string.
 * @param array<int, string> $statuses     Allowed post statuses.
 * @return array<int, int> Matched parent product IDs.
 */
function qgpe_find_product_ids_by_search($search_query, $statuses = array('publish', 'draft', 'private')) {
    global $wpdb;

    $term = trim(function_exists('qgpe_normalize_digits') ? qgpe_normalize_digits($search_query) : (string) $search_query);
    if ($term === '') {
        return array();
    }

    $clean_statuses = array_values(array_intersect(
        array_map('sanitize_key', (array) $statuses),
        array('publish', 'draft', 'private', 'trash', 'pending')
    ));
    if (empty($clean_statuses)) {
        $clean_statuses = array('publish', 'draft', 'private');
    }

    $status_placeholders = implode(',', array_fill(0, count($clean_statuses), '%s'));
    $like                = '%' . $wpdb->esc_like($term) . '%';
    $matched_ids         = array();

    // A. Direct ID match (product ID or variation ID -> parent ID)
    $numeric_term = ltrim($term, '#');
    if (ctype_digit($numeric_term) && (int) $numeric_term > 0) {
        $exact_id = (int) $numeric_term;
        $post_row = $wpdb->get_row($wpdb->prepare(
            "SELECT ID, post_type, post_parent, post_status FROM {$wpdb->posts} WHERE ID = %d",
            $exact_id
        ));
        if ($post_row) {
            if ($post_row->post_type === 'product' && in_array($post_row->post_status, $clean_statuses, true)) {
                $matched_ids[] = (int) $post_row->ID;
            } elseif ($post_row->post_type === 'product_variation' && (int) $post_row->post_parent > 0) {
                $parent_status = get_post_status((int) $post_row->post_parent);
                if (in_array($parent_status, $clean_statuses, true)) {
                    $matched_ids[] = (int) $post_row->post_parent;
                }
            }
        }
    }

    // B. Title / Content / Excerpt match on parent products
    $params_text = array_merge($clean_statuses, array($like, $like, $like));
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $text_ids = $wpdb->get_col($wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts}
         WHERE post_type = 'product'
           AND post_status IN ({$status_placeholders})
           AND (post_title LIKE %s OR post_content LIKE %s OR post_excerpt LIKE %s)
         LIMIT 5000",
        $params_text
    ));
    if (is_array($text_ids)) {
        $matched_ids = array_merge($matched_ids, array_map('intval', $text_ids));
    }

    // C. SKU & GTIN match on parent products
    $params_meta = array_merge($clean_statuses, array($like));
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $sku_parent_ids = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT p.ID
         FROM {$wpdb->posts} p
         INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
         WHERE p.post_type = 'product'
           AND p.post_status IN ({$status_placeholders})
           AND pm.meta_key IN ('_sku', '_global_unique_id')
           AND pm.meta_value LIKE %s
         LIMIT 5000",
        $params_meta
    ));
    if (is_array($sku_parent_ids)) {
        $matched_ids = array_merge($matched_ids, array_map('intval', $sku_parent_ids));
    }

    // D. SKU & GTIN match on product variations -> return their parent product IDs
    $params_var = array_merge($clean_statuses, array($like));
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $sku_var_parent_ids = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT parent.ID
         FROM {$wpdb->posts} v
         INNER JOIN {$wpdb->posts} parent ON parent.ID = v.post_parent
         INNER JOIN {$wpdb->postmeta} pm ON v.ID = pm.post_id
         WHERE v.post_type = 'product_variation'
           AND parent.post_type = 'product'
           AND parent.post_status IN ({$status_placeholders})
           AND pm.meta_key IN ('_sku', '_global_unique_id')
           AND pm.meta_value LIKE %s
         LIMIT 5000",
        $params_var
    ));
    if (is_array($sku_var_parent_ids)) {
        $matched_ids = array_merge($matched_ids, array_map('intval', $sku_var_parent_ids));
    }

    return array_values(array_unique(array_filter($matched_ids)));
}

/**
 * Build wc_get_products() arguments consistently from filter parameters.
 *
 * @param array<string, mixed> $filters Filter parameters.
 * @return array<string, mixed>
 */
function qgpe_build_product_query_args($filters) {
    $search_query = isset($filters['s']) ? trim((string) $filters['s']) : '';
    $category_id  = isset($filters['product_cat']) ? trim((string) $filters['product_cat']) : '';
    $stock_status = isset($filters['stock_status']) ? trim((string) $filters['stock_status']) : '';
    $brand_filter = isset($filters['brand_filter']) ? trim((string) $filters['brand_filter']) : '';
    $post_status  = isset($filters['post_status']) ? trim((string) $filters['post_status']) : 'all';
    $product_type = isset($filters['product_type']) ? trim((string) $filters['product_type']) : '';
    $paged        = isset($filters['paged']) ? max(1, absint($filters['paged'])) : 1;
    $raw_per_page = isset($filters['per_page']) ? intval($filters['per_page']) : 20;
    $per_page     = ($raw_per_page === -1) ? -1 : max(1, $raw_per_page);
    if ($per_page === -1) {
        $paged = 1;
    }
    $return_type  = isset($filters['return']) ? (string) $filters['return'] : 'objects';

    $args = array(
        'limit'    => $per_page,
        'page'     => $paged,
        'paginate' => true,
        'return'   => $return_type,
        'orderby'  => 'ID',
        'order'    => 'DESC',
    );

    if ($post_status === 'trash') {
        $statuses = array('trash');
    } elseif (in_array($post_status, array('publish', 'draft', 'private'), true)) {
        $statuses = array($post_status);
    } else {
        $statuses = array('publish', 'draft', 'private');
    }
    $args['status'] = $statuses;

    if ($product_type !== '' && in_array($product_type, array('simple', 'variable', 'grouped', 'external'), true)) {
        $args['type'] = $product_type;
    }

    if ($search_query !== '') {
        $matched_ids = qgpe_find_product_ids_by_search($search_query, $statuses);
        if (empty($matched_ids)) {
            $args['include'] = array(0);
        } else {
            $args['include'] = $matched_ids;
        }
    }

    if ($category_id !== '' && $category_id !== '-1' && $category_id !== '0') {
        if (is_numeric($category_id)) {
            $term = get_term_by('id', absint($category_id), 'product_cat');
            if ($term && !is_wp_error($term)) {
                $args['category'] = array($term->slug);
            }
        } else {
            $args['category'] = array($category_id);
        }
    }

    if ($stock_status !== '' && in_array($stock_status, array('instock', 'outofstock', 'onbackorder'), true)) {
        $args['stock_status'] = $stock_status;
    }

    $brand_tax = function_exists('qgpe_get_brand_taxonomy') ? qgpe_get_brand_taxonomy() : '';
    if ($brand_filter !== '' && $brand_filter !== '0' && $brand_tax !== '') {
        $brand_term = get_term_by('id', absint($brand_filter), $brand_tax);
        if ($brand_term && !is_wp_error($brand_term)) {
            $args['tax_query'][] = array(
                'taxonomy' => $brand_tax,
                'field'    => 'slug',
                'terms'    => $brand_term->slug,
            );
        }
    }

    // Min / Max regular price range filter (v3.0)
    $meta_query = isset($args['meta_query']) && is_array($args['meta_query']) ? $args['meta_query'] : array();
    $min_price  = isset($filters['min_price']) && $filters['min_price'] !== '' ? qgpe_sanitize_price_input((string) $filters['min_price']) : '';
    $max_price  = isset($filters['max_price']) && $filters['max_price'] !== '' ? qgpe_sanitize_price_input((string) $filters['max_price']) : '';

    if ($min_price !== '' && is_numeric($min_price)) {
        $meta_query[] = array(
            'key'     => '_regular_price',
            'value'   => (float) $min_price,
            'compare' => '>=',
            'type'    => 'DECIMAL(12,2)',
        );
    }
    if ($max_price !== '' && is_numeric($max_price)) {
        $meta_query[] = array(
            'key'     => '_regular_price',
            'value'   => (float) $max_price,
            'compare' => '<=',
            'type'    => 'DECIMAL(12,2)',
        );
    }

    // Missing-data & quality audit filters (v3.0)
    $missing_filter = isset($filters['missing_filter']) ? sanitize_key((string) $filters['missing_filter']) : '';
    if ($missing_filter !== '') {
        global $wpdb;
        $m_ids = null;

        if ($missing_filter === 'no_sku') {
            $m_ids = $wpdb->get_col(
                "SELECT p.ID FROM {$wpdb->posts} p
                 LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_sku'
                 WHERE p.post_type = 'product' AND p.post_status IN ('publish','draft','private')
                   AND (pm.meta_value IS NULL OR pm.meta_value = '')
                 LIMIT 5000"
            );
        } elseif ($missing_filter === 'no_image') {
            $m_ids = $wpdb->get_col(
                "SELECT p.ID FROM {$wpdb->posts} p
                 LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_thumbnail_id'
                 WHERE p.post_type = 'product' AND p.post_status IN ('publish','draft','private')
                   AND (pm.meta_value IS NULL OR pm.meta_value = '' OR pm.meta_value = '0')
                 LIMIT 5000"
            );
        } elseif ($missing_filter === 'no_sale') {
            $m_ids = $wpdb->get_col(
                "SELECT p.ID FROM {$wpdb->posts} p
                 LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_sale_price'
                 WHERE p.post_type = 'product' AND p.post_status IN ('publish','draft','private')
                   AND (pm.meta_value IS NULL OR pm.meta_value = '')
                 LIMIT 5000"
            );
        } elseif ($missing_filter === 'on_sale') {
            $m_ids = $wpdb->get_col(
                "SELECT DISTINCT p.ID FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_sale_price'
                 WHERE p.post_type = 'product' AND p.post_status IN ('publish','draft','private')
                   AND pm.meta_value IS NOT NULL AND pm.meta_value != '' AND CAST(pm.meta_value AS DECIMAL(12,2)) > 0
                 LIMIT 5000"
            );
        } elseif ($missing_filter === 'no_desc') {
            $m_ids = $wpdb->get_col(
                "SELECT ID FROM {$wpdb->posts}
                 WHERE post_type = 'product' AND post_status IN ('publish','draft','private')
                   AND (post_content IS NULL OR TRIM(post_content) = '')
                 LIMIT 5000"
            );
        } elseif ($missing_filter === 'zero_price') {
            $m_ids = $wpdb->get_col(
                "SELECT p.ID FROM {$wpdb->posts} p
                 LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_price'
                 WHERE p.post_type = 'product' AND p.post_status IN ('publish','draft','private')
                   AND (pm.meta_value IS NULL OR pm.meta_value = '' OR CAST(pm.meta_value AS DECIMAL(12,2)) <= 0)
                 LIMIT 5000"
            );
        } elseif ($missing_filter === 'low_stock') {
            $m_ids = $wpdb->get_col(
                "SELECT p.ID FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} pm_m ON p.ID = pm_m.post_id AND pm_m.meta_key = '_manage_stock' AND pm_m.meta_value = 'yes'
                 INNER JOIN {$wpdb->postmeta} pm_s ON p.ID = pm_s.post_id AND pm_s.meta_key = '_stock'
                 WHERE p.post_type = 'product' AND p.post_status IN ('publish','draft','private')
                   AND CAST(pm_s.meta_value AS SIGNED) <= 5
                 LIMIT 5000"
            );
        }

        if (is_array($m_ids)) {
            $m_ids = array_values(array_unique(array_filter(array_map('intval', $m_ids))));
            if (!empty($args['include'])) {
                $intersect       = array_values(array_intersect($args['include'], $m_ids));
                $args['include'] = !empty($intersect) ? $intersect : array(0);
            } else {
                $args['include'] = !empty($m_ids) ? $m_ids : array(0);
            }
        }
    }

    if (!empty($meta_query)) {
        $args['meta_query'] = $meta_query;
    }

    return $args;
}
