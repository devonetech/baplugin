<?php
/**
 * Plugin Name: BridalLive WooCommerce Sync
 * Plugin URI: https://yourwebsite.com/bridallive-sync
 * Description: Seamlessly sync vendors and inventory from BridalLive API to WooCommerce with automated scheduling
 * Version: 1.0.1
 * Author: Your Name
 * Author URI: https://yourwebsite.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: bridallive-sync
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 * WC tested up to: 8.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('BRIDALLIVE_SYNC_VERSION', '1.0.1');
define('BRIDALLIVE_SYNC_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('BRIDALLIVE_SYNC_PLUGIN_URL', plugin_dir_url(__FILE__));
define('BRIDALLIVE_SYNC_PLUGIN_BASENAME', plugin_basename(__FILE__));

// Check if WooCommerce is active
if (!in_array('woocommerce/woocommerce.php', apply_filters('active_plugins', get_option('active_plugins')))) {
    add_action('admin_notices', 'bridallive_sync_wc_missing_notice');
    return;
}

function bridallive_sync_wc_missing_notice() {
    ?>
    <div class="error">
        <p><?php _e('BridalLive WooCommerce Sync requires WooCommerce to be installed and active.', 'bridallive-sync'); ?></p>
    </div>
    <?php
}

// Declare WooCommerce HPOS compatibility
add_action('before_woocommerce_init', function() {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

// Include required files
require_once BRIDALLIVE_SYNC_PLUGIN_DIR . 'includes/class-bridallive-api.php';
require_once BRIDALLIVE_SYNC_PLUGIN_DIR . 'includes/class-bridallive-sync-manager.php';
require_once BRIDALLIVE_SYNC_PLUGIN_DIR . 'includes/class-bridallive-admin.php';
require_once BRIDALLIVE_SYNC_PLUGIN_DIR . 'includes/class-bridallive-cron.php';
require_once BRIDALLIVE_SYNC_PLUGIN_DIR . 'includes/class-bridallive-field-mapper.php';

// Initialize the plugin
function bridallive_sync_init() {
    // Initialize admin interface
    if (is_admin()) {
        new BridalLive_Admin();
    }
    
    // Initialize cron jobs
    new BridalLive_Cron();
}
add_action('plugins_loaded', 'bridallive_sync_init');

// Activation hook
register_activation_hook(__FILE__, 'bridallive_sync_activate');
function bridallive_sync_activate() {
    // Create custom database table for sync schedules
    global $wpdb;
    $table_name = $wpdb->prefix . 'bridallive_sync_schedules';
    $charset_collate = $wpdb->get_charset_collate();
    
    $sql = "CREATE TABLE IF NOT EXISTS $table_name (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        designer_id varchar(255) NOT NULL,
        designer_name varchar(255) NOT NULL,
        sync_interval int(11) NOT NULL DEFAULT 0,
        last_sync datetime DEFAULT NULL,
        next_sync datetime DEFAULT NULL,
        auto_sync tinyint(1) NOT NULL DEFAULT 0,
        status varchar(50) NOT NULL DEFAULT 'active',
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY designer_id (designer_id)
    ) $charset_collate;";
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
    
    // Schedule the main cron event
    if (!wp_next_scheduled('bridallive_sync_check_schedules')) {
        wp_schedule_event(time(), 'hourly', 'bridallive_sync_check_schedules');
    }
}

// Deactivation hook
register_deactivation_hook(__FILE__, 'bridallive_sync_deactivate');
function bridallive_sync_deactivate() {
    // Clear scheduled events
    wp_clear_scheduled_hook('bridallive_sync_check_schedules');
}

// AJAX handlers
add_action('wp_ajax_bridallive_test_connection', 'bridallive_ajax_test_connection');
function bridallive_ajax_test_connection() {
    check_ajax_referer('bridallive_nonce', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized']);
    }
    
    $api_key = sanitize_text_field($_POST['api_key']);
    $merchant_id = sanitize_text_field($_POST['merchant_id']);
    
    $api = new BridalLive_API($api_key, $merchant_id);
    $result = $api->test_connection();
    
    if ($result['success']) {
        wp_send_json_success(['message' => 'Connection successful!']);
    } else {
        wp_send_json_error(['message' => $result['message']]);
    }
}

add_action('wp_ajax_bridallive_save_credentials', 'bridallive_ajax_save_credentials');
function bridallive_ajax_save_credentials() {
    check_ajax_referer('bridallive_nonce', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized']);
    }
    
    $api_key = sanitize_text_field($_POST['api_key']);
    $merchant_id = sanitize_text_field($_POST['merchant_id']);
    
    update_option('bridallive_api_key', $api_key);
    update_option('bridallive_merchant_id', $merchant_id);
    
    // Clear any cached auth token when credentials change
    delete_transient('bridallive_auth_token');
    delete_transient('bridallive_token_expiry');
    
    wp_send_json_success(['message' => 'Credentials saved successfully!']);
}

add_action('wp_ajax_bridallive_fetch_designers', 'bridallive_ajax_fetch_designers');
function bridallive_ajax_fetch_designers() {
    check_ajax_referer('bridallive_nonce', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized']);
    }
    
    $api_key = get_option('bridallive_api_key');
    $merchant_id = get_option('bridallive_merchant_id');
    
    if (empty($api_key) || empty($merchant_id)) {
        wp_send_json_error(['message' => 'API credentials not configured']);
    }
    
    // Clear any cached tokens to ensure fresh authentication
    delete_transient('bridallive_auth_token');
    delete_transient('bridallive_token_expiry');
    
    $api = new BridalLive_API($api_key, $merchant_id);
    $designers = $api->get_designers();
    
    if ($designers['success']) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'bridallive_sync_schedules';
        
        // Add WooCommerce product counts and schedule info to each designer
        foreach ($designers['data'] as &$designer) {
            // Get WooCommerce product count for this designer
            $product_count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->postmeta} 
                WHERE meta_key = '_bridallive_designer' 
                AND meta_value = %s",
                $designer['name']
            ));
            $designer['wc_product_count'] = intval($product_count);
            
            // Get schedule info if exists
            $schedule = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $table_name WHERE designer_id = %s",
                $designer['id']
            ));
            
            if ($schedule) {
                $designer['auto_sync'] = (bool) $schedule->auto_sync;
                $designer['sync_interval'] = intval($schedule->sync_interval);
                $designer['last_sync'] = $schedule->last_sync ? date('M j, Y g:i A', strtotime($schedule->last_sync)) : null;
            } else {
                $designer['auto_sync'] = false;
                $designer['sync_interval'] = 8;
                $designer['last_sync'] = null;
            }
        }
        
        wp_send_json_success(['designers' => $designers['data']]);
    } else {
        wp_send_json_error(['message' => $designers['message']]);
    }
}

add_action('wp_ajax_bridallive_sync_designer', 'bridallive_ajax_sync_designer');
function bridallive_ajax_sync_designer() {
    // Log that we reached the handler
    error_log('BridalLive Sync: Handler called');
    error_log('BridalLive Sync: POST data = ' . print_r($_POST, true));
    
    check_ajax_referer('bridallive_nonce', 'nonce');
    
    if (!current_user_can('manage_options')) {
        error_log('BridalLive Sync: Unauthorized user');
        wp_send_json_error(['message' => 'Unauthorized']);
    }
    
    try {
        $designer_id = sanitize_text_field($_POST['designer_id']);
        $designer_name = sanitize_text_field($_POST['designer_name']);
        $auto_sync = isset($_POST['auto_sync']) ? 1 : 0;
        $sync_interval = intval($_POST['sync_interval']);
        
        error_log("BridalLive Sync: designer_id={$designer_id}, designer_name={$designer_name}");
        
        if (empty($designer_id) || empty($designer_name)) {
            error_log('BridalLive Sync: Missing designer ID or name');
            wp_send_json_error(['message' => 'Missing designer ID or name']);
        }
        
        error_log('BridalLive Sync: Creating sync manager');
        $sync_manager = new BridalLive_Sync_Manager();
        
        error_log('BridalLive Sync: Calling sync_designer_products');
        $result = $sync_manager->sync_designer_products($designer_id, $designer_name);
        
        error_log('BridalLive Sync: Result = ' . print_r($result, true));
        
        if ($result['success']) {
            // Save sync schedule
            global $wpdb;
            $table_name = $wpdb->prefix . 'bridallive_sync_schedules';
            
            $next_sync = null;
            if ($auto_sync && $sync_interval > 0) {
                $next_sync = date('Y-m-d H:i:s', strtotime("+{$sync_interval} days"));
            }
            
            $wpdb->replace(
                $table_name,
                [
                    'designer_id' => $designer_id,
                    'designer_name' => $designer_name,
                    'sync_interval' => $sync_interval,
                    'last_sync' => current_time('mysql'),
                    'next_sync' => $next_sync,
                    'auto_sync' => $auto_sync,
                    'status' => 'active'
                ],
                ['%s', '%s', '%d', '%s', '%s', '%d', '%s']
            );
            
            // Get updated product count
            $product_count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->postmeta} 
                WHERE meta_key = '_bridallive_designer' 
                AND meta_value = %s",
                $designer_id
            ));
            
            error_log("BridalLive Sync: Product count = {$product_count}");
            
            wp_send_json_success([
                'message' => "Successfully synced {$result['synced']} products" . 
                            ($result['skipped'] > 0 ? " ({$result['skipped']} skipped - no inventory or inactive)" : ''),
                'synced' => $result['synced'],
                'skipped' => $result['skipped'] ?? 0,
                'product_count' => intval($product_count)
            ]);
        } else {
            error_log('BridalLive Sync: Sync failed - ' . ($result['message'] ?? 'Unknown error'));
            wp_send_json_error(['message' => $result['message'] ?? 'Unknown sync error']);
        }
    } catch (Exception $e) {
        error_log('BridalLive Sync: Exception - ' . $e->getMessage());
        error_log('BridalLive Sync: Stack trace - ' . $e->getTraceAsString());
        wp_send_json_error(['message' => 'Sync error: ' . $e->getMessage()]);
    }
}

add_action('wp_ajax_bridallive_get_sync_schedules', 'bridallive_ajax_get_sync_schedules');
function bridallive_ajax_get_sync_schedules() {
    check_ajax_referer('bridallive_nonce', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized']);
    }
    
    global $wpdb;
    $table_name = $wpdb->prefix . 'bridallive_sync_schedules';
    $schedules = $wpdb->get_results("SELECT * FROM $table_name ORDER BY designer_name ASC", ARRAY_A);
    
    wp_send_json_success(['schedules' => $schedules]);
}

add_action('wp_ajax_bridallive_delete_schedule', 'bridallive_ajax_delete_schedule');
function bridallive_ajax_delete_schedule() {
    check_ajax_referer('bridallive_nonce', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized']);
    }
    
    $designer_id = sanitize_text_field($_POST['designer_id']);
    
    global $wpdb;
    $table_name = $wpdb->prefix . 'bridallive_sync_schedules';
    $wpdb->delete($table_name, ['designer_id' => $designer_id], ['%s']);
    
    wp_send_json_success(['message' => 'Schedule deleted successfully']);
}

add_action('wp_ajax_bridallive_clear_auth_cache', 'bridallive_ajax_clear_auth_cache');
function bridallive_ajax_clear_auth_cache() {
    check_ajax_referer('bridallive_nonce', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized']);
    }
    
    delete_transient('bridallive_auth_token');
    delete_transient('bridallive_token_expiry');
    
    wp_send_json_success(['message' => 'Auth cache cleared successfully']);
}

add_action('wp_ajax_bridallive_get_product_count', 'bridallive_ajax_get_product_count');
function bridallive_ajax_get_product_count() {
    check_ajax_referer('bridallive_nonce', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized']);
    }
    
    $designer_id = sanitize_text_field($_POST['designer_id']);
    
    // Count WooCommerce products with this designer ID
    $count = get_posts([
        'post_type' => 'product',
        'meta_query' => [
            [
                'key' => '_bridallive_designer',
                'value' => $designer_id
            ]
        ],
        'posts_per_page' => -1,
        'fields' => 'ids'
    ]);
    
    wp_send_json_success([
        'count' => is_array($count) ? count($count) : 0
    ]);
}

add_action('wp_ajax_bridallive_save_sync_settings', 'bridallive_ajax_save_sync_settings');
function bridallive_ajax_save_sync_settings() {
    check_ajax_referer('bridallive_nonce', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized']);
    }
    
    $settings_json = stripslashes($_POST['settings']);
    $settings = json_decode($settings_json, true);
    
    if (!is_array($settings)) {
        wp_send_json_error(['message' => 'Invalid settings format']);
    }
    
    global $wpdb;
    $table_name = $wpdb->prefix . 'bridallive_sync_schedules';
    
    foreach ($settings as $setting) {
        $designer_id = sanitize_text_field($setting['designer_id']);
        $designer_name = sanitize_text_field($setting['designer_name']);
        $auto_sync = $setting['auto_sync'] ? 1 : 0;
        $sync_interval = intval($setting['sync_interval']);
        
        // Check if schedule exists
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT designer_id FROM $table_name WHERE designer_id = %s",
            $designer_id
        ));
        
        if ($exists) {
            // Update existing
            $wpdb->update(
                $table_name,
                [
                    'sync_interval' => $sync_interval,
                    'auto_sync' => $auto_sync,
                    'status' => $auto_sync ? 'active' : 'paused'
                ],
                ['designer_id' => $designer_id],
                ['%d', '%d', '%s'],
                ['%s']
            );
        } else {
            // Insert new
            $wpdb->insert(
                $table_name,
                [
                    'designer_id' => $designer_id,
                    'designer_name' => $designer_name,
                    'sync_interval' => $sync_interval,
                    'last_sync' => null,
                    'next_sync' => null,
                    'auto_sync' => $auto_sync,
                    'status' => $auto_sync ? 'active' : 'paused'
                ],
                ['%s', '%s', '%d', '%s', '%s', '%d', '%s']
            );
        }
    }
    
    wp_send_json_success(['message' => 'Sync settings saved successfully']);
}

add_action('wp_ajax_bridallive_disable_sync', 'bridallive_ajax_disable_sync');
function bridallive_ajax_disable_sync() {
    check_ajax_referer('bridallive_nonce', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized']);
    }
    
    $designer_id = sanitize_text_field($_POST['designer_id']);
    
    global $wpdb;
    $table_name = $wpdb->prefix . 'bridallive_sync_schedules';
    
    $wpdb->update(
        $table_name,
        ['auto_sync' => 0, 'status' => 'disabled'],
        ['designer_id' => $designer_id],
        ['%d', '%s'],
        ['%s']
    );
    
    wp_send_json_success(['message' => 'Auto-sync disabled successfully']);
}

add_action('wp_ajax_bridallive_test_custom_endpoint', 'bridallive_ajax_test_custom_endpoint');
function bridallive_ajax_test_custom_endpoint() {
    check_ajax_referer('bridallive_nonce', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized']);
    }
    
    $endpoint = sanitize_text_field($_POST['endpoint']);
    $api_key = get_option('bridallive_api_key');
    $retailer_id = get_option('bridallive_merchant_id');
    
    if (empty($api_key) || empty($retailer_id)) {
        wp_send_json_error(['message' => 'API credentials not configured']);
    }
    
    // Get fresh token
    $auth_response = wp_remote_post('https://app.bridallive.com/bl-server/api/auth/apiLogin', [
        'headers' => [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json'
        ],
        'body' => json_encode([
            'retailerId' => $retailer_id,
            'apiKey' => $api_key
        ]),
        'timeout' => 30
    ]);
    
    if (is_wp_error($auth_response)) {
        wp_send_json_error(['message' => 'Auth failed: ' . $auth_response->get_error_message()]);
    }
    
    $auth_data = json_decode(wp_remote_retrieve_body($auth_response), true);
    if (!isset($auth_data['token'])) {
        wp_send_json_error(['message' => 'No token received']);
    }
    
    $token = $auth_data['token'];
    
    // Test the custom endpoint
    $url = 'https://app.bridallive.com/bl-server/api/' . ltrim($endpoint, '/');
    
    $response = wp_remote_get($url, [
        'headers' => [
            'Authorization' => 'Bearer ' . $token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json'
        ],
        'timeout' => 30
    ]);
    
    if (is_wp_error($response)) {
        wp_send_json_error(['message' => $response->get_error_message()]);
    }
    
    $response_code = wp_remote_retrieve_response_code($response);
    $response_body = wp_remote_retrieve_body($response);
    $decoded = json_decode($response_body, true);
    
    wp_send_json_success([
        'url' => $url,
        'response_code' => $response_code,
        'is_json' => json_last_error() === JSON_ERROR_NONE,
        'raw_preview' => substr($response_body, 0, 1000),
        'decoded' => $decoded,
        'count' => is_array($decoded) ? count($decoded) : null
    ]);
}

// Debug AJAX handlers
add_action('wp_ajax_bridallive_debug_test', 'bridallive_ajax_debug_test');
function bridallive_ajax_debug_test() {
    check_ajax_referer('bridallive_nonce', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized']);
    }
    
    $api_key = get_option('bridallive_api_key');
    $retailer_id = get_option('bridallive_merchant_id'); // Using merchant_id option for retailer_id
    
    if (empty($api_key) || empty($retailer_id)) {
        wp_send_json_error(['message' => 'API credentials not configured']);
    }
    
    // Test authentication
    $auth_url = 'https://app.bridallive.com/bl-server/api/auth/apiLogin';
    
    $response = wp_remote_post($auth_url, [
        'headers' => [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json'
        ],
        'body' => json_encode([
            'retailerId' => $retailer_id,
            'apiKey' => $api_key
        ]),
        'timeout' => 30
    ]);
    
    if (is_wp_error($response)) {
        wp_send_json_error(['message' => $response->get_error_message()]);
    }
    
    $response_code = wp_remote_retrieve_response_code($response);
    $response_body = wp_remote_retrieve_body($response);
    $response_headers = wp_remote_retrieve_headers($response);
    
    $decoded = json_decode($response_body, true);
    
    wp_send_json_success([
        'response_code' => $response_code,
        'headers' => $response_headers->getAll(),
        'body' => $decoded,
        'raw_body_preview' => substr($response_body, 0, 1000),
        'body_length' => strlen($response_body),
        'is_json' => json_last_error() === JSON_ERROR_NONE,
        'json_error' => json_last_error_msg(),
        'url' => $auth_url,
        'has_token' => isset($decoded['token'])
    ]);
}

add_action('wp_ajax_bridallive_debug_designers', 'bridallive_ajax_debug_designers');
function bridallive_ajax_debug_designers() {
    check_ajax_referer('bridallive_nonce', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized']);
    }
    
    $api_key = get_option('bridallive_api_key');
    $retailer_id = get_option('bridallive_merchant_id');
    
    if (empty($api_key) || empty($retailer_id)) {
        wp_send_json_error(['message' => 'API credentials not configured']);
    }
    
    // Step 1: Clear any cached tokens
    delete_transient('bridallive_auth_token');
    delete_transient('bridallive_token_expiry');
    
    // Step 2: Authenticate
    $auth_url = 'https://app.bridallive.com/bl-server/api/auth/apiLogin';
    $auth_response = wp_remote_post($auth_url, [
        'headers' => [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json'
        ],
        'body' => json_encode([
            'retailerId' => $retailer_id,
            'apiKey' => $api_key
        ]),
        'timeout' => 30
    ]);
    
    if (is_wp_error($auth_response)) {
        wp_send_json_error(['message' => 'Auth request failed: ' . $auth_response->get_error_message()]);
    }
    
    $auth_code = wp_remote_retrieve_response_code($auth_response);
    $auth_body = wp_remote_retrieve_body($auth_response);
    $auth_data = json_decode($auth_body, true);
    
    if ($auth_code !== 200 || !isset($auth_data['token'])) {
        wp_send_json_error([
            'message' => 'Authentication failed',
            'auth_code' => $auth_code,
            'auth_response' => $auth_data
        ]);
    }
    
    $token = $auth_data['token'];
    
    // Step 3: Fetch vendors using correct endpoint and token header
    $vendors_url = 'https://app.bridallive.com/bl-server/api/vendors/list?' . http_build_query([
        'page' => 1,
        'size' => 500,
        'sortDirection' => 'asc',
        'sortField' => 'name'
    ]);
    
    $vendors_response = wp_remote_post($vendors_url, [
        'headers' => [
            'Content-Type' => 'application/json',
            'token' => $token  // Use 'token' header, not 'Authorization'
        ],
        'body' => '{}',
        'timeout' => 30
    ]);
    
    if (is_wp_error($vendors_response)) {
        wp_send_json_error(['message' => 'Vendors request failed: ' . $vendors_response->get_error_message()]);
    }
    
    $vendors_code = wp_remote_retrieve_response_code($vendors_response);
    $vendors_body = wp_remote_retrieve_body($vendors_response);
    $vendors_data = json_decode($vendors_body, true);
    
    $vendors = isset($vendors_data['content']) ? $vendors_data['content'] : (isset($vendors_data['result']) ? $vendors_data['result'] : []);
    
    wp_send_json_success([
        'auth_success' => true,
        'auth_code' => $auth_code,
        'token_preview' => substr($token, 0, 20) . '...',
        'vendors_code' => $vendors_code,
        'vendors_count' => count($vendors),
        'vendors' => $vendors,
        'raw_vendors_preview' => substr($vendors_body, 0, 500),
        'note' => 'Using POST vendors/list with token header (not Authorization header)'
    ]);
}
