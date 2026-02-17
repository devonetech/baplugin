<?php
/**
 * BridalLive Cron Manager
 * Handles scheduled sync operations
 */

if (!defined('ABSPATH')) {
    exit;
}

class BridalLive_Cron {
    
    public function __construct() {
        add_action('bridallive_sync_check_schedules', [$this, 'check_sync_schedules']);
    }
    
    /**
     * Check and execute scheduled syncs
     */
    public function check_sync_schedules() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'bridallive_sync_schedules';
        
        // Get all schedules that are due for sync
        $schedules = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table_name} 
            WHERE auto_sync = 1 
            AND status = 'active' 
            AND (next_sync IS NULL OR next_sync <= %s)",
            current_time('mysql')
        ), ARRAY_A);
        
        if (empty($schedules)) {
            return;
        }
        
        $sync_manager = new BridalLive_Sync_Manager();
        
        foreach ($schedules as $schedule) {
            $this->log_sync_start($schedule);
            
            // Perform sync
            $result = $sync_manager->sync_designer_products(
                $schedule['designer_id'],
                $schedule['designer_name']
            );
            
            // Update schedule
            $next_sync = null;
            if ($schedule['sync_interval'] > 0) {
                $next_sync = date('Y-m-d H:i:s', strtotime("+{$schedule['sync_interval']} days"));
            }
            
            $wpdb->update(
                $table_name,
                [
                    'last_sync' => current_time('mysql'),
                    'next_sync' => $next_sync
                ],
                ['id' => $schedule['id']],
                ['%s', '%s'],
                ['%d']
            );
            
            $this->log_sync_complete($schedule, $result);
            
            // Send email notification if enabled
            $this->send_sync_notification($schedule, $result);
        }
    }
    
    /**
     * Log sync start
     */
    private function log_sync_start($schedule) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log("BridalLive Sync: Starting scheduled sync for {$schedule['designer_name']}");
        }
    }
    
    /**
     * Log sync completion
     */
    private function log_sync_complete($schedule, $result) {
        $log_entry = [
            'time' => current_time('mysql'),
            'designer' => $schedule['designer_name'],
            'synced' => $result['synced'] ?? 0,
            'success' => $result['success'],
            'message' => $result['message'] ?? ''
        ];
        
        // Store sync history
        $history = get_option('bridallive_sync_history', []);
        $history[] = $log_entry;
        
        // Keep only last 100 entries
        if (count($history) > 100) {
            $history = array_slice($history, -100);
        }
        
        update_option('bridallive_sync_history', $history);
        
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log("BridalLive Sync: Completed sync for {$schedule['designer_name']} - " . json_encode($log_entry));
        }
    }
    
    /**
     * Send sync notification email
     */
    private function send_sync_notification($schedule, $result) {
        $send_notifications = get_option('bridallive_send_notifications', false);
        
        if (!$send_notifications) {
            return;
        }
        
        $admin_email = get_option('admin_email');
        $site_name = get_bloginfo('name');
        
        $subject = sprintf(
            '[%s] BridalLive Sync: %s',
            $site_name,
            $result['success'] ? 'Success' : 'Error'
        );
        
        $message = sprintf(
            "Designer: %s\n" .
            "Sync Time: %s\n" .
            "Products Synced: %d\n" .
            "Status: %s\n" .
            "Message: %s\n",
            $schedule['designer_name'],
            current_time('mysql'),
            $result['synced'] ?? 0,
            $result['success'] ? 'Success' : 'Failed',
            $result['message'] ?? ''
        );
        
        if (!empty($result['errors'])) {
            $message .= "\nErrors:\n" . implode("\n", $result['errors']);
        }
        
        wp_mail($admin_email, $subject, $message);
    }
}
