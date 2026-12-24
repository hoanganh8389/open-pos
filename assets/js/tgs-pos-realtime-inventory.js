/**
 * TGS POS Realtime Inventory - Client Side
 *
 * Cache tồn kho trong localStorage + auto-refresh thông minh
 * Hỗ trợ đa tab, đa hóa đơn
 */

(function($) {
    'use strict';

    const TGS_POS_Inventory = {
        // Cấu hình
        config: {
            storageKey: 'tgs_pos_inventory_cache',
            timestampKey: 'tgs_pos_inventory_timestamp',
            cacheTTL: 30000, // 30 giây
            activeRefreshInterval: 10000, // 10 giây khi đang active
            idleRefreshInterval: 60000, // 60 giây khi idle
            idleTimeout: 120000, // 2 phút không hoạt động = idle
        },

        // State
        inventory: {},
        lastActivity: Date.now(),
        isActive: true,
        refreshTimer: null,
        isRefreshing: false,

        /**
         * Khởi tạo
         */
        init() {
            this.loadFromCache();
            this.setupActivityTracking();
            this.startAutoRefresh();
            this.setupCrossTabSync();
            console.log('[TGS POS Inventory] Initialized with', Object.keys(this.inventory).length, 'SKUs');
        },

        /**
         * Load inventory từ localStorage
         */
        loadFromCache() {
            try {
                const cached = localStorage.getItem(this.config.storageKey);
                const timestamp = parseInt(localStorage.getItem(this.config.timestampKey) || '0');
                const age = Date.now() - timestamp;

                if (cached && age < this.config.cacheTTL) {
                    this.inventory = JSON.parse(cached);
                    console.log('[TGS POS Inventory] Loaded from cache, age:', Math.round(age / 1000) + 's');
                    return true;
                }
            } catch (e) {
                console.error('[TGS POS Inventory] Cache load error:', e);
            }

            // Cache hết hạn hoặc lỗi → fetch mới
            this.fetchInventory();
            return false;
        },

        /**
         * Save inventory vào localStorage
         */
        saveToCache() {
            try {
                localStorage.setItem(this.config.storageKey, JSON.stringify(this.inventory));
                localStorage.setItem(this.config.timestampKey, Date.now().toString());
                // Broadcast để các tab khác biết
                localStorage.setItem('tgs_pos_inventory_update', Date.now().toString());
            } catch (e) {
                console.error('[TGS POS Inventory] Cache save error:', e);
            }
        },

        /**
         * Fetch inventory từ server
         */
        fetchInventory(force = false) {
            if (this.isRefreshing && !force) {
                return Promise.resolve(this.inventory);
            }

            this.isRefreshing = true;

            return $.ajax({
                url: (window.tgs_pos_inventory_config && window.tgs_pos_inventory_config.ajaxurl) || window.ajaxurl || '/wp-admin/admin-ajax.php',
                type: 'POST',
                data: {
                    action: 'tgs_pos_get_realtime_inventory',
                    nonce: (window.tgs_pos_inventory_config && window.tgs_pos_inventory_config.nonce) || '', // [2026-12-23] biến toàn cục tgs_pos_nonce không có → ReferenceError trên mọi trang quản trị tgs-pos
                },
                dataType: 'json',
            }).done((response) => {
                if (response.success && response.data.inventory) {
                    this.inventory = response.data.inventory;
                    this.saveToCache();
                    console.log('[TGS POS Inventory] Fetched', response.data.total_skus, 'SKUs');

                    // Trigger event cho các component khác
                    $(document).trigger('tgs_pos_inventory_updated', [this.inventory]);
                }
            }).fail((xhr) => {
                console.error('[TGS POS Inventory] Fetch failed:', xhr.statusText);
            }).always(() => {
                this.isRefreshing = false;
            });
        },

        /**
         * Lấy tồn kho của 1 SKU
         */
        getStock(sku) {
            const stock = this.inventory[sku] || { qty: 0, value: 0, avg_cost: 0 };
            return {
                qty: parseFloat(stock.qty || 0),
                value: parseFloat(stock.value || 0),
                avg_cost: parseFloat(stock.avg_cost || 0),
            };
        },

        /**
         * Lấy toàn bộ inventory dạng map { sku: { qty, value, avg_cost } }
         * Dùng để merge stock vào client-side product database
         */
        getInventoryMap() {
            return this.inventory || {};
        },

        /**
         * Cập nhật tồn kho của 1 SKU (optimistic update)
         */
        updateStock(sku, qtyDelta, valueDelta = 0) {
            if (!this.inventory[sku]) {
                this.inventory[sku] = { qty: 0, value: 0, avg_cost: 0 };
            }

            this.inventory[sku].qty = parseFloat(this.inventory[sku].qty || 0) + qtyDelta;
            this.inventory[sku].value = parseFloat(this.inventory[sku].value || 0) + valueDelta;

            if (this.inventory[sku].qty > 0 && this.inventory[sku].value > 0) {
                this.inventory[sku].avg_cost = this.inventory[sku].value / this.inventory[sku].qty;
            }

            this.saveToCache();

            // Trigger event
            $(document).trigger('tgs_pos_stock_changed', [sku, this.inventory[sku]]);
        },

        /**
         * Theo dõi hoạt động người dùng
         */
        setupActivityTracking() {
            const updateActivity = () => {
                this.lastActivity = Date.now();
                if (!this.isActive) {
                    this.isActive = true;
                    this.adjustRefreshInterval();
                }
            };

            // Track mouse, keyboard, scroll
            $(document).on('mousemove keydown scroll click', updateActivity);

            // Check idle status mỗi 10s
            setInterval(() => {
                const idleTime = Date.now() - this.lastActivity;
                const wasActive = this.isActive;
                this.isActive = idleTime < this.config.idleTimeout;

                if (wasActive !== this.isActive) {
                    console.log('[TGS POS Inventory] Activity state:', this.isActive ? 'ACTIVE' : 'IDLE');
                    this.adjustRefreshInterval();
                }
            }, 10000);
        },

        /**
         * Điều chỉnh tần suất refresh
         */
        adjustRefreshInterval() {
            if (this.refreshTimer) {
                clearInterval(this.refreshTimer);
            }

            const interval = this.isActive
                ? this.config.activeRefreshInterval
                : this.config.idleRefreshInterval;

            this.refreshTimer = setInterval(() => {
                this.fetchInventory();
            }, interval);

            console.log('[TGS POS Inventory] Refresh interval:', interval / 1000 + 's');
        },

        /**
         * Bắt đầu auto-refresh
         */
        startAutoRefresh() {
            this.adjustRefreshInterval();
        },

        /**
         * Đồng bộ giữa các tab
         */
        setupCrossTabSync() {
            $(window).on('storage', (e) => {
                if (e.originalEvent.key === 'tgs_pos_inventory_update') {
                    // Tab khác đã update inventory → reload từ cache
                    console.log('[TGS POS Inventory] Cross-tab sync triggered');
                    this.loadFromCache();
                    $(document).trigger('tgs_pos_inventory_updated', [this.inventory]);
                }
            });
        },

        /**
         * Force refresh ngay lập tức
         */
        forceRefresh() {
            return this.fetchInventory(true);
        },

        /**
         * Clear cache
         */
        clearCache() {
            localStorage.removeItem(this.config.storageKey);
            localStorage.removeItem(this.config.timestampKey);
            this.inventory = {};
            console.log('[TGS POS Inventory] Cache cleared');
        },
    };

    // Export global
    window.TGS_POS_Inventory = TGS_POS_Inventory;

    // Auto-init khi DOM ready
    $(document).ready(() => {
        TGS_POS_Inventory.init();
    });

})(jQuery);
