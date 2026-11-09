/**
 * POS Cart Module - Cart operations, lot management, quantity management, totals
 */
window.posCartMethods = {
  isPromotionGiftCartItem(item) {
    return !!(item?.promotionGiftShadow || item?.isPromotionGiftShadow);
  },

  /*
   * ─── HÀNG NỘI BỘ LUÔN 0đ ────────────────────────────────────────────────
   *
   * Hàng tặng khách (Biến thể Nội bộ, trước đây là mã đuôi "Z"): xuất nội bộ,
   * không bán lấy tiền, và không bao giờ được lên hoá đơn thuế — nên lúc thanh
   * toán nó được tách sang một phiếu riêng (bill Z).
   *
   * Bảng giá đôi khi vẫn trả về giá cho hàng Nội bộ, và chỉ cần MỘT dòng có giá là
   * hỏng cả dây chuyền: đơn không tách phiếu, rồi cả đơn kẹt ở màn gửi thuế
   * (đơn HD1_RU7RT đã dính đúng vệt này). Vậy nên ép 0đ ngay tại giỏ hàng —
   * thu ngân nhìn thấy 0đ TRƯỚC khi thu tiền, chứ không phải thu xong mới biết.
   *
   * Server còn một lớp ép nữa (force_promo_split_lines_free) phòng khi trình
   * duyệt chạy bản JS cũ.
   */
  /**
   * Hàng Biến thể Nội bộ: đọc ô `variant` máy chủ gửi kèm sản phẩm (TGS_Item_Variant),
   * KHÔNG đọc chữ cuối mã — mã chỉ còn là số (11005100103 Nội bộ vẫn tách đúng).
   */
  isInternalItem(item) {
    return item?.variant === "internal" || item?.is_internal === true;
  },

  /** Xoá sạch mọi trường giá của một dòng hàng Nội bộ. */
  applyPromoSplitFreePrice(item) {
    if (!item || !this.isInternalItem(item)) {
      return item;
    }

    item.price = 0;
    item.db_price_after_tax = 0;
    item.baseUnitPriceAfterTax = 0;
    item.priceBeforeTax = 0;
    item.baseUnitPriceBeforeTax = 0;
    item.regularPrice = 0;
    item.salePrice = 0;
    item.discountValue = 0;
    item.discountAmount = 0;
    // Cờ để giao diện gọi tên đúng: đây là hàng tặng, không phải hàng giảm 100%
    item.isPromoSplitGift = true;

    return item;
  },

  /*
   * ─── THUẾ SUẤT: KHÔNG CÓ THÌ KHÔNG RA ĐƠN ────────────────────────────────
   *
   * Thuế suất lấy từ `global_product_tax` của danh mục, mã nào chưa khai thì
   * server gắn cờ `tax_missing`. POS chặn ngay tại quầy để thu ngân biết mà
   * gọi quản trị khai, thay vì bán xong mới phát hiện phiếu ghi thuế sai —
   * lúc đó tiền đã thu, hoá đơn điện tử cũng không phát hành được.
   *
   * Dòng quà tặng 0đ cũng phải có thuế suất: luồng hoá đơn điện tử vẫn khai
   * dòng đó (0đ) và sẽ từ chối nếu thiếu thuế suất.
   */
  isCartItemTaxMissing(item) {
    return !!(item?.taxMissing || item?.tax_missing);
  },

  getCartItemsMissingTax() {
    const tab = this.getCurrentTab();
    const cart = Array.isArray(tab?.cart) ? tab.cart : [];

    return cart.filter((item) => this.isCartItemTaxMissing(item));
  },

  hasCartItemsMissingTax() {
    return this.getCartItemsMissingTax().length > 0;
  },

  getCartMissingTaxLabel() {
    const skus = this.getCartItemsMissingTax()
      .map((item) => String(item?.sku || item?.name || "").trim())
      .filter(Boolean);

    return Array.from(new Set(skus)).join(", ");
  },

  /** Trả về false + báo lỗi khi còn dòng chưa khai thuế suất */
  ensureCartTaxDeclared() {
    if (!this.hasCartItemsMissingTax()) {
      return true;
    }

    const label = this.getCartMissingTaxLabel();
    if (typeof this.showToast === "function") {
      this.showToast(
        "error",
        `Chưa khai thuế suất cho ${label} — không ra đơn được. Khai thuế suất trong danh mục sản phẩm rồi bán lại.`,
      );
    }

    return false;
  },

  isZeroValueGiftCartItem(item) {
    return !!(
      this.isPromotionGiftCartItem(item) ||
      Number(item?.gift_type || 0) === 1 ||
      item?.is_gift === true ||
      Number(item?.is_gift || 0) === 1
    );
  },

  getBackendCartItems(cartItems = null) {
    const sourceItems = Array.isArray(cartItems)
      ? cartItems
      : this.getCurrentTab()?.cart || [];

    return sourceItems.filter((item) => !this.isPromotionGiftCartItem(item));
  },

  getPromotionEligibleCartItems(cartItems = null) {
    return this.getBackendCartItems(cartItems).filter(
      (item) =>
        !this.isZeroValueGiftCartItem(item) &&
        !(Number(item?.manualPromotionDiscount?.value || 0) > 0),
    ).map((item) => {
      const restoredQty = Number(item?.lowestGiftAppliedBaseQty || 0);
      if (!(restoredQty > 0)) return item;
      const restoredItem = {
        ...item,
        qty: Number(item.qty || 0) + restoredQty,
      };

      // Type 15 tách quà khỏi dòng bán bằng cách cắt lotBarcodes. Khi gửi
      // cart lên engine lần kế tiếp phải trả lại cả lot, nếu không engine vẫn
      // đếm 3 thay vì 4 dù qty đã được cộng lại.
      if (Array.isArray(item?.lotBarcodes)) {
        restoredItem.lotBarcodes = item.lotBarcodes.concat(
          Array.from(
            { length: restoredQty },
            (_, index) => `LOWEST_GIFT_RESTORE_${item.cartKey || "item"}_${index + 1}`,
          ),
        );
      } else {
        const ratio = Math.max(1, Number(item?.selectedSaleUnitRatio || 1) || 1);
        restoredItem.unit_quantity =
          Number(item.unit_quantity || item.qty || 0) + restoredQty / ratio;
      }

      return restoredItem;
    });
  },

  hasDisplayValue(value) {
    const normalized = String(value ?? "")
      .replace(/\u00A0/g, " ")
      .trim();

    return (
      normalized !== "" &&
      normalized !== "-" &&
      normalized !== "–" &&
      normalized !== "—"
    );
  },

  normalizeSaleUnitConfigs(configs, fallbackBaseUnit = "đơn vị") {
    const safeBaseUnit = String(fallbackBaseUnit || "đơn vị").trim() || "đơn vị";
    const source = Array.isArray(configs) ? configs : [];
    const normalized = source
      .map((cfg) => {
        const rawRatio = Number(cfg?.ratio || 0);
        return {
          unit: String(cfg?.unit || "").trim(),
          // POS ratio is "1 sale unit = N smallest units"; converter rows can be inverse.
          ratio: rawRatio > 0 && rawRatio < 1 ? 1 / rawRatio : rawRatio,
          unit_price:
            cfg?.unit_price === null || cfg?.unit_price === undefined || cfg?.unit_price === ""
              ? null
              : Number(cfg.unit_price),
          // ĐVT bán chính do quản trị đánh dấu ở bảng giá (is_default_unit = 1)
          is_default_unit: Number(cfg?.is_default_unit || 0) === 1 ? 1 : 0,
          // Giu nguyen co "don vi ao" — de roi mat thi o chon DVT lai hien ra
          // don vi khong co trong bang gia.
          _synthetic: cfg?._synthetic === true,
        };
      })
      .filter(
        (cfg) =>
          cfg.unit &&
          Number.isFinite(cfg.ratio) &&
          cfg.ratio > 0 &&
          (cfg.unit_price === null || Number.isFinite(cfg.unit_price)),
      )
      .sort((a, b) => a.ratio - b.ratio);

    if (!normalized.some((cfg) => cfg.ratio === 1)) {
      /*
       * Đơn vị gốc ẢO — KHÔNG có trong bảng giá.
       *
       * Chỉ để các phép tính nội bộ luôn có mốc tỷ lệ 1 mà quy đổi. Phải đánh
       * dấu `_synthetic` để:
       *   - Ô chọn ĐVT ở giỏ KHÔNG hiện nó ra (quản trị đã xoá "Lon" khỏi bảng
       *     giá mà POS vẫn cho chọn "Lon" là sai — bán ra không có giá).
       *   - Khâu kiểm tra trước khi chốt đơn không nhầm nó là ĐVT hợp lệ.
       */
      normalized.unshift({
        unit: safeBaseUnit,
        ratio: 1,
        unit_price: null,
        is_default_unit: 0,
        _synthetic: true,
      });
    }

    const deduped = [];
    const seen = new Set();
    normalized.forEach((cfg) => {
      const key = `${cfg.unit.toLowerCase()}_${cfg.ratio}`;
      if (!seen.has(key)) {
        seen.add(key);
        deduped.push(cfg);
      }
    });

    return deduped;
  },

  /**
   * Tìm cấu hình của MỘT ĐVT trong danh sách.
   *
   * ─── TÊN ĐVT LÀ CHÍNH, TỶ LỆ CHỈ LÀ DỰ PHÒNG ─────────────────────────────
   *
   * Bản cũ dùng `sameUnit || sameRatio` nên trả về dòng ĐẦU TIÊN khớp TÊN
   * HOẶC TỶ LỆ. Một mã hàng hoàn toàn có thể có nhiều ĐVT CÙNG tỷ lệ:
   *
   *     Lon  ×1 = 333.333đ   (ĐVT chính)
   *     mì   ×1 =  33.333đ
   *
   * Tra "mì" (tỷ lệ 1) thì `sameRatio` trúng ngay "Lon" đứng trước → POS hiện
   * ĐVT "mì" nhưng lấy giá 333.333 của "Lon". Sai gấp 10 lần mà vẫn thanh toán
   * được, vì khâu kiểm tra cũng dùng chính hàm này nên "thấy" giá khớp.
   *
   * Nay: khớp TÊN trước; không có tên nào khớp mới xét tỷ lệ (dùng cho dữ liệu
   * cũ chỉ lưu tỷ lệ, chưa lưu tên ĐVT).
   */
  getSaleUnitConfig(configs = [], unitName = "", ratio = null) {
    const list = Array.isArray(configs) ? configs : [];
    const normalizedUnit = String(unitName || "").trim().toLowerCase();

    if (normalizedUnit !== "") {
      const byUnit = list.find(
        (cfg) =>
          cfg &&
          typeof cfg === "object" &&
          String(cfg.unit || "").trim().toLowerCase() === normalizedUnit,
      );
      if (byUnit) {
        return byUnit;
      }
    }

    const normalizedRatio = ratio === null || ratio === undefined ? null : Number(ratio || 0);
    if (normalizedRatio !== null && Number.isFinite(normalizedRatio) && normalizedRatio > 0) {
      const byRatio = list.find(
        (cfg) => cfg && typeof cfg === "object" && Number(cfg.ratio || 0) === normalizedRatio,
      );
      if (byRatio) {
        return byRatio;
      }
    }

    return null;
  },

  _roundUnitBasePrice(value) {
    const numeric = Number(value || 0);
    if (!Number.isFinite(numeric)) {
      return 0;
    }

    return Math.round(numeric * 10000) / 10000;
  },

  getFallbackBasePriceFromConfigs(configs = []) {
    const pricedConfig = (Array.isArray(configs) ? configs : []).find((cfg) => {
      const ratio = Number(cfg?.ratio || 0);
      const unitPrice = Number(cfg?.unit_price);
      return ratio > 0 && Number.isFinite(unitPrice) && unitPrice > 0;
    });

    if (!pricedConfig) {
      return 0;
    }

    return this._roundUnitBasePrice(
      Number(pricedConfig.unit_price || 0) / Number(pricedConfig.ratio || 1),
    );
  },

  getBaseUnitPriceAfterTax(item) {
    const directBase = Number(item?.baseUnitPriceAfterTax || 0);
    if (Number.isFinite(directBase) && directBase > 0) {
      return directBase;
    }

    const dbBase = Number(item?.db_price_after_tax || 0);
    if (Number.isFinite(dbBase) && dbBase > 0) {
      return dbBase;
    }

    const currentBase = Number(item?.price || 0);
    if (Number.isFinite(currentBase) && currentBase > 0) {
      return currentBase;
    }

    return this.getFallbackBasePriceFromConfigs(item?.saleUnitConfigs || []);
  },

  getBaseUnitPriceBeforeTax(item) {
    const directBase = Number(item?.baseUnitPriceBeforeTax || 0);
    if (Number.isFinite(directBase) && directBase > 0) {
      return directBase;
    }

    const currentBase = Number(item?.priceBeforeTax || item?.price_before_tax || 0);
    if (Number.isFinite(currentBase) && currentBase > 0) {
      return currentBase;
    }

    const baseAfterTax = this.getBaseUnitPriceAfterTax(item);
    const taxPct = Number(item?.tax || 0) || 0;
    const divisor = 1 + taxPct / 100;
    return baseAfterTax > 0 ? this._roundUnitBasePrice(baseAfterTax / divisor) : 0;
  },

  applySaleUnitPricing(item, unitConfig = null) {
    if (!item || typeof item !== "object") {
      return item;
    }

    /*
     * Giá trong bảng giá chỉ áp cho HÀNG BÁN. Quà khuyến mãi vẫn cần mang SKU,
     * ĐVT và tồn kho thật để xuất kho, nhưng giá giao dịch của dòng đó luôn là
     * 0. Cổng kiểm tra giỏ trước thanh toán cũng gọi hàm này, nên chặn ngay tại
     * nguồn để không có đường nào vô tình biến quà thành hàng thu tiền.
     */
    if (this.isZeroValueGiftCartItem(item)) {
      item.price = 0;
      item.priceBeforeTax = 0;
      item.price_before_tax = 0;
      item.db_price_after_tax = 0;
      item.baseUnitPriceAfterTax = 0;
      item.baseUnitPriceBeforeTax = 0;
      return item;
    }

    const configs = Array.isArray(item.saleUnitConfigs) ? item.saleUnitConfigs : [];
    const matchedConfig =
      unitConfig ||
      this.getSaleUnitConfig(
        configs,
        item.selectedSaleUnit || item.baseSaleUnit || item.unit || "",
        item.selectedSaleUnitRatio || 1,
      );

    const ratio = Number(matchedConfig?.ratio || item.selectedSaleUnitRatio || 1) || 1;
    const directUnitPrice = Number(matchedConfig?.unit_price);
    const taxPct = Number(item.tax || 0) || 0;
    const divisor = 1 + taxPct / 100;
    const basePriceWithTax =
      ratio > 0 && Number.isFinite(directUnitPrice) && directUnitPrice > 0
        ? this._roundUnitBasePrice(directUnitPrice / ratio)
        : this.getBaseUnitPriceAfterTax(item);
    const basePriceBeforeTax =
      ratio > 0 && Number.isFinite(directUnitPrice) && directUnitPrice > 0
        ? this._roundUnitBasePrice((taxPct > 0 ? (directUnitPrice / divisor) : directUnitPrice) / ratio)
        : this.getBaseUnitPriceBeforeTax(item);

    if (!(basePriceWithTax > 0) && !(basePriceBeforeTax > 0)) {
      return item;
    }

    if (!item.baseUnitPriceAfterTax && basePriceWithTax > 0) {
      item.baseUnitPriceAfterTax = basePriceWithTax;
    }
    if (!item.baseUnitPriceBeforeTax && basePriceBeforeTax > 0) {
      item.baseUnitPriceBeforeTax = basePriceBeforeTax;
    }

    item.price = basePriceWithTax > 0 ? basePriceWithTax : item.price;
    item.priceBeforeTax = basePriceBeforeTax > 0 ? basePriceBeforeTax : item.priceBeforeTax;
    item.regularPrice = basePriceWithTax > 0 ? basePriceWithTax : item.regularPrice;
    return item;
  },

  /**
   * @param {string[]} skus
   * @param {boolean}  force true = bỏ cache, hỏi lại server (dùng khi kiểm tra
   *                   giỏ trước lúc chốt đơn — giá/ĐVT phải là số mới nhất)
   */
  async fetchSaleUnitConfigsBySkus(skus = [], force = false, live = false) {
    const cache = this._saleUnitConfigCache || {};
    this._saleUnitConfigCache = cache;

    const safeSkus = Array.from(
      new Set(
        (Array.isArray(skus) ? skus : [])
          .map((sku) => String(sku || "").trim())
          .filter(Boolean),
      ),
    );

    /*
     * force = lấy lại số mới, NHƯNG KHÔNG xoá cache trước.
     *
     * Bản đầu xoá sạch cache rồi mới gọi server. Hậu quả: đồng bộ nền cứ 1,2s
     * lại làm rỗng cache của mọi SKU trong giỏ, nên lần thêm hàng ngay sau đó
     * enrichProductWithSaleUnits() không còn gì để dùng và phải CHỜ MẠNG mới
     * thêm được vào giỏ — mạng chậm là thấy đứng hình.
     * Nay giữ nguyên giá trị cũ để dùng ngay, có kết quả mới thì ghi đè.
     */
    const missingSkus = force
      ? safeSkus
      : safeSkus.filter((sku) => !(sku in cache));
    if (missingSkus.length === 0) {
      return cache;
    }

    try {
      const formData = new FormData();
      formData.append("action", "tgs_pos_get_converter_configs");
      formData.append("nonce", window.posTailwindConfig?.tgsNonce || "");
      formData.append("skus", JSON.stringify(missingSkus));
      // Bước chốt cuối: xin giá THẬT từ HTsoft (đối chiếu). Tìm kiếm/nền: không set → giá local (tham khảo).
      if (live) formData.append("live", "1");

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        { method: "POST", body: formData },
      );
      const data = await response.json();
      const configs = data?.success && data?.data?.configs ? data.data.configs : {};

      missingSkus.forEach((sku) => {
        cache[sku] = Array.isArray(configs?.[sku]) ? configs[sku] : [];
      });

      // live: tên + thuế THẬT từ HTsoft (cho bước chốt cuối đối chiếu). Lưu tách để verify dùng.
      const meta = live && data?.success && data?.data?.meta ? data.data.meta : null;
      if (meta && typeof meta === "object") {
        this._htsoftMetaCache = this._htsoftMetaCache || {};
        Object.assign(this._htsoftMetaCache, meta);
      }
    } catch (error) {
      console.error("[POS] fetchSaleUnitConfigsBySkus failed:", error);
      missingSkus.forEach((sku) => {
        cache[sku] = [];
      });
    }

    return cache;
  },

  /**
   * Dựng cấu hình ĐVT NGAY từ dữ liệu đã có sẵn trên dòng tìm kiếm.
   *
   * Dòng tìm kiếm đã mang sẵn: đơn vị gốc + giá, và large_unit/large_unit_price/
   * large_unit_ratio — chính là ĐVT BÁN CHÍNH do server lấy từ bảng giá. Đủ để
   * thêm vào giỏ đúng ĐVT và đúng giá mà KHÔNG cần hỏi server lần nữa.
   */
  buildSaleUnitConfigsFromProduct(product) {
    const baseUnit = String(product?.baseSaleUnit || product?.unit || "đơn vị").trim() || "đơn vị";
    const basePrice = Number(product?.price || product?.db_price_after_tax || 0) || null;

    const largeUnit = String(product?.large_unit || "").trim();
    const largeRatio = Number(product?.large_unit_ratio || 0);
    const largePrice = Number(product?.large_unit_price || 0);
    const hasLarge = largeUnit !== "" && largeRatio > 0;

    /*
     * `baseUnit` lay tu global_product_unit cua DANH MUC san pham, KHONG phai
     * DVT cua bang gia. Quan tri xoa "Lon" khoi bang gia ma danh muc van ghi
     * "Lon" thi ham nay de ra dong "Lon" trong nhu that -> o chon DVT o POS lai
     * hien "Lon", chon vao la ban ra khong co gia.
     *
     * Chi coi don vi goc la THAT khi trung ten voi DVT ban chinh bang gia tra
     * ve. Khac ten => danh dau `_synthetic`, chi giu lam moc ty le 1.
     */
    const sameName = hasLarge && largeUnit.toLowerCase() === baseUnit.toLowerCase();

    /*
     * ĐVT gốc (product.unit = DONVI của HTsoft) TRÙNG TÊN ĐVT bán chính mà tỷ lệ
     * quy đổi > 1: DONVI thực ra là ĐVT BÁN (vd "Lốc" = 4 đơn vị nhỏ), KHÔNG phải
     * đơn vị nhỏ nhất. Để nó ratio 1 thì thêm 1 "Lốc" chỉ trừ 1 tồn và thành tiền
     * ra bằng giá 1 đơn vị nhỏ (lệch đúng theo tỷ lệ). Nên dựng nó theo ĐÚNG tỷ lệ
     * bán + giá trọn ĐVT bán; đơn vị nhỏ nhất sẽ được Bảng gốc (unit_base) bổ sung
     * khi cache cấu hình về. Xem structure_for_skus() bên PHP.
     */
    if (sameName && largeRatio > 1) {
      return [{
        unit: largeUnit,
        ratio: largeRatio,
        unit_price: largePrice > 0
          ? largePrice
          : (basePrice > 0 ? Math.round(basePrice * largeRatio) : null),
        is_default_unit: 1,
      }];
    }

    const configs = [{
      unit: baseUnit,
      ratio: 1,
      unit_price: basePrice,
      // Không có ĐVT lớn thì đơn vị gốc chính là ĐVT bán chính
      is_default_unit: hasLarge ? 0 : 1,
      _synthetic: sameName,
    }];

    if (hasLarge && !sameName) {
      configs.push({
        unit: largeUnit,
        ratio: largeRatio,
        unit_price: largePrice > 0 ? largePrice : null,
        is_default_unit: 1,
      });
    }

    return configs;
  },

  /**
   * Bản KHÔNG CHỜ MẠNG của enrichProductWithSaleUnits — dùng cho luồng thêm
   * vào giỏ.
   *
   * Vì sao: thao tác Enter / double-click phải vào giỏ NGAY. Trước đây luồng
   * này `await` một request lấy cấu hình ĐVT, mạng chậm là thu ngân đứng chờ.
   * Nay lấy cache nếu có, không có thì dựng tạm từ chính dòng tìm kiếm (đã đủ
   * ĐVT chính + giá), rồi để đồng bộ nền chỉnh lại sau nếu lệch.
   */
  enrichProductWithSaleUnitsSync(product) {
    if (!product || typeof product !== "object") return product;

    const sku = String(product.sku || "").trim();
    const fallbackBaseUnit = String(product.unit || "đơn vị").trim() || "đơn vị";

    const cache = this._saleUnitConfigCache || {};
    const cached = sku && Array.isArray(cache[sku]) && cache[sku].length > 0 ? cache[sku] : null;
    const rawConfigs = cached || this.buildSaleUnitConfigsFromProduct(product);

    const saleUnitConfigs = this.normalizeSaleUnitConfigs(rawConfigs, fallbackBaseUnit);
    const baseCfg = saleUnitConfigs.find((cfg) => Number(cfg.ratio) === 1) || saleUnitConfigs[0];
    const preferredCfg = this.getPreferredSaleUnitConfig(saleUnitConfigs, fallbackBaseUnit);

    product.saleUnitConfigs = saleUnitConfigs;
    product.baseSaleUnit = baseCfg?.unit || fallbackBaseUnit;
    product.baseUnitPriceAfterTax =
      Number(product.baseUnitPriceAfterTax || product.db_price_after_tax || product.price || 0) || 0;
    product.baseUnitPriceBeforeTax =
      Number(product.baseUnitPriceBeforeTax || product.priceBeforeTax || product.price_before_tax || 0) || 0;
    /*
     * ĐVT bán và TỶ LỆ phải lấy từ CÙNG một dòng bảng giá, không thì lệch pha:
     * dòng vào giỏ mang sẵn selectedSaleUnit="Lốc" nhưng ratio rơi về 1 → cột
     * Đơn giá khớp giá "Lốc" (21.500) theo TÊN, còn SL/Thành tiền lại tính theo
     * ratio 1 (thành tiền 4.300 thay vì 21.500, SL tồn 84 thay vì 16). Khớp lại
     * config theo TÊN ĐVT đang chọn (không có thì ĐVT bán chính) rồi lấy CẢ tên
     * lẫn tỷ lệ từ chính nó.
     */
    const chosenCfg =
      (product.selectedSaleUnit
        ? this.getSaleUnitConfig(saleUnitConfigs, product.selectedSaleUnit, product.selectedSaleUnitRatio)
        : null) || preferredCfg;
    product.selectedSaleUnit = chosenCfg?.unit || product.baseSaleUnit || fallbackBaseUnit;
    product.selectedSaleUnitRatio = Number(chosenCfg?.ratio || 1) || 1;
    this.applySaleUnitPricing(product, chosenCfg || preferredCfg);

    // Chưa có cache thật → hỏi server ở NỀN, không chặn thao tác nào
    if (!cached && sku) {
      this.fetchSaleUnitConfigsBySkus([sku]).catch(() => {});
    }

    return product;
  },

  async enrichProductWithSaleUnits(product) {
    if (!product || typeof product !== "object") return product;

    const sku = String(product.sku || "").trim();
    const fallbackBaseUnit = String(product.unit || "đơn vị").trim() || "đơn vị";
    let rawConfigs = [];

    if (sku) {
      const cache = await this.fetchSaleUnitConfigsBySkus([sku]);
      rawConfigs = Array.isArray(cache?.[sku]) ? cache[sku] : [];
    }

    const saleUnitConfigs = this.normalizeSaleUnitConfigs(rawConfigs, fallbackBaseUnit);
    const baseCfg = saleUnitConfigs.find((cfg) => Number(cfg.ratio) === 1) || saleUnitConfigs[0];
    const preferredCfg = this.getPreferredSaleUnitConfig(
      saleUnitConfigs,
      fallbackBaseUnit,
    );

    product.saleUnitConfigs = saleUnitConfigs;
    product.baseSaleUnit = baseCfg?.unit || fallbackBaseUnit;
    product.baseUnitPriceAfterTax =
      Number(product.baseUnitPriceAfterTax || product.db_price_after_tax || product.price || 0) || 0;
    product.baseUnitPriceBeforeTax =
      Number(product.baseUnitPriceBeforeTax || product.priceBeforeTax || product.price_before_tax || 0) || 0;
    /*
     * ĐVT bán và TỶ LỆ lấy từ CÙNG một dòng bảng giá (xem enrichProductWithSaleUnitsSync).
     * Khớp config theo TÊN ĐVT đang chọn để Đơn giá / SL / Thành tiền không lệch pha.
     */
    const chosenCfg =
      (product.selectedSaleUnit
        ? this.getSaleUnitConfig(saleUnitConfigs, product.selectedSaleUnit, product.selectedSaleUnitRatio)
        : null) || preferredCfg;
    product.selectedSaleUnit = chosenCfg?.unit || product.baseSaleUnit || fallbackBaseUnit;
    product.selectedSaleUnitRatio = Number(chosenCfg?.ratio || 1) || 1;
    this.applySaleUnitPricing(product, chosenCfg || preferredCfg);

    return product;
  },

  getItemBaseQty(item) {
    return Number(item?.lotBarcodes?.length || item?.qty || 0);
  },

  getSelectedSaleUnitRatio(item) {
    const ratio = Number(item?.selectedSaleUnitRatio || 1);
    return Number.isFinite(ratio) && ratio > 0 ? ratio : 1;
  },

  getSelectedSaleUnit(item) {
    return String(item?.selectedSaleUnit || item?.baseSaleUnit || item?.unit || "đơn vị");
  },

  getPreferredSaleUnitConfig(configs = [], fallbackBaseUnit = "Ä‘Æ¡n vá»‹") {
    const normalizedConfigs = this.normalizeSaleUnitConfigs(
      configs,
      fallbackBaseUnit,
    );
    if (!Array.isArray(normalizedConfigs) || normalizedConfigs.length === 0) {
      return {
        unit: String(fallbackBaseUnit || "Ä‘Æ¡n vá»‹"),
        ratio: 1,
      };
    }

    // ƯU TIÊN TUYỆT ĐỐI: ĐVT bán chính đã đánh dấu ở bảng giá (is_default_unit).
    // Đây là lựa chọn do người quản trị chốt (đã loại Thùng/kg, đã ưu tiên ĐVT
    // lớn gần nhất có giá) nên POS không tự đoán lại nữa.
    const flagged = normalizedConfigs.find(
      (cfg) => Number(cfg?.is_default_unit || 0) === 1,
    );
    if (flagged) {
      return flagged;
    }

    // Chưa đánh dấu (bảng giá chưa bấm "Thống nhất ĐVT bán chính")
    // → dùng ĐVT nhỏ nhất có giá, rồi mới tới dòng đầu tiên.
    const sortedConfigs = [...normalizedConfigs].sort(
      (left, right) => Number(left?.ratio || 1) - Number(right?.ratio || 1),
    );

    const firstPriced = sortedConfigs.find((cfg) => {
      const price = Number(cfg?.unit_price);
      return Number.isFinite(price) && price > 0;
    });

    // Không có dòng nào có giá → vẫn phải né đơn vị gốc ảo, vì nó không nằm
    // trong bảng giá (chọn nó là bán ra không có giá).
    return firstPriced
      || sortedConfigs.find((cfg) => !cfg?._synthetic)
      || sortedConfigs[0]
      || {
        unit: String(fallbackBaseUnit || "Ä‘Æ¡n vá»‹"),
        ratio: 1,
      };
  },

  getDisplayQtyByUnit(item) {
    const baseQty = this.getItemBaseQty(item);
    const ratio = this.getSelectedSaleUnitRatio(item);
    return Math.floor(baseQty / ratio);
  },

  getDisplayStockByUnit(item) {
    const stock = Number(item?.stockQty || 0);
    const ratio = this.getSelectedSaleUnitRatio(item);
    return Math.floor(stock / ratio);
  },

  getMaxSaleQtyByUnit(item) {
    const rawItems = this.getRawCartItemsForDisplayItem(item);
    if (rawItems.length === 0) return 0;

    const rawItem = rawItems[0];

    /*
     * PHẢI cộng số lượng của TẤT CẢ các dòng thô gộp vào hàng này.
     *
     * Bảng giỏ gộp dòng theo sản phẩm + giá + ĐVT, nên một hàng hiển thị có
     * thể gồm nhiều dòng thô — điển hình là bốn chương trình khuyến mãi cùng
     * tặng một món, thành bốn dòng quà gộp lại làm một.
     *
     * Bản trước chỉ trừ số lượng của dòng ĐẦU TIÊN, nên ba dòng còn lại NẰM
     * NGAY TRONG hoá đơn này lại bị tính là "hoá đơn khác đang giữ": tồn 2 mà
     * còn bán được 0, cột SL tồn hiện "2 (−2)". Tệ hơn, tooltip giải thích cho
     * con số đó lại dùng getOtherTabsHoldingProduct() — hàm này bỏ qua tab
     * hiện tại nên trả về rỗng. Nhân viên thấy "(−2)" và di chuột vào không có
     * chữ nào.
     */
    const currentBaseQty = rawItems.reduce(
      (sum, raw) => sum + this.getItemBaseQty(raw),
      0,
    );

    const tgsProductId = rawItem.tgsProductId || rawItem.productId;
    const usedInOtherTabs = Math.max(
      0,
      this.getUsedQuantityForProduct(tgsProductId) - currentBaseQty,
    );
    const maxBaseAvailable = Math.max(0, Number(rawItem.stockQty || item?.stockQty || 0) - usedInOtherTabs);
    const ratio = this.getSelectedSaleUnitRatio(rawItem);

    return Math.floor(maxBaseAvailable / ratio);
  },

  isUnitQtyAtMax(item) {
    return this.getDisplayQtyByUnit(item) >= this.getMaxSaleQtyByUnit(item);
  },

  async setQtyByUnit(item, saleQty) {
    const parsedQty = Math.max(0, parseInt(saleQty, 10) || 0);
    const ratio = this.getSelectedSaleUnitRatio(item);
    const maxSaleQty = this.getMaxSaleQtyByUnit(item);
    const safeSaleQty = Math.min(parsedQty, maxSaleQty);
    const targetBaseQty = safeSaleQty * ratio;

    /*
     * Xin nhiều hơn mức bán được thì PHẢI nói lý do.
     *
     * Trước đây số bị kẹp im lặng ngay tại đây, nên setQtyNonTracking() không
     * bao giờ thấy giá trị vượt ngưỡng và cảnh báo của nó không bao giờ chạy:
     * thu ngân bấm "+" mà số không nhúc nhích, không hiểu vì sao.
     */
    if (parsedQty > maxSaleQty && typeof this.showToast === "function") {
      const unit = this.getSelectedSaleUnit(item);
      const held = typeof this.describeOtherTabsHolding === "function"
        ? this.describeOtherTabsHolding(item?.productId || item?.tgsProductId)
        : "";

      if (held) {
        this.showToast(
          "warning",
          `Chỉ bán được ${maxSaleQty} ${unit} — ${held}`,
        );
      } else if (maxSaleQty > 0) {
        this.showToast("warning", `Tồn chỉ còn ${maxSaleQty} ${unit}`);
      } else {
        this.showToast("warning", `Không đủ tồn để bán 1 ${unit}`);
      }
    }

    await this.setQtyNonTracking(item, targetBaseQty);
  },

  async addQtyByUnit(item, qtyToAdd = 1) {
    const currentSaleQty = this.getDisplayQtyByUnit(item);
    await this.setQtyByUnit(item, currentSaleQty + qtyToAdd);
  },

  async decreaseQtyByUnit(item, qtyToRemove = 1) {
    const currentSaleQty = this.getDisplayQtyByUnit(item);
    await this.setQtyByUnit(item, Math.max(0, currentSaleQty - qtyToRemove));
  },

  async changeSaleUnit(item, newUnit) {
    const rawItems = this.getRawCartItemsForDisplayItem(item);
    if (rawItems.length === 0) return;

    const rawItem = rawItems[0];
    const currentBaseQty = this.getItemBaseQty(rawItem);
    const configs = Array.isArray(rawItem.saleUnitConfigs) ? rawItem.saleUnitConfigs : [];
    const matched = configs.find((cfg) => String(cfg.unit) === String(newUnit));
    if (!matched) return;

    const newRatio = Number(matched.ratio || 1) || 1;
    const convertedSaleQty = Math.floor(currentBaseQty / newRatio);
    const nextSaleQty =
      currentBaseQty > 0
        ? Math.max(1, convertedSaleQty)
        : 0;
    const targetBaseQty = nextSaleQty * newRatio;

    rawItems.forEach((sourceItem) => {
      sourceItem.selectedSaleUnit = matched.unit;
      sourceItem.selectedSaleUnitRatio = newRatio;
      this.applySaleUnitPricing(sourceItem, matched);
    });

    if (!rawItem.isTracking && targetBaseQty !== currentBaseQty) {
      await this.setQtyNonTracking(item, targetBaseQty);
      return;
    }

    this.updateChange();
    if (typeof this.queueCartStateSave === "function") {
      this.queueCartStateSave();
    }
    if (typeof this.checkPromotions === "function") {
      this.checkPromotions();
    }
    // Đổi ĐVT → giá và số bán được đổi theo, kiểm lại cho chắc
    if (typeof this.scheduleCartFreshnessCheck === "function") {
      this.scheduleCartFreshnessCheck();
    }
  },

  /**
   * Dòng quà tặng đã chốt 0đ ngay từ lúc thêm vào giỏ (item.price = 0).
   * Nhưng bảng giá theo ĐVT của chính mã đó vẫn có unit_price, nên nhánh
   * "ưu tiên giá cấu hình" bên dưới trả về giá bán lẻ: cột Đơn giá hiện
   * 60.000 trong khi Thành tiền là 0 — thu ngân tưởng máy tính sai, và bill
   * in ra cũng lấy đúng con số sai này (getReceiptDisplayUnitPrice).
   *
   * Chỉ chặn khi giá dòng thật sự bằng 0; dòng quà nhập từ HTSoft có giá thì
   * vẫn hiển thị theo giá của dòng.
   */
  isGiftLineWithZeroPrice(item) {
    return this.isZeroValueGiftCartItem(item) && !(Number(item?.price || 0) > 0);
  },

  getDisplayPriceByUnit(item) {
    if (this.isGiftLineWithZeroPrice(item)) {
      return 0;
    }

    const matchedConfig = this.getSaleUnitConfig(
      item?.saleUnitConfigs || [],
      item?.selectedSaleUnit || item?.baseSaleUnit || item?.unit || "",
      item?.selectedSaleUnitRatio || 1,
    );
    const configuredPrice = Number(matchedConfig?.unit_price);
    if (Number.isFinite(configuredPrice) && configuredPrice > 0) {
      return Math.round(configuredPrice);
    }

    const basePrice = this.getBaseUnitPriceAfterTax(item);
    return Math.round(basePrice * this.getSelectedSaleUnitRatio(item));
  },

  getDisplayDbPriceByUnit(item) {
    if (this.isGiftLineWithZeroPrice(item)) {
      return 0;
    }

    const matchedConfig = this.getSaleUnitConfig(
      item?.saleUnitConfigs || [],
      item?.selectedSaleUnit || item?.baseSaleUnit || item?.unit || "",
      item?.selectedSaleUnitRatio || 1,
    );
    const configuredPrice = Number(matchedConfig?.unit_price);
    if (Number.isFinite(configuredPrice) && configuredPrice > 0) {
      return Math.round(configuredPrice);
    }

    const dbBasePrice = this.getBaseUnitPriceAfterTax(item);
    return Math.round(dbBasePrice * this.getSelectedSaleUnitRatio(item));
  },

  getCartItemDiscountKey(item) {
    if (!item || typeof item !== "object") {
      return "";
    }

    return String(
      item.displayKey ||
      item.cartKey ||
      item.promoGiftKey ||
      item.productId ||
      item.tgsProductId ||
      item.sku ||
      item.name ||
      "",
    );
  },

  allocateDiscountAcrossKeys(weightEntries = [], targetTotal = 0) {
    const safeTarget = Math.max(0, Math.round(Number(targetTotal || 0)));
    const normalizedEntries = (Array.isArray(weightEntries) ? weightEntries : [])
      .map((entry, index) => ({
        key: String(entry?.key || `entry_${index}`),
        weight: Math.max(0, Number(entry?.weight || 0)),
      }))
      .filter((entry) => entry.key);

    if (!(safeTarget > 0) || normalizedEntries.length === 0) {
      return {};
    }

    const totalWeight = normalizedEntries.reduce((sum, entry) => sum + entry.weight, 0);
    if (!(totalWeight > 0)) {
      return {};
    }

    const provisional = normalizedEntries.map((entry) => {
      const raw = safeTarget * (entry.weight / totalWeight);
      const floored = Math.floor(raw);
      return {
        ...entry,
        raw,
        floored,
        fraction: raw - floored,
      };
    });

    let remainder = safeTarget - provisional.reduce((sum, entry) => sum + entry.floored, 0);
    provisional.sort((left, right) => {
      if (right.fraction !== left.fraction) {
        return right.fraction - left.fraction;
      }
      if (right.weight !== left.weight) {
        return right.weight - left.weight;
      }
      return left.key.localeCompare(right.key);
    });

    for (let index = 0; index < provisional.length && remainder > 0; index += 1) {
      provisional[index].floored += 1;
      remainder -= 1;
    }

    return provisional.reduce((result, entry) => {
      result[entry.key] = Math.max(0, entry.floored);
      return result;
    }, {});
  },

  /**
   * Chia tổng chiết khấu của các chương trình khuyến mãi về từng mã hàng.
   *
   * @param {Array|null} promotions Danh sách chương trình. Bỏ trống = lấy của
   *   giỏ hàng đang bán. Bill in SAU khi bán xong bắt buộc phải truyền bản
   *   chụp (lastOrderPromotions) vào đây, vì lúc đó giỏ hàng đã bị xóa và
   *   appliedPromotions đã rỗng — để trống thì cột CK ra 0 hết.
   * @param {Array|null} cartItems Danh sách dòng hàng dùng để chia theo tỉ
   *   trọng tiền. Bỏ trống = giỏ hàng đang bán.
   */
  getPromotionDiscountMapBySku(promotions = null, cartItems = null) {
    const effectivePromotions = Array.isArray(promotions)
      ? promotions
      : typeof this.getEffectiveAppliedPromotions === "function"
        ? this.getEffectiveAppliedPromotions()
        : this.appliedPromotions || [];
    const sourceItems = Array.isArray(cartItems)
      ? cartItems
      : this.getDisplayCartItems() || [];
    const combined = {};

    for (const promo of effectivePromotions) {
      if (!promo || promo.type === "loyalty_points") {
        continue;
      }

      // Math.round chứ không phải Math.floor: cắt sàn ở đây làm mất tới 1đ
      // mỗi chương trình, và số lẻ đó rơi thẳng vào tổng phải thu.
      // Phải khớp với calculatePromotionDiscountTotal() trong pos-promotion.js
      // — hai chỗ này cùng chia một khoản tiền, lệch cách làm tròn là cột
      // CK(VNĐ) không cộng ra bằng dòng "Chiết khấu".
      const promoDiscount = Math.max(
        0,
        Math.round(Number(promo?.calculated_result?.discount_amount || 0)),
      );
      if (!(promoDiscount > 0)) {
        continue;
      }

      const exactLines =
        promo?.calculated_result && typeof promo.calculated_result === "object"
          ? promo.calculated_result.discount_lines
          : null;
      let promoDiscountBySku = {};

      if (exactLines && typeof exactLines === "object" && !Array.isArray(exactLines)) {
        const weightedEntries = Object.entries(exactLines)
          .map(([sku, amount]) => ({
            key: String(sku || "").trim(),
            weight: Math.max(0, Number(amount || 0)),
          }))
          .filter((entry) => entry.key && entry.weight > 0);
        promoDiscountBySku = this.allocateDiscountAcrossKeys(weightedEntries, promoDiscount);
      } else {
        const scope =
          typeof this.extractPromotionSkuScope === "function"
            ? this.extractPromotionSkuScope(promo)
            : [];

        if (!Array.isArray(scope) || scope.length === 0) {
          continue;
        }

        const scopedItems = sourceItems.filter((cartItem) => {
          if (!cartItem || this.isPromotionGiftCartItem(cartItem)) {
            return false;
          }

          const cartSku = String(cartItem?.sku || "").trim();
          return cartSku && scope.includes(cartSku);
        });

        const skuWeightMap = scopedItems.reduce((result, cartItem) => {
          const cartSku = String(cartItem?.sku || "").trim();
          const lineSubtotal =
            this.getDisplayPriceByUnit(cartItem) * this.getDisplayQtyByUnit(cartItem);
          if (cartSku && lineSubtotal > 0) {
            result[cartSku] = (result[cartSku] || 0) + lineSubtotal;
          }
          return result;
        }, {});

        promoDiscountBySku = this.allocateDiscountAcrossKeys(
          Object.entries(skuWeightMap).map(([sku, amount]) => ({
            key: sku,
            weight: amount,
          })),
          promoDiscount,
        );
      }

      Object.entries(promoDiscountBySku).forEach(([sku, amount]) => {
        combined[sku] = (combined[sku] || 0) + Math.max(0, Math.round(Number(amount || 0)));
      });
    }

    return combined;
  },

  getPromotionDiscountDetailMapBySku() {
    const effectivePromotions =
      typeof this.getEffectiveAppliedPromotions === "function"
        ? this.getEffectiveAppliedPromotions()
        : this.appliedPromotions || [];
    const combined = {};

    for (const promo of effectivePromotions) {
      const detailMap =
        promo?.calculated_result && typeof promo.calculated_result === "object"
          ? promo.calculated_result.discount_line_details
          : null;
      if (!detailMap || typeof detailMap !== "object" || Array.isArray(detailMap)) {
        continue;
      }

      Object.entries(detailMap).forEach(([sku, details]) => {
        const normalizedSku = String(sku || "").trim();
        if (!normalizedSku || !Array.isArray(details) || details.length === 0) {
          return;
        }
        if (!combined[normalizedSku]) {
          combined[normalizedSku] = [];
        }
        details.forEach((detail) => {
          if (detail && typeof detail === "object") {
            combined[normalizedSku].push({
              ...detail,
              promo_name: promo.name || "",
            });
          }
        });
      });
    }

    return combined;
  },

  getCartItemPromotionMeta(item) {
    if (!item || this.isPromotionGiftCartItem(item)) {
      return null;
    }

    const sku = String(item?.sku || "").trim();
    if (!sku) {
      return null;
    }

    const details = this.getPromotionDiscountDetailMapBySku()?.[sku] || [];
    if (!Array.isArray(details) || details.length === 0) {
      return null;
    }

    const sameSkuItems = (this.getDisplayCartItems() || []).filter((cartItem) => {
      if (!cartItem || this.isPromotionGiftCartItem(cartItem)) {
        return false;
      }
      return String(cartItem?.sku || "").trim() === sku;
    });

    return {
      sku,
      details,
      same_sku_row_count: sameSkuItems.length,
    };
  },

  getCartItemPromotionSummary(item) {
    const meta = this.getCartItemPromotionMeta(item);
    if (!meta || !Array.isArray(meta.details) || meta.details.length === 0) {
      return "";
    }

    const fixedBundleDetail = meta.details.find(
      (detail) => String(detail?.kind || "") === "fixed_bundle",
    );
    if (!fixedBundleDetail) {
      return "";
    }

    const label = String(fixedBundleDetail?.display_label || "").trim();
    if (!label) {
      return "";
    }

    if (Number(meta.same_sku_row_count || 0) > 1) {
      return "\u0110\u00e3 \u00e1p chi\u1ebft kh\u1ea5u theo quy \u0111\u1ed5i";
    }

    return label;
  },

  /**
   * Chiết khấu khuyến mãi rơi vào MỘT dòng hàng.
   * Xem chú thích của getPromotionDiscountMapBySku() về hai tham số sau —
   * bill in sau khi bán xong phải truyền bản chụp vào.
   */
  getCartItemPromotionDiscount(item, promotions = null, cartItems = null) {
    if (!item || this.isPromotionGiftCartItem(item)) {
      return 0;
    }

    const manualDiscount = typeof this.getManualPromotionDiscount === "function"
      ? Math.max(0, Number(this.getManualPromotionDiscount(item) || 0))
      : 0;
    if (manualDiscount > 0) {
      return manualDiscount;
    }

    const sku = String(item?.sku || "").trim();
    if (!sku) {
      return 0;
    }

    const qty = this.getDisplayQtyByUnit(item);
    if (!(qty > 0)) {
      return 0;
    }

    const skuDiscountTotal = Math.max(
      0,
      Number(this.getPromotionDiscountMapBySku(promotions, cartItems)?.[sku] || 0),
    );
    if (!(skuDiscountTotal > 0)) {
      return 0;
    }

    const sourceItems = Array.isArray(cartItems)
      ? cartItems
      : this.getDisplayCartItems() || [];

    const sameSkuItems = sourceItems.filter((cartItem) => {
      if (!cartItem || this.isPromotionGiftCartItem(cartItem)) {
        return false;
      }

      return String(cartItem?.sku || "").trim() === sku;
    });

    if (sameSkuItems.length <= 1) {
      return Math.max(0, Math.round(skuDiscountTotal));
    }

    const sameSkuDiscountMap = this.allocateDiscountAcrossKeys(
      sameSkuItems.map((cartItem, index) => ({
        key: this.getCartItemDiscountKey(cartItem) || `${sku}_${index}`,
        weight: this.getDisplayPriceByUnit(cartItem) * this.getDisplayQtyByUnit(cartItem),
      })),
      skuDiscountTotal,
    );

    return Math.max(
      0,
      Number(sameSkuDiscountMap[this.getCartItemDiscountKey(item)] || 0),
    );
  },

  getCartItemOriginalLineTotal(item) {
    const qty = this.getDisplayQtyByUnit(item);
    return Math.max(0, Math.round(this.getDisplayPriceByUnit(item) * qty));
  },

  getCartItemFinalLineTotal(item) {
    if (this.isPromotionGiftCartItem(item)) {
      return 0;
    }

    const originalTotal = this.getCartItemOriginalLineTotal(item);
    return Math.max(0, originalTotal - this.getCartItemPromotionDiscount(item));
  },

  getCartItemOriginalUnitPrice(item) {
    return Math.max(0, Math.round(this.getDisplayPriceByUnit(item)));
  },

  getCartItemFinalUnitPrice(item) {
    if (this.isPromotionGiftCartItem(item)) {
      return 0;
    }

    const qty = this.getDisplayQtyByUnit(item);
    if (!(qty > 0)) {
      return this.getCartItemOriginalUnitPrice(item);
    }

    return Math.max(0, Math.round(this.getCartItemFinalLineTotal(item) / qty));
  },

  hasCartItemPromotionDiscount(item) {
    return this.getCartItemPromotionDiscount(item) > 0;
  },

  hasDisplayPriceDiffByUnit(item) {
    if (item?.db_price_after_tax == null) return false;
    return this.getDisplayPriceByUnit(item) !== this.getDisplayDbPriceByUnit(item);
  },

  getDisplayCartItems(cartItems = null) {
    const sourceItems = Array.isArray(cartItems)
      ? cartItems
      : this.getCurrentTab()?.cart || [];
    const groupedItems = [];
    const groupMap = new Map();

    sourceItems.forEach((item, itemIndex) => {
      const isPromotionGift = this.isPromotionGiftCartItem(item);
      // Dòng nguồn bị tách hết thành quà chỉ còn lại để phục hồi dữ liệu gửi
      // backend; không để một dòng SL=0 cạnh dòng quà trong giao diện.
      if (!isPromotionGift && Number(this.getItemBaseQty(item) || 0) <= 0 && Number(item?.lowestGiftAppliedBaseQty || 0) > 0) {
        return;
      }

      const isTrackingItem =
        item?.isTracking === true ||
        item?.isTracking === 1 ||
        item?.isTracking === "1";
      const baseGroupKey = String(
        item?.tgsProductId ||
          item?.productId ||
          item?.barcodeMain ||
          item?.barcode_main ||
          item?.name ||
          itemIndex,
      );
      // HTSoft mode: mỗi cart item = 1 dòng riêng (không group gì cả)
      // Bình thường: cùng sản phẩm + cùng giá mới gộp
      // HTSoft items (even in normal mode) always separate rows; normal items group by product+price
      //
      // Quà khuyến mãi (isPromotionGift): mỗi suất một dòng riêng theo cartKey.
      //
      // "Quà tặng ngoài — chờ kế toán duyệt" (tgsPosGiftPending, xem
      // pos-gift-approval.js) LUÔN là dòng riêng: nó có thể trùng mã hàng với
      // một dòng quà khuyến mãi (mã đuôi Z), mà gộp lại thì nó biến mất sau
      // dòng quà KM và dính luôn trần "tối đa N" của chương trình.
      const groupKey = isPromotionGift
        ? `promo_gift_${item?.cartKey || itemIndex}`
        : (this.htSoftImportMode || item?.htsoft_discount != null || item?.tgsPosGiftPending)
        ? (item?.cartKey || String(itemIndex))
        : `${baseGroupKey}_p${String(item?.price || 0)}_u${String(item?.selectedSaleUnit || "")}_${String(item?.selectedSaleUnitRatio || 1)}`;
      const effectiveLotBarcodes = Array.isArray(item?.lotBarcodes)
        ? item.lotBarcodes
        : [];
      const effectiveLotDetails = Array.isArray(item?.lotDetails) && item.lotDetails.length > 0
        ? item.lotDetails.map((lot) => ({ ...lot }))
        : effectiveLotBarcodes.map((barcode) => ({ barcode }));

      if (!groupMap.has(groupKey)) {
        const initialLotBarcodes = [...effectiveLotBarcodes];
        const fallbackBaseUnit = String(item?.unit || "đơn vị");
        const normalizedSaleUnitConfigs = Array.isArray(item?.saleUnitConfigs) && item.saleUnitConfigs.length > 0
          ? this.normalizeSaleUnitConfigs(item.saleUnitConfigs, fallbackBaseUnit)
          : this.normalizeSaleUnitConfigs([], fallbackBaseUnit);
        const normalizedBaseSaleUnit = String(
          item?.baseSaleUnit ||
          normalizedSaleUnitConfigs.find((cfg) => Number(cfg?.ratio || 1) === 1)?.unit ||
          fallbackBaseUnit,
        );
        const normalizedSelectedSaleUnit = String(
          item?.selectedSaleUnit ||
          normalizedBaseSaleUnit ||
          fallbackBaseUnit,
        );
        const normalizedSelectedSaleUnitRatio = Number(item?.selectedSaleUnitRatio || 1) || 1;

        const groupedItem = {
          ...item,
          displayKey: `display_${groupKey}`,
          sourceCartKeys: item?.cartKey ? [item.cartKey] : [],
          sourceItems: [item],
          saleUnitConfigs: normalizedSaleUnitConfigs,
          baseSaleUnit: normalizedBaseSaleUnit,
          selectedSaleUnit: normalizedSelectedSaleUnit,
          selectedSaleUnitRatio: normalizedSelectedSaleUnitRatio,
          lotDetails: effectiveLotDetails,
          lotBarcodes: initialLotBarcodes,
          qty: (this.htSoftImportMode || item?.htsoft_discount != null)
            ? (item?.qty ?? initialLotBarcodes.length)
            : (initialLotBarcodes.length || item?.qty || 0),
          stockQty: Number(item?.stockQty || 0),
        };

        groupMap.set(groupKey, groupedItem);
        groupedItems.push(groupedItem);
        return;
      }

      const groupedItem = groupMap.get(groupKey);
      groupedItem.sourceItems.push(item);
      if (item?.cartKey) {
        groupedItem.sourceCartKeys.push(item.cartKey);
      }

      groupedItem.lotBarcodes = groupedItem.lotBarcodes.concat(effectiveLotBarcodes);
      groupedItem.lotDetails = groupedItem.lotDetails.concat(effectiveLotDetails);

      groupedItem.qty += effectiveLotBarcodes.length || item?.qty || 0;

      const nextStockQty = Number(item?.stockQty || 0);
      if (Number.isFinite(nextStockQty) && nextStockQty > 0) {
        groupedItem.stockQty = Math.max(
          Number(groupedItem.stockQty || 0),
          nextStockQty,
        );
      }
    });

    const displayItems = groupedItems.map((groupedItem) => {
      const notes = [
        ...new Set(
          groupedItem.sourceItems
            .map((item) => item?.note || "")
            .filter(Boolean),
        ),
      ];

      return {
        ...groupedItem,
        note: notes.length === 1 ? notes[0] : "",
      };
    });

    // Quà khuyến mãi luôn nằm sau toàn bộ dòng bán, kể cả khi SKU quà trùng
    // SKU hàng mua.
    const sortedDisplayItems = displayItems.sort((left, right) => {
      const leftGift = this.isPromotionGiftCartItem(left) ? 1 : 0;
      const rightGift = this.isPromotionGiftCartItem(right) ? 1 : 0;
      return leftGift - rightGift;
    });
    return sortedDisplayItems;
  },

  getRawCartItemsForDisplayItem(item) {
    const tab = this.getCurrentTab();
    if (!tab || !Array.isArray(tab.cart) || !item) {
      return [];
    }

    if (Array.isArray(item.sourceCartKeys) && item.sourceCartKeys.length > 0) {
      return tab.cart.filter((cartItem) => item.sourceCartKeys.includes(cartItem.cartKey));
    }

    if (item.cartKey) {
      return tab.cart.filter((cartItem) => cartItem.cartKey === item.cartKey);
    }

    return [];
  },

  resetLotSelectionState() {
    this.selectedLots = [];
    this.selectedLotDetailsByBarcode = {};
    this.availableLots = [];
    this.lotSearch = "";
  },

  // ===== HSD CHILD PRODUCT SELECTION =====

  /**
   * Mở modal chọn sản phẩm con HSD
   */
  async prepareHsdChildSelection(product) {
    const parentId = product.tgs_product_id || product.id;
    this.selectedHsdParent = {
      ...product,
      id: parentId,
      tgs_product_id: parentId,
      _refocusProductSearchAfterAdd: !!product._refocusProductSearchAfterAdd,
      _keepProductSearchOpen: !!product._keepProductSearchOpen,
    };
    this.hsdChildren = [];
    this.hsdChildQuantities = {};
    this.showHsdSelectionModal = true;

    await this.loadHsdChildren(parentId);
  },

  /**
   * Load danh sách con HSD từ server
   */
  async loadHsdChildren(parentProductId) {
    try {
      const formData = new FormData();
      formData.append("action", "tgs_pos_get_hsd_children");
      formData.append("product_id", parentProductId);
      formData.append("nonce", window.posTailwindConfig?.tgsNonce || "");

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        { method: "POST", body: formData },
      );

      const data = await response.json();

      if (data.success) {
        this.hsdChildren = (data.data.children || []).map((child) => ({
          ...child,
          tgsProductId: child.tgs_product_id || child.id,
        }));

        // Khởi tạo quantity = 0 cho mỗi child
        const quantities = {};
        this.hsdChildren.forEach((child) => {
          quantities[child.id] = 0;
        });
        this.hsdChildQuantities = quantities;

        if (this.hsdChildren.length === 0) {
          this.showToast("warning", "Không có sản phẩm con HSD nào");
          this.showHsdSelectionModal = false;
        }
      } else {
        this.hsdChildren = [];
        this.showToast("error", data?.data?.message || "Không thể tải sản phẩm con");
        this.showHsdSelectionModal = false;
      }
    } catch (error) {
      console.error("Error loading HSD children:", error);
      this.hsdChildren = [];
      this.showToast("error", "Lỗi kết nối");
      this.showHsdSelectionModal = false;
    }
  },

  /**
   * Tăng/giảm số lượng child trong modal HSD
   */
  changeHsdChildQty(childId, delta) {
    const child = this.hsdChildren.find((c) => c.id === childId);
    if (!child) return;

    const current = this.hsdChildQuantities[childId] || 0;
    const maxAvailable = child.stock_qty - this.getUsedQuantityForProduct(childId);
    const newQty = Math.max(0, Math.min(current + delta, maxAvailable));
    this.hsdChildQuantities[childId] = newQty;
  },

  setHsdChildQty(childId, qty) {
    const child = this.hsdChildren.find((c) => c.id === childId);
    if (!child) return;

    qty = parseInt(qty) || 0;
    const maxAvailable = child.stock_qty - this.getUsedQuantityForProduct(childId);
    this.hsdChildQuantities[childId] = Math.max(0, Math.min(qty, maxAvailable));
  },

  getHsdTotalSelected() {
    return Object.values(this.hsdChildQuantities || {}).reduce(
      (sum, qty) => sum + (parseInt(qty) || 0),
      0,
    );
  },

  getHsdChildMaxQty(childId) {
    const child = this.hsdChildren.find((c) => c.id === childId);
    if (!child) return 0;
    return Math.max(0, child.stock_qty - this.getUsedQuantityForProduct(childId));
  },

  /**
   * Xác nhận chọn sản phẩm con HSD → thêm vào giỏ hàng
   */
  confirmHsdChildSelection() {
    const totalSelected = this.getHsdTotalSelected();
    if (totalSelected === 0) {
      this.showToast("warning", "Vui lòng chọn số lượng ít nhất 1 sản phẩm");
      return;
    }

    const shouldRefocus = !!this.selectedHsdParent?._refocusProductSearchAfterAdd;
    const shouldKeepProductSearchOpen = !!this.selectedHsdParent?._keepProductSearchOpen;
    const flashProductId = this.selectedHsdParent?.id;

    this.hsdChildren.forEach((child) => {
      const qty = this.hsdChildQuantities[child.id] || 0;
      if (qty <= 0) return;

      const childProduct = {
        id: child.id,
        tgsProductId: child.tgs_product_id || child.id,
        name: child.display_name || child.name,
        price: child.price,
        priceBeforeTax: child.price_before_tax || child.price,
        tax: child.tax || 0,
        tax_missing: !!(child.tax_missing || child.taxMissing),
        image: child.image,
        barcodeMain: child.barcode_main || "",
        sku: child.sku || "",
        isTracking: false,
        is_tracking: false,
        stockQty: child.stock_qty,
        stock_qty: child.stock_qty,
        is_hsd_child: true,
        hsd: child.hsd,
        parentProductId: child.parent_product_id,
        is_under_24m: child.is_under_24m ?? 0,
        isUnder24m: child.is_under_24m == 1 || child.isUnder24m || false,
      };

      for (let i = 0; i < qty; i++) {
        const dummyBarcode = `NO_TRACK_${child.id}_${Date.now()}_${Math.random()
          .toString(36)
          .substr(2, 9)}`;
        this.addToCartWithLot(childProduct, dummyBarcode);
      }
    });

    // Reset state
    this.showHsdSelectionModal = false;
    this.selectedHsdParent = null;
    this.hsdChildren = [];
    this.hsdChildQuantities = {};

    if (!shouldKeepProductSearchOpen) {
      this.keyword = "";
      this.searchResults = [];
    }

    if (flashProductId && typeof this.showCartFlash === "function") {
      this.showCartFlash(flashProductId);
    }

    // this.showToast("success", `Đã thêm ${totalSelected} sp vào giỏ hàng`);

    if (shouldRefocus && typeof this.handleSuccessfulProductAdd === "function") {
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

  cancelHsdChildSelection() {
    this.showHsdSelectionModal = false;
    this.selectedHsdParent = null;
    this.hsdChildren = [];
    this.hsdChildQuantities = {};
  },

  async prepareTrackingProductSelection(product) {
    this.selectedProductForLot = {
      ...product,
      id: product?.tgs_product_id || product?.tgsProductId || product?.id,
      tgs_product_id: product?.tgs_product_id || product?.tgsProductId || product?.id,
      tgsProductId: product?.tgs_product_id || product?.tgsProductId || product?.id,
      isTracking: true,
      is_tracking: true,
      stockQty: product?.stock_qty ?? product?.stockQty ?? 0,
      stock_qty: product?.stock_qty ?? product?.stockQty ?? 0,
      _refocusProductSearchAfterAdd: !!product?._refocusProductSearchAfterAdd,
      _keepProductSearchOpen: !!product?._keepProductSearchOpen,
    };
    this.selectedLots = [];
    this.selectedLotDetailsByBarcode = {};
    this.availableLots = [];
    this.lotSearch = "";

    await this.loadProductLots(this.selectedProductForLot.id);

    if (this.availableLots.length > 0) {
      this.showLotSelectionModal = true;
    } else {
      this._htSoftTargetCartKey = null; // cancel: no lots available
      this.showLotSelectionModal = false;
      this.showToast("warning", "Không còn mã nào khả dụng");
    }
  },

  getSelectedLotDetail(lotBarcode) {
    if (!lotBarcode) return null;

    const cachedLotDetail = this.selectedLotDetailsByBarcode?.[lotBarcode];
    if (cachedLotDetail) {
      return cachedLotDetail;
    }

    const availableLot = Array.isArray(this.availableLots)
      ? this.availableLots.find((lot) => lot.barcode === lotBarcode)
      : null;

    if (!availableLot) {
      return null;
    }

    const normalizedLotDetail = this.buildLotDetail(availableLot, this.selectedProductForLot || {});
    if (!this.selectedLotDetailsByBarcode) {
      this.selectedLotDetailsByBarcode = {};
    }
    this.selectedLotDetailsByBarcode[lotBarcode] = normalizedLotDetail;
    return normalizedLotDetail;
  },

  buildProductForSelectedLot(lotDetail) {
    return {
      ...this.selectedProductForLot,
      id:
        this.selectedProductForLot?.tgs_product_id ||
        this.selectedProductForLot?.id,
      tgsProductId:
        this.selectedProductForLot?.tgs_product_id ||
        this.selectedProductForLot?.id,
      isTracking:
        !!this.selectedProductForLot?.is_tracking ||
        !!this.selectedProductForLot?.isTracking,
    };
  },

  buildLotDetail(lotInfo = {}, product = {}) {
    return {
      lot_id: lotInfo?.lot_id || 0,
      barcode: lotInfo?.barcode || lotInfo?.lot_barcode || "",
      lot_code: lotInfo?.lot_code || null,
      mfg_date: lotInfo?.mfg_date || null,
      exp_date: lotInfo?.exp_date || null,
      days_remaining: lotInfo?.days_remaining ?? null,
    };
  },

  /**
   * Load danh sách lot của sản phẩm
   */
  async loadProductLots(productId) {
    this.lotSearch = "";
    try {
      const tgs_product_id =
        this.selectedProductForLot?.tgs_product_id ||
        this.selectedProductForLot?.id ||
        productId;

      const formData = new FormData();
      formData.append("action", "tgs_pos_get_product_lots");
      formData.append("product_id", tgs_product_id);
      formData.append("quantity", 1);
      if (this.lotSearch) {
        formData.append("search", this.lotSearch);
      }
      formData.append("nonce", window.posTailwindConfig?.tgsNonce || "");

      const response = await fetch(
        window.posTailwindConfig?.ajaxUrl || "/wp-admin/admin-ajax.php",
        {
          method: "POST",
          body: formData,
        },
      );

      const data = await response.json();

      if (data.success) {
        this.availableLots = (data.data.lots || []).map((lot) => ({ ...lot }));
        this.availableLots.forEach((lot) => {
          if (Array.isArray(this.selectedLots) && this.selectedLots.includes(lot.barcode)) {
            this.selectedLotDetailsByBarcode[lot.barcode] = this.buildLotDetail(
              lot,
              this.selectedProductForLot || {},
            );
          }
        });
        if (this.selectedProductForLot) {
          this.selectedProductForLot.stock_qty = data.data.total || this.availableLots.length;
          this.selectedProductForLot.stockQty = data.data.total || this.availableLots.length;
        }
        if (this.availableLots.length === 0) {
          this.showToast("warning", "Không còn mã nào khả dụng");
        }
      } else {
        this.availableLots = [];
        this.showToast("error", "Không thể tải danh sách mã");
      }
    } catch (error) {
      console.error("Error loading lots:", error);
      this.availableLots = [];
    }
  },

  filteredLots() {
    const term = (this.lotSearch || "").toLowerCase();
    if (!term) return this.availableLots;
    return this.availableLots.filter(
      (lot) =>
        (lot.barcode || "").toLowerCase().includes(term) ||
        (lot.lot_code || "").toLowerCase().includes(term),
    );
  },

  toggleLotSelection(lotBarcode) {
    const index = this.selectedLots.indexOf(lotBarcode);
    if (index > -1) {
      this.selectedLots.splice(index, 1);
      if (this.selectedLotDetailsByBarcode?.[lotBarcode]) {
        delete this.selectedLotDetailsByBarcode[lotBarcode];
      }
    } else {
      this.selectedLots.push(lotBarcode);
      this.getSelectedLotDetail(lotBarcode);
    }
  },

  isLotInCart(lotBarcode) {
    if (!lotBarcode) return false;
    const tab = this.getCurrentTab();
    if (!tab || !Array.isArray(tab.cart)) return false;
    return tab.cart.some(
      (item) =>
        Array.isArray(item.lotBarcodes) &&
        item.lotBarcodes.includes(lotBarcode),
    );
  },

  toggleLotWithCart(lotBarcode) {
    if (this.isLotInCart(lotBarcode)) {
      const tab = this.getCurrentTab();
      for (const item of tab.cart) {
        if (
          Array.isArray(item.lotBarcodes) &&
          item.lotBarcodes.includes(lotBarcode)
        ) {
          this.removeLot(item, lotBarcode);
          this.showToast("info", "Đã xóa mã khỏi giỏ hàng");
          break;
        }
      }
    } else {
      this.toggleLotSelection(lotBarcode);
    }
  },

  confirmLotSelection() {
    if (this.selectedLots.length === 0) {
      this.showToast("warning", "Vui lòng chọn ít nhất 1 mã");
      return;
    }

    if (!this.selectedProductForLot) {
      this.showToast("error", "Lỗi: Không có sản phẩm được chọn");
      return;
    }

    const shouldRefocusProductSearchAfterAdd = !!this.selectedProductForLot
      ? !!this.selectedProductForLot._refocusProductSearchAfterAdd
      : false;
    const shouldKeepProductSearchOpen = !!this.selectedProductForLot
      ? !!this.selectedProductForLot._keepProductSearchOpen
      : false;
    const flashProductId = this.selectedProductForLot?.id || this.selectedProductForLot?.tgs_product_id || null;
    const wasPromotionDetailsOpen = this.showPromotionDetails === true;

    this.selectedLots.forEach((lotBarcode) => {
      const lotDetail = this.getSelectedLotDetail(lotBarcode);
      const product = this.buildProductForSelectedLot(lotDetail);
      this.addToCartWithLot(product, lotBarcode, lotDetail);
    });
    this._htSoftTargetCartKey = null; // clear after all lots processed

    this.showLotSelectionModal = false;
    this.selectedProductForLot = null;
    this.selectedLots = [];
    this.selectedLotDetailsByBarcode = {};
    this.availableLots = [];

    if (!shouldKeepProductSearchOpen) {
      this.keyword = "";
      this.searchResults = [];
    }

    if (wasPromotionDetailsOpen && this.promotionPickerOpen) {
      this.togglePromotionDetails(true);
    }

    if (flashProductId && typeof this.showCartFlash === "function") {
      this.showCartFlash(flashProductId);
    }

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

  addProductFromLotBarcode(lotData) {
    const product = {
      id: lotData.tgs_product_id,
      name: lotData.product_name,
      price: lotData.price,
      image: lotData.image,
      barcodeMain: lotData.barcode_main,
      isTracking: lotData.is_tracking,
      stockQty: lotData.stock_qty,
      tgsProductId: lotData.tgs_product_id,
      regularPrice: lotData.price,
      salePrice: null,
      sku: lotData.sku || "",
    };
    this.addToCartWithLot(
      product,
      lotData.lot_barcode,
      this.buildLotDetail(
        {
          lot_id: lotData.lot_id,
          barcode: lotData.lot_barcode,
          lot_code: lotData.lot_code,
          mfg_date: lotData.mfg_date,
          exp_date: lotData.exp_date,
        },
        product,
      ),
    );
  },

  isLotUsedInOtherTabs(lotBarcode, excludeTabId) {
    if (!lotBarcode) return false;
    return this.orderTabs.some(
      (tab) =>
        tab.id !== excludeTabId &&
        Array.isArray(tab.cart) &&
        tab.cart.some(
          (item) =>
            Array.isArray(item.lotBarcodes) &&
            item.lotBarcodes.includes(lotBarcode),
        ),
    );
  },

  getTabIndexForLot(lotBarcode) {
    if (!lotBarcode) return 0;
    const currentTabId = this.activeTabId;

    for (let i = 0; i < this.orderTabs.length; i++) {
      const tab = this.orderTabs[i];
      if (tab.id === currentTabId) continue;

      if (Array.isArray(tab.cart)) {
        const hasLot = tab.cart.some(
          (item) =>
            Array.isArray(item.lotBarcodes) &&
            item.lotBarcodes.includes(lotBarcode),
        );
        if (hasLot) {
          return i + 1;
        }
      }
    }
    return 0;
  },

  getUsedLotBarcodesForProduct(productId) {
    const usedBarcodes = new Set();
    this.orderTabs.forEach((tab) => {
      if (Array.isArray(tab.cart)) {
        tab.cart.forEach((item) => {
          if (item.productId === productId && Array.isArray(item.lotBarcodes)) {
            item.lotBarcodes.forEach((barcode) => {
              if (barcode) {
                usedBarcodes.add(barcode);
              }
            });
          }
        });
      }
    });
    return Array.from(usedBarcodes);
  },

  getUsedQuantityForProduct(productId) {
    let totalQty = 0;
    this.orderTabs.forEach((tab) => {
      if (Array.isArray(tab.cart)) {
        tab.cart.forEach((item) => {
          if (item.productId === productId && Array.isArray(item.lotBarcodes)) {
            // Hàng thường dùng barcode giả/thật để biểu diễn từng đơn vị.
            // Riêng HTsoft import cho phép qty độc lập với số barcode, nên phải
            // lấy số lớn hơn; nếu chỉ đếm barcode thì nút + có thể vượt tồn.
            totalQty += Math.max(
              item.lotBarcodes.length,
              Number(item.qty || 0),
            );
          }
        });
      }
    });
    return totalQty;
  },

  /**
   * Các hoá đơn KHÁC đang giữ mã hàng này, kèm số lượng.
   *
   * Tồn kho dùng chung cho mọi tab đang mở, nên hoá đơn 1 giữ 1 lon là hoá đơn 2
   * chỉ còn bán được 7. Trước đây thu ngân bấm "+" không lên số mà không hiểu
   * vì sao — phải nói rõ đang bị giữ ở hoá đơn nào.
   *
   * @returns {{label: string, qty: number}[]}
   */
  getOtherTabsHoldingProduct(productId) {
    const activeId = this.activeTabId;
    const holders = [];

    (this.orderTabs || []).forEach((tab, index) => {
      if (!tab || tab.id === activeId || !Array.isArray(tab.cart)) return;

      let qty = 0;
      tab.cart.forEach((item) => {
        if (item.productId === productId && Array.isArray(item.lotBarcodes)) {
          qty += item.lotBarcodes.length;
        }
      });

      if (qty > 0) {
        holders.push({
          label: typeof this.getTabDisplayLabel === "function"
            ? this.getTabDisplayLabel(tab, index)
            : "Hóa đơn " + (index + 1),
          qty,
        });
      }
    });

    return holders;
  },

  /** Câu mô tả ngắn: "Hóa đơn 1 đang giữ 1" */
  describeOtherTabsHolding(productId) {
    const holders = this.getOtherTabsHoldingProduct(productId);
    if (holders.length === 0) return "";
    return holders.map((h) => `${h.label} đang giữ ${h.qty}`).join(", ");
  },

  /** Tổng số lượng mã hàng này đang bị giữ ở các hoá đơn khác — ĐƠN VỊ NHỎ NHẤT */
  getOtherTabsHoldingBaseQty(item) {
    const pid = item?.productId || item?.tgsProductId;
    if (!pid) return 0;
    return this.getOtherTabsHoldingProduct(pid).reduce((s, h) => s + h.qty, 0);
  },

  /**
   * Số lượng bị hoá đơn khác giữ, quy về ĐÚNG ĐVT đang hiển thị ở dòng đó.
   *
   * Cột "SL tồn" hiển thị theo ĐVT (VD 19 Lốc_4), nên con số bị giữ cũng phải
   * cùng đơn vị — trước đây đếm theo đơn vị nhỏ nhất nên cùng một tình huống
   * mà hoá đơn này ghi −4, hoá đơn kia ghi −12, nhìn không hiểu gì.
   *
   * Lấy hiệu của chính 2 con số đang dùng để hiển thị nên luôn khớp:
   *   tồn hiển thị − còn bán được = bị giữ
   */
  getOtherTabsHoldingQty(item) {
    const shown = this.getDisplayStockByUnit(item);
    const sellable = this.getMaxSaleQtyByUnit(item);
    return Math.max(0, shown - sellable);
  },

  /** Tooltip cho ô SL tồn ở dòng giỏ */
  getStockHoldTooltip(item) {
    const pid = item?.productId || item?.tgsProductId;
    if (!pid) return "";

    const holders = this.getOtherTabsHoldingProduct(pid);
    if (holders.length === 0) return "";

    const unit = this.getSelectedSaleUnit(item);
    const ratio = this.getSelectedSaleUnitRatio(item);

    // Mô tả từng hoá đơn theo ĐVT của dòng này cho dễ đối chiếu
    const parts = holders.map((h) => {
      const inUnit = ratio > 0 ? h.qty / ratio : h.qty;
      const label = Number.isInteger(inUnit)
        ? `${inUnit} ${unit}`
        : `${h.qty} ${this.getBaseUnitLabel(item)}`;
      return `${h.label} đang giữ ${label}`;
    });

    return `Tồn dùng chung cho mọi hoá đơn đang mở. ${parts.join(", ")}. `
         + `Hoá đơn này còn bán được ${this.getMaxSaleQtyByUnit(item)} ${unit}.`;
  },

  /** Tên đơn vị nhỏ nhất của dòng giỏ (để mô tả khi số lẻ, không chia chẵn ĐVT) */
  getBaseUnitLabel(item) {
    const configs = Array.isArray(item?.saleUnitConfigs) ? item.saleUnitConfigs : [];
    const base = configs.find((c) => Number(c?.ratio) === 1);
    return String(base?.unit || item?.baseSaleUnit || item?.unit || "đơn vị");
  },

  addToCartWithLot(product, lotBarcode, lotDetail = null) {
    const tab = this.getCurrentTab();

    // HTsoft MATHANG.MHTID = 5: vật tư chỉ nhập, hệ thống quy định không được bán.
    if (Number(product?.htsoft_type) === 5) {
      this.showToast?.("error", `Mặt hàng ${product.sku || ""} hệ thống quy định không được bán (chỉ dùng xuất điều chỉnh).`);
      return false;
    }

    /*
     * Hàng Nội bộ vào giỏ là 0đ, không cần biết bảng giá trả về bao nhiêu.
     * Làm trên BẢN SAO để không sửa luôn giá trong danh sách sản phẩm đang
     * hiển thị (cùng một object được nhiều chỗ dùng chung).
     */
    if (this.isInternalItem(product)) {
      product = this.applyPromoSplitFreePrice({ ...product });
    }

    // Chốt cửa cuối tại đúng hàm ghi giỏ: mọi đường tìm kiếm, quét mã,
    // chọn lô/HSD và HTsoft import đều phải tôn trọng cùng một số tồn.
    const canAddOneBaseUnit = (stockOwner = product) => {
      const productId = stockOwner?.tgsProductId || stockOwner?.productId
        || product?.tgsProductId || product?.id;
      const stock = Number(
        product?.stockQty ?? product?.stock_qty
        ?? stockOwner?.stockQty ?? stockOwner?.stock_qty ?? 0,
      );
      const used = productId && typeof this.getUsedQuantityForProduct === "function"
        ? this.getUsedQuantityForProduct(productId)
        : 0;

      if (!(stock > 0)) {
        this.showToast("warning", "Sản phẩm đã hết hàng, không thể thêm vào giỏ.");
        return false;
      }
      if (used + 1 > stock) {
        const held = typeof this.describeOtherTabsHolding === "function"
          ? this.describeOtherTabsHolding(productId)
          : "";
        this.showToast(
          "warning",
          held
            ? `Giỏ đã giữ ${used}/${stock} — ${held}`
            : `Giỏ đã giữ hết tồn (${used}/${stock})`,
        );
        return false;
      }
      return true;
    };

    // Nâng cao mode + có targetCartKey: thêm barcode vào item hiện tại (openLotModalFromCart)
    if (this.htSoftImportMode && this._htSoftTargetCartKey && lotBarcode) {
      const targetItem = tab.cart.find(i => i.cartKey === this._htSoftTargetCartKey);
      // Do NOT clear _htSoftTargetCartKey here: confirmLotSelection may add multiple lots
      // to the same target in a forEach — all must land on the same row.
      if (!targetItem || targetItem.lotBarcodes.includes(lotBarcode)) {
        return false;
      }
      if (!canAddOneBaseUnit(targetItem)) {
        return false;
      }
      if (targetItem) {
        targetItem.lotBarcodes.push(lotBarcode);
        if (lotDetail) {
          if (!targetItem.lotDetails) targetItem.lotDetails = [];
          targetItem.lotDetails.push(lotDetail);
        }
      }
      this.updateChange();
      if (typeof this.queueCartStateSave === "function") this.queueCartStateSave();
      this.checkPromotions();
      return true;
    }
    // Nâng cao mode: luôn tạo dòng mới, không gộp vào item cũ
    const existingIndex = this.htSoftImportMode
      ? -1
      : tab.cart.findIndex(
          (item) =>
            !this.isPromotionGiftCartItem(item) &&
            item.productId === product.id,
        );

    if (lotBarcode && this.isLotUsedInOtherTabs(lotBarcode, tab.id)) {
      this.showToast("warning", "Mã này đang ở hóa đơn khác, không thể thêm.");
      return false;
    }

    const currentItem = existingIndex !== -1 ? tab.cart[existingIndex] : null;
    if (lotBarcode && currentItem?.lotBarcodes?.includes(lotBarcode)) {
      return false;
    }
    if (lotBarcode && !canAddOneBaseUnit(currentItem || product)) {
      return false;
    }

    if (existingIndex !== -1) {
      const existingItem = tab.cart[existingIndex];

      if (!Array.isArray(existingItem.saleUnitConfigs) || existingItem.saleUnitConfigs.length === 0) {
        existingItem.saleUnitConfigs = Array.isArray(product.saleUnitConfigs)
          ? product.saleUnitConfigs
          : this.normalizeSaleUnitConfigs([], product.unit || existingItem.unit || "đơn vị");
      }
      if (!existingItem.baseSaleUnit) {
        existingItem.baseSaleUnit = String(product.baseSaleUnit || product.unit || existingItem.unit || "đơn vị");
      }
      if (true || !existingItem.selectedSaleUnit) {
        existingItem.selectedSaleUnit = String(product.selectedSaleUnit || existingItem.baseSaleUnit || "đơn vị");
      }
      if (true || !existingItem.selectedSaleUnitRatio) {
        existingItem.selectedSaleUnitRatio = Number(product.selectedSaleUnitRatio || 1) || 1;
      }

      if (!(Number(existingItem.baseUnitPriceAfterTax || 0) > 0)) {
        existingItem.baseUnitPriceAfterTax =
          Number(product.baseUnitPriceAfterTax || product.db_price_after_tax || product.price || 0) || 0;
      }
      if (!(Number(existingItem.baseUnitPriceBeforeTax || 0) > 0)) {
        existingItem.baseUnitPriceBeforeTax =
          Number(product.baseUnitPriceBeforeTax || product.priceBeforeTax || product.price_before_tax || 0) || 0;
      }

      if (lotBarcode && !existingItem.lotBarcodes.includes(lotBarcode)) {
        existingItem.lotBarcodes.push(lotBarcode);
        if (lotDetail) {
          if (!existingItem.lotDetails) {
            existingItem.lotDetails = [];
          }
          existingItem.lotDetails.push(lotDetail);
        }
        existingItem.qty = existingItem.lotBarcodes.length;

        if (this.isMobile && !this.mobileCartExpanded) {
          this.expandMobileCart();
        }
      }

      if (product.stockQty !== undefined) {
        existingItem.stockQty = product.stockQty;
      } else if (product.stock_qty !== undefined) {
        existingItem.stockQty = product.stock_qty;
      }
    } else {
      const cartKey = `${product.id}_${Date.now()}`;
      tab.cart.push({
        cartKey: cartKey,
        productId: product.id,
        tgsProductId: product.tgsProductId || null,
        image: product.image,
        name: product.name,
        price: product.price,
        db_price_after_tax: product.price || null,
        baseUnitPriceAfterTax:
          Number(product.baseUnitPriceAfterTax || product.db_price_after_tax || product.price || 0) || 0,
        priceBeforeTax:
          product.priceBeforeTax || product.price_before_tax || product.price,
        baseUnitPriceBeforeTax:
          Number(product.baseUnitPriceBeforeTax || product.priceBeforeTax || product.price_before_tax || 0) || 0,
        tax: product.tax ?? 0,
        /*
         * Thuế suất chưa khai trong danh mục (`global_product_tax` rỗng).
         * KHÔNG được đoán 8%: cờ này theo dòng đến tận lúc thanh toán để chặn
         * ra đơn, vì thuế sai là sai luôn phiếu bán, báo cáo và hoá đơn điện tử.
         */
        taxMissing: !!(product.tax_missing || product.taxMissing),
        regularPrice: product.regularPrice || product.price,
        salePrice: product.salePrice,
        qty: lotBarcode ? 1 : 0,
        barcodeMain: product.barcodeMain || "",
        sku: product.sku || "",
        lotBarcodes: lotBarcode ? [lotBarcode] : [],
        lotDetails: lotDetail ? [lotDetail] : [],
        stockQty: product.stockQty ?? product.stock_qty ?? 0,
        isTracking: product.isTracking || false,
        saleUnitConfigs: Array.isArray(product.saleUnitConfigs)
          ? product.saleUnitConfigs
          : this.normalizeSaleUnitConfigs([], product.unit || "đơn vị"),
        baseSaleUnit: String(product.baseSaleUnit || product.unit || "đơn vị"),
        selectedSaleUnit: String(product.selectedSaleUnit || product.baseSaleUnit || product.unit || "đơn vị"),
        selectedSaleUnitRatio: Number(product.selectedSaleUnitRatio || 1) || 1,
        is_hsd_child: product.is_hsd_child || false,
        parentProductId: product.parentProductId || null,
        isUnder24m: product.is_under_24m == 1 || product.isUnder24m || false,
      });

      // Dòng vừa tạo cũng phải mang cờ hàng tặng mã Z, không chỉ mỗi giá 0
      this.applyPromoSplitFreePrice(tab.cart[tab.cart.length - 1]);

      if (this.isMobile && !this.mobileCartExpanded) {
        this.expandMobileCart();
      }
    }

    this.updateChange();
    if (typeof this.queueCartStateSave === "function") {
      this.queueCartStateSave();
    }
    this.checkPromotions();
    // Vừa thêm hàng → đối chiếu lại tồn/giá/ĐVT ở nền cho chắc
    if (typeof this.scheduleCartFreshnessCheck === "function") {
      this.scheduleCartFreshnessCheck();
    }
    return true;
  },

  getTotalLotCount() {
    const tab = this.getCurrentTab();
    return tab.cart.reduce((total, item) => {
      const baseQty = item.lotBarcodes ? item.lotBarcodes.length : item.qty || 0;
      const ratio = this.getSelectedSaleUnitRatio(item);
      return total + Math.floor(baseQty / ratio);
    }, 0);
  },

  getCartGroupCount() {
    return this.getDisplayCartItems().length;
  },

  removeLot(item, lotBarcode) {
    const tab = this.getCurrentTab();
    const rawItems = this.getRawCartItemsForDisplayItem(item);
    const rawItem = rawItems.find(
      (cartItem) =>
        Array.isArray(cartItem.lotBarcodes) &&
        cartItem.lotBarcodes.includes(lotBarcode),
    );

    if (!rawItem) return;

    const lotIndex = rawItem.lotBarcodes.findIndex((code) => code === lotBarcode);
    if (lotIndex > -1) {
      rawItem.lotBarcodes.splice(lotIndex, 1);
      if (Array.isArray(rawItem.lotDetails) && rawItem.lotDetails.length > 0) {
        rawItem.lotDetails = rawItem.lotDetails.filter(
          (lot) => (lot?.barcode || "") !== lotBarcode,
        );
      }
      // HTSoft mode: qty được set độc lập, không đồng bộ theo lotBarcodes
      if (!this.htSoftImportMode) {
        rawItem.qty = rawItem.lotBarcodes.length;
      }
    }

    // HTSoft mode: không bao giờ xóa item khi lot codes rỗng
    if (!this.htSoftImportMode && rawItem.lotBarcodes.length === 0) {
      const index = tab.cart.findIndex((cartItem) => cartItem.cartKey === rawItem.cartKey);
      if (index > -1) {
        tab.cart.splice(index, 1);
      }
    }

    this.updateChange();
    if (typeof this.queueCartStateSave === "function") {
      this.queueCartStateSave();
    }
    this.$nextTick(() => {
      this.checkPromotions();
    });
  },

  openProductDetail(item) {
    this.productDetail = {
      name: item.name,
      sku: item.sku || "",
      barcodeMain: item.barcodeMain || "",
      price: item.price,
      stockQty: item.stockQty,
      lotBarcodes: item.lotBarcodes || [],
      lotDetails: item.lotDetails || [],
    };
    this.showProductDetailModal = true;
  },

  closeProductDetail() {
    this.showProductDetailModal = false;
    this.productDetail = null;
  },

  async openLotModalFromCart(item) {
    if (this.htSoftImportMode) {
      this._htSoftTargetCartKey = item.cartKey;
    }
    const product = {
      id: item.productId,
      tgs_product_id: item.tgsProductId || item.productId,
      name: item.name,
      image: item.image,
      price: item.price,
      sku: item.sku || "",
      barcode_main: item.barcodeMain,
      stock_qty: item.stockQty,
      is_tracking: true,
    };

    await this.prepareTrackingProductSelection(product);
    // NOTE: _htSoftTargetCartKey intentionally NOT cleared here.
    // prepareTrackingProductSelection returns when modal OPENS, not when user confirms.
    // Clearing happens in confirmLotSelection (success) or cancel handlers.
  },

  // Nâng cao mode: đặt SL mục tiêu cho tracking item (độc lập với lotBarcodes)
  setHtSoftQty(item, newQty) {
    const rawItems = this.getRawCartItemsForDisplayItem(item);
    if (!rawItems.length) return false;
    const rawItem = rawItems[0];
    const currentQty = Math.max(
      Number(rawItem.qty || 0),
      Array.isArray(rawItem.lotBarcodes) ? rawItem.lotBarcodes.length : 0,
    );
    const productId = rawItem.tgsProductId || rawItem.productId;
    const usedInOtherTabs = Math.max(
      0,
      this.getUsedQuantityForProduct(productId) - currentQty,
    );
    const stock = Number(rawItem.stockQty ?? item?.stockQty ?? 0);
    const maxAvailable = Math.max(0, Math.floor(stock - usedInOtherTabs));
    const requestedQty = Math.max(0, parseInt(newQty) || 0);

    if (requestedQty > maxAvailable) {
      const held = typeof this.describeOtherTabsHolding === "function"
        ? this.describeOtherTabsHolding(productId)
        : "";
      this.showToast(
        "warning",
        held
          ? `Tối đa ${maxAvailable} sản phẩm — ${held}`
          : `Tồn chỉ còn ${maxAvailable} sản phẩm`,
      );
      return false;
    }

    const qty = requestedQty;
    // Nếu giảm xuống dưới số barcodes đã chọn, xóa bớt barcode
    while (rawItem.lotBarcodes && rawItem.lotBarcodes.length > qty) {
      const removed = rawItem.lotBarcodes.pop();
      if (rawItem.lotDetails) {
        const idx = rawItem.lotDetails.findIndex((d) => d.barcode === removed);
        if (idx !== -1) rawItem.lotDetails.splice(idx, 1);
      }
    }
    rawItem.qty = qty;
    this.updateChange();
    if (typeof this.queueCartStateSave === "function") this.queueCartStateSave();
    if (typeof this.scheduleCartFreshnessCheck === "function") {
      this.scheduleCartFreshnessCheck();
    }
    return true;
  },

  increaseHtSoftQty(item) {
    const rawItems = this.getRawCartItemsForDisplayItem(item);
    if (!rawItems.length) return;
    const current = rawItems[0].qty || rawItems[0].lotBarcodes?.length || 0;
    this.setHtSoftQty(item, current + 1);
  },

  decreaseHtSoftQty(item) {
    const rawItems = this.getRawCartItemsForDisplayItem(item);
    if (!rawItems.length) return;
    const current = rawItems[0].qty || rawItems[0].lotBarcodes?.length || 0;
    this.setHtSoftQty(item, current - 1);
  },

  async addQtyNonTracking(item, qtyToAdd = 1) {
    const rawItems = this.getRawCartItemsForDisplayItem(item);
    if (rawItems.length === 0) return;
    const rawItem = rawItems[0];
    const currentQty = rawItem.lotBarcodes ? rawItem.lotBarcodes.length : 0;
    await this.setQtyNonTracking(item, currentQty + qtyToAdd);
  },

  decreaseQtyNonTracking(item, qtyToRemove = 1) {
    const rawItems = this.getRawCartItemsForDisplayItem(item);
    if (rawItems.length === 0) return;
    const rawItem = rawItems[0];
    const currentQty = rawItem.lotBarcodes ? rawItem.lotBarcodes.length : 0;
    const newQty = Math.max(0, currentQty - qtyToRemove);

    if (newQty === 0) {
      this.removeFromCart(item);
    } else {
      while (rawItem.lotBarcodes.length > newQty && rawItem.lotBarcodes.length > 0) {
        rawItem.lotBarcodes.pop();
      }
      rawItem.qty = rawItem.lotBarcodes.length;
    }
    this.updateChange();
    if (typeof this.queueCartStateSave === "function") {
      this.queueCartStateSave();
    }
    this.$nextTick(() => {
      this.checkPromotions();
    });
  },

  async setQtyNonTracking(item, newQty) {
    if (this.isPromotionGiftCartItem(item) && typeof this.updatePromotionGiftCartItemQty === "function") {
      this.updatePromotionGiftCartItemQty(item, newQty);
      return;
    }

    const rawItems = this.getRawCartItemsForDisplayItem(item);
    if (rawItems.length === 0) return;
    const rawItem = rawItems[0];
    const currentQty = rawItem.lotBarcodes ? rawItem.lotBarcodes.length : 0;
    const tgs_product_id = rawItem.tgsProductId || rawItem.productId;
    newQty = parseInt(newQty) || 0;

    if (newQty < 0) newQty = 0;

    const usedInOtherTabs =
      this.getUsedQuantityForProduct(tgs_product_id) - currentQty;
    const maxAvailable = (rawItem.stockQty || item.stockQty) - usedInOtherTabs;

    if (newQty > maxAvailable) {
      const held = typeof this.describeOtherTabsHolding === "function"
        ? this.describeOtherTabsHolding(tgs_product_id)
        : "";
      this.showToast(
        "warning",
        held
          ? `Tối đa ${maxAvailable} — ${held}`
          : `Tối đa ${maxAvailable} sản phẩm (tồn kho)`,
      );
      newQty = maxAvailable;
    }

    if (newQty === currentQty) return;

    if (newQty < currentQty) {
      this.decreaseQtyNonTracking(item, currentQty - newQty);
      return;
    }

    const qtyToAdd = newQty - currentQty;

    for (let i = 0; i < qtyToAdd; i++) {
      const dummyBarcode = `NO_TRACK_${tgs_product_id}_${Date.now()}_${Math.random()
        .toString(36)
        .substr(2, 9)}`;
      rawItem.lotBarcodes.push(dummyBarcode);
    }

    rawItem.qty = rawItem.lotBarcodes.length;
    this.updateChange();
    if (typeof this.queueCartStateSave === "function") {
      this.queueCartStateSave();
    }
    this.$nextTick(() => {
      this.checkPromotions();
    });
  },

  // === BASIC CART OPERATIONS ===

  addToCart(product) {
    if (!product.inStock) return;
    this.addToCartWithLot(product, null);
  },

  removeFromCart(item) {
    const tab = this.getCurrentTab();
    const rawItems = this.getRawCartItemsForDisplayItem(item);

    /*
     * ─── BẤM × LÀ XOÁ CẢ DÒNG ───────────────────────────────────────────
     *
     * Một dòng trong bảng giỏ có thể là nhiều dòng thô gộp lại (cùng sản
     * phẩm, cùng giá, cùng ĐVT). Với quà khuyến mãi thì chuyện này là thường:
     * bốn chương trình cùng tặng một món → một dòng SL 7.
     *
     * Phải gỡ HẾT các suất quà gộp trong dòng đó. Bản trước chỉ gỡ theo
     * item.promoGiftKey — khoá của dòng thô đầu tiên — nên bấm × chỉ rụng một
     * suất, số lượng tụt xuống mà dòng vẫn nằm đó.
     */
    /*
     * Gộp hai nguồn: khoá lấy từ các dòng thô đang nằm trong giỏ, VÀ khoá lấy
     * từ danh sách suất quà của dòng. Suất đang để số lượng 0 không có dòng
     * trong giỏ nhưng vẫn đang bật — bỏ sót thì bấm × xong nó vẫn còn đó.
     */
    const fromCart = (rawItems.length > 0 ? rawItems : [item])
      .filter((raw) => this.isPromotionGiftCartItem(raw))
      .map((raw) => String(raw?.promoGiftKey || ""));

    const fromUnits = typeof this._getGiftRowUnits === "function"
      && this.isPromotionGiftCartItem(item)
      ? this._getGiftRowUnits(item).map((u) => String(u.key || ""))
      : [];

    const giftKeys = Array.from(new Set([...fromCart, ...fromUnits].filter(Boolean)));

    if (giftKeys.length > 0 && typeof this.detachPromotionGiftKeys === "function") {
      this.detachPromotionGiftKeys(giftKeys);

      // Dòng toàn quà thì gỡ xong là xong; còn lẫn hàng bán thì xử tiếp bên dưới
      const hasSaleLine = rawItems.some((raw) => !this.isPromotionGiftCartItem(raw));
      if (!hasSaleLine) {
        return;
      }
    }

    if (rawItems.length === 0) return;

    tab.cart = tab.cart.filter((cartItem) => {
      const isRemovedSaleItem = rawItems.some((rawItem) => rawItem.cartKey === cartItem.cartKey);
      if (isRemovedSaleItem) {
        return false;
      }

      if (cartItem?.promotionGiftShadow) {
        return false;
      }

      return true;
    });
    if (typeof this.syncGiftApprovalState === "function") {
      this.syncGiftApprovalState(tab);
    }
    this.updateChange();
    if (typeof this.queueCartStateSave === "function") {
      this.queueCartStateSave();
    }
    this.checkPromotions();
    // Bỏ hàng khỏi giỏ là nhả tồn cho hoá đơn khác → đồng bộ lại toàn bộ
    if (typeof this.scheduleCartFreshnessCheck === "function") {
      this.scheduleCartFreshnessCheck();
    }
  },

  addQty(item, qty) {
    const tab = this.getCurrentTab();
    const index = tab.cart.findIndex((i) => i.cartKey === item.cartKey);
    if (index === -1) return;

    const currentQty = Number(item.qty || 0);
    const afterAdd = currentQty + Number(qty || 0);
    if (afterAdd <= 0) {
      tab.cart.splice(index, 1);
    } else {
      const productId = item.tgsProductId || item.productId;
      const usedInOtherTabs = Math.max(
        0,
        this.getUsedQuantityForProduct(productId) - currentQty,
      );
      const maxAvailable = Math.max(
        0,
        Math.floor(Number(item.stockQty || 0) - usedInOtherTabs),
      );
      if (afterAdd > maxAvailable) {
        const held = typeof this.describeOtherTabsHolding === "function"
          ? this.describeOtherTabsHolding(productId)
          : "";
        this.showToast(
          "warning",
          held
            ? `Tối đa ${maxAvailable} sản phẩm — ${held}`
            : `Tồn chỉ còn ${maxAvailable} sản phẩm`,
        );
        return false;
      }
      tab.cart[index].qty = afterAdd;
    }
    this.updateChange();
    if (typeof this.queueCartStateSave === "function") {
      this.queueCartStateSave();
    }
    this.checkPromotions();
    return true;
  },

  clearCart() {
    const tab = this.getCurrentTab();
    tab.cart = [];
    if (typeof this.syncGiftApprovalState === "function") {
      this.syncGiftApprovalState(tab);
    }
    this.cash = 0;
    this.change = 0;
    this.orderNote = "";
    this.resetPromotions();
    this.giftProductLots = {};
    // Xóa ảnh bill sau khi thanh toán thành công
    tab.htSoftImages      = [];
    tab.htSoftInvoiceNo   = '';
    tab.htSoftPaymentHint = '';
    this.htSoftInvoiceImages  = [];
    this.htSoftInvoiceNo      = '';
    this.htSoftImageUploading = 0;
    this.htSoftMapResult      = [];
    this.htSoftImportMode     = false;
    if (typeof this.clearCartStorage === "function") {
      this.clearCartStorage();
    }
  },

  // Kiểm tra có item theo dõi nào chưa nhập đủ mã định danh không
  hasIncompleteTrackingItems() {
    const tab = this.getCurrentTab();
    if (!tab || !Array.isArray(tab.cart)) return false;
    return tab.cart.some((item) => {
      const isTrack =
        item.isTracking === true ||
        item.isTracking === 1 ||
        item.isTracking === "1";
      return isTrack && (item.lotBarcodes?.length || 0) < (item.qty || 0);
    });
  },

  roundUpToHundred(amount) {
    const value = Number(amount) || 0;
    if (value <= 0) return 0;
    return Math.ceil(value / 100) * 100;
  },

  // === CART TOTALS ===

  /*
   * ĐỒNG LÀ ĐƠN VỊ NHỎ NHẤT — LÀM TRÒN TỪNG DÒNG, RỒI MỚI CỘNG.
   *
   * Đơn giá theo ĐVCB gần như luôn có phần thập phân (23.000đ/lốc 3 lon →
   * 7.666,6667đ/lon), nên cộng thô cả giỏ rồi mới làm tròn MỘT LẦN thì phần lẻ
   * của từng dòng dồn lại và đội tổng lên 1đ so với tổng các dòng in trên bill.
   * Đã gặp thật: bill 46.000 + 36.000 + 36.000 + 64.000 = 182.000 nhưng tổng
   * phải thu ra 182.001, khách trả 182.000 → phiếu treo "chưa thanh toán 1đ".
   *
   * Quy tắc: TỔNG PHIẾU = TỔNG TIỀN CỦA TỪNG DÒNG, mỗi dòng đã tròn đồng.
   * Xem mo-hinh-tien-va-bang-local-ledger-item.md, mục 2.
   */
  getCartLineQty(item) {
    return this.htSoftImportMode
      ? (item?.qty || item?.lotBarcodes?.length || 0)
      : (item?.lotBarcodes?.length || item?.qty || 0);
  },

  /** Tiền hàng của dòng theo ĐƠN GIÁ, chưa trừ chiết khấu nào — tròn đồng */
  getCartLineGrossBeforeDiscount(item) {
    if (!item || this.isZeroValueGiftCartItem(item)) {
      return 0;
    }

    return Math.round(parseFloat(item.price || 0) * this.getCartLineQty(item));
  },

  /** CK% của phiếu nhập HTSoft, quy ra tiền cả dòng (tròn đồng) */
  getCartLineHtsoftDiscount(item) {
    if (!item || item.htsoft_discount == null || this.isZeroValueGiftCartItem(item)) {
      return 0;
    }

    const ck = parseFloat(item.htsoft_discount || 0);
    if (!(ck > 0)) {
      return 0;
    }

    const qty = this.getCartLineQty(item);
    const price = parseFloat(item.price || 0);

    return Math.max(
      0,
      this.getCartLineGrossBeforeDiscount(item) - Math.round(price * qty * (1 - ck / 100)),
    );
  },

  getCartLineGrossTotal(item) {
    return Math.max(
      0,
      this.getCartLineGrossBeforeDiscount(item) - this.getCartLineHtsoftDiscount(item),
    );
  },

  /** Tiền hàng TRƯỚC thuế của một dòng, cũng đã tròn đồng */
  getCartLineGrossBeforeTax(item) {
    if (!item || this.isZeroValueGiftCartItem(item)) {
      return 0;
    }

    const qty = this.getCartLineQty(item);

    if (item.htsoft_discount != null) {
      // HTSoft: price đã gồm thuế → bóc ngược từ thành tiền sau CK của dòng
      // Thuế suất đi theo mã hàng (global_product_tax), không có mặc định 8%.
      const taxRate = parseFloat(item.tax ?? 0) || 0;
      return Math.round((this.getCartLineGrossTotal(item) * 100) / (100 + taxRate));
    }

    const priceBeforeTax = parseFloat(item.priceBeforeTax || item.price || 0);
    return Math.round(priceBeforeTax * qty);
  },

  getTotalPrice() {
    const tab = this.getCurrentTab();
    return tab.cart.reduce(
      (total, item) => total + this.getCartLineGrossTotal(item),
      0,
    );
  },

  /*
   * Thuế = tiền dòng đã tròn đồng − tiền hàng trước thuế đã tròn đồng, cộng
   * theo từng dòng. Cách này bảo đảm "tiền hàng trước thuế + thuế = tổng tiền
   * hàng" khớp đến từng đồng; tính hai vế bằng hai công thức riêng thì có ngày
   * lệch nhau 1đ ngay trên màn hình.
   */
  getTotalTax() {
    const tab = this.getCurrentTab();
    return tab.cart.reduce(
      (total, item) =>
        total + (this.getCartLineGrossTotal(item) - this.getCartLineGrossBeforeTax(item)),
      0,
    );
  },

  getSubtotalBeforeTax() {
    const tab = this.getCurrentTab();
    return tab.cart.reduce(
      (total, item) => total + this.getCartLineGrossBeforeTax(item),
      0,
    );
  },

  getTotalWithTax() {
    if (this.htSoftImportMode) {
      // HTSoft: làm tròn tổng thanh toán lên bậc 100 (vd 11.199 -> 11.200)
      return this.roundUpToHundred(this.getTotalPrice());
    }
    const subtotal = this.getTotalPrice();
    const afterDiscount = subtotal - this.getCombinedDiscountTotal();
    return Math.max(0, afterDiscount);
  },

  getCombinedDiscountTotal() {
    const manual = typeof this.getManualPromotionDiscountTotal === "function"
      ? Math.max(0, Number(this.getManualPromotionDiscountTotal() || 0))
      : 0;
    return Math.max(0, Number(this.totalDiscount || 0)) + manual;
  },

  getSubtotalBeforeDiscount() {
    return this.getTotalPrice();
  },

  getItemTax(item) {
    return this.getCartLineGrossTotal(item) - this.getCartLineGrossBeforeTax(item);
  },

  getItemTotalWithTax(item) {
    return this.getCartLineGrossTotal(item);
  },
};
