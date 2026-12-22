<?php
/**
 * Built-in Model Context Protocol (MCP) Server — Free Core (Read-Only Tools)
 *
 * Exposes a WordPress REST API Streamable HTTP JSON-RPC 2.0 endpoint
 * (`/wp-json/quickgrid/v1/mcp`) so AI assistants such as Claude, ChatGPT,
 * and Cursor can securely query WooCommerce products, audit missing data,
 * and analyze HPOS-compatible sales & stock velocity.
 *
 * Strictly opt-in (disabled until explicitly enabled with a generated Bearer token).
 * Write/bulk/rollback MCP tools are cleanly registered via hooks by QuickGrid Pro.
 *
 * @package QuickGrid_Product_Editor
 */

if (!defined('ABSPATH')) {
    exit;
}

define('QGPE_MCP_PROTOCOL_VERSION', '2025-03-26');

/**
 * Hash an MCP Bearer token securely with WordPress auth salt.
 *
 * @param string $raw_token Plaintext token.
 * @return string Hex SHA-256 HMAC digest.
 */
function qgpe_mcp_hash_token($raw_token) {
    return hash_hmac('sha256', (string) $raw_token, wp_salt('auth'));
}

/**
 * Generate and store a new MCP Bearer token for the current administrator.
 *
 * @return string Plaintext token (shown once to the administrator).
 */
function qgpe_mcp_generate_token() {
    $raw_token = 'qgmc_' . wp_generate_password(40, false, false);
    update_option('qgpe_mcp_token_hash', qgpe_mcp_hash_token($raw_token), false);
    update_option('qgpe_mcp_token_prefix', substr($raw_token, 0, 11) . '••••••••', false);
    update_option('qgpe_mcp_token_user_id', get_current_user_id(), false);
    update_option('qgpe_mcp_token_created', wp_date('Y-m-d H:i:s'), false);
    return $raw_token;
}

/**
 * Extract Bearer token from incoming REST request headers.
 *
 * @param WP_REST_Request $request REST request.
 * @return string
 */
function qgpe_mcp_extract_bearer_token($request) {
    $auth = (string) $request->get_header('authorization');
    if ($auth === '' && isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $auth = sanitize_text_field(wp_unslash($_SERVER['HTTP_AUTHORIZATION']));
    }
    if ($auth === '' && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $auth = sanitize_text_field(wp_unslash($_SERVER['REDIRECT_HTTP_AUTHORIZATION']));
    }
    if (preg_match('/^\s*Bearer\s+([^\s]+)\s*$/i', $auth, $m)) {
        return trim($m[1]);
    }
    $alt = (string) $request->get_header('x_quickgrid_mcp_key');
    return trim($alt);
}

/**
 * Verify MCP REST permission using opt-in status, constant-time token comparison,
 * WooCommerce capability check, and per-minute transient rate limiting.
 *
 * @param WP_REST_Request $request Incoming request.
 * @return bool|WP_Error
 */
function qgpe_mcp_permission_check($request) {
    if (get_option('qgpe_mcp_enabled', 'no') !== 'yes') {
        return new WP_Error(
            'qgpe_mcp_disabled',
            __('QuickGrid MCP Server is currently disabled. Enable it in QuickGrid Settings → AI & MCP.', 'quickgrid-product-editor'),
            array('status' => 403)
        );
    }

    $stored_hash = (string) get_option('qgpe_mcp_token_hash', '');
    if ($stored_hash === '') {
        return new WP_Error(
            'qgpe_mcp_no_token',
            __('No MCP API key has been generated yet.', 'quickgrid-product-editor'),
            array('status' => 401)
        );
    }

    $raw_token = qgpe_mcp_extract_bearer_token($request);
    if ($raw_token === '' || !hash_equals($stored_hash, qgpe_mcp_hash_token($raw_token))) {
        return new WP_Error(
            'qgpe_mcp_invalid_token',
            __('Invalid or missing MCP Bearer token.', 'quickgrid-product-editor'),
            array('status' => 401)
        );
    }

    $owner_id = absint(get_option('qgpe_mcp_token_user_id', 0));
    if ($owner_id <= 0 || !user_can($owner_id, 'manage_woocommerce')) {
        return new WP_Error(
            'qgpe_mcp_capability_denied',
            __('The MCP token owner does not have manage_woocommerce permission.', 'quickgrid-product-editor'),
            array('status' => 403)
        );
    }

    // Per-minute rate limit (60 requests / minute)
    $rl_key = 'qgpe_mcp_rl_' . substr($stored_hash, 0, 12);
    $hits   = absint(get_transient($rl_key));
    if ($hits >= 60) {
        return new WP_Error(
            'qgpe_mcp_rate_limited',
            __('MCP rate limit exceeded (60 requests per minute). Please retry shortly.', 'quickgrid-product-editor'),
            array('status' => 429)
        );
    }
    set_transient($rl_key, $hits + 1, MINUTE_IN_SECONDS);

    wp_set_current_user($owner_id);
    return true;
}

/**
 * Register the QuickGrid MCP REST API route.
 */
add_action('rest_api_init', 'qgpe_register_mcp_rest_routes');
function qgpe_register_mcp_rest_routes() {
    register_rest_route('quickgrid/v1', '/mcp', array(
        array(
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => 'qgpe_mcp_handle_rpc',
            'permission_callback' => 'qgpe_mcp_permission_check',
        ),
        array(
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => 'qgpe_mcp_handle_discovery',
            'permission_callback' => 'qgpe_mcp_permission_check',
        ),
    ));
}

/**
 * Return basic MCP server discovery info on authenticated GET.
 *
 * @return WP_REST_Response
 */
function qgpe_mcp_handle_discovery() {
    $tools = qgpe_mcp_get_registered_tools();
    return new WP_REST_Response(array(
        'name'            => 'quickgrid-woocommerce-mcp',
        'version'         => defined('QGPE_VERSION') ? QGPE_VERSION : '3.0.1',
        'protocolVersion' => QGPE_MCP_PROTOCOL_VERSION,
        'proActive'       => function_exists('qgpe_is_pro_active') && qgpe_is_pro_active(),
        'toolsCount'      => count($tools),
        'endpoint'        => rest_url('quickgrid/v1/mcp'),
    ), 200);
}

/**
 * Collect all registered Free (read-only) and Pro (write/bulk/rollback) MCP tool definitions.
 *
 * @return array<int, array<string, mixed>>
 */
function qgpe_mcp_get_registered_tools() {
    $tools = array(
        array(
            'name'        => 'search_products',
            'description' => 'Search and filter WooCommerce products by keyword, SKU, ID, category slug/ID, stock status, post status, or regular price range.',
            'inputSchema' => array(
                'type'       => 'object',
                'properties' => array(
                    'search'       => array('type' => 'string', 'description' => 'Keyword, SKU, GTIN, or product ID.'),
                    'category'     => array('type' => 'string', 'description' => 'Category slug or term ID.'),
                    'stock_status' => array('type' => 'string', 'enum' => array('instock', 'outofstock', 'onbackorder')),
                    'post_status'  => array('type' => 'string', 'enum' => array('all', 'publish', 'draft', 'private')),
                    'min_price'    => array('type' => 'number', 'description' => 'Minimum regular price.'),
                    'max_price'    => array('type' => 'number', 'description' => 'Maximum regular price.'),
                    'page'         => array('type' => 'integer', 'default' => 1),
                    'limit'        => array('type' => 'integer', 'default' => 25, 'maximum' => 100),
                ),
            ),
        ),
        array(
            'name'        => 'get_product',
            'description' => 'Retrieve complete details for a single WooCommerce product by ID or SKU including prices, stock, categories, attributes, variations, barcode/GTIN, specs, and SEO fields.',
            'inputSchema' => array(
                'type'       => 'object',
                'properties' => array(
                    'product_id' => array('type' => 'integer', 'description' => 'WooCommerce product ID.'),
                    'sku'        => array('type' => 'string', 'description' => 'Product SKU (used if product_id is omitted).'),
                ),
            ),
        ),
        array(
            'name'        => 'find_missing_data',
            'description' => 'Audit the WooCommerce catalog for products with missing SKU, missing featured image, missing description, missing price, low stock, or empty sale price.',
            'inputSchema' => array(
                'type'       => 'object',
                'properties' => array(
                    'issue'               => array(
                        'type'        => 'string',
                        'enum'        => array('missing_sku', 'missing_image', 'missing_description', 'missing_price', 'low_stock', 'out_of_stock', 'missing_seo'),
                        'description' => 'Type of catalog quality issue to inspect.',
                    ),
                    'low_stock_threshold' => array('type' => 'integer', 'default' => 5),
                    'limit'               => array('type' => 'integer', 'default' => 50, 'maximum' => 100),
                ),
                'required'   => array('issue'),
            ),
        ),
        array(
            'name'        => 'sales_inventory_analytics',
            'description' => 'Analyze WooCommerce HPOS order sales over the last N days: top-selling products, zero-sale slow movers, and estimated days of stock remaining per product.',
            'inputSchema' => array(
                'type'       => 'object',
                'properties' => array(
                    'days'  => array('type' => 'integer', 'default' => 30, 'minimum' => 1, 'maximum' => 365),
                    'limit' => array('type' => 'integer', 'default' => 20, 'maximum' => 50),
                ),
            ),
        ),
        array(
            'name'        => 'get_catalog_summary',
            'description' => 'Get store-wide WooCommerce product counts, currency, top categories, and brands.',
            'inputSchema' => array(
                'type'       => 'object',
                'properties' => new stdClass(),
            ),
        ),
    );

    /**
     * Filter registered QuickGrid MCP tool schemas (QuickGrid Pro appends write, bulk & rollback tools).
     *
     * @param array<int, array<string, mixed>> $tools Tool definitions.
     */
    return array_values((array) apply_filters('qgpe_mcp_tools', $tools));
}

/**
 * Main JSON-RPC 2.0 MCP endpoint handler.
 *
 * @param WP_REST_Request $request REST request.
 * @return WP_REST_Response
 */
function qgpe_mcp_handle_rpc($request) {
    $body = $request->get_json_params();
    if (!is_array($body) || empty($body['method'])) {
        return new WP_REST_Response(array(
            'jsonrpc' => '2.0',
            'id'      => null,
            'error'   => array('code' => -32600, 'message' => 'Invalid JSON-RPC 2.0 request.'),
        ), 400);
    }

    $id     = isset($body['id']) ? $body['id'] : null;
    $method = sanitize_text_field((string) $body['method']);
    $params = isset($body['params']) && is_array($body['params']) ? $body['params'] : array();

    if ($method === 'notifications/initialized' || $method === 'notifications/cancelled') {
        return new WP_REST_Response(null, 202);
    }

    if ($method === 'ping') {
        return qgpe_mcp_rpc_result($id, new stdClass());
    }

    if ($method === 'initialize') {
        return qgpe_mcp_rpc_result($id, array(
            'protocolVersion' => QGPE_MCP_PROTOCOL_VERSION,
            'capabilities'    => array(
                'tools' => array('listChanged' => false),
            ),
            'serverInfo'      => array(
                'name'    => 'QuickGrid WooCommerce MCP Server',
                'version' => defined('QGPE_VERSION') ? QGPE_VERSION : '3.0.1',
            ),
        ));
    }

    if ($method === 'tools/list') {
        return qgpe_mcp_rpc_result($id, array(
            'tools' => qgpe_mcp_get_registered_tools(),
        ));
    }

    if ($method === 'tools/call') {
        $tool_name = isset($params['name']) ? sanitize_key((string) $params['name']) : '';
        $arguments = isset($params['arguments']) && is_array($params['arguments']) ? $params['arguments'] : array();

        if ($tool_name === '') {
            return qgpe_mcp_rpc_error($id, -32602, 'Missing tool name.');
        }

        $result = qgpe_mcp_dispatch_tool($tool_name, $arguments);
        if (is_wp_error($result)) {
            return qgpe_mcp_rpc_result($id, array(
                'isError' => true,
                'content' => array(
                    array(
                        'type' => 'text',
                        'text' => $result->get_error_message(),
                    ),
                ),
            ));
        }

        return qgpe_mcp_rpc_result($id, array(
            'content' => array(
                array(
                    'type' => 'text',
                    'text' => wp_json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                ),
            ),
        ));
    }

    return qgpe_mcp_rpc_error($id, -32601, 'Method not found: ' . $method);
}

/**
 * Helper to build a JSON-RPC 2.0 success response.
 *
 * @param mixed $id     Request ID.
 * @param mixed $result Payload.
 * @return WP_REST_Response
 */
function qgpe_mcp_rpc_result($id, $result) {
    return new WP_REST_Response(array(
        'jsonrpc' => '2.0',
        'id'      => $id,
        'result'  => $result,
    ), 200);
}

/**
 * Helper to build a JSON-RPC 2.0 error response.
 *
 * @param mixed  $id      Request ID.
 * @param int    $code    Error code.
 * @param string $message Error message.
 * @return WP_REST_Response
 */
function qgpe_mcp_rpc_error($id, $code, $message) {
    return new WP_REST_Response(array(
        'jsonrpc' => '2.0',
        'id'      => $id,
        'error'   => array('code' => (int) $code, 'message' => (string) $message),
    ), 200);
}

/**
 * Dispatch an MCP tool call to Free core handlers or Pro extensions.
 *
 * @param string               $tool_name Tool identifier.
 * @param array<string, mixed> $args      Tool arguments.
 * @return array<string, mixed>|WP_Error
 */
function qgpe_mcp_dispatch_tool($tool_name, $args) {
    if (!function_exists('wc_get_products')) {
        return new WP_Error('wc_missing', 'WooCommerce is not active on this site.');
    }

    switch ($tool_name) {
        case 'search_products':
            return qgpe_mcp_tool_search_products($args);
        case 'get_product':
            return qgpe_mcp_tool_get_product($args);
        case 'find_missing_data':
            return qgpe_mcp_tool_find_missing_data($args);
        case 'sales_inventory_analytics':
            return qgpe_mcp_tool_sales_inventory_analytics($args);
        case 'get_catalog_summary':
            return qgpe_mcp_tool_get_catalog_summary();
    }

    /**
     * Allow QuickGrid Pro to handle write/bulk/rollback MCP tool calls.
     *
     * @param mixed                $handled   Null if not handled yet.
     * @param string               $tool_name Tool name.
     * @param array<string, mixed> $args      Tool arguments.
     * @param int                  $user_id   Authenticated admin user ID.
     */
    $pro_result = apply_filters('qgpe_mcp_call_tool', null, $tool_name, $args, get_current_user_id());
    if ($pro_result !== null) {
        return $pro_result;
    }

    return new WP_Error('unknown_tool', 'Unknown or unavailable tool: ' . $tool_name);
}

/**
 * Tool: search_products
 *
 * @param array<string, mixed> $args Arguments.
 * @return array<string, mixed>
 */
function qgpe_mcp_tool_search_products($args) {
    $limit = isset($args['limit']) ? min(100, max(1, absint($args['limit']))) : 25;
    $page  = isset($args['page']) ? max(1, absint($args['page'])) : 1;

    $filters = array(
        's'            => isset($args['search']) ? sanitize_text_field((string) $args['search']) : '',
        'product_cat'  => isset($args['category']) ? sanitize_text_field((string) $args['category']) : '',
        'stock_status' => isset($args['stock_status']) ? sanitize_key((string) $args['stock_status']) : '',
        'post_status'  => isset($args['post_status']) ? sanitize_key((string) $args['post_status']) : 'all',
        'paged'        => $page,
        'per_page'     => $limit,
    );

    $query_args = qgpe_build_product_query_args($filters);

    // Optional price range meta_query
    $meta_query = isset($query_args['meta_query']) && is_array($query_args['meta_query']) ? $query_args['meta_query'] : array();
    if (isset($args['min_price']) && is_numeric($args['min_price'])) {
        $meta_query[] = array(
            'key'     => '_regular_price',
            'value'   => (float) $args['min_price'],
            'compare' => '>=',
            'type'    => 'NUMERIC',
        );
    }
    if (isset($args['max_price']) && is_numeric($args['max_price'])) {
        $meta_query[] = array(
            'key'     => '_regular_price',
            'value'   => (float) $args['max_price'],
            'compare' => '<=',
            'type'    => 'NUMERIC',
        );
    }
    if (!empty($meta_query)) {
        $query_args['meta_query'] = $meta_query;
    }

    $results = wc_get_products($query_args);
    $items   = array();

    foreach ($results->products as $product) {
        if (!$product instanceof WC_Product) {
            continue;
        }
        $pid     = $product->get_id();
        $items[] = array(
            'id'             => $pid,
            'name'           => $product->get_name(),
            'type'           => $product->get_type(),
            'status'         => $product->get_status(),
            'sku'            => $product->get_sku(),
            'gtin'           => (string) get_post_meta($pid, '_global_unique_id', true),
            'regular_price'  => $product->get_regular_price(),
            'sale_price'     => $product->get_sale_price(),
            'price'          => $product->get_price(),
            'manage_stock'   => $product->get_manage_stock(),
            'stock_quantity' => $product->get_stock_quantity(),
            'stock_status'   => $product->get_stock_status(),
            'categories'     => wp_get_post_terms($pid, 'product_cat', array('fields' => 'names')),
            'permalink'      => get_permalink($pid),
        );
    }

    return array(
        'currency'    => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'USD',
        'total'       => (int) $results->total,
        'page'        => $page,
        'total_pages' => (int) $results->max_num_pages,
        'products'    => $items,
    );
}

/**
 * Tool: get_product
 *
 * @param array<string, mixed> $args Arguments.
 * @return array<string, mixed>|WP_Error
 */
function qgpe_mcp_tool_get_product($args) {
    $pid = isset($args['product_id']) ? absint($args['product_id']) : 0;
    if ($pid <= 0 && !empty($args['sku']) && function_exists('wc_get_product_id_by_sku')) {
        $pid = absint(wc_get_product_id_by_sku(sanitize_text_field((string) $args['sku'])));
    }
    if ($pid <= 0) {
        return new WP_Error('not_found', 'Please supply a valid product_id or sku.');
    }

    $product = wc_get_product($pid);
    if (!$product) {
        return new WP_Error('not_found', 'Product not found.');
    }

    $variations = array();
    if ($product->is_type('variable')) {
        foreach (array_slice($product->get_children(), 0, 50) as $vid) {
            $v = wc_get_product($vid);
            if ($v) {
                $variations[] = array(
                    'id'             => $vid,
                    'sku'            => $v->get_sku(),
                    'attributes'     => $v->get_attributes(),
                    'regular_price'  => $v->get_regular_price(),
                    'sale_price'     => $v->get_sale_price(),
                    'stock_quantity' => $v->get_stock_quantity(),
                    'stock_status'   => $v->get_stock_status(),
                );
            }
        }
    }

    return array(
        'id'                => $pid,
        'name'              => $product->get_name(),
        'slug'              => $product->get_slug(),
        'type'              => $product->get_type(),
        'status'            => $product->get_status(),
        'sku'               => $product->get_sku(),
        'gtin'              => (string) get_post_meta($pid, '_global_unique_id', true),
        'regular_price'     => $product->get_regular_price(),
        'sale_price'        => $product->get_sale_price(),
        'tax_status'        => $product->get_tax_status(),
        'tax_class'         => $product->get_tax_class(),
        'manage_stock'      => $product->get_manage_stock(),
        'stock_quantity'    => $product->get_stock_quantity(),
        'stock_status'      => $product->get_stock_status(),
        'backorders'        => $product->get_backorders(),
        'weight'            => $product->get_weight(),
        'categories'        => wp_get_post_terms($pid, 'product_cat', array('fields' => 'names')),
        'tags'              => wp_get_post_terms($pid, 'product_tag', array('fields' => 'names')),
        'short_description' => wp_strip_all_tags($product->get_short_description()),
        'description'       => wp_strip_all_tags($product->get_description()),
        'has_image'         => $product->get_image_id() > 0,
        'seo'               => array(
            'title'         => (string) get_post_meta($pid, '_qgpe_seo_title', true),
            'description'   => (string) get_post_meta($pid, '_qgpe_seo_metadesc', true),
            'focus_keyword' => (string) get_post_meta($pid, '_qgpe_seo_focuskw', true),
        ),
        'variations'        => $variations,
    );
}

/**
 * Tool: find_missing_data
 *
 * @param array<string, mixed> $args Arguments.
 * @return array<string, mixed>
 */
function qgpe_mcp_tool_find_missing_data($args) {
    global $wpdb;

    $issue     = isset($args['issue']) ? sanitize_key((string) $args['issue']) : 'missing_sku';
    $threshold = isset($args['low_stock_threshold']) ? max(0, absint($args['low_stock_threshold'])) : 5;
    $limit     = isset($args['limit']) ? min(100, max(1, absint($args['limit']))) : 50;

    $ids = array();

    if ($issue === 'missing_sku') {
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_sku'
             WHERE p.post_type = 'product' AND p.post_status IN ('publish', 'draft', 'private')
               AND (pm.meta_value IS NULL OR pm.meta_value = '')
             ORDER BY p.ID DESC LIMIT %d",
            $limit
        ));
    } elseif ($issue === 'missing_image') {
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_thumbnail_id'
             WHERE p.post_type = 'product' AND p.post_status IN ('publish', 'draft', 'private')
               AND (pm.meta_value IS NULL OR pm.meta_value = '' OR pm.meta_value = '0')
             ORDER BY p.ID DESC LIMIT %d",
            $limit
        ));
    } elseif ($issue === 'missing_description') {
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts}
             WHERE post_type = 'product' AND post_status IN ('publish', 'draft', 'private')
               AND (post_content IS NULL OR TRIM(post_content) = '')
             ORDER BY ID DESC LIMIT %d",
            $limit
        ));
    } elseif ($issue === 'missing_price') {
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_price'
             WHERE p.post_type = 'product' AND p.post_status IN ('publish', 'draft', 'private')
               AND (pm.meta_value IS NULL OR pm.meta_value = '' OR CAST(pm.meta_value AS DECIMAL(10,2)) <= 0)
             ORDER BY p.ID DESC LIMIT %d",
            $limit
        ));
    } elseif ($issue === 'low_stock') {
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} pm_m ON p.ID = pm_m.post_id AND pm_m.meta_key = '_manage_stock' AND pm_m.meta_value = 'yes'
             INNER JOIN {$wpdb->postmeta} pm_s ON p.ID = pm_s.post_id AND pm_s.meta_key = '_stock'
             WHERE p.post_type = 'product' AND p.post_status = 'publish'
               AND CAST(pm_s.meta_value AS SIGNED) <= %d
             ORDER BY CAST(pm_s.meta_value AS SIGNED) ASC LIMIT %d",
            $threshold,
            $limit
        ));
    } elseif ($issue === 'out_of_stock') {
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_stock_status' AND pm.meta_value = 'outofstock'
             WHERE p.post_type = 'product' AND p.post_status IN ('publish', 'draft', 'private')
             ORDER BY p.ID DESC LIMIT %d",
            $limit
        ));
    } elseif ($issue === 'missing_seo') {
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_qgpe_seo_metadesc'
             WHERE p.post_type = 'product' AND p.post_status = 'publish'
               AND (pm.meta_value IS NULL OR pm.meta_value = '')
             ORDER BY p.ID DESC LIMIT %d",
            $limit
        ));
    }

    $items = array();
    foreach (array_map('absint', (array) $ids) as $pid) {
        $product = wc_get_product($pid);
        if (!$product) {
            continue;
        }
        $items[] = array(
            'id'             => $pid,
            'name'           => $product->get_name(),
            'sku'            => $product->get_sku(),
            'regular_price'  => $product->get_regular_price(),
            'stock_quantity' => $product->get_stock_quantity(),
            'stock_status'   => $product->get_stock_status(),
            'status'         => $product->get_status(),
        );
    }

    return array(
        'issue'    => $issue,
        'count'    => count($items),
        'products' => $items,
    );
}

/**
 * Tool: sales_inventory_analytics (HPOS-compatible via wc_get_orders)
 *
 * @param array<string, mixed> $args Arguments.
 * @return array<string, mixed>
 */
function qgpe_mcp_tool_sales_inventory_analytics($args) {
    $days  = isset($args['days']) ? min(365, max(1, absint($args['days']))) : 30;
    $limit = isset($args['limit']) ? min(50, max(1, absint($args['limit']))) : 20;

    $after_ts = time() - ($days * DAY_IN_SECONDS);
    $orders   = wc_get_orders(array(
        'status'       => array('wc-completed', 'wc-processing'),
        'date_created' => '>=' . $after_ts,
        'limit'        => 500,
        'return'       => 'objects',
    ));

    $sales_by_product = array();
    foreach ($orders as $order) {
        if (!is_object($order) || !method_exists($order, 'get_items')) {
            continue;
        }
        foreach ($order->get_items() as $item) {
            if (!method_exists($item, 'get_product_id')) {
                continue;
            }
            $pid = absint($item->get_product_id());
            if ($pid <= 0) {
                continue;
            }
            if (!isset($sales_by_product[$pid])) {
                $sales_by_product[$pid] = array('qty' => 0, 'revenue' => 0.0);
            }
            $sales_by_product[$pid]['qty']     += (int) $item->get_quantity();
            $sales_by_product[$pid]['revenue'] += (float) $item->get_total();
        }
    }

    arsort($sales_by_product);
    $top_sellers = array();
    $restock_risk = array();

    foreach (array_slice($sales_by_product, 0, $limit, true) as $pid => $stats) {
        $product = wc_get_product($pid);
        if (!$product) {
            continue;
        }
        $daily_rate  = $stats['qty'] / max(1, $days);
        $stock_qty   = $product->get_manage_stock() ? (int) $product->get_stock_quantity() : null;
        $days_left   = ($stock_qty !== null && $daily_rate > 0) ? round($stock_qty / $daily_rate, 1) : null;

        $entry = array(
            'id'                   => $pid,
            'name'                 => $product->get_name(),
            'sku'                  => $product->get_sku(),
            'units_sold'           => $stats['qty'],
            'revenue'              => round($stats['revenue'], 2),
            'daily_velocity'       => round($daily_rate, 2),
            'stock_quantity'       => $stock_qty,
            'estimated_days_left'  => $days_left,
            'stock_status'         => $product->get_stock_status(),
        );
        $top_sellers[] = $entry;
        if ($days_left !== null && $days_left <= 14) {
            $restock_risk[] = $entry;
        }
    }

    // Slow movers: published in-stock products with zero sales in window
    $sold_ids    = array_keys($sales_by_product);
    $slow_args   = array(
        'status'       => 'publish',
        'stock_status' => 'instock',
        'limit'        => $limit,
        'orderby'      => 'date',
        'order'        => 'ASC',
    );
    if (!empty($sold_ids)) {
        $slow_args['exclude'] = $sold_ids;
    }
    $slow_movers = array();
    foreach (wc_get_products($slow_args) as $p) {
        $slow_movers[] = array(
            'id'             => $p->get_id(),
            'name'           => $p->get_name(),
            'sku'            => $p->get_sku(),
            'regular_price'  => $p->get_regular_price(),
            'stock_quantity' => $p->get_stock_quantity(),
        );
    }

    return array(
        'period_days'    => $days,
        'orders_scanned' => count($orders),
        'currency'       => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'USD',
        'top_sellers'    => $top_sellers,
        'restock_alerts' => $restock_risk,
        'zero_sale_items' => $slow_movers,
    );
}

/**
 * Tool: get_catalog_summary
 *
 * @return array<string, mixed>
 */
function qgpe_mcp_tool_get_catalog_summary() {
    $counts     = wp_count_posts('product');
    $categories = get_terms(array(
        'taxonomy'   => 'product_cat',
        'hide_empty' => false,
        'number'     => 50,
    ));

    $cat_list = array();
    if (!is_wp_error($categories)) {
        foreach ($categories as $cat) {
            $cat_list[] = array(
                'id'    => (int) $cat->term_id,
                'name'  => $cat->name,
                'slug'  => $cat->slug,
                'count' => (int) $cat->count,
            );
        }
    }

    return array(
        'store_name' => get_bloginfo('name'),
        'currency'   => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'USD',
        'counts'     => array(
            'publish' => isset($counts->publish) ? (int) $counts->publish : 0,
            'draft'   => isset($counts->draft) ? (int) $counts->draft : 0,
            'private' => isset($counts->private) ? (int) $counts->private : 0,
            'trash'   => isset($counts->trash) ? (int) $counts->trash : 0,
        ),
        'categories' => $cat_list,
        'pro_active' => function_exists('qgpe_is_pro_active') && qgpe_is_pro_active(),
    );
}

/* ==========================================================================
   AJAX: GENERATE / TOGGLE / REVOKE MCP TOKEN FROM SETTINGS PAGE
   ========================================================================== */

add_action('wp_ajax_qgpe_mcp_manage_token', 'qgpe_mcp_manage_token_callback');
function qgpe_mcp_manage_token_callback() {
    check_ajax_referer('qgpe_general_nonce', 'nonce');
    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error(__('Access denied.', 'quickgrid-product-editor'));
    }

    $op = isset($_POST['op']) ? sanitize_key(wp_unslash($_POST['op'])) : '';

    if ($op === 'toggle') {
        $enabled = (isset($_POST['enabled']) && sanitize_key(wp_unslash($_POST['enabled'])) === 'yes') ? 'yes' : 'no';
        update_option('qgpe_mcp_enabled', $enabled, false);
        wp_send_json_success(array('enabled' => $enabled));
    }

    if ($op === 'generate') {
        $raw = qgpe_mcp_generate_token();
        update_option('qgpe_mcp_enabled', 'yes', false);
        wp_send_json_success(array(
            'token'    => $raw,
            'prefix'   => get_option('qgpe_mcp_token_prefix', ''),
            'created'  => get_option('qgpe_mcp_token_created', ''),
            'enabled'  => 'yes',
            'endpoint' => rest_url('quickgrid/v1/mcp'),
        ));
    }

    if ($op === 'revoke') {
        delete_option('qgpe_mcp_token_hash');
        delete_option('qgpe_mcp_token_prefix');
        delete_option('qgpe_mcp_token_created');
        update_option('qgpe_mcp_enabled', 'no', false);
        wp_send_json_success(array('revoked' => true));
    }

    wp_send_json_error(__('Invalid MCP action.', 'quickgrid-product-editor'));
}
