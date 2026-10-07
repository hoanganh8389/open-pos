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

    // Modal "Gửi email (nhiều địa chỉ)" — gửi hóa đơn qua portal Viettel tới nhiều địa chỉ.
    emailModal: {
      open: false,
      saleLedgerId: 0,
      code: '',
      emails: [''],
      sending: false,
      error: '',
    },

    filterDraft: {
      ageFilter: 'all',
      documentFilter: 'all',
      filter: 'all',
      datePreset: 'today',
      dateFrom: '',
      dateTo: '',
    },

    // Xem lại bill hàng ngay trên màn gửi thuế
    billModal: {
      show: false,
      isLoading: false,
      loadingSaleLedgerId: 0,
      saleLedgerId: 0,
      saleCode: '',
      html: '',
      error: '',
      promoNote: '',
    },

    pdfPreview: {
      show: false,
      isLoading: false,
      saleLedgerId: 0,
      saleCode: '',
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
      saleCode: '',
      hasUnder24: false,
      under24Skus: [],
      forceUnder24: false,
      statusMessage: '',
      latestInvoice: null,
      logs: [],
      showDevLogs: false,
    },

    toast: { show: false, type: 'success', message: '' },

    ledgerDetail: {
      show: false,
      isLoading: false,
      title: 'Chi tiết chứng từ',
      html: '',
      error: '',
      item: null,
    },

    // State cho review modal trước khi gửi lại (retry)
    /*
     * Modal hỏi lại trước khi chuyển một dòng qua bill khác. Để NGOÀI
     * itemReview vì cục đó bị thay nguyên mỗi lần mở đơn khác, mà giao diện
     * đọc moveConfirm.show ngay từ lúc dựng trang.
     */
    moveConfirm: { show: false, item: null, direction: '', isSaving: false, error: '' },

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
      // Ô đang bị báo thiếu — giao diện tô đỏ đúng ô này.
      messageField: '',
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

    /*
     * Kết quả tra mã số thuế. Để NGOÀI itemReview vì itemReview bị thay nguyên
     * cục mỗi lần mở đơn khác — trạng thái tra cứu mà nằm trong đó thì mất theo.
     * Xem lookupTaxCode().
     */
    taxLookup: (window.posTaxLookupMethods
      ? window.posTaxLookupMethods.emptyTaxLookup()
      : { loading: false, queried: '', found: false, error: '', warning: '', fromCache: false, info: null }),

    // ── Bootstrap ──────────────────────────────────────────────────────────
    init() {
      const t = this._fmtDate(new Date());
      this.statusPanel.dateFrom = t;
      this.statusPanel.dateTo = t;
      this.filterDraft.dateFrom = t;
      this.filterDraft.dateTo = t;

      /*
       * Deep-link từ màn báo cáo VAT (tgs-bc-tk): ?open_code=<mã chứng từ>
       * &open_date=YYYY-MM-DD → đặt khoảng ngày về đúng hôm đó, tải danh sách
       * rồi bung sẵn chi tiết chứng từ đó (kế toán bấm "Gửi hoá đơn thuế" /
       * "Tách bill" bên báo cáo là tới thẳng đây, khỏi tự lọc lại).
       */
      let deepCode = '';
      try {
        const p = new URLSearchParams(window.location.search);
        deepCode = (p.get('open_code') || '').trim();
        const d = (p.get('open_date') || '').trim();
        if (/^\d{4}-\d{2}-\d{2}$/.test(d)) {
          this.statusPanel.dateFrom = d;
          this.statusPanel.dateTo = d;
          this.filterDraft.dateFrom = d;
          this.filterDraft.dateTo = d;
          this.statusPanel.datePreset = 'custom';
          this.filterDraft.datePreset = 'custom';
        }
      } catch (e) { deepCode = ''; }

      this.$nextTick(() => setTimeout(async () => {
        await this.fetchList();
        if (deepCode) { this._openByDeepLinkCode(deepCode); }
      }, 300));
    },

    /** Tìm chứng từ theo mã (deep-link) rồi mở chi tiết như bấm vào dòng. */
    _openByDeepLinkCode(code) {
      const target = String(code || '').trim().toUpperCase();
      if (!target) { return; }
      const hit = (this.statusPanel.items || []).find(
        it => String(it.local_ledger_code || '').trim().toUpperCase() === target
      );
      if (hit) {
        this.openRowQuickView(hit);
      } else {
        this.showToast('error', 'Không thấy chứng từ ' + code + ' trong khoảng ngày đã chọn.');
      }
    },

    // ── Date preset helpers ──────────────────────────────────────────
    _fmtDate(d) {
      const pad = n => String(n).padStart(2, '0');
      return `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}`;
    },

    setDatePreset(preset) {
      this.filterDraft.datePreset = preset;
      const now = new Date();
      const fmt = d => this._fmtDate(d);
      if (preset === 'today') {
        const t = fmt(now);
        this.filterDraft.dateFrom = t;
        this.filterDraft.dateTo = t;
      } else if (preset === 'yesterday') {
        const y = new Date(now); y.setDate(y.getDate() - 1);
        const t = fmt(y);
        this.filterDraft.dateFrom = t;
        this.filterDraft.dateTo = t;
      } else if (preset === 'this_week') {
        const day = now.getDay();
        const mon = new Date(now); mon.setDate(now.getDate() - (day === 0 ? 6 : day - 1));
        this.filterDraft.dateFrom = fmt(mon);
        this.filterDraft.dateTo = fmt(now);
      } else if (preset === 'this_month') {
        const first = new Date(now.getFullYear(), now.getMonth(), 1);
        this.filterDraft.dateFrom = fmt(first);
        this.filterDraft.dateTo = fmt(now);
      } else {
        // 'all'
        this.filterDraft.dateFrom = '';
        this.filterDraft.dateTo = '';
      }
    },

    onDateRangeChange() {
      // Khi người dùng sửa tay date input, reset preset sang 'custom'
      this.filterDraft.datePreset = 'custom';
    },

    applyFilters() {
      this.statusPanel.ageFilter = 'all';
      this.statusPanel.documentFilter = 'all';
      this.statusPanel.filter = 'all';
      this.statusPanel.datePreset = this.filterDraft.datePreset;
      this.statusPanel.dateFrom = this.filterDraft.dateFrom;
      this.statusPanel.dateTo = this.filterDraft.dateTo;
      return this.fetchList();
    },

    applyTodayFilter() {
      this.setDatePreset('today');
      return this.applyFilters();
    },

    isAppliedTodayFilter() {
      const today = this._fmtDate(new Date());
      return this.statusPanel.dateFrom === today && this.statusPanel.dateTo === today;
    },

    /*
     * Tra mã số thuế — logic nằm ở assets/js/pos-tax-lookup.js, dùng chung với
     * modal gửi thuế bên màn bán hàng. Ở đây chỉ trỏ vào đúng form của trang.
     */
    ...(window.posTaxLookupMethods || {}),

    _taxForm() {
      return this.itemReview?.customerForm || null;
    },

    _taxAjax() {
      return { url: this.ajaxUrl, nonce: this.nonce };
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

    _escapeHtml(value) {
      return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
    },

    _formatLedgerNumber(value) {
      return Number(value || 0).toLocaleString('vi-VN');
    },

    _formatLedgerMoney(value) {
      return this._formatLedgerNumber(Math.round(Number(value || 0))) + 'đ';
    },

    _formatLedgerDate(value) {
      const raw = String(value || '').trim();
      if (!raw) return '-';
      const date = new Date(raw.includes('T') ? raw : raw.replace(' ', 'T'));
      return Number.isNaN(date.getTime()) ? raw : date.toLocaleString('vi-VN');
    },

    _renderReturnLedger(payload) {
      const header = payload?.header || {};
      const items = Array.isArray(payload?.items) ? payload.items : [];
      const esc = value => this._escapeHtml(value);
      const itemHtml = items.length ? items.map(item => {
        const quantity = Number(item.display_quantity ?? item.unit_quantity ?? item.quantity ?? 0);
        const unit = String(item.unit_name || '').trim();
        const unitPrice = Number(item.display_unit_price_after_tax ?? item.unit_price_after_tax ?? item.price ?? 0);
        const lineTotal = Number(item.line_total_after_tax ?? (quantity * unitPrice));
        return '<div class="border-t border-dashed border-slate-200 py-3 first:border-t-0">' +
          '<div class="flex items-start justify-between gap-3">' +
            '<div class="min-w-0">' +
              '<div class="font-semibold text-slate-900">' + esc(item.product_name || 'Sản phẩm') + '</div>' +
              '<div class="text-sm text-slate-500">' + esc(item.product_sku || '-') + ' · ' +
                esc(this._formatLedgerNumber(quantity) + (unit ? ' ' + unit : '')) + '</div>' +
            '</div>' +
            '<div class="shrink-0 text-right text-sm">' +
              '<div class="text-slate-500">' + esc(this._formatLedgerMoney(unitPrice)) + '</div>' +
              '<div class="font-semibold text-slate-900">' + esc(this._formatLedgerMoney(lineTotal)) + '</div>' +
            '</div>' +
          '</div>' +
        '</div>';
      }).join('') : '<div class="py-6 text-center text-sm text-slate-500">Không có sản phẩm trong phiếu hoàn.</div>';

      return '<div class="p-5 text-sm">' +
        '<div class="border-b border-slate-200 pb-4 text-center">' +
          '<div class="text-xl font-bold text-slate-900">' + esc(header.code || 'Phiếu hoàn') + '</div>' +
          '<div class="mt-1 text-slate-500">' + esc(this._formatLedgerDate(header.created_at)) + '</div>' +
        '</div>' +
        '<div class="grid grid-cols-2 gap-4 border-b border-slate-200 py-4">' +
          '<div><div class="text-slate-500">Đơn bán gốc</div><strong>' + esc(header.sale_code || '-') + '</strong></div>' +
          '<div><div class="text-slate-500">Thu ngân</div><strong>' + esc(header.cashier_name || '-') + '</strong></div>' +
          '<div><div class="text-slate-500">Khách hàng</div><strong>' + esc(header.customer_name || 'Khách lẻ') + '</strong></div>' +
          '<div><div class="text-slate-500">SĐT</div><strong>' + esc(header.customer_phone || '-') + '</strong></div>' +
        '</div>' +
        '<div class="py-4"><div class="mb-2 font-bold text-slate-900">Sản phẩm hoàn</div>' + itemHtml + '</div>' +
        '<div class="space-y-2 border-t border-slate-200 pt-4">' +
          '<div class="flex justify-between gap-4"><strong>Tổng tiền</strong><strong class="text-base">' + esc(this._formatLedgerMoney(header.total_amount)) + '</strong></div>' +
          '<div class="flex justify-between gap-4"><strong>Lý do</strong><span class="text-right text-slate-700">' + esc(header.reason || '-') + '</span></div>' +
        '</div>' +
      '</div>';
    },

    async openLedgerDetail(item) {
      const isReturn = item?.document_type === 'return_adjustment';
      const ledgerId = Number(isReturn ? item?.return_ledger_id : item?.sale_ledger_id);
      if (!ledgerId) {
        this.showToast('error', isReturn ? 'Không xác định được phiếu hoàn.' : 'Không xác định được đơn bán.');
        return;
      }

      this.ledgerDetail = {
        show: true,
        isLoading: true,
        title: isReturn ? 'Chi tiết phiếu hoàn' : 'Chi tiết phiếu bán hàng',
        html: '',
        error: '',
        item,
      };

      try {
        const fd = new FormData();
        fd.append('action', isReturn ? 'tgs_pos_get_return_detail' : 'tgs_pos_get_order_detail');
        fd.append('nonce', this.nonce);
        fd.append(isReturn ? 'return_id' : 'order_id', String(ledgerId));
        fd.append('blog_id', String(this.blogId || ''));

        const response = await fetch(this.ajaxUrl, {
          method: 'POST',
          body: fd,
          credentials: 'same-origin',
        });
        const result = await response.json();
        if (!result?.success || !result?.data) {
          throw new Error(result?.data?.message || 'Không tải được chi tiết chứng từ.');
        }

        if (isReturn) {
          this.ledgerDetail.title = 'Chi tiết phiếu hoàn' + (result.data?.header?.code ? ' · ' + result.data.header.code : '');
          this.ledgerDetail.html = this._renderReturnLedger(result.data);
        } else {
          if (!window.TGSReceiptTemplate?.generate) {
            throw new Error('Không tải được mẫu phiếu bán hàng.');
          }
          this.ledgerDetail.title = 'Chi tiết phiếu bán hàng' + (result.data.code ? ' · ' + result.data.code : '');
          this.ledgerDetail.html = window.TGSReceiptTemplate.generate(
            result.data,
            window.posViettelTaxOrderConfig?.store || {}
          );
        }
      } catch (error) {
        this.ledgerDetail.error = error?.message || 'Không tải được chi tiết chứng từ.';
      } finally {
        this.ledgerDetail.isLoading = false;
      }
    },

    closeLedgerDetail() {
      this.ledgerDetail = {
        show: false,
        isLoading: false,
        title: 'Chi tiết chứng từ',
        html: '',
        error: '',
        item: null,
      };
    },

    getFriendlyError(item, overrideMessage = '') {
      const state = String(item?.invoice_state || '').toLowerCase();
      const raw = String(overrideMessage || item?.error_message || '').trim();
      const text = raw.toLowerCase();

      if (!raw) {
        if (state === 'skipped') return 'Phần hàng trả lại vốn không khai thuế — không cần điều chỉnh.';
        if (state === 'blocked') return 'Cần kiểm tra trạng thái hóa đơn gốc.';
        if (['error', 'issue_error', 'cqt_error', 'validate_error'].includes(state)) {
          return 'Gửi hóa đơn chưa thành công. Vui lòng kiểm tra và gửi lại.';
        }
        return '-';
      }
      if (text.includes('validate_adjusted_replace_invoice') || text.includes('chưa được cqt chấp nhận')) {
        return 'Hóa đơn gốc chưa được CQT chấp nhận.';
      }
      if (text.includes('invoice_null') || text.includes('không tìm thấy hóa đơn')) {
        return 'Không tìm thấy hóa đơn gốc trên Viettel.';
      }
      if (text.includes('tax_code') || text.includes('mã số thuế') || text.includes('tax code')) {
        return 'Thông tin mã số thuế chưa hợp lệ.';
      }
      if (text.includes('thuế suất') || text.includes('taxpercentage') || text.includes('tax_percentage')) {
        return 'Một số sản phẩm chưa có thuế suất hợp lệ.';
      }
      if (text.includes('curl') || text.includes('tls') || text.includes('ssl') || text.includes('unexpected eof')) {
        return 'Không kết nối được Viettel. Vui lòng thử lại sau hoặc báo quản lý.';
      }
      if (text.includes('timeout') || text.includes('timed out') || text.includes('quá thời gian')) {
        return 'Viettel phản hồi quá chậm. Vui lòng thử lại sau.';
      }
      if (text.includes('401') || text.includes('unauthorized') || text.includes('basic auth')) {
        return 'Tài khoản kết nối Viettel chưa hợp lệ. Vui lòng báo quản lý.';
      }
      if (text.includes('duplicate') || text.includes('đã tồn tại') || text.includes('đã phát hành trước')) {
        return 'Hóa đơn có thể đã được phát hành. Vui lòng kiểm tra trước khi gửi lại.';
      }
      if (text.includes('http 500') || text.includes('http 502') || text.includes('http 503')) {
        return 'Hệ thống Viettel đang gặp sự cố. Vui lòng thử lại sau.';
      }
      if (text.includes('http 403') || text.includes('forbidden')) {
        return 'Tài khoản chưa được phép thực hiện thao tác này. Vui lòng báo quản lý.';
      }
      if (text.includes('http 400') || /\b[A-Z][A-Z0-9_]{3,}\b/.test(raw)) {
        return 'Dữ liệu hóa đơn chưa hợp lệ. Vui lòng kiểm tra lại.';
      }
      return raw;
    },

    getStateLabel(state) {
      const n = String(state || '').toLowerCase();
      if (n === 'done') return 'Thành công';
      if (n === 'issued') return 'Đã phát hành';
      if (n === 'pending') return 'Đang xử lý';
      if (n === 'processing') return 'Đang xử lý';
      if (n === 'blocked') return 'Chờ kế toán';
      if (n === 'unsent') return 'Chưa gửi';
      // Phần hàng trả lại vốn không nằm trên hoá đơn thuế -> không phải làm gì
      if (n === 'skipped') return 'Không cần gửi';
      if (['issue_error', 'cqt_error', 'validate_error', 'error'].includes(n)) return 'Lỗi';
      return n || 'Chưa rõ';
    },

    getStateClass(state) {
      const n = String(state || '').toLowerCase();
      if (n === 'done') return 'text-emerald-700';
      if (n === 'unsent' || n === 'skipped') return 'text-slate-700';
      if (n === 'issued' || n === 'pending' || n === 'processing' || n === 'blocked') return 'text-amber-700';
      if (['issue_error', 'cqt_error', 'validate_error', 'error'].includes(n)) return 'text-red-700';
      return 'text-gray-700';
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
      this.filterDraft.ageFilter = ageFilter;
    },

    async setStatusFilter(filter) {
      this.filterDraft.filter = filter;
    },

    async setDocumentFilter(documentFilter) {
      this.filterDraft.documentFilter = documentFilter;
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
    retryInvoiceFromLedgerDetail() {
      const item = this.ledgerDetail.item;
      if (!item) return;
      if (!this.isPromoOnlyRow(item)) this.closeLedgerDetail();
      return this.retryInvoice(item);
    },

    // ── TRA SỐ VIETTEL: đơn phát hành hụt (chưa có số) — tra theo mã giao dịch cũ ──
    recoverInvoiceNoFromLedgerDetail() {
      const item = this.ledgerDetail.item;
      if (!item) return;
      const saleLedgerId = item.sale_ledger_id;
      const saleCode = item.local_ledger_code || '';
      this.closeLedgerDetail();
      return this._doRecoverInvoiceNo(saleLedgerId, saleCode);
    },

    // ── TRA VIETTEL ĐỀN BÙ: đơn huỷ gửi thuế / chưa gửi, hoá đơn đã lập bù trên Viettel ──
    // Nhập SỐ HOÁ ĐƠN → máy chủ tra số đó trên Viettel, có thật mới gắn vào đơn và chốt
    // "Thành công". KHÔNG gửi gì lên Viettel / cơ quan thuế.
    compensateInvoiceNoFromLedgerDetail() {
      const item = this.ledgerDetail.item;
      if (!item) return;
      const saleLedgerId = item.sale_ledger_id;
      const saleCode = item.local_ledger_code || '';
      const entered = window.prompt(
        'TRA VIETTEL ĐỀN BÙ' + (saleCode ? (' — đơn ' + saleCode) : '') + '\n\n'
        + 'Nhập SỐ HÓA ĐƠN đã lập trên Viettel (vd C26MPT12345).\n'
        + 'Máy sẽ tra số này trên Viettel; có thật thì gắn vào đơn và chuyển đơn thành "đã gửi thuế". KHÔNG gửi lại hóa đơn.'
      );
      if (entered === null) return;
      const clean = String(entered || '').trim();
      if (!clean) { this.showToast('error', 'Chưa nhập số hóa đơn.'); return; }
      this.closeLedgerDetail();
      return this._doRecoverInvoiceNo(saleLedgerId, saleCode, clean, true);
    },

    async _doRecoverInvoiceNo(saleLedgerId, saleCode, manualNo, compensate) {
      if (!saleLedgerId) return;
      if (window.tgsPosActivity) {
        window.tgsPosActivity.push('tax_recover_no', { order_id: Number(saleLedgerId) || 0, source: compensate ? 'den_bu' : (manualNo ? 'nhap_tay' : 'nut_tra_so') });
      }
      this.statusPanel.isLoading = true;
      try {
        const fd = new FormData();
        fd.append('action', 'tgs_viettel_pos_recover_invoice_no');
        fd.append('sale_ledger_id', saleLedgerId);
        fd.append('nonce', this.nonce);
        fd.append('blog_id', String(this.blogId || ''));
        if (manualNo) fd.append('manual_invoice_no', manualNo);
        if (compensate) fd.append('compensate', '1');
        const resp = await fetch(this.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
        const rawText = await resp.text();
        let result;
        try { result = JSON.parse(rawText); } catch (e) { throw new Error('Phản hồi không hợp lệ: ' + rawText.slice(0, 120)); }
        if (result && result.success) {
          this.showToast('success', (result.data && result.data.message) || 'Đã tra số hóa đơn.');
          await this.fetchList();
          return;
        }
        // Tự tra không ra: nếu hóa đơn ĐÃ có trên Viettel, cho nhập tay số hóa đơn.
        if (result && result.data && result.data.allow_manual && !manualNo) {
          this.statusPanel.isLoading = false;
          const entered = window.prompt(
            'Không tự tra được số.\n\nNếu bạn THẤY hóa đơn đã có trên Viettel, nhập SỐ HÓA ĐƠN vào đây (vd C26MLY53566) để lưu vào hệ thống:\n' + (saleCode ? ('Đơn: ' + saleCode) : '')
          );
          if (entered === null) return;
          const clean = String(entered || '').trim();
          if (!clean) { this.showToast('error', 'Chưa nhập số hóa đơn.'); return; }
          return this._doRecoverInvoiceNo(saleLedgerId, saleCode, clean);
        }
        throw new Error((result && result.data && result.data.message) || 'Tra số thất bại.');
      } catch (err) {
        this.statusPanel.isLoading = false;
        this.showToast('error', err.message || 'Không tra được số hóa đơn.');
      }
    },

    // NHẬP TAY hóa đơn thay thế: kế toán đã lập HĐ thay thế trên portal Viettel → nhập
    // số mới (có mật khẩu) để gắn vào phiếu; đẩy VAT/data VAT sau đó dùng đúng số mới.
    async importReplacement(item) {
      const it = item || (this.ledgerDetail && this.ledgerDetail.item);
      if (!it) return;
      const saleLedgerId = Number(it.sale_ledger_id || 0);
      if (!saleLedgerId) { this.showToast('error', 'Thiếu phiếu.'); return; }
      const cur = it.invoice_no || '';
      const entered = window.prompt('Nhập SỐ HÓA ĐƠN THAY THẾ (lấy trên Viettel):' + (cur ? ('\nHĐ hiện tại: ' + cur) : ''));
      if (entered === null) return;
      const clean = String(entered || '').trim();
      if (!clean) { this.showToast('error', 'Chưa nhập số hóa đơn thay thế.'); return; }
      const pass = window.prompt('Nhập mật khẩu để xác nhận thay thế:');
      if (pass === null) return;
      if (!pass) { this.showToast('error', 'Chưa nhập mật khẩu.'); return; }
      this.statusPanel.isLoading = true;
      try {
        const fd = new FormData();
        fd.append('action', 'tgs_viettel_pos_import_replacement');
        fd.append('sale_ledger_id', String(saleLedgerId));
        fd.append('replacement_invoice_no', clean);
        fd.append('password', pass);
        fd.append('nonce', this.nonce);
        fd.append('blog_id', String(this.blogId || ''));
        const resp = await fetch(this.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
        const out = await resp.json();
        if (out && out.success) {
          this.showToast('success', (out.data && out.data.message) || 'Đã gắn hóa đơn thay thế.');
          this.closeLedgerDetail();
          await this.fetchList();
          return;
        }
        throw new Error((out && out.data && out.data.message) || 'Không gắn được hóa đơn thay thế.');
      } catch (err) {
        this.showToast('error', err.message || 'Lỗi gắn hóa đơn thay thế.');
      } finally {
        this.statusPanel.isLoading = false;
      }
    },

    async updateInvoiceDate(item) {
      const it = item || (this.ledgerDetail && this.ledgerDetail.item);
      if (!it) return;
      const saleLedgerId = Number(it.sale_ledger_id || 0);
      if (!saleLedgerId) { this.showToast('error', 'Thiếu phiếu.'); return; }
      const entered = window.prompt(
        'Nhập NGÀY HÓA ĐƠN mới (dd/mm/yyyy) — chỉ đổi ngày hiển thị của HĐ, KHÔNG đổi ngày tạo phiếu bán.\n'
        + 'Dùng khi HĐ thay thế lập sang ngày khác. Sau đó bấm "Đẩy VAT sang HTsoft" rồi "Đẩy DB VAT" để đồng bộ.'
      );
      if (entered === null) return;
      const clean = String(entered || '').trim();
      if (!clean) { this.showToast('error', 'Chưa nhập ngày hóa đơn.'); return; }
      const pass = window.prompt('Nhập mật khẩu để xác nhận đổi ngày hóa đơn:');
      if (pass === null) return;
      if (!pass) { this.showToast('error', 'Chưa nhập mật khẩu.'); return; }
      this.statusPanel.isLoading = true;
      try {
        const fd = new FormData();
        fd.append('action', 'tgs_viettel_pos_update_invoice_date');
        fd.append('sale_ledger_id', String(saleLedgerId));
        fd.append('invoice_date', clean);
        fd.append('password', pass);
        fd.append('nonce', this.nonce);
        fd.append('blog_id', String(this.blogId || ''));
        const resp = await fetch(this.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
        const out = await resp.json();
        if (out && out.success) {
          this.showToast('success', (out.data && out.data.message) || 'Đã cập nhật ngày hóa đơn.');
          this.closeLedgerDetail();
          await this.fetchList();
          return;
        }
        throw new Error((out && out.data && out.data.message) || 'Không cập nhật được ngày hóa đơn.');
      } catch (err) {
        this.showToast('error', err.message || 'Lỗi cập nhật ngày hóa đơn.');
      } finally {
        this.statusPanel.isLoading = false;
      }
    },

    async retryInvoice(item) {
      const saleLedgerId = item?.sale_ledger_id;
      if (!saleLedgerId) return;

      /*
       * Chặn lần hai ở đây, không chỉ dựa vào nút bị mờ: hàng mã Z không được
       * kèm lên hoá đơn, mà hoá đơn phát hành rồi thì không thu hồi được.
       */
      if (this.isPromoOnlyRow(item)) {
        const message = this.getPromoBlockMessage(item);

        /*
         * Báo hai chỗ: toast để thấy ngay, và ghim vào cột Lỗi của đúng dòng
         * đó để lát nữa nhìn lại vẫn còn — nhân viên hay bấm rồi quay đi làm
         * việc khác, toast bay mất là coi như chưa báo.
         */
        this.showToast('warning', 'Đơn ' + (item?.local_ledger_code || '') + ': ' + message);
        this.statusPanel = {
          ...this.statusPanel,
          actionResult: {
            saleLedgerId: Number(item?.sale_ledger_id || 0),
            type: 'error',
            title: 'Không gửi được hóa đơn',
            message,
          },
        };
        return;
      }

      // Enter vừa dùng ở danh sách không được kích hoạt luôn nút gửi lại
      this._lastItemReviewEnterAt = Date.now();

      this.itemReview = {
        showModal: true,
        isLoading: true,
        isSaving: false,
        saleLedgerId,
        saleCode: item.local_ledger_code || '',
        hasUnder24Main: false,
        under24MainSkus: [],
        giftItems: [],
        mainItems: [],
        allItems: [],
        // Hai khối bill thay cho hai tab KM/chính — đồng bộ với màn bán hàng
        taxBillItems: [],
        promoBillItems: [],
        promoSplit: null,
        isPromoSplitSale: false,
        statZSkuCount: 0,
        statDangerFlaggedCount: 0,
        statZMainCount: 0,
        message: '',
        messageField: '',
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
        // Khối khách hàng mặc định ĐÓNG cho gọn màn, bấm mới mở
        showCustomerForm: false,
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

        this.applyReviewData(result.data || {});
      } catch (err) {
        this.itemReview = { ...this.itemReview, isLoading: false, message: err.message || 'Không thể tải dữ liệu sản phẩm.' };
      }
    },

    /**
     * Đổ dữ liệu review vào state.
     *
     * Tách riêng vì màn này còn nạp lại sau mỗi lần nhân viên chuyển một dòng
     * qua bill khác — lúc đó phải giữ nguyên thông tin khách đang gõ dở.
     */
    applyReviewData(data, options = {}) {
        const keepCustomerForm = !!options.keepCustomerForm;

        /*
         * ─── CÙNG MỘT LUẬT VỚI MÀN REVIEW LÚC BÁN ────────────────────────────
         *
         * Màn gửi lại phải cho ra ĐÚNG kết quả như màn lúc bán, nếu không cùng
         * một đơn mà hai màn nói hai kiểu thì không ai tin số nữa.
         *
         *   1. Mã đuôi Z            → tắt, KHOÁ (và nằm ở bill tách riêng)
         *   2. Quà đi kèm sữa <24m  → tắt, KHOÁ — luật thuế, muốn khai báo cấp trên
         *   3. Quà-bill trong bill có hàng đặc biệt <24m → tắt, KHOÁ tự động
         *   4. Dòng 0đ khác         → CHO BẬT/TẮT, giữ đúng cờ đã lưu ở DB
         *   5. Dòng có tiền         → luôn gửi, KHOÁ
         *
         * Bản cũ gộp hết vào một cờ `excluded`, nên quà sữa dưới 24 tháng (đã
         * bị đánh dấu từ lúc bán) bị màn này báo nhầm là "mã Z chưa tách" và
         * chặn luôn việc gửi lại.
         */
        const _u24set = {};
        (Array.isArray(data.under24_main_skus) ? data.under24_main_skus : []).forEach((sku) => {
          _u24set[String(sku)] = true;
        });
        const _u24productSet = {};
        (Array.isArray(data.under24_main_product_ids) ? data.under24_main_product_ids : []).forEach((id) => {
          const normalizedId = Number(id) || 0;
          if (normalizedId > 0) _u24productSet[String(normalizedId)] = true;
        });
        const mapItem = (it) => {
          const price = Number(it.price_after_discount ?? it.price ?? 0);
          const isFree = !(price > 0);
          const giftScope = String(it.gift_scope || '').toLowerCase();
          const parentSku = String(it.gift_parent_sku || '').trim();
          const parentProductId = Number(it.gift_parent_product_id || 0) || 0;
          const parentResolution = String(it.gift_parent_resolution || '').toLowerCase();
          const hasResolvedParent = ['source_cart_key', 'parent_product_id', 'buy_sku'].includes(parentResolution);
          const isLineGiftUnder24 = !!(
            it.is_gift && giftScope === 'line' && hasResolvedParent && (
              (parentSku && _u24set[parentSku]) ||
              (parentProductId > 0 && _u24productSet[String(parentProductId)])
            )
          );
          const isOrderGiftWithUnder24Main = !!(
            it.is_gift &&
            (giftScope === 'order' || parentResolution === 'order') &&
            data.has_under24_main
          );

          if (it.is_sku_ends_z) {
            return { ...it, excluded: true, lockedOff: true, lockedOn: false, lockReason: 'z' };
          }
          if (isLineGiftUnder24) {
            return { ...it, excluded: true, lockedOff: true, lockedOn: false, lockReason: 'under24' };
          }
          if (isOrderGiftWithUnder24Main) {
            return {
              ...it,
              excluded: true,
              lockedOff: true,
              lockedOn: false,
              lockReason: 'under24_order_gift',
            };
          }
          if (isFree) {
            return {
              ...it,
              excluded: !!it.is_under24_promo_danger,
              lockedOff: false,
              lockedOn: false,
              lockReason: '',
            };
          }
          return { ...it, excluded: false, lockedOff: false, lockedOn: true, lockReason: 'paid' };
        };
        const _gi = Array.isArray(data.gift_items) ? data.gift_items.map(mapItem) : [];
        const _mi = Array.isArray(data.main_items) ? data.main_items.map(mapItem) : [];
        const _u24 = Array.isArray(data.under24_main_skus) ? data.under24_main_skus : [];
        const cust = data.customer || {};
        const bills = this.buildReviewBills(_gi, _mi, data.promo_split || null);
        this.itemReview = {
          ...this.itemReview,
          isLoading: false,
          hasUnder24Main: !!data.has_under24_main,
          under24MainSkus: _u24,
          giftItems: _gi,
          mainItems: _mi,
          allItems: Array.isArray(data.all_items) ? data.all_items : [],
          taxBillItems: bills.taxBillItems,
          promoBillItems: bills.promoBillItems,
          promoSplit: data.promo_split || null,
          isPromoSplitSale: !!data.is_promo_split_sale,
          statZSkuCount: Number(data.stat_z_sku_count || 0),
          statDangerFlaggedCount: Number(data.stat_danger_flagged_count || 0),
          statZMainCount: Number(data.stat_z_main_count || 0),
          sale_code: String(data.sale_code || ''),
          sale_date: String(data.sale_date || ''),
          customer: cust,
          _preview: window.tgsCalcInvoicePreview
            ? window.tgsCalcInvoicePreview([], bills.taxBillItems.filter((it) => !it.excluded), _u24)
            : null,
          // Bill chính rỗng: cả đơn xử lý nội bộ, KHÔNG phải đơn hỏng
          nothingToSend: !!data.nothing_to_send || bills.taxBillItems.length === 0,
          customerForm: keepCustomerForm
            ? (this.itemReview?.customerForm || {})
            : {
              tax_code: cust.tax_code || '',
              customer_name: cust.name || '',
              company_name: cust.company_name || '',
              address: cust.address || '',
              phone: cust.phone || '',
              email: cust.email || '',
            },
          showCustomerForm: keepCustomerForm ? !!this.itemReview?.showCustomerForm : false,
        };

        /*
         * Đơn khác, khách khác — kết quả tra của đơn trước không còn đúng.
         *
         * Đơn ĐÃ CÓ mã số thuế thì tra lại ngay: Tên công ty và Địa chỉ chỉ bị
         * khoá khi có kết quả tra cứu trong tay (xem taxLockedFields). Mở lại
         * một đơn đã lưu mà không tra thì hai ô đó mở toang — đúng cái kế toán
         * muốn chặn. Tra ngay lúc mở vừa khoá được ô, vừa lấy lại đúng thông
         * tin mới nhất theo Tổng cục Thuế.
         *
         * Không await: màn cứ hiện ra trước, khoá theo sau. Tra hụt (mạng
         * hỏng, mã cá nhân) thì không khoá gì — nhân viên vẫn sửa tay được.
         */
        if (!keepCustomerForm) {
          this.taxLookup = this.emptyTaxLookup();
          if (String(cust.tax_code || '').trim()) {
            this.lookupTaxCode();
          }
        }
    },

    /*
     * ═══════════════════════════════════════════════════════════════════════
     * CHUYỂN DÒNG QUA LẠI GIỮA BILL CHÍNH VÀ BILL Z
     * ═══════════════════════════════════════════════════════════════════════
     *
     * Giống hệt màn kiểm tra lúc bán — cùng một đơn thì hai màn phải cho cùng
     * một kết quả. Bấm là hỏi lại, xác nhận là backend chuyển thật trong sổ.
     * Luật ở tgs_pos/docs/bill-z-va-hang-tang.md.
     */

    emptyMoveConfirm() {
      return { show: false, item: null, direction: '', isSaving: false, error: '' };
    },

    /** Dòng do HỆ THỐNG tự tách (mã đuôi Z hoặc quà sữa <24m) — chỉ để hiện nhãn */
    reviewLineIsAutoSplit(item) {
      return !!item?.is_sku_ends_z
        || !!item?.is_under24_promo_danger
        || item?.lockReason === 'z'
        || item?.lockReason === 'under24';
    },

    /**
     * MỘT CHIỀU: bill chính → bill Z. Dòng đã ở bill Z KHÔNG kéo lại bill chính
     * ở màn này được nữa (kể cả dòng nhân viên tự chuyển) — hệ thống/nhân viên
     * đã cố ý để nó ngoài hoá đơn thuế. Muốn khai lại thì kế toán chỉnh sổ.
     */
    reviewLineCanReturnToMain() {
      return false;
    },

    askMoveReviewLine(item, direction) {
      if (!item) return;

      if (direction === 'to_main') {
        if (!this.reviewLineCanReturnToMain(item)) {
          this.showToast(
            'info',
            String(item.name || item.sku || 'Dòng này').trim()
              + ' đã ở bill Z — không tự đưa lại bill chính được. '
              + 'Muốn khai lên hoá đơn thuế, nhờ kế toán chỉnh sổ.',
          );
          return;
        }
        this.moveConfirm = { show: true, item, direction, isSaving: false, error: '' };
        return;
      }

      if (!this.canToggleReviewTaxLine(item)) {
        const note = this.getReviewLineLockNote(item);
        if (note) this.showToast('info', note);
        return;
      }

      this.moveConfirm = { show: true, item, direction, isSaving: false, error: '' };
    },

    cancelMoveReviewLine() {
      if (this.moveConfirm?.isSaving) return;
      this.moveConfirm = this.emptyMoveConfirm();
    },

    async confirmMoveReviewLine() {
      const confirm = this.moveConfirm || {};
      const item = confirm.item;
      const direction = confirm.direction;
      const saleLedgerId = this.itemReview?.saleLedgerId;

      if (!item || !direction || !saleLedgerId || confirm.isSaving) return;

      this.moveConfirm = { ...confirm, isSaving: true, error: '' };

      try {
        const fd = new FormData();
        fd.append(
          'action',
          direction === 'to_promo' ? 'tgs_pos_move_line_to_promo_bill' : 'tgs_pos_move_line_to_main_bill',
        );
        fd.append('sale_ledger_id', String(saleLedgerId));
        fd.append('item_id', String(item.item_id));
        fd.append('nonce', this.nonce);
        fd.append('blog_id', String(this.blogId || ''));

        const res = await fetch(this.ajaxUrl, { method: 'POST', body: fd });
        const result = await res.json();
        if (!result?.success) throw new Error(result?.data?.message || 'Không chuyển được dòng hàng.');

        this.moveConfirm = this.emptyMoveConfirm();
        await this.refreshReviewLines();
        this.showToast('success', result?.data?.message || 'Đã chuyển dòng hàng.');
        // Đồng bộ HTsoft (bill Z) lỗi -> cảnh báo, không chặn (local đã chuyển xong).
        if (result?.data?.htsoft_warning) {
          this.showToast('warning', 'HTsoft: ' + result.data.htsoft_warning);
        }
      } catch (err) {
        this.moveConfirm = {
          ...this.moveConfirm,
          isSaving: false,
          error: err.message || 'Không chuyển được dòng hàng.',
        };
      }
    },

    /** Nạp lại hai bill từ DB, giữ nguyên thông tin khách đang gõ dở */
    async refreshReviewLines() {
      const saleLedgerId = this.itemReview?.saleLedgerId;
      if (!saleLedgerId) return;

      this.itemReview = { ...this.itemReview, isLoading: true };

      try {
        const fd = new FormData();
        fd.append('action', 'tgs_viettel_pos_get_items_for_review');
        fd.append('sale_ledger_id', String(saleLedgerId));
        fd.append('nonce', this.nonce);
        fd.append('blog_id', String(this.blogId || ''));

        const res = await fetch(this.ajaxUrl, { method: 'POST', body: fd });
        const result = await res.json();
        if (!result?.success) throw new Error(result?.data?.message || 'Không tải lại được danh sách sản phẩm.');

        this.applyReviewData(result.data || {}, { keepCustomerForm: true });
      } catch (err) {
        this.itemReview = {
          ...this.itemReview,
          isLoading: false,
          message: err.message || 'Không tải lại được danh sách sản phẩm.',
        };
      }
    },

    /*
     * ═══════════════════════════════════════════════════════════════════════
     * MÀN GỬI LẠI = XEM LẠI HAI BILL, KHÔNG PHẢI ĐỂ TICK
     * ═══════════════════════════════════════════════════════════════════════
     *
     * Dùng đúng cách trình bày của màn kiểm tra lúc bán để nhân viên không
     * phải học hai giao diện cho cùng một việc. Hàng mã Z đã được tách sang
     * phiếu riêng ngay lúc thanh toán, ở đây chỉ xem lại rồi gửi.
     */
    buildReviewBills(giftItems = [], mainItems = [], promoSplit = null) {
      const all = [...(giftItems || []), ...(mainItems || [])];
      const isZ = (it) => !!it.is_sku_ends_z || it.lockReason === 'z';

      // Bill chính giữ NGUYÊN mọi dòng không phải mã Z, kể cả dòng đã bỏ tích:
      // bỏ tích là chuyện "không khai thuế", không phải chuyện đổi bill.
      const taxBillItems = all.filter((it) => !isZ(it));
      const promoBillItems = [];

      if (promoSplit && Array.isArray(promoSplit.items)) {
        promoSplit.items.forEach((it) => {
          /*
           * Bill Z chứa HAI loại dòng: mã đuôi Z do hệ thống tự tách (khoá,
           * không đưa lại bill chính được) và dòng nhân viên tự chuyển xuống
           * (bấm là đưa lại được). Gắn chung một nhãn 'z' là khoá nhầm luôn
           * dòng vừa chuyển.
           */
          const isAutoSplit = !!it.is_sku_ends_z || !!it.is_under24_promo_danger;
          promoBillItems.push({
            ...it,
            excluded: true,
            // 'z'/'under24' = hệ thống tự tách; 'moved' = nhân viên tự chuyển.
            // Cả ba đều KHÔNG kéo lại bill chính ở màn này (một chiều) — nhãn
            // chỉ để nhân viên biết dòng này từ đâu ra.
            lockReason: isAutoSplit ? 'z' : 'moved',
            from_split_ticket: true,
          });
        });
      }

      // Đơn cũ: mã Z còn nằm chung phiếu này
      all.filter(isZ).forEach((it) => {
        promoBillItems.push({ ...it, from_split_ticket: false });
      });

      return { taxBillItems, promoBillItems };
    },

    /** Số dòng THẬT SỰ được khai lên hoá đơn (khác số dòng của bill) */
    getReviewTaxSendCount() {
      return (this.itemReview?.taxBillItems || []).filter((it) => !it.excluded).length;
    },

    canToggleReviewTaxLine(item) {
      return !!item && !item.lockedOff && !item.lockedOn;
    },

    getReviewLineLockNote(item) {
      const label = String(item?.sku || item?.name || 'Dòng này').trim();
      if (item?.lockReason === 'z') {
        return label + ' là hàng mã Z / quà sữa <24m — luôn nằm ngoài hoá đơn thuế. '
          + 'Muốn khai lại thì kế toán chỉnh sổ.';
      }
      if (item?.lockReason === 'under24') {
        return label + ' là quà đi kèm sữa dưới 24 tháng. Luật thuế không cho khuyến mãi nhóm này '
          + 'nên không khai. Muốn khai lại thì kế toán chỉnh sổ.';
      }
      if (item?.lockReason === 'under24_order_gift') {
        return label + ' là quà-bill của đơn có hàng đặc biệt dưới 24 tháng. '
          + 'Hệ thống tự động không đưa dòng quà này lên hóa đơn thuế.';
      }
      if (item?.lockReason === 'moved') {
        return label + ' đã được chuyển xuống bill Z. Không tự đưa lại bill chính ở đây được — '
          + 'muốn khai lên hoá đơn thuế, nhờ kế toán chỉnh sổ.';
      }
      if (item?.lockReason === 'paid') {
        return label + ' đã thu tiền của khách nên bắt buộc lên hoá đơn thuế.';
      }
      return '';
    },

    /**
     * Bật/tắt gửi thuế cho một dòng — chỉ mở cho dòng 0đ, y hệt màn lúc bán.
     * Cùng một đơn thì hai màn phải cho cùng một kết quả.
     */
    toggleReviewTaxLine(item) {
      this.askMoveReviewLine(item, 'to_promo');
    },

    getReviewTaxBillCount() {
      return (this.itemReview?.taxBillItems || []).length;
    },

    getReviewPromoBillCount() {
      return (this.itemReview?.promoBillItems || []).length;
    },

    getReviewBillCount() {
      return this.getReviewPromoBillCount() > 0 ? 2 : 1;
    },

    /**
     * Còn dòng mã Z NẰM TRONG chính phiếu sắp gửi. Máy chủ cũng chặn, nhưng
     * chặn sớm ở đây để nhân viên nhận đúng câu hướng dẫn.
     */
    getReviewUnsplitPromoItems() {
      return (this.itemReview?.promoBillItems || []).filter((it) => !it.from_split_ticket);
    },

    hasReviewUnsplitPromoItems() {
      return this.getReviewUnsplitPromoItems().length > 0;
    },

    getReviewUnsplitPromoLabel() {
      return this.getReviewUnsplitPromoItems()
        .map((it) => String(it.sku || it.name || '').trim())
        .filter(Boolean)
        .slice(0, 3)
        .join(', ');
    },

    /** Bấm vào một dòng: không đổi được gì, chỉ nói rõ phải báo ai */
    explainReviewLineLocked(item) {
      const label = String(item?.sku || item?.name || 'Dòng này').trim();

      if (item?.excluded) {
        this.showToast('info', label + ' là hàng mã Z nên không lên hoá đơn thuế. Thấy sai thì báo bộ phận cấu hình chính sách.');
        return;
      }

      this.showToast('info', label + ' sẽ lên hoá đơn thuế. Nếu lẽ ra đây phải là hàng mã Z, báo bộ phận cấu hình chính sách.');
    },

    /** Enter ở màn gửi lại = bấm nút chính */
    handleItemReviewEnter(event) {
      const review = this.itemReview;
      if (!review?.showModal || review.isLoading || review.isSaving) {
        return;
      }

      const target = event?.target || document.activeElement;
      const tag = String(target?.tagName || '').toUpperCase();
      if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') {
        return;
      }

      // Giữ Enter là bàn phím tự lặp, không phải người bấm nhiều lần
      if (event?.repeat) {
        return;
      }

      if (event && typeof event.preventDefault === 'function') {
        event.preventDefault();
      }

      /*
       * Bước này gọi lên cơ quan thuế nên phải có nhịp nghỉ như người thật bấm:
       * bấm dồn là gửi trùng, mà hoá đơn phát hành rồi thì không thu hồi được.
       */
      const now = Date.now();
      if (now - Number(this._lastItemReviewEnterAt || 0) < 900) {
        return;
      }
      this._lastItemReviewEnterAt = now;

      this.proceedItemReview();
    },

    closeItemReview() {
      this.itemReview = { ...this.itemReview, showModal: false, isLoading: false, isSaving: false, confirmStep: false, message: '', messageField: '' };
    },

    async proceedItemReview() {
      const review = this.itemReview;
      if (!review?.saleLedgerId) return;

      /*
       * Cùng bộ kiểm với màn bán hàng — xem taxBuyerRequirementError() trong
       * pos-tax-lookup.js. Hai màn cùng gửi lên một cơ quan thuế thì không
       * được phép đòi hai bộ điều kiện khác nhau.
       */
      const buyerCheck =
        typeof this.taxBuyerRequirement === 'function'
          ? this.taxBuyerRequirement()
          : { field: '', message: '' };

      if (buyerCheck.message) {
        this.itemReview = {
          ...this.itemReview,
          showCustomerForm: true,
          confirmStep: false,
          message: buyerCheck.message,
          messageField: buyerCheck.field,
        };
        this._focusTaxBuyerField(buyerCheck.field);
        return;
      }

      if (this.itemReview.messageField) {
        this.itemReview = { ...this.itemReview, messageField: '' };
      }

      /*
       * ─── KHÔNG GỬI NẾU CÒN BẤT KỲ MÃ Z NÀO TRONG PHIẾU ──────────────────
       *
       * Hàng mã Z phải nằm ở phiếu tách riêng. Còn sót trong phiếu sắp gửi
       * nghĩa là dữ liệu có vấn đề — phải để bộ phận cấu hình chính sách xử lý
       * mã hàng, không được "gửi đại" rồi tính sau: hoá đơn phát hành xong thì
       * không thu hồi được. Máy chủ chặn lần nữa ở filter_and_sort_items_for_tax().
       */
      /*
       * Đơn TOÀN mã Z: xét trước nhánh "chưa tách" bên dưới. Đơn kiểu này không
       * có gì để tách nên không phải dữ liệu hỏng — chỉ là đơn không thuộc diện
       * gửi thuế. Xét sau thì nó ăn báo đỏ "còn mã Z" gây hiểu nhầm.
       */
      if (this.getReviewTaxBillCount() === 0) {
        this.itemReview = {
          ...this.itemReview,
          confirmStep: false,
          message: 'Đơn này toàn hàng mã Z nên không phát hành hoá đơn thuế. Bill vẫn in bình thường cho khách.',
        };
        return;
      }

      if (this.hasReviewUnsplitPromoItems()) {
        const label = this.getReviewUnsplitPromoLabel();
        this.itemReview = {
          ...this.itemReview,
          confirmStep: false,
          message: 'Phát hiện mã hàng đuôi Z còn nằm trong phiếu này'
            + (label ? ' (' + label + ')' : '')
            + '. Không gửi lên cơ quan thuế được — cần bộ phận cấu hình chính sách xử lý mã hàng trước.',
        };
        this.showToast('error', 'Đơn còn mã Z — không gửi thuế được.');
        return;
      }

      // Chỉ dừng hỏi lại ở đúng thứ đáng để ý: hàng dưới 24 tháng
      if (review.hasUnder24Main && !review.confirmStep) {
        this.itemReview = { ...this.itemReview, confirmStep: true, message: '' };
        return;
      }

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
      /*
       * Ghi NGAY LÚC BẤM, trước khi gọi API.
       *
       * Gửi lại hoá đơn lên cơ quan thuế là việc không quay lại được — cần
       * biết ai bấm, lúc nào, kể cả khi API sau đó lỗi hay nhân viên đóng tab
       * giữa chừng. Ghi sau khi có kết quả thì đúng những lần hỏng nhất lại
       * không để lại dấu vết nào.
       */
      if (window.tgsPosActivity) {
        window.tgsPosActivity.push('tax_resend', {
          order_id: Number(saleLedgerId) || 0,
          source: 'nut_gui_lai',
        });
      }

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
    /**
     * Đơn KHÔNG phát hành hoá đơn được: toàn bộ dòng là mã Z, hoặc bản thân
     * phiếu là phiếu tách <mã>Z. Dùng cho cả nhãn cảnh báo lẫn khoá nút gửi.
     */
    /**
     * Đơn KHÔNG được phát hành hoá đơn: có BẤT KỲ dòng nào mã Z, hoặc bản thân
     * phiếu là phiếu tách <mã>Z.
     *
     * Cố ý lấy "có bất kỳ" chứ không phải "toàn bộ": hàng mã Z phải nằm ở phiếu
     * tách riêng, còn sót một dòng trong phiếu chính nghĩa là đơn có vấn đề —
     * phải xem lại chứ không được gửi.
     */
    isPromoOnlyRow(item) {
      return Number(item?.has_promo_item || 0) === 1
        || Number(item?.is_promo_only || 0) === 1
        || Number(item?.is_promo_split_ticket || 0) === 1;
    },

    /**
     * Đơn đã phát hành và có số hoá đơn ⇒ bấm vào dòng là xem được PDF ngay.
     */
    canQuickViewPdf(item) {
      return item?.document_type !== 'return_adjustment'
        && item?.invoice_state === 'done'
        && !!item?.invoice_no;
    },

    /**
     * Bấm vào dòng: đã phát hành thì mở PDF hoá đơn thuế, chưa thì mở chi tiết
     * chứng từ. Các nút trong cột Thao tác đã chặn nổi bọt nên vẫn giữ đúng
     * chức năng riêng của từng nút.
     */
    openRowQuickView(item) {
      this.openLedgerDetail(item);
    },

    /**
     * NĂM CON SỐ CỦA MÀN HÌNH — đủ để biết còn việc gì phải làm.
     *
     * Bảng dưới có hàng chục dòng trộn hai loại chứng từ và sáu trạng thái;
     * nhìn bảng không trả lời được câu duy nhất kế toán cần: "còn gì chưa gửi".
     *
     * Chỉ đếm trong KHOẢNG NGÀY ĐANG XEM — cùng dữ liệu với bảng, không gọi
     * thêm gì. Ba nhóm tách riêng vì cách xử lý khác hẳn nhau:
     *
     *   • Không cần gửi — đơn mã Z và phần hàng trả vốn không khai thuế.
     *     Không phải việc phải làm, nhưng phải đếm ra, nếu không kế toán thấy
     *     "23 chứng từ mà chỉ 15 đã gửi" rồi đi tìm 8 cái không tồn tại.
     *   • Phiếu bán chưa gửi / lỗi — quầy tự bấm gửi lại được.
     *   • Điều chỉnh chưa xong — thường phải chờ hoá đơn gốc, quầy không tự lo.
     */
    /*
     * ĐÚNG BA CON SỐ: thành công · chưa gửi · gửi thất bại.
     *
     * Chứng từ "không cần gửi" (đơn mã Z, hoàn hàng của bill Z) đã bị máy chủ
     * loại khỏi danh sách rồi, nên ở đây không còn nhóm thứ tư. Phiếu điều
     * chỉnh đang chờ tính là CHƯA GỬI — cột Trạng thái của từng dòng vẫn nói rõ
     * "Chờ kế toán" nên không mất thông tin, mà dải chip thì gọn hẳn.
     */
    getTaxSummary() {
      const items = Array.isArray(this.statusPanel.items) ? this.statusPanel.items : [];
      const sum = { thanhCong: 0, chuaGui: 0, thatBai: 0 };

      items.forEach((item) => {
        const state = String(item?.invoice_state || '').toLowerCase();

        if (state === 'done' || state === 'issued') {
          sum.thanhCong++;
          return;
        }

        // Gộp mọi kiểu lỗi làm một: quầy chỉ cần biết "phải bấm gửi lại"
        if (['error', 'issue_error', 'cqt_error', 'validate_error'].includes(state)) {
          sum.thatBai++;
          return;
        }

        sum.chuaGui++;
      });

      return sum;
    },

    /**
     * Ghi chú của một dòng — nói QUAN HỆ giữa các chứng từ với nhau.
     *
     * Mã phiếu tự nó không cho biết gì: nhìn PHH-85075817 thì không biết nó
     * điều chỉnh cho đơn nào, mà kế toán đối chiếu thì hỏi câu đó đầu tiên.
     * Cột Ghi chú trả lời sẵn để khỏi phải mở từng phiếu.
     */
    getRowNote(item) {
      if (!item) return '';

      if (item.document_type === 'return_adjustment') {
        return item.sale_code
          ? 'Điều chỉnh cho đơn bán ' + item.sale_code
          : 'Điều chỉnh giảm do khách trả hàng';
      }

      // Đơn bán có phần hàng nội bộ tách riêng — nói luôn mã bill Z
      if (item.promo_split_code) {
        return 'Có bill Z xử lý nội bộ: ' + item.promo_split_code;
      }

      return '';
    },

    /** Toàn bộ đơn là mã Z — khác với "lọt vài dòng mã Z" */
    isPromoOnlySale(item) {
      return Number(item?.is_promo_only || 0) === 1
        || Number(item?.is_promo_split_ticket || 0) === 1;
    },

    /** Câu ngắn hiện thẳng ở cột Lỗi — đọc là hiểu, không cần rê chuột */
    getPromoBlockShortLabel(item) {
      if (!this.isPromoOnlyRow(item)) {
        return '';
      }

      return this.isPromoOnlySale(item)
        ? 'Đơn mã Z — không gửi thuế'
        : 'Có mã Z — cần xem lại đơn';
    },

    /** Câu cảnh báo hiện ở danh sách và tooltip nút gửi */
    getPromoBlockMessage(item) {
      if (!this.isPromoOnlyRow(item)) {
        return '';
      }

      const skus = Array.isArray(item?.promo_skus) ? item.promo_skus.slice(0, 3).join(', ') : '';

      if (this.isPromoOnlySale(item)) {
        return 'Đơn toàn hàng mã Z — không phát hành hoá đơn thuế cho phiếu này.';
      }

      return 'Phát hiện mã hàng đuôi Z trong đơn'
        + (skus ? ' (' + skus + ')' : '')
        + ' — hàng mã Z phải ở phiếu tách riêng, cần xem lại đơn trước khi gửi.';
    },

    /**
     * Xem lại bill hàng của phiếu bán — dựng bằng đúng mẫu bill POS đang in,
     * để nhân viên đối chiếu hàng hoá mà không phải mở sang trang Đơn hàng.
     */
    async viewSaleBill(item) {
      const saleLedgerId = Number(item?.sale_ledger_id || 0);
      if (!saleLedgerId) return;

      this.billModal = {
        ...this.billModal,
        show: true,
        isLoading: true,
        loadingSaleLedgerId: saleLedgerId,
        saleLedgerId,
        saleCode: item?.local_ledger_code || '',
        html: '',
        error: '',
        promoNote: '',
      };

      try {
        const fd = new FormData();
        fd.append('action', 'tgs_pos_get_order_detail');
        fd.append('order_id', String(saleLedgerId));
        fd.append('nonce', this.nonce);

        const res = await fetch(this.ajaxUrl, { method: 'POST', body: fd });
        const result = await res.json();
        if (!result?.success) {
          throw new Error(result?.data?.message || 'Không đọc được dữ liệu bill.');
        }

        const order = result.data || {};
        const helper = window.TGSReceiptTemplate;
        if (!helper || typeof helper.generate !== 'function') {
          throw new Error('Thiếu mẫu bill để hiển thị.');
        }

        // Nhắc phiếu liên quan ngay trên bill, giống màn Đơn hàng
        let promoNote = '';
        if (order.promo_split?.sale_code) {
          promoNote = 'Đơn này có phiếu khuyến mãi tách riêng: ' + order.promo_split.sale_code
            + ' — hàng mã Z nằm ở phiếu đó và không lên hoá đơn thuế.';
        } else if (order.parent_sale?.sale_code) {
          promoNote = 'Đây là phiếu khuyến mãi (mã Z). Phiếu bán gốc là ' + order.parent_sale.sale_code + '.';
        }

        this.billModal = {
          ...this.billModal,
          isLoading: false,
          loadingSaleLedgerId: 0,
          html: helper.generate(order, this.getBillStoreConfig()),
          promoNote,
        };
      } catch (error) {
        this.billModal = {
          ...this.billModal,
          isLoading: false,
          loadingSaleLedgerId: 0,
          error: error?.message || 'Không xem được bill.',
        };
      }
    },

    closeSaleBill() {
      this.billModal = {
        ...this.billModal,
        show: false,
        isLoading: false,
        loadingSaleLedgerId: 0,
        html: '',
        error: '',
        promoNote: '',
      };
    },

    async printSaleBill() {
      const helper = window.TGSReceiptTemplate;
      if (!helper || !this.billModal?.html) return;

      await helper.printHtmlContent(this.billModal.html, {
        title: this.billModal.saleCode || 'Bill hàng',
        waitForPrintCompletion: true,
      });
    },

    getBillStoreConfig() {
      // Trang này không có posTailwindConfig (chỉ màn bán hàng mới có), nên
      // thông tin cửa hàng được nhúng riêng ở posBillStoreConfig.
      const store = window.posBillStoreConfig || {};
      const cfg = window.posTailwindConfig || {};
      return {
        name: store.name || cfg.storeName || '',
        phone: store.phone || cfg.storePhone || '',
        website: store.website || cfg.storeWebsite || '',
        address: store.address || cfg.storeAddress || '',
        hours: store.hours || cfg.storeHours || '',
        logo: store.logo || cfg.storeLogo || '',
        defaultLogo: cfg.defaultLogo || '',
      };
    },

    async viewDetail(item) {
      const saleLedgerId = item?.sale_ledger_id;
      if (!saleLedgerId) return;

      this.cqt = {
        showModal: true,
        isViewOnly: true,
        saleLedgerId,
        saleCode: item?.local_ledger_code || '',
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

      /*
       * Mặc định lấy email của CHÍNH KHÁCH trên phiếu.
       *
       * Bản trước gán cứng một địa chỉ Gmail cá nhân. Nhân viên ở 70 shop bấm
       * OK theo phản xạ là hoá đơn của khách bay vào hộp thư người đó — mà
       * màn hình vẫn báo gửi thành công.
       *
       * Không có email lưu sẵn thì để TRỐNG, buộc nhân viên phải gõ. Trống thì
       * họ dừng lại nghĩ; điền sẵn một địa chỉ lạ thì họ bấm qua.
       */
      const defaultEmail = String(item?.customer_email || item?.email || '').trim();
      const targetEmail = prompt('Bạn muốn gửi hóa đơn vào email nào?', defaultEmail);
      if (targetEmail === null) return;
      const email = String(targetEmail || '').trim();
      if (!email) { this.showToast('error', 'Email không được để trống.'); return; }
      if (!confirm('Gửi email PDF hóa đơn "' + (item.local_ledger_code || 'đơn hàng này') + '" tới ' + email + '?')) return;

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

    /*
     * MODAL "Gửi email (nhiều địa chỉ)" — gửi hóa đơn qua PORTAL Viettel tới nhiều
     * địa chỉ (đúng định dạng hóa đơn chính thức). Modal có thêm/xóa dòng email.
     */
    openEmailModal(item) {
      const saleLedgerId = Number(item?.sale_ledger_id || 0);
      if (!saleLedgerId) { this.showToast('error', 'Thiếu phiếu.'); return; }
      const defaultEmail = String(item?.customer_email || item?.email || '').trim();
      this.emailModal = {
        open: true,
        saleLedgerId: saleLedgerId,
        code: String(item?.local_ledger_code || item?.invoice_no || ''),
        emails: [defaultEmail || ''],
        sending: false,
        error: '',
      };
    },

    closeEmailModal() {
      if (this.emailModal.sending) return;
      this.emailModal.open = false;
    },

    addEmailRow() {
      this.emailModal.emails.push('');
    },

    removeEmailRow(index) {
      this.emailModal.emails.splice(index, 1);
      if (!this.emailModal.emails.length) this.emailModal.emails.push('');
    },

    async submitEmailModal() {
      const m = this.emailModal;
      const saleLedgerId = Number(m.saleLedgerId || 0);
      if (!saleLedgerId) return;

      const emails = m.emails
        .map(function (s) { return String(s || '').trim(); })
        .filter(Boolean)
        .filter(function (e, i, a) { return a.indexOf(e) === i; });
      if (!emails.length) { m.error = 'Nhập ít nhất 1 email.'; return; }
      const bad = emails.filter(function (e) { return !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(e); });
      if (bad.length) { m.error = 'Email không hợp lệ: ' + bad.join(', '); return; }

      m.error = '';
      m.sending = true;
      this.statusPanel.emailSendingSaleLedgerId = saleLedgerId;

      try {
        const fd = new FormData();
        fd.append('action', 'tgs_viettel_pos_send_invoice_email_portal');
        fd.append('sale_ledger_id', String(saleLedgerId));
        fd.append('to_emails', emails.join(';'));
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
        m.sending = false;
        m.open = false;
        this.statusPanel.emailSendingSaleLedgerId = 0;
        this.statusPanel.actionResult = {
          saleLedgerId, type: 'success', title: 'Gửi email hóa đơn thành công',
          message: [d.message || 'Đã gửi email hóa đơn.', d.invoice_no ? 'InvoiceNo: ' + d.invoice_no : ''].filter(Boolean).join('\n'),
        };
        this.showToast('success', d.message || 'Đã gửi email hóa đơn thành công.');
        await this.fetchList();
      } catch (err) {
        m.sending = false;
        m.error = err.message || 'Không thể gửi email.';
        this.statusPanel.emailSendingSaleLedgerId = 0;
        this.showToast('error', err.message || 'Không thể gửi email hóa đơn.');
      }
    },

    // ── PDF Preview ────────────────────────────────────────────────────────
    async previewPdf(item) {
      const saleLedgerId = Number(item?.sale_ledger_id || 0);
      if (!saleLedgerId) return;

      // Ai mở xem file hoá đơn thuế — chỉ đẩy vào bộ đệm, không chờ mạng
      if (window.tgsPosActivity) {
        window.tgsPosActivity.push('tax_pdf_view', {
          order_id: saleLedgerId,
          source: 'nut_xem_bill',
        });
      }

      this.pdfPreview = { show: true, isLoading: true, saleLedgerId, saleCode: item?.local_ledger_code || '', invoiceNo: item?.invoice_no || '', fileName: '', pdfDataUrl: '', message: 'Đang lấy file PDF từ Viettel...', apiHttpCode: 0 };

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
          show: true, isLoading: false, saleLedgerId, saleCode: item?.local_ledger_code || '',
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
      this.pdfPreview = { show: false, isLoading: false, saleLedgerId: 0, saleCode: '', invoiceNo: '', fileName: '', pdfDataUrl: '', message: '', apiHttpCode: 0 };
    },

    // XEM PDF HÓA ĐƠN ĐIỀU CHỈNH (hàng bán trả lại) thực tế từ Viettel. Dùng chung
    // modal pdfPreview với phiếu bán; lấy theo return_ledger_id + số HĐ điều chỉnh.
    async previewAdjustmentPdf(item) {
      const returnLedgerId = Number(item?.return_ledger_id || item?.sale_ledger_id || 0);
      if (!returnLedgerId) return;

      this.pdfPreview = { show: true, isLoading: true, saleLedgerId: returnLedgerId, saleCode: item?.local_ledger_code || '', invoiceNo: item?.invoice_no || '', fileName: '', pdfDataUrl: '', message: 'Đang lấy PDF hóa đơn điều chỉnh từ Viettel...', apiHttpCode: 0 };

      try {
        const fd = new FormData();
        fd.append('action', 'tgs_viettel_pos_preview_adjustment_pdf');
        fd.append('return_ledger_id', String(returnLedgerId));
        fd.append('nonce', this.nonce);
        fd.append('blog_id', String(this.blogId || ''));

        const resp = await fetch(this.ajaxUrl, { method: 'POST', body: fd });
        const rawText = await resp.text();
        let result;
        try { result = JSON.parse(rawText); } catch (e) {
          throw new Error('Phản hồi không hợp lệ từ server: ' + rawText.slice(0, 120));
        }
        if (!result?.success) throw new Error(result?.data?.message || 'Không lấy được PDF điều chỉnh.');

        const d = result?.data || {};
        const base64 = String(d?.file_bytes_base64 || '');
        if (!base64) throw new Error('Server không trả về dữ liệu PDF.');

        this.pdfPreview = {
          show: true, isLoading: false, saleLedgerId: returnLedgerId, saleCode: item?.local_ledger_code || '',
          invoiceNo: d.invoice_no || item?.invoice_no || '',
          fileName: d.file_name || 'hoa-don-dieu-chinh.pdf',
          pdfDataUrl: 'data:application/pdf;base64,' + base64,
          message: d.message || 'Đã lấy PDF hóa đơn điều chỉnh.',
          apiHttpCode: 0,
        };
      } catch (err) {
        this.pdfPreview = { ...this.pdfPreview, show: true, isLoading: false, pdfDataUrl: '', message: err.message || 'Không thể lấy PDF điều chỉnh.' };
        this.showToast('error', err.message || 'Không thể lấy PDF điều chỉnh.');
      }
    },
  };
}
