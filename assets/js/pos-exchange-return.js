window.posExchangeReturnMethods = {
  createExchangeReturnState() {
    return {
      loadingOrders: false,
      loadingSale: false,
      submitting: false,
      orders: [],
      selectedSale: null,
      selectedSaleId: 0,
      selectedSaleCode: "",
      // Phiếu tách mã Z / phiếu gốc của đơn đang hoàn — chỉ để gợi ý
      promoSplit: null,
      parentSale: null,
      exportLedgerId: 0,
      saleItems: [],
      reason: "",
      replacementNote: "",
      error: "",
      orderPickerError: "",
      orderPickerOpen: false,
      lastResult: null,
    };
  },

  getEmptyExchangeReturnState() {
    return this.createExchangeReturnState();
  },

  canOpenExchangeReturn() {
    return !!(typeof this.hasIdentifiedCustomer === "function" && this.hasIdentifiedCustomer());
  },

  formatExchangeReturnDateTime(value) {
    const source = String(value || "").trim();
    if (!source) {
      return "";
    }

    const normalized = source.replace(" ", "T");
    const date = new Date(normalized);
    if (!Number.isNaN(date.getTime())) {
      const day = String(date.getDate()).padStart(2, "0");
      const month = String(date.getMonth() + 1).padStart(2, "0");
      const year = String(date.getFullYear());
      const hours = String(date.getHours()).padStart(2, "0");
      const minutes = String(date.getMinutes()).padStart(2, "0");
      return `${day}/${month}/${year} ${hours}:${minutes}`;
    }

    const match = source.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/);
    if (!match) {
      return source;
    }

    return `${match[3]}/${match[2]}/${match[1]} ${match[4] || "00"}:${match[5] || "00"}`;
  },

  formatExchangeReturnDate(value) {
    const source = String(value || "").trim();
    if (!source) {
      return "--";
    }

    const isoMatch = source.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (isoMatch) {
      return `${isoMatch[3]}/${isoMatch[2]}/${isoMatch[1]}`;
    }

    const vnMatch = source.match(/^(\d{2})\/(\d{2})\/(\d{4})/);
    if (vnMatch) {
      return `${vnMatch[1]}/${vnMatch[2]}/${vnMatch[3]}`;
    }

    const normalized = source.replace(" ", "T");
    const date = new Date(normalized);
    if (!Number.isNaN(date.getTime())) {
      const day = String(date.getDate()).padStart(2, "0");
      const month = String(date.getMonth() + 1).padStart(2, "0");
      const year = String(date.getFullYear());
      return `${day}/${month}/${year}`;
    }

    return source.split(" ")[0] || source;
  },

  getExchangeReturnDraftCustomerId() {
    return String(this.selectedCustomer?.id || this.selectedCustomer?.tgs_person_id || "").trim();
  },

  normalizeExchangeReturnItem(item, index = 0) {
    const unitRatio = Math.max(1, Number(item?.unit_ratio || item?.selectedSaleUnitRatio || 1));
    const soldQty = Math.max(0, Number(item?.sold_qty || 0));
    const remainingQty = Math.max(0, Number(item?.remaining_qty || 0));
    const soldUnitQty = Math.max(0, Number(item?.sold_unit_qty ?? item?.unit_quantity ?? (soldQty / unitRatio)));
    const remainingUnitQty = Math.max(0, Number(item?.remaining_unit_qty ?? (remainingQty / unitRatio)));
    const unitPrice = Math.max(0, Number(item?.unit_price ?? item?.price ?? 0));

    return {
      ...item,
      rowKey: item?.rowKey || `exchange_return_${item?.source_item_id || index}`,
      selected: !!item?.selected,
      return_qty: Math.max(0, Number(item?.return_qty || 0)),
      max_qty: remainingUnitQty,
      sold_qty: soldQty,
      remaining_qty: remainingQty,
      unit_ratio: unitRatio,
      unit_name: item?.unit_name || item?.unit || "",
      unit_quantity: soldUnitQty,
      sold_unit_qty: soldUnitQty,
      remaining_unit_qty: remainingUnitQty,
      unit_price: unitPrice,
      price: unitPrice,
      unit_price_by_sale_unit: Math.max(
        0,
        Number(item?.unit_price_by_sale_unit ?? (unitPrice * unitRatio)),
      ),
    };
  },

  buildExchangeReturnDraft() {
    const state =
      this.exchangeReturn && typeof this.exchangeReturn === "object"
        ? this.exchangeReturn
        : this.createExchangeReturnState();
    const selectedSaleId = Number(state.selectedSaleId || 0);
    const saleItems = Array.isArray(state.saleItems)
      ? state.saleItems.map((item, index) => this.normalizeExchangeReturnItem(item, index))
      : [];
    const reason = String(state.reason || "");
    const replacementNote = String(state.replacementNote || "");

    if (!selectedSaleId && saleItems.length === 0 && !reason.trim() && !replacementNote.trim()) {
      return null;
    }

    return {
      customerId: this.getExchangeReturnDraftCustomerId(),
      orders: Array.isArray(state.orders) ? state.orders : [],
      selectedSale:
        state.selectedSale && typeof state.selectedSale === "object"
          ? { ...state.selectedSale }
          : null,
      selectedSaleId,
      selectedSaleCode: String(state.selectedSaleCode || ""),
      exportLedgerId: Number(state.exportLedgerId || 0),
      saleItems,
      reason,
      replacementNote,
      savedAt: Date.now(),
    };
  },

  syncExchangeReturnDraftToCurrentTab() {
    const currentTab = typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null;
    if (!currentTab) {
      return;
    }

    const draft = this.buildExchangeReturnDraft();
    if (draft) {
      currentTab.exchangeReturnDraft = draft;
    } else {
      delete currentTab.exchangeReturnDraft;
    }

    if (typeof this.queueCartStateSave === "function") {
      this.queueCartStateSave();
    }
  },

  queueExchangeReturnDraftSave() {
    clearTimeout(window.__tgs_exchange_return_save_debounce);
    window.__tgs_exchange_return_save_debounce = setTimeout(() => {
      this.syncExchangeReturnDraftToCurrentTab();
    }, 120);
  },

  restoreExchangeReturnDraftFromCurrentTab() {
    const currentTab = typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null;
    const draft = currentTab?.exchangeReturnDraft;
    if (!draft || typeof draft !== "object") {
      return false;
    }

    const currentCustomerId = this.getExchangeReturnDraftCustomerId();
    const draftCustomerId = String(draft.customerId || "").trim();
    if (!currentCustomerId || !draftCustomerId || currentCustomerId !== draftCustomerId) {
      delete currentTab.exchangeReturnDraft;
      if (typeof this.queueCartStateSave === "function") {
        this.queueCartStateSave();
      }
      return false;
    }

    const nextState = this.createExchangeReturnState();
    nextState.orders = Array.isArray(draft.orders) ? draft.orders : [];
    nextState.selectedSale =
      draft.selectedSale && typeof draft.selectedSale === "object"
        ? { ...draft.selectedSale }
        : null;
    nextState.selectedSaleId = Number(draft.selectedSaleId || nextState.selectedSale?.id || 0);
    nextState.selectedSaleCode = String(draft.selectedSaleCode || nextState.selectedSale?.code || "");
    nextState.exportLedgerId = Number(draft.exportLedgerId || 0);
    nextState.saleItems = Array.isArray(draft.saleItems)
      ? draft.saleItems.map((item, index) => this.normalizeExchangeReturnItem(item, index))
      : [];
    nextState.reason = String(draft.reason || "");
    nextState.replacementNote = String(draft.replacementNote || "");
    this.exchangeReturn = nextState;
    return true;
  },

  clearExchangeReturnDraft(options = {}) {
    const currentTab = typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null;
    if (currentTab && Object.prototype.hasOwnProperty.call(currentTab, "exchangeReturnDraft")) {
      delete currentTab.exchangeReturnDraft;
    }
    if (typeof this.queueCartStateSave === "function") {
      this.queueCartStateSave();
    }
    if (options.resetState) {
      this.exchangeReturn = this.createExchangeReturnState();
    }
  },

  openExchangeReturnModal() {
    if (!this.canOpenExchangeReturn()) {
      this.showToast?.("warning", "Cần chọn khách hàng trước khi hoàn hàng");
      return;
    }

    if (!this.exchangeReturn || typeof this.exchangeReturn !== "object") {
      this.exchangeReturn = this.createExchangeReturnState();
    }

    const restoredDraft = this.restoreExchangeReturnDraftFromCurrentTab();
    this.showExchangeReturnModal = true;
    this.exchangeReturn.error = "";
    this.exchangeReturn.lastResult = null;
    this.exchangeReturn.orderPickerOpen = false;

    if (
      !restoredDraft ||
      !Number(this.exchangeReturn.selectedSaleId || 0) ||
      this.exchangeReturn.saleItems.length === 0
    ) {
      this.loadExchangeReturnOrders();
      return;
    }

    this.loadExchangeReturnOrders({ openPicker: false });
  },

  closeExchangeReturnModal(options = {}) {
    if (options.saveDraft !== false) {
      this.syncExchangeReturnDraftToCurrentTab();
    }
    this.showExchangeReturnModal = false;
    this.exchangeReturn.orderPickerOpen = false;
  },

  async loadExchangeReturnOrders(options = {}) {
    if (!this.canOpenExchangeReturn()) {
      return;
    }

    const shouldOpenPicker = options.openPicker !== false;
    if (shouldOpenPicker) {
      this.exchangeReturn.orderPickerOpen = true;
    }
    this.exchangeReturn.loadingOrders = true;
    this.exchangeReturn.orders = [];
    this.exchangeReturn.orderPickerError = "";
    const formData = new FormData();
    formData.append("action", "tgs_pos_exchange_list_customer_orders");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");
    formData.append("blog_id", window.posCommonConfig?.blogId || "");
    formData.append("customer_id", this.selectedCustomer?.id || this.selectedCustomer?.tgs_person_id || "");

    try {
      const response = await fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
        method: "POST",
        body: formData,
        credentials: "same-origin",
      });
      const result = await response.json();
      if (!result?.success) {
        throw new Error(result?.data?.message || "Không tải được danh sách đơn");
      }
      this.exchangeReturn.orders = Array.isArray(result.data?.orders) ? result.data.orders : [];
      this.queueExchangeReturnDraftSave();
    } catch (error) {
      this.exchangeReturn.orderPickerError = error?.message || "Không tải được danh sách đơn";
    } finally {
      this.exchangeReturn.loadingOrders = false;
    }
  },

  async chooseExchangeReturnSale(order) {
    if (!order?.id) return;
    if (!Number(order.can_return || 0)) {
      this.exchangeReturn.orderPickerError = order?.return_warning || "Đơn đã quá hạn hoàn.";
      return;
    }

    this.exchangeReturn.loadingSale = true;
    this.exchangeReturn.orderPickerError = "";
    const formData = new FormData();
    formData.append("action", "tgs_pos_exchange_prepare_sale");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");
    formData.append("blog_id", window.posCommonConfig?.blogId || "");
    formData.append("sale_ledger_id", order.id);

    try {
      const response = await fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
        method: "POST",
        body: formData,
        credentials: "same-origin",
      });
      const result = await response.json();
      if (!result?.success) {
        throw new Error(result?.data?.message || "Không chuẩn bị được đơn hoàn");
      }

      const payload = result.data || {};
      this.exchangeReturn.selectedSale = {
        id: Number(payload.sale_ledger_id || order.id || 0),
        code: payload.sale_code || order.code || "",
        total: Number(payload.sale_total || order.total || 0),
        createdAt: payload.created_at || order.created_at || "",
        deadlineLabel: payload.return_deadline_label || order.return_deadline_label || "",
      };
      this.exchangeReturn.selectedSaleId = this.exchangeReturn.selectedSale.id;
      this.exchangeReturn.selectedSaleCode = this.exchangeReturn.selectedSale.code;
      // Phiếu tách mã Z / phiếu gốc — chỉ để gợi ý cho nhân viên
      this.exchangeReturn.promoSplit = payload.promo_split || null;
      this.exchangeReturn.parentSale = payload.parent_sale || null;
      this.exchangeReturn.exportLedgerId = Number(payload.export_ledger_id || 0);
      this.exchangeReturn.saleItems = (Array.isArray(payload.items) ? payload.items : []).map((item, index) =>
        this.normalizeExchangeReturnItem(
          {
            ...item,
            rowKey: `exchange_return_${item.source_item_id || index}`,
            selected: false,
            return_qty: 0,
          },
          index,
        ),
      );
      this.exchangeReturn.orderPickerOpen = false;
      this.exchangeReturn.error = "";
      this.syncExchangeReturnDraftToCurrentTab();
    } catch (error) {
      this.exchangeReturn.orderPickerError = error?.message || "Không chuẩn bị được đơn hoàn";
    } finally {
      this.exchangeReturn.loadingSale = false;
    }
  },

  toggleExchangeReturnItem(item) {
    if (!item) return;
    item.selected = !item.selected;
    item.return_qty = item.selected
      ? Math.max(1, Math.min(Number(item.max_qty || 0), Number(item.return_qty || 1)))
      : 0;
    this.queueExchangeReturnDraftSave();
  },

  updateExchangeReturnQty(item, rawValue) {
    if (!item) return;
    const maxQty = Math.max(0, Number(item.max_qty || 0));
    const nextQty = Math.max(0, Math.min(maxQty, Number(rawValue || 0)));
    item.return_qty = nextQty;
    item.selected = nextQty > 0;
    this.queueExchangeReturnDraftSave();
  },

  removeExchangeReturnItem(item) {
    if (!item || !Array.isArray(this.exchangeReturn?.saleItems)) {
      return;
    }

    const sourceItemId = Number(item.source_item_id || 0);
    this.exchangeReturn.saleItems = this.exchangeReturn.saleItems.filter((row) => {
      if (!row) {
        return false;
      }
      if (sourceItemId > 0) {
        return Number(row.source_item_id || 0) !== sourceItemId;
      }
      return row.rowKey !== item.rowKey;
    });

    this.queueExchangeReturnDraftSave();
  },

  getExchangeReturnSelectedItems() {
    const rows = Array.isArray(this.exchangeReturn?.saleItems) ? this.exchangeReturn.saleItems : [];
    return rows
      .filter((item) => item && item.selected && Number(item.return_qty || 0) > 0)
      .map((item) => {
        const unitRatio = Math.max(1, Number(item.unit_ratio || 1));
        const displayQty = Number(item.return_qty || 0);
        const baseQty = displayQty * unitRatio;
        const lots = Array.isArray(item.list_product_lots) ? item.list_product_lots : [];
        const selectedLots = lots
          .slice(0, Math.max(0, Math.round(baseQty)))
          .map((lot) => (typeof lot === "object" && lot !== null ? Number(lot.id || 0) : Number(lot || 0)))
          .filter((lotId) => lotId > 0);

        return {
          source_item_id: Number(item.source_item_id || 0),
          local_product_name_id: Number(item.local_product_name_id || 0),
          return_qty: baseQty,
          return_unit_qty: displayQty,
          unit_ratio: unitRatio,
          unit_name: item.unit_name || "",
          price: Number(item.price || item.unit_price || 0),
          is_tracking: Number(item.is_tracking || 0),
          lot_ids_to_return: selectedLots,
          exp_date: item.exp_date || "",
        };
      });
  },

  getExchangeReturnTotal() {
    const rows = Array.isArray(this.exchangeReturn?.saleItems) ? this.exchangeReturn.saleItems : [];
    return rows.filter((item) => item && item.selected && Number(item.return_qty || 0) > 0).reduce(
      (sum, item) =>
        sum + Number(item.unit_price_by_sale_unit || 0) * Number(item.return_qty || 0),
      0,
    );
  },

  getExchangeReplacementItems() {
    return this.getDisplayCartItems();
  },

  getExchangeReplacementTotal() {
    return Math.round(this.getTotalWithTax() || 0);
  },

  getExchangeDifference() {
    return this.getExchangeReplacementTotal() - this.getExchangeReturnTotal();
  },

  getExchangeDifferenceLabel() {
    const diff = this.getExchangeDifference();
    if (diff > 0) {
      return `Khách cần trả thêm ${this.formatNumber(diff)}đ`;
    }
    if (diff < 0) {
      return `Shop cần hoàn ${this.formatNumber(Math.abs(diff))}đ`;
    }
    return "Hai bên cân tiền";
  },

  getExchangeDifferenceActionText() {
    const diff = this.getExchangeDifference();
    if (diff > 0) {
      return "Khách cần trả thêm";
    }
    if (diff < 0) {
      return "Shop cần hoàn";
    }
    return "Hai bên cân tiền";
  },

  getExchangeDifferenceAmountText() {
    const diff = Math.abs(Number(this.getExchangeDifference() || 0));
    if (diff <= 0) {
      return "";
    }
    return `${this.formatNumber(diff)}đ`;
  },

  buildExchangeReplacementProducts() {
    const orderCartItems = Array.isArray(this.getCurrentTab()?.cart) ? this.getCurrentTab().cart : [];
    const displaySaleItems = this.getDisplayCartItems(orderCartItems);
    const products = [];

    for (const item of displaySaleItems) {
      const tgsProductId = item.tgsProductId || item.productId;
      const qty = parseFloat(item.qty || 0);
      const saleQty = Math.max(0, Number(this.getDisplayQtyByUnit(item) || 0));
      const saleUnitRatio = Math.max(1, Number(this.getSelectedSaleUnitRatio(item) || 1));
      const saleUnitName = item.selectedSaleUnit || item.baseSaleUnit || item.unit || "";
      const priceWithTax = parseFloat(item.price || 0);
      const taxPct = parseFloat(item.tax || 0);
      const divisor = 1 + taxPct / 100;
      const lineTotalWithTax = Math.round(priceWithTax * qty);
      const lineDiscountWithTax = Math.max(0, Math.round(this.getCartItemPromotionDiscount(item) || 0));
      const finalLineTotalWithTax = Math.max(0, lineTotalWithTax - lineDiscountWithTax);

      let priceBeforeTax = parseFloat(item.priceBeforeTax || item.price_before_tax || 0);
      if (!(priceBeforeTax > 0)) {
        priceBeforeTax = taxPct > 0 ? Math.round(priceWithTax / divisor) : priceWithTax;
      }

      const subtotalNoVatBeforeDiscount = Math.round(priceBeforeTax * qty);
      let subtotalNoVat =
        taxPct > 0 ? Math.max(0, Math.round(finalLineTotalWithTax / divisor)) : finalLineTotalWithTax;
      subtotalNoVat = Math.min(subtotalNoVatBeforeDiscount, subtotalNoVat);
      let taxAmount = Math.max(0, finalLineTotalWithTax - subtotalNoVat);
      if (taxPct <= 0) {
        subtotalNoVat = finalLineTotalWithTax;
        taxAmount = 0;
      }

      const discountAmountBeforeTax = Math.max(0, subtotalNoVatBeforeDiscount - subtotalNoVat);
      const unitDiscountBeforeTax = qty > 0 ? discountAmountBeforeTax / qty : 0;
      const unitPriceAfterDiscount = qty > 0 ? subtotalNoVat / qty : priceBeforeTax;
      const promotionDiscountMeta =
        typeof this.getCartItemPromotionMeta === "function"
          ? this.getCartItemPromotionMeta(item)
          : null;

      products.push({
        product_id: tgsProductId,
        quantity: qty,
        price: priceBeforeTax,
        tax_percent: taxPct,
        tax_amount: taxAmount,
        subtotal_no_vat: subtotalNoVat,
        price_after_discount: unitPriceAfterDiscount,
        discount_type: discountAmountBeforeTax > 0 ? "vnd" : "",
        discount_value: discountAmountBeforeTax > 0 ? unitDiscountBeforeTax : 0,
        discount_amount: discountAmountBeforeTax,
        lot_barcodes: item.lotBarcodes || [],
        note: item.note || "Đổi hàng từ POS",
        is_gift: item.gift_type ? 1 : 0,
        is_under24_promo_danger: item.gift_type ? 1 : 0,
        sku: item.sku || "",
        unit: item.unit || item.baseSaleUnit || "",
        unit_quantity: saleQty,
        unit_ratio: saleUnitRatio,
        unit_name: saleUnitName,
        promotion_discount_meta: promotionDiscountMeta,
      });
    }

    return products;
  },

  async submitExchangeReturn() {
    const returnItems = this.getExchangeReturnSelectedItems();
    if (!this.exchangeReturn?.selectedSaleId) {
      this.exchangeReturn.error = "Cần chọn đơn bán trước.";
      return;
    }
    if (returnItems.length === 0) {
      this.exchangeReturn.error = "Cần chọn ít nhất 1 dòng hàng để hoàn.";
      return;
    }

    this.exchangeReturn.submitting = true;
    this.exchangeReturn.error = "";
    const replacementProducts = this.buildExchangeReplacementProducts();
    const replacementTotal = this.getExchangeReplacementTotal();
    const orderCustomer = this.hasIdentifiedCustomer()
      ? this.normalizeCustomer(this.selectedCustomer)
      : null;
    const effectiveGiftProducts = this.getEffectiveGiftProducts();
    const effectiveAppliedPromotions = this.getEffectiveAppliedPromotions(
      this.appliedPromotions,
      effectiveGiftProducts,
    );

    const formData = new FormData();
    formData.append("action", "tgs_pos_exchange_commit");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");
    formData.append("blog_id", window.posCommonConfig?.blogId || "");
    formData.append("sale_ledger_id", this.exchangeReturn.selectedSaleId);
    formData.append("export_ledger_id", this.exchangeReturn.exportLedgerId || 0);
    formData.append("return_items", JSON.stringify(returnItems));
    formData.append("reason", this.exchangeReturn.reason || "Đổi/hoàn hàng tại POS");
    formData.append("payment_method", this.paymentMethod || "cash");
    formData.append("replacement_products", JSON.stringify(replacementProducts));
    formData.append("replacement_total", replacementTotal);
    formData.append("replacement_sale_code", this.getCurrentInvoiceMeta?.()?.invoiceCode || "");
    formData.append("replacement_note", this.exchangeReturn.replacementNote || "");
    formData.append("customer_id", orderCustomer?.id || "");
    formData.append("tgs_person_id", orderCustomer?.tgs_person_id || orderCustomer?.id || "");
    formData.append("customer_name", orderCustomer?.name || "");
    formData.append("customer_phone", orderCustomer?.phone || "");
    formData.append("customer_email", orderCustomer?.email || "");
    formData.append("customer_address", orderCustomer?.address || "");
    formData.append("applied_promotions", JSON.stringify(effectiveAppliedPromotions));
    formData.append("discount", this.calculatePromotionDiscountTotal(effectiveAppliedPromotions) || 0);
    formData.append("customer_cash_given", this.customerCashGiven || replacementTotal || 0);
    formData.append("idempotency_key", `exchange_${Date.now()}`);

    if (this.isSplitPayment && Array.isArray(this.splitPayments) && this.splitPayments.length > 0) {
      formData.append(
        "split_payments",
        JSON.stringify(
          this.splitPayments
            .filter((row) => Number(row?.amount || 0) > 0)
            .map((row) => ({
              method: row.method,
              amount: row.amount,
              label: row.label,
            })),
        ),
      );
    }

    try {
      const response = await fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
        method: "POST",
        body: formData,
        credentials: "same-origin",
      });
      const result = await response.json();
      if (!result?.success) {
        throw new Error(result?.data?.message || "Không thể hoàn tất đổi trả");
      }

      this.exchangeReturn.lastResult = result.data || {};
      const taxAdjustment = result.data?.return_result?.tax_adjustment || null;
      if (taxAdjustment && taxAdjustment.status !== "not_required") {
        if (window.TGSReturnTaxPreview?.open) {
          await window.TGSReturnTaxPreview.open(taxAdjustment);
        } else if (taxAdjustment.message) {
          this.showToast?.(
            taxAdjustment.status === "blocked" || taxAdjustment.status === "error" ? "warning" : "info",
            taxAdjustment.message,
          );
        }
      }
      if (result.data?.partial_success) {
        this.exchangeReturn.error =
          result.data?.replacement_error || "Phiếu hoàn đã tạo nhưng đơn đổi chưa tạo được.";
        this.showToast?.("warning", this.exchangeReturn.error);
        return;
      }

      const replacementResult = result.data?.replacement_result || null;
      const canOpenReplacementReceipt =
        replacementResult &&
        Number(replacementTotal || 0) > 0 &&
        Number(replacementResult.order_id || 0) > 0;

      if (canOpenReplacementReceipt) {
        this.resetReceiptWorkflowState?.();
        this.receiptNo = replacementResult.sale_code || this.receiptNo || "";
        this.receiptDate = this.formatDate ? this.formatDate(new Date()) : "";
        this.lastOrderCart = JSON.parse(
          JSON.stringify(this.getCurrentTab()?.cart || []),
        );
        this.lastOrderCustomer = orderCustomer ? { ...orderCustomer } : null;
        this.lastOrderPayment = {
          cash: this.cash || replacementTotal || 0,
          change: this.change || 0,
          customerCashGiven: this.customerCashGiven || replacementTotal || 0,
          paymentMethod: this.paymentMethod,
          isSplitPayment: this.isSplitPayment || false,
          splitPayments: this.isSplitPayment
            ? JSON.parse(JSON.stringify(this.splitPayments || []))
            : [],
        };
        this.lastOrderPromotions = JSON.parse(
          JSON.stringify(effectiveAppliedPromotions || []),
        );
        this.lastOrderDiscount = this.totalDiscount || 0;
        this.lastOrderLoyaltyPoints = Number(this.getTotalLoyaltyPoints?.() || 0);
        this.lastOrderGiftProducts = JSON.parse(
          JSON.stringify(effectiveGiftProducts || []),
        );
        this.lastOrderPointsUsed = this.pointsToDeduct || 0;
        this.lastOrderInfo = {
          ...(replacementResult || {}),
          applied_promotions: JSON.parse(JSON.stringify(effectiveAppliedPromotions || [])),
          gift_products: JSON.parse(JSON.stringify(effectiveGiftProducts || [])),
          customer_cash_given: this.customerCashGiven || replacementTotal || 0,
        };
      }

      this.showToast?.("success", "Đã tạo phiếu hoàn/đổi thành công");
      if (replacementTotal > 0) {
        this.clearCart();
        this.clearSelectedRewards?.();
        this.resetCurrentTabInvoiceMeta?.();
      }
      this.clearExchangeReturnDraft();
      this.closeExchangeReturnModal({ saveDraft: false });
      this.exchangeReturn = this.createExchangeReturnState();

      if (canOpenReplacementReceipt) {
        this.isPrintPending = true;
        this.showReceiptModal = true;
      }
    } catch (error) {
      this.exchangeReturn.error = error?.message || "Không thể hoàn tất đổi trả";
    } finally {
      this.exchangeReturn.submitting = false;
    }
  },
};
