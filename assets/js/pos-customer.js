/**
 * POS Customer Module - Customer search, CRUD, phone validation
 */
window.posCustomerMethods = {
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

  selectCustomer(customer) {
    this.selectedCustomer = customer;
    this.customerSearch = `${customer.name} - ${customer.phone}`;
    this.getCurrentTab().customer = customer;
    this.showCustomerDropdown = false;
    this.checkPromotions();
    this.fetchCustomerPoints();
  },

  clearCustomer() {
    this.selectedCustomer = null;
    this.customerSearch = "";
    this.customerResults = [];
    this.showCustomerDropdown = false;
    this.getCurrentTab().customer = null;
    this.customerPoints = 0;
    this.availableRewards = [];
    this.selectedRewards = [];
    this.pointsToDeduct = 0;
  },

  openCustomerModal() {
    this.isEditingCustomer = false;
    this.newCustomer = {
      name: "",
      phone: "",
      address: "",
      email: "",
      note: "",
    };
    this.customerPhoneError = "";
    this.isValidatingPhone = false;
    this.showCustomerModal = true;
  },

  closeCustomerModal() {
    this.showCustomerModal = false;
    this.isEditingCustomer = false;
    this.customerPhoneError = "";
    this.isValidatingPhone = false;
    this.newCustomer = {
      name: "",
      phone: "",
      address: "",
      email: "",
      note: "",
    };
  },

  async validateCustomerPhone() {
    const phone = this.newCustomer.phone?.trim();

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
          this.customerPhoneError = `Khách hàng "${exactMatch.name}" với SĐT này đã tồn tại`;
        }
      }
    } catch (err) {
    } finally {
      this.isValidatingPhone = false;
    }
  },

  editCustomer() {
    if (!this.selectedCustomer) {
      this.showToast("warning", "Chưa chọn khách hàng");
      return;
    }
    this.isEditingCustomer = true;
    this.newCustomer = {
      id: this.selectedCustomer.id,
      name: this.selectedCustomer.name || "",
      phone: this.selectedCustomer.phone || "",
      address: this.selectedCustomer.address || "",
      email: this.selectedCustomer.email || "",
      note: this.selectedCustomer.note || "",
    };
    this.showCustomerModal = true;
  },

  openCustomerManager() {
    if (this.selectedCustomer) {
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

    const formData = new FormData();
    formData.append("action", "tgs_pos_save_customer");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");
    formData.append("name", this.newCustomer.name);
    formData.append("phone", this.newCustomer.phone);
    formData.append("address", this.newCustomer.address);
    formData.append("email", this.newCustomer.email);
    formData.append("note", this.newCustomer.note);

    fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      body: formData,
    })
      .then((res) => res.json())
      .then((data) => {
        if (data.success) {
          this.selectCustomer(data.data);
          this.showCustomerModal = false;
          this.showToast("success", "Đã lưu khách hàng");
        } else {
          this.showToast("error", data.data?.message || "Có lỗi xảy ra");
        }
      })
      .catch(() => {
        this.showToast("error", "Có lỗi xảy ra");
      });
  },
};
