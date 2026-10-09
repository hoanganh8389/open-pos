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
    var searchInput = document.getElementById('pos-bctk-search');
    var searchQuery = '';
    var kind = document.getElementById('pos-bctk-kind');
    var branch = document.getElementById('pos-bctk-branch');
    var detailModal = document.getElementById('order-detail-modal');
    var detailLoading = document.getElementById('order-detail-loading');
    var detailBody = document.getElementById('order-detail-body');
    var detailRecord = document.getElementById('order-detail-record');
    var detailDualContent = document.getElementById('order-detail-dual-content');
    var detailTitle = document.getElementById('order-detail-title');
    var detailCache = {};
    var currentOrderDetail = null;
    var reportRows = [];

    if (branch) {
        var branchSelected = document.getElementById('pos-bctk-branch-selected');
        document.querySelectorAll('input[name="pos-bctk-branch-choice"]').forEach(function (choice) {
            choice.addEventListener('change', function () {
                if (!choice.checked) return;
                branch.value = choice.value;
                if (branchSelected) {
                    branchSelected.textContent = choice.dataset.branchLabel || choice.dataset.branchName || choice.dataset.branchCode || '';
                }
            });
        });
        var branchSearch = document.getElementById('pos-bctk-branch-search');
        if (branchSearch) {
            branchSearch.addEventListener('input', function () {
                var keyword = branchSearch.value.trim().toLocaleLowerCase('vi');
                document.querySelectorAll('.pos-htsoft-picker-row[data-branch-search]').forEach(function (row) {
                    var value = String(row.dataset.branchSearch || '').toLocaleLowerCase('vi');
                    row.hidden = keyword !== '' && value.indexOf(keyword) === -1;
                });
            });
        }
    }
    var reportCard = document.querySelector('.pos-bctk-table-card');
    var primaryTable = document.getElementById('pos-bctk-table');
    var primaryWrap = body ? body.closest('.pos-bctk-table-wrap') : null;
    var returnBody = null;
    var returnFoot = null;
    var returnWrap = null;
    var grandFoot = null;
    var grandWrap = null;

    if (config.reportType === 'sales' && reportCard && primaryWrap) {
        var returnTable = primaryTable.cloneNode(true);
        var saleLabel = document.createElement('div');
        var returnLabel = document.createElement('div');
        returnWrap = document.createElement('div');
        saleLabel.className = 'pos-bctk-split-label';
        saleLabel.id = 'pos-bctk-sale-label';
        returnLabel.className = 'pos-bctk-split-label';
        returnLabel.id = 'pos-bctk-return-label';
        returnTable.id = 'pos-bctk-return-table';
        returnTable.classList.add('pos-bctk-return-table');
        returnTable.removeAttribute('data-excel-server');
        returnTable.setAttribute('data-pos-excel-tools', 'off');
        returnTable.removeAttribute('data-smart-grid-bound');
        returnTable.setAttribute('data-smart-grid-footer', 'manual');
        returnTable.classList.remove('pos-smart-grid');
        Array.from(returnTable.tHead.rows).slice(1).forEach(function (row) { row.remove(); });
        returnTable.querySelectorAll('.pos-excel-resizer').forEach(function (node) { node.remove(); });
        returnBody = returnTable.tBodies[0];
        returnBody.id = 'pos-bctk-return-body';
        returnBody.innerHTML = '';
        returnFoot = returnTable.tFoot;
        returnFoot.id = 'pos-bctk-return-foot';
        returnFoot.innerHTML = '';
        returnFoot.classList.add('hidden');
        returnWrap.className = 'pos-bctk-table-wrap pos-bctk-return-wrap overflow-auto';
        returnWrap.appendChild(returnTable);

        var grandTable = returnTable.cloneNode(true);
        grandTable.id = 'pos-bctk-grand-total-table';
        grandTable.setAttribute('data-pos-smart-grid', 'off');
        grandTable.setAttribute('data-pos-excel-tools', 'off');
        grandTable.removeAttribute('data-smart-grid-bound');
        grandTable.classList.remove('pos-smart-grid', 'pos-bctk-return-table');
        grandTable.tHead.remove();
        grandTable.tBodies[0].remove();
        grandFoot = grandTable.tFoot;
        grandFoot.id = 'pos-bctk-grand-total-foot';
        grandFoot.innerHTML = '';
        grandFoot.classList.remove('hidden');
        grandWrap = document.createElement('div');
        grandWrap.className = 'pos-bctk-grand-total-wrap';
        grandWrap.appendChild(grandTable);

        reportCard.insertBefore(saleLabel, primaryWrap);
        reportCard.insertBefore(returnLabel, primaryWrap.nextSibling);
        reportCard.insertBefore(returnWrap, returnLabel.nextSibling);
        reportCard.insertBefore(grandWrap, returnWrap.nextSibling);

        [primaryWrap, returnWrap].forEach(function (sourceWrap) {
            sourceWrap.addEventListener('scroll', function () {
                [primaryWrap, returnWrap, grandWrap].forEach(function (targetWrap) {
                    if (targetWrap !== sourceWrap) targetWrap.scrollLeft = sourceWrap.scrollLeft;
                });
            });
        });

        function syncSplitColumnWidths() {
            var sourceHeaders = primaryTable.tHead ? primaryTable.tHead.rows[0].cells : [];
            var returnCols = returnTable.querySelectorAll('colgroup col');
            var grandCols = grandTable.querySelectorAll('colgroup col');
            Array.from(sourceHeaders).forEach(function (header, index) {
                var width = header.getBoundingClientRect().width;
                if (width <= 0) return;
                if (returnCols[index]) returnCols[index].style.width = width + 'px';
                if (grandCols[index]) grandCols[index].style.width = width + 'px';
            });
            var tableWidth = primaryTable.getBoundingClientRect().width;
            if (tableWidth > 0) {
                returnTable.style.width = tableWidth + 'px';
                grandTable.style.width = tableWidth + 'px';
            }
        }

        window.setTimeout(syncSplitColumnWidths, 0);
        window.setTimeout(syncSplitColumnWidths, 250);
        if (window.ResizeObserver && primaryTable.tHead) {
            var splitColumnObserver = new ResizeObserver(syncSplitColumnWidths);
            Array.from(primaryTable.tHead.rows[0].cells).forEach(function (header) {
                splitColumnObserver.observe(header);
            });
        }

        function syncAllColumnFilters(eventType) {
            var sources = primaryTable.querySelectorAll('.pos-smart-grid-filter[data-smart-grid-column]');
            var matched = 0;
            sources.forEach(function (source) {
                var columnIndex = source.getAttribute('data-smart-grid-column');
                var target = returnTable.querySelector('.pos-smart-grid-filter[data-smart-grid-column="' + columnIndex + '"]');
                if (!target) return;
                matched += 1;
                var sourceOperator = primaryTable.querySelector('.pos-smart-grid-filter-operator[data-smart-grid-column="' + columnIndex + '"]');
                var targetOperator = returnTable.querySelector('.pos-smart-grid-filter-operator[data-smart-grid-column="' + columnIndex + '"]');
                if (sourceOperator && targetOperator && targetOperator.value !== sourceOperator.value) {
                    targetOperator.value = sourceOperator.value;
                    targetOperator.dispatchEvent(new Event('change', { bubbles: true }));
                }
                var valuesChanged = String(target.dataset.filterValues || '') !== String(source.dataset.filterValues || '');
                if (source.dataset.filterValues) target.dataset.filterValues = source.dataset.filterValues;
                else delete target.dataset.filterValues;
                if (target.value === source.value && !valuesChanged) return;
                target.value = source.value;
                target.dispatchEvent(new Event(eventType || 'input', { bubbles: true }));
            });
            return sources.length > 0 && matched === sources.length;
        }

        function mirrorColumnFilter(event) {
            var source = event.target.closest('.pos-smart-grid-filter, .pos-smart-grid-filter-operator');
            if (!source || !primaryTable.tHead.contains(source)) return;
            var eventType = event.type === 'change' ? 'change' : 'input';
            if (syncAllColumnFilters(eventType)) return;
            // Bảng trả lại được thêm động; nếu Smart Grid chưa dựng xong hàng
            // filter thì thử lại sau, không để lần gõ đầu tiên chỉ lọc bảng bán.
            [0, 100, 300].forEach(function (delay) {
                window.setTimeout(function () { syncAllColumnFilters(eventType); }, delay);
            });
        }
        primaryTable.tHead.addEventListener('input', mirrorColumnFilter);
        primaryTable.tHead.addEventListener('change', mirrorColumnFilter);

        // Đồng bộ cả giá trị có sẵn/autofill ngay sau khi hai Smart Grid khởi tạo.
        [0, 100, 300].forEach(function (delay) {
            window.setTimeout(function () { syncAllColumnFilters('input'); }, delay);
        });

        primaryTable.tHead.rows[0].addEventListener('click', function (event) {
            if (event.target.closest('input, select, button, a, .pos-excel-resizer')) return;
            var sourceHeader = event.target.closest('th');
            if (!sourceHeader) return;
            var columnIndex = Array.from(primaryTable.tHead.rows[0].cells).indexOf(sourceHeader);
            var targetHeader = returnTable.tHead && returnTable.tHead.rows[0]
                ? returnTable.tHead.rows[0].cells[columnIndex]
                : null;
            if (!targetHeader) return;
            window.setTimeout(function () {
                targetHeader.dispatchEvent(new MouseEvent('click', { bubbles: true, clientX: -100 }));
            }, 0);
        });

        reportCard.addEventListener('click', function (event) {
            var toggle = event.target.closest('[data-bctk-section-toggle]');
            if (!toggle) return;
            var section = toggle.getAttribute('data-bctk-section-toggle');
            var targetWrap = section === 'return' ? returnWrap : primaryWrap;
            var collapsed = !targetWrap.classList.contains('is-section-collapsed');
            targetWrap.classList.toggle('is-section-collapsed', collapsed);
            toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            toggle.textContent = collapsed ? 'Hiện' : 'Ẩn';
        });
    }

    function initLedgerViewControls() {
        var main = document.querySelector('.pos-bctk-report.is-density-compact');
        var reportType = main ? String(main.dataset.reportType || '') : '';
        if (reportType !== 'ledger' && reportType !== 'cskh' && reportType !== 'sales' && reportType !== 'sales_summary') return;
        var workspace = main ? main.querySelector('.pos-ledger-workspace') : null;
        var collapseButton = main ? main.querySelector('[data-bctk-filter-toggle]') : null;
        if (!main || !workspace) return;

        function readPreference(key, fallback) {
            try {
                var stored = window.localStorage.getItem(key);
                return stored === null ? fallback : stored === '1';
            } catch (error) {
                return fallback;
            }
        }

        function savePreference(key, value) {
            try { window.localStorage.setItem(key, value ? '1' : '0'); } catch (error) { /* storage có thể bị chặn */ }
        }

        function setCollapsed(collapsed) {
            workspace.classList.toggle('is-filter-collapsed', collapsed);
            if (!collapseButton) return;
            collapseButton.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            collapseButton.title = collapsed ? 'Mở tiêu chí tìm kiếm' : 'Thu gọn tiêu chí tìm kiếm';
        }

        var preferenceKey = 'tgs_pos_' + reportType + '_filter_collapsed';
        var collapsed = readPreference(preferenceKey, false);
        setCollapsed(collapsed);

        if (collapseButton) {
            collapseButton.addEventListener('click', function () {
                collapsed = !workspace.classList.contains('is-filter-collapsed');
                setCollapsed(collapsed);
                savePreference(preferenceKey, collapsed);
            });
        }

        /* Cột có thể được kéo đổi độ rộng bởi smart-grid. Đo kích thước thật để
           ba cột ghim không hở hoặc chồng nhau sau mỗi lần resize. */
        window.setTimeout(function () {
            var table = document.getElementById('pos-bctk-table');
            if (!table || !table.tHead || !table.tHead.rows.length) return;
            var headers = table.tHead.rows[0].cells;

            function syncFrozenOffsets() {
                if (!headers[0] || !headers[1]) return;
                main.style.setProperty('--pos-ledger-freeze-stt', headers[0].getBoundingClientRect().width + 'px');
                main.style.setProperty('--pos-ledger-freeze-sku', headers[1].getBoundingClientRect().width + 'px');
            }

            syncFrozenOffsets();
            if (window.ResizeObserver) {
                var observer = new ResizeObserver(syncFrozenOffsets);
                observer.observe(headers[0]);
                observer.observe(headers[1]);
            } else {
                window.addEventListener('resize', syncFrozenOffsets);
            }
        }, 0);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { window.setTimeout(initLedgerViewControls, 0); });
    } else {
        initLedgerViewControls();
    }

    /**
     * Dải nhắc phiếu cha ↔ phiếu tách mã Z, giống hệt màn Đơn hàng.
     * Đơn có tách bill mà chỉ hoàn/đối chiếu một phiếu là sót hàng.
     */
    function renderRelatedTickets(detail) {
        if (window.TGSOrderDetailModal) window.TGSOrderDetailModal.renderRelated(detail);
    }
    var noteModal = document.getElementById('report-order-note-modal');
    var today = new Date().toISOString().slice(0, 10);

    from.value = today;
    to.value = today;

    /*
     * Modal hoàn dùng chung — xem assets/js/pos-return-modal.js
     *
     * PHẢI ĐỢI DOM SẴN SÀNG. File này nạp ở footer không `defer` nên chạy NGAY
     * lúc phân tích trang, còn pos-return-modal.js nạp ở head có `defer` nên
     * chạy SAU. Gọi thẳng ở đây thì window.TGSReturnModal còn chưa có: không
     * nổ lỗi, chỉ lặng lẽ bỏ qua init — modal hoàn mở lên vẫn chạy nhưng không
     * biết đóng bill nào, hoàn xong không tải lại danh sách.
     * Script `defer` luôn chạy xong trước DOMContentLoaded, nên chờ ở đây là đủ.
     */
    function initReturnModal() {
        if (!window.TGSReturnModal) return;
        window.TGSReturnModal.init({
            getOrderDetail: function () { return currentOrderDetail; },
            closeOrderDetail: function () { closeOrderDetail(); },
            onDone: function () { load(); },
        });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initReturnModal);
    } else {
        initReturnModal();
    }

    /*
     * ─── MỞ SẴN THEO MỘT KHÁCH ──────────────────────────────────────────
     *
     * POS mở trang này qua ?phone=... khi bấm "Lịch sử khách mua". Đổ số vào ô
     * tìm là đủ: bộ lọc phía server đã quét cả cột kh_dt.
     *
     * Và phải NỚI KHOẢNG NGÀY. Trang mặc định lọc đúng hôm nay — hợp lý cho
     * báo cáo trong ngày, nhưng bấm "lịch sử khách mua" mà chỉ thấy hôm nay
     * thì gần như luôn trống rỗng, đúng lúc nhân viên cần nhìn khách này trước
     * giờ mua gì.
     */
    var initialParams = new URLSearchParams(window.location.search);
    var presetPhone = (initialParams.get('phone') || '').trim();

    if (presetPhone !== '') {
        searchQuery = presetPhone;
        if (searchInput) searchInput.value = presetPhone;

        var yearAgo = new Date();
        yearAgo.setFullYear(yearAgo.getFullYear() - 1);
        from.value = yearAgo.toISOString().slice(0, 10);
    }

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

    function dateTime(value) {
        if (window.posFormatDateTime) return window.posFormatDateTime(value);
        var text = String(value == null ? '' : value).trim();
        var match = text.match(/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/);
        return match ? match[3] + '/' + match[2] + '/' + match[1] + (match[4] ? ' ' + match[4] + ':' + match[5] : '') : text;
    }

    function display(value, column) {
        if (column.money) return value === '' || value == null ? '' : money(value);
        if (column.number) return num(value);
        if (column.key === 'tra_lai') return value ? 'C\u00f3' : '';
        var text = String(value == null ? '' : value);
        if (column.key === 'ngay' || column.key === 'created_at' || column.key === 'updated_at') return dateTime(text);
        return text;
    }

    function colspan() {
        return config.columns.length + 1;
    }

    function cell(key, value, classes) {
        return '<td data-bctk-key="' + esc(key) + '" class="px-2 py-1 ' + (classes || '') + '" title="' + esc(value) + '">' + esc(value) + '</td>';
    }

    function reportValue(row, key) {
        var value = row[key];
        if (row.tra_lai && (key === 'qty' || key === 'tien' || key === 'thue' || key === 'truoc_thue')) {
            return -Math.abs(Number(value || 0));
        }
        return value;
    }

    function totalsFor(rows) {
        var totals = {};
        (config.totals || []).forEach(function (key) {
            totals[key] = rows.reduce(function (sum, row) {
                return sum + Number(reportValue(row, key) || 0);
            }, 0);
        });
        return totals;
    }

    function dataRow(row, rowIndex) {
        var orderId = Number(row.sale_ledger_id || 0);
        var rowAttrs = '';
        var rowBlogId = Number(row.report_blog_id || config.currentBlogId || 0);
        if (config.orderDetails && orderId > 0 && rowBlogId === Number(config.currentBlogId || 0)) {
            rowAttrs += ' data-order-id="' + orderId + '" class="cursor-pointer hover:bg-blue-50" tabindex="0" role="button" title="Bấm để xem chi tiết phiếu"';
        }
        // Drill-down thẻ kho: mỗi dòng mã hàng -> soi lịch sử nhập/xuất chi tiết.
        if (!rowAttrs && config.stockCardUrl && row.sku) {
            rowAttrs += ' data-stock-sku="' + esc(row.sku) + '" class="cursor-pointer hover:bg-blue-50" tabindex="0" role="button" title="Bấm để xem thẻ kho chi tiết"';
        }
        // Phiếu hoàn còn nợ khách (Tổng hợp bán hàng) → nút "Trả lại tiền" ngay ô Còn nợ.
        var canPay = config.reportType === 'sales_summary' && Number(row.return_ledger_id || 0) > 0
            && Number(row.con_no || 0) > 0 && rowBlogId === Number(config.currentBlogId || 0)
            && !!window.TGSReturnPayment;
        return '<tr' + rowAttrs + '>' + cell('stt', (rowIndex + 1).toLocaleString('vi-VN'), 'pos-bctk-stt text-right') + config.columns.map(function (column) {
            var align = column.money || column.number ? ' text-right' : '';
            if (canPay && column.key === 'con_no') {
                var shown = display(reportValue(row, column.key), column);
                return '<td data-bctk-key="con_no" class="px-2 py-1 text-right" title="' + esc(shown) + '">'
                    + '<span style="display:inline-flex;align-items:center;gap:6px;justify-content:flex-end">' + esc(shown)
                    + '<button type="button" data-return-pay="' + Number(row.return_ledger_id) + '" title="Trả lại tiền cho khách"'
                    + ' style="border:1px solid #fecdd3;background:#fff1f2;color:#be123c;border-radius:6px;padding:0 6px;font-size:12px;font-weight:600;cursor:pointer;line-height:20px">💸 Trả</button>'
                    + '</span></td>';
            }
            if (column.key === 'km_thu_cong') {
                return '<td data-bctk-key="km_thu_cong" class="px-2 py-1 text-center" title="' + (row.km_thu_cong ? 'Đơn có quà tặng được thêm thủ công' : '') + '">'
                    + (row.km_thu_cong ? 'Có' : '')
                    + '</td>';
            }
            return cell(column.key, display(reportValue(row, column.key), column), align);
        }).join('') + '</tr>';
    }

    function render(rows) {
        rows = Array.isArray(rows) ? rows : [];
        if (config.reportType === 'ledger') {
            var skuCollator = new Intl.Collator('vi', { numeric: false, sensitivity: 'base' });
            rows = rows.slice().sort(function (left, right) {
                return skuCollator.compare(String(left.sku || ''), String(right.sku || ''));
            });
            if (primaryTable && primaryTable.tHead) {
                var ledgerHeaders = Array.from(primaryTable.tHead.rows[0].cells);
                var skuIndex = ledgerHeaders.findIndex(function (header) { return header.dataset.bctkKey === 'sku'; });
                ledgerHeaders.forEach(function (header) { header.removeAttribute('aria-sort'); });
                if (skuIndex >= 0) {
                    ledgerHeaders[skuIndex].setAttribute('aria-sort', 'ascending');
                    if (primaryTable._posSmartGrid) {
                        primaryTable._posSmartGrid.sortIndex = skuIndex;
                        primaryTable._posSmartGrid.sortDirection = 'ascending';
                        primaryTable._posSmartGrid.sortType = 'code';
                    }
                }
            }
        }
        reportRows = rows;
        if (count) count.textContent = rows.length.toLocaleString('vi-VN') + ' ' + (config.count || 'd\u00f2ng');

        if (!rows.length) {
            body.innerHTML = '<tr><td colspan="' + colspan() + '" class="px-3 py-8 text-center text-slate-500">Kh\u00f4ng c\u00f3 d\u1eef li\u1ec7u.</td></tr>';
            if (returnBody) returnBody.innerHTML = '';
            if (reportCard) reportCard.classList.remove('is-split-sales');
            if (grandFoot) grandFoot.innerHTML = '';
            foot.classList.add('hidden');
            return;
        }

        var splitSalesAndReturns = config.reportType === 'sales' && kind && kind.value === 'all';
        if (splitSalesAndReturns) {
            var saleRows = rows.filter(function (row) { return !row.tra_lai; });
            var returnRows = rows.filter(function (row) { return !!row.tra_lai; });
            primaryTable.setAttribute('data-smart-grid-footer', 'manual');
            reportCard.classList.add('is-split-sales');
            document.getElementById('pos-bctk-sale-label').innerHTML = '<span>Hàng bán (' + saleRows.length.toLocaleString('vi-VN') + ' dòng)</span><button type="button" data-bctk-section-toggle="sale" aria-expanded="true">Ẩn</button>';
            document.getElementById('pos-bctk-return-label').innerHTML = '<span>Hàng trả lại (' + returnRows.length.toLocaleString('vi-VN') + ' dòng)</span><button type="button" data-bctk-section-toggle="return" aria-expanded="true">Ẩn</button>';
            primaryWrap.classList.remove('is-section-collapsed');
            returnWrap.classList.remove('is-section-collapsed');
            body.innerHTML = saleRows.length ? saleRows.map(dataRow).join('') : '<tr><td colspan="' + colspan() + '" class="px-3 py-4 text-center text-slate-500">Không có hàng bán.</td></tr>';
            returnBody.innerHTML = returnRows.length ? returnRows.map(dataRow).join('') : '<tr><td colspan="' + colspan() + '" class="px-3 py-4 text-center text-slate-500">Không có hàng trả lại.</td></tr>';
            var saleTotals = totalsFor(saleRows);
            var returnTotals = totalsFor(returnRows);
            var combinedTotals = totalsFor(rows);
            foot.innerHTML = totalRow(saleRows.length.toLocaleString('vi-VN'), saleTotals);
            foot.classList.remove('hidden');
            returnFoot.innerHTML = totalRow(returnRows.length.toLocaleString('vi-VN'), returnTotals);
            returnFoot.classList.remove('hidden');
            grandFoot.innerHTML = totalRow('Tổng cộng', combinedTotals);
        } else {
            if (primaryTable) primaryTable.removeAttribute('data-smart-grid-footer');
            if (reportCard) reportCard.classList.remove('is-split-sales');
            body.innerHTML = reportRows.map(dataRow).join('');
            var totals = totalsFor(rows);
            foot.innerHTML = '<tr>' + cell('stt', 'T\u1ed5ng', 'pos-bctk-stt') + config.columns.map(function (column) {
                return cell(column.key, totals[column.key] !== undefined ? (column.money ? money(totals[column.key]) : num(totals[column.key])) : '', 'text-right');
            }).join('') + '</tr>';
            foot.classList.remove('hidden');
        }
    }

    function totalRow(label, totals) {
        return '<tr>' + cell('stt', '', 'pos-bctk-stt') + config.columns.map(function (column, index) {
            var value = totals[column.key] !== undefined
                ? (column.money ? money(totals[column.key]) : num(totals[column.key]))
                : (index === 0 ? label : '');
            return cell(column.key, value, column.money || column.number ? 'text-right' : '');
        }).join('') + '</tr>';
    }

    function closeOrderDetail() {
        if (!detailModal) return;
        detailModal.classList.add('hidden');
        detailModal.classList.remove('flex');
        currentOrderDetail = null;
    }

    function setOrderPaneCollapsed(name, collapsed) {
        if (!detailDualContent) return;
        var pane = detailDualContent.querySelector('.order-detail-' + name + '-pane');
        var button = detailDualContent.querySelector('[data-order-pane-toggle="' + name + '"]');
        var otherName = name === 'receipt' ? 'record' : 'receipt';
        var otherPane = detailDualContent.querySelector('.order-detail-' + otherName + '-pane');

        // Luôn giữ ít nhất một phần đang mở để modal không rơi vào trạng thái trống.
        if (collapsed && otherPane && otherPane.classList.contains('is-collapsed')) {
            setOrderPaneCollapsed(otherName, false);
        }

        if (pane) pane.classList.toggle('is-collapsed', collapsed);
        detailDualContent.classList.toggle('is-' + name + '-collapsed', collapsed);
        if (button) {
            button.textContent = collapsed ? 'Hiện' : 'Ẩn';
            button.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        }
    }

    function resetOrderPanes() {
        setOrderPaneCollapsed('receipt', false);
        setOrderPaneCollapsed('record', false);
    }

    function renderOrderRecord(detail) {
        var items = Array.isArray(detail.items) ? detail.items : [];
        var totalQty = 0;
        var totalDiscount = 0;
        var totalLineAmount = 0;
        var info = [
            ['Mã phiếu', detail.code || ''],
            ['Mã HTsoft', detail.ma_htsoft || '(chưa đẩy)'],
            ['Ngày giờ', dateTime(detail.created_at || '')],
            ['Nhân viên', detail.cashier_name || ''],
            ['Khách hàng', detail.customer_name || 'Khách lẻ'],
            ['Điện thoại', detail.customer_phone || ''],
            ['Thanh toán', detail.payment_method_label || detail.payment_method || ''],
            ['Giao hàng', detail.delivery_method || ''],
            ['Nguồn bán', detail.sale_source || ''],
            ['Lý do xuất', detail.export_reason || ''],
            ['Tổng tiền', money(detail.total || 0)]
        ];

        var rows = items.map(function (item, index) {
            var qty = Number(item.unit_quantity || item.qty || 0);
            var unitPrice = Number(item.display_price_after_tax || item.unit_price_after_tax || item.price || 0);
            var discountAmount = Number(item.display_discount_amount || 0);
            var lineTotal = Number(item.display_line_total || (qty * unitPrice) || 0);
            totalQty += qty;
            totalDiscount += discountAmount;
            totalLineAmount += lineTotal;
            var lotText = '';
            if (Array.isArray(item.lot_details) && item.lot_details.length) {
                lotText = item.lot_details.map(function (lot) {
                    var code = lot.lot_number || lot.lot_no || lot.barcode || '';
                    var expiry = lot.expiry_date || lot.exp || lot.exp_date || '';
                    return code + (expiry ? ' / ' + expiry : '');
                }).filter(Boolean).join(', ');
            } else if (Array.isArray(item.lot_barcodes)) {
                lotText = item.lot_barcodes.filter(Boolean).join(', ');
            }
            return '<tr>' +
                '<td class="text-right">' + (index + 1) + '</td>' +
                '<td>' + esc(item.sku || item.barcode_main || '') + '</td>' +
                '<td title="' + esc(item.name || '') + '">' + esc(item.name || '') + '</td>' +
                '<td>' + esc(item.unit_name || item.selectedSaleUnit || item.unit || '') + '</td>' +
                '<td class="text-right">' + esc(num(qty)) + '</td>' +
                '<td class="text-right">' + esc(money(unitPrice)) + '</td>' +
                '<td class="text-right">' + esc(money(discountAmount)) + '</td>' +
                '<td class="text-right">' + esc(money(lineTotal)) + '</td>' +
                '<td title="' + esc(lotText) + '">' + esc(lotText) + '</td>' +
            '</tr>';
        }).join('');

        return '<div class="order-record-meta">' + info.map(function (entry) {
            return '<div><span>' + esc(entry[0]) + '</span><strong>' + esc(entry[1] || '—') + '</strong></div>';
        }).join('') + '</div>' +
        '<div class="order-record-note"><span>Ghi chú</span><p>' + esc(detail.order_note || '') + '</p></div>' +
        '<div class="order-record-table-wrap"><table class="order-record-table" data-pos-smart-grid="off" data-pos-excel-tools="off">' +
            '<thead><tr><th>#</th><th>Mã hàng</th><th>Tên hàng</th><th>ĐVT MR</th><th>SL ĐVT MR</th><th>Đơn giá</th><th>Chiết khấu</th><th>Thành tiền</th><th>Lô / HSD</th></tr></thead>' +
            '<tbody>' + (rows || '<tr><td colspan="9" class="text-center">Không có dòng hàng.</td></tr>') + '</tbody>' +
            '<tfoot><tr><td class="text-right">' + esc(num(items.length)) + '</td><td></td><td></td><td></td>' +
                '<td class="text-right">' + esc(num(totalQty)) + '</td><td></td>' +
                '<td class="text-right">' + esc(money(totalDiscount)) + '</td>' +
                '<td class="text-right">' + esc(money(totalLineAmount)) + '</td><td></td></tr></tfoot>' +
        '</table></div>';
    }


    /*
     * Trạng thái hai nút hoàn ở bill — dùng CHUNG luật với màn Đơn hàng.
     *
     * Trước đây màn này tự tính hạn hoàn bằng một hàm riêng. Hai bản luật cho
     * cùng một câu hỏi "đơn này còn hoàn được không" là kiểu gì cũng có ngày
     * trả lời khác nhau, mà không ai biết bản nào đúng.
     */
    function updateOrderActions() {
        var returnButton = document.getElementById('detail-return-btn');
        var offsetButton = document.getElementById('detail-offset-return-btn');
        if (!returnButton || !window.TGSReturnModal) return;

        // Nhãn, tooltip và luật hạn hoàn đều do module quyết định — không tự ghép
        // chuỗi ở đây, hai màn ghép riêng là hai màn nói khác nhau.
        var labels = window.TGSReturnModal.describeButtons(currentOrderDetail);

        returnButton.disabled = !labels.eligible;
        returnButton.textContent = labels.plain.label;
        returnButton.title = labels.plain.title;
        returnButton.classList.toggle('opacity-50', returnButton.disabled);
        returnButton.classList.toggle('cursor-not-allowed', returnButton.disabled);

        if (offsetButton) {
            /* Quá hạn hoàn thì ẩn hẳn lựa chọn kết hợp đổi trả. */
            offsetButton.hidden = !labels.eligible;
            offsetButton.disabled = returnButton.disabled;
            offsetButton.textContent = labels.offset.label;
            offsetButton.title = labels.offset.title;
            offsetButton.classList.toggle('opacity-50', offsetButton.disabled);
            offsetButton.classList.toggle('cursor-not-allowed', offsetButton.disabled);
        }
    }

    function fetchOrderDetail(orderId, forceReload) {
        if (!forceReload && detailCache[orderId]) return Promise.resolve(detailCache[orderId]);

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
        resetOrderPanes();
        currentOrderDetail = null;
        renderRelatedTickets(null);
        updateOrderActions();
        if (detailTitle) detailTitle.textContent = detailRecord ? 'Hóa đơn và chi tiết phiếu' : 'Chi tiết phiếu bán hàng';
        detailLoading.textContent = 'Đang tải chi tiết...';
        detailLoading.classList.remove('hidden', 'text-rose-600');
        detailBody.classList.add('hidden');
        detailBody.innerHTML = '';
        if (detailRecord) {
            detailRecord.classList.add('hidden');
            detailRecord.innerHTML = '';
        }
        if (detailDualContent) detailDualContent.classList.add('hidden');

        // Luôn tải mới: bill có thể vừa bị sửa dòng hàng ở màn báo cáo VAT (bc-tk).
        fetchOrderDetail(orderId, true).then(function (detail) {
            if (!window.TGSReceiptTemplate || typeof window.TGSReceiptTemplate.generate !== 'function') {
                throw new Error('Không tải được mẫu phiếu bán hàng.');
            }
            if (detailTitle) {
                detailTitle.textContent = (detailRecord ? 'Hóa đơn và chi tiết phiếu' : 'Chi tiết phiếu bán hàng') + (detail.code ? ' · ' + detail.code : '');
            }
            currentOrderDetail = detail;
            detailBody.innerHTML = window.TGSReceiptTemplate.generate(detail, config.store || {});
            if (detailRecord) {
                detailRecord.innerHTML = renderOrderRecord(detail);
                detailRecord.classList.remove('hidden');
            }
            if (detailDualContent) detailDualContent.classList.remove('hidden');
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
        return fetch(settings.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (response) { return response.json(); })
            .then(function (response) {
                if (!response.success) throw new Error(response.data && response.data.message ? response.data.message : 'Không lưu được ghi chú.');
                currentOrderDetail.order_note = String(response.data.order_note || '');
                detailCache[currentOrderDetail.id] = currentOrderDetail;
                if (detailBody && window.TGSReceiptTemplate) {
                    detailBody.innerHTML = window.TGSReceiptTemplate.generate(currentOrderDetail, config.store || {});
                }
                if (detailRecord) detailRecord.innerHTML = renderOrderRecord(currentOrderDetail);
                closeOrderNote();
            })
            .catch(function (error) { alert(error.message); })
            .finally(function () {
                saveButton.disabled = false;
                saveButton.textContent = 'Lưu ghi chú';
            });
    }




    /*
     * Hoàn hàng đi qua ĐÚNG module mà màn Đơn hàng dùng.
     *
     * Trước đây màn này tự dựng một modal riêng, chỉ có ô nhập số lượng — không
     * ĐVT, không đơn giá, không biết còn hoàn được bao nhiêu. Cùng một việc mà
     * nhân viên thấy hai giao diện khác nhau tuỳ mở từ đâu.
     */
    function openReturnFromDetail(options) {
        if (!currentOrderDetail || !window.TGSReturnModal) return;

        var eligibility = window.TGSReturnModal.getEligibility(currentOrderDetail);
        if (!eligibility.eligible) {
            var when = eligibility.deadline
                ? window.TGSReturnModal.formatDateTime(eligibility.deadline) : '';
            alert(when
                ? 'Chỉ được hoàn hàng trong vòng 3 ngày làm việc, đến hết ' + when + '.'
                : 'Đơn này đã quá hạn hoàn hàng.');
            return;
        }

        // Chụp lại bill TRƯỚC khi đóng: closeOrderDetail() gán currentOrderDetail = null
        var detail = currentOrderDetail;
        var orderId = Number(detail.id || 0);
        closeOrderDetail();
        window.TGSReturnModal.open(orderId, Object.assign({ detail: detail }, options || {}));
    }

    function openOffsetReturnFromDetail() {
        openReturnFromDetail({ offset: true });
    }


    function load() {
        if (searchInput) searchQuery = searchInput.value.trim();
        if (reportCard) reportCard.classList.remove('is-split-sales');
        body.innerHTML = '<tr><td colspan="' + colspan() + '" class="px-3 py-8 text-center text-slate-500">\u0110ang t\u1ea3i d\u1eef li\u1ec7u...</td></tr>';

        var data = new FormData();
        data.append('action', config.action);
        data.append('nonce', settings.nonce || '');
        data.append('from', from.value);
        data.append('to', to.value);
        data.append('search', searchQuery);
        if (kind) data.append('kind', kind.value);
        if (branch) data.append('blog_id', branch.value);

        return fetch(settings.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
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

    // Nút "💸 Trả" ở ô Còn nợ: bắt ở pha CAPTURE để không mở nhầm màn chi tiết phiếu của dòng.
    // Cấp document: phủ cả bảng phiếu hoàn riêng (returnBody) khi xem "Tất cả".
    if (config.reportType === 'sales_summary') {
        document.addEventListener('click', function (event) {
            var btn = event.target.closest('[data-return-pay]');
            if (!btn || !window.TGSReturnPayment) return;
            event.preventDefault();
            event.stopPropagation();
            window.TGSReturnPayment.open(Number(btn.getAttribute('data-return-pay') || 0), {
                ajaxUrl: settings.ajaxUrl,
                nonce: settings.nonce,
                onDone: function () { load(); }
            });
        }, true);
    }

    if (window.TGSPosTabSync) {
        window.TGSPosTabSync.register(load);
    }

    document.getElementById('pos-bctk-refresh').addEventListener('click', load);
    document.getElementById('pos-bctk-apply').addEventListener('click', load);
    if (searchInput) {
        searchInput.addEventListener('keydown', function (event) {
            if (event.key !== 'Enter') return;
            event.preventDefault();
            load();
        });
    }
    var resetButton = document.getElementById('pos-bctk-reset');
    if (resetButton) {
        resetButton.addEventListener('click', function () {
            var today = new Date().toISOString().slice(0, 10);
            if (window.posSetDateInputValue) {
                window.posSetDateInputValue(from, today);
                window.posSetDateInputValue(to, today);
            } else {
                from.value = today;
                to.value = today;
            }
            load();
        });
    }

    document.getElementById('pos-bctk-table').addEventListener('pos:excel-export-all', function (event) {
        event.detail.handled = true;
        event.detail.resolve(reportRows.map(function (row, index) {
            return [index + 1].concat(config.columns.map(function (column) {
                return display(reportValue(row, column.key), column);
            }));
        }));
    });

    /* ================================================================
     * TRỢ GIÚP ĐỐI SOÁT: BTsoft (báo cáo đang xem) ↔ Excel HTsoft, theo SỐ PHIẾU.
     * So tổng "Trước thuế" từng phiếu; báo lệch tiền + phiếu chỉ-có-1-bên.
     * ============================================================== */
    (function initReconcile() {
        var openBtn = document.getElementById('pos-bctk-reconcile');
        var modal = document.getElementById('pos-recon-modal');
        if (!openBtn || !modal) return; // chỉ có ở màn Báo cáo bán hàng

        var fileInput = document.getElementById('pos-recon-file');
        var mapBox = document.getElementById('pos-recon-map');
        var sheetSel = document.getElementById('pos-recon-sheet');
        var codeSel = document.getElementById('pos-recon-col-code');
        var amtSel = document.getElementById('pos-recon-col-amt');
        var runBtn = document.getElementById('pos-recon-run');
        var summaryEl = document.getElementById('pos-recon-summary');
        var resultEl = document.getElementById('pos-recon-result');
        var workbook = null;

        function normCode(v) { return String(v == null ? '' : v).trim().toUpperCase().replace(/\s+/g, ''); }
        function toNum(v) {
            if (typeof v === 'number') return v;
            var s = String(v == null ? '' : v).replace(/[^\d,.\-]/g, '').trim();
            if (!s) return 0;
            if (s.indexOf('.') !== -1 && s.indexOf(',') !== -1) { s = s.replace(/\./g, '').replace(',', '.'); }
            else if (/^-?\d{1,3}(\.\d{3})+$/.test(s)) { s = s.replace(/\./g, ''); }
            else if (s.indexOf(',') !== -1) { s = s.replace(',', '.'); }
            var n = Number(s); return isFinite(n) ? n : 0;
        }
        function fmt(n) { return Math.round(n).toLocaleString('vi-VN') + ' đ'; }

        function openModal() { modal.classList.remove('hidden'); modal.classList.add('flex'); }
        function closeModal() { modal.classList.add('hidden'); modal.classList.remove('flex'); }

        // BTsoft: gộp "trước thuế" theo số phiếu (pbh) từ dữ liệu báo cáo đang xem.
        function btsoftMap() {
            var m = {};
            (reportRows || []).forEach(function (r) {
                var code = normCode(r.pbh);
                if (!code) return;
                m[code] = (m[code] || 0) + toNum(r.truoc_thue);
            });
            return m;
        }

        // Đổ dropdown cột từ dòng tiêu đề của sheet; auto-đoán cột số phiếu + trước thuế.
        function fillColumns() {
            var name = sheetSel.value;
            var sheet = workbook && workbook.Sheets[name];
            if (!sheet) return;
            var aoa = window.XLSX.utils.sheet_to_json(sheet, { header: 1, raw: false, defval: '' }) || [];
            var header = aoa[0] || [];
            var optsHtml = header.map(function (h, i) {
                var label = String(h || '').trim() || ('Cột ' + String.fromCharCode(65 + (i % 26)));
                return '<option value="' + i + '">' + label.replace(/[<>&]/g, '') + '</option>';
            }).join('');
            codeSel.innerHTML = optsHtml;
            amtSel.innerHTML = optsHtml;
            // Auto-đoán theo tên tiêu đề (bỏ dấu).
            var norm = function (s) { return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); };
            header.forEach(function (h, i) {
                var t = norm(h);
                if (/(so ?phieu|so ?hd|so ?hoa ?don|bhdcode|ma ?phieu|^so$)/.test(t)) { codeSel.value = String(i); }
                if (/(truoc ?thue|chua ?thue|pretax|thanh ?tien ?truoc)/.test(t)) { amtSel.value = String(i); }
            });
        }

        fileInput.addEventListener('change', function () {
            var f = fileInput.files && fileInput.files[0];
            resultEl.innerHTML = ''; summaryEl.classList.add('hidden');
            if (!f) { mapBox.classList.add('hidden'); return; }
            if (!window.XLSX) { resultEl.innerHTML = '<p class="text-rose-600">Thư viện đọc Excel chưa sẵn sàng — tải lại trang.</p>'; return; }
            var reader = new FileReader();
            reader.onload = function (e) {
                try {
                    workbook = window.XLSX.read(e.target.result, { type: 'array' });
                    sheetSel.innerHTML = (workbook.SheetNames || []).map(function (n) {
                        return '<option value="' + n.replace(/[<>&"]/g, '') + '">' + n.replace(/[<>&]/g, '') + '</option>';
                    }).join('');
                    fillColumns();
                    mapBox.classList.remove('hidden');
                } catch (err) {
                    resultEl.innerHTML = '<p class="text-rose-600">Không đọc được file Excel: ' + (err.message || '') + '</p>';
                }
            };
            reader.readAsArrayBuffer(f);
        });
        sheetSel.addEventListener('change', fillColumns);

        runBtn.addEventListener('click', function () {
            var name = sheetSel.value;
            var sheet = workbook && workbook.Sheets[name];
            if (!sheet) { return; }
            var ci = parseInt(codeSel.value, 10);
            var ai = parseInt(amtSel.value, 10);
            var aoa = window.XLSX.utils.sheet_to_json(sheet, { header: 1, raw: false, defval: '' }) || [];
            // HTsoft: gộp theo số phiếu (bỏ dòng tiêu đề).
            var ht = {};
            for (var i = 1; i < aoa.length; i++) {
                var row = aoa[i] || [];
                var code = normCode(row[ci]);
                if (!code) continue;
                ht[code] = (ht[code] || 0) + toNum(row[ai]);
            }
            var bt = btsoftMap();

            var diff = [], onlyBt = [], onlyHt = [];
            Object.keys(bt).forEach(function (code) {
                if (Object.prototype.hasOwnProperty.call(ht, code)) {
                    var d = Math.round(bt[code]) - Math.round(ht[code]);
                    if (d !== 0) { diff.push({ code: code, bt: bt[code], ht: ht[code], d: d }); }
                } else { onlyBt.push({ code: code, bt: bt[code] }); }
            });
            Object.keys(ht).forEach(function (code) {
                if (!Object.prototype.hasOwnProperty.call(bt, code)) { onlyHt.push({ code: code, ht: ht[code] }); }
            });
            diff.sort(function (a, b) { return Math.abs(b.d) - Math.abs(a.d); });

            summaryEl.classList.remove('hidden');
            summaryEl.innerHTML = 'BTsoft: <b>' + Object.keys(bt).length + '</b> phiếu · HTsoft: <b>' + Object.keys(ht).length
                + '</b> phiếu · <span class="text-rose-600">Lệch tiền: <b>' + diff.length + '</b></span> · '
                + '<span class="text-amber-600">Chỉ BTsoft: <b>' + onlyBt.length + '</b></span> · '
                + '<span class="text-sky-600">Chỉ HTsoft: <b>' + onlyHt.length + '</b></span>';

            function tbl(title, cls, rows, cols) {
                if (!rows.length) return '<div class="mb-3"><div class="' + cls + ' font-semibold">' + title + ': 0</div></div>';
                var head = '<tr>' + cols.map(function (c) { return '<th class="border-b px-2 py-1 text-left">' + c.h + '</th>'; }).join('') + '</tr>';
                var bodyHtml = rows.map(function (r) {
                    return '<tr>' + cols.map(function (c) { return '<td class="border-b px-2 py-1 ' + (c.num ? 'text-right' : '') + '">' + c.v(r) + '</td>'; }).join('') + '</tr>';
                }).join('');
                return '<div class="mb-4"><div class="' + cls + ' font-semibold mb-1">' + title + ': ' + rows.length + '</div>'
                    + '<table class="w-full text-xs border border-slate-200">' + head + bodyHtml + '</table></div>';
            }
            resultEl.innerHTML =
                tbl('⚠ LỆCH TIỀN (số phiếu có ở cả 2, khác tiền)', 'text-rose-600', diff, [
                    { h: 'Số phiếu', v: function (r) { return r.code; } },
                    { h: 'BTsoft', num: 1, v: function (r) { return fmt(r.bt); } },
                    { h: 'HTsoft', num: 1, v: function (r) { return fmt(r.ht); } },
                    { h: 'Chênh (BT−HT)', num: 1, v: function (r) { return '<b>' + fmt(r.d) + '</b>'; } }
                ])
                + tbl('🟡 CHỈ CÓ Ở BTsoft (HTsoft thiếu)', 'text-amber-600', onlyBt, [
                    { h: 'Số phiếu', v: function (r) { return r.code; } },
                    { h: 'BTsoft', num: 1, v: function (r) { return fmt(r.bt); } }
                ])
                + tbl('🔵 CHỈ CÓ Ở HTsoft (BTsoft thiếu)', 'text-sky-600', onlyHt, [
                    { h: 'Số phiếu', v: function (r) { return r.code; } },
                    { h: 'HTsoft', num: 1, v: function (r) { return fmt(r.ht); } }
                ]);
        });

        openBtn.addEventListener('click', function () {
            if (!reportRows || !reportRows.length) { alert('Chưa có dữ liệu báo cáo — bấm Lọc để tải dữ liệu BTsoft trước.'); return; }
            resultEl.innerHTML = '<p class="text-slate-500">Chọn file Excel HTsoft (số phiếu + trước thuế) rồi bấm "Đối soát".</p>';
            openModal();
        });
        Array.prototype.forEach.call(modal.querySelectorAll('[data-recon-close]'), function (el) {
            el.addEventListener('click', closeModal);
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.classList.contains('hidden')) closeModal(); });
    }());

    // Drill-down thẻ kho chi tiết (chỉ báo cáo Sổ kho theo mặt hàng): bấm 1 dòng mã hàng -> mở thẻ kho.
    if (config.stockCardUrl) {
        var openStockCard = function (event) {
            var row = event.target.closest('tr[data-stock-sku]');
            if (!row) return;
            if (event.type === 'keydown' && event.key !== 'Enter' && event.key !== ' ') return;
            event.preventDefault();
            var sku = row.getAttribute('data-stock-sku') || '';
            if (!sku) return;
            var url = config.stockCardUrl + '?sku=' + encodeURIComponent(sku);
            // Mở TAB MỚI trong POS (giữ nguyên tab "Sổ kho theo mặt hàng" để quay lại).
            // openTab dedup theo URL nên mỗi mã 1 tab; click lại cùng mã thì nhảy về tab cũ.
            try {
                if (window.parent && window.parent !== window && typeof window.parent.tgsPosOpenPageModal === 'function') {
                    window.parent.tgsPosOpenPageModal('Thẻ kho chi tiết', url);
                    return;
                }
            } catch (e) { /* khác origin/không phải shell -> rơi xuống mở tab trình duyệt */ }
            window.open(url, '_blank');
        };
        body.addEventListener('click', openStockCard);
        body.addEventListener('keydown', openStockCard);
    }
    if (config.orderDetails) {
        /*
         * Cả hai nút hoàn ("Hoàn hàng (không đổi trả)" và "Hoàn hàng kết hợp
         * đổi trả") đều HIỆN & hoạt động ở màn báo cáo này, giống hệt màn Đơn
         * hàng. Markup dùng chung không còn `hidden` cho nút "không đổi trả";
         * trạng thái bật/tắt do updateOrderActions() lo (luật hạn hoàn CHUNG
         * qua TGSReturnModal). Khối bên dưới tự unhide nút offset + nối sự kiện.
         */

        [body, returnBody].filter(Boolean).forEach(function (reportBody) {
            reportBody.addEventListener('click', function (event) {
                var row = event.target.closest('tr[data-order-id]');
                if (!row || !reportBody.contains(row)) return;
                openOrderDetail(Number(row.getAttribute('data-order-id') || 0));
            });
            reportBody.addEventListener('keydown', function (event) {
                if (event.key !== 'Enter' && event.key !== ' ') return;
                var row = event.target.closest('tr[data-order-id]');
                if (!row || !reportBody.contains(row)) return;
                event.preventDefault();
                openOrderDetail(Number(row.getAttribute('data-order-id') || 0));
            });
        });
        document.querySelectorAll('[data-order-detail-close]').forEach(function (button) {
            button.addEventListener('click', closeOrderDetail);
        });
        if (detailDualContent) {
            detailDualContent.querySelectorAll('[data-order-pane-toggle]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var name = button.getAttribute('data-order-pane-toggle');
                    var pane = detailDualContent.querySelector('.order-detail-' + name + '-pane');
                    if (!pane) return;
                    setOrderPaneCollapsed(name, !pane.classList.contains('is-collapsed'));
                });
            });
        }
        document.getElementById('reprint-btn').addEventListener('click', reprintOrder);
        var paymentsButton = document.getElementById('detail-payments-btn');
        if (paymentsButton) {
            // Dùng modal chung ở partial pos-payment-history-modal.php
            paymentsButton.addEventListener('click', function () {
                if (typeof window.tgsOpenPaymentHistory !== 'function' || !currentOrderDetail) return;
                window.tgsOpenPaymentHistory(Number(currentOrderDetail.id || 0));
            });
        }
        document.getElementById('detail-note-btn').addEventListener('click', openOrderNote);
        // "Hoàn hàng (không đổi trả)" — hiện & hoạt động ở màn này, xem chú thích trên.
        document.getElementById('detail-return-btn').addEventListener('click', function () {
            openReturnFromDetail();
        });

        /*
         * "Hoàn hàng kết hợp đổi trả" hiện & hoạt động ở màn báo cáo này,
         * giống hệt màn Đơn hàng. Trước đây nút này chỉ hiện khi trang mở
         * TRONG khung POS (window.parent !== window); trang Báo cáo bán
         * hàng / Tổng hợp bán hàng luôn được mở qua khung đó (xem openModal()
         * ở pos-layout-tailwind.php), nên hiện thẳng, không cần dò lại điều
         * kiện này nữa — dò sai một trang là bill nào cũng thiếu mất nút hoàn.
         */
        var offsetButton = document.getElementById('detail-offset-return-btn');
        if (offsetButton) {
            offsetButton.hidden = false;
            offsetButton.addEventListener('click', openOffsetReturnFromDetail);
        }
        document.getElementById('report-order-note-save').addEventListener('click', saveOrderNote);
        document.querySelectorAll('[data-order-note-close]').forEach(function (button) {
            button.addEventListener('click', closeOrderNote);
        });

        /*
         * Modal hoàn tự lo phím Esc và nút đóng của nó (pos-return-modal.js).
         * Trang này chỉ còn xử lý hai modal của riêng mình.
         */
        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape') return;
            if (noteModal && !noteModal.classList.contains('hidden')) closeOrderNote();
            else if (detailModal && !detailModal.classList.contains('hidden')) closeOrderDetail();
        });
    }
    load();
}());
