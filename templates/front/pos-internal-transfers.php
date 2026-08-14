<?php
if (!defined('ABSPATH')) {
    exit;
}

$nonce = wp_create_nonce('tmd_pos_nonce');
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Internal Transfers', 'internal_transfers');
?>

<div class="flex-1 overflow-y-auto p-6">
    <div class="flex items-center justify-between mb-4">
        <div class="flex items-center gap-3">
            <button id="mobile-menu-toggle"
                class="w-10 h-10 bg-cyan-600 text-white rounded-lg flex items-center justify-center lg:hidden"
                onclick="toggleMobileMenu()">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>
            <div>
                <h1 class="text-xl font-bold pos-accent mb-0">Phiếu luân chuyển nội bộ</h1>
                <div class="text-xs text-gray-500">Chỉ hiển thị phiếu chuyển nội bộ liên quan trực tiếp đến shop hiện
                    tại.</div>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 mb-4">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <div class="md:col-span-2">
                <label class="text-xs text-gray-600">Tìm mã phiếu / mã chứng từ / ghi chú</label>
                <input id="pos-it-search" type="text"
                    class="w-full mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm"
                    placeholder="Nhập từ khóa...">
            </div>
            <div>
                <label class="text-xs text-gray-600">Hướng phiếu</label>
                <select id="pos-it-direction" class="w-full mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm">
                    <option value="all">Tất cả</option>
                    <option value="incoming">Phiếu nhận về</option>
                    <option value="outgoing">Phiếu chuyển đi</option>
                </select>
            </div>
            <div>
                <label class="text-xs text-gray-600">Trạng thái duyệt</label>
                <select id="pos-it-status" class="w-full mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm">
                    <option value="">Tất cả</option>
                    <option value="0">Chờ duyệt</option>
                    <option value="1">Đã duyệt</option>
                    <option value="2">Từ chối</option>
                </select>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
        <div class="overflow-x-auto pos-table-scroll-frame">
            <table class="min-w-full text-sm pos-table-sticky-head">
                <thead>
                    <tr class="text-left text-gray-600 border-b">
                        <th class="py-2 pr-2">Mã phiếu</th>
                        <th class="py-2 pr-2">Hướng</th>
                        <th class="py-2 pr-2">Shop đối ứng</th>
                        <th class="py-2 pr-2">Ngày phiếu</th>
                        <th class="py-2 pr-2 text-right">Số dòng</th>
                        <th class="py-2 pr-2 text-right">Tổng SL</th>
                        <th class="py-2 pr-2">Duyệt</th>
                        <th class="py-2 pr-2">Nhận hàng</th>
                        <th class="py-2 w-24"></th>
                    </tr>
                </thead>
                <tbody id="pos-it-body">
                    <tr>
                        <td colspan="9" class="text-center text-gray-400 py-8">Đang tải danh sách phiếu...</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div id="pos-it-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4">
    <div class="fixed inset-0 bg-black bg-opacity-40" data-it-close="1"></div>
    <div class="relative bg-white rounded-2xl w-full max-w-6xl max-h-[90vh] overflow-hidden flex flex-col">
        <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
            <div>
                <h3 id="pos-it-modal-title" class="text-lg font-semibold text-gray-900">Chi tiết phiếu</h3>
                <p id="pos-it-modal-subtitle" class="text-xs text-gray-500 mt-1"></p>
            </div>
            <button type="button"
                class="w-10 h-10 rounded-full inline-flex items-center justify-center text-gray-500 hover:text-gray-700 hover:bg-gray-100"
                data-it-close="1" aria-label="Đóng modal">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd"
                        d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                        clip-rule="evenodd" />
                </svg>
            </button>
        </div>
        <div id="pos-it-modal-content" class="p-6 overflow-y-auto">
            <div id="pos-it-modal-loading" class="text-center text-gray-500 py-10">Đang tải chi tiết phiếu...</div>
            <div id="pos-it-modal-main" class="hidden">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-sm mb-4">
                    <div><span class="font-semibold">Hướng phiếu:</span> <span id="pos-it-detail-direction"></span>
                    </div>
                    <div><span class="font-semibold">Shop đối ứng:</span> <span id="pos-it-detail-partner"></span></div>
                    <div><span class="font-semibold">Ngày phiếu:</span> <span id="pos-it-detail-date"></span></div>
                    <div><span class="font-semibold">Trạng thái duyệt:</span> <span id="pos-it-detail-approver"></span>
                    </div>
                    <div><span class="font-semibold">Trạng thái nhận:</span> <span id="pos-it-detail-transfer"></span>
                    </div>
                    <div><span class="font-semibold">Chứng từ:</span> <span id="pos-it-detail-source"></span></div>
                    <div class="md:col-span-2"><span class="font-semibold">Ghi chú:</span> <span
                            id="pos-it-detail-note"></span></div>
                </div>

                <div class="overflow-x-auto border border-gray-100 rounded-lg">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-left text-gray-600 border-b">
                                <th class="py-2 px-3">#</th>
                                <th class="py-2 px-3">SKU</th>
                                <th class="py-2 px-3">Tên sản phẩm</th>
                                <th class="py-2 px-3">Đơn vị</th>
                                <th class="py-2 px-3 text-right">Số lượng</th>
                                <th class="py-2 px-3">Phân kho</th>
                                <th class="py-2 px-3">Mã lô</th>
                                <th class="py-2 px-3">HSD</th>
                                <th class="py-2 px-3">Ghi chú</th>
                            </tr>
                        </thead>
                        <tbody id="pos-it-detail-items"></tbody>
                    </table>
                </div>
            </div>
        </div>
        <div
            class="px-6 py-4 border-t border-gray-200 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <textarea id="pos-it-action-note" rows="2"
                class="w-full md:max-w-xl border border-gray-200 rounded-lg px-3 py-2 text-sm"
                placeholder="Ghi chú duyệt / từ chối (nếu cần)"></textarea>
            <div class="flex gap-2">
                <button id="pos-it-reject-btn" type="button"
                    class="hidden px-4 py-2 rounded-lg border border-rose-300 text-rose-700 bg-white text-sm font-medium hover:bg-rose-50">Từ
                    chối</button>
                <button id="pos-it-approve-btn" type="button"
                    class="hidden px-4 py-2 rounded-lg text-white text-sm font-medium">Duyệt phiếu</button>
            </div>
        </div>
    </div>
</div>

<div class="mobile-menu-overlay" id="mobile-menu-overlay" onclick="closeMobileMenu()"></div>

<style>
.mobile-menu-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.5);
    z-index: 40;
}

.mobile-menu-overlay.active {
    display: block;
}

@media (max-width: 1024px) {
    .sidebar-panel {
        position: fixed !important;
        left: 0;
        top: 0;
        height: 100vh;
        transform: translateX(-100%);
        transition: transform 0.3s ease;
        z-index: 50;
    }

    .sidebar-panel.open {
        transform: translateX(0);
    }
}
</style>

<script>
const posInternalTransferConfig = {
    ajaxUrl: '<?php echo esc_js(admin_url('admin-ajax.php')); ?>',
    nonce: '<?php echo esc_js($nonce); ?>'
};

let posCurrentTicket = null;

function posItEsc(value) {
    return String(value || '').replace(/[&<>"']/g, function(char) {
        return {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;'
        } [char];
    });
}

function posItNumber(value) {
    return Number(value || 0).toLocaleString('vi-VN');
}

function posItDate(value) {
    const raw = String(value || '').trim();
    if (!raw) return '';
    const match = raw.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}):(\d{2}))?/);
    if (!match) return raw;
    const [, y, m, d, h = '00', i = '00', s = '00'] = match;
    return `${d}/${m}/${y} ${h}:${i}:${s}`;
}

function posItApproverStatus(status) {
    const map = {
        0: {
            label: 'Chờ duyệt',
            cls: 'bg-amber-100 text-amber-700'
        },
        1: {
            label: 'Đã duyệt',
            cls: 'bg-green-100 text-green-700'
        },
        2: {
            label: 'Từ chối',
            cls: 'bg-rose-100 text-rose-700'
        }
    };
    return map[Number(status)] || {
        label: 'Không rõ',
        cls: 'bg-gray-100 text-gray-700'
    };
}

function posItTransferStatus(status) {
    const map = {
        0: {
            label: 'Chờ nhận',
            cls: 'bg-amber-100 text-amber-700'
        },
        1: {
            label: 'Đã nhận',
            cls: 'bg-green-100 text-green-700'
        },
        2: {
            label: 'Từ chối nhận',
            cls: 'bg-rose-100 text-rose-700'
        },
        3: {
            label: 'Nhận một phần',
            cls: 'bg-cyan-100 text-cyan-700'
        }
    };
    return map[Number(status)] || {
        label: 'Không rõ',
        cls: 'bg-gray-100 text-gray-700'
    };
}

async function posLoadInternalTransfers() {
    const body = new FormData();
    body.append('action', 'tgs_pos_internal_transfer_list');
    body.append('nonce', posInternalTransferConfig.nonce);
    body.append('search', document.getElementById('pos-it-search').value || '');
    body.append('direction', document.getElementById('pos-it-direction').value || 'all');
    body.append('status', document.getElementById('pos-it-status').value || '');

    const response = await fetch(posInternalTransferConfig.ajaxUrl, {
        method: 'POST',
        body,
        credentials: 'same-origin'
    });
    const json = await response.json();
    const tbody = document.getElementById('pos-it-body');

    if (!json.success || !Array.isArray(json.data?.items) || !json.data.items.length) {
        tbody.innerHTML =
            '<tr><td colspan="9" class="text-center text-gray-400 py-8">Không có phiếu nội bộ phù hợp.</td></tr>';
        return;
    }

    tbody.innerHTML = json.data.items.map(function(item) {
        const approve = posItApproverStatus(item.approver_status);
        const transfer = posItTransferStatus(item.transfer_status);
        return `
                <tr class="border-b hover:bg-gray-50">
                    <td class="py-2 pr-2 font-medium">${posItEsc(item.code)}</td>
                    <td class="py-2 pr-2">${posItEsc(item.direction_label)}</td>
                    <td class="py-2 pr-2">${posItEsc(item.partner_blog_name)}</td>
                    <td class="py-2 pr-2">${posItEsc(posItDate(item.ticket_date || item.created_at))}</td>
                    <td class="py-2 pr-2 text-right">${posItNumber(item.total_items)}</td>
                    <td class="py-2 pr-2 text-right">${posItNumber(item.total_quantity)}</td>
                    <td class="py-2 pr-2"><span class="px-2 py-0.5 rounded-full text-xs ${approve.cls}">${approve.label}</span></td>
                    <td class="py-2 pr-2"><span class="px-2 py-0.5 rounded-full text-xs ${transfer.cls}">${transfer.label}</span></td>
                    <td class="py-2 text-right">
                        <button type="button" class="px-3 py-1.5 rounded-lg border border-gray-200 text-sm text-gray-700 hover:bg-gray-50" data-pos-it-view="${item.ledger_id}">Xem</button>
                    </td>
                </tr>
            `;
    }).join('');
}

function posOpenModal() {
    const modal = document.getElementById('pos-it-modal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function posCloseModal() {
    const modal = document.getElementById('pos-it-modal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    posCurrentTicket = null;
    document.getElementById('pos-it-action-note').value = '';
}

async function posOpenTicketDetail(ledgerId) {
    posOpenModal();
    document.getElementById('pos-it-modal-loading').classList.remove('hidden');
    document.getElementById('pos-it-modal-main').classList.add('hidden');

    const body = new FormData();
    body.append('action', 'tgs_pos_internal_transfer_detail');
    body.append('nonce', posInternalTransferConfig.nonce);
    body.append('ledger_id', String(ledgerId || 0));

    const response = await fetch(posInternalTransferConfig.ajaxUrl, {
        method: 'POST',
        body,
        credentials: 'same-origin'
    });
    const json = await response.json();

    if (!json.success) {
        document.getElementById('pos-it-modal-loading').textContent = json?.data?.message ||
            'Không tải được chi tiết phiếu.';
        return;
    }

    const ticket = json.data.ticket || {};
    const items = Array.isArray(json.data.items) ? json.data.items : [];
    posCurrentTicket = ticket;

    const approve = posItApproverStatus(ticket.approver_status);
    const transfer = posItTransferStatus(ticket.transfer_status);

    document.getElementById('pos-it-modal-title').textContent = `Phiếu ${ticket.code || ''}`;
    document.getElementById('pos-it-modal-subtitle').textContent = `Ledger ID: ${ticket.ledger_id || ''}`;
    document.getElementById('pos-it-detail-direction').textContent = ticket.direction_label || '';
    document.getElementById('pos-it-detail-partner').textContent = ticket.partner_blog_name || '';
    document.getElementById('pos-it-detail-date').textContent = posItDate(ticket.ticket_date || ticket.created_at);
    document.getElementById('pos-it-detail-source').textContent = ticket.code_source || '';
    document.getElementById('pos-it-detail-note').textContent = ticket.note || '';
    document.getElementById('pos-it-detail-approver').innerHTML =
        `<span class="px-2 py-0.5 rounded-full text-xs ${approve.cls}">${approve.label}</span>`;
    document.getElementById('pos-it-detail-transfer').innerHTML =
        `<span class="px-2 py-0.5 rounded-full text-xs ${transfer.cls}">${transfer.label}</span>`;

    document.getElementById('pos-it-detail-items').innerHTML = items.length ? items.map(function(item, index) {
            return `
                <tr class="border-b">
                    <td class="py-2 px-3">${index + 1}</td>
                    <td class="py-2 px-3">${posItEsc(item.sku)}</td>
                    <td class="py-2 px-3">${posItEsc(item.name)}</td>
                    <td class="py-2 px-3">${posItEsc(item.unit_name)}</td>
                    <td class="py-2 px-3 text-right">${posItNumber(item.quantity)}</td>
                    <td class="py-2 px-3">${posItEsc(item.warehouse_zone)}</td>
                    <td class="py-2 px-3">${posItEsc(item.lot_code)}</td>
                    <td class="py-2 px-3">${posItEsc(item.exp_date)}</td>
                    <td class="py-2 px-3">${posItEsc(item.note)}</td>
                </tr>
            `;
        }).join('') :
        '<tr><td colspan="9" class="text-center text-gray-400 py-8">Phiếu chưa có dòng sản phẩm.</td></tr>';

    const approveBtn = document.getElementById('pos-it-approve-btn');
    const rejectBtn = document.getElementById('pos-it-reject-btn');
    const showAction = !!ticket.can_approve && Number(ticket.approver_status) === 0;
    approveBtn.classList.toggle('hidden', !showAction);
    rejectBtn.classList.toggle('hidden', !showAction);

    document.getElementById('pos-it-modal-loading').classList.add('hidden');
    document.getElementById('pos-it-modal-main').classList.remove('hidden');
}

async function posApproveOrReject(action) {
    if (!posCurrentTicket || !posCurrentTicket.ledger_id) return;

    const note = document.getElementById('pos-it-action-note').value || '';
    const body = new FormData();
    body.append('action', action === 'approve' ? 'tgs_pos_internal_transfer_approve' :
        'tgs_pos_internal_transfer_reject');
    body.append('nonce', posInternalTransferConfig.nonce);
    body.append('ledger_id', String(posCurrentTicket.ledger_id));
    body.append(action === 'approve' ? 'note' : 'reason', note);

    const response = await fetch(posInternalTransferConfig.ajaxUrl, {
        method: 'POST',
        body,
        credentials: 'same-origin'
    });
    const json = await response.json();

    if (!json.success) {
        alert(json?.data?.message || 'Thao tác thất bại.');
        return;
    }

    alert(json?.data?.message || (action === 'approve' ? 'Đã duyệt phiếu.' : 'Đã từ chối phiếu.'));
    posCloseModal();
    await posLoadInternalTransfers();
}

function toggleMobileMenu() {
    const sidebar = document.querySelector('.sidebar-panel');
    const overlay = document.getElementById('mobile-menu-overlay');
    if (sidebar) sidebar.classList.add('open');
    if (overlay) overlay.classList.add('active');
}

function closeMobileMenu() {
    const sidebar = document.querySelector('.sidebar-panel');
    const overlay = document.getElementById('mobile-menu-overlay');
    if (sidebar) sidebar.classList.remove('open');
    if (overlay) overlay.classList.remove('active');
}

document.addEventListener('DOMContentLoaded', function() {
    posLoadInternalTransfers();

    document.getElementById('pos-it-search').addEventListener('input', function() {
        clearTimeout(window.posItSearchTimer);
        window.posItSearchTimer = setTimeout(posLoadInternalTransfers, 250);
    });
    document.getElementById('pos-it-direction').addEventListener('change', posLoadInternalTransfers);
    document.getElementById('pos-it-status').addEventListener('change', posLoadInternalTransfers);

    document.getElementById('pos-it-body').addEventListener('click', function(event) {
        const button = event.target.closest('[data-pos-it-view]');
        if (!button) return;
        posOpenTicketDetail(button.getAttribute('data-pos-it-view'));
    });

    document.querySelectorAll('[data-it-close="1"]').forEach(function(el) {
        el.addEventListener('click', posCloseModal);
    });

    document.getElementById('pos-it-approve-btn').addEventListener('click', function() {
        posApproveOrReject('approve');
    });
    document.getElementById('pos-it-reject-btn').addEventListener('click', function() {
        posApproveOrReject('reject');
    });
});
</script>

<?php tgs_pos_layout_footer(); ?>