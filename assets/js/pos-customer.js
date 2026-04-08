/**
 * POS Customer Module - Customer search, CRUD, phone validation
 */
window.posCustomerMethods = {
  createGuestCustomer() {
    return {
      id: "guest",
      name: "Khách lẻ",
      phone: "",
      address: "",
      email: "",
      note: "",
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
      note: customer.note || customer.local_ledger_person_note || "",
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

    this.selectedCustomer = normalizedCustomer;
    this.customerSearch = "";
    this.customerResults = [];
    this.getCurrentTab().customer = normalizedCustomer;
    this.showCustomerDropdown = false;
    this.existingCustomerMatch = null;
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
      note: normalizedPrefill.note || "",
    };

    this.isEditingCustomer = false;
    this.newCustomer = nextCustomer;
    this.customerPhoneError = "";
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
    this.existingCustomerMatch = null;
    this.isValidatingPhone = false;
    this.newCustomer = {
      id: "",
      name: "",
      phone: "",
      address: "",
      email: "",
      note: "",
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
      note: targetCustomer.note || "",
    };
    this.customerPhoneError = "";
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

    const wasEditing = this.isEditingCustomer;

    const formData = new FormData();
    formData.append("action", "tgs_pos_save_customer");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");
    formData.append("name", this.newCustomer.name.trim());
    formData.append("phone", this.newCustomer.phone.trim());
    formData.append("address", this.newCustomer.address || "");
    formData.append("email", this.newCustomer.email || "");
    formData.append("note", this.newCustomer.note || "");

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
