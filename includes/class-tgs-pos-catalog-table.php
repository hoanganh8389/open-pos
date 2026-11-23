<?php
/**
 * BẢNG DANH MỤC THEO BLOG CHO POS (SW1-8 — open-pos-backend PHASE-001 doc 06; P001-1, P001-CACHE; ADR-OKT-1 D002-7).
 *
 * 1. Dự phòng `tgs_catalog_table($kind, $blog_id)`: hàm thật ở tsm (open-pos-backend). tsm tắt / bản cũ chưa có hàm → POS vẫn chạy,
 *    trả đúng bảng mạng như trước (`{base_prefix}global_*`) — không fatal. Khai ở `plugins_loaded` (sau khi mọi plugin đã nạp) vì
 *    tgs_pos nạp TRƯỚC tsm theo thứ tự chữ cái: khai sớm sẽ giành tên hàm của tsm.
 * 2. Huỷ đệm khi danh mục của blog đổi (`tgs_catalog_changed` do tsm phát sau mỗi lần ghi): đệm giá trong request, nhóm đệm
 *    `global.price` / `global.pricing`, danh sách hàng của màn bán `tgs_pos_all_products_v9_<blog>_<policy>`.
 *    Đệm tìm kiếm `tgs_pos_search_rows_v2_*` khoá bằng md5 điều kiện — không liệt kê được, tự hết sau 60 giây như cũ.
 *    Bật / tắt cờ `tgs_catalog_store` (`tgs_catalog_store_changed`) huỷ đệm y như vậy.
 *
 * Không đổi cách bán, cách tính, câu truy vấn (I-0).
 *
 * @package tgs_pos
 */
// [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] SW1-8 — tgs_catalog_table dự phòng + huỷ đệm theo tgs_catalog_changed.

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TGS_POS_Catalog_Table')) {
    final class TGS_POS_Catalog_Table
    {
        /** loại → bảng mạng (cùng bảng tsm trả khi cờ global). */
        const NETWORK = [
            'product'         => 'global_product_name',
            'cat'             => 'global_product_cat',
            'price_list'      => 'global_htsoft_price_list',
            'price_list_blog' => 'global_htsoft_price_list_blog',
            'price'           => 'global_htsoft_stock_convert',
            'unit'            => 'global_htsoft_unit_base',
        ];

        public static function init()
        {
            add_action('plugins_loaded', [__CLASS__, 'define_fallback'], 0);
            add_action('tgs_catalog_changed', [__CLASS__, 'on_catalog_changed'], 10, 3);
            // Bật / tắt cờ tgs_catalog_store: đổi hẳn bảng đọc → huỷ đệm như khi danh mục đổi.
            add_action('tgs_catalog_store_changed', [__CLASS__, 'on_catalog_changed'], 10, 1);
        }

        public static function define_fallback()
        {
            if (!function_exists('tgs_catalog_table')) {
                require_once __DIR__ . '/tgs-catalog-table-fallback.php';
            }
        }

        /** Bảng mạng của loại (dùng cho hàm dự phòng). */
        public static function network($kind)
        {
            global $wpdb;
            if (!isset(self::NETWORK[$kind])) {
                throw new InvalidArgumentException('tgs_catalog_table: loại không có — ' . $kind);
            }
            return $wpdb->base_prefix . self::NETWORK[$kind];
        }

        /** @param int $blog_id @param string $kind product | cat | price | unit | tax … @param int[] $ids */
        public static function on_catalog_changed($blog_id, $kind = '', $ids = [])
        {
            $blog_id = (int) $blog_id;
            if (class_exists('TGS_POS_Price_List') && method_exists('TGS_POS_Price_List', 'flush_cache')) {
                TGS_POS_Price_List::flush_cache();
            }
            if (class_exists('TGS_POS_Cache')) {
                TGS_POS_Cache::invalidate('global.price', ['blog_id' => $blog_id]);
                TGS_POS_Cache::invalidate('global.pricing', ['blog_id' => $blog_id]);
            }
            if ($blog_id > 0) {
                wp_cache_delete(self::list_cache_key($blog_id), 'tgs_pos');
            }
        }

        /** Khoá đệm danh sách hàng của màn bán — đúng công thức ở TGS_POS_Global_Products::get_all_products_for_search. */
        public static function list_cache_key($blog_id)
        {
            $switched = $blog_id !== (int) get_current_blog_id();
            if ($switched) {
                TGS_POS_Site::switch_to($blog_id);
            }
            $policy_key = class_exists('TGS_POS_Material_Policy') && method_exists('TGS_POS_Material_Policy', 'get_effective_settings_cache_key')
                ? TGS_POS_Material_Policy::get_effective_settings_cache_key()
                : 'default';
            if ($switched) {
                TGS_POS_Site::restore();
            }
            return 'tgs_pos_all_products_v9_' . (int) $blog_id . '_' . $policy_key;
        }
    }
    TGS_POS_Catalog_Table::init();
}
