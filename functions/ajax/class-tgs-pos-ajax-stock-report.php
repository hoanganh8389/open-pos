<?php

defined('ABSPATH') || exit;

final class TGS_POS_Ajax_Stock_Report
{
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_stock_report', [__CLASS__, 'get_report']);
        add_action('wp_ajax_tgs_pos_stock_moved_skus', [__CLASS__, 'moved_skus']);
        // Màn "Kiểm hàng" trên điện thoại
        add_action('wp_ajax_tgs_pos_stock_lookup_code', [__CLASS__, 'lookup_code']);
        add_action('wp_ajax_tgs_pos_stock_check_marks', [__CLASS__, 'get_marks']);
        add_action('wp_ajax_tgs_pos_stock_check_mark', [__CLASS__, 'set_mark']);
    }

    /* ── Màn Kiểm hàng (điện thoại) ─────────────────────────────────────────
     *
     * DẤU "ĐÃ KIỂM" + GHI CHÚ: công cụ phụ để nhân viên tự đánh dấu khi đi kiểm
     * (vd "đếm được 1 thùng, vào kho tìm thêm"). Lưu ở MÁY CHỦ — option của
     * CHÍNH shop, theo ngày — để 2 chị kiểm bằng 2 máy vẫn thấy chung. Không đụng
     * sổ kho, không thêm bảng DB. Giữ 14 ngày gần nhất.
     *
     *   tgs_pos_stock_check_marks = { 'Y-m-d': { sku: {c:0|1, note, at} } }
     *   (KHÔNG lưu tên người bấm — chốt 28/09/2026 theo yêu cầu.)
     */
    const MARKS_OPTION = 'tgs_pos_stock_check_marks';
    const MARKS_KEEP_DAYS = 14;

    private static function guard()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Phiên đăng nhập đã hết.'], 403);
        }
    }

    private static function mark_date()
    {
        $d = sanitize_text_field(wp_unslash($_POST['date'] ?? ''));
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : current_time('Y-m-d');
    }

    private static function read_marks()
    {
        wp_cache_delete(self::MARKS_OPTION, 'options');
        $all = get_option(self::MARKS_OPTION, []);
        return is_array($all) ? $all : [];
    }

    public static function lookup_code()
    {
        self::guard();
        $code = sanitize_text_field(wp_unslash($_POST['code'] ?? ''));
        $code = trim(preg_replace('/[\x00-\x1f\x7f]/', '', $code));
        if ($code === '') {
            wp_send_json_error(['message' => 'Chưa có mã.']);
        }
        $row = TGS_POS_Stock_Report_Service::lookup_code($code);
        if (!$row) {
            wp_send_json_error(['message' => 'Không tìm thấy mã hàng cho mã vạch "' . $code . '".', 'not_found' => true]);
        }
        $marks = self::read_marks()[self::mark_date()] ?? [];
        $row['mark'] = $marks[$row['sku']] ?? null;
        wp_send_json_success(['row' => $row]);
    }

    public static function get_marks()
    {
        self::guard();
        $date = self::mark_date();
        wp_send_json_success(['date' => $date, 'marks' => (object) (self::read_marks()[$date] ?? [])]);
    }

    /** Đặt dấu đã kiểm / ghi chú cho một mã. Chỉ đổi khoá được gửi lên (checked và/hoặc note). */
    public static function set_mark()
    {
        self::guard();
        global $wpdb;
        $date = self::mark_date();
        $sku = sanitize_text_field(wp_unslash($_POST['sku'] ?? ''));
        if ($sku === '') {
            wp_send_json_error(['message' => 'Thiếu mã hàng.']);
        }

        $lock = substr('tgs_sck_' . md5($wpdb->dbname . '|' . get_current_blog_id()), 0, 60);
        $locked = (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)) === 1;
        try {
            $all = self::read_marks();
            // Dọn ngày cũ
            $cut = gmdate('Y-m-d', strtotime(current_time('Y-m-d')) - self::MARKS_KEEP_DAYS * DAY_IN_SECONDS);
            foreach (array_keys($all) as $d) {
                if ($d < $cut) {
                    unset($all[$d]);
                }
            }
            $m = is_array($all[$date][$sku] ?? null) ? $all[$date][$sku] : ['c' => 0, 'note' => ''];
            if (isset($_POST['checked'])) {
                $m['c'] = !empty($_POST['checked']) && $_POST['checked'] !== '0' ? 1 : 0;
            }
            if (isset($_POST['note'])) {
                $m['note'] = mb_substr(sanitize_textarea_field(wp_unslash($_POST['note'])), 0, 500);
            }
            unset($m['by']); // dữ liệu cũ (nếu có) cũng bỏ tên người bấm
            $m['at'] = current_time('H:i');
            if (empty($m['c']) && trim((string) $m['note']) === '') {
                unset($all[$date][$sku]);
            } else {
                $all[$date][$sku] = $m;
            }
            update_option(self::MARKS_OPTION, $all, false);
        } finally {
            if ($locked) {
                $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
            }
        }
        wp_send_json_success(['sku' => $sku, 'mark' => $all[$date][$sku] ?? null]);
    }

    /**
     * Nút "Kiểm đặc biệt": các mã có phát sinh ở sổ kho trong kỳ (mặc định hôm nay).
     * Cùng cách phân loại với màn "Sổ kho theo mặt hàng".
     */
    public static function moved_skus()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Phiên đăng nhập đã hết.'], 403);
        }
        if (!class_exists('TGS_POS_BCTK_Sales_Service') || !method_exists('TGS_POS_BCTK_Sales_Service', 'moved_skus')) {
            wp_send_json_error(['message' => 'Chưa nạp được dữ liệu sổ kho.']);
        }
        $today = current_time('Y-m-d');
        $from = sanitize_text_field(wp_unslash($_POST['from'] ?? $today));
        $to = sanitize_text_field(wp_unslash($_POST['to'] ?? $today));
        wp_send_json_success([
            'from'  => $from,
            'to'    => $to,
            'items' => (object) TGS_POS_BCTK_Sales_Service::moved_skus($from, $to),
        ]);
    }

    public static function get_report()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Phiên đăng nhập đã hết.'], 403);
        }

        $search = isset($_POST['search']) ? sanitize_text_field(wp_unslash($_POST['search'])) : '';
        $rows = TGS_POS_Stock_Report_Service::get_rows(get_current_blog_id(), $search);
        wp_send_json_success([
            'rows' => $rows,
            'shop' => get_bloginfo('name'),
        ]);
    }
}

TGS_POS_Ajax_Stock_Report::init();
