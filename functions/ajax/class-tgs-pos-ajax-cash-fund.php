<?php
/**
 * AJAX cho SỔ QUỸ TIỀN MẶT của shop.
 *
 * Mọi endpoint đều là wp_ajax_ (không có nopriv): quỹ két là số liệu nội bộ,
 * khách vào web không có việc gì phải đọc được.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Ajax_Cash_Fund
{
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_cash_fund_state', [__CLASS__, 'state']);
        add_action('wp_ajax_tgs_pos_cash_fund_add_entry', [__CLASS__, 'add_entry']);
        add_action('wp_ajax_tgs_pos_cash_fund_delete_entry', [__CLASS__, 'delete_entry']);
        add_action('wp_ajax_tgs_pos_cash_fund_save_settings', [__CLASS__, 'save_settings']);
        add_action('wp_ajax_tgs_pos_cash_fund_export', [__CLASS__, 'export']);
    }

    /**
     * Chặn cửa: CHỈ kiểm tra nonce, đúng như mọi endpoint khác của POS.
     *
     * ── VÌ SAO KHÔNG KIỂM TRA QUYỀN ─────────────────────────────────────────
     * Vào bán được ở POS là được dùng đủ mọi màn của POS, kể cả tài khoản quyền
     * thấp nhất — sổ quỹ cũng là việc hằng ngày của nhân viên đứng quầy.
     *
     * Bản trước có thêm current_user_can('read'), và nó chặn nhầm ngay: tài
     * khoản shop trên site con nhiều khi không phải "thành viên" của site đó
     * theo cách WordPress hiểu, nên trượt ngay ở dòng kiểm tra, ra đúng dòng
     * chữ đỏ "Bạn không có quyền xem sổ quỹ".
     *
     * An toàn vẫn còn: mọi endpoint đều là wp_ajax_ (không có nopriv) nên khách
     * vãng lai không gọi được, cộng thêm nonce chỉ cấp cho trang POS.
     */
    private static function guard()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        /*
         * Sổ quỹ đang tắt thì chặn luôn ở đây, không chỉ ẩn menu và chặn trang.
         * Endpoint vẫn đăng ký (để bật lại là chạy ngay) nhưng không được phép
         * ghi thêm bút toán vào một cuốn sổ mà shop không còn nhìn thấy — dữ
         * liệu ghi lúc đó không ai đối chiếu, bật lại là sai sổ.
         */
        if (function_exists('tgs_pos_cash_fund_enabled') && !tgs_pos_cash_fund_enabled()) {
            wp_send_json_error([
                'message' => 'Tính năng quản lý quỹ đang tạm tắt ở phiên bản này.',
            ], 403);
        }

        if (!class_exists('TGS_POS_Cash_Fund_Service')) {
            wp_send_json_error(['message' => 'Chưa nạp được module sổ quỹ.'], 500);
        }
    }

    /**
     * [2026-11-25 Võ Hoàng] Dữ liệu đưa vào TGS_POS_Cash_Fund_Service::add_entry() từ ô gửi lên — dùng chung cho AJAX này và REST
     * tgs-pos/v1/cash-fund/entries của màn React (TGS_POS_Quy_Rest), để hai đường kiểm và ghi y hệt nhau.
     */
    public static function entry_input(array $src)
    {
        return [
            'entry_type' => (string) ($src['entry_type'] ?? ''),
            'amount'     => (float) preg_replace('/[^0-9.]/', '', (string) ($src['amount'] ?? '0')),
            'entry_date' => (string) ($src['entry_date'] ?? ''),
            'note'       => (string) ($src['note'] ?? ''),
        ];
    }

    /**
     * [2026-11-25 Võ Hoàng] Lưu cài đặt sổ quỹ (ngày mở sổ, mốc nhắc) — dùng chung cho AJAX này và REST
     * tgs-pos/v1/cash-fund/settings. Ngày mở sổ sai thì trả WP_Error và KHÔNG lưu mốc nhắc (như trước).
     *
     * @return true|WP_Error
     */
    public static function apply_settings(array $src)
    {
        $open_date = sanitize_text_field((string) ($src['open_date'] ?? ''));
        if ($open_date !== '') {
            $saved = TGS_POS_Cash_Fund_Service::set_open_date($open_date);
            if (is_wp_error($saved)) {
                return $saved;
            }
        }

        TGS_POS_Cash_Fund_Service::save_settings(
            (float) preg_replace('/[^0-9.]/', '', (string) ($src['alert_amount'] ?? '0')),
            (int) ($src['alert_days'] ?? 0)
        );

        return true;
    }

    public static function state()
    {
        self::guard();

        $from = sanitize_text_field((string) ($_POST['from'] ?? ''));
        $to = sanitize_text_field((string) ($_POST['to'] ?? ''));

        wp_send_json_success(TGS_POS_Cash_Fund_Service::get_state($from, $to));
    }

    public static function add_entry()
    {
        self::guard();

        $result = TGS_POS_Cash_Fund_Service::add_entry(self::entry_input($_POST));

        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }

        // Trả luôn state mới để màn hình khỏi phải gọi thêm một vòng nữa
        wp_send_json_success([
            'entry' => $result,
            'state' => TGS_POS_Cash_Fund_Service::get_state(
                sanitize_text_field((string) ($_POST['from'] ?? '')),
                sanitize_text_field((string) ($_POST['to'] ?? ''))
            ),
        ]);
    }

    public static function delete_entry()
    {
        self::guard();

        $result = TGS_POS_Cash_Fund_Service::delete_entry((int) ($_POST['entry_id'] ?? 0));

        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }

        wp_send_json_success([
            'state' => TGS_POS_Cash_Fund_Service::get_state(
                sanitize_text_field((string) ($_POST['from'] ?? '')),
                sanitize_text_field((string) ($_POST['to'] ?? ''))
            ),
        ]);
    }

    public static function save_settings()
    {
        self::guard();

        $saved = self::apply_settings($_POST);
        if (is_wp_error($saved)) {
            wp_send_json_error(['message' => $saved->get_error_message()]);
        }

        wp_send_json_success([
            'state' => TGS_POS_Cash_Fund_Service::get_state(
                sanitize_text_field((string) ($_POST['from'] ?? '')),
                sanitize_text_field((string) ($_POST['to'] ?? ''))
            ),
        ]);
    }

    /**
     * Xuất Excel.
     *
     * Dùng đúng cách các màn khác trong POS đang xuất: một file .xls thực chất
     * là bảng HTML. Không cần thư viện, Excel mở được, và giữ nguyên dấu tiếng
     * Việt nhờ khai charset utf-8.
     */
    public static function export()
    {
        // Không kiểm tra quyền, xem chú thích ở guard()
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        // Sổ quỹ đang tắt thì cũng không xuất được file — xem tgs_pos_cash_fund_enabled()
        if (function_exists('tgs_pos_cash_fund_enabled') && !tgs_pos_cash_fund_enabled()) {
            wp_die('Tính năng quản lý quỹ đang tạm tắt ở phiên bản này.');
        }

        if (!class_exists('TGS_POS_Cash_Fund_Service')) {
            wp_die('Chưa nạp được module sổ quỹ.');
        }

        $state = TGS_POS_Cash_Fund_Service::get_state(
            sanitize_text_field((string) ($_REQUEST['from'] ?? '')),
            sanitize_text_field((string) ($_REQUEST['to'] ?? ''))
        );

        $filename = 'so-quy-' . sanitize_title(get_bloginfo('name')) . '-'
            . str_replace('-', '', $state['from']) . '-' . str_replace('-', '', $state['to']) . '.xls';

        if (ob_get_length()) {
            ob_end_clean();
        }

        nocache_headers();
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename=' . $filename);

        echo '<html><head><meta charset="utf-8"></head><body>';

        echo '<h3>SỔ QUỸ TIỀN MẶT — ' . esc_html(get_bloginfo('name')) . '</h3>';
        echo '<p>Kỳ: ' . esc_html(self::vn_date($state['from'])) . ' đến ' . esc_html(self::vn_date($state['to'])) . '</p>';
        echo '<p>Ngày mở sổ: ' . esc_html(self::vn_date($state['open_date'])) . '</p>';
        echo '<p>Tiền mặt đang giữ trong két: ' . esc_html(self::money($state['balance'])) . 'đ</p>';
        echo '<p>Tình trạng: ' . esc_html($state['status']['label']) . '</p>';

        echo '<h4>1. Sổ quỹ theo ngày</h4>';
        echo '<table border="1"><tr>'
            . '<th>Ngày</th><th>Tồn đầu ngày</th><th>Doanh thu tiền mặt</th><th>Thu tiền thủ công</th>'
            . '<th>Hoàn tiền khách</th><th>Nộp tiền ngân hàng</th><th>Chi tiền thủ công</th><th>Tồn cuối ngày</th></tr>';
        foreach (array_reverse($state['book']) as $row) {
            echo '<tr>'
                . '<td>' . esc_html(self::vn_date($row['date'])) . '</td>'
                . '<td>' . esc_html(self::money($row['opening'])) . '</td>'
                . '<td>' . esc_html(self::money($row['cash_sale'])) . '</td>'
                . '<td>' . esc_html(self::money($row['manual_in'])) . '</td>'
                . '<td>' . esc_html(self::money($row['cash_refund'])) . '</td>'
                . '<td>' . esc_html(self::money($row['deposit'])) . '</td>'
                . '<td>' . esc_html(self::money($row['manual_out'])) . '</td>'
                . '<td>' . esc_html(self::money($row['closing'])) . '</td>'
                . '</tr>';
        }
        echo '</table>';

        echo '<h4>2. Lịch sử quỹ</h4>';
        echo '<table border="1"><tr>'
            . '<th>Mã</th><th>Ngày</th><th>Loại</th><th>Vào quỹ</th><th>Ra quỹ</th>'
            . '<th>Diễn giải</th><th>Người ghi</th></tr>';
        foreach ($state['entries'] as $entry) {
            $is_out = (int) $entry['direction'] === TGS_POS_Cash_Fund_Service::DIR_OUT;
            echo '<tr>'
                . '<td>' . esc_html($entry['entry_code']) . '</td>'
                . '<td>' . esc_html(self::vn_date($entry['entry_date'])) . '</td>'
                . '<td>' . esc_html($entry['type_label']) . '</td>'
                . '<td>' . esc_html($is_out ? '' : self::money($entry['amount'])) . '</td>'
                . '<td>' . esc_html($is_out ? self::money($entry['amount']) : '') . '</td>'
                . '<td>' . esc_html($entry['note']) . '</td>'
                . '<td>' . esc_html($entry['user_name']) . '</td>'
                . '</tr>';
        }
        echo '</table>';

        echo '<h4>3. Phiếu chuyển quỹ đi ngân hàng</h4>';
        echo '<table border="1"><tr><th>Mã phiếu</th><th>Ngày</th><th>Số tiền</th><th>Diễn giải</th></tr>';
        foreach ($state['vouchers'] as $voucher) {
            echo '<tr>'
                . '<td>' . esc_html($voucher['code']) . '</td>'
                . '<td>' . esc_html(self::vn_date($voucher['date'])) . '</td>'
                . '<td>' . esc_html(self::money($voucher['amount'])) . '</td>'
                . '<td>' . esc_html($voucher['note']) . '</td>'
                . '</tr>';
        }
        echo '</table>';

        echo '<p>Xuất lúc ' . esc_html(current_time('d/m/Y H:i')) . ' bởi '
            . esc_html(wp_get_current_user()->display_name) . '</p>';
        echo '</body></html>';
        exit;
    }

    private static function money($value)
    {
        return number_format((float) $value, 0, ',', '.');
    }

    private static function vn_date($date)
    {
        $time = strtotime((string) $date);

        return $time ? date_i18n('d/m/Y', $time) : (string) $date;
    }
}

TGS_POS_Ajax_Cash_Fund::init();
