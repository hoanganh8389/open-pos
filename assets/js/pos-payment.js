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

    const invoiceCode =
      (typeof this.getCurrentInvoiceCodeDisplay === "function"
        ? this.getCurrentInvoiceCodeDisplay()
        : "") || this.receiptNo || "POS";
    const memo = String(invoiceCode).trim() || "POS";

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
    this.qrCheckAttempts = 0;
    this.generateQRCode({ amount, memo });
    this.showQRModal = true;
  },

  generateQRCode(options = {}) {
    if (!this.bankInfo) return;

    const amount =
      Number(options.amount ?? this.getReceiptTotalWithTax() ?? 0) || 0;
    const bankId = this.bankInfo.bankId || "";
    const accountNo = this.bankInfo.accountNo || "";
    const accountName = this.bankInfo.accountName || "";
    const template = "compact2";
    const memo = String(options.memo || this.receiptNo || "POS");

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

    const memo = String(this.receiptNo || this.lastOrderInfo?.sale_code || "POS-TAM");
    this.qrModalMode = "split_preview";
    this.qrPreviewAmount = amount;
    this.qrPreviewMemo = memo;
    this.qrPreviewTitle = row?.label || "Chuyển khoản";
    this.selectedGateway = null;
    this.qrGatewayInfo = null;
    this.qrOrderId = null;
    this.qrSaleLedgerId = null;
    this.qrCheckAttempts = 0;
    this.generateQRCode({ amount, memo });
    this.showQRModal = true;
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
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap">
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
    const memo = String(this.receiptNo || this.lastOrderInfo?.sale_code || "POS");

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
    this.qrCheckAttempts = 0;
    this.generateQRCode({ amount, memo });
    this.showQRModal = true;
  },

  async confirmBankTransfer({ skipVerify = false } = {}) {
    // Đối với phương thức chuyển khoản qua WooCommerce gateway:
    // KHÔNG cho phép đóng QR / mở phiếu thu nếu chưa thực sự nhận được thông báo thanh toán từ server
    // (server-side sẽ được app mobile cập nhật khi có biến động số dư).
    const isWooGateway =
      (typeof this.paymentMethod === "string" &&
        this.paymentMethod.startsWith("ttck_up_")) ||
      (this.selectedGateway?.id
        ? this.isQrPaymentMethod(this.selectedGateway.id)
        : false) ||
      Number(this.qrOrderId || 0) > 0;

    if (!skipVerify && isWooGateway && this.qrOrderId) {
      if (this.isVerifyingBankTransfer) return;
      this.isVerifyingBankTransfer = true;
      try {
        const formData = new FormData();
        formData.append("action", "tgs_pos_check_payment_status");
        formData.append("wc_order_id", this.qrOrderId);
        formData.append("sale_ledger_id", this.qrSaleLedgerId || 0);
        // Nhân viên chủ động bấm "Đã thanh toán" → buộc commit ledger ngay,
        // không cần đợi biến động số dư từ ngân hàng (trách nhiệm của nhân viên).
        formData.append("force_commit", "1");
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

        if (!data?.success) {
          this.showToast(
            "error",
            data?.data?.message || "Không thể xác nhận thanh toán.",
          );
          return;
        }

        if (!data.data?.payment_synced) {
          this.showToast(
            "error",
            data?.data?.message ||
              "Không thể đồng bộ phiếu thu POS. Vui lòng thử lại.",
          );
          return;
        }

        if (data.data?.manual_confirmed) {
          this.showToast(
            "success",
            "Đã xác nhận thanh toán thủ công và lưu đơn.",
          );
        }

        // Cập nhật thông tin đơn (sale_code/order_id mới) từ commit deferred
        this.applyPaidOrderResponse(data.data);
      } catch (error) {
        console.error("Verify bank transfer error:", error);
        this.showToast("error", "Không thể xác nhận thanh toán.");
        return;
      } finally {
        this.isVerifyingBankTransfer = false;
      }
    }

    this.stopPaymentAutoCheck();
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

    const newSaleId = Number(payload.order_id || 0);
    const newSaleCode = payload.sale_code || "";

    this.lastOrderInfo = {
      ...(this.lastOrderInfo || {}),
      ...payload,
    };

    if (newSaleCode) {
      this.receiptNo = newSaleCode;
    }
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

    // Nếu commit deferred (cart chưa xóa khi submit) thì xóa giỏ ở đây
    if (typeof this.clearCart === "function" && this.getCurrentTab && this.getCurrentTab().cart.length > 0) {
      this.clearCart();
      this.clearCustomer();
      this.clearSelectedRewards();
      if (typeof this.resetCurrentTabInvoiceMeta === "function") {
        this.resetCurrentTabInvoiceMeta();
      }
    }
  },

  startPaymentAutoCheck() {
    this.stopPaymentAutoCheck();

    const maxAttempts = 40;

    this.qrPollingInterval = setInterval(async () => {
      this.qrCheckAttempts++;

      if (this.qrCheckAttempts >= maxAttempts) {
        this.stopPaymentAutoCheck();
        this.showToast("info", "Hết thời gian chờ. Vui lòng kiểm tra lại.");
        return;
      }

      try {
        const formData = new FormData();
        formData.append("action", "tgs_pos_check_payment_status");
        formData.append("wc_order_id", this.qrOrderId);
        formData.append("sale_ledger_id", this.qrSaleLedgerId || 0);
        formData.append("nonce", window.posTailwindConfig?.nonce || "");

        const response = await fetch(
          window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
          { method: "POST", body: formData },
        );
        const rawText = await response.text();
        const jsonStart = rawText.indexOf("{");
        if (jsonStart < 0) {
          throw new Error("Invalid payment polling response");
        }
        const data = JSON.parse(rawText.slice(jsonStart));

        if (!data.success) {
          this.stopPaymentAutoCheck();
          this.showToast(
            "error",
            data?.data?.message || "Không thể đồng bộ trạng thái thanh toán QR.",
          );
          return;
        }

        if (data.data.is_paid) {
          if (!data.data.payment_synced) {
            this.stopPaymentAutoCheck();
            this.showToast(
              "error",
              "Đơn đã thanh toán nhưng chưa đồng bộ được phiếu thu POS.",
            );
            return;
          }

          // Hoà thông tin sale mới (đã commit ledger) vào lastOrderInfo + xóa giỏ
          this.applyPaidOrderResponse(data.data);

          this.lastOrderPayment = {
            ...(this.lastOrderPayment || {}),
            method: data.data.payment_method || this.lastOrderPayment?.method,
          };

          this.stopPaymentAutoCheck();
          this.showToast("success", "Đã thanh toán thành công!");
          this.confirmBankTransfer({ skipVerify: true });
        }
      } catch (error) {
        console.error("Auto-check error:", error);
      }
    }, 3000);
  },

  stopPaymentAutoCheck() {
    if (this.qrPollingInterval) {
      clearInterval(this.qrPollingInterval);
      this.qrPollingInterval = null;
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
   */
  openPaidReceiptWithViettelReview() {
    // Màn hoá đơn vừa bật lên: cho tĩnh một nhịp rồi mới nhận Enter, tránh
    // Enter của bước thanh toán đóng luôn bill vừa hiện ra.
    if (typeof this.blockEnterFor === 'function') {
      this.blockEnterFor(900);
    }

    this.isPrintPending = true;
    this.showReceiptModal = true;

    this.$nextTick(() => {
      const saleLedgerId = this.getViettelSaleLedgerId();
      const hasViettelIntegration = document.querySelector(
        "[data-viettel-receipt-action]",
      );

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

  getViettelReceiptAction() {
    const saleLedgerId = this.getViettelSaleLedgerId();
    const state = this.viettelCQT || {};

    if (!saleLedgerId) return "unavailable";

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
    this.blockEnterFor(900);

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
    };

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

      const data = result.data || {};
      const cust = data.customer || {};
      const mapItem = it => ({
        ...it,
        // Dòng KHÔNG đi lên hoá đơn thuế. Nhân viên không tự đổi được nữa —
        // muốn đổi phải báo bộ phận cấu hình chính sách.
        excluded: !!it.is_sku_ends_z || !!it.is_under24_promo_danger,
      });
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
          ? window.tgsCalcInvoicePreview([], bills.taxBillItems, _u24)
          : null,
        customerForm: {
          tax_code: cust.tax_code || '',
          customer_name: cust.name || '',
          company_name: cust.company_name || '',
          address: cust.address || '',
          phone: cust.phone || '',
          email: cust.email || '',
        },
        showCustomerForm: false,
      };
    } catch (error) {
      this.viettelItemReview = {
        ...this.viettelItemReview,
        isLoading: false,
        message: error?.message || "Không thể tải dữ liệu sản phẩm.",
      };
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
  buildReviewBills(giftItems = [], mainItems = [], promoSplit = null) {
    const all = [...(giftItems || []), ...(mainItems || [])];
    const taxBillItems = all.filter((it) => !it.excluded);
    const promoBillItems = [];

    // Phiếu tách thật (đơn mới) — nguồn chuẩn cho khối "không gửi thuế"
    if (promoSplit && Array.isArray(promoSplit.items)) {
      promoSplit.items.forEach((it) => {
        promoBillItems.push({
          ...it,
          excluded: true,
          from_split_ticket: true,
        });
      });
    }

    // Đơn cũ: dòng bị loại vẫn nằm chung phiếu
    all.filter((it) => it.excluded).forEach((it) => {
      promoBillItems.push({ ...it, from_split_ticket: false });
    });

    return { taxBillItems, promoBillItems };
  },

  getReviewTaxBillCount() {
    return (this.viettelItemReview?.taxBillItems || []).length;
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
  explainReviewLineLocked(item) {
    const label = String(item?.sku || item?.name || 'Dòng này').trim();

    if (item?.excluded) {
      this.showToast(
        'info',
        `${label} nằm ở phiếu khuyến mãi (mã Z) nên không lên hoá đơn thuế. Thấy sai thì báo bộ phận cấu hình chính sách, đừng tự sửa ngoài quầy.`,
      );
      return;
    }

    this.showToast(
      'info',
      `${label} sẽ lên hoá đơn thuế. Nếu lẽ ra đây phải là hàng mã Z, báo bộ phận cấu hình chính sách xử lý mã hàng.`,
    );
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
    if (!this.canAcceptEnterAction(900)) {
      return;
    }

    this.blockEnterFor(1000);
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
  },

  // Bước 1 → 2 hoặc 2 → xác nhận
  async proceedItemReview() {
    const review = this.viettelItemReview;
    if (!review?.saleLedgerId) return;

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
    if (this.getReviewTaxBillCount() === 0) {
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
      this.showToast('info', 'Đơn toàn hàng mã Z — không phát hành hoá đơn thuế. Đã in bill cho khách.');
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

    this.viettelItemReview = {
      ...this.viettelItemReview,
      isSaving: true,
      message: '',
      sendState: 'sending',
    };

    // Chuẩn bị sẵn cho sendViettelCQT(): nó đọc saleLedgerId từ viettelCQT
    this.receiptTaxSubmissionCompleted = false;
    this.viettelCQT = {
      ...(this.viettelCQT || {}),
      showModal: false,
      saleLedgerId,
      isSending: false,
      statusMessage: '',
    };

    let sendError = '';
    try {
      await this.sendViettelCQT();
      if (!this.receiptTaxSubmissionCompleted) {
        sendError = this.viettelCQT?.statusMessage || 'Gửi hóa đơn lên cơ quan thuế chưa thành công.';
      }
    } catch (error) {
      sendError = error?.message || 'Gửi hóa đơn lên cơ quan thuế chưa thành công.';
    }

    this.viettelItemReview = {
      ...this.viettelItemReview,
      isSaving: false,
      showModal: false,
      confirmStep: false,
      sendState: sendError ? 'error' : 'done',
      message: '',
    };

    // In ngay, kể cả khi gửi thuế lỗi — bill là thứ khách cầm về
    await this.printAllBillsAfterTax();

    if (sendError) {
      /*
       * Lỗi thì mở đúng màn theo dõi/gửi lại đang có sẵn — chỗ đó có nút gửi
       * lại, xem log, và bill thì đã in xong rồi.
       */
      this.viettelCQT = {
        ...(this.viettelCQT || {}),
        showModal: true,
        statusMessage: sendError,
      };
      this.showToast('error', sendError + ' Bill đã in, gửi lại sau ở nút "Gửi lên thuế".');
    }
  },

  /**
   * Có được TỰ ĐỘNG bung hộp thoại in sau khi ra đơn không.
   *
   * Mặc định KHÔNG. Máy in mỗi shop cấu hình một kiểu và chưa test hết được,
   * nên tự in là rủi ro ngay giữa ca bán. Tắt thì bill vẫn hiện đầy đủ trên
   * màn hình, nhân viên bấm nút In (hoặc F8) khi cần — không mất gì.
   *
   * Bật lại: xem posTailwindConfig.autoPrintBill ở pos-layout-tailwind.php.
   */
  isAutoPrintBillEnabled() {
    return Number(window.posTailwindConfig?.autoPrintBill || 0) === 1;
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

      const promoSplit = this.viettelItemReview?.promoSplit
        || this.lastOrderInfo?.promo_split
        || null;
      const promoLedgerId = Number(promoSplit?.sale_ledger_id || promoSplit?.order_id || 0);

      if (promoLedgerId > 0) {
        await this.printSplitPromoBill(promoLedgerId);
      }
    } catch (error) {
      console.error('Auto print bills error:', error);
      this.showToast('warning', 'Chưa in được đầy đủ bill. Vào Đơn hàng để in lại.');
    }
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

    if (typeof this.markPrintedByOrderId === 'function') {
      this.markPrintedByOrderId(promoLedgerId);
    }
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

  async _saveItemReviewFlagsAndOpenCQT() {
    const review = this.viettelItemReview;
    const saleLedgerId = review?.saleLedgerId;
    if (!saleLedgerId) return;

    this.viettelItemReview = { ...this.viettelItemReview, isSaving: true, message: '' };

    try {
      // Luôn lưu flags cho TẤT CẢ items (cả hàng chính lẫn hàng KM)
      const allReviewItems = [...(review.giftItems || []), ...(review.mainItems || [])];
      if (allReviewItems.length > 0) {
        const flags = allReviewItems.map(it => ({
          item_id: it.item_id,
          danger_flag: it.excluded ? 1 : 0,
        }));

        const formData = new FormData();
        formData.append("action", "tgs_viettel_pos_update_danger_flags");
        formData.append("sale_ledger_id", String(saleLedgerId));
        formData.append("item_flags", JSON.stringify(flags));
        formData.append("nonce", window.posTailwindConfig?.nonce || "");

        const response = await fetch(
          window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
          { method: "POST", body: formData },
        );
        const result = await response.json();

        if (!result?.success) {
          throw new Error(result?.data?.message || "Không thể lưu cấu hình item.");
        }
      }

      // Thu thập danh sách item bị loại để truyền thẳng xuống API send (belt-and-suspenders)
      const allForExclude = [...(review.giftItems || []), ...(review.mainItems || [])];
      const excludedItemIds = allForExclude.filter(it => it.excluded).map(it => it.item_id);

      // Đóng review modal → mở CQT modal và tự động gửi ngay
      this.receiptTaxSubmissionCompleted = false;
      this.viettelItemReview = { ...this.viettelItemReview, showModal: false, isSaving: false, confirmStep: false, excludedItemIds };
      this.openViettelCQTModal({ autoSend: true });
    } catch (error) {
      this.viettelItemReview = {
        ...this.viettelItemReview,
        isSaving: false,
        confirmStep: false,
        message: error?.message || "Lỗi khi lưu dữ liệu.",
      };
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
      this.receiptTaxSubmissionCompleted = true;
      this.showToast(
        "success",
        data?.message || "Đã phát hành hóa đơn và gửi CQT thành công.",
      );
      await this.fetchViettelCQTLogs();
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
  async retryViettelCQT() {
    const saleLedgerId = Number(this.viettelCQT?.saleLedgerId || 0);
    if (!saleLedgerId || this.viettelCQT?.isSending) return;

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
    this.stopPaymentAutoCheck();
    this.showQRModal = false;
    this.qrImageUrl = "";
    this.qrModalMode = "payment";
    this.qrPreviewAmount = 0;
    this.qrPreviewMemo = "";
    this.qrPreviewTitle = "";
    this.qrOrderId = null;
    this.qrSaleLedgerId = null;
    this.qrCheckAttempts = 0;
    this.selectedGateway = null;
    this.qrGatewayInfo = null;
  },
};
