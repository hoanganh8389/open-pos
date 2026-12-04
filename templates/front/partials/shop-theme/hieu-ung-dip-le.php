<?php

/**
 * LỚP HIỆU ỨNG ĐỘNG CỦA CÁC GIAO DIỆN THEO DỊP (Noel, Tết Âm lịch, Ngày Văn hoá Việt Nam).
 *
 * [2026-12-04 Võ Hoàng] (đóng góp) Hoạ tiết tĩnh (dip-le-chung.php) vẫn giữ; lớp này thêm phần CHUYỂN ĐỘNG:
 *   - Noel: tuyết rơi ba lớp (to / vừa / nhỏ, nhanh chậm khác nhau), tuần lộc kéo xe chạy ngang trời theo chu kỳ,
 *     người tuyết vẫy tay + nghiêng đầu, đèn cây thông nhấp nháy.
 *   - Ngày Văn hoá Việt Nam: mặt trống đồng xoay chậm giữa vùng bảng hàng, đàn chim lạc vỗ cánh bay ngang, sen đung đưa.
 *   - Tết: cánh mai / đào rơi, đèn lồng + bao lì xì đung đưa, pháo hoa nhẹ nở rồi tắt.
 *
 * Cách chạy:
 *   1. Máy chủ in một <template id="pos-dip-le-hieu-ung"> chứa phần tử của lớp động + nạp assets/css/dip-le-hieu-ung.css.
 *      <template> không hiện gì, không chạy gì cho tới khi máy bán React chép vào khung.
 *   2. Máy bán React (features/sale/hieuUng.ts) thấy template thì hiện nút "Hiệu ứng" ở thanh tab hoá đơn; đang BẬT thì
 *      chép nội dung vào khung .pos-compact-shell (lớp nền, sau mọi panel, không bấm được) và gắn lớp has-hieu-ung để
 *      lớp nền tĩnh bỏ những hình đã chuyển sang lớp động (không vẽ trùng hai cây thông / hai mặt trống).
 *   3. TẮT: React gỡ hẳn lớp động (không còn animation nào chạy) và bỏ has-hieu-ung → về đúng hoạ tiết tĩnh như trước.
 *
 * Chỉ CSS + SVG tự vẽ; chỉ chạy transform / opacity (máy dùng card đồ hoạ, không vẽ lại cả màn) — máy quầy yếu không giật.
 * Không đụng logic bán, tính tiền, tồn kho.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

if (!function_exists('tgs_pos_hieu_ung_dip_le_html')) {
    /**
     * Phần tử của lớp động theo giao diện. Giao diện không có hiệu ứng → ''.
     *
     * @param string $loai 'noel' | 'tet' | 'van-hoa'
     */
    function tgs_pos_hieu_ung_dip_le_html($loai)
    {
        $img = esc_url(TMDPOS_PLUGIN_URL . 'assets/images/shop-theme/');

        if ($loai === 'noel') {
            // Đèn cây thông: toạ độ theo đúng khung 360 × 260 của noel-thong.svg (cây lớn gốc 90, cây nhỏ gốc 210)
            $den = [
                [70, 95, 1], [105, 80, 2], [60, 135, 3], [115, 130, 1], [55, 155, 2], [135, 165, 3],
                [80, 195, 1], [35, 215, 2], [110, 220, 3], [150, 225, 1],
                [196, 143, 2], [222, 155, 3], [185, 195, 1], [230, 185, 2], [210, 215, 3], [180, 225, 1], [245, 230, 2],
            ];
            $mau = [1 => '#FFE082', 2 => '#FF8A80', 3 => '#80D8FF'];
            $chamDen = '';
            foreach ($den as $d) {
                $chamDen .= '<circle class="tgs-dl-den tgs-dl-den--' . $d[2] . '" cx="' . $d[0] . '" cy="' . $d[1] . '" r="3.4" fill="' . $mau[$d[2]] . '"/>';
            }
            $tuanLoc = static function ($x) {
                return '<g transform="translate(' . $x . ',0)"><g class="tgs-dl-tuan-loc">'
                    . '<g class="tgs-dl-chan tgs-dl-chan--a" stroke="#6D4C41" stroke-width="3" stroke-linecap="round"><line x1="12" y1="62" x2="7" y2="82"/><line x1="40" y1="62" x2="47" y2="82"/></g>'
                    . '<g class="tgs-dl-chan tgs-dl-chan--b" stroke="#5D4037" stroke-width="3" stroke-linecap="round"><line x1="18" y1="62" x2="23" y2="82"/><line x1="34" y1="62" x2="29" y2="82"/></g>'
                    . '<circle cx="4" cy="52" r="3.5" fill="#EFEBE9"/>'
                    . '<ellipse cx="26" cy="56" rx="22" ry="10" fill="#8D6E63"/>'
                    . '<path d="M40 52 L51 36 L60 38 L50 56 Z" fill="#8D6E63"/>'
                    . '<ellipse cx="59" cy="36" rx="9" ry="5.5" fill="#8D6E63"/>'
                    . '<circle cx="62" cy="34.5" r="1.2" fill="#3E2723"/>'
                    . '<path d="M54 32 L50 20 L46 15 M50 20 L54 13 M58 31 L60 19 L57 12 M60 19 L66 14" stroke="#5D4037" stroke-width="2" fill="none" stroke-linecap="round"/>'
                    . '</g></g>';
            };

            return
                // Tuyết rơi: ba lớp nối tiếp liền mạch (dịch đúng một ô hoạ tiết rồi lặp)
                '<div class="tgs-dl-tuyet tgs-dl-tuyet--to"></div><div class="tgs-dl-tuyet tgs-dl-tuyet--vua"></div><div class="tgs-dl-tuyet tgs-dl-tuyet--nho"></div>'
                // Cây thông lớn góc dưới trái + đèn nhấp nháy (cây này bỏ khỏi lớp nền tĩnh khi bật hiệu ứng)
                . '<div class="tgs-dl-cay-thong"><img src="' . $img . 'noel-thong.svg" alt=""><svg viewBox="0 0 360 260">' . $chamDen . '</svg></div>'
                // Tuần lộc kéo xe quà chạy ngang trời
                . '<div class="tgs-dl-xe"><svg viewBox="0 0 320 100" width="320" height="100">'
                . '<g class="tgs-dl-xe__than">'
                . '<path d="M8 84 H100 Q112 84 113 72" stroke="#7A4E2D" stroke-width="3" fill="none" stroke-linecap="round"/>'
                . '<line x1="28" y1="74" x2="28" y2="84" stroke="#7A4E2D" stroke-width="2"/><line x1="80" y1="74" x2="80" y2="84" stroke="#7A4E2D" stroke-width="2"/>'
                . '<ellipse cx="42" cy="36" rx="17" ry="13" fill="#A1887F"/>'
                . '<rect x="58" y="27" width="15" height="15" rx="2" fill="#F2C230"/><rect x="64" y="27" width="3" height="15" fill="#B71C1C"/>'
                . '<path d="M14 74 L18 46 Q20 40 28 40 L72 40 Q80 40 82 48 L98 74 Z" fill="#B71C1C"/>'
                . '<path d="M20 48 H78" stroke="#F2C230" stroke-width="2"/>'
                . '<path d="M96 60 L162 54 M96 62 L237 54" stroke="#7A4E2D" stroke-width="1.4" fill="none"/>'
                . '</g>'
                . $tuanLoc(150) . $tuanLoc(225)
                . '</svg></div>'
                // Người tuyết: vẫy tay phải, nghiêng đầu
                . '<div class="tgs-dl-nguoi-tuyet"><svg viewBox="0 0 140 170" width="140" height="170">'
                . '<ellipse cx="70" cy="166" rx="46" ry="5" fill="#B0BEC5" opacity="0.5"/>'
                . '<path d="M48 88 L18 72 M26 76 L19 63" stroke="#6D4C41" stroke-width="3.5" fill="none" stroke-linecap="round"/>'
                . '<g class="tgs-dl-nguoi-tuyet__tay"><path d="M92 88 L122 66 M114 72 L125 60" stroke="#6D4C41" stroke-width="3.5" fill="none" stroke-linecap="round"/></g>'
                . '<circle cx="70" cy="136" r="31" fill="#FFFFFF" stroke="#CFD8DC" stroke-width="2"/>'
                . '<circle cx="70" cy="90" r="24" fill="#FFFFFF" stroke="#CFD8DC" stroke-width="2"/>'
                . '<circle cx="70" cy="84" r="2.6" fill="#37474F"/><circle cx="70" cy="95" r="2.6" fill="#37474F"/><circle cx="70" cy="128" r="2.8" fill="#37474F"/>'
                . '<g class="tgs-dl-nguoi-tuyet__dau">'
                . '<circle cx="70" cy="51" r="18" fill="#FFFFFF" stroke="#CFD8DC" stroke-width="2"/>'
                . '<circle cx="64" cy="47" r="2.2" fill="#263238"/><circle cx="76" cy="47" r="2.2" fill="#263238"/>'
                . '<path d="M70 52 L87 55 L70 57 Z" fill="#F57C00"/>'
                . '<path d="M63 60 Q70 64 77 60" stroke="#263238" stroke-width="1.6" fill="none" stroke-linecap="round"/>'
                . '<rect x="56" y="20" width="28" height="17" rx="2" fill="#263238"/><rect x="49" y="35" width="42" height="5" rx="2" fill="#263238"/><rect x="56" y="31" width="28" height="4" fill="#B71C1C"/>'
                . '</g>'
                . '<path d="M50 68 Q70 76 90 68 L91 75 Q70 82 49 75 Z" fill="#B71C1C"/><path d="M80 74 L84 94 L76 94 L74 75 Z" fill="#B71C1C"/>'
                . '</svg></div>';
        }

        if ($loai === 'van-hoa') {
            $chim = static function ($x, $y, $s, $tre) {
                return '<g transform="translate(' . $x . ',' . $y . ') scale(' . $s . ')"><g class="tgs-dl-chim" style="animation-delay:' . $tre . 's">'
                    . '<path d="M2 30 Q14 24 30 32 M4 42 Q16 34 30 34 M10 52 Q20 42 32 36" stroke="#8A5A14" stroke-width="2.2" fill="none" stroke-linecap="round"/>'
                    . '<path d="M30 32 Q50 22 72 28 Q80 30 84 28 L114 24 L86 33 Q78 38 66 40 Q44 44 30 32 Z" fill="#8A5A14"/>'
                    . '<path d="M78 27 Q75 14 86 7 Q82 18 84 26 Z" fill="#A9782A"/>'
                    . '<circle cx="80" cy="30" r="1.4" fill="#FBF3E4"/>'
                    . '<g class="tgs-dl-chim__canh" style="animation-delay:' . $tre . 's"><path d="M50 31 Q42 8 22 3 Q38 18 42 33 Z" fill="#A9782A"/></g>'
                    . '</g></g>';
            };

            return
                // Mặt trống đồng xoay chậm (cùng chỗ, cùng cỡ với hình tĩnh — bật / tắt không nhảy chỗ)
                '<div class="tgs-dl-trong"><img src="' . $img . 'van-hoa-trong-dong-xoay.svg" alt=""></div>'
                // Đàn chim lạc bay ngang trời, vỗ cánh
                . '<div class="tgs-dl-dan-chim"><svg viewBox="0 0 360 120" width="360" height="120">'
                . $chim(0, 30, 0.9, 0) . $chim(120, 0, 0.7, -0.3) . $chim(230, 46, 0.8, -0.6)
                . '</svg></div>'
                // Sen đung đưa
                . '<div class="tgs-dl-sen tgs-dl-sen--trai"><img src="' . $img . 'van-hoa-sen.svg" alt=""></div>'
                . '<div class="tgs-dl-sen tgs-dl-sen--phai"><img src="' . $img . 'van-hoa-sen.svg" alt=""></div>';
        }

        if ($loai === 'tet') {
            // Cánh hoa rơi: vị trí ngang, cỡ, thời gian, độ trễ (độ trễ âm → mở màn đã thấy cánh rải khắp)
            $canh = [
                [4, 'mai', 13, -2], [11, 'dao', 16, -9], [19, 'mai', 11, -5], [27, 'dao', 14, -12], [35, 'mai', 17, -3],
                [43, 'dao', 12, -7], [51, 'mai', 15, -10], [59, 'dao', 13, -1], [67, 'mai', 18, -14], [74, 'dao', 11, -6],
                [82, 'mai', 16, -8], [90, 'dao', 14, -4], [96, 'mai', 12, -11], [23, 'dao', 19, -15],
            ];
            $roi = '';
            foreach ($canh as $i => $c) {
                $roi .= '<span class="tgs-dl-canh tgs-dl-canh--' . $c[1] . ($i % 3 === 0 ? ' tgs-dl-canh--lon' : '') . '" style="left:' . $c[0] . '%;animation-duration:' . $c[2] . 's;animation-delay:' . $c[3] . 's"></span>';
            }
            $den = '<svg viewBox="0 0 60 132" width="60" height="132">'
                . '<line x1="30" y1="0" x2="30" y2="40" stroke="#8E0F15" stroke-width="1.6"/>'
                . '<rect x="19" y="38" width="22" height="7" rx="2" fill="#E0A83A"/>'
                . '<ellipse cx="30" cy="72" rx="25" ry="28" fill="#D32F2F"/>'
                . '<ellipse class="tgs-dl-den-long__sang" cx="30" cy="72" rx="15" ry="20" fill="#FFB74D"/>'
                . '<path d="M30 44 V100 M18 47 Q10 72 18 97 M42 47 Q50 72 42 97" stroke="#9E0C24" stroke-width="1.4" fill="none"/>'
                . '<rect x="20" y="98" width="20" height="6" rx="2" fill="#E0A83A"/>'
                . '<path d="M24 104 V128 M30 104 V131 M36 104 V128" stroke="#E0A83A" stroke-width="1.6"/>'
                . '</svg>';
            $phao = static function ($mau) {
                $tia = '';
                for ($i = 0; $i < 12; $i++) {
                    $tia .= '<line x1="0" y1="-14" x2="0" y2="-52" transform="rotate(' . ($i * 30) . ')"/>';
                }

                return '<svg viewBox="-60 -60 120 120" width="120" height="120"><g stroke="' . $mau . '" stroke-width="2.4" stroke-linecap="round">'
                    . $tia . '</g><circle r="5" fill="' . $mau . '"/></svg>';
            };

            return
                '<div class="tgs-dl-canh-roi">' . $roi . '</div>'
                . '<div class="tgs-dl-den-long tgs-dl-den-long--1">' . $den . '</div>'
                . '<div class="tgs-dl-den-long tgs-dl-den-long--2">' . $den . '</div>'
                . '<div class="tgs-dl-li-xi"><img src="' . $img . 'tet-li-xi.svg" alt=""></div>'
                . '<div class="tgs-dl-phao tgs-dl-phao--1">' . $phao('#E0A83A') . '</div>'
                . '<div class="tgs-dl-phao tgs-dl-phao--2">' . $phao('#E53935') . '</div>'
                . '<div class="tgs-dl-phao tgs-dl-phao--3">' . $phao('#F06292') . '</div>';
        }

        return '';
    }
}

if (!function_exists('tgs_pos_render_hieu_ung_dip_le')) {
    /**
     * In template lớp động + nạp CSS hiệu ứng. Máy bán React tự chép vào khung khi người dùng để BẬT.
     *
     * @param string $loai 'noel' | 'tet' | 'van-hoa'
     */
    function tgs_pos_render_hieu_ung_dip_le($loai)
    {
        $html = tgs_pos_hieu_ung_dip_le_html($loai);
        if ($html === '') {
            return;
        }
        $css = TMDPOS_PLUGIN_PATH . 'assets/css/dip-le-hieu-ung.css';
        $ver = file_exists($css) ? (string) filemtime($css) : '1';
        echo '<link rel="stylesheet" href="' . esc_url(TMDPOS_PLUGIN_URL . 'assets/css/dip-le-hieu-ung.css') . '?v=' . esc_attr($ver) . '">' . "\n";
        // Nội dung template do chính máy chủ dựng (hằng + số), không có dữ liệu người dùng.
        echo '<template id="pos-dip-le-hieu-ung" data-giao-dien="' . esc_attr($loai) . '">' . $html . '</template>' . "\n";
    }
}
