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
 * ── ĐIỀN XONG VẪN SỬA ĐƯỢC ──────────────────────────────────────────────────
 * Chỉ ghi đè ô còn TRỐNG, hoặc ô do chính lần tra trước điền vào. Nhân viên đã
 * sửa tay thì không đụng — họ sửa là có lý do.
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
      // Nhớ ô nào do tra cứu điền, để lần sau còn biết cái nào được phép đè
      filled: {},
    };
  },

  /** Chỉ giữ chữ số. MST hay được gõ kèm dấu gạch: 0106933743-001 */
  _taxDigits(value) {
    return String(value || "").replace(/\D/g, "");
  },

  /**
   * Kiểm định dạng TRƯỚC khi gọi mạng.
   *
   * 10 số = doanh nghiệp, 13 số = chi nhánh. Sai định dạng thì báo ngay, đừng
   * tốn một lượt request để API trả về đúng câu đó.
   */
  _taxFormatError(digits) {
    if (!digits) return "";
    if (digits.length !== 10 && digits.length !== 13) {
      return "Mã số thuế phải có 10 số, hoặc 13 số nếu là chi nhánh.";
    }
    return "";
  },

  /** Ô đang trống, hoặc chính lần tra trước điền vào → được phép ghi đè. */
  _canFillTaxField(field) {
    const form = this._taxForm();
    if (!form) return false;

    const current = String(form[field] || "").trim();
    if (current === "") return true;
    return current === String(this.taxLookup.filled[field] || "");
  },

  _fillTaxField(field, value) {
    const text = String(value || "").trim();
    if (!text || !this._canFillTaxField(field)) return;

    this._taxForm()[field] = text;
    this.taxLookup.filled[field] = text;
  },

  /** Gọi khi rời ô nhập, bấm Enter, hoặc bấm nút Tra cứu. */
  async lookupTaxCode() {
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

    // Vừa tra đúng mã này rồi thì thôi
    if (this.taxLookup.queried === digits && !this.taxLookup.error) return;

    this.taxLookup = { ...this.emptyTaxLookup(), loading: true, queried: digits };

    const ajax = this._taxAjax();

    try {
      const body = new FormData();
      body.append("action", "tgs_pos_lookup_tax_code");
      body.append("nonce", ajax.nonce);
      body.append("tax_code", digits);

      const res = await fetch(ajax.url, { method: "POST", body });
      const json = await res.json();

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

    this._fillTaxField("company_name", data.company_name);
    this._fillTaxField("address", data.address);

    /*
     * Chưa có tên khách thì lấy tạm tên công ty. Không đè nếu đã có —
     * "Nguyễn Văn Thủy" là người đi mua, tên công ty là đơn vị xuất hoá đơn;
     * hai thứ khác nhau và hoá đơn cần cả hai.
     */
    this._fillTaxField("customer_name", data.company_name);
  },
};
