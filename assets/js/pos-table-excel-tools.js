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

  async function buildExcelHtml(headers, rows, colWidths, onProgress) {
    const numberColumns = headers.map(isNumberColumn);
    const colGroup = headers.map((header, index) => `<col style="width:${colWidths[index] || 120}px;">`).join("");
    const headRow = headers
      .map((header) => `<th style="mso-number-format:'\\@';">${escapeHtmlCell(header)}</th>`)
      .join("");

    const bodyChunks = [];
    const chunkSize = 200;
    for (let start = 0; start < rows.length; start += chunkSize) {
      const chunk = rows.slice(start, start + chunkSize);
      bodyChunks.push(chunk
        .map((row) => `<tr>${row.map((cell, index) => {
          if (numberColumns[index]) {
            const parsed = parseLocalizedNumber(cell);
            if (parsed !== null) {
              return `<td style="mso-number-format:'General'; text-align:right;">${parsed}</td>`;
            }
          }
          return `<td x:str style="mso-number-format:'\\@';">${escapeHtmlCell(cell)}</td>`;
        }).join("")}</tr>`)
        .join(""));

      const processed = Math.min(start + chunk.length, rows.length);
      const ratio = rows.length ? processed / rows.length : 1;
      if (onProgress) onProgress(58 + Math.round(ratio * 32));
      await waitForPaint();
    }

    if (!rows.length && onProgress) {
      onProgress(90);
      await waitForPaint();
    }

    const bodyRows = bodyChunks.join("");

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

  async function downloadExcel(headers, rows, filenameBase, colWidths, onProgress) {
    const excelHtml = await buildExcelHtml(headers, rows, colWidths, onProgress);
    if (onProgress) onProgress(93);
    await waitForPaint();

    const blob = new Blob(["\uFEFF" + excelHtml], { type: "application/vnd.ms-excel;charset=utf-8;" });
    const url = URL.createObjectURL(blob);
    const link = document.createElement("a");

    if (onProgress) onProgress(97);
    await waitForPaint();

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
    const requestedName = String(wrapper.dataset.exportFilename || "").trim();
    const tableFallback = normalizeFilename(table.id, "pos-table-export");
    const filenameBase = (!requestedName || requestedName === "pos-table-export")
      ? getPageExportFilename(tableFallback)
      : normalizeFilename(requestedName, tableFallback);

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
          const headers = getHeaderCells(table);
          if (!headers.length) {
            throw new Error("Không tìm thấy header để xuất Excel.");
          }

          setExportProgress(exportButton, 6);
          const rows = await getBodyRows(table, (progress) => {
            setExportProgress(exportButton, progress);
          });
          const colWidths = getColumnWidths(table, headers);
          setExportProgress(exportButton, 58);
          await waitForPaint();

          await downloadExcel(headers, rows, filenameBase, colWidths, (progress) => {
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
