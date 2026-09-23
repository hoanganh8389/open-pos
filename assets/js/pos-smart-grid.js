(function () {
  "use strict";

  var collator = new Intl.Collator("vi", { numeric: true, sensitivity: "base" });
  var gridSequence = 0;
  var MIN_COL_WIDTH = 48;
  var MAX_COL_WIDTH = 1200;
  var statusOrder = {
    "nháp": 10,
    "chờ duyệt": 20,
    "đang chuyển": 30,
    "đã duyệt": 40,
    "hoàn thành": 50,
    "đã nhận": 50,
    "từ chối": 80,
    "đã hủy": 90,
    "hủy": 90
  };

  function normalize(value) {
    return String(value == null ? "" : value)
      .normalize("NFD")
      .replace(/[\u0300-\u036f]/g, "")
      .replace(/đ/g, "d")
      .replace(/Đ/g, "D")
      .toLowerCase()
      .replace(/\s+/g, " ")
      .trim();
  }

  function cellText(cell) {
    if (!cell) return "";
    var control = cell.querySelector("input:not([type='hidden']), select, textarea");
    if (control) return String(control.value || "").trim();
    return String(cell.textContent || "").replace(/\s+/g, " ").trim();
  }

  function numberValue(value) {
    var text = String(value == null ? "" : value)
      .replace(/\u00a0/g, "")
      .replace(/[^\d,.-]/g, "")
      .trim();
    if (!text || text === "-") return null;
    if (text.indexOf(".") !== -1 && text.indexOf(",") !== -1) {
      text = text.replace(/\./g, "").replace(",", ".");
    } else if (/^-?\d{1,3}(\.\d{3})+$/.test(text)) {
      text = text.replace(/\./g, "");
    } else if (text.indexOf(",") !== -1) {
      text = text.replace(",", ".");
    }
    var parsed = Number(text);
    return Number.isFinite(parsed) ? parsed : null;
  }

  function dateValue(value) {
    var text = String(value || "").trim();
    var match = text.match(/^(\d{1,2})[\/-](\d{1,2})[\/-](\d{4})(?:\s+(\d{1,2}):(\d{2})(?::(\d{2}))?)?/);
    if (match) {
      return new Date(+match[3], +match[2] - 1, +match[1], +(match[4] || 0), +(match[5] || 0), +(match[6] || 0)).getTime();
    }
    var iso = Date.parse(text.replace(" ", "T"));
    return Number.isNaN(iso) ? 0 : iso;
  }

  function inferType(header) {
    var configured = String(header.dataset.type || header.dataset.gridType || "").trim();
    if (configured) return configured;
    var label = normalize(header.dataset.label || header.textContent || "");
    if (/^(stt|#)$/.test(label)) return "number";
    /*
     * Cột tên đúng "Thanh toán" là HÌNH THỨC thanh toán (Tiền mặt, Chuyển
     * khoản…), không phải số tiền. Xếp nhầm nó vào cột tiền thì bộ lọc chạy
     * theo kiểu số, gõ/chọn chữ vào là không dòng nào khớp — bảng trống trơn.
     * Cột tiền thật luôn có chữ đi kèm: "Tổng thanh toán", "Đã thanh toán".
     */
    if (/^thanh toan$/.test(label)) return "text";
    if (/trang thai|duyet|nhan hang/.test(label)) return "status";
    if (/ngay|thoi gian|han dung|hsd/.test(label)) return "date";
    if (/tien|gia|doanh thu|thanh toan|cong no|chi phi|chiet khau|thue/.test(label)) return "money";
    if (/(^|\s)(sl|so luong|so dong|so mon|ton|max|min|can nhap)(\s|$)/.test(label)) return "number";
    return "text";
  }

  function isActionHeader(header) {
    var label = normalize(header.dataset.label || header.textContent || "");
    return header.dataset.sortable === "false" || header.dataset.gridAction === "1" || /^(thao tac|action|)$/.test(label);
  }

  function parseByType(value, type) {
    if (type === "number" || type === "money") {
      var number = numberValue(value);
      return number === null ? Number.NEGATIVE_INFINITY : number;
    }
    if (type === "date" || type === "datetime") return dateValue(value);
    if (type === "status") {
      var key = String(value || "").toLowerCase().replace(/\s+/g, " ").trim();
      var order = Object.prototype.hasOwnProperty.call(statusOrder, key) ? statusOrder[key] : 60;
      return String(order).padStart(3, "0") + ":" + normalize(value);
    }
    return String(value == null ? "" : value).trim();
  }

  function compareValues(left, right, type) {
    var a = parseByType(left, type);
    var b = parseByType(right, type);
    if (typeof a === "number" && typeof b === "number") return a - b;
    return collator.compare(String(a), String(b));
  }

  function numericFilter(value, expression) {
    var input = String(expression || "").trim().replace(/\s+/g, "");

    /*
     * Người dùng gõ CHỮ vào ô lọc của cột tiền thì hiểu là tìm theo chữ, đừng
     * bắt bẻ. Trước đây cứ cột tiền là ép so sánh số: ô không có số nào thì
     * loại thẳng dòng, nên chọn "Tiền mặt + QR VTB CT" ra bảng rỗng.
     */
    var looksNumeric = /^(>=|<=|>|<|=)?-?[\d.,]+$/.test(input)
      || /^-?[\d.,]+\.\.-?[\d.,]+$/.test(input);
    if (!looksNumeric) {
      return normalize(value).indexOf(normalize(expression)) !== -1;
    }

    var actual = numberValue(value);
    if (actual === null) return false;
    var range = input.match(/^(-?[\d.,]+)\.\.(-?[\d.,]+)$/);
    if (range) {
      var min = numberValue(range[1]);
      var max = numberValue(range[2]);
      return min !== null && max !== null && actual >= Math.min(min, max) && actual <= Math.max(min, max);
    }
    var comparison = input.match(/^(>=|<=|>|<|=)?(-?[\d.,]+)$/);
    if (!comparison) return normalize(value).indexOf(normalize(expression)) !== -1;
    var expected = numberValue(comparison[2]);
    if (expected === null) return false;
    switch (comparison[1] || "=") {
      case ">": return actual > expected;
      case ">=": return actual >= expected;
      case "<": return actual < expected;
      case "<=": return actual <= expected;
      default: return actual === expected;
    }
  }

  function matchesFilter(value, expression, type) {
    if (!String(expression || "").trim()) return true;
    if (type === "number" || type === "money") return numericFilter(value, expression);
    if (type === "date" || type === "datetime") {
      var range = String(expression).split("..");
      if (range.length === 2) {
        var actual = dateValue(value);
        var from = dateValue(range[0]);
        var to = dateValue(range[1]);
        return actual >= Math.min(from, to) && actual <= Math.max(from, to);
      }
    }
    return normalize(value).indexOf(normalize(expression)) !== -1;
  }

  function isFeedbackRow(row, columnCount) {
    if (!row || row.cells.length !== 1) return false;
    return Number(row.cells[0].colSpan || 1) >= columnCount;
  }

  function getDataRows(state) {
    return Array.from(state.table.tBodies[0] ? state.table.tBodies[0].rows : [])
      .filter(function (row) { return !isFeedbackRow(row, state.headers.length); });
  }

  function ensureIdentity(table) {
    if (!table.id) {
      gridSequence += 1;
      table.id = "pos-smart-grid-" + gridSequence;
    }
    return table.id;
  }

  function shouldAddStt(table, headers) {
    if (table.dataset.smartGridStt === "false") return false;
    if (headers.some(function (header) { return /^(stt|#)$/.test(normalize(header.textContent)); })) return false;
    if (table.closest("[id*='modal'], [class*='modal'], [role='dialog']")) return false;
    if (table.querySelector("tbody input, tbody select, tbody textarea")) return false;
    return table.dataset.smartGridStt === "true" || table.closest("main, .pos-page-shell") !== null;
  }

  function addSttColumn(table) {
    Array.from(table.tHead ? table.tHead.rows : []).forEach(function (row, rowIndex) {
      var cell = document.createElement("th");
      if (rowIndex === 0) {
        cell.textContent = "STT";
        cell.className = "pos-grid-stt";
        cell.dataset.type = "number";
        cell.dataset.gridGeneratedStt = "1";
      } else {
        cell.className = "pos-grid-stt";
        cell.dataset.gridGeneratedStt = "1";
      }
      row.insertBefore(cell, row.firstChild);
    });
    if (table.tBodies[0]) {
      Array.from(table.tBodies[0].rows).forEach(function (row) {
        if (isFeedbackRow(row, table.tHead.rows[0].cells.length - 1)) {
          row.cells[0].colSpan += 1;
          return;
        }
        var cell = row.insertCell(0);
        cell.className = "pos-grid-stt";
        cell.dataset.gridGeneratedStt = "1";
      });
    }
    var group = table.querySelector("colgroup");
    if (group) {
      var col = document.createElement("col");
      col.style.width = "54px";
      col.dataset.gridGeneratedStt = "1";
      group.insertBefore(col, group.firstChild);
    }
  }

  function ensureRowShape(state) {
    var rows = Array.from(state.table.tBodies[0] ? state.table.tBodies[0].rows : []);
    rows.forEach(function (row) {
      if (isFeedbackRow(row, state.headers.length - (state.hasGeneratedStt ? 1 : 0))) {
        row.cells[0].colSpan = state.headers.length;
        return;
      }
      if (state.hasGeneratedStt && !row.querySelector("[data-grid-generated-stt='1']")) {
        var cell = row.insertCell(0);
        cell.className = "pos-grid-stt";
        cell.dataset.gridGeneratedStt = "1";
      }
    });
  }

  function ensureColgroup(state) {
    var group = state.table.querySelector("colgroup");
    if (!group) {
      group = document.createElement("colgroup");
      state.table.insertBefore(group, state.table.firstChild);
    }
    while (group.children.length < state.headers.length) group.appendChild(document.createElement("col"));
    while (group.children.length > state.headers.length) group.lastElementChild.remove();
    state.cols = Array.from(group.children);
    state.cols.forEach(function (col, index) {
      var fixed = fixedWidthOf(state, index);
      if (fixed !== null) {
        col.style.width = fixed + "px";
      } else if (!col.style.width) {
        var label = normalize(state.headers[index].textContent);
        var configured = parseFloat(state.headers[index].dataset.gridWidth || "");
        var width = Number.isFinite(configured) && configured > 0
          ? configured
          : (/^(stt|#)$/.test(label) ? 54 : (/ten|ghi chu|ly do|loi/.test(label) ? 190 : 120));
        col.style.width = width + "px";
      }
    });
  }

  function storageKey(state) {
    return "tgsPosGrid:" + location.pathname + ":" + state.table.id + ":" + (state.table.dataset.gridSchema || "1");
  }

  function saveWidths(state) {
    try {
      localStorage.setItem(storageKey(state), JSON.stringify(state.widths.map(function (width) { return Math.round(width); })));
    } catch (error) {}
  }

  function restoreWidths(state) {
    try {
      var widths = JSON.parse(localStorage.getItem(storageKey(state)) || "null");
      if (!Array.isArray(widths) || widths.length !== state.cols.length) return false;
      state.widths = widths.map(function (width, index) {
        return Number.isFinite(width) ? Math.max(MIN_COL_WIDTH, Math.min(MAX_COL_WIDTH, width)) : state.defaultWidths[index];
      });
      return true;
    } catch (error) { return false; }
  }

  function captureWidths(state) {
    return state.cols.map(function (col, index) {
      var width = col.getBoundingClientRect().width;
      if (Number.isFinite(width) && width > 0) return width;
      var label = normalize(state.headers[index].textContent);
      return /^(stt|#)$/.test(label) ? 54 : (/ten|ghi chu|ly do|loi/.test(label) ? 190 : 120);
    });
  }

  /*
   * Cột khai `data-grid-fixed="56"` giữ nguyên 56px, không nhận phần dư.
   *
   * Mặc định chỗ thừa được chia ĐỀU cho mọi cột, nên một cột cố tình để hẹp
   * (Còn nợ — sắp tới không cho nợ nữa, gần như luôn 0đ) vẫn bị phình lại bằng
   * các cột khác. Đánh dấu cố định thì phần dư dồn cho những cột thật sự cần
   * chỗ, như Ghi chú.
   */
  function fixedWidthOf(state, index) {
    var header = state.headers[index];
    var raw = header && header.dataset ? header.dataset.gridFixed : "";
    var width = parseFloat(raw);
    return Number.isFinite(width) && width > 0 ? width : null;
  }

  function fitTableWidth(state, lockedIndex) {
    var wrapper = state.table.closest(".pos-smart-grid-wrap");
    var available = wrapper ? Math.max(0, wrapper.clientWidth - 2) : 0;
    // Ép lại trước khi tính: bề rộng lưu trong localStorage có thể là của lần
    // trước, khi cột này chưa được khai cố định.
    state.widths.forEach(function (width, index) {
      var fixed = fixedWidthOf(state, index);
      if (fixed !== null) state.widths[index] = fixed;
    });
    var total = state.widths.reduce(function (sum, width) { return sum + width; }, 0);
    if (available > total) {
      var preferredGrow = state.widths.map(function (width, index) { return index; }).filter(function (index) {
        return index !== lockedIndex
          && fixedWidthOf(state, index) === null
          && state.headers[index].dataset.gridGrow === "1";
      });
      var flexible = preferredGrow.length ? preferredGrow : state.widths.map(function (width, index) { return index; }).filter(function (index) {
        return index !== lockedIndex
          && fixedWidthOf(state, index) === null
          && !/^(stt|#)$/.test(normalize(state.headers[index].textContent));
      });
      if (!flexible.length) flexible = state.widths.map(function (width, index) { return index; }).filter(function (index) { return index !== lockedIndex; });
      var extra = flexible.length ? (available - total) / flexible.length : 0;
      flexible.forEach(function (index) { state.widths[index] += extra; });
      total = state.widths.reduce(function (sum, width) { return sum + width; }, 0);
    }
    state.cols.forEach(function (col, index) { col.style.width = Math.round(state.widths[index]) + "px"; });
    state.table.style.width = Math.max(available, Math.ceil(total)) + "px";
  }

  function resetWidths(state) {
    try { localStorage.removeItem(storageKey(state)); } catch (error) {}
    state.widths = state.defaultWidths.slice();
    fitTableWidth(state);
  }

  function bindResizers(state) {
    if (!window.TgsPosColumnResizer) return;
    state.headers.forEach(function (header) {
      header.style.position = "sticky";
    });
    window.TgsPosColumnResizer.bind({
      table: state.table,
      headers: state.headers,
      minWidth: MIN_COL_WIDTH,
      maxWidth: MAX_COL_WIDTH,
      getWidth: function (header, index) {
        return state.widths[index] || header.getBoundingClientRect().width;
      },
      setWidth: function (width, header, index) {
        state.widths[index] = width;
        fitTableWidth(state, index);
      },
      getCells: function (header, index) {
        return getDataRows(state).map(function (row) { return row.cells[index]; });
      },
      onEnd: function () {
        saveWidths(state);
      }
    });
  }

  function hasFilterRow(table) {
    return Array.from(table.tHead ? table.tHead.rows : []).some(function (row, index) {
      return index > 0 && row.querySelector("input[data-col-filter], .pos-column-filter, .column-filter, .tgs-filter-input");
    });
  }

  function shouldRenderFilters(state) {
    if (state.table.dataset.smartGridFilters === "false") return false;
    if (state.table.closest("[id*='modal'], [class*='modal'], [role='dialog']")) return false;
    if (state.table.querySelector("tbody input, tbody select, tbody textarea")) return false;
    return true;
  }

  function handleFilterChange(state) {
    window.clearTimeout(state.filterTimer);
    state.filterTimer = window.setTimeout(function () {
      if (state.table.dataset.smartGridServer === "true") {
        var filters = {};
        existingFilters(state).forEach(function (value, index) {
          var header = state.headers[index];
          var key = header && header.dataset ? header.dataset.filterKey : "";
          if (key) filters[key] = String(value || "");
        });
        state.table.dispatchEvent(new CustomEvent("pos:smart-grid-filter", {
          bubbles: true,
          detail: { filters: filters }
        }));
        return;
      }
      applyState(state);
    }, 250);
  }

  /*
   * ─── LỌC BẰNG DANH SÁCH CHỌN ────────────────────────────────────────────
   *
   * Cột nào giá trị chỉ quanh đi quẩn lại vài loại (hình thức thanh toán,
   * trạng thái…) thì gõ tay vừa chậm vừa dễ sai chính tả. Khai trên thẻ <th>:
   *
   *     <th data-smart-grid-filter="select">Thanh toán</th>
   *
   * là cột đó thành ô chọn, tự gom các giá trị đang có trong bảng. Danh sách
   * được dựng lại mỗi lần bảng đổi dữ liệu (đơn tải qua AJAX), nhưng lựa chọn
   * hiện tại luôn được giữ — đang lọc "Tiền mặt" mà tải lại danh sách thì
   * không được nhảy về "Tất cả".
   */
  function isSelectFilterHeader(header) {
    return !!header && header.dataset && header.dataset.smartGridFilter === "select";
  }

  function collectColumnValues(state, index) {
    var values = [];
    var seen = {};

    getDataRows(state).forEach(function (row) {
      var text = cellText(row.cells[index]).trim();
      if (!text || seen[text]) return;
      seen[text] = true;
      values.push(text);
    });

    return values.sort(function (left, right) {
      return left.localeCompare(right, "vi");
    });
  }

  function refreshSelectFilters(state) {
    if (!state.table.tHead) return;

    state.table.tHead.querySelectorAll("select.pos-smart-grid-filter").forEach(function (select) {
      var index = Number(select.dataset.smartGridColumn);
      if (!Number.isFinite(index)) return;

      var values = collectColumnValues(state, index);
      var current = select.value;

      // Danh sách y hệt lần trước thì đừng dựng lại: mỗi lần dựng lại là ô
      // chọn đang mở bị đóng sập giữa chừng.
      var signature = values.join("");
      if (select.dataset.smartGridOptions === signature) return;
      select.dataset.smartGridOptions = signature;

      select.innerHTML = '<option value="">Tất cả</option>'
        + values.map(function (value) {
          return '<option value="' + value.replace(/"/g, "&quot;") + '">' + value + "</option>";
        }).join("");

      // Giá trị cũ còn trong danh sách thì giữ nguyên lựa chọn
      select.value = values.indexOf(current) !== -1 ? current : "";
    });
  }

  /*
   * Chrome đôi khi coi ô lọc cuối bảng là username/search đã lưu và tự nhét
   * giá trị vào, dù đã tắt gợi ý và dùng name ngẫu nhiên. Khi đó sự
   * kiện input làm Smart Grid lọc ngay, khiến người dùng tưởng nội dung vừa
   * thao tác bị paste sang cột cuối.
   *
   * Chỉ giữ thay đổi có dấu hiệu nhập chủ động (bàn phím, IME, paste/drop).
   * Giá trị xuất hiện mà chưa có thao tác nhập sẽ bị xóa cả lúc khởi tạo lẫn
   * khi ô nhận focus. Không áp dụng cho input đã có giá trị từ markup.
   */
  function guardFilterAutofill(input) {
    if (!input || input.tagName !== "INPUT" || input.dataset.smartGridAutofillGuard === "1") return;
    if (String(input.value || "").trim()) return;

    input.dataset.smartGridAutofillGuard = "1";
    var intentionalInput = false;

    // Readonly lúc mới dựng ngăn Chrome autofill trước cả khi nó phát event.
    // Gỡ ngay khi người dùng thực sự chạm/click hoặc bắt đầu gõ.
    input.readOnly = true;
    input.addEventListener("pointerdown", function () {
      input.readOnly = false;
    }, true);

    input.addEventListener("keydown", function (event) {
      if (event.key.length === 1 || event.key === "Backspace" || event.key === "Delete") {
        input.readOnly = false;
        intentionalInput = true;
      }
    }, true);
    /*
     * Không dùng beforeinput/inputType để nhận diện người gõ: Chrome cũng phát
     * insertText hoặc insertReplacementText khi autofill, nên sẽ làm giá trị
     * tự điền bị hiểu nhầm là thao tác thật. IME đã có compositionstart riêng.
    */
    ["paste", "drop", "cut", "compositionstart"].forEach(function (eventName) {
      input.addEventListener(eventName, function () {
        input.readOnly = false;
        intentionalInput = true;
      }, true);
    });

    function discardUnexpectedValue() {
      if (intentionalInput || !input.value) return false;
      input.value = "";
      return true;
    }

    input.addEventListener("input", function (event) {
      if (discardUnexpectedValue()) {
        event.stopImmediatePropagation();
      }
    }, true);
    input.addEventListener("focus", function () {
      window.setTimeout(discardUnexpectedValue, 0);
      window.setTimeout(discardUnexpectedValue, 200);
    });
    [0, 100, 500, 1500].forEach(function (delay) {
      window.setTimeout(discardUnexpectedValue, delay);
    });
  }

  function createFilters(state) {
    if (!shouldRenderFilters(state) || hasFilterRow(state.table)) return;
    var row = state.table.tHead.insertRow(-1);
    row.className = "pos-smart-grid-filter-row";
    state.headers.forEach(function (header, index) {
      var cell = document.createElement("th");
      if (!isActionHeader(header) && !/^(stt|#)$/.test(normalize(header.textContent))) {
        var control;

        if (isSelectFilterHeader(header)) {
          control = document.createElement("select");
          control.innerHTML = '<option value="">Tất cả</option>';
          control.addEventListener("change", function () { handleFilterChange(state); });
        } else {
          control = document.createElement("input");
          control.type = "search";
          control.placeholder = "Lọc...";
          // Chặn trình duyệt / trình quản lý mật khẩu tự điền (vd điền username "superadmin"
          // vào ô lọc cuối → lọc mất hết dòng). Ô lọc không bao giờ là ô đăng nhập.
          control.setAttribute("autocomplete", "off");
          control.setAttribute("autocorrect", "off");
          control.setAttribute("autocapitalize", "off");
          control.setAttribute("spellcheck", "false");
          control.setAttribute("data-lpignore", "true");
          control.setAttribute("data-1p-ignore", "true");
          // TÊN NGẪU NHIÊN mỗi lần render: Chrome tự điền theo tên field đã lưu (bỏ qua
          // thuộc tính chặn gợi ý), tên đổi mỗi lần thì không có dữ liệu nào khớp để điền.
          control.name = "sgf_" + Math.random().toString(36).slice(2) + index;
          guardFilterAutofill(control);
          control.addEventListener("input", function () { handleFilterChange(state); });
        }

        control.className = "pos-smart-grid-filter";
        control.dataset.smartGridColumn = String(index);
        control.dataset.smartGridBound = "1";
        control.setAttribute("aria-label", "Lọc cột " + String(header.textContent || ""));
        cell.appendChild(control);
      }
      row.appendChild(cell);
    });
  }

  function existingFilters(state) {
    var filters = [];
    Array.from(state.table.tHead ? state.table.tHead.rows : []).slice(1).forEach(function (row) {
      if (row.querySelector("input, select")) row.classList.add("pos-smart-grid-filter-row");
      Array.from(row.cells).forEach(function (cell, index) {
        var input = cell.querySelector("input, select");
        if (!input) return;
        input.classList.add("pos-smart-grid-filter");
        if (input.dataset.smartGridBound !== "1") {
          // Chống trình duyệt tự điền (username…) vào ô lọc.
          if (input.tagName === "INPUT") {
            input.setAttribute("autocomplete", "off");
            input.setAttribute("data-lpignore", "true");
            input.setAttribute("data-1p-ignore", "true");
            // Tên ngẫu nhiên (đè cả tên cũ) để Chrome không tự điền theo tên đã lưu.
            input.name = "sgf_" + Math.random().toString(36).slice(2) + index;
            guardFilterAutofill(input);
          }
          input.addEventListener("input", function () { handleFilterChange(state); });
          input.addEventListener("change", function () { handleFilterChange(state); });
          input.dataset.smartGridBound = "1";
        }
        filters[index] = input.value;
      });
    });
    return filters;
  }

  function updateSttAndFooter(state, visibleRows) {
    visibleRows.forEach(function (row, index) {
      if (state.hasGeneratedStt && row.cells[0]) row.cells[0].textContent = String(index + 1);
    });
  }

  function ensureFooterRowCells(state, row) {
    var existing = {};
    var columnIndex = 0;
    Array.from(row.cells).forEach(function (cell) {
      existing[columnIndex] = cell;
      columnIndex += Number(cell.colSpan || 1);
    });
    if (row.cells.length === state.headers.length && !Array.from(row.cells).some(function (cell) { return Number(cell.colSpan || 1) !== 1; })) {
      return Array.from(row.cells);
    }
    row.innerHTML = "";
    return state.headers.map(function (header, index) {
      var cell = existing[index] || document.createElement("td");
      cell.colSpan = 1;
      if (!existing[index]) {
        cell.className = "px-2 py-1";
        cell.dataset.gridGeneratedTotal = "1";
      }
      row.appendChild(cell);
      return cell;
    });
  }

  function formatColumnTotal(value, type) {
    return value.toLocaleString("vi-VN") + (type === "money" ? " đ" : "");
  }

  function updateExistingFooter(state, visibleRows) {
    if (!state.table.tFoot || !state.table.tFoot.rows.length) return;
    Array.from(state.table.tFoot.rows).forEach(function (row) {
      ensureFooterRowCells(state, row).forEach(function (cell, columnIndex) {
        var header = state.headers[columnIndex];
        var label = header ? normalize(header.dataset.label || header.textContent || "") : "";
        var type = header ? inferType(header) : "text";

        /*
         * Gắn tên cột vào ô, để lớp điện thoại (pos-mobile-subpage.css) còn
         * biết mà in nhãn khi bảng đổi thành danh sách thẻ — lúc đó hàng tiêu
         * đề bị giấu, nhìn con số trơ trọi không biết là tổng của cột nào.
         * Trên PC thuộc tính này không đổi gì cả.
         */
        if (header) {
          cell.dataset.col = String(header.dataset.label || header.textContent || "").trim();
        }

        if (/^(stt|#)$/.test(label)) {
          cell.textContent = visibleRows.length.toLocaleString("vi-VN");
          cell.title = "Tổng: " + visibleRows.length.toLocaleString("vi-VN") + " dòng";
          cell.classList.add("text-right");
          return;
        }
        if (cell.dataset.gridTotal === "false") return;
        if (type === "number" || type === "money") {
          var total = visibleRows.reduce(function (sum, dataRow) {
            var value = numberValue(cellText(dataRow.cells[columnIndex]));
            return sum + (value === null ? 0 : value);
          }, 0);
          cell.textContent = formatColumnTotal(total, type);
          cell.classList.add("text-right");
          cell.title = cell.textContent;
        } else if (state.autoFooter || cell.dataset.gridGeneratedTotal === "1") {
          cell.textContent = columnIndex === 0 ? "Tổng" : "";
        }
      });
    });
  }

  function applyState(state) {
    if (state.applying) return;
    state.applying = true;
    ensureRowShape(state);
    var rows = getDataRows(state);
    rows.forEach(function (row, index) {
      if (!row.dataset.gridOrder) row.dataset.gridOrder = String(++state.orderSequence);
      row.dataset.gridCurrentIndex = String(index);
    });
    // Dựng lại danh sách chọn theo dữ liệu mới trước khi đọc bộ lọc
    refreshSelectFilters(state);

    var filters = existingFilters(state);
    var visible = [];
    rows.forEach(function (row) {
      var matches = filters.every(function (expression, index) {
        if (state.table.dataset.smartGridServer === "true") return true;
        if (!String(expression || "").trim()) return true;
        return matchesFilter(cellText(row.cells[index]), expression, inferType(state.headers[index]));
      });
      row.hidden = !matches;
      if (matches) visible.push(row);
    });

    if (state.sortIndex !== null) {
      visible.sort(function (left, right) {
        var compared = compareValues(cellText(left.cells[state.sortIndex]), cellText(right.cells[state.sortIndex]), state.sortType);
        if (compared === 0) compared = Number(left.dataset.gridOrder) - Number(right.dataset.gridOrder);
        return state.sortDirection === "ascending" ? compared : -compared;
      });
      var body = state.table.tBodies[0];
      var currentVisible = Array.from(body.rows).filter(function (row) { return !row.hidden && visible.indexOf(row) !== -1; });
      if (visible.some(function (row, index) { return currentVisible[index] !== row; })) {
        state.ignoreMutation = true;
        visible.forEach(function (row) { body.appendChild(row); });
      }
    } else {
      var original = rows.slice().sort(function (left, right) {
        return Number(left.dataset.gridOrder) - Number(right.dataset.gridOrder);
      });
      if (original.some(function (row, index) { return rows[index] !== row; })) {
        state.ignoreMutation = true;
        original.forEach(function (row) { state.table.tBodies[0].appendChild(row); });
      }
      visible = original.filter(function (row) { return !row.hidden; });
    }
    updateSttAndFooter(state, visible);
    updateExistingFooter(state, visible);
    state.applying = false;
  }

  function bindSorting(state) {
    state.headers.forEach(function (header, index) {
      if (isActionHeader(header)) return;
      header.addEventListener("click", function (event) {
        if (event.target.closest("input, select, button, a, .pos-excel-resizer")) return;
        /* Mép phải là vùng dành cho resize. Không sort ở vùng này kể cả khi
           trình duyệt báo target là <th> do zoom/scale hoặc hit-test sát biên. */
        var rect = header.getBoundingClientRect();
        if (rect.right - event.clientX <= 24) return;
        if (state.sortIndex !== index) {
          state.sortIndex = index;
          state.sortDirection = "ascending";
        } else if (state.sortDirection === "ascending") {
          state.sortDirection = "descending";
        } else if (state.sortDirection === "descending") {
          state.sortIndex = null;
          state.sortDirection = null;
        } else {
          state.sortDirection = "ascending";
        }
        state.sortType = inferType(header);
        state.headers.forEach(function (item) { item.removeAttribute("aria-sort"); });
        if (state.sortDirection) header.setAttribute("aria-sort", state.sortDirection);
        applyState(state);
      });
    });
  }

  function ensureFooter(state) {
    if (state.table.tFoot) return;
    state.autoFooter = state.table.createTFoot();
    state.autoFooter.className = "pos-smart-grid-auto-footer";
    var row = state.autoFooter.insertRow(0);
    state.headers.forEach(function () {
      var cell = row.insertCell(-1);
      cell.className = "px-2 py-1";
      cell.dataset.gridGeneratedTotal = "1";
    });
  }

  function ensureWrapper(table) {
    var parent = table.parentElement;
    if (parent && (parent.classList.contains("overflow-auto") || parent.classList.contains("overflow-x-auto") || parent.classList.contains("pos-table-scroll-frame") || parent.classList.contains("pos-smart-grid-wrap"))) {
      parent.classList.add("pos-smart-grid-wrap");
      if (table.closest("[id*='modal'], [class*='modal'], [role='dialog']")) parent.classList.add("is-compact");
      return;
    }
    var wrapper = document.createElement("div");
    wrapper.className = "pos-smart-grid-wrap" + (table.closest("[id*='modal'], [class*='modal'], [role='dialog']") ? " is-compact" : "");
    table.parentNode.insertBefore(wrapper, table);
    wrapper.appendChild(table);
  }

  function addResetButton(state) {
    var selector = "[data-table-id='" + CSS.escape(state.table.id) + "']";
    var tools = document.querySelector(selector) || state.table.closest(".pos-page-card, section, main")?.querySelector(".pos-table-tools");
    if (!tools || tools.querySelector(".pos-grid-reset-btn")) return;
    var button = document.createElement("button");
    button.type = "button";
    button.className = "pos-grid-reset-btn";
    button.textContent = "Đặt lại cột";
    button.addEventListener("click", function () { resetWidths(state); });
    tools.appendChild(button);
  }

  function initTable(table) {
    if (!table || !table.tHead || !table.tBodies.length) return;
    if (table.dataset.smartGridBound === "1") {
      if (table._posSmartGrid) {
        table._posSmartGrid.headers = Array.from(table.tHead.rows[0].cells);
        bindResizers(table._posSmartGrid);
        fitTableWidth(table._posSmartGrid);
      }
      return;
    }
    if (table.matches(".r-items, [data-pos-smart-grid='off']") || table.closest(".pos-receipt, [data-pos-smart-grid-scope='off']")) return;
    ensureIdentity(table);
    var initialHeaders = Array.from(table.tHead.rows[0].cells);
    if (shouldAddStt(table, initialHeaders)) addSttColumn(table);
    var state = {
      table: table,
      headers: Array.from(table.tHead.rows[0].cells),
      cols: [],
      widths: [],
      defaultWidths: [],
      hasGeneratedStt: !!table.tHead.querySelector("[data-grid-generated-stt='1']"),
      autoFooter: null,
      sortIndex: null,
      sortDirection: null,
      sortType: "text",
      editable: !!table.querySelector("tbody input, tbody select, tbody textarea"),
      filterTimer: null,
      orderSequence: 0,
      applying: false,
      ignoreMutation: false,
      refreshQueued: false
    };
    table.classList.add("pos-smart-grid");
    table.dataset.smartGridBound = "1";
    ensureWrapper(table);
    ensureColgroup(state);
    state.defaultWidths = captureWidths(state);
    state.widths = state.defaultWidths.slice();
    restoreWidths(state);
    fitTableWidth(state);
    createFilters(state);
    state.headers = Array.from(table.tHead.rows[0].cells);
    bindResizers(state);
    if (table.dataset.smartGridSort !== "false" && (!state.editable || table.dataset.smartGridSort === "true")) bindSorting(state);
    ensureFooter(state);
    addResetButton(state);
    applyState(state);
    window.addEventListener("resize", function () { fitTableWidth(state); });

    var observer = new MutationObserver(function (mutations) {
      if (state.ignoreMutation) {
        state.ignoreMutation = false;
        return;
      }
      if (state.applying || !mutations.some(function (mutation) { return mutation.type === "childList"; })) return;
      if (state.refreshQueued) return;
      state.refreshQueued = true;
      window.requestAnimationFrame(function () {
        state.refreshQueued = false;
        applyState(state);
      });
    });
    observer.observe(table.tBodies[0], { childList: true, subtree: false });
    table._posSmartGrid = state;
  }

  function findTables(root) {
    var scope = root && root.querySelectorAll ? root : document;
    var selectors = [
      "table.pos-smart-grid",
      "table[data-pos-smart-grid]",
      ".pos-page-shell table",
      "main table",
      "body.pos-ui-v2 table"
    ];
    scope.querySelectorAll(selectors.join(",")).forEach(initTable);
  }

  function init() {
    findTables(document);
    var observer = new MutationObserver(function (mutations) {
      mutations.forEach(function (mutation) {
        Array.from(mutation.addedNodes).forEach(function (node) {
          if (node.nodeType !== 1) return;
          if (node.matches && node.matches("table")) initTable(node);
          findTables(node);
        });
      });
    });
    observer.observe(document.body, { childList: true, subtree: true });
  }

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init);
  else init();

  window.tgsPosSmartGridInit = findTables;
})();
