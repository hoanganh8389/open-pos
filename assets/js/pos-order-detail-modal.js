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

  window.TGSOrderDetailModal = Object.assign(window.TGSOrderDetailModal || {}, {
    renderRelated,
  });
})();
