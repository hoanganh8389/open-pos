<?php

/**
 * TGS_POS_Data_Migration — Tự vá dữ liệu cũ, MỖI SITE CHẠY ĐÚNG MỘT LẦN.
 *
 * ── DÙNG ĐỂ LÀM GÌ ──────────────────────────────────────────────────────────
 *
 * Có những lỗi mà sửa code chỉ chặn được dòng MỚI, còn dòng CŨ vẫn sai nằm đó.
 * Hệ thống 650 shop, mỗi shop một site, không ai đi chạy tay 650 lần được.
 * Nên: up code lên, chị bán hàng mở trang POS là dữ liệu site đó tự được vá,
 * lần vào sau chỉ đọc một con số phiên bản rồi bỏ qua.
 *
 * ── NGUYÊN TẮC AN TOÀN ──────────────────────────────────────────────────────
 *
 *   • Chỉ chạm ĐÚNG những dòng mang dấu hiệu của lỗi, không quét đại trà
 *   • Mọi lỗi đều CHO QUA — vá dữ liệu hỏng không được phép làm shop mất buổi bán
 *   • Có KHOÁ để hai người mở trang cùng lúc không chạy chồng nhau
 *   • Ghi lại số dòng đã sửa vào option để còn đối chiếu sau
 *
 * ── THÊM BƯỚC MỚI ───────────────────────────────────────────────────────────
 *
 *   1. Viết một hàm `step_N_...()` trả về số dòng đã sửa
 *   2. Khai vào self::steps()
 *   3. Tăng self::VERSION lên đúng số N lớn nhất
 *
 * Site đã chạy tới bước cũ sẽ chỉ chạy phần còn thiếu, không làm lại từ đầu.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Data_Migration
{
    /** Phiên bản dữ liệu mong muốn. Bằng số thứ tự bước cuối cùng. */
    const VERSION = 1;

    /** Phiên bản dữ liệu site đang có. */
    const OPTION_VERSION = 'tgs_pos_data_version';

    /** Nhật ký lần chạy gần nhất — để đối chiếu chứ không dùng vào logic. */
    const OPTION_LOG = 'tgs_pos_data_migration_log';

    /** Khoá chống hai request chạy chồng nhau. */
    const OPTION_LOCK = 'tgs_pos_data_migration_lock';

    /** Khoá cũ hơn ngần này giây coi như của request đã chết, được phép cướp. */
    const LOCK_TTL = 300;

    public static function init()
    {
        /*
         * Trang POS chạy ở front-end nên template_redirect là chỗ chắc chắn
         * đi qua. Thêm admin_init để quản trị vào wp-admin cũng vá được, phòng
         * khi shop chưa kịp mở POS.
         *
         * Cả hai chỉ tốn một lần đọc option khi dữ liệu đã mới.
         */
        add_action('template_redirect', array(__CLASS__, 'maybe_run'), 1);
        add_action('admin_init', array(__CLASS__, 'maybe_run'), 1);
    }

    /**
     * Danh sách bước theo thứ tự. Khoá là số phiên bản bước đó đạt tới.
     */
    private static function steps()
    {
        return array(
            1 => 'step_1_gia_dong_hoan_ve_truoc_thue',
        );
    }

    public static function maybe_run()
    {
        // Đường về sớm của mọi request bình thường: một lần đọc option.
        if ((int) get_option(self::OPTION_VERSION, 0) >= self::VERSION) {
            return;
        }

        if (!self::acquire_lock()) {
            return;
        }

        $done = array();

        try {
            $current = (int) get_option(self::OPTION_VERSION, 0);

            foreach (self::steps() as $version => $method) {
                if ($version <= $current) {
                    continue;
                }

                $rows = (int) call_user_func(array(__CLASS__, $method));
                $done[$method] = $rows;

                // Ghi nhận từng bước một. Bước 3 chết thì bước 1-2 vẫn được
                // tính là xong, lần sau không chạy lại.
                update_option(self::OPTION_VERSION, $version, false);
                $current = $version;
            }

            update_option(self::OPTION_LOG, array(
                'time'    => current_time('mysql'),
                'version' => $current,
                'rows'    => $done,
            ), false);
        } catch (Exception $e) {
            /*
             * Vá dữ liệu hỏng KHÔNG được làm sập trang bán hàng. Ghi log rồi
             * thôi; phiên bản chưa được nâng nên lần vào sau sẽ thử lại.
             */
            error_log('[TGS POS] Vá dữ liệu lỗi: ' . $e->getMessage());
        }

        self::release_lock();
    }

    /* =================================================================
     * Các bước
     * ============================================================== */

    /**
     * BƯỚC 1 — Nắn cột `price` của dòng hoàn về giá TRƯỚC thuế.
     *
     * Phiếu hoàn POS trước đây ghi `price` là giá SAU thuế, trong khi mọi loại
     * phiếu khác ghi trước thuế. Hậu quả: mọi truy vấn `quantity * price` —
     * giá trị tồn kho, báo cáo hàng bán trả lại — thổi phần hoàn lên đúng bằng
     * tiền thuế.
     *
     * Giá trước thuế đúng đã nằm sẵn ở `price_after_discount` (dòng hoàn không
     * mang chiết khấu riêng), nên chỉ cần chép sang.
     *
     * ⚠️ Điều kiện cuối là thứ giữ an toàn cho lệnh này: chỉ nắn dòng nào có
     * `price` lệch `price_after_discount` ĐÚNG BẰNG phần thuế. Dòng lệch vì lý
     * do khác — dữ liệu tay, nhập từ phần mềm cũ — được giữ nguyên.
     */
    private static function step_1_gia_dong_hoan_ve_truoc_thue()
    {
        global $wpdb;

        $table = $wpdb->prefix . 'local_ledger_item';
        if (!self::table_exists($table)) {
            return 0;
        }

        /* Sai số 2đ: giá lưu 3 số lẻ, nhân lên rồi làm tròn có thể lệch 1-2đ. */
        $rows = $wpdb->query(
            "UPDATE {$table}
                SET price = local_ledger_item_price_after_discount
              WHERE local_ledger_item_type = 3
                AND local_ledger_item_price_after_discount > 0
                AND price > local_ledger_item_price_after_discount
                AND COALESCE(local_ledger_item_tax_percent, 0) > 0
                AND ABS(
                        price
                        - local_ledger_item_price_after_discount
                          * (1 + COALESCE(local_ledger_item_tax_percent, 0) / 100)
                    ) <= 2"
        );

        return $rows === false ? 0 : (int) $rows;
    }

    /* =================================================================
     * Hạ tầng
     * ============================================================== */

    private static function table_exists($table)
    {
        global $wpdb;

        return (string) $wpdb->get_var(
            $wpdb->prepare('SHOW TABLES LIKE %s', $table)
        ) === $table;
    }

    /**
     * Lấy khoá. add_option trả về false khi option đã có nên hai request vào
     * cùng lúc chỉ một request thắng.
     */
    private static function acquire_lock()
    {
        if (add_option(self::OPTION_LOCK, time(), '', 'no')) {
            return true;
        }

        // Khoá quá cũ = request giữ nó đã chết giữa chừng. Cướp lại, nếu không
        // site đó kẹt vĩnh viễn không bao giờ vá được.
        $since = (int) get_option(self::OPTION_LOCK, 0);
        if ($since > 0 && (time() - $since) > self::LOCK_TTL) {
            update_option(self::OPTION_LOCK, time(), false);
            return true;
        }

        return false;
    }

    private static function release_lock()
    {
        delete_option(self::OPTION_LOCK);
    }
}
