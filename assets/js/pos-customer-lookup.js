/**
 * TRA CỨU LỊCH SỬ TOÀN QUỐC — màn tiện ích.
 *
 * Bốn vùng, theo đúng thứ tự người bán hỏi:
 *   gõ SĐT/tên → KHÁCH NÀO → MUA Ở SHOP NÀO → ĐƠN NÀO → ĐƠN GỒM GÌ
 *
 * Ba endpoint dùng lại y nguyên của màn bán hàng — không có đường đọc riêng cho
 * trang này, vì hai đường đọc là hai lần sửa mỗi khi nghiệp vụ đổi:
 *   tgs_pos_global_customer_lookup       — số/tên này là khách nào
 *   tgs_pos_global_customer_shop_orders  — ở shop đó mua đơn nào (blog_id = 0 → tất cả)
 *   tgs_pos_global_customer_order_detail — đơn đó gồm gì (số gốc từ shop bán)
 *
 * Xem tgs_shop_management/docs/lich-su-mua-hang-toan-he-thong.md
 */
(function () {
  "use strict";

  var cfg = window.posCustomerLookupConfig || {};
  var state = {
    result: null,          // payload của lookup
    phone: "",             // khách đang xem
    blogId: null,          // shop đang xem — 0 nghĩa là tất cả shop
    orders: [],
    detailLedgerId: null,
    lookupRequestId: 0,
    customerRequestId: 0,
    shopRequestId: 0,
    detailRequestId: 0
  };

  function $(id) { return document.getElementById(id); }

  function focusLookupInput() {
    var input = $("lookup-input");
    if (!input) return;
    input.focus();
  }

  function setText(id, value) {
    var node = $(id);
    if (node) node.textContent = value == null || value === "" ? "-" : String(value);
  }

  function money(value) {
    var n = Math.round(Number(value) || 0);
    return n.toLocaleString("vi-VN") + "đ";
  }

  /** "2026-08-25 15:08:03" → "15:08 25/08/2026" */
  function dateTime(value) {
    var m = String(value || "").match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/);
    if (!m) return String(value || "");
    return m[4] ? m[4] + ":" + m[5] + " " + m[3] + "/" + m[2] + "/" + m[1]
                : m[3] + "/" + m[2] + "/" + m[1];
  }

  function esc(value) {
    return String(value == null ? "" : value)
      .replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  function post(action, params) {
    var body = new FormData();
    body.append("action", action);
    body.append("nonce", cfg.nonce || "");
    Object.keys(params || {}).forEach(function (k) { body.append(k, params[k]); });

    return fetch(cfg.ajaxUrl || "/wp-admin/admin-ajax.php", { method: "POST", body: body })
      .then(function (r) { return r.json(); });
  }

  function showMessage(text, tone) {
    var box = $("lookup-message");
    box.textContent = text;
    box.className = "mt-2 rounded-xl border px-4 py-3 text-sm " + (
      tone === "error" ? "border-rose-200 bg-rose-50 text-rose-700"
                       : "border-slate-200 bg-slate-50 text-slate-600"
    );
    box.classList.remove("hidden");
  }

  function hideMessage() { $("lookup-message").classList.add("hidden"); }

  function finishOnboarding() {
    var page = $("pos-customer-lookup");
    if (page) page.classList.remove("is-onboarding");

    // Ẩn trực tiếp để không còn lớp chặn kể cả khi CSS/iframe giữ lại class cũ.
    var overlay = $("lookup-onboarding-overlay");
    if (overlay) {
      overlay.hidden = true;
      overlay.style.display = "none";
      overlay.style.pointerEvents = "none";
    }
  }

  /** Bảng do JS dựng lại → gọi smart-grid gắn/đo lại cột. */
  function refreshGrids() {
    if (typeof window.tgsPosSmartGridInit === "function") {
      window.tgsPosSmartGridInit(document);
    }
    window.dispatchEvent(new Event("resize"));
  }

  function emptyRow(colspan, text) {
    return '<tr><td colspan="' + colspan + '" class="pos-grid-empty">' + esc(text) + "</td></tr>";
  }

  /* ═══════════════════════════════════════════════════════════════════════
   * 1. TRA CỨU
   * ═══════════════════════════════════════════════════════════════════════ */

  function lookup(query) {
    var q = String(query || "").trim();
    var requestId = ++state.lookupRequestId;
    if (!q) return;

    finishOnboarding();

    hideMessage();
    showMessage("Đang tra cứu...", "info");

    post("tgs_pos_global_customer_lookup", { phone: q }).then(function (res) {
      if (requestId !== state.lookupRequestId) return;

      if (!res || !res.success) {
        showMessage((res && res.data && res.data.message) || "Không tra cứu được.", "error");
        $("lookup-result").classList.add("hidden");
        return;
      }

      var data = res.data || {};

      if (!data.found || !(data.customers || []).length) {
        $("lookup-result").classList.add("hidden");
        showMessage(
          data.reason === "query_too_short"
            ? "Gõ đủ số điện thoại, hoặc ít nhất 3 ký tự của tên, để tra toàn hệ thống."
            : "Không tìm thấy khách nào khớp \"" + q + "\" trong hệ thống.",
          "info"
        );
        return;
      }

      hideMessage();
      state.result = data;
      $("lookup-result").classList.remove("hidden");

      renderCustomers();
      selectCustomer(data.customers[0].phone);
    }).catch(function () {
      showMessage("Không tra cứu được — thử lại giúp.", "error");
    });
  }

  /* ═══════════════════════════════════════════════════════════════════════
   * 2. KHÁCH NÀO
   * ═══════════════════════════════════════════════════════════════════════ */

  function renderCustomers() {
    var list = (state.result && state.result.customers) || [];
    var truncated = state.result && state.result.truncated;

    /*
     * Dải chip chỉ có nghĩa khi trúng NHIỀU người. Trúng đúng một khách thì tên
     * đã nằm ngay trên thẻ hồ sơ — bày thêm một chip lặp lại chính nó chỉ tốn
     * một hàng trên màn.
     */
    $("lookup-people").classList.toggle("is-visible", list.length > 1);

    $("lookup-customer-count").textContent =
      list.length + " khách khớp" + (truncated ? " (còn nữa — gõ thêm cho gọn)" : "");

    $("lookup-customers").innerHTML = list.map(function (c) {
      return '<button type="button" class="lookup-person rounded-full border border-slate-300 bg-white px-3 py-1.5 text-sm font-semibold text-slate-700"'
        + ' data-phone="' + esc(c.phone) + '">'
        + esc(c.name || "Chưa có tên")
        + ' <span class="font-normal opacity-70">' + esc(c.phone) + "</span>"
        + "</button>";
    }).join("");
  }

  function activeCustomer() {
    var list = (state.result && state.result.customers) || [];
    for (var i = 0; i < list.length; i++) {
      if (list[i].phone === state.phone) return list[i];
    }
    return list[0] || null;
  }

  function selectCustomer(phone) {
    ++state.customerRequestId;
    state.phone = String(phone || "");
    state.detailLedgerId = null;
    state.detailRequestId++;

    var c = activeCustomer();
    if (!c) return;

    // Đánh dấu chip đang chọn
    Array.prototype.forEach.call(document.querySelectorAll(".lookup-person"), function (btn) {
      var on = btn.dataset.phone === c.phone;
      btn.classList.toggle("bg-blue-600", on);
      btn.classList.toggle("text-white", on);
      btn.classList.toggle("border-blue-600", on);
      btn.classList.toggle("bg-white", !on);
      btn.classList.toggle("text-slate-700", !on);
    });

    setText("lookup-name", c.name || "Khách hàng");
    setText("lookup-phone", c.phone);
    setText("lookup-address", c.address);
    setText("lookup-email", c.email);
    setText("lookup-tax-code", c.tax_code);
    setText("lookup-baby-birthdate", c.baby_birthdate ? dateTime(c.baby_birthdate) : "");
    setText("lookup-shop-count", Number(c.shop_count || 0).toLocaleString("vi-VN"));
    setText("lookup-order-count", Number(c.order_count || 0).toLocaleString("vi-VN"));
    setText("lookup-total-spent", money(c.total_spent));
    setText("lookup-last-purchased", c.last_purchased_at ? dateTime(c.last_purchased_at) : "");

    $("lookup-all-shops-count").textContent = (c.order_count || 0) + " đơn";

    renderShops();
    renderItems([]);

    /*
     * Mua từ 2 shop trở lên thì vào thẳng BẢNG GỘP: câu hỏi đầu tiên luôn là
     * "lần gần nhất khách mua gì", không phải "ở shop A khách mua gì".
     */
    var shops = c.shops || [];
    selectShop(shops.length > 1 ? 0 : (shops[0] ? shops[0].blog_id : 0));
  }

  /* ═══════════════════════════════════════════════════════════════════════
   * 3. MUA Ở SHOP NÀO
   * ═══════════════════════════════════════════════════════════════════════ */

  function renderShops() {
    var c = activeCustomer();
    var shops = (c && c.shops) || [];

    $("lookup-shops-list").innerHTML = shops.length
      ? shops.map(function (s) {
          return '<button type="button" class="lookup-shop lookup-shop-card" data-blog="' + Number(s.blog_id) + '">'
            + '<span class="lookup-shop-card__name">' + esc(s.shop_name || "Shop")
            + (s.is_current_shop
                ? ' <span class="rounded bg-blue-100 px-1 text-xs font-bold text-blue-700">shop này</span>'
                : "")
            + '</span>'
            + '<span class="lookup-shop-card__meta">'
            + '<span>' + Number(s.order_count || 0).toLocaleString("vi-VN") + " đơn</span>"
            + '<span class="lookup-shop-card__money">' + money(s.total_spent) + "</span>"
            + "</span>"
            + "</button>";
        }).join("")
      : '<p class="m-0 rounded-lg border border-dashed border-slate-300 px-3 py-4 text-center text-sm text-slate-500">Chưa có shop nào.</p>';
  }

  function selectShop(blogId) {
    var id = Number(blogId);
    if (!isFinite(id) || id < 0) return;

    var customerRequestId = state.customerRequestId;
    var shopRequestId = ++state.shopRequestId;
    state.blogId = id;
    state.detailLedgerId = null;
    state.detailRequestId++;
    renderItems([]);

    // Đánh dấu dòng shop / nút "Tất cả shop" đang chọn
    $("lookup-all-shops").classList.toggle("is-selected", id === 0);
    Array.prototype.forEach.call(document.querySelectorAll(".lookup-shop"), function (tr) {
      tr.classList.toggle("is-selected", Number(tr.dataset.blog) === id && id !== 0);
    });

    var c = activeCustomer();
    var shop = ((c && c.shops) || []).filter(function (s) { return Number(s.blog_id) === id; })[0];
    $("lookup-orders-title").textContent = id === 0
      ? "Đơn của khách — tất cả shop"
      : "Đơn của khách — " + ((shop && shop.shop_name) || "shop");

    $("lookup-orders-body").innerHTML = emptyRow(5, "Đang tải đơn...");

    post("tgs_pos_global_customer_shop_orders", {
      phone: state.phone,
      blog_id: id,
      // Gộp mọi shop thì một khách có thể ra hàng trăm đơn
      limit: id === 0 ? 300 : 50
    }).then(function (res) {
      // Người dùng bấm shop/khách khác trong lúc chờ → bỏ kết quả đã cũ
      if (state.blogId !== id
        || customerRequestId !== state.customerRequestId
        || shopRequestId !== state.shopRequestId) return;

      if (!res || !res.success) {
        state.orders = [];
        $("lookup-orders-body").innerHTML = emptyRow(
          5,
          (res && res.data && res.data.message) || "Không đọc được đơn của shop này."
        );
        showMessage((res && res.data && res.data.message) || "Không đọc được đơn của shop này.", "error");
        return;
      }

      hideMessage();
      state.orders = (res.data && res.data.orders) || [];
      renderOrders();
    }).catch(function () {
      if (state.blogId !== id
        || customerRequestId !== state.customerRequestId
        || shopRequestId !== state.shopRequestId) return;
      state.orders = [];
      $("lookup-orders-body").innerHTML = emptyRow(5, "Không đọc được đơn của shop này.");
      showMessage("Không đọc được đơn của shop này.", "error");
    });
  }

  /* ═══════════════════════════════════════════════════════════════════════
   * 4. ĐƠN NÀO
   * ═══════════════════════════════════════════════════════════════════════ */

  function renderOrders() {
    $("lookup-orders-body").innerHTML = state.orders.length
      ? state.orders.map(function (o) {
          return '<tr class="lookup-order cursor-pointer" data-ledger="' + Number(o.local_ledger_id)
            + '" data-blog="' + Number(o.blog_id) + '">'
            + "<td>" + esc(o.shop_name) + "</td>"
            + "<td>" + esc(o.code || "#" + o.local_ledger_id) + "</td>"
            + "<td>" + esc(dateTime(o.purchased_at)) + "</td>"
            + '<td class="pos-grid-number">' + Number(o.item_count || 0) + "</td>"
            + '<td class="pos-grid-money">' + money(o.total) + "</td>"
            + "</tr>";
        }).join("")
      : emptyRow(5, "Chưa có đơn nào để hiện.");

    refreshGrids();
  }

  /* ═══════════════════════════════════════════════════════════════════════
   * 5. ĐƠN GỒM GÌ
   * ═══════════════════════════════════════════════════════════════════════ */

  function openOrder(blogId, ledgerId) {
    var detailRequestId = ++state.detailRequestId;
    var selectedBlogId = Number(blogId);
    state.detailLedgerId = Number(ledgerId);

    Array.prototype.forEach.call(document.querySelectorAll(".lookup-order"), function (tr) {
      tr.classList.toggle("bg-blue-50", Number(tr.dataset.ledger) === state.detailLedgerId);
    });

    var order = state.orders.filter(function (o) {
      return Number(o.local_ledger_id) === Number(ledgerId);
    })[0] || {};

    $("lookup-detail-title").textContent = "Chi tiết đơn " + (order.code || "#" + ledgerId);
    $("lookup-items-body").innerHTML = emptyRow(5, "Đang đọc đơn từ shop nguồn...");
    $("lookup-snapshot-warn").classList.add("hidden");
    $("lookup-detail-modal").classList.remove("hidden");
    $("lookup-detail-modal").classList.add("is-open");

    post("tgs_pos_global_customer_order_detail", {
      blog_id: selectedBlogId,
      local_ledger_id: Number(ledgerId)
    }).then(function (res) {
      if (detailRequestId !== state.detailRequestId
        || state.detailLedgerId !== Number(ledgerId)
        || state.blogId !== selectedBlogId) return;

      if (res && res.success) {
        renderItems((res.data && res.data.items) || []);
        return;
      }

      /*
       * Đọc hụt đơn gốc thì rơi về bản chụp, KHÔNG để màn trống. Bản chụp có mã
       * hàng và số lượng — đủ để nhân viên nói chuyện với khách.
       */
      $("lookup-snapshot-warn").classList.remove("hidden");
      renderItems(order.items || []);
    }).catch(function () {
      if (detailRequestId !== state.detailRequestId
        || state.detailLedgerId !== Number(ledgerId)
        || state.blogId !== selectedBlogId) return;
      $("lookup-snapshot-warn").classList.remove("hidden");
      renderItems(order.items || []);
    });
  }

  function renderItems(items) {
    $("lookup-items-body").innerHTML = (items && items.length)
      ? items.map(function (i) {
          return "<tr>"
            + "<td>" + esc(i.sku || "") + "</td>"
            + "<td>" + esc(i.name || i.sku || "")
            + (i.is_gift ? ' <span class="rounded bg-emerald-100 px-1 text-xs font-bold text-emerald-700">Quà tặng</span>' : "")
            + "</td>"
            + '<td class="pos-grid-number">' + Number(i.qty || 0) + "</td>"
            + "<td>" + esc(i.unit || "") + "</td>"
            + '<td class="pos-grid-money">' + money(i.amount) + "</td>"
            + "</tr>";
        }).join("")
      : emptyRow(5, "Bấm vào một đơn ở trên để xem khách đã mua gì.");

    refreshGrids();
  }

  function closeOrderDetail() {
    state.detailRequestId++;
    state.detailLedgerId = null;
    $("lookup-detail-modal").classList.add("hidden");
    $("lookup-detail-modal").classList.remove("is-open");
  }

  /* ═══════════════════════════════════════════════════════════════════════
   * BÁN TIẾP
   * ═══════════════════════════════════════════════════════════════════════ */

  /**
   * Trang này chạy trong iframe của màn bán hàng.
   *
   * Bắn postMessage `tgs_pos_sell_next` — đúng cửa mà trang Đơn hàng đang dùng,
   * POS bên ngoài đã có sẵn người nghe. Không thò tay vào window.parent: cùng
   * origin nên vẫn chạy được, nhưng postMessage có một cửa vào duy nhất và
   * không phụ thuộc tên biến bên trong POS.
   *
   * Mở ở tab riêng (không có iframe cha) thì báo cho người dùng biết, chứ đừng
   * im lặng không làm gì.
   */
  function sellNext() {
    var c = activeCustomer();
    if (!c || !c.phone) return;

    if (window.parent === window) {
      showMessage(
        "Đang mở ở tab riêng nên chưa nạp được vào hoá đơn. Mở màn này từ trong màn bán hàng để dùng nút này.",
        "info"
      );
      return;
    }

    window.parent.postMessage({
      type: "tgs_pos_sell_next",
      customer: { phone: c.phone, name: c.name || "" }
    }, window.location.origin);
  }

  /* ═══════════════════════════════════════════════════════════════════════
   * NỐI DÂY
   * ═══════════════════════════════════════════════════════════════════════ */

  document.addEventListener("click", function (event) {
    var person = event.target.closest(".lookup-person");
    if (person) { selectCustomer(person.dataset.phone); return; }

    if (event.target.closest("#lookup-all-shops")) { selectShop(0); return; }

    var shopRow = event.target.closest(".lookup-shop");
    if (shopRow) { selectShop(shopRow.dataset.blog); return; }

    var orderRow = event.target.closest(".lookup-order");
    if (orderRow) { openOrder(orderRow.dataset.blog, orderRow.dataset.ledger); return; }

    if (event.target.closest("#lookup-detail-close")
      || event.target.id === "lookup-detail-modal") {
      closeOrderDetail();
      return;
    }

    if (event.target.closest("#lookup-btn")) { lookup($("lookup-input").value); return; }
    if (event.target.closest("#lookup-sell-next")) { sellNext(); return; }

    if (event.target.closest("#lookup-reset")) {
      $("lookup-input").value = "";
      $("lookup-result").classList.add("hidden");
      hideMessage();
      $("lookup-input").focus();
    }
  });

  $("lookup-input").addEventListener("keydown", function (event) {
    if (event.key === "Enter") {
      event.preventDefault();
      lookup(this.value);
    }
  });

  document.addEventListener("keydown", function (event) {
    if (event.key === "Escape" && $("lookup-detail-modal").classList.contains("is-open")) {
      closeOrderDetail();
    }
  });

  // Mở từ màn bán hàng thì SĐT/tên đã gõ được truyền sang, tra luôn cho đỡ gõ lại
  if (cfg.initialQuery) {
    $("lookup-input").value = cfg.initialQuery;
    lookup(cfg.initialQuery);
  }

  // autofocus không luôn hoạt động khi trang được nạp trong iframe/modal.
  window.setTimeout(focusLookupInput, 0);
})();
