/**
 * TRA MÃ SỐ THUẾ → TÊN CÔNG TY, ĐỊA CHỈ.
 *
 * ── DÙNG CHUNG CHO HAI MÀN ──────────────────────────────────────────────────
 * Cùng một form "Khách xuất hoá đơn" xuất hiện ở hai chỗ, hai component Alpine
 * khác nhau:
 *
 *   • Màn BÁN HÀNG   — modal xác nhận trước khi gửi thuế
 *                      (pos-layout-tailwind.php → `viettelItemReview.customerForm`)
 *   • Trang DS GỬI THUẾ — pos-viettel-tax.php → `itemReview.customerForm`
 *
 * Viết hai bản là hai lần sửa mỗi khi đổi nguồn hay đổi luật. Nên gom vào đây,
 * mỗi màn chỉ khai `_taxForm()` trỏ đúng vào form của mình.
 *
 * ── NGUỒN ───────────────────────────────────────────────────────────────────
 * api.vietqr.io — dữ liệu tổng hợp từ Trang thông tin điện tử của Tổng cục Thuế
 * (gdt.gov.vn), chính API tự khai trong `metadata.source`.
 *
 * Mã trả về (đo thật):  00 thành công · 51 không tồn tại · 52 sai định dạng
 *
 * ── HAI ĐƯỜNG GỌI ───────────────────────────────────────────────────────────
 *   1. Qua máy chủ (`tgs_pos_lookup_tax_code`) — có cache dùng chung toàn
 *      multisite, nên MST tra rồi thì shop khác không tốn request nữa.
 *   2. Máy chủ gọi hụt (chặn đường ra, hoặc chạm trần — API chỉ cho 2 request)
 *      → gọi THẲNG từ trình duyệt. Mỗi shop một IP nên né được trần, và không
 *      phụ thuộc đường ra của máy chủ. Kết quả gửi ngược về máy chủ cache lại.
 *
 * ── TRA RA RỒI THÌ KHOÁ, KHÔNG CHO SỬA ──────────────────────────────────────
 * Yêu cầu của kế toán: mã số thuế tra ra doanh nghiệp thì Tên công ty và Địa
 * chỉ là thông tin CỦA TỔNG CỤC THUẾ, shop không được gõ đè. Gõ sai một chữ là
 * hoá đơn sai tên/địa chỉ bên mua, mà phát hành xong thì phải làm hoá đơn thay
 * thế mới sửa được. Gõ nhầm mã thì gõ lại mã — thông tin tự lấy về theo mã mới.
 * Xem taxLockedFields().
 *
 * Xem functions/ajax/class-tgs-pos-ajax-tax-lookup.php
 */
window.posTaxLookupMethods = {
  /**
   * Form đang cần điền. MỖI MÀN PHẢI KHAI LẠI hàm này.
   *
   * Mặc định trỏ vào modal của màn bán hàng vì đó là chỗ dùng nhiều nhất; trang
   * DS Gửi Thuế khai đè trỏ sang `itemReview.customerForm`.
   */
  _taxForm() {
    return this.viettelItemReview?.customerForm || null;
  },

  /** Nơi lấy ajaxUrl + nonce. Màn nào có getter riêng thì khai đè. */
  _taxAjax() {
    return {
      url: window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
      nonce: window.posTailwindConfig?.nonce || "",
    };
  },

  emptyTaxLookup() {
    return {
      loading: false,
      queried: "",
      found: false,
      error: "",
      warning: "",
      fromCache: false,
      info: null,
    };
  },

  /** Chỉ giữ chữ số. MST hay được gõ kèm dấu gạch: 0106933743-001 */
  _taxDigits(value) {
    return String(value || "").replace(/\D/g, "");
  },

  /**
   * Kiểm định dạng TRƯỚC khi gọi mạng.
   *
   *   10 số — doanh nghiệp (hoặc cá nhân có MST theo cách cũ)
   *   12 số — căn cước công dân, dùng thay MST từ 01/7/2025
   *   13 số — chi nhánh
   *
   * Sai định dạng thì báo ngay, đừng tốn một lượt request để API trả về đúng
   * câu đó. Bộ số này phải khớp với normalize() bên PHP — lệch một dạng là
   * người bán bị chặn ở lớp này rồi không bao giờ tới được lớp kia.
   */
  _taxFormatError(digits) {
    if (!digits) return "";
    if (digits.length !== 10 && digits.length !== 12 && digits.length !== 13) {
      return "Mã số thuế phải có 10 số, 12 số nếu là căn cước công dân, hoặc 13 số nếu là chi nhánh.";
    }
    return "";
  },

  /**
   * NHỮNG Ô BẮT BUỘC THEO TỪNG LOẠI MÃ SỐ THUẾ.
   *
   * Gọi ngay trước khi gửi cơ quan thuế. Trả về chuỗi rỗng = qua được.
   *
   * ── VÌ SAO MỖI LOẠI MÃ ĐÒI MỘT Ô KHÁC NHAU ──────────────────────────────
   *
   * DOANH NGHIỆP (10 hoặc 13 số) ⇒ bắt buộc ĐỊA CHỈ.
   *   Hoá đơn GTGT bán cho tổ chức phải ghi địa chỉ đơn vị mua — thiếu là hoá
   *   đơn không hợp lệ, mà phát hành xong thì không thu hồi được, phải làm
   *   điều chỉnh. Bình thường tra mã là địa chỉ tự điền; ô này trống nghĩa là
   *   tra không ra hoặc nhân viên xoá đi.
   *
   * CÁ NHÂN (12 số căn cước) ⇒ bắt buộc EMAIL.
   *   Khách cá nhân không có địa chỉ đơn vị để ghi, và cũng không tra được tên
   *   từ bất kỳ nguồn nào. Thứ họ cần là NHẬN ĐƯỢC hoá đơn — mà đường duy nhất
   *   là email. Gửi thuế xong hệ thống tự đính kèm PDF gửi tới đúng ô này; bỏ
   *   trống là hoá đơn phát hành rồi nằm lại trong hệ thống, khách không có gì
   *   trong tay.
   *
   * CHƯA NHẬP MÃ SỐ THUẾ ⇒ không đòi gì.
   *   Khách lẻ không lấy hoá đơn theo mã là trường hợp thường gặp nhất; bắt họ
   *   điền địa chỉ hay email là chặn đúng luồng bán nhanh.
   *
   * ── VÌ SAO TRẢ VỀ CẢ TÊN Ô, KHÔNG CHỈ CÂU CHỮ ───────────────────────────
   *
   * Câu báo lỗi trước đây chỉ hiện ở khối đỏ cuối cột trái — dưới cả danh sách
   * mặt hàng, nhiều đơn phải cuộn mới thấy. Nhân viên bấm Enter, màn hình
   * "không phản ứng gì", thế là bấm tiếp. Có tên ô thì giao diện tô đỏ đúng ô
   * đang thiếu và dán câu báo ngay dưới nó — nhìn là thấy phải điền vào đâu.
   *
   * @return {{field: string, message: string}} field rỗng = qua được
   */
  taxBuyerRequirement() {
    const ok = { field: "", message: "" };
    const form = this._taxForm();
    if (!form) return ok;

    const digits = this._taxDigits(form.tax_code);
    if (!digits) return ok;

    const formatError = this._taxFormatError(digits);
    if (formatError) return { field: "tax_code", message: formatError };

    const email = String(form.email || "").trim();
    const emailOk = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);

    /*
     * ── TÊN KHÁCH HÀNG: KHÔNG ĐƯỢC BỎ TRỐNG KHI CÓ MÃ SỐ THUẾ ──────────
     *
     * Ô này đổ dòng "Họ tên người mua" của hoá đơn. Bỏ trống thì màn xem
     * trước lặng lẽ rơi về tên khách lưu trong đơn
     * (`customerForm.customer_name || customer.name`) — nhân viên nhìn thấy
     * một cái tên trên bản xem trước dù ô nhập trắng trơn, tưởng đã điền
     * xong. Lúc gửi thì `customer_override` không mang tên nào lên, hoá đơn
     * ăn theo tên cũ trong sổ, có khi là tên của người khác.
     *
     * Xét TRƯỚC ô Địa chỉ để nhân viên đi từ trên xuống đúng thứ tự ô trên
     * form, không phải nhảy cóc xuống rồi lại bị đẩy ngược lên.
     *
     */
    const buyerName = String(form.customer_name || "").trim();

    if (!buyerName) {
      return {
        field: "customer_name",
        message:
          "Đã nhập mã số thuế — phải nhập Tên khách hàng để ghi vào dòng Họ tên người mua trên hoá đơn.",
      };
    }

    /*
     * ── CÓ MÃ SỐ THUẾ THÌ KHÔNG ĐƯỢC ĐỂ NHÃN KHÁCH LẺ ─────────────────
     *
     * "Khách lẻ" là NHÃN NỘI BỘ, không phải tên người. Để nguyên thì hoá
     * đơn ra "Họ tên người mua: Bán cho người tiêu dùng" trong khi "Tên đơn
     * vị" lại là một công ty có mã số thuế — hai dòng nói hai chuyện khác
     * nhau trên cùng một tờ hoá đơn. Đã bán cho đơn vị thì phải có tên
     * người mua hàng cụ thể.
     *
     * Dùng chung tgsIsPlaceholderBuyerName() với chỗ dựng hoá đơn, để cái
     * bị chặn ở đây đúng bằng cái sẽ bị đổi thành "Bán cho người tiêu
     * dùng" lúc gửi — lệch nhau là chặn oan hoặc lọt lưới.
     */
    if (
      typeof window.tgsIsPlaceholderBuyerName === "function"
      && window.tgsIsPlaceholderBuyerName(buyerName)
    ) {
      return {
        field: "customer_name",
        message:
          'Đã nhập mã số thuế — không được để "' + buyerName
          + '". Nhập TÊN NGƯỜI MUA HÀNG cụ thể, vì hoá đơn bán cho đơn vị không được ghi "Bán cho người tiêu dùng".',
      };
    }

    /*
     * ── ĐỊA CHỈ: BẮT BUỘC VỚI MỌI LOẠI MÃ ──────────────────────────────
     *
     * Trước chỉ đòi với mã doanh nghiệp. Nay đòi cả mã cá nhân: đã xuất hoá
     * đơn theo mã số thuế thì dòng "Địa chỉ" trên hoá đơn không được để trống,
     * dù người mua là tổ chức hay cá nhân.
     *
     * Xét TRƯỚC nhánh email để người bán nhận đúng một việc phải làm mỗi lần —
     * báo thiếu email trước rồi lần sau lại báo thiếu địa chỉ là bắt họ quay
     * lại hai lượt.
     */
    if (!String(form.address || "").trim()) {
      return {
        field: "address",
        message: "Đã nhập mã số thuế — phải nhập Địa chỉ để ghi lên hoá đơn.",
      };
    }

    // ── Cá nhân: email là đường giao hoá đơn duy nhất ──────────────────
    if (digits.length === 12) {
      if (!email) {
        return {
          field: "email",
          message:
            "Mã căn cước cá nhân — phải nhập Email để hệ thống gửi hoá đơn cho khách.",
        };
      }
      if (!emailOk) {
        return {
          field: "email",
          message:
            "Email chưa đúng định dạng — hoá đơn sẽ không gửi tới được khách.",
        };
      }
      return ok;
    }

    /*
     * Email của doanh nghiệp KHÔNG bắt buộc, nhưng đã gõ thì phải đúng.
     *
     * Gõ sai một ký tự thì hoá đơn vẫn phát hành, hệ thống vẫn báo gửi mail, mà
     * thư rơi vào hư không — không ai biết cho tới lúc kế toán bên mua gọi đòi.
     * Chặn ở đây rẻ hơn nhiều so với đi tìm sau.
     */
    if (email && !emailOk) {
      return {
        field: "email",
        message: "Email chưa đúng định dạng — sửa lại hoặc xoá trống.",
      };
    }

    return ok;
  },

  /**
   * Ô báo đỏ đang nằm ở đâu — hai màn cất state ở hai chỗ khác nhau.
   *
   * Trả về chính object review đang dùng để chỗ gọi ghi thẳng vào. Alpine 2
   * theo dõi được vì đây vẫn là object trong data, không phải bản sao.
   */
  _taxReviewState() {
    return this.viettelItemReview || this.itemReview || null;
  },

  /**
   * Gõ vào ô đang đỏ ⇒ tắt đỏ ngay.
   *
   * Nhân viên vừa gõ chữ đầu tiên vào ô Địa chỉ mà câu "phải nhập Địa chỉ" vẫn
   * nằm đỏ ngay dưới thì họ không biết mình đã sửa đúng chưa, dễ gõ xong lại
   * đi đọc lại từ đầu. Chỉ tắt đúng ô đang được gõ — ô khác còn thiếu thì vẫn
   * phải đỏ, và bấm gửi lần nữa sẽ báo tiếp ô đó.
   */
  clearTaxBuyerFieldError(field) {
    const review = this._taxReviewState();
    if (!review || review.messageField !== field) return;

    review.messageField = "";
    review.message = "";
  },

  /**
   * Đưa con trỏ vào đúng ô còn thiếu.
   *
   * Báo đỏ mà con trỏ vẫn nằm chỗ khác thì nhân viên phải rời tay khỏi bàn
   * phím đi tìm ô — mà màn này cả quy trình chạy bằng Enter. Ô nằm trong khối
   * gập nên phải đợi Alpine mở khối xong mới focus được, do đó có setTimeout.
   *
   * Chỉ tìm trong modal đang mở (`[data-tax-buyer-form]`) — hai màn cùng đặt
   * tên ô giống nhau, quét cả trang là bắt nhầm ô của màn đang ẩn.
   */
  _focusTaxBuyerField(field) {
    if (!field) return;

    setTimeout(() => {
      const forms = document.querySelectorAll("[data-tax-buyer-form]");
      for (let i = forms.length - 1; i >= 0; i--) {
        const el = forms[i].querySelector('[data-tax-field="' + field + '"]');
        if (el && el.offsetParent !== null) {
          el.scrollIntoView({ block: "center" });
          el.focus();
          return;
        }
      }
    }, 60);
  },

  /** Giữ nguyên cho chỗ chỉ cần câu chữ. */
  taxBuyerRequirementError() {
    return this.taxBuyerRequirement().message;
  },

  /**
   * Ô nào đang thiếu — dùng để tô đỏ đúng ô trên giao diện.
   *
   * KHÔNG gọi hàm này để hiện báo đỏ ngay lúc gõ: nhân viên vừa gõ xong mã số
   * thuế mà ô Địa chỉ đã đỏ lên trước khi tra cứu kịp điền là báo oan. Giao
   * diện chỉ tô đỏ sau khi đã bấm gửi (xem `messageField`); hàm này để giao
   * diện nói TRƯỚC bằng chữ xám "bắt buộc", không phải để đỏ trước.
   */
  taxRequiredFields() {
    const form = this._taxForm();
    const digits = this._taxDigits(form ? form.tax_code : "");
    if (!digits) return {};

    return {
      // Dòng "Họ tên người mua" trên hoá đơn — bỏ trống là hoá đơn ăn theo tên
      // cũ trong sổ mà không ai biết.
      customer_name: true,
      address: true,
      // Cá nhân dùng căn cước: email là đường duy nhất nhận hoá đơn.
      email: digits.length === 12,
    };
  },

  /**
   * NHỮNG Ô ĐANG BỊ KHOÁ VÌ LẤY TỪ MÃ SỐ THUẾ.
   *
   * ── VÌ SAO PHẢI KHOÁ ────────────────────────────────────────────────────
   *
   * Tên công ty và Địa chỉ trên hoá đơn GTGT phải đúng y như đăng ký thuế của
   * bên mua. Tra mã xong mà vẫn cho gõ đè thì chỉ cần một lần sửa vội —
   * viết tắt tên công ty, bỏ bớt "Phường", thêm dấu phẩy — là hoá đơn ra sai
   * thông tin đơn vị. Phát hành rồi thì không sửa được nữa, phải lập hoá đơn
   * thay thế. Khoá ở đây rẻ hơn nhiều so với đi thay thế sau.
   *
   * Gõ nhầm mã số thuế thì SỬA MÃ SỐ THUẾ — tra lại là thông tin tự thay theo
   * mã mới (xem _applyTaxResult). Đó là đường sửa duy nhất, và cũng là đường
   * đúng.
   *
   * ── KHOÁ TỪNG Ô, KHÔNG KHOÁ CẢ CỤM ──────────────────────────────────────
   *
   * Chỉ khoá ô THẬT SỰ có dữ liệu trả về. Có mã tra ra tên công ty nhưng
   * không có địa chỉ; khoá cả cụm thì nhân viên kẹt cứng — ô Địa chỉ vừa
   * trống, vừa bắt buộc, vừa không gõ được.
   *
   * Mã căn cước cá nhân (12 số) không tra ra gì ⇒ không khoá ô nào, nhân viên
   * tự gõ như trước.
   *
   * @return {{company_name?: boolean, address?: boolean}}
   */
  taxLockedFields() {
    const lookup = this.taxLookup;
    if (!lookup || !lookup.found || lookup.error) return {};

    const info = lookup.info || {};

    return {
      company_name: !!String(info.company_name || "").trim(),
      address: !!String(info.address || "").trim(),
    };
  },

  /**
   * Dòng "Họ tên người mua" cho BẢN XEM TRƯỚC.
   *
   * ── VÌ SAO KHÔNG ĐỂ BẢN XEM TRƯỚC TỰ DỰNG NỮA ───────────────────────────
   *
   * Nó vốn viết thẳng trong template:
   *
   *     tgsBuyerDisplayName(customerForm.customer_name || customer.name, …)
   *
   * Cái `||` đó là một cửa hậu: ô Tên khách hàng để trống thì bản xem trước
   * lặng lẽ lấy tên khách lưu trong đơn, nên nhân viên nhìn thấy một cái tên
   * dù ô nhập trắng trơn.
   *
   * Nay đơn có mã số thuế mà tên còn là nhãn nội bộ ("Khách lẻ") thì hoá đơn
   * BỊ CHẶN — cả ở màn này lẫn ở máy chủ. Bản xem trước mà vẫn hiện "Bán cho
   * người tiêu dùng" thì nhân viên bấm gửi, bị chặn, rồi nhìn lên thấy dòng
   * đó vẫn đẹp đẽ và không hiểu mình sai ở đâu. Nói thẳng "chưa nhập" ngay
   * trên tờ hoá đơn mẫu là ngắn nhất.
   *
   * Đơn KHÔNG có mã số thuế thì giữ nguyên luật cũ: khách lẻ vẫn ra
   * "Bán cho người tiêu dùng", đó là cách kê khai đúng.
   */
  taxPreviewBuyerName() {
    const form = this._taxForm() || {};
    const review = this._taxReviewState() || {};
    const cust = review.customer || {};

    const taxCode = String(form.tax_code || cust.tax_code || "").trim();
    const name =
      String(form.customer_name || "").trim() || String(cust.name || "").trim();

    const isPlaceholder =
      typeof window.tgsIsPlaceholderBuyerName === "function"
        ? window.tgsIsPlaceholderBuyerName(name)
        : name === "";

    if (taxCode !== "" && isPlaceholder) {
      return "⚠ Chưa nhập tên người mua";
    }

    return typeof window.tgsBuyerDisplayName === "function"
      ? window.tgsBuyerDisplayName(name, taxCode)
      : name;
  },

  /** Có ô nào đang bị khoá không — để hiện dòng nhắc "sửa bằng cách gõ lại mã". */
  taxHasLockedField() {
    const locked = this.taxLockedFields();

    return !!(locked.company_name || locked.address);
  },

  /**
   * Điền một ô theo kết quả tra cứu.
   *
   * ĐỔI MÃ SỐ THUẾ ⇒ GHI ĐÈ. Tên công ty và địa chỉ THUỘC VỀ mã số thuế — gõ
   * mã khác mà vẫn giữ thông tin của mã cũ thì hoá đơn ra sai đơn vị. Đây từng
   * là lỗi thật: tra mã thứ hai, dòng xanh báo đúng tên công ty mới nhưng ô
   * Tên công ty vẫn nằm nguyên tên của mã trước.
   *
   * Nhân viên sửa tay xong mà không tra lại thì không ai đụng vào — vì
   * lookupTaxCode() thoát sớm khi mã không đổi.
   */
  _fillTaxField(field, value) {
    const form = this._taxForm();
    const text = String(value || "").trim();
    if (!form || !text) return;

    form[field] = text;
  },

  /**
   * Gọi khi rời ô nhập, bấm Enter, hoặc bấm nút Tra cứu.
   *
   * @param {boolean} [force] Bấm nút ⇒ true: tra lại kể cả mã không đổi.
   */
  async lookupTaxCode(force) {
    const form = this._taxForm();
    if (!form) return;

    const digits = this._taxDigits(form.tax_code);

    if (!digits) {
      this.taxLookup = this.emptyTaxLookup();
      return;
    }

    const formatError = this._taxFormatError(digits);
    if (formatError) {
      this.taxLookup = { ...this.emptyTaxLookup(), queried: digits, error: formatError };
      return;
    }

    /*
     * Rời ô mà mã không đổi thì thôi — nhân viên có thể vừa sửa tay ô địa chỉ,
     * tra lại là xoá mất công sức của họ.
     *
     * Nhưng BẤM NÚT thì luôn tra lại: bấm là hành động chủ động, ý muốn rõ ràng
     * là "lấy lại thông tin từ Tổng cục Thuế".
     */
    if (!force && this.taxLookup.queried === digits && !this.taxLookup.error) return;

    this.taxLookup = { ...this.emptyTaxLookup(), loading: true, queried: digits };

    const ajax = this._taxAjax();

    try {
      const body = new FormData();
      body.append("action", "tgs_pos_lookup_tax_code");
      body.append("nonce", ajax.nonce);
      body.append("tax_code", digits);

      const res = await fetch(ajax.url, { method: "POST", body });
      const json = await res.json();

      /*
       * Mã cá nhân (căn cước): nhận nhưng không tra được tên đơn vị.
       *
       * Phải chặn TRƯỚC _applyTaxResult(): hàm đó ghi đè ô Tên công ty và Địa
       * chỉ theo kết quả tra — mà kết quả ở đây rỗng, nên nó sẽ XOÁ TRẮNG những
       * gì nhân viên vừa gõ tay. Nhánh này chỉ hiện một dòng nhắc, không đụng
       * vào ô nào.
       */
      if (json?.success && json.data && json.data.personal) {
        this.taxLookup = {
          ...this.emptyTaxLookup(),
          queried: digits,
          warning: json.data.message || "Mã căn cước cá nhân — không tra được tên đơn vị.",
        };
        return;
      }

      if (json?.success) {
        this._applyTaxResult(json.data);
        return;
      }

      // Máy chủ không gọi ra được → tự gọi từ trình duyệt
      if (json?.data?.code === "upstream_unavailable") {
        await this._lookupTaxFromBrowser(digits, json.data.lookup || digits.slice(0, 10));
        return;
      }

      this.taxLookup = {
        ...this.emptyTaxLookup(),
        queried: digits,
        error: json?.data?.message || "Không tra được mã số thuế.",
      };
    } catch (err) {
      /*
       * Mạng hỏng cũng KHÔNG được cắt 10 số đầu của mã căn cước đem tra.
       *
       * Đây là cái bẫy: đường lui này nhận `digits.slice(0, 10)`, mà 10 số đầu
       * của một CCCD vẫn là dãy số hợp lệ — API trả về một doanh nghiệp có
       * thật nhưng xa lạ, rồi hệ thống tự điền tên và địa chỉ công ty đó vào
       * hoá đơn của khách. Máy chủ đã chặn ở normalize(); nhánh này chạy khi
       * chưa gọi tới được máy chủ nên phải tự chặn lấy.
       */
      if (digits.length === 12) {
        this.taxLookup = {
          ...this.emptyTaxLookup(),
          queried: digits,
          warning: "Mã căn cước cá nhân — không tra được tên đơn vị. Nhập tên khách bằng tay.",
        };
        return;
      }

      await this._lookupTaxFromBrowser(digits, digits.slice(0, 10));
    }
  },

  /**
   * Đường lui: trình duyệt gọi thẳng api.vietqr.io (API mở CORS).
   *
   * Lấy được thì gửi về máy chủ cache — shop sau tra cùng mã đó khỏi ra mạng.
   */
  async _lookupTaxFromBrowser(digits, lookup) {
    const ajax = this._taxAjax();

    try {
      const res = await fetch(
        "https://api.vietqr.io/v2/business/" + encodeURIComponent(lookup),
        { headers: { Accept: "application/json" } },
      );
      const json = await res.json();

      if (json?.code !== "00" || !json?.data) {
        this.taxLookup = {
          ...this.emptyTaxLookup(),
          queried: digits,
          error: json?.code === "51"
            ? "Mã số thuế không tồn tại."
            : "Mã số thuế không hợp lệ.",
        };
        return;
      }

      const status = String(json.data.status || "");
      this._applyTaxResult({
        found: true,
        tax_code: digits,
        company_name: String(json.data.name || ""),
        address: String(json.data.address || ""),
        status,
        is_active: status === "" || status.toLowerCase().indexOf("đang hoạt động") !== -1,
        from_cache: false,
      });

      // Gửi về máy chủ cache. Hỏng cũng kệ — người dùng đã có kết quả rồi.
      const cacheBody = new FormData();
      cacheBody.append("action", "tgs_pos_cache_tax_code");
      cacheBody.append("nonce", ajax.nonce);
      cacheBody.append("tax_code", digits);
      cacheBody.append("payload", JSON.stringify(json));
      fetch(ajax.url, { method: "POST", body: cacheBody }).catch(() => {});
    } catch (err) {
      this.taxLookup = {
        ...this.emptyTaxLookup(),
        queried: digits,
        error: "Không kết nối được dịch vụ tra cứu mã số thuế.",
      };
    }
  },

  _applyTaxResult(data) {
    const form = this._taxForm();

    this.taxLookup = {
      ...this.emptyTaxLookup(),
      queried: this._taxDigits(data.tax_code || (form && form.tax_code)),
      found: true,
      info: data,
      fromCache: !!data.from_cache,
      /*
       * Doanh nghiệp đã đóng mã số thuế vẫn tra ra và vẫn cho điền, nhưng phải
       * báo TRƯỚC khi bấm gửi, không phải sau.
       */
      warning: data.is_active === false
        ? "Đơn vị này đang ở trạng thái: " + (data.status || "không hoạt động")
        : "",
    };

    // Thuộc về mã số thuế ⇒ tra là thay, không hỏi
    this._fillTaxField("company_name", data.company_name);
    this._fillTaxField("address", data.address);

    /*
     * KHÔNG chép tên công ty sang ô TÊN KHÁCH HÀNG.
     *
     * Tên công ty đã nằm ở dòng "Tên đơn vị" của hoá đơn rồi; chép thêm sang
     * dòng "Họ tên người mua" là sai cách kê khai. Bản trước có tự điền, và
     * đẻ ra lỗi lệch: tra mã A rồi tra mã B thì dòng người mua kẹt lại tên
     * công ty A trong khi tên đơn vị đã là B.
     *
     * NHƯNG nhãn khách lẻ thì phải DỌN ĐI.
     *
     * Tra ra doanh nghiệp nghĩa là đơn này bán cho tổ chức, mà bán cho tổ
     * chức thì "Khách lẻ" không còn là câu trả lời hợp lệ — taxBuyerRequirement()
     * sẽ chặn nó ở bước gửi. Để nguyên thì nhân viên phải tự bôi đen xoá đi
     * rồi mới gõ được (trên điện thoại là cả một thao tác); xoá sẵn thì họ gõ
     * thẳng vào ô trống, và nhãn đỏ "BẮT BUỘC" nói rõ vì sao ô lại trống.
     *
     * Chỉ xoá NHÃN, không đụng tên thật ai đã gõ.
     */
    if (
      form
      && typeof window.tgsIsPlaceholderBuyerName === "function"
      && window.tgsIsPlaceholderBuyerName(form.customer_name)
    ) {
      form.customer_name = "";
    }
  },
};
