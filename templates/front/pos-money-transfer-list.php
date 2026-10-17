<?php
/**
 * DANH SÁCH CHUYỂN QUỸ (phiếu chuyển tiền giữa chi nhánh) — độc lập, không dùng HTsoft.
 * Dùng TGS_POS_Cash_Transfer_Service (bảng wp_global_cash_transfer). Chỉ hiện phiếu liên quan chi nhánh hiện tại
 * (gửi hoặc nhận, theo mã chi nhánh của site). Trạng thái "Kế toán đã xác nhận" đọc từ phần mềm kế toán.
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
$my_code = TGS_POS_Cash_Transfer_Service::current_branch_code();
$acc_ready = TGS_POS_Cash_Transfer_Service::accounting_ready();

tgs_pos_layout_header('Phiếu chuyển tiền', 'money_transfer');
?>

<div class="pos-page-shell flex-1 overflow-y-auto p-4">
    <div class="pos-page-topbar">
        <div class="pos-page-title-wrap">
            <h1 class="pos-page-title">Phiếu chuyển tiền</h1>
            <p class="text-sm text-slate-500 mt-0.5">Chỉ hiện phiếu của chi nhánh hiện tại (gửi hoặc nhận). Kế toán kiểm tra rồi xác nhận đã nhận tiền ở phần mềm kế toán; đã xác nhận thì không sửa được.</p>
        </div>
        <div class="pos-page-topbar-actions" style="display:flex;gap:8px;align-items:center;">
            <span id="ct-sync-note" class="text-sm text-slate-400"></span>
            <button type="button" id="ct-page-reload" class="pos-btn" style="border:1px solid #cbd5e1;background:#fff;color:#1e293b;">↻ Tải lại trang</button>
            <a href="<?php echo esc_url(home_url('pos-money-transfer-create')); ?>" class="pos-btn pos-btn-primary">+ Tạo phiếu mới</a>
        </div>
    </div>

    <?php if (!$my_code) : ?>
    <div class="rounded-xl border border-amber-300 bg-amber-50 text-amber-800 p-3 mb-3 text-sm">
        Site này chưa có mã chi nhánh (<b>wp_blogs.tgs_site_code</b>) nên đang hiện phiếu của mọi chi nhánh. Gán mã trùng mã chi nhánh bên phần mềm kế toán.
    </div>
    <?php endif; ?>
    <?php if (!$acc_ready) : ?>
    <div class="rounded-xl border border-amber-300 bg-amber-50 text-amber-800 p-3 mb-3 text-sm">
        Chưa nối phần mềm kế toán (Quản trị → Kế toán → Cổng kế toán → Cài đặt): chưa có danh mục chi nhánh, ngân hàng, lý do và chưa đọc được xác nhận của kế toán.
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
                        <th class="py-2 text-right" style="width:64px;white-space:nowrap;">Thao tác</th>
                    </tr>
                </thead>
                <tbody id="ct-list-body">
                    <?php if (empty($rows)) : ?>
                    <tr id="ct-list-empty"><td colspan="9" class="py-6 text-center text-gray-400">Chưa có phiếu chuyển tiền.</td></tr>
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
            <h2 style="font-size:18px;font-weight:700;color:#0f172a;margin:0;">Chi tiết phiếu chuyển tiền</h2>
            <button type="button" id="ct-modal-close" style="border:none;background:transparent;font-size:24px;line-height:1;color:#64748b;cursor:pointer;">&times;</button>
        </div>
        <div id="ct-modal-body"></div>
    </div>
</div>

<script>
(function () {
    const body = document.getElementById('ct-list-body');

    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c])); }

    // Bấm dòng = xem chi tiết
    body.addEventListener('click', function (e) {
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
        const done = r.approved_by || r.approved_date;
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
                ${fld('Trạng thái', r.status_label, done ? '#047857' : '#b45309')}
                ${fld('Nhân viên', r.nv_name)}
            </div>
            <div style="margin-top:14px;">${fld('Diễn giải', r.description)}</div>
            ${done ? `<div style="display:grid;grid-template-columns:repeat(2,1fr);gap:14px 20px;margin-top:14px;">${fld('Kế toán xác nhận', r.approved_by)}${fld('Ngày xác nhận', r.approved_date)}</div>` : ''}
        `;
        modal.style.display = 'flex';
    }

    document.getElementById('ct-page-reload').addEventListener('click', function () {
        window.location.reload();
    });
})();
</script>
<?php
tgs_pos_layout_footer();
