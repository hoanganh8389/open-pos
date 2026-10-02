/**
 * POS Customer Module - Customer search, CRUD, phone validation
 */
window.posCustomerMethods = {
  /**
   * Mask khi user gõ: chỉ giữ chữ số, tự chèn '/' thành dd/mm/yyyy.
   * Ví dụ: gõ "04082025" → "04/08/2025".
   */
  maskBabyBirthdateInput(value) {
    this.babyBirthdateError = "";
    const digits = String(value || "").replace(/\D/g, "").slice(0, 8);
    if (digits.length > 4) {
      return digits.slice(0, 2) + "/" + digits.slice(2, 4) + "/" + digits.slice(4);
    }
    if (digits.length > 2) {
      return digits.slice(0, 2) + "/" + digits.slice(2);
    }
    return digits;
  },

  /**
   * Backend trả về YYYY-MM-DD → hiển thị dd/mm/yyyy.
   */
  formatBabyBirthdateForDisplay(value) {
    const raw = String(value || "").trim();
    const m = raw.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!m) return "";
    return `${m[3]}/${m[2]}/${m[1]}`;
  },

  /**
   * Trả về nhãn "X năm Y tháng" từ ngày sinh của bé.
   * Chấp nhận cả dd/mm/yyyy và YYYY-MM-DD. Trả "" nếu không hợp lệ.
   */
  getBabyAgeLabel(value) {
    const raw = String(value || "").trim();
    if (!raw) return "";
    let day, month, year;
    let m = raw.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
    if (m) {
      day = parseInt(m[1], 10);
      month = parseInt(m[2], 10);
      year = parseInt(m[3], 10);
    } else if ((m = raw.match(/^(\d{4})-(\d{2})-(\d{2})/))) {
      year = parseInt(m[1], 10);
      month = parseInt(m[2], 10);
      day = parseInt(m[3], 10);
    } else {
      return "";
    }
    const birth = new Date(year, month - 1, day);
    if (
      birth.getFullYear() !== year ||
      birth.getMonth() !== month - 1 ||
      birth.getDate() !== day
    ) {
      return "";
    }
    const now = new Date();
    if (birth.getTime() > now.getTime()) return "";
    let years = now.getFullYear() - birth.getFullYear();
    let months = now.getMonth() - birth.getMonth();
    let days = now.getDate() - birth.getDate();
    if (days < 0) months -= 1;
    if (months < 0) {
      years -= 1;
      months += 12;
    }
    if (years <= 0 && months <= 0) {
      const diffDays = Math.max(
        0,
        Math.floor((now.getTime() - birth.getTime()) / 86400000),
      );
      return `${diffDays} ngày tuổi`;
    }
    if (years <= 0) return `${months} tháng tuổi`;
    if (months <= 0) return `${years} năm tuổi`;
    return `${years} năm ${months} tháng tuổi`;
  },

  /**
   * dd/mm/yyyy → YYYY-MM-DD (để gửi backend / set vào native picker).
   * Trả { value, error } - rỗng có nghĩa optional, không lỗi.
   */
  parseBabyBirthdateForBackend(value) {
    const raw = String(value || "").trim();
    if (!raw) return { value: "", error: "" };
    const m = raw.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
    if (!m) return { value: "", error: "Ngày sinh phải theo dd/mm/yyyy" };
    const day = parseInt(m[1], 10);
    const month = parseInt(m[2], 10);
    const year = parseInt(m[3], 10);
    const d = new Date(year, month - 1, day);
    if (
      d.getFullYear() !== year ||
      d.getMonth() !== month - 1 ||
      d.getDate() !== day
    ) {
      return { value: "", error: "Ngày sinh không tồn tại" };
    }
    if (d.getTime() > Date.now()) {
      return { value: "", error: "Ngày sinh không được trong tương lai" };
    }
    return { value: `${m[3]}-${m[2]}-${m[1]}`, error: "" };
  },

  /**
   * Mở native date picker ẩn để chọn bằng lịch; sync ngược về ô text dd/mm/yyyy.
   */
  openBabyBirthdatePicker() {
    const picker = this.$refs?.babyBirthdatePicker;
    if (!picker) return;
    const parsed = this.parseBabyBirthdateForBackend(this.newCustomer.baby_birthdate);
    if (parsed.value) picker.value = parsed.value;
    if (typeof picker.showPicker === "function") {
      try {
        picker.showPicker();
        return;
      } catch (e) {}
    }
    picker.focus();
    picker.click();
  },

  onBabyBirthdatePickerChange(event) {
    const iso = String(event?.target?.value || "").trim();
    if (!iso) return;
    this.newCustomer.baby_birthdate = this.formatBabyBirthdateForDisplay(iso);
    this.babyBirthdateError = "";
  },

  createGuestCustomer() {
    return {
      id: "guest",
      name: "Khách lẻ",
      phone: "",
      address: "",
      email: "",
      note: "",
      baby_birthdate: "",
      user_login: "",
      tgs_person_id: "",
      is_guest: true,
    };
  },

  isGuestCustomer(customer = null) {
    if (!customer) return true;

    const customerId = String(customer.id || "").trim();
    const customerName = String(
      customer.name || customer.local_ledger_person_name || "",
    ).trim();

    return (
      customer.is_guest === true ||
      customerId === "guest" ||
      (customerName === "Khách lẻ" &&
        !customer.phone &&
        !customer.email &&
        !customer.tgs_person_id)
    );
  },

  hasIdentifiedCustomer() {
    return (
      !!this.selectedCustomer &&
      !this.isGuestCustomer(this.selectedCustomer) &&
      !!(
        this.selectedCustomer.phone ||
        this.selectedCustomer.tgs_person_id ||
        this.selectedCustomer.id
      )
    );
  },

  /** Chỉ giữ chữ số; 84xxxxxxxxx (11 số, dạng +84) → 0xxxxxxxxx. Rỗng giữ rỗng. */
  cleanPhone(phone) {
    let d = String(phone == null ? "" : phone).replace(/\D+/g, "");
    if (d.length === 11 && d.indexOf("84") === 0) d = "0" + d.slice(2);
    return d;
  },

  normalizeCustomer(customer = null) {
    if (!customer) {
      return this.createGuestCustomer();
    }

    const rawId = customer.id || customer.local_ledger_person_id || "";
    const normalizedId = String(rawId).startsWith("tgs_")
      ? String(rawId).replace(/^tgs_/, "")
      : rawId;
    const rawPersonId =
      customer.tgs_person_id || customer.local_ledger_person_id || normalizedId;
    const normalizedPersonId = String(rawPersonId).startsWith("tgs_")
      ? String(rawPersonId).replace(/^tgs_/, "")
      : rawPersonId;

    const normalized = {
      ...customer,
      id: normalizedId,
      name:
        customer.name || customer.local_ledger_person_name || "Khách hàng",
      // SĐT sạch: chỉ chữ số, +84 → 0 (hồ sơ lỡ lưu "'0367…" thì chọn vào vẫn ra số chuẩn).
      phone: this.cleanPhone(customer.phone || customer.local_ledger_person_phone || ""),
      address:
        customer.address || customer.local_ledger_person_address || "",
      email: customer.email || customer.local_ledger_person_email || "",
      // Mã KH (KHCODE HTsoft) — cột quan trọng để đẩy hoá đơn đúng khách.
      code: customer.code || customer.local_ledger_person_code || "",
      htsoft_khid: customer.htsoft_khid || "",
      tax_code: customer.tax_code || customer.local_ledger_person_tax_code || "",
      note: customer.note || customer.local_ledger_person_note || "",
      baby_birthdate: this.formatBabyBirthdateForDisplay(
        customer.baby_birthdate ||
          customer.local_ledger_person_baby_birthdate ||
          "",
      ),
      user_login: customer.user_login || customer.local_ledger_person_code || "",
      tgs_person_id: normalizedPersonId,
    };

    if (this.isGuestCustomer(normalized)) {
      return this.createGuestCustomer();
    }

    normalized.is_guest = false;
    return normalized;
  },

  getCustomerSearchLabel(customer = null) {
    const normalized = this.normalizeCustomer(customer);
    if (this.isGuestCustomer(normalized)) {
      return "";
    }

    return [normalized.name || "Khách hàng", normalized.phone]
      .filter(Boolean)
      .join(" - ");
  },

  ensureCustomerState() {
    this.orderTabs = (this.orderTabs || []).map((tab) => ({
      ...tab,
      customer: this.normalizeCustomer(tab.customer),
    }));

    const activeTab = this.getCurrentTab();
    const normalizedCustomer = this.normalizeCustomer(activeTab.customer);

    activeTab.customer = normalizedCustomer;
    this.selectedCustomer = normalizedCustomer;
    this.customerSearch = "";
    this.resetCompactCustomerInlineEdit();
  },

  resetCompactCustomerInlineEdit() {
    this.compactCustomerEditField = "";
    this.compactCustomerSavingField = "";
    this.compactCustomerSuccessField = "";
    this.compactCustomerPendingSuccessField = "";
    if (this.compactCustomerSuccessTimer) {
      window.clearTimeout(this.compactCustomerSuccessTimer);
      this.compactCustomerSuccessTimer = null;
    }
    this.compactCustomerDrafts = {
      name: this.getCompactCustomerField("name"),
      address: this.getCompactCustomerField("address"),
      tax_code: this.getCompactCustomerField("tax_code"),
      email: this.getCompactCustomerField("email"),
    };
  },

  isCompactCustomerFieldSaved(field) {
    return this.compactCustomerSuccessField === field;
  },

  markCompactCustomerFieldSaved(field) {
    if (this.compactCustomerSuccessTimer) {
      window.clearTimeout(this.compactCustomerSuccessTimer);
      this.compactCustomerSuccessTimer = null;
    }

    this.compactCustomerSuccessField = field;
    this.compactCustomerSuccessTimer = window.setTimeout(() => {
      if (this.compactCustomerSuccessField === field) {
        this.compactCustomerSuccessField = "";
      }
      this.compactCustomerSuccessTimer = null;
    }, 2600);
  },

  isCompactCustomerFieldEditing(field) {
    return this.compactCustomerEditField === field;
  },

  canEditCompactCustomerField() {
    return this.hasIdentifiedCustomer();
  },

  validateCompactCustomerInlineField(field, value) {
    const normalizedValue = String(value || "").trim();

    if (field === "name" && !normalizedValue) {
      return "Tên khách hàng không được để trống";
    }

    if (
      field === "email" &&
      normalizedValue &&
      !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(normalizedValue)
    ) {
      return "Email không hợp lệ";
    }

    return "";
  },

  startCompactCustomerFieldEdit(field) {
    if (!this.canEditCompactCustomerField()) {
      this.promptSelectCustomerSearch();
      return;
    }

    if (this.compactCustomerEditField && this.compactCustomerEditField !== field) {
      this.cancelCompactCustomerFieldEdit(this.compactCustomerEditField);
    }

    this.compactCustomerEditField = field;
    this.compactCustomerDrafts = {
      ...this.compactCustomerDrafts,
      [field]: this.getCompactCustomerField(field),
    };

    this.$nextTick(() => {
      const input = document.querySelector(
        `[data-compact-customer-field="${field}"]`,
      );
      if (input && typeof input.focus === "function") {
        input.focus();
        if (typeof input.select === "function") {
          input.select();
        }
      }
    });
  },

  cancelCompactCustomerFieldEdit(field = "") {
    const targetField = field || this.compactCustomerEditField;
    if (!targetField) {
      return;
    }

    this.compactCustomerDrafts = {
      ...this.compactCustomerDrafts,
      [targetField]: this.getCompactCustomerField(targetField),
    };

    if (!field || this.compactCustomerEditField === field) {
      this.compactCustomerEditField = "";
    }
  },

  async saveCompactCustomerField(field) {
    if (
      !field ||
      this.compactCustomerSavingField === field ||
      !this.canEditCompactCustomerField()
    ) {
      return;
    }

    const customer = this.normalizeCustomer(this.selectedCustomer);
    if (this.isGuestCustomer(customer)) {
      this.compactCustomerPendingSuccessField = "";
      this.promptSelectCustomerSearch();
      return;
    }

    if (!String(customer.phone || "").trim()) {
      this.showToast("warning", "Khách hàng này chưa có SĐT để cập nhật nhanh");
      this.compactCustomerEditField = "";
      return;
    }

    const draftValue = String(this.compactCustomerDrafts?.[field] || "").trim();
    const currentValue = String(customer?.[field] || "").trim();

    const fieldError = this.validateCompactCustomerInlineField(field, draftValue);
    if (fieldError) {
      this.showToast("warning", fieldError);
      this.startCompactCustomerFieldEdit(field);
      return;
    }

    if (draftValue === currentValue) {
      this.compactCustomerSuccessField = "";
      this.compactCustomerPendingSuccessField = "";
      this.compactCustomerEditField = "";
      return;
    }

    this.compactCustomerSuccessField = "";
    this.compactCustomerPendingSuccessField = field;
    this.compactCustomerSavingField = field;

    const payload = {
      id: String(customer.tgs_person_id || customer.id || "").replace(/^tgs_/, ""),
      name: field === "name" ? draftValue : customer.name || "",
      phone: customer.phone || "",
      address: field === "address" ? draftValue : customer.address || "",
      email: field === "email" ? draftValue : customer.email || "",
      tax_code: field === "tax_code" ? draftValue : customer.tax_code || "",
      note: customer.note || "",
      baby_birthdate: customer.baby_birthdate || "",
    };

    const babyParsed = this.parseBabyBirthdateForBackend(payload.baby_birthdate);
    if (babyParsed.error) {
      this.compactCustomerSavingField = "";
      this.showToast("warning", babyParsed.error);
      return;
    }

    const formData = new FormData();
    formData.append("action", "tgs_pos_save_customer");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");
    formData.append("customer_id", payload.id);
    formData.append("name", payload.name);
    formData.append("phone", payload.phone);
    formData.append("address", payload.address);
    formData.append("email", payload.email);
    formData.append("tax_code", payload.tax_code);
    formData.append("note", payload.note);
    formData.append("baby_birthdate", babyParsed.value);

    try {
      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        {
          method: "POST",
          body: formData,
        },
      );
      const data = await response.json();

      if (!data.success) {
        this.showToast("error", data?.data?.message || "Không lưu được khách hàng");
        return;
      }

      this.selectCustomer(data.data);
      this.resetCompactCustomerInlineEdit();
      this.showToast("success", "Đã cập nhật khách hàng");
    } catch (error) {
      this.showToast("error", "Không lưu được khách hàng");
    } finally {
      this.compactCustomerSavingField = "";
      if (this.compactCustomerSuccessField !== field) {
        this.compactCustomerPendingSuccessField = "";
      }
      if (this.compactCustomerEditField === field) {
        this.compactCustomerEditField = "";
      }
    }
  },

  focusCustomerSearch() {
    if (
      this.checkoutStep === 1 &&
      this.getCurrentTab().cart.length > 0 &&
      typeof this.goToCheckoutStep2 === "function"
    ) {
      this.goToCheckoutStep2();
    }

    this.$nextTick(() => {
      const input =
        this.$refs?.customerSearchInput ||
        document.querySelector(".customer-search-container input");

      if (input) {
        input.focus();
        if (typeof input.select === "function") {
          input.select();
        }
      }
    });
  },

  promptSelectCustomerSearch() {
    this.focusCustomerSearch();

    this.$nextTick(() => {
      const input =
        this.$refs?.customerSearchInput ||
        document.querySelector(".customer-search-container input");

      if (!input) {
        return;
      }

      const blinkClass = "pos-compact-input--attention";
      input.classList.remove(blinkClass);

      let toggleCount = 0;
      const runBlink = () => {
        input.classList.add(blinkClass);
        window.setTimeout(() => {
          input.classList.remove(blinkClass);
          toggleCount += 1;
          if (toggleCount < 2) {
            window.setTimeout(runBlink, 120);
          }
        }, 220);
      };

      runBlink();
    });
  },

  clearCustomerSearch() {
    if (this.hasIdentifiedCustomer()) {
      this.selectGuestCustomer();
      return;
    }

    this.customerSearch = "";
    this.customerResults = [];
    this.showCustomerDropdown = false;
    if (typeof this.resetGlobalCustomerHint === "function") {
      this.resetGlobalCustomerHint();
    }
  },

  isPossibleCustomerPhone(value = "") {
    const normalized = String(value).replace(/[\s().-]/g, "").trim();
    if (!normalized) return false;

    return (
      /^(0|\+84)[0-9]{8,10}$/.test(normalized) ||
      /^[0-9]{9,11}$/.test(normalized)
    );
  },

  isPhoneLikeSearchQuery(value = "") {
    const normalized = String(value).replace(/[\s().-]/g, "").trim();
    if (!normalized) return false;

    return /^\+?[0-9]+$/.test(normalized);
  },

  buildCustomerPrefillFromSearch() {
    const query = String(this.customerSearch || "").trim();
    const selectedLabel = this.getCustomerSearchLabel(this.selectedCustomer);

    if (!query || (this.hasIdentifiedCustomer() && query === selectedLabel)) {
      return {};
    }

    if (this.isPhoneLikeSearchQuery(query)) {
      return { phone: query };
    }

    return { name: query };
  },

  async searchCustomerByQuery(query = "") {
    const normalizedQuery = String(query || "").trim();
    if (normalizedQuery.length < 2) {
      return [];
    }

    const formData = new FormData();
    formData.append("action", "tgs_pos_customer_search_all");
    formData.append("query", normalizedQuery);
    formData.append("nonce", window.posTailwindConfig?.nonce || "");

    const response = await fetch(
      window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
      {
        method: "POST",
        body: formData,
      },
    );
    const data = await response.json();

    if (!data?.success) {
      return [];
    }

    /*
     * Tiện thể giữ luôn phần toàn hệ thống của cùng câu trả lời — nhánh Enter
     * này hay đi thẳng tới bước "không thấy khách", mà lúc đó cần biết ngay
     * khách có ở shop khác không, khỏi hỏi lại một vòng nữa.
     */
    const globalResult = data.data?.global;
    this.globalCustomerLookupQuery = String(normalizedQuery || "");
    this.globalCustomerHint = globalResult || null;

    return Array.isArray(data.data?.local) ? data.data.local : [];
  },

  async handleCompactCustomerPhoneEnter() {
    const query = String(this.customerSearch || "").trim();
    if (!query) {
      this.selectGuestCustomer();
      return;
    }

    try {
      this.isSearchingCustomer = true;
      const matches = await this.searchCustomerByQuery(query);
      this.customerResults = matches;
      this.isSearchingCustomer = false;

      const exactMatch = matches.find((customer) => {
        const phone = String(customer?.phone || "").replace(/\D/g, "");
        const normalizedQuery = query.replace(/\D/g, "");
        return phone && normalizedQuery && phone === normalizedQuery;
      });

      if (exactMatch) {
        this.selectCustomer(exactMatch);
        return;
      }

      if (matches.length > 0) {
        this.selectCustomer(matches[0]);
        return;
      }

      /*
       * Không có trong shop → hỏi tiếp cả hệ thống TRƯỚC khi mở form tạo mới.
       * Mở thẳng form tạo là chỗ khách quen bị nhân đôi hồ sơ: nhân viên gõ
       * tên mới, số cũ, và lịch sử mua ở shop khác nằm lại bên đó.
       */
      if (typeof this.maybeLookupGlobalCustomer === "function") {
        const foundElsewhere = await this.maybeLookupGlobalCustomer(query);
        if (foundElsewhere) {
          this.openGlobalCustomerModal(query);
          return;
        }
      }

      this.openCustomerModal({ phone: query, name: "Khách lẻ" });
    } catch (error) {
      this.isSearchingCustomer = false;
      this.showToast("error", "Không tìm được khách hàng");
    }
  },

  /*
   * MỘT LƯỢT GỌI CHO CẢ HAI NGUỒN.
   *
   * Trước đây mỗi lần gõ là hai request: một tìm trong shop, một tra toàn hệ
   * thống. Hai lần đi về mạng cho một lần gõ phím, mà nhân viên gõ hàng trăm
   * lần một ca — đó là chỗ cảm giác chậm.
   *
   * `tgs_pos_customer_search_all` trả về cả `local` (khách của shop, hiện
   * TRƯỚC, đúng như cũ) lẫn `global` (danh bạ toàn hệ thống).
   *
   * Endpoint mới hỏng thì rơi về `tgs_pos_search_customer` cũ — bán hàng không
   * được phép đứng vì một tính năng tra cứu.
   */
  searchCustomer() {
    // Gõ/dán SĐT kèm ký tự lạ ("'0367…", "0367 386 350", "+84…") → làm sạch ngay trong ô.
    // Chỉ khi ô KHÔNG có chữ cái (đang gõ SĐT), gõ tên khách thì để nguyên.
    const rawSearch = String(this.customerSearch || "");
    if (/\d/.test(rawSearch) && !/[A-Za-zÀ-ỹ]/.test(rawSearch)) {
      const cleaned = this.cleanPhone(rawSearch);
      if (cleaned !== rawSearch) this.customerSearch = cleaned;
    }
    if (!this.customerSearch || this.customerSearch.length < 2) {
      this.customerResults = [];
      this.customerHighlightedIndex = -1;
      this.showCustomerDropdown = false;
      if (typeof this.resetGlobalCustomerHint === "function") {
        this.resetGlobalCustomerHint();
      }
      return;
    }

    this.isSearchingCustomer = true;
    this.showCustomerDropdown = true;

    const searchedQuery = this.customerSearch;

    const formData = new FormData();
    formData.append("action", "tgs_pos_customer_search_all");
    formData.append("query", searchedQuery);
    formData.append("nonce", window.posTailwindConfig?.nonce || "");

    const searchRequest = fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      body: formData,
    })
      .then((res) => res.json())
      .then((data) => {
        // Nhân viên đã gõ tiếp trong lúc chờ → câu trả lời này đã cũ
        if (String(this.customerSearch || "") !== String(searchedQuery || "")) {
          return;
        }

        this.isSearchingCustomer = false;

        if (!data?.success) {
          return this.searchCustomerLegacy(searchedQuery);
        }

        this.customerResults = Array.isArray(data.data?.local) ? data.data.local : [];

        // Local trống + gõ đủ SĐT -> hỏi HTsoft (gốc): thấy thì kéo về local + hiện luôn.
        const digitsOnly = String(searchedQuery || "").replace(/\D/g, "");
        if (this.customerResults.length === 0 && digitsOnly.length >= 9) {
          this.pullHtsoftByPhone(String(searchedQuery || "").trim());
        }

        /*
         * GIỮ CẢ KHI KHÔNG TÌM THẤY. Payload còn mang `reason` (vd gõ tên quá
         * ngắn nên chưa tra) — gán null là mất luôn lời giải thích, nhân viên
         * chỉ thấy im lặng. `hasGlobalCustomerHint()` vẫn xét `found`.
         */
        this.customerHighlightedIndex = this.customerResults.length > 0 ? 0 : -1;
        const globalResult = data.data?.global;
        this.globalCustomerLookupQuery = String(searchedQuery || "");
        this.globalCustomerHint = globalResult || null;
      })
      .catch(() => {
        return this.searchCustomerLegacy(searchedQuery);
      });

    // Enter có thể được bấm ngay sau khi gõ; giữ request để Enter chờ đúng kết quả.
    this.customerSearchPromise = searchRequest;
    this.customerSearchPromiseQuery = String(searchedQuery || "").trim();
  },

  /**
   * Đường lui: endpoint tìm khách cũ, chỉ có khách của shop.
   *
   * Dùng khi endpoint gộp lỗi (shop chưa cập nhật plugin, mạng chập). Mất phần
   * toàn hệ thống nhưng bán hàng vẫn chạy y như trước khi có tính năng này.
   */
  searchCustomerLegacy(searchedQuery) {
    const formData = new FormData();
    formData.append("action", "tgs_pos_search_customer");
    formData.append("query", searchedQuery);
    formData.append("nonce", window.posTailwindConfig?.nonce || "");

    return fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      body: formData,
    })
      .then((res) => res.json())
      .then((data) => {
        this.isSearchingCustomer = false;
        if (String(this.customerSearch || "") !== String(searchedQuery || "")) {
          return;
        }
        this.customerResults =
          data.success && Array.isArray(data.data) ? data.data : [];
        this.customerHighlightedIndex = this.customerResults.length > 0 ? 0 : -1;
        if (typeof this.resetGlobalCustomerHint === "function") {
          this.resetGlobalCustomerHint();
        }
      })
      .catch(() => {
        this.isSearchingCustomer = false;
        this.customerResults = [];
        this.customerHighlightedIndex = -1;
      });
  },

  moveCustomerDropdownHighlight(direction = 1) {
    const results = Array.isArray(this.customerResults) ? this.customerResults : [];
    if (results.length === 0) return;

    this.showCustomerDropdown = true;
    const current = Number.isInteger(this.customerHighlightedIndex)
      ? this.customerHighlightedIndex
      : -1;
    this.customerHighlightedIndex = direction > 0
      ? (current + 1 + results.length) % results.length
      : (current <= 0 ? results.length - 1 : current - 1);

    this.$nextTick(() => {
      document
        .querySelector('.pos-compact-customer-dropdown__item.is-keyboard-active')
        ?.scrollIntoView({ block: 'nearest' });
    });
  },

  async handleCustomerSearchEnter() {
    const query = String(this.customerSearch || "").trim();

    if (
      this.showCustomerDropdown &&
      !this.isSearchingCustomer &&
      this.customerHighlightedIndex >= 0 &&
      this.customerResults?.[this.customerHighlightedIndex]
    ) {
      const normalizedQuery = query.replace(/\D/g, "");
      const exactPhoneMatch = this.customerResults.find((customer) => {
        const phone = String(customer?.phone || "").replace(/\D/g, "");
        return phone && normalizedQuery && phone === normalizedQuery;
      });
      this.selectCustomer(exactPhoneMatch || this.customerResults[this.customerHighlightedIndex]);
      return;
    }

    if (query.length < 2) {
      return;
    }

    // Không dùng kết quả của debounce: paste rồi Enter có thể xảy ra trước 300ms.
    // Luôn chờ một lượt tra cứu gộp local/global hoàn tất trước khi mở form mới.
    this.isSearchingCustomer = true;
    this.showCustomerDropdown = true;
    this.customerHighlightedIndex = -1;
    this.customerResults = [];
    if (typeof this.resetGlobalCustomerHint === "function") {
      this.resetGlobalCustomerHint();
    }
    let localResults = [];
    try {
      localResults = await this.searchCustomerByQuery(query);
    } catch (error) {
      localResults = [];
    }

    if (String(this.customerSearch || "").trim() !== query) {
      return;
    }

    this.customerResults = Array.isArray(localResults) ? localResults : [];
    this.customerHighlightedIndex = this.customerResults.length > 0 ? 0 : -1;
    this.isSearchingCustomer = false;

    if (this.customerResults.length > 0) {
      const normalizedQuery = query.replace(/\D/g, "");
      const exactPhoneMatch = this.customerResults.find((customer) => {
        const phone = String(customer?.phone || "").replace(/\D/g, "");
        return phone && normalizedQuery && phone === normalizedQuery;
      });
      this.selectCustomer(exactPhoneMatch || this.customerResults[0]);
      return;
    }

    if (query.length < 2) {
      return;
    }

    /*
     * Đã tra ra khách ở shop khác thì Enter mở màn lịch sử, không mở form tạo
     * mới. Nhấn Enter là phản xạ của nhân viên; để nó rơi vào form tạo trong
     * khi hệ thống vừa biết khách này đang có hồ sơ ở nơi khác là đúng cách
     * sinh ra hồ sơ trùng.
     */
    if (
      typeof this.hasGlobalCustomerHint === "function" &&
      this.hasGlobalCustomerHint()
    ) {
      this.openGlobalCustomerModal();
      return;
    }

    this.openCustomerModalFromSearch();
  },

  selectCustomer(customer) {
    const normalizedCustomer = this.normalizeCustomer(customer);
    const savedField = this.compactCustomerPendingSuccessField || "";

    this.selectedCustomer = normalizedCustomer;
    this.customerSearch = normalizedCustomer.phone || "";
    this.customerResults = [];
    this.customerHighlightedIndex = -1;
    this.getCurrentTab().customer = normalizedCustomer;
    this.showCustomerDropdown = false;
    this.existingCustomerMatch = null;
    if (typeof this.resetGlobalCustomerHint === "function") {
      this.resetGlobalCustomerHint();
    }
    this.resetCompactCustomerInlineEdit();
    if (savedField) {
      this.markCompactCustomerFieldSaved(savedField);
    }
    this.checkPromotions();
    this.fetchCustomerPoints();

    // Đối chiếu HTsoft (gốc): fill Mã KH + đồng bộ local/wp_user khi chọn khách.
    if (normalizedCustomer.phone && !this.isGuestCustomer(normalizedCustomer)) {
      this.resolveHtsoftCustomer(normalizedCustomer.phone);
    }

    if (typeof this.focusProductSearch === "function") {
      this.focusProductSearch();
    } else if (typeof this._focusProductSearch === "function") {
      this._focusProductSearch();
    }
  },

  /**
   * Gọi resolve HTsoft cho SĐT vừa chọn: đồng bộ local + wp_user, fill Mã KH chuẩn.
   * HTsoft là gốc cho Mã KH; tên/địa chỉ bên mình giữ nguyên (backend đã xử lý).
   */
  resolveHtsoftCustomer(phone) {
    phone = String(phone || "").trim();
    if (!phone) return;
    const cfg = window.posTailwindConfig || {};
    if (!cfg.ajaxUrl) return;
    const fd = new FormData();
    fd.append("action", "tgs_pos_customer_resolve");
    fd.append("nonce", cfg.nonce || "");
    fd.append("phone", phone);
    fetch(cfg.ajaxUrl, { method: "POST", credentials: "same-origin", body: fd })
      .then((r) => r.json())
      .then((res) => {
        if (!res || !res.success || !res.data || !res.data.found) return;
        // Chỉ cập nhật nếu vẫn đang chọn đúng khách này.
        if (String(this.selectedCustomer?.phone || "").trim() !== phone) return;
        const merged = this.normalizeCustomer({ ...this.selectedCustomer, ...res.data });
        this.selectedCustomer = merged;
        const tab = this.getCurrentTab();
        if (tab) tab.customer = merged;
      })
      .catch(() => {});
  },

  /**
   * Gõ đủ SĐT mà shop chưa có khách -> hỏi HTsoft; thấy thì KÉO về local + hiện
   * trong dropdown (giống HTsoft desktop). Không thấy -> để nút "Tạo khách" xuất hiện.
   */
  pullHtsoftByPhone(phone) {
    phone = String(phone || "").trim();
    if (!phone) return;
    const cfg = window.posTailwindConfig || {};
    if (!cfg.ajaxUrl) return;
    const fd = new FormData();
    fd.append("action", "tgs_pos_customer_resolve");
    fd.append("nonce", cfg.nonce || "");
    fd.append("phone", phone);
    fetch(cfg.ajaxUrl, { method: "POST", credentials: "same-origin", body: fd })
      .then((r) => r.json())
      .then((res) => {
        if (!res || !res.success || !res.data || !res.data.found) return;
        // Chỉ áp nếu vẫn đang gõ đúng SĐT này và local vẫn trống.
        if (String(this.customerSearch || "").replace(/\D/g, "") !== String(phone).replace(/\D/g, "")) return;
        if (this.customerResults.length > 0) return;
        this.customerResults = [this.normalizeCustomer(res.data)];
        this.customerHighlightedIndex = 0;
      })
      .catch(() => {});
  },

  selectGuestCustomer() {
    const guestCustomer = this.createGuestCustomer();

    this.selectedCustomer = guestCustomer;
    this.customerSearch = "";
    this.customerResults = [];
    this.customerHighlightedIndex = -1;
    this.showCustomerDropdown = false;
    this.existingCustomerMatch = null;
    this.getCurrentTab().customer = guestCustomer;
    this.resetCompactCustomerInlineEdit();
    this.customerPoints = 0;
    this.availableRewards = [];
    this.selectedRewards = [];
    this.pointsToDeduct = 0;
    this.checkPromotions();
  },

  clearCustomer() {
    this.selectGuestCustomer();
  },

  openCustomerModal(prefill = {}) {
    const normalizedPrefill =
      prefill && Object.values(prefill).some((value) => !!value)
        ? prefill
        : this.buildCustomerPrefillFromSearch();
    const nextCustomer = {
      id: normalizedPrefill.id || "",
      name: normalizedPrefill.name || "",
      phone: normalizedPrefill.phone || "",
      address: normalizedPrefill.address || "",
      email: normalizedPrefill.email || "",
      tax_code: normalizedPrefill.tax_code || "",
      note: normalizedPrefill.note || "",
      baby_birthdate: this.formatBabyBirthdateForDisplay(
        normalizedPrefill.baby_birthdate || "",
      ),
    };

    this.isEditingCustomer = false;
    this.newCustomer = nextCustomer;
    this.customerPhoneError = "";
    this.babyBirthdateError = "";
    this.existingCustomerMatch = null;
    this.isValidatingPhone = false;
    this.showCustomerDropdown = false;
    this.showCustomerModal = true;

    this.$nextTick(() => {
      const input =
        this.$refs?.customerPhoneInput || this.$refs?.customerNameInput;
      if (input) {
        input.focus();
        if (typeof input.select === "function") {
          input.select();
        }
      }
    });

    if (nextCustomer.phone) {
      this.validateCustomerPhone();
    }
  },

  openCustomerModalFromSearch() {
    this.openCustomerModal(this.buildCustomerPrefillFromSearch());
  },

  closeCustomerModal() {
    this.showCustomerModal = false;
    this.isEditingCustomer = false;
    this.customerPhoneError = "";
    this.babyBirthdateError = "";
    this.existingCustomerMatch = null;
    this.isValidatingPhone = false;
    this.customerModalFlashField = "";
    clearTimeout(this.customerModalFlashTimer);
    this.resetCompactCustomerInlineEdit();
    this.newCustomer = {
      id: "",
      name: "",
      phone: "",
      address: "",
      email: "",
      tax_code: "",
      note: "",
      baby_birthdate: "",
    };
  },

  flashCustomerRequiredField(field, message) {
    const refName = field === "name" ? "customerNameInput" : "customerPhoneInput";
    clearTimeout(this.customerModalFlashTimer);
    this.customerModalFlashField = "";

    this.$nextTick(() => {
      this.customerModalFlashField = field;
      const input = this.$refs?.[refName];
      input?.focus();
      input?.select?.();
      this.customerModalFlashTimer = setTimeout(() => {
        this.customerModalFlashField = "";
      }, 1100);
    });

    this.showToast("warning", message);
  },

  handleCustomerModalEnter() {
    if (!this.showCustomerModal) return;

    const phone = String(this.newCustomer?.phone || "").trim();
    const name = String(this.newCustomer?.name || "").trim();

    if (!phone) {
      this.flashCustomerRequiredField("phone", "Vui lòng nhập số điện thoại");
      return;
    }

    if (!name) {
      this.flashCustomerRequiredField("name", "Vui lòng nhập tên khách hàng");
      return;
    }

    if (this.isValidatingPhone) {
      this.showToast("info", "Đang kiểm tra số điện thoại, vui lòng chờ");
      return;
    }

    if (this.customerPhoneError) {
      this.flashCustomerRequiredField("phone", this.customerPhoneError);
      return;
    }

    this.saveCustomer();
  },

  async validateCustomerPhone() {
    const phone = this.newCustomer.phone?.trim();
    this.existingCustomerMatch = null;

    if (!phone || phone.length < 9) {
      this.customerPhoneError = "";
      return;
    }

    this.isValidatingPhone = true;
    this.customerPhoneError = "";

    try {
      const formData = new FormData();
      formData.append("action", "tgs_pos_search_customer");
      formData.append("nonce", window.posTailwindConfig?.nonce || "");
      formData.append("query", phone);

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        {
          method: "POST",
          body: formData,
        },
      );
      const data = await response.json();

      if (!data.success && data.data?.message) {
        this.customerPhoneError = data.data.message;
        return;
      }

      if (data.success && data.data.length > 0) {
        const exactMatch = data.data.find((c) => c.phone === phone);
        if (exactMatch) {
          this.existingCustomerMatch = this.normalizeCustomer(exactMatch);
        }
      }
    } catch (err) {
    } finally {
      this.isValidatingPhone = false;
    }
  },

  selectExistingCustomerMatch() {
    if (!this.existingCustomerMatch) {
      return;
    }

    this.selectCustomer(this.existingCustomerMatch);
    if (this.mobileScreen === "thanh_toan") {
      this.mobileConfirmCurrentCustomerChoice?.();
      this.mobileResyncCashAfterCustomer?.();
    }
    this.closeCustomerModal();
    this.showToast("info", "Đã chọn khách hàng hiện có");
  },

  editExistingCustomerMatch() {
    if (!this.existingCustomerMatch) {
      return;
    }

    this.selectCustomer(this.existingCustomerMatch);
    this.editCustomer(this.existingCustomerMatch);
  },

  editCustomer(customer = null) {
    const targetCustomer = this.normalizeCustomer(customer || this.selectedCustomer);

    if (this.isGuestCustomer(targetCustomer)) {
      this.showToast("warning", "Chưa chọn khách hàng");
      return;
    }

    this.isEditingCustomer = true;
    this.newCustomer = {
      id: String(targetCustomer.tgs_person_id || targetCustomer.id || "").replace(
        /^tgs_/,
        "",
      ),
      name: targetCustomer.name || "",
      phone: targetCustomer.phone || "",
      address: targetCustomer.address || "",
      email: targetCustomer.email || "",
      tax_code: targetCustomer.tax_code || "",
      note: targetCustomer.note || "",
      baby_birthdate: this.formatBabyBirthdateForDisplay(
        targetCustomer.baby_birthdate || "",
      ),
    };
    this.customerPhoneError = "";
    this.babyBirthdateError = "";
    this.existingCustomerMatch = null;
    this.isValidatingPhone = false;
    this.showCustomerModal = true;

    this.$nextTick(() => {
      const input = this.$refs?.customerNameInput || this.$refs?.customerPhoneInput;
      if (input) {
        input.focus();
        if (typeof input.select === "function") {
          input.select();
        }
      }
    });
  },

  openCustomerManager() {
    if (this.hasIdentifiedCustomer()) {
      this.editCustomer();
    } else {
      this.openCustomerModal();
    }
  },

  /*
   * ═══════════════════════════════════════════════════════════════════════
   * HAI NÚT NÀY MỞ TRANG CÓ SẴN, KHÔNG DỰNG MÀN RIÊNG
   * ═══════════════════════════════════════════════════════════════════════
   *
   * Trước đây mỗi nút là một modal tự dựng bảng, tự gọi API, tự lọc. Trong khi
   * trang Đơn hàng và Sổ chăm sóc khách hàng đã làm đúng những việc đó rồi, lại
   * còn hơn: lọc theo cột, lọc theo ngày, xuất Excel, và xem lại được bill.
   *
   * Nuôi ba bản của cùng một thứ là ba lần sửa mỗi khi nghiệp vụ đổi — và chắc
   * chắn có lần quên một bản.
   */

  /**
   * Màn Đơn hàng bấm "Bán tiếp" → nạp khách đó vào hoá đơn đang mở.
   *
   * Chỉ có SĐT và tên là đủ để bán tiếp. MST / địa chỉ không lấy ở đây: lúc
   * cần xuất hoá đơn thuế thì màn review gửi thuế mới hỏi, và ở đó nhân viên
   * điền trực tiếp — kéo sẵn vào giỏ chỉ tổ mang theo dữ liệu cũ đã đổi.
   */
  applySellNextCustomer(payload) {
    const phone = String(payload?.phone || "").trim();
    const name = String(payload?.name || "").trim();

    if (phone === "") {
      this.showToast("info", "Đơn này là khách lẻ, không có số để nạp.");
      return;
    }

    /*
     * Tra lại từ server thay vì dùng luôn tên + SĐT màn Đơn hàng gửi sang.
     *
     * Bản ghi khách còn mã KH, điểm tích luỹ, công nợ — những thứ dòng đơn
     * hàng không có. Lấy tạm hai trường rồi bán tiếp thì lúc thanh toán mới lòi
     * ra là thiếu.
     */
    const formData = new FormData();
    formData.append("action", "tgs_pos_search_customer");
    formData.append("query", phone);
    formData.append("nonce", window.posTailwindConfig?.nonce || "");

    fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      body: formData,
    })
      .then((res) => res.json())
      .then((data) => {
        const rows = (data?.success && Array.isArray(data.data)) ? data.data : [];
        const hit = rows.find(
          (row) => String(row?.phone || "").trim() === phone,
        ) || rows[0];

        if (hit) {
          this.selectCustomer(hit);
          this.showToast("success", `Đã chọn khách ${hit.name || phone}`);
          return;
        }

        // Không còn trong danh bạ thì vẫn bán được, chỉ là không có mã KH
        this.selectCustomer(this.normalizeCustomer({ phone, name }));
        this.showToast("info", `Chưa có hồ sơ cho ${phone}, đang để tạm tên trên đơn.`);
      })
      .catch(() => {
        this.selectCustomer(this.normalizeCustomer({ phone, name }));
        this.showToast("warning", "Không tra được hồ sơ khách, đang dùng tạm SĐT và tên.");
      });
  },

  /** Mở trang Đơn hàng trong modal — trang đó vốn đã mặc định lọc hôm nay */
  openTodayOrdersScreen() {
    /*
     * Tham số cuối là NƠI BẤM. Cùng trang Đơn hàng nhưng mở từ nút này khác
     * hẳn mở từ menu về mặt hành vi — nút này là "liếc xem hôm nay bán được
     * gì" giữa ca, còn vào menu là chủ động đi tra cứu.
     *
     * Việc ghi nhận nằm ở openModal(), đây chỉ khai mình là ai.
     */
    this.openPosPageModal("Khách mua hôm nay", "pos-orders", {}, "nut_khach_mua_hom_nay");
  },

  /*
   * Mở Tổng quan ngay tại quầy.
   *
   * Doanh thu là thứ nhân viên liếc mấy lần một ca — mà đường cũ là Menu →
   * Tổng quan → Tổng quan, ba lần bấm cho một câu hỏi hỏi suốt ngày.
   */
  /*
   * HIỆN KHÔNG NÚT NÀO GỌI. Nút "Xem doanh thu" ở dưới ô khách đã nhường chỗ
   * cho "Lịch sử toàn quốc" — doanh thu vẫn vào được bằng Menu → Tổng quan.
   * Giữ hàm lại vì nó là một dòng, và muốn gắn lại vào nút nào cũng chỉ là
   * thêm x-on:click.
   */
  openRevenueScreen() {
    this.openPosPageModal("Tổng quan", "pos-dashboard", {}, "nut_xem_doanh_thu");
  },

  /** Mở Sổ chăm sóc khách hàng, điền sẵn SĐT khách đang chọn vào bộ lọc */
  openCustomerCareScreen() {
    // Tên state là selectedCustomer — this.customer không tồn tại
    const phone = String(this.selectedCustomer?.phone || "").trim();
    this.openPosPageModal(
      "Lịch sử khách mua",
      "pos-cskh-log",
      phone ? { phone } : {},
      "nut_lich_su_khach_mua"
    );
  },

  /**
   * Mở một trang POS trong modal iframe dùng chung.
   *
   * Cơ chế mở đã có sẵn cho menu (data-compact-page-trigger), nhưng nó gắn vào
   * thẻ HTML. Ở đây cần gọi từ Alpine nên đi qua window.tgsPosOpenPageModal —
   * cùng một hàm, chỉ khác đường vào, để không có hai cách mở modal.
   */
  openPosPageModal(title, slug, params = {}, source = "") {
    const base = String(window.posTailwindConfig?.homeUrl || "").replace(/\/+$/, "");
    const query = Object.entries(params)
      .filter(([, v]) => String(v ?? "") !== "")
      .map(([k, v]) => `${encodeURIComponent(k)}=${encodeURIComponent(v)}`)
      .join("&");

    const url = `${base}/${slug}${query ? "?" + query : ""}`;

    if (typeof window.tgsPosOpenPageModal === "function") {
      window.tgsPosOpenPageModal(title, url, source);
      return;
    }

    // Modal chưa sẵn sàng thì vẫn phải mở được, đừng để nút chết
    window.open(url, "_blank");
  },

  saveCustomer() {
    if (this.isSavingCustomer) {
      return;
    }

    if (!this.newCustomer.phone) {
      this.showToast("warning", "Vui lòng nhập số điện thoại");
      return;
    }

    if (!this.newCustomer.name?.trim()) {
      this.showToast("warning", "Vui lòng nhập tên khách hàng");
      return;
    }

    if (this.existingCustomerMatch && !this.isEditingCustomer) {
      this.showToast("info", "SĐT đã tồn tại, hãy chọn khách hàng bên dưới");
      return;
    }

    const babyParsed = this.parseBabyBirthdateForBackend(
      this.newCustomer.baby_birthdate,
    );
    if (babyParsed.error) {
      this.babyBirthdateError = babyParsed.error;
      this.showToast("warning", babyParsed.error);
      return;
    }
    this.babyBirthdateError = "";

    const wasEditing = this.isEditingCustomer;

    const formData = new FormData();
    // Tạo MỚI -> HTsoft trước (tgs_pos_customer_create): sinh Mã KH bên HTsoft rồi ghi
    // local + wp_user. SỬA khách có sẵn -> lưu local độc lập (tên/địa chỉ bên mình).
    formData.append("action", wasEditing ? "tgs_pos_save_customer" : "tgs_pos_customer_create");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");
    formData.append("name", this.newCustomer.name.trim());
    formData.append("phone", this.newCustomer.phone.trim());
    formData.append("address", this.newCustomer.address || "");
    formData.append("email", this.newCustomer.email || "");
    formData.append("tax_code", this.newCustomer.tax_code || "");
    formData.append("note", this.newCustomer.note || "");
    formData.append("baby_birthdate", babyParsed.value);

    if (wasEditing && this.newCustomer.id) {
      formData.append("customer_id", this.newCustomer.id);
    }

    this.isSavingCustomer = true;
    fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      body: formData,
    })
      .then((res) => res.json())
      .then((data) => {
        if (data.success) {
          this.selectCustomer(data.data);
          if (this.mobileScreen === "thanh_toan") {
            this.mobileConfirmCurrentCustomerChoice?.();
            this.mobileResyncCashAfterCustomer?.();
          }
          this.showCustomerModal = false;

          if (wasEditing) {
            this.showToast("success", "Đã cập nhật khách hàng");
          } else if (data.data?.existing) {
            this.showToast("info", "Đã chọn khách hàng có sẵn");
          } else {
            this.showToast("success", "Đã lưu khách hàng");
          }
        } else {
          this.showToast("error", data.data?.message || "Có lỗi xảy ra");
        }
      })
      .catch(() => {
        this.showToast("error", "Có lỗi xảy ra");
      })
      .finally(() => {
        this.isSavingCustomer = false;
      });
  },
};
