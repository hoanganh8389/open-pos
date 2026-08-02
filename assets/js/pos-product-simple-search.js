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

    // Báo cho màn hình chờ (splash) biết SP đã tải xong để đóng splash.
    try {
      document.dispatchEvent(
        new CustomEvent('pos:products-ready', {
          detail: { count: this.allProducts.length },
        }),
      );
    } catch (e) {}

    return this.allProducts;
  },

  /**
   * Normalize text để so sánh (giống trang đơn hàng)
   */
  normalizeText(text) {
    return String(text || '').toLowerCase().trim();
  },

  /**
   * Tìm kiếm sản phẩm — hỗ trợ nhiều từ khóa rời (vd "bim 1" ra "bimbosan 1 400g").
   *
   * Quy tắc:
   * - Tách query thành nhiều token, MỖI token đều phải khớp (AND) ở tên/SKU/barcode.
   * - Chấm điểm để "khớp gần nhất" lên đầu: khớp cả cụm > khớp đầu chuỗi > khớp từng từ.
   * - Ưu tiên còn tồn (cộng điểm) — kết hợp với sort theo tồn ở lớp ngoài.
   *
   * @param {string} query - Từ khóa tìm kiếm
   * @param {number} limit - Số kết quả tối đa
   * @returns {{results: Array, total: number}}
   */
  search(query, limit = 50) {
    const q = this.normalizeText(query);
    if (q.length < 2) {
      return { results: [], total: 0 };
    }

    // Query BẮT ĐẦU BẰNG SỐ = mã hàng/barcode (vd "130051058M") → KHÔNG tách,
    // match nguyên cụm để không lôi nhầm SP khác.
    // Query bắt đầu bằng CHỮ = tên viết tắt (vd "bim1") → tách chữ dính số
    // ("bim1" → "bim" + "1") để gõ liền vẫn ra.
    const startsWithDigit = /^\d/.test(q);
    const tokens = startsWithDigit
      ? [q]
      : q
          .replace(/([a-zà-ỹ])(\d)/gi, "$1 $2") // chữ + số → chèn dấu cách
          .replace(/(\d)([a-zà-ỹ])/gi, "$1 $2") // số + chữ → chèn dấu cách
          .split(/\s+/)
          .filter(Boolean);

    // MÃ HÀNG NGUYÊN CỤM: mã có thể đan xen chữ + số và BẮT ĐẦU BẰNG CHỮ
    // (vd "Q00120144Z", "KMBB251030"). Nếu chỉ dựa vào tách token thì "Q00120144Z"
    // → ["q","00120144","z"], mà token 1 ký tự chỉ được dò trong TÊN → mất hết kết quả.
    // Nên ngoài luật token, luôn thử khớp NGUYÊN cụm (bỏ khoảng trắng) vào SKU/barcode.
    const qCompact = q.replace(/\s+/g, "");
    const canMatchCode = qCompact.length >= 3;

    const scored = [];
    for (const product of this.allProducts) {
      const name = this.normalizeText(product.name);
      const sku = this.normalizeText(product.sku);
      const barcode = this.normalizeText(product.barcode_main);

      // Khớp mã nguyên cụm → nhận ngay, không cần qua luật token.
      const codeHit =
        canMatchCode && (sku.includes(qCompact) || barcode.includes(qCompact));

      // ĐIỀU KIỆN LỌC: mọi token đều phải khớp (AND).
      // - Token ngắn (1-2 ký tự) như "1", "2": chỉ match trong TÊN (tránh dính SKU
      //   chứa số → "bim 1" không lôi nhầm Bimbosan 2 vì SKU có số 1).
      // - Token dài (>=3): match cả tên/SKU/barcode.
      if (!codeHit) {
        let allMatch = true;
        for (const t of tokens) {
          const hit =
            t.length >= 3
              ? (name.includes(t) || sku.includes(t) || barcode.includes(t))
              : name.includes(t);
          if (!hit) {
            allMatch = false;
            break;
          }
        }
        if (!allMatch) continue;
      }

      // CHẤM ĐIỂM — khớp gần nhất lên đầu
      let score = 0;

      if (sku === qCompact || barcode === qCompact) {
        score = 1000; // trùng chính xác mã
      } else if (sku.startsWith(qCompact) || barcode.startsWith(qCompact)) {
        score = 900; // mã bắt đầu bằng query
      } else if (codeHit) {
        score = 880; // mã chứa query ở giữa chuỗi
      } else if (name === q) {
        score = 850; // trùng chính xác tên
      } else if (name.startsWith(q)) {
        score = 800; // tên bắt đầu bằng cả cụm query
      } else if (name.includes(q)) {
        score = 700; // tên chứa cả cụm query liền mạch
      } else {
        // Khớp rời từng token: điểm cao nếu token khớp ở ĐẦU một từ trong tên
        // (vd "bim" khớp đầu "bimbosan" tốt hơn khớp giữa chuỗi)
        const nameWords = name.split(/\s+/);
        let wordStartHits = 0;
        for (const t of tokens) {
          if (nameWords.some((w) => w.startsWith(t))) {
            wordStartHits += 1;
          }
        }
        // Càng nhiều token khớp đầu-từ càng cao; base 400 cho khớp rời
        score = 400 + wordStartHits * 30;
      }

      // Lưu ý: KHÔNG cộng điểm theo tồn ở đây — việc ưu tiên hàng còn tồn
      // do lớp ngoài sortSearchResultsForSale() xử lý (gom nhóm theo tồn,
      // giữ nguyên thứ tự khớp trong mỗi nhóm).

      scored.push({ product, score });
    }

    // Sort giảm dần theo điểm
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
