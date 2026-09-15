/**
 * POS Barcode Module - Barcode scanning (camera + manual input) & product search
 */
window.posBarcodeMethods = {
  // Barcode state
  lastInputTime: 0,
  barcodeBuffer: "",
  isBarcodeScan: false,
  decodedBarcode: "",
  isDecodingBarcode: false,
  isProcessingScannedBarcode: false,
  _pendingScanCode: "",
  _pendingScanAt: 0,
  _lastHandledScanCode: "",
  _lastHandledScanAt: 0,
  _inflightScanCode: "",
  _inflightScanAt: 0,
  _searchAbortController: null,
  _barcodeAbortController: null,

  // Search state
  keyword: "",
  searchResults: [],
  totalSearchCount: 0, // Tổng số kết quả tìm được (hiển thị "10 trong 36")
  isSearching: false,
  isResolvingSearch: false,
  // true khi đang hỏi server tồn & giá mới cho các dòng vừa hiện ra.
  // Sản phẩm lên ngay từ bộ nhớ, còn tồn/giá thì cập nhật sau vài trăm ms.
  searchStockSyncing: false,
  _pendingSearchOperations: 0,
  showCompactSearchModal: false,
  highlightedSearchIndex: 0,
  selectedSearchIndex: null,
  selectedSearchResultKeys: [],
  _compactSearchResizeActive: false,
  _compactSearchIgnoreOutsideClickUntil: 0,

  markCompactSearchResizeStart() {
    this._compactSearchResizeActive = true;
    this._compactSearchIgnoreOutsideClickUntil = 0;
  },

  markCompactSearchResizeEnd() {
    this._compactSearchResizeActive = false;
    this._compactSearchIgnoreOutsideClickUntil = Date.now() + 250;
  },

  shouldIgnoreCompactSearchOutsideClose() {
    return (
      this._compactSearchResizeActive ||
      Date.now() < Number(this._compactSearchIgnoreOutsideClickUntil || 0)
    );
  },

  handleCompactSearchOutsideClick() {
    if (this.shouldIgnoreCompactSearchOutsideClose()) {
      return;
    }

    this.keyword = "";
  },

  /*
   * BẤM LẠI VÀO Ô TÌM KIẾM = KHÔNG xóa từ khoá đang gõ.
   *
   * Ô input nằm NGOÀI dropdown kết quả, nên click.away của dropdown coi cú bấm
   * vào input là "bấm ra ngoài" → handleCompactSearchOutsideClick() xóa keyword,
   * mất luôn chữ đang gõ (rất khó chịu khi muốn bấm vào gõ bổ sung). Đặt cờ bỏ
   * qua ngay ở mousedown (chạy TRƯỚC sự kiện click mà .away lắng nghe) để lần
   * đóng-ngoài này không xóa. Chỉ áp cho cú bấm vào chính ô input; bấm ra chỗ
   * khác vẫn xóa như cũ. Focus vẫn select() (bôi đen) như bình thường.
   */
  markCompactSearchInputInteract() {
    this._compactSearchIgnoreOutsideClickUntil = Date.now() + 400;
  },

  getCompactSearchSelectionKey(product, index = -1) {
    const key =
      product?.id ||
      product?.tgs_product_id ||
      product?.sku ||
      product?.barcodeMain ||
      product?.barcode_main ||
      index;
    return String(key ?? "");
  },

  clearCompactSearchSelection() {
    this.selectedSearchResultKeys = [];
    this.selectedSearchIndex = null;
  },

  isCompactSearchRowSelected(index, product) {
    const key = this.getCompactSearchSelectionKey(product, index);
    return this.selectedSearchResultKeys.includes(key);
  },

  toggleCompactSearchRowSelection(index, product) {
    const key = this.getCompactSearchSelectionKey(product, index);
    const next = Array.isArray(this.selectedSearchResultKeys)
      ? [...this.selectedSearchResultKeys]
      : [];
    const existingIndex = next.indexOf(key);

    if (existingIndex >= 0) {
      next.splice(existingIndex, 1);
    } else {
      next.push(key);
    }

    this.selectedSearchResultKeys = next;
    this.selectedSearchIndex = index;
    this.highlightedSearchIndex = index;

    /*
     * TRẢ CON TRỎ VỀ Ô TÌM KIẾM sau khi click chọn dòng.
     *
     * Phím Enter được bắt bằng x-on:keydown gắn TRÊN Ô INPUT. Click vào một
     * dòng trong dropdown làm ô mất focus → bấm Enter không ai nhận, thu ngân
     * tưởng hệ thống lỗi. Đưa focus về là Enter chạy lại bình thường, đồng thời
     * gõ tiếp mã khác cũng không phải click lại vào ô.
     */
    this._refocusSearchAfterRowClick();
  },

  /** Đưa con trỏ về ô tìm kiếm mà KHÔNG bôi đen (giữ nguyên từ khoá đang gõ) */
  _refocusSearchAfterRowClick() {
    clearTimeout(this._refocusAfterRowClickTimer);
    this._refocusAfterRowClickTimer = setTimeout(() => {
      try {
        // Trang có 2 thẻ trùng id="barcode-search-input" (layout compact +
        // layout cũ) — lấy thẻ đang hiển thị, không dùng getElementById.
        const inputs = Array.from(
          document.querySelectorAll("#barcode-search-input"),
        ).filter((el) => el && el.offsetParent !== null);
        const input = inputs[0] || document.getElementById("barcode-search-input");
        if (input) {
          input.focus({ preventScroll: true });
        }
      } catch (e) {}
    }, 0);
  },

  getSelectedCompactSearchProducts() {
    const selectedKeys = Array.isArray(this.selectedSearchResultKeys)
      ? this.selectedSearchResultKeys
      : [];
    const results = Array.isArray(this.searchResults) ? this.searchResults : [];

    if (selectedKeys.length > 0) {
      return results.filter((product, index) =>
        selectedKeys.includes(this.getCompactSearchSelectionKey(product, index)),
      );
    }

    if (
      this.selectedSearchIndex !== null &&
      this.selectedSearchIndex >= 0 &&
      results[this.selectedSearchIndex]
    ) {
      return [results[this.selectedSearchIndex]];
    }

    if (results[this.highlightedSearchIndex]) {
      return [results[this.highlightedSearchIndex]];
    }

    return [];
  },

  async addSelectedCompactSearchProducts(options = {}) {
    const products = this.getSelectedCompactSearchProducts();
    if (products.length === 0) {
      return 0;
    }

    const keepSearchOpen = options?.keepSearchOpen === true;
    const autoClosableProducts = [];
    const skippedProducts = [];

    products.forEach((product) => {
      const requiresFollowup =
        !!product?.is_tracking || !!product?.isTracking || !!product?.has_children_hsd;
      if (requiresFollowup && products.length > 1) {
        skippedProducts.push(product);
        return;
      }
      autoClosableProducts.push(product);
    });

    // Đếm số dòng THẬT SỰ vào giỏ để chỗ gọi biết có nên dọn ô tìm kiếm không.
    // Hết tồn / ĐVT không còn giá → selectProductFromSearch trả false.
    let addedCount = 0;

    for (let index = 0; index < autoClosableProducts.length; index += 1) {
      const product = autoClosableProducts[index];
      const isLastProduct = index === autoClosableProducts.length - 1;

      const ok = await this.selectProductFromSearch(product, {
        source: "search",
        keepSearchOpen: keepSearchOpen || !isLastProduct,
      });
      if (ok !== false) {
        addedCount += 1;
      }
    }

    if (skippedProducts.length > 0) {
      this.showToast(
        "warning",
        "Đã bỏ qua sản phẩm cần chọn thêm HSD/lô khi thao tác chọn nhiều.",
      );
    }

    if (keepSearchOpen) {
      this.clearCompactSearchSelection();
    }

    return addedCount;
  },

  beginSearchLoading() {
    this._pendingSearchOperations = (this._pendingSearchOperations || 0) + 1;
    this.isSearching = true;
    this.isResolvingSearch = true;
  },

  endSearchLoading() {
    this._pendingSearchOperations = Math.max(
      0,
      (this._pendingSearchOperations || 0) - 1,
    );

    if (this._pendingSearchOperations === 0) {
      this.isSearching = false;
      this.isResolvingSearch = false;
    }
  },

  normalizeSearchCode(value = "") {
    return String(value || "").trim().toLowerCase();
  },

  markPendingScan(query = "") {
    this._pendingScanCode = this.normalizeSearchCode(query);
    this._pendingScanAt = Date.now();
  },

  clearPendingScan(query = "") {
    const normalizedQuery = this.normalizeSearchCode(query);
    if (!normalizedQuery || this._pendingScanCode === normalizedQuery) {
      this._pendingScanCode = "";
      this._pendingScanAt = 0;
    }
  },

  hasRecentHandledScan(query = "", ttlMs = 800) {
    const normalizedQuery = this.normalizeSearchCode(query);
    if (!normalizedQuery || !this._lastHandledScanCode) {
      return false;
    }

    return (
      normalizedQuery === this._lastHandledScanCode &&
      Date.now() - Number(this._lastHandledScanAt || 0) < ttlMs
    );
  },

  hasPendingScan(query = "", ttlMs = 1200) {
    const normalizedQuery = this.normalizeSearchCode(query);
    if (!normalizedQuery || !this._pendingScanCode) {
      return false;
    }

    return (
      normalizedQuery === this._pendingScanCode &&
      Date.now() - Number(this._pendingScanAt || 0) < ttlMs
    );
  },

  hasInflightScan(query = "", ttlMs = 2000) {
    const normalizedQuery = this.normalizeSearchCode(query);
    if (!normalizedQuery || !this._inflightScanCode) {
      return false;
    }

    return (
      normalizedQuery === this._inflightScanCode &&
      Date.now() - Number(this._inflightScanAt || 0) < ttlMs
    );
  },

  beginInflightScan(query = "") {
    this._inflightScanCode = this.normalizeSearchCode(query);
    this._inflightScanAt = Date.now();
  },

  clearInflightScan(query = "", cooldownMs = 450) {
    const normalizedQuery = this.normalizeSearchCode(query);
    if (!normalizedQuery || this._inflightScanCode !== normalizedQuery) {
      return;
    }

    this._lastHandledScanCode = normalizedQuery;
    this._lastHandledScanAt = Date.now();

    window.setTimeout(() => {
      if (
        this._inflightScanCode === normalizedQuery &&
        Date.now() - Number(this._inflightScanAt || 0) >= cooldownMs
      ) {
        this._inflightScanCode = "";
        this._inflightScanAt = 0;
      }
    }, cooldownMs);
  },

  shouldSkipAutoSelectForQuery(query = "") {
    return this.hasRecentHandledScan(query) || this.hasInflightScan(query);
  },

  /**
   * Từ khoá có phải là BARCODE của sản phẩm này không.
   *
   * - Trùng khít barcode  → đúng là quét máy, nhận ngay dù mã ngắn.
   * - Barcode CHỨA từ khoá → vẫn nhận, nhưng phải đủ dài (>= AUTO_ADD_MIN_LEN)
   *   để vài ký tự lẻ gõ tay không vô tình khớp trúng một barcode nào đó.
   */
  AUTO_ADD_BARCODE_MIN_LEN: 6,

  queryMatchesBarcode(product, query = "") {
    const q = this.normalizeSearchCode(query).replace(/\s+/g, "");
    if (!q) return false;

    const barcodes = [product?.barcode_main, product?.barcodeMain, product?.barcode]
      .map((b) => this.normalizeSearchCode(b).replace(/\s+/g, ""))
      .filter(Boolean);

    if (barcodes.some((b) => b === q)) {
      return true;
    }

    if (q.length < this.AUTO_ADD_BARCODE_MIN_LEN) {
      return false;
    }

    return barcodes.some((b) => b.includes(q));
  },

  async autoSelectSingleSearchResult(product, query = "") {
    if (!product || typeof this.selectProductFromSearch !== "function") {
      return false;
    }

    const normalizedQuery = this.normalizeSearchCode(query);

    /*
     * CHỈ chặn khi ĐANG có lần thêm cùng mã chạy dở (chống máy quét bắn 2 lần
     * trong tích tắc).
     *
     * BỎ chặn "vừa xử lý mã này xong" (hasRecentHandledScan): thu ngân chủ động
     * gõ/dán lại cùng một mã là muốn thêm cái NỮA. Giữ chặn đó thì tìm ra đúng
     * 1 kết quả mà vẫn phải mở dropdown bấm tay — chính là lỗi đang gặp.
     */
    if (this.hasInflightScan(normalizedQuery)) {
      return false;
    }

    /*
     * CHỈ BARCODE MỚI ĐƯỢC TỰ VÀO GIỎ.
     *
     * Khớp theo TÊN hay MÃ HÀNG thì chỉ hiện gợi ý, để thu ngân nhìn rồi tự
     * chọn. Lý do: gõ dở mã hàng cũng có lúc ra đúng 1 kết quả — như ca thật ở
     * cửa hàng, gõ "95" ra mỗi "Túi xe đua mã 3L090-95" (khớp TÊN) là hàng tự
     * nhảy vào giỏ, thu ngân không gõ thêm được ký tự nào để tìm mã 954004.
     *
     * Quét barcode thì khác: máy bắn ra nguyên mã, ra đúng 1 kết quả nghĩa là
     * đúng món khách đưa → vào giỏ luôn cho nhanh.
     */
    if (!this.queryMatchesBarcode(product, query)) {
      this.showCompactSearchModal = true;
      this.highlightedSearchIndex = 0;
      return false;
    }

    /*
     * HẾT TỒN → KHÔNG tự thêm, mà MỞ DANH SÁCH GỢI Ý cho nhân viên nhìn.
     *
     * Trước đây vẫn tự thêm rồi dội cảnh báo "Sản phẩm đã hết hàng", danh sách
     * đóng luôn. Quét xong chỉ thấy đúng một dòng cảnh báo, không kịp đọc tên
     * hàng để biết mình vừa quét trúng cái gì.
     *
     * Nay giữ danh sách mở, dòng đó nằm sẵn (cột Tồn hiện đỏ), thu ngân có
     * khoảng lặng để đối chiếu tên hàng rồi tự quyết định.
     */
    const stock = Number(product?.stock_qty ?? product?.stockQty ?? 0);
    if (!(stock > 0)) {
      this.showCompactSearchModal = true;
      this.highlightedSearchIndex = 0;
      if (typeof this.showToast === "function") {
        // DÙNG LẠI đúng thông báo vàng của selectProductFromSearch.
        // Cùng một tình huống thì phải cùng một thông báo — đẻ thêm kiểu mới
        // chỉ làm nhân viên phải học lại.
        this.showToast("warning", "Sản phẩm đã hết hàng");
      }
      return false;
    }

    this.beginInflightScan(normalizedQuery);
    this.clearPendingScan(normalizedQuery);

    try {
      /*
       * Trả về ĐÚNG kết quả của selectProductFromSearch.
       *
       * Bản cũ luôn `return true` kể cả khi thêm thất bại (hết tồn, ĐVT không
       * còn giá…) → chỗ gọi tưởng đã thêm xong nên dọn sạch ô tìm kiếm và đóng
       * danh sách, nhân viên mất luôn kết quả vừa tìm.
       */
      // Tìm ra việc: đánh dấu lần tìm vừa rồi có chọn được hàng
      if (window.tgsPosActivity) {
        window.tgsPosActivity.markSearchPicked();
      }

      const added = await this.selectProductFromSearch(product, { source: "search" });
      return added !== false;
    } finally {
      this.clearInflightScan(normalizedQuery);
    }
  },

  isLikelyProductCode(query = "") {
    return /^[a-z0-9._-]{4,}$/i.test(String(query || "").trim());
  },

  getExactProductSearchMatch(products = [], query = "") {
    if (!Array.isArray(products) || products.length === 0) {
      return null;
    }

    const normalizedQuery = this.normalizeSearchCode(query);
    if (!normalizedQuery || !this.isLikelyProductCode(normalizedQuery)) {
      return null;
    }

    const exactMatches = products.filter((product) => {
      const candidates = [product?.barcode_main, product?.barcodeMain, product?.sku];
      return candidates.some(
        (candidate) => this.normalizeSearchCode(candidate) === normalizedQuery,
      );
    });

    return exactMatches.length === 1 ? exactMatches[0] : null;
  },

  async autoHandleExactProductMatch(product) {
    if (!product) {
      return false;
    }

    const nextProduct = {
      ...product,
      _refocusProductSearchAfterAdd: true,
    };

    // Đồng bộ hành vi với click từ danh sách: tracking => modal lot,
    // có HSD con => modal HSD, không tracking => modal số lượng.
    if (typeof this.selectProductFromSearch === "function") {
      await this.selectProductFromSearch(nextProduct, { source: "search" });
      return true;
    }

    return false;
  },

  resetBarcodeSearchState() {
    clearTimeout(this.searchTimeout);
    this.barcodeBuffer = "";
    this.isBarcodeScan = false;
    this.clearPendingScan();
    this.keyword = "";
    this.searchResults = [];
    this.isSearching = false;
    this.isResolvingSearch = false;
    this._pendingSearchOperations = 0;
    this.showCompactSearchModal = false;
    this.highlightedSearchIndex = 0;
    this.clearCompactSearchSelection();
    this.clearBarcodeSearchInputs();
  },

  /** Đồng bộ state Alpine và giá trị DOM của mọi biến thể ô tìm kiếm. */
  clearBarcodeSearchInputs() {
    try {
      document
        .querySelectorAll("#barcode-search-input")
        .forEach((input) => { input.value = ""; });
    } catch (e) {}
  },

  handleSuccessfulProductAdd() {
    this.resetBarcodeSearchState();

    clearTimeout(this._refocusProductSearchTimer);
    this._refocusProductSearchTimer = setTimeout(() => {
      if (typeof this.focusProductSearch === "function") {
        this.focusProductSearch();
      } else if (typeof this._focusProductSearch === "function") {
        this._focusProductSearch();
      }
    }, 180);
  },

  /**
   * Giữ nguyên dropdown sau thao tác "Chọn" để có thể thêm nhiều mặt hàng.
   * Luồng quét mã và "Chọn và thoát" không gọi hàm này nên vẫn dọn
   * ô tìm kiếm như cũ. Bôi đen từ khóa để lần gõ/quét tiếp ghi đè,
   * không nối mã mới vào từ khóa hiện tại.
   */
  keepCompactSearchOpenAfterAdd() {
    this.showCompactSearchModal = true;

    clearTimeout(this._refocusProductSearchTimer);
    this._refocusProductSearchTimer = setTimeout(() => {
      const input = Array.from(
        document.querySelectorAll("#barcode-search-input"),
      ).find((element) => element && element.offsetParent !== null);

      if (!input) return;
      input.focus({ preventScroll: true });
      input.select();
    }, 80);
  },

  /**
   * Initialize barcode scanner modal
   */
  initBarcodeCaptureModal() {
    // Modal initialization is handled in HTML template via html5-qrcode library
  },

  /**
   * Open barcode scanner modal
   */
  openBarcodeCapture() {
    // Giữ ô tìm kiếm hiện tại làm đích nhận mã trước khi camera mở. Trên mobile
    // Bootstrap sẽ chuyển focus vào modal, nhưng callback camera vẫn ghi mã vào
    // đúng ô này; khi modal đóng, trình duyệt cũng trả focus về đúng chỗ.
    const barcodeInput = Array.from(
      document.querySelectorAll("#barcode-search-input"),
    ).find((input) => input && input.offsetParent !== null);
    if (barcodeInput) {
      try {
        barcodeInput.focus({ preventScroll: true });
        barcodeInput.select();
      } catch (e) {}
    }

    if (!this.cameraEnabled) {
      this.showToast("warning", "Quét camera đang tắt trong Cấu hình POS");
      return;
    }
    const modalEl = document.getElementById("barcodeCaptureModal");
    if (modalEl) {
      const modal = new bootstrap.Modal(modalEl);
      modal.show();
    }
  },

  /**
   * Process scanned barcode from camera scanner
   */
  async handleScannedBarcode(barcode) {
    if (!barcode) return;

    const cleanBarcode = String(barcode)
      .replace(/[\u0000-\u001f\u007f]/g, "")
      .trim();
    if (!cleanBarcode) return;

    // Camera có thể phát onSuccess thêm một nhịp trước khi modal đóng hẳn.
    // Không khởi động tìm kiếm thứ hai trong lúc lần đầu còn chạy.
    if (this.isProcessingScannedBarcode) return;

    // Nhịp lặp đến ngay sau khi lần đầu đã thêm xong: chỉ dọn ô, tuyệt đối
    // không dựng lại một trạng thái tìm kiếm rỗng với chính barcode vừa quét.
    if (this.hasRecentHandledScan(cleanBarcode)) {
      this.finishAutoAddedSearch();
      return;
    }

    this.isProcessingScannedBarcode = true;
    try {
      // Một số đầu đọc gắn CR/LF hoặc ký tự điều khiển vào cuối mã. Chúng không
      // nhìn thấy trong input nhưng làm so khớp barcode đầy đủ thất bại.
      this.keyword = cleanBarcode;
      this.markPendingScan(this.keyword);
      const barcodeInput = Array.from(
        document.querySelectorAll("#barcode-search-input"),
      ).find((input) => input && input.offsetParent !== null);
      if (barcodeInput) {
        barcodeInput.value = this.keyword;
        barcodeInput.focus({ preventScroll: true });
      }

      /*
       * ƯU TIÊN RAM TRƯỚC MẠNG.
       *
       * Barcode sản phẩm thường đã nằm trong allProducts, nên không cần chờ
       * request kiểm tra mã lô. Chỉ khi RAM hoàn toàn không có kết quả mới hỏi
       * server; nhánh đó vẫn giữ đủ mã lô/HSD và sản phẩm global mới tạo.
       */
      let hasLocalMatch = false;
      const localSearch = window.posProductSimpleSearch;
      if (localSearch) {
        if (!localSearch.isReady()) {
          this.isResolvingSearch = true;
          await localSearch.loadAllProducts();
        }
        if (localSearch.isReady()) {
          // Probe nhẹ, dừng ngay khi gặp mã; không sort/render cả danh sách hai lần.
          const compactCode = localSearch.deburrText(this.keyword).replace(/\s+/g, "");
          hasLocalMatch = localSearch.allProducts.some((product) => {
            const sku = product._sSku ?? localSearch.deburrText(product.sku);
            const barcode = product._sBarcode ?? localSearch.deburrText(product.barcode_main);
            return sku.includes(compactCode) || barcode.includes(compactCode);
          });
        }
      }

      if (hasLocalMatch) {
        await this.addFirstLocalMatchToCart(this.keyword);
      } else {
        // Không có trong RAM: kiểm tra mã lô/HSD; nếu không phải mã lô thì hàm
        // này tự fallback sang tìm sản phẩm thường trên server.
        await this.processBarcodeInput(this.keyword);
      }

      // Cả nhánh sản phẩm thường và mã lô đều dọn keyword khi đã thêm thành
      // công. Ghi nhận mã vừa xử lý để bỏ nhịp onSuccess lặp của camera.
      if (String(this.keyword || "").trim() === "") {
        this._lastHandledScanCode = this.normalizeSearchCode(cleanBarcode);
        this._lastHandledScanAt = Date.now();
        this.clearBarcodeSearchInputs();
      }
    } finally {
      this.isProcessingScannedBarcode = false;
    }
  },

  /**
   * Handle barcode keydown for detecting scan patterns
   */
  handleBarcodeKeydown(e) {
    if (
      this.shouldShowCompactSearchModal &&
      this.shouldShowCompactSearchModal() &&
      ["ArrowDown", "ArrowUp", "Enter", "Escape"].includes(e.key)
    ) {
      this.handleCompactSearchKeydown(e);
      return;
    }

    const now = Date.now();
    const timeDiff = now - this.lastInputTime;

    if (e.key === "Enter") {
      e.preventDefault();
      clearTimeout(this.searchTimeout);
      // Máy quét kết thúc bằng Enter nhưng modal search chưa kịp mở:
      // tìm LOCAL theo mã vừa quét rồi tự thêm sản phẩm khớp vào giỏ.
      const scanned = String(e?.target?.value || this.keyword || "").trim();
      if (scanned) {
        this.keyword = scanned;
        this.markPendingScan(scanned);
        this.addFirstLocalMatchToCart(scanned);
      } else {
        /*
         * Ô TÌM HÀNG ĐANG TRỐNG MÀ BẤM ENTER = MUỐN THANH TOÁN.
         *
         * Con trỏ nằm sẵn ở ô này cả ca bán để hứng máy quét. Quét xong, ô
         * trống trở lại — lúc đó Enter chỉ còn một nghĩa: chốt đơn. Bắt luôn
         * ở đây thì thu ngân không phải rời tay khỏi bàn phím, cũng không phải
         * bấm ra ngoài ô rồi mới Enter được.
         *
         * Có mã trong ô thì tuyệt đối KHÔNG chốt đơn — đó vẫn là thao tác quét
         * hàng, chốt nhầm là ra đơn thiếu món.
         */
        this.startCheckoutFromEnter();
      }
      this.barcodeBuffer = "";
      this.isBarcodeScan = false;
      return;
    }

    if (timeDiff < 50) {
      this.isBarcodeScan = true;
    }
    this.lastInputTime = now;
  },

  /**
   * Máy quét dùng chung luồng tìm kiếm với nhập tay.
   * Mã còn tồn và khớp barcode duy nhất vẫn tự vào giỏ; mã hết tồn được giữ lại
   * trong danh sách để người bán thấy đúng tên hàng và số tồn.
   */
  async addFirstLocalMatchToCart(query) {
    const normalizedQuery = this.normalizeSearchCode(query);
    if (
      !normalizedQuery ||
      this.hasRecentHandledScan(normalizedQuery) ||
      this.hasInflightScan(normalizedQuery)
    ) {
      return;
    }

    this.keyword = String(query || "").trim();
    if (typeof this.searchProducts === "function") {
      await this.searchProducts();
    }
  },

  /**
   * Handle search input changes
   */
  handleSearchInput(e) {
    if (this.isProcessingScannedBarcode) {
      return;
    }

    const nextValue = String(e?.target?.value || "");
    const trimmedNextValue = nextValue.trim();

    if (trimmedNextValue.length === 0) {
      this.isSearching = false;
      this.isResolvingSearch = false;
      this._pendingSearchOperations = 0;
      this.showCompactSearchModal = false;
      this.highlightedSearchIndex = 0;
      this.clearCompactSearchSelection();
    }

    // Máy quét barcode gửi cả chuỗi rất nhanh rồi kết thúc bằng Enter.
    // Ta KHÔNG gọi server nữa — mọi input (gõ tay hay quét) đều tìm LOCAL
    // trong mảng 20k SP (đã có sẵn tên/SKU/barcode). Nhanh, không truy vấn DB.
    clearTimeout(this.searchTimeout);
    const delay = this.isBarcodeScan ? 60 : 0;
    this.searchTimeout = setTimeout(() => {
      this.keyword = e.target.value;
      const trimmedKeyword = this.keyword.trim();

      if (trimmedKeyword.length >= 2) {
        if (this.isBarcodeScan) {
          this.markPendingScan(trimmedKeyword);
        }
        this.showCompactSearchModal = true;
        this.searchProducts();
      } else {
        this.searchResults = [];
        this.isSearching = false;
        this.isResolvingSearch = false;
        this.showCompactSearchModal = false;
        this.clearCompactSearchSelection();
      }
    }, delay);
  },

  /**
   * Xử lý input barcode (lot barcode hoặc main barcode)
   */
  async processBarcodeInput(barcode) {
    if (!barcode) return;

    if (this._barcodeAbortController) {
      this._barcodeAbortController.abort();
    }
    this._barcodeAbortController = new AbortController();
    this.beginSearchLoading();
    let shouldFallbackToProductSearch = false;

    try {
      const formData = new FormData();
      formData.append("action", "tgs_pos_search_by_lot_barcode");
      formData.append("barcode", barcode);
      formData.append("nonce", window.posTailwindConfig?.tgsNonce || "");

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        {
          method: "POST",
          body: formData,
          signal: this._barcodeAbortController.signal,
        },
      );

      const data = await response.json();

      if (data.success) {
        const p = data.data;
        const tab = this.getCurrentTab();

        // Kết quả là sản phẩm con HSD (quét special_barcode/SKU) — thêm trực tiếp vào giỏ
        if (p.is_hsd_child && !p.lot_barcode) {
          const childProduct = {
            id: p.tgs_product_id,
            tgs_product_id: p.tgs_product_id,
            tgsProductId: p.tgs_product_id,
            name: p.product_name,
            price: p.price,
            priceBeforeTax: p.price_before_tax || p.price,
            tax: p.tax || 0,
            tax_missing: !!(p.tax_missing || p.taxMissing),
            image: p.image,
            barcode_main: p.barcode_main || '',
            barcodeMain: p.barcode_main || '',
            sku: p.sku || '',
            is_tracking: false,
            isTracking: false,
            is_hsd_child: true,
            hsd: p.hsd,
            hsd_display: p.hsd_display,
            stock_qty: p.stock_qty || 0,
            stockQty: p.stock_qty || 0,
            parentProductId: p.parent_product_id || null,
            is_under_24m: p.is_under_24m ?? 0,
            isUnder24m: p.is_under_24m == 1 || p.isUnder24m || false,
          };
          if (typeof this.enrichProductWithSaleUnits === "function") {
            await this.enrichProductWithSaleUnits(childProduct);
          }
          const dummyBarcode = `NO_TRACK_${p.tgs_product_id}_${Date.now()}_${Math.random().toString(36).substr(2, 9)}`;
          this.addToCartWithLot(childProduct, dummyBarcode);
          this.showCartFlash(p.tgs_product_id);
          this.handleSuccessfulProductAdd();
          return;
        }

        const existingItem = tab.cart.find(
          (item) => item.productId === p.tgs_product_id,
        );
        if (existingItem && existingItem.lotBarcodes.includes(p.lot_barcode)) {
          this.showToast("warning", "Mã này đã có trong giỏ");
          this.barcodeBuffer = "";
          this.isBarcodeScan = false;
          this.keyword = "";
          this.searchResults = [];
          return;
        }

        if (this.isLotUsedInOtherTabs(p.lot_barcode, tab.id)) {
          this.showToast(
            "warning",
            "Mã này đang ở hóa đơn khác, không thể thêm.",
          );
          this.barcodeBuffer = "";
          this.isBarcodeScan = false;
          this.keyword = "";
          this.searchResults = [];
          return;
        }

        const productObj = {
          id: p.tgs_product_id,
          tgs_product_id: p.tgs_product_id,
          name: p.product_name,
          price: p.price,
          image: p.image,
          barcode_main: p.barcode_main,
          barcodeMain: p.barcode_main || "",
          tax: p.tax || 0,
          is_tracking: p.is_tracking,
          isTracking: !!p.is_tracking,
          stock_qty: p.stock_qty || 1,
          lot_barcode: p.lot_barcode,
          sku: p.sku || "",
          parentProductId: p.parent_product_id || null,
          is_under_24m: p.is_under_24m ?? 0,
          isUnder24m: p.is_under_24m == 1 || p.isUnder24m || false,
        };

        const lotDetail = this.buildLotDetail(
          {
            lot_id: p.lot_id || 0,
            barcode: p.lot_barcode,
            lot_code: p.lot_code || "",
            mfg_date: p.mfg_date || "",
            exp_date: p.exp_date || "",
            days_remaining: p.days_remaining || null,
            is_active: true,
          },
          productObj,
        );

        this.addToCartWithLot(productObj, p.lot_barcode, lotDetail);
        this.showCartFlash(p.tgs_product_id);

        this.handleSuccessfulProductAdd();
        return;
      }

      const errorCode = data?.data?.error_code || "";
      if (errorCode && errorCode !== "lot_not_found") {
        this.showToast("warning", data?.data?.message || "Mã không hợp lệ");
        this.barcodeBuffer = "";
        this.isBarcodeScan = false;
        this.keyword = "";
        this.searchResults = [];
        return;
      }

      shouldFallbackToProductSearch = true;
    } catch (error) {
      if (error?.name === "AbortError") {
        return;
      }

      console.error("Error searching lot barcode:", error);
      shouldFallbackToProductSearch = true;
    } finally {
      if (shouldFallbackToProductSearch) {
        await this.searchProducts();
      }
      this.endSearchLoading();
    }
  },

  /**
   * Mã khuyến mãi / hàng tặng: SKU kết thúc bằng "Z" (vd Q00190162Z),
   * tên thường bắt đầu bằng "(Z) KM ...".
   */
  isPromotionSearchItem(product) {
    const sku = String(product?.sku || "").trim();
    if (sku && /z$/i.test(sku)) {
      return true;
    }

    return /^\(z\)/i.test(String(product?.name || "").trim());
  },

  /**
   * Sắp xếp kết quả tìm kiếm theo thứ tự có ích cho NVBH:
   *   1. Khớp chính xác SKU / barcode đang gõ (không bao giờ bị đẩy xuống)
   *   2. Hàng còn tồn
   *   3. Hàng bán thường (mã KM / hàng tặng xuống cuối)
   * Trong cùng một bậc thì giữ nguyên thứ tự gốc của nguồn dữ liệu.
   */
  sortSearchResultsForSale(products, query = "") {
    if (!Array.isArray(products) || products.length < 2) {
      return Array.isArray(products) ? products : [];
    }

    const normalizedQuery = String(query || "")
      .trim()
      .toLowerCase();

    const rank = (product) => {
      const sku = String(product?.sku || "")
        .trim()
        .toLowerCase();
      const barcode = String(product?.barcodeMain || product?.barcode_main || "")
        .trim()
        .toLowerCase();

      if (normalizedQuery && (sku === normalizedQuery || barcode === normalizedQuery)) {
        return 0;
      }

      const hasStock = Number(product?.stock_qty ?? product?.stockQty ?? 0) > 0;
      const isPromo = this.isPromotionSearchItem(product);

      if (hasStock) {
        return isPromo ? 2 : 1;
      }

      return isPromo ? 4 : 3;
    };

    // Array.prototype.sort ổn định (ES2019) nên các mục cùng bậc giữ nguyên thứ tự.
    return [...products].sort((a, b) => rank(a) - rank(b));
  },

  /**
   * Merge TỒN + GIÁ + ĐVT realtime từ DB vào kết quả search đang hiển thị.
   * Chạy SONG SONG, không ảnh hưởng tốc độ search (search vẫn 0s).
   * - Debounce 350ms: chỉ gọi khi NGƯNG gõ (không phải mỗi phím).
   * - Hủy request cũ (AbortController) khi có request mới → không xếp hàng chồng chất.
   * - Chỉ query cho ~50 SKU đang hiển thị.
   */
  mergeRealtimeStockForResults(queryAtRequest) {
    clearTimeout(this._mergeStockTimer);

    /*
     * Bật cờ NGAY từ lúc hẹn giờ, không đợi request chạy.
     *
     * Merge có debounce 350ms. Nếu chỉ bật cờ khi request bắt đầu thì dải trạng
     * thái loé "Tồn & giá đã cập nhật" (màu xanh lá) rồi mới đổi sang "đang
     * lấy" — nhìn như số đã chốt trong khi thực tế còn là số nạp sẵn.
     */
    this.searchStockSyncing = true;

    this._mergeStockTimer = setTimeout(() => {
      this._doMergeRealtimeStock(queryAtRequest);
    }, 350);
  },

  async _doMergeRealtimeStock(queryAtRequest) {
    // Hai lối thoát sớm dưới đây PHẢI tắt cờ, nếu không dải trạng thái xoay mãi
    // dù chẳng có request nào đang chạy.
    if (!Array.isArray(this.searchResults) || this.searchResults.length === 0) {
      this.searchStockSyncing = false;
      return;
    }

    // Chỉ lấy cho các SKU đang hiển thị (tối đa 50 dòng)
    const skus = this.searchResults
      .map((item) => item.sku)
      .filter(Boolean);
    if (skus.length === 0) {
      this.searchStockSyncing = false;
      return;
    }

    // Hủy request tồn/giá đang chạy (nếu có) — tránh xếp hàng chồng chất khi gõ nhanh
    if (this._mergeStockAbort) {
      this._mergeStockAbort.abort();
    }
    this._mergeStockAbort = new AbortController();

    // Bật cờ để bảng tìm kiếm hiện "đang cập nhật tồn & giá"
    this.searchStockSyncing = true;

    try {
      const formData = new FormData();
      formData.append("action", "tgs_pos_get_stock_for_skus");
      formData.append("skus", JSON.stringify(skus));
      formData.append("live", "1"); // GĐ2: overlay tên + giá HTsoft cho dòng đang hiện (fallback local)
      formData.append(
        "nonce",
        window.posTailwindConfig?.tgsNonce || window.posTailwindConfig?.nonce || "",
      );

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        { method: "POST", body: formData, signal: this._mergeStockAbort.signal },
      );
      const data = await response.json();
      if (!data?.success || !data.data?.inventory) return;

      // Keyword đã đổi trong lúc chờ → bỏ qua để không ghi đè kết quả mới
      if (String(this.keyword || "").trim() !== String(queryAtRequest || "").trim()) {
        return;
      }

      const inv = data.data.inventory; // { sku: { qty, large_unit, large_unit_price, large_unit_ratio, price } }

      // Đồng bộ vào kho search client-side để lần sau hiển thị đúng ngay
      if (window.posProductSimpleSearch && Array.isArray(window.posProductSimpleSearch.allProducts)) {
        for (const p of window.posProductSimpleSearch.allProducts) {
          const d = inv[p.sku];
          if (!d) continue;
          p.stock_qty = Number(d.qty || 0);
          if (d.name) p.name = d.name; // GĐ2: tên HTsoft (tham khảo)
          if ("large_unit" in d) {
            p.large_unit = d.large_unit || null;
            p.large_unit_price = d.large_unit_price || null;
            p.large_unit_ratio = d.large_unit_ratio || null;
            if (d.price) p.price = d.price;
          }
        }
      }

      // Patch TẠI CHỖ (không tạo mảng mới) → Alpine chỉ cập nhật ô đổi, không render lại bảng.
      // Template đọc thẳng: stock_qty, large_unit, large_unit_ratio, large_unit_price, price.
      for (const item of this.searchResults) {
        const d = inv[item.sku];
        if (!d) continue;

        const qty = Number(d.qty || 0);
        item.stock_qty = qty;
        item.stockQty = qty;
        item.inStock = qty > 0;

        if (d.name) item.name = d.name; // GĐ2: tên HTsoft (tham khảo)

        // Cập nhật giá/ĐVT theo bảng quy đổi (nếu server trả về)
        if ("large_unit" in d) {
          item.large_unit = d.large_unit || null;
          item.large_unit_price = d.large_unit_price || null;
          item.large_unit_ratio = d.large_unit_ratio || null;
          if (d.price) item.price = d.price;
        }

        // Dòng này đã có số mới → bỏ dấu "dữ liệu cũ" trên giao diện
        item._priceFresh = true;
      }
    } catch (error) {
      // Silent — polling 30s vẫn sẽ đồng bộ lại
    } finally {
      /*
       * LUÔN tắt cờ. Bản đầu chỉ tắt khi từ khoá không đổi, nên gõ tiếp một
       * chữ là request cũ kết thúc mà cờ kẹt lại true → dòng "Đang cập nhật
       * tồn & giá mới nhất…" nằm lì trên màn hình, nhân viên tưởng hệ thống
       * đang bận và không dám thao tác.
       */
      this.searchStockSyncing = false;
    }
  },

  /**
   * Hỏi server tìm sản phẩm trong bảng global (dùng khi RAM không có mã đó).
   *
   * Trả về true nếu đã dựng được kết quả (kể cả rỗng có chủ đích) để hàm gọi
   * dừng lại, false nếu lỗi/không có gì → để luồng cũ chạy tiếp.
   */
  async searchProductsFromServer(currentQuery) {
    try {
      if (this._remoteSearchAbort) {
        this._remoteSearchAbort.abort();
      }
      this._remoteSearchAbort = new AbortController();

      const formData = new FormData();
      formData.append("action", "tgs_pos_search_products");
      formData.append("query", currentQuery);
      formData.append("nonce", window.posTailwindConfig?.tgsNonce || "");

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        { method: "POST", body: formData, signal: this._remoteSearchAbort.signal },
      );
      const data = await response.json();
      const rows = data?.success ? (data.data.products || []) : [];

      // Từ khoá đã đổi trong lúc chờ mạng → bỏ kết quả cũ
      if (String(this.keyword || "").trim() !== currentQuery) {
        return true;
      }

      if (rows.length === 0) {
        return false;
      }

      const mapped = rows.map((p) => ({
        ...p,
        id: p.tgs_product_id || p.id,
        inStock: p.stock_qty > 0,
        stockQty: p.stock_qty || 0,
        stock_qty: p.stock_qty || 0,
        barcodeMain: p.barcode_main || p.barcodeMain || "",
        tax: p.tax || 0,
        priceBeforeTax: p.price_before_tax || p.price || 0,
        large_unit: p.large_unit || null,
        large_unit_price: p.large_unit_price || null,
        large_unit_ratio: p.large_unit_ratio || null,
        // Nhánh này hỏi thẳng server nên tồn/giá đã là số mới nhất.
        _priceFresh: true,
      }));

      this.searchResults = this.sortSearchResultsForSale(mapped, currentQuery);
      this.totalSearchCount = mapped.length;
      this.isSearching = false;
      this.isResolvingSearch = false;
      this.showCompactSearchModal = true;
      this.highlightedSearchIndex = 0;
      this.clearCompactSearchSelection();

      if (
        this.searchResults.length === 1 &&
        !this.hasInflightScan(currentQuery)
      ) {
        const added = await this.autoSelectSingleSearchResult(this.searchResults[0], currentQuery);
        if (added) this.finishAutoAddedSearch();
      }

      return true;
    } catch (error) {
      if (error && error.name === "AbortError") {
        return true;
      }
      console.warn("[POS Search] Fallback server search failed:", error);
      return false;
    }
  },

  /**
   * Tìm kiếm sản phẩm theo barcode chính, tên, hoặc SKU
   * Ưu tiên tìm từ client-side product DB (localStorage) trước → instant!
   * Fallback AJAX nếu không tìm thấy
   */
  async searchProducts() {
    const currentQuery = String(this.keyword || "").trim();
    if (!currentQuery || currentQuery.length < 2) {
      this.searchResults = [];
      this.totalSearchCount = 0;
      this.isSearching = false;
      this.isResolvingSearch = false;
      this.showCompactSearchModal = false;
      return;
    }

    // SIMPLE SEARCH - học từ trang đơn hàng!
    if (window.posProductSimpleSearch) {
      // Đợi products load xong (chỉ lần đầu, ~1-2s)
      if (!window.posProductSimpleSearch.isReady()) {
        this.isSearching = true;
        this.isResolvingSearch = true;
        await window.posProductSimpleSearch.loadAllProducts();
      }

      // Trong lúc chờ tải lần đầu, một lần quét thành công khác có thể đã dọn
      // ô. Không cho tác vụ cũ ghi kết quả "Không tìm thấy" trở lại giao diện.
      if (String(this.keyword || "").trim() !== currentQuery) {
        return;
      }

      // Search INSTANT - chỉ render tối đa 50 dòng để không giật (total vẫn đếm đủ)
      const searchResult = window.posProductSimpleSearch.search(currentQuery, 50);

      /*
       * Ghi nhận từ khoá vừa gõ. Hàm này CHỈ đẩy vào bộ đệm rồi trả về ngay —
       * không mạng, không await — nên gọi ngay trong mạch tìm cũng không làm
       * chậm gì. Nó tự gộp tiền tố nên gọi mỗi lần gõ vẫn ra dữ liệu sạch.
       */
      if (window.tgsPosActivity) {
        window.tgsPosActivity.recordSearch(currentQuery, searchResult.total || searchResult.results.length);
      }

      // Bộ nhớ RAM chỉ chứa mã hàng ĐÃ phát sinh nhập/xuất/điều chỉnh ở shop này.
      // Hàng mới tinh (chưa có phiếu nào) sẽ không có ở đây → hỏi thẳng server để
      // tra bảng sản phẩm global (giá vẫn lấy theo bảng giá của website).
      if (searchResult.results.length === 0) {
        const remote = await this.searchProductsFromServer(currentQuery);
        if (remote) {
          return;
        }
      }

      // Map results
      const mappedResults = searchResult.results.map((p) => ({
        ...p,
        id: p.tgs_product_id || p.id,
        inStock: p.stock_qty > 0,
        stockQty: p.stock_qty || 0,
        stock_qty: p.stock_qty || 0,
        barcodeMain: p.barcode_main || p.barcodeMain || "",
        tax: p.tax || 0,
        priceBeforeTax: p.price_before_tax || p.price || 0,
        large_unit: p.large_unit || null,
        large_unit_price: p.large_unit_price || null,
        large_unit_ratio: p.large_unit_ratio || null,
        // Tồn/giá đang là dữ liệu nạp sẵn từ đầu phiên → chưa chắc mới.
        // mergeRealtimeStockForResults() sẽ bật cờ này lên true sau khi hỏi server.
        _priceFresh: false,
      }));

      // Sort: Sản phẩm có tồn lên đầu, giữ nguyên thứ tự match score
      this.searchResults = this.sortSearchResultsForSale(mappedResults);

      this.totalSearchCount = searchResult.total;
      this.isSearching = false;
      this.isResolvingSearch = false;
      this.showCompactSearchModal = true;
      this.highlightedSearchIndex = 0;
      this.clearCompactSearchSelection();

      // Merge TỒN + GIÁ + ĐVT realtime từ DB cho SKU đang hiển thị (song song, không block UI)
      if (typeof this.mergeRealtimeStockForResults === "function") {
        this.mergeRealtimeStockForResults(currentQuery);
      }

      // Auto-add nếu chỉ có 1 kết quả
      if (
        this.searchResults.length === 1 &&
        !this.hasInflightScan(currentQuery)
      ) {
        const product = this.searchResults[0];
        const added = await this.autoSelectSingleSearchResult(product, currentQuery);
        if (added) this.finishAutoAddedSearch();
      }

      return;
    }

    // Fallback: old cache system (TGS_POS_ProductDB)
    if (window.TGS_POS_ProductDB && window.TGS_POS_ProductDB.isReady()) {
      const localResults = window.TGS_POS_ProductDB.search(currentQuery, 100);
      if (localResults && localResults.length > 0) {
        this.searchResults = this.sortSearchResultsForSale(
          localResults.map((p) => ({
            ...p,
            id: p.tgs_product_id || p.id,
            inStock: p.stock_qty > 0,
            stockQty: p.stock_qty || 0,
            stock_qty: p.stock_qty || 0,
            barcodeMain: p.barcode_main || p.barcodeMain || "",
            tax: p.tax || 0,
            priceBeforeTax: p.price_before_tax || p.price || 0,
            large_unit: p.large_unit || null,
            large_unit_price: p.large_unit_price || null,
            large_unit_ratio: p.large_unit_ratio || null,
            _priceFresh: false, // cache cũ (TGS_POS_ProductDB) → cần merge lại
          })),
          currentQuery,
        );
        this.showCompactSearchModal = true;
        this.highlightedSearchIndex = 0;
        this.clearCompactSearchSelection();
        this.isSearching = false;
        this.isResolvingSearch = false;

        if (
          this.searchResults.length === 1 &&
          !this.shouldSkipAutoSelectForQuery(currentQuery)
        ) {
          const product = this.searchResults[0];
          const autoAdded = await this.autoSelectSingleSearchResult(product, currentQuery);
          if (autoAdded) this.finishAutoAddedSearch();
          return;
        }
        return;
      }
    }

    // Last resort: AJAX search from server
    if (this._searchAbortController) {
      this._searchAbortController.abort();
    }
    this._searchAbortController = new AbortController();
    this.beginSearchLoading();

    try {
      const formData = new FormData();
      formData.append("action", "tgs_pos_search_products");
      formData.append("query", this.keyword);
      formData.append("nonce", window.posTailwindConfig?.tgsNonce || "");

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        {
          method: "POST",
          body: formData,
          signal: this._searchAbortController.signal,
        },
      );

      const data = await response.json();

      if (String(this.keyword || "").trim() !== currentQuery) {
        return;
      }

      if (data.success) {
        const mappedProducts = (data.data.products || []).map((p) => ({
          ...p,
          id: p.tgs_product_id || p.id,
          inStock: p.stock_qty > 0,
          stockQty: p.stock_qty || 0,
          stock_qty: p.stock_qty || 0,
          barcodeMain: p.barcode_main || p.barcodeMain || "",
          tax: p.tax || 0,
          priceBeforeTax: p.price_before_tax || p.price || 0,
          large_unit: p.large_unit || null,
          large_unit_price: p.large_unit_price || null,
          large_unit_ratio: p.large_unit_ratio || null,
          _priceFresh: true, // lấy thẳng từ server
        }));

        const sortedProducts = this.sortSearchResultsForSale(
          mappedProducts,
          currentQuery,
        );

        this.searchResults = sortedProducts;
        this.showCompactSearchModal = true;
        this.highlightedSearchIndex = 0;
        this.clearCompactSearchSelection();

        if (
          sortedProducts.length === 1 &&
          !this.shouldSkipAutoSelectForQuery(currentQuery)
        ) {
          const product = sortedProducts[0];
          const autoAdded = await this.autoSelectSingleSearchResult(product, currentQuery);
          if (autoAdded) this.finishAutoAddedSearch();
          return;
        }
      } else {
        this.searchResults = [];
        this.showCompactSearchModal = false;
        this.clearCompactSearchSelection();
      }
    } catch (error) {
      if (error?.name !== "AbortError") {
        console.error("Error searching products:", error);
        this.searchResults = [];
        this.showCompactSearchModal = false;
        this.clearCompactSearchSelection();
      }
    } finally {
      this.endSearchLoading();
    }
  },

  /**
   * Global HID scanner listener — capture scans without needing to focus the search input.
   * Detects HID barcode scanners by keystroke timing (< 80ms between chars).
   */
  shouldShowCompactSearchModal() {
    return !!(
      this.showCompactSearchModal &&
      String(this.keyword || "").trim().length >= 2
    );
  },

  /**
   * Dọn DỨT ĐIỂM sau khi tự thêm 1 kết quả duy nhất.
   *
   * Vì sao phải ghi thẳng vào DOM: trang đang có HAI thẻ input trùng
   * id="barcode-search-input" (layout compact + layout cu). Chi gan
   * this.keyword = "" thi co o khong duoc dong bo kip, ma cu nam lai va lan
   * quet/dan sau bi noi chuoi.
   */
  finishAutoAddedSearch() {
    clearTimeout(this.searchTimeout);
    this.keyword = "";
    this.searchResults = [];
    this.totalSearchCount = 0;
    this.showCompactSearchModal = false;
    this.highlightedSearchIndex = 0;
    if (typeof this.clearCompactSearchSelection === "function") {
      this.clearCompactSearchSelection();
    }

    this.clearBarcodeSearchInputs();
  },

  closeCompactSearchModal() {
    this.showCompactSearchModal = false;
    this.highlightedSearchIndex = 0;
    this.clearCompactSearchSelection();
  },

  handleCompactSearchKeydown(e) {
    const total = Array.isArray(this.searchResults) ? this.searchResults.length : 0;
    if (total <= 0) {
      if (e.key === "Escape") {
        e.preventDefault();
        this.closeCompactSearchModal();
        return;
      }

      // Enter mà danh sách rỗng: TRƯỚC ĐÂY IM RE — không thêm, không báo, thu
      // ngân tưởng máy treo. Tìm lại ngay theo mã đang gõ thay vì nuốt phím.
      if (e.key === "Enter") {
        e.preventDefault();
        const pending = String(this.keyword || "").trim();
        if (pending.length >= 2 && typeof this.searchProducts === "function") {
          this.searchProducts();
        } else {
          this.closeCompactSearchModal();
        }
      }
      return;
    }

    if (e.key === "ArrowDown") {
      e.preventDefault();
      this.highlightedSearchIndex = (this.highlightedSearchIndex + 1) % total;
      this.scrollHighlightedSearchRowIntoView();
      return;
    }

    if (e.key === "ArrowUp") {
      e.preventDefault();
      this.highlightedSearchIndex =
        (this.highlightedSearchIndex - 1 + total) % total;
      this.scrollHighlightedSearchRowIntoView();
      return;
    }

    if (e.key === "Escape") {
      e.preventDefault();
      this.closeCompactSearchModal();
      return;
    }

    if (e.key === "Enter") {
      e.preventDefault();
      /*
       * Enter = thêm ĐÚNG NHỮNG DÒNG ĐANG CHỌN, không chỉ dòng đang sáng.
       *
       * getSelectedCompactSearchProducts() xử lý sẵn cả 3 kiểu thao tác:
       *   1. Tích nhiều dòng  → thêm hết
       *   2. Click 1 dòng     → thêm dòng đó (trước đây phải double-click)
       *   3. Chỉ ↑/↓ di chuột → thêm dòng đang sáng
       *
       * Trước đây Enter luôn lấy `searchResults[highlightedSearchIndex]` nên
       * tích 5 dòng rồi Enter cũng chỉ vào giỏ 1 dòng.
       */
      const picked = typeof this.getSelectedCompactSearchProducts === "function"
        ? this.getSelectedCompactSearchProducts()
        : [];
      if (!picked.length) return;

      Promise.resolve(
        this.addSelectedCompactSearchProducts({ keepSearchOpen: false }),
      ).then((addedCount) => {
        // Không thêm được dòng nào (hết tồn…) → giữ danh sách để chọn mã khác
        if (!addedCount) return;
        if (typeof this.finishAutoAddedSearch === "function") {
          this.finishAutoAddedSearch();
        }
      });
    }
  },

  scrollHighlightedSearchRowIntoView() {
    requestAnimationFrame(() => {
      const activeRow = document.querySelector(
        `.pos-search-modal-row[data-search-index="${this.highlightedSearchIndex}"]`,
      );
      if (activeRow && typeof activeRow.scrollIntoView === "function") {
        activeRow.scrollIntoView({ block: "nearest" });
      }
    });
  },

  initGlobalScannerListener() {
    if (this._globalScannerBound) return;
    this._globalScannerBound = true;

    let globalBuffer = '';
    let globalLastTime = 0;
    let globalTimer = null;

    document.addEventListener('keydown', (e) => {
      const searchInput = document.getElementById('barcode-search-input');
      const activeEl = document.activeElement;

      // If user is typing in another input/textarea, don't intercept
      if (
        activeEl && activeEl !== searchInput &&
        (activeEl.tagName === 'INPUT' || activeEl.tagName === 'TEXTAREA' || activeEl.isContentEditable)
      ) return;

      // If search input is already focused, let the native handlers take over
      if (activeEl === searchInput) return;

      // Only handle printable single chars and Enter
      if (e.key.length > 1 && e.key !== 'Enter') return;

      const now = Date.now();
      const timeDiff = now - globalLastTime;
      globalLastTime = now;

      if (e.key === 'Enter') {
        clearTimeout(globalTimer);
        const code = globalBuffer.trim();
        globalBuffer = '';
        if (code.length >= 4) {
          e.preventDefault();
          this.keyword = code;
          this.markPendingScan(code);
          // Tìm LOCAL + tự thêm vào giỏ (không gọi server)
          this.addFirstLocalMatchToCart(code);
        }
        return;
      }

      // Reset buffer if gap between keystrokes is too long (human typing)
      if (timeDiff > 80 && globalBuffer.length > 0) globalBuffer = '';

      e.preventDefault();
      globalBuffer += e.key;

      clearTimeout(globalTimer);
      globalTimer = setTimeout(() => {
        const code = globalBuffer.trim();
        globalBuffer = '';
        if (code.length >= 4) {
          this.keyword = code;
          this.markPendingScan(code);
          // Tìm LOCAL + tự thêm vào giỏ (không gọi server)
          this.addFirstLocalMatchToCart(code);
        }
      }, 150);
    }, true); // capture phase to intercept before other handlers
  },
};
