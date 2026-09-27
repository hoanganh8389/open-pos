/**
 * QR CHUYỂN KHOẢN GẮN VÀO TỪNG TAB HOÁ ĐƠN — không chặn màn hình.
 * =============================================================================
 *
 * Trước: bấm thanh toán QR là modal phủ kín màn, nhân viên phải đứng chờ khách
 * chuyển khoản — không bán được tab khác, không sang trang khác được.
 *
 * Nay: QR thuộc về TAB đã tạo nó (tab.meta.pendingQr, được lưu qua lần tải
 * trang như mọi thứ trong tab.meta). Nhân viên bấm "Làm việc khác" (hoặc Esc)
 * là thu modal lại; tab đó hiện nhãn "⏳ Chờ CK" và máy VẪN dò tiền về cho nó ở
 * nền (VTBPoller riêng từng tab). Tiền về:
 *   - đang đứng ở chính tab đó → tự hoàn tất (ghi sổ + bill + gửi thuế) như cũ
 *   - đang ở tab khác → báo "Hoá đơn N đã nhận tiền", bấm vào tab là hoàn tất
 *
 * ── VÌ SAO AN TOÀN ──────────────────────────────────────────────────────
 *  • Đơn QR chưa hề ghi sổ lúc hiện mã: máy chủ giữ "đơn chờ" (payload TTCK)
 *    và chỉ ghi khi tiền về / bấm "Đã thanh toán" (check_payment_status). Việc
 *    thu modal lại không đụng gì tới đơn đó.
 *  • Việc GHI SỔ + xoá giỏ chỉ chạy khi tab đó đang là tab hiện tại
 *    (applyPaidOrderResponse xoá giỏ của tab hiện tại).
 *  • Dữ liệu in bill (lastOrderInfo, lastOrderCart…) là biến CHUNG — bán tiền
 *    mặt ở tab khác sẽ ghi đè. Nên chụp lại vào tab lúc tạo QR, trả lại đúng
 *    lúc hoàn tất.
 *  • Mã QR đã có mã riêng 3 ký tự (xem TTCK_API::build_qr_content) nên nhiều
 *    tab cùng chờ không bao giờ khớp nhầm tiền của nhau.
 *
 * ── GIỮ NHƯ CŨ (modal chặn màn) ─────────────────────────────────────────
 *  • Đơn đối trừ phiếu hoàn: trạng thái phiếu hoàn đang treo là biến chung.
 *  • Màn xem trước Đa HTTT (không có mã QR thật ở máy chủ).
 *
 * Móc vào lõi pos-tailwind.js đúng 3 chỗ: init() → qrTabInit(),
 * switchTab() → qrTabOnSwitch(), confirmCloseTab() → qrTabBlockClose().
 * Nạp SAU pos-payment.js + pos-order.js, TRƯỚC pos-tailwind.js.
 */
(function () {
  "use strict";

  const pay = window.posPaymentMethods;
  const ord = window.posOrderMethods;
  if (!pay || !ord) return;

  const origApply = pay.applyPaidOrderResponse;
  const origClose = pay.closeQRModal;
  const origRegen = pay.regenerateQrCode;
  const origSubmit = ord.submitOrder;

  // Dữ liệu dựng bill sau khi thanh toán — chụp theo tab
  const SNAP_KEYS = [
    "lastOrderInfo", "lastOrderCart", "lastOrderCustomer", "lastOrderPayment",
    "lastOrderPromotions", "lastOrderDiscount", "lastOrderLoyaltyPoints",
    "lastOrderGiftProducts", "lastOrderPointsUsed", "receiptNo",
  ];

  function clone(v) {
    try { return v === undefined ? undefined : JSON.parse(JSON.stringify(v)); } catch (e) { return v; }
  }
  function nowSec() { return Date.now() / 1000; }

  Object.assign(pay, {
    /* ── Tra cứu ─────────────────────────────────────────────────────────── */
    qrTabPending(tab) {
      const t = tab || this.getCurrentTab();
      return t && t.meta && t.meta.pendingQr ? t.meta.pendingQr : null;
    },
    qrTabIsExpired(p) {
      return !!p && p.status !== "paid" && Number(p.expiresAtTs || 0) > 0
        && (nowSec() + Number(p.skew || 0)) > Number(p.expiresAtTs);
    },
    qrTabBadge(tab) {
      const p = this.qrTabPending(tab);
      if (!p) return "";
      if (p.status === "paid") return "✓ Đã nhận CK";
      return this.qrTabIsExpired(p) ? "⌛ QR hết hạn" : "⏳ Chờ CK";
    },
    qrTabCanMinimize() {
      const p = this.qrTabPending();
      return !!p && !p.noMinimize && Number(this.qrOrderId || 0) > 0 && this.qrModalMode !== "split_preview";
    },

    /* ── Gắn QR vào tab lúc vừa hiện mã (pos-order.js gọi) ─────────────── */
    qrTabAttach() {
      const id = Number(this.qrOrderId || 0);
      if (!id || this.qrModalMode === "split_preview") return;
      const tab = this.getCurrentTab();
      if (!tab || !tab.meta) return;
      const snap = {};
      SNAP_KEYS.forEach((k) => { snap[k] = clone(this[k]); });
      tab.meta.pendingQr = {
        paymentId: id,
        saleLedgerId: Number(this.qrSaleLedgerId || 0),
        qrImageUrl: this.qrImageUrl || "",
        gatewayInfo: clone(this.qrGatewayInfo) || null,
        selectedGatewayId: (this.selectedGateway && this.selectedGateway.id) || "",
        expiresAtTs: Number(this.qrExpiresAtTs || 0),
        // lệch giờ máy chủ ↔ máy bán: mở lại QR đếm ngược vẫn đúng
        skew: Number(this.qrServerNowTs || 0) > 0 ? Number(this.qrServerNowTs) - Number(this.qrClientBaseTs || nowSec()) : 0,
        amount: Number((this.qrGatewayInfo && this.qrGatewayInfo.amount) || 0),
        status: "waiting",
        noMinimize: !!(this.exchangeReturn && this.exchangeReturn.pending),
        at: Date.now(),
        snap,
      };
      this.qrTabSave();
    },

    /** "Tạo mã mới": cập nhật mã QR của tab, GIỮ ảnh chụp dữ liệu bill cũ */
    qrTabRefreshCode() {
      const p = this.qrTabPending();
      if (!p || !Number(this.qrOrderId || 0)) return;
      p.paymentId = Number(this.qrOrderId);
      p.qrImageUrl = this.qrImageUrl || p.qrImageUrl;
      p.gatewayInfo = clone(this.qrGatewayInfo) || p.gatewayInfo;
      p.expiresAtTs = Number(this.qrExpiresAtTs || 0);
      p.skew = Number(this.qrServerNowTs || 0) > 0 ? Number(this.qrServerNowTs) - Number(this.qrClientBaseTs || nowSec()) : 0;
      p.status = "waiting";
      this.qrTabSave();
    },

    qrTabSave() {
      if (typeof this.queueCartStateSave === "function") this.queueCartStateSave();
    },

    /* ── Thu nhỏ: giữ QR, đi làm việc khác ───────────────────────────── */
    qrTabMinimize() {
      const tab = this.getCurrentTab();
      const p = this.qrTabPending(tab);
      if (!p || !this.showQRModal) return false;
      if (p.noMinimize) {
        this.showToast && this.showToast("warning", "Đơn đối trừ phiếu hoàn phải hoàn tất QR ngay, không thu nhỏ được.");
        return false;
      }
      if (typeof this.stopVtbPolling === "function") this.stopVtbPolling("minimized");
      if (typeof this.stopQrCountdown === "function") this.stopQrCountdown();
      this.showQRModal = false;
      this.qrOrderId = null;
      this.qrSaleLedgerId = null;
      this.qrTabStartBg(tab);
      this.showToast && this.showToast("info", "Đã giữ mã QR ở hoá đơn này — máy vẫn tự dò tiền về. Bạn bán tiếp hoặc làm việc khác.");
      return true;
    },

    /* ── Dò tiền về ở nền cho tab đang không mở QR ───────────────────── */
    qrTabStartBg(tab) {
      const p = this.qrTabPending(tab);
      if (!p || p.status === "paid" || !window.VTBPoller) return;
      if (!this._qrTabPollers) this._qrTabPollers = {};
      this.qrTabStopBg(tab.id);
      if (this.qrTabIsExpired(p)) return;
      const self = this;
      const poller = new window.VTBPoller({
        payment_id: Number(p.paymentId),
        qr_expires_at_ts: Number(p.expiresAtTs || 0) - Number(p.skew || 0),
        onSuccess: () => self.qrTabOnPaid(tab.id),
        onAmountMismatch: (txn, expected) => {
          self.showToast && self.showToast("warning", "Hoá đơn đang chờ CK: lệch tiền — yêu cầu " +
            self.formatPrice(expected) + ", khách chuyển " + self.formatPrice(txn.amount) + ". Kiểm tra thủ công.");
        },
        onTimeout: () => { self.qrTabStopBg(tab.id); },
      });
      this._qrTabPollers[tab.id] = poller;
      poller.start();
    },
    qrTabStopBg(tabId) {
      const m = this._qrTabPollers || {};
      if (m[tabId]) {
        try { m[tabId].stop("tab"); } catch (e) {}
        delete m[tabId];
      }
    },

    qrTabOnPaid(tabId) {
      this.qrTabStopBg(tabId);
      const tab = (this.orderTabs || []).find((t) => t.id === tabId);
      const p = this.qrTabPending(tab);
      if (!p) return;
      p.status = "paid";
      this.qrTabSave();
      if (this.activeTabId === tabId && !this.showQRModal && !this.showReceiptModal) {
        this.qrTabComplete();
        return;
      }
      const idx = (this.orderTabs || []).indexOf(tab);
      const label = typeof this.getTabDisplayLabel === "function" ? this.getTabDisplayLabel(tab, idx) : "Hoá đơn " + (idx + 1);
      this.showToast && this.showToast("success", label + ": khách đã chuyển khoản " +
        this.formatPrice(p.amount) + " — bấm vào hoá đơn đó để hoàn tất in bill.");
    },

    /* ── Mở lại QR của tab hiện tại ─────────────────────────────────── */
    qrTabOpen() {
      const tab = this.getCurrentTab();
      const p = this.qrTabPending(tab);
      if (!p) return;
      if (p.status === "paid") { this.qrTabComplete(); return; }
      this.qrTabStopBg(tab.id);
      this.qrModalMode = "payment";
      this.qrImageUrl = p.qrImageUrl;
      this.qrOrderId = p.paymentId;
      this.qrSaleLedgerId = p.saleLedgerId;
      this.qrGatewayInfo = clone(p.gatewayInfo);
      if (p.selectedGatewayId) {
        this.selectedGateway = (this.wooGateways || []).find((g) => g.id === p.selectedGatewayId) || this.selectedGateway;
      }
      this.armQrCountdown({ expiresAtTs: p.expiresAtTs, serverNowTs: nowSec() + Number(p.skew || 0) });
      if (!this.qrTabIsExpired(p) && typeof this.startVtbPolling === "function") {
        this.startVtbPolling({ payment_id: p.paymentId, qr_expires_at_ts: Number(p.expiresAtTs || 0) - Number(p.skew || 0) });
      }
      this.showQRModal = true;
    },

    /* ── Hoàn tất đơn QR của tab hiện tại (tiền đã về) ─────────────── */
    async qrTabComplete() {
      const tab = this.getCurrentTab();
      const p = this.qrTabPending(tab);
      if (!p || this._qrTabCompleting) return;
      this._qrTabCompleting = true;
      try {
        const snap = p.snap || {};
        SNAP_KEYS.forEach((k) => { if (snap[k] !== undefined) this[k] = clone(snap[k]); });
        this.qrOrderId = p.paymentId;
        this.qrSaleLedgerId = p.saleLedgerId;
        this.qrGatewayInfo = clone(p.gatewayInfo);
        const r = await this.verifyBankTransferAndApply({ forceCommit: false });
        if (!r || !r.success) {
          // Chưa ghi được sổ (mạng / máy chủ) — mở lại QR để nhân viên xử lý như cũ
          this.qrTabOpen();
          return;
        }
        this.showQRModal = false;
        this.openPaidReceiptWithViettelReview();
      } finally {
        this._qrTabCompleting = false;
      }
    },

    /* ── Huỷ QR (nút Hủy trong modal) ──────────────────────────────── */
    qrTabCancel() {
      const tab = this.getCurrentTab();
      if (tab && tab.meta && tab.meta.pendingQr) {
        this.qrTabStopBg(tab.id);
        delete tab.meta.pendingQr;
        this.qrTabSave();
      }
      origClose.call(this);
    },

    /* ── Móc từ lõi ─────────────────────────────────────────────────── */
    qrTabInit() {
      this._qrTabPollers = {};
      // Tải lại trang / quay về từ trang khác: dò tiếp cho các tab đang chờ
      (this.orderTabs || []).forEach((t) => {
        const p = this.qrTabPending(t);
        if (p && p.status !== "paid") this.qrTabStartBg(t);
      });
      const cur = this.qrTabPending();
      if (cur && cur.status === "paid") {
        this.$nextTick ? this.$nextTick(() => this.qrTabComplete()) : this.qrTabComplete();
      }
    },
    qrTabOnSwitch(tab) {
      const p = this.qrTabPending(tab);
      if (p && p.status === "paid") this.qrTabComplete();
    },
    /** Không cho đóng tab đang chờ QR — khách chuyển tiền sau sẽ không còn chỗ hoàn tất */
    qrTabBlockClose(tabId) {
      const tab = (this.orderTabs || []).find((t) => t.id === tabId);
      const p = this.qrTabPending(tab);
      if (!p) return false;
      this.showToast && this.showToast("warning", p.status === "paid"
        ? "Hoá đơn này đã nhận chuyển khoản — mở hoá đơn để hoàn tất in bill trước khi đóng."
        : "Hoá đơn này đang chờ khách chuyển khoản. Mở mã QR và bấm Hủy trước khi đóng.");
      return true;
    },

    /* ── Bọc hàm có sẵn ─────────────────────────────────────────────── */
    applyPaidOrderResponse(payload) {
      const tab = this.getCurrentTab();
      if (tab && tab.meta && tab.meta.pendingQr) {
        this.qrTabStopBg(tab.id);
        delete tab.meta.pendingQr;
        this.qrTabSave();
      }
      return origApply.call(this, payload);
    },
    /**
     * Esc / đổi hình thức thanh toán / … gọi closeQRModal(): với QR đã gắn tab
     * thì THU NHỎ (giữ QR, dò tiếp) thay vì huỷ. Huỷ thật chỉ qua nút "Hủy".
     */
    closeQRModal() {
      if (this.showQRModal && this.qrTabCanMinimize() && this.qrTabMinimize()) return;
      return origClose.call(this);
    },
    async regenerateQrCode() {
      const before = Number(this.qrOrderId || 0);
      const res = await origRegen.apply(this, arguments);
      if (Number(this.qrOrderId || 0) && Number(this.qrOrderId) !== before) this.qrTabRefreshCode();
      return res;
    },
  });

  Object.assign(ord, {
    /** Tab đang chờ QR: bấm Thanh toán = mở lại QR của nó, không tạo đơn thứ hai */
    submitOrder() {
      const p = typeof this.qrTabPending === "function" ? this.qrTabPending() : null;
      if (p) {
        if (p.status === "paid") this.qrTabComplete();
        else {
          this.showToast && this.showToast("info", "Hoá đơn này đang chờ khách chuyển khoản — mở lại mã QR.");
          this.qrTabOpen();
        }
        return;
      }
      return origSubmit.apply(this, arguments);
    },
  });
})();
