/**
 * POS UI Module - Mobile UI, toast, responsive, formatting, theme, confirm modal
 */
window.posUiMethods = {
  initClipboardSupport() {
    if (this._clipboardSupportInitialized) return;
    this._clipboardSupportInitialized = true;

    const getSelectedTextInPos = () => {
      const selection = window.getSelection ? window.getSelection() : null;
      if (!selection || selection.rangeCount === 0 || selection.isCollapsed) {
        return "";
      }

      const text = String(selection).trim();
      if (!text) {
        return "";
      }

      const anchorNode = selection.anchorNode;
      const focusNode = selection.focusNode;
      const anchorElement =
        anchorNode instanceof Element ? anchorNode : anchorNode?.parentElement;
      const focusElement =
        focusNode instanceof Element ? focusNode : focusNode?.parentElement;
      const posRoot = document.getElementById("pos-tailwind-app");

      if (!posRoot) {
        return "";
      }

      if (
        anchorElement &&
        focusElement &&
        posRoot.contains(anchorElement) &&
        posRoot.contains(focusElement)
      ) {
        return text;
      }

      return "";
    };

    document.addEventListener(
      "copy",
      (event) => {
        const selectedText = getSelectedTextInPos();
        if (!selectedText) {
          return;
        }

        event.preventDefault();
        if (event.clipboardData) {
          event.clipboardData.setData("text/plain", selectedText);
        }
      },
      true,
    );

    document.addEventListener(
      "keydown",
      (event) => {
        if (!(event.ctrlKey || event.metaKey)) {
          return;
        }

        if (String(event.key || "").toLowerCase() !== "c") {
          return;
        }

        const selectedText = getSelectedTextInPos();
        if (!selectedText) {
          return;
        }

        event.preventDefault();

        if (navigator.clipboard?.writeText) {
          navigator.clipboard.writeText(selectedText).catch(() => {});
        }
      },
      true,
    );
  },

  /*
   * ═══════════════════════════════════════════════════════════════════════
   * ĐIỀU TIẾT PHÍM ENTER Ở CÁC BƯỚC CHỐT ĐƠN
   * ═══════════════════════════════════════════════════════════════════════
   *
   * Thu ngân quen tay bấm Enter liên tục cho nhanh: Enter thanh toán → Enter
   * khuyến mãi → Enter gửi thuế → Enter phiếu mới. Nếu nhận hết thì một cú
   * giữ phím có thể chạy xuyên 3-4 bước trong vài chục mili giây, trong khi
   * mỗi bước đều có việc chạy nền (lưu đơn, gọi cơ quan thuế, in bill).
   * Hậu quả tiềm ẩn: gửi trùng, in trùng, hoặc bấm vào màn chưa kịp dựng xong.
   *
   * Ba lớp điều tiết, đều rất rẻ:
   *   1. Bỏ qua phím TỰ LẶP khi giữ Enter (event.repeat)
   *   2. Hai lần Enter được nhận phải cách nhau tối thiểu — như người thật bấm
   *   3. Màn mới mở có "thời gian tĩnh": Enter của màn trước không kích hoạt
   *      luôn màn sau
   */
  isEnterAutoRepeat(event) {
    return !!(event && event.repeat);
  },

  /** Khoá Enter thêm một khoảng, gọi khi vừa mở một màn chốt đơn */
  blockEnterFor(ms = 700) {
    this._enterGuardUntil = Date.now() + Math.max(0, Number(ms) || 0);
  },

  /**
   * Có nhận cú Enter này không.
   *
   * @param {number} cooldownMs Khoảng cách tối thiểu giữa hai lần Enter
   */
  canAcceptEnterAction(cooldownMs = 700) {
    const now = Date.now();

    if (now < Number(this._enterGuardUntil || 0)) {
      return false;
    }

    if (now - Number(this._lastEnterActionAt || 0) < Math.max(0, Number(cooldownMs) || 0)) {
      return false;
    }

    this._lastEnterActionAt = now;
    return true;
  },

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
    const isSelectableTarget = (target) => {
      if (!(target instanceof Element)) {
        return false;
      }

      return Boolean(
        target.closest(
          "input, textarea, select, option, [contenteditable='true'], [contenteditable=''], .selectable-text, .receipt-content, .product-card, .cart-content-section, .cart-content-section-inner, .top-bar, .products-area, .overflow-y-auto",
        ),
      );
    };

    const hasActiveSelection = () => {
      const selection = window.getSelection ? window.getSelection() : null;
      return Boolean(selection && String(selection).length > 0);
    };

    const preventPullToRefresh = (e) => {
      if (isSelectableTarget(e.target) || hasActiveSelection()) {
        lastTouchY = e.touches[0].clientY;
        return;
      }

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
        if (isSelectableTarget(e.target) || hasActiveSelection()) {
          return;
        }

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

  // ── Thẻ thanh toán nổi ────────────────────────────────────────────────
  // Thẻ neo cố định nên có lúc che mất cột Thành tiền của bảng. Chỉ cho Thu
  // gọn / Mở rộng, không cho đổi vị trí — càng ít lựa chọn NVBH càng đỡ phải
  // nghĩ. Dù thu gọn thì Khuyến mãi và Thanh toán vẫn luôn hiện, đó là 2 thao
  // tác không được phép giấu.

  initPaymentCardPrefs() {
    try {
      this.isPaymentCardMini =
        localStorage.getItem("tgs_pos_payment_card_mini") === "1";
    } catch (e) {
      // Trình duyệt chặn localStorage: dùng mặc định, không chặn bán hàng.
    }
  },

  togglePaymentCardMini() {
    this.isPaymentCardMini = !this.isPaymentCardMini;
    try {
      localStorage.setItem(
        "tgs_pos_payment_card_mini",
        this.isPaymentCardMini ? "1" : "0",
      );
    } catch (e) {
      // Không lưu được thì lần sau về mặc định, không ảnh hưởng gì.
    }
  },

  getPaymentCardClass() {
    return this.isPaymentCardMini ? "is-mini" : "";
  },

  /**
   * Class cho khung shell. Footer cần biết thẻ đang thu gọn hay không để chừa
   * đúng khoảng trống bên phải, tránh thẻ đè lên ô nhập.
   */
  getPosShellClass() {
    const classes = [];
    if (this.isCartFocusMode) classes.push("is-focus-mode");
    if (this.isPaymentCardMini) classes.push("is-pay-mini");
    return classes.join(" ");
  },

  /**
   * Chế độ toàn cảnh: ẩn logo, menu chức năng, 5 ô thông tin phiếu và cả dải
   * khách hàng — chỉ chừa ô tìm hàng + giỏ hàng, để toàn bộ màn hình dành cho
   * việc đối chiếu giỏ với hàng thật. Thẻ thanh toán vẫn nổi nên vẫn thấy
   * tổng tiền và bấm thanh toán được, không phải thoát ra.
   */
  toggleCartFocusMode() {
    this.isCartFocusMode = !this.isCartFocusMode;

    // Vào chế độ này là để quét tiếp — trả con trỏ về ô tìm hàng.
    if (this.isCartFocusMode && typeof this.focusProductSearch === "function") {
      this.focusProductSearch();
    }
  },

  showCartFlash(productId) {
    if (this._flashTimer) clearTimeout(this._flashTimer);
    this.flashedProductId = productId;
    this.scrollCartFlashIntoView();
    this._flashTimer = setTimeout(() => {
      this.flashedProductId = null;
    }, 900);
  },

  /**
   * Kéo dòng vừa thêm vào tầm nhìn.
   *
   * Giỏ nhiều mã thì dòng mới rơi xuống dưới mép vùng cuộn — hiệu ứng nháy
   * sáng cũng vô nghĩa vì nó nằm ngoài màn hình. NVBH không thấy hàng vừa
   * quét đã vào giỏ chưa nên hay quét lại lần hai.
   *
   * Chỉ đặt scrollTop của đúng khung bảng, KHÔNG dùng scrollIntoView vì hàm
   * đó cuộn lây cả .pos-compact-shell (cũng có overflow-y:auto) làm nhảy
   * nguyên trang.
   */
  scrollCartFlashIntoView() {
    this.$nextTick(() => {
      const wrap = document.querySelector(".pos-compact-table-wrap");
      const row = wrap?.querySelector("tr.pos-compact-cart-flash");
      if (!wrap || !row) return;

      const wrapRect = wrap.getBoundingClientRect();
      const rowRect = row.getBoundingClientRect();

      // Tiêu đề cột là sticky nên che mất phần trên của vùng cuộn
      const head = wrap.querySelector("thead");
      const headHeight = head ? head.getBoundingClientRect().height : 0;
      const margin = 8;

      let delta = 0;
      if (rowRect.bottom > wrapRect.bottom) {
        delta = rowRect.bottom - wrapRect.bottom + margin;
      } else if (rowRect.top < wrapRect.top + headHeight) {
        delta = rowRect.top - wrapRect.top - headHeight - margin;
      }

      if (delta === 0) return;

      const reduceMotion = window.matchMedia?.(
        "(prefers-reduced-motion: reduce)",
      )?.matches;

      wrap.scrollTo({
        top: wrap.scrollTop + delta,
        behavior: reduceMotion ? "auto" : "smooth",
      });
    });
  },

  // === CONFIRM MODAL ===

  showConfirm(title, message, callback) {
    this.confirmModalTitle = title;
    this.confirmModalMessage = message;
    this.confirmModalCallback = callback;
    this.showConfirmModal = true;

    // Đưa focus sẵn vào nút "Xác nhận": NVBH bấm Enter là chốt, không phải
    // rời tay khỏi bàn phím để click chuột. Enter cũng được bắt ở tầng
    // document (pos-keyboard.js) phòng khi focus rơi ra chỗ khác.
    this.$nextTick(() => {
      const button = this.$refs?.confirmModalButton;
      if (button) {
        button.focus();
      }
    });
  },

  /**
   * Chốt modal xác nhận.
   *
   * PHẢI lấy callback ra và dọn state TRƯỚC khi chạy callback: có những luồng
   * mà callback lại mở tiếp một modal xác nhận khác (thu thiếu -> hỏi tiếp
   * "đơn đang để khách lẻ?"). Nếu dọn state sau khi chạy thì chính dòng dọn đó
   * xoá mất callback của modal vừa mở => modal thứ hai bấm Xác nhận không làm
   * gì, mọi thứ đóng lại và đơn không được tạo.
   */
  confirmAction() {
    const callback = this.confirmModalCallback;

    this.showConfirmModal = false;
    this.confirmModalCallback = null;

    if (typeof callback === "function") {
      callback();
    }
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

  // === COMPACT POS ===

  getCompactCartRows() {
    const currentTab = typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null;
    const cartItems = Array.isArray(currentTab?.cart) ? currentTab.cart : [];
    return typeof this.getDisplayCartItems === "function"
      ? this.getDisplayCartItems(cartItems)
      : cartItems;
  },

  /*
   * Ba hàm dưới đọc chung một nguồn với tổng tiền của hoá đơn
   * (getCartLineGrossBeforeDiscount / getCartLineGrossTotal bên pos-cart.js) để
   * "đơn giá × SL − CK = thành tiền" và "cộng cột Thành tiền = tổng phải thu"
   * luôn khớp đến từng đồng. Trước đây mỗi chỗ tự nhân chia nên cộng cột lên
   * lại lệch với dòng TỔNG THANH TOÁN.
   */
  getCompactCartLineTotal(item) {
    if (!item) return 0;
    return Math.max(
      0,
      this.getCartLineGrossBeforeDiscount(item) - this.getCompactCartDiscountValue(item),
    );
  },

  getCompactCartDiscountValue(item) {
    if (!item) return 0;

    const promotionDiscount = typeof this.getCartItemPromotionDiscount === "function"
      ? Math.round(this.getCartItemPromotionDiscount(item) || 0)
      : 0;

    // CK% của phiếu HTSoft cũng là chiết khấu của dòng — không hiện ra cột CK
    // thì cột Thành tiền tự nhiên hụt đi một khoản không giải thích được.
    return Math.max(0, promotionDiscount + this.getCartLineHtsoftDiscount(item));
  },

  getCompactCartDiscountPercent(item) {
    const base = this.getCartLineGrossBeforeDiscount(item);
    if (!(base > 0)) return 0;
    return Math.round((this.getCompactCartDiscountValue(item) / base) * 10000) / 100;
  },

  getCompactCartRowCount() {
    return this.getCompactCartRows().length;
  },

  getCompactCartQtyTotal() {
    return this.getCompactCartRows().reduce(
      (sum, item) => sum + Number(this.getDisplayQtyByUnit(item) || 0),
      0,
    );
  },

  /**
   * Tổng chiết khấu của cả hóa đơn, cộng từ đúng các dòng đang hiển thị nên
   * luôn khớp với cột CK(VNĐ) ở trên.
   */
  getCompactCartDiscountTotal() {
    return this.getCompactCartRows().reduce(
      (sum, item) => sum + this.getCompactCartDiscountValue(item),
      0,
    );
  },

  getCompactCartExpiry(item) {
    if (!item) return "";

    const details = Array.isArray(item.lotDetails) ? item.lotDetails : [];
    const detailDates = details
      .map((lot) => String(lot?.exp_date || "").trim())
      .filter(Boolean);

    if (detailDates.length > 0) {
      return Array.from(new Set(detailDates)).join(", ");
    }

    const hsd = String(item.hsd || item.hsd_display || "").trim();
    return hsd;
  },

  getCompactCartExpiryClass(item) {
    return this.getCompactCartExpiry(item) ? "text-slate-700" : "text-slate-400";
  },

  /**
   * ĐVT cho ô chọn ở dòng giỏ — CHỈ những đơn vị bảng giá thật sự khai.
   *
   * Đơn vị gốc ảo (`_synthetic`) do normalizeSaleUnitConfigs() chèn thêm để nội
   * bộ có mốc tỷ lệ 1. Nếu để nó lọt ra ô chọn thì quản trị đã xoá "Lon" khỏi
   * bảng giá mà thu ngân vẫn chọn được "Lon" — bán ra không có giá.
   *
   * Chỉ khi bảng giá KHÔNG khai gì cả mới hiện đơn vị gốc, để dòng còn dùng
   * được; khâu kiểm tra trước khi chốt đơn sẽ chặn lại.
   */
  getCompactSaleUnitOptions(item) {
    const configs = Array.isArray(item?.saleUnitConfigs) ? item.saleUnitConfigs : [];
    if (configs.length > 0) {
      const real = configs.filter((cfg) => !cfg?._synthetic);
      return real.length > 0 ? real : configs;
    }

    return [
      {
        unit: this.getSelectedSaleUnit(item),
        ratio: this.getSelectedSaleUnitRatio(item),
      },
    ];
  },

  isCompactSaleUnitEditable(item) {
    return this.getCompactSaleUnitOptions(item).length > 1;
  },

  getCompactCartRowClass(item) {
    const classes = [];

    // Chưa khai thuế suất là dòng chặn ra đơn → ưu tiên cao nhất, tô đỏ
    if (this.isCartItemTaxMissing && this.isCartItemTaxMissing(item)) {
      classes.push("is-tax-missing");
    } else if (this.isZeroValueGiftCartItem && this.isZeroValueGiftCartItem(item)) {
      classes.push("is-promo-gift");
    } else if (this.getCompactCartDiscountValue(item) > 0) {
      // Dòng đang được giảm tiền: tô cam để tách hẳn với dòng quà 0đ (xanh lá)
      classes.push("is-promo-discount");
    }

    const itemProductId =
      item?.productId || item?.tgsProductId || item?.id || item?.tgs_product_id || null;
    if (
      this.flashedProductId &&
      itemProductId &&
      String(this.flashedProductId) === String(itemProductId)
    ) {
      classes.push("pos-compact-cart-flash");
    }

    return classes.join(" ");
  },

  notifyProductAdded(product, quantity = 1) {
    const productId =
      product?.tgsProductId || product?.tgs_product_id || product?.productId || product?.id || null;
    if (productId && typeof this.showCartFlash === "function") {
      this.showCartFlash(productId);
    }

    if (typeof this.showToast === "function") {
      const productName = String(product?.name || product?.product_name || "Sản phẩm").trim();
      const suffix = quantity > 1 ? ` x${quantity}` : "";

      // Báo NGAY lúc thêm, đừng để tới lúc bấm thanh toán mới biết không bán
      // được — khách đang đứng chờ ở quầy.
      if (product?.tax_missing || product?.taxMissing) {
        this.showToast(
          "error",
          `${productName} chưa khai thuế suất — thêm được vào giỏ nhưng KHÔNG ra đơn được.`,
        );
        return;
      }

      this.showToast("success", `Đã thêm ${productName}${suffix}`);
    }
  },

  removeCompactCartRow(item) {
    if (typeof this.removeFromCart === "function") {
      this.removeFromCart(item);
    }
  },

  hasSelectableCompactPromotionRows() {
    if (typeof this.getPromotionSelectionRows !== "function") {
      return false;
    }

    return this.getPromotionSelectionRows().some((row) => !row.disabled);
  },

  /**
   * Bỏ dấu + thường hoá để gõ "sua chua" vẫn ra "Sữa chua".
   */
  normalizePromotionSearchText(value) {
    return String(value || "")
      .normalize("NFD")
      .replace(/[̀-ͯ]/g, "")
      .replace(/đ/gi, "d")
      .toLowerCase()
      .trim();
  },

  /**
   * Lọc bảng khuyến mãi theo mã hàng / tên hàng.
   *
   * CHỈ lọc hiển thị. Lựa chọn được lưu theo row.rowKey trong
   * selectedPromotionRowKeys nên dòng bị ẩn vẫn giữ nguyên trạng thái đã
   * chọn, và mọi hàm tính toán vẫn đọc từ getPromotionSelectionRows() gốc.
   */
  getVisiblePromotionSelectionRows() {
    if (typeof this.getPromotionSelectionRows !== "function") {
      return [];
    }

    const rows = this.getPromotionSelectionRows();
    const keyword = this.normalizePromotionSearchText(this.promotionSearchKeyword);
    if (!keyword) {
      return rows;
    }

    return rows.filter((row) => {
      const haystack = this.normalizePromotionSearchText(
        `${row?.sku || ""} ${row?.productName || ""} ${row?.unitName || ""}`,
      );
      return haystack.includes(keyword);
    });
  },

  clearPromotionSearch() {
    this.promotionSearchKeyword = "";
  },

  hasCompactPromotionRows() {
    if (typeof this.getPromotionSelectionRows !== "function") {
      return false;
    }

    return this.getPromotionSelectionRows().length > 0;
  },

  shouldFlashCompactPromotionButton() {
    return this.hasCompactPromotionRows() && !this.compactPromoAcknowledged;
  },

  needsCompactPromotionReview() {
    const hasPending =
      typeof this.hasPromotionPendingActions === "function" &&
      this.hasPromotionPendingActions();
    const hasSelectableRows = this.hasSelectableCompactPromotionRows();
    const selectedCount = Object.keys(this.selectedPromotionRowKeys || {}).length;

    return hasPending || (hasSelectableRows && selectedCount === 0);
  },

  /**
   * Khuyến mãi tính theo số lượng & giá của giỏ, nên cũng phải chốt lại
   * tồn/giá trước khi mở — tránh chọn quà theo số liệu cũ.
   * Chạy nền (silent) để không làm chậm thao tác mở modal.
   */
  async openCompactPromotionModalChecked() {
    if (typeof this.ensureCartReady === "function") {
      const ready = await this.ensureCartReady({ silent: true, actionLabel: "chọn khuyến mãi" });
      if (!ready) return; // modal cảnh báo đã tự mở
    }
    this.openCompactPromotionModal();
  },

  openCompactPromotionModal(markAcknowledged = true) {
    if (markAcknowledged) {
      this.compactPromoAcknowledged = true;
      if (typeof this.syncPromotionStateToTab === "function") {
        this.syncPromotionStateToTab();
      }
    }

    // Mở lại là xem từ đầu: giữ từ khoá cũ thì lần sau mở ra thấy bảng lọc
    // sẵn, dễ tưởng đơn không còn khuyến mãi nào.
    this.promotionSearchKeyword = "";
    this.promotionSelectionNotice = null;

    this.showPromotionDetails = true;
    this.showCompactPromotionModal = true;
    // Enter vừa dùng để mở màn này không được kích hoạt luôn nút bên trong
    this.blockEnterFor(700);

    /*
     * MỖI LẦN MỞ LÀ HỎI LẠI TỒN + CHƯƠNG TRÌNH.
     *
     * Số trong bảng này (SL tồn, giá KM, danh sách chương trình) là ảnh chụp
     * từ lần đổi giỏ gần nhất. Quản trị vừa nhập thêm quà hay vừa sửa chương
     * trình thì bảng vẫn hiện số cũ, mở đi mở lại cũng thế.
     *
     * Cố ý KHÔNG await: bảng bung ra ngay với số đang có, rồi tự thay khi dữ
     * liệu mới về (khoảng vài trăm ms). Trong lúc đó isCheckingPromotions làm
     * mờ nút "Tiến hành thanh toán" nên không chốt nhầm theo số cũ được.
     */
    if (typeof this.refreshPromotionsNow === "function") {
      this.refreshPromotionsNow({ keepAcknowledged: true });
    }
  },

  shouldShowPromoReminderOnCheckout() {
    return this.hasCompactPromotionRows() && !this.compactPromoAcknowledged;
  },

  openPromoReminderOnCheckout() {
    if (!this.shouldShowPromoReminderOnCheckout()) {
      return false;
    }

    this.compactPromoAcknowledged = true;
    if (typeof this.syncPromotionStateToTab === "function") {
      this.syncPromotionStateToTab();
    }

    this.openCompactPromotionModal(false);
    this.showToast("info", "Kiểm tra khuyến mãi trước khi thanh toán");
    return true;
  },

  /**
   * Enter ở modal khuyến mãi = bấm "Tiến hành thanh toán".
   *
   * Cho phép cả khi con trỏ đang ở ô lọc: ô đó lọc ngay lúc gõ nên Enter
   * không còn nghĩa nào khác, mà thu ngân thì gõ mã xong là muốn đi tiếp luôn.
   */
  handleCompactPromotionEnter(event) {
    if (!this.showCompactPromotionModal) {
      return;
    }

    // Nút đang mờ (giỏ trống, đang đồng bộ…) thì Enter cũng không được đi tiếp
    if (typeof this.canStartCompactCheckout === "function" && !this.canStartCompactCheckout()) {
      return;
    }

    if (this.isEnterAutoRepeat(event)) {
      return;
    }

    if (event && typeof event.preventDefault === "function") {
      event.preventDefault();
    }

    if (!this.canAcceptEnterAction(600)) {
      return;
    }

    // Bước sau (review thuế) mở ra ngay — chặn Enter thêm một nhịp cho màn kịp dựng
    this.blockEnterFor(800);
    this.closeCompactPromotionModal();
    this.handleCompactCheckout();
  },

  closeCompactPromotionModal() {
    // Lần tick cuối có thể còn đang chờ tính lại; đóng modal xong là màn hình
    // chính đọc ngay số tiền nên phải chốt trước.
    if (typeof this.flushPromotionSelectionSync === "function") {
      this.flushPromotionSelectionSync();
    }
    this.showCompactPromotionModal = false;
  },

  applyCompactPromotionSelections() {
    if (typeof this.confirmPromotionSelections === "function") {
      this.confirmPromotionSelections();
    }

    if (this.needsCompactPromotionReview()) {
      this.showToast("warning", "Cần chọn đủ quà tặng hoặc xử lý khuyến mãi trước khi thanh toán");
      this.showCompactPromotionModal = true;
      return;
    }

    this.showCompactPromotionModal = false;
    this.showToast("info", "Đã áp dụng khuyến mãi. Bấm Thanh toán lần nữa để hoàn tất.");
  },

  handleCompactCheckout() {
    if (this.isCompactCheckoutBusy()) {
      return;
    }

    if (this.needsCompactPromotionReview()) {
      this.openCompactPromotionModal();
      return;
    }

    if (this.paymentMethod === "split") {
      this.submitOrder();
      return;
    }

    if (this.canSubmit()) {
      this.submitOrder();
      return;
    }

    this.showToast("warning", "Kiểm tra lại hóa đơn trước khi thanh toán");
  },

  applyCompactPromotionSelections() {
    if (typeof this.confirmPromotionSelections === "function") {
      this.confirmPromotionSelections();
    }

    if (this.needsCompactPromotionReview()) {
      this.showToast("warning", "Can chon du khuyen mai truoc khi ap dung");
      this.showCompactPromotionModal = true;
      return;
    }

    this.compactPromoAcknowledged = true;
    if (typeof this.syncPromotionStateToTab === "function") {
      this.syncPromotionStateToTab();
    }
    this.showCompactPromotionModal = false;
    this.showToast("info", "Da ap dung khuyen mai");
  },

  handleCompactCheckout() {
    // Tick khuyến mãi xong bấm thanh toán ngay: chốt phần tính lại còn treo,
    // không thì đơn đi theo state trước cú tick cuối.
    if (typeof this.flushPromotionSelectionSync === "function") {
      this.flushPromotionSelectionSync();
    }

    if (this.isCompactCheckoutBusy()) {
      return;
    }

    if (this.paymentMethod === "split") {
      this.submitOrder();
      return;
    }

    if (this.canSubmit()) {
      this.submitOrder();
      return;
    }

    this.showToast("warning", "Kiem tra lai hoa don truoc khi thanh toan");
  },

  canStartCompactCheckout() {
    const tab = typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null;
    const subtotal =
      typeof this.getTotalPrice === "function" ? Number(this.getTotalPrice() || 0) : 0;
    return !!(
      tab &&
      Array.isArray(tab.cart) &&
      tab.cart.length > 0 &&
      subtotal >= 0 &&
      !this.isCompactCheckoutBusy()
    );
  },

  /**
   * Đang đối chiếu tồn/giá ở nền hay không.
   *
   * CHỈ để hiện chấm nhỏ báo hiệu — TUYỆT ĐỐI KHÔNG dùng để khoá nút.
   * Quầy đông, quét chục món, mạng chậm mà cứ phải chờ đồng bộ xong mới bấm
   * được thì không bán được hàng. Nếu thu ngân bấm Thanh toán đúng lúc đang
   * đồng bộ thì ensureCartReady() sẽ chờ hộ ngay tại đó (xem pos-cart-verify).
   */
  isWaitingStockSync() {
    return !!this.isCartSyncing;
  },

  isCompactCheckoutBusy() {
    return !!(
      this.isPromotionCheckQueued ||
      this.isCheckingPromotions ||
      this.isSavingOrder ||
      this.isVerifyingBankTransfer ||
      this.isReceiptLoading ||
      // Bấm Thanh toán xong hệ thống còn đối chiếu tồn/giá lần cuối. Đây là
      // lúc thu ngân ĐANG chờ nên phải hiện rõ, không để nút đứng im như treo.
      this.isVerifyingCart
    );
  },

  getCompactCustomerField(field) {
    const customer = this.selectedCustomer || {};
    if (field === "name") {
      return customer?.name || "Khách lẻ";
    }
    return customer?.[field] || "";
  },

  getCompactCashierCode() {
    const customer = window.posTailwindConfig || {};
    return String(customer.cashierName || "").trim() ? "WP" : "";
  },

  getCompactSaleNotes() {
    return String(this.orderNote || "").trim();
  },

  getCompactCartEditKey(item) {
    return String(
      item?.displayKey ||
      item?.cartKey ||
      item?.promoGiftKey ||
      item?.productId ||
      item?.tgsProductId ||
      item?.sku ||
      "",
    );
  },

  isCompactQtyEditing(item) {
    return this.compactQtyEditKey === this.getCompactCartEditKey(item);
  },

  startCompactQtyEdit(item) {
    if (!item) return;
    this.compactQtyEditKey = this.getCompactCartEditKey(item);
    this.compactQtyDraft = String(this.getDisplayQtyByUnit(item) || 0);

    this.$nextTick(() => {
      const input = document.querySelector(".pos-compact-qty-input");
      if (input && typeof input.focus === "function") {
        input.focus();
        if (typeof input.select === "function") {
          input.select();
        }
      }
    });
  },

  cancelCompactQtyEdit() {
    this.compactQtyEditKey = "";
    this.compactQtyDraft = "";
  },

  canDecreaseCompactQty(item) {
    return Math.max(0, parseInt(this.getDisplayQtyByUnit(item), 10) || 0) > 1;
  },

  async decreaseCompactQty(item) {
    if (!item) return;
    const currentQty = Math.max(0, parseInt(this.getDisplayQtyByUnit(item), 10) || 0);
    if (currentQty <= 1) {
      return;
    }

    /*
     * Dòng quà đi đường riêng: số lượng quà nằm ở manualGiftQty chứ không nằm
     * trong giỏ, setQtyByUnit() sửa vào giỏ thì lát sau
     * syncPromotionGiftCartItems() dựng lại và ghi đè ngay — bấm − như không
     * bấm. Trước đây chỉ nút + biết đường này, nút − thì không.
     */
    if (this.isPromotionGiftCartItem && this.isPromotionGiftCartItem(item)) {
      if (typeof this.setGiftRowQty === "function") {
        this.setGiftRowQty(item, currentQty - 1);
      }
      return;
    }

    if (typeof this.setQtyByUnit === "function") {
      await this.setQtyByUnit(item, currentQty - 1);
    }
  },

  async increaseCompactQty(item) {
    if (!item) return;
    const currentQty = Math.max(0, parseInt(this.getDisplayQtyByUnit(item), 10) || 0);

    if (this.isPromotionGiftCartItem && this.isPromotionGiftCartItem(item)) {
      /*
       * Chạm trần thì PHẢI nói lý do. Bấm + mà số đứng im, không một lời nào,
       * là nhân viên bấm tiếp mấy lần rồi tưởng máy đơ.
       */
      const max = typeof this.getGiftRowMaxQty === "function"
        ? this.getGiftRowMaxQty(item)
        : Infinity;

      if (Number.isFinite(max) && currentQty >= max) {
        if (typeof this.showToast === "function" && typeof this.getGiftRowMaxReason === "function") {
          this.showToast("warning", this.getGiftRowMaxReason(item));
        }
        return;
      }

      if (typeof this.setGiftRowQty === "function") {
        this.setGiftRowQty(item, currentQty + 1);
      }
      return;
    }

    if (item?.htsoft_discount != null && typeof this.setHtSoftQty === "function") {
      const ratio = Math.max(1, Number(this.getSelectedSaleUnitRatio(item) || 1));
      this.setHtSoftQty(item, (currentQty + 1) * ratio);
      if (typeof this.checkPromotions === "function") {
        this.checkPromotions();
      }
      return;
    }

    const isTrackingItem =
      item?.isTracking === true ||
      item?.isTracking === 1 ||
      item?.isTracking === "1";

    if (isTrackingItem) {
      this.showToast(
        "warning",
        "Sáº£n pháº©m theo dÃµi lÃ´/HSD: tăng SL bằng chọn thêm mã định danh.",
      );
      return;
    }

    if (typeof this.setQtyByUnit === "function") {
      await this.setQtyByUnit(item, currentQty + 1);
    }
  },

  async commitCompactQtyEdit(item) {
    if (!item) {
      this.cancelCompactQtyEdit();
      return;
    }

    if (!this.isCompactQtyEditing(item)) {
      return;
    }

    const nextQty = Math.max(0, parseInt(this.compactQtyDraft, 10) || 0);
    const currentQty = Math.max(0, parseInt(this.getDisplayQtyByUnit(item), 10) || 0);
    const ratio = Math.max(1, Number(this.getSelectedSaleUnitRatio(item) || 1));

    this.cancelCompactQtyEdit();

    if (nextQty === currentQty) {
      return;
    }

    if (this.isPromotionGiftCartItem && this.isPromotionGiftCartItem(item)) {
      /*
       * Gõ thẳng số cũng phải đi chung đường với nút − / +, nếu không cùng một
       * dòng quà sẽ có hai luật khác nhau: bấm + thì bị chặn ở trần, gõ tay thì
       * không.
       */
      const max = typeof this.getGiftRowMaxQty === "function"
        ? this.getGiftRowMaxQty(item)
        : Infinity;

      if (Number.isFinite(max) && nextQty > max) {
        if (typeof this.showToast === "function" && typeof this.getGiftRowMaxReason === "function") {
          this.showToast("warning", this.getGiftRowMaxReason(item));
        }
      }

      if (typeof this.setGiftRowQty === "function") {
        this.setGiftRowQty(item, nextQty);
      }
      return;
    }

    if (item?.htsoft_discount != null && typeof this.setHtSoftQty === "function") {
      this.setHtSoftQty(item, nextQty * ratio);
      if (typeof this.checkPromotions === "function") {
        this.checkPromotions();
      }
      return;
    }

    const isTrackingItem =
      item?.isTracking === true ||
      item?.isTracking === 1 ||
      item?.isTracking === "1";

    if (isTrackingItem && nextQty > currentQty) {
      this.showToast(
        "warning",
        "Sản phẩm theo dõi lô/HSD: tăng SL bằng chọn thêm mã định danh.",
      );
      return;
    }

    if (isTrackingItem && nextQty < currentQty) {
      const rawItems = this.getRawCartItemsForDisplayItem(item);
      const rawItem = rawItems[0];
      if (!rawItem) {
        return;
      }

      const targetBaseQty = nextQty * ratio;
      while ((rawItem.lotBarcodes || []).length > targetBaseQty) {
        const removedBarcode = rawItem.lotBarcodes.pop();
        if (Array.isArray(rawItem.lotDetails)) {
          const lotIndex = rawItem.lotDetails.findIndex(
            (detail) => detail?.barcode === removedBarcode,
          );
          if (lotIndex !== -1) {
            rawItem.lotDetails.splice(lotIndex, 1);
          }
        }
      }

      rawItem.qty = targetBaseQty;
      this.updateChange();
      if (typeof this.queueCartStateSave === "function") {
        this.queueCartStateSave();
      }
      if (typeof this.checkPromotions === "function") {
        this.checkPromotions();
      }
      return;
    }

    if (typeof this.setQtyByUnit === "function") {
      await this.setQtyByUnit(item, nextQty);
    }
  },

  handleCompactQtyEditEnter(item, event) {
    if (event) {
      event.preventDefault();
    }
    this.navigateCompactQtyEdit(item, 1);
  },

  async navigateCompactQtyEdit(item, direction = 0, event = null) {
    if (event) {
      event.preventDefault();
    }

    const delta = parseInt(direction, 10) || 0;
    if (!delta || !item) {
      return;
    }

    const rows = Array.isArray(this.getCompactCartRows?.()) ? this.getCompactCartRows() : [];
    const currentKey = this.getCompactCartEditKey(item);
    const currentIndex = rows.findIndex(
      (row) => this.getCompactCartEditKey(row) === currentKey,
    );

    await this.commitCompactQtyEdit(item);

    if (currentIndex === -1) {
      return;
    }

    const nextIndex = currentIndex + delta;
    if (nextIndex < 0 || nextIndex >= rows.length) {
      return;
    }

    const nextItem = rows[nextIndex];
    if (!nextItem) {
      return;
    }

    this.startCompactQtyEdit(nextItem);
  },

  initCompactExcelColumns() {
    if (this._compactExcelInitialized) return;
    this._compactExcelInitialized = true;

    this.$nextTick(() => {
      const table = document.getElementById("pos-compact-cart-table");
      if (!table) return;

      const defaultWidths = {
        stt: 48,
        sku: 108,
        name: 248,
        qty: 86,
        unit: 84,
        price: 110,
        stock: 76,
        tax: 58,
        discount_percent: 66,
        discount_value: 94,
        total: 118,
        expiry: 74,
        note: 88,
      };

      this.fitCompactColumnsToViewport(defaultWidths);

      const headers = table.querySelectorAll("th[data-column-key]");
      headers.forEach((header) => {
        if (header.querySelector(".pos-excel-resizer")) {
          return;
        }

        const columnKey = header.dataset.columnKey;

        const resizer = document.createElement("span");
        resizer.className = "pos-excel-resizer";
        header.appendChild(resizer);

        let startX = 0;
        let startWidth = 0;

        const onMove = (event) => {
          const delta = event.clientX - startX;
          const nextWidth = Math.max(40, startWidth + delta);
          this.setCompactColumnWidth(columnKey, nextWidth);
        };

        const stopResize = () => {
          if (typeof this.markCompactSearchResizeEnd === "function") {
            this.markCompactSearchResizeEnd();
          }
          resizer.classList.remove("is-dragging");
          document.body.style.cursor = "";
          document.removeEventListener("mousemove", onMove);
          document.removeEventListener("mouseup", stopResize);
        };

        resizer.addEventListener("mousedown", (event) => {
          event.preventDefault();
          event.stopPropagation();
          if (typeof this.markCompactSearchResizeStart === "function") {
            this.markCompactSearchResizeStart();
          }
          resizer.classList.add("is-dragging");
          document.body.style.cursor = "col-resize";
          startX = event.clientX;
          startWidth = header.getBoundingClientRect().width;
          document.addEventListener("mousemove", onMove);
          document.addEventListener("mouseup", stopResize);
        });

        resizer.addEventListener("dblclick", (event) => {
          event.preventDefault();
          event.stopPropagation();
          this.autoFitCompactColumn(header.dataset.columnKey);
        });
      });

      if (!this._compactColumnsResizeBound) {
        this._compactColumnsResizeBound = true;
        window.addEventListener("resize", () => {
          this.fitCompactColumnsToViewport(defaultWidths);
        });
      }

      // Bảng gợi ý tìm kiếm dùng cơ chế bề rộng khác nên có hàm riêng.
      // Gọi kèm ở đây làm lớp dự phòng phòng khi x-init trên khối dropdown
      // không chạy.
      if (typeof this.initCompactSearchColumns === "function") {
        this.initCompactSearchColumns();
      }
    });
  },

  setCompactColumnWidth(columnKey = "", width = 0) {
    if (!columnKey || !width) return;

    const safeWidth = Math.max(28, Math.round(width));
    const header = document.querySelector(
      `#pos-compact-cart-table th[data-column-key="${columnKey}"]`,
    );
    if (header) {
      header.style.width = `${safeWidth}px`;
      header.style.maxWidth = `${safeWidth}px`;
    }

    // Hàng tổng hợp có ô gộp nên không đặt bề rộng lên <td> được nữa —
    // đặt lên <col> tương ứng, colspan vẫn cộng đúng bề rộng các cột nó phủ.
    const footerCol = document.querySelector(
      `#pos-compact-cart-footer-table col[data-footer-col="${columnKey}"]`,
    );
    if (footerCol) {
      footerCol.style.width = `${safeWidth}px`;
    }
  },

  fitCompactColumnsToViewport(baseWidths = {}) {
    const wrap = document.querySelector(".pos-compact-table-wrap");
    if (!wrap || !baseWidths || Object.keys(baseWidths).length === 0) {
      return;
    }

    const availableWidth = Math.max(320, Math.floor(wrap.clientWidth - 4));
    const keys = Object.keys(baseWidths);
    const totalBaseWidth = keys.reduce(
      (sum, key) => sum + Math.max(0, Number(baseWidths[key] || 0)),
      0,
    );

    if (!(totalBaseWidth > 0)) {
      return;
    }

    const minWidths = {
      stt: 28,
      sku: 64,
      name: 150,
      qty: 60,
      unit: 56,
      price: 78,
      stock: 54,
      tax: 44,
      discount_percent: 48,
      discount_value: 66,
      total: 84,
      expiry: 54,
      note: 54,
    };

    const scale = Math.min(1, availableWidth / totalBaseWidth);
    const widths = {};

    keys.forEach((key) => {
      const scaled = Math.round(Number(baseWidths[key] || 0) * scale);
      widths[key] = Math.max(minWidths[key] || 28, scaled);
    });

    let currentTotal = keys.reduce((sum, key) => sum + widths[key], 0);
    if (currentTotal > availableWidth) {
      const shrinkPriority = [
        "note",
        "expiry",
        "discount_value",
        "discount_percent",
        "tax",
        "stock",
        "unit",
        "qty",
        "sku",
        "price",
        "total",
        "name",
        "stt",
      ];

      for (const key of shrinkPriority) {
        if (currentTotal <= availableWidth) {
          break;
        }

        const floor = minWidths[key] || 28;
        const spare = widths[key] - floor;
        if (spare <= 0) {
          continue;
        }

        const need = currentTotal - availableWidth;
        const reduceBy = Math.min(spare, need);
        widths[key] -= reduceBy;
        currentTotal -= reduceBy;
      }
    }

    keys.forEach((key) => {
      this.setCompactColumnWidth(key, widths[key]);
    });
  },

  autoFitCompactColumn(columnKey = "") {
    const table = document.getElementById("pos-compact-cart-table");
    if (!table || !columnKey) return;

    const header = table.querySelector(`th[data-column-key="${columnKey}"]`);
    if (!header) return;

    const cells = table.querySelectorAll(`[data-cell-key="${columnKey}"]`);
    let maxWidth = header.scrollWidth + 20;

    cells.forEach((cell) => {
      maxWidth = Math.max(maxWidth, cell.scrollWidth + 20);
    });

    const safeWidth = Math.min(Math.max(maxWidth, 40), 420);
    this.setCompactColumnWidth(columnKey, safeWidth);
  },

  /**
   * Kéo giãn cột cho bảng gợi ý tìm kiếm, giống bảng giỏ hàng.
   *
   * Bề rộng cột ở đây do biến CSS --pos-search-col-* trên chính khối dropdown
   * điều khiển, và --pos-search-table-width là calc() của 6 biến đó nên bảng
   * tự nới theo. Vì vậy chỉ cần ghi đè biến, không đụng tới <col> hay <td>.
   */
  initCompactSearchColumns() {
    if (this._compactSearchColumnsInitialized) return;
    this._compactSearchColumnsInitialized = true;

    this.$nextTick(() => {
      const dropdown = document.querySelector(".pos-compact-search-dropdown");
      const table = dropdown?.querySelector(".pos-compact-table--search");
      if (!dropdown || !table) return;

      const readColumnWidth = (columnKey, header) => {
        const raw = getComputedStyle(dropdown)
          .getPropertyValue(`--pos-search-col-${columnKey}`)
          .trim();
        const parsed = parseFloat(raw);
        // Dropdown có thể đang ẩn (display:none) nên không đo được từ DOM,
        // phải đọc từ biến CSS.
        return Number.isFinite(parsed) && parsed > 0
          ? parsed
          : header.getBoundingClientRect().width || 80;
      };

      const applyColumnWidth = (columnKey, width) => {
        const safeWidth = Math.min(Math.max(Math.round(width), 44), 720);
        dropdown.style.setProperty(
          `--pos-search-col-${columnKey}`,
          `${safeWidth}px`,
        );
      };

      table.querySelectorAll("thead th[data-search-key]").forEach((header) => {
        if (header.querySelector(".pos-excel-resizer")) return;

        const columnKey = header.dataset.searchKey;
        const resizer = document.createElement("span");
        resizer.className = "pos-excel-resizer";
        resizer.title = "Kéo để đổi bề rộng · nhấp đúp để vừa nội dung";
        header.appendChild(resizer);

        let startX = 0;
        let startWidth = 0;

        const onMove = (event) => {
          applyColumnWidth(columnKey, startWidth + (event.clientX - startX));
        };

        const stopResize = () => {
          if (typeof this.markCompactSearchResizeEnd === "function") {
            this.markCompactSearchResizeEnd();
          }
          resizer.classList.remove("is-dragging");
          document.body.style.cursor = "";
          document.removeEventListener("mousemove", onMove);
          document.removeEventListener("mouseup", stopResize);
        };

        resizer.addEventListener("mousedown", (event) => {
          event.preventDefault();
          // Chặn nổi bọt: khối dropdown có handler click riêng.
          event.stopPropagation();
          if (typeof this.markCompactSearchResizeStart === "function") {
            this.markCompactSearchResizeStart();
          }
          resizer.classList.add("is-dragging");
          document.body.style.cursor = "col-resize";
          startX = event.clientX;
          startWidth = readColumnWidth(columnKey, header);
          document.addEventListener("mousemove", onMove);
          document.addEventListener("mouseup", stopResize);
        });

        resizer.addEventListener("dblclick", (event) => {
          event.preventDefault();
          event.stopPropagation();

          let maxWidth = header.scrollWidth + 24;
          table
            .querySelectorAll(`tbody td[data-search-key="${columnKey}"]`)
            .forEach((cell) => {
              maxWidth = Math.max(maxWidth, cell.scrollWidth + 24);
            });
          applyColumnWidth(columnKey, maxWidth);
        });
      });
    });
  },

  // === FORMATTING ===

  formatNumber(number) {
    const rounded = Math.round(number || 0);
    return rounded.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
  },

  formatPrice(number) {
    return this.formatNumber(number) + "đ";
  },

  /**
   * Hiển thị tồn ở bảng tìm kiếm, có tính phần LẺ theo ĐVT cơ bản.
   * Ví dụ tồn 1 hộp, ĐVT lớn Lốc_4 (ratio 4):
   *   → "0 (+1 hộp)"  (0 lốc nguyên + 1 hộp lẻ)
   * SP không có ĐVT lớn → hiện tồn nguyên.
   */
  formatSearchStock(product) {
    const stock = Number(product?.stock_qty || 0);
    const ratio = Number(product?.large_unit_ratio || 0);
    const baseUnit = String(product?.unit || "").trim(); // đơn vị cơ bản (Hộp, Lon...)

    // Tồn <= 0 (hết hàng / âm do bán quá / lỗi dữ liệu) → hiện thẳng con số,
    // KHÔNG tính lốc + lẻ (tránh "-1 (+1 hộp)" vô lý).
    if (stock <= 0) {
      // Nếu ĐVT hiển thị là ĐVT lớn (Lốc...) nhưng số này là đơn vị cơ bản (hộp),
      // ghi rõ đơn vị để không nhầm "-3 lốc". Chỉ ghi khi âm và có ĐVT lớn.
      if (stock < 0 && ratio > 1 && baseUnit) {
        return this.formatNumber(stock) + " " + this._escapeHtmlLite(baseUnit);
      }
      return this.formatNumber(stock);
    }

    // Không có ĐVT lớn → hiện tồn nguyên
    if (!ratio || ratio <= 1) {
      return this.formatNumber(stock);
    }

    const bigQty = Math.floor(stock / ratio); // số ĐVT lớn nguyên
    const remainder = stock - bigQty * ratio; // phần lẻ (theo ĐVT cơ bản)

    if (remainder <= 0) {
      return this.formatNumber(bigQty);
    }

    // Có lẻ → hiện thêm "(+N hộp)" màu cam nhạt cho dễ thấy
    const unitLabel = baseUnit ? " " + this._escapeHtmlLite(baseUnit) : "";
    return (
      this.formatNumber(bigQty) +
      ' <span class="pos-stock-remainder">(+' +
      this.formatNumber(remainder) +
      unitLabel +
      ")</span>"
    );
  },

  _escapeHtmlLite(s) {
    return String(s).replace(/[&<>"']/g, (c) => ({
      "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;",
    }[c]));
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
