/**
 * POS Promotion Module - Promotions, coupons, gifts, points redemption, loyalty
 */
window.posPromotionMethods = {
  createPromotionState() {
    return {
      availablePromotions: [],
      appliedPromotions: [],
      promotionSelectionRows: [],
      selectedPromotionRowKeys: {},
      promotionPickerOpen: false,
      compactPromoAcknowledged: true,
      totalDiscount: 0,
      couponCode: "",
      couponError: "",
      showPromotionDetails: true,
      giftProductLots: {},
      giftOptionChoices: {},
      giftOptionQtys: {},
      giftHsdSelections: {},
      manualGiftEnabled: {},
      manualGiftQty: {},
      // Suất quà nào nhân viên đã tự sửa số lượng — xem chỗ mặc định tặng tối đa
      manualGiftQtyTouched: {},
      selectedRewards: [],
      customerPoints: 0,
      pointsToDeduct: 0,
    };
  },

  clonePromotionState(state = {}) {
    const defaults = this.createPromotionState();

    return {
      ...defaults,
      ...state,
      availablePromotions: JSON.parse(
        JSON.stringify(state?.availablePromotions || defaults.availablePromotions),
      ),
      appliedPromotions: JSON.parse(
        JSON.stringify(state?.appliedPromotions || defaults.appliedPromotions),
      ),
      promotionSelectionRows: JSON.parse(
        JSON.stringify(state?.promotionSelectionRows || defaults.promotionSelectionRows),
      ),
      selectedPromotionRowKeys: JSON.parse(
        JSON.stringify(state?.selectedPromotionRowKeys || defaults.selectedPromotionRowKeys),
      ),
      compactPromoAcknowledged:
        state?.compactPromoAcknowledged ?? defaults.compactPromoAcknowledged,
      giftProductLots: JSON.parse(
        JSON.stringify(state?.giftProductLots || defaults.giftProductLots),
      ),
      giftOptionChoices: JSON.parse(
        JSON.stringify(state?.giftOptionChoices || defaults.giftOptionChoices),
      ),
      giftOptionQtys: JSON.parse(
        JSON.stringify(state?.giftOptionQtys || defaults.giftOptionQtys),
      ),
      giftHsdSelections: JSON.parse(
        JSON.stringify(state?.giftHsdSelections || defaults.giftHsdSelections),
      ),
      manualGiftEnabled: JSON.parse(
        JSON.stringify(state?.manualGiftEnabled || defaults.manualGiftEnabled),
      ),
      manualGiftQty: JSON.parse(
        JSON.stringify(state?.manualGiftQty || defaults.manualGiftQty),
      ),
      manualGiftQtyTouched: JSON.parse(
        JSON.stringify(state?.manualGiftQtyTouched || defaults.manualGiftQtyTouched),
      ),
      selectedRewards: JSON.parse(
        JSON.stringify(state?.selectedRewards || defaults.selectedRewards),
      ),
    };
  },

  ensureTabPromotionState(tab = null) {
    const targetTab = tab || this.getCurrentTab();

    if (!targetTab || typeof targetTab !== "object") {
      return this.createPromotionState();
    }

    targetTab.promotionState = this.clonePromotionState(targetTab.promotionState);
    return targetTab.promotionState;
  },

  getCurrentPromotionStateSnapshot() {
    return this.clonePromotionState({
      availablePromotions: this.availablePromotions,
      appliedPromotions: this.appliedPromotions,
      promotionSelectionRows: this.promotionSelectionRows,
      selectedPromotionRowKeys: this.selectedPromotionRowKeys,
      promotionPickerOpen: this.promotionPickerOpen,
      compactPromoAcknowledged: this.compactPromoAcknowledged,
      totalDiscount: this.totalDiscount,
      couponCode: this.couponCode,
      couponError: this.couponError,
      showPromotionDetails: this.showPromotionDetails,
      giftProductLots: this.giftProductLots,
      giftOptionChoices: this.giftOptionChoices,
      giftOptionQtys: this.giftOptionQtys,
      giftHsdSelections: this.giftHsdSelections,
      manualGiftEnabled: this.manualGiftEnabled,
      manualGiftQty: this.manualGiftQty,
      manualGiftQtyTouched: this.manualGiftQtyTouched,
      selectedRewards: this.selectedRewards,
      customerPoints: this.customerPoints,
      pointsToDeduct: this.pointsToDeduct,
    });
  },

  syncPromotionStateToTab(tab = null) {
    const targetTab = tab || this.getCurrentTab();

    if (!targetTab || typeof targetTab !== "object" || targetTab.id === undefined) {
      return;
    }

    targetTab.promotionState = this.getCurrentPromotionStateSnapshot();
  },

  restorePromotionStateFromTab(tab = null) {
    const state = this.ensureTabPromotionState(tab);

    // Dải báo tick/bỏ tick nói về hóa đơn vừa thao tác, đổi hóa đơn là bỏ.
    this.promotionSelectionNotice = null;

    this.availablePromotions = state.availablePromotions;
    this.appliedPromotions = state.appliedPromotions;
    this.promotionSelectionRows = state.promotionSelectionRows || [];
    this.selectedPromotionRowKeys = state.selectedPromotionRowKeys || {};
    this.promotionPickerOpen = !!state.promotionPickerOpen;
    this.compactPromoAcknowledged = !!state.compactPromoAcknowledged;
    this.totalDiscount = state.totalDiscount;
    this.couponCode = state.couponCode;
    this.couponError = state.couponError;
    this.showPromotionDetails = state.showPromotionDetails;
    this.giftProductLots = state.giftProductLots;
    this.giftOptionChoices = state.giftOptionChoices;
    this.giftOptionQtys = state.giftOptionQtys || {};
    this.giftHsdSelections = state.giftHsdSelections;
    this.manualGiftEnabled = state.manualGiftEnabled || {};
    this.manualGiftQty = state.manualGiftQty || {};
    this.manualGiftQtyTouched = state.manualGiftQtyTouched || {};
    this.selectedRewards = state.selectedRewards;
    this.customerPoints = state.customerPoints;
    this.pointsToDeduct = state.pointsToDeduct;
    this.updateChange();
  },

  _getPromotionSelectionRowKey(row) {
    if (!row || typeof row !== "object") {
      return "";
    }

    return [
      String(row.promoId || ""),
      String(row.groupId || ""),
      String(row.optionIndex ?? ""),
      String(row.productId || ""),
      String(row.rowType || ""),
    ].join("|");
  },

  _getPromotionSelectionRowUnitRatio(row) {
    const ratio = Number(row?.unitRatio || 1);
    return Number.isFinite(ratio) && ratio > 0 ? ratio : 1;
  },

  getPromotionSelectionRowDisplayStock(row) {
    const cachedDisplayStock = Number(row?.displayStock);
    if (Number.isFinite(cachedDisplayStock)) {
      return Math.max(0, cachedDisplayStock);
    }

    const stockQty = this._parseInventoryQuantity(row?.stockQty);
    if (stockQty === null) {
      return 0;
    }

    return Math.max(
      0,
      Math.floor(stockQty / this._getPromotionSelectionRowUnitRatio(row)),
    );
  },

  sortPromotionSelectionRows(rows = []) {
    const indexedRows = (Array.isArray(rows) ? rows : []).map((row, index) => {
      const displayStock = this.getPromotionSelectionRowDisplayStock(row);
      const promoOrder = Number(row?.promoOrder ?? index) || 0;
      const promoType = String(row?.promoType || "");
      const rowType = String(row?.rowType || "");
      const isLowestGift = promoType === "buy_any_lowest_gift" || rowType === "lowest_gift_bundle";
      const isDiscount =
        rowType === "discount" ||
        promoType === "fixed_price" ||
        promoType === "percent_discount" ||
        promoType === "batch_price";
      const isGift = rowType === "gift" || rowType === "lowest_gift_bundle";
      let bucket = 3;

      if (isLowestGift) {
        bucket = -1;
      } else if (isDiscount) {
        bucket = 0;
      } else if (isGift && displayStock > 0) {
        bucket = 1;
      } else if (isGift) {
        bucket = 2;
      }

      return {
        row,
        index,
        displayStock,
        promoOrder,
        bucket,
        promoId: String(row?.promoId || ""),
        groupIndex: Number(row?.groupIndex || 0),
        optionIndex:
          row?.optionIndex === null || row?.optionIndex === undefined
            ? Number.MAX_SAFE_INTEGER
            : Number(row.optionIndex),
      };
    });

    indexedRows.sort((leftEntry, rightEntry) => {
      if (leftEntry.bucket !== rightEntry.bucket) {
        return leftEntry.bucket - rightEntry.bucket;
      }

      if (leftEntry.bucket !== 0 && leftEntry.displayStock !== rightEntry.displayStock) {
        return rightEntry.displayStock - leftEntry.displayStock;
      }

      if (leftEntry.promoOrder !== rightEntry.promoOrder) {
        return leftEntry.promoOrder - rightEntry.promoOrder;
      }

      if (leftEntry.promoId !== rightEntry.promoId) {
        return leftEntry.promoId.localeCompare(rightEntry.promoId, "vi");
      }

      if (leftEntry.groupIndex !== rightEntry.groupIndex) {
        return leftEntry.groupIndex - rightEntry.groupIndex;
      }

      if (leftEntry.optionIndex !== rightEntry.optionIndex) {
        return leftEntry.optionIndex - rightEntry.optionIndex;
      }

      return leftEntry.index - rightEntry.index;
    });

    return indexedRows.map(({ row }) => row);
  },

  _getDisplayProductUnitName(productId, sku = "") {
    const normalizedSku = String(sku || "").trim();
    const matchesProduct = (item) => {
      if (!item || typeof item !== "object") {
        return false;
      }

      if (productId && (item.tgsProductId == productId || item.productId == productId || item.id == productId)) {
        return true;
      }

      return normalizedSku !== "" && String(item.sku || item.product_sku || "").trim() === normalizedSku;
    };

    const sources = [
      ...(Array.isArray(this.searchResults) ? this.searchResults : []),
      ...(Array.isArray(this.categoryProducts) ? this.categoryProducts : []),
      ...((this.getCurrentTab()?.cart || [])),
    ];

    const matched = sources.find(matchesProduct);
    return String(
      matched?.unit_name ||
      matched?.unit ||
      matched?.don_vi_tinh ||
      matched?.dvt ||
      "",
    ).trim();
  },

  _findDisplayProductSource(productId, sku = "") {
    const normalizedSku = String(sku || "").trim();
    const sources = [
      ...((this.getCurrentTab()?.cart || [])),
      ...(Array.isArray(this.searchResults) ? this.searchResults : []),
      ...(Array.isArray(this.categoryProducts) ? this.categoryProducts : []),
    ];

    return sources.find((item) => {
      if (!item || typeof item !== "object") {
        return false;
      }

      if (productId && (item.tgsProductId == productId || item.productId == productId || item.id == productId)) {
        return true;
      }

      return normalizedSku !== "" && String(item.sku || item.product_sku || "").trim() === normalizedSku;
    });
  },

  _getDisplayProductSaleUnitConfigs(productId, sku = "") {
    const matchedSource = this._findDisplayProductSource(productId, sku);
    const fallbackBaseUnit = String(
      matchedSource?.baseSaleUnit ||
      matchedSource?.unit_name ||
      matchedSource?.unit ||
      matchedSource?.don_vi_tinh ||
      matchedSource?.dvt ||
      "đơn vị",
    ).trim() || "đơn vị";

    const existingConfigs =
      Array.isArray(matchedSource?.saleUnitConfigs) && matchedSource.saleUnitConfigs.length > 0
        ? matchedSource.saleUnitConfigs
        : this._saleUnitConfigCache?.[String(sku || "").trim()] || [];

    return typeof this.normalizeSaleUnitConfigs === "function"
      ? this.normalizeSaleUnitConfigs(existingConfigs, fallbackBaseUnit)
      : (Array.isArray(existingConfigs) ? existingConfigs : []);
  },

  _resolveDisplayUnitName(productId, sku = "", preferredUnitName = "", preferredUnitRatio = null) {
    const directUnitName = String(preferredUnitName || "").trim();
    if (directUnitName !== "") {
      return directUnitName;
    }

    const matchedConfigs = this._getDisplayProductSaleUnitConfigs(productId, sku);
    const normalizedRatio =
      preferredUnitRatio === null || preferredUnitRatio === undefined
        ? null
        : Number(preferredUnitRatio || 0);
    if (normalizedRatio !== null && Number.isFinite(normalizedRatio) && normalizedRatio > 0) {
      const matchedByRatio = matchedConfigs.find(
        (cfg) => Number(cfg?.ratio || 0) === normalizedRatio && String(cfg?.unit || "").trim() !== "",
      );
      if (matchedByRatio) {
        return String(matchedByRatio.unit || "").trim();
      }
    }

    return this._getDisplayProductUnitName(productId, sku);
  },

  _getDisplayProductRetailPrice(productId, sku = "", unitName = "", unitRatio = null) {
    const matchedSource = this._findDisplayProductSource(productId, sku);
    const matchedConfigs = this._getDisplayProductSaleUnitConfigs(productId, sku);
    const resolvedConfig =
      typeof this.getSaleUnitConfig === "function"
        ? this.getSaleUnitConfig(
            matchedConfigs,
            unitName || matchedSource?.selectedSaleUnit || matchedSource?.baseSaleUnit || matchedSource?.unit || "",
            unitRatio ?? matchedSource?.selectedSaleUnitRatio ?? 1,
          )
        : null;

    const configuredPrice = Number(resolvedConfig?.unit_price);
    if (Number.isFinite(configuredPrice) && configuredPrice > 0) {
      return configuredPrice;
    }

    const basePrice = parseFloat(
      matchedSource?.db_price_after_tax ??
      matchedSource?.price ??
      matchedSource?.regularPrice ??
      matchedSource?.regular_price ??
      matchedSource?.sale_price_after_tax ??
      matchedSource?.price_after_tax ??
      matchedSource?.price ??
      matchedSource?.sale_price ??
      matchedSource?.priceBeforeTax ??
      0,
    ) || 0;
    const fallbackRatio = Number(
      resolvedConfig?.ratio ??
      unitRatio ??
      matchedSource?.selectedSaleUnitRatio ??
      1,
    ) || 1;

    return fallbackRatio > 1 ? (basePrice * fallbackRatio) : basePrice;
  },

  _getDisplaySkuQty(sku = "") {
    const normalizedSku = String(sku || "").trim();
    if (!normalizedSku) {
      return 0;
    }

    const cart = this.getCurrentTab()?.cart || [];
    return cart.reduce((total, item) => {
      // Bỏ qua dòng quà (bóng khuyến mãi lẫn "quà tặng ngoài chờ duyệt") —
      // chúng luôn 0đ, không phải phần mua hàng để tính bậc giá khuyến mãi.
      if (!item || typeof item !== "object" || item?.promotionGiftShadow || item?.tgsPosGiftPending) {
        return total;
      }

      const itemSku = String(item.sku || item.product_sku || "").trim();
      if (itemSku !== normalizedSku) {
        return total;
      }

      if (typeof this.getDisplayQtyByUnit === "function") {
        return total + (parseFloat(this.getDisplayQtyByUnit(item)) || 0);
      }

      return total + (parseFloat(item.qty || 0) || 0);
    }, 0);
  },

  _getPromotionSelectionPromoPrice(result, sku, retailPrice, index = 0) {
    if (!result || typeof result !== "object") {
      return "";
    }

    if (Number(result.batch_price || 0) > 0) {
      return Math.max(0, parseFloat(result.batch_price || 0) || 0);
    }

    const qty = Math.max(0, parseFloat(this._getDisplaySkuQty(sku)) || 0);
    if (!(retailPrice > 0) || !(qty > 0)) {
      return "";
    }

    const detailLookup = result.discount_line_details || {};
    const details = Array.isArray(detailLookup[sku]) ? detailLookup[sku] : [];
    const fixedPriceDetail = details.find((detail) => detail?.kind === "fixed_price");
    if (fixedPriceDetail && Number(fixedPriceDetail.fixed_price || 0) > 0) {
      return Math.max(0, parseFloat(fixedPriceDetail.fixed_price || 0) || 0);
    }
    const fixedBundle = details.find((detail) => detail?.kind === "fixed_bundle");
    if (fixedBundle && Number(fixedBundle.fixed_discount_amount || 0) > 0) {
      return Math.max(0, retailPrice - (parseFloat(fixedBundle.fixed_discount_amount || 0) || 0));
    }

    const discountLines = result.discount_lines || {};
    const lineDiscount = Math.max(0, parseFloat(discountLines[sku] || 0) || 0);
    if (lineDiscount > 0) {
      return Math.max(0, retailPrice - lineDiscount / qty);
    }

    const matchedSkus = Array.isArray(result.matched_skus) ? result.matched_skus : [];
    const totalDiscount = Math.max(0, parseFloat(result.discount_amount || 0) || 0);
    if (totalDiscount > 0 && matchedSkus.length > 0) {
      const fallbackUnitDiscount = totalDiscount / matchedSkus.length / qty;
      if (fallbackUnitDiscount > 0) {
        return Math.max(0, retailPrice - fallbackUnitDiscount);
      }
    }

    return "";
  },

  _collectPromotionScopeSkusFromResult(result = {}) {
    const skuSet = new Set();
    const pushSku = (value) => {
      const sku = String(value || "").trim().toLowerCase();
      if (sku !== "") {
        skuSet.add(sku);
      }
    };
    const pushMany = (values) => {
      (Array.isArray(values) ? values : [values]).forEach(pushSku);
    };

    pushMany(result.buy_skus);
    pushMany(result.matched_skus);
    pushMany(result.buy_sku);
    (Array.isArray(result.buy_items) ? result.buy_items : []).forEach((item) => {
      pushSku(item?.sku);
    });

    return Array.from(skuSet);
  },

  _getPromotionSelectionScopeSkus(promo, result, rowSku = "") {
    const normalizedRowSku = String(rowSku || "").trim().toLowerCase();
    if (promo?.type === "percent_discount" || promo?.type === "batch_price") {
      return normalizedRowSku ? [normalizedRowSku] : [];
    }

    const scopeSkus = this._collectPromotionScopeSkusFromResult(result);
    if (scopeSkus.length > 0) {
      return scopeSkus;
    }

    return normalizedRowSku ? [normalizedRowSku] : [];
  },

  _getPromotionSelectionUnitName(result, sku = "", fallbackUnitName = "", fallbackUnitRatio = null) {
    const detailLookup =
      result && typeof result === "object" && result.discount_line_details
        ? result.discount_line_details
        : {};
    const details = Array.isArray(detailLookup?.[sku]) ? detailLookup[sku] : [];
    const detailWithUnit = details.find((detail) => String(detail?.unit_name || "").trim() !== "");
    if (detailWithUnit) {
      return String(detailWithUnit.unit_name || "").trim();
    }

    return this._resolveDisplayUnitName(0, sku, fallbackUnitName, fallbackUnitRatio);
  },

  _collectPromotionSelectionSkus(promotions = []) {
    const skuSet = new Set();
    const pushSku = (value) => {
      const sku = String(value || "").trim();
      if (sku !== "") {
        skuSet.add(sku);
      }
    };

    (Array.isArray(promotions) ? promotions : []).forEach((promo) => {
      const result = promo?.calculated_result;
      if (!result || typeof result !== "object") {
        return;
      }

      (Array.isArray(result.matched_skus) ? result.matched_skus : []).forEach(pushSku);
      pushSku(result.free_product_sku || result.gift_product_sku || result.gift_sku || "");
      (Array.isArray(result.gift_options) ? result.gift_options : []).forEach((option) => {
        pushSku(option?.sku || option?.product_sku || "");
      });

      (Array.isArray(result.extra_gifts) ? result.extra_gifts : []).forEach((extraGift) => {
        pushSku(extraGift?.free_product_sku || extraGift?.gift_product_sku || extraGift?.gift_sku || "");
        (Array.isArray(extraGift?.gift_options) ? extraGift.gift_options : []).forEach((option) => {
          pushSku(option?.sku || option?.product_sku || "");
        });
      });
    });

    return Array.from(skuSet);
  },

  _getDisplayProductName(productId, sku = "") {
    const normalizedSku = String(sku || "").trim();
    const sources = [
      ...((this.getCurrentTab()?.cart || [])),
      ...(Array.isArray(this.searchResults) ? this.searchResults : []),
      ...(Array.isArray(this.categoryProducts) ? this.categoryProducts : []),
    ];

    const matched = sources.find((item) => {
      if (!item || typeof item !== "object") {
        return false;
      }

      if (productId && (item.tgsProductId == productId || item.productId == productId || item.id == productId)) {
        return true;
      }

      return normalizedSku !== "" && String(item.sku || item.product_sku || "").trim() === normalizedSku;
    });

    return String(
      matched?.name ||
      matched?.product_name ||
      matched?.local_product_name ||
      normalizedSku,
    ).trim();
  },

  _resolveDisplayProductId(productId, sku = "") {
    if (Number(productId || 0) > 0) {
      return Number(productId || 0);
    }

    const normalizedSku = String(sku || "").trim().toLowerCase();
    if (normalizedSku === "") {
      return 0;
    }

    const sources = [
      ...((this.getCurrentTab()?.cart || [])),
      ...(Array.isArray(this.searchResults) ? this.searchResults : []),
      ...(Array.isArray(this.categoryProducts) ? this.categoryProducts : []),
    ];

    const matched = sources.find((item) => {
      if (!item || typeof item !== "object") {
        return false;
      }

      const itemSku = String(item.sku || item.product_sku || "").trim().toLowerCase();
      return itemSku !== "" && itemSku === normalizedSku;
    });

    return Number(
      matched?.tgsProductId ||
      matched?.productId ||
      matched?.id ||
      0,
    ) || 0;
  },

  buildPromotionSelectionRows(promotions = null) {
    const rawPromotions = Array.isArray(promotions)
      ? promotions
      : this.availablePromotions;
    const sourcePromotions = this._expandCompositePromotions(rawPromotions);
    const rows = [];

    const pushRow = (row) => {
      const normalizedRow = {
        promoId: row.promoId,
        promoOrder: Number(row.promoOrder ?? rows.length) || 0,
        promoType: row.promoType || "",
        promoCode: row.promoCode || "",
        promoName: row.promoName || "",
        allowStack: !!row.allowStack,
        giftScope: String(row.giftScope || row.gift_scope || "").toLowerCase(),
        scopeSkus: Array.isArray(row.scopeSkus) ? row.scopeSkus : [],
        stockQty: this._parseInventoryQuantity(row.stockQty),
        groupId: row.groupId || row.promoId,
        groupIndex: row.groupIndex || 0,
        optionIndex: row.optionIndex ?? null,
        rowType: row.rowType || "gift",
        giftPoolMode: String(row.giftPoolMode || row.gift_pool_mode || "").toLowerCase(),
        giftPoolKey: String(row.giftPoolKey || row.gift_pool_key || ""),
        giftPoolMax: Number(row.giftPoolMax ?? row.gift_pool_max ?? 0) || 0,
        giftEntitlement: Number(row.giftEntitlement ?? row.gift_entitlement ?? 0) || 0,
        giftThreshold: Number(row.giftThreshold ?? row.gift_threshold ?? 0) || 0,
        productId: row.productId || 0,
        sku: row.sku || "",
        productName: row.productName || "",
        unitName: row.unitName || "",
        unitRatio: Number(row.unitRatio || 1) || 1,
        giftQty: parseFloat(row.giftQty || 0) || 0,
        retailPrice: parseFloat(row.retailPrice || 0) || 0,
        promoPrice: row.promoPrice === "" || row.promoPrice === null || row.promoPrice === undefined
          ? ""
          : (parseFloat(row.promoPrice) || 0),
        selectedQty: parseFloat(row.selectedQty || 0) || 0,
        /*
         * pushRow dựng lại dòng theo DANH SÁCH TRƯỜNG CỐ ĐỊNH, nên trường nào
         * không khai ở đây là rơi mất, dù bên gọi đã gán. Thiếu hai dòng này
         * thì nhãn "Do mua …" luôn tụt về "Nhóm 2 / Nhóm 3" — vô nghĩa với
         * nhân viên, vì số nhóm chẳng nói lên điều gì.
         */
        buySku: String(row.buySku || ""),
        buyQtyRequired: Number(row.buyQtyRequired || 0) || 0,
        lowestGiftAllocations: Array.isArray(row.lowestGiftAllocations)
          ? row.lowestGiftAllocations
          : [],
      };
      // Hàng tặng thì đơn giá là 0đ, KHÔNG phải giá bán lẻ được giảm về 0.
      // Để nguyên giá bán lẻ ở dòng quà là NVBH đọc bảng xong tưởng vẫn phải
      // thu tiền món đó. Giá gốc vẫn giữ ở listPrice để đối chiếu giá trị quà.
      normalizedRow.listPrice = normalizedRow.retailPrice;
      if (normalizedRow.rowType === "gift") {
        normalizedRow.retailPrice = 0;
      }
      normalizedRow.displayStock = Number.isFinite(normalizedRow.stockQty)
        ? Math.max(
          0,
          Math.floor(
            normalizedRow.stockQty /
              this._getPromotionSelectionRowUnitRatio(normalizedRow),
          ),
        )
        : 0;
      normalizedRow.rowKey = this._getPromotionSelectionRowKey(normalizedRow);
      rows.push(normalizedRow);
    };

    sourcePromotions.forEach((promo, promoIndex) => {
      const result = promo?.calculated_result;
      if (!promo || !result || typeof result !== "object") {
        return;
      }

      const promoCode = String(promo.code || promo.selling_policy_code || "");
      const componentGroup = promo.componentKey ? `_${promo.componentKey}` : "";
      const buildDisplayName = (name) => {
        const cleanName = String(name || "").trim();
        return promoCode ? `${cleanName} (${promoCode})` : cleanName;
      };

      if (promo.type === "buy_any_lowest_gift") {
        const allocations = Array.isArray(result.lowest_gift_allocations)
          ? result.lowest_gift_allocations
          : [];
        const first = allocations[0] || {};
        if (allocations.length && first.product_id) {
          pushRow({
            promoId: promo.id,
            promoOrder: promoIndex,
            promoType: promo.type,
            promoCode,
            promoName: promo.name,
            allowStack: this.promotionAllowsStacking(promo),
            giftPoolMode: result.gift_pool_mode || "",
            giftPoolKey: result.gift_pool_key || "",
            giftPoolMax: Number(result.gift_pool_max || 0) || 0,
            giftEntitlement: Number(result.gift_entitlement || 0) || 0,
            scopeSkus: allocations.map((item) => String(item?.sku || "")).filter(Boolean),
            groupId: `${promo.id}${componentGroup}`,
            rowType: "lowest_gift_bundle",
            productId: first.product_id,
            // Type 15 được nhận diện riêng trong modal: tên hàng là tên món
            // quà thực tế, không lẫn vào mô tả điều kiện mua.
            sku: "",
            // Modal type 15 nhận diện theo tên chính sách (spe-title), không
            // dùng tên món quà như các type chọn quà thông thường.
            productName: String(promo.name || "").trim() || buildDisplayName("Mua đủ - tặng hàng giá thấp nhất"),
            giftProductName: Array.from(
              new Set(
                allocations
                  .map((item) => String(item?.product_name || item?.name || "").trim())
                  .filter(Boolean),
              ),
            ).join(", "),
            unitName: first.unit_name || "",
            unitRatio: first.unit_ratio || 1,
            giftQty: result.gift_quantity || allocations.reduce((sum, item) => sum + Number(item.gift_quantity || 0), 0),
            stockQty: Number.POSITIVE_INFINITY,
            retailPrice: first.retail_price || 0,
            selectedQty: 0,
            lowestGiftAllocations: allocations,
          });
        }
      } else if (promo.type === "buy_x_get_y") {
        /*
         * `source` là cụm dữ liệu engine trả về cho ĐÚNG nhóm sinh ra dòng này
         * (result cho nhóm chính, extraGift cho nhóm phụ). Cần nó để biết mua
         * mặt hàng nào thì được nhóm này — thứ duy nhất phân biệt hai dòng quà
         * trông y hệt nhau. Xem getGiftGroupLabel.
         */
        const pushGiftRow = (groupId, groupIndex, productId, sku, productName, qty, unitName = "", unitRatio = null, stockQty = null, source = null) => {
          const resolvedUnitName = this._resolveDisplayUnitName(
            productId,
            sku,
            unitName,
            unitRatio,
          );
          pushRow({
            promoId: promo.id,
            promoOrder: promoIndex,
            promoType: promo.type || "",
            promoCode,
            promoName: promo.name,
            allowStack: this.promotionAllowsStacking(promo),
            giftScope: source?.gift_scope || source?.giftScope || result?.gift_scope || "",
            giftPoolMode: source?.gift_pool_mode || source?.giftPoolMode || result?.gift_pool_mode || "",
            giftPoolKey: source?.gift_pool_key || source?.giftPoolKey || result?.gift_pool_key || "",
            giftPoolMax: source?.gift_pool_max || source?.giftPoolMax || result?.gift_pool_max || 0,
            giftEntitlement: source?.gift_entitlement || source?.giftEntitlement || result?.gift_entitlement || 0,
            giftThreshold: source?.gift_threshold ?? source?.giftThreshold ?? result?.gift_threshold ?? result?.giftThreshold ?? 0,
            scopeSkus: this._getPromotionSelectionScopeSkus(
              promo,
              result,
              sku,
            ),
            groupId,
            groupIndex,
            rowType: "gift",
            productId,
            sku,
            productName: buildDisplayName(productName),
            unitName: resolvedUnitName,
            unitRatio: Number(unitRatio || 1) || 1,
            giftQty: qty,
            stockQty: this._parseInventoryQuantity(stockQty),
            retailPrice: this._getDisplayProductRetailPrice(productId, sku, resolvedUnitName, unitRatio),
            promoPrice: "",
            selectedQty: 0,
            buySku: String(source?.buy_sku || ""),
            buyQtyRequired: Number(source?.buy_qty_required || 0) || 0,
          });
        };

        if (result.free_items > 0 && result.free_product_id) {
          pushGiftRow(
            `${promo.id}${componentGroup}`,
            0,
            result.free_product_id,
            result.free_product_sku || result.gift_product_sku || result.gift_sku || "",
            result.free_product_name || "Quà tặng",
            result.free_items,
            result.unit_name || "",
            result.unit_ratio ?? null,
            result.stock_qty ?? null,
            result,
          );
        }

        if (Array.isArray(result.gift_options)) {
          const times = parseInt(result.times, 10) || 1;
          result.gift_options.forEach((opt, optionIndex) => {
            pushGiftRow(
              `${promo.id}${componentGroup}`,
              0,
              opt.product_id || 0,
              opt.sku || opt.product_sku || "",
              opt.product_name || "Quà tặng",
              times * (parseFloat(opt.qty || 1) || 1),
              opt.unit_name || "",
              opt.unit_ratio ?? null,
              opt.stock_qty ?? null,
              result,
            );
            rows[rows.length - 1].optionIndex = optionIndex;
            rows[rows.length - 1].rowKey = this._getPromotionSelectionRowKey(rows[rows.length - 1]);
          });
        }

        if (Array.isArray(result.extra_gifts)) {
          result.extra_gifts.forEach((extraGift, extraIndex) => {
            const groupId = `${promo.id}${componentGroup}_eg${extraIndex}`;
            if (extraGift.free_items > 0 && extraGift.free_product_id) {
              pushGiftRow(
                groupId,
                extraIndex + 1,
                extraGift.free_product_id,
                extraGift.free_product_sku || extraGift.gift_product_sku || extraGift.gift_sku || "",
                extraGift.free_product_name || "Quà tặng",
                extraGift.free_items,
                extraGift.unit_name || "",
                extraGift.unit_ratio ?? null,
                extraGift.stock_qty ?? null,
                extraGift,
              );
              rows[rows.length - 1].scopeSkus = this._getPromotionSelectionScopeSkus(
                promo,
                extraGift,
                extraGift.free_product_sku || extraGift.gift_product_sku || extraGift.gift_sku || "",
              );
            }

            if (Array.isArray(extraGift.gift_options)) {
              const times = parseInt(extraGift.times, 10) || 1;
              extraGift.gift_options.forEach((opt, optionIndex) => {
                pushGiftRow(
                  groupId,
                  extraIndex + 1,
                  opt.product_id || 0,
                  opt.sku || opt.product_sku || "",
                  opt.product_name || "Quà tặng",
                  times * (parseFloat(opt.qty || 1) || 1),
                  opt.unit_name || "",
                  opt.unit_ratio ?? null,
                  opt.stock_qty ?? null,
                  extraGift,
                );
                rows[rows.length - 1].optionIndex = optionIndex;
                rows[rows.length - 1].scopeSkus = this._getPromotionSelectionScopeSkus(
                  promo,
                  extraGift,
                  opt.sku || opt.product_sku || "",
                );
                rows[rows.length - 1].rowKey = this._getPromotionSelectionRowKey(rows[rows.length - 1]);
              });
            }
          });
        }
      }

      const pushDiscountRowsForSkus = (matchedSkus, promoPriceResolver = null) => {
        (Array.isArray(matchedSkus) ? matchedSkus : []).forEach((sku, index) => {
          const fallbackUnitName = this._getDisplayProductUnitName(0, sku);
          const detailLookup =
            result && typeof result === "object" && result.discount_line_details
              ? result.discount_line_details
              : {};
          const detailWithUnit = (Array.isArray(detailLookup?.[sku]) ? detailLookup[sku] : []).find(
            (detail) => String(detail?.unit_name || "").trim() !== "" || Number(detail?.unit_ratio || 0) > 0,
          );
          const resolvedUnitName = this._getPromotionSelectionUnitName(
            result,
            sku,
            fallbackUnitName,
            detailWithUnit?.unit_ratio ?? null,
          );
          const retailPrice = this._getDisplayProductRetailPrice(
            0,
            sku,
            resolvedUnitName,
            detailWithUnit?.unit_ratio ?? null,
          );
          const resolvedProductId = this._resolveDisplayProductId(0, sku);
          const promoPrice = typeof promoPriceResolver === "function"
            ? promoPriceResolver(sku, retailPrice, index)
            : "";
          pushRow({
            promoId: promo.id,
            promoOrder: promoIndex,
            promoType: promo.type || "",
            promoCode,
            promoName: promo.name,
            allowStack: this.promotionAllowsStacking(promo),
            scopeSkus: this._getPromotionSelectionScopeSkus(promo, result, sku),
            groupId: `${promo.id}${componentGroup}_discount_${index}`,
            groupIndex: index,
            rowType: "discount",
            productId: resolvedProductId,
            sku,
            productName: buildDisplayName(this._getDisplayProductName(0, sku)),
            unitName: resolvedUnitName,
            unitRatio: Number(detailWithUnit?.unit_ratio || 1) || 1,
            giftQty: 0,
            retailPrice,
            promoPrice,
            selectedQty: 0,
          });
        });
      };

      if (promo.type === "fixed_price" && Array.isArray(result.matched_skus)) {
        pushDiscountRowsForSkus(result.matched_skus, (sku, retailPrice, index) =>
          this._getPromotionSelectionPromoPrice(result, sku, retailPrice, index),
        );
      }

      if (promo.type === "percent_discount" && Array.isArray(result.matched_skus)) {
        pushDiscountRowsForSkus(result.matched_skus, (sku, retailPrice, index) =>
          this._getPromotionSelectionPromoPrice(result, sku, retailPrice, index),
        );
      }

      if (promo.type === "batch_price" && result.batch_price > 0) {
        const skuList = Array.isArray(result.matched_skus) && result.matched_skus.length > 0
          ? result.matched_skus
          : (Array.isArray(promo.calculated_result?.matched_skus) ? promo.calculated_result.matched_skus : []);
        pushDiscountRowsForSkus(skuList, (sku, retailPrice, index) =>
          this._getPromotionSelectionPromoPrice(result, sku, retailPrice, index),
        );
      }
    });

    return this.sortPromotionSelectionRows(rows);
  },

  getPromotionSelectionRows() {
    const selectedLookup = this.selectedPromotionRowKeys || {};
    return (this.promotionSelectionRows || []).map((row) => ({
      ...row,
      outOfStock: this.isPromotionSelectionRowOutOfStock(row),
      selected: !!selectedLookup[row.rowKey],
      disabled: this.isPromotionSelectionRowDisabled(row.rowKey, selectedLookup),
      selectedQty: !!selectedLookup[row.rowKey]
        ? this.getPromotionSelectionRowSelectedQty(row)
        : 0,
    }));
  },

  refreshPromotionSelectionRowStates(rows = null, selectedLookup = null) {
    const targetRows = Array.isArray(rows)
      ? rows
      : (Array.isArray(this.promotionSelectionRows) ? this.promotionSelectionRows : []);
    const lookup = selectedLookup || this.selectedPromotionRowKeys || {};

    targetRows.forEach((row) => {
      if (!row || typeof row !== "object") {
        return;
      }

      row.outOfStock = this.isPromotionSelectionRowOutOfStock(row);
      row.selected = !!lookup[row.rowKey];
      row.disabled = this.isPromotionSelectionRowDisabled(row.rowKey, lookup, targetRows);
      row.selectedQty = row.selected
        ? this.getPromotionSelectionRowSelectedQty(row)
        : 0;
    });

    return targetRows;
  },

  isPromotionSelectionRowSelected(rowKey) {
    return !!(this.selectedPromotionRowKeys || {})[rowKey];
  },

  getPromotionSelectionRowSelectedQty(row) {
    if (!row || !this.isPromotionSelectionRowSelected(row.rowKey)) {
      return 0;
    }

    if (row.rowType !== "gift" && row.rowType !== "lowest_gift_bundle") {
      return 0;
    }

    if (row.rowType === "lowest_gift_bundle") {
      return Number(row.giftQty || 0) || 0;
    }

    const gifts = this.getGiftProducts().filter((gift) =>
      this._promotionSelectionRowMatchesGift(row, gift),
    );
    if (gifts.length === 0) {
      return Number(row.giftQty || 0) || 0;
    }

    return gifts.reduce((total, gift) => total + this.getGiftRequiredQty(gift), 0);
  },

  isPromotionSelectionRowOutOfStock(row) {
    if (!row || (row.rowType !== "gift" && row.rowType !== "lowest_gift_bundle")) {
      return false;
    }

    if (row.rowType === "lowest_gift_bundle") {
      return false;
    }

    return this.getPromotionSelectionRowDisplayStock(row) <= 0;
  },

  _isPromotionSelectionChoiceRow(row) {
    return !!(
      row &&
      row.rowType === "gift" &&
      row.optionIndex !== null &&
      row.optionIndex !== undefined
    );
  },

  _getPromotionSelectionChoiceGroupKey(row) {
    if (!this._isPromotionSelectionChoiceRow(row)) {
      return "";
    }

    return String(row.groupId || "");
  },

  _getPromotionSelectionRowGiftKey(row) {
    if (!row || row.rowType !== "gift") {
      return "";
    }

    const productId = String(row.productId || "noProduct");
    if (this._isPromotionSelectionChoiceRow(row)) {
      return `${String(row.groupId || "")}_opt${String(row.optionIndex)}_${productId}`;
    }

    return `${String(row.groupId || row.promoId || "")}_${productId}`;
  },

  _getPromotionSelectionProductKey(row) {
    if (!row || typeof row !== "object") {
      return "";
    }

    const scopeSkus = Array.isArray(row.scopeSkus)
      ? row.scopeSkus.map((sku) => String(sku || "").trim().toLowerCase()).filter(Boolean)
      : [];
    if (scopeSkus.length > 0) {
      return `scope:${scopeSkus.sort().join(",")}`;
    }

    const sku = String(row.sku || "").trim().toLowerCase();
    if (sku !== "") {
      return `sku:${sku}`;
    }

    const productId = String(row.productId || "").trim();
    if (productId !== "" && productId !== "0") {
      return `product:${productId}`;
    }

    return "";
  },

  /**
   * Tìm shared gift pool mà một dòng quà tham gia.
   *
   * Các policy cũ như Type 2 chưa có metadata pool riêng; nếu trong bảng có
   * Type 14 dùng pool mặc định thì dòng quà cũ vẫn phải được tính vào pool đó,
   * giống với applySharedGiftPoolLimits() lúc dựng cart.
   */
  _getPromotionSelectionSharedGiftPool(row, rows = null) {
    if (!row || (row.rowType !== "gift" && row.rowType !== "lowest_gift_bundle")) {
      return null;
    }

    const sourceRows = Array.isArray(rows)
      ? rows
      : (Array.isArray(this.promotionSelectionRows) ? this.promotionSelectionRows : []);
    const ownKey = String(row.giftPoolKey || "").trim();
    const ownMode = String(row.giftPoolMode || "").toLowerCase();
    const ownMax = Math.max(0, Math.floor(Number(row.giftPoolMax || 0)));
    let pool = null;
    if (ownMode === "shared" && ownKey !== "" && ownMax > 0) {
      pool = { key: ownKey, max: ownMax };
    } else {
      const source = sourceRows.find((candidate) => (
        candidate &&
        (candidate.rowType === "gift" || candidate.rowType === "lowest_gift_bundle") &&
        String(candidate.giftPoolMode || "").toLowerCase() === "shared" &&
        String(candidate.giftPoolKey || "").trim() !== "" &&
        Number(candidate.giftPoolMax || 0) > 0
      ));
      if (source) {
        pool = {
          key: String(source.giftPoolKey).trim(),
          max: Math.max(0, Math.floor(Number(source.giftPoolMax || 0))),
        };
      }
    }
    if (!pool) {
      return null;
    }

    if (ownKey !== "" && ownKey !== pool.key) {
      return null;
    }

    // Khi nhiều policy cùng pool, giới hạn cấu hình còn phải bị kẹp theo
    // số suất lớn nhất mà một policy thực sự được hưởng trong giỏ. Ví dụ
    // max=2 nhưng mua 1 sản phẩm chỉ sinh 1 suất thì không thể tick 2 CTKM.
    const poolRows = sourceRows.filter((candidate) => {
      if (!candidate || (candidate.rowType !== "gift" && candidate.rowType !== "lowest_gift_bundle")) {
        return false;
      }
      const candidateKey = String(candidate.giftPoolKey || "").trim();
      return candidateKey === pool.key || candidateKey === "";
    });
    const dynamicMax = poolRows.reduce((max, candidate) => {
      const entitlement = Number(candidate.giftEntitlement || 0) || Number(candidate.giftQty || 0) || 0;
      return Math.max(max, Math.floor(entitlement));
    }, 0);
    if (dynamicMax > 0) {
      pool.max = Math.min(pool.max, dynamicMax);
    }

    return pool.max > 0 ? pool : null;
  },

  /**
   * Không cho chọn thêm policy quà khi số policy đã chọn đã dùng hết lượt
   * shared pool. Đây là lớp chặn ngay trong modal; lớp phân bổ cart/backend
   * vẫn giữ nguyên để bảo vệ trường hợp state cũ hoặc payload bị sửa tay.
   */
  _isPromotionSelectionGiftPoolFull(row, selectedLookup = null, rows = null) {
    const pool = this._getPromotionSelectionSharedGiftPool(row, rows);
    if (!pool) {
      return false;
    }

    /*
     * Không còn chặn theo gift_pool_max cố định. Việc quà nào còn được bao
     * nhiêu suất phụ thuộc vào phần hàng/giá trị còn lại và được allocator
     * quyết định sau khi tick; nếu một dòng về 0, sync sẽ tự bỏ tick dòng đó.
     */
    return false;

    /* Legacy fixed-pool check retained below only as historical context. */

    const sourceRows = Array.isArray(rows)
      ? rows
      : (Array.isArray(this.promotionSelectionRows) ? this.promotionSelectionRows : []);
    const lookup = selectedLookup || this.selectedPromotionRowKeys || {};
    const selectedPolicyIds = new Set();

    sourceRows.forEach((candidate) => {
      if (!candidate || !lookup[candidate.rowKey]) {
        return;
      }
      if (candidate.rowType !== "gift" && candidate.rowType !== "lowest_gift_bundle") {
        return;
      }

      const candidateKey = String(candidate.giftPoolKey || "").trim();
      if (candidateKey !== "" && candidateKey !== pool.key) {
        return;
      }

      const policyId = String(candidate.promoId || "").trim();
      if (policyId) {
        selectedPolicyIds.add(policyId);
      }
    });

    return selectedPolicyIds.size >= pool.max;
  },

  isPromotionSelectionRowDisabled(rowKey, selectedLookup = null, rows = null) {
    return this.getPromotionSelectionRowDisabledReason(rowKey, selectedLookup, rows) !== "";
  },

  /**
   * VÌ SAO dòng không tick được — "" nghĩa là tick được.
   *
   * Phải tách khỏi isPromotionSelectionRowDisabled() vì hai lý do chặn đòi hai
   * cách xử lý khác hẳn nhau: hết tồn thì phải chọn quà khác / nhập hàng, còn
   * trùng chương trình thì chỉ cần bỏ tick dòng kia. Báo nhầm lý do là thu ngân
   * đi sửa nhầm chỗ.
   *
   *   "out_of_stock" — quà hết tồn
   *   "conflict"     — trùng sản phẩm với dòng đã tick, không cho áp cùng lúc
   *   "gift_pool"    — đã đủ lượt quà chung của đơn
   */
  getPromotionSelectionRowDisabledReason(rowKey, selectedLookup = null, rows = null) {
    const sourceRows = Array.isArray(rows)
      ? rows
      : (Array.isArray(this.promotionSelectionRows) ? this.promotionSelectionRows : []);
    const lookup = selectedLookup || this.selectedPromotionRowKeys || {};
    const targetRow = sourceRows.find((row) => row.rowKey === rowKey);
    if (!targetRow) {
      return "";
    }

    if (this.isPromotionSelectionRowOutOfStock(targetRow)) {
      return "out_of_stock";
    }

    if (lookup[rowKey]) {
      return "";
    }

    if (this._isPromotionSelectionGiftPoolFull(targetRow, lookup, sourceRows)) {
      return "gift_pool";
    }

    const targetScopeSkus = Array.isArray(targetRow.scopeSkus)
      ? targetRow.scopeSkus.map((sku) => String(sku || "").trim().toLowerCase()).filter(Boolean)
      : [];
    const targetProductKey = this._getPromotionSelectionProductKey(targetRow);
    const targetIsOrderLevelGift =
      (targetRow.rowType === "gift" || targetRow.rowType === "lowest_gift_bundle") &&
      String(targetRow.giftScope || "").toLowerCase() === "order";
    if (!targetProductKey && targetScopeSkus.length === 0 && !targetIsOrderLevelGift) {
      return "";
    }

    const hasConflict = sourceRows.some((row) => {
      if (!row || !lookup[row.rowKey] || row.rowKey === rowKey) {
        return false;
      }

      // Một selling policy có thể sinh nhiều dòng cho nhiều sản phẩm trong
      // cùng giỏ. `scopeSkus` mô tả toàn bộ phạm vi của policy, nên các dòng
      // cùng policy thường giao nhau ở đây; đó không phải là lý do để khóa
      // dòng sản phẩm còn lại. Quy tắc allow_with_other_policies chỉ áp dụng
      // khi đang so các policy khác nhau.
      if (String(row.promoId ?? "") === String(targetRow.promoId ?? "")) {
        return false;
      }

      const rowIsOrderLevelGift =
        (row.rowType === "gift" || row.rowType === "lowest_gift_bundle") &&
        String(row.giftScope || "").toLowerCase() === "order";
      if (targetIsOrderLevelGift || rowIsOrderLevelGift) {
        return !(row.allowStack && targetRow.allowStack);
      }

      const rowScopeSkus = Array.isArray(row.scopeSkus)
        ? row.scopeSkus.map((sku) => String(sku || "").trim().toLowerCase()).filter(Boolean)
        : [];
      const rowProductKey = this._getPromotionSelectionProductKey(row);
      const hasScopeOverlap =
        targetScopeSkus.length > 0 &&
        rowScopeSkus.length > 0 &&
        targetScopeSkus.some((sku) => rowScopeSkus.includes(sku));

      if (!hasScopeOverlap && rowProductKey !== targetProductKey) {
        return false;
      }

      return !(row.allowStack && targetRow.allowStack);
    });

    return hasConflict ? "conflict" : "";
  },

  /**
   * Trạng thái khóa dùng riêng cho giao diện modal.
   *
   * Bộ phân bổ quà vẫn là nơi quyết định cuối cùng sau khi nhân viên tick.
   * Tuy nhiên khi shared pool đã dùng hết số suất hiện có, dòng còn lại cần
   * chuyển xám ngay để giao diện phản ánh đúng việc không thể chọn thêm.
   * Hàm này không can thiệp vào normalize/toggle, chỉ bổ sung tín hiệu hiển thị.
   */
  getPromotionSelectionRowVisualDisabledReason(row, selectedLookup = null, rows = null) {
    if (!row || typeof row !== "object") {
      return "";
    }

    const sourceRows = Array.isArray(rows)
      ? rows
      : (Array.isArray(this.promotionSelectionRows) ? this.promotionSelectionRows : []);
    const lookup = selectedLookup || this.selectedPromotionRowKeys || {};
    const stateReason = this.getPromotionSelectionRowDisabledReason(
      row.rowKey,
      lookup,
      sourceRows,
    );
    if (stateReason !== "" || lookup[row.rowKey]) {
      return stateReason;
    }

    const pool = this._getPromotionSelectionSharedGiftPool(row, sourceRows);
    if (!pool) {
      return "";
    }

    const selectedPolicyIds = new Set();
    sourceRows.forEach((candidate) => {
      if (!candidate || !lookup[candidate.rowKey]) {
        return;
      }

      const candidateKey = String(candidate.giftPoolKey || "").trim();
      if (candidateKey !== "" && candidateKey !== pool.key) {
        return;
      }

      const policyId = String(candidate.promoId || "").trim();
      if (policyId) {
        selectedPolicyIds.add(policyId);
      }
    });

    return selectedPolicyIds.size >= pool.max ? "gift_pool" : "";
  },

  normalizeSelectedPromotionRowKeys(selectedLookup = null, rows = null) {
    const sourceRows = Array.isArray(rows)
      ? rows
      : (Array.isArray(this.promotionSelectionRows) ? this.promotionSelectionRows : []);
    const sourceLookup = selectedLookup || this.selectedPromotionRowKeys || {};
    const normalized = {};
    const selectedChoiceGroups = new Set();

    sourceRows.forEach((row) => {
      if (!row || !sourceLookup[row.rowKey]) {
        return;
      }

      if (this.isPromotionSelectionRowOutOfStock(row)) {
        return;
      }

      const choiceGroupKey = this._getPromotionSelectionChoiceGroupKey(row);
      if (choiceGroupKey && selectedChoiceGroups.has(choiceGroupKey)) {
        return;
      }

      if (!this.isPromotionSelectionRowDisabled(row.rowKey, normalized, sourceRows)) {
        normalized[row.rowKey] = 1;
        if (choiceGroupKey) {
          selectedChoiceGroups.add(choiceGroupKey);
        }
      }
    });

    return normalized;
  },

  /**
   * Tự áp dụng policy đổi giá khi một SKU trong giỏ chỉ có đúng một policy
   * đổi giá phù hợp. Không dùng _getPromotionSelectionProductKey() ở đây vì
   * scopeSkus của fixed_price có thể chứa nhiều SKU; mỗi dòng giảm giá phải
   * được xét độc lập theo SKU thực tế.
   */
  autoSelectSinglePricePromotionRows(rows = null, selectedLookup = null) {
    const sourceRows = Array.isArray(rows)
      ? rows
      : (Array.isArray(this.promotionSelectionRows) ? this.promotionSelectionRows : []);
    const currentSelections = { ...(selectedLookup || this.selectedPromotionRowKeys || {}) };
    const priceRows = sourceRows.filter((row) => (
      row &&
      row.rowType === "discount" &&
      ["fixed_price", "percent_discount", "batch_price"].includes(String(row.promoType || ""))
    ));

    const rowsByProduct = new Map();
    priceRows.forEach((row) => {
      const sku = String(row.sku || "").trim().toLowerCase();
      const productId = String(row.productId || "").trim();
      const productKey = sku ? `sku:${sku}` : (productId ? `product:${productId}` : "");
      if (!productKey) {
        return;
      }

      if (!rowsByProduct.has(productKey)) {
        rowsByProduct.set(productKey, []);
      }
      rowsByProduct.get(productKey).push(row);
    });

    rowsByProduct.forEach((productRows) => {
      if (productRows.some((row) => currentSelections[row.rowKey])) {
        return;
      }

      const rowsByPromo = new Map();
      productRows.forEach((row) => {
        const promoId = String(row.promoId || "").trim();
        if (!promoId) {
          return;
        }
        if (!rowsByPromo.has(promoId)) {
          rowsByPromo.set(promoId, []);
        }
        rowsByPromo.get(promoId).push(row);
      });
      if (rowsByPromo.size === 0) {
        return;
      }

      // Backend trả id tăng dần theo thời điểm tạo policy; id lớn hơn là
      // policy mới hơn. Nếu dữ liệu cũ có id không phải số thì dùng thứ tự
      // xuất hiện trong response làm fallback.
      const newestPromoId = Array.from(rowsByPromo.keys()).reduce((latestId, promoId) => {
        const latestNumber = Number(latestId);
        const currentNumber = Number(promoId);
        if (Number.isFinite(currentNumber) && Number.isFinite(latestNumber)) {
          return currentNumber > latestNumber ? promoId : latestId;
        }
        return promoId;
      });

      (rowsByPromo.get(newestPromoId) || []).forEach((row) => {
        if (currentSelections[row.rowKey]) {
          return;
        }

        // Không tự giành dòng hàng đang bị khóa bởi một policy đã được chọn.
        if (this.getPromotionSelectionRowDisabledReason(row.rowKey, currentSelections, sourceRows) !== "") {
          return;
        }

        currentSelections[row.rowKey] = 1;
      });
    });

    return this.normalizeSelectedPromotionRowKeys(currentSelections, sourceRows);
  },

  getEffectiveGiftProducts() {
    return this.getGiftProducts().filter((gift) => {
      if (!gift || gift.needsChoice) {
        return false;
      }

      return Number(gift.quantity || gift.qty || 0) > 0;
    });
  },

  _promotionSelectionRowMatchesGift(row, gift) {
    if (!row || !gift || row.rowType !== "gift") {
      return false;
    }

    const rowProductId = String(row.productId || "");
    const giftProductId = String(gift.productId || "");
    if (!rowProductId || !giftProductId || rowProductId !== giftProductId) {
      return false;
    }

    const rowGroupId = String(row.groupId || "");
    const rowOptionIndex =
      row.optionIndex === null || row.optionIndex === undefined
        ? null
        : String(row.optionIndex);
    const giftPromoId = String(gift.promoId || "");
    const giftParentPromoId = String(gift.parentPromoId || "");
    const giftOptionIndex =
      gift.optionIndex === null || gift.optionIndex === undefined
        ? null
        : String(gift.optionIndex);

    if (rowOptionIndex !== null || giftOptionIndex !== null) {
      return (
        rowGroupId === giftParentPromoId &&
        rowOptionIndex !== null &&
        giftOptionIndex !== null &&
        rowOptionIndex === giftOptionIndex
      );
    }

    return rowGroupId === giftPromoId;
  },

  promotionHasSelectedGift(promo, giftProducts = null) {
    const promoId = String(promo?.id ?? "");
    if (!promoId) {
      return false;
    }

    const effectiveGiftProducts = Array.isArray(giftProducts)
      ? giftProducts
      : this.getEffectiveGiftProducts();

    return effectiveGiftProducts.some((gift) => {
      const promoKeys = [
        String(gift?.promoId ?? ""),
        String(gift?.parentPromoId ?? ""),
      ].filter(Boolean);

      return promoKeys.some(
        (giftPromoId) =>
          giftPromoId === promoId || giftPromoId.startsWith(`${promoId}_`),
      );
    });
  },

  extractPromotionSkuScope(promo) {
    const result =
      promo?.calculated_result && typeof promo.calculated_result === "object"
        ? promo.calculated_result
        : {};
    const skuSet = new Set();
    const collect = (values) => {
      for (const rawValue of Array.isArray(values) ? values : [values]) {
        const sku = String(rawValue || "").trim();
        if (sku) {
          skuSet.add(sku);
        }
      }
    };

    collect(result.selected_scope_skus);
    if (skuSet.size > 0) {
      return Array.from(skuSet);
    }

    collect(result.buy_skus);
    collect(result.matched_skus);
    collect(result.buy_sku);

    return Array.from(skuSet);
  },

  promotionsConflictBySku(leftPromo, rightPromo) {
    // Type 14 (order total gift) áp dụng ở cấp toàn đơn, không có SKU mua
    // riêng để giao nhau. Nếu một trong hai promotion là order-level thì
    // phải coi là xung đột với promotion còn lại khi không cho stack.
    if (this.promotionIsOrderLevelGift(leftPromo) || this.promotionIsOrderLevelGift(rightPromo)) {
      return true;
    }

    const leftSkus = this.extractPromotionSkuScope(leftPromo);
    const rightSkus = this.extractPromotionSkuScope(rightPromo);

    if (!leftSkus.length || !rightSkus.length) {
      return false;
    }

    const rightLookup = new Set(rightSkus);
    return leftSkus.some((sku) => rightLookup.has(sku));
  },

  promotionIsOrderLevelGift(promo) {
    const type = String(promo?.type || "").toLowerCase();
    const scope = String(
      promo?.gift_scope || promo?.giftScope || promo?.calculated_result?.gift_scope || "",
    ).toLowerCase();
    return type === "order_total_gift" || scope === "order";
  },

  promotionAllowsStacking(promo) {
    return !!(
      promo?.allow_with_other_policies ||
      promo?.allowWithOtherPolicies ||
      promo?.calculated_result?.allow_with_other_policies
    );
  },

  getEffectiveAppliedPromotions(promotions = null, giftProducts = null) {
    const sourcePromotions = Array.isArray(promotions)
      ? promotions
      : this.appliedPromotions;
    const effectiveGiftProducts = Array.isArray(giftProducts)
      ? giftProducts
      : this.getEffectiveGiftProducts();
    const selectedGiftPromotions = sourcePromotions.filter((promo) =>
      this.promotionHasSelectedGift(promo, effectiveGiftProducts),
    );

    return sourcePromotions.map((promo) => {
      if (!promo || typeof promo !== "object") {
        return promo;
      }

      const hasSelectedGift = this.promotionHasSelectedGift(
        promo,
        effectiveGiftProducts,
      );
      const conflictsWithSelectedGift = selectedGiftPromotions.some(
        (giftPromo) =>
          String(giftPromo?.id ?? "") !== String(promo?.id ?? "") &&
          !(
            this.promotionAllowsStacking(giftPromo) &&
            this.promotionAllowsStacking(promo)
          ) &&
          this.promotionsConflictBySku(giftPromo, promo),
      );

      if (!hasSelectedGift && !conflictsWithSelectedGift) {
        return promo;
      }

      const calculatedResult =
        promo.calculated_result && typeof promo.calculated_result === "object"
          ? { ...promo.calculated_result }
          : {};

      if (!Number(calculatedResult.discount_amount || 0)) {
        return promo;
      }

      calculatedResult.discount_amount = 0;

      return {
        ...promo,
        calculated_result: calculatedResult,
        giftDiscountResolved: true,
      };
    });
  },

  calculatePromotionDiscountTotal(promotions = []) {
    let total = 0;
    const effectivePromotions = this.getEffectiveAppliedPromotions(promotions);

    for (const promo of effectivePromotions) {
      if (promo.type === "loyalty_points") {
        continue;
      }

      const result = promo.calculated_result;
      if (result?.discount_amount) {
        // Làm tròn TỪNG chương trình, đúng bằng cách getPromotionDiscountMapBySku()
        // chia tiền về từng dòng hàng. Nhờ vậy "Chiết khấu" ở khối tổng luôn
        // bằng đúng tổng cột CK(VNĐ), không bao giờ lệch.
        //
        // Trước đây dùng Math.floor cho cả tổng: chiết khấu 19.999,98 bị cắt
        // thành 19.999, tổng phải thu thành 200.001đ — lẻ 1đ không thu được
        // bằng tiền mặt, và đúng là lỗi các chị ở shop báo lên.
        total += Math.round(parseFloat(result.discount_amount) || 0);
      }
    }

    return Math.max(0, total);
  },

  getCouponDiscountTotal(promotions = []) {
    return this.calculatePromotionDiscountTotal(
      (promotions || []).filter((promo) => promo?.appliedViaCoupon),
    );
  },

  /**
   * Kiểm tra các promotion áp dụng được cho cart hiện tại
   * Debounce 200ms để gộp nhiều thay đổi liên tiếp (ví dụ: thêm nhiều HSD child cùng lúc)
   */
  checkPromotions() {
    clearTimeout(window.__tgs_check_promos);
    this.isPromotionCheckQueued = true;
    window.__tgs_check_promos = setTimeout(() => {
      this._doCheckPromotions();
    }, 200);
  },

  /**
   * HỎI LẠI SERVER NGAY LẬP TỨC — không qua debounce 200ms.
   *
   * checkPromotions() chỉ chạy khi GIỎ đổi, nên tồn của hàng tặng (mã Z…) đứng
   * im theo lần hỏi đầu tiên: quản trị vừa nhập kho thêm quà mà bấm mở lại
   * bảng khuyến mãi vẫn thấy "hết tồn", phải xoá dòng trong giỏ rồi thêm lại
   * mới ăn. Chương trình khuyến mãi cũng vậy — có thể vừa bật/tắt ở web quản
   * trị. Nên mỗi lần MỞ bảng khuyến mãi là hỏi lại từ đầu.
   *
   * Trả về Promise để chỗ nào cần chắc chắn (chốt đơn) thì await được.
   */
  async refreshPromotionsNow(options = {}) {
    const keepAcknowledged = options.keepAcknowledged === true;
    const wasAcknowledged = this.compactPromoAcknowledged === true;

    clearTimeout(window.__tgs_check_promos);
    this.isPromotionCheckQueued = false;

    await this._doCheckPromotions();

    /*
     * Giữ nguyên dấu "đã xem khuyến mãi".
     *
     * _doCheckPromotions() bật lại cờ này thành false mỗi khi còn dòng khuyến
     * mãi — đúng cho lần đầu, nhưng ở đây nhân viên ĐANG mở bảng ra xem. Không
     * giữ thì đóng bảng bấm Thanh toán là nó lại bung bảng ra lần nữa.
     */
    if (keepAcknowledged && wasAcknowledged) {
      this.compactPromoAcknowledged = true;
      if (typeof this.syncPromotionStateToTab === "function") {
        this.syncPromotionStateToTab();
      }
    }
  },

  async _doCheckPromotions() {
    this.isPromotionCheckQueued = false;
    const tab = this.getCurrentTab();
    const tabId = tab?.id ?? this.activeTabId;

    const saleCartItems = this.getPromotionEligibleCartItems(tab?.cart || []);

    if (!tab || saleCartItems.length === 0) {
      this.isCheckingPromotions = false;
      this.availablePromotions = [];
      this.appliedPromotions = [];
      this.promotionSelectionRows = [];
      this.selectedPromotionRowKeys = {};
      this.promotionPickerOpen = false;
      this.compactPromoAcknowledged = true;
      this.totalDiscount = 0;
      this.syncPromotionStateToTab(tab);
      if (typeof this.queueCartStateSave === "function") {
        this.queueCartStateSave();
      }
      return;
    }

    // Hủy request cũ nếu còn đang chạy
    if (window.__tgs_check_promos_abort) {
      window.__tgs_check_promos_abort.abort();
    }
    window.__tgs_check_promos_abort = new AbortController();

    this.isCheckingPromotions = true;

    const formData = new FormData();
    formData.append("action", "tgs_pos_check_promotions");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");
    formData.append("cart_items", JSON.stringify(saleCartItems));
    formData.append("cart_total", this.getTotalPrice()); // dùng tổng GỐC (trước giảm giá) để tránh circular dependency
    formData.append(
      "extra_discount_total",
      this.getCouponDiscountTotal(this.appliedPromotions),
    );
    formData.append("customer_id", this.selectedCustomer?.tgs_person_id || 0);

    try {
      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        {
          method: "POST",
          body: formData,
          signal: window.__tgs_check_promos_abort.signal,
        },
      );
      const data = await response.json();

      if (data.success) {
        const nextAvailablePromotions = data.data.promotions || [];
        if (typeof this.fetchSaleUnitConfigsBySkus === "function") {
          await this.fetchSaleUnitConfigsBySkus(
            this._collectPromotionSelectionSkus(nextAvailablePromotions),
          );
        }

        if (this.activeTabId !== tabId) {
          const targetTab = this.orderTabs.find((item) => item.id === tabId);
          if (!targetTab) {
            return;
          }

          const targetState = this.ensureTabPromotionState(targetTab);
          const couponPromotions = (targetState.appliedPromotions || []).filter(
            (promo) => promo.appliedViaCoupon,
          );
          const nextSelectionRows = this.buildPromotionSelectionRows(nextAvailablePromotions);
          const allowedRowKeys = new Set(nextSelectionRows.map((row) => row.rowKey));
          const preservedSelections = {};
          Object.keys(targetState.selectedPromotionRowKeys || {}).forEach((rowKey) => {
            if (allowedRowKeys.has(rowKey)) {
              preservedSelections[rowKey] = 1;
            }
          });
          const autoSelectedSelections = this.autoSelectSinglePricePromotionRows(
            nextSelectionRows,
            preservedSelections,
          );
          const normalizedSelections = this.normalizeSelectedPromotionRowKeys(
            autoSelectedSelections,
            nextSelectionRows,
          );

          const shouldKeepPickerOpen =
            nextSelectionRows.length > 0 &&
            (
              targetState.promotionPickerOpen === true ||
              (targetState.promotionSelectionRows || []).length > 0 ||
              Object.keys(normalizedSelections).length === 0
            );
          this.refreshPromotionSelectionRowStates(nextSelectionRows, normalizedSelections);
          targetTab.promotionState = this.clonePromotionState({
            ...targetState,
            availablePromotions: nextAvailablePromotions,
            promotionSelectionRows: nextSelectionRows,
            selectedPromotionRowKeys: normalizedSelections,
            compactPromoAcknowledged: nextSelectionRows.length === 0 ? true : false,
            appliedPromotions: couponPromotions,
            totalDiscount: this.calculatePromotionDiscountTotal(couponPromotions),
            promotionPickerOpen: shouldKeepPickerOpen,
          });
          return;
        }

        const previousSelectionRows = Array.isArray(this.promotionSelectionRows)
          ? this.promotionSelectionRows
          : [];
        const wasPickerOpen = this.promotionPickerOpen === true;
        this.availablePromotions = nextAvailablePromotions;
        this.promotionSelectionRows = this.buildPromotionSelectionRows(nextAvailablePromotions);
        const allowedRowKeys = new Set(this.promotionSelectionRows.map((row) => row.rowKey));
        const nextSelections = {};
        Object.keys(this.selectedPromotionRowKeys || {}).forEach((rowKey) => {
          if (allowedRowKeys.has(rowKey)) {
            nextSelections[rowKey] = 1;
          }
        });
        this.selectedPromotionRowKeys = this.autoSelectSinglePricePromotionRows(
          this.promotionSelectionRows,
          nextSelections,
        );
        this.selectedPromotionRowKeys = this.normalizeSelectedPromotionRowKeys(
          this.selectedPromotionRowKeys,
          this.promotionSelectionRows,
        );
        this.refreshPromotionSelectionRowStates(this.promotionSelectionRows, this.selectedPromotionRowKeys);
        this.promotionPickerOpen =
          this.promotionSelectionRows.length > 0 &&
          (
            wasPickerOpen ||
            previousSelectionRows.length > 0 ||
            Object.keys(this.selectedPromotionRowKeys || {}).length === 0
          );
        this.compactPromoAcknowledged = this.promotionSelectionRows.length === 0;
        this.syncAppliedPromotionsFromSelections();
        this.syncPromotionStateToTab(tab);
      }
    } catch (err) {
      if (err.name === 'AbortError') return; // Request bị hủy do có request mới hơn
    } finally {
      this.isCheckingPromotions = false;
      if (typeof this.queueCartStateSave === "function") {
        this.queueCartStateSave();
      }
    }
  },

  applyAllPromotions() {
    const couponPromoIds = this.appliedPromotions
      .filter((p) => p.appliedViaCoupon)
      .map((p) => p.id);

    const autoPromotions = this.availablePromotions.filter(
      (p) => !couponPromoIds.includes(p.id),
    );

    const couponPromotions = this.appliedPromotions.filter(
      (p) => p.appliedViaCoupon,
    );
    this.appliedPromotions = [...couponPromotions, ...autoPromotions];

    // Reset gift lot / HSD selections when the required quantity has increased
    // so the cashier is prompted to re-select the correct amount.
    this._syncGiftLotsToNewQuantities();
    this.syncPromotionGiftCartItems();

    this.calculateTotalDiscount();
  },

  _clonePromotionForSelection(promo) {
    return JSON.parse(JSON.stringify(promo || {}));
  },

  /**
   * A composite is still one selectable policy. This projection only lets the
   * existing row/gift renderers consume every internal engine result; all rows
   * retain the same policy id/code/name, so stacking and selection stay at the
   * policy boundary.
   */
  _expandCompositePromotions(promotions = []) {
    if (window.tgsHtsoftPolicyCompositeEnabled !== true) {
      return Array.isArray(promotions) ? promotions : [];
    }
    return (Array.isArray(promotions) ? promotions : []).flatMap((promo) => {
      const components = promo?.type === "composite" && Array.isArray(promo?.calculated_result?.components)
        ? promo.calculated_result.components
        : [];
      if (!components.length) return [promo];
      return components.map((component, componentIndex) => ({
        ...promo,
        type: component?.type || "discount",
        calculated_result: component?.calculated_result || {},
        componentKey: String(component?.key || `component_${componentIndex}`),
        parentType: "composite",
      }));
    });
  },

  _buildAppliedPromotionsFromSelections() {
    this.giftOptionQtys = {};
    const couponPromotions = (this.appliedPromotions || []).filter(
      (promo) => promo?.appliedViaCoupon,
    );
    const selectedRows = this.getPromotionSelectionRows().filter((row) => row.selected);
    const selectedPromoIds = Array.from(new Set(selectedRows.map((row) => String(row.promoId || "")).filter(Boolean)));
    const nextAppliedPromotions = [...couponPromotions];

    selectedPromoIds.forEach((promoId) => {
      const sourcePromo = (this.availablePromotions || []).find(
        (promo) => String(promo?.id || "") === promoId,
      );
      if (!sourcePromo) {
        return;
      }

      const clonedPromo = this._clonePromotionForSelection(sourcePromo);
      if (clonedPromo?.type === "buy_any_lowest_gift" && clonedPromo?.calculated_result) {
        clonedPromo.calculated_result.selection_confirmed = true;
      }
      if (clonedPromo?.type === "buy_x_get_y" && clonedPromo?.calculated_result) {
        const selectedPromoRows = selectedRows.filter(
          (row) => String(row.promoId || "") === promoId,
        );
        const result = clonedPromo.calculated_result;
        result.selected_scope_skus = Array.from(
          new Set(
            selectedPromoRows
              .flatMap((row) => (Array.isArray(row?.scopeSkus) ? row.scopeSkus : []))
              .map((sku) => String(sku || "").trim())
              .filter(Boolean),
          ),
        );
        const selectedGroupRows = {};
        selectedPromoRows.forEach((row) => {
          selectedGroupRows[String(row.groupId || "")] = selectedGroupRows[String(row.groupId || "")] || [];
          selectedGroupRows[String(row.groupId || "")].push(row);
        });

        const baseGroupId = String(clonedPromo.id);
        if (result.free_items > 0 && result.free_product_id) {
          const hasBaseFixedSelection = (selectedGroupRows[baseGroupId] || []).some(
            (row) => row.rowType === "gift" && row.optionIndex === null,
          );
          if (!hasBaseFixedSelection) {
            result.free_items = 0;
          }
        }
        if (Array.isArray(result.gift_options)) {
          const selectedOptionRow = (selectedGroupRows[baseGroupId] || []).find(
            (row) => row.optionIndex !== null && row.optionIndex !== undefined,
          );
          const times = Math.max(0, parseInt(result.times, 10) || 0);
          this.giftOptionQtys[baseGroupId] = new Array(result.gift_options.length).fill(0);
          if (selectedOptionRow) {
            this.giftOptionQtys[baseGroupId][selectedOptionRow.optionIndex] = times;
          } else {
            result.times = 0;
          }
        }

        if (Array.isArray(result.extra_gifts)) {
          result.extra_gifts = result.extra_gifts.map((extraGift, extraIndex) => {
            const groupId = `${clonedPromo.id}_eg${extraIndex}`;
            const nextExtraGift = { ...extraGift };
            const selectedExtraRows = selectedGroupRows[groupId] || [];

            if (nextExtraGift.free_items > 0 && nextExtraGift.free_product_id) {
              const hasSelectedFixedGift = selectedExtraRows.some(
                (row) => row.rowType === "gift" && row.optionIndex === null,
              );
              if (!hasSelectedFixedGift) {
                nextExtraGift.free_items = 0;
              }
            }

            if (Array.isArray(nextExtraGift.gift_options)) {
              const selectedOptionRow = selectedExtraRows.find(
                (row) => row.optionIndex !== null && row.optionIndex !== undefined,
              );
              const times = Math.max(0, parseInt(nextExtraGift.times, 10) || 0);
              this.giftOptionQtys[groupId] = new Array(nextExtraGift.gift_options.length).fill(0);
              if (selectedOptionRow) {
                this.giftOptionQtys[groupId][selectedOptionRow.optionIndex] = times;
              } else {
                nextExtraGift.times = 0;
              }
            }

            return nextExtraGift;
          });
        }
      }
      nextAppliedPromotions.push(clonedPromo);
    });

    return nextAppliedPromotions;
  },

  syncAppliedPromotionsFromSelections() {
    this.appliedPromotions = this._buildAppliedPromotionsFromSelections();
    const selectedRows = this.getPromotionSelectionRows().filter((row) => row.selected);
    const nextManualGiftEnabled = { ...(this.manualGiftEnabled || {}) };
    this.getGiftProducts().forEach((gift) => {
      if (!gift?.isManualGift) {
        return;
      }
      const key = this._manualGiftKey(gift);
      const isSelected = selectedRows.some((row) =>
        this._promotionSelectionRowMatchesGift(row, gift),
      );
      nextManualGiftEnabled[key] = isSelected;

      /*
       * MẶC ĐỊNH LÀ TẶNG TỐI ĐA.
       *
       * Không ai chọn quà rồi lại muốn tặng ít hơn mức được phép; giảm chỉ xảy
       * ra khi ra quầy nhìn hàng thực tế không đủ. Nên mỗi lần khuyến mãi thay
       * đổi (khách mua thêm, suất tăng lên) thì kéo thẳng về mức mới.
       *
       * Trừ suất nào nhân viên ĐÃ TỰ SỬA — con số đó là quyết định của người
       * đứng quầy, không được ghi đè.
       */
      const touched = !!(this.manualGiftQtyTouched || {})[key];
      if (isSelected && !touched) {
        this.manualGiftQty = {
          ...(this.manualGiftQty || {}),
          [key]: gift.suggestedQty ?? gift.quantity ?? 1,
        };
      }
    });
    this.manualGiftEnabled = nextManualGiftEnabled;
    this._syncGiftLotsToNewQuantities();
    this.syncPromotionGiftCartItems();
    this.calculateTotalDiscount();
    this.syncPromotionStateToTab();
  },

  togglePromotionSelectionRow(rowKey) {
    const blockedReason = this.getPromotionSelectionRowDisabledReason(rowKey);
    if (blockedReason !== "") {
      const blockedRow = (this.promotionSelectionRows || []).find(
        (candidate) => candidate.rowKey === rowKey,
      );
      // Cảnh báo phải nằm NGAY trong modal khuyến mãi: toast góc màn hình bị
      // chính modal che, thu ngân bấm mãi mà không hiểu vì sao không tick được.
      this.setPromotionSelectionNotice(blockedRow, "blocked", blockedReason);

      // Bảng khuyến mãi ở giao diện cũ không có dải cảnh báo này → vẫn cần toast
      if (!this.showCompactPromotionModal && typeof this.showToast === "function") {
        this.showToast("warning", this.getPromotionSelectionNoticeDetail());
      }
      return;
    }

    const next = { ...(this.selectedPromotionRowKeys || {}) };
    const row = (this.promotionSelectionRows || []).find((candidate) => candidate.rowKey === rowKey);
    const wasSelected = !!next[rowKey];
    if (wasSelected) {
      delete next[rowKey];
    } else {
      if (this._isPromotionSelectionChoiceRow(row)) {
        (this.promotionSelectionRows || []).forEach((candidate) => {
          if (
            this._isPromotionSelectionChoiceRow(candidate) &&
            String(candidate?.groupId || "") === String(row.groupId || "")
          ) {
            delete next[candidate.rowKey];
          }
        });
      }
      next[rowKey] = 1;
    }
    this.selectedPromotionRowKeys = this.normalizeSelectedPromotionRowKeys(next);
    this.refreshPromotionSelectionRowStates(this.promotionSelectionRows, this.selectedPromotionRowKeys);
    this.setPromotionSelectionNotice(row, wasSelected ? "removed" : "applied");

    // Ô tick phải đổi màu NGAY. Phần tính lại khuyến mãi + dựng lại dòng quà
    // trong giỏ nặng hơn nhiều, để nguyên trong handler thì trình duyệt chỉ vẽ
    // lại sau khi chạy xong — thu ngân thấy như "bấm mãi mới ăn" nên bấm tiếp,
    // hoá ra tick rồi lại bỏ tick.
    this._schedulePromotionSelectionSync();
  },

  _schedulePromotionSelectionSync() {
    if (window.__tgs_promo_selection_sync) {
      clearTimeout(window.__tgs_promo_selection_sync);
    }

    window.__tgs_promo_selection_sync = setTimeout(() => {
      window.__tgs_promo_selection_sync = null;
      this._applyPromotionSelectionSync();
    }, 0);
  },

  _cancelPromotionSelectionSync() {
    if (!window.__tgs_promo_selection_sync) {
      return false;
    }

    clearTimeout(window.__tgs_promo_selection_sync);
    window.__tgs_promo_selection_sync = null;
    return true;
  },

  /**
   * Chốt phần tính toán còn treo. Gọi trước mọi việc đọc kết quả khuyến mãi
   * (đóng modal, thanh toán) để không bao giờ chốt đơn theo state cũ.
   */
  flushPromotionSelectionSync() {
    if (this._cancelPromotionSelectionSync()) {
      this._applyPromotionSelectionSync();
    }
  },

  _applyPromotionSelectionSync() {
    this.syncAppliedPromotionsFromSelections();
    this.promotionPickerOpen = (this.promotionSelectionRows || []).length > 0;
    this.togglePromotionDetails(true);
  },

  /**
   * Bảng khuyến mãi có hàng chục mã na ná nhau, tick xong dòng chìm giữa bảng
   * là không biết đã ăn hay chưa. Ghi lại thao tác vừa rồi để hiện dải thông
   * báo ngay đầu modal — nhất là khi BỎ tick, vì lúc đó quà bị gỡ khỏi giỏ.
   */
  setPromotionSelectionNotice(row, action, blockedReason = "") {
    if (!row || typeof row !== "object") {
      this.promotionSelectionNotice = null;
      return;
    }

    const isGift = String(row.rowType || "") === "gift";
    const qty = Number(row.giftQty || 0);
    const unitName = String(row.unitName || "").trim();

    this.promotionSelectionNotice = {
      action,
      blockedReason,
      stockText: isGift
        ? this.formatNumber(this.getPromotionSelectionRowDisplayStock(row))
        : "",
      rowKey: row.rowKey,
      isGift,
      sku: String(row.sku || ""),
      productName: String(row.productName || ""),
      qtyText: qty > 0 ? `${this.formatNumber(qty)}${unitName ? " " + unitName : ""}` : "",
      promoPriceText:
        row.promoPrice === "" || row.promoPrice === null || row.promoPrice === undefined
          ? ""
          : this.formatPrice(row.promoPrice),
      listPriceText: Number(row.listPrice || 0) > 0 ? this.formatPrice(row.listPrice) : "",
    };
  },

  dismissPromotionSelectionNotice() {
    this.promotionSelectionNotice = null;
  },

  /** Bỏ nhầm thì tick lại được ngay tại dải cảnh báo, khỏi dò lại giữa bảng. */
  undoPromotionSelectionNotice() {
    const rowKey = this.promotionSelectionNotice?.rowKey;
    if (!rowKey) {
      return;
    }

    this.togglePromotionSelectionRow(rowKey);
  },

  getPromotionSelectionNoticeTitle() {
    const notice = this.promotionSelectionNotice;
    if (!notice) {
      return "";
    }

    if (notice.action === "blocked") {
      if (notice.blockedReason === "out_of_stock") {
        return "Hết tồn — không tặng được";
      }
      if (notice.blockedReason === "gift_pool") {
        return "Đã đủ lượt quà theo giá trị đơn";
      }
      return "Trùng khuyến mãi — không chọn được";
    }

    if (notice.action === "removed") {
      return notice.isGift ? "ĐÃ BỎ quà tặng" : "ĐÃ BỎ giá khuyến mãi";
    }

    return notice.isGift ? "Đã áp dụng quà tặng" : "Đã áp dụng giá khuyến mãi";
  },

  getPromotionSelectionNoticeDetail() {
    const notice = this.promotionSelectionNotice;
    if (!notice) {
      return "";
    }

    const label = [notice.sku, notice.productName].filter(Boolean).join(" · ");

    if (notice.action === "blocked") {
      if (notice.blockedReason === "out_of_stock") {
        return `${label} — kho đang còn ${notice.stockText || 0}, không đủ để xuất quà. Chọn mã quà khác trong danh sách (dòng nào SL tồn > 0) hoặc nhập thêm hàng rồi mở lại.`;
      }

      if (notice.blockedReason === "gift_pool") {
        return `${label} — đơn hiện tại đã đủ số lượt quà được phép. Muốn chọn thêm chương trình quà, cần tăng số lượng hoặc giá trị đơn đạt thêm lượt.`;
      }

      return `${label} — trùng sản phẩm với khuyến mãi đã tick và hai chương trình không cho áp dụng cùng lúc. Bỏ tick dòng kia trước.`;
    }

    if (notice.isGift) {
      const qtyPart = notice.qtyText ? ` (${notice.qtyText})` : "";
      return notice.action === "removed"
        ? `${label}${qtyPart} — dòng quà đã bị xóa khỏi giỏ, khách KHÔNG còn được tặng. Bấm "Chọn lại" nếu bỏ nhầm.`
        : `${label}${qtyPart} — đã thêm vào giỏ với đơn giá 0đ. Kiểm tra dòng nền xanh trong giỏ hàng.`;
    }

    const pricePart = notice.promoPriceText
      ? ` — giá KM ${notice.promoPriceText}${notice.listPriceText ? ` (giá bán lẻ ${notice.listPriceText})` : ""}`
      : "";

    return notice.action === "removed"
      ? `${label} — giỏ hàng quay lại giá bán lẻ${notice.listPriceText ? ` ${notice.listPriceText}` : ""}.`
      : `${label}${pricePart}. Xem lại cột CK(VNĐ) và Thành tiền trong giỏ.`;
  },

  /**
   * Nhãn phân loại đọc là biết ngay: "TẶNG 2" hay "GIẢM 30%". Trong bảng vài
   * chục dòng, phân biệt quà với giảm giá bằng con số cụ thể nhanh hơn nhiều
   * so với dò từng cột giá.
   */
  getPromotionSelectionRowTypeLabel(row) {
    if (String(row?.rowType || "") === "gift" || String(row?.rowType || "") === "lowest_gift_bundle") {
      const qty = Number(row?.giftQty || 0);
      return qty > 0 ? `TẶNG ${this.formatNumber(qty)}` : "TẶNG";
    }

    const listPrice = Number(row?.listPrice || row?.retailPrice || 0);
    const promoPrice =
      row?.promoPrice === "" || row?.promoPrice === null || row?.promoPrice === undefined
        ? null
        : Number(row.promoPrice);

    if (listPrice > 0 && promoPrice !== null && promoPrice < listPrice) {
      const percent = Math.round(((listPrice - promoPrice) / listPrice) * 100);
      if (percent > 0) {
        return `GIẢM ${percent}%`;
      }
    }

    return "GIÁ KM";
  },

  confirmPromotionSelections() {
    this._cancelPromotionSelectionSync();
    this.refreshPromotionSelectionRowStates(this.promotionSelectionRows, this.selectedPromotionRowKeys);
    this._applyPromotionSelectionSync();
  },

  cancelPromotionSelections() {
    this._cancelPromotionSelectionSync();
    this.promotionSelectionNotice = null;
    this.selectedPromotionRowKeys = {};
    this.refreshPromotionSelectionRowStates(this.promotionSelectionRows, this.selectedPromotionRowKeys);
    this.syncAppliedPromotionsFromSelections();
    this.promotionPickerOpen = false;
    this.togglePromotionDetails(false);
  },

  /**
   * After promotions recalculate, clear giftProductLots / giftHsdSelections
   * entries whose stored count is less than the newly required quantity.
   *
   * NOTE: deliberately reads from appliedPromotions.calculated_result directly
   * rather than getGiftProducts(), because getGiftProducts() post-processes HSD
   * children into individual entries (hasChildrenHsd=false) which would cause
   * the check to be skipped.
   */
  _syncGiftLotsToNewQuantities() {
    const clearHsd = (promoId, productId, requiredQty) => {
      if (!this.giftHsdSelections) return;
      const key = `${promoId}_${productId}`;
      const hsdSel = this.giftHsdSelections[key];
      if (!hsdSel) return;
      const selectedQty = Array.isArray(hsdSel)
        ? hsdSel.reduce((s, r) => s + (parseInt(r.qty, 10) || 1), 0)
        : 0;
      if (selectedQty < requiredQty) {
        delete this.giftHsdSelections[key];
      }
    };

    const clearLots = (promoId, productId, requiredQty) => {
      if (!this.giftProductLots) return;
      const key = `${promoId}_${productId}`;
      const lots = this.giftProductLots[key];
      if (!lots || !Array.isArray(lots) || lots.length === 0) return;
      if (lots.length < requiredQty) {
        delete this.giftProductLots[key];
      }
    };

    for (const promo of this._expandCompositePromotions(this.appliedPromotions)) {
      const result = promo.calculated_result;
      if (!result) continue;

      if (promo.type === 'buy_x_get_y') {
        // Nhóm đầu tiên — flat format (luôn có)
        if (result.free_items > 0 && !result.pending_gift_choice && result.free_product_id) {
          const qty = parseInt(result.free_items, 10) || 0;
          clearHsd(promo.id, result.free_product_id, qty);
          clearLots(promo.id, result.free_product_id, qty);
        }
        if (result.pending_gift_choice && Array.isArray(result.gift_options)) {
          const giftOptionQtys = this.giftOptionQtys || {};
          const qtys = giftOptionQtys[promo.id] || [];
          for (let optIdx = 0; optIdx < result.gift_options.length; optIdx++) {
            const selectedQty = qtys[optIdx] || 0;
            if (selectedQty <= 0) continue;
            const opt = result.gift_options[optIdx];
            const optPromoId = `${promo.id}_opt${optIdx}`;
            const qty = selectedQty * (parseInt(opt.qty, 10) || 1);
            clearHsd(optPromoId, opt.product_id, qty);
            clearLots(optPromoId, opt.product_id, qty);
          }
        }
        // Các nhóm phụ — extra_gifts
        if (Array.isArray(result.extra_gifts)) {
          const giftOptionQtysAll = this.giftOptionQtys || {};
          for (let egIdx = 0; egIdx < result.extra_gifts.length; egIdx++) {
            const eg = result.extra_gifts[egIdx];
            const egPromoId = `${promo.id}_eg${egIdx}`;
            if (eg.free_items > 0 && !eg.pending_gift_choice && eg.free_product_id) {
              const qty = parseInt(eg.free_items, 10) || 0;
              clearHsd(egPromoId, eg.free_product_id, qty);
              clearLots(egPromoId, eg.free_product_id, qty);
            }
            if (eg.pending_gift_choice && Array.isArray(eg.gift_options)) {
              const egQtys = giftOptionQtysAll[egPromoId] || [];
              for (let optIdx = 0; optIdx < eg.gift_options.length; optIdx++) {
                const selectedQty = egQtys[optIdx] || 0;
                if (selectedQty <= 0) continue;
                const opt = eg.gift_options[optIdx];
                const subOptId = `${egPromoId}_opt${optIdx}`;
                const qty = selectedQty * (parseInt(opt.qty, 10) || 1);
                clearHsd(subOptId, opt.product_id, qty);
                clearLots(subOptId, opt.product_id, qty);
              }
            }
          }
        }
      }

      if (promo.type === 'buy_product_get_product' && result.gift_product_id) {
        const qty = parseInt(result.gift_quantity, 10) || 1;
        clearHsd(promo.id, result.gift_product_id, qty);
        clearLots(promo.id, result.gift_product_id, qty);
      }

      if (promo.type === 'gift_by_amount' && result.gift_id) {
        clearHsd(promo.id, result.gift_id, 1);
        clearLots(promo.id, result.gift_id, 1);
      }

      if ((promo.type === 'grand_opening' || promo.type === 'birthday') && result.gift_product_id) {
        const qty = parseInt(result.gift_quantity, 10) || 1;
        clearHsd(promo.id, result.gift_product_id, qty);
        clearLots(promo.id, result.gift_product_id, qty);
      }

      if (promo.type === 'points_redemption' && result.redeemed && result.gift_product_id) {
        const qty = parseInt(result.gift_quantity, 10) || 1;
        clearHsd(promo.id, result.gift_product_id, qty);
        clearLots(promo.id, result.gift_product_id, qty);
      }
    }
  },

  calculateTotalDiscount() {
    this.totalDiscount = this.calculatePromotionDiscountTotal(
      this.appliedPromotions,
    );
    this.updateChange();
  },

  async applyCoupon() {
    if (!this.couponCode.trim()) {
      this.couponError = "Vui lòng nhập mã giảm giá";
      return;
    }

    this.isApplyingCoupon = true;
    this.couponError = "";

    const tab = this.getCurrentTab();
    const tabId = tab?.id ?? this.activeTabId;
    const formData = new FormData();
    formData.append("action", "tgs_pos_apply_coupon");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");
    formData.append("coupon_code", this.couponCode.trim());
    formData.append("cart_total", this.getTotalPrice());
    formData.append(
      "cart_items",
      JSON.stringify(this.getPromotionEligibleCartItems(tab?.cart || [])),
    );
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

        if (this.activeTabId !== tabId) {
          const targetTab = this.orderTabs.find((item) => item.id === tabId);
          if (!targetTab) {
            return;
          }

          const targetState = this.ensureTabPromotionState(targetTab);
          if ((targetState.appliedPromotions || []).find((item) => item.id === promo.id)) {
            return;
          }

          promo.appliedViaCoupon = true;
          const nextAppliedPromotions = [
            ...(targetState.appliedPromotions || []),
            promo,
          ];

          targetTab.promotionState = this.clonePromotionState({
            ...targetState,
            appliedPromotions: nextAppliedPromotions,
            totalDiscount: this.calculatePromotionDiscountTotal(
              nextAppliedPromotions,
            ),
            couponCode: "",
            couponError: "",
          });
          return;
        }

        if (this.appliedPromotions.find((p) => p.id === promo.id)) {
          this.couponError = "Mã giảm giá này đã được áp dụng";
          return;
        }

        promo.appliedViaCoupon = true;
        this.appliedPromotions.push(promo);
        this.calculateTotalDiscount();

        this.showToast("success", "Đã áp dụng mã: " + this.couponCode);
        this.couponCode = "";
        this.couponError = "";
        this.syncPromotionStateToTab(tab);
        this.checkPromotions();
      } else {
        if (this.activeTabId !== tabId) {
          const targetTab = this.orderTabs.find((item) => item.id === tabId);
          if (!targetTab) {
            return;
          }

          const targetState = this.ensureTabPromotionState(targetTab);
          targetTab.promotionState = this.clonePromotionState({
            ...targetState,
            couponError: data.data?.message || "Mã không hợp lệ",
          });
          return;
        }

        this.couponError = data.data?.message || "Mã không hợp lệ";
        this.syncPromotionStateToTab(tab);
      }
    } catch (err) {
      if (this.activeTabId !== tabId) {
        const targetTab = this.orderTabs.find((item) => item.id === tabId);
        if (!targetTab) {
          return;
        }

        const targetState = this.ensureTabPromotionState(targetTab);
        targetTab.promotionState = this.clonePromotionState({
          ...targetState,
          couponError: "Có lỗi xảy ra",
        });
        return;
      }

      this.couponError = "Có lỗi xảy ra";
      this.syncPromotionStateToTab(tab);
    } finally {
      this.isApplyingCoupon = false;
    }
  },

  removePromotion(promoId) {
    const targetPromotion = this.appliedPromotions.find(
      (p) => p.id === promoId,
    );
    if (targetPromotion && !this.canRemovePromotion(targetPromotion)) {
      return;
    }

    this.appliedPromotions = this.appliedPromotions.filter(
      (p) => p.id !== promoId,
    );
    this.calculateTotalDiscount();
  },

  canRemovePromotion(promo) {
    if (!promo) {
      return false;
    }

    return false;
  },

  resetPromotions() {
    this.appliedPromotions = [];
    this.availablePromotions = [];
    this.promotionSelectionRows = [];
    this.selectedPromotionRowKeys = {};
    this.promotionPickerOpen = false;
    this.totalDiscount = 0;
    this.couponCode = "";
    this.couponError = "";
    this.giftOptionChoices = {};
    this.giftHsdSelections = {};
    this.showPromotionDetails = false;
  },

  getTotalLoyaltyPoints() {
    let totalPoints = 0;
    for (const promo of this._expandCompositePromotions(this.appliedPromotions)) {
      if (promo.type === "loyalty_points") {
        const result = promo.calculated_result;
        if (result?.points_earned) {
          totalPoints += parseInt(result.points_earned) || 0;
        }
      }
    }
    return totalPoints;
  },

  getLoyaltyPointsDetails() {
    const details = [];
    for (const promo of this._expandCompositePromotions(this.appliedPromotions)) {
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

  getReceiptLoyaltyPoints() {
    const savedPoints = Number(
      this.lastOrderInfo?.points_earned ??
        this.lastOrderInfo?.loyalty_points_earned ??
        NaN,
    );

    if (Number.isFinite(savedPoints)) {
      return savedPoints;
    }

    if (this.lastOrderLoyaltyPoints !== undefined) {
      return Number(this.lastOrderLoyaltyPoints || 0);
    }

    return this.getTotalLoyaltyPoints();
  },

  getReceiptSelectedRewards() {
    if (Array.isArray(this.lastOrderInfo?.selected_rewards)) {
      return this.lastOrderInfo.selected_rewards;
    }
    return this.selectedRewards || [];
  },

  /**
   * Cashier chọn quà khi promotion có nhiều gift_options (buy_x_get_y).
   * @param {number} promoId
   * @param {number} optionIndex - index trong gift_options array
   */
  selectGiftOption(promoId, optionIndex) {
    if (!this.giftOptionChoices) this.giftOptionChoices = {};
    this.giftOptionChoices[promoId] = optionIndex;
    // Xóa lot cũ của promo này (nếu có) vì SP tặng đã thay đổi
    if (this.giftProductLots) {
      Object.keys(this.giftProductLots).forEach((key) => {
        if (key.startsWith(promoId + "_")) {
          delete this.giftProductLots[key];
        }
      });
    }

    this.togglePromotionDetails(true);
  },

  /**
   * Cashier bỏ lựa chọn quà đã chọn → quay lại trạng thái "chưa chọn" để chọn lại.
   */
  clearGiftChoice(promoId) {
    if (!this.giftOptionChoices) this.giftOptionChoices = {};
    delete this.giftOptionChoices[promoId];
    if (!this.giftOptionQtys) this.giftOptionQtys = {};
    delete this.giftOptionQtys[promoId];
    if (this.giftProductLots) {
      Object.keys(this.giftProductLots).forEach((key) => {
        if (key.startsWith(promoId + "_")) {
          delete this.giftProductLots[key];
        }
      });
    }
    this.calculateTotalDiscount();
    this.togglePromotionDetails(true);
  },

  /**
   * Điều chỉnh số lượng quà theo từng option khi có nhiều lựa chọn.
   * Cashier có thể phân bổ tự do: tổng số lần chọn không vượt quá gift.times.
   */
  _getPromotionGiftGroupIdFromGift(gift) {
    if (!gift || typeof gift !== "object") {
      return "";
    }

    if (gift.parentPromoId) {
      return String(gift.parentPromoId);
    }

    if (gift.giftOptionQtysRef) {
      return String(gift.giftOptionQtysRef);
    }

    return String(gift.promoId || "");
  },

  _getPromotionGiftGroupDefinitions() {
    const groups = [];

    const pushChoiceGroup = (promo, sourceResult, groupId, groupIndex, isExtraGroup) => {
      const options = Array.isArray(sourceResult?.gift_options)
        ? sourceResult.gift_options
        : [];
      if (!options.length) {
        return;
      }

      const selectedQtys = Array.isArray(this.giftOptionQtys?.[groupId])
        ? [...this.giftOptionQtys[groupId]]
        : [];
      const totalTimes = Math.max(1, parseInt(sourceResult?.times, 10) || 1);
      const totalSelected = selectedQtys.reduce(
        (sum, qty) => sum + (parseInt(qty, 10) || 0),
        0,
      );

      groups.push({
        policyId: String(promo?.id ?? ""),
        policyName: promo?.name || "",
        policyType: promo?.type || "",
        groupId: String(groupId),
        groupIndex,
        isExtraGroup: isExtraGroup === true,
        mode: "choice",
        sourceResult,
        totalTimes,
        optionCount: options.length,
        giftOptions: options,
        selectedQtys,
        totalSelected,
        remaining: Math.max(0, totalTimes - totalSelected),
      });
    };

    const pushFixedGroup = (promo, sourceResult, groupId, groupIndex, isExtraGroup) => {
      const freeItems = parseInt(sourceResult?.free_items, 10) || 0;
      const hasDirectGift =
        freeItems > 0 ||
        sourceResult?.gift_product_id ||
        sourceResult?.gift_id;
      if (!hasDirectGift) {
        return;
      }

      groups.push({
        policyId: String(promo?.id ?? ""),
        policyName: promo?.name || "",
        policyType: promo?.type || "",
        groupId: String(groupId),
        groupIndex,
        isExtraGroup: isExtraGroup === true,
        mode: "fixed",
        sourceResult,
        totalTimes: Math.max(1, parseInt(sourceResult?.times, 10) || 1),
        optionCount: 0,
        giftOptions: [],
        selectedQtys: [],
        totalSelected: 0,
        remaining: 0,
      });
    };

    for (const promo of this._expandCompositePromotions(this.appliedPromotions)) {
      if (!promo || typeof promo !== "object") {
        continue;
      }

      const result =
        promo.calculated_result && typeof promo.calculated_result === "object"
          ? promo.calculated_result
          : null;
      if (!result) {
        continue;
      }

      if (
        promo.type === "buy_x_get_y" &&
        result.pending_gift_choice &&
        Array.isArray(result.gift_options)
      ) {
        pushChoiceGroup(promo, result, `${promo.id}${promo.componentKey ? `_${promo.componentKey}` : ""}`, 0, false);
      } else if (promo.type === "buy_x_get_y" && result.free_items > 0) {
        pushFixedGroup(promo, result, `${promo.id}${promo.componentKey ? `_${promo.componentKey}` : ""}`, 0, false);
      } else if (
        (promo.type === "buy_product_get_product" && result.gift_product_id) ||
        (promo.type === "gift_by_amount" && result.gift_id) ||
        ((promo.type === "grand_opening" || promo.type === "birthday") &&
          result.gift_product_id) ||
        (promo.type === "points_redemption" &&
          result.redeemed &&
          result.gift_product_id)
      ) {
        pushFixedGroup(promo, result, promo.id, 0, false);
      }

      if (promo.type === "buy_x_get_y" && Array.isArray(result.extra_gifts)) {
        result.extra_gifts.forEach((extraGift, extraIndex) => {
          const extraGroupId = `${promo.id}${promo.componentKey ? `_${promo.componentKey}` : ""}_eg${extraIndex}`;
          if (
            extraGift?.pending_gift_choice &&
            Array.isArray(extraGift.gift_options)
          ) {
            pushChoiceGroup(
              promo,
              extraGift,
              extraGroupId,
              extraIndex + 1,
              true,
            );
            return;
          }

          if (extraGift?.free_items > 0) {
            pushFixedGroup(
              promo,
              extraGift,
              extraGroupId,
              extraIndex + 1,
              true,
            );
          }
        });
      }
    }

    return groups;
  },

  getPromotionGiftGroups() {
    const flatGifts = this.getGiftProducts();
    const giftsByGroup = new Map();

    flatGifts.forEach((gift) => {
      const groupId = this._getPromotionGiftGroupIdFromGift(gift);
      if (!groupId) {
        return;
      }

      if (!giftsByGroup.has(groupId)) {
        giftsByGroup.set(groupId, []);
      }

      giftsByGroup.get(groupId).push(gift);
    });

    return this._getPromotionGiftGroupDefinitions().map((group) => {
      const groupGifts = giftsByGroup.get(group.groupId) || [];
      const pendingChoiceGifts = groupGifts.filter((gift) => gift?.needsChoice);
      const resolvedGifts = groupGifts.filter((gift) => !gift?.needsChoice);
      const blockingGifts = resolvedGifts.filter((gift) =>
        this.isBlockingPromotionGift(gift),
      );
      const completedGifts = resolvedGifts.filter(
        (gift) => !this.isBlockingPromotionGift(gift),
      );

      let status = "ready";
      if (pendingChoiceGifts.length > 0) {
        status = "pending_choice";
      } else if (blockingGifts.length > 0) {
        status = "pending_fulfillment";
      } else if (completedGifts.length > 0) {
        status = "completed";
      }

      return {
        ...group,
        gifts: groupGifts,
        pendingChoiceGifts,
        resolvedGifts,
        blockingGifts,
        completedGifts,
        pendingActionCount: pendingChoiceGifts.length + blockingGifts.length,
        hasPendingChoice: pendingChoiceGifts.length > 0,
        hasBlockingGifts: blockingGifts.length > 0,
        hasCompletedGifts: completedGifts.length > 0,
        status,
      };
    });
  },

  getPromotionGiftPolicies() {
    const groupBuckets = new Map();

    this.getPromotionGiftGroups().forEach((group) => {
      const policyId = String(group.policyId || "");
      if (!policyId) {
        return;
      }

      if (!groupBuckets.has(policyId)) {
        groupBuckets.set(policyId, {
          policyId,
          policyName: group.policyName || "",
          policyType: group.policyType || "",
          groups: [],
        });
      }

      groupBuckets.get(policyId).groups.push(group);
    });

    return Array.from(groupBuckets.values()).map((policy) => {
      const groups = [...policy.groups].sort(
        (left, right) => (left.groupIndex || 0) - (right.groupIndex || 0),
      );
      const pendingActionCount = groups.reduce(
        (sum, group) => sum + (group.pendingActionCount || 0),
        0,
      );

      return {
        ...policy,
        groups,
        pendingActionCount,
        hasPendingActions: pendingActionCount > 0,
        hasPendingChoice: groups.some((group) => group.hasPendingChoice),
        hasBlockingGifts: groups.some((group) => group.hasBlockingGifts),
        hasCompletedGifts: groups.some((group) => group.hasCompletedGifts),
      };
    });
  },

  adjustGiftOptionQty(promoId, optionIndex, delta, totalTimes, optionCount, opt = null) {
    if (!this.giftOptionQtys) this.giftOptionQtys = {};
    const qtys = this.giftOptionQtys[promoId]
      ? [...this.giftOptionQtys[promoId]]
      : new Array(optionCount).fill(0);
    while (qtys.length < optionCount) qtys.push(0);

    const currentTotal = qtys.reduce((s, q) => s + q, 0);
    const currentQty = qtys[optionIndex] || 0;
    if (delta > 0 && opt) {
      const stockQty = this.getGiftOptionStockQty(opt);
      if (stockQty !== null && stockQty <= 0) return; // option hết quà
    }
    if (delta > 0 && currentTotal >= totalTimes) return; // đã chọn đủ
    const newQty = Math.max(0, currentQty + delta);
    if (newQty === currentQty) return;

    qtys[optionIndex] = newQty;
    this.giftOptionQtys[promoId] = qtys;

    // Xóa lot của option này vì số lượng thay đổi
    const optKey = `${promoId}_opt${optionIndex}`;
    if (this.giftProductLots) {
      Object.keys(this.giftProductLots).forEach((k) => {
        if (k.startsWith(optKey + '_')) delete this.giftProductLots[k];
      });
    }
    if (this.giftHsdSelections) {
      Object.keys(this.giftHsdSelections).forEach((k) => {
        if (k.startsWith(optKey + '_')) delete this.giftHsdSelections[k];
      });
    }
    this.calculateTotalDiscount();
    this.togglePromotionDetails(true);
  },

  /** Lấy số lần đã chọn cho option index trong promo */
  getGiftOptionQty(promoId, optionIndex) {
    return (this.giftOptionQtys && this.giftOptionQtys[promoId])
      ? (this.giftOptionQtys[promoId][optionIndex] || 0)
      : 0;
  },

  /** Số lần tặng còn lại chưa được phân bổ option */
  getRemainingGiftSelections(promoId, totalTimes) {
    const qtys = (this.giftOptionQtys && this.giftOptionQtys[promoId]) || [];
    const total = qtys.reduce((s, q) => s + q, 0);
    return Math.max(0, totalTimes - total);
  },

  _normalizeGiftLookupText(value) {
    return String(value || "").trim().toLowerCase();
  },

  /**
   * Chuẩn hóa tồn kho có thể được trả về theo định dạng hiển thị của POS.
   * Ví dụ "2.485" là 2.485 sản phẩm theo JS nhưng là 2.485 (hai nghìn
   * bốn trăm tám mươi lăm) theo cách hiển thị của Việt Nam.
   */
  _parseInventoryQuantity(value) {
    if (value === null || value === undefined || value === "") {
      return null;
    }

    if (typeof value === "string") {
      const text = value.trim().replace(/\s+/g, "");
      if (text === "") return null;

      // 2.485 hoặc 2.485,5: dấu chấm là phân cách hàng nghìn.
      if (/^\d{1,3}(\.\d{3})+(,\d+)?$/.test(text)) {
        const parsed = Number(text.replace(/\./g, "").replace(",", "."));
        return Number.isFinite(parsed) ? parsed : null;
      }

      // Một số endpoint dùng 2,485 thay cho 2485.
      if (/^\d{1,3}(,\d{3})+$/.test(text)) {
        const parsed = Number(text.replace(/,/g, ""));
        return Number.isFinite(parsed) ? parsed : null;
      }

      // Trường hợp còn lại coi dấu phẩy là phần thập phân.
      const parsed = Number(text.replace(",", "."));
      return Number.isFinite(parsed) ? parsed : null;
    }

    const parsed = Number(value);
    return Number.isFinite(parsed) ? parsed : null;
  },

  _pickGiftOptionStock(source, sourceName) {
    if (!source || typeof source !== "object") {
      return { qty: null, source: null };
    }

    const candidates = [
      ["stock_qty", source.stock_qty],
      ["stockQty", source.stockQty],
      ["qty", source.qty],
      ["quantity", source.quantity],
      ["remaining_qty", source.remaining_qty],
      ["remainingQty", source.remainingQty],
      ["max_qty", source.max_qty],
      ["maxQty", source.maxQty],
      ["max_quantity", source.max_quantity],
      ["maxQuantity", source.maxQuantity],
      ["available_qty", source.available_qty],
      ["availableQty", source.availableQty],
      ["available_stock", source.available_stock],
      ["availableStock", source.availableStock],
      ["inventory_quantity", source.inventory_quantity],
      ["inventoryQuantity", source.inventoryQuantity],
      ["actual_stock", source.actual_stock],
      ["actualStock", source.actualStock],
      ["current_stock", source.current_stock],
      ["currentStock", source.currentStock],
      ["stock", source.stock],
    ];

    for (const [field, value] of candidates) {
      if (value === null || value === undefined || value === "") {
        continue;
      }

      const parsed = this._parseInventoryQuantity(value);
      if (parsed !== null && parsed >= 0) {
        return { qty: parsed, source: `${sourceName}.${field}` };
      }
    }

    return { qty: null, source: null };
  },

  _getGiftOptionIdCandidates(opt) {
    if (!opt || typeof opt !== "object") {
      return [];
    }

    return [
      ["product_id", opt.product_id],
      ["productId", opt.productId],
      ["tgs_product_id", opt.tgs_product_id],
      ["tgsProductId", opt.tgsProductId],
      ["free_product_id", opt.free_product_id],
      ["freeProductId", opt.freeProductId],
      ["gift_product_id", opt.gift_product_id],
      ["giftProductId", opt.giftProductId],
      ["id", opt.id],
      ["product.id", opt.product?.id],
      ["product.product_id", opt.product?.product_id],
      ["product.productId", opt.product?.productId],
      ["product.tgs_product_id", opt.product?.tgs_product_id],
      ["product.tgsProductId", opt.product?.tgsProductId],
    ];
  },

  _matchGiftProductById(item, productId) {
    if (!item || typeof item !== "object" || !productId) {
      return false;
    }

    const itemIds = [
      item.tgsProductId,
      item.tgs_product_id,
      item.productId,
      item.product_id,
      item.id,
    ];

    for (const rawId of itemIds) {
      const parsedId = parseInt(rawId, 10);
      if (Number.isFinite(parsedId) && parsedId === productId) {
        return true;
      }
    }

    return false;
  },

  _getGiftOptionApiLookup(opt, productId) {
    if (!opt || typeof opt !== "object") {
      return { qty: null, source: null, matchedProductId: 0, matchedName: "" };
    }

    if (!this._giftOptionStockLookupCache) {
      this._giftOptionStockLookupCache = {};
    }
    if (!this._giftOptionStockLookupPending) {
      this._giftOptionStockLookupPending = {};
    }

    const targetName = String(opt.product_name || opt.name || "").trim();
    const targetSku = String(opt.sku || opt.product_sku || "").trim();
    const key = `${productId || 0}|${this._normalizeGiftLookupText(targetSku)}|${this._normalizeGiftLookupText(targetName)}`;

    if (this._giftOptionStockLookupCache[key]) {
      return this._giftOptionStockLookupCache[key];
    }

    if (this._giftOptionStockLookupPending[key]) {
      return { qty: null, source: null, matchedProductId: 0, matchedName: "" };
    }

    const query = targetName || targetSku;
    if (query.length < 2) {
      return { qty: null, source: null, matchedProductId: 0, matchedName: "" };
    }

    this._giftOptionStockLookupPending[key] = true;

    (async () => {
      try {
        const formData = new FormData();
        formData.append("action", "tgs_pos_search_products");
        formData.append("query", query);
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

        const products = Array.isArray(data?.data?.products) ? data.data.products : [];

        const targetNameNorm = this._normalizeGiftLookupText(targetName);
        const targetSkuNorm = this._normalizeGiftLookupText(targetSku);

        const pickByMatch = () => {
          if (!products.length) {
            return null;
          }

          if (productId > 0) {
            const byId = products.find((item) => this._matchGiftProductById(item, productId));
            if (byId) {
              return byId;
            }
          }

          if (targetSkuNorm) {
            const bySku = products.find(
              (item) => this._normalizeGiftLookupText(item?.sku) === targetSkuNorm,
            );
            if (bySku) {
              return bySku;
            }
          }

          if (targetNameNorm) {
            const byExactName = products.find(
              (item) =>
                this._normalizeGiftLookupText(item?.name || item?.product_name) === targetNameNorm,
            );
            if (byExactName) {
              return byExactName;
            }

            const byContains = products.find((item) => {
              const name = this._normalizeGiftLookupText(item?.name || item?.product_name);
              return !!name && (name.includes(targetNameNorm) || targetNameNorm.includes(name));
            });
            if (byContains) {
              return byContains;
            }
          }

          return products[0] || null;
        };

        const matchedProduct = pickByMatch();
        const stockInfo = this._pickGiftOptionStock(matchedProduct, "search_api");
        this._giftOptionStockLookupCache[key] = {
          qty: stockInfo.qty,
          source: stockInfo.source,
          matchedProductId: parseInt(
            matchedProduct?.tgs_product_id || matchedProduct?.tgsProductId || matchedProduct?.id || 0,
            10,
          ) || 0,
          matchedName: String(matchedProduct?.name || matchedProduct?.product_name || ""),
        };

        this.availablePromotions = Array.isArray(this.availablePromotions)
          ? [...this.availablePromotions]
          : [];
      } catch (error) {
        this._giftOptionStockLookupCache[key] = {
          qty: null,
          source: null,
          matchedProductId: 0,
          matchedName: "",
        };
      } finally {
        this._giftOptionStockLookupPending[key] = false;
      }
    })();

    return { qty: null, source: null, matchedProductId: 0, matchedName: "" };
  },

  getGiftOptionStockResolved(opt) {
    if (!opt || typeof opt !== "object") {
      return {
        finalQty: null,
        source: null,
        productId: 0,
        optionQty: null,
        searchQty: null,
        categoryQty: null,
        apiQty: null,
      };
    }

    const optionInfo = this._pickGiftOptionStock(opt, "option");
    const idPairs = this._getGiftOptionIdCandidates(opt);
    const idCandidates = idPairs.map((entry) => entry[1]);
    let productId = 0;
    for (const idValue of idCandidates) {
      const parsedId = parseInt(idValue, 10);
      if (Number.isFinite(parsedId) && parsedId > 0) {
        productId = parsedId;
        break;
      }
    }

    let searchInfo = { qty: null, source: null };
    let categoryInfo = { qty: null, source: null };
    let apiInfo = { qty: null, source: null, matchedProductId: 0, matchedName: "" };

    if (productId > 0) {
      const fromSearch = (this.searchResults || []).find((item) => this._matchGiftProductById(item, productId));
      const fromCategory = (this.categoryProducts || []).find((item) => this._matchGiftProductById(item, productId));
      const fromQuick = (this.productQuickResults || []).find((item) => this._matchGiftProductById(item, productId));
      const fromCart = ((this.getCurrentTab?.()?.cart) || []).find((item) => this._matchGiftProductById(item, productId));

      searchInfo = this._pickGiftOptionStock(
        fromSearch || fromQuick || fromCart,
        fromSearch ? "search" : (fromQuick ? "quick" : (fromCart ? "cart" : "search")),
      );
      categoryInfo = this._pickGiftOptionStock(fromCategory, "category");
    }

    apiInfo = this._getGiftOptionApiLookup(opt, productId);

    const fallbackInfo =
      searchInfo.qty !== null
        ? searchInfo
        : (categoryInfo.qty !== null ? categoryInfo : apiInfo);
    let finalQty = optionInfo.qty;
    let source = optionInfo.source;

    if (optionInfo.qty === 0 && fallbackInfo.qty !== null && fallbackInfo.qty > 0) {
      finalQty = fallbackInfo.qty;
      source = `${fallbackInfo.source} (override option=0)`;
    } else if (optionInfo.qty === null && fallbackInfo.qty !== null) {
      finalQty = fallbackInfo.qty;
      source = fallbackInfo.source;
    }

    return {
      finalQty,
      source,
      productId,
      optionQty: optionInfo.qty,
      searchQty: searchInfo.qty,
      categoryQty: categoryInfo.qty,
      apiQty: apiInfo.qty,
    };
  },

  getGiftOptionStockQty(opt) {
    return this.getGiftOptionStockResolved(opt).finalQty;
  },

  // ── Manual gift (non-tracking, non-HSD) toggle & qty ───────────────────────

  /**
   * Key duy nhất cho 1 quà auto (đủ để phân biệt promoId + productId).
   */
  _manualGiftKey(gift) {
    return `${gift.promoId}_${gift.productId || 'noProduct'}`;
  },

  /**
   * Nhân viên chủ động bật/tắt tặng quà auto.
   * Khi bật lần đầu, khởi tạo số lượng gợi ý từ policy.
   */
  toggleManualGift(gift) {
    const key = this._manualGiftKey(gift);
    const current = this.manualGiftEnabled[key] ?? false;
    this.manualGiftEnabled = { ...this.manualGiftEnabled, [key]: !current };
    if (!current && !(key in this.manualGiftQty)) {
      this.manualGiftQty = { ...this.manualGiftQty, [key]: gift.suggestedQty ?? gift.quantity ?? 1 };
    }
    this.syncPromotionGiftCartItems();
    this.calculateTotalDiscount();
    this.togglePromotionDetails(true);
  },

  isManualGiftEnabled(gift) {
    const key = this._manualGiftKey(gift);
    return this.manualGiftEnabled[key] ?? false;
  },

  getManualGiftQty(gift) {
    const key = this._manualGiftKey(gift);
    return this.manualGiftQty[key] ?? (gift.suggestedQty ?? gift.quantity ?? 1);
  },

  setManualGiftQty(gift, value) {
    const key = this._manualGiftKey(gift);
    const max = gift.suggestedQty ?? gift.quantity ?? 1;
    const parsed = parseInt(value, 10);
    const clamped = Number.isFinite(parsed) ? Math.max(0, Math.min(parsed, max)) : max;
    this.manualGiftQty = { ...this.manualGiftQty, [key]: clamped };
    this.syncPromotionGiftCartItems();
    this.calculateTotalDiscount();
    this.togglePromotionDetails(true);
  },

  buildPromotionGiftCartItem(gift, saleQtyOverride = null) {
    const key = this._manualGiftKey(gift);
    /*
     * Số lượng do bên ngoài CẤP PHÁT chứ không tự lấy từ chính sách, vì tồn
     * phải chia cho mọi chương trình cùng tặng một món — xem _allocateGiftQuantities.
     */
    const saleQty = saleQtyOverride !== null && saleQtyOverride !== undefined
      ? Math.max(0, parseInt(saleQtyOverride, 10) || 0)
      : Math.max(0, parseInt(this.getManualGiftQty(gift), 10) || 0);
    const selectedSaleUnitRatio = Math.max(1, Number(gift?.unitRatio || 1) || 1);
    const selectedSaleUnit = String(
      gift?.unitName ||
      this._resolveDisplayUnitName(gift?.productId || 0, gift?.sku || "", "", selectedSaleUnitRatio) ||
      "đơn vị",
    ).trim() || "đơn vị";
    const qty = saleQty * selectedSaleUnitRatio;
    const lotBarcodes = Array.from(
      { length: qty },
      (_, index) => `PROMO_GIFT_${key}_${index + 1}`,
    );
    const matchedProduct =
      this.searchResults.find((product) => (product.tgsProductId || product.id) == gift.productId) ||
      this.categoryProducts.find((product) => (product.tgsProductId || product.id) == gift.productId) ||
      {};
    const saleUnitConfigs = this._getDisplayProductSaleUnitConfigs(
      gift.productId || 0,
      matchedProduct.sku || gift.sku || "",
    );

    return {
      cartKey: `promo_gift_${key}`,
      productId: gift.productId,
      tgsProductId: gift.productId,
      image: matchedProduct.image || "",
      name: gift.productName || matchedProduct.name || "Quà tặng",
      price: 0,
      db_price_after_tax: 0,
      priceBeforeTax: 0,
      /*
       * Thuế suất vẫn là của MÃ HÀNG, không phải 0 chỉ vì dòng này 0đ.
       *
       * Ghi cứng 0 thì cứ mỗi lần đối chiếu với danh mục lại thấy "thuế suất
       * 0% → 8%" và bật hộp "Tồn kho / giá vừa thay đổi", trong khi chẳng có
       * đồng nào đổi (dòng quà giá 0 nên tiền thuế luôn bằng 0). Hoá đơn điện
       * tử cũng khai dòng quà kèm thuế suất thật của mã đó.
       */
      tax: Number(matchedProduct.tax ?? 0) || 0,
      taxMissing: !!(matchedProduct.tax_missing || matchedProduct.taxMissing),
      regularPrice: Number(matchedProduct.price || 0),
      qty,
      barcodeMain: matchedProduct.barcodeMain || matchedProduct.barcode_main || "",
      sku: matchedProduct.sku || gift.sku || "",
      lotBarcodes,
      lotDetails: [],
      stockQty: this._parseInventoryQuantity(
        gift.stockQty ?? matchedProduct.stockQty ?? matchedProduct.stock_qty ?? qty,
      ),
      isTracking: false,
      saleUnitConfigs,
      baseSaleUnit: String(
        saleUnitConfigs.find((cfg) => Number(cfg?.ratio || 0) === 1)?.unit ||
        matchedProduct.unit ||
        "đơn vị",
      ),
      selectedSaleUnit,
      selectedSaleUnitRatio,
      promotionGiftShadow: true,
      isPromotionGiftShadow: true,
      gift_type: 1,
      giftScope: gift.giftScope || gift.gift_scope || (
        gift.sourceCartKey || gift.parentCartKey || gift.parentProductId || gift.buySku
          ? "line" : "order"
      ),
      sourceCartKey: String(gift.sourceCartKey || gift.parentCartKey || ""),
      giftParentProductId: gift.parentProductId || gift.parent_product_id || null,
      giftParentSku: String(gift.parentSku || gift.parent_sku || gift.buySku || ""),
      giftParentResolution: gift.parentResolution || gift.parent_resolution || (
        gift.sourceCartKey || gift.parentCartKey ? "source_cart_key" :
          (gift.parentProductId ? "parent_product_id" : (gift.buySku ? "buy_sku" : "order"))
      ),
      promotionType: gift.promoType || gift.promotionType || "",
      giftPoolMode: gift.giftPoolMode || gift.gift_pool_mode || "",
      giftPoolKey: gift.giftPoolKey || gift.gift_pool_key || "",
      giftPoolMax: Number(gift.giftPoolMax || gift.gift_pool_max || 0) || 0,
      giftEntitlement: Number(gift.giftEntitlement || gift.gift_entitlement || 0) || 0,
      giftThreshold: Number(gift.giftThreshold || gift.gift_threshold || 0) || 0,
      buyQtyRequired: Number(gift.buyQtyRequired || gift.buy_qty_required || 0) || 0,
      giftQtyPerTime: Number(gift.giftQtyPerTime || gift.gift_qty_per_time || 1) || 1,
      sourceSaleQty: Number(gift.sourceSaleQty || gift.source_sale_quantity || 0) || 0,
      promoGiftKey: key,
      promoId: gift.promoId,
      note: `Quà tặng KM: ${gift.promoName || ""}`.trim(),
    };
  },

  /*
   * ═══════════════════════════════════════════════════════════════════════
   * CHIA TỒN CHO QUÀ KHUYẾN MÃI
   * ═══════════════════════════════════════════════════════════════════════
   *
   * Số lượng quà vốn lấy từ chính sách và chưa bao giờ đối chiếu với tồn.
   * Tester bắt được ca này: bốn chương trình cùng tặng hộp yến, mỗi chương
   * trình 2 lọ, kho chỉ có 2 — POS đẩy đủ 8 lọ vào giỏ.
   *
   * Điểm mấu chốt: KẸP TỪNG DÒNG THEO TỒN KHÔNG CỨU ĐƯỢC ca này. Mỗi chương
   * trình xin 2, tồn 2, từng dòng riêng lẻ đều hợp lệ; chỉ khi cộng bốn dòng
   * lại mới thành 8. Nên phải có một NGÂN SÁCH CHUNG cho mỗi mã hàng, cấp
   * phát lần lượt cho từng chương trình, hết thì thôi.
   *
   * Không biết tồn (server không trả stockQty) thì KHÔNG kẹp — thà tặng thừa
   * còn hơn tự dưng cắt quà của khách vì một con số mình không có.
   */
  _buildGiftStockBudget(manualGifts, tab) {
    const budget = new Map(); // productId -> số đơn vị gốc còn phát được (null = không biết)

    manualGifts.forEach((gift) => {
      const pid = String(gift?.productId || "");
      if (!pid || budget.has(pid)) {
        return;
      }
      /*
       * null / undefined / "" là KHÔNG BIẾT TỒN, không phải TỒN 0.
       *
       * Viết Number.isFinite(Number(stockQty)) là dính bẫy: Number(null) ra 0
       * và 0 thì hữu hạn, nên mọi món quà server chưa trả tồn về sẽ bị hiểu là
       * hết sạch và bị cắt hết — khách mất quà vì một con số mình không có.
       */
      const parsedStock = this._parseInventoryQuantity(gift?.stockQty);
      budget.set(pid, parsedStock !== null ? Math.max(0, parsedStock) : null);
    });

    /*
     * Hàng BÁN THẬT trong giỏ ăn tồn trước. Khách đã mua 2 lọ thì không thể
     * lấy đúng 2 lọ đó ra làm quà cho chính hoá đơn này.
     */
    (tab?.cart || []).forEach((item) => {
      if (item?.promotionGiftShadow) {
        return;
      }
      const pid = String(item?.productId || item?.tgsProductId || "");
      if (!budget.has(pid)) {
        return;
      }
      const left = budget.get(pid);
      if (left === null) {
        return;
      }
      const used = typeof this.getItemBaseQty === "function"
        ? this.getItemBaseQty(item)
        : Number(item?.qty || 0);
      budget.set(pid, Math.max(0, left - used));
    });

    return budget;
  },

  /**
   * Hạ hẳn manualGiftQty về trần chính sách, trả về danh sách suất bị cắt.
   *
   * Kẹp lúc cấp phát là đủ để giỏ không bao giờ sai, nhưng con số cũ vẫn nằm
   * trong manualGiftQty và sẽ bật lại ngay khi trần nới ra — nhân viên không hề
   * yêu cầu điều đó. Hạ hẳn xuống thì trạng thái khớp với thứ đang hiện.
   *
   * @returns {{key: string, sku: string, name: string, from: number, to: number}[]}
   */
  _clampGiftQtyToPolicy(manualGifts) {
    const cut = [];
    const next = { ...(this.manualGiftQty || {}) };

    (Array.isArray(manualGifts) ? manualGifts : []).forEach((gift) => {
      const key = this._manualGiftKey(gift);
      if (!(key in next)) return;

      const max = Math.max(0, parseInt(gift?.suggestedQty ?? gift?.quantity ?? 1, 10) || 0);
      const current = Math.max(0, parseInt(next[key], 10) || 0);
      if (current <= max) return;

      next[key] = max;
      cut.push({
        key,
        sku: String(gift?.sku || ""),
        name: String(gift?.productName || gift?.sku || "quà"),
        from: current,
        to: max,
      });
    });

    if (cut.length > 0) {
      this.manualGiftQty = next;
    }

    return cut;
  },

  /** Suất quà bị cắt vì trần tụt — phải nói, vì khách đang đứng đó chờ */
  _notifyGiftPolicyCut(cut) {
    if (!Array.isArray(cut) || cut.length === 0 || typeof this.showToast !== "function") {
      return;
    }

    const names = Array.from(new Set(cut.map((c) => c.name)));
    this.showToast(
      "warning",
      `Suất quà giảm theo hàng mua: ${names.slice(0, 2).join(", ")}`
        + (names.length > 2 ? ` và ${names.length - 2} mã khác` : "")
        + ". Số lượng quà đã hạ về mức được tặng.",
    );
  },

  /*
   * Shared gift pool không phải là một con số quà cố định.
   *
   * Mỗi quà tiêu thụ một phần quyền lợi bán hàng:
   * - quà theo dòng: tiêu thụ số lượng + giá trị của hàng kích hoạt;
   * - quà theo bill: tiêu thụ một bậc doanh thu (giftThreshold).
   *
   * Vì vậy mua 3 lon 940.000đ có ngân sách 2.820.000đ. Chọn 1 quà dòng
   * sẽ còn 1.880.000đ cho type 14, tức thêm được 2 quà ngưỡng 800.000đ.
   * gift_pool_max cũ không còn được dùng làm trần tổng cố định.
   */
  _calculateSharedGiftPoolAllocation(gifts = []) {
    const sourceGifts = Array.isArray(gifts) ? gifts : [];
    const sharedSources = sourceGifts.filter((gift) => (
      gift &&
      String(gift.giftPoolMode || "").toLowerCase() === "shared" &&
      String(gift.giftPoolKey || "").trim() !== ""
    ));
    const allocations = new Map();
    if (sharedSources.length === 0) return allocations;

    const poolKeys = Array.from(new Set(
      sharedSources.map((gift) => String(gift.giftPoolKey || "").trim()).filter(Boolean),
    ));
    const saleItems = ((this.getCurrentTab?.()?.cart || [])).filter((item) => (
      !this.isPromotionGiftCartItem?.(item) && !item?.gift_type && !item?.is_gift
    ));

    const getBaseQty = (item) => Math.max(0, Number(
      typeof this.getItemBaseQty === "function"
        ? this.getItemBaseQty(item)
        : (item?.qty || 0),
    ) || 0);
    const getSalePrice = (item) => {
      const ratio = Math.max(1, Number(
        typeof this.getSelectedSaleUnitRatio === "function"
          ? this.getSelectedSaleUnitRatio(item)
          : (item?.selectedSaleUnitRatio || 1),
      ) || 1);
      const displayPrice = typeof this.getDisplayPriceByUnit === "function"
        ? Number(this.getDisplayPriceByUnit(item) || 0)
        : Number(item?.price || item?.db_price_after_tax || 0);
      return Math.max(0, displayPrice / ratio);
    };
    const getSourceItem = (gift) => {
      const sourceKey = String(
        gift?.sourceCartKey || gift?.parentCartKey || gift?.promotionGiftSourceCartKey || "",
      ).trim();
      if (sourceKey !== "") {
        const exact = saleItems.find((item) => (
          String(item?.cartKey || "") === sourceKey || String(item?.displayKey || "") === sourceKey
        ));
        if (exact) return exact;
      }

      const buySku = String(gift?.buySku || gift?.parentSku || "").trim();
      if (buySku !== "") {
        const matched = saleItems.filter((item) => String(item?.sku || "").trim() === buySku);
        if (matched.length === 1) return matched[0];
      }

      return null;
    };
    const getGiftKey = (gift) => this._manualGiftKey(gift);
    const getPolicyMax = (gift) => Math.max(0, Math.floor(Number(
      gift?.suggestedQty ?? gift?.quantity ?? 0,
    ) || 0));
    const getDesired = (gift) => {
      const max = getPolicyMax(gift);
      if (gift?.isManualGift) {
        return this.isManualGiftEnabled(gift)
          ? Math.min(max, Math.max(0, Math.floor(Number(this.getManualGiftQty(gift) || 0))))
          : 0;
      }
      return Math.min(max, Math.max(0, Math.floor(Number(gift?.quantity || 0))));
    };

    let saleTotal = Number(
      typeof this.getTotalPrice === "function"
        ? this.getTotalPrice()
        : saleItems.reduce((sum, item) => sum + getSalePrice(item) * getBaseQty(item), 0),
    ) || 0;
    saleTotal = Math.max(0, saleTotal);
    let remainingMoney = saleTotal;

    const sourceRemaining = new Map();
    saleItems.forEach((item) => {
      const sourceKey = String(item?.cartKey || item?.sku || "").trim();
      if (!sourceKey) return;
      sourceRemaining.set(sourceKey, (sourceRemaining.get(sourceKey) || 0) + getBaseQty(item));
    });

    const entriesByPool = new Map();
    sourceGifts.forEach((gift) => {
      if (!gift?.isGift || gift.needsChoice) return;
      const ownPoolKey = String(gift.giftPoolKey || "").trim();
      const poolKey = ownPoolKey || (poolKeys.length === 1 ? poolKeys[0] : "");
      if (!poolKey) return;

      const source = getSourceItem(gift);
      const desired = getDesired(gift);
      const suggestedQty = Math.max(1, getPolicyMax(gift));
      const giftScope = String(gift?.giftScope || gift?.gift_scope || "").toLowerCase();
      const isOrderGift = giftScope === "order";
      const threshold = Math.max(0, Number(gift?.giftThreshold || gift?.gift_threshold || 0) || 0);
      const buyQty = Math.max(0, Number(gift?.buyQtyRequired || 0) || 0);
      const giftQtyPerTime = Math.max(1, Number(gift?.giftQtyPerTime || gift?.gift_qty_per_time || 1) || 1);
      const sourceSaleQty = Math.max(0, Number(gift?.sourceSaleQty || gift?.source_sale_quantity || 0) || 0);
      const sourceKey = source
        ? String(source?.cartKey || source?.sku || "").trim()
        : "";
      /*
       * Với buy 1 tặng 1, policy trả `free_items = times * 1`; vì vậy
       * suggestedQty là tổng entitlement chứ không phải số quà trong một
       * lần mua. Chi phí của một quà phải lấy theo 1 lần kích hoạt:
       * buyQtyRequired / giftQtyPerTime.
       * Type 15 là ngoại lệ: engine đã phân bổ trực tiếp số hàng bán cho
       * từng quà thấp nhất qua source_sale_quantity.
       */
      const sourceUnitsPerGift = !isOrderGift && source
        ? (gift?.lowestGift && sourceSaleQty > 0
          ? sourceSaleQty / Math.max(1, Number(gift.quantity || suggestedQty) || 1)
          : (buyQty > 0 ? buyQty / giftQtyPerTime : 0))
        : 0;
      const unitPrice = source ? getSalePrice(source) : 0;
      const costPerGift = isOrderGift
        ? threshold
        : (sourceUnitsPerGift > 0 ? unitPrice * sourceUnitsPerGift : 0);

      const entry = {
        gift,
        key: getGiftKey(gift),
        desired,
        allocated: 0,
        touched: !!(this.manualGiftQtyTouched || {})[getGiftKey(gift)],
        sourceKey,
        sourceUnitsPerGift,
        costPerGift,
      };
      allocations.set(entry.key, 0);
      if (!entriesByPool.has(poolKey)) entriesByPool.set(poolKey, []);
      entriesByPool.get(poolKey).push(entry);
    });

    const allocateOne = (entry) => {
      if (!entry || entry.allocated >= entry.desired) return false;

      if (entry.sourceKey && entry.sourceUnitsPerGift > 0) {
        const sourceLeft = sourceRemaining.get(entry.sourceKey) || 0;
        if (sourceLeft + 1e-9 < entry.sourceUnitsPerGift) return false;
      }
      if (entry.costPerGift > 0 && remainingMoney + 1e-9 < entry.costPerGift) {
        return false;
      }

      entry.allocated += 1;
      allocations.set(entry.key, entry.allocated);
      if (entry.sourceKey && entry.sourceUnitsPerGift > 0) {
        sourceRemaining.set(
          entry.sourceKey,
          Math.max(0, (sourceRemaining.get(entry.sourceKey) || 0) - entry.sourceUnitsPerGift),
        );
      }
      if (entry.costPerGift > 0) {
        remainingMoney = Math.max(0, remainingMoney - entry.costPerGift);
      }
      return true;
    };

    entriesByPool.forEach((entries) => {
      let cursor = 0;
      while (entries.some((entry) => entry.allocated < entry.desired)) {
        const touched = entries.filter((entry) => entry.touched && entry.allocated < entry.desired);
        if (touched.length > 0) {
          let progressed = false;
          touched.forEach((entry) => {
            if (allocateOne(entry)) progressed = true;
          });
          if (progressed) continue;
        }

        let progressed = false;
        for (let offset = 0; offset < entries.length; offset += 1) {
          const entry = entries[(cursor + offset) % entries.length];
          if (allocateOne(entry)) {
            cursor = (cursor + offset + 1) % entries.length;
            progressed = true;
            break;
          }
        }
        if (!progressed) break;
      }
    });

    return allocations;
  },

  /**
   * Chốt mỗi chương trình được tặng bao nhiêu, sau khi chia tồn.
   *
   * @returns {Map<string, number>} khoá quà → số lượng (theo ĐVT của quà)
   */
  /** Phân bổ trước giới hạn shared pool cho các quà manual sẽ được đưa vào cart. */
  _buildSharedGiftPoolAllocation(manualGifts = []) {
    return this._calculateSharedGiftPoolAllocation(manualGifts);

    /* Legacy fixed-pool allocator retained below only as historical context. */
    const sourceGifts = Array.isArray(manualGifts) ? manualGifts : [];
    const poolLimits = new Map();
    sourceGifts.forEach((gift) => {
      const mode = String(gift?.giftPoolMode || "").toLowerCase();
      const key = String(gift?.giftPoolKey || "").trim();
      const max = Math.max(0, Math.floor(Number(gift?.giftPoolMax || 0)));
      if (mode === "shared" && key !== "" && max > 0) {
        poolLimits.set(key, Math.max(poolLimits.get(key) || 0, max));
      }
    });

    const allocations = new Map();
    if (poolLimits.size === 0) return allocations;

    const rootId = (gift) => {
      const parent = String(gift?.parentPromoId || "").trim();
      return parent || String(gift?.promoId || "").replace(/_(?:opt|lowest|eg)\d.*$/i, "");
    };

    poolLimits.forEach((poolMax, poolKey) => {
      const candidates = sourceGifts.filter((gift) => {
        if (!gift?.isGift || !gift.isManualGift) return false;
        const ownKey = String(gift.giftPoolKey || "").trim();
        return ownKey === poolKey || ownKey === "";
      });
      const groups = [];
      const groupMap = new Map();
      candidates.forEach((gift) => {
        const key = this._manualGiftKey(gift);
        const desired = this.isManualGiftEnabled(gift)
          ? Math.max(0, Math.min(
            Math.floor(Number(this.getManualGiftQty(gift) || 0)),
            Math.floor(Number(gift.suggestedQty ?? gift.quantity ?? 0)),
          ))
          : 0;
        if (desired <= 0) return;
        const groupKey = rootId(gift) || key;
        if (!groupMap.has(groupKey)) {
          const group = { gifts: [], remaining: 0, touched: false };
          groupMap.set(groupKey, group);
          groups.push(group);
        }
        const group = groupMap.get(groupKey);
        group.gifts.push({ gift, key, remaining: desired });
        group.remaining += desired;
        group.touched = group.touched || !!(this.manualGiftQtyTouched || {})[key];
        // Phải ghi cả key bị phân bổ 0. Nếu bỏ qua key này thì
        // _allocateGiftQuantities() sẽ hiểu là dòng quà không tham gia pool và
        // giữ nguyên số lượng cũ, khiến hai quà vượt giới hạn chung.
        if (!allocations.has(key)) {
          allocations.set(key, 0);
        }
      });

      const dynamicMax = groups.reduce((max, group) => Math.max(max, group.remaining), 0);
      const effectivePoolMax = dynamicMax > 0
        ? Math.min(Math.floor(poolMax), dynamicMax)
        : 0;
      let left = effectivePoolMax;
      let cursor = 0;
      while (left > 0 && groups.some((group) => group.remaining > 0)) {
        // Ưu tiên ĐÚNG dòng quà nhân viên vừa sửa, không ưu tiên cả nhóm
        // promotion. Nếu chỉ đánh dấu group thì khi hai quà cùng một policy,
        // sửa quà thứ hai có thể lại cấp suất cho quà thứ nhất.
        const touchedEntries = groups
          .flatMap((group) => group.gifts)
          .filter((entry) => entry.remaining > 0 && (this.manualGiftQtyTouched || {})[entry.key]);
        if (touchedEntries.length > 0) {
          touchedEntries.forEach((entry) => {
            while (left > 0 && entry.remaining > 0) {
              allocations.set(entry.key, (allocations.get(entry.key) || 0) + 1);
              entry.remaining -= 1;
              left -= 1;
            }
          });
          continue;
        }

        const group = groups[cursor % groups.length];
        cursor += 1;
        if (!group || group.remaining <= 0) continue;
        const unit = group.gifts.find((entry) => entry.remaining > 0);
        if (!unit) {
          group.remaining = 0;
          continue;
        }
        allocations.set(unit.key, (allocations.get(unit.key) || 0) + 1);
        unit.remaining -= 1;
        group.remaining -= 1;
        left -= 1;
      }
    });

    return allocations;
  },

  _allocateGiftQuantities(manualGifts, tab) {
    const budget = this._buildGiftStockBudget(manualGifts, tab);
    const allowed = new Map();
    const sharedPoolAllowed = this._buildSharedGiftPoolAllocation(manualGifts);

    manualGifts.forEach((gift) => {
      const key = this._manualGiftKey(gift);

      /*
       * KẸP THEO TRẦN CHÍNH SÁCH NGAY TẠI ĐÂY.
       *
       * Đây là chốt chặn duy nhất quyết định bao nhiêu quà vào giỏ, nên kẹp ở
       * đây thì bất biến "không bao giờ vượt trần" đúng với MỌI đường vào —
       * nút +/−, gõ tay, chọn ở bảng khuyến mãi, hay khuyến mãi tự tính lại.
       *
       * Bản trước chỉ kẹp theo tồn kho. Nhân viên chỉnh tay quà lên 8 rồi giảm
       * hàng mua làm suất tụt còn 3 thì con số 8 vẫn nằm nguyên trong
       * manualGiftQty và vẫn ra 8 lọ nếu kho còn đủ — shop mất hàng.
       */
      const policyMax = Math.max(0, parseInt(gift?.suggestedQty ?? gift?.quantity ?? 1, 10) || 0);
      let want = Math.min(
        Math.max(0, parseInt(this.getManualGiftQty(gift), 10) || 0),
        policyMax,
      );
      if (sharedPoolAllowed.has(key)) {
        want = Math.min(want, sharedPoolAllowed.get(key) || 0);
      }

      if (!this.isManualGiftEnabled(gift) || !(want > 0)) {
        allowed.set(key, 0);
        return;
      }

      const pid = String(gift?.productId || "");
      const left = budget.has(pid) ? budget.get(pid) : null;

      if (left === null) {
        allowed.set(key, want); // không biết tồn → giữ nguyên ý chính sách
        return;
      }

      const ratio = Math.max(1, Number(gift?.unitRatio || 1) || 1);
      const give = Math.max(0, Math.min(want, Math.floor(left / ratio)));

      allowed.set(key, give);
      budget.set(pid, Math.max(0, left - give * ratio));
    });

    return allowed;
  },

  /*
   * Cắt quà thì phải nói, nhưng chỉ nói KHI CÓ THAY ĐỔI.
   *
   * syncPromotionGiftCartItems() bị gọi lại sau gần như mọi thao tác giỏ; báo
   * mỗi lần thì thu ngân ăn toast liên tục và sẽ thôi đọc chúng.
   */
  _notifyGiftTrim(manualGifts, allowed) {
    const sharedPoolAllowed = this._buildSharedGiftPoolAllocation(manualGifts);
    const isReallyStockTrimmed = (gift) => {
      const key = this._manualGiftKey(gift);
      const wanted = Math.max(0, parseInt(this.getManualGiftQty(gift), 10) || 0);
      const actual = Math.max(0, allowed.get(key) ?? 0);
      if (!this.isManualGiftEnabled(gift) || wanted <= 0 || actual >= wanted) {
        return false;
      }

      /*
       * Một dòng có thể bị giảm vì shared gift pool chứ không phải vì thiếu
       * tồn. Pool đã chủ động trả 0 cho quà còn lại khi quà khác được tăng lên;
       * trường hợp đó không được báo là "không đủ tồn" và cũng không được làm
       * toast lặp lại khi dòng quà bị gỡ khỏi cart.
       */
      const poolAllowance = sharedPoolAllowed.has(key)
        ? Math.max(0, sharedPoolAllowed.get(key) || 0)
        : wanted;
      return actual < poolAllowance;
    };

    const trimmed = manualGifts
      .filter(isReallyStockTrimmed)
      .map((gift) => {
        const key = this._manualGiftKey(gift);
        return `${key}:${allowed.get(key) ?? 0}/${this.getManualGiftQty(gift)}`;
      });

    const signature = trimmed.join("|");
    if (signature === (this._giftTrimSignature || "")) {
      return;
    }
    this._giftTrimSignature = signature;

    if (trimmed.length === 0 || typeof this.showToast !== "function") {
      return;
    }

    const names = manualGifts
      .filter(isReallyStockTrimmed)
      .map((gift) => String(gift?.productName || gift?.sku || "quà"));

    const unique = Array.from(new Set(names));
    this.showToast(
      "warning",
      `Không đủ tồn để tặng đủ suất: ${unique.slice(0, 2).join(", ")}`
        + (unique.length > 2 ? ` và ${unique.length - 2} mã khác` : "")
        + ". Số lượng quà đã hạ theo tồn còn lại.",
    );
  },

  /**
   * Đồng bộ trạng thái tick trong modal với số quà thực tế đã được phân bổ.
   *
   * Shared pool có thể giữ lại policy A và cấp policy B về 0. Khi đó dòng B
   * không còn trong cart nhưng selectedPromotionRowKeys cũ vẫn còn, làm modal
   * báo "2 đã chọn" và checkbox B vẫn sáng. Cart là nguồn sự thật cuối cùng:
   * suất quà manual về 0 thì policy tương ứng phải được bỏ chọn.
   */
  _syncPromotionSelectionsWithGiftAllocation(manualGifts, allowed) {
    const rows = Array.isArray(this.promotionSelectionRows)
      ? this.promotionSelectionRows
      : [];
    if (rows.length === 0 || !allowed || typeof allowed.get !== "function") {
      return false;
    }

    const nextSelections = { ...(this.selectedPromotionRowKeys || {}) };
    const nextEnabled = { ...(this.manualGiftEnabled || {}) };
    let changed = false;

    (Array.isArray(manualGifts) ? manualGifts : []).forEach((gift) => {
      const key = this._manualGiftKey(gift);
      const qty = Math.max(0, allowed.get(key) ?? 0);
      if (qty > 0) {
        return;
      }

      rows.forEach((row) => {
        if (!nextSelections[row.rowKey]) {
          return;
        }
        if (!this._promotionSelectionRowMatchesGift(row, gift)) {
          return;
        }
        delete nextSelections[row.rowKey];
        changed = true;
      });

      if (nextEnabled[key] !== false) {
        nextEnabled[key] = false;
        changed = true;
      }
    });

    if (!changed) {
      return false;
    }

    this.manualGiftEnabled = nextEnabled;
    this.selectedPromotionRowKeys = this.normalizeSelectedPromotionRowKeys(
      nextSelections,
      rows,
    );
    this.refreshPromotionSelectionRowStates(rows, this.selectedPromotionRowKeys);

    /* Giữ appliedPromotions nhất quán với số dòng đã bỏ chọn. */
    this.appliedPromotions = this._buildAppliedPromotionsFromSelections();
    return true;
  },

  syncPromotionGiftCartItems() {
    // Một số đường reactive có thể gọi sync trong lúc đang dựng lại cart.
    // Chặn re-entry để thao tác giảm SL không tạo vòng lặp render/đồng bộ.
    if (this._isSyncingPromotionGiftCartItems) {
      return;
    }
    this._isSyncingPromotionGiftCartItems = true;

    try {
    const tab = this.getCurrentTab();
    if (!tab || !Array.isArray(tab.cart)) {
      return;
    }

    // Khôi phục các dòng nguồn trước khi tính lại, rồi tách lại theo kết quả mới.
    // Nếu không làm bước này, lần check tiếp theo sẽ thấy 3 sản phẩm thay vì 4.
    tab.cart = tab.cart.filter((item) => !item?.lowestGiftPromotion);
    tab.cart.forEach((item) => {
      const appliedBaseQty = Number(item?.lowestGiftAppliedBaseQty || 0);
      if (appliedBaseQty > 0) {
        const sourceRatio = Math.max(1, Number(item?.selectedSaleUnitRatio || 1) || 1);
        item.qty = Number(item.qty || 0) + appliedBaseQty;
        if (Array.isArray(item.lotBarcodes)) {
          for (let i = 0; i < appliedBaseQty; i += 1) {
            item.lotBarcodes.push(`LOWEST_GIFT_RESTORE_${Date.now()}_${i}`);
          }
        } else {
          item.unit_quantity = Number(item.unit_quantity || 0) + appliedBaseQty / sourceRatio;
        }
        delete item.lowestGiftAppliedBaseQty;
      }
    });

    const lowestGifts = this.getGiftProducts().filter((gift) => gift?.lowestGift);
    lowestGifts.forEach((gift) => {
      let source = tab.cart.find((item) =>
        String(item?.cartKey || "") === String(gift.sourceCartKey || "") ||
        String(item?.displayKey || "") === String(gift.sourceCartKey || ""),
      );
      // Một số response cũ dùng display key/cart key khác nhau. Nếu chỉ có
      // đúng một dòng cùng sản phẩm thì vẫn phải tách được quà, nếu không
      // type 15 sẽ có trong modal nhưng không bao giờ xuất hiện ở cart.
      if (!source) {
        const candidates = tab.cart.filter((item) =>
          !this.isPromotionGiftCartItem(item) &&
          (
            (
              String(item?.productId || item?.tgsProductId || "") === String(gift.productId || "") &&
              String(gift.productId || "") !== ""
            ) ||
            (
              String(item?.sku || "").trim() === String(gift.sku || "").trim() &&
              String(gift.sku || "").trim() !== ""
            )
          ),
        );
        if (candidates.length === 1) source = candidates[0];
      }
      const ratio = Math.max(1, Number(gift.unitRatio || source?.selectedSaleUnitRatio || 1) || 1);
      const sourceBaseQty = source && typeof this.getItemBaseQty === "function"
        ? this.getItemBaseQty(source)
        : Number(source?.qty || 0);
      const baseQty = Math.max(0, Math.min(
        source ? sourceBaseQty : Number(gift.quantity || 0) * ratio,
        (Number(gift.quantity || 0) || 0) * ratio,
      ));
      if (!baseQty) {
        return;
      }
      if (source) {
        const sourceSaleQtyBeforeSplit = Number(source.unit_quantity || 0) > 0
          ? Number(source.unit_quantity)
          : Number(source.qty || 0) / ratio;
        source.qty = Math.max(0, Number(source.qty || 0) - baseQty);
        if (!Array.isArray(source.lotBarcodes)) {
          source.unit_quantity = Math.max(0, sourceSaleQtyBeforeSplit - baseQty / ratio);
        }
        source.lowestGiftAppliedBaseQty = Number(source.lowestGiftAppliedBaseQty || 0) + baseQty;
        if (Array.isArray(source.lotBarcodes)) {
          source.lotBarcodes.splice(Math.max(0, source.lotBarcodes.length - baseQty), baseQty);
        }
      }

      // Dùng đúng factory của Mua X tặng Y để dòng type 15 có cùng cấu trúc
      // cart: SKU, ĐVT, lotBarcodes, gift_type và các cờ shadow đều đồng nhất.
      const giftCartItem = this.buildPromotionGiftCartItem(
        {
          ...gift,
          productName: gift.promoName || gift.productName || "Quà tặng",
        },
        Number(gift.quantity || 0) || 1,
      );
      tab.cart.push({
        ...giftCartItem,
        ...(source?.saleUnitConfigs ? { saleUnitConfigs: source.saleUnitConfigs } : {}),
        ...(source?.baseSaleUnit ? { baseSaleUnit: source.baseSaleUnit } : {}),
        cartKey: `promo_lowest_${gift.promoId}_${source?.cartKey || gift.productId}`,
        qty: baseQty,
        lotBarcodes: Array.from({ length: baseQty }, (_, index) =>
          `PROMO_LOWEST_${gift.promoId}_${index + 1}`,
        ),
        lowestGiftPromotion: true,
        promotionGiftSourceCartKey: source?.cartKey || "",
        promoGiftKey: String(gift.promoId || ""),
        promoId: gift.parentPromoId || gift.promoId,
        giftScope: "line",
        sourceCartKey: String(source?.cartKey || gift.sourceCartKey || ""),
        giftParentProductId: source?.productId || source?.tgsProductId || gift.productId || null,
        giftParentSku: String(source?.sku || gift.parentSku || ""),
        giftParentResolution: source?.cartKey ? "source_cart_key" : "ambiguous",
        // Cart vẫn hiển thị tên sản phẩm; tên chương trình chỉ dùng ở modal.
        name: gift.productName || source?.name || "Quà tặng",
        giftProductName: gift.productName || "",
        note: `Quà tặng theo chính sách: ${gift.promoName || ""}`.trim(),
      });
    });

    const manualGifts = this.getGiftProducts().filter((gift) => gift?.isManualGift);
    const manualGiftMap = new Map();
    manualGifts.forEach((gift) => manualGiftMap.set(this._manualGiftKey(gift), gift));

    /*
     * Chia tồn TRƯỚC, rồi cả hai vòng dưới đều đọc từ một bảng cấp phát duy
     * nhất. Nếu mỗi vòng tự tính lại thì thứ tự duyệt khác nhau sẽ ra kết quả
     * khác nhau, và dòng quà cũ với dòng quà mới sẽ không khớp số.
     */
    /*
     * Hạ về trần TRƯỚC khi chia. Trần có thể vừa tụt xuống vì khách bớt hàng
     * mua, mà số lượng nhân viên đặt trước đó thì vẫn nằm nguyên trong
     * manualGiftQty.
     */
    this._notifyGiftPolicyCut(this._clampGiftQtyToPolicy(manualGifts));

    const allowed = this._allocateGiftQuantities(manualGifts, tab);
    this._notifyGiftTrim(manualGifts, allowed);
    this._syncPromotionSelectionsWithGiftAllocation(manualGifts, allowed);

    tab.cart = tab.cart.filter((item) => {
      // Type 15 đã được xử lý ở vòng tách nguồn phía trên. Không để vòng
      // quản lý quà manual của Mua X tặng Y xóa dòng type 15 vừa push vì
      // promoGiftKey của nó không nằm trong manualGiftMap.
      if (!item?.promotionGiftShadow || item?.lowestGiftPromotion) {
        return true;
      }

      const key = String(item.promoGiftKey || "");
      const gift = manualGiftMap.get(key);
      if (!gift || !this.isManualGiftEnabled(gift)) {
        return false;
      }

      const qty = Math.max(0, allowed.get(key) ?? 0);
      if (!(qty > 0)) {
        return false;
      }

      const unitRatio = Math.max(1, Number(gift?.unitRatio || item?.selectedSaleUnitRatio || 1) || 1);
      item.qty = qty * unitRatio;
      item.price = 0;
      item.priceBeforeTax = 0;
      item.db_price_after_tax = 0;
      item.selectedSaleUnitRatio = unitRatio;
      item.selectedSaleUnit = String(
        gift?.unitName ||
        item?.selectedSaleUnit ||
        this._resolveDisplayUnitName(item?.productId || 0, item?.sku || "", "", unitRatio) ||
        "đơn vị",
      ).trim() || "đơn vị";
      item.lotBarcodes = Array.from(
        { length: item.qty },
        (_, index) => `PROMO_GIFT_${key}_${index + 1}`,
      );
      return true;
    });

    manualGifts.forEach((gift) => {
      const key = this._manualGiftKey(gift);
      const qty = Math.max(0, allowed.get(key) ?? 0);
      if (!this.isManualGiftEnabled(gift) || !(qty > 0)) {
        return;
      }

      const existing = tab.cart.find(
        (item) => item?.promotionGiftShadow && item?.promoGiftKey === key,
      );
      if (!existing) {
        tab.cart.push(this.buildPromotionGiftCartItem(gift, qty));
      }
    });

    this.updateChange();
    if (typeof this.queueCartStateSave === "function") {
      this.queueCartStateSave();
    }
    } finally {
      this._isSyncingPromotionGiftCartItems = false;
    }
  },

  updatePromotionGiftCartItemQty(item, value) {
    const key = String(item?.promoGiftKey || "");
    if (!key) return;

    const gift = this.getGiftProducts().find(
      (candidate) => this._manualGiftKey(candidate) === key,
    );
    if (!gift) return;

    const parsed = parseInt(value, 10) || 0;
    if (parsed <= 0) {
      this.manualGiftEnabled = { ...this.manualGiftEnabled, [key]: false };
      this.syncPromotionGiftCartItems();
      this.calculateTotalDiscount();
      return;
    }

    this.manualGiftEnabled = { ...this.manualGiftEnabled, [key]: true };
    this.manualGiftQtyTouched = { ...(this.manualGiftQtyTouched || {}), [key]: true };
    this.setManualGiftQty(gift, parsed);
  },

  /*
   * ═══════════════════════════════════════════════════════════════════════
   * SỬA SỐ LƯỢNG QUÀ NGAY TRÊN DÒNG GIỎ
   * ═══════════════════════════════════════════════════════════════════════
   *
   * Chương trình ghi tặng 2, nhưng ra quầy nhân viên nhìn lại chỉ còn 1 hộp
   * lành lặn — chuyện ngoài mong muốn nhưng có thật. Phải hạ được xuống 1 mà
   * không phải bỏ nguyên suất quà.
   *
   * Chiều ngược lại thì KHÔNG cho vượt: trần là số chính sách cho, và tồn kho
   * thực tế. Cho tăng bừa là hứa với khách thứ không lấy ra được.
   *
   * Mọi hàm dưới đây làm việc trên DÒNG HIỂN THỊ, có thể gồm nhiều suất quà
   * gộp lại (bảng giỏ gộp theo sản phẩm + giá + ĐVT, mà quà thì luôn 0đ).
   */

  /**
   * Các suất quà thuộc về một dòng giỏ.
   *
   * ─── VÌ SAO KHÔNG ĐẾM TỪ CÁC DÒNG TRONG GIỎ ─────────────────────────────
   *
   * Bản trước lấy khoá quà từ chính các dòng thô trong giỏ. Nghe hợp lý, nhưng
   * hạ số lượng làm một suất về 0 thì dòng của suất đó biến mất khỏi giỏ — và
   * thế là nó không còn được tính vào trần nữa. Trần tụt theo mỗi lần bấm −
   * và KHÔNG BAO GIỜ LÊN LẠI: dòng gộp 2+2+3 hạ xuống 4 thì trần rơi từ 7
   * xuống 4, hạ tiếp xuống 2 thì trần còn 2. Đúng thứ người dùng báo.
   *
   * Nay đếm theo SẢN PHẨM + ĐVT: mọi suất quà đang bật của cùng mã hàng đều
   * thuộc về dòng này (giỏ gộp dòng theo sản phẩm + giá + ĐVT, mà quà luôn 0đ
   * nên chúng chắc chắn nằm chung một dòng). Suất đang để 0 vẫn được đếm vào
   * trần, nên nâng lại được.
   */
  _getGiftRowUnits(item) {
    const pid = String(item?.productId || item?.tgsProductId || "");
    if (!pid) return [];

    const ratio = Math.max(1, Number(item?.selectedSaleUnitRatio || 1) || 1);

    return this.getGiftProducts()
      .filter((gift) => {
        if (!gift?.isManualGift) return false;
        if (String(gift.productId || "") !== pid) return false;
        if (Math.max(1, Number(gift.unitRatio || 1) || 1) !== ratio) return false;
        return this.isManualGiftEnabled(gift);
      })
      .map((gift) => ({
        key: this._manualGiftKey(gift),
        gift,
        max: Math.max(0, parseInt(gift.suggestedQty ?? gift.quantity ?? 1, 10) || 0),
      }));
  },

  /** Trần theo CHÍNH SÁCH: tổng số suất chương trình cho phép tặng */
  getGiftRowPolicyMax(item) {
    return this._getGiftRowUnits(item).reduce((sum, u) => sum + u.max, 0);
  },

  /**
   * Trần theo TỒN: kho còn bao nhiêu sau khi trừ hàng bán và các dòng quà khác
   * cùng mã. Không biết tồn thì trả Infinity — thà tặng thừa còn hơn tự cắt
   * quà của khách vì một con số mình không có.
   */
  getGiftRowStockMax(item) {
    const units = this._getGiftRowUnits(item);
    if (units.length === 0) return Infinity;

    const gift = units[0].gift;
    const parsedStock = this._parseInventoryQuantity(gift?.stockQty);
    if (parsedStock === null) return Infinity;

    const pid = String(gift?.productId || "");
    const ratio = Math.max(1, Number(gift?.unitRatio || 1) || 1);
    const mine = new Set(units.map((u) => u.key));

    let usedElsewhere = 0;
    const tab = typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null;
    (tab?.cart || []).forEach((it) => {
      if (String(it?.productId || it?.tgsProductId || "") !== pid) return;
      // Bỏ qua chính các suất của dòng này, nếu không nó tự trừ tồn của mình
      if (it?.promotionGiftShadow && mine.has(String(it?.promoGiftKey || ""))) return;
      usedElsewhere += typeof this.getItemBaseQty === "function"
        ? this.getItemBaseQty(it)
        : Number(it?.qty || 0);
    });

    return Math.max(0, Math.floor((Math.max(0, parsedStock) - usedElsewhere) / ratio));
  },

  /**
   * Trần theo pool quà dùng chung của các policy.
   *
   * `getGiftRowPolicyMax()` chỉ biết quyền lợi riêng của dòng quà. Khi nhiều
   * policy cùng dùng một pool, nút `+` phải biết cả trần chung; nếu không UI có
   * thể hiện "tối đa 3" nhưng sync cart lại hạ xuống 2, khiến nhân viên tưởng
   * rằng nút `+` bị lỗi.
   */
  getGiftRowSharedPoolMax(item) {
    /*
     * Shared pool hiện được giới hạn bằng ngân sách hàng/tiền còn lại, không
     * bằng giftPoolMax cố định. Trần còn lại sẽ được tính lại trong sync cart;
     * không khóa nút + theo giá trị cũ của setting.
     */
    return Infinity;
  },

  /** Số lượng cao nhất dòng quà này được phép nhận */
  getGiftRowMaxQty(item) {
    return Math.min(
      this.getGiftRowPolicyMax(item),
      this.getGiftRowStockMax(item),
      this.getGiftRowSharedPoolMax(item),
    );
  },

  /** Dòng chữ nhỏ dưới ô số lượng: "tối đa 3" */
  getGiftRowMaxLabel(item) {
    if (!this.isPromotionGiftCartItem(item)) return "";
    const max = this.getGiftRowMaxQty(item);
    if (!Number.isFinite(max) || max <= 0) return "";
    return "tối đa " + max;
  },

  /** Vì sao không tăng được nữa — để nói cho đúng chứ đừng im lặng */
  getGiftRowMaxReason(item) {
    const policy = this.getGiftRowPolicyMax(item);
    const stock = this.getGiftRowStockMax(item);
    if (Number.isFinite(stock) && stock < policy) {
      return `Chương trình cho tặng ${policy}, nhưng kho chỉ còn đủ ${stock}.`;
    }
    return `Chương trình chỉ cho tặng tối đa ${policy}.`;
  },

  /**
   * Đặt tổng số lượng cho cả dòng, rồi CHIA cho từng suất theo thứ tự.
   *
   * Dòng gộp 3 suất (2+2+3) mà hạ xuống 4 thì suất đầu giữ 2, suất hai giữ 2,
   * suất ba về 0. Không có cách chia nào "đúng" hơn cách khác với khách hàng —
   * họ nhận đúng 4 lọ — nên chọn cách đơn giản và ổn định để hai lần bấm liên
   * tiếp không ra hai kết quả khác nhau.
   */
  setGiftRowQty(item, total) {
    const units = this._getGiftRowUnits(item);
    if (units.length === 0) return;

    const max = this.getGiftRowMaxQty(item);
    let left = Math.max(0, Math.min(parseInt(total, 10) || 0, Number.isFinite(max) ? max : Infinity));

    if (left <= 0) {
      this.detachPromotionGiftKeys(units.map((u) => u.key));
      return;
    }

    const nextQty = { ...(this.manualGiftQty || {}) };
    const nextEnabled = { ...(this.manualGiftEnabled || {}) };

    const nextTouched = { ...(this.manualGiftQtyTouched || {}) };

    units.forEach((u) => {
      const give = Math.min(u.max, left);
      left -= give;
      nextQty[u.key] = give;

      /*
       * GIỮ BẬT ngay cả khi suất này về 0.
       *
       * Tắt đi thì dòng quà của nó rời khỏi giỏ, và suất đó biến mất khỏi phép
       * tính trần — nhân viên hạ xuống rồi không nâng lại được nữa. Để bật với
       * số lượng 0 thì không sinh dòng nào trong giỏ, không chiếm tồn, mà vẫn
       * còn đó để nâng lên.
       */
      nextEnabled[u.key] = true;

      // Đã sửa tay thì lần sau khuyến mãi đổi cũng không tự kéo về tối đa nữa
      nextTouched[u.key] = true;
    });

    this.manualGiftQty = nextQty;
    this.manualGiftEnabled = nextEnabled;
    this.manualGiftQtyTouched = nextTouched;
    this.syncPromotionGiftCartItems();
    this.calculateTotalDiscount();
  },

  detachPromotionGiftFromCartItem(item) {
    this.detachPromotionGiftKeys([String(item?.promoGiftKey || "")]);
  },

  /**
   * Gỡ hẳn một loạt suất quà: bỏ tick ở bảng khuyến mãi VÀ tắt công tắc tặng.
   *
   * Nhận cả danh sách vì MỘT DÒNG TRONG GIỎ CÓ THỂ LÀ NHIỀU SUẤT GỘP LẠI.
   * Bảng giỏ gộp dòng theo sản phẩm + giá + ĐVT, mà quà thì luôn 0đ, nên bốn
   * chương trình cùng tặng một món sẽ hiện thành MỘT dòng SL 7. Bản trước gỡ
   * theo item.promoGiftKey — mà khoá đó chỉ là của dòng thô ĐẦU TIÊN, nên bấm
   * dấu × chỉ rụng một suất: số lượng tụt xuống thay vì cả dòng biến mất.
   * Đúng thứ người dùng báo.
   *
   * Gom lại làm một lượt thay vì gọi lặp, vì mỗi lượt kéo theo cả việc tính
   * lại khuyến mãi và dựng lại giỏ.
   */
  detachPromotionGiftKeys(keys) {
    const wanted = new Set(
      (Array.isArray(keys) ? keys : [keys])
        .map((k) => String(k || ""))
        .filter(Boolean),
    );
    if (wanted.size === 0) return;

    const nextSelections = { ...(this.selectedPromotionRowKeys || {}) };
    Object.keys(nextSelections).forEach((rowKey) => {
      const row = (this.promotionSelectionRows || []).find((candidate) => candidate.rowKey === rowKey);
      if (row && row.rowType === "gift" && wanted.has(this._getPromotionSelectionRowGiftKey(row))) {
        delete nextSelections[rowKey];
      }
    });
    this.selectedPromotionRowKeys = this.normalizeSelectedPromotionRowKeys(nextSelections);

    const nextEnabled = { ...(this.manualGiftEnabled || {}) };
    const nextTouched = { ...(this.manualGiftQtyTouched || {}) };
    const nextQty = { ...(this.manualGiftQty || {}) };

    wanted.forEach((key) => {
      nextEnabled[key] = false;
      /*
       * Gỡ hẳn thì quên luôn số lượng đã sửa tay. Lần sau chọn lại là một lần
       * tặng mới, phải bắt đầu ở mức tối đa chứ không mang theo con số nhân
       * viên hạ xuống từ hoá đơn trước.
       */
      delete nextTouched[key];
      delete nextQty[key];
    });

    this.manualGiftEnabled = nextEnabled;
    this.manualGiftQtyTouched = nextTouched;
    this.manualGiftQty = nextQty;

    this.syncAppliedPromotionsFromSelections();
  },

  /** Reset qty của 1 option cụ thể về 0, trả lại vào pool chưa chọn */
  resetGiftOptionQty(promoId, optionIndex) {
    if (!this.giftOptionQtys || !this.giftOptionQtys[promoId]) return;
    const qtys = [...this.giftOptionQtys[promoId]];
    if (!qtys[optionIndex]) return;
    qtys[optionIndex] = 0;
    this.giftOptionQtys[promoId] = qtys;
    // Xóa lot liên quan
    const optKey = `${promoId}_opt${optionIndex}`;
    if (this.giftProductLots) {
      Object.keys(this.giftProductLots).forEach((k) => {
        if (k.startsWith(optKey + '_')) delete this.giftProductLots[k];
      });
    }
    if (this.giftHsdSelections) {
      Object.keys(this.giftHsdSelections).forEach((k) => {
        if (k.startsWith(optKey + '_')) delete this.giftHsdSelections[k];
      });
    }
    this.calculateTotalDiscount();
    this.togglePromotionDetails(true);
  },

  getReceiptIssuedVouchers() {
    if (Array.isArray(this.lastOrderInfo?.issued_vouchers)) {
      return this.lastOrderInfo.issued_vouchers;
    }
    return [];
  },

  getReceiptLoyaltyPointsAfter() {
    return Number(this.lastOrderInfo?.loyalty_points_after || 0);
  },

  /**
   * Lấy danh sách sản phẩm tặng từ các promotions
   */
  /**
   * Giới hạn quà của các promotion khi cùng tham gia order-level gift pool.
   * Type 14 cung cấp pool metadata; các gift promotion khác trong cùng order
   * sẽ chia chung pool này thay vì mỗi policy tự cộng toàn bộ quyền lợi.
   */
  applySharedGiftPoolLimits(gifts = []) {
    if (!Array.isArray(gifts) || gifts.length === 0) {
      return gifts;
    }

    const resourceAllocation = this._calculateSharedGiftPoolAllocation(gifts);
    if (resourceAllocation.size === 0) {
      return gifts;
    }

    gifts.forEach((gift) => {
      if (!gift?.isGift || gift.needsChoice) return;
      const key = this._manualGiftKey(gift);
      if (!resourceAllocation.has(key)) return;
      gift.quantity = Math.max(0, resourceAllocation.get(key) || 0);
    });
    return gifts;

    /* Legacy fixed-pool allocator retained below only as historical context. */

    const sharedSources = gifts.filter((gift) => (
      gift &&
      String(gift.giftPoolMode || "").toLowerCase() === "shared" &&
      String(gift.giftPoolKey || "").trim() !== ""
    ));
    if (sharedSources.length === 0) {
      return gifts;
    }

    const poolLimits = new Map();
    sharedSources.forEach((source) => {
      const key = String(source.giftPoolKey).trim();
      const configuredMax = Math.max(0, Math.floor(Number(source.giftPoolMax || 0)));
      const current = poolLimits.get(key) || 0;
      poolLimits.set(key, Math.max(current, configuredMax));
    });

    const promotionRootId = (gift) => {
      const explicit = String(gift?.parentPromoId || "").trim();
      if (explicit) return explicit;
      return String(gift?.promoId || "")
        .replace(/_(?:opt|lowest|eg)\d.*$/i, "");
    };

    poolLimits.forEach((poolMax, poolKey) => {
      if (poolMax <= 0) return;

      const candidates = gifts.filter((gift) => {
        if (!gift || !gift.isGift || gift.needsChoice) return false;
        const ownPoolKey = String(gift.giftPoolKey || "").trim();
        if (ownPoolKey === poolKey) return true;

        // Gift của policy khác chưa có metadata như Type 2: nếu cùng
        // đang nằm trong các promotion đã chọn thì tham gia pool Type 14.
        return ownPoolKey === "" && String(gift.promoType || "") !== "points_redemption";
      });
      if (candidates.length === 0) return;

      const groups = [];
      const groupMap = new Map();
      candidates.forEach((gift) => {
        const rootId = promotionRootId(gift) || String(gift.promoId || "");
        if (!groupMap.has(rootId)) {
          const group = { rootId, gifts: [], remaining: 0, entitlement: 0, touched: false };
          groupMap.set(rootId, group);
          groups.push(group);
        }
        const group = groupMap.get(rootId);
        /*
         * Lưu lại quyền thực sự đang được chọn trước khi reset quantity về 0.
         *
         * Không được dùng suggestedQty ở vòng cấp phát touched bên dưới: nhân
         * viên có thể đã hạ một quà từ 2 xuống 1, trong khi suggestedQty vẫn là
         * 2. Nếu dùng suggestedQty, allocator sẽ cố cấp lại suất thứ hai; tệ hơn,
         * khi group của quà vừa hạ đã hết remaining nhưng group khác còn suất,
         * vòng lặp sẽ không còn bước tiến và treo tab trình duyệt.
        */
        const desired = Math.max(0, Math.floor(Number(gift.quantity || 0)));
        const entitlement = Math.max(
          desired,
          Math.floor(Number(gift.suggestedQty ?? gift.quantity ?? 0)),
        );
        group.gifts.push({ gift, desired, entitlement, allocated: 0 });
        group.remaining += desired;
        group.entitlement += entitlement;
        const giftKey = this._manualGiftKey(gift);
        group.touched = group.touched || !!(this.manualGiftQtyTouched || {})[giftKey];
      });

      // Xóa phân bổ cũ rồi chia vòng quanh giữa các policy:
      // hai policy cùng có quyền 2 sẽ mặc định ra 1 + 1.
      /*
       * Trần động phải dựa trên quyền lợi policy, không dựa trên quantity hiện
       * đang chọn. Nếu policy A được tối đa 3 nhưng nhân viên đang chọn 2, rồi
       * policy B bị pool đẩy về 0, dùng `remaining` ở đây sẽ khóa A ở 2 luôn và
       * không bao giờ cho tăng lại lên 3.
       */
      const dynamicMax = groups.reduce((max, group) => Math.max(
        max,
        group.entitlement > 0 ? group.entitlement : group.remaining,
      ), 0);
      const effectivePoolMax = dynamicMax > 0
        ? Math.min(Math.floor(poolMax), dynamicMax)
        : 0;

      candidates.forEach((gift) => {
        gift.quantity = 0;
        gift.giftPoolKey = poolKey;
        gift.giftPoolMode = "shared";
        gift.giftPoolMax = effectivePoolMax;
      });

      let left = effectivePoolMax;
      let cursor = 0;
      while (left > 0 && groups.some((group) => group.remaining > 0)) {
        // Đồng nhất với _buildSharedGiftPoolAllocation(): ưu tiên từng key đã
        // sửa, để dòng còn lại thật sự về 0 và bị gỡ khỏi cart.
        const touchedGifts = groups
          .flatMap((group) => group.gifts)
          .filter((entry) => (
            entry.desired > entry.allocated &&
            !!(this.manualGiftQtyTouched || {})[this._manualGiftKey(entry.gift)]
          ));
        if (touchedGifts.length > 0) {
          let progressed = false;
          touchedGifts.forEach((entry) => {
            const group = groups.find((candidate) => candidate.gifts.includes(entry));
            while (left > 0 && group && group.remaining > 0 &&
              entry.allocated < entry.desired) {
              entry.allocated += 1;
              entry.gift.quantity = entry.allocated;
              group.remaining -= 1;
              left -= 1;
              progressed = true;
            }
          });
          /* Chặn an toàn cuối cùng: không bao giờ lặp lại một vòng không đổi. */
          if (progressed) continue;
        }

        const group = groups[cursor % groups.length];
        cursor += 1;
        if (!group || group.remaining <= 0) continue;

        const target = group.gifts.find((entry) => entry.allocated < entry.desired);
        if (!target) {
          group.remaining = 0;
          continue;
        }

        target.allocated += 1;
        target.gift.quantity = target.allocated;
        group.remaining -= 1;
        left -= 1;
      }
    });

    return gifts;
  },

  getGiftProducts() {
    const gifts = [];

    const getProductTracking = (productId) => {
      if (!productId) return false;
      const tab = this.getCurrentTab();
      const cartItem = tab.cart.find(
        (p) => p.tgsProductId == productId || p.productId == productId,
      );
      if (cartItem) {
        return cartItem.isTracking === true || cartItem.isTracking === 1;
      }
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
      return false;
    };

    const getGiftLotDetails = (promoId, productId) => {
      const key = `${promoId}_${productId}`;
      const lotData = this.giftProductLots?.[key] || [];
      return lotData.map((lot) => {
        if (typeof lot === "object") return lot;
        return {
          barcode: lot,
          lot_code: null,
          exp_date: null,
          mfg_date: null,
        };
      });
    };

    for (const promo of this._expandCompositePromotions(this.appliedPromotions)) {
      const result = promo.calculated_result;
      if (!result) continue;

      // Tách quà trực tiếp từ các dòng hàng đã mua, không cộng thêm số lượng vào giỏ.
      // Promotion đã nằm trong appliedPromotions nghĩa là nhân viên đã chọn
      // trong modal. Một số response/phiên state cũ không có cờ
      // selection_confirmed dù vẫn có allocation hợp lệ, nên không được chặn
      // việc tạo dòng quà chỉ vì thiếu source_cart_key hoặc cờ này.
      if (promo.type === "buy_any_lowest_gift" && Array.isArray(result.lowest_gift_allocations)) {
        result.lowest_gift_allocations.forEach((allocation, allocationIndex) => {
          const giftQty = Math.max(0, Number(allocation?.gift_quantity || 0));
          if (!giftQty || !allocation?.product_id) {
            return;
          }
          gifts.push({
            giftGroupIndex: allocationIndex + 1,
            buySku: "",
            buyQtyRequired: Number(result.required_quantity || 4) || 4,
            promoId: `${promo.id}_lowest_${allocationIndex}`,
            parentPromoId: promo.id,
            promoName: promo.name,
            promoType: promo.type,
            productId: allocation.product_id,
            sku: allocation.sku || "",
            productName: allocation.product_name || allocation.sku || "Sản phẩm tặng",
            quantity: giftQty,
            suggestedQty: giftQty,
            unitName: allocation.unit_name || "",
            unitRatio: Number(allocation.unit_ratio || 1) || 1,
            sourceCartKey: String(allocation.source_cart_key || ""),
            sourceSaleQty: Number(allocation.source_sale_quantity || giftQty) || giftQty,
            retailPrice: Number(allocation.retail_price || 0) || 0,
            isGift: true,
            isTracking: false,
            isManualGift: false,
            price: 0,
            lotDetails: [],
            lowestGift: true,
            giftPoolMode: result.gift_pool_mode || "",
            giftPoolKey: result.gift_pool_key || "",
            giftPoolMax: Number(result.gift_pool_max || 0) || 0,
            giftEntitlement: Number(result.gift_entitlement || 0) || 0,
          });
        });
      }

      // buy_x_get_y — single gift (old format or new format with 1 option)
      if (promo.type === "buy_x_get_y" && result.free_items > 0 && !result.pending_gift_choice) {
        const productId = result.free_product_id || null;
        const stockQty = this._parseInventoryQuantity(result.stock_qty);
        const isTracking =
          result.is_tracking !== undefined ||
          result.gift_is_tracking !== undefined
            ? result.is_tracking == 1 ||
              result.is_tracking === true ||
              result.gift_is_tracking == 1 ||
              result.gift_is_tracking === true
            : getProductTracking(productId);

        const isManualGift = !isTracking && !(result.has_children_hsd === true);
        const suggestedQty = parseInt(result.free_items, 10) || 1;

        gifts.push({
          // Nhóm nào của chương trình, và mua gì thì được nhóm này — xem getGiftGroupLabel
          giftGroupIndex: 1,
          buySku: result.buy_sku || "",
          giftScope: result.gift_scope === "order" ? "order" : "line",
          giftThreshold: Number(result.gift_threshold || 0) || 0,
          buyQtyRequired: Number(result.buy_qty_required || 0) || 0,
          buyTimes: Number(result.buy_times || result.times || 0) || 0,
          giftQtyPerTime: Number(result.gift_qty_per_time || 1) || 1,
          sourceSaleQty: Number(result.source_sale_quantity || 0) || 0,
          promoId: promo.id,
          promoName: promo.name,
          promoType: promo.type,
          giftPoolMode: result.gift_pool_mode || "",
          giftPoolKey: result.gift_pool_key || "",
          giftPoolMax: Number(result.gift_pool_max || 0) || 0,
          giftEntitlement: Number(result.gift_entitlement || 0) || 0,
          productId: productId,
          sku: result.free_product_sku || result.gift_product_sku || result.gift_sku || "",
          productName: result.free_product_name || "Sản phẩm tặng",
          quantity: suggestedQty,
          suggestedQty: suggestedQty,
          unitName: result.unit_name || "",
          unitRatio: Number(result.unit_ratio || 1) || 1,
          isGift: true,
          isTracking: isTracking,
          isManualGift: isManualGift,
          stockQty: stockQty,
          autoSkipOutOfStock: true,
          hasChildrenHsd: !isTracking && (result.has_children_hsd === true),
          hsdFilter: result.hsd_filter || null,
          price: 0,
          lotDetails: isTracking ? getGiftLotDetails(promo.id, productId) : [],
        });
      }

      // buy_x_get_y — multiple gift options: cashier distributes times across options
      if (promo.type === "buy_x_get_y" && result.pending_gift_choice && Array.isArray(result.gift_options)) {
        const totalTimes = result.times || 1;
        const optionCount = result.gift_options.length;
        const qtys = (this.giftOptionQtys && this.giftOptionQtys[promo.id]) || [];
        const totalSelected = qtys.reduce((s, q) => s + q, 0);
        const remaining = Math.max(0, totalTimes - totalSelected);

        // Push gift entry for each option that has qty > 0
        for (let optIdx = 0; optIdx < optionCount; optIdx++) {
          const selectedQty = qtys[optIdx] || 0;
          if (selectedQty <= 0) continue;
          const opt = result.gift_options[optIdx];
          const optPromoId = `${promo.id}_opt${optIdx}`;
          const productId = opt.product_id || null;
          const isTracking = opt.is_tracking === true || opt.is_tracking == 1;
          const isManualGift = !isTracking && !(opt.has_children_hsd === true);
          gifts.push({
            // Nhóm nào của chương trình, và mua gì thì được nhóm này — xem getGiftGroupLabel
            giftGroupIndex: 1,
            buySku: result.buy_sku || "",
            giftScope: result.gift_scope === "order" ? "order" : "line",
            giftThreshold: Number(result.gift_threshold || 0) || 0,
            buyQtyRequired: Number(result.buy_qty_required || 0) || 0,
            buyTimes: Number(result.buy_times || result.times || 0) || 0,
            giftQtyPerTime: Number(opt.qty || result.gift_qty_per_time || 1) || 1,
            sourceSaleQty: Number(result.source_sale_quantity || 0) || 0,
            promoId: optPromoId,
            promoName: promo.name,
            promoType: promo.type,
            giftPoolMode: result.gift_pool_mode || "",
            giftPoolKey: result.gift_pool_key || "",
            giftPoolMax: Number(result.gift_pool_max || 0) || 0,
            giftEntitlement: Number(result.gift_entitlement || 0) || 0,
            productId: productId,
            sku: opt.sku || opt.product_sku || "",
            productName: opt.product_name || opt.sku || "Sản phẩm tặng",
            quantity: selectedQty * (opt.qty || 1),
            suggestedQty: selectedQty * (opt.qty || 1),
            // Không mang tồn theo thì mọi cơ chế chặn theo tồn đều bỏ sót
            // đúng dạng quà phổ biến nhất: "chọn 1 trong N".
            stockQty: this._parseInventoryQuantity(opt.stock_qty ?? opt.stockQty),
            unitName: opt.unit_name || "",
            unitRatio: Number(opt.unit_ratio || 1) || 1,
            isGift: true,
            isTracking: isTracking,
            isManualGift: isManualGift,
            hasChildrenHsd: !isTracking && (opt.has_children_hsd === true),
            hsdFilter: opt.hsd_filter || null,
            price: 0,
            lotDetails: isTracking ? getGiftLotDetails(optPromoId, productId) : [],
            // For UI — allow decrement
            parentPromoId: promo.id,
            optionIndex: optIdx,
            giftOptions: result.gift_options,
            times: totalTimes,
          });
        }

        // If still remaining → show pending placeholder
        if (remaining > 0 && optionCount > 0) {
          gifts.push({
            // Nhóm nào của chương trình, và mua gì thì được nhóm này — xem getGiftGroupLabel
            giftGroupIndex: 1,
            buySku: result.buy_sku || "",
            giftScope: result.gift_scope === "order" ? "order" : "line",
            buyQtyRequired: Number(result.buy_qty_required || 0) || 0,
            promoId: promo.id,
            promoName: promo.name,
            promoType: promo.type,
            productId: null,
            productName: "⚠ Chưa chọn đủ quà",
            quantity: remaining,
            isGift: true,
            isTracking: false,
            price: 0,
            needsChoice: true,
            giftOptions: result.gift_options,
            giftOptionQtysRef: promo.id,
            times: totalTimes,
            remaining: remaining,
            optionCount: optionCount,
            lotDetails: [],
          });
        }
      }

      // buy_x_get_y — extra_gifts: các nhóm phụ (nhóm 1+ trong policy nhiều nhóm)
      if (promo.type === "buy_x_get_y" && Array.isArray(result.extra_gifts)) {
        for (let egIdx = 0; egIdx < result.extra_gifts.length; egIdx++) {
          const eg = result.extra_gifts[egIdx];
          const egPromoId = `${promo.id}_eg${egIdx}`;
          if (eg.free_items > 0 && !eg.pending_gift_choice) {
            const productId = eg.free_product_id || null;
            const stockQty = this._parseInventoryQuantity(eg.stock_qty);
            const isTracking = eg.is_tracking === true || eg.is_tracking == 1;
            const isManualGift = !isTracking && !(eg.has_children_hsd === true);
            const suggestedQty = parseInt(eg.free_items, 10) || 1;
            gifts.push({
              // Nhóm nào của chương trình, và mua gì thì được nhóm này — xem getGiftGroupLabel
              giftGroupIndex: egIdx + 2,
              buySku: eg.buy_sku || "",
              giftScope: eg.gift_scope === "order" || result.gift_scope === "order" ? "order" : "line",
              giftThreshold: Number(eg.gift_threshold || result.gift_threshold || 0) || 0,
              buyQtyRequired: Number(eg.buy_qty_required || 0) || 0,
              buyTimes: Number(eg.buy_times || eg.times || result.buy_times || result.times || 0) || 0,
              giftQtyPerTime: Number(eg.gift_qty_per_time || 1) || 1,
              sourceSaleQty: Number(eg.source_sale_quantity || result.source_sale_quantity || 0) || 0,
              promoId: egPromoId,
              promoName: promo.name,
              promoType: promo.type,
              productId: productId,
              sku: eg.free_product_sku || eg.gift_product_sku || eg.gift_sku || "",
              productName: eg.free_product_name || "Sản phẩm tặng",
              quantity: suggestedQty,
              suggestedQty: suggestedQty,
              unitName: eg.unit_name || "",
              unitRatio: Number(eg.unit_ratio || 1) || 1,
              isGift: true,
              isTracking: isTracking,
              isManualGift: isManualGift,
              stockQty: stockQty,
              autoSkipOutOfStock: true,
              hasChildrenHsd: !isTracking && (eg.has_children_hsd === true),
              hsdFilter: eg.hsd_filter || null,
              price: 0,
              lotDetails: isTracking ? getGiftLotDetails(egPromoId, productId) : [],
            });
          }
          if (eg.pending_gift_choice && Array.isArray(eg.gift_options)) {
            const egTotalTimes = eg.times || 1;
            const egOptCount = eg.gift_options.length;
            const egQtys = (this.giftOptionQtys && this.giftOptionQtys[egPromoId]) || [];
            const egTotalSelected = egQtys.reduce((s, q) => s + q, 0);
            const egRemaining = Math.max(0, egTotalTimes - egTotalSelected);

            for (let optIdx = 0; optIdx < egOptCount; optIdx++) {
              const selectedQty = egQtys[optIdx] || 0;
              if (selectedQty <= 0) continue;
              const opt = eg.gift_options[optIdx];
              const subOptPromoId = `${egPromoId}_opt${optIdx}`;
              const productId = opt.product_id || null;
              const isTracking = opt.is_tracking === true || opt.is_tracking == 1;
              const isManualGift = !isTracking && !(opt.has_children_hsd === true);
              gifts.push({
                // Nhóm nào của chương trình, và mua gì thì được nhóm này — xem getGiftGroupLabel
                giftGroupIndex: egIdx + 2,
                buySku: eg.buy_sku || "",
                giftScope: eg.gift_scope === "order" || result.gift_scope === "order" ? "order" : "line",
                giftThreshold: Number(eg.gift_threshold || result.gift_threshold || 0) || 0,
                buyQtyRequired: Number(eg.buy_qty_required || 0) || 0,
                buyTimes: Number(eg.buy_times || eg.times || result.buy_times || result.times || 0) || 0,
                giftQtyPerTime: Number(opt.qty || eg.gift_qty_per_time || 1) || 1,
                sourceSaleQty: Number(eg.source_sale_quantity || result.source_sale_quantity || 0) || 0,
                promoId: subOptPromoId,
                promoName: promo.name,
                promoType: promo.type,
                productId: productId,
                sku: opt.sku || opt.product_sku || "",
                productName: opt.product_name || opt.sku || "Sản phẩm tặng",
                quantity: selectedQty * (opt.qty || 1),
                suggestedQty: selectedQty * (opt.qty || 1),
                stockQty: this._parseInventoryQuantity(opt.stock_qty ?? opt.stockQty),
                unitName: opt.unit_name || "",
                unitRatio: Number(opt.unit_ratio || 1) || 1,
                isGift: true,
                isTracking: isTracking,
                isManualGift: isManualGift,
                hasChildrenHsd: !isTracking && (opt.has_children_hsd === true),
                hsdFilter: opt.hsd_filter || null,
                price: 0,
                lotDetails: isTracking ? getGiftLotDetails(subOptPromoId, productId) : [],
                parentPromoId: egPromoId,
                optionIndex: optIdx,
                giftOptions: eg.gift_options,
                times: egTotalTimes,
              });
            }
            if (egRemaining > 0 && egOptCount > 0) {
              gifts.push({
                // Nhóm nào của chương trình, và mua gì thì được nhóm này — xem getGiftGroupLabel
                giftGroupIndex: egIdx + 2,
                buySku: eg.buy_sku || "",
                giftScope: eg.gift_scope === "order" || result.gift_scope === "order" ? "order" : "line",
                buyQtyRequired: Number(eg.buy_qty_required || 0) || 0,
                promoId: egPromoId,
                promoName: promo.name,
                promoType: promo.type,
                productId: null,
                productName: "⚠ Chưa chọn đủ quà",
                quantity: egRemaining,
                isGift: true,
                isTracking: false,
                price: 0,
                needsChoice: true,
                giftOptions: eg.gift_options,
                giftOptionQtysRef: egPromoId,
                times: egTotalTimes,
                remaining: egRemaining,
                optionCount: egOptCount,
                lotDetails: [],
              });
            }
          }
        }
      }

      // buy_product_get_product
      if (promo.type === "buy_product_get_product" && result.gift_product_id) {
        const productId = result.gift_product_id;
        // Legacy promotion này vẫn có ngữ nghĩa "mua sản phẩm A thì tặng B",
        // vì vậy quà phải là line gift. Một số phiên bản response cũ dùng tên
        // field khác nhau cho SKU/cart key của sản phẩm kích hoạt; chuẩn hóa
        // tất cả alias ngay tại đây để không bị rơi xuống order gift.
        const parentCartKey = String(
          result.source_cart_key || result.parent_cart_key || result.buy_cart_key ||
          result.sourceCartKey || result.parentCartKey || result.buyCartKey || "",
        );
        const parentProductId =
          result.parent_product_id || result.buy_product_id || result.source_product_id ||
          result.parentProductId || result.buyProductId || result.sourceProductId || null;
        const parentSku = String(
          result.parent_sku || result.buy_sku || result.buy_product_sku || result.source_sku ||
          result.gift_for_sku || result.apply_sku || result.parentSku || result.buySku || "",
        ).trim();
        const parentResolution = parentCartKey
          ? "source_cart_key"
          : (parentProductId ? "parent_product_id" : (parentSku ? "buy_sku" : "ambiguous"));
        const isTracking =
          result.is_tracking !== undefined ||
          result.gift_is_tracking !== undefined
            ? result.is_tracking == 1 ||
              result.is_tracking === true ||
              result.gift_is_tracking == 1 ||
              result.gift_is_tracking === true
            : getProductTracking(productId);
        const isManualGift = !isTracking && !(result.gift_has_children_hsd === true);

        gifts.push({
          promoId: promo.id,
          promoName: promo.name,
          promoType: promo.type,
          productId: productId,
          sku: result.gift_product_sku || result.gift_sku || "",
          productName: result.gift_product_name || "Sản phẩm tặng",
          quantity: result.gift_quantity || 1,
          suggestedQty: result.gift_quantity || 1,
          unitName: result.unit_name || "",
          unitRatio: Number(result.unit_ratio || 1) || 1,
          isGift: true,
          isTracking: isTracking,
          isManualGift: isManualGift,
          stockQty: this._parseInventoryQuantity(result.gift_stock_qty),
          autoSkipOutOfStock: true,
          hasChildrenHsd: !isTracking && (result.gift_has_children_hsd === true),
          hsdFilter: result.gift_hsd_filter || null,
          price: 0,
          lotDetails: isTracking ? getGiftLotDetails(promo.id, productId) : [],
        });
      }

      // gift_by_amount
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
        const isManualGift = !isTracking && !(result.gift_has_children_hsd === true);

        gifts.push({
          giftScope: "line",
          sourceCartKey: parentCartKey,
          parentCartKey: parentCartKey,
          parentProductId: parentProductId,
          parentSku: parentSku,
          parentResolution: parentResolution,
          buySku: parentSku,
          buyQtyRequired: Number(result.buy_qty_required || result.buy_quantity || 0) || 0,
          promoId: promo.id,
          promoName: promo.name,
          promoType: promo.type,
          productId: productId,
          sku: result.gift_sku || result.gift_product_sku || "",
          productName: result.gift_name || "Quà tặng",
          quantity: 1,
          suggestedQty: 1,
          unitName: result.unit_name || "",
          unitRatio: Number(result.unit_ratio || 1) || 1,
          isGift: true,
          isTracking: isTracking,
          isManualGift: isManualGift,
          stockQty: this._parseInventoryQuantity(result.gift_stock_qty),
          autoSkipOutOfStock: true,
          hasChildrenHsd: !isTracking && (result.gift_has_children_hsd === true),
          hsdFilter: result.gift_hsd_filter || null,
          price: 0,
          lotDetails: isTracking ? getGiftLotDetails(promo.id, productId) : [],
        });
      }

      // grand_opening / birthday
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
        const isManualGift = !isTracking && !(result.gift_has_children_hsd === true);

        gifts.push({
          promoId: promo.id,
          promoName: promo.name,
          promoType: promo.type,
          giftScope: "order",
          productId: productId,
          sku: result.gift_product_sku || result.gift_sku || result.free_product_sku || "",
          productName:
            result.gift_product_name || result.gift_name || "Quà tặng",
          quantity: result.gift_quantity || 1,
          suggestedQty: result.gift_quantity || 1,
          unitName: result.unit_name || "",
          unitRatio: Number(result.unit_ratio || 1) || 1,
          isGift: true,
          isTracking: isTracking,
          isManualGift: isManualGift,
          stockQty: this._parseInventoryQuantity(result.gift_stock_qty),
          autoSkipOutOfStock: true,
          hasChildrenHsd: !isTracking && (result.gift_has_children_hsd === true),
          hsdFilter: result.gift_hsd_filter || null,
          price: 0,
          lotDetails: isTracking ? getGiftLotDetails(promo.id, productId) : [],
        });
      }

      // points_redemption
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
        const isManualGift = !isTracking && !(result.gift_has_children_hsd === true);

        gifts.push({
          promoId: promo.id,
          promoName: promo.name,
          promoType: promo.type,
          giftScope: "order",
          productId: productId,
          sku: result.gift_product_sku || result.gift_sku || "",
          productName: result.gift_product_name || "Quà đổi điểm",
          quantity: result.gift_quantity || 1,
          suggestedQty: result.gift_quantity || 1,
          unitName: result.unit_name || "",
          unitRatio: Number(result.unit_ratio || 1) || 1,
          isGift: true,
          isTracking: isTracking,
          isManualGift: isManualGift,
          hasChildrenHsd: !isTracking && (result.gift_has_children_hsd === true),
          hsdFilter: result.gift_hsd_filter || null,
          price: 0,
          pointsUsed: result.points_used || 0,
          lotDetails: isTracking ? getGiftLotDetails(promo.id, productId) : [],
        });
      }
    }

    // Post-process: thay thế gift parent HSD bằng child selections
    const finalGifts = [];
    for (const gift of gifts) {
      // Quà "manual": luôn hiện trên UI, nhưng quantity = 0 nếu checkbox chưa tích
      // Khi build order, quà có quantity = 0 sẽ bị lọc ra
      if (gift.isManualGift) {
        const manualQty = this.isManualGiftEnabled(gift) ? this.getManualGiftQty(gift) : 0;
        finalGifts.push({ ...gift, quantity: manualQty });
        continue;
      }

      if (gift.hasChildrenHsd) {
        const key = `${gift.promoId}_${gift.productId}`;
        const hsdSelections = this.giftHsdSelections?.[key];
        if (hsdSelections && Array.isArray(hsdSelections) && hsdSelections.length > 0) {
          for (const sel of hsdSelections) {
            finalGifts.push({
              ...gift,
              productId: sel.childId,
              productName: sel.childName,
              quantity: sel.qty,
              hasChildrenHsd: false,
              hsdSelected: true,
              parentProductId: gift.productId,
            });
          }
        } else {
          finalGifts.push(gift);
        }
      } else {
        finalGifts.push(gift);
      }
    }
    const resolveUniqueLineParent = (gift) => {
      const explicitScope = String(gift?.giftScope || gift?.gift_scope || "").toLowerCase();
      if (explicitScope === "order") {
        return gift;
      }

      const parentSku = String(gift?.parentSku || gift?.parent_sku || gift?.buySku || "").trim();
      const parentProductId = Number(
        gift?.parentProductId || gift?.parent_product_id || 0,
      ) || 0;
      const sourceCartKey = String(
        gift?.sourceCartKey || gift?.parentCartKey || gift?.parent_cart_key || "",
      ).trim();
      const existingResolution = String(
        gift?.parentResolution || gift?.parent_resolution || "",
      ).toLowerCase();

      const tab = typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null;
      const cartItems = Array.isArray(tab?.cart) ? tab.cart : [];
      const sourceItem = sourceCartKey
        ? cartItems.find((item) => {
            if (!item || this.isPromotionGiftCartItem?.(item)) return false;
            if (item.gift_type || item.is_gift || item.promotionGiftShadow) return false;
            const itemKeys = [item.cartKey, item.displayKey]
              .map((key) => String(key || "").trim())
              .filter(Boolean);
            return itemKeys.includes(sourceCartKey);
          })
        : null;

      // Type 15 thường chỉ trả sourceCartKey. Bổ sung parent từ đúng dòng
      // trong cart để server có thể phân biệt quà của hàng <24m và hàng thường.
      if (sourceItem) {
        return {
          ...gift,
          sourceCartKey,
          parentCartKey: sourceCartKey,
          parentProductId: sourceItem.productId || sourceItem.tgsProductId || parentProductId || null,
          parentSku: String(sourceItem.sku || parentSku || "").trim(),
          parentResolution: "source_cart_key",
        };
      }

      if (sourceCartKey) {
        return {
          ...gift,
          parentResolution: "source_cart_key",
        };
      }

      if (parentProductId > 0 && parentSku !== "") {
        return {
          ...gift,
          parentResolution: existingResolution || "parent_product_id",
        };
      }

      const candidates = cartItems.filter((item) => {
        if (!item || this.isPromotionGiftCartItem?.(item)) return false;
        if (item.gift_type || item.is_gift || item.promotionGiftShadow) return false;
        const sameProduct = parentProductId > 0 && Number(
          item.productId || item.tgsProductId || 0,
        ) === parentProductId;
        const sameSku = parentSku !== "" && String(item.sku || "").trim() === parentSku;
        return sameProduct || sameSku;
      });

      if (candidates.length === 1) {
        const source = candidates[0];
        return {
          ...gift,
          sourceCartKey: String(source.cartKey || ""),
          parentCartKey: String(source.cartKey || ""),
          parentProductId: source.productId || source.tgsProductId || parentProductId || null,
          parentSku: String(source.sku || parentSku || ""),
          parentResolution: source.cartKey ? "source_cart_key" : "parent_product_id",
        };
      }

      // Không được đoán parent khi có nhiều dòng cùng SKU hoặc không tìm thấy
      // dòng nguồn. Giữ line scope để không biến nhầm thành quà cấp bill.
      return {
        ...gift,
        parentResolution: candidates.length > 1
          ? "ambiguous"
          : (existingResolution && existingResolution !== "buy_sku"
            ? existingResolution
            : "ambiguous"),
      };
    };

    this.applySharedGiftPoolLimits(finalGifts);

    return finalGifts.map((rawGift) => {
      const gift = resolveUniqueLineParent(rawGift);
      const explicitScope = String(gift?.giftScope || gift?.gift_scope || "").toLowerCase();
      const hasLineHint = !!(
        gift?.sourceCartKey || gift?.parentCartKey || gift?.promotionGiftSourceCartKey ||
        gift?.parentProductId || gift?.buySku
      );
      const giftScope = explicitScope === "order" || (!hasLineHint && explicitScope !== "line")
        ? "order"
        : "line";
      return {
        ...gift,
        giftScope,
        parentResolution: giftScope === "order"
          ? "order"
          : (gift.parentResolution || (gift.sourceCartKey || gift.parentCartKey
            ? "source_cart_key"
            : (gift.buySku ? "buy_sku" : "ambiguous"))),
        sourceCartKey: giftScope === "line"
          ? String(gift.sourceCartKey || gift.parentCartKey || "")
          : "",
        parentCartKey: giftScope === "line"
          ? String(gift.parentCartKey || gift.sourceCartKey || "")
          : "",
        parentProductId: giftScope === "line"
          ? (gift.parentProductId || gift.parent_product_id || null)
          : null,
        parentSku: giftScope === "line"
          ? String(gift.parentSku || gift.buySku || "")
          : "",
      };
    });
  },

  /*
   * ═══════════════════════════════════════════════════════════════════════
   * NHÃN PHÂN BIỆT HAI DÒNG QUÀ TRÔNG GIỐNG HỆT NHAU
   * ═══════════════════════════════════════════════════════════════════════
   *
   * Một chương trình khuyến mãi có thể gồm nhiều nhóm quy tắc, và hai nhóm
   * khác nhau vẫn có thể cùng tặng một mã hàng. Panel chỉ hiện mã hàng + tên
   * chương trình nên hai dòng ra y hệt nhau, ô tích thì lại độc lập — tester
   * nhìn tưởng phần mềm lặp lỗi.
   *
   * Thứ phân biệt chúng KHÔNG phải số thứ tự nhóm mà là MẶT HÀNG ĐÃ KÍCH
   * HOẠT nhóm đó (buy_sku engine gửi kèm). Đó cũng là thứ nhân viên cần biết
   * để giải thích với khách: "lọ này là do chị mua Bimbosan".
   *
   * Cố ý KHÔNG ghi "Nhóm 1 / Nhóm 2" làm nhãn chính: engine gộp nhiều lượt
   * khớp vào cùng một mảng, nên hai dòng liền nhau chưa chắc là hai nhóm khác
   * nhau trong bảng khai báo — ghi số nhóm là nói sai. Chỉ dùng số khi không
   * biết hàng kích hoạt.
   */
  getGiftGroupLabel(gift) {
    const giftScope = String(gift?.giftScope || gift?.gift_scope || "").trim().toLowerCase();
    const giftThreshold = Number(gift?.giftThreshold ?? gift?.gift_threshold ?? 0) || 0;

    // Type 14 không gắn quà với một dòng hàng bán cụ thể, nên hiển thị
    // ngưỡng doanh thu để nhân viên biết vì sao dòng quà được áp dụng.
    if (giftScope === "order" && giftThreshold > 0) {
      return `Đủ hóa đơn từ ${this.formatPrice(giftThreshold)}`;
    }

    const buySku = String(gift?.buySku || "").trim();

    if (buySku === "") {
      /*
       * Hai nguồn dùng tên trường khác nhau: dòng quà trong giỏ mang
       * giftGroupIndex (đếm từ 1), dòng ở bảng khuyến mãi mang groupIndex
       * (đếm từ 0). Quy về một mối ở đây thay vì bắt mỗi chỗ gọi tự nhớ.
       */
      const idx = gift?.giftGroupIndex !== undefined
        ? Number(gift.giftGroupIndex)
        : Number(gift?.groupIndex || 0) + 1;
      return idx > 1 ? `Nhóm ${idx}` : "";
    }

    const name = this._giftTriggerName(buySku);
    const need = Number(gift?.buyQtyRequired || 0);

    return need > 1 ? `Do mua ${need} ${name}` : `Do mua ${name}`;
  },

  /** Tên mặt hàng đã kích hoạt nhóm quà — tra trong giỏ trước, vì chắc chắn nó nằm đó */
  _giftTriggerName(sku) {
    const wanted = String(sku || "").trim();
    if (wanted === "") return "";

    const tab = typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null;
    const inCart = (tab?.cart || []).find((it) => String(it?.sku || "") === wanted);
    if (inCart?.name) return String(inCart.name);

    const found = (this.searchResults || []).find((pr) => String(pr?.sku || "") === wanted)
      || (this.categoryProducts || []).find((pr) => String(pr?.sku || "") === wanted);
    if (found?.name) return String(found.name);

    return wanted; // bí quá thì hiện mã, còn hơn để trống
  },

  getGiftRequiredQty(gift) {
    const rawQty =
      gift?.quantity ??
      gift?.gift_quantity ??
      gift?.qty;
    const parsedQty = parseInt(rawQty, 10);
    return Number.isFinite(parsedQty) ? parsedQty : 1;
  },

  getPromotionDetailItems() {
    return this.getEffectiveAppliedPromotions().filter(
      (promo) => promo && promo.type !== "loyalty_points",
    );
  },

  getAppliedCouponCount() {
    return this.appliedPromotions.filter((promo) => promo?.appliedViaCoupon)
      .length;
  },

  getTotalGiftQuantity() {
    return this.getGiftProducts().reduce(
      (total, gift) => total + this.getGiftRequiredQty(gift),
      0,
    );
  },

  getPendingGiftChoices() {
    return this.getGiftProducts().filter(
      (gift) => {
        if (!gift?.needsChoice || !Array.isArray(gift.giftOptions) || gift.giftOptions.length <= 0) {
          return false;
        }

        // Nếu toàn bộ options đều hết hàng local, vẫn hiển thị ở UI nhưng không tính là pending action chặn submit.
        return gift.giftOptions.some((opt) => {
          const stock = this.getGiftOptionStockQty(opt);
          return stock == null || stock > 0;
        });
      },
    );
  },

  isBlockingPromotionGift(gift) {
    if (!gift) {
      return false;
    }

    const stockQty = this._parseInventoryQuantity(gift?.stockQty);
    const shouldAutoSkipUnavailable =
      gift?.autoSkipOutOfStock === true &&
      (!gift?.productId || (Number.isFinite(stockQty) && stockQty <= 0));
    if (shouldAutoSkipUnavailable) {
      return false;
    }

    if (gift.needsChoice) {
      if (Array.isArray(gift.giftOptions) && gift.giftOptions.length > 0) {
        const hasSelectableOption = gift.giftOptions.some((opt) => {
          const stock = this.getGiftOptionStockQty(opt);
          return stock == null || stock > 0;
        });

        if (!hasSelectableOption) {
          return false;
        }
      }
      return true;
    }

    // Block nếu gift có HSD children nhưng chưa chọn
    if (gift.hasChildrenHsd && !gift.hsdSelected) {
      return true;
    }

    const isTrackingGift =
      gift?.isTracking === true ||
      gift?.isTracking === 1 ||
      gift?.isTracking === "1";

    if (!isTrackingGift) {
      return false;
    }

    return this.getGiftProductLots(gift).length < this.getGiftRequiredQty(gift);
  },

  getIncompleteGiftLots() {
    return this.getGiftProducts().filter((gift) => {
      return this.isBlockingPromotionGift(gift) && !gift.needsChoice;
    });
  },

  getPromotionDetailGifts() {
    return this.getGiftProducts().filter(
      (gift) => !this.isBlockingPromotionGift(gift),
    );
  },

  getPromotionPendingActionCount() {
    return this.getPendingGiftChoices().length + this.getIncompleteGiftLots().length;
  },

  hasPromotionPendingActions() {
    return this.getPromotionPendingActionCount() > 0;
  },

  getPromotionSummaryHeadline() {
    const pendingActions = this.getPromotionPendingActionCount();
    if (pendingActions > 0) {
      return `${pendingActions} mục cần xử lý`;
    }

    if (this.totalDiscount > 0) {
      return "Đơn hàng đang áp dụng ưu đãi";
    }

    if (this.getTotalGiftQuantity() > 0) {
      return "Đơn hàng có quà tặng";
    }

    if (this.getTotalLoyaltyPoints() > 0) {
      return "Đơn hàng được tích điểm";
    }

    return "Khuyến mãi đã áp dụng";
  },

  togglePromotionDetails(force = null) {
    if (typeof force === "boolean") {
      this.showPromotionDetails = force;
      this.syncPromotionStateToTab();
      return;
    }

    this.showPromotionDetails = !this.showPromotionDetails;
    this.syncPromotionStateToTab();
  },

  getReceiptGiftProducts() {
    const gifts = this.getReceiptRawGiftProducts();

    // Exclude pending-choice placeholders (not actual chosen gifts)
    let filteredGifts = gifts.filter((g) => {
      if (!g || g.needsChoice) {
        return false;
      }

      return Number(g.quantity || g.qty || 0) > 0;
    });

    // Merge HSD children by parentProductId for cleaner receipt display
    const mergedGifts = [];
    const parentMap = new Map();

    for (const gift of filteredGifts) {
      if (gift.hsdSelected && gift.parentProductId) {
        const parentId = gift.parentProductId;
        if (parentMap.has(parentId)) {
          parentMap.get(parentId).quantity += gift.quantity;
        } else {
          const cleanName = (gift.productName || '').replace(/\s*\(HSD:.*?\)\s*/g, '').trim();
          const merged = { ...gift, productName: cleanName };
          parentMap.set(parentId, merged);
          mergedGifts.push(merged);
        }
      } else {
        mergedGifts.push(gift);
      }
    }

    return mergedGifts.filter((gift) => Number(gift?.quantity || gift?.qty || 0) > 0);
  },

  // === POINTS REDEMPTION ===

  async fetchCustomerPoints() {
    const tabId = this.activeTabId;

    if (!this.selectedCustomer?.tgs_person_id) {
      this.customerPoints = 0;
      this.availableRewards = [];
      this.syncPromotionStateToTab();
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
        const nextCustomerPoints = parseInt(data.data.points) || 0;

        if (this.activeTabId !== tabId) {
          const targetTab = this.orderTabs.find((item) => item.id === tabId);
          if (!targetTab) {
            return;
          }

          const targetState = this.ensureTabPromotionState(targetTab);
          targetTab.promotionState = this.clonePromotionState({
            ...targetState,
            customerPoints: nextCustomerPoints,
          });
          return;
        }

        this.customerPoints = nextCustomerPoints;
        this.syncPromotionStateToTab();
      }
    } catch (err) {
      console.error("Error fetching customer points:", err);
      if (this.activeTabId !== tabId) {
        const targetTab = this.orderTabs.find((item) => item.id === tabId);
        if (!targetTab) {
          return;
        }

        const targetState = this.ensureTabPromotionState(targetTab);
        targetTab.promotionState = this.clonePromotionState({
          ...targetState,
          customerPoints: 0,
        });
        return;
      }

      this.customerPoints = 0;
      this.syncPromotionStateToTab();
    }
  },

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

  async openRewardsModal() {
    if (!this.hasIdentifiedCustomer()) {
      this.showToast("warning", "Chọn khách thành viên để đổi quà");
      return;
    }

    this.showRewardsModal = true;
    this.loadingRewards = true;
    this.availableRewards = [];

    const formData = new FormData();
    formData.append("action", "tgs_pos_check_promotions");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");
    formData.append(
      "cart_items",
      JSON.stringify(this.getPromotionEligibleCartItems(this.getCurrentTab().cart)),
    );
    formData.append("cart_total", this.getTotalWithTax()); // dùng tổng sau giảm giá để check min_order_amount chính xác
    formData.append(
      "customer_id",
      this.selectedCustomer.tgs_person_id || this.selectedCustomer.id,
    );
    formData.append("include_rewards", "true");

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
        this.availableRewards = data.data.rewards_data.available_rewards || [];
        this.customerPoints = parseInt(
          data.data.rewards_data.customer_points || 0,
        );

        this.availableRewards = this.availableRewards.map((reward) => ({
          ...reward,
          canRedeem:
            reward.canRedeem !== undefined
              ? reward.canRedeem
              : reward.can_redeem,
          can_redeem:
            reward.can_redeem !== undefined
              ? reward.can_redeem
              : reward.canRedeem,
        }));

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

  closeRewardsModal() {
    this.showRewardsModal = false;
  },

  toggleReward(reward) {
    const existingIndex = this.selectedRewards.findIndex(
      (r) => r.index === reward.index,
    );

    if (existingIndex > -1) {
      this.selectedRewards.splice(existingIndex, 1);
    } else {
      const currentPointsUsed = this.selectedRewards.reduce(
        (sum, r) => sum + r.points,
        0,
      );
      if (currentPointsUsed + reward.points > this.customerPoints) {
        this.showToast("warning", "Không đủ điểm để đổi thêm quà này");
        return;
      }
      this.selectedRewards.push(reward);
    }
    this.calculatePointsRedemption();
  },

  toggleRewardSelection(reward) {
    if (!reward.canRedeem) {
      this.showToast("warning", "Không đủ điểm để đổi quà này");
      return;
    }

    const existingIndex = this.selectedRewards.findIndex(
      (r) => r.index === reward.index && r.promoId === reward.promoId,
    );

    if (existingIndex >= 0) {
      this.selectedRewards.splice(existingIndex, 1);
    } else {
      const totalPointsNeeded =
        this.selectedRewards.reduce((sum, r) => sum + r.points, 0) +
        reward.points;
      if (totalPointsNeeded > this.customerPoints) {
        this.showToast("warning", "Không đủ điểm để đổi thêm quà này");
        return;
      }
      this.selectedRewards.push(reward);
    }
    this.calculatePointsToDeduct();
  },

  isRewardSelected(reward) {
    return this.selectedRewards.some(
      (r) =>
        r.index === reward.index &&
        (r.promoId === undefined || r.promoId === reward.promoId),
    );
  },

  getRemainingPoints() {
    const used = this.selectedRewards.reduce((sum, r) => sum + r.points, 0);
    return Math.max(0, this.customerPoints - used);
  },

  calculatePointsRedemption() {
    this.appliedPromotions = this.appliedPromotions.filter(
      (p) => p.type !== "points_redemption",
    );
    this.totalDiscount = 0;

    if (this.selectedRewards.length > 0) {
      this.selectedRewards.forEach((reward) => {
        this.appliedPromotions.push({
          id: "redemption_" + reward.index,
          name: "Đổi: " + reward.product_name,
          type: "points_redemption",
          discount_amount: 0,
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

    this.checkPromotions();
  },

  calculatePointsToDeduct() {
    this.pointsToDeduct = this.selectedRewards.reduce(
      (sum, r) => sum + r.points,
      0,
    );
  },

  confirmRewardSelection() {
    if (this.selectedRewards.length === 0) {
      this.showToast("warning", "Vui lòng chọn ít nhất 1 quà");
      return;
    }

    this.appliedPromotions = this.appliedPromotions.filter(
      (promo) => promo.type !== "points_redemption",
    );

    for (const reward of this.selectedRewards) {
      const calculatedResult = {
        redeemed: true,
        points_used: reward.points,
        selected_reward_index: reward.index,
        reward_type: reward.reward_type || "product",
        reward_code: reward.reward_code || "",
      };

      if ((reward.reward_type || "product") === "voucher") {
        calculatedResult.voucher_prefix = reward.voucher_prefix || "";
        calculatedResult.discount_type = reward.discount_type || "fixed";
        calculatedResult.discount_value = reward.discount_value || 0;
        calculatedResult.max_discount = reward.max_discount || 0;
        calculatedResult.min_order_amount = reward.min_order_amount || 0;
        calculatedResult.voucher_quantity =
          reward.voucher_quantity || reward.quantity || 1;
      } else {
        calculatedResult.gift_product_id = reward.product_id;
        calculatedResult.gift_product_name = reward.product_name;
        calculatedResult.gift_quantity = reward.quantity || 1;
        calculatedResult.is_tracking = reward.is_tracking || 0;
      }

      this.appliedPromotions.push({
        id: reward.promoId || "redemption_" + reward.index,
        name: "Đổi: " + (reward.product_name || "Quà tặng"),
        type: "points_redemption",
        calculated_result: calculatedResult,
      });
    }

    this.calculatePointsToDeduct();

    for (const reward of this.selectedRewards) {
      const promo = this.appliedPromotions.find((p) => p.id === reward.promoId);
      if (promo) {
        promo.calculated_result = {
          ...promo.calculated_result,
          redeemed: true,
          points_used: reward.points,
          selected_reward_index: reward.index,
          reward_type: reward.reward_type || "product",
          reward_code: reward.reward_code || "",
        };

        if ((reward.reward_type || "product") === "voucher") {
          promo.calculated_result.voucher_prefix = reward.voucher_prefix || "";
          promo.calculated_result.discount_type =
            reward.discount_type || "fixed";
          promo.calculated_result.discount_value = reward.discount_value || 0;
          promo.calculated_result.max_discount = reward.max_discount || 0;
          promo.calculated_result.min_order_amount =
            reward.min_order_amount || 0;
          promo.calculated_result.voucher_quantity =
            reward.voucher_quantity || reward.quantity || 1;
          delete promo.calculated_result.gift_product_id;
          delete promo.calculated_result.gift_product_name;
          delete promo.calculated_result.gift_quantity;
        } else {
          promo.calculated_result.gift_product_id = reward.product_id;
          promo.calculated_result.gift_product_name = reward.product_name;
          promo.calculated_result.gift_quantity = reward.quantity || 1;
        }
      }
    }

    this.showToast(
      "success",
      `Đã chọn ${this.selectedRewards.length} quà đổi điểm`,
    );
    this.closeRewardsModal();
  },

  clearSelectedRewards() {
    this.selectedRewards = [];
    this.pointsToDeduct = 0;

    this.appliedPromotions = this.appliedPromotions.filter(
      (promo) => promo.type !== "points_redemption",
    );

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
        delete promo.calculated_result.reward_type;
        delete promo.calculated_result.reward_code;
        delete promo.calculated_result.voucher_prefix;
        delete promo.calculated_result.discount_type;
        delete promo.calculated_result.discount_value;
        delete promo.calculated_result.max_discount;
        delete promo.calculated_result.min_order_amount;
        delete promo.calculated_result.voucher_quantity;
      }
    }
  },

  getReceiptPointsUsed() {
    if (this.lastOrderPointsUsed > 0) return this.lastOrderPointsUsed;
    return this.pointsToDeduct;
  },
};
