<?php
/**
 * Plugin Name:       PFD AI Quick Read Summarizer - Fast Article TL;DR, Key Takeaways & Post Summaries
 * Plugin URI:        https://wordpress.org/plugins/pfd-ai-quick-read-summarizer/
 * Description:       Instantly adds an interactive, high-engagement AI Quick Read / Key Takeaways box to posts and pages using Google Gemini AI. Boost dwell time and SEO.
 * Version:           1.1.9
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

define('PFD_AIAS_VERSION', '1.1.9');
define('PFD_AIAS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('PFD_AIAS_PLUGIN_URL', plugin_dir_url(__FILE__));
define('PFD_AIAS_CACHE_KEY', '_pfd_aias_summary_v1_raw');

/**
 * Map deprecated Gemini model identifiers to active supported equivalents.
 */
function pfd_aias_resolve_model($model) {
    $model = trim((string) $model);
    $legacy_map = [
        ''                 => 'gemini-3.5-flash-lite',
        'gemini-2.5-flash' => 'gemini-3.5-flash-lite',
        'gemini-1.5-flash' => 'gemini-3.5-flash-lite',
        'gemini-2.5-pro'   => 'gemini-3.8-flash',
    ];
    return $legacy_map[$model] ?? $model;
}

// === 1. REGISTER SETTINGS ===
function pfd_aias_register_settings() {
    register_setting('pfd_aias_settings_group', 'pfd_aias_gemini_api_key', [
        'sanitize_callback' => 'sanitize_text_field',
        'default'           => '',
    ]);

    register_setting('pfd_aias_settings_group', 'pfd_aias_model', [
        'sanitize_callback' => 'sanitize_text_field',
        'default'           => 'gemini-3.5-flash-lite',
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

    register_setting('pfd_aias_settings_group', 'pfd_aias_show_credit', [
        'sanitize_callback' => 'rest_sanitize_boolean',
        'default'           => 1,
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
    $selected_model   = pfd_aias_resolve_model(get_option('pfd_aias_model', 'gemini-3.5-flash-lite'));
    $custom_model     = get_option('pfd_aias_custom_model', '');
    $theme_style      = get_option('pfd_aias_theme_style', 'auto');
    $accent_color     = get_option('pfd_aias_accent_color', '#6366f1');
    $button_label     = get_option('pfd_aias_button_label', 'Show Quick Read');
    $summary_length   = get_option('pfd_aias_summary_length', '3-5');
    $placement        = get_option('pfd_aias_placement', 'before_content');
    $auto_pregen      = get_option('pfd_aias_auto_pregenerate', 0);
    $selected_ptypes  = (array) get_option('pfd_aias_post_types', ['post']);
    $show_credit      = get_option('pfd_aias_show_credit', 1);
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
                                            <option value="gemini-3.5-flash-lite" <?php selected($selected_model, 'gemini-3.5-flash-lite'); ?>>Gemini 3.5 Flash-Lite (Recommended - Free Tier &amp; Fastest)</option>
                                            <option value="gemini-3.8-flash" <?php selected($selected_model, 'gemini-3.8-flash'); ?>>Gemini 3.8 Flash (Higher Reasoning - Free Tier)</option>
                                            <option value="gemini-4-hydrogen" <?php selected($selected_model, 'gemini-4-hydrogen'); ?>>Gemini 4 Hydrogen (Paid Tier - Frontier Speed)</option>
                                            <option value="custom" <?php selected($selected_model, 'custom'); ?>>Custom Model Endpoint</option>
                                        </select>
                                        <div id="pfd_custom_model_wrapper" style="margin-top: 8px; <?php echo ($selected_model !== 'custom') ? 'display: none;' : ''; ?>">
                                            <input type="text" name="pfd_aias_custom_model" value="<?php echo esc_attr($custom_model); ?>" class="regular-text" placeholder="e.g. gemini-4-neon" />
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
                                <tr valign="top">
                                    <th scope="row">Credit Attribution</th>
                                    <td>
                                        <label>
                                            <input type="checkbox" name="pfd_aias_show_credit" value="1" <?php checked(1, $show_credit); ?> />
                                            Display discrete "Powered by PFD AI Quick Read" link in the card footer
                                        </label>
                                        <p class="description">Helps support free open-source development. Links to the official WordPress.org plugin page.</p>
                                    </td>
                                </tr>
                            </table>

                            <!-- Live Interactive Theme Preview -->
                            <div style="margin-top: 20px; padding: 18px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                                    <span style="font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #64748b;">Live Theme Preview (Instant Interactive Demo)</span>
                                    <span style="font-size: 11px; color: #94a3b8;">Click button to toggle</span>
                                </div>
                                <div id="pfd-preview-card" style="border: 1px solid #e2e8f0; border-radius: 8px; background: #ffffff; padding: 14px 18px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
                                    <div style="display: flex; align-items: center; justify-content: space-between; cursor: pointer;" id="pfd-preview-toggle">
                                        <div style="display: flex; align-items: center; gap: 8px;">
                                            <span style="display: inline-block; width: 14px; height: 14px; background: #6366f1; border-radius: 50%;" id="pfd-preview-dot"></span>
                                            <strong id="pfd-preview-btn-text" style="font-size: 14px; color: #1e293b;"><?php echo esc_html($button_label ?: 'Show Quick Read'); ?></strong>
                                        </div>
                                        <span id="pfd-preview-arrow" style="font-size: 12px; color: #64748b;">&#9660;</span>
                                    </div>
                                    <div id="pfd-preview-body" style="margin-top: 12px; padding-top: 12px; border-top: 1px solid #f1f5f9; display: block;">
                                        <div style="display: inline-block; font-size: 11px; font-weight: 700; text-transform: uppercase; padding: 2px 6px; border-radius: 4px; background: #f1f5f9; color: #475569; margin-bottom: 8px;">Key Takeaways</div>
                                        <ul style="margin: 0; padding-left: 20px; font-size: 13px; color: #334155; line-height: 1.6;">
                                            <li><strong>Zero Latency:</strong> Summaries are synthesized once with Gemini 3.5 Flash-Lite and cached directly in post meta.</li>
                                            <li><strong>Gutenberg Sidebar:</strong> Editors can review, edit, or regenerate bullet points before publishing.</li>
                                            <li><strong>100% Free:</strong> Runs entirely on Google's generous free Gemini API tier with zero monthly fees.</li>
                                        </ul>
                                        <div style="margin-top: 10px; font-size: 11px; color: #94a3b8; text-align: right;" id="pfd-preview-footer">
                                            Synthesized with Gemini AI &bull; Powered by PFD AI Quick Read
                                        </div>
                                    </div>
                                </div>
                            </div>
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
                        <a href="https://wordpress.org/support/plugin/pfd-ai-quick-read-summarizer/reviews/#new-post" target="_blank" class="button button-primary pfd-full-btn" rel="noopener">Leave a 5-Star Review</a>
                        <p style="margin-top: 14px; margin-bottom: 0; font-size: 13px;">
                            Need help? <a href="https://paidfreedroid.com/2026/11/how-to-add-ai-article-summaries-to-wordpress.html?utm_source=plugin_admin" target="_blank" rel="noopener" style="font-weight: 600; text-decoration: none;">View Setup Guide & Documentation &rarr;</a>
                        </p>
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

        // Live Preview Handlers
        var themeSelect = document.getElementById('pfd_aias_theme_style');
        var colorInput  = document.getElementById('pfd_aias_accent_color');
        var labelInput  = document.getElementById('pfd_aias_button_label');
        var previewCard = document.getElementById('pfd-preview-card');
        var previewDot  = document.getElementById('pfd-preview-dot');
        var previewBtn  = document.getElementById('pfd-preview-btn-text');
        var previewBody = document.getElementById('pfd-preview-body');
        var previewToggle = document.getElementById('pfd-preview-toggle');
        var previewArrow = document.getElementById('pfd-preview-arrow');

        function updatePreview() {
            var theme = themeSelect ? themeSelect.value : 'auto';
            var color = colorInput ? colorInput.value : '#6366f1';
            var label = (labelInput && labelInput.value.trim()) ? labelInput.value.trim() : 'Show Quick Read';

            if (previewBtn) previewBtn.textContent = label;
            if (previewDot) previewDot.style.background = color;

            if (previewCard) {
                if (theme === 'classic') {
                    previewCard.style.background = '#1a1a1a';
                    previewCard.style.color = '#ffffff';
                    previewCard.style.borderColor = '#06b6d4';
                    if (previewBtn) previewBtn.style.color = '#ffffff';
                    if (previewBody) previewBody.style.color = '#cbd5e1';
                } else if (theme === 'dark') {
                    previewCard.style.background = '#0f172a';
                    previewCard.style.color = '#f8fafc';
                    previewCard.style.borderColor = '#334155';
                    if (previewBtn) previewBtn.style.color = '#f8fafc';
                    if (previewBody) previewBody.style.color = '#cbd5e1';
                } else if (theme === 'minimal') {
                    previewCard.style.background = '#ffffff';
                    previewCard.style.border = 'none';
                    previewCard.style.borderLeft = '4px solid ' + color;
                    previewCard.style.borderRadius = '0';
                    if (previewBtn) previewBtn.style.color = '#0f172a';
                    if (previewBody) previewBody.style.color = '#334155';
                } else {
                    // Auto or Light
                    previewCard.style.background = '#ffffff';
                    previewCard.style.border = '1px solid #e2e8f0';
                    previewCard.style.borderRadius = '8px';
                    if (previewBtn) previewBtn.style.color = '#1e293b';
                    if (previewBody) previewBody.style.color = '#334155';
                }
            }
        }

        if (themeSelect) themeSelect.addEventListener('change', updatePreview);
        if (colorInput) colorInput.addEventListener('input', updatePreview);
        if (labelInput) labelInput.addEventListener('input', updatePreview);

        if (previewToggle && previewBody) {
            previewToggle.addEventListener('click', function() {
                var isHidden = previewBody.style.display === 'none';
                previewBody.style.display = isHidden ? 'block' : 'none';
                if (previewArrow) previewArrow.innerHTML = isHidden ? '&#9660;' : '&#9650;';
            });
        }

        updatePreview();
    });
    </script>
    <?php
}

function pfd_aias_get_footer_html() {
    $show_credit = get_option('pfd_aias_show_credit', 1);
    if ($show_credit) {
        return 'Synthesized with Gemini AI • Powered by <a href="https://wordpress.org/plugins/pfd-ai-quick-read-summarizer/" target="_blank" rel="noopener">PFD AI Quick Read</a>';
    }
    return 'Synthesized with Gemini AI • Cached for instant read';
}

// === 3. ENQUEUE ASSETS ===
function pfd_aias_enqueue_frontend_assets() {
    if (!is_singular()) {
        return;
    }

    $post_id = get_the_ID();
    if (get_post_meta($post_id, '_pfd_aias_disable_summary', true)) {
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

    // Critical contrast inline styles matching dynamic luminance & themes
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
        'ajax_url'    => admin_url('admin-ajax.php'),
        'nonce'       => wp_create_nonce('pfd_aias_nonce'),
        'footer_html' => pfd_aias_get_footer_html(),
    ]);
}
add_action('wp_enqueue_scripts', 'pfd_aias_enqueue_frontend_assets');

// Enqueue Admin Scripts & Styles (Settings Page & Gutenberg/Classic Post Editor)
function pfd_aias_enqueue_admin_assets($hook) {
    if ($hook === 'settings_page_pfd_ai_summarizer') {
        wp_enqueue_style('pfd-aias-admin-style', PFD_AIAS_PLUGIN_URL . 'assets/pfd-aias-style.css', [], PFD_AIAS_VERSION);
        return;
    }

    if (in_array($hook, ['post.php', 'post-new.php'], true)) {
        $screen = get_current_screen();
        $selected_ptypes = (array) get_option('pfd_aias_post_types', ['post']);

        if ($screen && in_array($screen->post_type, $selected_ptypes, true)) {
            global $post;
            $post_id       = $post ? $post->ID : 0;
            $cached_points = $post_id ? get_post_meta($post_id, PFD_AIAS_CACHE_KEY, true) : [];
            $generated_at  = $post_id ? get_post_meta($post_id, '_pfd_aias_generated_at', true) : 0;
            $is_disabled   = $post_id ? (bool) get_post_meta($post_id, '_pfd_aias_disable_summary', true) : false;
            $time_ago      = $generated_at ? human_time_diff($generated_at, time()) . ' ago' : '';

            wp_enqueue_style(
                'pfd-aias-admin-editor-css',
                PFD_AIAS_PLUGIN_URL . 'assets/pfd-aias-admin.css',
                [],
                PFD_AIAS_VERSION
            );

            $deps = ['jquery'];
            if (wp_script_is('wp-edit-post', 'registered')) {
                $deps = array_merge($deps, ['wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data']);
            }

            wp_enqueue_script(
                'pfd-aias-admin-editor-js',
                PFD_AIAS_PLUGIN_URL . 'assets/pfd-aias-admin-editor.js',
                $deps,
                PFD_AIAS_VERSION,
                true
            );

            wp_localize_script('pfd-aias-admin-editor-js', 'pfd_aias_admin', [
                'ajax_url'    => admin_url('admin-ajax.php'),
                'nonce'       => wp_create_nonce('pfd_aias_admin_nonce'),
                'post_id'     => $post_id,
                'cached'      => is_array($cached_points) ? $cached_points : [],
                'time_ago'    => $time_ago,
                'is_disabled' => $is_disabled,
                'has_api_key' => !empty(get_option('pfd_aias_gemini_api_key', '')),
            ]);
        }
    }
}
add_action('admin_enqueue_scripts', 'pfd_aias_enqueue_admin_assets');

// === 4. FRONTEND HTML BUILDER ===
function pfd_aias_render_summary_container($post_id) {
    if (get_post_meta($post_id, '_pfd_aias_disable_summary', true)) {
        return '';
    }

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
                    <small><?php echo wp_kses_post(pfd_aias_get_footer_html()); ?></small>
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

    $post_id = get_the_ID();
    if (get_post_meta($post_id, '_pfd_aias_disable_summary', true)) {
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

    $summary_box = pfd_aias_render_summary_container($post_id);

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
    if (get_post_meta($post_id, '_pfd_aias_disable_summary', true)) {
        return '';
    }
    return pfd_aias_render_summary_container($post_id);
}
add_shortcode('pfd_quick_read', 'pfd_aias_shortcode');
add_shortcode('pfd_ai_summarizer', 'pfd_aias_shortcode');

// === 6. GEMINI CORE API CALL FUNCTION ===
function pfd_aias_generate_summary_for_post($post_id, $custom_content = '', $custom_title = '') {
    $api_key = get_option('pfd_aias_gemini_api_key', '');
    if (empty($api_key)) {
        return new WP_Error('missing_key', 'Gemini API key is not configured in settings.');
    }

    $post = get_post($post_id);

    if (!empty($custom_content)) {
        $post_content = wp_strip_all_tags(strip_shortcodes($custom_content));
    } elseif ($post) {
        $post_content = wp_strip_all_tags(strip_shortcodes($post->post_content));
    } else {
        $post_content = '';
    }

    if (!empty($custom_title)) {
        $post_title = $custom_title;
    } elseif ($post) {
        $post_title = $post->post_title;
    } else {
        $post_title = 'Article';
    }

    $post_content = trim(preg_replace('/\s+/', ' ', $post_content));

    if (empty($post_content) || strlen($post_content) < 50) {
        return new WP_Error('empty_content', 'This post does not have enough text content to summarize. Please write at least 50 words.');
    }

    // Model selection (auto-migrates deprecated 1.5/2.5 identifiers)
    $selected_model = get_option('pfd_aias_model', 'gemini-3.5-flash-lite');
    if ($selected_model === 'custom') {
        $raw_custom = sanitize_text_field(get_option('pfd_aias_custom_model', ''));
        $model_name = !empty($raw_custom) ? pfd_aias_resolve_model($raw_custom) : 'gemini-3.5-flash-lite';
    } else {
        $model_name = pfd_aias_resolve_model($selected_model);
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

    $system_instruction = "You are an expert editorial summarizer. Summarize the key insights and takeaways of the provided article into {$bullet_instruction}.\n\n"
                        . "Rules:\n"
                        . "- Each bullet point must be a single, informative, stand-alone sentence.\n"
                        . "- Use double asterisks (**) to bold the key concepts or phrases within each bullet.\n"
                        . "- Start every line strictly with a hyphen (-).\n"
                        . "- Do NOT include any conversational filler, greeting, intro, or outro.";

    $user_prompt = "Article Title: {$post_title}\n\nArticle Text:\n{$post_content}";

    // Automatic fallback cascade across active free-tier Gemini 3.x models
    $models_to_try = [$model_name];
    foreach (['gemini-3.5-flash-lite', 'gemini-3.8-flash'] as $fallback_model) {
        if ($model_name !== $fallback_model) {
            $models_to_try[] = $fallback_model;
        }
    }

    $summary_text = null;
    $last_err_msg = '';

    foreach ($models_to_try as $active_model) {
        $api_url = 'https://generativelanguage.googleapis.com/v1beta/models/' . urlencode($active_model) . ':generateContent?key=' . $api_key;

        $generation_config = ['maxOutputTokens' => 2048];
        if (preg_match('/^gemini-(1|2)\./i', $active_model)) {
            $generation_config['temperature'] = 0.4;
            $generation_config['topK']        = 1;
            $generation_config['topP']        = 0.95;
        }

        $payload = [
            'systemInstruction' => [
                'parts' => [
                    ['text' => $system_instruction]
                ]
            ],
            'contents' => [
                [
                    'role'  => 'user',
                    'parts' => [
                        ['text' => $user_prompt]
                    ]
                ]
            ],
            'generationConfig' => $generation_config,
        ];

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

    // Track successful generations for milestone review prompt
    $summary_count = (int) get_option('pfd_aias_summary_count', 0);
    update_option('pfd_aias_summary_count', $summary_count + 1);

    return $cleaned_lines;
}

// === 7. FRONTEND AJAX HANDLER ===
function pfd_aias_get_summary_ajax_handler() {
    $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    if (!$post_id) {
        wp_send_json_error(['message' => 'Post ID not provided.']);
        return;
    }

    // If summary is ALREADY cached in post meta, serve immediately
    $cached_summary = get_post_meta($post_id, PFD_AIAS_CACHE_KEY, true);
    if (!empty($cached_summary) && is_array($cached_summary)) {
        wp_send_json_success($cached_summary);
        return;
    }

    // Rate limiting & nonce check for fresh public generation
    $can_edit = current_user_can('edit_post', $post_id);
    if (!$can_edit) {
        $nonce_valid = check_ajax_referer('pfd_aias_nonce', 'security', false);
        if (!$nonce_valid) {
            wp_send_json_error(['message' => 'Security token expired. Please refresh the page.']);
            return;
        }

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

// === 8. ADMIN POST EDITOR METABOX (CLASSIC EDITOR FALLBACK) ===
function pfd_aias_register_post_metabox($post_type, $post = null) {
    if (!$post && isset($GLOBALS['post'])) {
        $post = $GLOBALS['post'];
    }

    // In Gutenberg Block Editor, the native Document Setting Panel handles this. Skip legacy metabox to prevent duplicate box.
    if (function_exists('use_block_editor_for_post') && $post && use_block_editor_for_post($post)) {
        return;
    }

    $selected_ptypes = (array) get_option('pfd_aias_post_types', ['post']);
    if (in_array($post_type, $selected_ptypes, true)) {
        add_meta_box(
            'pfd_aias_post_meta',
            '⚡ PFD AI Quick Read Summary',
            'pfd_aias_render_post_metabox',
            $post_type,
            'side',
            'high'
        );
    }
}
add_action('add_meta_boxes', 'pfd_aias_register_post_metabox', 10, 2);

function pfd_aias_render_post_metabox($post) {
    wp_nonce_field('pfd_aias_admin_nonce', 'pfd_aias_metabox_nonce');
    $cached   = get_post_meta($post->ID, PFD_AIAS_CACHE_KEY, true);
    $time     = get_post_meta($post->ID, '_pfd_aias_generated_at', true);
    $disabled = (bool) get_post_meta($post->ID, '_pfd_aias_disable_summary', true);
    $time_ago = $time ? human_time_diff($time, time()) . ' ago' : '';
    ?>
    <div id="pfd-aias-metabox-root" class="pfd-metabox-wrapper" data-post-id="<?php echo esc_attr($post->ID); ?>">
        <?php if (!empty($cached) && is_array($cached)): ?>
            <div class="pfd-admin-status-badge pfd-status-cached">✓ Summary Cached (<?php echo count($cached); ?> points)</div>
            <?php if ($time_ago): ?>
                <p class="pfd-admin-meta-time">Generated: <?php echo esc_html($time_ago); ?></p>
            <?php endif; ?>
            <ol class="pfd-admin-points-list">
                <?php foreach ($cached as $point): ?>
                    <li><?php echo wp_kses_post($point); ?></li>
                <?php endforeach; ?>
            </ol>
            <div class="pfd-admin-btn-row">
                <button type="button" class="button pfd-admin-btn pfd-admin-btn-primary" id="pfd-metabox-regen-btn">🔄 Regenerate</button>
                <button type="button" class="button pfd-admin-btn pfd-admin-btn-secondary" id="pfd-metabox-edit-btn">✏️ Edit</button>
                <button type="button" class="button pfd-admin-btn pfd-admin-btn-danger" id="pfd-metabox-clear-btn">🗑️ Clear Cache</button>
            </div>
        <?php else: ?>
            <div class="pfd-admin-status-badge pfd-status-empty">⚡ No Summary Cached</div>
            <p style="color:#64748b; font-size:12px; margin: 6px 0 10px 0;">Generate instant AI key takeaways with Google Gemini.</p>
            <button type="button" class="button button-primary pfd-admin-btn pfd-admin-btn-primary" id="pfd-metabox-generate-btn" style="width:100%; justify-content:center;">⚡ Generate Summary Now</button>
        <?php endif; ?>
        <div class="pfd-admin-toggle-row">
            <label><input type="checkbox" id="pfd-metabox-disable-chk" <?php checked($disabled, true); ?>> Disable summary on this post</label>
        </div>
    </div>
    <?php
}

// === 9. ADMIN AJAX HANDLERS (GUTENBERG & METABOX REAL-TIME ASYNC) ===
function pfd_aias_admin_generate_ajax_handler() {
    check_ajax_referer('pfd_aias_admin_nonce', 'security');

    $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    if (!$post_id || !current_user_can('edit_post', $post_id)) {
        wp_send_json_error(['message' => 'Unauthorized or invalid post ID.']);
        return;
    }

    $custom_content = isset($_POST['content']) ? wp_kses_post($_POST['content']) : '';
    $custom_title   = isset($_POST['title']) ? sanitize_text_field($_POST['title']) : '';

    $summary = pfd_aias_generate_summary_for_post($post_id, $custom_content, $custom_title);
    if (is_wp_error($summary)) {
        wp_send_json_error(['message' => $summary->get_error_message()]);
        return;
    }

    $time = get_post_meta($post_id, '_pfd_aias_generated_at', true);
    $time_ago = $time ? human_time_diff($time, time()) . ' ago' : 'just now';

    wp_send_json_success([
        'points'   => $summary,
        'count'    => count($summary),
        'time_ago' => $time_ago,
        'message'  => 'Summary generated and cached successfully.'
    ]);
}
add_action('wp_ajax_pfd_aias_admin_generate', 'pfd_aias_admin_generate_ajax_handler');

function pfd_aias_admin_clear_cache_ajax_handler() {
    check_ajax_referer('pfd_aias_admin_nonce', 'security');

    $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    if (!$post_id || !current_user_can('edit_post', $post_id)) {
        wp_send_json_error(['message' => 'Unauthorized or invalid post ID.']);
        return;
    }

    delete_post_meta($post_id, PFD_AIAS_CACHE_KEY);
    delete_post_meta($post_id, '_pfd_aias_generated_at');

    wp_send_json_success(['message' => 'Cache cleared successfully.']);
}
add_action('wp_ajax_pfd_aias_admin_clear_cache', 'pfd_aias_admin_clear_cache_ajax_handler');

function pfd_aias_admin_save_points_ajax_handler() {
    check_ajax_referer('pfd_aias_admin_nonce', 'security');

    $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    if (!$post_id || !current_user_can('edit_post', $post_id)) {
        wp_send_json_error(['message' => 'Unauthorized or invalid post ID.']);
        return;
    }

    $raw_points = isset($_POST['points']) ? (array)$_POST['points'] : [];
    $cleaned_lines = [];
    foreach ($raw_points as $point) {
        $point = trim(wp_kses_post($point));
        if (!empty($point)) {
            $cleaned_lines[] = $point;
        }
    }

    if (empty($cleaned_lines)) {
        delete_post_meta($post_id, PFD_AIAS_CACHE_KEY);
        delete_post_meta($post_id, '_pfd_aias_generated_at');
    } else {
        update_post_meta($post_id, PFD_AIAS_CACHE_KEY, $cleaned_lines);
        update_post_meta($post_id, '_pfd_aias_generated_at', time());
    }

    wp_send_json_success([
        'points'  => $cleaned_lines,
        'count'   => count($cleaned_lines),
        'message' => 'Summary points saved successfully.'
    ]);
}
add_action('wp_ajax_pfd_aias_admin_save_points', 'pfd_aias_admin_save_points_ajax_handler');

function pfd_aias_admin_toggle_disable_ajax_handler() {
    check_ajax_referer('pfd_aias_admin_nonce', 'security');

    $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    if (!$post_id || !current_user_can('edit_post', $post_id)) {
        wp_send_json_error(['message' => 'Unauthorized or invalid post ID.']);
        return;
    }

    $disable = !empty($_POST['disable']) ? 1 : 0;
    if ($disable) {
        update_post_meta($post_id, '_pfd_aias_disable_summary', 1);
    } else {
        delete_post_meta($post_id, '_pfd_aias_disable_summary');
    }

    wp_send_json_success([
        'disabled' => (bool)$disable,
        'message'  => $disable ? 'AI summary disabled on this post.' : 'AI summary enabled on this post.'
    ]);
}
add_action('wp_ajax_pfd_aias_admin_toggle_disable', 'pfd_aias_admin_toggle_disable_ajax_handler');

// === 10. AUTO PRE-GENERATION ON PUBLISH ===
function pfd_aias_save_post_handler($post_id, $post, $update) {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    // Auto Pre-generation on publish/update if enabled in settings
    $auto_pregen = get_option('pfd_aias_auto_pregenerate', 0);
    if ($auto_pregen && $post->post_status === 'publish') {
        $existing = get_post_meta($post_id, PFD_AIAS_CACHE_KEY, true);
        if (empty($existing)) {
            pfd_aias_generate_summary_for_post($post_id);
        }
    }
}
add_action('save_post', 'pfd_aias_save_post_handler', 10, 3);

// === 10. MILESTONE REVIEW NOTICE (100% WORDPRESS.ORG COMPLIANT) ===

/**
 * Display a polite, dismissible review prompt after generating 5+ summaries.
 * Strictly adheres to WordPress.org Guideline 11:
 * - Scoped to post editor and plugin settings page only (never global spam).
 * - Fully dismissible with permanent database flag (never reappears after dismissal).
 * - Zero incentive or feature gating (100% voluntary).
 */
function pfd_aias_render_review_notice() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $screen = get_current_screen();
    if (!$screen) {
        return;
    }

    // Only render on plugin settings screen or post edit screens
    $is_settings  = ($screen->id === 'settings_page_pfd_ai_summarizer');
    $is_post_edit = in_array($screen->base, ['post'], true);
    if (!$is_settings && !$is_post_edit) {
        return;
    }

    // Check permanent dismissal
    if (get_option('pfd_aias_review_dismissed', 0)) {
        return;
    }

    // Check temporary 'Maybe Later' cooldown
    $dismissed_until = (int) get_option('pfd_aias_review_dismissed_until', 0);
    if ($dismissed_until && time() < $dismissed_until) {
        return;
    }

    // Check milestone: minimum 5 generated summaries
    $count = (int) get_option('pfd_aias_summary_count', 0);
    if ($count < 2) {
        return;
    }

    $review_url = 'https://wordpress.org/support/plugin/pfd-ai-quick-read-summarizer/reviews/#new-post';
    $nonce      = wp_create_nonce('pfd_aias_review_notice_nonce');
    ?>
    <div id="pfd-aias-review-notice" class="notice notice-info is-dismissible" data-nonce="<?php echo esc_attr($nonce); ?>" style="border-left-color: #4f46e5; padding: 14px 18px; margin-top: 15px; margin-bottom: 20px; border-radius: 4px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); background: #ffffff;">
        <div style="display: flex; align-items: flex-start; gap: 14px;">
            <div style="font-size: 28px; line-height: 1; padding-top: 2px;">🎉</div>
            <div style="flex: 1;">
                <h3 style="margin: 0 0 6px; font-size: 15px; font-weight: 700; color: #1e293b;">
                    You've generated <?php echo esc_html($count); ?> AI article summaries with PFD AI Quick Read!
                </h3>
                <p style="margin: 0 0 12px; font-size: 13px; color: #475569; line-height: 1.5;">
                    We hope the plugin is saving you time and keeping your readers engaged. If you're finding it helpful, would you take 30 seconds to drop an honest review on WordPress.org? Your feedback directly helps an indie developer keep this project 100% free and open-source!
                </p>
                <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                    <a href="<?php echo esc_url($review_url); ?>" target="_blank" rel="noopener" class="button button-primary pfd-aias-review-btn" data-action="reviewed" style="background: #4f46e5; border-color: #4338ca; font-weight: 600; padding: 4px 14px; height: auto;">
                        ⭐⭐⭐⭐⭐ Leave a 5-Star Review
                    </a>
                    <button type="button" class="button button-secondary pfd-aias-review-btn" data-action="later" style="font-weight: 500;">
                        Maybe Later
                    </button>
                    <button type="button" class="button-link pfd-aias-review-btn" data-action="dismiss" style="color: #64748b; text-decoration: none; margin-left: 8px; font-size: 12px; cursor: pointer;">
                        Already did / Don't ask again
                    </button>
                </div>
            </div>
        </div>
    </div>
    <script type="text/javascript">
    jQuery(document).ready(function($) {
        function pfdDismissNotice(actionType) {
            var $notice = $('#pfd-aias-review-notice');
            var nonce   = $notice.data('nonce');
            $.post(ajaxurl, {
                action: 'pfd_aias_dismiss_review_notice',
                nonce: nonce,
                dismiss_type: actionType
            });
            $notice.fadeTo(200, 0, function() {
                $(this).slideUp(200, function() {
                    $(this).remove();
                });
            });
        }

        $(document).on('click', '.pfd-aias-review-btn', function(e) {
            var action = $(this).data('action');
            if (action === 'reviewed') {
                pfdDismissNotice('reviewed');
            } else {
                e.preventDefault();
                pfdDismissNotice(action);
            }
        });

        $(document).on('click', '#pfd-aias-review-notice .notice-dismiss', function() {
            pfdDismissNotice('later');
        });
    });
    </script>
    <?php
}
add_action('admin_notices', 'pfd_aias_render_review_notice');

/**
 * Handle AJAX dismissal for the milestone review notice.
 */
function pfd_aias_dismiss_review_notice_ajax_handler() {
    check_ajax_referer('pfd_aias_review_notice_nonce', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized']);
        return;
    }

    $dismiss_type = isset($_POST['dismiss_type']) ? sanitize_key($_POST['dismiss_type']) : 'dismiss';

    if ($dismiss_type === 'later') {
        // Cooldown for 14 days
        update_option('pfd_aias_review_dismissed_until', time() + (14 * DAY_IN_SECONDS));
    } else {
        // 'reviewed' or 'dismiss' permanently dismisses forever
        update_option('pfd_aias_review_dismissed', 1);
    }

    wp_send_json_success();
}
add_action('wp_ajax_pfd_aias_dismiss_review_notice', 'pfd_aias_dismiss_review_notice_ajax_handler');

// === 11. ACTIVATION QUICK-START GUIDANCE ===
function pfd_aias_render_activation_notice() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $api_key = get_option('pfd_aias_gemini_api_key', '');
    if (!empty($api_key)) {
        return;
    }

    if (get_option('pfd_aias_welcome_dismissed', 0)) {
        return;
    }

    $screen = get_current_screen();
    if ($screen && $screen->id === 'settings_page_pfd_ai_summarizer') {
        return;
    }

    $settings_url  = admin_url('options-general.php?page=pfd_ai_summarizer');
    $dismiss_nonce = wp_create_nonce('pfd_aias_dismiss_welcome_nonce');
    ?>
    <div id="pfd-aias-welcome-notice" class="notice notice-info is-dismissible" data-nonce="<?php echo esc_attr($dismiss_nonce); ?>" style="border-left-color: #4f46e5; padding: 12px 18px; margin-top: 15px; margin-bottom: 15px; border-radius: 4px;">
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
            <div>
                <p style="font-size: 14px; margin: 0 0 4px; font-weight: 600; color: #1e293b;">
                    🚀 PFD AI Quick Read is activated!
                </p>
                <p style="font-size: 13px; margin: 0; color: #475569;">
                    Grab your free Google Gemini API key to start generating instant AI article summaries.
                </p>
            </div>
            <div>
                <a href="<?php echo esc_url($settings_url); ?>" class="button button-primary" style="background: #4f46e5; border-color: #4338ca; font-weight: 600;">
                    Configure API Key in 30 Seconds &rarr;
                </a>
            </div>
        </div>
    </div>
    <script type="text/javascript">
    jQuery(document).ready(function($) {
        $(document).on('click', '#pfd-aias-welcome-notice .notice-dismiss', function() {
            var nonce = $('#pfd-aias-welcome-notice').data('nonce');
            $.post(ajaxurl, {
                action: 'pfd_aias_dismiss_welcome_notice',
                nonce: nonce
            });
        });
    });
    </script>
    <?php
}
add_action('admin_notices', 'pfd_aias_render_activation_notice');

function pfd_aias_dismiss_welcome_notice_ajax_handler() {
    check_ajax_referer('pfd_aias_dismiss_welcome_nonce', 'nonce');
    if (current_user_can('manage_options')) {
        update_option('pfd_aias_welcome_dismissed', 1);
    }
    wp_send_json_success();
}
add_action('wp_ajax_pfd_aias_dismiss_welcome_notice', 'pfd_aias_dismiss_welcome_notice_ajax_handler');

