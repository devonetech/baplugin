<?php
/**
 * Uninstall BridalLive WooCommerce Sync
 * Fired when the plugin is uninstalled
 */

// Exit if accessed directly
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Delete plugin options
delete_option('bridallive_api_key');
delete_option('bridallive_merchant_id');
delete_option('bridallive_error_logs');
delete_option('bridallive_sync_history');
delete_option('bridallive_send_notifications');

// Drop custom database table
global $wpdb;
$table_name = $wpdb->prefix . 'bridallive_sync_schedules';
$wpdb->query("DROP TABLE IF EXISTS {$table_name}");

// Clear scheduled cron events
wp_clear_scheduled_hook('bridallive_sync_check_schedules');

// Delete all product meta data added by the plugin
$wpdb->query(
    "DELETE FROM {$wpdb->postmeta} 
    WHERE meta_key LIKE '_bridallive_%'"
);

// Optional: Delete all products imported from BridalLive
// Uncomment if you want to remove all synced products on uninstall
/*
$product_ids = $wpdb->get_col(
    "SELECT DISTINCT post_id FROM {$wpdb->postmeta} 
    WHERE meta_key = '_bridallive_id'"
);

foreach ($product_ids as $product_id) {
    wp_delete_post($product_id, true);
}
*/
