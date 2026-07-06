window.addEventListener("DOMContentLoaded", function () {
  const app = document.getElementById("tgs-pos-stock-app");
  if (!app) return;

  const mode = app.dataset.mode === "stock_out" ? "stock_out" : "stock_in";
  const ajaxUrl = app.dataset.ajaxUrl || "";
  const nonce = app.dataset.nonce || "";
  const state = {
    items: [],
    rowSeed: 0,
    searchResults: [],
    excelRows: [],
    excelMissingRows: [],
    lotModalRowId: null,
    lotModalLots: [],
    purchaseResults: [],
  };

  const el = {
    alert: document.getElementById("tgsStockAlert"),
    ticketCode: document.getElementById("tgsStockTicketCode"),
    ticketDate: document.getElementById("tgsStockTicketDate"),
    ticketNote: document.getElementById("tgsStockTicketNote"),
    codeSource: document.getElementById("tgsStockCodeSource"),
    warehouseZone: document.getElementById("tgsStockWarehouseZone"),
    supplierId: document.getElementById("tgsStockSupplierId"),
    purchaseRefId: document.getElementById("tgsStockPurchaseRefId"),
    purchaseRefCode: document.getElementById("tgsStockPurchaseRefCode"),
    searchInput: document.getElementById("tgsStockProductSearch"),
    searchResults: document.getElementById("tgsStockSearchResults"),
    rows: document.getElementById("tgsStockItems"),
    rowCount: document.getElementById("tgsStockRowCount"),
    submitBtn: document.getElementById("tgsStockSubmitBtn"),
    addBlankRowBtn: document.getElementById("tgsStockAddBlankRowBtn"),
    exportTemplateBtn: document.getElementById("tgsStockExportTemplateBtn"),
    importExcelBtn: document.getElementById("tgsStockImportExcelBtn"),
    excelModal: document.getElementById("tgsStockExcelModal"),
    excelClose: document.getElementById("tgsStockExcelClose"),
    excelFile: document.getElementById("tgsStockExcelFile"),
    excelSummary: document.getElementById("tgsStockExcelSummary"),
    excelMissing: document.getElementById("tgsStockExcelMissing"),
    excelApplyBtn: document.getElementById("tgsStockExcelApplyBtn"),
    excelCreateMissingBtn: document.getElementById("tgsStockExcelCreateMissingBtn"),
    lotModal: document.getElementById("tgsStockLotModal"),
    lotMeta: document.getElementById("tgsStockLotModalMeta"),
    lotSearch: document.getElementById("tgsStockLotSearch"),
    lotCodeFilter: document.getElementById("tgsStockLotCodeFilter"),
    lotExpFilter: document.getElementById("tgsStockLotExpFilter"),
    lotList: document.getElementById("tgsStockLotList"),
    lotSummary: document.getElementById("tgsStockLotSelectionSummary"),
    lotClose: document.getElementById("tgsStockLotModalClose"),
    lotApplyBtn: document.getElementById("tgsStockLotApplyBtn"),
    pickPurchaseBtn: document.getElementById("tgsStockPickPurchaseBtn"),
    purchaseModal: document.getElementById("tgsStockPurchaseModal"),
    purchaseClose: document.getElementById("tgsStockPurchaseClose"),
    purchaseSearch: document.getElementById("tgsStockPurchaseSearch"),
    purchaseSearchBtn: document.getElementById("tgsStockPurchaseSearchBtn"),
    purchaseList: document.getElementById("tgsStockPurchaseList"),
  };

  function esc(str) {
    return String(str || "").replace(/[&<>"']/g, function (ch) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[ch];
    });
  }

  function debounce(fn, wait) {
    let timer = null;
    return function () {
      const args = arguments;
      clearTimeout(timer);
      timer = setTimeout(function () { fn.apply(null, args); }, wait);
    };
  }

  function showAlert(message, type) {
    if (!el.alert) return;
    el.alert.className = "mb-4 px-4 py-3 rounded-lg text-sm border";
    el.alert.classList.add(type === "error" ? "bg-red-50" : "bg-emerald-50");
    el.alert.classList.add(type === "error" ? "text-red-700" : "text-emerald-700");
    el.alert.classList.add(type === "error" ? "border-red-200" : "border-emerald-200");
    el.alert.textContent = message || "";
  }

  function request(action, payload) {
    const form = new FormData();
    form.append("action", action);
    form.append("nonce", nonce);
    Object.keys(payload || {}).forEach(function (key) {
      form.append(key, payload[key]);
    });
    return fetch(ajaxUrl, {
      method: "POST",
      body: form,
      credentials: "same-origin",
    }).then(function (res) {
      return res.json();
    });
  }

  function createRow(product) {
    state.rowSeed += 1;
    return {
      rowId: state.rowSeed,
      product_id: Number(product.id || product.product_id || 0),
      sku: String(product.sku || ""),
      name: String(product.name || ""),
      unit_name: String(product.unit || product.unit_name || ""),
      quantity: Number(product.quantity || 1),
      price: Number(product.price || 0),
      warehouse_zone: String(product.warehouse_zone || ""),
      lot_code: String(product.lot_code || ""),
      exp_date: String(product.exp_date || ""),
      note: String(product.note || ""),
      is_tracking: Number(product.is_tracking || 0),
      selected_lots: Array.isArray(product.selected_lots) ? product.selected_lots.slice() : [],
    };
  }

  function bindDatePickers(root) {
    if (!window.flatpickr || !root) return;
    const viLocale = (window.flatpickr.l10ns && (window.flatpickr.l10ns.vn || window.flatpickr.l10ns.vi)) || "vn";
    root.querySelectorAll('input[data-date-locale="vi"]').forEach(function (input) {
      if (input.dataset.fpBound === "1") return;
      window.flatpickr(input, {
        locale: viLocale,
        dateFormat: "Y-m-d",
        altInput: true,
        altFormat: "d/m/Y",
        allowInput: false,
        disableMobile: true,
      });
      input.dataset.fpBound = "1";
    });
  }

  function renderRows() {
    if (!el.rows) return;
    if (!state.items.length) {
      el.rows.innerHTML = '<tr><td colspan="' + (mode === "stock_out" ? "12" : "11") + '" class="text-center text-gray-400 py-6">Chưa có sản phẩm. Hãy tìm sản phẩm ở ô phía trên hoặc import từ Excel.</td></tr>';
      if (el.rowCount) el.rowCount.textContent = "0";
      return;
    }

    el.rows.innerHTML = state.items.map(function (item, index) {
      const lotHtml = item.selected_lots.length
        ? item.selected_lots.map(function (lot) {
            return [lot.lot_code || "", lot.barcode || "", lot.exp_date || ""].filter(Boolean).join(" · ");
          }).join("<br>")
        : '<span class="text-gray-400">Chưa chọn</span>';

      return (
        '<tr class="border-b last:border-b-0" data-row-id="' + item.rowId + '">' +
          '<td class="py-2 pr-2 text-gray-500">' + (index + 1) + '</td>' +
          '<td class="py-2 pr-2"><input class="stock-field w-full border border-gray-200 rounded-lg px-2 py-1.5 bg-gray-50 text-gray-700" data-field="sku" value="' + esc(item.sku) + '" readonly></td>' +
          '<td class="py-2 pr-2"><input class="stock-field w-full border border-gray-200 rounded-lg px-2 py-1.5 bg-gray-50 text-gray-700" data-field="name" value="' + esc(item.name) + '" readonly></td>' +
          '<td class="py-2 pr-2"><input class="stock-field w-full border border-gray-200 rounded-lg px-2 py-1.5" data-field="unit_name" value="' + esc(item.unit_name) + '"></td>' +
          '<td class="py-2 pr-2"><input type="number" min="0" step="1" class="stock-field w-full border border-gray-200 rounded-lg px-2 py-1.5 text-right" data-field="quantity" value="' + esc(item.quantity) + '"></td>' +
          '<td class="py-2 pr-2"><input type="number" min="0" step="1" class="stock-field w-full border border-gray-200 rounded-lg px-2 py-1.5 text-right" data-field="price" value="' + esc(item.price) + '"></td>' +
          '<td class="py-2 pr-2"><input class="stock-field w-full border border-gray-200 rounded-lg px-2 py-1.5" data-field="warehouse_zone" value="' + esc(item.warehouse_zone) + '"></td>' +
          '<td class="py-2 pr-2"><input class="stock-field w-full border border-gray-200 rounded-lg px-2 py-1.5" data-field="lot_code" value="' + esc(item.lot_code) + '"></td>' +
          '<td class="py-2 pr-2"><input class="stock-field w-full border border-gray-200 rounded-lg px-2 py-1.5" data-field="exp_date" data-date-locale="vi" value="' + esc(item.exp_date) + '"></td>' +
          (mode === "stock_out"
            ? '<td class="py-2 pr-2"><div class="rounded-lg border border-gray-200 px-2 py-2 text-xs leading-5 bg-gray-50">' + lotHtml + '</div><div class="mt-2 flex gap-2"><button type="button" class="stock-lot-btn text-xs px-2 py-1 rounded border border-gray-300 bg-white hover:bg-gray-50" data-row-id="' + item.rowId + '">Chọn lot</button><button type="button" class="stock-clear-lot-btn text-xs px-2 py-1 rounded border border-gray-300 bg-white hover:bg-gray-50" data-row-id="' + item.rowId + '">Xóa lot</button></div></td>'
            : "") +
          '<td class="py-2 pr-2"><input class="stock-field w-full border border-gray-200 rounded-lg px-2 py-1.5" data-field="note" value="' + esc(item.note) + '"></td>' +
          '<td class="py-2 text-center"><button type="button" class="stock-delete-btn text-red-500 hover:text-red-700" data-row-id="' + item.rowId + '">Xóa</button></td>' +
        '</tr>'
      );
    }).join("");

    if (el.rowCount) el.rowCount.textContent = String(state.items.length);
    bindDatePickers(el.rows);
    bindRowEvents();
  }

  function bindRowEvents() {
    document.querySelectorAll(".stock-field").forEach(function (input) {
      input.addEventListener("change", function () {
        const row = state.items.find(function (item) {
          return item.rowId === Number(input.closest("tr").dataset.rowId || 0);
        });
        if (!row) return;
        const field = input.dataset.field;
        row[field] = field === "quantity" || field === "price" ? Number(input.value || 0) : String(input.value || "");
        if (field === "quantity" && mode === "stock_out" && row.selected_lots.length > row.quantity) {
          row.selected_lots = row.selected_lots.slice(0, row.quantity);
          renderRows();
        }
      });
    });

    document.querySelectorAll(".stock-delete-btn").forEach(function (btn) {
      btn.addEventListener("click", function () {
        const rowId = Number(btn.dataset.rowId || 0);
        state.items = state.items.filter(function (item) { return item.rowId !== rowId; });
        renderRows();
      });
    });

    document.querySelectorAll(".stock-lot-btn").forEach(function (btn) {
      btn.addEventListener("click", function () {
        openLotModal(Number(btn.dataset.rowId || 0));
      });
    });

    document.querySelectorAll(".stock-clear-lot-btn").forEach(function (btn) {
      btn.addEventListener("click", function () {
        const row = state.items.find(function (item) { return item.rowId === Number(btn.dataset.rowId || 0); });
        if (!row) return;
        row.selected_lots = [];
        renderRows();
      });
    });
  }

  function renderSearchResults(products) {
    if (!el.searchResults) return;
    if (!products.length) {
      el.searchResults.innerHTML = '<div class="px-3 py-2 text-sm text-gray-500">Không tìm thấy sản phẩm.</div>';
      el.searchResults.classList.remove("hidden");
      return;
    }
    el.searchResults.innerHTML = products.map(function (product) {
      return '<button type="button" class="stock-search-item w-full text-left px-3 py-2 hover:bg-gray-50 border-b border-gray-100 last:border-b-0" data-id="' + esc(product.id) + '">' +
        '<div class="text-sm font-medium text-gray-900">' + esc(product.name) + '</div>' +
        '<div class="text-xs text-gray-500">' + esc(product.sku) + ' · ' + esc(product.unit) + '</div>' +
      '</button>';
    }).join("");
    el.searchResults.classList.remove("hidden");
    document.querySelectorAll(".stock-search-item").forEach(function (btn) {
      btn.addEventListener("click", function () {
        const product = products.find(function (item) { return Number(item.id || 0) === Number(btn.dataset.id || 0); });
        if (!product) return;
        state.items.push(createRow(product));
        renderRows();
        el.searchResults.classList.add("hidden");
        if (el.searchInput) el.searchInput.value = "";
      });
    });
  }

  function searchProducts() {
    const keyword = String(el.searchInput && el.searchInput.value || "").trim();
    if (!keyword) {
      if (el.searchResults) el.searchResults.classList.add("hidden");
      return;
    }
    request("tgs_pos_search_products", { query: keyword }).then(function (json) {
      if (!json.success) {
        renderSearchResults([]);
        return;
      }
      renderSearchResults(Array.isArray(json.data && json.data.products) ? json.data.products : []);
    });
  }

  function loadContext() {
    request("tgs_pos_stock_get_context", { mode: mode }).then(function (json) {
      if (!json.success) return;
      if (el.ticketCode) el.ticketCode.value = json.data.ticket_code || "";
      if (el.ticketDate) el.ticketDate.value = json.data.today || "";
      bindDatePickers(document.body);
    });
  }

  function collectItems() {
    return state.items.filter(function (item) {
      return item.product_id > 0 && Number(item.quantity || 0) > 0;
    }).map(function (item) {
      return {
        product_id: item.product_id,
        sku: item.sku,
        quantity: item.quantity,
        price: item.price,
        unit_name: item.unit_name,
        warehouse_zone: item.warehouse_zone,
        lot_code: item.lot_code,
        exp_date: item.exp_date,
        note: item.note,
        selected_lots: item.selected_lots,
      };
    });
  }

  function saveTicket() {
    const items = collectItems();
    if (!items.length) {
      showAlert("Phiếu phải có ít nhất 1 dòng sản phẩm hợp lệ.", "error");
      return;
    }
    request("tgs_pos_stock_save_ticket", {
      mode: mode,
      ticket_code: el.ticketCode ? el.ticketCode.value : "",
      ticket_date: el.ticketDate ? el.ticketDate.value : "",
      ticket_note: el.ticketNote ? el.ticketNote.value : "",
      code_source: el.codeSource ? el.codeSource.value : "",
      warehouse_zone: el.warehouseZone ? el.warehouseZone.value : "",
      supplier_id: el.supplierId ? el.supplierId.value : "",
      purchase_ref_id: el.purchaseRefId ? el.purchaseRefId.value : "",
      purchase_ref_code: el.purchaseRefCode ? el.purchaseRefCode.value : "",
      items: JSON.stringify(items),
    }).then(function (json) {
      if (!json.success) {
        showAlert((json.data && json.data.message) || "Không thể lưu phiếu.", "error");
        return;
      }
      showAlert((json.data && json.data.message) || "Đã lưu phiếu.", "success");
      state.items = [];
      renderRows();
      if (el.ticketNote) el.ticketNote.value = "";
      if (el.codeSource) el.codeSource.value = "";
      if (el.purchaseRefId) el.purchaseRefId.value = "";
      if (el.purchaseRefCode) el.purchaseRefCode.value = "";
      loadContext();
    });
  }

  function parseExcelDate(value) {
    if (!value) return "";
    if (typeof value === "number" && window.XLSX && XLSX.SSF) {
      const date = XLSX.SSF.parse_date_code(value);
      if (date) {
        return [date.y, String(date.m).padStart(2, "0"), String(date.d).padStart(2, "0")].join("-");
      }
    }
    const str = String(value).trim();
    const match = str.match(/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/);
    if (match) return [match[3], String(match[2]).padStart(2, "0"), String(match[1]).padStart(2, "0")].join("-");
    return str;
  }

  function openExcelModal() {
    state.excelRows = [];
    state.excelMissingRows = [];
    if (el.excelSummary) {
      el.excelSummary.classList.add("hidden");
      el.excelSummary.textContent = "";
    }
    if (el.excelMissing) {
      el.excelMissing.classList.add("hidden");
      el.excelMissing.textContent = "";
    }
    if (el.excelCreateMissingBtn) el.excelCreateMissingBtn.classList.add("hidden");
    if (el.excelModal) el.excelModal.classList.remove("hidden");
  }

  function closeExcelModal() {
    if (el.excelModal) el.excelModal.classList.add("hidden");
    if (el.excelFile) el.excelFile.value = "";
  }

  function handleExcelFile() {
    const file = el.excelFile && el.excelFile.files && el.excelFile.files[0];
    if (!file || !window.XLSX) return;
    const reader = new FileReader();
    reader.onload = function (event) {
      const workbook = XLSX.read(new Uint8Array(event.target.result), { type: "array" });
      const sheet = workbook.Sheets[workbook.SheetNames[0]];
      const rows = XLSX.utils.sheet_to_json(sheet, { header: 1 });
      let startIndex = 0;
      for (let i = 0; i < Math.min(rows.length, 10); i += 1) {
        const firstCell = String((rows[i] && rows[i][0]) || "").trim().toLowerCase();
        if (["sku", "mã hàng", "ma hang"].indexOf(firstCell) !== -1) {
          startIndex = i + 1;
          break;
        }
      }

      state.excelRows = rows.slice(startIndex).map(function (row) {
        return {
          sku: String(row[0] || "").trim(),
          name: String(row[1] || "").trim(),
          warehouse_zone: String(row[2] || "").trim(),
          quantity: Number(row[3] || 0),
          unit: String(row[4] || "").trim(),
          lot_code: String(row[5] || "").trim(),
          exp_date: parseExcelDate(row[6]),
          note: String(row[7] || "").trim(),
        };
      }).filter(function (row) {
        return row.sku !== "";
      });

      if (el.excelSummary) {
        el.excelSummary.classList.remove("hidden");
        el.excelSummary.textContent = "Đã đọc " + state.excelRows.length + " dòng từ file Excel.";
      }

      request("tgs_pos_stock_check_skus", {
        skus: JSON.stringify(state.excelRows.map(function (row) { return row.sku; })),
      }).then(function (json) {
        if (!json.success) return;
        const products = json.data && json.data.products ? json.data.products : {};
        state.excelRows = state.excelRows.map(function (row) {
          row.product = products[row.sku] || null;
          return row;
        });
        state.excelMissingRows = state.excelRows.filter(function (row) { return !row.product; });
        if (state.excelMissingRows.length) {
          el.excelMissing.classList.remove("hidden");
          el.excelMissing.textContent = "SKU chưa có trong hệ thống: " + state.excelMissingRows.map(function (row) { return row.sku; }).join(", ");
          el.excelCreateMissingBtn.classList.remove("hidden");
        }
      });
    };
    reader.readAsArrayBuffer(file);
  }

  function createMissingProducts() {
    if (!state.excelMissingRows.length) return;
    request("tgs_pos_stock_create_missing_products", {
      rows: JSON.stringify(state.excelMissingRows),
    }).then(function (json) {
      if (!json.success) {
        showAlert((json.data && json.data.message) || "Không thể tạo nhanh SKU thiếu.", "error");
        return;
      }
      const created = json.data && json.data.products ? json.data.products : {};
      state.excelRows = state.excelRows.map(function (row) {
        if (!row.product && created[row.sku]) row.product = created[row.sku];
        return row;
      });
      state.excelMissingRows = state.excelRows.filter(function (row) { return !row.product; });
      if (!state.excelMissingRows.length) {
        el.excelMissing.classList.add("hidden");
        el.excelCreateMissingBtn.classList.add("hidden");
        showAlert("Đã tạo xong SKU thiếu, có thể đổ vào phiếu.", "success");
      }
    });
  }

  function applyExcelRows() {
    if (!state.excelRows.length) {
      showAlert("Chưa có dữ liệu Excel.", "error");
      return;
    }
    if (state.excelMissingRows.length) {
      showAlert("Còn SKU thiếu, hãy tạo nhanh trước khi đổ vào phiếu.", "error");
      return;
    }
    state.excelRows.forEach(function (row) {
      if (!row.product) return;
      state.items.push(createRow({
        id: row.product.id,
        sku: row.product.sku,
        name: row.product.name,
        unit: row.unit || row.product.unit,
        quantity: row.quantity,
        lot_code: row.lot_code,
        exp_date: row.exp_date,
        note: row.note,
        warehouse_zone: row.warehouse_zone,
        is_tracking: row.product.is_tracking,
      }));
    });
    renderRows();
    closeExcelModal();
    showAlert("Đã đổ dữ liệu Excel vào phiếu.", "success");
  }

  function downloadTemplate() {
    request("tgs_pos_stock_export_template", {}).then(function (json) {
      if (!json.success || !window.XLSX) return;
      const headers = json.data && json.data.headers ? json.data.headers : [];
      const sample = json.data && json.data.sample ? json.data.sample : [];
      const sheet = XLSX.utils.aoa_to_sheet([headers].concat(sample));
      const wb = XLSX.utils.book_new();
      XLSX.utils.book_append_sheet(wb, sheet, "Template");
      XLSX.writeFile(wb, mode === "stock_out" ? "pos-xuat-kho-template.xlsx" : "pos-nhap-kho-template.xlsx");
    });
  }

  function openLotModal(rowId) {
    const row = state.items.find(function (item) { return item.rowId === rowId; });
    if (!row || !el.lotModal) return;
    state.lotModalRowId = rowId;
    el.lotModal.classList.remove("hidden");
    if (el.lotMeta) el.lotMeta.textContent = row.sku + " · " + row.name + " · cần " + row.quantity + " lot";
    loadLots(row);
  }

  function closeLotModal() {
    if (el.lotModal) el.lotModal.classList.add("hidden");
  }

  function loadLots(row) {
    request("tgs_pos_get_product_lots", {
      product_id: row.product_id,
      quantity: row.quantity,
      lot_code: el.lotCodeFilter ? el.lotCodeFilter.value : "",
      exp_date: el.lotExpFilter ? el.lotExpFilter.value : "",
      search: el.lotSearch ? el.lotSearch.value : "",
    }).then(function (json) {
      if (!json.success) return;
      state.lotModalLots = Array.isArray(json.data && json.data.lots) ? json.data.lots : [];
      renderLotModal();
    });
  }

  function renderLotModal() {
    const row = state.items.find(function (item) { return item.rowId === state.lotModalRowId; });
    if (!row || !el.lotList) return;
    const selected = new Set(row.selected_lots.map(function (lot) { return Number(lot.lot_id || 0); }));
    if (!state.lotModalLots.length) {
      el.lotList.innerHTML = '<div class="px-4 py-6 text-sm text-gray-500">Không có lot khả dụng.</div>';
      return;
    }
    el.lotList.innerHTML = state.lotModalLots.map(function (lot) {
      return '<label class="flex items-start gap-3 px-4 py-3 border-b border-gray-100 last:border-b-0 cursor-pointer hover:bg-gray-50">' +
        '<input type="checkbox" class="stock-lot-check mt-1" data-id="' + esc(lot.lot_id) + '" ' + (selected.has(Number(lot.lot_id || 0)) ? "checked" : "") + '>' +
        '<div class="text-sm leading-5"><div class="font-medium text-gray-900">' + esc(lot.lot_code || "Không có mã lô") + '</div><div class="text-xs text-gray-500">' + esc(lot.barcode || "") + '</div><div class="text-xs text-gray-500">HSD: ' + esc(lot.exp_date || "—") + '</div></div>' +
      '</label>';
    }).join("");
    document.querySelectorAll(".stock-lot-check").forEach(function (checkbox) {
      checkbox.addEventListener("change", function () {
        const count = document.querySelectorAll(".stock-lot-check:checked").length;
        if (count > Number(row.quantity || 0)) {
          checkbox.checked = false;
        }
        if (el.lotSummary) {
          el.lotSummary.textContent = "Đã chọn " + document.querySelectorAll(".stock-lot-check:checked").length + " / " + Number(row.quantity || 0) + " lot.";
        }
      });
    });
  }

  function applyLots() {
    const row = state.items.find(function (item) { return item.rowId === state.lotModalRowId; });
    if (!row) return;
    const ids = Array.prototype.slice.call(document.querySelectorAll(".stock-lot-check:checked")).map(function (checkbox) {
      return Number(checkbox.dataset.id || 0);
    });
    row.selected_lots = state.lotModalLots.filter(function (lot) {
      return ids.indexOf(Number(lot.lot_id || 0)) !== -1;
    }).map(function (lot) {
      return {
        lot_id: Number(lot.lot_id || 0),
        barcode: lot.barcode || "",
        lot_code: lot.lot_code || "",
        exp_date: lot.exp_date || "",
      };
    });
    closeLotModal();
    renderRows();
  }

  function openPurchaseModal() {
    if (el.purchaseModal) el.purchaseModal.classList.remove("hidden");
  }

  function closePurchaseModal() {
    if (el.purchaseModal) el.purchaseModal.classList.add("hidden");
  }

  function searchPurchases() {
    if (!el.purchaseSearch) return;
    request("tgs_pos_stock_purchase_search", {
      search: el.purchaseSearch.value || "",
      limit: 20,
    }).then(function (json) {
      if (!json.success) return;
      state.purchaseResults = Array.isArray(json.data && json.data.items) ? json.data.items : [];
      renderPurchases();
    });
  }

  function renderPurchases() {
    if (!el.purchaseList) return;
    if (!state.purchaseResults.length) {
      el.purchaseList.innerHTML = '<div class="px-4 py-6 text-sm text-gray-500">Không có phiếu mua phù hợp.</div>';
      return;
    }
    el.purchaseList.innerHTML = state.purchaseResults.map(function (purchase) {
      return '<button type="button" class="purchase-pick-btn block w-full text-left px-4 py-3 border-b border-gray-100 hover:bg-gray-50" data-id="' + esc(purchase.id) + '">' +
        '<div class="font-medium text-sm text-gray-900">' + esc(purchase.code) + '</div>' +
        '<div class="text-xs text-gray-500 mt-1">' + esc(purchase.ticket_date || "") + ' · ' + esc(purchase.supplier_name || "") + '</div>' +
      '</button>';
    }).join("");
    document.querySelectorAll(".purchase-pick-btn").forEach(function (btn) {
      btn.addEventListener("click", function () {
        loadPurchaseDetail(Number(btn.dataset.id || 0));
      });
    });
  }

  function loadPurchaseDetail(purchaseId) {
    request("tgs_pos_stock_purchase_detail", {
      purchase_id: purchaseId,
    }).then(function (json) {
      if (!json.success) return;
      const purchase = json.data && json.data.purchase ? json.data.purchase : null;
      const items = Array.isArray(json.data && json.data.items) ? json.data.items : [];
      if (purchase && el.purchaseRefId) el.purchaseRefId.value = String(purchase.id || "");
      if (purchase && el.purchaseRefCode) el.purchaseRefCode.value = purchase.code || "";
      if (purchase && el.supplierId && purchase.supplier_id) el.supplierId.value = String(purchase.supplier_id || "");
      items.forEach(function (item) {
        state.items.push(createRow({
          id: item.product_id,
          sku: item.sku,
          name: item.name,
          unit: item.unit,
          quantity: item.quantity,
          price: item.price,
          lot_code: item.lot_code,
          exp_date: item.exp_date,
          note: item.note,
          is_tracking: item.is_tracking,
        }));
      });
      renderRows();
      closePurchaseModal();
      showAlert("Đã đổ dữ liệu từ phiếu mua sang màn nhập kho.", "success");
    });
  }

  if (el.searchInput) {
    el.searchInput.addEventListener("input", debounce(searchProducts, 250));
    document.addEventListener("click", function (event) {
      if (!el.searchResults || !el.searchInput) return;
      if (!el.searchResults.contains(event.target) && event.target !== el.searchInput) {
        el.searchResults.classList.add("hidden");
      }
    });
  }

  if (el.submitBtn) el.submitBtn.addEventListener("click", saveTicket);
  if (el.addBlankRowBtn) {
    el.addBlankRowBtn.addEventListener("click", function () {
      state.items.push(createRow({}));
      renderRows();
    });
  }
  if (el.importExcelBtn) el.importExcelBtn.addEventListener("click", openExcelModal);
  if (el.exportTemplateBtn) el.exportTemplateBtn.addEventListener("click", downloadTemplate);
  if (el.excelClose) el.excelClose.addEventListener("click", closeExcelModal);
  if (el.excelFile) el.excelFile.addEventListener("change", handleExcelFile);
  if (el.excelCreateMissingBtn) el.excelCreateMissingBtn.addEventListener("click", createMissingProducts);
  if (el.excelApplyBtn) el.excelApplyBtn.addEventListener("click", applyExcelRows);
  if (el.lotClose) el.lotClose.addEventListener("click", closeLotModal);
  if (el.lotApplyBtn) el.lotApplyBtn.addEventListener("click", applyLots);
  if (el.lotSearch) el.lotSearch.addEventListener("input", debounce(function () {
    const row = state.items.find(function (item) { return item.rowId === state.lotModalRowId; });
    if (row) loadLots(row);
  }, 250));
  if (el.lotCodeFilter) el.lotCodeFilter.addEventListener("input", debounce(function () {
    const row = state.items.find(function (item) { return item.rowId === state.lotModalRowId; });
    if (row) loadLots(row);
  }, 250));
  if (el.lotExpFilter) el.lotExpFilter.addEventListener("change", function () {
    const row = state.items.find(function (item) { return item.rowId === state.lotModalRowId; });
    if (row) loadLots(row);
  });
  if (el.pickPurchaseBtn) el.pickPurchaseBtn.addEventListener("click", openPurchaseModal);
  if (el.purchaseClose) el.purchaseClose.addEventListener("click", closePurchaseModal);
  if (el.purchaseSearchBtn) el.purchaseSearchBtn.addEventListener("click", searchPurchases);
  if (el.purchaseSearch) el.purchaseSearch.addEventListener("input", debounce(searchPurchases, 250));

  renderRows();
  loadContext();
});
