<?php

/**
 * HỎI SHOP THÍCH BÀY MÀN BÁN HÀNG KIỂU NÀO — hỏi đúng MỘT LẦN.
 * =============================================================================
 *
 * Máy bàn nay có hai cách bày, và chúng khác nhau về bản chất chứ không phải
 * khác màu nền:
 *
 *   ĐƠN GIẢN        — giao diện mới: hàng bày thành ô có ảnh, giỏ một cột bên
 *                     trái. Ít cột, chữ to. Nhân viên mới nhìn là bán được.
 *   NHIỀU THÔNG TIN — giao diện cũ: bảng mười ba cột, ĐVT · thuế · CK% · CK(VNĐ)
 *                     · HSD · ghi chú đều hở ra ngay trên màn.
 *
 * Không có cái nào đúng cho mọi shop: quầy đông và nhân sự thay liên tục thì
 * cần cái thứ nhất; shop làm nhiều hàng có HSD và chiết khấu tay thì cần cái
 * thứ hai. Nên hỏi, chứ không chọn hộ.
 *
 * ── VÌ SAO KHÔNG ÂM THẦM BẬT GIAO DIỆN MỚI CHO TẤT CẢ ─────────────────────
 *
 * Đổi cách bày màn bán hàng giữa ca là đổi chỗ đứng của mọi thứ mà tay nhân
 * viên đã thuộc. Một shop mở máy lên thấy màn lạ hoắc, không ai báo trước, thì
 * việc đầu tiên họ làm là gọi điện — không phải bán hàng.
 *
 * ── HỎI Ở ĐÂU, HỎI KHI NÀO ────────────────────────────────────────────────
 *
 *   • CHỈ trên máy bàn. Điện thoại và máy tính bảng vốn đã đi luồng mới theo
 *     khổ màn, hỏi ở đó là hỏi một câu không có hiệu lực.
 *   • CHỈ khi CHƯA từng trả lời. Trả lời rồi là im, kể cả sau đó shop đổi ý ở
 *     menu Thiết lập.
 *   • CHỈ khi đã ĐO ĐƯỢC khổ màn. Lần dựng đầu chưa có cookie đo khổ thì
 *     device_band() trả 'pc' theo mặc định — hỏi lúc đó là điện thoại cũng
 *     dính, rồi trang tự tải lại và câu hỏi biến mất giữa chừng.
 *
 * ── LƯU Ở ĐÂU ─────────────────────────────────────────────────────────────
 *
 *   tgs_pos_pc_ux_choice       'simple' | 'detail' — câu trả lời, theo TỪNG SITE
 *   tgs_pos_pc_ux_choice_meta  ai chọn, lúc nào
 *   tgs_pos_touch_on_pc        HIỆU LỰC thật (TGS_POS_Mobile_V2::OPTION_PC)
 *
 * Hai thứ, không phải một: option hiệu lực còn bị menu Thiết lập bật/tắt về
 * sau, còn câu trả lời ban đầu thì đứng yên. Báo cáo bên wp-admin cần cả hai
 * mới nói được "shop chọn gì lúc đầu" và "shop đang dùng gì bây giờ".
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

class TGS_POS_PC_UX_Choice
{
    /** Câu trả lời của shop. Không có dòng option = chưa hỏi bao giờ. */
    const OPTION = 'tgs_pos_pc_ux_choice';

    /** Ai chọn, lúc nào — để còn truy khi shop bảo "em không đổi gì cả". */
    const OPTION_META = 'tgs_pos_pc_ux_choice_meta';

    /** Tham số trên URL khi bấm Đồng ý */
    const ARG = 'tgs_pos_ux_choice';

    const CHOICE_SIMPLE = 'simple';
    const CHOICE_DETAIL = 'detail';

    public static function init()
    {
        /*
         * Ưu tiên 9 — chạy TRƯỚC TGS_POS_Mobile_V2::handle_toggle() (mặc định
         * 10). Hai chỗ cùng ghi vào tgs_pos_touch_on_pc; cho chỗ này đi trước
         * thì thứ tự luôn xác định, không phụ thuộc thứ tự nạp file.
         */
        add_action('template_redirect', [__CLASS__, 'handle_submit'], 9);
    }

    /* ─────────────────────────────────────────────────────────────────────
     * ĐỌC TRẠNG THÁI
     * ────────────────────────────────────────────────────────────────── */

    /** Câu trả lời đã lưu. Rỗng = chưa trả lời. */
    public static function choice()
    {
        $value = sanitize_key((string) get_option(self::OPTION, ''));

        return in_array($value, [self::CHOICE_SIMPLE, self::CHOICE_DETAIL], true) ? $value : '';
    }

    public static function answered()
    {
        return self::choice() !== '';
    }

    /** Nhãn tiếng Việt của một câu trả lời — dùng chung cho báo cáo. */
    public static function choice_label($choice)
    {
        if ($choice === self::CHOICE_SIMPLE) return 'Đơn giản — có hình ảnh';
        if ($choice === self::CHOICE_DETAIL) return 'Nhiều thông tin — bảng';

        return 'Chưa chọn';
    }

    /**
     * Ai được trả lời: đúng người dùng được POS.
     *
     * Đây là cài đặt của CẢ SITE — một người bấm là cả cửa hàng đổi theo, nên
     * không nhận mọi tài khoản đã đăng nhập.
     */
    private static function can_choose()
    {
        return class_exists('TGS_POS_Permission')
            ? TGS_POS_Permission::current_user_can_use_pos()
            : (is_user_logged_in() && current_user_can('read'));
    }

    /** Lần dựng trang này có phải hỏi không. */
    public static function should_ask()
    {
        /*
         * TẮT HỘP HỎI (28/09/2026): tạm thời 100% shop dùng giao diện NHIỀU
         * THÔNG TIN (mặc định khi chưa chọn — tgs_pos_touch_on_pc = 0), giao
         * diện đơn giản kiểu KiotViet chưa dùng tới. Hỏi thì nhân viên dễ bấm
         * nhầm sang "Đơn giản" cho cả shop.
         * Bật lại: add_filter('tgs_pos_pc_ux_choice_ask', '__return_true');
         */
        if (!apply_filters('tgs_pos_pc_ux_choice_ask', false)) {
            return false;
        }

        if (self::answered()) {
            return false;
        }

        if (!class_exists('TGS_POS_Shop_Theme')) {
            return false;
        }

        /*
         * Chưa có cookie đo khổ màn thì CHƯA hỏi.
         *
         * device_band() trả 'pc' khi thiếu cookie — đó là mặc định an toàn cho
         * việc dựng màn, nhưng ở đây nó nói dối: điện thoại lần đầu vào cũng ra
         * 'pc'. Câu hỏi này chỉ có nghĩa với máy bàn thật, nên đợi đo xong.
         * Trang tự tải lại ngay sau khi đo (render_device_probe(true)).
         */
        if (!isset($_COOKIE[TGS_POS_Shop_Theme::COOKIE])) {
            return false;
        }

        if (TGS_POS_Shop_Theme::device_band() !== 'pc') {
            return false;
        }

        /*
         * Shop đã TỰ bật chế độ có hình ảnh từ menu Thiết lập thì thôi, đừng hỏi.
         *
         * Họ đã trả lời câu hỏi này rồi, chỉ là trả lời bằng tay trước khi có hộp
         * hỏi. Bày ra một câu hỏi mà đáp án hiển nhiên nằm ngay trên màn sau lưng
         * nó thì chỉ làm người ta nghi hệ thống vừa tự đổi gì đó.
         *
         * Báo cáo bên wp-admin vẫn ghi mấy shop này là "Chưa trả lời" ở cột
         * "chọn lúc đầu" — đúng như thực tế: không có dòng option nào cả.
         */
        if (class_exists('TGS_POS_Mobile_V2') && TGS_POS_Mobile_V2::pc_enabled()) {
            return false;
        }

        return self::can_choose();
    }

    /* ─────────────────────────────────────────────────────────────────────
     * NHẬN CÂU TRẢ LỜI
     * ────────────────────────────────────────────────────────────────── */

    public static function handle_submit()
    {
        if (!isset($_GET[self::ARG])) {
            return;
        }

        $choice = sanitize_key((string) $_GET[self::ARG]);
        $nonce  = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';

        /*
         * wp_verify_nonce chứ không check_admin_referer.
         *
         * check_admin_referer() DỪNG TRANG bằng màn "Đường dẫn hết hạn" khi
         * nonce cũ. Ở đây nonce cũ là chuyện thường: form nằm trong trang bán
         * hàng mà máy quầy hay để mở cả ca. Bỏ qua rồi quay về màn bán hàng
         * sạch sẽ hơn nhiều so với dựng một màn lỗi trước mặt khách.
         */
        $ok = $nonce !== ''
            && wp_verify_nonce($nonce, self::ARG)
            && in_array($choice, [self::CHOICE_SIMPLE, self::CHOICE_DETAIL], true)
            && self::can_choose();

        if ($ok) {
            update_option(self::OPTION, $choice, false);
            update_option(self::OPTION_META, [
                'at'      => current_time('mysql'),
                'user_id' => get_current_user_id(),
                'user'    => (string) wp_get_current_user()->user_login,
            ], false);

            /*
             * "Đơn giản" = bật chế độ bán hàng có hình ảnh cho máy bàn.
             *
             * Ghi vào ĐÚNG option mà menu Thiết lập đang dùng, không dựng công
             * tắc thứ hai: hai công tắc cho một thứ là có ngày chúng nói ngược
             * nhau và không ai biết cái nào đang thắng.
             */
            if (class_exists('TGS_POS_Mobile_V2')) {
                update_option(
                    TGS_POS_Mobile_V2::OPTION_PC,
                    $choice === self::CHOICE_SIMPLE ? 1 : 0,
                    false
                );
            }
        }

        /*
         * Luôn quay về địa chỉ sạch, kể cả khi bỏ qua: để nguyên tham số trên
         * URL thì tải lại trang là gửi lại một lần nữa.
         */
        wp_safe_redirect(home_url('pos'));
        exit;
    }

    /* ─────────────────────────────────────────────────────────────────────
     * BÀY CÂU HỎI
     * ────────────────────────────────────────────────────────────────── */

    /**
     * In hộp hỏi. Gọi trong màn POS; tự im nếu không phải lúc hỏi.
     *
     * Dựng bằng HTML + CSS THUẦN, một form GET, không một dòng JS:
     *
     *   • Hộp này phải hiện được trên CẢ hai giao diện, mà hai giao diện đó
     *     nạp hai bộ CSS khác nhau. Bám vào Tailwind hay vào bộ .m-* của luồng
     *     màn chạm là có một bên bày sai.
     *   • Nó chạy TRƯỚC khi shop kịp thấy màn bán hàng. Thứ chặn đường vào phần
     *     mềm thì không nên phụ thuộc vào việc Alpine đã dựng xong hay chưa.
     *
     * z-index 3400 — ngay DƯỚI màn chờ (#pos-startup-splash z-index 3500), nên
     * nó lộ ra đúng lúc màn chờ tan chứ không chồng lên màn chờ.
     */
    public static function render()
    {
        if (!self::should_ask()) {
            return;
        }

        $action = home_url('pos');
        $nonce  = wp_create_nonce(self::ARG);
?>
<div class="tgs-uxq" role="dialog" aria-modal="true" aria-labelledby="tgs-uxq-title">
    <form class="tgs-uxq__box" method="get" action="<?php echo esc_url($action); ?>">
        <input type="hidden" name="_wpnonce" value="<?php echo esc_attr($nonce); ?>">

        <div class="tgs-uxq__head">
            <h2 class="tgs-uxq__title" id="tgs-uxq-title">Cửa hàng muốn màn bán hàng bày kiểu nào?</h2>
            <p class="tgs-uxq__sub">
                Chọn một lần cho cả cửa hàng — mọi máy quầy của shop sẽ bày giống nhau.
            </p>
        </div>

        <div class="tgs-uxq__opts">
            <?php
            /*
             * Hai thẻ <label> bọc trọn ô chọn: bấm vào bất cứ đâu trong thẻ là
             * chọn. Không dùng JS để làm việc đó — <label> đã làm sẵn từ đời
             * HTML đầu tiên.
             *
             * `required` trên cả hai ô: không ô nào được tích sẵn. Tích sẵn một
             * cái là gợi ý sai — không có phương án nào đúng cho mọi shop, mà
             * người vội thì bấm Đồng ý luôn.
             */
            ?>
            <label class="tgs-uxq__opt">
                <input type="radio" name="<?php echo esc_attr(self::ARG); ?>"
                    value="<?php echo esc_attr(self::CHOICE_SIMPLE); ?>" required>

                <span class="tgs-uxq__card">
                    <span class="tgs-uxq__badge">Mới</span>

                    <?php
                    /*
                     * Ảnh mẫu vẽ bằng CHÍNH CSS, không nhúng file ảnh.
                     *
                     * Ảnh chụp màn thì cứ mỗi lần sửa giao diện là ảnh nói dối,
                     * mà không ai nhớ thay. Mấy khối màu này chỉ nói đúng cái
                     * cần nói — bên trái là giỏ, bên phải là ô hàng có ảnh — và
                     * chúng không bao giờ lỗi thời.
                     */
                    ?>
                    <span class="tgs-uxq__shot tgs-uxq__shot--simple" aria-hidden="true">
                        <span class="tgs-uxq__pane tgs-uxq__pane--cart">
                            <i></i><i></i><i></i>
                            <b></b>
                        </span>
                        <span class="tgs-uxq__pane tgs-uxq__pane--grid">
                            <u></u><u></u><u></u><u></u>
                            <u></u><u></u><u></u><u></u>
                        </span>
                    </span>

                    <span class="tgs-uxq__name">Đơn giản</span>
                    <span class="tgs-uxq__desc">
                        Hàng bày thành ô có ảnh, giỏ nằm gọn một cột. Ít cột, chữ to,
                        bấm một cái là vào giỏ. Nhân viên mới nhìn là bán được.
                    </span>
                </span>
            </label>

            <label class="tgs-uxq__opt">
                <input type="radio" name="<?php echo esc_attr(self::ARG); ?>"
                    value="<?php echo esc_attr(self::CHOICE_DETAIL); ?>" required>

                <span class="tgs-uxq__card">
                    <span class="tgs-uxq__badge tgs-uxq__badge--now">Đang dùng</span>

                    <span class="tgs-uxq__shot tgs-uxq__shot--detail" aria-hidden="true">
                        <span class="tgs-uxq__bar"><i></i><i></i><i></i><i></i><i></i></span>
                        <span class="tgs-uxq__tbl">
                            <span class="tgs-uxq__thead"><i></i><i></i><i></i><i></i><i></i><i></i><i></i></span>
                            <span class="tgs-uxq__trow"><i></i><i></i><i></i><i></i><i></i><i></i><i></i></span>
                            <span class="tgs-uxq__trow"><i></i><i></i><i></i><i></i><i></i><i></i><i></i></span>
                            <span class="tgs-uxq__trow"><i></i><i></i><i></i><i></i><i></i><i></i><i></i></span>
                        </span>
                        <span class="tgs-uxq__foot"><i></i><i></i><b></b></span>
                    </span>

                    <span class="tgs-uxq__name">Nhiều thông tin</span>
                    <span class="tgs-uxq__desc">
                        Bảng nhiều cột như phần mềm cũ: ĐVT, thuế suất, CK(%), CK(VNĐ),
                        HSD, ghi chú đều hở ra ngay trên màn, sửa thẳng tại ô.
                    </span>
                </span>
            </label>
        </div>

        <p class="tgs-uxq__note">
            <strong>Đổi lại lúc nào cũng được.</strong>
            Vào menu <strong>Thiết lập</strong> trên màn bán hàng, bấm
            <strong>“Chế độ bán hàng có hình ảnh”</strong> để bật, hoặc
            <strong>“Tắt chế độ bán hàng có hình ảnh”</strong> để quay về bảng nhiều cột.
        </p>

        <div class="tgs-uxq__act">
            <button type="submit" class="tgs-uxq__btn">Đồng ý</button>
        </div>
    </form>
</div>

<style>
/* ═══════════════════════════════════════════════════════════════════════════
   HỘP HỎI CÁCH BÀY MÀN BÁN HÀNG
   ───────────────────────────────────────────────────────────────────────────
   Mọi selector đều bắt đầu bằng .tgs-uxq — hộp này in ở gốc trang, cạnh hai bộ
   CSS lớn (Tailwind và bộ .m-* của luồng màn chạm). Một tên class trùng là đủ
   để nó bày sai trên một trong hai giao diện.
   ═══════════════════════════════════════════════════════════════════════════ */
.tgs-uxq {
    position: fixed;
    inset: 0;
    z-index: 3400;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(15, 23, 42, .62);
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif;
    overflow-y: auto;
}

.tgs-uxq__box {
    width: 100%;
    max-width: 880px;
    margin: auto;
    padding: 22px 24px 20px;
    border-radius: 16px;
    background: #fff;
    box-shadow: 0 24px 60px rgba(15, 23, 42, .35);
}

.tgs-uxq__title {
    margin: 0;
    font-size: 21px;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.3;
}
.tgs-uxq__sub {
    margin: 6px 0 0;
    font-size: 13px;
    color: #64748b;
    line-height: 1.5;
}

.tgs-uxq__opts {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
    margin: 18px 0 0;
}
/* Khổ hẹp (máy bàn màn nhỏ, hoặc cửa sổ bị thu lại) thì xếp dọc chứ đừng bóp
   hai ô lại — ảnh mẫu bóp nhỏ là mất đúng thứ nó sinh ra để nói. */
@media (max-width: 720px) {
    .tgs-uxq__opts { grid-template-columns: 1fr; }
}

/* Ô chọn: bấm vào đâu trong thẻ cũng được, nên bỏ hẳn cái nút tròn đi */
.tgs-uxq__opt { display: block; cursor: pointer; }
.tgs-uxq__opt > input {
    position: absolute;
    opacity: 0;
    width: 0; height: 0;
    pointer-events: none;
}

.tgs-uxq__card {
    position: relative;
    display: block;
    height: 100%;
    padding: 14px;
    border: 2px solid #e2e8f0;
    border-radius: 12px;
    background: #fff;
    transition: border-color .15s ease, box-shadow .15s ease, background .15s ease;
}
.tgs-uxq__opt:hover .tgs-uxq__card { border-color: #94a3b8; }
/*
 * Trạng thái ĐANG CHỌN vẽ bằng :checked, không cần JS.
 *
 * Viền dày + nền xanh nhạt + quầng sáng: phải nhìn ra từ xa là đang chọn cái
 * nào, vì người bấm Đồng ý thường không nhìn lại lần nữa.
 */
.tgs-uxq__opt > input:checked + .tgs-uxq__card {
    border-color: #2563eb;
    background: #f5f9ff;
    box-shadow: 0 0 0 4px rgba(37, 99, 235, .14);
}
/* Bàn phím Tab tới đâu phải thấy tới đó — form này bấm được bằng phím */
.tgs-uxq__opt > input:focus-visible + .tgs-uxq__card {
    border-color: #2563eb;
    box-shadow: 0 0 0 4px rgba(37, 99, 235, .24);
}

.tgs-uxq__badge {
    position: absolute;
    top: 10px; right: 10px;
    padding: 2px 9px;
    border-radius: 999px;
    background: #dbeafe;
    color: #1d4ed8;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: .02em;
}
.tgs-uxq__badge--now { background: #f1f5f9; color: #475569; }

.tgs-uxq__name {
    display: block;
    margin-top: 12px;
    font-size: 16px;
    font-weight: 800;
    color: #0f172a;
}
.tgs-uxq__desc {
    display: block;
    margin-top: 4px;
    font-size: 12.5px;
    line-height: 1.55;
    color: #475569;
}

/* ── Ảnh mẫu vẽ bằng CSS ──────────────────────────────────────────────── */
.tgs-uxq__shot {
    display: flex;
    gap: 6px;
    height: 132px;
    padding: 7px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #f8fafc;
    overflow: hidden;
}
.tgs-uxq__shot i,
.tgs-uxq__shot u,
.tgs-uxq__shot b { display: block; }

/* Mẫu ĐƠN GIẢN: giỏ một cột bên trái, lưới ô hàng có ảnh bên phải */
.tgs-uxq__pane--cart {
    flex: 0 0 34%;
    display: flex;
    flex-direction: column;
    gap: 5px;
    padding: 5px;
    border-radius: 5px;
    background: #fff;
    border: 1px solid #e2e8f0;
}
.tgs-uxq__pane--cart i {
    height: 13px;
    border-radius: 3px;
    background: #e8edf5;
}
.tgs-uxq__pane--cart b {
    margin-top: auto;
    height: 18px;
    border-radius: 4px;
    background: #2563eb;
}
.tgs-uxq__pane--grid {
    flex: 1 1 auto;
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 5px;
}
.tgs-uxq__pane--grid u {
    border-radius: 4px;
    border: 1px solid #e2e8f0;
    background: #fff;
    /* Vệt màu ở nửa trên = chỗ đặt ảnh hàng. Đây là điểm khác nhau lớn nhất
       giữa hai giao diện, nên nó phải nhìn thấy được ở cỡ 130px. */
    background-image: linear-gradient(#c7dbfb 0 58%, #fff 58% 100%);
}

/* Mẫu NHIỀU THÔNG TIN: thanh công cụ, bảng nhiều cột, dải tiền ở đáy */
.tgs-uxq__shot--detail { flex-direction: column; gap: 5px; }
.tgs-uxq__bar { display: flex; gap: 4px; }
.tgs-uxq__bar i {
    flex: 1 1 0;
    height: 13px;
    border-radius: 3px;
    background: #e8edf5;
}
.tgs-uxq__tbl {
    flex: 1 1 auto;
    display: flex;
    flex-direction: column;
    gap: 3px;
    padding: 4px;
    border-radius: 5px;
    background: #fff;
    border: 1px solid #e2e8f0;
}
.tgs-uxq__thead,
.tgs-uxq__trow { display: flex; gap: 3px; }
.tgs-uxq__thead i {
    flex: 1 1 0;
    height: 9px;
    border-radius: 2px;
    background: #cbd5e1;
}
.tgs-uxq__trow i {
    flex: 1 1 0;
    height: 8px;
    border-radius: 2px;
    background: #eef2f7;
}
.tgs-uxq__foot { display: flex; align-items: center; gap: 5px; }
.tgs-uxq__foot i {
    flex: 1 1 0;
    height: 14px;
    border-radius: 3px;
    background: #e8edf5;
}
.tgs-uxq__foot b {
    flex: 0 0 30%;
    height: 16px;
    border-radius: 3px;
    background: #2563eb;
}

/* ── Lời nhắc đổi lại + nút chốt ──────────────────────────────────────── */
.tgs-uxq__note {
    margin: 16px 0 0;
    padding: 10px 12px;
    border-radius: 8px;
    background: #fffbeb;
    border: 1px solid #fde68a;
    font-size: 12.5px;
    line-height: 1.6;
    color: #713f12;
}

.tgs-uxq__act {
    margin-top: 14px;
    display: flex;
    justify-content: flex-end;
}
.tgs-uxq__btn {
    min-width: 180px;
    min-height: 46px;
    padding: 0 22px;
    border: 0;
    border-radius: 10px;
    background: #2563eb;
    color: #fff;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
}
.tgs-uxq__btn:hover { background: #1d4ed8; }
</style>
<?php
    }
}
