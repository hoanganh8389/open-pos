/**
 * POS Gift Approval Module — "Quà tặng ngoài chờ kế toán duyệt".
 *
 * Cho nhân viên thêm một dòng quà tặng KHÔNG nằm trong khuyến mãi tự động
 * vào ĐÚNG tab hoá đơn đang mở, gửi ảnh chụp giỏ hàng (KHÔNG lưu DB) làm một
 * dòng nhật ký (plugin tgs_audit_log) + bắn Zalo cho kế toán, rồi khoá cứng
 * tab đó cho tới khi kế toán bấm Duyệt.
 *
 * Trạng thái theo TỪNG TAB, nằm trong tab.meta.giftApproval (tab.meta được
 * pos-persistence.js lưu/khôi phục NGUYÊN KHỐI — field mới trong meta tự
 * sống qua reload, KHÔNG cần sửa gì thêm ở đó):
 *   'composing' — đã thêm ≥1 dòng quà, CHƯA gửi. Giỏ vẫn sửa tự do.
 *   'pending'   — đã "Chốt gửi kế toán duyệt". Giỏ khoá cứng, chờ duyệt.
 *   'approved'  — kế toán đã duyệt. Giỏ VẪN khoá (duyệt đúng bản đã khoá).
 *   'rejected'  — kế toán từ chối. Đóng tab, lên lại đơn khác.
 *
 * Cổng an toàn thật sự nằm ở giftApprovalCheckoutGate(), gọi từ đầu
 * submitOrder() (pos-order.js) — TRƯỚC khi gọi AJAX tạo đơn. Việc khoá nút
 * bấm ở template chỉ là lớp UI, không phải chốt chặn.
 *
 * @package tgs_pos
 */
window.posGiftApprovalMethods = {
  // ===== STATE (spread vào root Alpine cùng các mixin khác) =====
  showGiftApprovalModal: false,
  giftApprovalSearch: "",
  giftApprovalResults: [],
  showGiftApprovalConfirm: false,
  giftApprovalAccountantName: "",
  giftApprovalSubmitting: false,

  // ===== Trạng thái tab =====

  ensureGiftApprovalMeta(tab) {
    tab = tab || (typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null);
    if (!tab) return null;
    if (!tab.meta) tab.meta = {};
    if (!tab.meta.giftApproval) {
      tab.meta.giftApproval = { status: "none" };
    }
    return tab.meta.giftApproval;
  },

  isGiftApprovalLocked(tab) {
    tab = tab || (typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null);
    const st = tab && tab.meta && tab.meta.giftApproval ? tab.meta.giftApproval.status : "";
    return st === "pending" || st === "approved" || st === "rejected";
  },

  hasPendingGiftLines(tab) {
    tab = tab || (typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null);
    return !!(
      tab &&
      Array.isArray(tab.cart) &&
      tab.cart.some((item) => !!item.tgsPosGiftPending)
    );
  },

  /**
   * Đồng bộ trạng thái soạn quà với giỏ hiện tại.
   *
   * Khi thu ngân xóa dòng quà trước lúc gửi duyệt, dòng pending biến mất
   * nhưng meta của tab trước đây vẫn còn "composing". Meta đó được lưu vào
   * localStorage nên có thể làm cổng thanh toán chặn cả những giỏ đã sạch.
   */
  syncGiftApprovalState(tab) {
    tab = tab || (typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null);
    const g = tab && tab.meta && tab.meta.giftApproval;
    if (!g || g.status !== "composing" || this.hasPendingGiftLines(tab)) {
      return g || null;
    }

    g.status = "none";
    if (typeof this.queueCartStateSave === "function") {
      this.queueCartStateSave();
    }
    return g;
  },

  canFinalizeGiftApproval() {
    const tab = typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null;
    return this.hasPendingGiftLines(tab) && !this.isGiftApprovalLocked(tab);
  },

  giftApprovalBannerText() {
    const tab = typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null;
    const g = tab && tab.meta && tab.meta.giftApproval;
    if (!g || !g.status || g.status === "none") return "";
    if (g.status === "composing") {
      return 'Có quà tặng ngoài chưa gửi log — bấm "Chốt gửi log kế toán" trước khi Thanh toán.';
    }
    if (g.status === "pending") {
      return "Đang chờ kế toán duyệt quà tặng ngoài — chưa Thanh toán được.";
    }
    if (g.status === "rejected") {
      return "Kế toán đã từ chối quà tặng này — đóng hoá đơn này và lên lại đơn khác.";
    }
    if (g.status === "approved") {
      return g.auto
        ? "Đã ghi log kế toán và tự động duyệt — quà tặng ngoài có thể Thanh toán ngay."
        : "Đã được kế toán duyệt — có thể Thanh toán.";
    }
    return "";
  },

  giftApprovalBannerClass() {
    const tab = typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null;
    const st = tab && tab.meta && tab.meta.giftApproval ? tab.meta.giftApproval.status : "";
    if (st === "approved") return "is-approved";
    if (st === "rejected") return "is-rejected";
    if (st === "pending") return "is-pending";
    if (st === "composing") return "is-composing";
    return "";
  },

  // ===== Modal tìm sản phẩm để thêm quà =====

  openGiftApprovalModal() {
    const tab = typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null;
    if (this.isGiftApprovalLocked(tab)) {
      if (typeof this.showToast === "function") {
        this.showToast("warning", "Hoá đơn đã chốt gửi kế toán duyệt — không thêm được nữa.");
      }
      return;
    }
    // Đang ở phiếu đối trừ hoàn hàng — hai luồng lẫn vào nhau chỉ gây rối,
    // chặn ở đây để bịt luôn đường gọi từ luồng bán màn chạm (mobile flow),
    // không chỉ mỗi nút desktop đã ẩn ở template.
    if (typeof this.hasPendingExchangeReturn === "function" && this.hasPendingExchangeReturn()) {
      if (typeof this.showToast === "function") {
        this.showToast("warning", "Hoá đơn đang đối trừ hoàn hàng — không thêm quà tặng ngoài ở đây được.");
      }
      return;
    }
    this.giftApprovalSearch = "";
    this.giftApprovalResults = [];
    this.showGiftApprovalModal = true;
    if (
      window.posProductSimpleSearch &&
      typeof window.posProductSimpleSearch.loadAllProducts === "function" &&
      !window.posProductSimpleSearch.isProductsLoaded
    ) {
      window.posProductSimpleSearch.loadAllProducts();
    }
  },

  closeGiftApprovalModal() {
    this.showGiftApprovalModal = false;
  },

  searchGiftApprovalProducts() {
    const q = String(this.giftApprovalSearch || "").trim();
    if (!window.posProductSimpleSearch || typeof window.posProductSimpleSearch.search !== "function" || q.length < 2) {
      this.giftApprovalResults = [];
      return;
    }
    const out = window.posProductSimpleSearch.search(q, 30);
    this.giftApprovalResults = (out && out.results) || [];
  },

  /**
   * Thêm MỘT dòng quà tặng ngoài — LUÔN LÀ DÒNG MỚI, không gộp vào dòng bán
   * sẵn có cùng mã hàng (khác addToCartWithLot() cố tình: gộp ở đây là sai,
   * lẫn quà 0đ vào dòng đang thu tiền).
   *
   * Phạm vi v1: KHÔNG hỗ trợ mặt hàng quản lý theo lô/HSD (isTracking) — cần
   * chọn lô đúng, tái dùng modal lô đang gắn chặt với addToCartWithLot() rủi
   * ro hơn giá trị mang lại cho một tính năng "quà tặng ngoài, chờ duyệt".
   */
  async addGiftApprovalItem(product) {
    const tab = typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null;
    if (!tab || this.isGiftApprovalLocked(tab)) return;

    const tracked = !!(product.isTracking || product.is_tracking == 1 || product.is_tracking === true);
    if (tracked) {
      if (typeof this.showToast === "function") {
        this.showToast(
          "warning",
          "Mặt hàng quản lý theo lô/HSD — chưa hỗ trợ ở đây. Thêm bình thường ở giỏ hàng chính rồi tự đánh dấu."
        );
      }
      return;
    }

    /*
     * ─── ĐVT của quà tặng: y hệt hàng bán, chỉ khác giá = 0 ───────────────
     * Gắn cờ quà tặng TRƯỚC rồi mới enrich — enrich…() tự gọi
     * applySaleUnitPricing(), hàm đó đã có sẵn nhánh "isZeroValueGiftCartItem()
     * → ép mọi giá về 0" nên không cần tự viết lại logic zero-giá ở đây.
     *
     * DÙNG BẢN ASYNC (chờ server trả CẤU HÌNH ĐVT theo BẢNG GIÁ): dòng tìm ở
     * modal "Thêm quà" là object rút gọn, thường chỉ có 1 ĐVT gốc → bản sync
     * dựng ra đúng 1 lựa chọn, ô ĐVT bị khoá. Luồng này không cần vào giỏ ngay
     * lập tức như quét mã bán nên chờ mạng một nhịp là chấp nhận được — đổi lại
     * dòng quà có ĐẦY ĐỦ ĐVT (Vỉ/Lốc/Thùng…) để chọn như hàng thường.
     */
    const working = { ...product, is_gift: true, gift_type: 1, tgsPosGiftPending: true };
    if (typeof this.enrichProductWithSaleUnits === "function") {
      try {
        await this.enrichProductWithSaleUnits(working);
      } catch (e) {
        if (typeof this.enrichProductWithSaleUnitsSync === "function") {
          this.enrichProductWithSaleUnitsSync(working);
        }
      }
    } else if (typeof this.enrichProductWithSaleUnitsSync === "function") {
      this.enrichProductWithSaleUnitsSync(working);
    } else if (typeof this.normalizeSaleUnitConfigs === "function") {
      working.saleUnitConfigs = this.normalizeSaleUnitConfigs([], product.unit || "đơn vị");
      working.baseSaleUnit = String(product.unit || "đơn vị");
      working.selectedSaleUnit = working.baseSaleUnit;
      working.selectedSaleUnitRatio = 1;
    }

    // Giỏ có thể đã bị khoá trong lúc chờ enrich (kế toán vừa duyệt/từ chối)
    if (this.isGiftApprovalLocked(tab)) return;

    /*
     * Quà mặc định chọn ĐVT GỐC (tỉ lệ 1), không theo "đơn vị bán chính" của
     * bảng giá: tặng "1 vỉ" rõ ràng hơn tặng "1 lốc = 6 vỉ", và nhân viên tự
     * đổi lên nếu cần. enrichProductWithSaleUnits() có thể đã đặt selectedSaleUnit
     * sang đơn vị lớn — kéo về gốc ở đây.
     */
    const giftConfigs = Array.isArray(working.saleUnitConfigs) ? working.saleUnitConfigs : [];
    const giftBaseCfg =
      giftConfigs.find((cfg) => Number(cfg?.ratio || 0) === 1 && !cfg?._synthetic) ||
      giftConfigs.find((cfg) => Number(cfg?.ratio || 0) === 1) ||
      null;
    if (giftBaseCfg) {
      working.selectedSaleUnit = giftBaseCfg.unit;
      working.selectedSaleUnitRatio = Number(giftBaseCfg.ratio || 1) || 1;
      working.baseSaleUnit = giftBaseCfg.unit;
    }

    const cartKey = "gift_" + (product.id || product.tgsProductId || product.sku || "x") + "_" + Date.now();
    tab.cart.push({
      cartKey,
      productId: product.id || product.tgsProductId || null,
      tgsProductId: product.tgsProductId || product.id || null,
      image: product.image || "",
      name: product.name || "",
      price: 0,
      db_price_after_tax: 0,
      baseUnitPriceAfterTax: 0,
      priceBeforeTax: 0,
      baseUnitPriceBeforeTax: 0,
      tax: product.tax ?? 0,
      taxMissing: !!(product.tax_missing || product.taxMissing),
      // Giá gốc chỉ để tham khảo (vd nếu sau này muốn hiện "trị giá quà") —
      // KHÔNG dùng để tính tiền, dòng này luôn thu 0đ.
      regularPrice: Number(product.price || 0) || 0,
      salePrice: 0,
      qty: 1,
      barcodeMain: product.barcode_main || product.barcodeMain || "",
      sku: product.sku || "",
      lotBarcodes: [],
      lotDetails: [],
      stockQty: Number(product.stock_qty ?? product.stockQty ?? 0) || 0,
      isTracking: false,
      saleUnitConfigs: Array.isArray(working.saleUnitConfigs) ? working.saleUnitConfigs : [],
      baseSaleUnit: working.baseSaleUnit || String(product.unit || "đơn vị"),
      selectedSaleUnit: working.selectedSaleUnit || working.baseSaleUnit || String(product.unit || "đơn vị"),
      selectedSaleUnitRatio: Number(working.selectedSaleUnitRatio || 1) || 1,
      is_hsd_child: false,
      parentProductId: null,
      isUnder24m: false,
      // ── Cờ riêng cho luồng này — KHÔNG đụng manual-promotion-fallback
      // (cờ manual_promotion của tính năng đó không được đặt ở đây, nên
      // validator bên đó tự bỏ qua dòng này — xem class-tgs-pos-gift-order-gate.php) ──
      is_gift: true,
      gift_type: 1,
      giftScope: "order",
      gift_scope: "order",
      giftParentProductId: null,
      giftParentSku: "",
      giftParentResolution: "order",
      tgsPosGiftPending: true,
      note: "Quà tặng ngoài — chờ kế toán duyệt",
    });

    const g = this.ensureGiftApprovalMeta(tab);
    if (!g.status || g.status === "none") {
      g.status = "composing";
    }

    if (typeof this.queueCartStateSave === "function") this.queueCartStateSave();
    if (typeof this.showToast === "function") {
      this.showToast("success", "Đã thêm quà tặng ngoài: " + (product.name || ""));
    }
  },

  // ===== Chốt gửi kế toán duyệt =====

  /**
   * Kiểm tồn/giá mới nhất y hệt lúc bấm Thanh toán (ensureCartReady force).
   * Blockers → hiện hộp "Tồn kho / giá vừa thay đổi", KHÔNG cho gửi duyệt.
   * Trả true khi được phép đi tiếp (kể cả khi không có ensureCartReady).
   */
  async ensureGiftApprovalCartReady() {
    if (typeof this.ensureCartReady !== "function") {
      return true;
    }
    return await this.ensureCartReady({
      actionLabel: "chốt gửi kế toán duyệt",
      force: true,
    });
  },

  async openGiftApprovalConfirm() {
    if (!this.canFinalizeGiftApproval()) return;
    // Chặn sớm: tồn âm/thiếu thì hiện hộp kiểm tra giỏ, không mở hộp xác nhận.
    if (!(await this.ensureGiftApprovalCartReady())) return;
    if (!this.canFinalizeGiftApproval()) return; // giỏ có thể vừa bị kẹp lại
    this.showGiftApprovalConfirm = true;
  },

  closeGiftApprovalConfirm() {
    this.showGiftApprovalConfirm = false;
  },

  async finalizeGiftApproval() {
    const tab = typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null;
    if (!tab || !this.hasPendingGiftLines(tab) || this.giftApprovalSubmitting) return;

    /*
     * Chốt cuối: kiểm tồn/giá lần nữa ngay trước khi gửi — giống bước
     * ensureCartReady(force) ở đầu submitOrder(). Tồn có thể vừa tụt trong lúc
     * hộp xác nhận đang mở.
     */
    if (!(await this.ensureGiftApprovalCartReady())) {
      this.showGiftApprovalConfirm = false;
      return;
    }
    if (!this.hasPendingGiftLines(tab)) {
      this.showGiftApprovalConfirm = false;
      return;
    }

    const saleCode = String((tab.meta && tab.meta.invoiceCode) || "").trim();
    if (!saleCode) {
      if (typeof this.showToast === "function") {
        this.showToast("error", "Chưa có mã phiếu cho hoá đơn này — đợi vài giây rồi thử lại.");
      }
      return;
    }

    /*
     * ─── ẢNH CHỤP GIỎ HÀNG CHO MODAL KẾ TOÁN XEM — ĐỦ CK, THÀNH TIỀN, TỔNG ──
     *
     * `tab.cart` chỉ có dữ liệu THÔ (đơn giá, SL...). CK/thành tiền từng dòng
     * là số ĐÃ TÍNH ở bảng giỏ hàng (khuyến mãi, CK HTSoft...), không nằm sẵn
     * trên object dòng hàng — dùng ĐÚNG các hàm bảng đang gọi để hiện số
     * (getCompactCartRows/getCompactCartDiscountValue/…) thì số trong modal
     * duyệt LUÔN khớp tuyệt đối với số nhân viên đang thấy trên máy, không tự
     * tính lại theo công thức riêng (dễ lệch làm tròn/khuyến mãi).
     */
    const rows = (typeof this.getCompactCartRows === "function" ? this.getCompactCartRows() : tab.cart || []).map(
      (item) => ({
        sku: item.sku || "",
        name: item.name || "",
        unit: item.selectedSaleUnit || item.baseSaleUnit || item.unit || "",
        qty: Number(
          (typeof this.getDisplayQtyByUnit === "function" ? this.getDisplayQtyByUnit(item) : item.qty) || 0
        ),
        price: Number(item.price || 0),
        discount: Number(
          (typeof this.getCompactCartDiscountValue === "function" ? this.getCompactCartDiscountValue(item) : 0) || 0
        ),
        lineTotal: Number(
          (typeof this.getCompactCartLineTotal === "function" ? this.getCompactCartLineTotal(item) : 0) || 0
        ),
        note: item.note || "",
        isGift: !!item.is_gift,
        tgsPosGiftPending: !!item.tgsPosGiftPending,
      })
    );
    const totals = {
      subtotal: Number(typeof this.getTotalPrice === "function" ? this.getTotalPrice() || 0 : 0),
      discount: Number(typeof this.getCombinedDiscountTotal === "function" ? this.getCombinedDiscountTotal() || 0 : 0),
      grandTotal: Number(typeof this.getTotalWithTax === "function" ? this.getTotalWithTax() || 0 : 0),
    };

    this.giftApprovalSubmitting = true;
    const fd = new FormData();
    fd.append("action", "tgs_pos_gift_submit_for_approval");
    fd.append("nonce", window.posTailwindConfig?.nonce || "");
    fd.append("sale_code", saleCode);
    fd.append("cart", JSON.stringify(tab.cart || []));
    fd.append("cart_rows", JSON.stringify(rows));
    fd.append("totals", JSON.stringify(totals));
    fd.append("customer", JSON.stringify(tab.customer || {}));
    fd.append("note", String(this.orderNote || ""));
    fd.append("accountant_name", String(this.giftApprovalAccountantName || ""));

    fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      body: fd,
      credentials: "same-origin",
    })
      .then((r) => r.json())
      .then((out) => {
        if (!out || !out.success) {
          throw new Error((out && out.data && out.data.message) || "Không gửi được.");
        }
        const g = this.ensureGiftApprovalMeta(tab);
        // Quà thủ công luôn được server đánh dấu approved ngay sau khi ghi log
        // → không vào trạng thái chờ, bấm Thanh toán được ngay.
        const isAuto = out.data.status === "auto_approved" || out.data.auto === true;
        g.status = isAuto ? "approved" : "pending";
        g.auto = isAuto;
        g.saleCode = saleCode;
        g.entryId = out.data.entry_id || "";
        g.entryUrl = out.data.entry_url || "";
        this.showGiftApprovalConfirm = false;
        if (typeof this.queueCartStateSave === "function") this.queueCartStateSave();
        if (typeof this.showToast === "function") {
          this.showToast(
            isAuto ? "success" : "info",
            out.data.message || (isAuto ? "Đã tự động duyệt." : "Đã gửi kế toán duyệt."),
          );
        }
      })
      .catch((err) => {
        if (typeof this.showToast === "function") {
          this.showToast("error", err.message || "Không gửi được.");
        }
      })
      .then(() => {
        this.giftApprovalSubmitting = false;
      });
  },

  // ===== Cổng thanh toán — gọi TỪ ĐẦU submitOrder() (pos-order.js) =====

  /**
   * @param {object} [tab]
   * @return {Promise<{ok:boolean, message?:string}>}
   */
  async giftApprovalCheckoutGate(tab) {
    tab = tab || (typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null);
    const g = tab && tab.meta && tab.meta.giftApproval;
    if (!g || !g.status || g.status === "none") {
      return { ok: true };
    }
    // Dọn trạng thái cũ nếu quà đã bị xóa khỏi giỏ trước khi gửi duyệt.
    this.syncGiftApprovalState(tab);
    if (!g.status || g.status === "none") {
      return { ok: true };
    }
    if (g.status === "composing") {
      return {
        ok: false,
        message: 'Giỏ có quà tặng ngoài chưa gửi — bấm "Chốt gửi kế toán duyệt" trước khi Thanh toán.',
      };
    }
    if (g.status === "approved") {
      return { ok: true };
    }
    if (g.status === "rejected") {
      return {
        ok: false,
        message: "Kế toán đã từ chối quà tặng này — đóng hoá đơn này và lên lại đơn khác.",
      };
    }

    // 'pending' — LUÔN hỏi lại server, không tin cache client: kế toán có
    // thể duyệt bất cứ lúc nào mà không có gì báo ngược lại tab đang mở.
    const saleCode = String(g.saleCode || (tab.meta && tab.meta.invoiceCode) || "").trim();
    if (!saleCode) {
      return { ok: true }; // thiếu dữ liệu để tra — thà không tự ý chặn nhầm
    }

    try {
      const fd = new FormData();
      fd.append("action", "tgs_pos_gift_check_approval");
      fd.append("nonce", window.posTailwindConfig?.nonce || "");
      fd.append("sale_code", saleCode);
      const res = await fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
        method: "POST",
        body: fd,
        credentials: "same-origin",
      });
      const out = await res.json();
      const status = (out && out.success && out.data && out.data.status) || "pending";
      g.status = status === "approved" ? "approved" : status === "rejected" ? "rejected" : "pending";
      if (typeof this.queueCartStateSave === "function") this.queueCartStateSave();

      if (g.status === "approved") return { ok: true };
      if (g.status === "rejected") {
        return {
          ok: false,
          message: "Kế toán đã từ chối quà tặng này — đóng hoá đơn này và lên lại đơn khác.",
        };
      }
      return { ok: false, message: "Kế toán chưa duyệt đơn quà tặng này." };
    } catch (e) {
      return { ok: false, message: "Không kiểm tra được trạng thái duyệt — thử lại." };
    }
  },
};
