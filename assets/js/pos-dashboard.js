/**
 * POS Mini Dashboard + Realtime Stock Module
 * Dashboard: thống kê nhanh hôm nay (doanh thu, số đơn)
 * Stock: polling cập nhật tồn kho real-time
 *
 * Exports: window.posDashboardMethods
 */
window.posDashboardMethods = {
  // Dashboard state
  showMiniDashboard: false,
  dashboardData: {
    todaySales: 0,
    todayOrders: 0,
    avgOrderValue: 0,
  },
  isDashboardLoading: false,

  // Realtime stock polling (30s)
  _stockPollingId: null,

  toggleMiniDashboard() {
    this.showMiniDashboard = !this.showMiniDashboard;
    if (this.showMiniDashboard) {
      this.loadDashboardData();
    }
  },

  closeMiniDashboard() {
    this.showMiniDashboard = false;
  },

  /**
   * Tải dữ liệu dashboard từ order history
   * Sử dụng endpoint tgs_pos_list_orders đã có sẵn
   */
  async loadDashboardData() {
    this.isDashboardLoading = true;
    try {
      const formData = new FormData();
      formData.append("action", "tgs_pos_list_orders");
      formData.append("nonce", window.posTailwindConfig?.nonce || "");

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        { method: "POST", body: formData },
      );
      const data = await response.json();

      if (data.success && Array.isArray(data.data)) {
        const today = new Date().toISOString().slice(0, 10);
        const todayOrders = data.data.filter((o) => {
          const d = (o.created_at || o.date || "").slice(0, 10);
          return d === today;
        });

        const totalSales = todayOrders.reduce(
          (s, o) => s + parseFloat(o.total || o.amount || 0),
          0,
        );
        this.dashboardData = {
          todaySales: totalSales,
          todayOrders: todayOrders.length,
          avgOrderValue:
            todayOrders.length > 0
              ? Math.round(totalSales / todayOrders.length)
              : 0,
        };
      }
    } catch (err) {
      console.error("Dashboard load error:", err);
    } finally {
      this.isDashboardLoading = false;
    }
  },

  /**
   * Bắt đầu polling cập nhật tồn kho (30s)
   * Chú ý: hàm này chỉ dùng trong main POS app (có selectedCategoryPath, categoryProducts, ...)
   * Cập nhật stock_qty cho categoryProducts + productQuickResults
   */
  startStockPolling() {
    this.stopStockPolling();
    this._stockPollingId = setInterval(() => {
      this._refreshStockSilently();
    }, 30000); // 30s
  },

  stopStockPolling() {
    if (this._stockPollingId) {
      clearInterval(this._stockPollingId);
      this._stockPollingId = null;
    }
  },

  /**
   * Silent stock refresh – cập nhật tồn kho không gây rung UI
   */
  async _refreshStockSilently() {
    // Chỉ refresh nếu tab đang hiển thị sản phẩm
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

      // Gửi theo danh mục đang chọn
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
        data.data.forEach((p) => {
          const id = p.tgs_product_id || p.id;
          stockMap[id] = p.stock_qty || 0;
        });

        // Cập nhật categoryProducts
        this.categoryProducts.forEach((p) => {
          const id = p.tgs_product_id || p.id;
          if (id in stockMap) p.stock_qty = stockMap[id];
        });

        // Cập nhật productQuickResults
        this.productQuickResults.forEach((p) => {
          const id = p.tgs_product_id || p.id;
          if (id in stockMap) p.stock_qty = stockMap[id];
        });
      }
    } catch (err) {
      // Silent – không show toast
    }
  },
};

/**
 * Standalone Alpine component factory cho Mini Dashboard widget
 * Dùng trên tất cả các trang POS (orders, customers, expiring, settings)
 * không phụ thuộc vào main POS app.
 */
window.miniDashboard = function () {
  return {
    show: false,
    loading: false,
    data: { todaySales: 0, todayOrders: 0, avgOrderValue: 0 },

    init() {
      // Expose global toggle để sidebar và phím tắt F10 có thể gọi
      window.tgsToggleMiniDashboard = () => this.toggle();
    },

    toggle() {
      this.show = !this.show;
      if (this.show) this.load();
    },

    close() {
      this.show = false;
    },

    async load() {
      this.loading = true;
      try {
        const cfg = window.posTailwindConfig || window.posCommonConfig || {};
        const fd = new FormData();
        fd.append('action', 'tgs_pos_list_orders');
        fd.append('nonce', cfg.nonce || '');
        const res = await fetch(cfg.ajaxUrl || '/wp-admin/admin-ajax.php', { method: 'POST', body: fd });
        const json = await res.json();
        if (json.success && Array.isArray(json.data)) {
          const today = new Date().toISOString().slice(0, 10);
          const todayOrders = json.data.filter(o => (o.created_at || '').slice(0, 10) === today);
          const totalSales = todayOrders.reduce((s, o) => s + parseFloat(o.total || 0), 0);
          this.data = {
            todaySales: totalSales,
            todayOrders: todayOrders.length,
            avgOrderValue: todayOrders.length > 0 ? Math.round(totalSales / todayOrders.length) : 0,
          };
        }
      } catch (e) {
        console.error('Dashboard load error:', e);
      } finally {
        this.loading = false;
      }
    },

    formatPrice(v) {
      return new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(v || 0);
    },
  };
};
