/**
 * GẮN NHÃN CHO TỪNG Ô BẢNG Ở CÁC TRANG CON — để bảng thành thẻ trên điện thoại.
 * =============================================================================
 *
 * Phần BÀY đã có sẵn ở assets/css/pos-mobile-subpage.css: dưới 700px, bảng nào
 * mang class `.pos-mobile-cards` thì mỗi dòng thành một thẻ, mỗi ô thành một
 * hàng "NHÃN — giá trị". Nhãn lấy từ thuộc tính `data-col` trên `<td>`.
 *
 * Nhưng `data-col` phải do JS của TỪNG TRANG tự gắn, nên tới giờ chỉ đúng một
 * trang (Tổng quan) dùng được. Các trang còn lại — Đơn hàng, Kiểm tra gửi thuế,
 * Sổ kho, Sổ CSKH, Báo cáo — vẫn là bảng mười mấy cột bóp vào màn 390px: nhìn
 * thấy đúng vài chữ đầu, thông tin cần thì nằm khuất bên phải.
 *
 * File này gắn `data-col` TỰ ĐỘNG, lấy nhãn từ chính hàng tiêu đề của bảng. Một
 * file cho mọi trang, và trang mới thêm sau cũng tự có — thay vì đi sửa JS của
 * từng trang rồi trang nào quên thì trang đó hỏng.
 *
 * ── BẬT CHO BẢNG NÀO: PHẢI KHAI, KHÔNG BẬT ĐẠI TRÀ ────────────────────────
 *
 *     <table data-mobile-cards="on">          — bảng dựng tay
 *     'mobile_cards' => true                  — bảng qua tgs_pos_render_filter_table_card()
 *
 * Bản đầu của file này bật cho MỌI bảng, và hỏng hai chỗ ngay:
 *
 *   • Bảng chi tiết bill trong hộp xem lại đơn — nó là tờ hoá đơn, phải giữ
 *     dạng bảng mới ra hình. Đổi thành thẻ thì mỗi chữ cái rơi xuống một dòng.
 *   • Bảng Kiểm tra gửi thuế — cột Thao tác của nó `position: sticky; right: 0`
 *     và cả bảng khai `width: 1374px` bằng bộ chọn có ID. Bỏ dạng bảng đi thì
 *     ô sticky đè lên các hàng khác, còn bề rộng thì CSS chung không đè nổi.
 *
 * Bài học: mỗi bảng có cấu trúc riêng, cái nào bày thành thẻ được thì người
 * viết trang đó phải nói ra. Cơ chế ở đây chỉ lo phần gắn nhãn.
 *
 * @package tgs_pos
 */

(function () {
    "use strict";

    /** Cùng ngưỡng với @media trong pos-mobile-subpage.css. Đổi thì đổi cả hai. */
    var MAX_WIDTH = 700;

    /**
     * Lấy nhãn từng cột từ hàng tiêu đề.
     *
     * Bảng ở đây thường có HAI hàng trong <thead>: một hàng chữ và một hàng ô
     * lọc. Phải lấy đúng hàng chữ — vớ phải hàng lọc thì mọi ô đều mang nhãn
     * rỗng, và công gắn nhãn thành công cốc.
     *
     * Trả về mảng theo CHỈ SỐ CỘT THẬT, đã nhân ra theo colspan, để ô thứ n của
     * <tbody> khớp đúng nhãn thứ n.
     */
    function readColumnLabels(table) {
        var head = table.tHead;
        if (!head) return [];

        var headerRow = null;
        for (var r = 0; r < head.rows.length; r++) {
            var row = head.rows[r];
            var hasText = false;
            for (var c = 0; c < row.cells.length; c++) {
                var cell = row.cells[c];
                // Ô chứa input/select là ô LỌC, không phải nhãn cột
                if (cell.querySelector("input, select, textarea")) continue;
                if (cell.textContent.replace(/\s+/g, " ").trim() !== "") {
                    hasText = true;
                    break;
                }
            }
            if (hasText) {
                headerRow = row;
                break;
            }
        }
        if (!headerRow) return [];

        var labels = [];
        for (var i = 0; i < headerRow.cells.length; i++) {
            var th = headerRow.cells[i];
            var span = Math.max(1, th.colSpan || 1);
            var text = th.textContent.replace(/\s+/g, " ").trim();
            for (var s = 0; s < span; s++) labels.push(text);
        }
        return labels;
    }

    /** Gắn data-col cho mọi ô trong một nhóm hàng (<tbody> hoặc <tfoot>). */
    function labelSection(section, labels) {
        if (!section) return;

        for (var r = 0; r < section.rows.length; r++) {
            var row = section.rows[r];
            var col = 0;

            for (var c = 0; c < row.cells.length; c++) {
                var cell = row.cells[c];
                var span = Math.max(1, cell.colSpan || 1);

                /*
                 * Ô gộp nhiều cột là tiêu đề nhóm hoặc dòng "chưa có dữ liệu" —
                 * CSS đã cho nó trải hết bề ngang và bỏ nhãn. Gắn nhãn vào là
                 * in ra một chữ chẳng liên quan.
                 *
                 * Ô nào trang tự khai data-col rồi thì giữ nguyên: trang đó có
                 * lý do riêng, và nhãn tự đặt bao giờ cũng sát nghĩa hơn.
                 */
                if (span === 1 && !cell.hasAttribute("data-col")) {
                    var label = labels[col] || "";
                    if (label !== "") cell.setAttribute("data-col", label);
                }

                col += span;
            }
        }
    }

    /** Bảng này có được khai là bày thành thẻ không. */
    function isOptedIn(table) {
        return (
            table.getAttribute("data-mobile-cards") === "on" ||
            table.classList.contains("pos-mobile-cards")
        );
    }

    function applyTo(table) {
        if (!table || !isOptedIn(table)) return;

        var labels = readColumnLabels(table);
        if (!labels.length) return;

        table.classList.add("pos-mobile-cards");

        /*
         * Khung bọc cần class riêng để gỡ ô cuộn cao cố định mà pos-smart-grid
         * đặt vào. Bọc có thể lồng vài lớp nên đi ngược lên tìm, nhưng chỉ vài
         * bậc — đi xa quá thì gắn nhầm vào cả thân trang.
         */
        var wrap = table.parentElement;
        for (var up = 0; up < 3 && wrap; up++) {
            if (wrap.classList.contains("pos-smart-grid-wrap") ||
                wrap.classList.contains("overflow-x-auto")) {
                break;
            }
            wrap = wrap.parentElement;
        }
        if (wrap && wrap !== document.body) wrap.classList.add("pos-mobile-cards-wrap");

        for (var b = 0; b < table.tBodies.length; b++) {
            labelSection(table.tBodies[b], labels);
        }
        labelSection(table.tFoot, labels);
    }

    /* ══════════════════════════════════════════════════════════════════════
       Ô TÌM NHANH
       ══════════════════════════════════════════════════════════════════════ */

    /**
     * Bày thành thẻ thì hàng lọc theo cột bị giấu đi (bảy ô lọc nhét vừa 390px
     * thì mỗi ô rộng chừng 40px, gõ không nổi). Nhưng mấy trang này chính là
     * chỗ đi TRA CỨU — mở ra để tìm một đơn, một mã hàng — nên bỏ hẳn đường
     * tìm là bỏ mất việc chính.
     *
     * Thay bằng MỘT ô tìm chung, lọc theo toàn bộ chữ của dòng. Không cần biết
     * cột nào: gõ mã đơn, tên khách hay số tiền đều ra.
     */
    function attachSearch(table) {
        if (table.__posMobileSearch) return;
        table.__posMobileSearch = true;

        var box = document.createElement("div");
        box.className = "pos-mobile-search";

        var input = document.createElement("input");
        input.type = "search";
        input.className = "pos-mobile-search__input";
        input.placeholder = "Tìm trong danh sách…";
        input.setAttribute("aria-label", "Tìm trong danh sách");

        var note = document.createElement("span");
        note.className = "pos-mobile-search__note";

        box.appendChild(input);
        box.appendChild(note);

        var wrap = table.closest(".pos-mobile-cards-wrap") || table.parentElement;
        if (!wrap || !wrap.parentElement) return;
        wrap.parentElement.insertBefore(box, wrap);

        var filter = function () {
            var q = input.value.replace(/\s+/g, " ").trim().toLowerCase();
            var shown = 0;
            var total = 0;

            for (var b = 0; b < table.tBodies.length; b++) {
                var rows = table.tBodies[b].rows;
                for (var r = 0; r < rows.length; r++) {
                    var row = rows[r];
                    /*
                     * Hàng tiêu đề nhóm (ô gộp cột) luôn hiện: giấu nó đi thì
                     * mấy dòng còn lại mất mất tên nhóm của chúng.
                     */
                    if (row.cells.length === 1 && (row.cells[0].colSpan || 1) > 1) continue;

                    total += 1;
                    var hit = q === "" ||
                        row.textContent.replace(/\s+/g, " ").toLowerCase().indexOf(q) !== -1;
                    row.style.display = hit ? "" : "none";
                    if (hit) shown += 1;
                }
            }

            note.textContent = q === "" ? "" : shown + "/" + total + " dòng";
        };

        input.addEventListener("input", filter);
        table.__posMobileFilter = filter;
    }

    function applyAll() {
        var tables = document.querySelectorAll("table");
        for (var i = 0; i < tables.length; i++) {
            var table = tables[i];
            if (!isOptedIn(table)) continue;
            applyTo(table);
            attachSearch(table);
            /*
             * Bảng vừa dựng lại thì dòng mới chưa qua bộ lọc — lọc lại theo từ
             * khoá đang gõ, nếu không thì lọc xong bấm sang trang là hiện đủ.
             */
            if (table.__posMobileFilter) table.__posMobileFilter();
        }
    }

    /**
     * Bảng ở đây dựng lại bằng JS mỗi lần lọc / đổi trang / tải lại dữ liệu, và
     * ô mới sinh ra thì chưa có nhãn. Theo dõi thay đổi rồi gắn lại.
     *
     * Gom về một lần mỗi khung hình: một lần dựng bảng có thể bắn hàng trăm
     * thay đổi, chạy theo từng cái là treo máy.
     */
    function watch() {
        if (!window.MutationObserver) return;

        var queued = false;
        var observer = new MutationObserver(function () {
            if (queued) return;
            queued = true;
            window.requestAnimationFrame(function () {
                queued = false;
                applyAll();
            });
        });

        observer.observe(document.body, { childList: true, subtree: true });
    }

    function start() {
        /*
         * Chỉ chạy trên khổ hẹp. Máy bàn không tốn gì, và cũng không có nguy cơ
         * một thuộc tính lạ làm rối bảng đang chạy tốt.
         *
         * KHÔNG theo dõi việc kéo giãn cửa sổ: các trang này mở trong iframe ở
         * điện thoại, khổ màn không đổi giữa chừng. Đổi thì tải lại là xong.
         */
        if (window.innerWidth > MAX_WIDTH) return;

        applyAll();
        watch();
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", start);
    } else {
        start();
    }
})();
