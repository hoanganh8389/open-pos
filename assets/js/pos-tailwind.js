/**
 * POS Tailwind App - Core (State + Init + Tabs)
 *
 * All domain methods are loaded from module files:
 *   pos-barcode.js, pos-category.js, pos-cart.js, pos-customer.js,
 *   pos-promotion.js, pos-payment.js, pos-order.js, pos-ui.js,
 *   pos-gift-lots.js, pos-persistence.js, pos-keyboard.js,
 *   pos-dashboard.js, pos-notes.js, pos-split-payment.js
 */

function installPosAdminAjaxSessionGuard() {
  if (
    typeof window === "undefined" ||
    typeof window.fetch !== "function" ||
    window.__tgsPosAdminAjaxGuardInstalled
  ) {
    return;
  }

  const originalFetch = window.fetch.bind(window);

  const getConfig = () => window.posTailwindConfig || window.posCommonConfig || {};

  const getPosAction = (input, init) => {
    const body = init?.body;
    if (!body) {
      return "";
    }

    try {
      if (typeof FormData !== "undefined" && body instanceof FormData) {
        return String(body.get("action") || "");
      }

      if (typeof URLSearchParams !== "undefined" && body instanceof URLSearchParams) {
        return String(body.get("action") || "");
      }

      if (typeof body === "string") {
        const params = new URLSearchParams(body);
        return String(params.get("action") || "");
      }
    } catch (error) {
      return "";
    }

    return "";
  };

  const getLoginUrl = () =>
    getConfig().loginUrl || getConfig().dashboardUrl || "/wp-login.php";

  const updatePosNonces = (payload) => {
    if (!payload || typeof payload !== "object") {
      return;
    }

    if (!window.posTailwindConfig) {
      window.posTailwindConfig = {};
    }

    if (payload.nonce) {
      window.posTailwindConfig.nonce = payload.nonce;
    }

    if (payload.tgs_nonce) {
      window.posTailwindConfig.tgsNonce = payload.tgs_nonce;
    }

    if (payload.login_url) {
      window.posTailwindConfig.loginUrl = payload.login_url;
    }
  };

  const getPosAppData = () => {
    const alpineRoot = document.querySelector("[x-data]");
    if (!alpineRoot) {
      return null;
    }

    if (typeof window.Alpine !== "undefined" && typeof window.Alpine.$data === "function") {
      const alpineData = window.Alpine.$data(alpineRoot);
      if (alpineData) {
        return alpineData;
      }
    }

    if (alpineRoot.__x && alpineRoot.__x.$data) {
      return alpineRoot.__x.$data;
    }

    return null;
  };

  /**
   * Báo về server: vì sao máy này vừa bị đá khỏi phiên.
   *
   * THUẦN GHI NHẬN — không đổi hành vi POS. Người dùng vẫn bị đá y như trước,
   * chỉ khác là giờ có để lại dấu vết. Đọc ở: wp-content/uploads/tgs-pos-logout.log
   * (multisite thì trong uploads/sites/<blog_id>/).
   *
   * Dùng sendBeacon vì trình duyệt bảo đảm gửi xong kể cả khi trang đang bị
   * điều hướng đi — fetch thường sẽ bị huỷ giữa chừng, đúng lúc ta cần nó nhất.
   */
  const reportLogoutCause = (info) => {
    try {
      const payload = new FormData();
      payload.append("action", "tgs_pos_log_logout_reason");
      payload.append("pos_action", String(info.action || ""));
      payload.append("status", String(info.status || ""));
      payload.append("nguon", String(info.nguon || ""));
      // Khi phiên đã chết, server thấy user=0 nên không biết là ai. Tên nhân viên
      // được nhúng vào trang lúc tải (còn đang đăng nhập) nên vẫn dùng được —
      // đây là manh mối duy nhất cho biết tài khoản nào vừa mất phiên.
      payload.append("who", String(getConfig().cashierName || ""));
      payload.append("url", String(location.href || "").slice(0, 200));
      payload.append("body", String(info.body || "").slice(0, 300));
      payload.append("ua", String(navigator.userAgent || "").slice(0, 150));

      const url = getConfig().ajaxUrl || "/wp-admin/admin-ajax.php";

      if (navigator.sendBeacon) {
        navigator.sendBeacon(url, payload);
      } else {
        originalFetch(url, { method: "POST", body: payload, keepalive: true });
      }

      console.error("[POS] Bị đá khỏi phiên:", info);
    } catch (e) {
      // Ghi nhận hỏng thì thôi, tuyệt đối không được làm hỏng luồng chính
    }
  };

  const showExpiredSessionNotice = () => {
    if (window.__tgsPosExpiredSessionNotified) {
      return;
    }

    window.__tgsPosExpiredSessionNotified = true;

    const message =
      "Phiên đăng nhập POS đã hết hạn. Vui lòng đăng nhập lại để tiếp tục bán hàng.";

    const appData = getPosAppData();

    if (appData && typeof appData.showSessionExpiredDialog === "function") {
      appData.showSessionExpiredDialog(message);
    } else {
      window.alert(message);
    }

    window.setTimeout(() => {
      const latestAppData = getPosAppData();
      if (
        latestAppData &&
        latestAppData.showSessionExpiredModal &&
        typeof latestAppData.redirectToLogin === "function"
      ) {
        return;
      }
      window.location.href = getLoginUrl();
    }, 1500);
  };

  const extractUrl = (input) => {
    if (typeof input === "string") {
      return input;
    }

    if (input && typeof input.url === "string") {
      return input.url;
    }

    return "";
  };

  const isAdminAjaxRequest = (input) => extractUrl(input).includes("admin-ajax.php");

  const parseJsonSafely = (text) => {
    if (typeof text !== "string" || text.trim() === "") {
      return null;
    }

    try {
      return JSON.parse(text);
    } catch (error) {
      return null;
    }
  };

  const isExpiredAdminAjaxResponse = (response, text, input, init) => {
    if (!response) {
      return false;
    }

    const responseUrl = typeof response.url === "string" ? response.url : "";
    if (response.redirected && responseUrl.includes("wp-login.php")) {
      return true;
    }

    if (response.status === 401) {
      return true;
    }

    const normalizedText = typeof text === "string" ? text.trim() : "";
    const jsonPayload = parseJsonSafely(normalizedText);
    const jsonMessage = String(
      jsonPayload?.data?.message || jsonPayload?.message || "",
    ).toLowerCase();

    if (
      jsonMessage.includes("đăng nhập") ||
      jsonMessage.includes("login") ||
      jsonMessage.includes("logged in") ||
      jsonMessage.includes("session expired")
    ) {
      return true;
    }

    const action = getPosAction(input, init);
    if (
      normalizedText === "0" &&
      typeof action === "string" &&
      action.indexOf("tgs_pos_") === 0
    ) {
      return true;
    }

    const contentType = (response.headers.get("content-type") || "").toLowerCase();
    if (
      contentType.includes("text/html") &&
      (normalizedText.includes("wp-login.php") ||
        normalizedText.includes('id="loginform"') ||
        normalizedText.includes('name="log"'))
    ) {
      return true;
    }

    return false;
  };

  const checkPosSession = async (options = {}) => {
    if (window.__tgsPosExpiredSessionNotified) {
      return { active: false, reason: "expired" };
    }

    if (window.__tgsPosSessionCheckPromise) {
      return window.__tgsPosSessionCheckPromise;
    }

    const requestPromise = (async () => {
      try {
        const formData = new FormData();
        formData.append("action", "tgs_pos_check_session");

        const response = await originalFetch(
          getConfig().ajaxUrl || "/wp-admin/admin-ajax.php",
          {
            method: "POST",
            body: formData,
            credentials: "same-origin",
            cache: "no-store",
          },
        );

        const rawText = await response.text();
        const payload = parseJsonSafely(rawText);

        if (!response.ok || !payload?.success) {
          if (response.status === 401) {
            reportLogoutCause({
              nguon: "check-session",
              action: "tgs_pos_check_session",
              status: response.status,
              body: String(rawText || "").trim().slice(0, 300),
            });
            showExpiredSessionNotice();
            return { active: false, reason: "expired" };
          }

          return { active: false, reason: "unknown" };
        }

        updatePosNonces(payload.data || {});
        return { active: true, data: payload.data || {} };
      } catch (error) {
        if (!options.silent) {
          console.error("POS session check failed:", error);
        }
        return { active: false, reason: "network" };
      } finally {
        window.__tgsPosSessionCheckPromise = null;
      }
    })();

    window.__tgsPosSessionCheckPromise = requestPromise;
    return requestPromise;
  };

  const installPosSessionMonitor = () => {
    if (window.__tgsPosSessionMonitorInstalled) {
      return;
    }

    window.__tgsPosSessionMonitorInstalled = true;

    const runSilentSessionCheck = () => {
      checkPosSession({ silent: true });
    };

    window.addEventListener("focus", runSilentSessionCheck);
    document.addEventListener("visibilitychange", () => {
      if (document.visibilityState === "visible") {
        runSilentSessionCheck();
      }
    });

    window.setInterval(runSilentSessionCheck, 60000);
    window.setTimeout(runSilentSessionCheck, 5000);
  };

  window.fetch = async function posAdminAjaxSessionGuard(input, init) {
    const response = await originalFetch(input, init);

    if (!isAdminAjaxRequest(input)) {
      return response;
    }

    try {
      const responseText = await response.clone().text();
      const responseJson = parseJsonSafely(responseText);
      if (responseJson?.success && responseJson?.data) {
        updatePosNonces(responseJson.data);
      }

      if (isExpiredAdminAjaxResponse(response, responseText, input, init)) {
        reportLogoutCause({
          nguon: "fetch-guard",
          action: getPosAction(input, init) || "(khong ro)",
          status: response.status,
          // 300 ký tự đầu đủ để phân biệt: "0", trang login, hay JSON lỗi cụ thể
          body: String(responseText || "").trim().slice(0, 300),
        });
        showExpiredSessionNotice();
        throw new Error("POS session expired");
      }
    } catch (error) {
      if (error && error.message === "POS session expired") {
        throw error;
      }
    }

    return response;
  };

  window.__tgsPosAdminAjaxGuardInstalled = true;
  window.tgsPosCheckSession = checkPosSession;
  installPosSessionMonitor();
}

installPosAdminAjaxSessionGuard();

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
  const cartVerifyMethods = window.posCartVerifyMethods || {};
  const customerMethods = window.posCustomerMethods || {};
  const globalCustomerMethods = window.posGlobalCustomerMethods || {};
  const taxLookupMethods = window.posTaxLookupMethods || {};
  const promotionMethods = window.posPromotionMethods || {};
  const paymentMethods = window.posPaymentMethods || {};
  const orderMethods = window.posOrderMethods || {};
  const uiMethods = window.posUiMethods || {};
  const htSoftImportMethods = window.posHtSoftImportMethods || {};
  const exchangeReturnMethods = window.posExchangeReturnMethods || {};
  const manualPromotionMethods = window.posManualPromotionMethods || {};
  const fakeStockMethods = window.posFakeStockMethods || {};
  // Quà tặng ngoài chờ kế toán duyệt — xem pos-gift-approval.js
  const giftApprovalMethods = window.posGiftApprovalMethods || {};
  /*
   * Bộ điều hướng màn của luồng màn chạm bản 2. Chỉ có mặt khi trang đã nạp
   * pos-mobile-flow.js (giao diện đó đang bật); tắt thì đây là object rỗng và
   * không thêm một byte hành vi nào vào màn PC.
   */
  const mobileFlowMethods = window.posMobileFlowMethods || {};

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
    ...cartVerifyMethods,
    ...customerMethods,
    ...globalCustomerMethods,
    ...taxLookupMethods,
    ...promotionMethods,
    ...paymentMethods,
    ...orderMethods,
    ...uiMethods,
    ...htSoftImportMethods,
    ...exchangeReturnMethods,
    ...manualPromotionMethods,
    ...fakeStockMethods,
    ...giftApprovalMethods,
    ...mobileFlowMethods,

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
    themeColor: localStorage.getItem("tgs_pos_theme_color") || "#2B5BA8",
    cameraEnabled:
      (localStorage.getItem("tgs_pos_camera_enabled") ?? "true") === "true",
    soundEnabled: true,

    // Products
    products: [],
    selectedProductForLot: null,
    showLotSelectionModal: false,
    availableLots: [],
    selectedLots: [],
    selectedLotDetailsByBarcode: {},
    lotSearch: "",
    showProductDetailModal: false,
    productDetail: null,
    // Quantity Modal (non-tracking)
    showQuantityModal: false,
    isPreparingQuantityModal: false,
    selectedProductForQty: null,
    quantityToAdd: 1,
    // HSD Child Selection Modal
    showHsdSelectionModal: false,
    selectedHsdParent: null,
    hsdChildren: [],
    hsdChildQuantities: {},
    // Gift lot selection modal
    showGiftLotModal: false,
    selectedGiftForLotSelection: null,
    giftAvailableLots: [],
    selectedGiftLots: [],
    giftLotSearch: "",
    giftProductLots: {},
    giftOptionChoices: {}, // { [promoId]: chosenOptionIndex } for buy_x_get_y với nhiều gift_options
    // Gift HSD child selection modal
    showGiftHsdModal: false,
    selectedGiftForHsd: null,
    giftHsdChildren: [],
    giftHsdChildQuantities: {},
    giftHsdSelections: {}, // { promoId_productId: [{childId, childName, qty, hsd, price}] }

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
    productFilterMode: "all",
    allProductsLoaded: false,
    isLoadingProducts: false, // simple search tự quản lý trạng thái tải riêng
    showCategoryModal: false,
    flashedProductId: null,
    _flashTimer: null,

    // Multi-tab orders
    orderTabs: [],
    activeTabId: null,
    tabCounter: 0,
    showCloseTabModal: false,
    tabToClose: null,

    // Customer
    customerSearch: "",
    customerResults: [],
    customerHighlightedIndex: -1,
    selectedCustomer: null,
    isSearchingCustomer: false,
    showCustomerDropdown: false,
    showCustomerModal: false,
    isEditingCustomer: false,
    compactQtyEditKey: "",
    compactQtyDraft: "",
    compactCustomerEditField: "",
    compactCustomerSavingField: "",
    compactCustomerSuccessField: "",
    compactCustomerSuccessTimer: null,
    compactCustomerPendingSuccessField: "",
    compactCustomerDrafts: {
      name: "",
      address: "",
      tax_code: "",
      email: "",
    },
    newCustomer: {
      id: "",
      name: "",
      phone: "",
      address: "",
      email: "",
      tax_code: "",
      note: "",
      baby_birthdate: "",
    },
    customerPhoneError: "",
    customerModalFlashField: "",
    customerModalFlashTimer: null,
    babyBirthdateError: "",
    isValidatingPhone: false,
    isSavingCustomer: false,
    existingCustomerMatch: null,

    /*
     * Gợi ý tra khách toàn quốc dưới ô tìm khách.
     *
     * Chỉ còn ba biến: màn tra cứu đầy đủ nay là TRANG pos-customer-lookup mở
     * trong iframe, không phải modal tự dựng ở đây nữa — nên toàn bộ state của
     * modal (shop đang xem, đơn, chi tiết) đã theo nó sang trang kia.
     * Xem assets/js/pos-global-customer.js
     */
    globalCustomerHint: null, // {found, query, customers[], totals, truncated, reason}
    globalCustomerLookupQuery: "", // chuỗi đã tra, để không hỏi lại cùng một câu
    isLookingUpGlobalCustomer: false,

    // Promotions / Discounts
    appliedPromotions: [],
    availablePromotions: [],
    totalDiscount: 0,
    couponCode: "",
    couponError: "",
    isPromotionCheckQueued: false,
    isCheckingPromotions: false,
    isApplyingCoupon: false,
    showPromotionDetails: true,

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

    // Payment
    paymentMethod: "cash",
    cash: 0,
    change: 0,
    showQRModal: false,
    qrImageUrl: "",
    qrModalMode: "payment",
    qrPreviewAmount: 0,
    qrPreviewMemo: "",
    /* Nội dung chuyển khoản THẬT SỰ đã nhét vào mã QR đang hiện — dùng để
       màn hình và mã QR không bao giờ nói hai chuỗi khác nhau. */
    qrLastMemo: "",
    qrPreviewTitle: "",
    qrGatewayInfo: null,
    wooGateways: [],
    isLoadingGateways: false,
    selectedGateway: null,
    qrPollingInterval: null,
    qrOrderId: null,
    qrSaleLedgerId: null,
    qrCheckAttempts: 0,
    isVerifyingBankTransfer: false,
    // Đếm ngược hạn dùng mã QR động (5 phút). Xem pos-payment.js.
    qrExpiresAtTs: 0,
    qrServerNowTs: 0,
    qrClientBaseTs: 0,
    qrCountdownLabel: "5:00",
    qrIsExpired: false,
    qrCountdownInterval: null,
    isRegeneratingQr: false,
    prefetchedSaleCodes: Array.isArray(window.posTailwindConfig?.prefetchedSaleCodes)
      ? [...window.posTailwindConfig.prefetchedSaleCodes]
      : [],
    saleCodePrefetchPromise: null,
    // Backend trả SỐ PHIẾU KẾ TIẾP dạng "peek" (không tăng bộ đếm), nên mọi tab
    // thấy CÙNG một mã cho tới khi có tab thanh toán. Giữ pool = 1: xin nhiều
    // hơn cũng chỉ nhận lại đúng số đó. Chống trùng dồn về lúc thanh toán.
    saleCodePrefetchTarget: 1,

    // Đẩy hoá đơn vào HTsoft khi thanh toán (chặn trước màn review thuế nếu lỗi)
    htsoftPushBusy: false,
    htsoftPushError: "",
    htsoftPushOrderId: 0,
    showHtsoftPushErrorModal: false,
    htsoftLastSoPhieu: "",

    // Cash input modal
    showCashInputModal: false,
    // Hộp xác nhận đổi trả đối trừ — xem pos-exchange-return.js
    showExchangeConfirmModal: false,
    cashInputValue: "",
    // Tiền trả lại khách do nhân viên chốt (bội số 1.000)
    cashChangeValue: "",
    customerCashChange: 0,
    customerCashGiven: 0,
    showSplitPaymentModal: false,

    // Bổ sung ghi chú tổng cho đơn đã lên
    showOrderNoteEditor: false,
    orderNoteDraft: "",
    isSavingOrderNote: false,

    // Mở rộng ô ghi chú của hóa đơn đang bán
    showCartNoteModal: false,
    cartNoteDraft: "",

    // Chế độ toàn cảnh: chỉ còn ô tìm hàng + giỏ hàng
    isCartFocusMode: false,

    // Thẻ thanh toán nổi: thu gọn / mở rộng (nhớ theo máy)
    isPaymentCardMini: false,

    // Lọc bảng trong modal Khuyến mãi (chỉ lọc hiển thị, không đụng lựa chọn)
    promotionSearchKeyword: "",

    // Dải báo kết quả thao tác tick/bỏ tick, hiện NGAY trong modal khuyến mãi
    promotionSelectionNotice: null,

    // Receipt
    showReceiptModal: false,
    receiptNo: null,
    receiptDate: null,
    lastOrderCart: [],
    lastOrderCustomer: null,
    lastOrderPayment: { cash: 0, change: 0, paymentMethod: "cash", customerCashGiven: 0 },
    lastOrderPromotions: [],
    lastOrderDiscount: 0,
    lastOrderLoyaltyPoints: 0,
    lastOrderGiftProducts: [],
    isMarkingPrinted: false,
    lastOrderInfo: {},
    isPrintPending: false,
    isReceiptLoading: false,
    receiptTaxSubmissionCompleted: false,
    // Đơn đang GỬI THUẾ NGẦM (sale_ledger_id => true) — nút thuế ở màn bill hiện "Đang xử lý".
    taxBgPending: {},
    receiptPrintStarted: false,
    autoOpenedViettelReviewSaleLedgerId: 0,
    // Mã phiếu hoàn của đơn đối trừ đã hiện hoá đơn điều chỉnh rồi — chặn mở
    // lại lần hai khi luồng QR gọi openPaidReceiptWithViettelReview() nhiều lần.
    shownExchangeAdjustmentForReturnCode: '',

    // [TGS-VIETTEL-INVOICE::POS-INTEGRATION] START
    // Nhóm state riêng cho phần tích hợp POS <-> tgs-viettel-invoice.
    viettelCQT: {
      showModal: false,
      isViewOnly: false,
      isSending: false,
      isLoadingLogs: false,
      saleLedgerId: 0,
      hasUnder24: false,
      under24Skus: [],
      forceUnder24: false,
      statusMessage: "",
      latestInvoice: null,
      logs: [],
      showDevLogs: false,
      cqtSentSuccess: false,
      isCheckingStatus: false,
      statusSaleLedgerId: 0,
    },
    viettelItemReview: {
      showModal: false,
      isLoading: false,
      isSaving: false,
      saleLedgerId: 0,
      hasUnder24Main: false,
      under24MainSkus: [],
      giftItems: [],
      mainItems: [],
      allItems: [],
      activeTab: 'gift',
      statZSkuCount: 0,
      statDangerFlaggedCount: 0,
      statZMainCount: 0,
      message: '',
      confirmStep: false,
      excludedItemIds: [],
      customerForm: {
        tax_code: '',
        customer_name: '',
        company_name: '',
        address: '',
        phone: '',
        email: '',
      },
      showCustomerForm: true,
      // Bill chính không còn dòng nào — đơn xử lý nội bộ hoàn toàn
      nothingToSend: false,
    },

    /*
     * Modal hỏi lại trước khi chuyển một dòng qua bill khác.
     *
     * Để NGOÀI viettelItemReview vì cục đó bị thay nguyên mỗi lần mở đơn khác;
     * và giao diện đọc viettelMoveConfirm.show ngay từ lúc dựng trang nên phải
     * có sẵn ở đây, không đợi tới lúc mở màn review.
     * Logic ở assets/js/pos-payment.js.
     */
    viettelMoveConfirm: { show: false, item: null, direction: '', isSaving: false, error: '' },

    /*
     * Kết quả tra mã số thuế. Để NGOÀI viettelItemReview vì cục đó bị thay
     * nguyên khi mở đơn khác — trạng thái tra cứu nằm trong đó thì mất theo.
     * Logic ở assets/js/pos-tax-lookup.js
     */
    taxLookup: (window.posTaxLookupMethods
      ? window.posTaxLookupMethods.emptyTaxLookup()
      : { loading: false, queried: '', found: false, error: '', warning: '', fromCache: false, info: null }),
    // [TGS-VIETTEL-INVOICE::POS-INTEGRATION] END

    // ===== HTSOFT IMPORT STATE =====
    htSoftImportMode: false,          // toggle chế độ nâng cao / kết nối HTSoft
    showHtSoftImportModal: false,     // hiện modal import ảnh HTSoft
    htSoftScanMode: 'htsoft',         // 'htsoft' = ảnh bảng HTSoft | 'invoice' = ảnh phiếu bán hàng in
    htSoftImportItems: [],            // danh sách item AI trả về (raw)
    htSoftMapResult: [],              // kết quả map SKU
    htSoftImportCustomer: null,       // thông tin khách hàng từ ảnh
    htSoftImportTotal: 0,             // tổng tiền HTSoft (sau thuế)
    htSoftImportSource: 'image',      // image | excel
    htSoftIsProcessing: false,        // đang gọi AI / đang map SKU
    htSoftImportError: '',            // thông báo lỗi
    htSoftDiffWarning: '',            // cảnh báo chênh lệch giá
    htSoftSendHighQualityImage: false,// gửi ảnh chất lượng cao khi AI phân tích
    htSoftRawFile: null,              // File object ảnh đang import
    htSoftRawFiles: [],               // Danh sách file ảnh đang import (đa ảnh)
    htSoftImagePreview: null,         // data URL preview ảnh
    htSoftImagePreviews: [],          // Danh sách preview URL (đa ảnh)
    htSoftShowCaptureConfirm: false,  // modal xác nhận ảnh camera (tiếp tục/chụp lại)
    htSoftMappingDone: false,         // đã map SKU xong, sẵn sàng fill
    htSoftInvoiceImages: [],          // [{url, name}] — ảnh bill đã upload (cho log)
    htSoftInvoiceNo: '',              // mã hóa đơn HTSoft (nếu AI đọc được)
    htSoftInvoiceDateTime: '',        // ngày giờ bill HTSoft (nếu có)
    htSoftImageUploading: 0,          // số upload đang chạy (cho spinner)
    htSoftExcelSalesFile: null,       // File excel bán hàng
    htSoftExcelCustomerFile: null,    // File excel khách hàng
    htSoftExcelSalesFileName: '',
    htSoftExcelCustomerFileName: '',
    htSoftExcelHeaders: { sales: [], customer: [] },
    htSoftExcelBatchResult: [],       // danh sách bill đã parse từ excel
    htSoftExcelBatchSummary: null,    // thống kê parse batch excel
    htSoftExcelSelectedBillKey: '',   // bill đang xem trong batch excel
    htSoftExcelProcessedBillKeys: [], // bill đã fill/tab hóa đơn tạo xong
    htSoftExcelBillMapCache: {},      // cache map theo bill key
    htSoftExcelBillTabMap: {},        // map bill key -> tab id
    // [END HTSOFT IMPORT STATE]

    // UI / Modals
    showThemeModal: false,
    showCompactPromotionModal: false,
    showCompactPageModal: false,
    compactPageModalTitle: "",
    compactPageModalUrl: "",
    isCompactPageModalLoading: false,
    selectedOrderHistoryId: 0,
    selectedOrderHistoryCode: "",
    isLoadingOrderHistoryDetail: false,
    isLoadingOrders: false,
    /*
     * NGUỒN BÁN — thay ô "Hình thức giao hàng" cũ.
     *
     * Danh sách do server đổ xuống (TGS_POS_Sale_Source::options()) chứ không
     * khai cứng ở đây: server còn dùng chính danh sách đó để chặn giá trị lạ
     * trước khi ghi sổ. Khai hai bản thì thêm nguồn mới ở giao diện xong server
     * lại từ chối, mà chẳng ai hiểu vì sao.
     *
     * Dự phòng chỉ để select không rỗng nếu config chưa kịp nạp.
     */
    compactSaleSourceOptions:
      window.posTailwindConfig?.saleSourceOptions?.length
        ? window.posTailwindConfig.saleSourceOptions
        : ["Gần shop"],
    /*
     * LÝ DO XUẤT — như Nguồn bán ở trên, nhưng mỗi lựa chọn là {code, label}
     * (xem TGS_POS_Export_Reason). Danh sách vẫn đổ từ server, lý do y hệt.
     */
    compactExportReasonOptions:
      window.posTailwindConfig?.exportReasonOptions?.length
        ? window.posTailwindConfig.exportReasonOptions
        : [{ code: "XBA", label: "Xuất bán tại Cửa hàng" }],
    /*
     * Ô chọn Lý do xuất KHÔNG dùng <select> thường: lúc đóng chỉ cần hiện
     * MÃ cho gọn, nhưng lúc mở danh sách phải hiện đủ cả mã lẫn tên (giống
     * phần mềm cũ) — một <select> native không tách được hai cách hiện thị
     * đó (option hiện gì thì cả lúc đóng lẫn lúc mở đều hiện y vậy). Nên
     * dựng nút + danh sách riêng, cờ này chỉ điều khiển đóng/mở danh sách.
     */
    showExportReasonMenu: false,
    // Chỉ số dòng đang tô sáng trong danh sách Lý do xuất — dùng cho mũi tên
    // lên/xuống + Enter (xem handleExportReasonKeydown).
    exportReasonHighlight: 0,
    showConfirmModal: false,
    confirmModalTitle: "",
    confirmModalMessage: "",
    confirmModalCallback: null,
    confirmModalCancelCallback: null,
    confirmModalNoButtons: false,
    showSessionExpiredModal: false,
    /*
     * Bản dự phòng chỉ cần ĐÚNG hình dạng tối thiểu.
     *
     * Trước đây ở đây chép lại nguyên bộ trường của createExchangeReturnState().
     * Chép state ra hai nơi là chắc chắn có ngày lệch: bản kia đã dọn còn mỗi
     * `pending`, bản này vẫn giữ `saleItems`, `orderPickerOpen`… của modal đã gỡ.
     */
    exchangeReturn: (typeof exchangeReturnMethods.createExchangeReturnState === "function")
      ? exchangeReturnMethods.createExchangeReturnState()
      : { pending: null },
    sessionExpiredTitle: "Phiên đăng nhập đã hết hạn",
    sessionExpiredMessage:
      "Phiên đăng nhập POS đã hết hạn. Vui lòng đăng nhập lại để tiếp tục bán hàng.",

    // ===== INIT =====

    init() {
      this.loadProducts();

      // Load tất cả sản phẩm vào bộ nhớ (simple search) — cơ chế DUY NHẤT.
      this.isLoadingProducts = false;
      if (window.posProductSimpleSearch) {
        window.posProductSimpleSearch.loadAllProducts().catch(err => {
          console.error('[POS Init] Failed to load products for simple search:', err);
        });
      }

      this.addNewTab();
      this.ensureSaleCodePool();
      this.checkMobile();
      this.initBarcodeCaptureModal();
      this.applyThemeColor();
      this.applySoundSetting();
      this.loadCategories();
      this.loadCategoryProducts(0);
      this.loadPaymentGateways();

      if (typeof this.restoreCartFromStorage === "function") {
        const restored = this.restoreCartFromStorage();
        /*
         * Giỏ khôi phục từ localStorage mang theo cả bảng khuyến mãi CŨ (tồn,
         * giá, danh sách chương trình của phiên trước). Không hỏi lại thì F5
         * cũng vô ích — đúng lỗi shop báo: nhập thêm quà rồi mà tải lại trang
         * vẫn thấy hết tồn.
         */
        if (restored && typeof this.checkPromotions === "function") {
          this.checkPromotions();
        }
      }
      if (typeof this.ensureCompactTabMetaAcrossTabs === "function") {
        this.ensureCompactTabMetaAcrossTabs();
      }
      if (typeof this.ensureCustomerState === "function") {
        this.ensureCustomerState();
      }
      if (typeof this.initCartPersistence === "function") {
        this.initCartPersistence();
      }
      if (typeof this.initKeyboardShortcuts === "function") {
        this.initKeyboardShortcuts();
      }
      if (typeof this.initClipboardSupport === "function") {
        this.initClipboardSupport();
      }
      if (typeof this.initGlobalScannerListener === "function") {
        this.initGlobalScannerListener();
      }
      if (typeof this.initHtSoftPasteListener === "function") {
        this.initHtSoftPasteListener();
      }
      if (typeof this.startStockPolling === "function") {
        this.startStockPolling();
      }
      // QR chuyển khoản gắn theo tab: dò tiếp các tab đang chờ sau khi tải lại trang
      if (typeof this.qrTabInit === "function") {
        this.qrTabInit();
      }
      if (typeof this.initCompactExcelColumns === "function") {
        this.initCompactExcelColumns();
      }

      document.addEventListener("click", (e) => {
        if (!e.target.closest(".customer-search-container")) {
          this.showCustomerDropdown = false;
        }

        if (
          !e.target.closest(".pos-compact-field--search") &&
          !(
            typeof this.shouldIgnoreCompactSearchOutsideClose === "function" &&
            this.shouldIgnoreCompactSearchOutsideClose()
          ) &&
          typeof this.closeCompactSearchModal === "function"
        ) {
          this.closeCompactSearchModal();
        }
      });
      window.addEventListener("resize", () => this.checkMobile());
      this.preventMobileRefresh();
    },

    openCompactPageModal(title, url) {
      const normalizedUrl = String(url || "").trim();
      if (!normalizedUrl || normalizedUrl === "#") {
        return;
      }

      this.compactPageModalTitle = String(title || "").trim() || "Tiện ích";
      this.compactPageModalUrl = normalizedUrl;
      this.isCompactPageModalLoading = true;
      this.showCompactPageModal = true;
    },

    closeCompactPageModal() {
      this.showCompactPageModal = false;
      this.isCompactPageModalLoading = false;
      this.compactPageModalTitle = "";
      this.compactPageModalUrl = "";
    },

    handleCompactPageModalLoaded() {
      this.isCompactPageModalLoading = false;
    },

    // ===== TAB MANAGEMENT =====

    addNewTab() {
      const currentTab = this.orderTabs.find(
        (tab) => tab.id === this.activeTabId,
      );
      if (currentTab) {
        this.syncCustomerSearchToTab(currentTab);
      }
      if (currentTab && typeof this.syncPromotionStateToTab === "function") {
        this.syncPromotionStateToTab(currentTab);
      }
      if (currentTab && typeof this.syncHtSoftImagesToTab === "function") {
        this.syncHtSoftImagesToTab(currentTab);
      }

      this.tabCounter++;
      const createdAt = new Date().toISOString();
      const initialSaleCode = this.consumePrefetchedSaleCode();
      const newTab = {
        id: this.tabCounter,
        createdAt,
        cart: [],
        title: '',
        customer: this.createGuestCustomer(),
        customerSearchDraft: '',
        meta: this.createInvoiceMeta(this.tabCounter, createdAt, initialSaleCode),
        promotionState:
          typeof this.createPromotionState === "function"
            ? this.createPromotionState()
            : null,
        htSoftImages: [],
        htSoftInvoiceNo: '',
        htSoftInvoiceDateTime: '',
        htSoftPaymentHint: '',
        htSoftImportSource: 'image',
        htSoftMapResult: [],
      };
      this.orderTabs.push(newTab);
      this.activeTabId = newTab.id;
      this.selectedCustomer = newTab.customer;
      this.paymentMethod =
        newTab.meta?.paymentMethod || this.getDefaultCompactPaymentMethod();
      if (typeof this.restoreSplitPaymentStateFromTab === "function") {
        this.restoreSplitPaymentStateFromTab(newTab);
      }
      // LUÔN đồng bộ realtime từ backend (HTsoft MAX+1 hiện tại), kể cả khi có mã tạm ban
      // đầu — mã tạm chỉ hiện chớp nhoáng rồi thay bằng số mới nhất từ HTsoft.
      this.syncTabInvoiceCodeFromBackend(newTab, { force: true });
      this.restoreCustomerSearchFromTab(newTab);
      if (typeof this.restorePromotionStateFromTab === "function") {
        this.restorePromotionStateFromTab(newTab);
      }
      if (typeof this.restoreHtSoftImagesFromTab === "function") {
        this.restoreHtSoftImagesFromTab(newTab);
      }
      if (this.isMobile && this.mobileCartExpanded) {
        this.collapseMobileCart();
      }
      if (typeof this.queueCartStateSave === "function") {
        this.queueCartStateSave();
      }
    },

    switchTab(tabId) {
      const currentTab = this.orderTabs.find(
        (tab) => tab.id === this.activeTabId,
      );
      if (currentTab) {
        this.syncCustomerSearchToTab(currentTab);
      }
      if (currentTab && typeof this.syncPromotionStateToTab === "function") {
        this.syncPromotionStateToTab(currentTab);
      }
      if (currentTab && typeof this.syncHtSoftImagesToTab === "function") {
        this.syncHtSoftImagesToTab(currentTab);
      }

      this.activeTabId = tabId;
      const tab = this.getCurrentTab();
      this.ensureCompactMetaForTab(tab);
      const normalizedCustomer = this.normalizeCustomer(tab.customer);
      tab.customer = normalizedCustomer;
      this.selectedCustomer = normalizedCustomer;
      this.paymentMethod =
        tab.meta?.paymentMethod || this.getDefaultCompactPaymentMethod();
      if (typeof this.restoreSplitPaymentStateFromTab === "function") {
        this.restoreSplitPaymentStateFromTab(tab);
      }
      this.restoreCustomerSearchFromTab(tab);
      if (typeof this.restorePromotionStateFromTab === "function") {
        this.restorePromotionStateFromTab(tab);
      }
      if (typeof this.restoreHtSoftImagesFromTab === "function") {
        this.restoreHtSoftImagesFromTab(tab);
      }
      // Chuyển sang tab đang TRỐNG (chưa có hàng) -> cập nhật realtime số phiếu = MAX+1 mới
      // nhất từ HTsoft (đơn khác vừa đẩy làm số đổi). Tab đã có hàng thì GIỮ số đang dựng.
      if (!Array.isArray(tab.cart) || tab.cart.length === 0) {
        this.syncTabInvoiceCodeFromBackend(tab, { force: true });
      }
      if (typeof this.queueCartStateSave === "function") {
        this.queueCartStateSave();
      }
      // Tab này đã nhận chuyển khoản ở nền → hoàn tất in bill ngay (pos-qr-tab.js)
      if (typeof this.qrTabOnSwitch === "function") {
        this.qrTabOnSwitch(tab);
      }
    },

    requestCloseTab(tabId) {
      this.tabToClose = tabId;
      this.showCloseTabModal = true;
    },

    confirmCloseTab() {
      // Tab đang chờ khách chuyển khoản QR thì không đóng (pos-qr-tab.js)
      if (typeof this.qrTabBlockClose === "function" && this.qrTabBlockClose(this.tabToClose)) {
        this.showCloseTabModal = false;
        this.tabToClose = null;
        return;
      }
      const currentTab = this.orderTabs.find(
        (tab) => tab.id === this.activeTabId,
      );
      if (currentTab) {
        this.syncCustomerSearchToTab(currentTab);
      }
      if (currentTab && typeof this.syncPromotionStateToTab === "function") {
        this.syncPromotionStateToTab(currentTab);
      }
      if (currentTab && typeof this.syncHtSoftImagesToTab === "function") {
        this.syncHtSoftImagesToTab(currentTab);
      }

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

        const activeTab = this.getCurrentTab();
        this.ensureCompactMetaForTab(activeTab);
        const normalizedCustomer = this.normalizeCustomer(activeTab.customer);
        activeTab.customer = normalizedCustomer;
        this.selectedCustomer = normalizedCustomer;
        this.paymentMethod =
          activeTab.meta?.paymentMethod || this.getDefaultCompactPaymentMethod();
        if (typeof this.restoreSplitPaymentStateFromTab === "function") {
          this.restoreSplitPaymentStateFromTab(activeTab);
        }
        this.restoreCustomerSearchFromTab(activeTab);
        if (typeof this.restorePromotionStateFromTab === "function") {
          this.restorePromotionStateFromTab(activeTab);
        }
        if (typeof this.restoreHtSoftImagesFromTab === "function") {
          this.restoreHtSoftImagesFromTab(activeTab);
        }
        if (typeof this.queueCartStateSave === "function") {
          this.queueCartStateSave();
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
        this.orderTabs[0] || { cart: [], customer: this.createGuestCustomer(), customerSearchDraft: '', meta: this.createInvoiceMeta(1) }
      );
    },

    syncCustomerSearchToTab(tab) {
      if (!tab) return;
      tab.customerSearchDraft = String(this.customerSearch || '');
    },

    restoreCustomerSearchFromTab(tab) {
      if (!tab) return;
      this.customerSearch = String(tab.customerSearchDraft || '');
      this.showCustomerDropdown = false;
    },

    setTabTitle(tabId, title = '') {
      const tab = this.orderTabs.find((item) => item.id === tabId);
      if (!tab) return;
      tab.title = title || '';
      if (typeof this.queueCartStateSave === "function") {
        this.queueCartStateSave();
      }
    },

    getTabDisplayLabel(tab, index) {
      if (tab?.title) return tab.title;
      return 'Hóa đơn ' + (index + 1);
    },

    // Mặc định hình thức TT khi mở hóa đơn mới: luôn là Tiền mặt.
    // Muốn chuyển khoản/quét mã thì thu ngân tự chọn trong ô "Hình thức TT".
    getDefaultCompactPaymentMethod() {
      return "cash";
    },

    generateCheckoutToken() {
      const randomPart =
        window.crypto && typeof window.crypto.getRandomValues === "function"
          ? Array.from(window.crypto.getRandomValues(new Uint32Array(2)))
              .map((value) => value.toString(36))
              .join("")
          : Math.random().toString(36).slice(2);
      return `pos_${Date.now().toString(36)}_${randomPart}`.toUpperCase();
    },

    createInvoiceMeta(tabId = 0, createdAt = null, invoiceCode = "") {
      const baseDate = createdAt ? new Date(createdAt) : new Date();
      const validDate = Number.isNaN(baseDate.getTime()) ? new Date() : baseDate;
      const normalizedInvoiceCode = String(invoiceCode || "").trim();

      return {
        invoiceCode: normalizedInvoiceCode,
        exportDate: validDate.toISOString(),
        workShift: validDate.getHours() < 12 ? "Sáng" : "Chiều",
        paymentMethod: this.getDefaultCompactPaymentMethod(),
        isSplitPayment: false,
        splitPayments: [],
        saleSource: window.posTailwindConfig?.saleSourceDefault || "Gần shop",
        exportReason: window.posTailwindConfig?.exportReasonDefault || "XBA",
        invoiceCodeSource: normalizedInvoiceCode ? "backend" : "loading",
        checkoutToken: this.generateCheckoutToken(),
      };
    },

    async requestBackendSaleCode() {
      // LUÔN hỏi backend để lấy mã REALTIME (HTsoft là gốc: số phiếu = MAX+1 hiện tại từ
      // HTsoft). KHÔNG dùng pool prefetch nữa vì pool giữ mã CŨ -> mỗi tab hiển thị lệch,
      // vài lần bấm mới ra số mới nhất. Số phiếu THẬT vẫn do HTsoft cấp lúc đẩy — đây chỉ
      // là số hiển thị, nhưng phải đúng realtime.
      const formData = new FormData();
      formData.append("action", "tgs_pos_get_next_sale_code");
      formData.append(
        "nonce",
        window.posTailwindConfig?.nonce || window.posTailwindConfig?.tgsNonce || "",
      );

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        {
          method: "POST",
          body: formData,
        },
      );
      const result = await response.json();
      if (!result?.success) {
        throw new Error(result?.data?.message || "Không thể cấp mã hóa đơn");
      }

      return String(result.data?.sale_code || "").trim().toUpperCase();
    },

    consumePrefetchedSaleCode() {
      const prefetchedCode =
        Array.isArray(this.prefetchedSaleCodes) && this.prefetchedSaleCodes.length > 0
          ? String(this.prefetchedSaleCodes[0] || "").trim().toUpperCase()
          : "";

      /*
       * Đây là cache của MỘT mã preview, không phải hàng đợi mã đã đặt trước:
       * sp_GetMaxCode2 chỉ đọc MAX+1 nên nhiều tab có thể cùng thấy một mã.
       * Không shift() và không gọi HTsoft để "bù pool" tại đây; mã preview mới
       * chỉ được thay khi HTsoft vừa tạo phiếu thành công và trả next_sale_code.
       */
      return prefetchedCode;
    },

    ingestPrefetchedSaleCodes(payload = null) {
      /*
       * Server đã gọi HTsoft sau khi chốt phiếu và trả số KẾ TIẾP. Phải thay
       * cache cũ bằng đúng số này; append sẽ khiến tab bán tiếp theo lấy mã cũ
       * trước, tạo cảm giác màn hình chậm một nhịp.
       *
       * Giữ fallback prefetched_sale_codes cho response/bản server cũ, nhưng
       * cache luôn chỉ có một giá trị mới nhất.
       */
      const nextCode = String(
        payload?.next_sale_code ||
          (Array.isArray(payload?.prefetched_sale_codes)
            ? payload.prefetched_sale_codes[0]
            : "") ||
          "",
      )
        .trim()
        .toUpperCase();

      if (nextCode) {
        this.prefetchedSaleCodes = [nextCode];
      }
    },

    async ensureSaleCodePool(minCount = null) {
      const targetCount = Math.max(
        1,
        Number(minCount || this.saleCodePrefetchTarget || 1),
      );

      if (
        Array.isArray(this.prefetchedSaleCodes) &&
        this.prefetchedSaleCodes.length >= targetCount
      ) {
        return this.prefetchedSaleCodes;
      }

      if (this.saleCodePrefetchPromise) {
        return this.saleCodePrefetchPromise;
      }

      this.saleCodePrefetchPromise = (async () => {
        const codes = Array.isArray(this.prefetchedSaleCodes)
          ? [...this.prefetchedSaleCodes]
          : [];

        // Backend có thể trả cùng một mã "peek" nhiều lần → dedup bên dưới sẽ
        // không đẩy vào pool. Chặn vòng lặp vô hạn: tối đa targetCount*3 lượt.
        let guard = Math.max(3, targetCount * 3);
        while (codes.length < targetCount && guard-- > 0) {
          const formData = new FormData();
          formData.append("action", "tgs_pos_get_next_sale_code");
          formData.append(
            "nonce",
            window.posTailwindConfig?.nonce || window.posTailwindConfig?.tgsNonce || "",
          );

          const response = await fetch(
            window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
            {
              method: "POST",
              body: formData,
            },
          );
          const result = await response.json();
          if (!result?.success) {
            throw new Error(result?.data?.message || "Không thể prefetch mã hóa đơn");
          }

          const saleCode = String(result.data?.sale_code || "").trim().toUpperCase();
          if (!saleCode) {
            throw new Error("Mã hóa đơn prefetch rỗng");
          }
          if (!codes.includes(saleCode)) {
            codes.push(saleCode);
          }
        }

        this.prefetchedSaleCodes = codes;
        return codes;
      })();

      try {
        return await this.saleCodePrefetchPromise;
      } catch (error) {
        console.error("Failed to prefetch sale codes", error);
        return this.prefetchedSaleCodes || [];
      } finally {
        this.saleCodePrefetchPromise = null;
      }
    },

    async syncTabInvoiceCodeFromBackend(tab, options = {}) {
      if (!tab) return "";

      const force = options.force === true;
      const currentCode = String(tab.meta?.invoiceCode || "").trim();
      const currentSource = String(tab.meta?.invoiceCodeSource || "").trim();
      if (!force && currentCode && currentSource === "backend") {
        return currentCode;
      }
      if (tab._invoiceCodePromise) {
        return tab._invoiceCodePromise;
      }

      tab._invoiceCodePromise = (async () => {
        try {
          const saleCode = await this.requestBackendSaleCode();
          const nextMeta =
            tab.meta && typeof tab.meta === "object"
              ? tab.meta
              : this.createInvoiceMeta(tab.id, tab.createdAt);

          tab.meta = {
            ...nextMeta,
            invoiceCode: saleCode,
            invoiceCodeSource: "backend",
          };

          if (typeof this.queueCartStateSave === "function") {
            this.queueCartStateSave();
          }

          return saleCode;
        } catch (error) {
          console.error("Failed to sync backend sale code", error);
          if (force) {
            this.showToast?.("error", "Không thể cấp mã hóa đơn mới");
          }
          return "";
        } finally {
          delete tab._invoiceCodePromise;
        }
      })();

      return tab._invoiceCodePromise;
    },

    ensureCompactMetaForTab(tab) {
      if (!tab) return this.createInvoiceMeta(1);

      if (!tab.createdAt) {
        tab.createdAt = new Date().toISOString();
      }

      const fallbackMeta = this.createInvoiceMeta(tab.id, tab.createdAt);
      const currentMeta = tab.meta && typeof tab.meta === "object" ? tab.meta : null;
      if (!currentMeta) {
        tab.meta = { ...fallbackMeta };
      } else {
        if (!String(currentMeta.invoiceCode || "").trim()) {
          currentMeta.invoiceCode = fallbackMeta.invoiceCode;
        }
        if (!String(currentMeta.exportDate || "").trim()) {
          currentMeta.exportDate = fallbackMeta.exportDate;
        }
        if (!String(currentMeta.workShift || "").trim()) {
          currentMeta.workShift = fallbackMeta.workShift;
        }
        if (!String(currentMeta.paymentMethod || "").trim()) {
          currentMeta.paymentMethod = fallbackMeta.paymentMethod;
        }
        if (typeof currentMeta.isSplitPayment === "undefined") {
          currentMeta.isSplitPayment = fallbackMeta.isSplitPayment;
        }
        if (!Array.isArray(currentMeta.splitPayments)) {
          currentMeta.splitPayments = [...fallbackMeta.splitPayments];
        }
        if (!String(currentMeta.saleSource || "").trim()) {
          currentMeta.saleSource = fallbackMeta.saleSource;
        }
        if (!String(currentMeta.exportReason || "").trim()) {
          currentMeta.exportReason = fallbackMeta.exportReason;
        }
        if (!String(currentMeta.invoiceCodeSource || "").trim()) {
          currentMeta.invoiceCodeSource = fallbackMeta.invoiceCodeSource;
        }
        if (!String(currentMeta.checkoutToken || "").trim()) {
          currentMeta.checkoutToken = fallbackMeta.checkoutToken;
        }
      }

      return tab.meta;
    },

    ensureCompactTabMetaAcrossTabs() {
      this.orderTabs = (this.orderTabs || []).map((tab, index) => {
        const normalizedTab = {
          ...tab,
          id: tab?.id || index + 1,
          createdAt: tab?.createdAt || new Date().toISOString(),
        };
        this.ensureCompactMetaForTab(normalizedTab);
        return normalizedTab;
      });

      const activeTab = this.getCurrentTab();
      this.ensureCompactMetaForTab(activeTab);
      this.paymentMethod =
        activeTab.meta?.paymentMethod ||
        this.paymentMethod ||
        this.getDefaultCompactPaymentMethod();
      if (typeof this.restoreSplitPaymentStateFromTab === "function") {
        this.restoreSplitPaymentStateFromTab(activeTab);
      }
      this.orderTabs.forEach((tab) => {
        this.syncTabInvoiceCodeFromBackend(tab);
      });
    },

    getCurrentInvoiceMeta() {
      const currentTab = this.getCurrentTab();
      return this.ensureCompactMetaForTab(currentTab);
    },

    getCurrentInvoiceCodeDisplay() {
      const meta = this.getCurrentInvoiceMeta();
      const invoiceCode = String(meta?.invoiceCode || "").trim();
      if (invoiceCode) return invoiceCode;
      return "Đang cấp mã...";
    },

    resetCurrentTabInvoiceMeta() {
      const currentTab = this.getCurrentTab();
      if (!currentTab) return this.createInvoiceMeta(1);

      const nextCreatedAt = new Date().toISOString();
      const nextSaleCode = this.consumePrefetchedSaleCode();
      const nextMeta = this.createInvoiceMeta(currentTab.id, nextCreatedAt, nextSaleCode);

      currentTab.createdAt = nextCreatedAt;
      currentTab.meta = {
        ...nextMeta,
      };
      this.paymentMethod =
        currentTab.meta.paymentMethod || this.getDefaultCompactPaymentMethod();
      if (typeof this.restoreSplitPaymentStateFromTab === "function") {
        this.restoreSplitPaymentStateFromTab(currentTab);
      }

      // Xóa luôn cổng thanh toán đã chọn của đơn vừa xong. Không xóa thì nó
      // còn nguyên sang đơn sau, và mọi chỗ đọc selectedGateway sẽ tưởng đơn
      // mới vẫn đang quét mã.
      if (!String(this.paymentMethod || "").startsWith("ttck_up_")) {
        this.selectedGateway = null;
      }

      if (typeof this.queueCartStateSave === "function") {
        this.queueCartStateSave();
      }

      if (!nextSaleCode) {
        this.syncTabInvoiceCodeFromBackend(currentTab, { force: true });
      }

      return currentTab.meta;
    },

    updateCurrentInvoiceMeta(field, value) {
      const meta = this.getCurrentInvoiceMeta();
      meta[field] = value;

      if (field === "paymentMethod") {
        this.paymentMethod = value || this.getDefaultCompactPaymentMethod();
      }

      if (typeof this.queueCartStateSave === "function") {
        this.queueCartStateSave();
      }
    },

    /*
     * Ô LÝ DO XUẤT — nút + danh sách riêng (không phải <select>) nên bàn
     * phím (mũi tên lên/xuống, Enter) không tự có như <select> native, phải
     * tự dựng: exportReasonHighlight là chỉ số dòng đang tô sáng.
     */
    openExportReasonMenu() {
      const list = this.compactExportReasonOptions || [];
      const current = this.getCurrentInvoiceMeta().exportReason;
      const idx = list.findIndex((option) => option.code === current);
      this.exportReasonHighlight = idx >= 0 ? idx : 0;
      this.showExportReasonMenu = true;
    },

    toggleExportReasonMenu() {
      if (this.showExportReasonMenu) {
        this.showExportReasonMenu = false;
        return;
      }
      this.openExportReasonMenu();
    },

    moveExportReasonHighlight(delta) {
      const list = this.compactExportReasonOptions || [];
      if (!list.length) return;
      if (!this.showExportReasonMenu) {
        this.openExportReasonMenu();
        return;
      }
      const current = Number.isInteger(this.exportReasonHighlight) ? this.exportReasonHighlight : 0;
      this.exportReasonHighlight = (current + delta + list.length) % list.length;
    },

    confirmExportReasonHighlight() {
      const list = this.compactExportReasonOptions || [];
      if (!this.showExportReasonMenu) {
        this.openExportReasonMenu();
        return;
      }
      const option = list[this.exportReasonHighlight];
      if (option) {
        this.updateCurrentInvoiceMeta("exportReason", option.code);
      }
      this.showExportReasonMenu = false;
    },

    handleExportReasonKeydown(event) {
      if (event.key === "ArrowDown") {
        event.preventDefault();
        this.moveExportReasonHighlight(1);
      } else if (event.key === "ArrowUp") {
        event.preventDefault();
        this.moveExportReasonHighlight(-1);
      } else if (event.key === "Enter") {
        event.preventDefault();
        this.confirmExportReasonHighlight();
      } else if (event.key === "Escape") {
        this.showExportReasonMenu = false;
      }
    },

    selectExportReason(code) {
      this.updateCurrentInvoiceMeta("exportReason", code);
      this.showExportReasonMenu = false;
    },

    getCompactInvoiceDateLabel() {
      const meta = this.getCurrentInvoiceMeta();
      const raw = String(meta?.exportDate || "").trim();
      if (!raw) return "";

      const date = new Date(raw);
      if (Number.isNaN(date.getTime())) return raw;

      const dd = String(date.getDate()).padStart(2, "0");
      const mm = String(date.getMonth() + 1).padStart(2, "0");
      const yyyy = date.getFullYear();
      const hh = String(date.getHours()).padStart(2, "0");
      const ii = String(date.getMinutes()).padStart(2, "0");
      return `${dd}/${mm}/${yyyy} ${hh}:${ii}`;
    },

    getCompactPaymentOptions() {
      // POS rút gọn: Tiền mặt, QR VTB CT (= cổng QR động), Đa HTTT.
      // Bỏ "Thẻ" + tên cổng thô. "quét mã đi" = QR VTB CT (giữ giá trị cổng để QR động chạy).
      const gateways = Array.isArray(this.wooGateways) ? this.wooGateways : [];
      const qrGateway = gateways.find(
        (g) =>
          g?.id &&
          (String(g.id).startsWith("ttck_up_") ||
            String(g.title || g.method_title || "").toLowerCase().includes("quét mã")),
      );

      const options = [{ value: "cash", label: "Tiền mặt" }];
      if (qrGateway) {
        options.push({ value: qrGateway.id, label: "QR VTB CT" });
      }
      options.push({ value: "split", label: "Đa HTTT" });

      return options.filter(
        (option, index, list) =>
          list.findIndex((item) => item.value === option.value) === index,
      );
    },
  };
}

window.initPosApp = initPosApp;
