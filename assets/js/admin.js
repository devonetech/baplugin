(function($) {
    'use strict';

    const BridalLiveAdmin = {
        
        init: function() {
            this.bindEvents();
            
            // Auto-load designers if on main page and connected
            if ($('#designers-list').length) {
                this.loadDesigners();
            }
            
            // Auto-load schedules if on schedules page
            if ($('#schedules-table').length) {
                this.loadSchedules();
            }
        },
        
        bindEvents: function() {
            // Connection form
            $('#bridallive-connection-form').on('submit', this.saveCredentials.bind(this));
            $('#test-connection').on('click', this.testConnection.bind(this));
            $('#clear-auth-cache').on('click', this.clearAuthCache.bind(this));
            
            // Designer actions
            $('#refresh-designers').on('click', this.loadDesigners.bind(this));
            $(document).on('click', '.sync-designer-btn', this.syncDesigner.bind(this));
            $(document).on('change', '.auto-sync-checkbox', this.toggleAutoSync.bind(this));
            $(document).on('click', '.disable-sync-btn', this.disableSync.bind(this));
            $(document).on('change', '.sync-interval-input', this.markChanges.bind(this));
            $('#save-sync-settings').on('click', this.saveSyncSettings.bind(this));
            
            // Schedule actions
            $('#refresh-schedules').on('click', this.loadSchedules.bind(this));
            $(document).on('click', '.delete-schedule-btn', this.deleteSchedule.bind(this));
            $(document).on('click', '.sync-now-btn', this.syncNow.bind(this));
        },
        
        testConnection: function(e) {
            e.preventDefault();
            
            const $btn = $(e.currentTarget);
            const apiKey = $('#api_key').val().trim();
            const merchantId = $('#merchant_id').val().trim();
            
            if (!apiKey || !merchantId) {
                this.showMessage('Please enter both API Key and Merchant ID', 'error');
                return;
            }
            
            $btn.prop('disabled', true).html('<span class="spinner is-active"></span> Testing...');
            
            $.ajax({
                url: bridalLiveAdmin.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'bridallive_test_connection',
                    nonce: bridalLiveAdmin.nonce,
                    api_key: apiKey,
                    merchant_id: merchantId
                },
                success: (response) => {
                    if (response.success) {
                        this.showMessage(response.data.message, 'success');
                    } else {
                        this.showMessage(response.data.message, 'error');
                    }
                },
                error: () => {
                    this.showMessage('Connection test failed. Please try again.', 'error');
                },
                complete: () => {
                    $btn.prop('disabled', false).html('<span class="dashicons dashicons-admin-links"></span> Test Connection');
                }
            });
        },
        
        saveCredentials: function(e) {
            e.preventDefault();
            
            const apiKey = $('#api_key').val().trim();
            const merchantId = $('#merchant_id').val().trim();
            
            if (!apiKey || !merchantId) {
                this.showMessage('Please enter both API Key and Retailer ID', 'error');
                return;
            }
            
            const $submitBtn = $('#bridallive-connection-form button[type="submit"]');
            $submitBtn.prop('disabled', true).html('<span class="spinner is-active"></span> Saving...');
            
            $.ajax({
                url: bridalLiveAdmin.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'bridallive_save_credentials',
                    nonce: bridalLiveAdmin.nonce,
                    api_key: apiKey,
                    merchant_id: merchantId
                },
                success: (response) => {
                    if (response.success) {
                        this.showMessage(response.data.message, 'success');
                        setTimeout(() => {
                            location.reload();
                        }, 1000);
                    } else {
                        this.showMessage(response.data.message, 'error');
                    }
                },
                error: () => {
                    this.showMessage('Failed to save credentials. Please try again.', 'error');
                },
                complete: () => {
                    $submitBtn.prop('disabled', false).html('<span class="dashicons dashicons-saved"></span> Save Credentials');
                }
            });
        },
        
        clearAuthCache: function(e) {
            e.preventDefault();
            
            if (!confirm('Clear authentication cache? This will force a new login on the next API call.')) {
                return;
            }
            
            const $btn = $(e.currentTarget);
            $btn.prop('disabled', true).html('<span class="spinner is-active"></span> Clearing...');
            
            $.ajax({
                url: bridalLiveAdmin.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'bridallive_clear_auth_cache',
                    nonce: bridalLiveAdmin.nonce
                },
                success: (response) => {
                    if (response.success) {
                        this.showMessage('Auth cache cleared. Please test connection again.', 'success');
                    } else {
                        this.showMessage(response.data.message, 'error');
                    }
                },
                error: () => {
                    this.showMessage('Failed to clear cache.', 'error');
                },
                complete: () => {
                    $btn.prop('disabled', false).html('<span class="dashicons dashicons-trash"></span> Clear Auth Cache');
                }
            });
        },
        
        loadDesigners: function() {
            const $list = $('#designers-list');
            const $loading = $('#designers-loading');
            
            $list.html('');
            $loading.show();
            
            $.ajax({
                url: bridalLiveAdmin.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'bridallive_fetch_designers',
                    nonce: bridalLiveAdmin.nonce
                },
                success: (response) => {
                    if (response.success) {
                        this.renderDesigners(response.data.designers);
                    } else {
                        $list.html(`<div class="bridallive-no-data"><span class="dashicons dashicons-warning"></span><p>${response.data.message}</p></div>`);
                    }
                },
                error: () => {
                    $list.html('<div class="bridallive-no-data"><span class="dashicons dashicons-warning"></span><p>Failed to load designers. Please try again.</p></div>');
                },
                complete: () => {
                    $loading.hide();
                }
            });
        },
        
        renderDesigners: function(designers) {
            const $list = $('#designers-list');
            
            if (!designers || designers.length === 0) {
                $list.html('<div class="bridallive-no-data"><span class="dashicons dashicons-info"></span><p>No designers found.</p></div>');
                $('#save-changes-container').hide();
                return;
            }
            
            let html = '<div class="bridallive-designers-grid">';
            
            designers.forEach(designer => {
                const productCount = designer.wc_product_count || 0;
                const lastSync = designer.last_sync || null;
                const syncEnabled = designer.auto_sync || false;
                const syncInterval = designer.sync_interval || 8;
                
                html += `
                    <div class="bridallive-designer-card" data-designer-id="${designer.id}" data-designer-name="${this.escapeHtml(designer.name)}">
                        <div class="bridallive-designer-name">${this.escapeHtml(designer.name)}</div>
                        
                        <div class="bridallive-designer-meta">
                            <div class="bridallive-designer-meta-item">
                                <span class="dashicons dashicons-products"></span>
                                <span class="product-count-display">${productCount} Products in WooCommerce</span>
                            </div>
                            ${lastSync ? `
                                <div class="bridallive-designer-meta-item">
                                    <span class="dashicons dashicons-update"></span>
                                    <span>Last sync: ${lastSync}</span>
                                </div>
                            ` : ''}
                        </div>
                        
                        <div class="bridallive-sync-options">
                            <div class="bridallive-sync-option">
                                <label>
                                    <input type="checkbox" class="auto-sync-checkbox" ${syncEnabled ? 'checked' : ''}>
                                    Enable Auto-Sync
                                </label>
                            </div>
                            
                            <div class="bridallive-interval-group" style="display: ${syncEnabled ? 'flex' : 'none'};">
                                <label>Sync every</label>
                                <input type="number" class="sync-interval-input" min="1" max="365" value="${syncInterval}">
                                <span>days</span>
                            </div>
                        </div>
                        
                        <div class="bridallive-designer-actions">
                            <button type="button" class="button button-primary sync-designer-btn">
                                <span class="dashicons dashicons-update"></span>
                                Sync Now
                            </button>
                            ${syncEnabled ? `
                                <button type="button" class="button button-link-delete disable-sync-btn">
                                    <span class="dashicons dashicons-dismiss"></span>
                                    Disable Sync
                                </button>
                            ` : ''}
                        </div>
                    </div>
                `;
            });
            
            html += '</div>';
            $list.html(html);
            
            // Show save changes button
            $('#save-changes-container').show();
        },
        
        toggleAutoSync: function(e) {
            const $checkbox = $(e.currentTarget);
            const $card = $checkbox.closest('.bridallive-designer-card');
            const $intervalGroup = $card.find('.bridallive-interval-group');
            const $disableBtn = $card.find('.disable-sync-btn');
            
            if ($checkbox.is(':checked')) {
                $intervalGroup.slideDown(200);
                // Show disable button if not already there
                if ($disableBtn.length === 0) {
                    $card.find('.bridallive-designer-actions').append(`
                        <button type="button" class="button button-link-delete disable-sync-btn">
                            <span class="dashicons dashicons-dismiss"></span>
                            Disable Sync
                        </button>
                    `);
                }
            } else {
                $intervalGroup.slideUp(200);
                $disableBtn.remove();
            }
            
            this.markChanges();
        },
        
        markChanges: function() {
            $('#save-changes-container').css('background', '#fffbcc');
        },
        
        saveSyncSettings: function() {
            const $btn = $('#save-sync-settings');
            $btn.prop('disabled', true).html('<span class="spinner is-active"></span> Saving...');
            
            // Collect all designer settings
            const settings = [];
            $('.bridallive-designer-card').each(function() {
                const $card = $(this);
                settings.push({
                    designer_id: $card.data('designer-id'),
                    designer_name: $card.data('designer-name'),
                    auto_sync: $card.find('.auto-sync-checkbox').is(':checked'),
                    sync_interval: parseInt($card.find('.sync-interval-input').val()) || 8
                });
            });
            
            $.ajax({
                url: bridalLiveAdmin.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'bridallive_save_sync_settings',
                    nonce: bridalLiveAdmin.nonce,
                    settings: JSON.stringify(settings)
                },
                success: (response) => {
                    if (response.success) {
                        this.showMessage('Sync settings saved successfully', 'success');
                        $('#save-changes-container').css('background', '#f9f9f9');
                        // Reload designers to show updated buttons
                        this.loadDesigners();
                    } else {
                        this.showMessage(response.data.message, 'error');
                    }
                },
                error: () => {
                    this.showMessage('Failed to save settings', 'error');
                },
                complete: () => {
                    $btn.prop('disabled', false).html('<span class="dashicons dashicons-yes"></span> Save Changes');
                }
            });
        },
        
        disableSync: function(e) {
            e.preventDefault();
            const $btn = $(e.currentTarget);
            const $card = $btn.closest('.bridallive-designer-card');
            const designerId = $card.data('designer-id');
            const designerName = $card.data('designer-name');
            
            if (!confirm(`Disable auto-sync for ${designerName}?`)) {
                return;
            }
            
            $btn.prop('disabled', true).html('<span class="spinner is-active"></span> Disabling...');
            
            $.ajax({
                url: bridalLiveAdmin.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'bridallive_disable_sync',
                    nonce: bridalLiveAdmin.nonce,
                    designer_id: designerId
                },
                success: (response) => {
                    if (response.success) {
                        this.showMessage(`Auto-sync disabled for ${designerName}`, 'success');
                        // Uncheck the checkbox and hide interval
                        $card.find('.auto-sync-checkbox').prop('checked', false);
                        $card.find('.bridallive-interval-group').slideUp(200);
                        $btn.remove(); // Remove disable button
                    } else {
                        this.showMessage(response.data.message, 'error');
                    }
                },
                error: () => {
                    this.showMessage('Failed to disable sync', 'error');
                },
                complete: () => {
                    $btn.prop('disabled', false).html('<span class="dashicons dashicons-dismiss"></span> Disable Sync');
                }
            });
        },
        
        updateProductCount: function(designerId, count) {
            const $card = $(`.bridallive-designer-card[data-designer-id="${designerId}"]`);
            $card.find('.product-count-display').text(`${count} Products in WooCommerce`);
        },
        
        syncDesigner: function(e) {
            e.preventDefault();
            
            const $btn = $(e.currentTarget);
            const $card = $btn.closest('.bridallive-designer-card');
            const designerId = $card.data('designer-id');
            const designerName = $card.data('designer-name');
            const autoSync = $card.find('.auto-sync-checkbox').is(':checked');
            const syncInterval = parseInt($card.find('.sync-interval-input').val()) || 8;
            
            $btn.prop('disabled', true).html('<span class="spinner is-active"></span> Syncing...');
            
            $.ajax({
                url: bridalLiveAdmin.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'bridallive_sync_designer',
                    nonce: bridalLiveAdmin.nonce,
                    designer_id: designerId,
                    designer_name: designerName,
                    auto_sync: autoSync ? 1 : 0,
                    sync_interval: syncInterval
                },
                success: (response) => {
                    if (response.success) {
                        const synced = response.data.synced || 0;
                        const skipped = response.data.skipped || 0;
                        let message = `Successfully synced ${synced} products`;
                        if (skipped > 0) {
                            message += ` (${skipped} skipped - no inventory or inactive)`;
                        }
                        this.showMessage(message, 'success');
                        
                        // Update product count
                        if (response.data.product_count !== undefined) {
                            this.updateProductCount(designerId, response.data.product_count);
                        }
                        
                        // Update last sync time
                        const now = new Date().toLocaleString();
                        const $meta = $card.find('.bridallive-designer-meta');
                        $meta.find('.bridallive-designer-meta-item:last-child').remove();
                        $meta.append(`
                            <div class="bridallive-designer-meta-item">
                                <span class="dashicons dashicons-update"></span>
                                <span>Last sync: ${now}</span>
                            </div>
                        `);
                    } else {
                        this.showMessage(response.data.message, 'error');
                    }
                },
                error: () => {
                    this.showMessage('Sync failed. Please try again.', 'error');
                },
                complete: () => {
                    $btn.prop('disabled', false).html('<span class="dashicons dashicons-update"></span> Sync Now');
                }
            });
        },
        
        loadSchedules: function() {
            const $table = $('#schedules-table');
            const $loading = $('#schedules-loading');
            
            $table.html('');
            $loading.show();
            
            $.ajax({
                url: bridalLiveAdmin.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'bridallive_get_sync_schedules',
                    nonce: bridalLiveAdmin.nonce
                },
                success: (response) => {
                    if (response.success) {
                        this.renderSchedules(response.data.schedules);
                    } else {
                        $table.html(`<div class="bridallive-no-data"><span class="dashicons dashicons-warning"></span><p>${response.data.message}</p></div>`);
                    }
                },
                error: () => {
                    $table.html('<div class="bridallive-no-data"><span class="dashicons dashicons-warning"></span><p>Failed to load schedules.</p></div>');
                },
                complete: () => {
                    $loading.hide();
                }
            });
        },
        
        renderSchedules: function(schedules) {
            const $table = $('#schedules-table');
            
            if (!schedules || schedules.length === 0) {
                $table.html('<div class="bridallive-no-data"><span class="dashicons dashicons-info"></span><p>No active sync schedules.</p></div>');
                return;
            }
            
            let html = `
                <table class="bridallive-schedules-table wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th>Designer</th>
                            <th>Interval</th>
                            <th>Last Sync</th>
                            <th>Next Sync</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
            `;
            
            schedules.forEach(schedule => {
                html += `
                    <tr>
                        <td><strong>${this.escapeHtml(schedule.designer_name)}</strong></td>
                        <td>${schedule.sync_interval} days</td>
                        <td>${schedule.last_sync || 'Never'}</td>
                        <td>${schedule.next_sync || 'N/A'}</td>
                        <td>
                            <span class="bridallive-schedule-status ${schedule.status}">
                                ${schedule.auto_sync == 1 ? 'Active' : 'Manual Only'}
                            </span>
                        </td>
                        <td>
                            <div class="bridallive-schedule-actions">
                                <button type="button" class="button button-small sync-now-btn" data-designer-id="${schedule.designer_id}" data-designer-name="${this.escapeHtml(schedule.designer_name)}">
                                    Sync Now
                                </button>
                                <button type="button" class="button button-small button-link-delete delete-schedule-btn" data-designer-id="${schedule.designer_id}">
                                    Delete
                                </button>
                            </div>
                        </td>
                    </tr>
                `;
            });
            
            html += '</tbody></table>';
            $table.html(html);
        },
        
        deleteSchedule: function(e) {
            e.preventDefault();
            
            if (!confirm(bridalLiveAdmin.strings.confirmDelete)) {
                return;
            }
            
            const $btn = $(e.currentTarget);
            const designerId = $btn.data('designer-id');
            
            $btn.prop('disabled', true).text('Deleting...');
            
            $.ajax({
                url: bridalLiveAdmin.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'bridallive_delete_schedule',
                    nonce: bridalLiveAdmin.nonce,
                    designer_id: designerId
                },
                success: (response) => {
                    if (response.success) {
                        this.showMessage(response.data.message, 'success');
                        this.loadSchedules();
                    } else {
                        this.showMessage(response.data.message, 'error');
                        $btn.prop('disabled', false).text('Delete');
                    }
                },
                error: () => {
                    this.showMessage('Failed to delete schedule.', 'error');
                    $btn.prop('disabled', false).text('Delete');
                }
            });
        },
        
        syncNow: function(e) {
            e.preventDefault();
            
            const $btn = $(e.currentTarget);
            const designerId = $btn.data('designer-id');
            const designerName = $btn.data('designer-name');
            
            $btn.prop('disabled', true).html('<span class="spinner is-active"></span>');
            
            $.ajax({
                url: bridalLiveAdmin.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'bridallive_sync_designer',
                    nonce: bridalLiveAdmin.nonce,
                    designer_id: designerId,
                    designer_name: designerName,
                    auto_sync: 1,
                    sync_interval: 8
                },
                success: (response) => {
                    if (response.success) {
                        this.showMessage(response.data.message, 'success');
                        this.loadSchedules();
                    } else {
                        this.showMessage(response.data.message, 'error');
                    }
                },
                error: () => {
                    this.showMessage('Sync failed.', 'error');
                },
                complete: () => {
                    $btn.prop('disabled', false).text('Sync Now');
                }
            });
        },
        
        showMessage: function(message, type = 'info') {
            const $messageDiv = $('#connection-message');
            
            $messageDiv
                .removeClass('success error warning info')
                .addClass(type)
                .html(message)
                .slideDown(200);
            
            setTimeout(() => {
                $messageDiv.slideUp(200);
            }, 5000);
        },
        
        escapeHtml: function(text) {
            const map = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            };
            return text.replace(/[&<>"']/g, m => map[m]);
        }
    };

    // Initialize on document ready
    $(document).ready(function() {
        BridalLiveAdmin.init();
    });

})(jQuery);
