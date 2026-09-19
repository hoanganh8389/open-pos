/**
 * LUỒNG MÀN CHẠM BẢN 2 — bộ điều hướng màn.
 * =============================================================================
 *
 * File này CHỈ làm ba việc:
 *
 *   1. Nhớ đang ở màn nào và về lại được màn trước (mobileScreen / mobileStack)
 *   2. Dựng vài con số cho màn hiển thị (nhãn khách, nhãn khuyến mãi, thống kê)
 *   3. Nối nút của màn mới vào ĐÚNG hàm mà màn PC đang dùng
 *
 * Nó KHÔNG có: công thức tính tiền, công thức giảm giá, cách lắp `products[]`,
 * lời gọi `tgs_pos_save_order`. Toàn bộ những thứ đó ở lại pos-order.js /
 * pos-cart.js / pos-promotion.js và được gọi lại nguyên vẹn từ đây.
 *
 * Vì sao chặt như vậy: đơn tạo từ điện thoại phải trùng TỪNG CỘT với đơn tạo
 * từ máy bàn. Chỉ cần một phép tính được chép sang đây là hai luồng bắt đầu
 * trôi khỏi nhau, và không ai phát hiện cho tới lúc đối chiếu sổ.
 *
 * Xem PLAN_MOBILE_POS_FLOW.md.
 */

/*
 * Bộ hẹn giờ dùng riêng trong file này.
 *
 * Để NGOÀI object mixin có chủ ý: mọi thuộc tính gán vào `this` đều thành dữ
 * liệu phản ứng của Alpine, mà một id hẹn giờ đổi liên tục là một lượt dựng
 * lại DOM không để làm gì.
 */
let tgsMobileLeaveTimer = null;

window.posMobileFlowMethods = {
  /* ══════════════════════════════════════════════════════════════════════
     TRẠNG THÁI
     ══════════════════════════════════════════════════════════════════════ */

  /** Màn đang mở. Danh sách màn xem trong vo-man.php. */
  mobileScreen: "tong_quan",

  /** Ngăn xếp màn đã đi qua, để nút ← quay lại đúng chỗ vừa rời. */
  mobileStack: [],

  /**
   * Đã cuộn đủ xa để hiện nút "lên đầu" chưa.
   *
   * Chỉ dùng ở màn tổng quan: khối hàng đã bán không cắt bớt nữa nên có ngày
   * dài vài chục dòng, cuộn ngược lên đầu bằng tay là mỏi tay thật.
   */
  mobileScrolledDown: false,

  /**
   * Kéo thân màn về đầu.
   *
   * Tìm khối cuộn ngay lúc bấm chứ không nhớ sẵn: router dựng lại thân màn mỗi
   * lần đổi màn (x-if), nên một tham chiếu giữ từ trước sẽ trỏ vào thẻ đã bị gỡ.
   */
  /**
   * Bật/tắt chế độ giỏ trải rộng.
   *
   * Tự tắt khi giỏ trống: không còn gì để xem mà vẫn che mất lưới hàng thì
   * người bán không có đường thêm món tiếp.
   */
  mobileToggleCartWide() {
    this.mobileCartWide = !this.mobileCartWide && this.mobileHasCart();

    this.mobileCartWideSeen = true;
    try {
      localStorage.setItem("tgs_pos_da_xem_toan_gio", "1");
    } catch (e) {
      /* Trình duyệt khoá localStorage: nhắc lại ở phiên sau, không sao. */
    }
  },

  /**
   * Có nháy nút "Kiểm tra giỏ" lúc này không.
   *
   * Ba điều kiện, thiếu một là thôi:
   *
   *   • Đang KHÔNG ở chế độ xem — đang xem rồi thì nhắc cái gì nữa.
   *   • Giỏ đã dài (từ 5 dòng). Ít món thì nhìn hết trong một tầm mắt, không
   *     cần mở rộng, mà nháy lúc đó chỉ tổ làm người ta ngó xuống vô ích.
   *   • Chưa ai bấm bao giờ trên máy này.
   */
  mobileCartWideHint() {
    if (this.mobileCartWide || this.mobileCartWideSeen) return false;

    var rows = this.getCompactCartRows ? this.getCompactCartRows() : [];

    return (rows && rows.length ? rows.length : 0) >= 5;
  },

  /**
   * Thêm hàng vào giỏ xong thì KÉO GIỎ XUỐNG DÒNG VỪA THÊM.
   *
   * Giỏ dài thì dòng mới rơi khuất dưới đáy vùng cuộn: thu ngân bấm một món,
   * nhìn giỏ không thấy gì đổi, tưởng chưa vào nên bấm thêm lần nữa — ra đơn
   * thừa món. Kéo xuống là câu trả lời "đã vào rồi", nhìn thấy được.
   *
   * Đè addToCartWithLot() vì MỌI đường thêm hàng đều đi qua đúng hàm đó: bấm ô
   * hàng, chọn từ kết quả tìm, máy quét, chọn lô, quà khuyến mãi. Móc vào từng
   * đường một thì sớm muộn quên một đường.
   */
  addToCartWithLot(product, lotBarcode, lotDetail = null) {
    var goc = window.posCartMethods && window.posCartMethods.addToCartWithLot;
    var added = false;
    if (typeof goc === "function") {
      added = goc.call(this, product, lotBarcode, lotDetail);
    }

    if (added !== false) {
      this.mobileScrollCartToEnd();
    }
    return added;
  },

  /** Kéo vùng cuộn của giỏ tới dòng cuối và nháy nhẹ dòng đó một cái. */
  mobileScrollCartToEnd() {
    this.$nextTick(() => {
      var rows = document.querySelectorAll(".pos-mobile-v2 .m-list .m-line");
      var last = rows[rows.length - 1];
      if (!last) return;

      /*
       * block:"nearest" — chỉ cuộn vừa đủ để dòng lọt vào tầm nhìn. Dùng
       * "end"/"center" thì mỗi lần thêm hàng cả danh sách lại giật một nhịp,
       * kể cả khi dòng mới vốn đã nhìn thấy.
       */
      last.scrollIntoView({ block: "nearest", behavior: "smooth" });

      last.classList.remove("m-line--moi");
      void last.offsetWidth;          // ép trình duyệt chạy lại hiệu ứng
      last.classList.add("m-line--moi");

      clearTimeout(this._mobileMoiTimer);
      this._mobileMoiTimer = setTimeout(function () {
        last.classList.remove("m-line--moi");
      }, 1200);
    });
  },

  mobileScrollTop() {
    const body = document.querySelector(".pos-mobile-v2 .m-body");
    if (!body) return;

    try {
      body.scrollTo({ top: 0, behavior: "smooth" });
    } catch (e) {
      body.scrollTop = 0; // trình duyệt cũ không nhận tham số
    }
    this.mobileScrolledDown = false;
  },

  /** Khối chi tiết phiếu ở màn bán hàng đang mở hay đóng. */
  mobileTicketOpen: false,

  /**
   * Ô ghi chú hoá đơn ở màn giỏ đang mở hay đóng.
   *
   * CHỈ là trạng thái hiển thị — nội dung ghi chú vẫn nằm ở `orderNote` của
   * component chung, đúng chỗ mà máy bàn ghi vào. Đóng ô này lại không làm mất
   * chữ đã gõ, và đơn nào đã có ghi chú thì ô tự mở.
   */
  /*
   * MỞ SẴN. Ghi chú hoá đơn ở shop này là việc thường ngày ("giao chiều",
   * "khách hẹn quay lại"), mà đóng sẵn thì phải nhớ là có ô đó rồi mới bấm ra —
   * thứ chỉ người quen máy mới nhớ. Mở sẵn thì nó tự nhắc.
   */
  mobileNoteOpen: true,

  /** Số liệu màn tổng quan. */
  mobileStats: null,
  mobileStatsLoading: false,
  mobileStatsError: "",

  /** Chỉ lưu trạng thái HIỂN THỊ. Dữ liệu bán hàng đã có tgs_pos_cart_state. */
  _MOBILE_UI_KEY: "tgs_pos_mobile_ui",

  /* ══════════════════════════════════════════════════════════════════════
     ĐIỀU HƯỚNG
     ══════════════════════════════════════════════════════════════════════ */

  /**
   * Mở một màn.
   *
   * @param {string}  screen
   * @param {boolean} push  Có ghi màn hiện tại vào ngăn xếp không. Đặt false
   *                        khi THAY màn (vd: giỏ trống → giỏ có hàng), để nút
   *                        ← không dẫn ngược về một màn đã hết nghĩa.
   */
  mobileGo(screen, push = true) {
    const next = String(screen || "").trim();
    if (!next || next === this.mobileScreen) return;

    if (push && this.mobileScreen) {
      this.mobileStack.push(this.mobileScreen);
      // Giữ ngăn xếp ngắn: đi vòng vo cả buổi mà vẫn nhớ hết thì nút ← thành
      // một đường hầm không lối ra.
      if (this.mobileStack.length > 12) this.mobileStack.shift();
    }

    this.mobileScreen = next;
    this.mobileSaveUi();

    // Mỗi màn cuộn từ đầu. Giữ chỗ cuộn cũ thì mở màn mới ra thấy khúc giữa.
    this.$nextTick(() => {
      const body = document.querySelector(".pos-mobile-v2 .m-body");
      if (body) body.scrollTop = 0;
    });
  },

  /** Nút ← . Hết ngăn xếp thì về màn bán hàng, không bao giờ về màn trắng. */
  mobileBack() {
    const prev = this.mobileStack.pop();
    this.mobileScreen = prev || "ban_hang";
    this.mobileSaveUi();
  },

  /**
   * Về màn bán hàng và xoá sạch ngăn xếp.
   *
   * Dùng sau khi ra đơn xong: lúc đó mọi màn trong ngăn xếp (giỏ của đơn cũ,
   * khuyến mãi của đơn cũ) đều đã hết nghĩa, bấm ← vào là thấy số của đơn vừa
   * bán — đúng kiểu lỗi khiến nhân viên tưởng đơn bị nhân đôi.
   */
  mobileGoSell() {
    this.mobileStack = [];
    this.mobileScreen = "ban_hang";
    /*
     * Đóng tờ hoá đơn xem trước. Không đóng thì đơn sau mở cổng thuế ra là
     * thấy ngay tấm phủ của đơn trước đè lên.
     */
    this.mobileTaxSheetOpen = false;

    /*
     * THU GỌN LẠI CHẾ ĐỘ "KIỂM TRA GIỎ".
     *
     * Chế độ đó sinh ra để đọc lại MỘT đơn cụ thể. Đơn xong rồi thì nó hết
     * việc — mà để nguyên là người bán bị kẹt: chế độ này ẩn thanh menu, còn
     * nút "Thu gọn" thì chỉ hiện khi giỏ có hàng. Ra đơn xong giỏ rỗng, hai thứ
     * cộng lại thành một màn trắng không có lối ra nào.
     *
     * Nút "Thu gọn" cũng đã được sửa để luôn hiện khi đang trải rộng (xem
     * man-ban-hang-pc.php) — hai lớp cho một cái bẫy đã sập một lần.
     */
    this.mobileCartWide = false;

    this.mobileSaveUi();
  },

  /* ══════════════════════════════════════════════════════════════════════
     NHIỀU GIỎ CÙNG LÚC
     ══════════════════════════════════════════════════════════════════════ */

  /**
   * Nhãn một giỏ trên dải chọn giỏ.
   *
   * Ưu tiên TÊN KHÁCH, không phải "Hóa đơn 1 / 2" như máy bàn. Ở máy bàn nhìn
   * thấy cả hai bảng hàng cùng lúc nên số thứ tự là đủ; trên điện thoại mỗi lúc
   * chỉ thấy một giỏ, mà nhầm giỏ ở bước thu tiền là thu nhầm tiền của khách.
   * Tên khách là thứ người bán nhớ được, số thứ tự thì không.
   */
  mobileTabLabel(tab, index) {
    var name = String(tab?.customer?.name || "").trim();
    if (name !== "") return name;

    var count = Array.isArray(tab?.cart) ? tab.cart.length : 0;
    return "Giỏ " + (index + 1) + (count > 0 ? " · " + count : "");
  },

  /**
   * Mở một giỏ mới cho khách khác, rồi về đúng màn bán hàng.
   *
   * Về màn bán hàng chứ không ở lại chỗ cũ: giỏ mới thì trống, đứng ở màn giỏ
   * hàng nhìn vào một danh sách rỗng là mất phương hướng.
   */
  mobileAddTab() {
    if (typeof this.addNewTab === "function") this.addNewTab();
    this.mobileGo("ban_hang", false);
  },

  /** Chuyển sang giỏ khác — luôn về màn bán hàng của giỏ đó. */
  mobileSwitchTab(id) {
    if (typeof this.switchTab === "function") this.switchTab(id);
    this.mobileGo("ban_hang", false);
  },

  /** Màn bán hàng: giỏ trống thì bày trạng thái rỗng, có hàng thì bày giỏ. */
  mobileHasCart() {
    if (typeof this.getCompactCartRows !== "function") return false;
    return this.getCompactCartRows().length > 0;
  },

  /* ── Nhớ màn qua lần tải lại ─────────────────────────────────────────── */

  mobileSaveUi() {
    try {
      localStorage.setItem(
        this._MOBILE_UI_KEY,
        JSON.stringify({
          screen: this.mobileScreen,
          stack: this.mobileStack,
          savedAt: Date.now(),
        }),
      );
    } catch (e) {
      /* localStorage đầy hoặc bị chặn — mất chỗ đang đứng thôi, không sao */
    }
  },

  /**
   * Khôi phục màn đang đứng sau khi tải lại trang.
   *
   * Chỉ khôi phục trong vòng 8 giờ — bằng đúng hạn của giỏ hàng
   * (pos-persistence.js). Hai con số này phải bằng nhau: khôi phục màn "Thanh
   * toán" trong khi giỏ đã hết hạn và bị xoá là bày ra một màn thu tiền 0đ.
   *
   * KHÔNG khôi phục màn thanh toán / cổng thuế: đó là các màn đang giữa chừng
   * một việc đã hỏng dở, mở lại chỉ gây hiểu nhầm là đơn đã xong.
   */
  mobileRestoreUi() {
    try {
      const raw = localStorage.getItem(this._MOBILE_UI_KEY);
      if (!raw) return;

      const state = JSON.parse(raw);
      if (!state || !state.screen) return;
      if (Date.now() - Number(state.savedAt || 0) > 8 * 60 * 60 * 1000) return;

      const skip = ["thanh_toan", "kiem_thue"];
      if (skip.includes(state.screen)) return;

      this.mobileScreen = state.screen;
      this.mobileStack = Array.isArray(state.stack) ? state.stack : [];
    } catch (e) {
      /* dữ liệu hỏng — bắt đầu lại từ màn tổng quan */
    }
  },

  /* ══════════════════════════════════════════════════════════════════════
     MÀN CHỌN SẢN PHẨM
     ══════════════════════════════════════════════════════════════════════ */

  /** Về màn bán hàng và focus ô tìm kiếm được nhúng trực tiếp tại đó. */
  mobileOpenPicker() {
    // Mobile tìm ngay trên màn bán hàng; không còn màn chọn sản phẩm trung gian.
    this.mobileGo("ban_hang", false);
    this.$nextTick(() => {
      const input = document.getElementById("barcode-search-input");
      if (input) {
        input.focus();
        input.select();
      }
    });
  },

  /** Chạm một kết quả tìm kiếm ngoài màn bán hàng: thêm thẳng và trở lại giỏ. */
  async mobilePickInlineSearchProduct(product) {
    if (!product || typeof this.selectProductFromSearch !== "function") return;

    const added = await this.selectProductFromSearch(product, { source: "search" });
    if (added !== false && typeof this.finishAutoAddedSearch === "function") {
      this.finishAutoAddedSearch();
    }
  },

  /** Thoát màn chọn hàng, dọn sạch kết quả và ô tìm như nút "Thoát" của PC. */
  mobileClosePicker() {
    this.keyword = "";
    this.searchResults = [];
    this.showCompactSearchModal = false;
    if (typeof this.clearCompactSearchSelection === "function") {
      this.clearCompactSearchSelection();
    }
    this.mobileBack();
  },

  /**
   * Nút "Chọn" — thêm hàng đang tích vào giỏ, ở lại màn chọn để chọn tiếp.
   * Nút "Chọn & thoát" — thêm rồi về giỏ.
   *
   * Cả hai đi qua đúng addSelectedCompactSearchProducts() của màn PC, nên vẫn
   * qua đủ chọn lô / chọn HSD / kẹp tồn như thường.
   */
  async mobilePickConfirm(exit = false) {
    if (typeof this.addSelectedCompactSearchProducts !== "function") return;

    await this.addSelectedCompactSearchProducts({ keepSearchOpen: !exit });

    if (exit) {
      this.keyword = "";
      this.searchResults = [];
      this.mobileGo("gio_hang", false);
    }
  },

  /**
   * Chạm vào một dòng ở màn chọn hàng.
   *
   * Gói thành một hàm thay vì viết thẳng biểu thức vào x-on: Alpine 2 biên
   * dịch mỗi biểu thức thành một hàm bằng `new Function` với `with(...)`, nên
   * biểu thức càng nhiều câu lệnh thì càng nhiều đường hỏng mà không có dấu
   * vết. Một lời gọi hàm thì hoặc chạy, hoặc báo lỗi rõ ràng.
   */
  mobileToggleRow(index, product, event) {
    /*
     * Nhịp thứ hai của một cú chạm đúp: bỏ qua.
     * Không bỏ thì chạm đúp = bật rồi tắt ngay, nhìn như không ăn.
     */
    if (event && Number(event.detail) > 1) return;

    if (typeof this.toggleCompactSearchRowSelection === "function") {
      this.toggleCompactSearchRowSelection(index, product);
    }
  },

  /**
   * ─── CỐ Ý ĐÈ HÀM CỦA pos-barcode.js ──────────────────────────────────────
   *
   * Bản gốc, sau mỗi lần chạm vào một dòng, kéo con trỏ về ô tìm kiếm. Ở máy
   * bàn điều đó đúng: gõ Enter là chốt, gõ tiếp mã khác không phải click lại.
   *
   * Trên điện thoại nó phá thao tác: mỗi lần chạm một dòng là BÀN PHÍM ẢO bật
   * lên, khung nhìn co lại, danh sách trượt — dòng đang nằm dưới ngón tay
   * không còn là dòng vừa nhìn thấy. Chạm tiếp là tích nhầm dòng khác, còn
   * dòng vừa tích thì đã trôi khỏi màn. Người bán thấy đúng như "không chọn
   * được".
   *
   * File này chỉ được nạp khi luồng màn chạm bản 2 đang bật, nên đè ở đây
   * KHÔNG đụng gì tới màn máy bàn.
   */
  _refocusSearchAfterRowClick() {
    /* không làm gì — xem chú thích trên */
  },

  /**
   * Nhãn đơn vị tính của một dòng ở màn chọn hàng.
   *
   * Gói vào hàm và bọc try/catch vì Alpine 2 xử lý lỗi rất phũ: một biểu thức
   * ném lỗi là DỪNG CẢ LƯỢT cập nhật DOM, mọi thẻ chưa kịp duyệt đứng nguyên
   * số cũ. Triệu chứng nhìn thấy là "màn bị đơ, bấm gì cũng không đổi" — không
   * ai đoán ra thủ phạm là một dòng đơn vị tính.
   *
   * Đây là biểu thức duy nhất trong luồng này phải với vào dữ liệu do server
   * trả về theo lô (saleUnitConfigs), nên nó được canh riêng.
   */
  mobileUnitLabel(product) {
    if (!product) return "";
    if (product.large_unit) return String(product.large_unit);

    try {
      const cfg = this.getPreferredSaleUnitConfig(
        product.saleUnitConfigs || [],
        product.unit || "Đơn vị",
      );
      return String(cfg?.unit || product.unit || "");
    } catch (e) {
      return String(product.unit || "");
    }
  },

  /* ══════════════════════════════════════════════════════════════════════
     MÀN HAI CỘT CHO MÁY BÀN
     ══════════════════════════════════════════════════════════════════════ */

  /** Ô tìm đã đủ chữ để coi là "đang tìm" chưa. */
  mobilePcSearching() {
    return String(this.keyword || "").trim().length >= 2;
  },

  /**
   * Danh sách hàng cho lưới bên phải.
   *
   * Gõ rồi thì đúng `searchResults` như màn chọn hàng, cùng một bộ tìm.
   *
   * Ô tìm TRỐNG thì bày HÀNG BÁN CHẠY, không bày hàng của danh mục đang mở
   * nữa. Lý do đổi: `categoryProducts` là một lát cắt tuỳ tiện — nó là danh
   * mục mà ai đó bấm vào lần gần nhất, xếp theo tồn kho. Người bán không đọc
   * nó, và ở quầy vắng thì nửa màn bên phải chỉ là một tấm ảnh nền.
   *
   * Cùng chỗ đó, danh sách bán chạy trả lời được một câu người ta thật sự hỏi:
   * "hôm nay đang chạy hàng gì". Vẫn bấm được để thêm vào giỏ y như cũ — nên nó
   * vừa là báo cáo nhanh vừa là lối lấy hàng tắt cho mấy mã bán nhiều nhất.
   *
   * KHÔNG ghi đè `categoryProducts`: mảng đó còn được luồng khuyến mãi và quà
   * tặng tra ngược để tìm mặt hàng (pos-promotion.js, gift-product-functions.js).
   * Đổi ruột nó là làm hỏng mấy chỗ chẳng liên quan gì tới cái lưới này.
   */
  mobilePcProducts() {
    var list = this.mobilePcSearching()
      ? this.searchResults
      : this.mobileTopList();
    return Array.isArray(list) ? list : [];
  },

  /* ══════════════════════════════════════════════════════════════════════
     HÀNG BÁN CHẠY — bày ở lưới bên phải khi ô tìm còn trống
     ══════════════════════════════════════════════════════════════════════ */

  /**
   * Ba mốc thời gian, cùng bộ mã với PHP.
   *
   * Mã phải khớp get_best_selling_period_days() trong
   * functions/ajax/class-tgs-pos-ajax-product.php — server không báo lỗi khi
   * gặp mã lạ, nó lặng lẽ rơi về 30 ngày.
   */
  mobileTopPeriods: [
    { key: "today", label: "Hôm nay" },
    { key: "3days", label: "3 ngày" },
    { key: "7days", label: "7 ngày" },
    { key: "30days", label: "30 ngày" },
  ],

  /**
   * Nhóm thứ hai: HÀNG CÒN TỒN MÀ NẰM IM.
   *
   * Cùng một dải lọc, cùng một lưới, nhưng đọc ngược lại: bán chạy là "đang
   * chạy cái gì", tồn lâu là "đang chôn vốn ở đâu". Để chung một chỗ vì cả hai
   * đều là câu người bán hỏi lúc quầy vắng, và chỗ này là chỗ duy nhất trên màn
   * bán hàng đang rảnh để trả lời.
   *
   * Mã 'idle*' phải khớp get_idle_period_days() bên PHP.
   */
  mobileTopIdlePeriods: [
    { key: "idle3", label: "3 ngày" },
    { key: "idle7", label: "1 tuần" },
  ],

  mobileTopPeriod: "today",
  mobileTopLoading: false,
  mobileTopError: "",

  /*
   * Có lượt nạp nào bị chặn vì lượt trước chưa xong không.
   *
   * Người bán bấm nhanh "Hôm nay" → "7 ngày" → "30 ngày" thì hai lượt sau rơi
   * vào lúc lượt đầu còn chạy. Chặn suông là mốc đang sáng KHÔNG BAO GIỜ được
   * nạp — màn đứng im ở "chưa có đơn nào", mà bấm lại cũng vô ích vì lúc đó
   * cache của mốc đầu đã có nên hàm thoát sớm.
   */
  _mobileTopPending: false,

  /*
   * Nhớ theo từng mốc, không nhớ một danh sách duy nhất.
   *
   * Người bán bấm qua lại giữa ba mốc để so ("hôm nay khác cả tuần chỗ nào") —
   * lần bấm thứ hai mà phải chờ mạng lại thì không ai bấm lần thứ ba.
   *
   * Khai sẵn đủ ba khoá: Alpine 2 chỉ theo dõi những khoá CÓ TỪ ĐẦU, khoá thêm
   * sau có thể không kích hoạt vẽ lại — lỗi kiểu "tải xong rồi mà màn vẫn
   * trống, F5 thì hiện".
   */
  mobileTopCache: {
    today: null,
    "3days": null,
    "7days": null,
    "30days": null,
    idle3: null,
    idle7: null,
  },

  mobileTopList() {
    var list = this.mobileTopCache[this.mobileTopPeriod];
    return Array.isArray(list) ? list : [];
  },

  /** Mốc đang chọn thuộc nhóm "tồn lâu" hay nhóm "bán chạy". */
  mobileTopIsIdle(period) {
    return String(period || this.mobileTopPeriod).indexOf("idle") === 0;
  },

  mobileTopPeriodLabel() {
    var all = this.mobileTopPeriods.concat(this.mobileTopIdlePeriods);
    var found = all.find((p) => p.key === this.mobileTopPeriod);
    return found ? found.label : "";
  },

  /**
   * Dòng nhắc mờ ở cuối dải lọc.
   *
   * Hai nhóm cần hai câu khác nhau: nhóm bán chạy phải nói ra rằng mấy ô kia
   * BẤM ĐƯỢC (nhìn nó giống bảng báo cáo, mà bảng báo cáo thì người ta chỉ
   * đọc); nhóm tồn lâu thì phải nói rõ đang lọc theo điều kiện gì, không thì
   * một lưới hàng bày ra mà không có ngữ cảnh sẽ bị đọc nhầm thành hàng gợi ý.
   */
  mobileTopNote() {
    if (this.mobileTopLoading || this.mobileTopError) return "";

    var count = this.mobileTopList().length;
    if (count === 0) return "";

    if (this.mobileTopIsIdle()) {
      return (
        count +
        " mặt hàng còn tồn · chưa bán quá " +
        this.mobileTopPeriodLabel().toLowerCase()
      );
    }

    return count + " mặt hàng · bấm để thêm vào giỏ";
  },

  /**
   * Dòng số in trên mỗi ô hàng — thứ biến cái lưới này thành báo cáo.
   *
   * Rỗng thì template ẩn luôn dòng đó: kết quả tìm không mang qty_sold, in ra
   * sẽ thành "Đã bán 0" cho mọi mặt hàng.
   */
  mobileTopCellNote(product) {
    if (!product) return "";

    if (this.mobileTopIsIdle()) {
      var idle = product.idle_days;

      /*
       * Hết kỳ tra ngược thì nói bằng THÁNG, không nói "180+ ngày".
       *
       * Con số 180 là cái trần kỹ thuật của truy vấn (xem IDLE_LOOKBACK_DAYS),
       * không phải một phép đo. In nguyên nó ra thì người đọc tưởng máy đã đếm
       * đủ 180 ngày và chốt được con số đó — trong khi sự thật chỉ là "không
       * thấy lần bán nào trong khoảng máy tra". Nói "quá 6 tháng" vừa đúng vừa
       * không doạ người đọc bằng một con số to.
       *
       * Đổi trần bên PHP thì câu này tự đổi theo, không phải sửa hai nơi.
       */
      if (idle === null || idle === undefined) {
        var months = Math.round((product.idle_lookback_days || 180) / 30);
        return "Chưa bán quá " + months + " tháng";
      }

      return idle + " ngày chưa bán";
    }

    var sold = Number(product.qty_sold || 0);
    return sold > 0 ? "Đã bán " + this.formatNumber(sold) : "";
  },

  /** Đổi mốc: bỏ ô đang trỏ vì danh sách sắp đổi, rồi nạp mốc mới. */
  mobileTopSetPeriod(period) {
    if (this.mobileTopPeriod === period) return;

    this.mobileTopPeriod = period;
    this.mobilePcCursor = -1;
    this.mobilePcCursorMoved = false;
    this.mobileTopEnsure();
  },

  /**
   * Bỏ số đã nhớ để lần bày sau lấy lại từ server.
   *
   * Gọi sau mỗi lần ra đơn: món vừa bán phải có mặt trong "hôm nay", không thì
   * người bán nhìn vào và tưởng đơn chưa vào sổ.
   *
   * Chỉ bỏ mốc "hôm nay" — thêm một đơn vào con số của 7 hay 30 ngày thì không
   * đổi thứ hạng, mà nạp lại là một truy vấn quét cả tháng.
   */
  mobileTopInvalidate() {
    /*
     * Bỏ cả "hôm nay" lẫn hai mốc tồn lâu.
     *
     * Món vừa bán phải xuất hiện ở danh sách bán chạy, và phải BIẾN MẤT khỏi
     * danh sách tồn lâu — nó vừa bán xong thì không còn nằm im nữa. Chỉ đánh
     * dấu hết hạn chứ không nạp lại ngay: hai mốc kia đang khuất, nạp là một
     * truy vấn nặng không ai nhìn. Bấm sang là nó tự lấy số mới.
     */
    this.mobileTopCache = Object.assign({}, this.mobileTopCache, {
      today: null,
      idle3: null,
      idle7: null,
    });

    /*
     * Chỉ nạp lại khi ĐANG NHÌN vào nó: mốc "hôm nay", không đang tìm, và đúng
     * máy bàn. Khổ chạm không có lưới này trên màn bán hàng, nạp ở đó là một
     * lượt gọi mạng không ai thấy — mà nó rơi đúng vào lúc vừa ra đơn xong,
     * lúc máy đang bận nhất.
     */
    if (
      this.mobileTopPeriod === "today" &&
      !this.mobilePcSearching() &&
      document.querySelector(".pos-mobile-v2--pc")
    ) {
      this.mobileTopEnsure({ force: true });
    }
  },

  /**
   * Nạp danh sách của mốc đang chọn, nếu chưa có.
   *
   * Dùng LẠI endpoint tgs_pos_get_products_by_category với
   * product_filter=best_selling — đúng cái mà bảng danh mục của máy bàn đang
   * dùng. Không dựng endpoint thứ hai: hai endpoint đếm hàng bán là hai con số,
   * và đến lúc lệch thì không ai biết tin cái nào.
   *
   * Lỗi thì KHÔNG cất mảng rỗng vào bộ nhớ — cất rỗng là coi như "đã tải xong,
   * không có gì", và nút thử lại sẽ không làm gì cả.
   */
  async mobileTopEnsure(options) {
    var force = !!(options && options.force);
    var period = this.mobileTopPeriod;

    if (!force && Array.isArray(this.mobileTopCache[period])) return;
    if (this.mobileTopLoading) {
      this._mobileTopPending = true;
      return;
    }

    this.mobileTopLoading = true;
    this.mobileTopError = "";

    try {
      const formData = new FormData();
      formData.append("action", "tgs_pos_get_products_by_category");
      formData.append("nonce", window.posTailwindConfig?.nonce || "");
      formData.append(
        "product_filter",
        this.mobileTopIsIdle(period) ? "idle_stock" : "best_selling",
      );
      formData.append("period", period);
      formData.append("cat_id", 0);
      /*
       * force = bỏ qua luôn cache 60s/5 phút bên server.
       *
       * Chỉ có hai đường đặt cờ này: nút "lấy lại số" và lúc vừa ra đơn xong.
       * Không có nó thì món vừa bán có thể vắng mặt tới một phút trong danh
       * sách "hôm nay" — người bán nhìn vào và tưởng đơn chưa vào sổ.
       */
      if (force) formData.append("refresh", "1");
      formData.append("page", 1);
      /*
       * 60 mặt: đủ kín màn 1920 (lưới ra 5-6 cột, cuộn vài hàng) mà không kéo
       * về cả nghìn dòng chỉ để bày mấy chục ô đầu.
       */
      formData.append("per_page", 60);

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        { method: "POST", body: formData },
      );
      const json = await response.json();

      if (!json?.success) {
        throw new Error(
          json?.data?.message || "Không tải được danh sách bán chạy.",
        );
      }

      var rows = Array.isArray(json?.data?.products) ? json.data.products : [];

      /*
       * Nắn về ĐÚNG hình dạng mà loadCategoryProducts() nắn (pos-category.js).
       *
       * Mấy ô hàng này bấm vào là chạy thẳng selectProductFromSearch() — cùng
       * đường với kết quả tìm. Thiếu `id` hay `barcodeMain` là thêm vào giỏ
       * hỏng, mà hỏng ở tận trong luồng chọn lô nên rất khó lần ngược về đây.
       */
      var mapped = rows.map((p) => ({
        ...p,
        id: p.tgs_product_id || p.id,
        stock_qty: p.stock_qty || 0,
        barcodeMain: p.barcode_main || p.barcodeMain || "",
        tax: p.tax || 0,
        priceBeforeTax: p.price_before_tax || p.price || 0,
        image: p.image || window.posTailwindConfig?.placeholderImage || "",
      }));

      var next = Object.assign({}, this.mobileTopCache);
      next[period] = mapped;
      this.mobileTopCache = next;
    } catch (error) {
      this.mobileTopError =
        error?.message || "Không tải được danh sách bán chạy.";
    } finally {
      this.mobileTopLoading = false;

      // Mốc bị bấm trong lúc đang tải: chạy nốt ngay bây giờ.
      if (this._mobileTopPending) {
        this._mobileTopPending = false;
        this.mobileTopEnsure();
      }
    }
  },

  /**
   * Ô hàng đang được bàn phím trỏ tới. -1 = chưa trỏ ô nào.
   *
   * Máy bàn có bàn phím thật, và thói quen của người bán quầy là gõ vài chữ rồi
   * dùng mũi tên chọn — không rời tay sang chuột. Lưới là hai chiều nên phải
   * nhận cả bốn phím, không chỉ lên/xuống.
   */
  /**
   * Cột giỏ có đang trải hết bề ngang không (màn máy bàn).
   *
   * Giỏ dài chục món thì vùng cuộn của cột trái chỉ còn nhìn được vài dòng —
   * nó bị kẹp giữa phần đầu ghim và dải tiền ghim. Lúc cần đọc lại cả đơn cho
   * khách nghe thì cuộn từng nấc là chậm và dễ sót.
   *
   * Bật cờ này thì lưới hàng nhường chỗ, giỏ chiếm trọn bề ngang và các dòng
   * xếp thành nhiều cột. Cùng một danh sách, cùng các nút sửa — chỉ là bày
   * rộng ra.
   */
  mobileCartWide: false,

  /**
   * Đã từng bấm "Kiểm tra giỏ" trên máy này chưa.
   *
   * Dùng để TẮT nhắc. Nhắc là để báo "có cái nút này", bấm một lần là xong
   * việc của nó — cứ nháy mãi thì thành nhiễu, và người bán bắt đầu bỏ qua mọi
   * thứ nhấp nháy, kể cả cảnh báo thật sau này.
   */
  mobileCartWideSeen: false,

  mobilePcCursor: -1,

  /**
   * Người dùng đã TỰ bấm mũi tên để dời ô chưa.
   *
   * Phân biệt hai thứ trông giống nhau trên màn:
   *
   *   • Ô số 0 được tô sẵn ngay khi ra kết quả — chỉ để NHÌN, cho biết Enter
   *     sẽ lấy mặt hàng nào.
   *   • Ô do người dùng bấm mũi tên chọn — lúc đó Enter phải lấy ĐÚNG ô đó.
   *
   * Vì sao phải tách: khi chưa ai bấm mũi tên, Enter được trả về
   * `handleBarcodeKeydown()` — đường đã có sẵn, biết xử mã lô, mã vạch lạ, và
   * cả nhịp của máy quét. Cướp Enter khỏi đường đó chỉ vì có một ô đang sáng là
   * bỏ hết mấy thứ trên, mà máy quét thì bắn Enter y hệt người gõ.
   */
  mobilePcCursorMoved: false,

  /**
   * Lưới có mấy cột.
   *
   * ĐẾM TỪ DOM, không tính bằng công thức: lưới dùng `auto-fill` nên số cột đổi
   * theo bề ngang cửa sổ, và người dùng kéo giãn lúc nào cũng được. Đếm bằng
   * cách xem những ô nào nằm cùng một hàng (cùng offsetTop).
   */
  mobilePcCols() {
    var cells = document.querySelectorAll(".pos-mobile-v2 .m-grid .m-cell");
    if (!cells.length) return 1;

    var top = cells[0].offsetTop;
    var cols = 0;
    for (var i = 0; i < cells.length; i++) {
      if (cells[i].offsetTop !== top) break;
      cols += 1;
    }
    return Math.max(1, cols);
  },

  /** Kéo ô đang trỏ vào tầm nhìn, không thì mũi tên chạy khỏi màn. */
  mobilePcRevealCursor() {
    this.$nextTick(() => {
      var cell = document.querySelector(".pos-mobile-v2 .m-grid .m-cell.is-cursor");
      if (!cell) return;
      try {
        cell.scrollIntoView({ block: "nearest" });
      } catch (e) {
        /* trình duyệt cũ — bỏ qua, ô vẫn được tô sáng */
      }
    });
  },

  /**
   * Phím trong ô tìm của màn hai cột.
   *
   * Nhận bốn phím mũi tên và Enter; mọi phím khác trả lại cho
   * `handleBarcodeKeydown()` — đó là chỗ xử lý máy quét và Enter-thêm-nhanh, và
   * nó phải giữ nguyên hành vi.
   *
   * Chưa trỏ ô nào mà bấm Enter thì cũng trả về cho hàm kia: gõ đúng mã vạch
   * rồi Enter là thêm luôn, không bắt phải bấm mũi tên trước.
   */
  mobilePcKeydown(event) {
    var list = this.mobilePcProducts();
    var total = list.length;

    if (total > 0) {
      var cols = this.mobilePcCols();
      var cur = this.mobilePcCursor;
      var next = null;

      if (event.key === "ArrowRight") next = cur < 0 ? 0 : Math.min(total - 1, cur + 1);
      else if (event.key === "ArrowLeft") next = cur <= 0 ? 0 : cur - 1;
      else if (event.key === "ArrowDown") next = cur < 0 ? 0 : Math.min(total - 1, cur + cols);
      else if (event.key === "ArrowUp") next = cur < 0 ? 0 : Math.max(0, cur - cols);

      if (next !== null) {
        event.preventDefault();
        this.mobilePcCursor = next;
        this.mobilePcCursorMoved = true;
        this.mobilePcRevealCursor();
        return;
      }

      /*
       * Chỉ giành Enter khi người dùng ĐÃ tự bấm mũi tên. Chưa bấm thì để
       * handleBarcodeKeydown() lo — xem chú thích ở mobilePcCursorMoved.
       */
      if (event.key === "Enter" && this.mobilePcCursorMoved && cur >= 0 && cur < total) {
        event.preventDefault();
        this.mobilePcPick(list[cur]);
        return;
      }
    }

    if (typeof this.handleBarcodeKeydown === "function") {
      this.handleBarcodeKeydown(event);
    }
  },

  /**
   * Bấm một ô hàng trong lưới là thêm luôn vào giỏ.
   *
   * Đi qua `selectProductFromSearch()` — đúng hàm mà màn chọn hàng dùng khi
   * chạm đúp — nên vẫn qua đủ chọn lô, chọn HSD, kẹp tồn theo đơn vị bán.
   *
   * Một cú bấm là thêm, không cần tích rồi bấm "Chọn": ở đây lưới nằm ngay
   * cạnh giỏ, thêm nhầm thì thấy ngay và xoá ngay.
   */
  async mobilePcPick(product) {
    if (typeof this.selectProductFromSearch !== "function") return;

    /*
     * keepSearchOpen: GIỮ NGUYÊN DANH SÁCH ĐANG TÌM sau khi thêm.
     *
     * Không giữ thì thêm xong lưới trống trơn và ô tìm bị xoá — muốn lấy tiếp
     * mặt hàng bên cạnh phải gõ lại từ đầu. Mà người bán quầy hay gõ một từ
     * ("bim") rồi lấy liền mấy loại: Bimbosan 1, Bimbosan 2, Bimbosan 3.
     *
     * Trên điện thoại thì khác — ở đó có nút "Chọn & thoát" để nói rõ ý định,
     * và màn hẹp nên thêm xong về giỏ là đúng. Ở đây lưới nằm ngay cạnh giỏ,
     * thêm xong vẫn nhìn thấy cả hai.
     */
    await this.selectProductFromSearch(product, {
      source: "search",
      keepSearchOpen: true,
    });
  },

  /**
   * ─── CỐ Ý ĐÈ keepCompactSearchOpenAfterAdd() CỦA pos-barcode.js ──────────
   *
   * Bản gốc, sau khi thêm hàng, XOÁ TRẮNG ô tìm và bỏ luôn danh sách kết quả —
   * dù tên hàm là "keep open". Nó xoá vì một lý do thật: không xoá thì lần
   * quét/dán sau bị NỐI vào đuôi mã cũ ("100861007100861007"), tìm không ra, và
   * người dùng thấy "lúc được lúc không".
   *
   * Nhịp đó đúng cho quầy quét mã: quét → vào giỏ → ô trống → quét tiếp.
   *
   * Nhưng ở màn hai cột của máy bàn, nhịp là KHÁC: gõ một từ ("bim") rồi lấy
   * liền mấy loại bằng mũi tên và Enter. Xoá danh sách sau mỗi lần thêm là bắt
   * gõ lại từ đầu cho từng món.
   *
   * Nên ở màn đó: GIỮ danh sách, và chống nối chuỗi bằng cách BÔI ĐEN sẵn chữ
   * trong ô — lần quét sau ghi đè thay vì nối thêm. Được cả hai việc.
   *
   * Màn khác vẫn chạy đúng bản gốc: gọi thẳng hàm cũ qua window.posBarcodeMethods
   * thay vì chép lại thân hàm, để sau này bản gốc đổi thì chỗ này đổi theo.
   */
  keepCompactSearchOpenAfterAdd() {
    var goc = window.posBarcodeMethods
      && window.posBarcodeMethods.keepCompactSearchOpenAfterAdd;

    if (!document.querySelector(".pos-mobile-v2--pc")) {
      if (typeof goc === "function") goc.call(this);
      return;
    }

    this.showCompactSearchModal = false;

    clearTimeout(this._refocusProductSearchTimer);
    this._refocusProductSearchTimer = setTimeout(() => {
      var input = document.getElementById("barcode-search-input");
      if (!input) return;
      input.focus();
      input.select(); // bôi đen: quét tiếp là ghi đè, không nối vào đuôi
    }, 80);
  },

  /**
   * Gõ lại từ khoá thì bỏ ô đang trỏ.
   *
   * Danh sách đổi thì ô thứ n cũ không còn là mặt hàng cũ nữa — giữ lại con trỏ
   * là Enter thêm nhầm hàng, mà nhìn màn thì thấy vẫn đang trỏ "đúng chỗ".
   */
  mobilePcSearchInput(event) {
    /*
     * Gõ lại thì coi như chưa ai chọn gì: danh sách sắp đổi, ô thứ n cũ không
     * còn là mặt hàng cũ nữa.
     */
    this.mobilePcCursorMoved = false;
    this.mobilePcCursor = -1;

    /*
     * Xoá hết chữ thì lưới quay về danh sách bán chạy — nạp lại nếu chưa có.
     *
     * Đọc từ event.target.value chứ không từ this.keyword: x-model và x-on:input
     * cùng nghe một sự kiện, thứ tự chạy giữa hai directive của Alpine 2 không
     * có gì bảo đảm, nên this.keyword ở đây có thể vẫn là chữ của lần gõ trước.
     */
    if (String(event?.target?.value || "").trim().length < 2) {
      this.mobileTopEnsure();
    }

    if (typeof this.handleSearchInput === "function") {
      this.handleSearchInput(event);
    }
  },

  /**
   * Ra kết quả thì tô sẵn ô đầu tiên.
   *
   * Để người bán thấy ngay Enter sắp lấy mặt hàng nào, và bấm mũi tên là đi
   * tiếp từ đó chứ không phải bấm một nhịp mồi.
   *
   * Chỉ tô khi ĐANG TÌM (có từ khoá). Ô tìm trống thì lưới đang bày hàng của
   * danh mục, mà Enter lúc ô trống lại có nghĩa "thanh toán" — tô sáng một ô
   * lúc đó là hứa hẹn sai.
   */
  mobilePcSyncCursor() {
    if (this.mobilePcCursorMoved) return; // người dùng đang tự chọn, đừng kéo về đầu

    var searching = String(this.keyword || "").trim().length >= 2;
    this.mobilePcCursor = searching && this.mobilePcProducts().length > 0 ? 0 : -1;
  },

  /** Số hàng đang tích ở màn chọn — để hiện lên nút "Chọn". */
  mobilePickedCount() {
    return Array.isArray(this.selectedSearchResultKeys)
      ? this.selectedSearchResultKeys.length
      : 0;
  },

  /* ══════════════════════════════════════════════════════════════════════
     MÀN KHÁCH HÀNG
     ══════════════════════════════════════════════════════════════════════ */

  /*
   * Xác nhận khách theo TỪNG PHIẾU, không dựa vào selectedCustomer.
   * Mỗi tab nội bộ vẫn khởi tạo một object "Khách lẻ" để các phép tính cũ an
   * toàn, nhưng trên mobile object mặc định đó chưa được coi là lựa chọn của
   * nhân viên. checkoutToken đổi sau khi ra đơn nên phiếu mới lại bắt buộc chọn.
   */
  mobileConfirmedCustomerCheckoutKeys: [],

  mobileCustomerCheckoutKey() {
    const tab = typeof this.getCurrentTab === "function" ? this.getCurrentTab() : null;
    if (!tab) return "";
    const token = String(tab?.meta?.checkoutToken || tab?.createdAt || "");
    return String(tab.id || "") + ":" + token;
  },

  mobileHasConfirmedCustomer() {
    const key = this.mobileCustomerCheckoutKey();
    return !!(
      key &&
      this.selectedCustomer &&
      Array.isArray(this.mobileConfirmedCustomerCheckoutKeys) &&
      this.mobileConfirmedCustomerCheckoutKeys.includes(key)
    );
  },

  mobileConfirmCurrentCustomerChoice() {
    const key = this.mobileCustomerCheckoutKey();
    if (!key) return;
    const keys = Array.isArray(this.mobileConfirmedCustomerCheckoutKeys)
      ? this.mobileConfirmedCustomerCheckoutKeys
      : [];
    if (!keys.includes(key)) {
      this.mobileConfirmedCustomerCheckoutKeys = keys.concat(key).slice(-30);
    }
  },

  /** Nhãn khách trên hàng "Khách hàng" ở giỏ. Rỗng = chưa chọn ai. */
  mobileCustomerLabel() {
    const c = this.selectedCustomer;
    if (!c) return "";
    if (typeof this.isGuestCustomer === "function" && this.isGuestCustomer(c)) {
      return "Khách lẻ";
    }
    return String(c.name || c.phone || "").trim();
  },

  /**
   * SĐT của khách đang chọn. Rỗng = khách lẻ hoặc khách chưa có số.
   *
   * Tách riêng khỏi mobileCustomerLabel() chứ không nhét chung một chuỗi: hàng
   * khách hàng in tên đậm và số mờ ở hai cỡ chữ khác nhau, mà số điện thoại còn
   * phải bật `tabular-nums` mới đọc theo từng chữ số được. Gộp thành một chuỗi
   * là mất cả hai thứ đó.
   */
  mobileCustomerPhone() {
    const c = this.selectedCustomer;
    if (!c) return "";
    if (typeof this.isGuestCustomer === "function" && this.isGuestCustomer(c)) {
      return "";
    }
    return String(c.phone || "").trim();
  },

  /* ══════════════════════════════════════════════════════════════════════
     SỬA NHANH THÔNG TIN KHÁCH
     ══════════════════════════════════════════════════════════════════════ */

  mobileCustEdit: false,
  mobileCustEditSaving: false,

  /**
   * Mở hộp sửa nhanh.
   *
   * resetCompactCustomerInlineEdit() dựng lại compactCustomerDrafts từ khách
   * đang chọn — phải gọi mỗi lần mở, không thì hộp bày lại bản nháp của KHÁCH
   * TRƯỚC ĐÓ và người dùng bấm Lưu là ghi đè nhầm người.
   */
  mobileOpenCustomerEdit() {
    if (!this.hasIdentifiedCustomer()) {
      this.showToast("warning", "Chọn khách trước rồi mới sửa được thông tin");
      return;
    }

    this.resetCompactCustomerInlineEdit();
    this.mobileCustEdit = true;
  },

  /**
   * Lưu những ô ĐÃ ĐỔI, đi qua đúng saveCompactCustomerField() của màn máy bàn.
   *
   * ── VÌ SAO KHÔNG TỰ GỌI AJAX Ở ĐÂY ────────────────────────────────────
   *
   * saveCompactCustomerField() không chỉ gửi lên server: nó kiểm tên rỗng, kiểm
   * dạng email, chặn khách lẻ, chặn khách chưa có SĐT, nắn ngày sinh của bé, rồi
   * gọi selectCustomer() để giỏ đang mở nhận khách vừa cập nhật. Viết một đường
   * lưu thứ hai ở đây là chép lại năm cái chặn đó — và chép thiếu một cái thì
   * chỉ màn này sai, mà sai vào dữ liệu khách.
   *
   * ── VÌ SAO PHẢI CHỤP BẢN NHÁP ─────────────────────────────────────────
   *
   * Mỗi lần lưu xong, hàm kia gọi resetCompactCustomerInlineEdit() — dựng lại
   * TOÀN BỘ compactCustomerDrafts từ khách vừa lưu. Đổi hai ô rồi bấm Lưu: ô
   * đầu lưu xong là bản nháp của ô thứ hai bị ghi đè về giá trị cũ, và vòng lặp
   * lưu đúng cái giá trị cũ đó. Nên chụp lại trước, rồi trả từng giá trị vào
   * ngay trước mỗi lượt lưu.
   *
   * Lưu tuần tự chứ không song song: cùng một bản ghi khách, hai lượt ghi đè
   * nhau thì lượt sau thắng và ô kia mất.
   */
  async mobileSaveCustomerEdits() {
    if (this.mobileCustEditSaving) return;

    const fields = ["name", "address", "tax_code", "email"];
    const snapshot = Object.assign({}, this.compactCustomerDrafts);

    this.mobileCustEditSaving = true;
    try {
      for (const field of fields) {
        const before = String(this.getCompactCustomerField(field) || "").trim();
        const after = String(snapshot[field] || "").trim();
        if (before === after) continue;

        this.compactCustomerDrafts = Object.assign(
          {},
          this.compactCustomerDrafts,
          { [field]: after },
        );
        await this.saveCompactCustomerField(field);

        /*
         * Lưu hỏng (tên rỗng, email sai dạng, mạng lỗi) thì DỪNG cả loạt.
         * Chạy tiếp là người dùng thấy hộp tự đóng và tưởng mọi thứ đã lưu,
         * trong khi ô báo lỗi vẫn nguyên giá trị cũ. Hàm kia đã bắn toast nói
         * rõ hỏng ở đâu; giữ hộp mở để sửa lại ngay tại đó.
         */
        if (String(this.getCompactCustomerField(field) || "").trim() !== after) {
          return;
        }
      }

      this.mobileCustEdit = false;
    } finally {
      this.mobileCustEditSaving = false;
    }
  },

  /** Chữ cái đầu làm ảnh đại diện — không tải ảnh cho một danh sách khách. */
  mobileInitials(name) {
    const parts = String(name || "")
      .trim()
      .split(/\s+/)
      .filter(Boolean);
    if (!parts.length) return "K";
    if (parts.length === 1) return parts[0].slice(0, 1).toUpperCase();
    return (
      parts[parts.length - 2].slice(0, 1) + parts[parts.length - 1].slice(0, 1)
    ).toUpperCase();
  },

  /** Dòng phụ dưới tên khách: SĐT · hạng · điểm / công nợ. */
  mobileCustomerMeta(c) {
    const bits = [];
    if (c?.phone) bits.push(String(c.phone));
    if (c?.rank_label) bits.push(String(c.rank_label));
    if (Number(c?.points || 0) > 0) {
      bits.push(this.formatNumber(c.points) + " điểm");
    }
    if (Number(c?.debt || 0) > 0) {
      bits.push("Công nợ " + this.formatNumber(c.debt));
    }
    if (Number(c?.order_count || 0) > 0) {
      bits.push(c.order_count + " đơn");
    }
    return bits.join(" · ");
  },

  /** Chọn khách rồi về ngay màn vừa rời — không bắt bấm thêm nút xác nhận. */
  mobilePickCustomer(customer) {
    if (typeof this.selectCustomer === "function") {
      this.selectCustomer(customer);
    }
    this.mobileBack();
    this.mobileResyncCashAfterCustomer();
  },

  mobilePickGuest() {
    if (typeof this.selectGuestCustomer === "function") {
      this.selectGuestCustomer();
    }
    this.mobileBack();
    this.mobileResyncCashAfterCustomer();
  },

  /** Chọn ngay trong màn Thanh toán, không điều hướng sang màn con. */
  mobileCheckoutPickCustomer(customer) {
    if (typeof this.selectCustomer === "function") {
      this.selectCustomer(customer);
    }
    this.mobileConfirmCurrentCustomerChoice();
    this.mobileResyncCashAfterCustomer();
  },

  mobileCheckoutPickGuest() {
    if (typeof this.selectGuestCustomer === "function") {
      this.selectGuestCustomer();
    }
    this.mobileConfirmCurrentCustomerChoice();
    this.mobileResyncCashAfterCustomer();
  },

  async mobileCheckoutCustomerSearchEnter() {
    const query = String(this.customerSearch || "").trim();
    if (query.length < 2 || typeof this.searchCustomerByQuery !== "function") return;

    // Không dùng handleCustomerSearchEnter() ở đây: hàm chung sẽ mở modal tạo
    // khách/tra cứu khác khi không thấy. Màn Thanh toán phải đứng nguyên tại chỗ.
    this.isSearchingCustomer = true;
    this.customerResults = [];
    let results = [];
    try {
      results = await this.searchCustomerByQuery(query);
    } catch (e) {
      results = [];
    }

    if (String(this.customerSearch || "").trim() !== query) return;
    this.isSearchingCustomer = false;
    this.customerResults = Array.isArray(results) ? results : [];
    if (this.customerResults.length > 0) {
      this.mobileCheckoutPickCustomer(this.customerResults[0]);
    }
  },

  mobileCheckoutSearchMatchesSelectedCustomer() {
    const searched = String(this.customerSearch || "").replace(/\D/g, "");
    const selectedPhone = String(this.selectedCustomer?.phone || "").replace(/\D/g, "");
    return !!(searched && selectedPhone && searched === selectedPhone);
  },

  mobileCheckoutClearCustomerSearch() {
    this.customerSearch = "";
    this.customerResults = [];
    this.showCustomerDropdown = false;
    this.isSearchingCustomer = false;
    if (typeof this.resetGlobalCustomerHint === "function") {
      this.resetGlobalCustomerHint();
    }
    this.$nextTick(() => {
      const input = document.querySelector(
        '.m-checkout-customer input[x-ref="customerSearchInput"]',
      );
      input?.focus();
    });
  },

  /**
   * Chọn khách xong quay về màn thu tiền → điền lại tiền theo tổng MỚI.
   *
   * Gắn khách có thể ĐỔI TỔNG ĐƠN: giá thành viên, khuyến mãi theo hạng khách.
   * Trong khi đó ô "Khách đưa" và ô "Trả lại khách" đang giữ số tính theo tổng
   * cũ — và ô trả lại là số ĐÃ CHỐT, không tự tính lại. Để nguyên là thối nhầm
   * tiền cho khách, mà nhìn màn thì không thấy gì bất thường.
   *
   * Chỉ đụng tới khi đang ở màn thu tiền và đang thu tiền mặt. Chờ một nhịp vì
   * chọn khách kéo theo tính lại khuyến mãi chạy ở nền.
   */
  mobileResyncCashAfterCustomer() {
    if (this.mobileScreen !== "thanh_toan") return;
    if (!this.mobileIsCash()) return;

    setTimeout(() => {
      if (this.mobileScreen !== "thanh_toan" || !this.mobileIsCash()) return;
      if (typeof this.getCashDueAmount !== "function") return;

      this.cashInputValue = this.formatCashInputValue(this.getCashDueAmount());
      this.setCashChangeAmount(0);
    }, 400);
  },

  /* ══════════════════════════════════════════════════════════════════════
     MÀN KHUYẾN MÃI
     ══════════════════════════════════════════════════════════════════════ */

  /**
   * Mở màn khuyến mãi.
   *
   * Làm ĐÚNG những việc openCompactPromotionModal() của màn PC làm — đối chiếu
   * lại tồn/giá, đánh dấu đã xem, hỏi lại chương trình — chỉ khác chỗ cuối:
   * mở màn thay vì bật hộp thoại. Bỏ bớt một bước nào trong đây là chọn quà
   * theo số liệu cũ.
   */
  async mobileOpenPromotions() {
    // Giỏ đã khoá vì quà tặng ngoài (chờ/đã duyệt/bị từ chối) — luồng PC chặn
    // ở openCompactPromotionModal(), nhưng luồng màn chạm KHÔNG đi qua hàm đó
    // (viết lại riêng, mở "màn" thay vì hộp thoại) nên phải chặn lại ở đây.
    if (typeof this.isGiftApprovalLocked === "function" && this.isGiftApprovalLocked()) {
      if (typeof this.showToast === "function") {
        this.showToast("warning", "Hoá đơn đã chốt gửi kế toán duyệt — không sửa khuyến mãi được nữa.");
      }
      return;
    }
    if (typeof this.ensureCartReady === "function") {
      const ready = await this.ensureCartReady({
        silent: true,
        actionLabel: "chọn khuyến mãi",
      });
      if (!ready) return; // hộp cảnh báo đã tự mở
    }

    this.compactPromoAcknowledged = true;
    if (typeof this.syncPromotionStateToTab === "function") {
      this.syncPromotionStateToTab();
    }

    this.promotionSearchKeyword = "";
    this.promotionSelectionNotice = null;

    if (typeof this.refreshPromotionsNow === "function") {
      this.refreshPromotionsNow({ keepAcknowledged: true });
    }

    this.mobileGo("khuyen_mai");
  },

  /** Nhãn ở hàng "Khuyến mãi" trong dải tiền. */
  mobilePromotionLabel() {
    const picked = Object.keys(this.selectedPromotionRowKeys || {}).length;
    if (picked > 0) return picked + " đang áp";

    if (typeof this.hasCompactPromotionRows === "function" && this.hasCompactPromotionRows()) {
      return "Có ưu đãi — chưa chọn";
    }
    return "Không có";
  },

  mobileHasUnseenPromotion() {
    return (
      typeof this.shouldFlashCompactPromotionButton === "function" &&
      this.shouldFlashCompactPromotionButton()
    );
  },

  /** Một dòng khuyến mãi giảm được bao nhiêu — hiện ở mép phải thẻ. */
  mobilePromoRowAmount(row) {
    if (!row) return "";
    if (row.rowType === "gift") {
      return row.giftQty > 0 ? "Tặng " + this.formatNumber(row.giftQty) : "Tặng";
    }

    const retail = Number(row.retailPrice || 0);
    const promo = row.promoPrice === "" ? retail : Number(row.promoPrice || 0);
    const gap = Math.max(0, retail - promo);
    return gap > 0 ? "−" + this.formatNumber(gap) : "";
  },

  /* ══════════════════════════════════════════════════════════════════════
     MÀN THU TIỀN
     ══════════════════════════════════════════════════════════════════════ */

  /**
   * Mở màn thu tiền.
   *
   * Có khuyến mãi mà chưa ai mở ra xem thì ĐI QUA MÀN KHUYẾN MÃI TRƯỚC. Đây
   * chính là cổng shouldShowPromoReminderOnCheckout() của màn PC, chỉ đổi chỗ
   * hỏi: hỏi ở đây thì nhân viên thấy màn khuyến mãi đã bày cho khổ hẹp, thay
   * vì bảng 10 cột của máy bàn bung ra giữa điện thoại.
   */
  /**
   * Chốt hoá đơn ĐỐI TRỪ — nhưng đi qua màn khuyến mãi trước nếu chưa ai xem.
   *
   * Cùng một cổng shouldShowPromoReminderOnCheckout() mà mobileOpenPayment()
   * dùng cho đơn bán thường. Bản đầu mình cho luồng đối trừ đi thẳng vào hộp
   * xác nhận vì nút đối trừ của màn máy bàn cũng gọi thẳng — nhưng làm vậy là
   * SAI:
   *
   * Hoá đơn đối trừ vẫn là một phiếu bán mới bình thường, vẫn ăn khuyến mãi
   * như mọi phiếu khác. Bỏ qua cổng nhắc thì hàng đổi cho khách mất ưu đãi mà
   * không ai biết — và số tiền chênh in ra ở hộp xác nhận cũng sai theo, vì nó
   * tính trên tổng chưa trừ khuyến mãi.
   *
   * Kẹp thêm canStartCompactCheckout(): giỏ trống thì đừng đẩy sang màn khuyến
   * mãi: để openExchangeConfirmModal() nói đúng câu của nó ("chưa có hàng bán
   * mới, bấm Bỏ phần hoàn để huỷ").
   */
  async mobileOpenExchangeConfirm() {
    const readyToCheck =
      typeof this.canStartCompactCheckout !== "function" ||
      this.canStartCompactCheckout();

    if (
      readyToCheck &&
      typeof this.shouldShowPromoReminderOnCheckout === "function" &&
      this.shouldShowPromoReminderOnCheckout()
    ) {
      await this.mobileOpenPromotions();
      return;
    }

    if (typeof this.openExchangeConfirmModal === "function") {
      this.openExchangeConfirmModal();
    }
  },

  isMobileV2Checkout() {
    return !!(this.isMobile && this.mobileScreen === "thanh_toan");
  },

  async mobileOpenPayment() {
    if (typeof this.canStartCompactCheckout === "function" && !this.canStartCompactCheckout()) {
      return;
    }

    if (
      typeof this.shouldShowPromoReminderOnCheckout === "function" &&
      this.shouldShowPromoReminderOnCheckout()
    ) {
      await this.mobileOpenPromotions();
      return;
    }

    // Điền sẵn ĐÚNG tiền hoá đơn, y như openCashInputModal() của màn PC: khách
    // đưa vừa đủ là trường hợp hay gặp nhất.
    if (typeof this.getCashDueAmount === "function") {
      this.cashInputValue = this.formatCashInputValue(this.getCashDueAmount());
      this.setCashChangeAmount(0);
    }

    this.mobileGo("thanh_toan");
  },

  /**
   * ─── CỐ Ý ĐÈ handleCompactCheckout() CỦA pos-ui.js ───────────────────────
   *
   * Bản của máy bàn gọi thẳng `submitOrder()`: ở đó hình thức thanh toán đã
   * chọn sẵn trong dãy thông tin phiếu, nên bấm Thanh toán là ra đơn luôn.
   *
   * Luồng này thì KHÔNG: hình thức thanh toán và số tiền khách đưa nằm ở màn
   * "Thanh toán" (bước 2/2). Đi thẳng vào submitOrder() là bỏ qua cả bước đó —
   * và với đơn tiền mặt còn tệ hơn: submitOrder() bật hộp thu tiền của máy bàn,
   * mà hộp đó đã bị CSS của luồng này ẩn đi. Người bán bấm Enter rồi thấy…
   * không có gì xảy ra.
   *
   * Đè ở đây thì MỌI lối vào đều đúng, không phải đi vá từng chỗ:
   *   • phím Enter (pos-keyboard.js → startCheckoutFromEnter)
   *   • nút "Tiến hành thanh toán" trong hộp khuyến mãi
   *   • bất cứ lối nào thêm sau này
   *
   * File này chỉ nạp khi luồng màn chạm bản 2 đang bật, nên màn máy bàn không
   * bị ảnh hưởng.
   *
   * Giữ nguyên hai chốt của bản gốc: chốt lần tick khuyến mãi còn treo, và
   * không làm gì khi đang bận.
   */
  handleCompactCheckout() {
    if (typeof this.flushPromotionSelectionSync === "function") {
      this.flushPromotionSelectionSync();
    }

    if (this.isCompactCheckoutBusy()) return;

    /*
     * ─── ĐƠN ĐANG GÁNH PHIẾU HOÀN ĐI ĐƯỜNG RIÊNG ─────────────────────────
     *
     * Phải chặn ở ĐÂY, trước mọi nhánh khác, vì đây là cái phễu mà mọi lối vào
     * đều chảy qua: phím Enter, nút "Tiến hành thanh toán" trong hộp khuyến
     * mãi, và bất cứ lối nào thêm sau này.
     *
     * Không chặn thì hộp khuyến mãi chọn xong là nhảy thẳng vào màn "Thanh
     * toán — Bước 2/2": bày ra bốn hình thức (Tiền mặt / quét mã / Thẻ / Đa
     * HTTT), ô "Khách đưa" điền sẵn 890.000 và nút "Hoàn tất đơn". Sai cả ba
     * thứ cùng lúc:
     *
     *   • Đối trừ CHỈ tiền mặt — ba hình thức kia không tồn tại ở luồng này.
     *   • Số phải thu là phần CHÊNH (852.500), không phải tiền hàng (890.000).
     *   • Bấm "Hoàn tất đơn" ở đó là ra một phiếu bán thường, phiếu hoàn bị bỏ
     *     lại — khách trả hàng xong vẫn bị tính đủ tiền.
     *
     * Đúng đường là hộp xác nhận đối trừ: số đã chốt sẵn, một nút, xong.
     * openExchangeConfirmModal() tự lo hai chốt của nó (còn phiếu hoàn không,
     * giỏ đã có hàng bán mới chưa) nên ở đây không kiểm lại.
     *
     * Kéo về màn bán hàng trước khi mở hộp: hộp bung ra giữa màn thu tiền thì
     * đóng nó xong người bán đứng lại đúng cái màn không nên đứng.
     */
    if (
      typeof this.hasPendingExchangeReturn === "function" &&
      this.hasPendingExchangeReturn()
    ) {
      if (this.mobileScreen !== "ban_hang" && typeof this.mobileGoSell === "function") {
        this.mobileGoSell();
      }
      this.mobileOpenExchangeConfirm();
      return;
    }

    /*
     * Đang đứng ở màn thu tiền rồi thì Enter nghĩa là "chốt đơn", không phải
     * "mở lại màn thu tiền" — mở lại còn xoá mất số tiền khách đưa vừa gõ.
     */
    if (this.mobileScreen === "thanh_toan") {
      this.mobileConfirmPayment();
      return;
    }

    if (typeof this.canSubmit === "function" && !this.canSubmit()) {
      this.showToast?.("warning", "Kiểm tra lại hoá đơn trước khi thanh toán");
      return;
    }

    this.mobileOpenPayment();
  },

  /** Ba nút hình thức TT ở màn thu tiền. Danh mục lấy từ đúng nguồn của PC. */
  mobilePaymentOptions() {
    if (typeof this.getCompactPaymentOptions !== "function") return [];
    return this.getCompactPaymentOptions();
  },

  mobileSetPaymentMethod(value) {
    this.paymentMethod = value;
    if (typeof this.handleCompactPaymentMethodChange === "function") {
      this.handleCompactPaymentMethodChange();
    }

    // Đổi sang tiền mặt thì điền lại số gợi ý; đổi khỏi tiền mặt thì ô đó
    // không còn nghĩa gì nữa.
    if (value === "cash" && typeof this.getCashDueAmount === "function") {
      this.cashInputValue = this.formatCashInputValue(this.getCashDueAmount());
      this.setCashChangeAmount(0);
    }
  },

  mobileIsCash() {
    return this.paymentMethod === "cash" && !this.isSplitPayment;
  },

  /** Mấy nút mệnh giá tròn — gõ số trên bàn phím ảo là việc tốn thời gian. */
  mobileCashQuickPicks() {
    const due = typeof this.getCashDueAmount === "function" ? this.getCashDueAmount() : 0;
    if (due <= 0) return [];

    const picks = new Set([due]);
    [10000, 20000, 50000, 100000, 200000, 500000].forEach((step) => {
      const rounded = Math.ceil(due / step) * step;
      if (rounded >= due) picks.add(rounded);
    });

    return Array.from(picks)
      .sort((a, b) => a - b)
      .slice(0, 4);
  },

  mobileApplyCashPick(amount) {
    this.cashInputValue = this.formatCashInputValue(amount);
    if (typeof this.setCashChangeAmount === "function") {
      this.setCashChangeAmount(this.getSuggestedChangeAmount());
    }
  },

  /**
   * Nút "Hoàn tất đơn".
   *
   * ĐI QUA submitOrder(), không gọi thẳng processSubmitOrder(). submitOrder()
   * là chỗ MỌI hình thức thanh toán đều qua, và là nơi đặt các cổng chặn:
   * đối trừ đổi trả, mã hàng chưa khai thuế suất, đối chiếu lại tồn & giá,
   * chia tiền nhiều hình thức. Gọi tắt qua nó là bỏ hết những thứ đó.
   *
   * Với tiền mặt, submitOrder() sẽ bật hộp thu tiền của màn PC. Trên luồng này
   * hộp đó thừa — màn "Thanh toán" vừa hỏi tiền khách đưa xong. Nên ta chốt nó
   * ngay trong cùng một nhịp bằng chính con số nhân viên vừa gõ. Hộp không kịp
   * vẽ ra (và CSS cũng ẩn nó), còn đường đi của đơn thì vẫn nguyên vẹn.
   */
  async mobileConfirmPayment() {
    if (!this.mobileHasConfirmedCustomer()) {
      this.showToast?.("warning", "Vui lòng chọn khách");
      return;
    }

    if (typeof this.canStartCompactCheckout === "function" && !this.canStartCompactCheckout()) {
      return;
    }

    // Ô "Khách đưa" bỏ trống hoặc nhỏ hơn tiền hàng: chặn tại chỗ, nói rõ lý
    // do. Để submitOrder() tự xử thì lỗi hiện trong một hộp đang bị ẩn.
    if (this.mobileIsCash() && typeof this.getCashValidationError === "function") {
      const err = this.getCashValidationError();
      if (err) {
        this.showToast?.("warning", err);
        return;
      }
    }

    const givenBeforeSubmit =
      this.mobileIsCash() && typeof this.getCashGivenAmount === "function"
        ? this.getCashGivenAmount()
        : 0;

    // Mobile v2 does not use the desktop compact-promotion reminder modal.
    if (this.isMobileV2Checkout?.()) {
      this.showCompactPromotionModal = false;
    }

    await this.submitOrder();

    if (this.showCashInputModal) {
      this.cashInputValue = this.formatCashInputValue(givenBeforeSubmit);
      this.setCashChangeAmount(this.getSuggestedChangeAmount());
      this.confirmCashInput();
    }
  },

  /**
   * Đơn đã xong hẳn chưa — nếu rồi thì về màn bán hàng cho đơn kế tiếp.
   *
   * ── ĐIỀU KIỆN LÀ "GIỎ ĐÃ RỖNG", KHÔNG PHẢI "VỪA LƯU XONG" ──────────────
   *
   * Bản trước rời màn ngay khi `lastOrderInfo` đổi. Sai với hai luồng:
   *
   *   • QR VTB CT QR: đơn được lưu ở trạng thái CHỜ XÁC NHẬN và giỏ được
   *     GIỮ NGUYÊN (xem shouldPreservePendingInvoice trong pos-order.js). Rời
   *     màn lúc này là bỏ người bán lại giữa chừng — mã QR còn đang hiện mà
   *     phía sau đã nhảy về màn bán hàng.
   *   • Bấm Hủy ở hộp chia tiền hay hộp QR: chưa có gì xong cả, phải ở lại
   *     đúng màn thu tiền để bấm lại, chứ không phải làm lại từ giỏ hàng.
   *
   * Giỏ rỗng mới là dấu hiệu đơn thật sự đã ra: mọi luồng chốt đơn đều kết
   * thúc bằng clearCart().
   *
   * Chỉ rời khi đang đứng ở màn thu tiền hoặc màn giỏ — đó là hai màn hết
   * nghĩa khi giỏ rỗng. Đang ở màn tổng quan hay menu thì kệ, đừng giật màn
   * dưới chân người đang xem việc khác.
   */
  mobileLeaveIfOrderDone() {
    this._mobileLeaveNow();

    /*
     * KIỂM LẠI MỘT NHỊP SAU.
     *
     * Không phải luồng nào cũng dọn giỏ trước rồi mới đặt `lastOrderInfo`.
     * Luồng in bill (pos-order.js) làm NGƯỢC LẠI: đặt lastOrderInfo xong mới
     * clearCart(). Kiểm ngay lúc watcher chạy thì giỏ còn hàng, hàm thoát ra,
     * và không còn tín hiệu nào khác để bắt.
     *
     * Kiểm lại lần hai là xong — hàm này không có tác dụng phụ, gọi thừa không
     * hại gì.
     */
    clearTimeout(tgsMobileLeaveTimer);
    tgsMobileLeaveTimer = setTimeout(() => this._mobileLeaveNow(), 600);
  },

  _mobileLeaveNow() {
    if (this.mobileHasCart()) return;

    /*
     * Giỏ đã rỗng sau khi ra đơn ⇒ thu gọn "Kiểm tra giỏ" NGAY, trước cả cái
     * chốt màn ở dòng dưới.
     *
     * Chốt đó chỉ nhận hai màn (thu tiền, giỏ hàng) nên nó bỏ sót đường ra đơn
     * ĐỐI TRỪ: luồng đó chốt bằng hộp xác nhận ngay trên màn bán hàng, không đi
     * qua màn thu tiền, nên mobileGoSell() không bao giờ chạy — và cờ trải rộng
     * ở lại cùng một màn trắng không có lối ra.
     *
     * Đặt trước chốt màn thì mọi đường ra đơn đều thu gọn được, mà vẫn không
     * kéo người bán ra khỏi màn họ đang đứng.
     */
    this.mobileCartWide = false;

    if (!["thanh_toan", "gio_hang"].includes(this.mobileScreen)) return;

    this.mobileGoSell();
  },

  /* ══════════════════════════════════════════════════════════════════════
     MÀN TỔNG QUAN
     ══════════════════════════════════════════════════════════════════════ */

  /**
   * Lấy số liệu trong ngày.
   *
   * Dùng lại đúng endpoint của trang Tổng quan (tgs_pos_get_dashboard_stats),
   * KHÔNG dựng nguồn số liệu thứ hai: hai nguồn là hai con số, và đến lúc lệch
   * thì không ai biết tin cái nào.
   */
  async mobileLoadStats({ silent = false } = {}) {
    if (this.mobileStatsLoading) return;

    this.mobileStatsLoading = true;
    if (!silent) this.mobileStatsError = "";

    try {
      const formData = new FormData();
      formData.append("action", "tgs_pos_get_dashboard_stats");
      formData.append("nonce", window.posTailwindConfig?.nonce || "");
      formData.append("preset", "today");

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        { method: "POST", body: formData },
      );
      const json = await response.json();

      if (!json?.success) {
        throw new Error(json?.data?.message || "Không tải được thống kê.");
      }

      this.mobileStats = json.data || {};
    } catch (error) {
      if (!silent) {
        this.mobileStatsError = error?.message || "Không tải được thống kê.";
      }
    } finally {
      this.mobileStatsLoading = false;
    }
  },

  mobileStat(key) {
    return Number(this.mobileStats?.summary?.[key] || 0);
  },

  /**
   * Hàng đã bán trong ngày — để kiểm nhanh ngay tại quầy, không phải mở báo cáo.
   *
   * KHÔNG cắt bớt. Bản trước chỉ lấy 8 dòng rồi ghi "Còn 18 mặt hàng nữa" — mà
   * khối này sinh ra để cầm đi đối chiếu trên kệ, thiếu 18 mặt thì đối chiếu
   * kiểu gì. Danh sách dài thì màn dài thêm, đó là cái giá đúng phải trả; nó
   * cũng là khối cuối màn nên không đẩy thứ gì khác xuống.
   */
  mobileSoldToday() {
    const list = Array.isArray(this.mobileStats?.top_products)
      ? this.mobileStats.top_products
      : [];

    return list
      .filter((p) => Number(p?.qty_sold || 0) > 0)
      .sort((a, b) => Number(b.qty_sold || 0) - Number(a.qty_sold || 0));
  },

  /**
   * Gom hàng đã bán theo NHÓM HÀNG, giống bảng trên máy tính.
   *
   * Nhóm lấy từ `strategic_group_label` mà API đã trả sẵn trên từng mặt hàng
   * (dạng "MÃ - TÊN", ví dụ "BIMBOSAN - BIMBOSAN") — KHÔNG hỏi thêm server,
   * cũng không tự đoán nhóm từ tên hàng.
   *
   * Vì sao gom: đi kiểm hàng là đi theo kệ, mà kệ xếp theo nhóm. Một danh sách
   * phẳng 26 dòng bắt người ta nhảy qua nhảy lại giữa các kệ; gom lại thì kiểm
   * xong một kệ mới sang kệ khác.
   *
   * Thứ tự nhóm theo `strategic_sort_order` của danh mục — cùng thứ tự với bảng
   * máy tính, để hai bên đọc ra như nhau. Mặt hàng chưa gắn nhóm dồn xuống cuối
   * chứ không giấu đi: chưa phân nhóm vẫn là hàng đã bán, vẫn phải kiểm.
   */
  mobileSoldGroups() {
    const groups = [];
    const seen = {};

    this.mobileSoldToday().forEach((item) => {
      const label =
        String(item.strategic_group_label || "").trim() ||
        [item.strategic_group_code, item.strategic_group_name]
          .filter(Boolean)
          .join(" - ") ||
        "Chưa phân nhóm";

      if (seen[label] === undefined) {
        seen[label] = groups.length;
        groups.push({
          label,
          // Chưa phân nhóm thì đẩy xuống cuối, không lẫn vào giữa
          order: label === "Chưa phân nhóm"
            ? Number.MAX_SAFE_INTEGER
            : Number(item.strategic_sort_order ?? Number.MAX_SAFE_INTEGER),
          items: [],
          qty: 0,
        });
      }

      const group = groups[seen[label]];
      group.items.push(item);
      group.qty += Number(item.qty_sold || 0);
    });

    return groups.sort(
      (a, b) => a.order - b.order || a.label.localeCompare(b.label, "vi"),
    );
  },

  /* ══════════════════════════════════════════════════════════════════════
     MÀN MENU TÁC VỤ
     ══════════════════════════════════════════════════════════════════════ */

  /**
   * Mở một trang POS.
   *
   * Đi qua openPosPageModal() — đúng đường mà menu của màn PC đang dùng, nên
   * việc ghi nhận thao tác và cách đóng mở vẫn y như cũ. Riêng mục cấu hình QR
   * không phải trang: nó là một chuỗi mốc mà JS của tgs-pos-qr-modal bắt lấy.
   */
  mobileOpenMenuItem(item) {
    const url = String(item?.url || "").trim();
    if (!url) return;

    if (url.indexOf("#tgs-qr-config") !== -1) {
      window.location.hash = "tgs-qr-config";
      if (typeof window.tgsPosOpenQrConfig === "function") {
        window.tgsPosOpenQrConfig();
      }
      return;
    }

    /*
     * Truyền THẲNG url, không cắt ra slug rồi ghép lại với home_url.
     *
     * Đây là mạng nhiều site: site con nằm ở đường dẫn con (…/shop-a/pos-orders).
     * Cắt bỏ tên miền rồi ghép lại với homeUrl là nhân đôi đoạn đường dẫn đó —
     * ra …/shop-a/shop-a/pos-orders, một trang 404. Url do home_url() bên PHP
     * dựng đã đúng sẵn cho từng site, đừng đụng vào nó.
     */
    if (typeof window.tgsPosOpenPageModal === "function") {
      window.tgsPosOpenPageModal(item.label || "Tiện ích", url, "menu_dien_thoai_v2");
      return;
    }

    window.location.href = url;
  },

  /* ══════════════════════════════════════════════════════════════════════
     CỔNG THUẾ — TỜ HOÁ ĐƠN XEM TRƯỚC
     ══════════════════════════════════════════════════════════════════════ */

  /**
   * Tờ hoá đơn xem trước có đang mở thành tấm phủ toàn màn không.
   *
   * ── VÌ SAO LÀ TẤM PHỦ, KHÔNG PHẢI MỞ TẠI CHỖ ─────────────────────────────
   *
   * Tờ hoá đơn dựng theo khổ giấy A4 — rộng hơn màn điện thoại, và dài hơn
   * phần màn còn lại sau khi trừ đầu hộp với dải nút. Nhét nó vào giữa danh
   * sách kiểm hàng thì phải cuộn trong một khung cao chừng ba dòng, vừa cuộn
   * vừa đoán mình đang ở đâu trong tờ hoá đơn.
   *
   * Tấm phủ toàn màn thì cuộn được cả dọc lẫn ngang, đọc xong đóng lại. Đây
   * đúng là thứ nhân viên phải đọc trước khi bấm gửi cục thuế, nên nó xứng
   * đáng có cả màn hình.
   *
   * Bỏ luôn cách cũ "ít dòng thì mở sẵn": tờ hoá đơn một dòng vẫn là khổ A4,
   * mở sẵn tại chỗ cũng không đọc nổi. Một cách bày cho mọi đơn thì người dùng
   * chỉ phải học một lần.
   */
  mobileTaxSheetOpen: false,

  mobileToggleTaxSheet() {
    this.mobileTaxSheetOpen = !this.mobileTaxSheetOpen;
  },

  /* ══════════════════════════════════════════════════════════════════════
     BÀN PHÍM ẢO
     ══════════════════════════════════════════════════════════════════════ */

  /**
   * Mở/đóng ô ghi chú, và đưa con trỏ vào luôn.
   *
   * Không tự focus thì người dùng phải chạm HAI lần: một lần mở hàng, một lần
   * vào ô. Trên điện thoại mỗi lần chạm thừa là một lần bàn phím trượt lên
   * trượt xuống.
   */
  mobileToggleNote() {
    this.mobileNoteOpen = !this.mobileNoteOpen;
    if (!this.mobileNoteOpen) return;

    this.$nextTick(() => {
      const box = document.querySelector(".pos-mobile-v2 .m-row__panel textarea");
      if (box) box.focus();
    });
  },

  /**
   * ─── BÀN PHÍM ẢO CHE MẤT Ô ĐANG GÕ ───────────────────────────────────────
   *
   * Khung của luồng này là `position: fixed; inset: 0` — nó bám theo khung
   * NHÌN THẤY CỦA TRANG (layout viewport), mà khung đó KHÔNG co lại khi bàn
   * phím bật lên. Kết quả: nửa dưới ứng dụng nằm dưới bàn phím, và ô ghi chú
   * đang gõ thì khuất hẳn — đúng cảnh trong ảnh.
   *
   * Hai việc, phải làm cả hai:
   *
   *   1. Co khung theo visualViewport — phần màn thật sự còn nhìn thấy. Nhờ
   *      vậy dải tiền ở đáy nằm ngay trên bàn phím thay vì chui xuống dưới.
   *   2. Kéo ô đang gõ vào giữa tầm nhìn. Chỉ co khung thôi là chưa đủ: ô có
   *      thể đang nằm ngoài vùng cuộn của thân màn.
   *
   * `offsetTop` phải bù vào `top`: trên iOS, khung nhìn trượt lên còn khung
   * trang thì đứng yên, không bù thì cả ứng dụng lệch xuống đúng bằng khoảng
   * đó.
   */
  mobileBindKeyboard() {
    if (window.__tgsMobileKeyboardBound) return;
    window.__tgsMobileKeyboardBound = true;

    const shell = document.querySelector(".pos-mobile-v2");
    if (!shell) return;

    const vv = window.visualViewport;

    if (vv) {
      /*
       * ─── CHỈ ĐỘNG VÀO BỐ CỤC KHI BÀN PHÍM ĐỔI TRẠNG THÁI ─────────────────
       *
       * Bản trước ghi `style.height` và `style.top` mỗi lần visualViewport bắn
       * sự kiện — mà trên điện thoại nó bắn LIÊN TỤC trong lúc cuộn, vì thanh
       * địa chỉ của trình duyệt trượt ra trượt vào theo. Mỗi lần ghi là một
       * lần bắt trình duyệt tính lại bố cục của một thẻ phủ kín màn, ngay giữa
       * lúc đang cuộn.
       *
       * Nó giải thích đúng cái triệu chứng khó hiểu: cuộn XUỐNG thì thanh địa
       * chỉ ẩn đi một lần rồi thôi — mượt; cuộn LÊN thì thanh đó hiện lại dần,
       * bắn ra một tràng sự kiện — khựng từng nhịp. Máy mạnh cũng khựng, vì
       * đây không phải chuyện thiếu sức mà là chuyện tự chặn đường chính mình.
       *
       * Giờ: bàn phím đóng thì hàm này THOÁT NGAY, không ghi một thuộc tính
       * nào, và trả thẻ về đúng `inset: 0` của CSS. Cuộn bình thường không còn
       * dính một dòng JS nào.
       *
       * Ngưỡng 150px: thanh địa chỉ ẩn/hiện chỉ chừng 50–120px, bàn phím thấp
       * nhất cũng hơn 250px. Lấy 150 là khoảng giữa an toàn.
       */
      let keyboardOpen = false;
      let pending = false;

      const fit = () => {
        pending = false;

        const h = Math.round(vv.height);
        const opened = window.innerHeight - h > 150;

        if (!opened) {
          if (!keyboardOpen) return; // không có gì đổi — KHÔNG đụng bố cục
          keyboardOpen = false;
          shell.style.height = "";
          shell.style.top = "";
          shell.classList.remove("is-keyboard");
          return;
        }

        keyboardOpen = true;
        shell.classList.add("is-keyboard");

        const height = h + "px";
        const top = Math.round(vv.offsetTop || 0) + "px";
        // So trước khi gán: gán lại đúng giá trị cũ vẫn là một lần tính bố cục
        if (shell.style.height !== height) shell.style.height = height;
        if (shell.style.top !== top) shell.style.top = top;
      };

      /* Gom về một lần mỗi khung hình — sự kiện có thể bắn dày hơn nhịp vẽ */
      const queueFit = () => {
        if (pending) return;
        pending = true;
        window.requestAnimationFrame(fit);
      };

      vv.addEventListener("resize", queueFit, { passive: true });
      vv.addEventListener("scroll", queueFit, { passive: true });
    }

    /*
     * Chạm vào ô nào thì kéo ô đó vào giữa tầm nhìn.
     *
     * Chờ 300ms vì bàn phím trượt lên mất khoảng đó — cuộn sớm hơn thì cuộn
     * theo chiều cao cũ, xong bàn phím hiện ra lại che tiếp.
     */
    let focusedAt = 0;

    document.addEventListener("focusin", (event) => {
      const el = event.target;
      if (!el || !shell.contains(el)) return;
      if (!["INPUT", "TEXTAREA", "SELECT"].includes(el.tagName)) return;

      focusedAt = Date.now();

      setTimeout(() => {
        try {
          el.scrollIntoView({ block: "center", behavior: "smooth" });
        } catch (e) {
          /* trình duyệt cũ không nhận tham số — bỏ qua, không đáng để chặn */
        }
      }, 300);
    });

    /*
     * ─── CUỘN MÀN LÀ ĐÓNG BÀN PHÍM ───────────────────────────────────────
     *
     * Gõ xong, muốn xem lại giỏ thì phản xạ là vuốt màn. Không đóng bàn phím
     * thì nửa dưới vẫn bị che, và người dùng phải mò chạm vào một khoảng trống
     * nào đó mới thoát ra được.
     *
     * Ba cái chốt để không đóng nhầm:
     *
     *   1. Ngón bắt đầu TRONG chính ô đang gõ  → đó là kéo để chọn chữ, không
     *      phải cuộn. Đóng ở đây là cướp mất thao tác bôi đen.
     *   2. Vừa focus chưa quá 600ms            → chính cú scrollIntoView ở trên
     *      đang chạy. Không chặn thì bàn phím vừa bật đã tắt.
     *   3. Ngón phải đi hơn 24px               → chạm nhẹ và rung tay không tính.
     *
     * Chỉ đóng INPUT và TEXTAREA. Thẻ SELECT trên điện thoại mở bảng chọn của
     * hệ điều hành chứ không mở bàn phím — đóng nó là huỷ luôn lựa chọn.
     */
    let dragStartY = 0;
    let dragStartedInField = false;

    const activeTextField = () => {
      const el = document.activeElement;
      if (!el || !shell.contains(el)) return null;
      return ["INPUT", "TEXTAREA"].includes(el.tagName) ? el : null;
    };

    shell.addEventListener(
      "touchstart",
      (event) => {
        dragStartY = event.touches[0] ? event.touches[0].clientY : 0;
        const field = activeTextField();
        dragStartedInField = !!(field && (field === event.target || field.contains(event.target)));
      },
      { passive: true },
    );

    shell.addEventListener(
      "touchmove",
      (event) => {
        const field = activeTextField();
        if (!field || dragStartedInField) return;
        if (Date.now() - focusedAt < 600) return;

        const y = event.touches[0] ? event.touches[0].clientY : dragStartY;
        if (Math.abs(y - dragStartY) < 24) return;

        field.blur();
      },
      { passive: true },
    );

    /*
     * Lăn chuột — chỉ gặp khi xem thử bằng chế độ giả lập trên máy tính. Giữ
     * cho hai nơi hành xử giống nhau, khỏi test một đằng chạy một nẻo.
     */
    shell.addEventListener(
      "wheel",
      () => {
        const field = activeTextField();
        if (!field) return;
        if (Date.now() - focusedAt < 600) return;
        field.blur();
      },
      { passive: true },
    );
  },

  /* ══════════════════════════════════════════════════════════════════════
     KHỞI ĐỘNG
     ══════════════════════════════════════════════════════════════════════ */

  /**
   * Gọi từ x-init của vỏ màn, SAU init() của app.
   *
   * Không móc vào init() chung: bản này bật/tắt được, mà một hàm khởi động
   * chạy cả khi giao diện đang tắt là thứ rất khó truy khi có lỗi.
   */
  mobileFlowInit() {
    this.mobileRestoreUi();

    /*
     * MÁY BÀN: MÀN BÁN HÀNG LÀ MÀN CHÍNH.
     *
     * Trên điện thoại, mở máy lên xem doanh thu rồi mới bán là hợp lý — máy đó
     * hay dùng để đi kiểm hàng giữa kệ. Máy quầy thì ngược lại: bật lên là để
     * bán, ai muốn xem số thì vào Tổng quan ở menu.
     */
    if (document.querySelector(".pos-mobile-v2--pc") && this.mobileScreen === "tong_quan") {
      this.mobileScreen = "ban_hang";
    }
    this.mobileBindKeyboard();

    /*
     * MÁY BÀN: NẠP SẴN DANH SÁCH BÁN CHẠY.
     *
     * Lưới bên phải bày nó ngay từ lúc mở màn, lúc ô tìm còn trống — đợi tới
     * khi người dùng để ý thấy dải lọc rồi mới nạp thì nửa màn nằm trắng suốt
     * mấy giây đầu, đúng lúc người ta nhìn vào nhiều nhất.
     *
     * Khổ chạm không gọi: ở đó lưới hàng nằm trong một màn riêng (màn chọn
     * hàng), không phải thứ hiện sẵn cạnh giỏ.
     */
    if (document.querySelector(".pos-mobile-v2--pc")) {
      this.mobileTopEnsure();
    }

    // Giỏ còn hàng từ ca trước (pos-persistence khôi phục) mà lại rơi vào màn
    // tổng quan thì nhân viên không thấy nó — đưa thẳng về màn bán hàng.
    if (this.mobileScreen === "tong_quan" && this.mobileHasCart()) {
      this.mobileScreen = "ban_hang";
    }

    if (this.mobileScreen === "tong_quan") {
      this.mobileLoadStats();
    }

    /*
     * RA ĐƠN XONG THÌ VỀ MÀN BÁN HÀNG.
     *
     * Theo dõi lastOrderInfo chứ không gọi thẳng trong mobileConfirmPayment():
     * đơn còn ra được từ phím tắt, từ hộp chia tiền, từ luồng đối trừ đổi trả
     * và từ lúc xác nhận QR — năm lối vào, mà lastOrderInfo là chỗ cả năm lối
     * đều đi qua ngay sau khi lưu thành công.
     *
     * Không về thì màn "Thanh toán" ở lại với cái giỏ vừa bị dọn: nó hiện 0đ,
     * và người bán tưởng đơn chưa ra.
     */
    /*
     * ─── BẮT LÚC ĐƠN XONG HẲN ────────────────────────────────────────────
     *
     * $watch của Alpine 2 chỉ nổ khi khoá ĐƯỢC GÁN Ở GỐC dữ liệu. Bản trước
     * bắt `orderTabs` để biết giỏ đã dọn — và nó KHÔNG BAO GIỜ CHẠY:
     * clearCart() gán `tab.cart = []`, tức là gán khoá `cart` trên object tab,
     * chứ không gán `orderTabs` ở gốc. Alpine tra `watchers['cart']`, không
     * thấy, rồi bỏ qua. Không lỗi, không dấu vết — đúng kiểu bẫy của bản 2.
     *
     * Nên bắt hai khoá thật sự được gán ở gốc:
     *   lastOrderInfo    — mọi luồng lưu đơn đều gán, ngay sau khi lưu xong
     *   showReceiptModal — bật/tắt khi bill hiện ra rồi được đóng đi
     *
     * Khoá thứ hai quan trọng: người bán hay bấm "In sau" để cất bill đi, và
     * đó chính là lúc họ mong được trả về màn bán hàng.
     */
    /*
     * Kết quả tìm về thì tô lại ô đầu. Phải bắt bằng $watch chứ không đặt ngay
     * trong mobilePcSearchInput(): việc tìm có hoãn vài chục mili giây, lúc hàm
     * kia chạy xong thì danh sách vẫn là danh sách cũ.
     */
    try {
      this.mobileCartWideSeen =
        localStorage.getItem("tgs_pos_da_xem_toan_gio") === "1";
    } catch (e) {
      this.mobileCartWideSeen = false;
    }

    this.$watch("searchResults", () => this.mobilePcSyncCursor());

    this.$watch("lastOrderInfo", () => this.mobileLeaveIfOrderDone());

    // Món vừa bán phải có mặt trong danh sách bán chạy "hôm nay" — xem
    // mobileTopInvalidate().
    this.$watch("lastOrderInfo", () => this.mobileTopInvalidate());
    this.$watch("showReceiptModal", () => this.mobileLeaveIfOrderDone());
  },
};
