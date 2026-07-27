/**
 * POS Product Search - SIMPLE VERSION (học từ trang đơn hàng)
 *
 * Cơ chế đơn giản:
 * 1. Load TẤT CẢ sản phẩm một lần khi mở POS
 * 2. Filter trong JavaScript (instant!)
 * 3. Render ngay (no AJAX, no cache phức tạp)
 * 4. Background refresh mỗi 10 phút để update tên/giá sản phẩm
 */
window.posProductSimpleSearch = {
  allProducts: [],
  isProductsLoaded: false,
  isLoadingProducts: false,
  _loadPromise: null,
  _refreshTimer: null,

  /**
   * Load tất cả sản phẩm một lần (gọi khi init POS)
   */
  async loadAllProducts(forceRefresh = false) {
    // Nếu đang load, đợi promise cũ
    if (this.isLoadingProducts && this._loadPromise) {
      return this._loadPromise;
    }

    // Nếu đã load xong và không force refresh
    if (!forceRefresh && this.isProductsLoaded && this.allProducts.length > 0) {
      return this.allProducts;
    }

    this.isLoadingProducts = true;
    this._loadPromise = this._doLoad();

    try {
      const products = await this._loadPromise;
      return products;
    } finally {
      this.isLoadingProducts = false;
      this._loadPromise = null;
    }
  },

  async _doLoad() {
    try {
      const formData = new FormData();
      formData.append('action', 'tgs_pos_get_all_products');
      formData.append('nonce', window.posTailwindConfig?.tgsNonce || '');

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || '/wp-admin/admin-ajax.php',
        {
          method: 'POST',
          body: formData,
        }
      );

      const data = await response.json();

      if (data.success && Array.isArray(data.data?.products)) {
        this.allProducts = data.data.products;
        this.isProductsLoaded = true;

        // Schedule background refresh mỗi 10 phút
        this._scheduleBackgroundRefresh();
      } else {
        console.error('[POS Search] Failed to load products:', data);
        this.allProducts = [];
      }
    } catch (error) {
      console.error('[POS Search] Error loading products:', error);
      this.allProducts = [];
    }

    return this.allProducts;
  },

  /**
   * Refresh products in background (silent, không block UI)
   */
  _scheduleBackgroundRefresh() {
    if (this._refreshTimer) {
      clearTimeout(this._refreshTimer);
    }

    // Refresh mỗi 10 phút (600000ms)
    this._refreshTimer = setTimeout(() => {
      if (document.visibilityState === 'visible') {
        this.loadAllProducts(true).catch((err) => {
          console.warn('[POS Search] Background refresh failed:', err);
        });
      }
    }, 600000); // 10 phút
  },

  /**
   * Normalize text để so sánh (giống trang đơn hàng)
   */
  normalizeText(text) {
    return String(text || '').toLowerCase().trim();
  },

  /**
   * Tìm kiếm sản phẩm - ĐƠN GIẢN, NHANH!
   * @param {string} query - Từ khóa tìm kiếm
   * @param {number} limit - Số kết quả tối đa (mặc định 10)
   * @returns {Array} Danh sách sản phẩm tìm được
   */
  search(query, limit = 10) {
    const q = this.normalizeText(query);

    if (q.length < 2) {
      return [];
    }

    // Filter đơn giản - INSTANT!
    const filtered = this.allProducts.filter((product) => {
      const name = this.normalizeText(product.name);
      const sku = this.normalizeText(product.sku);
      const barcode = this.normalizeText(product.barcode_main);

      // Exact match có priority cao nhất
      if (sku === q || barcode === q) {
        product._matchScore = 100;
        return true;
      }

      // Prefix match
      if (sku.startsWith(q) || barcode.startsWith(q)) {
        product._matchScore = 90;
        return true;
      }

      if (name.startsWith(q)) {
        product._matchScore = 80;
        return true;
      }

      // Contains match
      if (name.includes(q) || sku.includes(q) || barcode.includes(q)) {
        product._matchScore = 50;
        return true;
      }

      return false;
    });

    // Sort by score (exact/prefix matches trước)
    filtered.sort((a, b) => (b._matchScore || 0) - (a._matchScore || 0));

    // Trả về object với results và total count
    return {
      results: filtered.slice(0, limit),
      total: filtered.length,
    };
  },

  /**
   * Get số lượng sản phẩm đã load
   */
  getCount() {
    return this.allProducts.length;
  },

  /**
   * Check xem đã load xong chưa
   */
  isReady() {
    return this.isProductsLoaded && this.allProducts.length > 0;
  },

  /**
   * Cập nhật tồn kho theo id (dùng bởi stock polling định kỳ 30s — tồn thật từ DB)
   * @param {Object} stockMap - { productId: stock_qty }
   */
  syncStockById(stockMap) {
    if (!stockMap || !this.allProducts) return;

    for (const p of this.allProducts) {
      const id = p.id || p.tgs_product_id;
      if (id != null && id in stockMap) {
        p.stock_qty = stockMap[id];
      }
    }
  },
};
