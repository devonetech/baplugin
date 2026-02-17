<?php
/**
 * BridalLive Sync Manager
 * Handles synchronization of products from BridalLive to WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

class BridalLive_Sync_Manager {
    
    private $api;
    
    public function __construct() {
        $api_key = get_option('bridallive_api_key');
        $merchant_id = get_option('bridallive_merchant_id');
        $this->api = new BridalLive_API($api_key, $merchant_id);
    }
    
    /**
     * Sync all products for a designer
     */
    public function sync_designer_products($designer_id, $designer_name) {
        $products_response = $this->api->get_designer_products($designer_id);
        
        if (!$products_response['success']) {
            return [
                'success' => false,
                'message' => $products_response['message'],
                'synced' => 0,
                'skipped' => 0
            ];
        }
        
        $products = $products_response['data'];
        
        // LOG: Show first product to see field names
        if (!empty($products) && isset($products[0])) {
            $this->log_debug('First Product Fields', array_keys($products[0]));
            $this->log_debug('First Product Sample', [
                'name' => $products[0]['name'] ?? 'N/A',
                'status' => $products[0]['status'] ?? 'N/A',
                'quantityOnHand' => $products[0]['quantityOnHand'] ?? 'NOT FOUND',
                'quantityInStock' => $products[0]['quantityInStock'] ?? 'NOT FOUND',
                'itemPictureImageUrl' => $products[0]['itemPictureImageUrl'] ?? 'NOT FOUND',
                'additionalImages' => !empty($products[0]['additionalImages']) ? 'FOUND (' . count($products[0]['additionalImages']) . ' images)' : 'NOT FOUND',
                'nbrPictures' => $products[0]['nbrPictures'] ?? 'NOT FOUND'
            ]);
        }
        
        $synced_count = 0;
        $skipped_count = 0;
        $errors = [];
        
        foreach ($products as $product_data) {
            $result = $this->sync_single_product($product_data, $designer_id, $designer_name);
            
            if ($result['success']) {
                if (isset($result['skipped']) && $result['skipped']) {
                    $skipped_count++;
                } else {
                    $synced_count++;
                }
            } else {
                $errors[] = $result['message'];
            }
        }
        
        return [
            'success' => true,
            'message' => "Synced {$synced_count} products" . ($skipped_count > 0 ? ", skipped {$skipped_count}" : '') . (!empty($errors) ? ' with some errors' : ''),
            'synced' => $synced_count,
            'skipped' => $skipped_count,
            'errors' => $errors
        ];
    }
    
    /**
     * Sync a single product
     */
    private function sync_single_product($product_data, $designer_id, $designer_name) {
        try {
            // CRITICAL FILTERING: Only sync items that meet these conditions
            // 1. quantityOnHand must be 1 or more
            if (!isset($product_data['quantityOnHand']) || intval($product_data['quantityOnHand']) < 1) {
                $this->log_debug('Item Skipped', [
                    'name' => $product_data['name'] ?? 'Unknown',
                    'reason' => 'quantityOnHand less than 1',
                    'qty' => $product_data['quantityOnHand'] ?? 0
                ]);
                return [
                    'success' => true,
                    'skipped' => true,
                    'reason' => 'No inventory (quantityOnHand < 1)'
                ];
            }
            
            // 2. status must be 'A' (Active) - BridalLive uses 'A' not 'Active'
            // Valid statuses: A = Active, I = Inactive, D = Discontinued
            if (!isset($product_data['status']) || $product_data['status'] !== 'A') {
                $this->log_debug('Item Skipped', [
                    'name' => $product_data['name'] ?? 'Unknown',
                    'reason' => 'Status not Active',
                    'status' => $product_data['status'] ?? 'Unknown'
                ]);
                return [
                    'success' => true,
                    'skipped' => true,
                    'reason' => 'Status is ' . ($product_data['status'] ?? 'Unknown') . ' (not A/Active)'
                ];
            }
            
            // Check if product already exists by BridalLive ID
            $existing_product_id = $this->get_product_by_bridallive_id($product_data['id']);
            
            if ($existing_product_id) {
                // Update existing product
                $product = wc_get_product($existing_product_id);
            } else {
                // Create new product
                $product = new WC_Product_Simple();
            }
            
            // Use field mapper to get mapped data
            $mapped = BridalLive_Field_Mapper::map_product_data($product_data);
            
            // Set product name (using configured source: store name or vendor name)
            $product->set_name($mapped['name']);
            
            // Set descriptions - use BridalLive fields directly
            if (!empty($product_data['description'])) {
                $product->set_short_description($product_data['description']);
            }
            
            if (!empty($product_data['longDescription'])) {
                $product->set_description($product_data['longDescription']);
            } elseif (!empty($product_data['description'])) {
                // Fallback to description if longDescription is empty
                $product->set_description($product_data['description']);
            }
            
            // Set SKU
            if (!empty($mapped['sku'])) {
                $product->set_sku($mapped['sku']);
            }
            
            // Set pricing - use regularPrice from BridalLive
            if (isset($product_data['regularPrice']) && $product_data['regularPrice'] > 0) {
                $product->set_regular_price($product_data['regularPrice']);
            }
            
            if (isset($product_data['salePrice']) && $product_data['salePrice'] > 0 && $product_data['salePrice'] < $product_data['regularPrice']) {
                $product->set_sale_price($product_data['salePrice']);
            }
            
            // Set stock - use quantityOnHand from product_data
            $stock_qty = intval($product_data['quantityOnHand'] ?? 0);
            $product->set_manage_stock(true);
            $product->set_stock_quantity($stock_qty);
            $product->set_stock_status($stock_qty > 0 ? 'instock' : 'outofstock');
            
            // Set product category (designer/vendor)
            // Use designer_name directly as category
            $category_id = $this->get_or_create_term($designer_name, 'product_cat');
            if ($category_id) {
                $product->set_category_ids([$category_id]);
            }
            
            // Set product tags (department)
            if (!empty($mapped['tags'])) {
                $tag_ids = $this->get_or_create_tags($mapped['tags']);
                $product->set_tag_ids($tag_ids);
            }
            
            // Set product attributes (Color, Size, Designer)
            if (!empty($mapped['attributes'])) {
                $this->set_woocommerce_attributes($product, $mapped['attributes'], $product_data);
            }
            
            // Save the product
            $product_id = $product->save();
            
            // Store BridalLive metadata
            update_post_meta($product_id, '_bridallive_id', $product_data['id']);
            update_post_meta($product_id, '_bridallive_designer', $designer_id);
            update_post_meta($product_id, '_bridallive_designer_name', $designer_name);
            update_post_meta($product_id, '_bridallive_last_sync', current_time('mysql'));
            update_post_meta($product_id, '_bridallive_status', $product_data['status']);
            update_post_meta($product_id, '_bridallive_onhand_qty', $mapped['stock_quantity']);
            
            // Fetch and sync images from itemPictures endpoint
            $this->sync_item_images($product_id, $product_data['id']);
            
            return [
                'success' => true,
                'message' => 'Product synced successfully',
                'product_id' => $product_id,
                'skipped' => false
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error syncing product: ' . $e->getMessage(),
                'skipped' => false
            ];
        }
    }
    
    /**
     * Get product by BridalLive ID
     */
    private function get_product_by_bridallive_id($bridallive_id) {
        global $wpdb;
        
        $product_id = $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} 
            WHERE meta_key = '_bridallive_id' 
            AND meta_value = %s 
            LIMIT 1",
            $bridallive_id
        ));
        
        return $product_id;
    }
    
    /**
     * Sanitize product name
     */
    private function sanitize_product_name($name) {
        return sanitize_text_field($name);
    }
    
    /**
     * Format product description
     */
    private function format_description($product_data) {
        $description = '';
        
        if (!empty($product_data['description'])) {
            $description = wp_kses_post($product_data['description']);
        }
        
        // Add designer information
        if (!empty($product_data['designer_info'])) {
            $description .= "\n\n<strong>Designer:</strong> " . esc_html($product_data['designer_info']);
        }
        
        // Add fabric information
        if (!empty($product_data['fabric'])) {
            $description .= "\n\n<strong>Fabric:</strong> " . esc_html($product_data['fabric']);
        }
        
        // Add care instructions
        if (!empty($product_data['care_instructions'])) {
            $description .= "\n\n<strong>Care Instructions:</strong> " . esc_html($product_data['care_instructions']);
        }
        
        return $description;
    }
    
    /**
     * Format short description
     */
    private function format_short_description($product_data) {
        if (!empty($product_data['short_description'])) {
            return wp_kses_post($product_data['short_description']);
        }
        
        // Create short description from available data
        $short_desc = '';
        
        if (!empty($product_data['style_number'])) {
            $short_desc .= 'Style: ' . esc_html($product_data['style_number']) . '. ';
        }
        
        if (!empty($product_data['description'])) {
            $short_desc .= wp_trim_words($product_data['description'], 20);
        }
        
        return $short_desc;
    }
    
    /**
     * Get or create product categories
     */
    private function get_or_create_categories($product_data, $designer_name) {
        $category_ids = [];
        
        // Create designer category
        $designer_category = $this->get_or_create_term($designer_name, 'product_cat');
        if ($designer_category) {
            $category_ids[] = $designer_category;
        }
        
        // Add product type category
        if (!empty($product_data['category'])) {
            $category = $this->get_or_create_term($product_data['category'], 'product_cat', $designer_category);
            if ($category) {
                $category_ids[] = $category;
            }
        }
        
        // Add additional categories
        if (!empty($product_data['categories']) && is_array($product_data['categories'])) {
            foreach ($product_data['categories'] as $cat_name) {
                $cat_id = $this->get_or_create_term($cat_name, 'product_cat');
                if ($cat_id) {
                    $category_ids[] = $cat_id;
                }
            }
        }
        
        return array_unique($category_ids);
    }
    
    /**
     * Get or create tags
     */
    private function get_or_create_tags($tags) {
        $tag_ids = [];
        
        if (is_array($tags)) {
            foreach ($tags as $tag_name) {
                $tag_id = $this->get_or_create_term($tag_name, 'product_tag');
                if ($tag_id) {
                    $tag_ids[] = $tag_id;
                }
            }
        }
        
        return $tag_ids;
    }
    
    /**
     * Get or create taxonomy term
     */
    private function get_or_create_term($term_name, $taxonomy, $parent = 0) {
        $term = get_term_by('name', $term_name, $taxonomy);
        
        if (!$term) {
            $result = wp_insert_term($term_name, $taxonomy, ['parent' => $parent]);
            
            if (is_wp_error($result)) {
                return null;
            }
            
            return $result['term_id'];
        }
        
        return $term->term_id;
    }
    
    /**
     * Set product attributes
     */
    private function set_product_attributes($product, $attributes_data) {
        $attributes = [];
        
        foreach ($attributes_data as $key => $value) {
            $attribute = new WC_Product_Attribute();
            $attribute->set_name(ucfirst($key));
            $attribute->set_options(is_array($value) ? $value : [$value]);
            $attribute->set_visible(true);
            $attribute->set_variation(false);
            
            $attributes[] = $attribute;
        }
        
        $product->set_attributes($attributes);
    }
    
    /**
     * Sync product images
     */
    private function sync_product_images($product_id, $images) {
        if (empty($images) || !is_array($images)) {
            return;
        }
        
        // Set the first image as featured
        $first_image = reset($images);
        if ($first_image) {
            $image_id = $this->upload_image($first_image, $product_id);
            if ($image_id) {
                set_post_thumbnail($product_id, $image_id);
            }
        }
    }
    
    /**
     * Sync product gallery
     */
    private function sync_product_gallery($product_id, $gallery_images) {
        if (empty($gallery_images) || !is_array($gallery_images)) {
            return;
        }
        
        $gallery_ids = [];
        
        foreach ($gallery_images as $image_url) {
            $image_id = $this->upload_image($image_url, $product_id);
            if ($image_id) {
                $gallery_ids[] = $image_id;
            }
        }
        
        if (!empty($gallery_ids)) {
            $product = wc_get_product($product_id);
            $product->set_gallery_image_ids($gallery_ids);
            $product->save();
        }
    }
    
    /**
     * Upload image to media library
     */
    private function upload_image($image_url, $product_id) {
        // Check if image already exists
        $existing_id = $this->get_attachment_id_by_url($image_url);
        if ($existing_id) {
            return $existing_id;
        }
        
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        require_once(ABSPATH . 'wp-admin/includes/media.php');
        require_once(ABSPATH . 'wp-admin/includes/image.php');
        
        $tmp = download_url($image_url);
        
        if (is_wp_error($tmp)) {
            return false;
        }
        
        $file_array = [
            'name' => basename($image_url),
            'tmp_name' => $tmp
        ];
        
        $id = media_handle_sideload($file_array, $product_id);
        
        if (is_wp_error($id)) {
            @unlink($file_array['tmp_name']);
            return false;
        }
        
        // Store original URL as meta
        update_post_meta($id, '_bridallive_image_url', $image_url);
        
        return $id;
    }
    
    /**
     * Get attachment ID by URL
     */
    private function get_attachment_id_by_url($url) {
        global $wpdb;
        
        $attachment_id = $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} 
            WHERE meta_key = '_bridallive_image_url' 
            AND meta_value = %s 
            LIMIT 1",
            $url
        ));
        
        return $attachment_id;
    }
    
    /**
     * Log debug message
     */
    private function log_debug($title, $data = null) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            $message = "BridalLive Sync Debug - {$title}";
            if ($data !== null) {
                $message .= ': ' . print_r($data, true);
            }
            error_log($message);
        }
    }
    
    /**
     * Log error message
     */
    private function log_error($title, $data = null) {
        $message = "BridalLive Sync Error - {$title}";
        if ($data !== null) {
            $message .= ': ' . print_r($data, true);
        }
        error_log($message);
        
        // Also store in database
        global $wpdb;
        $table_name = $wpdb->prefix . 'bridallive_logs';
        
        $wpdb->insert(
            $table_name,
            [
                'log_type' => 'error',
                'message' => $title,
                'details' => is_array($data) || is_object($data) ? json_encode($data) : $data,
                'created_at' => current_time('mysql')
            ],
            ['%s', '%s', '%s', '%s']
        );
    }
    
    /**
     * Sync images for an item by fetching from itemPictures API
     */
    private function sync_item_images($product_id, $item_id) {
        // CRITICAL: Delete existing product images first to prevent accumulation
        $this->delete_product_images($product_id);
        
        // Get item pictures from API
        $pictures = $this->api->get_item_pictures($item_id);
        
        if (empty($pictures)) {
            $this->log_debug('No pictures found for item', [
                'product_id' => $product_id,
                'item_id' => $item_id
            ]);
            return false;
        }
        
        $this->log_debug('Processing item pictures', [
            'product_id' => $product_id,
            'item_id' => $item_id,
            'picture_count' => count($pictures)
        ]);
        
        // Sort by sequence
        usort($pictures, function($a, $b) {
            $seq_a = isset($a['sequence']) ? intval($a['sequence']) : 999;
            $seq_b = isset($b['sequence']) ? intval($b['sequence']) : 999;
            return $seq_a - $seq_b;
        });
        
        $image_urls = [];
        foreach ($pictures as $picture) {
            if (!empty($picture['imageUrl'])) {
                $image_urls[] = $picture['imageUrl'];
            }
        }
        
        if (empty($image_urls)) {
            $this->log_debug('No valid image URLs found', [
                'product_id' => $product_id,
                'item_id' => $item_id
            ]);
            return false;
        }
        
        $this->log_debug('Image URLs extracted', [
            'product_id' => $product_id,
            'total_urls' => count($image_urls),
            'first_url' => $image_urls[0]
        ]);
        
        // First image as featured image
        $featured_url = $image_urls[0];
        $this->log_debug('Setting featured image', [
            'product_id' => $product_id,
            'url' => $featured_url
        ]);
        
        $featured_id = $this->sync_featured_image($product_id, $featured_url);
        
        // Rest as gallery (skip first one since it's featured)
        if (count($image_urls) > 1) {
            $gallery_urls = array_slice($image_urls, 1);
            $this->log_debug('Setting gallery images', [
                'product_id' => $product_id,
                'count' => count($gallery_urls)
            ]);
            $this->sync_gallery_images($product_id, $gallery_urls);
        }
        
        return true;
    }
    
    /**
     * Delete all existing images for a product before syncing new ones
     */
    private function delete_product_images($product_id) {
        // Get current featured image
        $thumbnail_id = get_post_thumbnail_id($product_id);
        
        // Get current gallery images
        $gallery_ids = get_post_meta($product_id, '_product_image_gallery', true);
        
        $all_image_ids = [];
        
        if ($thumbnail_id) {
            $all_image_ids[] = $thumbnail_id;
        }
        
        if (!empty($gallery_ids)) {
            $gallery_array = explode(',', $gallery_ids);
            $all_image_ids = array_merge($all_image_ids, $gallery_array);
        }
        
        // Delete all images
        foreach ($all_image_ids as $image_id) {
            if (!empty($image_id)) {
                wp_delete_attachment($image_id, true);
            }
        }
        
        // Clear the meta
        delete_post_thumbnail($product_id);
        delete_post_meta($product_id, '_product_image_gallery');
        
        $this->log_debug('Deleted existing images', [
            'product_id' => $product_id,
            'deleted_count' => count($all_image_ids)
        ]);
    }
    
    /**
     * Sync featured image for product
     */
    private function sync_featured_image($product_id, $image_url) {
        if (empty($image_url)) {
            return false;
        }
        
        $this->log_debug('Downloading featured image', [
            'product_id' => $product_id,
            'url' => $image_url
        ]);
        
        // Download and attach image with unique filename
        $image_id = $this->download_and_attach_image($image_url, $product_id, 'featured');
        
        if ($image_id) {
            set_post_thumbnail($product_id, $image_id);
            update_post_meta($image_id, '_bridallive_image_url', $image_url);
            update_post_meta($image_id, '_bridallive_image_type', 'featured');
            
            $this->log_debug('Featured image set', [
                'product_id' => $product_id,
                'image_id' => $image_id
            ]);
            
            return $image_id;
        }
        
        $this->log_error('Featured image failed', [
            'product_id' => $product_id,
            'url' => $image_url
        ]);
        
        return false;
    }
    
    /**
     * Sync gallery images for product
     */
    private function sync_gallery_images($product_id, $image_urls) {
        if (empty($image_urls) || !is_array($image_urls)) {
            return false;
        }
        
        $this->log_debug('Downloading gallery images', [
            'product_id' => $product_id,
            'count' => count($image_urls)
        ]);
        
        $gallery_ids = [];
        $index = 1;
        
        // Download all images first
        foreach ($image_urls as $image_url) {
            if (empty($image_url)) {
                continue;
            }
            
            $image_id = $this->download_and_attach_image($image_url, $product_id, 'gallery-' . $index);
            
            if ($image_id) {
                $gallery_ids[] = $image_id;
                update_post_meta($image_id, '_bridallive_image_url', $image_url);
                update_post_meta($image_id, '_bridallive_image_type', 'gallery');
                update_post_meta($image_id, '_bridallive_image_index', $index);
            }
            
            $index++;
        }
        
        // CRITICAL: Set ALL gallery IDs at once as comma-separated string
        // This is how the working plugin does it - ONE update with ALL IDs
        if (!empty($gallery_ids)) {
            $gallery_string = implode(',', $gallery_ids);
            
            // Delete old gallery first
            delete_post_meta($product_id, '_product_image_gallery');
            
            // Set new gallery with ALL IDs at once
            update_post_meta($product_id, '_product_image_gallery', $gallery_string);
            
            $this->log_debug('Gallery images set (complete string)', [
                'product_id' => $product_id,
                'image_ids' => $gallery_ids,
                'count' => count($gallery_ids),
                'gallery_string' => $gallery_string
            ]);
            
            return true;
        }
        
        return false;
    }
    
    /**
     * Download and attach image to product
     */
    private function download_and_attach_image($image_url, $product_id, $type = 'image') {
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        require_once(ABSPATH . 'wp-admin/includes/media.php');
        require_once(ABSPATH . 'wp-admin/includes/image.php');
        
        // Download image to temp file
        $tmp = download_url($image_url);
        
        if (is_wp_error($tmp)) {
            $this->log_error('Image Download Failed', [
                'url' => $image_url,
                'error' => $tmp->get_error_message()
            ]);
            return false;
        }
        
        // Get file extension from URL
        $parsed_url = parse_url($image_url);
        $path = $parsed_url['path'] ?? '';
        $file_ext = pathinfo($path, PATHINFO_EXTENSION);
        
        if (empty($file_ext)) {
            $file_ext = 'jpg'; // default
        }
        
        // Create unique filename: product-{id}-{type}-{timestamp}.{ext}
        $filename = 'product-' . $product_id . '-' . $type . '-' . time() . '-' . wp_rand(1000, 9999) . '.' . $file_ext;
        
        // Prepare file array
        $file_array = [
            'name' => $filename,
            'tmp_name' => $tmp
        ];
        
        // Upload to media library
        $attachment_id = media_handle_sideload($file_array, $product_id);
        
        if (is_wp_error($attachment_id)) {
            @unlink($tmp);
            $this->log_error('Image Upload Failed', [
                'url' => $image_url,
                'filename' => $filename,
                'error' => $attachment_id->get_error_message()
            ]);
            return false;
        }
        
        $this->log_debug('Image uploaded successfully', [
            'attachment_id' => $attachment_id,
            'filename' => $filename,
            'product_id' => $product_id,
            'type' => $type
        ]);
        
        return $attachment_id;
    }
    
    /**
     * Set WooCommerce attributes (Color, Size, Designer)
     */
    private function set_woocommerce_attributes($product, $mapped_attributes, $product_data) {
        $attributes = [];
        
        foreach ($mapped_attributes as $taxonomy => $attr_data) {
            // Register taxonomy if it doesn't exist
            if (!taxonomy_exists($taxonomy)) {
                $this->register_product_attribute($attr_data['name'], $taxonomy);
            }
            
            // Get or create term
            $term = term_exists($attr_data['value'], $taxonomy);
            
            if (!$term) {
                $term = wp_insert_term($attr_data['value'], $taxonomy);
                if (is_wp_error($term)) {
                    continue;
                }
            }
            
            $term_id = is_array($term) ? $term['term_id'] : $term;
            
            // Set product term
            wp_set_object_terms($product->get_id(), $term_id, $taxonomy);
            
            // Create attribute object
            $attribute = new WC_Product_Attribute();
            $attribute->set_id(wc_attribute_taxonomy_id_by_name($taxonomy));
            $attribute->set_name($taxonomy);
            $attribute->set_options([$term_id]);
            $attribute->set_visible($attr_data['visible']);
            $attribute->set_variation($attr_data['variation']);
            
            $attributes[$taxonomy] = $attribute;
        }
        
        if (!empty($attributes)) {
            $product->set_attributes($attributes);
        }
    }
    
    /**
     * Register a product attribute taxonomy
     */
    private function register_product_attribute($label, $taxonomy) {
        // Extract attribute name from taxonomy (pa_color -> color)
        $attribute_name = str_replace('pa_', '', $taxonomy);
        
        // Check if already registered
        $attribute_id = wc_attribute_taxonomy_id_by_name($taxonomy);
        
        if ($attribute_id) {
            return $attribute_id;
        }
        
        // Register new attribute
        $attribute_id = wc_create_attribute([
            'name' => $label,
            'slug' => $attribute_name,
            'type' => 'select',
            'order_by' => 'menu_order',
            'has_archives' => false
        ]);
        
        if (is_wp_error($attribute_id)) {
            $this->log_error('Attribute Registration Failed', [
                'taxonomy' => $taxonomy,
                'label' => $label,
                'error' => $attribute_id->get_error_message()
            ]);
            return false;
        }
        
        // Register taxonomy
        register_taxonomy($taxonomy, ['product'], [
            'hierarchical' => false,
            'label' => $label,
            'show_ui' => true,
            'query_var' => true,
            'rewrite' => ['slug' => $attribute_name]
        ]);
        
        return $attribute_id;
    }
}
