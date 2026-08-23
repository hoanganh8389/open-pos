<?php

/**
 * NHẬT KÝ & XẾP HẠNG — BẢN CHO CHÍNH SHOP XEM.
 *
 * ── VÌ SAO CHO SHOP XEM ─────────────────────────────────────────────────────
 *
 * Đang chạy song song phần mềm cũ và POS mới. Ban lãnh đạo cần biết shop nào
 * thật sự dùng, và số liệu đó lấy từ nhật ký hoạt động.
 *
 * Nhưng nếu chỉ có cấp trên xem được thì shop bị đánh giá mà không biết mình
 * đang đứng ở đâu — vừa không công bằng, vừa mất tác dụng. Cho shop xem chính
 * số liệu của mình, cạnh số của các shop khác, thì:
 *   • Shop biết rõ mọi thao tác đều được ghi, không ai bị bất ngờ.
 *   • Shop tự so được với shop khác — thứ này thúc đẩy mạnh hơn mọi lời nhắc.
 *   • Số liệu minh bạch hai chiều, không phải công cụ soi trộm.
 *
 * ── RANH GIỚI: SO SÁNH THÌ ĐƯỢC, ĐỌC TRỘM THÌ KHÔNG ─────────────────────────
 *
 * Bảng xếp hạng chỉ đưa CON SỐ TỔNG của shop khác (số đơn, số lượt thao tác).
 * Nhật ký chi tiết — ai làm gì, tìm từ khoá nào — chỉ shop đó và cấp trên xem
 * được. Cho shop A đọc nhật ký chi tiết của shop B là quá tay: so sánh để
 * biết mình đứng đâu, không phải để soi nhau.
 *
 * ── VÌ SAO CÓ BỘ NHỚ ĐỆM ────────────────────────────────────────────────────
 *
 * Dựng bảng xếp hạng là đọc file của cả 650 shop. Màn này nằm trong POS, nhân
 * viên mở lúc nào cũng được — không đệm thì mỗi lần mở là một lần quét cả
 * mạng, và 650 shop cùng mở là sập.
 *
 * Đệm bằng site transient (dùng chung toàn mạng) chứ không phải transient của
 * từng site: một lần tính phục vụ được cả 650 shop.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Activity_Stats
{
    /**
     * Ngày hệ thống bắt đầu ghi nhật ký.
     *
     * Trước ngày này không có file nào, quét cũng vô ích. Quan trọng hơn: màn
     * hình phải nói rõ mốc này, không thì shop nhìn số 0 của tháng trước lại
     * tưởng mình bị chấm thiếu.
     */
    const LOG_START = '2026-08-23';

    /** Hành động tính là "bán được hàng thật" */
    const ACTION_ORDER = 'order_create';

    /** Đệm bảng xếp hạng ngần này giây */
    const CACHE_TTL = 600;

    /** Trần số ngày quét một lần */
    const MAX_DAYS = 31;

    /* ---------------------------------------------------------------------
     * Đường dẫn
     * ------------------------------------------------------------------ */

    /** Thư mục nhật ký của một shop */
    public static function log_dir($blog_id)
    {
        $uploads = wp_upload_dir(null, false);
        $base = preg_replace('#/sites/\d+$#', '', (string) $uploads['basedir']);

        $blog_id = (int) $blog_id;
        if (!is_multisite() || $blog_id === 1) {
            return $base . '/activities_log';
        }

        return $base . '/sites/' . $blog_id . '/activities_log';
    }

    /** File nhật ký của một shop một ngày (POS đặt tên theo DD.MM.YYYY) */
    public static function log_file($blog_id, $ymd)
    {
        return self::log_dir($blog_id) . '/' . date('d.m.Y', strtotime($ymd)) . '.jsonl';
    }

    /**
     * Dãy ngày, đã cắt phần trước ngày bắt đầu ghi nhật ký.
     */
    public static function date_range($from, $to)
    {
        $from = max((string) $from, self::LOG_START);

        $start = strtotime($from . ' 00:00:00');
        $end = strtotime((string) $to . ' 00:00:00');

        if (!$start || !$end || $start > $end) {
            return [];
        }

        $days = [];
        for ($ts = $start; $ts <= $end; $ts = strtotime('+1 day', $ts)) {
            $days[] = date('Y-m-d', $ts);

            if (count($days) >= self::MAX_DAYS) {
                break;
            }
        }

        return $days;
    }

    /** Danh sách shop trong mạng — một câu SQL, không switch_to_blog */
    public static function shops()
    {
        global $wpdb;

        if (!is_multisite()) {
            return [
                get_current_blog_id() => [
                    'blog_id' => get_current_blog_id(),
                    'site_code' => '',
                    'name' => get_bloginfo('name'),
                ],
            ];
        }

        $has_code = (bool) $wpdb->get_var("SHOW COLUMNS FROM {$wpdb->blogs} LIKE 'tgs_site_code'");
        $code_col = $has_code ? 'tgs_site_code' : "'' AS tgs_site_code";

        $rows = $wpdb->get_results(
            "SELECT blog_id, {$code_col}
             FROM {$wpdb->blogs}
             WHERE deleted = 0 AND spam = 0 AND archived = 0
             ORDER BY blog_id ASC",
            ARRAY_A
        ) ?: [];

        $out = [];
        foreach ($rows as $row) {
            $blog_id = (int) $row['blog_id'];
            $out[$blog_id] = [
                'blog_id' => $blog_id,
                'site_code' => (string) ($row['tgs_site_code'] ?? ''),
                'name' => (string) get_blog_option($blog_id, 'blogname', ''),
            ];
        }

        return $out;
    }

    /* ---------------------------------------------------------------------
     * Bảng xếp hạng
     * ------------------------------------------------------------------ */

    /**
     * Xếp hạng shop theo số đơn tạo trên POS trong khoảng ngày.
     *
     * @return array [ 'rows' => [...], 'total_orders' => n, 'built_at' => ... ]
     */
    public static function leaderboard($from, $to, $force = false)
    {
        $key = 'tgs_pos_rank_' . md5($from . '|' . $to);

        if (!$force) {
            $cache = is_multisite() ? get_site_transient($key) : get_transient($key);
            if (is_array($cache)) {
                return $cache;
            }
        }

        $days = self::date_range($from, $to);
        $shops = self::shops();
        $rows = [];

        foreach ($shops as $blog_id => $shop) {
            $orders = 0;
            $events = 0;
            $last = '';

            foreach ($days as $ymd) {
                $file = self::log_file($blog_id, $ymd);
                if (!is_readable($file)) {
                    continue;
                }

                $handle = fopen($file, 'r');
                if (!$handle) {
                    continue;
                }

                while (($line = fgets($handle)) !== false) {
                    if (trim($line) === '') {
                        continue;
                    }

                    $events++;

                    /*
                     * Lọc thô bằng strpos trước khi json_decode: một ngày của
                     * shop đông khách có hàng nghìn dòng, mà chỉ vài dòng là
                     * đơn hàng. Giải mã hết thì tốn gấp mấy lần.
                     */
                    if (strpos($line, self::ACTION_ORDER) === false) {
                        continue;
                    }

                    $log = json_decode($line, true);
                    if (is_array($log) && ($log['action'] ?? '') === self::ACTION_ORDER) {
                        $orders++;
                        $at = (string) ($log['timestamp'] ?? '');
                        if ($at > $last) {
                            $last = $at;
                        }
                    }
                }

                fclose($handle);
            }

            if ($events === 0) {
                continue;
            }

            $rows[] = [
                'blog_id' => $blog_id,
                'site_code' => $shop['site_code'],
                'name' => $shop['name'],
                'orders' => $orders,
                'events' => $events,
                'last_order_at' => $last,
            ];
        }

        /*
         * Xếp theo SỐ ĐƠN trước, lượt thao tác chỉ để phá thế hoà. Đơn mới là
         * thứ nói lên shop có thật sự bán bằng phần mềm mới hay không — xếp
         * theo lượt thao tác thì shop mở ra bấm loanh quanh lại đứng trên shop
         * bán thật.
         */
        usort($rows, static function ($a, $b) {
            if ($a['orders'] !== $b['orders']) {
                return $b['orders'] <=> $a['orders'];
            }

            return $b['events'] <=> $a['events'];
        });

        $hang = 0;
        $truoc = null;
        foreach ($rows as $i => &$row) {
            // Cùng số đơn thì cùng hạng — hai shop 10 đơn không thể kẻ nhất người nhì
            if ($truoc === null || $row['orders'] !== $truoc) {
                $hang = $i + 1;
                $truoc = $row['orders'];
            }
            $row['rank'] = $hang;
        }
        unset($row);

        $data = [
            'rows' => $rows,
            'from' => $from,
            'to' => $to,
            'shop_count' => count($rows),
            'total_orders' => array_sum(array_column($rows, 'orders')),
            'built_at' => current_time('mysql'),
        ];

        if (is_multisite()) {
            set_site_transient($key, $data, self::CACHE_TTL);
        } else {
            set_transient($key, $data, self::CACHE_TTL);
        }

        return $data;
    }

    /** Dòng của một shop trong bảng xếp hạng */
    public static function my_row(array $board, $blog_id)
    {
        foreach ($board['rows'] as $row) {
            if ((int) $row['blog_id'] === (int) $blog_id) {
                return $row;
            }
        }

        return null;
    }

    /* ---------------------------------------------------------------------
     * Nhật ký của chính shop này
     * ------------------------------------------------------------------ */

    /**
     * Số liệu tóm tắt của CHÍNH shop này: theo giờ và theo ngày.
     *
     * Tách khỏi my_log() vì hai việc khác nhau: my_log() giữ lại từng dòng để
     * hiện lên bảng (nên phải chặn số dòng), còn hàm này chỉ đếm nên quét được
     * cả khoảng dài mà không tốn bộ nhớ.
     *
     * Luôn đọc shop ĐANG ĐĂNG NHẬP, không nhận blog_id từ ngoài.
     */
    public static function my_summary($from, $to)
    {
        $blog_id = get_current_blog_id();

        $by_hour = [];
        for ($h = 0; $h < 24; $h++) {
            $by_hour[$h] = ['events' => 0, 'orders' => 0];
        }

        $by_day = [];
        $tong = ['events' => 0, 'orders' => 0];

        foreach (self::date_range($from, $to) as $ymd) {
            $by_day[$ymd] = ['events' => 0, 'orders' => 0];

            $file = self::log_file($blog_id, $ymd);
            if (!is_readable($file)) {
                continue;
            }

            $handle = fopen($file, 'r');
            if (!$handle) {
                continue;
            }

            while (($line = fgets($handle)) !== false) {
                if (trim($line) === '') {
                    continue;
                }

                $log = json_decode($line, true);
                if (!is_array($log) || empty($log['action'])) {
                    continue;
                }

                $la_don = ((string) $log['action'] === self::ACTION_ORDER);
                $gio = (int) date('G', (int) ($log['unix_timestamp'] ?? time()));

                $tong['events']++;
                $by_day[$ymd]['events']++;
                if (isset($by_hour[$gio])) {
                    $by_hour[$gio]['events']++;
                }

                if ($la_don) {
                    $tong['orders']++;
                    $by_day[$ymd]['orders']++;
                    if (isset($by_hour[$gio])) {
                        $by_hour[$gio]['orders']++;
                    }
                }
            }

            fclose($handle);
        }

        // Giờ đông nhất tính theo ĐƠN, không theo lượt thao tác
        $gio_dinh = null;
        foreach ($by_hour as $h => $row) {
            if ($gio_dinh === null || $row['orders'] > $by_hour[$gio_dinh]['orders']) {
                $gio_dinh = $h;
            }
        }

        return [
            'by_hour' => $by_hour,
            'by_day' => $by_day,
            'total' => $tong,
            'peak_hour' => ($gio_dinh !== null && $by_hour[$gio_dinh]['orders'] > 0) ? $gio_dinh : null,
        ];
    }

    /**
     * Mục tiêu hôm nay, lấy hôm qua làm mốc.
     *
     * Vì sao lấy hôm qua chứ không phải một con số cố định: mỗi shop một quy
     * mô, áp chung một mốc thì shop nhỏ không bao giờ với tới còn shop lớn thì
     * đạt từ sáng. So với chính mình hôm qua là thước đo công bằng cho mọi shop.
     */
    public static function today_goal($hom_nay = '')
    {
        /*
         * Nhận được ngày tham chiếu để test gọi được.
         *
         * Hàm đọc thẳng đồng hồ thì chỉ chạy đúng đúng vào hôm nay và không
         * có cách nào kiểm bằng máy — mà đây là chỗ dễ sai (đếm nhầm thao tác
         * thành đơn, tính nhầm phần trăm).
         */
        $hom_nay = $hom_nay !== '' ? $hom_nay : date('Y-m-d');
        $hom_qua = date('Y-m-d', strtotime($hom_nay . ' -1 day'));

        $s = self::my_summary($hom_qua, $hom_nay);

        $nay = (int) ($s['by_day'][$hom_nay]['orders'] ?? 0);
        $qua = (int) ($s['by_day'][$hom_qua]['orders'] ?? 0);

        return [
            'today' => $nay,
            'yesterday' => $qua,
            'goal' => $qua,
            // Còn thiếu bao nhiêu đơn nữa mới bằng hôm qua
            'remaining' => max(0, $qua - $nay),
            'reached' => ($qua > 0 && $nay >= $qua),
            'percent' => $qua > 0 ? min(100, (int) round($nay / $qua * 100)) : ($nay > 0 ? 100 : 0),
        ];
    }

    /**
     * Đọc nhật ký của shop đang đăng nhập.
     *
     * @param array $args from, to, action, limit
     */
    public static function my_log(array $args = [])
    {
        $blog_id = get_current_blog_id();
        $from = (string) ($args['from'] ?? date('Y-m-d'));
        $to = (string) ($args['to'] ?? date('Y-m-d'));
        $action = (string) ($args['action'] ?? '');
        $limit = max(1, min(500, (int) ($args['limit'] ?? 200)));

        $rows = [];
        $dem = [];

        foreach (self::date_range($from, $to) as $ymd) {
            $file = self::log_file($blog_id, $ymd);
            if (!is_readable($file)) {
                continue;
            }

            $handle = fopen($file, 'r');
            if (!$handle) {
                continue;
            }

            while (($line = fgets($handle)) !== false) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }

                $log = json_decode($line, true);
                if (!is_array($log) || empty($log['action'])) {
                    continue;
                }

                $act = (string) $log['action'];
                $dem[$act] = ($dem[$act] ?? 0) + 1;

                if ($action !== '' && $act !== $action) {
                    continue;
                }

                $rows[] = $log;
            }

            fclose($handle);
        }

        usort($rows, static function ($a, $b) {
            return ($b['unix_timestamp'] ?? 0) <=> ($a['unix_timestamp'] ?? 0);
        });

        arsort($dem);

        return [
            'rows' => array_slice($rows, 0, $limit),
            'total' => count($rows),
            'counts' => $dem,
        ];
    }
}
