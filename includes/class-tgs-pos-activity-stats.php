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

    /**
     * MỐC CÔNG BỐ với shop — cố ý TRỎ THẲNG vào LOG_START.
     *
     * Trước đây hai mốc lệch nhau một ngày: máy đọc từ 23/08 nhưng màn hình
     * nói 22/08. Thành ra shop mở trang ngày 23 sẽ thấy ô "Từ ngày" là 22 mà
     * hôm đó trống trơn — nhìn như bị mất số liệu, hoặc tệ hơn là như bị tính
     * thiếu một ngày công.
     *
     * Nay chỉ còn MỘT mốc: đọc từ đâu thì nói từ đó. Giữ tên hằng số này để
     * chỗ nào cần "ngày nói với shop" vẫn đọc đúng chữ, nhưng nó không được
     * mang giá trị riêng nữa.
     */
    const ANNOUNCE_FROM = self::LOG_START;

    /** Hành động tính là "bán được hàng thật" */
    const ACTION_ORDER = 'order_create';

    /**
     * Ca làm việc mong muốn — dùng để đo mức phủ ca.
     *
     * Lấy theo giờ mở cửa in trên bill (7h–21h30). Đây là MỐC ĐỀ NGHỊ, không
     * phải luật: shop mở muộn hơn không có nghĩa là sai, chỉ là phần mềm chưa
     * được dùng suốt ca.
     */
    const SHIFT_START = 7;
    const SHIFT_END = 21;

    /**
     * Nghỉ quá ngần này phút thì tính là một phiên mới.
     *
     * Nhật ký chỉ ghi từng thao tác rời rạc, không ghi "mở" và "đóng" phần
     * mềm. Muốn ước lượng thời lượng dùng thì phải gom thao tác thành phiên:
     * hai thao tác cách nhau vài phút là cùng một phiên đang làm việc, cách
     * nhau nửa tiếng thì rõ ràng đã nghỉ giữa chừng.
     *
     * Cộng thêm GRACE_MINUTES cho phiên chỉ có một thao tác — không thì mở
     * phần mềm ra tạo đúng một đơn sẽ bị tính là 0 phút.
     */
    const SESSION_GAP_MINUTES = 30;
    const GRACE_MINUTES = 5;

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
        return self::log_dir($blog_id) . '/' . self::doi_dinh_dang_ngay($ymd) . '.jsonl';
    }

    /**
     * Đổi 'Y-m-d' sang 'd.m.Y' — thuần đổi cách viết một ngày.
     *
     * Khai múi giờ tường minh chứ không mượn múi giờ mặc định của tiến trình:
     * ở đây không có giờ giấc gì cả, chỉ có ngày, nên phải nói rõ là phép này
     * KHÔNG chịu ảnh hưởng của múi giờ. Cách cũ ghép strtotime() với date() thì
     * đúng nhờ hai vế triệt tiêu nhau — đúng do tình cờ, và đọc không ra.
     */
    private static function doi_dinh_dang_ngay($ymd)
    {
        try {
            $d = new DateTimeImmutable((string) $ymd . ' 00:00:00', new DateTimeZone('UTC'));
        } catch (Exception $e) {
            return '';
        }

        return $d->format('d.m.Y');
    }

    /**
     * Dãy ngày, đã cắt phần trước ngày bắt đầu ghi nhật ký.
     */
    public static function date_range($from, $to)
    {
        $from = max((string) $from, self::LOG_START);

        /*
         * Đếm ngày trong một múi giờ khai rõ, không mượn múi giờ mặc định.
         *
         * Đây là phép đếm NGÀY, không dính gì tới giờ giấc — nói rõ ra thì
         * người đọc sau không phải tự hỏi con số này theo giờ nào.
         */
        try {
            $utc = new DateTimeZone('UTC');
            $cur = new DateTimeImmutable($from . ' 00:00:00', $utc);
            $end = new DateTimeImmutable((string) $to . ' 00:00:00', $utc);
        } catch (Exception $e) {
            return [];
        }

        if ($cur > $end) {
            return [];
        }

        $days = [];
        while ($cur <= $end) {
            $days[] = $cur->format('Y-m-d');

            if (count($days) >= self::MAX_DAYS) {
                break;
            }

            $cur = $cur->modify('+1 day');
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
            $ma = trim((string) ($row['tgs_site_code'] ?? ''));

            /*
             * CHỈ LẤY SITE CÓ MÃ SHOP.
             *
             * Trong mạng còn site kho, site mẫu và mấy site dựng để thử — chúng
             * không có mã shop và cũng không bán hàng. Để chúng lẫn vào thì
             * shop thật nhìn thấy một cái tên lạ đứng trên mình, và con số
             * "bao nhiêu shop đang hoạt động" cũng sai.
             */
            if ($ma === '') {
                continue;
            }

            $out[$blog_id] = [
                'blog_id' => $blog_id,
                'site_code' => $ma,
                'name' => (string) get_blog_option($blog_id, 'blogname', ''),
            ];
        }

        return $out;
    }

    /* ---------------------------------------------------------------------
     * Bảng xếp hạng
     * ------------------------------------------------------------------ */

    /**
     * Bức tranh hoạt động chung của các shop.
     *
     * ── CHỈ SO GIỜ DÙNG VÀ LƯỢT THAO TÁC, KHÔNG SO SỐ ĐƠN ───────────────
     *
     * Số đơn phụ thuộc vào lượng khách của từng shop — shop ở chợ đông và
     * shop trong ngõ không thể đặt cạnh nhau. Đem số đơn ra so thì shop bán ít
     * mà chịu khó dùng phần mềm lại thành người đứng cuối, đúng những shop
     * đang cố gắng nhất lại nản nhất.
     *
     * Giờ dùng và lượt thao tác thì khác: nó đo CÔNG SỨC bỏ ra với phần mềm
     * mới, thứ mà shop nào cũng tự quyết được, không phụ thuộc khách đông hay
     * vắng.
     *
     * Vì thế bảng này KHÔNG mang trường số đơn. Số đơn của chính shop lấy ở
     * my_summary() — dữ liệu riêng, không phải để đặt cạnh shop khác.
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
            $events = 0;
            $phut = 0;

            foreach ($days as $ymd) {
                $file = self::log_file($blog_id, $ymd);
                if (!is_readable($file)) {
                    continue;
                }

                $handle = fopen($file, 'r');
                if (!$handle) {
                    continue;
                }

                $moc = [];
                while (($line = fgets($handle)) !== false) {
                    if (trim($line) === '') {
                        continue;
                    }

                    $events++;

                    /*
                     * Chỉ cần mốc thời gian để gom phiên. Lấy bằng regex thay
                     * vì json_decode cả dòng: một ngày của shop đông khách có
                     * hàng nghìn dòng, giải mã hết thì tốn gấp mấy lần.
                     */
                    if (preg_match('/"unix_timestamp":(\d+)/', $line, $m)) {
                        $moc[] = (int) $m[1];
                    }
                }

                fclose($handle);

                $phut += self::session_minutes($moc);
            }

            if ($events === 0) {
                continue;
            }

            $rows[] = [
                'blog_id' => $blog_id,
                'site_code' => $shop['site_code'],
                'name' => $shop['name'],
                'minutes' => $phut,
                'hours' => round($phut / 60, 1),
                'events' => $events,
            ];
        }

        /*
         * Xếp theo GIỜ DÙNG, lượt thao tác chỉ để phá thế hoà. Không xếp theo
         * số đơn — xem phần đầu hàm.
         */
        usort($rows, static function ($a, $b) {
            if ($a['minutes'] !== $b['minutes']) {
                return $b['minutes'] <=> $a['minutes'];
            }

            return $b['events'] <=> $a['events'];
        });

        $data = [
            'rows' => $rows,
            'from' => $from,
            'to' => $to,
            'shop_count' => count($rows),
            'total_minutes' => array_sum(array_column($rows, 'minutes')),
            'total_events' => array_sum(array_column($rows, 'events')),
            'built_at' => current_time('mysql'),
        ];

        if (is_multisite()) {
            set_site_transient($key, $data, self::CACHE_TTL);
        } else {
            set_transient($key, $data, self::CACHE_TTL);
        }

        return $data;
    }

    /**
     * Gom mốc thời gian thành phiên rồi cộng số phút.
     *
     * Tách riêng để leaderboard() và my_summary() dùng CHUNG một cách tính —
     * hai cách tính khác nhau thì shop thấy giờ của mình ở hai chỗ hai số.
     */
    public static function session_minutes(array $moc)
    {
        if (empty($moc)) {
            return 0;
        }

        sort($moc);

        $phut = 0;
        $dau = $moc[0];
        $truoc = $moc[0];

        foreach ($moc as $t) {
            if (($t - $truoc) > self::SESSION_GAP_MINUTES * 60) {
                $phut += max(self::GRACE_MINUTES, (int) round(($truoc - $dau) / 60));
                $dau = $t;
            }
            $truoc = $t;
        }

        return $phut + max(self::GRACE_MINUTES, (int) round(($truoc - $dau) / 60));
    }

    /**
     * MỨC TƯƠNG TÁC của một shop — thay cho con số thứ hạng.
     *
     * Vì sao không hiện "#2 trên 70 shop": đây không phải cuộc đua. Một con số
     * thứ hạng biến việc dùng phần mềm thành thi đấu, và shop đứng cuối bảng
     * thì nản chứ không cố thêm. Mức tương tác nói đúng điều cần nói — shop
     * đang dùng nhiều hay ít — mà không đặt shop nào lên trên shop nào.
     *
     * Chia theo vị trí tương đối trong nhóm đang hoạt động, không theo con số
     * tuyệt đối: shop lớn và shop nhỏ có quy mô khác hẳn nhau.
     */
    public static function activity_band(array $board, $blog_id)
    {
        $me = self::my_row($board, $blog_id);

        if (!$me || (int) $me['minutes'] === 0) {
            return [
                'key' => 'none',
                'label' => 'Chưa dùng',
                'hint' => 'Shop chưa mở phần mềm mới lần nào trong khoảng này',
                'color' => 'gray',
            ];
        }

        /*
         * Tính theo GIỜ DÙNG, không theo số đơn: số đơn phụ thuộc lượng khách,
         * còn giờ dùng là công sức shop tự bỏ ra. Xem đầu hàm leaderboard().
         */
        $tong = max(1, count($board['rows']));
        $tren = 0;
        foreach ($board['rows'] as $row) {
            if ((int) $row['minutes'] > (int) $me['minutes']) {
                $tren++;
            }
        }

        $vi_tri = $tren / $tong;

        if ($vi_tri <= 0.25) {
            return [
                'key' => 'high',
                'label' => 'Rất tích cực',
                'hint' => 'Shop nằm trong nhóm dùng phần mềm mới đều nhất',
                'color' => 'emerald',
            ];
        }

        if ($vi_tri <= 0.6) {
            return [
                'key' => 'mid',
                'label' => 'Đều đặn',
                'hint' => 'Shop dùng phần mềm mới tương đương mặt bằng chung',
                'color' => 'indigo',
            ];
        }

        return [
            'key' => 'low',
            'label' => 'Còn ít',
            'hint' => 'Shop có dùng nhưng chưa nhiều — mở phần mềm suốt ca là số sẽ lên',
            'color' => 'amber',
        ];
    }

    /** Dòng của một shop trong danh sách hoạt động */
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

        // Mốc thời gian từng thao tác, gom theo ngày — để tính thời lượng phiên
        $moc = [];

        /*
         * Đơn gần nhất lấy ở đây chứ không lấy từ leaderboard(): bảng kia là
         * dữ liệu SO SÁNH giữa các shop và cố ý không mang số đơn nữa.
         */
        $don_gan_nhat = '';

        foreach (self::date_range($from, $to) as $ymd) {
            $by_day[$ymd] = ['events' => 0, 'orders' => 0];
            $moc[$ymd] = [];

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
                $ts = (int) ($log['unix_timestamp'] ?? 0);
                // wp_date: đổi epoch ra giờ ĐỊA PHƯƠNG. date() ở đây cho giờ
                // UTC, cả biểu đồ khung giờ bị đẩy sớm 7 tiếng — ca 8h–18h
                // hiện thành 1h–11h sáng.
                $gio = (int) wp_date('G', $ts ?: time());

                if ($ts > 0) {
                    $moc[$ymd][] = $ts;
                }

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

                    $at = (string) ($log['timestamp'] ?? '');
                    if ($at > $don_gan_nhat) {
                        $don_gan_nhat = $at;
                    }
                }
            }

            fclose($handle);
        }

        /*
         * Ước lượng thời lượng dùng phần mềm.
         *
         * Nhật ký chỉ ghi từng thao tác rời rạc, KHÔNG ghi lúc mở và lúc đóng
         * phần mềm — nên không có con số "đã dùng bao nhiêu tiếng" nào là
         * chính xác tuyệt đối. Cách gần đúng và giải thích được: gom thao tác
         * thành phiên, nghỉ quá SESSION_GAP_MINUTES thì coi là phiên mới.
         *
         * Nói rõ đây là ƯỚC LƯỢNG trên màn hình, đừng trưng ra như số đo thật.
         */
        $tong_phut = 0;
        foreach ($by_day as $ymd => &$ngay) {
            $ngay += ['minutes' => 0, 'first_at' => '', 'last_at' => '', 'hours_active' => 0];

            $ds = $moc[$ymd] ?? [];
            if (empty($ds)) {
                continue;
            }

            sort($ds);

            $ngay['first_at'] = wp_date('H:i', $ds[0]);
            $ngay['last_at'] = wp_date('H:i', $ds[count($ds) - 1]);

            $gio_co = [];
            foreach ($ds as $t) {
                $gio_co[(int) wp_date('G', $t)] = true;
            }
            $ngay['hours_active'] = count($gio_co);

            // Dùng chung cách tính với leaderboard(), không chép lại công thức
            $phut = self::session_minutes($ds);

            $ngay['minutes'] = $phut;
            $tong_phut += $phut;
        }
        unset($ngay);

        // Giờ đông nhất tính theo ĐƠN, không theo lượt thao tác
        $gio_dinh = null;
        foreach ($by_hour as $h => $row) {
            if ($gio_dinh === null || $row['orders'] > $by_hour[$gio_dinh]['orders']) {
                $gio_dinh = $h;
            }
        }

        /*
         * Mức phủ ca: bao nhiêu giờ trong ca làm việc có thao tác trên phần
         * mềm. Đây là con số trả lời câu "shop có mở phần mềm suốt ca không",
         * chứ không phải "shop có bận không".
         */
        $gio_trong_ca = 0;
        for ($h = self::SHIFT_START; $h <= self::SHIFT_END; $h++) {
            if ($by_hour[$h]['events'] > 0) {
                $gio_trong_ca++;
            }
        }
        $ca_dai = self::SHIFT_END - self::SHIFT_START + 1;

        return [
            'by_hour' => $by_hour,
            'by_day' => $by_day,
            'total' => $tong,
            'peak_hour' => ($gio_dinh !== null && $by_hour[$gio_dinh]['orders'] > 0) ? $gio_dinh : null,
            'minutes' => $tong_phut,
            'hours' => round($tong_phut / 60, 1),
            'shift_hours_covered' => $gio_trong_ca,
            'shift_hours_total' => $ca_dai,
            'shift_percent' => $ca_dai > 0 ? (int) round($gio_trong_ca / $ca_dai * 100) : 0,
            'last_order_at' => $don_gan_nhat,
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
        // current_time: từ 00h đến 07h sáng, date('Y-m-d') vẫn còn là hôm qua
        $hom_nay = $hom_nay !== '' ? $hom_nay : current_time('Y-m-d');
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
        $from = (string) ($args['from'] ?? current_time('Y-m-d'));
        $to = (string) ($args['to'] ?? current_time('Y-m-d'));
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
