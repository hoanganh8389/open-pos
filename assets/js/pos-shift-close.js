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

  /* ── KIỂM TRA GỬI THUẾ TRƯỚC KHI CHỐT CA ─────────────────────────────────
   * Cùng nguồn + cùng cách đếm với màn Báo cáo → Kiểm tra gửi thuế
   * (tgs_viettel_pos_list_statuses, getTaxSummary): done/issued = thành công,
   * error/issue_error/cqt_error/validate_error = thất bại, còn lại = chưa gửi.
   * Gồm cả phiếu bán lẫn phiếu điều chỉnh (hoàn hàng), trong NGÀY HÔM NAY.
   */
  const ERR_STATES = ["error", "issue_error", "cqt_error", "validate_error"];

  function ymd(d) { return d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate()); }

  function checkTax() {
    const cfg = window.posTailwindConfig || {};
    const today = ymd(new Date());
    const fd = new FormData();
    fd.append("action", "tgs_viettel_pos_list_statuses");
    fd.append("nonce", cfg.nonce || "");
    fd.append("blog_id", String(cfg.blogId || ""));
    fd.append("age_filter", "all");
    fd.append("document_type", "all");
    fd.append("status", "all");
    fd.append("date_from", today);
    fd.append("date_to", today);
    fd.append("limit", "500");
    return fetch(cfg.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST", body: fd, credentials: "same-origin", cache: "no-store",
    })
      .then((r) => r.json())
      .then((res) => {
        if (!res || !res.success) throw new Error((res && res.data && res.data.message) || "Không kiểm tra được danh sách gửi thuế.");
        const items = Array.isArray(res.data.items) ? res.data.items : [];
        const out = { unsent: [], failed: [] };
        items.forEach((it) => {
          const st = String((it && it.invoice_state) || "").toLowerCase();
          if (st === "done" || st === "issued") return;
          const row = {
            code: String(it.local_ledger_code || ""),
            type: it.document_type === "return_adjustment" ? "Điều chỉnh (hoàn hàng)" : "Phiếu bán",
          };
          (ERR_STATES.includes(st) ? out.failed : out.unsent).push(row);
        });
        return out;
      });
  }

  function openTaxScreen() {
    const btn = Array.from(document.querySelectorAll("[data-compact-page-trigger]"))
      .find((b) => /gửi thuế/i.test(String(b.getAttribute("data-modal-title") || "")));
    if (btn) { btn.click(); return true; }
    return false;
  }

  /** Ghi "cố chốt" → server phát sự kiện Zalo (chỉ gửi nếu shop đã bật sự kiện + chọn nhóm). */
  function logForced(info) {
    const cfg = window.posTailwindConfig || {};
    const fd = new FormData();
    fd.append("action", "tgs_pos_shift_close_forced");
    fd.append("nonce", cfg.nonce || "");
    fd.append("confirm", "ok");
    fd.append("unsent", String(info.unsent.length));
    fd.append("failed", String(info.failed.length));
    fd.append("check_error", info.error || "");
    fd.append("codes", JSON.stringify(info.failed.concat(info.unsent).slice(0, 50)));
    return fetch(cfg.ajaxUrl || "/wp-admin/admin-ajax.php", { method: "POST", body: fd, credentials: "same-origin" })
      .then((r) => r.json()).catch(() => null);
  }

  const esc = (s) => String(s == null ? "" : s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));

  /** Hộp cảnh báo. Promise<boolean>: true = CỐ CHỐT (đã tích + gõ ok), false = không chốt. */
  function askForce(info) {
    return new Promise((resolve) => {
      const total = info.unsent.length + info.failed.length;
      const list = info.failed.map((r) => Object.assign({}, r, { st: "❌ Gửi lỗi", c: "#b91c1c" }))
        .concat(info.unsent.map((r) => Object.assign({}, r, { st: "⏳ Chưa gửi", c: "#92400e" })));
      const ov = document.createElement("div");
      ov.style.cssText = "position:fixed;inset:0;z-index:2147483000;background:rgba(15,23,42,.55);display:flex;align-items:flex-start;justify-content:center;padding:6vh 16px;overflow:auto;";
      ov.innerHTML =
        '<div style="background:#fff;border-radius:14px;width:min(620px,100%);box-shadow:0 24px 60px rgba(0,0,0,.35);overflow:hidden;">'
        + '<div style="padding:16px 20px;background:#fef2f2;border-bottom:1px solid #fecaca;">'
        + '<div style="font-size:17px;font-weight:800;color:#b91c1c;">⚠ Chưa chốt được ca — còn chứng từ chưa gửi thuế</div>'
        + '<div style="margin-top:6px;color:#7f1d1d;font-size:14px;">'
        + (info.error
          ? "Không kiểm tra được danh sách gửi thuế: " + esc(info.error)
          : "Hôm nay còn <b>" + total + '</b> chứng từ: <b style="color:#b91c1c;">' + info.failed.length + ' gửi lỗi</b> · <b style="color:#92400e;">' + info.unsent.length + " chưa gửi</b> (gồm phiếu bán và phiếu điều chỉnh hoàn hàng).")
        + "</div></div>"
        + '<div style="padding:14px 20px;">'
        + '<div style="font-size:14px;color:#0f172a;margin-bottom:10px;">Vào <b>Báo cáo → Kiểm tra gửi thuế</b> gửi lại cho hết rồi bấm Chốt ca lại. Không tự xử lý được thì <b>nhờ quản lý</b>.</div>'
        + (list.length
          ? '<div style="max-height:220px;overflow:auto;border:1px solid #e2e8f0;border-radius:8px;"><table style="width:100%;border-collapse:collapse;font-size:13px;">'
            + list.map((r) => '<tr style="border-bottom:1px solid #f1f5f9;"><td style="padding:6px 10px;font-weight:600;">' + esc(r.code) + '</td><td style="padding:6px 10px;color:#475569;">' + esc(r.type) + '</td><td style="padding:6px 10px;color:' + r.c + ';font-weight:700;white-space:nowrap;">' + r.st + "</td></tr>").join("")
            + "</table></div>"
          : "")
        + '<button type="button" data-sc="open" style="margin-top:12px;width:100%;padding:10px;border:none;border-radius:8px;background:#2563eb;color:#fff;font-weight:700;font-size:14px;cursor:pointer;">Mở Kiểm tra gửi thuế để gửi lại</button>'
        + '<div style="margin-top:14px;padding:12px;border:1px dashed #f59e0b;border-radius:10px;background:#fffbeb;">'
        + '<label style="display:flex;gap:8px;align-items:flex-start;cursor:pointer;font-size:13.5px;color:#78350f;">'
        + '<input type="checkbox" data-sc="force" style="margin-top:2px;width:18px;height:18px;">'
        + "<span><b>Cố chốt vì không gửi thuế được</b> — chỉ dùng khi đã thử gửi lại mà vẫn lỗi. Quản lý sẽ nhận thông báo.</span></label>"
        + '<input type="text" data-sc="ok" placeholder="Gõ ok để xác nhận" disabled autocomplete="off" style="margin-top:8px;width:100%;padding:8px 10px;border:1px solid #fcd34d;border-radius:8px;font-size:14px;box-sizing:border-box;">'
        + "</div></div>"
        + '<div style="padding:12px 20px;border-top:1px solid #e2e8f0;display:flex;gap:10px;justify-content:flex-end;">'
        + '<button type="button" data-sc="cancel" style="padding:9px 16px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;color:#334155;font-weight:600;cursor:pointer;">Để gửi lại đã</button>'
        + '<button type="button" data-sc="go" disabled style="padding:9px 16px;border:none;border-radius:8px;background:#dc2626;color:#fff;font-weight:700;cursor:pointer;opacity:.45;">Vẫn chốt ca</button>'
        + "</div></div>";
      document.body.appendChild(ov);
      const q = (k) => ov.querySelector('[data-sc="' + k + '"]');
      const done = (v) => { ov.remove(); resolve(v); };
      const sync = () => {
        const on = q("force").checked;
        q("ok").disabled = !on;
        const ready = on && q("ok").value.trim().toLowerCase() === "ok";
        q("go").disabled = !ready;
        q("go").style.opacity = ready ? "1" : ".45";
      };
      q("force").addEventListener("change", () => { sync(); if (q("force").checked) q("ok").focus(); });
      q("ok").addEventListener("input", sync);
      q("cancel").addEventListener("click", () => done(false));
      q("go").addEventListener("click", () => { if (!q("go").disabled) done(true); });
      q("open").addEventListener("click", () => {
        done(false);
        if (!openTaxScreen()) window.alert("Mở menu Báo cáo → Kiểm tra gửi thuế để gửi lại.");
      });
    });
  }

  async function run(btn) {
    if (btn && btn.dataset.busy === "1") return;
    const label = btn ? btn.querySelector(".pos-shift-close__label") : null;
    const oldText = label ? label.textContent : "";
    if (btn) { btn.dataset.busy = "1"; btn.disabled = true; }
    if (label) label.textContent = "Đang kiểm tra gửi thuế…";
    try {
      // 1) Hôm nay còn chứng từ chưa gửi / gửi lỗi → CHẶN; chỉ chốt khi "cố chốt" (tích + gõ ok).
      let info;
      try {
        info = await checkTax();
      } catch (e) {
        info = { unsent: [], failed: [], error: (e && e.message) || "lỗi mạng" };
      }
      if (info.error || info.unsent.length || info.failed.length) {
        if (btn) { btn.dataset.busy = ""; btn.disabled = false; }
        if (label) label.textContent = oldText;
        const force = await askForce(info);
        if (!force) return;
        if (btn) { btn.dataset.busy = "1"; btn.disabled = true; }
        await logForced(info);
      }
      // 2) Xuất Excel tồn kho như cũ.
      if (label) label.textContent = "Đang lấy tồn…";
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
