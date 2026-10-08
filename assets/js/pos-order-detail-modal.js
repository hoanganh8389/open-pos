(function () {
  "use strict";

  function escapeHtml(value) {
    return String(value == null ? "" : value)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#039;");
  }

  function renderRelated(detail) {
    const box = document.getElementById("order-detail-related");
    if (!box) return;

    const child = detail && detail.promo_split ? detail.promo_split : null;
    const parent = detail && detail.parent_sale ? detail.parent_sale : null;
    if (!child && !parent) {
      box.classList.add("hidden");
      box.innerHTML = "";
      return;
    }

    const messages = [];
    if (child) {
      messages.push(
        '<div><span class="font-bold">Đơn này có phiếu khuyến mãi tách riêng:</span> ' +
        '<span class="font-mono font-semibold">' + escapeHtml(child.sale_code || "") + "</span>" +
        " — hoàn hàng thì nhớ xem cả phiếu đó.</div>",
      );
    }
    if (parent) {
      messages.push(
        '<div><span class="font-bold">Đây là phiếu khuyến mãi (mã Z).</span> Phiếu bán gốc là ' +
        '<span class="font-mono font-semibold">' + escapeHtml(parent.sale_code || "") + "</span>.</div>",
      );
    }

    box.innerHTML = messages.join("");
    box.classList.remove("hidden");
  }

  function formatNumber(value) {
    return Number(value || 0).toLocaleString("vi-VN");
  }

  function money(value) {
    return formatNumber(value) + " đ";
  }

  function formatDateTime(value) {
    if (window.posFormatDateTime) return window.posFormatDateTime(value);
    const text = String(value == null ? "" : value).trim();
    const match = text.match(/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/);
    return match
      ? match[3] + "/" + match[2] + "/" + match[1] + (match[4] ? " " + match[4] + ":" + match[5] : "")
      : text;
  }

  function renderRecord(detail) {
    const items = Array.isArray(detail && detail.items) ? detail.items : [];
    let totalQty = 0;
    let totalDiscount = 0;
    let totalLineAmount = 0;
    const info = [
      ["Mã phiếu", detail.code || ""],
      ["Mã HTsoft", detail.ma_htsoft || "(chưa đẩy)"],
      ["Ngày giờ", formatDateTime(detail.created_at || "")],
      ["Nhân viên", detail.cashier_name || ""],
      ["Khách hàng", detail.customer_name || "Khách lẻ"],
      ["Điện thoại", detail.customer_phone || ""],
      ["Thanh toán", detail.payment_method_label || detail.payment_method || ""],
      ["Giao hàng", detail.delivery_method || ""],
      ["Nguồn bán", detail.sale_source || ""],
      ["Lý do xuất", detail.export_reason || ""],
      ["Tổng tiền", money(detail.total || 0)],
    ];

    const rows = items.map((item, index) => {
      const qty = Number(item.unit_quantity || item.qty || 0);
      const unitPrice = Number(item.display_price_after_tax || item.unit_price_after_tax || item.price || 0);
      const discountAmount = Number(item.display_discount_amount || 0);
      const lineTotal = Number(item.display_line_total || qty * unitPrice || 0);
      totalQty += qty;
      totalDiscount += discountAmount;
      totalLineAmount += lineTotal;

      let lotText = "";
      if (Array.isArray(item.lot_details) && item.lot_details.length) {
        lotText = item.lot_details.map((lot) => {
          const code = lot.lot_number || lot.lot_no || lot.barcode || "";
          const expiry = lot.expiry_date || lot.exp || lot.exp_date || "";
          return code + (expiry ? " / " + expiry : "");
        }).filter(Boolean).join(", ");
      } else if (Array.isArray(item.lot_barcodes)) {
        lotText = item.lot_barcodes.filter(Boolean).join(", ");
      }

      return "<tr>" +
        '<td class="text-right">' + (index + 1) + "</td>" +
        "<td>" + escapeHtml(item.sku || item.barcode_main || "") + "</td>" +
        '<td title="' + escapeHtml(item.name || "") + '">' + escapeHtml(item.name || "") + "</td>" +
        "<td>" + escapeHtml(item.unit_name || item.selectedSaleUnit || item.unit || "") + "</td>" +
        '<td class="text-right">' + escapeHtml(formatNumber(qty)) + "</td>" +
        '<td class="text-right">' + escapeHtml(money(unitPrice)) + "</td>" +
        '<td class="text-right">' + escapeHtml(money(discountAmount)) + "</td>" +
        '<td class="text-right">' + escapeHtml(money(lineTotal)) + "</td>" +
        '<td title="' + escapeHtml(lotText) + '">' + escapeHtml(lotText) + "</td>" +
      "</tr>";
    }).join("");

    return '<div class="order-record-meta">' + info.map((entry) =>
      "<div><span>" + escapeHtml(entry[0]) + "</span><strong>" + escapeHtml(entry[1] || "—") + "</strong></div>"
    ).join("") + "</div>" +
      '<div class="order-record-note"><span>Ghi chú</span><p>' + escapeHtml(detail.order_note || "") + "</p></div>" +
      '<div class="order-record-table-wrap"><table class="order-record-table" data-pos-smart-grid="off" data-pos-excel-tools="off">' +
        "<thead><tr><th>#</th><th>Mã hàng</th><th>Tên hàng</th><th>ĐVT MR</th><th>SL ĐVT MR</th><th>Đơn giá</th><th>Chiết khấu</th><th>Thành tiền</th><th>Lô / HSD</th></tr></thead>" +
        '<tbody>' + (rows || '<tr><td colspan="9" class="text-center">Không có dòng hàng.</td></tr>') + '</tbody>' +
        '<tfoot><tr><td class="text-right">' + escapeHtml(formatNumber(items.length)) + '</td><td></td><td></td><td></td>' +
          '<td class="text-right">' + escapeHtml(formatNumber(totalQty)) + '</td><td></td>' +
          '<td class="text-right">' + escapeHtml(money(totalDiscount)) + '</td>' +
          '<td class="text-right">' + escapeHtml(money(totalLineAmount)) + '</td><td></td></tr></tfoot>' +
      '</table></div>';
  }

  function setPaneCollapsed(name, collapsed) {
    const content = document.getElementById("order-detail-dual-content");
    if (!content) return;
    const pane = content.querySelector(".order-detail-" + name + "-pane");
    const button = content.querySelector('[data-order-pane-toggle="' + name + '"]');
    const otherName = name === "receipt" ? "record" : "receipt";
    const otherPane = content.querySelector(".order-detail-" + otherName + "-pane");
    if (collapsed && otherPane && otherPane.classList.contains("is-collapsed")) {
      setPaneCollapsed(otherName, false);
    }
    if (pane) pane.classList.toggle("is-collapsed", collapsed);
    content.classList.toggle("is-" + name + "-collapsed", collapsed);
    if (button) {
      button.textContent = collapsed ? "Hiện" : "Ẩn";
      button.setAttribute("aria-expanded", collapsed ? "false" : "true");
    }
  }

  function resetPanes() {
    setPaneCollapsed("receipt", false);
    setPaneCollapsed("record", false);
  }

  function togglePane(name) {
    const content = document.getElementById("order-detail-dual-content");
    const pane = content && content.querySelector(".order-detail-" + name + "-pane");
    if (pane) setPaneCollapsed(name, !pane.classList.contains("is-collapsed"));
  }

  window.TGSOrderDetailModal = Object.assign(window.TGSOrderDetailModal || {}, {
    renderRelated,
    renderRecord,
    resetPanes,
    togglePane,
  });
})();
