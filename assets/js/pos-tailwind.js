/**
 * POS Tailwind App - Core (State + Init + Tabs)
 *
 * All domain methods are loaded from module files:
 *   pos-barcode.js, pos-category.js, pos-cart.js, pos-customer.js,
 *   pos-promotion.js, pos-payment.js, pos-order.js, pos-ui.js,
 *   pos-gift-lots.js, pos-persistence.js, pos-keyboard.js,
 *   pos-dashboard.js, pos-notes.js, pos-split-payment.js
 */

function initPosApp() {
  // Mix in methods from external module files
  const giftLotMethods = window.posGiftLotMethods || {};
  const persistenceMethods = window.posPersistenceMethods || {};
  const keyboardMethods = window.posKeyboardMethods || {};
  const dashboardMethods = window.posDashboardMethods || {};
  const notesMethods = window.posNotesMethods || {};
  const splitPaymentMethods = window.posSplitPaymentMethods || {};
  const barcodeMethods = window.posBarcodeMethods || {};
  const categoryMethods = window.posCategoryMethods || {};
  const cartMethods = window.posCartMethods || {};
  const customerMethods = window.posCustomerMethods || {};
  const promotionMethods = window.posPromotionMethods || {};
  const paymentMethods = window.posPaymentMethods || {};
  const orderMethods = window.posOrderMethods || {};
  const uiMethods = window.posUiMethods || {};

  return {
    // Include all mixin modules
    ...giftLotMethods,
    ...persistenceMethods,
    ...keyboardMethods,
    ...dashboardMethods,
    ...notesMethods,
    ...splitPaymentMethods,
    ...barcodeMethods,
    ...categoryMethods,
    ...cartMethods,
    ...customerMethods,
    ...promotionMethods,
    ...paymentMethods,
    ...orderMethods,
    ...uiMethods,

    // ===== STATE =====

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
    soundEnabled: true,

    // Products
    products: [],
    selectedProductForLot: null,
    showLotSelectionModal: false,
    availableLots: [],
    availableVariantCombos: [],
    selectedVariantComboHash: "",
    isLoadingVariantCombos: false,
    selectedLots: [],
    selectedLotDetailsByBarcode: {},
    lotSearch: "",
    showProductDetailModal: false,
    productDetail: null,
    // Quantity Modal (non-tracking)
    showQuantityModal: false,
    selectedProductForQty: null,
    quantityToAdd: 1,
    // Gift lot selection modal
    showGiftLotModal: false,
    selectedGiftForLotSelection: null,
    giftAvailableLots: [],
    selectedGiftLots: [],
    giftLotSearch: "",
    giftProductLots: {},
    giftOptionChoices: {}, // { [promoId]: chosenOptionIndex } for buy_x_get_y với nhiều gift_options

    // Category browsing
    categories: [],
    categoryTree: [],
    selectedCategoryPaths:
      window.posTailwindConfig?.selectedCategoryPaths || [],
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
    showCloseTabModal: false,
    tabToClose: null,

    // Customer
    customerSearch: "",
    customerResults: [],
    selectedCustomer: null,
    isSearchingCustomer: false,
    showCustomerDropdown: false,
    showCustomerModal: false,
    isEditingCustomer: false,
    newCustomer: { name: "", phone: "", address: "", email: "", note: "" },
    customerPhoneError: "",
    isValidatingPhone: false,

    // Promotions / Discounts
    appliedPromotions: [],
    availablePromotions: [],
    totalDiscount: 0,
    couponCode: "",
    couponError: "",
    isCheckingPromotions: false,
    isApplyingCoupon: false,

    // Rewards / Points
    showRewardsModal: false,
    loadingRewards: false,
    availableRewards: [],
    selectedRewards: [],
    customerPoints: 0,
    pointsToDeduct: 0,
    lastOrderPointsUsed: 0,

    // Mobile
    mobileCartExpanded: false,
    checkoutStep: 1,
    isMobile: window.innerWidth < 1025,
    isMobileMenuOpen: false,
    cartPanelHeight: 50,
    isDraggingCart: false,
    dragStartY: 0,
    dragStartHeight: 50,

    // Payment
    paymentMethod: "cash",
    cash: 0,
    change: 0,
    showQRModal: false,
    qrImageUrl: "",
    qrGatewayInfo: null,
    wooGateways: [],
    isLoadingGateways: false,
    selectedGateway: null,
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
    lastOrderPromotions: [],
    lastOrderDiscount: 0,
    lastOrderLoyaltyPoints: 0,
    lastOrderGiftProducts: [],
    isMarkingPrinted: false,
    lastOrderInfo: {},
    isPrintPending: false,
    isReceiptLoading: false,

    // UI / Modals
    showThemeModal: false,
    showOrderHistoryModal: false,
    orderHistory: [],
    isLoadingOrders: false,
    showConfirmModal: false,
    confirmModalTitle: "",
    confirmModalMessage: "",
    confirmModalCallback: null,

    // ===== INIT =====

    init() {
      this.loadProducts();
      this.addNewTab();
      this.checkMobile();
      this.initBarcodeCaptureModal();
      this.applyThemeColor();
      this.applySoundSetting();
      this.loadCategories();
      this.loadCategoryProducts(0);
      this.loadPaymentGateways();

      if (typeof this.restoreCartFromStorage === "function") {
        this.restoreCartFromStorage();
      }
      if (typeof this.initCartPersistence === "function") {
        this.initCartPersistence();
      }
      if (typeof this.initKeyboardShortcuts === "function") {
        this.initKeyboardShortcuts();
      }
      if (typeof this.initGlobalScannerListener === "function") {
        this.initGlobalScannerListener();
      }
      if (typeof this.startStockPolling === "function") {
        this.startStockPolling();
      }

      document.addEventListener("click", (e) => {
        if (!e.target.closest(".customer-search-container")) {
          this.showCustomerDropdown = false;
        }
      });
      window.addEventListener("resize", () => this.checkMobile());
      this.preventMobileRefresh();
    },

    // ===== TAB MANAGEMENT =====

    addNewTab() {
      this.tabCounter++;
      const newTab = { id: this.tabCounter, cart: [], customer: null };
      this.orderTabs.push(newTab);
      this.activeTabId = newTab.id;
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

    getCurrentTab() {
      return (
        this.orderTabs.find((t) => t.id === this.activeTabId) ||
        this.orderTabs[0] || { cart: [], customer: null }
      );
    },
  };
}

window.initPosApp = initPosApp;
