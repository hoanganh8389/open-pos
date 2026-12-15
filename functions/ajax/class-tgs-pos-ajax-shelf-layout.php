<?php

defined('ABSPATH') || exit;

/**
 * SẮP XẾP KỆ KIỂM KHO — thứ tự mã hàng + tên kệ RIÊNG của từng shop, để đi kiểm đúng đường đi.
 *
 * Cấu hình ở máy tính (Thiết lập → Sắp xếp kệ kiểm kho, templates/front/pos-shelf-layout.php),
 * màn Kiểm hàng điện thoại (pos-mobile-stock-check.js) xếp theo đó. Chưa cấu hình = như cũ.
 *
 * Lưu: option CỦA SHOP (không thêm bảng DB, không autoload)
 *   tgs_pos_shelf_layout = { shelves: [ {name, skus:[...]} ], updated_at }
 * Chỉ mục toàn hệ thống (để shop khác TỰ CHỌN tham khảo ở trang cấu hình máy tính):
 *   site option tgs_pos_shelf_layout_index = { blog_id: {name, count, shelves, updated_at} }
 */
final class TGS_POS_Ajax_Shelf_Layout
{
    const OPTION = 'tgs_pos_shelf_layout';
    const INDEX = 'tgs_pos_shelf_layout_index';
    const MAX_SKUS = 20000;

    public static function init()
    {
        add_action('wp_ajax_tgs_pos_shelf_layout_get', [__CLASS__, 'ajax_get']);
        add_action('wp_ajax_tgs_pos_shelf_layout_save', [__CLASS__, 'ajax_save']);
        add_action('wp_ajax_tgs_pos_shelf_layout_sources', [__CLASS__, 'ajax_sources']);
        add_action('wp_ajax_tgs_pos_shelf_layout_from', [__CLASS__, 'ajax_from']);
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

    public static function ajax_save()
    {
        self::guard();
        $data = json_decode(wp_unslash($_POST['shelves'] ?? '[]'), true);
        $shelves = self::clean_shelves(is_array($data) ? $data : []);
        $blog_id = get_current_blog_id();
        $index = get_site_option(self::INDEX, []);
        $index = is_array($index) ? $index : [];

        if (!$shelves) {
            // Lưu rỗng = XOÁ cấu hình -> điện thoại quay về thứ tự như cũ.
            delete_option(self::OPTION);
            unset($index[$blog_id]);
            update_site_option(self::INDEX, $index);
            wp_send_json_success(['shelves' => [], 'updated_at' => '', 'message' => 'Đã xoá cấu hình kệ.']);
        }

        $now = current_time('mysql');
        $layout = ['shelves' => $shelves, 'updated_at' => $now];
        // autoload = no: vài nghìn mã, không nạp vào mọi trang.
        if (get_option(self::OPTION, null) === null) {
            add_option(self::OPTION, $layout, '', 'no');
        } else {
            update_option(self::OPTION, $layout, false);
        }
        $count = 0;
        foreach ($shelves as $sh) {
            $count += count($sh['skus']);
        }
        $index[$blog_id] = [
            'name' => get_bloginfo('name'),
            'count' => $count,
            'shelves' => count($shelves),
            'updated_at' => $now,
        ];
        update_site_option(self::INDEX, $index);
        wp_send_json_success(['shelves' => $shelves, 'updated_at' => $now, 'message' => 'Đã lưu ' . $count . ' mã / ' . count($shelves) . ' kệ.']);
    }

    /** Các shop KHÁC đã có cấu hình — để chọn tham khảo. */
    public static function ajax_sources()
    {
        self::guard();
        $index = get_site_option(self::INDEX, []);
        $me = get_current_blog_id();
        $list = [];
        foreach ((is_array($index) ? $index : []) as $bid => $it) {
            if (!is_multisite() || (int) $bid === $me || !get_site((int) $bid)) {
                continue;
            }
            $list[] = [
                'blog_id' => (int) $bid,
                'name' => (string) ($it['name'] ?? ('Shop ' . $bid)),
                'count' => (int) ($it['count'] ?? 0),
                'shelves' => (int) ($it['shelves'] ?? 0),
                'updated_at' => (string) ($it['updated_at'] ?? ''),
            ];
        }
        usort($list, function ($a, $b) {
            return strcmp($b['updated_at'], $a['updated_at']);
        });
        wp_send_json_success(['sources' => $list]);
    }

    /** Lấy cấu hình của shop khác về TRÌNH SỬA (chưa lưu — shop xem lại rồi tự bấm Lưu). */
    public static function ajax_from()
    {
        self::guard();
        $bid = (int) ($_POST['blog_id'] ?? 0);
        if ($bid <= 0 || !is_multisite() || !get_site($bid)) {
            wp_send_json_error(['message' => 'Shop không hợp lệ.']);
        }
        $layout = self::get_layout($bid);
        if (!$layout['shelves']) {
            wp_send_json_error(['message' => 'Shop này chưa có cấu hình kệ.']);
        }
        wp_send_json_success($layout + ['shop' => TGS_POS_Site::opt($bid, 'blogname')]);
    }
}

TGS_POS_Ajax_Shelf_Layout::init();
