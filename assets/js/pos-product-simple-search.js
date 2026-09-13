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
        this._prepareSearchFields(this.allProducts);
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

    // GĐ3: sau khi list local đã sẵn (splash đóng), NGẦM enrich tên/giá/thuế từ HTsoft
    // cho các mã CÓ GIAO DỊCH ở shop này. Không await → không chặn load. Lỗi/tắt đẩy → giữ local.
    this.warmFromHtsoft();

    return this.allProducts;
  },

  /**
   * GĐ3 — Nền: lấy tồn/giá/tên/thuế THẬT từ HTsoft (mã CÓ GIAO DỊCH) rồi MERGE vào RAM
   * (allProducts) để lúc tìm kiếm SỐ ĐẦU đã chuẩn gốc HTsoft (không hiện local rồi mới sửa).
   * Chạy MỖI lần load (RAM dựng lại từ local mỗi lần → phải enrich lại; tập chỉ ~485 mã, nền,
   * dùng chung 1 kết nối). Guard chống double-fire trong 1 phiên. Fallback: giữ local.
   */
  async warmFromHtsoft() {
    if (this._warming || this._warmed) return; // chống double-fire trong 1 lần mở trang
    this._warming = true;
    try {
      const fd = new FormData();
      fd.append('action', 'tgs_pos_htsoft_catalog_warm');
      fd.append('nonce', window.posTailwindConfig?.tgsNonce || '');
      const res = await fetch(
        window.posTailwindConfig?.ajaxUrl || '/wp-admin/admin-ajax.php',
        { method: 'POST', body: fd },
      );
      const data = await res.json();
      this._warmed = true;

      if (!data?.success || data.data?.source !== 'htsoft' || !data.data?.items) return;

      const items = data.data.items;
      const bySku = {};
      for (const p of this.allProducts) if (p && p.sku) bySku[String(p.sku)] = p;

      let nameChanged = 0;
      for (const sku in items) {
        const it = items[sku];
        const p = bySku[sku];
        if (!p || !it) continue;
        if (it.name && it.name !== p.name) { p.name = it.name; nameChanged++; }
        if (it.price != null) {
          p.price = Number(it.price);
          if (it.sale_unit) { p.large_unit = it.sale_unit; p.large_unit_price = Number(it.price); }
        }
        if (it.tax != null) { p.tax = Number(it.tax); p.tax_missing = false; }
        if (it.qty != null) { const q = Number(it.qty); p.stock_qty = q; p.stockQty = q; } // tồn HTsoft (số đầu đã chuẩn)
        // is_kct: server đã ghi ngược bảng global; giỏ đọc lúc chốt đơn.
      }
      // Tên đổi → dựng lại field tìm kiếm (đã bỏ dấu) cho khớp.
      if (nameChanged > 0) this._prepareSearchFields(this.allProducts);
    } catch (e) {
      // Nền — im lặng, giữ nguyên dữ liệu local.
    } finally {
      this._warming = false;
    }
  },

  /**
   * Normalize text để so sánh (giống trang đơn hàng) — GIỮ NGUYÊN DẤU.
   */
  normalizeText(text) {
    return String(text || '').toLowerCase().trim();
  },

  /**
   * Bỏ dấu tiếng Việt để gõ không dấu vẫn ra ("vnm it duong" → "VNM ít đường").
   * NFD tách nguyên âm khỏi dấu thanh/mũ rồi xoá dấu; riêng "đ" không có dạng
   * tổ hợp nên phải thay tay.
   */
  deburrText(text) {
    return this.normalizeText(text)
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '') // xoá dấu thanh/mũ (viết dạng \u để khỏi hỏng khi lưu file)
      .replace(/đ/g, 'd'); // đ → d
  },

  /**
   * Tách query thành token, chèn dấu cách ở ranh giới chữ↔số
   * ("bim1" → "bim" + "1") để gõ liền vẫn ra.
   */
  _tokenize(str) {
    return str
      .replace(/([a-zà-ỹ])(\d)/gi, '$1 $2')
      .replace(/(\d)([a-zà-ỹ])/gi, '$1 $2')
      .split(/\s+/)
      .filter(Boolean);
  },

  /**
   * Tiền xử lý 1 LẦN lúc load: dựng sẵn field đã bỏ dấu cho mỗi SP.
   *
   * Vì sao làm ở đây mà không normalize trong vòng lặp search: mỗi lần gõ 1 phím
   * là quét lại toàn bộ SP. Normalize tại chỗ = 3 × 20.000 chuỗi tạm MỖI phím gõ.
   * Dựng sẵn tốn ~70ms lúc load (lẫn trong splash) + ~3MB RAM, đổi lại search
   * nhanh hơn ~2-3 lần so với trước.
   *
   * Giữ CẢ hai bản: có dấu (_rawName…) để chấm điểm ưu tiên, bỏ dấu (_sName…)
   * để lọc. Xem chú thích chấm điểm trong search().
   */
  _prepareSearchFields(products) {
    for (const p of products) {
      p._rawName = this.normalizeText(p.name);
      p._sName = this.deburrText(p.name);
      p._sSku = this.deburrText(p.sku);
      p._sBarcode = this.deburrText(p.barcode_main);
    }
  },

  /**
   * Tìm kiếm sản phẩm — hỗ trợ nhiều từ khóa rời (vd "bim 1" ra "bimbosan 1 400g").
   *
   * Quy tắc:
   * - LỌC bằng chuỗi ĐÃ BỎ DẤU → gõ "vnm it duong" vẫn ra "VNM ít đường".
   * - Tách query thành nhiều token, MỖI token đều phải khớp (AND) ở tên/SKU/barcode.
   * - Chấm điểm để "khớp gần nhất" lên đầu: khớp cả cụm > khớp đầu chuỗi > khớp từng từ.
   * - Cộng điểm cho SP khớp ĐÚNG DẤU → gõ "bim" thì Bimbosan đứng trên "bỉm quần".
   * - Ưu tiên còn tồn (cộng điểm) — kết hợp với sort theo tồn ở lớp ngoài.
   *
   * @param {string} query - Từ khóa tìm kiếm
   * @param {number} limit - Số kết quả tối đa
   * @returns {{results: Array, total: number}}
   */
  search(query, limit = 50) {
    const qRaw = this.normalizeText(query); // giữ dấu — dùng để chấm điểm
    if (qRaw.length < 2) {
      return { results: [], total: 0 };
    }
    const q = this.deburrText(query); // bỏ dấu — dùng để lọc

    // Query BẮT ĐẦU BẰNG SỐ = mã hàng/barcode (vd "130051058M") → KHÔNG tách,
    // match nguyên cụm để không lôi nhầm SP khác.
    // Query bắt đầu bằng CHỮ = tên viết tắt (vd "bim1") → tách chữ dính số
    // ("bim1" → "bim" + "1") để gõ liền vẫn ra.
    const startsWithDigit = /^\d/.test(q);
    const tokens = startsWithDigit ? [q] : this._tokenize(q);

    // Token BẢN CÓ DẤU, song song 1-1 với tokens ở trên — chỉ để chấm điểm.
    const rawTokens = startsWithDigit ? [qRaw] : this._tokenize(qRaw);

    // MÃ HÀNG NGUYÊN CỤM: mã có thể đan xen chữ + số và BẮT ĐẦU BẰNG CHỮ
    // (vd "Q00120144Z", "KMBB251030"). Nếu chỉ dựa vào tách token thì "Q00120144Z"
    // → ["q","00120144","z"], mà token 1 ký tự chỉ được dò trong TÊN → mất hết kết quả.
    // Nên ngoài luật token, luôn thử khớp NGUYÊN cụm (bỏ khoảng trắng) vào SKU/barcode.
    const qCompact = q.replace(/\s+/g, "");

    /*
     * Gõ SỐ NGẮN (1 cụm, vd "95") vẫn phải dò được MÃ HÀNG + BARCODE.
     *
     * Luật cũ: token dưới 3 ký tự chỉ dò trong TÊN. Hậu quả thật tại quầy: gõ
     * "95" thì SP mã 170954004 bị loại, chỉ còn "Túi xe đua mã 3L090-95" khớp
     * theo tên → thành kết quả DUY NHẤT → tự nhảy vào giỏ, thu ngân không gõ
     * tiếp được ký tự nào.
     *
     * Luật cũ vẫn giữ cho query NHIỀU TỪ ("bim 1"), vì ở đó "1" là mảnh vụn,
     * dò vào SKU sẽ lôi nhầm hàng loạt.
     */
    const isSingleCodeToken = startsWithDigit && tokens.length === 1;
    const canMatchCode = qCompact.length >= 3 || isSingleCodeToken;

    const scored = [];
    for (const product of this.allProducts) {
      // Field dựng sẵn lúc load (_prepareSearchFields). Fallback tính tại chỗ
      // phòng trường hợp SP được nhét vào mảng từ nơi khác mà chưa qua tiền xử lý.
      const name = product._sName ?? this.deburrText(product.name);
      const sku = product._sSku ?? this.deburrText(product.sku);
      const barcode = product._sBarcode ?? this.deburrText(product.barcode_main);
      const rawName = product._rawName ?? this.normalizeText(product.name);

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
            (t.length >= 3 || isSingleCodeToken)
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

      // ĐIỂM THƯỞNG KHỚP ĐÚNG DẤU — bù lại tác dụng phụ của việc bỏ dấu.
      // Bỏ dấu làm hai từ khác nghĩa dính nhau: "bỉm quần" → "bim quan", nên gõ
      // "bim" lôi cả bỉm lẫn Bimbosan. So thêm với tên CÒN DẤU: "bim" nằm trong
      // "bimbosan" (được cộng) nhưng KHÔNG nằm trong "bỉm" (không được cộng),
      // nên Bimbosan luôn nổi lên trên. Người gõ có dấu cũng hưởng lợi tương tự.
      // Cộng 60 < khoảng cách giữa các bậc điểm ở trên → chỉ đảo thứ tự trong
      // cùng một bậc, không kéo khớp-rời vượt lên trên khớp-nguyên-cụm.
      if (rawTokens.every((t) => rawName.includes(t))) {
        score += 60;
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
