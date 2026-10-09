/**
 * POS Payment Module - Payment methods, cash, QR, WooCommerce gateways
 */
window.posPaymentMethods = {
  addCash(amount) {
    this.cash = (this.cash || 0) + amount;
    this.updateChange();
  },

  updateCash(value) {
    this.cash = parseFloat(String(value).replace(/[^0-9]/g, "")) || 0;
    this.updateChange();
  },

  updateChange() {
    this.change = this.cash - this.getTotalWithTax();
  },

  getPaymentMethodSuggestionText() {
    const tab = typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null;
    const hint = String(tab?.htSoftPaymentHint || this.htSoftImportCustomer?.payment_hint || "").trim();
    return hint;
  },

  canSubmit() {
    const tab = this.getCurrentTab();
    const subtotal = this.getTotalPrice();
    // Allow zero-value orders (e.g. free items), but still block invalid negative totals.
    if (tab.cart.length === 0 || subtotal < 0) return false;

    // Kiểm tra quà tặng tracking bằng trạng thái đã chuẩn hóa trong gift object,
    // tránh suy luận lại từ cart/search có thể gây false disable.
    const gifts = this.getGiftProducts();
    for (const gift of gifts) {
      const stockQty = parseInt(gift?.stockQty, 10);
      const shouldAutoSkipUnavailable =
        gift?.autoSkipOutOfStock === true &&
        (!gift?.productId || (Number.isFinite(stockQty) && stockQty <= 0));
      if (shouldAutoSkipUnavailable) {
        continue;
      }

      const isTrackingGift =
        gift?.isTracking === true ||
        gift?.isTracking === 1 ||
        gift?.isTracking === "1";
      if (isTrackingGift) {
        const selectedLots = this.getGiftProductLots(gift);
        const requiredQty = parseInt(gift?.quantity, 10) || 0;
        if (selectedLots.length < requiredQty) {
          return false;
        }
      }
    }

    // Validate points redemption
    if (this.selectedRewards && this.selectedRewards.length > 0) {
      const pointsNeeded = this.selectedRewards.reduce(
        (sum, r) => sum + r.points,
        0,
      );
      if (pointsNeeded > this.customerPoints) {
        return false;
      }
    }

    // Validate split payment
    if (
      typeof this.isSplitPaymentValid === "function" &&
      !this.isSplitPaymentValid()
    ) {
      return false;
    }

    // Đồng bộ điều kiện với UI warning của cart.
    if (typeof this.hasIncompleteTrackingItems === "function" && this.hasIncompleteTrackingItems()) {
      return false;
    }

    return true;
  },

  async loadPaymentGateways() {
    this.isLoadingGateways = true;

    try {
      const formData = new FormData();
      formData.append("action", "tgs_pos_get_payment_gateways");
      formData.append("nonce", window.posTailwindConfig?.nonce || "");

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        { method: "POST", body: formData },
      );

      const rawText = await response.text();
      const jsonStart = rawText.indexOf("{");
      if (jsonStart < 0) {
        throw new Error("Phản hồi không hợp lệ khi tải cổng thanh toán.");
      }
      const data = JSON.parse(rawText.slice(jsonStart));

      if (data.success) {
        this.wooGateways = data.data || [];
      }
    } catch (error) {
      console.error("Error loading payment gateways:", error);
    } finally {
      this.isLoadingGateways = false;
    }
  },

  selectWooGateway(gateway) {
    this.paymentMethod = gateway.id;
    this.selectedGateway = gateway;
  },

  isQrPaymentMethod(method = "") {
    return (
      typeof method === "string" &&
      method.startsWith("ttck_up_")
    );
  },

  handleCompactPaymentMethodChange() {
    this.updateCurrentInvoiceMeta("paymentMethod", this.paymentMethod);

    if (this.showQRModal) {
      this.closeQRModal();
    }

    if (this.paymentMethod !== "split") {
      if (typeof this.clearSplitPaymentState === "function") {
        this.clearSplitPaymentState();
      } else {
        this.isSplitPayment = false;
        this.splitPayments = [];
      }
    } else if (typeof this.restoreSplitPaymentStateFromTab === "function") {
      this.restoreSplitPaymentStateFromTab();
    }

    this.selectedGateway = this.isQrPaymentMethod(this.paymentMethod)
      ? (this.wooGateways || []).find((item) => item.id === this.paymentMethod) || null
      : null;
  },

  openCompactGatewayQrPreview(method = "") {
    const gateway =
      (this.wooGateways || []).find((item) => item.id === method) || null;

    if (!gateway) {
      this.showToast("warning", "Không tìm thấy cấu hình quét mã.");
      return;
    }

    const amount = Number(this.getTotalWithTax() || 0);
    if (!(amount > 0)) {
      this.showToast("warning", "Cần có tiền hàng trước khi tạo mã QR.");
      return;
    }

    const memo = this.buildQrMemo();

    this.qrModalMode = "payment";
    this.selectedGateway = gateway;
    this.qrGatewayInfo = {
      amount,
      account_number: this.bankInfo?.accountNo || "",
      account_name: this.bankInfo?.accountName || "",
      content: memo,
    };
    this.qrOrderId = null;
    this.qrSaleLedgerId = this.lastOrderInfo?.order_id || 0;
    this.generateQRCode({ amount, memo });
    this.showQRModal = true;
    this.armQrCountdown({});
  },

  generateQRCode(options = {}) {
    if (!this.bankInfo) return;

    const amount =
      Number(options.amount ?? this.getReceiptTotalWithTax() ?? 0) || 0;
    const bankId = this.bankInfo.bankId || "";
    const accountNo = this.bankInfo.accountNo || "";
    const accountName = this.bankInfo.accountName || "";
    const template = "compact2";
    const memo = String(options.memo || this.buildQrMemo());

    /*
     * Giữ lại ĐÚNG chuỗi đã nhét vào mã QR để màn hình hiện lại nó.
     *
     * Trước đây khối "Nội dung CK" hiện `receiptNo`, còn mã QR mang một chuỗi
     * khác — nay mã còn sinh ngẫu nhiên nên hai bên lệch hẳn. Thu ngân đọc
     * nội dung trên màn để đối soát tay mà đọc ra chuỗi không có trong sao kê
     * thì còn tệ hơn không hiện gì.
     */
    this.qrLastMemo = memo;

    this.qrImageUrl = `https://img.vietqr.io/image/${bankId}-${accountNo}-${template}.png?amount=${amount}&addInfo=${encodeURIComponent(
      memo,
    )}&accountName=${encodeURIComponent(accountName)}`;
  },

  openSplitTransferQr(row) {
    const amount = Number(row?.amount || 0);
    if (!(amount > 0)) {
      this.showToast("warning", "Cần nhập số tiền chuyển khoản trước khi tạo QR.");
      return;
    }

    const memo = this.buildQrMemo();
    this.qrModalMode = "split_preview";
    this.qrPreviewAmount = amount;
    this.qrPreviewMemo = memo;
    this.qrPreviewTitle = row?.label || "QR VTB CT";
    this.selectedGateway = null;
    this.qrGatewayInfo = null;
    this.qrOrderId = null;
    this.qrSaleLedgerId = null;
    this.generateQRCode({ amount, memo });
    this.showQRModal = true;
    this.armQrCountdown({});
  },

  async printCurrentQrCode() {
    if (!this.qrImageUrl) {
      this.showToast("warning", "Chưa có mã QR để in.");
      return false;
    }

    const amount =
      Number(
        this.qrModalMode === "split_preview"
          ? this.qrPreviewAmount
          : this.qrGatewayInfo?.amount || this.getTotalWithTax() || 0,
      ) || 0;
    const title =
      this.qrModalMode === "split_preview"
        ? this.qrPreviewTitle || "Mã QR chuyển khoản"
        : this.selectedGateway?.title || "Mã QR thanh toán";
    const memo =
      this.qrModalMode === "split_preview"
        ? this.qrPreviewMemo
        : this.qrGatewayInfo?.content ||
          (typeof this.getCurrentInvoiceCodeDisplay === "function"
            ? this.getCurrentInvoiceCodeDisplay()
            : this.receiptNo || "");

    const safeMemo = String(memo || "").replace(
      /[<>&"]/g,
      (char) => ({ "<": "&lt;", ">": "&gt;", "&": "&amp;", '"': "&quot;" }[char]),
    );

    const content = `
      <section class="qr-slip">
        <div class="qr-title">${title}</div>
        <div class="qr-amount">${this.formatPrice(amount)}</div>
        <img class="qr-code" src="${this.qrImageUrl}" alt="QR Code" />
        <div class="qr-memo">Nội dung: <strong>${safeMemo}</strong></div>
        <div class="qr-note">Quý khách vui lòng quét mã để thanh toán</div>
      </section>
    `;

    const printWindow = window.open("", "_blank", "width=420,height=720");
    if (!printWindow) {
      this.showToast("error", "Không mở được cửa sổ in mã QR.");
      return false;
    }

    printWindow.document.open();
    printWindow.document.write(`
      <!DOCTYPE html>
      <html>
      <head>
        <meta charset="utf-8">
        <title>${title}</title>
        ${window.TGSReceiptTemplate?.getFontLinkTag?.() || ''}
        <style>
          /* Phiếu QR in trên máy in nhiệt 80mm. Cùng nguyên tắc với bill:
             đầu in chỉ đốt đen hoặc để trắng, nên chữ phải #000 và nét dày,
             mọi màu xám đều ra mờ. */
          * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
          }

          @page {
            margin: 0;
            size: 80mm auto;
          }

          html,
          body {
            margin: 0;
            padding: 0;
            background: #fff;
            width: 80mm;
          }

          body {
            font-family: "Manrope", sans-serif;
            color: #000;
            -webkit-font-smoothing: none;
          }

          /* 72mm là vùng in thực của máy 80mm — rộng hơn là bị cắt mép. */
          .qr-slip {
            width: 72mm;
            margin: 0 auto;
            padding: 4mm 0 6mm;
            text-align: center;
          }

          .qr-title {
            font-size: 15px;
            font-weight: 700;
            text-transform: uppercase;
            line-height: 1.2;
            margin-bottom: 2mm;
          }

          .qr-amount {
            font-size: 22px;
            font-weight: 700;
            margin-bottom: 3mm;
          }

          /* QR phải to và sắc nét mới quét được từ điện thoại. 52mm ở 203dpi
             tương đương ~415 chấm, thừa sức cho mã VietQR.
             image-rendering: pixelated giữ cạnh ô vuông sắc, không cho trình
             duyệt làm mượt thành xám -> máy in nhiệt khỏi rải chấm lem. */
          .qr-code {
            display: block;
            width: 52mm;
            height: 52mm;
            margin: 0 auto 3mm;
            object-fit: contain;
            image-rendering: pixelated;
            image-rendering: crisp-edges;
          }

          .qr-memo {
            font-size: 14px;
            font-weight: 700;
            margin-bottom: 2mm;
          }

          .qr-note {
            font-size: 12px;
            font-weight: 700;
            line-height: 1.2;
          }
        </style>
      </head>
      <body>${content}</body>
      </html>
    `);
    printWindow.document.close();

    // Ảnh QR tải từ img.vietqr.io. Trước đây gọi print() ngay sau
    // document.close() nên hộp thoại in chụp trang lúc ảnh CHƯA tải xong —
    // phiếu ra chỉ có chữ, mất đúng cái mã QR cần in.
    const qrLoaded = await this.waitForQrImageReady(printWindow);
    if (!qrLoaded) {
      if (!printWindow.closed) {
        printWindow.close();
      }
      // Thà không in còn hơn đưa khách tờ phiếu trống không quét được.
      this.showToast(
        "error",
        "Chưa tải được ảnh QR nên không in. Kiểm tra mạng rồi bấm in lại.",
      );
      return false;
    }

    printWindow.focus();
    printWindow.print();
    return true;
  },

  /**
   * Đợi ảnh QR tải xong trong cửa sổ in.
   * Trả về false nếu quá hạn hoặc ảnh lỗi — khi đó KHÔNG in, vì phiếu thiếu
   * mã QR thì khách không thanh toán được.
   */
  waitForQrImageReady(printWindow, timeoutMs = 8000) {
    return new Promise((resolve) => {
      const startedAt = Date.now();

      const check = () => {
        if (!printWindow || printWindow.closed) {
          resolve(false);
          return;
        }

        const image = printWindow.document.querySelector("img.qr-code");
        if (image && image.complete) {
          // naturalWidth = 0 nghĩa là tải lỗi (mất mạng, chặn domain...).
          resolve(image.naturalWidth > 0);
          return;
        }

        if (Date.now() - startedAt > timeoutMs) {
          resolve(false);
          return;
        }

        printWindow.setTimeout(check, 80);
      };

      check();
    });
  },

  openSplitGatewayQr(row) {
    const amount = Number(row?.amount || 0);
    if (!(amount > 0)) {
      this.showToast("warning", "Cần nhập số tiền chuyển khoản trước khi tạo QR.");
      return;
    }

    const gateway = (this.wooGateways || []).find((g) => g.id === row?.method) || null;
    const memo = this.buildQrMemo();

    this.qrModalMode = "payment";
    this.selectedGateway = gateway;
    this.qrGatewayInfo = {
      amount,
      account_number: this.bankInfo?.accountNo || "",
      account_name: this.bankInfo?.accountName || "",
      content: memo,
    };
    this.qrOrderId = null;
    this.qrSaleLedgerId = this.lastOrderInfo?.order_id || 0;
    this.generateQRCode({ amount, memo });
    this.showQRModal = true;
    this.armQrCountdown({});
  },

  /**
   * Gọi AJAX tgs_pos_check_payment_status để:
   *   1. Server xác nhận trạng thái thanh toán (đã paid hay chưa)
   *   2. Nếu paid + chưa commit → server chạy commit_pos_sale() ghi POS ledger
   *   3. applyPaidOrderResponse() cập nhật lastOrderInfo / receiptNo từ response
   *
   * Dùng cho 2 luồng:
   *   - VTBPoller.onSuccess  → server đã SETTLE payment (qua VTB API) nhưng CHƯA
   *     commit POS ledger → gọi helper này để trigger commit (forceCommit=false)
   *   - confirmBankTransfer (manual "Đã thanh toán") → staff chịu trách nhiệm,
   *     buộc commit dù chưa có biến động số dư (forceCommit=true)
   *
   * @param {object} opts
   * @param {boolean} opts.forceCommit true = manual confirm, mark paid kể cả
   *   khi chưa có biến động số dư thật.
   * @returns {Promise<{success: boolean, reason?: string, message?: string}>}
   */
  async verifyBankTransferAndApply({ forceCommit = false } = {}) {
    const isWooGateway =
      (typeof this.paymentMethod === "string" &&
        this.paymentMethod.startsWith("ttck_up_")) ||
      (this.selectedGateway?.id
        ? this.isQrPaymentMethod(this.selectedGateway.id)
        : false) ||
      Number(this.qrOrderId || 0) > 0;

    if (!isWooGateway || !this.qrOrderId) {
      console.log('[TGS-VTB] verifyBankTransferAndApply | skip | reason=not_gateway qrOrderId=' + this.qrOrderId);
      return { success: false, reason: "not_gateway" };
    }

    if (this.isVerifyingBankTransfer) {
      console.log('[TGS-VTB] verifyBankTransferAndApply | skip | reason=already_verifying');
      return { success: false, reason: "already_verifying" };
    }
    this.isVerifyingBankTransfer = true;

    console.log('[TGS-VTB] verifyBankTransferAndApply | start | payment_id=' + this.qrOrderId
      + ' sale_ledger_id=' + (this.qrSaleLedgerId || 0)
      + ' force_commit=' + (forceCommit ? '1' : '0'));
    const t0 = Date.now();

    try {
      const formData = new FormData();
      formData.append("action", "tgs_pos_check_payment_status");
      formData.append("wc_order_id", this.qrOrderId);
      formData.append("sale_ledger_id", this.qrSaleLedgerId || 0);
      formData.append("force_commit", forceCommit ? "1" : "0");
      formData.append("nonce", window.posTailwindConfig?.nonce || "");

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        { method: "POST", body: formData },
      );
      const rawText = await response.text();
      const jsonStart = rawText.indexOf("{");
      if (jsonStart < 0) {
        throw new Error("Invalid payment verification response");
      }
      const data = JSON.parse(rawText.slice(jsonStart));

      const dt = Date.now() - t0;
      if (!data?.success) {
        if (data?.data?.expired) {
          this.onQrExpired();
        }
        console.warn('[TGS-VTB] verifyBankTransferAndApply | backend_error | elapsed=' + dt + 'ms | ' + (data?.data?.message || ''));
        this.showToast(
          "error",
          data?.data?.message || "Không thể xác nhận thanh toán.",
        );
        return { success: false, reason: "backend_error", message: data?.data?.message };
      }

      if (!data.data?.payment_synced) {
        console.warn('[TGS-VTB] verifyBankTransferAndApply | not_synced | elapsed=' + dt + 'ms | ' + (data?.data?.message || ''));
        this.showToast(
          "error",
          data?.data?.message ||
            "Không thể đồng bộ phiếu thu POS. Vui lòng thử lại.",
        );
        return { success: false, reason: "not_synced" };
      }

      if (data.data?.manual_confirmed) {
        console.log('[TGS-VTB] verifyBankTransferAndApply | manual_confirmed | elapsed=' + dt + 'ms');
        this.showToast(
          "success",
          "Đã xác nhận thanh toán thủ công và lưu đơn.",
        );
      }

      console.log('[TGS-VTB] verifyBankTransferAndApply | SUCCESS | order_id=' + data.data.order_id
        + ' sale_code=' + data.data.sale_code
        + ' payment_synced=' + data.data.payment_synced
        + ' elapsed=' + dt + 'ms');

      // Cập nhật thông tin đơn (sale_code/order_id mới) từ commit deferred
      this.applyPaidOrderResponse(data.data);
      return { success: true };
    } catch (error) {
      console.error('[TGS-VTB] verifyBankTransferAndApply | exception | ' + error.message);
      this.showToast("error", "Không thể xác nhận thanh toán.");
      return { success: false, reason: "exception" };
    } finally {
      this.isVerifyingBankTransfer = false;
    }
  },

  async confirmBankTransfer() {
    // Mã QR đã hết hạn 5 phút: chặn ngay, buộc bấm "Tạo mã mới".
    if (this.qrIsExpired) {
      this.showToast("warning", 'Mã QR đã hết hạn. Bấm "Tạo mã mới" để khách quét lại.');
      return;
    }

    // Modal Alpine không chặn event loop: polling ngân hàng vẫn tiếp tục chạy
    // và có thể tự chuyển sang màn tiếp theo trong lúc hộp xác nhận đang mở.
    this.showQrManualConfirmModal = true;
  },

  async confirmQrPaymentManually() {
    this.showQrManualConfirmModal = false;

    // QR có thể hết hạn trong lúc hộp xác nhận đang mở.
    if (this.qrIsExpired) {
      this.showToast("warning", 'Mã QR đã hết hạn. Bấm "Tạo mã mới" để khách quét lại.');
      return;
    }

    // Đối với phương thức chuyển khoản qua WooCommerce gateway:
    // KHÔNG cho phép đóng QR / mở phiếu thu nếu chưa thực sự nhận được thông báo
    // thanh toán từ server (server-side sẽ được app mobile / VTB API / Telegram
    // cập nhật khi có biến động số dư).
    // Manual confirm → buộc commit kể cả khi chưa có biến động (trách nhiệm nhân viên).
    const verifyResult = await this.verifyBankTransferAndApply({ forceCommit: true });
    if (!verifyResult.success) {
      return;
    }

    this.showQRModal = false;
    this.openPaidReceiptWithViettelReview();
  },

  /**
   * Hoà các trường mới (sau khi commit ledger) vào lastOrderInfo và xóa giỏ.
   * Được gọi cả ở manual confirm lẫn auto-poll khi server trả is_paid + payment_synced.
   */
  applyPaidOrderResponse(payload) {
    if (!payload || typeof payload !== "object") return;
    if (typeof this.ingestPrefetchedSaleCodes === "function") {
      this.ingestPrefetchedSaleCodes(payload);
    }

    /*
     * QR của phần chênh vừa được xác nhận — tới lúc này phiếu hoàn CHẮC CHẮN
     * đã ghi sổ cùng phiếu bán mới (xem commit_pos_sale()). Xoá phiếu hoàn
     * đang treo để dải đối trừ / nút "Bỏ phần hoàn" biến mất — còn để lại là
     * nhân viên tưởng vẫn còn một phiếu hoàn chưa xử lý.
     */
    if (this.exchangeReturn?.pending) {
      this.exchangeReturn.pending = null;
    }

    const newSaleId = Number(payload.order_id || 0);
    const newSaleCode = payload.sale_code || "";

    if (typeof window.tgsPosNotifyDataChanged === "function" && newSaleId > 0) {
      window.tgsPosNotifyDataChanged({
        entity: "sale",
        order_id: newSaleId,
      });
    }

    this.lastOrderInfo = {
      ...(this.lastOrderInfo || {}),
      ...payload,
    };

    if (newSaleCode) {
      this.receiptNo = newSaleCode;
    }
    // KHÔNG báo "số phiếu chuyển sang …" nữa: mã local chỉ là placeholder tạm,
    // số phiếu THẬT do HTsoft cấp và đã được ghi lại vào local_ledger_code sau
    // khi đẩy (HTsoft là gốc). Báo mã local ở đây chỉ gây nhầm cho nhân viên.
    if (newSaleId > 0) {
      this.qrSaleLedgerId = newSaleId;
    }

    if (Array.isArray(payload.applied_promotions)) {
      this.lastOrderPromotions = JSON.parse(
        JSON.stringify(payload.applied_promotions),
      );
    }
    if (Array.isArray(payload.gift_products)) {
      this.lastOrderGiftProducts = JSON.parse(
        JSON.stringify(payload.gift_products),
      );
    }
    if (typeof payload.points_earned !== "undefined") {
      this.lastOrderLoyaltyPoints = Number(payload.points_earned) || 0;
    }

    this.lastOrderPayment = {
      ...(this.lastOrderPayment || {}),
      paymentMethod:
        payload.payment_method ||
        this.lastOrderPayment?.paymentMethod ||
        this.paymentMethod,
      isSplitPayment:
        Number(payload.is_split_payment || 0) === 1 ||
        this.lastOrderPayment?.isSplitPayment ||
        false,
    };

    // Nếu commit deferred (cart chưa xóa khi submit) thì xóa giỏ ở đây.
    if (typeof this.clearCart === "function" && this.getCurrentTab && this.getCurrentTab().cart.length > 0) {
      // SNAPSHOT giỏ TRƯỚC khi xóa: nếu ĐẨY HTsoft LỖI (hết tồn/kết nối...) thì khôi
      // phục lại giỏ để nhân viên thấy hàng & Đẩy lại, KHÔNG phải nhập lại từ đầu.
      try {
        this._pushFailSnapshot = {
          cart: JSON.parse(JSON.stringify(this.getCurrentTab().cart || [])),
          customer: this.selectedCustomer
            ? JSON.parse(JSON.stringify(this.selectedCustomer))
            : null,
        };
      } catch (e) {
        this._pushFailSnapshot = null;
      }
      this.clearCart();
      this.clearCustomer();
      this.clearSelectedRewards();
      if (typeof this.resetCurrentTabInvoiceMeta === "function") {
        this.resetCurrentTabInvoiceMeta();
      }
    }
  },

  /**
   * Khôi phục giỏ hàng đã snapshot khi ĐẨY HTsoft lỗi — để nhân viên thấy lại hàng
   * và bấm "Đẩy lại" (đơn đã lưu, đẩy lại idempotent). Chỉ khôi phục khi giỏ hiện
   * đang TRỐNG (tránh đè lên đơn khác đang dựng dở).
   */
  restoreCartAfterPushFail() {
    const snap = this._pushFailSnapshot;
    if (!snap || !Array.isArray(snap.cart) || snap.cart.length === 0) return;
    const tab = this.getCurrentTab && this.getCurrentTab();
    if (!tab || (Array.isArray(tab.cart) && tab.cart.length > 0)) return;
    try {
      tab.cart = JSON.parse(JSON.stringify(snap.cart));
      if (snap.customer) {
        this.selectedCustomer = snap.customer;
        tab.customer = snap.customer;
      }
      if (typeof this.queueCartStateSave === "function") this.queueCartStateSave();
    } catch (e) {}
  },

  /* ─── Polling VietinBank API trong 5 phút QR (class VTBPoller toàn cục) ───
   *
   * Đây là vòng polling duy nhất: gọi thẳng VietinBank API, đối chiếu theo
   * bill code của payment rồi đồng bộ phiếu POS khi tiền đã về.
   *
   * Được gọi từ pos-order.js sau khi armQrCountdown() với payment id của
   * TTCK và thời điểm hết hạn QR.
   */
  startVtbPolling(opts) {
    this.stopVtbPolling();
    if (!window.VTBPoller) return;
    const cfg = window.tgsVtbCheck || {};
    const self = this;

    console.log('[TGS-VTB] startVtbPolling | payment_id=' + opts.payment_id
      + ' qr_expires_at_ts=' + opts.qr_expires_at_ts
      + ' nonce_set=' + (cfg.nonce ? 'y' : 'n'));

    this.vtbPoller = new window.VTBPoller({
      payment_id:       Number(opts.payment_id       || 0),
      qr_expires_at_ts: Number(opts.qr_expires_at_ts || 0),
      onSuccess: async (txn) => {
        console.log('[TGS-VTB] onSuccess | txn_id=' + (txn.id || '?') + ' amount=' + txn.amount + ' → verifyBankTransferAndApply(forceCommit=false)');
        if (Number(txn.amount || 0) > 0) {
          self.showVtbToast('success',
            `Đã nhận ${self.formatPrice(txn.amount)} từ ${txn.reqCardName || 'khách'}`);
        }
        // Server đã SETTLE payment (qua VTB API) nhưng CHƯA commit POS ledger
        // — verifyBankTransferAndApply() sẽ gọi check_payment_status, backend
        // thấy is_paid=true → chạy commit_pos_sale() → trả payment_synced →
        // applyPaidOrderResponse() cập nhật lastOrderInfo.
        const result = await self.verifyBankTransferAndApply({ forceCommit: false });
        console.log('[TGS-VTB] onSuccess verifyBankTransferAndApply | result=' + JSON.stringify(result));
        if (result.success) {
          self.showToast('success', 'Đã thanh toán thành công!');
          self.showQrManualConfirmModal = false;
          self.showQRModal = false;
          self.openPaidReceiptWithViettelReview();
        }
        // Nếu fail: toast error đã show ở helper, modal vẫn mở, staff có thể
        // bấm "Đã thanh toán" thủ công (sẽ chạy forceCommit=true).
      },
      onAmountMismatch: (txn, expected) => {
        console.log('[TGS-VTB] onAmountMismatch | expected=' + expected + ' actual=' + txn.amount);
        self.showVtbToast('warning',
          `Lệch tiền: yêu cầu ${self.formatPrice(expected)} — GD thực ${self.formatPrice(txn.amount)} (${txn.reqCardName || ''}). Kiểm tra thủ công.`);
      },
      onTimeout: () => {
        console.log('[TGS-VTB] onTimeout | payment_id=' + opts.payment_id);
        self.onQrExpired();
        self.showVtbToast('info', 'Hết 5 phút chờ. Bấm "Tạo mã mới" để nhận thanh toán tiếp.');
      },
      onError: (status) => {
        console.warn('[TGS-VTB] onError HTTP', status);
      },
    });

    this.vtbPoller.start();
  },

  stopVtbPolling(reason) {
    if (this.vtbPoller && !this.vtbPoller.stopped) {
      console.log('[TGS-VTB] stopVtbPolling | reason=' + (reason || 'manual'));
      this.vtbPoller.stop(reason || 'manual');
    }
    this.vtbPoller = null;
  },

  showVtbToast(level, msg) {
    // Ưu tiên dùng helper từ pos-vietinbank-check.js (gọn hơn), fallback
    // về showToast cũ.
    if (typeof window.showVtbToast === 'function') {
      window.showVtbToast(level, msg);
      return;
    }
    if (typeof this.showToast === 'function') {
      this.showToast(level, msg);
    } else {
      console.log('[' + level + ']', msg);
    }
  },

  /* ─── Đếm ngược hạn dùng mã QR động (5 phút) ──────────────────────────────
   *
   * Mọi màn QR động (bán hàng, đa hình thức thanh toán, xem trước) dùng chung
   * đồng hồ này. Hết giờ: ẩn ảnh QR, khoá nút "Đã thanh toán", hiện "Tạo mã
   * mới". Server cũng từ chối đối soát/commit mã đã hết hạn nên quét lại vô ích.
   */
  qrCountdownSeconds() {
    return Number(window.posTailwindConfig?.qrCountdownSeconds || 300);
  },

  qrEstimatedServerNow() {
    // Lệch đồng hồ máy bán không ảnh hưởng: neo theo giờ server lúc nhận mã.
    return this.qrServerNowTs + (Date.now() / 1000 - this.qrClientBaseTs);
  },

  refreshQrCountdownLabel() {
    const left = Math.max(0, Math.round(this.qrExpiresAtTs - this.qrEstimatedServerNow()));
    const m = Math.floor(left / 60);
    const s = left % 60;
    this.qrCountdownLabel = m + ":" + String(s).padStart(2, "0");
    return left;
  },

  startQrCountdown() {
    this.stopQrCountdown();
    if (!(this.qrExpiresAtTs > 0)) return;

    if (this.refreshQrCountdownLabel() <= 0) {
      this.onQrExpired();
      return;
    }

    this.qrCountdownInterval = setInterval(() => {
      if (this.refreshQrCountdownLabel() <= 0) {
        this.onQrExpired();
      }
    }, 1000);
  },

  stopQrCountdown() {
    if (this.qrCountdownInterval) {
      clearInterval(this.qrCountdownInterval);
      this.qrCountdownInterval = null;
    }
  },

  onQrExpired() {
    this.stopQrCountdown();
    this.qrIsExpired = true;
    this.qrImageUrl = "";
    this.qrCountdownLabel = "0:00";
  },

  /**
   * Khởi động đồng hồ cho mã QR vừa nhận.
   * @param {object} opts expiresAtTs, serverNowTs (từ server); fallbackSeconds
   *   dùng khi không có bản ghi payment (màn xem trước).
   */
  armQrCountdown(opts = {}) {
    const fallback = Number(opts.fallbackSeconds || this.qrCountdownSeconds());
    const nowClient = Date.now() / 1000;

    this.qrServerNowTs = Number(opts.serverNowTs) > 0 ? Number(opts.serverNowTs) : nowClient;
    this.qrExpiresAtTs =
      Number(opts.expiresAtTs) > 0 ? Number(opts.expiresAtTs) : this.qrServerNowTs + fallback;
    this.qrClientBaseTs = nowClient;
    this.qrIsExpired = false;
    this.startQrCountdown();
  },

  /**
   * Nội dung chuyển khoản QR động: "<mã shop>QR<5 ký tự ngẫu nhiên> - <tên shop>"
   * — đúng công thức TTCK_API::build_qr_content() bên server (xem file đó).
   * Dùng ở đây cho các màn XEM TRƯỚC dựng QR phía client (Đa HTTT ở chế độ
   * preview, chưa có bản ghi payment thật) — QR THẬT lúc chốt đơn vẫn lấy
   * `qr_url` do server trả về (đã đúng mã ngẫu nhiên từ server), hàm này chỉ để
   * hai bên hiện cùng một định dạng, không để màn preview còn kiểu chữ cũ.
   *
   * `posTailwindConfig.qrTransferContent` giờ chỉ còn tên shop (server không
   * biết mã phiếu tại thời điểm nạp trang) — ghép mã QR vào phía client.
   *
   * Lưu ý: hàm `build_transfer_content()` ở server đã DEPRECATED — dùng
   * `build_qr_content()` cho luồng QR động mới (random token).
   */
  /**
   * 5 ký tự ngẫu nhiên — giống hệt bảng chữ bên server
   * (TTCK_API::random_qr_token). Bỏ O/I theo yêu cầu, bỏ luôn 0/1 vì nội dung
   * này bị đọc bằng mắt rồi gõ tay lúc đối soát thủ công.
   */
  randomQrToken(length = 5) {
    const alphabet = "23456789ABCDEFGHJKLMNPQRSTUVWXYZ";
    let token = "";
    for (let i = 0; i < length; i++) {
      token += alphabet[Math.floor(Math.random() * alphabet.length)];
    }
    return token;
  },

  buildQrMemo() {
    const cfg = window.posTailwindConfig || {};
    const shopCode = String(cfg.qrShopCode || "CNTEST").trim() || "CNTEST";
    const shopName = String(cfg.qrTransferContent || "").trim();

    // If server provided a bill_code, prefer the mandated readable format
    // used for matching: "TT QR <SHOP> <BILL_CODE>"
    const bill = String(this.qrGatewayInfo?.bill_code || this.qrPreviewMemo?.bill_code || "").trim();
    if (bill !== "") {
      const shopPart = (shopName !== "" ? shopName : shopCode).toUpperCase().replace(/[^A-Z0-9]/g, "");
      const billPart = String(bill).toUpperCase().replace(/[^A-Z0-9]/g, "");
      // Compact format: "TT QR <BILL> TGS<SHOP>" — short and parseable.
      return `TT QR ${billPart} TGS${shopPart}`;
    }

    // If preview memo explicitly set (split preview), use it.
    if (this.qrPreviewMemo) return String(this.qrPreviewMemo);

    // Fallback: legacy random token format used for client-side preview.
    const code = `${shopCode}QR${this.randomQrToken(5)}`;
    return shopName ? `${code} - ${shopName}` : code;
  },

  /** Nút "Tạo mã mới" khi mã QR đã hết hạn. */
  async regenerateQrCode() {
    if (this.isRegeneratingQr) return;
    this.isRegeneratingQr = true;

    try {
      // Màn xem trước (không có bản ghi payment ở server): dựng lại URL client.
      if (!(Number(this.qrOrderId || 0) > 0)) {
        const amount = Number(
          this.qrModalMode === "split_preview"
            ? this.qrPreviewAmount
            : this.qrGatewayInfo?.amount || this.getTotalWithTax() || 0,
        ) || 0;
        const memo =
          this.qrModalMode === "split_preview"
            ? this.qrPreviewMemo
            : this.buildQrMemo();
        this.generateQRCode({ amount, memo });
        this.armQrCountdown({});
        return;
      }

      const formData = new FormData();
      formData.append("action", "tgs_pos_regenerate_payment_qr");
      formData.append("wc_order_id", this.qrOrderId);
      formData.append("nonce", window.posTailwindConfig?.nonce || "");

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        { method: "POST", body: formData },
      );
      const rawText = await response.text();
      const jsonStart = rawText.indexOf("{");
      if (jsonStart < 0) throw new Error("Invalid regenerate response");
      const data = JSON.parse(rawText.slice(jsonStart));

      if (!data?.success || !data.data?.qr_url) {
        this.showToast("error", data?.data?.message || "Không tạo được mã QR mới.");
        return;
      }

      this.qrImageUrl = data.data.qr_url;
      this.qrOrderId = data.data.wc_order_id || this.qrOrderId;
      if (data.data.gateway_info) {
        this.qrGatewayInfo = data.data.gateway_info;
      }
      this.armQrCountdown({
        expiresAtTs: data.data.qr_expires_at_ts,
        serverNowTs: data.data.qr_server_now_ts,
      });
      // QR mới = payment_id mới = cần polling lại từ đầu.
      this.startVtbPolling({
        payment_id:       this.qrOrderId,
        qr_expires_at_ts: Number(data.data?.qr_expires_at_ts || 0)
                           || (Math.floor(Date.now() / 1000) + 300),
      });
      this.showToast("success", "Đã tạo mã QR mới, còn hiệu lực 5 phút.");
    } catch (error) {
      console.error("Regenerate QR error:", error);
      this.showToast("error", "Không tạo được mã QR mới.");
    } finally {
      this.isRegeneratingQr = false;
    }
  },

  // [TGS-VIETTEL-INVOICE::POS-INTEGRATION] START
  // Mapping label/class cho trạng thái hóa đơn Viettel trong POS.
  getViettelStateLabel(state) {
    const normalized = String(state || "").toLowerCase();
    if (normalized === "done") return "Thành công";
    if (normalized === "issued") return "Đã phát hành";
    if (normalized === "pending") return "Đang xử lý";
    if (normalized === "unsent") return "Chưa gửi";
    if (
      normalized === "issue_error" ||
      normalized === "cqt_error" ||
      normalized === "validate_error" ||
      normalized === "error"
    ) {
      return "Lỗi";
    }
    return normalized || "Chưa rõ";
  },

  getViettelStateClass(state) {
    const normalized = String(state || "").toLowerCase();
    if (normalized === "done") {
      return "border-emerald-300 text-emerald-700 bg-emerald-50";
    }
    if (normalized === "unsent") {
      return "border-slate-300 text-slate-700 bg-slate-50";
    }
    if (normalized === "issued" || normalized === "pending") {
      return "border-amber-300 text-amber-700 bg-amber-50";
    }
    if (
      normalized === "issue_error" ||
      normalized === "cqt_error" ||
      normalized === "validate_error" ||
      normalized === "error"
    ) {
      return "border-red-300 text-red-700 bg-red-50";
    }
    return "border-gray-300 text-gray-700 bg-gray-50";
  },

  getViettelSaleLedgerId() {
    return Number(
      this.lastOrderInfo?.sale_ledger_id
      || this.lastOrderInfo?.order_id
      || this.lastOrderInfo?.local_ledger_id
      || this.qrSaleLedgerId
      || 0,
    );
  },

  /**
   * Mở phiếu bán hàng sau khi thanh toán, sau đó đặt modal review thuế lên trên.
   * Chỉ tự mở khi plugin Viettel thực sự đã render nút tích hợp trong receipt.
   *
   * ── ĐƠN ĐỐI TRỪ ĐI QUA HAI MÀN THUẾ, THEO ĐÚNG THỨ TỰ ───────────────────
   *
   *   MÀN 1  hoá đơn ĐIỀU CHỈNH GIẢM của phiếu hoàn
   *   MÀN 2  review gửi thuế của phiếu BÁN mới   (luồng cũ)
   *
   * MÀN 1 gửi lỗi vẫn đi tiếp sang MÀN 2: hai hoá đơn độc lập, và khách đang
   * đứng đợi bill của phiếu bán. Phiếu điều chỉnh gửi lại lúc nào cũng được ở
   * Thiết lập → Kiểm tra gửi thuế.
   * Xem docs/hoan-hang-va-hoa-don-dieu-chinh.md
   */
  async openPaidReceiptWithViettelReview() {
    /*
     * ─── ĐẨY HÓA ĐƠN VÀO HTsoft TRƯỚC (đúng chi nhánh site) ─────────────────
     * Tạo hoá đơn bán lẻ thật ở HTsoft trước khi hiện bill + màn review thuế.
     * Lỗi -> CHẶN: hiện hộp lỗi + nút "Đẩy lại", không đi tiếp cho tới khi HTsoft
     * nhận (đơn đã lưu local, đẩy lại idempotent nên không tạo trùng).
     */
    const htsoftOrderId = this.getViettelSaleLedgerId();
    if (htsoftOrderId > 0) {
      const pushed = await this.ensureHtsoftInvoicePushed(htsoftOrderId);
      if (!pushed) {
        return; // đã hiện hộp lỗi + nút đẩy lại
      }
    }

    // Màn hoá đơn vừa bật lên: cho tĩnh một nhịp rồi mới nhận Enter, tránh
    // Enter của bước thanh toán đóng luôn bill vừa hiện ra.
    if (typeof this.blockEnterFor === 'function') {
      this.blockEnterFor(500);
    }

    this.isPrintPending = true;
    this.showReceiptModal = true;
    // Đơn có bill Z: đọc sẵn 2 phiếu ngay bây giờ để lúc in không phải chờ.
    this.prefetchReceiptPrintBatch();

    this.$nextTick(async () => {
      // MÀN 1 — chỉ có ở đơn hoàn kết hợp đổi trả; đơn bán thường bỏ qua.
      await this.showExchangeReturnAdjustment();

      // MÀN 2 — luồng cũ, không đổi.
      const saleLedgerId = this.getViettelSaleLedgerId();
      const hasViettelIntegration = document.querySelector(
        "[data-viettel-receipt-action]",
      );

      // Shop không tích hợp hoá đơn Viettel: không có màn review nên gửi
      // bill vào nhóm Zalo ngay khi bill hiện ra.
      if (this.showReceiptModal && saleLedgerId && !hasViettelIntegration) {
        this._notifySaleBillZalo(saleLedgerId, 'no_review');
        // Ra đơn là in: shop không có bước gửi thuế thì in bill ngay tại đây
        // (shop có gửi thuế in sau bước gửi thuế). Điện thoại không tự in.
        const onPhone = typeof this.isMobileV2Checkout === 'function' && this.isMobileV2Checkout();
        if (!onPhone) {
          this.printAllBillsAfterTax();
        }
      }

      if (
        !this.showReceiptModal
        || !saleLedgerId
        || !hasViettelIntegration
        || Number(this.autoOpenedViettelReviewSaleLedgerId || 0) === saleLedgerId
      ) {
        return;
      }

      this.autoOpenedViettelReviewSaleLedgerId = saleLedgerId;
      this.openItemReviewModal();
    });
  },

  /**
   * Đẩy hoá đơn bán lẻ đã lưu (order_id) vào HTsoft. Trả true nếu HTsoft đã nhận.
   * Lỗi -> bật hộp chặn (showHtsoftPushErrorModal) kèm nút đẩy lại; trả false.
   * Idempotent phía server: đẩy lại không tạo hoá đơn trùng.
   */
  async ensureHtsoftInvoicePushed(orderId) {
    orderId = Number(orderId || 0);
    if (!orderId) {
      return true; // không có đơn để đẩy (không chặn)
    }

    /*
     * Backend ĐÃ đẩy trong lúc lưu đơn và LỖI (hết tồn / kết nối) -> đơn đã lưu LOCAL
     * với MÃ BT (y như tắt đẩy), KHÔNG lên HTsoft. KHÔNG đẩy lại ở đây (sẽ lại lỗi +
     * hiện modal chặn). Chỉ báo NHẸ: nhân viên sửa tồn rồi đẩy lại sau. Bill hiển thị
     * mã BT như bình thường.
     */
    if (this.lastOrderInfo?.htsoft_push_pending) {
      const detail = String(this.lastOrderInfo?.htsoft_push_error || "").trim();
      this.showToast(
        "warning",
        "Đã lưu đơn (mã BT), chưa đẩy được HTsoft" + (detail ? ": " + detail : ".") + " Đẩy lại sau.",
      );
      this._pushFailSnapshot = null;
      return true;
    }

    this.htsoftPushBusy = true;
    this.htsoftPushError = "";
    this.htsoftPushOrderId = orderId;

    try {
      const fd = new FormData();
      fd.append("action", "tgs_pos_push_htsoft_invoice");
      fd.append("nonce", window.posTailwindConfig?.nonce || "");
      fd.append("order_id", orderId);

      const res = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        { method: "POST", credentials: "same-origin", body: fd },
      );
      const data = await res.json();

      if (data?.success) {
        this.htsoftPushBusy = false;
        this.htsoftPushError = "";
        this.showHtsoftPushErrorModal = false;
        this.htsoftLastSoPhieu = String(data?.data?.so_phieu || "");
        // Bill hiển thị NGAY sau bán (trước màn gửi thuế) phải mang SỐ PHIẾU HTsoft VỪA
        // CẤP — không phải mã local tạm. HTsoft là gốc, nhiều người truy cập nên không
        // được cache/để mã cũ. (Đơn tách bill Z -> giữ mã chính.)
        if (this.htsoftLastSoPhieu) {
          this.receiptNo = this.htsoftLastSoPhieu;
          if (this.lastOrderInfo && typeof this.lastOrderInfo === "object") {
            this.lastOrderInfo.sale_code = this.htsoftLastSoPhieu;
          }
        }
        this._pushFailSnapshot = null; // đẩy xong -> bỏ snapshot giỏ
        return true;
      }
      this.htsoftPushError =
        data?.data?.message || "Đẩy hoá đơn vào HTsoft thất bại.";
    } catch (e) {
      this.htsoftPushError =
        "Không kết nối được HTsoft. Kiểm tra mạng rồi đẩy lại.";
    }

    this.htsoftPushBusy = false;
    // ĐẨY LỖI -> khôi phục lại GIỎ HÀNG đã snapshot (nhân viên thấy lại hàng, bấm "Đẩy
    // lại" — đơn đã lưu, đẩy lại không tạo trùng). Không để họ mất công nhập lại.
    this.restoreCartAfterPushFail();
    this.showHtsoftPushErrorModal = true; // CHẶN: bắt đẩy lại
    return false;
  },

  /** Nút "Đẩy lại HTsoft" ở hộp lỗi: thử lại toàn bộ luồng (push-first). */
  async retryHtsoftInvoicePush() {
    this.showHtsoftPushErrorModal = false;
    await this.openPaidReceiptWithViettelReview();
  },

  /**
   * MÀN 1 của đơn đối trừ: tờ hoá đơn điều chỉnh giảm của phiếu hoàn.
   *
   * Chỉ HIỆN RA, không quyết định gì. Nhân viên bấm gửi hay bỏ qua đều xong,
   * rồi luồng chạy tiếp sang review phiếu bán.
   *
   * KHÔNG mở khi không có gì để điều chỉnh (bill Z, dòng chưa từng kê thuế) —
   * bắt bấm Đóng một hộp rỗng mỗi lần đổi trả là thêm thao tác vô ích.
   */
  async showExchangeReturnAdjustment() {
    const adjustment = this.lastOrderInfo?.exchange_tax_adjustment;
    const status = String(adjustment?.status || "");

    if (!adjustment || status === "" || status === "not_required" || status === "skipped") {
      return;
    }
    if (typeof window.TGSReturnTaxPreview?.open !== "function") {
      return;
    }

    // Đường QR gọi hàm cha nhiều lần (poll + xác nhận tay). Mở lại tờ hoá đơn
    // điều chỉnh lần hai là nhân viên tưởng mình gửi hụt.
    const returnCode = String(this.lastOrderInfo?.exchange_return_code || "");
    if (returnCode !== "" && this.shownExchangeAdjustmentForReturnCode === returnCode) {
      return;
    }
    this.shownExchangeAdjustmentForReturnCode = returnCode;

    try {
      await window.TGSReturnTaxPreview.open(adjustment, {
        nextLabel: "gửi thuế phiếu bán",
      });
    } catch (error) {
      // Hộp thuế hỏng cũng KHÔNG được nuốt mất bước review phiếu bán.
      console.error("[TGS POS] Không mở được hoá đơn điều chỉnh của đơn đối trừ:", error);
    }
  },

  getViettelReceiptAction() {
    const saleLedgerId = this.getViettelSaleLedgerId();
    const state = this.viettelCQT || {};

    if (!saleLedgerId) return "unavailable";

    // Đơn này đang gửi thuế NGẦM → khoá nút, không cho gửi chồng.
    if (this.taxBgPending && this.taxBgPending[saleLedgerId]) return "processing";

    // Kiểm tra trạng thái chỉ là tác vụ nền. Khi chưa có kết quả, vẫn để nút ở
    // trạng thái gửi ban đầu; backend mới là lớp quyết định và chặn gửi trùng.
    // Không khóa giao diện chỉ vì request kiểm tra trạng thái bị chậm/kẹt.
    if (Number(state.statusSaleLedgerId || 0) !== saleLedgerId) return "send";

    const invoice = state.latestInvoice;
    if (!invoice) return "send";

    const invoiceState = String(invoice.invoice_state || "").toLowerCase();
    if (invoiceState === "done" || Number(invoice.send_cqt_status || 0) === 1) {
      return "done";
    }
    if (invoiceState === "pending") {
      return "processing";
    }
    if (Number(invoice.issue_status || 0) === 1 && invoice.issue_transaction_uuid) {
      return "retry_cqt";
    }
    return "retry_invoice";
  },

  getViettelReceiptButtonText() {
    const action = this.getViettelReceiptAction();
    if (action === "done") return "Đã gửi CQT";
    if (action === "processing") return "Đang xử lý hóa đơn";
    if (action === "retry_cqt") return "Gửi lại CQT";
    if (action === "retry_invoice") return "Gửi lại hóa đơn";
    if (action === "unavailable") return "Chưa có mã đơn";
    return "Gửi lên cục thuế";
  },

  isViettelReceiptButtonDisabled() {
    const action = this.getViettelReceiptAction();
    return this.isReceiptLoading
      || this.viettelCQT?.isSending
      || this.viettelItemReview?.isSaving
      || action === "done"
      || action === "processing"
      || action === "unavailable";
  },

  async refreshViettelReceiptStatus(saleLedgerId, force = false) {
    saleLedgerId = Number(saleLedgerId || 0);
    if (!saleLedgerId) {
      this.viettelCQT = {
        ...(this.viettelCQT || {}),
        latestInvoice: null,
        statusSaleLedgerId: 0,
        isCheckingStatus: false,
        cqtSentSuccess: false,
      };
      return;
    }

    if (!force && Number(this.viettelCQT?.statusSaleLedgerId || 0) === saleLedgerId) {
      return;
    }

    this.viettelCQT = {
      ...(this.viettelCQT || {}),
      saleLedgerId,
      statusSaleLedgerId: saleLedgerId,
      isCheckingStatus: true,
      latestInvoice: null,
      cqtSentSuccess: false,
    };

    let statusTimedOut = false;
    let statusTimeoutId = null;
    await Promise.race([
      this.fetchViettelCQTLogs(),
      new Promise((resolve) => {
        statusTimeoutId = window.setTimeout(() => {
          statusTimedOut = true;
          resolve();
        }, 8000);
      }),
    ]);
    if (statusTimeoutId !== null) window.clearTimeout(statusTimeoutId);

    if (Number(this.viettelCQT?.statusSaleLedgerId || 0) === saleLedgerId) {
      const latest = this.viettelCQT?.latestInvoice;
      const taxDone = !!latest && (
        String(latest.invoice_state || "").toLowerCase() === "done"
        || Number(latest.send_cqt_status || 0) === 1
      );
      this.receiptTaxSubmissionCompleted = taxDone;
      this.viettelCQT = {
        ...(this.viettelCQT || {}),
        isCheckingStatus: false,
        cqtSentSuccess: taxDone,
        statusMessage: statusTimedOut
          ? "Kiểm tra trạng thái hóa đơn quá thời gian. Backend vẫn sẽ kiểm tra chống gửi trùng khi thao tác."
          : (this.viettelCQT?.statusMessage || ""),
      };
    }
  },

  async handleViettelReceiptButton() {
    const saleLedgerId = this.getViettelSaleLedgerId();
    if (!saleLedgerId
      || this.isReceiptLoading
      || this.viettelCQT?.isSending
      || this.viettelItemReview?.isSaving
      || ["done", "processing"].includes(this.getViettelReceiptAction())) {
      return;
    }

    await this.refreshViettelReceiptStatus(saleLedgerId, true);
    const action = this.getViettelReceiptAction();
    if (action === "done") {
      this.showToast("info", "Hóa đơn của đơn này đã được gửi CQT.");
      return;
    }
    if (action === "processing") {
      this.showToast("warning", "Hóa đơn đang được xử lý. Vui lòng kiểm tra lại sau.");
      return;
    }
    if (action === "retry_cqt" || action === "retry_invoice") {
      this.openViettelCQTModal({ autoRetry: true });
      return;
    }

    this.openItemReviewModal();
  },

  // Mở modal review items trước khi gửi CQT (entry point mới khi bấm "Gửi lên thuế").
  async openItemReviewModal() {
    const saleLedgerId = this.getViettelSaleLedgerId();

    if (!saleLedgerId) {
      this.showToast("error", "Không tìm thấy mã đơn bán để gửi cục thuế.");
      return;
    }

    // Enter vừa dùng ở màn trước không được kích hoạt luôn nút gửi thuế
    this.blockEnterFor(500);

    /*
     * Đơn khác, khách khác — kết quả tra mã số thuế của đơn trước không còn
     * đúng. taxLookup nằm NGOÀI viettelItemReview (cục này bị thay nguyên) nên
     * phải xoá tay. Xem assets/js/pos-tax-lookup.js
     */
    if (typeof this.emptyTaxLookup === "function") {
      this.taxLookup = this.emptyTaxLookup();
    }

    this.viettelItemReview = {
      showModal: true,
      isLoading: true,
      isSaving: false,
      saleLedgerId,
      hasUnder24Main: false,
      under24MainSkus: [],
      giftItems: [],
      mainItems: [],
      allItems: [],
      // Hai khối bill thay cho hai tab KM/chính (xem buildReviewBills)
      taxBillItems: [],
      promoBillItems: [],
      promoSplit: null,
      isPromoSplitSale: false,
      statZSkuCount: 0,
      statDangerFlaggedCount: 0,
      statZMainCount: 0,
      message: '',
      // Ô đang bị báo thiếu — giao diện tô đỏ đúng ô này.
      messageField: '',
      confirmStep: false,
      sale_code: '',
      sale_date: '',
      customer: {},
      _preview: null,
      customerForm: {
        tax_code: '',
        customer_name: '',
        company_name: '',
        address: '',
        phone: '',
        email: '',
      },
      // Khối thông tin khách MẶC ĐỊNH ĐÓNG cho gọn màn; mở ra khi cần điền
      showCustomerForm: false,
      // Bill chính không còn dòng nào — cả đơn xử lý nội bộ
      nothingToSend: false,
    };

    // Modal hỏi lại trước khi chuyển một dòng qua bill khác
    this.viettelMoveConfirm = this.emptyMoveConfirm();

    try {
      const formData = new FormData();
      formData.append("action", "tgs_viettel_pos_get_items_for_review");
      formData.append("sale_ledger_id", String(saleLedgerId));
      formData.append("nonce", window.posTailwindConfig?.nonce || "");

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        { method: "POST", body: formData },
      );
      const result = await response.json();

      if (!result?.success) {
        throw new Error(result?.data?.message || "Không thể tải danh sách sản phẩm.");
      }

      this.applyItemReviewData(result.data || {});
    } catch (error) {
      this.viettelItemReview = {
        ...this.viettelItemReview,
        isLoading: false,
        message: error?.message || "Không thể tải dữ liệu sản phẩm.",
      };
    }
  },

  /**
   * Đổ dữ liệu review vào state.
   *
   * Tách riêng vì màn này còn được nạp lại sau mỗi lần nhân viên chuyển một
   * dòng qua bill khác — lúc đó phải GIỮ NGUYÊN thông tin khách đang gõ dở
   * (keepCustomerForm), nếu không nhân viên gõ xong mã số thuế rồi bấm chuyển
   * một dòng là mất trắng, phải gõ lại.
   */
  applyItemReviewData(data, options = {}) {
      const keepCustomerForm = !!options.keepCustomerForm;
      const cust = data.customer || {};
      /*
       * ─── AI ĐƯỢC BẬT/TẮT GỬI THUẾ ────────────────────────────────────────
       *
       * Bốn nhóm, luật khác hẳn nhau:
       *
       *   1. Mã đuôi Z            → LUÔN tắt, KHOÁ. Công ty không cho bán tiền
       *                             mã này; nó nằm ở phiếu tách riêng.
       *   2. Quà đi kèm sữa <24m  → LUÔN tắt, KHOÁ. Luật thuế không cho khuyến
       *                             mãi sữa dưới 24 tháng. Muốn khai phải báo
       *                             cấp trên, không quyết ngoài quầy.
       *   3. Dòng 0đ khác         → CHO BẬT/TẮT. Hàng tặng lặt vặt, hàng bù —
       *                             tuỳ tình huống kế toán muốn khai hay không.
       *   4. Dòng CÓ TIỀN         → LUÔN gửi, KHOÁ. Đã thu tiền của khách thì
       *                             bắt buộc khai, không ai được tắt.
       */
      const _u24set = {};
      (Array.isArray(data.under24_main_skus) ? data.under24_main_skus : []).forEach((sku) => {
        _u24set[String(sku)] = true;
      });
      const _u24productSet = {};
      (Array.isArray(data.under24_main_product_ids) ? data.under24_main_product_ids : []).forEach((id) => {
        const normalizedId = Number(id) || 0;
        if (normalizedId > 0) _u24productSet[String(normalizedId)] = true;
      });
      const classifyReviewItem = (it) => {
        const price = Number(it.price_after_discount ?? it.price ?? 0);
        const isFree = !(price > 0);
        const giftScope = String(it.gift_scope || '').toLowerCase();
        const parentSku = String(it.gift_parent_sku || '').trim();
        const parentProductId = Number(it.gift_parent_product_id || 0) || 0;
        const parentResolution = String(it.gift_parent_resolution || '').toLowerCase();
        const hasResolvedParent = ['source_cart_key', 'parent_product_id', 'buy_sku'].includes(parentResolution);
        const isLineGiftUnder24 = !!(
          it.is_gift && giftScope === 'line' && hasResolvedParent && (
            (parentSku && _u24set[parentSku]) ||
            (parentProductId > 0 && _u24productSet[String(parentProductId)])
          )
        );
        const isOrderGiftWithUnder24Main = !!(
          it.is_gift &&
          (giftScope === 'order' || parentResolution === 'order') &&
          data.has_under24_main
        );

        if (it.is_sku_ends_z) {
          return { excluded: true, lockedOff: true, lockedOn: false, lockReason: 'z' };
        }

        // Quà gắn theo parent line dưới 24m bị khoá. Quà cấp đơn hàng
        // (quà duyệt / quà theo giá trị đơn) cũng bị khoá nếu bill có hàng
        // chính đặc biệt dưới 24m.
        if (isLineGiftUnder24) {
          return { excluded: true, lockedOff: true, lockedOn: false, lockReason: 'under24' };
        }

        if (isOrderGiftWithUnder24Main) {
          return {
            excluded: true,
            lockedOff: true,
            lockedOn: false,
            lockReason: 'under24_order_gift',
          };
        }

        if (isFree) {
          // Cờ đã lưu trong DB là ý muốn lần trước của nhân viên — tôn trọng
          return {
            excluded: !!it.is_under24_promo_danger,
            lockedOff: false,
            lockedOn: false,
            lockReason: '',
          };
        }

        return { excluded: false, lockedOff: false, lockedOn: true, lockReason: 'paid' };
      };

      const mapItem = it => ({ ...it, ...classifyReviewItem(it) });
      const _gi = Array.isArray(data.gift_items) ? data.gift_items.map(mapItem) : [];
      const _mi = Array.isArray(data.main_items) ? data.main_items.map(mapItem) : [];
      const _u24 = Array.isArray(data.under24_main_skus) ? data.under24_main_skus : [];
      const bills = this.buildReviewBills(_gi, _mi, data.promo_split || null);
      this.viettelItemReview = {
        ...this.viettelItemReview,
        isLoading: false,
        hasUnder24Main: !!data.has_under24_main,
        under24MainSkus: _u24,
        giftItems: _gi,
        mainItems: _mi,
        allItems: Array.isArray(data.all_items) ? data.all_items : [],
        taxBillItems: bills.taxBillItems,
        promoBillItems: bills.promoBillItems,
        promoSplit: data.promo_split || null,
        isPromoSplitSale: !!data.is_promo_split_sale,
        statZSkuCount: Number(data.stat_z_sku_count || 0),
        statDangerFlaggedCount: Number(data.stat_danger_flagged_count || 0),
        statZMainCount: Number(data.stat_z_main_count || 0),
        sale_code: String(data.sale_code || ''),
        sale_date: String(data.sale_date || ''),
        customer: cust,
        // Preview chỉ dựng từ những dòng THẬT SỰ lên hoá đơn
        _preview: window.tgsCalcInvoicePreview
          ? window.tgsCalcInvoicePreview([], bills.taxBillItems.filter((it) => !it.excluded), _u24)
          : null,
        // Bill chính rỗng: không có gì phải gửi thuế, KHÔNG phải đơn hỏng
        nothingToSend: !!data.nothing_to_send || bills.taxBillItems.length === 0,
        customerForm: keepCustomerForm
          ? (this.viettelItemReview?.customerForm || {})
          : {
            tax_code: cust.tax_code || '',
            customer_name: cust.name || '',
            company_name: cust.company_name || '',
            address: cust.address || '',
            phone: cust.phone || '',
            email: cust.email || '',
          },
        showCustomerForm: keepCustomerForm
          ? !!this.viettelItemReview?.showCustomerForm
          : false,
      };

      /*
       * ─── ĐƠN ĐÃ CÓ MÃ SỐ THUẾ: TRA LẠI NGAY KHI MỞ MÀN ──────────────────
       *
       * Tên công ty và Địa chỉ chỉ bị khoá khi có kết quả tra cứu trong tay
       * (xem taxLockedFields). Mở lại một đơn đã lưu mà không tra thì hai ô đó
       * mở toang — đúng cái kế toán muốn chặn. Tra ngay lúc mở vừa khoá được
       * ô, vừa lấy lại đúng thông tin mới nhất theo Tổng cục Thuế.
       *
       * Không await: form cứ hiện ra trước, khoá theo sau vài trăm mili giây.
       * Tra hụt (mạng hỏng, mã cá nhân) thì không khoá gì — nhân viên vẫn sửa
       * tay được như cũ, không ai bị kẹt.
       */
      if (!keepCustomerForm) {
        this.taxLookup = this.emptyTaxLookup();
        if (String(cust.tax_code || '').trim()) {
          this.lookupTaxCode();
        }
      }
  },

  /*
   * ═══════════════════════════════════════════════════════════════════════
   * MÀN REVIEW = XEM LẠI HAI BILL ĐÃ TÁCH, KHÔNG PHẢI ĐỂ TICK
   * ═══════════════════════════════════════════════════════════════════════
   *
   * Đơn đã được tách thành hai phiếu bán ngay lúc thanh toán:
   *   • Phiếu gốc <mã>  — đi lên cơ quan thuế
   *   • Phiếu <mã>Z     — hàng mã Z, KHÔNG lên thuế
   *
   * Nhân viên chỉ xem lại cho chắc rồi bấm tiếp; không còn tick/bỏ tick vì
   * việc mặt hàng nào được kèm hoá đơn là do bộ phận cấu hình chính sách
   * quyết định, không phải quyết định ngoài quầy.
   *
   * Đơn CŨ (bán trước khi có tách phiếu) không có phiếu con: gom mọi dòng
   * mang cờ "không gửi thuế" vào khối thứ hai để nhân viên vẫn thấy đủ.
   */
  /*
   * ─── CHIA HAI KHỐI THEO **BILL THẬT**, KHÔNG THEO "CÓ GỬI THUẾ HAY KHÔNG" ──
   *
   * Hai chuyện khác nhau, trước đây bị gộp làm một và gây lỗi:
   *
   *   • NẰM Ở BILL NÀO   — chỉ mã đuôi Z mới sang phiếu tách <mã>Z. Đây là
   *                        chuyện của kho/chứng từ, đã chốt từ lúc thanh toán.
   *   • CÓ GỬI THUẾ KHÔNG — cờ riêng trên từng dòng. Dòng 0đ bị bỏ tích vẫn
   *                        NẰM NGUYÊN trên bill chính, chỉ là không khai thuế,
   *                        xử lý nội bộ.
   *
   * Bản trước đẩy mọi dòng bị bỏ tích sang khối "bill mã Z". Hậu quả nặng: nó
   * bị đếm là "mã Z chưa tách" và CHẶN LUÔN việc gửi thuế của cả đơn — bỏ tích
   * một hộp sữa 0đ là không ra được hoá đơn.
   */
  buildReviewBills(giftItems = [], mainItems = [], promoSplit = null) {
    const all = [...(giftItems || []), ...(mainItems || [])];
    const isZ = (it) => !!it.is_sku_ends_z || it.lockReason === 'z';

    // Bill chính: giữ NGUYÊN mọi dòng không phải mã Z, kể cả dòng đã bỏ tích
    const taxBillItems = all.filter((it) => !isZ(it));

    const promoBillItems = [];

    // Phiếu tách thật (đơn mới) — nguồn chuẩn cho khối "bill mã Z"
    if (promoSplit && Array.isArray(promoSplit.items)) {
      promoSplit.items.forEach((it) => {
        /*
         * BILL Z CHỨA HAI LOẠI DÒNG, ĐỪNG GẮN CHUNG MỘT NHÃN.
         *
         *   • SKU đuôi Z  → hệ thống tự tách, KHOÁ, không đưa lại bill chính.
         *   • SKU thường  → nhân viên tự chuyển xuống, bấm là đưa lại được.
         *
         * Bản đầu gắn cứng lockReason 'z' cho mọi dòng nằm trong bill Z, nên
         * dòng nhân viên vừa chuyển xuống lập tức bị khoá luôn — bấm đưa lại
         * chỉ nhận được câu "hàng mã Z, báo cấp trên" cho một mã chẳng liên
         * quan gì tới Z.
         */
        const isAutoSplit = !!it.is_sku_ends_z || !!it.is_under24_promo_danger;
        promoBillItems.push({
          ...it,
          excluded: true,
          // 'z'/'under24' = hệ thống tự tách; 'moved' = nhân viên tự chuyển.
          // Cả ba đều KHÔNG kéo lại bill chính ở màn này (một chiều).
          lockReason: isAutoSplit ? 'z' : 'moved',
          from_split_ticket: true,
        });
      });
    }

    // Đơn cũ: mã Z chưa được tách, vẫn nằm lẫn trong phiếu chính
    all.filter(isZ).forEach((it) => {
      promoBillItems.push({ ...it, from_split_ticket: false });
    });

    return { taxBillItems, promoBillItems };
  },

  /** Số dòng nằm trên bill chính (gồm cả dòng đã bỏ tích) */
  getReviewTaxBillCount() {
    return (this.viettelItemReview?.taxBillItems || []).length;
  },

  /**
   * Số dòng THẬT SỰ được khai lên hoá đơn thuế.
   *
   * Khác với số dòng trên bill: nhân viên bỏ tích dòng 0đ thì dòng vẫn ở bill
   * chính nhưng không lên hoá đơn. Mọi quyết định kiểu "đơn này còn gì để gửi
   * không" phải hỏi con số này, không phải số dòng của bill.
   */
  getReviewTaxSendCount() {
    return (this.viettelItemReview?.taxBillItems || []).filter((it) => !it.excluded).length;
  },

  getReviewPromoBillCount() {
    return (this.viettelItemReview?.promoBillItems || []).length;
  },
  /** Số bill sẽ in ra sau khi gửi thuế — tối đa 2 */
  getReviewBillCount() {
    return this.getReviewPromoBillCount() > 0 ? 2 : 1;
  },

  /**
   * Còn dòng mã Z NẰM TRONG chính phiếu đang gửi thuế (chưa được tách ra).
   *
   * Bình thường không bao giờ xảy ra vì POS tách ngay lúc thanh toán. Còn sót
   * nghĩa là đơn cũ hoặc có gì bất thường — cơ quan thuế thì không nhận hàng
   * mã Z, nên chặn tại chỗ thay vì gửi lên rồi nhận lỗi.
   */
  getReviewUnsplitPromoItems() {
    return (this.viettelItemReview?.promoBillItems || []).filter(
      (it) => !it.from_split_ticket,
    );
  },

  hasReviewUnsplitPromoItems() {
    return this.getReviewUnsplitPromoItems().length > 0;
  },

  getReviewUnsplitPromoLabel() {
    return this.getReviewUnsplitPromoItems()
      .map((it) => String(it.sku || it.name || '').trim())
      .filter(Boolean)
      .slice(0, 3)
      .join(', ');
  },

  /**
   * Bấm vào một dòng: không đổi được gì, chỉ nói rõ phải báo ai.
   * Đây là chỗ thay cho ô tick cũ.
   */
  /** Dòng này có được phép bật/tắt gửi thuế không */
  canToggleReviewTaxLine(item) {
    return !!item && !item.lockedOff && !item.lockedOn;
  },

  /** Câu giải thích vì sao dòng bị khoá */
  getReviewLineLockNote(item) {
    const label = String(item?.sku || item?.name || 'Dòng này').trim();
    if (item?.lockReason === 'z') {
      return `${label} là hàng mã Z / quà sữa <24m — luôn nằm ngoài hoá đơn thuế. `
        + `Muốn khai lại thì kế toán chỉnh sổ.`;
    }
    if (item?.lockReason === 'under24') {
      return `${label} là quà đi kèm sữa dưới 24 tháng. Luật thuế không cho khuyến mãi nhóm này, `
        + `nên không khai. Muốn khai lại thì kế toán chỉnh sổ.`;
    }
    if (item?.lockReason === 'under24_order_gift') {
      return `${label} là quà-bill của đơn có hàng đặc biệt dưới 24 tháng. `
        + `Hệ thống tự động không đưa dòng quà này lên hóa đơn thuế.`;
    }
    if (item?.lockReason === 'moved') {
      return `${label} đã được chuyển xuống bill Z. Không tự đưa lại bill chính ở đây được — `
        + `muốn khai lên hoá đơn thuế, nhờ kế toán chỉnh sổ.`;
    }
    if (item?.lockReason === 'paid') {
      return `${label} đã thu tiền của khách nên bắt buộc lên hoá đơn thuế, không tắt được.`;
    }
    return '';
  },

  /**
   * BẬT/TẮT GỬI THUẾ CHO MỘT DÒNG.
   *
   * Chỉ mở cho dòng đơn giá 0đ. Hàng đã thu tiền thì bắt buộc khai; hàng mã Z
   * và quà của sữa dưới 24 tháng thì bắt buộc KHÔNG khai. Bấm vào mấy dòng đó
   * chỉ nhận được câu giải thích, không đổi được gì.
   *
   * Tắt/bật xong phải dựng lại CẢ hai khối bill VÀ tờ hoá đơn xem trước bên
   * phải — nếu không, nhân viên bỏ tích một dòng mà tờ hoá đơn vẫn còn dòng đó
   * thì không biết đâu mà lần.
   */
  toggleReviewTaxLine(item) {
    this.askMoveReviewLine(item, 'to_promo');
  },
  /*
   * ═══════════════════════════════════════════════════════════════════════
   * CHUYỂN DÒNG QUA LẠI GIỮA BILL CHÍNH VÀ BILL Z
   * ═══════════════════════════════════════════════════════════════════════
   *
   * Bấm là hỏi lại, xác nhận là BACKEND CHUYỂN THẬT rồi màn này nạp lại từ DB.
   * Không có chuyện "đánh dấu ở giao diện rồi lát nữa mới lưu": nhân viên đóng
   * máy giữa chừng thì sổ vẫn đúng với thứ họ vừa nhìn thấy.
   *
   * Luật đầy đủ ở tgs_pos/docs/bill-z-va-hang-tang.md.
   */

  emptyMoveConfirm() {
    return { show: false, item: null, direction: '', isSaving: false, error: '' };
  },

  /** Dòng do HỆ THỐNG tự tách (mã đuôi Z hoặc quà sữa <24m) — chỉ để hiện nhãn */
  reviewLineIsAutoSplit(item) {
    return !!item?.is_sku_ends_z
      || !!item?.is_under24_promo_danger
      || item?.lockReason === 'z'
      || item?.lockReason === 'under24';
  },

  /** Dòng đang ở bill Z do nhân viên tự chuyển xuống */
  reviewLineMovedByStaff(item) {
    return !!item && !this.reviewLineIsAutoSplit(item);
  },

  /**
   * MỘT CHIỀU: bill chính → bill Z. Dòng đã ở bill Z KHÔNG kéo lại bill chính
   * ở màn này được nữa (kể cả dòng nhân viên tự chuyển). Muốn khai lại thì kế
   * toán chỉnh sổ. Xem docs/bill-z-va-hang-tang.md.
   */
  reviewLineCanReturnToMain() {
    return false;
  },

  /** Mở modal hỏi lại. direction: 'to_promo' (xuống bill Z) | 'to_main' (lên bill chính) */
  askMoveReviewLine(item, direction) {
    if (!item) return;

    if (direction === 'to_main') {
      if (!this.reviewLineCanReturnToMain(item)) {
        this.showToast(
          'info',
          String(item.name || item.sku || 'Dòng này').trim()
            + ' đã ở bill Z — không tự đưa lại bill chính được. '
            + 'Muốn khai lên hoá đơn thuế, nhờ kế toán chỉnh sổ.',
        );
        return;
      }
      this.viettelMoveConfirm = { show: true, item, direction, isSaving: false, error: '' };
      return;
    }

    if (!this.canToggleReviewTaxLine(item)) {
      const note = this.getReviewLineLockNote(item);
      if (note) this.showToast('info', note);
      return;
    }

    this.viettelMoveConfirm = { show: true, item, direction, isSaving: false, error: '' };
  },

  cancelMoveReviewLine() {
    if (this.viettelMoveConfirm?.isSaving) return;
    this.viettelMoveConfirm = this.emptyMoveConfirm();
  },

  async confirmMoveReviewLine() {
    const confirm = this.viettelMoveConfirm || {};
    const item = confirm.item;
    const direction = confirm.direction;
    const saleLedgerId = this.viettelItemReview?.saleLedgerId;

    if (!item || !direction || !saleLedgerId || confirm.isSaving) return;

    this.viettelMoveConfirm = { ...confirm, isSaving: true, error: '' };

    try {
      const formData = new FormData();
      formData.append(
        'action',
        direction === 'to_promo' ? 'tgs_pos_move_line_to_promo_bill' : 'tgs_pos_move_line_to_main_bill',
      );
      formData.append('sale_ledger_id', String(saleLedgerId));
      formData.append('item_id', String(item.item_id));
      formData.append('nonce', window.posTailwindConfig?.nonce || '');

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || '/wp-admin/admin-ajax.php',
        { method: 'POST', body: formData },
      );
      const result = await response.json();

      if (!result?.success) {
        throw new Error(result?.data?.message || 'Không chuyển được dòng hàng.');
      }

      this.viettelMoveConfirm = this.emptyMoveConfirm();
      await this.refreshItemReviewLines();
      this.showToast('success', result?.data?.message || 'Đã chuyển dòng hàng.');
      if (result?.data?.htsoft_warning) {
        this.showToast('warning', 'HTsoft: ' + result.data.htsoft_warning);
      }
    } catch (error) {
      this.viettelMoveConfirm = {
        ...this.viettelMoveConfirm,
        isSaving: false,
        error: error?.message || 'Không chuyển được dòng hàng.',
      };
    }
  },

  /** Nạp lại hai bill từ DB, giữ nguyên thông tin khách đang gõ dở */
  async refreshItemReviewLines() {
    const saleLedgerId = this.viettelItemReview?.saleLedgerId;
    if (!saleLedgerId) return;

    this.viettelItemReview = { ...this.viettelItemReview, isLoading: true };

    try {
      const formData = new FormData();
      formData.append('action', 'tgs_viettel_pos_get_items_for_review');
      formData.append('sale_ledger_id', String(saleLedgerId));
      formData.append('nonce', window.posTailwindConfig?.nonce || '');

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || '/wp-admin/admin-ajax.php',
        { method: 'POST', body: formData },
      );
      const result = await response.json();

      if (!result?.success) {
        throw new Error(result?.data?.message || 'Không tải lại được danh sách sản phẩm.');
      }

      this.applyItemReviewData(result.data || {}, { keepCustomerForm: true });
    } catch (error) {
      this.viettelItemReview = {
        ...this.viettelItemReview,
        isLoading: false,
        message: error?.message || 'Không tải lại được danh sách sản phẩm.',
      };
    }
  },

  /**
   * Enter ở màn review = bấm nút chính. Đơn có hàng dưới 24 tháng thì Enter
   * lần 1 hiện cảnh báo, Enter lần 2 mới gửi.
   *
   * Nghe ở cấp window (modal không phải lúc nào cũng giữ focus) nên phải tự
   * chặn ba thứ: modal đang đóng, con trỏ đang ở ô nhập liệu, và Enter giữ
   * lâu/gõ nhanh làm nhảy luôn qua bước cảnh báo.
   */
  handleItemReviewEnter(event) {
    const review = this.viettelItemReview;
    if (!review?.showModal || review.isLoading || review.isSaving) {
      return;
    }

    const target = event?.target || document.activeElement;
    const tag = String(target?.tagName || '').toUpperCase();
    if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') {
      return;
    }

    if (this.isEnterAutoRepeat(event)) {
      return;
    }

    if (event && typeof event.preventDefault === 'function') {
      event.preventDefault();
    }

    /*
     * Bước này gọi cơ quan thuế rồi in bill nên để nhịp dài hơn: bấm dồn ở đây
     * là gửi trùng hoặc in trùng.
     */
    if (!this.canAcceptEnterAction(500)) {
      return;
    }

    // Đủ chặn bấm đúp (≈0,1–0,25s); chống phát hành trùng đã có khoá ở máy chủ.
    this.blockEnterFor(600);
    this.proceedItemReview();
  },

  closeItemReviewModal() {
    this.viettelItemReview = {
      ...(this.viettelItemReview || {}),
      showModal: false,
      isLoading: false,
      isSaving: false,
      confirmStep: false,
      message: '',
      messageField: '',
    };
  },

  /**
   * HOÃN GỬI THUẾ — đóng màn kiểm tra, để gửi sau.
   *
   * Nhân viên soi preview thấy có gì đó chưa ổn (sai khách xuất hoá đơn, sai
   * mã hàng, cần hỏi lại quản lý) thì phải có đường lùi. Trước đây màn này chỉ
   * có một lối đi duy nhất là gửi.
   *
   * KHÔNG mất gì khi hoãn: đơn đã lưu xong từ trước khi màn này mở, bill vẫn
   * in được cho khách. Đơn nằm nguyên ở màn "Gửi thuế" với trạng thái chưa
   * gửi, lúc nào rảnh mở ra gửi lại.
   *
   * Đang gửi dở thì không cho huỷ: hoá đơn có thể đã phát hành ở phía Viettel,
   * đóng màn lúc đó chỉ làm mất dấu vết chứ không thu hồi được gì.
   */
  cancelItemReviewForLater() {
    // Esc bắt ở window nên vẫn nổ khi màn này đã đóng (x-show chỉ ẩn, phần tử
    // còn nguyên trong DOM) — phải tự soi trạng thái như handleItemReviewEnter.
    const review = this.viettelItemReview;
    if (!review?.showModal || review.isSaving) {
      return;
    }

    this.viettelItemReview = {
      ...review,
      showModal: false,
      isLoading: false,
      isSaving: false,
      confirmStep: false,
      sendState: 'skipped',
      message: '',
    };
    this.receiptTaxSubmissionCompleted = false;

    // Chặn Enter một nhịp: Enter vừa dùng để đóng màn này, đừng để nó rơi
    // xuống màn bill phía dưới và đóng luôn cả bill.
    if (typeof this.blockEnterFor === 'function') {
      this.blockEnterFor(800);
    }

    this.showToast(
      'info',
      'Đã hoãn gửi thuế. Đơn vẫn lưu đầy đủ — vào màn "Gửi thuế" để gửi lại khi cần.',
    );

    // Dù hoãn gửi thuế, bill bán hàng vẫn phải được in cho khách ngay.
    // Gọi tại đây để nhánh "Để sau" có cùng hành vi với nhánh "Gửi thuế".
    this.printAllBillsAfterTax();

    this._notifySaleBillZalo(review.saleLedgerId, 'deferred');

  },

  // Bước 1 → 2 hoặc 2 → xác nhận
  async proceedItemReview() {
    const review = this.viettelItemReview;
    if (!review?.saleLedgerId) return;

    /*
     * ─── Ô BẮT BUỘC THEO LOẠI MÃ SỐ THUẾ ────────────────────────────────
     *
     * Chặn ở ĐÂY vì đây là cái phễu duy nhất: nút "Gửi thuế & in bill" và phím
     * Enter đều chảy qua. Chặn ở nút thì Enter lọt.
     *
     * Đặt TRƯỚC nhánh hỏi "hàng dưới 24 tháng": cái kia là câu xác nhận, cái
     * này là ô còn thiếu. Bắt người ta xác nhận xong mới báo thiếu ô là bắt họ
     * làm lại từ đầu.
     *
     * Mở luôn khối "Khách xuất hoá đơn" — khối đó gập được, báo thiếu mà để nó
     * gập thì nhân viên không thấy ô nào đang trống.
     *
     * `messageField` cho giao diện biết tô đỏ ô nào và dán câu báo ngay dưới ô
     * đó. Khối đỏ cuối cột nằm dưới cả danh sách hàng, đơn dài phải cuộn mới
     * thấy — một mình nó là chưa đủ.
     */
    const buyerCheck =
      typeof this.taxBuyerRequirement === "function"
        ? this.taxBuyerRequirement()
        : { field: "", message: "" };

    if (buyerCheck.message) {
      this.viettelItemReview = {
        ...this.viettelItemReview,
        showCustomerForm: true,
        confirmStep: false,
        message: buyerCheck.message,
        messageField: buyerCheck.field,
      };
      this._focusTaxBuyerField(buyerCheck.field);
      return;
    }

    // Qua được thì xoá dấu đỏ của lần bấm trước, đừng để nó dính lại.
    if (this.viettelItemReview.messageField) {
      this.viettelItemReview = { ...this.viettelItemReview, messageField: "" };
    }

    /*
     * Chỉ DỪNG LẠI HỎI khi đơn có hàng dưới 24 tháng — đó là thứ nhân viên
     * cần để ý thật. Có hàng mã Z thì không hỏi nữa: đơn đã tách sẵn, hỏi lại
     * mỗi đơn chỉ tổ thành thói quen bấm cho qua.
     *
     * Enter lần 1 hiện cảnh báo, Enter lần 2 là gửi luôn.
     */
    if (review.hasUnder24Main && !review.confirmStep) {
      this.viettelItemReview = {
        ...this.viettelItemReview,
        confirmStep: true,
        message: '',
      };
      return;
    }

    await this._sendTaxAndPrintBills();
  },

  /*
   * ═══════════════════════════════════════════════════════════════════════
   * GỬI THUẾ RỒI IN LUÔN — MỘT LẦN BẤM, KHÔNG HỎI THÊM
   * ═══════════════════════════════════════════════════════════════════════
   *
   * Viettel yêu cầu xuất hoá đơn ngay khi bán, công ty yêu cầu in bill ngay
   * cho khách, nên bước này gộp hết: gửi CQT → in đủ số bill đã tách → đánh
   * dấu đã in. Gửi LỖI vẫn in bill và vẫn cho đi tiếp (khách không phải đứng
   * chờ), chỉ hiện cảnh báo để nhân viên gửi lại sau.
   */
  async _sendTaxAndPrintBills() {
    const review = this.viettelItemReview;
    const saleLedgerId = review?.saleLedgerId;
    if (!saleLedgerId) return;

    /*
     * KHÔNG CÓ DÒNG NÀO ĐỂ KHAI thì đừng gọi lên cơ quan thuế.
     *
     * Đơn toàn hàng mã Z (bán bù quà hỏng, đổi quà) rơi vào đây: mã Z không
     * được kèm hoá đơn, mà gọi API rồi nhận lỗi thì nhân viên tưởng máy hỏng.
     * Bill vẫn in bình thường cho khách.
     */
    /*
     * Còn mã Z nằm chung trong phiếu này thì KHÔNG gửi. Máy chủ cũng chặn
     * (filter_and_sort_items_for_tax), nhưng chặn sớm ở đây để nhân viên nhận
     * đúng câu hướng dẫn thay vì một lỗi API khó hiểu.
     */
    /*
     * ĐƠN TOÀN HÀNG MÃ Z — bỏ qua bước gửi thuế, đi thẳng in bill.
     *
     * Phải xét TRƯỚC nhánh "còn mã Z chưa tách" bên dưới. Đơn kiểu này không có
     * gì để tách (tách ra thì phiếu cha rỗng) nên dòng mã Z nằm ngay trong
     * phiếu là ĐÚNG, không phải bất thường. Xét sau thì nó rơi vào nhánh chặn,
     * hiện báo đỏ "chưa tách" và nhân viên không ra được bill — trong khi thực
     * tế chỉ cần in bill cho khách là xong.
     */
    if (this.getReviewTaxSendCount() === 0) {
      this.viettelItemReview = {
        ...this.viettelItemReview,
        isSaving: false,
        showModal: false,
        confirmStep: false,
        sendState: 'skipped',
        message: '',
      };
      this.receiptTaxSubmissionCompleted = false;
      await this.printAllBillsAfterTax();
      this._notifySaleBillZalo(saleLedgerId, 'no_tax');

      /*
       * Nói ĐÚNG lý do vì sao đơn này không có hoá đơn thuế. Hai đường dẫn
       * tới đây khác hẳn nhau:
       *   • bill chính rỗng   → đơn toàn hàng mã Z, không có gì để khai
       *   • bỏ tích hết dòng  → nhân viên chủ động không khai, xử lý nội bộ
       * Ghi cứng một câu thì lần sau mở sổ ra không ai biết đơn đó vì sao
       * trống hoá đơn.
       */
      this.showToast(
        'info',
        this.getReviewTaxBillCount() === 0
          ? 'Đơn không còn dòng nào phải khai — toàn bộ nằm ở bill Z, xử lý nội bộ. Bấm In hóa đơn nếu cần in cho khách.'
          : 'Mọi dòng đều đã bỏ khai thuế — đơn này không phát hành hoá đơn, xử lý nội bộ. Bấm In hóa đơn nếu cần in cho khách.',
      );
      return;
    }

    if (this.hasReviewUnsplitPromoItems()) {
      const label = this.getReviewUnsplitPromoLabel();
      this.viettelItemReview = {
        ...this.viettelItemReview,
        isSaving: false,
        confirmStep: false,
        sendState: 'blocked',
        message: 'Phát hiện mã hàng đuôi Z còn nằm trong phiếu này'
          + (label ? ' (' + label + ')' : '')
          + '. Hàng mã Z phải ở phiếu tách riêng — báo bộ phận cấu hình chính sách kiểm tra đơn này, '
          + 'chưa gửi lên cơ quan thuế được.',
      };
      this.showToast('error', 'Đơn còn mã Z chưa tách — không gửi thuế được.');
      return;
    }

    /*
     * ═══════════════════════════════════════════════════════════════════════
     * SIÊU TỐC: IN BILL NGAY — GỬI THUẾ CHẠY NGẦM
     * ═══════════════════════════════════════════════════════════════════════
     *
     * Mọi bước KIỂM TRA (người mua, xác nhận hàng dưới 24 tháng, mã Z) đã chạy
     * xong ở trên — tới đây là nhân viên đã CHỐT gửi. Khách không cần chờ cơ
     * quan thuế: bill bán hàng không in số/mã tra cứu hoá đơn Viettel.
     *
     * Nên: đóng màn review + in bill NGAY, còn phát hành Viettel → gửi CQT →
     * đẩy VAT sang HTsoft → email → Zalo chạy ngầm, xong thì báo. Mọi dữ liệu
     * gửi đi được CHỤP LẠI tại đây (đơn sau mở ra cũng không lẫn). Chống gửi
     * trùng: máy chủ có khoá + kiểm hoá đơn đã có; nút thuế của đơn này hiện
     * "Đang xử lý" cho tới khi gửi ngầm xong (taxBgPending).
     *
     * Nhánh "Hủy gửi thuế" (cancelItemReviewForLater) KHÔNG đi qua đây —
     * huỷ là không gửi.
     */
    // Chốt cờ loại trừ (gán excludedItemIds đồng bộ ở đầu hàm) + lưu DB chạy nền.
    const exclusionsSaved = this.saveReviewTaxExclusions();
    const snap = {
      saleLedgerId,
      saleCode: String(this.lastOrderInfo?.sale_code || this.lastOrderInfo?.code || ''),
      excludedItemIds: [...(this.viettelItemReview?.excludedItemIds || [])],
      customerForm: { ...(this.viettelItemReview?.customerForm || {}) },
    };

    this.taxBgPending = { ...(this.taxBgPending || {}), [saleLedgerId]: true };
    this.receiptTaxSubmissionCompleted = false;
    this.viettelItemReview = {
      ...this.viettelItemReview,
      isSaving: false,
      showModal: false,
      confirmStep: false,
      sendState: 'sending_bg',
      message: '',
    };

    // Gửi thuế ngầm — KHÔNG await: bill in ngay bên dưới.
    this._sendTaxInBackground(snap, exclusionsSaved);

    // Tôn trọng cấu hình in ban đầu; mặc định bill chỉ hiện để nhân viên tự in.
    await this.printAllBillsAfterTax();
  },

  /** FormData cho ajax phát hành + gửi CQT (tgs_viettel_send_from_sale) từ dữ liệu đã chụp. */
  _buildSendFromSaleForm(saleLedgerId, excludedItemIds, customerForm) {
    const formData = new FormData();
    formData.append("action", "tgs_viettel_send_from_sale");
    formData.append("sale_ledger_id", String(saleLedgerId));
    // Quyết định under24 đã được xử lý ở bước review item trước đó.
    formData.append("force_under24", "1");
    // Danh sách item bị loại từ review modal (máy chủ dùng làm nguồn chuẩn).
    formData.append("excluded_item_ids", JSON.stringify(excludedItemIds || []));
    const cf = customerForm || {};
    const customerOverride = {};
    if (cf.tax_code) customerOverride.customer_tax_code = cf.tax_code;
    if (cf.customer_name) customerOverride.customer_name = cf.customer_name;
    if (cf.company_name) customerOverride.customer_company_name = cf.company_name;
    if (cf.address) customerOverride.customer_address = cf.address;
    if (cf.phone) customerOverride.customer_phone = cf.phone;
    if (cf.email) customerOverride.customer_email = cf.email;
    if (Object.keys(customerOverride).length > 0) {
      formData.append("customer_override", JSON.stringify(customerOverride));
    }
    formData.append("nonce", window.posTailwindConfig?.nonce || "");
    formData.append("blog_id", String(window.posTailwindConfig?.blogId || ""));
    return formData;
  },

  /**
   * Gửi thuế NGẦM cho 1 đơn đã chụp dữ liệu. Không đụng trạng thái màn hình
   * của đơn đang mở (có thể đã là đơn khác) — chỉ báo kết quả bằng thông báo,
   * và chỉ cập nhật nút thuế nếu màn bill vẫn đang là đơn này.
   */
  async _sendTaxInBackground(snap, exclusionsSaved) {
    const id = Number(snap.saleLedgerId || 0);
    const label = snap.saleCode ? ('Đơn ' + snap.saleCode) : ('Đơn #' + id);
    let sendError = '';
    try {
      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        {
          method: "POST",
          body: this._buildSendFromSaleForm(id, snap.excludedItemIds, snap.customerForm),
          // Giữ request sống kể cả khi trang đổi/tải lại ngay sau khi bấm.
          keepalive: true,
        },
      );
      const result = await response.json();
      if (!result?.success) {
        sendError = result?.data?.message || "Không thể gửi hóa đơn lên cục thuế.";
      } else if (result?.data?.timing_ms) {
        console.info('[POS] Gửi thuế ngầm — ' + label + ' — thời gian máy chủ (ms):', result.data.timing_ms);
      }
    } catch (error) {
      sendError = error?.message || "Không thể gửi dữ liệu lên cục thuế.";
    }
    try { await exclusionsSaved; } catch (e) { /* đã log trong saveReviewTaxExclusions */ }

    const pending = { ...(this.taxBgPending || {}) };
    delete pending[id];
    this.taxBgPending = pending;

    // Màn bill vẫn là đơn này → làm mới nút thuế theo kết quả thật.
    if (this.getViettelSaleLedgerId() === id) {
      this.receiptTaxSubmissionCompleted = !sendError;
      if (typeof this.refreshViettelReceiptStatus === 'function') {
        this.refreshViettelReceiptStatus(id, true);
      }
    }

    if (!sendError) {
      this.showToast("success", label + ": đã phát hành hoá đơn & gửi CQT thành công.");
      this._sendInvoiceEmailAfterTax(id, snap.customerForm?.email);
    } else {
      this.showToast(
        "error",
        label + ": gửi thuế CHƯA thành công — " + sendError
          + ' Cứ bán tiếp, gửi lại sau ở Báo cáo → Kiểm tra gửi thuế.',
      );
    }

    // Máy chủ tự đọc lại kết quả phát hành từ sổ Viettel; sendError chỉ là câu dự phòng.
    this._notifySaleBillZalo(id, 'sent', sendError);
  },

  /**
   * Báo máy chủ gửi bill của đơn vừa chốt vào nhóm Zalo đã cấu hình cho shop
   * (tgs_audit_log → Quản trị → Gửi Zalo theo sự kiện).
   *
   * Chỉ gửi local_ledger_id + trạng thái thuế. Mã phiếu, dòng hàng, tiền và
   * kết quả phát hành đều do máy chủ đọc lại từ sổ ngay lúc gửi — shop đẩy
   * HTsoft thì mã đã đổi sang số phiếu HTsoft, trình duyệt có thể còn giữ mã cũ.
   *
   * Chạy nền, không await, nuốt lỗi: tin Zalo cho kế toán không bao giờ được
   * làm chậm hay chặn việc in bill cho khách. Shop chưa bật thì máy chủ trả
   * về ngay, không đọc gì.
   */
  _notifySaleBillZalo(saleLedgerId, taxState, clientError = '') {
    const id = Number(saleLedgerId || 0);
    if (!id) return;

    const cfg = window.posTailwindConfig || {};
    const body = new FormData();
    body.append('action', 'tgs_pos_sale_bill_zalo_notify');
    body.append('nonce', cfg.nonce || '');
    body.append('sale_ledger_id', String(id));
    body.append('tax_state', String(taxState || ''));
    if (clientError) {
      body.append('client_error', String(clientError).slice(0, 300));
    }

    fetch(cfg.ajaxUrl || '/wp-admin/admin-ajax.php', {
      method: 'POST',
      credentials: 'same-origin',
      body,
    }).catch(() => {});
  },

  /**
   * Gửi PDF hoá đơn vào email khách, ngay sau khi phát hành thuế thành công.
   *
   * Dùng LẠI đúng endpoint mà nút "Gửi email" ở trang Danh sách gửi thuế đang
   * dùng (`tgs_viettel_pos_send_invoice_email`) — nó đã lo tải file từ Viettel,
   * dựng nội dung thư và đính kèm. Không dựng đường gửi thứ hai: hai đường là
   * hai mẫu thư, rồi đến lúc lệch thì không ai biết khách nhận được cái nào.
   *
   * ── KHÔNG CÓ EMAIL THÌ IM LẶNG BỎ QUA ────────────────────────────────────
   *
   * Khách lẻ không xuất hoá đơn theo mã số thuế thì ô Email trống, và đó là
   * chuyện bình thường nhất ở quầy. Bắn báo lỗi mỗi đơn như vậy là dạy nhân
   * viên bỏ qua mọi thông báo.
   *
   * Bộ kiểm taxBuyerRequirementError() đã bắt buộc điền email cho mã cá nhân
   * từ trước khi tới được đây, nên trống ở đây nghĩa là đơn không cần gửi.
   *
   * ── CHẠY NỀN, KHÔNG CHẶN ────────────────────────────────────────────────
   *
   * Không `await` ở nơi gọi. Gửi thư mất vài giây (tải PDF từ Viettel rồi mới
   * gửi), mà lúc đó khách đang đứng chờ bill. Thư gửi được hay không cũng
   * không đổi việc phải in bill.
   */
  _sendInvoiceEmailAfterTax(saleLedgerId, emailOverride) {
    const email = String(
      emailOverride ?? (this.viettelItemReview?.customerForm?.email || ''),
    ).trim();

    if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      return;
    }

    const cfg = window.posTailwindConfig || {};
    const body = new FormData();
    body.append('action', 'tgs_viettel_pos_send_invoice_email');
    body.append('sale_ledger_id', String(saleLedgerId));
    body.append('to_email', email);
    body.append('nonce', cfg.nonce || '');
    /*
     * blog_id: máy chủ dùng nó để nhảy đúng site trong multisite trước khi tra
     * bảng hoá đơn (bootstrap_requested_blog_context). Thiếu thì tra nhầm site
     * và báo "không tìm thấy hoá đơn".
     */
    body.append('blog_id', String(cfg.blogId || cfg.blog_id || ''));

    fetch(cfg.ajaxUrl || '/wp-admin/admin-ajax.php', { method: 'POST', body })
      .then((res) => res.json())
      .then((json) => {
        if (json?.success) {
          this.showToast('success', 'Đã gửi hoá đơn tới ' + email);
          return;
        }
        /*
         * Báo rõ ràng khi hỏng, KHÔNG nuốt lỗi.
         *
         * Đây là việc chạy ngầm — không báo thì nhân viên đinh ninh khách đã
         * nhận được, tới lúc khách gọi hỏi thì đơn đã xong từ lâu.
         */
        this.showToast(
          'warning',
          'Hoá đơn đã phát hành nhưng CHƯA gửi được email: '
            + (json?.data?.message || 'lỗi không rõ')
            + '. Gửi lại ở màn Danh sách gửi thuế.',
        );
      })
      .catch(() => {
        this.showToast(
          'warning',
          'Hoá đơn đã phát hành nhưng CHƯA gửi được email tới ' + email
            + '. Gửi lại ở màn Danh sách gửi thuế.',
        );
      });
  },

  /**
   * Có được TỰ ĐỘNG gọi lệnh in sau khi ra đơn không.
   *
   * Mặc định BẬT. Chrome vẫn có thể hiện Print Preview; để bỏ bước bấm Print,
   * cần khởi chạy Chrome với --kiosk-printing.
   *
   * Bật lại: xem posTailwindConfig.autoPrintBill ở pos-layout-tailwind.php.
   */
  isAutoPrintBillEnabled() {
    return Number(window.posTailwindConfig?.autoPrintBill ?? 1) === 1;
  },

  /**
   * In toàn bộ bill của đơn vừa bán: bill chính, và bill mã Z nếu đơn có tách.
   * Chỉ chạy khi bật tự động in; còn lại chỉ nhắc một câu.
   */
  async printAllBillsAfterTax() {
    if (!this.isAutoPrintBillEnabled()) {
      // Bill đang hiện sẵn trên màn hình rồi, chỉ nhắc một câu cho khỏi chờ in
      this.showToast('info', 'Đơn đã tạo xong. Bấm In bill nếu cần in cho khách.');
      return;
    }

    try {
      if (typeof this.printReceipt === 'function') {
        await this.printReceipt();
      }

    } catch (error) {
      console.error('Auto print bills error:', error);
      this.showToast('warning', 'Chưa in được đầy đủ bill. Vào Đơn hàng để in lại.');
    }
  },

  /** One print job: saved main bill first, then its saved Z bill on a new page. */
  async prepareReceiptPrintBatch(fallbackHtml) {
    const mainId = Number(this.lastOrderInfo?.order_id || this.lastOrderInfo?.sale_ledger_id || 0);
    if (!mainId) throw new Error('Không tìm thấy phiếu bán đã lưu để in.');
    const readOrder = (id) => this._readOrderForPrint(id);
    // Lúc lưu đơn, máy chủ đã báo đơn này có tách bill Z hay không. Không tách
    // (đa số đơn) thì in luôn bill đang hiện — khỏi gọi máy chủ thêm lần nào.
    const info = this.lastOrderInfo || {};
    if (
      Object.prototype.hasOwnProperty.call(info, 'has_promo_split')
      && Number(info.has_promo_split || 0) === 0
      && !info.promo_split
    ) {
      return { html: fallbackHtml, promoLedgerId: 0 };
    }
    // Đơn trả QR không mang cờ trên. Nhưng màn kiểm tra gửi thuế vừa đọc đơn
    // này từ máy chủ và đã biết nó có bill Z hay không — dùng luôn, khỏi đọc lại.
    const rv = this.viettelItemReview || {};
    if (
      Number(rv.saleLedgerId || 0) === mainId
      && Array.isArray(rv.allItems) && rv.allItems.length > 0
      && !rv.promoSplit && !rv.isPromoSplitSale
    ) {
      return { html: fallbackHtml, promoLedgerId: 0 };
    }
    // ĐƠN CÓ BILL Z: phải đọc cả phiếu chính lẫn phiếu Z từ máy chủ (bill đang
    // hiện trên màn hình còn lẫn hàng mã Z, không dùng để in được).
    // Hai phiếu đã được ĐỌC SẴN từ lúc bill hiện ra (prefetchReceiptPrintBatch)
    // nên tới đây thường có ngay; chưa có thì đọc 2 phiếu SONG SONG.
    let main = null;
    let promo = null;
    let promoReadId = 0; // mã phiếu đã dùng để đọc "promo"
    const pre = this._printBatchPrefetch;
    if (pre && pre.mainId === mainId) {
      try {
        [main, promo] = await pre.promise;
        promoReadId = pre.promoId;
      } catch (e) { main = null; promo = null; }
    }
    if (!main) {
      const knownPromoId = this._knownPromoLedgerId(mainId);
      if (knownPromoId) {
        [main, promo] = await Promise.all([readOrder(mainId), readOrder(knownPromoId)]);
        promoReadId = knownPromoId;
      } else {
        main = await readOrder(mainId);
      }
    }
    const promoLedgerId = Number(main.promo_split?.order_id || main.promo_split?.sale_ledger_id || 0);
    if (!promoLedgerId || promoLedgerId === mainId) return { html: fallbackHtml, promoLedgerId: 0 };
    // Phiếu Z đọc sẵn phải ĐÚNG là phiếu Z mà phiếu chính trỏ tới; lệch thì đọc lại.
    if (!promo || promoReadId !== promoLedgerId) {
      promo = await readOrder(promoLedgerId);
    }
    const helper = window.TGSReceiptTemplate;
    if (!helper?.generate || !helper?.getPrintStyles) throw new Error('Thiếu mẫu in hóa đơn. Vui lòng tải lại POS.');
    const store = this.getReceiptStoreConfig();
    const bills = [main, promo].map((order) =>
      '<section class="receipt-batch-page">' + helper.generate(order, store)
        .replace('id="receipt-content"', 'class="receipt-batch-content"') + '</section>',
    );
    return {
      promoLedgerId,
      html: '<style>' + helper.getPrintStyles().replaceAll('#receipt-content', '.receipt-batch-content')
        + '.receipt-batch-page + .receipt-batch-page { break-before: page; page-break-before: always; }</style>'
        + bills.join(''),
    };
  },

  /** Đọc chi tiết một phiếu bán đã lưu để dựng bill in. */
  async _readOrderForPrint(id) {
    const fd = new FormData();
    fd.append('action', 'tgs_pos_get_order_detail');
    fd.append('order_id', String(id));
    fd.append('nonce', window.posTailwindConfig?.nonce || '');
    const response = await fetch(window.posTailwindConfig?.ajaxUrl || '/wp-admin/admin-ajax.php', {
      method: 'POST', body: fd,
    });
    const result = await response.json();
    if (!response.ok || !result?.success || !result.data) {
      throw new Error(result?.data?.message || 'Không tải đủ hóa đơn. Vui lòng thử in lại.');
    }
    return result.data;
  },

  /** Mã phiếu Z của đơn vừa bán nếu ĐÃ BIẾT (từ lúc lưu đơn / màn gửi thuế); 0 nếu chưa biết. */
  _knownPromoLedgerId(mainId) {
    const pick = (p) => Number(p?.order_id || p?.sale_ledger_id || 0);
    const fromSave = pick(this.lastOrderInfo?.promo_split);
    if (fromSave && fromSave !== mainId) return fromSave;
    const rv = this.viettelItemReview || {};
    if (Number(rv.saleLedgerId || 0) === mainId) {
      const fromReview = pick(rv.promoSplit);
      if (fromReview && fromReview !== mainId) return fromReview;
    }
    return 0;
  },

  /**
   * ĐỌC SẴN 2 phiếu của đơn có bill Z ngay khi bill hiện ra, để lúc bấm in
   * không phải chờ máy chủ. Đơn không có bill Z thì không làm gì.
   * Gọi lại sau khi sửa ghi chú đơn để bill in ra đúng ghi chú mới.
   */
  prefetchReceiptPrintBatch() {
    const mainId = Number(this.lastOrderInfo?.order_id || this.lastOrderInfo?.sale_ledger_id || 0);
    const promoId = mainId ? this._knownPromoLedgerId(mainId) : 0;
    if (!mainId || !promoId) {
      this._printBatchPrefetch = null;
      return;
    }
    const promise = Promise.all([this._readOrderForPrint(mainId), this._readOrderForPrint(promoId)]);
    promise.catch(() => { /* lúc in sẽ đọc lại */ });
    this._printBatchPrefetch = { mainId, promoId, promise };
  },

  /**
   * In bill của PHIẾU TÁCH (mã Z). Phiếu này là một phiếu bán riêng nên phải
   * đọc lại dữ liệu của nó rồi dựng bill bằng đúng mẫu bill đang dùng.
   */
  async printSplitPromoBill(promoLedgerId) {
    const formData = new FormData();
    formData.append('action', 'tgs_pos_get_order_detail');
    formData.append('order_id', String(promoLedgerId));
    formData.append('nonce', window.posTailwindConfig?.nonce || '');

    const response = await fetch(
      window.posTailwindConfig?.ajaxUrl || '/wp-admin/admin-ajax.php',
      { method: 'POST', body: formData },
    );
    const result = await response.json();
    if (!result?.success) {
      throw new Error(result?.data?.message || 'Không đọc được phiếu khuyến mãi để in.');
    }

    const order = result.data || {};
    const helper = window.TGSReceiptTemplate;
    if (!helper || typeof helper.generate !== 'function') {
      throw new Error('Thiếu mẫu bill để in phiếu khuyến mãi.');
    }

    const html = helper.generate(order, this.getReceiptStoreConfig());
    await helper.printHtmlContent(html, {
      title: order.code || 'Phiếu khuyến mãi',
      waitForPrintCompletion: true,
    });
  },

  /** Cấu hình cửa hàng dùng chung cho mẫu bill */
  getReceiptStoreConfig() {
    const cfg = window.posTailwindConfig || {};
    return {
      name: cfg.storeName || '',
      phone: cfg.storePhone || '',
      website: cfg.storeWebsite || '',
      address: cfg.storeAddress || '',
      hours: cfg.storeHours || '',
      logo: cfg.storeLogo || '',
      defaultLogo: cfg.defaultLogo || '',
    };
  },

  /**
   * Lưu cờ loại-trừ-thuế của mọi dòng xuống DB, rồi ghi lại danh sách id bị
   * loại để gửi kèm request phát hành.
   *
   * Lỗi mạng ở bước này KHÔNG chặn việc bán: đơn đã lưu xong, bill vẫn phải in
   * cho khách. Danh sách loại trừ vẫn đi kèm request nên hoá đơn lần này vẫn
   * đúng; chỉ là lần gửi lại sau đó phải bỏ tích lại bằng tay.
   */
  async saveReviewTaxExclusions() {
    const review = this.viettelItemReview || {};
    const saleLedgerId = Number(review.saleLedgerId || 0);
    const allItems = [...(review.giftItems || []), ...(review.mainItems || [])];

    const excludedItemIds = allItems.filter((it) => it.excluded).map((it) => it.item_id);
    this.viettelItemReview = { ...review, excludedItemIds };

    if (!saleLedgerId || allItems.length === 0) {
      return;
    }

    try {
      const formData = new FormData();
      formData.append('action', 'tgs_viettel_pos_update_danger_flags');
      formData.append('sale_ledger_id', String(saleLedgerId));
      formData.append('item_flags', JSON.stringify(allItems.map((it) => ({
        item_id: it.item_id,
        danger_flag: it.excluded ? 1 : 0,
      }))));
      formData.append('nonce', window.posTailwindConfig?.nonce || '');
      formData.append('blog_id', String(window.posTailwindConfig?.blogId || ''));

      await fetch(window.posTailwindConfig?.ajaxUrl || '/wp-admin/admin-ajax.php', {
        method: 'POST',
        body: formData,
      });
    } catch (error) {
      console.error('[POS] Không lưu được cờ loại trừ thuế:', error);
    }
  },
  // Mở popup theo dõi gửi CQT từ popup in hóa đơn POS.
  openViettelCQTModal(options = {}) {
    const saleLedgerId = this.getViettelSaleLedgerId();

    if (!saleLedgerId) {
      this.showToast("error", "Không tìm thấy mã đơn bán để gửi cục thuế.");
      return;
    }

    const autoSend = !!options?.autoSend;
    const autoRetry = !!options?.autoRetry;
    const under24Skus = Array.isArray(this.lastOrderInfo?.under24_main_skus)
      ? this.lastOrderInfo.under24_main_skus
      : [];

    this.viettelCQT = {
      ...(this.viettelCQT || {}),
      showModal: true,
      isViewOnly: false,
      isSending: false,
      isLoadingLogs: false,
      saleLedgerId,
      hasUnder24: !!this.lastOrderInfo?.has_under24_main_items,
      under24Skus,
      statusMessage: '',
      latestInvoice: null,
      logs: [],
      showDevLogs: false,
      cqtSentSuccess: false,
      statusSaleLedgerId: saleLedgerId,
      isCheckingStatus: false,
    };

    this.fetchViettelCQTLogs();

    // Sau khi nhân viên xác nhận ở modal review, hệ thống tự gửi luôn để giảm thao tác.
    if (autoRetry) {
      this.viettelCQT = {
        ...(this.viettelCQT || {}),
        statusMessage: "Đang gửi lại hóa đơn, hệ thống sẽ không tạo trùng hóa đơn đã phát hành...",
      };
      setTimeout(() => {
        this.retryViettelCQT();
      }, 0);
    } else if (autoSend) {
      this.viettelCQT = {
        ...(this.viettelCQT || {}),
        statusMessage: "Đang tự động gửi hóa đơn lên cục thuế...",
      };
      setTimeout(() => {
        this.sendViettelCQT();
      }, 0);
    }
  },

  closeViettelCQTModal() {
    this.viettelCQT = {
      ...(this.viettelCQT || {}),
      showModal: false,
      isSending: false,
      isLoadingLogs: false,
      statusMessage: "",
      showDevLogs: false,
    };
  },

  async fetchViettelCQTLogs() {
    const saleLedgerId = Number(this.viettelCQT?.saleLedgerId || 0);
    if (!saleLedgerId) return;

    this.viettelCQT = {
      ...(this.viettelCQT || {}),
      isLoadingLogs: true,
    };

    try {
      const formData = new FormData();
      formData.append("action", "tgs_viettel_get_sale_debug_log");
      formData.append("sale_ledger_id", String(saleLedgerId));
      formData.append("limit", "20");
      formData.append("nonce", window.posTailwindConfig?.nonce || "");
      formData.append("blog_id", String(window.posTailwindConfig?.blogId || ""));

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        {
          method: "POST",
          body: formData,
        },
      );
      const result = await response.json();

      if (!result?.success) {
        throw new Error(result?.data?.message || "Không thể tải log gửi thuế.");
      }

      const payload = result?.data || {};
      const latestInvoice = payload?.latest_invoice || null;
      this.viettelCQT = {
        ...(this.viettelCQT || {}),
        isLoadingLogs: false,
        isCheckingStatus: false,
        statusSaleLedgerId: saleLedgerId,
        latestInvoice,
        logs: Array.isArray(payload?.logs) ? payload.logs : [],
        cqtSentSuccess: !!latestInvoice && (
          String(latestInvoice.invoice_state || "").toLowerCase() === "done"
          || Number(latestInvoice.send_cqt_status || 0) === 1
        ),
      };
    } catch (error) {
      console.error("Fetch Viettel CQT logs error:", error);
      this.viettelCQT = {
        ...(this.viettelCQT || {}),
        isLoadingLogs: false,
        isCheckingStatus: false,
        statusMessage: error?.message || "Không thể tải log gửi thuế.",
      };
    }
  },

  // Gửi phát hành + gửi CQT qua AJAX của plugin tgs-viettel-invoice.
  async sendViettelCQT() {
    const saleLedgerId = Number(this.viettelCQT?.saleLedgerId || 0);
    if (!saleLedgerId) {
      this.showToast("error", "Thiếu mã đơn bán.");
      return;
    }

    if (this.viettelCQT?.isSending) {
      return;
    }

    this.viettelCQT = {
      ...(this.viettelCQT || {}),
      isSending: true,
      statusMessage: "",
    };

    try {
      const formData = new FormData();
      formData.append("action", "tgs_viettel_send_from_sale");
      formData.append("sale_ledger_id", String(saleLedgerId));
      // Quyết định under24 đã được xử lý ở bước review item trước đó.
      formData.append("force_under24", "1");
      // Truyền thẳng danh sách item bị loại từ review modal (belt-and-suspenders, độc lập với DB)
      formData.append(
        "excluded_item_ids",
        JSON.stringify(this.viettelItemReview?.excludedItemIds || []),
      );
      // Truyền thông tin khách hàng nếu có thay đổi
      const cf = this.viettelItemReview?.customerForm || {};
      const customerOverride = {};
      if (cf.tax_code) customerOverride.customer_tax_code = cf.tax_code;
      if (cf.customer_name) customerOverride.customer_name = cf.customer_name;
      if (cf.company_name) customerOverride.customer_company_name = cf.company_name;
      if (cf.address) customerOverride.customer_address = cf.address;
      if (cf.phone) customerOverride.customer_phone = cf.phone;
      if (cf.email) customerOverride.customer_email = cf.email;
      if (Object.keys(customerOverride).length > 0) {
        formData.append("customer_override", JSON.stringify(customerOverride));
      }
      formData.append("nonce", window.posTailwindConfig?.nonce || "");
      formData.append("blog_id", String(window.posTailwindConfig?.blogId || ""));

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        {
          method: "POST",
          body: formData,
        },
      );
      const result = await response.json();

      if (!result?.success) {
        const payload = result?.data || {};
        throw new Error(payload?.message || "Không thể gửi hóa đơn lên cục thuế.");
      }

      const data = result?.data || {};
      if (data?.timing_ms) {
        // Đo từng bước phía máy chủ (ms, cộng dồn từ lúc nhận request) — soi chậm ở đâu.
        console.info('[POS] Gửi thuế — thời gian máy chủ (ms):', data.timing_ms);
      }
      this.receiptTaxSubmissionCompleted = true;
      this.showToast(
        "success",
        data?.message || "Đã phát hành hóa đơn và gửi CQT thành công.",
      );
      // Tải log chạy NỀN: log chỉ để xem ở màn theo dõi, thu ngân không phải chờ nó.
      this.fetchViettelCQTLogs();
      this.viettelCQT = {
        ...(this.viettelCQT || {}),
        isViewOnly: true,
        isSending: false,
        statusMessage: data?.message || "Đã phát hành hóa đơn và gửi CQT thành công.",
        cqtSentSuccess: true,
      };
    } catch (error) {
      this.receiptTaxSubmissionCompleted = false;
      console.error("Send Viettel CQT error:", error);
      this.viettelCQT = {
        ...(this.viettelCQT || {}),
        isSending: false,
        statusMessage: error?.message || "Không thể gửi dữ liệu lên cục thuế.",
      };
      this.showToast(
        "error",
        error?.message || "Không thể gửi dữ liệu lên cục thuế.",
      );
      this.fetchViettelCQTLogs();
    }
  },

  // Gửi lại theo trạng thái đã lưu: nếu đã issue thì chỉ gửi lại CQT;
  // chỉ phát hành lại khi lần trước chưa issue thành công.
  /** Lỗi lần gửi vừa rồi có phải do thông tin NGƯỜI MUA không */
  isViettelBuyerError() {
    const msg = String(this.viettelCQT?.statusMessage || '').toUpperCase();
    return msg.includes('BUYER')
      || msg.includes('MÃ SỐ THUẾ')
      || msg.includes('MA SO THUE')
      || msg.includes('TAX_CODE');
  },

  /**
   * QUAY LẠI MÀN KIỂM TRA ĐỂ SỬA NGƯỜI MUA.
   *
   * Viettel từ chối vì mã số thuế người mua sai thì màn "đang gửi" chỉ có nút
   * Gửi lại — bấm bao nhiêu lần cũng sai y như cũ, vì không có chỗ nào sửa
   * được thông tin khách. Phải đưa nhân viên về đúng cái form đã nhập, mở sẵn
   * khối khách hàng ra.
   *
   * Đơn đã lưu và hoá đơn CHƯA phát hành thành công nên quay lại an toàn.
   */
  reopenItemReviewToFixBuyer() {
    const saleLedgerId = Number(this.viettelCQT?.saleLedgerId || 0);
    if (!saleLedgerId) return;

    this.closeViettelCQTModal();
    this.viettelItemReview = {
      ...(this.viettelItemReview || {}),
      saleLedgerId,
      showModal: true,
      showCustomerForm: true,
      isSaving: false,
      confirmStep: false,
      sendState: '',
      message: 'Cơ quan thuế từ chối thông tin người mua. Sửa lại rồi gửi tiếp.',
    };
    this.blockEnterFor(900);
  },
  async retryViettelCQT() {
    const saleLedgerId = Number(this.viettelCQT?.saleLedgerId || 0);
    if (!saleLedgerId || this.viettelCQT?.isSending) return;

    /*
     * Đường "gửi lại" cũng phải qua ĐÚNG bộ kiểm của lần gửi đầu.
     *
     * Nút này hay được bấm ngay sau khi cơ quan thuế từ chối THÔNG TIN NGƯỜI
     * MUA — tức chỗ đang sai chính là mấy ô này. Bỏ qua kiểm ở đây thì nhân
     * viên bấm gửi lại với đúng dữ liệu vừa bị từ chối, và ăn thêm một lần từ
     * chối nữa.
     */
    const buyerCheck =
      typeof this.taxBuyerRequirement === "function"
        ? this.taxBuyerRequirement()
        : { field: "", message: "" };

    if (buyerCheck.message) {
      this.viettelItemReview = {
        ...(this.viettelItemReview || {}),
        showModal: true,
        showCustomerForm: true,
        confirmStep: false,
        message: buyerCheck.message,
        messageField: buyerCheck.field,
      };
      this._focusTaxBuyerField(buyerCheck.field);
      return;
    }

    this.viettelCQT = {
      ...(this.viettelCQT || {}),
      isSending: true,
      statusMessage: "Đang gửi lại hóa đơn...",
    };

    try {
      const formData = new FormData();
      formData.append("action", "tgs_viettel_pos_retry_invoice");
      formData.append("sale_ledger_id", String(saleLedgerId));
      formData.append(
        "excluded_item_ids",
        JSON.stringify(this.viettelItemReview?.excludedItemIds || []),
      );

      const cf = this.viettelItemReview?.customerForm || {};
      const customerOverride = {};
      if (cf.tax_code) customerOverride.customer_tax_code = cf.tax_code;
      if (cf.customer_name) customerOverride.customer_name = cf.customer_name;
      if (cf.company_name) customerOverride.customer_company_name = cf.company_name;
      if (cf.address) customerOverride.customer_address = cf.address;
      if (cf.phone) customerOverride.customer_phone = cf.phone;
      if (cf.email) customerOverride.customer_email = cf.email;
      if (Object.keys(customerOverride).length > 0) {
        formData.append("customer_override", JSON.stringify(customerOverride));
      }

      formData.append("nonce", window.posTailwindConfig?.nonce || "");
      formData.append("blog_id", String(window.posTailwindConfig?.blogId || ""));

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        { method: "POST", body: formData },
      );
      const result = await response.json();
      if (!result?.success) {
        throw new Error(result?.data?.message || "Không thể gửi lại hóa đơn.");
      }

      const message = result?.data?.message || "Đã gửi lại hóa đơn thành công.";
      await this.fetchViettelCQTLogs();
      this.receiptTaxSubmissionCompleted = true;
      this.viettelCQT = {
        ...(this.viettelCQT || {}),
        isViewOnly: true,
        isSending: false,
        statusMessage: message,
        cqtSentSuccess: true,
      };
      this.showToast("success", message);
    } catch (error) {
      this.receiptTaxSubmissionCompleted = false;
      this.viettelCQT = {
        ...(this.viettelCQT || {}),
        isSending: false,
        statusMessage: error?.message || "Không thể gửi lại hóa đơn.",
        cqtSentSuccess: false,
      };
      this.showToast("error", error?.message || "Không thể gửi lại hóa đơn.");
      await this.fetchViettelCQTLogs();
    }
  },

  // [TGS-VIETTEL-INVOICE::POS-INTEGRATION] END

  closeQRModal() {
    this.stopVtbPolling('cancelled');
    this.stopQrCountdown();
    this.showQrManualConfirmModal = false;
    this.showQRModal = false;
    this.qrImageUrl = "";
    this.qrModalMode = "payment";
    this.qrPreviewAmount = 0;
    this.qrPreviewMemo = "";
    this.qrPreviewTitle = "";
    this.qrOrderId = null;
    this.qrSaleLedgerId = null;
    this.selectedGateway = null;
    this.qrGatewayInfo = null;
    this.qrIsExpired = false;
    this.isRegeneratingQr = false;
    this.qrExpiresAtTs = 0;
    this.qrServerNowTs = 0;
    this.qrCountdownLabel = "5:00";
  },
};
