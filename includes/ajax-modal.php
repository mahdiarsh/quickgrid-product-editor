<?php
/**
 * AJAX Handler – Full Product Edit Modal HTML Renderer
 *
 * Pure HTML renderer (all interactive JS is cleanly enqueued in assets/js/qpe-modal.js).
 *
 * @package QuickGrid_Product_Editor
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('wp_ajax_qgpe_get_full_product', 'qgpe_get_full_product_callback');
function qgpe_get_full_product_callback() {
    check_ajax_referer('qgpe_modal_nonce', 'nonce');
    $i18n = qgpe_get_i18n_strings();

    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error($i18n['msg_access_denied']);
    }

    $currency_unit = qgpe_get_active_currency_symbol();
    $product_id    = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
    $product       = $product_id > 0 ? wc_get_product($product_id) : new WC_Product_Simple();

    if (!$product && $product_id > 0) {
        wp_send_json_error($i18n['msg_product_not_found']);
    }

    $product_type      = $product ? $product->get_type() : 'simple';
    $is_virtual        = $product ? $product->is_virtual() : false;
    $is_downloadable   = $product ? $product->is_downloadable() : false;
    $main_img_id       = $product ? $product->get_image_id() : 0;
    $main_img_url      = $main_img_id ? wp_get_attachment_image_url($main_img_id, 'thumbnail') : wc_placeholder_img_src();
    $gallery_ids       = $product ? $product->get_gallery_image_ids() : array();
    $status            = $product ? $product->get_status() : 'publish';
    $post_password     = $product ? $product->get_post_password() : '';
    $stock_status      = $product ? $product->get_stock_status() : 'instock';
    $manage_stock      = $product ? $product->get_manage_stock() : false;
    $backorders        = $product ? $product->get_backorders() : 'no';
    $low_stock_amount  = $product ? $product->get_low_stock_amount() : '';
    $sold_individually = $product ? $product->get_sold_individually() : false;
    $gtin_code         = ($product_id > 0 && method_exists($product, 'get_global_unique_id'))
        ? $product->get_global_unique_id()
        : ($product_id > 0 ? get_post_meta($product_id, '_global_unique_id', true) : '');

    $weight          = $product ? $product->get_weight() : '';
    $length          = $product ? $product->get_length() : '';
    $width           = $product ? $product->get_width() : '';
    $height          = $product ? $product->get_height() : '';
    $shipping_class  = $product ? $product->get_shipping_class() : '';
    $visibility      = $product ? $product->get_catalog_visibility() : 'visible';
    $reviews_allowed = $product ? $product->get_reviews_allowed() : true;
    $use_jalali      = function_exists('qgpe_should_use_jalali') && qgpe_should_use_jalali('admin');
    $date_obj        = ($product && $product->get_date_created()) ? $product->get_date_created() : null;
    if ($use_jalali) {
        $date_ts      = $date_obj ? $date_obj->getTimestamp() : time();
        $date_created = function_exists('qgpe_format_timestamp_localized')
            ? qgpe_format_timestamp_localized($date_ts, true, 'admin', false)
            : '';
    } else {
        $date_created = $date_obj ? $date_obj->date('Y-m-d\TH:i') : current_time('Y-m-d\TH:i');
    }

    $permalink = $product_id ? urldecode($product->get_permalink()) : home_url('/product/sample/');
    $raw_slug  = urldecode($product ? $product->get_slug() : '');
    $base_url  = home_url('/product/');

    $product_cats = $product_id ? wp_get_post_terms($product_id, 'product_cat', array('fields' => 'ids')) : array();
    if (is_wp_error($product_cats)) {
        $product_cats = array();
    }
    $all_categories = get_terms(array('taxonomy' => 'product_cat', 'hide_empty' => false));
    if (is_wp_error($all_categories)) {
        $all_categories = array();
    }

    $product_tags = $product_id ? wp_get_post_terms($product_id, 'product_tag', array('fields' => 'names')) : array();
    if (is_wp_error($product_tags)) {
        $product_tags = array();
    }

    $shipping_classes = (function_exists('WC') && WC()->shipping) ? WC()->shipping->get_shipping_classes() : array();

    $brand_tax        = function_exists('qgpe_get_brand_taxonomy') ? qgpe_get_brand_taxonomy() : '';
    $brands           = ($brand_tax !== '') ? get_terms(array('taxonomy' => $brand_tax, 'hide_empty' => false)) : array();
    if (is_wp_error($brands)) {
        $brands = array();
    }

    $current_brand_id = 0;
    if ($product_id > 0 && $brand_tax !== '') {
        $b_terms = wp_get_post_terms($product_id, $brand_tax, array('fields' => 'ids'));
        if (!empty($b_terms) && !is_wp_error($b_terms)) {
            $current_brand_id = (int) $b_terms[0];
        }
    }

    // Attributes / Specs
    $specs       = array();
    $unique_keys = array();
    if ($product_id > 0 && $product) {
        $attributes = $product->get_attributes();
        if (is_array($attributes)) {
            foreach ($attributes as $attr) {
                $key = $attr->get_name();
                if ($attr->is_taxonomy()) {
                    $terms        = wc_get_product_terms($product_id, $key, array('fields' => 'names'));
                    $val          = is_array($terms) ? implode(' | ', $terms) : '';
                    $taxonomy_obj = get_taxonomy($key);
                    $key          = $taxonomy_obj ? $taxonomy_obj->labels->singular_name : $key;
                } else {
                    $options = $attr->get_options();
                    $val     = is_array($options) ? implode(' | ', $options) : (string) $options;
                }

                $k_clean = mb_strtolower(trim((string) $key));
                if ($k_clean !== '' && !in_array($k_clean, $unique_keys, true)) {
                    $unique_keys[] = $k_clean;
                    $specs[]       = array(
                        'key'       => trim((string) $key),
                        'val'       => trim((string) $val),
                        'variation' => $attr->get_variation() ? 'yes' : 'no',
                    );
                }
            }
        }
    }

    $global_wc_attributes = wc_get_attribute_taxonomies();

    // Existing Variations
    $existing_variations = array();
    if ($product_type === 'variable' && $product_id > 0) {
        $var_product = new WC_Product_Variable($product_id);
        $children    = $var_product->get_children();
        if (is_array($children)) {
            foreach ($children as $child_id) {
                $variation = wc_get_product($child_id);
                if (!$variation) {
                    continue;
                }

                $var_img_id = $variation->get_image_id();
                $v_attrs    = $variation->get_variation_attributes();
                $attr_key   = $i18n['default_attr_label'];
                $attr_val   = '';

                if (!empty($v_attrs) && is_array($v_attrs)) {
                    foreach ($v_attrs as $raw_k => $raw_v) {
                        if ($raw_v !== '' && $raw_v !== null) {
                            $attr_val = $raw_v;
                            $attr_key = str_replace(array('attribute_pa_', 'attribute_'), '', (string) $raw_k);
                            break;
                        }
                    }
                }

                if ($attr_val === '') {
                    $v_name     = $variation->get_name();
                    $name_parts = explode('-', $v_name);
                    $attr_val   = trim((string) end($name_parts));
                }

                $existing_variations[] = array(
                    'id'           => $child_id,
                    'attributes'   => $v_attrs,
                    'attr_key'     => $attr_key,
                    'attr_val'     => $attr_val,
                    'reg_price'    => $variation->get_regular_price(),
                    'sale_price'   => $variation->get_sale_price(),
                    'stock'        => $variation->get_stock_quantity(),
                    'stock_status' => $variation->get_stock_status(),
                    'sku'          => $variation->get_sku(),
                    'image_id'     => $var_img_id,
                    'image_url'    => $var_img_id ? wp_get_attachment_image_url($var_img_id, 'thumbnail') : $main_img_url,
                );
            }
        }
    }

    $weight_unit = get_option('woocommerce_weight_unit', 'kg');
    $dim_unit    = get_option('woocommerce_dimension_unit', 'cm');

    ob_start();
    ?>
    <input type="hidden" id="qpe-modal-product-id" value="<?php echo absint($product_id); ?>" />

    <div class="qpe-modal-tabs-wrapper" style="padding-bottom: 50px;">
        <div class="qpe-modal-tabs-menu" style="border-radius: 8px;">
            <a href="#tab-general" class="qpe-tab-link active" data-tab="tab-general">
                <span class="dashicons dashicons-admin-generic"></span>
                <span><?php echo esc_html($i18n['tab_general_modal']); ?></span>
            </a>
            <a href="#tab-inventory" class="qpe-tab-link" data-tab="tab-inventory">
                <span class="dashicons dashicons-archive"></span>
                <span><?php echo esc_html($i18n['tab_inventory_modal']); ?></span>
            </a>
            <a href="#tab-shipping" class="qpe-tab-link" data-tab="tab-shipping">
                <span class="dashicons dashicons-cart"></span>
                <span><?php echo esc_html($i18n['tab_shipping_modal']); ?></span>
            </a>
            <a href="#tab-specs" class="qpe-tab-link" data-tab="tab-specs">
                <span class="dashicons dashicons-list-view"></span>
                <span><?php echo esc_html($i18n['tab_specs_modal']); ?></span>
            </a>
            <a href="#tab-variations" class="qpe-tab-link qpe-tab-variations-link" data-tab="tab-variations" style="<?php echo $product_type === 'variable' ? '' : 'display:none;'; ?>">
                <span class="dashicons dashicons-forms"></span>
                <span><?php echo esc_html($i18n['tab_variations_modal']); ?></span>
            </a>
            <a href="#tab-descriptions" class="qpe-tab-link" data-tab="tab-descriptions">
                <span class="dashicons dashicons-text"></span>
                <span><?php echo esc_html($i18n['tab_desc_modal']); ?></span>
            </a>
            <?php do_action('qgpe_modal_extra_tabs', $product, $product_id, $i18n); ?>
        </div>

        <!-- TAB 1: GENERAL -->
        <div id="tab-general" class="qpe-modal-tab-content active" style="padding-bottom: 40px;">
            <div style="background: #f8fafc; border: 1px solid #e2e8f0; padding: 12px 16px; border-radius: 8px; margin-bottom: 18px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <label style="font-weight: 700; color: #0f172a; font-size: 13px;"><?php echo esc_html($i18n['lbl_product_type']); ?></label>
                    <select id="qpe-modal-product-type" class="widefat" style="width: 200px; height: 36px !important; font-weight: 600; border-radius: 8px;">
                        <option value="simple" <?php selected($product_type, 'simple'); ?>><?php echo esc_html($i18n['type_simple']); ?></option>
                        <option value="variable" <?php selected($product_type, 'variable'); ?>><?php echo esc_html($i18n['type_variable']); ?></option>
                        <option value="grouped" <?php selected($product_type, 'grouped'); ?>><?php echo esc_html($i18n['type_grouped']); ?></option>
                        <option value="external" <?php selected($product_type, 'external'); ?>><?php echo esc_html($i18n['type_external']); ?></option>
                    </select>
                </div>
                <div style="display: flex; align-items: center; gap: 16px;">
                    <label style="font-size: 13px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 4px;">
                        <input type="checkbox" id="qpe-modal-is-virtual" value="yes" <?php checked($is_virtual, true); ?> style="border-radius: 4px;" /> <?php echo esc_html($i18n['lbl_is_virtual']); ?>
                    </label>
                    <label style="font-size: 13px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 4px;">
                        <input type="checkbox" id="qpe-modal-is-downloadable" value="yes" <?php checked($is_downloadable, true); ?> style="border-radius: 4px;" /> <?php echo esc_html($i18n['lbl_is_downloadable']); ?>
                    </label>
                </div>
            </div>

            <div class="qpe-form-row">
                <div class="qpe-form-group">
                    <div class="qgpe-label-with-ai">
                        <label><?php echo esc_html($i18n['modal_prod_title']); ?></label>
                        <button type="button" class="qgpe-ai-field-btn" data-ai-field="title" title="<?php esc_attr_e('Optimize title with AI', 'quickgrid-product-editor'); ?>">✨ <?php esc_html_e('AI', 'quickgrid-product-editor'); ?></button>
                    </div>
                    <input type="text" id="qpe-modal-title" class="widefat" value="<?php echo esc_attr($product ? $product->get_name() : ''); ?>" placeholder="<?php echo esc_attr($i18n['modal_prod_title_ph']); ?>" style="border-radius: 8px;" />
                </div>
                <div class="qpe-form-group">
                    <label><?php echo esc_html($i18n['modal_status_lbl']); ?></label>
                    <select id="qpe-modal-status" class="widefat" style="border-radius: 8px;">
                        <option value="publish" <?php selected($status, 'publish'); ?>><?php echo esc_html($i18n['status_publish']); ?></option>
                        <option value="draft" <?php selected($status, 'draft'); ?>><?php echo esc_html($i18n['status_draft']); ?></option>
                        <option value="private" <?php selected($status, 'private'); ?>><?php echo esc_html($i18n['status_private']); ?></option>
                    </select>
                </div>
            </div>

            <div class="qpe-form-row qpe-simple-prices-row" style="<?php echo $product_type === 'variable' ? 'display:none;' : ''; ?>">
                <div class="qpe-form-group">
                    <label><?php echo esc_html($i18n['modal_regprice_lbl']); ?> (<?php echo wp_kses_post($currency_unit); ?>)</label>
                    <input type="text" id="qpe-modal-reg-price" class="qpe-formatted-price widefat" value="<?php echo esc_attr(qgpe_format_price($product ? $product->get_regular_price() : '')); ?>" style="border-radius: 8px;" />
                </div>
                <div class="qpe-form-group">
                    <label><?php echo esc_html($i18n['modal_saleprice_lbl']); ?> (<?php echo wp_kses_post($currency_unit); ?>)</label>
                    <input type="text" id="qpe-modal-sale-price" class="qpe-formatted-price widefat" value="<?php echo esc_attr(qgpe_format_price($product ? $product->get_sale_price() : '')); ?>" style="border-radius: 8px;" />
                </div>
            </div>

            <hr class="qpe-divider" />

            <div class="qpe-form-row">
                <div class="qpe-form-group">
                    <label><?php echo esc_html($i18n['modal_main_img']); ?></label>
                    <div style="display: flex; gap: 12px; align-items: center;">
                        <div class="qpe-img-box-wrap" style="border-radius: 8px;">
                            <img id="qpe-modal-main-img-preview" src="<?php echo esc_url($main_img_url); ?>" alt="" style="border-radius: 8px;" />
                            <button type="button" class="qpe-remove-img-cross" id="qpe-remove-main-img-btn" title="<?php echo esc_attr($i18n['title_remove_image']); ?>">&times;</button>
                        </div>
                        <button type="button" class="button button-secondary" id="qpe-change-main-img-btn" style="border-radius: 8px;"><?php echo esc_html($i18n['modal_change_img']); ?></button>
                        <input type="hidden" id="qpe-modal-main-img-id" value="<?php echo absint($main_img_id); ?>" />
                    </div>
                </div>
                <div class="qpe-form-group">
                    <label><?php echo esc_html($i18n['modal_gallery_img']); ?></label>
                    <div>
                        <button type="button" class="button button-secondary" id="qpe-add-gallery-btn" style="border-radius: 8px;"><?php echo esc_html($i18n['modal_manage_gal']); ?></button>
                        <input type="hidden" id="qpe-modal-gallery-ids" value="<?php echo esc_attr(implode(',', array_map('absint', $gallery_ids))); ?>" />
                        <div class="qpe-gallery-preview" style="margin-top: 6px; display:flex; gap:6px; flex-wrap:wrap;">
                            <?php foreach ($gallery_ids as $gid) :
                                $gurl = wp_get_attachment_image_url($gid, 'thumbnail');
                                if (!$gurl) {
                                    continue;
                                }
                                ?>
                                <div class="qpe-img-box-wrap qpe-gallery-item-wrap" data-id="<?php echo absint($gid); ?>" style="border-radius: 8px;">
                                    <img src="<?php echo esc_url($gurl); ?>" alt="" class="qpe-gallery-thumb" style="border-radius: 8px;" />
                                    <button type="button" class="qpe-remove-img-cross qpe-remove-gallery-img-btn" title="<?php echo esc_attr($i18n['title_remove_image']); ?>">&times;</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>

            <hr class="qpe-divider" />

            <div class="qpe-form-row">
                <div class="qpe-form-group">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                        <label><?php echo esc_html($i18n['modal_cats_lbl']); ?></label>
                        <button type="button" class="button button-secondary" id="qpe-add-cat-quick-btn" style="font-size: 11px; height: 24px; line-height: 22px; border-radius: 8px;"><?php echo esc_html($i18n['modal_add_cat_btn']); ?></button>
                    </div>
                    <div class="qpe-cat-checkboxes" id="qpe-categories-list-box" style="height: 110px; overflow-y: auto; border: 1px solid #cbd5e1; border-radius: 8px; padding: 6px 10px; background: #ffffff;">
                        <?php
                        if (function_exists('qgpe_render_category_tree_checkboxes')) {
                            qgpe_render_category_tree_checkboxes($all_categories, $product_cats);
                        }
                        ?>
                    </div>
                </div>
                <div class="qpe-form-group">
                    <label><?php echo esc_html($i18n['modal_tags_lbl']); ?></label>
                    <div class="qpe-tags-wrapper" style="border:1px solid #cbd5e1; border-radius:8px; padding:6px; background:#fff; height:110px; overflow-y:auto;">
                        <?php foreach ($product_tags as $ptag) : ?>
                            <span class="qpe-tag-chip" data-tag="<?php echo esc_attr($ptag); ?>" style="background:#e2e8f0; color:#334155; padding:2px 8px; border-radius:6px; font-size:11px; display:inline-flex; align-items:center; gap:4px; margin:2px;">
                                <?php echo esc_html($ptag); ?>
                                <span class="qpe-tag-chip-remove" style="cursor:pointer; font-weight:bold;">&times;</span>
                            </span>
                        <?php endforeach; ?>
                        <input type="text" id="qpe-tag-input-field" class="qpe-tag-input-field" placeholder="<?php echo esc_attr($i18n['modal_add_tag_ph']); ?>" style="border:none !important; box-shadow:none !important; padding:2px !important; outline:none; height:24px !important;" />
                    </div>
                </div>
            </div>

            <hr class="qpe-divider" />

            <div class="qpe-form-row">
                <div class="qpe-form-group qpe-brand-group">
                    <label><?php echo esc_html($i18n['modal_brand_lbl']); ?></label>
                    <div style="display: flex; gap: 8px;">
                        <select id="qpe-modal-brand" class="widefat" style="flex: 1; border-radius: 8px;">
                            <option value="0"><?php echo esc_html($i18n['no_brand']); ?></option>
                            <?php if (!empty($brands)) : foreach ($brands as $b) : ?>
                                <option value="<?php echo absint($b->term_id); ?>" <?php selected($current_brand_id, $b->term_id); ?>><?php echo esc_html($b->name); ?></option>
                            <?php endforeach; endif; ?>
                        </select>
                        <?php if ($brand_tax !== '') : ?>
                            <button type="button" class="button button-secondary" id="qpe-add-brand-quick-btn" style="border-radius: 8px;"><?php echo esc_html($i18n['modal_add_btn']); ?></button>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="qpe-form-group">
                    <label><?php echo esc_html($i18n['col_date']); ?></label>
                    <?php if ($use_jalali) : ?>
                        <input type="text" id="qpe-modal-date" class="widefat qpe-jalali-single-date qpe-datepicker-input" readonly value="<?php echo esc_attr($date_created); ?>" placeholder="1405/09/11 12:00" style="direction:ltr; border-radius: 8px;" />
                    <?php else : ?>
                        <input type="datetime-local" id="qpe-modal-date" class="widefat" value="<?php echo esc_attr($date_created); ?>" style="direction:ltr; border-radius: 8px;" />
                    <?php endif; ?>
                </div>
            </div>

            <div class="qpe-form-row">
                <div class="qpe-form-group">
                    <label><?php echo esc_html($i18n['modal_visibility_lbl']); ?></label>
                    <select id="qpe-modal-visibility" class="widefat" style="border-radius: 8px;">
                        <option value="visible" <?php selected($visibility, 'visible'); ?>><?php echo esc_html($i18n['vis_visible']); ?></option>
                        <option value="catalog" <?php selected($visibility, 'catalog'); ?>><?php echo esc_html($i18n['vis_catalog']); ?></option>
                        <option value="search" <?php selected($visibility, 'search'); ?>><?php echo esc_html($i18n['vis_search']); ?></option>
                        <option value="hidden" <?php selected($visibility, 'hidden'); ?>><?php echo esc_html($i18n['vis_hidden']); ?></option>
                    </select>
                </div>
                <div class="qpe-form-group">
                    <label><?php echo esc_html($i18n['modal_password_lbl']); ?></label>
                    <input type="text" id="qpe-modal-password" class="widefat" value="<?php echo esc_attr($post_password); ?>" placeholder="<?php echo esc_attr($i18n['modal_password_ph']); ?>" style="border-radius: 8px;" />
                </div>
            </div>

            <div class="qpe-form-row-full">
                <div class="qpe-form-group">
                    <label><?php echo esc_html($i18n['modal_permalink_lbl']); ?></label>
                    <div class="qpe-permalink-box" style="border: 1px solid #cbd5e1; border-radius: 8px; padding: 4px 10px; background: #fff; height: 36px; display:flex; align-items:center;">
                        <div id="qpe-slug-display-container" style="display: flex; align-items: center; justify-content: space-between; width:100%;">
                            <a href="<?php echo esc_url($permalink); ?>" target="_blank" rel="noopener noreferrer" class="qpe-permalink-link" style="font-size:12px; color:#2563eb; text-decoration:none;" title="<?php echo esc_attr($permalink); ?>">
                                <span id="qpe-permalink-text" data-base-url="<?php echo esc_attr($base_url); ?>"><?php echo esc_html($permalink); ?></span>
                            </a>
                            <span class="dashicons dashicons-edit qpe-edit-slug-trigger" style="cursor:pointer; color:#64748b;" title="<?php echo esc_attr($i18n['title_edit_slug']); ?>"></span>
                        </div>
                        <div id="qpe-slug-edit-container" style="display: none; gap: 6px; align-items: center; width:100%;">
                            <input type="text" id="qpe-modal-slug-input" class="widefat" value="<?php echo esc_attr($raw_slug); ?>" placeholder="<?php echo esc_attr($i18n['modal_slug_ph']); ?>" style="direction: ltr; height: 28px !important; border-radius: 6px;" />
                            <button type="button" class="button button-secondary" id="qpe-save-slug-btn" style="height: 28px; line-height: 26px; font-size: 11px; border-radius: 6px;"><?php echo esc_html($i18n['modal_confirm']); ?></button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 2: INVENTORY -->
        <div id="tab-inventory" class="qpe-modal-tab-content" style="padding-bottom: 40px;">
            <div class="qpe-form-row">
                <div class="qpe-form-group">
                    <label><?php echo esc_html($i18n['modal_sku_lbl']); ?></label>
                    <input type="text" id="qpe-modal-sku" class="widefat" value="<?php echo esc_attr($product ? $product->get_sku() : ''); ?>" placeholder="<?php echo esc_attr($i18n['modal_sku_ph']); ?>" style="border-radius: 8px;" />
                </div>
                <div class="qpe-form-group">
                    <label>GTIN, UPC, EAN, or ISBN</label>
                    <input type="text" id="qpe-modal-gtin" class="widefat" value="<?php echo esc_attr($gtin_code); ?>" placeholder="e.g. 1234567890123" style="border-radius: 8px;" />
                </div>
            </div>

            <hr class="qpe-divider" />

            <div class="qpe-form-row-full" style="margin-bottom: 12px;">
                <div class="qpe-form-group" style="flex-direction:row; align-items:center; gap:8px;">
                    <input type="checkbox" id="qpe-modal-manage-stock" value="yes" <?php checked($manage_stock, true); ?> style="border-radius: 4px;" />
                    <label for="qpe-modal-manage-stock" style="margin:0; cursor:pointer; font-weight:700; color:#0f172a;"><?php echo esc_html($i18n['lbl_enable_stock_manage']); ?></label>
                </div>
            </div>

            <div class="qpe-form-row">
                <div class="qpe-form-group">
                    <label><?php echo esc_html($i18n['col_stock_status']); ?></label>
                    <select id="qpe-modal-stock-status" class="widefat" style="border-radius: 8px;">
                        <option value="instock" <?php selected($stock_status, 'instock'); ?>><?php echo esc_html($i18n['instock']); ?></option>
                        <option value="outofstock" <?php selected($stock_status, 'outofstock'); ?>><?php echo esc_html($i18n['outofstock']); ?></option>
                        <option value="onbackorder" <?php selected($stock_status, 'onbackorder'); ?>><?php echo esc_html($i18n['onbackorder']); ?></option>
                    </select>
                </div>
                <div class="qpe-form-group qpe-stock-qty-wrap" style="<?php echo $manage_stock ? '' : 'display:none;'; ?>">
                    <label><?php echo esc_html($i18n['modal_stock_lbl']); ?></label>
                    <input type="number" id="qpe-modal-stock" class="widefat" value="<?php echo esc_attr($product ? $product->get_stock_quantity() : ''); ?>" placeholder="<?php echo esc_attr($i18n['modal_stock_ph']); ?>" style="border-radius: 8px;" />
                </div>
            </div>

            <div class="qpe-stock-managed-fields" style="<?php echo $manage_stock ? '' : 'display:none;'; ?>">
                <div class="qpe-form-row">
                    <div class="qpe-form-group">
                        <label><?php echo esc_html($i18n['lbl_allow_backorders']); ?></label>
                        <select id="qpe-modal-backorders" class="widefat" style="border-radius: 8px;">
                            <option value="no" <?php selected($backorders, 'no'); ?>><?php echo esc_html($i18n['backorder_no']); ?></option>
                            <option value="notify" <?php selected($backorders, 'notify'); ?>><?php echo esc_html($i18n['backorder_notify']); ?></option>
                            <option value="yes" <?php selected($backorders, 'yes'); ?>><?php echo esc_html($i18n['backorder_yes']); ?></option>
                        </select>
                    </div>
                    <div class="qpe-form-group">
                        <label><?php echo esc_html($i18n['lbl_low_stock_threshold']); ?></label>
                        <input type="number" id="qpe-modal-low-stock-amount" class="widefat" value="<?php echo esc_attr($low_stock_amount); ?>" placeholder="<?php echo esc_attr($i18n['modal_stock_ph']); ?>" style="border-radius: 8px;" />
                    </div>
                </div>
            </div>

            <hr class="qpe-divider" />

            <div class="qpe-form-row-full">
                <div class="qpe-form-group" style="flex-direction:row; align-items:center; gap:8px;">
                    <input type="checkbox" id="qpe-modal-sold-individually" value="yes" <?php checked($sold_individually, true); ?> style="border-radius: 4px;" />
                    <label for="qpe-modal-sold-individually" style="margin:0; cursor:pointer; font-weight:600; color:#334155;"><?php echo esc_html($i18n['lbl_sold_individually']); ?></label>
                </div>
            </div>
        </div>

        <!-- TAB 3: SHIPPING -->
        <div id="tab-shipping" class="qpe-modal-tab-content" style="padding-bottom: 40px;">
            <div class="qpe-form-row">
                <div class="qpe-form-group">
                    <label><?php echo esc_html($i18n['modal_weight_lbl']); ?> (<?php echo esc_html($weight_unit); ?>)</label>
                    <input type="text" id="qpe-modal-weight" class="widefat" value="<?php echo esc_attr($weight); ?>" placeholder="0.0" style="border-radius: 8px;" />
                </div>
                <div class="qpe-form-group">
                    <label><?php echo esc_html($i18n['modal_shipping_lbl']); ?></label>
                    <select id="qpe-modal-shipping-class" class="widefat" style="border-radius: 8px;">
                        <option value=""><?php echo esc_html($i18n['no_shipping_class']); ?></option>
                        <?php foreach ($shipping_classes as $sc) : ?>
                            <option value="<?php echo esc_attr($sc->slug); ?>" <?php selected($shipping_class, $sc->slug); ?>><?php echo esc_html($sc->name); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <hr class="qpe-divider" />

            <div class="qpe-form-row-full">
                <div class="qpe-form-group">
                    <label><?php echo esc_html($i18n['col_dimensions']); ?> (<?php echo esc_html($dim_unit); ?>)</label>
                    <div style="display:grid; grid-template-columns: repeat(3, 1fr); gap:10px;">
                        <input type="text" id="qpe-modal-length" class="widefat" value="<?php echo esc_attr($length); ?>" placeholder="<?php echo esc_attr(rtrim($i18n['modal_length_lbl'], ':')); ?>" style="border-radius: 8px;" />
                        <input type="text" id="qpe-modal-width" class="widefat" value="<?php echo esc_attr($width); ?>" placeholder="<?php echo esc_attr(rtrim($i18n['modal_width_lbl'], ':')); ?>" style="border-radius: 8px;" />
                        <input type="text" id="qpe-modal-height" class="widefat" value="<?php echo esc_attr($height); ?>" placeholder="<?php echo esc_attr(rtrim($i18n['modal_height_lbl'], ':')); ?>" style="border-radius: 8px;" />
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 4: ATTRIBUTES & SPECS -->
        <div id="tab-specs" class="qpe-modal-tab-content" style="padding-bottom: 40px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                <label style="font-size: 14px; font-weight: 700; color: #0f172a; margin: 0;"><?php echo esc_html($i18n['modal_specs_lbl']); ?></label>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <button type="button" class="qgpe-ai-field-btn qgpe-ai-field-btn-md" data-ai-field="specs" title="<?php esc_attr_e('Suggest technical specs with AI', 'quickgrid-product-editor'); ?>">✨ <?php echo esc_html(!empty($i18n['v3_ai_suggest_specs']) ? $i18n['v3_ai_suggest_specs'] : __('AI Suggest Specs', 'quickgrid-product-editor')); ?></button>
                    <button type="button" class="button button-secondary" id="qpe-load-preset-specs" style="border-radius: 8px;"><?php echo esc_html($i18n['modal_load_presets']); ?></button>
                    <button type="button" class="button button-primary" id="qpe-add-spec-row" style="background:#2563eb !important; color:#ffffff !important; border-color:#2563eb !important; border-radius: 8px; font-weight:bold; box-shadow: none !important;"><?php echo esc_html($i18n['modal_add_spec_row']); ?></button>
                </div>
            </div>

            <p style="font-size: 12px; color: #64748b; margin-top: 0; margin-bottom: 14px;">
                <?php echo esc_html($i18n['spec_tip']); ?>
            </p>

            <hr class="qpe-divider" />

            <div style="display: flex; align-items: center; gap: 10px; padding: 0 10px 8px 10px; font-weight: 700; font-size: 12px; color: #475569;">
                <span style="width: 20px; text-align: center;"></span>
                <span style="flex: 1;"><?php echo esc_html($i18n['col_spec_name']); ?></span>
                <span style="flex: 2;"><?php echo esc_html($i18n['col_spec_val']); ?></span>
                <span style="width: 155px; text-align: center;"><?php echo esc_html($i18n['col_actions']); ?></span>
            </div>

            <div id="qpe-specs-container">
                <?php if (!empty($specs)) : foreach ($specs as $spec) :
                    $is_var   = isset($spec['variation']) && $spec['variation'] === 'yes';
                    $is_color = function_exists('qgpe_is_color_attribute_name') ? qgpe_is_color_attribute_name($spec['key']) : false;
                    ?>
                    <div class="qpe-spec-row" style="border-radius: 8px; display:flex; gap:10px; align-items:center; margin-bottom:10px;">
                        <span class="dashicons dashicons-menu qpe-drag-handle" title="<?php echo esc_attr($i18n['title_drag_handle']); ?>"></span>
                        <div style="flex: 1;">
                            <input type="text" class="qpe-spec-key widefat" value="<?php echo esc_attr($spec['key']); ?>" list="qpe-global-attrs-list" placeholder="<?php echo esc_attr($i18n['modal_spec_name_ph']); ?>" style="border-radius: 8px;" />
                        </div>
                        <div style="flex: 2; display:flex; align-items:center; gap:6px;">
                            <input type="text" class="qpe-spec-val widefat" value="<?php echo esc_attr($spec['val']); ?>" placeholder="<?php echo esc_attr($i18n['modal_spec_val_ph']); ?>" style="flex: 1; border-radius: 8px;" />
                            <button type="button" class="button button-secondary qpe-magic-color-btn" title="<?php echo esc_attr($i18n['color_picker_btn_tip']); ?>" style="<?php echo $is_color ? '' : 'display:none;'; ?> padding:0 8px; height:32px; line-height:30px;">&#127912;</button>
                        </div>
                        <div style="display:flex; gap:6px; align-items:center;">
                            <label style="font-size: 11px; display: flex; align-items: center; gap: 3px; cursor: pointer;">
                                <input type="checkbox" class="qpe-spec-variation" value="yes" <?php checked($is_var, true); ?> style="border-radius: 4px;" />
                                <?php echo esc_html($i18n['lbl_variable_cb']); ?>
                            </label>
                            <button type="button" class="button button-secondary qpe-spec-move-up" title="<?php echo esc_attr($i18n['title_move_up']); ?>" style="border-radius: 6px;">&#9650;</button>
                            <button type="button" class="button button-secondary qpe-spec-move-down" title="<?php echo esc_attr($i18n['title_move_down']); ?>" style="border-radius: 6px;">&#9660;</button>
                            <button type="button" class="qpe-remove-spec-btn" title="<?php echo esc_attr($i18n['title_remove_row']); ?>" style="border-radius: 6px;">&times;</button>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>

            <datalist id="qpe-global-attrs-list">
                <?php if (!empty($global_wc_attributes)) : foreach ($global_wc_attributes as $ga) : ?>
                    <option value="<?php echo esc_attr($ga->attribute_label); ?>"><?php echo esc_html($ga->attribute_label); ?> (WooCommerce Global)</option>
                <?php endforeach; endif; ?>
            </datalist>
        </div>

        <!-- TAB 5: VARIATIONS -->
        <div id="tab-variations" class="qpe-modal-tab-content" style="padding-bottom: 60px;">
            <div style="background: #f1f5f9; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; display: flex; gap: 10px; align-items: center; border: 1px solid #e2e8f0; flex-wrap: wrap;">
                <span style="font-size: 12px; font-weight: 600; color: #334155;"><?php echo esc_html($i18n['var_bulk_price_lbl']); ?></span>
                <input type="text" id="qpe-var-bulk-reg-price" class="qpe-formatted-price widefat" placeholder="<?php echo esc_attr($i18n['col_regprice']); ?>" style="width: 120px; height: 32px !important; border-radius: 8px;" />
                <input type="text" id="qpe-var-bulk-sale-price" class="qpe-formatted-price widefat" placeholder="<?php echo esc_attr($i18n['col_saleprice']); ?>" style="width: 120px; height: 32px !important; border-radius: 8px;" />
                <button type="button" class="button button-secondary" id="qpe-apply-var-bulk-price-btn" style="height: 32px; line-height: 30px; font-size: 11px; border-radius: 8px; font-weight: bold;"><?php echo esc_html($i18n['var_apply_prices_btn']); ?></button>
            </div>

            <div class="qpe-variations-wrapper">
                <div class="qpe-variation-toolbar">
                    <div style="font-size: 13px; color: #64748b; font-style: italic;">
                        <span class="qpe-var-count"><?php echo absint(count($existing_variations)); ?></span> <?php echo esc_html($i18n['var_count_lbl']); ?>
                    </div>

                    <div class="qpe-var-toolbar-actions">
                        <select id="qpe-var-bulk-action-select">
                            <option value=""><?php echo esc_html($i18n['var_bulk_actions']); ?></option>
                            <option value="delete_all"><?php echo esc_html($i18n['var_delete_all']); ?></option>
                        </select>
                        <button type="button" class="button qpe-add-variation-manual-btn" style="background: #f8fafc; color: #2563eb; border-color: #cbd5e1; font-weight: bold;"><?php echo esc_html($i18n['var_add_manual_btn']); ?></button>
                        <button type="button" class="button button-primary" id="qpe-generate-variations-btn" style="background: #2563eb !important; color: #ffffff !important; border-color: #2563eb !important; font-weight: bold; box-shadow: none !important;"><?php echo esc_html($i18n['var_auto_generate_btn']); ?></button>
                    </div>
                </div>

                <div class="qpe-variations-list" id="qpe-variations-list-container">
                    <?php if (!empty($existing_variations)) : foreach ($existing_variations as $v) :
                        $v_id = absint($v['id']);
                        ?>
                        <div class="qpe-variation-row-wrapper" style="border-bottom: 1px solid #e2e8f0; background: #fff;">
                            <div class="qpe-variation-row" style="display: flex; justify-content: space-between; align-items: center; padding: 14px 16px;">
                                <div class="qpe-var-controls" style="display:flex; gap:15px; align-items:center;">
                                    <span class="dashicons dashicons-menu qpe-drag-handle" title="<?php echo esc_attr($i18n['title_drag_handle']); ?>" style="color:#94a3b8; cursor:grab;"></span>
                                    <a href="#remove" class="qpe-var-delete" style="color:#dc2626; text-decoration:none; font-size:13px; font-weight:500;"><?php echo esc_html($i18n['var_remove']); ?></a>
                                    <a href="#toggle" class="qpe-var-edit" style="color:#2563eb; text-decoration:none; font-size:13px; font-weight:500;"><?php echo esc_html($i18n['var_collapse_expand']); ?></a>
                                </div>

                                <div class="qpe-var-selects" style="display:flex; gap:10px; flex:1; justify-content:flex-end; padding:0 20px; flex-wrap:wrap;">
                                    <?php foreach ($specs as $spec) :
                                        if (!isset($spec['variation']) || $spec['variation'] !== 'yes') {
                                            continue;
                                        }
                                        $attr_key     = $spec['key'];
                                        $options      = preg_split('/[|،,]/u', $spec['val']);
                                        $selected_val = '';
                                        $attr_slug    = sanitize_title($attr_key);

                                        foreach ((array) $v['attributes'] as $v_attr_k => $v_attr_v) {
                                            if (strpos($v_attr_k, $attr_slug) !== false || urldecode($v_attr_k) === 'attribute_' . $attr_key || urldecode($v_attr_k) === 'attribute_pa_' . $attr_slug) {
                                                $selected_val = $v_attr_v;
                                                break;
                                            }
                                        }
                                        if ($selected_val === '' && count($specs) === 1) {
                                            $selected_val = $v['attr_val'];
                                        }
                                        ?>
                                        <select data-attr-key="<?php echo esc_attr($attr_key); ?>" style="width:140px; height:32px!important; font-size:12px!important; border-radius:6px!important;">
                                            <option value=""><?php echo esc_html(sprintf($i18n['select_attr_ph'], $attr_key)); ?></option>
                                            <?php foreach ($options as $opt) :
                                                $opt_clean = trim((string) $opt);
                                                if ($opt_clean === '') {
                                                    continue;
                                                }
                                                $sel_clean = urldecode(mb_strtolower(trim((string) $selected_val)));
                                                $opt_lower = urldecode(mb_strtolower($opt_clean));
                                                $is_sel    = ($sel_clean === $opt_lower || $selected_val === $opt_clean || sanitize_title($selected_val) === sanitize_title($opt_clean));
                                                ?>
                                                <option value="<?php echo esc_attr($opt_clean); ?>" <?php selected($is_sel, true); ?>><?php echo esc_html($opt_clean); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php endforeach; ?>
                                </div>

                                <div class="qpe-var-id" style="font-weight:bold; color:#0f172a; width:60px; text-align:end; font-size:14px;">#<?php echo absint($v_id); ?></div>
                            </div>

                            <div class="qpe-var-edit-panel" style="display:block; padding:16px; background:#f8fafc; border-top:1px dashed #cbd5e1;">
                                <div class="qpe-var-fields-grid">
                                    <div class="qpe-img-box-wrap" style="width:48px; height:48px; border-radius: 8px; position:relative;" title="<?php echo esc_attr($i18n['modal_change_img']); ?>">
                                        <img class="qpe-var-img-preview" src="<?php echo esc_url($v['image_url']); ?>" alt="" style="width:100%; height:100%; object-fit:cover; border-radius:8px; cursor:pointer; border:1px solid #cbd5e1;" />
                                        <input type="hidden" class="qpe-var-img-id" value="<?php echo absint($v['image_id']); ?>" />
                                        <button type="button" class="qpe-remove-img-cross qpe-remove-var-img-btn" title="<?php echo esc_attr($i18n['var_remove']); ?>" style="<?php echo !empty($v['image_id']) ? 'display:block;' : 'display:none;'; ?>">&times;</button>
                                    </div>
                                    <div>
                                        <label style="font-size:10px; color:#64748b; display:block;"><?php echo esc_html($i18n['col_regprice']); ?> (<?php echo wp_kses_post($currency_unit); ?>)</label>
                                        <input type="text" class="qpe-var-reg-price qpe-formatted-price widefat" value="<?php echo esc_attr(qgpe_format_price($v['reg_price'])); ?>" style="border-radius: 8px;" />
                                    </div>
                                    <div>
                                        <label style="font-size:10px; color:#64748b; display:block;"><?php echo esc_html($i18n['col_saleprice']); ?> (<?php echo wp_kses_post($currency_unit); ?>)</label>
                                        <input type="text" class="qpe-var-sale-price qpe-formatted-price widefat" value="<?php echo esc_attr(qgpe_format_price($v['sale_price'])); ?>" style="border-radius: 8px;" />
                                    </div>
                                    <div>
                                        <label style="font-size:10px; color:#64748b; display:block;"><?php echo esc_html($i18n['col_sku']); ?></label>
                                        <input type="text" class="qpe-var-sku widefat" value="<?php echo esc_attr($v['sku']); ?>" style="border-radius: 8px;" />
                                    </div>
                                    <div>
                                        <label style="font-size:10px; color:#64748b; display:block;"><?php echo esc_html($i18n['col_stock']); ?></label>
                                        <input type="number" class="qpe-var-stock widefat" value="<?php echo esc_attr($v['stock']); ?>" placeholder="0" style="border-radius: 8px;" />
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; else : ?>
                        <p id="qpe-no-vars-msg" style="text-align:center; color:#64748b; padding:20px; font-size:12px;"><?php echo esc_html($i18n['var_no_vars_msg']); ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <template id="qpe-manual-row-template">
                <div class="qpe-variation-row-wrapper" style="border-bottom: 1px solid #e2e8f0; background: #fff; display:none;">
                    <div class="qpe-variation-row" style="display: flex; justify-content: space-between; align-items: center; padding: 14px 16px;">
                        <div class="qpe-var-controls" style="display:flex; gap:15px; align-items:center;">
                            <span class="dashicons dashicons-menu qpe-drag-handle" title="<?php echo esc_attr($i18n['title_drag_handle']); ?>" style="color:#94a3b8; cursor:grab;"></span>
                            <a href="#remove" class="qpe-var-delete" style="color:#dc2626; text-decoration:none; font-size:13px; font-weight:500;"><?php echo esc_html($i18n['var_remove']); ?></a>
                            <a href="#toggle" class="qpe-var-edit" style="color:#2563eb; text-decoration:none; font-size:13px; font-weight:500;"><?php echo esc_html($i18n['var_collapse_expand']); ?></a>
                        </div>
                        <div class="qpe-var-selects" style="display:flex; gap:10px; flex:1; justify-content:flex-end; padding:0 20px; flex-wrap:wrap;"></div>
                        <div class="qpe-var-id" style="font-weight:bold; color:#0f172a; width:60px; text-align:end; font-size:14px;">#New</div>
                    </div>
                    <div class="qpe-var-edit-panel" style="display:block; padding:16px; background:#f8fafc; border-top:1px dashed #cbd5e1;">
                        <div class="qpe-var-fields-grid">
                            <div class="qpe-img-box-wrap" style="width:48px; height:48px; border-radius: 8px; position:relative;">
                                <img class="qpe-var-img-preview" src="<?php echo esc_url($main_img_url); ?>" alt="" style="width:100%; height:100%; object-fit:cover; border-radius:8px; cursor:pointer; border:1px solid #cbd5e1;" title="<?php echo esc_attr($i18n['modal_change_img']); ?>" />
                                <input type="hidden" class="qpe-var-img-id" value="0" />
                                <button type="button" class="qpe-remove-img-cross qpe-remove-var-img-btn" style="display:none;" title="<?php echo esc_attr($i18n['var_remove']); ?>">&times;</button>
                            </div>
                            <div>
                                <label style="font-size:10px; color:#64748b; display:block;"><?php echo esc_html($i18n['col_regprice']); ?> (<?php echo wp_kses_post($currency_unit); ?>)</label>
                                <input type="text" class="qpe-var-reg-price qpe-formatted-price widefat" style="border-radius: 8px;" />
                            </div>
                            <div>
                                <label style="font-size:10px; color:#64748b; display:block;"><?php echo esc_html($i18n['col_saleprice']); ?> (<?php echo wp_kses_post($currency_unit); ?>)</label>
                                <input type="text" class="qpe-var-sale-price qpe-formatted-price widefat" style="border-radius: 8px;" />
                            </div>
                            <div>
                                <label style="font-size:10px; color:#64748b; display:block;"><?php echo esc_html($i18n['col_sku']); ?></label>
                                <input type="text" class="qpe-var-sku widefat" style="border-radius: 8px;" />
                            </div>
                            <div>
                                <label style="font-size:10px; color:#64748b; display:block;"><?php echo esc_html($i18n['col_stock']); ?></label>
                                <input type="number" class="qpe-var-stock widefat" placeholder="0" style="border-radius: 8px;" />
                            </div>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <!-- TAB 6: DESCRIPTIONS & REVIEWS -->
        <div id="tab-descriptions" class="qpe-modal-tab-content" style="padding-bottom: 40px;">
            <div class="qpe-form-row-full" style="margin-bottom:12px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
                <div class="qpe-form-group" style="flex-direction:row; align-items:center; gap:8px;">
                    <input type="checkbox" id="qpe-modal-reviews" value="yes" <?php checked($reviews_allowed, true); ?> style="border-radius: 4px;" />
                    <label for="qpe-modal-reviews" style="margin:0; cursor:pointer; font-weight:600;"><?php echo esc_html($i18n['modal_reviews_lbl']); ?></label>
                </div>
                <button type="button" class="qgpe-ai-field-btn qgpe-ai-field-btn-md" data-ai-field="all_copy">
                    ✨ <?php echo esc_html(!empty($i18n['v3_ai_gen_all_copy']) ? $i18n['v3_ai_gen_all_copy'] : __('AI Generate All Copy', 'quickgrid-product-editor')); ?>
                </button>
            </div>

            <hr class="qpe-divider" />

            <div class="qpe-form-row-full">
                <div class="qpe-form-group">
                    <div class="qgpe-label-with-ai">
                        <label style="font-weight: 600; margin: 0; color: #1e293b;"><?php echo esc_html($i18n['modal_short_desc']); ?></label>
                        <button type="button" class="qgpe-ai-field-btn" data-ai-field="short_desc" title="<?php esc_attr_e('Write short description with AI', 'quickgrid-product-editor'); ?>">✨ <?php echo esc_html(!empty($i18n['v3_ai_suggest']) ? $i18n['v3_ai_suggest'] : __('AI Suggest', 'quickgrid-product-editor')); ?></button>
                    </div>
                    <textarea id="qpe-modal-short-desc" name="qgpe_modal_short_desc" rows="4" class="widefat qpe-modal-short-desc-field" style="border-radius: 8px; padding: 10px; font-family: inherit; font-size: 13px; border-color: #cbd5e1;"><?php echo esc_textarea($product ? $product->get_short_description() : ''); ?></textarea>
                </div>
            </div>

            <div class="qpe-form-row-full" style="margin-top:15px;">
                <div class="qpe-form-group">
                    <div class="qgpe-label-with-ai">
                        <label style="font-weight: 600; margin: 0; color: #1e293b;"><?php echo esc_html($i18n['modal_full_desc']); ?></label>
                        <button type="button" class="qgpe-ai-field-btn" data-ai-field="full_desc" title="<?php esc_attr_e('Write SEO-ready product description with AI', 'quickgrid-product-editor'); ?>">✨ <?php echo esc_html(!empty($i18n['v3_ai_suggest']) ? $i18n['v3_ai_suggest'] : __('AI Suggest', 'quickgrid-product-editor')); ?></button>
                    </div>
                    <textarea id="qpe-modal-full-desc" name="qgpe_modal_full_desc" rows="8" class="widefat qpe-modal-full-desc-field" style="border-radius: 8px; padding: 10px; font-family: inherit; font-size: 13px; border-color: #cbd5e1;"><?php echo esc_textarea($product ? $product->get_description() : ''); ?></textarea>
                </div>
            </div>
        </div>

        <?php do_action('qgpe_modal_extra_panels', $product, $product_id, $permalink, $i18n); ?>
    </div>
    <?php
    wp_send_json_success(ob_get_clean());
}
