(function () {
  function waitForPaint() {
    return new Promise((resolve) => window.requestAnimationFrame(() => resolve()));
  }

  function wait(milliseconds) {
    return new Promise((resolve) => window.setTimeout(resolve, milliseconds));
  }

  function normalizeFilename(value, fallback) {
    const base = String(value || "").trim();
    if (!base) return fallback;
    const normalized = base
      .normalize("NFD")
      .replace(/[\u0300-\u036f]/g, "")
      .toLowerCase()
      .replace(/\s+/g, "-")
      .replace(/[^a-z0-9\-_]/g, "");
    return normalized || fallback;
  }

  function getPageExportFilename(fallback) {
    const topbarTitle = document.querySelector(".pos-page-title");
    const h1Title = document.querySelector("h1");
    const rawTitle = String(
      (topbarTitle && topbarTitle.textContent)
      || (h1Title && h1Title.textContent)
      || document.title
      || "",
    ).trim();

    if (!rawTitle) return fallback;

    const cleanedTitle = rawTitle
      .replace(/\s*[\-|\u2013|\u2014|\|]\s*.*$/, "")
      .trim();

    return normalizeFilename(cleanedTitle, fallback);
  }

  function getTableFromWrapper(wrapper) {
    const tableId = String(wrapper.dataset.tableId || "").trim();
    if (tableId) {
      return document.getElementById(tableId);
    }
    return wrapper.querySelector("table");
  }

  function escapeCsvCell(value) {
    const text = String(value == null ? "" : value);
    if (text.includes(",") || text.includes('"') || text.includes("\n")) {
      return '"' + text.replace(/"/g, '""') + '"';
    }
    return text;
  }

  function getHeaderCells(table) {
    const headerRow = table.querySelector("thead tr");
    if (!headerRow) return [];
    return Array.from(headerRow.querySelectorAll("th")).map((th) =>
      String(th.textContent || "").trim(),
    );
  }

  async function getBodyRows(table, onProgress) {
    const rows = [];
    const trs = Array.from(table.querySelectorAll("tbody tr"));
    const chunkSize = 100;

    for (let start = 0; start < trs.length; start += chunkSize) {
      const chunk = trs.slice(start, start + chunkSize);
      chunk.forEach((tr) => {
        if (tr.classList.contains("hidden")) return;
        const style = window.getComputedStyle(tr);
        if (style.display === "none" || style.visibility === "hidden") return;

        const cells = Array.from(tr.querySelectorAll("td")).map((td) =>
          String(td.textContent || "")
            .replace(/\s+/g, " ")
            .trim(),
        );
        if (cells.length) rows.push(cells);
      });

      const processed = Math.min(start + chunk.length, trs.length);
      const ratio = trs.length ? processed / trs.length : 1;
      if (onProgress) onProgress(8 + Math.round(ratio * 47));
      await waitForPaint();
    }

    if (!trs.length && onProgress) {
      onProgress(55);
      await waitForPaint();
    }

    return rows;
  }

  function getFooterRows(table) {
    const rows = [];
    const trs = Array.from(table.querySelectorAll("tfoot tr"));

    trs.forEach((tr) => {
      const cells = Array.from(tr.querySelectorAll("td, th")).map((td) =>
        String(td.textContent || "")
          .replace(/\s+/g, " ")
          .trim(),
      );
      if (cells.length) rows.push(cells);
    });

    return rows;
  }

  async function getServerRows(table, onProgress) {
    if (table.dataset.excelServer !== "true") return null;

    let resolveProvider;
    let rejectProvider;
    const providerResult = new Promise((resolve, reject) => {
      resolveProvider = resolve;
      rejectProvider = reject;
    });
    const detail = {
      handled: false,
      onProgress,
      resolve: resolveProvider,
      reject: rejectProvider,
    };
    table.dispatchEvent(new CustomEvent("pos:excel-export-all", { detail }));
    if (!detail.handled) return null;

    const rows = await providerResult;
    return Array.isArray(rows) ? rows : [];
  }

  function getColumnWidths(table, headers) {
    const headerCells = table.querySelectorAll("thead tr th");
    const cols = table.querySelectorAll("colgroup col");

    return headers.map((header, index) => {
      const headerWidth = headerCells[index] ? headerCells[index].getBoundingClientRect().width : 0;
      const colWidth = cols[index] ? cols[index].getBoundingClientRect().width : 0;
      const width = Math.round(headerWidth || colWidth || 120);
      return Math.min(Math.max(width, 48), 420);
    });
  }

  function normalizeHeader(value) {
    return String(value || "")
      .normalize("NFD")
      .replace(/[\u0300-\u036f]/g, "")
      .toLowerCase()
      .replace(/\s+/g, " ")
      .trim();
  }

  function isNumberColumn(header) {
    const text = normalizeHeader(header);
    return text === "stt"
      || text === "#"
      || text === "sl"
      || text.startsWith("sl ")
      || text.includes("so luong")
      || text.includes("ton dau")
      || text.includes("ton cuoi")
      || text.includes("ton max")
      || text.includes("ton min")
      || text.includes("can nhap");
  }

  /*
   * Cột PHẢI GIỮ dạng chữ dù nội dung toàn chữ số: mã hàng / SKU / barcode /
   * số lô / SĐT / số phiếu / MST… Ép thành number là mất số 0 đầu, hoặc ra
   * "1.0086E+8". Nhận diện theo TÊN CỘT (chuẩn hoá bỏ dấu).
   */
  function isForceTextColumn(header) {
    const t = normalizeHeader(header);
    return t === "ma"
      || t.startsWith("ma ")
      || t.includes("sku")
      || t.includes("barcode")
      || t.includes("ma vach")
      || t.includes("so lo")
      || t.includes("lot")
      || t.includes("sdt")
      || t.includes("dien thoai")
      || t.includes("phone")
      || t.includes("so phieu")
      || t.includes("so hoa don")
      || t.includes("so ct")
      || t.includes("so chung tu")
      || t.includes("seri")
      || t.includes("mst")
      || t.includes("ma so thue");
  }

  /*
   * NHẬN DIỆN CỘT SỐ THEO NỘI DUNG — thay cho việc chỉ khớp từ khoá ở tên cột
   * (bỏ sót "Nhập lại", "Xuất bán", "Xuất điều chỉnh"… nên xuất ra Excel bị
   * dạng Text, không SUM/sắp xếp được).
   *
   * Quy tắc: cột là SỐ nếu KHÔNG nằm trong danh sách ép-chữ, VÀ mọi ô không
   * rỗng đều parse được thành số, VÀ không có ô nào là số nguyên trần ≥ 7 chữ
   * số (gần như chắc là mã, không phải số lượng). Vẫn nhận thêm các cột khớp
   * từ khoá cũ (isNumberColumn/isMoneyColumn) để không thụt lùi.
   */
  function detectNumberColumns(headers, rows) {
    return headers.map((header, index) => {
      if (isForceTextColumn(header)) return false;

      let nonBlank = 0;
      let numeric = 0;
      let hasBareLong = false;
      for (let r = 0; r < rows.length; r++) {
        const raw = rows[r] ? rows[r][index] : "";
        const text = String(raw == null ? "" : raw).trim();
        if (text === "" || text === "-") continue;
        nonBlank++;
        if (parseLocalizedNumber(text) !== null) numeric++;
        if (/^-?\d{7,}$/.test(text)) hasBareLong = true;
      }

      const contentNumeric = nonBlank > 0 && numeric === nonBlank && !hasBareLong;
      return contentNumeric || isNumberColumn(header) || isMoneyColumn(header);
    });
  }

  function isMoneyColumn(header) {
    const text = normalizeHeader(header);
    return text.includes("gia")
      || text.includes("tien")
      || text.includes("doanh")
      || text.includes("thanh toan")
      || text.includes("chiet khau")
      || text.includes("tong");
  }

  function isSummableColumn(header) {
    const text = normalizeHeader(header);
    if (text === "stt" || text === "#") return false;
    return isNumberColumn(header) || isMoneyColumn(header);
  }

  function parseLocalizedNumber(value) {
    let text = String(value == null ? "" : value)
      .replace(/\u00a0/g, " ")
      .replace(/\s+/g, "")
      .replace(/đ|vnd/gi, "")
      .trim();

    if (!text || text === "-") return null;
    if (!/^-?[\d.,]+$/.test(text)) return null;

    if (text.includes(".") && text.includes(",")) {
      text = text.replace(/\./g, "").replace(",", ".");
    } else if (text.includes(",")) {
      text = text.replace(",", ".");
    } else if (/^-?\d{1,3}(\.\d{3})+$/.test(text)) {
      text = text.replace(/\./g, "");
    }

    const number = Number(text);
    return Number.isFinite(number) ? number : null;
  }

  function normalizeRowLength(row, length) {
    const next = Array.isArray(row) ? row.slice(0, length) : [];
    while (next.length < length) next.push("");
    return next;
  }

  function buildGeneratedFooter(headers, rows) {
    if (!headers.length || !rows.length) return [];

    const footer = headers.map(() => "");
    footer[0] = "Tổng: " + rows.length + " dòng";
    let hasSum = false;

    headers.forEach((header, index) => {
      if (!isSummableColumn(header)) return;

      let total = 0;
      let found = false;
      rows.forEach((row) => {
        const parsed = parseLocalizedNumber(row[index]);
        if (parsed === null) return;
        total += parsed;
        found = true;
      });

      if (found) {
        footer[index] = total;
        hasSum = true;
      }
    });

    return hasSum ? [footer] : [];
  }

  function applyWorksheetStyles(worksheet, headers, bodyRows, footerRows) {
    if (!worksheet || !headers.length || !window.XLSX || !window.XLSX.utils) return;

    const border = {
      top: { style: "thin", color: { rgb: "CBD5E1" } },
      right: { style: "thin", color: { rgb: "CBD5E1" } },
      bottom: { style: "thin", color: { rgb: "CBD5E1" } },
      left: { style: "thin", color: { rgb: "CBD5E1" } },
    };
    const headerStyle = {
      fill: { patternType: "solid", fgColor: { rgb: "E2E8F0" } },
      font: { bold: true, color: { rgb: "0F172A" } },
      border,
      alignment: { vertical: "center" },
    };
    const footerStyle = {
      fill: { patternType: "solid", fgColor: { rgb: "DBEAFE" } },
      font: { bold: true, color: { rgb: "0F172A" } },
      border,
      alignment: { vertical: "center" },
    };

    headers.forEach((_, index) => {
      const address = window.XLSX.utils.encode_cell({ r: 0, c: index });
      if (worksheet[address]) worksheet[address].s = headerStyle;
    });

    const footerStart = 1 + bodyRows.length;
    footerRows.forEach((_, footerIndex) => {
      headers.forEach((__, colIndex) => {
        const address = window.XLSX.utils.encode_cell({ r: footerStart + footerIndex, c: colIndex });
        if (worksheet[address]) worksheet[address].s = footerStyle;
      });
    });
  }

  /* Đắp định dạng ngăn nghìn cho MỌI ô kiểu number (t === 'n'). */
  function applyNumberFormats(worksheet, headers, bodyCount, footerCount) {
    if (!worksheet || !headers.length || !window.XLSX || !window.XLSX.utils) return;
    const lastRow = bodyCount + footerCount;
    for (let r = 1; r <= lastRow; r++) {
      for (let c = 0; c < headers.length; c++) {
        const address = window.XLSX.utils.encode_cell({ r, c });
        const cell = worksheet[address];
        if (cell && cell.t === "n") {
          cell.z = Number.isInteger(cell.v) ? "#,##0" : "#,##0.####";
        }
      }
    }
  }

  async function buildWorksheetData(headers, rows, footerRows, onProgress) {
    const numberColumns = detectNumberColumns(headers, rows);
    const worksheetData = [headers];
    const chunkSize = 200;

    for (let start = 0; start < rows.length; start += chunkSize) {
      const chunk = rows.slice(start, start + chunkSize);
      chunk.forEach((row) => {
        worksheetData.push(normalizeRowLength(row, headers.length).map((cell, index) => {
          if (numberColumns[index]) {
            const parsed = parseLocalizedNumber(cell);
            if (parsed !== null) {
              return parsed;
            }
          }
          return String(cell == null ? "" : cell);
        }));
      });

      const processed = Math.min(start + chunk.length, rows.length);
      const ratio = rows.length ? processed / rows.length : 1;
      if (onProgress) onProgress(58 + Math.round(ratio * 24));
      await waitForPaint();
    }

    if (!rows.length && onProgress) {
      onProgress(82);
      await waitForPaint();
    }

    footerRows.forEach((row) => {
      worksheetData.push(normalizeRowLength(row, headers.length).map((cell, index) => {
        if (numberColumns[index]) {
          const parsed = parseLocalizedNumber(cell);
          if (parsed !== null) return parsed;
        }
        return String(cell == null ? "" : cell);
      }));
    });

    return worksheetData;
  }

  async function downloadExcel(headers, rows, footerRows, filenameBase, colWidths, onProgress) {
    if (!window.XLSX || !window.XLSX.utils) {
      throw new Error("Không tải được thư viện tạo Excel. Vui lòng tải lại trang.");
    }

    const worksheetData = await buildWorksheetData(headers, rows, footerRows, onProgress);
    const worksheet = window.XLSX.utils.aoa_to_sheet(worksheetData);
    worksheet["!cols"] = colWidths.map((width) => ({ wpx: width || 120 }));
    applyWorksheetStyles(worksheet, headers, rows, footerRows);
    applyNumberFormats(worksheet, headers, rows.length, footerRows.length);
    if (headers.length) {
      worksheet["!autofilter"] = {
        ref: window.XLSX.utils.encode_range({
          s: { r: 0, c: 0 },
          e: { r: Math.max(rows.length, 0), c: headers.length - 1 },
        }),
      };
    }

    if (onProgress) onProgress(88);
    await waitForPaint();

    const workbook = window.XLSX.utils.book_new();
    window.XLSX.utils.book_append_sheet(workbook, worksheet, "Dữ liệu");

    if (onProgress) onProgress(94);
    await waitForPaint();

    const now = new Date();
    const dateStr = [
      String(now.getDate()).padStart(2, "0"),
      String(now.getMonth() + 1).padStart(2, "0"),
      String(now.getFullYear()),
    ].join("-");

    window.XLSX.writeFile(workbook, filenameBase + "-" + dateStr + ".xlsx", {
      bookType: "xlsx",
      compression: true,
      cellStyles: true,
    });
  }

  function prepareExportButton(button) {
    if (!button || button.querySelector(".pos-excel-export-label")) return;

    const originalLabel = String(button.textContent || "Xuất Excel").trim() || "Xuất Excel";
    const label = document.createElement("span");
    label.className = "pos-excel-export-label";
    label.textContent = originalLabel;
    button.textContent = "";
    button.appendChild(label);
    button.dataset.exportOriginalLabel = originalLabel;
  }

  function setExportProgress(button, progress, labelText) {
    prepareExportButton(button);
    const normalized = Math.max(0, Math.min(100, Math.round(Number(progress) || 0)));
    const label = button.querySelector(".pos-excel-export-label");

    button.style.setProperty("--pos-excel-export-progress", normalized + "%");
    button.setAttribute("aria-valuemin", "0");
    button.setAttribute("aria-valuemax", "100");
    button.setAttribute("aria-valuenow", String(normalized));
    if (label) label.textContent = labelText || `Đang xuất ${normalized}%`;
  }

  function resetExportButton(button) {
    const label = button.querySelector(".pos-excel-export-label");
    button.disabled = false;
    button.dataset.exporting = "0";
    button.classList.remove("is-exporting", "is-export-complete", "is-export-error");
    button.style.removeProperty("--pos-excel-export-progress");
    button.removeAttribute("aria-busy");
    button.removeAttribute("aria-valuemin");
    button.removeAttribute("aria-valuemax");
    button.removeAttribute("aria-valuenow");
    if (label) label.textContent = button.dataset.exportOriginalLabel || "Xuất Excel";
  }

  function bindTools(wrapper) {
    if (!wrapper || wrapper.dataset.excelToolsBound === "1") return;

    const table = getTableFromWrapper(wrapper);
    if (!table) return;

    const exportButton = wrapper.querySelector(".pos-excel-export-btn");
    const tableFallback = normalizeFilename(table.id, "pos-table-export");

    if (exportButton) {
      prepareExportButton(exportButton);
      exportButton.addEventListener("click", async function () {
        if (exportButton.dataset.exporting === "1") return;

        exportButton.dataset.exporting = "1";
        exportButton.disabled = true;
        exportButton.classList.add("is-exporting");
        exportButton.setAttribute("aria-busy", "true");
        setExportProgress(exportButton, 2);
        await waitForPaint();

        let completed = false;
        try {
          const requestedName = String(wrapper.dataset.exportFilename || "").trim();
          const filenameBase = (!requestedName || requestedName === "pos-table-export")
            ? getPageExportFilename(tableFallback)
            : normalizeFilename(requestedName, tableFallback);
          const headers = getHeaderCells(table);
          if (!headers.length) {
            throw new Error("Không tìm thấy header để xuất Excel.");
          }

          setExportProgress(exportButton, 6);
          const progressHandler = (progress) => {
            setExportProgress(exportButton, progress);
          };
          const serverRows = await getServerRows(table, progressHandler);
          const rows = serverRows === null
            ? await getBodyRows(table, progressHandler)
            : serverRows;
          const domFooterRows = getFooterRows(table);
          const footerRows = serverRows === null && domFooterRows.length
            ? domFooterRows
            : buildGeneratedFooter(headers, rows);
          const colWidths = getColumnWidths(table, headers);
          setExportProgress(exportButton, 58);
          await waitForPaint();

          await downloadExcel(headers, rows, footerRows, filenameBase, colWidths, (progress) => {
            setExportProgress(exportButton, progress);
          });

          exportButton.classList.remove("is-exporting");
          exportButton.classList.add("is-export-complete");
          setExportProgress(exportButton, 100, "Hoàn tất 100%");
          completed = true;
        } catch (error) {
          exportButton.classList.remove("is-exporting");
          exportButton.classList.add("is-export-error");
          setExportProgress(exportButton, 100, "Xuất file lỗi");
          window.alert(error?.message || "Không thể xuất file Excel.");
        } finally {
          await wait(completed ? 700 : 1200);
          resetExportButton(exportButton);
        }
      });
    }

    wrapper.dataset.excelToolsBound = "1";

    moveToolbarToTopbar(wrapper, table);
  }

  function moveToolbarToTopbar(wrapper, table) {
    if (!wrapper || !["component", "auto"].includes(wrapper.dataset.posExcelOrigin || "")) return;
    const shell = table && table.closest(".pos-page-shell");
    if (!shell) return;

    const actions = shell.querySelector(".pos-page-topbar-actions");
    if (!actions || wrapper.parentNode === actions) return;
    // Toolbars generated for a table belong to that table. Moving every
    // toolbar to the page header duplicates actions on multi-table pages and
    // pushes primary actions such as "Tạo phiếu mới" out of view. Only move a
    // toolbar when the template opts in explicitly.
    if (wrapper.dataset.posExcelPlacement !== "topbar") return;

    const leadingElement = actions.querySelector(":scope > [data-pos-excel-tools-leading='1']");
    if (leadingElement) {
      actions.insertBefore(wrapper, leadingElement.nextElementSibling);
      return;
    }

    actions.insertBefore(wrapper, actions.firstChild);
  }

  function shouldSkipAutoAttach(table) {
    if (!table) return true;
    if (table.dataset.posExcelTools === "off" || table.querySelector("tbody input, tbody select, tbody textarea")) return true;
    if (table.closest("[data-pos-excel-tools='1']")) return true;
    if (table.closest(".fixed, [id*='modal'], [class*='modal']")) return true;
    if (table.id && document.querySelector("[data-pos-excel-tools='1'][data-table-id='" + table.id + "']")) return true;
    return false;
  }

  function createAutoToolbar(table) {
    if (!table.id) {
      table.id = "pos-auto-table-" + Math.random().toString(36).slice(2, 9);
    }

    const toolbar = document.createElement("div");
    toolbar.className = "pos-table-tools";
    toolbar.setAttribute("data-pos-excel-tools", "1");
    toolbar.setAttribute("data-pos-excel-origin", "auto");
    toolbar.setAttribute("data-table-id", table.id);
    toolbar.setAttribute("data-export-filename", "pos-table-export");

    toolbar.innerHTML =
      '<button type="button" class="pos-btn pos-btn-sm pos-btn-primary pos-excel-export-btn">Xuất Excel</button>';

    const host = table.parentElement && table.parentElement.classList.contains("overflow-x-auto")
      ? table.parentElement
      : table;

    if (host.parentNode) {
      host.parentNode.insertBefore(toolbar, host);
    }
  }

  function initStandaloneTables(scope) {
    const tables = scope.querySelectorAll(".pos-page-shell table");
    tables.forEach((table) => {
      if (shouldSkipAutoAttach(table)) return;
      createAutoToolbar(table);
    });
  }

  function init(root) {
    const scope = root || document;
    initStandaloneTables(scope);
    const wrappers = scope.querySelectorAll("[data-pos-excel-tools='1']");
    wrappers.forEach(bindTools);
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", function () {
      init(document);
    });
  } else {
    init(document);
  }

  window.tgsPosTableExcelToolsInit = init;
})();
