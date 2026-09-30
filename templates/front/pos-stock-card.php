<?php
/**
 * POS — Thẻ kho chi tiết (Stock Card)
 * Soi 1 mã hàng: lịch sử nhập/xuất từng phiếu + tồn lũy kế; click 1 dòng -> modal review phiếu cha.
 * Dữ liệu 100% BTsoft (local_ledger_item) qua TGS_POS_BCTK_Sales_Service::stock_card / doc_detail.
 */
if (!defined('ABSPATH')) {
    exit;
}

$nonce = wp_create_nonce('tmd_pos_nonce');
$prefill_sku = isset($_GET['sku']) ? sanitize_text_field(wp_unslash($_GET['sku'])) : '';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Thẻ kho chi tiết', 'stock_card');
?>

<main id="pos-stock-card-report" class="pos-page-shell pos-ui-normalized pos-report-layout pos-report-page pos-report-compact px-2 py-2">
    <div class="pos-report-workspace">
        <aside class="pos-page-card pos-filter-panel" data-report-region="filters">
            <div class="pos-report-sidebar-title pos-report-filter-heading">
                <span>Tiêu chí tìm kiếm</span>
                <button type="button" data-report-sidebar-toggle aria-expanded="true" title="Thu gọn tiêu chí tìm kiếm">&#8249;</button>
            </div>
            <div class="pos-filter-grid">
                <div class="pos-filter-label pos-report-full-field relative">
                    <span class="pos-filter-label-text">Mã hàng</span>
                    <input id="sc-search" type="text" autocomplete="off" placeholder="Nhập mã hàng hoặc tên sản phẩm..."
                           class="pos-filter-input" value="<?php echo esc_attr($prefill_sku); ?>">
                    <div id="sc-search-results" class="absolute z-20 mt-1 hidden max-h-72 w-full overflow-auto rounded-lg border border-slate-200 bg-white shadow-lg"></div>
                </div>
                <label class="pos-filter-label">
                    <span class="pos-filter-label-text">Từ ngày</span>
                    <input id="sc-from" type="date" class="pos-filter-input">
                </label>
                <label class="pos-filter-label">
                    <span class="pos-filter-label-text">Đến ngày</span>
                    <input id="sc-to" type="date" class="pos-filter-input">
                </label>
                <button id="sc-filter" type="button" class="pos-btn pos-btn-primary" data-report-action="apply" data-action-role="primary">Lọc</button>
                <button id="sc-today" type="button" class="pos-btn pos-btn-secondary pos-today-btn" data-report-action="preset" data-action-role="preset">Hôm nay</button>
                <span id="sc-selected" class="pos-report-full-field pos-stock-card-selected"></span>
            </div>
            <div class="pos-report-sidebar-actions pos-report-actions" data-report-region="actions">
                <div class="pos-table-tools" data-action-role="export" data-pos-excel-tools="1" data-table-id="sc-table" data-export-filename="the-kho-chi-tiet">
                    <button type="button" class="pos-btn pos-btn-sm pos-btn-primary pos-excel-export-btn" data-report-action="export" data-action-role="export">Xuất Excel</button>
                </div>
                <button id="sc-refresh" type="button" class="pos-btn pos-btn-sm pos-btn-secondary" data-report-action="refresh" data-action-role="utility">Làm mới</button>
            </div>
        </aside>

        <div class="pos-operation-main">
            <!-- Header thống kê (open/closed như HTsoft) -->
            <section id="sc-stats" class="pos-page-card pos-stock-card-stats hidden flex-wrap items-center gap-4 text-sm" data-report-region="summary">
                <div><span class="text-gray-500">Mã hàng:</span> <b id="sc-st-sku"></b></div>
                <div><span class="text-gray-500">Tên:</span> <b id="sc-st-name"></b></div>
                <div><span class="text-gray-500">ĐVT:</span> <b id="sc-st-unit"></b></div>
                <div class="ml-auto"><span class="text-gray-500">Tồn đầu kỳ:</span> <b id="sc-st-open" class="text-slate-700"></b></div>
                <div><span class="text-gray-500">Tồn cuối kỳ:</span> <b id="sc-st-close" class="text-blue-700"></b></div>
            </section>

            <!-- Bảng giao dịch -->
            <section class="pos-page-card pos-report-table-card pos-stock-card-table-card">
                <div class="pos-table-scroll-frame">
            <table class="pos-table pos-smart-grid w-full text-sm" id="sc-table" data-pos-smart-grid="1" data-smart-grid-stt="false" data-grid-schema="stock-card-compact-1">
                <thead>
                    <tr class="border-b border-slate-200 text-left text-gray-600">
                        <th class="py-2 pr-2" data-grid-key="stt" data-type="number">STT</th>
                        <th class="py-2 pr-2" data-grid-key="date" data-type="date">Ngày</th>
                        <th class="py-2 pr-2" data-grid-key="document">Phiếu</th>
                        <th class="py-2 pr-2" data-grid-key="description" data-grid-grow="1">Diễn giải</th>
                        <th class="py-2 pr-2 text-right" data-grid-key="in" data-type="number">Nhập</th>
                        <th class="py-2 pr-2 text-right" data-grid-key="out" data-type="number">Xuất</th>
                        <th class="py-2 pr-2 text-right" data-grid-key="price" data-type="money">ĐG CB</th>
                        <th class="py-2 pr-2 text-right" data-grid-key="balance" data-type="number">Tồn lũy kế</th>
                    </tr>
                </thead>
                <tbody id="sc-body">
                    <tr><td colspan="8" class="py-6 text-center text-gray-400">Chọn mã hàng và bấm Lọc để xem lịch sử.</td></tr>
                </tbody>
            </table>
                </div>
            </section>
        </div>
    </div>
</main>

<!-- Modal review phiếu cha -->
<div id="sc-doc-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
    <div class="max-h-[85vh] w-full max-w-2xl overflow-auto rounded-xl bg-white shadow-xl">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3">
            <h3 class="text-base font-semibold" id="sc-doc-title">Chi tiết phiếu</h3>
            <button type="button" class="text-gray-400 hover:text-gray-700" data-sc-close="1">✕</button>
        </div>
        <div class="px-5 py-4" id="sc-doc-body">
            <div class="py-6 text-center text-gray-400">Đang tải...</div>
        </div>
    </div>
</div>

<script>
(function () {
    const scNonce = <?php echo wp_json_encode($nonce); ?>;
    const scAjax = <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>;
    const scPrefill = <?php echo wp_json_encode($prefill_sku); ?>;
    let scSku = '';
    let scSearchTimer = null;

    function scEsc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, (m) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
    }
    function scNum(v) { return Number(v || 0).toLocaleString('vi-VN'); }
    function scDateTime(s) {
        s = String(s || '');
        const m = s.match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
        return m ? `${m[3]}/${m[2]}/${m[1]} ${m[4]}:${m[5]}` : s;
    }
    function scToday() { const d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }

    async function scPost(action, extra) {
        const fd = new FormData();
        fd.append('action', action);
        fd.append('nonce', scNonce);
        Object.keys(extra || {}).forEach((k) => fd.append(k, extra[k]));
        const res = await fetch(scAjax, { method: 'POST', body: fd, credentials: 'same-origin' });
        return res.json();
    }

    // ── Tìm mã hàng (endpoint riêng của thẻ kho: KHÔNG giới hạn vật tư/bán lẻ) ──
    async function scSearch(q) {
        const json = await scPost('tgs_pos_stock_card_search', { query: q, limit: '15' });
        return (json && json.success && Array.isArray(json.data?.rows)) ? json.data.rows : [];
    }
    function scRenderSearch(rows) {
        const box = document.getElementById('sc-search-results');
        if (!rows.length) { box.innerHTML = '<div class="px-3 py-2 text-sm text-gray-500">Không tìm thấy sản phẩm.</div>'; box.classList.remove('hidden'); return; }
        box.innerHTML = rows.map((r) => `<button type="button" class="sc-pick block w-full border-b border-slate-100 px-3 py-2 text-left last:border-0 hover:bg-gray-50" data-sku="${scEsc(r.sku)}" data-name="${scEsc(r.name)}">
            <div class="text-sm font-medium text-gray-800">${scEsc(r.name)}</div>
            <div class="text-xs text-gray-500">Mã: ${scEsc(r.sku)} · ĐVT: ${scEsc(r.unit || '-')} · Tồn: ${scNum(r.qty)}</div>
        </button>`).join('');
        box.classList.remove('hidden');
    }

    function scPickSku(sku, name) {
        scSku = sku;
        document.getElementById('sc-search').value = name ? (sku + ' - ' + name) : sku;
        document.getElementById('sc-search-results').classList.add('hidden');
        document.getElementById('sc-selected').textContent = 'Đã chọn: ' + sku;
        scLoad();
    }

    // ── Tải thẻ kho ──
    async function scLoad() {
        if (!scSku) { return; }
        const from = document.getElementById('sc-from').value;
        const to = document.getElementById('sc-to').value;
        const body = document.getElementById('sc-body');
        body.innerHTML = '<tr><td colspan="8" class="py-6 text-center text-gray-400">Đang tải...</td></tr>';
        let json;
        try {
            json = await scPost('tgs_pos_stock_card_report', { sku: scSku, from, to });
        } catch (e) {
            body.innerHTML = '<tr><td colspan="8" class="py-6 text-center text-red-500">Lỗi tải dữ liệu.</td></tr>';
            return;
        }
        if (!json || !json.success) {
            body.innerHTML = `<tr><td colspan="8" class="py-6 text-center text-red-500">${scEsc(json?.data?.message || 'Không tải được thẻ kho.')}</td></tr>`;
            return;
        }
        const d = json.data || {};
        const p = d.product || {};
        document.getElementById('sc-stats').classList.remove('hidden');
        document.getElementById('sc-stats').classList.add('flex');
        document.getElementById('sc-st-sku').textContent = p.sku || scSku;
        document.getElementById('sc-st-name').textContent = p.ten || '';
        document.getElementById('sc-st-unit').textContent = p.dvt || '';
        document.getElementById('sc-st-open').textContent = scNum(d.ton_dau);
        document.getElementById('sc-st-close').textContent = scNum(d.ton_cuoi);

        const rows = Array.isArray(d.rows) ? d.rows : [];
        if (!rows.length) {
            body.innerHTML = '<tr><td colspan="8" class="py-6 text-center text-gray-400">Không có giao dịch trong kỳ.</td></tr>';
            return;
        }
        const openRow = `<tr class="bg-slate-50 text-gray-500"><td class="py-2 pr-2"></td><td class="py-2 pr-2" colspan="6"><i>Tồn đầu kỳ</i></td><td class="py-2 pr-2 text-right font-semibold">${scNum(d.ton_dau)}</td></tr>`;
        body.innerHTML = openRow + rows.map((r, i) => `
            <tr class="sc-row cursor-pointer border-b border-slate-100 hover:bg-blue-50" data-ledger="${Number(r.phieu_id) || 0}">
                <td class="py-2 pr-2 text-gray-500">${i + 1}</td>
                <td class="py-2 pr-2 whitespace-nowrap">${scEsc(scDateTime(r.ngay))}</td>
                <td class="py-2 pr-2 font-medium text-blue-700">${scEsc(r.phieu || '')}</td>
                <td class="py-2 pr-2">${scEsc(r.dien_giai || '')}</td>
                <td class="py-2 pr-2 text-right text-emerald-700">${Number(r.nhap) > 0 ? scNum(r.nhap) : ''}</td>
                <td class="py-2 pr-2 text-right text-red-600">${Number(r.xuat) > 0 ? scNum(r.xuat) : ''}</td>
                <td class="py-2 pr-2 text-right">${Number(r.don_gia) > 0 ? scNum(r.don_gia) : ''}</td>
                <td class="py-2 pr-2 text-right font-semibold">${scNum(r.ton_luy_ke)}</td>
            </tr>`).join('');
    }

    // ── Modal review phiếu ──
    async function scOpenDoc(ledgerId) {
        if (!ledgerId) { return; }
        const modal = document.getElementById('sc-doc-modal');
        const bodyEl = document.getElementById('sc-doc-body');
        modal.classList.remove('hidden'); modal.classList.add('flex');
        bodyEl.innerHTML = '<div class="py-6 text-center text-gray-400">Đang tải...</div>';
        const json = await scPost('tgs_pos_stock_card_doc', { ledger_id: ledgerId });
        if (!json || !json.success) {
            bodyEl.innerHTML = `<div class="py-6 text-center text-red-500">${scEsc(json?.data?.message || 'Không tải được phiếu.')}</div>`;
            return;
        }
        const d = json.data || {};
        document.getElementById('sc-doc-title').textContent = 'Phiếu ' + (d.code || '');
        const kh = d.khach || {};
        const khLine = (kh.ten || kh.ma) ? `<div><span class="text-gray-500">Khách:</span> ${scEsc(kh.ten || '')} ${kh.ma ? '(' + scEsc(kh.ma) + ')' : ''} ${kh.dt ? '· ' + scEsc(kh.dt) : ''}</div>` : '';
        const src = d.code_source ? `<div><span class="text-gray-500">Mã HTsoft:</span> <b>${scEsc(d.code_source)}</b></div>` : '';
        const note = d.note ? `<div><span class="text-gray-500">Ghi chú:</span> ${scEsc(d.note)}</div>` : '';
        const items = Array.isArray(d.items) ? d.items : [];
        const itemsHtml = items.map((it, i) => `<tr class="border-b border-slate-100">
            <td class="py-1.5 pr-2 text-gray-500">${i + 1}</td>
            <td class="py-1.5 pr-2">${scEsc(it.sku)}</td>
            <td class="py-1.5 pr-2">${scEsc(it.ten || '')}</td>
            <td class="py-1.5 pr-2 text-right">${scNum(it.qty)}</td>
            <td class="py-1.5 pr-2">${scEsc(it.dvt || '')}</td>
            <td class="py-1.5 pr-2 text-right">${Number(it.price) > 0 ? scNum(it.price) : ''}</td>
        </tr>`).join('');
        bodyEl.innerHTML = `
            <div class="space-y-1 text-sm">
                <div><span class="text-gray-500">Loại phiếu:</span> <b>${scEsc(d.type_label || '')}</b></div>
                <div><span class="text-gray-500">Ngày:</span> ${scEsc(scDateTime(d.ngay))}</div>
                ${khLine}${src}${note}
            </div>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-sm"><thead><tr class="border-b border-slate-200 text-left text-gray-600">
                    <th class="py-1.5 pr-2">STT</th><th class="py-1.5 pr-2">Mã hàng</th><th class="py-1.5 pr-2">Tên hàng</th>
                    <th class="py-1.5 pr-2 text-right">SL</th><th class="py-1.5 pr-2">ĐVT CB</th><th class="py-1.5 pr-2 text-right">ĐG CB</th>
                </tr></thead><tbody>${itemsHtml || '<tr><td colspan="6" class="py-3 text-center text-gray-400">Không có dòng hàng.</td></tr>'}</tbody></table>
            </div>`;
    }
    function scCloseDoc() {
        const modal = document.getElementById('sc-doc-modal');
        modal.classList.add('hidden'); modal.classList.remove('flex');
    }

    // ── Events ──
    document.getElementById('sc-search').addEventListener('input', function () {
        const q = (this.value || '').trim();
        clearTimeout(scSearchTimer);
        if (q.length < 1) { document.getElementById('sc-search-results').classList.add('hidden'); return; }
        scSearchTimer = setTimeout(async () => {
            try { scRenderSearch(await scSearch(q)); } catch (e) { /* im lặng */ }
        }, 250);
    });
    document.addEventListener('click', function (e) {
        const pick = e.target.closest('.sc-pick');
        if (pick) { e.preventDefault(); scPickSku(pick.getAttribute('data-sku'), pick.getAttribute('data-name')); return; }
        const row = e.target.closest('.sc-row');
        if (row) { scOpenDoc(Number(row.getAttribute('data-ledger')) || 0); return; }
        if (e.target.closest('[data-sc-close="1"]')) { scCloseDoc(); return; }
        const box = document.getElementById('sc-search-results');
        const input = document.getElementById('sc-search');
        if (box && input && !box.contains(e.target) && e.target !== input) { box.classList.add('hidden'); }
    });
    document.getElementById('sc-filter').addEventListener('click', scLoad);
    document.getElementById('sc-refresh').addEventListener('click', scLoad);
    document.getElementById('sc-today').addEventListener('click', function () {
        const t = scToday();
        document.getElementById('sc-from').value = t;
        document.getElementById('sc-to').value = t;
        scLoad();
    });

    // Khởi tạo: mặc định hôm nay; nếu có ?sku= (drill-down) -> chọn sẵn + tải.
    document.getElementById('sc-from').value = scToday();
    document.getElementById('sc-to').value = scToday();
    if (scPrefill) { scPickSku(scPrefill, ''); }
})();
</script>

<?php tgs_pos_layout_footer(); ?>
