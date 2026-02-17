<?php
/**
 * BridalLive Field Mapper
 * Handles field mapping configuration between BridalLive and WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

class BridalLive_Field_Mapper {
    
    /**
     * Get default field mappings
     */
    public static function get_default_mappings() {
        return [
            'product_name_source' => 'name',  // 'name' or 'vendorItemName'
            'featured_image' => 'itemPictureImageUrl',
            'gallery_images' => 'additionalImages',
            'short_description' => 'description',
            'long_description' => 'longDescription',
            'sku' => 'itemNumber',
            'regular_price' => 'regularPrice',
            'sale_price' => 'salePrice',
            'stock_quantity' => 'quantityOnHand',
            'category' => 'vendorName',
            'tags' => 'departmentName',
            'attribute_color' => 'color',
            'attribute_size' => 'size',
            'attribute_designer' => 'vendorName'
        ];
    }
    
    /**
     * Get current field mappings (with user overrides)
     */
    public static function get_mappings() {
        $defaults = self::get_default_mappings();
        $saved = get_option('bridallive_field_mappings', []);
        
        return array_merge($defaults, $saved);
    }
    
    /**
     * Save field mappings
     */
    public static function save_mappings($mappings) {
        update_option('bridallive_field_mappings', $mappings);
    }
    
    /**
     * Get mapped value from product data
     */
    public static function get_mapped_value($product_data, $field_key) {
        $mappings = self::get_mappings();
        
        if (!isset($mappings[$field_key])) {
            return null;
        }
        
        $bl_field = $mappings[$field_key];
        
        return isset($product_data[$bl_field]) ? $product_data[$bl_field] : null;
    }
    
    /**
     * Map product data to WooCommerce format
     */
    public static function map_product_data($product_data) {
        $mappings = self::get_mappings();
        
        $mapped = [
            'name' => self::get_product_name($product_data, $mappings),
            'short_description' => $product_data[$mappings['short_description']] ?? '',
            'description' => $product_data[$mappings['long_description']] ?? '',
            'sku' => $product_data[$mappings['sku']] ?? '',
            'regular_price' => $product_data[$mappings['regular_price']] ?? 0,
            'sale_price' => $product_data[$mappings['sale_price']] ?? null,
            'stock_quantity' => intval($product_data[$mappings['stock_quantity']] ?? 0),
            'featured_image_url' => $product_data[$mappings['featured_image']] ?? null,
            'gallery_images' => self::get_gallery_images($product_data, $mappings),
            'category' => $product_data[$mappings['category']] ?? '',
            'tags' => self::get_tags($product_data, $mappings),
            'attributes' => self::get_attributes($product_data, $mappings)
        ];
        
        return $mapped;
    }
    
    /**
     * Get product name based on mapping preference
     */
    private static function get_product_name($product_data, $mappings) {
        $source = $mappings['product_name_source'];
        
        if ($source === 'vendorItemName' && !empty($product_data['vendorItemName'])) {
            return $product_data['vendorItemName'];
        }
        
        return $product_data['name'] ?? 'Unnamed Product';
    }
    
    /**
     * Get gallery images array
     */
    private static function get_gallery_images($product_data, $mappings) {
        $gallery_field = $mappings['gallery_images'];
        
        if (!isset($product_data[$gallery_field])) {
            return [];
        }
        
        $images = $product_data[$gallery_field];
        
        // If it's an array of image objects
        if (is_array($images)) {
            $urls = [];
            foreach ($images as $image) {
                if (is_array($image) && isset($image['imageUrl'])) {
                    $urls[] = $image['imageUrl'];
                } elseif (is_string($image)) {
                    $urls[] = $image;
                }
            }
            return $urls;
        }
        
        return [];
    }
    
    /**
     * Get tags from product data
     */
    private static function get_tags($product_data, $mappings) {
        $tags_field = $mappings['tags'];
        
        if (!isset($product_data[$tags_field])) {
            return [];
        }
        
        $tag_value = $product_data[$tags_field];
        
        // If it's a string, return as single tag
        if (is_string($tag_value)) {
            return [$tag_value];
        }
        
        // If it's already an array
        if (is_array($tag_value)) {
            return $tag_value;
        }
        
        return [];
    }
    
    /**
     * Get product attributes
     */
    private static function get_attributes($product_data, $mappings) {
        $attributes = [];
        
        // Color attribute
        if (!empty($product_data[$mappings['attribute_color']])) {
            $attributes['pa_color'] = [
                'name' => 'Color',
                'value' => $product_data[$mappings['attribute_color']],
                'visible' => true,
                'variation' => true
            ];
        }
        
        // Size attribute
        if (!empty($product_data[$mappings['attribute_size']])) {
            $attributes['pa_size'] = [
                'name' => 'Size',
                'value' => $product_data[$mappings['attribute_size']],
                'visible' => true,
                'variation' => true
            ];
        }
        
        // Designer attribute
        if (!empty($product_data[$mappings['attribute_designer']])) {
            $attributes['pa_designer'] = [
                'name' => 'Designer',
                'value' => $product_data[$mappings['attribute_designer']],
                'visible' => true,
                'variation' => false
            ];
        }
        
        return $attributes;
    }
    
    /**
     * Get available BridalLive fields for mapping
     */
    public static function get_available_bl_fields() {
        return [
            'name' => 'Store Item Name',
            'vendorItemName' => 'Vendor Item Name',
            'description' => 'Description',
            'longDescription' => 'Long Description',
            'notes' => 'Notes',
            'itemNumber' => 'Item Number',
            'itemPictureImageUrl' => 'Item Picture URL',
            'additionalImages' => 'Additional Images',
            'regularPrice' => 'Regular Price',
            'salePrice' => 'Sale Price',
            'currentPrice' => 'Current Price',
            'quantityOnHand' => 'Quantity On Hand',
            'quantityInStock' => 'Quantity In Stock',
            'color' => 'Color',
            'color2' => 'Color 2',
            'size' => 'Size',
            'vendorName' => 'Vendor Name',
            'vendorCode' => 'Vendor Code',
            'departmentName' => 'Department Name',
            'departmentCode' => 'Department Code'
        ];
    }
    
    /**
     * Render field mapping settings page
     */
    public static function render_settings_page() {
        if (isset($_POST['save_field_mappings'])) {
            check_admin_referer('bridallive_field_mappings');
            
            $mappings = [
                'product_name_source' => sanitize_text_field($_POST['product_name_source']),
                'featured_image' => sanitize_text_field($_POST['featured_image']),
                'gallery_images' => sanitize_text_field($_POST['gallery_images']),
                'short_description' => sanitize_text_field($_POST['short_description']),
                'long_description' => sanitize_text_field($_POST['long_description']),
                'sku' => sanitize_text_field($_POST['sku']),
                'regular_price' => sanitize_text_field($_POST['regular_price']),
                'sale_price' => sanitize_text_field($_POST['sale_price']),
                'stock_quantity' => sanitize_text_field($_POST['stock_quantity']),
                'category' => sanitize_text_field($_POST['category']),
                'tags' => sanitize_text_field($_POST['tags']),
                'attribute_color' => sanitize_text_field($_POST['attribute_color']),
                'attribute_size' => sanitize_text_field($_POST['attribute_size']),
                'attribute_designer' => sanitize_text_field($_POST['attribute_designer'])
            ];
            
            self::save_mappings($mappings);
            
            echo '<div class="notice notice-success is-dismissible"><p>Field mappings saved successfully!</p></div>';
        }
        
        $mappings = self::get_mappings();
        $available_fields = self::get_available_bl_fields();
        
        ?>
        <div class="wrap">
            <h1>Field Mapping Settings</h1>
            <p class="description">Configure how BridalLive fields map to WooCommerce product fields.</p>
            
            <form method="post" action="">
                <?php wp_nonce_field('bridallive_field_mappings'); ?>
                
                <table class="form-table">
                    <tbody>
                        <tr>
                            <th scope="row">
                                <label>Product Name Source</label>
                            </th>
                            <td>
                                <select name="product_name_source" class="regular-text">
                                    <option value="name" <?php selected($mappings['product_name_source'], 'name'); ?>>
                                        Store Item Name (name)
                                    </option>
                                    <option value="vendorItemName" <?php selected($mappings['product_name_source'], 'vendorItemName'); ?>>
                                        Vendor Item Name (vendorItemName)
                                    </option>
                                </select>
                                <p class="description">Choose whether to use the store's item name or vendor's item name as the product title in WooCommerce.</p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label>Featured Image</label>
                            </th>
                            <td>
                                <select name="featured_image" class="regular-text">
                                    <?php foreach ($available_fields as $field => $label): ?>
                                        <option value="<?php echo esc_attr($field); ?>" <?php selected($mappings['featured_image'], $field); ?>>
                                            <?php echo esc_html($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description">BridalLive field to use as WooCommerce featured image.</p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label>Gallery Images</label>
                            </th>
                            <td>
                                <select name="gallery_images" class="regular-text">
                                    <?php foreach ($available_fields as $field => $label): ?>
                                        <option value="<?php echo esc_attr($field); ?>" <?php selected($mappings['gallery_images'], $field); ?>>
                                            <?php echo esc_html($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description">BridalLive field to use as WooCommerce product gallery images.</p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label>Short Description</label>
                            </th>
                            <td>
                                <select name="short_description" class="regular-text">
                                    <?php foreach ($available_fields as $field => $label): ?>
                                        <option value="<?php echo esc_attr($field); ?>" <?php selected($mappings['short_description'], $field); ?>>
                                            <?php echo esc_html($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description">BridalLive field to use as WooCommerce short description.</p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label>Full Description</label>
                            </th>
                            <td>
                                <select name="long_description" class="regular-text">
                                    <?php foreach ($available_fields as $field => $label): ?>
                                        <option value="<?php echo esc_attr($field); ?>" <?php selected($mappings['long_description'], $field); ?>>
                                            <?php echo esc_html($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description">BridalLive field to use as WooCommerce full product description.</p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label>Tags Source</label>
                            </th>
                            <td>
                                <select name="tags" class="regular-text">
                                    <?php foreach ($available_fields as $field => $label): ?>
                                        <option value="<?php echo esc_attr($field); ?>" <?php selected($mappings['tags'], $field); ?>>
                                            <?php echo esc_html($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description">BridalLive field to use as WooCommerce product tags (Department Name recommended).</p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th colspan="2">
                                <h3>Attribute Mapping</h3>
                            </th>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label>Color Attribute</label>
                            </th>
                            <td>
                                <select name="attribute_color" class="regular-text">
                                    <?php foreach ($available_fields as $field => $label): ?>
                                        <option value="<?php echo esc_attr($field); ?>" <?php selected($mappings['attribute_color'], $field); ?>>
                                            <?php echo esc_html($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description">BridalLive field to use as Color attribute in WooCommerce.</p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label>Size Attribute</label>
                            </th>
                            <td>
                                <select name="attribute_size" class="regular-text">
                                    <?php foreach ($available_fields as $field => $label): ?>
                                        <option value="<?php echo esc_attr($field); ?>" <?php selected($mappings['attribute_size'], $field); ?>>
                                            <?php echo esc_html($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description">BridalLive field to use as Size attribute in WooCommerce.</p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label>Designer Attribute</label>
                            </th>
                            <td>
                                <select name="attribute_designer" class="regular-text">
                                    <?php foreach ($available_fields as $field => $label): ?>
                                        <option value="<?php echo esc_attr($field); ?>" <?php selected($mappings['attribute_designer'], $field); ?>>
                                            <?php echo esc_html($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description">BridalLive field to use as Designer attribute in WooCommerce.</p>
                            </td>
                        </tr>
                    </tbody>
                </table>
                
                <p class="submit">
                    <input type="submit" name="save_field_mappings" class="button button-primary" value="Save Field Mappings">
                </p>
            </form>
        </div>
        <?php
    }
}
