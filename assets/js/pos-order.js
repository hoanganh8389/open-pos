/**
 * POS Order Module - Order submission, saving, receipt, printing, history
 */
window.posOrderMethods = {
  resetReceiptWorkflowState() {
    this.receiptTaxSubmissionCompleted = false;
    this.receiptPrintStarted = false;
  },

  canSendReceiptToCqt() {
    return !this.isReceiptLoading;
  },

  canFinalizeReceipt() {
    return !this.isReceiptLoading && !!(this.lastOrderInfo && this.lastOrderInfo.order_id);
  },

  /**
   * CỔNG DUY NHẤT ra đơn — mọi đường (nút Thanh toán, phím tắt, chia tiền)
   * đều đi qua đây, nên chốt kiểm tra tồn/giá ngay tại đầu vào.
   *
   * Tồn & giá ở màn tìm kiếm cố tình hiển thị nhanh từ bộ nhớ nạp sẵn nên có
   * thể là số cũ. ensureCartReady() đối chiếu lại với server, tự hạ ĐVT / kẹp
   * số lượng / cập nhật giá rồi mới cho đi tiếp. Xem pos-cart-verify.js.
   */
  async submitOrder() {
    /*
     * ─── QUÀ TẶNG NGOÀI CHỜ KẾ TOÁN DUYỆT ────────────────────────────────
     * Đặt NGAY ĐẦU submitOrder() — cổng DUY NHẤT ra đơn — để không đường nào
     * (nút Thanh toán, phím tắt, chia tiền) lách qua được. Xem
     * pos-gift-approval.js: giftApprovalCheckoutGate(). Server cũng tự chặn
     * lần nữa ở filter tgs_pos_validate_order_products
     * (class-tgs-pos-gift-order-gate.php) — chỗ này chỉ để báo sớm cho nhân
     * viên, khỏi thao tác thừa rồi mới biết bị chặn.
     */
    if (typeof this.giftApprovalCheckoutGate === "function") {
      const giftGate = await this.giftApprovalCheckoutGate();
      if (!giftGate.ok) {
        if (typeof this.showToast === "function") {
          this.showToast("warning", giftGate.message || "Hoá đơn có quà tặng ngoài chưa được duyệt.");
        }
        return;
      }
    }

    // Chốt lần tick khuyến mãi cuối cùng nếu phần tính lại còn đang chờ.
    if (typeof this.flushPromotionSelectionSync === "function") {
      this.flushPromotionSelectionSync();
    }

    /*
     * ─── ĐANG ĐỐI TRỪ THÌ LUÔN QUA HỘP XÁC NHẬN ĐỐI TRỪ ─────────────────
     *
     * Đổi nhãn cái nút "Thanh toán" là CHƯA ĐỦ. Còn nhiều đường khác chốt đơn:
     * nút "Tiến hành thanh toán" trong modal khuyến mãi, phím Enter, và hai
     * nút submitOrder() ở giao diện cũ. Đi lối nào cũng lọt thẳng vào luồng
     * thanh toán thường, rồi modal thu tiền hiện số của phiếu bán thay vì phần
     * chênh — đúng lỗi người dùng gặp: dải đối trừ ghi 831.000 mà hộp thu tiền
     * hỏi 870.000.
     *
     * Chặn ở submitOrder() vì đây là chỗ MỌI hình thức thanh toán đều đi qua
     * (tiền mặt, chuyển khoản, QR, chia tiền). Thêm lối vào mới sau này cũng
     * tự đúng, không phải nhớ vá thêm chỗ nào.
     */
    if (typeof this.hasPendingExchangeReturn === "function"
      && this.hasPendingExchangeReturn()
      && !this._exchangeCheckoutConfirmed) {
      this.openExchangeConfirmModal();
      return;
    }

    /*
     * Cổng thuế đặt ngay đầu submitOrder vì đây là chỗ mọi hình thức thanh
     * toán (tiền mặt, chuyển khoản, QR, chia tiền) đều đi qua. Server cũng
     * chặn lần nữa — chỗ này chỉ để thu ngân biết sớm, khỏi thao tác thừa.
     */
    if (typeof this.ensureCartTaxDeclared === "function" && !this.ensureCartTaxDeclared()) {
      return;
    }

    if (typeof this.ensureCartReady === "function") {
      /*
       * force: true — BẮT BUỘC hỏi lại server, KHÔNG dùng kết quả cũ.
       *
       * ensureCartReady() có ngưỡng bỏ qua (TTL 4s) để thu ngân bấm 2 lần không
       * phải chờ 2 lần. Nhưng ngưỡng đó nuốt mất lần kiểm tra ở đây:
       *   - Mở modal khuyến mãi đã chạy kiểm tra 1 lần (im lặng)
       *   - Bấm "Tiến hành thanh toán" ngay sau đó → còn trong 4s → dùng lại
       *     kết quả cũ, KHÔNG hỏi server nữa
       *   - Đồng bộ nền cũng cập nhật mốc thời gian này, càng dễ trúng ngưỡng
       * Kết quả: quản trị vừa đổi giá mà đơn vẫn chốt theo giá cũ.
       *
       * Đây là bước ra tiền, thêm ~90ms để chắc chắn đúng giá là xứng đáng.
       */
      const ready = await this.ensureCartReady({
        actionLabel: "thanh toán",
        force: true,
      });
      if (!ready) return;
    }

    // Không ra đơn 0đ / dưới mức tối thiểu (đơn chỉ có hàng tặng) — gửi thuế đơn 0đ rất rắc rối.
    if (!this.ensureMinSaleTotal()) return;

    // Chống ra TRÙNG đơn (phần mềm thoát giữa chừng rồi lên lại): tổng tiền = đơn vừa ra → hỏi lại.
    if (!(await this.confirmNotDuplicateSale())) return;

    const isSplitCheckout = this.paymentMethod === "split";
    if (isSplitCheckout) {
      if (typeof this.openSplitPaymentModal === "function") {
        this.openSplitPaymentModal();
      }
      return;
    }

    if (!this.canSubmit()) return;
    const skipMobilePromotionReminder =
      typeof this.isMobileV2Checkout === "function" && this.isMobileV2Checkout();
    if (
      !skipMobilePromotionReminder &&
      typeof this.openPromoReminderOnCheckout === "function" &&
      this.openPromoReminderOnCheckout()
    ) {
      return;
    }

    /*
     * ─── ĐỐI TRỪ ĐÃ XÁC NHẬN RỒI THÌ KHÔNG HỎI TIỀN MẶT LẦN NỮA ──────────
     *
     * Hộp xác nhận đối trừ đã nói rõ cầm của khách bao nhiêu. NHƯNG không
     * còn ép cứng tiền mặt = tổng đơn như trước: dòng đối trừ (đúng bằng
     * phiếu hoàn, luôn tiền mặt) tự chốt ở server (xem commit_pos_sale()),
     * ở đây chỉ còn PHẦN CHÊNH — theo đúng hình thức đang chọn ở "HÌNH THỨC
     * TT". Đa HTTT thì KHÔNG rẽ vào đây (đã return ở nhánh isSplitCheckout
     * phía trên, và quay lại đúng chỗ này sau khi chốt xong bảng chia).
     */
    if (typeof this.hasPendingExchangeReturn === "function"
      && this.hasPendingExchangeReturn()) {
      if (this.paymentMethod === "cash") {
        const extra = Math.max(
          0,
          Math.round(Number(this.getPendingExchangeDifference?.() || 0)),
        );
        this.customerCashGiven = extra;
      } else if (this.paymentMethod !== "split") {
        this.customerCashGiven = 0;
      }
      this.customerCashChange = 0;
      this.processSubmitOrder();
      return;
    }

    // Với tiền mặt: mở modal nhập tiền khách đưa trước
    if (this.paymentMethod === 'cash' && !this.isSplitPayment) {
      this.openCashInputModal();
      return;
    }

    // Đơn không thu tiền mặt thì không có "tiền khách đưa". Phải xoá số của
    // đơn tiền mặt liền trước, vì customerCashGiven không tự reset sau khi
    // bán xong: bill chuyển khoản 52.000 từng in ra "Khách thanh toán
    // 520.000 - Tiền trả lại khách 468.000" lấy từ đơn tiền mặt trước đó,
    // và con số sai này còn được lưu lên server.
    this.customerCashGiven = 0;

    /*
     * QR VTB CT / thẻ / QR: ra đơn thẳng, không hỏi lại.
     *
     * Trước đây luôn chặn một hộp xác nhận ("khách lẻ?" hoặc "chắc chắn
     * chưa?") — thêm một nhịp cho việc mà nhân viên vừa mới bấm xong. Đơn
     * tiền mặt cũng đã bỏ bước này, để hai luồng thao tác giống nhau.
     */
    this.processSubmitOrder();
  },

  /**
   * ─── CHỐNG RA TRÙNG ĐƠN ───────────────────────────────────────────────
   *
   * Sự cố: đang lên đơn thì phần mềm thoát ra (đơn ĐÃ tạo), vào lại lên đơn lần nữa → 2 phiếu.
   * Hỏi server đơn bán GẦN NHẤT của shop (trong khung giờ gần đây): nếu TỔNG THANH TOÁN bằng đúng
   * số đang ra → hiện đơn cũ (mã, giờ, NV, khách, từng dòng hàng) để so, nhân viên phải trả lời
   * một phép cộng ngẫu nhiên mới ra đơn tiếp. Lỗi mạng / server không trả lời → cho đi tiếp
   * (không được chặn bán vì một bước kiểm tra phụ). Trả Promise<boolean>.
   */
  /**
   * TỔNG THANH TOÁN TỐI THIỂU của phiếu bán (bill Z không tính — nó là phiếu con 0đ).
   * Dưới mức → hiện cảnh báo và KHÔNG cho đi tiếp. Máy chủ chặn lại lần nữa ở create_order
   * (TGS_POS_Order_Handler::min_sale_total, filter tgs_pos_min_sale_total).
   */
  ensureMinSaleTotal() {
    const cfg = window.posTailwindConfig || {};
    const min = Number(cfg.minSaleTotal != null ? cfg.minSaleTotal : 1000);
    if (!(min > 0)) return true;
    const total = Math.round(Number(typeof this.getTotalWithTax === "function" ? this.getTotalWithTax() : 0));
    if (total >= min) return true;

    const money = (v) => Number(v || 0).toLocaleString("vi-VN") + "đ";
    const ov = document.createElement("div");
    ov.style.cssText = "position:fixed;inset:0;z-index:2147483000;background:rgba(15,23,42,.6);display:flex;align-items:center;justify-content:center;padding:16px;";
    ov.innerHTML =
      '<div style="background:#fff;border-radius:14px;width:min(460px,100%);box-shadow:0 24px 60px rgba(0,0,0,.35);overflow:hidden;">'
      + '<div style="padding:16px 20px;background:#fef2f2;border-bottom:1px solid #fecaca;">'
      + '<div style="font-size:17px;font-weight:800;color:#b91c1c;">⛔ Không ra được đơn ' + money(total) + '</div></div>'
      + '<div style="padding:16px 20px;font-size:14px;line-height:1.6;color:#334155;">'
      + 'Tổng thanh toán của đơn phải từ <b>' + money(min) + '</b> trở lên.<br>'
      + 'Đơn chỉ có hàng tặng / hàng 0đ thì không bán được. Vui lòng thêm <b>ít nhất một món có tiền</b> (ví dụ kẹo cao su) rồi bấm thanh toán lại.</div>'
      + '<div style="padding:12px 20px 18px;text-align:right;">'
      + '<button type="button" style="padding:10px 22px;border-radius:10px;border:0;background:#2563eb;color:#fff;font-weight:700;font-size:14px;cursor:pointer;">Đã hiểu</button></div></div>';
    const close = () => { ov.remove(); document.removeEventListener("keydown", onKey, true); };
    const onKey = (e) => { if (e.key === "Escape" || e.key === "Enter") { e.preventDefault(); e.stopPropagation(); close(); } };
    ov.querySelector("button").addEventListener("click", close);
    ov.addEventListener("click", (e) => { if (e.target === ov) close(); });
    document.addEventListener("keydown", onKey, true);
    document.body.appendChild(ov);
    setTimeout(() => { const b = ov.querySelector("button"); if (b) b.focus(); }, 30);
    return false;
  },

  async confirmNotDuplicateSale() {
    const amount = Math.round(Number(typeof this.getTotalWithTax === "function" ? this.getTotalWithTax() : 0));
    if (!(amount > 0)) return true;
    let info = null;
    try {
      const cfg = window.posTailwindConfig || {};
      const fd = new FormData();
      fd.append("action", "tgs_pos_check_dup_sale");
      fd.append("nonce", cfg.nonce || "");
      fd.append("amount", String(amount));
      const res = await fetch(cfg.ajaxUrl || "/wp-admin/admin-ajax.php", { method: "POST", body: fd, credentials: "same-origin" });
      const out = await res.json();
      info = out && out.success ? out.data : null;
    } catch (e) {
      return true;
    }
    if (!info || !info.dup) return true;
    // Đã xác nhận đúng đơn này (cùng số tiền + cùng đơn cũ) vừa xong → không hỏi lại khi luồng
    // nhắc khuyến mãi / đổi trả gọi lại submitOrder().
    const key = amount + "|" + info.code;
    const memo = this._dupSaleConfirmed;
    if (memo && memo.key === key && Date.now() - memo.at < 120000) return true;
    const ok = await this._askDuplicateSale(info, amount);
    if (ok) this._dupSaleConfirmed = { key, at: Date.now() };
    return ok;
  },

  _askDuplicateSale(info, amount) {
    return new Promise((resolve) => {
      const esc = (s) => String(s == null ? "" : s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
      const money = (v) => Number(v || 0).toLocaleString("vi-VN") + "đ";
      const a = 1 + Math.floor(Math.random() * 9);
      const b = 1 + Math.floor(Math.random() * 9);
      const when = String(info.created_at || "").slice(11, 16);
      const items = Array.isArray(info.items) ? info.items : [];
      const ov = document.createElement("div");
      ov.style.cssText = "position:fixed;inset:0;z-index:2147483000;background:rgba(15,23,42,.6);display:flex;align-items:flex-start;justify-content:center;padding:5vh 16px;overflow:auto;";
      ov.innerHTML =
        '<div style="background:#fff;border-radius:14px;width:min(640px,100%);box-shadow:0 24px 60px rgba(0,0,0,.35);overflow:hidden;">'
        + '<div style="padding:16px 20px;background:#fff7ed;border-bottom:1px solid #fed7aa;">'
        + '<div style="font-size:17px;font-weight:800;color:#c2410c;">⚠ Có thể TRÙNG ĐƠN</div>'
        + '<div style="margin-top:6px;color:#7c2d12;font-size:14px;">Đơn vừa ra <b>' + esc(info.code) + '</b> lúc <b>' + esc(when) + '</b>'
        + ' (' + Number(info.minutes_ago || 0) + ' phút trước) có <b>cùng tổng tiền ' + money(info.total) + '</b> với đơn đang ra.'
        + ' Vui lòng so lại hàng bên dưới để tránh ra 2 đơn cho cùng một lần mua.</div></div>'
        + '<div style="padding:12px 20px;font-size:13px;color:#334155;">'
        + '<div style="display:flex;gap:16px;flex-wrap:wrap;margin-bottom:8px;">'
        + '<span>NV: <b>' + esc(info.cashier || "—") + '</b></span><span>Khách: <b>' + esc(info.customer || "Khách lẻ") + '</b></span>'
        + '<span>Đang ra: <b style="color:#c2410c;">' + money(amount) + '</b></span></div>'
        + '<div style="max-height:220px;overflow:auto;border:1px solid #e2e8f0;border-radius:8px;">'
        + '<table style="width:100%;border-collapse:collapse;font-size:13px;"><thead><tr style="background:#f8fafc;">'
        + '<th style="text-align:left;padding:6px 10px;">Hàng trong đơn ' + esc(info.code) + '</th><th style="text-align:right;padding:6px 10px;">SL</th></tr></thead><tbody>'
        + (items.length ? items.map((it) => '<tr style="border-top:1px solid #f1f5f9;"><td style="padding:6px 10px;">' + esc(it.sku) + ' · ' + esc(it.name)
            + '</td><td style="padding:6px 10px;text-align:right;white-space:nowrap;">' + Number(it.qty || 0).toLocaleString("vi-VN") + ' ' + esc(it.unit) + '</td></tr>').join("")
          : '<tr><td colspan="2" style="padding:10px;color:#94a3b8;">(không đọc được dòng hàng)</td></tr>')
        + '</tbody></table></div>'
        + '<div style="margin-top:12px;padding:12px;border:1px dashed #f59e0b;border-radius:10px;background:#fffbeb;color:#78350f;">'
        + 'Nếu <b>đúng là đơn mới</b> (khách khác / mua thêm), em chịu trách nhiệm xác nhận: <b>' + a + ' + ' + b + ' = ?</b>'
        + '<input type="text" inputmode="numeric" data-dup="ans" autocomplete="off" placeholder="Nhập kết quả" style="margin-left:10px;width:120px;padding:7px 10px;border:1px solid #fcd34d;border-radius:8px;font-size:15px;">'
        + '</div></div>'
        + '<div style="padding:12px 20px;border-top:1px solid #e2e8f0;display:flex;gap:10px;justify-content:flex-end;">'
        + '<button type="button" data-dup="no" style="padding:9px 16px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;color:#334155;font-weight:600;cursor:pointer;">Không ra đơn (kiểm tra lại)</button>'
        + '<button type="button" data-dup="yes" disabled style="padding:9px 16px;border:none;border-radius:8px;background:#ea580c;color:#fff;font-weight:700;cursor:pointer;opacity:.45;">Vẫn ra đơn mới</button>'
        + '</div></div>';
      document.body.appendChild(ov);
      const q = (k) => ov.querySelector('[data-dup="' + k + '"]');
      const ok = () => Number(String(q("ans").value).trim()) === a + b;
      const done = (v) => { ov.remove(); resolve(v); };
      q("ans").addEventListener("input", () => { const r = ok(); q("yes").disabled = !r; q("yes").style.opacity = r ? "1" : ".45"; });
      q("ans").addEventListener("keydown", (e) => { if (e.key === "Enter" && ok()) { e.preventDefault(); done(true); } if (e.key === "Escape") done(false); });
      q("no").addEventListener("click", () => done(false));
      q("yes").addEventListener("click", () => { if (ok()) done(true); });
      setTimeout(() => q("ans").focus(), 50);
    });
  },

  /**
   * ─── GHI PHIẾU — THU TIỀN SAU (bán nợ) ────────────────────────────────
   *
   * Nút "Ghi (thu sau)" ở khu thanh toán. Đơn vẫn tạo + đẩy HTsoft y như
   * thường nhưng KHÔNG sinh phiếu thu (coi như bán nợ). Không mở modal thu
   * tiền mặt, không hỏi tiền khách đưa. Vẫn qua cổng thuế + kiểm giá như
   * submitOrder. Thu tiền của khách sau ở "Lịch sử thanh toán → thu thêm".
   */
  async ghiThuSau() {
    // Đối trừ (đổi trả) không dùng đường bán nợ — số tiền chênh phải thu ngay.
    if (typeof this.hasPendingExchangeReturn === "function" && this.hasPendingExchangeReturn()) {
      if (typeof this.showToast === "function") {
        this.showToast("warning", "Đơn đổi trả không dùng 'Ghi (thu sau)'. Vui lòng thanh toán phần chênh.");
      }
      return;
    }
    if (typeof this.giftApprovalCheckoutGate === "function") {
      const g = await this.giftApprovalCheckoutGate();
      if (!g.ok) {
        if (typeof this.showToast === "function") {
          this.showToast("warning", g.message || "Hoá đơn có quà tặng ngoài chưa được duyệt.");
        }
        return;
      }
    }
    if (typeof this.flushPromotionSelectionSync === "function") {
      this.flushPromotionSelectionSync();
    }
    if (typeof this.ensureCartTaxDeclared === "function" && !this.ensureCartTaxDeclared()) {
      return;
    }
    if (typeof this.ensureCartReady === "function") {
      const ready = await this.ensureCartReady({ actionLabel: "ghi nợ (thu sau)", force: true });
      if (!ready) return;
    }
    if (!this.ensureMinSaleTotal()) return;
    if (!(await this.confirmNotDuplicateSale())) return;
    if (typeof this.canSubmit === "function" && !this.canSubmit()) return;
    if (!window.confirm(
      "Ghi phiếu BÁN NỢ (thu tiền sau)?\n\nĐơn sẽ được tạo + đẩy HTsoft NHƯNG KHÔNG sinh phiếu thu. "
      + "Nhớ vào 'Lịch sử thanh toán' thu tiền của khách sau."
    )) {
      return;
    }
    // Bán nợ: không có tiền khách đưa / trả lại.
    this._creditSale = true;
    this.customerCashGiven = 0;
    this.customerCashChange = 0;
    this.processSubmitOrder();
  },

  /**
   * Số tiền phải thu, làm tròn về đồng — chỉ dùng cho modal tiền mặt.
   * Không đụng vào getTotalWithTax(): công thức tính tiền của đơn giữ nguyên,
   * ở đây chỉ chốt lại con số mà NVBH thu và trả lại cho khách.
   */
  getCashDueAmount() {
    return Math.max(0, Math.round(this.getTotalWithTax() || 0));
  },

  /*
   * ═══════════════════════════════════════════════════════════════════════
   * THU TIỀN MẶT: LÀM TRÒN LÊN NGHÌN, HAI CHIỀU ĐƯA — TRẢ LẠI
   * ═══════════════════════════════════════════════════════════════════════
   *
   * Ngoài quầy không còn tờ 500đ, nên đơn lẻ như 345.222 thì khách đưa
   * 346.000 rồi thôi. Hai điều quan trọng:
   *
   *   • TỔNG ĐƠN GIỮ NGUYÊN 345.222 — hoá đơn thuế và từng dòng hàng không
   *     đụng tới. Chỗ làm tròn chỉ là số tiền mặt trao tay.
   *   • Số nhân viên gõ ở đây quyết định PHIẾU THU (tiền thật vào két),
   *     nên tiền khách đưa và tiền trả lại đều phải là bội số 1.000 —
   *     không ai thối được 778đ.
   *
   * Thực nhận = khách đưa − trả lại. Chênh so với tổng đơn là phần công ty
   * hưởng do làm tròn (hoặc khách còn nợ nếu đưa thiếu).
   */
  CASH_ROUNDING_STEP: 1000,

  /** Làm tròn LÊN bội số 1.000 — không bao giờ làm tròn xuống để thiệt công ty */
  roundCashUp(amount) {
    const value = Math.max(0, Math.round(Number(amount) || 0));
    const step = this.CASH_ROUNDING_STEP;
    return Math.ceil(value / step) * step;
  },

  isCashMultipleOfStep(amount) {
    const value = Math.max(0, Math.round(Number(amount) || 0));
    return value % this.CASH_ROUNDING_STEP === 0;
  },

  /** Số tiền mặt gợi ý cho khách đưa: tổng đơn làm tròn lên nghìn */
  getCashSuggestedAmount() {
    return this.roundCashUp(this.getCashDueAmount());
  },

  /** Đơn có lẻ dưới 1.000 không — dùng để giải thích cho nhân viên */
  hasCashRoundingGap() {
    return this.getCashSuggestedAmount() > this.getCashDueAmount();
  },

  getCashRoundingGap() {
    return Math.max(0, this.getCashSuggestedAmount() - this.getCashDueAmount());
  },

  getCashGivenAmount() {
    return Math.max(0, this.parseCashInputValue(this.cashInputValue));
  },

  getCashChangeAmount() {
    return Math.max(0, this.parseCashInputValue(this.cashChangeValue));
  },

  /** Tiền thật vào két của đơn này */
  getCashActualReceived() {
    return Math.max(0, this.getCashGivenAmount() - this.getCashChangeAmount());
  },

  /** Thực nhận − tổng đơn: dương là công ty hưởng, âm là khách còn nợ */
  getCashBalanceDiff() {
    return this.getCashActualReceived() - this.getCashDueAmount();
  },

  /*
   * ═══════════════════════════════════════════════════════════════════════
   * KHÁCH ĐƯA — TRẢ LẠI: CHỈ LÀ CÁI MÁY TÍNH NHẨM CHO NHÂN VIÊN
   * ═══════════════════════════════════════════════════════════════════════
   *
   * Nhân viên gõ số khách vừa đưa, máy tính hộ phải thối lại bao nhiêu. Khách
   * đưa 800.000 cho đơn 757.778 thì trả lại 42.222 — nhẩm tay chỗ đó là chỗ hay
   * nhầm nhất trong cả ca.
   *
   * TIỀN GHI SỔ KHÔNG ĐỔI. Phiếu thu vẫn đúng bằng tổng đơn, vì:
   *
   *      thực nhận = khách đưa − trả lại = khách đưa − (khách đưa − tổng đơn)
   *                = tổng đơn
   *
   * Ô trả lại vì thế KHÔNG cho sửa: sửa được là phá mất đẳng thức trên, và
   * phiếu thu bắt đầu lệch hoá đơn. Chênh lệch tiền lẻ ngoài quầy là chuyện
   * giữa nhân viên và khách, hệ thống không ghi nhận.
   *
   * Số lẻ được phép (24.555 cũng nhận): tiền thối do người đếm, không phải do
   * máy làm tròn.
   */
  getCashChangeSuggestion() {
    const given = this.getCashGivenAmount();
    const due = this.getCashDueAmount();
    return Math.max(0, given - due);
  },

  /**
   * Nhân viên gõ vào ô "Khách đưa".
   *
   * Định dạng lại ngay (1.000.000 chứ không phải 1000000) và cập nhật luôn số
   * trả lại — hai con số phải khớp nhau từng nhịp gõ, để nhân viên nhìn là biết
   * phải thối bao nhiêu, không phải bấm gì thêm.
   */
  onCashGivenInput(event) {
    const raw = this.parseCashInputValue(event?.target?.value ?? this.cashInputValue);
    this.cashInputValue = raw > 0 ? this.formatNumber(raw) : '';
    this.setCashChangeAmount(this.getCashChangeSuggestion());
  },

  /** Tiền trả lại gợi ý theo số khách vừa đưa, đã làm tròn xuống nghìn */
  getSuggestedChangeAmount() {
    const raw = this.getCashGivenAmount() - this.getCashDueAmount();
    if (raw <= 0) {
      return 0;
    }

    // Thối cho khách thì làm tròn XUỐNG nghìn — phần lẻ công ty giữ
    return Math.floor(raw / this.CASH_ROUNDING_STEP) * this.CASH_ROUNDING_STEP;
  },

  /** Gán số khách đưa và tự điền luôn tiền trả lại tương ứng */
  setCashGivenAmount(amount) {
    const given = this.roundCashUp(amount);
    this.cashInputValue = this.formatCashInputValue(given);
    this.setCashChangeAmount(this.getSuggestedChangeAmount());
  },

  /**
   * Ô "Trả lại khách" LUÔN hiện một con số, kể cả 0.
   *
   * formatCashInputValue() trả về chuỗi rỗng khi bằng 0 — để rỗng ở đây thì
   * khách đưa đúng tiền (trả lại 0) sẽ bị luật "phải nhập đủ hai ô" chặn lại,
   * trong khi thực tế không có gì để nhập. Hiện số 0 vừa đúng, vừa cho nhân
   * viên thấy rõ là không phải thối đồng nào.
   */
  setCashChangeAmount(amount) {
    const value = Math.max(0, Math.round(Number(amount) || 0));
    this.cashChangeValue = this.formatNumber(value);
  },

  /**
   * Câu chặn nếu số tiền không đúng; rỗng nghĩa là cho đi tiếp.
   *
   * ── LUẬT CỦA BẢN NÀY ────────────────────────────────────────────────────
   * Thu ĐÚNG số tiền hoá đơn. Modal không còn ô nhập nào nên bình thường không
   * bao giờ sai — mấy dòng dưới chỉ là lưới an toàn phòng khi có ai đó sửa DOM
   * hoặc gọi thẳng hàm chốt đơn.
   *
   * Luật "chia hết 1.000đ" của bản cũ đã BỎ: giờ số thu bám đúng hoá đơn, mà
   * hoá đơn có chiết khấu thì hay ra số lẻ (429.999) — giữ luật đó lại là chặn
   * oan chính những đơn hợp lệ.
   */
  getCashValidationError() {
    const due = this.getCashDueAmount();
    const given = this.getCashGivenAmount();

    // Đơn 0đ (toàn hàng tặng) vẫn phải ra được đơn
    if (due <= 0) {
      return '';
    }

    /*
     * Chỉ chặn đúng một trường hợp: khách đưa THIẾU.
     *
     * Đưa thiếu là bán nợ, mà bản này không bán nợ. Đưa thừa thì không sao —
     * phần thừa thối lại ngay, tiền ghi sổ vẫn đúng bằng hoá đơn.
     */
    if (given < due) {
      return `Khách đưa đang thiếu ${this.formatNumber(due - given)}đ so với hoá đơn.`;
    }

    return '';
  },

  /*
   * ═══════════════════════════════════════════════════════════════════════
   * THU ĐÚNG SỐ TIỀN HOÁ ĐƠN — KHÔNG NỢ, KHÔNG THỐI
   * ═══════════════════════════════════════════════════════════════════════
   *
   * Phiên bản này chỉ quản TIỀN BÁN, không quản két nữa. Bước thu tiền vì thế
   * rút còn một nhịp XÁC NHẬN: đơn 135.000 thì ghi nhận đúng 135.000.
   *
   * Modal không còn ô nhập nào — số tiền chốt ngay tại đây. Nhờ vậy bill in ra
   * luôn đúng bằng số ghi trong sổ, không đơn nào lệch.
   *
   * Muốn cho nhập tay trở lại thì dựng lại hai ô trong pos-layout-tailwind.php
   * và trả hàm này về setCashGivenAmount() như cũ.
   */
  openCashInputModal() {
    const due = this.getCashDueAmount();
    // Điền sẵn ĐÚNG tiền hoá đơn: khách đưa vừa đủ là trường hợp hay gặp nhất,
    // lúc đó nhân viên chỉ việc Enter. Cần sửa thì ô đang bôi đen sẵn.
    this.cashInputValue = this.formatCashInputValue(due);
    this.setCashChangeAmount(0);
    this.customerCashGiven = 0;
    this.showCashInputModal = true;
    this.focusCashInputField();
  },

  focusCashInputField() {
    this.$nextTick(() => {
      const input = this.$refs?.cashInputField;
      if (!input) return;

      input.focus();
      // Bôi đen sẵn số tiền gợi ý: NVBH gõ đè luôn số khách đưa, không phải
      // xoá tay. Trước đây chỉ focus (con trỏ ở cuối) nên số gõ vào bị NỐI
      // vào tổng tiền -> ra những số hàng tỷ.
      input.select();
    });
  },

  handleCashInputChange(event) {
    const input = event?.target;
    if (!input) return;

    const rawValue = String(input.value || "");
    const caretPos = input.selectionStart ?? rawValue.length;
    // Đếm theo số chữ số đứng trước con trỏ, vì dấu phân cách hàng nghìn
    // sẽ đổi vị trí sau khi format lại.
    const digitsBeforeCaret = rawValue
      .slice(0, caretPos)
      .replace(/\D/g, "").length;

    const formatted = this.formatCashInputValue(rawValue);
    this.cashInputValue = formatted;

    /*
     * GÕ TỚI ĐÂU, TIỀN TRẢ LẠI TỰ TÍNH TỚI ĐÓ.
     *
     * Trước đây chỉ nút mệnh giá mới cập nhật ô trả lại, còn gõ tay thì ô dưới
     * đứng im — nhân viên gõ 600.000 cho hoá đơn 450.000 mà ô trả lại vẫn 0,
     * bấm xác nhận là thu dôi 150.000 oan cho khách.
     *
     * Vẫn sửa tay được: chỉ khi ô "Khách đưa" đổi thì số này mới được tính lại.
     */
    this.setCashChangeAmount(this.getSuggestedChangeAmount());

    this.$nextTick(() => {
      if (input.value !== formatted) {
        input.value = formatted;
      }

      // Trả con trỏ về đúng chỗ đang gõ, nếu không nó nhảy về cuối chuỗi
      // sau mỗi phím và NVBH sửa số ở giữa sẽ ra kết quả sai.
      let nextCaret = 0;
      let seenDigits = 0;
      while (nextCaret < formatted.length && seenDigits < digitsBeforeCaret) {
        if (/\d/.test(formatted[nextCaret])) {
          seenDigits += 1;
        }
        nextCaret += 1;
      }
      input.setSelectionRange(nextCaret, nextCaret);
    });
  },

  /**
   * Gõ tay ô "Trả lại khách".
   *
   * Giữ số 0 hiện trên ô (formatCashInputValue biến 0 thành chuỗi rỗng, gõ số
   * 0 mà ô tự trống thì rất khó hiểu), nhưng XOÁ TRẮNG thì vẫn để trống — đó
   * là tín hiệu để luật "phải nhập đủ hai ô" chặn lại.
   */
  handleCashChangeInput(event) {
    const raw = String(event?.target?.value ?? '');
    const digits = raw.replace(/\D/g, '');

    this.cashChangeValue = digits === ''
      ? ''
      : this.formatNumber(parseInt(digits, 10) || 0);
  },

  /**
   * Rời khỏi ô "Trả lại khách" mà vẫn đang để trống (gõ dở rồi xoá, hoặc lỡ
   * tay xoá số điền sẵn) — điền lại số gợi ý cho NVBH THẤY RÕ con số đang
   * dùng, thay vì để ô trống rồi âm thầm tính ngầm bên trong
   * (getCashChangeAmount() vẫn rơi về đúng số này dù ô có trống hay không).
   */
  handleCashChangeBlur() {
    if (!this.isCashAmountFilled(this.cashChangeValue)) {
      this.setCashChangeAmount(this.getSuggestedChangeAmount());
    }
  },

  /** Ô tiền đã được nhập chưa — rỗng khác hẳn với số 0 */
  isCashAmountFilled(value) {
    return String(value ?? '').trim() !== '';
  },

  /**
   * Enter trong ô "Số tiền khách đưa".
   * Nếu đang có modal xác nhận đè lên (vd hỏi lại khi tiền thối quá lớn) thì
   * Enter phải chốt modal đó, chứ không chạy lại vòng xác nhận tiền mặt.
   */
  handleCashInputEnter() {
    if (this.showConfirmModal) {
      this.confirmAction();
      return;
    }

    this.confirmCashInput();
  },

  /**
   * Chốt modal thu tiền mặt.
   *
   * Bản này thu ĐÚNG số tiền hoá đơn nên không còn gì để hỏi lại: không có
   * "khách trả thiếu", không có "gõ nhầm số khổng lồ", không có thu dôi. Bấm
   * xác nhận là ra đơn.
   *
   * Mấy nhánh cảnh báo cũ đã bỏ hẳn thay vì để đó cho chắc — chúng không bao
   * giờ chạy được nữa, và code chết ở khâu tiền là thứ dễ làm người sau hiểu
   * nhầm rằng hệ thống vẫn cho bán nợ.
   */
  confirmCashInput() {
    if (this.getCashValidationError()) {
      return;
    }

    this.finalizeCashInput(this.getCashGivenAmount());
  },

  /**
   * @param {number} given Số khách đưa. Truyền tổng đơn vào là luồng "không
   *        hỏi gì thêm" (đối trừ đổi trả) — lúc đó không phải thối đồng nào.
   */
  finalizeCashInput(given) {
    const due = this.getCashDueAmount();
    const paid = Math.max(due, Math.round(Number(given) || 0));

    this.showCashInputModal = false;
    this.customerCashGiven = paid;

    /*
     * Trả lại = khách đưa − tổng đơn. Đúng công thức này thì thực nhận (khách
     * đưa − trả lại) luôn bằng tổng đơn, nên phiếu thu không bao giờ lệch hoá
     * đơn dù nhân viên gõ số khách đưa là bao nhiêu.
     */
    this.customerCashChange = Math.max(0, paid - due);

    this.processSubmitOrder();
  },
  parseCashInputValue(value) {
    // Số truyền vào từ code (tổng tiền hoá đơn) phải LÀM TRÒN, không được
    // bóc chữ số. Tổng tiền hay lẻ thập phân do sai số dấu phẩy động
    // (vd 277999.9998); nếu strip /\D/ thì "277999.9998" -> 2779999998,
    // đúng con số hàng tỷ mà NVBH gặp.
    if (typeof value === 'number') {
      return Number.isFinite(value) ? Math.max(0, Math.round(value)) : 0;
    }

    // Chuỗi do NVBH gõ vào ô: bỏ dấu phân cách hàng nghìn rồi lấy phần số.
    return parseInt(String(value ?? '').replace(/\D/g, ''), 10) || 0;
  },

  formatCashInputValue(value) {
    const amount = this.parseCashInputValue(value);
    return amount > 0 ? this.formatNumber(amount) : '';
  },

  processSubmitOrder() {
    if (this.isSavingOrder || this.isVerifyingBankTransfer) {
      return;
    }

    this.resetReceiptWorkflowState();
    const time = new Date();
    const currentInvoiceCode =
      typeof this.getCurrentInvoiceMeta === "function"
        ? String(this.getCurrentInvoiceMeta()?.invoiceCode || "").trim()
        : "";
    this.receiptNo =
      currentInvoiceCode ||
      `HD1_${time.getTime().toString(36).toUpperCase().slice(-5)}`;
    this.receiptDate = this.formatDate(time);
    const splitQrRow =
      typeof this.getPrimarySplitQrRow === "function"
        ? this.getPrimarySplitQrRow()
        : null;

    const total = Math.round(this.getTotalWithTax() || 0);
    const isExchangeCheckout =
      typeof this.hasPendingExchangeReturn === "function" && this.hasPendingExchangeReturn();

    if (isExchangeCheckout && this.paymentMethod === "cash") {
      /*
       * Đối trừ: "khách đưa" không còn nghĩa như bán thường (không có ô nhập
       * tiền mặt, không hỏi thối lại) — chỉ còn đúng PHẦN CHÊNH. 0đ nghĩa là
       * khách không phải trả thêm gì, KHÔNG được coi là "chưa nhập gì, lấy
       * cả tổng đơn" như nhánh dưới — dòng đối trừ (tiền mặt, bằng phiếu
       * hoàn) đã tự chốt riêng ở server.
       */
      const extra = Math.max(
        0,
        Math.round(Number(this.getPendingExchangeDifference?.() || 0)),
      );
      this.cash = extra;
      this.change = 0;
      this.customerCashGiven = extra;
    } else if (this.paymentMethod === "cash") {
      const given = this.customerCashGiven || 0;
      this.cash = given > 0 ? given : total;
      this.change = given > 0 ? given - total : 0;
    }

    this.isSavingOrder = true;
    this.saveOrderToServer()
      .then((result) => {
        this.isSavingOrder = false;
        if (!result?.success && (result?.sessionExpired || this.showSessionExpiredModal)) {
          return;
        }
        if (!result?.success) {
          // Đường thường trả result.message; đường đổi trả trả result.data.message.
          // Lấy cả hai để hiện đúng câu lỗi thân thiện (vd hết tồn) từ HTsoft.
          const errMsg = result?.message || result?.data?.message || "Lưu đơn thất bại";
          const errCode = result?.data?.code || result?.code || "";

          /*
           * CỔNG HTsoft (server) chặn vì giá/thuế/ĐVT trên HTsoft khác giỏ — HTsoft
           * là gốc. Nạp lại giá THẬT vào giỏ bằng đúng cổng kiểm tra lúc bấm
           * Thanh toán (ensureCartReady force → live=1): giỏ tự sửa + hiện bảng
           * thay đổi để thu ngân xác nhận với khách rồi bấm lại.
           */
          if (errCode === "htsoft_price_mismatch" && typeof this.ensureCartReady === "function") {
            // force tự hỏi lại server cho MỌI mã trong giỏ (live=1) — không xoá cache
            // cấu hình ĐVT (xem chú thích fetchSaleUnitConfigsBySkus ở pos-cart.js).
            this._lastCartVerifyAt = 0;
            this.ensureCartReady({ force: true, actionLabel: "thanh toán" }).catch(() => {});
          }

          this.showToast("error", errMsg);
          return;
        }
        if (typeof this.ingestPrefetchedSaleCodes === "function") {
          this.ingestPrefetchedSaleCodes(result.data || {});
        }

        if (typeof window.tgsPosNotifyDataChanged === "function") {
          window.tgsPosNotifyDataChanged({
            entity: "sale",
            order_id: Number(result.data?.order_id || 0),
          });
        }

        const isWooGateway = this.paymentMethod.startsWith("ttck_up_");
        const requiresQrPayment =
          result.data?.requires_qr_payment === true ||
          result.data?.requires_qr_payment === 1;

        // Snapshot trước khi clear (vẫn cần để in receipt sau này)
        this.lastOrderCart = JSON.parse(
          JSON.stringify(this.getCurrentTab().cart || []),
        );
        this.lastOrderCustomer = this.hasIdentifiedCustomer()
          ? { ...this.selectedCustomer }
          : null;
        this.lastOrderPayment = {
          cash: this.cash,
          change: this.change,
          customerCashGiven: this.customerCashGiven || 0,
          paymentMethod: this.paymentMethod,
          // Tên cổng thanh toán ("QR Vietinbank"...) phải chụp lại ngay đây.
          // Bán xong là giỏ bị xóa và selectedGateway về null, lúc dựng bill
          // không còn chỗ nào tra ra tên nữa.
          paymentLabel: this.getCurrentPaymentGatewayLabel(),
          isSplitPayment: this.isSplitPayment || false,
          splitPayments: this.isSplitPayment
            ? JSON.parse(JSON.stringify(this.splitPayments))
            : [],
        };
        this.lastOrderPromotions = JSON.parse(
          JSON.stringify(this.getEffectiveAppliedPromotions()),
        );
        this.lastOrderDiscount = this.totalDiscount;
        this.lastOrderLoyaltyPoints = this.getTotalLoyaltyPoints();
        this.lastOrderGiftProducts = this.getEffectiveGiftProducts();
        this.lastOrderPointsUsed = this.pointsToDeduct;

        // Đối với hóa đơn còn chờ xác nhận QR:
        // KHÔNG xóa giỏ/khách/quà ở bước này. Sẽ xóa sau khi xác nhận thanh toán.
        const shouldPreservePendingInvoice =
          requiresQrPayment && (isWooGateway || !!splitQrRow);

        if (!shouldPreservePendingInvoice) {
          // SNAPSHOT giỏ TRƯỚC khi xóa: luồng tiền mặt/non-QR xóa giỏ NGAY ở đây,
          // rồi mới đẩy HTsoft trong openPaidReceiptWithViettelReview(). Nếu ĐẨY LỖI
          // (hết tồn/kết nối...) thì restoreCartAfterPushFail() khôi phục lại giỏ để
          // nhân viên thấy hàng & bấm "Đẩy lại", KHÔNG phải nhập lại từ đầu.
          try {
            this._pushFailSnapshot = {
              cart: JSON.parse(JSON.stringify(this.getCurrentTab().cart || [])),
              customer: this.selectedCustomer
                ? JSON.parse(JSON.stringify(this.selectedCustomer))
                : null,
            };
          } catch (e) {
            this._pushFailSnapshot = null;
          }
          this.clearCart();
          this.clearCustomer();
          this.clearSelectedRewards();
          if (typeof this.resetCurrentTabInvoiceMeta === "function") {
            this.resetCurrentTabInvoiceMeta();
          }
        }

        if (result.data?.sale_code) {
          this.receiptNo = result.data.sale_code;
        }
        // KHÔNG báo "số phiếu chuyển sang …" nữa: mã local chỉ là placeholder
        // tạm, số phiếu THẬT do HTsoft cấp và đã ghi lại vào local_ledger_code
        // sau khi đẩy (HTsoft là gốc). Báo mã local ở đây chỉ gây nhầm.
        this.lastOrderInfo = result.data || {};
        this.lastOrderLoyaltyPoints = Number(
          this.lastOrderInfo?.points_earned ??
            this.lastOrderInfo?.loyalty_points_earned ??
            this.lastOrderLoyaltyPoints ??
            0,
        );
        if (Array.isArray(this.lastOrderInfo?.applied_promotions)) {
          this.lastOrderPromotions = JSON.parse(
            JSON.stringify(this.lastOrderInfo.applied_promotions),
          );
        }
        if (Array.isArray(this.lastOrderInfo?.gift_products)) {
          this.lastOrderGiftProducts = JSON.parse(
            JSON.stringify(this.lastOrderInfo.gift_products),
          );
        }

        if (
          Array.isArray(this.lastOrderInfo?.issued_vouchers) &&
          this.lastOrderInfo.issued_vouchers.length > 0
        ) {
          this.showToast(
            "success",
            `Đã phát ${this.lastOrderInfo.issued_vouchers.length} voucher đổi điểm`,
          );
        }

        if (splitQrRow) {
          if (result.data?.qr_url) {
            this.qrModalMode = "payment";
            this.qrImageUrl = result.data.qr_url || "";
            this.qrOrderId = result.data?.wc_order_id || 0;
            this.qrSaleLedgerId = result.data?.order_id || 0;
            this.selectedGateway =
              (this.wooGateways || []).find((item) => item.id === splitQrRow.method) || null;
            this.qrGatewayInfo = result.data?.gateway_info || {
              amount: Number(splitQrRow.amount || 0),
              account_number: this.bankInfo?.accountNo || "",
              account_name: this.bankInfo?.accountName || "",
              content: result.data?.sale_code || this.receiptNo || "POS",
            };
            this.showQRModal = true;
            this.armQrCountdown({
              expiresAtTs: result.data?.qr_expires_at_ts,
              serverNowTs: result.data?.qr_server_now_ts,
            });
            this.startVtbPolling({
              payment_id:       this.qrOrderId,
              qr_expires_at_ts: Number(result.data?.qr_expires_at_ts || 0)
                                 || (Math.floor(Date.now() / 1000) + 300),
            });
          } else {
            this.openSplitGatewayQr(splitQrRow);
          }
        } else if (isWooGateway || this.paymentMethod === "transfer") {
          if (isWooGateway) {
            this.qrImageUrl = result.data?.qr_url || "";
            this.qrOrderId = result.data?.wc_order_id || 0;
            this.qrSaleLedgerId = result.data?.order_id || 0;
            this.qrGatewayInfo = result.data?.gateway_info || null;
            this.armQrCountdown({
              expiresAtTs: result.data?.qr_expires_at_ts,
              serverNowTs: result.data?.qr_server_now_ts,
            });
            // Bắt đầu search VietinBank ngay khi QR xuất hiện.
            this.startVtbPolling({
              payment_id:       this.qrOrderId,
              qr_expires_at_ts: Number(result.data?.qr_expires_at_ts || 0)
                                 || (Math.floor(Date.now() / 1000) + 300),
            });
          } else {
            this.generateQRCode();
            this.qrSaleLedgerId = 0;
            this.qrGatewayInfo = null;
            this.armQrCountdown({});
          }

          this.showQRModal = true;
        } else {
          this.openPaidReceiptWithViettelReview();
        }

        if (this.isMobile && this.mobileCartExpanded) {
          this.collapseMobileCart();
        }
      })
      .catch(() => {
        this.isSavingOrder = false;
        if (this.showSessionExpiredModal) {
          return;
        }
        this.showToast("error", "Không thể lưu đơn hàng");
      });
  },

  saveOrderToServer() {
    // BÁN NỢ (Ghi thu sau): đọc-và-xoá cờ NGAY để đơn kế tiếp không dính. Gửi
    // credit_sale=1 -> server tạo đơn + đẩy HTsoft nhưng KHÔNG sinh phiếu thu.
    const creditSale = !!this._creditSale;
    this._creditSale = false;

    /*
     * ─── HOÁ ĐƠN ĐANG ĐỐI TRỪ THÌ ĐI ĐƯỜNG KHÁC ─────────────────────────
     *
     * Rẽ nhánh ở ĐÚNG MỘT CHỖ này thay vì rải if khắp luồng thanh toán: mọi
     * đường chốt đơn (bấm Thanh toán, phím tắt, in bill) đều đi qua đây, nên
     * kẹp ở đây là không có ngả nào lọt.
     *
     * Trả về cùng hình dạng { success, data } nên phần gọi ở trên không cần
     * biết mình vừa tạo một phiếu hay hai.
     */
    if (typeof this.hasPendingExchangeReturn === "function"
      && this.hasPendingExchangeReturn()) {
      return this.submitExchangeReturn();
    }

    const tab = this.getCurrentTab();
    const orderCustomer = this.hasIdentifiedCustomer()
      ? this.normalizeCustomer(this.selectedCustomer)
      : null;
    const orderTotal = Math.round(this.getTotalWithTax() || 0);
    const effectiveGiftProducts = this.getEffectiveGiftProducts();
    const effectiveAppliedPromotions = this.getEffectiveAppliedPromotions(
      this.appliedPromotions,
      effectiveGiftProducts,
    );

    const orderCartItems = Array.isArray(tab?.cart) ? tab.cart : [];
    const saleCartItems = this.getBackendCartItems(orderCartItems);
    // Backend đã có luồng riêng thêm quà khuyến mãi từ gift_products với giá 0.
    // Nếu còn map promotionGiftShadow vào products thì cùng một món quà sẽ bị lưu
    // như hàng thường, mang theo giá gốc của sản phẩm.
    const displaySaleItems = this.getDisplayCartItems(saleCartItems);
    const products = [];
    for (const item of displaySaleItems) {
      const tgs_product_id = item.tgsProductId || item.productId;
      const isHtSoft = item.htsoft_discount != null;
      const giftScope = String(
        item.giftScope || item.gift_scope ||
        (item.tgsPosGiftPending ? "order" :
          (item.giftParentSku || item.sourceCartKey || item.promotionGiftSourceCartKey
            ? "line" : "order")),
      ).toLowerCase() === "line" ? "line" : "order";
      const giftParentCartKey = String(
        item.giftParentCartKey || item.parentCartKey || item.sourceCartKey ||
        item.promotionGiftSourceCartKey || "",
      );
      const giftParentProductId = item.giftParentProductId || item.parentProductId || null;
      const giftParentSku = String(item.giftParentSku || item.parentSku || item.buySku || "");
      const giftParentResolution = String(
        item.giftParentResolution || item.parentResolution ||
        (giftScope === "order"
          ? "order"
          : (giftParentCartKey
            ? "source_cart_key"
            : (giftParentProductId ? "parent_product_id" : (giftParentSku ? "buy_sku" : "ambiguous")))),
      );

      // HTSoft items: không gộp (mỗi dòng có CK% riêng)
      // Normal items: gộp các dòng cùng product_id
      if (isHtSoft) {
        // HTSoft item: tính sẵn các giá trị trước thuế để TGS API lưu đúng
        const priceWithTax = parseFloat(item.price || 0);
        const ck = parseFloat(item.htsoft_discount || 0);
        const qty = parseFloat(item.qty || 0);
        // Thuế suất đi theo mã hàng (global_product_tax), không có mặc định 8%.
        const taxPct = parseFloat(item.tax ?? 0) || 0;
        const divisor = 1 + taxPct / 100;
        const priceBeforeTax = Math.round(priceWithTax / divisor);
        const priceAfterDiscBefore = Math.round(priceBeforeTax * (1 - ck / 100));
        const discAmountBefore = Math.round(priceBeforeTax * (ck / 100)) * qty;
        const taxAfterDisc = Math.round(priceAfterDiscBefore * (taxPct / 100) * qty);

        products.push({
          product_id: tgs_product_id,
          quantity: qty,
          price: priceBeforeTax,          // đơn giá trước thuế → cột price trong DB
          tax_percent: taxPct,
          tax_amount: taxAfterDisc,       // tiền thuế sau CK × SL
          subtotal_no_vat: priceBeforeTax * qty, // để TGS API không auto-tách giá
          discount_value: ck,             // CK%
          discount_type: "percent",
          discount_amount: discAmountBefore, // tiền CK trước thuế × SL
          // Ba trường CK/thuế "sau thuế" và "trước CK" đã bỏ: server không còn
          // lưu, và đều suy ra được từ price + discount_amount + tax_percent.
          lot_barcodes: item.lotBarcodes || [],
          note: item.note || "HTSoft import",
          is_gift: item.gift_type ? 1 : 0,                     // mã Z → local_ledger_item_gift_type=1
          is_under24_promo_danger: item.gift_type ? 1 : 0,     // mã Z → loại khỏi API cục thuế
          gift_scope: giftScope,
          gift_parent_cart_key: giftParentCartKey,
          gift_parent_product_id: giftParentProductId,
          gift_parent_sku: giftParentSku,
          gift_parent_resolution: giftParentResolution,
          promotion_id: item.promoId || "",
          promotion_type: item.promotionType || item.promoType || "",
          _is_htsoft: true,
        });
      } else {
        const qty = parseFloat(item.qty || 0);
        const saleQty = Math.max(0, Number(this.getDisplayQtyByUnit(item) || 0));
        const saleUnitRatio = Math.max(
          1,
          Number(this.getSelectedSaleUnitRatio(item) || 1),
        );
        const saleUnitName =
          item.selectedSaleUnit || item.baseSaleUnit || item.unit || "";
        const priceWithTax = parseFloat(item.price || 0);
        /*
         * Thuế suất đi theo mã hàng, lấy từ `global_product_tax` lúc nạp danh
         * sách sản phẩm. KHÔNG có mặc định 8%: dòng thiếu thuế suất đã bị
         * ensureCartTaxDeclared() chặn từ đầu submitOrder, và server chặn lần
         * nữa. Số 0 ở đây chỉ là giá trị an toàn cho phép tính, không phải
         * "đoán 0%".
         */
        const parsedTax = Number(item.tax);
        const taxPct = Number.isFinite(parsedTax) ? parsedTax : 0;
        const divisor = 1 + taxPct / 100;
        const lineTotalWithTax = Math.round(priceWithTax * qty);
        const lineDiscountWithTax = Math.max(
          0,
          Math.round(this.getCartItemPromotionDiscount(item) || 0),
        );
        const finalLineTotalWithTax = Math.max(0, lineTotalWithTax - lineDiscountWithTax);

        // Ưu tiên giá trước thuế lấy từ DB để tổng tiền không bị lệch do làm
        // tròn khi bán nhiều SL — NHƯNG chỉ khi nó dựng lại đúng giá đang bán.
        //
        // Giá trong DB có thể cũ hơn giá bán trên POS. Khi đó dòng
        // Math.min() bên dưới kẹp tiền trước thuế về theo giá DB cũ, còn
        // tiền thuế nuốt trọn phần chênh. Ví dụ có thật: bán 980.000 (VAT 8%)
        // nhưng DB còn giá 760.000 -> lưu vào phiếu 703.704 trước thuế +
        // 276.296 tiền thuế (đúng ra là 907.407 + 72.593). Tổng thu vẫn đúng
        // 980.000 nên không ai thấy, cho tới khi mở lại đơn: bill in lại dựng
        // giá từ 703.704 x 1,08 và ra 760.000, lệch hẳn tổng tiền của chính
        // hóa đơn đó. Tiền thuế sai còn đi vào dữ liệu kê khai.
        const derivedPriceBeforeTax =
          taxPct > 0 ? Math.round(priceWithTax / divisor) : priceWithTax;
        let priceBeforeTax = parseFloat(item.priceBeforeTax || item.price_before_tax || 0);
        const dbPriceMatchesSellingPrice =
          priceBeforeTax > 0 &&
          Math.abs(Math.round(priceBeforeTax * divisor) - Math.round(priceWithTax)) <= 2;
        if (!dbPriceMatchesSellingPrice) {
          priceBeforeTax = derivedPriceBeforeTax;
        }

        const subtotalNoVatBeforeDiscount = Math.round(priceBeforeTax * qty);
        let subtotalNoVat = taxPct > 0
          ? Math.max(0, Math.round(finalLineTotalWithTax / divisor))
          : finalLineTotalWithTax;
        subtotalNoVat = Math.min(subtotalNoVatBeforeDiscount, subtotalNoVat);
        let taxAmount = Math.max(0, finalLineTotalWithTax - subtotalNoVat);
        if (taxPct <= 0) {
          subtotalNoVat = finalLineTotalWithTax;
          taxAmount = 0;
        }

        const discountAmountBeforeTax = Math.max(
          0,
          subtotalNoVatBeforeDiscount - subtotalNoVat,
        );
        const unitDiscountBeforeTax = qty > 0 ? discountAmountBeforeTax / qty : 0;
        const unitPriceAfterDiscount = qty > 0 ? subtotalNoVat / qty : priceBeforeTax;
        const promotionDiscountMeta =
          typeof this.getCartItemPromotionMeta === "function"
            ? this.getCartItemPromotionMeta(item)
            : null;
        const hasFixedBundleDiscount =
          Array.isArray(promotionDiscountMeta?.details) &&
          promotionDiscountMeta.details.some(
            (detail) => String(detail?.kind || "") === "fixed_bundle",
          );

        products.push({
          product_id: tgs_product_id,
          quantity: qty,
          // Keep pre-tax/tax at line-level rounded values to avoid decimal drift (e.g. 99,999.407).
          price: priceBeforeTax,
          tax_percent: taxPct,
          tax_amount: taxAmount,
          subtotal_no_vat: subtotalNoVat,
          price_after_discount: unitPriceAfterDiscount,
          discount_type: discountAmountBeforeTax > 0 ? (hasFixedBundleDiscount ? "vnd_line" : "vnd") : "",
          discount_value: discountAmountBeforeTax > 0 ? (hasFixedBundleDiscount ? discountAmountBeforeTax : unitDiscountBeforeTax) : 0,
          discount_amount: discountAmountBeforeTax,
          lot_barcodes: item.lotBarcodes || [],
          note: item.note || "Bán lẻ theo đơn POS",
          is_gift: item.gift_type ? 1 : 0,
          /*
           * Quà thủ công không mặc nhiên là mã Z; luồng mã Z hiện có tự nhận
           * diện theo SKU. Cờ "danger" này chỉ để đánh dấu quà thêm NGOÀI hai
           * luồng ĐÃ CÓ KIỂM SOÁT (khuyến mãi tự động, "Khuyến mại thủ công"
           * yêu cầu lý do + dòng cha) — màn Kiểm tra hàng trước khi gửi thuế
           * mặc định BỎ TÍCH các dòng này để kế toán tự soát.
           *
           * Quà "chờ kế toán duyệt" (tgsPosGiftPending, pos-gift-approval.js)
           * CŨNG đã qua kiểm soát — không được Thanh toán nếu kế toán chưa
           * bấm Duyệt — nên KHÔNG cần đánh dấu "danger" nữa: mặc định GỬI
           * THUẾ như hàng thường, kế toán tự bỏ tích ở màn review nếu muốn
           * chuyển bill Z. Luật sữa dưới 24 tháng (is_under24Main) không đi
           * qua cờ này — vẫn khoá cứng như cũ, không bị ảnh hưởng.
           */
          is_under24_promo_danger: item.gift_type && !item.manualPromotionGift && !item.tgsPosGiftPending ? 1 : 0,
          gift_scope: giftScope,
          gift_parent_cart_key: giftParentCartKey,
          gift_parent_product_id: giftParentProductId,
          gift_parent_sku: giftParentSku,
          gift_parent_resolution: giftParentResolution,
          promotion_id: item.promoId || "",
          promotion_type: item.promotionType || item.promoType || "",
          // Server đọc cờ này để KHÔNG suy diễn "quà dưới 24 tháng" qua CHÍNH
          // mã của quà (không có dòng cha để biết "đi kèm" hàng nào) — vẫn
          // khoá bình thường nếu đơn có hàng chính thật sự dưới 24 tháng.
          // Xem class-tgs-pos-order-handler.php.
          is_manual_gift_pending: item.tgsPosGiftPending ? 1 : 0,
          sku: item.sku || "",
          unit: item.unit || item.baseSaleUnit || "",
          unit_quantity: saleQty,
          unit_ratio: saleUnitRatio,
          unit_name: saleUnitName,
          promotion_discount_meta: promotionDiscountMeta,
          manual_promotion:
            typeof this.getManualPromotionPayload === "function"
              ? this.getManualPromotionPayload(item)
              : null,
        });
      }
    }

    const formData = new FormData();
    formData.append("action", "tgs_pos_save_order");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");
    formData.append("items", JSON.stringify(orderCartItems));
    formData.append("products", JSON.stringify(products));
    formData.append("total", orderTotal);
    formData.append("payment_method", this.paymentMethod);
    formData.append("credit_sale", creditSale ? "1" : "0");
    formData.append("cash", this.cash);
    formData.append("change", this.change);
    formData.append("customer_cash_given", this.customerCashGiven || 0);
    /*
     * Tiền trả lại do NHÂN VIÊN CHỐT ở modal thu tiền, không suy ra từ hiệu số:
     * hoá đơn lẻ 345.222, khách đưa 346.000 thì không thối 778đ — phần lẻ nằm
     * lại trong két. Số này quyết định phiếu thu (tiền thật vào két).
     */
    formData.append("customer_cash_change", this.customerCashChange || 0);
    formData.append("receipt_no", this.receiptNo);
    formData.append("customer_id", orderCustomer?.id || "");
    formData.append("tgs_person_id", orderCustomer?.tgs_person_id || "");
    formData.append("customer_phone", orderCustomer?.phone || "");
    formData.append("customer_name", orderCustomer?.name || "");
    formData.append("customer_email", orderCustomer?.email || "");
    formData.append("customer_address", orderCustomer?.address || "");
    formData.append(
      "customer_tax_code",
      orderCustomer?.tax_code || orderCustomer?.local_ledger_person_tax_code || "",
    );
    formData.append(
      "checkout_token",
      this.getCurrentInvoiceMeta?.()?.checkoutToken || "",
    );

    formData.append("order_note", this.orderNote || "");
    // Nguồn bán — server chuẩn hoá lại theo TGS_POS_Sale_Source rồi mới ghi
    formData.append(
      "sale_source",
      this.getCurrentInvoiceMeta?.()?.saleSource || "",
    );
    // Lý do xuất — server chuẩn hoá lại theo TGS_POS_Export_Reason rồi mới ghi
    formData.append(
      "export_reason",
      this.getCurrentInvoiceMeta?.()?.exportReason || "",
    );

    if (this.isSplitPayment && this.splitPayments.length > 0) {
      formData.append("is_split_payment", "1");
      formData.append(
        "split_payments",
        JSON.stringify(
          this.splitPayments
            .filter((r) => r.amount > 0)
            .map((r) => ({
              method: r.method,
              amount: r.amount,
              label: r.label,
            })),
        ),
      );
    }

    formData.append(
      "discount",
      this.calculatePromotionDiscountTotal(effectiveAppliedPromotions) || 0,
    );
    formData.append("discount_type", "amount");
    formData.append(
      "applied_promotions",
      JSON.stringify(
        effectiveAppliedPromotions.map((p) => ({
          id: p.id,
          name: p.name,
          type: p.type,
          code: p.code || "",
          priority: p.priority || 0,
          allow_with_other_policies: p.allow_with_other_policies ? 1 : 0,
          discount_amount: p.calculated_result?.discount_amount || 0,
          points_earned: p.calculated_result?.points_earned || 0,
          appliedViaCoupon: p.appliedViaCoupon || false,
          rule_summary: p.rule_summary || "",
          rule_badges: p.rule_badges || [],
          calculated_result: p.calculated_result || {},
        })),
      ),
    );

    const giftProducts = effectiveGiftProducts;
    formData.append("gift_products", JSON.stringify(giftProducts));
    formData.append(
      "gift_product_lots",
      JSON.stringify(this.giftProductLots || {}),
    );

    formData.append("points_used", this.pointsToDeduct);
    formData.append("selected_rewards", JSON.stringify(this.selectedRewards));

    const hasHtSoftItems = (tab.cart || []).some((item) => item.htsoft_mode);
    if (this.htSoftImportMode || hasHtSoftItems) {
      formData.append("is_htsoft_import", "1");

      // ── HTSoft log payload ──────────────────────────────────────────
      // Lệch giá: so sánh giá thực tế trong giỏ vs db_price_after_tax lúc thêm sản phẩm.
      // Bắt được cả trường hợp scan HTSoft thành công lẫn trường hợp upload ảnh thủ công
      // (server scan lỗi) mà nhân viên tự nhập/điều chỉnh giá khác giá DB.
      const _priceDiff = (tab.cart || [])
        .filter((item) => item.db_price_after_tax != null
          && parseFloat(item.price) !== parseFloat(item.db_price_after_tax))
        .map((item) => ({
          sku:           item.sku   || '',
          name:          item.name  || '',
          invoice_price: parseFloat(item.price),
          db_price:      parseFloat(item.db_price_after_tax),
        }));

      const activeHtSoftMap = Array.isArray(tab.htSoftMapResult) && tab.htSoftMapResult.length
        ? tab.htSoftMapResult
        : (this.htSoftMapResult || []);

      const _unmatched = activeHtSoftMap
        .filter((r) => !r.found)
        .map((r) => r.ai_sku || r.sku || r.mapped_sku || '');

      // _selected: dựa trên cart items có htsoft_mode=true (thực tế đã import vào giỏ),
      // KHÔNG dùng htSoftMapResult để tránh log stale data khi user đóng modal mà không import,
      // hoặc khi user xóa bớt sản phẩm sau khi import.
      const _selected = (tab.cart || [])
        .filter((item) => item.htsoft_mode)
        .map((item) => ({ sku: item.sku || '', name: item.name || '', qty: item.qty || 1, unit_price: item.price || 0, discount: item.htsoft_discount || 0 }));

      formData.append("htsoft_invoice_images",  JSON.stringify(((tab.htSoftImages || this.htSoftInvoiceImages || [])).map((img) => img.url || img)));
      formData.append("htsoft_map_result",       JSON.stringify(activeHtSoftMap || []));
      formData.append("htsoft_price_diff_items", JSON.stringify(_priceDiff));
      formData.append("htsoft_unmatched_skus",   JSON.stringify(_unmatched));
      formData.append("htsoft_selected_items",   JSON.stringify(_selected));
      formData.append("htsoft_invoice_no",       tab.htSoftInvoiceNo || this.htSoftInvoiceNo || "");
      formData.append("htsoft_invoice_datetime", tab.htSoftInvoiceDateTime || this.htSoftInvoiceDateTime || "");
      formData.append("htsoft_import_source",    tab.htSoftImportSource || this.htSoftImportSource || "image");
      // ── END HTSoft log payload ──────────────────────────────────────
    }

    return fetch(
      window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
      {
        method: "POST",
        body: formData,
      },
    )
      .then((res) => res.json())
      .then((data) => {
        if (data && data.success) {
          this.lastOrderInfo = data.data || {};
          return { success: true, data: data.data };
        }
        return {
          success: false,
          message: data?.data?.message || "Không thể lưu đơn hàng",
        };
      })
      .catch(() => {
        return { success: false, message: "Không thể kết nối máy chủ" };
      });
  },

<<<<<<< HEAD
  async finishReceiptPrint(batch, printWindow) {
    if (printWindow && this._receiptPrintWindow === printWindow) {
      this._receiptPrintWindow = null;
=======
  async printReceipt() {
    if (this.isReceiptLoading) return false;
    const receiptTitle =
      this.receiptNo || this.lastOrderInfo?.sale_code || "Hóa đơn";
    // In ngay trong cửa sổ POS (khung ẩn) — không mở cửa sổ riêng, không cần
    // cho phép popup, hộp thoại in luôn hiện đè lên màn bán hàng.
    const printHelper =
      window.TGSReceiptTemplate &&
      typeof window.TGSReceiptTemplate.printHtmlInFrame === "function"
        ? window.TGSReceiptTemplate
        : null;
    if (!printHelper) {
      this.showToast("error", "Thiếu mẫu in hóa đơn. Vui lòng tải lại POS.");
      return false;
>>>>>>> 6dcce0148e3a12a82bab3c809f7ca1377488eed1
    }

    this.receiptPrintStarted = true;
    if (batch?.promoLedgerId > 0) {
      const marked = await this.markPrintedByOrderId(batch.promoLedgerId);
      if (!marked) {
        this.showToast('warning', 'Đã gọi in bill Z nhưng chưa cập nhật được trạng thái in.');
      }
    }
    this.markPrinted();
  },

  printReceiptInCurrentWindow(html, batch) {
    const helper = window.TGSReceiptTemplate;
    const rootId = 'tgs-pos-print-root';
    const oldRoot = document.getElementById(rootId);
    if (oldRoot) oldRoot.remove();

    const root = document.createElement('div');
    root.id = rootId;
    root.innerHTML = String(html || '').replaceAll(
      'id="receipt-content"',
      'class="receipt-batch-content"',
    );
    document.body.appendChild(root);

    const style = document.createElement('style');
    style.id = 'tgs-pos-print-root-style';
    const helperStyles = helper && typeof helper.getPrintStyles === 'function'
      ? helper.getPrintStyles().replaceAll('#receipt-content', '.receipt-batch-content')
      : '';
    style.textContent = `
      #${rootId} {
        position: fixed;
        left: -100000px;
        top: 0;
        width: 80mm;
        visibility: hidden;
      }
      @media print {
        body > *:not(#${rootId}) {
          display: none !important;
        }
        #${rootId} {
          display: block !important;
          position: static !important;
          left: auto !important;
          top: auto !important;
          width: 80mm !important;
          visibility: visible !important;
        }
        #${rootId} .receipt-batch-page + .receipt-batch-page {
          break-before: page;
          page-break-before: always;
        }
      }
      ${helperStyles}
    `;
    document.head.appendChild(style);

    const cleanup = () => {
      window.removeEventListener('afterprint', onAfterPrint);
      root.remove();
      style.remove();
    };
    const onAfterPrint = () => {
      cleanup();
      this.finishReceiptPrint(batch, null);
    };

    window.addEventListener('afterprint', onAfterPrint, { once: true });
    window.focus();
    window.print();
    return true;
  },

  async printReceipt() {
    if (this._receiptPrintPreparing || this.isMarkingPrinted) return false;

    this._receiptPrintPreparing = true;
    // Không mở popup. Print Preview sẽ thay thế chính tab POS nên nhân viên
    // luôn nhìn thấy màn hình in.
    this.isReceiptLoading = false;

    try {
      if (!this.lastOrderInfo?.sale_code) {
        this.isSavingOrder = true;
        const saveResult = await this.saveOrderToServer();
        this.isSavingOrder = false;

<<<<<<< HEAD
      if (!saveResult?.success) {
=======
        if (!saveResult?.success) {
          this.isReceiptLoading = false;
>>>>>>> 6dcce0148e3a12a82bab3c809f7ca1377488eed1
          this.showToast("error", saveResult?.message || "Lưu đơn thất bại");
          return;
        }

        if (saveResult.data?.sale_code) {
          this.receiptNo = saveResult.data.sale_code;
        }
        if (typeof this.ingestPrefetchedSaleCodes === "function") {
          this.ingestPrefetchedSaleCodes(saveResult.data || {});
        }
        this.lastOrderInfo = saveResult.data || {};
        this.lastOrderLoyaltyPoints = Number(
          this.lastOrderInfo?.points_earned ??
            this.lastOrderInfo?.loyalty_points_earned ??
            this.lastOrderLoyaltyPoints ??
            0,
        );
        if (Array.isArray(this.lastOrderInfo?.applied_promotions)) {
          this.lastOrderPromotions = JSON.parse(
            JSON.stringify(this.lastOrderInfo.applied_promotions),
          );
        }
        if (Array.isArray(this.lastOrderInfo?.gift_products)) {
          this.lastOrderGiftProducts = JSON.parse(
            JSON.stringify(this.lastOrderInfo.gift_products),
          );
        }
        if (!this.lastOrderCart.length) {
          this.lastOrderCart = JSON.parse(
            JSON.stringify(this.getCurrentTab().cart),
          );
          this.lastOrderCustomer = this.hasIdentifiedCustomer()
            ? { ...this.selectedCustomer }
            : null;
          this.lastOrderPayment = {
            cash: this.cash,
            change: this.change,
            paymentMethod: this.paymentMethod,
            paymentLabel: this.getCurrentPaymentGatewayLabel(),
            isSplitPayment: this.isSplitPayment || false,
            splitPayments: this.isSplitPayment
              ? JSON.parse(JSON.stringify(this.splitPayments))
              : [],
          };
          this.clearCart();
          this.clearCustomer();
          if (typeof this.resetCurrentTabInvoiceMeta === "function") {
            this.resetCurrentTabInvoiceMeta();
          }
        }
      }

      const receiptContent = document.getElementById("receipt-content");
      if (!receiptContent) {
        this.showToast("error", "Không tìm thấy nội dung hóa đơn để in");
        return false;
      }

      // Đơn có bill Z thì in kèm bill Z ngay sau bill chính (cùng một lệnh in).
      const tPrint0 = performance.now();
      const batch = await this.prepareReceiptPrintBatch(receiptContent.outerHTML);
      const tPrint1 = performance.now();

<<<<<<< HEAD
      // Từ đây trình duyệt đã có đủ dữ liệu để in. Không giữ overlay trong lúc
      // nhân viên đang xử lý cửa sổ Print; afterprint chỉ dùng để đánh dấu nền.
      this.isReceiptLoading = false;

      this.printReceiptInCurrentWindow(receiptHtml, batch);

      // Đã gọi lệnh in; không khóa POS trong lúc nhân viên đang xử lý preview.
      this.receiptPrintStarted = true;
      return;
    } catch (error) {
      this._receiptPrintPreparing = false;
      this.receiptPrintStarted = false;
=======
      const didPrint = await printHelper.printHtmlInFrame(batch.html, {
        title: this.receiptNo || receiptTitle,
        // Đo thời gian để biết chậm ở đâu (xem F12 → Console).
        onBeforePrint: (readyMs) => console.info(
          '[POS] In bill — chuẩn bị ' + Math.round(tPrint1 - tPrint0) + 'ms'
          + (batch.promoLedgerId ? ' (có bill Z)' : '')
          + ', dựng khung in ' + readyMs + 'ms. Từ đây là thời gian trình duyệt mở hộp thoại in.',
        ),
      });
      if (!didPrint) {
        this.showToast("error", "Không gọi được lệnh in. Bấm In hóa đơn để thử lại.");
        return false;
      }

      // In xong là xong đơn: đóng bill, quay lại bán tiếp. KHÔNG còn bước
      // "đánh dấu đã in" gọi lên máy chủ.
      this.receiptPrintStarted = true;
      this.isPrintPending = false;
      this.isReceiptLoading = false;
      this.closeReceiptModalAndMaybeCloseTab();
      if (typeof this.refreshProductStock === "function") {
        this.refreshProductStock();
      }
      return true;
    } catch (error) {
>>>>>>> 6dcce0148e3a12a82bab3c809f7ca1377488eed1
      this.showToast('error', error?.message || 'Không chuẩn bị được đầy đủ hóa đơn để in.');
      return false;
    } finally {
      this._receiptPrintPreparing = false;
      this.isReceiptLoading = false;
    }
  },

  /**
   * Mở rộng ô ghi chú của hóa đơn ĐANG BÁN.
   * Ô trong footer chỉ cao ~42px, không đủ cho ghi chú dài mà ghi chú lại là
   * thông tin hay phải bàn giao giữa các ca.
   */
  /**
   * Gõ tới lúc chữ tràn khỏi ô nhỏ thì tự bật modal rộng.
   *
   * Chỉ bật MỘT lần cho mỗi lượt ghi chú: nếu NVBH đóng modal rồi gõ tiếp,
   * không được bật lại — hộp thoại tự nhảy ra liên tục còn khó chịu hơn ô
   * chật. Cờ được nạp lại khi ghi chú trống (đơn mới / vừa xoá).
   */
  handleCartNoteInput(event) {
    const input = event?.target;
    if (!input) return;

    const length = String(input.value || "").length;

    // Nhớ ĐỘ DÀI lúc bật thay vì một cờ boolean: xoá giỏ bằng code không
    // phát sinh sự kiện input nên cờ boolean sẽ kẹt ở trạng thái "đã bật"
    // và đơn sau không bao giờ tự mở nữa. So theo độ dài thì tự nạp lại.
    if (this._cartNoteExpandedAt && length < this._cartNoteExpandedAt) {
      this._cartNoteExpandedAt = 0;
    }

    if (this.showCartNoteModal || this._cartNoteExpandedAt) return;
    if (!length) return;

    // +4px dung sai để không bật oan do làm tròn chiều cao dòng
    if (input.scrollHeight > input.clientHeight + 4) {
      this._cartNoteExpandedAt = length;
      this.openCartNoteModal();
    }
  },

  openCartNoteModal() {
    this.cartNoteDraft = String(this.orderNote || "");
    this.showCartNoteModal = true;
    this.$nextTick(() => {
      const input = this.$refs?.cartNoteField;
      if (!input) return;
      input.focus();
      const end = input.value.length;
      input.setSelectionRange(end, end);
    });
  },

  closeCartNoteModal() {
    this.showCartNoteModal = false;
  },

  saveCartNoteModal() {
    // orderNote là state phẳng (pos-notes.js), không nằm trong meta hóa đơn —
    // gán thẳng đúng như khi gõ vào ô ở footer.
    this.orderNote = String(this.cartNoteDraft || "");
    this.showCartNoteModal = false;
  },

  /**
   * Ghi chú tổng của đơn vừa lên — NVBH hay quên nhập trước khi thanh toán,
   * nên cho bổ sung ngay ở màn hình hóa đơn.
   */
  getLastOrderNote() {
    return String(this.lastOrderInfo?.order_note ?? "");
  },

  /**
   * Đọc ghi chú đang lưu của phiếu. Tùy luồng thanh toán, lastOrderInfo có thể
   * chưa mang order_note — mở editor với chuỗi rỗng rồi bấm Lưu sẽ xóa nhầm
   * ghi chú cũ, nên trường hợp chưa biết thì hỏi lại server.
   */
  async fetchLastOrderNote(ledgerId) {
    if (typeof this.lastOrderInfo?.order_note === "string") {
      return this.lastOrderInfo.order_note;
    }

    const formData = new FormData();
    formData.append("action", "tgs_pos_get_order_detail");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");
    formData.append("order_id", ledgerId);

    const response = await fetch(
      window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
      { method: "POST", body: formData },
    );
    const result = await response.json();
    if (!result?.success) {
      throw new Error(result?.data?.message || "Không đọc được ghi chú đơn hàng");
    }

    return String(result.data?.order_note ?? "");
  },

  async openOrderNoteEditor() {
    const ledgerId = Number(this.lastOrderInfo?.order_id || 0);
    if (ledgerId <= 0) {
      this.showToast("warning", "Không tìm thấy phiếu để ghi chú");
      return;
    }

    try {
      const currentNote = await this.fetchLastOrderNote(ledgerId);
      if (this.lastOrderInfo) {
        this.lastOrderInfo.order_note = currentNote;
      }
      this.orderNoteDraft = currentNote;
    } catch (error) {
      console.error("Lỗi đọc ghi chú đơn hàng:", error);
      this.showToast("error", "Không đọc được ghi chú hiện tại của đơn");
      return;
    }

    this.showOrderNoteEditor = true;
    this.$nextTick(() => {
      const input = this.$refs?.orderNoteEditorField;
      if (!input) return;
      input.focus();
      const end = input.value.length;
      input.setSelectionRange(end, end);
    });
  },

  closeOrderNoteEditor() {
    if (this.isSavingOrderNote) return;
    this.showOrderNoteEditor = false;
  },

  async saveOrderNoteEdit() {
    const ledgerId = Number(this.lastOrderInfo?.order_id || 0);
    if (ledgerId <= 0) {
      this.showToast("warning", "Không tìm thấy phiếu để ghi chú");
      return;
    }
    if (this.isSavingOrderNote) return;

    this.isSavingOrderNote = true;
    try {
      const formData = new FormData();
      formData.append("action", "tgs_pos_update_order_note");
      formData.append("nonce", window.posTailwindConfig?.nonce || "");
      formData.append("ledger_id", ledgerId);
      formData.append("order_note", this.orderNoteDraft || "");

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        { method: "POST", body: formData },
      );
      const result = await response.json();

      if (!result?.success) {
        this.showToast(
          "error",
          result?.data?.message || "Không lưu được ghi chú",
        );
        return;
      }

      const savedNote = String(result.data?.order_note ?? "");
      if (this.lastOrderInfo) {
        // Chỉ cập nhật đơn vừa lên. Không ghi vào this.orderNote, nếu không
        // ghi chú sẽ dính sang hóa đơn kế tiếp.
        this.lastOrderInfo.order_note = savedNote;
      }
      // Đơn có bill Z đã được đọc sẵn để in — đọc lại cho đúng ghi chú mới.
      if (typeof this.prefetchReceiptPrintBatch === "function") {
        this.prefetchReceiptPrintBatch();
      }
      this.showOrderNoteEditor = false;
      this.showToast(
        "success",
        savedNote ? "Đã lưu ghi chú đơn hàng" : "Đã xóa ghi chú đơn hàng",
      );
    } catch (error) {
      console.error("Lỗi lưu ghi chú đơn hàng:", error);
      this.showToast("error", "Lỗi kết nối khi lưu ghi chú");
    } finally {
      this.isSavingOrderNote = false;
    }
  },

  /**
<<<<<<< HEAD
   * Đánh dấu đã in cho MỘT phiếu bất kỳ, không đụng gì tới màn hình.
   *
   * Dùng cho bill phiếu tách (mã Z) in tự động kèm bill chính: markPrinted()
   * còn đóng modal hóa đơn và làm mới tồn kho, gọi nó ở đây là cắt ngang luồng
   * đang chạy.
   */
  markPrintedByOrderId(orderId) {
    const ledgerId = Number(orderId || 0);
    if (!ledgerId) {
      return Promise.resolve(false);
    }

    const formData = new FormData();
    formData.append("action", "tgs_pos_mark_order_printed");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");
    formData.append("ledger_id", String(ledgerId));

    return fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      body: formData,
    })
      .then((res) => res.json())
      .then((data) => !!data?.success)
      .catch(() => false);
  },

  markPrinted() {
    if (!this.lastOrderInfo?.order_id) {
      this.showToast("warning", "Không tìm thấy mã phiếu để đánh dấu in");
      return;
    }
    // Đánh dấu in chạy nền, không khóa modal bằng overlay loading trong lúc
    // chờ máy chủ phản hồi.
    this.isMarkingPrinted = true;
    const formData = new FormData();
    formData.append("action", "tgs_pos_mark_order_printed");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");
    formData.append("ledger_id", this.lastOrderInfo.order_id);
    fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      body: formData,
    })
      .then((res) => res.json())
      .then((data) => {
        this.isMarkingPrinted = false;
        this.isReceiptLoading = false;
        if (data.success) {
          this.isPrintPending = false;
          this.closeReceiptModalAndMaybeCloseTab();
          this.refreshProductStock();
          this.$nextTick(() => {
            this.showToast("success", "Đã đánh dấu hóa đơn đã in");
          });
        } else {
          this.showToast(
            "error",
            data?.data?.message || "Không thể đánh dấu đã in",
          );
        }
      })
      .catch(() => {
        this.isMarkingPrinted = false;
        this.isReceiptLoading = false;
        this.showToast("error", "Không thể đánh dấu đã in");
      });
  },

  /**
=======
>>>>>>> 6dcce0148e3a12a82bab3c809f7ca1377488eed1
   * Enter ở màn hoá đơn = xong đơn này, mở phiếu bán mới.
   *
   * Bill đã in tự động ngay sau khi gửi thuế, nên tới màn này nhân viên chỉ
   * còn một việc: quay lại bán tiếp. Bỏ được một cú rê chuột mỗi đơn.
   */
  handleReceiptModalEnter(event) {
    if (!this.showReceiptModal || this.isReceiptLoading) {
      return;
    }

    // Đang mở modal khác chồng lên (review thuế, CQT) thì để modal đó xử lý
    if (this.viettelItemReview?.showModal || this.viettelCQT?.showModal) {
      return;
    }

    const target = event?.target || document.activeElement;
    const tag = String(target?.tagName || '').toUpperCase();
    if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') {
      return;
    }

    if (typeof this.isEnterAutoRepeat === 'function' && this.isEnterAutoRepeat(event)) {
      return;
    }

    if (event && typeof event.preventDefault === 'function') {
      event.preventDefault();
    }

    // Bước cuối: in xong mới đóng bill, đừng để Enter dồn đóng luôn màn kế tiếp
    if (typeof this.canAcceptEnterAction === 'function' && !this.canAcceptEnterAction(800)) {
      return;
    }

    this.closeReceiptModalAndMaybeCloseTab();
    if (typeof this.addNewTab === 'function' && Array.isArray(this.orderTabs) && this.orderTabs.length === 0) {
      this.addNewTab();
    }
  },

  closeReceiptModalAndMaybeCloseTab() {
    this.showReceiptModal = false;

    if (!Array.isArray(this.orderTabs) || this.orderTabs.length <= 1) {
      return;
    }

    const closingTabId = this.activeTabId;
    const closingIndex = this.orderTabs.findIndex((tab) => tab.id === closingTabId);
    if (closingIndex < 0) {
      return;
    }

    this.orderTabs.splice(closingIndex, 1);

    if (this.orderTabs.length === 0) {
      this.addNewTab();
      return;
    }

    const nextTab = this.orderTabs[Math.min(closingIndex, this.orderTabs.length - 1)] || this.orderTabs[0];
    this.activeTabId = nextTab.id;

    const normalizedCustomer = this.normalizeCustomer(nextTab.customer);
    nextTab.customer = normalizedCustomer;
    this.selectedCustomer = normalizedCustomer;

    if (typeof this.restoreCustomerSearchFromTab === "function") {
      this.restoreCustomerSearchFromTab(nextTab);
    } else {
      this.customerSearch = "";
    }

    if (typeof this.restorePromotionStateFromTab === "function") {
      this.restorePromotionStateFromTab(nextTab);
    }
    if (typeof this.restoreHtSoftImagesFromTab === "function") {
      this.restoreHtSoftImagesFromTab(nextTab);
    }
    if (typeof this.queueCartStateSave === "function") {
      this.queueCartStateSave();
    }
  },

  async refreshProductStock() {
    try {
      const hasCategoryPath =
        typeof this.selectedCategoryPath === "string" &&
        this.selectedCategoryPath.trim() !== "";

      if (
        hasCategoryPath ||
        (this.selectedCategoryId !== null &&
          this.selectedCategoryId !== undefined)
      ) {
        const formData = new FormData();
        formData.append("action", "tgs_pos_get_products_by_category");
        formData.append(
          "nonce",
          window.posTailwindConfig?.nonce ||
            window.posTailwindConfig?.tgsNonce ||
            "",
        );

        if (hasCategoryPath) {
          formData.append("category_path", this.selectedCategoryPath);
        } else {
          formData.append("cat_id", this.selectedCategoryId || 0);
        }

        formData.append("product_filter", this.productFilterMode || "all");

        const response = await fetch(
          window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
          {
            method: "POST",
            body: formData,
          },
        );

        const data = await response.json();

        if (data.success && Array.isArray(data.data)) {
          this.categoryProducts = data.data.map((p) => ({
            ...p,
            id: p.tgs_product_id || p.id,
            stock_qty: p.stock_qty || 0,
            barcodeMain: p.barcode_main || p.barcodeMain || "",
            tax: p.tax || 0,
            priceBeforeTax: p.price_before_tax || p.price || 0,
            image: p.image || window.posTailwindConfig?.placeholderImage || "",
          }));
        }
      }

      if (this.productQuickSearch.trim().length >= 2) {
        await this.quickSearchProducts();
      }
    } catch (error) {
      console.error("Error refreshing product stock:", error);
    }
  },




  // === RECEIPT GETTERS ===

  getReceiptItems() {
    const sourceItems =
      this.lastOrderCart && this.lastOrderCart.length > 0
        ? this.lastOrderCart
        : this.getCurrentTab().cart;

    return typeof this.getBackendCartItems === "function"
      ? this.getBackendCartItems(sourceItems)
      : sourceItems;
  },

  getDisplayReceiptItems() {
    const saleItems = this.getDisplayCartItems(this.getReceiptItems());
    const giftItems = this.getReceiptGiftProducts().map((gift, index) => ({
      displayKey: `receipt_gift_${gift?.promoId || "gift"}_${gift?.productId || index}`,
      cartKey: `receipt_gift_${gift?.promoId || "gift"}_${gift?.productId || index}`,
      productId: gift?.productId || 0,
      tgsProductId: gift?.productId || 0,
      name: gift?.productName || gift?.product_name || "Quà tặng",
      sku:
        gift?.sku ||
        gift?.product_sku ||
        gift?.gift_sku ||
        gift?.gift_product_sku ||
        gift?.free_product_sku ||
        "",
      product_sku:
        gift?.sku ||
        gift?.product_sku ||
        gift?.gift_sku ||
        gift?.gift_product_sku ||
        gift?.free_product_sku ||
        "",
      qty: Number(gift?.quantity || gift?.qty || 0),
      quantity: Number(gift?.quantity || gift?.qty || 0),
      unit_quantity: Number(gift?.quantity || gift?.qty || 0),
      unit_name: gift?.unit_name || gift?.unit || "",
      selectedSaleUnit: gift?.unit_name || gift?.unit || "",
      selectedSaleUnitRatio: Number(gift?.unit_ratio || 1) || 1,
      price: 0,
      priceBeforeTax: 0,
      display_price_after_tax: 0,
      display_line_total: 0,
      tax: 0,
      lotDetails: Array.isArray(gift?.lotDetails || gift?.lot_details)
        ? [...(gift.lotDetails || gift.lot_details)]
        : [],
      lotBarcodes: Array.isArray(gift?.lotBarcodes || gift?.lot_barcodes)
        ? [...(gift.lotBarcodes || gift.lot_barcodes)]
        : [],
      gift_type: 1,
      promotionGiftShadow: true,
      isPromotionGiftShadow: true,
      note: gift?.note || "Quà tặng KM",
    }));
    const items = saleItems.concat(giftItems);

    // Merge HSD children by parentProductId for cleaner receipt display
    const mergedItems = [];
    const parentMap = new Map();

    for (const item of items) {
      const isHsdChild = item.is_hsd_child || item.sourceItems?.some(si => si.is_hsd_child);
      const parentId = item.parentProductId || item.sourceItems?.[0]?.parentProductId;

      // Fallback: detect HSD child by name pattern "(HSD: ...)"
      const nameHasHsd = /\(HSD:\s*[\d\/]+\)/.test(item.name || '');

      if ((isHsdChild && parentId) || nameHasHsd) {
        const groupKey = parentId || (item.name || '').replace(/\s*\(HSD:.*?\)\s*/g, '').trim();
        if (parentMap.has(groupKey)) {
          const existing = parentMap.get(groupKey);
          existing.qty += item.qty;
          existing.lotDetails = (existing.lotDetails || []).concat(item.lotDetails || []);
          existing.lotBarcodes = (existing.lotBarcodes || []).concat(item.lotBarcodes || []);
          existing.sourceItems = (existing.sourceItems || []).concat(item.sourceItems || []);
        } else {
          const cleanName = (item.name || '').replace(/\s*\(HSD:.*?\)\s*/g, '').trim();
          const merged = {
            ...item,
            name: cleanName,
            isTracking: false,
            displayKey: `receipt_hsd_${groupKey}`,
          };
          parentMap.set(groupKey, merged);
          mergedItems.push(merged);
        }
      } else {
        mergedItems.push(item);
      }
    }

    return mergedItems;
  },

  getReceiptDisplayQty(item) {
    const explicitQty = Number(item?.unit_quantity || 0);
    if (Number.isFinite(explicitQty) && explicitQty > 0) {
      return explicitQty;
    }

    if (typeof this.getDisplayQtyByUnit === "function") {
      const displayQty = Number(this.getDisplayQtyByUnit(item) || 0);
      if (Number.isFinite(displayQty) && displayQty > 0) {
        return displayQty;
      }
    }

    return Number(item?.qty || item?.quantity || item?.lotBarcodes?.length || 0);
  },

  getReceiptDisplayUnitName(item) {
    return String(
      item?.unit_name ||
      item?.selectedSaleUnit ||
      item?.baseSaleUnit ||
      item?.unit ||
      "",
    ).trim();
  },

  getReceiptDisplayUnitPrice(item) {
    const explicitPrice = Number(
      item?.display_price_after_tax ??
      item?.unit_price_after_tax ??
      item?.sale_price_after_tax ??
      0,
    );
    if (Number.isFinite(explicitPrice) && explicitPrice > 0) {
      return explicitPrice;
    }

    if (typeof this.getCartItemFinalUnitPrice === "function") {
      const cartUnitPrice = Number(this.getCartItemFinalUnitPrice(item) || 0);
      if (Number.isFinite(cartUnitPrice) && cartUnitPrice > 0) {
        return cartUnitPrice;
      }
    }

    if (typeof this.getDisplayPriceByUnit === "function") {
      const displayPrice = Number(this.getDisplayPriceByUnit(item) || 0);
      if (Number.isFinite(displayPrice) && displayPrice > 0) {
        return displayPrice;
      }
    }

    return Number(item?.price || 0);
  },

  getReceiptDisplayLineTotal(item) {
    const explicitLineTotal = Number(item?.display_line_total || 0);
    if (Number.isFinite(explicitLineTotal) && explicitLineTotal > 0) {
      return explicitLineTotal;
    }

    // Thành tiền = tiền hàng của dòng − đúng con số ở cột CK, để hai cột trên
    // bill luôn tự kiểm tra được nhau. Trước đây dùng getCartItemFinalLineTotal
    // (chỉ trừ khuyến mãi, bỏ qua CK% hóa đơn nhập) nên hàng HTSoft có CK mà
    // thành tiền vẫn là giá gốc.
    const gross = Math.round(
      this.getReceiptDisplayQty(item) * this.getReceiptDisplayUnitPrice(item),
    );

    return Math.max(0, gross - this.getReceiptItemDiscountAmount(item));
  },

  getReceiptPromotionSource() {
    const list = (Array.isArray(this.lastOrderInfo?.applied_promotions) && this.lastOrderInfo.applied_promotions.length > 0)
      ? this.lastOrderInfo.applied_promotions
      : (this.lastOrderPromotions && this.lastOrderPromotions.length > 0)
        ? this.lastOrderPromotions
        : this.appliedPromotions;

    return Array.isArray(list) ? list : [];
  },

  getReceiptRawGiftProducts() {
    const hasCommittedGiftProducts = Array.isArray(this.lastOrderInfo?.gift_products);
    const gifts = hasCommittedGiftProducts
      ? this.lastOrderInfo.gift_products
      : (this.lastOrderGiftProducts && this.lastOrderGiftProducts.length > 0)
        ? this.lastOrderGiftProducts
        : this.getGiftProducts();

    return Array.isArray(gifts) ? gifts : [];
  },

  getReceiptCustomer() {
    if (this.lastOrderCustomer) return this.lastOrderCustomer;
    return this.selectedCustomer;
  },

  getReceiptPromotions() {
    return this.getReceiptPromotionSource();
  },

  getReceiptDiscount() {
    if (this.lastOrderDiscount > 0) return this.lastOrderDiscount;
    return this.totalDiscount;
  },

  getCustomerName() {
    const customer = this.getReceiptCustomer();
    const name = customer?.name || customer?.local_ledger_person_name || "";

    if (this.isGuestCustomer(customer) || name === "Khách lẻ") {
      return "";
    }

    return name;
  },

  getCustomerPhone() {
    const customer = this.getReceiptCustomer();
    if (this.isGuestCustomer(customer)) {
      return "";
    }

    return customer?.phone || customer?.local_ledger_person_phone || "";
  },

  /*
   * ─── TÊN NGƯỜI MUA IN LÊN BILL ────────────────────────────────────────────
   *
   * Khách lẻ thì bill phải ghi ĐÚNG như hoá đơn gửi cơ quan thuế:
   * "Bán cho người tiêu dùng". Trước đây getCustomerName() trả rỗng cho khách
   * lẻ, làm cả dòng "Khách hàng" bị ẩn — bill không có dòng nào về người mua.
   *
   * Luật nhận diện nằm ở assets/js/tgs-retail-buyer.js, dùng chung với
   * PHP (is_retail_buyer) và với trang tra cứu hoá đơn.
   */
  getReceiptBuyerName() {
    const customer = this.getReceiptCustomer() || {};

    /*
     * Dùng TÊN THÔ để xét, KHÔNG dùng getCustomerName() — hàm đó đã làm rỗng
     * tên "Khách lẻ" trước rồi. Xét trên chuỗi rỗng thì khách tên "Khách lẻ"
     * mà CÓ mã số thuế sẽ trả về rỗng ⇒ dòng "Khách hàng" bị ẩn mất.
     */
    const isGuest = this.isGuestCustomer(customer);
    const rawName = isGuest
      ? ""
      : customer?.name || customer?.local_ledger_person_name || "";
    const taxCode = isGuest
      ? ""
      : customer?.tax_code || customer?.local_ledger_person_tax_code || "";

    // Thiếu file luật thì không tự bịa nhãn — giữ hành vi cũ.
    if (typeof window === "undefined" || !window.tgsBuyerDisplayName) {
      return this.getCustomerName();
    }

    /*
     * Xét theo NHÃN chứ không theo mã số thuế: "Khách lẻ" là tên nội bộ của
     * phần mềm, khách có đưa MST công ty thì dòng họ tên người mua vẫn không
     * được ghi như vậy. Xem tgs-retail-buyer.js
     */
    return window.tgsBuyerDisplayName(rawName, taxCode);
  },

  getMaskedCustomerPhone() {
    return this.maskPhoneForReceipt(this.getCustomerPhone());
  },

  maskPhoneForReceipt(phone = "") {
    const normalized = String(phone || "").trim();

    if (!normalized) {
      return "";
    }

    if (normalized.length <= 4) {
      return normalized;
    }

    return `${"*".repeat(normalized.length - 4)}${normalized.slice(-4)}`;
  },

  getCustomerCode() {
    const customer = this.getReceiptCustomer();
    if (this.isGuestCustomer(customer)) {
      return "";
    }

    return customer?.user_login || customer?.local_ledger_person_code || "";
  },

  /**
   * Tổng cột "Thành tiền" — tức tiền hàng ĐÃ trừ chiết khấu từng dòng.
   * ĐỪNG dùng để dựng dòng "Tổng tiền hàng" hay tính tiền phải thu: lấy số này
   * rồi trừ tiếp tổng khuyến mãi là trừ hai lần. Dùng getReceiptGrossTotal()
   * và getReceiptDiscountShown().
   */
  getReceiptTotalPrice() {
    const list = this.getDisplayReceiptItems();
    return list.reduce((total, item) => {
      return total + this.getReceiptDisplayLineTotal(item);
    }, 0);
  },

  getReceiptCash() {
    if (this.lastOrderPayment && typeof this.lastOrderPayment.cash === "number")
      return this.lastOrderPayment.cash;
    return this.cash;
  },

  getReceiptChange() {
    if (
      this.lastOrderPayment &&
      typeof this.lastOrderPayment.change === "number"
    )
      return this.lastOrderPayment.change;
    return this.change;
  },

  /**
   * Số món khách cầm về.
   *
   * KHÔNG cộng thêm getReceiptGiftProducts(): quà tặng đã nằm sẵn trong giỏ
   * hàng dưới dạng dòng giá 0 nên đã được đếm ở đây rồi. Cộng thêm lần nữa là
   * đếm đôi — bill từng in "Số lượng mặt hàng: 5" cho đơn chỉ có 1 hộp sữa và
   * 2 hũ yến tặng (đúng ra là 3).
   */
  getReceiptTotalItemCount() {
    return this.getDisplayReceiptItems().reduce((total, item) => {
      return total + this.getReceiptDisplayQty(item);
    }, 0);
  },

  getReceiptTax() {
    const list = this.getDisplayReceiptItems();
    return list.reduce((total, item) => {
      const qty = this.getReceiptDisplayQty(item);
      const priceWithTax = this.getReceiptDisplayUnitPrice(item);
      const ck = item.htsoft_discount != null ? parseFloat(item.htsoft_discount || 0) : 0;
      // Tính thuế trên giá sau CK
      const priceAfterCk = ck > 0 ? priceWithTax * (1 - ck / 100) : priceWithTax;
      const priceBeforeTax = parseFloat(item.priceBeforeTax || 0) || (priceWithTax / (1 + (parseFloat(item.tax || 0) / 100)));
      const priceBeforeTaxAfterCk = ck > 0 ? priceBeforeTax * (1 - ck / 100) : priceBeforeTax;
      return total + (priceAfterCk - priceBeforeTaxAfterCk) * qty;
    }, 0);
  },

  /**
   * Tiền phải thu = tiền hàng gốc − tổng giảm giá.
   *
   * Trước đây lấy (tổng "Thành tiền" từng dòng) − (tổng khuyến mãi). Mà
   * "Thành tiền" đã trừ khuyến mãi của dòng rồi, nên đơn nào có khuyến mãi
   * chia được về dòng là bị trừ hai lần: combo 2 vỉ pudding thu 200.000 mà
   * bill in ra 180.000.
   */
  getReceiptTotalWithTax() {
    return Math.max(
      0,
      this.getReceiptGrossTotal() - this.getReceiptDiscountShown(),
    );
  },

  /**
   * Tiền thuế GTGT in trên bill.
   * Giá bán đã bao gồm VAT nên thuế được BÓC NGƯỢC từ thành tiền, không cộng
   * thêm. Tính thẳng từ thành tiền từng dòng (chứ không lấy giá trước thuế
   * trong DB) để con số luôn khớp với tổng tiền của chính hóa đơn đó.
   */
  getReceiptVatBreakdown() {
    const items = this.getDisplayReceiptItems();
    const rates = new Set();
    let tax = 0;
    let subtotal = 0;

    items.forEach((item) => {
      const lineTotal = Number(this.getReceiptDisplayLineTotal(item) || 0);
      const rate = parseFloat(item?.tax || 0);
      subtotal += lineTotal;

      if (rate > 0) {
        rates.add(rate);
        tax += lineTotal - Math.round(lineTotal / (1 + rate / 100));
      }
    });

    // Giảm giá toàn đơn thì phần thuế tương ứng cũng giảm theo.
    const finalTotal = this.getReceiptTotalWithTax();
    if (tax > 0 && subtotal > 0 && finalTotal !== subtotal) {
      tax = Math.round((tax * finalTotal) / subtotal);
    }

    return {
      amount: tax,
      label: rates.size === 1 ? ` (${[...rates][0]}%)` : "",
    };
  },

  /**
   * Chiết khấu của MỘT dòng hàng = CK% của hóa đơn nhập (HTSoft) + phần
   * khuyến mãi chia được về dòng đó.
   *
   * Trước đây chỉ tính CK% HTSoft, nên hàng giảm giá theo chương trình khuyến
   * mãi in ra cột CK = 0 và cả khoản giảm bị dồn xuống dòng "Tổng giảm giá"
   * cuối bill — khách nhìn không biết món nào được giảm.
   */
  getReceiptItemDiscountAmount(item) {
    const ck = Number(item?.htsoft_discount || 0);
    const htsoftAmount =
      ck > 0
        ? Math.round(
            this.getReceiptDisplayQty(item) *
              this.getReceiptDisplayUnitPrice(item) *
              (ck / 100),
          )
        : 0;

    return htsoftAmount + this.getReceiptItemPromotionDiscount(item);
  },

  /**
   * Danh sách chương trình khuyến mãi để dựng bill.
   *
   * Bán xong là giỏ hàng bị xóa và appliedPromotions rỗng, nên bill KHÔNG được
   * đọc trạng thái đang bán — phải đọc bản chụp lúc chốt đơn. Đây chính là lý
   * do cột CK trên bill trước giờ luôn bằng 0 dù đơn có khuyến mãi.
   */
  getReceiptPromotions() {
    if (Array.isArray(this.lastOrderPromotions) && this.lastOrderPromotions.length > 0) {
      return this.lastOrderPromotions;
    }

    return typeof this.getEffectiveAppliedPromotions === "function"
      ? this.getEffectiveAppliedPromotions()
      : this.appliedPromotions || [];
  },

  /** Phần khuyến mãi chia được về đúng dòng hàng này (0 nếu giảm theo cả đơn). */
  getReceiptItemPromotionDiscount(item) {
    if (typeof this.getCartItemPromotionDiscount !== "function") {
      return 0;
    }

    return Math.max(
      0,
      Math.round(
        this.getCartItemPromotionDiscount(
          item,
          this.getReceiptPromotions(),
          this.getDisplayReceiptItems(),
        ) || 0,
      ),
    );
  },

  /** Tiền hàng trước mọi khoản giảm. */
  getReceiptGrossTotal() {
    return this.getDisplayReceiptItems().reduce((total, item) => {
      return (
        total +
        Math.round(
          this.getReceiptDisplayQty(item) * this.getReceiptDisplayUnitPrice(item),
        )
      );
    }, 0);
  },

  /** Tổng cột CK — luôn bằng đúng tổng các dòng đang in. */
  getReceiptLineDiscountTotal() {
    return this.getDisplayReceiptItems().reduce((total, item) => {
      return total + this.getReceiptItemDiscountAmount(item);
    }, 0);
  },

  /**
   * Khuyến mãi KHÔNG chia được về dòng nào (giảm theo cả đơn, phiếu giảm giá).
   * Phải tách ra khỏi phần đã chia về dòng, nếu không sẽ trừ hai lần: một lần
   * trong "Thành tiền" từng dòng, một lần nữa ở "Tổng giảm giá".
   */
  getReceiptUnallocatedDiscount() {
    const allocated = this.getDisplayReceiptItems().reduce((total, item) => {
      return total + this.getReceiptItemPromotionDiscount(item);
    }, 0);

    return Math.max(0, Number(this.getReceiptDiscount() || 0) - allocated);
  },

  /** Con số in ở dòng "Tổng giảm giá" = tiền hàng gốc − tiền phải thu. */
  getReceiptDiscountShown() {
    return this.getReceiptLineDiscountTotal() + this.getReceiptUnallocatedDiscount();
  },

  /** Dòng nhỏ dưới tên hàng: "SKU • VAT 8% • CK 5%", hoặc "Quà tặng". */
  getReceiptItemSubline(item) {
    return item?.sku || item?.product_sku || "—";

    // Quà khuyến mãi nằm trong giỏ dưới dạng dòng giá 0, có cờ
    // promotionGiftShadow / gift_type. Ghi rõ "Quà tặng" thay vì mã hàng để
    // khách biết món đó được tặng — bill in lại ở trang Đơn hàng cũng ghi vậy.
    const isGift =
      (typeof this.isPromotionGiftCartItem === "function" &&
        this.isPromotionGiftCartItem(item)) ||
      Number(item?.gift_type || 0) === 1;

    if (isGift) {
      return "Quà tặng";
    }

    const parts = [item?.sku || "—"];
    const tax = Number(item?.tax || 0);
    const ck = Number(item?.htsoft_discount || 0);

    if (tax > 0) parts.push(`VAT ${tax}%`);
    if (ck > 0) parts.push(`CK ${ck}%`);

    // Ngăn bằng "•" thay vì " - ": ngắn hơn, và không lẫn với dấu gạch trong
    // chính tên hàng. Phải khớp với generate() bên pos-receipt-template.js.
    return parts.join(" • ");
  },

  /**
   * Nhãn hình thức thanh toán in trên bill.
   * Viết hoa chữ đầu, KHÔNG viết hoa toàn bộ — để đồng bộ với các dòng còn lại
   * ("Khách thanh toán", "Tiền trả lại khách"). Nhãn của cổng thanh toán thì
   * giữ nguyên như đã cấu hình (vd "Quét Mã Vietinbank").
   */
  /**
   * Tên cổng thanh toán ĐANG chọn, vd "Quét Mã Vietinbank".
   * Trả về rỗng khi bán tiền mặt / chuyển khoản thường.
   *
   * Chỉ nhận tên khi cổng đó khớp ĐÚNG hình thức đang chọn. selectedGateway
   * còn sót lại từ đơn quét mã trước (reset hóa đơn không xóa nó), lấy bừa là
   * đơn tiền mặt in ra thành "Quét Mã Vietinbank".
   */
  getCurrentPaymentGatewayLabel() {
    const method = String(this.paymentMethod || "");
    if (!method) return "";

    const gateway = (this.wooGateways || []).find((item) => item?.id === method);
    if (gateway) {
      return String(gateway.title || gateway.method_title || "");
    }

    if (this.selectedGateway?.id && this.selectedGateway.id === method) {
      return String(this.selectedGateway.title || "");
    }

    return "";
  },

  getPaymentMethodText(method) {
    // Đọc BẢN CHỤP lúc chốt đơn (khóa paymentMethod), không đọc this.paymentMethod.
    //
    // Bán xong là resetCurrentTabInvoiceMeta() đưa hình thức thanh toán về mặc
    // định, nên this.paymentMethod lúc dựng bill luôn là "cash" — đơn quét mã
    // in ra vẫn ghi "Tiền mặt". Trước đây đọc lastOrderPayment?.method, mà khóa
    // đó chưa bao giờ tồn tại (lúc lưu ghi là paymentMethod), nên luôn rơi
    // xuống this.paymentMethod.
    const m =
      method ||
      this.lastOrderPayment?.paymentMethod ||
      this.lastOrderPayment?.method ||
      this.paymentMethod;
    switch (m) {
      case "cash":
        return "Tiền mặt";
      case "transfer":
        return "QR VTB CT";
      case "card":
        return "Thẻ";
      default:
        return String(m || "Tiền mặt");
    }
  },

  /**
   * Các dòng hình thức in trên bill — CHỈ những dòng có tiền.
   *
   * Màn đa hình thức nay bày sẵn mọi hình thức, dòng không dùng để 0. Hai chỗ
   * hỏng nếu để nguyên mấy dòng 0đ ấy:
   *
   *   • Bill in ra "Tiền mặt 0 / Thẻ 0 / Voucher 37K 0" — dài thêm mà không
   *     nói gì, khách phải dò xem rốt cuộc trả bằng cách nào.
   *   • isReceiptCashPayment() đếm số dòng để biết đơn có phải thuần tiền mặt
   *     không. Năm dòng (bốn dòng 0đ) là nó kết luận "không phải tiền mặt", và
   *     bill mất luôn hai dòng "Khách thanh toán / Tiền trả lại khách".
   */
  getReceiptPaymentLines() {
    const coTien = (rows) => rows.filter((row) => Number(row?.amount || 0) > 0);

    const payment = this.lastOrderPayment;
    const info = this.lastOrderInfo;

    /*
     * Đơn ĐỐI TRỪ: splitPayments phía client chỉ là hình thức của PHẦN CHÊNH
     * nhân viên gõ (không biết gì về dòng đối trừ tiền mặt — dòng đó server
     * tự chèn ở commit_pos_sale()). Ưu tiên bảng splitPayments ở nhánh dưới
     * thì bill vừa in xong THIẾU hẳn dòng đối trừ, dù mở lại từ Đơn hàng thì
     * đủ (đọc thẳng payment_receipts của server). Đơn đối trừ luôn phải đọc
     * payment_receipts — nguồn DUY NHẤT có đủ mọi dòng đã thực sự ghi sổ.
     */
    if (info?.exchange_return_code) {
      const rows = coTien(Array.isArray(info?.payment_receipts) ? info.payment_receipts : []);
      if (rows.length > 0) {
        return rows.map((pr) => ({
          method: pr.method || "",
          label: pr.label || this.getPaymentMethodText(pr.method),
          amount: pr.amount || 0,
        }));
      }
    }

    if (payment?.isSplitPayment && Array.isArray(payment.splitPayments) && payment.splitPayments.length > 0) {
      const rows = coTien(payment.splitPayments);
      if (rows.length > 0) {
        return rows.map(sp => ({
          method: sp.method || "",
          label: sp.label || this.getPaymentMethodText(sp.method),
          amount: sp.amount || 0,
        }));
      }
    }
    // Check lastOrderInfo for payment_receipts from server
    if (info?.payment_receipts && Array.isArray(info.payment_receipts) && info.payment_receipts.length > 0) {
      const rows = coTien(info.payment_receipts);
      if (rows.length > 0) {
        return rows.map(pr => ({
          method: pr.method || "",
          label: pr.label || this.getPaymentMethodText(pr.method),
          amount: pr.amount || 0,
        }));
      }
    }
    // Cổng quét mã có tên riêng ("QR Vietinbank") — dùng tên đã chụp lúc chốt
    // đơn. Không có thì mới rơi về nhãn theo mã hình thức.
    const gatewayLabel = String(payment?.paymentLabel || "").trim();

    return [
      {
        label: gatewayLabel || this.getPaymentMethodText(),
        amount: this.getReceiptTotalWithTax(),
      },
    ];
  },

  /**
   * Đơn này có thu tiền mặt không.
   * Chỉ đơn tiền mặt mới in "Khách thanh toán / Tiền trả lại khách" — chuyển
   * khoản hay quét mã thì khách trả đúng số tiền, không có chuyện đưa dư rồi
   * thối lại. Bill chuyển khoản 141.000 mà ghi "Khách thanh toán 500.000 -
   * trả lại 359.000" là vô nghĩa và làm khách hoang mang.
   */
  isReceiptCashPayment() {
    const lines =
      typeof this.getReceiptPaymentLines === "function"
        ? this.getReceiptPaymentLines()
        : [];

    if (Array.isArray(lines) && lines.length > 0) {
      if (lines.length !== 1) return false;

      return lines.some((line) => {
        const method = String(line?.method || "").toLowerCase();
        const label = String(line?.label || "").toUpperCase();
        return method === "cash" || label.includes("TIỀN MẶT");
      });
    }

    const method =
      this.lastOrderPayment?.paymentMethod || this.paymentMethod || "";
    return String(method).toLowerCase() === "cash";
  },

  /**
   * Ảnh chụp thanh toán lúc bán, đọc từ local_ledger_advance_meta.pos_payment.
   * Có thì mọi con số cuối bill lấy thẳng ở đây, khỏi tính lại.
   */
  getReceiptPaymentSnapshot() {
    const snapshot = this.lastOrderInfo?.payment_snapshot;
    return snapshot && Number(snapshot.customer_paid || 0) > 0 ? snapshot : null;
  },

  getReceiptCustomerPaidAmount() {
    const snapshot = this.getReceiptPaymentSnapshot();
    if (snapshot) {
      return Number(snapshot.customer_paid || 0);
    }

    const paymentLines = this.getReceiptPaymentLines();
    const explicitAmount = Number(
      this.lastOrderPayment?.customerCashGiven ||
      this.lastOrderInfo?.customer_cash_given ||
      0,
    );
    if (explicitAmount > 0) {
      return explicitAmount;
    }

    if (Array.isArray(paymentLines) && paymentLines.length > 0) {
      const paidAmount = paymentLines.reduce((sum, line) => {
        return sum + Number(line?.amount || 0);
      }, 0);
      if (paidAmount > 0) {
        return paidAmount;
      }
    }

    return Number(this.getReceiptTotalWithTax() || 0);
  },

  getReceiptRemainingAmount() {
    if (!this.isReceiptCashPayment()) {
      return 0;
    }

    return Math.max(
      Number(this.getReceiptTotalWithTax() || 0) - this.getReceiptCustomerPaidAmount(),
      0,
    );
  },

  getReceiptChangeAmount() {
    // Tiền thối cũng lấy đúng số đã đưa cho khách lúc bán
    const snapshot = this.getReceiptPaymentSnapshot();
    if (snapshot) {
      return Math.max(0, Number(snapshot.change_amount || 0));
    }

    return Math.max(
      this.getReceiptCustomerPaidAmount() - Number(this.getReceiptTotalWithTax() || 0),
      0,
    );
  },
};
