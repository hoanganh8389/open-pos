(function ($) {
    'use strict';

    var $wrap = $('#pos-vtb-transactions');
    if (!$wrap.length) return;

    var $from  = $('#pos-vtb-from');
    var $to    = $('#pos-vtb-to');
    var $size  = $('#pos-vtb-size');
    var $page  = $('#pos-vtb-page');
    var $btn   = $('#pos-vtb-search');
    var $refresh = $('#pos-vtb-refresh');
    var $body  = $('#pos-vtb-body');
    var $foot  = $('#pos-vtb-foot');
    var $sum   = $('#pos-vtb-summary');
    var $nav   = $('#pos-vtb-pagination');

    // Trình duyệt có thể tự khôi phục giá trị select của lần tải trước.
    // Màn báo cáo này luôn mở mới với mặc định 50 dòng.
    $size.val('50');

    var cfg;
    try { cfg = JSON.parse(document.getElementById('pos-vtb-config').textContent || '{}'); }
    catch (e) { cfg = {}; }

    function escapeHtml(s) {
        if (s == null) return '';
        return String(s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function formatAmount(raw) {
        var n = parseInt(raw, 10);
        if (isNaN(n) || n <= 0) return escapeHtml(raw);
        return n.toLocaleString('vi-VN');
    }

    function isoToApi(s) {
        if (!s) return '';
        var m = String(s).match(/^(\d{4})-(\d{2})-(\d{2})$/);
        return m ? (m[3] + '/' + m[2] + '/' + m[1]) : s;
    }

    function statusBadge(s) {
        var code = String(s || '').trim();
        var label = code;
        var klass = 'pos-vtb-badge';
        var title = '';
        // VietinBank: "00" = thành công, mã khác = thất bại
        if (code === '00') {
            klass += ' pos-vtb-badge-ok';
            label = 'Thành công';
        } else if (code !== '') {
            klass += ' pos-vtb-badge-err';
            title = 'Mã lỗi: ' + code;
        }
        var titleAttr = title ? ' title="' + escapeHtml(title) + '"' : '';
        return '<span class="' + klass + '"' + titleAttr
             + ' data-code="' + escapeHtml(code) + '">'
             + escapeHtml(label) + '</span>';
    }

    function renderTotalsFooter(rows) {
        if (!rows.length) {
            $foot.html('');
            return;
        }
        var total = rows.reduce(function(s, r) {
            var n = parseInt(r.amount, 10);
            return s + (isNaN(n) ? 0 : n);
        }, 0);
        var headers = Array.prototype.slice.call(document.querySelectorAll('#pos-vtb-table thead tr:first-child th'));
        // File grid được nạp defer, còn AJAX có thể trả về trước lúc Smart Grid
        // kịp thêm STT. Chừa sẵn ô STT để footer luôn đúng vị trí ở cả hai lúc.
        if (!headers.length || headers[0].getAttribute('data-grid-generated-stt') !== '1') {
            headers.unshift(null);
        }
        var cells = headers.map(function (header) {
            var key = header ? (header.getAttribute('data-column-key') || '') : '';
            var isStt = !header || header.getAttribute('data-grid-generated-stt') === '1';
            var columnKey = key || (isStt ? 'stt-0' : '');
            var classes = 'px-2 py-2';
            var value = '';

            // Smart Grid chỉ được phép tính STT. Những cột khác (đặc biệt
            // mã/nội dung giao dịch) luôn là text và không có tổng ở footer.
            if (isStt) {
                classes += ' text-right text-slate-700';
                value = rows.length.toLocaleString('vi-VN');
            } else if (key === 'amount') {
                classes += ' text-right text-emerald-700';
                value = total.toLocaleString('vi-VN') + ' ₫';
            }

            return '<td class="' + classes + '" data-column-key="' + escapeHtml(columnKey)
                 + '" data-grid-total="false">' + value + '</td>';
        });
        $foot.html('<tr>' + cells.join('') + '</tr>');
    }

    function rowHtml(t) {
        var txnId = String(t.id || '');
        var url   = 'https://map.vietinbank.vn/trx-mgmt/ma/transaction-management/payment-transactions/' + encodeURIComponent(txnId);
        return '<tr>' +
            '<td class="px-2 py-1">' + escapeHtml(t.tranTime || '') + '</td>' +
            '<td class="px-2 py-1 text-right">' + formatAmount(t.amount) + '</td>' +
            '<td class="px-2 py-1 font-mono text-xs">' + escapeHtml(t.transactionNumber || '') + '</td>' +
            '<td class="px-2 py-1">' + escapeHtml(t.reqCardName || '') + '</td>' +
            '<td class="px-2 py-1">' + escapeHtml(t.reqCardNo || '') + '</td>' +
            '<td class="px-2 py-1 font-mono text-xs">' + escapeHtml(t.virtualAccount || '') + '</td>' +
            '<td class="px-2 py-1">' + escapeHtml(t.branchInfoName || '') + '</td>' +
            '<td class="px-2 py-1">' + escapeHtml(t.terminalInfoName || '') + '</td>' +
            '<td class="px-2 py-1">' + escapeHtml(t.methodInfoName || '') + '</td>' +
            '<td class="px-2 py-1" title="' + escapeHtml(t.transactionDescription || '') + '">' +
                '<div class="pos-vtb-desc">' + escapeHtml(t.transactionDescription || '') + '</div>' +
            '</td>' +
            '<td class="px-2 py-1 text-center">' + statusBadge(t.status) + '</td>' +
            '<td class="px-2 py-1 text-center">' +
                '<a href="' + escapeHtml(url) + '" target="_blank" rel="noopener" class="pos-link">Chi tiết</a>' +
            '</td>' +
        '</tr>';
    }

    function renderRows(rows) {
        if (!rows.length) {
            $body.html('<tr><td colspan="12" class="px-3 py-8 text-center text-slate-500">Không có giao dịch nào trong khoảng này.</td></tr>');
            return;
        }
        $body.html(rows.map(rowHtml).join(''));
    }

    function paginationHtml(current, total, size) {
        if (!total || total <= 0) return '';
        var pages = Math.max(1, Math.ceil(total / size));
        if (pages <= 1) return '';

        function btn(label, p, opts) {
            opts = opts || {};
            var cls = 'pos-btn pos-btn-sm pos-vtb-page-btn' + (opts.active ? ' pos-btn-primary' : '') + (opts.disabled ? ' pos-vtb-disabled' : '');
            var attrs = ' data-page="' + p + '"';
            if (opts.disabled) attrs += ' aria-disabled="true" tabindex="-1"';
            return '<button type="button" class="' + cls + '"' + attrs + '>' + label + '</button>';
        }

        var windowSize = 5;
        var half = Math.floor(windowSize / 2);
        var winStart = Math.max(1, current + 1 - half);
        var winEnd   = Math.min(pages - 1, winStart + windowSize - 1);
        winStart = Math.max(1, winEnd - windowSize + 1);

        var html = '<div class="pos-vtb-pagination-inner">';
        html += btn('«', 0, { disabled: current === 0 });
        html += btn('‹', current - 1, { disabled: current === 0 });
        if (winStart > 1) {
            html += btn('1', 0);
            if (winStart > 2) html += '<span class="pos-vtb-ellipsis">…</span>';
        }
        for (var p = winStart; p <= winEnd; p++) {
            html += btn(String(p), p - 1, { active: (p - 1) === current });
        }
        if (winEnd < pages - 1) {
            if (winEnd < pages - 2) html += '<span class="pos-vtb-ellipsis">…</span>';
            html += btn(String(pages), pages - 1);
        }
        html += btn('›', current + 1, { disabled: current >= pages - 1 });
        html += btn('»', pages - 1, { disabled: current >= pages - 1 });
        html += '</div>';
        return html;
    }

    function renderPagination(current, total, size) {
        var html = paginationHtml(current, total, size);
        $nav.html(html).prop('hidden', html === '');
    }

    function load() {
        var startVal = $from.val();
        var endVal   = $to.val();
        if (startVal && endVal && startVal > endVal) {
            $sum.html('<span class="pos-vtb-error">"Từ ngày" phải nhỏ hơn hoặc bằng "Đến ngày".</span>');
            return;
        }

        $wrap.attr('aria-busy', 'true');
        $sum.text('Đang tải danh sách giao dịch...');
        $btn.prop('disabled', true).data('old', $btn.text()).text('Đang tải…');
        $refresh.prop('disabled', true);

        $.post(cfg.ajaxUrl || (window.ajaxurl || ''), {
            action:     'tgs_pos_vtb_list_transactions',
            nonce:      cfg.nonce || '',
            start_date: isoToApi(startVal),
            end_date:   isoToApi(endVal),
            page:       parseInt($page.val(), 10) || 0,
            size:       parseInt($size.val(), 10) || 50,
        })
        .done(function (resp) {
            if (!resp || !resp.success) {
                var msg = (resp && resp.data && resp.data.message) || 'Lỗi không xác định.';
                $sum.html('<span class="pos-vtb-error">' + escapeHtml(msg) + '</span>');
                renderRows([]);
                renderTotalsFooter([]);
                renderPagination(0, 0, parseInt($size.val(), 10) || 50);
                return;
            }
            var d = resp.data || {};
            var rows = Array.isArray(d.rows) ? d.rows : [];
            var total = d.total || rows.length;
            var size = d.size || (parseInt($size.val(), 10) || 50);
            var current = d.page || 0;
            var pages = Math.max(1, Math.ceil(total / size));
            var pageLabel = (current + 1) + ' / ' + pages;
            $sum.html('Tổng: <strong>' + total + '</strong> giao dịch — Trang ' + pageLabel);
            renderPagination(current, total, size);
            renderRows(rows);
            renderTotalsFooter(rows);
        })
        .fail(function (xhr) {
            $sum.html('<span class="pos-vtb-error">HTTP ' + xhr.status + ' — không gọi được AJAX.</span>');
            renderRows([]);
            renderTotalsFooter([]);
            renderPagination(0, 0, parseInt($size.val(), 10) || 50);
        })
        .always(function () {
            $btn.prop('disabled', false).text($btn.data('old') || 'Tìm kiếm');
            $refresh.prop('disabled', false);
            $wrap.removeAttr('aria-busy');
        });
    }

    // Cross-constraint ngày
    $from.on('change', function() { $to.attr('min', $from.val() || ''); });
    $to.on('change',   function() { $from.attr('max', $to.val() || ''); });

    // Đổi size → reset page về 0
    $size.on('change', function() { $page.val(0); });

    // Click pagination button
    $nav.on('click', '.pos-vtb-page-btn', function() {
        if ($(this).hasClass('pos-vtb-disabled') || $(this).hasClass('pos-btn-primary')) return;
        var p = parseInt($(this).attr('data-page'), 10);
        if (isNaN(p) || p < 0) return;
        $page.val(p);
        load();
    });

    // Search button + Refresh button
    $btn.on('click', function() {
        $page.val(0);
        load();
    });
    $refresh.on('click', function() {
        $page.val(0);
        load();
    });

    // Trang báo cáo phải có dữ liệu ngay khi mở. Hai ngày mặc định đã được
    // server đặt bằng ngày hiện tại theo timezone WordPress.
    load();

})(jQuery);
