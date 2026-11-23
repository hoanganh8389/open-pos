<?php
/**
 * ĐƯỜNG LÙI KHI TSM TẮT (P-0 ý 4 — open-setup ADR-OKT-1 §0, LUAT-TOI-THUONG.md của repo này).
 *
 * Luật: tắt tsm (open-pos-backend / tgs_shop_management) thì quầy vẫn bán, đọc bảng mạng như cũ, không lỗi.
 * Mọi lớp của tsm mà POS gọi trên đường bán phải có bản dự phòng ở đây, nạp LƯỜI qua autoloader đăng ký ở `plugins_loaded`
 * (sau khi mọi plugin đã nạp — tgs_pos nạp TRƯỚC tsm theo thứ tự chữ cái, khai sớm sẽ giành tên của tsm). tsm bật thì lớp
 * thật đã có, autoloader không bao giờ chạy. Không khai sẵn lớp: request bật tsm (plugins.php / wp plugin activate) nạp
 * tệp của tsm SAU plugins_loaded — lớp đã khai sẵn sẽ làm tsm lỗi "Cannot declare class" và không bật được.
 *
 * Đã rà (tools: quét lời gọi sang tsm + chạy thử khi tắt tsm, bằng chứng docs/phases/PHASE-001-POS-BANG-THEO-BLOG/evidence):
 *   - TGS_Item_Variant (gửi thuế / Nội bộ): gọi thẳng ở màn bán, chốt đơn, quà, tách khuyến mại, trả hàng → bản dự phòng
 *     includes/tsm-fallback/class-tgs-item-variant.php.
 *   - TGS_Global_Transfer, TGS_Global_Customer_History, TGS_Global_Product_Source…: đã có class_exists / ready() → báo
 *     "cần tsm", không lỗi.
 *   - tgs_catalog_table(): dự phòng ở class-tgs-pos-catalog-table.php (SW1-8a).
 *
 * Không đổi cách bán, cách tính, câu truy vấn của đường bán (I-0).
 *
 * @package tgs_pos
 */
// [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] P-0 ý 4 — tắt tsm thì POS vẫn bán: dự phòng TGS_Item_Variant.

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TGS_POS_Tsm_Fallback')) {
    final class TGS_POS_Tsm_Fallback
    {
        public static function init()
        {
            add_action('plugins_loaded', [__CLASS__, 'register'], 0);
        }

        /** lớp của tsm → tệp dự phòng (trong includes/tsm-fallback/). */
        const CLASSES = [
            'TGS_Item_Variant' => 'class-tgs-item-variant.php',
        ];

        public static function register()
        {
            spl_autoload_register([__CLASS__, 'autoload']);
        }

        /** Chỉ chạy khi mã gọi tới lớp mà tsm chưa khai (tsm tắt). */
        public static function autoload($class)
        {
            if (isset(self::CLASSES[$class])) {
                require_once __DIR__ . '/tsm-fallback/' . self::CLASSES[$class];
            }
        }

        /** true = lớp đang dùng là bản dự phòng của POS (tsm tắt). */
        public static function is_fallback($class)
        {
            if (!class_exists($class)) {
                return false;
            }
            $file = (string) (new ReflectionClass($class))->getFileName();
            return wp_normalize_path(dirname($file)) === wp_normalize_path(__DIR__ . '/tsm-fallback');
        }
    }
}

if (class_exists('TGS_POS_Tsm_Fallback')) {
    TGS_POS_Tsm_Fallback::init();
}
