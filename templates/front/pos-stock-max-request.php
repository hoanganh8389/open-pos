<?php
if (!defined('ABSPATH')) {
    exit;
}

$nonce = wp_create_nonce('tmd_pos_nonce');
if (function_exists('wp_enqueue_editor')) {
    wp_enqueue_editor();
}
$smr_default_mail_template = '<p>Xin chào quản lý,</p>'
    . '<p>Shop <strong>{{TEN_SHOP}}</strong> vừa gửi đề nghị cập nhật tồn max.</p>'
    . '<ul>'
    . '<li>Mã đề nghị: <strong>{{MA_DE_NGHI}}</strong></li>'
    . '<li>Số lượng sản phẩm: <strong>{{SO_DONG_SAN_PHAM}}</strong></li>'
    . '<li>Ghi chú: {{GHI_CHU}}</li>'
    . '</ul>'
    . '<p>Vui lòng kiểm tra file đính kèm và import vào màn hình quản trị tồn kho nếu đồng ý.</p>';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Stock Max Request Create', 'stock_max_request');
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
            <h1 class="text-xl font-bold pos-accent mb-0">Tạo đề nghị cập nhật tồn max</h1>
        </div>
        <a href="<?php echo esc_url(home_url('pos-stock-max-request')); ?>" class="text-sm text-gray-500 hover:text-gray-700">← Danh sách đề nghị</a>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
        <div class="lg:col-span-2 bg-white rounded-xl shadow-sm border border-gray-200 p-4">
            <h2 class="text-sm font-semibold text-gray-700 mb-3">Thông tin đề nghị</h2>
            <div class="grid grid-cols-1 gap-3">
                <div>
                    <label class="text-xs text-gray-600">Nội dung email gửi quản lý</label>
                    <div class="mt-1 border border-gray-200 rounded-lg p-2 bg-white">
                        <?php
                        if (function_exists('wp_editor')) {
                            wp_editor(
                                $smr_default_mail_template,
                                'smr-mail-body-editor',
                                [
                                    'textarea_name' => 'smr_mail_body_editor',
                                    'textarea_rows' => 10,
                                    'media_buttons' => false,
                                    'teeny' => true,
                                    'quicktags' => true,
                                    'tinymce' => [
                                        'branding' => false,
                                        'menubar' => false,
                                        'statusbar' => false,
                                        'toolbar1' => 'formatselect,bold,italic,underline,bullist,numlist,blockquote,link,unlink,undo,redo',
                                    ],
                                ]
                            );
                        } else {
                            ?>
                            <textarea id="smr-mail-body-editor" rows="10" class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm"><?php echo esc_textarea($smr_default_mail_template); ?></textarea>
                            <?php
                        }
                        ?>
                    </div>
                    <p class="text-xs text-gray-500 mt-1">Bạn có thể sửa thủ công. Các biến giữ lại trong mẫu sẽ được tự động thay khi gửi: {{TEN_SHOP}}, {{MA_DE_NGHI}}, {{SO_DONG_SAN_PHAM}}, {{GHI_CHU}}.</p>
                </div>
            </div>
            <p class="text-xs text-gray-500 mt-2">Hệ thống tự động xuất file 5 cột (SKU, Tên, Tồn min, Tồn max, Ghi chú). Tồn min luôn = 0.</p>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
            <h2 class="text-sm font-semibold text-gray-700 mb-3">Tìm sản phẩm</h2>
            <div class="relative">
                <input id="smr-search" type="text" class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm"
                    placeholder="Nhập SKU hoặc tên sản phẩm...">
                <div id="smr-search-results" class="hidden absolute z-10 w-full mt-1 bg-white border border-gray-200 rounded-lg shadow-lg max-h-72 overflow-y-auto"></div>
            </div>
            <p class="text-xs text-gray-500 mt-2">Mỗi dòng sản phẩm chỉ được chọn 1 lần.</p>
            <div>
                <label class="text-xs text-gray-600">Ghi chú</label>
                <textarea id="smr-request-note" rows="2" class="w-full mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm" placeholder="Lý do đề nghị thay đổi tồn max..."></textarea>
            </div>
            <div>
                <label class="text-xs text-gray-600">Email người nhận (có thể nhiều email)</label>
                <div class="mt-1 border border-gray-200 rounded-lg px-2 py-2">
                    <div id="smr-recipient-tags" class="flex flex-wrap gap-2 mb-2"></div>
                    <input id="smr-recipient-input" type="text" class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm"
                        placeholder="Nhập email rồi nhấn Enter (vd: a@abc.com, b@abc.com)">
                </div>
                <p class="text-xs text-gray-500 mt-1">Để trống sẽ dùng email quản lý mặc định từ hệ thống.</p>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
        <div class="overflow-x-auto pos-table-scroll-frame">
            <table class="min-w-full text-sm pos-table-sticky-head">
                <thead>
                    <tr class="text-left text-gray-600 border-b">
                        <th class="py-2 pr-2 w-12">#</th>
                        <th class="py-2 pr-2 min-w-[170px]">SKU</th>
                        <th class="py-2 pr-2 min-w-[260px]">Tên sản phẩm</th>
                        <th class="py-2 pr-2 w-28">Max hiện tại</th>
                        <th class="py-2 pr-2 w-36">Đề xuất tồn max</th>
                        <th class="py-2 pr-2 min-w-[200px]">Ghi chú dòng</th>
                        <th class="py-2 w-16"></th>
                    </tr>
                </thead>
                <tbody id="smr-items">
                    <tr id="smr-empty-row">
                        <td colspan="7" class="text-center text-gray-400 py-6">Chưa có sản phẩm. Hãy tìm và chọn sản phẩm ở khung bên trên.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pt-4 border-t border-gray-100 mt-4">
            <div class="text-sm text-gray-600">Tổng số dòng: <strong id="smr-total-items">0</strong></div>
            <button id="smr-submit" type="button" class="px-4 py-2 rounded-lg text-white text-sm font-medium"
                style="background-color: var(--pos-accent);">Tạo đề nghị và gửi mail</button>
        </div>
    </div>

    <div id="smr-toast" class="hidden fixed bottom-4 right-4 px-4 py-3 rounded-lg text-sm text-white shadow-lg"></div>
</div>

<div class="mobile-menu-overlay" id="mobile-menu-overlay" onclick="closeMobileMenu()"></div>

<style>
    .pos-table-scroll-frame {
        max-height: min(62vh, 700px);
        overflow: auto;
    }

    .pos-table-sticky-head thead tr:first-child th {
        position: sticky;
        top: 0;
        z-index: 20;
        background: #fff;
    }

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
        rowSeed: 0,
        timer: null,
        recipients: [],
    };

    function smrToast(message, type = 'success') {
        const box = document.getElementById('smr-toast');
        box.textContent = message || '';
        box.classList.remove('hidden');
        box.style.backgroundColor = type === 'error' ? '#dc2626' : '#059669';
        setTimeout(() => box.classList.add('hidden'), 2500);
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

    function smrFindRowBySku(sku) {
        const rows = document.querySelectorAll('#smr-items tr[data-row-id]');
        for (const tr of rows) {
            const v = tr.querySelector('.smr-sku')?.value || '';
            if (v === sku) return tr;
        }
        return null;
    }

    function smrReindexRows() {
        const rows = document.querySelectorAll('#smr-items tr[data-row-id]');
        rows.forEach((tr, idx) => {
            const no = tr.querySelector('.smr-no');
            if (no) no.textContent = String(idx + 1);
        });
        document.getElementById('smr-total-items').textContent = String(rows.length);

        const empty = document.getElementById('smr-empty-row');
        if (rows.length === 0 && !empty) {
            document.getElementById('smr-items').innerHTML = '<tr id="smr-empty-row"><td colspan="7" class="text-center text-gray-400 py-6">Chưa có sản phẩm. Hãy tìm và chọn sản phẩm ở khung bên trên.</td></tr>';
        }
    }

    function smrAddRow(row) {
        if (!row || !row.sku) return;
        if (smrFindRowBySku(row.sku)) {
            smrToast('Sản phẩm đã tồn tại trong đề nghị.', 'error');
            return;
        }

        const tbody = document.getElementById('smr-items');
        const empty = document.getElementById('smr-empty-row');
        if (empty) empty.remove();

        smrState.rowSeed += 1;
        const tr = document.createElement('tr');
        tr.className = 'border-b last:border-b-0';
        tr.setAttribute('data-row-id', String(smrState.rowSeed));
        tr.innerHTML = `
            <td class="py-2 pr-2 text-gray-500 smr-no"></td>
            <td class="py-2 pr-2"><input class="smr-sku w-full border border-gray-200 rounded-lg px-2 py-1.5 bg-gray-50 text-gray-700" readonly value="${smrEsc(row.sku)}"></td>
            <td class="py-2 pr-2"><input class="smr-name w-full border border-gray-200 rounded-lg px-2 py-1.5 bg-gray-50 text-gray-700" readonly value="${smrEsc(row.name || '')}"></td>
            <td class="py-2 pr-2"><input class="smr-current-max w-full border border-gray-200 rounded-lg px-2 py-1.5 bg-gray-50 text-gray-700 text-right" readonly value="${smrEsc(row.current_max_qty || 0)}"></td>
            <td class="py-2 pr-2"><input type="number" min="0" step="1" class="smr-proposed-max w-full border border-gray-200 rounded-lg px-2 py-1.5 text-right" value="${smrEsc(row.current_max_qty || 0)}"></td>
            <td class="py-2 pr-2"><input class="smr-note w-full border border-gray-200 rounded-lg px-2 py-1.5" placeholder="Ghi chú" value=""></td>
            <td class="py-2 text-center"><button type="button" class="smr-del text-red-500 hover:text-red-700">Xóa</button></td>
        `;
        tbody.appendChild(tr);
        smrReindexRows();
    }

    async function smrSearchProducts(keyword) {
        const fd = new FormData();
        fd.append('action', 'tgs_pos_stock_max_search_products');
        fd.append('nonce', smrNonce);
        fd.append('query', keyword || '');
        fd.append('limit', '20');

        const res = await fetch(smrAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
        const json = await res.json();
        if (!json.success) return [];
        return Array.isArray(json.data?.rows) ? json.data.rows : [];
    }

    function smrRenderSearchResults(rows) {
        const box = document.getElementById('smr-search-results');
        if (!rows.length) {
            box.classList.add('hidden');
            box.innerHTML = '';
            return;
        }

        box.innerHTML = rows.map(row => {
            const sku = smrEsc(row.sku || '');
            const name = smrEsc(row.name || '');
            const max = smrEsc(row.current_max_qty || 0);
            return `
                <button type="button" class="smr-pick-item w-full text-left px-3 py-2 hover:bg-gray-50 border-b last:border-b-0"
                    data-sku="${sku}" data-name="${name}" data-current-max="${max}">
                    <div class="text-sm font-medium text-gray-800">${name}</div>
                    <div class="text-xs text-gray-500">SKU: ${sku} | Tồn max hiện tại: ${Number(row.current_max_qty || 0).toLocaleString('vi-VN')}</div>
                </button>
            `;
        }).join('');

        box.classList.remove('hidden');
    }

    function smrCollectItems() {
        const rows = document.querySelectorAll('#smr-items tr[data-row-id]');
        const items = [];

        rows.forEach(tr => {
            const sku = (tr.querySelector('.smr-sku')?.value || '').trim();
            const name = (tr.querySelector('.smr-name')?.value || '').trim();
            const proposed = parseFloat(tr.querySelector('.smr-proposed-max')?.value || '0') || 0;
            const note = (tr.querySelector('.smr-note')?.value || '').trim();

            if (sku) {
                items.push({
                    sku,
                    name,
                    proposed_max_qty: proposed < 0 ? 0 : proposed,
                    note,
                });
            }
        });

        return items;
    }

    function smrIsValidEmail(email) {
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(email || '').trim());
    }

    function smrRenderRecipients() {
        const box = document.getElementById('smr-recipient-tags');
        if (!box) return;

        if (!smrState.recipients.length) {
            box.innerHTML = '';
            return;
        }

        box.innerHTML = smrState.recipients.map((email, idx) => {
            return `
                <span class="inline-flex items-center gap-1 text-xs bg-cyan-50 text-cyan-800 border border-cyan-200 rounded-full px-2 py-1">
                    ${smrEsc(email)}
                    <button type="button" class="smr-recipient-remove text-cyan-700 hover:text-cyan-900" data-idx="${idx}">x</button>
                </span>
            `;
        }).join('');
    }

    function smrAddRecipientRaw(rawValue) {
        const chunks = String(rawValue || '').split(/[\s,;]+/).map(s => s.trim()).filter(Boolean);
        if (!chunks.length) return;

        let added = 0;
        for (const chunk of chunks) {
            const email = chunk.toLowerCase();
            if (!smrIsValidEmail(email)) {
                smrToast('Email không hợp lệ: ' + chunk, 'error');
                continue;
            }
            if (smrState.recipients.includes(email)) {
                continue;
            }
            smrState.recipients.push(email);
            added += 1;
        }

        if (added > 0) {
            smrRenderRecipients();
        }
    }

    async function smrSubmit() {
        const items = smrCollectItems();
        if (!items.length) {
            smrToast('Vui lòng chọn ít nhất 1 sản phẩm.', 'error');
            return;
        }

        const reqNote = (document.getElementById('smr-request-note').value || '').trim();
        let mailBodyHtml = '';
        if (window.tinymce && tinymce.get('smr-mail-body-editor')) {
            mailBodyHtml = tinymce.get('smr-mail-body-editor').getContent();
        } else {
            const editorEl = document.getElementById('smr-mail-body-editor');
            mailBodyHtml = editorEl ? (editorEl.value || '') : '';
        }

        const btn = document.getElementById('smr-submit');
        btn.disabled = true;
        btn.style.opacity = '0.65';

        try {
            const fd = new FormData();
            fd.append('action', 'tgs_pos_stock_max_create_request');
            fd.append('nonce', smrNonce);
            fd.append('note', reqNote);
            fd.append('items', JSON.stringify(items));
            fd.append('mail_to', JSON.stringify(smrState.recipients));
            fd.append('mail_body_html', mailBodyHtml || '');

            const res = await fetch(smrAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
            const json = await res.json();

            if (!json.success) {
                throw new Error(json?.data?.message || 'Không thể tạo đề nghị tồn max.');
            }

            smrToast(json?.data?.message || 'Đã tạo đề nghị tồn max.', 'success');
            setTimeout(() => {
                window.location.href = '<?php echo esc_js(home_url('pos-stock-max-request')); ?>';
            }, 500);
        } catch (err) {
            smrToast(err?.message || 'Không thể tạo đề nghị tồn max.', 'error');
        } finally {
            btn.disabled = false;
            btn.style.opacity = '1';
        }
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
        const searchInput = document.getElementById('smr-search');
        const resultBox = document.getElementById('smr-search-results');
        const tbody = document.getElementById('smr-items');
        const recipientInput = document.getElementById('smr-recipient-input');

        smrRenderRecipients();

        recipientInput.addEventListener('keydown', e => {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            const raw = recipientInput.value || '';
            if (!raw.trim()) return;
            smrAddRecipientRaw(raw);
            recipientInput.value = '';
        });

        recipientInput.addEventListener('blur', () => {
            const raw = recipientInput.value || '';
            if (!raw.trim()) return;
            smrAddRecipientRaw(raw);
            recipientInput.value = '';
        });

        searchInput.addEventListener('input', () => {
            const keyword = (searchInput.value || '').trim();
            clearTimeout(smrState.timer);

            smrState.timer = setTimeout(async () => {
                if (!keyword) {
                    smrRenderSearchResults([]);
                    return;
                }

                const rows = await smrSearchProducts(keyword);
                smrRenderSearchResults(rows);
            }, 260);
        });

        searchInput.addEventListener('focus', async () => {
            const keyword = (searchInput.value || '').trim();
            if (!keyword) return;
            const rows = await smrSearchProducts(keyword);
            smrRenderSearchResults(rows);
        });

        document.addEventListener('click', e => {
            const pick = e.target.closest('.smr-pick-item');
            if (pick) {
                smrAddRow({
                    sku: pick.getAttribute('data-sku') || '',
                    name: pick.getAttribute('data-name') || '',
                    current_max_qty: Number(pick.getAttribute('data-current-max') || 0),
                });
                smrRenderSearchResults([]);
                searchInput.value = '';
                return;
            }

            if (!resultBox.contains(e.target) && e.target !== searchInput) {
                resultBox.classList.add('hidden');
            }
        });

        tbody.addEventListener('click', e => {
            const del = e.target.closest('.smr-del');
            if (!del) return;
            const tr = del.closest('tr[data-row-id]');
            if (tr) tr.remove();
            smrReindexRows();
        });

        document.addEventListener('click', e => {
            const removeBtn = e.target.closest('.smr-recipient-remove');
            if (!removeBtn) return;
            const idx = Number(removeBtn.getAttribute('data-idx'));
            if (Number.isInteger(idx) && idx >= 0 && idx < smrState.recipients.length) {
                smrState.recipients.splice(idx, 1);
                smrRenderRecipients();
            }
        });

        document.getElementById('smr-submit').addEventListener('click', smrSubmit);
    });
</script>

<?php tgs_pos_layout_footer(); ?>
