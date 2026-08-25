/**
 * POS Global Customer — LỊCH SỬ MUA HÀNG TOÀN HỆ THỐNG.
 *
 * ── BÀI TOÁN Ở QUẦY ─────────────────────────────────────────────────────────
 * Ô tìm khách chỉ tra hồ sơ của chính shop đang đứng. Khách quen của shop khác
 * gõ số vào là ra "Không tìm thấy khách phù hợp" — nhân viên tạo hồ sơ mới, và
 * lịch sử mua của khách ở các shop khác coi như không tồn tại.
 *
 * File này thêm một tầng tra cứu đi kèm việc tìm trong shop:
 *
 *   gõ tên hoặc vài số cuối
 *      → MỘT request `tgs_pos_customer_search_all`
 *      → trả về `local` (khách của shop, hiện TRƯỚC) + `global` (danh bạ)
 *      → dải "Toàn hệ thống: 2 khách · 5 đơn" luôn có mặt
 *      → bấm vào → modal rộng: khách → shop → đơn → chi tiết đơn
 *      → "Bán tiếp" → tạo hồ sơ khách tại shop này rồi bán
 *
 * ── BỐN ĐIỀU CỐ Ý ───────────────────────────────────────────────────────────
 *
 * 1. TÌM TRONG SHOP VẪN ĐỨNG TRƯỚC. Kết quả shop mình hiện nguyên như cũ ở
 *    trên; phần toàn hệ thống nằm dưới. Khách của shop mình là thứ nhân viên
 *    cần 9/10 lần, không được đẩy xuống dưới vì một tính năng mới.
 *
 * 2. MỘT LƯỢT GỌI, KHÔNG HAI. Trước đây mỗi lần gõ là hai request. Nay một —
 *    xem `searchCustomer()` trong pos-customer.js.
 *
 * 3. TÌM ĐƯỢC CẢ TÊN LẪN VÀI SỐ CUỐI. Bên PHP đọc bảng danh bạ
 *    wp_global_customer_directory: tên đã bỏ dấu viết thường
 *    (`customer_name_search`), số đã đảo ngược (`customer_phone_rev`) để tìm
 *    ĐUÔI số mà vẫn chạy trên index. Đổi lại: số khớp theo đuôi, gõ khúc giữa
 *    của số thì không ra.
 *
 * 4. "Bán tiếp" DÙNG LẠI `tgs_pos_save_customer`, không có đường tạo khách
 *    riêng. Tạo khách còn kèm luật số điện thoại trùng, SĐT của nhà cung cấp,
 *    liên kết tài khoản WP, email dummy @pos.local… Viết đường thứ hai là chắc
 *    chắn có ngày hai đường lệch luật nhau.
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
   * Tra được cả theo TÊN lẫn số, nên không quy về chữ số nữa: quy về chữ số
   * thì gõ "thuy" ra chuỗi rỗng và không bao giờ tra được theo tên.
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

  /**
   * Tra bảng toàn hệ thống. Gọi sau mỗi lần tìm trong shop, bất kể tìm được
   * hay không — phần toàn hệ thống là mục xem thêm, không phải đường chữa cháy.
   *
   * Nhớ lại chuỗi vừa tra (globalCustomerLookupQuery) để gõ thêm một ký tự rồi
   * xoá đi không bắn lại cùng một câu hỏi.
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
        // Giữ cả khi không thấy — payload còn mang `reason` để giải thích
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

  globalCustomerHintCustomers() {
    return this.globalCustomerHint?.customers || [];
  },

  /**
   * Câu tóm tắt hiện dưới ô tìm.
   *
   * Một khách thì nói tên shop khách vừa mua — cụ thể, đọc là hiểu ngay. Nhiều
   * khách thì chỉ đếm, vì liệt kê ra một dòng thành mớ chữ không ai đọc.
   */
  globalCustomerHintLabel() {
    const customers = this.globalCustomerHintCustomers();
    if (customers.length === 0) return "";

    if (customers.length === 1) {
      const shops = customers[0].shops || [];
      const first = shops[0];
      if (!first) return customers[0].name || customers[0].phone || "";
      const extra = shops.length > 1 ? ` và ${shops.length - 1} shop khác` : "";
      return `${first.shop_name}${extra}`;
    }

    const totals = this.globalCustomerHint?.totals || {};
    const more = this.globalCustomerHint?.truncated ? "+" : "";
    return `${customers.length}${more} khách · ${totals.order_count || 0} đơn`;
  },

  /* ═══════════════════════════════════════════════════════════════════════
   * MODAL
   * ═══════════════════════════════════════════════════════════════════════ */

  async openGlobalCustomerModal(rawQuery = "") {
    const term = this.globalCustomerSearchTerm(
      rawQuery || this.globalCustomerHint?.query || this.customerSearch || "",
    );

    if (term.length < 2) {
      this.showToast("warning", "Gõ ít nhất 2 ký tự để tra cứu.");
      return;
    }

    // Mở từ chỗ khác (không qua dải gợi ý) thì tra trước rồi mới mở
    if (!this.hasGlobalCustomerHint() || this.globalCustomerHint.query !== term) {
      const found = await this.lookupGlobalCustomer(term);
      if (!found) {
        this.showToast("info", "Chưa thấy khách nào khớp trong hệ thống.");
        return;
      }
    }

    this.showCustomerDropdown = false;
    this.globalCustomerShopOrders = [];
    this.globalCustomerOrderDetail = null;
    this.globalCustomerActiveBlogId = null;
    this.showGlobalCustomerModal = true;

    const customers = this.globalCustomerHintCustomers();
    if (customers.length > 0) {
      this.selectGlobalCustomerPerson(customers[0].phone);
    }

    this.refreshGlobalCustomerGrids();
  },

  /**
   * Bắt smart-grid đo lại bề rộng cột sau khi modal hiện ra.
   *
   * Lúc nạp trang modal đang display:none nên clientWidth = 0 — smart-grid
   * chia cột theo con số 0 đó và bảng ra dúm dó. Nó có sẵn listener `resize`
   * cho mỗi bảng, nên bắn một sự kiện resize là mọi bảng tự chia lại; không
   * phải chạm vào API riêng của nó.
   */
  refreshGlobalCustomerGrids() {
    this.$nextTick(() => {
      window.requestAnimationFrame(() => {
        if (typeof window.tgsPosSmartGridInit === "function") {
          // Bảng vừa được Alpine dựng lần đầu thì gắn smart-grid vào
          window.tgsPosSmartGridInit(document);
        }
        window.dispatchEvent(new Event("resize"));
      });
    });
  },

  closeGlobalCustomerModal() {
    this.showGlobalCustomerModal = false;
    this.globalCustomerSelectedPhone = "";
    this.globalCustomerShopOrders = [];
    this.globalCustomerOrderDetail = null;
    this.globalCustomerActiveBlogId = null;
    this.isLoadingGlobalCustomerOrders = false;
    this.isLoadingGlobalCustomerDetail = false;
  },

  /** Khách đang xem trong modal */
  activeGlobalCustomer() {
    const customers = this.globalCustomerHintCustomers();
    return (
      customers.find(
        (customer) => customer.phone === this.globalCustomerSelectedPhone,
      ) ||
      customers[0] ||
      null
    );
  },

  activeGlobalCustomerShops() {
    return this.activeGlobalCustomer()?.shops || [];
  },

  /**
   * Vài số cuối có thể trúng nhiều khách — chọn xem khách nào.
   *
   * Chọn xong nhảy luôn vào shop mua gần nhất, để bấm một lần là thấy dữ liệu
   * chứ không phải bấm hai lần mới ra khỏi màn trống.
   */
  selectGlobalCustomerPerson(phone) {
    const target = String(phone || "");
    if (!target) return;

    this.globalCustomerSelectedPhone = target;
    this.globalCustomerShopOrders = [];
    this.globalCustomerOrderDetail = null;
    this.globalCustomerActiveBlogId = null;

    const shops = this.activeGlobalCustomerShops();
    if (shops.length === 0) return;

    /*
     * Mua ở nhiều shop thì mở thẳng bảng GỘP: câu hỏi đầu tiên luôn là "lần
     * gần nhất khách mua gì", chứ không phải "ở shop A khách mua gì". Chỉ mua
     * một shop thì gộp hay không cũng vậy — vào thẳng shop đó cho đỡ một bước.
     */
    this.selectGlobalCustomerShop(shops.length > 1 ? 0 : shops[0].blog_id);
  },

  /**
   * Bấm một shop bên trái → nạp đơn của khách tại shop đó.
   *
   * `blogId = 0` là **TẤT CẢ SHOP** — gộp mọi đơn vào một bảng sắp theo ngày.
   * Khách mua ở mười mấy shop thì bấm từng shop rồi tự ghép dòng thời gian
   * trong đầu là bắt người làm việc của máy.
   */
  selectGlobalCustomerShop(blogId) {
    const targetBlogId = parseInt(blogId, 10);
    if (!Number.isFinite(targetBlogId) || targetBlogId < 0) return;

    const phone = this.activeGlobalCustomer()?.phone || "";
    if (!phone) return;

    this.globalCustomerActiveBlogId = targetBlogId;
    this.globalCustomerOrderDetail = null;
    this.globalCustomerShopOrders = [];
    this.isLoadingGlobalCustomerOrders = true;

    const formData = new FormData();
    formData.append("action", "tgs_pos_global_customer_shop_orders");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");
    formData.append("phone", phone);
    formData.append("blog_id", targetBlogId);
    // Gộp mọi shop thì một khách có thể ra hàng trăm đơn
    formData.append("limit", targetBlogId === 0 ? 300 : 50);

    fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      body: formData,
    })
      .then((res) => res.json())
      .then((data) => {
        this.isLoadingGlobalCustomerOrders = false;

        // Nhân viên bấm shop/khách khác trong lúc chờ → bỏ kết quả đã cũ
        if (
          this.globalCustomerActiveBlogId !== targetBlogId ||
          this.activeGlobalCustomer()?.phone !== phone
        ) {
          return;
        }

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

  /** Shop đang xem — null khi đang ở bảng gộp "Tất cả shop" (blog_id = 0). */
  activeGlobalCustomerShop() {
    if (!this.globalCustomerActiveBlogId) return null;

    return (
      this.activeGlobalCustomerShops().find(
        (shop) => shop.blog_id === this.globalCustomerActiveBlogId,
      ) || null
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

        this.globalCustomerOrderDetail = this.buildSnapshotOrderDetail(order, blogId, ledgerId);
      })
      .catch(() => {
        this.isLoadingGlobalCustomerDetail = false;
        this.globalCustomerOrderDetail = this.buildSnapshotOrderDetail(order, blogId, ledgerId);
      });
  },

  /*
   * Đọc hụt đơn gốc thì rơi về bản chụp, KHÔNG để màn trống. Bản chụp có mã
   * hàng và số lượng — đủ để nhân viên nói chuyện với khách.
   */
  buildSnapshotOrderDetail(order, blogId, ledgerId) {
    return {
      blog_id: blogId,
      local_ledger_id: ledgerId,
      shop_name: order?.shop_name || "",
      code: order?.code || "",
      total: order?.total || 0,
      created_at: order?.purchased_at || "",
      items: Array.isArray(order?.items) ? order.items : [],
      loading: false,
      is_snapshot: true,
    };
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
   * cũng không tạo hai hồ sơ — kể cả khi khách vốn đã có ở shop này.
   *
   * Địa chỉ/email/MST lấy theo lần mua GẦN NHẤT của khách — thông tin khách tự
   * khai, chép về là đúng ý "đồng bộ khách đó vào shop này".
   */
  syncGlobalCustomerAndSell() {
    const profile = this.activeGlobalCustomer();
    const phone = this.normalizeGlobalCustomerPhone(profile?.phone || "");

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

    const match = raw.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/);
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
