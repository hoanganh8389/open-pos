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

  /** Số tiền trong ô bảng hoá đơn: chỉ con số, không kèm "đ" */
  function plain(value) {
    return Number(value || 0).toLocaleString("vi-VN", { maximumFractionDigits: 2 });
  }
  /**
   * Số tiền ĐIỀU CHỈNH GIẢM hiển thị kèm dấu trừ — GIỐNG y tờ Viettel thật (bản thể hiện
   * hoá đơn điều chỉnh: Thành tiền/Tiền thuế/TT sau thuế đều âm). Payload gửi đi vẫn giữ số
   * DƯƠNG (Viettel tự render âm) — đây chỉ là hiển thị xem trước cho sát. 0 thì để "0".
   */
  function neg(value) {
    var n = Number(value || 0);
    if (n === 0) return "0";
    return "−" + plain(Math.abs(n));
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

  /*
   * ─── XEM TRƯỚC HOÁ ĐƠN ĐIỀU CHỈNH = ĐÚNG TỜ HOÁ ĐƠN, GIỐNG LÚC BÁN ────────
   *
   * Lúc bán, nhân viên xem một tờ HÓA ĐƠN GIÁ TRỊ GIA TĂNG mô phỏng y như bản
   * sẽ phát hành. Lúc trả hàng thì trước đây lại là một bảng gọn khác hẳn —
   * cùng một việc "kiểm trước khi gửi CQT" mà phải đọc theo hai kiểu.
   *
   * Nay dùng chung bố cục: bên bán / bên mua / bảng hàng đánh số cột 1..9 /
   * cộng tiền. Khác duy nhất và bắt buộc phải có là khối HOÁ ĐƠN GỐC (mẫu số,
   * ký hiệu, số, ngày) — đúng thứ phần mềm cũ vẫn hiện, và cũng đúng thứ Viettel
   * cần để tìm ra hoá đơn bị điều chỉnh.
   *
   * Số trên tờ này là số ĐIỀU CHỈNH GIẢM nên hiển thị kèm dấu trừ, để không ai
   * đọc nhầm thành một hoá đơn bán mới.
   */
  /*
   * Nhan cot "Thue suat".
   *
   * Viettel dung ma AM de dien dat cac truong hop khong co thue suat so:
   *   -2  KCT    (khong chiu thue)
   *   -1  KKKNT  (khong ke khai nop thue)
   * In thang ra se thanh "-2%" — vua sai vua kho hieu.
   * Xem tgs_shop_management/docs/quan-ly-thue-suat.md
   */
  function taxLabel(pct) {
    var n = Number(pct);
    if (n === -2) return "KCT";
    if (n === -1) return "KKKNT";
    if (!isFinite(n)) return esc(pct);
    return esc(pct) + "%";
  }

  function invoiceRow(item, index) {
    var qty = Number(item.quantity || 0);
    var unit = String(item.unitName || "");
    // Viettel render tên dòng điều chỉnh = "{itemNote} của hàng hóa dịch vụ: {itemName}".
    // Hiện GIỐNG y để nhân viên đọc trước đúng như tờ hoá đơn thật sẽ ra.
    var note = String(item.itemNote || "").trim();
    var displayName = note !== ""
      ? note + " của hàng hóa dịch vụ: " + String(item.itemName || "")
      : String(item.itemName || "");
    return '<tr>' +
      '<td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:center">' + (index + 1) + '</td>' +
      '<td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;white-space:normal;word-break:break-word;min-width:240px">' + esc(displayName) +
        (item.itemCode ? '<div style="font-size:10px;color:#6b7280">' + esc(item.itemCode) + '</div>' : '') + '</td>' +
      '<td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:center">' + esc(unit) + '</td>' +
      '<td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:center">' + esc(qty) + '</td>' +
      '<td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:right">' + plain(item.unitPrice) + '</td>' +
      '<td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:right">' + neg(item.itemTotalAmountWithoutTax) + '</td>' +
      '<td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:center">' + taxLabel(item.taxPercentage) + '</td>' +
      '<td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:right">' + neg(item.taxAmount) + '</td>' +
      '<td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:right">' + neg(item.itemTotalAmountWithTax) + '</td>' +
    '</tr>';
  }

  function infoCell(label, value) {
    return '<div>' + esc(label) + ': <strong>' + esc(value || "--") + '</strong></div>';
  }

  function previewModal(adjustment) {
    var preview = adjustment.preview || {};
    var isDone = adjustment.status === "done";
    // Chỉ hiển thị DÒNG HÀNG THẬT (có tên). Payload gửi Viettel có thể kèm 1 dòng tổng/summary
    // rỗng tên — tờ hoá đơn thật KHÔNG in dòng này, nên bỏ khỏi xem trước cho sát (không đụng payload).
    var rows = (Array.isArray(preview.items) ? preview.items : [])
      .filter(function (it) { return String((it && it.itemName) || "").trim() !== ""; });
    var totals = preview.totals || {};
    var buyer = preview.buyer || {};
    var seller = preview.seller || {};

    return '' +
      // Thanh tiêu đề xanh — cùng ngôn ngữ với màn kiểm tra trước khi gửi thuế lúc bán
      '<div style="background:linear-gradient(90deg,#1e40af,#2563eb);color:#fff;padding:14px 22px;display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap">' +
        '<div>' +
          '<div style="font-size:15px;font-weight:700">Kiểm tra hóa đơn điều chỉnh trước khi gửi thuế</div>' +
          '<div style="font-size:12px;color:#bfdbfe;margin-top:2px">Phiếu hoàn: <strong style="color:#fff">' + esc(preview.return_code || "--") + '</strong>' +
            '<span style="opacity:.75;margin-left:10px">' + (isDone ? 'Đã gửi Viettel/CQT' : 'Chưa phát hành') + '</span></div>' +
        '</div>' +
        '<span style="background:rgba(255,255,255,.16);border:1px solid rgba(255,255,255,.3);border-radius:999px;padding:5px 12px;font-size:12px;font-weight:700;white-space:nowrap">' +
          esc(preview.return_scope_label || "Hoàn một phần hóa đơn") + '</span>' +
      '</div>' +

      '<div style="padding:18px 22px;background:#f1f5f9">' +
        '<div style="text-align:center;margin-bottom:10px"><span style="background:#fff;border:1px solid #cbd5e1;border-radius:999px;padding:4px 14px;font-size:12px;color:#475569">PREVIEW — Hóa đơn điều chỉnh dự kiến gửi lên CQT</span></div>' +

        '<div style="background:#fff;border:1px solid #cbd5e1;border-radius:10px;padding:18px 20px;font-size:11px;color:#111">' +

          '<div style="text-align:center;margin-bottom:10px">' +
            '<div style="font-size:17px;font-weight:700;text-transform:uppercase;letter-spacing:.5px">Hóa đơn giá trị gia tăng</div>' +
            '<div style="font-style:italic;color:#555;margin-top:2px">(Điều chỉnh giảm cho hóa đơn đã lập)</div>' +
            '<div style="color:#d97706;margin-top:2px">Mã CQT: [PREVIEW — chưa phát hành]</div>' +
          '</div>' +

          // Khối HOÁ ĐƠN GỐC — thứ Viettel dùng để tìm ra hoá đơn bị điều chỉnh
          '<div style="border:1px solid #f59e0b;background:#fffbeb;border-radius:8px;padding:8px 10px;margin-bottom:8px">' +
            '<div style="font-weight:700;color:#92400e;margin-bottom:4px">Hóa đơn gốc bị điều chỉnh</div>' +
            '<div style="display:grid;grid-template-columns:repeat(4,1fr);gap:4px 14px">' +
              infoCell('Mẫu số', preview.original_template_code) +
              infoCell('Ký hiệu', preview.original_invoice_series) +
              infoCell('Số hóa đơn', preview.original_invoice_no) +
              infoCell('Ngày hóa đơn', preview.original_issue_date) +
            '</div>' +
          '</div>' +

          '<table style="width:100%;border-collapse:collapse;margin-bottom:5px"><tr><td style="border:1px solid #555;padding:5px 7px">' +
            '<strong style="text-transform:uppercase">Đơn vị bán hàng: ' + esc(seller.name || "") + '</strong><br>' +
            'Mã số thuế: ' + esc(seller.tax_code || "") + '<br>' +
            'Địa chỉ: ' + esc(seller.address || "") + '<br>' +
            'Điện thoại: ' + esc(seller.phone || "") +
          '</td></tr></table>' +

          '<table style="width:100%;border-collapse:collapse;margin-bottom:5px"><tr><td style="border:1px solid #555;padding:5px 7px">' +
            '<div style="display:grid;grid-template-columns:1fr 1fr;gap:2px 16px">' +
              /*
               * Hiện ĐÚNG giá trị trong payload sẽ gửi đi, KHÔNG tự biến đổi.
               *
               * Hoá đơn điều chỉnh chép nguyên buyerInfo của hoá đơn GỐC. Đơn cũ
               * phát hành trước khi đổi nhãn thì vẫn mang "Khách lẻ" — và đúng là
               * phải giữ nguyên như bản gốc. Tự đổi ở đây là xem trước một đằng,
               * gửi đi một nẻo.
               */
              '<div>Họ tên người mua: <strong>' + esc(buyer.name || "") + '</strong></div>' +
              '<div>Tên đơn vị: ' + esc(buyer.company_name || "") + '</div>' +
              '<div>Mã số thuế: ' + esc(buyer.tax_code || "") + '</div>' +
              '<div>Địa chỉ: ' + esc(buyer.address || "") + '</div>' +
              '<div>Điện thoại: ' + esc(buyer.phone || "") + '</div>' +
              '<div>Hình thức TT: <strong>' + esc(preview.payment_method_name || "TM/CK") + '</strong></div>' +
            '</div>' +
          '</td></tr></table>' +

          '<div style="overflow-x:auto">' +
          '<table style="width:100%;border-collapse:collapse">' +
            '<thead><tr style="background:#f3f4f6">' +
              '<th style="border:1px solid #555;padding:4px 5px;width:26px">STT</th>' +
              '<th style="border:1px solid #555;padding:4px 5px;text-align:left">Tên hàng hóa, dịch vụ</th>' +
              '<th style="border:1px solid #555;padding:4px 5px;width:46px">ĐVT</th>' +
              '<th style="border:1px solid #555;padding:4px 5px;width:40px">SL hoàn</th>' +
              '<th style="border:1px solid #555;padding:4px 5px;width:88px">Đơn giá</th>' +
              '<th style="border:1px solid #555;padding:4px 5px;width:88px">Thành tiền</th>' +
              '<th style="border:1px solid #555;padding:4px 5px;width:50px">Thuế suất</th>' +
              '<th style="border:1px solid #555;padding:4px 5px;width:78px">Tiền thuế</th>' +
              '<th style="border:1px solid #555;padding:4px 5px;width:88px">TT sau thuế</th>' +
            '</tr>' +
            '<tr style="font-size:9px;color:#999;text-align:center">' +
              '<td style="border:1px solid #bbb;padding:1px">1</td><td style="border:1px solid #bbb;padding:1px">2</td>' +
              '<td style="border:1px solid #bbb;padding:1px">3</td><td style="border:1px solid #bbb;padding:1px">4</td>' +
              '<td style="border:1px solid #bbb;padding:1px">5</td><td style="border:1px solid #bbb;padding:1px">6=4×5</td>' +
              '<td style="border:1px solid #bbb;padding:1px">7</td><td style="border:1px solid #bbb;padding:1px">8=6×7</td>' +
              '<td style="border:1px solid #bbb;padding:1px">9=6+8</td>' +
            '</tr></thead>' +
            '<tbody>' + (rows.length
              ? rows.map(invoiceRow).join("") +
                // Dòng GHI CHÚ ngay trong bảng — Viettel render câu này dưới dòng hàng (xem tờ thật)
                (preview.invoice_note
                  ? '<tr><td style="border-bottom:1px solid #e5e7eb;padding:4px 5px"></td>' +
                    '<td colspan="8" style="border-bottom:1px solid #e5e7eb;padding:6px 5px;font-style:italic;color:#374151;white-space:normal;word-break:break-word">' + esc(preview.invoice_note) + '</td></tr>'
                  : '')
              : '<tr><td colspan="9" style="padding:14px;text-align:center;color:#9ca3af">Không có dòng hàng nào để điều chỉnh.</td></tr>') +
            '</tbody>' +
          '</table>' +
          '</div>' +

          '<div style="margin-top:8px;margin-left:auto;max-width:420px">' +
            '<div style="display:flex;justify-content:space-between;padding:3px 0"><span>Cộng tiền hàng giảm:</span><strong>−' + plain(totals.total_before_tax) + '</strong></div>' +
            '<div style="display:flex;justify-content:space-between;padding:3px 0"><span>Cộng tiền thuế giảm:</span><strong>−' + plain(totals.total_tax) + '</strong></div>' +
            '<div style="display:flex;justify-content:space-between;padding:6px 0;border-top:1px solid #555;font-size:14px;color:#b91c1c">' +
              '<strong>Tổng điều chỉnh giảm:</strong><strong>−' + money(totals.total_after_tax) + '</strong></div>' +
          '</div>' +

          // Lý do sai sót (adjustedNote) — trường CQT giống tờ Viettel thật (ảnh "Lý do sai sót").
          (preview.adjusted_note
            ? '<div style="margin-top:8px;padding:6px 10px;border:1px dashed #cbd5e1;border-radius:8px;background:#fafafa;color:#374151">' +
              'Lý do sai sót: <strong>' + esc(preview.adjusted_note) + '</strong></div>'
            : '') +
          (adjustment.invoice_no ? '<div style="margin-top:2px;color:#065f46">Số hóa đơn điều chỉnh: <strong>' + esc(adjustment.invoice_no) + '</strong></div>' : '') +
        '</div>' +

        '<div id="tgs-return-tax-feedback" style="display:none;margin-top:12px;padding:10px 12px;border-radius:8px;font-size:13px"></div>' +
      '</div>';
  }
  /**
   * Mở hộp xem trước hoá đơn điều chỉnh.
   *
   * @param {Object} adjustment  result.tax_adjustment từ server.
   * @param {Object} [options]
   *        options.nextLabel — có bước NGAY SAU hộp này (vd đổi trả: xong điều
   *          chỉnh là tới review phiếu bán). Đặt tên bước đó vào đây thì nút
   *          rời hộp đổi thành "Tiếp tục → {nextLabel}", nhân viên biết mình
   *          chưa xong chứ không tưởng bấm Đóng là huỷ mất bước sau.
   *
   * @return {Promise} resolve khi hộp ĐÃ ĐÓNG — dù gửi được hay không. Chỗ gọi
   *         cứ .then() sang bước kế tiếp, không cần xét kết quả: hoá đơn điều
   *         chỉnh và hoá đơn phiếu bán là hai việc độc lập.
   *         Xem docs/hoan-hang-va-hoa-don-dieu-chinh.md
   */
  function open(adjustment, options) {
    adjustment = adjustment || {};
    options = options || {};

    /*
     * "Không có gì để điều chỉnh" thì KHÔNG mở hộp nào.
     *
     * Bill Z, hay phần hàng trả lại vốn chưa bao giờ nằm trên hoá đơn thuế
     * (quà, hàng 0đ đã bỏ tích) — ngày nào cũng gặp. Bắt bấm Đóng một hộp chỉ
     * để nói "không có việc gì" là thêm một thao tác vô ích mỗi lần hoàn.
     */
    if (!adjustment.status || adjustment.status === "not_required") {
      return Promise.resolve(adjustment);
    }

    removeExisting();
    var modal = document.createElement("div");
    modal.id = "tgs-return-tax-preview-modal";
    modal.style.cssText = "position:fixed;inset:0;z-index:100000;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(15,23,42,.66)";
    var canConfirm = adjustment.status === "preview_required" && Number(adjustment.id || 0) > 0;
    var hasPreview = adjustment.preview && Array.isArray(adjustment.preview.items);
    var nextLabel = String(options.nextLabel || "").trim();
    var closeLabel = nextLabel !== "" ? "Tiếp tục → " + nextLabel : "Đóng";

    modal.innerHTML = '<div role="dialog" aria-modal="true" style="width:min(1440px,98vw);max-height:94vh;overflow:auto;background:#fff;border-radius:16px;box-shadow:0 24px 70px rgba(0,0,0,.3)">' +
      (hasPreview ? previewModal(adjustment) : statusModal(adjustment)) +
      '<div style="position:sticky;bottom:0;display:flex;justify-content:flex-end;gap:10px;padding:14px 24px;background:#fff;border-top:1px solid #e2e8f0">' +
        '<button type="button" data-tax-close style="padding:10px 18px;border:1px solid #cbd5e1;border-radius:9px;background:#fff;color:#334155;font-weight:700">' + esc(closeLabel) + '</button>' +
        (canConfirm ? '<button type="button" data-tax-confirm style="padding:10px 18px;border:0;border-radius:9px;background:#2563eb;color:#fff;font-weight:700">Gửi hóa đơn điều chỉnh →</button>' : '') +
      '</div></div>';
    document.body.appendChild(modal);

    return new Promise(function (resolve) {
      var closeButton = modal.querySelector("[data-tax-close]");

      /*
       * MỌI đường ra đều phải GỠ HỘP rồi mới resolve.
       *
       * Bản trước gửi thành công thì chỉ bỏ nút gửi rồi resolve, hộp vẫn nằm
       * nguyên trên màn. Trước đây không sao vì chẳng ai chờ promise; nay
       * luồng đổi trả mở tiếp màn review phiếu bán ngay sau, hai hộp sẽ chồng
       * lên nhau.
       */
      function finish(payload) {
        modal.remove();
        resolve(payload);
      }

      closeButton.addEventListener("click", function () {
        finish(adjustment);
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

          /*
           * Gửi xong thì nút rời hộp là nút chính — đổi sang màu xanh để mắt
           * rơi đúng vào nó. KHÔNG tự đóng sau vài giây: nhân viên cần đọc số
           * hoá đơn điều chỉnh vừa nhận, và ở quầy thì hay bị ngắt giữa chừng.
           */
          closeButton.style.background = "#2563eb";
          closeButton.style.borderColor = "#2563eb";
          closeButton.style.color = "#fff";
          closeButton.textContent = nextLabel !== ""
            ? "Tiếp tục → " + nextLabel
            : "Xong";
        } catch (error) {
          feedback.style.background = "#fef2f2";
          feedback.style.color = "#b91c1c";
          feedback.textContent = error?.message || "Gửi hóa đơn điều chỉnh thất bại.";
          confirmButton.disabled = false;
          confirmButton.textContent = "Gửi lại Viettel/CQT";

          /*
           * Gửi lỗi KHÔNG được chặn bước sau. Nói thẳng ra trên nút rời hộp,
           * để nhân viên không ngồi bấm gửi lại trong khi khách đang đợi lấy
           * bill của phiếu bán mới — phiếu điều chỉnh gửi lại lúc nào cũng
           * được ở màn Kiểm tra gửi thuế.
           */
          if (nextLabel !== "") {
            closeButton.textContent = "Bỏ qua, tiếp tục → " + nextLabel;
          }
        }
      });
    });
  }

  window.TGSReturnTaxPreview = { open: open };
})(window, document);
