<?php

/**
 * Plugin Name:       QuickGrid – Quick & Bulk Product Editor for WooCommerce
 * Plugin URI:        https://www.vdpman.com/
 * Description:       Fast inline & full-modal quick product editor for WooCommerce with bulk price updates, UTF-8 CSV import/export, Jalali & Gregorian calendar, change history, and 14 built-in languages.
 * Version:           3.0.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * WC requires at least: 7.0
 * WC tested up to:   10.0
 * Author:            Mahdiyar Shabpiray
 * Author URI:        https://profiles.wordpress.org/mahdiyarshabpiray/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       quickgrid-product-editor
 * Domain Path:       /languages
 *
 * @package QuickGrid_Product_Editor
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( function_exists( 'bqpefw_fs' ) ) {
    bqpefw_fs()->set_basename( false, __FILE__ );
} else {
    if ( !function_exists( 'bqpefw_fs' ) ) {
        /**
         * Create a helper function for easy Freemius SDK access.
         *
         * @return Freemius
         */
        function bqpefw_fs() {
            global $bqpefw_fs;
            if ( !isset( $bqpefw_fs ) ) {
                require_once dirname( __FILE__ ) . '/vendor/freemius/start.php';
                $bqpefw_fs = fs_dynamic_init( array(
                    'id'               => '47167',
                    'slug'             => 'quickgrid-product-editor',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_f498c47b78238c8f2df541f851d98',
                    'is_premium'       => false,
                    'premium_suffix'   => 'Pro',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'trial'            => array(
                        'days'               => 7,
                        'is_require_payment' => false,
                    ),
                    'menu'             => array(
                        'slug'    => 'quickgrid-main',
                        'support' => false,
                    ),
                    'is_live'          => true,
                ) );
            }
            return $bqpefw_fs;
        }

        // Init Freemius.
        bqpefw_fs();
        // Prevent activation redirect so clean/offline WordPress environments activate instantaneously without redirecting to missing WooCommerce menus.
        bqpefw_fs()->add_filter( 'redirect_on_activation', '__return_false' );
        // Signal that SDK was initiated.
        do_action( 'bqpefw_fs_loaded' );
    }
    /**
     * Freemius-compatible uninstall cleanup (replaces uninstall.php so Freemius tracks uninstall events).
     */
    function bqpefw_fs_uninstall_cleanup() {
        wp_clear_scheduled_hook( 'qgpe_daily_log_retention_cron' );
        wp_clear_scheduled_hook( 'qgpe_daily_log_retention_event' );
        if ( get_option( 'qgpe_delete_data_on_uninstall', 'no' ) !== 'yes' ) {
            return;
        }
        global $wpdb;
        $qgpe_options = array(
            '_qgpe_plugin_language',
            '_qgpe_plugin_currency',
            '_qgpe_preset_specs',
            '_qgpe_changelog_db_version',
            '_qgpe_max_log_records',
            '_qgpe_log_retention_days',
            'qgpe_enable_post_seo_module',
            'qgpe_enable_sitemap_module',
            'qgpe_enable_seo_frontend',
            'qgpe_enable_color_swatches',
            'qgpe_enable_sale_timer_tab',
            'qgpe_enable_price_updated_badge',
            'qgpe_price_badge_position',
            'qgpe_price_badge_label',
            'qgpe_price_badge_fallback_modified',
            'qgpe_enable_empty_price_text',
            'qgpe_empty_price_label',
            'qgpe_empty_price_include_zero',
            'qgpe_custom_meta_fields',
            'qgpe_seo_smart_title',
            'qgpe_seo_max_title_len',
            'qgpe_seo_auto_metadesc',
            'qgpe_seo_auto_img_alt',
            'qgpe_seo_title_sep',
            'qgpe_seo_product_title_tpl',
            'qgpe_seo_post_title_tpl',
            'qgpe_seo_local_enable',
            'qgpe_seo_entity_type',
            'qgpe_seo_brand_name',
            'qgpe_seo_brand_alt_name',
            'qgpe_seo_brand_desc',
            'qgpe_seo_brand_logo',
            'qgpe_seo_local_phone',
            'qgpe_seo_local_email',
            'qgpe_seo_local_street',
            'qgpe_seo_local_city',
            'qgpe_seo_local_region',
            'qgpe_seo_local_postal',
            'qgpe_seo_local_country',
            'qgpe_seo_local_lat',
            'qgpe_seo_local_lng',
            'qgpe_seo_local_hours',
            'qgpe_seo_local_price_range',
            'qgpe_seo_local_socials',
            'qgpe_push_outofstock_bottom',
            'qgpe_enable_eu_omnibus',
            'qgpe_eu_omnibus_days',
            'qgpe_eu_omnibus_position',
            'qgpe_eu_omnibus_label',
            'qgpe_eu_omnibus_only_sale',
            'qgpe_google_feed_token',
            '_qgpe_snapshots_db_version',
            'qgpe_delete_data_on_uninstall',
            'qgpe_mcp_enabled',
            'qgpe_mcp_token_hash',
            'qgpe_mcp_token_prefix',
            'qgpe_mcp_token_user_id',
            'qgpe_mcp_token_created',
            'qgpe_ai_provider',
            'qgpe_ai_model',
            'qgpe_ai_api_key',
            'qgpe_ai_custom_url',
            'qgpe_ai_language',
            'qgpe_ai_tone',
            'qgpe_pro_scheduled_campaigns'
        );
        foreach ( $qgpe_options as $option_name ) {
            delete_option( $option_name );
        }
        $table_name = $wpdb->prefix . 'qgpe_change_log';
        $wpdb->query( "DROP TABLE IF EXISTS `{$table_name}`" );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $snapshots_table = $wpdb->prefix . 'qgpe_snapshots';
        $wpdb->query( "DROP TABLE IF EXISTS `{$snapshots_table}`" );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    bqpefw_fs()->add_action( 'after_uninstall', 'bqpefw_fs_uninstall_cleanup' );
    // Plugin Constants
    define( 'QGPE_VERSION', '3.0.2' );
    define( 'QGPE_PLUGIN_FILE', __FILE__ );
    define( 'QGPE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
    define( 'QGPE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
    /**
     * Lazily retrieve the Pro upgrade URL without invoking Freemius during plugin bootstrap/activation.
     *
     * @return string
     */
    function qgpe_get_pro_url() {
        if ( function_exists( 'bqpefw_fs' ) ) {
            return bqpefw_fs()->get_upgrade_url();
        }
        return admin_url( 'admin.php?page=quickgrid-pro' );
    }

    /**
     * Helper: Check whether QuickGrid Pro features are active and licensed.
     *
     * @return bool
     */
    function qgpe_is_pro_active() {
        return (bool) apply_filters( 'qgpe_is_pro_active', defined( 'QGPE_PRO_VERSION' ) );
    }

    /**
     * Declare WooCommerce High-Performance Order Storage (HPOS) & Blocks compatibility.
     */
    add_action( 'before_woocommerce_init', function () {
        if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
        }
    } );
    // WordPress.org automatically loads plugin translations since WP 4.6.
    /**
     * Activation hook: initialize the Change History table safely.
     */
    register_activation_hook( __FILE__, 'qgpe_plugin_activate' );
    function qgpe_plugin_activate() {
        require_once QGPE_PLUGIN_DIR . 'includes/change-log.php';
        if ( function_exists( 'qgpe_create_change_log_table' ) ) {
            qgpe_create_change_log_table();
        }
        do_action( 'qgpe_plugin_activated' );
    }

    register_deactivation_hook( __FILE__, 'qgpe_plugin_deactivate' );
    function qgpe_plugin_deactivate() {
        wp_clear_scheduled_hook( 'qgpe_daily_log_retention_cron' );
        do_action( 'qgpe_plugin_deactivated' );
    }

    /**
     * Add Settings & Upgrade to Pro links on the Installed Plugins screen.
     *
     * @param array<int, string> $links Existing plugin action links.
     * @return array<int, string>
     */
    add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'qgpe_plugin_action_links' );
    function qgpe_plugin_action_links(  $links  ) {
        $is_fa = function_exists( 'qgpe_get_resolved_language' ) && qgpe_get_resolved_language() === 'fa_IR';
        $settings_lbl = ( $is_fa ? 'تنظیمات' : __( 'Settings', 'quickgrid-product-editor' ) );
        $custom = array('<a href="' . esc_url( admin_url( 'admin.php?page=quickgrid-settings' ) ) . '">' . esc_html( $settings_lbl ) . '</a>');
        if ( !qgpe_is_pro_active() ) {
            $pro_lbl = ( $is_fa ? 'ارتقاء به نسخه Pro' : __( 'Go Pro', 'quickgrid-product-editor' ) );
            $custom[] = '<a href="' . esc_url( admin_url( 'admin.php?page=quickgrid-pro' ) ) . '" style="color:#16a34a;font-weight:700;">' . esc_html( $pro_lbl ) . '</a>';
        }
        return array_merge( $custom, $links );
    }

    /**
     * Admin notice when WooCommerce is not active.
     */
    function qgpe_missing_woocommerce_notice() {
        if ( !current_user_can( 'activate_plugins' ) ) {
            return;
        }
        echo '<div class="notice notice-error"><p>';
        echo esc_html__( 'QuickGrid – Quick & Bulk Product Editor for WooCommerce requires WooCommerce to be installed and active.', 'quickgrid-product-editor' );
        echo '</p></div>';
    }

    /**
     * Bootstrap the plugin after all plugins have loaded.
     */
    add_action( 'plugins_loaded', 'qgpe_bootstrap_plugin', 20 );
    function qgpe_bootstrap_plugin() {
        if ( !class_exists( 'WooCommerce' ) ) {
            add_action( 'admin_notices', 'qgpe_missing_woocommerce_notice' );
            return;
        }
        require_once QGPE_PLUGIN_DIR . 'includes/core-loader.php';
    }

    /**
     * Register the unified QuickGrid admin menu.
     */
    function quickgrid_unified_admin_menu() {
        $i18n = qgpe_get_i18n_strings();
        $menu_title = ( !empty( $i18n['menu_main_title'] ) ? $i18n['menu_main_title'] : 'QuickGrid' );
        add_menu_page(
            $i18n['page_title'],
            $menu_title,
            'manage_woocommerce',
            'quickgrid-main',
            'qgpe_render_admin_page',
            'dashicons-superhero',
            55
        );
        add_submenu_page(
            'quickgrid-main',
            $i18n['page_title'],
            $i18n['menu_quick_editor'],
            'manage_woocommerce',
            'quickgrid-main',
            'qgpe_render_admin_page'
        );
        /**
         * Allow add-ons (such as QuickGrid Pro) to register additional submenu pages.
         *
         * @param array<string, mixed> $i18n Localized strings dictionary.
         */
        do_action( 'qgpe_admin_submenu', $i18n );
        add_submenu_page(
            'quickgrid-main',
            $i18n['history_page_title'],
            $i18n['history_menu'],
            'manage_woocommerce',
            'quickgrid-history',
            'qgpe_render_history_page'
        );
        add_submenu_page(
            'quickgrid-main',
            $i18n['settings_title'],
            $i18n['settings_menu'],
            'manage_woocommerce',
            'quickgrid-settings',
            'qgpe_render_settings_page'
        );
        if ( !qgpe_is_pro_active() ) {
            $is_fa = function_exists( 'qgpe_get_resolved_language' ) && qgpe_get_resolved_language() === 'fa_IR';
            $pro_menu = ( $is_fa ? 'نسخه حرفه‌ای (Pro)' : __( 'Upgrade to Pro', 'quickgrid-product-editor' ) );
            add_submenu_page(
                'quickgrid-main',
                $pro_menu,
                '<span style="color:#4ade80;font-weight:700;">&#9733; ' . esc_html( $pro_menu ) . '</span>',
                'manage_woocommerce',
                'quickgrid-pro',
                'qgpe_render_upgrade_pro_page'
            );
        }
    }

    /**
     * Enqueue admin scripts and styles strictly on QuickGrid plugin pages.
     *
     * @param string $hook Current admin page hook suffix.
     */
    function qgpe_enqueue_admin_assets(  $hook  ) {
        if ( strpos( (string) $hook, 'quickgrid' ) === false ) {
            return;
        }
        wp_enqueue_media();
        wp_enqueue_editor();
        wp_enqueue_script( 'jquery-ui-sortable' );
        wp_enqueue_script( 'jquery-ui-resizable' );
        wp_enqueue_style(
            'qgpe-admin-style',
            QGPE_PLUGIN_URL . 'assets/css/quickgrid-style.css',
            array(),
            QGPE_VERSION
        );
        $js_dir = QGPE_PLUGIN_URL . 'assets/js/';
        wp_enqueue_script(
            'qgpe-utils',
            $js_dir . 'qpe-utils.js',
            array('jquery'),
            QGPE_VERSION,
            true
        );
        wp_enqueue_script(
            'qgpe-history',
            $js_dir . 'qpe-history.js',
            array('qgpe-utils'),
            QGPE_VERSION,
            true
        );
        wp_enqueue_script(
            'qgpe-table',
            $js_dir . 'qpe-table.js',
            array('qgpe-history', 'jquery-ui-resizable'),
            QGPE_VERSION,
            true
        );
        wp_enqueue_script(
            'qgpe-actions',
            $js_dir . 'qpe-actions.js',
            array('qgpe-table'),
            QGPE_VERSION,
            true
        );
        /**
         * Allow add-ons (such as QuickGrid Pro) to enqueue Pro scripts before modal/quick-add.
         *
         * @param string $hook Current admin page hook suffix.
         */
        do_action( 'qgpe_enqueue_admin_assets', $hook );
        if ( !qgpe_is_pro_active() ) {
            wp_enqueue_script(
                'qgpe-bulk-free',
                $js_dir . 'qpe-bulk-free.js',
                array('qgpe-actions'),
                QGPE_VERSION,
                true
            );
        }
        $modal_deps = ( qgpe_is_pro_active() ? array('qgpe-actions', 'jquery-ui-sortable') : array('qgpe-bulk-free', 'jquery-ui-sortable') );
        wp_enqueue_script(
            'qgpe-modal',
            $js_dir . 'qpe-modal.js',
            $modal_deps,
            QGPE_VERSION,
            true
        );
        wp_enqueue_script(
            'qgpe-quick-add',
            $js_dir . 'qpe-quick-add.js',
            array('qgpe-modal'),
            QGPE_VERSION,
            true
        );
        wp_enqueue_script(
            'qgpe-qr-mini',
            $js_dir . 'qpe-qr-mini.js',
            array(),
            QGPE_VERSION,
            true
        );
        wp_enqueue_script(
            'qgpe-barcode-labels',
            $js_dir . 'qpe-barcode-labels.js',
            array('qgpe-actions', 'qgpe-qr-mini'),
            QGPE_VERSION,
            true
        );
        wp_enqueue_script(
            'qgpe-v3-ux',
            $js_dir . 'qpe-v3-ux.js',
            array('jquery', 'qgpe-table', 'qgpe-actions'),
            QGPE_VERSION,
            true
        );
        if ( strpos( (string) $hook, 'quickgrid-history' ) !== false ) {
            wp_enqueue_script(
                'qgpe-changelog-page',
                $js_dir . 'qpe-changelog-page.js',
                array('qgpe-utils'),
                QGPE_VERSION,
                true
            );
        }
        $resolved_lang = qgpe_get_resolved_language();
        $i18n = qgpe_get_i18n_strings( $resolved_lang );
        $default_specs = ( isset( $i18n['default_specs'] ) && is_array( $i18n['default_specs'] ) ? $i18n['default_specs'] : array('Dimensions', 'Weight', 'Brand') );
        $preset_specs = get_option( '_qgpe_preset_specs', $default_specs );
        $preset_attr_keys = qgpe_get_localized_attr_keys( $resolved_lang );
        $preset_colors = qgpe_get_localized_preset_colors( $resolved_lang );
        $localized_vars = apply_filters( 'qgpe_localized_js_vars', array(
            'ajaxurl'          => admin_url( 'admin-ajax.php' ),
            'admin_url'        => admin_url(),
            'site_url'         => get_site_url(),
            'is_pro'           => qgpe_is_pro_active(),
            'pro_url'          => admin_url( 'admin.php?page=quickgrid-pro' ),
            'save_nonce'       => wp_create_nonce( 'qgpe_save_nonce' ),
            'modal_nonce'      => wp_create_nonce( 'qgpe_modal_nonce' ),
            'delete_nonce'     => wp_create_nonce( 'qgpe_delete_nonce' ),
            'duplicate_nonce'  => wp_create_nonce( 'qgpe_duplicate_nonce' ),
            'bulk_nonce'       => wp_create_nonce( 'qgpe_bulk_nonce' ),
            'history_nonce'    => wp_create_nonce( 'qgpe_history_nonce' ),
            'general_nonce'    => wp_create_nonce( 'qgpe_general_nonce' ),
            'barcode_nonce'    => wp_create_nonce( 'qgpe_barcode_nonce' ),
            'language'         => $resolved_lang,
            'is_rtl'           => qgpe_is_plugin_rtl(),
            'currency_symbol'  => wp_strip_all_tags( html_entity_decode( qgpe_get_active_currency_symbol(), ENT_QUOTES, 'UTF-8' ) ),
            'decimal_sep'      => ( function_exists( 'wc_get_price_decimal_separator' ) ? wc_get_price_decimal_separator() : '.' ),
            'thousand_sep'     => ( function_exists( 'wc_get_price_thousand_separator' ) ? wc_get_price_thousand_separator() : ',' ),
            'price_decimals'   => ( function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2 ),
            'placeholder_img'  => ( function_exists( 'wc_placeholder_img_src' ) ? wc_placeholder_img_src() : '' ),
            'i18n'             => $i18n,
            'preset_specs'     => ( is_array( $preset_specs ) ? array_values( $preset_specs ) : array() ),
            'preset_attr_keys' => $preset_attr_keys,
            'preset_colors'    => $preset_colors,
            'use_jalali'       => ( function_exists( 'qgpe_should_use_jalali' ) ? qgpe_should_use_jalali( 'admin' ) : false ),
            'custom_meta'      => array(),
        ) );
        wp_localize_script( 'qgpe-utils', 'qgpe_vars', $localized_vars );
    }

    /* ==========================================================================
       SHARED HELPERS
       ========================================================================== */
    /**
     * Get localized preset attribute keys for the product modal autocomplete.
     *
     * @param string $lang Resolved language code.
     * @return array<int, string>
     */
    function qgpe_get_localized_attr_keys(  $lang  ) {
        $map = array(
            'de_DE' => array(
                'Farbe',
                'Größe',
                'Material',
                'Marke',
                'Herkunftsland',
                'Garantie',
                'Gewicht',
                'Abmessungen'
            ),
            'es_ES' => array(
                'Color',
                'Talla',
                'Material',
                'Marca',
                'País de origen',
                'Garantía',
                'Peso',
                'Dimensiones'
            ),
            'fr_FR' => array(
                'Couleur',
                'Taille',
                'Matériau',
                'Marque',
                'Pays d\'origine',
                'Garantie',
                'Poids',
                'Dimensions'
            ),
            'pt_BR' => array(
                'Cor',
                'Tamanho',
                'Material',
                'Marca',
                'País de origem',
                'Garantia',
                'Peso',
                'Dimensões'
            ),
            'it_IT' => array(
                'Colore',
                'Taglia',
                'Materiale',
                'Marca',
                'Paese di origine',
                'Garanzia',
                'Peso',
                'Dimensioni'
            ),
            'ar'    => array(
                'اللون',
                'المقاس',
                'الخامة',
                'العلامة التجارية',
                'بلد المنشأ',
                'الضمان',
                'الوزن',
                'الأبعاد'
            ),
            'fa_IR' => array(
                'رنگ',
                'سایز',
                'جنس',
                'برند',
                'کشور سازنده',
                'گارانتی',
                'وزن',
                'ابعاد'
            ),
            'en_US' => array(
                'Color',
                'Size',
                'Material',
                'Brand',
                'Country of Origin',
                'Warranty',
                'Weight',
                'Dimensions'
            ),
        );
        return ( isset( $map[$lang] ) ? $map[$lang] : $map['en_US'] );
    }

    /**
     * Get localized preset color swatches for the attribute color picker.
     *
     * @param string $lang Resolved language code.
     * @return array<int, array<string, string>>
     */
    function qgpe_get_localized_preset_colors(  $lang  ) {
        $hexes = array(
            '#000000',
            '#ffffff',
            '#ef4444',
            '#2563eb',
            '#16a34a',
            '#eab308',
            '#9333ea',
            '#f97316',
            '#94a3b8',
            '#ec4899',
            '#78350f',
            '#fef08a',
            '#d97706',
            '#cbd5e1',
            '#1e3a8a',
            '#c084fc',
            '#06b6d4'
        );
        $names = array(
            'en_US' => array(
                'Black',
                'White',
                'Red',
                'Blue',
                'Green',
                'Yellow',
                'Purple',
                'Orange',
                'Gray',
                'Pink',
                'Brown',
                'Cream',
                'Gold',
                'Silver',
                'Navy Blue',
                'Lilac',
                'Turquoise'
            ),
            'de_DE' => array(
                'Schwarz',
                'Weiß',
                'Rot',
                'Blau',
                'Grün',
                'Gelb',
                'Lila',
                'Orange',
                'Grau',
                'Rosa',
                'Braun',
                'Creme',
                'Gold',
                'Silber',
                'Marineblau',
                'Flieder',
                'Türkis'
            ),
            'es_ES' => array(
                'Negro',
                'Blanco',
                'Rojo',
                'Azul',
                'Verde',
                'Amarillo',
                'Morado',
                'Naranja',
                'Gris',
                'Rosa',
                'Marrón',
                'Crema',
                'Dorado',
                'Plateado',
                'Azul marino',
                'Lila',
                'Turquesa'
            ),
            'fr_FR' => array(
                'Noir',
                'Blanc',
                'Rouge',
                'Bleu',
                'Vert',
                'Jaune',
                'Violet',
                'Orange',
                'Gris',
                'Rose',
                'Marron',
                'Crème',
                'Or',
                'Argent',
                'Bleu marine',
                'Lilas',
                'Turquoise'
            ),
            'pt_BR' => array(
                'Preto',
                'Branco',
                'Vermelho',
                'Azul',
                'Verde',
                'Amarelo',
                'Roxo',
                'Laranja',
                'Cinza',
                'Rosa',
                'Marrom',
                'Creme',
                'Dourado',
                'Prata',
                'Azul-marinho',
                'Lilás',
                'Turquesa'
            ),
            'it_IT' => array(
                'Nero',
                'Bianco',
                'Rosso',
                'Blu',
                'Verde',
                'Giallo',
                'Viola',
                'Arancione',
                'Grigio',
                'Rosa',
                'Marrone',
                'Crema',
                'Oro',
                'Argento',
                'Blu navy',
                'Lilla',
                'Turchese'
            ),
            'ar'    => array(
                'أسود',
                'أبيض',
                'أحمر',
                'أزرق',
                'أخضر',
                'أصفر',
                'بنفسجي',
                'برتقالي',
                'رمادي',
                'وردي',
                'بني',
                'كريمي',
                'ذهبي',
                'فضي',
                'كحلي',
                'ليلكي',
                'تركوازي'
            ),
            'fa_IR' => array(
                'مشکی',
                'سفید',
                'قرمز',
                'آبی',
                'سبز',
                'زرد',
                'بنفش',
                'نارنجی',
                'طوسی',
                'صورتی',
                'قهوه‌ای',
                'کرم',
                'طلایی',
                'نقره‌ای',
                'سرمه‌ای',
                'یاسی',
                'فیروزه‌ای'
            ),
        );
        $selected = ( isset( $names[$lang] ) ? $names[$lang] : $names['en_US'] );
        $colors = array();
        foreach ( $hexes as $idx => $hex ) {
            $colors[] = array(
                'name' => $selected[$idx],
                'hex'  => $hex,
            );
        }
        return $colors;
    }

    /**
     * Determine whether an attribute name/slug represents a Color attribute in any supported language.
     *
     * @param string $attr_name Attribute label or taxonomy slug.
     * @return bool
     */
    function qgpe_is_color_attribute_name(  $attr_name  ) {
        $decoded = trim( mb_strtolower( urldecode( (string) $attr_name ) ) );
        if ( $decoded === '' ) {
            return false;
        }
        $keywords = array(
            'color',
            'colour',
            'farbe',
            'couleur',
            'colore',
            'لون',
            'رنگ'
        );
        foreach ( $keywords as $kw ) {
            if ( mb_strpos( $decoded, $kw ) !== false ) {
                return true;
            }
        }
        return (bool) preg_match( '/(^|[\\s_\\-\\/])cor($|[\\s_\\-\\/])/u', $decoded );
    }

    /**
     * Convert Persian/Arabic numerals to ASCII Latin digits.
     *
     * @param string $value Input string.
     * @return string
     */
    function qgpe_to_english_digits(  $value  ) {
        $value = (string) $value;
        $from = array(
            '۰',
            '۱',
            '۲',
            '۳',
            '۴',
            '۵',
            '۶',
            '۷',
            '۸',
            '۹',
            '٠',
            '١',
            '٢',
            '٣',
            '٤',
            '٥',
            '٦',
            '٧',
            '٨',
            '٩'
        );
        $to = array(
            '0',
            '1',
            '2',
            '3',
            '4',
            '5',
            '6',
            '7',
            '8',
            '9',
            '0',
            '1',
            '2',
            '3',
            '4',
            '5',
            '6',
            '7',
            '8',
            '9'
        );
        return str_replace( $from, $to, $value );
    }

    /**
     * Normalize and sanitize a localized price string into a WooCommerce decimal string.
     *
     * @param mixed $raw Raw price input.
     * @return string
     */
    function qgpe_sanitize_price_input(  $raw  ) {
        if ( $raw === '' || $raw === null ) {
            return '';
        }
        $str = trim( qgpe_to_english_digits( wp_unslash( (string) $raw ) ) );
        if ( $str === '' ) {
            return '';
        }
        $thousand_sep = ( function_exists( 'wc_get_price_thousand_separator' ) ? (string) wc_get_price_thousand_separator() : ',' );
        $decimal_sep = ( function_exists( 'wc_get_price_decimal_separator' ) ? (string) wc_get_price_decimal_separator() : '.' );
        $decimals = ( function_exists( 'wc_get_price_decimals' ) ? absint( wc_get_price_decimals() ) : 2 );
        if ( $thousand_sep !== '' && $decimal_sep !== '' && $thousand_sep === $decimal_sep ) {
            $decimal_sep = ( $thousand_sep === ',' ? '.' : ',' );
        }
        $str = str_replace( array(
            ' ',
            " ",
            '،',
            '٬'
        ), '', $str );
        $str = str_replace( '٫', '.', $str );
        if ( $decimal_sep !== '.' && $decimal_sep !== ',' && $decimal_sep !== '' && strpos( $str, $decimal_sep ) !== false ) {
            $str = str_replace( array(',', '.'), '', $str );
            $str = str_replace( $decimal_sep, '.', $str );
        }
        $has_comma = strpos( $str, ',' ) !== false;
        $has_dot = strpos( $str, '.' ) !== false;
        if ( $has_comma && $has_dot ) {
            $last_comma = strrpos( $str, ',' );
            $last_dot = strrpos( $str, '.' );
            if ( $last_dot > $last_comma ) {
                $str = str_replace( ',', '', $str );
                if ( substr_count( $str, '.' ) > 1 ) {
                    $str = str_replace( '.', '', $str );
                }
            } else {
                $str = str_replace( '.', '', $str );
                if ( substr_count( $str, ',' ) > 1 ) {
                    $str = str_replace( ',', '', $str );
                } else {
                    $str = str_replace( ',', '.', $str );
                }
            }
        } elseif ( $has_comma ) {
            $comma_parts = explode( ',', $str );
            if ( count( $comma_parts ) > 2 ) {
                $str = implode( '', $comma_parts );
            } else {
                $after_comma = ( isset( $comma_parts[1] ) ? $comma_parts[1] : '' );
                if ( $decimal_sep === ',' && $decimals > 0 && $after_comma !== '' && strlen( $after_comma ) <= $decimals && strlen( $after_comma ) !== 3 ) {
                    $str = $comma_parts[0] . '.' . $after_comma;
                } else {
                    $str = implode( '', $comma_parts );
                }
            }
        } elseif ( $has_dot ) {
            $dot_parts = explode( '.', $str );
            if ( count( $dot_parts ) > 2 ) {
                $str = implode( '', $dot_parts );
            } else {
                $after_dot = ( isset( $dot_parts[1] ) ? $dot_parts[1] : '' );
                if ( strlen( $after_dot ) === 3 && ($thousand_sep === '.' || $decimals === 0) ) {
                    $str = implode( '', $dot_parts );
                }
            }
        }
        $str = preg_replace( '/[^0-9.]/', '', $str );
        if ( $str === '' || $str === '.' ) {
            return '';
        }
        $final_parts = explode( '.', $str );
        if ( count( $final_parts ) > 2 ) {
            $str = implode( '', $final_parts );
        } elseif ( count( $final_parts ) === 2 && $decimals === 0 && preg_match( '/^0+$/', $final_parts[1] ) ) {
            $str = $final_parts[0];
        }
        $norm_parts = explode( '.', $str );
        $norm_parts[0] = preg_replace( '/^0+(?=\\d)/', '', ( $norm_parts[0] !== '' ? $norm_parts[0] : '0' ) );
        return ( count( $norm_parts ) > 1 ? $norm_parts[0] . '.' . $norm_parts[1] : $norm_parts[0] );
    }

    /**
     * Format a numeric price for display in inputs using WooCommerce decimal/thousand settings.
     *
     * @param mixed $price Stored product price.
     * @return string
     */
    function qgpe_format_price(  $price  ) {
        if ( $price === '' || $price === null ) {
            return '';
        }
        $num = wc_format_decimal( $price );
        if ( $num === '' ) {
            return '';
        }
        $decimals = ( function_exists( 'wc_get_price_decimals' ) ? absint( wc_get_price_decimals() ) : 2 );
        $decimal_sep = ( function_exists( 'wc_get_price_decimal_separator' ) ? (string) wc_get_price_decimal_separator() : '.' );
        $thousand_sep = ( function_exists( 'wc_get_price_thousand_separator' ) ? (string) wc_get_price_thousand_separator() : ',' );
        if ( $thousand_sep !== '' && $decimal_sep !== '' && $thousand_sep === $decimal_sep ) {
            $decimal_sep = ( $thousand_sep === ',' ? '.' : ',' );
        }
        if ( strpos( $num, '.' ) !== false ) {
            $trimmed = rtrim( rtrim( $num, '0' ), '.' );
            $parts = explode( '.', $trimmed );
            $int_fmt = number_format(
                (float) $parts[0],
                0,
                '',
                $thousand_sep
            );
            if ( $decimals > 0 && isset( $parts[1] ) && $parts[1] !== '' ) {
                return $int_fmt . $decimal_sep . substr( $parts[1], 0, max( $decimals, strlen( $parts[1] ) ) );
            }
            return $int_fmt;
        }
        return number_format(
            (float) $num,
            0,
            '',
            $thousand_sep
        );
    }

    /**
     * Get the active currency symbol (custom override or WooCommerce default).
     *
     * @return string
     */
    function qgpe_get_active_currency_symbol() {
        $custom_currency = get_option( '_qgpe_plugin_currency', '' );
        if ( !empty( $custom_currency ) ) {
            return $custom_currency;
        }
        return ( function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '$' );
    }

    /**
     * Get a plain-text label for the active WooCommerce currency.
     *
     * @return string
     */
    function qgpe_get_active_currency_text() {
        $raw = qgpe_get_active_currency_symbol();
        $clean = trim( wp_strip_all_tags( html_entity_decode( (string) $raw, ENT_QUOTES, 'UTF-8' ) ) );
        if ( $clean !== '' ) {
            return $clean;
        }
        $code = ( function_exists( 'get_woocommerce_currency' ) ? strtoupper( (string) get_woocommerce_currency() ) : '' );
        $is_fa = function_exists( 'qgpe_get_resolved_language' ) && qgpe_get_resolved_language() === 'fa_IR';
        if ( $code === 'IRT' || $code === 'IRHT' ) {
            return ( $is_fa ? 'تومان' : 'IRT' );
        }
        if ( $code === 'IRR' || $code === 'IRHR' ) {
            return ( $is_fa ? 'ریال' : 'IRR' );
        }
        return $code;
    }

    /**
     * Neutralize potential CSV formula injection (Excel DDE attacks).
     *
     * @param mixed $value Cell value.
     * @return string
     */
    function qgpe_escape_csv_cell(  $value  ) {
        $str = (string) $value;
        if ( $str !== '' && preg_match( '/^[=+\\-@\\t\\r]/', $str ) ) {
            return "'" . $str;
        }
        return $str;
    }

    /**
     * Update product post status safely.
     *
     * @param int    $product_id Product ID.
     * @param string $status     Allowed post status.
     */
    function qgpe_update_product_status(  $product_id, $status  ) {
        if ( !in_array( $status, array('publish', 'draft', 'private'), true ) ) {
            return;
        }
        wp_update_post( array(
            'ID'          => absint( $product_id ),
            'post_status' => $status,
        ) );
    }

    /* ==========================================================================
       AJAX: SAVE PRODUCT SPECS
       ========================================================================== */
    function qgpe_save_product_specs_native_fix() {
        check_ajax_referer( 'qgpe_modal_nonce', 'nonce' );
        $product_id = ( isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0 );
        if ( !$product_id || get_post_type( $product_id ) !== 'product' || !current_user_can( 'edit_post', $product_id ) ) {
            wp_send_json_error( __( 'You do not have permission to edit this product.', 'quickgrid-product-editor' ) );
        }
        $specs = ( isset( $_POST['specs'] ) && is_array( $_POST['specs'] ) ? map_deep( wp_unslash( $_POST['specs'] ), 'sanitize_text_field' ) : array() );
        if ( empty( $specs ) ) {
            wp_send_json_error( __( 'No specifications provided.', 'quickgrid-product-editor' ) );
        }
        $product_attributes = get_post_meta( $product_id, '_product_attributes', true );
        if ( !is_array( $product_attributes ) ) {
            $product_attributes = array();
        }
        $position = count( $product_attributes );
        foreach ( $specs as $key => $val ) {
            $clean_key = sanitize_text_field( (string) $key );
            $clean_val = sanitize_text_field( (string) $val );
            if ( $clean_key === '' ) {
                continue;
            }
            $attr_slug = sanitize_title( $clean_key );
            if ( $attr_slug === '' ) {
                $attr_slug = 'attr_' . $position;
            }
            $product_attributes[$attr_slug] = array(
                'name'         => $clean_key,
                'value'        => $clean_val,
                'position'     => $position,
                'is_visible'   => 1,
                'is_variation' => 1,
                'is_taxonomy'  => 0,
            );
            $position++;
        }
        update_post_meta( $product_id, '_product_attributes', $product_attributes );
        wp_send_json_success( __( 'Specifications saved.', 'quickgrid-product-editor' ) );
    }

}
// End if (function_exists('bqpefw_fs')) else guard.