(function ($) {
    'use strict';

    var $app = $('#tgs-smr-existing-app');
    if (!$app.length) return;

    var state = {
        isWarehouse: $app.data('is-warehouse') === 1 || $app.data('is-warehouse') === '1',
        products: [],
        changedProducts: {}, // Lưu trữ các sản phẩm đã thay đổi: {sku: {product, proposed_max, note}}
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
        $('[data-smre-tab]').removeClass('active');
        $('[data-smre-tab="' + tab + '"]').addClass('active');
        $('[data-smre-panel]').removeClass('active');
        $('[data-smre-panel="' + tab + '"]').addClass('active');
        if (tab === 'detail') {
            $('#smreDetailTab').removeClass('d-none').addClass('active');
        }
    }

    function renderEmpty($target, message) {
        $target.html('<div class="tgs-smr-card"><span class="text-muted">' + esc(message) + '</span></div>');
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
            return '<div class="tgs-smr-card smre-request-card">' +
                '<div class="flex-1 min-w-0">' +
                    '<div class="tgs-smr-card-title">' +
                        '<span>' + esc(row.request_title || row.request_code) + '</span>' +
                        '<span class="smre-status ' + statusClass + '">' + esc(row.status_label || row.status) + '</span>' +
                    '</div>' +
                    '<div class="text-muted text-sm">' + esc(row.request_code || '') + ' · ' + esc(row.shop_blog_name_cache || '') + ' · ' + esc(row.changed_count || row.item_count || 0) + ' SKU</div>' +
                    '<div class="text-muted smre-summary">' + esc(row.summary || row.note || '-') + '</div>' +
                    '<div class="text-xs text-gray-500 mt-1">' +
                        '<span>📅 Tạo: ' + esc(row.created_at || '-') + '</span>' +
                        '<span class="mx-2">·</span>' +
                        '<span>🔄 Cập nhật: ' + esc(row.updated_at || '-') + '</span>' +
                    '</div>' +
                '</div>' +
                '<button type="button" class="btn btn-primary smre-open-request flex-shrink-0" data-id="' + esc(row.request_id) + '">' +
                    '<i class="bx bx-show"></i> Mở rà soát' +
                '</button>' +
            '</div>';
        }).join(''));
    }

    function loadProducts(all) {
        // Lưu các sản phẩm đã thay đổi trước khi load
        saveChangedProducts();

        var $tbody = $('#smreProductTable tbody');
        $tbody.html('<tr><td colspan="8" class="text-center text-muted">Đang tải sản phẩm...</td></tr>');
        return ajax('existing_products', {
            all: all ? 1 : 0,
            search: $('#smreProductSearch').val() || ''
        }).then(function (data) {
            var newProducts = data.items || [];

            // Merge: Các sản phẩm đã thay đổi lên đầu, sau đó là các sản phẩm mới
            var changedSkus = Object.keys(state.changedProducts);
            var changedList = [];
            var unchangedList = [];

            // Tách sản phẩm đã thay đổi ra trước
            newProducts.forEach(function(p) {
                var sku = p.product_sku || p.global_product_sku || '';
                if (changedSkus.indexOf(sku) >= 0) {
                    changedList.push(p);
                } else {
                    unchangedList.push(p);
                }
            });

            // Thêm các sản phẩm đã thay đổi trước đó nhưng không có trong kết quả search
            changedSkus.forEach(function(sku) {
                var alreadyInList = changedList.some(function(p) {
                    return (p.product_sku || p.global_product_sku) === sku;
                });
                if (!alreadyInList && state.changedProducts[sku].product) {
                    changedList.unshift(state.changedProducts[sku].product);
                }
            });

            // Merge: changed trước, unchanged sau
            state.products = changedList.concat(unchangedList);

            $('#smreProductCount').text('Đã tải ' + state.products.length + ' mã' +
                (changedList.length > 0 ? ' (' + changedList.length + ' đã điền)' : '') +
                (data.is_truncated ? ' (giới hạn)' : ''));

            // Render ngay sản phẩm (chưa có tốc độ bán)
            renderProductRows();
            restoreChangedProducts();

            // Load tốc độ bán từng batch (progressive)
            loadSellSpeedProgressive();
        }, function (msg) {
            $tbody.html('<tr><td colspan="8" class="text-center text-danger">' + esc(msg) + '</td></tr>');
        });
    }

    // Load tốc độ bán theo batch để không bị lag
    function loadSellSpeedProgressive() {
        if (!state.products.length) {
            return;
        }

        var allSkus = state.products.map(function(p) {
            return p.product_sku || p.global_product_sku || '';
        }).filter(function(sku) { return sku !== ''; });

        if (!allSkus.length) {
            return;
        }

        // Bước 1: Query nhanh để phát hiện SKU nào có bán
        $.ajax({
            url: smrAjaxUrl,
            method: 'POST',
            dataType: 'json',
            data: {
                action: 'tgs_pos_smr_sell_speed',
                nonce: smrNonce,
                skus_json: JSON.stringify(allSkus) // Gửi dưới dạng JSON string
            }
        }).then(function(res) {
            if (!res || !res.success) {
                console.error('Không tải được thông tin tốc độ bán');
                return;
            }

            var sellSpeedMap = res.data.sell_speed || {};
            console.log('Sell speed map:', sellSpeedMap);

            // Cập nhật data và phân loại
            var withSales = [];
            var withoutSales = [];

            state.products.forEach(function(p) {
                var sku = p.product_sku || p.global_product_sku || '';
                if (sellSpeedMap[sku]) {
                    p.sell_speed_avg = sellSpeedMap[sku].avg;
                    p.sell_speed_window_days = sellSpeedMap[sku].window_days;
                    p.sell_speed_total = sellSpeedMap[sku].total;
                    p.sell_speed_days_with_sales = sellSpeedMap[sku].days_with_sales;
                    p.has_sales = sellSpeedMap[sku].has_sales || false;

                    console.log('SKU:', sku, 'Total:', p.sell_speed_total, 'Avg:', p.sell_speed_avg, 'Has sales:', p.has_sales);

                    if (p.has_sales) {
                        withSales.push(p);
                    } else {
                        withoutSales.push(p);
                    }
                } else {
                    p.has_sales = false;
                    withoutSales.push(p);
                }
            });

            console.log('With sales:', withSales.length, 'Without sales:', withoutSales.length);

            // Sắp xếp: có bán lên đầu (theo total desc), không bán xuống dưới
            withSales.sort(function(a, b) {
                return (b.sell_speed_total || 0) - (a.sell_speed_total || 0);
            });

            // Giữ lại các sản phẩm đã thay đổi ở đầu (ưu tiên cao nhất)
            var changedSkus = Object.keys(state.changedProducts);
            var changedList = [];
            var notChangedWithSales = [];

            withSales.forEach(function(p) {
                var sku = p.product_sku || p.global_product_sku || '';
                if (changedSkus.indexOf(sku) >= 0) {
                    changedList.push(p);
                } else {
                    notChangedWithSales.push(p);
                }
            });

            // Merge: đã thay đổi > có bán > không bán
            state.products = changedList.concat(notChangedWithSales).concat(withoutSales);

            console.log('Final order - first 5:', state.products.slice(0, 5).map(function(p) {
                return {sku: p.product_sku || p.global_product_sku, total: p.sell_speed_total, avg: p.sell_speed_avg};
            }));

            // Re-render với thứ tự mới
            renderProductRows();
            restoreChangedProducts();

            // Cập nhật tất cả display
            updateSellSpeedDisplay(allSkus);
        }, function() {
            console.error('Lỗi khi tải tốc độ bán');
        });
    }

    // Cập nhật hiển thị tốc độ bán cho các SKU cụ thể
    function updateSellSpeedDisplay(skus) {
        $('#smreProductTable tbody tr[data-sku]').each(function() {
            var $tr = $(this);
            var sku = $tr.data('sku') || '';
            if (skus.indexOf(sku) < 0) return;

            var idx = Number($tr.data('index'));
            var p = state.products[idx];
            if (!p) return;

            var windowDays = p.sell_speed_window_days || 7;
            var sellSpeed = p.sell_speed_avg || 0;
            var sellSpeedDisplay = sellSpeed > 0
                ? '<a href="#" class="text-blue-600 hover:underline smre-view-sell-speed" data-sku="' + esc(sku) + '">' + esc(qty(sellSpeed)) + '</a>'
                : '-';

            // Cập nhật 2 cột
            $tr.find('td').eq(3).html(windowDays); // Cột "Đang đo"
            $tr.find('td').eq(4).html(sellSpeedDisplay); // Cột "Tốc bán/ngày"
        });
    }

    function renderProductRows() {
        var $tbody = $('#smreProductTable tbody');
        if (!state.products.length) {
            $tbody.html('<tr><td colspan="8" class="text-center text-muted">Không tìm thấy sản phẩm.</td></tr>');
            return;
        }

        $tbody.html(state.products.map(function (p, idx) {
            var sku = p.product_sku || p.global_product_sku || '';
            var isChanged = state.changedProducts[sku] ? 'bg-yellow-50' : '';
            var windowDays = p.sell_speed_window_days || 7;
            var sellSpeed = p.sell_speed_avg || 0;
            var sellSpeedDisplay = sellSpeed > 0 ? '<a href="#" class="text-blue-600 hover:underline smre-view-sell-speed" data-sku="' + esc(sku) + '">' + esc(qty(sellSpeed)) + '</a>' : '-';

            return '<tr data-index="' + idx + '" data-sku="' + esc(sku) + '" class="' + isChanged + '">' +
                '<td><strong>' + esc(sku) + '</strong></td>' +
                '<td>' + esc(p.product_name || p.global_product_name) + '</td>' +
                '<td class="text-end smre-current-max">' + esc(qty(p.current_max_qty || 0)) + '</td>' +
                '<td class="text-center text-gray-600">' + windowDays + '</td>' +
                '<td class="text-center">' + sellSpeedDisplay + '</td>' +
                '<td><input type="number" min="0" step="1" class="form-control form-control-sm smre-new-max" placeholder="Max mới"></td>' +
                '<td><input type="text" class="form-control form-control-sm smre-row-note" placeholder="Ghi chú dòng"></td>' +
                '<td class="smre-warning-cell text-muted">-</td>' +
            '</tr>';
        }).join(''));
    }

    // Lưu các sản phẩm đã thay đổi vào state
    function saveChangedProducts() {
        $('#smreProductTable tbody tr[data-index]').each(function () {
            var $tr = $(this);
            var idx = Number($tr.data('index'));
            var sku = $tr.data('sku') || '';
            var p = state.products[idx] || {};
            var proposed = numberValue($tr.find('.smre-new-max').val());
            var note = $tr.find('.smre-row-note').val() || '';
            var current = numberValue(p.current_max_qty || 0) || 0;

            // Chỉ lưu nếu có thay đổi hợp lệ
            if (proposed !== null && proposed !== false && Math.abs(proposed - current) > 0.0001) {
                state.changedProducts[sku] = {
                    product: p,
                    proposed_max: proposed,
                    note: note
                };
            } else if (state.changedProducts[sku] && proposed === null) {
                // Nếu xóa giá trị thì xóa khỏi danh sách đã thay đổi
                delete state.changedProducts[sku];
            }
        });
    }

    // Khôi phục giá trị đã điền
    function restoreChangedProducts() {
        $('#smreProductTable tbody tr[data-sku]').each(function () {
            var $tr = $(this);
            var sku = $tr.data('sku') || '';
            if (state.changedProducts[sku]) {
                $tr.find('.smre-new-max').val(state.changedProducts[sku].proposed_max);
                $tr.find('.smre-row-note').val(state.changedProducts[sku].note);
                $tr.addClass('bg-yellow-50');
            }
        });
        updateCreateWarnings();
    }

    function updateCreateWarnings() {
        $('#smreProductTable tbody tr[data-index]').each(function () {
            var $tr = $(this);
            var p = state.products[Number($tr.data('index'))] || {};
            var current = numberValue(p.current_max_qty || 0) || 0;
            var proposed = numberValue($tr.find('.smre-new-max').val());
            var $warning = $tr.find('.smre-warning-cell');

            $tr.removeClass('smre-row-changed smre-row-invalid');
            if (proposed === null) {
                $warning.text('-').removeClass('text-danger text-success').addClass('text-muted');
            } else if (proposed === false) {
                $tr.addClass('smre-row-invalid');
                $warning.text('Max mới không hợp lệ').removeClass('text-muted text-success').addClass('text-danger');
            } else if (Math.abs(proposed - current) > 0.0001) {
                $tr.addClass('smre-row-changed');
                $warning.text('Sẽ cập nhật: ' + qty(current) + ' → ' + qty(proposed)).removeClass('text-muted text-danger').addClass('text-success');
            } else {
                $warning.text('Không đổi, sẽ bỏ qua').removeClass('text-muted text-success').addClass('text-danger');
            }
        });
    }

    // Lưu giá trị khi input thay đổi
    function handleInputChange() {
        saveChangedProducts();
        updateCreateWarnings();
    }

    function collectCreateItems() {
        var items = [];
        $('#smreProductTable tbody tr[data-index]').each(function () {
            var $tr = $(this);
            var p = state.products[Number($tr.data('index'))] || {};
            var proposed = numberValue($tr.find('.smre-new-max').val());
            var current = numberValue(p.current_max_qty || 0) || 0;
            if (proposed === null || proposed === false || Math.abs(proposed - current) <= 0.0001) {
                return;
            }
            items.push({
                product_sku: p.product_sku || p.global_product_sku || '',
                proposed_max_qty: proposed,
                shop_note: $tr.find('.smre-row-note').val() || ''
            });
        });
        return items;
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
            html += '<a class="px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 inline-flex items-center gap-2" href="' + esc(data.export_url) + '"><i class="bx bx-download"></i> Xuất Excel</a>';
        }
        if (data.can_shop_edit) {
            html += '<button type="button" class="px-4 py-2 rounded-lg text-sm font-medium text-white inline-flex items-center gap-2" style="background-color: var(--pos-accent);" id="smreSaveShopBtn"><i class="bx bx-save"></i> Lưu phiếu</button>';
        }
        // Nút Duyệt phiếu: chỉ hiển thị khi đang ở kho (isWarehouse = true)
        if (state.isWarehouse && data.can_warehouse_review && data.request.status === 'submitted') {
            html += '<button type="button" class="px-4 py-2 bg-green-600 hover:bg-green-700 text-white rounded-lg text-sm font-medium inline-flex items-center gap-2" id="smreApproveBtn"><i class="bx bx-check"></i> Duyệt phiếu</button>';
        }
        // Nút Hủy: shop có thể hủy phiếu của mình khi đang chờ duyệt, kho cũng có thể hủy
        if (data.request.status === 'submitted' && (data.can_shop_edit || (state.isWarehouse && data.can_warehouse_review))) {
            html += '<button type="button" class="px-4 py-2 border border-red-300 text-red-600 hover:bg-red-50 rounded-lg text-sm font-medium inline-flex items-center gap-2" id="smreCancelBtn"><i class="bx bx-x"></i> Hủy</button>';
        }
        if (data.can_apply && data.request.status === 'approved') {
            html += '<button type="button" class="px-4 py-2 bg-green-600 hover:bg-green-700 text-white rounded-lg text-sm font-medium inline-flex items-center gap-2" id="smreApplyBtn"><i class="bx bx-upload"></i> Cập nhật max cho shop</button>';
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
        $('[data-smre-tab]').on('click', function () { switchTab($(this).data('smre-tab')); });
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
        $('#smreSellSpeedDays').html('<tr><td colspan="2" class="text-center text-muted py-4">Đang tải...</td></tr>');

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
                $('#smreSellSpeedDays').html('<tr><td colspan="2" class="text-center text-danger">Không tải được dữ liệu.</td></tr>');
                return;
            }

            var data = res.data;
            $('#smreSellSpeedTotal').text(qty(data.total || 0));
            $('#smreSellSpeedAvg').text(qty(data.avg || 0));
            $('#smreSellSpeedWindow').text((data.window_days || 7) + ' ngày');

            var days = data.days || [];
            if (!days.length) {
                $('#smreSellSpeedDays').html('<tr><td colspan="2" class="text-center text-muted">Chưa có dữ liệu bán.</td></tr>');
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
            $('#smreSellSpeedDays').html('<tr><td colspan="2" class="text-center text-danger">Lỗi kết nối.</td></tr>');
        });
    }

    function closeSellSpeedModal() {
        $('#smreSellSpeedModal').addClass('hidden');
    }

    bindEvents();
    loadRequests();
})(jQuery);
