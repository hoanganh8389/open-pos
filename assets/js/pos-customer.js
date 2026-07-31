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
      phone: customer.phone || customer.local_ledger_person_phone || "",
      address:
        customer.address || customer.local_ledger_person_address || "",
      email: customer.email || customer.local_ledger_person_email || "",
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
    formData.append("action", "tgs_pos_search_customer");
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

    if (data.success && Array.isArray(data.data)) {
      return data.data;
    }

    return [];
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

      this.openCustomerModal({ phone: query, name: "Khách lẻ" });
    } catch (error) {
      this.isSearchingCustomer = false;
      this.showToast("error", "Không tìm được khách hàng");
    }
  },

  searchCustomer() {
    if (!this.customerSearch || this.customerSearch.length < 2) {
      this.customerResults = [];
      this.showCustomerDropdown = false;
      return;
    }

    this.isSearchingCustomer = true;
    this.showCustomerDropdown = true;

    const formData = new FormData();
    formData.append("action", "tgs_pos_search_customer");
    formData.append("query", this.customerSearch);
    formData.append("nonce", window.posTailwindConfig?.nonce || "");

    fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      body: formData,
    })
      .then((res) => res.json())
      .then((data) => {
        this.isSearchingCustomer = false;
        if (data.success && Array.isArray(data.data)) {
          this.customerResults = data.data;
        } else {
          this.customerResults = [];
        }
      })
      .catch(() => {
        this.isSearchingCustomer = false;
        this.customerResults = [];
      });
  },

  handleCustomerSearchEnter() {
    const query = String(this.customerSearch || "").trim();

    if (this.customerResults.length > 0) {
      this.selectCustomer(this.customerResults[0]);
      return;
    }

    if (query.length < 2) {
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
    this.getCurrentTab().customer = normalizedCustomer;
    this.showCustomerDropdown = false;
    this.existingCustomerMatch = null;
    this.resetCompactCustomerInlineEdit();
    if (savedField) {
      this.markCompactCustomerFieldSaved(savedField);
    }
    this.checkPromotions();
    this.fetchCustomerPoints();

    if (typeof this.focusProductSearch === "function") {
      this.focusProductSearch();
    } else if (typeof this._focusProductSearch === "function") {
      this._focusProductSearch();
    }
  },

  selectGuestCustomer() {
    const guestCustomer = this.createGuestCustomer();

    this.selectedCustomer = guestCustomer;
    this.customerSearch = "";
    this.customerResults = [];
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

  openTodayCustomersModal() {
    this.isLoadingTodayCustomers = true;
    this.todayCustomers = [];
    this.showTodayCustomersModal = true;

    const formData = new FormData();
    formData.append("action", "tgs_pos_get_today_customers");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");

    fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      body: formData,
    })
      .then((res) => res.json())
      .then((data) => {
        this.isLoadingTodayCustomers = false;
        if (data.success && Array.isArray(data.data)) {
          this.todayCustomers = data.data.map((customer) =>
            this.normalizeCustomer(customer),
          );
          return;
        }

        this.todayCustomers = [];
        this.showToast(
          "error",
          data?.data?.message || "Không lấy được danh sách khách hôm nay",
        );
      })
      .catch(() => {
        this.isLoadingTodayCustomers = false;
        this.todayCustomers = [];
        this.showToast("error", "Không lấy được danh sách khách hôm nay");
      });
  },

  chooseTodayCustomer(customer) {
    this.selectCustomer(customer);
    this.showTodayCustomersModal = false;
  },

  saveCustomer() {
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
    formData.append("action", "tgs_pos_save_customer");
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

    fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      body: formData,
    })
      .then((res) => res.json())
      .then((data) => {
        if (data.success) {
          this.selectCustomer(data.data);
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
      });
  },
};
