/**
 * POS Cart Module - Cart operations, lot management, quantity management, totals
 */
window.posCartMethods = {
  /**
   * Load danh sách lot của sản phẩm
   */
  async loadProductLots(productId) {
    this.selectedLots = [];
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

  toggleLotSelection(lotBarcode) {
    const index = this.selectedLots.indexOf(lotBarcode);
    if (index > -1) {
      this.selectedLots.splice(index, 1);
    } else {
      this.selectedLots.push(lotBarcode);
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

    const lotCount = this.selectedLots.length;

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

    this.selectedLots.forEach((lotBarcode) => {
      const lotInfo = this.availableLots.find((l) => l.barcode === lotBarcode);
      const lotDetail = {
        barcode: lotBarcode,
        exp_date: lotInfo?.exp_date || null,
        lot_code: lotInfo?.lot_code || null,
        mfg_date: lotInfo?.mfg_date || null,
      };
      this.addToCartWithLot(product, lotBarcode, lotDetail);
    });

    this.showLotSelectionModal = false;
    this.selectedProductForLot = null;
    this.selectedLots = [];
    this.availableLots = [];
    this.keyword = "";
    this.searchResults = [];

    this.showToast("success", "Đã thêm " + lotCount + " mã vào giỏ hàng");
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
    };
    this.addToCartWithLot(product, lotData.lot_barcode);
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

    const existingIndex = tab.cart.findIndex(
      (item) => item.productId === product.id,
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
    const tab = this.getCurrentTab();
    return tab.cart.length;
  },

  removeLot(item, lotBarcode) {
    const tab = this.getCurrentTab();
    const index = tab.cart.findIndex((i) => i.cartKey === item.cartKey);
    if (index === -1) return;

    const lotIndex = item.lotBarcodes.findIndex((code) => code === lotBarcode);
    if (lotIndex > -1) {
      item.lotBarcodes.splice(lotIndex, 1);
      item.qty = item.lotBarcodes.length;
    }

    if (item.lotBarcodes.length === 0) {
      tab.cart.splice(index, 1);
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
      lotBarcodes: item.lotBarcodes || [],
    };
    this.showProductDetailModal = true;
  },

  closeProductDetail() {
    this.showProductDetailModal = false;
    this.productDetail = null;
  },

  async openLotModalFromCart(item) {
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
    const index = tab.cart.findIndex((i) => i.cartKey === item.cartKey);
    if (index > -1) {
      tab.cart.splice(index, 1);
      this.updateChange();
      this.checkPromotions();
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
