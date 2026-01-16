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
  return {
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
    showProductDetailModal: false,
    productDetail: null,
    // Quantity Modal (for non-tracking products)
    showQuantityModal: false,
    selectedProductForQty: null,
    quantityToAdd: 1,
    // Category browsing
    categories: [],
    categoryTree: [],
    categoryProducts: [],
    selectedCategoryId: null,
    isLoadingCategories: false,
    isLoadingCategoryProducts: false,
    categorySearch: "",
    productQuickSearch: "",
    productQuickResults: [],
    isSearchingQuickProducts: false,
    productPage: 1,
    productPageSize: 18,
    allProductsLoaded: false,
    showCategoryModal: false, // Category modal for mobile/tablet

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
        "swing"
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
        "swing"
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
            ""
        );

        const response = await fetch(
          window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
          {
            method: "POST",
            body: formData,
          }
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
    html5QrCode: null,
    lastScannedBarcode: "",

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
      this.initBarcodeScannerModal();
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
        (this.handleCartDragBound = this.handleCartDrag.bind(this))
      );
      document.addEventListener(
        "mouseup",
        (this.stopCartDragBound = this.stopCartDrag.bind(this))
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
        (p) => p.name.match(regex) || (p.sku && p.sku.match(regex))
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

    // === BARCODE CAMERA SCANNING ===

    /**
     * Initialize barcode scanner modal listeners
     */
    initBarcodeScannerModal() {
      const modal = document.getElementById("barcodeScannerModal");
      if (!modal) return;

      // When modal is shown, start camera
      modal.addEventListener("shown.bs.modal", () => {
        this.startBarcodeScanner();
      });

      // When modal is hidden, stop camera
      modal.addEventListener("hidden.bs.modal", () => {
        this.stopBarcodeScanner();
      });

      // Use scanned barcode button
      const useBtn = document.getElementById("use-scanned-barcode");
      if (useBtn) {
        useBtn.addEventListener("click", () => {
          if (this.lastScannedBarcode) {
            this.keyword = this.lastScannedBarcode;
            bootstrap.Modal.getInstance(modal).hide();
            this.showToast("success", "Đã quét: " + this.lastScannedBarcode);
          }
        });
      }
    },

    /**
     * Open barcode scanner modal
     */
    openBarcodeScanner() {
      if (!this.cameraEnabled) {
        this.showToast("warning", "Quét camera đang tắt trong Cấu hình POS");
        return;
      }
      const modal = new bootstrap.Modal(
        document.getElementById("barcodeScannerModal")
      );
      modal.show();
    },

    /**
     * Start barcode scanner camera
     */
    startBarcodeScanner() {
      const readerElement = document.getElementById("barcode-reader");
      if (!readerElement || typeof Html5Qrcode === "undefined") {
        this.showToast("error", "Không thể khởi động camera");
        return;
      }

      // Hide result area
      document.getElementById("barcode-result").style.display = "none";

      this.html5QrCode = new Html5Qrcode("barcode-reader");

      const config = {
        fps: 10,
        qrbox: { width: 250, height: 79 },
        aspectRatio: 16 / 9,
      };

      this.html5QrCode
        .start(
          { facingMode: "environment" },
          config,
          (decodedText) => {
            // On successful scan - put directly into search input and process
            this.lastScannedBarcode = decodedText;

            // Put code into barcode search input
            const barcodeInput = document.getElementById(
              "barcode-search-input"
            );
            if (barcodeInput) {
              barcodeInput.value = decodedText;
              this.keyword = decodedText;
            }

            // Process the barcode immediately
            this.processBarcodeInput(decodedText);

            // Stop scanner after successful scan
            this.stopBarcodeScanner();
            this.showBarcodeScanner = false;

            // Close the modal after successful scan
            const modal = document.getElementById("barcodeScannerModal");
            if (modal) {
              const bsModal = bootstrap.Modal.getInstance(modal);
              if (bsModal) {
                bsModal.hide();
              }
            }
          },
          (errorMessage) => {
            // Ignore errors during scanning
          }
        )
        .catch((err) => {
          console.error("Camera error:", err);
          this.showToast(
            "error",
            "Không thể truy cập camera. Vui lòng cấp quyền camera."
          );
        });
    },

    /**
     * Stop barcode scanner camera
     */
    stopBarcodeScanner() {
      if (this.html5QrCode && this.html5QrCode.isScanning) {
        this.html5QrCode
          .stop()
          .then(() => {
            this.html5QrCode.clear();
          })
          .catch((err) => {
            console.error("Error stopping camera:", err);
          });
      }
      this.lastScannedBarcode = "";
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

      // Collapse cart panel trên mobile khi có barcode input
      if (this.isMobile && this.mobileCartExpanded) {
        this.collapseMobileCart();
      }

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
          }
        );

        const data = await response.json();

        if (data.success) {
          // Tìm thấy lot barcode → hiển thị duy nhất 1 kết quả, yêu cầu nhân viên chọn
          const p = data.data;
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
          this.searchResults = [productObj];
          this.keyword = p.lot_barcode || barcode;
          // Chuẩn bị modal lot với đúng lot đã quét
          this.selectedProductForLot = productObj;
          this.selectedLots = [];
          this.availableLots = [
            {
              lot_id: p.lot_id || 0,
              barcode: p.lot_barcode,
              lot_code: p.lot_barcode,
              mfg_date: p.mfg_date || "",
              exp_date: p.exp_date || "",
              days_remaining: p.days_remaining || null,
              is_active: true,
            },
          ];
          this.lotSearch = p.lot_barcode || "";
          this.showLotSelectionModal = true;
          this.barcodeBuffer = "";
          this.isBarcodeScan = false;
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
          }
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
    loadCategories() {
      this.isLoadingCategories = true;
      const formData = new FormData();
      formData.append("action", "tgs_pos_get_categories");
      formData.append(
        "nonce",
        window.posTailwindConfig?.nonce ||
          window.posTailwindConfig?.tgsNonce ||
          ""
      );
      fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
        method: "POST",
        body: formData,
      })
        .then((res) => res.json())
        .then((data) => {
          this.isLoadingCategories = false;
          if (data.success && Array.isArray(data.data)) {
            this.categories = data.data;
            this.categoryTree = this.buildCategoryTree(data.data);
            // Mặc định chọn "Tất cả danh mục"
            this.selectedCategoryId = 0;
            this.loadCategoryProducts(0);
          }
        })
        .catch(() => {
          this.isLoadingCategories = false;
        });
    },

    buildCategoryTree(categories) {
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

    filteredCategoryTree() {
      const term = (this.categorySearch || "").toLowerCase();
      if (!term) return this.categoryTree;
      return this.categoryTree.filter((cat) =>
        (cat.name || "").toLowerCase().includes(term)
      );
    },

    /**
     * Chọn danh mục từ modal (mobile/tablet)
     */
    selectCategoryFromModal(catId) {
      this.loadCategoryProducts(catId);
      this.showCategoryModal = false;
      this.categorySearch = "";
    },

    /**
     * Lấy tên danh mục theo ID
     */
    getCategoryName(catId) {
      if (!catId || catId === 0) return "Tất cả";
      const cat = this.categoryTree.find((c) => c.id === catId);
      return cat ? cat.name : "Danh mục";
    },

    loadCategoryProducts(catId) {
      if (catId === null || catId === undefined) return;
      this.selectedCategoryId = catId;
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
          ""
      );
      formData.append("cat_id", catId);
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
            if (catId === 0) this.allProductsLoaded = true;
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
          `Chỉ còn ${maxAvailable} sản phẩm khả dụng (${usedQty} đang ở các tab khác)`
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
          }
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
          (lot.lot_code || "").toLowerCase().includes(term)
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
          item.lotBarcodes.includes(lotBarcode)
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
          (l) => l.barcode === lotBarcode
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
              item.lotBarcodes.includes(lotBarcode)
          )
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
              item.lotBarcodes.includes(lotBarcode)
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
        (item) => item.productId === product.id
      );

      // Chặn trùng lot giữa các tab
      if (lotBarcode && this.isLotUsedInOtherTabs(lotBarcode, tab.id)) {
        this.showToast(
          "warning",
          "Mã này đang ở hóa đơn khác, không thể thêm."
        );
        return;
      }

      if (existingIndex !== -1) {
        // Đã có → tăng số lượng và thêm lot barcode (nếu có)
        const existingItem = tab.cart[existingIndex];
        if (lotBarcode && existingItem.lotBarcodes.includes(lotBarcode)) {
          this.showToast("warning", "Mã này đã có trong giỏ");
          return;
        }
        if (lotBarcode && !existingItem.lotBarcodes.includes(lotBarcode)) {
          existingItem.lotBarcodes.push(lotBarcode);
          // Thêm lot detail nếu có
          if (lotDetail) {
            if (!existingItem.lotDetails) {
              existingItem.lotDetails = [];
            }
            existingItem.lotDetails.push(lotDetail);
          }
        }
        existingItem.qty = existingItem.lotBarcodes.length;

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
          priceBeforeTax: product.priceBeforeTax || product.price_before_tax || product.price, // Giá trước thuế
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
      }

      // Auto-expand mobile cart when adding products
      if (this.isMobile && !this.mobileCartExpanded) {
        this.expandMobileCart();
      }

      this.updateChange();
    },

    getTotalLotCount() {
      const tab = this.getCurrentTab();
      return tab.cart.reduce(
        (total, item) =>
          total + (item.lotBarcodes ? item.lotBarcodes.length : item.qty || 0),
        0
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
        (code) => code === lotBarcode
      );
      if (lotIndex > -1) {
        item.lotBarcodes.splice(lotIndex, 1);
        item.qty = item.lotBarcodes.length;
      }

      if (item.lotBarcodes.length === 0) {
        tab.cart.splice(index, 1);
      }

      this.updateChange();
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
          `Tối đa ${maxAvailable} sản phẩm (${usedInOtherTabs} đang ở tab khác)`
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
            "Số lượng vượt quá hiện có. Hiện có: " + item.stockQty
          );
          return;
        }

        tab.cart[index].qty = afterAdd;
      }
      this.updateChange();
    },

    clearCart() {
      const tab = this.getCurrentTab();
      tab.cart = [];
      this.cash = 0;
      this.change = 0;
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
        const priceBeforeTax = parseFloat(item.priceBeforeTax || item.price || 0);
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
        const priceBeforeTax = parseFloat(item.priceBeforeTax || item.price || 0);
        return total + priceBeforeTax * qty;
      }, 0);
    },

    /**
     * Get total including tax
     * Since price already includes tax (local_product_price_after_tax), this returns same as getTotalPrice()
     */
    getTotalWithTax() {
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
      this.change = this.cash - this.getTotalPrice();
    },

    canSubmit() {
      const tab = this.getCurrentTab();
      const total = this.getTotalPrice();
      // Yêu cầu: có sản phẩm, tổng tiền > 0, và đã chọn khách hàng
      if (tab.cart.length === 0 || total <= 0) return false;
      if (!this.selectedCustomer) return false;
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
    },

    clearCustomer() {
      this.selectedCustomer = null;
      this.customerSearch = "";
      this.customerResults = [];
      this.showCustomerDropdown = false;
      this.getCurrentTab().customer = null;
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
          }
        );
        const data = await response.json();

        if (data.success && data.data.length > 0) {
          // Check if exact phone match exists
          const exactMatch = data.data.find(c => c.phone === phone);
          if (exactMatch) {
            this.customerPhoneError = `Khách hàng "${exactMatch.name}" với SĐT này đã tồn tại`;
          }
        }
      } catch (err) {
        console.error("Error validating phone:", err);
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

    // === ORDER SUBMISSION ===

    submitOrder() {
      if (!this.canSubmit()) return;

      // Xác nhận thanh toán bằng custom modal
      this.showConfirm(
        "Xác nhận thanh toán",
        "Bạn có chắc chắn muốn thanh toán đơn này không?",
        () => this.processSubmitOrder()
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
          "Vui lòng chọn khách hàng trước khi thanh toán"
        );
        return;
      }

      const total = this.getTotalPrice();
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
            JSON.stringify(this.getCurrentTab().cart)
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
            } else {
              // Old transfer: generate VietQR
              this.generateQRCode();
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
        memo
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
              JSON.stringify(this.getCurrentTab().cart)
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
          "Kiểm tra máy in rồi chọn Đã in xong hoặc Không in được."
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
              data?.data?.message || "Không thể đánh dấu đã in"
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
              ""
          );
          formData.append("cat_id", this.selectedCategoryId);

          const response = await fetch(
            window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
            {
              method: "POST",
              body: formData,
            }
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
              item.lotBarcodes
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
      formData.append("total", this.getTotalPrice());
      formData.append("payment_method", this.paymentMethod);
      formData.append("cash", this.cash);
      formData.append("change", this.change);
      formData.append("receipt_no", this.receiptNo);
      formData.append("customer_id", this.selectedCustomer?.id || "");
      formData.append(
        "tgs_person_id",
        this.selectedCustomer?.tgs_person_id || ""
      );
      formData.append("customer_phone", this.selectedCustomer?.phone || "");
      formData.append("customer_name", this.selectedCustomer?.name || "");
      formData.append("customer_email", this.selectedCustomer?.email || "");
      formData.append("customer_address", this.selectedCustomer?.address || "");

      return fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        {
          method: "POST",
          body: formData,
        }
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
      return customer?.user_login || '';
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
        const priceBeforeTax = parseFloat(item.priceBeforeTax || item.price || 0);
        return total + (priceAfterTax - priceBeforeTax) * qty;
      }, 0);
    },

    /**
     * Get receipt total including tax
     * = getReceiptTotalPrice() (price already includes tax)
     */
    getReceiptTotalWithTax() {
      return this.getReceiptTotalPrice();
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
        this.themeColor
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
              data?.data?.message || "Không lấy được danh sách đơn"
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
      return (number || 0).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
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
      return `${d}/${m}/${y} ${h}:${min}`;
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
          { method: "POST", body: formData }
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
            { method: "POST", body: formData }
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
    },
  };
}

window.initPosApp = initPosApp;
