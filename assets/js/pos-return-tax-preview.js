(function (window, document) {
  "use strict";

  function esc(value) {
    return String(value == null ? "" : value)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#039;");
  }

  function money(value) {
    return Number(value || 0).toLocaleString("vi-VN", { maximumFractionDigits: 2 }) + "đ";
  }

  function config() {
    var common = window.posCommonConfig || {};
    var tailwind = window.posTailwindConfig || {};
    return {
      ajaxUrl: common.ajaxUrl || tailwind.ajaxUrl || "/wp-admin/admin-ajax.php",
      nonce: common.nonce || tailwind.nonce || "",
      blogId: common.blogId || tailwind.blogId || window.posCommonConfig?.blogId || "",
    };
  }

  function removeExisting() {
    var old = document.getElementById("tgs-return-tax-preview-modal");
    if (old) old.remove();
  }

  function statusModal(adjustment) {
    var isError = adjustment.status === "error" || adjustment.status === "blocked";
    var color = isError ? "#b91c1c" : "#047857";
    var title = adjustment.status === "blocked"
      ? "Chưa thể điều chỉnh thuế"
      : (adjustment.status === "done" ? "Đã gửi điều chỉnh thuế" : "Trạng thái điều chỉnh thuế");
    return '<div style="padding:24px">' +
      '<h3 style="margin:0 0 12px;font-size:20px;color:' + color + '">' + esc(title) + '</h3>' +
      '<p style="margin:0;color:#334155;line-height:1.55">' + esc(adjustment.message || "Không có thông tin trạng thái.") + '</p>' +
      (adjustment.invoice_no ? '<p style="margin:12px 0 0"><strong>Số hóa đơn:</strong> ' + esc(adjustment.invoice_no) + '</p>' : '') +
      '</div>';
  }

  function previewModal(adjustment) {
    var preview = adjustment.preview || {};
    var isDone = adjustment.status === "done";
    var rows = Array.isArray(preview.items) ? preview.items : [];
    var totals = preview.totals || {};
    var bodyRows = rows.map(function (item) {
      return '<tr>' +
        '<td style="padding:8px;border-bottom:1px solid #e2e8f0">' + esc(item.itemCode || "") + '<div style="font-size:12px;color:#64748b">' + esc(item.itemName || "") + '</div></td>' +
        '<td style="padding:8px;border-bottom:1px solid #e2e8f0;text-align:right">' + esc(item.quantity || 0) + ' ' + esc(item.unitName || "") + '</td>' +
        '<td style="padding:8px;border-bottom:1px solid #e2e8f0;text-align:right">' + money(item.unitPrice) + '</td>' +
        '<td style="padding:8px;border-bottom:1px solid #e2e8f0;text-align:right">' + money(item.itemTotalAmountWithoutTax) + '</td>' +
        '<td style="padding:8px;border-bottom:1px solid #e2e8f0;text-align:right">' + esc(item.taxPercentage) + '%<div style="font-size:12px;color:#64748b">' + money(item.taxAmount) + '</div></td>' +
      '</tr>';
    }).join("");

    return '<div style="padding:22px 24px 16px">' +
      '<div style="display:flex;justify-content:space-between;gap:16px;align-items:flex-start">' +
        '<div><h3 style="margin:0;font-size:20px;color:#0f172a">Preview hóa đơn điều chỉnh giảm</h3>' +
        '<p style="margin:5px 0 0;color:#64748b">' + (isDone ? 'Hóa đơn điều chỉnh đã gửi Viettel/CQT thành công.' : 'Kiểm tra kỹ trước khi gửi Viettel và CQT.') + '</p></div>' +
        '<span style="background:#dbeafe;color:#1d4ed8;border-radius:999px;padding:6px 10px;font-size:12px;font-weight:700;white-space:nowrap">' + esc(preview.return_scope_label || "Hoàn một phần hóa đơn") + '</span>' +
      '</div>' +
      '<div style="margin-top:16px;padding:12px 14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;display:grid;grid-template-columns:1fr 1fr;gap:8px 16px;font-size:13px">' +
        '<div><span style="color:#64748b">Hóa đơn gốc:</span> <strong>' + esc(preview.original_invoice_no || "--") + '</strong></div>' +
        '<div><span style="color:#64748b">Nghiệp vụ:</span> <strong>' + esc(preview.adjustment_label || "Điều chỉnh giảm") + '</strong></div>' +
        (adjustment.invoice_no ? '<div style="grid-column:1/-1"><span style="color:#64748b">Hóa đơn điều chỉnh:</span> <strong>' + esc(adjustment.invoice_no) + '</strong></div>' : '') +
        '<div style="grid-column:1/-1"><span style="color:#64748b">Tham chiếu:</span> ' + esc(preview.reference || "") + '</div>' +
      '</div>' +
      '<div style="margin-top:16px;overflow:auto;max-height:42vh;border:1px solid #e2e8f0;border-radius:10px">' +
        '<table style="width:100%;border-collapse:collapse;font-size:13px"><thead style="position:sticky;top:0;background:#f1f5f9;color:#475569"><tr>' +
        '<th style="padding:8px;text-align:left">Mặt hàng</th><th style="padding:8px;text-align:right">SL hoàn</th><th style="padding:8px;text-align:right">Đơn giá trước thuế</th><th style="padding:8px;text-align:right">Tiền trước thuế</th><th style="padding:8px;text-align:right">VAT</th>' +
        '</tr></thead><tbody>' + bodyRows + '</tbody></table>' +
      '</div>' +
      '<div style="margin-top:14px;margin-left:auto;max-width:360px;font-size:14px">' +
        '<div style="display:flex;justify-content:space-between;padding:4px 0"><span>Tiền hàng giảm:</span><strong>−' + money(totals.total_before_tax) + '</strong></div>' +
        '<div style="display:flex;justify-content:space-between;padding:4px 0"><span>Tiền thuế giảm:</span><strong>−' + money(totals.total_tax) + '</strong></div>' +
        '<div style="display:flex;justify-content:space-between;padding:8px 0;border-top:1px solid #cbd5e1;font-size:16px;color:#b91c1c"><span>Tổng điều chỉnh giảm:</span><strong>−' + money(totals.total_after_tax) + '</strong></div>' +
      '</div>' +
      '<div id="tgs-return-tax-feedback" style="display:none;margin-top:12px;padding:10px 12px;border-radius:8px;font-size:13px"></div>' +
    '</div>';
  }

  function open(adjustment) {
    adjustment = adjustment || {};
    if (!adjustment.status || adjustment.status === "not_required") {
      return Promise.resolve(adjustment);
    }

    removeExisting();
    var modal = document.createElement("div");
    modal.id = "tgs-return-tax-preview-modal";
    modal.style.cssText = "position:fixed;inset:0;z-index:100000;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(15,23,42,.66)";
    var canConfirm = adjustment.status === "preview_required" && Number(adjustment.id || 0) > 0;
    var hasPreview = adjustment.preview && Array.isArray(adjustment.preview.items);
    modal.innerHTML = '<div role="dialog" aria-modal="true" style="width:min(960px,100%);max-height:92vh;overflow:auto;background:#fff;border-radius:16px;box-shadow:0 24px 70px rgba(0,0,0,.3)">' +
      (hasPreview ? previewModal(adjustment) : statusModal(adjustment)) +
      '<div style="position:sticky;bottom:0;display:flex;justify-content:flex-end;gap:10px;padding:14px 24px;background:#fff;border-top:1px solid #e2e8f0">' +
        '<button type="button" data-tax-close style="padding:10px 18px;border:1px solid #cbd5e1;border-radius:9px;background:#fff;color:#334155;font-weight:700">Đóng</button>' +
        (canConfirm ? '<button type="button" data-tax-confirm style="padding:10px 18px;border:0;border-radius:9px;background:#2563eb;color:#fff;font-weight:700">Xác nhận gửi Viettel/CQT</button>' : '') +
      '</div></div>';
    document.body.appendChild(modal);

    return new Promise(function (resolve) {
      modal.querySelector("[data-tax-close]").addEventListener("click", function () {
        modal.remove();
        resolve(adjustment);
      });

      var confirmButton = modal.querySelector("[data-tax-confirm]");
      if (!confirmButton) return;
      confirmButton.addEventListener("click", async function () {
        var feedback = modal.querySelector("#tgs-return-tax-feedback");
        confirmButton.disabled = true;
        confirmButton.textContent = "Đang phát hành và gửi CQT...";
        feedback.style.display = "block";
        feedback.style.background = "#eff6ff";
        feedback.style.color = "#1d4ed8";
        feedback.textContent = "Không đóng cửa sổ cho tới khi nhận được kết quả từ Viettel.";
        try {
          var cfg = config();
          var fd = new FormData();
          fd.append("action", "tgs_viettel_confirm_return_adjustment");
          fd.append("nonce", cfg.nonce);
          fd.append("blog_id", cfg.blogId || "");
          fd.append("queue_id", String(adjustment.id));
          var response = await fetch(cfg.ajaxUrl, { method: "POST", body: fd, credentials: "same-origin" });
          var result = await response.json();
          if (!result || !result.success) {
            throw new Error(result?.data?.message || "Không gửi được hóa đơn điều chỉnh.");
          }
          feedback.style.background = "#ecfdf5";
          feedback.style.color = "#047857";
          feedback.textContent = result.data?.message || "Đã gửi hóa đơn điều chỉnh lên CQT thành công.";
          confirmButton.remove();
          resolve(result.data || {});
        } catch (error) {
          feedback.style.background = "#fef2f2";
          feedback.style.color = "#b91c1c";
          feedback.textContent = error?.message || "Gửi hóa đơn điều chỉnh thất bại.";
          confirmButton.disabled = false;
          confirmButton.textContent = "Gửi lại Viettel/CQT";
        }
      });
    });
  }

  window.TGSReturnTaxPreview = { open: open };
})(window, document);
