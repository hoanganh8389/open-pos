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

  canSubmit() {
    const tab = this.getCurrentTab();
    const total = this.getTotalWithTax();
    if (tab.cart.length === 0 || total <= 0) return false;
    if (!this.selectedCustomer) return false;

    // Kiểm tra quà tặng tracking
    const gifts = this.getGiftProducts();
    for (const gift of gifts) {
      if (this.checkIfGiftHasTracking(gift)) {
        const selectedLots = this.getGiftProductLots(gift);
        if (selectedLots.length < gift.quantity) {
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

      const data = await response.json();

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

  generateQRCode() {
    if (!this.bankInfo) return;

    const amount = this.getReceiptTotalWithTax();
    const bankId = this.bankInfo.bankId || "";
    const accountNo = this.bankInfo.accountNo || "";
    const accountName = this.bankInfo.accountName || "";
    const template = "compact2";
    const memo = this.receiptNo;

    this.qrImageUrl = `https://img.vietqr.io/image/${bankId}-${accountNo}-${template}.png?amount=${amount}&addInfo=${encodeURIComponent(
      memo,
    )}&accountName=${encodeURIComponent(accountName)}`;
  },

  confirmBankTransfer() {
    this.showQRModal = false;
    this.isPrintPending = true;
    this.showReceiptModal = true;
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
        formData.append("nonce", window.posTailwindConfig?.nonce || "");

        const response = await fetch(
          window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
          { method: "POST", body: formData },
        );

        const data = await response.json();

        if (data.success && data.data.is_paid) {
          this.stopPaymentAutoCheck();
          this.showToast("success", "Đã thanh toán thành công!");
          this.confirmBankTransfer();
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

  closeQRModal() {
    this.stopPaymentAutoCheck();
    this.showQRModal = false;
    this.qrImageUrl = "";
    this.qrOrderId = null;
    this.qrCheckAttempts = 0;
    this.selectedGateway = null;
    this.qrGatewayInfo = null;
  },
};
