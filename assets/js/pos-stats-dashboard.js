(function () {
  const page = document.getElementById("tgs-pos-dashboard-page");
  if (!page) {
    return;
  }

  const config = window.posCommonConfig || {};
  const DASHBOARD_VERSION_POLL_MS = 10000;
  const today = new Date();
  const state = {
    startDate: formatDateInput(today),
    endDate: formatDateInput(today),
    productsTab: "all",
    isLoading: false,
    isVersionCheckInFlight: false,
    dataVersion: "",
    selectedStrategicGroups: [],
    strategicGroupsOpen: false,
    productFilters: {
      index: "",
      name: "",
      sku: "",
      beginning: "",
      sold: "",
      revenue: "",
      ending: "",
    },
    /*
     * Ô TÌM NHANH — chỉ hiện trên điện thoại.
     *
     * Bảy ô lọc theo cột nhét vừa màn 390px thì mỗi ô rộng chừng 40px, gõ
     * không nổi (lớp điện thoại giấu hẳn hàng đó đi). Mà lúc cầm điện thoại đi
     * kiểm hàng, thứ cần chỉ là "tìm đúng mã này". Nên thay bằng một ô duy
     * nhất dò CẢ tên LẪN mã — hoặc, chứ không phải và, xem applyProductFilters.
     */
    quickSearch: "",
  };

  const elements = {
    quickSearch: document.getElementById("dashboard-mobile-search"),
    startDate: document.getElementById("dashboard-start-date"),
    endDate: document.getElementById("dashboard-end-date"),
    applyButton: document.getElementById("dashboard-apply-filter"),
    resetDateButton: document.getElementById("dashboard-reset-date"),
    loading: document.getElementById("dashboard-loading-overlay"),
    rangeLabel: document.getElementById("dashboard-range-label"),
    cashRevenue: document.getElementById("dashboard-cash-revenue"),
    voucherRevenue: document.getElementById("dashboard-voucher-revenue"),
    voucherCard: document.getElementById("dashboard-voucher-card"),
    offsetRevenue: document.getElementById("dashboard-offset-revenue"),
    offsetCard: document.getElementById("dashboard-offset-card"),
    transferBreakdown: document.getElementById("dashboard-transfer-breakdown"),
    voucherBreakdown: document.getElementById("dashboard-voucher-breakdown"),
    ordersAmount: document.getElementById("dashboard-orders-amount"),
    returnAmount: document.getElementById("dashboard-return-amount"),
    netSales: document.getElementById("dashboard-net-sales"),
    collectedDiff: document.getElementById("dashboard-collected-diff"),
    transferRevenue: document.getElementById("dashboard-transfer-revenue"),
    refundAmount: document.getElementById("dashboard-refund-amount"),
    netRevenue: document.getElementById("dashboard-net-revenue"),
    totalOrders: document.getElementById("dashboard-total-orders"),
    returnOrders: document.getElementById("dashboard-return-orders"),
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
    strategicGroups: document.getElementById("dashboard-strategic-groups"),
    strategicSummary: document.getElementById("dashboard-strategic-summary"),
  };

  let dashboardProductsData = {
    all: [],
    sold: [],
    gift: [],
  };

  bindEvents();
  syncDateInputsFromState();
  loadDashboard();
  startDashboardVersionPolling();

  function bindEvents() {
    if (elements.applyButton) {
      elements.applyButton.addEventListener("click", () => {
        state.startDate = getDateValueFromInput(elements.startDate, state.startDate);
        state.endDate = getDateValueFromInput(elements.endDate, state.endDate);
        syncDateInputsFromState();
        loadDashboard();
      });
    }

    if (elements.resetDateButton) {
      elements.resetDateButton.addEventListener("click", () => {
        const now = formatDateInput(new Date());
        state.startDate = now;
        state.endDate = now;
        syncDateInputsFromState();
        loadDashboard();
      });
    }

    if (elements.startDate) {
      elements.startDate.addEventListener("change", () => {
        state.startDate = getDateValueFromInput(elements.startDate, state.startDate);
        syncDateInputsFromState();
      });
    }

    if (elements.endDate) {
      elements.endDate.addEventListener("change", () => {
        state.endDate = getDateValueFromInput(elements.endDate, state.endDate);
        syncDateInputsFromState();
      });
    }

    elements.productsTabs.forEach((button) => {
      button.addEventListener("click", () => {
        const tab = normalizeProductsTab(button.dataset.tab);
        if (state.productsTab === tab) {
          return;
        }

        state.productsTab = tab;
        state.selectedStrategicGroups = [];
        state.strategicGroupsOpen = false;
        syncProductsTabs();
        renderProductsByActiveTab();
      });
    });

    if (elements.quickSearch) {
      elements.quickSearch.addEventListener("input", () => {
        state.quickSearch = normalizeSearchText(elements.quickSearch.value || "");
        renderProductsByActiveTab();
      });
    }

    elements.columnFilters.forEach((input) => {
      input.addEventListener("input", () => {
        const key = input.dataset.colFilter || "";
        if (!key || !Object.prototype.hasOwnProperty.call(state.productFilters, key)) {
          return;
        }
        state.productFilters[key] = normalizeSearchText(input.value || "");
        renderProductsByActiveTab();
      });
    });

    if (elements.strategicGroups) {
      elements.strategicGroups.addEventListener("click", (event) => {
        event.stopPropagation();
        const toggle = event.target.closest(".dashboard-strategic-select__toggle");
        if (toggle) {
          state.strategicGroupsOpen = !state.strategicGroupsOpen;
          renderStrategicGroupFilters(getRawProductsByActiveTab());
          return;
        }

        const clearButton = event.target.closest(".dashboard-strategic-select__clear");
        if (clearButton) {
          event.stopPropagation();
          state.selectedStrategicGroups = [];
          renderProductsByActiveTab();
          return;
        }

        const option = event.target.closest(".dashboard-strategic-select__option");
        if (!option) {
          return;
        }

        const groupName = String(option.dataset.groupName || "");
        if (!groupName) {
          return;
        }

        const currentIndex = state.selectedStrategicGroups.indexOf(groupName);
        if (currentIndex === -1) {
          state.selectedStrategicGroups.push(groupName);
        } else {
          state.selectedStrategicGroups.splice(currentIndex, 1);
        }

        renderProductsByActiveTab();
      });

      document.addEventListener("click", (event) => {
        if (!state.strategicGroupsOpen || elements.strategicGroups.contains(event.target)) {
          return;
        }
        state.strategicGroupsOpen = false;
        renderStrategicGroupFilters(getRawProductsByActiveTab());
      });

      document.addEventListener("keydown", (event) => {
        if (event.key !== "Escape" || !state.strategicGroupsOpen) {
          return;
        }
        state.strategicGroupsOpen = false;
        renderStrategicGroupFilters(getRawProductsByActiveTab());
      });
    }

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
  }

  async function loadDashboard({ silent = false } = {}) {
    if (state.isLoading) {
      return;
    }

    state.isLoading = true;
    if (!silent) {
      state.selectedStrategicGroups = [];
      state.strategicGroupsOpen = false;
    }
    if (!silent && elements.loading) {
      elements.loading.classList.remove("hidden");
      elements.loading.classList.add("flex");
    }

    try {
      const formData = new FormData();
      formData.append("action", "tgs_pos_get_dashboard_stats");
      formData.append("nonce", config.nonce || "");
      formData.append("preset", "custom");
      formData.append("start_date", state.startDate);
      formData.append("end_date", state.endDate);

      const response = await fetch(config.ajaxUrl || "/wp-admin/admin-ajax.php", {
        method: "POST",
        body: formData,
      });
      const json = await response.json();

      if (!json.success) {
        throw new Error(json.data?.message || "Không thể tải thống kê");
      }

      const data = json.data || {};
      state.dataVersion = String(data.data_version || state.dataVersion || "");
      renderDashboard(data);
    } catch (error) {
      if (!silent) {
        renderDashboard({});
      }
      if (!silent && elements.rangeLabel) {
        elements.rangeLabel.textContent = error.message || "Không thể tải thống kê.";
      }
    } finally {
      state.isLoading = false;
      if (!silent && elements.loading) {
        elements.loading.classList.add("hidden");
        elements.loading.classList.remove("flex");
      }
    }
  }

  if (window.TGSPosTabSync) {
    window.TGSPosTabSync.register(() => loadDashboard({ silent: true }));
  }

  function startDashboardVersionPolling() {
    window.setInterval(checkDashboardVersion, DASHBOARD_VERSION_POLL_MS);
    document.addEventListener("visibilitychange", () => {
      if (!document.hidden) {
        checkDashboardVersion();
      }
    });
    window.addEventListener("focus", checkDashboardVersion);
  }

  async function checkDashboardVersion() {
    if (document.hidden || state.isLoading || state.isVersionCheckInFlight) {
      return;
    }

    state.isVersionCheckInFlight = true;
    try {
      const formData = new FormData();
      formData.append("action", "tgs_pos_get_dashboard_version");
      formData.append("nonce", config.nonce || "");

      const response = await fetch(config.ajaxUrl || "/wp-admin/admin-ajax.php", {
        method: "POST",
        body: formData,
      });
      const json = await response.json();
      if (!json.success) {
        return;
      }

      const nextVersion = String(json.data?.data_version || "");
      if (!nextVersion) {
        return;
      }
      if (!state.dataVersion) {
        state.dataVersion = nextVersion;
        return;
      }
      if (nextVersion !== state.dataVersion) {
        await loadDashboard({ silent: true });
      }
    } catch (error) {
      // Giữ nguyên số liệu đang hiển thị; lần kiểm tra tiếp theo sẽ tự thử lại.
    } finally {
      state.isVersionCheckInFlight = false;
    }
  }

  function renderDashboard(data) {
    const summary = data.summary || {};
    const hourlyBreakdown = Array.isArray(data.hourly_breakdown) ? data.hourly_breakdown : [];
    const soldProducts = Array.isArray(data.top_products) ? data.top_products : [];
    const giftProducts = Array.isArray(data.gift_products) ? data.gift_products : [];

    if (elements.rangeLabel) {
      elements.rangeLabel.textContent =
        data.range_label || buildFallbackRangeLabel(state.startDate, state.endDate);
    }
    /*
     * Vẽ mấy dòng chia nhỏ trong một ô thống kê.
     *
     * Vẽ từ MỘT dòng trở lên.
     *
     * Bản trước chỉ vẽ khi có từ hai dòng, định bụng tránh lặp lại con số lớn
     * phía trên. Nhưng đơn cũ chỉ có một loại (toàn quét mã, hoặc toàn voucher
     * 20K) nên chẳng ô nào chia ra cả — nhìn vào tưởng tính năng không chạy.
     * Một dòng ghi rõ ĐÓ LÀ LOẠI NÀO vẫn hơn không có gì.
     */
    function renderBreakdown(box, rows) {
      if (!box) return;

      const list = Array.isArray(rows)
        ? rows.filter((row) => Number(row?.amount || 0) > 0)
        : [];

      if (list.length === 0) {
        box.innerHTML = "";
        return;
      }

      box.innerHTML = list
        .map(
          (row) =>
            `<div class="dashboard-card__breakdown-row"><span>${escapeHtml(row.label || "")}</span><strong>${formatCurrency(row.amount || 0)}</strong></div>`,
        )
        .join("");
    }

    if (elements.cashRevenue) {
      elements.cashRevenue.textContent = formatCurrency(summary.cash_revenue || 0);
    }
    if (elements.ordersAmount) {
      elements.ordersAmount.textContent = formatCurrency(summary.orders_amount || 0);
    }
    if (elements.returnAmount) {
      elements.returnAmount.textContent = formatCurrency(summary.return_amount || 0);
    }
    if (elements.netSales) {
      elements.netSales.textContent = formatCurrency(summary.total_revenue || 0);
    }
    if (elements.collectedDiff) {
      /*
       * Chênh giữa tổng giá trị đã tất toán (tiền, voucher, đối trừ) và tiền
       * hàng của đơn. Voucher/đối trừ không phải dòng tiền nhưng vẫn khép nợ.
       */
      const diff = Math.round(Number(summary.collected_diff || 0));
      elements.collectedDiff.textContent = diff > 0
        ? `Thu thừa ${formatCurrency(diff)}`
        : (diff < 0 ? `Còn thiếu ${formatCurrency(Math.abs(diff))}` : "Đã thanh toán đủ");
      elements.collectedDiff.style.color = diff > 0
        ? "#047857"
        : (diff < 0 ? "#dc2626" : "#64748b");
    }
    if (elements.transferRevenue) {
      elements.transferRevenue.textContent = formatCurrency(summary.transfer_revenue || 0);
    }
    renderBreakdown(elements.transferBreakdown, summary.transfer_breakdown);
    /*
     * Ô voucher chỉ hiện khi trong kỳ có nhận voucher. Shop không dùng voucher
     * mà vẫn thấy một ô 0đ nằm giữa dãy thì chỉ tổ phải hỏi "cái này là gì".
     */
    if (elements.voucherRevenue) {
      const voucher = summary.voucher_revenue || 0;
      elements.voucherRevenue.textContent = formatCurrency(voucher);
      renderBreakdown(elements.voucherBreakdown, summary.voucher_breakdown);
      if (elements.voucherCard) {
        elements.voucherCard.style.display = voucher > 0 ? "" : "none";
      }
    }
    if (elements.offsetRevenue) {
      const offset = summary.offset_revenue || 0;
      elements.offsetRevenue.textContent = formatCurrency(offset);
      if (elements.offsetCard) {
        elements.offsetCard.style.display = offset > 0 ? "" : "none";
      }
    }
    if (elements.refundAmount) {
      elements.refundAmount.textContent = formatCurrency(summary.refund_amount || 0);
    }
    if (elements.netRevenue) {
      const netRevenue =
        summary.net_revenue != null
          ? summary.net_revenue
          : Math.max(
              0,
              (summary.cash_revenue || 0) +
                (summary.transfer_revenue || 0) +
                (summary.refund_amount || 0),
            );
      elements.netRevenue.textContent = formatCurrency(netRevenue);
    }
    if (elements.totalOrders) {
      elements.totalOrders.textContent = formatNumber(summary.total_orders || 0);
    }
    if (elements.returnOrders) {
      elements.returnOrders.textContent = formatNumber(summary.return_orders || 0);
    }
    if (elements.promoOrders) {
      elements.promoOrders.textContent = formatNumber(summary.promo_orders || 0);
    }

    renderHourly(hourlyBreakdown, data.peak_hour || null);
    storeProductsForExport(soldProducts, giftProducts);
    syncProductsTabs();
    renderProductsByActiveTab();
  }

  function renderProductsByActiveTab() {
    const rawItems = getRawProductsByActiveTab();
    renderStrategicGroupFilters(rawItems);

    const items = applyProductFilters(rawItems);
    const emptyMessage =
      state.productsTab === "gift"
        ? "Chưa có dữ liệu hàng tặng trong khoảng thời gian đã chọn."
        : state.productsTab === "sold"
          ? "Chưa có dữ liệu hàng bán trong khoảng thời gian đã chọn."
          : "Chưa có dữ liệu sản phẩm trong khoảng thời gian đã chọn.";

    renderStrategicSummary(items);
    renderTopProducts(items, emptyMessage);
  }

  function getRawProductsByActiveTab() {
    if (state.productsTab === "gift") {
      return dashboardProductsData.gift;
    }
    if (state.productsTab === "sold") {
      return dashboardProductsData.sold;
    }
    return dashboardProductsData.all;
  }

  function renderStrategicGroupFilters(products) {
    if (!elements.strategicGroups) {
      return;
    }

    const options = getStrategicGroupOptions(products);
    state.selectedStrategicGroups = state.selectedStrategicGroups.filter((groupName) =>
      options.some((option) => option.name === groupName),
    );

    if (!options.length) {
      elements.strategicGroups.innerHTML = "";
      state.strategicGroupsOpen = false;
      return;
    }

    const selectedCount = state.selectedStrategicGroups.length;
    const selectedLabel = selectedCount === 0
      ? "Tất cả nhóm hàng chiến lược"
      : selectedCount === 1
        ? state.selectedStrategicGroups[0]
        : `Đã chọn ${formatNumber(selectedCount)} nhóm`;
    const optionMarkup = options
      .map((option) => {
        const isActive = state.selectedStrategicGroups.indexOf(option.name) !== -1;
        return `
          <button type="button" role="option" aria-selected="${isActive ? "true" : "false"}"
            class="dashboard-strategic-select__option${isActive ? " is-selected" : ""}"
            data-group-name="${escapeHtml(option.name)}">
            <span class="dashboard-strategic-select__check" aria-hidden="true">${isActive ? "✓" : ""}</span>
            <span class="dashboard-strategic-select__name">${escapeHtml(option.name)}</span>
            <span class="dashboard-strategic-select__count">${escapeHtml(formatNumber(option.count))}</span>
          </button>
        `;
      })
      .join("");

    elements.strategicGroups.innerHTML = `
      <div class="dashboard-strategic-select${state.strategicGroupsOpen ? " is-open" : ""}">
        <button type="button" class="dashboard-strategic-select__toggle" aria-haspopup="listbox"
          aria-expanded="${state.strategicGroupsOpen ? "true" : "false"}">
          <span class="dashboard-strategic-select__toggle-label">${escapeHtml(selectedLabel)}</span>
          <span class="dashboard-strategic-select__toggle-meta">${escapeHtml(formatNumber(selectedCount))}/${escapeHtml(formatNumber(options.length))}</span>
          <span class="dashboard-strategic-select__chevron" aria-hidden="true">⌄</span>
        </button>
        <div class="dashboard-strategic-select__dropdown" role="listbox" aria-multiselectable="true">
          <div class="dashboard-strategic-select__header">
            <strong>Chọn nhóm hàng</strong>
            <button type="button" class="dashboard-strategic-select__clear"${selectedCount ? "" : " disabled"}>Bỏ chọn</button>
          </div>
          <div class="dashboard-strategic-select__options">${optionMarkup}</div>
        </div>
      </div>
    `;
  }

  function getStrategicGroupOptions(products) {
    const counts = {};
    const orders = {};

    (Array.isArray(products) ? products : []).forEach((product) => {
      const groups = Array.isArray(product?.strategic_groups) ? product.strategic_groups : [];
      groups.forEach((groupName) => {
        if (!groupName) {
          return;
        }

        counts[groupName] = (counts[groupName] || 0) + 1;
        const sortOrder = toFiniteNumber(product?.strategic_sort_order, Number.MAX_SAFE_INTEGER);
        if (orders[groupName] === undefined) {
          orders[groupName] = sortOrder;
        } else {
          orders[groupName] = Math.min(orders[groupName], sortOrder);
        }
      });
    });

    return Object.keys(counts)
      .sort((left, right) => {
        const leftOrder = toFiniteNumber(orders[left], Number.MAX_SAFE_INTEGER);
        const rightOrder = toFiniteNumber(orders[right], Number.MAX_SAFE_INTEGER);
        if (leftOrder !== rightOrder) {
          return leftOrder - rightOrder;
        }
        return left.localeCompare(right, "vi");
      })
      .map((groupName) => ({
        name: groupName,
        count: counts[groupName],
      }));
  }

  function renderStrategicSummary(items) {
    if (!elements.strategicSummary) {
      return;
    }

    const summaryItems = buildStrategicSummary(items);
    const totalQty = summaryItems.reduce((sum, item) => sum + Number(item.qty_sold || 0), 0);
    const totalRevenue = summaryItems.reduce((sum, item) => sum + Number(item.revenue || 0), 0);

    const cards = [
      {
        label: "Nhóm hàng có phát sinh",
        value: formatNumber(summaryItems.length),
        hint: "Số nhóm hàng có bán hoặc tặng trong kỳ",
      },
      {
        label: "Số lượng bán và tặng",
        value: formatNumber(totalQty),
        hint: "Tổng số lượng sản phẩm trong danh sách đang xem",
      },
      {
        label: "Doanh thu sản phẩm",
        value: formatCurrency(totalRevenue),
        hint: "Doanh thu của các nhóm hàng đang hiển thị",
      },
    ];

    elements.strategicSummary.innerHTML = cards
      .map(
        (card) => `
          <div class="dashboard-strategic-card">
            <span class="dashboard-strategic-card__label">${escapeHtml(card.label)}</span>
            <span class="dashboard-strategic-card__value">${escapeHtml(card.value)}</span>
          </div>
        `,
      )
      .join("");
  }

  function buildStrategicSummary(items) {
    const grouped = new Map();

    (Array.isArray(items) ? items : []).forEach((item) => {
      if (!item?.is_strategic_group) {
        return;
      }

      const groupLabel = String(item?.strategic_group_label || item?.primary_strategic_group || "");
      if (!groupLabel) {
        return;
      }

      if (!grouped.has(groupLabel)) {
        grouped.set(groupLabel, {
          group_label: groupLabel,
          sort_order: toFiniteNumber(item?.strategic_sort_order, Number.MAX_SAFE_INTEGER),
          qty_sold: 0,
          revenue: 0,
        });
      }

      const current = grouped.get(groupLabel);
      current.qty_sold += Number(item?.qty_sold || 0);
      current.revenue += Number(item?.revenue || 0);
      current.sort_order = Math.min(
        current.sort_order,
        toFiniteNumber(item?.strategic_sort_order, Number.MAX_SAFE_INTEGER),
      );
    });

    return Array.from(grouped.values()).sort((left, right) => {
      if (left.sort_order !== right.sort_order) {
        return left.sort_order - right.sort_order;
      }
      return String(left.group_label || "").localeCompare(String(right.group_label || ""), "vi");
    });
  }

  function renderHourly(items, peakHour) {
    if (!elements.hourlyChart) {
      return;
    }

    elements.hourlyChart.innerHTML = "";

    if (!items.length || items.every((item) => Number(item.orders || 0) === 0)) {
      if (elements.hourlyEmpty) {
        elements.hourlyEmpty.classList.remove("hidden");
      }
      if (elements.peakHour) {
        elements.peakHour.textContent = "Chưa có dữ liệu";
      }
      if (elements.modalPeakHour) {
        elements.modalPeakHour.textContent = "Chưa có dữ liệu";
      }
      return;
    }

    if (elements.hourlyEmpty) {
      elements.hourlyEmpty.classList.add("hidden");
    }
    const maxOrders = Math.max(...items.map((item) => Number(item.orders || 0)), 1);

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

    const peakText =
      peakHour && Number(peakHour.orders || 0) > 0
        ? `${peakHour.hour_label} • ${formatNumber(peakHour.orders)} đơn • ${formatCurrency(peakHour.revenue || 0)}`
        : "Chưa có dữ liệu";

    if (elements.peakHour) {
      elements.peakHour.textContent = peakText;
    }
    if (elements.modalPeakHour) {
      elements.modalPeakHour.textContent = peakText;
    }
  }

  function renderTopProducts(items, emptyMessage) {
    if (!elements.allProducts) {
      return;
    }

    if (!items.length) {
      elements.allProducts.innerHTML = `<tr><td colspan="7" class="px-3 py-8 text-center text-sm text-gray-400">${escapeHtml(emptyMessage || "Chưa có dữ liệu sản phẩm trong khoảng thời gian đã chọn.")}</td></tr>`;
      return;
    }

    let previousGroupLabel = null;

    elements.allProducts.innerHTML = items
      .map((item, index) => {
        const sku = item.product_sku
          ? escapeHtml(item.product_sku)
          : '<span class="text-gray-300">-</span>';
        const beginningInv = formatNumber(item.beginning_inventory || 0);
        const endingInv = formatNumber(item.ending_inventory || 0);
        const qtySold = formatNumber(item.qty_sold || 0);
        const revenue = formatCurrency(item.revenue || 0);
        const groupLabel = String(item.strategic_group_label || "").trim() || "Không thuộc nhóm hàng";
        const shouldRenderGroupHeader = groupLabel !== previousGroupLabel;
        previousGroupLabel = groupLabel;

        return `
          ${shouldRenderGroupHeader ? `
            <tr class="dashboard-group-row">
              <td colspan="7" class="px-1 py-2 text-xs font-bold uppercase tracking-[0.08em] text-red-600">
                ${escapeHtml(groupLabel)}
              </td>
            </tr>
          ` : ""}
          <tr class="border-b border-gray-100 last:border-b-0">
            <td class="px-1 py-1 font-semibold text-gray-600">${index + 1}</td>
            <td class="px-1 py-1" data-col="Sản phẩm">
              <div class="font-medium text-gray-800">${escapeHtml(item.product_name || "Sản phẩm")}</div>
            </td>
            <td class="px-1 py-1 text-gray-500" data-col="Mã hàng">${sku}</td>
            <td class="px-1 py-1 text-right font-semibold text-gray-700" data-col="Tồn đầu">${beginningInv}</td>
            <td class="px-1 py-1 text-right font-semibold text-gray-700" data-col="Bán">${qtySold}</td>
            <td class="px-1 py-1 text-right font-semibold text-gray-700" data-col="Doanh thu">${escapeHtml(revenue)}</td>
            <td class="px-1 py-1 text-right font-semibold text-gray-700" data-col="Tồn cuối">${endingInv}</td>
          </tr>
        `;
      })
      .join("");
  }

  function syncProductsTabs() {
    elements.productsTabs.forEach((button) => {
      button.classList.toggle("is-active", button.dataset.tab === state.productsTab);
    });
  }

  function syncDateInputsFromState() {
    if (elements.startDate) {
      if (window.posSetDateInputValue) {
        window.posSetDateInputValue(elements.startDate, state.startDate);
      } else {
        elements.startDate.value = state.startDate;
      }
    }
    if (elements.endDate) {
      if (window.posSetDateInputValue) {
        window.posSetDateInputValue(elements.endDate, state.endDate);
      } else {
        elements.endDate.value = state.endDate;
      }
    }
    if (window.posRefreshTodayButtons) {
      window.posRefreshTodayButtons();
    }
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
      const groups = Array.isArray(item?.strategic_groups) ? item.strategic_groups : [];
      if (state.selectedStrategicGroups.length) {
        const matched = groups.some((groupName) =>
          state.selectedStrategicGroups.indexOf(groupName) !== -1,
        );
        if (!matched) {
          return false;
        }
      }

      const checks = {
        index: normalizeSearchText(String(idx + 1)),
        name: normalizeSearchText(item?.product_name || ""),
        sku: normalizeSearchText(item?.product_sku || ""),
        beginning: normalizeSearchText(formatNumber(item?.beginning_inventory || 0)),
        sold: normalizeSearchText(formatNumber(item?.qty_sold || 0)),
        revenue: normalizeSearchText(formatCurrency(item?.revenue || 0)),
        ending: normalizeSearchText(formatNumber(item?.ending_inventory || 0)),
      };

      /*
       * Tìm nhanh dò tên HOẶC mã. Cố ý là "hoặc": nhét cùng một từ khoá vào
       * hai ô lọc cột thì thành "và" — gõ tên sản phẩm là mã không khớp, mất
       * sạch kết quả.
       */
      if (state.quickSearch) {
        const hit = checks.name.includes(state.quickSearch)
          || checks.sku.includes(state.quickSearch);
        if (!hit) {
          return false;
        }
      }

      return Object.keys(state.productFilters).every((key) => {
        const keyword = state.productFilters[key];
        if (!keyword) {
          return true;
        }
        return String(checks[key] || "").includes(keyword);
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
    if (amount === 0) return "0d";
    if (amount >= 1000000) {
      return `${(amount / 1000000).toFixed(amount >= 10000000 ? 0 : 1)}tr`;
    }
    if (amount >= 1000) {
      return `${Math.round(amount / 1000)}k`;
    }
    return `${Math.round(amount)}d`;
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

  function normalizeSearchText(value) {
    return String(value || "").trim().toLowerCase();
  }

  function toFiniteNumber(value, fallback) {
    const parsed = Number(value);
    return Number.isFinite(parsed) ? parsed : fallback;
  }

  function storeProductsForExport(soldItems, giftItems) {
    const sold = Array.isArray(soldItems) ? soldItems : [];
    const gift = Array.isArray(giftItems) ? giftItems : [];
    dashboardProductsData = {
      all: mergeProductCollections(sold, gift),
      sold,
      gift,
    };
  }

  function normalizeProductsTab(value) {
    return value === "gift" || value === "sold" || value === "all" ? value : "all";
  }

  function mergeProductCollections(soldItems, giftItems) {
    const merged = new Map();

    const appendItem = (item) => {
      const key = String(
        item?.product_id ||
          item?.wp_product_id ||
          item?.product_sku ||
          item?.barcode_main ||
          item?.product_name ||
          "",
      );

      if (!merged.has(key)) {
        merged.set(key, {
          ...item,
          qty_sold: Number(item?.qty_sold || 0),
          revenue: Number(item?.revenue || 0),
          beginning_inventory: Number(item?.beginning_inventory || 0),
          ending_inventory: Number(item?.ending_inventory || 0),
        });
        return;
      }

      const current = merged.get(key);
      current.qty_sold += Number(item?.qty_sold || 0);
      current.revenue += Number(item?.revenue || 0);
      current.ending_inventory = Math.max(
        Number(current.ending_inventory || 0),
        Number(item?.ending_inventory || 0),
      );
      current.beginning_inventory = current.ending_inventory + current.qty_sold;

      if (!current.is_strategic_group && item?.is_strategic_group) {
        current.is_strategic_group = true;
        current.strategic_group_id = item?.strategic_group_id || 0;
        current.strategic_group_code = item?.strategic_group_code || "";
        current.strategic_group_name = item?.strategic_group_name || "";
        current.strategic_group_path = item?.strategic_group_path || "";
        current.strategic_group_label = item?.strategic_group_label || "";
        current.strategic_sort_order = item?.strategic_sort_order;
        current.strategic_groups = Array.isArray(item?.strategic_groups)
          ? item.strategic_groups.slice()
          : [];
        current.primary_strategic_group = item?.primary_strategic_group || "";
      }
    };

    soldItems.forEach(appendItem);
    giftItems.forEach(appendItem);

    return Array.from(merged.values())
      .map((item) => ({
        ...item,
        ending_inventory: Number(item?.ending_inventory || 0),
        beginning_inventory: Number(item?.ending_inventory || 0) + Number(item?.qty_sold || 0),
      }))
      .sort(compareProductsForDisplay);
  }

  function compareProductsForDisplay(left, right) {
    const leftStrategic = left?.is_strategic_group ? 0 : 1;
    const rightStrategic = right?.is_strategic_group ? 0 : 1;
    if (leftStrategic !== rightStrategic) {
      return leftStrategic - rightStrategic;
    }

    const leftOrder = toFiniteNumber(left?.strategic_sort_order, Number.MAX_SAFE_INTEGER);
    const rightOrder = toFiniteNumber(right?.strategic_sort_order, Number.MAX_SAFE_INTEGER);
    if (leftOrder !== rightOrder) {
      return leftOrder - rightOrder;
    }

    const leftQty = Math.abs(Number(left?.qty_sold || 0));
    const rightQty = Math.abs(Number(right?.qty_sold || 0));
    if (leftQty !== rightQty) {
      return rightQty - leftQty;
    }

    return String(left?.product_name || "").localeCompare(String(right?.product_name || ""), "vi");
  }
})();
