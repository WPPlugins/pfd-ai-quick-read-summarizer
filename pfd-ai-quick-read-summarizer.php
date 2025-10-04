<?php
/**
 * Plugin Name:       PFD AI Quick Read Summarizer
 * Plugin URI:        https://wordpress.org/plugins/pfd-ai-quick-read-summarizer/
 * Description:       Adds a "Quick Read" button to posts that generates and displays an AI-powered summary of your articles.
 * Version:           1.0.1
 * Requires at least: 5.0
 * Tested up to:      6.8
 * Author:            PFD AI (paidfreedroid.com)
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pfd-ai-quick-read-summarizer
 */

if (!defined('ABSPATH')) exit;

// === 1. ADMIN SETTINGS ===
function pfd_aias_add_admin_menu() {
    add_options_page('PFD AI Summarizer', 'PFD AI Summarizer', 'manage_options', 'pfd_ai_summarizer', 'pfd_aias_settings_page_html');
}
add_action('admin_menu', 'pfd_aias_add_admin_menu');

function pfd_aias_register_settings() {
    register_setting('pfd_aias_settings_group', 'pfd_aias_gemini_api_key', [
        'sanitize_callback' => 'sanitize_text_field',
    ]);
}
add_action('admin_init', 'pfd_aias_register_settings');

function pfd_aias_settings_page_html() {
    if (!current_user_can('manage_options')) return;
    ?>
    <div class="wrap pfd-aias-wrap">
        <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
        <p>Welcome! This plugin uses the Google Gemini API to generate summaries. Please enter your API key below to get started.</p>

        <div class="pfd-aias-container-wrapper">
            <div class="pfd-aias-main">
                <div class="pfd-aias-box">
                    <h2><span class="dashicons dashicons-admin-settings"></span> API Settings</h2>
                    <p>Enter your free Google AI Gemini API key below. You can get a key in seconds from the <a href="https://aistudio.google.com/app/apikey" target="_blank">Google AI Studio</a>.</p>
                    <form method="post" action="options.php">
                        <?php settings_fields('pfd_aias_settings_group'); ?>
                        <table class="form-table">
                            <tr valign="top">
                                <th scope="row"><label for="pfd_aias_gemini_api_key">Gemini API Key</label></th>
                                <td><input type="password" id="pfd_aias_gemini_api_key" name="pfd_aias_gemini_api_key" value="<?php echo esc_attr(get_option('pfd_aias_gemini_api_key')); ?>" class="regular-text" placeholder="Enter your API key" /></td>
                            </tr>
                        </table>
                        <?php submit_button('Save API Key'); ?>
                    </form>
                </div>
            </div>
            <div class="pfd-aias-sidebar">
                <div class="pfd-aias-box">
                    <h3>Enjoying this plugin?</h3>
                    <p>If you find this plugin helpful, please consider leaving a review on WordPress.org. Your support helps us continue development!</p>
                    <a href="https://wordpress.org/support/plugin/pfd-ai-quick-read-summarizer/reviews/" class="button button-primary" target="_blank">Leave a Review</a>
                    <hr>
                    <h3>Looking for more features?</h3>
                    <p>Check out the upcoming <strong>Pro version</strong> for advanced features like multiple AI models, customizable summary lengths, and more!</p>
                    <a href="https://paidfreedroid.com" class="button button-secondary" target="_blank">Learn More (Coming Soon)</a>
                </div>
            </div>
        </div>
    </div>
    <?php
}

// === 2. ENQUEUE ASSETS ===
function pfd_aias_enqueue_frontend_assets() {
    if (is_single()) {
        wp_enqueue_style('pfd-aias-style', plugin_dir_url(__FILE__) . 'assets/pfd-aias-style.css', [], '1.0.1');
        wp_enqueue_script('pfd-aias-script', plugin_dir_url(__FILE__) . 'assets/pfd-aias-script.js', ['jquery'], '1.0.1', true);
        wp_localize_script('pfd-aias-script', 'pfd_aias_ajax_obj', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('pfd_aias_nonce')
        ]);
    }
}
add_action('wp_enqueue_scripts', 'pfd_aias_enqueue_frontend_assets');

function pfd_aias_enqueue_admin_assets($hook) {
    if ($hook === 'settings_page_pfd_ai_summarizer') {
        wp_enqueue_style('pfd-aias-admin-style', plugin_dir_url(__FILE__) . 'assets/pfd-aias-style.css', [], '1.0.1');
    }
}
add_action('admin_enqueue_scripts', 'pfd_aias_enqueue_admin_assets');


// === 3. FRONTEND BUTTON ===
function pfd_aias_add_summary_button($content) {
    if (is_single() && in_the_loop() && is_main_query()) {
        $api_key = get_option('pfd_aias_gemini_api_key');
        if (empty($api_key)) {
            if (current_user_can('manage_options')) {
                $settings_url = admin_url('options-general.php?page=pfd_ai_summarizer');
                $notice = '<div style="padding:15px; background-color:#fff8e5; border-left: 4px solid #ffb900; margin: 20px 0; color: #333;"><strong>PFD AI Summarizer Notice:</strong> Please <a href="' . $settings_url . '">enter your API key</a> to enable summaries.</div>';
                return $notice . $content;
            }
            return $content;
        }

        $post_id = get_the_ID();
        $button_html = '
            <div id="pfd-ai-summarizer-container" class="pfd-ai-summarizer-container">
                <div class="pfd-ai-summarizer-header" data-post-id="' . esc_attr($post_id) . '">
                    <div class="pfd-ai-summarizer-title">
                        <div class="pfd-ai-summarizer-icon-wrapper">
                            <svg class="pfd-ai-summarizer-icon" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path class="pfd-ai-sparkle-main" fill="currentColor" d="M12,0l2.5,8.5L23,11l-8.5,2.5L12,22L9.5,13.5L1,11l8.5-2.5L12,0z"/>
                                <path class="pfd-ai-sparkle-sub" fill="currentColor" d="M20.5,0l1,3.5L25,4.5l-3.5,1L20.5,9l-1-3.5L16,4.5l3.5-1L20.5,0z"/>
                                <path class="pfd-ai-sparkle-sub" fill="currentColor" d="M4.5,15l-1,3.5L0,19.5l3.5,1L4.5,24l1-3.5L9,19.5l-3.5-1L4.5,15z"/>
                            </svg>
                        </div>
                        <span>Show Quick Read</span>
                    </div>
                    <div class="pfd-ai-summarizer-meta"><span class="pfd-ai-summarizer-arrow">&#9662;</span></div>
                </div>
                <div class="pfd-ai-summarizer-content" style="display: none;">
                    <div class="pfd-ai-summarizer-loader-wrapper"><div class="pfd-ai-summarizer-loader"><div></div><div></div><div></div></div></div>
                </div>
            </div>';
        return $button_html . $content;
    }
    return $content;
}
add_filter('the_content', 'pfd_aias_add_summary_button', 20);

// === 4. AJAX HANDLER ===
function pfd_aias_get_summary_ajax_handler() {
    check_ajax_referer('pfd_aias_nonce', 'security');

    if (!isset($_POST['post_id'])) {
        wp_send_json_error(['message' => 'Post ID not provided.']);
        return;
    }
    $post_id = intval($_POST['post_id']);

    $cache_key = '_pfd_aias_summary_v1_raw';
    $cached_summary = get_post_meta($post_id, $cache_key, true);
    if (!empty($cached_summary)) {
        wp_send_json_success($cached_summary);
        return;
    }

    $api_key = get_option('pfd_aias_gemini_api_key');
    if (empty($api_key)) {
        wp_send_json_error(['message' => 'API Key is not configured in settings.']);
        return;
    }

    $post = get_post($post_id);
    if (!$post) {
        wp_send_json_error(['message' => 'Invalid Post ID.']);
        return;
    }
    
    $post_content = wp_strip_all_tags(strip_shortcodes($post->post_content));
    $post_title = $post->post_title;

    // FIXED: Changed gemini-1.5-flash-latest to the more stable gemini-pro model name
    $api_url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-pro:generateContent?key=' . $api_key;
    
    $prompt = "Summarize the following article titled '{$post_title}' in a few concise bullet points for a 'Quick Read' section. Be informative and easy to understand. Use double asterisks (**) for bolding important phrases. Format the output as a simple list with each point starting with a hyphen (-). Here is the article content:\n\n{$post_content}";

    $payload = [
        'contents' => [['parts' => [['text' => $prompt]]]],
        'generationConfig' => [ 'temperature' => 0.5, 'topK' => 1, 'topP' => 1, 'maxOutputTokens' => 2048 ]
    ];

    $args = [ 'body' => json_encode($payload), 'headers' => ['Content-Type' => 'application/json'], 'timeout' => 60 ];
    $response = wp_remote_post($api_url, $args);

    if (is_wp_error($response)) {
        wp_send_json_error(['message' => 'Failed to connect to the AI service.']);
        return;
    }

    $body = wp_remote_retrieve_body($response);
    $data = json_decode($body, true);

    if (isset($data['error'])) {
        wp_send_json_error(['message' => 'API Error: ' . $data['error']['message']]);
        return;
    }

    if (isset($data['candidates'][0]['content']['parts'][0]['text'])) {
        $summary_text = $data['candidates'][0]['content']['parts'][0]['text'];
        $lines = explode("\n", $summary_text);
        $cleaned_lines = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;
            $content_part = preg_replace('/^-\s?/', '', $line);
            $content_part = preg_replace('/\*\*(.*?)\*\*/', '<strong>$1</strong>', $content_part);
            $cleaned_lines[] = $content_part;
        }
        update_post_meta($post_id, $cache_key, $cleaned_lines);
        wp_send_json_success($cleaned_lines);
    } else {
        wp_send_json_error(['message' => 'Could not generate summary from AI response.']);
    }
}
add_action('wp_ajax_pfd_aias_get_summary', 'pfd_aias_get_summary_ajax_handler');
add_action('wp_ajax_nopriv_pfd_aias_get_summary', 'pfd_aias_get_summary_ajax_handler');

