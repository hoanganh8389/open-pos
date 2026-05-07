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

  async confirmBankTransfer({ skipVerify = false } = {}) {
    // Đối với phương thức chuyển khoản qua WooCommerce gateway:
    // KHÔNG cho phép đóng QR / mở phiếu thu nếu chưa thực sự nhận được thông báo thanh toán từ server
    // (server-side sẽ được app mobile cập nhật khi có biến động số dư).
    const isWooGateway =
      typeof this.paymentMethod === "string" &&
      this.paymentMethod.startsWith("ttck_up_");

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
        const data = await response.json();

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
    this.isPrintPending = true;
    this.showReceiptModal = true;
  },

  /**
   * Hoà các trường mới (sau khi commit ledger) vào lastOrderInfo và xóa giỏ.
   * Được gọi cả ở manual confirm lẫn auto-poll khi server trả is_paid + payment_synced.
   */
  applyPaidOrderResponse(payload) {
    if (!payload || typeof payload !== "object") return;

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

        const data = await response.json();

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

  openViettelStatusPanel() {
    this.viettelStatusPanel = {
      ...(this.viettelStatusPanel || {}),
      show: true,
      message: "",
    };
    this.fetchViettelStatusPanel();
  },

  closeViettelStatusPanel() {
    this.viettelStatusPanel = {
      ...(this.viettelStatusPanel || {}),
      show: false,
      message: "",
    };
  },

  async fetchViettelStatusPanel() {
    this.viettelStatusPanel = {
      ...(this.viettelStatusPanel || {}),
      isLoading: true,
      message: "",
    };

    try {
      const ajaxUrl =
        window.tgs_pos_params?.ajax_url ||
        window.tmd_pos_params?.ajax_url ||
        window.posTailwindConfig?.ajaxUrl ||
        "/wp-admin/admin-ajax.php";
      const nonce =
        window.tgs_pos_params?.nonce ||
        window.tmd_pos_params?.pos_nonce ||
        window.posTailwindConfig?.nonce ||
        "";

      const formData = new FormData();
      formData.append("action", "tgs_viettel_pos_list_statuses");
      formData.append(
        "age_filter",
        this.viettelStatusPanel?.ageFilter || "all",
      );
      formData.append(
        "status",
        this.viettelStatusPanel?.filter || "all",
      );
      formData.append("limit", "40");
      formData.append("nonce", nonce);

      const response = await fetch(ajaxUrl, { method: "POST", body: formData });
      const result = await response.json();

      if (!result?.success) {
        throw new Error(result?.data?.message || "Không tải được danh sách.");
      }

      this.viettelStatusPanel = {
        ...(this.viettelStatusPanel || {}),
        isLoading: false,
        items: Array.isArray(result?.data?.items) ? result.data.items : [],
        ageCounts: result?.data?.age_counts || {
          all: 0,
          under24: 0,
          over24: 0,
        },
        statusCounts: result?.data?.status_counts || {
          all: 0,
          success: 0,
          failed: 0,
          pending: 0,
          unsent: 0,
        },
      };
    } catch (error) {
      console.error("Fetch viettel status panel error:", error);
      this.viettelStatusPanel = {
        ...(this.viettelStatusPanel || {}),
        isLoading: false,
        message: error?.message || "Không tải được danh sách gửi thuế.",
      };
    }
  },

  async setViettelStatusFilter(filter) {
    this.viettelStatusPanel = {
      ...(this.viettelStatusPanel || {}),
      filter,
    };
    await this.fetchViettelStatusPanel();
  },

  async setViettelAgeFilter(ageFilter) {
    this.viettelStatusPanel = {
      ...(this.viettelStatusPanel || {}),
      ageFilter,
    };
    await this.fetchViettelStatusPanel();
  },

  // Mở popup xác nhận gửi CQT từ popup in hóa đơn POS.
  openViettelCQTModal() {
    const saleLedgerId = Number(
      this.lastOrderInfo?.sale_ledger_id || this.lastOrderInfo?.order_id || 0,
    );

    if (!saleLedgerId) {
      this.showToast("error", "Không tìm thấy mã đơn bán để gửi cục thuế.");
      return;
    }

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
      forceUnder24: false,
      statusMessage: "",
      latestInvoice: null,
      logs: [],
      showDevLogs: false,
    };

    this.fetchViettelCQTLogs();
  },

  closeViettelCQTModal() {
    this.viettelCQT = {
      ...(this.viettelCQT || {}),
      showModal: false,
      isSending: false,
      isLoadingLogs: false,
      forceUnder24: false,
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
      this.viettelCQT = {
        ...(this.viettelCQT || {}),
        isLoadingLogs: false,
        latestInvoice: payload?.latest_invoice || null,
        logs: Array.isArray(payload?.logs) ? payload.logs : [],
      };
    } catch (error) {
      console.error("Fetch Viettel CQT logs error:", error);
      this.viettelCQT = {
        ...(this.viettelCQT || {}),
        isLoadingLogs: false,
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
      formData.append(
        "force_under24",
        this.viettelCQT?.forceUnder24 ? "1" : "0",
      );
      formData.append("nonce", window.posTailwindConfig?.nonce || "");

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
        if (payload?.step === "under24_warning") {
          this.viettelCQT = {
            ...(this.viettelCQT || {}),
            isSending: false,
            hasUnder24: true,
            under24Skus: Array.isArray(payload?.under24_skus)
              ? payload.under24_skus
              : [],
            statusMessage:
              payload?.message ||
              "Đơn có sản phẩm dưới 24 tháng, cần xác nhận trước khi gửi.",
          };
          this.fetchViettelCQTLogs();
          return;
        }

        throw new Error(payload?.message || "Không thể gửi hóa đơn lên cục thuế.");
      }

      const data = result?.data || {};
      this.showToast(
        "success",
        data?.message || "Đã phát hành hóa đơn và gửi CQT thành công.",
      );
      await this.fetchViettelCQTLogs();
      this.viettelCQT = {
        ...(this.viettelCQT || {}),
        showModal: false,
        isSending: false,
        forceUnder24: false,
        statusMessage: "",
      };
    } catch (error) {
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

  // [TGS-VIETTEL-INVOICE::POS-INTEGRATION] Xem chi tiết log từ sidebar
  async viewViettelInvoiceDetail(item) {
    const saleLedgerId = item?.sale_ledger_id;
    if (!saleLedgerId) return;

    // Đóng sidebar trước để không bị đè lên modal chi tiết
    this.viettelStatusPanel = { ...(this.viettelStatusPanel || {}), show: false };

    this.viettelCQT = {
      ...(this.viettelCQT || {}),
      showModal: true,
      isViewOnly: true,
      saleLedgerId: saleLedgerId,
      isSending: false,
      isLoadingLogs: true,
      hasUnder24: false,
      under24Skus: [],
      forceUnder24: false,
      statusMessage: "",
      latestInvoice: null,
      logs: [],
      showDevLogs: true,
    };

    await this.fetchViettelCQTLogs();
  },

  // [TGS-VIETTEL-INVOICE::POS-INTEGRATION] Gửi lại hóa đơn lỗi từ sidebar
  async retryViettelInvoice(item) {
    const saleLedgerId = item?.sale_ledger_id;
    if (!saleLedgerId) return;

    const confirmRetry = confirm(
      'Gửi lại hóa đơn cho đơn "' +
        (item.local_ledger_code || "Sale #" + saleLedgerId) +
        '"?',
    );
    if (!confirmRetry) return;

    this.viettelStatusPanel = {
      ...(this.viettelStatusPanel || {}),
      isLoading: true,
      message: "",
    };

    try {
      const ajaxUrl =
        window.tgs_pos_params?.ajax_url ||
        window.tmd_pos_params?.ajax_url ||
        window.posTailwindConfig?.ajaxUrl ||
        "/wp-admin/admin-ajax.php";
      const nonce =
        window.tgs_pos_params?.nonce ||
        window.tmd_pos_params?.pos_nonce ||
        window.posTailwindConfig?.nonce ||
        "";

      const formData = new FormData();
      formData.append("action", "tgs_viettel_pos_retry_invoice");
      formData.append("sale_ledger_id", saleLedgerId);
      formData.append("nonce", nonce);

      const resp = await fetch(ajaxUrl, { method: "POST", body: formData });
      const rawText = await resp.text();
      let result = null;
      try {
        result = JSON.parse(rawText);
      } catch (parseError) {
        const snippet = (rawText || "").slice(0, 120).replace(/\s+/g, " ");
        throw new Error(
          "Phản hồi không hợp lệ từ server (không phải JSON): " + snippet,
        );
      }

      if (!result?.success) {
        throw new Error(result?.data?.message || "Gửi lại thất bại.");
      }

      const mode = result?.data?.mode || "";
      const successMessage =
        mode === "send_cqt_only"
          ? "Đã gửi lại CQT thành công (không tạo lại hóa đơn)."
          : result?.data?.message || "Đã gửi lại thành công.";

      this.showToast("success", successMessage);
      await this.fetchViettelStatusPanel();
    } catch (error) {
      console.error("Retry Viettel invoice error:", error);
      this.viettelStatusPanel = {
        ...(this.viettelStatusPanel || {}),
        isLoading: false,
        message: error?.message || "Không thể gửi lại hóa đơn.",
      };
      this.showToast("error", error?.message || "Không thể gửi lại hóa đơn.");
    }
  },

  // [TGS-VIETTEL-INVOICE::POS-INTEGRATION] Gửi email PDF hóa đơn đã thành công
  async sendViettelInvoiceEmail(item) {
    const saleLedgerId = Number(item?.sale_ledger_id || 0);
    if (!saleLedgerId) return;

    const defaultEmail = "thuy.nguyenvan2000hn@gmail.com";
    const targetEmail = prompt(
      "Bạn muốn gửi hóa đơn vào email nào?",
      defaultEmail,
    );
    if (targetEmail === null) return;

    const normalizedEmail = String(targetEmail || "").trim();
    if (!normalizedEmail) {
      this.showToast("error", "Email nhận hóa đơn không được để trống.");
      return;
    }

    const confirmSend = confirm(
      "Gửi email PDF hóa đơn cho đơn \"" +
        (item.local_ledger_code || "Sale #" + saleLedgerId) +
        "\" tới " +
        normalizedEmail +
        "?",
    );
    if (!confirmSend) return;

    this.viettelStatusPanel = {
      ...(this.viettelStatusPanel || {}),
      emailSendingSaleLedgerId: saleLedgerId,
      actionResult: {
        saleLedgerId,
        type: "success",
        title: "Đang gửi email hóa đơn",
        message: "Đang gửi tới " + normalizedEmail + "...",
      },
    };

    try {
      const ajaxUrl =
        window.tgs_pos_params?.ajax_url ||
        window.tmd_pos_params?.ajax_url ||
        window.posTailwindConfig?.ajaxUrl ||
        "/wp-admin/admin-ajax.php";
      const nonce =
        window.tgs_pos_params?.nonce ||
        window.tmd_pos_params?.pos_nonce ||
        window.posTailwindConfig?.nonce ||
        "";

      const formData = new FormData();
      formData.append("action", "tgs_viettel_pos_send_invoice_email");
      formData.append("sale_ledger_id", String(saleLedgerId));
      formData.append("to_email", normalizedEmail);
      formData.append("nonce", nonce);

      const response = await fetch(ajaxUrl, { method: "POST", body: formData });
      const rawText = await response.text();
      let result = null;
      try {
        result = JSON.parse(rawText);
      } catch (parseError) {
        const snippet = (rawText || "").slice(0, 120).replace(/\s+/g, " ");
        throw new Error(
          "Phản hồi không hợp lệ từ server (không phải JSON): " + snippet,
        );
      }

      if (!result?.success) {
        throw new Error(result?.data?.message || "Gửi email hóa đơn thất bại.");
      }

      const detailLines = [
        result?.data?.message || "Đã gửi email hóa đơn thành công.",
        result?.data?.to_email ? "Email nhận: " + result.data.to_email : "",
        result?.data?.invoice_no ? "InvoiceNo: " + result.data.invoice_no : "",
        result?.data?.file_name ? "File: " + result.data.file_name : "",
        result?.data?.api_http_code
          ? "HTTP lấy file PDF: " + result.data.api_http_code
          : "",
      ].filter(Boolean);

      this.viettelStatusPanel = {
        ...(this.viettelStatusPanel || {}),
        emailSendingSaleLedgerId: 0,
        actionResult: {
          saleLedgerId,
          type: "success",
          title: "Gửi email hóa đơn thành công",
          message: detailLines.join("\n"),
        },
      };

      this.showToast(
        "success",
        result?.data?.message || "Đã gửi email hóa đơn thành công.",
      );
      await this.fetchViettelStatusPanel();
    } catch (error) {
      console.error("Send Viettel invoice email error:", error);
      this.viettelStatusPanel = {
        ...(this.viettelStatusPanel || {}),
        emailSendingSaleLedgerId: 0,
        actionResult: {
          saleLedgerId,
          type: "error",
          title: "Gửi email hóa đơn thất bại",
          message: error?.message || "Không thể gửi email hóa đơn.",
        },
      };
      this.showToast(
        "error",
        error?.message || "Không thể gửi email hóa đơn.",
      );
    }
  },

  // [TGS-VIETTEL-INVOICE::POS-INTEGRATION] Xem PDF hóa đơn ngay trên trình duyệt
  async previewViettelInvoicePdf(item) {
    const saleLedgerId = Number(item?.sale_ledger_id || 0);
    if (!saleLedgerId) return;

    this.viettelPdfPreview = {
      ...(this.viettelPdfPreview || {}),
      show: true,
      isLoading: true,
      saleLedgerId,
      invoiceNo: item?.invoice_no || "",
      fileName: "",
      pdfDataUrl: "",
      message: "Đang lấy file PDF từ Viettel...",
      apiHttpCode: 0,
    };

    try {
      const ajaxUrl =
        window.tgs_pos_params?.ajax_url ||
        window.tmd_pos_params?.ajax_url ||
        window.posTailwindConfig?.ajaxUrl ||
        "/wp-admin/admin-ajax.php";
      const nonce =
        window.tgs_pos_params?.nonce ||
        window.tmd_pos_params?.pos_nonce ||
        window.posTailwindConfig?.nonce ||
        "";

      const formData = new FormData();
      formData.append("action", "tgs_viettel_pos_preview_invoice_pdf");
      formData.append("sale_ledger_id", String(saleLedgerId));
      formData.append("nonce", nonce);

      const response = await fetch(ajaxUrl, { method: "POST", body: formData });
      const rawText = await response.text();
      let result = null;
      try {
        result = JSON.parse(rawText);
      } catch (parseError) {
        const snippet = (rawText || "").slice(0, 120).replace(/\s+/g, " ");
        throw new Error(
          "Phản hồi không hợp lệ từ server (không phải JSON): " + snippet,
        );
      }

      if (!result?.success) {
        throw new Error(result?.data?.message || "Không lấy được PDF hóa đơn.");
      }

      const data = result?.data || {};
      const base64 = String(data?.file_bytes_base64 || "");
      if (!base64) {
        throw new Error("Server không trả về dữ liệu PDF để hiển thị.");
      }

      this.viettelPdfPreview = {
        ...(this.viettelPdfPreview || {}),
        show: true,
        isLoading: false,
        saleLedgerId,
        invoiceNo: data?.invoice_no || item?.invoice_no || "",
        fileName: data?.file_name || "invoice.pdf",
        pdfDataUrl: "data:application/pdf;base64," + base64,
        message:
          (data?.message || "Đã lấy file PDF hóa đơn thành công.") +
          (data?.api_http_code ? "\nHTTP API: " + data.api_http_code : ""),
        apiHttpCode: Number(data?.api_http_code || 0),
      };
    } catch (error) {
      console.error("Preview Viettel invoice PDF error:", error);
      this.viettelPdfPreview = {
        ...(this.viettelPdfPreview || {}),
        show: true,
        isLoading: false,
        saleLedgerId,
        pdfDataUrl: "",
        message: error?.message || "Không thể lấy PDF hóa đơn.",
      };
      this.showToast("error", error?.message || "Không thể lấy PDF hóa đơn.");
    }
  },

  closeViettelPdfPreview() {
    this.viettelPdfPreview = {
      ...(this.viettelPdfPreview || {}),
      show: false,
      isLoading: false,
      saleLedgerId: 0,
      invoiceNo: "",
      fileName: "",
      pdfDataUrl: "",
      message: "",
      apiHttpCode: 0,
    };
  },

  // [TGS-VIETTEL-INVOICE::POS-INTEGRATION] END

  closeQRModal() {
    this.stopPaymentAutoCheck();
    this.showQRModal = false;
    this.qrImageUrl = "";
    this.qrOrderId = null;
    this.qrSaleLedgerId = null;
    this.qrCheckAttempts = 0;
    this.selectedGateway = null;
    this.qrGatewayInfo = null;
  },
};
