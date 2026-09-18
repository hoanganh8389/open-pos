<?php
/**
 * TẠO PHIẾU CHUYỂN QUỸ (chuyển tiền giữa chi nhánh) — mirror HTsoft "Phiếu chuyển tiền".
 * Dùng TGS_POS_Cash_Transfer_Service. Mặc định: chi nhánh gửi = chi nhánh site (fallback 26000),
 * NH gửi NHLCI02, lý do CPQL, lý do thu TPCT, ca theo giờ, ngày hôm nay, mã phiếu BT.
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

tgs_pos_layout_header('Tạo phiếu chuyển quỹ', 'money_transfer');
?>
<div class="pos-page-shell flex-1 overflow-y-auto p-4">
    <div class="pos-page-topbar">
        <div class="pos-page-title-wrap"><h1 class="pos-page-title">Tạo phiếu chuyển quỹ</h1></div>
        <div class="pos-page-topbar-actions">
            <a href="<?php echo esc_url(home_url('pos-money-transfer')); ?>" class="pos-btn" style="border:1px solid #cbd5e1;background:#fff;color:#1e293b;">← Danh sách</a>
        </div>
    </div>

    <form id="ct-form" class="pos-page-card rounded-2xl border border-slate-300 bg-white p-4 shadow-sm" autocomplete="off" style="max-width:900px;">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px 20px;">
            <!-- CHIỀU GỬI -->
            <div class="ct-col" style="border:1px solid #e5e7eb;border-radius:12px;padding:12px;">
                <div class="text-xs font-bold uppercase tracking-wide text-blue-700 mb-2">Chuyển từ (chi nhánh gửi)</div>
                <label class="block text-sm mb-2">Chi nhánh gửi *
                    <input list="ct-branches" id="ct-from" class="pos-input mt-1 w-full" value="<?php echo esc_attr($defaults['from_code']); ?>" placeholder="Gõ mã/tên chi nhánh...">
                </label>
                <label class="block text-sm">Ngân hàng gửi (rút)
                    <input list="ct-banks" id="ct-from-bank" class="pos-input mt-1 w-full" value="" placeholder="Mã NH... (để trống nếu rút tiền mặt)">
                </label>
            </div>
            <!-- CHIỀU NHẬN -->
            <div class="ct-col" style="border:1px solid #e5e7eb;border-radius:12px;padding:12px;">
                <div class="text-xs font-bold uppercase tracking-wide text-emerald-700 mb-2">Chuyển đến (chi nhánh nhận)</div>
                <label class="block text-sm mb-2">Chi nhánh nhận *
                    <input list="ct-branches" id="ct-to" class="pos-input mt-1 w-full" placeholder="Gõ mã/tên chi nhánh...">
                </label>
                <label class="block text-sm">Ngân hàng nhận (nộp)
                    <input list="ct-banks" id="ct-to-bank" class="pos-input mt-1 w-full" value="<?php echo esc_attr($defaults['recv_bank_code']); ?>" placeholder="Mã NH...">
                </label>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:14px 20px;margin-top:14px;">
            <label class="block text-sm">Số tiền (VND) *
                <input type="text" inputmode="numeric" id="ct-amount" class="pos-input mt-1 w-full text-right" placeholder="0">
            </label>
            <label class="block text-sm">Ngày chuyển
                <input type="date" id="ct-date" class="pos-input mt-1 w-full" value="<?php echo esc_attr($defaults['date']); ?>">
            </label>
            <label class="block text-sm">Ca làm việc
                <select id="ct-shift" class="pos-input mt-1 w-full">
                    <?php foreach ($shifts as $s) : ?>
                    <option value="<?php echo esc_attr($s); ?>" <?php selected($s, $defaults['shift']); ?>><?php echo esc_html($s); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="block text-sm">Lý do (chi)
                <select id="ct-reason" class="pos-input mt-1 w-full">
                    <?php foreach ($reasons_chi as $rs) : ?>
                    <option value="<?php echo esc_attr($rs['code']); ?>" <?php selected($rs['code'], $defaults['reason_code']); ?>><?php echo esc_html($rs['code'] . ($rs['name'] !== '' ? ' — ' . $rs['name'] : '')); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="block text-sm">Lý do thu
                <select id="ct-recv-reason" class="pos-input mt-1 w-full">
                    <?php foreach ($reasons_thu as $rs) : ?>
                    <option value="<?php echo esc_attr($rs['code']); ?>" <?php selected($rs['code'], $defaults['recv_reason_code']); ?>><?php echo esc_html($rs['code'] . ($rs['name'] !== '' ? ' — ' . $rs['name'] : '')); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="block text-sm">Số phiếu <span class="text-slate-400 text-xs">(HTsoft tự cấp khi đẩy)</span>
                <input type="text" id="ct-code" class="pos-input mt-1 w-full bg-slate-50" value="<?php echo esc_attr($defaults['code_preview']); ?>" readonly>
            </label>
        </div>

        <label class="block text-sm mt-3">Diễn giải
            <input type="text" id="ct-desc" class="pos-input mt-1 w-full" placeholder="VD: Nộp tiền quỹ về tài khoản quản lý...">
        </label>

        <div class="mt-4 flex items-center gap-3">
            <button type="submit" id="ct-submit" class="pos-btn pos-btn-primary">Lưu phiếu (Chờ duyệt)</button>
            <span id="ct-msg" class="text-sm"></span>
        </div>
    </form>
</div>

<datalist id="ct-branches">
    <?php foreach ($branches as $b) : ?>
    <option value="<?php echo esc_attr($b['code']); ?>"><?php echo esc_attr($b['code'] . ' — ' . $b['name']); ?></option>
    <?php endforeach; ?>
</datalist>
<datalist id="ct-banks">
    <?php foreach ($banks as $bk) : ?>
    <option value="<?php echo esc_attr($bk['code']); ?>"><?php echo esc_attr($bk['code'] . ' — ' . $bk['name']); ?></option>
    <?php endforeach; ?>
</datalist>

<script>
(function () {
    const nonce = '<?php echo esc_js($nonce); ?>';
    const ajaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
    const listUrl = '<?php echo esc_js(home_url('pos-money-transfer')); ?>';

    // code -> {srid,name}
    const BRANCHES = <?php echo wp_json_encode(array_values(array_map(function ($b) {
        return ['code' => $b['code'], 'srid' => $b['srid'], 'name' => $b['name']];
    }, $branches))); ?>;
    const BANKS = <?php echo wp_json_encode(array_values(array_map(function ($b) {
        return ['code' => $b['code'], 'id' => $b['id']];
    }, $banks))); ?>;
    const bcode = {}; BRANCHES.forEach(b => bcode[b.code.toUpperCase()] = b);
    const kcode = {}; BANKS.forEach(b => kcode[b.code.toUpperCase()] = b);

    const $ = id => document.getElementById(id);
    const msg = $('ct-msg');

    $('ct-amount').addEventListener('input', function () {
        let v = this.value.replace(/\D/g, '');
        this.value = v ? Number(v).toLocaleString('vi-VN') : '';
    });

    $('ct-form').addEventListener('submit', async function (e) {
        e.preventDefault();
        const from = bcode[($('ct-from').value || '').trim().toUpperCase()];
        const to = bcode[($('ct-to').value || '').trim().toUpperCase()];
        const fromBank = kcode[($('ct-from-bank').value || '').trim().toUpperCase()];
        const toBank = kcode[($('ct-to-bank').value || '').trim().toUpperCase()];
        const amount = Number(($('ct-amount').value || '').replace(/\D/g, ''));

        if (!from) { msg.textContent = 'Chọn chi nhánh gửi trong danh sách.'; msg.className = 'text-sm text-rose-600'; return; }
        if (!to) { msg.textContent = 'Chọn chi nhánh nhận trong danh sách.'; msg.className = 'text-sm text-rose-600'; return; }
        if (from.srid === to.srid) { msg.textContent = 'Chi nhánh gửi và nhận trùng nhau.'; msg.className = 'text-sm text-rose-600'; return; }
        if (!amount || amount <= 0) { msg.textContent = 'Nhập số tiền hợp lệ.'; msg.className = 'text-sm text-rose-600'; return; }

        $('ct-submit').disabled = true;
        msg.textContent = 'Đang lưu...'; msg.className = 'text-sm text-slate-500';

        const fd = new FormData();
        fd.append('action', 'tgs_pos_ct_save');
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
