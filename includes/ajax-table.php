<?php
/**
 * AJAX Handlers – Table Listing, Filtering, Two-Stage Delete & Restore
 *
 * @package QuickGrid_Product_Editor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Recursive helper function to render a hierarchical category tree (O(N) parent-indexed).
 *
 * @param array $categories   List of WP_Term objects.
 * @param array $product_cats Selected category term IDs.
 * @param int   $parent_id    Current parent term ID.
 * @param int   $depth        Current recursion depth.
 */
function qgpe_render_category_tree_checkboxes($categories, $product_cats, $parent_id = 0, $depth = 0) {
    if (empty($categories) || is_wp_error($categories)) {
        return;
    }

    // Build parent-to-children map once at depth 0 for O(N) rendering
    static $by_parent = null;
    if ($depth === 0) {
        $by_parent = array();
        foreach ($categories as $cat) {
            $by_parent[(int) $cat->parent][] = $cat;
        }
    }

    if (empty($by_parent[(int) $parent_id])) {
        return;
    }

    foreach ($by_parent[(int) $parent_id] as $cat) {
        $checked = in_array((int) $cat->term_id, array_map('intval', (array) $product_cats), true);
        $prefix  = str_repeat('— ', $depth);
        $padding = $depth * 18;
        ?>
        <div class="qpe-cat-item" style="display:flex; align-items:center; gap:6px; margin-bottom:5px; padding-inline-start: <?php echo absint($padding); ?>px;">
            <input type="checkbox" class="qpe-modal-cat-checkbox" value="<?php echo absint($cat->term_id); ?>" <?php checked($checked, true); ?> style="border-radius: 4px;" />
            <span style="font-size:12px; color:<?php echo $depth > 0 ? '#475569' : '#0f172a'; ?>; font-weight:<?php echo $depth === 0 ? '600' : 'normal'; ?>;">
                <?php echo esc_html($prefix . $cat->name); ?>
            </span>
        </div>
        <?php
        qgpe_render_category_tree_checkboxes($categories, $product_cats, $cat->term_id, $depth + 1);
    }
}

/**
 * Fetch live product counts grouped by post status.
 *
 * @return array<string, int>
 */
function qgpe_get_product_status_counts() {
    global $wpdb;

    $status_counts = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT post_status, COUNT(*) as count FROM {$wpdb->posts} WHERE post_type = %s GROUP BY post_status",
            'product'
        ),
        OBJECT_K
    );

    $num_publish = isset($status_counts['publish']) ? absint($status_counts['publish']->count) : 0;
    $num_draft   = isset($status_counts['draft']) ? absint($status_counts['draft']->count) : 0;
    $num_private = isset($status_counts['private']) ? absint($status_counts['private']->count) : 0;
    $num_trash   = isset($status_counts['trash']) ? absint($status_counts['trash']->count) : 0;

    return array(
        'all'     => $num_publish + $num_draft + $num_private,
        'publish' => $num_publish,
        'draft'   => $num_draft,
        'private' => $num_private,
        'trash'   => $num_trash,
    );
}

/**
 * Shared product row renderer used by both initial page load and AJAX filtering.
 *
 * @param array $products         Array of WC_Product instances.
 * @param array $brands           Array of brand WP_Term objects.
 * @param array $shipping_classes Array of WC shipping classes.
 * @param array $i18n             Localized strings dictionary.
 */
function qgpe_render_product_table_rows($products, $brands, $shipping_classes, $i18n) {
    if (empty($products)) {
        ?>
        <tr class="qpe-empty-row">
            <td class="qpe-empty-row-cell" colspan="11" style="text-align: center; padding: 36px 20px; color: #64748b; font-size: 13px;"><?php echo esc_html($i18n['no_products_found']); ?></td>
        </tr>
        <?php
        return;
    }

    // Prime term caches in one query for the current page of products
    $page_ids = array_map(function ($p) {
        return $p->get_id();
    }, $products);
    update_object_term_cache($page_ids, 'product');

    $brand_tax             = function_exists('qgpe_get_brand_taxonomy') ? qgpe_get_brand_taxonomy() : '';
    $placeholder_src       = wc_placeholder_img_src();
    $use_jalali            = function_exists('qgpe_should_use_jalali') && qgpe_should_use_jalali('admin');

    foreach ($products as $product) :
        $p_id            = $product->get_id();
        $image_id        = $product->get_image_id();
        $image_url       = $image_id ? wp_get_attachment_image_url($image_id, 'thumbnail') : $placeholder_src;
        $status          = $product->get_status();
        $type            = $product->get_type();
        $post_password   = $product->get_post_password();
        $stock_status    = $product->get_stock_status();
        $managing_stock  = $product->get_manage_stock();
        $weight          = $product->get_weight();
        $length          = $product->get_length();
        $width           = $product->get_width();
        $height          = $product->get_height();
        $shipping_class  = $product->get_shipping_class();
        $visibility      = $product->get_catalog_visibility();
        $reviews_allowed = $product->get_reviews_allowed();
        $date_obj        = $product->get_date_created();
        if ($use_jalali) {
            $date_created = ($date_obj && function_exists('qgpe_format_timestamp_localized'))
                ? qgpe_format_timestamp_localized($date_obj->getTimestamp(), true, 'admin', false)
                : '';
        } else {
            $date_created = $date_obj ? $date_obj->date('Y-m-d\TH:i') : '';
        }

        $is_draft    = ($status === 'draft');
        $is_private  = ($status === 'private');
        $is_trash    = ($status === 'trash');
        $is_password = !empty($post_password);

        $p_sku  = $product->get_sku();
        $p_gtin = method_exists($product, 'get_global_unique_id')
            ? (string) $product->get_global_unique_id()
            : (string) get_post_meta($p_id, '_global_unique_id', true);
        $cats  = wp_get_post_terms($p_id, 'product_cat', array('fields' => 'names'));
        $tags  = wp_get_post_terms($p_id, 'product_tag', array('fields' => 'names'));

        $cat_names = is_wp_error($cats) ? '' : implode(', ', $cats);
        $tag_names = is_wp_error($tags) ? '' : implode(', ', $tags);

        $current_brand_id = 0;
        if ($brand_tax !== '') {
            $product_brands = wp_get_post_terms($p_id, $brand_tax, array('fields' => 'ids'));
            if (!empty($product_brands) && !is_wp_error($product_brands)) {
                $current_brand_id = (int) $product_brands[0];
            }
        }

        $var_count      = ($type === 'variable') ? count($product->get_children()) : 0;
        ?>
        <tr id="product-row-<?php echo absint($p_id); ?>" data-id="<?php echo absint($p_id); ?>" data-type="<?php echo esc_attr($type); ?>" data-search-text="<?php echo esc_attr(strtolower($product->get_name() . ' ' . $p_id . ' ' . $p_sku . ' ' . $p_gtin . ' ' . $cat_names . ' ' . $tag_names)); ?>">
            <td style="text-align: center;">
                <input type="checkbox" class="qpe-select-product" value="<?php echo absint($p_id); ?>" style="border-radius: 4px;" />
            </td>
            <td style="text-align: center;">
                <div class="qpe-id-cell-stack">
                    <span class="qpe-id-badge" style="border-radius: 8px;">#<?php echo absint($p_id); ?></span>
                    <?php if (!$is_trash) :
                        $view_url = get_permalink($p_id);
                        if ($view_url) : ?>
                            <a href="<?php echo esc_url($view_url); ?>" target="_blank" rel="noopener noreferrer" class="qpe-view-product-btn" title="<?php echo esc_attr(!empty($i18n['title_view_product']) ? $i18n['title_view_product'] : 'View product on site'); ?>">
                                <span class="dashicons dashicons-external"></span>
                            </a>
                        <?php endif;
                    endif; ?>
                    <?php do_action('qgpe_table_after_view_btn', $product, $p_id, $type, $var_count, $i18n); ?>
                    <?php if ($is_draft) : ?>
                        <span class="qpe-draft-badge" style="border-radius: 8px;"><?php echo esc_html($i18n['status_draft']); ?></span>
                    <?php elseif ($is_private) : ?>
                        <span class="qpe-private-badge" style="border-radius: 8px;"><?php echo esc_html($i18n['status_private']); ?></span>
                    <?php elseif ($is_trash) : ?>
                        <span class="qpe-private-badge" style="background:#fef2f2; color:#ef4444; border-color:#fecaca; border-radius: 8px;"><?php echo esc_html($i18n['status_trash']); ?></span>
                    <?php elseif ($is_password) : ?>
                        <span class="qpe-private-badge" style="background:#fef3c7; color:#d97706; border-color:#fde68a; border-radius: 8px;"><?php echo esc_html($i18n['status_password']); ?></span>
                    <?php endif; ?>
                </div>
            </td>
            <td style="text-align: center;">
                <img src="<?php echo esc_url($image_url); ?>" alt="<?php echo esc_attr($product->get_name()); ?>" class="qpe-product-img qpe-open-modal" data-id="<?php echo absint($p_id); ?>" style="border-radius: 8px;" />
            </td>
            <td>
                <input type="text" class="qpe-title widefat" value="<?php echo esc_attr($product->get_name()); ?>" style="border-radius: 8px;" />
            </td>
            <td class="col-sku" style="display: none;">
                <input type="text" class="qpe-sku widefat" value="<?php echo esc_attr($p_sku); ?>" placeholder="SKU..." style="border-radius: 8px;" />
            </td>
            <td class="col-gtin" style="display: none;">
                <div style="display:flex; align-items:center; gap:4px;">
                    <input type="text" class="qpe-gtin widefat" value="<?php echo esc_attr($p_gtin); ?>" placeholder="EAN-13 / GTIN..." style="border-radius: 8px; direction: ltr; font-family: monospace; font-size: 12px; flex:1; min-width: 112px;" />
                    <button type="button" class="button button-secondary qpe-view-barcode-btn" data-id="<?php echo absint($p_id); ?>" title="<?php echo esc_attr(!empty($i18n['bc_view_tip']) ? $i18n['bc_view_tip'] : 'View / Print Product Barcode'); ?>" style="padding: 3px 6px !important; min-height: 28px !important; line-height: 1 !important; display:inline-flex; align-items:center; justify-content:center; border-radius: 7px; flex-shrink:0;">
                        <svg width="16" height="14" viewBox="0 0 18 14" fill="currentColor" aria-hidden="true"><rect x="0" y="0" width="2" height="14"/><rect x="3" y="0" width="1" height="14"/><rect x="5" y="0" width="2" height="14"/><rect x="8" y="0" width="1" height="14"/><rect x="10" y="0" width="3" height="14"/><rect x="14" y="0" width="1" height="14"/><rect x="16" y="0" width="2" height="14"/></svg>
                    </button>
                </div>
            </td>
            <td class="col-qr" style="text-align: center;">
                <?php $p_qr_url = get_permalink($p_id); ?>
                <button type="button" class="button button-secondary qpe-view-qr-btn" data-id="<?php echo absint($p_id); ?>" data-url="<?php echo esc_url($p_qr_url ? $p_qr_url : home_url('/?p=' . $p_id)); ?>" title="<?php echo esc_attr(!empty($i18n['qr_view_tip']) ? $i18n['qr_view_tip'] : 'View / Download Product QR Code'); ?>" style="padding: 4px 7px !important; min-height: 28px !important; line-height: 1 !important; display:inline-flex; align-items:center; justify-content:center; border-radius: 7px;">
                    <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M1 1h5v5H1V1zm1.5 1.5v2h2v-2h-2zM10 1h5v5h-5V1zm1.5 1.5v2h2v-2h-2zM1 10h5v5H1v-5zm1.5 1.5v2h2v-2h-2zM8 8h2v2H8V8zm2 2h2v2h-2v-2zm2-2h3v2h-3V8zm-4 4h2v3H8v-3zm4 0h3v3h-3v-3z"/></svg>
                </button>
            </td>
            <td class="col-status" style="display: none;">
                <select class="qpe-status widefat" style="border-radius: 8px;">
                    <option value="publish" <?php selected($status, 'publish'); ?>><?php echo esc_html($i18n['status_publish']); ?></option>
                    <option value="draft" <?php selected($status, 'draft'); ?>><?php echo esc_html($i18n['status_draft']); ?></option>
                    <option value="private" <?php selected($status, 'private'); ?>><?php echo esc_html($i18n['status_private']); ?></option>
                </select>
            </td>
            <td class="col-password" style="display: none;">
                <input type="text" class="qpe-password widefat" value="<?php echo esc_attr($post_password); ?>" placeholder="<?php echo esc_attr($i18n['modal_password_ph']); ?>" style="border-radius: 8px;" />
            </td>
            <td class="col-brand" style="display: none;">
                <select class="qpe-brand widefat" style="border-radius: 8px;">
                    <option value="0"><?php echo esc_html($i18n['no_brand']); ?></option>
                    <?php if (!empty($brands)) : foreach ($brands as $b) : ?>
                        <option value="<?php echo absint($b->term_id); ?>" <?php selected($current_brand_id, $b->term_id); ?>><?php echo esc_html($b->name); ?></option>
                    <?php endforeach; endif; ?>
                </select>
            </td>
            <td class="col-regular-price">
                <?php if ($type === 'variable') : ?>
                    <button type="button" class="qpe-quick-var-price-trigger button button-secondary" data-product-id="<?php echo absint($p_id); ?>" title="<?php echo esc_attr($i18n['title_var_quick_edit']); ?>">
                        <?php echo esc_html($i18n['btn_variable']); ?>
                    </button>
                <?php else : ?>
                    <input type="text" class="qpe-regular-price qpe-formatted-price" value="<?php echo esc_attr(qgpe_format_price($product->get_regular_price())); ?>" />
                <?php endif; ?>
            </td>
            <td class="col-sale-price">
                <?php if ($type === 'variable') : ?>
                    <button type="button" class="qpe-quick-var-price-trigger button button-secondary" data-product-id="<?php echo absint($p_id); ?>" title="<?php echo esc_attr($i18n['title_var_quick_edit']); ?>">
                        <?php echo esc_html($i18n['btn_variable']); ?>
                    </button>
                <?php else : ?>
                    <input type="text" class="qpe-sale-price qpe-formatted-price" value="<?php echo esc_attr(qgpe_format_price($product->get_sale_price())); ?>" />
                <?php endif; ?>
            </td>
            <td class="col-stock" style="text-align: center;">
                <?php if ($type === 'variable') : ?>
                    <span style="font-size:11px; color:#94a3b8; display:block;"><?php echo esc_html($i18n['var_stock_in_vars']); ?></span>
                <?php else : ?>
                    <input type="number" class="qpe-stock widefat" value="<?php echo esc_attr($product->get_stock_quantity()); ?>" style="border-radius: 8px;" <?php echo $managing_stock ? '' : 'disabled'; ?> />
                <?php endif; ?>
            </td>
            <td class="col-stock-status">
                <?php if ($type === 'variable') : ?>
                    <span style="font-size:11px; color:#94a3b8; display:block; text-align:center;"><?php echo esc_html($i18n['var_stock_auto']); ?></span>
                <?php else : ?>
                    <select class="qpe-stock-status widefat" style="border-radius: 8px;">
                        <option value="instock" <?php selected($stock_status, 'instock'); ?>><?php echo esc_html($i18n['instock']); ?></option>
                        <option value="outofstock" <?php selected($stock_status, 'outofstock'); ?>><?php echo esc_html($i18n['outofstock']); ?></option>
                        <option value="onbackorder" <?php selected($stock_status, 'onbackorder'); ?>><?php echo esc_html($i18n['onbackorder']); ?></option>
                    </select>
                <?php endif; ?>
            </td>
            <td class="col-manage-stock" style="text-align: center;">
                <?php if ($type === 'variable') : ?>
                    <span style="font-size:11px; color:#94a3b8; display:block;">&mdash;</span>
                <?php else : ?>
                    <input type="checkbox" class="qpe-manage-stock-checkbox" value="yes" <?php checked($managing_stock, true); ?> title="<?php echo esc_attr($i18n['manage_stock_tip']); ?>" style="border-radius: 4px;" />
                <?php endif; ?>
            </td>
            <td class="col-weight" style="display: none;">
                <input type="text" class="qpe-weight widefat" value="<?php echo esc_attr($weight); ?>" style="border-radius: 8px;" />
            </td>
            <td class="col-dimensions" style="display: none;">
                <div style="display:flex; gap:2px;">
                    <input type="text" class="qpe-length widefat" value="<?php echo esc_attr($length); ?>" placeholder="L" style="border-radius: 8px;" />
                    <input type="text" class="qpe-width widefat" value="<?php echo esc_attr($width); ?>" placeholder="W" style="border-radius: 8px;" />
                    <input type="text" class="qpe-height widefat" value="<?php echo esc_attr($height); ?>" placeholder="H" style="border-radius: 8px;" />
                </div>
            </td>
            <td class="col-shipping-class" style="display: none;">
                <select class="qpe-shipping-class widefat" style="border-radius: 8px;">
                    <option value=""><?php echo esc_html($i18n['no_shipping_class']); ?></option>
                    <?php foreach ($shipping_classes as $sc) : ?>
                        <option value="<?php echo esc_attr($sc->slug); ?>" <?php selected($shipping_class, $sc->slug); ?>><?php echo esc_html($sc->name); ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
            <td class="col-visibility" style="display: none;">
                <select class="qpe-visibility widefat" style="border-radius: 8px;">
                    <option value="visible" <?php selected($visibility, 'visible'); ?>><?php echo esc_html($i18n['vis_visible']); ?></option>
                    <option value="catalog" <?php selected($visibility, 'catalog'); ?>><?php echo esc_html($i18n['vis_catalog']); ?></option>
                    <option value="search" <?php selected($visibility, 'search'); ?>><?php echo esc_html($i18n['vis_search']); ?></option>
                    <option value="hidden" <?php selected($visibility, 'hidden'); ?>><?php echo esc_html($i18n['vis_hidden']); ?></option>
                </select>
            </td>
            <td class="col-reviews" style="display: none; text-align: center;">
                <input type="checkbox" class="qpe-reviews" value="yes" <?php checked($reviews_allowed, true); ?> style="border-radius: 4px;" />
            </td>
            <td class="col-date" style="display: none;">
                <?php if ($use_jalali) : ?>
                    <input type="text" class="qpe-date qpe-jalali-single-date qpe-datepicker-input widefat" readonly value="<?php echo esc_attr($date_created); ?>" placeholder="1405/09/11 12:00" style="direction:ltr; text-align:center; width:148px; min-width:148px; font-size:12px; border-radius: 8px;" />
                <?php else : ?>
                    <input type="datetime-local" class="qpe-date widefat" value="<?php echo esc_attr($date_created); ?>" style="min-width:168px; font-size:11.5px; border-radius: 8px;" />
                <?php endif; ?>
            </td>
            <td class="col-categories" style="display: none;">
                <span style="font-size: 12px; color: #475569;"><?php echo esc_html($cat_names !== '' ? $cat_names : '-'); ?></span>
            </td>
            <td class="col-tags" style="display: none;">
                <span style="font-size: 12px; color: #475569;"><?php echo esc_html($tag_names !== '' ? $tag_names : '-'); ?></span>
            </td>
            <?php do_action('qgpe_table_extra_row_cells', $product, $i18n); ?>
            <td>
                <div class="qpe-action-group" style="justify-content: center;">
                    <?php if ($is_trash) : ?>
                        <button type="button" class="qpe-icon-btn qpe-restore-btn" data-id="<?php echo absint($p_id); ?>" title="<?php echo esc_attr($i18n['title_restore']); ?>" style="background:#f0fdf4; color:#16a34a; border-color:#bbf7d0; border-radius: 8px;">
                            <span class="dashicons dashicons-undo"></span>
                        </button>
                    <?php else : ?>
                        <button type="button" class="qpe-icon-btn qpe-icon-btn-save qpe-save-btn" data-id="<?php echo absint($p_id); ?>" title="<?php echo esc_attr($i18n['title_quick_save']); ?>" aria-label="<?php echo esc_attr($i18n['title_quick_save']); ?>" style="border-radius: 8px;">
                            <svg class="qgpe-save-svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
                        </button>
                        <button type="button" class="qpe-icon-btn qpe-open-modal" data-id="<?php echo absint($p_id); ?>" title="<?php echo esc_attr($i18n['title_full_edit']); ?>" style="border-radius: 8px;">
                            <span class="dashicons dashicons-edit"></span>
                        </button>
                        <button type="button" class="qpe-icon-btn qpe-duplicate-btn" data-id="<?php echo absint($p_id); ?>" title="<?php echo esc_attr($i18n['title_duplicate']); ?>" style="border-radius: 8px;">
                            <span class="dashicons dashicons-admin-page"></span>
                        </button>
                    <?php endif; ?>
                    <button type="button" class="qpe-icon-btn qpe-icon-btn-delete qpe-trigger-delete" data-id="<?php echo absint($p_id); ?>" data-title="<?php echo esc_attr($product->get_name()); ?>" title="<?php echo esc_attr($i18n['title_delete']); ?>" style="border-radius: 8px;">
                        <span class="dashicons dashicons-trash"></span>
                    </button>
                </div>
            </td>
        </tr>
        <?php
    endforeach;
}

/**
 * Filter and render products table rows via AJAX.
 */
add_action('wp_ajax_qgpe_filter_table_products', 'qgpe_filter_table_products_callback');
function qgpe_filter_table_products_callback() {
    check_ajax_referer('qgpe_save_nonce', 'nonce');
    $i18n = qgpe_get_i18n_strings();

    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error($i18n['msg_access_denied']);
    }

    $paged        = isset($_POST['paged']) ? max(1, absint($_POST['paged'])) : 1;
    $search_query = isset($_POST['s']) ? sanitize_text_field(wp_unslash($_POST['s'])) : '';
    $category_id  = isset($_POST['product_cat']) ? sanitize_text_field(wp_unslash($_POST['product_cat'])) : '';
    $stock_status = isset($_POST['stock_status']) ? sanitize_text_field(wp_unslash($_POST['stock_status'])) : '';
    $brand_filter = isset($_POST['brand_filter']) ? sanitize_text_field(wp_unslash($_POST['brand_filter'])) : '';
    $post_status    = isset($_POST['post_status']) ? sanitize_text_field(wp_unslash($_POST['post_status'])) : 'all';
    $product_type   = isset($_POST['product_type']) ? sanitize_text_field(wp_unslash($_POST['product_type'])) : '';
    $missing_filter = isset($_POST['missing_filter']) ? sanitize_key(wp_unslash($_POST['missing_filter'])) : '';
    $min_price      = isset($_POST['min_price']) ? sanitize_text_field(wp_unslash($_POST['min_price'])) : '';
    $max_price      = isset($_POST['max_price']) ? sanitize_text_field(wp_unslash($_POST['max_price'])) : '';

    $allowed_per_page = (array) apply_filters('qgpe_allowed_per_page', array(10, 20, 50, 100, 200, 500, 1000, -1));
    $raw_per_page     = isset($_POST['per_page']) ? sanitize_text_field(wp_unslash($_POST['per_page'])) : '20';
    $per_page         = ($raw_per_page === 'all' || intval($raw_per_page) === -1) ? -1 : intval($raw_per_page);
    if (!in_array($per_page, $allowed_per_page, true)) {
        $per_page = 20;
    }

    $args = qgpe_build_product_query_args(array(
        's'              => $search_query,
        'product_cat'    => $category_id,
        'stock_status'   => $stock_status,
        'brand_filter'   => $brand_filter,
        'post_status'    => $post_status,
        'product_type'   => $product_type,
        'missing_filter' => $missing_filter,
        'min_price'      => $min_price,
        'max_price'      => $max_price,
        'paged'          => $paged,
        'per_page'       => $per_page,
        'return'         => 'objects',
    ));

    $brand_tax = function_exists('qgpe_get_brand_taxonomy') ? qgpe_get_brand_taxonomy() : '';

    $results  = wc_get_products($args);
    $products = $results->products;
    $total    = (int) $results->total;
    $pages    = (int) $results->max_num_pages;

    $brands           = ($brand_tax !== '') ? get_terms(array('taxonomy' => $brand_tax, 'hide_empty' => false)) : array();
    if (is_wp_error($brands)) {
        $brands = array();
    }
    $shipping_classes = (function_exists('WC') && WC()->shipping) ? WC()->shipping->get_shipping_classes() : array();

    ob_start();
    qgpe_render_product_table_rows($products, $brands, $shipping_classes, $i18n);
    $rows_html = ob_get_clean();

    ob_start();
    if ($pages > 1) : ?>
        <div class="qpe-pagination">
            <span class="qpe-pagination-info"><?php echo esc_html(sprintf($i18n['pagination_showing'], $total)); ?></span>
            <div class="qpe-page-numbers-wrap">
                <?php
                echo wp_kses_post(paginate_links(array(
                    'base'      => '#page-%#%',
                    'format'    => '',
                    'prev_text' => $i18n['pagination_prev'],
                    'next_text' => $i18n['pagination_next'],
                    'total'     => $pages,
                    'current'   => $paged,
                )));
                ?>
            </div>
        </div>
    <?php endif;
    $pagination_html = ob_get_clean();

    wp_send_json_success(array(
        'rows'       => $rows_html,
        'pagination' => $pagination_html,
        'status'     => $post_status,
        'total'      => $total,
        'counts'     => qgpe_get_product_status_counts(),
    ));
}

/**
 * Two-stage single product deletion (Trash -> Permanent Delete).
 */
add_action('wp_ajax_qgpe_delete_product', 'qgpe_delete_product_callback');
function qgpe_delete_product_callback() {
    check_ajax_referer('qgpe_delete_nonce', 'nonce');
    $i18n = qgpe_get_i18n_strings();

    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error($i18n['msg_access_denied']);
    }

    $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
    $product    = $product_id ? wc_get_product($product_id) : false;

    if (!$product) {
        wp_send_json_error($i18n['msg_product_not_found']);
    }

    $prev_status  = (string) $product->get_status();
    $prod_name    = (string) $product->get_name();
    $prod_sku     = (string) $product->get_sku();
    $force_delete = ($prev_status === 'trash');

    if (function_exists('qgpe_is_internal_log_guard_active')) {
        qgpe_is_internal_log_guard_active(true);
    }
    $deleted = $product->delete($force_delete);
    if (function_exists('qgpe_is_internal_log_guard_active')) {
        qgpe_is_internal_log_guard_active(false);
    }

    if ($deleted) {
        if (function_exists('qgpe_log_change')) {
            if ($force_delete) {
                $old_info = 'trash' . ($prod_sku !== '' ? ' | SKU: ' . $prod_sku : '');
                qgpe_log_change($product_id, $prod_name, 'product_deleted', $old_info, 'permanently_deleted', '', '', true);
            } else {
                qgpe_log_change($product_id, $prod_name, 'product_trashed', $prev_status, 'trash', '', '', true);
            }
        }
        wp_send_json_success($force_delete ? $i18n['msg_permanently_deleted'] : $i18n['msg_moved_to_trash']);
    }

    wp_send_json_error($i18n['msg_delete_error']);
}

/**
 * Two-stage bulk deletion (Trash -> Permanent Delete).
 */
add_action('wp_ajax_qgpe_bulk_delete_products', 'qgpe_bulk_delete_products_callback');
function qgpe_bulk_delete_products_callback() {
    check_ajax_referer('qgpe_delete_nonce', 'nonce');
    $i18n = qgpe_get_i18n_strings();

    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error($i18n['msg_access_denied']);
    }

    $product_ids = isset($_POST['product_ids']) && is_array($_POST['product_ids']) ? array_map('absint', $_POST['product_ids']) : array();
    if (empty($product_ids)) {
        wp_send_json_error($i18n['msg_invalid_input']);
    }

    $batch_trash_id  = function_exists('qgpe_generate_batch_id') ? qgpe_generate_batch_id('bulk_trash') : '';
    $batch_delete_id = function_exists('qgpe_generate_batch_id') ? qgpe_generate_batch_id('bulk_delete') : '';
    $deleted_count   = 0;

    if (function_exists('qgpe_is_internal_log_guard_active')) {
        qgpe_is_internal_log_guard_active(true);
    }

    foreach ($product_ids as $p_id) {
        $product = wc_get_product($p_id);
        if ($product) {
            $prev_status  = (string) $product->get_status();
            $prod_name    = (string) $product->get_name();
            $prod_sku     = (string) $product->get_sku();
            $force_delete = ($prev_status === 'trash');

            if ($product->delete($force_delete)) {
                $deleted_count++;
                if (function_exists('qgpe_log_change')) {
                    if ($force_delete) {
                        $old_info = 'trash' . ($prod_sku !== '' ? ' | SKU: ' . $prod_sku : '');
                        qgpe_log_change($p_id, $prod_name, 'product_deleted', $old_info, 'permanently_deleted', $batch_delete_id, 'Bulk Permanent Delete', true);
                    } else {
                        qgpe_log_change($p_id, $prod_name, 'product_trashed', $prev_status, 'trash', $batch_trash_id, 'Bulk Move to Trash', true);
                    }
                }
            }
        }
    }

    if (function_exists('qgpe_is_internal_log_guard_active')) {
        qgpe_is_internal_log_guard_active(false);
    }

    wp_send_json_success(sprintf($i18n['msg_products_processed'], $deleted_count));
}

/**
 * Restore products from Trash.
 */
add_action('wp_ajax_qgpe_restore_product', 'qgpe_restore_product_callback');
function qgpe_restore_product_callback() {
    check_ajax_referer('qgpe_delete_nonce', 'nonce');
    $i18n = qgpe_get_i18n_strings();

    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error($i18n['msg_access_denied']);
    }

    $product_ids = isset($_POST['product_ids']) && is_array($_POST['product_ids']) ? array_map('absint', $_POST['product_ids']) : array();
    if (empty($product_ids)) {
        wp_send_json_error($i18n['msg_invalid_input']);
    }

    $is_bulk  = count($product_ids) > 1;
    $batch_id = ($is_bulk && function_exists('qgpe_generate_batch_id')) ? qgpe_generate_batch_id('bulk_restore') : '';
    $restored = 0;

    if (function_exists('qgpe_is_internal_log_guard_active')) {
        qgpe_is_internal_log_guard_active(true);
    }

    foreach ($product_ids as $p_id) {
        $product = wc_get_product($p_id);
        if ($product && $product->get_status() === 'trash') {
            $prod_name = (string) $product->get_name();
            wp_untrash_post($p_id);
            $new_status = (string) get_post_status($p_id);
            $restored++;

            if (function_exists('qgpe_log_change')) {
                qgpe_log_change(
                    $p_id,
                    $prod_name,
                    'product_restored',
                    'trash',
                    $new_status !== '' ? $new_status : 'draft',
                    $batch_id,
                    $is_bulk ? 'Bulk Restore' : '',
                    true
                );
            }
        }
    }

    if (function_exists('qgpe_is_internal_log_guard_active')) {
        qgpe_is_internal_log_guard_active(false);
    }

    wp_send_json_success(sprintf($i18n['msg_products_restored'], $restored));
}
