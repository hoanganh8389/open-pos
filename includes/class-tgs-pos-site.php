<?php
/**
 * LỚP BAO KIỂU CÀI (OKT-TOPO-4 — open-setup 80 §4 phương án B, P3; luật tối thượng P-0 mô hình "một cửa hàng").
 *
 * Cùng API với `TGS_Acc_Site` của open-ketoan-bridge. Mã chạy của open-pos KHÔNG gọi thẳng hàm chỉ có ở multisite
 * (get_blog_option, update_blog_option, delete_blog_option, switch_to_blog, restore_current_blog, get_sites, get_blog_details) —
 * gọi thẳng = fatal ở WordPress một site (đo thật okt-wp1 23/11). Census: tests/ms0-census-test.php.
 *
 *   MULTISITE  mọi hàm chuyển THẲNG sang hàm WordPress gốc, cùng tham số — hành vi không đổi một chút nào (không bỏ bước,
 *              không thêm logic: switch_to() vẫn gọi switch_to_blog() kể cả khi đang ở blog đó).
 *   MỘT SITE   chỉ có blog hiện tại: opt/set/del = option của site; sites() = một site; details() = đối tượng giống WP_Site;
 *              switch_to()/restore() không làm gì (không có blog khác để chuyển); blog khác → giá trị mặc định / false.
 *
 * @package tgs_pos
 */
// [2026-11-23 05:40 PM Johnny Chu - Chu Hoàng Anh] OKT-TOPO-4 — lớp bao kiểu cài ở open-pos (P3), cùng API TGS_Acc_Site / TGS_Shop_Site.

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TGS_POS_Site')) {
    final class TGS_POS_Site
    {
        public static function is_ms()
        {
            return function_exists('is_multisite') && is_multisite() && function_exists('get_blog_option');
        }

        public static function current()
        {
            return function_exists('get_current_blog_id') ? (int) get_current_blog_id() : 1;
        }

        public static function main()
        {
            return function_exists('get_main_site_id') ? (int) get_main_site_id() : 1;
        }

        /** Option của blog. Một site: option của site nếu đúng blog hiện tại, không thì $default. */
        public static function opt($blog_id, $key, $default = false)
        {
            if (self::is_ms()) {
                return get_blog_option($blog_id, $key, $default);
            }
            return self::here($blog_id) ? get_option($key, $default) : $default;
        }

        public static function set($blog_id, $key, $value)
        {
            if (self::is_ms()) {
                return update_blog_option($blog_id, $key, $value);
            }
            return self::here($blog_id) ? update_option($key, $value) : false;
        }

        public static function del($blog_id, $key)
        {
            if (self::is_ms()) {
                return delete_blog_option($blog_id, $key);
            }
            return self::here($blog_id) ? delete_option($key) : false;
        }

        /**
         * Như get_sites($args). Một site: một phần tử — id (khi 'fields' => 'ids'), hoặc đối tượng có blog_id, domain, path,
         * archived / deleted / spam = 0 (như WP_Site). 'count' => true trả 1.
         */
        public static function sites(array $args = [])
        {
            if (self::is_ms() && function_exists('get_sites')) {
                return get_sites($args);
            }
            if (!empty($args['count'])) {
                return 1;
            }
            $id = self::current();
            return [($args['fields'] ?? '') === 'ids' ? $id : self::details($id)];
        }

        /** Như get_blog_details($blog_id). Một site: đối tượng của site hiện tại (blogname, siteurl, home, domain, path…), blog khác → false. */
        public static function details($blog_id = null)
        {
            if (self::is_ms() && function_exists('get_blog_details')) {
                return func_num_args() ? get_blog_details($blog_id) : get_blog_details();
            }
            if ($blog_id !== null && !self::here($blog_id)) {
                return false;
            }
            $home = (string) get_option('home');
            return (object) [
                'blog_id' => (string) self::current(), 'site_id' => '1',
                'domain' => (string) wp_parse_url($home, PHP_URL_HOST) . (wp_parse_url($home, PHP_URL_PORT) ? ':' . wp_parse_url($home, PHP_URL_PORT) : ''),
                'path' => rtrim((string) wp_parse_url($home, PHP_URL_PATH), '/') . '/',
                'blogname' => (string) get_option('blogname'), 'siteurl' => (string) get_option('siteurl'), 'home' => $home,
                'archived' => '0', 'deleted' => '0', 'spam' => '0', 'mature' => '0', 'public' => '1',
            ];
        }

        /** Như switch_to_blog(). Một site: không làm gì, trả true nếu là blog hiện tại. Luôn cặp với restore(). */
        public static function switch_to($blog_id)
        {
            if (self::is_ms()) {
                return switch_to_blog($blog_id);
            }
            return self::here($blog_id);
        }

        /** Như restore_current_blog(). Một site: không làm gì. */
        public static function restore()
        {
            if (self::is_ms()) {
                return restore_current_blog();
            }
            return false;
        }

        /** Tên hiển thị của blog (blogname). */
        public static function name($blog_id)
        {
            return (string) self::opt($blog_id, 'blogname', '');
        }

        private static function here($blog_id)
        {
            return $blog_id === null || (int) $blog_id === 0 || (int) $blog_id === self::current();
        }
    }
}
