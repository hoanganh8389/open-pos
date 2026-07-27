/**
 * POS Product Search - SIMPLE VERSION (học từ trang đơn hàng)
 *
 * Cơ chế:
 * 1. Mỗi lần MỞ/RELOAD trang → tải MỚI toàn bộ SP từ server (data luôn tươi).
 * 2. Giữ trong RAM (in-memory) → search trong phiên là instant, không gọi lại server.
 * 3. KHÔNG dùng localStorage → tránh cache cũ, nhẹ RAM (máy 4GB), sửa data reload thấy ngay.
 */
window.posProductSimpleSearch = {
  allProducts: [],
  isProductsLoaded: false,
  isLoadingProducts: false,
  _loadPromise: null,

  /**
   * Load tất cả sản phẩm (gọi khi init POS). Mỗi lần reload trang là 1 lần tải mới.
   */
  async loadAllProducts(forceRefresh = false) {
    // Đang tải → đợi promise cũ (tránh gọi trùng)
    if (this.isLoadingProducts && this._loadPromise) {
      return this._loadPromise;
    }

    // Đã tải xong trong phiên này → dùng lại RAM, không gọi server nữa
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

// Dọn cache localStorage cũ (từ phiên bản trước có cache) để giải phóng dung lượng
// trên máy các chị. Giờ không dùng localStorage nữa.
try {
  const blogId = window.posTailwindConfig?.blogId || 0;
  localStorage.removeItem("tgs_pos_all_products_" + blogId);
  localStorage.removeItem("tgs_pos_all_products_" + blogId + "_meta");
} catch (e) {}
