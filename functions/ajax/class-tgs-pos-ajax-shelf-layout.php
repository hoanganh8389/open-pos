<?php

defined('ABSPATH') || exit;

/**
 * SẮP XẾP KỆ KIỂM KHO — thứ tự mã hàng + tên kệ RIÊNG của từng shop, để đi kiểm đúng đường đi.
 *
 * [2026-12-02 Võ Hoàng] ot-chuong: bỏ màn cấu hình (trang, REST, AJAX lưu / lấy mẫu) (đóng góp). CHỈ GIỮ đường ĐỌC
 * tgs_pos_shelf_layout_get: màn Kiểm hàng điện thoại (pos-mobile-stock-check.js) vẫn xếp theo kệ đã lưu trước đây.
 * Chưa cấu hình = như cũ.
 *
 * Lưu: option CỦA SHOP (không thêm bảng DB, không autoload)
 *   tgs_pos_shelf_layout = { shelves: [ {name, skus:[...]} ], updated_at }
 */
final class TGS_POS_Ajax_Shelf_Layout
{
    const OPTION = 'tgs_pos_shelf_layout';
    const MAX_SKUS = 20000;

    public static function init()
    {
        add_action('wp_ajax_tgs_pos_shelf_layout_get', [__CLASS__, 'ajax_get']);
    }

    private static function guard()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Phiên đăng nhập đã hết.'], 403);
        }
    }

    /** Cấu hình của một shop (mặc định shop hiện tại). Rỗng = chưa cấu hình. */
    public static function get_layout($blog_id = 0)
    {
        $blog_id = (int) ($blog_id ?: get_current_blog_id());
        $raw = $blog_id === get_current_blog_id()
            ? get_option(self::OPTION, [])
            : TGS_POS_Site::opt($blog_id, self::OPTION, []);
        if (!is_array($raw) || empty($raw['shelves']) || !is_array($raw['shelves'])) {
            return ['shelves' => [], 'updated_at' => ''];
        }
        return ['shelves' => self::clean_shelves($raw['shelves']), 'updated_at' => (string) ($raw['updated_at'] ?? '')];
    }

    /** Chuẩn hoá: tên kệ ≤ 60 ký tự, mã không trùng (giữ lần xuất hiện đầu), bỏ kệ rỗng. */
    private static function clean_shelves($shelves)
    {
        $out = [];
        $seen = [];
        $total = 0;
        foreach ((array) $shelves as $sh) {
            if (!is_array($sh)) {
                continue;
            }
            $name = trim(wp_strip_all_tags((string) ($sh['name'] ?? '')));
            $name = function_exists('mb_substr') ? mb_substr($name, 0, 60) : substr($name, 0, 60);
            if ($name === '') {
                $name = 'Kệ ' . (count($out) + 1);
            }
            $skus = [];
            foreach ((array) ($sh['skus'] ?? []) as $sku) {
                $sku = trim(preg_replace('/[\x00-\x1f\x7f]/', '', (string) $sku));
                if ($sku === '' || strlen($sku) > 64 || isset($seen[$sku]) || $total >= self::MAX_SKUS) {
                    continue;
                }
                $seen[$sku] = true;
                $skus[] = $sku;
                $total++;
            }
            if ($skus) {
                $out[] = ['name' => $name, 'skus' => $skus];
            }
        }
        return $out;
    }

    public static function ajax_get()
    {
        self::guard();
        wp_send_json_success(self::get_layout());
    }
}

TGS_POS_Ajax_Shelf_Layout::init();
