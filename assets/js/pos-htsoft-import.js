/**
 * POS HTSoft Import Module
 *
 * Xử lý chế độ nâng cao: Import hóa đơn HTSoft bằng AI nhận diện ảnh.
 * - Toggle chế độ HTSoft (ẩn/hiện khuyến mãi)
 * - Upload / paste ảnh hóa đơn
 * - Gọi AI phân tích → nhận list sản phẩm + khách hàng
 * - Map SKU HTSoft sang sản phẩm nội bộ
 * - Fill cart + fill khách hàng
 *
 * Expose: window.posHtSoftImportMethods
 */

window.posHtSoftImportMethods = {
  // ─── TOGGLE MODE ────────────────────────────────────────────────────

  /**
   * Bật/tắt chế độ HTSoft Import.
   * Khi tắt: reset toàn bộ state HTSoft.
   */
  toggleHtSoftMode() {
    this.htSoftImportMode = !this.htSoftImportMode;
    if (!this.htSoftImportMode) {
      this._htSoftReset();
    }
  },

  // ─── MODAL ──────────────────────────────────────────────────────────

  openHtSoftImportModal() {
    this._htSoftReset();
    this.showHtSoftImportModal = true;
    // Auto-focus drop zone so Ctrl+V paste works immediately
    this.$nextTick(() => {
      this.$refs?.htSoftDropZone?.focus();
    });
  },

  closeHtSoftImportModal() {
    this.showHtSoftImportModal = false;
  },

  openHtSoftCameraCaptureFromMobile() {
    this.htSoftImportMode = true;
    this.openHtSoftImportModal();
    this.$nextTick(() => {
      this.htSoftTriggerCameraCapture();
    });
  },

  htSoftTriggerCameraCapture() {
    const cameraInput = this.$refs?.htSoftCameraInput;
    if (!cameraInput) {
      this.htSoftImportError = 'Không tìm thấy camera trên thiết bị này.';
      return;
    }
    this.htSoftShowCaptureConfirm = false;
    cameraInput.click();
  },

  htSoftHandleCameraCapture(event) {
    const file = event.target?.files?.[0];
    if (file) {
      this._htSoftLoadFiles([file], false);
      this.htSoftShowCaptureConfirm = true;
    }
    if (event.target) event.target.value = '';
  },

  async htSoftConfirmCapturedImage() {
    const selectedCount = Array.isArray(this.htSoftRawFiles) ? this.htSoftRawFiles.length : 0;
    if (selectedCount === 0) {
      this.htSoftImportError = 'Vui lòng chụp ảnh trước.';
      return;
    }
    this.htSoftShowCaptureConfirm = false;
    await this.processHtSoftImage();
  },

  htSoftRetakeCapturedImage() {
    this._htSoftClearSelectedImage();
    this.htSoftTriggerCameraCapture();
  },

  // ─── PASTE LISTENER ─────────────────────────────────────────────────

  /**
   * Gắn sự kiện paste và Ctrl+V keydown khi modal đang mở.
   * Được gọi từ init() trong pos-tailwind.js.
   */
  initHtSoftPasteListener() {
    // Cách 1: paste event (khi drop zone đang có focus)
    document.addEventListener('paste', (e) => {
      if (!this.showHtSoftImportModal) return;
      this._htSoftExtractImageFromPaste(e);
    });

    // Cách 2: Ctrl+V keydown → Clipboard API
    // Hoạt động ngay cả khi focus đang ở nơi khác (input khác, không có focus...)
    document.addEventListener('keydown', (e) => {
      if (!this.showHtSoftImportModal) return;
      if (!e.ctrlKey || e.key.toLowerCase() !== 'v') return;
      // Bỏ qua nếu đang gõ trong text input/textarea (để không chặn paste text)
      const tag = document.activeElement?.tagName;
      if (tag === 'INPUT' || tag === 'TEXTAREA') return;
      if (!navigator.clipboard?.read) return;
      e.preventDefault();
      navigator.clipboard.read().then((clipItems) => {
        for (const clipItem of clipItems) {
          const imageType = clipItem.types.find((t) => t.startsWith('image/'));
          if (imageType) {
            clipItem.getType(imageType).then((blob) => {
              const file = new File([blob], 'paste.png', { type: imageType });
              this._htSoftLoadFiles([file], false);
            });
            break;
          }
        }
      }).catch(() => {
        // Clipboard API bị từ chối — paste event sẽ xử lý nếu có focus
      });
    });
  },

  /**
   * Handler gắn trực tiếp vào drop zone (@paste) để đảm bảo
   * Chrome nhận ảnh khi drop zone có focus.
   */
  htSoftHandlePasteEvent(e) {
    this._htSoftExtractImageFromPaste(e);
  },

  _htSoftExtractImageFromPaste(e) {
    const items = (e.clipboardData || e.originalEvent?.clipboardData)?.items;
    if (!items) return;
    for (let i = 0; i < items.length; i++) {
      if (items[i].type.startsWith('image/')) {
        const file = items[i].getAsFile();
        if (file) {
          this._htSoftLoadFiles([file], false);
        }
        break;
      }
    }
  },

  // ─── FILE HANDLING ──────────────────────────────────────────────────

  /** Xử lý file chọn từ input hoặc drop zone */
  htSoftHandleFileInput(event) {
    const files = Array.from(event.target?.files || []);
    if (files.length) this._htSoftLoadFiles(files, false);
    // Reset value để có thể chọn lại cùng file lần sau
    if (event.target) event.target.value = '';
  },

  htSoftHandleDrop(event) {
    event.preventDefault();
    const files = Array.from(event.dataTransfer?.files || []);
    if (files.length) this._htSoftLoadFiles(files, false);
  },

  htSoftHandleDragOver(event) {
    event.preventDefault();
  },

  _htSoftLoadFile(file) {
    this._htSoftLoadFiles([file], true);
  },

  _htSoftLoadFiles(files, replaceExisting = false) {
    const incomingFiles = Array.isArray(files) ? files : [];
    const allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    const validFiles = incomingFiles.filter((file) => file && allowed.includes(file.type));
    if (!validFiles.length) {
      this.htSoftImportError = 'Chỉ hỗ trợ ảnh JPG, PNG, WEBP, GIF.';
      return;
    }

    if (replaceExisting) {
      this._htSoftRevokeAllPreviewUrls();
      this.htSoftRawFiles = [];
      this.htSoftImagePreviews = [];
    }

    const nextFiles = [...(this.htSoftRawFiles || []), ...validFiles];
    const nextPreviews = [...(this.htSoftImagePreviews || [])];
    validFiles.forEach((file) => {
      nextPreviews.push(URL.createObjectURL(file));
    });

    this.htSoftRawFiles = nextFiles;
    this.htSoftImagePreviews = nextPreviews;
    this.htSoftRawFile = nextFiles[0] || null;
    this.htSoftImagePreview = nextPreviews[0] || null;

    this.htSoftImportError = '';
    this.htSoftMappingDone = false;
    this.htSoftShowCaptureConfirm = false;
  },

  htSoftRemoveSelectedImage(index) {
    const files = [...(this.htSoftRawFiles || [])];
    const previews = [...(this.htSoftImagePreviews || [])];
    if (index < 0 || index >= files.length) return;

    const url = previews[index];
    if (url && typeof url === 'string' && url.startsWith('blob:')) {
      URL.revokeObjectURL(url);
    }

    files.splice(index, 1);
    previews.splice(index, 1);

    this.htSoftRawFiles = files;
    this.htSoftImagePreviews = previews;
    this.htSoftRawFile = files[0] || null;
    this.htSoftImagePreview = previews[0] || null;
    this.htSoftShowCaptureConfirm = false;

    if (!files.length) {
      this.htSoftImportItems = [];
      this.htSoftMapResult = [];
      this.htSoftMappingDone = false;
      this.htSoftImportError = '';
      this.htSoftDiffWarning = '';
    }
  },

  _htSoftRevokeAllPreviewUrls() {
    const previews = this.htSoftImagePreviews || [];
    previews.forEach((url) => {
      if (typeof url === 'string' && url.startsWith('blob:')) {
        URL.revokeObjectURL(url);
      }
    });
  },

  _htSoftClearSelectedImage() {
    this._htSoftRevokeAllPreviewUrls();
    this.htSoftRawFile = null;
    this.htSoftRawFiles = [];
    this.htSoftImagePreview = null;
    this.htSoftImagePreviews = [];
    this.htSoftImportItems = [];
    this.htSoftMapResult = [];
    this.htSoftMappingDone = false;
    this.htSoftImportError = '';
    this.htSoftDiffWarning = '';
    this.htSoftShowCaptureConfirm = false;
  },

  // ─── AI PROCESSING ──────────────────────────────────────────────────

  /**
   * Gọi AJAX: tgs_ai_process_pos_file
   * Upload ảnh lên server, AI phân tích, trả về items + customer
   */
  async processHtSoftImage() {
    const filesToSend = Array.isArray(this.htSoftRawFiles) && this.htSoftRawFiles.length
      ? this.htSoftRawFiles
      : (this.htSoftRawFile ? [this.htSoftRawFile] : []);
    if (!filesToSend.length) {
      this.htSoftImportError = 'Vui lòng chọn ít nhất 1 ảnh trước.';
      return;
    }

    this.htSoftIsProcessing = true;
    this.htSoftImportError = '';
    this.htSoftImportItems = [];
    this.htSoftMapResult = [];
    this.htSoftMappingDone = false;
    this.htSoftImportCustomer = null;

    const formData = new FormData();
    formData.append('action', 'tgs_ai_process_pos_file');
    formData.append('nonce', window.posTailwindConfig?.tgsNonce || '');
    formData.append('scan_mode', this.htSoftScanMode || 'htsoft');
    formData.append('image_quality', this.htSoftSendHighQualityImage ? 'high' : 'normal');
    filesToSend.forEach((file) => {
      formData.append('files[]', file, file.name);
    });

    try {
      const resp = await fetch(window.posTailwindConfig?.ajaxUrl, {
        method: 'POST',
        body: formData,
        credentials: 'same-origin',
      });
      // PHP deprecated notices / warnings may be prepended before JSON —
      // read as text, strip everything before first '{' then parse.
      const rawText = await resp.text();
      const jsonStart = rawText.indexOf('{');
      if (jsonStart < 0) throw new Error('Phản hồi không hợp lệ từ server.');
      const json = JSON.parse(rawText.slice(jsonStart));

      if (!json.success) {
        this.htSoftImportError = json.data?.message || 'AI không xử lý được ảnh này.';
        return;
      }

      const rawData = json.data?.raw_data;
      if (!rawData || !Array.isArray(rawData.items) || rawData.items.length === 0) {
        this.htSoftImportError = 'AI không tìm thấy sản phẩm nào trong ảnh.';
        return;
      }

      this.htSoftImportItems    = rawData.items;
      this.htSoftImportCustomer = rawData.customer || null;
      this.htSoftImportTotal    = rawData.htsoft_total || 0;
      this.htSoftInvoiceNo      = rawData.invoice_no || '';

      // Auto-upload scan image to monitor log storage (background, non-blocking)
      filesToSend.forEach((file) => this._htSoftUploadInvoiceImage(file));

      // Tự động map SKU sau khi nhận được kết quả AI
      await this.mapHtSoftSkus(rawData.items);

    } catch (err) {
      this.htSoftImportError = 'Lỗi kết nối: ' + (err.message || err);
    } finally {
      this.htSoftIsProcessing = false;
    }
  },

  // ─── SKU MAPPING ────────────────────────────────────────────────────

  /**
   * Gọi AJAX: tgs_pos_htsoft_map_skus
   * Nhận danh sách SKU từ AI, map sang sản phẩm nội bộ.
   * @param {Array} aiItems - array item từ AI {sku, name, quantity, unit_price, discount_percent, total_amount}
   */
  async mapHtSoftSkus(aiItems) {
    const items = aiItems
      .map((item, index) => ({
        index,
        sku: item.sku || '',
        name: item.name || '',
      }))
      .filter((item) => item.sku || item.name);

    if (items.length === 0) {
      this.htSoftImportError = 'Không có SKU/tên sản phẩm để map.';
      return;
    }

    this.htSoftIsProcessing = true;
    this.htSoftImportError  = '';

    const formData = new FormData();
    formData.append('action', 'tgs_pos_htsoft_map_skus');
    formData.append('nonce', window.posTailwindConfig?.tgsNonce || '');
    formData.append('items', JSON.stringify(items));

    try {
      const resp = await fetch(window.posTailwindConfig?.ajaxUrl, {
        method: 'POST',
        body: formData,
        credentials: 'same-origin',
      });
      const rawText = await resp.text();
      const jsonStart = rawText.indexOf('{');
      if (jsonStart < 0) throw new Error('Phản hồi map SKU không hợp lệ.');
      const json = JSON.parse(rawText.slice(jsonStart));

      if (!json.success) {
        this.htSoftImportError = json.data?.message || 'Lỗi khi map SKU.';
        return;
      }

      const mapResults = json.data?.results || [];

      // Ghép AI items với map results
      this.htSoftMapResult = aiItems.map((aiItem, index) => {
        const mapped = mapResults.find((r) => Number(r.ai_index) === index) || {
          ai_index: index,
          htsoft_sku: aiItem.sku || '',
          ai_name: aiItem.name || '',
          found: false,
          note: 'SKU không có trong phản hồi map.',
          ambiguous: false,
          candidates: [],
        };

        // Tính giá theo công thức HTSoft (giá đã có VAT 8%)
        const pricing = this._calcHtSoftPricing(aiItem);

        return {
          ...aiItem,
          ...mapped,
          ...pricing,
          manual_choice: false,
          selected: !!mapped.found,
        };
      });

      this.htSoftMappingDone = true;
      this.rebuildHtSoftWarnings();

    } catch (err) {
      this.htSoftImportError = 'Lỗi kết nối khi map SKU: ' + (err.message || err);
    } finally {
      this.htSoftIsProcessing = false;
    }
  },

    rebuildHtSoftWarnings() {
      const warnings = [];
      const notFound = this.htSoftMapResult.filter((r) => !r.found && !r.ambiguous);
      const stripped = this.htSoftMapResult.filter((r) => r.found && r.suffix_stripped);
      const fuzzy = this.htSoftMapResult.filter((r) => r.found && r.is_fuzzy_warning);
      const ambiguous = this.htSoftMapResult.filter((r) => r.ambiguous);

      if (notFound.length > 0) {
        warnings.push(`⚠️ ${notFound.length} dòng chưa tìm thấy: ${notFound.map((r) => r.htsoft_sku || r.ai_name || 'N/A').join(', ')}`);
      }
      if (stripped.length > 0) {
        warnings.push(`🔄 ${stripped.length} SKU đã bỏ đuôi B: ${stripped.map((r) => r.note).join(' | ')}`);
      }
      if (fuzzy.length > 0) {
        warnings.push(`🟠 ${fuzzy.length} dòng khớp gần đúng (fuzzy >= 0.70). Cần kiểm tra lại trước khi fill.`);
      }
      if (ambiguous.length > 0) {
        warnings.push(`❗ ${ambiguous.length} dòng đang mơ hồ (ambiguous). Vui lòng chọn đúng sản phẩm trong bảng.`);
      }

      this.htSoftDiffWarning = warnings.join('\n');
    },

    applyHtSoftSuggestion(rowIndex, candidateIndex) {
      const item = this.htSoftMapResult[rowIndex];
      if (!item || !Array.isArray(item.candidates)) return;

      const chosen = item.candidates[candidateIndex];
      if (!chosen) return;

      Object.assign(item, {
        found: true,
        ambiguous: false,
        selected: true,
        manual_choice: true,
        manual_candidates: Array.isArray(item.candidates) ? item.candidates.slice() : [],
        mapped_sku: chosen.mapped_sku,
        product_id: chosen.product_id,
        product_name: chosen.product_name,
        unit: chosen.unit,
        is_tracking: chosen.is_tracking,
        stock_qty: chosen.stock_qty,
        thumbnail: chosen.thumbnail,
        db_price_after_tax: chosen.db_price_after_tax ?? null,
        confidence: chosen.confidence,
        match_type: 'manual_ambiguous_choice',
        is_fuzzy_warning: true,
        note: `Đã chọn thủ công: ${chosen.product_name} (${(chosen.confidence || 0).toFixed(2)}%)`,
        candidates: [],
      });

      this.rebuildHtSoftWarnings();
    },

    reselectHtSoftSuggestion(rowIndex) {
      const item = this.htSoftMapResult[rowIndex];
      if (!item) return;

      const backupCandidates = Array.isArray(item.manual_candidates) && item.manual_candidates.length
        ? item.manual_candidates.slice()
        : (Array.isArray(item.candidates) ? item.candidates.slice() : []);

      Object.assign(item, {
        found: false,
        ambiguous: true,
        selected: false,
        manual_choice: false,
        mapped_sku: item.htsoft_sku || '',
        product_id: null,
        product_name: '',
        unit: '',
        is_tracking: 0,
        stock_qty: 0,
        thumbnail: '',
        db_price_after_tax: null,
        confidence: 0,
        match_type: 'manual_reselect',
        note: 'Đã hủy chọn thủ công. Vui lòng chọn lại sản phẩm.',
        candidates: backupCandidates,
      });

      this.rebuildHtSoftWarnings();
    },

  // ─── PRICING ────────────────────────────────────────────────────────

  /**
   * Tính giá lưu DB từ giá HTSoft (đã bao gồm VAT 8%).
   *
   * price_with_tax   = unit_price (HTSoft)
   * price_before_tax = unit_price / 1.08
   * discount_amount  = price_before_tax * discount_percent / 100
   * price_after_discount = price_before_tax * (1 - discount_percent/100)
   *                      = (total_amount / quantity) / 1.08
   * tax_amount       = price_after_discount * 0.08 * quantity
   *
   * @param {Object} aiItem
   * @returns {Object} pricing fields
   */
  _calcHtSoftPricing(aiItem) {
    const qty              = parseFloat(aiItem.quantity)         || 1;
    const unitPriceVat     = parseFloat(aiItem.unit_price)       || 0;
    const discountPercent  = parseFloat(aiItem.discount_percent) || 0;
    const totalAmountVat   = parseFloat(aiItem.total_amount)     || 0;

    const priceBeforeTax       = unitPriceVat / 1.08;
    const discountAmountPerUnit = priceBeforeTax * (discountPercent / 100);
    const priceAfterDiscount   = priceBeforeTax - discountAmountPerUnit;
    const taxAmount            = priceAfterDiscount * 0.08 * qty;

    return {
      // Dùng cho DB (ledger_item)
      db_price:                    Math.round(priceBeforeTax),
      db_price_after_discount:     Math.round(priceAfterDiscount),
      db_discount_percent:         discountPercent,
      db_discount_type:            'percent',
      db_discount_amount:          Math.round(discountAmountPerUnit * qty),
      db_tax_percent:              8,
      db_tax_amount:               Math.round(taxAmount),
      // Hiển thị
      display_unit_price_vat:      unitPriceVat,
      display_total_amount_vat:    totalAmountVat,
      display_qty:                 qty,
    };
  },

  // ─── FILL CART ──────────────────────────────────────────────────────

  /**
   * Fill các sản phẩm đã map vào cart.
   * - Xóa cart hiện tại (dùng clearCart() có sẵn)
   * - Chỉ fill sản phẩm đã tìm thấy (found=true)
    * - Sản phẩm is_tracking=1: vẫn giữ qty theo hóa đơn để tính tiền ngay,
    *   nhưng đặt cờ _needs_lot_selection để buộc quét/chọn lot trước khi hoàn tất.
   * - Sản phẩm is_gift_type=1 (mã Z): gift_type=1
   */
  /**
   * @param {boolean} appendMode - true = thêm vào giỏ hiện tại (không xóa), false = xóa giỏ rồi fill
   */
  fillHtSoftItemsToCart(appendMode = false) {
    if (!this.htSoftMappingDone || !this.htSoftMapResult.length) return;

    const tab = this.getCurrentTab();
    if (!tab) return;

    // Xóa giỏ chỉ khi không phải append mode
    if (!appendMode) {
      tab.cart = [];
    }

    for (const item of this.htSoftMapResult) {
      if (!item.found || !item.selected) continue;

      // Giữ SL theo hóa đơn cho cả hàng tracking để tổng tiền hiển thị đúng ngay sau khi fill.
      // Việc bắt buộc quét/chọn lot vẫn kiểm soát bằng _needs_lot_selection.
      const isTracking = item.is_tracking ? true : false;
      const qty = Math.max(1, item.display_qty || 1);

      const cartKey = `htsoft_${item.product_id}_${Date.now()}_${Math.random().toString(36).slice(2, 6)}`;

      const cartItem = {
        cartKey:         cartKey,
        productId:       item.product_id,
        tgsProductId:    item.product_id,
        image:           item.thumbnail || '',
        name:            item.product_name,
        sku:             item.mapped_sku,
        unit:            item.unit || '',
        // Giá hiển thị gần tên SP = giá sau thuế từ DB (local_product_price_after_tax)
        price:           item.display_unit_price_vat,
        // Giá trên phiếu (HTSoft/hoá đơn in) — dùng cho Đ.giá input
        htsoft_invoice_price: item.display_unit_price_vat,
        // Giá sau thuế từ DB website — để so sánh
        db_price_after_tax:   item.db_price_after_tax != null ? item.db_price_after_tax : null,
        // Cờ cảnh báo: giá trên phiếu ≠ giá DB
        htsoft_price_differs: item.db_price_after_tax != null && item.display_unit_price_vat !== item.db_price_after_tax,
        // Giá lưu DB (trước thuế)
        priceBeforeTax:  item.db_price,
        tax:             8,
        regularPrice:    item.db_price_after_tax != null ? item.db_price_after_tax : item.display_unit_price_vat,
        salePrice:       null,
        qty:             qty,
        lotBarcodes:     [],
        lotDetails:      [],
        stockQty:        item.stock_qty ?? 0,
        isTracking:      isTracking,
        is_hsd_child:    false,
        parentProductId: null,
        isUnder24m:      false,
        // Dữ liệu HTSoft thêm để saveOrder xử lý đúng
        htsoft_mode:          true,
        htsoft_discount:      item.db_discount_percent,
        htsoft_discount_type: 'percent',
        htsoft_tax_percent:   8,
        gift_type:            item.is_gift_type || 0,
        _needs_lot_selection: isTracking,
      };

      tab.cart.push(cartItem);
    }

    // Trigger recalculate
    if (typeof this.updateChange === 'function') this.updateChange();
    if (typeof this.queueCartStateSave === 'function') this.queueCartStateSave();
    if (typeof this.checkPromotions === 'function') this.checkPromotions();

    // Fill khách hàng nếu có
    if (this.htSoftImportCustomer?.phone) {
      this.fillHtSoftCustomer(this.htSoftImportCustomer);
    }

    this.closeHtSoftImportModal();
    this.htSoftDiffWarning = '';
  },

  // ─── CUSTOMER FILL ──────────────────────────────────────────────────

  /**
   * Tìm khách hàng theo SĐT, hoặc pre-fill form tạo mới nếu chưa có.
   * @param {{phone: string, name: string}} customerData
   */
  fillHtSoftCustomer(customerData) {
    if (!customerData?.phone) return;

    const phone = customerData.phone.replace(/\D/g, '');
    if (!phone) return;

    // Dùng customerSearch state để trigger tìm khách (pos-customer.js)
    this.customerSearch = phone;
    if (typeof this.searchCustomer === 'function') {
      this.searchCustomer();
    }
  },

  // ─── PER-ITEM EDIT ──────────────────────────────────────────────────

  /**
   * Tính thành tiền hiển thị cho 1 dòng (giá có VAT × SL × (1 - CK%)).
   */
  calcHtSoftLineTotal(item) {
    const qty         = item?.qty || item?.lotBarcodes?.length || 0;
    const priceVat    = item?.price || 0;
    const discountPct = item?.htsoft_discount || 0;
    return Math.round(priceVat * qty * (1 - discountPct / 100));
  },

  /**
   * Cập nhật đơn giá (có VAT 8%) cho 1 cart item.
   * Tự động recalc db_price, db_price_after_discount.
   */
  updateHtSoftItemPrice(cartKey, newPriceWithTax) {
    if (!cartKey || newPriceWithTax < 0) return;
    const tab = this.getCurrentTab();
    if (!tab) return;
    const item = tab.cart.find((i) => i.cartKey === cartKey);
    if (!item) return;

    const discPct            = item.htsoft_discount || 0;
    const priceBeforeTax     = newPriceWithTax / 1.08;
    const priceAfterDiscount = priceBeforeTax * (1 - discPct / 100);

    item.price                  = newPriceWithTax;
    item.htsoft_invoice_price   = newPriceWithTax;
    item.priceBeforeTax         = Math.round(priceBeforeTax);
    item.db_price               = Math.round(priceBeforeTax);
    item.db_price_after_discount = Math.round(priceAfterDiscount);
    // Recalc cờ cảnh báo sau khi giá thay đổi
    item.htsoft_price_differs   = item.db_price_after_tax != null && newPriceWithTax !== item.db_price_after_tax;

    if (typeof this.updateChange === 'function') this.updateChange();
    if (typeof this.queueCartStateSave === 'function') this.queueCartStateSave();
  },

  /**
   * Cập nhật chiết khấu % cho 1 cart item. Recalc db_price_after_discount.
   */
  updateHtSoftItemDiscount(cartKey, newDiscountPct) {
    const pct = Math.max(0, Math.min(100, newDiscountPct || 0));
    const tab = this.getCurrentTab();
    if (!tab) return;
    const item = tab.cart.find((i) => i.cartKey === cartKey);
    if (!item) return;

    const priceBeforeTax     = (item.price || 0) / 1.08;
    const priceAfterDiscount = priceBeforeTax * (1 - pct / 100);

    item.htsoft_discount         = pct;
    item.db_discount_percent     = pct;
    item.db_price                = Math.round(priceBeforeTax);
    item.db_price_after_discount = Math.round(priceAfterDiscount);

    if (typeof this.updateChange === 'function') this.updateChange();
    if (typeof this.queueCartStateSave === 'function') this.queueCartStateSave();
  },

  /**
   * Tách 1 mã định danh cuối ra thành dòng cart mới.
   * Dùng khi cùng SKU nhưng cần bán với giá/CK khác nhau.
   */
  splitCartItem(cartKey) {
    const tab = this.getCurrentTab();
    if (!tab) return;
    const itemIdx = tab.cart.findIndex((i) => i.cartKey === cartKey);
    if (itemIdx === -1) return;
    const orig = tab.cart[itemIdx];
    if ((orig.lotBarcodes?.length || 0) <= 1) return;

    // Lấy mã định danh cuối ra
    const lastBarcode = orig.lotBarcodes[orig.lotBarcodes.length - 1];
    const lastDetail  = orig.lotDetails?.length
      ? orig.lotDetails[orig.lotDetails.length - 1]
      : null;

    // Bớt 1 khỏi dòng gốc
    orig.lotBarcodes = orig.lotBarcodes.slice(0, -1);
    if (orig.lotDetails?.length) {
      orig.lotDetails = orig.lotDetails.slice(0, -1);
    }

    // Tạo dòng mới với cartKey riêng
    const newCartKey = cartKey + '_s' + Date.now();
    const newItem = Object.assign({}, orig, {
      cartKey:    newCartKey,
      lotBarcodes: [lastBarcode],
      lotDetails:  lastDetail ? [lastDetail] : [],
    });
    tab.cart.splice(itemIdx + 1, 0, newItem);

    if (typeof this.updateChange === 'function') this.updateChange();
    if (typeof this.queueCartStateSave === 'function') this.queueCartStateSave();
  },

  // ─── RESET ──────────────────────────────────────────────────────────

  _htSoftReset() {
    this._htSoftRevokeAllPreviewUrls();
    this.htSoftImportItems    = [];
    this.htSoftMapResult      = [];
    this.htSoftImportCustomer = null;
    this.htSoftImportTotal    = 0;
    this.htSoftIsProcessing   = false;
    this.htSoftImportError    = '';
    this.htSoftDiffWarning    = '';
    this.htSoftSendHighQualityImage = false;
    this.htSoftRawFile        = null;
    this.htSoftRawFiles       = [];
    this.htSoftImagePreview   = null;
    this.htSoftImagePreviews  = [];
    this.htSoftShowCaptureConfirm = false;
    this.htSoftMappingDone    = false;
    this.htSoftInvoiceImages   = [];
    this.htSoftInvoiceNo       = '';
    this.htSoftImageUploading  = 0;
    // htSoftScanMode giữ nguyên (tab chọn bởi người dùng, không reset theo từng ảnh)
  },

  // ─── INVOICE IMAGE HELPERS ──────────────────────────────────────────

  /**
   * Upload một file ảnh lên wp-content/uploads/htsoft-invoices/{blog_id}/{date}/
   * và thêm URL kết quả vào htSoftInvoiceImages.
   * @param {File} file
   */
  async _htSoftUploadInvoiceImage(file) {
    this.htSoftImageUploading = (this.htSoftImageUploading || 0) + 1;
    const fd = new FormData();
    fd.append('action', 'tgs_htsoft_monitor_upload_image');
    // Dùng nonce (tmd_pos_nonce) — PHP verify khớp action này
    fd.append('nonce', window.posTailwindConfig?.nonce || '');
    fd.append('blog_id', window.posTailwindConfig?.blogId || '');
    fd.append('file', file, file.name || 'invoice.jpg');
    try {
      const resp = await fetch(window.posTailwindConfig?.ajaxUrl, {
        method: 'POST',
        body: fd,
        credentials: 'same-origin',
      });
      const json = await resp.json();
      if (json.success && json.data?.url) {
        // Spread thay vì push() để đảm bảo Alpine.js v2 detect thay đổi
        this.htSoftInvoiceImages = [
          ...this.htSoftInvoiceImages,
          { url: json.data.url, name: json.data.filename || file.name },
        ];
      } else {
        console.warn('[HTSoft Monitor] Upload thất bại:', json.data?.message || 'Lỗi không xác định');
      }
    } catch (e) {
      console.warn('[HTSoft Monitor] Upload error:', e);
    } finally {
      this.htSoftImageUploading = Math.max(0, (this.htSoftImageUploading || 1) - 1);
    }
  },

  /**
   * Handler nút "+ Ảnh bill" — cho phép chọn nhiều ảnh bổ sung
   * @param {Event} e - change event của <input type="file">
   */
  htSoftHandleExtraImages(e) {
    const files = Array.from(e.target.files || []);
    const input = e.target;
    files.forEach((f) => this._htSoftUploadInvoiceImage(f));
    // setTimeout để tránh conflict với Alpine.js event cycle;
    // không reset đồng bộ ngay trong handler — gây block lần click tiếp theo
    setTimeout(() => { input.value = ''; }, 0);
  },

  /**
   * Xoá ảnh bill khỏi htSoftInvoiceImages (không xoá file server)
   * @param {number} index
   */
  htSoftRemoveInvoiceImage(index) {
    // filter thay vì splice() để Alpine.js v2 detect thay đổi
    this.htSoftInvoiceImages = this.htSoftInvoiceImages.filter((_, i) => i !== index);
  },

  // ─── PER-TAB IMAGE STATE ─────────────────────────────────────────────────

  /**
   * Lưu ảnh bill hiện tại vào tab object (gọi trước khi switch sang tab khác).
   * @param {object} tab
   */
  syncHtSoftImagesToTab(tab) {
    if (!tab) return;
    tab.htSoftImages    = [...(this.htSoftInvoiceImages || [])];
    tab.htSoftInvoiceNo = this.htSoftInvoiceNo || '';
  },

  /**
   * Phục hồi ảnh bill từ tab object (gọi sau khi switch vào tab mới).
   * @param {object} tab
   */
  restoreHtSoftImagesFromTab(tab) {
    if (!tab) return;
    this.htSoftInvoiceImages = [...(tab.htSoftImages || [])];
    this.htSoftInvoiceNo     = tab.htSoftInvoiceNo || '';
    this.htSoftImageUploading = 0;
  },
};
