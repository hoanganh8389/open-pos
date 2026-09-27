/**
 * POS Cart Verify — CỔNG KIỂM TRA DUY NHẤT TRƯỚC KHI RA ĐƠN
 *
 * Vì sao cần:
 *   Màn tìm kiếm cố tình hiện sản phẩm NGAY từ bộ nhớ đã nạp sẵn (nhanh), rồi
 *   mới hỏi server tồn & giá thật. Nghĩa là số tồn / đơn giá lúc thêm vào giỏ
 *   có thể là số cũ. Nếu cứ thế thanh toán thì:
 *     - Bán quá tồn (hàng đã hết ở kho nhưng giỏ vẫn cho bán)
 *     - Sai tiền (giá bảng giá vừa đổi)
 *     - Dòng đang chọn ĐVT lớn (VD Thùng) nhưng tồn chỉ còn 3 lon → không bán
 *       nổi 1 thùng, phải hạ về ĐVT nhỏ hơn
 *
 * Nguyên tắc thiết kế:
 *   - TỰ SỬA những gì sửa được (đổi ĐVT, kẹp số lượng, cập nhật giá) rồi báo
 *     lại một lượt cho nhân viên — không bắt họ tự mò.
 *   - CHỈ CHẶN khi thật sự không bán được (tồn = 0).
 *   - Chạy nhanh: 2 request song song, có ngưỡng bỏ qua nếu vừa kiểm tra xong.
 *
 * Dùng ở: submitOrder(), mở modal khuyến mãi — và bất cứ thao tác nào chốt đơn.
 */
window.posCartVerifyMethods = {
  /** Bỏ qua kiểm tra lại nếu lần trước cách đây chưa quá ngần này (ms) */
  CART_VERIFY_TTL: 4000,

  // ── State ────────────────────────────────────────────────────────────
  isVerifyingCart: false,
  showCartVerifyModal: false,
  cartVerifyReport: { changes: [], blockers: [], refreshed: false },
  _lastCartVerifyAt: 0,
  _lastCartVerifyBlocked: false,

  /** true khi đang đồng bộ nền — CHỈ để hiện chấm nhỏ, không khoá nút nào */
  isCartSyncing: false,
  _cartSyncTimer: null,
  _cartSyncPromise: null,

  /* ══════════════════════════════════════════════════════════════════════
   * ĐỒNG BỘ NỀN SAU MỖI THAO TÁC GIỎ
   *
   * Triết lý: đừng để nhân viên bấm Thanh toán rồi mới dội cảnh báo. Cứ thêm
   * / bớt / đổi ĐVT là âm thầm đối chiếu lại tồn - giá - ĐVT với server, tự
   * sửa, đánh dấu nhẹ trên dòng bị đổi. Trong lúc đó khoá tạm nút chốt đơn
   * cho an toàn. Đến lúc bấm Thanh toán thì số liệu đã đúng sẵn, modal cảnh
   * báo gần như không còn phải bật.
   * ══════════════════════════════════════════════════════════════════════ */

  /**
   * Gọi sau mỗi thay đổi giỏ.
   *
   * Debounce DÀI (1,2s) là có chủ ý: quầy đông quét liên tục chục món thì chỉ
   * hỏi server 1 lần sau khi thu ngân ngừng tay, không phải mỗi món một lần.
   * Đồng bộ chạy ngầm, KHÔNG chặn thao tác nào.
   */
  scheduleCartFreshnessCheck(delay = 1200) {
    clearTimeout(this._cartSyncTimer);
    this._cartSyncTimer = setTimeout(() => {
      this.refreshAllTabsFreshness();
    }, delay);
  },

  /**
   * Chờ lần đồng bộ nền đang chạy (nếu có) thay vì bắn thêm request mới.
   * Dùng khi thu ngân bấm Thanh toán đúng lúc đang đồng bộ.
   */
  async waitForCartSync() {
    if (this._cartSyncPromise) {
      try { await this._cartSyncPromise; } catch (e) { /* mặc kệ, có lưới ở dưới */ }
    }
  },

  /**
   * Đối chiếu lại TOÀN BỘ hoá đơn đang mở (không chỉ tab hiện tại) — vì tồn
   * dùng chung, sửa tab này có thể mở ra chỗ trống cho tab kia.
   */
  refreshAllTabsFreshness() {
    // Giữ promise để chỗ khác (ensureCartReady) chờ ké, không bắn request trùng
    this._cartSyncPromise = this._doRefreshAllTabs().finally(() => {
      this._cartSyncPromise = null;
    });
    return this._cartSyncPromise;
  },

  async _doRefreshAllTabs() {
    const tabs = Array.isArray(this.orderTabs) ? this.orderTabs : [];
    const allLines = [];
    tabs.forEach((tab) => {
      if (tab && Array.isArray(tab.cart)) {
        tab.cart.forEach((it) => {
          if (it && String(it.sku || "").trim() !== "") allLines.push(it);
        });
      }
    });

    if (allLines.length === 0) {
      this.isCartSyncing = false;
      return;
    }

    const skus = Array.from(new Set(allLines.map((it) => String(it.sku).trim())));

    this.isCartSyncing = true;
    let stockMap = {};
    let configMap = {};

    try {
      [stockMap, configMap] = await Promise.all([
        this.fetchStockMapForSkus(skus),
        /*
         * force = FALSE ở đồng bộ nền (khác lúc chốt đơn).
         *
         * Tồn thì đổi liên tục, còn cấu hình ĐVT + giá của bảng giá thì gần như
         * đứng yên trong ca bán. Quét 10 món mà lần nào cũng nạp lại cấu hình
         * là tự bắt trình duyệt xếp hàng 2 request/lần — mỗi host chỉ được ~6
         * kết nối song song, đã có polling tồn + kiểm khuyến mãi tranh chỗ rồi.
         * Lúc bấm Thanh toán mới ép nạp mới (force = true).
         */
        typeof this.fetchSaleUnitConfigsBySkus === "function"
          ? this.fetchSaleUnitConfigsBySkus(skus)
          : Promise.resolve({}),
      ]);
    } catch (e) {
      // Mạng chập chờn thì thôi, lần thao tác sau kiểm lại. Không chặn bán.
      this.isCartSyncing = false;
      return;
    }

    const report = { changes: [], blockers: [], refreshed: true };

    // Xử lý TỪNG TAB theo thứ tự: tab xử lý trước bị kẹp sẽ nhả tồn cho tab sau
    tabs.forEach((tab) => {
      if (!tab || !Array.isArray(tab.cart)) return;
      this._dropNotForSaleLines(tab, stockMap, report);
      tab.cart.forEach((item) => {
        if (!item || String(item.sku || "").trim() === "") return;
        this._verifyLine(item, stockMap, configMap, report, tab);
      });
    });

    this.isCartSyncing = false;
    this._lastCartVerifyAt = Date.now();
    this._lastCartVerifyBlocked = report.blockers.length > 0;

    if (typeof this.updateChange === "function") this.updateChange();

    if (report.changes.length > 0 || report.blockers.length > 0) {
      if (typeof this.queueCartStateSave === "function") this.queueCartStateSave();
      if (typeof this.checkPromotions === "function") this.checkPromotions();
      this._announceSilentSync(report);
    }
  },

  /**
   * Báo nhẹ nhàng: 1 toast gọn + dấu ↻ trên dòng bị sửa (đã gắn trong _verifyLine).
   * Cố ý KHÔNG bật modal — dòng nào đổi thì nhìn thấy ngay trên bảng.
   */
  _announceSilentSync(report) {
    if (typeof this.showToast !== "function") return;

    const noSale = report.changes.filter((c) => c.type === "not_for_sale");
    if (noSale.length > 0) {
      const names = noSale.map((c) => c.sku).join(", ");
      this.showToast("error", `Đã bỏ khỏi giỏ ${names}: hệ thống quy định không được bán (chỉ dùng xuất điều chỉnh)`);
      return;
    }

    if (report.blockers.length > 0) {
      /*
       * Nói ĐÚNG lý do, không gán tất cả thành "hết tồn".
       *
       * Bản trước ghi cứng "vừa hết tồn — cần bỏ khỏi giỏ" cho mọi loại chặn,
       * nên mặt hàng còn tồn 75 mà chỉ thiếu giá cũng bị báo là hết tồn — thu
       * ngân đi tìm hàng trong kho rồi hoang mang.
       */
      const first = report.blockers[0];
      const name = first.name || first.sku;
      const more = report.blockers.length > 1
        ? ` (+${report.blockers.length - 1} mã khác)`
        : "";

      this.showToast("warning", `${name}${more}: ${first.message}`);
      return;
    }

    this.showToast(
      "info",
      `Đã cập nhật ${report.changes.length} dòng theo tồn & giá mới nhất`,
    );
  },

  /**
   * Cổng chính. Trả về true nếu được phép đi tiếp.
   *
   * @param {Object} opts
   *   - silent   : không hiện thông báo (dùng khi chạy nền)
   *   - force    : bỏ qua TTL, luôn hỏi server
   *   - actionLabel : tên thao tác để ghi trong thông báo
   * @returns {Promise<boolean>}
   */
  async ensureCartReady(opts = {}) {
    const { silent = false, force = false, actionLabel = "thanh toán" } = opts;

    const tab = typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null;
    if (!tab || !Array.isArray(tab.cart) || tab.cart.length === 0) {
      return true;
    }

    /*
     * force = bước RA TIỀN: bỏ qua mọi đường tắt bên dưới.
     *
     * Hai nhánh "dùng lại đồng bộ nền" nằm ngay sau đây đều lấy cấu hình ĐVT+giá
     * từ CACHE (đồng bộ nền cố ý không nạp lại để đỡ nghẽn mạng). Nếu để lọt vào
     * đó thì quản trị vừa đổi giá xong, POS vẫn chốt đơn theo giá cũ.
     * Ở đây phải hỏi thẳng server, không mượn kết quả của ai.
     */
    if (force) {
      clearTimeout(this._cartSyncTimer);
      this._cartSyncTimer = null;

      this.isVerifyingCart = true;
      let forcedReport;
      try {
        forcedReport = await this.verifyCartAgainstServer(tab);
      } catch (e) {
        console.warn("[POS] Kiểm tra giỏ thất bại:", e);
        this.isVerifyingCart = false;
        if (!silent && typeof this.showToast === "function") {
          this.showToast("warning", "Không kiểm tra được tồn/giá mới nhất. Vẫn cho tiếp tục.");
        }
        return true;
      }
      this.isVerifyingCart = false;

      this._lastCartVerifyAt = Date.now();
      this._lastCartVerifyBlocked = forcedReport.blockers.length > 0;

      if (forcedReport.blockers.length > 0 || forcedReport.changes.length > 0) {
        this.cartVerifyReport = forcedReport;
        this.showCartVerifyModal = true;
        return false;
      }
      return true;
    }

    /*
     * Giỏ vừa đổi nhưng đồng bộ nền còn đang đếm ngược (debounce 1,2s) →
     * chạy NGAY, đừng bắt thu ngân chờ hết đồng hồ rồi mới bắt đầu kiểm.
     */
    if (this._cartSyncTimer && !this._cartSyncPromise) {
      clearTimeout(this._cartSyncTimer);
      this._cartSyncTimer = null;
      this.isVerifyingCart = true;
      await this.refreshAllTabsFreshness();
      this.isVerifyingCart = false;

      if (this._lastCartVerifyBlocked) {
        this.showCartVerifyModal = true;
        return false;
      }
      return true;
    }

    // Đang có lần đồng bộ nền chạy dở → chờ nó xong rồi dùng luôn kết quả,
    // không bắn thêm request. Bấm Thanh toán giữa chừng vẫn mượt.
    if (this._cartSyncPromise) {
      this.isVerifyingCart = true;
      await this.waitForCartSync();
      this.isVerifyingCart = false;

      if (this._lastCartVerifyBlocked) {
        this.showCartVerifyModal = true;
        return false;
      }
      return true;
    }

    // Vừa kiểm tra xong thì đi tiếp luôn, tránh nhân viên bấm 2 lần phải chờ 2 lần
    const now = Date.now();
    if (!force && this._lastCartVerifyAt && now - this._lastCartVerifyAt < this.CART_VERIFY_TTL) {
      return !this._lastCartVerifyBlocked;
    }

    this.isVerifyingCart = true;
    let report;
    try {
      report = await this.verifyCartAgainstServer(tab);
    } catch (e) {
      console.warn("[POS] Kiểm tra giỏ thất bại:", e);
      // Mất mạng thì không chặn bán — nhân viên vẫn phải làm việc được.
      this.isVerifyingCart = false;
      if (!silent && typeof this.showToast === "function") {
        this.showToast("warning", "Không kiểm tra được tồn/giá mới nhất. Vẫn cho tiếp tục.");
      }
      return true;
    }
    this.isVerifyingCart = false;

    this._lastCartVerifyAt = Date.now();
    this._lastCartVerifyBlocked = report.blockers.length > 0;

    if (report.blockers.length > 0) {
      this.cartVerifyReport = report;
      this.showCartVerifyModal = true;
      return false;
    }

    if (report.changes.length > 0) {
      // Có tự sửa → cho xem rồi bấm lại, tránh chốt đơn với số khác số vừa nhìn
      this.cartVerifyReport = report;
      this.showCartVerifyModal = true;
      return false;
    }

    if (!silent && report.refreshed && typeof this.showToast === "function") {
      // Không đổi gì: đi tiếp luôn, không làm phiền
    }

    return true;
  },

  /**
   * Đối chiếu từng dòng giỏ với tồn & bảng giá mới nhất trên server.
   * Tự sửa được thì sửa, ghi lại mọi thay đổi để báo cho nhân viên.
   */
  async verifyCartAgainstServer(tab) {
    const report = { changes: [], blockers: [], refreshed: false };

    const lines = tab.cart.filter((it) => it && String(it.sku || "").trim() !== "");
    if (lines.length === 0) return report;

    const skus = Array.from(new Set(lines.map((it) => String(it.sku).trim())));

    // 2 request song song: tồn kho realtime + cấu hình ĐVT/giá theo bảng giá
    const [stockMap, configMap] = await Promise.all([
      // skipStock: KHÔNG hỏi tồn ở bước bấm Thanh toán — create_order chốt tồn lần cuối (dưới khoá,
      // cộng dồn bán + quà theo mã, đúng công thức Báo cáo tồn kho). Đỡ 1 lượt tính tồn + tồn HTsoft.
      this.fetchStockMapForSkus(skus, { skipStock: true }),
      typeof this.fetchSaleUnitConfigsBySkus === "function"
        ? this.fetchSaleUnitConfigsBySkus(skus, true, true) // live=true: giá THẬT từ HTsoft (chốt cuối)
        : Promise.resolve({}),
    ]);

    report.refreshed = true;

    this._dropNotForSaleLines(tab, stockMap, report);

    for (const item of lines) {
      if (!tab.cart.includes(item)) continue;
      this._verifyLine(item, stockMap, configMap, report, tab);
    }

    this._verifyGiftQuotas(report);
    this._verifySkuTotals(tab, stockMap, report);

    // Giỏ vừa đổi số lượng/giá → tính lại tiền và khuyến mãi
    if (report.changes.length > 0) {
      if (typeof this.updateChange === "function") this.updateChange();
      if (typeof this.queueCartStateSave === "function") this.queueCartStateSave();
      if (typeof this.checkPromotions === "function") this.checkPromotions();
    }

    return report;
  },

  /**
   * Chốt chặn cuối trước khi thanh toán: không suất quà nào được vượt mức
   * chương trình cho.
   *
   * Đúng ra bộ cấp phát đã kẹp rồi nên chỗ này không bao giờ bắt được gì. Vẫn
   * để, vì quà vượt trần là shop mất hàng thật — và đây là điểm cuối cùng còn
   * sửa được trước khi đơn chốt. Kiểm một lượt rẻ hơn nhiều so với một lần lọt.
   */
  _verifyGiftQuotas(report) {
    if (typeof this.getGiftProducts !== "function"
      || typeof this._clampGiftQtyToPolicy !== "function") {
      return;
    }

    const manualGifts = this.getGiftProducts().filter((gift) => gift?.isManualGift);
    const cut = this._clampGiftQtyToPolicy(manualGifts);
    if (cut.length === 0) return;

    cut.forEach((one) => {
      report.changes.push({
        sku: one.sku,
        name: one.name,
        type: "gift_over_max",
        message: `Quà vượt mức được tặng: ${one.from} → ${one.to}`,
      });
    });

    if (typeof this.syncPromotionGiftCartItems === "function") {
      this.syncPromotionGiftCartItems();
    }
  },

  /**
   * Xử lý MỘT dòng giỏ: cập nhật tồn, giá, ĐVT; tự sửa nếu bán không được.
   * Dùng chung cho cả kiểm tra lúc chốt đơn lẫn đồng bộ nền sau mỗi thao tác.
   *
   * Mọi thay đổi đều ghi vào `item._syncNote` để hiện dấu ↻ ngay trên dòng.
   */
  _verifyLine(item, stockMap, configMap, report, tab) {
    {
      const sku = String(item.sku).trim();
      const stockInfo = stockMap[sku];

      // Server không trả về SKU này → giữ nguyên, không đoán bừa
      if (!stockInfo) return;

      const notes = [];
      // Bước bấm THANH TOÁN không hỏi tồn (server chốt tồn lần cuối lúc tạo đơn) → bỏ mọi nhánh tồn.
      const stockSkipped = !!stockInfo.stock_skipped;
      const freshStock = stockSkipped ? Number(item.stockQty || 0) : Number(stockInfo.qty || 0);
      const oldStock = Number(item.stockQty || 0);
      if (!stockSkipped) item.stockQty = freshStock;
      item.stock_qty = freshStock;

      /*
       * Thuế suất cũng phải là số mới nhất của danh mục: quản trị vừa khai
       * thuế cho mã đang nằm trong giỏ thì lần kiểm tra này tự mở khoá, và
       * ngược lại — mã bị xoá thuế suất là chặn ngay, không để lọt ra đơn.
       */
      if (Object.prototype.hasOwnProperty.call(stockInfo, "tax_missing")) {
        const freshTax = Number(stockInfo.tax || 0) || 0;
        const freshTaxMissing = Number(stockInfo.tax_missing || 0) === 1;
        const oldTaxMissing = !!(item.taxMissing || item.tax_missing);

        if (freshTaxMissing !== oldTaxMissing || freshTax !== Number(item.tax || 0)) {
          const msg = freshTaxMissing
            ? "Mã này CHƯA khai thuế suất — không ra đơn được"
            : `Thuế suất ${Number(item.tax || 0)}% → ${freshTax}%`;
          item.tax = freshTax;
          item.taxMissing = freshTaxMissing;
          item.tax_missing = freshTaxMissing;

          /*
           * Dòng quà 0đ: cập nhật im lặng, KHÔNG báo. Tiền hàng, tiền thuế,
           * thành tiền đều bằng 0 dù thuế suất bao nhiêu, nên bắt thu ngân đọc
           * hộp "giá vừa thay đổi" rồi bấm Thanh toán lại là làm phiền vô ích.
           * (Vẫn phải chạy tiếp các bước kiểm tra tồn/ĐVT phía dưới cho dòng
           * này, nên chỉ bỏ phần ghi nhận thay đổi.)
           */
          const isZeroGiftLine = typeof this.isZeroValueGiftCartItem === "function"
            && this.isZeroValueGiftCartItem(item);

          if (!isZeroGiftLine) {
            notes.push(msg);
            report.changes.push({ sku, name: item.name, type: "tax_changed", message: msg });
          }
        }
      }

      // Chốt giá & ĐVT ĐANG hiển thị TRƯỚC khi thay bảng cấu hình mới,
      // nếu không thì lát nữa so sánh giá cũ với chính nó → không phát hiện
      // được là giá vừa đổi.
      const oldUnit = String(item.selectedSaleUnit || item.unit || "");
      const oldUnitPrice = this._verifyUnitPrice(item);

      // Tồn phải được kiểm tra trước mọi nhánh giá/ĐVT có thể return sớm.
      const usedElsewhere = this._verifyUsedElsewhere(item);
      const usedOtherTabs = usedElsewhere.total;
      const available = stockSkipped ? Infinity : Math.max(0, freshStock - usedOtherTabs);

      if (available <= 0) {
        let msg;
        if (freshStock <= 0) {
          msg = oldStock > 0
            ? `Vừa hết hàng (trước đó hiển thị còn ${oldStock})`
            : "Hết hàng";
        } else if (usedElsewhere.sameTabOtherLines > 0) {
          msg = `Tồn còn ${freshStock}, nhưng hoá đơn này đang đặt tổng cộng `
              + `${usedElsewhere.sameTabOtherLines + this._verifyBaseQty(item)} — bỏ bớt dòng trùng`;
        } else {
          msg = `Tồn còn ${freshStock}, đang bị hoá đơn khác giữ hết `
              + `${usedElsewhere.otherTabs}`;
        }
        item._syncNote = msg;
        item._syncBlocked = true;
        report.blockers.push(this._verifyBlocker(item, sku, msg));
        return;
      }
      item._syncBlocked = false;

      /* ── 1. ĐỐI CHIẾU ĐVT VỚI BẢNG GIÁ ──────────────────────────────────
       *
       * GIÁ ĐI THEO ĐVT, nên ĐVT sai là giá sai. Phải soi vào DANH SÁCH GỐC
       * server trả về, KHÔNG soi vào item.saleUnitConfigs đã normalize.
       *
       * Vì sao: normalizeSaleUnitConfigs() tự CHÈN THÊM một đơn vị gốc ảo
       * (tỷ lệ 1, giá null) khi bảng giá không có dòng tỷ lệ 1. Quản trị xoá
       * ĐVT "Lon" khỏi bảng giá xong, POS vẫn thấy "Lon" trong danh sách đã
       * normalize → tưởng còn hợp lệ → giữ nguyên giá cũ 490.000 và cho thanh
       * toán bình thường. Đúng lỗi tester bắt được.
       */
      const rawConfigs = Array.isArray(configMap?.[sku]) ? configMap[sku] : [];

      /*
       * Bảng giá chưa khai ĐVT nào cho mã này → GIÁ = 0, VẪN BÁN ĐƯỢC.
       *
       * KHÔNG chặn. Hàng vẫn có tồn, vẫn xuất kho được; chỉ là chưa khai giá
       * nên bán giá 0 (đúng nguyên tắc "không khai trong bảng giá ⇒ để 0",
       * xem docs/GIA_VA_DON_VI_TINH.md). Bản trước chặn ở đây là sai: mặt hàng
       * còn tồn 75 vẫn bị báo "không bán được / hết tồn".
       *
       * Chỉ ghi chú nhẹ lên dòng để người quản trị biết mà bổ sung bảng giá.
       */
      if (rawConfigs.length === 0) {
        const baseQty = typeof this.getItemBaseQty === "function"
          ? this.getItemBaseQty(item)
          : Number(item.qty || 0);
        if (baseQty > available) {
          const msg = `Số lượng ${baseQty} vượt tồn còn lại ${available}`;
          item._syncBlocked = true;
          item._syncNote = msg;
          report.blockers.push(this._verifyBlocker(item, sku, msg));
          return;
        }
        item._syncBlocked = false;
        item._syncNote = "Bảng giá chưa khai ĐVT cho mã này — đang bán giá 0";
        return;
      }

      if (typeof this.normalizeSaleUnitConfigs === "function") {
        item.saleUnitConfigs = this.normalizeSaleUnitConfigs(
          rawConfigs,
          item.baseSaleUnit || item.unit || "đơn vị",
        );
      }

      const configs = Array.isArray(item.saleUnitConfigs) ? item.saleUnitConfigs : [];

      // Danh sách ĐVT THẬT trong bảng giá (không tính đơn vị gốc ảo)
      const realUnits = new Set(
        rawConfigs
          .map((c) => String(c?.unit || "").trim().toLowerCase())
          .filter(Boolean),
      );

      let cfg = null;
      if (realUnits.has(String(oldUnit).trim().toLowerCase())) {
        cfg = typeof this.getSaleUnitConfig === "function"
          ? this.getSaleUnitConfig(configs, oldUnit, item.selectedSaleUnitRatio || 1)
          : null;
      }

      if (!cfg) {
        // Ưu tiên ĐVT bán chính do quản trị đánh dấu trong bảng giá
        const rawDefault = rawConfigs.find((c) => Number(c?.is_default_unit) === 1) || rawConfigs[0];
        cfg = (typeof this.getSaleUnitConfig === "function"
          ? this.getSaleUnitConfig(configs, rawDefault.unit, rawDefault.ratio)
          : null) || {
            unit: String(rawDefault.unit),
            ratio: Number(rawDefault.ratio) || 1,
            unit_price: rawDefault.unit_price,
          };

        this._verifyApplyUnit(item, cfg);
        const msg = `ĐVT "${oldUnit}" không còn trong bảng giá → chuyển sang "${cfg.unit}"`;
        notes.push(msg);
        report.changes.push({ sku, name: item.name, type: "unit_gone", message: msg });
      }

      /*
       * ĐVT có trong bảng giá nhưng CHƯA KHAI GIÁ → bán giá 0, KHÔNG chặn.
       *
       * Có mặt hàng bán kèm / vật tư (túi, thìa…) cố tình để giá 0. Chặn lại là
       * quầy đứng hình dù hàng vẫn còn tồn.
       */
      const cfgPrice = Number(cfg?.unit_price);
      const hasCfgPrice = Number.isFinite(cfgPrice) && cfgPrice > 0;
      if (!hasCfgPrice) {
        notes.push(`ĐVT "${cfg?.unit || oldUnit}" chưa khai giá — đang bán giá 0`);
      }

      // ── 3. ĐVT đang chọn quá lớn so với tồn → hạ về ĐVT bán được ────────
      let ratio = Number(item.selectedSaleUnitRatio || 1) || 1;

      if (ratio > available) {
        const better = this._verifyPickSellableUnit(configs, available);
        if (better && Number(better.ratio || 1) !== ratio) {
          const beforeUnit = String(item.selectedSaleUnit || "");
          this._verifyApplyUnit(item, better);
          ratio = Number(item.selectedSaleUnitRatio || 1) || 1;
          const msg = `Tồn còn ${available} → không đủ 1 "${beforeUnit}", chuyển sang "${better.unit}"`;
          notes.push(msg);
          report.changes.push({ sku, name: item.name, type: "unit_downgraded", message: msg });
        }
      }

      // ── 4. Kẹp số lượng theo tồn thật ───────────────────────────────────
      const baseQty = typeof this.getItemBaseQty === "function"
        ? this.getItemBaseQty(item)
        : Number(item.qty || 0);

      if (baseQty > available) {
        const maxSaleQty = Math.floor(available / ratio);
        const newBaseQty = Math.max(0, maxSaleQty * ratio);

        if (newBaseQty <= 0) {
          const msg = `Tồn còn ${available}, không đủ 1 "${item.selectedSaleUnit}"`;
          item._syncNote = msg;
          item._syncBlocked = true;
          report.blockers.push(this._verifyBlocker(item, sku, msg));
          return;
        }

        const oldSaleQty = Math.floor(baseQty / ratio);
        this._verifySetBaseQty(item, newBaseQty);
        const msg = `Số lượng ${oldSaleQty} → ${maxSaleQty} ${item.selectedSaleUnit} (tồn chỉ còn ${available})`;
        notes.push(msg);
        report.changes.push({ sku, name: item.name, type: "qty_clamped", message: msg });
      }

      // ── 5. Giá theo ĐVT có đổi không ────────────────────────────────────
      if (typeof this.applySaleUnitPricing === "function") {
        const matched = typeof this.getSaleUnitConfig === "function"
          ? this.getSaleUnitConfig(
              item.saleUnitConfigs || [],
              item.selectedSaleUnit || "",
              item.selectedSaleUnitRatio || 1,
            )
          : null;
        // Xoá giá gốc đã ghim để tính lại theo cấu hình mới
        item.baseUnitPriceAfterTax = 0;
        item.baseUnitPriceBeforeTax = 0;
        this.applySaleUnitPricing(item, matched);
      }

      const newUnitPrice = this._verifyUnitPrice(item);
      if (oldUnitPrice > 0 && newUnitPrice > 0 && Math.abs(newUnitPrice - oldUnitPrice) >= 1) {
        const msg = `Đơn giá ${this._verifyMoney(oldUnitPrice)} → ${this._verifyMoney(newUnitPrice)} / ${item.selectedSaleUnit}`;
        notes.push(msg);
        report.changes.push({ sku, name: item.name, type: "price_changed", message: msg });
      }

      /* ── ĐỐI CHIẾU TÊN + THUẾ VỚI HTSOFT (bước chốt cuối) ────────────────
       * meta lấy từ HTsoft thật (đã ghi ngược global ở server). Tên đổi → sửa +
       * cảnh báo (có hiện ở giỏ). Thuế đổi → sửa item.tax + cảnh báo (KHÔNG hiện
       * ở giỏ nhưng vẫn báo), để màn gửi thuế/hoá đơn lấy chuẩn. Giá tiền khách
       * trả không đổi (thuế chỉ là phần kê khai). */
      const meta = (this._htsoftMetaCache || {})[sku];
      if (meta && typeof meta === "object") {
        // Cờ "đã đổi" do SERVER tính (so HTsoft với global bên mình) — chuẩn cả
        // trường hợp KCT ↔ 0% (cùng %). Vẫn áp giá trị HTsoft vào giỏ cho hoá đơn.
        const oldName = String(item.name || "").trim();
        const oldTaxLabel = item.tax != null ? `${Number(item.tax) || 0}%` : "?";
        if (meta.name_changed && String(meta.name || "").trim()) {
          const hName = String(meta.name).trim();
          const msg = `Tên: "${oldName}" → "${hName}"`;
          notes.push(msg);
          report.changes.push({ sku, name: hName, type: "name_changed", message: msg });
          item.name = hName;
        }
        if (meta.name && String(meta.name).trim()) {
          item.name = String(meta.name).trim(); // đồng bộ tên kể cả khi cờ không bật
        }
        if (meta.tax_changed) {
          const newLabel = Number(meta.is_kct) === 1 ? "KCT" : `${Number(meta.tax) || 0}%`;
          const msg = `Thuế ${oldTaxLabel} → ${newLabel}`;
          notes.push(msg);
          report.changes.push({ sku, name: item.name, type: "tax_changed", message: msg });
        }
        // Luôn áp thuế HTsoft vào giỏ (is_kct đọc lại từ global lúc chốt đơn).
        item.tax = Number(meta.tax) || 0;
        item.taxMissing = false;
      }

      // Dấu ↻ trên dòng + tooltip nói rõ vừa đổi gì. Không có gì đổi thì xoá
      // dấu cũ để nhân viên không hiểu nhầm là vẫn đang lệch.
      item._syncNote = notes.length > 0 ? notes.join(" · ") : "";
    }
  },

  /**
   * Tự bỏ khỏi giỏ các mã HTsoft quy định KHÔNG ĐƯỢC BÁN (MATHANG.MHTID = 5 —
   * vật tư chỉ nhập, chỉ dùng xuất điều chỉnh). HTsoft sẽ từ chối cả hóa đơn
   * (sp_InsertBANCTHOADON) nên không có lý do giữ lại; ghi vào report.changes
   * để modal/toast báo rõ cho thu ngân.
   */
  _dropNotForSaleLines(tab, stockMap, report) {
    if (!tab || !Array.isArray(tab.cart)) return;
    const isNoSale = (it) => Number(stockMap?.[String(it?.sku || "").trim()]?.htsoft_type) === 5;
    const dropped = tab.cart.filter((it) => it && isNoSale(it));
    if (dropped.length === 0) return;

    const giftKeys = dropped
      .filter((it) => it.promotionGiftShadow && it.promoGiftKey)
      .map((it) => String(it.promoGiftKey));
    if (giftKeys.length > 0) {
      const nextEnabled = { ...(this.manualGiftEnabled || {}) };
      giftKeys.forEach((key) => { nextEnabled[key] = false; });
      this.manualGiftEnabled = nextEnabled;
    }

    tab.cart = tab.cart.filter((it) => !(it && isNoSale(it)));
    const seen = new Set();
    dropped.forEach((it) => {
      const sku = String(it.sku || "").trim();
      if (seen.has(sku)) return;
      seen.add(sku);
      report.changes.push({
        sku,
        name: it.name,
        type: "not_for_sale",
        message: "Hệ thống quy định không được bán (chỉ dùng xuất điều chỉnh) — đã tự bỏ khỏi giỏ",
      });
    });
  },

  /**
   * KIỂM TỔNG THEO MÃ HÀNG — cộng MỌI dòng cùng mã trong hoá đơn (dòng bán +
   * dòng QUÀ) theo đơn vị nhỏ nhất rồi so với tồn vừa hỏi server.
   *
   * _verifyLine xét từng dòng; phần "dòng khác cùng hoá đơn" dựa vào
   * getUsedQuantityForProduct() — hàm đó đếm theo productId + lotBarcodes nên
   * BỎ SÓT dòng quà tặng. Vụ 211132001 Phố Lu: bán 8 vỉ (32 hộp) + tặng 2 hộp
   * cùng mã, tồn 33 → mỗi dòng tự "đủ", cộng lại xuất âm 1 hộp.
   * Không tốn thêm request (dùng stockMap có sẵn). Server còn chốt lần cuối.
   */
  _verifySkuTotals(tab, stockMap, report) {
    if (!tab || !Array.isArray(tab.cart)) return;
    const totals = {};
    const names = {};
    tab.cart.forEach((it) => {
      const sku = String(it?.sku || "").trim();
      if (!sku) return;
      totals[sku] = (totals[sku] || 0) + Number(this._verifyBaseQty(it) || 0);
      if (!names[sku]) names[sku] = it.name;
    });
    Object.keys(totals).forEach((sku) => {
      const info = stockMap?.[sku];
      if (!info || info.stock_skipped) return;
      const stock = Number(info.qty || 0);
      const need = totals[sku];
      if (need <= stock + 0.0005) return;
      // Đã có blocker cho mã này ở _verifyLine thì thôi, khỏi báo trùng.
      if (report.blockers.some((b) => String(b.sku) === sku)) return;
      const msg = `Tổng cả hoá đơn (gồm hàng tặng cùng mã) cần ${need}, tồn chỉ còn ${Math.max(0, stock)} — giảm số lượng hoặc bỏ bớt quà`;
      const line = tab.cart.find((it) => String(it?.sku || "").trim() === sku) || { name: names[sku] };
      line._syncNote = msg;
      line._syncBlocked = true;
      report.blockers.push({ ...this._verifyBlocker(line, sku, msg), type: "sku_total_over_stock" });
    });
  },

  /** Hỏi server tồn kho realtime cho danh sách SKU */
  async fetchStockMapForSkus(skus, opts = {}) {
    const formData = new FormData();
    formData.append("action", "tgs_pos_get_stock_for_skus");
    formData.append("skus", JSON.stringify(skus));
    if (opts && opts.skipStock) formData.append("skip_stock", "1");
    formData.append(
      "nonce",
      window.posTailwindConfig?.tgsNonce || window.posTailwindConfig?.nonce || "",
    );

    const res = await fetch(
      window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
      { method: "POST", body: formData },
    );
    const data = await res.json();
    return (data?.success && data.data?.inventory) ? data.data.inventory : {};
  },

  /* ── Trợ giúp nội bộ ─────────────────────────────────────────────────── */

  /** Giá của trọn 1 ĐVT đang chọn */
  _verifyUnitPrice(item) {
    if (typeof this.getDisplayPriceByUnit === "function") {
      return Number(this.getDisplayPriceByUnit(item) || 0);
    }
    const ratio = Number(item?.selectedSaleUnitRatio || 1) || 1;
    return Number(item?.price || 0) * ratio;
  },

  _verifyMoney(n) {
    return Number(n || 0).toLocaleString("vi-VN") + "đ";
  },

  /** Số lượng (đơn vị gốc) của chính dòng đang xét */
  _verifyBaseQty(item) {
    return typeof this.getItemBaseQty === "function"
      ? this.getItemBaseQty(item)
      : Number(item?.qty || 0);
  },

  /**
   * Mã hàng này đang bị NHỮNG AI chiếm mất tồn, ngoài chính dòng đang xét.
   *
   * Tách làm hai vì lời cảnh báo cho thu ngân khác hẳn nhau:
   *   • hoá đơn khác giữ  → sang hoá đơn kia mà xử lý
   *   • dòng khác cùng hoá đơn này giữ → xoá bớt ngay tại đây
   *
   * Gộp chung lại rồi báo "Hết hàng" là nói sai: kho vẫn còn hàng, chỉ là
   * chính hoá đơn này đang đòi nhiều hơn số còn.
   */
  _verifyUsedElsewhere(item) {
    const empty = { otherTabs: 0, sameTabOtherLines: 0, total: 0 };
    if (typeof this.getUsedQuantityForProduct !== "function") return empty;

    const pid = item.tgsProductId || item.productId;
    if (!pid) return empty;

    const currentBaseQty = typeof this.getItemBaseQty === "function"
      ? this.getItemBaseQty(item)
      : Number(item.qty || 0);

    const usedEverywhere = this.getUsedQuantityForProduct(pid);
    const otherTabs = typeof this.getOtherTabsHoldingBaseQty === "function"
      ? this.getOtherTabsHoldingBaseQty(item)
      : 0;

    const sameTabOtherLines = Math.max(
      0,
      usedEverywhere - otherTabs - currentBaseQty,
    );

    return {
      otherTabs: Math.max(0, otherTabs),
      sameTabOtherLines,
      total: Math.max(0, otherTabs) + sameTabOtherLines,
    };
  },

  /** Giữ tên cũ cho các chỗ khác đang gọi */
  _verifyUsedInOtherTabs(item) {
    return this._verifyUsedElsewhere(item).total;
  },

  /**
   * Chọn ĐVT lớn nhất mà tồn hiện tại vẫn bán được ít nhất 1 đơn vị.
   * Không có thì lấy ĐVT nhỏ nhất (tỷ lệ 1).
   */
  _verifyPickSellableUnit(configs, available) {
    const list = (Array.isArray(configs) ? configs : [])
      .filter((c) => Number(c?.ratio || 0) > 0)
      .sort((a, b) => Number(b.ratio) - Number(a.ratio));

    const fit = list.find((c) => Number(c.ratio) <= available);
    if (fit) return fit;

    return list.find((c) => Number(c.ratio) === 1) || list[list.length - 1] || null;
  },

  /** Gán ĐVT mới cho dòng giỏ (kèm tính lại giá theo ĐVT đó) */
  _verifyApplyUnit(item, cfg) {
    if (!cfg) return;
    item.selectedSaleUnit = String(cfg.unit || item.selectedSaleUnit || "");
    item.selectedSaleUnitRatio = Number(cfg.ratio || 1) || 1;
    item.baseUnitPriceAfterTax = 0;
    item.baseUnitPriceBeforeTax = 0;
    if (typeof this.applySaleUnitPricing === "function") {
      this.applySaleUnitPricing(item, cfg);
    }
  },

  /**
   * Đặt lại số lượng (theo đơn vị nhỏ nhất) cho dòng KHÔNG tracking.
   * Hàng tracking gắn với mã lô đã quét — không tự ý đụng vào.
   */
  _verifySetBaseQty(item, newBaseQty) {
    if (item.isTracking) return;

    if (!Array.isArray(item.lotBarcodes)) {
      item.lotBarcodes = [];
    }

    const current = item.lotBarcodes.length;
    if (newBaseQty === current) return;

    if (newBaseQty < current) {
      item.lotBarcodes.splice(newBaseQty);
    } else {
      const pid = item.tgsProductId || item.productId || "X";
      for (let i = current; i < newBaseQty; i++) {
        item.lotBarcodes.push(
          `NO_TRACK_${pid}_${Date.now()}_${Math.random().toString(36).substr(2, 9)}`,
        );
      }
    }
    item.qty = item.lotBarcodes.length;
  },

  /* ── Modal báo kết quả ───────────────────────────────────────────────── */

  closeCartVerifyModal() {
    this.showCartVerifyModal = false;
  },

  /** Bấm "Đã hiểu" ở modal: bỏ dòng hết hàng rồi cho bán tiếp */
  /*
   * Blocker phải mang theo khoá quà khuyến mãi của dòng.
   *
   * Dòng quà trong giỏ chỉ là BÓNG của trạng thái manualGiftEnabled /
   * manualGiftQty — checkPromotions() dựng lại giỏ từ hai map đó. Nên muốn bỏ
   * một dòng quà thì phải tắt cái khoá sinh ra nó, xoá mỗi dòng là vô nghĩa.
   */
  _verifyBlocker(item, sku, message) {
    return {
      sku,
      name: item.name,
      type: "out_of_stock",
      message,
      isGiftShadow: !!item?.promotionGiftShadow,
      promoGiftKey: String(item?.promoGiftKey || ""),
    };
  },

  /*
   * Gom các dòng chặn trùng nhau lại để hiện cho gọn.
   *
   * Một mặt hàng có thể nằm trong giỏ thành NHIỀU dòng: mỗi chương trình
   * khuyến mãi tặng cùng một món quà là một dòng riêng (khoá promoId_productId).
   * Bốn chương trình cùng tặng hộp yến thì modal hiện bốn dòng chữ giống hệt
   * nhau — tester nhìn tưởng phần mềm lặp lỗi, chứ thật ra là bốn dòng thật.
   *
   * Gom theo SKU + nội dung cảnh báo, rồi ghi "×4" cho rõ.
   */
  getCartVerifyBlockerGroups() {
    const blockers = this.cartVerifyReport?.blockers || [];
    const groups = [];
    const index = new Map();

    blockers.forEach((b) => {
      const key = String(b.sku || "") + "|" + String(b.message || "");
      if (index.has(key)) {
        index.get(key).count += 1;
        return;
      }
      const group = { ...b, count: 1 };
      index.set(key, group);
      groups.push(group);
    });

    return groups;
  },

  removeBlockedCartLines() {
    const tab = typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null;
    const report = this.cartVerifyReport;
    if (!tab || !report || report.blockers.length === 0) {
      this.showCartVerifyModal = false;
      return;
    }

    const blockedSkus = new Set(report.blockers.map((b) => String(b.sku)));

    /*
     * TẮT KHOÁ QUÀ TRƯỚC, XOÁ DÒNG SAU.
     *
     * Dòng quà khuyến mãi trong giỏ chỉ là bóng của manualGiftEnabled[key].
     * Bản trước chỉ lọc tab.cart rồi gọi checkPromotions() — mà hàm đó kết thúc
     * bằng syncPromotionGiftCartItems(), thấy khoá vẫn đang bật liền đẩy y
     * nguyên dòng quà trở lại. Thu ngân bấm "Bỏ hàng hết tồn khỏi giỏ" bao
     * nhiêu lần cũng vô ích, món quà hết tồn cứ nhảy vào và bill không bao giờ
     * thanh toán được. Đúng lỗi tester bắt được.
     */
    const blockedGiftKeys = report.blockers
      .filter((b) => b.isGiftShadow && b.promoGiftKey)
      .map((b) => String(b.promoGiftKey));

    if (blockedGiftKeys.length > 0) {
      const nextEnabled = { ...(this.manualGiftEnabled || {}) };
      blockedGiftKeys.forEach((key) => {
        nextEnabled[key] = false;
      });
      this.manualGiftEnabled = nextEnabled;
    }

    tab.cart = tab.cart.filter((it) => {
      if (it?.promotionGiftShadow) {
        // Quà: chỉ bỏ đúng dòng của khoá bị chặn, không đụng quà khác cùng SKU
        return !blockedGiftKeys.includes(String(it.promoGiftKey || ""));
      }
      return !blockedSkus.has(String(it.sku || ""));
    });

    if (typeof this.updateChange === "function") this.updateChange();
    if (typeof this.queueCartStateSave === "function") this.queueCartStateSave();
    if (typeof this.checkPromotions === "function") this.checkPromotions();

    this._lastCartVerifyBlocked = false;
    this.showCartVerifyModal = false;

    if (typeof this.showToast === "function") {
      const removed = blockedSkus.size + blockedGiftKeys.length;
      this.showToast("info", `Đã bỏ ${removed} mặt hàng hết tồn khỏi giỏ`);
    }
  },
};
