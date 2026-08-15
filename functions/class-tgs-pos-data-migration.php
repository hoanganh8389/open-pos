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
    const VERSION = 5;

    /** Danh sách dòng đáng ngờ mà máy KHÔNG được tự quyết — người xem. */
    const OPTION_CANH_BAO = 'tgs_pos_data_canh_bao';

    /** Lần quét lại gần nhất (unix time). */
    const OPTION_QUET_LAI = 'tgs_pos_data_quet_lai';

    /**
     * Khoảng cách giữa hai lần quét lại.
     *
     * Chạy đúng một lần rồi thôi là KHÔNG ĐỦ: dữ liệu cũ vẫn chảy vào sau đó —
     * kéo DB từ server về, khôi phục bản sao lưu, đồng bộ từ phần mềm cũ. Đã
     * gặp thật: site chạy vá xong ở phiên bản 4, hôm sau nạp thêm dữ liệu thật
     * và một dòng hoàn sai lại nằm im trong bảng.
     *
     * Nên: bình thường mỗi lần vào trang chỉ tốn hai lần đọc option; mỗi ngày
     * một lần thì quét lại toàn bộ. Các bước đều idempotent nên quét lại vô hại.
     */
    const QUET_LAI_MOI = DAY_IN_SECONDS;

    /**
     * Chênh lệch tiền coi như bằng nhau.
     *
     * Giá lưu 3 số lẻ, nhân lên rồi làm tròn có thể lệch 1-2đ mà không phải lỗi.
     * Ngưỡng này giữ cho migration chỉ đụng vào cái SAI THẬT.
     */
    const EPSILON = 2;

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
            2 => 'step_2_tach_lai_gia_va_thue_bi_lech',
            3 => 'step_3_bu_tien_thue_con_thieu',
            4 => 'step_4_soi_chiet_khau_dang_ngo',
            5 => 'step_5_dong_hang_phieu_nhan_noi_bo_bi_nguoc_chieu',
        );
    }

    public static function maybe_run()
    {
        $version_con_thieu = (int) get_option(self::OPTION_VERSION, 0) < self::VERSION;
        $den_han_quet_lai  = (time() - (int) get_option(self::OPTION_QUET_LAI, 0)) > self::QUET_LAI_MOI;

        // Đường về sớm của gần như mọi request: hai lần đọc option rồi thôi.
        if (!$version_con_thieu && !$den_han_quet_lai) {
            return;
        }

        if (!self::acquire_lock()) {
            return;
        }

        $done = array();

        try {
            $current = (int) get_option(self::OPTION_VERSION, 0);

            foreach (self::steps() as $version => $method) {
                /*
                 * Bước đã chạy rồi vẫn chạy lại khi tới hạn quét: dữ liệu cũ có
                 * thể mới chảy vào sau lần vá trước (kéo DB, khôi phục sao lưu).
                 * Mọi bước đều idempotent nên chạy lại không hỏng gì.
                 */
                if ($version <= $current && !$den_han_quet_lai) {
                    continue;
                }

                $rows = (int) call_user_func(array(__CLASS__, $method));
                if ($rows > 0 || $version > $current) {
                    $done[$method] = $rows;
                }

                // Ghi nhận từng bước một. Bước 3 chết thì bước 1-2 vẫn được
                // tính là xong, lần sau không chạy lại.
                if ($version > $current) {
                    update_option(self::OPTION_VERSION, $version, false);
                    $current = $version;
                }
            }

            update_option(self::OPTION_QUET_LAI, time(), false);

            /* Lần quét không sửa gì thì đừng ghi đè nhật ký của lần vá thật. */
            if (!empty($done)) {
                update_option(self::OPTION_LOG, array(
                    'time'    => current_time('mysql'),
                    'version' => $current,
                    'rows'    => $done,
                ), false);
            }
        } catch (Throwable $e) {
            /*
             * Vá dữ liệu hỏng KHÔNG được làm sập trang bán hàng. Ghi log rồi
             * thôi; phiên bản chưa được nâng nên lần vào sau sẽ thử lại.
             *
             * Bắt Throwable chứ không phải Exception: lỗi lập trình trong một
             * bước (gọi nhầm hàm, sai kiểu) ném ra Error, mà Error KHÔNG phải
             * là Exception — bắt hụt là trắng màn hình đúng lúc shop đang bán.
             */
            error_log('[TGS POS] Vá dữ liệu lỗi: ' . $e->getMessage());
        } finally {
            /*
             * finally chứ không phải đặt sau catch: chết kiểu gì cũng phải nhả
             * khoá, không thì site đó bị chặn vá cho tới khi khoá hết hạn.
             */
            self::release_lock();
        }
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

    /**
     * BƯỚC 2 — Tách lại đơn giá và tiền thuế cho dòng bị lưu sai tỉ lệ.
     *
     * Lỗi có thật: POS bán 980.000 (thuế 8%) nhưng giá trong DB còn cũ là
     * 760.000. Lúc lưu, phần tiền hàng bị kẹp theo giá cũ còn tiền thuế nuốt
     * trọn phần chênh:
     *
     *     đã lưu : 2 × 351.852  +  thuế 276.296  = 980.000  ← tổng ĐÚNG
     *     phải là: 2 × 453.703,7 +  thuế  72.592,6 = 980.000
     *
     * Tổng tiền đúng nên không ai thấy, cho tới khi mở lại đơn thì bill dựng
     * ra 760.000 — lệch hẳn tổng của chính hoá đơn đó. Tệ hơn: **số thuế sai
     * đã đi vào dữ liệu kê khai**.
     *
     * SỐ NEO là THÀNH TIỀN (`quantity × price + tiền thuế`) — đó là tiền khách
     * đã thật sự trả, đã đối chiếu khớp `local_ledger_total_amount` của phiếu.
     * Migration giữ nguyên số đó và chỉ chia lại cho đúng tỉ lệ thuế.
     *
     * Chỉ đụng dòng KHÔNG CÓ chiết khấu: có CK thì bài toán còn ẩn số thứ hai,
     * không suy ngược ra được, phải để người xem.
     *
     * ⚠️ PHẢI CHẠY SAU BƯỚC 1. Dòng hoàn chưa được nắn `price` về trước thuế
     * cũng lọt vào điều kiện của bước này, và bước này sẽ chia lại theo một số
     * neo đã sai. Các bước luôn chạy theo thứ tự tăng dần nên đúng, nhưng đừng
     * đảo chỗ.
     */
    private static function step_2_tach_lai_gia_va_thue_bi_lech()
    {
        global $wpdb;

        $table = $wpdb->prefix . 'local_ledger_item';
        if (!self::table_exists($table)) {
            return 0;
        }

        $eps = (float) self::EPSILON;

        /*
         * Bảng dẫn xuất `goc` chụp lại giá trị TRƯỚC khi sửa. Không có nó thì
         * cột thứ hai sẽ tính trên cột thứ nhất vừa bị đổi — sai lặng lẽ.
         */
        $rows = $wpdb->query(
            "UPDATE {$table} li
               JOIN (
                    SELECT local_ledger_item_id AS id,
                           quantity AS qty,
                           local_ledger_item_tax_percent AS tp,
                           quantity * price
                             + COALESCE(local_ledger_item_tax_amount, 0) AS thanh_tien
                      FROM {$table}
                     WHERE local_ledger_item_type IN (1, 2, 3)
                       AND quantity > 0
                       AND COALESCE(local_ledger_item_tax_percent, 0) > 0
                       AND COALESCE(local_ledger_item_discount_amount, 0) = 0
                       AND ABS(
                               COALESCE(local_ledger_item_tax_amount, 0)
                               - quantity * price
                                 * local_ledger_item_tax_percent / 100
                           ) > {$eps}
               ) goc ON goc.id = li.local_ledger_item_id
                SET li.price = ROUND(goc.thanh_tien * 100 / (100 + goc.tp) / goc.qty, 3),
                    li.local_ledger_item_tax_amount = ROUND(goc.thanh_tien * goc.tp / (100 + goc.tp), 3),
                    li.local_ledger_item_price_after_discount =
                        ROUND(goc.thanh_tien * 100 / (100 + goc.tp) / goc.qty, 3)"
        );

        return $rows === false ? 0 : (int) $rows;
    }

    /**
     * BƯỚC 3 — Bù tiền thuế cho dòng có khai thuế suất mà bỏ trống tiền thuế.
     *
     * Dòng có `tax_percent` nhưng `tax_amount` rỗng thì mọi báo cáo cộng tiền
     * thuế đều **thiếu**, trong khi nhìn vào dòng vẫn thấy có thuế suất.
     *
     * Tiền thuế suy được từ chính các cột gốc của dòng, đúng công thức (4)
     * trong tài liệu, nên bù lại là an toàn.
     *
     * Bỏ qua dòng tiền hàng bằng 0 — bù vào cũng ra 0, không cần đụng.
     */
    private static function step_3_bu_tien_thue_con_thieu()
    {
        global $wpdb;

        $table = $wpdb->prefix . 'local_ledger_item';
        if (!self::table_exists($table)) {
            return 0;
        }

        $rows = $wpdb->query(
            "UPDATE {$table}
                SET local_ledger_item_tax_amount = ROUND(
                        (quantity * price - COALESCE(local_ledger_item_discount_amount, 0))
                        * local_ledger_item_tax_percent / 100, 3)
              WHERE COALESCE(local_ledger_item_tax_percent, 0) > 0
                AND COALESCE(local_ledger_item_tax_amount, 0) = 0
                AND quantity * price > 0"
        );

        return $rows === false ? 0 : (int) $rows;
    }

    /**
     * BƯỚC 4 — CHỈ SOI, KHÔNG SỬA: dòng ghi chiết khấu theo một đơn vị.
     *
     * Quy ước là `discount_amount` luôn là tiền CẢ DÒNG, trước thuế. Dòng nào
     * ghi theo MỘT ĐƠN VỊ thì tiền hàng sau CK bị tính dư, doanh thu và số gửi
     * cơ quan thuế đều sai.
     *
     * ── VÌ SAO KHÔNG TỰ SỬA ─────────────────────────────────────────────────
     *
     * Sửa CK là làm THAY ĐỔI THÀNH TIỀN của dòng. Muốn sửa cho đúng phải biết
     * khách đã thật sự trả bao nhiêu, mà số đó nằm ở tổng của phiếu — phiếu
     * nhiều dòng thì không chia ngược về từng dòng được. Đoán bừa là làm sai
     * lệch doanh thu của phiếu đã chốt sổ.
     *
     * Nên bước này chỉ ghi danh sách ra option để người phụ trách xem, rồi
     * quyết từng dòng. Nhìn thấy vấn đề vẫn hơn là không biết nó tồn tại.
     *
     * ── DẤU HIỆU ────────────────────────────────────────────────────────────
     *
     * Chỉ nhận ra được khi số lượng > 1: lúc đó tiền cả dòng và tiền một đơn vị
     * mới khác nhau. Dòng số lượng = 1 thì hai cách ghi ra CÙNG MỘT SỐ, không
     * có cách nào phân biệt — và cũng không gây hại, vì hai cách đều đúng.
     *
     * @return int Số dòng đáng ngờ tìm được (không phải số dòng đã sửa)
     */
    private static function step_4_soi_chiet_khau_dang_ngo()
    {
        global $wpdb;

        $table = $wpdb->prefix . 'local_ledger_item';
        if (!self::table_exists($table)) {
            return 0;
        }

        $eps = (float) self::EPSILON;

        /* Giới hạn để một site dữ liệu bẩn nặng không nuốt hết bộ nhớ. */
        $rows = $wpdb->get_col(
            "SELECT local_ledger_item_id
               FROM {$table}
              WHERE quantity > 1
                AND local_ledger_item_price_after_discount > 0
                AND price > local_ledger_item_price_after_discount
                AND ABS(COALESCE(local_ledger_item_discount_amount, 0)
                      - (price - local_ledger_item_price_after_discount)) <= {$eps}
                AND ABS(COALESCE(local_ledger_item_discount_amount, 0)
                      - (price - local_ledger_item_price_after_discount) * quantity) > {$eps}
              LIMIT 500"
        );

        $rows = is_array($rows) ? array_map('intval', $rows) : array();

        if (empty($rows)) {
            // Lần quét sau không còn dòng nào thì xoá luôn danh sách cũ, để
            // không ai đi soi một danh sách đã xử lý xong từ đời nào.
            delete_option(self::OPTION_CANH_BAO);
        } else {
            update_option(self::OPTION_CANH_BAO, array(
                'time'  => current_time('mysql'),
                'viec'  => 'Chiết khấu ghi theo MỘT ĐƠN VỊ thay vì cả dòng — cần người xem',
                'ids'   => $rows,
            ), false);
        }

        return count($rows);
    }

    /**
     * BƯỚC 5 — Dòng hàng của phiếu NHẬN nội bộ bị ghi là dòng XUẤT.
     *
     * ── LỖI ─────────────────────────────────────────────────────────────────
     * Khi nơi xuất duyệt phiếu, hệ thống chép dòng hàng sang shop nhận và chép
     * luôn cột `local_ledger_item_type` = 2 (xuất) của bên gửi. Trong khi tồn
     * kho tính đúng bằng cột này: 1 thì cộng, 2 thì trừ.
     *
     * Hậu quả ở shop nhận: duyệt phiếu nhận xong tồn bị TRỪ thay vì cộng — tức
     * lệch gấp đôi số lượng của phiếu. Code đã vá ở
     * TGS_POS_Internal_Transfer_Service::ensure_destination_receipt(), bước này
     * lo phần dữ liệu đã trót ghi sai.
     *
     * ── CHỈ ĐỘNG ĐÚNG DÒNG MANG DẤU HIỆU LỖI ────────────────────────────────
     * Dòng phải nằm trong phiếu nhập tự động (local_ledger_type = 1) mà phiếu
     * cha là phiếu NHẬN nội bộ (13). Ràng buộc hai tầng cha–con như vậy thì
     * không thể chạm nhầm vào phiếu nhập mua hàng hay phiếu xuất bán.
     */
    private static function step_5_dong_hang_phieu_nhan_noi_bo_bi_nguoc_chieu()
    {
        global $wpdb;

        $item_table   = $wpdb->prefix . 'local_ledger_item';
        $ledger_table = $wpdb->prefix . 'local_ledger';

        if (!self::table_exists($item_table) || !self::table_exists($ledger_table)) {
            return 0;
        }

        $type_import   = defined('TGS_LEDGER_TYPE_TRANSFER_IMPORT') ? (int) TGS_LEDGER_TYPE_TRANSFER_IMPORT : 13;
        $type_purchase = defined('TGS_LEDGER_TYPE_PURCHASE') ? (int) TGS_LEDGER_TYPE_PURCHASE : 1;
        $type_sale     = defined('TGS_LEDGER_TYPE_SALE') ? (int) TGS_LEDGER_TYPE_SALE : 2;

        return (int) $wpdb->query($wpdb->prepare(
            "UPDATE {$item_table} li
               INNER JOIN {$ledger_table} con
                       ON con.local_ledger_id = li.local_ledger_id
                      AND con.local_ledger_type = %d
               INNER JOIN {$ledger_table} cha
                       ON cha.local_ledger_id = con.local_ledger_parent_id
                      AND cha.local_ledger_type = %d
                SET li.local_ledger_item_type = %d,
                    li.updated_at = %s
              WHERE li.local_ledger_item_type = %d
                AND (li.is_deleted = 0 OR li.is_deleted IS NULL)",
            $type_purchase,
            $type_import,
            $type_purchase,
            current_time('mysql'),
            $type_sale
        ));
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
