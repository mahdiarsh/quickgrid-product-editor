<?php
/**
 * QuickGrid v3.0 Core Enhancements (Free Edition)
 *
 * Adds:
 * - Live Bulk Price Preview (dry-run diff table with red steep-drop warnings before applying)
 * - Relative Sale Price (Sale = Regular - X% / Flat)
 * - Binded Editing toolbar toggle (edit one cell -> propagate across all checked rows)
 * - Saved Column & Filter Profiles (per-user presets)
 * - Bulk Set / Clear Featured Image
 * - Tax Status, Tax Class & Allow Backorders inline spreadsheet columns
 *
 * @package QuickGrid_Product_Editor
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ==========================================================================
   1. TAX STATUS, TAX CLASS & ALLOW BACKORDERS COLUMNS (VIA EXISTING HOOKS)
   ========================================================================== */

add_action('qgpe_table_col_togglers', 'qgpe_v3_render_extra_col_togglers', 12, 1);
function qgpe_v3_render_extra_col_togglers($i18n) {
    $l_ts = !empty($i18n['v3_col_tax_status']) ? $i18n['v3_col_tax_status'] : __('Tax Status', 'quickgrid-product-editor');
    $l_tc = !empty($i18n['v3_col_tax_class']) ? $i18n['v3_col_tax_class'] : __('Tax Class', 'quickgrid-product-editor');
    $l_bo = !empty($i18n['v3_col_backorders']) ? $i18n['v3_col_backorders'] : __('Allow Backorders', 'quickgrid-product-editor');
    ?>
    <label><input type="checkbox" class="qpe-col-toggler" data-target="col-tax-status" /> <?php echo esc_html($l_ts); ?></label>
    <label><input type="checkbox" class="qpe-col-toggler" data-target="col-tax-class" /> <?php echo esc_html($l_tc); ?></label>
    <label><input type="checkbox" class="qpe-col-toggler" data-target="col-backorders" /> <?php echo esc_html($l_bo); ?></label>
    <?php
}

add_action('qgpe_table_header_cols', 'qgpe_v3_render_extra_header_cols', 12, 1);
function qgpe_v3_render_extra_header_cols($i18n) {
    $l_ts = !empty($i18n['v3_col_tax_status']) ? $i18n['v3_col_tax_status'] : __('Tax Status', 'quickgrid-product-editor');
    $l_tc = !empty($i18n['v3_col_tax_class']) ? $i18n['v3_col_tax_class'] : __('Tax Class', 'quickgrid-product-editor');
    $l_bo = !empty($i18n['v3_col_backorders']) ? $i18n['v3_col_backorders'] : __('Backorders', 'quickgrid-product-editor');
    ?>
    <th data-col="taxstatus" class="col-tax-status" style="width: 112px; display: none;"><?php echo esc_html($l_ts); ?></th>
    <th data-col="taxclass" class="col-tax-class" style="width: 118px; display: none;"><?php echo esc_html($l_tc); ?></th>
    <th data-col="backorders" class="col-backorders" style="width: 122px; display: none;"><?php echo esc_html($l_bo); ?></th>
    <?php
}

add_action('qgpe_table_extra_row_cells', 'qgpe_v3_render_extra_row_cells', 12, 2);
function qgpe_v3_render_extra_row_cells($product, $i18n) {
    if (!$product instanceof WC_Product) {
        return;
    }

    static $tax_classes = null;
    if ($tax_classes === null) {
        $tax_classes = array('' => __('Standard', 'quickgrid-product-editor'));
        if (class_exists('WC_Tax')) {
            foreach (WC_Tax::get_tax_classes() as $tc_name) {
                $tax_classes[sanitize_title($tc_name)] = $tc_name;
            }
        }
    }

    $tax_status = $product->get_tax_status();
    $tax_class  = $product->get_tax_class();
    $backorders = $product->get_backorders();
    $is_var     = $product->is_type('variable');
    ?>
    <td class="col-tax-status" style="display: none;">
        <select class="qpe-tax-status widefat" style="border-radius: 8px;">
            <option value="taxable" <?php selected($tax_status, 'taxable'); ?>><?php esc_html_e('Taxable', 'quickgrid-product-editor'); ?></option>
            <option value="shipping" <?php selected($tax_status, 'shipping'); ?>><?php esc_html_e('Shipping only', 'quickgrid-product-editor'); ?></option>
            <option value="none" <?php selected($tax_status, 'none'); ?>><?php esc_html_e('None', 'quickgrid-product-editor'); ?></option>
        </select>
    </td>
    <td class="col-tax-class" style="display: none;">
        <select class="qpe-tax-class widefat" style="border-radius: 8px;">
            <?php foreach ($tax_classes as $slug => $label) : ?>
                <option value="<?php echo esc_attr($slug); ?>" <?php selected($tax_class, $slug); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </select>
    </td>
    <td class="col-backorders" style="display: none;">
        <?php if ($is_var) : ?>
            <span style="font-size:11px; color:#94a3b8; display:block; text-align:center;">&mdash;</span>
        <?php else : ?>
            <select class="qpe-backorders widefat" style="border-radius: 8px;">
                <option value="no" <?php selected($backorders, 'no'); ?>><?php esc_html_e('Do not allow', 'quickgrid-product-editor'); ?></option>
                <option value="notify" <?php selected($backorders, 'notify'); ?>><?php esc_html_e('Allow, notify', 'quickgrid-product-editor'); ?></option>
                <option value="yes" <?php selected($backorders, 'yes'); ?>><?php esc_html_e('Allow', 'quickgrid-product-editor'); ?></option>
            </select>
        <?php endif; ?>
    </td>
    <?php
}

/* ==========================================================================
   2. RELATIVE SALE PRICE OPTION (FREE ONLY; PRO HAS SALE_FROM_REGULAR)
   ========================================================================== */

add_action('qgpe_bulk_price_extra_actions', 'qgpe_v3_add_relative_sale_option', 5, 1);
function qgpe_v3_add_relative_sale_option($i18n) {
    if (function_exists('qgpe_is_pro_active') && qgpe_is_pro_active()) {
        return;
    }
    $lbl = !empty($i18n['v3_rel_sale_opt']) ? $i18n['v3_rel_sale_opt'] : __('Set Sale = Regular − X (Relative Discount)', 'quickgrid-product-editor');
    echo '<option value="sale_from_regular">' . esc_html($lbl) . '</option>';
}
