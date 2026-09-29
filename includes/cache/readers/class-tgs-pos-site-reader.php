<?php
/**
 * Đọc danh sách shop + mã shop (wp_blogs.tgs_site_code) — nhóm `global.site`.
 *
 * Trước đây 3 chỗ tự query riêng mỗi lần mở POS (Sale_Code::site_prefix,
 * template shiftClose, Activity_Stats::shops), kèm 2 lần SHOW COLUMNS.
 * Nay một loader, một key, nạp cả mạng (~100 dòng) một lần.
 *
 * Làm mới: tự động qua hook WordPress `clean_site_cache` / `wp_update_site` /
 * `wp_insert_site` / `wp_delete_site` (tgs_cache/includes/class-tgs-cache-bridges.php)
 * — tgs_site_code_manager lưu mã shop xong gọi clean_blog_cache() nên đã được bắt.
 */

defined('ABSPATH') || exit;

class TGS_POS_Site_Reader
{
    const GROUP = 'global.site';

    /**
     * @return array<int,array{code:string,active:bool}> blog_id => thông tin, xếp theo blog_id
     */
    public static function all()
    {
        if (!is_multisite()) {
            return [];
        }

        $rows = TGS_POS_Cache::remember(self::GROUP, 'blogs_codes', function () {
            global $wpdb;

            $code_col = TGS_POS_Cache::column_exists($wpdb->blogs, 'tgs_site_code') ? 'tgs_site_code' : "'' AS tgs_site_code";
            $rows     = $wpdb->get_results(
                "SELECT blog_id, {$code_col}, deleted, spam, archived FROM {$wpdb->blogs} ORDER BY blog_id ASC",
                ARRAY_A
            );
            if ($wpdb->last_error !== '') {
                return new WP_Error('tgs_pos_site_reader', $wpdb->last_error);
            }

            $out = [];
            foreach ((array) $rows as $r) {
                $out[(int) $r['blog_id']] = [
                    'code'   => trim((string) ($r['tgs_site_code'] ?? '')),
                    'active' => empty($r['deleted']) && empty($r['spam']) && empty($r['archived']),
                ];
            }

            return $out;
        });

        return is_array($rows) ? $rows : [];
    }

    /** Mã shop thô (chưa chuẩn hoá) của một blog; không có → ''. */
    public static function code($blog_id = null)
    {
        $blog_id = $blog_id === null ? get_current_blog_id() : (int) $blog_id;
        $all     = self::all();

        return isset($all[$blog_id]) ? $all[$blog_id]['code'] : '';
    }

    /** @return array<int,string> blog_id => mã, chỉ site đang hoạt động (không deleted/spam/archived) */
    public static function active_codes()
    {
        $out = [];
        foreach (self::all() as $blog_id => $info) {
            if ($info['active']) {
                $out[$blog_id] = $info['code'];
            }
        }

        return $out;
    }
}
