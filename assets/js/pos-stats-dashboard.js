(function () {
  const page = document.getElementById("tgs-pos-dashboard-page");
  if (!page) {
    return;
  }

  const config = window.posCommonConfig || {};
  const today = new Date();
  const state = {
    startDate: formatDateInput(today),
    endDate: formatDateInput(today),
    productsTab: "sold",
    isLoading: false,
    productFilters: {
      index: "",
      name: "",
      sku: "",
      beginning: "",
      sold: "",
      ending: "",
    },
  };

  const elements = {
    startDate: document.getElementById("dashboard-start-date"),
    endDate: document.getElementById("dashboard-end-date"),
    applyButton: document.getElementById("dashboard-apply-filter"),
    resetDateButton: document.getElementById("dashboard-reset-date"),
    loading: document.getElementById("dashboard-loading"),
    rangeLabel: document.getElementById("dashboard-range-label"),
    totalRevenue: document.getElementById("dashboard-total-revenue"),
    totalOrders: document.getElementById("dashboard-total-orders"),
    promoOrders: document.getElementById("dashboard-promo-orders"),
    peakHour: document.getElementById("dashboard-peak-hour"),
    modalPeakHour: document.getElementById("dashboard-modal-peak-hour"),
    hourlyEmpty: document.getElementById("dashboard-hourly-empty"),
    hourlyChart: document.getElementById("dashboard-hourly-chart"),
    openHourlyModalInline: document.getElementById("dashboard-open-hourly-modal"),
    openHourlyModalFixed: document.getElementById("dashboard-open-hourly-modal-fixed"),
    hourlyModal: document.getElementById("dashboard-hourly-modal"),
    hourlyModalClose: Array.from(document.querySelectorAll("[data-hourly-close='1']")),
    allProducts: document.getElementById("dashboard-all-products"),
    columnFilters: Array.from(document.querySelectorAll(".dashboard-column-filter")),
    productsTabs: Array.from(document.querySelectorAll(".dashboard-products-tab")),
    exportProductsBtn: document.getElementById("dashboard-export-products-btn"),
    exportModal: document.getElementById("dashboard-export-modal"),
    exportCheckboxes: Array.from(document.querySelectorAll(".dashboard-export-checkbox")),
  };

  bindEvents();
  syncDateInputsFromState();
  loadDashboard();

  function bindEvents() {
    elements.applyButton.addEventListener("click", () => {
      state.startDate = getDateValueFromInput(elements.startDate, state.startDate);
      state.endDate = getDateValueFromInput(elements.endDate, state.endDate);
      syncDateInputsFromState();
      loadDashboard();
    });

    elements.resetDateButton.addEventListener("click", () => {
      const now = formatDateInput(new Date());
      state.startDate = now;
      state.endDate = now;
      syncDateInputsFromState();
      loadDashboard();
    });

    elements.startDate.addEventListener("change", () => {
      state.startDate = getDateValueFromInput(elements.startDate, state.startDate);
      syncDateInputsFromState();
    });

    elements.endDate.addEventListener("change", () => {
      state.endDate = getDateValueFromInput(elements.endDate, state.endDate);
      syncDateInputsFromState();
    });

    elements.productsTabs.forEach((button) => {
      button.addEventListener("click", () => {
        const tab = button.dataset.tab === "gift" ? "gift" : "sold";
        if (state.productsTab === tab) {
          return;
        }

        state.productsTab = tab;
        syncProductsTabs();
        renderProductsByActiveTab();
      });
    });

    elements.columnFilters.forEach((input) => {
      input.addEventListener("input", () => {
        const key = input.dataset.colFilter || "";
        if (!key || !Object.prototype.hasOwnProperty.call(state.productFilters, key)) {
          return;
        }
        state.productFilters[key] = String(input.value || "").trim().toLowerCase();
        renderProductsByActiveTab();
      });
    });

    const openHourlyModal = () => {
      if (!elements.hourlyModal) return;
      elements.hourlyModal.classList.remove("hidden");
      elements.hourlyModal.classList.add("flex");
    };

    const closeHourlyModal = () => {
      if (!elements.hourlyModal) return;
      elements.hourlyModal.classList.add("hidden");
      elements.hourlyModal.classList.remove("flex");
    };

    if (elements.openHourlyModalInline) {
      elements.openHourlyModalInline.addEventListener("click", openHourlyModal);
    }
    if (elements.openHourlyModalFixed) {
      elements.openHourlyModalFixed.addEventListener("click", openHourlyModal);
    }
    elements.hourlyModalClose.forEach((el) => {
      el.addEventListener("click", closeHourlyModal);
    });

    if (elements.exportProductsBtn) {
      elements.exportProductsBtn.addEventListener("click", openDashboardExportModal);
    }
  }

  async function loadDashboard() {
    if (state.isLoading) {
      return;
    }

    state.isLoading = true;
    elements.loading.classList.remove("hidden");
    elements.loading.classList.add("flex");

    try {
      const formData = new FormData();
      formData.append("action", "tgs_pos_get_dashboard_stats");
      formData.append("nonce", config.nonce || "");
      formData.append("preset", "custom");
      formData.append("start_date", state.startDate);
      formData.append("end_date", state.endDate);

      const response = await fetch(
        config.ajaxUrl || "/wp-admin/admin-ajax.php",
        {
          method: "POST",
          body: formData,
        },
      );
      const json = await response.json();

      if (!json.success) {
        throw new Error(json.data?.message || "Không thể tải thống kê");
      }

      renderDashboard(json.data || {});
    } catch (error) {
      renderDashboard({});
      elements.rangeLabel.textContent =
        error.message || "Không thể tải thống kê.";
    } finally {
      state.isLoading = false;
      elements.loading.classList.add("hidden");
      elements.loading.classList.remove("flex");
    }
  }

  function renderDashboard(data) {
    const summary = data.summary || {};
    const hourlyBreakdown = Array.isArray(data.hourly_breakdown)
      ? data.hourly_breakdown
      : [];
    const topProducts = Array.isArray(data.top_products)
      ? data.top_products
      : [];
    const giftProducts = Array.isArray(data.gift_products)
      ? data.gift_products
      : [];

    elements.rangeLabel.textContent =
      data.range_label ||
      buildFallbackRangeLabel(state.startDate, state.endDate);
    elements.totalRevenue.textContent = formatCurrency(
      summary.total_revenue || 0,
    );
    elements.totalOrders.textContent = formatNumber(summary.total_orders || 0);
    elements.promoOrders.textContent = formatNumber(summary.promo_orders || 0);

    renderHourly(hourlyBreakdown, data.peak_hour || null);
    storeProductsForExport(topProducts, giftProducts);
    syncProductsTabs();
    renderProductsByActiveTab();
  }

  function renderProductsByActiveTab() {
    const isGiftTab = state.productsTab === "gift";
    const rawItems = isGiftTab ? dashboardProductsData.gift : dashboardProductsData.sold;
    const items = applyProductFilters(rawItems);
    const emptyMessage = isGiftTab
      ? "Chưa có dữ liệu hàng tặng trong khoảng thời gian đã chọn."
      : "Chưa có dữ liệu sản phẩm trong khoảng thời gian đã chọn.";
    renderTopProducts(items, emptyMessage);
  }

  function renderHourly(items, peakHour) {
    elements.hourlyChart.innerHTML = "";

    if (
      !items.length ||
      items.every((item) => Number(item.orders || 0) === 0)
    ) {
      elements.hourlyEmpty.classList.remove("hidden");
      if (elements.peakHour) {
        elements.peakHour.textContent = "Chưa có dữ liệu";
      }
      if (elements.modalPeakHour) {
        elements.modalPeakHour.textContent = "Chưa có dữ liệu";
      }
      return;
    }

    elements.hourlyEmpty.classList.add("hidden");
    const maxOrders = Math.max(
      ...items.map((item) => Number(item.orders || 0)),
      1,
    );

    items.forEach((item) => {
      const orders = Number(item.orders || 0);
      const revenue = Number(item.revenue || 0);
      const percentage = maxOrders > 0 ? (orders / maxOrders) * 100 : 0;
      const bar = document.createElement("div");
      bar.className = "dashboard-hourly-bar";
      bar.innerHTML = `
        <span class="dashboard-hourly-bar__count">${escapeHtml(formatNumber(orders))}</span>
        <div class="dashboard-hourly-bar__track">
          <div class="dashboard-hourly-bar__fill" style="height:${Math.max(percentage, orders > 0 ? 6 : 0)}%"></div>
        </div>
        <span class="dashboard-hourly-bar__label">${escapeHtml(item.hour_label || "00:00")}</span>
        <span class="dashboard-hourly-bar__revenue">${escapeHtml(formatCompactCurrency(revenue))}</span>
      `;
      elements.hourlyChart.appendChild(bar);
    });

    if (peakHour && Number(peakHour.orders || 0) > 0) {
      const peakText = `${peakHour.hour_label} • ${formatNumber(
        peakHour.orders,
      )} đơn • ${formatCurrency(peakHour.revenue || 0)}`;
      if (elements.peakHour) {
        elements.peakHour.textContent = peakText;
      }
      if (elements.modalPeakHour) {
        elements.modalPeakHour.textContent = peakText;
      }
    } else {
      if (elements.peakHour) {
        elements.peakHour.textContent = "Chưa có dữ liệu";
      }
      if (elements.modalPeakHour) {
        elements.modalPeakHour.textContent = "Chưa có dữ liệu";
      }
    }
  }

  function renderTopProducts(items, emptyMessage) {
    if (!items.length) {
      elements.allProducts.innerHTML =
        `<tr><td colspan="6" class="px-3 py-8 text-center text-sm text-gray-400">${escapeHtml(emptyMessage || "Chưa có dữ liệu sản phẩm trong khoảng thời gian đã chọn.")}</td></tr>`;
      return;
    }

    elements.allProducts.innerHTML = items
      .map((item, index) => {
        const sku = item.product_sku
          ? escapeHtml(item.product_sku)
          : '<span class="text-gray-300">-</span>';
        const beginningInv = formatNumber(item.beginning_inventory || 0);
        const endingInv = formatNumber(item.ending_inventory || 0);
        const qtySold = formatNumber(item.qty_sold || 0);
        return `
          <tr class="border-b border-gray-100 last:border-b-0">
            <td class="px-2 py-2 font-semibold text-gray-600">${index + 1}</td>
            <td class="px-2 py-2">
              <div class="font-medium text-gray-800">${escapeHtml(item.product_name || "Sản phẩm")}</div>
            </td>
            <td class="px-2 py-2 text-gray-500">${sku}</td>
            <td class="px-2 py-2 text-right font-semibold text-gray-700">${beginningInv}</td>
            <td class="px-2 py-2 text-right font-semibold text-gray-700">${qtySold}</td>
            <td class="px-2 py-2 text-right font-semibold text-gray-700">${endingInv}</td>
          </tr>
        `;
      })
      .join("");
  }

  function syncProductsTabs() {
    elements.productsTabs.forEach((button) => {
      button.classList.toggle(
        "is-active",
        button.dataset.tab === state.productsTab,
      );
    });
  }

  function syncDateInputsFromState() {
    elements.startDate.value = state.startDate;
    elements.endDate.value = state.endDate;
  }

  function getDateValueFromInput(input, fallback) {
    const value = String(input?.value || "").trim();
    return /^\d{4}-\d{2}-\d{2}$/.test(value) ? value : fallback;
  }

  function buildFallbackRangeLabel(startDate, endDate) {
    if (startDate === endDate) {
      return `Đang hiển thị dữ liệu ngày ${formatDisplayDate(startDate)}.`;
    }

    return `Đang hiển thị dữ liệu từ ${formatDisplayDate(startDate)} đến ${formatDisplayDate(endDate)}.`;
  }

  function formatDateInput(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, "0");
    const day = String(date.getDate()).padStart(2, "0");
    return `${year}-${month}-${day}`;
  }

  function formatDisplayDate(value) {
    if (!value) return "";
    const [year, month, day] = value.split("-");
    if (!year || !month || !day) return value;
    return `${day}/${month}/${year}`;
  }

  function applyProductFilters(items) {
    const list = Array.isArray(items) ? items : [];
    return list.filter((item, idx) => {
      const checks = {
        index: String(idx + 1),
        name: String(item?.product_name || ""),
        sku: String(item?.product_sku || ""),
        beginning: formatNumber(item?.beginning_inventory || 0),
        sold: formatNumber(item?.qty_sold || 0),
        ending: formatNumber(item?.ending_inventory || 0),
      };

      return Object.keys(state.productFilters).every((key) => {
        const keyword = state.productFilters[key];
        if (!keyword) return true;
        return String(checks[key] || "").toLowerCase().includes(keyword);
      });
    });
  }

  function formatCurrency(value) {
    return new Intl.NumberFormat("vi-VN", {
      style: "currency",
      currency: "VND",
      maximumFractionDigits: 0,
    }).format(Number(value || 0));
  }

  function formatCompactCurrency(value) {
    const amount = Number(value || 0);
    if (amount === 0) {
      return "0đ";
    }
    if (amount >= 1000000) {
      return `${(amount / 1000000).toFixed(amount >= 10000000 ? 0 : 1)}tr`;
    }
    if (amount >= 1000) {
      return `${Math.round(amount / 1000)}k`;
    }
    return `${Math.round(amount)}đ`;
  }

  function formatNumber(value) {
    return new Intl.NumberFormat("vi-VN").format(Number(value || 0));
  }

  function escapeHtml(value) {
    return String(value ?? "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/\"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  // Store current products data for export
  let dashboardProductsData = {
    sold: [],
    gift: [],
  };

  function storeProductsForExport(soldItems, giftItems) {
    dashboardProductsData = {
      sold: Array.isArray(soldItems) ? soldItems : [],
      gift: Array.isArray(giftItems) ? giftItems : [],
    };
  }

  function getActiveProductsForExport() {
    return state.productsTab === "gift"
      ? dashboardProductsData.gift
      : dashboardProductsData.sold;
  }

  function openDashboardExportModal() {
    if (elements.exportModal) {
      elements.exportModal.classList.remove("hidden");
      elements.exportModal.classList.add("flex");
    }
  }

  function closeDashboardExportModal() {
    if (elements.exportModal) {
      elements.exportModal.classList.add("hidden");
      elements.exportModal.classList.remove("flex");
    }
  }

  function exportDashboardProductsToExcel() {
    const selectedColumns = [];
    const columnLabels = {
      "stt": "#",
      "product_name": "Sản phẩm",
      "product_sku": "SKU",
      "beginning_inventory": "Tồn đầu",
      "qty_sold": "SL bán",
      "ending_inventory": "Tồn cuối",
    };

    // Get selected columns
    elements.exportCheckboxes.forEach((checkbox) => {
      if (checkbox.checked) {
        selectedColumns.push(checkbox.dataset.col);
      }
    });

    if (selectedColumns.length === 0) {
      alert("Vui lòng chọn ít nhất một cột để xuất");
      return;
    }

    // Prepare CSV data
    const headers = selectedColumns.map((col) => columnLabels[col] || col);
    const rows = [headers];
    const exportItems = getActiveProductsForExport();

    exportItems.forEach((item, index) => {
      const row = [];
      selectedColumns.forEach((col) => {
        if (col === "stt") {
          row.push(index + 1);
        } else if (col === "product_name") {
          row.push(item.product_name || "");
        } else if (col === "product_sku") {
          row.push(item.product_sku || "");
        } else if (col === "beginning_inventory") {
          row.push(item.beginning_inventory || 0);
        } else if (col === "qty_sold") {
          row.push(item.qty_sold || 0);
        } else if (col === "ending_inventory") {
          row.push(item.ending_inventory || 0);
        }
      });
      rows.push(row);
    });

    // Convert to CSV
    const csv = rows
      .map((row) =>
        row
          .map((cell) => {
            const cellStr = String(cell || "");
            if (cellStr.includes(",") || cellStr.includes('"') || cellStr.includes("\n")) {
              return `"${cellStr.replace(/"/g, '""')}"`;
            }
            return cellStr;
          })
          .join(","),
      )
      .join("\n");

    // Add UTF-8 BOM for proper Vietnamese character handling in Excel
    const bom = "\uFEFF";
    const csvWithBom = bom + csv;

    // Create download link
    const blob = new Blob([csvWithBom], { type: "text/csv;charset=utf-8;" });
    const link = document.createElement("a");
    const url = URL.createObjectURL(blob);

    const now = new Date();
    const dateStr = `${String(now.getDate()).padStart(2, "0")}-${String(now.getMonth() + 1).padStart(2, "0")}-${now.getFullYear()}`;
    const filePrefix = state.productsTab === "gift" ? "hang-tang" : "san-pham-da-ban";
    link.setAttribute("href", url);
    link.setAttribute("download", `${filePrefix}-${dateStr}.csv`);
    link.style.visibility = "hidden";

    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);

    // Close modal
    closeDashboardExportModal();
  }

  // Make functions available globally for HTML onclick handlers
  window.openDashboardExportModal = openDashboardExportModal;
  window.closeDashboardExportModal = closeDashboardExportModal;
  window.exportDashboardProductsToExcel = exportDashboardProductsToExcel;
})();
