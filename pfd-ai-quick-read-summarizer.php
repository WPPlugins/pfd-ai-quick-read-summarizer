<?php
/**
 * Plugin Name:       PFD AI Quick Read Summarizer - Fast Article TL;DR, Key Takeaways & Post Summaries
 * Plugin URI:        https://wordpress.org/plugins/pfd-ai-quick-read-summarizer/
 * Description:       Instantly adds an interactive, high-engagement AI Quick Read / Key Takeaways box to posts and pages using Google Gemini AI. Boost dwell time and SEO.
 * Version:           1.1.4
 * Requires at least: 6.0
 * Tested up to:      7.1
 * Requires PHP:      7.4
 * Author:            PaidFreeDroid
 * Author URI:        https://paidfreedroid.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pfd-ai-quick-read-summarizer
 */

if (!defined('ABSPATH')) {
    exit;
}

define('PFD_AIAS_VERSION', '1.1.4');
define('PFD_AIAS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('PFD_AIAS_PLUGIN_URL', plugin_dir_url(__FILE__));
define('PFD_AIAS_CACHE_KEY', '_pfd_aias_summary_v1_raw');

// === 1. REGISTER SETTINGS ===
function pfd_aias_register_settings() {
    register_setting('pfd_aias_settings_group', 'pfd_aias_gemini_api_key', [
        'sanitize_callback' => 'sanitize_text_field',
        'default'           => '',
    ]);

    register_setting('pfd_aias_settings_group', 'pfd_aias_model', [
        'sanitize_callback' => 'sanitize_text_field',
        'default'           => 'gemini-2.5-flash',
    ]);

    register_setting('pfd_aias_settings_group', 'pfd_aias_custom_model', [
        'sanitize_callback' => 'sanitize_text_field',
        'default'           => '',
    ]);

    register_setting('pfd_aias_settings_group', 'pfd_aias_theme_style', [
        'sanitize_callback' => 'sanitize_text_field',
        'default'           => 'auto',
    ]);

    register_setting('pfd_aias_settings_group', 'pfd_aias_accent_color', [
        'sanitize_callback' => 'sanitize_hex_color',
        'default'           => '#6366f1',
    ]);

    register_setting('pfd_aias_settings_group', 'pfd_aias_button_label', [
        'sanitize_callback' => 'sanitize_text_field',
        'default'           => 'Show Quick Read',
    ]);

    register_setting('pfd_aias_settings_group', 'pfd_aias_summary_length', [
        'sanitize_callback' => 'sanitize_text_field',
        'default'           => '3-5',
    ]);

    register_setting('pfd_aias_settings_group', 'pfd_aias_placement', [
        'sanitize_callback' => 'sanitize_text_field',
        'default'           => 'before_content',
    ]);

    register_setting('pfd_aias_settings_group', 'pfd_aias_auto_pregenerate', [
        'sanitize_callback' => 'rest_sanitize_boolean',
        'default'           => 0,
    ]);

    register_setting('pfd_aias_settings_group', 'pfd_aias_post_types', [
        'sanitize_callback' => 'pfd_aias_sanitize_array',
        'default'           => ['post'],
    ]);
}
add_action('admin_init', 'pfd_aias_register_settings');

function pfd_aias_sanitize_array($input) {
    if (!is_array($input)) {
        return ['post'];
    }
    return array_map('sanitize_key', $input);
}

// === 2. ADMIN MENU & SETTINGS PAGE ===
function pfd_aias_add_admin_menu() {
    add_options_page(
        'PFD AI Quick Read Summarizer',
        'PFD AI Summarizer',
        'manage_options',
        'pfd_ai_summarizer',
        'pfd_aias_settings_page_html'
    );
}
add_action('admin_menu', 'pfd_aias_add_admin_menu');

function pfd_aias_settings_page_html() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $api_key          = get_option('pfd_aias_gemini_api_key', '');
    $selected_model   = get_option('pfd_aias_model', 'gemini-2.5-flash');
    $custom_model     = get_option('pfd_aias_custom_model', '');
    $theme_style      = get_option('pfd_aias_theme_style', 'auto');
    $accent_color     = get_option('pfd_aias_accent_color', '#6366f1');
    $button_label     = get_option('pfd_aias_button_label', 'Show Quick Read');
    $summary_length   = get_option('pfd_aias_summary_length', '3-5');
    $placement        = get_option('pfd_aias_placement', 'before_content');
    $auto_pregen      = get_option('pfd_aias_auto_pregenerate', 0);
    $selected_ptypes  = (array) get_option('pfd_aias_post_types', ['post']);
    $all_post_types   = get_post_types(['public' => true], 'objects');
    ?>
    <div class="wrap pfd-aias-admin-wrap">
        <div class="pfd-admin-header">
            <div class="pfd-admin-branding">
                <span class="pfd-badge">v<?php echo esc_html(PFD_AIAS_VERSION); ?></span>
                <h1>PFD AI Quick Read Summarizer</h1>
            </div>
            <p class="pfd-admin-tagline">Deliver instant, AI-generated key takeaways to increase dwell time, reduce bounce rates, and enrich post UX.</p>
        </div>

        <div class="pfd-admin-layout">
            <div class="pfd-admin-main">
                <form method="post" action="options.php">
                    <?php settings_fields('pfd_aias_settings_group'); ?>

                    <!-- CARD: API Configuration -->
                    <div class="pfd-card">
                        <div class="pfd-card-header">
                            <span class="dashicons dashicons-admin-generic"></span>
                            <h2>Google Gemini AI Settings</h2>
                        </div>
                        <div class="pfd-card-body">
                            <table class="form-table">
                                <tr valign="top">
                                    <th scope="row"><label for="pfd_aias_gemini_api_key">Gemini API Key</label></th>
                                    <td>
                                        <input type="password" id="pfd_aias_gemini_api_key" name="pfd_aias_gemini_api_key" value="<?php echo esc_attr($api_key); ?>" class="regular-text" placeholder="AIzaSy..." autocomplete="off" />
                                        <p class="description">
                                            Get your free API key in seconds from the <a href="https://aistudio.google.com/app/apikey" target="_blank" rel="noopener">Google AI Studio</a>. Generous free tier included.
                                        </p>
                                    </td>
                                </tr>
                                <tr valign="top">
                                    <th scope="row"><label for="pfd_aias_model">AI Model</label></th>
                                    <td>
                                        <select id="pfd_aias_model" name="pfd_aias_model">
                                            <option value="gemini-2.5-flash" <?php selected($selected_model, 'gemini-2.5-flash'); ?>>Gemini 2.5 Flash (Recommended - Fastest & High Quality)</option>
                                            <option value="gemini-2.5-pro" <?php selected($selected_model, 'gemini-2.5-pro'); ?>>Gemini 2.5 Pro (Deepest Analysis)</option>
                                            <option value="gemini-1.5-flash" <?php selected($selected_model, 'gemini-1.5-flash'); ?>>Gemini 1.5 Flash (Legacy High Quota)</option>
                                            <option value="custom" <?php selected($selected_model, 'custom'); ?>>Custom Model Endpoint</option>
                                        </select>
                                        <div id="pfd_custom_model_wrapper" style="margin-top: 8px; <?php echo ($selected_model !== 'custom') ? 'display: none;' : ''; ?>">
                                            <input type="text" name="pfd_aias_custom_model" value="<?php echo esc_attr($custom_model); ?>" class="regular-text" placeholder="e.g. gemini-3.0-flash" />
                                            <p class="description">Enter the exact Gemini model identifier.</p>
                                        </div>
                                    </td>
                                </tr>
                                <tr valign="top">
                                    <th scope="row"><label for="pfd_aias_summary_length">Summary Length</label></th>
                                    <td>
                                        <select id="pfd_aias_summary_length" name="pfd_aias_summary_length">
                                            <option value="2-3" <?php selected($summary_length, '2-3'); ?>>2 to 3 Bullet Points (Ultra Brief)</option>
                                            <option value="3-5" <?php selected($summary_length, '3-5'); ?>>3 to 5 Bullet Points (Balanced - Recommended)</option>
                                            <option value="5-7" <?php selected($summary_length, '5-7'); ?>>5 to 7 Bullet Points (Comprehensive Deep Dive)</option>
                                        </select>
                                    </td>
                                </tr>
                            </table>
                        </div>
                    </div>

                    <!-- CARD: Appearance & Styling -->
                    <div class="pfd-card">
                        <div class="pfd-card-header">
                            <span class="dashicons dashicons-art"></span>
                            <h2>Appearance & Design</h2>
                        </div>
                        <div class="pfd-card-body">
                            <table class="form-table">
                                <tr valign="top">
                                    <th scope="row"><label for="pfd_aias_theme_style">Card Theme</label></th>
                                    <td>
                                        <select id="pfd_aias_theme_style" name="pfd_aias_theme_style">
                                            <option value="auto" <?php selected($theme_style, 'auto'); ?>>Auto Adaptive (Blends with your theme & system dark/light mode)</option>
                                            <option value="classic" <?php selected($theme_style, 'classic'); ?>>PFD Original Classic (Signature #1A1A1A Obsidian & Neon Gradient Border)</option>
                                            <option value="light" <?php selected($theme_style, 'light'); ?>>Light Card (Clean white card with subtle border & soft shadow)</option>
                                            <option value="dark" <?php selected($theme_style, 'dark'); ?>>Dark Obsidian (Sleek dark gradient container)</option>
                                            <option value="minimal" <?php selected($theme_style, 'minimal'); ?>>Minimalist (Borderless with accent left highlight)</option>
                                        </select>
                                    </td>
                                </tr>
                                <tr valign="top">
                                    <th scope="row"><label for="pfd_aias_accent_color">Accent Color</label></th>
                                    <td>
                                        <input type="color" id="pfd_aias_accent_color" name="pfd_aias_accent_color" value="<?php echo esc_attr($accent_color); ?>" />
                                        <code style="margin-left: 8px;"><?php echo esc_html($accent_color); ?></code>
                                        <p class="description">Used for spark icon, bullets, and highlight borders.</p>
                                    </td>
                                </tr>
                                <tr valign="top">
                                    <th scope="row"><label for="pfd_aias_button_label">Toggle Button Label</label></th>
                                    <td>
                                        <input type="text" id="pfd_aias_button_label" name="pfd_aias_button_label" value="<?php echo esc_attr($button_label); ?>" class="regular-text" />
                                        <p class="description">Examples: <em>Show Quick Read</em>, <em>⚡ 30-Second Summary</em>, <em>Key Takeaways</em>.</p>
                                    </td>
                                </tr>
                            </table>
                        </div>
                    </div>

                    <!-- CARD: Placement & Automation -->
                    <div class="pfd-card">
                        <div class="pfd-card-header">
                            <span class="dashicons dashicons-layout"></span>
                            <h2>Placement & Automation</h2>
                        </div>
                        <div class="pfd-card-body">
                            <table class="form-table">
                                <tr valign="top">
                                    <th scope="row"><label for="pfd_aias_placement">Display Placement</label></th>
                                    <td>
                                        <select id="pfd_aias_placement" name="pfd_aias_placement">
                                            <option value="before_content" <?php selected($placement, 'before_content'); ?>>Above Post Content (Top of article - Standard)</option>
                                            <option value="after_first_p" <?php selected($placement, 'after_first_p'); ?>>After First Paragraph (High Engagement)</option>
                                            <option value="manual" <?php selected($placement, 'manual'); ?>>Manual Only (Use shortcode [pfd_quick_read])</option>
                                        </select>
                                        <p class="description">Use the shortcode <code>[pfd_quick_read]</code> anywhere in Gutenberg, Elementor, or template files.</p>
                                    </td>
                                </tr>
                                <tr valign="top">
                                    <th scope="row">Target Post Types</th>
                                    <td>
                                        <?php foreach ($all_post_types as $ptype): ?>
                                            <label style="margin-right: 15px; display: inline-block;">
                                                <input type="checkbox" name="pfd_aias_post_types[]" value="<?php echo esc_attr($ptype->name); ?>" <?php checked(in_array($ptype->name, $selected_ptypes, true)); ?> />
                                                <?php echo esc_html($ptype->labels->singular_name); ?>
                                            </label>
                                        <?php endforeach; ?>
                                    </td>
                                </tr>
                                <tr valign="top">
                                    <th scope="row">Auto Pre-Generate</th>
                                    <td>
                                        <label>
                                            <input type="checkbox" name="pfd_aias_auto_pregenerate" value="1" <?php checked(1, $auto_pregen); ?> />
                                            Automatically generate and cache summary when post is published or updated
                                        </label>
                                        <p class="description">Pre-generates in the background so visitors and Googlebot instantly get summaries without waiting.</p>
                                    </td>
                                </tr>
                            </table>
                        </div>
                    </div>

                    <?php submit_button('Save Settings', 'primary large'); ?>
                </form>
            </div>

            <!-- SIDEBAR -->
            <div class="pfd-admin-sidebar">
                <div class="pfd-card pfd-status-card">
                    <div class="pfd-card-header">
                        <span class="dashicons dashicons-shield"></span>
                        <h3>System Status</h3>
                    </div>
                    <div class="pfd-card-body">
                        <ul class="pfd-status-list">
                            <li>
                                <span>API Key:</span>
                                <strong><?php echo !empty($api_key) ? '<span style="color:#10b981;">✓ Configured</span>' : '<span style="color:#ef4444;">✗ Missing</span>'; ?></strong>
                            </li>
                            <li>
                                <span>Active Model:</span>
                                <code><?php echo esc_html($selected_model === 'custom' ? $custom_model : $selected_model); ?></code>
                            </li>
                            <li>
                                <span>Shortcode:</span>
                                <code>[pfd_quick_read]</code>
                            </li>
                        </ul>
                    </div>
                </div>

                <div class="pfd-card pfd-pro-teaser">
                    <div class="pfd-card-header">
                        <span class="dashicons dashicons-star-filled" style="color: #f59e0b;"></span>
                        <h3>Upcoming Pro Features</h3>
                    </div>
                    <div class="pfd-card-body">
                        <ul class="pfd-feature-bullets">
                            <li><strong>Audio AI Readout:</strong> Generate 30-second audio summaries for mobile readers.</li>
                            <li><strong>1-Click Bulk Generator:</strong> Summarize your entire catalog of 500+ articles in one batch.</li>
                            <li><strong>Multi-AI Engine:</strong> Switch between Claude 3.5, OpenAI GPT-4o-mini & Gemini.</li>
                            <li><strong>Google Schema:</strong> Automatic <code>Speakable</code> and <code>NewsArticle</code> structured data.</li>
                        </ul>
                        <a href="https://paidfreedroid.com" target="_blank" class="button button-secondary pfd-full-btn" rel="noopener">Explore PFD Suite</a>
                    </div>
                </div>

                <div class="pfd-card">
                    <div class="pfd-card-header">
                        <span class="dashicons dashicons-format-chat"></span>
                        <h3>Support & Reviews</h3>
                    </div>
                    <div class="pfd-card-body">
                        <p>Loving the plugin? Support our development by leaving a 5-star review on WordPress.org!</p>
                        <a href="https://wordpress.org/support/plugin/pfd-ai-quick-read-summarizer/reviews/" target="_blank" class="button button-primary pfd-full-btn" rel="noopener">Leave a 5-Star Review</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        var modelSelect = document.getElementById('pfd_aias_model');
        var customWrap = document.getElementById('pfd_custom_model_wrapper');
        if (modelSelect && customWrap) {
            modelSelect.addEventListener('change', function() {
                customWrap.style.display = (this.value === 'custom') ? 'block' : 'none';
            });
        }
    });
    </script>
    <?php
}

// === 3. ENQUEUE ASSETS ===
function pfd_aias_enqueue_frontend_assets() {
    if (!is_singular()) {
        return;
    }

    $selected_ptypes = (array) get_option('pfd_aias_post_types', ['post']);
    if (!in_array(get_post_type(), $selected_ptypes, true)) {
        return;
    }

    $accent_color = get_option('pfd_aias_accent_color', '#6366f1');
    $css_file     = PFD_AIAS_PLUGIN_DIR . 'assets/pfd-aias-style.css';
    $cache_ver    = file_exists($css_file) ? filemtime($css_file) : PFD_AIAS_VERSION;

    wp_enqueue_style('pfd-aias-style', PFD_AIAS_PLUGIN_URL . 'assets/pfd-aias-style.css', [], $cache_ver);

        // Critical contrast inline styles matching Jannah, Astra, Divi, WP Dark Mode, and dynamic luminance (.pfd-is-dark)
    $critical_css = ":root { --pfd-accent: " . esc_attr($accent_color) . "; } "
        . ".pfd-theme-auto { background-color: #f8fafc !important; border: 1px solid #e2e8f0 !important; color: #1e293b !important; } "
        . ".pfd-theme-auto .pfd-ai-button-text { color: #0f172a !important; font-weight: 700 !important; } "
        . ".pfd-theme-auto .pfd-ai-summarizer-content { color: #334155 !important; } "
        . ".pfd-theme-auto .pfd-ai-summarizer-content li { color: #334155 !important; } "
        . ".pfd-theme-auto .pfd-ai-summarizer-content strong { color: #0f172a !important; font-weight: 700 !important; } "
        . ".pfd-theme-classic, .pfd-theme-original { background: #1A1A1A !important; border-radius: 16px !important; color: #e0e0e0 !important; } "
        . ".pfd-theme-classic .pfd-ai-button-text, .pfd-theme-original .pfd-ai-button-text { color: #ffffff !important; font-weight: 600 !important; } "
        . ".pfd-theme-classic .pfd-ai-summarizer-content, .pfd-theme-original .pfd-ai-summarizer-content { color: #c0c0c0 !important; border-top: 1px solid #333333 !important; } "
        . ".pfd-theme-classic .pfd-ai-summarizer-content strong, .pfd-theme-original .pfd-ai-summarizer-content strong { color: #ffffff !important; } "
        . "html.dark-skin .pfd-theme-auto, html.dark .pfd-theme-auto, html.dark-mode .pfd-theme-auto, html.is-dark .pfd-theme-auto, html.night-mode .pfd-theme-auto, html.wp-dark-mode-active .pfd-theme-auto, html.tie-skin-inverted .pfd-theme-auto, body.dark-skin .pfd-theme-auto, body.dark .pfd-theme-auto, body.dark-mode .pfd-theme-auto, body.is-dark .pfd-theme-auto, body.night-mode .pfd-theme-auto, body.wp-dark-mode-active .pfd-theme-auto, [data-skin='dark'] .pfd-theme-auto, [data-theme='dark'] .pfd-theme-auto, [data-color-scheme='dark'] .pfd-theme-auto, [data-bs-theme='dark'] .pfd-theme-auto, [data-mode='dark'] .pfd-theme-auto, .pfd-theme-auto.pfd-is-dark { background-color: #121316 !important; border-color: rgba(255,255,255,0.12) !important; color: #f8fafc !important; } "
        . "html.dark-skin .pfd-theme-auto .pfd-ai-button-text, html.dark .pfd-theme-auto .pfd-ai-button-text, html.dark-mode .pfd-theme-auto .pfd-ai-button-text, body.dark-skin .pfd-theme-auto .pfd-ai-button-text, body.dark .pfd-theme-auto .pfd-ai-button-text, body.dark-mode .pfd-theme-auto .pfd-ai-button-text, [data-skin='dark'] .pfd-theme-auto .pfd-ai-button-text, [data-theme='dark'] .pfd-theme-auto .pfd-ai-button-text, [data-color-scheme='dark'] .pfd-theme-auto .pfd-ai-button-text, .pfd-theme-auto.pfd-is-dark .pfd-ai-button-text { color: #ffffff !important; } "
        . "html.dark-skin .pfd-theme-auto .pfd-ai-summarizer-content, html.dark .pfd-theme-auto .pfd-ai-summarizer-content, html.dark-mode .pfd-theme-auto .pfd-ai-summarizer-content, body.dark-skin .pfd-theme-auto .pfd-ai-summarizer-content, body.dark .pfd-theme-auto .pfd-ai-summarizer-content, body.dark-mode .pfd-theme-auto .pfd-ai-summarizer-content, [data-skin='dark'] .pfd-theme-auto .pfd-ai-summarizer-content, [data-theme='dark'] .pfd-theme-auto .pfd-ai-summarizer-content, [data-color-scheme='dark'] .pfd-theme-auto .pfd-ai-summarizer-content, .pfd-theme-auto.pfd-is-dark .pfd-ai-summarizer-content { color: #cbd5e1 !important; border-top-color: rgba(255,255,255,0.08) !important; } "
        . "html.dark-skin .pfd-theme-auto .pfd-ai-summarizer-content li, html.dark .pfd-theme-auto .pfd-ai-summarizer-content li, html.dark-mode .pfd-theme-auto .pfd-ai-summarizer-content li, body.dark-skin .pfd-theme-auto .pfd-ai-summarizer-content li, body.dark .pfd-theme-auto .pfd-ai-summarizer-content li, body.dark-mode .pfd-theme-auto .pfd-ai-summarizer-content li, [data-skin='dark'] .pfd-theme-auto .pfd-ai-summarizer-content li, [data-theme='dark'] .pfd-theme-auto .pfd-ai-summarizer-content li, [data-color-scheme='dark'] .pfd-theme-auto .pfd-ai-summarizer-content li, .pfd-theme-auto.pfd-is-dark .pfd-ai-summarizer-content li { color: #cbd5e1 !important; } "
        . "html.dark-skin .pfd-theme-auto .pfd-ai-summarizer-content strong, html.dark .pfd-theme-auto .pfd-ai-summarizer-content strong, html.dark-mode .pfd-theme-auto .pfd-ai-summarizer-content strong, body.dark-skin .pfd-theme-auto .pfd-ai-summarizer-content strong, body.dark .pfd-theme-auto .pfd-ai-summarizer-content strong, body.dark-mode .pfd-theme-auto .pfd-ai-summarizer-content strong, [data-skin='dark'] .pfd-theme-auto .pfd-ai-summarizer-content strong, [data-theme='dark'] .pfd-theme-auto .pfd-ai-summarizer-content strong, [data-color-scheme='dark'] .pfd-theme-auto .pfd-ai-summarizer-content strong, .pfd-theme-auto.pfd-is-dark .pfd-ai-summarizer-content strong { color: #ffffff !important; }";

    wp_add_inline_style('pfd-aias-style', $critical_css);

    wp_enqueue_script('pfd-aias-script', PFD_AIAS_PLUGIN_URL . 'assets/pfd-aias-script.js', ['jquery'], $cache_ver, true);
    wp_localize_script('pfd-aias-script', 'pfd_aias_ajax_obj', [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce'    => wp_create_nonce('pfd_aias_nonce'),
    ]);
}
add_action('wp_enqueue_scripts', 'pfd_aias_enqueue_frontend_assets');

function pfd_aias_enqueue_admin_assets($hook) {
    if ($hook === 'settings_page_pfd_ai_summarizer') {
        wp_enqueue_style('pfd-aias-admin-style', PFD_AIAS_PLUGIN_URL . 'assets/pfd-aias-style.css', [], PFD_AIAS_VERSION);
    }
}
add_action('admin_enqueue_scripts', 'pfd_aias_enqueue_admin_assets');

// === 4. FRONTEND HTML BUILDER ===
function pfd_aias_render_summary_container($post_id) {
    $api_key = get_option('pfd_aias_gemini_api_key', '');
    if (empty($api_key)) {
        if (current_user_can('manage_options')) {
            $settings_url = admin_url('options-general.php?page=pfd_ai_summarizer');
            return '<div class="pfd-aias-admin-notice"><strong>PFD AI Summarizer Notice:</strong> Please <a href="' . esc_url($settings_url) . '">enter your Gemini API key</a> to enable summaries.</div>';
        }
        return '';
    }

    $button_label = get_option('pfd_aias_button_label', 'Show Quick Read');
    $theme_style  = get_option('pfd_aias_theme_style', 'auto');
    $cached_data  = get_post_meta($post_id, PFD_AIAS_CACHE_KEY, true);
    $has_cache    = !empty($cached_data) && is_array($cached_data);

    $theme_class = 'pfd-theme-' . sanitize_html_class($theme_style);

    ob_start();
    ?>
    <div id="pfd-ai-summarizer-container" class="pfd-ai-summarizer-container <?php echo esc_attr($theme_class); ?>" data-post-id="<?php echo esc_attr($post_id); ?>" data-loaded="<?php echo $has_cache ? 'true' : 'false'; ?>">
        <button type="button" class="pfd-ai-summarizer-header" aria-expanded="false" aria-controls="pfd-summary-content-<?php echo esc_attr($post_id); ?>">
            <div class="pfd-ai-summarizer-title">
                <span class="pfd-ai-summarizer-icon-wrapper" aria-hidden="true">
                    <svg class="pfd-ai-summarizer-icon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path class="pfd-ai-sparkle-main" fill="currentColor" d="M12 2L14.4 9.6L22 12L14.4 14.4L12 22L9.6 14.4L2 12L9.6 9.6L12 2Z"/>
                        <path class="pfd-ai-sparkle-sub" fill="currentColor" d="M19 2L20.2 5.8L24 7L20.2 8.2L19 12L17.8 8.2L14 7L17.8 5.8L19 2Z"/>
                        <path class="pfd-ai-sparkle-sub" fill="currentColor" d="M5 14L6.2 17.8L10 19L6.2 20.2L5 24L3.8 20.2L0 19L3.8 17.8L5 14Z"/>
                    </svg>
                </span>
                <span class="pfd-ai-button-text"><?php echo esc_html($button_label); ?></span>
            </div>
            <div class="pfd-ai-summarizer-meta">
                <span class="pfd-ai-summarizer-badge">TL;DR</span>
                <span class="pfd-ai-summarizer-arrow" aria-hidden="true">&#9662;</span>
            </div>
        </button>

        <div id="pfd-summary-content-<?php echo esc_attr($post_id); ?>" class="pfd-ai-summarizer-content" style="display: none;" role="region">
            <?php if ($has_cache): ?>
                <ul>
                    <?php foreach ($cached_data as $point): ?>
                        <li><?php echo wp_kses_post($point); ?></li>
                    <?php endforeach; ?>
                </ul>
                <div class="pfd-ai-summarizer-footer visible">
                    <small>Synthesized with Gemini AI • Cached for instant read</small>
                </div>
            <?php else: ?>
                <div class="pfd-ai-summarizer-loader-wrapper">
                    <div class="pfd-ai-summarizer-loader">
                        <div></div><div></div><div></div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

// === 5. CONTENT FILTER & SHORTCODE ===
function pfd_aias_filter_content($content) {
    if (!is_singular() || !in_the_loop() || !is_main_query()) {
        return $content;
    }

    $selected_ptypes = (array) get_option('pfd_aias_post_types', ['post']);
    if (!in_array(get_post_type(), $selected_ptypes, true)) {
        return $content;
    }

    $placement = get_option('pfd_aias_placement', 'before_content');
    if ($placement === 'manual') {
        return $content;
    }

    $summary_box = pfd_aias_render_summary_container(get_the_ID());

    if ($placement === 'after_first_p') {
        $p_pos = strpos($content, '</p>');
        if ($p_pos !== false) {
            $p_pos += 4;
            return substr($content, 0, $p_pos) . $summary_box . substr($content, $p_pos);
        }
    }

    return $summary_box . $content;
}
add_filter('the_content', 'pfd_aias_filter_content', 20);

function pfd_aias_shortcode($atts) {
    $post_id = get_the_ID();
    if (!empty($atts['id'])) {
        $post_id = intval($atts['id']);
    }
    if (!$post_id) {
        return '';
    }
    return pfd_aias_render_summary_container($post_id);
}
add_shortcode('pfd_quick_read', 'pfd_aias_shortcode');
add_shortcode('pfd_ai_summarizer', 'pfd_aias_shortcode');

// === 6. GEMINI CORE API CALL FUNCTION ===
function pfd_aias_generate_summary_for_post($post_id) {
    $api_key = get_option('pfd_aias_gemini_api_key', '');
    if (empty($api_key)) {
        return new WP_Error('missing_key', 'Gemini API key is not configured in settings.');
    }

    $post = get_post($post_id);
    if (!$post) {
        return new WP_Error('invalid_post', 'Post not found.');
    }

    $post_content = wp_strip_all_tags(strip_shortcodes($post->post_content));
    $post_title   = $post->post_title;

    if (empty($post_content)) {
        return new WP_Error('empty_content', 'This post does not have enough text content to summarize.');
    }

    // Model selection
    $selected_model = get_option('pfd_aias_model', 'gemini-2.5-flash');
    if ($selected_model === 'custom') {
        $model_name = sanitize_text_field(get_option('pfd_aias_custom_model', 'gemini-2.5-flash'));
    } else {
        $model_name = $selected_model;
    }

    // Length configuration
    $length_setting = get_option('pfd_aias_summary_length', '3-5');
    if ($length_setting === '2-3') {
        $bullet_instruction = "2 to 3 concise, impactful bullet points";
    } elseif ($length_setting === '5-7') {
        $bullet_instruction = "5 to 7 detailed, high-information bullet points";
    } else {
        $bullet_instruction = "3 to 5 clear, high-retention bullet points";
    }

    $prompt = "You are an expert editorial summarizer. Summarize the key insights and takeaways of the article titled '{$post_title}' into {$bullet_instruction}.\n\n"
            . "Rules:\n"
            . "- Each bullet point must be a single, informative, stand-alone sentence.\n"
            . "- Use double asterisks (**) to bold the key concepts or phrases within each bullet.\n"
            . "- Start every line strictly with a hyphen (-).\n"
            . "- Do NOT include any conversational filler, greeting, intro, or outro.\n\n"
            . "Article Text:\n"
            . "{$post_content}";

    $payload = [
        'contents' => [
            [
                'parts' => [
                    ['text' => $prompt]
                ]
            ]
        ],
        'generationConfig' => [
            'temperature'     => 0.4,
            'topK'            => 1,
            'topP'            => 0.95,
            'maxOutputTokens' => 2048,
        ]
    ];

    // Automatic fallback cascade: if selected model has high demand or throttles, fallback to gemini-1.5-flash
    $models_to_try = [$model_name];
    if ($model_name !== 'gemini-1.5-flash') {
        $models_to_try[] = 'gemini-1.5-flash';
    }

    $summary_text = null;
    $last_err_msg = '';

    foreach ($models_to_try as $active_model) {
        $api_url = 'https://generativelanguage.googleapis.com/v1beta/models/' . urlencode($active_model) . ':generateContent?key=' . $api_key;

        $response = wp_remote_post($api_url, [
            'body'    => wp_json_encode($payload),
            'headers' => ['Content-Type' => 'application/json'],
            'timeout' => 45,
        ]);

        if (is_wp_error($response)) {
            $last_err_msg = 'Connection error: ' . $response->get_error_message();
            continue;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($code !== 200 || isset($data['error'])) {
            $last_err_msg = $data['error']['message'] ?? ('HTTP error ' . $code);
            continue;
        }

        if (isset($data['candidates'][0]['content']['parts'][0]['text'])) {
            $summary_text = $data['candidates'][0]['content']['parts'][0]['text'];
            break;
        }
    }

    if (empty($summary_text)) {
        return new WP_Error('api_error', 'Gemini API Error: ' . ($last_err_msg ?: 'Could not generate summary candidate.'));
    }
    $lines = explode("\n", $summary_text);
    $cleaned_lines = [];

    foreach ($lines as $line) {
        $line = trim($line);
        if (empty($line)) {
            continue;
        }
        $content_part = preg_replace('/^[-*•]\s?/', '', $line);
        $content_part = preg_replace('/\*\*(.*?)\*\*/', '<strong>$1</strong>', $content_part);
        $cleaned_lines[] = $content_part;
    }

    if (empty($cleaned_lines)) {
        return new WP_Error('parse_failed', 'Could not parse bullet points from AI response.');
    }

    update_post_meta($post_id, PFD_AIAS_CACHE_KEY, $cleaned_lines);
    update_post_meta($post_id, '_pfd_aias_generated_at', time());

    return $cleaned_lines;
}

// === 7. AJAX HANDLER (CACHE-AWARE & ROBUST) ===
function pfd_aias_get_summary_ajax_handler() {
    $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    if (!$post_id) {
        wp_send_json_error(['message' => 'Post ID not provided.']);
        return;
    }

    // 1. If summary is ALREADY cached in post meta, serve immediately!
    // No nonce failure on cached HTML pages (resolves WP Rocket / LiteSpeed nonce expiry bug)
    $cached_summary = get_post_meta($post_id, PFD_AIAS_CACHE_KEY, true);
    if (!empty($cached_summary) && is_array($cached_summary)) {
        wp_send_json_success($cached_summary);
        return;
    }

    // 2. Fresh generation rate-limiting & nonce check
    $can_edit = current_user_can('edit_post', $post_id);
    if (!$can_edit) {
        $nonce_valid = check_ajax_referer('pfd_aias_nonce', 'security', false);
        if (!$nonce_valid) {
            wp_send_json_error(['message' => 'Security token expired. Please refresh the page.']);
            return;
        }

        // Transient rate limiter: max 6 requests per minute per IP to protect Gemini quota
        $client_ip = sanitize_text_field($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $rate_key  = 'pfd_aias_rate_' . md5($client_ip);
        $attempts  = (int) get_transient($rate_key);
        if ($attempts >= 6) {
            wp_send_json_error(['message' => 'Request rate limit reached. Please try again in 1 minute.']);
            return;
        }
        set_transient($rate_key, $attempts + 1, 60);
    }

    $summary = pfd_aias_generate_summary_for_post($post_id);
    if (is_wp_error($summary)) {
        wp_send_json_error(['message' => $summary->get_error_message()]);
        return;
    }

    wp_send_json_success($summary);
}
add_action('wp_ajax_pfd_aias_get_summary', 'pfd_aias_get_summary_ajax_handler');
add_action('wp_ajax_nopriv_pfd_aias_get_summary', 'pfd_aias_get_summary_ajax_handler');

// === 8. POST EDITOR SIDEBAR METABOX ===
function pfd_aias_register_post_metabox() {
    $selected_ptypes = (array) get_option('pfd_aias_post_types', ['post']);
    foreach ($selected_ptypes as $ptype) {
        add_meta_box(
            'pfd_aias_post_meta',
            'PFD AI Quick Read Summary',
            'pfd_aias_render_post_metabox',
            $ptype,
            'side',
            'default'
        );
    }
}
add_action('add_meta_boxes', 'pfd_aias_register_post_metabox');

function pfd_aias_render_post_metabox($post) {
    wp_nonce_field('pfd_aias_metabox_action', 'pfd_aias_metabox_nonce');
    $cached = get_post_meta($post->ID, PFD_AIAS_CACHE_KEY, true);
    $time   = get_post_meta($post->ID, '_pfd_aias_generated_at', true);
    ?>
    <div class="pfd-metabox-wrapper">
        <?php if (!empty($cached) && is_array($cached)): ?>
            <p style="color: #10b981; font-weight: 600; margin-bottom: 5px;">✓ Summary Cached (<?php echo count($cached); ?> points)</p>
            <?php if ($time): ?>
                <p style="font-size: 11px; color: #64748b; margin-top: 0;">Generated: <?php echo esc_html(human_time_diff($time, time()) . ' ago'); ?></p>
            <?php endif; ?>
            <ol style="font-size: 12px; padding-left: 18px; margin: 8px 0; color: #334155;">
                <?php foreach ($cached as $point): ?>
                    <li style="margin-bottom: 4px;"><?php echo wp_kses_post($point); ?></li>
                <?php endforeach; ?>
            </ol>
            <div style="margin-top: 10px; display: flex; gap: 8px;">
                <button type="submit" name="pfd_aias_clear_cache" value="1" class="button button-secondary" style="font-size: 11px;">Clear Cache</button>
                <button type="submit" name="pfd_aias_force_regen" value="1" class="button button-primary" style="font-size: 11px;">Regenerate</button>
            </div>
        <?php else: ?>
            <p style="color: #64748b; font-size: 12px;">No summary generated for this post yet.</p>
            <button type="submit" name="pfd_aias_force_regen" value="1" class="button button-primary" style="width: 100%;">Generate Summary Now</button>
        <?php endif; ?>
    </div>
    <?php
}

function pfd_aias_save_post_handler($post_id, $post, $update) {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    // Verify metabox security nonce if manual button was clicked
    if (isset($_POST['pfd_aias_clear_cache']) || isset($_POST['pfd_aias_force_regen'])) {
        if (!isset($_POST['pfd_aias_metabox_nonce']) || !wp_verify_nonce($_POST['pfd_aias_metabox_nonce'], 'pfd_aias_metabox_action')) {
            return;
        }
    }

    if (isset($_POST['pfd_aias_clear_cache'])) {
        delete_post_meta($post_id, PFD_AIAS_CACHE_KEY);
        delete_post_meta($post_id, '_pfd_aias_generated_at');
        return;
    }

    if (isset($_POST['pfd_aias_force_regen'])) {
        pfd_aias_generate_summary_for_post($post_id);
        return;
    }

    // Auto Pre-generation on publish/update if enabled
    $auto_pregen = get_option('pfd_aias_auto_pregenerate', 0);
    if ($auto_pregen && $post->post_status === 'publish') {
        $existing = get_post_meta($post_id, PFD_AIAS_CACHE_KEY, true);
        if (empty($existing)) {
            pfd_aias_generate_summary_for_post($post_id);
        }
    }
}
add_action('save_post', 'pfd_aias_save_post_handler', 10, 3);
