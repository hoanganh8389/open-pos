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

  setGroupedItemNote(displayItem, note) {
    const rawItems = this.getRawCartItemsForDisplayItem(displayItem);
    rawItems.forEach((item) => {
      item.note = note;
    });
  },

  /**
   * Lấy note của item
   */
  getItemNote(cartKey) {
    const tab = this.getCurrentTab();
    const item = tab.cart.find((i) => i.cartKey === cartKey);
    return item?.note || "";
  },

  getGroupedItemNote(displayItem) {
    const rawItems = this.getRawCartItemsForDisplayItem(displayItem);
    const notes = [...new Set(rawItems.map((item) => item?.note || "").filter(Boolean))];
    return notes.length === 1 ? notes[0] : "";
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
