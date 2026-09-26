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

    /** Trần dung lượng mỗi tệp (byte). Vượt → dọn NGAY (không chờ lượt dọn hằng ngày), giữ phần mới nhất. */
    const MAX_BYTES = 20971520; // 20MB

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

        // Tệp phình quá trần → dọn ngay; bình thường dọn tối đa 1 lần/ngày.
        clearstatcache(true, $file);
        if (@filesize($file) > self::MAX_BYTES) {
            self::cleanup($channel);
        } else {
            self::maybe_cleanup($channel);
        }

        return $ok !== false;
    }

    /**
     * Đọc nhật ký MỚI NHẤT TRƯỚC, chỉ trong hạn giữ (RETENTION_DAYS ngày).
     * @return array[] mỗi phần tử là mảng đã giải mã (kèm 'at','u').
     */
    public static function read($channel, $limit = 300)
    {
        // Shop ít ghi vẫn được dọn (đọc cũng kích hoạt lượt dọn hằng ngày).
        self::maybe_cleanup($channel);

        $file = self::file($channel);
        if ($file === '' || !is_file($file)) {
            return [];
        }

        // Khóa CHIA SẺ: không đọc trúng lúc cleanup() đang ghi lại tệp (khóa độc quyền).
        $fh = @fopen($file, 'r');
        if (!$fh) {
            return [];
        }
        flock($fh, LOCK_SH);
        $raw = stream_get_contents($fh);
        flock($fh, LOCK_UN);
        fclose($fh);
        $lines = ($raw === false || $raw === '') ? [] : preg_split('/\r?\n/', $raw, -1, PREG_SPLIT_NO_EMPTY);
        if (empty($lines)) {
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

    /**
     * XÓA VĨNH VIỄN dòng quá hạn (RETENTION_DAYS) + cắt trần MAX_LINES / MAX_BYTES (giữ phần MỚI NHẤT).
     *
     * Làm TẠI CHỖ dưới khóa độc quyền (flock) của CHÍNH tệp log — cùng khóa mà write() dùng
     * (file_put_contents LOCK_EX) → trong lúc dọn, lượt ghi khác phải chờ, KHÔNG mất dòng mới
     * (bản cũ ghi ra .tmp rồi rename: dòng ghi xen giữa lúc đọc–rename bị mất).
     * Hết dòng hợp lệ → xóa luôn tệp.
     */
    public static function cleanup($channel)
    {
        $file = self::file($channel);
        if ($file === '' || !is_file($file)) {
            return;
        }
        @unlink($file . '.tmp'); // rác của bản dọn cũ (nếu có)

        $fh = @fopen($file, 'c+');
        if (!$fh) {
            return;
        }
        if (!flock($fh, LOCK_EX)) {
            fclose($fh);
            return;
        }

        $raw = stream_get_contents($fh);
        $lines = ($raw === false || $raw === '') ? [] : preg_split('/\r?\n/', $raw, -1, PREG_SPLIT_NO_EMPTY);

        $min_u = (int) current_time('timestamp') - self::RETENTION_DAYS * DAY_IN_SECONDS;
        $keep = [];
        foreach ($lines as $l) {
            $row = json_decode($l, true);
            if (!is_array($row)) {
                continue; // dòng hỏng → bỏ
            }
            if (isset($row['u']) && (int) $row['u'] < $min_u) {
                continue; // quá hạn giữ → xóa
            }
            $keep[] = $l;
        }

        // Cắt trần số dòng: giữ MAX_LINES dòng CUỐI (mới nhất).
        if (count($keep) > self::MAX_LINES) {
            $keep = array_slice($keep, -self::MAX_LINES);
        }
        // Cắt trần dung lượng: bỏ dần dòng CŨ NHẤT tới khi ≤ 80% MAX_BYTES (chừa chỗ ghi tiếp).
        $size = 0;
        foreach ($keep as $l) { $size += strlen($l) + 1; }
        $target = (int) (self::MAX_BYTES * 0.8);
        $drop = 0;
        while ($size > $target && $drop < count($keep) - 1) {
            $size -= strlen($keep[$drop]) + 1;
            $drop++;
        }
        if ($drop > 0) {
            $keep = array_slice($keep, $drop);
        }

        $changed = count($keep) !== count($lines);
        if ($changed) {
            ftruncate($fh, 0);
            rewind($fh);
            if ($keep) {
                fwrite($fh, implode("\n", $keep) . "\n");
            }
            fflush($fh);
        }
        flock($fh, LOCK_UN);
        fclose($fh);
        // Hết dòng trong hạn → tệp rỗng 0 byte (KHÔNG unlink: xóa ngoài khóa có thể trùng lượt ghi mới).
    }
}
