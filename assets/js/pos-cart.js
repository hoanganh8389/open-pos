/**
 * POS Cart Module - Cart operations, lot management, quantity management, totals
 */
window.posCartMethods = {
  getDefaultVariantSummary() {
    return "Không có biến thể";
  },

  isNoVariantSummary(summary) {
    const normalized = String(summary || "").trim();
    return (
      normalized === "" ||
      normalized === "Khong co bien the" ||
      normalized === "Không có biến thể"
    );
  },

  hasDisplayValue(value) {
    const normalized = String(value ?? "")
      .replace(/\u00A0/g, " ")
      .trim();

    return (
      normalized !== "" &&
      normalized !== "-" &&
      normalized !== "–" &&
      normalized !== "—"
    );
  },

  normalizeVariantComboKey(comboHash) {
    return comboHash === null || comboHash === undefined || comboHash === ""
      ? "__NONE__"
      : comboHash;
  },

  buildVariantSummary(variantInfo = [], fallbackSummary = "") {
    if (fallbackSummary) {
      return this.isNoVariantSummary(fallbackSummary)
        ? this.getDefaultVariantSummary()
        : fallbackSummary;
    }

    if (!Array.isArray(variantInfo) || variantInfo.length === 0) {
      return this.getDefaultVariantSummary();
    }

    const parts = variantInfo
      .map((variant) => {
        const label = variant?.variant_label || "";
        const value = variant?.variant_value || "";
        if (label && value) {
          return `${label}: ${value}`;
        }
        return value || label || "";
      })
      .filter(Boolean);

    return parts.length > 0 ? parts.join(" | ") : this.getDefaultVariantSummary();
  },

  getDisplayCartItems(cartItems = null) {
    const sourceItems = Array.isArray(cartItems)
      ? cartItems
      : this.getCurrentTab()?.cart || [];
    const groupedItems = [];
    const groupMap = new Map();

    sourceItems.forEach((item, itemIndex) => {
      const groupKey = String(
        item?.tgsProductId ||
          item?.productId ||
          item?.barcodeMain ||
          item?.barcode_main ||
          item?.name ||
          itemIndex,
      );
      const effectiveLotBarcodes = Array.isArray(item?.lotBarcodes)
        ? item.lotBarcodes
        : [];
      const effectiveLotDetails = Array.isArray(item?.lotDetails) && item.lotDetails.length > 0
        ? item.lotDetails.map((lot) => ({ ...lot }))
        : effectiveLotBarcodes.map((barcode) => ({ barcode }));

      if (!groupMap.has(groupKey)) {
        const initialLotBarcodes = [...effectiveLotBarcodes];

        const groupedItem = {
          ...item,
          displayKey: `display_${groupKey}`,
          sourceCartKeys: item?.cartKey ? [item.cartKey] : [],
          sourceItems: [item],
          lotDetails: effectiveLotDetails,
          lotBarcodes: initialLotBarcodes,
          qty: initialLotBarcodes.length || item?.qty || 0,
          stockQty: Number(item?.stockQty || 0),
        };

        groupMap.set(groupKey, groupedItem);
        groupedItems.push(groupedItem);
        return;
      }

      const groupedItem = groupMap.get(groupKey);
      groupedItem.sourceItems.push(item);
      if (item?.cartKey) {
        groupedItem.sourceCartKeys.push(item.cartKey);
      }

      groupedItem.lotBarcodes = groupedItem.lotBarcodes.concat(effectiveLotBarcodes);
      groupedItem.lotDetails = groupedItem.lotDetails.concat(effectiveLotDetails);

      groupedItem.qty += effectiveLotBarcodes.length || item?.qty || 0;
      groupedItem.stockQty += Number(item?.stockQty || 0);
    });

    return groupedItems.map((groupedItem) => {
      const variantSummaries = [
        ...new Set(
          groupedItem.sourceItems
            .map((item) => item?.variantSummary || "")
            .filter((summary) => summary && !this.isNoVariantSummary(summary)),
        ),
      ];
      const notes = [
        ...new Set(
          groupedItem.sourceItems
            .map((item) => item?.note || "")
            .filter(Boolean),
        ),
      ];
      const variantComboHashes = [
        ...new Set(
          groupedItem.sourceItems
            .map((item) => item?.variantComboHash ?? null)
            .filter((value) => value !== null && value !== ""),
        ),
      ];

      return {
        ...groupedItem,
        variantSummary:
          variantSummaries.length > 0
            ? variantSummaries.join(" | ")
            : this.buildVariantSummary([], groupedItem.variantSummary || ""),
        note: notes.length === 1 ? notes[0] : "",
        variantComboHash:
          variantComboHashes.length === 1 ? variantComboHashes[0] : null,
        variantInfo:
          variantComboHashes.length === 1
            ? groupedItem.sourceItems[0]?.variantInfo || []
            : [],
      };
    });
  },

  getRawCartItemsForDisplayItem(item) {
    const tab = this.getCurrentTab();
    if (!tab || !Array.isArray(tab.cart) || !item) {
      return [];
    }

    if (Array.isArray(item.sourceCartKeys) && item.sourceCartKeys.length > 0) {
      return tab.cart.filter((cartItem) => item.sourceCartKeys.includes(cartItem.cartKey));
    }

    if (item.cartKey) {
      return tab.cart.filter((cartItem) => cartItem.cartKey === item.cartKey);
    }

    return [];
  },

  resetLotSelectionState() {
    this.selectedLots = [];
    this.selectedLotDetailsByBarcode = {};
    this.availableLots = [];
    this.availableVariantCombos = [];
    this.selectedVariantComboHash = "";
    this.lotSearch = "";
  },

  getSelectedVariantCombo() {
    return (
      this.availableVariantCombos.find(
        (combo) => combo.variant_key === this.selectedVariantComboHash,
      ) || null
    );
  },

  async loadProductVariantCombos(product) {
    this.isLoadingVariantCombos = true;
    try {
      const formData = new FormData();
      formData.append("action", "tgs_pos_get_product_variant_combos");
      formData.append(
        "product_id",
        product?.tgs_product_id || product?.tgsProductId || product?.id || 0,
      );
      formData.append("product_sku", product?.sku || "");
      formData.append("nonce", window.posTailwindConfig?.tgsNonce || "");

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        {
          method: "POST",
          body: formData,
        },
      );

      const data = await response.json();
      if (!data.success) {
        this.availableVariantCombos = [];
        return [];
      }

      this.availableVariantCombos = (data.data?.combos || []).map((combo) => ({
        ...combo,
        variant_key: this.normalizeVariantComboKey(combo.variant_combo_hash),
        variant_summary: this.buildVariantSummary(
          combo.variant_info || [],
          combo.variant_summary || "",
        ),
      }));

      return this.availableVariantCombos;
    } catch (error) {
      console.error("Error loading product variant combos:", error);
      this.availableVariantCombos = [];
      return [];
    } finally {
      this.isLoadingVariantCombos = false;
    }
  },

  async prepareTrackingProductSelection(product, preferredVariantComboHash = "") {
    this.selectedProductForLot = {
      ...product,
      id: product?.tgs_product_id || product?.tgsProductId || product?.id,
      tgs_product_id: product?.tgs_product_id || product?.tgsProductId || product?.id,
      tgsProductId: product?.tgs_product_id || product?.tgsProductId || product?.id,
      isTracking: true,
      is_tracking: true,
      stockQty: product?.stock_qty ?? product?.stockQty ?? 0,
      stock_qty: product?.stock_qty ?? product?.stockQty ?? 0,
      variantComboHash: product?.variantComboHash || product?.variant_combo_hash || null,
      variantInfo: product?.variantInfo || product?.variant_info || [],
      variantSummary: this.buildVariantSummary(
        product?.variantInfo || product?.variant_info || [],
        product?.variantSummary || product?.variant_summary || "",
      ),
    };
    this.selectedLots = [];
    this.selectedLotDetailsByBarcode = {};
    this.availableLots = [];
    this.lotSearch = "";

    const combos = await this.loadProductVariantCombos(this.selectedProductForLot);
    const activeCombos = combos.filter((combo) => (combo.available_count || 0) > 0);
    const effectiveCombos = activeCombos.length > 0 ? activeCombos : combos;
    const preferredKey = this.normalizeVariantComboKey(
      preferredVariantComboHash || this.selectedProductForLot.variantComboHash,
    );

    if (effectiveCombos.length > 0) {
      const chosenCombo =
        effectiveCombos.find((combo) => combo.variant_key === preferredKey) ||
        effectiveCombos[0];

      this.selectedVariantComboHash = chosenCombo?.variant_key || "";
      this.selectedProductForLot.variantComboHash =
        chosenCombo?.variant_combo_hash ?? null;
      this.selectedProductForLot.variantInfo = chosenCombo?.variant_info || [];
      this.selectedProductForLot.variantSummary =
        this.buildVariantSummary([], chosenCombo?.variant_summary || "");
    } else {
      this.selectedVariantComboHash = "";
      this.selectedProductForLot.variantComboHash = null;
      this.selectedProductForLot.variantInfo = [];
      this.selectedProductForLot.variantSummary = this.getDefaultVariantSummary();
    }

    await this.loadProductLots(this.selectedProductForLot.id);

    if (this.availableLots.length > 0) {
      this.showLotSelectionModal = true;
    } else {
      this.showLotSelectionModal = false;
      this.showToast("warning", "Không còn mã nào khả dụng");
    }
  },

  async handleVariantComboChange(comboKey) {
    if (!this.selectedProductForLot) return;

    const wasPromotionDetailsOpen = this.showPromotionDetails === true;

    this.selectedVariantComboHash = comboKey;
    const selectedCombo = this.getSelectedVariantCombo();
    this.selectedProductForLot.variantComboHash =
      selectedCombo?.variant_combo_hash ?? null;
    this.selectedProductForLot.variantInfo = selectedCombo?.variant_info || [];
    this.selectedProductForLot.variantSummary =
      this.buildVariantSummary([], selectedCombo?.variant_summary || "");
    await this.loadProductLots(this.selectedProductForLot.id);

    if (wasPromotionDetailsOpen) {
      this.togglePromotionDetails(true);
    }
  },

  getSelectedLotDetail(lotBarcode) {
    if (!lotBarcode) return null;

    const cachedLotDetail = this.selectedLotDetailsByBarcode?.[lotBarcode];
    if (cachedLotDetail) {
      return cachedLotDetail;
    }

    const availableLot = Array.isArray(this.availableLots)
      ? this.availableLots.find((lot) => lot.barcode === lotBarcode)
      : null;

    if (!availableLot) {
      return null;
    }

    const normalizedLotDetail = this.buildLotDetail(availableLot, this.selectedProductForLot || {});
    if (!this.selectedLotDetailsByBarcode) {
      this.selectedLotDetailsByBarcode = {};
    }
    this.selectedLotDetailsByBarcode[lotBarcode] = normalizedLotDetail;
    return normalizedLotDetail;
  },

  buildProductForSelectedLot(lotDetail) {
    return {
      ...this.selectedProductForLot,
      id:
        this.selectedProductForLot?.tgs_product_id ||
        this.selectedProductForLot?.id,
      tgsProductId:
        this.selectedProductForLot?.tgs_product_id ||
        this.selectedProductForLot?.id,
      isTracking:
        !!this.selectedProductForLot?.is_tracking ||
        !!this.selectedProductForLot?.isTracking,
      variantComboHash: lotDetail?.variant_combo_hash ?? null,
      variantInfo: lotDetail?.variant_info || [],
      variantSummary: this.buildVariantSummary(
        lotDetail?.variant_info || [],
        lotDetail?.variant_summary || "",
      ),
    };
  },

  buildLotDetail(lotInfo = {}, product = {}) {
    const variantInfo = lotInfo?.variant_info || product?.variantInfo || [];
    return {
      lot_id: lotInfo?.lot_id || 0,
      barcode: lotInfo?.barcode || lotInfo?.lot_barcode || "",
      lot_code: lotInfo?.lot_code || null,
      mfg_date: lotInfo?.mfg_date || null,
      exp_date: lotInfo?.exp_date || null,
      days_remaining: lotInfo?.days_remaining ?? null,
      variant_combo_hash:
        lotInfo?.variant_combo_hash ?? product?.variantComboHash ?? null,
      variant_info: variantInfo,
      variant_summary: this.buildVariantSummary(
        variantInfo,
        lotInfo?.variant_summary || product?.variantSummary || "",
      ),
    };
  },

  /**
   * Load danh sách lot của sản phẩm
   */
  async loadProductLots(productId) {
    this.lotSearch = "";
    try {
      const tgs_product_id =
        this.selectedProductForLot?.tgs_product_id ||
        this.selectedProductForLot?.id ||
        productId;

      const formData = new FormData();
      formData.append("action", "tgs_pos_get_product_lots");
      formData.append("product_id", tgs_product_id);
      formData.append("quantity", 1);
      if (this.selectedVariantComboHash) {
        formData.append("variant_combo_hash", this.selectedVariantComboHash);
      }
      if (this.lotSearch) {
        formData.append("search", this.lotSearch);
      }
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
        this.availableLots = (data.data.lots || []).map((lot) => ({
          ...lot,
          variant_info: lot.variant_info || [],
          variant_summary: this.buildVariantSummary(
            lot.variant_info || [],
            lot.variant_summary || "",
          ),
        }));
        this.availableLots.forEach((lot) => {
          if (Array.isArray(this.selectedLots) && this.selectedLots.includes(lot.barcode)) {
            this.selectedLotDetailsByBarcode[lot.barcode] = this.buildLotDetail(
              lot,
              this.selectedProductForLot || {},
            );
          }
        });
        if (this.selectedProductForLot) {
          this.selectedProductForLot.stock_qty = data.data.total || this.availableLots.length;
          this.selectedProductForLot.stockQty = data.data.total || this.availableLots.length;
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
        (lot.lot_code || "").toLowerCase().includes(term) ||
        (lot.variant_summary || "").toLowerCase().includes(term),
    );
  },

  toggleLotSelection(lotBarcode) {
    const index = this.selectedLots.indexOf(lotBarcode);
    if (index > -1) {
      this.selectedLots.splice(index, 1);
      if (this.selectedLotDetailsByBarcode?.[lotBarcode]) {
        delete this.selectedLotDetailsByBarcode[lotBarcode];
      }
    } else {
      this.selectedLots.push(lotBarcode);
      this.getSelectedLotDetail(lotBarcode);
    }
  },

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

  toggleLotWithCart(lotBarcode) {
    if (this.isLotInCart(lotBarcode)) {
      const tab = this.getCurrentTab();
      for (const item of tab.cart) {
        if (
          Array.isArray(item.lotBarcodes) &&
          item.lotBarcodes.includes(lotBarcode)
        ) {
          this.removeLot(item, lotBarcode);
          this.showToast("info", "Đã xóa mã khỏi giỏ hàng");
          break;
        }
      }
    } else {
      this.toggleLotSelection(lotBarcode);
    }
  },

  confirmLotSelection() {
    if (this.selectedLots.length === 0) {
      this.showToast("warning", "Vui lòng chọn ít nhất 1 mã");
      return;
    }

    if (!this.selectedProductForLot) {
      this.showToast("error", "Lỗi: Không có sản phẩm được chọn");
      return;
    }

    const shouldRefocusProductSearchAfterAdd = !!this.selectedProductForLot
      ? !!this.selectedProductForLot._refocusProductSearchAfterAdd
      : false;
    const lotCount = this.selectedLots.length;
    const wasPromotionDetailsOpen = this.showPromotionDetails === true;

    this.selectedLots.forEach((lotBarcode) => {
      const lotDetail = this.getSelectedLotDetail(lotBarcode);
      const product = this.buildProductForSelectedLot(lotDetail);
      this.addToCartWithLot(product, lotBarcode, lotDetail);
    });

    this.showLotSelectionModal = false;
    this.selectedProductForLot = null;
    this.selectedLots = [];
    this.selectedLotDetailsByBarcode = {};
    this.availableLots = [];
    this.availableVariantCombos = [];
    this.selectedVariantComboHash = "";
    this.keyword = "";
    this.searchResults = [];

    if (wasPromotionDetailsOpen) {
      this.togglePromotionDetails(true);
    }

    this.showToast("success", "Đã thêm " + lotCount + " mã vào giỏ hàng");

    if (
      shouldRefocusProductSearchAfterAdd &&
      typeof this.handleSuccessfulProductAdd === "function"
    ) {
      this.handleSuccessfulProductAdd();
    }
  },

  addProductFromLotBarcode(lotData) {
    const product = {
      id: lotData.tgs_product_id,
      name: lotData.product_name,
      price: lotData.price,
      image: lotData.image,
      barcodeMain: lotData.barcode_main,
      isTracking: lotData.is_tracking,
      stockQty: lotData.stock_qty,
      tgsProductId: lotData.tgs_product_id,
      regularPrice: lotData.price,
      salePrice: null,
      variantComboHash: lotData.variant_combo_hash || null,
      variantInfo: lotData.variant_info || [],
      variantSummary: this.buildVariantSummary(
        lotData.variant_info || [],
        lotData.variant_summary || "",
      ),
    };
    this.addToCartWithLot(
      product,
      lotData.lot_barcode,
      this.buildLotDetail(
        {
          lot_id: lotData.lot_id,
          barcode: lotData.lot_barcode,
          lot_code: lotData.lot_code,
          mfg_date: lotData.mfg_date,
          exp_date: lotData.exp_date,
          variant_combo_hash: lotData.variant_combo_hash,
          variant_info: lotData.variant_info,
          variant_summary: lotData.variant_summary,
        },
        product,
      ),
    );
  },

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

  getTabIndexForLot(lotBarcode) {
    if (!lotBarcode) return 0;
    const currentTabId = this.activeTabId;

    for (let i = 0; i < this.orderTabs.length; i++) {
      const tab = this.orderTabs[i];
      if (tab.id === currentTabId) continue;

      if (Array.isArray(tab.cart)) {
        const hasLot = tab.cart.some(
          (item) =>
            Array.isArray(item.lotBarcodes) &&
            item.lotBarcodes.includes(lotBarcode),
        );
        if (hasLot) {
          return i + 1;
        }
      }
    }
    return 0;
  },

  getUsedLotBarcodesForProduct(productId) {
    const usedBarcodes = new Set();
    this.orderTabs.forEach((tab) => {
      if (Array.isArray(tab.cart)) {
        tab.cart.forEach((item) => {
          if (item.productId === productId && Array.isArray(item.lotBarcodes)) {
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

  getUsedQuantityForProduct(productId) {
    let totalQty = 0;
    this.orderTabs.forEach((tab) => {
      if (Array.isArray(tab.cart)) {
        tab.cart.forEach((item) => {
          if (item.productId === productId && Array.isArray(item.lotBarcodes)) {
            totalQty += item.lotBarcodes.length;
          }
        });
      }
    });
    return totalQty;
  },

  addToCartWithLot(product, lotBarcode, lotDetail = null) {
    const tab = this.getCurrentTab();
    const effectiveVariantKey = this.normalizeVariantComboKey(
      product?.variantComboHash ?? lotDetail?.variant_combo_hash ?? null,
    );

    const existingIndex = tab.cart.findIndex(
      (item) =>
        item.productId === product.id &&
        this.normalizeVariantComboKey(item.variantComboHash) === effectiveVariantKey,
    );

    if (lotBarcode && this.isLotUsedInOtherTabs(lotBarcode, tab.id)) {
      this.showToast("warning", "Mã này đang ở hóa đơn khác, không thể thêm.");
      return;
    }

    if (existingIndex !== -1) {
      const existingItem = tab.cart[existingIndex];

      if (lotBarcode && !existingItem.lotBarcodes.includes(lotBarcode)) {
        existingItem.lotBarcodes.push(lotBarcode);
        if (lotDetail) {
          if (!existingItem.lotDetails) {
            existingItem.lotDetails = [];
          }
          existingItem.lotDetails.push(lotDetail);
        }
        existingItem.qty = existingItem.lotBarcodes.length;
        existingItem.variantComboHash =
          existingItem.variantComboHash ?? product.variantComboHash ?? null;
        existingItem.variantInfo =
          existingItem.variantInfo?.length > 0
            ? existingItem.variantInfo
            : product.variantInfo || lotDetail?.variant_info || [];
        existingItem.variantSummary = this.buildVariantSummary(
          existingItem.variantInfo || lotDetail?.variant_info || [],
          existingItem.variantSummary ||
            product.variantSummary ||
            lotDetail?.variant_summary ||
            "",
        );

        if (this.isMobile && !this.mobileCartExpanded) {
          this.expandMobileCart();
        }
      }

      if (product.stockQty !== undefined) {
        existingItem.stockQty = product.stockQty;
      } else if (product.stock_qty !== undefined) {
        existingItem.stockQty = product.stock_qty;
      }
    } else {
      const cartKey = `${product.id}_${Date.now()}`;
      tab.cart.push({
        cartKey: cartKey,
        productId: product.id,
        tgsProductId: product.tgsProductId || null,
        image: product.image,
        name: product.name,
        price: product.price,
        priceBeforeTax:
          product.priceBeforeTax || product.price_before_tax || product.price,
        tax: product.tax ?? 0,
        regularPrice: product.regularPrice || product.price,
        salePrice: product.salePrice,
        qty: lotBarcode ? 1 : 0,
        barcodeMain: product.barcodeMain || "",
        lotBarcodes: lotBarcode ? [lotBarcode] : [],
        lotDetails: lotDetail ? [lotDetail] : [],
        stockQty: product.stockQty ?? product.stock_qty ?? 0,
        isTracking: product.isTracking || false,
        variantComboHash: product.variantComboHash ?? null,
        variantInfo: product.variantInfo || lotDetail?.variant_info || [],
        variantSummary: this.buildVariantSummary(
          product.variantInfo || lotDetail?.variant_info || [],
          product.variantSummary || lotDetail?.variant_summary || "",
        ),
      });

      if (this.isMobile && !this.mobileCartExpanded) {
        this.expandMobileCart();
      }
    }

    this.updateChange();
    this.checkPromotions();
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
    return this.getDisplayCartItems().length;
  },

  removeLot(item, lotBarcode) {
    const tab = this.getCurrentTab();
    const rawItems = this.getRawCartItemsForDisplayItem(item);
    const rawItem = rawItems.find(
      (cartItem) =>
        Array.isArray(cartItem.lotBarcodes) &&
        cartItem.lotBarcodes.includes(lotBarcode),
    );

    if (!rawItem) return;

    const lotIndex = rawItem.lotBarcodes.findIndex((code) => code === lotBarcode);
    if (lotIndex > -1) {
      rawItem.lotBarcodes.splice(lotIndex, 1);
      if (Array.isArray(rawItem.lotDetails) && rawItem.lotDetails.length > 0) {
        rawItem.lotDetails = rawItem.lotDetails.filter(
          (lot) => (lot?.barcode || "") !== lotBarcode,
        );
      }
      rawItem.qty = rawItem.lotBarcodes.length;
    }

    if (rawItem.lotBarcodes.length === 0) {
      const index = tab.cart.findIndex((cartItem) => cartItem.cartKey === rawItem.cartKey);
      if (index > -1) {
        tab.cart.splice(index, 1);
      }
    }

    this.updateChange();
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
      variantSummary: item.variantSummary || "",
      lotBarcodes: item.lotBarcodes || [],
      lotDetails: item.lotDetails || [],
    };
    this.showProductDetailModal = true;
  },

  closeProductDetail() {
    this.showProductDetailModal = false;
    this.productDetail = null;
  },

  async openLotModalFromCart(item) {
    const rawItems = this.getRawCartItemsForDisplayItem(item);
    const preferredVariantComboHash =
      rawItems.length === 1 ? rawItems[0]?.variantComboHash || "" : "";
    const product = {
      id: item.productId,
      tgs_product_id: item.tgsProductId || item.productId,
      name: item.name,
      image: item.image,
      price: item.price,
      barcode_main: item.barcodeMain,
      stock_qty: item.stockQty,
      is_tracking: true,
      variantComboHash: preferredVariantComboHash || null,
      variantInfo: rawItems.length === 1 ? rawItems[0]?.variantInfo || [] : [],
      variantSummary:
        rawItems.length === 1
          ? this.buildVariantSummary([], rawItems[0]?.variantSummary || "")
          : this.getDefaultVariantSummary(),
    };

    await this.prepareTrackingProductSelection(product, preferredVariantComboHash);
  },

  async addQtyNonTracking(item, qtyToAdd = 1) {
    await this.setQtyNonTracking(item, item.lotBarcodes.length + qtyToAdd);
  },

  decreaseQtyNonTracking(item, qtyToRemove = 1) {
    const currentQty = item.lotBarcodes ? item.lotBarcodes.length : 0;
    const newQty = Math.max(0, currentQty - qtyToRemove);

    if (newQty === 0) {
      const tab = this.getCurrentTab();
      const index = tab.cart.findIndex((i) => i.cartKey === item.cartKey);
      if (index > -1) {
        tab.cart.splice(index, 1);
      }
    } else {
      while (item.lotBarcodes.length > newQty && item.lotBarcodes.length > 0) {
        item.lotBarcodes.pop();
      }
      item.qty = item.lotBarcodes.length;
    }
    this.updateChange();
    this.$nextTick(() => {
      this.checkPromotions();
    });
  },

  async setQtyNonTracking(item, newQty) {
    const currentQty = item.lotBarcodes ? item.lotBarcodes.length : 0;
    newQty = parseInt(newQty) || 0;
    const tgs_product_id = item.tgsProductId || item.productId;

    if (newQty < 0) newQty = 0;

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
      this.decreaseQtyNonTracking(item, currentQty - newQty);
      return;
    }

    const qtyToAdd = newQty - currentQty;

    for (let i = 0; i < qtyToAdd; i++) {
      const dummyBarcode = `NO_TRACK_${tgs_product_id}_${Date.now()}_${Math.random()
        .toString(36)
        .substr(2, 9)}`;
      item.lotBarcodes.push(dummyBarcode);
    }

    item.qty = item.lotBarcodes.length;
    this.updateChange();
    this.$nextTick(() => {
      this.checkPromotions();
    });
  },

  // === BASIC CART OPERATIONS ===

  addToCart(product) {
    if (!product.inStock) return;
    this.addToCartWithLot(product, null);
  },

  removeFromCart(item) {
    const tab = this.getCurrentTab();
    const rawItems = this.getRawCartItemsForDisplayItem(item);
    if (rawItems.length === 0) return;

    tab.cart = tab.cart.filter(
      (cartItem) => !rawItems.some((rawItem) => rawItem.cartKey === cartItem.cartKey),
    );
    this.updateChange();
    this.checkPromotions();
  },

  addQty(item, qty) {
    const tab = this.getCurrentTab();
    const index = tab.cart.findIndex((i) => i.cartKey === item.cartKey);
    if (index === -1) return;

    const afterAdd = item.qty + qty;
    if (afterAdd <= 0) {
      tab.cart.splice(index, 1);
    } else {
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
    this.checkPromotions();
  },

  clearCart() {
    const tab = this.getCurrentTab();
    tab.cart = [];
    this.cash = 0;
    this.change = 0;
    this.orderNote = "";
    this.resetPromotions();
    this.giftProductLots = {};
    if (typeof this.clearCartStorage === "function") {
      this.clearCartStorage();
    }
  },

  // === CART TOTALS ===

  getTotalPrice() {
    const tab = this.getCurrentTab();
    return tab.cart.reduce((total, item) => {
      const qty = item.lotBarcodes?.length || item.qty || 0;
      return total + qty * item.price;
    }, 0);
  },

  getTotalTax() {
    const tab = this.getCurrentTab();
    return tab.cart.reduce((total, item) => {
      const qty = item.lotBarcodes?.length || item.qty || 0;
      const priceAfterTax = parseFloat(item.price || 0);
      const priceBeforeTax = parseFloat(item.priceBeforeTax || item.price || 0);
      return total + (priceAfterTax - priceBeforeTax) * qty;
    }, 0);
  },

  getSubtotalBeforeTax() {
    const tab = this.getCurrentTab();
    return tab.cart.reduce((total, item) => {
      const qty = item.lotBarcodes?.length || item.qty || 0;
      const priceBeforeTax = parseFloat(item.priceBeforeTax || item.price || 0);
      return total + priceBeforeTax * qty;
    }, 0);
  },

  getTotalWithTax() {
    const subtotal = this.getTotalPrice();
    const afterDiscount = subtotal - (this.totalDiscount || 0);
    return Math.max(0, afterDiscount);
  },

  getSubtotalBeforeDiscount() {
    return this.getTotalPrice();
  },

  getItemTax(item) {
    const qty = item.lotBarcodes?.length || item.qty || 0;
    const priceAfterTax = parseFloat(item.price || 0);
    const priceBeforeTax = parseFloat(item.priceBeforeTax || item.price || 0);
    return (priceAfterTax - priceBeforeTax) * qty;
  },

  getItemTotalWithTax(item) {
    const qty = item.lotBarcodes?.length || item.qty || 0;
    return qty * item.price;
  },
};
