<?php
/**
 * DANH SÁCH CHUYỂN QUỸ (phiếu chuyển tiền giữa chi nhánh) — đồng bộ 2 chiều HTsoft.
 * Dùng TGS_POS_Cash_Transfer_Service (bảng wp_global_cash_transfer). Chỉ hiện phiếu
 * liên quan chi nhánh hiện tại (gửi hoặc nhận). Tự đồng bộ khi vào trang + nút đồng bộ lại.
 *
 * @package tgs_pos
 */
if (!defined('ABSPATH')) {
    exit;
}

$nonce = wp_create_nonce('tmd_pos_nonce');
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

if (!class_exists('TGS_POS_Cash_Transfer_Service')) {
    include_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-cash-transfer-service.php';
}

$total = 0;
$rows = TGS_POS_Cash_Transfer_Service::list_transfers([], 500, 0, $total);
$my_srid = TGS_POS_Cash_Transfer_Service::current_srid();

tgs_pos_layout_header('Chuyển quỹ', 'money_transfer');
?>

<div class="pos-page-shell flex-1 overflow-y-auto p-4">
    <div class="pos-page-topbar">
        <div class="pos-page-title-wrap">
            <h1 class="pos-page-title">Chuyển quỹ (phiếu chuyển tiền)</h1>
            <p class="text-sm text-slate-500 mt-0.5">Đồng bộ 2 chiều với HTsoft — chỉ hiện phiếu của chi nhánh hiện tại (gửi hoặc nhận).</p>
        </div>
        <div class="pos-page-topbar-actions" style="display:flex;gap:8px;align-items:center;">
            <span id="ct-sync-note" class="text-sm text-slate-400"></span>
            <button type="button" id="ct-page-reload" class="pos-btn" style="border:1px solid #cbd5e1;background:#fff;color:#1e293b;">↻ Tải lại trang</button>
            <button type="button" id="ct-resync-btn" class="pos-btn" style="border:1px solid #cbd5e1;background:#fff;color:#1e293b;">↻ Đồng bộ lại từ đầu</button>
            <a href="<?php echo esc_url(home_url('pos-money-transfer-create')); ?>" class="pos-btn pos-btn-primary">+ Tạo phiếu mới</a>
        </div>
    </div>

    <?php if (!$my_srid) : ?>
    <div class="rounded-xl border border-amber-300 bg-amber-50 text-amber-800 p-3 mb-3 text-sm">
        Site này chưa nối chi nhánh HTsoft (SRID) nên chưa đồng bộ được phiếu chuyển quỹ. Vào <b>Quản trị → nối chi nhánh</b> để cấu hình.
    </div>
    <?php endif; ?>

    <div class="pos-page-card rounded-2xl border border-slate-300 bg-white p-3 shadow-sm shadow-slate-200/70">
        <div class="overflow-x-auto">
            <table id="ct-list-table" class="min-w-full text-sm">
                <thead>
                    <tr class="border-b border-slate-200 text-left text-gray-700">
                        <th class="py-2 pr-3">Mã phiếu</th>
                        <th class="py-2 pr-3">Chi nhánh gửi</th>
                        <th class="py-2 pr-3">Chi nhánh nhận</th>
                        <th class="py-2 pr-3">NH gửi</th>
                        <th class="py-2 pr-3">NH nhận</th>
                        <th class="py-2 pr-3 text-right">Số tiền</th>
                        <th class="py-2 pr-3">Trạng thái</th>
                        <th class="py-2 pr-3">Ngày chuyển</th>
                        <th class="py-2 pr-3">Đẩy HTsoft</th>
                        <th class="py-2 text-right" style="width:64px;white-space:nowrap;">Thao tác</th>
                    </tr>
                </thead>
                <tbody id="ct-list-body">
                    <?php if (empty($rows)) : ?>
                    <tr id="ct-list-empty"><td colspan="10" class="py-6 text-center text-gray-400">Chưa có phiếu chuyển quỹ.</td></tr>
                    <?php else : ?>
                        <?php foreach ($rows as $r) : ?>
                        <tr class="border-b border-slate-100 ct-row hover:bg-slate-50" data-ct="<?php echo esc_attr(wp_json_encode($r)); ?>" style="cursor:pointer;">
                            <td class="py-2 pr-3 font-medium"><?php echo esc_html($r['ct_code']); ?></td>
                            <td class="py-2 pr-3"><?php echo esc_html($r['from_label']); ?></td>
                            <td class="py-2 pr-3"><?php echo esc_html($r['to_label']); ?></td>
                            <td class="py-2 pr-3 text-slate-500"><?php echo esc_html($r['from_bank_label']); ?></td>
                            <td class="py-2 pr-3 text-slate-500"><?php echo esc_html($r['to_bank_label']); ?></td>
                            <td class="py-2 pr-3 text-right font-semibold"><?php echo esc_html($r['amount_fmt']); ?></td>
                            <td class="py-2 pr-3"><span class="inline-block rounded-full px-2 py-0.5 text-xs <?php echo esc_attr($r['status_class']); ?>"><?php echo esc_html($r['status_label']); ?></span></td>
                            <td class="py-2 pr-3 text-slate-500"><?php echo esc_html($r['transfer_date']); ?></td>
                            <td class="py-2 pr-3">
                                <?php $ps = (string) ($r['push_status'] ?? ''); ?>
                                <?php if ($ps === 'error') : ?>
                                    <button type="button" class="ct-repush" data-id="<?php echo (int) $r['ct_id']; ?>" title="<?php echo esc_attr($r['push_error'] ?? ''); ?>" style="border:1px solid #fca5a5;background:#fef2f2;color:#b91c1c;font-size:12px;padding:2px 8px;border-radius:6px;">↻ Đẩy lại</button>
                                <?php elseif ($ps === 'pending') : ?>
                                    <button type="button" class="ct-repush" data-id="<?php echo (int) $r['ct_id']; ?>" title="Đẩy phiếu này lên HTsoft (Chờ duyệt)" style="border:1px solid #93c5fd;background:#eff6ff;color:#1d4ed8;font-size:12px;padding:2px 8px;border-radius:6px;">↑ Đẩy HTsoft</button>
                                <?php elseif ($ps === 'ok') : ?>
                                    <span class="text-emerald-600 text-xs">✓ đã đẩy</span>
                                <?php else : ?>
                                    <span class="text-slate-300 text-xs">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-2 text-right" style="width:64px;white-space:nowrap;">
                                <?php if (!empty($r['can_edit'])) : ?>
                                <a href="<?php echo esc_url(add_query_arg('edit_ct_id', (int) $r['ct_id'], home_url('pos-money-transfer-create'))); ?>" class="ct-edit" style="border:1px solid #93c5fd;background:#eff6ff;color:#1d4ed8;font-size:12px;padding:2px 8px;border-radius:6px;">Sửa</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="mt-2 text-xs text-slate-400" id="ct-count">Hiện <?php echo count($rows); ?> phiếu.</div>
    </div>
</div>

<!-- MODAL XEM CHI TIẾT PHIẾU (fill sẵn như form tạo, chỉ đọc) -->
<div id="ct-modal" style="display:none;position:fixed;inset:0;z-index:200;background:rgba(15,23,42,.45);align-items:flex-start;justify-content:center;padding:36px 16px;overflow:auto;">
    <div style="background:#fff;border-radius:14px;max-width:880px;width:100%;padding:20px 22px;box-shadow:0 24px 48px -12px rgba(15,23,42,.3);">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
            <h2 style="font-size:18px;font-weight:700;color:#0f172a;margin:0;">Chi tiết phiếu chuyển quỹ</h2>
            <button type="button" id="ct-modal-close" style="border:none;background:transparent;font-size:24px;line-height:1;color:#64748b;cursor:pointer;">&times;</button>
        </div>
        <div id="ct-modal-body"></div>
    </div>
</div>

<script>
(function () {
    const nonce = '<?php echo esc_js($nonce); ?>';
    const ajaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
    const note = document.getElementById('ct-sync-note');
    const editUrl = '<?php echo esc_js(home_url('pos-money-transfer-create')); ?>';
    const body = document.getElementById('ct-list-body');
    const countEl = document.getElementById('ct-count');

    function money(v) { return Number(v || 0).toLocaleString('vi-VN') + 'đ'; }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c])); }
    function pushCell(r) {
        const ps = String(r.push_status || '');
        if (ps === 'error') return `<button type="button" class="ct-repush" data-id="${r.ct_id}" title="${esc(r.push_error)}" style="border:1px solid #fca5a5;background:#fef2f2;color:#b91c1c;font-size:12px;padding:2px 8px;border-radius:6px;">↻ Đẩy lại</button>`;
        if (ps === 'pending') return `<button type="button" class="ct-repush" data-id="${r.ct_id}" title="Đẩy phiếu này lên HTsoft (Chờ duyệt)" style="border:1px solid #93c5fd;background:#eff6ff;color:#1d4ed8;font-size:12px;padding:2px 8px;border-radius:6px;">↑ Đẩy HTsoft</button>`;
        if (ps === 'ok') return '<span class="text-emerald-600 text-xs">✓ đã đẩy</span>';
        return '<span class="text-slate-300 text-xs">—</span>';
    }
    function editCell(r) {
        if (!r.can_edit) return '';
        return `<a href="${editUrl}?edit_ct_id=${encodeURIComponent(r.ct_id)}" class="ct-edit" style="border:1px solid #93c5fd;background:#eff6ff;color:#1d4ed8;font-size:12px;padding:2px 8px;border-radius:6px;">Sửa</a>`;
    }

    async function post(action, extra) {
        const fd = new FormData();
        fd.append('action', action);
        fd.append('nonce', nonce);
        for (const k in (extra || {})) fd.append(k, extra[k]);
        const res = await fetch(ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
        return res.json();
    }

    function render(rows) {
        if (!rows || !rows.length) {
            body.innerHTML = '<tr><td colspan="10" class="py-6 text-center text-gray-400">Chưa có phiếu chuyển quỹ.</td></tr>';
            countEl.textContent = 'Hiện 0 phiếu.';
            return;
        }
        body.innerHTML = rows.map(r => `
            <tr class="border-b border-slate-100 ct-row hover:bg-slate-50" data-ct="${esc(JSON.stringify(r))}" style="cursor:pointer;">
                <td class="py-2 pr-3 font-medium">${esc(r.ct_code)}</td>
                <td class="py-2 pr-3">${esc(r.from_label)}</td>
                <td class="py-2 pr-3">${esc(r.to_label)}</td>
                <td class="py-2 pr-3 text-slate-500">${esc(r.from_bank_label)}</td>
                <td class="py-2 pr-3 text-slate-500">${esc(r.to_bank_label)}</td>
                <td class="py-2 pr-3 text-right font-semibold">${esc(r.amount_fmt)}</td>
                <td class="py-2 pr-3"><span class="inline-block rounded-full px-2 py-0.5 text-xs ${esc(r.status_class)}">${esc(r.status_label)}</span></td>
                <td class="py-2 pr-3 text-slate-500">${esc(r.transfer_date)}</td>
                <td class="py-2 pr-3">${pushCell(r)}</td>
                <td class="py-2 text-right" style="width:64px;white-space:nowrap;">${editCell(r)}</td>
            </tr>`).join('');
        countEl.textContent = 'Hiện ' + rows.length + ' phiếu.';
    }

    async function reload() {
        const r = await post('tgs_pos_ct_list', {});
        if (r && r.success) render(r.data.rows);
    }

    async function resync() {
        note.textContent = 'Đang đồng bộ từ HTsoft...';
        try {
            const r = await post('tgs_pos_ct_resync', {});
            if (r && r.success) {
                note.textContent = r.data.message || 'Đã đồng bộ.';
                await reload();
            } else {
                note.textContent = (r && r.data && r.data.message) ? r.data.message : 'Đồng bộ thất bại.';
            }
        } catch (e) {
            note.textContent = 'Lỗi mạng khi đồng bộ.';
        }
        setTimeout(() => { note.textContent = ''; }, 6000);
    }

    // Bấm dòng = xem chi tiết; bấm nút đẩy = đẩy (không mở modal)
    body.addEventListener('click', async function (e) {
        const btn = e.target.closest('.ct-repush');
        if (btn) {
            e.stopPropagation();
            btn.disabled = true; btn.textContent = 'Đang đẩy...';
            try {
                const r = await post('tgs_pos_ct_repush', { ct_id: btn.dataset.id });
                note.textContent = (r && r.data && r.data.message) ? r.data.message : (r && r.success ? 'Đã đẩy.' : 'Đẩy thất bại.');
                await reload();
            } catch (err) {
                note.textContent = 'Lỗi mạng khi đẩy.';
                btn.disabled = false;
            }
            setTimeout(() => { note.textContent = ''; }, 8000);
            return;
        }
        if (e.target.closest('.ct-edit')) {
            e.stopPropagation();
            return;
        }
        const row = e.target.closest('.ct-row');
        if (row && row.dataset.ct) {
            try { openModal(JSON.parse(row.dataset.ct)); } catch (_) {}
        }
    });

    // ---- Modal chi tiết ----
    const modal = document.getElementById('ct-modal');
    const modalBody = document.getElementById('ct-modal-body');
    function closeModal() { modal.style.display = 'none'; }
    document.getElementById('ct-modal-close').addEventListener('click', closeModal);
    modal.addEventListener('click', e => { if (e.target === modal) closeModal(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closeModal(); });

    function fld(label, val, accent) {
        return `<div><div style="font-size:11px;text-transform:uppercase;letter-spacing:.03em;color:#94a3b8;margin-bottom:2px;">${esc(label)}</div>
            <div style="font-size:14px;color:${accent || '#0f172a'};font-weight:500;">${esc(val || '—')}</div></div>`;
    }
    function openModal(r) {
        const pushLabel = ({ ok: '✓ đã đẩy HTsoft', error: '✗ đẩy lỗi', pending: 'chưa đẩy' })[r.push_status] || '—';
        modalBody.innerHTML = `
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px 20px;">
                <div style="border:1px solid #e5e7eb;border-radius:12px;padding:12px;">
                    <div style="font-size:11px;font-weight:800;letter-spacing:.045em;text-transform:uppercase;color:#1d4ed8;margin-bottom:8px;">Chuyển từ (chi nhánh gửi)</div>
                    <div style="display:flex;flex-direction:column;gap:10px;">
                        ${fld('Chi nhánh gửi', r.from_label)}
                        ${fld('Ngân hàng gửi (rút)', r.from_bank_label)}
                    </div>
                </div>
                <div style="border:1px solid #e5e7eb;border-radius:12px;padding:12px;">
                    <div style="font-size:11px;font-weight:800;letter-spacing:.045em;text-transform:uppercase;color:#047857;margin-bottom:8px;">Chuyển đến (chi nhánh nhận)</div>
                    <div style="display:flex;flex-direction:column;gap:10px;">
                        ${fld('Chi nhánh nhận', r.to_label)}
                        ${fld('Ngân hàng nhận (nộp)', r.to_bank_label)}
                    </div>
                </div>
            </div>
            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:14px 20px;margin-top:14px;">
                ${fld('Số tiền (VND)', r.amount_fmt, '#b91c1c')}
                ${fld('Ngày chuyển', r.transfer_date)}
                ${fld('Ca làm việc', r.shift_code)}
                ${fld('Lý do (chi)', r.reason_code)}
                ${fld('Lý do thu', r.recv_reason_code)}
                ${fld('Số phiếu', r.ct_code)}
                ${fld('Trạng thái', r.status_label, r.status === '1' || r.status === 1 ? '#047857' : '#b45309')}
                ${fld('Đẩy HTsoft', pushLabel)}
                ${fld('Nhân viên', r.nv_name)}
            </div>
            <div style="margin-top:14px;">${fld('Diễn giải', r.description)}</div>
            ${(r.approved_by || r.approved_date) ? `<div style="display:grid;grid-template-columns:repeat(2,1fr);gap:14px 20px;margin-top:14px;">${fld('Duyệt bởi', r.approved_by)}${fld('Ngày duyệt', r.approved_date)}</div>` : ''}
        `;
        modal.style.display = 'flex';
    }

    document.getElementById('ct-page-reload').addEventListener('click', function () {
        window.location.reload();
    });
    document.getElementById('ct-resync-btn').addEventListener('click', resync);
    // Tự đồng bộ khi vào trang (chỉ quét chi nhánh hiện tại)
    <?php if ($my_srid) : ?>resync();<?php endif; ?>
})();
</script>
<?php
tgs_pos_layout_footer();
