<?php

/**
 * KHUNG CSS CHUNG CỦA CÁC GIAO DIỆN THEO DỊP (Văn hoá Việt Nam, Noel, Tết Âm lịch).
 *
 * [2026-12-02 Võ Hoàng] (đóng góp) Ba giao diện dịp lễ cùng một công thức — chỉ khác BẢNG MÀU và HOẠ TIẾT — nên viết
 * công thức một lần ở đây, mỗi tệp theme-*.php chỉ khai màu + hoạ tiết rồi gọi hàm này. Sửa cách tô (độ trong của
 * panel, chỗ nào giữ nguyên màu gốc…) là sửa MỘT nơi.
 *
 * Công thức giống các giao diện đang có (Quốc Khánh, Trung Thu):
 *   1. MỌI selector nằm dưới class của giao diện — tắt giao diện là sạch.
 *   2. Chỉ đổi NỀN, MÀU, VIỀN — không đụng bố cục, không đụng logic bán.
 *   3. Nền CHÌM: hoạ tiết SVG tự vẽ (assets/images/shop-theme/*.svg, vài KB, không ảnh chụp, không hình có bản
 *      quyền) nằm ở lớp ::before cố định phía sau, độ mờ đã gắn sẵn trong tệp SVG. Panel phủ trắng ~0.8; bảng hàng
 *      để trong (lộ hoạ tiết khi trống) nhưng TỪNG DÒNG có hàng thì nền sáng đục — số tiền, mã hàng luôn đọc rõ.
 *   4. Chữ trắng chỉ đặt trên màu chủ đạo đủ đậm (độ tương phản ≥ 4.5:1 với chữ thường). Khối TỔNG THANH TOÁN pha
 *      các sắc KỀ NHAU trên vòng màu (bài học Trung Thu: pha hai màu đối nhau thì đoạn giữa xám đục, đúng chỗ số tiền).
 *   5. Nút "Xóa giỏ" giữ trung tính; nút "Xác nhận đổi trả" giữ màu cam gốc (cố ý khác nút Thanh toán).
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

if (!function_exists('tgs_pos_render_dip_le_theme')) {
    /**
     * In <style> của một giao diện dịp lễ.
     *
     * @param string $cls  class khung, vd 'pos-shop-theme--noel'
     * @param array  $c    màu + hoạ tiết:
     *   primary, primary_dark, primary_weak, primary_line — màu chủ đạo (nút, nhóm menu, nhãn)
     *   ink        — màu chữ đậm trên nền nhạt (nhãn ô, tiêu đề cột, hàng tổng)
     *   tab        — màu thẻ hoá đơn đang mở (mặc định = primary)
     *   canvas     — nền dưới cùng (CSS background, thường là gradient nhạt)
     *   decor      — danh sách lớp hoạ tiết: [tệp svg, background-position, background-size, background-repeat]
     *   strip      — hai màu dải cờ chạy ở mép trên
     *   grand      — nền khối TỔNG THANH TOÁN
     *   foot       — nền hàng tổng của bảng hàng
     *   dong       — [2026-12-04 Võ Hoàng] (đóng góp) loại lớp hiệu ứng động 'noel' | 'tet' | 'van-hoa' (hieu-ung-dip-le.php);
     *                bỏ trống = giao diện không có hiệu ứng, không hiện nút bật / tắt
     *   decor_dong — hoạ tiết TĨNH dùng khi đang bật hiệu ứng (bỏ những hình đã chuyển sang lớp động để không vẽ trùng)
     */
    function tgs_pos_render_dip_le_theme($cls, array $c)
    {
        $s = '.' . sanitize_html_class($cls);
        $img = TMDPOS_PLUGIN_URL . 'assets/images/shop-theme/';
        $tab = $c['tab'] ?? $c['primary'];
        $layers = [];
        $pos = [];
        $size = [];
        $rep = [];
        foreach ($c['decor'] as $d) {
            $layers[] = "url('" . esc_url($img . $d[0]) . "')";
            $pos[] = $d[1];
            $size[] = $d[2];
            $rep[] = $d[3] ?? 'no-repeat';
        }
        // [2026-12-04 Võ Hoàng] Hoạ tiết tĩnh khi bật hiệu ứng động (đóng góp)
        $dong = (string) ($c['dong'] ?? '');
        $dongLayers = [];
        $dongPos = [];
        $dongSize = [];
        $dongRep = [];
        foreach ($dong !== '' ? ($c['decor_dong'] ?? []) : [] as $d) {
            $dongLayers[] = "url('" . esc_url($img . $d[0]) . "')";
            $dongPos[] = $d[1];
            $dongSize[] = $d[2];
            $dongRep[] = $d[3] ?? 'no-repeat';
        }
        $e = static function ($v) {
            return esc_html((string) $v);
        };
        ?>
<style>
    <?php echo $s; ?> {
        position: relative;
        isolation: isolate;
        background: transparent;
    }

    /* Nền + hoạ tiết: cố định sau toàn bộ POS, không cuộn theo nội dung (z-index 0, panel nằm trên) */
    <?php echo $s; ?>::before {
        content: '';
        position: fixed;
        inset: 0;
        z-index: 0;
        pointer-events: none;
        background-image: <?php echo implode(', ', $layers); ?>, <?php echo $e($c['canvas']); ?>;
        background-position: <?php echo $e(implode(', ', $pos)); ?>, 0 0;
        background-size: <?php echo $e(implode(', ', $size)); ?>, cover;
        background-repeat: <?php echo $e(implode(', ', $rep)); ?>, no-repeat;
    }

    <?php echo $s; ?> > * {
        position: relative;
        z-index: 1;
    }
<?php if ($dong !== '') : ?>

    /* [2026-12-04 Võ Hoàng] Đang bật hiệu ứng động: lớp nền tĩnh bỏ những hình đã chuyển sang lớp động (đóng góp) */
    <?php echo $s; ?>.has-hieu-ung::before {
        background-image: <?php echo implode(', ', array_merge($dongLayers, [$e($c['canvas'])])); ?>;
        background-position: <?php echo $e(implode(', ', array_merge($dongPos, ['0 0']))); ?>;
        background-size: <?php echo $e(implode(', ', array_merge($dongSize, ['cover']))); ?>;
        background-repeat: <?php echo $e(implode(', ', array_merge($dongRep, ['no-repeat']))); ?>;
    }
<?php endif; ?>

    /* Dải cờ mép trên: hai màu dịp lễ, chạy chậm (tắt khi máy bật giảm hiệu ứng) */
    <?php echo $s; ?>::after {
        content: '';
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        height: 3px;
        z-index: 2;
        pointer-events: none;
        background-image: repeating-linear-gradient(90deg,
                <?php echo $e($c['strip'][0]); ?> 0px, <?php echo $e($c['strip'][0]); ?> 46px,
                <?php echo $e($c['strip'][1]); ?> 46px, <?php echo $e($c['strip'][1]); ?> 78px);
        background-size: 156px 100%;
        animation: tgs-dip-le-dai-co 24s linear infinite;
    }

    @keyframes tgs-dip-le-dai-co {
        to { background-position: 156px 0; }
    }

    /* Panel: phủ trắng đủ để đọc, vẫn lộ chút hoạ tiết ở khe */
    <?php echo $s; ?> .pos-compact-panel {
        background: rgba(255, 255, 255, 0.82);
        border-color: <?php echo $e($c['primary_line']); ?>;
    }

    /* Bảng hàng: panel trong (lộ hoạ tiết khi chưa có hàng), dòng có hàng nền sáng đục */
    <?php echo $s; ?> .pos-compact-panel--table {
        background: rgba(255, 255, 255, 0.5);
    }

    <?php echo $s; ?> .pos-compact-table thead th {
        background: rgba(255, 255, 255, 0.96);
        color: <?php echo $e($c['ink']); ?>;
    }

    <?php echo $s; ?> .pos-compact-table tbody tr td {
        background: rgba(255, 255, 255, 0.92);
    }

    <?php echo $s; ?> .pos-compact-table tbody tr.pos-compact-table__empty-row td,
    <?php echo $s; ?> .pos-compact-table__empty {
        background: transparent;
    }

    <?php echo $s; ?> .pos-compact-table tbody tr:not(.pos-compact-table__empty-row):hover td {
        background: <?php echo $e($c['primary_weak']); ?>;
    }

    <?php echo $s; ?> .pos-compact-table tfoot,
    <?php echo $s; ?> .pos-compact-table tfoot td,
    <?php echo $s; ?> .pos-compact-table--footer td {
        background: <?php echo $e($c['foot']); ?>;
        color: <?php echo $e($c['ink']); ?>;
    }

    /* Thanh menu: chỉ 6 nhóm điều hướng chính mang màu đặc (biến thể --danger / --promoted có bảng màu riêng) */
    <?php echo $s; ?> .pos-compact-menu__group-toggle {
        background: <?php echo $e($c['primary']); ?>;
        border-color: <?php echo $e($c['primary']); ?>;
        color: #FFFFFF;
    }

    <?php echo $s; ?> .pos-compact-menu__group-toggle:hover,
    <?php echo $s; ?> .pos-compact-menu__group.is-open .pos-compact-menu__group-toggle {
        background: <?php echo $e($c['primary_dark']); ?>;
        border-color: <?php echo $e($c['primary_dark']); ?>;
    }

    <?php echo $s; ?> .pos-compact-menu__btn--promoted,
    <?php echo $s; ?> .pos-compact-menu__btn--child {
        background: <?php echo $e($c['primary_weak']); ?>;
        border-color: <?php echo $e($c['primary_line']); ?>;
        color: <?php echo $e($c['ink']); ?>;
    }

    /* Xóa giỏ (phá hoại): giữ trung tính, chỉ đỏ khi rê chuột */
    <?php echo $s; ?> .pos-compact-menu__btn--danger {
        background: #FFFFFF;
        border-color: #E5E7EB;
        color: #6B7280;
    }

    <?php echo $s; ?> .pos-compact-menu__btn--danger:hover {
        background: #FEF2F2;
        border-color: #FCA5A5;
        color: #B91C1C;
    }

    <?php echo $s; ?> .pos-compact-account {
        background: rgba(255, 255, 255, 0.94);
        border-color: <?php echo $e($c['primary_line']); ?>;
    }

    <?php echo $s; ?> .pos-compact-account__avatar {
        background: <?php echo $e($c['primary']); ?>;
    }

    /* Nhãn và ô nhập */
    <?php echo $s; ?> .pos-compact-field__label {
        color: <?php echo $e($c['ink']); ?>;
    }

    <?php echo $s; ?> .pos-compact-input:focus,
    <?php echo $s; ?> .pos-compact-textarea:focus,
    <?php echo $s; ?> .pos-compact-searchbox__input:focus {
        border-color: <?php echo $e($c['primary']); ?>;
        box-shadow: 0 0 0 3px <?php echo $e($c['primary_line']); ?>;
    }

    /* Thẻ hoá đơn đang mở */
    <?php echo $s; ?> .pos-compact-tab.is-active {
        background: <?php echo $e($tab); ?>;
        border-color: <?php echo $e($tab); ?>;
        color: #FFFFFF;
    }

    /* Khối tổng tiền — điểm nhìn chính, giữ đậm, chữ trắng */
    <?php echo $s; ?> .pos-compact-summary__total,
    <?php echo $s; ?> .pos-compact-total-box,
    <?php echo $s; ?> .pos-compact-summary__line--grand {
        background: <?php echo $e($c['grand']); ?>;
    }

    <?php echo $s; ?> .pos-compact-submit {
        background: <?php echo $e($c['primary']); ?>;
    }

    <?php echo $s; ?> .pos-compact-submit:hover {
        background: <?php echo $e($c['primary_dark']); ?>;
    }

    <?php echo $s; ?> .pos-compact-customer-action {
        background: <?php echo $e($c['primary_weak']); ?>;
        border-color: <?php echo $e($c['primary_line']); ?>;
        color: <?php echo $e($c['ink']); ?>;
    }

    /* Máy bật giảm hiệu ứng: bỏ dải chạy; màn hẹp: bỏ hoạ tiết (chỉ giữ tông màu) */
    @media (prefers-reduced-motion: reduce) {
        <?php echo $s; ?>::after {
            animation: none;
        }
    }

    @media (max-width: 767px) {
        <?php echo $s; ?>::before {
            background-image: none;
            background: <?php echo $e($c['canvas']); ?>;
        }
    }
</style>
        <?php
        if ($dong !== '') {
            require_once __DIR__ . '/hieu-ung-dip-le.php';
            tgs_pos_render_hieu_ung_dip_le($dong);
        }
    }
}
