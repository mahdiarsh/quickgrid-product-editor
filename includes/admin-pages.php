<?php
/**
 * Admin Pages, Settings & Quick Variation Editor AJAX Handlers
 *
 * @package QuickGrid_Product_Editor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Render the main Quick Product Editor admin page.
 */
function qgpe_render_admin_page() {
    if (!current_user_can('manage_woocommerce')) {
        wp_die(esc_html__('You do not have permission to access this page.', 'quickgrid-product-editor'));
    }

    global $wpdb;
    $i18n          = qgpe_get_i18n_strings();
    $currency_unit = qgpe_get_active_currency_symbol();
    $is_rtl        = qgpe_is_plugin_rtl();
    $dir_attr      = $is_rtl ? 'rtl' : 'ltr';
    $rtl_class     = $is_rtl ? ' qpe-rtl' : ' qpe-ltr';

    $paged        = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
    $search_query = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
    $category_id  = isset($_GET['product_cat']) ? sanitize_text_field(wp_unslash($_GET['product_cat'])) : '';
    $stock_status = isset($_GET['stock_status']) ? sanitize_text_field(wp_unslash($_GET['stock_status'])) : '';
    $brand_filter = isset($_GET['brand_filter']) ? sanitize_text_field(wp_unslash($_GET['brand_filter'])) : '';
    $product_type   = isset($_GET['product_type']) ? sanitize_text_field(wp_unslash($_GET['product_type'])) : '';
    $post_status    = isset($_GET['post_status']) ? sanitize_text_field(wp_unslash($_GET['post_status'])) : 'all';
    $missing_filter = isset($_GET['missing_filter']) ? sanitize_key(wp_unslash($_GET['missing_filter'])) : '';
    $min_price      = isset($_GET['min_price']) ? sanitize_text_field(wp_unslash($_GET['min_price'])) : '';
    $max_price      = isset($_GET['max_price']) ? sanitize_text_field(wp_unslash($_GET['max_price'])) : '';

    $allowed_per_page = (array) apply_filters('qgpe_allowed_per_page', array(10, 20, 50, 100, 200, 500, 1000, -1));
    $raw_per_page     = isset($_GET['per_page']) ? sanitize_text_field(wp_unslash($_GET['per_page'])) : '20';
    $per_page         = ($raw_per_page === 'all' || intval($raw_per_page) === -1) ? -1 : intval($raw_per_page);
    if (!in_array($per_page, $allowed_per_page, true)) {
        $per_page = 20;
    }

    $status_counts = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT post_status, COUNT(*) as count FROM {$wpdb->posts} WHERE post_type = %s GROUP BY post_status",
            'product'
        ),
        OBJECT_K
    );

    $num_publish     = isset($status_counts['publish']) ? absint($status_counts['publish']->count) : 0;
    $num_draft       = isset($status_counts['draft']) ? absint($status_counts['draft']->count) : 0;
    $num_private     = isset($status_counts['private']) ? absint($status_counts['private']->count) : 0;
    $num_trash       = isset($status_counts['trash']) ? absint($status_counts['trash']->count) : 0;
    $num_total_valid = $num_publish + $num_draft + $num_private;

    $brand_tax = function_exists('qgpe_get_brand_taxonomy') ? qgpe_get_brand_taxonomy() : '';

    $args = qgpe_build_product_query_args(array(
        's'              => $search_query,
        'product_cat'    => $category_id,
        'stock_status'   => $stock_status,
        'brand_filter'   => $brand_filter,
        'product_type'   => $product_type,
        'post_status'    => $post_status,
        'missing_filter' => $missing_filter,
        'min_price'      => $min_price,
        'max_price'      => $max_price,
        'paged'          => $paged,
        'per_page'       => $per_page,
        'return'         => 'objects',
    ));

    $results  = wc_get_products($args);
    $products = $results->products;
    $total    = (int) $results->total;
    $pages    = (int) $results->max_num_pages;

    $brands = ($brand_tax !== '') ? get_terms(array('taxonomy' => $brand_tax, 'hide_empty' => false)) : array();
    if (is_wp_error($brands)) {
        $brands = array();
    }
    $shipping_classes = (function_exists('WC') && WC()->shipping) ? WC()->shipping->get_shipping_classes() : array();
    $is_pro_active    = function_exists('qgpe_is_pro_active') && qgpe_is_pro_active();
    ?>

    <div class="wrap qpe-container<?php echo esc_attr($rtl_class); ?>" dir="<?php echo esc_attr($dir_attr); ?>">
        <div class="qpe-header-bar">
            <h1 class="wp-heading-inline" style="margin: 0;"><?php echo esc_html($i18n['page_title']); ?></h1>
            <div class="qpe-top-actions-bar">
                <?php do_action('qgpe_top_actions_bar_extra', $i18n); ?>
                <?php if (!$is_pro_active) : ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=quickgrid-pro')); ?>" class="button button-secondary qpe-btn-custom" style="border-color: #d97706 !important; color: #b45309 !important; background: #fffbeb !important; font-weight: 700;">
                        &#11088; <?php echo esc_html(!empty($i18n['btn_go_pro']) ? $i18n['btn_go_pro'] : 'Go Pro'); ?>
                    </a>
                <?php endif; ?>
                <div class="qpe-column-toggle-wrap qpe-tools-toggle-wrap">
                    <button type="button" class="button button-secondary qpe-btn-custom" id="qpe-toggle-tools-btn">
                        <span class="dashicons dashicons-admin-tools"></span>
                        <span><?php echo esc_html(!empty($i18n['tools_settings']) ? $i18n['tools_settings'] : 'Tools'); ?></span>
                    </button>
                    <div id="qpe-tools-dropdown" class="qpe-cols-dropdown" style="display: none;">
                        <label><input type="checkbox" class="qpe-tool-toggler" data-tool="tab-price" checked /> <?php echo esc_html(!empty($i18n['bulk_tab_price']) ? $i18n['bulk_tab_price'] : $i18n['bulk_price_title']); ?></label>
                        <label><input type="checkbox" class="qpe-tool-toggler" data-tool="btn-barcode" /> <?php echo esc_html(!empty($i18n['btn_barcode_sku_labels']) ? $i18n['btn_barcode_sku_labels'] : 'Auto Barcode / SKU / Labels'); ?></label>
                        <?php do_action('qgpe_tools_dropdown_items', $i18n); ?>
                        <label><input type="checkbox" class="qpe-tool-toggler" data-tool="section-filters" checked /> <?php echo esc_html(!empty($i18n['tool_section_filters']) ? $i18n['tool_section_filters'] : 'Filters & Search Bar'); ?></label>
                    </div>
                </div>
                <div class="qpe-column-toggle-wrap">
                    <button type="button" class="button button-secondary qpe-btn-custom" id="qpe-toggle-cols-btn">
                        <span class="dashicons dashicons-admin-generic"></span>
                        <span><?php echo esc_html($i18n['column_settings']); ?></span>
                    </button>
                    <div id="qpe-cols-dropdown" class="qpe-cols-dropdown" style="display: none;">
                        <label><input type="checkbox" class="qpe-col-toggler" data-target="col-sku" /> <?php echo esc_html($i18n['col_sku']); ?></label>
                        <label><input type="checkbox" class="qpe-col-toggler" data-target="col-gtin" /> <?php echo esc_html(!empty($i18n['col_gtin']) ? $i18n['col_gtin'] : 'Barcode (GTIN)'); ?></label>
                        <label><input type="checkbox" class="qpe-col-toggler" data-target="col-qr" checked /> <?php echo esc_html(!empty($i18n['col_qr']) ? $i18n['col_qr'] : 'QR Code'); ?></label>
                        <label><input type="checkbox" class="qpe-col-toggler" data-target="col-status" /> <?php echo esc_html($i18n['col_status']); ?></label>
                        <label><input type="checkbox" class="qpe-col-toggler" data-target="col-password" /> <?php echo esc_html($i18n['col_password']); ?></label>
                        <label><input type="checkbox" class="qpe-col-toggler" data-target="col-brand" /> <?php echo esc_html($i18n['col_brand']); ?></label>
                        <label><input type="checkbox" class="qpe-col-toggler" data-target="col-regular-price" checked /> <?php echo esc_html($i18n['col_regprice']); ?></label>
                        <label><input type="checkbox" class="qpe-col-toggler" data-target="col-sale-price" checked /> <?php echo esc_html($i18n['col_saleprice']); ?></label>
                        <label><input type="checkbox" class="qpe-col-toggler" data-target="col-stock" checked /> <?php echo esc_html($i18n['col_stock']); ?></label>
                        <label><input type="checkbox" class="qpe-col-toggler" data-target="col-stock-status" checked /> <?php echo esc_html($i18n['col_stock_status']); ?></label>
                        <label><input type="checkbox" class="qpe-col-toggler" data-target="col-manage-stock" checked /> <?php echo esc_html($i18n['col_managestock']); ?></label>
                        <label><input type="checkbox" class="qpe-col-toggler" data-target="col-weight" /> <?php echo esc_html($i18n['col_weight']); ?></label>
                        <label><input type="checkbox" class="qpe-col-toggler" data-target="col-dimensions" /> <?php echo esc_html($i18n['col_dimensions']); ?></label>
                        <label><input type="checkbox" class="qpe-col-toggler" data-target="col-shipping-class" /> <?php echo esc_html($i18n['col_shipping_class']); ?></label>
                        <label><input type="checkbox" class="qpe-col-toggler" data-target="col-visibility" /> <?php echo esc_html($i18n['col_visibility']); ?></label>
                        <label><input type="checkbox" class="qpe-col-toggler" data-target="col-reviews" /> <?php echo esc_html($i18n['col_reviews']); ?></label>
                        <label><input type="checkbox" class="qpe-col-toggler" data-target="col-date" /> <?php echo esc_html($i18n['col_date']); ?></label>
                        <label><input type="checkbox" class="qpe-col-toggler" data-target="col-categories" /> <?php echo esc_html($i18n['col_cat']); ?></label>
                        <label><input type="checkbox" class="qpe-col-toggler" data-target="col-tags" /> <?php echo esc_html($i18n['col_tag']); ?></label>
                        <?php do_action('qgpe_table_col_togglers', $i18n); ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="qpe-bulk-card qpe-bulk-suite">
            <div class="qpe-bulk-header-row">
                <?php if (has_action('qgpe_bulk_header_tabs')) : ?>
                    <?php do_action('qgpe_bulk_header_tabs', $i18n); ?>
                <?php else : ?>
                    <strong class="qpe-bulk-single-title"><?php echo esc_html(!empty($i18n['bulk_tab_price']) ? $i18n['bulk_tab_price'] : $i18n['bulk_price_title']); ?></strong>
                <?php endif; ?>

                <div class="qpe-bulk-scope-bar">
                    <label class="qpe-scope-pill">
                        <input type="radio" name="qgpe_bulk_scope" value="selected" checked />
                        <span><?php echo esc_html(!empty($i18n['bulk_scope_selected']) ? $i18n['bulk_scope_selected'] : 'Selected rows'); ?></span>
                    </label>
                    <?php do_action('qgpe_bulk_scope_controls', $total, $i18n); ?>
                </div>
            </div>

            <!-- BULK PRICE & DISCOUNT -->
            <div class="qpe-bulk-tab-panel" id="qpe-bulk-panel-price">
                <div class="qpe-bulk-box">
                    <select id="qpe-bulk-action-type">
                        <option value="increase"><?php echo esc_html($i18n['bulk_increase']); ?></option>
                        <option value="decrease"><?php echo esc_html($i18n['bulk_decrease']); ?></option>
                        <option value="set_fixed"><?php echo esc_html(!empty($i18n['bulk_set_fixed']) ? $i18n['bulk_set_fixed'] : 'Set Fixed Price'); ?></option>
                        <option value="clear_regular"><?php echo esc_html(!empty($i18n['bulk_clear_regular']) ? $i18n['bulk_clear_regular'] : 'Remove Regular Price'); ?></option>
                        <option value="clear_sale"><?php echo esc_html(!empty($i18n['bulk_clear_sale']) ? $i18n['bulk_clear_sale'] : 'Remove Sale Price'); ?></option>
                        <?php do_action('qgpe_bulk_price_extra_actions', $i18n); ?>
                    </select>

                    <?php $currency_text = function_exists('qgpe_get_active_currency_text') ? qgpe_get_active_currency_text() : trim(wp_strip_all_tags(html_entity_decode($currency_unit, ENT_QUOTES, 'UTF-8'))); ?>
                    <select id="qpe-bulk-calc-type">
                        <option value="flat" selected><?php echo esc_html($currency_text !== '' ? ($i18n['bulk_flat'] . ' (' . $currency_text . ')') : $i18n['bulk_flat']); ?></option>
                        <option value="percentage"><?php echo esc_html($i18n['bulk_percentage']); ?></option>
                    </select>

                    <select id="qpe-bulk-target-price">
                        <option value="regular"><?php echo esc_html($i18n['bulk_target_reg']); ?></option>
                        <option value="sale"><?php echo esc_html($i18n['bulk_target_sale']); ?></option>
                        <option value="both"><?php echo esc_html($i18n['bulk_target_both']); ?></option>
                        <?php do_action('qgpe_bulk_price_extra_targets', $i18n); ?>
                    </select>

                    <input type="text" id="qpe-bulk-value" class="qpe-formatted-price qpe-bulk-val-input" placeholder="<?php echo esc_attr($i18n['bulk_placeholder']); ?>" />
                    <input type="text" id="qpe-bulk-sale-value" class="qpe-formatted-price qpe-bulk-val-input" style="display: none;" placeholder="<?php echo esc_attr(!empty($i18n['bulk_set_fixed_sale_ph']) ? $i18n['bulk_set_fixed_sale_ph'] : 'Sale price (optional)'); ?>" />
                    <?php do_action('qgpe_bulk_price_extra_controls', $i18n); ?>

                    <button type="button" id="qpe-apply-bulk-price" class="button button-primary qpe-btn-custom"><?php echo esc_html($i18n['apply_bulk']); ?></button>
                </div>
            </div>

            <?php do_action('qgpe_bulk_extra_panels', $i18n); ?>

            <div id="qpe-bulk-progress-wrap" style="display: none; margin-top: 10px;">
                <div style="background: #e2e8f0; border-radius: 99px; height: 8px; overflow: hidden;">
                    <div id="qpe-bulk-progress-bar" style="width: 0%; height: 100%; background: linear-gradient(90deg, #2563eb, #10b981); transition: width 0.25s ease;"></div>
                </div>
                <span id="qpe-bulk-progress-text" style="font-size: 11px; color: #475569; margin-top: 4px; display: inline-block;"></span>
            </div>
        </div>

        <div class="qpe-table-wrapper">
            <form method="get" id="qpe-filter-form" class="qpe-table-filter-bar" style="flex-direction: column; align-items: stretch; gap: 10px;">
                <input type="hidden" name="page" value="quickgrid-main" />
                <input type="hidden" name="post_status" id="qpe-post-status-field" value="<?php echo esc_attr($post_status); ?>" />

                <div class="qpe-toolbar-top-row">
                    <div class="qpe-toolbar-primary-btns">
                        <button type="button" class="button button-primary qpe-btn-custom qpe-open-modal" data-id="0" style="background: #2271b1 !important; color: #fff !important; font-weight: bold;"><?php echo esc_html($i18n['add_new_product']); ?></button>
                        <button type="button" class="button button-secondary qpe-btn-custom" id="qpe-open-barcode-modal-btn" style="display: none;">
                            <span class="dashicons dashicons-media-code"></span>
                            <span><?php echo esc_html(!empty($i18n['btn_barcode_sku_labels']) ? $i18n['btn_barcode_sku_labels'] : 'Auto Barcode / SKU / Labels'); ?></span>
                        </button>
                        <?php do_action('qgpe_toolbar_primary_btns_extra', $i18n); ?>
                    </div>
                    <div class="qpe-toolbar-history-btns">
                        <button type="button" class="button button-secondary qpe-btn-custom" id="qpe-undo-btn" disabled title="<?php echo esc_attr($i18n['btn_undo']); ?> (Ctrl+Z)">&#8630; <?php echo esc_html($i18n['btn_undo']); ?></button>
                        <button type="button" class="button button-secondary qpe-btn-custom" id="qpe-redo-btn" disabled title="<?php echo esc_attr($i18n['btn_redo']); ?> (Ctrl+Y)">&#8631; <?php echo esc_html($i18n['btn_redo']); ?></button>
                    </div>
                </div>

                <div class="qpe-toolbar-filters-row">
                    <div class="qpe-filter-right-group">
                        <input type="text" id="qpe-table-quick-filter" value="<?php echo esc_attr($search_query); ?>" placeholder="<?php echo esc_attr($i18n['quick_filter']); ?>" />

                        <?php if (!empty($brands)) : ?>
                            <select name="brand_filter">
                                <option value=""><?php echo esc_html($i18n['all_brands']); ?></option>
                                <?php foreach ($brands as $b) : ?>
                                    <option value="<?php echo absint($b->term_id); ?>" <?php selected($brand_filter, $b->term_id); ?>><?php echo esc_html($b->name); ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>

                        <?php
                        wp_dropdown_categories(array(
                            'show_option_all' => $i18n['all_cats'],
                            'taxonomy'        => 'product_cat',
                            'name'            => 'product_cat',
                            'selected'        => $category_id,
                            'value_field'     => 'term_id',
                            'hierarchical'    => true,
                            'class'           => 'postform',
                        ));
                        ?>

                        <select name="stock_status">
                            <option value=""><?php echo esc_html($i18n['all_stock_status']); ?></option>
                            <option value="instock" <?php selected($stock_status, 'instock'); ?>><?php echo esc_html($i18n['instock']); ?></option>
                            <option value="outofstock" <?php selected($stock_status, 'outofstock'); ?>><?php echo esc_html($i18n['outofstock']); ?></option>
                            <option value="onbackorder" <?php selected($stock_status, 'onbackorder'); ?>><?php echo esc_html($i18n['onbackorder']); ?></option>
                        </select>

                        <select name="product_type">
                            <option value=""><?php echo esc_html(!empty($i18n['all_product_types']) ? $i18n['all_product_types'] : 'All Types'); ?></option>
                            <option value="simple" <?php selected($product_type, 'simple'); ?>><?php echo esc_html($i18n['type_simple']); ?></option>
                            <option value="variable" <?php selected($product_type, 'variable'); ?>><?php echo esc_html($i18n['type_variable']); ?></option>
                        </select>

                        <?php
                        $adv_active_count = ($missing_filter !== '' ? 1 : 0) + ($min_price !== '' ? 1 : 0) + ($max_price !== '' ? 1 : 0);
                        $adv_label        = !empty($i18n['v3_adv_filters']) ? $i18n['v3_adv_filters'] : __('More Filters', 'quickgrid-product-editor');
                        ?>
                        <button type="button" id="qgpe-adv-filters-toggle" class="button button-secondary qpe-btn-custom<?php echo $adv_active_count > 0 ? ' is-open' : ''; ?>">
                            <span><?php echo esc_html($adv_label); ?></span>
                            <?php if ($adv_active_count > 0) : ?>
                                <span class="qgpe-filter-badge"><?php echo absint($adv_active_count); ?></span>
                            <?php endif; ?>
                            <span style="font-size:10px; opacity:0.7;">▾</span>
                        </button>

                        <a href="<?php echo esc_url(admin_url('admin.php?page=quickgrid-main')); ?>" class="button button-secondary qpe-btn-custom qpe-clean-filters-btn"><?php echo esc_html($i18n['clean_filters']); ?></a>
                    </div>

                    <div class="qpe-filter-left-group">
                        <select name="per_page">
                            <?php foreach ($allowed_per_page as $option) : ?>
                                <option value="<?php echo intval($option); ?>" <?php selected($per_page, $option); ?>>
                                    <?php
                                    if ($option === -1) {
                                        echo esc_html(!empty($i18n['per_page_all']) ? $i18n['per_page_all'] : 'Show All');
                                    } else {
                                        echo esc_html(sprintf($i18n['per_page_show'], $option));
                                    }
                                    ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Collapsible Advanced Filters Row (v3.0 — keeps primary toolbar clean & spacious) -->
                <div id="qgpe-adv-filters-drawer" class="qgpe-adv-filters-drawer" style="<?php echo $adv_active_count > 0 ? '' : 'display:none;'; ?>">
                    <select name="missing_filter" class="qgpe-missing-filter-sel">
                        <option value=""><?php echo esc_html(!empty($i18n['v3_quality_all']) ? $i18n['v3_quality_all'] : __('All Data Quality', 'quickgrid-product-editor')); ?></option>
                        <option value="no_sku" <?php selected($missing_filter, 'no_sku'); ?>><?php echo esc_html(!empty($i18n['v3_no_sku']) ? $i18n['v3_no_sku'] : __('Missing SKU', 'quickgrid-product-editor')); ?></option>
                        <option value="no_image" <?php selected($missing_filter, 'no_image'); ?>><?php echo esc_html(!empty($i18n['v3_no_image']) ? $i18n['v3_no_image'] : __('Missing Image', 'quickgrid-product-editor')); ?></option>
                        <option value="no_sale" <?php selected($missing_filter, 'no_sale'); ?>><?php echo esc_html(!empty($i18n['v3_no_sale']) ? $i18n['v3_no_sale'] : __('No Sale Price', 'quickgrid-product-editor')); ?></option>
                        <option value="on_sale" <?php selected($missing_filter, 'on_sale'); ?>><?php echo esc_html(!empty($i18n['v3_on_sale']) ? $i18n['v3_on_sale'] : __('On Sale Only', 'quickgrid-product-editor')); ?></option>
                        <option value="no_desc" <?php selected($missing_filter, 'no_desc'); ?>><?php echo esc_html(!empty($i18n['v3_no_desc']) ? $i18n['v3_no_desc'] : __('Missing Description', 'quickgrid-product-editor')); ?></option>
                        <option value="zero_price" <?php selected($missing_filter, 'zero_price'); ?>><?php echo esc_html(!empty($i18n['v3_zero_price']) ? $i18n['v3_zero_price'] : __('Zero / Empty Price', 'quickgrid-product-editor')); ?></option>
                        <option value="low_stock" <?php selected($missing_filter, 'low_stock'); ?>><?php echo esc_html(!empty($i18n['v3_low_stock']) ? $i18n['v3_low_stock'] : __('Low Stock (≤ 5)', 'quickgrid-product-editor')); ?></option>
                    </select>

                    <div class="qgpe-price-range-group">
                        <input type="text" name="min_price" id="qgpe-filter-min-price" class="qgpe-price-range-input" value="<?php echo esc_attr($min_price); ?>" placeholder="<?php echo esc_attr(!empty($i18n['v3_min_price']) ? $i18n['v3_min_price'] : __('Min Price', 'quickgrid-product-editor')); ?>" />
                        <span style="color:#94a3b8; font-weight:700;">—</span>
                        <input type="text" name="max_price" id="qgpe-filter-max-price" class="qgpe-price-range-input" value="<?php echo esc_attr($max_price); ?>" placeholder="<?php echo esc_attr(!empty($i18n['v3_max_price']) ? $i18n['v3_max_price'] : __('Max Price', 'quickgrid-product-editor')); ?>" />
                    </div>
                </div>

                <!-- Instant AJAX Status Filter Tabs -->
                <div style="border-top: 1px solid #e2e8f0; padding-top: 8px; margin-top: 2px;">
                    <ul class="subsubsub qpe-subsubsub" style="margin: 0;">
                        <li class="all">
                            <a href="#all" data-status="all" class="qpe-status-tab-btn <?php echo ($post_status === 'all') ? 'current' : ''; ?>">
                                <?php echo esc_html($i18n['tab_all']); ?> <span class="count">(<?php echo absint($num_total_valid); ?>)</span>
                            </a> |
                        </li>
                        <li class="publish">
                            <a href="#publish" data-status="publish" class="qpe-status-tab-btn <?php echo ($post_status === 'publish') ? 'current' : ''; ?>">
                                <?php echo esc_html($i18n['status_publish']); ?> <span class="count">(<?php echo absint($num_publish); ?>)</span>
                            </a> |
                        </li>
                        <li class="draft">
                            <a href="#draft" data-status="draft" class="qpe-status-tab-btn <?php echo ($post_status === 'draft') ? 'current' : ''; ?>">
                                <?php echo esc_html($i18n['status_draft']); ?> <span class="count">(<?php echo absint($num_draft); ?>)</span>
                            </a> |
                        </li>
                        <li class="private">
                            <a href="#private" data-status="private" class="qpe-status-tab-btn <?php echo ($post_status === 'private') ? 'current' : ''; ?>">
                                <?php echo esc_html($i18n['status_private']); ?> <span class="count">(<?php echo absint($num_private); ?>)</span>
                            </a> |
                        </li>
                        <li class="trash">
                            <a href="#trash" data-status="trash" class="qpe-status-tab-btn <?php echo ($post_status === 'trash') ? 'current' : ''; ?>">
                                <?php echo esc_html($i18n['status_trash']); ?> <span class="count">(<?php echo absint($num_trash); ?>)</span>
                            </a>
                        </li>
                    </ul>
                </div>
            </form>

            <div class="qpe-table-scroll">
            <table class="wp-list-table widefat striped qpe-table" id="qpe-sortable-table">
                <thead>
                    <tr id="qpe-table-header-row">
                        <th class="no-sort col-check" style="width: 26px; text-align: center;"><input type="checkbox" id="qpe-select-all" /></th>
                        <th data-col="id" class="col-id" style="width: 52px; text-align: center;"><?php echo esc_html($i18n['col_id']); ?></th>
                        <th data-col="img" class="col-img" style="width: 44px; text-align: center;"><?php echo esc_html($i18n['col_img']); ?></th>
                        <th data-col="title" class="col-title"><?php echo esc_html($i18n['col_title']); ?></th>
                        <th data-col="sku" class="col-sku" style="display: none;"><?php echo esc_html($i18n['col_sku']); ?></th>
                        <th data-col="gtin" class="col-gtin" style="display: none;"><?php echo esc_html(!empty($i18n['col_gtin']) ? $i18n['col_gtin'] : 'Barcode (GTIN)'); ?></th>
                        <th data-col="qr" class="col-qr" style="text-align: center;"><?php echo esc_html(!empty($i18n['col_qr']) ? $i18n['col_qr'] : 'QR Code'); ?></th>
                        <th data-col="status" class="col-status" style="display: none;"><?php echo esc_html($i18n['col_status']); ?></th>
                        <th data-col="password" class="col-password" style="display: none;"><?php echo esc_html($i18n['col_password']); ?></th>
                        <th data-col="brand" class="col-brand" style="display: none;"><?php echo esc_html($i18n['col_brand']); ?></th>
                        <th data-col="regprice" class="col-regular-price"><?php echo esc_html($i18n['col_regprice']); ?> (<?php echo wp_kses_post($currency_unit); ?>)</th>
                        <th data-col="saleprice" class="col-sale-price"><?php echo esc_html($i18n['col_saleprice']); ?> (<?php echo wp_kses_post($currency_unit); ?>)</th>
                        <th data-col="stock" class="col-stock" style="text-align: center;"><?php echo esc_html($i18n['col_stock']); ?></th>
                        <th data-col="stockstatus" class="col-stock-status"><?php echo esc_html($i18n['col_stock_status']); ?></th>
                        <th data-col="managestock" class="col-manage-stock" style="text-align: center;" title="<?php echo esc_attr($i18n['manage_stock_tip']); ?>"><?php echo esc_html($i18n['col_managestock']); ?></th>
                        <th data-col="weight" class="col-weight" style="width: 78px; display: none;"><?php echo esc_html($i18n['col_weight']); ?></th>
                        <th data-col="dimensions" class="col-dimensions" style="width: 128px; display: none;"><?php echo esc_html($i18n['col_dimensions']); ?></th>
                        <th data-col="shippingclass" class="col-shipping-class" style="width: 115px; display: none;"><?php echo esc_html($i18n['col_shipping_class']); ?></th>
                        <th data-col="visibility" class="col-visibility" style="width: 115px; display: none;"><?php echo esc_html($i18n['col_visibility']); ?></th>
                        <th data-col="reviews" class="col-reviews" style="width: 76px; display: none;"><?php echo esc_html($i18n['col_reviews']); ?></th>
                        <th data-col="date" class="col-date" style="width: 160px; min-width: 160px; display: none;"><?php echo esc_html($i18n['col_date']); ?></th>
                        <th data-col="cat" class="col-categories" style="width: 125px; display: none;"><?php echo esc_html($i18n['col_cat']); ?></th>
                        <th data-col="tag" class="col-tags" style="width: 115px; display: none;"><?php echo esc_html($i18n['col_tag']); ?></th>
                        <?php do_action('qgpe_table_header_cols', $i18n); ?>
                        <th class="no-sort col-actions" style="width: 136px; text-align: center;"><?php echo esc_html($i18n['col_actions']); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php qgpe_render_product_table_rows($products, $brands, $shipping_classes, $i18n); ?>
                </tbody>
            </table>
            </div>
        </div>

        <div class="qpe-table-footer-bar" style="margin-top: 15px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
            <div id="qpe-dynamic-buttons-wrapper" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                <button type="button" class="button button-primary qpe-btn-custom" id="qpe-save-all-table-btn" style="background: #10b981 !important; border-color: #10b981 !important; color: #fff !important; font-weight: bold; <?php echo ($post_status === 'trash') ? 'display:none;' : ''; ?>">
                    <?php echo esc_html($i18n['save_all_changes']); ?>
                </button>
                <button type="button" class="button button-primary qpe-btn-custom" id="qpe-bulk-restore-btn" style="background: #16a34a !important; border-color: #16a34a !important; color: #ffffff !important; font-weight: bold; <?php echo ($post_status === 'trash') ? '' : 'display:none;'; ?>">
                    <?php echo esc_html($i18n['bulk_restore_btn']); ?>
                </button>
                <button type="button" class="button button-primary qpe-btn-custom" id="qpe-bulk-delete-btn" style="background: #ef4444 !important; border-color: #ef4444 !important; color: #ffffff !important; font-weight: bold;">
                    <?php echo ($post_status === 'trash') ? esc_html($i18n['perm_delete_btn']) : esc_html($i18n['bulk_delete_btn']); ?>
                </button>
            </div>

            <div id="qpe-pagination-container">
                <?php if ($pages > 1) : ?>
                    <div class="qpe-pagination">
                        <span class="qpe-pagination-info"><?php echo esc_html(sprintf($i18n['pagination_showing'], $total)); ?></span>
                        <div class="qpe-page-numbers-wrap">
                            <?php
                            echo wp_kses_post(paginate_links(array(
                                'base'      => add_query_arg('paged', '%#%'),
                                'format'    => '',
                                'prev_text' => $i18n['pagination_prev'],
                                'next_text' => $i18n['pagination_next'],
                                'total'     => $pages,
                                'current'   => $paged,
                            )));
                            ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Full-Screen Global Loading Overlay -->
    <div id="qpe-global-loading-overlay" class="qpe-modal-overlay" style="z-index: 999999;">
        <div style="background: #ffffff; padding: 30px 40px; border-radius: 12px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.2); text-align: center; display: flex; flex-direction: column; align-items: center; gap: 15px;">
            <div class="qpe-spinner-large"></div>
            <span style="font-size: 15px; font-weight: bold; color: #0f172a;"><?php echo esc_html($i18n['js_saving']); ?></span>
        </div>
    </div>

    <!-- Product Full Edit Modal -->
    <div class="qpe-modal-overlay<?php echo esc_attr($rtl_class); ?>" id="qpe-full-modal" dir="<?php echo esc_attr($dir_attr); ?>">
        <div class="qpe-modal-box">
            <div class="qpe-modal-header">
                <h2 id="qpe-modal-header-title"><?php echo esc_html($i18n['modal_edit_title']); ?></h2>
                <button type="button" class="qpe-full-modal-close qpe-modal-close" aria-label="<?php echo esc_attr($i18n['modal_close']); ?>">&times;</button>
            </div>
            <div class="qpe-modal-body" id="qpe-modal-body-content"></div>
            <div class="qpe-modal-footer">
                <button type="button" class="button button-secondary qpe-full-modal-close"><?php echo esc_html($i18n['modal_cancel']); ?></button>
                <button type="button" class="button button-primary qpe-btn-custom" id="qpe-save-modal-btn"><?php echo esc_html($i18n['modal_save_changes']); ?></button>
            </div>
        </div>
    </div>

    <!-- Quick Add Category Modal -->
    <div class="qpe-modal-overlay<?php echo esc_attr($rtl_class); ?>" id="qpe-quick-cat-modal" dir="<?php echo esc_attr($dir_attr); ?>" style="z-index: 999999;">
        <div class="qpe-modal-box qpe-modal-box-small">
            <div class="qpe-modal-header">
                <h2><?php echo esc_html($i18n['quick_cat_modal_title']); ?></h2>
                <button type="button" class="qpe-quick-cat-close qpe-modal-close" aria-label="<?php echo esc_attr($i18n['modal_close']); ?>">&times;</button>
            </div>
            <div class="qpe-modal-body" style="padding: 20px;">
                <div class="qpe-form-group" style="margin-bottom: 14px;">
                    <label style="font-weight: 600; margin-bottom: 4px; display: block;"><?php echo esc_html($i18n['quick_cat_name_lbl']); ?></label>
                    <input type="text" id="qpe-quick-cat-name" class="widefat" placeholder="<?php echo esc_attr($i18n['quick_cat_name_ph']); ?>" style="height: 36px !important;" />
                </div>
                <div class="qpe-form-group">
                    <label style="font-weight: 600; margin-bottom: 4px; display: block;"><?php echo esc_html($i18n['quick_cat_parent_lbl']); ?></label>
                    <?php
                    wp_dropdown_categories(array(
                        'show_option_none' => $i18n['quick_cat_none_parent'],
                        'taxonomy'         => 'product_cat',
                        'name'             => 'qgpe_quick_cat_parent',
                        'id'               => 'qpe-quick-cat-parent',
                        'value_field'      => 'term_id',
                        'hierarchical'     => true,
                        'hide_empty'       => false,
                        'class'            => 'widefat',
                    ));
                    ?>
                </div>
            </div>
            <div class="qpe-modal-footer">
                <button type="button" class="button button-secondary qpe-quick-cat-close"><?php echo esc_html($i18n['modal_cancel']); ?></button>
                <button type="button" class="button button-primary qpe-btn-custom" id="qpe-save-quick-cat-btn"><?php echo esc_html($i18n['quick_cat_submit_btn']); ?></button>
            </div>
        </div>
    </div>

    <!-- Quick Add Brand Modal -->
    <div class="qpe-modal-overlay<?php echo esc_attr($rtl_class); ?>" id="qpe-quick-brand-modal" dir="<?php echo esc_attr($dir_attr); ?>" style="z-index: 999999;">
        <div class="qpe-modal-box qpe-modal-box-small">
            <div class="qpe-modal-header">
                <h2><?php echo esc_html($i18n['quick_brand_modal_title']); ?></h2>
                <button type="button" class="qpe-quick-brand-close qpe-modal-close" aria-label="<?php echo esc_attr($i18n['modal_close']); ?>">&times;</button>
            </div>
            <div class="qpe-modal-body" style="padding: 20px;">
                <div class="qpe-form-group">
                    <label style="font-weight: 600; margin-bottom: 6px; display: block;"><?php echo esc_html($i18n['quick_brand_name_lbl']); ?></label>
                    <input type="text" id="qpe-quick-brand-name" class="widefat" placeholder="<?php echo esc_attr($i18n['quick_brand_name_ph']); ?>" style="height: 36px !important;" />
                </div>
            </div>
            <div class="qpe-modal-footer">
                <button type="button" class="button button-secondary qpe-quick-brand-close"><?php echo esc_html($i18n['modal_cancel']); ?></button>
                <button type="button" class="button button-primary qpe-btn-custom" id="qpe-save-quick-brand-btn"><?php echo esc_html($i18n['quick_brand_submit_btn']); ?></button>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="qpe-modal-overlay<?php echo esc_attr($rtl_class); ?>" id="qpe-delete-modal" dir="<?php echo esc_attr($dir_attr); ?>">
        <div class="qpe-modal-box qpe-modal-box-small">
            <div class="qpe-modal-header" style="background: #fef2f2;">
                <h2 style="color: #991b1b;"><?php echo esc_html($i18n['delete_modal_title']); ?></h2>
                <button type="button" class="qpe-delete-modal-close qpe-modal-close" aria-label="<?php echo esc_attr($i18n['modal_close']); ?>">&times;</button>
            </div>
            <div class="qpe-modal-body" style="text-align: center; padding: 20px;">
                <span class="dashicons dashicons-warning" style="font-size: 48px; width: 48px; height: 48px; color: #ef4444; margin-bottom: 10px;"></span>
                <p style="font-size: 14px; color: #334155; margin: 0;"><?php echo esc_html($i18n['delete_modal_desc']); ?></p>
                <strong id="qpe-delete-product-title" style="display: block; margin-top: 10px; color: #0f172a;"></strong>
                <input type="hidden" id="qpe-delete-product-id" value="0" />
            </div>
            <div class="qpe-modal-footer">
                <button type="button" class="button button-secondary qpe-delete-modal-close"><?php echo esc_html($i18n['modal_cancel']); ?></button>
                <button type="button" class="button button-primary" id="qpe-confirm-delete-btn" style="background: #ef4444 !important; border-color: #ef4444 !important; color: white !important;"><?php echo esc_html($i18n['delete_confirm_btn']); ?></button>
            </div>
        </div>
    </div>

    <!-- Quick Variable Price Modal Overlay -->
    <div id="qpe-quick-var-modal-overlay" class="<?php echo esc_attr(trim($rtl_class)); ?>" dir="<?php echo esc_attr($dir_attr); ?>" style="position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(15,23,42,0.6); backdrop-filter:blur(3px); z-index:150000; display:none; align-items:center; justify-content:center; padding:15px; box-sizing:border-box;">
        <div style="background:#ffffff; width:100%; max-width:780px; border-radius:12px; box-shadow:0 20px 25px -5px rgba(0,0,0,0.2); overflow:hidden; font-family:inherit; display:flex; flex-direction:column; max-height:85vh;">
            <div style="background:#1e293b; color:#ffffff; padding:14px 18px; display:flex; justify-content:space-between; align-items:center;">
                <span style="font-size:14px; font-weight:bold;">&#9889; <?php echo esc_html($i18n['quick_var_modal_title']); ?></span>
                <span id="qpe-qv-close-btn" style="cursor:pointer; font-size:20px; font-weight:bold; color:#94a3b8;">&times;</span>
            </div>
            <div id="qpe-qv-modal-body" style="padding:18px; overflow-y:auto;">
                <div style="text-align:center; padding:30px; color:#64748b;"><?php echo esc_html($i18n['modal_loading']); ?></div>
            </div>
            <div style="background:#f1f5f9; padding:12px 18px; display:flex; justify-content:space-between; align-items:center; border-top:1px solid #e2e8f0;">
                <button type="button" id="qpe-qv-cancel-btn" style="padding:6px 16px; background:#ffffff; border:1px solid #cbd5e1; border-radius:6px; cursor:pointer; font-weight:600; color:#475569;"><?php echo esc_html($i18n['modal_cancel']); ?></button>
                <button type="button" id="qpe-qv-save-btn" style="padding:6px 20px; background:#2563eb; color:#ffffff; border:none; border-radius:6px; cursor:pointer; font-weight:bold;"><?php echo esc_html($i18n['modal_save_changes']); ?></button>
            </div>
        </div>
    </div>
    <?php do_action('qgpe_main_page_after_modals', $i18n, $rtl_class, $dir_attr); ?>
    <?php
}

/* ==========================================================================
   QUICK VARIABLE PRICE & STOCK POPUP AJAX HANDLERS
   ========================================================================== */

/**
 * Build a readable variation attribute label.
 *
 * @param WC_Product_Variation $var Variation object.
 * @return string
 */
function qgpe_get_variation_label_text($var) {
    $v_attrs = $var->get_variation_attributes();
    $parts   = array();

    if (!empty($v_attrs) && is_array($v_attrs)) {
        foreach ($v_attrs as $taxonomy => $term_slug) {
            if ($term_slug === '' || $term_slug === null) {
                continue;
            }

            $clean_key = urldecode(str_replace(array('attribute_pa_', 'attribute_'), '', (string) $taxonomy));
            $val       = $term_slug;

            if (taxonomy_exists($taxonomy)) {
                $term = get_term_by('slug', $term_slug, $taxonomy);
                if ($term && !is_wp_error($term)) {
                    $val = $term->name;
                }
            } elseif (taxonomy_exists('pa_' . $clean_key)) {
                $term = get_term_by('slug', $term_slug, 'pa_' . $clean_key);
                if ($term && !is_wp_error($term)) {
                    $val = $term->name;
                }
            } else {
                $val = urldecode((string) $term_slug);
            }

            $key_label = ucfirst(str_replace('-', ' ', $clean_key));
            $parts[]   = $key_label . ': ' . ucfirst((string) $val);
        }
    }

    if (!empty($parts)) {
        return implode(' | ', $parts);
    }

    $formatted_name = $var->get_formatted_name();
    if (!empty($formatted_name)) {
        return wp_strip_all_tags($formatted_name);
    }

    return 'Variation #' . $var->get_id();
}

add_action('wp_ajax_qgpe_get_quick_var_prices', 'qgpe_get_quick_var_prices_callback');
function qgpe_get_quick_var_prices_callback() {
    check_ajax_referer('qgpe_modal_nonce', 'nonce');
    $i18n = qgpe_get_i18n_strings();

    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error($i18n['msg_access_denied']);
    }

    $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
    $product    = $product_id ? wc_get_product($product_id) : false;

    if (!$product || !is_a($product, 'WC_Product_Variable')) {
        wp_send_json_error($i18n['msg_var_product_not_found']);
    }

    $currency_unit = wp_strip_all_tags(html_entity_decode(qgpe_get_active_currency_symbol(), ENT_QUOTES, 'UTF-8'));
    $unit_suffix   = $currency_unit !== '' ? ' (' . $currency_unit . ')' : '';
    $children      = $product->get_children();

    if (empty($children)) {
        wp_send_json_success('<div style="text-align:center; padding:32px; color:#dc2626; font-weight:600; font-size:14px;">' . esc_html($i18n['msg_no_variations_found']) . '</div>');
    }

    $parent_img_id   = $product->get_image_id();
    $parent_img_url  = $parent_img_id ? wp_get_attachment_image_url($parent_img_id, 'thumbnail') : wc_placeholder_img_src();

    ob_start();
    ?>
    <div style="background:#f1f5f9; padding:10px 14px; border-radius:8px; margin-bottom:12px; display:flex; justify-content:space-between; align-items:center; gap:10px; border:1px solid #cbd5e1; flex-wrap:wrap;">
        <label style="font-size:12px; font-weight:600; color:#334155; display:flex; align-items:center; gap:6px; cursor:pointer;">
            <input type="checkbox" id="qpe-qv-master-stock-toggle" checked style="margin:0;" />
            <?php echo esc_html($i18n['var_master_stock_toggle']); ?>
        </label>
        <div style="display:flex; gap:6px;">
            <button type="button" class="button button-secondary" id="qpe-qv-set-instock-all" style="font-size:11px; height:28px; line-height:26px; border-radius:6px; font-weight:bold;"><?php echo esc_html($i18n['var_set_instock_all']); ?></button>
            <button type="button" class="button button-secondary" id="qpe-qv-set-outofstock-all" style="font-size:11px; height:28px; line-height:26px; border-radius:6px; font-weight:bold;"><?php echo esc_html($i18n['var_set_outofstock_all']); ?></button>
        </div>
    </div>

    <div style="display:flex; flex-direction:column; gap:10px; max-height:60vh; overflow-y:auto; padding:4px;">
        <?php foreach ($children as $child_id) :
            $var = wc_get_product($child_id);
            if (!$var) {
                continue;
            }

            $attr_label      = qgpe_get_variation_label_text($var);
            $stock_status    = $var->get_stock_status();
            $manage_stock    = (bool) $var->get_manage_stock();
            $var_img_id      = $var->get_image_id();
            $display_img_url = $var_img_id ? wp_get_attachment_image_url($var_img_id, 'thumbnail') : $parent_img_url;
            $stock_qty       = $manage_stock ? $var->get_stock_quantity() : '';
            ?>
            <div class="qpe-quick-var-item" data-var-id="<?php echo absint($child_id); ?>" style="background:#f8fafc; padding:12px 14px; border:1px solid #e2e8f0; border-radius:8px;">
                <div style="font-weight:700; color:#0f172a; font-size:13px; border-bottom:1px solid #cbd5e1; padding-bottom:6px; margin-bottom:10px;">
                    <?php echo esc_html($attr_label); ?>
                </div>
                <div style="display:flex; gap:14px; align-items:flex-end; flex-wrap:wrap;">
                    <div>
                        <label style="font-size:11px; font-weight:600; color:#475569; display:block; margin-bottom:4px; white-space:nowrap;"><?php echo esc_html($i18n['col_img']); ?></label>
                        <div class="qpe-img-box-wrap" style="width:34px; height:34px; border-radius:6px; position:relative;" title="<?php echo esc_attr($i18n['modal_change_img']); ?>">
                            <img class="qpe-var-img-preview" src="<?php echo esc_url($display_img_url); ?>" alt="" style="width:100%; height:100%; object-fit:cover; border-radius:6px; cursor:pointer; border:1px solid #cbd5e1;" />
                            <input type="hidden" class="qpe-qv-img-id" value="<?php echo absint($var_img_id); ?>" />
                            <button type="button" class="qpe-remove-img-cross qpe-remove-var-img-btn" title="<?php echo esc_attr($i18n['var_remove']); ?>" style="<?php echo !empty($var_img_id) ? 'display:block;' : 'display:none;'; ?>">&times;</button>
                        </div>
                    </div>
                    <div>
                        <label style="font-size:11px; font-weight:600; color:#475569; display:block; margin-bottom:4px; white-space:nowrap;"><?php echo esc_html($i18n['col_regprice'] . $unit_suffix); ?></label>
                        <input type="text" class="qpe-qv-reg widefat qpe-formatted-price" value="<?php echo esc_attr(qgpe_format_price($var->get_regular_price())); ?>" style="width:115px!important; height:34px!important; border-radius:6px;" />
                    </div>
                    <div>
                        <label style="font-size:11px; font-weight:600; color:#475569; display:block; margin-bottom:4px; white-space:nowrap;"><?php echo esc_html($i18n['col_saleprice'] . $unit_suffix); ?></label>
                        <input type="text" class="qpe-qv-sale widefat qpe-formatted-price" value="<?php echo esc_attr(qgpe_format_price($var->get_sale_price())); ?>" style="width:115px!important; height:34px!important; border-radius:6px;" />
                    </div>
                    <div>
                        <label style="font-size:11px; font-weight:600; color:#475569; display:flex; align-items:center; gap:4px; margin-bottom:4px; height:18px; cursor:pointer; white-space:nowrap;" title="<?php echo esc_attr($i18n['lbl_enable_stock_manage']); ?>">
                            <input type="checkbox" class="qpe-qv-manage-stock" value="yes" <?php checked($manage_stock, true); ?> style="margin:0;" /> <?php echo esc_html($i18n['col_stock']); ?>
                        </label>
                        <input type="number" class="qpe-qv-stock widefat" value="<?php echo esc_attr($stock_qty); ?>" placeholder="0" style="width:100px!important; height:34px!important; border-radius:6px;" <?php echo $manage_stock ? '' : 'disabled'; ?> />
                    </div>
                    <div>
                        <label style="font-size:11px; font-weight:600; color:#475569; display:block; margin-bottom:4px; white-space:nowrap;"><?php echo esc_html($i18n['col_stock_status']); ?></label>
                        <select class="qpe-qv-stock-status widefat" style="width:130px!important; height:34px!important; border-radius:6px; font-size:12px;">
                            <option value="instock" <?php selected($stock_status, 'instock'); ?>><?php echo esc_html($i18n['instock']); ?></option>
                            <option value="outofstock" <?php selected($stock_status, 'outofstock'); ?>><?php echo esc_html($i18n['outofstock']); ?></option>
                            <option value="onbackorder" <?php selected($stock_status, 'onbackorder'); ?>><?php echo esc_html($i18n['onbackorder']); ?></option>
                        </select>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
    wp_send_json_success(ob_get_clean());
}

add_action('wp_ajax_qgpe_save_quick_var_prices', 'qgpe_save_quick_var_prices_callback');
function qgpe_save_quick_var_prices_callback() {
    check_ajax_referer('qgpe_modal_nonce', 'nonce');
    $i18n = qgpe_get_i18n_strings();

    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error($i18n['msg_access_denied']);
    }

    $variations = isset($_POST['variations']) && is_array($_POST['variations']) ? map_deep(wp_unslash($_POST['variations']), 'sanitize_text_field') : array();
    if (empty($variations)) {
        wp_send_json_error($i18n['msg_no_data_received']);
    }

    $batch_id           = function_exists('qgpe_generate_batch_id') ? qgpe_generate_batch_id('quick_var') : '';
    $parent_ids_to_sync = array();

    foreach ($variations as $var_data) {
        $var_id   = isset($var_data['id']) ? absint($var_data['id']) : 0;
        $var_prod = $var_id ? wc_get_product($var_id) : false;

        if (!$var_prod || !$var_prod->is_type('variation')) {
            continue;
        }

        // Preserve existing variation attributes safely
        $existing_attributes = $var_prod->get_variation_attributes();

        $old_reg_price    = $var_prod->get_regular_price();
        $old_sale_price   = $var_prod->get_sale_price();
        $old_manage_stock = $var_prod->get_manage_stock() ? 'yes' : 'no';
        $old_stock        = $var_prod->get_stock_quantity();
        $old_stock_status = $var_prod->get_stock_status();
        $old_image_id     = $var_prod->get_image_id() ? (string) $var_prod->get_image_id() : '';
        $product_name_log = $var_prod->get_name();

        $reg_price  = isset($var_data['reg_price']) ? qgpe_sanitize_price_input($var_data['reg_price']) : '';
        $sale_price = isset($var_data['sale_price']) ? qgpe_sanitize_price_input($var_data['sale_price']) : '';

        $var_prod->set_regular_price($reg_price);
        if ($sale_price !== '' && $reg_price !== '' && (float) $sale_price < (float) $reg_price) {
            $var_prod->set_sale_price($sale_price);
            $var_prod->set_price($sale_price);
        } else {
            $sale_price = '';
            $var_prod->set_sale_price('');
            $var_prod->set_price($reg_price);
        }

        $manage = isset($var_data['manage_stock']) && $var_data['manage_stock'] === 'yes';
        $var_prod->set_manage_stock($manage);

        $new_stock_logged = '';
        if ($manage && isset($var_data['stock']) && $var_data['stock'] !== '') {
            $stock_int = intval(qgpe_to_english_digits((string) $var_data['stock']));
            $var_prod->set_stock_quantity($stock_int);
            $new_stock_logged = (string) $stock_int;
        } else {
            $var_prod->set_stock_quantity('');
        }

        $new_status_logged = null;
        if (isset($var_data['stock_status'])) {
            $st_val = sanitize_text_field((string) $var_data['stock_status']);
            if (in_array($st_val, array('instock', 'outofstock', 'onbackorder'), true)) {
                $var_prod->set_stock_status($st_val);
                $new_status_logged = $st_val;
            }
        }

        $new_image_id = $old_image_id;
        if (isset($var_data['image_id'])) {
            $img_int = absint($var_data['image_id']);
            $var_prod->set_image_id($img_int);
            $new_image_id = $img_int ? (string) $img_int : '';
        }

        if (!empty($existing_attributes)) {
            $var_prod->set_attributes($existing_attributes);
        }

        $var_prod->save();

        if (function_exists('qgpe_log_change')) {
            qgpe_log_change($var_id, $product_name_log, 'regular_price', $old_reg_price, $reg_price, $batch_id, 'Quick Variation Edit');
            qgpe_log_change($var_id, $product_name_log, 'sale_price', $old_sale_price, $sale_price, $batch_id, 'Quick Variation Edit');
            qgpe_log_change($var_id, $product_name_log, 'manage_stock', $old_manage_stock, $manage ? 'yes' : 'no', $batch_id, 'Quick Variation Edit');
            qgpe_log_change($var_id, $product_name_log, 'stock', $old_stock !== null ? (string) $old_stock : '', $new_stock_logged, $batch_id, 'Quick Variation Edit');
            if ($new_status_logged !== null) {
                qgpe_log_change($var_id, $product_name_log, 'stock_status', $old_stock_status, $new_status_logged, $batch_id, 'Quick Variation Edit');
            }
            qgpe_log_change($var_id, $product_name_log, 'image_id', $old_image_id, $new_image_id, $batch_id, 'Quick Variation Edit');
        }

        if ($var_prod->get_parent_id()) {
            $parent_ids_to_sync[] = $var_prod->get_parent_id();
        }
    }

    foreach (array_unique($parent_ids_to_sync) as $p_id) {
        $parent_product = wc_get_product($p_id);
        if ($parent_product && $parent_product->is_type('variable')) {
            $data_store = WC_Data_Store::load('product-variable');
            $data_store->sync_price($parent_product);
            $data_store->sync_regular_price($parent_product);
            $data_store->sync_sale_price($parent_product);
            $data_store->sync_manage_stock($parent_product);
            wc_delete_product_transients($p_id);
        }
    }

    wp_send_json_success($i18n['msg_product_saved']);
}

/* ==========================================================================
   SETTINGS PAGE
   ========================================================================== */

function qgpe_render_settings_page() {
    if (!current_user_can('manage_woocommerce')) {
        wp_die(esc_html__('You do not have permission to access this page.', 'quickgrid-product-editor'));
    }

    $i18n                = qgpe_get_i18n_strings();
    $available_languages = qgpe_get_available_languages();
    $is_pro_active       = function_exists('qgpe_is_pro_active') && qgpe_is_pro_active();
    $import_msg          = '';

    if (isset($_POST['qgpe_save_general_settings']) && check_admin_referer('qgpe_general_nonce', 'qgpe_nonce')) {
        $language         = isset($_POST['plugin_language']) ? sanitize_text_field(wp_unslash($_POST['plugin_language'])) : 'auto';
        $currency         = isset($_POST['plugin_currency']) ? sanitize_text_field(wp_unslash($_POST['plugin_currency'])) : '';
        $delete_on_uninst = isset($_POST['qgpe_delete_data_on_uninstall']) ? 'yes' : 'no';

        if (!array_key_exists($language, $available_languages)) {
            $language = 'auto';
        }

        update_option('_qgpe_plugin_language', $language);
        update_option('_qgpe_plugin_currency', $currency);
        update_option('qgpe_delete_data_on_uninstall', $delete_on_uninst);

        /**
         * Allow QuickGrid Pro Add-on to save its general settings & module toggles.
         */
        do_action('qgpe_save_general_settings');

        $i18n = qgpe_get_i18n_strings($language);
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($i18n['settings_saved']) . '</p></div>';
    }

    /**
     * Allow QuickGrid Pro Add-on to handle POST submissions on Pro settings tabs.
     */
    do_action('qgpe_handle_pro_settings_post', $i18n);

    if (isset($_POST['qgpe_import_csv']) && check_admin_referer('qgpe_import_nonce', 'qgpe_nonce')) {
        if (!empty($_FILES['qgpe_csv_file']['tmp_name'])) {
            $import_msg = qgpe_handle_csv_import();
        } else {
            $import_msg = $i18n['csv_select_file_err'];
        }
    }

    if (isset($_POST['qgpe_save_preset_specs']) && check_admin_referer('qgpe_settings_nonce', 'qgpe_nonce')) {
        $preset_keys   = isset($_POST['preset_keys']) && is_array($_POST['preset_keys']) ? array_map('sanitize_text_field', wp_unslash($_POST['preset_keys'])) : array();
        $clean_presets = array();
        foreach ($preset_keys as $key) {
            $clean_key = sanitize_text_field(trim((string) $key));
            if ($clean_key !== '') {
                $clean_presets[] = $clean_key;
            }
        }
        update_option('_qgpe_preset_specs', $clean_presets);
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($i18n['presets_saved']) . '</p></div>';
    }

    $current_language = get_option('_qgpe_plugin_language', 'auto');
    $current_currency = get_option('_qgpe_plugin_currency', '');
    $delete_on_uninst = get_option('qgpe_delete_data_on_uninstall', 'no');

    $default_presets = isset($i18n['default_specs']) && is_array($i18n['default_specs']) ? $i18n['default_specs'] : array('Dimensions', 'Weight', 'Brand');
    $current_presets = get_option('_qgpe_preset_specs', $default_presets);

    $active_tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'general';
    $is_rtl     = qgpe_is_plugin_rtl();
    $dir_attr   = $is_rtl ? 'rtl' : 'ltr';
    $rtl_class  = $is_rtl ? ' qpe-rtl' : ' qpe-ltr';
    $is_fa      = (qgpe_get_resolved_language() === 'fa_IR');
    ?>
    <div class="wrap qpe-container<?php echo esc_attr($rtl_class); ?>" dir="<?php echo esc_attr($dir_attr); ?>">
        <h1><?php echo esc_html($i18n['settings_title']); ?></h1>

        <h2 class="nav-tab-wrapper qpe-tab-wrapper" style="margin-top: 15px; margin-bottom: 20px;">
            <a href="<?php echo esc_url(admin_url('admin.php?page=quickgrid-settings&tab=general')); ?>" class="nav-tab <?php echo $active_tab === 'general' ? 'nav-tab-active' : ''; ?>"><?php echo esc_html($i18n['tab_general']); ?></a>
            <?php do_action('qgpe_settings_tabs', $active_tab, $i18n); ?>
            <a href="<?php echo esc_url(admin_url('admin.php?page=quickgrid-settings&tab=csv_io')); ?>" class="nav-tab <?php echo $active_tab === 'csv_io' ? 'nav-tab-active' : ''; ?>"><?php echo esc_html($is_pro_active && !empty($i18n['tab_excel_csv']) ? $i18n['tab_excel_csv'] : $i18n['tab_csv']); ?></a>
            <a href="<?php echo esc_url(admin_url('admin.php?page=quickgrid-settings&tab=presets')); ?>" class="nav-tab <?php echo $active_tab === 'presets' ? 'nav-tab-active' : ''; ?>"><?php echo esc_html($i18n['tab_presets']); ?></a>
        </h2>

        <?php if ($active_tab === 'general') : ?>
            <form method="post" action="">
                <?php wp_nonce_field('qgpe_general_nonce', 'qgpe_nonce'); ?>
                <div class="qpe-settings-grid">
                    <div class="qpe-card">
                        <h3><?php echo esc_html($i18n['general_sec_title']); ?></h3>

                        <div class="qpe-form-group" style="margin-bottom: 18px;">
                            <label style="font-weight: bold; margin-bottom: 6px; display: block;"><?php echo esc_html($i18n['language_label']); ?></label>
                            <select name="plugin_language" class="widefat" style="height: 40px !important;">
                                <?php foreach ($available_languages as $code => $label) : ?>
                                    <option value="<?php echo esc_attr($code); ?>" <?php selected($current_language, $code); ?>>
                                        <?php echo esc_html($label); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="qpe-form-group" style="margin-bottom: 18px;">
                            <label style="font-weight: bold; margin-bottom: 6px; display: block;"><?php echo esc_html($i18n['currency_label']); ?></label>
                            <input type="text" name="plugin_currency" class="widefat" value="<?php echo esc_attr($current_currency); ?>" placeholder="<?php echo esc_attr($i18n['wc_default_prefix'] . wp_strip_all_tags(html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8'))); ?>" style="height: 40px !important;" />
                            <span style="font-size: 12px; color: #64748b; margin-top: 6px; display: block;"><?php echo esc_html($i18n['currency_help']); ?></span>
                        </div>

                        <?php do_action('qgpe_settings_general_history_fields', $i18n); ?>

                        <div class="qpe-form-group" style="margin-top: 14px; background: #fef2f2; padding: 12px 14px; border: 1px solid #fecaca; border-radius: 8px;">
                            <label style="font-weight: 600; display: flex; align-items: center; gap: 8px; cursor: pointer; color: #991b1b;">
                                <input type="checkbox" name="qgpe_delete_data_on_uninstall" value="yes" <?php checked($delete_on_uninst, 'yes'); ?> />
                                <?php echo esc_html($is_fa ? 'حذف کامل تاریخچه و تنظیمات افزونه هنگام حذف (Uninstall)' : 'Delete plugin history & settings when uninstalling'); ?>
                            </label>
                            <span style="font-size: 12px; color: #7f1d1d; margin-top: 4px; display: block; padding-inline-start: 24px;">
                                <?php echo esc_html($is_fa ? 'به‌صورت پیش‌فرض غیرفعال است تا هنگام آپدیت یا نصب مجدد، تاریخچه و تنظیمات شما حفظ شود.' : 'Disabled by default so your change history and settings stay safe during updates or reinstalls.'); ?>
                            </span>
                        </div>
                    </div>

                    <div class="qpe-card">
                        <h3><?php echo esc_html($i18n['modules_sec_title']); ?></h3>
                        <p style="color: #64748b; font-size: 13px; margin-bottom: 16px;"><?php echo esc_html($i18n['modules_sec_desc']); ?></p>

                        <?php do_action('qgpe_settings_general_modules', $i18n); ?>

                        <?php if (!$is_pro_active) : ?>
                            <div style="margin-top: 8px; padding: 14px 16px; background: #fffbeb; border: 1px solid #fde68a; border-radius: 10px;">
                                <div style="font-weight: 700; color: #92400e; margin-bottom: 6px;">
                                    &#11088; <?php echo esc_html($is_fa ? 'نیاز به امکانات پیشرفته فروشگاهی و سئو دارید؟' : 'Need Advanced Store & SEO Tools?'); ?>
                                </div>
                                <p style="margin: 0 0 10px; font-size: 12.5px; color: #78350f; line-height: 1.65;">
                                    <?php echo esc_html($is_fa ? 'با افزودنی مستقل QuickGrid Pro به اکسل واقعی (.xlsx)، ACF و قیمت عمده، ویرایش گروهی تمام صفحات با رندکردن قیمت، بازگردانی یک‌کلیکی تاریخچه و اسنپ‌شات کاتالوگ، پکیج کامل سئوی محصولات و نوشته‌ها، نقشه سایت XML، تایمر فروش و رنگ‌بندی محصولات دسترسی داشته باشید.' : 'Add QuickGrid Pro for native Excel (.xlsx) with formulas, ACF & Wholesale Prices, all-filtered chunked bulk pricing & rounding, one-click history rollback & catalog snapshots, Complete SEO Suite (Products, Posts & Pages + Schema/OG/Quick Edit), XML Sitemap, Sale Timer, and Color Swatches.'); ?>
                                </p>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=quickgrid-pro')); ?>" class="button button-secondary" style="border-color: #d97706; color: #92400e; font-weight: 700;">
                                    <?php echo esc_html($is_fa ? 'مقایسه نسخه رایگان و Pro' : 'Compare Free vs Pro'); ?>
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div style="margin-top: 18px;">
                    <button type="submit" name="qgpe_save_general_settings" class="button button-primary qpe-btn-custom"><?php echo esc_html($i18n['save_settings']); ?></button>
                </div>
            </form>

        <?php elseif ($active_tab === 'csv_io') : ?>
            <?php if ($import_msg !== '') : ?>
                <div class="notice notice-info is-dismissible"><p><?php echo esc_html($import_msg); ?></p></div>
            <?php endif; ?>

            <div class="qpe-io-section">
                <div class="qpe-card">
                    <h3><?php echo esc_html($is_pro_active && !empty($i18n['excel_export_title']) ? $i18n['excel_export_title'] : $i18n['csv_export_title']); ?></h3>
                    <p style="color: #64748b; font-size: 13px; margin-bottom: 15px;"><?php echo esc_html($is_pro_active && !empty($i18n['excel_export_desc']) ? $i18n['excel_export_desc'] : $i18n['csv_export_desc']); ?></p>

                    <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
                        <input type="hidden" name="page" value="quickgrid-settings" />
                        <input type="hidden" name="action" value="qgpe_export_csv" />
                        <?php wp_nonce_field('qgpe_export_csv_nonce', 'qgpe_export_nonce', false); ?>

                        <?php if (has_action('qgpe_export_format_options')) : ?>
                            <div class="qpe-form-group" style="margin-bottom: 12px;">
                                <label style="font-weight: bold; margin-bottom: 4px; display: block;"><?php echo esc_html(!empty($i18n['export_format_lbl']) ? $i18n['export_format_lbl'] : 'Export Format'); ?></label>
                                <select name="export_format" class="widefat">
                                    <?php do_action('qgpe_export_format_options', $i18n); ?>
                                    <option value="csv"><?php echo esc_html(!empty($i18n['export_format_csv']) ? $i18n['export_format_csv'] : 'UTF-8 CSV (.csv)'); ?></option>
                                </select>
                            </div>
                        <?php else : ?>
                            <input type="hidden" name="export_format" value="csv" />
                        <?php endif; ?>

                        <div class="qpe-form-group" style="margin-bottom: 12px;">
                            <label style="font-weight: bold; margin-bottom: 4px; display: block;"><?php echo esc_html($i18n['filter_cat_lbl']); ?></label>
                            <?php
                            wp_dropdown_categories(array(
                                'show_option_all' => $i18n['all_cats'],
                                'taxonomy'        => 'product_cat',
                                'name'            => 'export_cat',
                                'value_field'     => 'term_id',
                                'hierarchical'    => true,
                                'class'           => 'widefat',
                            ));
                            ?>
                        </div>

                        <div class="qpe-form-group" style="margin-bottom: 12px;">
                            <label style="font-weight: bold; margin-bottom: 4px; display: block;"><?php echo esc_html($i18n['filter_stock_lbl']); ?></label>
                            <select name="export_stock" class="widefat">
                                <option value=""><?php echo esc_html($i18n['all_stock_status']); ?></option>
                                <option value="instock"><?php echo esc_html($i18n['instock']); ?></option>
                                <option value="outofstock"><?php echo esc_html($i18n['outofstock']); ?></option>
                                <option value="onbackorder"><?php echo esc_html($i18n['onbackorder']); ?></option>
                            </select>
                        </div>

                        <div class="qpe-form-group" style="margin-bottom: 12px;">
                            <label style="font-weight: bold; margin-bottom: 4px; display: block;"><?php echo esc_html($i18n['filter_status_lbl']); ?></label>
                            <select name="export_status" class="widefat">
                                <option value="all"><?php echo esc_html($i18n['all_statuses']); ?></option>
                                <option value="publish"><?php echo esc_html($i18n['status_publish']); ?></option>
                                <option value="draft"><?php echo esc_html($i18n['status_draft']); ?></option>
                                <option value="private"><?php echo esc_html($i18n['status_private']); ?></option>
                            </select>
                        </div>

                        <?php do_action('qgpe_export_extra_options', $i18n); ?>

                        <div class="qpe-form-group" style="margin-bottom: 20px;">
                            <label style="font-weight: bold; margin-bottom: 8px; display: block;"><?php echo esc_html($i18n['export_cols_lbl']); ?></label>
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; background: #f8fafc; padding: 12px; border: 1px solid #cbd5e1; border-radius: 8px;">
                                <label><input type="checkbox" name="export_cols[]" value="id" checked /> <?php echo esc_html($i18n['col_id']); ?></label>
                                <label><input type="checkbox" name="export_cols[]" value="sku" checked /> <?php echo esc_html($i18n['col_sku']); ?></label>
                                <label><input type="checkbox" name="export_cols[]" value="name" checked /> <?php echo esc_html($i18n['col_title']); ?></label>
                                <label><input type="checkbox" name="export_cols[]" value="regular_price" checked /> <?php echo esc_html($i18n['col_regprice']); ?></label>
                                <label><input type="checkbox" name="export_cols[]" value="sale_price" checked /> <?php echo esc_html($i18n['col_saleprice']); ?></label>
                                <label><input type="checkbox" name="export_cols[]" value="stock" checked /> <?php echo esc_html($i18n['col_stock']); ?></label>
                                <label><input type="checkbox" name="export_cols[]" value="stock_status" checked /> <?php echo esc_html($i18n['col_stock_status']); ?></label>
                                <label><input type="checkbox" name="export_cols[]" value="weight" /> <?php echo esc_html($i18n['col_weight']); ?></label>
                                <label><input type="checkbox" name="export_cols[]" value="categories" checked /> <?php echo esc_html($i18n['col_cat']); ?></label>
                                <label><input type="checkbox" name="export_cols[]" value="tags" /> <?php echo esc_html($i18n['col_tag']); ?></label>
                                <label><input type="checkbox" name="export_cols[]" value="short_desc" /> <?php echo esc_html($i18n['col_shortdesc']); ?></label>
                                <label><input type="checkbox" name="export_cols[]" value="full_desc" /> <?php echo esc_html($i18n['col_fulldesc']); ?></label>
                                <label><input type="checkbox" name="export_cols[]" value="status" /> <?php echo esc_html($i18n['col_status']); ?></label>
                                <?php do_action('qgpe_export_extra_cols', $i18n); ?>
                            </div>
                        </div>

                        <button type="submit" class="button button-primary qpe-btn-custom" style="width: 100%; justify-content: center;"><?php echo esc_html($is_pro_active && !empty($i18n['excel_export_btn']) ? $i18n['excel_export_btn'] : $i18n['csv_export_btn']); ?></button>
                    </form>
                </div>

                <div class="qpe-card">
                    <h3><?php echo esc_html($is_pro_active && !empty($i18n['excel_import_title']) ? $i18n['excel_import_title'] : $i18n['csv_import_title']); ?></h3>
                    <p style="color: #64748b; font-size: 13px; margin-bottom: 15px;"><?php echo esc_html($is_pro_active && !empty($i18n['excel_import_desc']) ? $i18n['excel_import_desc'] : $i18n['csv_import_desc']); ?></p>
                    <form method="post" enctype="multipart/form-data">
                        <?php wp_nonce_field('qgpe_import_nonce', 'qgpe_nonce'); ?>
                        <input type="file" name="qgpe_csv_file" accept="<?php echo esc_attr($is_pro_active ? '.xlsx,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : '.csv,text/csv'); ?>" required style="margin-bottom: 15px; display: block; width: 100%;" />
                        <button type="submit" name="qgpe_import_csv" class="button button-primary qpe-btn-custom"><?php echo esc_html($is_pro_active && !empty($i18n['excel_import_btn']) ? $i18n['excel_import_btn'] : $i18n['csv_import_btn']); ?></button>
                    </form>

                    <?php if (!$is_pro_active) : ?>
                        <div style="margin-top: 18px; padding: 12px 14px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; font-size: 12.5px; color: #475569;">
                            <?php echo esc_html($is_fa ? 'نیاز به خروجی و درون‌ریزی اکسل واقعی (.xlsx) با پشتیبانی فرمول، متغیرها، ACF و عمده‌فروشی دارید؟' : 'Need native Excel (.xlsx) export/import with formulas, variations, ACF & Wholesale columns?'); ?>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=quickgrid-pro')); ?>" style="font-weight: 700; margin-inline-start: 6px;"><?php echo esc_html($is_fa ? 'مشاهده نسخه Pro ←' : 'Explore QuickGrid Pro →'); ?></a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        <?php elseif ($active_tab === 'presets') : ?>
            <div class="qpe-card" style="max-width: 700px;">
                <h3><?php echo esc_html($i18n['presets_title']); ?></h3>
                <p><?php echo esc_html($i18n['presets_desc']); ?></p>

                <form method="post" action="">
                    <?php wp_nonce_field('qgpe_settings_nonce', 'qgpe_nonce'); ?>

                    <div id="qpe-setting-specs-list" class="qpe-setting-specs-container">
                        <?php foreach ((array) $current_presets as $preset_val) : ?>
                            <div class="qpe-setting-spec-row">
                                <span class="dashicons dashicons-menu qpe-drag-handle" title="<?php echo esc_attr($i18n['title_drag_handle']); ?>"></span>
                                <input type="text" name="preset_keys[]" class="widefat" value="<?php echo esc_attr($preset_val); ?>" placeholder="<?php echo esc_attr($i18n['preset_item_ph']); ?>" />
                                <div class="qpe-row-actions">
                                    <button type="button" class="button button-secondary qpe-move-up-btn" title="<?php echo esc_attr($i18n['title_move_up']); ?>">&#9650;</button>
                                    <button type="button" class="button button-secondary qpe-move-down-btn" title="<?php echo esc_attr($i18n['title_move_down']); ?>">&#9660;</button>
                                    <button type="button" class="button button-secondary qpe-remove-setting-spec-btn" title="<?php echo esc_attr($i18n['title_remove_row']); ?>">&times;</button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 20px;">
                        <button type="button" class="button button-secondary" id="qpe-add-setting-spec-btn"><?php echo esc_html($i18n['presets_add_btn']); ?></button>
                        <button type="submit" name="qgpe_save_preset_specs" class="button button-primary qpe-btn-custom"><?php echo esc_html($i18n['presets_save_btn']); ?></button>
                    </div>
                </form>
            </div>
        <?php else : ?>
            <?php do_action('qgpe_settings_tab_content', $active_tab, $i18n); ?>
        <?php endif; ?>
    </div>
    <?php do_action('qgpe_main_page_after_modals', $i18n, $rtl_class, $dir_attr); ?>
    <?php
}

/**
 * Render the Upgrade to Pro comparison page (shown only inside QuickGrid submenu when Pro is inactive).
 */
function qgpe_render_upgrade_pro_page() {
    if (!current_user_can('manage_woocommerce')) {
        wp_die(esc_html__('You do not have permission to access this page.', 'quickgrid-product-editor'));
    }

    $is_rtl    = qgpe_is_plugin_rtl();
    $dir_attr  = $is_rtl ? 'rtl' : 'ltr';
    $rtl_class = $is_rtl ? ' qpe-rtl' : ' qpe-ltr';
    $i18n      = qgpe_get_i18n_strings();
    $is_fa     = (function_exists('qgpe_get_resolved_language') ? qgpe_get_resolved_language() : get_option('_qgpe_plugin_language', 'en_US')) === 'fa_IR';
    $pro_url   = function_exists('qgpe_get_pro_url') ? qgpe_get_pro_url() : admin_url('admin.php?page=quickgrid-pro');

    $rows = $is_fa ? array(
        array('ویرایشگر جدولی سریع محصولات (قیمت، موجودی، SKU، تصویر، دسته‌بندی)', '✓ رایگان', '✓ کامل'),
        array('پاپ‌آپ ویرایش کامل محصول + مشخصات فنی و مدیریت و تولید خودکار متغیرها', '✓ رایگان', '✓ کامل'),
        array('تولید بارکد معتبر EAN-13 + ساخت خودکار SKU + چاپ لیبل حرارتی SVG', '✓ رایگان', '✓ کامل'),
        array('فریز ستون عنوان (Freeze Panes)، تمام‌صفحه و ناوبری کیبورد اکسل', '—', '✓ دارد'),
        array('ستون درصد تخفیف دوطرفه + ویژه (★) + ترتیب نمایش + ارسال ناموجودها به انتها', '—', '✓ دارد'),
        array('باز کردن و ویرایش مستقیم متغیرها در خود جدول (Inline Sub-rows) + Excel Paste', '—', '✓ دارد'),
        array('ویرایش گروهی قیمت‌ها، موجودی، دسته، Find & Replace، کپی متغیرها و فایل دانلودی', 'ویرایش گروهی قیمت (انتخاب‌شده‌ها)', 'ویرایش کل فیلترشده‌ها (Chunked) + فیلتر ویژگی + رند قیمت'),
        array('خروجی و درون‌ریزی فایل', 'CSV با پشتیبانی فارسی', 'اکسل واقعی (.xlsx) + فرمول + متغیرها + ACF'),
        array('شناسایی خودکار و ویرایش ACF، قیمت عمده‌فروشی و نرخ ارزی', '—', '✓ دارد (خطی، گروهی و اکسل)'),
        array('تاریخچه تغییرات + اسنپ‌شات یک‌کلیکی قبل از حراج (Catalog Snapshot)', '✓ تاریخچه کامل + خروجی CSV', '✓ بازگردانی یک‌کلیکی (Rollback) + اسنپ‌شات و بازگردانی کاتالوگ'),
        array('قانون کمترین قیمت ۳۰ روز اروپا (EU Omnibus) + فید Google Shopping + کاتالوگ PDF با QR', '—', '✓ دارد'),
        array('پکیج کامل سئو (محصولات، نوشته‌ها و برگه‌ها: SERP، ۱۲معیاره، Social/OG، Schema، Robots، Quick Edit و تعمیر Alt)', '—', '✓ کامل'),
        array('نقشه سایت XML، تایمر فروش، برچسب آخرین آپدیت قیمت، تماس بگیرید و رنگ‌بندی (Swatches)', '—', '✓ دارد'),
    ) : array(
        array('Fast Spreadsheet Product Editor (Price, Stock, SKU, Image, Categories)', '✓ Included', '✓ Included'),
        array('Full Product Edit Modal + Specs + Variations & Auto-Generator', '✓ Included', '✓ Included'),
        array('Auto EAN-13 Barcode (GTIN), Auto SKU & Thermal SVG Label Printer', '✓ Included', '✓ Included'),
        array('Freeze Title Column (Freeze Panes), Full-Screen Mode & Excel Keyboard Navigation', '—', '✓ Included'),
        array('Inline Discount % Column, Featured ★, Menu Order & Push Out-of-Stock to Bottom', '—', '✓ Included'),
        array('Inline Expandable Variation Sub-rows & Direct Excel Copy/Paste', '—', '✓ Included'),
        array('Bulk Price, Stock, Taxonomies, Find & Replace, Clone Variations & Digital Files', 'Bulk Price (Selected rows)', 'All Filtered (Chunked) + Attribute Target + Rounding'),
        array('Export & Import', 'UTF-8 BOM CSV', 'Native Excel (.xlsx) + Formulas + Variations + ACF'),
        array('Auto-Detect & Edit ACF, Wholesale Prices & Currency Rate Meta', '—', '✓ Inline, Bulk & Excel'),
        array('Change History & One-Click Catalog Snapshots', '✓ Full History & CSV Export', '✓ One-Click Rollback + Named Snapshots & Restore'),
        array('EU Omnibus 30-Day Lowest Price, Google Shopping Feed & Branded PDF QR Catalog', '—', '✓ Included'),
        array('Complete SEO Suite (Products, Posts & Pages: SERP, 12-Rule Score, Social/OG, Schema, Robots, Quick Edit & ALT Repair)', '—', '✓ Included'),
        array('XML Sitemap, Sale Timer, Last Price Updated Badge, Call for Price & Color Swatches', '—', '✓ Included'),
    );
    ?>
    <div class="wrap qpe-container<?php echo esc_attr($rtl_class); ?>" dir="<?php echo esc_attr($dir_attr); ?>">
        <div class="qpe-card" style="max-width: 980px; margin: 16px auto; padding: 28px 30px;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px; border-bottom: 1px solid #e2e8f0; padding-bottom: 20px; margin-bottom: 22px;">
                <div>
                    <span style="display: inline-block; background: #fef3c7; color: #92400e; font-size: 11px; font-weight: 700; padding: 3px 10px; border-radius: 99px; margin-bottom: 8px;">QuickGrid Pro Add-on</span>
                    <h1 style="margin: 0; font-size: 24px; color: #0f172a;">
                        <?php echo esc_html($is_fa ? 'ارتقاء به QuickGrid Pro' : 'Upgrade to QuickGrid Pro'); ?>
                    </h1>
                    <p style="margin: 6px 0 0; color: #475569; font-size: 13.5px;">
                        <?php echo esc_html($is_fa ? 'افزودنی مستقل حرفه‌ای که بدون تغییر در اطلاعات فعلی شما روی نسخه رایگان نصب می‌شود.' : 'A standalone Pro add-on that seamlessly extends QuickGrid Free with zero data migration.'); ?>
                    </p>
                </div>
                <a href="<?php echo esc_url($pro_url); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary qpe-btn-custom" style="background: #d97706 !important; border-color: #d97706 !important; color: #fff !important; font-size: 14px; padding: 8px 22px !important; height: auto !important; font-weight: 700;">
                    &#11088; <?php echo esc_html($is_fa ? 'دریافت QuickGrid Pro' : 'Get QuickGrid Pro'); ?>
                </a>
            </div>

            <table class="widefat striped" style="border-radius: 8px; overflow: hidden; border: 1px solid #e2e8f0;">
                <thead>
                    <tr>
                        <th style="font-weight: 700; width: 52%;"><?php echo esc_html($is_fa ? 'امکانات' : 'Feature'); ?></th>
                        <th style="font-weight: 700; width: 22%; text-align: center;"><?php echo esc_html($is_fa ? 'نسخه رایگان (فعلی)' : 'Free (Active)'); ?></th>
                        <th style="font-weight: 700; width: 26%; text-align: center; background: #fffbeb; color: #92400e;">&#11088; QuickGrid Pro</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r) : ?>
                        <tr>
                            <td style="font-weight: 500; color: #0f172a; padding: 12px 14px;"><?php echo esc_html($r[0]); ?></td>
                            <td style="text-align: center; color: #475569; padding: 12px 10px;"><?php echo esc_html($r[1]); ?></td>
                            <td style="text-align: center; font-weight: 700; color: #15803d; background: #fffef5; padding: 12px 10px;"><?php echo esc_html($r[2]); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div style="text-align: center; margin-top: 24px;">
                <a href="<?php echo esc_url($pro_url); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary qpe-btn-custom" style="background: #2563eb !important; border-color: #2563eb !important; color: #fff !important; font-size: 14px; padding: 10px 28px !important; height: auto !important; font-weight: 700;">
                    <?php echo esc_html($is_fa ? 'مشاهده جزئیات و خرید نسخه Pro' : 'View Pricing & Get QuickGrid Pro'); ?>
                </a>
            </div>
        </div>
    </div>
    <?php do_action('qgpe_main_page_after_modals', $i18n, $rtl_class, $dir_attr); ?>
    <?php
}
