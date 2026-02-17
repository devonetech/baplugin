<?php
/**
 * BridalLive API Handler
 * Manages all communication with the BridalLive API
 */

if (!defined('ABSPATH')) {
    exit;
}

class BridalLive_API {
    private $api_key;
    private $retailer_id;
    private $api_base_url = 'https://app.bridallive.com/bl-server/api/';
    private $auth_token = null;
    private $token_expiry = null;
    
    public function __construct($api_key = null, $retailer_id = null) {
        $this->api_key = $api_key ?: get_option('bridallive_api_key');
        $this->retailer_id = $retailer_id ?: get_option('bridallive_merchant_id'); // Using merchant_id field for retailer_id
    }
    
    /**
     * Get full API URL for an endpoint
     */
    public function get_api_url($endpoint) {
        return $this->api_base_url . $endpoint;
    }
    
    /**
     * Get authentication token (with caching and auto-refresh)
     */
    private function get_auth_token() {
        // Check if we have a valid cached token
        if ($this->auth_token && $this->token_expiry && time() < $this->token_expiry) {
            $this->log_debug('Using Cached Token', 'Token still valid');
            return $this->auth_token;
        }
        
        // Try to get cached token from transient
        $cached_token = get_transient('bridallive_auth_token');
        if ($cached_token) {
            $this->auth_token = $cached_token;
            $this->token_expiry = get_transient('bridallive_token_expiry');
            $this->log_debug('Using Cached Token from DB', 'Token retrieved from transient');
            return $this->auth_token;
        }
        
        // Log authentication attempt
        $this->log_debug('Authentication Attempt', [
            'retailer_id' => substr($this->retailer_id, 0, 5) . '...',
            'api_key' => substr($this->api_key, 0, 5) . '...'
        ]);
        
        // Authenticate and get new token
        $auth_response = wp_remote_post($this->api_base_url . 'auth/apiLogin', [
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json'
            ],
            'body' => json_encode([
                'retailerId' => $this->retailer_id,
                'apiKey' => $this->api_key
            ]),
            'timeout' => 30
        ]);
        
        if (is_wp_error($auth_response)) {
            $this->log_error('Authentication Request Failed', $auth_response->get_error_message());
            return false;
        }
        
        $response_code = wp_remote_retrieve_response_code($auth_response);
        $response_body = wp_remote_retrieve_body($auth_response);
        
        // Log the response
        $this->log_debug('Auth Response', [
            'code' => $response_code,
            'body_preview' => substr($response_body, 0, 200)
        ]);
        
        if ($response_code !== 200) {
            $decoded = json_decode($response_body, true);
            $error_msg = 'Authentication failed';
            
            if ($decoded && isset($decoded['errors'])) {
                $errors = [];
                foreach ($decoded['errors'] as $error) {
                    if (isset($error['message'])) {
                        $errors[] = $error['message'];
                    }
                }
                if (!empty($errors)) {
                    $error_msg .= ': ' . implode('; ', $errors);
                }
            }
            
            $this->log_error('Authentication Error', [
                'code' => $response_code,
                'message' => $error_msg,
                'body' => $response_body
            ]);
            return false;
        }
        
        $auth_data = json_decode($response_body, true);
        
        if (!$auth_data || !isset($auth_data['token'])) {
            $this->log_error('Invalid Auth Response', [
                'message' => 'No token in response',
                'body' => $response_body
            ]);
            return false;
        }
        
        $this->auth_token = $auth_data['token'];
        
        // Token expires in 8 hours - cache for 7.5 hours to be safe
        $expiry_time = time() + (7.5 * 60 * 60);
        $this->token_expiry = $expiry_time;
        
        // Cache the token
        set_transient('bridallive_auth_token', $this->auth_token, 7.5 * 60 * 60);
        set_transient('bridallive_token_expiry', $expiry_time, 7.5 * 60 * 60);
        
        $this->log_debug('Authentication Success', [
            'token_preview' => substr($this->auth_token, 0, 20) . '...',
            'expires' => date('Y-m-d H:i:s', $expiry_time)
        ]);
        
        return $this->auth_token;
    }
    
    /**
     * Test API connection
     */
    public function test_connection() {
        // Test authentication
        $token = $this->get_auth_token();
        
        if (!$token) {
            return [
                'success' => false,
                'message' => 'Authentication failed. Please check your Retailer ID and API Key.'
            ];
        }
        
        return [
            'success' => true,
            'message' => 'Connection successful! Authentication token obtained.'
        ];
    }
    
    /**
     * Get all designers/vendors
     */
    public function get_designers() {
        // Clear any stale cached token first
        delete_transient('bridallive_auth_token');
        delete_transient('bridallive_token_expiry');
        $this->auth_token = null;
        
        // Get fresh token
        $token = $this->get_auth_token();
        
        if (!$token) {
            return [
                'success' => false,
                'message' => 'Authentication failed',
                'data' => []
            ];
        }
        
        $this->log_debug('Fetching Vendors', [
            'token_preview' => substr($token, 0, 20) . '...',
            'endpoint' => 'vendors/list (POST) with token header'
        ]);
        
        // BridalLive uses vendors/list endpoint with query params and token header
        $url = $this->api_base_url . 'vendors/list?' . http_build_query([
            'page' => 1,
            'size' => 500,
            'sortDirection' => 'asc',
            'sortField' => 'name'
        ]);
        
        $response = wp_remote_post($url, [
            'headers' => [
                'Content-Type' => 'application/json',
                'token' => $token  // Use 'token' header, not 'Authorization: Bearer'
            ],
            'body' => '{}',
            'timeout' => 60
        ]);
        
        if (is_wp_error($response)) {
            return [
                'success' => false,
                'message' => $response->get_error_message(),
                'data' => []
            ];
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        
        if ($response_code !== 200) {
            $this->log_error('Vendors API Error', [
                'code' => $response_code,
                'body' => substr($response_body, 0, 500)
            ]);
            
            return [
                'success' => false,
                'message' => "HTTP $response_code: " . substr($response_body, 0, 200),
                'data' => []
            ];
        }
        
        $decoded = json_decode($response_body, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            return [
                'success' => false,
                'message' => 'Invalid JSON response from vendors API',
                'data' => []
            ];
        }
        
        // Response can have 'content' or 'result' field
        $vendors = isset($decoded['content']) ? $decoded['content'] : (isset($decoded['result']) ? $decoded['result'] : []);
        
        $this->log_debug('Vendors Retrieved', [
            'count' => count($vendors)
        ]);
        
        return [
            'success' => true,
            'message' => 'Designers retrieved successfully',
            'data' => $vendors
        ];
    }
    
    /**
     * Get products for a specific vendor/designer
     */
    public function get_designer_products($designer_id) {
        $token = $this->get_auth_token();
        
        if (!$token) {
            return [
                'success' => false,
                'message' => 'Authentication failed',
                'data' => []
            ];
        }
        
        // BridalLive uses items/list endpoint with vendorId in body
        $url = $this->api_base_url . 'items/list?' . http_build_query([
            'page' => 1,
            'size' => 500,
            'sortDirection' => 'asc',
            'sortField' => 'name'
        ]);
        
        $response = wp_remote_post($url, [
            'headers' => [
                'Content-Type' => 'application/json',
                'token' => $token
            ],
            'body' => json_encode(['vendorId' => intval($designer_id)]),
            'timeout' => 60
        ]);
        
        if (is_wp_error($response)) {
            return [
                'success' => false,
                'message' => $response->get_error_message(),
                'data' => []
            ];
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        
        if ($response_code !== 200) {
            return [
                'success' => false,
                'message' => "HTTP $response_code: " . substr($response_body, 0, 200),
                'data' => []
            ];
        }
        
        $decoded = json_decode($response_body, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            return [
                'success' => false,
                'message' => 'Invalid JSON response from items API',
                'data' => []
            ];
        }
        
        $items = isset($decoded['content']) ? $decoded['content'] : (isset($decoded['result']) ? $decoded['result'] : []);
        
        return [
            'success' => true,
            'message' => 'Products retrieved successfully',
            'data' => $items
        ];
    }
    
    /**
     * Get item pictures for a specific item
     */
    public function get_item_pictures($item_id) {
        $token = $this->get_auth_token();
        
        if (!$token) {
            return [];
        }
        
        $url = $this->api_base_url . 'itemPictures/list?' . http_build_query([
            'page' => 1,
            'size' => 100,
            'sortDirection' => 'asc',
            'sortField' => 'sequence'
        ]);
        
        $response = wp_remote_post($url, [
            'headers' => [
                'Content-Type' => 'application/json',
                'token' => $token
            ],
            'body' => json_encode(['itemId' => intval($item_id)]),
            'timeout' => 30
        ]);
        
        if (is_wp_error($response)) {
            $this->log_error('Get Item Pictures Failed', [
                'item_id' => $item_id,
                'error' => $response->get_error_message()
            ]);
            return [];
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        
        if ($response_code !== 200) {
            $this->log_error('Get Item Pictures Failed', [
                'item_id' => $item_id,
                'code' => $response_code
            ]);
            return [];
        }
        
        $decoded = json_decode(wp_remote_retrieve_body($response), true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            return [];
        }
        
        $pictures = isset($decoded['content']) ? $decoded['content'] : (isset($decoded['result']) ? $decoded['result'] : []);
        
        $this->log_debug('Item Pictures Retrieved', [
            'item_id' => $item_id,
            'count' => count($pictures)
        ]);
        
        return $pictures;
    }
    
    /**
     * Get single product details
     */
    public function get_product($product_id) {
        $token = $this->get_auth_token();
        
        if (!$token) {
            return [
                'success' => false,
                'message' => 'Authentication failed',
                'data' => null
            ];
        }
        
        $response = $this->make_request('GET', "inventory/{$product_id}");
        
        if (is_wp_error($response)) {
            return [
                'success' => false,
                'message' => $response->get_error_message(),
                'data' => null
            ];
        }
        
        return [
            'success' => true,
            'message' => 'Product retrieved successfully',
            'data' => $response
        ];
    }
    
    /**
     * Make API request
     */
    private function make_request($method, $endpoint, $body = null) {
        $token = $this->get_auth_token();
        
        if (!$token) {
            return new WP_Error('auth_error', 'Failed to obtain authentication token');
        }
        
        $url = $this->api_base_url . $endpoint;
        
        $args = [
            'method' => $method,
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json'
            ],
            'timeout' => 60
        ];
        
        if ($body && in_array($method, ['POST', 'PUT', 'PATCH'])) {
            $args['body'] = json_encode($body);
        }
        
        $response = wp_remote_request($url, $args);
        
        if (is_wp_error($response)) {
            $this->log_error('API Request Error', $response->get_error_message());
            return $response;
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        
        // Log raw response for debugging
        $this->log_debug('API Raw Response', [
            'endpoint' => $endpoint,
            'code' => $response_code,
            'body' => substr($response_body, 0, 500), // First 500 chars only
            'body_length' => strlen($response_body)
        ]);
        
        // Handle 401 - token might have expired
        if ($response_code === 401) {
            // Clear cached token and retry once
            delete_transient('bridallive_auth_token');
            delete_transient('bridallive_token_expiry');
            $this->auth_token = null;
            
            $this->log_debug('Token Expired', 'Attempting to re-authenticate');
            
            // Try one more time with new token
            $new_token = $this->get_auth_token();
            if ($new_token) {
                $args['headers']['Authorization'] = 'Bearer ' . $new_token;
                $response = wp_remote_request($url, $args);
                $response_code = wp_remote_retrieve_response_code($response);
                $response_body = wp_remote_retrieve_body($response);
            }
        }
        
        if ($response_code < 200 || $response_code >= 300) {
            $error_message = "API Error: HTTP {$response_code}";
            
            // Try to decode error message
            $decoded = json_decode($response_body, true);
            if ($decoded && isset($decoded['errors'])) {
                $errors = [];
                foreach ($decoded['errors'] as $error) {
                    if (isset($error['message'])) {
                        $errors[] = $error['message'];
                    }
                }
                if (!empty($errors)) {
                    $error_message .= ' - ' . implode('; ', $errors);
                }
            } elseif ($decoded && isset($decoded['message'])) {
                $error_message .= ' - ' . $decoded['message'];
            } elseif ($decoded && isset($decoded['error'])) {
                $error_message .= ' - ' . $decoded['error'];
            } else {
                // Include raw response if can't decode
                $error_message .= ' - ' . substr($response_body, 0, 200);
            }
            
            $this->log_error('API Error', [
                'message' => $error_message,
                'endpoint' => $endpoint,
                'code' => $response_code
            ]);
            return new WP_Error('api_error', $error_message);
        }
        
        // Handle empty response
        if (empty($response_body)) {
            $this->log_error('Empty Response', "API returned empty body for endpoint: {$endpoint}");
            return new WP_Error('empty_response', 'API returned empty response');
        }
        
        // Try to decode JSON
        $decoded = json_decode($response_body, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            $json_error = json_last_error_msg();
            $this->log_error('JSON Decode Error', [
                'error' => $json_error,
                'endpoint' => $endpoint,
                'response_preview' => substr($response_body, 0, 500)
            ]);
            
            // Return a more helpful error
            return new WP_Error(
                'json_error', 
                "Failed to decode API response. Error: {$json_error}. The API may be returning HTML or invalid JSON."
            );
        }
        
        return $decoded;
    }
    
    /**
     * Log error messages
     */
    private function log_error($title, $message) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log("BridalLive Sync - {$title}: " . print_r($message, true));
        }
        
        // Store in option for admin viewing
        $logs = get_option('bridallive_error_logs', []);
        $logs[] = [
            'time' => current_time('mysql'),
            'title' => $title,
            'message' => $message
        ];
        
        // Keep only last 100 errors
        if (count($logs) > 100) {
            $logs = array_slice($logs, -100);
        }
        
        update_option('bridallive_error_logs', $logs);
    }
    
    /**
     * Log debug messages
     */
    private function log_debug($title, $message) {
        if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
            error_log("BridalLive Sync Debug - {$title}: " . print_r($message, true));
        }
    }
}
