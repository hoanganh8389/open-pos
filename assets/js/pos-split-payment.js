/**
 * POS Split Payment Module
 * Ho tro thanh toan ket hop nhieu phuong thuc.
 *
 * Exports: window.posSplitPaymentMethods
 */
window.posSplitPaymentMethods = {
  isSplitPayment: false,
  splitPayments: [],

  createSplitPaymentRow(method = "cash", amount = 0, label = "Tiền mặt") {
    return {
      method,
      amount: Math.max(0, Math.round(Number(amount || 0))),
      label,
      _previousMethod: method,
    };
  },

  isSplitQrMethod(method = "") {
    return String(method || "").startsWith("ttck_up_");
  },

  hasOtherSplitQrRow(currentIndex) {
    return (this.splitPayments || []).some(
      (row, idx) =>
        idx !== currentIndex &&
        this.isSplitQrMethod(row?.method) &&
        Number(row?.amount || 0) >= 0,
    );
  },

  getSplitBaseMethodOptions() {
    const qrOptions = (Array.isArray(this.wooGateways) ? this.wooGateways : [])
      .filter((gateway) => gateway?.id)
      .map((gateway) => ({
        value: gateway.id,
        label: gateway.title || gateway.method_title || gateway.name || gateway.id,
      }));

    return [
      { value: "cash", label: "Tiền mặt" },
      { value: "card", label: "Thẻ" },
      ...qrOptions,
    ].filter(
      (option, index, list) =>
        list.findIndex((item) => item.value === option.value) === index,
    );
  },

  getDefaultSplitQrMethod() {
    const qrOption = this.getSplitBaseMethodOptions().find((option) =>
      this.isSplitQrMethod(option.value),
    );
    return qrOption?.value || "";
  },

  getSplitMethodLabel(method = "") {
    const matched = this.getSplitBaseMethodOptions().find(
      (option) => option.value === method,
    );
    return matched?.label || String(method || "");
  },

  createDefaultSplitPayments() {
    const total = Math.max(0, Math.round(Number(this.getTotalWithTax() || 0)));
    const qrMethod = this.getDefaultSplitQrMethod();
    const secondMethod = qrMethod || "card";

    return [
      this.createSplitPaymentRow("cash", total, this.getSplitMethodLabel("cash")),
      this.createSplitPaymentRow(secondMethod, 0, this.getSplitMethodLabel(secondMethod)),
    ];
  },

  normalizeSplitPaymentRows(rows = [], { ensureMinimum = false } = {}) {
    const normalized = [];
    const usedMethods = new Set();

    (Array.isArray(rows) ? rows : []).forEach((row) => {
      if (!row || typeof row !== "object") {
        return;
      }

      const method = String(row.method || "").trim();
      if (!method || method === "split" || usedMethods.has(method)) {
        return;
      }

      usedMethods.add(method);
      normalized.push(
        this.createSplitPaymentRow(
          method,
          Math.max(0, Math.round(Number(row.amount || 0))),
          String(row.label || this.getSplitMethodLabel(method)).trim() ||
            this.getSplitMethodLabel(method),
        ),
      );
    });

    if (ensureMinimum) {
      const defaults = this.createDefaultSplitPayments();
      defaults.forEach((row) => {
        if (normalized.length >= 2) {
          return;
        }
        if (usedMethods.has(row.method)) {
          return;
        }
        usedMethods.add(row.method);
        normalized.push(row);
      });
    }

    return normalized;
  },

  syncSplitPaymentStateToCurrentTab() {
    const tab = typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null;
    if (!tab || !tab.meta || typeof tab.meta !== "object") {
      return;
    }

    tab.meta.isSplitPayment = !!this.isSplitPayment;
    tab.meta.splitPayments = this.isSplitPayment
      ? this.normalizeSplitPaymentRows(this.splitPayments, { ensureMinimum: true })
      : [];

    if (typeof this.queueCartStateSave === "function") {
      this.queueCartStateSave();
    }
  },

  restoreSplitPaymentStateFromTab(tab = null) {
    const currentTab =
      tab || (typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null);
    const meta = currentTab?.meta && typeof currentTab.meta === "object" ? currentTab.meta : null;
    if (!meta) {
      this.isSplitPayment = false;
      this.splitPayments = [];
      return;
    }

    this.isSplitPayment = meta.paymentMethod === "split" || !!meta.isSplitPayment;
    this.splitPayments = this.isSplitPayment
      ? this.normalizeSplitPaymentRows(meta.splitPayments, { ensureMinimum: true })
      : [];
  },

  clearSplitPaymentState() {
    this.isSplitPayment = false;
    this.splitPayments = [];
    this.showSplitPaymentModal = false;
    this.syncSplitPaymentStateToCurrentTab();
  },

  toggleSplitPayment() {
    if (this.isSplitPayment || this.paymentMethod === "split") {
      this.clearSplitPaymentState();
      this.paymentMethod = "cash";
      if (typeof this.updateCurrentInvoiceMeta === "function") {
        this.updateCurrentInvoiceMeta("paymentMethod", "cash");
      }
      this.cash = this.getTotalWithTax();
      this.updateChange();
      return;
    }

    this.paymentMethod = "split";
    if (typeof this.updateCurrentInvoiceMeta === "function") {
      this.updateCurrentInvoiceMeta("paymentMethod", "split");
    }
    this.openSplitPaymentModal();
  },

  openSplitPaymentModal() {
    const tab = typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null;
    const existingRows =
      tab?.meta?.paymentMethod === "split" || tab?.meta?.isSplitPayment
        ? tab?.meta?.splitPayments
        : [];

    this.isSplitPayment = true;
    this.paymentMethod = "split";
    this.splitPayments = this.normalizeSplitPaymentRows(existingRows, {
      ensureMinimum: true,
    });
    this.showSplitPaymentModal = true;
    this.syncSplitPaymentStateToCurrentTab();
  },

  closeSplitPaymentModal() {
    this.showSplitPaymentModal = false;
    this.restoreSplitPaymentStateFromTab();
  },

  getUsedSplitMethods(exceptIndex = -1) {
    return new Set(
      (Array.isArray(this.splitPayments) ? this.splitPayments : [])
        .map((row, index) => (index === exceptIndex ? "" : String(row?.method || "").trim()))
        .filter(Boolean),
    );
  },

  getSplitMethodOptions(index = -1) {
    const usedMethods = this.getUsedSplitMethods(index);
    return this.getSplitBaseMethodOptions().map((option) => ({
      ...option,
      disabled: usedMethods.has(option.value),
    }));
  },

  canAddSplitPaymentRow() {
    return this.splitPayments.length < this.getSplitBaseMethodOptions().length;
  },

  addSplitRow() {
    this.addCompactSplitRow();
  },

  addCompactSplitRow() {
    if (!this.canAddSplitPaymentRow()) {
      this.showToast("warning", "Đã dùng hết các hình thức thanh toán khả dụng.");
      return;
    }

    const usedMethods = this.getUsedSplitMethods();
    const nextOption = this.getSplitBaseMethodOptions().find(
      (option) => !usedMethods.has(option.value),
    );

    if (!nextOption) {
      this.showToast("warning", "Không còn hình thức thanh toán nào để thêm.");
      return;
    }

    this.splitPayments.push(
      this.createSplitPaymentRow(nextOption.value, 0, nextOption.label),
    );
    this.syncSplitPaymentStateToCurrentTab();
  },

  removeCompactSplitRow(index) {
    if (this.splitPayments.length <= 2) {
      return;
    }

    this.splitPayments.splice(index, 1);

    this.rebalanceSplitPaymentsAfterRowChange();

    this.syncSplitPaymentStateToCurrentTab();
  },

  removeSplitRow(index) {
    this.removeCompactSplitRow(index);
  },

  rebalanceSplitPaymentsAfterRowChange() {
    if (!Array.isArray(this.splitPayments) || this.splitPayments.length === 0) {
      return;
    }

    const total = Math.max(0, Math.round(Number(this.getTotalWithTax() || 0)));
    const currentTotal = this.splitPayments.reduce((sum, row) => {
      return sum + Math.max(0, Math.round(Number(row?.amount || 0)));
    }, 0);
    const difference = total - currentTotal;

    if (difference === 0) {
      return;
    }

    const firstRow = this.splitPayments[0];
    firstRow.amount = Math.max(
      0,
      Math.round(Number(firstRow?.amount || 0)) + difference,
    );
  },

  handleCompactSplitMethodChange(index, method) {
    const row = this.splitPayments[index];
    if (!row) return;

    const normalizedMethod = String(method || "").trim();
    const usedMethods = this.getUsedSplitMethods(index);
    if (!normalizedMethod || usedMethods.has(normalizedMethod) || normalizedMethod === "split") {
      this.showToast("warning", "Hình thức này đã được chọn ở dòng khác.");
      row.method = row._previousMethod || row.method || "cash";
      row.label = this.getSplitMethodLabel(row.method);
      return;
    }

    row.method = normalizedMethod;
    row._previousMethod = normalizedMethod;
    row.label = this.getSplitMethodLabel(normalizedMethod);
    this.syncSplitPaymentStateToCurrentTab();
  },

  handleSplitMethodChange(index, method) {
    this.handleCompactSplitMethodChange(index, method);
  },

  updateCompactSplitAmount(index, value) {
    const row = this.splitPayments[index];
    if (!row) return;

    const total = Math.max(0, Math.round(Number(this.getTotalWithTax() || 0)));
    const oldAmount = Math.max(0, Math.round(Number(row.amount || 0)));
    const requestedAmount = parseInt(String(value || "").replace(/\D/g, ""), 10) || 0;
    const newAmount = Math.min(Math.max(0, requestedAmount), total);
    const delta = newAmount - oldAmount;

    row.amount = newAmount;
    if (delta !== 0) {
      this.redistributeSplitPaymentDelta(index, delta, total);
    }

    this.syncSplitPaymentStateToCurrentTab();
  },

  updateSplitAmount(index, value) {
    this.updateCompactSplitAmount(index, value);
  },

  redistributeSplitPaymentDelta(changedIndex, delta, total) {
    if (!Array.isArray(this.splitPayments) || this.splitPayments.length !== 2) {
      return;
    }

    const otherIndexes = this.splitPayments
      .map((_, index) => index)
      .filter((index) => index !== changedIndex);

    if (delta > 0) {
      let remainingIncrease = delta;
      for (const index of otherIndexes) {
        if (remainingIncrease <= 0) break;

        const row = this.splitPayments[index];
        const currentAmount = Math.max(0, Math.round(Number(row?.amount || 0)));
        const reduction = Math.min(currentAmount, remainingIncrease);
        row.amount = currentAmount - reduction;
        remainingIncrease -= reduction;
      }
      return;
    }

    const amountToAdd = Math.abs(delta);
    const receiverIndex = otherIndexes[0];
    if (receiverIndex === undefined) {
      return;
    }

    const receiver = this.splitPayments[receiverIndex];
    receiver.amount = Math.max(
      0,
      Math.round(Number(receiver?.amount || 0)) + amountToAdd,
    );

    const normalizedTotal = this.getSplitTotal();
    if (normalizedTotal > total) {
      receiver.amount = Math.max(0, Number(receiver.amount || 0) - (normalizedTotal - total));
    }
  },

  autoFillFirstSplit() {
    if (!Array.isArray(this.splitPayments) || this.splitPayments.length < 2) {
      return;
    }

    const otherSum = this.splitPayments.reduce((sum, row, index) => {
      if (index === 0) {
        return sum;
      }
      return sum + Math.max(0, Number(row?.amount || 0));
    }, 0);

    this.splitPayments[0].amount = Math.max(
      0,
      Math.round(Number(this.getTotalWithTax() || 0) - otherSum),
    );
    this.syncSplitPaymentStateToCurrentTab();
  },

  getSplitQrRows() {
    if (!this.isSplitPayment || !Array.isArray(this.splitPayments)) {
      return [];
    }

    return this.splitPayments.filter(
      (row) => this.isSplitQrMethod(row?.method) && Number(row?.amount || 0) > 0,
    );
  },

  getPrimarySplitQrRow() {
    const rows = this.getSplitQrRows();
    return rows.length > 0 ? rows[0] : null;
  },

  getSplitCashAmount() {
    return Math.max(
      0,
      Math.round(
        (this.splitPayments || []).reduce((sum, row) => {
          if (String(row?.method || "") !== "cash") {
            return sum;
          }
          return sum + Number(row?.amount || 0);
        }, 0),
      ),
    );
  },

  getSplitTotal() {
    return (this.splitPayments || []).reduce(
      (sum, row) => sum + Math.max(0, Number(row?.amount || 0)),
      0,
    );
  },

  getSplitRemaining() {
    return Math.round(Number(this.getTotalWithTax() || 0) - this.getSplitTotal());
  },

  isSplitPaymentValid() {
    if (!this.isSplitPayment) return true;

    const rows = this.normalizeSplitPaymentRows(this.splitPayments, { ensureMinimum: true });
    if (rows.length < 2) {
      return false;
    }

    const usedMethods = new Set();
    for (const row of rows) {
      const method = String(row?.method || "").trim();
      if (!method || method === "split" || usedMethods.has(method)) {
        return false;
      }
      usedMethods.add(method);
    }

    return Math.abs(this.getSplitRemaining()) < 1;
  },

  getSplitPaymentSummary() {
    if (!this.isSplitPayment || this.splitPayments.length === 0) return "";
    return this.splitPayments
      .filter((row) => Number(row?.amount || 0) > 0)
      .map((row) => `${row.label}: ${this.formatPrice(row.amount)}`)
      .join(" + ");
  },

  confirmCompactSplitPayment() {
    this.splitPayments = this.normalizeSplitPaymentRows(this.splitPayments, {
      ensureMinimum: true,
    });

    if (this.splitPayments.length < 2) {
      this.showToast("warning", "Đa HTTT cần tối thiểu 2 dòng thanh toán.");
      return;
    }

    if (!this.isSplitPaymentValid()) {
      const remaining = this.getSplitRemaining();
      if (remaining > 0) {
        this.showToast(
          "warning",
          `Còn thiếu ${this.formatNumber(remaining)}đ để khớp tổng tiền.`,
        );
      } else if (remaining < 0) {
        this.showToast(
          "warning",
          `Đã nhập thừa ${this.formatNumber(Math.abs(remaining))}đ.`,
        );
      } else {
        this.showToast("warning", "Kiểm tra lại các hình thức thanh toán đã chọn.");
      }
      return;
    }

    this.isSplitPayment = true;
    this.paymentMethod = "split";
    this.cash = this.getSplitCashAmount();
    this.customerCashGiven = this.cash;
    this.change = 0;
    this.showSplitPaymentModal = false;
    if (typeof this.updateCurrentInvoiceMeta === "function") {
      this.updateCurrentInvoiceMeta("paymentMethod", "split");
    }
    this.syncSplitPaymentStateToCurrentTab();

    const isGuestCheckout = typeof this.hasIdentifiedCustomer === "function"
      ? !this.hasIdentifiedCustomer()
      : true;

    if (isGuestCheckout) {
      this.showConfirm(
        "Thanh toán cho khách lẻ?",
        "Đơn này đang để khách lẻ. Nếu cần tích điểm, áp ưu đãi theo khách hoặc lưu đúng lịch sử mua, hãy bấm Hủy để nhập SĐT trước. Vẫn muốn tiếp tục thanh toán?",
        () => this.processSubmitOrder(),
      );
      return;
    }

    this.processSubmitOrder();
  },
};
