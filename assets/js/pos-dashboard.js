/**
 * POS Stock Polling Module
 * Dùng trong màn hình POS chính để cập nhật tồn kho realtime.
 */
window.posDashboardMethods = {
  _stockPollingId: null,

  startStockPolling() {
    this.stopStockPolling();
    this._stockPollingId = setInterval(() => {
      this._refreshStockSilently();
    }, 30000);
  },

  stopStockPolling() {
    if (this._stockPollingId) {
      clearInterval(this._stockPollingId);
      this._stockPollingId = null;
    }
  },

  async _refreshStockSilently() {
    if (document.hidden) return;

    try {
      const formData = new FormData();
      formData.append("action", "tgs_pos_get_products_by_category");
      formData.append(
        "nonce",
        window.posTailwindConfig?.nonce ||
          window.posTailwindConfig?.tgsNonce ||
          "",
      );

      if (this.selectedCategoryPath) {
        formData.append("category_path", this.selectedCategoryPath);
      } else {
        formData.append("cat_id", this.selectedCategoryId || 0);
      }

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        { method: "POST", body: formData },
      );
      const data = await response.json();

      if (data.success && Array.isArray(data.data)) {
        const stockMap = {};
        data.data.forEach((product) => {
          const productId = product.tgs_product_id || product.id;
          stockMap[productId] = product.stock_qty || 0;
        });

        this.categoryProducts.forEach((product) => {
          const productId = product.tgs_product_id || product.id;
          if (productId in stockMap) {
            product.stock_qty = stockMap[productId];
          }
        });

        this.productQuickResults.forEach((product) => {
          const productId = product.tgs_product_id || product.id;
          if (productId in stockMap) {
            product.stock_qty = stockMap[productId];
          }
        });

        // Đồng bộ tồn vào kho tìm kiếm client-side (simple search)
        if (window.posProductSimpleSearch) {
          window.posProductSimpleSearch.syncStockById(stockMap);
        }
      }
    } catch (error) {
      // Silent refresh.
    }
  },
};
