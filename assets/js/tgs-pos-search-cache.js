/**
 * TGS POS - Client-Side Product Database
 *
 * Load ALL products into localStorage at POS init, search entirely client-side.
 * No more AJAX calls for product search — instant results at 0ms!
 *
 * Features:
 * - Bulk load all products on POS init
 * - 10-minute cache TTL (products rarely change)
 * - Instant search by SKU, barcode, name (exact → prefix → contains)
 * - Merge realtime inventory stock
 * - Silent background refresh
 * - Cross-tab sync
 */

(function() {
    'use strict';

    const CACHE_KEY = 'tgs_pos_product_db';
    const CACHE_META_KEY = 'tgs_pos_product_db_meta';
    const CACHE_TTL = 600000; // 10 phút
    const AJAX_TIMEOUT = 30000; // 30 giây timeout cho bulk load

    window.TGS_POS_ProductDB = {
        _products: null,      // In-memory cache (fastest)
        _loading: false,
        _loadPromise: null,
        _refreshTimer: null,

        /**
         * Load all products into cache
         * 1. Check in-memory cache first
         * 2. Check localStorage
         * 3. Fetch from server
         */
        async loadAllProducts(forceRefresh = false) {
            // Nếu đang load, trả về promise cũ
            if (this._loading && this._loadPromise) {
                return this._loadPromise;
            }

            // Nếu có in-memory cache và không force refresh
            if (!forceRefresh && this._products) {
                return this._products;
            }

            this._loading = true;
            this._loadPromise = this._doLoad(forceRefresh);

            try {
                const products = await this._loadPromise;
                return products;
            } finally {
                this._loading = false;
                this._loadPromise = null;
            }
        },

        async _doLoad(forceRefresh) {
            // 1. Embedded products from PHP (siêu nhanh - không cần AJAX)
            if (!forceRefresh && window.__tgs_pos_embedded_products) {
                const embedded = window.__tgs_pos_embedded_products;
                if (Array.isArray(embedded) && embedded.length > 0) {
                    this._products = embedded;
                    this._saveToStorage(embedded);
                    // Xóa embedded data để giải phóng memory
                    window.__tgs_pos_embedded_products = null;
                    return embedded;
                }
            }

            // 2. Try localStorage first (unless forced refresh)
            if (!forceRefresh) {
                const cached = this._loadFromStorage();
                if (cached) {
                    this._products = cached;
                    // Start silent background refresh
                    this._scheduleBackgroundRefresh();
                    return cached;
                }
            }

            // 3. Fetch from server (fallback)
            try {
                const products = await this._fetchFromServer();
                this._products = products;
                this._saveToStorage(products);
                this._scheduleBackgroundRefresh();
                return products;
            } catch (error) {
                console.error('TGS_POS_ProductDB: Failed to load products', error);

                // 4. Fallback to localStorage even if expired
                const stale = this._loadFromStorage(true);
                if (stale) {
                    this._products = stale;
                    return stale;
                }
                return [];
            }
        },

        _fetchFromServer() {
            return new Promise((resolve, reject) => {
                const formData = new FormData();
                formData.append('action', 'tgs_pos_get_all_products');
                formData.append('nonce', window.posTailwindConfig?.tgsNonce || window.posTailwindConfig?.nonce || '');

                const controller = new AbortController();
                const timer = setTimeout(() => controller.abort(), AJAX_TIMEOUT);

                fetch(window.posTailwindConfig?.ajaxUrl || '/wp-admin/admin-ajax.php', {
                    method: 'POST',
                    body: formData,
                    signal: controller.signal,
                })
                .then(res => res.json())
                .then(data => {
                    clearTimeout(timer);
                    if (data.success && Array.isArray(data.data?.products)) {
                        resolve(data.data.products);
                    } else {
                        reject(new Error('Invalid response'));
                    }
                })
                .catch(err => {
                    clearTimeout(timer);
                    reject(err);
                });
            });
        },

        _loadFromStorage(ignoreTTL = false) {
            try {
                const raw = localStorage.getItem(CACHE_KEY);
                if (!raw) return null;

                const metaRaw = localStorage.getItem(CACHE_META_KEY);
                if (!metaRaw) return null;

                const meta = JSON.parse(metaRaw);

                // Check TTL (trừ khi ignoreTTL)
                if (!ignoreTTL) {
                    const age = Date.now() - (meta.timestamp || 0);
                    if (age > CACHE_TTL) return null;
                }

                const products = JSON.parse(raw);
                if (!Array.isArray(products)) return null;

                return products;
            } catch (e) {
                return null;
            }
        },

        _saveToStorage(products) {
            try {
                localStorage.setItem(CACHE_KEY, JSON.stringify(products));
                localStorage.setItem(CACHE_META_KEY, JSON.stringify({
                    timestamp: Date.now(),
                    version: 1,
                    count: products.length,
                }));
            } catch (e) {
                console.warn('TGS_POS_ProductDB: localStorage full, clearing and retrying...', e);
                // Nếu localStorage đầy, clear cache cũ và thử lại
                try {
                    localStorage.removeItem(CACHE_KEY);
                    localStorage.removeItem(CACHE_META_KEY);
                    localStorage.setItem(CACHE_KEY, JSON.stringify(products));
                    localStorage.setItem(CACHE_META_KEY, JSON.stringify({
                        timestamp: Date.now(),
                        count: products.length,
                    }));
                } catch (e2) {
                    console.error('TGS_POS_ProductDB: Cannot save to localStorage', e2);
                }
            }
        },

        _scheduleBackgroundRefresh() {
            if (this._refreshTimer) {
                clearTimeout(this._refreshTimer);
            }
            // Refresh mỗi 10 phút (chỉ khi POS đang mở)
            this._refreshTimer = setTimeout(() => {
                if (document.visibilityState === 'visible') {
                    this._doLoad(true).catch(() => {});
                }
            }, CACHE_TTL);
        },

        /**
         * Search products from local cache
         * Priority: exact SKU → exact barcode → prefix SKU → prefix barcode → name contains
         */
        search(query, limit = 20) {
            const q = String(query || '').trim().toLowerCase();
            if (!q || q.length < 2) return [];

            // Đảm bảo _products được load (ưu tiên embedded products)
            if (!this._products) {
                this._products = this._loadFromStorage();
            }
            if (!this._products && window.__tgs_pos_embedded_products) {
                this._products = window.__tgs_pos_embedded_products;
                window.__tgs_pos_embedded_products = null;
                this._saveToStorage(this._products);
            }

            const products = this._products;
            if (!products || !Array.isArray(products)) return [];

            const results = [];
            const groups = { exact_sku: [], exact_barcode: [], prefix_sku: [], prefix_barcode: [], name_exact: [], name_contains: [], name_partial: [], barcode_contains: [], sku_contains: [] };

            for (const p of products) {
                const sku = String(p.sku || '').toLowerCase();
                const barcode = String(p.barcode_main || '').toLowerCase();
                const name = String(p.name || '').toLowerCase();
                let score = 0;
                let group = null;

                // Exact match SKU (highest priority)
                if (sku === q) {
                    group = 'exact_sku';
                    score = 100;
                }
                // Exact match barcode
                else if (barcode === q) {
                    group = 'exact_barcode';
                    score = 90;
                }
                // SKU starts with query
                else if (sku.startsWith(q)) {
                    group = 'prefix_sku';
                    score = sku === q ? 100 : 70;
                }
                // Barcode starts with query
                else if (barcode.startsWith(q)) {
                    group = 'prefix_barcode';
                    score = 60;
                }
                // Name starts with query
                else if (name.startsWith(q)) {
                    group = 'name_exact';
                    score = 50;
                }
                // Name contains the whole phrase
                else if (name.includes(q)) {
                    group = 'name_contains';
                    score = 40;
                }
                // Split query into tokens, check if all tokens match
                else {
                    const tokens = q.split(/\s+/).filter(t => t.length > 0);
                    if (tokens.length > 1) {
                        const allMatch = tokens.every(t => name.includes(t));
                        if (allMatch) {
                            group = 'name_partial';
                            score = 30;
                        }
                    }
                    // SKU contains query
                    if (!group && sku.includes(q)) {
                        group = 'sku_contains';
                        score = 25;
                    }
                    // Barcode contains query
                    if (!group && barcode.includes(q)) {
                        group = 'barcode_contains';
                        score = 20;
                    }
                }

                if (group && score > 0) {
                    groups[group].push({
                        ...p,
                        id: p.id || p.tgs_product_id,
                        stock_qty: p.stock_qty || 0,
                        stockQty: p.stock_qty || 0,
                        barcodeMain: p.barcode_main || p.barcodeMain || '',
                        priceBeforeTax: p.price_before_tax || p.price || 0,
                        isTracking: p.is_tracking,
                        isUnder24m: p.is_under_24m,
                    });
                }
            }

            // Merge groups in priority order
            const groupOrder = ['exact_sku', 'exact_barcode', 'prefix_sku', 'prefix_barcode', 'name_exact', 'name_contains', 'name_partial', 'sku_contains', 'barcode_contains'];
            for (const g of groupOrder) {
                for (const p of groups[g]) {
                    results.push(p);
                    if (results.length >= limit) break;
                }
                if (results.length >= limit) break;
            }

            return results.slice(0, limit);
        },

        /**
         * Get exact match of a product by SKU or barcode
         */
        getExactMatch(query) {
            const q = String(query || '').trim().toLowerCase();
            if (!q) return null;

            const products = this._products || this._loadFromStorage();
            if (!products) return null;

            for (const p of products) {
                const sku = String(p.sku || '').toLowerCase();
                const barcode = String(p.barcode_main || '').toLowerCase();
                if (sku === q || barcode === q) {
                    return {
                        ...p,
                        id: p.id || p.tgs_product_id,
                        barcodeMain: p.barcode_main || p.barcodeMain || '',
                        stock_qty: p.stock_qty || 0,
                    };
                }
            }
            return null;
        },

        /**
         * Get all cached products count
         */
        getCount() {
            const products = this._products || this._loadFromStorage();
            return Array.isArray(products) ? products.length : 0;
        },

        /**
         * Check if products are loaded
         */
        isReady() {
            if (this._products) return true;
            if (this._loadFromStorage()) return true;
            // Kiểm tra embedded products — có sẵn đồng bộ ngay khi trang load
            if (window.__tgs_pos_embedded_products && Array.isArray(window.__tgs_pos_embedded_products) && window.__tgs_pos_embedded_products.length > 0) {
                return true;
            }
            return false;
        },

        /**
         * Force refresh (clear cache and reload)
         */
        async forceRefresh() {
            this._products = null;
            this._clearStorage();
            return this.loadAllProducts(true);
        },

        /**
         * Merge stock from TGS_POS_Inventory into cached products
         */
        mergeStock(inventoryMap) {
            if (!inventoryMap || !this._products) return;

            for (const p of this._products) {
                const stock = inventoryMap[p.sku];
                if (stock) {
                    p.stock_qty = stock.qty || 0;
                } else {
                    p.stock_qty = 0;
                }
            }
        },

        /**
         * Clear localStorage cache
         */
        _clearStorage() {
            try {
                localStorage.removeItem(CACHE_KEY);
                localStorage.removeItem(CACHE_META_KEY);
            } catch (e) {}
        },

        /**
         * Clear all caches
         */
        clearCache() {
            this._products = null;
            this._clearStorage();
        }
    };

    // Listen for storage events from other tabs
    window.addEventListener('storage', function(e) {
        if (e.key === CACHE_META_KEY || e.key === CACHE_KEY) {
            // Another tab updated the cache, reload
            const fresh = window.TGS_POS_ProductDB._loadFromStorage();
            if (fresh) {
                window.TGS_POS_ProductDB._products = fresh;
            }
        }
    });

    // Auto-clear refresh timer on page unload
    window.addEventListener('beforeunload', function() {
        if (window.TGS_POS_ProductDB._refreshTimer) {
            clearTimeout(window.TGS_POS_ProductDB._refreshTimer);
        }
    });

})();
