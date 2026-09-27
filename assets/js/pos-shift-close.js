/**
 * NÚT "CHỐT CA CUỐI NGÀY" — xuất Excel tồn kho cuối ca (có màu, kẻ khung).
 * =============================================================================
 *
 * Nằm cạnh thẻ "Nhân viên phụ trách" (partials/pos-compact-account.php).
 *
 * Dữ liệu: LUÔN tải MỚI từ máy chủ lúc bấm — cùng nguồn với Báo cáo tồn kho
 * (tgs_pos_stock_report → TGS_POS_Stock_Report_Service::get_rows, tồn theo
 * công tắc "Tồn kho hiện tại"), không dùng số đang cache trên màn.
 *
 * File:  <ngày>_<tháng>_<mã shop>_<Tên_shop_không_dấu>_Bao_cao_ton_kho.xlsx
 *        vd 28_9_26006_Pho_Lu_Bao_cao_ton_kho.xlsx
 * Cột:   STT | Mã hàng | Tên hàng | ĐVT (nhỏ nhất) | Số lượng (ĐVT nhỏ nhất)  + dòng TỔNG CỘNG
 * Đầu file: tiêu đề, cửa hàng, giờ xuất, người xuất.
 *
 * Màu cần thư viện xlsx-js-style (bản SheetJS thường của màn bán hàng không tô
 * màu được). Nạp NGAY LÚC BẤM rồi trả lại window.XLSX cũ — không đổi thư viện
 * mà các chức năng Excel khác của màn bán hàng đang dùng.
 */
(function () {
  "use strict";

  const STYLE_LIB = "https://cdn.jsdelivr.net/npm/xlsx-js-style@1.2.0/dist/xlsx.bundle.js";
  let styledXlsx = null;
  let loading = null;

  function loadStyledXlsx() {
    if (styledXlsx) return Promise.resolve(styledXlsx);
    if (loading) return loading;
    loading = new Promise((resolve, reject) => {
      const previous = window.XLSX;
      const s = document.createElement("script");
      s.src = STYLE_LIB;
      s.async = true;
      s.onload = () => {
        styledXlsx = window.XLSX;
        if (previous) window.XLSX = previous; // trả lại thư viện cũ cho màn bán hàng
        resolve(styledXlsx);
      };
      s.onerror = () => {
        loading = null;
        reject(new Error("Không tải được thư viện tạo Excel. Kiểm tra mạng rồi thử lại."));
      };
      document.head.appendChild(s);
    });
    return loading;
  }

  function fold(text) {
    return String(text || "")
      .normalize("NFD")
      .replace(/[̀-ͯ]/g, "")
      .replace(/đ/g, "d")
      .replace(/Đ/g, "D")
      .replace(/[^A-Za-z0-9]+/g, "_")
      .replace(/^_+|_+$/g, "");
  }

  function pad(n) { return String(n).padStart(2, "0"); }

  function fetchRows() {
    const cfg = window.posTailwindConfig || {};
    const fd = new FormData();
    fd.append("action", "tgs_pos_stock_report");
    fd.append("nonce", cfg.nonce || "");
    return fetch(cfg.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST", body: fd, credentials: "same-origin", cache: "no-store",
    })
      .then((r) => r.json())
      .then((res) => {
        if (!res || !res.success) throw new Error((res && res.data && res.data.message) || "Không tải được tồn kho.");
        return Array.isArray(res.data.rows) ? res.data.rows : [];
      });
  }

  /* ── Kiểu ô ──────────────────────────────────────────────────────────── */
  const BORDER = { style: "thin", color: { rgb: "B7C4D6" } };
  const BOX = { top: BORDER, bottom: BORDER, left: BORDER, right: BORDER };
  const FONT = "Arial";
  const ST = {
    title: { font: { name: FONT, sz: 15, bold: true, color: { rgb: "FFFFFF" } }, fill: { fgColor: { rgb: "0B63CE" } }, alignment: { horizontal: "center", vertical: "center" } },
    info: { font: { name: FONT, sz: 11, color: { rgb: "1E293B" } }, fill: { fgColor: { rgb: "EAF1FE" } }, alignment: { horizontal: "left", vertical: "center" } },
    infoBold: { font: { name: FONT, sz: 11, bold: true, color: { rgb: "B45309" } }, fill: { fgColor: { rgb: "FFF7E6" } }, alignment: { horizontal: "left", vertical: "center" } },
    head: { font: { name: FONT, sz: 11, bold: true, color: { rgb: "FFFFFF" } }, fill: { fgColor: { rgb: "1E3A5F" } }, alignment: { horizontal: "center", vertical: "center", wrapText: true }, border: BOX },
    cell: (zebra, align) => ({ font: { name: FONT, sz: 11 }, fill: { fgColor: { rgb: zebra ? "F4F7FB" : "FFFFFF" } }, alignment: { horizontal: align || "left", vertical: "center" }, border: BOX }),
    // Số chẵn "#,##0" (KHÔNG dùng "#,##0.##" — Excel in dấu chấm thừa "98."); số lẻ 2 chữ số
    qty: (zebra, neg, frac) => ({ font: { name: FONT, sz: 11, bold: true, color: { rgb: neg ? "DC2626" : "0F172A" } }, fill: { fgColor: { rgb: zebra ? "F4F7FB" : "FFFFFF" } }, alignment: { horizontal: "right", vertical: "center" }, border: BOX, numFmt: frac ? "#,##0.00" : "#,##0" }),
    totalLabel: { font: { name: FONT, sz: 12, bold: true, color: { rgb: "7C2D12" } }, fill: { fgColor: { rgb: "FDE68A" } }, alignment: { horizontal: "right", vertical: "center" }, border: BOX },
    totalQty: (frac) => ({ font: { name: FONT, sz: 12, bold: true, color: { rgb: "7C2D12" } }, fill: { fgColor: { rgb: "FDE68A" } }, alignment: { horizontal: "right", vertical: "center" }, border: BOX, numFmt: frac ? "#,##0.00" : "#,##0" }),
  };

  function buildWorkbook(X, rows, meta) {
    const n = rows.length;
    const aoa = [
      ["BÁO CÁO TỒN KHO — CHỐT CA CUỐI NGÀY", "", "", "", ""],
      ["Cửa hàng: " + meta.shopLine, "", "", "", ""],
      ["Giờ xuất: " + meta.when, "", "", "", ""],
      ["Người xuất: " + (meta.who || "—") + "   ·   " + n.toLocaleString("vi-VN") + " mã hàng", "", "", "", ""],
      ["", "", "", "", ""],
      ["STT", "Mã hàng", "Tên hàng", "ĐVT (nhỏ nhất)", "Số lượng (ĐVT nhỏ nhất)"],
    ];
    let total = 0;
    rows.forEach((r, i) => {
      const q = Number(r.qty || 0);
      total += q;
      aoa.push([i + 1, String(r.sku || ""), String(r.name || ""), String(r.unit || ""), q]);
    });
    aoa.push(["TỔNG CỘNG", "", "", "", total]);
    const isFrac = (v) => Math.abs(Number(v) - Math.round(Number(v))) > 1e-9;

    const ws = X.utils.aoa_to_sheet(aoa);
    const HEAD = 5;          // hàng tiêu đề cột (0-based)
    const FIRST = HEAD + 1;  // dòng dữ liệu đầu
    const LAST = FIRST + n;  // dòng tổng

    const set = (r, c, style, type) => {
      const a = X.utils.encode_cell({ r, c });
      if (!ws[a]) ws[a] = { t: "s", v: "" };
      if (type) ws[a].t = type;
      ws[a].s = style;
    };
    for (let c = 0; c < 5; c++) {
      set(0, c, ST.title);
      set(1, c, ST.info);
      set(2, c, ST.infoBold);
      set(3, c, ST.info);
      set(HEAD, c, ST.head);
    }
    for (let i = 0; i < n; i++) {
      const r = FIRST + i;
      const zebra = i % 2 === 1;
      set(r, 0, ST.cell(zebra, "center"));
      set(r, 1, ST.cell(zebra, "left"), "s"); // mã hàng giữ dạng CHỮ (không mất số 0 đầu)
      set(r, 2, ST.cell(zebra, "left"));
      set(r, 3, ST.cell(zebra, "center"));
      const q = Number(rows[i].qty || 0);
      set(r, 4, ST.qty(zebra, q < 0, isFrac(q)));
    }
    for (let c = 0; c < 4; c++) set(LAST, c, ST.totalLabel);
    set(LAST, 4, ST.totalQty(isFrac(total)));

    ws["!merges"] = [
      { s: { r: 0, c: 0 }, e: { r: 0, c: 4 } },
      { s: { r: 1, c: 0 }, e: { r: 1, c: 4 } },
      { s: { r: 2, c: 0 }, e: { r: 2, c: 4 } },
      { s: { r: 3, c: 0 }, e: { r: 3, c: 4 } },
      { s: { r: LAST, c: 0 }, e: { r: LAST, c: 3 } },
    ];
    ws["!cols"] = [{ wch: 7 }, { wch: 16 }, { wch: 52 }, { wch: 15 }, { wch: 24 }];
    ws["!rows"] = [{ hpt: 28 }, { hpt: 20 }, { hpt: 20 }, { hpt: 20 }, { hpt: 6 }, { hpt: 32 }];
    ws["!freeze"] = { xSplit: 0, ySplit: FIRST };

    const wb = X.utils.book_new();
    X.utils.book_append_sheet(wb, ws, "Ton kho chot ca");
    return wb;
  }

  async function run(btn) {
    if (btn && btn.dataset.busy === "1") return;
    const label = btn ? btn.querySelector(".pos-shift-close__label") : null;
    const oldText = label ? label.textContent : "";
    if (btn) { btn.dataset.busy = "1"; btn.disabled = true; }
    if (label) label.textContent = "Đang lấy tồn…";
    try {
      const [X, rows] = await Promise.all([loadStyledXlsx(), fetchRows()]);
      const cfg = window.posTailwindConfig || {};
      const sc = cfg.shiftClose || {};
      const d = new Date();
      const shopCode = String(sc.shopCode || cfg.qrShopCode || "").trim();
      const shopName = String(sc.shopName || cfg.storeName || "").trim();
      const meta = {
        shopLine: [shopCode, shopName].filter(Boolean).join(" — "),
        when: pad(d.getHours()) + ":" + pad(d.getMinutes()) + " ngày " + pad(d.getDate()) + "/" + pad(d.getMonth() + 1) + "/" + d.getFullYear(),
        who: String(cfg.cashierName || cfg.wpUserName || ""),
      };
      const file = [d.getDate(), d.getMonth() + 1, fold(shopCode), fold(shopName), "Bao_cao_ton_kho"]
        .filter(Boolean).join("_") + ".xlsx";
      X.writeFile(buildWorkbook(X, rows, meta), file);
    } catch (e) {
      window.alert(e && e.message ? e.message : "Không xuất được file chốt ca.");
    } finally {
      if (btn) { btn.dataset.busy = ""; btn.disabled = false; }
      if (label) label.textContent = oldText;
    }
  }

  window.TGSShiftClose = { run, _fold: fold };
})();
