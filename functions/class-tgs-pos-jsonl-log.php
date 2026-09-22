<?php

/**
 * Nhật ký JSONL nhẹ, DÙNG CHUNG cho mọi tính năng POS cần "sổ tay tra cứu".
 *
 * Vì sao JSONL chứ không phải bảng DB:
 *  - Không cần migration, không phình schema; mỗi website (blog) tự có tệp riêng
 *    trong thư mục upload của chính nó (multisite: wp-content/uploads/sites/{blog}/).
 *  - Ghi = append 1 dòng JSON (khoá tệp LOCK_EX) → rẻ, không tranh chấp.
 *  - Đọc = nạp vài trăm dòng gần nhất → nhanh, đủ cho màn "Nhật ký thay đổi".
 *  - Tự dọn: giữ tối đa RETENTION_DAYS ngày, quá thì rewrite bỏ dòng cũ (1 lần/ngày).
 *
 * Cách dùng:
 *   TGS_POS_Jsonl_Log::write('transfer', ['event' => 'created', 'pckcode' => '...']);
 *   $rows = TGS_POS_Jsonl_Log::read('transfer', 300);   // mới nhất trước
 *
 * "Kênh" (channel) = tên tệp: mỗi tính năng một kênh (transfer, cash-transfer...).
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Jsonl_Log
{
    /** Số ngày giữ nhật ký; quá hạn tự xoá khi có ghi/đọc. */
    const RETENTION_DAYS = 10;

    /** Trần an toàn: mỗi tệp không quá số dòng này (chống phình khi ghi dày). */
    const MAX_LINES = 20000;

    /**
     * Thư mục nhật ký của WEBSITE HIỆN TẠI (theo upload dir per-blog).
     * Tự tạo nếu chưa có + rào không cho truy cập web. '' nếu không tạo được.
     */
    public static function dir()
    {
        static $dir = null;
        if ($dir !== null) {
            return $dir;
        }

        $up = wp_upload_dir(null, false);
        $base = is_array($up) && !empty($up['basedir']) ? $up['basedir'] : '';
        if ($base === '') {
            return $dir = '';
        }

        $path = rtrim($base, '/\\') . '/tgs-pos-logs';
        if (!is_dir($path)) {
            if (!wp_mkdir_p($path)) {
                return $dir = '';
            }
            // Rào truy cập trực tiếp qua web (Apache + tệp chỉ mục rỗng).
            @file_put_contents($path . '/.htaccess', "Require all denied\nDeny from all\n");
            @file_put_contents($path . '/index.html', '');
        }

        return $dir = $path;
    }

    /** Đường dẫn tệp .jsonl của một kênh. '' nếu không có thư mục. */
    public static function file($channel)
    {
        $dir = self::dir();
        if ($dir === '') {
            return '';
        }
        $slug = preg_replace('/[^a-z0-9\-_]/', '', strtolower((string) $channel));
        if ($slug === '') {
            $slug = 'log';
        }
        return $dir . '/' . $slug . '.jsonl';
    }

    /**
     * Ghi một dòng nhật ký. Tự thêm mốc thời gian (giờ site). $entry là mảng
     * tuỳ ý (event, pckcode, direction, actor, detail...). Trả true nếu ghi được.
     */
    public static function write($channel, array $entry)
    {
        $file = self::file($channel);
        if ($file === '') {
            return false;
        }

        // Mốc thời gian theo múi giờ site để hiển thị đúng cho người xem.
        if (!isset($entry['at'])) {
            $entry['at'] = current_time('mysql');
        }
        if (!isset($entry['u'])) {
            $entry['u'] = (int) current_time('timestamp');
        }

        $line = wp_json_encode($entry);
        if ($line === false) {
            return false;
        }

        $ok = @file_put_contents($file, $line . "\n", FILE_APPEND | LOCK_EX);

        self::maybe_cleanup($channel);

        return $ok !== false;
    }

    /**
     * Đọc nhật ký MỚI NHẤT TRƯỚC, chỉ trong hạn giữ (RETENTION_DAYS ngày).
     * @return array[] mỗi phần tử là mảng đã giải mã (kèm 'at','u').
     */
    public static function read($channel, $limit = 300)
    {
        $file = self::file($channel);
        if ($file === '' || !is_file($file)) {
            return [];
        }

        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines) || empty($lines)) {
            return [];
        }

        $min_u = (int) current_time('timestamp') - self::RETENTION_DAYS * DAY_IN_SECONDS;
        $out = [];
        // Duyệt từ CUỐI (mới nhất) trở lên để cắt sớm khi đủ $limit.
        for ($i = count($lines) - 1; $i >= 0; $i--) {
            $row = json_decode($lines[$i], true);
            if (!is_array($row)) {
                continue;
            }
            if (isset($row['u']) && (int) $row['u'] < $min_u) {
                continue; // quá hạn giữ
            }
            $out[] = $row;
            if (count($out) >= (int) $limit) {
                break;
            }
        }

        return $out;
    }

    /** Dọn dẹp tối đa 1 lần/ngày cho mỗi kênh (bỏ dòng quá hạn + cắt trần dòng). */
    public static function maybe_cleanup($channel)
    {
        $key = 'tgs_pos_jsonl_cleaned_' . preg_replace('/[^a-z0-9\-_]/', '', strtolower((string) $channel));
        $today = current_time('Y-m-d');
        if (get_option($key) === $today) {
            return; // hôm nay dọn rồi
        }
        update_option($key, $today, false);
        self::cleanup($channel);
    }

    /** Rewrite tệp: bỏ dòng quá hạn + chỉ giữ MAX_LINES dòng gần nhất. */
    public static function cleanup($channel)
    {
        $file = self::file($channel);
        if ($file === '' || !is_file($file)) {
            return;
        }

        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines) || empty($lines)) {
            return;
        }

        $min_u = (int) current_time('timestamp') - self::RETENTION_DAYS * DAY_IN_SECONDS;
        $keep = [];
        foreach ($lines as $l) {
            $row = json_decode($l, true);
            if (!is_array($row)) {
                continue;
            }
            if (isset($row['u']) && (int) $row['u'] < $min_u) {
                continue;
            }
            $keep[] = $l;
        }

        // Cắt trần: chỉ giữ MAX_LINES dòng CUỐI (mới nhất).
        if (count($keep) > self::MAX_LINES) {
            $keep = array_slice($keep, -self::MAX_LINES);
        }

        // Nếu không đổi gì thì thôi (tránh ghi đĩa vô ích).
        if (count($keep) === count($lines)) {
            return;
        }

        $tmp = $file . '.tmp';
        if (@file_put_contents($tmp, $keep ? implode("\n", $keep) . "\n" : '', LOCK_EX) !== false) {
            @rename($tmp, $file);
        }
    }
}
