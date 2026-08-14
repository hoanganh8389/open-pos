(function ($) {
    'use strict';

    var $app = $('#pos-stock-max-existing-app');
    if (!$app.length) return;

    var state = {
        isWarehouse: $app.data('is-warehouse') === 1 || $app.data('is-warehouse') === '1',
        products: [],
        changedProducts: {}, // Lưu trữ các sản phẩm đã thay đổi: {sku: {product, proposed_max, note}}
        defaultWindowDays: 7, // server gửi lại trong tgs_pos_smr_sell_speed
        current: null,
        requestTimer: null,
        productTimer: null
    };

    function ajax(action, data) {
        return $.ajax({
            url: TgsPosSmr.ajaxUrl,
            method: 'POST',
            dataType: 'json',
            data: $.extend({
                action: 'tgs_pos_smr_' + action,
                nonce: TgsPosSmr.nonce
            }, data || {})
        }).then(function (res) {
            if (!res || !res.success) {
                return $.Deferred().reject(res && res.data && res.data.message ? res.data.message : 'Có lỗi xảy ra.').promise();
            }
            return res.data;
        }, function (xhr) {
            var msg = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message
                ? xhr.responseJSON.data.message
                : 'Không kết nối được máy chủ.';
            return $.Deferred().reject(msg).promise();
        });
    }

    function esc(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
        });
    }

    function qty(value) {
        if (value === null || value === undefined || value === '') return '';
        var n = Number(String(value).replace(',', '.'));
        if (Number.isNaN(n)) return '';
        return Number.isInteger(n) ? String(n) : String(n).replace(/0+$/, '').replace(/\.$/, '');
    }

    function numberValue(value) {
        if (value === null || value === undefined || $.trim(String(value)) === '') return null;
        var n = Number(String(value).replace(',', '.'));
        return Number.isNaN(n) ? false : n;
    }

    function toast(message) {
        var $toast = $('#smreToast');
        $toast.text(message).addClass('show');
        clearTimeout($toast.data('timer'));
        $toast.data('timer', setTimeout(function () {
            $toast.removeClass('show');
        }, 2600));
    }

    function switchTab(tab) {
        $('[data-stock-max-tab]').removeClass('active');
        $('[data-stock-max-tab="' + tab + '"]').addClass('active');
        $('[data-stock-max-panel]').removeClass('active');
        $('[data-stock-max-panel="' + tab + '"]').addClass('active');
        if (tab === 'detail') {
            $('#smreDetailTab').removeClass('hidden').addClass('active');
        }
    }

    function renderEmpty($target, message) {
        $target.html('<div class="pos-record-card"><span class="pos-text-muted">' + esc(message) + '</span></div>');
    }

    function loadRequests() {
        var $list = $('#smreRequestList');
        renderEmpty($list, 'Đang tải danh sách phiếu...');
        return ajax('existing_list_requests', {
            mode: state.isWarehouse ? 'warehouse' : 'shop',
            status: $('#smreRequestStatus').val() || '',
            search: $('#smreRequestSearch').val() || ''
        }).then(function (data) {
            renderRequests(data.items || []);
        }, function (msg) {
            renderEmpty($list, msg);
        });
    }

    function renderRequests(items) {
        var $list = $('#smreRequestList');
        if (!items.length) {
            renderEmpty($list, 'Chưa có phiếu đăng ký max nào.');
            return;
        }

        $list.html(items.map(function (row) {
            var statusClass = 'smre-status-' + esc(row.status || '');
            return '<div class="pos-record-card smre-request-card">' +
                '<div class="flex-1 min-w-0">' +
                    '<div class="pos-record-card-title">' +
                        '<span>' + esc(row.request_title || row.request_code) + '</span>' +
                        '<span class="smre-status ' + statusClass + '">' + esc(row.status_label || row.status) + '</span>' +
                    '</div>' +
                    '<div class="pos-text-muted text-sm">' + esc(row.request_code || '') + ' · ' + esc(row.shop_blog_name_cache || '') + ' · ' + esc(row.changed_count || row.item_count || 0) + ' SKU</div>' +
                    '<div class="pos-text-muted smre-summary">' + esc(row.summary || row.note || '-') + '</div>' +
                    '<div class="text-xs text-gray-500 mt-1">' +
                        '<span>📅 Tạo: ' + esc(row.created_at || '-') + '</span>' +
                        '<span class="mx-2">·</span>' +
                        '<span>🔄 Cập nhật: ' + esc(row.updated_at || '-') + '</span>' +
                    '</div>' +
                '</div>' +
                '<button type="button" class="pos-btn pos-btn-primary smre-open-request flex-shrink-0" data-id="' + esc(row.request_id) + '">' +
                    '<i class="bx bx-show"></i> Mở rà soát' +
                '</button>' +
            '</div>';
        }).join(''));
    }

    /* ==================================================================
     * BẢNG SẢN PHẨM — ảo hoá dòng (virtual scrolling)
     *
     * Shop có ~19.500 mã hàng. Bản cũ đổ hết ra DOM: 19.500 <tr>, mỗi dòng 8 ô
     * và 2 ô nhập → gần 40.000 thẻ input. Trình duyệt đứng hình.
     *
     * Nay chỉ dựng đúng số dòng đang nhìn thấy (~30) cộng đệm trên dưới; phần
     * còn lại thay bằng hai dòng đệm rỗng cho thanh cuộn dài đúng bằng thật.
     * Cuộn tới đâu dựng tới đó. DOM luôn dưới 60 dòng dù có 20.000 mã.
     *
     * Kèm theo đó, mọi thứ trước đây quét toàn bảng đều bị bỏ:
     *   - Giá trị đang gõ nằm ở state.changedProducts, không nằm ở DOM.
     *   - Gõ một ký tự chỉ chạm đúng dòng đó, không duyệt lại 19.500 dòng.
     * ================================================================== */

    var ROW_HEIGHT = 41;   // phải khớp .smre-vrow trong pos-stock-max.css
    var ROW_BUFFER = 12;   // số dòng dựng thừa trên/dưới cho mượt khi cuộn

    var vlist = {
        start: 0,
        end: 0,
        ticking: false
    };

    function $viewport() {
        return $('#smreProductScroll');
    }

    function skuOf(p) {
        return (p && (p.product_sku || p.global_product_sku)) || '';
    }

    function loadProducts(all) {
        var $tbody = $('#smreProductTable tbody');
        $tbody.html('<tr><td colspan="8" class="text-center pos-text-muted py-6">Đang tải sản phẩm...</td></tr>');

        return ajax('existing_products', {
            all: all ? 1 : 0,
            search: $('#smreProductSearch').val() || ''
        }).then(function (data) {
            var newProducts = data.items || [];

            /*
             * Tra bằng object thay vì indexOf trên mảng. Bản cũ dùng
             * changedSkus.indexOf(sku) trong vòng lặp 19.500 dòng — số phép so
             * sánh lên tới hàng trăm triệu, đủ để treo tab vài giây.
             */
            var changedMap = state.changedProducts;
            var seen = {};
            var changedList = [];
            var unchangedList = [];

            newProducts.forEach(function (p) {
                var sku = skuOf(p);
                seen[sku] = true;
                if (changedMap[sku]) {
                    changedList.push(p);
                } else {
                    unchangedList.push(p);
                }
            });

            // Mã đã điền nhưng không có trong kết quả tìm thì vẫn phải giữ lại,
            // không thì bấm tìm một cái là mất hết công gõ.
            Object.keys(changedMap).forEach(function (sku) {
                if (!seen[sku] && changedMap[sku].product) {
                    changedList.unshift(changedMap[sku].product);
                }
            });

            state.products = changedList.concat(unchangedList);
            updateProductCount(data.is_truncated);

            renderProductRows();
            loadSellSpeed();
        }, function (msg) {
            $tbody.html('<tr><td colspan="8" class="text-center pos-text-danger py-6">' + esc(msg) + '</td></tr>');
        });
    }

    function updateProductCount(isTruncated) {
        // Đếm đúng số dòng sẽ đem đi tạo phiếu, không đếm dòng mới gõ dở.
        var willSubmit = collectCreateItems().length;
        $('#smreProductCount').text(
            state.products.length + ' mã' +
            (willSubmit > 0 ? ' · sẽ gửi ' + willSubmit : '') +
            (isTruncated ? ' (giới hạn)' : '')
        );
    }

    /**
     * Tốc độ bán: lấy một lượt rồi xếp lại thứ tự (đã điền → có bán → không bán).
     * Xếp xong chỉ vẽ lại phần đang nhìn thấy nên gần như không tốn gì.
     */
    function loadSellSpeed() {
        if (!state.products.length) return;

        var allSkus = [];
        state.products.forEach(function (p) {
            var sku = skuOf(p);
            if (sku) allSkus.push(sku);
        });
        if (!allSkus.length) return;

        $.ajax({
            url: TgsPosSmr.ajaxUrl,
            method: 'POST',
            dataType: 'json',
            data: {
                action: 'tgs_pos_smr_sell_speed',
                nonce: TgsPosSmr.nonce,
                skus_json: JSON.stringify(allSkus)
            }
        }).then(function (res) {
            if (!res || !res.success) return;

            // Server chỉ gửi mã có bán hoặc có cài số ngày đo riêng; mã không
            // có trong danh sách là chưa bán, dùng số ngày đo mặc định.
            state.defaultWindowDays = Number(res.data.default_window_days) || 7;

            var speedMap = res.data.sell_speed || {};
            var changedMap = state.changedProducts;
            var filled = [];
            var withSales = [];
            var withoutSales = [];

            state.products.forEach(function (p) {
                var sku = skuOf(p);
                var s = speedMap[sku];

                if (s) {
                    p.sell_speed_avg = s.avg;
                    p.sell_speed_window_days = s.window_days;
                    p.sell_speed_total = s.total;
                    p.sell_speed_days_with_sales = s.days_with_sales;
                    p.has_sales = !!s.has_sales;
                } else {
                    p.has_sales = false;
                }

                if (changedMap[sku]) filled.push(p);
                else if (p.has_sales) withSales.push(p);
                else withoutSales.push(p);
            });

            withSales.sort(function (a, b) {
                return (b.sell_speed_total || 0) - (a.sell_speed_total || 0);
            });

            state.products = filled.concat(withSales, withoutSales);
            renderProductRows();
        });
    }

    /** Dựng lại phần bảng đang nhìn thấy. */
    function renderProductRows(keepScroll) {
        var $tbody = $('#smreProductTable tbody');
        var $vp = $viewport();

        if (!state.products.length) {
            $tbody.html('<tr><td colspan="8" class="text-center pos-text-muted py-6">Không tìm thấy sản phẩm.</td></tr>');
            $vp.removeClass('is-virtual');
            return;
        }

        $vp.addClass('is-virtual');
        if (!keepScroll) {
            $vp.scrollTop(0);
        }

        var focus = captureFocus();

        var total = state.products.length;
        var scrollTop = $vp.scrollTop() || 0;
        var viewH = $vp.height() || 480;

        var start = Math.max(0, Math.floor(scrollTop / ROW_HEIGHT) - ROW_BUFFER);
        var end = Math.min(total, Math.ceil((scrollTop + viewH) / ROW_HEIGHT) + ROW_BUFFER);

        vlist.start = start;
        vlist.end = end;

        var html = '';
        if (start > 0) {
            html += '<tr class="smre-spacer" style="height:' + (start * ROW_HEIGHT) + 'px"><td colspan="8"></td></tr>';
        }
        for (var i = start; i < end; i++) {
            html += rowHtml(state.products[i], i);
        }
        if (end < total) {
            html += '<tr class="smre-spacer" style="height:' + ((total - end) * ROW_HEIGHT) + 'px"><td colspan="8"></td></tr>';
        }

        $tbody.html(html);
        restoreFocus(focus);
    }

    function rowHtml(p, idx) {
        var sku = skuOf(p);
        var change = state.changedProducts[sku];
        var current = numberValue(p.current_max_qty || 0) || 0;

        var speed = p.sell_speed_avg || 0;
        var speedCell = speed > 0
            ? '<a href="#" class="text-blue-600 hover:underline smre-view-sell-speed" data-sku="' + esc(sku) + '">' + esc(qty(speed)) + '</a>'
            : '-';

        var proposed = change ? change.proposed_max : null;
        var note = change ? change.note : '';
        // raw = đúng chuỗi người dùng gõ; trả lại nguyên vẹn kể cả khi gõ sai.
        var raw = change ? (change.raw !== undefined ? change.raw : change.proposed_max) : '';
        var w = warningFor(current, proposed);

        return '<tr class="smre-vrow ' + w.rowClass + '" data-index="' + idx + '" data-sku="' + esc(sku) + '">' +
            '<td><strong>' + esc(sku) + '</strong></td>' +
            '<td>' + esc(p.product_name || p.global_product_name) + '</td>' +
            '<td class="text-right smre-current-max">' + esc(qty(current)) + '</td>' +
            '<td class="text-center text-gray-600">' + (p.sell_speed_window_days || state.defaultWindowDays) + '</td>' +
            '<td class="text-center">' + speedCell + '</td>' +
            '<td><input type="number" min="0" step="1" class="pos-control smre-new-max" placeholder="Max mới" value="' +
                (raw === null || raw === undefined || raw === false ? '' : esc(raw)) + '"></td>' +
            '<td><input type="text" class="pos-control smre-row-note" placeholder="Ghi chú dòng" value="' + esc(note) + '"></td>' +
            '<td class="smre-warning-cell ' + w.cellClass + '">' + esc(w.text) + '</td>' +
        '</tr>';
    }

    /** Cảnh báo cho một dòng. Thuần tính toán, không đụng DOM. */
    function warningFor(current, proposed) {
        if (proposed === null || proposed === undefined || proposed === '') {
            return { text: '-', cellClass: 'pos-text-muted', rowClass: '' };
        }
        if (proposed === false) {
            return { text: 'Max mới không hợp lệ', cellClass: 'pos-text-danger', rowClass: 'smre-row-invalid' };
        }
        if (Math.abs(proposed - current) > 0.0001) {
            return {
                text: 'Sẽ cập nhật: ' + qty(current) + ' → ' + qty(proposed),
                cellClass: 'pos-text-success',
                rowClass: 'smre-row-changed'
            };
        }
        return { text: 'Không đổi, sẽ bỏ qua', cellClass: 'pos-text-danger', rowClass: '' };
    }

    /*
     * Gõ phím: chỉ chạm đúng dòng vừa gõ. Bản cũ mỗi ký tự lại duyệt cả 19.500
     * dòng hai lượt (lưu + tính cảnh báo) — chính là chỗ gây giật khi điền.
     */
    function handleInputChange(e) {
        var $tr = $(e.target).closest('tr[data-index]');
        if (!$tr.length) return;

        var idx = Number($tr.data('index'));
        var p = state.products[idx];
        if (!p) return;

        var sku = skuOf(p);
        var raw = $tr.find('.smre-new-max').val();
        var proposed = numberValue(raw);
        var note = $tr.find('.smre-row-note').val() || '';
        var current = numberValue(p.current_max_qty || 0) || 0;

        /*
         * Giữ lại MỌI thứ người dùng đã gõ, kể cả số chưa hợp lệ hay mới có
         * mỗi ghi chú. Dòng cuộn khỏi tầm nhìn là bị gỡ khỏi DOM, không lưu
         * vào đây thì cuộn xuống rồi cuộn lên là mất trắng công gõ.
         * Lọc ra dòng nào thật sự đem đi tạo phiếu là việc của collectCreateItems().
         */
        if (raw !== '' || note !== '') {
            state.changedProducts[sku] = { product: p, raw: raw, proposed_max: proposed, note: note };
        } else {
            delete state.changedProducts[sku];
        }

        var w = warningFor(current, proposed);
        $tr.removeClass('smre-row-changed smre-row-invalid').addClass(w.rowClass);
        $tr.find('.smre-warning-cell')
            .removeClass('pos-text-muted pos-text-danger pos-text-success')
            .addClass(w.cellClass)
            .text(w.text);

        updateProductCount(false);
    }

    /*
     * Lấy dòng để tạo phiếu từ state chứ không quét DOM: với bảng ảo hoá thì
     * dòng ngoài tầm nhìn không tồn tại trong DOM, quét DOM là mất dữ liệu.
     */
    function collectCreateItems() {
        var items = [];
        Object.keys(state.changedProducts).forEach(function (sku) {
            var c = state.changedProducts[sku];
            var current = numberValue(c.product && c.product.current_max_qty || 0) || 0;
            var proposed = c.proposed_max;

            if (proposed === null || proposed === false || Math.abs(proposed - current) <= 0.0001) {
                return;
            }
            items.push({
                product_sku: sku,
                proposed_max_qty: proposed,
                shop_note: c.note || ''
            });
        });
        return items;
    }

    /* ---- Giữ con trỏ khi bảng vẽ lại lúc cuộn ---- */

    function captureFocus() {
        var el = document.activeElement;
        if (!el || !el.classList || !el.closest) return null;
        if (!el.classList.contains('smre-new-max') && !el.classList.contains('smre-row-note')) return null;

        var tr = el.closest('tr[data-sku]');
        if (!tr) return null;

        return {
            sku: tr.getAttribute('data-sku'),
            field: el.classList.contains('smre-new-max') ? '.smre-new-max' : '.smre-row-note',
            start: el.selectionStart,
            end: el.selectionEnd
        };
    }

    function restoreFocus(focus) {
        if (!focus) return;

        var input = document.querySelector(
            '#smreProductTable tbody tr[data-sku="' + (window.CSS && CSS.escape ? CSS.escape(focus.sku) : focus.sku) + '"] ' + focus.field
        );
        if (!input) return;

        input.focus();
        try {
            input.setSelectionRange(focus.start, focus.end);
        } catch (err) {
            // input[type=number] không cho đặt vị trí con trỏ ở vài trình duyệt
        }
    }

    /** Cuộn: gom vào một khung hình để không vẽ lại vài chục lần mỗi giây. */
    function onProductScroll() {
        if (vlist.ticking) return;
        vlist.ticking = true;

        window.requestAnimationFrame(function () {
            vlist.ticking = false;

            var $vp = $viewport();
            var scrollTop = $vp.scrollTop() || 0;
            var viewH = $vp.height() || 480;
            var start = Math.max(0, Math.floor(scrollTop / ROW_HEIGHT) - ROW_BUFFER);
            var end = Math.min(state.products.length, Math.ceil((scrollTop + viewH) / ROW_HEIGHT) + ROW_BUFFER);

            // Vẫn nằm trong vùng đã dựng thì khỏi động vào DOM.
            if (start >= vlist.start && end <= vlist.end) return;

            renderProductRows(true);
        });
    }

    function createRequest() {
        var items = collectCreateItems();
        if (!items.length) {
            toast('Chưa có dòng nào có Max mới khác Max hiện tại.');
            return;
        }
        ajax('existing_create_request', {
            request_title: $('#smreCreateTitle').val() || '',
            note: $('#smreCreateNote').val() || '',
            items_json: JSON.stringify(items)
        }).then(function (data) {
            toast('Đã tạo phiếu đăng ký Max.');
            $('#smreCreateTitle, #smreCreateNote').val('');
            state.products = [];
            state.changedProducts = {}; // Reset danh sách đã thay đổi
            renderProductRows();
            loadRequests();
            openRequest(data.request_id);
        }, toast);
    }

    function openRequest(id) {
        ajax('existing_get_request', {request_id: id}).then(function (data) {
            state.current = data;
            renderDetail(data);
            switchTab('detail');
        }, toast);
    }

    function renderDetail(data) {
        var request = data.request || {};
        var items = data.items || [];
        var isWarehouse = state.isWarehouse;

        $('#smreDetailTitle').text((request.request_title || 'Phiếu đăng ký Max') + ' · ' + (request.status_label || request.status || ''));
        $('#smreDetailMeta').text((request.request_code || '') + ' · ' + (request.shop_blog_name_cache || '') + ' · ' + (request.changed_count || items.length) + ' SKU');

        // Hiển thị ghi chú theo quyền
        $('#smreDetailNote').val(request.note || '').prop('disabled', !data.can_shop_edit);

        // Ghi chú kho: Warehouse sửa được, Shop chỉ xem (readonly)
        if (isWarehouse) {
            $('#smreWarehouseNote').val(request.warehouse_note || '')
                .prop('disabled', !data.can_warehouse_review)
                .prop('readonly', !data.can_warehouse_review)
                .removeClass('bg-gray-50');
            if (!data.can_warehouse_review) {
                $('#smreWarehouseNote').addClass('bg-gray-50');
            }
        } else {
            $('#smreWarehouseNote').val(request.warehouse_note || '')
                .prop('disabled', false)
                .prop('readonly', true)
                .addClass('bg-gray-50');
        }

        // Hiển thị container ghi chú kho và cột trong table
        $('#smreWarehouseNoteContainer').show();
        $('#smreWarehouseMaxCol').toggle(isWarehouse);

        renderStats(data);
        renderDetailActions(data);
        renderDetailRows(data);
        renderLogs(data.logs || []);
    }

    function renderStats(data) {
        var stats = data.stats || {};
        var statusBadge = '<span class="inline-flex items-center px-2.5 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-800">' + esc((data.request && data.request.status_label) || '') + '</span>';
        $('#smreStats').html([
            '<span class="text-gray-700"><strong class="text-lg text-gray-900">' + esc(stats.item_count || 0) + '</strong> SKU</span>',
            '<span class="text-gray-700"><strong class="text-lg text-orange-600">' + esc(stats.snapshot_changed || 0) + '</strong> dòng lệch max</span>',
            statusBadge
        ].join(' · '));
    }

    function renderDetailActions(data) {
        var html = '';
        if (data.export_url) {
            html += '<a class="pos-btn pos-btn-secondary" href="' + esc(data.export_url) + '"><i class="bx bx-download"></i> Xuất Excel</a>';
        }
        if (data.can_shop_edit) {
            html += '<button type="button" class="pos-btn pos-btn-primary" id="smreSaveShopBtn"><i class="bx bx-save"></i> Lưu phiếu</button>';
        }
        // Nút Duyệt phiếu: chỉ hiển thị khi đang ở kho (isWarehouse = true)
        if (state.isWarehouse && data.can_warehouse_review && data.request.status === 'submitted') {
            html += '<button type="button" class="pos-btn pos-btn-primary" id="smreApproveBtn"><i class="bx bx-check"></i> Duyệt phiếu</button>';
        }
        // Nút Hủy: shop có thể hủy phiếu của mình khi đang chờ duyệt, kho cũng có thể hủy
        if (data.request.status === 'submitted' && (data.can_shop_edit || (state.isWarehouse && data.can_warehouse_review))) {
            html += '<button type="button" class="pos-btn pos-btn-danger" id="smreCancelBtn"><i class="bx bx-x"></i> Hủy</button>';
        }
        if (data.can_apply && data.request.status === 'approved') {
            html += '<button type="button" class="pos-btn pos-btn-primary" id="smreApplyBtn"><i class="bx bx-upload"></i> Cập nhật max cho shop</button>';
        }
        $('#smreDetailActions').html(html);
    }

    function renderDetailRows(data) {
        var canShop = !!data.can_shop_edit;
        var canWarehouse = !!data.can_warehouse_review;
        var isWarehouse = state.isWarehouse;

        var rows = (data.items || []).map(function (item) {
            var rowClass = '';
            var warnings = [];

            // Cảnh báo 1: Max hiện tại đã thay đổi so với lúc tạo phiếu
            if (item.snapshot_changed) {
                warnings.push('⚠️ Max hiện tại (' + esc(item.latest_max_qty || '0') + ') đã khác lúc tạo phiếu (' + esc(item.current_max_qty_display || qty(item.current_max_qty)) + ')');
                rowClass = 'bg-orange-50';
            }

            // Cảnh báo 2: Max đề xuất không thay đổi so với max hiện tại
            var currentMax = numberValue(item.latest_max_qty || item.current_max_qty || 0) || 0;
            var proposedMax = numberValue(item.proposed_max_qty || 0) || 0;
            if (Math.abs(proposedMax - currentMax) <= 0.0001 && proposedMax > 0) {
                warnings.push('Max đề xuất (' + qty(proposedMax) + ') = Max hiện tại, không có thay đổi');
            }

            var warnText = warnings.length > 0 ? warnings.join(' • ') : '-';
            var warnClass = warnings.length > 0 ? 'text-orange-600 font-semibold' : 'text-gray-500';

            var html = '<tr class="' + rowClass + ' hover:bg-gray-50" data-item-id="' + esc(item.item_id) + '" data-sku="' + esc(item.product_sku) + '">';
            html += '<td class="px-4 py-3 whitespace-nowrap"><strong class="text-gray-900">' + esc(item.product_sku) + '</strong></td>';
            html += '<td class="px-4 py-3 text-gray-700">' + esc(item.product_name) + '</td>';
            html += '<td class="px-4 py-3 text-right text-gray-600">' + esc(item.current_max_qty_display || qty(item.current_max_qty)) + '</td>';
            html += '<td class="px-4 py-3 text-right ' + (item.snapshot_changed ? 'text-orange-600 font-bold' : 'text-gray-600') + '">' + esc(item.latest_max_qty || '0') + '</td>';

            if (canShop) {
                html += '<td class="px-4 py-3"><input type="number" min="0" step="1" class="w-24 px-2 py-1 border border-gray-300 rounded text-sm text-right focus:ring-2 focus:ring-blue-500 smre-detail-proposed" value="' + esc(qty(item.proposed_max_qty)) + '"></td>';
            } else {
                html += '<td class="px-4 py-3 text-right"><strong class="text-blue-600">' + esc(item.proposed_max_qty_display || qty(item.proposed_max_qty)) + '</strong></td>';
            }

            if (isWarehouse) {
                if (canWarehouse) {
                    html += '<td class="px-4 py-3"><input type="number" min="0" step="1" class="w-24 px-2 py-1 border border-gray-300 rounded text-sm text-right focus:ring-2 focus:ring-blue-500 smre-warehouse-max" placeholder="Để trống" value="' + esc(qty(item.warehouse_max_qty)) + '"></td>';
                } else {
                    html += '<td class="px-4 py-3 text-right text-gray-700">' + esc(item.warehouse_max_qty_display || '-') + '</td>';
                }
            }

            if (canShop) {
                html += '<td class="px-4 py-3"><input type="text" class="w-full px-2 py-1 border border-gray-300 rounded text-sm focus:ring-2 focus:ring-blue-500 smre-detail-shop-note" value="' + esc(item.shop_note || '') + '"></td>';
            } else {
                html += '<td class="px-4 py-3 text-gray-600">' + esc(item.shop_note || '-') + '</td>';
            }

            if (isWarehouse) {
                if (canWarehouse) {
                    html += '<td class="px-4 py-3"><input type="text" class="w-full px-2 py-1 border border-gray-300 rounded text-sm focus:ring-2 focus:ring-blue-500 smre-detail-warehouse-note" value="' + esc(item.warehouse_note || '') + '"></td>';
                } else {
                    html += '<td class="px-4 py-3 text-gray-600">' + esc(item.warehouse_note || '-') + '</td>';
                }
            } else {
                // Shop cũng thấy cột ghi chú kho nhưng readonly (hiển thị text)
                html += '<td class="px-4 py-3 text-gray-600 text-sm">' + esc(item.warehouse_note || '-') + '</td>';
            }

            html += '<td class="px-4 py-3 text-xs ' + warnClass + '">' + warnText + '</td>';
            html += '</tr>';
            return html;
        }).join('');

        $('#smreDetailTable tbody').html(rows || '<tr><td colspan="9" class="px-4 py-8 text-center text-gray-400">Phiếu chưa có dòng SKU.</td></tr>');
    }

    function renderLogs(logs) {
        if (!logs.length) {
            $('#smreLogList').html('<div class="text-gray-400 text-sm italic">Chưa có log thay đổi.</div>');
            return;
        }
        $('#smreLogList').html(logs.map(function (log) {
            return '<div class="bg-white border border-gray-200 rounded-lg p-3">' +
                '<div class="flex items-start justify-between mb-1">' +
                    '<strong class="text-sm text-gray-900">' + esc(log.action || '') + '</strong>' +
                    '<span class="text-xs text-gray-500">' + esc(log.created_at || '') + '</span>' +
                '</div>' +
                '<div class="text-xs text-gray-500 mb-1">User #' + esc(log.actor_user_id || '') + ' · Blog #' + esc(log.actor_blog_id || '') + '</div>' +
                '<p class="text-sm text-gray-700">' + esc(log.note || log.new_value || '-') + '</p>' +
            '</div>';
        }).join(''));
    }

    function collectDetailShopItems() {
        var items = [];
        $('#smreDetailTable tbody tr[data-sku]').each(function () {
            var $tr = $(this);
            items.push({
                product_sku: $tr.data('sku'),
                proposed_max_qty: $tr.find('.smre-detail-proposed').val(),
                shop_note: $tr.find('.smre-detail-shop-note').val() || ''
            });
        });
        return items;
    }

    function collectWarehouseItems() {
        var items = [];
        $('#smreDetailTable tbody tr[data-item-id]').each(function () {
            var $tr = $(this);
            items.push({
                item_id: $tr.data('item-id'),
                warehouse_max_qty: $tr.find('.smre-warehouse-max').val(),
                warehouse_note: $tr.find('.smre-detail-warehouse-note').val() || ''
            });
        });
        return items;
    }

    function saveShopRequest() {
        if (!state.current || !state.current.request) return;
        ajax('existing_save_request', {
            request_id: state.current.request.request_id,
            request_title: state.current.request.request_title || '',
            note: $('#smreDetailNote').val() || '',
            items_json: JSON.stringify(collectDetailShopItems())
        }).then(function () {
            toast('Đã lưu phiếu.');
            openRequest(state.current.request.request_id);
            loadRequests();
        }, toast);
    }

    function saveWarehouseReview(reload) {
        if (!state.current || !state.current.request) return;
        reload = reload !== false;
        return ajax('existing_save_warehouse_review', {
            request_id: state.current.request.request_id,
            warehouse_note: $('#smreWarehouseNote').val() || '',
            items_json: JSON.stringify(collectWarehouseItems())
        }).then(function () {
            toast('Đã lưu ghi chú kho.');
            if (reload) {
                openRequest(state.current.request.request_id);
            }
            return true;
        }, function (msg) {
            toast(msg);
            return $.Deferred().reject(msg).promise();
        });
    }

    function updateStatus(status) {
        if (!state.current || !state.current.request) return;
        ajax('existing_update_status', {
            request_id: state.current.request.request_id,
            status: status
        }).then(function () {
            toast(status === 'approved' ? 'Đã duyệt phiếu.' : 'Đã hủy phiếu.');
            openRequest(state.current.request.request_id);
            loadRequests();
        }, toast);
    }

    function applyRequest() {
        if (!state.current || !state.current.request) return;
        ajax('existing_apply_request', {
            request_id: state.current.request.request_id
        }).then(function (data) {
            toast('Đã cập nhật max cho ' + (data.applied_count || 0) + ' SKU.');
            openRequest(state.current.request.request_id);
            loadRequests();
        }, toast);
    }

    function bindEvents() {
        $('#smreReloadBtn').on('click', loadRequests);
        $('#smreOpenCreateBtn').on('click', function () { switchTab('create'); });
        $('[data-stock-max-tab]').on('click', function () { switchTab($(this).data('stock-max-tab')); });
        $('#smreRequestStatus').on('change', loadRequests);
        $('#smreRequestSearch').on('input', function () {
            clearTimeout(state.requestTimer);
            state.requestTimer = setTimeout(loadRequests, 250);
        });
        $('#smreRequestList').on('click', '.smre-open-request', function () {
            openRequest($(this).data('id'));
        });
        $('#smreFillAllBtn').on('click', function () { loadProducts(true); });
        $('#smreSearchProductsBtn').on('click', function () { loadProducts(false); });
        $('#smreProductSearch').on('input', function () {
            clearTimeout(state.productTimer);
            state.productTimer = setTimeout(function () { loadProducts(false); }, 350);
        });
        $('#smreProductTable').on('input', '.smre-new-max, .smre-row-note', handleInputChange);

        // Cuộn tới đâu dựng dòng tới đó — xem phần ảo hoá ở trên.
        $('#smreProductScroll').on('scroll', onProductScroll);
        $('#smreCreateSubmitBtn').on('click', createRequest);
        $('#smreDetailActions').on('click', '#smreSaveShopBtn', saveShopRequest);
        $('#smreDetailActions').on('click', '#smreApproveBtn', function () {
            saveWarehouseReview(false).then(function () { updateStatus('approved'); });
        });
        $('#smreDetailActions').on('click', '#smreCancelBtn', function () { updateStatus('cancelled'); });
        $('#smreDetailActions').on('click', '#smreApplyBtn', function () {
            saveWarehouseReview(false).then(applyRequest);
        });

        // Modal tốc độ bán
        $('#smreProductTable').on('click', '.smre-view-sell-speed', function (e) {
            e.preventDefault();
            var sku = $(this).data('sku');
            openSellSpeedModal(sku);
        });
        $('#smreSellSpeedModalClose').on('click', closeSellSpeedModal);
        $('#smreSellSpeedModal').on('click', function (e) {
            if (e.target === this) closeSellSpeedModal();
        });
    }

    function openSellSpeedModal(sku) {
        $('#smreSellSpeedModalTitle').text('Chi tiết tốc độ bán - ' + sku);
        $('#smreSellSpeedModal').removeClass('hidden');
        $('#smreSellSpeedDays').html('<tr><td colspan="2" class="text-center pos-text-muted py-4">Đang tải...</td></tr>');

        $.ajax({
            url: smrAjaxUrl,
            method: 'POST',
            dataType: 'json',
            data: {
                action: 'tgs_pos_smr_sell_speed_detail',
                nonce: smrNonce,
                product_sku: sku
            }
        }).then(function (res) {
            if (!res || !res.success) {
                $('#smreSellSpeedDays').html('<tr><td colspan="2" class="text-center pos-text-danger">Không tải được dữ liệu.</td></tr>');
                return;
            }

            var data = res.data;
            $('#smreSellSpeedTotal').text(qty(data.total || 0));
            $('#smreSellSpeedAvg').text(qty(data.avg || 0));
            $('#smreSellSpeedWindow').text((data.window_days || 7) + ' ngày');

            var days = data.days || [];
            if (!days.length) {
                $('#smreSellSpeedDays').html('<tr><td colspan="2" class="text-center pos-text-muted">Chưa có dữ liệu bán.</td></tr>');
                return;
            }

            $('#smreSellSpeedDays').html(days.map(function (d) {
                var rowClass = d.qty > 0 ? '' : 'text-gray-400';
                return '<tr class="' + rowClass + '">' +
                    '<td class="px-3 py-2">' + esc(d.date) + '</td>' +
                    '<td class="px-3 py-2 text-right font-semibold">' + (d.qty > 0 ? esc(qty(d.qty)) : '-') + '</td>' +
                '</tr>';
            }).join(''));
        }, function () {
            $('#smreSellSpeedDays').html('<tr><td colspan="2" class="text-center pos-text-danger">Lỗi kết nối.</td></tr>');
        });
    }

    function closeSellSpeedModal() {
        $('#smreSellSpeedModal').addClass('hidden');
    }

    bindEvents();
    loadRequests();
})(jQuery);
