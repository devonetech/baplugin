# BridalLive WooCommerce Sync - Quick Start Guide

## Installation Steps

### 1. Upload Plugin

**Option A: Via WordPress Admin**
1. Go to WordPress Admin → Plugins → Add New
2. Click "Upload Plugin"
3. Choose the `bridallive-woocommerce-sync.zip` file
4. Click "Install Now"
5. Click "Activate Plugin"

**Option B: Via FTP**
1. Extract the zip file
2. Upload the `bridallive-woocommerce-sync` folder to `/wp-content/plugins/`
3. Go to WordPress Admin → Plugins
4. Find "BridalLive WooCommerce Sync" and click "Activate"

### 2. Configure API Connection

1. Navigate to **BridalLive Sync** in the WordPress admin menu
2. Enter your BridalLive credentials:
   - **API Key**: Your BridalLive API key
   - **Merchant ID**: Your BridalLive Merchant ID
3. Click **Test Connection** to verify
4. Click **Save Credentials**

### 3. Sync Your First Designer

1. After successful connection, you'll see a list of designers
2. For a designer (e.g., "Elli Wild"):
   - Check **Enable Auto-Sync**
   - Set interval to **8 days** (or your preference)
   - Click **Sync Now**
3. Wait for the sync to complete
4. Products will appear in WooCommerce → Products

### 4. Verify Sync

1. Go to **WooCommerce → Products**
2. You should see new products with:
   - Designer name in categories
   - Full product details
   - Images
   - Pricing and stock information

### 5. Monitor Schedules

1. Go to **BridalLive Sync → Sync Schedules**
2. View active sync schedules
3. See last sync and next scheduled sync times
4. Manually trigger syncs anytime

## Common Use Cases

### Scenario 1: One-Time Import
- Set up API connection
- Sync desired designers
- Leave auto-sync disabled
- Manually sync when needed

### Scenario 2: Regular Updates
- Set up API connection
- Enable auto-sync for all designers
- Set appropriate intervals (e.g., 7-14 days)
- Plugin handles updates automatically

### Scenario 3: Selective Auto-Sync
- Enable auto-sync for active designers only
- Set different intervals for different designers
- High-volume designers: sync every 3 days
- Low-volume designers: sync every 30 days

## Tips for Success

### 1. Start Small
- Test with one designer first
- Verify products appear correctly
- Check images, categories, and pricing
- Then expand to more designers

### 2. Optimize Intervals
- Don't sync too frequently (server load)
- Consider product update frequency
- Typical: 7-14 days for most stores
- High-volume: 3-5 days
- Low-volume: 30+ days

### 3. Monitor Logs
- Check **BridalLive Sync → Logs** regularly
- Address any errors promptly
- Review sync history

### 4. Performance
- For stores with many products:
  - Sync during off-peak hours
  - Consider increasing PHP memory limit
  - Monitor server resources

## Troubleshooting

### Products Not Appearing?
1. Check sync completed successfully
2. Verify WooCommerce is active
3. Check product status (should be "published")
4. Review error logs

### Images Not Loading?
1. Check server file permissions
2. Verify upload directory is writable
3. Check PHP upload limits
4. Review error logs for image URLs

### Sync Taking Too Long?
1. This is normal for initial sync
2. Subsequent syncs are faster
3. Increase PHP max_execution_time if needed
4. Contact host if issues persist

### Cron Not Running?
1. Verify WordPress cron is enabled
2. Check server cron configuration
3. Use WP-Cron Control plugin for debugging

## Support Resources

- **Plugin Documentation**: See README.md
- **Error Logs**: BridalLive Sync → Logs
- **WooCommerce Docs**: https://woocommerce.com/documentation/
- **WordPress Support**: https://wordpress.org/support/

## Next Steps

1. ✅ Install and activate plugin
2. ✅ Configure API connection
3. ✅ Sync first designer
4. ✅ Verify products in WooCommerce
5. ✅ Set up auto-sync schedules
6. ✅ Monitor and maintain

## Best Practices

### Product Management
- Create product categories before syncing
- Set up WooCommerce shipping/taxes
- Configure payment gateways
- Test checkout process

### Inventory
- Products sync stock status from BridalLive
- Set low stock notifications in WooCommerce
- Monitor inventory regularly

### Pricing
- Prices sync from BridalLive
- Can override locally if needed
- Regular price + sale price supported

### Categories
- Plugin creates designer categories automatically
- Can organize further in WooCommerce
- Parent/child category support

## Security

- Keep WordPress and WooCommerce updated
- Use strong API credentials
- Limit admin access
- Regular backups recommended
- Monitor access logs

## Getting Help

If you need assistance:
1. Check error logs first
2. Review this guide
3. Consult README.md
4. Contact BridalLive API support
5. WordPress support forums

---

**Congratulations!** You're ready to start syncing products from BridalLive to your WooCommerce store.
