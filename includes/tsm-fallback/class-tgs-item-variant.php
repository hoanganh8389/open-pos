<?php
/**
 * BẢN DỰ PHÒNG TGS_Item_Variant — chỉ nạp từ TGS_POS_Tsm_Fallback::define_fallbacks() lúc plugins_loaded, khi tsm
 * (tgs_shop_management) KHÔNG chạy. tsm chạy thì dùng lớp thật ở tgs_shop_management/functions/class-tgs-item-variant.php.
 *
 * Chỉ gồm phần POS dùng: sends_tax, is_internal, of, item_id, describe, prime, flush, label. Quy tắc giữ ĐÚNG như lớp thật
 * (tsm docs/ma-hang-so-va-bien-the.md):
 *   - mã chưa có trong danh mục: gửi thuế, biến thể 'normal';
 *   - cột global_product_send_tax = 1 VÀ biến thể khác 'internal' → gửi thuế (Nội bộ luôn không gửi);
 *   - bảng chưa có cột gửi thuế (site chưa chạy migration) → coi như 1;
 *   - bỏ dòng đã xoá (is_deleted).
 * Đọc bảng mặt hàng qua tgs_catalog_table('product') (tsm tắt → bảng mạng như cũ).
 *
 * @package tgs_pos
 */
// [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] P-0 ý 4 — tắt tsm thì POS vẫn bán: dự phòng TGS_Item_Variant.

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TGS_Item_Variant', false)) {
    final class TGS_Item_Variant
    {
        const NORMAL   = 'normal';
        const INTERNAL = 'internal';
        const CLIP     = 'clip';
        const PROGRAM  = 'program';
        const SHARE    = 'share';
        const PROMO    = 'promo';
        const EXPIRY   = 'expiry';
        const LEGACY   = 'legacy';

        const LABELS = [
            self::NORMAL   => 'Thường',
            self::SHARE    => 'Chia giá',
            self::PROMO    => 'Khuyến mại',
            self::PROGRAM  => 'Theo chương trình',
            self::CLIP     => 'Kẹp quà',
            self::EXPIRY   => 'Cận date',
            self::INTERNAL => 'Nội bộ',
            self::LEGACY   => 'Đuôi khác',
        ];

        /** @var array<string, ?array{item_id: ?string, parent_item_id: ?string, variant: string, send_tax: bool}> */
        private static $cache = [];

        public static function of($sku)
        {
            $row = self::row($sku);
            return $row ? $row['variant'] : self::NORMAL;
        }

        public static function is_internal($sku)
        {
            return self::of($sku) === self::INTERNAL;
        }

        /** Có gửi lên thuế không. Mã chưa có trong danh mục: gửi. */
        public static function sends_tax($sku)
        {
            $row = self::row($sku);
            return $row ? $row['send_tax'] : true;
        }

        public static function item_id($sku)
        {
            $row = self::row($sku);
            return $row ? $row['item_id'] : null;
        }

        public static function label($variant)
        {
            return self::LABELS[$variant] ?? (string) $variant;
        }

        public static function describe($sku)
        {
            $sku = self::norm($sku);
            $row = self::row($sku) ?: ['item_id' => null, 'parent_item_id' => null, 'variant' => self::NORMAL, 'send_tax' => true];
            return ['sku' => $sku] + $row + ['is_internal' => $row['variant'] === self::INTERNAL];
        }

        /** Nạp trước nhiều mã trong 1 câu truy vấn (mỗi 500 mã). */
        public static function prime(array $skus)
        {
            global $wpdb;
            $need = [];
            foreach ($skus as $s) {
                $s = self::norm($s);
                if ($s !== '' && !array_key_exists($s, self::$cache)) {
                    $need[$s] = true;
                    self::$cache[$s] = null;
                }
            }
            if (!$need) {
                return;
            }
            $table   = self::table();
            $tax_col = self::has_column('global_product_send_tax') ? 'global_product_send_tax' : '1';
            foreach (array_chunk(array_keys($need), 500) as $chunk) {
                $ph   = implode(',', array_fill(0, count($chunk), '%s'));
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT global_product_sku AS sku, global_product_item_id AS item_id, global_product_parent_item_id AS parent_item_id,
                            global_product_variant AS variant, {$tax_col} AS send_tax
                       FROM `{$table}` WHERE global_product_sku IN ({$ph}) AND (is_deleted = 0 OR is_deleted IS NULL)",
                    $chunk
                ), ARRAY_A);
                foreach ((array) $rows as $r) {
                    $variant = $r['variant'] !== null && $r['variant'] !== '' ? (string) $r['variant'] : self::NORMAL;
                    self::$cache[self::norm($r['sku'])] = [
                        'item_id'        => $r['item_id'] !== '' ? $r['item_id'] : null,
                        'parent_item_id' => $r['parent_item_id'] !== '' ? $r['parent_item_id'] : null,
                        'variant'        => $variant,
                        // Nội bộ luôn không gửi thuế, kể cả khi cột bị sửa tay.
                        'send_tax'       => (int) $r['send_tax'] === 1 && $variant !== self::INTERNAL,
                    ];
                }
            }
        }

        public static function flush()
        {
            self::$cache = [];
        }

        private static function row($sku)
        {
            $sku = self::norm($sku);
            if ($sku === '') {
                return null;
            }
            if (!array_key_exists($sku, self::$cache)) {
                self::prime([$sku]);
            }
            return self::$cache[$sku];
        }

        private static function norm($sku)
        {
            return trim((string) $sku);
        }

        private static function has_column($col)
        {
            static $has = [];
            if (!isset($has[$col])) {
                global $wpdb;
                $has[$col] = !empty($wpdb->get_results($wpdb->prepare('SHOW COLUMNS FROM `' . self::table() . '` LIKE %s', $col)));
            }
            return $has[$col];
        }

        private static function table()
        {
            global $wpdb;
            return function_exists('tgs_catalog_table') ? tgs_catalog_table('product') : $wpdb->base_prefix . 'global_product_name';
        }
    }
}
