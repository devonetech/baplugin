<?php
/**
 * BridalLive Admin Interface
 * Manages the WordPress admin interface for the plugin
 */

if (!defined('ABSPATH')) {
    exit;
}

class BridalLive_Admin {
    
    public function __construct() {
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_menu_page(
            'BridalLive Sync',
            'BridalLive Sync',
            'manage_options',
            'bridallive-sync',
            [$this, 'render_main_page'],
            'dashicons-update',
            56
        );
        
        add_submenu_page(
            'bridallive-sync',
            'Settings',
            'Settings',
            'manage_options',
            'bridallive-sync',
            [$this, 'render_main_page']
        );
        
        add_submenu_page(
            'bridallive-sync',
            'Sync Schedules',
            'Sync Schedules',
            'manage_options',
            'bridallive-schedules',
            [$this, 'render_schedules_page']
        );
        
        add_submenu_page(
            'bridallive-sync',
            'Field Mapping',
            'Field Mapping',
            'manage_options',
            'bridallive-field-mapping',
            ['BridalLive_Field_Mapper', 'render_settings_page']
        );
        
        add_submenu_page(
            'bridallive-sync',
            'Logs',
            'Logs',
            'manage_options',
            'bridallive-logs',
            [$this, 'render_logs_page']
        );
        
        add_submenu_page(
            'bridallive-sync',
            'API Debug',
            'API Debug',
            'manage_options',
            'bridallive-debug',
            [$this, 'render_debug_page']
        );
    }
    
    /**
     * Enqueue admin assets
     */
    public function enqueue_admin_assets($hook) {
        if (strpos($hook, 'bridallive') === false) {
            return;
        }
        
        wp_enqueue_style(
            'bridallive-admin-css',
            BRIDALLIVE_SYNC_PLUGIN_URL . 'assets/css/admin.css',
            [],
            BRIDALLIVE_SYNC_VERSION
        );
        
        wp_enqueue_script(
            'bridallive-admin-js',
            BRIDALLIVE_SYNC_PLUGIN_URL . 'assets/js/admin.js',
            ['jquery'],
            BRIDALLIVE_SYNC_VERSION,
            true
        );
        
        wp_localize_script('bridallive-admin-js', 'bridalLiveAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('bridallive_nonce'),
            'strings' => [
                'confirmDelete' => __('Are you sure you want to delete this schedule?', 'bridallive-sync'),
                'syncInProgress' => __('Sync in progress...', 'bridallive-sync'),
                'syncComplete' => __('Sync completed!', 'bridallive-sync'),
                'error' => __('An error occurred', 'bridallive-sync')
            ]
        ]);
    }
    
    /**
     * Render main settings page
     */
    public function render_main_page() {
        $api_key = get_option('bridallive_api_key', '');
        $merchant_id = get_option('bridallive_merchant_id', '');
        $is_connected = !empty($api_key) && !empty($merchant_id);
        
        ?>
        <div class="wrap bridallive-wrap">
            <h1><?php _e('BridalLive WooCommerce Sync', 'bridallive-sync'); ?></h1>
            
            <div class="bridallive-container">
                <!-- Connection Settings -->
                <div class="bridallive-card">
                    <div class="bridallive-card-header">
                        <h2><?php _e('API Connection', 'bridallive-sync'); ?></h2>
                        <?php if ($is_connected): ?>
                            <span class="bridallive-status bridallive-status-connected">
                                <span class="dashicons dashicons-yes-alt"></span> Connected
                            </span>
                        <?php else: ?>
                            <span class="bridallive-status bridallive-status-disconnected">
                                <span class="dashicons dashicons-warning"></span> Not Connected
                            </span>
                        <?php endif; ?>
                    </div>
                    
                    <div class="bridallive-card-body">
                        <p class="description">
                            <?php _e('Enter your BridalLive API credentials to establish connection.', 'bridallive-sync'); ?>
                        </p>
                        
                        <form id="bridallive-connection-form">
                            <table class="form-table">
                                <tr>
                                    <th scope="row">
                                        <label for="api_key"><?php _e('API Key', 'bridallive-sync'); ?></label>
                                    </th>
                                    <td>
                                        <input type="text" 
                                               id="api_key" 
                                               name="api_key" 
                                               value="<?php echo esc_attr($api_key); ?>" 
                                               class="regular-text" 
                                               placeholder="Enter your API key">
                                        <p class="description">
                                            <?php _e('Your BridalLive API key (usually the longer value from Settings > Account > API)', 'bridallive-sync'); ?>
                                        </p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <label for="merchant_id"><?php _e('Retailer ID', 'bridallive-sync'); ?></label>
                                    </th>
                                    <td>
                                        <input type="text" 
                                               id="merchant_id" 
                                               name="merchant_id" 
                                               value="<?php echo esc_attr($merchant_id); ?>" 
                                               class="regular-text" 
                                               placeholder="Enter your Retailer ID">
                                        <p class="description">
                                            <?php _e('Your BridalLive Retailer ID (usually the shorter value from Settings > Account > API)', 'bridallive-sync'); ?>
                                        </p>
                                    </td>
                                </tr>
                            </table>
                            
                            <div class="bridallive-actions">
                                <button type="button" class="button button-secondary" id="test-connection">
                                    <span class="dashicons dashicons-admin-links"></span>
                                    <?php _e('Test Connection', 'bridallive-sync'); ?>
                                </button>
                                <button type="submit" class="button button-primary">
                                    <span class="dashicons dashicons-saved"></span>
                                    <?php _e('Save Credentials', 'bridallive-sync'); ?>
                                </button>
                                <button type="button" class="button button-link-delete" id="clear-auth-cache">
                                    <span class="dashicons dashicons-trash"></span>
                                    <?php _e('Clear Auth Cache', 'bridallive-sync'); ?>
                                </button>
                            </div>
                        </form>
                        
                        <div id="connection-message" class="bridallive-message" style="display:none;"></div>
                    </div>
                </div>
                
                <!-- Designer Sync -->
                <?php if ($is_connected): ?>
                <div class="bridallive-card">
                    <div class="bridallive-card-header">
                        <h2><?php _e('Sync Designers', 'bridallive-sync'); ?></h2>
                        <button type="button" class="button button-primary" id="refresh-designers">
                            <span class="dashicons dashicons-update"></span>
                            <?php _e('Refresh List', 'bridallive-sync'); ?>
                        </button>
                    </div>
                    
                    <div class="bridallive-card-body">
                        <p class="description">
                            <?php _e('Select designers to sync their products to WooCommerce. Enable auto-sync to automatically update products at specified intervals.', 'bridallive-sync'); ?>
                        </p>
                        
                        <div id="designers-loading" class="bridallive-loading" style="display:none;">
                            <span class="spinner is-active"></span>
                            <p><?php _e('Loading designers...', 'bridallive-sync'); ?></p>
                        </div>
                        
                        <div id="designers-list"></div>
                        
                        <div id="save-changes-container" style="display:none; margin-top: 20px; padding: 15px; background: #f9f9f9; border: 1px solid #ddd; border-radius: 4px;">
                            <button type="button" class="button button-primary button-large" id="save-sync-settings" style="margin-right: 10px;">
                                <span class="dashicons dashicons-yes"></span>
                                <?php _e('Save Changes', 'bridallive-sync'); ?>
                            </button>
                            <span class="description"><?php _e('Save sync interval changes without syncing', 'bridallive-sync'); ?></span>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render schedules page
     */
    public function render_schedules_page() {
        ?>
        <div class="wrap bridallive-wrap">
            <h1><?php _e('Sync Schedules', 'bridallive-sync'); ?></h1>
            
            <div class="bridallive-container">
                <div class="bridallive-card">
                    <div class="bridallive-card-header">
                        <h2><?php _e('Active Sync Schedules', 'bridallive-sync'); ?></h2>
                        <button type="button" class="button button-primary" id="refresh-schedules">
                            <span class="dashicons dashicons-update"></span>
                            <?php _e('Refresh', 'bridallive-sync'); ?>
                        </button>
                    </div>
                    
                    <div class="bridallive-card-body">
                        <div id="schedules-loading" class="bridallive-loading" style="display:none;">
                            <span class="spinner is-active"></span>
                            <p><?php _e('Loading schedules...', 'bridallive-sync'); ?></p>
                        </div>
                        
                        <div id="schedules-table"></div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render logs page
     */
    public function render_logs_page() {
        $error_logs = get_option('bridallive_error_logs', []);
        $error_logs = array_reverse($error_logs); // Show most recent first
        
        ?>
        <div class="wrap bridallive-wrap">
            <h1><?php _e('Sync Logs', 'bridallive-sync'); ?></h1>
            
            <div class="bridallive-container">
                <div class="bridallive-card">
                    <div class="bridallive-card-header">
                        <h2><?php _e('Error Logs', 'bridallive-sync'); ?></h2>
                        <button type="button" class="button" onclick="if(confirm('Clear all logs?')) { jQuery.post(ajaxurl, {action: 'bridallive_clear_logs', nonce: '<?php echo wp_create_nonce('bridallive_nonce'); ?>'}, function() { location.reload(); }); }">
                            <?php _e('Clear Logs', 'bridallive-sync'); ?>
                        </button>
                    </div>
                    
                    <div class="bridallive-card-body">
                        <?php if (empty($error_logs)): ?>
                            <p class="bridallive-no-data">
                                <span class="dashicons dashicons-info"></span>
                                <?php _e('No error logs found.', 'bridallive-sync'); ?>
                            </p>
                        <?php else: ?>
                            <table class="wp-list-table widefat fixed striped">
                                <thead>
                                    <tr>
                                        <th width="20%"><?php _e('Time', 'bridallive-sync'); ?></th>
                                        <th width="20%"><?php _e('Type', 'bridallive-sync'); ?></th>
                                        <th width="60%"><?php _e('Message', 'bridallive-sync'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($error_logs as $log): ?>
                                        <tr>
                                            <td><?php echo esc_html($log['time']); ?></td>
                                            <td><strong><?php echo esc_html($log['title']); ?></strong></td>
                                            <td>
                                                <code><?php echo esc_html(is_array($log['message']) ? json_encode($log['message']) : $log['message']); ?></code>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render debug page
     */
    public function render_debug_page() {
        $api_key = get_option('bridallive_api_key', '');
        $merchant_id = get_option('bridallive_merchant_id', '');
        
        ?>
        <div class="wrap bridallive-wrap">
            <h1><?php _e('API Debug', 'bridallive-sync'); ?></h1>
            
            <div class="bridallive-container">
                <div class="bridallive-card">
                    <div class="bridallive-card-header">
                        <h2><?php _e('Test API Connection', 'bridallive-sync'); ?></h2>
                    </div>
                    
                    <div class="bridallive-card-body">
                        <p class="description">
                            <?php _e('Use this tool to debug API connection issues and see raw API responses.', 'bridallive-sync'); ?>
                        </p>
                        
                        <div class="notice notice-info" style="margin: 15px 0;">
                            <p><strong>Important:</strong> If you're getting HTML responses instead of JSON, the endpoint might be wrong. 
                            Check the official BridalLive Swagger documentation at: 
                            <a href="https://www.bridallive.com/docs/swagger/index.html" target="_blank">https://www.bridallive.com/docs/swagger/index.html</a>
                            <br>Look for the correct endpoint path for listing vendors/manufacturers.</p>
                        </div>
                        
                        <table class="form-table">
                            <tr>
                                <th><?php _e('API Key:', 'bridallive-sync'); ?></th>
                                <td><code><?php echo esc_html($api_key ? substr($api_key, 0, 10) . '...' : 'Not set'); ?></code></td>
                            </tr>
                            <tr>
                                <th><?php _e('Retailer ID:', 'bridallive-sync'); ?></th>
                                <td><code><?php echo esc_html($merchant_id ?: 'Not set'); ?></code></td>
                            </tr>
                        </table>
                        
                        <div class="bridallive-actions">
                            <button type="button" class="button button-primary" id="debug-test-api">
                                <?php _e('Test API Connection', 'bridallive-sync'); ?>
                            </button>
                            <button type="button" class="button" id="debug-fetch-designers">
                                <?php _e('Fetch Designers (Raw)', 'bridallive-sync'); ?>
                            </button>
                        </div>
                        
                        <div style="margin-top: 20px; padding: 15px; background: #f0f0f1; border: 1px solid #ddd; border-radius: 4px;">
                            <h4 style="margin-top: 0;">Test Custom Endpoint</h4>
                            <p class="description">Enter an endpoint path to test (e.g., "vendor", "manufacturers", "data/vendors")</p>
                            <div style="display: flex; gap: 10px; align-items: center;">
                                <code>https://app.bridallive.com/bl-server/api/</code>
                                <input type="text" id="custom-endpoint" placeholder="vendors" style="flex: 1; padding: 6px 10px;">
                                <button type="button" class="button" id="test-custom-endpoint">Test Endpoint</button>
                            </div>
                        </div>
                        
                        <div id="debug-results" style="margin-top: 20px;"></div>
                    </div>
                </div>
                
                <div class="bridallive-card">
                    <div class="bridallive-card-header">
                        <h2><?php _e('Recent Debug Logs', 'bridallive-sync'); ?></h2>
                    </div>
                    
                    <div class="bridallive-card-body">
                        <?php
                        $error_logs = get_option('bridallive_error_logs', []);
                        $error_logs = array_reverse(array_slice($error_logs, -10)); // Last 10 errors
                        
                        if (empty($error_logs)): ?>
                            <p class="bridallive-no-data">
                                <span class="dashicons dashicons-info"></span>
                                <?php _e('No recent errors.', 'bridallive-sync'); ?>
                            </p>
                        <?php else: ?>
                            <table class="wp-list-table widefat fixed striped">
                                <thead>
                                    <tr>
                                        <th width="20%"><?php _e('Time', 'bridallive-sync'); ?></th>
                                        <th width="80%"><?php _e('Details', 'bridallive-sync'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($error_logs as $log): ?>
                                        <tr>
                                            <td><?php echo esc_html($log['time']); ?></td>
                                            <td>
                                                <strong><?php echo esc_html($log['title']); ?></strong><br>
                                                <code style="font-size: 11px; display: block; margin-top: 5px; padding: 5px; background: #f5f5f5;">
                                                    <?php echo esc_html(is_array($log['message']) ? json_encode($log['message'], JSON_PRETTY_PRINT) : $log['message']); ?>
                                                </code>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <script>
        jQuery(document).ready(function($) {
            $('#debug-test-api').on('click', function() {
                var $btn = $(this);
                var $results = $('#debug-results');
                
                $btn.prop('disabled', true).text('Testing...');
                $results.html('<div class="bridallive-loading"><span class="spinner is-active"></span></div>');
                
                $.ajax({
                    url: ajaxurl,
                    method: 'POST',
                    data: {
                        action: 'bridallive_debug_test',
                        nonce: '<?php echo wp_create_nonce('bridallive_nonce'); ?>'
                    },
                    success: function(response) {
                        if (response.success) {
                            $results.html(
                                '<div style="background: #d4edda; border-left: 4px solid #28a745; padding: 15px; margin-top: 15px;">' +
                                '<strong>✓ Connection Successful</strong>' +
                                '</div>' +
                                '<h3 style="margin-top: 20px;">Raw Response:</h3>' +
                                '<pre style="background: #f5f5f5; padding: 15px; overflow: auto; max-height: 400px; border: 1px solid #ddd;">' +
                                JSON.stringify(response.data, null, 2) +
                                '</pre>'
                            );
                        } else {
                            $results.html(
                                '<div style="background: #f8d7da; border-left: 4px solid #dc3545; padding: 15px; margin-top: 15px;">' +
                                '<strong>✗ Connection Failed</strong><br>' +
                                response.data.message +
                                '</div>'
                            );
                        }
                    },
                    error: function() {
                        $results.html(
                            '<div style="background: #f8d7da; border-left: 4px solid #dc3545; padding: 15px; margin-top: 15px;">' +
                            '<strong>✗ AJAX Error</strong><br>Failed to communicate with WordPress.' +
                            '</div>'
                        );
                    },
                    complete: function() {
                        $btn.prop('disabled', false).text('Test API Connection');
                    }
                });
            });
            
            $('#debug-fetch-designers').on('click', function() {
                var $btn = $(this);
                var $results = $('#debug-results');
                
                $btn.prop('disabled', true).text('Fetching...');
                $results.html('<div class="bridallive-loading"><span class="spinner is-active"></span></div>');
                
                $.ajax({
                    url: ajaxurl,
                    method: 'POST',
                    data: {
                        action: 'bridallive_debug_designers',
                        nonce: '<?php echo wp_create_nonce('bridallive_nonce'); ?>'
                    },
                    success: function(response) {
                        if (response.success) {
                            $results.html(
                                '<div style="background: #d4edda; border-left: 4px solid #28a745; padding: 15px; margin-top: 15px;">' +
                                '<strong>✓ Designers Fetched Successfully</strong>' +
                                '</div>' +
                                '<h3 style="margin-top: 20px;">Raw API Response:</h3>' +
                                '<pre style="background: #f5f5f5; padding: 15px; overflow: auto; max-height: 400px; border: 1px solid #ddd;">' +
                                JSON.stringify(response.data, null, 2) +
                                '</pre>'
                            );
                        } else {
                            $results.html(
                                '<div style="background: #f8d7da; border-left: 4px solid #dc3545; padding: 15px; margin-top: 15px;">' +
                                '<strong>✗ Failed to Fetch Designers</strong><br>' +
                                response.data.message +
                                '</div>'
                            );
                        }
                    },
                    error: function() {
                        $results.html(
                            '<div style="background: #f8d7da; border-left: 4px solid #dc3545; padding: 15px; margin-top: 15px;">' +
                            '<strong>✗ AJAX Error</strong>' +
                            '</div>'
                        );
                    },
                    complete: function() {
                        $btn.prop('disabled', false).text('Fetch Designers (Raw)');
                    }
                });
            });
            
            $('#test-custom-endpoint').on('click', function() {
                var $btn = $(this);
                var $results = $('#debug-results');
                var endpoint = $('#custom-endpoint').val().trim();
                
                if (!endpoint) {
                    alert('Please enter an endpoint path');
                    return;
                }
                
                $btn.prop('disabled', true).text('Testing...');
                $results.html('<div class="bridallive-loading"><span class="spinner is-active"></span></div>');
                
                $.ajax({
                    url: ajaxurl,
                    method: 'POST',
                    data: {
                        action: 'bridallive_test_custom_endpoint',
                        nonce: '<?php echo wp_create_nonce('bridallive_nonce'); ?>',
                        endpoint: endpoint
                    },
                    success: function(response) {
                        if (response.success) {
                            var statusColor = response.data.response_code == 200 ? '#28a745' : '#dc3545';
                            $results.html(
                                '<div style="background: ' + (response.data.response_code == 200 ? '#d4edda' : '#f8d7da') + '; border-left: 4px solid ' + statusColor + '; padding: 15px; margin-top: 15px;">' +
                                '<strong>Response Code: ' + response.data.response_code + '</strong>' +
                                '</div>' +
                                '<h3 style="margin-top: 20px;">URL: <code>' + response.data.url + '</code></h3>' +
                                '<h3>Is JSON: ' + response.data.is_json + '</h3>' +
                                '<h3 style="margin-top: 20px;">Response:</h3>' +
                                '<pre style="background: #f5f5f5; padding: 15px; overflow: auto; max-height: 400px; border: 1px solid #ddd;">' +
                                JSON.stringify(response.data, null, 2) +
                                '</pre>'
                            );
                        } else {
                            $results.html(
                                '<div style="background: #f8d7da; border-left: 4px solid #dc3545; padding: 15px; margin-top: 15px;">' +
                                '<strong>✗ Request Failed</strong><br>' +
                                response.data.message +
                                '</div>'
                            );
                        }
                    },
                    error: function() {
                        $results.html(
                            '<div style="background: #f8d7da; border-left: 4px solid #dc3545; padding: 15px; margin-top: 15px;">' +
                            '<strong>✗ AJAX Error</strong>' +
                            '</div>'
                        );
                    },
                    complete: function() {
                        $btn.prop('disabled', false).text('Test Endpoint');
                    }
                });
            });
        });
        </script>
        <?php
    }
}

// AJAX handler for clearing logs
add_action('wp_ajax_bridallive_clear_logs', 'bridallive_ajax_clear_logs');
function bridallive_ajax_clear_logs() {
    check_ajax_referer('bridallive_nonce', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized']);
    }
    
    delete_option('bridallive_error_logs');
    wp_send_json_success(['message' => 'Logs cleared']);
}
