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
      amount,
      label,
      _previousMethod: method,
    };
  },

  isSplitQrMethod(method = "") {
    return String(method || "").startsWith("ttck_up_");
  },

  hasOtherSplitQrRow(currentIndex) {
    return this.splitPayments.some(
      (row, idx) => idx !== currentIndex && this.isSplitQrMethod(row?.method),
    );
  },

  toggleSplitPayment() {
    this.isSplitPayment = !this.isSplitPayment;
    if (this.isSplitPayment) {
      this.splitPayments = [
        this.createSplitPaymentRow("cash", this.getTotalWithTax(), "Tiền mặt"),
        this.createSplitPaymentRow("card", 0, "Thẻ"),
      ];
    } else {
      this.splitPayments = [];
      this.paymentMethod = "cash";
      this.cash = this.getTotalWithTax();
      this.updateChange();
    }
  },

  addSplitRow() {
    this.splitPayments.push(this.createSplitPaymentRow("cash", 0, "Tiền mặt"));
  },

  removeSplitRow(index) {
    if (this.splitPayments.length <= 2) return;
    this.splitPayments.splice(index, 1);
    this.rebalanceSplitPayments();
  },

  handleSplitMethodChange(index, method) {
    const row = this.splitPayments[index];
    if (!row) return;

    if (this.isSplitQrMethod(method) && this.hasOtherSplitQrRow(index)) {
      this.showToast(
        "warning",
        "Chỉ được phép có 1 dòng ngân hàng trong thanh toán kết hợp.",
      );
      row.method = row._previousMethod || "cash";
      this.updateSplitLabel(index);
      return;
    }

    row.method = method;
    row._previousMethod = method;
    this.updateSplitLabel(index);
  },

  updateSplitLabel(index) {
    const row = this.splitPayments[index];
    if (!row) return;

    const labels = {
      cash: "Tiền mặt",
      card: "Thẻ",
    };

    if (this.isSplitQrMethod(row.method)) {
      const gw = (this.wooGateways || []).find((g) => g.id === row.method);
      row.label = gw?.title || gw?.name || "CK ngân hàng";
      return;
    }

    row.label = labels[row.method] || row.method;
  },

  updateSplitAmount(index, value) {
    const row = this.splitPayments[index];
    if (!row) return;

    row.amount = parseFloat(String(value).replace(/[^0-9]/g, "")) || 0;
    this.rebalanceSplitPayments(index);
  },

  rebalanceSplitPayments(changedIndex = 0) {
    if (!Array.isArray(this.splitPayments) || this.splitPayments.length < 2) {
      return;
    }

    const total = Number(this.getTotalWithTax() || 0);
    const safeChangedIndex = Math.max(
      0,
      Math.min(changedIndex, this.splitPayments.length - 1),
    );
    const balanceIndex = safeChangedIndex === 0 ? 1 : 0;

    this.splitPayments.forEach((row) => {
      row.amount = Math.max(0, parseFloat(row.amount) || 0);
    });

    const fixedOtherSum = this.splitPayments.reduce((sum, row, idx) => {
      if (idx === safeChangedIndex || idx === balanceIndex) {
        return sum;
      }
      return sum + (row.amount || 0);
    }, 0);

    const changedRow = this.splitPayments[safeChangedIndex];
    const maxChangedAmount = Math.max(0, total - fixedOtherSum);
    changedRow.amount = Math.min(changedRow.amount || 0, maxChangedAmount);

    const balanceRow = this.splitPayments[balanceIndex];
    balanceRow.amount = Math.max(
      0,
      total - fixedOtherSum - (changedRow.amount || 0),
    );
  },

  autoFillFirstSplit() {
    if (this.splitPayments.length < 2) return;
    this.rebalanceSplitPayments(1);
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

  getSplitTotal() {
    return this.splitPayments.reduce((sum, row) => sum + (row.amount || 0), 0);
  },

  getSplitRemaining() {
    return this.getTotalWithTax() - this.getSplitTotal();
  },

  isSplitPaymentValid() {
    if (!this.isSplitPayment) return true;
    return Math.abs(this.getSplitRemaining()) < 1;
  },

  getSplitPaymentSummary() {
    if (!this.isSplitPayment || this.splitPayments.length === 0) return "";
    return this.splitPayments
      .filter((row) => row.amount > 0)
      .map((row) => `${row.label}: ${this.formatPrice(row.amount)}`)
      .join(" + ");
  },
};
