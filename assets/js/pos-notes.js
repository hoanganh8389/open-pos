/**
 * POS Notes Module
 * Ghi chú đơn hàng + ghi chú từng sản phẩm trong giỏ
 *
 * Exports: window.posNotesMethods
 */
window.posNotesMethods = {
  // Order-level note
  orderNote: "",

  /**
   * Set note cho item trong giỏ hàng dựa trên cartKey
   */
  setItemNote(cartKey, note) {
    const tab = this.getCurrentTab();
    const item = tab.cart.find((i) => i.cartKey === cartKey);
    if (item) {
      item.note = note;
    }
  },

  /**
   * Lấy note của item
   */
  getItemNote(cartKey) {
    const tab = this.getCurrentTab();
    const item = tab.cart.find((i) => i.cartKey === cartKey);
    return item?.note || "";
  },

  /**
   * Clear tất cả notes
   */
  clearAllNotes() {
    this.orderNote = "";
    const tab = this.getCurrentTab();
    tab.cart.forEach((item) => {
      item.note = "";
    });
  },
};
