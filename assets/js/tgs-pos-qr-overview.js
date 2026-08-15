/**
 * Trang tổng hợp QR toàn hệ thống.
 *
 * Gồm 4 việc: lọc/tìm nhanh trên danh sách đã render sẵn, duyệt từng shop,
 * quét lại bảng tổng hợp theo lô, và xuất Excel có tô màu theo trạng thái
 * (cùng tông với file feedback shop bên tgs_htsoft_reconciliation).
 */
(function ($) {
    'use strict';

    if (typeof tgsPosQrOverview === 'undefined') {
        return;
    }

    // Bảng màu - giữ giống file Excel feedback shop để các sếp nhìn quen mắt
    var C = {
        navy: '1F3864',
        blue: '2E75B6',
        blueLight: 'D9E7F5',
        bluePale: 'F2F7FC',
        green: 'C6EFCE',
        greenText: '006100',
        redFill: 'FFC7CE',
        redText: '9C0006',
        amberFill: 'FFEB9C',
        amberText: '9C6500',
        orangeFill: 'FCE4D6',
        orangeText: 'C2410C',
        grey: '7A7A7A',
        greyFill: 'F7F7F7',
        line: 'B4B4B4',
        white: 'FFFFFF',
        text: '333333'
    };

    function border(color) {
        var c = { style: 'thin', color: { rgb: color || C.line } };
        return { top: c, bottom: c, left: c, right: c };
    }

    /* =====================================================================
     * Lọc + tìm kiếm
     * ===================================================================== */

    var $rows = $('#tgsQroTable tbody tr');
    var currentFilter = 'all';
    var currentSearch = '';

    function applyFilter() {
        var shown = 0;

        $rows.each(function () {
            var $row = $(this);
            var okGroup = currentFilter === 'all' ||
                (' ' + $row.data('groups') + ' ').indexOf(' ' + currentFilter + ' ') !== -1;
            var okSearch = currentSearch === '' ||
                String($row.data('search')).indexOf(currentSearch) !== -1;

            var visible = okGroup && okSearch;
            $row.toggle(visible);

            if (visible) {
                shown++;
            }
        });

        $('#tgsQroCount').text(shown + ' shop');
        $('#tgsQroNoResult').prop('hidden', shown > 0);
    }

    $('.tgs-qro-stat').on('click', function () {
        $('.tgs-qro-stat').removeClass('is-active');
        $(this).addClass('is-active');
        currentFilter = $(this).data('filter');
        applyFilter();
    });

    // Gõ tới đâu lọc tới đó, nhưng đợi người dùng ngừng gõ để 650 dòng không
    // phải tính lại sau từng phím.
    var searchTimer = null;
    $('#tgsQroSearch').on('input', function () {
        var value = $(this).val().toLowerCase();

        clearTimeout(searchTimer);
        searchTimer = setTimeout(function () {
            currentSearch = value;
            applyFilter();
        }, 180);
    });

    /* =====================================================================
     * Xem ảnh QR phóng to
     * ===================================================================== */

    var $lightbox = $('#tgsQroLightbox');

    $('#tgsQroTable').on('click', '.tgs-qro-thumb', function () {
        $('#tgsQroLightboxImg').attr('src', $(this).data('full'));
        $('#tgsQroLightboxCap').text($(this).data('caption'));
        $lightbox.prop('hidden', false);
    });

    function closeLightbox() {
        $lightbox.prop('hidden', true);
        $('#tgsQroLightboxImg').attr('src', '');
    }

    $lightbox.on('click', function (e) {
        // Bấm ra nền hoặc nút X thì đóng, bấm trúng ảnh thì không
        if (e.target === this || $(e.target).hasClass('tgs-qro-lightbox-close')) {
            closeLightbox();
        }
    });

    /* =====================================================================
     * Đọc trọn ghi chú của shop
     *
     * Cột ghi chú chỉ hiện được 2 dòng, mà đây là kênh góp ý duy nhất của shop
     * nên phải mở ra đọc được đầy đủ.
     * ===================================================================== */

    var $noteBox = $('#tgsQroNoteBox');

    $('#tgsQroTable').on('click', '[data-role="shop-note"]', function () {
        // .text() nên nội dung shop gõ vào luôn là chữ, không thành thẻ HTML
        $('#tgsQroNoteText').text($(this).data('note'));
        $('#tgsQroNoteShop').text($(this).data('shop'));
        $noteBox.prop('hidden', false);
    });

    function closeNoteBox() {
        $noteBox.prop('hidden', true);
    }

    $noteBox.on('click', function (e) {
        if (e.target === this || $(e.target).hasClass('tgs-qro-notebox-close')) {
            closeNoteBox();
        }
    });

    $(document).on('keyup', function (e) {
        if (e.key !== 'Escape') {
            return;
        }

        if (!$lightbox.prop('hidden')) {
            closeLightbox();
        }

        if (!$noteBox.prop('hidden')) {
            closeNoteBox();
        }
    });

    /* =====================================================================
     * Sao chép số tài khoản
     * ===================================================================== */

    $('#tgsQroTable').on('click', '.tgs-qro-acc', function () {
        var $el = $(this);
        var text = String($el.data('copy'));

        var done = function () {
            var original = $el.text();
            $el.addClass('is-copied').text('Đã chép!');
            setTimeout(function () {
                $el.removeClass('is-copied').text(original);
            }, 900);
        };

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(done);
            return;
        }

        // Trình duyệt cũ / trang không chạy https thì không có clipboard API
        var $tmp = $('<textarea>').val(text).css({ position: 'fixed', opacity: 0 }).appendTo('body');
        $tmp[0].select();
        try { document.execCommand('copy'); done(); } catch (err) { /* thôi vậy */ }
        $tmp.remove();
    });

    /* =====================================================================
     * Duyệt từng shop
     * ===================================================================== */

    function review($row, status) {
        var blogId = $row.data('blog');
        var note   = $row.find('[data-role="admin-note"]').val() || '';
        var $btns  = $row.find('.col-act .button');

        $btns.prop('disabled', true);

        $.post(tgsPosQrOverview.ajaxUrl, {
            action: 'tgs_pos_qr_review',
            nonce: tgsPosQrOverview.nonce,
            blog_id: blogId,
            status: status,
            admin_note: note
        }).done(function (res) {
            if (!res || !res.success) {
                window.alert((res && res.data && res.data.message) || 'Không lưu được, vui lòng thử lại.');
                return;
            }

            var isApproved = status === 'approved';

            $row.find('[data-role="badge"]')
                .removeClass('is-pending is-approved is-rejected')
                .addClass(isApproved ? 'is-approved' : 'is-rejected')
                .text(isApproved ? 'Đã đồng ý' : 'Yêu cầu gửi lại');

            $row.find('[data-role="reviewed"]').text(res.data.reviewed_by_name || '');

            $row.find('.tgs-qro-approve').toggleClass('is-on', isApproved);
            $row.find('.tgs-qro-reject').toggleClass('is-on', !isApproved);

            /*
             * Cập nhật nhóm lọc để dòng này nhảy đúng thẻ số liệu ngay lập tức.
             * Giữ nguyên các nhóm nói về ẢNH (full / no_qr / no_bill) vì duyệt
             * không làm shop có thêm hay mất đi tấm ảnh nào - chỉ thay nhóm nói
             * về kết quả duyệt.
             */
            var keep = ($row.attr('data-groups') || '').split(' ').filter(function (g) {
                return g === 'full' || g === 'no_qr' || g === 'no_bill' || g === 'missing';
            });

            keep.push(isApproved ? 'approved' : 'rejected');

            $row.attr('data-groups', keep.join(' ')).data('groups', keep.join(' '));

            refreshStats();
        }).fail(function () {
            window.alert('Mất kết nối, vui lòng thử lại.');
        }).always(function () {
            $btns.prop('disabled', false);
        });
    }

    $('#tgsQroTable').on('click', '.tgs-qro-approve, .tgs-qro-reject', function () {
        review($(this).closest('tr'), $(this).data('status'));
    });

    /** Đếm lại các thẻ số liệu sau khi duyệt, khỏi phải tải lại trang */
    function refreshStats() {
        var count = { all: $rows.length, full: 0, no_qr: 0, no_bill: 0, missing: 0, approved: 0, rejected: 0 };

        $rows.each(function () {
            var groups = ' ' + $(this).attr('data-groups') + ' ';

            ['full', 'no_qr', 'no_bill', 'missing', 'approved', 'rejected'].forEach(function (key) {
                if (groups.indexOf(' ' + key + ' ') !== -1) {
                    count[key]++;
                }
            });
        });

        $('.tgs-qro-stat').each(function () {
            var key = $(this).data('filter');
            if (count[key] !== undefined) {
                $(this).find('.tgs-qro-stat-num').text(count[key]);
            }
        });

        applyFilter();
    }

    /* =====================================================================
     * Quét lại toàn hệ thống
     * ===================================================================== */

    $('#tgsQroRescan').on('click', function () {
        var $btn = $(this);

        if (!window.confirm('Đọc lại cấu hình QR đã lưu ở từng website để dựng lại bảng tổng hợp?\n\nViệc này không sửa gì của shop, chỉ đồng bộ lại bảng này.')) {
            return;
        }

        $btn.prop('disabled', true);
        $('#tgsQroRescanBar').prop('hidden', false);

        var total = parseInt(tgsPosQrOverview.totalSites, 10) || 0;
        var found = 0;

        // Quét theo lô: 650 site trong 1 request là chắc chắn hết giờ chờ,
        // nên gọi nối tiếp cho tới khi máy chủ báo done.
        function step(offset) {
            $.post(tgsPosQrOverview.ajaxUrl, {
                action: 'tgs_pos_qr_rescan',
                nonce: tgsPosQrOverview.nonce,
                offset: offset
            }).done(function (res) {
                if (!res || !res.success) {
                    $('#tgsQroRescanText').text('Quét lỗi: ' + ((res && res.data && res.data.message) || 'không rõ nguyên nhân'));
                    $btn.prop('disabled', false);
                    return;
                }

                found += res.data.found;

                var percent = total > 0 ? Math.min(100, Math.round(res.data.scanned / total * 100)) : 100;
                $('#tgsQroRescanFill').css('width', percent + '%');
                $('#tgsQroRescanText').text('Đã quét ' + res.data.scanned + ' website, tìm thấy ' + found + ' shop có QR...');

                if (res.data.done) {
                    $('#tgsQroRescanFill').css('width', '100%');
                    $('#tgsQroRescanText').text('Xong! ' + found + ' shop có dữ liệu QR. Đang tải lại trang...');
                    setTimeout(function () { window.location.reload(); }, 900);
                    return;
                }

                step(res.data.offset);
            }).fail(function () {
                $('#tgsQroRescanText').text('Mất kết nối khi đang quét. Bấm lại để quét tiếp.');
                $btn.prop('disabled', false);
            });
        }

        step(0);
    });

    /* =====================================================================
     * Xuất Excel
     * ===================================================================== */

    /** Dữ liệu gốc do PHP nhúng sẵn, gộp thêm ghi chú quản trị đang gõ dở */
    function collectData() {
        var raw = $('#tgsQroData').text();
        var shops;

        try {
            shops = JSON.parse(raw);
        } catch (e) {
            return [];
        }

        // Ghi chú quản trị có thể vừa gõ mà chưa bấm duyệt - lấy bản trên màn
        // hình để file xuất ra khớp với cái người dùng đang nhìn.
        var notes = {};
        $rows.each(function () {
            notes[$(this).data('blog')] = $(this).find('[data-role="admin-note"]').val() || '';
        });

        shops.forEach(function (shop) {
            if (notes[shop.blog_id] !== undefined) {
                shop.admin_note = notes[shop.blog_id];
            }
        });

        return shops;
    }

    function statusLabel(shop) {
        if (!shop.has_data) { return 'CHƯA GỬI'; }
        if (!shop.has_qr)   { return 'THIẾU ẢNH QR'; }
        if (!shop.has_bill) { return 'THIẾU ẢNH PHIẾU'; }
        if (shop.admin_status === 'approved') { return 'ĐÃ ĐỒNG Ý'; }
        if (shop.admin_status === 'rejected') { return 'YÊU CẦU GỬI LẠI'; }
        return 'CHỜ DUYỆT';
    }

    /** Màu nền của cả dòng theo trạng thái - nhìn phát ra ngay nhóm cần xử lý */
    function statusStyle(shop) {
        if (!shop.has_data) { return { fill: C.redFill, color: C.redText }; }
        // Nộp được một nửa: chưa đủ để duyệt nhưng cũng không phải chưa gửi gì
        if (!shop.has_qr || !shop.has_bill) { return { fill: C.orangeFill, color: C.orangeText }; }
        if (shop.admin_status === 'approved') { return { fill: C.green, color: C.greenText }; }
        if (shop.admin_status === 'rejected') { return { fill: C.orangeFill, color: C.orangeText }; }
        return { fill: C.amberFill, color: C.amberText };
    }

    /** "2026-08-15 14:22:01" -> "15/08/2026 14:22"; chuỗi lạ thì trả nguyên si */
    function formatStamp(value) {
        if (!value) {
            return '';
        }

        var m = String(value).match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);

        return m ? (m[3] + '/' + m[2] + '/' + m[1] + ' ' + m[4] + ':' + m[5]) : String(value);
    }

    var COLUMNS = [
        { key: 'stt',        label: 'STT',              width: 6 },
        { key: 'site_code',  label: 'Mã shop',          width: 11 },
        { key: 'site_name',  label: 'Tên shop',         width: 28 },
        { key: 'status',     label: 'Trạng thái',       width: 18 },
        { key: 'bill_shop_name', label: 'Tên shop trên phiếu', width: 30 },
        { key: 'bill_address',   label: 'Địa chỉ trên phiếu',  width: 38 },
        { key: 'bill_phone',     label: 'SĐT trên phiếu',      width: 15 },
        { key: 'bank_name',  label: 'Ngân hàng',        width: 20 },
        { key: 'bank_bin',   label: 'BIN',              width: 9 },
        { key: 'account_number', label: 'Số tài khoản', width: 20 },
        { key: 'account_holder', label: 'Chủ tài khoản', width: 24 },
        { key: 'submitter_name', label: 'Người gửi',    width: 20 },
        { key: 'submitter_role', label: 'Chức vụ',      width: 18 },
        { key: 'contact_phone',  label: 'SĐT người gửi', width: 15 },
        { key: 'submitted_at',   label: 'Thời gian gửi', width: 17 },
        { key: 'confirmed',      label: 'Đã cam kết',    width: 12 },
        { key: 'submit_count',   label: 'Số lần sửa',    width: 10 },
        { key: 'shop_note',      label: 'Ghi chú / mong muốn của shop', width: 32 },
        { key: 'admin_note',     label: 'Ghi chú quản trị',   width: 30 },
        { key: 'reviewed_by_name', label: 'Người duyệt',      width: 18 },
        { key: 'qr_image_url',   label: 'Link ảnh QR',       width: 38 },
        { key: 'bill_image_url', label: 'Link ảnh phiếu',    width: 38 }
    ];

    /**
     * Dựng 1 sheet danh sách shop.
     *
     * @param {Array}  shops  Danh sách shop đã lọc
     * @param {String} title  Tiêu đề in ở dòng đầu
     * @param {String} accent Màu nền của khối tiêu đề
     */
    function buildSheet(shops, title, accent) {
        var ws = {};
        var merges = [];
        var lastCol = COLUMNS.length - 1;

        function set(r, c, v, s) {
            var addr = XLSX.utils.encode_cell({ r: r, c: c });
            var cell = (typeof v === 'number')
                ? { t: 'n', v: v }
                : { t: 's', v: (v === undefined || v === null) ? '' : String(v) };
            if (s) { cell.s = s; }
            ws[addr] = cell;
        }

        // ---- Khối tiêu đề ----
        set(0, 0, title, {
            font: { bold: true, sz: 16, color: { rgb: C.white } },
            fill: { fgColor: { rgb: accent } },
            alignment: { horizontal: 'center', vertical: 'center' }
        });
        merges.push({ s: { r: 0, c: 0 }, e: { r: 0, c: lastCol } });

        // Tô nốt phần merge để dải màu không bị hụt nửa chừng
        for (var c = 1; c <= lastCol; c++) {
            set(0, c, '', { fill: { fgColor: { rgb: accent } } });
        }

        var now = new Date();
        var stamp = 'Kết xuất lúc ' + now.toLocaleString('vi-VN') +
                    '  |  Tổng: ' + shops.length + ' shop' +
                    '  |  Dùng để nhập vào phần mềm kết nối VietQR';

        set(1, 0, stamp, {
            font: { italic: true, sz: 10, color: { rgb: C.grey } },
            fill: { fgColor: { rgb: C.bluePale } },
            alignment: { horizontal: 'center' }
        });
        merges.push({ s: { r: 1, c: 0 }, e: { r: 1, c: lastCol } });
        for (var c2 = 1; c2 <= lastCol; c2++) {
            set(1, c2, '', { fill: { fgColor: { rgb: C.bluePale } } });
        }

        // ---- Hàng tiêu đề cột ----
        var headRow = 3;
        COLUMNS.forEach(function (col, idx) {
            set(headRow, idx, col.label, {
                font: { bold: true, sz: 11, color: { rgb: C.white } },
                fill: { fgColor: { rgb: C.navy } },
                alignment: { horizontal: 'center', vertical: 'center', wrapText: true },
                border: border(C.navy)
            });
        });

        // ---- Dữ liệu ----
        shops.forEach(function (shop, i) {
            var r = headRow + 1 + i;
            var tone = statusStyle(shop);

            var base = {
                font: { sz: 10, color: { rgb: C.text } },
                fill: { fgColor: { rgb: i % 2 === 0 ? C.white : C.greyFill } },
                alignment: { vertical: 'top', wrapText: true },
                border: border()
            };

            COLUMNS.forEach(function (col, idx) {
                var value;
                var style = JSON.parse(JSON.stringify(base));

                switch (col.key) {
                    case 'stt':
                        value = i + 1;
                        style.alignment.horizontal = 'center';
                        break;

                    case 'status':
                        value = statusLabel(shop);
                        style.fill = { fgColor: { rgb: tone.fill } };
                        style.font = { bold: true, sz: 10, color: { rgb: tone.color } };
                        style.alignment.horizontal = 'center';
                        break;

                    case 'site_code':
                        value = shop.site_code;
                        style.font = { bold: true, sz: 11, color: { rgb: C.navy } };
                        style.alignment.horizontal = 'center';
                        break;

                    case 'account_number':
                        // Để dạng chuỗi: số TK dài bị Excel bẻ sang 1.23457E+12
                        value = shop.account_number;
                        style.font = { bold: true, sz: 11, color: { rgb: C.navy } };
                        break;

                    case 'submit_count':
                        value = shop.submit_count || 0;
                        style.alignment.horizontal = 'center';
                        break;

                    case 'submitted_at':
                        // Đổi "2026-08-15 14:22:01" sang "15/08/2026 14:22" cho
                        // khớp cách đọc ngày tháng trên bảng
                        value = formatStamp(shop.submitted_at);
                        style.alignment.horizontal = 'center';
                        break;

                    case 'confirmed':
                        value = shop.confirmed_at ? 'Có' : '';
                        style.alignment.horizontal = 'center';
                        if (shop.confirmed_at) {
                            style.font = { bold: true, sz: 10, color: { rgb: C.greenText } };
                        }
                        break;

                    default:
                        value = shop[col.key] || '';
                }

                set(r, idx, value, style);
            });

            // Hai cột link ảnh - bấm mở được thẳng từ Excel
            COLUMNS.forEach(function (col, idx) {
                if (col.key !== 'qr_image_url' && col.key !== 'bill_image_url') {
                    return;
                }

                var url = shop[col.key];
                if (!url) {
                    return;
                }

                var addr = XLSX.utils.encode_cell({ r: r, c: idx });
                if (!ws[addr]) {
                    return;
                }

                ws[addr].l = { Target: url, Tooltip: col.label + ' - shop ' + shop.site_code };
                ws[addr].s = $.extend(true, {}, ws[addr].s, {
                    font: { sz: 9, color: { rgb: C.blue }, underline: true }
                });
            });
        });

        var lastRow = headRow + shops.length;

        ws['!ref']   = XLSX.utils.encode_range({ s: { r: 0, c: 0 }, e: { r: Math.max(lastRow, headRow), c: lastCol } });
        ws['!merges'] = merges;
        ws['!cols']  = COLUMNS.map(function (col) { return { wch: col.width }; });
        ws['!rows']  = [{ hpt: 26 }, { hpt: 18 }, { hpt: 6 }, { hpt: 30 }];

        // Lọc ngay trên Excel: các sếp hay lọc cột Trạng thái để xem nhóm còn thiếu
        ws['!autofilter'] = {
            ref: XLSX.utils.encode_range({ s: { r: headRow, c: 0 }, e: { r: Math.max(lastRow, headRow), c: lastCol } })
        };

        return ws;
    }

    $('#tgsQroExport').on('click', function () {
        var shops = collectData();

        if (!shops.length) {
            window.alert('Chưa có dữ liệu để xuất.');
            return;
        }

        var $btn = $(this);
        $btn.prop('disabled', true);

        try {
            var wb = XLSX.utils.book_new();

            var full    = shops.filter(function (s) { return s.has_qr && s.has_bill; });
            var lacking = shops.filter(function (s) { return !s.has_qr || !s.has_bill; });

            XLSX.utils.book_append_sheet(
                wb,
                buildSheet(shops, 'TỔNG HỢP QR VÀ PHIẾU BÁN HÀNG CỦA CÁC SHOP', C.navy),
                'TỔNG HỢP'
            );

            // Tách riêng 2 tab hay dùng nhất: một tab để nhập liệu VietQR,
            // một tab để đi đòi những shop còn thiếu.
            if (full.length) {
                XLSX.utils.book_append_sheet(
                    wb,
                    buildSheet(full, 'SHOP ĐÃ GỬI ĐỦ - DỮ LIỆU ĐẤU NỐI VIETQR', C.blue),
                    'ĐÃ GỬI ĐỦ'
                );
            }

            if (lacking.length) {
                XLSX.utils.book_append_sheet(
                    wb,
                    buildSheet(lacking, 'SHOP CÒN THIẾU ẢNH - CẦN LIÊN HỆ NHẮC', 'C00000'),
                    'CÒN THIẾU'
                );
            }

            var d = new Date();
            var pad = function (n) { return n < 10 ? '0' + n : String(n); };
            var name = 'QR-shop_' + d.getFullYear() + pad(d.getMonth() + 1) + pad(d.getDate()) +
                       '_' + pad(d.getHours()) + pad(d.getMinutes()) + '.xlsx';

            XLSX.writeFile(wb, name);
        } catch (e) {
            window.alert('Không tạo được file Excel: ' + e.message);
        } finally {
            $btn.prop('disabled', false);
        }
    });

})(jQuery);
