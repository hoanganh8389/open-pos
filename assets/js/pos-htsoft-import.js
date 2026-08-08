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

/*
 * Thuế suất chỉ dùng khi CHƯA biết thuế của mã hàng (chưa map ra sản phẩm).
 * Thuế suất thật luôn lấy theo từng mã hàng từ DB — xem _htSoftTaxPercent().
 */
const HTSOFT_FALLBACK_TAX = 8;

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

  requestCloseHtSoftImportModal() {
    const confirmed = window.confirm('Bạn có chắc muốn tắt modal HTSoft? Dữ liệu import hiện tại sẽ được làm mới khi mở lại.');
    if (!confirmed) return;
    this.closeHtSoftImportModal();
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

  // ─── EXCEL IMPORT ───────────────────────────────────────────────────

  htSoftHandleExcelSalesFileInput(event) {
    const file = event?.target?.files?.[0] || null;
    this.htSoftExcelSalesFile = file;
    this.htSoftExcelSalesFileName = file?.name || '';
    if (event?.target) event.target.value = '';
  },

  htSoftHandleExcelCustomerFileInput(event) {
    const file = event?.target?.files?.[0] || null;
    this.htSoftExcelCustomerFile = file;
    this.htSoftExcelCustomerFileName = file?.name || '';
    if (event?.target) event.target.value = '';
  },

  clearHtSoftExcelBatch() {
    this.htSoftExcelSalesFile = null;
    this.htSoftExcelCustomerFile = null;
    this.htSoftExcelSalesFileName = '';
    this.htSoftExcelCustomerFileName = '';
    this.htSoftExcelHeaders = { sales: [], customer: [] };
    this.htSoftExcelBatchResult = [];
    this.htSoftExcelBatchSummary = null;
    this.htSoftExcelSelectedBillKey = '';
    this.htSoftExcelProcessedBillKeys = [];
    this.htSoftExcelBillMapCache = {};
    this.htSoftExcelBillTabMap = {};
    this.htSoftImportItems = [];
    this.htSoftMapResult = [];
    this.htSoftImportCustomer = null;
    this.htSoftImportTotal = 0;
    this.htSoftInvoiceNo = '';
    this.htSoftInvoiceDateTime = '';
    this.htSoftImportSource = 'image';
    this.htSoftMappingDone = false;
    this.htSoftImportError = '';
    this.htSoftDiffWarning = '';
  },

  async processHtSoftExcelFiles() {
    if (!this.htSoftExcelSalesFile) {
      this.htSoftImportError = 'Vui lòng chọn file bán hàng trước.';
      return;
    }

    this.htSoftIsProcessing = true;
    this.htSoftImportError = '';
    this.htSoftDiffWarning = '';

    try {
      this._htSoftEnsureXlsxReady();
      const salesSheet = await this._htSoftReadWorkbookRows(this.htSoftExcelSalesFile);
      const customerSheet = this.htSoftExcelCustomerFile
        ? await this._htSoftReadWorkbookRows(this.htSoftExcelCustomerFile)
        : [];

      const customerParse = customerSheet.length
        ? this._htSoftParseCustomerExcelRows(customerSheet)
        : { headers: [], map: {}, totalRows: 0 };
      const salesParse = this._htSoftParseSalesExcelRows(salesSheet, customerParse.map || {});

      this.htSoftExcelHeaders = {
        sales: salesParse.headers,
        customer: customerParse.headers,
      };
      this.htSoftExcelBatchResult = salesParse.bills;
      this.htSoftExcelBatchSummary = {
        bill_count: salesParse.bills.length,
        line_count: salesParse.totalRows,
        matched_customer_count: salesParse.bills.filter((bill) => !!bill.customer.phone).length,
        customer_row_count: customerParse.totalRows || 0,
      };
      this.htSoftExcelProcessedBillKeys = [];
      this.htSoftExcelBillMapCache = {};
      this.htSoftExcelBillTabMap = {};
      this.htSoftImportSource = 'excel';

      if (!salesParse.bills.length) {
        this.htSoftImportError = 'Không đọc được bill nào từ file bán hàng.';
        this.htSoftMapResult = [];
        this.htSoftMappingDone = false;
        return;
      }

      this.selectHtSoftExcelBill(salesParse.bills[0].bill_key, { autoMap: false });
      await this.mapHtSoftExcelBill(salesParse.bills[0].bill_key);
    } catch (error) {
      this.htSoftImportError = error?.message || 'Không thể đọc file Excel.';
    } finally {
      this.htSoftIsProcessing = false;
    }
  },

  selectHtSoftExcelBill(billKey, options = {}) {
    const bill = (this.htSoftExcelBatchResult || []).find((item) => item.bill_key === billKey);
    if (!bill) return;

    this.htSoftExcelSelectedBillKey = bill.bill_key;
    this.htSoftImportItems = bill.items || [];
    this.htSoftImportCustomer = bill.customer || null;
    this.htSoftImportTotal = bill.htsoft_total || 0;
    this.htSoftInvoiceNo = bill.invoice_no || '';
    this.htSoftInvoiceDateTime = bill.invoice_datetime || '';
    this.htSoftImportSource = 'excel';
    this.htSoftImportError = '';

    const cachedMap = this.htSoftExcelBillMapCache?.[bill.bill_key];
    if (Array.isArray(cachedMap) && cachedMap.length) {
      this.htSoftMapResult = cachedMap.map((item) => ({ ...item }));
      this.htSoftMappingDone = true;
      this.rebuildHtSoftWarnings();
      return;
    }

    this.htSoftMapResult = [];
    this.htSoftMappingDone = false;
    if (options.autoMap) {
      this.mapHtSoftExcelBill(bill.bill_key);
    }
  },

  async mapHtSoftExcelBill(billKey = '') {
    const targetKey = billKey || this.htSoftExcelSelectedBillKey;
    const bill = (this.htSoftExcelBatchResult || []).find((item) => item.bill_key === targetKey);
    if (!bill) {
      this.htSoftImportError = 'Không tìm thấy bill để map.';
      return;
    }

    this.htSoftExcelSelectedBillKey = bill.bill_key;
    this.htSoftImportItems = bill.items || [];
    this.htSoftImportCustomer = bill.customer || null;
    this.htSoftImportTotal = bill.htsoft_total || 0;
    this.htSoftInvoiceNo = bill.invoice_no || '';
    this.htSoftInvoiceDateTime = bill.invoice_datetime || '';
    this.htSoftImportSource = 'excel';

    await this.mapHtSoftSkus(bill.items || []);

    if (Array.isArray(this.htSoftMapResult) && this.htSoftMapResult.length) {
      this.htSoftExcelBillMapCache = {
        ...(this.htSoftExcelBillMapCache || {}),
        [bill.bill_key]: this.htSoftMapResult.map((item) => ({ ...item })),
      };

      this.htSoftExcelBatchResult = (this.htSoftExcelBatchResult || []).map((row) => {
        if (row.bill_key !== bill.bill_key) return row;
        const selectedCount = this.htSoftMapResult.filter((item) => item.found && item.selected).length;
        const mappedCount = this.htSoftMapResult.filter((item) => item.found).length;
        const ambiguousCount = this.htSoftMapResult.filter((item) => item.ambiguous).length;
        const unmatchedCount = this.htSoftMapResult.filter((item) => !item.found && !item.ambiguous).length;
        return {
          ...row,
          mapped_count: mappedCount,
          selected_count: selectedCount,
          ambiguous_count: ambiguousCount,
          unmatched_count: unmatchedCount,
          map_ready: true,
        };
      });
    }
  },

  openHtSoftExcelBillTab(billKey = '') {
    const targetKey = billKey || this.htSoftExcelSelectedBillKey;
    const bill = (this.htSoftExcelBatchResult || []).find((item) => item.bill_key === targetKey);
    if (!bill) {
      this.htSoftImportError = 'Không tìm thấy bill để mở tab.';
      return null;
    }

    const existingTabId = this.htSoftExcelBillTabMap?.[targetKey];
    const existingTab = existingTabId
      ? (this.orderTabs || []).find((tab) => tab.id === existingTabId)
      : null;

    if (existingTab) {
      this.switchTab(existingTab.id);
      return existingTab.id;
    }

    this.addNewTab();
    const tab = this.getCurrentTab();
    if (!tab) return null;

    const title = bill.invoice_no ? `HT ${bill.invoice_no}` : `HT ${targetKey}`;
    if (typeof this.setTabTitle === 'function') {
      this.setTabTitle(tab.id, title);
    }
    tab.htSoftInvoiceNo = bill.invoice_no || '';
    tab.htSoftInvoiceDateTime = bill.invoice_datetime || '';
    tab.htSoftPaymentHint = this._htSoftNormalizePaymentHint(bill?.customer?.payment_hint || '');

    this.htSoftExcelBillTabMap = {
      ...(this.htSoftExcelBillTabMap || {}),
      [targetKey]: tab.id,
    };

    return tab.id;
  },

  async fillHtSoftExcelBillToTab(billKey = '', appendMode = false) {
    const targetKey = billKey || this.htSoftExcelSelectedBillKey;
    const bill = (this.htSoftExcelBatchResult || []).find((item) => item.bill_key === targetKey);
    if (!bill) {
      this.htSoftImportError = 'Không tìm thấy bill để fill vào tab.';
      return;
    }

    if (!this.htSoftExcelBillMapCache?.[targetKey]?.length) {
      await this.mapHtSoftExcelBill(targetKey);
    } else {
      this.selectHtSoftExcelBill(targetKey);
    }

    if (!this.htSoftMapResult.length) {
      this.htSoftImportError = 'Bill này chưa có dữ liệu map hợp lệ để fill.';
      return;
    }

    const fillableItems = this.htSoftMapResult.filter((item) => item.found && item.selected);
    if (fillableItems.length === 0) {
      const mappedCount = this.htSoftMapResult.filter((item) => item.found).length;
      this.htSoftImportError = `Bill này chưa có dòng nào sẵn sàng để fill (mapped: ${mappedCount}/${this.htSoftMapResult.length}).`;
      return;
    }

    const tabId = this.openHtSoftExcelBillTab(targetKey);
    if (!tabId) {
      this.htSoftImportError = 'Không tạo được tab hóa đơn cho bill này.';
      return;
    }

    this.switchTab(tabId);

    // switchTab() sẽ restore state theo tab và có thể làm rỗng htSoftMapResult ở tab mới.
    // Nạp lại bill đang xử lý từ cache để đảm bảo fill dùng đúng dữ liệu map.
    this.selectHtSoftExcelBill(targetKey, { autoMap: false });
    if (!this.htSoftMapResult.length && this.htSoftExcelBillMapCache?.[targetKey]?.length) {
      this.htSoftMapResult = this.htSoftExcelBillMapCache[targetKey].map((item) => ({ ...item }));
      this.htSoftMappingDone = true;
    }

    if (!this.htSoftMapResult.length) {
      this.htSoftImportError = 'Mất dữ liệu map sau khi chuyển tab. Vui lòng bấm Map lại bill rồi thử Fill.';
      return;
    }

    const targetTab = (this.orderTabs || []).find((tab) => tab.id === tabId);
    if (!targetTab) {
      this.htSoftImportError = 'Không tìm thấy tab đích để fill bill.';
      return;
    }

    // Dùng chung pipeline fill đã ổn định của luồng AI để tránh lệch hành vi cart/customer.
    this.htSoftImportSource = 'excel';
    this.htSoftImportCustomer = bill.customer || null;
    this.htSoftInvoiceNo = bill.invoice_no || '';
    this.htSoftInvoiceDateTime = bill.invoice_datetime || '';
    this.fillHtSoftItemsToCart(appendMode);

    this.htSoftImportError = '';
  },

  _htSoftEnsureXlsxReady() {
    if (!window.XLSX) {
      throw new Error('Thư viện XLSX chưa sẵn sàng. Vui lòng tải lại trang.');
    }
  },

  async _htSoftReadWorkbookRows(file) {
    this._htSoftEnsureXlsxReady();
    const buffer = await file.arrayBuffer();
    const workbook = window.XLSX.read(buffer, {
      type: 'array',
      raw: false,
      cellDates: false,
      dense: true,
    });
    const firstSheetName = workbook.SheetNames?.[0];
    if (!firstSheetName) {
      throw new Error(`File ${file.name} không có sheet dữ liệu.`);
    }
    const sheet = workbook.Sheets[firstSheetName];
    return window.XLSX.utils.sheet_to_json(sheet, { header: 1, raw: false, defval: '' }) || [];
  },

  _htSoftNormalizeExcelHeader(value) {
    return String(value || '')
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .replace(/đ/gi, 'd')
      .replace(/[^a-z0-9]+/gi, ' ')
      .trim()
      .toLowerCase();
  },

  _htSoftFindHeaderIndex(headerRow, aliases) {
    const normalizedHeaders = (headerRow || []).map((header) => this._htSoftNormalizeExcelHeader(header));
    return normalizedHeaders.findIndex((header) => aliases.includes(header));
  },

  _htSoftNormalizePhone(phone) {
    return String(phone || '').replace(/\D+/g, '');
  },

  _htSoftNormalizeMoney(value) {
    if (value == null || value === '') return 0;
    const normalized = String(value)
      .trim()
      .replace(/[^0-9,.-]/g, '')
      .replace(/[.,](?=\d{3}(\D|$))/g, '')
      .replace(/,(?=\d{1,2}$)/g, '.')
      .replace(/\.(?=\d{1,2}$)/g, '.');
    const parsed = Number(normalized);
    return Number.isFinite(parsed) ? parsed : 0;
  },

  _htSoftRoundDiscount(value) {
    return Math.round((Number(value) || 0) * 10000) / 10000;
  },

  _htSoftDeriveDiscountPercent(quantity, unitPrice, totalAmount) {
    const qty = Number(quantity) || 0;
    const price = Number(unitPrice) || 0;
    const total = Number(totalAmount) || 0;
    if (qty <= 0 || price <= 0 || total <= 0) return 0;
    const gross = qty * price;
    if (gross <= 0) return 0;
    const percent = ((gross - total) / gross) * 100;
    if (!Number.isFinite(percent) || percent < 0) return 0;
    return this._htSoftRoundDiscount(percent);
  },

  _htSoftParseCustomerLabel(rawValue) {
    const raw = String(rawValue || '').trim();
    if (!raw) {
      return { code: '', name: '' };
    }
    const colonIndex = raw.indexOf(':');
    if (colonIndex === -1) {
      return { code: raw, name: raw };
    }
    return {
      code: raw.slice(0, colonIndex).trim(),
      name: raw.slice(colonIndex + 1).trim(),
    };
  },

  _htSoftNormalizeCustomerCode(value) {
    return String(value || '').trim().replace(/\s+/g, '').toUpperCase();
  },

  _htSoftNormalizePaymentHint(value) {
    const raw = String(value || '').trim();
    if (!raw) return '';

    const normalized = this._htSoftNormalizeExcelHeader(raw);
    if (normalized.includes('qr') || normalized.includes('vtb')) {
      return 'QR VTB CT';
    }
    if (normalized.includes('tien mat')) {
      return 'Tiền mặt';
    }

    return raw;
  },

  _htSoftParseCustomerExcelRows(rows) {
    if (!Array.isArray(rows) || rows.length === 0) {
      throw new Error('File khách hàng không có dữ liệu.');
    }

    const headerRow = rows[0] || [];
    const codeIndex = this._htSoftFindHeaderIndex(headerRow, ['ma kh', 'ma khach hang', 'ma khach']);
    const phoneIndex = this._htSoftFindHeaderIndex(headerRow, ['khcs mobile', 'mobile', 'so dien thoai', 'sdt', 'dien thoai']);
    const paymentHintIndex = this._htSoftFindHeaderIndex(headerRow, [
      'hinh thuc tt',
      'hinh thuc thanh toan',
      'pttt',
      'hinh thuc',
    ]);

    if (codeIndex === -1 || phoneIndex === -1) {
      throw new Error('File khách hàng thiếu cột Mã KH hoặc KHCS_Mobile.');
    }

    const map = {};
    let totalRows = 0;
    rows.slice(1).forEach((row) => {
      const rawCode = String(row?.[codeIndex] || '').trim();
      const code = this._htSoftNormalizeCustomerCode(rawCode);
      if (!code) return;
      totalRows += 1;
      map[code] = {
        phone: this._htSoftNormalizePhone(row?.[phoneIndex] || ''),
        payment_hint: paymentHintIndex > -1
          ? this._htSoftNormalizePaymentHint(row?.[paymentHintIndex] || '')
          : '',
      };
    });

    return {
      headers: headerRow,
      map,
      totalRows,
    };
  },

  _htSoftParseSalesExcelRows(rows, customerPhoneMap = {}) {
    if (!Array.isArray(rows) || rows.length === 0) {
      throw new Error('File bán hàng không có dữ liệu.');
    }

    const headerRow = rows[0] || [];
    const indexes = {
      date: this._htSoftFindHeaderIndex(headerRow, ['ngay ct', 'ngay chung tu']),
      billNo: this._htSoftFindHeaderIndex(headerRow, ['so ct', 'so chung tu']),
      customer: this._htSoftFindHeaderIndex(headerRow, ['khach hang', 'khachhang']),
      sku: this._htSoftFindHeaderIndex(headerRow, ['ma hang', 'sku', 'ma sp', 'ma san pham']),
      name: this._htSoftFindHeaderIndex(headerRow, ['ten hang', 'ten san pham', 'dien giai']),
      quantity: this._htSoftFindHeaderIndex(headerRow, ['so luong', 'sl']),
      unit: this._htSoftFindHeaderIndex(headerRow, ['dvt', 'don vi tinh', 'don vi']),
      unitPrice: this._htSoftFindHeaderIndex(headerRow, ['don gia', 'gia ban']),
      total: this._htSoftFindHeaderIndex(headerRow, ['thanh tien', 'tong tien']),
    };

    const required = ['billNo', 'customer', 'sku', 'quantity', 'unitPrice', 'total'];
    const missing = required.filter((key) => indexes[key] === -1);
    if (missing.length > 0) {
      throw new Error('File bán hàng thiếu các cột bắt buộc: ' + missing.join(', '));
    }

    const bills = new Map();
    let totalRows = 0;

    rows.slice(1).forEach((row, rowIndex) => {
      const invoiceNo = String(row?.[indexes.billNo] || '').trim();
      const sku = String(row?.[indexes.sku] || '').trim();
      if (!invoiceNo || !sku) return;

      totalRows += 1;
      const customerMeta = this._htSoftParseCustomerLabel(row?.[indexes.customer] || '');
      const customerCode = this._htSoftNormalizeCustomerCode(customerMeta.code || '');
      const customerMetaFromMap = customerCode && customerCode !== 'KL'
        ? (customerPhoneMap?.[customerCode] || null)
        : null;
      const customerPhone = typeof customerMetaFromMap === 'string'
        ? this._htSoftNormalizePhone(customerMetaFromMap)
        : this._htSoftNormalizePhone(customerMetaFromMap?.phone || '');
      const customerPaymentHint = this._htSoftNormalizePaymentHint(
        typeof customerMetaFromMap === 'string' ? '' : (customerMetaFromMap?.payment_hint || ''),
      );
      const quantity = this._htSoftNormalizeMoney(row?.[indexes.quantity] || 0);
      const unitPrice = Math.round(this._htSoftNormalizeMoney(row?.[indexes.unitPrice] || 0));
      const totalAmount = Math.round(this._htSoftNormalizeMoney(row?.[indexes.total] || 0));
      const item = {
        sku,
        name: String(indexes.name > -1 ? row?.[indexes.name] || '' : '').trim(),
        quantity: quantity || 0,
        unit: String(indexes.unit > -1 ? row?.[indexes.unit] || '' : '').trim(),
        unit_price: unitPrice || 0,
        discount_percent: this._htSoftDeriveDiscountPercent(quantity, unitPrice, totalAmount),
        total_amount: totalAmount || 0,
        source_row_index: rowIndex + 2,
      };

      const existing = bills.get(invoiceNo) || {
        bill_key: invoiceNo,
        invoice_no: invoiceNo,
        invoice_datetime: String(indexes.date > -1 ? row?.[indexes.date] || '' : '').trim(),
        customer: {
          code: customerCode,
          name: customerMeta.name || customerMeta.code || '',
          phone: customerPhone,
          payment_hint: customerPaymentHint,
        },
        items: [],
        htsoft_total: 0,
        mapped_count: 0,
        selected_count: 0,
        ambiguous_count: 0,
        unmatched_count: 0,
        processed: false,
        map_ready: false,
      };

      existing.items.push(item);
      existing.htsoft_total += item.total_amount || 0;
      if (!existing.customer.phone && customerPhone) {
        existing.customer.phone = customerPhone;
      }
      if (!existing.customer.payment_hint && customerPaymentHint) {
        existing.customer.payment_hint = customerPaymentHint;
      }
      if (!existing.customer.name && customerMeta.name) {
        existing.customer.name = customerMeta.name;
      }
      if (!existing.invoice_datetime && indexes.date > -1) {
        existing.invoice_datetime = String(row?.[indexes.date] || '').trim();
      }
      bills.set(invoiceNo, existing);
    });

    return {
      headers: headerRow,
      totalRows,
      bills: Array.from(bills.values()),
    };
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
    this.htSoftImportSource = 'image';
    this.htSoftInvoiceDateTime = '';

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
      this.htSoftInvoiceDateTime = rawData.invoice_datetime || rawData.invoice_date || '';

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

        // Giá trên phiếu HTSoft là giá đã có thuế; thuế suất lấy theo mã hàng.
        const pricing = this._calcHtSoftPricing(aiItem, this._htSoftTaxPercent(mapped));

        return {
          ...aiItem,
          ...mapped,
          ...pricing,
          manual_choice: false,
          selected: !!mapped.found,
        };
      });

      // Fetch cấu hình quy đổi ĐVT cho các SKU đã map được
      const scanMode  = this.htSoftScanMode || 'htsoft';
      const foundSkus = [...new Set(
        this.htSoftMapResult
          .filter(r => r.found && r.mapped_sku)
          .map(r => r.mapped_sku)
      )];
      const converterConfigs = await this._htSoftFetchConverterConfigs(foundSkus);
      this.htSoftMapResult.forEach(item => {
        const skuCfgs = (item.found && item.mapped_sku)
          ? (converterConfigs[item.mapped_sku] || [])
          : [];
        this._htSoftApplyConverterConfig(item, skuCfgs, scanMode);
      });

      this.htSoftMappingDone = true;
      this.rebuildHtSoftWarnings();

    } catch (err) {
      this.htSoftImportError = 'Lỗi kết nối khi map SKU: ' + (err.message || err);
    } finally {
      this.htSoftIsProcessing = false;
    }
  },

  // ─── UNIT CONVERSION ────────────────────────────────────────────────

  /**
   * Gọi AJAX lấy cấu hình quy đổi đơn vị từ wp_global_htsoft_stock_convert.
   * @param  {string[]} mappedSkus  — mảng mapped_sku (mã nội bộ)
   * @returns {Promise<Object>}     — { [sku]: [{unit, ratio, unit_price}] }
   */
  async _htSoftFetchConverterConfigs(mappedSkus) {
    if (!Array.isArray(mappedSkus) || mappedSkus.length === 0) return {};
    const formData = new FormData();
    formData.append('action', 'tgs_pos_get_converter_configs');
    formData.append('nonce', window.posTailwindConfig?.tgsNonce || '');
    formData.append('skus', JSON.stringify(mappedSkus));
    try {
      const resp = await fetch(window.posTailwindConfig?.ajaxUrl, {
        method: 'POST',
        body: formData,
        credentials: 'same-origin',
      });
      const rawText  = await resp.text();
      const jsonStart = rawText.indexOf('{');
      if (jsonStart < 0) return {};
      const json = JSON.parse(rawText.slice(jsonStart));
      return json.success ? (json.data?.configs || {}) : {};
    } catch (e) {
      return {};
    }
  },

  /**
   * Áp dụng cấu hình quy đổi đơn vị lên 1 item trong htSoftMapResult.
   * Điền: img_unit, img_unit_ratio, img_base_unit, img_unit_configs,
   *        img_actual_qty, img_actual_price.
   *
   * @param {Object} item        — item (mutable) trong htSoftMapResult
   * @param {Array}  unitConfigs — [{unit, ratio, unit_price}] sorted ratio ASC
   * @param {string} scanMode    — 'htsoft' | 'invoice'
   */
  _htSoftApplyConverterConfig(item, unitConfigs, scanMode) {
    const configs = Array.isArray(unitConfigs) ? unitConfigs : [];
    item.img_unit_configs = configs;

    // Đơn vị nhỏ nhất = config có ratio = 1
    const baseConfig = configs.find(c => c.ratio === 1) || configs[0] || null;
    item.img_base_unit = baseConfig ? baseConfig.unit : (item.unit || '');

    const aiUnit  = (item.unit || '').trim();
    const aiPrice = parseFloat(item.display_unit_price_vat) || 0;
    let matchedCfg = null;

    if (configs.length > 0) {
      // HTSoft mode: ưu tiên khớp theo tên ĐVT từ AI
      if (scanMode === 'htsoft' && aiUnit) {
        matchedCfg = configs.find(c =>
          c.unit.trim().toLowerCase() === aiUnit.toLowerCase()
        );
      }
      // Nếu không tìm được theo tên → guess từ đơn giá (cả 2 mode)
      if (!matchedCfg && aiPrice > 0) {
        let minDiff = Infinity;
        for (const c of configs) {
          if (c.unit_price == null) continue;
          const diff = Math.abs(c.unit_price - aiPrice);
          if (diff < minDiff) { minDiff = diff; matchedCfg = c; }
        }
      }
      // Cuối cùng: lấy config đầu tiên nếu vẫn chưa có
      if (!matchedCfg) matchedCfg = configs[0];
    }

    if (matchedCfg) {
      item.img_unit       = matchedCfg.unit;
      item.img_unit_ratio = matchedCfg.ratio;
    } else {
      // Không có config nào → ratio = 1, không quy đổi
      item.img_unit       = aiUnit;
      item.img_unit_ratio = 1;
    }

    const rawQty   = parseFloat(item.display_qty)            || 1;
    const rawPrice = parseFloat(item.display_unit_price_vat) || 0;
    item.img_actual_qty   = Math.round(rawQty * item.img_unit_ratio);
    item.img_actual_price = item.img_unit_ratio > 0
      ? Math.round(rawPrice / item.img_unit_ratio)
      : rawPrice;
  },

  /**
   * Gọi khi người dùng thay đổi select ĐVT ảnh.
   * Tự cập nhật ratio → SL thực, Đ.giá cuối.
   * @param {number} idx     — index trong htSoftMapResult
   * @param {string} newUnit — unit mới
   */
  htSoftChangeImgUnit(idx, newUnit) {
    const item = this.htSoftMapResult[idx];
    if (!item) return;
    const matched  = (item.img_unit_configs || []).find(c => c.unit === newUnit);
    const newRatio = matched ? matched.ratio : 1;
    item.img_unit       = newUnit;
    item.img_unit_ratio = newRatio;
    const rawQty   = parseFloat(item.display_qty)            || 1;
    const rawPrice = parseFloat(item.display_unit_price_vat) || 0;
    item.img_actual_qty   = Math.round(rawQty * newRatio);
    item.img_actual_price = newRatio > 0 ? Math.round(rawPrice / newRatio) : rawPrice;
    this._htSoftSyncCurrentExcelMapCache();
  },

  /**
   * Gọi khi người dùng sửa SL ảnh. Cập nhật SL thực.
   * @param {number} idx    — index trong htSoftMapResult
   * @param {number|string} newQty
   */
  htSoftUpdateImgQty(idx, newQty) {
    const item = this.htSoftMapResult[idx];
    if (!item) return;
    const qty   = parseFloat(newQty) || 1;
    const ratio = item.img_unit_ratio ?? 1;
    item.display_qty    = qty;
    item.img_actual_qty = Math.round(qty * ratio);
    this._htSoftSyncCurrentExcelMapCache();
  },

  /**
   * Gọi khi người dùng sửa Đ.giá ảnh. Cập nhật Đ.giá cuối.
   * @param {number} idx        — index trong htSoftMapResult
   * @param {number|string} newPrice — giá mới (VAT, theo ĐVT ảnh)
   */
  htSoftUpdateImgPrice(idx, newPrice) {
    const item = this.htSoftMapResult[idx];
    if (!item) return;
    const price = parseFloat(newPrice) || 0;
    const ratio = item.img_unit_ratio ?? 1;
    item.display_unit_price_vat = price;
    item.img_actual_price = ratio > 0 ? Math.round(price / ratio) : price;
    this._htSoftSyncCurrentExcelMapCache();
  },

  htSoftUpdateRowDiscount(idx, newDiscount) {
    const item = this.htSoftMapResult[idx];
    if (!item) return;
    item.db_discount_percent = Math.max(0, parseFloat(newDiscount) || 0);
    this._htSoftSyncCurrentExcelMapCache();
  },

  htSoftToggleRowSelected(idx, checked) {
    const item = this.htSoftMapResult[idx];
    if (!item || !item.found) return;
    item.selected = !!checked;
    this._htSoftSyncCurrentExcelMapCache();
  },

  htSoftToggleSelectAllFound(checked) {
    (this.htSoftMapResult || []).filter((item) => item.found).forEach((item) => {
      item.selected = !!checked;
    });
    this._htSoftSyncCurrentExcelMapCache();
  },

  _htSoftSyncCurrentExcelMapCache() {
    if (this.htSoftImportSource !== 'excel' || !this.htSoftExcelSelectedBillKey) return;
    if (!Array.isArray(this.htSoftMapResult) || this.htSoftMapResult.length === 0) return;
    this.htSoftExcelBillMapCache = {
      ...(this.htSoftExcelBillMapCache || {}),
      [this.htSoftExcelSelectedBillKey]: this.htSoftMapResult.map((item) => ({ ...item })),
    };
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
      this._htSoftSyncCurrentExcelMapCache();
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
      this._htSoftSyncCurrentExcelMapCache();
    },

  // ─── PRICING ────────────────────────────────────────────────────────

  /**
   * Thuế suất của một mã hàng, lấy theo SẢN PHẨM đã map được.
   *
   * KHÔNG mặc định 8%: trong bảng sản phẩm global có hàng nghìn mã thuế 0%.
   * Chỉ khi chưa map ra sản phẩm nào (nên cũng chưa nhập được) mới tạm dùng
   * HTSOFT_FALLBACK_TAX để hiển thị.
   */
  _htSoftTaxPercent(mapped) {
    const raw = mapped?.db_tax_percent;
    if (raw === null || raw === undefined || raw === '') {
      return HTSOFT_FALLBACK_TAX;
    }
    const pct = parseFloat(raw);
    return Number.isFinite(pct) ? pct : HTSOFT_FALLBACK_TAX;
  },

  /**
   * Tính giá lưu DB từ giá HTSoft (giá trên phiếu đã bao gồm thuế).
   *
   * price_with_tax   = unit_price (HTSoft)
   * price_before_tax = unit_price / (1 + thuế%/100)
   * discount_amount  = price_before_tax * discount_percent / 100
   * price_after_discount = price_before_tax * (1 - discount_percent/100)
   * tax_amount       = price_after_discount * thuế%/100 * quantity
   *
   * @param {Object} aiItem
   * @param {number} taxPercent Thuế suất của chính mã hàng đó
   * @returns {Object} pricing fields
   */
  _calcHtSoftPricing(aiItem, taxPercent) {
    const qty              = parseFloat(aiItem.quantity)         || 1;
    const unitPriceVat     = parseFloat(aiItem.unit_price)       || 0;
    const discountPercent  = parseFloat(aiItem.discount_percent) || 0;
    const totalAmountVat   = parseFloat(aiItem.total_amount)     || 0;
    const taxPct           = Number.isFinite(parseFloat(taxPercent))
      ? parseFloat(taxPercent)
      : HTSOFT_FALLBACK_TAX;

    const priceBeforeTax       = unitPriceVat / (1 + taxPct / 100);
    const discountAmountPerUnit = priceBeforeTax * (discountPercent / 100);
    const priceAfterDiscount   = priceBeforeTax - discountAmountPerUnit;
    const taxAmount            = priceAfterDiscount * (taxPct / 100) * qty;

    return {
      // Dùng cho DB (ledger_item)
      db_price:                    Math.round(priceBeforeTax),
      db_price_after_discount:     Math.round(priceAfterDiscount),
      db_discount_percent:         discountPercent,
      db_discount_type:            'percent',
      db_discount_amount:          Math.round(discountAmountPerUnit * qty),
      db_tax_percent:              taxPct,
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

    this._fillHtSoftMappedItemsToTab(tab, this.htSoftMapResult, {
      appendMode,
      customerData: this.htSoftImportCustomer,
      invoiceNo: this.htSoftInvoiceNo,
      invoiceDateTime: this.htSoftInvoiceDateTime,
    });
    this.htSoftDiffWarning = '';
  },

  _fillHtSoftMappedItemsToTab(tab, mapResult, options = {}) {
    if (!tab || !Array.isArray(mapResult) || mapResult.length === 0) return;

    const appendMode = !!options.appendMode;
    const customerData = options.customerData || null;
    const invoiceNo = options.invoiceNo || '';
    const invoiceDateTime = options.invoiceDateTime || '';
    const importSource = options.importSource || this.htSoftImportSource || 'image';

    const newItems = [];

    for (const item of mapResult) {
      if (!item.found || !item.selected) continue;

      const isTracking = item.is_tracking ? true : false;
      // Dùng SL thực (sau quy đổi ĐVT) nếu đã tính, fallback về display_qty
      const qty = Math.max(1, item.img_actual_qty ?? item.display_qty ?? 1);
      // Dùng Đ.giá cuối (giá đơn vị nhỏ nhất sau quy đổi) nếu đã tính
      const actualPriceVat      = item.img_actual_price ?? item.display_unit_price_vat;
      const itemTaxPct          = this._htSoftTaxPercent(item);
      const actualPriceBeforeTax = Math.round(actualPriceVat / (1 + itemTaxPct / 100));
      // Đơn vị cuối cùng (đơn vị nhỏ nhất)
      const finalUnit = item.img_base_unit || item.unit || '';

      const cartKey = `htsoft_${item.product_id}_${Date.now()}_${Math.random().toString(36).slice(2, 6)}`;

      const saleUnitConfigs = Array.isArray(item.img_unit_configs) && item.img_unit_configs.length > 0
        ? this.normalizeSaleUnitConfigs(item.img_unit_configs, finalUnit || item.unit || 'đơn vị')
        : this.normalizeSaleUnitConfigs([], finalUnit || item.unit || 'đơn vị');
      const baseSaleUnit = String(
        saleUnitConfigs.find((cfg) => Number(cfg?.ratio || 1) === 1)?.unit ||
        finalUnit ||
        item.unit ||
        'đơn vị',
      );
      const selectedSaleUnit = String(item.img_unit || finalUnit || baseSaleUnit || 'đơn vị');
      const selectedSaleUnitRatio = Number(item.img_unit_ratio || 1) || 1;

      const cartItem = {
        cartKey:         cartKey,
        productId:       item.product_id,
        tgsProductId:    item.product_id,
        image:           item.thumbnail || '',
        name:            item.product_name,
        sku:             item.mapped_sku,
        unit:            finalUnit,
        baseSaleUnit:    baseSaleUnit,
        selectedSaleUnit: selectedSaleUnit,
        selectedSaleUnitRatio: selectedSaleUnitRatio,
        saleUnitConfigs: saleUnitConfigs,
        // Giá hiển thị = giá sau thuế (đơn vị nhỏ nhất)
        price:           actualPriceVat,
        // Giá trên phiếu — dùng cho Đ.giá input
        htsoft_invoice_price: actualPriceVat,
        // Giá sau thuế từ DB website — để so sánh (đơn vị nhỏ nhất)
        db_price_after_tax:   item.db_price_after_tax != null ? item.db_price_after_tax : null,
        // Cờ cảnh báo: Đ.giá cuối (đã quy đổi) ≠ giá DB (cùng đơn vị nhỏ nhất)
        htsoft_price_differs: item.db_price_after_tax != null && actualPriceVat !== item.db_price_after_tax,
        // Giá lưu DB (trước thuế, đơn vị nhỏ nhất)
        priceBeforeTax:  actualPriceBeforeTax,
        tax:             itemTaxPct,
        regularPrice:    item.db_price_after_tax != null ? item.db_price_after_tax : actualPriceVat,
        salePrice:       null,
        qty:             qty,
        barcodeMain:     '',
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
        htsoft_tax_percent:   itemTaxPct,
        gift_type:            item.is_gift_type || 0,
        _needs_lot_selection: isTracking,
      };

      newItems.push(cartItem);
    }

    // Atomic assignment — avoids intermediate empty state that corrupts Alpine x-for scope
    if (appendMode) {
      tab.cart.push(...newItems);
    } else {
      tab.cart = newItems;
    }

    tab.htSoftInvoiceNo = invoiceNo || tab.htSoftInvoiceNo || '';
    tab.htSoftInvoiceDateTime = invoiceDateTime || tab.htSoftInvoiceDateTime || '';
    tab.htSoftImportSource = importSource;
    tab.htSoftMapResult = mapResult.map((item) => ({ ...item }));
    tab.htSoftPaymentHint = this._htSoftNormalizePaymentHint(customerData?.payment_hint || tab.htSoftPaymentHint || '');

    // Trigger recalculate
    if (typeof this.updateChange === 'function') this.updateChange();
    if (typeof this.queueCartStateSave === 'function') this.queueCartStateSave();
    // checkPromotions is intentionally skipped here — its async callback
    // triggers an Alpine.js v2 re-render that corrupts the x-for scope.
    // Promotions will be checked on next user cart interaction instead.

    // Fill khách hàng nếu có
    if (customerData?.phone) {
      this.fillHtSoftCustomer(customerData);
    }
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

    const syncCustomerInputs = () => {
      const ref = this.$refs?.customerSearchInput;
      const refInputs = Array.isArray(ref) ? ref : (ref ? [ref] : []);
      const queriedInputs = Array.from(document.querySelectorAll('.customer-search-container input[x-ref="customerSearchInput"]'));
      const inputs = [...new Set([...refInputs, ...queriedInputs].filter(Boolean))];

      inputs.forEach((input) => {
        input.value = phone;
        input.dispatchEvent(new Event('input', { bubbles: true }));
      });
    };

    this.$nextTick(() => {
      syncCustomerInputs();
      this.showCustomerDropdown = phone.length >= 2 || (this.customerResults || []).length > 0;

      // Delay nhẹ để tránh bị ghi đè bởi các cập nhật state ngay sau switchTab/fill.
      setTimeout(() => {
        this.customerSearch = phone;
        syncCustomerInputs();
        if (typeof this.searchCustomer === 'function') {
          this.searchCustomer();
        }
      }, 0);
    });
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
   * Thuế suất của một dòng đã nằm trong giỏ. Dòng giỏ mang sẵn thuế suất của
   * chính mã hàng đó (đặt lúc fill), không dùng con số cố định.
   */
  _htSoftCartTaxPercent(item) {
    const pct = parseFloat(item?.tax ?? item?.htsoft_tax_percent);
    return Number.isFinite(pct) ? pct : HTSOFT_FALLBACK_TAX;
  },

  /**
   * Cập nhật đơn giá (đã gồm thuế) cho 1 cart item.
   * Tự động recalc db_price, db_price_after_discount.
   */
  updateHtSoftItemPrice(cartKey, newPriceWithTax) {
    if (!cartKey || newPriceWithTax < 0) return;
    const tab = this.getCurrentTab();
    if (!tab) return;
    const item = tab.cart.find((i) => i.cartKey === cartKey);
    if (!item) return;

    const discPct            = item.htsoft_discount || 0;
    const priceBeforeTax     = newPriceWithTax / (1 + this._htSoftCartTaxPercent(item) / 100);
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

    const priceBeforeTax     = (item.price || 0) / (1 + this._htSoftCartTaxPercent(item) / 100);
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
    this.htSoftImportSource   = 'image';
    this.htSoftRawFile        = null;
    this.htSoftRawFiles       = [];
    this.htSoftImagePreview   = null;
    this.htSoftImagePreviews  = [];
    this.htSoftShowCaptureConfirm = false;
    this.htSoftMappingDone    = false;
    this.htSoftInvoiceImages   = [];
    this.htSoftInvoiceNo       = '';
    this.htSoftInvoiceDateTime = '';
    this.htSoftImageUploading  = 0;
    this.htSoftExcelSalesFile = null;
    this.htSoftExcelCustomerFile = null;
    this.htSoftExcelSalesFileName = '';
    this.htSoftExcelCustomerFileName = '';
    this.htSoftExcelHeaders = { sales: [], customer: [] };
    this.htSoftExcelBatchResult = [];
    this.htSoftExcelBatchSummary = null;
    this.htSoftExcelSelectedBillKey = '';
    this.htSoftExcelProcessedBillKeys = [];
    this.htSoftExcelBillMapCache = {};
    this.htSoftExcelBillTabMap = {};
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
    tab.htSoftInvoiceDateTime = this.htSoftInvoiceDateTime || '';
    tab.htSoftImportSource = this.htSoftImportSource || tab.htSoftImportSource || 'image';
    tab.htSoftMapResult = [...(this.htSoftMapResult || [])];
  },

  /**
   * Phục hồi ảnh bill từ tab object (gọi sau khi switch vào tab mới).
   * @param {object} tab
   */
  restoreHtSoftImagesFromTab(tab) {
    if (!tab) return;
    this.htSoftInvoiceImages = [...(tab.htSoftImages || [])];
    this.htSoftInvoiceNo     = tab.htSoftInvoiceNo || '';
    this.htSoftInvoiceDateTime = tab.htSoftInvoiceDateTime || '';
    this.htSoftImportSource = tab.htSoftImportSource || this.htSoftImportSource || 'image';
    // Only restore map if tab has one; clearing htSoftMapResult tears down x-for scope
    // which can corrupt sibling x-for scopes (cart template) during Alpine's update cycle
    if (Array.isArray(tab.htSoftMapResult) && tab.htSoftMapResult.length) {
      this.htSoftMapResult = tab.htSoftMapResult.map((item) => ({ ...item }));
    }
    this.htSoftImageUploading = 0;
  },
};
