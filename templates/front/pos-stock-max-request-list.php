<?php
if (!defined('ABSPATH')) {
    exit;
}

$nonce = wp_create_nonce('tmd_pos_nonce');
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Stock Max Request', 'stock_max_request');
?>

<div class="flex-1 overflow-y-auto p-6">
    <div class="flex items-center justify-between mb-4">
        <div class="flex items-center gap-3">
            <button id="mobile-menu-toggle"
                class="w-10 h-10 bg-cyan-600 text-white rounded-lg flex items-center justify-center lg:hidden"
                style="background-color: var(--pos-accent);" onclick="toggleMobileMenu()">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>
            <h1 class="text-xl font-bold pos-accent mb-0">Danh sách đề nghị tồn max</h1>
        </div>
        <a href="<?php echo esc_url(home_url('pos-stock-max-request-create')); ?>" class="px-3 py-2 rounded-lg text-sm text-white" style="background-color: var(--pos-accent);">+ Tạo đề nghị</a>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="text-left text-gray-600 border-b">
                        <th class="py-2 pr-2 w-12">#</th>
                        <th class="py-2 pr-2 min-w-[170px]">Mã đề nghị</th>
                        <th class="py-2 pr-2 w-28">Số dòng</th>
                        <th class="py-2 pr-2 min-w-[170px]">Trạng thái mail</th>
                        <th class="py-2 pr-2 min-w-[170px]">Ngày tạo</th>
                        <th class="py-2 pr-2 min-w-[170px]">Gửi lúc</th>
                        <th class="py-2 pr-2">Ghi chú</th>
                    </tr>
                </thead>
                <tbody id="smr-list-body">
                    <tr>
                        <td colspan="7" class="text-center text-gray-400 py-8">Đang tải dữ liệu...</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div id="smr-toast" class="hidden fixed bottom-4 right-4 px-4 py-3 rounded-lg text-sm text-white shadow-lg z-[70]"></div>

<div id="smr-detail-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4">
    <div class="fixed inset-0 bg-black bg-opacity-40" data-close-modal="1"></div>
    <div class="relative bg-white rounded-2xl w-full max-w-5xl max-h-[90vh] overflow-hidden flex flex-col">
        <div class="px-6 py-4 border-b flex items-center justify-between">
            <h3 class="font-semibold text-gray-800">Chi tiết đề nghị tồn max</h3>
            <button type="button" class="w-10 h-10 rounded-full inline-flex items-center justify-center text-gray-500 hover:text-gray-700 hover:bg-gray-100" data-close-modal="1" aria-label="Đóng modal">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" />
                </svg>
            </button>
        </div>
        <div class="p-4 overflow-y-auto">
            <div id="smr-detail-head" class="grid grid-cols-1 md:grid-cols-3 gap-2 text-sm mb-4"></div>
            <div id="smr-detail-actions" class="mb-4"></div>
            <div id="smr-detail-debug" class="hidden mb-4"></div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="text-left text-gray-600 border-b">
                            <th class="py-2 pr-2 w-12">#</th>
                            <th class="py-2 pr-2 min-w-[140px]">SKU</th>
                            <th class="py-2 pr-2 min-w-[220px]">Tên sản phẩm</th>
                            <th class="py-2 pr-2 w-28">Max hiện tại</th>
                            <th class="py-2 pr-2 w-36">Đề xuất tồn max</th>
                            <th class="py-2 pr-2">Ghi chú</th>
                        </tr>
                    </thead>
                    <tbody id="smr-detail-body"></tbody>
                </table>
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

        #mobile-menu-toggle {
            display: flex !important;
        }
    }

    @media (min-width: 1025px) {
        #mobile-menu-toggle {
            display: none !important;
        }
    }
</style>

<script>
    const smrNonce = '<?php echo esc_js($nonce); ?>';
    const smrAjaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
    const smrState = {
        currentRequestId: 0,
        currentStatus: '',
    };

    function smrToast(message, type = 'success') {
        const box = document.getElementById('smr-toast');
        box.textContent = message || '';
        box.classList.remove('hidden');
        box.style.backgroundColor = type === 'error' ? '#dc2626' : '#059669';
        setTimeout(() => box.classList.add('hidden'), 2600);
    }

    function smrEsc(str) {
        return String(str || '').replace(/[&<>\"']/g, m => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;'
        }[m]));
    }

    function smrDate(v) {
        if (!v) return '-';
        const d = new Date(String(v).replace(' ', 'T'));
        if (Number.isNaN(d.getTime())) return String(v);
        const dd = String(d.getDate()).padStart(2, '0');
        const mm = String(d.getMonth() + 1).padStart(2, '0');
        const yy = d.getFullYear();
        const hh = String(d.getHours()).padStart(2, '0');
        const ii = String(d.getMinutes()).padStart(2, '0');
        const ss = String(d.getSeconds()).padStart(2, '0');
        return `${dd}/${mm}/${yy} (${hh}:${ii}:${ss})`;
    }

    function smrStatusBadge(status) {
        const map = {
            mailed: { text: 'Đã gửi', cls: 'bg-green-100 text-green-700' },
            mail_failed: { text: 'Gửi thất bại', cls: 'bg-red-100 text-red-700' },
            created: { text: 'Đã tạo', cls: 'bg-blue-100 text-blue-700' }
        };
        const x = map[String(status || '').toLowerCase()] || { text: status || 'Không rõ', cls: 'bg-gray-100 text-gray-700' };
        return `<span class="inline-flex px-2 py-1 rounded-full text-xs font-medium ${x.cls}">${smrEsc(x.text)}</span>`;
    }

    function smrSetDebugBox(message = '', type = 'error', meta = '') {
        const box = document.getElementById('smr-detail-debug');
        const safeMessage = smrEsc(message || '').replace(/\n/g, '<br>');
        const safeMeta = smrEsc(meta || '').replace(/\n/g, '<br>');

        if (!safeMessage) {
            box.classList.add('hidden');
            box.innerHTML = '';
            return;
        }

        const styles = type === 'success'
            ? {
                wrap: 'border border-green-200 bg-green-50',
                title: 'text-green-800',
                text: 'text-green-700',
                label: 'Thông tin gửi mail'
            }
            : {
                wrap: 'border border-red-200 bg-red-50',
                title: 'text-red-800',
                text: 'text-red-700',
                label: 'Debug lỗi gửi mail'
            };

        box.innerHTML = `
            <div class="rounded-xl p-4 ${styles.wrap}">
                <div class="text-sm font-semibold ${styles.title}">${styles.label}</div>
                <div class="text-sm mt-2 ${styles.text}">${safeMessage}</div>
                ${safeMeta ? `<div class="text-xs mt-2 text-gray-600">${safeMeta}</div>` : ''}
            </div>
        `;
        box.classList.remove('hidden');
    }

    async function smrLoadList() {
        const fd = new FormData();
        fd.append('action', 'tgs_pos_stock_max_list_requests');
        fd.append('nonce', smrNonce);

        const res = await fetch(smrAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
        const json = await res.json();
        const body = document.getElementById('smr-list-body');

        if (!json.success) {
            body.innerHTML = `<tr><td colspan="7" class="text-center text-red-500 py-8">${smrEsc(json?.data?.message || 'Không thể tải dữ liệu')}</td></tr>`;
            return;
        }

        const rows = Array.isArray(json.data?.rows) ? json.data.rows : [];
        if (!rows.length) {
            body.innerHTML = '<tr><td colspan="7" class="text-center text-gray-400 py-8">Chưa có đề nghị tồn max nào.</td></tr>';
            return;
        }

        body.innerHTML = rows.map((row, idx) => `
            <tr class="border-b last:border-b-0 hover:bg-gray-50 cursor-pointer" data-request-id="${Number(row.request_id || 0)}">
                <td class="py-2 pr-2 text-gray-500">${idx + 1}</td>
                <td class="py-2 pr-2 font-medium text-gray-700">${smrEsc(row.request_code || '')}</td>
                <td class="py-2 pr-2">${Number(row.total_items || 0)}</td>
                <td class="py-2 pr-2">${smrStatusBadge(row.status || '')}</td>
                <td class="py-2 pr-2">${smrEsc(smrDate(row.created_at || ''))}</td>
                <td class="py-2 pr-2">${smrEsc(smrDate(row.mail_sent_at || ''))}</td>
                <td class="py-2 pr-2 text-gray-600">${smrEsc(row.note || '-')}</td>
            </tr>
        `).join('');
    }

    async function smrOpenDetail(requestId) {
        if (!requestId) return;

        const fd = new FormData();
        fd.append('action', 'tgs_pos_stock_max_get_request_detail');
        fd.append('nonce', smrNonce);
        fd.append('request_id', String(requestId));

        const res = await fetch(smrAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
        const json = await res.json();
        if (!json.success) {
            alert(json?.data?.message || 'Không tải được chi tiết đề nghị.');
            return;
        }

        const header = json.data?.header || {};
        const items = Array.isArray(json.data?.items) ? json.data.items : [];
        smrState.currentRequestId = Number(header.request_id || requestId || 0);
        smrState.currentStatus = String(header.status || '').toLowerCase();

        document.getElementById('smr-detail-head').innerHTML = `
            <div><span class="text-gray-500">Mã đề nghị:</span> <strong>${smrEsc(header.request_code || '')}</strong></div>
            <div><span class="text-gray-500">Trạng thái:</span> ${smrStatusBadge(header.status || '')}</div>
            <div><span class="text-gray-500">Ngày tạo:</span> ${smrEsc(smrDate(header.created_at || ''))}</div>
            <div class="md:col-span-3"><span class="text-gray-500">Ghi chú:</span> ${smrEsc(header.note || '-')}</div>
        `;

        const actionWrap = document.getElementById('smr-detail-actions');
        if (smrState.currentStatus === 'mail_failed') {
            actionWrap.innerHTML = '<button id="smr-resend-mail" type="button" class="px-3 py-2 rounded-lg text-sm text-white" style="background-color: var(--pos-accent);">Gửi lại email</button>';
        } else {
            actionWrap.innerHTML = '';
        }

        const mailError = String(header.mail_error || '').trim();
        const mailMeta = [
            header.mail_to ? `Mail to: ${header.mail_to}` : '',
            header.mail_subject ? `Subject: ${header.mail_subject}` : '',
        ].filter(Boolean).join('\n');

        if (mailError) {
            smrSetDebugBox(mailError, 'error', mailMeta);
        } else if (smrState.currentStatus === 'mailed') {
            smrSetDebugBox('Email đã được gửi thành công.', 'success', mailMeta);
        } else {
            smrSetDebugBox('');
        }

        const tbody = document.getElementById('smr-detail-body');
        tbody.innerHTML = items.map((it, idx) => `
            <tr class="border-b last:border-b-0">
                <td class="py-2 pr-2 text-gray-500">${idx + 1}</td>
                <td class="py-2 pr-2">${smrEsc(it.product_sku || '')}</td>
                <td class="py-2 pr-2">${smrEsc(it.product_name || '')}</td>
                <td class="py-2 pr-2">${Number(it.current_max_qty || 0).toLocaleString('vi-VN')}</td>
                <td class="py-2 pr-2 font-semibold">${Number(it.proposed_max_qty || 0).toLocaleString('vi-VN')}</td>
                <td class="py-2 pr-2">${smrEsc(it.note || '-')}</td>
            </tr>
        `).join('');

        if (!items.length) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center text-gray-400 py-5">Không có dòng sản phẩm.</td></tr>';
        }
    }

    async function smrResendMail() {
        if (!smrState.currentRequestId) return;

        const btn = document.getElementById('smr-resend-mail');
        if (btn) {
            btn.disabled = true;
            btn.style.opacity = '0.65';
        }

        try {
            const fd = new FormData();
            fd.append('action', 'tgs_pos_stock_max_resend_request_mail');
            fd.append('nonce', smrNonce);
            fd.append('request_id', String(smrState.currentRequestId));

            const res = await fetch(smrAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
            const json = await res.json();

            if (!json.success) {
                throw new Error(json?.data?.message || 'Gửi lại email thất bại.');
            }

            smrSetDebugBox('Email đã được gửi lại thành công.', 'success');
            smrToast(json?.data?.message || 'Gửi lại email thành công.', 'success');
            await smrLoadList();
            await smrOpenDetail(smrState.currentRequestId);
        } catch (err) {
            smrSetDebugBox(err?.message || 'Gửi lại email thất bại.', 'error');
            smrToast(err?.message || 'Gửi lại email thất bại.', 'error');
            if (btn) {
                btn.disabled = false;
                btn.style.opacity = '1';
            }
        }
    }

    function smrCloseModal() {
        const modal = document.getElementById('smr-detail-modal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    function smrOpenModal() {
        const modal = document.getElementById('smr-detail-modal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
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

    document.addEventListener('DOMContentLoaded', () => {
        smrLoadList();

        document.addEventListener('click', e => {
            const resendBtn = e.target.closest('#smr-resend-mail');
            if (resendBtn) {
                e.preventDefault();
                smrResendMail();
                return;
            }

            const row = e.target.closest('tr[data-request-id]');
            if (row) {
                const requestId = parseInt(row.getAttribute('data-request-id') || '0', 10);
                if (requestId > 0) {
                    smrOpenModal();
                    smrOpenDetail(requestId);
                }
                return;
            }

            if (e.target.closest('[data-close-modal="1"]')) {
                smrCloseModal();
            }
        });
    });
</script>

<?php tgs_pos_layout_footer(); ?>
