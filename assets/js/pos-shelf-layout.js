/**
 * Trang "Sắp xếp kệ kiểm kho" (templates/front/pos-shelf-layout.php).
 *
 * Trạng thái = danh sách kệ [{name, skus:[...]}] theo đúng thứ tự đi kiểm. Mã của shop chưa nằm
 * trong kệ nào = "chưa xếp kệ" (điện thoại tự xếp cuối, theo nhóm hàng như cũ).
 * Nguồn tên / tồn: tgs_pos_stock_report (cùng nguồn màn Kiểm hàng điện thoại).
 */
(function () {
  "use strict";
  var cfg = window.posCommonConfig || {};
  var $ = function (id) { return document.getElementById(id); };

  var products = {};      // sku -> {name, qty, group, order}
  var fileNames = {};     // sku -> tên lấy từ file Excel (mã shop chưa từng có trong sổ kho)
  var productOrder = [];  // mã của shop theo thứ tự mặc định (nhóm hàng → mã)
  var shelves = [];       // [{name, skus:[], collapsed}]
  var savedAt = "";
  var dirty = false;
  var showUnplaced = false;
  var sortables = [];

  function post(action, fields) {
    var fd = new FormData();
    fd.append("action", action);
    fd.append("nonce", cfg.nonce || "");
    Object.keys(fields || {}).forEach(function (k) { fd.append(k, fields[k]); });
    return fetch(cfg.ajaxUrl, { method: "POST", body: fd, credentials: "same-origin", cache: "no-store" })
      .then(function (r) { return r.json(); });
  }
  function fold(s) {
    return String(s || "").normalize("NFD").replace(/[̀-ͯ]/g, "").replace(/đ/g, "d").replace(/Đ/g, "D").toLowerCase().trim();
  }
  function esc(s) {
    return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  }
  function fmt(n) { return (Math.round(Number(n || 0) * 100) / 100).toLocaleString("vi-VN"); }
  function toast(msg) { window.alert(msg); }

  function placedSet() {
    var s = new Set();
    shelves.forEach(function (sh) { sh.skus.forEach(function (k) { s.add(k); }); });
    return s;
  }
  function unplaced() {
    var s = placedSet();
    return productOrder.filter(function (k) { return !s.has(k); });
  }
  function setDirty(v) { dirty = v; renderStatus(); }

  /* ── Hiển thị ─────────────────────────────────────────────────────────── */
  function renderStatus() {
    var el = $("shl-status");
    var placed = placedSet().size;
    var total = productOrder.length;
    if (!shelves.length) {
      el.className = "shl-status";
      el.innerHTML = "Shop này <b>chưa có cấu hình kệ</b> — điện thoại đang xếp theo nhóm hàng. " +
        "Bấm <b>Nhập Excel</b>, <b>Bắt đầu từ thứ tự hiện tại</b> hoặc lấy mẫu shop khác." +
        (dirty ? ' <b class="dirty">· Có thay đổi chưa lưu</b>' : "");
      return;
    }
    el.className = "shl-status" + (savedAt && !dirty ? " is-on" : "");
    el.innerHTML = "<b>" + shelves.length + "</b> kệ · <b>" + placed + "</b> mã đã xếp / " + total + " mã của shop" +
      (total - placed > 0 ? " · " + (total - placed) + " mã chưa xếp (điện thoại tự để cuối)" : "") +
      (savedAt ? " · Lưu lúc " + esc(savedAt) : "") +
      (dirty ? ' · <b class="dirty">Có thay đổi CHƯA LƯU</b>' : "");
  }

  function rowHtml(sku, stt, shelfIdx) {
    var p = products[sku];
    return '<li data-sku="' + esc(sku) + '"' + (p ? "" : ' class="is-unknown"') + ">" +
      '<span class="shl-handle" title="Kéo để đổi chỗ">≡</span>' +
      '<span class="shl-stt">' + stt + "</span>" +
      '<span class="shl-sku">' + esc(sku) + "</span>" +
      '<span class="shl-name" title="' + esc(p ? p.name : "") + '">' + (p ? esc(p.name) : esc(fileNames[sku] ? fileNames[sku] + " — " : "") + "(shop chưa từng nhập/bán mã này — điện thoại không hiện)") + "</span>" +
      '<span class="shl-qty">' + (p ? fmt(p.qty) : "") + "</span>" +
      '<span class="shl-row-tools">' +
      (shelfIdx >= 0 ? '<button type="button" class="shl-ico" data-act="split" title="Tách kệ mới bắt đầu từ dòng này">✂</button>' : "") +
      (shelves.length > (shelfIdx >= 0 ? 1 : 0) ? '<select data-act="move"><option value="">Chuyển kệ…</option></select>' : "") +
      "</span></li>";
  }

  function render() {
    sortables.forEach(function (s) { try { s.destroy(); } catch (e) {} });
    sortables = [];
    var box = $("shl-shelves");
    var html = "";
    var stt = 0;
    if (!shelves.length) {
      html += '<div class="shl-card shl-empty">Chưa có kệ nào.<br>Nhập file Excel, hoặc bấm <b>Bắt đầu từ thứ tự hiện tại</b> để có sẵn danh sách theo nhóm hàng rồi chỉnh lại.</div>';
    }
    shelves.forEach(function (sh, i) {
      html += '<div class="shl-shelf' + (sh.collapsed ? " is-collapsed" : "") + '" data-shelf="' + i + '">' +
        '<div class="shl-shelf__head">' +
        '<span class="shl-handle shl-shelf-handle" title="Kéo để đổi thứ tự kệ">≡</span>' +
        '<input type="text" data-act="name" value="' + esc(sh.name) + '" maxlength="60">' +
        '<span class="shl-shelf__count">' + sh.skus.length + " mã</span>" +
        '<span class="shl-shelf__tools">' +
        '<button type="button" class="shl-ico" data-act="up" title="Đưa kệ lên">▲</button>' +
        '<button type="button" class="shl-ico" data-act="down" title="Đưa kệ xuống">▼</button>' +
        '<button type="button" class="shl-ico" data-act="toggle">' + (sh.collapsed ? "Mở" : "Thu gọn") + "</button>" +
        '<button type="button" class="shl-ico" data-act="del" title="Xoá kệ (mã về chưa xếp)">✕</button>' +
        "</span></div>" +
        '<ul class="shl-list" data-list="' + i + '">' +
        sh.skus.map(function (k) { stt++; return rowHtml(k, stt, i); }).join("") +
        "</ul></div>";
    });
    var un = unplaced();
    if (shelves.length && un.length) {
      html += '<div class="shl-shelf shl-unplaced' + (showUnplaced ? "" : " is-collapsed") + '" data-shelf="u">' +
        '<div class="shl-shelf__head"><b>Mã chưa xếp kệ (' + un.length + ")</b>" +
        '<span class="shl-shelf__count">điện thoại tự để cuối, theo nhóm hàng — kéo vào kệ nếu muốn</span>' +
        '<span class="shl-shelf__tools"><button type="button" class="shl-ico" data-act="toggle-u">' + (showUnplaced ? "Thu gọn" : "Mở") + "</button></span></div>" +
        '<ul class="shl-list" data-list="u">' + (showUnplaced ? un.map(function (k) { return rowHtml(k, "", -1); }).join("") : "") + "</ul></div>";
    }
    box.innerHTML = html;
    renderStatus();
    applySearch();

    if (window.Sortable) {
      box.querySelectorAll(".shl-list").forEach(function (ul) {
        sortables.push(new Sortable(ul, {
          group: "shl", handle: ".shl-handle", animation: 120, forceFallback: false,
          onEnd: function () { syncFromDom(); },
        }));
      });
      sortables.push(new Sortable(box, {
        handle: ".shl-shelf-handle", draggable: ".shl-shelf:not(.shl-unplaced)", animation: 120,
        onEnd: function () { syncFromDom(); },
      }));
    }
  }

  /** Sau khi kéo thả: đọc lại thứ tự kệ + mã từ màn hình */
  function syncFromDom() {
    var next = [];
    $("shl-shelves").querySelectorAll(".shl-shelf").forEach(function (div) {
      var idx = div.getAttribute("data-shelf");
      if (idx === "u") return;
      var old = shelves[Number(idx)];
      var skus = [];
      div.querySelectorAll("li[data-sku]").forEach(function (li) { skus.push(li.getAttribute("data-sku")); });
      next.push({ name: old.name, skus: skus, collapsed: old.collapsed });
    });
    shelves = next;
    setDirty(true);
    render();
  }

  function applySearch() {
    var q = fold($("shl-search").value);
    var first = null;
    $("shl-shelves").querySelectorAll("li[data-sku]").forEach(function (li) {
      var sku = li.getAttribute("data-sku");
      var p = products[sku];
      var hit = !!q && fold(sku + " " + (p ? p.name : "")).indexOf(q) !== -1;
      li.classList.toggle("is-hit", hit);
      if (hit && !first) first = li;
    });
    if (first) first.scrollIntoView({ block: "center", behavior: "smooth" });
  }

  /* ── Thao tác ─────────────────────────────────────────────────────────── */
  $("shl-shelves").addEventListener("click", function (e) {
    var btn = e.target.closest("[data-act]");
    if (!btn || btn.tagName === "SELECT" || btn.tagName === "INPUT") return;
    var act = btn.getAttribute("data-act");
    var shelfDiv = btn.closest(".shl-shelf");
    var i = shelfDiv ? Number(shelfDiv.getAttribute("data-shelf")) : -1;
    if (act === "toggle-u") { showUnplaced = !showUnplaced; render(); return; }
    if (act === "toggle") { shelves[i].collapsed = !shelves[i].collapsed; render(); return; }
    if (act === "up" && i > 0) { var t = shelves[i - 1]; shelves[i - 1] = shelves[i]; shelves[i] = t; setDirty(true); render(); return; }
    if (act === "down" && i < shelves.length - 1) { var t2 = shelves[i + 1]; shelves[i + 1] = shelves[i]; shelves[i] = t2; setDirty(true); render(); return; }
    if (act === "del") {
      if (!window.confirm('Xoá kệ "' + shelves[i].name + '"? Các mã trong kệ chuyển về "chưa xếp kệ".')) return;
      shelves.splice(i, 1); setDirty(true); render(); return;
    }
    if (act === "split") {
      var sku = btn.closest("li").getAttribute("data-sku");
      var pos = shelves[i].skus.indexOf(sku);
      if (pos <= 0) { toast("Đây đã là mã đầu kệ."); return; }
      var name = window.prompt("Tên kệ mới (bắt đầu từ mã " + sku + "):", "Kệ " + (shelves.length + 1));
      if (name === null) return;
      var rest = shelves[i].skus.splice(pos);
      shelves.splice(i + 1, 0, { name: name.trim() || ("Kệ " + (shelves.length + 1)), skus: rest });
      setDirty(true); render();
    }
  });
  // Danh sách kệ trong ô "Chuyển kệ…" chỉ dựng khi bấm vào (vài nghìn dòng × vài chục kệ thì quá nặng)
  $("shl-shelves").addEventListener("focusin", function (e) {
    var el = e.target;
    if (el.getAttribute("data-act") !== "move" || el.options.length > 1) return;
    var cur = el.closest(".shl-shelf").getAttribute("data-shelf");
    shelves.forEach(function (sh, i) {
      if (String(i) === cur) return;
      var o = document.createElement("option");
      o.value = String(i); o.textContent = "→ " + sh.name;
      el.appendChild(o);
    });
  });
  $("shl-shelves").addEventListener("change", function (e) {
    var el = e.target;
    var act = el.getAttribute("data-act");
    var shelfDiv = el.closest(".shl-shelf");
    var idx = shelfDiv ? shelfDiv.getAttribute("data-shelf") : null;
    if (act === "name" && idx !== "u") { shelves[Number(idx)].name = el.value.trim() || shelves[Number(idx)].name; setDirty(true); render(); return; }
    if (act === "move" && el.value !== "") {
      var sku = el.closest("li").getAttribute("data-sku");
      if (idx !== "u") { var from = shelves[Number(idx)].skus; from.splice(from.indexOf(sku), 1); }
      shelves[Number(el.value)].skus.push(sku);
      setDirty(true); render();
    }
  });
  var searchTimer = null;
  $("shl-search").addEventListener("input", function () { clearTimeout(searchTimer); searchTimer = setTimeout(applySearch, 250); });

  $("shl-add").addEventListener("click", function () {
    var name = window.prompt("Tên kệ mới:", "Kệ " + (shelves.length + 1));
    if (name === null) return;
    shelves.push({ name: name.trim() || ("Kệ " + (shelves.length + 1)), skus: [] });
    setDirty(true); render();
  });

  function confirmReplace() {
    return !shelves.length || window.confirm("Thay toàn bộ danh sách đang sửa bằng dữ liệu mới? (Chưa lưu thì chưa ảnh hưởng điện thoại.)");
  }

  /** Có sẵn danh sách theo nhóm hàng (mỗi nhóm = 1 kệ) để shop chỉnh lại, khỏi làm Excel từ đầu */
  $("shl-start").addEventListener("click", function () {
    if (!confirmReplace()) return;
    var map = {};
    var list = [];
    productOrder.forEach(function (k) {
      var g = products[k].group || "Chưa phân nhóm";
      if (!map[g]) { map[g] = { name: g.slice(0, 60), skus: [] }; list.push(map[g]); }
      map[g].skus.push(k);
    });
    list.forEach(function (sh) { sh.collapsed = true; });
    shelves = list;
    setDirty(true); render();
  });

  /* ── Excel ────────────────────────────────────────────────────────────── */
  $("shl-template").addEventListener("click", function () {
    if (!window.XLSX) { toast("Thư viện Excel chưa tải xong, thử lại sau vài giây."); return; }
    var rows = [["Mã hàng", "Tên hàng", "Kệ"]];
    shelves.forEach(function (sh) {
      sh.skus.forEach(function (k) { rows.push([k, products[k] ? products[k].name : "", sh.name]); });
    });
    unplaced().forEach(function (k) { rows.push([k, products[k].name, ""]); });
    var ws = XLSX.utils.aoa_to_sheet(rows);
    ws["!cols"] = [{ wch: 16 }, { wch: 50 }, { wch: 20 }];
    // Mã hàng giữ dạng chữ (không mất số 0 đầu)
    for (var r = 1; r < rows.length; r++) {
      var c = ws[XLSX.utils.encode_cell({ r: r, c: 0 })];
      if (c) { c.t = "s"; c.z = "@"; }
    }
    var wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, "Thu tu kiem");
    XLSX.writeFile(wb, "sap-xep-ke-kiem-kho.xlsx");
  });

  $("shl-import").addEventListener("click", function () { $("shl-file").value = ""; $("shl-file").click(); });
  $("shl-file").addEventListener("change", function () {
    var f = this.files && this.files[0];
    if (!f) return;
    if (!window.XLSX) { toast("Thư viện Excel chưa tải xong, thử lại sau vài giây."); return; }
    f.arrayBuffer().then(function (buf) {
      var wb = XLSX.read(buf, { type: "array" });
      var sheet = wb.Sheets[wb.SheetNames[0]];
      var m = XLSX.utils.sheet_to_json(sheet, { header: 1, raw: false, defval: "" });
      // Tìm dòng tiêu đề có "Mã hàng"
      var hr = -1, cSku = -1, cShelf = -1;
      for (var r = 0; r < Math.min(m.length, 20) && hr < 0; r++) {
        for (var c = 0; c < m[r].length; c++) {
          var h = fold(m[r][c]);
          if (h === "ma hang" || h === "ma" || h === "sku" || h === "ma sp" || h === "ma san pham") { hr = r; cSku = c; }
        }
      }
      if (hr < 0) { toast('Không thấy cột "Mã hàng" ở dòng tiêu đề. Dùng file mẫu để nhập cho đúng.'); return; }
      var cName = -1;
      m[hr].forEach(function (v, c) {
        var h = fold(v);
        if (h === "ke" || h === "ten ke" || h === "vi tri") cShelf = c;
        if (h === "ten hang" || h === "ten" || h === "ten sp" || h === "ten san pham") cName = c;
      });

      var list = [], byName = {}, seen = new Set(), cur = cShelf >= 0 ? "" : "Thứ tự kiểm", dup = 0, unknown = 0;
      for (var i = hr + 1; i < m.length; i++) {
        var sku = String(m[i][cSku] || "").trim();
        if (cShelf >= 0 && String(m[i][cShelf] || "").trim()) cur = String(m[i][cShelf]).trim().slice(0, 60);
        if (!sku) continue;
        if (seen.has(sku)) { dup++; continue; }
        seen.add(sku);
        if (!products[sku]) {
          unknown++;
          if (cName >= 0 && String(m[i][cName] || "").trim()) fileNames[sku] = String(m[i][cName]).trim();
        }
        var name = cur || "Kệ 1";
        if (!byName[name]) { byName[name] = { name: name, skus: [] }; list.push(byName[name]); }
        byName[name].skus.push(sku);
      }
      if (!seen.size) { toast("File không có mã hàng nào."); return; }
      if (!confirmReplace()) return;
      shelves = list;
      setDirty(true); render();
      toast("Đã nhập " + seen.size + " mã vào " + list.length + " kệ." +
        (dup ? "\n• Bỏ " + dup + " dòng trùng mã." : "") +
        (unknown ? "\n• " + unknown + " mã shop chưa từng nhập/bán (chữ xám) — điện thoại không hiện, giữ để sau này có hàng là tự đúng chỗ." : "") +
        "\nKiểm tra lại rồi bấm LƯU CẤU HÌNH.");
    }).catch(function (e) { toast("Không đọc được file: " + (e && e.message ? e.message : e)); });
  });

  /* ── Tham khảo shop khác ──────────────────────────────────────────────── */
  function loadSources() {
    post("tgs_pos_shelf_layout_sources", {}).then(function (res) {
      var list = (res && res.success && res.data.sources) || [];
      if (!list.length) return;
      $("shl-ref-select").innerHTML = list.map(function (s) {
        return '<option value="' + s.blog_id + '">' + esc(s.name) + " — " + s.count + " mã / " + s.shelves + " kệ</option>";
      }).join("");
      $("shl-ref").style.display = "";
    }).catch(function () {});
  }
  $("shl-ref-load").addEventListener("click", function () {
    var bid = $("shl-ref-select").value;
    if (!bid) return;
    post("tgs_pos_shelf_layout_from", { blog_id: bid }).then(function (res) {
      if (!res || !res.success) { toast((res && res.data && res.data.message) || "Không lấy được mẫu."); return; }
      if (!confirmReplace()) return;
      shelves = res.data.shelves.map(function (sh) { return { name: sh.name, skus: sh.skus.slice(), collapsed: true }; });
      setDirty(true); render();
      var miss = 0; placedSet().forEach(function (k) { if (!products[k]) miss++; });
      toast("Đã lấy mẫu của " + (res.data.shop || "shop kia") + "." +
        (miss ? "\n• " + miss + " mã shop mình chưa từng nhập/bán (chữ xám) — điện thoại không hiện, để nguyên cũng được." : "") +
        "\nMã shop mình có mà mẫu không có sẽ nằm ở \"Mã chưa xếp kệ\". Chỉnh xong bấm LƯU CẤU HÌNH.");
    });
  });

  /* ── Lưu / xoá ────────────────────────────────────────────────────────── */
  function save(list, msgOk) {
    $("shl-save").disabled = true;
    return post("tgs_pos_shelf_layout_save", {
      shelves: JSON.stringify(list.map(function (sh) { return { name: sh.name, skus: sh.skus }; })),
    }).then(function (res) {
      if (!res || !res.success) throw new Error((res && res.data && res.data.message) || "Không lưu được.");
      savedAt = res.data.updated_at || "";
      shelves = res.data.shelves.map(function (sh, i) {
        return { name: sh.name, skus: sh.skus, collapsed: shelves[i] ? shelves[i].collapsed : false };
      });
      setDirty(false); render();
      toast(msgOk || res.data.message);
    }).catch(function (e) { toast(e.message); })
      .then(function () { $("shl-save").disabled = false; });
  }
  $("shl-save").addEventListener("click", function () {
    if (!shelves.some(function (sh) { return sh.skus.length; })) { toast("Chưa có mã nào trong kệ để lưu."); return; }
    save(shelves);
  });
  $("shl-clear").addEventListener("click", function () {
    if (!window.confirm("Xoá cấu hình kệ của shop? Điện thoại sẽ quay về xếp theo nhóm hàng như cũ.")) return;
    shelves = [];
    save([], "Đã xoá cấu hình kệ.");
  });
  window.addEventListener("beforeunload", function (e) { if (dirty) { e.preventDefault(); e.returnValue = ""; } });

  /* ── Nạp dữ liệu ──────────────────────────────────────────────────────── */
  Promise.all([post("tgs_pos_stock_report", {}), post("tgs_pos_shelf_layout_get", {})])
    .then(function (r) {
      var rep = r[0], lay = r[1];
      if (!rep || !rep.success) throw new Error((rep && rep.data && rep.data.message) || "Không tải được danh mục hàng.");
      var rows = rep.data.rows || [];
      rows.sort(function (a, b) {
        var ga = Number(a.strategic_sort_order), gb = Number(b.strategic_sort_order);
        var oa = isFinite(ga) ? ga : 9e15, ob = isFinite(gb) ? gb : 9e15;
        return oa !== ob ? oa - ob : String(a.sku).localeCompare(String(b.sku));
      });
      rows.forEach(function (row) {
        var sku = String(row.sku);
        products[sku] = {
          name: row.name || "",
          qty: row.qty,
          group: (Array.isArray(row.strategic_groups) && row.strategic_groups[0]) || "Chưa phân nhóm",
        };
        productOrder.push(sku);
      });
      if (lay && lay.success) {
        shelves = (lay.data.shelves || []).map(function (sh) { return { name: sh.name, skus: sh.skus, collapsed: false }; });
        savedAt = lay.data.updated_at || "";
      }
      render();
      loadSources();
    })
    .catch(function (e) { $("shl-status").textContent = e.message || "Không tải được dữ liệu."; });
})();
