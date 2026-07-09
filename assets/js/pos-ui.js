/**
 * POS UI Module - Mobile UI, toast, responsive, formatting, theme, confirm modal
 */
window.posUiMethods = {
  goToCheckoutStep2() {
    const tab = this.getCurrentTab();
    if (tab.cart.length === 0) return;

    // Kiểm tra mã định danh phải chọn đủ (cả tab thường và Nâng cao)
    const mismatch = tab.cart.find(
      (item) =>
        item.isTracking &&
        (item.lotBarcodes?.length || 0) !== (item.qty || 0)
    );
    if (mismatch) {
      const name = mismatch.name || mismatch.productName || "Sản phẩm";
      const have = mismatch.lotBarcodes?.length || 0;
      const need = mismatch.qty || 0;
      this.showToast(
        "warning",
        `"${name}": cần chọn đủ ${need} mã định danh (đang có ${have}).`
      );
      return;
    }

    this.checkoutStep = 2;
  },

  goToCheckoutStep1() {
    this.checkoutStep = 1;
  },

  calculateCartItemsHeight() {
    this.$nextTick(() => {
      const wrapper = this.$refs.checkoutStepsWrapper;
      const actionSection = wrapper?.querySelector(".checkout-section");
      if (wrapper && actionSection) {
        const wrapperHeight = wrapper.offsetHeight;
        const actionHeight = actionSection.offsetHeight;
        const cartContent = wrapper.querySelector(".cart-content-section");
        if (cartContent) {
          cartContent.style.height = wrapperHeight - actionHeight + "px";
        }
      }
    });
  },

  toggleMobileCart() {
    if (this.mobileCartExpanded) {
      this.collapseMobileCart();
    } else {
      this.expandMobileCart();
    }
  },

  expandMobileCart() {
    this.mobileCartExpanded = true;
    const $cartPanel = jQuery(".cart-panel");
    const expandedHeight = window.innerHeight * 0.85;

    $cartPanel.stop(true, false).animate(
      {
        height: expandedHeight + "px",
      },
      800,
      "swing",
    );

    jQuery(".mobile-collapse-btn svg").css("transform", "rotate(0deg)");
  },

  collapseMobileCart() {
    this.mobileCartExpanded = false;
    const $cartPanel = jQuery(".cart-panel");

    $cartPanel.stop(true, false).animate(
      {
        height: "150px",
      },
      800,
      "swing",
    );

    jQuery(".mobile-collapse-btn svg").css("transform", "rotate(180deg)");
  },

  preventMobileRefresh() {
    let lastTouchY = 0;
    const preventPullToRefresh = (e) => {
      const scrollTop =
        document.documentElement.scrollTop || document.body.scrollTop;
      if (scrollTop === 0 && lastTouchY < e.touches[0].clientY) {
        e.preventDefault();
      }
      lastTouchY = e.touches[0].clientY;
    };

    document.addEventListener(
      "touchstart",
      (e) => {
        lastTouchY = e.touches[0].clientY;
      },
      { passive: false },
    );

    document.addEventListener("touchmove", preventPullToRefresh, {
      passive: false,
    });

    let touchStartX = 0;
    let touchStartY = 0;

    document.addEventListener(
      "touchstart",
      (e) => {
        touchStartX = e.touches[0].clientX;
        touchStartY = e.touches[0].clientY;
      },
      { passive: true },
    );

    document.addEventListener(
      "touchmove",
      (e) => {
        const touchMoveX = e.touches[0].clientX;
        const touchMoveY = e.touches[0].clientY;
        const diffX = touchMoveX - touchStartX;
        const diffY = touchMoveY - touchStartY;

        if (
          Math.abs(diffX) > Math.abs(diffY) &&
          touchStartX < 50 &&
          diffX > 0
        ) {
          e.preventDefault();
        }
      },
      { passive: false },
    );

    if (window.history.replaceState) {
      window.history.replaceState(null, null, window.location.href);
    }
  },

  checkMobile() {
    this.isMobile = window.innerWidth < 1025;
    if (!this.isMobile) {
      this.isMobileMenuOpen = false;
    }
  },

  toggleMobileMenu() {
    this.isMobileMenuOpen = !this.isMobileMenuOpen;
  },

  closeMobileMenu() {
    this.isMobileMenuOpen = false;
  },

  startCartDrag(e) {
    if (!this.isMobile) return;

    this.isDraggingCart = true;
    this.dragStartY = e.type.includes("touch")
      ? e.touches[0].clientY
      : e.clientY;
    this.dragStartHeight = this.cartPanelHeight;

    document.addEventListener(
      "mousemove",
      (this.handleCartDragBound = this.handleCartDrag.bind(this)),
    );
    document.addEventListener(
      "mouseup",
      (this.stopCartDragBound = this.stopCartDrag.bind(this)),
    );
    document.addEventListener("touchmove", this.handleCartDragBound, {
      passive: false,
    });
    document.addEventListener("touchend", this.stopCartDragBound);
  },

  handleCartDrag(e) {
    if (!this.isDraggingCart) return;

    e.preventDefault();

    const currentY = e.type.includes("touch")
      ? e.touches[0].clientY
      : e.clientY;
    const deltaY = this.dragStartY - currentY;
    const deltaVh = (deltaY / window.innerHeight) * 100;

    let newHeight = this.dragStartHeight + deltaVh;
    newHeight = Math.max(37, Math.min(90, newHeight));

    this.cartPanelHeight = newHeight;
  },

  stopCartDrag() {
    this.isDraggingCart = false;

    document.removeEventListener("mousemove", this.handleCartDragBound);
    document.removeEventListener("mouseup", this.stopCartDragBound);
    document.removeEventListener("touchmove", this.handleCartDragBound);
    document.removeEventListener("touchend", this.stopCartDragBound);
  },

  // === LOADER ===

  loadProducts() {
    const productElements = document.querySelectorAll("[data-product]");
    this.products = Array.from(productElements)
      .map((el) => {
        try {
          return JSON.parse(el.dataset.product);
        } catch (e) {
          return null;
        }
      })
      .filter((p) => p !== null);
  },

  filteredProducts() {
    if (!this.keyword) return this.products;
    const regex = new RegExp(this.keyword, "gi");
    return this.products.filter(
      (p) => p.name.match(regex) || (p.sku && p.sku.match(regex)),
    );
  },

  // === TOAST ===

  showToast(type, message) {
    const toastMap = {
      success: "successToast",
      error: "errorToast",
      info: "infoToast",
      warning: "warningToast",
    };

    const toastId = toastMap[type] || "infoToast";
    const messageId = toastId + "Message";

    const toastEl = document.getElementById(toastId);
    const messageEl = document.getElementById(messageId);

    if (toastEl && messageEl) {
      messageEl.textContent = message;
      const toast = new bootstrap.Toast(toastEl, { delay: 3000 });
      toast.show();
    }
  },

  // === CART FLASH ===

  showCartFlash(productId) {
    if (this._flashTimer) clearTimeout(this._flashTimer);
    this.flashedProductId = productId;
    this._flashTimer = setTimeout(() => {
      this.flashedProductId = null;
    }, 900);
  },

  // === CONFIRM MODAL ===

  showConfirm(title, message, callback) {
    this.confirmModalTitle = title;
    this.confirmModalMessage = message;
    this.confirmModalCallback = callback;
    this.showConfirmModal = true;
  },

  confirmAction() {
    this.showConfirmModal = false;
    if (typeof this.confirmModalCallback === "function") {
      this.confirmModalCallback();
    }
    this.confirmModalCallback = null;
  },

  cancelConfirm() {
    this.showConfirmModal = false;
    this.confirmModalCallback = null;
  },

  showSessionExpiredDialog(message) {
    this.sessionExpiredTitle = "Phiên đăng nhập đã hết hạn";
    this.sessionExpiredMessage =
      message ||
      "Phiên đăng nhập POS đã hết hạn. Vui lòng đăng nhập lại để tiếp tục bán hàng.";
    this.showSessionExpiredModal = true;
  },

  redirectToLogin() {
    const loginUrl =
      window.posTailwindConfig?.loginUrl ||
      window.posCommonConfig?.loginUrl ||
      window.posTailwindConfig?.dashboardUrl ||
      "/wp-login.php";
    window.location.href = loginUrl;
  },

  // === FORMATTING ===

  formatNumber(number) {
    const rounded = Math.round(number || 0);
    return rounded.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
  },

  formatPrice(number) {
    return this.formatNumber(number) + "đ";
  },

  formatDate(date) {
    const d = date.getDate().toString().padStart(2, "0");
    const m = (date.getMonth() + 1).toString().padStart(2, "0");
    const y = date.getFullYear();
    const h = date.getHours().toString().padStart(2, "0");
    const min = date.getMinutes().toString().padStart(2, "0");
    const sec = date.getSeconds().toString().padStart(2, "0");
    return `${d}/${m}/${y} ${h}:${min}:${sec}`;
  },

  formatDateShort(dateStr) {
    if (!dateStr) return "---";
    const date = new Date(dateStr);
    if (isNaN(date.getTime())) return dateStr;
    const d = date.getDate().toString().padStart(2, "0");
    const m = (date.getMonth() + 1).toString().padStart(2, "0");
    const y = date.getFullYear();
    return `${d}/${m}/${y}`;
  },

  // === THEME & SETTINGS ===

  openExpiringReport() {
    window.open("/pos-expiring", "_blank");
  },

  openThemeConfig() {
    this.showThemeModal = true;
  },

  applyThemeColor() {
    document.documentElement.style.setProperty("--pos-accent", this.themeColor);
  },

  applySoundSetting() {
    this.soundEnabled =
      (localStorage.getItem("tgs_pos_sound_enabled") ?? "true") === "true";
    this.cameraEnabled =
      (localStorage.getItem("tgs_pos_camera_enabled") ?? "true") === "true";
  },

  saveThemeColor() {
    localStorage.setItem("tgs_pos_theme_color", this.themeColor);
    this.applyThemeColor();
    this.showThemeModal = false;
    this.showToast("success", "Đã lưu màu giao diện");
  },
};
