/**
 * POS Cart Persistence Module
 * Lưu/khôi phục giỏ hàng từ localStorage để không mất dữ liệu khi reload
 */
window.posPersistenceMethods = {
  _STORAGE_KEY: "tgs_pos_cart_state",

  /**
   * Lưu state giỏ hàng vào localStorage (debounced)
   * Dùng window property thay vì this để tránh trigger Alpine reactivity
   */
  saveCartToStorage() {
    clearTimeout(window.__tgs_save_debounce);
    window.__tgs_save_debounce = setTimeout(() => {
      this._doSaveCart();
    }, 300);
  },

  queueCartStateSave() {
    this.saveCartToStorage();
  },

  _doSaveCart() {
    try {
      const currentPromotionState =
        typeof this.getCurrentPromotionStateSnapshot === "function"
          ? this.getCurrentPromotionStateSnapshot()
          : null;

      const state = {
        orderTabs: this.orderTabs.map((tab) => ({
          id: tab.id,
          createdAt: tab.createdAt || null,
          title: tab.title || "",
          cart: tab.cart,
          customer: tab.customer,
          customerSearchDraft: tab.customerSearchDraft || "",
          meta: tab.meta || null,
          exchangeReturnDraft: tab.exchangeReturnDraft || null,
          promotionState:
            tab.id === this.activeTabId && currentPromotionState
              ? currentPromotionState
              : typeof this.clonePromotionState === "function"
              ? this.clonePromotionState(tab.promotionState)
              : tab.promotionState || null,
        })),
        activeTabId: this.activeTabId,
        tabCounter: this.tabCounter,
        selectedCustomer: this.selectedCustomer,
        customerSearch: this.customerSearch,
        savedAt: Date.now(),
      };
      localStorage.setItem(this._STORAGE_KEY, JSON.stringify(state));
    } catch (e) {
      // localStorage full hoặc lỗi - bỏ qua
    }
  },

  /**
   * Khôi phục giỏ hàng từ localStorage
   * Gọi trong init() sau addNewTab()
   * @returns {boolean} true nếu khôi phục thành công
   */
  restoreCartFromStorage() {
    try {
      const raw = localStorage.getItem(this._STORAGE_KEY);
      if (!raw) return false;

      const state = JSON.parse(raw);
      if (!state || !state.orderTabs) return false;

      // Chỉ khôi phục nếu lưu trong vòng 8 giờ
      const AGE_LIMIT = 8 * 60 * 60 * 1000;
      if (Date.now() - state.savedAt > AGE_LIMIT) {
        localStorage.removeItem(this._STORAGE_KEY);
        return false;
      }

      // Chỉ khôi phục nếu có cart items thực sự
      const hasItems = state.orderTabs.some((t) => t.cart && t.cart.length > 0);
      if (!hasItems) return false;

      const preferredPaymentMethod =
        typeof this.getDefaultCompactPaymentMethod === "function"
          ? this.getDefaultCompactPaymentMethod()
          : "cash";
      const shouldPromoteQrDefault =
        typeof preferredPaymentMethod === "string" &&
        preferredPaymentMethod.startsWith("ttck_up_");

      // Khôi phục tabs
      this.orderTabs = state.orderTabs.map((tab) => ({
        ...tab,
        createdAt: tab.createdAt || null,
        title: tab.title || "",
        customerSearchDraft: tab.customerSearchDraft || "",
        meta:
          tab.meta && typeof tab.meta === "object"
            ? {
                ...tab.meta,
                paymentMethod:
                  shouldPromoteQrDefault &&
                  (!String(tab.meta.paymentMethod || "").trim() ||
                    String(tab.meta.paymentMethod || "").trim() === "cash")
                    ? preferredPaymentMethod
                    : tab.meta.paymentMethod,
              }
            : null,
        exchangeReturnDraft:
          tab.exchangeReturnDraft && typeof tab.exchangeReturnDraft === "object"
            ? tab.exchangeReturnDraft
            : null,
        customer: this.normalizeCustomer(tab.customer),
        promotionState:
          typeof this.clonePromotionState === "function"
            ? this.clonePromotionState(tab.promotionState)
            : tab.promotionState || null,
      }));
      this.activeTabId = state.activeTabId;
      this.tabCounter = state.tabCounter;

      const activeTab = this.getCurrentTab();
      const restoredCustomer = this.normalizeCustomer(
        state.selectedCustomer || activeTab.customer,
      );

      activeTab.customer = restoredCustomer;
      this.selectedCustomer = restoredCustomer;
      this.customerSearch = "";
      if (typeof this.restorePromotionStateFromTab === "function") {
        this.restorePromotionStateFromTab(activeTab);
      }
      if (typeof this.restoreHtSoftImagesFromTab === "function") {
        this.restoreHtSoftImagesFromTab(activeTab);
      }

      return true;
    } catch (e) {
      localStorage.removeItem(this._STORAGE_KEY);
      return false;
    }
  },

  /**
   * Xóa cart state khỏi localStorage
   * Gọi sau khi thanh toán thành công
   */
  clearCartStorage() {
    clearTimeout(window.__tgs_save_debounce);
    window.__tgs_save_debounce = null;
    localStorage.removeItem(this._STORAGE_KEY);
  },

  /**
   * Thiết lập auto-save khi cart thay đổi
   * Gọi trong init()
   */
  initCartPersistence() {
    // Theo dõi thay đổi cart bằng Alpine $watch
    this.$watch(
      "orderTabs",
      () => {
        this.saveCartToStorage();
      },
      { deep: true },
    );

    this.$watch("selectedCustomer", () => {
      this.saveCartToStorage();
    });
  },
};
