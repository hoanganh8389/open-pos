<?php
/**
 * Class TGS_POS_Schema_Guard
 *
 * TỰ VÁ CỘT THIẾU cho các bảng THEO-SITE mà tgs_pos / tgs-bc-tk đọc.
 *
 * ── VÌ SAO CẦN ────────────────────────────────────────────────────────────
 * Schema gốc + migration đặt ở tgs_shop_management, và chỉ chạy khi QUẢN TRỊ
 * vào wp-admin của shop đó (admin_init → TGS_Shop_Database::maybe_auto_upgrade).
 * Shop nào chỉ có NVBH vào /pos/ thì migration KHÔNG BAO GIỜ chạy → thiếu cột
 * (vd `local_ledger_person_tax_code`) và những màn đọc cột đó (báo cáo VAT ở
 * tgs-bc-tk) vỡ query, phải đi active/ghé wp-admin từng shop.
 *
 * Lớp này chạy trên `init` (gồm cả front-end POS): so version lưu THEO BLOG,
 * khớp thì thoát ngay (1 lần đọc option đã autoload). Lệch thì quét danh sách
 * cột bắt buộc, cột nào chưa có thì `ALTER … ADD COLUMN` — CHỈ THÊM, không bao
 * giờ sửa/xoá — rồi ghi version.
 *
 * ── THÊM CỘT MỚI ──────────────────────────────────────────────────────────
 * 1. Bên tgs_shop_management: viết migration + thêm cột vào CREATE TABLE trong
 *    database/class-tgs-database.php (cho dễ nhìn).
 * 2. Bên đây: thêm dòng vào self::columns() với DDL Y HỆT migration + tăng
 *    self::SCHEMA_VER.
 *
 * NGUYÊN TẮC AN TOÀN: mọi lỗi đều nuốt, không bao giờ để việc vá cột làm hỏng
 * request của NVBH. Bảng chưa tồn tại thì bỏ qua, không tự tạo.
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Schema_Guard
{
    /** Đổi số này mỗi lần thêm/bớt cột trong self::columns(). */
    const SCHEMA_VER = '2026_08_29_01';

    /** Option lưu THEO BLOG (get_option, không phải get_site_option). */
    const OPTION_VER = 'tgs_pos_schema_guard_ver';

    /**
     * [ đuôi bảng (không prefix) => [ tên cột => phần DDL sau tên cột ] ]
     *
     * DDL phải TRÙNG với migration tương ứng bên tgs_shop_management:
     *   - local_ledger_person_tax_code:
     *       2026_06_08_000100_add_tax_code_to_local_ledger_person.php
     *   - local_ledger_person_baby_birthdate:
     *       2026_04_24_000100_add_baby_birthdate_to_local_ledger_person.php
     */
    private static function columns()
    {
        return array(
            'local_ledger_person' => array(
                'local_ledger_person_tax_code'       => 'VARCHAR(50) NULL AFTER local_ledger_person_email',
                'local_ledger_person_baby_birthdate' => 'DATE NULL AFTER local_ledger_person_address',
            ),
        );
    }

    public static function init()
    {
        // `init` chạy trên MỌI request của blog hiện tại (front-end POS, admin,
        // admin-ajax) — đúng lúc "có người truy cập shop".
        add_action('init', array(__CLASS__, 'maybe_run'), 5);
        add_action('admin_init', array(__CLASS__, 'maybe_run'), 5);
    }

    public static function maybe_run()
    {
        // Khớp version rồi → không làm gì (option này autoload nên không tốn query).
        if (get_option(self::OPTION_VER) === self::SCHEMA_VER) {
            return;
        }

        // Nhiều request song song không cùng chạy ALTER.
        if (get_transient('tgs_pos_schema_guard_lock')) {
            return;
        }
        set_transient('tgs_pos_schema_guard_lock', 1, 2 * MINUTE_IN_SECONDS);

        try {
            self::apply();
            update_option(self::OPTION_VER, self::SCHEMA_VER);
        } catch (\Throwable $e) {
            // Nuốt: lần request sau thử lại. Không để hỏng POS.
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('[TGS_POS_Schema_Guard] ' . $e->getMessage());
            }
        }

        delete_transient('tgs_pos_schema_guard_lock');
    }

    private static function apply()
    {
        global $wpdb;

        foreach (self::columns() as $suffix => $cols) {
            $table = $wpdb->prefix . $suffix;

            // Shop chưa cài tgs_shop_management (chưa có bảng) → bỏ qua, KHÔNG tạo.
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
                continue;
            }

            foreach ($cols as $col => $ddl) {
                $has = $wpdb->get_var($wpdb->prepare(
                    "SHOW COLUMNS FROM `{$table}` LIKE %s",
                    $col
                ));
                if ($has === $col) {
                    continue;
                }
                // Chỉ THÊM cột — an toàn tuyệt đối. $table/$col/$ddl đều là hằng
                // nội bộ, không phải input người dùng.
                $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `{$col}` {$ddl}");
            }
        }
    }
}
