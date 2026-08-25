/**
 * POS Global Customer — GỢI Ý TRA KHÁCH TOÀN QUỐC ở ô tìm khách.
 *
 * ── BÀI TOÁN Ở QUẦY ─────────────────────────────────────────────────────────
 * Ô tìm khách chỉ tra hồ sơ của chính shop đang đứng. Khách quen của shop khác
 * gõ số vào là ra "Không tìm thấy khách phù hợp" — nhân viên tạo hồ sơ mới, và
 * lịch sử mua của khách ở các shop khác coi như không tồn tại.
 *
 * ── FILE NÀY CHỈ LÀM MỘT VIỆC ───────────────────────────────────────────────
 * Tra danh bạ toàn hệ thống rồi hiện một dải gợi ý dưới ô tìm. Bấm vào dải đó
 * thì mở TRANG `pos-customer-lookup` — màn tra cứu đầy đủ.
 *
 * Bản trước dựng hẳn một modal ba cột ngay trong màn bán hàng: markup riêng,
 * CSS riêng, phải chép lại phần nhìn của smart-grid vì màn bán hàng không nạp
 * pos-ui-system.css. Hai bản của cùng một thứ là hai lần sửa mỗi khi nghiệp vụ
 * đổi. Nay màn tra cứu là trang tiện ích thật — vào được từ menu Báo cáo, mở
 * được trong iframe, tự ghi log, và gửi link cho nhau được.
 *
 * ── BA ĐIỀU CỐ Ý ────────────────────────────────────────────────────────────
 *
 * 1. TÌM TRONG SHOP VẪN ĐỨNG TRƯỚC. Dải này nằm DƯỚI danh sách khách của shop
 *    mình — thứ nhân viên cần 9/10 lần.
 *
 * 2. MỘT LƯỢT GỌI. `tgs_pos_customer_search_all` trả cả khách của shop lẫn
 *    danh bạ toàn hệ thống — xem `searchCustomer()` trong pos-customer.js.
 *
 * 3. TRA ĐƯỢC CẢ TÊN LẪN VÀI SỐ CUỐI. Bên PHP đọc wp_global_customer_directory:
 *    tên bỏ dấu (FULLTEXT), số đảo ngược (index). Đổi lại: số khớp theo ĐUÔI,
 *    tên khớp theo TỪ.
 *
 * Xem tgs_shop_management/docs/lich-su-mua-hang-toan-he-thong.md
 */
window.posGlobalCustomerMethods = {
  /* ═══════════════════════════════════════════════════════════════════════
   * TRA CỨU
   * ═══════════════════════════════════════════════════════════════════════ */

  /** Chỉ giữ chữ số và quy 84xxx về 0xxx — khớp với chuẩn hoá bên PHP. */
  normalizeGlobalCustomerPhone(value = "") {
    let digits = String(value || "").replace(/\D/g, "");
    if (digits.startsWith("84") && digits.length >= 10) {
      digits = "0" + digits.slice(2);
    }
    if (digits.length === 9 && !digits.startsWith("0")) {
      digits = "0" + digits;
    }
    return digits;
  },

  /**
   * Chuỗi đem đi tra — giữ NGUYÊN chữ, chỉ cắt khoảng trắng thừa.
   *
   * Tra được cả theo TÊN lẫn số, nên không quy về chữ số: quy về chữ số thì gõ
   * "thuy" ra chuỗi rỗng và không bao giờ tra được theo tên.
   */
  globalCustomerSearchTerm(value = "") {
    return String(value || "").trim().replace(/\s+/g, " ");
  },

  resetGlobalCustomerHint() {
    this.globalCustomerHint = null;
    this.globalCustomerLookupQuery = "";
    this.isLookingUpGlobalCustomer = false;
  },

  hasGlobalCustomerHint() {
    return !!(
      this.globalCustomerHint &&
      this.globalCustomerHint.found &&
      (this.globalCustomerHint.customers || []).length > 0
    );
  },

  globalCustomerHintCustomers() {
    return this.globalCustomerHint?.customers || [];
  },

  /**
   * Tra danh bạ toàn hệ thống.
   *
   * Thường KHÔNG cần gọi trực tiếp: `searchCustomer()` đã lấy sẵn phần này
   * trong cùng một request. Hàm này dành cho các đường vào khác (bấm Enter ở
   * bản gọn) và nhớ lại chuỗi vừa tra để không hỏi lại cùng một câu.
   *
   * @returns {Promise<boolean>} có tìm thấy khách nào không
   */
  async lookupGlobalCustomer(rawQuery = "") {
    const term = this.globalCustomerSearchTerm(
      rawQuery || this.customerSearch || "",
    );

    // Dưới 2 ký tự thì gần như trúng cả bảng — chưa hỏi vội
    if (term.length < 2) {
      this.resetGlobalCustomerHint();
      return false;
    }

    if (this.globalCustomerLookupQuery === term) {
      return this.hasGlobalCustomerHint();
    }

    this.isLookingUpGlobalCustomer = true;
    this.globalCustomerLookupQuery = term;
    this.globalCustomerHint = null;

    try {
      const formData = new FormData();
      formData.append("action", "tgs_pos_global_customer_lookup");
      formData.append("nonce", window.posTailwindConfig?.nonce || "");
      formData.append("phone", term);

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        { method: "POST", body: formData },
      );
      const data = await response.json();

      if (data?.success) {
        /*
         * Giữ payload cả khi không thấy — nó còn mang `reason` (vd gõ tên quá
         * ngắn nên chưa tra). Gán null là mất luôn lời giải thích, nhân viên
         * chỉ thấy im lặng.
         */
        this.globalCustomerHint = data.data || null;
        return !!data.data?.found;
      }

      /*
       * Không tìm thấy KHÁC với tra hỏng (shop chưa cập nhật plugin, chưa có
       * bảng). Tra hỏng thì im lặng: nhân viên vẫn bán bình thường, không việc
       * gì phải hiện lỗi kỹ thuật giữa lúc bán.
       */
      this.globalCustomerHint = null;
      return false;
    } catch (error) {
      this.globalCustomerHint = null;
      return false;
    } finally {
      this.isLookingUpGlobalCustomer = false;
    }
  },

  /** Giữ tên cũ cho các chỗ gọi từ pos-customer.js */
  maybeLookupGlobalCustomer(rawQuery = "") {
    return this.lookupGlobalCustomer(rawQuery);
  },

  /* ═══════════════════════════════════════════════════════════════════════
   * MỞ MÀN TRA CỨU
   * ═══════════════════════════════════════════════════════════════════════ */

  /**
   * Mở trang "Tra cứu lịch sử toàn quốc" trong modal iframe.
   *
   * Truyền sẵn chuỗi đang gõ qua `?q=` để nhân viên khỏi gõ lại. Việc GHI LOG
   * nằm ở `openPosPageModal` → `window.tgsPosOpenPageModal` → `openModal()` —
   * phễu duy nhất, không ghi ở từng nút.
   */
  openGlobalCustomerLookup() {
    const term = this.globalCustomerSearchTerm(
      this.globalCustomerHint?.query || this.customerSearch || "",
    );

    this.showCustomerDropdown = false;

    this.openPosPageModal(
      "Tra cứu lịch sử toàn quốc",
      "pos-customer-lookup",
      term ? { q: term } : {},
      "nut_goi_y_toan_quoc",
    );
  },

  /** Giữ tên cũ: bản trước mở modal tự dựng, nay mở trang. */
  openGlobalCustomerModal(rawQuery = "") {
    if (rawQuery) {
      this.customerSearch = String(rawQuery);
    }
    this.openGlobalCustomerLookup();
  },
};
