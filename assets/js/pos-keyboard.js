/**
 * POS Keyboard Shortcuts Module
 * Phím tắt bàn phím cho POS để thao tác nhanh
 *
 * F1  = Focus ô tìm sản phẩm
 * F2  = Focus ô tìm khách hàng (chuyển sang step 2 nếu cần)
 * F3  = Thanh toán (submit order)
 * F4  = Tạo hóa đơn mới (tab mới)
 * F8  = In hóa đơn (nếu đang mở receipt modal)
 * F9  = Xóa giỏ hàng
 * Esc = Đóng modal đang mở
 * F10 = Mở trang thống kê
 */
window.posKeyboardMethods = {
  _shortcutsEnabled: true,

  initKeyboardShortcuts() {
    document.addEventListener("keydown", (e) => {
      if (!this._shortcutsEnabled) return;

      // Bỏ qua nếu đang gõ trong input/textarea (trừ phím F)
      const tag = e.target.tagName;
      const isInput = tag === "INPUT" || tag === "TEXTAREA" || tag === "SELECT";
      const isFKey = e.key.startsWith("F") && e.key.length <= 3;

      if (isInput && !isFKey) return;

      switch (e.key) {
        case "F1":
          e.preventDefault();
          this._focusProductSearch();
          break;

        case "F2":
          e.preventDefault();
          this._focusCustomerSearch();
          break;

        case "F3":
          e.preventDefault();
          this._quickSubmit();
          break;

        case "F4":
          e.preventDefault();
          this.addNewTab();
          this.showToast("info", "Đã tạo hóa đơn mới (F4)");
          break;

        case "F8":
          e.preventDefault();
          if (this.showReceiptModal) {
            this.printReceipt();
          }
          break;

        case "F9":
          e.preventDefault();
          if (this.getCurrentTab().cart.length > 0) {
            this.showConfirm(
              "Xóa giỏ hàng",
              "Bạn có chắc muốn xóa toàn bộ giỏ hàng?",
              () => {
                this.clearCart();
                this.showToast("info", "Đã xóa giỏ hàng (F9)");
              },
            );
          }
          break;

        case "F10":
          e.preventDefault();
          this._openDashboardPage();
          break;

        case "Enter":
          this._confirmTopModal(e);
          break;

        case "Escape":
          this._closeTopModal();
          break;
      }
    });
  },

  focusProductSearch() {
    // Chuyển sang step 1 nếu đang ở step 2 (mobile)
    if (this.checkoutStep === 2) {
      this.goToCheckoutStep1();
    }

    this.$nextTick(() => {
      const input = document.getElementById("barcode-search-input");
      if (input) {
        input.focus();
        input.select();
      }
    });
  },

  _focusProductSearch() {
    this.focusProductSearch();
  },

  _focusCustomerSearch() {
    // Chuyển sang step 2 để tìm khách hàng
    if (this.checkoutStep === 1 && this.getCurrentTab().cart.length > 0) {
      this.goToCheckoutStep2();
    }
    this.$nextTick(() => {
      const input = document.querySelector(".customer-search-container input");
      if (input) {
        input.focus();
        input.select();
      }
    });
  },

  _quickSubmit() {
    if (this.canSubmit()) {
      this.submitOrder();
    } else if (this.getCurrentTab().cart.length === 0) {
      this.showToast("warning", "Giỏ hàng trống");
    } else {
      this.showToast(
        "warning",
        "Kiểm tra quà tặng, đổi điểm hoặc phương thức thanh toán trước khi thanh toán",
      );
    }
  },

  _openDashboardPage() {
    const dashboardUrl =
      window.posTailwindConfig?.dashboardUrl ||
      window.posCommonConfig?.dashboardUrl ||
      "/pos-dashboard";

    window.location.href = dashboardUrl;
  },

  /**
   * Enter = bấm nút xác nhận của modal đang ở trên cùng, để chốt thanh toán
   * bằng bàn phím thay vì phải rê chuột. Esc vẫn là hủy.
   * Chỉ chạy khi focus nằm ngoài input (listener đã return sớm với input),
   * ví dụ ngay sau khi modal tiền mặt đóng và focus rơi về body.
   */
  _confirmTopModal(event) {
    if (event.isComposing || event.ctrlKey || event.altKey || event.metaKey) {
      return;
    }

    // Xác nhận QR thủ công là thao tác nhạy cảm: Enter không được phép chọn
    // nút xác nhận, cũng không được lọt xuống shortcut thanh toán phía dưới.
    if (this.showQrManualConfirmModal) {
      event.preventDefault();
      event.stopPropagation();
      return;
    }

    if (this.showConfirmModal) {
      // preventDefault để nút đang được focus không bị click thêm lần nữa.
      event.preventDefault();
      this.confirmAction();
      return;
    }

    if (this.showCashInputModal) {
      event.preventDefault();
      this.confirmCashInput();
      return;
    }

    if (this.showCustomerModal) {
      event.preventDefault();
      this.handleCustomerModalEnter?.();
      return;
    }

    if (this.showSplitPaymentModal) {
      event.preventDefault();
      if (typeof this.confirmCompactSplitPayment === "function") {
        this.confirmCompactSplitPayment();
      }
      return;
    }

    /*
     * ─── ENTER Ở MÀN BÁN = BẤM "THANH TOÁN" ─────────────────────────────────
     *
     * Quét hàng xong là Enter chốt đơn luôn, khỏi rê chuột xuống góc phải.
     *
     * An toàn được là nhờ ba lớp chặn:
     *   • Đang gõ trong ô nhập (khách, ghi chú) thì handler này không chạy.
     *     Riêng Ô TÌM HÀNG có đường riêng ở pos-barcode.js: có mã thì là quét
     *     hàng, trống mới coi là muốn thanh toán.
     *   • Còn bất kỳ lớp phủ nào đang mở thì nhường lớp đó xử lý.
     *   • Nút Thanh toán đang mờ thì Enter cũng không đi tiếp.
     *
     * Các chốt chặn nằm trong startCheckoutFromEnter() — KHÔNG kiểm lại ở đây.
     * canAcceptEnterAction() có ghi lại mốc thời gian, gọi hai lần liên tiếp
     * thì lần sau luôn trả về false và Enter thành ra không làm gì cả.
     */

    // Giữ Enter là bàn phím tự lặp — không phải thu ngân bấm nhiều lần
    if (typeof this.isEnterAutoRepeat === "function" && this.isEnterAutoRepeat(event)) {
      return;
    }

    event.preventDefault();
    this.startCheckoutFromEnter();
  },

  /**
   * Chốt đơn bằng phím Enter — dùng chung cho hai lối vào:
   *   • Enter khi con trỏ nằm ngoài mọi ô nhập (handler ở tầng document)
   *   • Enter khi con trỏ ở Ô TÌM HÀNG và ô đang TRỐNG (pos-barcode.js)
   *
   * Gom vào một chỗ để hai lối đi qua đúng cùng bộ chốt chặn: có lớp phủ đang
   * mở thì thôi, nút Thanh toán đang mờ thì thôi, giữ Enter tự lặp thì thôi,
   * và hai lần Enter phải cách nhau một nhịp để không chốt đơn hai lần.
   */
  startCheckoutFromEnter() {
    if (this._hasBlockingOverlayOpen()) {
      return;
    }

    if (typeof this.handleCompactCheckout !== "function"
      || typeof this.canStartCompactCheckout !== "function"
      || !this.canStartCompactCheckout()) {
      return;
    }

    if (typeof this.canAcceptEnterAction === "function" && !this.canAcceptEnterAction(600)) {
      return;
    }

    if (typeof this.blockEnterFor === "function") {
      this.blockEnterFor(800);
    }

    this.handleCompactCheckout();
  },

  /** Có lớp phủ nào đang mở không — Enter phải nhường cho lớp trên cùng */
  _hasBlockingOverlayOpen() {
    return !!(
      this.showConfirmModal
      || this.showCashInputModal
      || this.showExchangeConfirmModal
      || this.showSplitPaymentModal
      || this.showReceiptModal
      || this.showQRModal
      || this.showLotSelectionModal
      || this.showQuantityModal
      || this.showCustomerModal
      || this.showRewardsModal
      || this.showCompactPromotionModal
      || this.showCompactSearchModal
      || this.showCartNoteModal
      || this.showCartVerifyModal
      || this.showSessionExpiredModal
      || this.viettelItemReview?.showModal
      || this.viettelCQT?.showModal
    );
  },

  _closeTopModal() {
    // Đóng modal theo thứ tự ưu tiên (modal trên cùng đóng trước)
    if (this.showQrManualConfirmModal) {
      this.showQrManualConfirmModal = false;
      return;
    }
    if (this.showConfirmModal) {
      this.cancelConfirm();
      return;
    }
    if (this.showCashInputModal) {
      this.showCashInputModal = false;
      return;
    }
    if (this.showSplitPaymentModal) {
      if (typeof this.closeSplitPaymentModal === "function") {
        this.closeSplitPaymentModal();
      } else {
        this.showSplitPaymentModal = false;
      }
      return;
    }
    if (this.showReceiptModal) {
      /* Không đóng receipt bằng Esc */ return;
    }
    if (this.showQRModal) {
      this.closeQRModal();
      return;
    }
    if (this.showLotSelectionModal) {
      this._htSoftTargetCartKey = null; // cancel via Escape
      this.showLotSelectionModal = false;
      return;
    }
    if (this.showQuantityModal) {
      this.showQuantityModal = false;
      return;
    }
    if (this.showCustomerModal) {
      this.closeCustomerModal();
      return;
    }
    if (this.showRewardsModal) {
      this.closeRewardsModal();
      return;
    }
    if (this.showProductDetailModal) {
      this.closeProductDetail();
      return;
    }
    if (this.showThemeModal) {
      this.showThemeModal = false;
      return;
    }
    if (this.showCloseTabModal) {
      this.cancelCloseTab();
      return;
    }
    if (this.showCategoryModal) {
      this.showCategoryModal = false;
      return;
    }
  },
};
