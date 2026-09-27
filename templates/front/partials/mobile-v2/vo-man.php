<?php
/**
 * VỎ MÀN + BỘ ĐIỀU HƯỚNG của luồng màn chạm bản 2.
 *
 * Đây là thứ duy nhất được nạp từ pos-layout-tailwind.php. Nó nằm TRONG cùng
 * một `x-data="initPosApp()"` với màn PC, nên mọi state và mọi hàm của màn PC
 * dùng được thẳng ở đây — không có cầu nối, không có bản sao trạng thái.
 *
 * ── VÌ SAO DÙNG x-if CHỨ KHÔNG x-show ─────────────────────────────────────
 *
 * Màn không mở thì KHÔNG được nằm trong DOM. Hai lý do, cả hai đều đã cắn một
 * lần ở bản cũ:
 *
 *   1. Ô tìm hàng mang id="barcode-search-input". Máy quét bắn ký tự vào ô
 *      ĐANG FOCUS; để hai ô cùng id cùng sống thì quét vào ô đang ẩn, không
 *      thấy gì hiện ra và không có lỗi nào báo.
 *   2. Danh sách kết quả có ảnh sản phẩm. x-show vẫn dựng DOM nên trình duyệt
 *      vẫn tải ảnh — mỗi phím gõ là một loạt request cho hàng đang ẩn.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

/**
 * Bộ icon dùng chung. Vẽ thẳng bằng SVG, không nạp bộ font icon: một luồng bán
 * hàng chạy trên 3G ở quầy không nên chờ thêm một file font 70KB chỉ để có mấy
 * cái mũi tên.
 */
if (!function_exists('tgs_mv2_icon')) {
    function tgs_mv2_icon($name, $class = '')
    {
        $paths = [
            'back'     => '<path d="M19 12H5M12 19l-7-7 7-7"/>',
            'chevron'  => '<path d="M9 18l6-6-6-6"/>',
            'chevdown' => '<path d="M6 9l6 6 6-6"/>',
            'search'   => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>',
            'scan'     => '<path d="M4 7V5a1 1 0 011-1h2m10 0h2a1 1 0 011 1v2m0 10v2a1 1 0 01-1 1h-2M7 20H5a1 1 0 01-1-1v-2M7 12h10M7 16h10"/>',
            'check'    => '<path d="M20 6L9 17l-5-5"/>',
            'plus'     => '<path d="M12 5v14M5 12h14"/>',
            'close'    => '<path d="M18 6L6 18M6 6l12 12"/>',
            'receipt'  => '<path d="M6 3h12a1 1 0 011 1v16l-3-2-3 2-3-2-3 2V4a1 1 0 011-1z"/><path d="M9 8h6M9 12h6"/>',
            'user'     => '<circle cx="12" cy="8" r="4"/><path d="M5 21a7 7 0 0114 0"/>',
            'box'      => '<path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/><path d="M3.3 7L12 12l8.7-5M12 22V12"/>',
            'chart'    => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
            'menu'     => '<path d="M4 6h16M4 12h16M4 18h16"/>',
            'grid'     => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
            'cart'     => '<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.5 12h11L21 7H6"/>',
            'gift'     => '<rect x="3" y="9" width="18" height="12" rx="1.5"/><path d="M3 13h18M12 9v12M12 9S9.5 4 7.5 5.5 9 9 12 9zm0 0s2.5-5 4.5-3.5S15 9 12 9z"/>',
            'cash'     => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>',
            'swap'     => '<path d="M7 4L3 8l4 4M3 8h13M17 20l4-4-4-4M21 16H8"/>',
            'refresh'  => '<path d="M21 12a9 9 0 11-2.6-6.4M21 3v6h-6"/>',
            'note'     => '<path d="M4 20h4L19 9a2.1 2.1 0 00-3-3L5 17v3z"/><path d="M14.5 6.5l3 3"/>',
            'warn'     => '<path d="M12 9v4M12 17h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/>',
        ];

        $d = $paths[$name] ?? $paths['chevron'];

        return '<svg class="' . esc_attr($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor"'
            . ' stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            . $d . '</svg>';
    }
}

/** Đầu màn dùng chung: nút ←, tiêu đề, tối đa một hành động bên phải. */
if (!function_exists('tgs_mv2_head')) {
    function tgs_mv2_head($title, $opts = [])
    {
        $back    = $opts['back']    ?? 'mobileBack()';
        $center  = $opts['center']  ?? true;
        $act     = $opts['act']     ?? '';   // nhãn nút phải
        $act_do  = $opts['act_do']  ?? '';   // biểu thức Alpine
        $act_if  = $opts['act_if']  ?? '';   // điều kiện hiện nút phải
        $act_icon = $opts['act_icon'] ?? '';  // dùng icon thay cho nhãn chữ
        // 'pill' => nút phải có nền xanh nhạt bo tròn, đúng nút "+ Thêm" ở bản vẽ
        $act_style = $opts['act_style'] ?? '';
        $sub     = $opts['sub']     ?? '';   // dòng phụ dưới tiêu đề (x-text)

        // 'wide' => đầu màn trải hết bề ngang, không kẹp vào cột giữa
        $wide = !empty($opts['wide']) ? ' m-head--wide' : '';

        echo '<header class="m-head' . ($center ? ' m-head--center' : '') . $wide . '">';

        if ($back !== '') {
            echo '<button type="button" class="m-head__back" x-on:click="' . esc_attr($back) . '"'
                . ' aria-label="Quay lại">' . tgs_mv2_icon('back') . '</button>';
        } else {
            echo '<span class="m-head__back" aria-hidden="true"></span>';
        }

        echo '<div class="m-head__title">' . esc_html($title);
        if ($sub !== '') {
            echo '<span class="m-head__sub" x-text="' . esc_attr($sub) . '"></span>';
        }
        echo '</div>';

        if ($act !== '' || $act_icon !== '') {
            /*
             * Bản vẽ để icon ở mép phải chứ không để chữ. Chỗ đó rộng đúng một
             * đầu ngón tay; nhét chữ vào là hoặc chữ bé đi, hoặc tiêu đề màn bị
             * đẩy lệch khỏi giữa.
             */
            echo '<button type="button" class="m-head__act'
                . ($act_style !== '' ? ' m-head__act--' . $act_style : '') . '"'
                . ($act_if !== '' ? ' x-show="' . esc_attr($act_if) . '"' : '')
                . ' aria-label="' . esc_attr($act) . '" title="' . esc_attr($act) . '"'
                . ' x-on:click="' . esc_attr($act_do) . '">'
                . ($act_icon !== '' ? tgs_mv2_icon($act_icon) : esc_html($act))
                . '</button>';
        } else {
            echo '<span class="m-head__act" aria-hidden="true"></span>';
        }

        echo '</header>';
    }
}

/*
 * Dải đầu phiếu (số phiếu · ngày · ca · hình thức TT).
 *
 * Dùng ở màn bán hàng và màn chọn hàng — hai chỗ nhân viên cần biết mình đang
 * ghi vào phiếu nào. Dựng thành hàm để hai chỗ không bao giờ hiện khác nhau.
 */
if (!function_exists('tgs_mv2_ticket')) {
    function tgs_mv2_ticket($expandable = true)
    {
        /*
         * Bày theo bản vẽ: một dòng nhãn nhỏ viết hoa, một dòng đậm gộp đủ số
         * phiếu · ngày giờ · người bán.
         *
         * Bản trước có thêm một ô icon xanh và tô số phiếu màu xanh. Nhìn thì
         * bắt mắt, nhưng màu xanh trong luồng này đã có nghĩa riêng — nó là
         * màu của thứ BẤM ĐƯỢC. Tô một dòng chỉ để đọc bằng màu đó là dạy
         * người dùng một luật rồi tự phá nó.
         */
        $tag = $expandable ? 'button' : 'div';
        echo '<' . $tag . ' type="button" class="m-ticket"'
            . ($expandable ? ' x-on:click="mobileTicketOpen = !mobileTicketOpen"' : '') . '>';
        echo '<span class="m-ticket__body">';
        echo '<span class="m-ticket__eyebrow"'
            . ' x-text="\'PHIẾU XUẤT · CA \' + String(getCurrentInvoiceMeta().workShift || \'\').toUpperCase()"></span>';
        echo '<span class="m-ticket__code"'
            . ' x-text="getCurrentInvoiceCodeDisplay() + \' · \' + getCompactInvoiceDateLabel()'
            . ' + (cashierName ? \' · \' + cashierName : \'\')"></span>';
        echo '</span>';
        if ($expandable) {
            echo '<span class="m-ticket__chev" :style="mobileTicketOpen ? \'transform:rotate(180deg)\' : \'\'">'
                . tgs_mv2_icon('chevdown') . '</span>';
        }
        echo '</' . $tag . '>';
    }
}
?>

<?php
/*
 * Gắn thêm class của GIAO DIỆN SHOP (Quốc Khánh, Trung Thu…) lên vỏ.
 *
 * Bản bày cổ điển gắn class này ở khung ngoài của nó; luồng màn chạm là một
 * nhánh khác nên trước giờ không nhận được gì — shop bật giao diện lễ xong mở
 * màn bán hàng mới thì vẫn trắng trơn.
 *
 * Chỉ mượn CLASS để móc CSS. KHÔNG nạp file theme của bản cổ điển vào đây:
 * CSS trong đó nhắm vào .pos-compact-shell, bảng hàng, ô nhập của bản cũ —
 * những thứ không tồn tại ở luồng này. Nạp vào thì phần lớn rơi vào hư không,
 * còn phần trúng thì trúng nhầm chỗ.
 *
 * Gắn khi VÀ CHỈ KHI giao diện đó thật sự có phần trang trí cho luồng này
 * (mv2_tokens() khác rỗng). Trên điện thoại và máy tính bảng thì không có —
 * xem chú thích ở decor_key() — nên vỏ ở hai khổ đó sạch class, không để lại
 * một cái móc rỗng cho CSS sau này vô tình bắt vào.
 */
$tgs_mv2_theme_class = class_exists('TGS_POS_Shop_Theme')
    && TGS_POS_Shop_Theme::mv2_tokens()
    ? trim((string) (TGS_POS_Shop_Theme::active()['shell_class'] ?? ''))
    : '';
?>
<div class="<?php echo esc_attr(trim(TGS_POS_Mobile_V2::shell_class() . ' ' . $tgs_mv2_theme_class)); ?>"
    x-init="mobileFlowInit()">

    <?php
    /*
     * HIỆU ỨNG RIÊNG của giao diện "Mèo Thần Tài" (mưa xu, tia kim, vầng sáng nút
     * Thanh toán). Chỉ nạp khi đang thật sự dùng theme này VÀ có mv2_tokens (tức
     * đang ở khổ máy bàn có trang trí — điện thoại/máy tính bảng không nạp). File
     * tự chứa <style> + lớp trang trí; tắt theme là sạch hoàn toàn.
     */
    if (class_exists('TGS_POS_Shop_Theme')
        && TGS_POS_Shop_Theme::active_key() === 'meo_than_tai'
        && TGS_POS_Shop_Theme::mv2_tokens()) {
        TGS_POS_Mobile_V2::screen('theme-meo-than-tai');
    }
    ?>

    <?php
    /*
     * TỪNG MÀN MỘT.
     *
     * Thứ tự khai không quan trọng (chỉ một nhánh x-if đúng tại một thời điểm),
     * nhưng giữ đúng thứ tự người dùng đi qua để đọc file này là đọc được luồng.
     */
    $tgs_mv2_screens = [
        'tong_quan'     => 'man-tong-quan',
        'menu'          => 'man-menu-tac-vu',
        'ban_hang'      => 'man-ban-hang',
        // Giữ route cũ để state đã lưu không thành màn trắng, nhưng hiển thị
        // thẳng màn bán hàng; màn chọn sản phẩm riêng đã được loại khỏi luồng.
        'chon_san_pham' => 'man-ban-hang',
        'gio_hang'      => 'man-gio-hang',
        'chon_khach'    => 'man-chon-khach',
        'khuyen_mai'    => 'man-khuyen-mai',
        'thanh_toan'    => 'man-thanh-toan',
        // Kiểm hàng: Kiểm đặc biệt / Kiểm tổng cửa hàng (pos-mobile-stock-check.js)
        'kiem_hang'     => 'man-kiem-hang',
        'huong_dan_kiem' => 'man-huong-dan-kiem-hang',
    ];

    /*
     * ─── MÁY BÀN: BA MÀN ĐẦU GỘP THÀNH MỘT MÀN HAI CỘT ────────────────────
     *
     * Bán hàng, chọn hàng và giỏ hàng vốn là ba bước nối nhau — đúng cho màn
     * 390px, nơi mỗi lúc chỉ nhìn được một việc. Máy bàn có cả nghìn pixel nằm
     * không, bắt bấm qua lại giữa ba màn là phí đúng cái lợi thế của khổ rộng.
     *
     * Nên ở khổ máy bàn, cả ba trỏ về CÙNG một màn hai cột: giỏ bên trái, lưới
     * hàng có ảnh bên phải. Điều hướng phía sau không đổi gì — gọi
     * mobileOpenPicker() hay mobileGo('gio_hang') vẫn chạy, chỉ là cả ba dừng
     * ở cùng một chỗ.
     *
     * Nhờ trỏ chung một màn nên vẫn chỉ có MỘT ô mang id="barcode-search-input"
     * trong trang tại một thời điểm.
     *
     * Các màn còn lại (khách, khuyến mãi, thu tiền, tổng quan, menu) giữ
     * nguyên: chúng là một việc trọn vẹn, bày một cột đọc vẫn tốt.
     */
    if (TGS_POS_Mobile_V2::is_pc()) {
        $tgs_mv2_screens['ban_hang']      = 'man-ban-hang-pc';
        $tgs_mv2_screens['chon_san_pham'] = 'man-ban-hang-pc';
        $tgs_mv2_screens['gio_hang']      = 'man-ban-hang-pc';
    }

    /*
     * Gộp theo FILE, không theo khoá màn.
     *
     * Ở khổ máy bàn có ba khoá cùng trỏ một file. Nếu cứ mỗi khoá in một
     * <template> thì markup của màn đó nằm trong trang ba lần — thừa, và ba bản
     * cùng chứa một ô mang id="barcode-search-input".
     *
     * Gộp lại thì mỗi file đúng một <template>, điều kiện là "màn hiện tại nằm
     * trong nhóm khoá này".
     */
    $tgs_mv2_by_file = [];
    foreach ($tgs_mv2_screens as $tgs_mv2_key => $tgs_mv2_file) {
        $tgs_mv2_by_file[$tgs_mv2_file][] = $tgs_mv2_key;
    }

    foreach ($tgs_mv2_by_file as $tgs_mv2_file => $tgs_mv2_keys) :
        $tgs_mv2_cond = count($tgs_mv2_keys) === 1
            ? "mobileScreen === '" . $tgs_mv2_keys[0] . "'"
            : json_encode(array_values($tgs_mv2_keys), JSON_UNESCAPED_UNICODE) . '.indexOf(mobileScreen) !== -1';
        ?>
        <template x-if="<?php echo esc_attr($tgs_mv2_cond); ?>">
            <section class="m-screen"><?php TGS_POS_Mobile_V2::screen($tgs_mv2_file); ?></section>
        </template>
    <?php endforeach; ?>

    <?php
    // Hai modal này có markup riêng cho mobile, nhưng gọi trực tiếp state/hàm dùng chung.
    TGS_POS_Mobile_V2::screen('modal-khach-hang');
    TGS_POS_Mobile_V2::screen('modal-chia-thanh-toan');
    // CSS màn Kiểm hàng + khối Kiểm hàng ở Tổng quan — in một lần, ngoài các x-if
    TGS_POS_Mobile_V2::screen('man-kiem-hang-css');
    // Hộp hỏi "Kiểm lại hàng hôm qua?" — dùng chung cho Tổng quan + màn Kiểm hàng
    TGS_POS_Mobile_V2::screen('hop-hoi-kiem-hom-qua');
    ?>

</div>
