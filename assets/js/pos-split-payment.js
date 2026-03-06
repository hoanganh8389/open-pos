/**
 * POS Split Payment Module
 * Hỗ trợ thanh toán kết hợp nhiều phương thức (VD: tiền mặt + chuyển khoản)
 *
 * Exports: window.posSplitPaymentMethods
 */
window.posSplitPaymentMethods = {
  // Split payment state
  isSplitPayment: false,
  splitPayments: [],
  // [{method: 'cash', amount: 200000}, {method: 'transfer', amount: 100000}]

  toggleSplitPayment() {
    this.isSplitPayment = !this.isSplitPayment;
    if (this.isSplitPayment) {
      // Khởi tạo 2 hàng mặc định: Tiền mặt + Chuyển khoản
      this.splitPayments = [
        { method: "cash", amount: this.getTotalWithTax(), label: "Tiền mặt" },
        { method: "transfer", amount: 0, label: "Chuyển khoản" },
      ];
    } else {
      this.splitPayments = [];
      // Quay lại single payment
      this.paymentMethod = "cash";
      this.cash = this.getTotalWithTax();
      this.updateChange();
    }
  },

  /**
   * Thêm một hàng thanh toán mới
   */
  addSplitRow() {
    this.splitPayments.push({ method: "cash", amount: 0, label: "Tiền mặt" });
  },

  /**
   * Xóa hàng thanh toán (phải còn ít nhất 2)
   */
  removeSplitRow(index) {
    if (this.splitPayments.length <= 2) return;
    this.splitPayments.splice(index, 1);
  },

  /**
   * Cập nhật label khi đổi method
   */
  updateSplitLabel(index) {
    const row = this.splitPayments[index];
    if (!row) return;
    const labels = {
      cash: "Tiền mặt",
      transfer: "Chuyển khoản",
      card: "Thẻ",
    };
    // Kiểm tra WooCommerce gateway
    if (row.method.startsWith("ttck_up_")) {
      const gw = (this.wooGateways || []).find((g) => g.id === row.method);
      row.label = gw?.title || "CK ngân hàng";
    } else {
      row.label = labels[row.method] || row.method;
    }
  },

  /**
   * Cập nhật số tiền split row
   */
  updateSplitAmount(index, value) {
    const row = this.splitPayments[index];
    if (!row) return;
    row.amount = parseFloat(String(value).replace(/[^0-9]/g, "")) || 0;
  },

  /**
   * Auto-fill: hàng đầu tiên = total - tổng các hàng khác
   */
  autoFillFirstSplit() {
    if (this.splitPayments.length < 2) return;
    const total = this.getTotalWithTax();
    const othersSum = this.splitPayments
      .slice(1)
      .reduce((s, r) => s + (r.amount || 0), 0);
    this.splitPayments[0].amount = Math.max(0, total - othersSum);
  },

  /**
   * Tổng đã nhập trong split
   */
  getSplitTotal() {
    return this.splitPayments.reduce((s, r) => s + (r.amount || 0), 0);
  },

  /**
   * Còn thiếu / thừa
   */
  getSplitRemaining() {
    return this.getTotalWithTax() - this.getSplitTotal();
  },

  /**
   * Validate split payment đủ tiền chưa
   */
  isSplitPaymentValid() {
    if (!this.isSplitPayment) return true;
    return Math.abs(this.getSplitRemaining()) < 1; // tolerance < 1đ
  },

  /**
   * Lấy text tóm tắt phương thức thanh toán (cho receipt)
   */
  getSplitPaymentSummary() {
    if (!this.isSplitPayment || this.splitPayments.length === 0) return "";
    return this.splitPayments
      .filter((r) => r.amount > 0)
      .map((r) => `${r.label}: ${this.formatPrice(r.amount)}`)
      .join(" + ");
  },
};
