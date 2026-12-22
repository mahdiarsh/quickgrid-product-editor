<?php
/**
 * Core Bootstrap Loader (Free Edition)
 *
 * Loads all Free Core modules and fires `qgpe_core_loaded` so standalone add-ons
 * such as QuickGrid Pro can extend the editor cleanly via standard WordPress hooks.
 *
 * @package QuickGrid_Product_Editor
 */

if (!defined('ABSPATH')) {
    exit;
}

// Free Core modules
require_once QGPE_PLUGIN_DIR . 'includes/i18n.php';
require_once QGPE_PLUGIN_DIR . 'includes/jalali-date.php';
require_once QGPE_PLUGIN_DIR . 'includes/query-builder.php';
require_once QGPE_PLUGIN_DIR . 'includes/change-log.php';
require_once QGPE_PLUGIN_DIR . 'includes/admin-pages.php';
require_once QGPE_PLUGIN_DIR . 'includes/csv-handler.php';
require_once QGPE_PLUGIN_DIR . 'includes/ajax-table.php';
require_once QGPE_PLUGIN_DIR . 'includes/ajax-modal.php';
require_once QGPE_PLUGIN_DIR . 'includes/ajax-save.php';
require_once QGPE_PLUGIN_DIR . 'includes/bulk-basic.php';
require_once QGPE_PLUGIN_DIR . 'includes/barcode-sku-labels.php';
require_once QGPE_PLUGIN_DIR . 'includes/mcp-server.php';
require_once QGPE_PLUGIN_DIR . 'includes/ai-assistant.php';
require_once QGPE_PLUGIN_DIR . 'includes/v3-enhancements.php';

// Admin menu, assets & AJAX endpoints
add_action('admin_menu', 'quickgrid_unified_admin_menu');
add_action('admin_enqueue_scripts', 'qgpe_enqueue_admin_assets');
add_action('wp_ajax_qgpe_save_product_specs', 'qgpe_save_product_specs_native_fix');

/**
 * Fires after all QuickGrid Free Core modules are loaded.
 * Add-ons (such as QuickGrid Pro) should hook here to register extensions.
 */
do_action('qgpe_core_loaded');
