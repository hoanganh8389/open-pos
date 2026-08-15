// [TGS-VIETTEL-INVOICE::POS-INTEGRATION] Standalone Viettel Tax Page Alpine component
function initViettelTaxPage() {
  return {
    // ── State ──────────────────────────────────────────────────────────────
    statusPanel: {
      isLoading: false,
      ageFilter: 'all',
      documentFilter: 'all',
      filter: 'all',
      datePreset: 'today',
      dateFrom: '',
      dateTo: '',
      items: [],
      ageCounts: { all: 0, under24: 0, over24: 0 },
      statusCounts: { all: 0, success: 0, failed: 0, pending: 0, unsent: 0 },
      message: '',
      debugInfo: '',
      emailSendingSaleLedgerId: 0,
      returnLoadingQueueId: 0,
      actionResult: null,
    },

    pdfPreview: {
      show: false,
      isLoading: false,
      saleLedgerId: 0,
      invoiceNo: '',
      fileName: '',
      pdfDataUrl: '',
      message: '',
      apiHttpCode: 0,
    },

    cqt: {
      showModal: false,
      isViewOnly: true,
      isSending: false,
      isLoadingLogs: false,
      saleLedgerId: 0,
      hasUnder24: false,
      under24Skus: [],
      forceUnder24: false,
      statusMessage: '',
      latestInvoice: null,
      logs: [],
      showDevLogs: false,
    },

    toast: { show: false, type: 'success', message: '' },

    // State cho review modal trước khi gửi lại (retry)
    itemReview: {
      showModal: false,
      isLoading: false,
      isSaving: false,
      saleLedgerId: 0,
      saleCode: '',
      hasUnder24Main: false,
      under24MainSkus: [],
      giftItems: [],
      mainItems: [],
      allItems: [],
      activeTab: 'gift',
      statZSkuCount: 0,
      statDangerFlaggedCount: 0,
      statZMainCount: 0,
      message: '',
      confirmStep: false,
      sale_code: '',
      sale_date: '',
      customer: {},
      _preview: null,
      // Customer override form
      customerForm: {
        tax_code: '',
        customer_name: '',
        company_name: '',
        address: '',
        phone: '',
        email: '',
      },
      showCustomerForm: true,
    },

    // ── Bootstrap ──────────────────────────────────────────────────────────
    init() {
      const t = this._fmtDate(new Date());
      this.statusPanel.dateFrom = t;
      this.statusPanel.dateTo = t;
      this.$nextTick(() => setTimeout(() => this.fetchList(), 300));
    },

    // ── Date preset helpers ──────────────────────────────────────────
    _fmtDate(d) {
      const pad = n => String(n).padStart(2, '0');
      return `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}`;
    },

    setDatePreset(preset) {
      this.statusPanel.datePreset = preset;
      const now = new Date();
      const fmt = d => this._fmtDate(d);
      if (preset === 'today') {
        const t = fmt(now);
        this.statusPanel.dateFrom = t;
        this.statusPanel.dateTo = t;
      } else if (preset === 'yesterday') {
        const y = new Date(now); y.setDate(y.getDate() - 1);
        const t = fmt(y);
        this.statusPanel.dateFrom = t;
        this.statusPanel.dateTo = t;
      } else if (preset === 'this_week') {
        const day = now.getDay();
        const mon = new Date(now); mon.setDate(now.getDate() - (day === 0 ? 6 : day - 1));
        this.statusPanel.dateFrom = fmt(mon);
        this.statusPanel.dateTo = fmt(now);
      } else if (preset === 'this_month') {
        const first = new Date(now.getFullYear(), now.getMonth(), 1);
        this.statusPanel.dateFrom = fmt(first);
        this.statusPanel.dateTo = fmt(now);
      } else {
        // 'all'
        this.statusPanel.dateFrom = '';
        this.statusPanel.dateTo = '';
      }
      this.fetchList();
    },

    onDateRangeChange() {
      // Khi người dùng sửa tay date input, reset preset sang 'custom'
      this.statusPanel.datePreset = 'custom';
      this.fetchList();
    },

    // ── Helpers ────────────────────────────────────────────────────────────
    get ajaxUrl() {
      return (
        window.posCommonConfig?.ajaxUrl ||
        window.tgs_pos_params?.ajax_url ||
        '/wp-admin/admin-ajax.php'
      );
    },
    get nonce() {
      return (
        window.posCommonConfig?.nonce ||
        window.tgs_pos_params?.nonce ||
        ''
      );
    },
    get blogId() {
      return Number(
        window.posTailwindConfig?.blogId ||
        window.posCommonConfig?.blogId ||
        0
      );
    },

    showToast(type, message) {
      this.toast = { show: true, type, message };
      setTimeout(() => { this.toast = { show: false, type: 'success', message: '' }; }, 3500);
    },

    formatMoney(value) {
      const amount = Number(value || 0);
      return amount.toLocaleString('vi-VN', { maximumFractionDigits: 0 }) + 'đ';
    },

    getStateLabel(state) {
      const n = String(state || '').toLowerCase();
      if (n === 'done') return 'Thành công';
      if (n === 'issued') return 'Đã phát hành';
      if (n === 'pending') return 'Đang xử lý';
      if (n === 'processing') return 'Đang xử lý';
      if (n === 'blocked') return 'Chờ kế toán';
      if (n === 'unsent') return 'Chưa gửi';
      if (['issue_error', 'cqt_error', 'validate_error', 'error'].includes(n)) return 'Lỗi';
      return n || 'Chưa rõ';
    },

    getStateClass(state) {
      const n = String(state || '').toLowerCase();
      if (n === 'done') return 'border-emerald-300 text-emerald-700 bg-emerald-50';
      if (n === 'unsent') return 'border-slate-300 text-slate-700 bg-slate-50';
      if (n === 'issued' || n === 'pending' || n === 'processing' || n === 'blocked') return 'border-amber-300 text-amber-700 bg-amber-50';
      if (['issue_error', 'cqt_error', 'validate_error', 'error'].includes(n)) return 'border-red-300 text-red-700 bg-red-50';
      return 'border-gray-300 text-gray-700 bg-gray-50';
    },

    // ── List ───────────────────────────────────────────────────────────────
    async fetchList() {
      this.statusPanel.isLoading = true;
      this.statusPanel.message = '';
      this.statusPanel.debugInfo = '';

      try {
        const fd = new FormData();
        fd.append('action', 'tgs_viettel_pos_list_statuses');
        fd.append('age_filter', this.statusPanel.ageFilter);
        fd.append('document_type', this.statusPanel.documentFilter);
        fd.append('status', this.statusPanel.filter);
        fd.append('date_from', this.statusPanel.dateFrom || '');
        fd.append('date_to', this.statusPanel.dateTo || '');
        fd.append('limit', '500');
        fd.append('nonce', this.nonce);
        fd.append('blog_id', String(this.blogId || ''));

        const res = await fetch(this.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
        const rawText = await res.text();
        let result = null;

        try {
          result = rawText ? JSON.parse(rawText) : null;
        } catch (parseErr) {
          const serverMessage = String(rawText || '')
            .replace(/<[^>]*>/g, ' ')
            .replace(/\s+/g, ' ')
            .trim();
          throw new Error(serverMessage || ('Khong tai duoc danh sach. HTTP ' + (res.status || 0)));
        }

        if (!result?.success) throw new Error(result?.data?.message || 'Không tải được danh sách.');

        this.statusPanel.items = Array.isArray(result.data.items) ? result.data.items : [];
        this.statusPanel.ageCounts = result.data.age_counts || { all: 0, under24: 0, over24: 0 };
        this.statusPanel.statusCounts = result.data.status_counts || { all: 0, success: 0, failed: 0, pending: 0, unsent: 0 };
        this.statusPanel.debugInfo = '';
      } catch (err) {
        this.statusPanel.message = err.message || 'Không tải được danh sách.';
        try {
          const debugFd = new FormData();
          debugFd.append('action', 'tgs_viettel_pos_debug_statuses_context');
          debugFd.append('age_filter', this.statusPanel.ageFilter);
          debugFd.append('status', this.statusPanel.filter);
          debugFd.append('date_from', this.statusPanel.dateFrom || '');
          debugFd.append('date_to', this.statusPanel.dateTo || '');
          debugFd.append('nonce', this.nonce);
          debugFd.append('blog_id', String(this.blogId || ''));
          const debugRes = await fetch(this.ajaxUrl, { method: 'POST', body: debugFd, credentials: 'same-origin' });
          const debugRawText = await debugRes.text();
          let debugPayload = null;

          try {
            debugPayload = debugRawText ? JSON.parse(debugRawText) : null;
          } catch (debugParseErr) {
            debugPayload = {
              parse_error: debugParseErr?.message || 'Cannot parse debug response',
              raw: debugRawText || '',
            };
          }

          this.statusPanel.debugInfo = JSON.stringify({
            fetch_error: err.message || '',
            ajax_url: this.ajaxUrl || '',
            blog_id: this.blogId || 0,
            nonce_present: !!this.nonce,
            debug_raw_text: debugRawText || '',
            debug_response: debugPayload,
          }, null, 2);
        } catch (debugErr) {
          this.statusPanel.debugInfo = JSON.stringify({
            fetch_error: err.message || '',
            debug_fetch_error: debugErr?.message || 'Khong lay duoc debug context',
          }, null, 2);
        }
      } finally {
        this.statusPanel.isLoading = false;
      }
    },
    async setAgeFilter(ageFilter) {
      this.statusPanel.ageFilter = ageFilter;
      await this.fetchList();
    },

    async setStatusFilter(filter) {
      this.statusPanel.filter = filter;
      await this.fetchList();
    },

    async setDocumentFilter(documentFilter) {
      this.statusPanel.documentFilter = documentFilter;
      await this.fetchList();
    },

    async openReturnAdjustment(item) {
      const queueId = Number(item?.queue_id || 0);
      if (!queueId || this.statusPanel.returnLoadingQueueId) return;

      this.statusPanel.returnLoadingQueueId = queueId;
      try {
        const fd = new FormData();
        fd.append('action', 'tgs_viettel_preview_return_adjustment');
        fd.append('queue_id', String(queueId));
        fd.append('nonce', this.nonce);
        fd.append('blog_id', String(this.blogId || ''));

        const response = await fetch(this.ajaxUrl, {
          method: 'POST',
          body: fd,
          credentials: 'same-origin',
        });
        const rawText = await response.text();
        let result = null;
        try {
          result = rawText ? JSON.parse(rawText) : null;
        } catch (error) {
          throw new Error('Phản hồi preview không hợp lệ từ server.');
        }
        if (!result?.success) {
          throw new Error(result?.data?.message || 'Không dựng được preview hóa đơn điều chỉnh.');
        }
        if (!window.TGSReturnTaxPreview?.open) {
          throw new Error('Chưa tải được giao diện preview hóa đơn điều chỉnh.');
        }

        this.statusPanel.returnLoadingQueueId = 0;
        await window.TGSReturnTaxPreview.open(result.data || {});
        await this.fetchList();
      } catch (error) {
        this.statusPanel.returnLoadingQueueId = 0;
        this.showToast('error', error?.message || 'Không xem được hóa đơn điều chỉnh.');
      }
    },

    // ── Retry (entry point: mở review modal trước) ────────────────────────
    async retryInvoice(item) {
      const saleLedgerId = item?.sale_ledger_id;
      if (!saleLedgerId) return;

      this.itemReview = {
        showModal: true,
        isLoading: true,
        isSaving: false,
        saleLedgerId,
        saleCode: item.local_ledger_code || ('Sale #' + saleLedgerId),
        hasUnder24Main: false,
        under24MainSkus: [],
        giftItems: [],
        mainItems: [],
        allItems: [],
        activeTab: 'gift',
        statZSkuCount: 0,
        statDangerFlaggedCount: 0,
        statZMainCount: 0,
        message: '',
        confirmStep: false,
        sale_code: '',
        sale_date: '',
        customer: {},
        _preview: null,
        customerForm: {
          tax_code: '',
          customer_name: '',
          company_name: '',
          address: '',
          phone: '',
          email: '',
        },
        showCustomerForm: true,
      };

      try {
        const fd = new FormData();
        fd.append('action', 'tgs_viettel_pos_get_items_for_review');
        fd.append('sale_ledger_id', saleLedgerId);
        fd.append('nonce', this.nonce);
        fd.append('blog_id', String(this.blogId || ''));

        const res = await fetch(this.ajaxUrl, { method: 'POST', body: fd });
        const result = await res.json();
        if (!result?.success) throw new Error(result?.data?.message || 'Không tải được danh sách sản phẩm.');

        const data = result.data || {};
        const mapItem = it => ({
          ...it,
          excluded: !!it.is_sku_ends_z || !!it.is_under24_promo_danger,
        });
        const _gi = Array.isArray(data.gift_items) ? data.gift_items.map(mapItem) : [];
        const _mi = Array.isArray(data.main_items) ? data.main_items.map(mapItem) : [];
        const _u24 = Array.isArray(data.under24_main_skus) ? data.under24_main_skus : [];
        const cust = data.customer || {};
        this.itemReview = {
          ...this.itemReview,
          isLoading: false,
          hasUnder24Main: !!data.has_under24_main,
          under24MainSkus: _u24,
          giftItems: _gi,
          mainItems: _mi,
          allItems: Array.isArray(data.all_items) ? data.all_items : [],
          activeTab: (_gi.length > 0) ? 'gift' : 'main',
          statZSkuCount: Number(data.stat_z_sku_count || 0),
          statDangerFlaggedCount: Number(data.stat_danger_flagged_count || 0),
          statZMainCount: Number(data.stat_z_main_count || 0),
          sale_code: String(data.sale_code || ''),
          sale_date: String(data.sale_date || ''),
          customer: cust,
          _preview: window.tgsCalcInvoicePreview ? window.tgsCalcInvoicePreview(_gi, _mi, _u24) : null,
          customerForm: {
            tax_code: cust.tax_code || '',
            customer_name: cust.name || '',
            company_name: cust.company_name || '',
            address: cust.address || '',
            phone: cust.phone || '',
            email: cust.email || '',
          },
          showCustomerForm: true,
        };
      } catch (err) {
        this.itemReview = { ...this.itemReview, isLoading: false, message: err.message || 'Không thể tải dữ liệu sản phẩm.' };
      }
    },

    closeItemReview() {
      this.itemReview = { ...this.itemReview, showModal: false, isLoading: false, isSaving: false, confirmStep: false, message: '' };
    },

    async proceedItemReview() {
      const review = this.itemReview;
      if (!review?.saleLedgerId) return;

      const allReviewItems = [...(review.giftItems || []), ...(review.mainItems || [])];
      const hasExcluded = allReviewItems.some(it => it.excluded);
      if (hasExcluded && !review.confirmStep) {
        this.itemReview = { ...this.itemReview, confirmStep: true, message: '' };
        return;
      }

      // Lưu flags rồi gửi lại
      await this._saveItemReviewFlagsAndRetry();
    },

    async _saveItemReviewFlagsAndRetry() {
      const review = this.itemReview;
      const saleLedgerId = review?.saleLedgerId;
      if (!saleLedgerId) return;

      this.itemReview = { ...this.itemReview, isSaving: true, message: '' };

      try {
        // Luôn lưu flags cho TẤT CẢ items (hàng chính + hàng KM)
        const allReviewItems = [...(review.giftItems || []), ...(review.mainItems || [])];
        if (allReviewItems.length > 0) {
          const flags = allReviewItems.map(it => ({ item_id: it.item_id, danger_flag: it.excluded ? 1 : 0 }));

          const fd = new FormData();
          fd.append('action', 'tgs_viettel_pos_update_danger_flags');
          fd.append('sale_ledger_id', saleLedgerId);
          fd.append('item_flags', JSON.stringify(flags));
          fd.append('nonce', this.nonce);
          fd.append('blog_id', String(this.blogId || ''));

          const res = await fetch(this.ajaxUrl, { method: 'POST', body: fd });
          const result = await res.json();
          if (!result?.success) throw new Error(result?.data?.message || 'Không thể lưu cấu hình item.');
        }

        // Thu thập danh sách item bị loại để truyền thẳng xuống API (belt-and-suspenders)
        const allForExclude = [...(review.giftItems || []), ...(review.mainItems || [])];
        const excludedItemIds = allForExclude.filter(it => it.excluded).map(it => it.item_id);

        // Đóng review modal → thực hiện retry
        this.itemReview = { ...this.itemReview, showModal: false, isSaving: false, confirmStep: false };
        await this._doRetryInvoice(saleLedgerId, review.saleCode, excludedItemIds);
      } catch (err) {
        this.itemReview = { ...this.itemReview, isSaving: false, confirmStep: false, message: err.message || 'Lỗi khi lưu dữ liệu.' };
      }
    },

    async _doRetryInvoice(saleLedgerId, saleCode, excludedItemIds = []) {
      this.statusPanel.isLoading = true;

      try {
        const fd = new FormData();
        fd.append('action', 'tgs_viettel_pos_retry_invoice');
        fd.append('sale_ledger_id', saleLedgerId);
        fd.append('excluded_item_ids', JSON.stringify(excludedItemIds || []));
        fd.append('nonce', this.nonce);
        fd.append('blog_id', String(this.blogId || ''));

        // Truyền thông tin khách hàng nếu có thay đổi
        const cf = this.itemReview?.customerForm || {};
        const customerOverride = {};
        if (cf.tax_code) customerOverride.customer_tax_code = cf.tax_code;
        if (cf.customer_name) customerOverride.customer_name = cf.customer_name;
        if (cf.company_name) customerOverride.customer_company_name = cf.company_name;
        if (cf.address) customerOverride.customer_address = cf.address;
        if (cf.phone) customerOverride.customer_phone = cf.phone;
        if (cf.email) customerOverride.customer_email = cf.email;
        if (Object.keys(customerOverride).length > 0) {
          fd.append('customer_override', JSON.stringify(customerOverride));
        }

        const resp = await fetch(this.ajaxUrl, { method: 'POST', body: fd });
        const rawText = await resp.text();
        let result;
        try { result = JSON.parse(rawText); } catch (e) {
          throw new Error('Phản hồi không hợp lệ từ server: ' + rawText.slice(0, 120));
        }
        if (!result?.success) throw new Error(result?.data?.message || 'Gửi lại thất bại.');

        const mode = result?.data?.mode || '';
        this.showToast('success', mode === 'send_cqt_only'
          ? 'Đã gửi lại CQT thành công (không tạo lại hóa đơn).'
          : result.data.message || 'Đã gửi lại thành công.');
        await this.fetchList();
      } catch (err) {
        this.statusPanel.isLoading = false;
        this.statusPanel.message = err.message || 'Không thể gửi lại hóa đơn.';
        this.showToast('error', err.message || 'Không thể gửi lại hóa đơn.');
      }
    },

    // ── Log detail modal ───────────────────────────────────────────────────
    async viewDetail(item) {
      const saleLedgerId = item?.sale_ledger_id;
      if (!saleLedgerId) return;

      this.cqt = {
        showModal: true,
        isViewOnly: true,
        saleLedgerId,
        isSending: false,
        isLoadingLogs: true,
        hasUnder24: false,
        under24Skus: [],
        forceUnder24: false,
        statusMessage: '',
        latestInvoice: null,
        logs: [],
        showDevLogs: true,
      };
      await this.fetchCqtLogs();
    },

    closeCqtModal() {
      this.cqt = { ...this.cqt, showModal: false, isSending: false, statusMessage: '', showDevLogs: false };
    },

    async fetchCqtLogs() {
      const saleLedgerId = Number(this.cqt.saleLedgerId || 0);
      if (!saleLedgerId) return;

      this.cqt.isLoadingLogs = true;

      try {
        const fd = new FormData();
        fd.append('action', 'tgs_viettel_get_sale_debug_log');
        fd.append('sale_ledger_id', String(saleLedgerId));
        fd.append('limit', '20');
        fd.append('nonce', this.nonce);
        fd.append('blog_id', String(this.blogId || ''));

        const res = await fetch(this.ajaxUrl, { method: 'POST', body: fd });
        const result = await res.json();
        if (!result?.success) throw new Error(result?.data?.message || 'Không thể tải log.');

        const payload = result?.data || {};
        this.cqt.latestInvoice = payload?.latest_invoice || null;
        this.cqt.logs = Array.isArray(payload?.logs) ? payload.logs : [];
      } catch (err) {
        this.cqt.statusMessage = err.message || 'Không thể tải log gửi thuế.';
      } finally {
        this.cqt.isLoadingLogs = false;
      }
    },

    // ── Email ──────────────────────────────────────────────────────────────
    async sendEmail(item) {
      const saleLedgerId = Number(item?.sale_ledger_id || 0);
      if (!saleLedgerId) return;

      const defaultEmail = 'thuy.nguyenvan2000hn@gmail.com';
      const targetEmail = prompt('Bạn muốn gửi hóa đơn vào email nào?', defaultEmail);
      if (targetEmail === null) return;
      const email = String(targetEmail || '').trim();
      if (!email) { this.showToast('error', 'Email không được để trống.'); return; }
      if (!confirm('Gửi email PDF hóa đơn "' + (item.local_ledger_code || 'Sale #' + saleLedgerId) + '" tới ' + email + '?')) return;

      this.statusPanel.emailSendingSaleLedgerId = saleLedgerId;
      this.statusPanel.actionResult = {
        saleLedgerId, type: 'success', title: 'Đang gửi email hóa đơn', message: 'Đang gửi tới ' + email + '...',
      };

      try {
        const fd = new FormData();
        fd.append('action', 'tgs_viettel_pos_send_invoice_email');
        fd.append('sale_ledger_id', String(saleLedgerId));
        fd.append('to_email', email);
        fd.append('nonce', this.nonce);
        fd.append('blog_id', String(this.blogId || ''));

        const resp = await fetch(this.ajaxUrl, { method: 'POST', body: fd });
        const rawText = await resp.text();
        let result;
        try { result = JSON.parse(rawText); } catch (e) {
          throw new Error('Phản hồi không hợp lệ từ server: ' + rawText.slice(0, 120));
        }
        if (!result?.success) throw new Error(result?.data?.message || 'Gửi email hóa đơn thất bại.');

        const d = result?.data || {};
        const lines = [
          d.message || 'Đã gửi email hóa đơn thành công.',
          d.to_email ? 'Email nhận: ' + d.to_email : '',
          d.invoice_no ? 'InvoiceNo: ' + d.invoice_no : '',
          d.file_name ? 'File: ' + d.file_name : '',
        ].filter(Boolean);

        this.statusPanel.emailSendingSaleLedgerId = 0;
        this.statusPanel.actionResult = { saleLedgerId, type: 'success', title: 'Gửi email hóa đơn thành công', message: lines.join('\n') };
        this.showToast('success', d.message || 'Đã gửi email hóa đơn thành công.');
        await this.fetchList();
      } catch (err) {
        this.statusPanel.emailSendingSaleLedgerId = 0;
        this.statusPanel.actionResult = { saleLedgerId, type: 'error', title: 'Gửi email hóa đơn thất bại', message: err.message || 'Không thể gửi email.' };
        this.showToast('error', err.message || 'Không thể gửi email hóa đơn.');
      }
    },

    // ── PDF Preview ────────────────────────────────────────────────────────
    async previewPdf(item) {
      const saleLedgerId = Number(item?.sale_ledger_id || 0);
      if (!saleLedgerId) return;

      this.pdfPreview = { show: true, isLoading: true, saleLedgerId, invoiceNo: item?.invoice_no || '', fileName: '', pdfDataUrl: '', message: 'Đang lấy file PDF từ Viettel...', apiHttpCode: 0 };

      try {
        const fd = new FormData();
        fd.append('action', 'tgs_viettel_pos_preview_invoice_pdf');
        fd.append('sale_ledger_id', String(saleLedgerId));
        fd.append('nonce', this.nonce);
        fd.append('blog_id', String(this.blogId || ''));

        const resp = await fetch(this.ajaxUrl, { method: 'POST', body: fd });
        const rawText = await resp.text();
        let result;
        try { result = JSON.parse(rawText); } catch (e) {
          throw new Error('Phản hồi không hợp lệ từ server: ' + rawText.slice(0, 120));
        }
        if (!result?.success) throw new Error(result?.data?.message || 'Không lấy được PDF.');

        const d = result?.data || {};
        const base64 = String(d?.file_bytes_base64 || '');
        if (!base64) throw new Error('Server không trả về dữ liệu PDF.');

        this.pdfPreview = {
          show: true, isLoading: false, saleLedgerId,
          invoiceNo: d.invoice_no || item?.invoice_no || '',
          fileName: d.file_name || 'invoice.pdf',
          pdfDataUrl: 'data:application/pdf;base64,' + base64,
          message: (d.message || 'Đã lấy file PDF thành công.') + (d.api_http_code ? '\nHTTP API: ' + d.api_http_code : ''),
          apiHttpCode: Number(d.api_http_code || 0),
        };
      } catch (err) {
        this.pdfPreview = { ...this.pdfPreview, show: true, isLoading: false, pdfDataUrl: '', message: err.message || 'Không thể lấy PDF hóa đơn.' };
        this.showToast('error', err.message || 'Không thể lấy PDF hóa đơn.');
      }
    },

    closePdfPreview() {
      this.pdfPreview = { show: false, isLoading: false, saleLedgerId: 0, invoiceNo: '', fileName: '', pdfDataUrl: '', message: '', apiHttpCode: 0 };
    },
  };
}
