/**
 * POS Category Module - Category browsing, tree navigation, product listing by category
 */
window.posCategoryMethods = {
  // Category state
  expandedCategories: {},
  selectedCategoryPath: "",
  categoryStack: [],
  slideDirection: "left",
  slideKey: 0,
  totalPages: 1,
  totalCount: 0,

  async quickSearchProducts() {
    const term = this.productQuickSearch.trim();
    if (term.length < 2) {
      this.productQuickResults = [];
      this.productPage = 1;
      return;
    }
    this.isSearchingQuickProducts = true;
    try {
      const formData = new FormData();
      formData.append("action", "tgs_pos_search_products");
      formData.append("query", term);
      formData.append(
        "nonce",
        window.posTailwindConfig?.tgsNonce ||
          window.posTailwindConfig?.nonce ||
          "",
      );

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        {
          method: "POST",
          body: formData,
        },
      );
      const data = await response.json();
      if (data.success) {
        this.productQuickResults = (data.data.products || []).map((p) => ({
          ...p,
          id: p.tgs_product_id || p.id,
          stock_qty: p.stock_qty || 0,
        }));
      } else {
        this.productQuickResults = [];
      }
    } catch (err) {
      this.productQuickResults = [];
    } finally {
      this.isSearchingQuickProducts = false;
      this.productPage = 1;
    }
  },

  isTrackingProduct(product) {
    return (
      product?.is_tracking === true ||
      product?.is_tracking === 1 ||
      product?.is_tracking === "1" ||
      product?.isTracking === true ||
      product?.isTracking === 1 ||
      product?.isTracking === "1"
    );
  },

  isUnder24mProduct(product) {
    return (
      product?.is_under_24m === true ||
      product?.is_under_24m === 1 ||
      product?.is_under_24m === "1" ||
      product?.isUnder24m === true ||
      product?.isUnder24m === 1 ||
      product?.isUnder24m === "1"
    );
  },

  getFilteredProductsByMode(products) {
    if (!Array.isArray(products)) {
      return [];
    }

    if (this.productFilterMode === "strategic") {
      return products.filter((product) => this.isTrackingProduct(product));
    }

    if (this.productFilterMode === "under_24m") {
      // Server filters this through the global under-24m API source.
      return products;
    }

    return products;
  },

  isProductFilterActive(mode) {
    return this.productFilterMode === mode;
  },

  setProductFilter(mode) {
    const allowedModes = ["strategic", "under_24m", "all", "best_selling"];
    if (!allowedModes.includes(mode) || this.productFilterMode === mode) {
      return;
    }

    this.productFilterMode = mode;
    this.loadCategoryProducts(
      this.selectedCategoryId || 0,
      this.selectedCategoryPath || "",
      1,
    );
  },

  getGridProducts() {
    const list =
      this.productQuickSearch.trim().length >= 2
        ? this.productQuickResults
        : this.categoryProducts;

    return this.getFilteredProductsByMode(list);
  },

  getVisibleProducts() {
    const isQuickSearch = (this.productQuickSearch || "").trim().length >= 2;
    if (isQuickSearch) {
      const list = this.productQuickResults;
      const start = (this.productPage - 1) * (this.productPageSize || 24);
      return list.slice(start, start + (this.productPageSize || 24));
    }
    return this.categoryProducts;
  },

  totalProductPages() {
    const isQuickSearch = (this.productQuickSearch || "").trim().length >= 2;
    if (isQuickSearch) {
      const list = this.productQuickResults;
      return Math.max(1, Math.ceil(list.length / (this.productPageSize || 24)));
    }
    return this.totalPages || 1;
  },

  goProductPage(page) {
    const total = this.totalProductPages();
    if (page < 1 || page > total) return;
    this.loadCategoryProducts(
      this.selectedCategoryId || 0,
      this.selectedCategoryPath || "",
      page,
    );
  },

  loadCategories() {
    this.isLoadingCategories = true;
    const formData = new FormData();
    formData.append("action", "tgs_pos_get_categories");
    formData.append(
      "nonce",
      window.posTailwindConfig?.nonce ||
        window.posTailwindConfig?.tgsNonce ||
        "",
    );
    fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      body: formData,
    })
      .then((res) => res.json())
      .then((data) => {
        this.isLoadingCategories = false;
        if (data.success && Array.isArray(data.data)) {
          if (data.data.length > 0 && "children" in data.data[0]) {
            this.categories = data.data;
            this.categoryTree = data.data;
          } else {
            this.categories = data.data;
            this.categoryTree = this.buildCategoryTreeFlat(data.data);
          }
          this.selectedCategoryId = 0;
          this.selectedCategoryPath = "";
          this.loadCategoryProducts(0, "");
        }
      })
      .catch(() => {
        this.isLoadingCategories = false;
      });
  },

  buildCategoryTreeFlat(categories) {
    const byParent = {};
    categories.forEach((c) => {
      const p = c.parent_id || 0;
      if (!byParent[p]) byParent[p] = [];
      byParent[p].push({ ...c });
    });
    const result = [];
    const dfs = (pid, depth) => {
      (byParent[pid] || []).forEach((cat) => {
        result.push({ ...cat, depth });
        dfs(cat.id, depth + 1);
      });
    };
    dfs(0, 0);
    return result;
  },

  buildCategoryTree(categories) {
    if (categories.length > 0 && "children" in categories[0]) {
      return categories;
    }
    return this.buildCategoryTreeFlat(categories);
  },

  toggleCategory(path) {
    if (this.expandedCategories[path]) {
      delete this.expandedCategories[path];
    } else {
      this.expandedCategories[path] = true;
    }
    this.expandedCategories = { ...this.expandedCategories };
  },

  isCategoryExpanded(path) {
    return !!this.expandedCategories[path];
  },

  filteredCategoryTree() {
    const term = (this.categorySearch || "").toLowerCase();
    if (!term) return this.categoryTree;

    const filterTree = (nodes) => {
      const result = [];
      for (const node of nodes) {
        const nameMatch = (node.name || node.code || "")
          .toLowerCase()
          .includes(term);
        const filteredChildren = node.children ? filterTree(node.children) : [];

        if (nameMatch || filteredChildren.length > 0) {
          result.push({
            ...node,
            children: nameMatch ? node.children : filteredChildren,
          });
        }
      }
      return result;
    };

    return filterTree(this.categoryTree);
  },

  getFlattenedCategories() {
    const result = [];
    const term = (this.categorySearch || "").toLowerCase();

    const flatten = (nodes, depth, parentExpanded = true) => {
      if (!nodes) return;
      for (const node of nodes) {
        const isAllowed = this.isCategoryAllowed(node.path, depth);
        if (!isAllowed) continue;

        if (node.has_products_in_subtree === false) continue;

        const nameMatch =
          !term || (node.name || node.code || "").toLowerCase().includes(term);
        const hasMatchingChildren =
          term &&
          node.children &&
          this.hasMatchingDescendant(node.children, term);

        if (nameMatch || hasMatchingChildren) {
          result.push({
            ...node,
            depth,
            visible: parentExpanded,
          });

          if (node.children && node.children.length > 0) {
            const isExpanded = this.isCategoryExpanded(node.path) || !!term;
            flatten(node.children, depth + 1, parentExpanded && isExpanded);
          }
        }
      }
    };

    flatten(this.categoryTree, 0, true);
    return result.filter((n) => n.visible);
  },

  hasMatchingDescendant(nodes, term) {
    if (!nodes) return false;
    for (const node of nodes) {
      if (node.has_products_in_subtree === false) continue;
      if ((node.name || node.code || "").toLowerCase().includes(term)) {
        return true;
      }
      if (node.children && this.hasMatchingDescendant(node.children, term)) {
        return true;
      }
    }
    return false;
  },

  isCategoryAllowed(categoryPath, depth) {
    if (
      !this.selectedCategoryPaths ||
      this.selectedCategoryPaths.length === 0
    ) {
      return true;
    }

    if (this.selectedCategoryPaths.includes(categoryPath)) {
      return true;
    }

    for (const selectedPath of this.selectedCategoryPaths) {
      if (selectedPath.startsWith(categoryPath + "\\")) {
        return true;
      }
    }

    for (const selectedPath of this.selectedCategoryPaths) {
      if (categoryPath.startsWith(selectedPath + "\\")) {
        return true;
      }
    }

    return false;
  },

  selectCategoryFromModal(catId, catPath = "") {
    this.loadCategoryProducts(catId, catPath);
    this.showCategoryModal = false;
    this.categorySearch = "";
  },

  getCurrentSlideCategories() {
    const term = (this.categorySearch || "").toLowerCase();
    let cats;
    if (this.categoryStack.length === 0) {
      cats = (this.categoryTree || []).filter((c) => {
        if (c.has_products_in_subtree === false) return false;
        return this.isCategoryAllowed(c.path, 0);
      });
    } else {
      cats = this.categoryStack[this.categoryStack.length - 1].categories || [];
    }
    if (term) {
      cats = cats.filter((c) =>
        (c.name || c.code || "").toLowerCase().includes(term),
      );
    }
    return cats;
  },

  navigateToChildren(cat) {
    this.loadCategoryProducts(cat.id, cat.path);

    const children = (cat.children || []).filter((c) => {
      if (c.has_products_in_subtree === false) return false;
      return this.isCategoryAllowed(c.path, this.categoryStack.length + 1);
    });
    if (children.length > 0) {
      this.slideDirection = "left";
      this.slideKey++;
      this.categoryStack.push({
        parentPath: cat.path,
        parentName: cat.name || cat.code,
        parentId: cat.id,
        categories: children,
      });
    }
  },

  navigateBack() {
    if (this.categoryStack.length === 0) return;
    this.slideDirection = "right";
    this.slideKey++;
    this.categoryStack.pop();

    if (this.categoryStack.length > 0) {
      const parent = this.categoryStack[this.categoryStack.length - 1];
      this.loadCategoryProducts(parent.parentId, parent.parentPath);
    } else {
      this.loadCategoryProducts(0, "");
    }
  },

  getProductHeading() {
    const categoryName = this.selectedCategoryPath
      ? this.getCategoryName(this.selectedCategoryPath)
      : "";

    if (this.productFilterMode === "best_selling") {
      return categoryName
        ? `${categoryName} - Sản phẩm bán chạy`
        : "Sản phẩm bán chạy";
    }

    if (this.productFilterMode === "strategic") {
      return categoryName
        ? `${categoryName} - Sản phẩm chiến lược`
        : "Sản phẩm chiến lược";
    }

    if (this.productFilterMode === "under_24m") {
      return categoryName
        ? `${categoryName} - Sản phẩm 0-24 tháng`
        : "Sản phẩm 0-24 tháng";
    }

    return categoryName || "Tất cả sản phẩm";
  },

  getBackLabel() {
    if (this.categoryStack.length === 0) return "Tất cả danh mục";
    return this.categoryStack[this.categoryStack.length - 1].parentName;
  },

  getCategoryName(catIdOrPath) {
    if (!catIdOrPath || catIdOrPath === 0) return "Tất cả";

    if (typeof catIdOrPath === "string" && catIdOrPath !== "") {
      const findInTree = (nodes) => {
        for (const node of nodes) {
          if (node.path === catIdOrPath) return node.name || node.code;
          if (node.children) {
            const found = findInTree(node.children);
            if (found) return found;
          }
        }
        return null;
      };
      const name = findInTree(this.categoryTree);
      if (name) return name;
    }

    const cat = this.categoryTree.find((c) => c.id === catIdOrPath);
    return cat ? cat.name : "Danh mục";
  },

  loadCategoryProducts(catId, catPath = "", page = 1) {
    this.selectedCategoryId = catId;
    this.selectedCategoryPath = catPath || "";
    this.productPage = page;
    this.productQuickSearch = "";
    this.productQuickResults = [];
    this.isLoadingCategoryProducts = true;

    const formData = new FormData();
    formData.append("action", "tgs_pos_get_products_by_category");
    formData.append(
      "nonce",
      window.posTailwindConfig?.nonce ||
        window.posTailwindConfig?.tgsNonce ||
        "",
    );

    if (catPath) {
      formData.append("category_path", catPath);
    } else {
      formData.append("cat_id", catId);
    }
    formData.append("product_filter", this.productFilterMode || "all");
    formData.append("page", page);
    formData.append("per_page", this.productPageSize || 24);

    fetch(window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      body: formData,
    })
      .then((res) => res.json())
      .then((data) => {
        this.isLoadingCategoryProducts = false;
        if (data.success && data.data && Array.isArray(data.data.products)) {
          this.categoryProducts = data.data.products.map((p) => ({
            ...p,
            id: p.tgs_product_id || p.id,
            stock_qty: p.stock_qty || 0,
            barcodeMain: p.barcode_main || p.barcodeMain || "",
            tax: p.tax || 0,
            priceBeforeTax: p.price_before_tax || p.price || 0,
            image: p.image || window.posTailwindConfig?.placeholderImage || "",
          }));
          this.totalPages = data.data.total_pages || 1;
          this.totalCount = data.data.total_count || 0;
          if (catId === 0 && !catPath) this.allProductsLoaded = true;
        } else {
          this.categoryProducts = [];
          this.totalPages = 1;
          this.totalCount = 0;
        }
      })
      .catch(() => {
        this.isLoadingCategoryProducts = false;
        this.categoryProducts = [];
        this.totalPages = 1;
        this.totalCount = 0;
      });
  },

  /**
   * Chọn sản phẩm từ kết quả tìm kiếm
   */
  async selectProductFromSearch(product, options = {}) {
    const shouldKeepProductSearchOpen = options?.keepSearchOpen === true;
    const shouldAutoAddFromSearch = options?.source === "search";
    const shouldRefocusProductSearchAfterAdd =
      shouldAutoAddFromSearch && !shouldKeepProductSearchOpen;

    if (product.stock_qty <= 0) {
      this.showToast("warning", "Sản phẩm đã hết hàng");
      return false; // không chọn được → để caller giữ modal search mở
    }

    if (!product.is_tracking) {
      // Sản phẩm không tracking có con HSD → mở modal chọn HSD
      if (
        product.has_children_hsd &&
        typeof this.prepareHsdChildSelection === "function"
      ) {
        if (typeof this.enrichProductWithSaleUnitsSync === "function") {
          this.enrichProductWithSaleUnitsSync(product);
        }
        await this.prepareHsdChildSelection({
          ...product,
          _refocusProductSearchAfterAdd: shouldRefocusProductSearchAfterAdd,
          _keepProductSearchOpen: shouldKeepProductSearchOpen,
        });
        return true;
      }

      if (shouldAutoAddFromSearch) {
        // KHÔNG await enrich ở đây: Enter / double-click phải vào giỏ 0 giây.
        // addProductWithNearestLot() tự dựng ĐVT từ dữ liệu sẵn có.
        const added = await this.addProductWithNearestLot({
          ...product,
          isTracking: false,
          _refocusProductSearchAfterAdd: shouldRefocusProductSearchAfterAdd,
          _keepProductSearchOpen: shouldKeepProductSearchOpen,
        });

        // Không thêm được (hết tồn / giỏ đã ôm hết) → giữ danh sách tìm kiếm
        // để thu ngân chọn mã khác, và ĐỪNG báo "đã thêm".
        if (added === false) {
          return false;
        }

        if (typeof this.notifyProductAdded === "function") {
          this.notifyProductAdded(product, 1);
        }
        return true;
      }

      this.isPreparingQuantityModal = true;
      try {
        if (typeof this.enrichProductWithSaleUnitsSync === "function") {
          this.enrichProductWithSaleUnitsSync(product);
        }

        this.selectedProductForQty = {
          ...product,
          isTracking: false,
          _refocusProductSearchAfterAdd: false,
          _keepProductSearchOpen: shouldKeepProductSearchOpen,
        };
        this.quantityToAdd = 1;
        this.showQuantityModal = true;
      } finally {
        this.isPreparingQuantityModal = false;
      }
      return true;
    } else {
      if (typeof this.enrichProductWithSaleUnitsSync === "function") {
        this.enrichProductWithSaleUnitsSync(product);
      }
      await this.prepareTrackingProductSelection({
        ...product,
        isTracking: true,
        _refocusProductSearchAfterAdd: shouldRefocusProductSearchAfterAdd,
        _keepProductSearchOpen: shouldKeepProductSearchOpen,
      });
      return true;
    }
  },

  /**
   * Thêm sản phẩm với lot gần nhất (cho sản phẩm không tracking)
   */
  async addProductWithNearestLot(product) {
    // Sản phẩm có con HSD → chuyển sang modal HSD
    if (
      product.has_children_hsd &&
      typeof this.prepareHsdChildSelection === "function"
    ) {
      await this.prepareHsdChildSelection(product);
      return;
    }

    const shouldRefocusProductSearchAfterAdd =
      !!product?._refocusProductSearchAfterAdd;
    const shouldKeepProductSearchOpen = !!product?._keepProductSearchOpen;

    /*
     * Dựng ĐVT + giá NGAY, không chờ mạng.
     *
     * Trước đây chỗ này `await enrichProductWithSaleUnits()` — một request lấy
     * cấu hình ĐVT. Mạng chậm là thu ngân bấm Enter rồi ngồi nhìn, hàng chưa
     * vào giỏ. Nay dùng dữ liệu đã có trên dòng tìm kiếm (đã kèm ĐVT bán chính
     * + giá), vào giỏ tức thì; đồng bộ nền chỉnh lại sau nếu có lệch.
     */
    if (typeof this.enrichProductWithSaleUnitsSync === "function") {
      this.enrichProductWithSaleUnitsSync(product);
    }

    const tgs_product_id = product.tgs_product_id || product.id;
    product.tgsProductId = tgs_product_id;
    product.id = tgs_product_id;
    product.isTracking = false;
    product.stockQty = product.stock_qty ?? product.stockQty ?? 0;

    if (product.stockQty <= 0) {
      this.showToast("warning", "Sản phẩm đã hết hàng");
      return false;
    }

    const saleUnitRatio = Number(product.selectedSaleUnitRatio || 1) || 1;

    /*
     * CHẶN NGAY tại chỗ nếu giỏ đã ôm hết tồn.
     *
     * Trước đây chỉ kiểm tra stockQty > 0 nên bấm Enter liên tục vẫn thêm vượt
     * tồn (tồn 8 mà giỏ lên 9), rồi 1,2 giây sau đồng bộ nền mới kéo về 8 —
     * nhìn như hệ thống "nhận rồi lại nhả", thu ngân tưởng treo.
     * Kiểm tra này thuần local, không hỏi mạng nên vẫn 0 giây.
     */
    const usedAll = typeof this.getUsedQuantityForProduct === "function"
      ? this.getUsedQuantityForProduct(tgs_product_id)
      : 0;
    const available = Math.max(0, Number(product.stockQty || 0) - usedAll);

    if (available < saleUnitRatio) {
      const unitName = String(product.selectedSaleUnit || product.unit || "đơn vị");
      const held = typeof this.describeOtherTabsHolding === "function"
        ? this.describeOtherTabsHolding(tgs_product_id)
        : "";

      // Nói rõ CON SỐ để thu ngân hiểu ngay vì sao không thêm được nữa,
      // thay vì chỉ thấy dropdown đứng im.
      if (available <= 0) {
        this.showToast(
          "warning",
          held
            ? `Giỏ đang có ${usedAll}/${product.stockQty} — đã lấy hết tồn (${held})`
            : `Giỏ đang có ${usedAll}/${product.stockQty} — đã lấy hết tồn`,
        );
      } else {
        this.showToast(
          "warning",
          `Còn ${available} ${this.getBaseUnitLabel ? this.getBaseUnitLabel(product) : ""}`.trim()
            + `, không đủ 1 ${unitName}`,
        );
      }
      return false;
    }

    for (let i = 0; i < saleUnitRatio; i++) {
      const dummyBarcode = `NO_TRACK_${tgs_product_id}_${Date.now()}_${Math.random()
        .toString(36)
        .substr(2, 9)}_${i}`;
      this.addToCartWithLot(product, dummyBarcode);
    }
    // this.showToast("success", "Đã thêm sp vào giỏ hàng");

    if (
      shouldRefocusProductSearchAfterAdd &&
      typeof this.handleSuccessfulProductAdd === "function"
    ) {
      this.handleSuccessfulProductAdd();
      return;
    }

    if (
      shouldKeepProductSearchOpen &&
      typeof this.keepCompactSearchOpenAfterAdd === "function"
    ) {
      this.keepCompactSearchOpenAfterAdd();
      return;
    }

    // LUÔN dọn ô tìm kiếm sau khi thêm được hàng — kể cả nhánh giữ mở danh
    // sách. Để sót mã cũ là lần quét/dán sau bị nối chuỗi, tìm không ra.
    this.keyword = "";
    this.searchResults = [];
  },

  getMaxQuantityToAdd() {
    if (!this.selectedProductForQty) return 0;

    const productId =
      this.selectedProductForQty.tgs_product_id ||
      this.selectedProductForQty.id;
    const stockQty = this.selectedProductForQty.stock_qty || 0;
    const usedQty = this.getUsedQuantityForProduct(productId);
    return Math.max(0, stockQty - usedQty);
  },

  async confirmQuantitySelection() {
    if (!this.selectedProductForQty || this.quantityToAdd <= 0) {
      this.showQuantityModal = false;
      return;
    }

    const product = this.selectedProductForQty;
    const shouldRefocusProductSearchAfterAdd =
      !!product._refocusProductSearchAfterAdd;
    const shouldKeepProductSearchOpen = !!product._keepProductSearchOpen;
    const quantity = parseInt(this.quantityToAdd) || 1;
    const tgs_product_id = product.tgs_product_id || product.id;

    if (typeof this.enrichProductWithSaleUnitsSync === "function") {
      this.enrichProductWithSaleUnitsSync(product);
    }

    this.showQuantityModal = false;

    if (!shouldKeepProductSearchOpen) {
      this.keyword = "";
      this.searchResults = [];
    }

    product.tgsProductId = tgs_product_id;
    product.id = tgs_product_id;
    product.isTracking = false;
    product.is_tracking = false;
    product.stockQty = product.stock_qty ?? product.stockQty ?? 0;

    const usedQty = this.getUsedQuantityForProduct(tgs_product_id);
    const maxAvailable = product.stockQty - usedQty;

    if (quantity > maxAvailable) {
      this.showToast(
        "warning",
        `Chỉ còn ${maxAvailable} sản phẩm khả dụng (${usedQty} đang ở các tab khác)`,
      );
      this.selectedProductForQty = null;
      this.quantityToAdd = 1;
      return;
    }

    for (let i = 0; i < quantity; i++) {
      const dummyBarcode = `NO_TRACK_${tgs_product_id}_${Date.now()}_${Math.random()
        .toString(36)
        .substr(2, 9)}`;
      this.addToCartWithLot(product, dummyBarcode);
    }

    // this.showToast("success", `Đã thêm ${quantity} sp vào giỏ hàng`);
    this.selectedProductForQty = null;
    this.quantityToAdd = 1;

    if (
      shouldRefocusProductSearchAfterAdd &&
      typeof this.handleSuccessfulProductAdd === "function"
    ) {
      this.handleSuccessfulProductAdd();
      return;
    }

    if (
      shouldKeepProductSearchOpen &&
      typeof this.keepCompactSearchOpenAfterAdd === "function"
    ) {
      this.keepCompactSearchOpenAfterAdd();
    }
  },
};
