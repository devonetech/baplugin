# BridalLive WooCommerce Sync Plugin

A powerful WordPress plugin that seamlessly bridges WooCommerce with the BridalLive API, enabling automated synchronization of designers and their products.

## Features

### 🔗 API Connection
- Easy setup with API Key and Merchant ID
- Connection testing before saving credentials
- Secure storage of API credentials
- Real-time connection status indicator

### 👗 Designer Synchronization
- Fetch all designers from BridalLive
- View designer information including product counts
- One-click sync for individual designers
- Comprehensive product data import

### ⏰ Automated Scheduling
- Set custom sync intervals for each designer (e.g., every 8 days)
- Automatic background synchronization via WordPress Cron
- Manual sync override anytime
- Track last sync and next scheduled sync times

### 📊 Product Management
- Full product data synchronization:
  - Product name, description, and short description
  - SKU and pricing (regular & sale prices)
  - Stock status and quantity
  - Product images and galleries
  - Categories and tags
  - Custom attributes
  - Designer information
- Products created as WooCommerce "Simple Products"
- Automatic category creation (Designer-based hierarchies)
- Image download and attachment to products
- Duplicate prevention via BridalLive ID tracking

### 🎨 User-Friendly Interface
- Modern, intuitive admin dashboard
- Beautiful card-based layouts
- Responsive design for all devices
- Real-time status indicators
- Loading states and progress feedback
- Comprehensive error logging

### 📝 Logging & Monitoring
- Detailed error logs
- Sync history tracking
- Email notifications (optional)
- Debug mode support

## Installation

### Manual Installation

1. Download the plugin files
2. Upload the `bridallive-woocommerce-sync` folder to `/wp-content/plugins/`
3. Activate the plugin through the 'Plugins' menu in WordPress
4. Navigate to 'BridalLive Sync' in the admin menu

### Requirements

- WordPress 5.8 or higher
- WooCommerce 5.0 or higher
- PHP 7.4 or higher
- Active BridalLive API account

## Configuration

### 1. API Setup

1. Go to **BridalLive Sync** in your WordPress admin
2. Enter your BridalLive API credentials:
   - **API Key**: Your BridalLive API key
   - **Merchant ID**: Your BridalLive Merchant ID
3. Click **Test Connection** to verify credentials
4. Click **Save Credentials** to store the configuration

### 2. Sync Designers

1. After successful connection, the plugin will display available designers
2. For each designer:
   - Enable **Auto-Sync** if you want automated updates
   - Set the **Sync Interval** (in days)
   - Click **Sync Now** to import products immediately

### 3. Manage Schedules

1. Go to **BridalLive Sync → Sync Schedules**
2. View all active sync schedules
3. Monitor last sync times and next scheduled syncs
4. Manually trigger syncs or delete schedules as needed

## How It Works

### Product Synchronization Process

1. **Fetch Designers**: Retrieves all designers from BridalLive API
2. **Fetch Products**: For selected designer, fetches all products
3. **Create/Update Products**: 
   - Checks if product exists by BridalLive ID
   - Creates new WooCommerce product or updates existing
   - Downloads and attaches product images
   - Sets categories, tags, and attributes
4. **Store Metadata**: Saves BridalLive ID and sync timestamp
5. **Schedule Next Sync**: If auto-sync enabled, schedules next sync

### Automated Syncing

The plugin uses WordPress Cron to check schedules hourly:
- Identifies schedules due for sync
- Executes product synchronization
- Updates last sync time
- Calculates next sync time
- Sends email notifications (if enabled)

## File Structure

```
bridallive-woocommerce-sync/
├── bridallive-sync.php              # Main plugin file
├── includes/
│   ├── class-bridallive-api.php     # API handler
│   ├── class-bridallive-sync-manager.php  # Sync logic
│   ├── class-bridallive-admin.php   # Admin interface
│   └── class-bridallive-cron.php    # Cron scheduler
├── assets/
│   ├── css/
│   │   └── admin.css                # Admin styles
│   └── js/
│       └── admin.js                 # Admin JavaScript
└── README.md                        # Documentation
```

## Database Schema

### bridallive_sync_schedules Table

| Column | Type | Description |
|--------|------|-------------|
| id | bigint(20) | Primary key |
| designer_id | varchar(255) | BridalLive designer ID |
| designer_name | varchar(255) | Designer name |
| sync_interval | int(11) | Sync interval in days |
| last_sync | datetime | Last sync timestamp |
| next_sync | datetime | Next scheduled sync |
| auto_sync | tinyint(1) | Auto-sync enabled flag |
| status | varchar(50) | Schedule status |
| created_at | datetime | Creation timestamp |
| updated_at | datetime | Last update timestamp |

## API Integration

### BridalLive API Endpoints Used

- `GET /designers` - Fetch all designers
- `GET /designers/{id}/products` - Fetch products for designer
- `GET /products/{id}` - Fetch single product details

### API Authentication

The plugin uses Bearer token authentication:
```
Authorization: Bearer {API_KEY}
X-Merchant-ID: {MERCHANT_ID}
```

## Customization

### Modifying Sync Behavior

Edit `includes/class-bridallive-sync-manager.php` to customize:
- Product field mapping
- Category structure
- Attribute handling
- Image processing

### Changing API Base URL

Update the `$api_base_url` in `includes/class-bridallive-api.php`:
```php
private $api_base_url = 'https://your-api-url.com/v1/';
```

### Adding Custom Fields

In `sync_single_product()` method, add custom meta:
```php
update_post_meta($product_id, '_custom_field', $product_data['custom_field']);
```

## Troubleshooting

### Connection Issues

1. Verify API credentials are correct
2. Check if BridalLive API is accessible
3. Review error logs in **BridalLive Sync → Logs**
4. Enable WordPress debug mode for detailed logging

### Sync Failures

1. Check WooCommerce is active and up-to-date
2. Verify sufficient server memory (recommended 256MB+)
3. Check file upload permissions for images
4. Review sync logs for specific errors

### Cron Not Running

1. Verify WordPress Cron is enabled
2. Use WP-Cron Control plugin for debugging
3. Consider server-level cron if needed

## Debug Mode

Enable WordPress debug mode in `wp-config.php`:
```php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
```

Logs will be written to `/wp-content/debug.log`

## Security

- API credentials stored securely in WordPress options
- AJAX requests protected with nonces
- User capability checks (`manage_options`)
- Input sanitization and output escaping
- SQL prepared statements

## Performance

- Efficient database queries with indexing
- Batch processing for large product catalogs
- Image caching to prevent re-downloads
- Optimized AJAX requests
- Transient caching for API responses

## Support

For issues or questions:
1. Check the **Logs** page for error details
2. Review this documentation
3. Contact BridalLive API support
4. Submit a support ticket

## Changelog

### Version 1.0.0
- Initial release
- API connection and authentication
- Designer listing and selection
- Product synchronization
- Automated scheduling
- Admin interface
- Error logging
- Email notifications

## Credits

Developed for seamless integration between WooCommerce and BridalLive.

## License

GPL v2 or later

---

**Note**: Replace placeholder API URLs and customize according to actual BridalLive API documentation.
