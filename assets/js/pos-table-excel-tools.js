(function () {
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

  function escapeHtmlCell(value) {
    return String(value == null ? "" : value)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/\"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  function getHeaderCells(table) {
    const headerRow = table.querySelector("thead tr");
    if (!headerRow) return [];
    return Array.from(headerRow.querySelectorAll("th")).map((th) =>
      String(th.textContent || "").trim(),
    );
  }

  function getBodyRows(table) {
    const rows = [];
    const trs = table.querySelectorAll("tbody tr");
    trs.forEach((tr) => {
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
    return rows;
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

  function parseLocalizedNumber(value) {
    let text = String(value == null ? "" : value)
      .replace(/\u00a0/g, " ")
      .replace(/\s+/g, "")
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

  function buildExcelHtml(headers, rows, colWidths) {
    const numberColumns = headers.map(isNumberColumn);
    const colGroup = headers.map((header, index) => `<col style="width:${colWidths[index] || 120}px;">`).join("");
    const headRow = headers
      .map((header) => `<th style="mso-number-format:'\\@';">${escapeHtmlCell(header)}</th>`)
      .join("");

    const bodyRows = rows
      .map((row) => `<tr>${row.map((cell, index) => {
        if (numberColumns[index]) {
          const parsed = parseLocalizedNumber(cell);
          if (parsed !== null) {
            return `<td style="mso-number-format:'General'; text-align:right;">${parsed}</td>`;
          }
        }
        return `<td x:str style="mso-number-format:'\\@';">${escapeHtmlCell(cell)}</td>`;
      }).join("")}</tr>`)
      .join("");

    return `
<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
  <head>
    <meta charset="UTF-8" />
    <style>
      table { border-collapse: collapse; table-layout: fixed; }
      th, td { border: 1px solid #d1d5db; padding: 8px 10px; font-size: 13px; white-space: nowrap; }
      th { background: #0ea5e9; color: #ffffff; font-weight: 700; }
      td { background: #ffffff; color: #0f172a; }
    </style>
  </head>
  <body>
    <table>
      <colgroup>${colGroup}</colgroup>
      <thead><tr>${headRow}</tr></thead>
      <tbody>${bodyRows}</tbody>
    </table>
  </body>
</html>`;
  }

  function downloadExcel(headers, rows, filenameBase, colWidths) {
    const excelHtml = buildExcelHtml(headers, rows, colWidths);
    const blob = new Blob(["\uFEFF" + excelHtml], { type: "application/vnd.ms-excel;charset=utf-8;" });
    const url = URL.createObjectURL(blob);
    const link = document.createElement("a");

    const now = new Date();
    const dateStr = [
      String(now.getDate()).padStart(2, "0"),
      String(now.getMonth() + 1).padStart(2, "0"),
      String(now.getFullYear()),
    ].join("-");

    link.href = url;
    link.download = filenameBase + "-" + dateStr + ".xls";
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
  }

  function bindTools(wrapper) {
    if (!wrapper || wrapper.dataset.excelToolsBound === "1") return;

    const table = getTableFromWrapper(wrapper);
    if (!table) return;

    const exportButton = wrapper.querySelector(".pos-excel-export-btn");
    const requestedName = String(wrapper.dataset.exportFilename || "").trim();
    const tableFallback = normalizeFilename(table.id, "pos-table-export");
    const filenameBase = (!requestedName || requestedName === "pos-table-export")
      ? getPageExportFilename(tableFallback)
      : normalizeFilename(requestedName, tableFallback);

    if (exportButton) {
      exportButton.addEventListener("click", function () {
        const headers = getHeaderCells(table);
        const rows = getBodyRows(table);
        const colWidths = getColumnWidths(table, headers);
        if (!headers.length) {
          alert("Không tìm thấy header để xuất Excel.");
          return;
        }
        downloadExcel(headers, rows, filenameBase, colWidths);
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
