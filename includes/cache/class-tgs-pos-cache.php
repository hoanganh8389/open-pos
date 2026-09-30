<?php
/**
 * Cửa DUY NHẤT của tgs_pos sang tầng cache dùng chung (plugin tgs_cache).
 *
 * Code POS gọi TGS_POS_Cache::…, không gọi thẳng tgs_cache_* / wp_cache_* /
 * transient / `static $cache` tự chế. Nhờ vậy:
 *   - tgs_cache bị tắt → POS vẫn chạy, chỉ lùi về nhớ trong 1 request;
 *   - đổi cách cache sau này chỉ sửa ở đây.
 *
 * Tài liệu: wp-content/plugins/tgs_cache/docs/README.md
 */

defined('ABSPATH') || exit;

class TGS_POS_Cache
{
    /** @var array<string,mixed> dự phòng khi không có tgs_cache */
    private static $local = [];

    public static function available()
    {
        return function_exists('tgs_cache_remember');
    }

    /**
     * Đọc qua cache; miss thì chạy $loader (chỉ ĐỌC, không side effect).
     * Loader gặp lỗi SQL phải trả WP_Error — không trả [] (sẽ bị nhớ là "không có").
     */
    public static function remember($group, $key, callable $loader, array $opts = [])
    {
        if (self::available()) {
            return tgs_cache_remember($group, $key, $loader, $opts);
        }

        $k = $group . '|' . (int) ($opts['blog_id'] ?? get_current_blog_id()) . '|' . (is_scalar($key) ? $key : md5(wp_json_encode($key)));
        if (!array_key_exists($k, self::$local)) {
            $value = $loader();
            if ($value instanceof WP_Error) {
                return $value;
            }
            self::$local[$k] = $value;
        }

        return self::$local[$k];
    }

    /**
     * Đọc theo lô: chỉ gọi $loader(array $missing_keys) cho key chưa có, trả [key => value].
     * $opts['cache_empty'] = false: không lưu kết quả rỗng (an toàn cho dữ liệu tiền).
     */
    public static function remember_many($group, array $keys, callable $loader, array $opts = [])
    {
        if (function_exists('tgs_cache_remember_many')) {
            return tgs_cache_remember_many($group, $keys, $loader, $opts);
        }

        $blog    = (int) ($opts['blog_id'] ?? get_current_blog_id());
        $out     = [];
        $missing = [];
        foreach (array_unique(array_map('strval', $keys)) as $k) {
            $lk = $group . '|' . $blog . '|' . $k;
            if (array_key_exists($lk, self::$local)) {
                $out[$k] = self::$local[$lk];
            } else {
                $missing[] = $k;
            }
        }
        if ($missing) {
            $loaded = $loader($missing);
            if ($loaded instanceof WP_Error) {
                return $loaded;
            }
            foreach ($missing as $k) {
                $v       = is_array($loaded) && array_key_exists($k, $loaded) ? $loaded[$k] : null;
                $out[$k] = $v;
                $empty   = $v === null || $v === false || $v === [] || $v === '';
                if (!$empty || ($opts['cache_empty'] ?? true)) {
                    self::$local[$group . '|' . $blog . '|' . $k] = $v;
                }
            }
        }

        return $out;
    }

    /** Báo dữ liệu thuộc nhóm đã đổi — gọi SAU khi COMMIT. */
    public static function invalidate($group, array $opts = [])
    {
        self::$local = [];
        do_action('tgs_cache_invalidate', $group, $opts);
    }

    /** Báo "bảng X vừa đổi" — tgs_cache tự biết nhóm nào phải làm mới. */
    public static function table_changed($table, array $opts = [])
    {
        self::$local = [];
        do_action('tgs_cache_table_changed', $table, $opts);
    }

    /** Thay `SHOW TABLES LIKE` trong request thường. $table là tên đầy đủ. */
    public static function table_exists($table)
    {
        if (function_exists('tgs_table_exists')) {
            return tgs_table_exists($table);
        }

        return (bool) self::remember('meta.schema', 'table:' . $table, function () use ($table) {
            global $wpdb;

            return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
        });
    }

    /** Thay `SHOW COLUMNS … LIKE` trong request thường. */
    public static function column_exists($table, $column)
    {
        if (function_exists('tgs_column_exists')) {
            return tgs_column_exists($table, $column);
        }
        if (!self::table_exists($table)) {
            return false;
        }

        return (bool) self::remember('meta.schema', 'col:' . $table . ':' . $column, function () use ($table, $column) {
            global $wpdb;

            return $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM `" . esc_sql($table) . "` LIKE %s", $column)) === $column;
        });
    }
}
