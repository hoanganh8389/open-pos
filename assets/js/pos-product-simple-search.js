/**
 * POS Product Search - SIMPLE VERSION (học từ trang đơn hàng)
 *
 * Cơ chế:
 * 1. Load TẤT CẢ sản phẩm 1 lần, lưu localStorage (lần sau đọc từ máy → instant)
 * 2. Filter trong JavaScript
 * 3. Background refresh nếu cache cũ (không chặn UI)
 */
window.posProductSimpleSearch = {
  allProducts: [],
  isProductsLoaded: false,
  isLoadingProducts: false,
  _loadPromise: null,
  _refreshTimer: null,

  // Cache localStorage — cache theo blog để không lẫn cửa hàng
  get _cacheKey() {
    const blogId = window.posTailwindConfig?.blogId || 0;
    return "tgs_pos_all_products_" + blogId;
  },
  get _cacheMetaKey() {
    return this._cacheKey + "_meta";
  },
  _cacheTTL: 600000, // 10 phút

  /**
   * Load tất cả sản phẩm một lần (gọi khi init POS)
   */
  async loadAllProducts(forceRefresh = false) {
    // Nếu đang load, đợi promise cũ
    if (this.isLoadingProducts && this._loadPromise) {
      return this._loadPromise;
    }

    // Đã có sẵn trong memory
    if (!forceRefresh && this.isProductsLoaded && this.allProducts.length > 0) {
      return this.allProducts;
    }

    // Thử đọc từ localStorage trước (instant, không chờ server)
    if (!forceRefresh) {
      const cached = this._loadFromStorage();
      if (cached && cached.length > 0) {
        this.allProducts = cached;
        this.isProductsLoaded = true;
        // Nếu cache cũ → refresh nền, không chặn UI
        if (this._isCacheStale()) {
          this._scheduleImmediateRefresh();
        }
        return this.allProducts;
      }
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
        this._saveToStorage(this.allProducts);

        // Schedule background refresh mỗi 10 phút
        this._scheduleBackgroundRefresh();
      } else {
        console.error('[POS Search] Failed to load products:', data);
        if (this.allProducts.length === 0) this.allProducts = [];
      }
    } catch (error) {
      console.error('[POS Search] Error loading products:', error);
      if (this.allProducts.length === 0) this.allProducts = [];
    }

    return this.allProducts;
  },

  /**
   * Đọc products từ localStorage (kể cả cache cũ vẫn dùng tạm)
   */
  _loadFromStorage() {
    try {
      const raw = localStorage.getItem(this._cacheKey);
      if (!raw) return null;
      const products = JSON.parse(raw);
      return Array.isArray(products) ? products : null;
    } catch (e) {
      return null;
    }
  },

  /**
   * Cache còn hạn không (dưới 10 phút)?
   */
  _isCacheStale() {
    try {
      const meta = JSON.parse(localStorage.getItem(this._cacheMetaKey) || "{}");
      return Date.now() - (meta.timestamp || 0) > this._cacheTTL;
    } catch (e) {
      return true;
    }
  },

  /**
   * Lưu products vào localStorage — bản GỌN (bỏ image/category_path để không vượt
   * quota localStorage với 20k SP). Đủ field cho search + hiển thị bảng compact.
   */
  _saveToStorage(products) {
    try {
      const slim = products.map((p) => ({
        id: p.id,
        sku: p.sku,
        barcode_main: p.barcode_main,
        name: p.name,
        price: p.price,
        is_tracking: p.is_tracking,
        is_under_24m: p.is_under_24m,
        unit: p.unit,
        tax: p.tax,
        stock_qty: p.stock_qty,
        large_unit: p.large_unit,
        large_unit_price: p.large_unit_price,
        large_unit_ratio: p.large_unit_ratio,
      }));
      localStorage.setItem(this._cacheKey, JSON.stringify(slim));
      localStorage.setItem(
        this._cacheMetaKey,
        JSON.stringify({ timestamp: Date.now(), count: slim.length }),
      );
    } catch (e) {
      // Vẫn vượt quota → xoá cache cũ, thôi không cache (search vẫn chạy từ memory)
      try {
        localStorage.removeItem(this._cacheKey);
        localStorage.removeItem(this._cacheMetaKey);
      } catch (e2) {}
    }
  },

  /**
   * Refresh nền ngay (dùng khi cache cũ) — không chặn UI
   */
  _scheduleImmediateRefresh() {
    setTimeout(() => {
      this._doLoad().catch(() => {});
    }, 100);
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
  search(query, limit = 50) {
    const q = this.normalizeText(query);

    if (q.length < 2) {
      return { results: [], total: 0 };
    }

    // Filter + tính điểm (không mutate object gốc trong cache)
    const scored = [];
    for (const product of this.allProducts) {
      const name = this.normalizeText(product.name);
      const sku = this.normalizeText(product.sku);
      const barcode = this.normalizeText(product.barcode_main);

      let score = 0;
      if (sku === q || barcode === q) {
        score = 100; // exact
      } else if (sku.startsWith(q) || barcode.startsWith(q)) {
        score = 90; // prefix mã
      } else if (name.startsWith(q)) {
        score = 80; // prefix tên
      } else if (name.includes(q) || sku.includes(q) || barcode.includes(q)) {
        score = 50; // contains
      }

      if (score > 0) {
        scored.push({ product, score });
      }
    }

    // Sort theo điểm (exact/prefix trước)
    scored.sort((a, b) => b.score - a.score);

    return {
      results: scored.slice(0, limit).map((s) => s.product),
      total: scored.length,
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
