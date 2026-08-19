/**
 * ĐIỀU CHỈNH TỒN KHO (TEST) — CÔNG CỤ CHO NGƯỜI TEST.
 *
 * Đội test cần hàng trong kho để thử bán / thử khuyến mãi / thử hoàn. Shop test
 * thì mã nào cũng tồn 0, muốn thử một luồng phải đi tạo phiếu nhập tay từng mã.
 * Nút này gom lại thành một lần bấm: chọn mã → nhập mật khẩu → sinh MỘT phiếu
 * nhập kéo tồn lên mức đích.
 *
 * Phần backend: functions/ajax/class-tgs-pos-ajax-fake-stock.php — ở đó có giải
 * thích vì sao phải đi qua phiếu nhập thật chứ không sửa thẳng cột tồn.
 */
window.posFakeStockMethods = {
  fakeStock: {
    showModal: false,
    isLoading: false,
    isSearching: false,
    isSaving: false,
    keyword: "",
    target: 100,
    password: "",
    message: "",
    isError: false,
    items: [], // [{ sku, name, unit, stock, picked }]
    searchHits: [], // sku server tra ve cho tu khoa hien tai
    loaded: false,
  },

  openFakeStockModal() {
    this.fakeStock.showModal = true;
    this.fakeStock.message = "";
    this.fakeStock.isError = false;
    /*
     * Mật khẩu KHÔNG được nhớ lại giữa hai lần mở. Nếu giữ, người test mở modal
     * lần hai rồi bấm nhầm là phiếu đã bay ra — mà mục đích của ô mật khẩu chính
     * là chặn cái bấm nhầm đó.
     */
    this.fakeStock.password = "";

    if (!this.fakeStock.loaded) {
      this.loadFakeStockProducts();
    }
  },

  /** Đổ sẵn các mã shop này đã từng giao dịch */
  loadFakeStockProducts() {
    this.fakeStock.isLoading = true;

    const formData = new FormData();
    formData.append("action", "tgs_pos_fake_stock_products");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");

    fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      body: formData,
    })
      .then((res) => res.json())
      .then((data) => {
        if (!data?.success) {
          throw new Error(data?.data?.message || "Không tải được danh sách");
        }

        const rows = data.data?.items || [];
        this.fakeStock.items = rows.map((it) => ({ ...it, picked: true }));
        this.fakeStock.target = Number(data.data?.target_default) || 100;
        this.fakeStock.loaded = true;
      })
      .catch((err) => {
        this.fakeStock.isError = true;
        this.fakeStock.message = err.message || "Không tải được danh sách mã hàng.";
      })
      .finally(() => {
        this.fakeStock.isLoading = false;
      });
  },

  /*
   * Gõ vào ô tìm làm HAI việc cùng lúc: lọc ngay danh sách đang có (không cần
   * chờ mạng), và song song hỏi server xem trong danh mục còn mã nào khớp mà
   * shop chưa từng giao dịch. Mã mới tìm được thì nối vào cuối danh sách, mặc
   * định KHÔNG tích — người test chủ động chọn cái mình cần.
   */
  onFakeStockKeyword() {
    clearTimeout(this._fakeStockSearchTimer);

    const keyword = String(this.fakeStock.keyword || "").trim();
    if (keyword.length < 2) {
      this.fakeStock.isSearching = false;
      this.fakeStock.searchHits = [];
      return;
    }

    this._fakeStockSearchTimer = setTimeout(() => {
      this.searchFakeStockProducts(keyword);
    }, 350);
  },

  searchFakeStockProducts(keyword) {
    this.fakeStock.isSearching = true;

    const formData = new FormData();
    formData.append("action", "tgs_pos_fake_stock_search");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");
    formData.append("keyword", keyword);

    fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      body: formData,
    })
      .then((res) => res.json())
      .then((data) => {
        if (!data?.success) {
          return;
        }

        const known = new Set(this.fakeStock.items.map((it) => String(it.sku)));
        const hits = [];

        (data.data?.items || []).forEach((it) => {
          hits.push(String(it.sku));
          if (!known.has(String(it.sku))) {
            this.fakeStock.items.push({ ...it, picked: false });
          }
        });

        /*
         * Server tìm rộng hơn ô lọc tại chỗ (khớp cả mã vạch, tên không dấu…).
         * Không nhớ lại kết quả đó thì mã vừa tìm được sẽ bị chính bộ lọc chuỗi
         * ở dưới giấu đi — người test gõ ra được mà không thấy đâu.
         */
        this.fakeStock.searchHits = hits;
      })
      .catch(() => {
        /* tìm thêm là tiện ích, hỏng thì danh sách lọc tại chỗ vẫn dùng được */
      })
      .finally(() => {
        this.fakeStock.isSearching = false;
      });
  },

  getVisibleFakeStockItems() {
    const keyword = String(this.fakeStock.keyword || "")
      .trim()
      .toLowerCase();

    if (keyword === "") {
      return this.fakeStock.items;
    }

    const hits = new Set(this.fakeStock.searchHits || []);

    return this.fakeStock.items.filter((it) => {
      if (hits.has(String(it.sku))) {
        return true;
      }
      const sku = String(it.sku || "").toLowerCase();
      const name = String(it.name || "").toLowerCase();
      return sku.includes(keyword) || name.includes(keyword);
    });
  },

  /** Số sẽ cộng thêm cho một mã — chỉ NÂNG lên, mã đã đủ tồn thì bỏ qua */
  getFakeStockDelta(item) {
    const target = Number(this.fakeStock.target) || 0;
    const stock = Number(item?.stock) || 0;
    return Math.max(0, target - stock);
  },

  /*
   * "Chọn hết" / "Bỏ hết" chỉ tác động lên các dòng ĐANG NHÌN THẤY. Người test
   * hay lọc một nhóm rồi bấm chọn hết — nếu bấm mà nó tích luôn cả những mã bị
   * ẩn thì phiếu sinh ra sẽ thừa hàng chục mã ngoài ý muốn.
   */
  toggleAllFakeStock(picked) {
    this.getVisibleFakeStockItems().forEach((it) => {
      it.picked = !!picked;
    });
  },

  countPickedFakeStock() {
    return this.fakeStock.items.filter((it) => it.picked).length;
  },

  submitFakeStock() {
    if (this.fakeStock.isSaving) {
      return;
    }

    const picked = this.fakeStock.items.filter((it) => it.picked);
    if (picked.length === 0) {
      this.fakeStock.isError = true;
      this.fakeStock.message = "Chưa chọn mã hàng nào.";
      return;
    }

    const target = Number(this.fakeStock.target) || 0;
    if (target <= 0) {
      this.fakeStock.isError = true;
      this.fakeStock.message = "Mức tồn muốn nâng lên phải lớn hơn 0.";
      return;
    }

    if (String(this.fakeStock.password || "").trim() === "") {
      this.fakeStock.isError = true;
      this.fakeStock.message = "Nhập mật khẩu để mở khoá việc tạo phiếu.";
      return;
    }

    this.fakeStock.isSaving = true;
    this.fakeStock.message = "";
    this.fakeStock.isError = false;

    const formData = new FormData();
    formData.append("action", "tgs_pos_fake_stock_create");
    formData.append("nonce", window.posTailwindConfig?.nonce || "");
    formData.append("password", this.fakeStock.password);
    formData.append("target", target);
    formData.append(
      "skus",
      JSON.stringify(picked.map((it) => String(it.sku))),
    );

    fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      body: formData,
    })
      .then((res) => res.json())
      .then((data) => {
        if (!data?.success) {
          throw new Error(data?.data?.message || "Không tạo được phiếu điều chỉnh tồn.");
        }

        this.fakeStock.isError = false;
        this.fakeStock.message = data.data?.message || "Đã tạo phiếu điều chỉnh tồn.";
        this.fakeStock.password = "";

        if (typeof this.showToast === "function") {
          this.showToast("success", this.fakeStock.message);
        }

        /*
         * Tồn vừa đổi ở DB, nhưng cột "Tồn hiện tại" trong modal và lưới sản
         * phẩm ngoài quầy vẫn là số cũ. Nạp lại cả hai, nếu không người test sẽ
         * bấm tạo lần nữa vì tưởng chưa ăn.
         */
        this.fakeStock.loaded = false;
        this.loadFakeStockProducts();

        if (typeof this.loadProducts === "function") {
          this.loadProducts();
        }
      })
      .catch((err) => {
        this.fakeStock.isError = true;
        this.fakeStock.message = err.message || "Không tạo được phiếu điều chỉnh tồn.";
      })
      .finally(() => {
        this.fakeStock.isSaving = false;
      });
  },
};
