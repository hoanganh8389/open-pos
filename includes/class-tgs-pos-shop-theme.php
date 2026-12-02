<?php

/**
 * GIAO DIỆN MÀN BÁN HÀNG — chọn riêng cho từng website.
 * =============================================================================
 *
 * Khác với giao diện MÀN CHỜ (templates/front/partials/splash/splash-config.php):
 * màn chờ chọn bằng hằng số trong code, cả hệ thống dùng chung. Còn cái này lưu
 * bằng option nên MỖI SITE tự chọn kiểu của mình — shop này để Trung Thu, shop
 * kia vẫn mặc định, không ai ảnh hưởng ai.
 *
 * Giao diện chỉ đổi NỀN và MÀU. Toàn bộ code bán hàng, tính tiền, tồn kho phía
 * sau không đụng tới một dòng nào — đây là ranh giới phải giữ, đổi giao diện mà
 * sờ vào logic bán hàng thì mỗi mùa lễ lại thành một đợt sửa nghiệp vụ.
 *
 * ── THÊM MỘT GIAO DIỆN MỚI (Tết, Noel…) ────────────────────────────────────
 *
 *   1. Copy templates/front/partials/shop-theme/theme-trung-thu.php thành file mới
 *   2. Khai thêm một khối vào mảng trong themes()
 *   3. Xong. Menu "Giao diện bán hàng" tự hiện thêm lựa chọn.
 *
 * Xem thử nhanh không cần lưu: thêm ?shop_theme=trung_thu vào URL màn POS.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

class TGS_POS_Shop_Theme
{
    const OPTION = 'tgs_pos_shop_theme';
    const DEFAULT_KEY = 'mac_dinh';

    /*
     * ── HAI BẢN MÀN CHẠM KHÔNG NẰM TRONG MENU CHỌN ────────────────────────
     *
     * Giao diện lưu trong option là giao diện của MÁY BÁN HÀNG Ở QUẦY — máy để
     * bàn. Còn khi chính người đó mở màn bán hàng bằng điện thoại hay máy tính
     * bảng thì cái đã lưu không còn đúng nữa: màn 390px mà bày theo kiểu máy
     * bàn thì không bán được.
     *
     * Nên hai bản màn chạm bỏ hẳn khỏi menu chọn (đánh dấu 'auto_only') và tự
     * bật theo BỀ NGANG MÀN đang mở:
     *
     *      < 650px            → Điện thoại
     *      650px … 1024px     → Máy tính bảng
     *      > 1024px           → đúng giao diện đã lưu trong option
     *
     * Nhờ vậy giao diện cấu hình cho máy quầy không bao giờ bị một lần mở bằng
     * điện thoại ghi đè mất.
     */
    const COOKIE = 'tgs_pos_ux';

    /** Ngưỡng chia khổ màn. Sửa ở đây thì cả PHP lẫn JS dò khổ đều theo. */
    const MAX_MOBILE = 650;
    const MAX_TABLET = 1024;

    /**
     * Khổ màn → khoá giao diện tự bật. Khổ máy bàn không ép gì cả.
     *
     * Máy tính bảng đi bản riêng, nhưng bản đó DỰNG TRÊN bản điện thoại — xem
     * theme-may-tinh-bang.php.
     */
    private static function band_map()
    {
        return [
            'mobile' => 'dien_thoai',
            'tablet' => 'may_tinh_bang',
            'pc'     => '',
        ];
    }

    /**
     * Site này đã có người mở menu chọn giao diện lần nào chưa.
     *
     * Dùng để tắt phần tô nổi bật trên nút menu: nổi bật là để BÁO CÓ TÍNH NĂNG
     * MỚI, xem một lần là hết việc của nó. Để nổi mãi thì thành nhiễu, và nhân
     * viên bắt đầu bỏ qua mọi thứ được tô nổi bật — kể cả cái thật sự cần.
     */
    const SEEN_OPTION = 'tgs_pos_shop_theme_seen';

    /**
     * Cờ per-shop: đã TỰ ÁP giao diện "Mèo Thần Tài" lần đầu chưa.
     *
     * Dịp Tết: lần đầu shop mở màn POS bán hàng, nếu cờ này CHƯA bật → tự đặt giao diện
     * = Mèo Thần Tài (1 lần) rồi bật cờ. Từ lần sau cờ đã bật → KHÔNG đụng nữa, tôn trọng
     * đúng giao diện shop đang để (kể cả họ đã đổi sang cái khác). Xem maybe_seed_meo_default().
     */
    const SEED_MEO_OPTION = 'tgs_pos_shop_theme_meo_seeded';

    /**
     * Danh mục giao diện.
     *
     *   label       — tên hiển thị trong menu chọn
     *   note        — mô tả ngắn, để người chọn biết mình sắp thấy gì
     *   shell_class — class gắn vào khung POS. Mọi CSS của giao diện PHẢI nằm
     *                 dưới class này, để tắt giao diện là sạch hoàn toàn.
     *   file        — file CSS + lớp nền riêng (trong partials/shop-theme/)
     *   preview     — ảnh nền dùng làm hình xem trước ở menu chọn
     *   preview_bg  — dùng khi giao diện KHÔNG có ảnh: một giá trị CSS
     *                 background để vẽ ô xem trước, thay vì bỏ trống
     */
    public static function themes()
    {
        $themes = [
            self::DEFAULT_KEY => [
                'label'       => 'Mặc định',
                'note'        => 'Nền trắng xanh nguyên bản, không ảnh nền.',
                'shell_class' => '',
                'file'        => '',
                'preview'     => '',
            ],

            'trung_thu' => [
                'label'       => 'Trung Thu',
                'note'        => 'Ảnh nền trăng rằm làm chìm, tông tím sen.',
                'shell_class' => 'pos-shop-theme--trung-thu',
                'file'        => 'theme-trung-thu.php',
                'preview'     => 'anh_nen_ban_hang.webp',
                'bg'          => 'anh_nen_ban_hang.webp',
                'mv2'         => [
                    'primary'      => '#7C3AED',
                    'primary_dark' => '#6D28D9',
                    'primary_weak' => '#F5F3FF',
                    'primary_line' => '#DDD6FE',
                    'card'         => '#FBF9FF',
                    'canvas'       => '#F0EBFA',
                    /*
                     * Dải cờ là các vạch màu PHẲNG cạnh nhau, không pha vào
                     * nhau — nên tím với vàng trăng đứng cạnh vẫn sạch.
                     */
                    'strip'        => ['#7C3AED', '#F4A521'],
                    /*
                     * Nền khối TỔNG THANH TOÁN thì NGƯỢC LẠI: nó pha liên tục
                     * từ màu này sang màu kia.
                     *
                     * Bản đầu để tím → vàng trăng cho hợp Trung Thu, nhưng hai
                     * màu đó nằm đối nhau trên vòng màu: đoạn giữa đi qua vùng
                     * nâu xám đục, và đó lại đúng chỗ đặt con số tiền.
                     *
                     * Đổi sang tím sẫm → tím → hồng sen: ba màu kề nhau nên
                     * chuyển tới đâu cũng còn tươi. Vàng trăng vẫn giữ, nhưng
                     * chỉ ở dải cờ — nơi nó không phải pha với ai.
                     */
                    'grand'        => 'linear-gradient(135deg,'
                        . ' #4C1D95 0%, #7C3AED 55%, #C026D3 100%)',
                ],
            ],

            'quoc_khanh' => [
                'label'       => 'Quốc Khánh 2/9',
                'note'        => 'Ảnh nền cờ hoa làm chìm, tông đỏ — vàng sao, dải cờ chạy ở mép trên.',
                'shell_class' => 'pos-shop-theme--quoc-khanh',
                'file'        => 'theme-quoc-khanh.php',
                'preview'     => 'banner_ban_hang_quoc_khanh.webp',
                'bg'          => 'banner_ban_hang_quoc_khanh.webp',
                'mv2'         => [
                    'primary'      => '#C1121F',
                    'primary_dark' => '#8F1116',
                    'primary_weak' => '#FDF1EF',
                    'primary_line' => '#F1C6C0',
                    /*
                     * Mặt thẻ và nền khung ngả ẤM, không trắng tinh.
                     *
                     * Thẻ hàng chiếm phần lớn diện tích màn; để trắng #FFF thì
                     * chúng át hết tông của bộ giao diện, nhìn ra vẫn là bản
                     * xanh mặc định có dán thêm cái ảnh phía sau.
                     */
                    'card'         => '#FFF9F5',
                    'canvas'       => '#F7EDE8',
                    /* Dải cờ ở mép trên: hai màu lặp nhau — đỏ cờ, vàng sao */
                    'strip'        => ['#C1121F', '#F4A521'],
                    /* Nền khối TỔNG THANH TOÁN, cùng dải màu với bản cổ điển */
                    'grand'        => 'linear-gradient(135deg,'
                        . ' #C1121F 0%, #E0492E 55%, #F4A521 100%)',
                ],
            ],

            'meo_than_tai' => [
                'label'       => 'Mèo Thần Tài',
                'note'        => 'Nền đỏ – vàng kim, mèo thần tài & tiền vàng bốn góc; có mưa xu và ánh kim cho vía may mắn, nổ doanh số.',
                'shell_class' => 'pos-shop-theme--meo-than-tai',
                'file'        => 'theme-meo-than-tai.php',
                'preview'     => 'giaodienmeo1.webp',
                'bg'          => 'giaodienmeo1.webp',
                'mv2'         => [
                    'primary'      => '#C8102E',
                    'primary_dark' => '#9E0C24',
                    'primary_weak' => '#FDF1EF',
                    'primary_line' => '#F1C6C0',
                    /*
                     * Mặt thẻ ngả KEM ẤM khớp với vùng giữa be của ảnh mèo (không
                     * trắng tinh) — để cả bộ nhìn ra một khối, không phải bản xanh
                     * dán ảnh phía sau.
                     */
                    'card'         => '#FFF9F1',
                    'canvas'       => '#F7ECDD',
                    /* Dải cờ mép trên: đỏ lộc – vàng kim, hai màu Tết đứng cạnh nhau */
                    'strip'        => ['#C8102E', '#E0A83A'],
                    /*
                     * Khối TỔNG THANH TOÁN pha đỏ → vàng kim: hai màu kề nhau trên
                     * vòng màu nên đoạn giữa vẫn tươi, số tiền nổi rõ trên nền ấm.
                     */
                    'grand'        => 'linear-gradient(135deg,'
                        . ' #9E0C24 0%, #C8102E 48%, #E0A83A 100%)',
                ],
            ],

            /*
             * HAI BẢN CHO MÀN CHẠM — KHÔNG AI CHỌN, TỰ BẬT THEO KHỔ MÀN.
             *
             * Khác các giao diện còn lại ở chỗ: chúng không chỉ đổi màu mà đổi
             * cả CÁCH BÀY — nút to lên, cột ít đi, bảng hàng thành thẻ.
             *
             * 'auto_only' => hai bản này không hiện trong menu chọn và không
             * lưu được vào option (xem hằng số COOKIE ở trên). Chúng chỉ bật
             * khi bề ngang màn đang mở rơi vào đúng khổ của chúng.
             */
            'may_tinh_bang' => [
                'label'       => 'Máy tính bảng',
                'note'        => 'Bày như bản điện thoại nhưng trải hết bề ngang: thẻ hàng hai cột, chữ lớn hơn.',
                /*
                 * HAI CLASS, KHÔNG PHẢI MỘT.
                 *
                 * Bản máy tính bảng là bản điện thoại nới rộng ra, không phải
                 * một bộ CSS khác. Khung mang cả 'pos-shop-theme--mobile' nên
                 * toàn bộ cách bày đã chỉnh xong của bản điện thoại (bảng hàng
                 * thành thẻ, dải tiền ghim đáy, ô tìm khách trong dải, nút xoá
                 * dòng) áp thẳng vào đây; class 'pos-shop-theme--tablet' chỉ
                 * dùng cho phần chỉnh lại theo màn rộng.
                 *
                 * Nhờ vậy sửa cách bày là sửa MỘT nơi. Nuôi hai bộ CSS song
                 * song thì sớm muộn hai máy cũng hiện hai kiểu.
                 */
                'shell_class' => 'pos-shop-theme--mobile pos-shop-theme--tablet',
                'file'        => 'theme-may-tinh-bang.php',
                'preview'     => '',
                'preview_bg'  => 'linear-gradient(150deg, #0F766E 0%, #14B8A6 45%, #E7F1F0 100%)',
                'auto_only'   => true,
            ],

            'dien_thoai' => [
                'label'       => 'Điện thoại',
                'note'        => 'Bảng hàng thành thẻ, tổng tiền và nút Thanh toán dính đáy màn.',
                'shell_class' => 'pos-shop-theme--mobile',
                'file'        => 'theme-dien-thoai.php',
                'preview'     => '',
                'preview_bg'  => 'linear-gradient(150deg, #4F46E5 0%, #7C3AED 45%, #EDECFD 100%)',
                'auto_only'   => true,
            ],

            'xanh_la' => [
                'label'       => 'Xanh lá',
                'note'        => 'Tông xanh lá trên nền trắng ngà, nhẹ mắt cho ca dài.',
                'shell_class' => 'pos-shop-theme--xanh-la',
                'file'        => 'theme-xanh-la.php',
                'mv2'         => [
                    'primary'      => '#2F6B33',
                    'primary_dark' => '#245227',
                    'primary_weak' => '#F1F8EF',
                    'primary_line' => '#CFE6C7',
                    'card'         => '#FBFEFA',
                    'canvas'       => '#EEF6EB',
                    'strip'        => ['#2F6B33', '#86BE7A'],
                    /* Ba sắc xanh kề nhau — pha tới đâu cũng còn tươi */
                    'grand'        => 'linear-gradient(135deg,'
                        . ' #245227 0%, #2F6B33 55%, #86BE7A 100%)',
                    /*
                     * Không có ẢNH nền, dùng hai vệt sáng ở hai góc — đúng cách
                     * bản cổ điển của giao diện này làm. Khỏi tải thêm file, và
                     * không có đường dẫn ảnh nào để sai.
                     */
                    'wash'         => 'radial-gradient(560px 380px at 0% 100%,'
                        . ' rgba(134, 190, 122, .22), transparent 70%),'
                        . ' radial-gradient(520px 340px at 100% 0%,'
                        . ' rgba(134, 190, 122, .16), transparent 70%)',
                ],
                'preview'     => '',
                'preview_bg'  => 'radial-gradient(120% 100% at 0% 100%, #CFE6C7 0%, transparent 62%), '
                                 . 'radial-gradient(120% 100% at 100% 0%, #DCEFD6 0%, transparent 62%), #F5FAF3',
            ],

            /*
             * [2026-12-02 Võ Hoàng] BA GIAO DIỆN THEO DỊP (đóng góp): Ngày Văn hoá Việt Nam (24/11), Noel, Tết Âm lịch.
             * Hoạ tiết TỰ VẼ bằng SVG (assets/images/shop-theme/, vài KB — không ảnh nặng, không hình có bản quyền);
             * CSS cùng một công thức (partials/shop-theme/dip-le-chung.php), mỗi tệp chỉ khai màu + hoạ tiết.
             * 'preview' = ảnh SVG mô phỏng màn bán hàng của giao diện đó (ô xem trước ở màn chọn).
             */
            'van_hoa_viet_nam' => [
                'label'       => 'Ngày Văn hoá Việt Nam',
                'note'        => 'Dịp 24/11: tông đồng trên nền kem, hoạ tiết trống đồng chìm sau bảng hàng, hoa sen ở góc.',
                'shell_class' => 'pos-shop-theme--van-hoa',
                'file'        => 'theme-van-hoa.php',
                'preview'     => 'shop-theme/van-hoa-xem-truoc.svg',
                'mv2'         => [
                    'primary'      => '#8A5A14',
                    'primary_dark' => '#6B450F',
                    'primary_weak' => '#FBF3E4',
                    'primary_line' => '#E8D3AE',
                    'card'         => '#FFFCF6',
                    'canvas'       => '#F5EAD4',
                    'strip'        => ['#8A5A14', '#D9668A'],
                    'grand'        => 'linear-gradient(135deg, #5C3A0C 0%, #8A5A14 55%, #A9782A 100%)',
                ],
            ],

            'noel' => [
                'label'       => 'Noel',
                'note'        => 'Tông xanh thông – đỏ Noel, nền rắc bông tuyết, cây thông góc dưới.',
                'shell_class' => 'pos-shop-theme--noel',
                'file'        => 'theme-noel.php',
                'preview'     => 'shop-theme/noel-xem-truoc.svg',
                'mv2'         => [
                    'primary'      => '#1E6B3A',
                    'primary_dark' => '#155230',
                    'primary_weak' => '#EEF7F1',
                    'primary_line' => '#C5E1CF',
                    'card'         => '#FBFEFC',
                    'canvas'       => '#E4F0E8',
                    'strip'        => ['#B71C1C', '#FFFFFF'],
                    'grand'        => 'linear-gradient(135deg, #0F3F24 0%, #1E6B3A 55%, #2E8B57 100%)',
                ],
            ],

            'tet_am_lich' => [
                'label'       => 'Tết Âm lịch',
                'note'        => 'Tông đỏ – vàng kim, cành mai vàng xen hoa đào, bao lì xì ở góc.',
                'shell_class' => 'pos-shop-theme--tet',
                'file'        => 'theme-tet.php',
                'preview'     => 'shop-theme/tet-xem-truoc.svg',
                'mv2'         => [
                    'primary'      => '#B3141B',
                    'primary_dark' => '#8E0F15',
                    'primary_weak' => '#FFF4EC',
                    'primary_line' => '#F4C7B8',
                    'card'         => '#FFFAF5',
                    'canvas'       => '#FCE9DC',
                    'strip'        => ['#B3141B', '#E0A83A'],
                    'grand'        => 'linear-gradient(135deg, #7A0C12 0%, #B3141B 55%, #D9452B 100%)',
                ],
            ],

            'co_dien' => [
                // [2026-12-02 Võ Hoàng] Bỏ chữ "HTsoft" khỏi tên; GIỮ khoá 'co_dien' để máy đang dùng không đổi giao diện (đóng góp)
                'label'       => 'Cổ điển',
                'note'        => 'Nền xanh thép, khung vuông, bảng kẻ ô như phần mềm cũ.',
                'shell_class' => 'pos-shop-theme--co-dien',
                'file'        => 'theme-co-dien.php',
                /*
                 * CHỈ ĐỔI MÀU, KHÔNG TRANG TRÍ.
                 *
                 * Giao diện này dựng lại cảm giác phần mềm cũ — khung vuông,
                 * chữ dày, không hoa lá. Gắn dải cờ chạy và vệt sáng quét vào
                 * là phá đúng cái nó sinh ra để làm. Nhưng vẫn phải khai màu,
                 * không thì ở luồng mới nó hiện ra xanh mặc định, tức là mất
                 * luôn dấu hiệu nhận ra mình đang ở giao diện nào.
                 */
                'mv2'         => [
                    'primary'      => '#14508F',
                    'primary_dark' => '#0F3E70',
                    'primary_weak' => '#E4EEFA',
                    'primary_line' => '#4C86C6',
                    'card'         => '#FFFFFF',
                    'canvas'       => '#F2F7FD',
                ],
                'preview'     => '',
                // Không có ảnh nền — vẽ ô xem trước bằng chính tông màu của nó
                'preview_bg'  => 'linear-gradient(160deg, #DCE9F7 0%, #CFE0F5 55%, #F2F7FD 100%)',
            ],
        ];

        return apply_filters('tgs_pos_shop_themes', $themes);
    }

    /** Danh mục CHỌN ĐƯỢC: bỏ hai bản tự bật theo khổ màn. */
    public static function selectable()
    {
        return array_filter(self::themes(), static function ($theme) {
            return empty($theme['auto_only']);
        });
    }

    /** Giao diện này có phải bản tự bật theo khổ màn không. */
    public static function is_auto_only($key)
    {
        $theme = self::themes()[sanitize_key((string) $key)] ?? null;

        return is_array($theme) && !empty($theme['auto_only']);
    }

    /**
     * Khổ màn của MÁY ĐANG MỞ, do JS đo rồi ghi vào cookie.
     *
     * Không có cookie thì coi như máy bàn. Đó là mặc định an toàn: máy quầy là
     * số đông, và đoán sai theo hướng này chỉ tốn đúng một lần tải lại (JS đo
     * xong ghi cookie rồi tải lại — xem partial do-kho-man.php).
     *
     * KHÔNG đoán bằng User-Agent: chuỗi đó vừa hay sai vừa không cho biết cửa
     * sổ đang rộng bao nhiêu, mà cách bày phụ thuộc bề ngang chứ không phụ
     * thuộc máy là máy gì.
     */
    public static function device_band()
    {
        $band = isset($_COOKIE[self::COOKIE]) ? sanitize_key((string) $_COOKIE[self::COOKIE]) : '';

        return isset(self::band_map()[$band]) ? $band : 'pc';
    }

    /** Khoá giao diện bị khổ màn ép dùng, rỗng nếu là khổ máy bàn. */
    public static function device_key()
    {
        $key = self::band_map()[self::device_band()] ?? '';

        return isset(self::themes()[$key]) ? $key : '';
    }

    /**
     * Khoá đã LƯU trong option — giao diện của máy quầy.
     *
     * Bỏ qua hai bản màn chạm kể cả khi option còn sót lại từ hồi chúng vẫn
     * chọn được: máy bàn mà bày theo kiểu điện thoại thì không bán nổi.
     */
    public static function saved_key()
    {
        $key = sanitize_key((string) get_option(self::OPTION, self::DEFAULT_KEY));

        if (!isset(self::themes()[$key]) || self::is_auto_only($key)) {
            return self::DEFAULT_KEY;
        }

        return $key;
    }

    /**
     * Khoá giao diện đang dùng của site này.
     *
     * Thứ tự ưu tiên:
     *   1. ?shop_theme=... trên URL — xem thử, KHÔNG lưu, không ảnh hưởng ai
     *      (vẫn nhận cả hai bản màn chạm, để còn xem thử trên máy tính)
     *   2. Khổ màn đang mở — điện thoại / máy tính bảng
     *   3. Option của site — giao diện của máy quầy
     *   4. Mặc định
     */
    public static function active_key()
    {
        $themes = self::themes();

        if (!empty($_GET['shop_theme'])) {
            $preview = sanitize_key(wp_unslash($_GET['shop_theme']));
            if (isset($themes[$preview])) {
                return $preview;
            }
        }

        $device = self::device_key();
        if ($device !== '') {
            return $device;
        }

        return self::saved_key();
    }

    /**
     * Ảnh nền của giao diện đang dùng — rỗng nếu giao diện này không có ảnh.
     *
     * Khai ở bảng giao diện chứ không để mỗi nơi tự viết lại đường dẫn: ảnh nền
     * giờ dùng ở HAI chỗ (bản bày cổ điển và luồng màn chạm), mà hai nơi cùng
     * ghi cứng một tên file thì đổi ảnh là có ngày sót một nơi.
     *
     * KHÔNG dùng lại khoá 'preview'. Hiện hai khoá đang trỏ cùng một file, chỉ
     * là trùng hợp: 'preview' là ảnh cho ô chọn giao diện, đổi lúc nào cũng
     * được mà không ai nghĩ là mình vừa đổi cả nền màn bán hàng.
     */
    /**
     * Khoá giao diện dùng để lấy phần TRANG TRÍ (ảnh nền, tông màu).
     *
     * Y HỆT active_key() — và cái đó là một QUYẾT ĐỊNH, không phải hàm thừa.
     *
     * ── ĐIỆN THOẠI VÀ MÁY TÍNH BẢNG KHÔNG ĂN TRANG TRÍ CỦA SHOP ────────────
     *
     * Ở hai khổ đó, active_key() trả về hai bản giao diện theo khổ máy, mà hai
     * bản này không khai 'bg' hay 'mv2' — nên hàm gọi tới đây nhận về rỗng và
     * màn giữ nguyên bộ màu mặc định. Đó là điều MONG MUỐN: bộ màu mặc định
     * hợp với khổ nhỏ hơn, nơi màn hẹp và người bán cầm máy trên tay.
     *
     * Từng có một bản ngã về giao diện shop ĐÃ LƯU khi gặp hai khoá đó, để
     * điện thoại cũng đỏ rực dịp Quốc Khánh. Đã bỏ theo yêu cầu.
     *
     * Vẫn xem thử được: `?shop_theme=quoc_khanh` đi qua nhánh đầu của
     * active_key() nên trang trí hiện ra kể cả trên điện thoại.
     */
    private static function decor_key()
    {
        return self::active_key();
    }

    public static function bg_url()
    {
        $file = (string) (self::themes()[self::decor_key()]['bg'] ?? '');

        return $file === '' ? '' : TMDPOS_PLUGIN_URL . 'assets/images/' . $file;
    }

    /**
     * Tông màu của giao diện, dịch sang token của luồng màn chạm.
     *
     * Ảnh nền một mình KHÔNG đủ để ra dáng một bộ giao diện ở cách bày mới:
     * lưới hàng dày thẻ trắng, ảnh chạy phía sau chỉ thành nhiễu. Cái làm người
     * ta nhận ra "đang là dịp lễ" là MÀU của nút và của số tiền.
     *
     * Rỗng nghĩa là giao diện này không đổi tông — giữ nguyên xanh mặc định.
     */
    public static function mv2_tokens()
    {
        $tokens = self::themes()[self::decor_key()]['mv2'] ?? [];

        return is_array($tokens) ? $tokens : [];
    }

    /** Mô tả giao diện đang dùng, luôn hợp lệ. */
    public static function active()
    {
        $key = self::active_key();
        $themes = self::themes();

        $theme = $themes[$key];
        $theme['key'] = $key;

        return $theme;
    }

    /**
     * Lưu lựa chọn cho site này.
     *
     * Khoá lạ thì quay về mặc định chứ không lưu nguyên trạng: option chứa một
     * khoá không có trong danh mục thì mỗi lần đọc lại phải rơi về mặc định,
     * mà menu chọn lại không sáng ô nào — nhìn như hỏng.
     *
     * @return string Khoá thực sự được lưu.
     */
    public static function save($key)
    {
        $key = sanitize_key((string) $key);
        if (!isset(self::themes()[$key]) || self::is_auto_only($key)) {
            $key = self::DEFAULT_KEY;
        }

        update_option(self::OPTION, $key, false);

        return $key;
    }

    /**
     * LẦN ĐẦU shop mở màn POS bán hàng → tự áp giao diện "Mèo Thần Tài" (1 lần).
     *
     * Cờ per-shop SEED_MEO_OPTION quyết định:
     *   - Cờ CHƯA bật  → đặt option giao diện = 'meo_than_tai' rồi bật cờ (áp Mèo lần đầu).
     *   - Cờ ĐÃ bật    → KHÔNG làm gì, tôn trọng giao diện shop đang để (kể cả họ đã đổi).
     *
     * Chạy đúng 1 lần/đời shop (idempotent nhờ cờ). Bật cờ dù thiếu giao diện Mèo để không
     * lặp vô ích. Gọi ở đầu màn POS bán hàng (pos-layout-tailwind.php) — không đụng màn khác.
     */
    public static function maybe_seed_meo_default()
    {
        if (get_option(self::SEED_MEO_OPTION, 0)) {
            return; // đã gieo -> tôn trọng lựa chọn hiện tại của shop
        }
        if (isset(self::themes()['meo_than_tai'])) {
            update_option(self::OPTION, 'meo_than_tai', false);
        }
        update_option(self::SEED_MEO_OPTION, 1, false);
    }

    /** Site này đã mở menu chọn giao diện lần nào chưa. */
    public static function has_been_seen()
    {
        return (bool) get_option(self::SEEN_OPTION, 0);
    }

    /**
     * Ghi nhận đã xem. Gọi lúc TRANG CHỌN được mở, không phải lúc lưu — chỉ cần
     * biết là có tính năng đó, xem xong không đổi gì cũng là đã biết.
     */
    public static function mark_seen()
    {
        if (!self::has_been_seen()) {
            update_option(self::SEEN_OPTION, 1, false);
        }
    }

    /** Quay về giao diện mặc định. */
    public static function reset()
    {
        return self::save(self::DEFAULT_KEY);
    }

    /**
     * Nạp CSS + lớp nền của giao diện đang dùng.
     *
     * Gọi TRONG khung POS. Giao diện mặc định không có file nên không nạp gì —
     * site nào không chọn gì thì không tốn thêm một byte nào.
     */
    public static function render()
    {
        $theme = self::active();
        $file = (string) ($theme['file'] ?? '');
        if ($file === '') {
            return;
        }

        $path = TMDPOS_PLUGIN_PATH . 'templates/front/partials/shop-theme/' . $file;
        if (file_exists($path)) {
            include $path;
        }
    }

    /**
     * In đoạn JS đo bề ngang màn và ghi vào cookie.
     *
     * @param bool $reload Tải lại trang khi khổ đo được khác khổ mà máy chủ vừa
     *                     dựng. Chỉ bật ở màn bán hàng — nơi cách bày thật sự
     *                     đổi theo khổ.
     */
    public static function render_device_probe($reload = false)
    {
        $path = TMDPOS_PLUGIN_PATH . 'templates/front/partials/shop-theme/do-kho-man.php';
        if (!file_exists($path)) {
            return;
        }

        $tgs_ux_band = self::device_band();
        $tgs_ux_reload = (bool) $reload;

        include $path;
    }

    /* -------------------------------------------------------------------------
     * Lưu lựa chọn từ trang cấu hình
     * ---------------------------------------------------------------------- */

    public static function register()
    {
        add_action('wp_ajax_tgs_pos_save_shop_theme', [__CLASS__, 'ajax_save']);
    }

    /**
     * Đây là cài đặt của CẢ SITE, không phải của riêng người bấm — nên chặn
     * bằng đúng quyền dùng POS, không nhận mọi người đã đăng nhập.
     */
    private static function current_user_can_access_pos()
    {
        if (class_exists('TGS_POS_Permission')) {
            return TGS_POS_Permission::current_user_can_use_pos();
        }

        return is_user_logged_in() && current_user_can('read');
    }

    public static function ajax_save()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        if (!self::current_user_can_access_pos()) {
            wp_send_json_error(['message' => 'Bạn không có quyền đổi giao diện.'], 403);
        }

        $saved = self::save($_POST['theme'] ?? '');

        wp_send_json_success([
            'theme' => $saved,
            'label' => (string) (self::themes()[$saved]['label'] ?? $saved),
        ]);
    }

    /** Đường dẫn ảnh xem trước, rỗng nếu giao diện không khai. */
    public static function preview_url($theme)
    {
        $file = is_array($theme) ? (string) ($theme['preview'] ?? '') : '';
        if ($file === '') {
            return '';
        }

        return TMDPOS_PLUGIN_URL . 'assets/images/' . $file;
    }

    /**
     * Giá trị CSS background cho ô xem trước.
     *
     * Ưu tiên ảnh; không có ảnh thì dùng preview_bg. Giao diện không khai gì cả
     * (bản mặc định) thì trả rỗng và ô xem trước hiện chữ "Nền trắng".
     */
    public static function preview_style($theme)
    {
        $url = self::preview_url($theme);
        if ($url !== '') {
            return "url('" . esc_url($url) . "')";
        }

        $bg = is_array($theme) ? trim((string) ($theme['preview_bg'] ?? '')) : '';

        return $bg;
    }
}
