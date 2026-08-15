(function () {
    'use strict';

    var configNode = document.getElementById('pos-bctk-config');
    var config = configNode ? JSON.parse(configNode.textContent || '{}') : {};
    var settings = window.posBctkReports || {};
    var body = document.getElementById('pos-bctk-body');
    var foot = document.getElementById('pos-bctk-foot');
    var count = document.getElementById('pos-bctk-count');
    var from = document.getElementById('pos-bctk-from');
    var to = document.getElementById('pos-bctk-to');
    var search = document.getElementById('pos-bctk-search');
    var kind = document.getElementById('pos-bctk-kind');
    var detailModal = document.getElementById('order-detail-modal');
    var detailLoading = document.getElementById('order-detail-loading');
    var detailBody = document.getElementById('order-detail-body');
    var detailTitle = document.getElementById('order-detail-title');
    var detailCache = {};
    var currentOrderDetail = null;

    /**
     * Dải nhắc phiếu cha ↔ phiếu tách mã Z, giống hệt màn Đơn hàng.
     * Đơn có tách bill mà chỉ hoàn/đối chiếu một phiếu là sót hàng.
     */
    function renderRelatedTickets(detail) {
        var box = document.getElementById('order-detail-related');
        if (!box) return;

        var child = detail && detail.promo_split ? detail.promo_split : null;
        var parent = detail && detail.parent_sale ? detail.parent_sale : null;

        if (!child && !parent) {
            box.classList.add('hidden');
            box.innerHTML = '';
            return;
        }

        var parts = [];
        if (child) {
            parts.push('<div><span class="font-bold">Đơn này có phiếu khuyến mãi tách riêng:</span> '
                + '<span class="font-mono font-semibold">' + String(child.sale_code || '') + '</span>'
                + ' — hoàn hàng thì nhớ xem cả phiếu đó.</div>');
        }
        if (parent) {
            parts.push('<div><span class="font-bold">Đây là phiếu khuyến mãi (mã Z).</span> Phiếu bán gốc là '
                + '<span class="font-mono font-semibold">' + String(parent.sale_code || '') + '</span>.</div>');
        }

        box.innerHTML = parts.join('');
        box.classList.remove('hidden');
    }
    var noteModal = document.getElementById('report-order-note-modal');
    var returnModal = document.getElementById('report-return-modal');
    var returnItems = [];
    var returnSaleLedgerId = 0;
    var returnAllowedWorkingDays = 3;
    var today = new Date().toISOString().slice(0, 10);

    from.value = today;
    to.value = today;

    function esc(value) {
        var node = document.createElement('span');
        node.textContent = value == null ? '' : String(value);
        return node.innerHTML;
    }

    function num(value) {
        return Number(value || 0).toLocaleString('vi-VN');
    }

    function money(value) {
        return num(value) + ' \u0111';
    }

    function display(value, column) {
        if (column.money) return value === '' || value == null ? '' : money(value);
        if (column.number) return num(value);
        if (column.key === 'tra_lai') return value ? 'C\u00f3' : '';
        var text = String(value == null ? '' : value);
        return /^\d{4}-\d{2}-\d{2}T/.test(text) ? text.replace('T', ' ') : text;
    }

    function colspan() {
        return config.columns.length + 1;
    }

    function cell(key, value, classes) {
        return '<td data-bctk-key="' + esc(key) + '" class="px-2 py-1 ' + (classes || '') + '" title="' + esc(value) + '">' + esc(value) + '</td>';
    }

    function render(rows) {
        if (count) count.textContent = rows.length.toLocaleString('vi-VN') + ' ' + (config.count || 'd\u00f2ng');

        if (!rows.length) {
            body.innerHTML = '<tr><td colspan="' + colspan() + '" class="px-3 py-8 text-center text-slate-500">Kh\u00f4ng c\u00f3 d\u1eef li\u1ec7u.</td></tr>';
            foot.classList.add('hidden');
            return;
        }

        body.innerHTML = rows.map(function (row, rowIndex) {
            var orderId = Number(row.sale_ledger_id || 0);
            var rowAttrs = config.orderDetails && orderId > 0
                ? ' data-order-id="' + orderId + '" class="cursor-pointer hover:bg-blue-50" tabindex="0" role="button" title="Bấm để xem chi tiết phiếu"'
                : '';
            return '<tr' + rowAttrs + '>' + cell('stt', (rowIndex + 1).toLocaleString('vi-VN'), 'pos-bctk-stt text-right') + config.columns.map(function (column) {
                var align = column.money || column.number ? ' text-right' : '';
                return cell(column.key, display(row[column.key], column), align);
            }).join('') + '</tr>';
        }).join('');

        var totals = {};
        (config.totals || []).forEach(function (key) {
            totals[key] = rows.reduce(function (sum, row) {
                return sum + Number(row[key] || 0);
            }, 0);
        });

        foot.innerHTML = '<tr>' + cell('stt', 'T\u1ed5ng', 'pos-bctk-stt') + config.columns.map(function (column) {
            return cell(column.key, totals[column.key] !== undefined ? (column.money ? money(totals[column.key]) : num(totals[column.key])) : '', 'text-right');
        }).join('') + '</tr>';
        foot.classList.remove('hidden');
    }

    function closeOrderDetail() {
        if (!detailModal) return;
        detailModal.classList.add('hidden');
        detailModal.classList.remove('flex');
        currentOrderDetail = null;
    }

    function returnDeadline(createdAt) {
        var saleDate = new Date(String(createdAt || '').replace(' ', 'T'));
        if (Number.isNaN(saleDate.getTime())) return null;
        var deadline = new Date(saleDate.getFullYear(), saleDate.getMonth(), saleDate.getDate());
        var added = 0;
        while (added < returnAllowedWorkingDays) {
            deadline.setDate(deadline.getDate() + 1);
            if ([1, 2, 3, 4, 5, 6].indexOf(deadline.getDay()) !== -1) added += 1;
        }
        deadline.setHours(23, 59, 59, 999);
        return deadline;
    }

    function updateOrderActions() {
        var markButton = document.getElementById('mark-printed-btn');
        var returnButton = document.getElementById('detail-return-btn');
        if (markButton) markButton.classList.toggle('hidden', !currentOrderDetail || Number(currentOrderDetail.printed || 0) === 1);
        if (!returnButton) return;

        var deadline = currentOrderDetail ? returnDeadline(currentOrderDetail.created_at) : null;
        var hasReturn = !!currentOrderDetail && Number(currentOrderDetail.has_return || 0) > 0;
        var expired = !deadline || Date.now() > deadline.getTime();
        returnButton.disabled = !currentOrderDetail || hasReturn || expired;
        returnButton.textContent = hasReturn ? 'Đã hoàn hàng' : (expired ? 'Hết hạn hoàn' : 'Hoàn hàng');
        returnButton.classList.toggle('opacity-50', returnButton.disabled);
        returnButton.classList.toggle('cursor-not-allowed', returnButton.disabled);
        returnButton.title = deadline
            ? 'Được hoàn đến hết ' + deadline.toLocaleString('vi-VN', {
                day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit'
            }) + '.'
            : 'Không xác định được hạn hoàn hàng.';
    }

    function fetchOrderDetail(orderId) {
        if (detailCache[orderId]) return Promise.resolve(detailCache[orderId]);

        var data = new FormData();
        data.append('action', 'tgs_pos_get_order_detail');
        data.append('nonce', settings.nonce || '');
        data.append('order_id', String(orderId));

        return fetch(settings.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (response) { return response.json(); })
            .then(function (response) {
                if (!response.success || !response.data) {
                    throw new Error(response.data && response.data.message ? response.data.message : 'Không tải được chi tiết phiếu.');
                }
                detailCache[orderId] = response.data;
                return response.data;
            });
    }

    function openOrderDetail(orderId) {
        if (!detailModal || !detailBody || !detailLoading || orderId <= 0) return;
        detailModal.classList.remove('hidden');
        detailModal.classList.add('flex');
        currentOrderDetail = null;
        renderRelatedTickets(null);
        updateOrderActions();
        if (detailTitle) detailTitle.textContent = 'Chi tiết phiếu bán hàng';
        detailLoading.textContent = 'Đang tải chi tiết...';
        detailLoading.classList.remove('hidden', 'text-rose-600');
        detailBody.classList.add('hidden');
        detailBody.innerHTML = '';

        fetchOrderDetail(orderId).then(function (detail) {
            if (!window.TGSReceiptTemplate || typeof window.TGSReceiptTemplate.generate !== 'function') {
                throw new Error('Không tải được mẫu phiếu bán hàng.');
            }
            if (detailTitle) {
                detailTitle.textContent = 'Chi tiết phiếu bán hàng' + (detail.code ? ' · ' + detail.code : '');
            }
            currentOrderDetail = detail;
            detailBody.innerHTML = window.TGSReceiptTemplate.generate(detail, config.store || {});
            renderRelatedTickets(detail);
            detailLoading.classList.add('hidden');
            detailBody.classList.remove('hidden');
            updateOrderActions();
        }).catch(function (error) {
            detailLoading.textContent = error.message || 'Không tải được chi tiết phiếu.';
            detailLoading.classList.add('text-rose-600');
        });
    }

    function reprintOrder() {
        if (!currentOrderDetail || !window.TGSReceiptTemplate) return;
        var content = window.TGSReceiptTemplate.generate(currentOrderDetail, config.store || {});
        window.TGSReceiptTemplate.printHtmlContent(content, {
            title: currentOrderDetail.code || 'Hóa đơn'
        }).then(function (didPrint) {
            if (!didPrint) alert('Trình duyệt đang chặn cửa sổ in. Hãy cho phép popup rồi thử lại.');
        });
    }

    function markOrderPrinted() {
        if (!currentOrderDetail || Number(currentOrderDetail.printed || 0) === 1) return;
        var orderId = Number(currentOrderDetail.id || 0);
        var data = new FormData();
        data.append('action', 'tgs_pos_mark_order_printed');
        data.append('nonce', settings.nonce || '');
        data.append('ledger_id', String(orderId));
        fetch(settings.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (response) { return response.json(); })
            .then(function (response) {
                if (!response.success) throw new Error(response.data && response.data.message ? response.data.message : 'Không thể đánh dấu đã in.');
                currentOrderDetail.printed = 1;
                if (detailCache[orderId]) detailCache[orderId].printed = 1;
                updateOrderActions();
            })
            .catch(function (error) { alert(error.message); });
    }

    function openOrderNote() {
        if (!currentOrderDetail || !noteModal) return;
        document.getElementById('report-order-note-code').textContent = currentOrderDetail.code || ('#' + currentOrderDetail.id);
        document.getElementById('report-order-note-input').value = currentOrderDetail.order_note || '';
        noteModal.classList.remove('hidden');
        noteModal.classList.add('flex');
        document.getElementById('report-order-note-input').focus();
    }

    function closeOrderNote() {
        if (!noteModal) return;
        noteModal.classList.add('hidden');
        noteModal.classList.remove('flex');
    }

    function saveOrderNote() {
        if (!currentOrderDetail) return;
        var saveButton = document.getElementById('report-order-note-save');
        var data = new FormData();
        data.append('action', 'tgs_pos_update_order_note');
        data.append('nonce', settings.nonce || '');
        data.append('ledger_id', String(currentOrderDetail.id || 0));
        data.append('order_note', document.getElementById('report-order-note-input').value || '');
        saveButton.disabled = true;
        saveButton.textContent = 'Đang lưu...';
        fetch(settings.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (response) { return response.json(); })
            .then(function (response) {
                if (!response.success) throw new Error(response.data && response.data.message ? response.data.message : 'Không lưu được ghi chú.');
                currentOrderDetail.order_note = String(response.data.order_note || '');
                detailCache[currentOrderDetail.id] = currentOrderDetail;
                if (detailBody && window.TGSReceiptTemplate) {
                    detailBody.innerHTML = window.TGSReceiptTemplate.generate(currentOrderDetail, config.store || {});
                }
                closeOrderNote();
            })
            .catch(function (error) { alert(error.message); })
            .finally(function () {
                saveButton.disabled = false;
                saveButton.textContent = 'Lưu ghi chú';
            });
    }

    function renderReturnItems(items) {
        if (!items.length) return '<p class="py-4 text-center text-sm text-slate-500">Không có sản phẩm nào.</p>';
        if (items.every(function (item) { return Number(item.remaining_qty || 0) <= 0; })) {
            return '<p class="py-4 text-center text-sm text-amber-700">Đơn này đã hoàn toàn bộ sản phẩm.</p>';
        }
        return items.map(function (item, index) {
            var remaining = Number(item.remaining_qty || 0);
            return '<div class="rounded-lg border border-slate-300 p-3 ' + (remaining <= 0 ? 'opacity-50' : '') + '">' +
                '<div class="flex items-start justify-between gap-3">' +
                    '<div class="min-w-0"><div class="truncate text-sm font-medium text-slate-900" title="' + esc(item.product_name || '') + '">' + esc(item.product_name || 'Sản phẩm') + '</div>' +
                    '<div class="text-sm text-slate-500">Bán: ' + num(item.sold_qty) + ' | Đã hoàn: ' + num(item.returned_qty) + ' | Còn lại: <strong>' + num(remaining) + '</strong></div></div>' +
                    '<label class="text-sm text-slate-500">Số lượng hoàn<input type="number" min="0" max="' + remaining + '" value="0" data-return-item-index="' + index + '" class="mt-1 block w-24 rounded-lg border border-slate-300 px-2 py-2 text-right text-sm" ' + (remaining <= 0 ? 'disabled' : '') + '></label>' +
                '</div></div>';
        }).join('');
    }

    function closeReturnModal() {
        if (!returnModal) return;
        returnModal.classList.add('hidden');
        returnModal.classList.remove('flex');
        returnItems = [];
        returnSaleLedgerId = 0;
    }

    function openReturnModal(orderDetail) {
        orderDetail = orderDetail || currentOrderDetail;
        if (!orderDetail || !returnModal) return;
        returnSaleLedgerId = Number(orderDetail.id || 0);
        var returnBody = document.getElementById('report-return-body');
        var errorBox = document.getElementById('report-return-error');
        var submitButton = document.getElementById('report-return-submit');
        errorBox.classList.add('hidden');
        errorBox.textContent = '';
        returnBody.innerHTML = '<p class="py-6 text-center text-slate-500">Đang tải dữ liệu...</p>';
        submitButton.disabled = true;
        returnModal.classList.remove('hidden');
        returnModal.classList.add('flex');

        var data = new FormData();
        data.append('action', 'tgs_pos_prepare_return_order');
        data.append('nonce', settings.nonce || '');
        data.append('blog_id', String(config.blogId || ''));
        data.append('sale_ledger_id', String(returnSaleLedgerId));
        fetch(settings.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (response) { return response.json(); })
            .then(function (response) {
                if (!response.success) throw new Error(response.data && response.data.message ? response.data.message : 'Không tải được dữ liệu đơn.');
                returnItems = Array.isArray(response.data.items) ? response.data.items : [];
                returnBody.innerHTML = renderReturnItems(returnItems);
                submitButton.disabled = returnItems.every(function (item) { return Number(item.remaining_qty || 0) <= 0; });
            })
            .catch(function (error) {
                returnBody.innerHTML = '';
                errorBox.textContent = error.message;
                errorBox.classList.remove('hidden');
            });
    }

    function openReturnFromDetail() {
        if (!currentOrderDetail || document.getElementById('detail-return-btn').disabled) return;
        var orderDetail = currentOrderDetail;
        closeOrderDetail();
        openReturnModal(orderDetail);
    }

    function submitReturn() {
        var errorBox = document.getElementById('report-return-error');
        var submitButton = document.getElementById('report-return-submit');
        var selected = [];
        errorBox.classList.add('hidden');
        returnItems.forEach(function (item, index) {
            var input = document.querySelector('[data-return-item-index="' + index + '"]');
            var quantity = input ? parseInt(input.value || '0', 10) : 0;
            if (quantity <= 0) return;
            selected.push({
                source_item_id: item.source_item_id,
                local_product_name_id: item.local_product_name_id,
                return_qty: quantity,
                price: item.price || 0,
                is_tracking: item.is_tracking || 0,
                lot_ids_to_return: []
            });
        });
        if (!selected.length) {
            errorBox.textContent = 'Vui lòng nhập số lượng hoàn cho ít nhất một sản phẩm.';
            errorBox.classList.remove('hidden');
            return;
        }

        submitButton.disabled = true;
        submitButton.textContent = 'Đang xử lý...';
        var data = new FormData();
        data.append('action', 'tgs_pos_commit_return_order');
        data.append('nonce', settings.nonce || '');
        data.append('blog_id', String(config.blogId || ''));
        data.append('sale_ledger_id', String(returnSaleLedgerId));
        data.append('return_items', JSON.stringify(selected));
        data.append('reason', document.getElementById('report-return-reason').value.trim());
        data.append('payment_method', document.getElementById('report-return-payment').value || 'cash');
        data.append('idempotency_key', 'ret_' + returnSaleLedgerId + '_' + Date.now());
        fetch(settings.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (response) { return response.json(); })
            .then(function (response) {
                if (!response.success) throw new Error(response.data && response.data.message ? response.data.message : 'Hoàn hàng thất bại.');
                delete detailCache[returnSaleLedgerId];
                var taxAdjustment = response.data && response.data.tax_adjustment ? response.data.tax_adjustment : { status: 'not_required' };
                var taxStatus = taxAdjustment.status || 'not_required';
                var message = response.data.message || 'Đã hoàn hàng thành công.';
                closeReturnModal();
                if (taxStatus !== 'not_required' && window.TGSReturnTaxPreview && typeof window.TGSReturnTaxPreview.open === 'function') {
                    window.TGSReturnTaxPreview.open(taxAdjustment);
                } else {
                    alert((taxStatus === 'error' || taxStatus === 'blocked')
                        ? message + '\n\nLưu ý: kho và tiền đã hoàn thành; kế toán cần xử lý trạng thái hóa đơn nêu trên.'
                        : message);
                }
                load();
            })
            .catch(function (error) {
                errorBox.textContent = error.message;
                errorBox.classList.remove('hidden');
            })
            .finally(function () {
                submitButton.disabled = false;
                submitButton.textContent = 'Xác nhận hoàn';
            });
    }

    function load() {
        body.innerHTML = '<tr><td colspan="' + colspan() + '" class="px-3 py-8 text-center text-slate-500">\u0110ang t\u1ea3i d\u1eef li\u1ec7u...</td></tr>';

        var data = new FormData();
        data.append('action', config.action);
        data.append('nonce', settings.nonce || '');
        data.append('from', from.value);
        data.append('to', to.value);
        data.append('search', search.value || '');
        if (kind) data.append('kind', kind.value);

        fetch(settings.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (response) { return response.json(); })
            .then(function (response) {
                if (!response.success) throw new Error(response.data && response.data.message ? response.data.message : 'Kh\u00f4ng th\u1ec3 t\u1ea3i b\u00e1o c\u00e1o.');
                render(Array.isArray(response.data.rows) ? response.data.rows : []);
            })
            .catch(function (error) {
                body.innerHTML = '<tr><td colspan="' + colspan() + '" class="px-3 py-8 text-center text-rose-600">' + esc(error.message) + '</td></tr>';
                foot.classList.add('hidden');
                if (count) count.textContent = 'L\u1ed7i t\u1ea3i d\u1eef li\u1ec7u';
            });
    }

    document.getElementById('pos-bctk-refresh').addEventListener('click', load);
    document.getElementById('pos-bctk-search-btn').addEventListener('click', load);
    search.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') load();
    });
    if (kind) kind.addEventListener('change', load);
    if (config.orderDetails) {
        body.addEventListener('click', function (event) {
            var row = event.target.closest('tr[data-order-id]');
            if (!row || !body.contains(row)) return;
            openOrderDetail(Number(row.getAttribute('data-order-id') || 0));
        });
        body.addEventListener('keydown', function (event) {
            if (event.key !== 'Enter' && event.key !== ' ') return;
            var row = event.target.closest('tr[data-order-id]');
            if (!row || !body.contains(row)) return;
            event.preventDefault();
            openOrderDetail(Number(row.getAttribute('data-order-id') || 0));
        });
        document.querySelectorAll('[data-order-detail-close]').forEach(function (button) {
            button.addEventListener('click', closeOrderDetail);
        });
        document.getElementById('reprint-btn').addEventListener('click', reprintOrder);
        document.getElementById('mark-printed-btn').addEventListener('click', markOrderPrinted);
        var paymentsButton = document.getElementById('detail-payments-btn');
        if (paymentsButton) {
            // Dùng modal chung ở partial pos-payment-history-modal.php
            paymentsButton.addEventListener('click', function () {
                if (typeof window.tgsOpenPaymentHistory !== 'function' || !currentOrderDetail) return;
                window.tgsOpenPaymentHistory(Number(currentOrderDetail.id || 0));
            });
        }
        document.getElementById('detail-note-btn').addEventListener('click', openOrderNote);
        document.getElementById('detail-return-btn').addEventListener('click', openReturnFromDetail);
        document.getElementById('report-order-note-save').addEventListener('click', saveOrderNote);
        document.getElementById('report-return-submit').addEventListener('click', submitReturn);
        document.querySelectorAll('[data-order-note-close]').forEach(function (button) {
            button.addEventListener('click', closeOrderNote);
        });
        document.querySelectorAll('[data-return-close]').forEach(function (button) {
            button.addEventListener('click', closeReturnModal);
        });
        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape') return;
            if (noteModal && !noteModal.classList.contains('hidden')) closeOrderNote();
            else if (returnModal && !returnModal.classList.contains('hidden')) closeReturnModal();
            else if (detailModal && !detailModal.classList.contains('hidden')) closeOrderDetail();
        });
    }
    load();
}());
