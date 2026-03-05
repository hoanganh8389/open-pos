/**
 * POS Tailwind App - Modern POS Interface
 *
 * Features:
 * - Multi-tab orders with confirmation dialog
 * - Customer search dropdown
 * - Bank transfer QR code
 * - Payment methods
 * - KiotViet-style receipt
 * - Barcode scanning support (camera + scanner)
 * - Bootstrap toasts for notifications
 * - Responsive design for tablet/mobile
 */

function initPosApp() {
  // Mix in gift lot methods from external file
  const giftLotMethods = window.posGiftLotMethods || {};

  return {
    // Include gift lot methods
    ...giftLotMethods,

    // Config
    storeName: window.posTailwindConfig?.storeName || "POS",
    storeAddress: window.posTailwindConfig?.storeAddress || "",
    storePhone: window.posTailwindConfig?.storePhone || "",
    storeWebsite: window.posTailwindConfig?.storeWebsite || "",
    storeHours: window.posTailwindConfig?.storeHours || "",
    storeLogo: window.posTailwindConfig?.storeLogo || "",
    cashierName: window.posTailwindConfig?.cashierName || "",
    bankInfo: window.posTailwindConfig?.bankInfo || null,
    themeColor: localStorage.getItem("tgs_pos_theme_color") || "#0891b2",
    cameraEnabled:
      (localStorage.getItem("tgs_pos_camera_enabled") ?? "true") === "true",

    // Products
    products: [],
    keyword: "",
    searchResults: [], // Kết quả tìm kiếm sản phẩm
    isSearching: false,
    selectedProductForLot: null, // Sản phẩm đang chờ chọn lot
    showLotSelectionModal: false,
    availableLots: [], // Danh sách lot để chọn
    selectedLots: [], // Các lot đã chọn
    lotSearch: "",
    // Gift lot selection modal state
    showGiftLotModal: false,
    selectedGiftForLotSelection: null,
    giftAvailableLots: [],
    selectedGiftLots: [],
    giftLotSearch: "",
    giftProductLots: {},
    showProductDetailModal: false,
    productDetail: null,
    // Quantity Modal (for non-tracking products)
    showQuantityModal: false,
    selectedProductForQty: null,
    quantityToAdd: 1,
    // Category browsing
    categories: [],
    categoryTree: [],
    selectedCategoryPaths:
      window.posTailwindConfig?.selectedCategoryPaths || [], // Danh mục đã chọn từ settings (để filter)
    categoryProducts: [],
    selectedCategoryId: null,
    isLoadingCategories: false,
    isLoadingCategoryProducts: false,
    categorySearch: "",
    productQuickSearch: "",
    productQuickResults: [],
    isSearchingQuickProducts: false,
    productPage: 1,
    productPageSize: 24,
    allProductsLoaded: false,
    showCategoryModal: false,

    // Multi-tab orders
    orderTabs: [],
    activeTabId: null,
    tabCounter: 0,

    // Tab close confirmation
    showCloseTabModal: false,
    tabToClose: null,

    // Customer
    customerSearch: "",
    customerResults: [],
    selectedCustomer: null,
    isSearchingCustomer: false,
    showCustomerDropdown: false,
    showCustomerModal: false,
    isEditingCustomer: false, // true = đang sửa, false = thêm mới
    newCustomer: {
      name: "",
      phone: "",
      address: "",
      email: "",
      note: "",
    },
    customerPhoneError: "", // Lỗi validation SĐT
    isValidatingPhone: false, // Đang kiểm tra SĐT

    // Promotions/Discounts
    appliedPromotions: [], // Danh sách promotion đã áp dụng
    availablePromotions: [], // Danh sách promotion có thể áp dụng
    totalDiscount: 0, // Tổng giảm giá
    couponCode: "", // Mã coupon nhập vào
    couponError: "", // Lỗi coupon
    isCheckingPromotions: false,
    isCheckingPromotions: false,
    isApplyingCoupon: false,

    // Rewards
    showRewardsModal: false,
    loadingRewards: false,
    availableRewards: [], // Danh sách quà có thể đổi
    selectedRewards: [], // Danh sách quà đã chọn để đổi

    // Mobile cart panel state
    mobileCartExpanded: false,
    checkoutStep: 1, // 1 = Cart Items, 2 = Payment/Confirmation

    goToCheckoutStep2() {
      if (this.getCurrentTab().cart.length > 0) {
        this.checkoutStep = 2;
      }
    },

    goToCheckoutStep1() {
      this.checkoutStep = 1;
    },

    calculateCartItemsHeight() {
      // Tính chiều cao Cart Items = wrapper height - action buttons height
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
      const expandedHeight = window.innerHeight * 0.85; // 85vh

      $cartPanel.stop(true, false).animate(
        {
          height: expandedHeight + "px",
        },
        800,
        "swing",
      );

      // Rotate icon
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

      // Rotate icon 180 deg
      jQuery(".mobile-collapse-btn svg").css("transform", "rotate(180deg)");
    },

    async quickSearchProducts() {
      const term = this.productQuickSearch.trim();
      if (term.length < 2) {
        this.productQuickResults = [];
        this.productPage = 1;
        return;
      }
      this.isSearchingQuickProducts = true;
      try {
        const formData = new FormData();
        formData.append("action", "tgs_pos_search_products");
        formData.append("query", term);
        formData.append(
          "nonce",
          window.posTailwindConfig?.tgsNonce ||
            window.posTailwindConfig?.nonce ||
            "",
        );

        const response = await fetch(
          window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
          {
            method: "POST",
            body: formData,
          },
        );
        const data = await response.json();
        if (data.success) {
          this.productQuickResults = (data.data.products || []).map((p) => ({
            ...p,
            id: p.tgs_product_id || p.id,
            stock_qty: p.stock_qty || 0,
          }));
        } else {
          this.productQuickResults = [];
        }
      } catch (err) {
        this.productQuickResults = [];
      } finally {
        this.isSearchingQuickProducts = false;
        this.productPage = 1;
      }
    },

    getVisibleProducts() {
      const list =
        this.productQuickSearch.trim().length >= 2
          ? this.productQuickResults
          : this.categoryProducts;
      const start = (this.productPage - 1) * this.productPageSize;
      return list.slice(start, start + this.productPageSize);
    },

    totalProductPages() {
      const list =
        this.productQuickSearch.trim().length >= 2
          ? this.productQuickResults
          : this.categoryProducts;
      return Math.max(1, Math.ceil(list.length / this.productPageSize));
    },

    goProductPage(page) {
      const total = this.totalProductPages();
      if (page < 1 || page > total) return;
      this.productPage = page;
    },

    // Payment
    paymentMethod: "cash",
    cash: 0,
    change: 0,

    // QR Modal
    showQRModal: false,
    qrImageUrl: "",
    qrGatewayInfo: null, // Store gateway_info from API response

    // WooCommerce Payment Gateways
    wooGateways: [],
    isLoadingGateways: false,
    selectedGateway: null,

    // QR Auto-check
    qrPollingInterval: null,
    qrOrderId: null,
    qrCheckAttempts: 0,

    // Receipt
    showReceiptModal: false,
    receiptNo: null,
    receiptDate: null,
    lastOrderCart: [],
    lastOrderCustomer: null,
    lastOrderPayment: { cash: 0, change: 0, paymentMethod: "cash" },
    lastOrderPromotions: [], // Promotions của đơn vừa thanh toán
    lastOrderDiscount: 0, // Discount của đơn vừa thanh toán
    lastOrderLoyaltyPoints: 0, // Điểm tích lũy của đơn vừa thanh toán
    lastOrderGiftProducts: [], // Sản phẩm tặng của đơn vừa thanh toán

    // Points Redemption (Đổi điểm lấy quà)
    customerPoints: 0, // Điểm hiện có của khách hàng
    availableRewards: [], // Danh sách quà có thể đổi
    selectedRewards: [], // Quà đã chọn đổi
    showRewardsModal: false, // Hiển thị modal chọn quà
    pointsToDeduct: 0, // Số điểm sẽ trừ
    lastOrderPointsUsed: 0, // Điểm đã dùng của đơn vừa thanh toán

    isMarkingPrinted: false,
    lastOrderInfo: {},
    isPrintPending: false,
    isReceiptLoading: false,
    showThemeModal: false,
    showOrderHistoryModal: false,
    orderHistory: [],
    isLoadingOrders: false,

    // Confirm Modal
    showConfirmModal: false,
    confirmModalTitle: "",
    confirmModalMessage: "",
    confirmModalCallback: null,

    // Barcode scanning
    lastInputTime: 0,
    barcodeBuffer: "",
    isBarcodeScan: false,
    decodedBarcode: "",
    isDecodingBarcode: false,
    isProcessingScannedBarcode: false, // Flag to prevent duplicate processing from camera scanner

    // Mobile/Responsive
    isMobile: window.innerWidth < 1025,
    isMobileMenuOpen: false,
    cartPanelHeight: 50,
    isDraggingCart: false,
    dragStartY: 0,
    dragStartHeight: 50,

    /**
     * Initialize
     */
    init() {
      this.loadProducts();
      this.addNewTab();
      this.checkMobile();
      this.initBarcodeCaptureModal();
      this.applyThemeColor();
      this.applySoundSetting();
      this.loadCategories();
      // Load tất cả sản phẩm ban đầu (cat = 0)
      this.loadCategoryProducts(0);
      // Load WooCommerce payment gateways
      this.loadPaymentGateways();

      // Click outside to close dropdown
      document.addEventListener("click", (e) => {
        if (!e.target.closest(".customer-search-container")) {
          this.showCustomerDropdown = false;
        }
      });

      // Handle window resize for responsive
      window.addEventListener("resize", () => {
        this.checkMobile();
      });

      // Prevent pull-to-refresh on mobile
      this.preventMobileRefresh();
    },

    /**
     * Prevent accidental page refresh on mobile devices
     */
    preventMobileRefresh() {
      // Prevent pull-to-refresh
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

      // Prevent accidental back navigation on swipe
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
          // Only prevent if swiping from edge horizontally (back gesture)
          const touchMoveX = e.touches[0].clientX;
          const touchMoveY = e.touches[0].clientY;
          const diffX = touchMoveX - touchStartX;
          const diffY = touchMoveY - touchStartY;

          // If horizontal swipe from left edge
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

      // Prevent form resubmission on page reload
      if (window.history.replaceState) {
        window.history.replaceState(null, null, window.location.href);
      }
    },

    /**
     * Check if mobile/tablet view
     */
    checkMobile() {
      this.isMobile = window.innerWidth < 1025;
      if (!this.isMobile) {
        this.isMobileMenuOpen = false;
      }
    },

    /**
     * Toggle mobile menu
     */
    toggleMobileMenu() {
      this.isMobileMenuOpen = !this.isMobileMenuOpen;
    },

    /**
     * Close mobile menu
     */
    closeMobileMenu() {
      this.isMobileMenuOpen = false;
    },

    /**
     * Start cart panel drag (mobile resize)
     */
    startCartDrag(e) {
      if (!this.isMobile) return;

      this.isDraggingCart = true;
      this.dragStartY = e.type.includes("touch")
        ? e.touches[0].clientY
        : e.clientY;
      this.dragStartHeight = this.cartPanelHeight;

      // Add event listeners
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

    /**
     * Handle cart panel drag movement
     */
    handleCartDrag(e) {
      if (!this.isDraggingCart) return;

      e.preventDefault();

      const currentY = e.type.includes("touch")
        ? e.touches[0].clientY
        : e.clientY;
      const deltaY = this.dragStartY - currentY;
      const deltaVh = (deltaY / window.innerHeight) * 100;

      // Calculate new height with min/max constraints
      let newHeight = this.dragStartHeight + deltaVh;
      newHeight = Math.max(37, Math.min(90, newHeight)); // Min 50vh, Max 90vh

      this.cartPanelHeight = newHeight;
    },

    /**
     * Stop cart panel drag
     */
    stopCartDrag() {
      this.isDraggingCart = false;

      // Remove event listeners
      document.removeEventListener("mousemove", this.handleCartDragBound);
      document.removeEventListener("mouseup", this.stopCartDragBound);
      document.removeEventListener("touchmove", this.handleCartDragBound);
      document.removeEventListener("touchend", this.stopCartDragBound);
    },

    // === TAB MANAGEMENT ===

    addNewTab() {
      this.tabCounter++;
      const newTab = {
        id: this.tabCounter,
        cart: [],
        customer: null,
      };
      this.orderTabs.push(newTab);
      this.activeTabId = newTab.id;

      // Collapse cart trên mobile khi tạo tab mới
      if (this.isMobile && this.mobileCartExpanded) {
        this.collapseMobileCart();
      }
    },

    switchTab(tabId) {
      this.activeTabId = tabId;
      const tab = this.getCurrentTab();
      this.selectedCustomer = tab.customer;
      this.customerSearch = tab.customer
        ? `${tab.customer.name} - ${tab.customer.phone}`
        : "";
    },

    requestCloseTab(tabId) {
      this.tabToClose = tabId;
      this.showCloseTabModal = true;
    },

    confirmCloseTab() {
      if (this.tabToClose) {
        const index = this.orderTabs.findIndex((t) => t.id === this.tabToClose);
        if (index > -1) {
          this.orderTabs.splice(index, 1);
          if (this.activeTabId === this.tabToClose) {
            this.activeTabId = this.orderTabs[0]?.id;
          }
        }
        if (this.orderTabs.length === 0) {
          this.addNewTab();
        }
      }
      this.showCloseTabModal = false;
      this.tabToClose = null;
    },

    cancelCloseTab() {
      this.showCloseTabModal = false;
      this.tabToClose = null;
    },

    /**
     * Load products from DOM
     */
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

    /**
     * Filter products
     */
    filteredProducts() {
      if (!this.keyword) return this.products;
      const regex = new RegExp(this.keyword, "gi");
      return this.products.filter(
        (p) => p.name.match(regex) || (p.sku && p.sku.match(regex)),
      );
    },

    // === TOAST NOTIFICATIONS ===

    /**
     * Show toast notification
     */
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

    // === TAB MANAGEMENT ===

    addNewTab() {
      this.tabCounter++;
      const newTab = {
        id: this.tabCounter,
        cart: [],
        customer: null,
      };
      this.orderTabs.push(newTab);
      this.activeTabId = newTab.id;
    },

    switchTab(tabId) {
      this.activeTabId = tabId;
      const tab = this.getCurrentTab();
      this.selectedCustomer = tab.customer;
      this.customerSearch = tab.customer
        ? `${tab.customer.name} - ${tab.customer.phone}`
        : "";
    },

    requestCloseTab(tabId) {
      this.tabToClose = tabId;
      this.showCloseTabModal = true;
    },

    confirmCloseTab() {
      if (this.tabToClose) {
        const index = this.orderTabs.findIndex((t) => t.id === this.tabToClose);
        if (index > -1) {
          this.orderTabs.splice(index, 1);
          if (this.activeTabId === this.tabToClose) {
            this.activeTabId = this.orderTabs[0]?.id;
          }
        }
        if (this.orderTabs.length === 0) {
          this.addNewTab();
        }
      }
      this.showCloseTabModal = false;
      this.tabToClose = null;
    },

    cancelCloseTab() {
      this.showCloseTabModal = false;
      this.tabToClose = null;
    },

    // === BARCODE SCANNER (HTML5 Camera) ===

    /**
     * Initialize barcode scanner modal
     * Note: Scanner logic is handled by html5-qrcode in the HTML template
     */
    initBarcodeCaptureModal() {
      // Modal initialization is handled in HTML template via html5-qrcode library
      // This function is kept for compatibility
    },

    /**
     * Open barcode scanner modal
     * Camera scanner is managed by html5-qrcode library in the template
     */
    openBarcodeCapture() {
      if (!this.cameraEnabled) {
        this.showToast("warning", "Quét camera đang tắt trong Cấu hình POS");
        return;
      }

      // Show modal - html5-qrcode will auto-start on modal shown event
      const modalEl = document.getElementById("barcodeCaptureModal");
      if (modalEl) {
        const modal = new bootstrap.Modal(modalEl);
        modal.show();
      }
    },

    /**
     * Process scanned barcode from camera scanner
     * Called from html5-qrcode scanner in template
     */
    async handleScannedBarcode(barcode) {
      if (!barcode) return;

      // Set flag to prevent handleSearchInput from processing
      this.isProcessingScannedBarcode = true;

      // Set keyword and input value
      this.keyword = barcode;
      const barcodeInput = document.getElementById("barcode-search-input");
      if (barcodeInput) {
        barcodeInput.value = barcode;
      }

      // Process the barcode (will show appropriate toast)
      await this.processBarcodeInput(barcode);

      // Reset flag after processing is complete
      this.isProcessingScannedBarcode = false;
    },

    // === BARCODE INPUT SCANNING ===

    /**
     * Handle barcode keydown for detecting scan patterns
     */
    handleBarcodeKeydown(e) {
      const now = Date.now();
      const timeDiff = now - this.lastInputTime;

      if (e.key === "Enter") {
        e.preventDefault();
        // Xử lý khi nhấn Enter
        if (this.keyword.trim()) {
          this.processBarcodeInput(this.keyword.trim());
        }
        this.barcodeBuffer = "";
        this.isBarcodeScan = false;
        return;
      }

      if (timeDiff < 50) {
        this.isBarcodeScan = true;
      }

      this.lastInputTime = now;
    },

    /**
     * Handle search input changes
     */
    handleSearchInput(e) {
      // Skip if barcode is being processed from camera scanner
      if (this.isProcessingScannedBarcode) {
        return;
      }

      if (e.inputType === "insertText" && e.data) {
        this.barcodeBuffer += e.data;
      } else {
        this.barcodeBuffer = "";
        this.isBarcodeScan = false;
      }

      // Debounce: nếu nghi ngờ barcode hoặc đủ dài, ưu tiên gọi lot-lookup
      clearTimeout(this.searchTimeout);
      const delay = this.isBarcodeScan ? 80 : 300;
      this.searchTimeout = setTimeout(() => {
        this.keyword = e.target.value.trim();
        // Ưu tiên thử lot barcode trước nếu đủ dài (>=4), không cần Enter
        if (this.keyword.length >= 4) {
          this.processBarcodeInput(this.keyword);
          this.barcodeBuffer = "";
          this.isBarcodeScan = false;
          return;
        }
        if (this.keyword.length >= 2) {
          this.searchProducts();
        } else {
          // Khi bỏ trống: ẩn kết quả tìm, hiện danh mục
          this.searchResults = [];
        }
      }, delay);
    },

    /**
     * Xử lý input barcode (có thể là lot barcode hoặc main barcode)
     */
    async processBarcodeInput(barcode) {
      if (!barcode) return;

      // Ưu tiên tìm theo lot barcode trước
      try {
        const formData = new FormData();
        formData.append("action", "tgs_pos_search_by_lot_barcode");
        formData.append("barcode", barcode);
        formData.append("nonce", window.posTailwindConfig?.tgsNonce || "");

        const response = await fetch(
          window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
          {
            method: "POST",
            body: formData,
          },
        );

        const data = await response.json();

        if (data.success) {
          // Tìm thấy lot barcode
          const p = data.data;
          const tab = this.getCurrentTab();

          // Kiểm tra xem lot barcode này đã tồn tại trong giỏ chưa
          const existingItem = tab.cart.find(
            (item) => item.productId === p.tgs_product_id,
          );
          if (
            existingItem &&
            existingItem.lotBarcodes.includes(p.lot_barcode)
          ) {
            // Lot đã có trong giỏ → chỉ hiển thị cảnh báo, không thêm
            this.showToast("warning", "Mã này đã có trong giỏ");
            this.barcodeBuffer = "";
            this.isBarcodeScan = false;
            this.keyword = "";
            this.searchResults = [];
            return;
          }

          // Kiểm tra lot có đang ở tab khác không
          if (this.isLotUsedInOtherTabs(p.lot_barcode, tab.id)) {
            this.showToast(
              "warning",
              "Mã này đang ở hóa đơn khác, không thể thêm.",
            );
            this.barcodeBuffer = "";
            this.isBarcodeScan = false;
            this.keyword = "";
            this.searchResults = [];
            return;
          }

          // Lot chưa có → thêm vào giỏ
          const productObj = {
            id: p.tgs_product_id,
            tgs_product_id: p.tgs_product_id,
            name: p.product_name,
            price: p.price,
            image: p.image,
            barcode_main: p.barcode_main,
            barcodeMain: p.barcode_main || "", // camelCase for cart rendering
            tax: p.tax || 0, // VAT percentage
            is_tracking: p.is_tracking,
            isTracking: !!p.is_tracking, // camelCase for cart rendering
            stock_qty: p.stock_qty || 1,
            lot_barcode: p.lot_barcode,
          };

          const lotDetail = {
            lot_id: p.lot_id || 0,
            barcode: p.lot_barcode,
            lot_code: p.lot_barcode,
            mfg_date: p.mfg_date || "",
            exp_date: p.exp_date || "",
            days_remaining: p.days_remaining || null,
            is_active: true,
          };

          this.addToCartWithLot(productObj, p.lot_barcode, lotDetail);
          this.showToast(
            "success",
            "Đã thêm sản phẩm vào giỏ hàng: " + p.lot_barcode,
          );

          this.barcodeBuffer = "";
          this.isBarcodeScan = false;
          this.keyword = "";
          this.searchResults = [];
          return;
        }
      } catch (error) {
        console.error("Error searching lot barcode:", error);
      }

      // Nếu không tìm thấy lot barcode, tìm theo main barcode/tên/SKU
      this.searchProducts();
    },

    /**
     * Tìm kiếm sản phẩm theo barcode chính, tên, hoặc SKU
     */
    async searchProducts() {
      if (!this.keyword || this.keyword.length < 2) {
        this.searchResults = [];
        return;
      }

      this.isSearching = true;

      try {
        const formData = new FormData();
        formData.append("action", "tgs_pos_search_products");
        formData.append("query", this.keyword);
        formData.append("nonce", window.posTailwindConfig?.tgsNonce || "");

        const response = await fetch(
          window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
          {
            method: "POST",
            body: formData,
          },
        );

        const data = await response.json();

        if (data.success) {
          // Map lại data để frontend dùng (id = tgs_product_id)
          this.searchResults = (data.data.products || []).map((p) => ({
            ...p,
            id: p.tgs_product_id || p.id, // Đảm bảo có id
            inStock: p.stock_qty > 0,
            stockQty: p.stock_qty || 0,
            stock_qty: p.stock_qty || 0,
            barcodeMain: p.barcode_main || p.barcodeMain || "", // Map barcode_main to camelCase
            tax: p.tax || 0, // VAT percentage
            priceBeforeTax: p.price_before_tax || p.price || 0, // Giá trước thuế
          }));
        } else {
          this.searchResults = [];
        }
      } catch (error) {
        console.error("Error searching products:", error);
        this.searchResults = [];
      } finally {
        this.isSearching = false;
      }
    },

    // === CATEGORY BROWSE ===

    // Trạng thái mở/đóng của các danh mục (lưu theo path)
    expandedCategories: {},
    // Danh mục đang chọn (lưu path thay vì id)
    selectedCategoryPath: "",
    // Slide navigation stack: [{parentPath, parentName, categories}]
    categoryStack: [],
    // Hướng slide animation: 'left' khi đi sâu, 'right' khi back
    slideDirection: "left",
    // Key để force re-render khi slide
    slideKey: 0,

    loadCategories() {
      this.isLoadingCategories = true;
      const formData = new FormData();
      formData.append("action", "tgs_pos_get_categories");
      formData.append(
        "nonce",
        window.posTailwindConfig?.nonce ||
          window.posTailwindConfig?.tgsNonce ||
          "",
      );
      fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
        method: "POST",
        body: formData,
      })
        .then((res) => res.json())
        .then((data) => {
          this.isLoadingCategories = false;
          if (data.success && Array.isArray(data.data)) {
            // Kiểm tra xem data có dạng cây mới (có children) hay dạng flat cũ
            if (data.data.length > 0 && "children" in data.data[0]) {
              // Dạng cây mới với children lồng nhau
              this.categories = data.data;
              this.categoryTree = data.data; // Giữ nguyên dạng cây
            } else {
              // Dạng flat cũ (fallback)
              this.categories = data.data;
              this.categoryTree = this.buildCategoryTreeFlat(data.data);
            }
            // Mặc định chọn "Tất cả danh mục"
            this.selectedCategoryId = 0;
            this.selectedCategoryPath = "";
            this.loadCategoryProducts(0, "");
          }
        })
        .catch(() => {
          this.isLoadingCategories = false;
        });
    },

    /**
     * Build cây danh mục từ dữ liệu flat (fallback cho dạng cũ)
     */
    buildCategoryTreeFlat(categories) {
      const byParent = {};
      categories.forEach((c) => {
        const p = c.parent_id || 0;
        if (!byParent[p]) byParent[p] = [];
        byParent[p].push({ ...c });
      });
      const result = [];
      const dfs = (pid, depth) => {
        (byParent[pid] || []).forEach((cat) => {
          result.push({ ...cat, depth });
          dfs(cat.id, depth + 1);
        });
      };
      dfs(0, 0);
      return result;
    },

    /**
     * Build cây danh mục từ format mới (với children lồng nhau)
     * Không cần dùng nữa vì backend đã trả về cây
     */
    buildCategoryTree(categories) {
      // Nếu đã có dạng cây (có children), giữ nguyên
      if (categories.length > 0 && "children" in categories[0]) {
        return categories;
      }
      // Fallback về dạng flat cũ
      return this.buildCategoryTreeFlat(categories);
    },

    /**
     * Toggle mở/đóng danh mục
     */
    toggleCategory(path) {
      if (this.expandedCategories[path]) {
        delete this.expandedCategories[path];
      } else {
        this.expandedCategories[path] = true;
      }
      // Trigger reactivity
      this.expandedCategories = { ...this.expandedCategories };
    },

    /**
     * Kiểm tra danh mục có đang mở không
     */
    isCategoryExpanded(path) {
      return !!this.expandedCategories[path];
    },

    /**
     * Lọc cây danh mục theo search term
     */
    filteredCategoryTree() {
      const term = (this.categorySearch || "").toLowerCase();
      if (!term) return this.categoryTree;

      // Lọc đệ quy trong cây
      const filterTree = (nodes) => {
        const result = [];
        for (const node of nodes) {
          const nameMatch = (node.name || node.code || "")
            .toLowerCase()
            .includes(term);
          const filteredChildren = node.children
            ? filterTree(node.children)
            : [];

          if (nameMatch || filteredChildren.length > 0) {
            result.push({
              ...node,
              children: nameMatch ? node.children : filteredChildren, // Nếu tên match, giữ tất cả children
            });
          }
        }
        return result;
      };

      return filterTree(this.categoryTree);
    },

    /**
     * Flatten tree để render (với depth info)
     * Chỉ bao gồm các node đang expanded
     */
    getFlattenedCategories() {
      const result = [];
      const term = (this.categorySearch || "").toLowerCase();

      const flatten = (nodes, depth, parentExpanded = true) => {
        if (!nodes) return;
        for (const node of nodes) {
          const isAllowed = this.isCategoryAllowed(node.path, depth);
          if (!isAllowed) continue;

          // Chỉ hiển thị danh mục có sản phẩm (trực tiếp hoặc qua danh mục con)
          if (node.has_products_in_subtree === false) continue;

          const nameMatch =
            !term ||
            (node.name || node.code || "").toLowerCase().includes(term);
          const hasMatchingChildren =
            term &&
            node.children &&
            this.hasMatchingDescendant(node.children, term);

          if (nameMatch || hasMatchingChildren) {
            result.push({
              ...node,
              depth,
              visible: parentExpanded,
            });

            // Tiếp tục flatten children nếu expanded hoặc đang search
            if (node.children && node.children.length > 0) {
              const isExpanded = this.isCategoryExpanded(node.path) || !!term;
              flatten(node.children, depth + 1, parentExpanded && isExpanded);
            }
          }
        }
      };

      flatten(this.categoryTree, 0, true);
      return result.filter((n) => n.visible);
    },

    /**
     * Kiểm tra có descendant nào match không
     */
    hasMatchingDescendant(nodes, term) {
      if (!nodes) return false;
      for (const node of nodes) {
        // Bỏ qua danh mục không có sản phẩm
        if (node.has_products_in_subtree === false) continue;
        if ((node.name || node.code || "").toLowerCase().includes(term)) {
          return true;
        }
        if (node.children && this.hasMatchingDescendant(node.children, term)) {
          return true;
        }
      }
      return false;
    },

    /**
     * Kiểm tra xem category có được phép hiển thị dựa trên settings không
     * Logic đơn giản: Hiển thị categories đã chọn + parents của chúng
     */
    isCategoryAllowed(categoryPath, depth) {
      // Nếu không có filter => hiển thị tất cả
      if (
        !this.selectedCategoryPaths ||
        this.selectedCategoryPaths.length === 0
      ) {
        return true;
      }

      // Kiểm tra xem category này có trong danh sách đã chọn không
      if (this.selectedCategoryPaths.includes(categoryPath)) {
        return true;
      }

      // Kiểm tra xem đây có phải là PARENT của category đã chọn không
      // VD: Nếu chọn "Nhóm hàng\\BIM", thì "Nhóm hàng" cũng phải hiển thị
      for (const selectedPath of this.selectedCategoryPaths) {
        // Check if categoryPath is a parent of selectedPath
        if (selectedPath.startsWith(categoryPath + "\\")) {
          return true; // Đây là parent của category đã chọn
        }
      }

      // Kiểm tra xem đây có phải là CHILD/DESCENDANT của category đã chọn không
      // VD: Nếu chọn "Nhóm hàng\\BIM", thì "Nhóm hàng\\BIM\\Bỉm Tã\\Size M" cũng hiển thị
      for (const selectedPath of this.selectedCategoryPaths) {
        // Check if categoryPath is a descendant of selectedPath
        if (categoryPath.startsWith(selectedPath + "\\")) {
          return true; // Đây là child/descendant của category đã chọn
        }
      }

      return false;
    },

    /**
     * Chọn danh mục từ modal (mobile/tablet)
     */
    selectCategoryFromModal(catId, catPath = "") {
      this.loadCategoryProducts(catId, catPath);
      this.showCategoryModal = false;
      this.categorySearch = "";
    },

    /**
     * Lấy danh sách danh mục hiện tại hiển thị trên slide (desktop)
     * Nếu stack rỗng => root categories, ngược lại lấy từ stack top
     */
    getCurrentSlideCategories() {
      const term = (this.categorySearch || "").toLowerCase();
      let cats;
      if (this.categoryStack.length === 0) {
        // Root level - lọc theo has_products_in_subtree
        cats = (this.categoryTree || []).filter((c) => {
          if (c.has_products_in_subtree === false) return false;
          return this.isCategoryAllowed(c.path, 0);
        });
      } else {
        cats =
          this.categoryStack[this.categoryStack.length - 1].categories || [];
      }
      // Filter by search term
      if (term) {
        cats = cats.filter((c) =>
          (c.name || c.code || "").toLowerCase().includes(term),
        );
      }
      return cats;
    },

    /**
     * Click vào một danh mục cha => slide sang children
     */
    navigateToChildren(cat) {
      // Load products cho danh mục này
      this.loadCategoryProducts(cat.id, cat.path);

      // Nếu có children thì slide sang
      const children = (cat.children || []).filter((c) => {
        if (c.has_products_in_subtree === false) return false;
        return this.isCategoryAllowed(c.path, this.categoryStack.length + 1);
      });
      if (children.length > 0) {
        this.slideDirection = "left";
        this.slideKey++;
        this.categoryStack.push({
          parentPath: cat.path,
          parentName: cat.name || cat.code,
          parentId: cat.id,
          categories: children,
        });
      }
    },

    /**
     * Nút back => slide về mục cha gần nhất
     */
    navigateBack() {
      if (this.categoryStack.length === 0) return;
      this.slideDirection = "right";
      this.slideKey++;
      this.categoryStack.pop();

      // Load products cho level cha
      if (this.categoryStack.length > 0) {
        const parent = this.categoryStack[this.categoryStack.length - 1];
        this.loadCategoryProducts(parent.parentId, parent.parentPath);
      } else {
        // Quay về root => load tất cả
        this.loadCategoryProducts(0, "");
      }
    },

    /**
     * Lấy tên heading cho cột sản phẩm (dynamic)
     */
    getProductHeading() {
      if (this.selectedCategoryPath) {
        return this.getCategoryName(this.selectedCategoryPath);
      }
      return "Tất cả sản phẩm";
    },

    /**
     * Lấy breadcrumb text cho nút back
     */
    getBackLabel() {
      if (this.categoryStack.length === 0) return "Tất cả danh mục";
      return this.categoryStack[this.categoryStack.length - 1].parentName;
    },

    /**
     * Lấy tên danh mục theo path hoặc ID
     */
    getCategoryName(catIdOrPath) {
      if (!catIdOrPath || catIdOrPath === 0) return "Tất cả";

      // Nếu là path (string), tìm trong cây
      if (typeof catIdOrPath === "string" && catIdOrPath !== "") {
        const findInTree = (nodes) => {
          for (const node of nodes) {
            if (node.path === catIdOrPath) return node.name || node.code;
            if (node.children) {
              const found = findInTree(node.children);
              if (found) return found;
            }
          }
          return null;
        };
        const name = findInTree(this.categoryTree);
        if (name) return name;
      }

      // Fallback: tìm theo id trong flat list
      const cat = this.categoryTree.find((c) => c.id === catIdOrPath);
      return cat ? cat.name : "Danh mục";
    },

    /**
     * Load sản phẩm theo danh mục
     * Ưu tiên sử dụng category_path để lấy cả sản phẩm của danh mục con
     */
    loadCategoryProducts(catId, catPath = "") {
      this.selectedCategoryId = catId;
      this.selectedCategoryPath = catPath || "";
      this.productPage = 1;
      this.productQuickSearch = "";
      this.productQuickResults = [];
      this.isLoadingCategoryProducts = true;

      const formData = new FormData();
      formData.append("action", "tgs_pos_get_products_by_category");
      formData.append(
        "nonce",
        window.posTailwindConfig?.nonce ||
          window.posTailwindConfig?.tgsNonce ||
          "",
      );

      // Ưu tiên gửi category_path nếu có
      if (catPath) {
        formData.append("category_path", catPath);
      } else {
        formData.append("cat_id", catId);
      }

      fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
        method: "POST",
        body: formData,
      })
        .then((res) => res.json())
        .then((data) => {
          this.isLoadingCategoryProducts = false;
          if (data.success && Array.isArray(data.data)) {
            this.categoryProducts = data.data.map((p) => ({
              ...p,
              id: p.tgs_product_id || p.id,
              stock_qty: p.stock_qty || 0,
              barcodeMain: p.barcode_main || p.barcodeMain || "", // Map barcode_main to camelCase
              tax: p.tax || 0, // VAT percentage
              priceBeforeTax: p.price_before_tax || p.price || 0, // Giá trước thuế
              image:
                p.image || window.posTailwindConfig?.placeholderImage || "",
            }));
            // flag đã load tất cả khi catId = 0
            if (catId === 0 && !catPath) this.allProductsLoaded = true;
          } else {
            this.categoryProducts = [];
          }
        })
        .catch(() => {
          this.isLoadingCategoryProducts = false;
          this.categoryProducts = [];
        });
    },

    /**
     * Chọn sản phẩm từ kết quả tìm kiếm
     */
    async selectProductFromSearch(product) {
      // Kiểm tra tồn kho trước
      if (product.stock_qty <= 0) {
        this.showToast("warning", "Sản phẩm đã hết hàng");
        return;
      }

      // Nếu sản phẩm không tracking → hiển thị modal chọn số lượng
      if (!product.is_tracking) {
        product.isTracking = false;
        this.selectedProductForQty = product;
        this.quantityToAdd = 1;
        this.showQuantityModal = true;
      } else {
        // Nếu tracking → hiển thị modal chọn lot
        product.isTracking = true;
        this.selectedProductForLot = product;
        this.selectedLots = [];
        this.availableLots = [];
        this.lotSearch = "";
        await this.loadProductLots(product.id);
        if (this.availableLots.length > 0) {
          this.showLotSelectionModal = true;
        } else {
          this.showLotSelectionModal = false;
          this.showToast("warning", "Không còn mã nào khả dụng");
        }
      }
    },

    /**
     * Thêm sản phẩm với lot gần nhất (cho sản phẩm không tracking)
     * Sản phẩm không tracking KHÔNG cần gọi get_product_lots
     */
    async addProductWithNearestLot(product) {
      const tgs_product_id = product.tgs_product_id || product.id;

      // Đảm bảo có đầy đủ thông tin
      product.tgsProductId = tgs_product_id;
      product.id = tgs_product_id;
      product.isTracking = false;
      product.stockQty = product.stock_qty ?? product.stockQty ?? 0;

      // Kiểm tra còn hàng không
      if (product.stockQty <= 0) {
        this.showToast("warning", "Sản phẩm đã hết hàng");
        return;
      }

      // Tạo dummy barcode cho sản phẩm không tracking
      const dummyBarcode = `NO_TRACK_${tgs_product_id}_${Date.now()}_${Math.random()
        .toString(36)
        .substr(2, 9)}`;

      this.addToCartWithLot(product, dummyBarcode);
      this.showToast("success", "Đã thêm sp vào giỏ hàng");
      this.keyword = "";
      this.searchResults = [];
    },

    /**
     * Tính số lượng tối đa có thể thêm vào giỏ (cho quantity modal)
     * Tính theo tất cả các tabs
     */
    getMaxQuantityToAdd() {
      if (!this.selectedProductForQty) return 0;

      const productId =
        this.selectedProductForQty.tgs_product_id ||
        this.selectedProductForQty.id;
      const stockQty = this.selectedProductForQty.stock_qty || 0;

      // Lấy tổng số lượng đã dùng ở tất cả các tabs
      const usedQty = this.getUsedQuantityForProduct(productId);

      return Math.max(0, stockQty - usedQty);
    },

    /**
     * Xác nhận số lượng và thêm vào giỏ (cho sản phẩm không tracking)
     * Sản phẩm không tracking KHÔNG cần gọi get_product_lots
     */
    async confirmQuantitySelection() {
      if (!this.selectedProductForQty || this.quantityToAdd <= 0) {
        this.showQuantityModal = false;
        return;
      }

      const product = this.selectedProductForQty;
      const quantity = parseInt(this.quantityToAdd) || 1;
      const tgs_product_id = product.tgs_product_id || product.id;

      // Đóng modal trước
      this.showQuantityModal = false;
      this.keyword = "";
      this.searchResults = [];

      // Đảm bảo có đầy đủ thông tin sản phẩm
      product.tgsProductId = tgs_product_id;
      product.id = tgs_product_id;
      product.isTracking = false;
      product.is_tracking = false;
      product.stockQty = product.stock_qty ?? product.stockQty ?? 0;

      // MULTI-TAB VALIDATION: Kiểm tra số lượng đã dùng ở tất cả các tab
      const usedQty = this.getUsedQuantityForProduct(tgs_product_id);
      const maxAvailable = product.stockQty - usedQty;

      if (quantity > maxAvailable) {
        this.showToast(
          "warning",
          `Chỉ còn ${maxAvailable} sản phẩm khả dụng (${usedQty} đang ở các tab khác)`,
        );
        this.selectedProductForQty = null;
        this.quantityToAdd = 1;
        return;
      }

      // Thêm sản phẩm vào giỏ với dummy barcodes
      // Sản phẩm không tracking không cần barcode thật
      for (let i = 0; i < quantity; i++) {
        const dummyBarcode = `NO_TRACK_${tgs_product_id}_${Date.now()}_${Math.random()
          .toString(36)
          .substr(2, 9)}`;
        this.addToCartWithLot(product, dummyBarcode);
      }

      this.showToast("success", `Đã thêm ${quantity} sp vào giỏ hàng`);

      // Reset state
      this.selectedProductForQty = null;
      this.quantityToAdd = 1;
    },

    /**
     * Load danh sách lot của sản phẩm
     */
    async loadProductLots(productId) {
      this.selectedLots = [];
      this.lotSearch = "";
      try {
        // productId có thể là tgs_product_id hoặc id từ search results
        const tgs_product_id =
          this.selectedProductForLot?.tgs_product_id ||
          this.selectedProductForLot?.id ||
          productId;

        const formData = new FormData();
        formData.append("action", "tgs_pos_get_product_lots");
        formData.append("product_id", tgs_product_id);
        formData.append("quantity", 1);
        formData.append("nonce", window.posTailwindConfig?.tgsNonce || "");

        const response = await fetch(
          window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
          {
            method: "POST",
            body: formData,
          },
        );

        const data = await response.json();

        if (data.success) {
          this.availableLots = data.data.lots || [];
          // Cập nhật tồn kho hiển thị cho modal theo số lot active
          if (this.selectedProductForLot) {
            this.selectedProductForLot.stock_qty = this.availableLots.length;
            this.selectedProductForLot.stockQty = this.availableLots.length;
          }
          if (this.availableLots.length === 0) {
            this.showToast("warning", "Không còn mã nào khả dụng");
          }
        } else {
          this.availableLots = [];
          this.showToast("error", "Không thể tải danh sách mã");
        }
      } catch (error) {
        console.error("Error loading lots:", error);
        this.availableLots = [];
      }
    },

    filteredLots() {
      const term = (this.lotSearch || "").toLowerCase();
      if (!term) return this.availableLots;
      return this.availableLots.filter(
        (lot) =>
          (lot.barcode || "").toLowerCase().includes(term) ||
          (lot.lot_code || "").toLowerCase().includes(term),
      );
    },

    /**
     * Toggle chọn lot
     */
    toggleLotSelection(lotBarcode) {
      const index = this.selectedLots.indexOf(lotBarcode);
      if (index > -1) {
        this.selectedLots.splice(index, 1);
      } else {
        this.selectedLots.push(lotBarcode);
      }
    },

    /**
     * Kiểm tra lot đã có trong cart chưa (tab hiện tại)
     */
    isLotInCart(lotBarcode) {
      if (!lotBarcode) return false;
      const tab = this.getCurrentTab();
      if (!tab || !Array.isArray(tab.cart)) return false;

      return tab.cart.some(
        (item) =>
          Array.isArray(item.lotBarcodes) &&
          item.lotBarcodes.includes(lotBarcode),
      );
    },

    /**
     * Toggle lot selection với sync cart
     * - Nếu lot đã trong cart → bỏ tick sẽ xóa khỏi cart
     * - Nếu lot chưa trong cart → tick sẽ thêm vào selectedLots (đợi confirm)
     */
    toggleLotWithCart(lotBarcode) {
      // Kiểm tra lot đã trong cart chưa
      if (this.isLotInCart(lotBarcode)) {
        // Lot đã trong cart → bỏ tick = xóa khỏi cart
        const tab = this.getCurrentTab();
        const productId =
          this.selectedProductForLot?.id ||
          this.selectedProductForLot?.tgs_product_id;

        // Tìm item chứa lot này
        for (const item of tab.cart) {
          if (
            Array.isArray(item.lotBarcodes) &&
            item.lotBarcodes.includes(lotBarcode)
          ) {
            // Gọi removeLot để xóa
            this.removeLot(item, lotBarcode);
            this.showToast("info", "Đã xóa mã khỏi giỏ hàng");
            break;
          }
        }
      } else {
        // Lot chưa trong cart → toggle trong selectedLots
        this.toggleLotSelection(lotBarcode);
      }
    },

    /**
     * Xác nhận chọn lot và thêm vào cart
     */
    confirmLotSelection() {
      if (this.selectedLots.length === 0) {
        this.showToast("warning", "Vui lòng chọn ít nhất 1 mã");
        return;
      }

      if (!this.selectedProductForLot) {
        this.showToast("error", "Lỗi: Không có sản phẩm được chọn");
        return;
      }

      const lotCount = this.selectedLots.length;

      // Đảm bảo có đầy đủ thông tin sản phẩm
      const product = {
        ...this.selectedProductForLot,
        id:
          this.selectedProductForLot.tgs_product_id ||
          this.selectedProductForLot.id,
        tgsProductId:
          this.selectedProductForLot.tgs_product_id ||
          this.selectedProductForLot.id,
        isTracking:
          !!this.selectedProductForLot.is_tracking ||
          !!this.selectedProductForLot.isTracking,
      };

      // Thêm từng lot đã chọn vào cart với chi tiết lot (bao gồm HSD)
      this.selectedLots.forEach((lotBarcode) => {
        // Tìm chi tiết lot từ availableLots
        const lotInfo = this.availableLots.find(
          (l) => l.barcode === lotBarcode,
        );
        const lotDetail = {
          barcode: lotBarcode,
          exp_date: lotInfo?.exp_date || null,
          lot_code: lotInfo?.lot_code || null,
          mfg_date: lotInfo?.mfg_date || null,
        };
        this.addToCartWithLot(product, lotBarcode, lotDetail);
      });

      // Đóng modal và reset
      this.showLotSelectionModal = false;
      this.selectedProductForLot = null;
      this.selectedLots = [];
      this.availableLots = [];
      this.keyword = "";
      this.searchResults = [];

      this.showToast("success", "Đã thêm " + lotCount + " mã vào giỏ hàng");
    },

    /**
     * Thêm sản phẩm từ lot barcode (tự động)
     */
    addProductFromLotBarcode(lotData) {
      const product = {
        id: lotData.tgs_product_id, // Dùng TGS product ID làm ID chính
        name: lotData.product_name,
        price: lotData.price,
        image: lotData.image,
        barcodeMain: lotData.barcode_main,
        isTracking: lotData.is_tracking,
        stockQty: lotData.stock_qty,
        tgsProductId: lotData.tgs_product_id,
        regularPrice: lotData.price,
        salePrice: null,
      };

      this.addToCartWithLot(product, lotData.lot_barcode);
    },

    /**
     * Kiểm tra lot barcode đã được dùng ở tab khác chưa
     */
    isLotUsedInOtherTabs(lotBarcode, excludeTabId) {
      if (!lotBarcode) return false;
      return this.orderTabs.some(
        (tab) =>
          tab.id !== excludeTabId &&
          Array.isArray(tab.cart) &&
          tab.cart.some(
            (item) =>
              Array.isArray(item.lotBarcodes) &&
              item.lotBarcodes.includes(lotBarcode),
          ),
      );
    },

    /**
     * Lấy index (1-based) của tab chứa lot barcode này
     * Trả về 0 nếu không tìm thấy (ở tab hiện tại hoặc không có)
     */
    getTabIndexForLot(lotBarcode) {
      if (!lotBarcode) return 0;
      const currentTabId = this.activeTabId;

      for (let i = 0; i < this.orderTabs.length; i++) {
        const tab = this.orderTabs[i];
        // Skip tab hiện tại
        if (tab.id === currentTabId) continue;

        if (Array.isArray(tab.cart)) {
          const hasLot = tab.cart.some(
            (item) =>
              Array.isArray(item.lotBarcodes) &&
              item.lotBarcodes.includes(lotBarcode),
          );
          if (hasLot) {
            return i + 1; // 1-based index
          }
        }
      }
      return 0; // Không ở tab khác
    },

    /**
     * Lấy tất cả các mã đã được sử dụng cho một sản phẩm (check tất cả các tab)
     * Dùng cho sản phẩm không theo dõi lot date
     */
    getUsedLotBarcodesForProduct(productId) {
      const usedBarcodes = new Set();

      // Duyệt qua tất cả các tab
      this.orderTabs.forEach((tab) => {
        if (Array.isArray(tab.cart)) {
          tab.cart.forEach((item) => {
            // Chỉ lấy các mã của sản phẩm cùng productId
            if (
              item.productId === productId &&
              Array.isArray(item.lotBarcodes)
            ) {
              item.lotBarcodes.forEach((barcode) => {
                if (barcode) {
                  usedBarcodes.add(barcode);
                }
              });
            }
          });
        }
      });

      return Array.from(usedBarcodes);
    },

    /**
     * Lấy tổng số lượng đã sử dụng cho một sản phẩm (tất cả tabs)
     * Dùng cho multi-tab validation
     * - Tracking products: đếm số lot barcodes
     * - Non-tracking products: tổng số lượng (sum of lotBarcodes.length)
     */
    getUsedQuantityForProduct(productId) {
      let totalQty = 0;

      this.orderTabs.forEach((tab) => {
        if (Array.isArray(tab.cart)) {
          tab.cart.forEach((item) => {
            if (
              item.productId === productId &&
              Array.isArray(item.lotBarcodes)
            ) {
              totalQty += item.lotBarcodes.length;
            }
          });
        }
      });

      return totalQty;
    },

    /**
     * Thêm sản phẩm vào cart với lot barcode
     * Logic: Nhóm sản phẩm cùng WooCommerce product ID lại với nhau
     */
    addToCartWithLot(product, lotBarcode, lotDetail = null) {
      const tab = this.getCurrentTab();

      // Tìm xem đã có sản phẩm này trong cart chưa (cùng productId - cùng sản phẩm WooCommerce)
      const existingIndex = tab.cart.findIndex(
        (item) => item.productId === product.id,
      );

      // Chặn trùng lot giữa các tab (chỉ kiểm tra nếu có lotBarcode)
      if (lotBarcode && this.isLotUsedInOtherTabs(lotBarcode, tab.id)) {
        this.showToast(
          "warning",
          "Mã này đang ở hóa đơn khác, không thể thêm.",
        );
        return;
      }

      if (existingIndex !== -1) {
        // Đã có sản phẩm → thêm lot barcode (nếu có)
        const existingItem = tab.cart[existingIndex];

        // Thêm lot barcode nếu chưa có
        if (lotBarcode && !existingItem.lotBarcodes.includes(lotBarcode)) {
          existingItem.lotBarcodes.push(lotBarcode);
          // Thêm lot detail nếu có
          if (lotDetail) {
            if (!existingItem.lotDetails) {
              existingItem.lotDetails = [];
            }
            existingItem.lotDetails.push(lotDetail);
          }
          existingItem.qty = existingItem.lotBarcodes.length;

          // Auto-expand mobile cart khi thêm lot thành công
          if (this.isMobile && !this.mobileCartExpanded) {
            this.expandMobileCart();
          }
        }

        // Cập nhật tồn kho (nếu có)
        if (product.stockQty !== undefined) {
          existingItem.stockQty = product.stockQty;
        } else if (product.stock_qty !== undefined) {
          existingItem.stockQty = product.stock_qty;
        }
      } else {
        // Chưa có → thêm mới
        const cartKey = `${product.id}_${Date.now()}`;
        tab.cart.push({
          cartKey: cartKey,
          productId: product.id,
          tgsProductId: product.tgsProductId || null,
          image: product.image,
          name: product.name,
          price: product.price, // Giá sau thuế
          priceBeforeTax:
            product.priceBeforeTax || product.price_before_tax || product.price, // Giá trước thuế
          tax: product.tax ?? 0, // VAT percentage
          regularPrice: product.regularPrice || product.price,
          salePrice: product.salePrice,
          qty: lotBarcode ? 1 : 0,
          barcodeMain: product.barcodeMain || "",
          lotBarcodes: lotBarcode ? [lotBarcode] : [],
          lotDetails: lotDetail ? [lotDetail] : [], // Thêm array lotDetails với chi tiết lot
          stockQty: product.stockQty ?? product.stock_qty ?? 0,
          isTracking: product.isTracking || false,
        });

        // Auto-expand mobile cart khi thêm sản phẩm mới
        if (this.isMobile && !this.mobileCartExpanded) {
          this.expandMobileCart();
        }
      }

      this.updateChange();
      this.checkPromotions(); // Check promotions when item added to cart
    },

    getTotalLotCount() {
      const tab = this.getCurrentTab();
      return tab.cart.reduce(
        (total, item) =>
          total + (item.lotBarcodes ? item.lotBarcodes.length : item.qty || 0),
        0,
      );
    },

    getCartGroupCount() {
      const tab = this.getCurrentTab();
      return tab.cart.length;
    },

    removeLot(item, lotBarcode) {
      const tab = this.getCurrentTab();
      const index = tab.cart.findIndex((i) => i.cartKey === item.cartKey);
      if (index === -1) return;

      const lotIndex = item.lotBarcodes.findIndex(
        (code) => code === lotBarcode,
      );
      if (lotIndex > -1) {
        item.lotBarcodes.splice(lotIndex, 1);
        item.qty = item.lotBarcodes.length;
      }

      if (item.lotBarcodes.length === 0) {
        tab.cart.splice(index, 1);
      }

      this.updateChange();
      // Use $nextTick to ensure state sync before checking promotions
      this.$nextTick(() => {
        this.checkPromotions();
      });
    },

    openProductDetail(item) {
      this.productDetail = {
        name: item.name,
        barcodeMain: item.barcodeMain || "",
        price: item.price,
        stockQty: item.stockQty,
        lotBarcodes: item.lotBarcodes || [],
      };
      this.showProductDetailModal = true;
    },

    closeProductDetail() {
      this.showProductDetailModal = false;
      this.productDetail = null;
    },

    /**
     * Mở modal chọn lot từ item trong giỏ hàng (cho sản phẩm tracking)
     */
    async openLotModalFromCart(item) {
      // Tạo object product từ cart item để dùng cho modal
      const product = {
        id: item.productId,
        tgs_product_id: item.tgsProductId || item.productId,
        name: item.name,
        image: item.image,
        price: item.price,
        barcode_main: item.barcodeMain,
        stock_qty: item.stockQty,
        is_tracking: true,
      };

      this.selectedProductForLot = product;
      this.selectedLots = [];
      this.availableLots = [];
      this.lotSearch = "";

      await this.loadProductLots(product.id);

      if (this.availableLots.length > 0) {
        this.showLotSelectionModal = true;
      } else {
        this.showLotSelectionModal = false;
        this.showToast("warning", "Không còn mã nào khả dụng để thêm");
      }
    },

    /**
     * Thêm số lượng cho sản phẩm không tracking (tự động lấy lot gần nhất)
     * Tối ưu: thêm 1 lot mà không query lại nếu đã có lots cached
     */
    async addQtyNonTracking(item, qtyToAdd = 1) {
      await this.setQtyNonTracking(item, item.lotBarcodes.length + qtyToAdd);
    },

    /**
     * Giảm số lượng cho sản phẩm không tracking (xóa lot cuối cùng)
     */
    decreaseQtyNonTracking(item, qtyToRemove = 1) {
      const currentQty = item.lotBarcodes ? item.lotBarcodes.length : 0;
      const newQty = Math.max(0, currentQty - qtyToRemove);

      if (newQty === 0) {
        // Xóa toàn bộ item khỏi cart
        const tab = this.getCurrentTab();
        const index = tab.cart.findIndex((i) => i.cartKey === item.cartKey);
        if (index > -1) {
          tab.cart.splice(index, 1);
        }
      } else {
        // Xóa các lot cuối cùng
        while (
          item.lotBarcodes.length > newQty &&
          item.lotBarcodes.length > 0
        ) {
          item.lotBarcodes.pop();
        }
        item.qty = item.lotBarcodes.length;
      }
      this.updateChange();
      // Use $nextTick to ensure state sync before checking promotions
      this.$nextTick(() => {
        this.checkPromotions();
      });
    },

    /**
     * Set số lượng cụ thể cho sản phẩm không tracking
     * Sản phẩm không tracking KHÔNG cần gọi get_product_lots
     * Chỉ cần quản lý mảng lotBarcodes với dummy barcodes
     */
    async setQtyNonTracking(item, newQty) {
      const currentQty = item.lotBarcodes ? item.lotBarcodes.length : 0;
      newQty = parseInt(newQty) || 0;
      const tgs_product_id = item.tgsProductId || item.productId;

      // Giới hạn trong khoảng [0, stockQty]
      if (newQty < 0) newQty = 0;

      // MULTI-TAB VALIDATION: Kiểm tra số lượng đã dùng ở các tab khác
      const usedInOtherTabs =
        this.getUsedQuantityForProduct(tgs_product_id) - currentQty;
      const maxAvailable = item.stockQty - usedInOtherTabs;

      if (newQty > maxAvailable) {
        this.showToast(
          "warning",
          `Tối đa ${maxAvailable} sản phẩm (${usedInOtherTabs} đang ở tab khác)`,
        );
        newQty = maxAvailable;
      }

      if (newQty === currentQty) return;

      if (newQty < currentQty) {
        // Giảm số lượng - xóa các lot cuối
        this.decreaseQtyNonTracking(item, currentQty - newQty);
        return;
      }

      // Tăng số lượng - thêm dummy barcodes
      // Sản phẩm không tracking không cần barcode thật, chỉ cần đếm số lượng
      const qtyToAdd = newQty - currentQty;

      for (let i = 0; i < qtyToAdd; i++) {
        // Tạo dummy barcode để đếm số lượng
        const dummyBarcode = `NO_TRACK_${tgs_product_id}_${Date.now()}_${Math.random()
          .toString(36)
          .substr(2, 9)}`;
        item.lotBarcodes.push(dummyBarcode);
      }

      item.qty = item.lotBarcodes.length;
      this.updateChange();
      // Use $nextTick to ensure Alpine state is fully updated before checking promotions
      this.$nextTick(() => {
        this.checkPromotions();
      });
    },

    getCurrentTab() {
      return (
        this.orderTabs.find((t) => t.id === this.activeTabId) ||
        this.orderTabs[0] || { cart: [], customer: null }
      );
    },

    // === CART OPERATIONS ===

    addToCart(product) {
      // Hàm này giữ lại cho tương thích, nhưng không dùng nữa
      // Sử dụng addToCartWithLot thay thế
      if (!product.inStock) return;
      this.addToCartWithLot(product, null);
    },

    removeFromCart(item) {
      const tab = this.getCurrentTab();
      const index = tab.cart.findIndex((i) => i.cartKey === item.cartKey);
      if (index > -1) {
        tab.cart.splice(index, 1);

        this.updateChange();
        this.checkPromotions(); // Re-check promotions when cart changes
      }
    },

    addQty(item, qty) {
      const tab = this.getCurrentTab();
      const index = tab.cart.findIndex((i) => i.cartKey === item.cartKey);
      if (index === -1) return;

      const afterAdd = item.qty + qty;
      if (afterAdd <= 0) {
        tab.cart.splice(index, 1);
      } else {
        // Kiểm tra tồn kho
        if (afterAdd > item.stockQty) {
          this.showToast(
            "warning",
            "Số lượng vượt quá hiện có. Hiện có: " + item.stockQty,
          );
          return;
        }

        tab.cart[index].qty = afterAdd;
      }
      this.updateChange();
      this.checkPromotions(); // Re-check promotions when qty changes
    },

    clearCart() {
      const tab = this.getCurrentTab();
      tab.cart = [];
      this.cash = 0;
      this.change = 0;
      this.resetPromotions(); // Reset promotions when cart is cleared
      this.giftProductLots = {}; // Reset gift product lots
    },

    getTotalPrice() {
      const tab = this.getCurrentTab();
      return tab.cart.reduce((total, item) => {
        const qty = item.lotBarcodes?.length || item.qty || 0;
        return total + qty * item.price;
      }, 0);
    },

    /**
     * Calculate total tax amount for all items in cart
     * Tax = (price - priceBeforeTax) * qty for each item
     */
    getTotalTax() {
      const tab = this.getCurrentTab();
      return tab.cart.reduce((total, item) => {
        const qty = item.lotBarcodes?.length || item.qty || 0;
        const priceAfterTax = parseFloat(item.price || 0);
        const priceBeforeTax = parseFloat(
          item.priceBeforeTax || item.price || 0,
        );
        return total + (priceAfterTax - priceBeforeTax) * qty;
      }, 0);
    },

    /**
     * Get subtotal before tax
     * = Sum of (priceBeforeTax * qty) for all items
     */
    getSubtotalBeforeTax() {
      const tab = this.getCurrentTab();
      return tab.cart.reduce((total, item) => {
        const qty = item.lotBarcodes?.length || item.qty || 0;
        const priceBeforeTax = parseFloat(
          item.priceBeforeTax || item.price || 0,
        );
        return total + priceBeforeTax * qty;
      }, 0);
    },

    /**
     * Get total including tax (after discount)
     */
    getTotalWithTax() {
      const subtotal = this.getTotalPrice();
      const afterDiscount = subtotal - (this.totalDiscount || 0);
      return Math.max(0, afterDiscount);
    },

    /**
     * Get subtotal before discount (for display)
     */
    getSubtotalBeforeDiscount() {
      return this.getTotalPrice();
    },

    /**
     * Calculate tax amount for a single cart item
     * Tax = (price - priceBeforeTax) * qty
     */
    getItemTax(item) {
      const qty = item.lotBarcodes?.length || item.qty || 0;
      const priceAfterTax = parseFloat(item.price || 0);
      const priceBeforeTax = parseFloat(item.priceBeforeTax || item.price || 0);
      return (priceAfterTax - priceBeforeTax) * qty;
    },

    /**
     * Get item total including tax
     * Since price already includes tax, just calculate qty * price
     */
    getItemTotalWithTax(item) {
      const qty = item.lotBarcodes?.length || item.qty || 0;
      return qty * item.price;
    },

    // === PAYMENT ===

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
      // Yêu cầu: có sản phẩm, tổng tiền > 0, và đã chọn khách hàng
      if (tab.cart.length === 0 || total <= 0) return false;
      if (!this.selectedCustomer) return false;

      // Kiểm tra xem tất cả sản phẩm quà tặng có yêu cầu theo dõi đã được chọn mã chưa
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

      return true;
    },

    // === CUSTOMER SEARCH DROPDOWN ===

    searchCustomer() {
      if (!this.customerSearch || this.customerSearch.length < 2) {
        this.customerResults = [];
        this.showCustomerDropdown = false;
        return;
      }

      this.isSearchingCustomer = true;
      this.showCustomerDropdown = true;

      const formData = new FormData();
      formData.append("action", "tgs_pos_search_customer");
      formData.append("query", this.customerSearch);
      formData.append("nonce", window.posTailwindConfig?.nonce || "");

      fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
        method: "POST",
        body: formData,
      })
        .then((res) => res.json())
        .then((data) => {
          this.isSearchingCustomer = false;
          if (data.success && Array.isArray(data.data)) {
            this.customerResults = data.data;
          } else {
            this.customerResults = [];
          }
        })
        .catch(() => {
          this.isSearchingCustomer = false;
          this.customerResults = [];
        });
    },

    selectCustomer(customer) {
      this.selectedCustomer = customer;
      this.customerSearch = `${customer.name} - ${customer.phone}`;
      this.getCurrentTab().customer = customer;
      this.showCustomerDropdown = false;
      this.checkPromotions(); // Re-check promotions for customer-specific discounts
      this.fetchCustomerPoints(); // Lấy điểm tích lũy của khách
    },

    clearCustomer() {
      this.selectedCustomer = null;
      this.customerSearch = "";
      this.customerResults = [];
      this.showCustomerDropdown = false;
      this.getCurrentTab().customer = null;
      // Reset points redemption
      this.customerPoints = 0;
      this.availableRewards = [];
      this.selectedRewards = [];
      this.pointsToDeduct = 0;
    },

    openCustomerModal() {
      // Thêm mới - form trống hoàn toàn
      this.isEditingCustomer = false;
      this.newCustomer = {
        name: "",
        phone: "",
        address: "",
        email: "",
        note: "",
      };
      this.customerPhoneError = "";
      this.isValidatingPhone = false;
      this.showCustomerModal = true;
    },

    closeCustomerModal() {
      this.showCustomerModal = false;
      this.isEditingCustomer = false;
      this.customerPhoneError = "";
      this.isValidatingPhone = false;
      // Reset form
      this.newCustomer = {
        name: "",
        phone: "",
        address: "",
        email: "",
        note: "",
      };
    },

    // Validate phone - check if exists locally
    async validateCustomerPhone() {
      const phone = this.newCustomer.phone?.trim();

      // Reset error if empty
      if (!phone || phone.length < 9) {
        this.customerPhoneError = "";
        return;
      }

      this.isValidatingPhone = true;
      this.customerPhoneError = "";

      try {
        const formData = new FormData();
        formData.append("action", "tgs_pos_search_customer");
        formData.append("nonce", window.posTailwindConfig?.nonce || "");
        formData.append("query", phone);

        const response = await fetch(
          window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
          {
            method: "POST",
            body: formData,
          },
        );
        const data = await response.json();

        // Check nếu backend trả về error (SĐT thuộc NCC)
        if (!data.success && data.data?.message) {
          this.customerPhoneError = data.data.message;
          return;
        }

        if (data.success && data.data.length > 0) {
          // Check if exact phone match exists
          const exactMatch = data.data.find((c) => c.phone === phone);
          if (exactMatch) {
            this.customerPhoneError = `Khách hàng "${exactMatch.name}" với SĐT này đã tồn tại`;
          }
        }
      } catch (err) {
      } finally {
        this.isValidatingPhone = false;
      }
    },

    editCustomer() {
      // Sửa khách hàng đã chọn - prefill thông tin
      if (!this.selectedCustomer) {
        this.showToast("warning", "Chưa chọn khách hàng");
        return;
      }
      this.isEditingCustomer = true;
      this.newCustomer = {
        id: this.selectedCustomer.id,
        name: this.selectedCustomer.name || "",
        phone: this.selectedCustomer.phone || "",
        address: this.selectedCustomer.address || "",
        email: this.selectedCustomer.email || "",
        note: this.selectedCustomer.note || "",
      };
      this.showCustomerModal = true;
    },

    openCustomerManager() {
      // Giữ lại để tương thích - redirect sang editCustomer nếu có khách đã chọn
      if (this.selectedCustomer) {
        this.editCustomer();
      } else {
        this.openCustomerModal();
      }
    },

    saveCustomer() {
      if (!this.newCustomer.phone) {
        this.showToast("warning", "Vui lòng nhập số điện thoại");
        return;
      }

      const formData = new FormData();
      formData.append("action", "tgs_pos_save_customer");
      formData.append("nonce", window.posTailwindConfig?.nonce || "");
      formData.append("name", this.newCustomer.name);
      formData.append("phone", this.newCustomer.phone);
      formData.append("address", this.newCustomer.address);
      formData.append("email", this.newCustomer.email);
      formData.append("note", this.newCustomer.note);

      fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
        method: "POST",
        body: formData,
      })
        .then((res) => res.json())
        .then((data) => {
          if (data.success) {
            this.selectCustomer(data.data);
            this.showCustomerModal = false;
            this.showToast("success", "Đã lưu khách hàng");
          } else {
            this.showToast("error", data.data?.message || "Có lỗi xảy ra");
          }
        })
        .catch(() => {
          this.showToast("error", "Có lỗi xảy ra");
        });
    },

    /**
     * Mở modal đổi quà: Tính toán lại danh sách quà dựa trên giỏ hàng hiện tại + điểm khách hàng
     */
    async openRewardsModal() {
      if (!this.selectedCustomer) return;

      this.showRewardsModal = true;
      this.loadingRewards = true;
      this.availableRewards = [];
      // Không reset selectedRewards để giữ lựa chọn của người dùng khi mở lại modal

      // Gọi API check promotion với context là đổi điểm
      const formData = new FormData();
      formData.append("action", "tgs_pos_check_promotions");
      formData.append("nonce", window.posTailwindConfig?.nonce || "");
      formData.append("cart_items", JSON.stringify(this.getCurrentTab().cart));
      formData.append("cart_total", this.getTotalPrice());
      formData.append(
        "customer_id",
        this.selectedCustomer.tgs_person_id || this.selectedCustomer.id,
      );
      formData.append("include_rewards", "true"); // Flag để báo backend trả về list quà

      try {
        const response = await fetch(
          window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
          {
            method: "POST",
            body: formData,
          },
        );
        const data = await response.json();

        if (data.success && data.data.rewards_data) {
          // Backend trả về: available_rewards, customer_points
          this.availableRewards =
            data.data.rewards_data.available_rewards || [];
          this.customerPoints = parseInt(
            data.data.rewards_data.customer_points || 0,
          );

          // Xóa các reward đã chọn nếu không còn trong danh sách available (ví dụ rules thay đổi)
          this.selectedRewards = this.selectedRewards.filter((selected) =>
            this.availableRewards.some(
              (avail) =>
                avail.index === selected.index &&
                avail.points === selected.points,
            ),
          );
        }
      } catch (err) {
        this.showToast("error", "Không thể tải danh sách quà tặng");
      } finally {
        this.loadingRewards = false;
      }
    },

    /**
     * Chọn/Bỏ chọn một phần quà
     */
    toggleReward(reward) {
      const existingIndex = this.selectedRewards.findIndex(
        (r) => r.index === reward.index,
      );

      if (existingIndex > -1) {
        // Bỏ chọn
        this.selectedRewards.splice(existingIndex, 1);
      } else {
        // Chọn mới
        // 1. Check đủ điểm không (tính tổng các quà đã chọn + quà này)
        const currentPointsUsed = this.selectedRewards.reduce(
          (sum, r) => sum + r.points,
          0,
        );
        if (currentPointsUsed + reward.points > this.customerPoints) {
          this.showToast("warning", "Không đủ điểm để đổi thêm quà này");
          return;
        }

        // 2. Check allow_multiple (nếu promotion config không cho chọn nhiều - cái này backend xử lý, ở đây client check đơn giản)
        // Hiện tại giả sử backend cho phép nhiều quà

        this.selectedRewards.push(reward);
      }

      this.calculatePointsRedemption();
    },

    isRewardSelected(reward) {
      return this.selectedRewards.some((r) => r.index === reward.index);
    },

    getRemainingPoints() {
      const used = this.selectedRewards.reduce((sum, r) => sum + r.points, 0);
      return Math.max(0, this.customerPoints - used);
    },

    /**
     * Tính toán promotion từ các quà đã chọn và đưa vào appliedPromotions
     */
    calculatePointsRedemption() {
      // Xóa các promotion đổi điểm cũ
      this.appliedPromotions = this.appliedPromotions.filter(
        (p) => p.type !== "points_redemption",
      );
      this.totalDiscount = 0; // Reset và tính lại từ đầu các loại promo khác nếu cần

      // Nếu có quà được chọn, tạo giả lập promotion object
      if (this.selectedRewards.length > 0) {
        // Group rewards lại hoặc add từng cái
        this.selectedRewards.forEach((reward) => {
          this.appliedPromotions.push({
            id: "redemption_" + reward.index,
            name: "Đổi: " + reward.product_name,
            type: "points_redemption",
            discount_amount: 0, // Không giảm tiền đơn hàng
            gift_product: {
              id: reward.product_id,
              name: reward.product_name,
              quantity: reward.quantity,
              is_tracking: reward.is_tracking,
            },
            points_used: reward.points,
          });
        });

        this.pointsToDeduct = this.selectedRewards.reduce(
          (sum, r) => sum + r.points,
          0,
        );
      } else {
        this.pointsToDeduct = 0;
      }

      // Re-apply other promotions (discount)
      // Logic thực tế cần phức tạp hơn để không conflict, ở đây đơn giản hóa
      this.checkPromotions();
    },

    // === PROMOTIONS/DISCOUNTS ===

    /**
     * Kiểm tra các promotion áp dụng được cho cart hiện tại
     * Tự động gọi khi cart thay đổi
     */
    async checkPromotions() {
      const tab = this.getCurrentTab();

      // Reset nếu cart rỗng
      if (!tab || tab.cart.length === 0) {
        this.availablePromotions = [];
        this.appliedPromotions = [];
        this.totalDiscount = 0;
        return;
      }

      this.isCheckingPromotions = true;

      const formData = new FormData();
      formData.append("action", "tgs_pos_check_promotions");
      formData.append("nonce", window.posTailwindConfig?.nonce || "");
      formData.append("cart_items", JSON.stringify(tab.cart));
      formData.append("cart_total", this.getTotalPrice()); // getTotalPrice() already includes tax
      formData.append("customer_id", this.selectedCustomer?.tgs_person_id || 0);

      try {
        const response = await fetch(
          window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
          {
            method: "POST",
            body: formData,
          },
        );
        const data = await response.json();

        if (data.success) {
          this.availablePromotions = data.data.promotions || [];
          // Auto-apply tất cả promotions đủ điều kiện
          this.applyAllPromotions();
        }
      } catch (err) {
      } finally {
        this.isCheckingPromotions = false;
      }
    },

    /**
     * Áp dụng tất cả promotions khả dụng (cộng dồn)
     */
    applyAllPromotions() {
      // Lọc ra các promotion chưa được áp dụng qua coupon
      const couponPromoIds = this.appliedPromotions
        .filter((p) => p.appliedViaCoupon)
        .map((p) => p.id);

      // Thêm promotions tự động (không phải từ coupon)
      const autoPromotions = this.availablePromotions.filter(
        (p) => !couponPromoIds.includes(p.id),
      );

      // Merge: giữ coupon promotions + thêm auto promotions
      const couponPromotions = this.appliedPromotions.filter(
        (p) => p.appliedViaCoupon,
      );
      this.appliedPromotions = [...couponPromotions, ...autoPromotions];

      this.calculateTotalDiscount();
    },

    /**
     * Tính tổng discount từ tất cả promotions đã áp dụng
     * Bỏ qua các promotion dạng tích điểm (loyalty_points)
     */
    calculateTotalDiscount() {
      let total = 0;
      for (const promo of this.appliedPromotions) {
        // Bỏ qua promotion dạng tích điểm - không phải giảm giá
        if (promo.type === "loyalty_points") {
          continue;
        }

        const result = promo.calculated_result;
        if (result?.discount_amount) {
          // Làm tròn đến hàng trăm (VD: 599.523 -> 599.500)
          const amount =
            Math.round(parseFloat(result.discount_amount) / 100) * 100;
          total += amount;
        }
      }
      this.totalDiscount = total;
      this.updateChange();
    },

    /**
     * Áp dụng mã coupon
     */
    async applyCoupon() {
      if (!this.couponCode.trim()) {
        this.couponError = "Vui lòng nhập mã giảm giá";
        return;
      }

      this.isApplyingCoupon = true;
      this.couponError = "";

      const tab = this.getCurrentTab();
      const formData = new FormData();
      formData.append("action", "tgs_pos_apply_coupon");
      formData.append("nonce", window.posTailwindConfig?.nonce || "");
      formData.append("coupon_code", this.couponCode.trim());
      formData.append("cart_total", this.getTotalPrice());
      formData.append("cart_items", JSON.stringify(tab?.cart || []));
      formData.append("customer_id", this.selectedCustomer?.tgs_person_id || 0);

      try {
        const response = await fetch(
          window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
          {
            method: "POST",
            body: formData,
          },
        );
        const data = await response.json();

        if (data.success && data.data.promotion) {
          const promo = data.data.promotion;

          // Kiểm tra promotion đã được áp dụng chưa
          if (this.appliedPromotions.find((p) => p.id === promo.id)) {
            this.couponError = "Mã giảm giá này đã được áp dụng";
            return;
          }

          // Đánh dấu áp dụng qua coupon
          promo.appliedViaCoupon = true;
          this.appliedPromotions.push(promo);
          this.calculateTotalDiscount();

          this.showToast("success", "Đã áp dụng mã: " + this.couponCode);
          this.couponCode = "";
          this.couponError = "";
        } else {
          this.couponError = data.data?.message || "Mã không hợp lệ";
        }
      } catch (err) {
        this.couponError = "Có lỗi xảy ra";
      } finally {
        this.isApplyingCoupon = false;
      }
    },

    /**
     * Xóa một promotion đã áp dụng
     */
    removePromotion(promoId) {
      this.appliedPromotions = this.appliedPromotions.filter(
        (p) => p.id !== promoId,
      );
      this.calculateTotalDiscount();
    },

    /**
     * Reset tất cả promotions
     */
    resetPromotions() {
      this.appliedPromotions = [];
      this.availablePromotions = [];
      this.totalDiscount = 0;
      this.couponCode = "";
      this.couponError = "";
    },

    /**
     * Lấy tổng điểm tích lũy từ các promotion loyalty_points
     */
    getTotalLoyaltyPoints() {
      let totalPoints = 0;
      for (const promo of this.appliedPromotions) {
        if (promo.type === "loyalty_points") {
          const result = promo.calculated_result;
          if (result?.points_earned) {
            totalPoints += parseInt(result.points_earned) || 0;
          }
        }
      }
      return totalPoints;
    },

    /**
     * Lấy chi tiết điểm tích lũy (loại điểm, hệ số nhân)
     */
    getLoyaltyPointsDetails() {
      const details = [];
      for (const promo of this.appliedPromotions) {
        if (promo.type === "loyalty_points") {
          const result = promo.calculated_result;
          if (result?.points_earned) {
            details.push({
              name: promo.name,
              points: parseInt(result.points_earned) || 0,
              pointType: result.point_type || "standard",
              multiplier: result.multiplier || 1,
            });
          }
        }
      }
      return details;
    },

    /**
     * Lấy điểm tích lũy cho receipt (sau khi checkout)
     */
    getReceiptLoyaltyPoints() {
      if (this.lastOrderLoyaltyPoints !== undefined) {
        return this.lastOrderLoyaltyPoints;
      }
      return this.getTotalLoyaltyPoints();
    },

    /**
     * Lấy danh sách sản phẩm tặng từ các promotions
     * Bao gồm: buy_x_get_y, buy_product_get_product, gift_by_amount, points_redemption
     * Kèm theo lotDetails nếu sản phẩm có tracking
     */
    getGiftProducts() {
      const gifts = [];

      // Helper function to check if a product has tracking
      const getProductTracking = (productId) => {
        if (!productId) return false;

        // Check in cart
        const tab = this.getCurrentTab();
        const cartItem = tab.cart.find(
          (p) => p.tgsProductId == productId || p.productId == productId,
        );
        if (cartItem) {
          return cartItem.isTracking === true || cartItem.isTracking === 1;
        }

        // Check in search results
        const product = this.searchResults.find(
          (p) => p.tgsProductId == productId || p.id == productId,
        );
        if (product) {
          return (
            product.is_tracking === true ||
            product.is_tracking === 1 ||
            product.is_tracking === "1"
          );
        }

        // Check in category products
        const catProduct = this.categoryProducts.find(
          (p) => p.tgsProductId == productId || p.id == productId,
        );
        if (catProduct) {
          return (
            catProduct.is_tracking === true ||
            catProduct.is_tracking === 1 ||
            catProduct.is_tracking === "1"
          );
        }

        return false; // Default: no tracking
      };

      // Helper to get lot details for a gift
      const getGiftLotDetails = (promoId, productId) => {
        const key = `${promoId}_${productId}`;
        const lotData = this.giftProductLots?.[key] || [];

        // Trả về lot details array (đã là objects với exp_date)
        return lotData.map((lot) => {
          if (typeof lot === "object") return lot;
          // Convert string barcode to object
          return {
            barcode: lot,
            lot_code: lot,
            exp_date: null,
            mfg_date: null,
          };
        });
      };

      for (const promo of this.appliedPromotions) {
        const result = promo.calculated_result;
        if (!result) continue;

        // buy_x_get_y: free_items
        if (promo.type === "buy_x_get_y" && result.free_items > 0) {
          const productId = result.free_product_id || null;
          // Check for is_tracking from result first (backend may provide it)
          const isTracking =
            result.is_tracking !== undefined ||
            result.gift_is_tracking !== undefined
              ? result.is_tracking == 1 ||
                result.is_tracking === true ||
                result.gift_is_tracking == 1 ||
                result.gift_is_tracking === true
              : getProductTracking(productId);

          gifts.push({
            promoId: promo.id,
            promoName: promo.name,
            promoType: promo.type,
            productId: productId,
            productName: result.free_product_name || "Sản phẩm tặng",
            quantity: result.free_items,
            isGift: true,
            isTracking: isTracking,
            price: 0,
            lotDetails: isTracking
              ? getGiftLotDetails(promo.id, productId)
              : [],
          });
        }

        // buy_product_get_product: gift_product_id
        if (
          promo.type === "buy_product_get_product" &&
          result.gift_product_id
        ) {
          const productId = result.gift_product_id;
          const isTracking =
            result.is_tracking !== undefined ||
            result.gift_is_tracking !== undefined
              ? result.is_tracking == 1 ||
                result.is_tracking === true ||
                result.gift_is_tracking == 1 ||
                result.gift_is_tracking === true
              : getProductTracking(productId);

          gifts.push({
            promoId: promo.id,
            promoName: promo.name,
            promoType: promo.type,
            productId: productId,
            productName: result.gift_product_name || "Sản phẩm tặng",
            quantity: result.gift_quantity || 1,
            isGift: true,
            isTracking: isTracking,
            price: 0,
            lotDetails: isTracking
              ? getGiftLotDetails(promo.id, productId)
              : [],
          });
        }

        // gift_by_amount: gift_id
        if (promo.type === "gift_by_amount" && result.gift_id) {
          const productId = result.gift_id;
          const isTracking =
            result.is_tracking !== undefined ||
            result.gift_is_tracking !== undefined
              ? result.is_tracking == 1 ||
                result.is_tracking === true ||
                result.gift_is_tracking == 1 ||
                result.gift_is_tracking === true
              : getProductTracking(productId);

          gifts.push({
            promoId: promo.id,
            promoName: promo.name,
            promoType: promo.type,
            productId: productId,
            productName: result.gift_name || "Quà tặng",
            quantity: 1,
            isGift: true,
            isTracking: isTracking,
            price: 0,
            lotDetails: isTracking
              ? getGiftLotDetails(promo.id, productId)
              : [],
          });
        }

        // grand_opening / birthday: gift_product_id (quà tặng khai trương / sinh nhật)
        if (
          (promo.type === "grand_opening" || promo.type === "birthday") &&
          result.gift_product_id
        ) {
          const productId = result.gift_product_id;
          const isTracking =
            result.is_tracking !== undefined ||
            result.gift_is_tracking !== undefined
              ? result.is_tracking == 1 ||
                result.is_tracking === true ||
                result.gift_is_tracking == 1 ||
                result.gift_is_tracking === true
              : getProductTracking(productId);

          gifts.push({
            promoId: promo.id,
            promoName: promo.name,
            promoType: promo.type,
            productId: productId,
            productName:
              result.gift_product_name || result.gift_name || "Quà tặng",
            quantity: result.gift_quantity || 1,
            isGift: true,
            isTracking: isTracking,
            price: 0,
            lotDetails: isTracking
              ? getGiftLotDetails(promo.id, productId)
              : [],
          });
        }

        // points_redemption: gift_product_id (khi đã chọn đổi quà)
        if (
          promo.type === "points_redemption" &&
          result.redeemed &&
          result.gift_product_id
        ) {
          const productId = result.gift_product_id;
          const isTracking =
            result.is_tracking !== undefined ||
            result.gift_is_tracking !== undefined
              ? result.is_tracking == 1 ||
                result.is_tracking === true ||
                result.gift_is_tracking == 1 ||
                result.gift_is_tracking === true
              : getProductTracking(productId);

          gifts.push({
            promoId: promo.id,
            promoName: promo.name,
            promoType: promo.type,
            productId: productId,
            productName: result.gift_product_name || "Quà đổi điểm",
            quantity: result.gift_quantity || 1,
            isGift: true,
            isTracking: isTracking,
            price: 0,
            pointsUsed: result.points_used || 0,
            lotDetails: isTracking
              ? getGiftLotDetails(promo.id, productId)
              : [],
          });
        }
      }
      return gifts;
    },

    /**
     * Lấy sản phẩm tặng cho receipt
     */
    getReceiptGiftProducts() {
      if (this.lastOrderGiftProducts && this.lastOrderGiftProducts.length > 0) {
        return this.lastOrderGiftProducts;
      }
      return this.getGiftProducts();
    },

    // === POINTS REDEMPTION (Đổi điểm lấy quà) ===

    /**
     * Lấy điểm hiện có của khách hàng từ server
     */
    async fetchCustomerPoints() {
      if (!this.selectedCustomer?.tgs_person_id) {
        this.customerPoints = 0;
        this.availableRewards = [];
        return;
      }

      try {
        const formData = new FormData();
        formData.append("action", "tgs_pos_get_customer_points");
        formData.append("nonce", window.posTailwindConfig?.nonce || "");
        formData.append("customer_id", this.selectedCustomer.tgs_person_id);

        const response = await fetch(
          window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
          {
            method: "POST",
            body: formData,
          },
        );
        const data = await response.json();

        if (data.success) {
          this.customerPoints = parseInt(data.data.points) || 0;
        }
      } catch (err) {
        console.error("Error fetching customer points:", err);
        this.customerPoints = 0;
      }
    },

    /**
     * Lấy danh sách quà đổi thưởng từ promotions
     */
    getAvailableRewardsFromPromotions() {
      const rewards = [];
      for (const promo of this.appliedPromotions) {
        if (promo.type === "points_redemption") {
          const result = promo.calculated_result;
          if (result?.available_rewards) {
            for (const reward of result.available_rewards) {
              rewards.push({
                ...reward,
                promoId: promo.id,
                promoName: promo.name,
                canRedeem: this.customerPoints >= reward.points,
              });
            }
          }
        }
      }
      this.availableRewards = rewards;
      return rewards;
    },

    /**
     * Mở modal chọn quà đổi điểm
     */
    openRewardsModal() {
      this.getAvailableRewardsFromPromotions();
      this.showRewardsModal = true;
    },

    /**
     * Đóng modal chọn quà
     */
    closeRewardsModal() {
      this.showRewardsModal = false;
    },

    /**
     * Chọn/bỏ chọn quà đổi điểm
     */
    toggleRewardSelection(reward) {
      if (!reward.canRedeem) {
        this.showToast("warning", "Không đủ điểm để đổi quà này");
        return;
      }

      const existingIndex = this.selectedRewards.findIndex(
        (r) => r.index === reward.index && r.promoId === reward.promoId,
      );

      if (existingIndex >= 0) {
        // Bỏ chọn
        this.selectedRewards.splice(existingIndex, 1);
      } else {
        // Kiểm tra tổng điểm có đủ không
        const totalPointsNeeded =
          this.selectedRewards.reduce((sum, r) => sum + r.points, 0) +
          reward.points;
        if (totalPointsNeeded > this.customerPoints) {
          this.showToast("warning", "Không đủ điểm để đổi thêm quà này");
          return;
        }
        // Thêm vào danh sách đã chọn
        this.selectedRewards.push(reward);
      }

      this.calculatePointsToDeduct();
    },

    /**
     * Kiểm tra quà đã được chọn chưa
     */
    isRewardSelected(reward) {
      return this.selectedRewards.some(
        (r) => r.index === reward.index && r.promoId === reward.promoId,
      );
    },

    /**
     * Tính tổng điểm sẽ bị trừ
     */
    calculatePointsToDeduct() {
      this.pointsToDeduct = this.selectedRewards.reduce(
        (sum, r) => sum + r.points,
        0,
      );
    },

    /**
     * Xác nhận đổi quà
     */
    confirmRewardSelection() {
      if (this.selectedRewards.length === 0) {
        this.showToast("warning", "Vui lòng chọn ít nhất 1 quà");
        return;
      }

      // Thêm quà đã chọn vào gift products
      for (const reward of this.selectedRewards) {
        // Cập nhật calculated_result của promotion tương ứng
        const promo = this.appliedPromotions.find(
          (p) => p.id === reward.promoId,
        );
        if (promo) {
          promo.calculated_result = {
            ...promo.calculated_result,
            redeemed: true,
            points_used: reward.points,
            gift_product_id: reward.product_id,
            gift_product_name: reward.product_name,
            gift_quantity: reward.quantity || 1,
            selected_reward_index: reward.index,
          };
        }
      }

      this.showToast(
        "success",
        `Đã chọn ${this.selectedRewards.length} quà đổi điểm`,
      );
      this.closeRewardsModal();
    },

    /**
     * Xóa quà đã chọn đổi điểm
     */
    clearSelectedRewards() {
      this.selectedRewards = [];
      this.pointsToDeduct = 0;

      // Reset calculated_result của các promotions points_redemption
      for (const promo of this.appliedPromotions) {
        if (
          promo.type === "points_redemption" &&
          promo.calculated_result?.redeemed
        ) {
          delete promo.calculated_result.redeemed;
          delete promo.calculated_result.points_used;
          delete promo.calculated_result.gift_product_id;
          delete promo.calculated_result.gift_product_name;
          delete promo.calculated_result.gift_quantity;
          delete promo.calculated_result.selected_reward_index;
        }
      }
    },

    /**
     * Lấy điểm còn lại sau khi đổi quà
     */
    getRemainingPoints() {
      return Math.max(0, this.customerPoints - this.pointsToDeduct);
    },

    /**
     * Lấy số điểm đã dùng cho receipt
     */
    getReceiptPointsUsed() {
      if (this.lastOrderPointsUsed > 0) return this.lastOrderPointsUsed;
      return this.pointsToDeduct;
    },

    // === ORDER SUBMISSION ===

    submitOrder() {
      if (!this.canSubmit()) return;

      // Xác nhận thanh toán bằng custom modal
      this.showConfirm(
        "Xác nhận thanh toán",
        "Bạn có chắc chắn muốn thanh toán đơn này không?",
        () => this.processSubmitOrder(),
      );
    },

    /**
     * Thực hiện thanh toán sau khi xác nhận
     */
    processSubmitOrder() {
      const time = new Date();
      this.receiptNo = `HD${Math.round(time.getTime() / 1000)}`;
      this.receiptDate = this.formatDate(time);

      // Validate khách hàng
      if (!this.selectedCustomer) {
        this.showToast(
          "warning",
          "Vui lòng chọn khách hàng trước khi thanh toán",
        );
        return;
      }

      const total = this.getTotalWithTax();
      // Với POS: mặc định thu đủ tiền, tự gán tiền mặt = tổng, không cho nhập thiếu/thừa
      if (this.paymentMethod === "cash") {
        this.cash = total;
        this.change = 0;
      }

      // Lưu đơn trước khi mở modal in
      this.isSavingOrder = true;
      this.saveOrderToServer()
        .then((result) => {
          this.isSavingOrder = false;
          if (!result?.success) {
            this.showToast("error", result?.message || "Lưu đơn thất bại");
            return;
          }

          // Snapshot đơn để hiển thị hóa đơn, rồi làm mới tab cho khách tiếp theo
          this.lastOrderCart = JSON.parse(
            JSON.stringify(this.getCurrentTab().cart),
          );
          this.lastOrderCustomer = this.selectedCustomer
            ? { ...this.selectedCustomer }
            : null;
          this.lastOrderPayment = {
            cash: this.cash,
            change: this.change,
            paymentMethod: this.paymentMethod,
          };
          // Lưu promotions để hiển thị trong receipt
          this.lastOrderPromotions = JSON.parse(
            JSON.stringify(this.appliedPromotions),
          );
          this.lastOrderDiscount = this.totalDiscount;
          this.lastOrderLoyaltyPoints = this.getTotalLoyaltyPoints();
          this.lastOrderGiftProducts = this.getGiftProducts();
          this.lastOrderPointsUsed = this.pointsToDeduct;

          this.clearCart();
          this.clearCustomer();
          this.clearSelectedRewards(); // Reset điểm đổi quà

          // Đồng bộ mã hóa đơn thực tế trả về từ API
          if (result.data?.sale_code) {
            this.receiptNo = result.data.sale_code;
          }
          this.lastOrderInfo = result.data || {};

          // Route based on payment method
          const isWooGateway = this.paymentMethod.startsWith("ttck_up_");

          if (isWooGateway || this.paymentMethod === "transfer") {
            // Show QR modal for WooCommerce gateways or old transfer
            if (isWooGateway) {
              // WooCommerce gateway: use QR from backend
              this.qrImageUrl = result.data?.qr_url || "";
              this.qrOrderId = result.data?.wc_order_id || 0;
              this.qrCheckAttempts = 0;
              this.qrGatewayInfo = result.data?.gateway_info || null;
            } else {
              // Old transfer: generate VietQR
              this.generateQRCode();
              this.qrGatewayInfo = null;
            }

            this.showQRModal = true;

            // Start auto-check for WooCommerce gateways
            if (isWooGateway && this.qrOrderId > 0) {
              this.startPaymentAutoCheck();
            }
          } else {
            // Cash/Card - direct to receipt
            this.isPrintPending = true;
            this.showReceiptModal = true;
          }

          // Collapse cart trên mobile sau khi tạo đơn mới
          if (this.isMobile && this.mobileCartExpanded) {
            this.collapseMobileCart();
          }
        })
        .catch(() => {
          this.isSavingOrder = false;
          this.showToast("error", "Không thể lưu đơn hàng");
        });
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

    async printReceipt() {
      this.isReceiptLoading = true;

      try {
        // Nếu chưa có dữ liệu đơn đã lưu, lưu trước
        if (!this.lastOrderInfo?.sale_code) {
          this.isSavingOrder = true;
          const saveResult = await this.saveOrderToServer();
          this.isSavingOrder = false;

          if (!saveResult?.success) {
            this.isReceiptLoading = false;
            this.showToast("error", saveResult?.message || "Lưu đơn thất bại");
            return;
          }

          if (saveResult.data?.sale_code) {
            this.receiptNo = saveResult.data.sale_code;
          }
          this.lastOrderInfo = saveResult.data || {};
          // Snapshot nếu chưa có
          if (!this.lastOrderCart.length) {
            this.lastOrderCart = JSON.parse(
              JSON.stringify(this.getCurrentTab().cart),
            );
            this.lastOrderCustomer = this.selectedCustomer
              ? { ...this.selectedCustomer }
              : null;
            this.lastOrderPayment = {
              cash: this.cash,
              change: this.change,
              paymentMethod: this.paymentMethod,
            };
            this.clearCart();
            this.clearCustomer();
          }
        }

        const receiptContent = document.getElementById("receipt-content");
        const printArea = document.getElementById("print-area");
        const titleBefore = document.title;

        if (receiptContent && printArea) {
          printArea.innerHTML = receiptContent.innerHTML;
          document.title = this.receiptNo;
          window.print();
          printArea.innerHTML = "";
          document.title = titleBefore;
        }

        // Không tự đóng modal, yêu cầu người dùng xác nhận trạng thái in
        this.showToast(
          "info",
          "Kiểm tra máy in rồi chọn Đã in xong hoặc Không in được.",
        );
      } finally {
        this.isReceiptLoading = false;
      }
    },

    markPrinted() {
      if (!this.lastOrderInfo?.order_id) {
        this.showToast("warning", "Không tìm thấy mã phiếu để đánh dấu in");
        return;
      }
      this.isReceiptLoading = true;
      this.isMarkingPrinted = true;
      const formData = new FormData();
      formData.append("action", "tgs_pos_mark_order_printed");
      formData.append("nonce", window.posTailwindConfig?.nonce || "");
      formData.append("ledger_id", this.lastOrderInfo.order_id);
      fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
        method: "POST",
        body: formData,
      })
        .then((res) => res.json())
        .then((data) => {
          this.isMarkingPrinted = false;
          this.isReceiptLoading = false;
          if (data.success) {
            this.isPrintPending = false;
            this.showReceiptModal = false;
            // Refresh product stock after order completion
            this.refreshProductStock();
            // Show toast after modal closes
            this.$nextTick(() => {
              this.showToast("success", "Đã đánh dấu hóa đơn đã in");
            });
          } else {
            this.showToast(
              "error",
              data?.data?.message || "Không thể đánh dấu đã in",
            );
          }
        })
        .catch(() => {
          this.isMarkingPrinted = false;
          this.isReceiptLoading = false;
          this.showToast("error", "Không thể đánh dấu đã in");
        });
    },

    markNotPrinted() {
      this.isReceiptLoading = true;
      this.isPrintPending = false;
      this.showReceiptModal = false;
      this.isReceiptLoading = false;
      // Refresh product stock after order completion
      this.refreshProductStock();
      // Show toast after modal closes
      this.$nextTick(() => {
        this.showToast("warning", "Đã ghi nhận: chưa in được hóa đơn");
      });
    },

    /**
     * Refresh product stock quantities after order completion
     * Updates categoryProducts and productQuickResults with fresh stock data
     */
    async refreshProductStock() {
      try {
        // Reload current category products
        if (
          this.selectedCategoryId !== null &&
          this.selectedCategoryId !== undefined
        ) {
          const formData = new FormData();
          formData.append("action", "tgs_pos_get_products_by_category");
          formData.append(
            "nonce",
            window.posTailwindConfig?.nonce ||
              window.posTailwindConfig?.tgsNonce ||
              "",
          );
          formData.append("cat_id", this.selectedCategoryId);

          const response = await fetch(
            window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
            {
              method: "POST",
              body: formData,
            },
          );

          const data = await response.json();

          if (data.success && Array.isArray(data.data)) {
            this.categoryProducts = data.data.map((p) => ({
              ...p,
              id: p.tgs_product_id || p.id,
              stock_qty: p.stock_qty || 0,
              barcodeMain: p.barcode_main || p.barcodeMain || "",
              tax: p.tax || 0,
              image:
                p.image || window.posTailwindConfig?.placeholderImage || "",
            }));
          }
        }

        // Also refresh quick search results if any
        if (this.productQuickSearch.trim().length >= 2) {
          await this.quickSearchProducts();
        }
      } catch (error) {
        console.error("Error refreshing product stock:", error);
      }
    },

    saveOrderToServer() {
      const tab = this.getCurrentTab();

      // Chuẩn bị dữ liệu theo format yêu cầu cho TGS
      const products = [];
      for (const item of tab.cart) {
        // Nhóm theo tgsProductId (TGS product ID)
        const tgs_product_id = item.tgsProductId || item.productId;
        const existing = products.find((p) => p.product_id === tgs_product_id);

        if (existing) {
          // Đã có → cộng số lượng và merge lot barcodes
          existing.quantity += item.qty;
          if (item.lotBarcodes && item.lotBarcodes.length > 0) {
            existing.lot_barcodes = existing.lot_barcodes.concat(
              item.lotBarcodes,
            );
            // Remove duplicates
            existing.lot_barcodes = [...new Set(existing.lot_barcodes)];
          }
        } else {
          // Chưa có → thêm mới
          products.push({
            product_id: tgs_product_id, // TGS product ID
            quantity: item.qty,
            price: item.price,
            tax_percent: item.tax || 0, // VAT percentage từ cart item
            lot_barcodes: item.lotBarcodes || [],
            note: "Bán lẻ theo đơn POS",
          });
        }
      }

      const formData = new FormData();
      formData.append("action", "tgs_pos_save_order");
      formData.append("nonce", window.posTailwindConfig?.nonce || "");
      formData.append("items", JSON.stringify(tab.cart)); // Giữ để tracking
      formData.append("products", JSON.stringify(products)); // Format cho TGS hook
      formData.append("total", this.getTotalWithTax()); // Total with tax
      formData.append("payment_method", this.paymentMethod);
      formData.append("cash", this.cash);
      formData.append("change", this.change);
      formData.append("receipt_no", this.receiptNo);
      formData.append("customer_id", this.selectedCustomer?.id || "");
      formData.append(
        "tgs_person_id",
        this.selectedCustomer?.tgs_person_id || "",
      );
      formData.append("customer_phone", this.selectedCustomer?.phone || "");
      formData.append("customer_name", this.selectedCustomer?.name || "");
      formData.append("customer_email", this.selectedCustomer?.email || "");
      formData.append("customer_address", this.selectedCustomer?.address || "");

      // Promotion/Discount data
      formData.append("discount", this.totalDiscount || 0);
      formData.append("discount_type", "amount");
      formData.append(
        "applied_promotions",
        JSON.stringify(
          this.appliedPromotions.map((p) => ({
            id: p.id,
            name: p.name,
            type: p.type,
            discount_amount: p.calculated_result?.discount_amount || 0,
            points_earned: p.calculated_result?.points_earned || 0,
            appliedViaCoupon: p.appliedViaCoupon || false,
          })),
        ),
      );

      // Gift products từ promotions (buy_x_get_y, buy_product_get_product, etc.)
      const giftProducts = this.getGiftProducts();
      formData.append("gift_products", JSON.stringify(giftProducts));

      // Gift product lot barcodes (for tracking products)
      formData.append(
        "gift_product_lots",
        JSON.stringify(this.giftProductLots || {}),
      );

      // Points redemption - điểm đã sử dụng để đổi quà
      formData.append("points_used", this.pointsToDeduct);
      formData.append("selected_rewards", JSON.stringify(this.selectedRewards));

      return fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        {
          method: "POST",
          body: formData,
        },
      )
        .then((res) => res.json())
        .then((data) => {
          if (data && data.success) {
            this.lastOrderInfo = data.data || {};
            return { success: true, data: data.data };
          }
          return {
            success: false,
            message: data?.data?.message || "Không thể lưu đơn hàng",
          };
        })
        .catch(() => {
          return { success: false, message: "Không thể kết nối máy chủ" };
        });
    },

    getReceiptItems() {
      if (this.lastOrderCart && this.lastOrderCart.length > 0)
        return this.lastOrderCart;
      return this.getCurrentTab().cart;
    },

    getReceiptCustomer() {
      if (this.lastOrderCustomer) return this.lastOrderCustomer;
      return this.selectedCustomer;
    },

    // Promotions info for receipt
    getReceiptPromotions() {
      if (this.lastOrderPromotions && this.lastOrderPromotions.length > 0)
        return this.lastOrderPromotions;
      return this.appliedPromotions;
    },

    getReceiptDiscount() {
      if (this.lastOrderDiscount > 0) return this.lastOrderDiscount;
      return this.totalDiscount;
    },

    // Customer info for receipt - dùng methods thay vì get accessors
    getCustomerName() {
      const customer = this.getReceiptCustomer();
      return customer?.name || "";
    },

    getCustomerPhone() {
      const customer = this.getReceiptCustomer();
      return customer?.phone || "";
    },

    getCustomerCode() {
      const customer = this.getReceiptCustomer();
      // Ưu tiên user_login từ wp_users
      return customer?.user_login || "";
    },

    getReceiptTotalPrice() {
      const list = this.getReceiptItems();
      return list.reduce((total, item) => {
        const qty = item.lotBarcodes?.length || item.qty || 0;
        return total + qty * item.price;
      }, 0);
    },

    getReceiptCash() {
      if (
        this.lastOrderPayment &&
        typeof this.lastOrderPayment.cash === "number"
      )
        return this.lastOrderPayment.cash;
      return this.cash;
    },

    getReceiptChange() {
      if (
        this.lastOrderPayment &&
        typeof this.lastOrderPayment.change === "number"
      )
        return this.lastOrderPayment.change;
      return this.change;
    },

    /**
     * Get total number of distinct items in receipt
     */
    getReceiptTotalItemCount() {
      const list = this.getReceiptItems();
      return list.reduce((total, item) => {
        const qty = item.lotBarcodes?.length || item.qty || 0;
        return total + qty;
      }, 0);
    },

    /**
     * Get total tax amount for receipt items
     * Tax = (price - priceBeforeTax) * qty for each item
     */
    getReceiptTax() {
      const list = this.getReceiptItems();
      return list.reduce((total, item) => {
        const qty = item.lotBarcodes?.length || item.qty || 0;
        const priceAfterTax = parseFloat(item.price || 0);
        const priceBeforeTax = parseFloat(
          item.priceBeforeTax || item.price || 0,
        );
        return total + (priceAfterTax - priceBeforeTax) * qty;
      }, 0);
    },

    /**
     * Get receipt total including tax (after discount)
     */
    getReceiptTotalWithTax() {
      // getReceiptTotalPrice() already includes tax (price field includes VAT)
      const subtotal = this.getReceiptTotalPrice();
      const discount = this.getReceiptDiscount();
      return Math.max(0, subtotal - discount);
    },

    /**
     * Get payment method display text
     */
    getPaymentMethodText() {
      const method = this.lastOrderPayment?.method || this.paymentMethod;
      switch (method) {
        case "cash":
          return "TIỀN MẶT";
        case "transfer":
          return "CHUYỂN KHOẢN";
        case "card":
          return "THẺ";
        default:
          return "TIỀN MẶT";
      }
    },

    // === QUICK ACTIONS / SETTINGS ===

    openExpiringReport() {
      window.open("/pos-expiring", "_blank");
    },

    openThemeConfig() {
      this.showThemeModal = true;
    },

    applyThemeColor() {
      document.documentElement.style.setProperty(
        "--pos-accent",
        this.themeColor,
      );
    },

    applySoundSetting() {
      // Sync from localStorage on init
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

    openOrderHistory() {
      this.isLoadingOrders = true;
      const formData = new FormData();
      formData.append("action", "tgs_pos_list_orders");
      formData.append("nonce", window.posTailwindConfig?.nonce || "");

      fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
        method: "POST",
        body: formData,
      })
        .then((res) => res.json())
        .then((data) => {
          this.isLoadingOrders = false;
          if (data.success && Array.isArray(data.data)) {
            this.orderHistory = data.data;
            this.showOrderHistoryModal = true;
          } else {
            this.showToast(
              "error",
              data?.data?.message || "Không lấy được danh sách đơn",
            );
          }
        })
        .catch(() => {
          this.isLoadingOrders = false;
          this.showToast("error", "Không lấy được danh sách đơn");
        });
    },

    // === FORMATTING ===

    formatNumber(number) {
      // Làm tròn số nguyên và format với dấu . (VD: 599500 -> "599.500")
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

    // === CONFIRM MODAL ===

    /**
     * Show confirm modal with callback
     */
    showConfirm(title, message, callback) {
      this.confirmModalTitle = title;
      this.confirmModalMessage = message;
      this.confirmModalCallback = callback;
      this.showConfirmModal = true;
    },

    /**
     * Handle confirm action
     */
    confirmAction() {
      this.showConfirmModal = false;
      if (typeof this.confirmModalCallback === "function") {
        this.confirmModalCallback();
      }
      this.confirmModalCallback = null;
    },

    /**
     * Handle cancel action
     */
    cancelConfirm() {
      this.showConfirmModal = false;
      this.confirmModalCallback = null;
    },

    /**
     * Load WooCommerce payment gateways (TTCK)
     */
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

    /**
     * Select WooCommerce gateway
     */
    selectWooGateway(gateway) {
      this.paymentMethod = gateway.id;
      this.selectedGateway = gateway;
    },

    /**
     * Start auto-check payment status polling
     */
    startPaymentAutoCheck() {
      this.stopPaymentAutoCheck();

      const maxAttempts = 40; // 40 × 3s = 2 minutes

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

    /**
     * Stop auto-check polling
     */
    stopPaymentAutoCheck() {
      if (this.qrPollingInterval) {
        clearInterval(this.qrPollingInterval);
        this.qrPollingInterval = null;
      }
    },

    /**
     * Close QR modal (enhanced to stop polling)
     */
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
}

window.initPosApp = initPosApp;
