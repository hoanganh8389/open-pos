(function () {
  "use strict";

  window.posManualPromotionMethods = {
    manualGiftSearch: "",
    manualGiftResults: [],
    manualGiftSearching: false,
    manualPromotionReason: "",
    showManualGiftModal: false,
    manualGiftStep: 1,
    selectedManualGiftProduct: null,
    manualGiftParentCartKey: "",
    manualGiftAdding: false,
    manualDiscountInlineKey: "",
    manualDiscountInlineType: "",
    manualDiscountInlineDraft: "",

    getManualDiscountCartItems() {
      const tab = this.getCurrentTab?.();
      const cart = Array.isArray(tab?.cart) ? tab.cart : [];
      return cart.filter(
        (item) => !this.isZeroValueGiftCartItem(item) && item?.htsoft_discount == null,
      );
    },

    getManualDiscountType(item) {
      return item?.manualPromotionDiscount?.type === "vnd" ? "vnd" : "percent";
    },

    getManualDiscountValue(item) {
      return Math.max(0, Number(item?.manualPromotionDiscount?.value || 0));
    },

    getManualDiscountTargetItems(item) {
      const sourceItems = typeof this.getRawCartItemsForDisplayItem === "function"
        ? this.getRawCartItemsForDisplayItem(item)
        : [];
      return sourceItems.length > 0 ? sourceItems : (item ? [item] : []);
    },

    setManualDiscountType(item, type) {
      if (!item) return;
      const nextType = type === "vnd" ? "vnd" : "percent";
      this.getManualDiscountTargetItems(item).forEach((target) => {
        target.manualPromotionDiscount = {
          type: nextType,
          value: Math.min(
            nextType === "percent" ? 100 : Number.MAX_SAFE_INTEGER,
            this.getManualDiscountValue(item),
          ),
          reason: "",
        };
      });
      this.afterManualPromotionChanged();
    },

    setManualDiscountValue(item, value) {
      if (!item) return;
      const type = this.getManualDiscountType(item);
      const parsed = Math.max(0, Number(value || 0));
      if (
        parsed > 0 &&
        !item.manualPromotionDiscount &&
        Number(this.getCartItemPromotionDiscount?.(item) || 0) > 0
      ) {
        this.showToast?.("warning", "Dòng này đã có chiết khấu tự động, không thể cộng thêm chiết khấu thủ công.");
        return;
      }
      this.getManualDiscountTargetItems(item).forEach((target) => {
        target.manualPromotionDiscount = {
          type,
          value: type === "percent" ? Math.min(100, parsed) : parsed,
          reason: "",
        };
      });
      this.afterManualPromotionChanged();
    },

    clearManualDiscount(item) {
      if (!item) return;
      this.getManualDiscountTargetItems(item).forEach((target) => {
        delete target.manualPromotionDiscount;
      });
      this.afterManualPromotionChanged();
    },

    getManualDiscountInlineKey(item) {
      return String(item?.cartKey || item?.displayKey || item?.productId || "");
    },

    isManualDiscountInlineEditing(item, type) {
      return this.manualDiscountInlineKey !== ""
        && this.manualDiscountInlineKey === this.getManualDiscountInlineKey(item)
        && this.manualDiscountInlineType === type;
    },

    startManualDiscountInlineEdit(item, type) {
      if (!item || this.isZeroValueGiftCartItem(item)) {
        this.showToast?.("warning", "Không nhập chiết khấu cho dòng quà tặng.");
        return;
      }

      const existingManual = Number(item?.manualPromotionDiscount?.value || 0) > 0;
      const automaticDiscount = Number(this.getCartItemPromotionDiscount?.(item) || 0);
      const htsoftDiscount = Number(this.getCartLineHtsoftDiscount?.(item) || 0);
      if (!existingManual && (automaticDiscount > 0 || htsoftDiscount > 0)) {
        this.showToast?.("warning", "Dòng này đã có chiết khấu từ chương trình hoặc phiếu nhập.");
        return;
      }

      const nextType = type === "vnd" ? "vnd" : "percent";
      const currentType = this.getManualDiscountType(item);
      this.manualDiscountInlineKey = this.getManualDiscountInlineKey(item);
      this.manualDiscountInlineType = nextType;
      this.manualDiscountInlineDraft = currentType === nextType
        ? String(nextType === "vnd" ? this.getManualPromotionDiscount(item) : this.getManualDiscountValue(item))
        : "0";
    },

    cancelManualDiscountInlineEdit() {
      this.manualDiscountInlineKey = "";
      this.manualDiscountInlineType = "";
      this.manualDiscountInlineDraft = "";
    },

    commitManualDiscountInlineEdit(item) {
      if (!item || this.manualDiscountInlineKey !== this.getManualDiscountInlineKey(item)) return;

      const type = this.manualDiscountInlineType;
      const raw = String(this.manualDiscountInlineDraft ?? "").trim();
      const normalized = type === "vnd"
        ? raw.replace(/[^0-9-]/g, "")
        : raw.replace(",", ".").replace(/[^0-9.-]/g, "");
      let value = Math.max(0, Number(normalized || 0));
      this.cancelManualDiscountInlineEdit();

      if (!(value > 0)) {
        this.clearManualDiscount(item);
        return;
      }

      if (type === "percent") {
        value = Math.min(100, value);
        this.getManualDiscountTargetItems(item).forEach((target) => {
          target.manualPromotionDiscount = { type: "percent", value, reason: "" };
        });
        this.afterManualPromotionChanged();
        return;
      }

      const lineGross = Math.max(0, Number(this.getCartItemOriginalLineTotal?.(item) || 0));
      const lineDiscount = Math.min(lineGross, value);
      const displayQty = Math.max(0, Number(this.getDisplayQtyByUnit?.(item) || 0));
      if (!(displayQty > 0)) {
        this.showToast?.("warning", "Số lượng dòng hàng phải lớn hơn 0.");
        return;
      }
      this.getManualDiscountTargetItems(item).forEach((target) => {
        target.manualPromotionDiscount = {
          type: "vnd",
          value: lineDiscount / displayQty,
          reason: "",
        };
      });
      this.afterManualPromotionChanged();
    },

    getManualPromotionDiscount(item) {
      const config = item?.manualPromotionDiscount;
      const value = Math.max(0, Number(config?.value || 0));
      if (!config || !(value > 0) || this.isZeroValueGiftCartItem(item)) return 0;

      const lineGross = Math.max(0, Number(this.getCartItemOriginalLineTotal(item) || 0));
      const qty = Math.max(0, Number(this.getDisplayQtyByUnit(item) || 0));
      const amount = config.type === "vnd"
        ? value * qty
        : lineGross * Math.min(100, value) / 100;
      return Math.min(lineGross, Math.max(0, Math.round(amount)));
    },

    getManualPromotionDiscountTotal() {
      return this.getManualDiscountCartItems().reduce(
        (total, item) => total + this.getManualPromotionDiscount(item),
        0,
      );
    },

    getManualPromotionPayload(item) {
      if (item?.manualPromotionGift) {
        return {
          source: "pos_manual_fallback",
          kind: "gift",
          input_type: "percent",
          input_value: 100,
          reason: item.manualPromotionReason || this.manualPromotionReason || "",
          parent_cart_key: item.manualPromotionParentCartKey || "",
          parent_product_id: Number(item.manualPromotionParentProductId || 0),
          parent_sku: item.manualPromotionParentSku || "",
          parent_name: item.manualPromotionParentName || "",
        };
      }

      const value = this.getManualDiscountValue(item);
      if (!(value > 0)) return null;
      return {
        source: "pos_manual_fallback",
        kind: "discount",
        input_type: this.getManualDiscountType(item),
        input_value: value,
        reason: item?.manualPromotionDiscount?.reason || this.manualPromotionReason || "",
      };
    },

    syncManualPromotionReason() {
      const tab = this.getCurrentTab?.();
      (tab?.cart || []).forEach((item) => {
        if (item?.manualPromotionGift) item.manualPromotionReason = this.manualPromotionReason || "";
        if (item?.manualPromotionDiscount) item.manualPromotionDiscount.reason = this.manualPromotionReason || "";
      });
      this.queueCartStateSave?.();
    },

    afterManualPromotionChanged() {
      this.updateChange?.();
      this.queueCartStateSave?.();
      this.checkPromotions?.();
    },

    async searchManualGiftProducts() {
      const query = String(this.manualGiftSearch || "").trim();
      if (query.length < 2) {
        this.manualGiftResults = [];
        return;
      }

      this.manualGiftSearching = true;
      try {
        const engine = window.posProductSimpleSearch;
        if (!engine) {
          this.manualGiftResults = [];
          return;
        }
        if (!engine.isProductsLoaded) await engine.loadAllProducts();
        if (String(this.manualGiftSearch || "").trim() !== query) return;
        this.manualGiftResults = engine.search(query, 30).results || [];
      } finally {
        this.manualGiftSearching = false;
      }
    },

    getManualGiftParentCandidates() {
      const tab = this.getCurrentTab?.();
      const cart = Array.isArray(tab?.cart) ? tab.cart : [];
      return cart.filter((item) => !this.isZeroValueGiftCartItem(item));
    },

    openManualGiftModal() {
      const candidates = this.getManualGiftParentCandidates();
      if (!candidates.length) {
        this.showToast?.("warning", "Hãy thêm hàng bán vào giỏ trước khi chọn quà thủ công.");
        return;
      }
      this.manualGiftSearch = "";
      this.manualGiftResults = [];
      this.selectedManualGiftProduct = null;
      this.manualGiftParentCartKey = "";
      this.manualGiftStep = 1;
      this.manualGiftAdding = false;
      this.showManualGiftModal = true;
    },

    closeManualGiftModal() {
      this.showManualGiftModal = false;
      this.manualGiftAdding = false;
    },

    selectManualGiftProduct(product) {
      if (!product || Number(product.stock_qty ?? product.stockQty ?? 0) <= 0) return;
      this.selectedManualGiftProduct = { ...product };
      const candidates = this.getManualGiftParentCandidates();
      this.manualGiftParentCartKey = candidates.length === 1 ? candidates[0].cartKey : "";
      this.manualGiftStep = 2;
    },

    backToManualGiftSearch() {
      this.manualGiftStep = 1;
      this.manualGiftParentCartKey = "";
    },

    getSelectedManualGiftParent() {
      return this.getManualGiftParentCandidates().find(
        (item) => String(item?.cartKey || "") === String(this.manualGiftParentCartKey || ""),
      ) || null;
    },

    async confirmManualGiftProduct() {
      if (this.manualGiftAdding) return;
      const source = this.selectedManualGiftProduct;
      const parent = this.getSelectedManualGiftParent();
      if (!source || !parent) {
        this.showToast?.("warning", "Hãy chọn dòng hàng bán tương ứng với quà.");
        return;
      }
      this.manualGiftAdding = true;
      try {
        await this.addManualGiftProduct(source, parent);
      } finally {
        this.manualGiftAdding = false;
      }
    },

    async addManualGiftProduct(source, parent) {
      const tab = this.getCurrentTab?.();
      if (!tab || !Array.isArray(tab.cart) || !source || !parent?.cartKey) return;

      const productId = Number(source.tgs_product_id || source.tgsProductId || source.id || 0);
      if (!(productId > 0)) return;
      const duplicate = tab.cart.find((item) => item?.manualPromotionGift
        && Number(item.productId || item.tgsProductId) === productId
        && String(item.manualPromotionParentCartKey || "") === String(parent.cartKey));
      if (duplicate) {
        this.showToast?.("info", "Quà này đã được gắn với dòng hàng bán đã chọn.");
        return;
      }

      const product = {
        ...source,
        id: productId,
        tgsProductId: productId,
        stockQty: Number(source.stockQty ?? source.stock_qty ?? 0),
        barcodeMain: source.barcodeMain || source.barcode_main || "",
        isTracking: source.isTracking === true || Number(source.is_tracking || 0) === 1,
        priceBeforeTax: source.priceBeforeTax || source.price_before_tax || source.price || 0,
      };
      this.enrichProductWithSaleUnitsSync?.(product);

      const ratio = Math.max(1, Number(product.selectedSaleUnitRatio || 1));
      if (product.stockQty < ratio) {
        this.showToast?.("warning", "Sản phẩm không đủ tồn để thêm 1 " + (product.selectedSaleUnit || product.unit || "ĐVT") + ".");
        return;
      }

      const item = {
        cartKey: `manual_gift_${productId}_${Date.now()}`,
        productId,
        tgsProductId: productId,
        image: product.image || "",
        name: product.name || "Quà tặng",
        price: 0,
        db_price_after_tax: 0,
        baseUnitPriceAfterTax: 0,
        priceBeforeTax: 0,
        baseUnitPriceBeforeTax: 0,
        tax: product.tax ?? 0,
        taxMissing: !!(product.tax_missing || product.taxMissing),
        regularPrice: Number(product.price || 0),
        qty: ratio,
        barcodeMain: product.barcodeMain || "",
        sku: product.sku || "",
        lotBarcodes: [],
        lotDetails: [],
        stockQty: product.stockQty,
        isTracking: product.isTracking,
        saleUnitConfigs: product.saleUnitConfigs || [],
        baseSaleUnit: product.baseSaleUnit || product.unit || "đơn vị",
        selectedSaleUnit: product.selectedSaleUnit || product.baseSaleUnit || product.unit || "đơn vị",
        selectedSaleUnitRatio: ratio,
        gift_type: 1,
        is_gift: true,
        manualPromotionGift: true,
        manualPromotionReason: this.manualPromotionReason || "",
        manualPromotionParentCartKey: String(parent.cartKey),
        manualPromotionParentProductId: Number(parent.tgsProductId || parent.productId || 0),
        manualPromotionParentSku: parent.sku || "",
        manualPromotionParentName: parent.name || "",
        note: "Quà tặng thủ công tại POS",
      };

      tab.cart.push(item);
      this.manualGiftSearch = "";
      this.manualGiftResults = [];
      this.closeManualGiftModal();
      this.afterManualPromotionChanged();
      this.showToast?.("success", `Đã thêm quà cho ${parent.sku || parent.name || "dòng hàng đã chọn"}.`);
      this.scheduleCartFreshnessCheck?.();
    },
  };
})();
