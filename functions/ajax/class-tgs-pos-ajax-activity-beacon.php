<?php

/**
 * NHẬN LÔ SỰ KIỆN TỪ TRÌNH DUYỆT.
 *
 * Tìm sản phẩm giờ chạy trong RAM nên server không còn thấy gì — muốn biết
 * nhân viên gõ gì thì phải để trình duyệt gửi lên. Nó gom lại rồi bắn theo lô
 * bằng sendBeacon (xem assets/js/pos-activity-beacon.js).
 *
 * ── ĐIỂM NHẬN NÀY PHẢI NHẸ ──────────────────────────────────────────────────
 *
 * Nó chạy xen giữa lúc nhân viên đang bán. Nên:
 *   • Không truy vấn gì thêm ngoài những gì logger vốn đã làm.
 *   • Ghi cả lô bằng MỘT lần mở file (log_many).
 *   • Trả lời rỗng và thoát ngay — sendBeacon không đọc phản hồi.
 *
 * ── VÌ SAO PHẢI CÓ DANH SÁCH TRẮNG ──────────────────────────────────────────
 *
 * Điểm nhận này cho phép trình duyệt tự khai tên sự kiện. Không chặn thì bất
 * kỳ ai đăng nhập được cũng bơm được hàng nghìn dòng với tên tuỳ ý vào nhật
 * ký — vừa phình file vừa làm bẩn mọi báo cáo đọc từ đó.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Ajax_Activity_Beacon
{
    /** Chỉ nhận đúng những sự kiện trình duyệt có việc phải gửi */
    const ALLOWED = [
        'product_search',
        'order_list_view',
        'dashboard_open',
        'cskh_view',
        'page_open',
        'order_reopen',
        // Màn gửi hoá đơn thuế — việc không quay lại được, phải có dấu vết
        'tax_list_view',
        'tax_resend',
        'tax_pdf_view',
        // Phiếu nội bộ và danh sách phiếu hoàn
        'internal_transfer_list_view',
        'internal_transfer_detail_view',
        'return_list_view',
    ];

    /** Trần số dòng nhận một lần — bộ đệm bên kia tối đa 200 */
    const MAX_EVENTS = 200;

    /** Từ khoá dài hơn thế này thì cắt: log là để đọc, không phải để chứa */
    const MAX_TERM = 120;

    public static function init()
    {
        add_action('wp_ajax_tgs_pos_log_activity_batch', [__CLASS__, 'receive']);
    }

    public static function receive()
    {
        /*
         * sendBeacon không đọc được phản hồi, nên mọi đường thoát đều kết thúc
         * bằng một 204 rỗng. Trả JSON lỗi ở đây chẳng ai đọc, chỉ tốn byte.
         */
        if (!check_ajax_referer('tmd_pos_nonce', 'nonce', false)) {
            self::done();
        }

        if (!is_user_logged_in() || !class_exists('TGS_POS_Activity_Logger')) {
            self::done();
        }

        $raw = isset($_POST['events']) ? wp_unslash($_POST['events']) : '';
        $events = json_decode((string) $raw, true);

        if (!is_array($events) || empty($events)) {
            self::done();
        }

        $clean = [];
        foreach (array_slice($events, 0, self::MAX_EVENTS) as $event) {
            $one = self::sanitize_event($event);
            if ($one !== null) {
                $clean[] = $one;
            }
        }

        if (!empty($clean)) {
            TGS_POS_Activity_Logger::instance()->log_many($clean);
        }

        self::done();
    }

    /** Lọc một sự kiện; trả null nếu không nhận */
    private static function sanitize_event($event)
    {
        if (!is_array($event) || empty($event['action'])) {
            return null;
        }

        $action = sanitize_key((string) $event['action']);
        if (!in_array($action, self::ALLOWED, true)) {
            return null;
        }

        $in = isset($event['data']) && is_array($event['data']) ? $event['data'] : [];
        $data = [];

        if ($action === 'product_search') {
            $term = trim(sanitize_text_field((string) ($in['term'] ?? '')));
            if ($term === '') {
                return null;
            }

            $data = [
                'term' => mb_substr($term, 0, self::MAX_TERM),
                'results' => max(0, (int) ($in['results'] ?? 0)),
                // Có chọn được hàng từ lần tìm này không
                'picked' => !empty($in['picked']) ? 1 : 0,
            ];
        } else {
            /*
             * `source` là NƠI BẤM (nút nào trên màn bán hàng, hay từ menu) —
             * đây mới là thứ trả lời câu "nhân viên quen dùng đường nào".
             * `page` để phân biệt mấy trang tiện ích gom chung vào page_open.
             */
            $data = [
                'order_id' => max(0, (int) ($in['order_id'] ?? 0)),
                'page' => sanitize_key((string) ($in['page'] ?? '')),
                'source' => sanitize_key((string) ($in['source'] ?? '')),
            ];
        }

        return [
            'action' => $action,
            'data' => $data,
            'at' => (int) ($event['at'] ?? 0),
        ];
    }

    private static function done()
    {
        status_header(204);
        exit;
    }
}

TGS_POS_Ajax_Activity_Beacon::init();
