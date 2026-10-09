window.posExchangeReturnMethods = {
  createExchangeReturnState() {
    /*
     * Chỉ còn đúng những gì luồng đối trừ dùng.
     *
     * Modal "Hoàn hàng / đổi hàng" cũ mang theo cả bộ chọn đơn, danh sách hàng,
     * bản nháp lưu theo tab… Modal đó đã gỡ, nên giữ lại các ô đó chỉ khiến
     * người đọc sau tưởng chúng còn dùng rồi đi tìm chỗ ghi vào.
     */
    return {
      /*
       * Phiếu hoàn mà hoá đơn đang mở sẽ ĐỐI TRỪ vào.
       *
       * null = bán hàng bình thường. Có giá trị = lúc thanh toán sẽ gọi
       * tgs_pos_exchange_commit (một phiếu hoàn + một phiếu bán mới) thay vì
       * tgs_pos_save_order.
       *
       * { saleLedgerId, exportLedgerId, saleCode, returnItems, refundTotal, reason }
       */
      pending: null,
    };
  },

  /*
   * ═══════════════════════════════════════════════════════════════════════
   * ĐỐI TRỪ: HOÀN TRƯỚC, RỒI BÁN TIẾP TRÊN CHÍNH MÀN BÁN HÀNG
   * ═══════════════════════════════════════════════════════════════════════
   *
   * Bản cũ nhét cả việc bán hàng vào một bảng con trong modal đổi hàng: không
   * tìm được sản phẩm, không chạy khuyến mãi, không giống gì màn bán thật.
   * Nhân viên phải học hai cách bán khác nhau cho cùng một việc.
   *
   * Nay: chọn hàng hoàn ở màn xem lại bill → POS ghi nhớ phiếu hoàn đó → bán
   * hàng BÌNH THƯỜNG trên giỏ thật → lúc thanh toán mới gộp lại thành một lần
   * gọi. Dải đối trừ luôn hiện để biết rốt cuộc thu thêm hay trả lại bao nhiêu.
   *
   * Dưới DB vẫn là hai phiếu tách bạch — phiếu hoàn và phiếu bán mới — vì hoá
   * đơn thuế của hai loại đi hai đường: điều chỉnh thì cần phiếu bán gốc làm
   * cha, bán mới thì không.
   */

  hasPendingExchangeReturn() {
    return !!(this.exchangeReturn && this.exchangeReturn.pending);
  },

  pendingExchangeSaleCode() {
    return String(this.exchangeReturn?.pending?.saleCode || "");
  },

  getPendingExchangeRefundTotal() {
    return Math.max(0, Math.round(Number(this.exchangeReturn?.pending?.refundTotal || 0)));
  },

  /** Dương = khách trả thêm, âm = shop trả lại khách */
  getPendingExchangeDifference() {
    if (!this.hasPendingExchangeReturn()) return 0;
    return Math.round(this.getTotalWithTax() || 0) - this.getPendingExchangeRefundTotal();
  },

  /**
   * Tên hình thức đang áp dụng cho PHẦN CHÊNH — hộp xác nhận đối trừ và dải
   * đối trừ dùng để nói rõ "thu thêm qua gì", không còn hardcode "tiền mặt"
   * như trước (giờ có thể là một cổng QR hoặc Đa hình thức thanh toán).
   */
  getExchangeExtraMethodLabel() {
    const method = String(this.paymentMethod || "cash");
    if (method === "split") return "Đa hình thức thanh toán";
    if (method === "cash") return "Tiền mặt";

    const gateway = (this.wooGateways || []).find((item) => item?.id === method);
    if (gateway) return String(gateway.title || gateway.name || "QR VTB CT");

    return typeof this.getPaymentMethodText === "function"
      ? this.getPaymentMethodText(method)
      : method;
  },

  /*
   * Luồng đối trừ CHỈ nhận thu thêm hoặc thu đủ — không có chuyện trả lại tiền
   * mặt cho khách. Phiếu hoàn chi tiền mặt và phiếu bán mới thu tiền mặt được
   * ghi RIÊNG (xem confirmExchangeCheckout), nên "trả lại khách" ở đây thực ra
   * là đưa tiền mặt ra hai lần cho cùng một lượt khách — không phải nghiệp vụ
   * shop làm. Hàng bán mới không đủ bù phiếu hoàn thì bắt bổ sung thêm hàng,
   * hoặc bỏ phần hoàn để huỷ.
   */
  hasExchangeRefundShortfall() {
    return this.hasPendingExchangeReturn() && this.getPendingExchangeDifference() < 0;
  },

  /** Màn xem lại bill gửi sang: bắt đầu một hoá đơn đối trừ */
  startPendingExchangeReturn(payload) {
    const saleLedgerId = Number(payload?.saleLedgerId || 0);
    const returnItems = Array.isArray(payload?.returnItems) ? payload.returnItems : [];

    if (saleLedgerId <= 0 || returnItems.length === 0) {
      this.showToast?.("warning", "Chưa chọn dòng hàng nào để hoàn.");
      return;
    }

    if (!this.exchangeReturn) {
      this.exchangeReturn = this.createExchangeReturnState();
    }

    this.exchangeReturn.pending = {
      saleLedgerId,
      exportLedgerId: Number(payload?.exportLedgerId || 0),
      saleCode: String(payload?.saleCode || ""),
      returnItems,
      refundTotal: Math.max(0, Math.round(Number(payload?.refundTotal || 0))),
      reason: String(payload?.reason || "").trim(),
    };

    /*
     * ─── NẠP SẴN KHÁCH CỦA PHIẾU BÁN GỐC ────────────────────────────────
     *
     * Bước chọn hàng hoàn đã hiện rõ "Khách hàng: <tên> · <sđt>", nên bắt
     * nhân viên gõ lại đúng số đó ở màn bán hàng là thừa. Tệ hơn: quên gõ thì
     * phiếu bán mới thành khách lẻ — mất luôn tin ZNS của lần đổi này, mà
     * không có gì báo.
     *
     * Dùng chung đường của nút "Bán tiếp" (applySellNextCustomer) chứ không
     * gán thẳng selectedCustomer: đường đó còn tra lại hồ sơ trên server để
     * lấy mã KH, điểm tích luỹ, công nợ — hai trường tên/SĐT ở đây không đủ.
     *
     * Nhân viên vẫn đổi sang khách khác được như bình thường; đổi thì cả phiếu
     * bán mới lẫn ZNS đều theo khách mới.
     */
    const returnedPhone = String(payload?.customer?.phone || "").trim();
    const currentPhone = String(this.selectedCustomer?.phone || "").trim();

    // Khách lẻ (không SĐT) thì bỏ qua, và đang đúng khách rồi thì khỏi tra lại
    if (returnedPhone !== "" && returnedPhone !== currentPhone) {
      this.applySellNextCustomer?.({
        phone: returnedPhone,
        name: String(payload?.customer?.name || "").trim(),
      });
    }

    this.showToast?.(
      "success",
      `Đã ghi nhận hoàn ${this.formatNumber(this.getPendingExchangeRefundTotal())}đ. `
        + "Chọn hàng bán mới rồi bấm Thanh toán như bình thường.",
    );
  },

  /**
   * Mở hộp xác nhận đổi trả.
   *
   * Không đi qua nút Thanh toán thường vì luồng đó còn chọn hình thức trả, thu
   * tiền, QR, chia nhiều phương thức — đối trừ thì luôn tiền mặt và số tiền đã
   * chốt sẵn từ hai phiếu.
   */
  openExchangeConfirmModal() {
    if (!this.hasPendingExchangeReturn()) {
      this.showToast?.("warning", "Hoá đơn này không có phiếu hoàn nào để đối trừ tiền.");
      return;
    }

    if (!Array.isArray(this.getCurrentTab()?.cart) || this.getCurrentTab().cart.length === 0) {
      this.showToast?.(
        "warning",
        "Chưa có hàng bán mới. Chọn hàng để bán, hoặc bấm 'Bỏ phần hoàn' để huỷ.",
      );
      return;
    }

    // Chốt chặn thật: nút đã :disabled ở HTML, nhưng phím Enter và luồng bán
    // tiếp trên mobile đều gọi thẳng hàm này nên vẫn phải chặn lại ở đây.
    if (this.hasExchangeRefundShortfall()) {
      this.showToast?.(
        "warning",
        "Hàng bán mới (" + this.formatNumber(this.getTotalWithTax()) + "đ) chưa đủ bù phiếu hoàn ("
          + this.formatNumber(this.getPendingExchangeRefundTotal())
          + "đ). Chọn thêm hàng cho đủ, hoặc bấm 'Bỏ phần hoàn' để huỷ.",
      );
      return;
    }

    this.showExchangeConfirmModal = true;
  },

  /**
   * Chốt: phiếu bán mới ra ÍT NHẤT 2 phiếu thu.
   *
   *   1. Phiếu đối trừ — tiền mặt, đúng bằng tiền phiếu hoàn. Server tự chèn
   *      (xem commit_pos_sale()), không phải chọn hay nhập gì ở đây.
   *   2. Phiếu phần chênh (chỉ có khi đơn dư tiền) — theo ĐÚNG hình thức
   *      đang chọn ở ô "HÌNH THỨC TT": tiền mặt thu ngay, một cổng QR thì
   *      quét mã (đợi xác nhận mới ghi sổ CẢ HAI phiếu — không có công nợ ở
   *      luồng này), Đa HTTT thì mở đúng bảng chia đang dùng cho bán thường,
   *      chỉ khác tổng cần chia là PHẦN CHÊNH (xem getSplitTargetTotal()).
   *
   * Không còn ép tiền mặt/ép tổng đơn như trước — hình thức nhân viên chọn
   * trước khi bấm nút này là hình thức thật sự được dùng cho phần chênh.
   */
  async confirmExchangeCheckout() {
    if (!this.hasPendingExchangeReturn()) return;
    if (typeof this.hasExchangeRefundShortfall === "function" && this.hasExchangeRefundShortfall()) {
      return;
    }

    this.showExchangeConfirmModal = false;

    /*
     * ĐI QUA submitOrder(), KHÔNG gọi thẳng processSubmitOrder().
     *
     * submitOrder() còn làm hai việc mà đơn nào cũng cần: kiểm mã hàng đã khai
     * thuế suất chưa, và đối chiếu lại tồn/giá với server (force). Gọi tắt là
     * hoá đơn đối trừ thành loại đơn duy nhất không được kiểm — mà nó lại là
     * loại đụng vào kho hai chiều cùng lúc. submitOrder() tự biết cách xử lý
     * tiền mặt/QR/Đa HTTT cho phần chênh (xem chú thích trong đó).
     *
     * Cờ dưới đây mở cổng chặn ở đầu submitOrder(), vì chính cổng đó vừa kéo
     * ta về hộp xác nhận này. Xoá ngay sau khi xong để hoá đơn sau không lọt.
     */
    this._exchangeCheckoutConfirmed = true;
    try {
      await this.submitOrder();
    } finally {
      this._exchangeCheckoutConfirmed = false;
    }
  },

  cancelPendingExchangeReturn() {
    if (!this.hasPendingExchangeReturn()) return;
    this.exchangeReturn.pending = null;
    this.showToast?.("info", "Đã bỏ phần hoàn. Hoá đơn này giờ là bán hàng bình thường.");
  },


  getExchangeReplacementTotal() {
    return Math.round(this.getTotalWithTax() || 0);
  },


  buildExchangeReplacementProducts() {
    const orderCartItems = Array.isArray(this.getCurrentTab()?.cart) ? this.getCurrentTab().cart : [];
    const displaySaleItems = this.getDisplayCartItems(orderCartItems);
    const products = [];

    for (const item of displaySaleItems) {
      const tgsProductId = item.tgsProductId || item.productId;
      // Quà thuộc dòng hàng nào — y hệt cách pos-order.js khai cho đơn bán thường
      const giftScope = String(
        item.giftScope || item.gift_scope ||
        (item.tgsPosGiftPending ? "order" :
          (item.giftParentSku || item.sourceCartKey || item.promotionGiftSourceCartKey
            ? "line" : "order")),
      ).toLowerCase() === "line" ? "line" : "order";
      const giftParentCartKey = String(
        item.giftParentCartKey || item.parentCartKey || item.sourceCartKey ||
        item.promotionGiftSourceCartKey || "",
      );
      const giftParentProductId = item.giftParentProductId || item.parentProductId || null;
      const giftParentSku = String(item.giftParentSku || item.parentSku || item.buySku || "");
      const giftParentResolution = String(
        item.giftParentResolution || item.parentResolution ||
        (giftScope === "order"
          ? "order"
          : (giftParentCartKey
            ? "source_cart_key"
            : (giftParentProductId ? "parent_product_id" : (giftParentSku ? "buy_sku" : "ambiguous")))),
      );
      const qty = parseFloat(item.qty || 0);
      const saleQty = Math.max(0, Number(this.getDisplayQtyByUnit(item) || 0));
      const saleUnitRatio = Math.max(1, Number(this.getSelectedSaleUnitRatio(item) || 1));
      const saleUnitName = item.selectedSaleUnit || item.baseSaleUnit || item.unit || "";
      const priceWithTax = parseFloat(item.price || 0);
      const taxPct = parseFloat(item.tax || 0);
      const divisor = 1 + taxPct / 100;
      const lineTotalWithTax = Math.round(priceWithTax * qty);
      const lineDiscountWithTax = Math.max(0, Math.round(this.getCartItemPromotionDiscount(item) || 0));
      const finalLineTotalWithTax = Math.max(0, lineTotalWithTax - lineDiscountWithTax);

      let priceBeforeTax = parseFloat(item.priceBeforeTax || item.price_before_tax || 0);
      if (!(priceBeforeTax > 0)) {
        priceBeforeTax = taxPct > 0 ? Math.round(priceWithTax / divisor) : priceWithTax;
      }

      const subtotalNoVatBeforeDiscount = Math.round(priceBeforeTax * qty);
      let subtotalNoVat =
        taxPct > 0 ? Math.max(0, Math.round(finalLineTotalWithTax / divisor)) : finalLineTotalWithTax;
      subtotalNoVat = Math.min(subtotalNoVatBeforeDiscount, subtotalNoVat);
      let taxAmount = Math.max(0, finalLineTotalWithTax - subtotalNoVat);
      if (taxPct <= 0) {
        subtotalNoVat = finalLineTotalWithTax;
        taxAmount = 0;
      }

      const discountAmountBeforeTax = Math.max(0, subtotalNoVatBeforeDiscount - subtotalNoVat);
      const unitDiscountBeforeTax = qty > 0 ? discountAmountBeforeTax / qty : 0;
      const unitPriceAfterDiscount = qty > 0 ? subtotalNoVat / qty : priceBeforeTax;
      const promotionDiscountMeta =
        typeof this.getCartItemPromotionMeta === "function"
          ? this.getCartItemPromotionMeta(item)
          : null;

      products.push({
        product_id: tgsProductId,
        quantity: qty,
        price: priceBeforeTax,
        tax_percent: taxPct,
        tax_amount: taxAmount,
        subtotal_no_vat: subtotalNoVat,
        price_after_discount: unitPriceAfterDiscount,
        discount_type: discountAmountBeforeTax > 0 ? "vnd" : "",
        discount_value: discountAmountBeforeTax > 0 ? unitDiscountBeforeTax : 0,
        discount_amount: discountAmountBeforeTax,
        lot_barcodes: item.lotBarcodes || [],
        note: item.note || "Đổi hàng từ POS",
        is_gift: item.gift_type ? 1 : 0,
        /*
         * CỜ "LOẠI KHỎI HOÁ ĐƠN THUẾ" — phải CÙNG LUẬT với đơn bán thường
         * (pos-order.js). Bản cũ gắn cờ cho MỌI dòng quà của đơn đổi trả, lại
         * không gửi kèm quà thuộc dòng hàng nào → quà khuyến mãi vẫn nằm ở bill
         * chính nhưng bị âm thầm bỏ khỏi hoá đơn thuế (vụ BTAA00003404 Nam
         * Cường 05/10/2026: quà 201031011 mất trên hoá đơn Viettel).
         *
         * Nay: quà khuyến mãi tự động / khuyến mại thủ công / quà kế toán duyệt
         * KHÔNG gắn cờ → nằm ở bill chính thì LÊN hoá đơn. Quà của sữa dưới 24
         * tháng vẫn do MÁY CHỦ tự tách sang bill Z (cần gift_scope + dòng cha
         * bên dưới để máy chủ nhận ra) — xem TGS_POS_Order_Handler.
         */
        is_under24_promo_danger:
          item.gift_type && !item.promotionGiftShadow && !item.isPromotionGiftShadow
            && !item.manualPromotionGift && !item.tgsPosGiftPending ? 1 : 0,
        gift_scope: item.gift_type ? giftScope : "",
        gift_parent_cart_key: item.gift_type ? giftParentCartKey : "",
        gift_parent_product_id: item.gift_type ? giftParentProductId : null,
        gift_parent_sku: item.gift_type ? giftParentSku : "",
        gift_parent_resolution: item.gift_type ? giftParentResolution : "",
        promotion_id: item.promoId || "",
        promotion_type: item.promotionType || item.promoType || "",
        is_manual_gift_pending: item.tgsPosGiftPending ? 1 : 0,
        sku: item.sku || "",
        unit: item.unit || item.baseSaleUnit || "",
        unit_quantity: saleQty,
        unit_ratio: saleUnitRatio,
        unit_name: saleUnitName,
        promotion_discount_meta: promotionDiscountMeta,
      });
    }

    return products;
  },

  /**
   * Chốt một hoá đơn ĐỐI TRỪ.
   *
   * Đi qua ĐÚNG endpoint `tgs_pos_save_order` mà bán hàng thường dùng (không
   * còn `tgs_pos_exchange_commit` riêng) — nhờ vậy toàn bộ máy QR động (đếm
   * ngược, "Tạo mã mới", chờ quét mới ghi sổ) và Đa hình thức thanh toán đã
   * xây cho bán thường TỰ ĐỘNG áp dụng được cho phần chênh, không phải viết
   * lại. Server tự biết đơn này có `pending_exchange` thì tạo phiếu hoàn
   * TRƯỚC rồi mới ghi phiếu bán (xem commit_pos_sale() trong
   * class-tgs-pos-ajax-order.php) — cả hai phiếu chỉ ra đời SAU KHI phần
   * chênh (nếu có) đã thanh toán xong, y hệt một đơn QR thường.
   *
   * Trả về NGUYÊN VẸN { success, data } từ server — cùng hình dạng
   * saveOrderToServer() trả cho đơn thường, để processSubmitOrder() không
   * cần biết mình đang đi nhánh nào (mở modal QR, xoá giỏ… đều dùng chung).
   */
  async submitExchangeReturn() {
    const pending = this.exchangeReturn?.pending;
    if (!pending) {
      return { success: false, message: "Không còn phiếu hoàn nào để đối trừ." };
    }

    const replacementProducts = this.buildExchangeReplacementProducts();
    const replacementTotal = this.getExchangeReplacementTotal();
    const orderCartItems = Array.isArray(this.getCurrentTab()?.cart) ? this.getCurrentTab().cart : [];
    const orderCustomer = this.hasIdentifiedCustomer()
      ? this.normalizeCustomer(this.selectedCustomer)
      : null;
    const effectiveGiftProducts = this.getEffectiveGiftProducts();
    const effectiveAppliedPromotions = this.getEffectiveAppliedPromotions(
      this.appliedPromotions,
      effectiveGiftProducts,
    );
    const checkoutToken = this.getCurrentInvoiceMeta?.()?.checkoutToken || "";

    const formData = new FormData();
    formData.append("action", "tgs_pos_save_order");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");
    formData.append("items", JSON.stringify(orderCartItems));
    formData.append("products", JSON.stringify(replacementProducts));
    formData.append("total", replacementTotal);
    formData.append("payment_method", this.paymentMethod || "cash");
    formData.append("cash", this.cash || 0);
    formData.append("change", this.change || 0);
    formData.append("customer_cash_given", this.customerCashGiven || 0);
    formData.append("customer_cash_change", this.customerCashChange || 0);
    formData.append("receipt_no", this.receiptNo || "");
    formData.append("customer_id", orderCustomer?.id || "");
    formData.append("tgs_person_id", orderCustomer?.tgs_person_id || orderCustomer?.id || "");
    formData.append("customer_phone", orderCustomer?.phone || "");
    formData.append("customer_name", orderCustomer?.name || "");
    formData.append("customer_email", orderCustomer?.email || "");
    formData.append("customer_address", orderCustomer?.address || "");
    formData.append(
      "customer_tax_code",
      orderCustomer?.tax_code || orderCustomer?.local_ledger_person_tax_code || "",
    );
    formData.append("checkout_token", checkoutToken);
    formData.append(
      "order_note",
      this.orderNote || `Đối trừ phiếu hoàn của đơn ${pending.saleCode || pending.saleLedgerId}`,
    );
    formData.append("sale_source", this.getCurrentInvoiceMeta?.()?.saleSource || "");
    formData.append("export_reason", this.getCurrentInvoiceMeta?.()?.exportReason || "");
    formData.append("applied_promotions", JSON.stringify(effectiveAppliedPromotions));
    formData.append("discount", this.calculatePromotionDiscountTotal(effectiveAppliedPromotions) || 0);

    if (this.isSplitPayment && Array.isArray(this.splitPayments) && this.splitPayments.length > 0) {
      formData.append("is_split_payment", "1");
      formData.append(
        "split_payments",
        JSON.stringify(
          this.splitPayments
            .filter((row) => Number(row?.amount || 0) > 0)
            .map((row) => ({ method: row.method, amount: Number(row.amount || 0), label: row.label })),
        ),
      );
    }

    /*
     * Số tiền hoàn "quoted_refund" chỉ để server ĐỊNH KÍCH THƯỚC mã QR cho
     * phần chênh trước khi phiếu hoàn thật sự tồn tại — số ghi sổ cuối cùng
     * luôn lấy từ chính phiếu hoàn vừa tạo (total_return_amount), không lấy
     * số này. Lệch một hai đồng do làm tròn không chặn đơn, chỉ ghi log.
     */
    formData.append(
      "pending_exchange",
      JSON.stringify({
        sale_ledger_id: pending.saleLedgerId,
        export_ledger_id: pending.exportLedgerId || 0,
        return_items: pending.returnItems,
        reason: pending.reason || "Hoàn đối trừ với phiếu bán mới tại POS",
        quoted_refund: this.getPendingExchangeRefundTotal(),
      }),
    );

    try {
      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        { method: "POST", body: formData },
      );
      const result = await response.json();

      /*
       * Chờ quét QR thì phiếu hoàn CHƯA tồn tại — giữ nguyên `pending` để
       * còn "Bỏ phần hoàn" được, và để lỡ tạo QR thất bại thì thử lại đúng
       * cùng phiếu hoàn đó thay vì mất dấu. Chỉ xoá khi đã thực sự ghi sổ
       * (không yêu cầu QR nữa) hoặc server báo lỗi hẳn.
       */
      if (result?.success && !result?.data?.requires_qr_payment) {
        this.exchangeReturn.pending = null;
      }

      return result;
    } catch (error) {
      return {
        success: false,
        message: error?.message || "Không gọi được máy chủ để chốt đối trừ.",
      };
    }
  },
};
