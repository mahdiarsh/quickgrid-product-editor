<?php
/**
 * Built-in AI Product Assistant (BYOK) & AI/MCP Settings Tab — Free Core
 *
 * Strictly opt-in: sends zero data to external AI providers unless the store
 * administrator explicitly enters their own API key (OpenAI, Google Gemini,
 * Anthropic Claude, or OpenAI-compatible endpoint) and clicks Generate.
 * Uses only the standard WordPress HTTP API (`wp_remote_post`).
 *
 * @package QuickGrid_Product_Editor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Retrieve stored AI configuration safely.
 *
 * @return array<string, string>
 */
function qgpe_ai_get_config() {
    $provider = sanitize_key((string) get_option('qgpe_ai_provider', 'openai'));
    if (!in_array($provider, array('openai', 'gemini', 'anthropic', 'custom'), true)) {
        $provider = 'openai';
    }

    $default_models = array(
        'openai'    => 'gpt-4o-mini',
        'gemini'    => 'gemini-2.5-flash',
        'anthropic' => 'claude-3-5-haiku-latest',
        'custom'    => 'gpt-4o-mini',
    );

    $model = trim((string) get_option('qgpe_ai_model', ''));
    if ($model === '') {
        $model = $default_models[$provider];
    }

    return array(
        'provider'   => $provider,
        'model'      => $model,
        'api_key'    => trim((string) get_option('qgpe_ai_api_key', '')),
        'custom_url' => esc_url_raw((string) get_option('qgpe_ai_custom_url', '')),
        'language'   => sanitize_text_field((string) get_option('qgpe_ai_language', 'auto')),
        'tone'       => sanitize_key((string) get_option('qgpe_ai_tone', 'ecommerce')),
    );
}

/**
 * Call the configured BYOK AI provider using WordPress HTTP API (`wp_remote_post`).
 *
 * @param string $system_prompt System instructions.
 * @param string $user_prompt   User task prompt.
 * @param string $image_b64     Optional base64-encoded image for Vision models.
 * @param string $image_mime    Optional image MIME type (e.g. image/jpeg, image/png).
 * @return string|WP_Error Raw assistant text response.
 */
function qgpe_ai_call_provider($system_prompt, $user_prompt, $image_b64 = '', $image_mime = 'image/jpeg') {
    $cfg = qgpe_ai_get_config();
    if ($cfg['api_key'] === '') {
        return new WP_Error(
            'qgpe_ai_missing_key',
            __('Please enter your AI API key in QuickGrid → Settings → AI & MCP first.', 'quickgrid-product-editor')
        );
    }

    $timeout = 45;

    if ($cfg['provider'] === 'gemini') {
        $endpoint = sprintf(
            'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
            rawurlencode($cfg['model']),
            rawurlencode($cfg['api_key'])
        );

        $parts = array(array('text' => $user_prompt));
        if ($image_b64 !== '') {
            $parts[] = array(
                'inline_data' => array(
                    'mime_type' => $image_mime,
                    'data'      => $image_b64,
                ),
            );
        }

        $payload = array(
            'systemInstruction' => array(
                'parts' => array(array('text' => $system_prompt)),
            ),
            'contents'          => array(
                array('role' => 'user', 'parts' => $parts),
            ),
            'generationConfig'  => array(
                'temperature'      => 0.5,
                'responseMimeType' => 'application/json',
            ),
        );

        $response = wp_remote_post($endpoint, array(
            'timeout' => $timeout,
            'headers' => array('Content-Type' => 'application/json'),
            'body'    => wp_json_encode($payload),
        ));

        if (is_wp_error($response)) {
            return $response;
        }
        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if ($code < 200 || $code >= 300 || !is_array($data)) {
            $err = isset($data['error']['message']) ? (string) $data['error']['message'] : ('HTTP ' . $code);
            return new WP_Error('qgpe_ai_http_error', 'Gemini API error: ' . $err);
        }
        $text = isset($data['candidates'][0]['content']['parts'][0]['text']) ? (string) $data['candidates'][0]['content']['parts'][0]['text'] : '';
        return $text !== '' ? $text : new WP_Error('qgpe_ai_empty', 'Empty response from Gemini.');
    }

    if ($cfg['provider'] === 'anthropic') {
        $content = array();
        if ($image_b64 !== '') {
            $content[] = array(
                'type'   => 'image',
                'source' => array(
                    'type'       => 'base64',
                    'media_type' => $image_mime,
                    'data'       => $image_b64,
                ),
            );
        }
        $content[] = array('type' => 'text', 'text' => $user_prompt);

        $payload = array(
            'model'      => $cfg['model'],
            'max_tokens' => 1500,
            'system'     => $system_prompt,
            'messages'   => array(
                array('role' => 'user', 'content' => $content),
            ),
        );

        $response = wp_remote_post('https://api.anthropic.com/v1/messages', array(
            'timeout' => $timeout,
            'headers' => array(
                'Content-Type'      => 'application/json',
                'x-api-key'         => $cfg['api_key'],
                'anthropic-version' => '2023-06-01',
            ),
            'body'    => wp_json_encode($payload),
        ));

        if (is_wp_error($response)) {
            return $response;
        }
        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if ($code < 200 || $code >= 300 || !is_array($data)) {
            $err = isset($data['error']['message']) ? (string) $data['error']['message'] : ('HTTP ' . $code);
            return new WP_Error('qgpe_ai_http_error', 'Anthropic API error: ' . $err);
        }
        $text = isset($data['content'][0]['text']) ? (string) $data['content'][0]['text'] : '';
        return $text !== '' ? $text : new WP_Error('qgpe_ai_empty', 'Empty response from Claude.');
    }

    // OpenAI or OpenAI-compatible endpoint
    $endpoint = ($cfg['provider'] === 'custom' && $cfg['custom_url'] !== '')
        ? $cfg['custom_url']
        : 'https://api.openai.com/v1/chat/completions';

    $user_content = $user_prompt;
    if ($image_b64 !== '') {
        $user_content = array(
            array('type' => 'text', 'text' => $user_prompt),
            array(
                'type'      => 'image_url',
                'image_url' => array('url' => 'data:' . $image_mime . ';base64,' . $image_b64),
            ),
        );
    }

    $payload = array(
        'model'           => $cfg['model'],
        'temperature'     => 0.5,
        'response_format' => array('type' => 'json_object'),
        'messages'        => array(
            array('role' => 'system', 'content' => $system_prompt),
            array('role' => 'user', 'content' => $user_content),
        ),
    );

    $response = wp_remote_post($endpoint, array(
        'timeout' => $timeout,
        'headers' => array(
            'Content-Type'  => 'application/json',
            'Authorization' => 'Bearer ' . $cfg['api_key'],
        ),
        'body'    => wp_json_encode($payload),
    ));

    if (is_wp_error($response)) {
        return $response;
    }
    $code = wp_remote_retrieve_response_code($response);
    $data = json_decode(wp_remote_retrieve_body($response), true);
    if ($code < 200 || $code >= 300 || !is_array($data)) {
        $err = isset($data['error']['message']) ? (string) $data['error']['message'] : ('HTTP ' . $code);
        return new WP_Error('qgpe_ai_http_error', 'OpenAI API error: ' . $err);
    }
    $text = isset($data['choices'][0]['message']['content']) ? (string) $data['choices'][0]['message']['content'] : '';
    return $text !== '' ? $text : new WP_Error('qgpe_ai_empty', 'Empty response from AI provider.');
}

/**
 * Safely parse a JSON object returned by an LLM (strips markdown code fences if present).
 *
 * @param string $raw Raw model output.
 * @return array<string, mixed>|WP_Error
 */
function qgpe_ai_parse_json_response($raw) {
    $clean = trim((string) $raw);
    $clean = preg_replace('/^```(?:json)?\s*/i', '', $clean);
    $clean = preg_replace('/\s*```$/', '', $clean);

    $decoded = json_decode($clean, true);
    if (is_array($decoded)) {
        return $decoded;
    }

    if (preg_match('/\{[\s\S]*\}/', $clean, $m)) {
        $decoded = json_decode($m[0], true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }

    return new WP_Error('qgpe_ai_bad_json', __('AI returned an unexpected format. Please try again.', 'quickgrid-product-editor'));
}

/**
 * Resolve natural language name for AI prompt output.
 *
 * @return string
 */
function qgpe_ai_target_language_name() {
    $cfg = qgpe_ai_get_config();
    if ($cfg['language'] !== '' && $cfg['language'] !== 'auto') {
        return $cfg['language'];
    }
    $resolved = function_exists('qgpe_get_resolved_language') ? qgpe_get_resolved_language() : 'en_US';
    $map      = array(
        'en_US' => 'English',
        'fa_IR' => 'Persian (Farsi)',
        'ar'    => 'Arabic',
        'de_DE' => 'German',
        'es_ES' => 'Spanish',
        'fr_FR' => 'French',
        'it_IT' => 'Italian',
        'pt_BR' => 'Portuguese (Brazil)',
        'nl_NL' => 'Dutch',
        'pl_PL' => 'Polish',
        'tr_TR' => 'Turkish',
        'ja'    => 'Japanese',
        'zh_CN' => 'Simplified Chinese',
        'ko_KR' => 'Korean',
    );
    return isset($map[$resolved]) ? $map[$resolved] : 'English';
}

/* ==========================================================================
   AJAX: TEST AI CONNECTION & SINGLE-PRODUCT AI GENERATOR (FREE CORE)
   ========================================================================== */

add_action('wp_ajax_qgpe_ai_test_connection', 'qgpe_ai_test_connection_callback');
function qgpe_ai_test_connection_callback() {
    check_ajax_referer('qgpe_general_nonce', 'nonce');
    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error(__('Access denied.', 'quickgrid-product-editor'));
    }

    $res = qgpe_ai_call_provider(
        'Return strictly valid JSON: {"status":"ok","message":"Connected"}',
        'Confirm connection.'
    );
    if (is_wp_error($res)) {
        wp_send_json_error($res->get_error_message());
    }
    wp_send_json_success(array('message' => __('AI provider connected successfully!', 'quickgrid-product-editor')));
}

add_action('wp_ajax_qgpe_ai_generate_single', 'qgpe_ai_generate_single_callback');
function qgpe_ai_generate_single_callback() {
    check_ajax_referer('qgpe_save_nonce', 'nonce');
    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error(__('Access denied.', 'quickgrid-product-editor'));
    }

    $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
    $field      = isset($_POST['field']) ? sanitize_key(wp_unslash($_POST['field'])) : 'all_copy';
    $title      = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';
    $sku        = isset($_POST['sku']) ? sanitize_text_field(wp_unslash($_POST['sku'])) : '';
    $focus_kw   = isset($_POST['focus_kw']) ? sanitize_text_field(wp_unslash($_POST['focus_kw'])) : '';
    $short_desc = isset($_POST['short_desc']) ? sanitize_text_field(wp_unslash($_POST['short_desc'])) : '';
    $categories = isset($_POST['categories']) ? sanitize_text_field(wp_unslash($_POST['categories'])) : '';

    if ($title === '' && $product_id > 0) {
        $product = wc_get_product($product_id);
        if ($product) {
            $title = $product->get_name();
            if ($sku === '') {
                $sku = $product->get_sku();
            }
        }
    }

    if ($title === '') {
        wp_send_json_error(__('Please enter a product title first.', 'quickgrid-product-editor'));
    }

    $lang = qgpe_ai_target_language_name();
    $tone = qgpe_ai_get_config()['tone'];

    $ctx = 'Product Title: ' . $title
        . ($sku !== '' ? "\nSKU: " . $sku : '')
        . ($focus_kw !== '' ? "\nFocus Keyword: " . $focus_kw : '')
        . ($categories !== '' ? "\nCategories: " . $categories : '')
        . ($short_desc !== '' ? "\nShort Description: " . $short_desc : '');

    if ($field === 'title') {
        $system = 'You are a senior WooCommerce e-commerce copywriter. Return ONLY valid JSON: {"title":"clear, high-converting, SEO-friendly product title (under 75 chars)"}. Language: ' . $lang . '. Tone: ' . $tone . '.';
        $user   = $ctx . "\nSuggest an improved, clean product title.";
    } elseif ($field === 'short_desc') {
        $system = 'You are a senior WooCommerce copywriter. Return ONLY valid JSON: {"short_description":"2-3 concise, persuasive sentences highlighting key benefits"}. Language: ' . $lang . '. Tone: ' . $tone . '.';
        $user   = $ctx . "\nWrite a compelling short description.";
    } elseif ($field === 'full_desc') {
        $system = 'You are a senior WooCommerce SEO copywriter. Return ONLY valid JSON: {"description":"rich HTML product description (280-360 words) using <p>, <h2>, <h3>, <ul>, <li> tags. Naturally include the product name / focus keyword in the opening paragraph and one heading."}. Language: ' . $lang . '. Tone: ' . $tone . '.';
        $user   = $ctx . "\nWrite a detailed, scannable HTML product description.";
    } elseif ($field === 'specs') {
        $system = 'You are a WooCommerce catalog specialist. Return ONLY valid JSON: {"specs":[{"key":"Spec Name","value":"Realistic Value"}]}. Provide 5-7 useful technical specs. Language: ' . $lang . '.';
        $user   = $ctx . "\nSuggest a clean technical specification table for this product.";
    } elseif ($field === 'seo_focuskw') {
        $system = 'You are a WooCommerce SEO expert. Return ONLY valid JSON: {"seo_focuskw":"2-4 word high-intent buyer search keyword"}. Language: ' . $lang . '.';
        $user   = $ctx . "\nSuggest the single best SEO focus keyword.";
    } elseif ($field === 'seo_title') {
        $system = 'You are a WooCommerce SEO expert. Return ONLY valid JSON: {"seo_title":"compelling SEO title strictly 45-60 characters long that includes the focus keyword near the start"}. Language: ' . $lang . '.';
        $user   = $ctx . "\nWrite an optimal Google SEO title.";
    } elseif ($field === 'seo_metadesc') {
        $system = 'You are a WooCommerce SEO expert. Return ONLY valid JSON: {"seo_metadesc":"persuasive meta description strictly 135-155 characters long containing the focus keyword and a subtle call-to-action"}. Language: ' . $lang . '.';
        $user   = $ctx . "\nWrite an optimal Google meta description.";
    } elseif ($field === 'seo_all') {
        $system = 'You are a WooCommerce SEO expert targeting a 100/100 SEO score. Return ONLY valid JSON: {"seo_focuskw":"2-4 word buyer keyword","seo_title":"45-60 chars starting with seo_focuskw","seo_metadesc":"135-155 chars containing seo_focuskw with clear CTA"}. Language: ' . $lang . '.';
        $user   = $ctx . "\nGenerate focus keyword, SEO title, and meta description together.";
    } else {
        $system = 'You are a senior WooCommerce e-commerce copywriter. Return ONLY valid JSON with exact keys: '
            . '{"short_description":"2-3 concise sentences","description":"well-structured HTML using <p>, <h2>, <ul>, <li> tags (250-340 words)","specs":[{"key":"Attribute","value":"Detail"}]}. '
            . 'Write naturally in ' . $lang . '. Tone: ' . $tone . '. Never invent fake prices or guarantees.';
        $user   = $ctx . "\nGenerate compelling short_description, HTML description, and 4-6 clean technical specs.";
    }

    $raw = qgpe_ai_call_provider($system, $user);
    if (is_wp_error($raw)) {
        wp_send_json_error($raw->get_error_message());
    }

    $parsed = qgpe_ai_parse_json_response($raw);
    if (is_wp_error($parsed)) {
        wp_send_json_error($parsed->get_error_message());
    }

    $clean_specs = array();
    if (!empty($parsed['specs']) && is_array($parsed['specs'])) {
        foreach (array_slice($parsed['specs'], 0, 12) as $sp) {
            if (is_array($sp) && !empty($sp['key']) && isset($sp['value'])) {
                $clean_specs[] = array(
                    'key'   => sanitize_text_field((string) $sp['key']),
                    'value' => sanitize_text_field((string) $sp['value']),
                );
            }
        }
    }

    wp_send_json_success(array(
        'field'             => $field,
        'title'             => isset($parsed['title']) ? sanitize_text_field((string) $parsed['title']) : '',
        'short_description' => isset($parsed['short_description']) ? wp_kses_post((string) $parsed['short_description']) : '',
        'description'       => isset($parsed['description']) ? wp_kses_post((string) $parsed['description']) : '',
        'seo_focuskw'       => isset($parsed['seo_focuskw']) ? sanitize_text_field((string) $parsed['seo_focuskw']) : '',
        'seo_title'         => isset($parsed['seo_title']) ? sanitize_text_field((string) $parsed['seo_title']) : '',
        'seo_metadesc'      => isset($parsed['seo_metadesc']) ? sanitize_text_field((string) $parsed['seo_metadesc']) : '',
        'specs'             => $clean_specs,
    ));
}

/* ==========================================================================
   SETTINGS TAB: "AI & MCP" (REGISTERED IN QUICKGRID SETTINGS FOR FREE & PRO)
   ========================================================================== */

add_action('qgpe_settings_tabs', 'qgpe_render_ai_mcp_settings_tab_link', 5, 2);
function qgpe_render_ai_mcp_settings_tab_link($active_tab, $i18n) {
    $label = !empty($i18n['tab_ai_mcp']) ? $i18n['tab_ai_mcp'] : __('AI & MCP', 'quickgrid-product-editor');
    $cls   = ($active_tab === 'ai_mcp') ? 'nav-tab nav-tab-active' : 'nav-tab';
    echo '<a href="' . esc_url(admin_url('admin.php?page=quickgrid-settings&tab=ai_mcp')) . '" class="' . esc_attr($cls) . '">✨ ' . esc_html($label) . '</a>';
}

add_action('qgpe_handle_pro_settings_post', 'qgpe_handle_ai_mcp_settings_save', 5, 1);
function qgpe_handle_ai_mcp_settings_save($i18n) {
    if (!isset($_POST['qgpe_save_ai_settings'])) {
        return;
    }
    if (!isset($_POST['qgpe_ai_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['qgpe_ai_nonce'])), 'qgpe_save_ai_settings_action')) {
        return;
    }
    if (!current_user_can('manage_woocommerce')) {
        return;
    }

    $provider = isset($_POST['qgpe_ai_provider']) ? sanitize_key(wp_unslash($_POST['qgpe_ai_provider'])) : 'openai';
    if (!in_array($provider, array('openai', 'gemini', 'anthropic', 'custom'), true)) {
        $provider = 'openai';
    }
    update_option('qgpe_ai_provider', $provider, false);
    update_option('qgpe_ai_model', isset($_POST['qgpe_ai_model']) ? sanitize_text_field(wp_unslash($_POST['qgpe_ai_model'])) : '', false);
    update_option('qgpe_ai_custom_url', isset($_POST['qgpe_ai_custom_url']) ? esc_url_raw(wp_unslash($_POST['qgpe_ai_custom_url'])) : '', false);
    update_option('qgpe_ai_language', isset($_POST['qgpe_ai_language']) ? sanitize_text_field(wp_unslash($_POST['qgpe_ai_language'])) : 'auto', false);
    update_option('qgpe_ai_tone', isset($_POST['qgpe_ai_tone']) ? sanitize_key(wp_unslash($_POST['qgpe_ai_tone'])) : 'ecommerce', false);

    if (!empty($_POST['qgpe_ai_clear_key'])) {
        delete_option('qgpe_ai_api_key');
    } elseif (isset($_POST['qgpe_ai_api_key'])) {
        $new_key = trim(sanitize_text_field(wp_unslash($_POST['qgpe_ai_api_key'])));
        if ($new_key !== '') {
            update_option('qgpe_ai_api_key', $new_key, false);
        }
    }

    echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('AI Assistant settings saved successfully.', 'quickgrid-product-editor') . '</p></div>';
}

add_action('qgpe_settings_tab_content', 'qgpe_render_ai_mcp_settings_tab', 5, 2);
function qgpe_render_ai_mcp_settings_tab($active_tab, $i18n) {
    if ($active_tab !== 'ai_mcp') {
        return;
    }

    $mcp_enabled  = get_option('qgpe_mcp_enabled', 'no') === 'yes';
    $token_prefix = (string) get_option('qgpe_mcp_token_prefix', '');
    $token_date   = (string) get_option('qgpe_mcp_token_created', '');
    $endpoint_url = rest_url('quickgrid/v1/mcp');
    $is_pro       = function_exists('qgpe_is_pro_active') && qgpe_is_pro_active();
    $mcp_tools    = function_exists('qgpe_mcp_get_registered_tools') ? qgpe_mcp_get_registered_tools() : array();

    $ai_cfg       = qgpe_ai_get_config();
    $has_ai_key   = ($ai_cfg['api_key'] !== '');
    $gen_nonce    = wp_create_nonce('qgpe_general_nonce');

    $sample_config = wp_json_encode(array(
        'mcpServers' => array(
            'quickgrid-woocommerce' => array(
                'url'     => $endpoint_url,
                'headers' => array(
                    'Authorization' => 'Bearer YOUR_QUICKGRID_MCP_TOKEN',
                ),
            ),
        ),
    ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    ?>
    <div class="qpe-settings-grid" id="qgpe-ai-mcp-settings-wrap" data-nonce="<?php echo esc_attr($gen_nonce); ?>" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(380px, 1fr)); gap: 20px;">
        <!-- CARD 1: BUILT-IN MCP SERVER -->
        <div class="qpe-card">
            <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; margin-bottom:10px;">
                <h3 style="margin:0;">🤖 <?php esc_html_e('Built-in MCP Server (Claude & ChatGPT)', 'quickgrid-product-editor'); ?></h3>
                <span style="padding:3px 10px; border-radius:999px; font-size:11px; font-weight:700; background:<?php echo $mcp_enabled ? '#dcfce7; color:#166534;' : '#f1f5f9; color:#475569;'; ?>">
                    <?php echo $mcp_enabled ? esc_html__('Active', 'quickgrid-product-editor') : esc_html__('Disabled', 'quickgrid-product-editor'); ?>
                </span>
            </div>
            <p class="description" style="margin-bottom:14px;">
                <?php esc_html_e('Connect Claude Desktop, ChatGPT Developer Mode, or Cursor directly to your WooCommerce catalog using the open Model Context Protocol (MCP). Strictly opt-in and protected by a salted Bearer token.', 'quickgrid-product-editor'); ?>
            </p>

            <div class="qpe-form-group" style="margin-bottom:14px;">
                <label style="display:flex; align-items:center; gap:8px; font-weight:600; cursor:pointer;">
                    <input type="checkbox" id="qgpe-mcp-enable-toggle" <?php checked($mcp_enabled); ?> />
                    <span><?php esc_html_e('Enable QuickGrid MCP REST Endpoint', 'quickgrid-product-editor'); ?></span>
                </label>
            </div>

            <div class="qpe-form-group" style="margin-bottom:14px;">
                <label style="font-weight:600; display:block; margin-bottom:5px;"><?php esc_html_e('MCP Server Endpoint URL:', 'quickgrid-product-editor'); ?></label>
                <div style="display:flex; gap:6px;">
                    <input type="text" readonly class="widefat" id="qgpe-mcp-endpoint-url" value="<?php echo esc_attr($endpoint_url); ?>" dir="ltr" style="font-family:monospace; background:#f8fafc;" />
                    <button type="button" class="button" id="qgpe-copy-mcp-url"><?php esc_html_e('Copy', 'quickgrid-product-editor'); ?></button>
                </div>
            </div>

            <div class="qpe-form-group" style="margin-bottom:14px;">
                <label style="font-weight:600; display:block; margin-bottom:5px;"><?php esc_html_e('MCP Bearer Token:', 'quickgrid-product-editor'); ?></label>
                <?php if ($token_prefix !== '') : ?>
                    <div style="font-family:monospace; font-size:12px; color:#334155; background:#f8fafc; border:1px solid #e2e8f0; border-radius:6px; padding:8px 10px; margin-bottom:8px;" dir="ltr">
                        <?php echo esc_html($token_prefix); ?>
                        <?php if ($token_date !== '') : ?>
                            <span style="color:#64748b; margin-left:8px;">(<?php echo esc_html($token_date); ?>)</span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <div id="qgpe-mcp-new-token-box" style="display:none; background:#ecfdf5; border:1px solid #6ee7b7; border-radius:8px; padding:10px 12px; margin-bottom:10px;">
                    <strong style="display:block; color:#065f46; font-size:12px; margin-bottom:4px;">
                        <?php esc_html_e('Copy this token now — it will not be shown again:', 'quickgrid-product-editor'); ?>
                    </strong>
                    <div style="display:flex; gap:6px;">
                        <input type="text" readonly id="qgpe-mcp-new-token-val" class="widefat" dir="ltr" style="font-family:monospace; background:#fff;" />
                        <button type="button" class="button button-primary" id="qgpe-copy-mcp-token"><?php esc_html_e('Copy', 'quickgrid-product-editor'); ?></button>
                    </div>
                </div>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <button type="button" class="button button-primary" id="qgpe-mcp-gen-btn">
                        <?php echo $token_prefix !== '' ? esc_html__('Rotate Token', 'quickgrid-product-editor') : esc_html__('Generate MCP Token', 'quickgrid-product-editor'); ?>
                    </button>
                    <?php if ($token_prefix !== '') : ?>
                        <button type="button" class="button" id="qgpe-mcp-revoke-btn" style="color:#b91c1c; border-color:#fecaca;">
                            <?php esc_html_e('Revoke Token', 'quickgrid-product-editor'); ?>
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="qpe-form-group" style="margin-bottom:14px;">
                <label style="font-weight:600; display:block; margin-bottom:5px;"><?php esc_html_e('Client JSON Config (Claude / Cursor / ChatGPT):', 'quickgrid-product-editor'); ?></label>
                <textarea readonly rows="8" class="widefat" id="qgpe-mcp-config-json" dir="ltr" style="font-family:monospace; font-size:11.5px; background:#0f172a; color:#e2e8f0; border-radius:8px; padding:10px;"><?php echo esc_textarea($sample_config); ?></textarea>
            </div>

            <div style="font-size:12px; color:#475569; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:10px 12px;">
                <strong><?php echo esc_html(sprintf(__('Active MCP Tools (%d):', 'quickgrid-product-editor'), count($mcp_tools))); ?></strong>
                <div style="margin-top:6px; display:flex; flex-wrap:wrap; gap:6px;">
                    <?php foreach ($mcp_tools as $tool) : ?>
                        <code style="background:#eef2ff; color:#3730a3; padding:2px 7px; border-radius:5px; font-size:11px;"><?php echo esc_html($tool['name']); ?></code>
                    <?php endforeach; ?>
                </div>
                <?php if (!$is_pro) : ?>
                    <p style="margin:8px 0 0; color:#64748b;">
                        <?php esc_html_e('Free includes full read-only catalog search, missing-data audits & HPOS sales velocity analytics. QuickGrid Pro adds preview-first bulk pricing, product edits, creation & 1-click batch rollback.', 'quickgrid-product-editor'); ?>
                    </p>
                <?php endif; ?>
            </div>
        </div>

        <!-- CARD 2: BYOK AI ASSISTANT -->
        <div class="qpe-card">
            <h3 style="margin-top:0;">✨ <?php esc_html_e('AI Product & SEO Assistant (BYOK)', 'quickgrid-product-editor'); ?></h3>
            <p class="description" style="margin-bottom:14px;">
                <?php esc_html_e('Bring Your Own API Key (OpenAI, Google Gemini, Anthropic Claude, or any OpenAI-compatible endpoint). Zero subscription markup — requests go directly from your WordPress server to your chosen provider only when you click Generate.', 'quickgrid-product-editor'); ?>
            </p>

            <form method="post" action="">
                <?php wp_nonce_field('qgpe_save_ai_settings_action', 'qgpe_ai_nonce'); ?>

                <div class="qpe-form-group" style="margin-bottom:14px;">
                    <label style="font-weight:600; display:block; margin-bottom:5px;"><?php esc_html_e('AI Provider:', 'quickgrid-product-editor'); ?></label>
                    <select name="qgpe_ai_provider" id="qgpe-ai-provider-sel" class="widefat" style="height:38px !important;">
                        <option value="openai" <?php selected($ai_cfg['provider'], 'openai'); ?>>OpenAI (GPT-4o-mini / GPT-4o)</option>
                        <option value="gemini" <?php selected($ai_cfg['provider'], 'gemini'); ?>>Google Gemini (gemini-2.5-flash)</option>
                        <option value="anthropic" <?php selected($ai_cfg['provider'], 'anthropic'); ?>>Anthropic Claude (claude-3-5-haiku / sonnet)</option>
                        <option value="custom" <?php selected($ai_cfg['provider'], 'custom'); ?>>Custom OpenAI-Compatible (OpenRouter / Groq / Ollama)</option>
                    </select>
                </div>

                <div class="qpe-form-group" style="margin-bottom:14px;">
                    <label style="font-weight:600; display:block; margin-bottom:5px;"><?php esc_html_e('Model Name (leave blank for default):', 'quickgrid-product-editor'); ?></label>
                    <input type="text" name="qgpe_ai_model" class="widefat" dir="ltr" value="<?php echo esc_attr((string) get_option('qgpe_ai_model', '')); ?>" placeholder="<?php echo esc_attr($ai_cfg['model']); ?>" />
                </div>

                <div class="qpe-form-group" id="qgpe-ai-custom-url-wrap" style="margin-bottom:14px; display:<?php echo $ai_cfg['provider'] === 'custom' ? 'block' : 'none'; ?>;">
                    <label style="font-weight:600; display:block; margin-bottom:5px;"><?php esc_html_e('Custom Chat Completions URL:', 'quickgrid-product-editor'); ?></label>
                    <input type="url" name="qgpe_ai_custom_url" class="widefat" dir="ltr" value="<?php echo esc_attr($ai_cfg['custom_url']); ?>" placeholder="https://openrouter.ai/api/v1/chat/completions" />
                </div>

                <div class="qpe-form-group" style="margin-bottom:14px;">
                    <label style="font-weight:600; display:block; margin-bottom:5px;">
                        <?php esc_html_e('API Key:', 'quickgrid-product-editor'); ?>
                        <?php if ($has_ai_key) : ?>
                            <span style="color:#16a34a; font-weight:600; font-size:12px;">(✓ <?php esc_html_e('Saved — leave blank to keep current key', 'quickgrid-product-editor'); ?>)</span>
                        <?php endif; ?>
                    </label>
                    <input type="password" name="qgpe_ai_api_key" class="widefat" dir="ltr" autocomplete="new-password" value="" placeholder="<?php echo $has_ai_key ? '••••••••••••••••••••••••' : 'sk-... / AIza...'; ?>" />
                    <?php if ($has_ai_key) : ?>
                        <label style="display:inline-flex; align-items:center; gap:5px; margin-top:6px; font-size:12px; color:#b91c1c;">
                            <input type="checkbox" name="qgpe_ai_clear_key" value="1" />
                            <?php esc_html_e('Remove saved API key', 'quickgrid-product-editor'); ?>
                        </label>
                    <?php endif; ?>
                </div>

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:16px;">
                    <div>
                        <label style="font-weight:600; display:block; margin-bottom:5px;"><?php esc_html_e('Output Language:', 'quickgrid-product-editor'); ?></label>
                        <select name="qgpe_ai_language" class="widefat" style="height:36px !important;">
                            <option value="auto" <?php selected($ai_cfg['language'], 'auto'); ?>><?php esc_html_e('Auto (Match Plugin Language)', 'quickgrid-product-editor'); ?></option>
                            <option value="English" <?php selected($ai_cfg['language'], 'English'); ?>>English</option>
                            <option value="Persian (Farsi)" <?php selected($ai_cfg['language'], 'Persian (Farsi)'); ?>>فارسی (Persian)</option>
                            <option value="Arabic" <?php selected($ai_cfg['language'], 'Arabic'); ?>>العربية (Arabic)</option>
                            <option value="Dutch" <?php selected($ai_cfg['language'], 'Dutch'); ?>>Nederlands (Dutch)</option>
                            <option value="German" <?php selected($ai_cfg['language'], 'German'); ?>>Deutsch (German)</option>
                            <option value="Spanish" <?php selected($ai_cfg['language'], 'Spanish'); ?>>Español (Spanish)</option>
                            <option value="French" <?php selected($ai_cfg['language'], 'French'); ?>>Français (French)</option>
                            <option value="Italian" <?php selected($ai_cfg['language'], 'Italian'); ?>>Italiano (Italian)</option>
                            <option value="Portuguese" <?php selected($ai_cfg['language'], 'Portuguese'); ?>>Português</option>
                            <option value="Polish" <?php selected($ai_cfg['language'], 'Polish'); ?>>Polski</option>
                            <option value="Turkish" <?php selected($ai_cfg['language'], 'Turkish'); ?>>Türkçe</option>
                            <option value="Japanese" <?php selected($ai_cfg['language'], 'Japanese'); ?>>日本語</option>
                            <option value="Simplified Chinese" <?php selected($ai_cfg['language'], 'Simplified Chinese'); ?>>简体中文</option>
                            <option value="Korean" <?php selected($ai_cfg['language'], 'Korean'); ?>>한국어</option>
                        </select>
                    </div>
                    <div>
                        <label style="font-weight:600; display:block; margin-bottom:5px;"><?php esc_html_e('Writing Tone:', 'quickgrid-product-editor'); ?></label>
                        <select name="qgpe_ai_tone" class="widefat" style="height:36px !important;">
                            <option value="ecommerce" <?php selected($ai_cfg['tone'], 'ecommerce'); ?>><?php esc_html_e('Professional E-Commerce', 'quickgrid-product-editor'); ?></option>
                            <option value="persuasive" <?php selected($ai_cfg['tone'], 'persuasive'); ?>><?php esc_html_e('Conversion / Persuasive', 'quickgrid-product-editor'); ?></option>
                            <option value="technical" <?php selected($ai_cfg['tone'], 'technical'); ?>><?php esc_html_e('Technical & Concise', 'quickgrid-product-editor'); ?></option>
                        </select>
                    </div>
                </div>

                <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                    <button type="submit" name="qgpe_save_ai_settings" value="1" class="button button-primary">
                        <?php esc_html_e('Save AI Settings', 'quickgrid-product-editor'); ?>
                    </button>
                    <button type="button" class="button" id="qgpe-ai-test-btn">
                        <?php esc_html_e('Test Connection', 'quickgrid-product-editor'); ?>
                    </button>
                    <span id="qgpe-ai-test-status" style="font-size:12.5px; font-weight:600;"></span>
                </div>
            </form>
        </div>
    </div>
    <?php
}
