<?php
/**
 * TẠO PHIẾU CHUYỂN QUỸ (chuyển tiền giữa chi nhánh) — độc lập, không dùng HTsoft.
 * Dùng TGS_POS_Cash_Transfer_Service; danh mục chi nhánh, ngân hàng, lý do lấy từ phần mềm kế toán.
 * Mặc định: chi nhánh gửi = chi nhánh site (tgs_site_code, fallback 26000), ngân hàng gửi/nhận để trống,
 * lý do CPCT/TPCT, ca theo giờ, ngày hôm nay, mã phiếu <mã chi nhánh>BT….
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

$boot = TGS_POS_Cash_Transfer_Service::bootstrap();
$defaults = $boot['defaults'];
$branches = $boot['branches'];
$banks = $boot['banks'];
$shifts = $boot['shifts'];
$reasons_chi = $boot['reasons_chi'];
$reasons_thu = $boot['reasons_thu'];
$edit_ct_id = absint($_GET['edit_ct_id'] ?? 0);
$editing = $edit_ct_id > 0 ? TGS_POS_Cash_Transfer_Service::get_editable_transfer($edit_ct_id) : null;
$form = $defaults;
if ($editing) {
    $form = array_merge($form, [
        'from_code' => $editing['branch_from_code'] ?? '',
        'from_bank_code' => $editing['nh_code_from'] ?? '',
        'to_code' => $editing['branch_to_code'] ?? '',
        'recv_bank_code' => $editing['nh_code_to'] ?? '',
        'amount' => (float) ($editing['amount'] ?? 0),
        'shift' => $editing['shift_code'] ?? '',
        'reason_code' => $editing['reason_code'] ?? '',
        'recv_reason_code' => $editing['recv_reason_code'] ?? '',
        'description' => $editing['description'] ?? '',
        'code_preview' => $editing['ct_code'] ?? '',
    ]);
}
// Phiếu cũ có thể dùng lý do đã ngừng kích hoạt trong danh mục. Vẫn phải hiện
// đúng mã đang lưu của phiếu để màn sửa không tự đổi sang lý do đầu tiên.
$ensure_reason_option = static function (array $reasons, string $code): array {
    $code = trim($code);
    if ($code === '') {
        return $reasons;
    }
    foreach ($reasons as $reason) {
        if (strcasecmp((string) ($reason['code'] ?? ''), $code) === 0) {
            return $reasons;
        }
    }
    array_unshift($reasons, ['code' => $code, 'name' => 'Lý do đang dùng trên phiếu']);
    return $reasons;
};
$reasons_chi = $ensure_reason_option($reasons_chi, (string) ($form['reason_code'] ?? ''));
$reasons_thu = $ensure_reason_option($reasons_thu, (string) ($form['recv_reason_code'] ?? ''));
$page_title = $editing ? 'Sửa phiếu chuyển tiền' : 'Tạo phiếu chuyển tiền';

tgs_pos_layout_header($page_title, 'money_transfer');
?>
<div class="pos-page-shell flex-1 overflow-y-auto p-4">
    <div class="pos-page-topbar">
        <div class="pos-page-title-wrap"><h1 class="pos-page-title"><?php echo esc_html($page_title); ?></h1></div>
        <div class="pos-page-topbar-actions">
            <a href="<?php echo esc_url(home_url('pos-money-transfer')); ?>" class="pos-btn" style="border:1px solid #cbd5e1;background:#fff;color:#1e293b;">← Danh sách</a>
        </div>
    </div>

    <?php if (empty($boot['accounting_ready']) || !$branches) : ?>
    <div class="rounded-xl border border-amber-300 bg-amber-50 text-amber-800 p-3 mb-3 text-sm" style="max-width:1180px;">
        <?php if (empty($boot['accounting_ready'])) : ?>
            Chưa nối phần mềm kế toán (Quản trị → Kế toán → Cổng kế toán → Cài đặt) nên chưa có danh mục chi nhánh, ngân hàng, lý do.
        <?php else : ?>
            Không đọc được danh mục chi nhánh từ phần mềm kế toán (kiểm tra Docker kế toán đang chạy), tải lại trang sau.
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <form id="ct-form" class="pos-page-card rounded-2xl border border-slate-300 bg-white p-5 shadow-sm" autocomplete="off" style="max-width:1180px;width:100%;">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px 20px;">
            <!-- CHIỀU GỬI -->
            <div class="ct-col" style="border:1px solid #dbeafe;border-radius:12px;padding:16px;background:#f8fbff;">
                <div class="text-xs font-bold uppercase tracking-wide text-blue-700 mb-2">Chuyển từ (chi nhánh gửi)</div>
                <label class="block text-sm mb-2">Chi nhánh gửi *
                    <input list="ct-branches" id="ct-from" class="pos-input mt-1 w-full" value="<?php echo esc_attr($form['from_code']); ?>" placeholder="Gõ mã/tên chi nhánh...">
                </label>
                <label class="block text-sm">Ngân hàng gửi (rút)
                    <input list="ct-banks" id="ct-from-bank" class="pos-input mt-1 w-full" value="<?php echo esc_attr($form['from_bank_code'] ?? ''); ?>" placeholder="Gõ mã/tên NH... (để trống nếu rút tiền mặt)">
                </label>
            </div>
            <!-- CHIỀU NHẬN -->
            <div class="ct-col" style="border:1px solid #d1fae5;border-radius:12px;padding:16px;background:#f7fffb;">
                <div class="text-xs font-bold uppercase tracking-wide text-emerald-700 mb-2">Chuyển đến (chi nhánh nhận)</div>
                <label class="block text-sm mb-2">Chi nhánh nhận *
                    <input list="ct-branches" id="ct-to" class="pos-input mt-1 w-full" value="<?php echo esc_attr($form['to_code'] ?? ''); ?>" placeholder="Gõ mã/tên chi nhánh...">
                </label>
                <label class="block text-sm">Ngân hàng nhận (nộp)
                    <input list="ct-banks" id="ct-to-bank" class="pos-input mt-1 w-full" value="<?php echo esc_attr($form['recv_bank_code']); ?>" placeholder="Gõ mã/tên ngân hàng...">
                </label>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px 20px;margin-top:18px;padding-top:18px;border-top:1px solid #e5e7eb;">
            <label class="block text-sm">Số tiền (VND) *
                <input type="text" inputmode="numeric" id="ct-amount" class="pos-input mt-1 w-full text-right" value="<?php echo $editing ? esc_attr(number_format((float) $form['amount'], 0, ',', '.')) : ''; ?>" placeholder="0">
            </label>
            <label class="block text-sm">Ngày chuyển
                <input type="date" id="ct-date" class="pos-input mt-1 w-full bg-slate-50 text-slate-600" value="<?php echo esc_attr($form['date']); ?>" disabled aria-label="Ngày chuyển là ngày hiện tại">
            </label>
            <label class="block text-sm">Ca làm việc
                <select id="ct-shift" class="pos-input mt-1 w-full">
                    <?php foreach ($shifts as $s) : ?>
                    <option value="<?php echo esc_attr($s); ?>" <?php selected($s, $form['shift']); ?>><?php echo esc_html($s); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div style="grid-column:span 2;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px 20px;">
                <label class="block text-sm">Lý do (chi)
                    <select id="ct-reason" class="pos-input mt-1 w-full">
                        <?php foreach ($reasons_chi as $rs) : ?>
                        <option value="<?php echo esc_attr($rs['code']); ?>" <?php selected($rs['code'], $form['reason_code']); ?>><?php echo esc_html($rs['code'] . ($rs['name'] !== '' ? ' — ' . $rs['name'] : '')); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="block text-sm">Lý do thu
                    <select id="ct-recv-reason" class="pos-input mt-1 w-full">
                        <?php foreach ($reasons_thu as $rs) : ?>
                        <option value="<?php echo esc_attr($rs['code']); ?>" <?php selected($rs['code'], $form['recv_reason_code']); ?>><?php echo esc_html($rs['code'] . ($rs['name'] !== '' ? ' — ' . $rs['name'] : '')); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <label class="block text-sm">Số phiếu <span class="text-slate-400 text-xs">(tự cấp khi lưu)</span>
                <input type="text" id="ct-code" class="pos-input mt-1 w-full bg-slate-50" value="<?php echo esc_attr($form['code_preview']); ?>" readonly>
            </label>
        </div>

        <label class="block text-sm mt-4">Diễn giải
            <input type="text" id="ct-desc" class="pos-input mt-1 w-full" value="<?php echo esc_attr($form['description'] ?? ''); ?>" placeholder="Mã shop Tên shop nộp tiền doanh số ngày dd/mm/yyyy">
        </label>

        <div class="mt-5 flex items-center gap-3">
            <button type="submit" id="ct-submit" class="pos-btn pos-btn-primary"><?php echo $editing ? 'Cập nhật phiếu' : 'Lưu phiếu (Chờ kế toán xác nhận)'; ?></button>
            <span id="ct-msg" class="text-sm"></span>
        </div>
    </form>
</div>

<datalist id="ct-branches">
    <?php foreach ($branches as $b) : ?>
    <option value="<?php echo esc_attr($b['code'] . ' — ' . $b['name']); ?>"></option>
    <?php endforeach; ?>
</datalist>
<datalist id="ct-banks">
    <?php foreach ($banks as $bk) : ?>
    <option value="<?php echo esc_attr($bk['code'] . ' — ' . $bk['name']); ?>"></option>
    <?php endforeach; ?>
</datalist>

<script>
(function () {
    const nonce = '<?php echo esc_js($nonce); ?>';
    const ajaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
    const listUrl = '<?php echo esc_js(home_url('pos-money-transfer')); ?>';
    const editCtId = <?php echo $editing ? (int) $editing['ct_id'] : 0; ?>;

    // code -> {srid,name}
    const BRANCHES = <?php echo wp_json_encode(array_values(array_map(function ($b) {
        return ['code' => $b['code'], 'srid' => $b['srid'], 'name' => $b['name']];
    }, $branches))); ?>;
    const BANKS = <?php echo wp_json_encode(array_values(array_map(function ($b) {
        return ['code' => $b['code'], 'id' => $b['id'], 'name' => $b['name']];
    }, $banks))); ?>;

    // Datalist phải để "MÃ — TÊN" trong value thì Chrome mới tìm ổn định theo
    // cả tên. Các resolver dưới đây vẫn quy lựa chọn về bản ghi gốc để AJAX chỉ
    // gửi SRID/ID và mã như hợp đồng backend hiện tại.
    const normalizeLookup = value => String(value || '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .trim()
        .toUpperCase();
    const optionLabel = item => `${item.code} — ${item.name}`;
    const resolveOption = (items, value) => {
        const needle = normalizeLookup(value);
        if (!needle) return null;
        return items.find(item => {
            return needle === normalizeLookup(item.code)
                || needle === normalizeLookup(item.name)
                || needle === normalizeLookup(optionLabel(item));
        }) || null;
    };
    const resolveBranch = value => resolveOption(BRANCHES, value);
    const resolveBank = value => resolveOption(BANKS, value);

    const $ = id => document.getElementById(id);
    const msg = $('ct-msg');
    const desc = $('ct-desc');
    let descriptionIsAutomatic = !editCtId;

    function formatTransferDate(value) {
        const parts = String(value || '').split('-');
        return parts.length === 3 ? `${parts[2]}/${parts[1]}/${parts[0]}` : '';
    }

    function buildDefaultDescription() {
        const branch = resolveBranch($('ct-from').value);
        const date = formatTransferDate($('ct-date').value);
        if (!branch || !date) return '';
        return `${branch.code} ${branch.name} nộp tiền doanh số ngày ${date}`;
    }

    function refreshDefaultDescription() {
        if (descriptionIsAutomatic) {
            desc.value = buildDefaultDescription();
        }
    }

    desc.addEventListener('input', function () {
        descriptionIsAutomatic = false;
    });
    $('ct-from').addEventListener('change', refreshDefaultDescription);
    $('ct-date').addEventListener('change', refreshDefaultDescription);

    $('ct-amount').addEventListener('input', function () {
        let v = this.value.replace(/\D/g, '');
        this.value = v ? Number(v).toLocaleString('vi-VN') : '';
    });

    $('ct-form').addEventListener('submit', async function (e) {
        e.preventDefault();
        const from = resolveBranch($('ct-from').value);
        const to = resolveBranch($('ct-to').value);
        const fromBank = resolveBank($('ct-from-bank').value);
        const toBank = resolveBank($('ct-to-bank').value);
        const amount = Number(($('ct-amount').value || '').replace(/\D/g, ''));

        if (!from) { msg.textContent = 'Chọn chi nhánh gửi trong danh sách.'; msg.className = 'text-sm text-rose-600'; return; }
        if (!to) { msg.textContent = 'Chọn chi nhánh nhận trong danh sách.'; msg.className = 'text-sm text-rose-600'; return; }
        if (from.srid === to.srid) { msg.textContent = 'Chi nhánh gửi và nhận trùng nhau.'; msg.className = 'text-sm text-rose-600'; return; }
        if (!amount || amount <= 0) { msg.textContent = 'Nhập số tiền hợp lệ.'; msg.className = 'text-sm text-rose-600'; return; }

        $('ct-submit').disabled = true;
        msg.textContent = 'Đang lưu...'; msg.className = 'text-sm text-slate-500';

        const fd = new FormData();
        fd.append('action', editCtId ? 'tgs_pos_ct_update' : 'tgs_pos_ct_save');
        if (editCtId) fd.append('ct_id', String(editCtId));
        fd.append('nonce', nonce);
        fd.append('from_srid', from.srid);
        fd.append('from_code', from.code);
        fd.append('to_srid', to.srid);
        fd.append('to_code', to.code);
        fd.append('from_bank_id', fromBank ? fromBank.id : '');
        fd.append('to_bank_id', toBank ? toBank.id : '');
        fd.append('reason_code', $('ct-reason').value.trim());
        fd.append('recv_reason_code', $('ct-recv-reason').value.trim());
        fd.append('amount', String(amount));
        fd.append('transfer_date', $('ct-date').value);
        fd.append('shift', $('ct-shift').value);
        fd.append('description', $('ct-desc').value.trim());

        try {
            const res = await fetch(ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
            const r = await res.json();
            if (r && r.success) {
                msg.textContent = r.data.message || 'Đã lưu.'; msg.className = 'text-sm text-emerald-600';
                setTimeout(() => { window.location.href = listUrl; }, 800);
            } else {
                msg.textContent = (r && r.data && r.data.message) ? r.data.message : 'Lưu thất bại.';
                msg.className = 'text-sm text-rose-600';
                $('ct-submit').disabled = false;
            }
        } catch (err) {
            msg.textContent = 'Lỗi mạng.'; msg.className = 'text-sm text-rose-600';
            $('ct-submit').disabled = false;
        }
    });
})();
</script>
<?php
tgs_pos_layout_footer();
