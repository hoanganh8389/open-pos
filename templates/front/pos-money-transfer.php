<?php
if (!defined('ABSPATH')) {
    exit;
}

$nonce = wp_create_nonce('tmd_pos_nonce');
$voucher_id = isset($_GET['voucher_id']) ? (int) $_GET['voucher_id'] : 0;

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Money Transfer', 'money_transfer');
?>

<div class="flex-1 overflow-y-auto p-6 text-base">
    <div class="mb-4 flex items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <div>
                <h1 id="mt-page-title" class="mb-0 text-2xl font-bold pos-accent">Phiếu chuyển tiền nội bộ</h1>
                <p id="mt-page-subtitle" class="mt-1 text-sm text-gray-500">Tạo mới phiếu chuyển quỹ.</p>
            </div>
        </div>
        <a href="<?php echo esc_url(home_url('pos-money-transfer')); ?>" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
            Về danh sách
        </a>
    </div>

    <div id="mt-view-banner" class="hidden mb-4 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        Phiếu này đã được duyệt hoặc đã chốt. Bạn đang ở chế độ chỉ xem.
    </div>

    <div class="mb-4 rounded-xl border border-cyan-300 bg-cyan-50 px-5 py-4 text-base text-cyan-900">
        Dùng khi tiền đổi chỗ trong nội bộ: từ két sang ngân hàng, từ ngân hàng sang két, hoặc giữa hai điểm giữ tiền của công ty.
        Phiếu này không phải phiếu thu cũng không phải phiếu chi.
    </div>

    <div class="mb-4 grid grid-cols-1 gap-4 xl:grid-cols-2">
        <div class="rounded-xl border border-orange-300 bg-orange-50 p-5 shadow-sm">
            <div class="mb-4 flex items-center gap-3 text-lg font-semibold text-gray-900">
                <span class="inline-flex h-10 w-10 items-center justify-center rounded-full border border-orange-200 bg-orange-100 font-bold text-orange-700">1</span>
                Tiền đi từ
            </div>
            <div class="space-y-3">
                <div>
                    <label class="text-sm font-medium text-gray-700">Nguồn <span class="text-red-500">*</span></label>
                    <select id="mt-from-fund" class="mt-field mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-3 text-base">
                        <option value="1">Két tiền mặt</option>
                        <option value="2">Tài khoản ngân hàng</option>
                    </select>
                </div>
                <div id="mt-from-bank-wrap" class="hidden">
                    <label class="text-sm font-medium text-gray-700">Tài khoản rút <span class="text-red-500">*</span></label>
                    <select id="mt-from-bank" class="mt-field mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-3 text-base">
                        <option value="">-- Chọn tài khoản --</option>
                    </select>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">Chi nhánh chuyển</label>
                    <select id="mt-from-blog" class="mt-field mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-3 text-base"></select>
                    <p class="mt-1 text-sm text-gray-500">Đôi khi kế toán đang lập hộ cho chi nhánh khác.</p>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">Lý do chi <span class="text-red-500">*</span></label>
                    <select id="mt-reason-out" class="mt-field mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-3 text-base">
                        <option value="">-- Chọn lý do --</option>
                    </select>
                    <p class="mt-1 text-sm text-gray-700">TK ghi Nợ: <strong id="mt-out-acc">--</strong></p>
                </div>
            </div>
        </div>

        <div class="rounded-xl border border-emerald-300 bg-emerald-50 p-5 shadow-sm">
            <div class="mb-4 flex items-center gap-3 text-lg font-semibold text-gray-900">
                <span class="inline-flex h-10 w-10 items-center justify-center rounded-full border border-emerald-200 bg-emerald-100 font-bold text-emerald-700">2</span>
                Tiền đến
            </div>
            <div class="space-y-3">
                <div>
                    <label class="text-sm font-medium text-gray-700">Đích <span class="text-red-500">*</span></label>
                    <select id="mt-to-fund" class="mt-field mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-3 text-base">
                        <option value="2">Tài khoản ngân hàng</option>
                        <option value="1">Két tiền mặt</option>
                    </select>
                </div>
                <div id="mt-to-bank-wrap">
                    <label class="text-sm font-medium text-gray-700">Tài khoản nhận <span class="text-red-500">*</span></label>
                    <select id="mt-to-bank" class="mt-field mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-3 text-base">
                        <option value="">-- Chọn tài khoản --</option>
                    </select>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">Chi nhánh nhận</label>
                    <select id="mt-to-blog" class="mt-field mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-3 text-base"></select>
                    <p class="mt-1 text-sm text-gray-500">Chọn khi chuyển tiền sang chi nhánh khác.</p>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">Lý do thu</label>
                    <select id="mt-reason-in" class="mt-field mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-3 text-base">
                        <option value="">-- Chọn lý do --</option>
                    </select>
                    <p class="mt-1 text-sm text-gray-700">TK ghi Có: <strong id="mt-in-acc">--</strong></p>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">Người nhận</label>
                    <input id="mt-user-search" type="text" class="mt-field mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-3 text-base" placeholder="Gõ tên hoặc email để tìm...">
                    <input id="mt-user-id" type="hidden" value="">
                    <div id="mt-user-menu" class="hidden mt-1 overflow-hidden rounded-lg border border-gray-300 bg-white shadow-lg"></div>
                    <p id="mt-user-picked" class="mt-1 text-sm text-gray-500">Chưa chỉ định.</p>
                </div>
            </div>
        </div>
    </div>

    <div class="mb-4 rounded-xl border border-gray-300 bg-white p-5 shadow-sm">
        <div class="grid grid-cols-1 gap-3 lg:grid-cols-12">
            <div class="lg:col-span-3">
                <label class="text-sm font-semibold text-gray-800">Số tiền <span class="text-red-500">*</span></label>
                <div class="relative mt-1">
                    <input id="mt-amount" type="text" inputmode="numeric" autocomplete="off" class="mt-field w-full rounded-xl border-2 border-orange-300 bg-orange-50 px-4 py-3 pr-12 text-right text-xl font-bold text-orange-700 shadow-sm" value="0" placeholder="0">
                    <span class="absolute inset-y-0 right-4 inline-flex items-center text-sm font-semibold text-orange-500">đ</span>
                </div>
            </div>
            <div class="lg:col-span-2">
                <label class="text-sm font-medium text-gray-700">Ngày chuyển</label>
                <input id="mt-date" type="date" data-date-locale="vi" class="mt-field mt-1 w-full rounded-lg border border-gray-300 px-3 py-3 text-base">
            </div>
            <div class="lg:col-span-2">
                <label class="text-sm font-medium text-gray-700">Ca làm việc</label>
                <input id="mt-shift" type="text" class="mt-field mt-1 w-full rounded-lg border border-gray-300 px-3 py-3 text-base" placeholder="VD: Ca sáng">
            </div>
            <div class="lg:col-span-5">
                <label class="text-sm font-medium text-gray-700">Số giấy nộp tiền / UNC</label>
                <input id="mt-reference" type="text" class="mt-field mt-1 w-full rounded-lg border border-gray-300 px-3 py-3 text-base" placeholder="Dùng để đối chiếu sao kê">
            </div>
            <div class="lg:col-span-12">
                <label class="text-sm font-medium text-gray-700">Diễn giải</label>
                <input id="mt-description" type="text" class="mt-field mt-1 w-full rounded-lg border border-gray-300 px-3 py-3 text-base" placeholder="Tự sinh theo nơi đi / nơi đến, có thể sửa tay">
            </div>
            <div class="lg:col-span-12">
                <label class="text-sm font-medium text-gray-700">Ghi chú</label>
                <textarea id="mt-note" rows="3" class="mt-field mt-1 w-full rounded-lg border border-gray-300 px-3 py-3 text-base" placeholder="Ví dụ: gộp tiền mặt cuối tuần, nộp vào tài khoản công ty..."></textarea>
            </div>
        </div>

        <div class="mt-4 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-base text-amber-900">
            Lưu xong phiếu sẽ ở trạng thái <strong>Đang chuyển</strong>. Tiền đã rời nguồn nhưng chưa được tính là đã về tài khoản nhận
            cho đến khi có bước xác nhận riêng ở luồng danh sách/chứng từ.
        </div>

        <div id="pos-mt-alert" class="hidden mt-5 rounded-xl border px-4 py-3 text-sm"></div>

        <div id="mt-actions" class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-end">
            <button id="mt-draft" type="button" class="rounded-lg border border-gray-400 px-5 py-3 text-base font-medium text-gray-700 hover:bg-gray-50">
                Lưu nháp
            </button>
            <button id="mt-submit" type="button" class="inline-flex items-center justify-center gap-2 rounded-lg px-5 py-3 text-base font-medium text-white shadow-sm" style="background-color: var(--pos-accent);">
                <span class="mt-btn-label">Lưu và gửi duyệt</span>
                <svg class="mt-btn-spinner hidden h-5 w-5 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity="0.25" stroke-width="3"></circle>
                    <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path>
                </svg>
            </button>
        </div>
    </div>
</div>

<style>
.mt-user-item { display: block; width: 100%; text-align: left; padding: 12px 14px; border-bottom: 1px solid #e5e7eb; }
.mt-user-item:last-child { border-bottom: 0; }
.mt-user-item:hover { background: #f8fafc; }
.mt-readonly { opacity: 0.92; cursor: not-allowed; }
.mt-saving { opacity: 0.7; cursor: not-allowed; }
</style>

<script>
const posMoneyTransferConfig = {
    ajaxUrl: '<?php echo esc_js(admin_url('admin-ajax.php')); ?>',
    nonce: '<?php echo esc_js($nonce); ?>',
    voucherId: <?php echo (int) $voucher_id; ?>
};

const posMoneyTransferState = {
    boot: null,
    userTimer: null,
    descTouched: false,
    isViewOnly: false,
    isSaving: false,
};

function mtEsc(value) {
    return String(value || '').replace(/[&<>"']/g, function (char) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char];
    });
}

function mtAlert(message, type) {
    const box = document.getElementById('pos-mt-alert');
    box.textContent = message || '';
    box.className = 'mt-5 rounded-xl border px-4 py-3 text-sm';
    if (type === 'success') {
        box.classList.add('border-emerald-200', 'bg-emerald-50', 'text-emerald-800');
    } else {
        box.classList.add('border-rose-200', 'bg-rose-50', 'text-rose-800');
    }
    box.classList.remove('hidden');
    box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function mtClearAlert() {
    const box = document.getElementById('pos-mt-alert');
    box.classList.add('hidden');
    box.textContent = '';
}

function mtSetOptions(selectId, rows, buildLabel, placeholder) {
    const select = document.getElementById(selectId);
    if (!select) {
        return;
    }

    select.innerHTML = '';
    if (placeholder !== null) {
        const empty = document.createElement('option');
        empty.value = '';
        empty.textContent = placeholder || '-- Chọn --';
        select.appendChild(empty);
    }

    (rows || []).forEach(function (row) {
        const option = document.createElement('option');
        option.value = String(row.value);
        option.textContent = buildLabel(row);
        if (row.accountCode) {
            option.dataset.acc = row.accountCode;
        }
        select.appendChild(option);
    });
}

function mtOnlyDigits(value) {
    return String(value || '').replace(/\D+/g, '');
}

function mtParseMoney(value) {
    const digits = mtOnlyDigits(value);
    return digits ? Number(digits) : 0;
}

function mtFormatMoney(value) {
    return Number(value || 0).toLocaleString('vi-VN');
}

function mtFormatMoneyInput(value) {
    const digits = mtOnlyDigits(value);
    return digits ? mtFormatMoney(Number(digits)) : '';
}

function mtSyncAmountInput() {
    const input = document.getElementById('mt-amount');
    input.value = mtFormatMoneyInput(input.value) || '0';
}

function mtAutoDescription() {
    if (posMoneyTransferState.descTouched || posMoneyTransferState.isViewOnly) {
        return;
    }

    const fromFund = document.getElementById('mt-from-fund').value;
    const toFund = document.getElementById('mt-to-fund').value;
    const fromBankText = document.getElementById('mt-from-bank').selectedOptions[0]?.textContent?.trim() || 'tài khoản ngân hàng';
    const toBankText = document.getElementById('mt-to-bank').selectedOptions[0]?.textContent?.trim() || 'tài khoản ngân hàng';
    const toBlogText = document.getElementById('mt-to-blog').selectedOptions[0]?.textContent?.trim() || '';
    const fromLabel = fromFund === '2' ? fromBankText : 'két tiền mặt';
    const toLabel = toFund === '2' ? toBankText : 'két tiền mặt';
    const suffix = document.getElementById('mt-to-blog').value ? ' (' + toBlogText + ')' : '';

    document.getElementById('mt-description').value = 'Chuyển tiền từ ' + fromLabel + ' sang ' + toLabel + suffix;
}

function mtToggleFundWraps() {
    document.getElementById('mt-from-bank-wrap').classList.toggle('hidden', document.getElementById('mt-from-fund').value !== '2');
    document.getElementById('mt-to-bank-wrap').classList.toggle('hidden', document.getElementById('mt-to-fund').value !== '2');
    mtAutoDescription();
}

function mtUpdateAccountLabel(selectId, outputId) {
    const select = document.getElementById(selectId);
    const output = document.getElementById(outputId);
    output.textContent = select.selectedOptions[0]?.dataset?.acc || '--';
}

function mtApplyEdit(edit) {
    if (!edit) {
        return;
    }

    document.getElementById('mt-from-fund').value = String(edit.fund_type || 1);
    document.getElementById('mt-from-bank').value = edit.bank_id ? String(edit.bank_id) : '';
    document.getElementById('mt-from-blog').value = edit.source_blog_id ? String(edit.source_blog_id) : '';
    document.getElementById('mt-to-fund').value = String(edit.counter_fund_type || 2);
    document.getElementById('mt-to-bank').value = edit.counter_bank_id ? String(edit.counter_bank_id) : '';
    document.getElementById('mt-to-blog').value = edit.counter_blog_id ? String(edit.counter_blog_id) : '';
    document.getElementById('mt-reason-out').value = edit.reason_id ? String(edit.reason_id) : '';
    document.getElementById('mt-reason-in').value = edit.counter_reason_id ? String(edit.counter_reason_id) : '';
    document.getElementById('mt-user-id').value = edit.counter_user_id ? String(edit.counter_user_id) : '';
    document.getElementById('mt-user-search').value = edit.counter_user_name || '';
    document.getElementById('mt-user-picked').innerHTML = edit.counter_user_name ? 'Đã chọn: <strong>' + mtEsc(edit.counter_user_name) + '</strong>' : 'Chưa chỉ định.';
    document.getElementById('mt-amount').value = mtFormatMoney(Number(edit.amount || 0)) || '0';
    window.posSetDateInputValue('mt-date', edit.voucher_date || '');
    document.getElementById('mt-shift').value = edit.shift_code || '';
    document.getElementById('mt-reference').value = edit.reference_code || '';
    document.getElementById('mt-description').value = edit.description || '';
    document.getElementById('mt-note').value = edit.note || '';
    posMoneyTransferState.descTouched = !!(edit.description || '');
}

function mtSetViewMode(boot) {
    const edit = boot?.edit || null;
    const isViewOnly = !!boot?.is_view_only;
    posMoneyTransferState.isViewOnly = isViewOnly;

    document.getElementById('mt-page-title').textContent = edit ? ('Phiếu chuyển tiền · ' + (edit.voucher_code || '')) : 'Phiếu chuyển tiền nội bộ';
    document.getElementById('mt-page-subtitle').textContent = edit
        ? (isViewOnly ? ('Chế độ xem · ' + (edit.status_label || '')) : ('Chế độ sửa · ' + (edit.status_label || '')))
        : 'Tạo mới phiếu chuyển quỹ.';

    document.getElementById('mt-view-banner').classList.toggle('hidden', !isViewOnly);

    document.querySelectorAll('.mt-field').forEach(function (el) {
        el.disabled = isViewOnly;
        el.classList.toggle('mt-readonly', isViewOnly);
    });

    document.getElementById('mt-actions').classList.toggle('hidden', isViewOnly);
}

function mtSetSavingState(active, targetButton) {
    const draftBtn = document.getElementById('mt-draft');
    const submitBtn = document.getElementById('mt-submit');
    const spinner = submitBtn.querySelector('.mt-btn-spinner');
    const label = submitBtn.querySelector('.mt-btn-label');

    posMoneyTransferState.isSaving = active;
    draftBtn.disabled = active;
    submitBtn.disabled = active;
    draftBtn.classList.toggle('mt-saving', active);
    submitBtn.classList.toggle('mt-saving', active);

    if (active && targetButton === submitBtn) {
        spinner.classList.remove('hidden');
        label.textContent = 'Đang lưu...';
    } else {
        spinner.classList.add('hidden');
        label.textContent = 'Lưu và gửi duyệt';
    }
}

async function mtLoadBootstrap() {
    const fd = new FormData();
    fd.append('action', 'tgs_pos_money_transfer_bootstrap');
    fd.append('nonce', posMoneyTransferConfig.nonce);
    fd.append('voucher_id', String(posMoneyTransferConfig.voucherId || 0));

    const response = await fetch(posMoneyTransferConfig.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
    const json = await response.json();
    if (!json.success) {
        throw new Error(json?.data?.message || 'Không tải được dữ liệu nền của phiếu chuyển tiền.');
    }

    posMoneyTransferState.boot = json.data || {};

    mtSetOptions('mt-from-bank', (json.data.banks || []).map(function (bank) {
        return { value: bank.bank_id, label: bank.bank_code + ' - ' + bank.bank_name + (bank.account_number ? ' - ' + bank.account_number : '') };
    }), function (row) { return row.label; }, '-- Chọn tài khoản --');

    mtSetOptions('mt-to-bank', (json.data.banks || []).map(function (bank) {
        return { value: bank.bank_id, label: bank.bank_code + ' - ' + bank.bank_name + (bank.account_number ? ' - ' + bank.account_number : '') };
    }), function (row) { return row.label; }, '-- Chọn tài khoản --');

    const siteRows = (json.data.sites || []).map(function (site) {
        return { value: site.blog_id, label: site.label || site.name || ('Site #' + site.blog_id) };
    });
    mtSetOptions('mt-from-blog', [{ value: '', label: '-- ' + (json.data.current_blog_name || 'Chi nhánh hiện tại') + ' --' }].concat(siteRows), function (row) { return row.label; }, null);
    mtSetOptions('mt-to-blog', [{ value: '', label: '-- Cùng chi nhánh đang lập --' }].concat(siteRows), function (row) { return row.label; }, null);

    mtSetOptions('mt-reason-out', (json.data.reasons_out || []).map(function (reason) {
        return { value: reason.reason_id, label: reason.reason_code + (reason.account_code ? ' - ' + reason.account_code : '') + ' - ' + reason.reason_name, accountCode: reason.account_code || '' };
    }), function (row) { return row.label; }, '-- Chọn lý do --');

    mtSetOptions('mt-reason-in', (json.data.reasons_in || []).map(function (reason) {
        return { value: reason.reason_id, label: reason.reason_code + (reason.account_code ? ' - ' + reason.account_code : '') + ' - ' + reason.reason_name, accountCode: reason.account_code || '' };
    }), function (row) { return row.label; }, '-- Chọn lý do --');

    window.posSetDateInputValue('mt-date', json.data.today || '');
    mtApplyEdit(json.data.edit || null);
    mtToggleFundWraps();
    mtUpdateAccountLabel('mt-reason-out', 'mt-out-acc');
    mtUpdateAccountLabel('mt-reason-in', 'mt-in-acc');
    mtAutoDescription();
    mtSetViewMode(json.data || {});
}

async function mtSearchUsers(query) {
    const fd = new FormData();
    fd.append('action', 'tgs_pos_money_transfer_search_user');
    fd.append('nonce', posMoneyTransferConfig.nonce);
    fd.append('q', query);
    fd.append('blog_id', document.getElementById('mt-to-blog').value || '0');

    const response = await fetch(posMoneyTransferConfig.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
    const json = await response.json();
    if (!json.success) {
        return [];
    }
    return json.data?.rows || [];
}

function mtRenderUsers(rows) {
    const menu = document.getElementById('mt-user-menu');
    if (!rows.length) {
        menu.innerHTML = '<div class="px-3 py-2 text-sm text-gray-500">Không tìm thấy ai khớp.</div>';
        menu.classList.remove('hidden');
        return;
    }

    menu.innerHTML = rows.map(function (row) {
        return '<button type="button" class="mt-user-item" data-user-id="' + mtEsc(row.id) + '" data-user-name="' + mtEsc(row.name) + '"><div class="text-base font-medium text-gray-800">' + mtEsc(row.name) + '</div><div class="text-sm text-gray-500">' + mtEsc(row.login || '') + (row.email ? ' - ' + mtEsc(row.email) : '') + '</div></button>';
    }).join('');
    menu.classList.remove('hidden');
}

function mtCloseUsers() {
    document.getElementById('mt-user-menu').classList.add('hidden');
    document.getElementById('mt-user-menu').innerHTML = '';
}

function mtPickUser(id, name) {
    document.getElementById('mt-user-id').value = String(id || '');
    document.getElementById('mt-user-search').value = name || '';
    document.getElementById('mt-user-picked').innerHTML = name ? 'Đã chọn: <strong>' + mtEsc(name) + '</strong>' : 'Chưa chỉ định.';
    mtCloseUsers();
}

function mtCollectPayload(status) {
    const reasonOutSelect = document.getElementById('mt-reason-out');
    const reasonInSelect = document.getElementById('mt-reason-in');

    return {
        voucher_id: posMoneyTransferConfig.voucherId || 0,
        status: status,
        from_fund_type: Number(document.getElementById('mt-from-fund').value || 1),
        to_fund_type: Number(document.getElementById('mt-to-fund').value || 2),
        from_bank_id: Number(document.getElementById('mt-from-bank').value || 0),
        to_bank_id: Number(document.getElementById('mt-to-bank').value || 0),
        from_blog_id: Number(document.getElementById('mt-from-blog').value || 0),
        to_blog_id: Number(document.getElementById('mt-to-blog').value || 0),
        reason_out_id: Number(reasonOutSelect.value || 0),
        reason_in_id: Number(reasonInSelect.value || 0),
        reason_out_account_code: reasonOutSelect.selectedOptions[0]?.dataset?.acc || '',
        reason_in_account_code: reasonInSelect.selectedOptions[0]?.dataset?.acc || '',
        to_user_id: Number(document.getElementById('mt-user-id').value || 0),
        amount: mtParseMoney(document.getElementById('mt-amount').value || 0),
        voucher_date: document.getElementById('mt-date').value || '',
        shift_code: document.getElementById('mt-shift').value || '',
        reference_code: document.getElementById('mt-reference').value || '',
        description: document.getElementById('mt-description').value || '',
        note: document.getElementById('mt-note').value || ''
    };
}

function mtValidate(payload) {
    if (!payload.amount || payload.amount <= 0) {
        return 'Chưa nhập số tiền hợp lệ.';
    }
    if (!payload.reason_out_id) {
        return 'Chưa chọn lý do chi.';
    }
    if (payload.from_fund_type === 2 && !payload.from_bank_id) {
        return 'Rút từ ngân hàng thì phải chọn tài khoản nguồn.';
    }
    if (payload.to_fund_type === 2 && !payload.to_bank_id) {
        return 'Chuyển vào ngân hàng thì phải chọn tài khoản nhận.';
    }
    return '';
}

async function mtSave(status) {
    if (posMoneyTransferState.isViewOnly || posMoneyTransferState.isSaving) {
        return;
    }

    mtClearAlert();
    const payload = mtCollectPayload(status);
    const error = mtValidate(payload);
    if (error) {
        mtAlert(error);
        return;
    }

    const draftBtn = document.getElementById('mt-draft');
    const submitBtn = document.getElementById('mt-submit');
    const button = status === 0 ? draftBtn : submitBtn;
    mtSetSavingState(true, button);

    try {
        const fd = new FormData();
        fd.append('action', 'tgs_pos_money_transfer_save');
        fd.append('nonce', posMoneyTransferConfig.nonce);
        Object.keys(payload).forEach(function (key) {
            fd.append(key, String(payload[key] ?? ''));
        });

        const response = await fetch(posMoneyTransferConfig.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
        const json = await response.json();
        if (!json.success) {
            throw new Error(json?.data?.message || 'Lưu phiếu chuyển tiền thất bại.');
        }

        mtAlert(json.data?.message || 'Đã lưu phiếu chuyển tiền.', 'success');
        window.location.href = posMoneyTransferState.boot?.list_url || '<?php echo esc_js(home_url('pos-money-transfer')); ?>';
    } catch (err) {
        mtAlert(err.message || 'Có lỗi xảy ra khi lưu phiếu.');
        mtSetSavingState(false, button);
    }
}

document.addEventListener('DOMContentLoaded', async function () {
    try {
        await mtLoadBootstrap();
    } catch (err) {
        mtAlert(err.message || 'Không tải được dữ liệu nền.');
    }

    document.getElementById('mt-from-fund').addEventListener('change', mtToggleFundWraps);
    document.getElementById('mt-to-fund').addEventListener('change', mtToggleFundWraps);
    document.getElementById('mt-from-bank').addEventListener('change', mtAutoDescription);
    document.getElementById('mt-to-bank').addEventListener('change', mtAutoDescription);
    document.getElementById('mt-from-blog').addEventListener('change', mtAutoDescription);
    document.getElementById('mt-to-blog').addEventListener('change', mtAutoDescription);
    document.getElementById('mt-reason-out').addEventListener('change', function () { mtUpdateAccountLabel('mt-reason-out', 'mt-out-acc'); });
    document.getElementById('mt-reason-in').addEventListener('change', function () { mtUpdateAccountLabel('mt-reason-in', 'mt-in-acc'); });
    document.getElementById('mt-description').addEventListener('input', function () { posMoneyTransferState.descTouched = true; });
    document.getElementById('mt-amount').addEventListener('input', function () {
        const digits = mtOnlyDigits(this.value);
        this.value = digits ? mtFormatMoney(Number(digits)) : '';
    });
    document.getElementById('mt-amount').addEventListener('blur', function () {
        if (!this.value) {
            this.value = '0';
        }
    });
    document.getElementById('mt-amount').addEventListener('focus', function () {
        if (this.value === '0') {
            this.select();
        }
    });

    document.getElementById('mt-user-search').addEventListener('input', function () {
        if (posMoneyTransferState.isViewOnly) {
            return;
        }

        const query = (this.value || '').trim();
        document.getElementById('mt-user-id').value = '';
        document.getElementById('mt-user-picked').textContent = 'Chưa chỉ định.';
        clearTimeout(posMoneyTransferState.userTimer);

        if (query.length < 2) {
            mtCloseUsers();
            return;
        }

        posMoneyTransferState.userTimer = setTimeout(async function () {
            const rows = await mtSearchUsers(query);
            mtRenderUsers(rows);
        }, 250);
    });

    document.getElementById('mt-user-menu').addEventListener('click', function (event) {
        const button = event.target.closest('[data-user-id]');
        if (!button) {
            return;
        }
        mtPickUser(button.getAttribute('data-user-id'), button.getAttribute('data-user-name'));
    });

    document.addEventListener('click', function (event) {
        if (!event.target.closest('#mt-user-search, #mt-user-menu')) {
            mtCloseUsers();
        }
    });

    document.getElementById('mt-draft').addEventListener('click', function () { mtSave(0); });
    document.getElementById('mt-submit').addEventListener('click', function () { mtSave(1); });
    mtSyncAmountInput();
});
</script>

<?php tgs_pos_layout_footer(); ?>
