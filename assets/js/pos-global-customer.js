/**
 * POS Global Customer — TRA KHÁCH XUYÊN SHOP.
 *
 * ── BÀI TOÁN Ở QUẦY ─────────────────────────────────────────────────────────
 * Ô tìm khách chỉ tra hồ sơ của chính shop đang đứng. Khách quen của shop khác
 * gõ số vào là ra "Không tìm thấy khách phù hợp" — nhân viên tạo hồ sơ mới, và
 * lịch sử mua của khách ở các shop khác coi như không tồn tại.
 *
 * File này nối thêm một bước SAU khi tìm trong shop không ra:
 *
 *   gõ SĐT → không thấy trong shop → tra bảng chung wp_global_customer_purchase
 *          → "Khách vừa mua ở Thế Giới Sữa Cầu Giấy (3 đơn)"
 *          → bấm vào → modal rộng: chọn shop → xem đơn → mở chi tiết đơn
 *          → "Bán tiếp cho khách này" → tạo hồ sơ khách tại shop này rồi bán
 *
 * ── HAI ĐIỀU CỐ Ý ───────────────────────────────────────────────────────────
 *
 * 1. CHỈ TRA KHI TÌM TRONG SHOP KHÔNG RA. Tìm thấy khách ngay tại shop thì
 *    không cần biết khách còn mua ở đâu — thêm một request cho mỗi lần gõ số
 *    của cả 650 shop là tiền thật, đổi lấy thông tin không ai đọc.
 *
 * 2. "Bán tiếp" DÙNG LẠI `tgs_pos_save_customer`, không có đường tạo khách
 *    riêng. Tạo khách còn kèm luật số điện thoại trùng, liên kết tài khoản WP,
 *    email dummy @pos.local… Viết đường thứ hai là chắc chắn có ngày hai đường
 *    lệch luật nhau.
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

  resetGlobalCustomerHint() {
    this.globalCustomerHint = null;
    this.globalCustomerLookupPhone = "";
    this.isLookingUpGlobalCustomer = false;
  },

  hasGlobalCustomerHint() {
    return !!(this.globalCustomerHint && this.globalCustomerHint.found);
  },

  /**
   * Gọi sau khi tìm trong shop trả về 0 kết quả.
   *
   * Nhớ lại SĐT vừa tra (globalCustomerLookupPhone) để gõ thêm một ký tự rồi
   * xoá đi không bắn lại cùng một câu hỏi.
   *
   * @returns {Promise<boolean>} có tìm thấy ở shop khác không
   */
  async maybeLookupGlobalCustomer(rawPhone = "") {
    const phone = this.normalizeGlobalCustomerPhone(
      rawPhone || this.customerSearch || "",
    );

    // Chưa đủ một số điện thoại thì chưa hỏi
    if (phone.length < 9) {
      this.resetGlobalCustomerHint();
      return false;
    }

    if (this.globalCustomerLookupPhone === phone) {
      return this.hasGlobalCustomerHint();
    }

    this.isLookingUpGlobalCustomer = true;
    this.globalCustomerLookupPhone = phone;
    this.globalCustomerHint = null;

    try {
      const formData = new FormData();
      formData.append("action", "tgs_pos_global_customer_lookup");
      formData.append("nonce", window.posTailwindConfig?.nonce || "");
      formData.append("phone", phone);

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        { method: "POST", body: formData },
      );
      const data = await response.json();

      if (data?.success && data.data?.found) {
        this.globalCustomerHint = data.data;
        return true;
      }

      /*
       * Không tìm thấy KHÁC với tra hỏng (shop chưa cập nhật plugin, chưa có
       * bảng). Tra hỏng thì im lặng: nhân viên vẫn tạo khách mới bình thường,
       * không việc gì phải hiện lỗi kỹ thuật giữa lúc bán.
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

  /** Câu tóm tắt hiện ngay dưới ô tìm: "vừa mua ở <shop>" */
  globalCustomerHintLabel() {
    const hint = this.globalCustomerHint;
    if (!hint?.found) return "";

    const shops = Array.isArray(hint.shops) ? hint.shops : [];
    const first = shops[0];
    if (!first) return "";

    const extra = shops.length > 1 ? ` và ${shops.length - 1} shop khác` : "";
    return `${first.shop_name}${extra}`;
  },

  /* ═══════════════════════════════════════════════════════════════════════
   * MODAL
   * ═══════════════════════════════════════════════════════════════════════ */

  async openGlobalCustomerModal(rawPhone = "") {
    const phone = this.normalizeGlobalCustomerPhone(
      rawPhone || this.globalCustomerHint?.phone || this.customerSearch || "",
    );

    if (phone.length < 9) {
      this.showToast("warning", "Cần số điện thoại đầy đủ để tra cứu.");
      return;
    }

    // Mở từ chỗ khác (không qua gợi ý) thì tra trước rồi mới mở
    if (!this.hasGlobalCustomerHint() || this.globalCustomerHint.phone !== phone) {
      const found = await this.maybeLookupGlobalCustomer(phone);
      if (!found) {
        this.showToast("info", "Chưa thấy khách này mua ở shop nào khác.");
        return;
      }
    }

    this.showCustomerDropdown = false;
    this.globalCustomerShopOrders = [];
    this.globalCustomerOrderDetail = null;
    this.globalCustomerActiveBlogId = null;
    this.showGlobalCustomerModal = true;

    const shops = this.globalCustomerHint?.shops || [];
    if (shops.length > 0) {
      this.selectGlobalCustomerShop(shops[0].blog_id);
    }
  },

  closeGlobalCustomerModal() {
    this.showGlobalCustomerModal = false;
    this.globalCustomerShopOrders = [];
    this.globalCustomerOrderDetail = null;
    this.globalCustomerActiveBlogId = null;
    this.isLoadingGlobalCustomerOrders = false;
    this.isLoadingGlobalCustomerDetail = false;
  },

  /** Bấm vào một shop bên trái → nạp danh sách đơn của khách tại shop đó. */
  selectGlobalCustomerShop(blogId) {
    const targetBlogId = parseInt(blogId, 10) || 0;
    if (targetBlogId <= 0) return;

    this.globalCustomerActiveBlogId = targetBlogId;
    this.globalCustomerOrderDetail = null;
    this.globalCustomerShopOrders = [];
    this.isLoadingGlobalCustomerOrders = true;

    const formData = new FormData();
    formData.append("action", "tgs_pos_global_customer_shop_orders");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");
    formData.append("phone", this.globalCustomerHint?.phone || "");
    formData.append("blog_id", targetBlogId);

    fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      body: formData,
    })
      .then((res) => res.json())
      .then((data) => {
        this.isLoadingGlobalCustomerOrders = false;

        // Nhân viên bấm shop khác trong lúc chờ → bỏ kết quả đã cũ
        if (this.globalCustomerActiveBlogId !== targetBlogId) return;

        if (data?.success) {
          this.globalCustomerShopOrders = Array.isArray(data.data?.orders)
            ? data.data.orders
            : [];
          return;
        }

        this.showToast("error", data?.data?.message || "Không đọc được đơn của shop này.");
      })
      .catch(() => {
        this.isLoadingGlobalCustomerOrders = false;
        this.showToast("error", "Không đọc được đơn của shop này.");
      });
  },

  activeGlobalCustomerShop() {
    const shops = this.globalCustomerHint?.shops || [];
    return (
      shops.find((shop) => shop.blog_id === this.globalCustomerActiveBlogId) || null
    );
  },

  /**
   * Mở chi tiết một đơn.
   *
   * Danh sách hiện được bằng bản chụp items_json, nhưng mở một đơn cụ thể thì
   * đọc số GỐC từ shop đã bán — bản chụp không có lô, HSD, chiết khấu từng dòng.
   */
  openGlobalCustomerOrder(order) {
    const blogId = parseInt(order?.blog_id, 10) || 0;
    const ledgerId = parseInt(order?.local_ledger_id, 10) || 0;

    if (blogId <= 0 || ledgerId <= 0) return;

    this.isLoadingGlobalCustomerDetail = true;
    this.globalCustomerOrderDetail = {
      local_ledger_id: ledgerId,
      blog_id: blogId,
      code: order?.code || "",
      loading: true,
    };

    const formData = new FormData();
    formData.append("action", "tgs_pos_global_customer_order_detail");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");
    formData.append("blog_id", blogId);
    formData.append("local_ledger_id", ledgerId);

    fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      body: formData,
    })
      .then((res) => res.json())
      .then((data) => {
        this.isLoadingGlobalCustomerDetail = false;

        if (data?.success) {
          this.globalCustomerOrderDetail = { ...data.data, loading: false };
          return;
        }

        /*
         * Đọc hụt đơn gốc thì rơi về bản chụp, KHÔNG để màn trống. Bản chụp có
         * mã hàng và số lượng — đủ để nhân viên nói chuyện với khách.
         */
        this.globalCustomerOrderDetail = {
          blog_id: blogId,
          local_ledger_id: ledgerId,
          code: order?.code || "",
          total: order?.total || 0,
          created_at: order?.purchased_at || "",
          items: Array.isArray(order?.items) ? order.items : [],
          loading: false,
          is_snapshot: true,
        };
      })
      .catch(() => {
        this.isLoadingGlobalCustomerDetail = false;
        this.globalCustomerOrderDetail = {
          blog_id: blogId,
          local_ledger_id: ledgerId,
          code: order?.code || "",
          total: order?.total || 0,
          created_at: order?.purchased_at || "",
          items: Array.isArray(order?.items) ? order.items : [],
          loading: false,
          is_snapshot: true,
        };
      });
  },

  closeGlobalCustomerOrderDetail() {
    this.globalCustomerOrderDetail = null;
  },

  /* ═══════════════════════════════════════════════════════════════════════
   * BÁN TIẾP — ĐỒNG BỘ KHÁCH VỀ SHOP NÀY
   * ═══════════════════════════════════════════════════════════════════════ */

  /**
   * Tạo hồ sơ khách tại shop đang đứng rồi nạp vào hoá đơn.
   *
   * Dùng lại `tgs_pos_save_customer` — cùng một cửa với nút "+ Tạo khách", nên
   * mọi luật ở đó (SĐT trùng, SĐT của NCC, liên kết tài khoản WP) áp y nguyên.
   * Endpoint đó tự trả về khách CÓ SẴN nếu SĐT đã tồn tại, nên bấm hai lần
   * cũng không tạo hai hồ sơ.
   *
   * Địa chỉ/email/MST lấy theo lần mua GẦN NHẤT của khách ở shop khác — thông
   * tin khách tự khai, chép về là đúng ý "đồng bộ khách về shop này".
   */
  syncGlobalCustomerAndSell() {
    const profile = this.globalCustomerHint?.customer || null;
    const phone = this.normalizeGlobalCustomerPhone(
      profile?.phone || this.globalCustomerHint?.phone || "",
    );

    if (phone.length < 9) {
      this.showToast("warning", "Không có số điện thoại hợp lệ để tạo khách.");
      return;
    }

    if (this.isSyncingGlobalCustomer) return;
    this.isSyncingGlobalCustomer = true;

    const formData = new FormData();
    formData.append("action", "tgs_pos_save_customer");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");
    formData.append("phone", phone);
    formData.append("name", profile?.name || "Khách hàng");
    formData.append("address", profile?.address || "");
    formData.append("email", profile?.email || "");
    formData.append("tax_code", profile?.tax_code || "");
    formData.append(
      "note",
      `Đồng bộ từ ${profile?.last_shop_name || "shop khác"} qua tra cứu khách toàn hệ thống.`,
    );

    fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      body: formData,
    })
      .then((res) => res.json())
      .then((data) => {
        this.isSyncingGlobalCustomer = false;

        if (!data?.success) {
          this.showToast("error", data?.data?.message || "Không tạo được hồ sơ khách.");
          return;
        }

        this.selectCustomer(data.data);
        this.closeGlobalCustomerModal();
        this.resetGlobalCustomerHint();

        this.showToast(
          "success",
          data.data?.existing
            ? `Đã chọn khách ${data.data?.name || phone}`
            : `Đã thêm ${data.data?.name || phone} vào shop và chọn để bán`,
        );
      })
      .catch(() => {
        this.isSyncingGlobalCustomer = false;
        this.showToast("error", "Không tạo được hồ sơ khách.");
      });
  },

  /* ═══════════════════════════════════════════════════════════════════════
   * HIỂN THỊ
   * ═══════════════════════════════════════════════════════════════════════ */

  /** "2026-08-25 11:18:03" → "11:18 25/08/2026" */
  formatGlobalCustomerDate(value) {
    const raw = String(value || "").trim();
    if (!raw) return "";

    const match = raw.match(
      /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/,
    );
    if (!match) return raw;

    const [, y, m, d, hh, mm] = match;
    return hh ? `${hh}:${mm} ${d}/${m}/${y}` : `${d}/${m}/${y}`;
  },

  /** "25/08/2026" gọn cho cột ngày trong bảng đơn */
  formatGlobalCustomerDay(value) {
    const raw = String(value || "").trim();
    const match = raw.match(/^(\d{4})-(\d{2})-(\d{2})/);
    return match ? `${match[3]}/${match[2]}/${match[1]}` : raw;
  },
};
