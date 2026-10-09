/**
 * POS Split Payment Module
 * Ho tro thanh toan ket hop nhieu phuong thuc.
 *
 * Exports: window.posSplitPaymentMethods
 */

/**
 * Hỏi lại khi tích "Chuyển khoản" trong Đa HTTT: tiền về TK CÔNG TY TỔNG (NHCT09 – TMĐT), chỉ dành
 * cho đơn thương mại điện tử. Dùng chung cho bán hàng / đối trừ / thu thêm / sửa HTTT.
 * Trả true = cho tích (không phải "Chuyển khoản" thì luôn true).
 */
window.tgsConfirmCompanyTransfer = window.tgsConfirmCompanyTransfer || function (label) {
  if (String(label || "").trim().toLowerCase() !== "chuyển khoản") return true;
  return window.confirm(
    "⚠ CHUYỂN KHOẢN = TIỀN VÀO TÀI KHOẢN CÔNG TY TỔNG\n"
    + "NHCT09 · Vietinbank CN Hà Tây, HN (TMĐT)\n\n"
    + "CHỈ chọn cho đơn THƯƠNG MẠI ĐIỆN TỬ (khách chuyển thẳng về tài khoản công ty).\n"
    + "Khách quét QR tại shop → chọn \"QR VTB CT\", KHÔNG chọn ô này.\n\n"
    + "Bấm OK nếu đúng là đơn thương mại điện tử."
  );
};

window.posSplitPaymentMethods = {
  isSplitPayment: false,
  splitPayments: [],

  /*
   * ═══════════════════════════════════════════════════════════════════════
   * MỖI HÌNH THỨC MỘT DÒNG CỐ ĐỊNH, TICK VÀO ĐỂ DÙNG
   * ═══════════════════════════════════════════════════════════════════════
   *
   * Bản trước để nhân viên tự "+ Thêm hình thức" rồi chọn trong ô xổ xuống,
   * dòng nào thừa thì "Xóa". Ba thao tác cho một việc, và luôn phải nhớ hình
   * thức nào đã dùng ở dòng nào.
   *
   * Nay bày sẵn TẤT CẢ hình thức đang có, mỗi cái một ô: tick vào là dùng, bỏ
   * tick là thôi. Không thêm, không xoá, không trùng lặp.
   *
   * Dòng không tick thì số tiền về 0 — mà chỗ gửi lên máy chủ vốn đã lọc bỏ
   * dòng 0đ, nên phía sau không phải sửa gì.
   */

  /** Mệnh giá voucher: số tiền điền phải là bội số của con số này */
  SPLIT_VOUCHER_DENOMS: {
    voucher_20k: 20000,
    voucher_37k: 37000,
  },

  createSplitPaymentRow(method = "cash", amount = 0, label = "Tiền mặt", active = null) {
    const value = Math.max(0, Math.round(Number(amount || 0)));

    return {
      method,
      amount: value,
      label,
      // Chưa nói rõ thì suy từ số tiền: có tiền nghĩa là đang dùng
      active: active === null ? value > 0 : !!active,
      _previousMethod: method,
    };
  },

  /**
   * Tổng cần chia của "Đa hình thức thanh toán".
   *
   * Bình thường là tổng đơn (getTotalWithTax()). Nhưng đơn đang đối trừ
   * (Hoàn hàng kết hợp đổi trả) thì KHÔNG chia theo tổng đơn — dòng đối trừ
   * (đúng bằng phiếu hoàn, luôn tiền mặt) đã tự động chốt ở server, Đa HTTT ở
   * đây chỉ chia PHẦN CHÊNH còn lại (getPendingExchangeDifference()). Chia
   * theo tổng đơn thì tổng các dòng dư hẳn phần phiếu hoàn, không tài nào
   * bấm "khớp tổng" được.
   */
  getSplitTargetTotal() {
    if (typeof this.hasPendingExchangeReturn === "function" && this.hasPendingExchangeReturn()) {
      return Math.max(0, Math.round(Number(this.getPendingExchangeDifference?.() || 0)));
    }
    return Math.max(0, Math.round(Number(this.getTotalWithTax() || 0)));
  },

  getSplitVoucherDenom(method = "") {
    return this.SPLIT_VOUCHER_DENOMS[String(method || "")] || 0;
  },

  isSplitVoucherMethod(method = "") {
    return this.getSplitVoucherDenom(method) > 0;
  },

  isSplitQrMethod(method = "") {
    return String(method || "").startsWith("ttck_up_");
  },

  hasOtherSplitQrRow(currentIndex) {
    return (this.splitPayments || []).some(
      (row, idx) =>
        idx !== currentIndex &&
        this.isSplitQrMethod(row?.method) &&
        Number(row?.amount || 0) >= 0,
    );
  },

  /** Các hình thức TT đã đồng bộ + tick Hiện POS (ngoài Tiền mặt/QR VTB CT) — cho Đa HTTT. */
  getHtsoftSplitExtraOptions() {
    const pms = Array.isArray(window.posTailwindConfig?.htsoftPaymentMethods)
      ? window.posTailwindConfig.htsoftPaymentMethods
      : [];
    return pms.map((pm) => ({
      value: pm.value,
      label: pm.label,
      htttid: pm.htttid || "",
      nhid: pm.nhid || "",
    }));
  },

  getSplitBaseMethodOptions() {
    // "quét mã đi" (cổng QR động) hiện là "QR VTB CT" — bỏ "Thẻ" + tên cổng thô.
    const qrOptions = (Array.isArray(this.wooGateways) ? this.wooGateways : [])
      .filter(
        (gateway) =>
          gateway?.id &&
          (String(gateway.id).startsWith("ttck_up_") ||
            String(gateway.title || gateway.method_title || "").toLowerCase().includes("quét mã")),
      )
      .slice(0, 1)
      .map((gateway) => ({ value: gateway.id, label: "QR VTB CT" }));

    return [
      { value: "cash", label: "Tiền mặt" },
      ...qrOptions,
      ...this.getHtsoftSplitExtraOptions(),
      /*
       * BA LOẠI VOUCHER, KHÁC NHAU Ở CHỖ CÓ MỆNH GIÁ HAY KHÔNG.
       *
       * "Voucher" trơn: số tiền tự do — voucher in tay, voucher tri ân, phiếu
       * giảm giá lẻ… nhập bao nhiêu cũng được.
       *
       * Hai loại còn lại có mệnh giá cố định nên số tiền phải là BỘI SỐ: khách
       * đưa hai tờ 20K thì ghi 40.000, không có chuyện ghi 45.000 rồi bảo là
       * voucher 20K. Mệnh giá khai ở SPLIT_VOUCHER_DENOMS.
       */
      { value: "voucher", label: "Voucher" },
      { value: "voucher_20k", label: "Voucher 20K - TGS Dokma" },
      { value: "voucher_37k", label: "Voucher 37K - TGS Dokma" },
    ].filter(
      (option, index, list) =>
        list.findIndex((item) => item.value === option.value) === index,
    );
  },

  getDefaultSplitQrMethod() {
    const qrOption = this.getSplitBaseMethodOptions().find((option) =>
      this.isSplitQrMethod(option.value),
    );
    return qrOption?.value || "";
  },

  getSplitMethodLabel(method = "") {
    const matched = this.getSplitBaseMethodOptions().find(
      (option) => option.value === method,
    );
    return matched?.label || String(method || "");
  },

  /*
   * ═══════════════════════════════════════════════════════════════════════
   * BẢNG HÌNH THỨC THANH TOÁN CHO MÀN QR
   * ═══════════════════════════════════════════════════════════════════════
   *
   * Màn QR trước đây chỉ có mỗi mã và số tiền của DÒNG QUÉT MÃ. Với đơn đa
   * hình thức thì đó là con số nhỏ hơn tổng đơn — thu ngân nhìn 427.778 trên
   * màn trong khi hoá đơn là 430.000, không có gì để đối chiếu xem phần còn
   * lại đã thu đủ chưa.
   *
   * Nay dựng sẵn danh sách để bày bên trái màn QR: tổng đơn, từng hình thức
   * khách trả, và dòng nào đang được quét. Thu ngân soát lại một lượt trong
   * lúc khách quét mã — đúng chỗ và đúng lúc, vì sau bước này là ghi sổ.
   *
   * Đơn một hình thức cũng dùng chung hàm này (một dòng duy nhất), để hai
   * luồng không hiện ra hai kiểu khác nhau.
   */
  qrSummaryRows() {
    const rows = [];
    const scanning = String(this.qrPreviewTitle || "").trim();

    // Đơn đổi-trả: khoản ĐỐI TRỪ (tiền mặt = tiền vừa hoàn) do server tự chèn vào
    // phiếu thu. Hiện nó ở đây để tổng KHỚP tổng đơn — nếu không sẽ báo "LỆCH" sai
    // vì cột này chỉ đang cộng phần khách trả thêm.
    const hasExchange =
      typeof this.hasPendingExchangeReturn === "function" &&
      this.hasPendingExchangeReturn();
    if (hasExchange) {
      const refund = Math.max(0, Number(this.getPendingExchangeRefundTotal?.() || 0));
      if (refund > 0) {
        const code = this.pendingExchangeSaleCode?.() || "";
        rows.push({
          label: "Đối trừ phiếu hoàn" + (code ? " " + code : ""),
          amount: refund,
          isScanning: false,
        });
      }
    }

    if (this.isSplitPayment) {
      (Array.isArray(this.splitPayments) ? this.splitPayments : []).forEach(
        (row) => {
          const amount = Math.max(0, Math.round(Number(row?.amount || 0)));
          if (!row?.active || amount <= 0) return;

          const label = row.label || this.getSplitMethodLabel(row.method);
          rows.push({
            label: label,
            amount: amount,
            // Dòng khách đang quét: tô lên để không lẫn với mấy dòng đã thu.
            isScanning: scanning !== "" && label === scanning,
          });
        },
      );

      return rows;
    }

    // Một hình thức: vẫn hiện một dòng cho hai luồng nhìn giống nhau. Đổi-trả thì
    // dòng này CHỈ là phần khách trả thêm (tổng đơn − tiền hoàn), vì khoản đối trừ
    // đã có dòng riêng ở trên — không dùng cả tổng đơn kẻo cộng đôi.
    const single = hasExchange
      ? Math.max(0, Number(this.getPendingExchangeDifference?.() || 0))
      : Math.max(0, Math.round(Number(this.getTotalWithTax() || 0)));
    if (single > 0) {
      rows.push({
        label: this.getSplitMethodLabel(this.paymentMethod)
          || String(this.paymentMethod || "Thanh toán"),
        amount: single,
        isScanning: true,
      });
    }

    return rows;
  },

  /** Tổng các dòng đang tick — để đối chiếu với tổng đơn ngay trên màn QR. */
  qrSummaryTotal() {
    return this.qrSummaryRows().reduce(
      (sum, row) => sum + Math.max(0, Number(row.amount) || 0),
      0,
    );
  },

  /**
   * DÒNG CÂN BẰNG — nơi phần tiền còn lại tự dồn về.
   *
   * Ưu tiên quét mã (chuyển khoản), không có thì Thẻ, cuối cùng mới Tiền mặt.
   * Nhờ có nó, tổng các dòng LUÔN khớp tổng đơn: nhân viên chỉ cần gõ mấy dòng
   * mình biết (voucher 20.000, tiền mặt 50.000), phần dư máy tự đẩy về đây.
   *
   * KHÔNG chọn voucher làm dòng cân bằng: số tiền ở đó phải là bội mệnh giá,
   * dồn phần lẻ vào là sai ngay.
   */
  getSplitBalanceMethod() {
    const qrMethod = this.getDefaultSplitQrMethod();
    if (qrMethod) {
      return qrMethod;
    }

    const options = this.getSplitBaseMethodOptions();
    const card = options.find((option) => option.value === "card");
    return card ? "card" : "cash";
  },

  createDefaultSplitPayments() {
    const total = this.getSplitTargetTotal();
    const balanceMethod = this.getSplitBalanceMethod();

    // Mở màn: mọi hình thức đều có mặt, tiền dồn hết vào dòng cân bằng
    return this.getSplitBaseMethodOptions().map((option) =>
      this.createSplitPaymentRow(
        option.value,
        option.value === balanceMethod ? total : 0,
        option.label,
        option.value === balanceMethod,
      ),
    );
  },

  /**
   * Dựng lại đủ danh sách: mỗi hình thức đang có một dòng, giữ nguyên số tiền
   * và trạng thái tick của những dòng đã gõ trước đó.
   *
   * Hình thức nào biến mất khỏi cấu hình (gỡ một cổng QR chẳng hạn) thì dòng đó
   * rơi ra luôn — giữ lại là gửi lên máy chủ một cổng không còn tồn tại.
   */
  normalizeSplitPaymentRows(rows = [], { ensureMinimum = false } = {}) {
    const daGo = new Map();

    (Array.isArray(rows) ? rows : []).forEach((row) => {
      if (!row || typeof row !== "object") {
        return;
      }
      const method = String(row.method || "").trim();
      if (!method || method === "split" || daGo.has(method)) {
        return;
      }
      daGo.set(method, row);
    });

    const normalized = this.getSplitBaseMethodOptions().map((option) => {
      const cu = daGo.get(option.value);
      const amount = Math.max(0, Math.round(Number(cu?.amount || 0)));

      return this.createSplitPaymentRow(
        option.value,
        amount,
        option.label,
        cu ? (cu.active === undefined ? amount > 0 : !!cu.active) : false,
      );
    });

    // Chưa có dòng nào được dùng thì mở màn như lúc mới vào
    if (ensureMinimum && !normalized.some((row) => row.active)) {
      return this.createDefaultSplitPayments();
    }

    return normalized;
  },

  syncSplitPaymentStateToCurrentTab() {
    const tab = typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null;
    if (!tab || !tab.meta || typeof tab.meta !== "object") {
      return;
    }

    tab.meta.isSplitPayment = !!this.isSplitPayment;
    tab.meta.splitPayments = this.isSplitPayment
      ? this.normalizeSplitPaymentRows(this.splitPayments, { ensureMinimum: true })
      : [];

    if (typeof this.queueCartStateSave === "function") {
      this.queueCartStateSave();
    }
  },

  restoreSplitPaymentStateFromTab(tab = null) {
    const currentTab =
      tab || (typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null);
    const meta = currentTab?.meta && typeof currentTab.meta === "object" ? currentTab.meta : null;
    if (!meta) {
      this.isSplitPayment = false;
      this.splitPayments = [];
      return;
    }

    this.isSplitPayment = meta.paymentMethod === "split" || !!meta.isSplitPayment;
    this.splitPayments = this.isSplitPayment
      ? this.normalizeSplitPaymentRows(meta.splitPayments, { ensureMinimum: true })
      : [];
  },

  clearSplitPaymentState() {
    this.isSplitPayment = false;
    this.splitPayments = [];
    this.showSplitPaymentModal = false;
    this.syncSplitPaymentStateToCurrentTab();
  },

  toggleSplitPayment() {
    if (this.isSplitPayment || this.paymentMethod === "split") {
      this.clearSplitPaymentState();
      this.paymentMethod = "cash";
      if (typeof this.updateCurrentInvoiceMeta === "function") {
        this.updateCurrentInvoiceMeta("paymentMethod", "cash");
      }
      this.cash = this.getTotalWithTax();
      this.updateChange();
      return;
    }

    this.paymentMethod = "split";
    if (typeof this.updateCurrentInvoiceMeta === "function") {
      this.updateCurrentInvoiceMeta("paymentMethod", "split");
    }
    this.openSplitPaymentModal();
  },

  openSplitPaymentModal() {
    const tab = typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null;
    const existingRows =
      tab?.meta?.paymentMethod === "split" || tab?.meta?.isSplitPayment
        ? tab?.meta?.splitPayments
        : [];

    this.isSplitPayment = true;
    this.paymentMethod = "split";
    this.splitPayments = this.normalizeSplitPaymentRows(existingRows, {
      ensureMinimum: true,
    });
    this.showSplitPaymentModal = true;
    this.syncSplitPaymentStateToCurrentTab();
  },

  closeSplitPaymentModal() {
    this.showSplitPaymentModal = false;
    this.restoreSplitPaymentStateFromTab();
  },

  getUsedSplitMethods(exceptIndex = -1) {
    return new Set(
      (Array.isArray(this.splitPayments) ? this.splitPayments : [])
        .map((row, index) => (index === exceptIndex ? "" : String(row?.method || "").trim()))
        .filter(Boolean),
    );
  },

  getSplitMethodOptions(index = -1) {
    const usedMethods = this.getUsedSplitMethods(index);
    return this.getSplitBaseMethodOptions().map((option) => ({
      ...option,
      disabled: usedMethods.has(option.value),
    }));
  },

  /*
   * ═══════════════════════════════════════════════════════════════════════
   * BẬT / TẮT MỘT HÌNH THỨC
   * ═══════════════════════════════════════════════════════════════════════
   */

  /** Số tiền chưa được xếp vào đâu (bỏ qua dòng đang xét) */
  getSplitUnassignedAmount(exceptIndex = -1) {
    const total = this.getSplitTargetTotal();
    const daXep = (this.splitPayments || []).reduce((sum, row, idx) => {
      if (idx === exceptIndex || !row?.active) {
        return sum;
      }
      return sum + Math.max(0, Math.round(Number(row?.amount || 0)));
    }, 0);

    return total - daXep;
  },

  /**
   * Số tiền điền sẵn khi vừa tick vào một hình thức.
   *
   * Voucher: mệnh giá cố định nên chỉ điền được BỘI SỐ. Đơn còn thiếu 45.000
   * mà tick voucher 20K thì điền 40.000 (hai tờ), phần 5.000 còn lại để dòng
   * cân bằng lo — điền 45.000 vào đó là ghi sai một loại phiếu.
   *
   * Hình thức thường: điền trọn phần còn thiếu, khỏi phải gõ.
   */
  getSplitPrefillAmount(index) {
    const conThieu = Math.max(0, this.getSplitUnassignedAmount(index));
    const denom = this.getSplitVoucherDenom(this.splitPayments?.[index]?.method);

    if (denom > 0) {
      return Math.floor(conThieu / denom) * denom;
    }

    return conThieu;
  },

  toggleSplitRowActive(index, ev) {
    const row = this.splitPayments?.[index];
    if (!row) return;

    // "Chuyển khoản" = tiền về TK CÔNG TY TỔNG (NHCT09, TMĐT) — hỏi lại trước khi tích.
    if (!row.active && typeof window.tgsConfirmCompanyTransfer === "function"
        && !window.tgsConfirmCompanyTransfer(row.label)) {
      if (ev && ev.target) ev.target.checked = false;
      return;
    }

    if (row.active) {
      row.active = false;
      row.amount = 0;
    } else {
      row.active = true;
      row.amount = this.getSplitPrefillAmount(index);
    }

    this.rebalanceSplitToBalanceRow(index);
    this.syncSplitPaymentStateToCurrentTab();
  },

  /**
   * Dồn phần chênh về DÒNG CÂN BẰNG để tổng luôn khớp tổng đơn.
   *
   * Không đụng tới dòng nhân viên vừa gõ (exceptIndex) — sửa ngay dưới tay
   * người đang gõ là thứ khó chịu nhất.
   *
   * Dòng cân bằng chưa tick, hoặc chính nó vừa được gõ, thì thôi: để lệch và
   * hiện câu "còn thiếu…" cho nhân viên tự quyết, còn hơn tự ý bật một hình
   * thức thanh toán mà họ không chọn.
   */
  rebalanceSplitToBalanceRow(exceptIndex = -1) {
    const balanceMethod = this.getSplitBalanceMethod();
    const idx = (this.splitPayments || []).findIndex(
      (row) => String(row?.method || "") === balanceMethod,
    );

    if (idx < 0 || idx === exceptIndex) return;

    const row = this.splitPayments[idx];
    if (!row?.active) return;

    const conLai = this.getSplitUnassignedAmount(idx);
    row.amount = Math.max(0, conLai);
  },

  handleCompactSplitMethodChange(index, method) {
    const row = this.splitPayments[index];
    if (!row) return;

    const normalizedMethod = String(method || "").trim();
    const usedMethods = this.getUsedSplitMethods(index);
    if (!normalizedMethod || usedMethods.has(normalizedMethod) || normalizedMethod === "split") {
      this.showToast("warning", "Hình thức này đã được chọn ở dòng khác.");
      row.method = row._previousMethod || row.method || "cash";
      row.label = this.getSplitMethodLabel(row.method);
      return;
    }

    row.method = normalizedMethod;
    row._previousMethod = normalizedMethod;
    row.label = this.getSplitMethodLabel(normalizedMethod);
    this.syncSplitPaymentStateToCurrentTab();
  },

  handleSplitMethodChange(index, method) {
    this.handleCompactSplitMethodChange(index, method);
  },

  updateCompactSplitAmount(index, value) {
    const row = this.splitPayments?.[index];
    if (!row) return;

    const total = this.getSplitTargetTotal();
    const requested = parseInt(String(value || "").replace(/\D/g, ""), 10) || 0;

    row.amount = Math.min(Math.max(0, requested), total);
    // Gõ số vào một dòng tức là đang dùng nó
    row.active = row.amount > 0 ? true : row.active;

    this.rebalanceSplitToBalanceRow(index);
    this.syncSplitPaymentStateToCurrentTab();
  },

  /*
   * ═══════════════════════════════════════════════════════════════════════
   * SOI LẠI TRƯỚC KHI CHỐT
   * ═══════════════════════════════════════════════════════════════════════
   */

  /** Câu sai của riêng một dòng, rỗng nghĩa là dòng đó ổn */
  getSplitRowError(index) {
    const row = this.splitPayments?.[index];
    if (!row || !row.active) {
      return "";
    }

    const amount = Math.max(0, Math.round(Number(row.amount || 0)));
    const denom = this.getSplitVoucherDenom(row.method);

    if (denom > 0) {
      if (amount <= 0) {
        return `Cần ít nhất 1 tờ ${this.formatNumber(denom)}đ`;
      }
      if (amount % denom !== 0) {
        const so = Math.floor(amount / denom);
        return `Phải là bội số của ${this.formatNumber(denom)}đ — gần nhất: ${this.formatNumber(so * denom)}đ`;
      }
      return "";
    }

    if (amount <= 0) {
      return "Chưa nhập số tiền";
    }

    return "";
  },

  /** Số tờ voucher của một dòng, để hiện cho nhân viên đếm lại */
  getSplitVoucherCount(index) {
    const row = this.splitPayments?.[index];
    const denom = this.getSplitVoucherDenom(row?.method);
    if (denom <= 0) return 0;

    return Math.floor(Math.max(0, Math.round(Number(row?.amount || 0))) / denom);
  },

  /** Câu chặn chung, rỗng nghĩa là cho chốt đơn */
  getSplitValidationError() {
    const rows = Array.isArray(this.splitPayments) ? this.splitPayments : [];
    const dangDung = rows.filter((row) => row?.active);

    if (dangDung.length === 0) {
      return "Chọn ít nhất một hình thức thanh toán.";
    }

    for (let i = 0; i < rows.length; i += 1) {
      const loi = this.getSplitRowError(i);
      if (loi) {
        return `${rows[i].label}: ${loi}`;
      }
    }

    const remaining = this.getSplitRemaining();
    if (Math.abs(remaining) >= 1) {
      const label =
        typeof this.hasPendingExchangeReturn === "function" && this.hasPendingExchangeReturn()
          ? "phần chênh cần thu thêm"
          : "tổng đơn";
      return remaining > 0
        ? `Còn thiếu ${this.formatNumber(remaining)}đ so với ${label}.`
        : `Đang thừa ${this.formatNumber(Math.abs(remaining))}đ so với ${label}.`;
    }

    return "";
  },

  /*
   * ─── BA HÀM CŨ, GIỮ LẠI CHO HAI BỐ CỤC ĐỜI TRƯỚC ───────────────────────
   *
   * Bố cục 'classic' vẫn còn nút "+ Thêm hình thức" / "Xóa" và ô xổ xuống chọn
   * hình thức. Mô hình mới không còn thêm/xoá dòng nữa (mọi hình thức đã bày
   * sẵn), nhưng bỏ hẳn ba hàm này thì mấy nút đó gọi vào chỗ trống và Alpine
   * chết cả màn. Ánh xạ chúng về việc gần nhất trong mô hình mới.
   */
  addSplitRow() {
    this.showToast("info", "Mọi hình thức đã bày sẵn — tick vào ô cần dùng.");
  },

  removeSplitRow(index) {
    const row = this.splitPayments?.[index];
    if (!row || !row.active) return;
    this.toggleSplitRowActive(index);
  },

  handleSplitMethodChange(index, method) {
    const row = this.splitPayments?.[index];
    if (!row) return;
    // Không đổi hình thức của một dòng nữa: mỗi hình thức đã có dòng riêng
    row.method = row._previousMethod || row.method;
  },

  updateSplitAmount(index, value) {
    this.updateCompactSplitAmount(index, value);
  },

  redistributeSplitPaymentDelta(changedIndex, delta, total) {
    if (!Array.isArray(this.splitPayments) || this.splitPayments.length !== 2) {
      return;
    }

    const otherIndexes = this.splitPayments
      .map((_, index) => index)
      .filter((index) => index !== changedIndex);

    if (delta > 0) {
      let remainingIncrease = delta;
      for (const index of otherIndexes) {
        if (remainingIncrease <= 0) break;

        const row = this.splitPayments[index];
        const currentAmount = Math.max(0, Math.round(Number(row?.amount || 0)));
        const reduction = Math.min(currentAmount, remainingIncrease);
        row.amount = currentAmount - reduction;
        remainingIncrease -= reduction;
      }
      return;
    }

    const amountToAdd = Math.abs(delta);
    const receiverIndex = otherIndexes[0];
    if (receiverIndex === undefined) {
      return;
    }

    const receiver = this.splitPayments[receiverIndex];
    receiver.amount = Math.max(
      0,
      Math.round(Number(receiver?.amount || 0)) + amountToAdd,
    );

    const normalizedTotal = this.getSplitTotal();
    if (normalizedTotal > total) {
      receiver.amount = Math.max(0, Number(receiver.amount || 0) - (normalizedTotal - total));
    }
  },

  autoFillFirstSplit() {
    if (!Array.isArray(this.splitPayments) || this.splitPayments.length < 2) {
      return;
    }

    const otherSum = this.splitPayments.reduce((sum, row, index) => {
      if (index === 0) {
        return sum;
      }
      return sum + Math.max(0, Number(row?.amount || 0));
    }, 0);

    this.splitPayments[0].amount = Math.max(
      0,
      Math.round(this.getSplitTargetTotal() - otherSum),
    );
    this.syncSplitPaymentStateToCurrentTab();
  },

  getSplitQrRows() {
    if (!this.isSplitPayment || !Array.isArray(this.splitPayments)) {
      return [];
    }

    return this.splitPayments.filter(
      (row) => this.isSplitQrMethod(row?.method) && Number(row?.amount || 0) > 0,
    );
  },

  getPrimarySplitQrRow() {
    const rows = this.getSplitQrRows();
    return rows.length > 0 ? rows[0] : null;
  },

  getSplitCashAmount() {
    return Math.max(
      0,
      Math.round(
        (this.splitPayments || []).reduce((sum, row) => {
          if (String(row?.method || "") !== "cash") {
            return sum;
          }
          return sum + Number(row?.amount || 0);
        }, 0),
      ),
    );
  },

  getSplitTotal() {
    return (this.splitPayments || []).reduce(
      (sum, row) => sum + Math.max(0, Number(row?.amount || 0)),
      0,
    );
  },

  getSplitRemaining() {
    return Math.round(this.getSplitTargetTotal() - this.getSplitTotal());
  },

  isSplitPaymentValid() {
    if (!this.isSplitPayment) return true;

    const rows = this.normalizeSplitPaymentRows(this.splitPayments, { ensureMinimum: true });
    if (rows.length < 2) {
      return false;
    }

    const usedMethods = new Set();
    for (const row of rows) {
      const method = String(row?.method || "").trim();
      if (!method || method === "split" || usedMethods.has(method)) {
        return false;
      }
      usedMethods.add(method);
    }

    return Math.abs(this.getSplitRemaining()) < 1;
  },

  getSplitPaymentSummary() {
    if (!this.isSplitPayment || this.splitPayments.length === 0) return "";
    return this.splitPayments
      .filter((row) => Number(row?.amount || 0) > 0)
      .map((row) => `${row.label}: ${this.formatPrice(row.amount)}`)
      .join(" + ");
  },

  confirmCompactSplitPayment() {
    this.splitPayments = this.normalizeSplitPaymentRows(this.splitPayments, {
      ensureMinimum: true,
    });

    /*
     * Một câu chặn duy nhất cho mọi lỗi: chưa tick dòng nào, voucher lẻ mệnh
     * giá, hay tổng chưa khớp. Trước đây mỗi loại lỗi một nhánh riêng mà vẫn bỏ
     * sót — voucher thì chưa có luật nào để sót.
     */
    const loi = this.getSplitValidationError();
    if (loi) {
      this.showToast("warning", loi);
      return;
    }

    this.isSplitPayment = true;
    this.paymentMethod = "split";
    this.cash = this.getSplitCashAmount();
    this.customerCashGiven = this.cash;
    this.change = 0;
    this.showSplitPaymentModal = false;
    if (typeof this.updateCurrentInvoiceMeta === "function") {
      this.updateCurrentInvoiceMeta("paymentMethod", "split");
    }
    this.syncSplitPaymentStateToCurrentTab();

    /*
     * Không hỏi lại "khách lẻ?" nữa — bỏ đồng loạt ở cả ba luồng thanh toán
     * (tiền mặt, chuyển khoản/thẻ, hỗn hợp) để thao tác giống nhau và nhanh
     * nhất. Xem chú thích ở pos-order.js.
     */
    this.processSubmitOrder();
  },
};
