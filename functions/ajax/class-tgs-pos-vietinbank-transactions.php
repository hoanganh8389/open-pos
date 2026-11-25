<?php

defined('ABSPATH') || exit;

/**
 * Tab Quản lý giao dịch thanh toán — liệt kê GD VietinBank MAP theo khoảng ngày
 * với phân trang. Tái sử dụng wrapper `TTCK_VietinBank_API` của plugin
 * thanh-toan-chuyen-khoan (đã có sẵn `get_token()` auto refresh + retry-on-401).
 *
 * Luồng:
 *   1. Đọc config VietinBank từ wp_options['ttck'].
 *   2. Lấy token (cache 50' transient).
 *   3. Search GD theo start_date/end_date/page/size.
 *   4. Rút list transactions từ response (BFS + recursive — fix đồng bộ với
 *      tab admin của thanh-toan-chuyen-khoan để chịu được mọi key API).
 *   5. Trả JSON: rows + total + page + size.
 */
final class TGS_POS_VietinBank_Transactions
{
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_vtb_list_transactions', [__CLASS__, 'list_transactions']);
        add_action('wp_ajax_nopriv_tgs_pos_vtb_list_transactions', [__CLASS__, 'list_transactions']);
    }

    public static function list_transactions()
    {
        check_ajax_referer('tgs_pos_vtb_list_transactions', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Chưa đăng nhập.'], 403);
        }

        $start = isset($_POST['start_date']) ? sanitize_text_field(wp_unslash($_POST['start_date'])) : '';
        $end   = isset($_POST['end_date'])   ? sanitize_text_field(wp_unslash($_POST['end_date']))   : '';
        $page  = isset($_POST['page']) ? max(0, intval($_POST['page'])) : 0;
        $size  = isset($_POST['size']) ? max(1, min(100, intval($_POST['size']))) : 50;

        $result = self::search($start, $end, $page, $size);
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }

        wp_send_json_success(array_merge(['message' => 'Lấy danh sách giao dịch thành công.'], $result));
    }

    /**
     * Tra GD VietinBank theo khoảng ngày — lõi dùng chung cho AJAX cũ và REST `GET tgs-pos/v1/payments/transactions`
     * (class-tgs-pos-payment-transactions-gateway.php, màn React). [2026-11-25 Võ Hoàng] tách từ list_transactions(), giữ nguyên luật.
     *
     * @param string $start dd/MM/yyyy hoặc yyyy-MM-dd
     * @param string $end   dd/MM/yyyy hoặc yyyy-MM-dd
     * @return array|WP_Error ['rows', 'total', 'page', 'size']
     */
    public static function search($start, $end, $page = 0, $size = 50)
    {
        $page = max(0, intval($page));
        $size = max(1, min(100, intval($size)));

        // Chuẩn hoá ngày: chấp nhận cả dd/MM/yyyy lẫn yyyy-MM-dd (HTML5 date).
        $start = self::normalize_date($start);
        $end   = self::normalize_date($end);
        if ($start === '' || $end === '') {
            return new WP_Error('invalid_date', 'Ngày phải theo định dạng dd/MM/yyyy hoặc yyyy-MM-dd.');
        }
        if (self::date_key($start) > self::date_key($end)) {
            return new WP_Error('invalid_range', '"Từ ngày" phải nhỏ hơn hoặc bằng "Đến ngày".');
        }

        if (!class_exists('TTCK_VietinBank_API') || !class_exists('TTCKPayment')) {
            return new WP_Error('ttck_missing', 'Plugin thanh toán QR chưa sẵn sàng.');
        }

        $settings = TTCKPayment::get_settings();
        foreach (['vietinbank_client_id', 'vietinbank_signature', 'vietinbank_password_hash', 'vietinbank_merchant_id'] as $required) {
            if (empty($settings[$required])) {
                return new WP_Error('vtb_not_configured', 'Chưa cấu hình VietinBank.');
            }
        }

        $token = TTCK_VietinBank_API::get_token($settings);
        if (is_wp_error($token)) {
            return $token;
        }

        $api  = new TTCK_VietinBank_API();
        $args = [
            'token'       => $token,
            'client_id'   => $settings['vietinbank_client_id'],
            'merchant_id' => $settings['vietinbank_merchant_id'],
            'start_date'  => $start,
            'end_date'    => $end,
            'page'        => $page,
            'size'        => $size,
            'sort'        => 'tranTime,desc',
            'language'    => TTCK_VietinBank_API::DEFAULT_LANGUAGE,
        ];
        $resp = $api->search_transactions($args);

        if (!$resp['ok'] && (int) $resp['status'] === 401) {
            TTCK_VietinBank_API::clear_token();
            $new_token = TTCK_VietinBank_API::get_token($settings);
            if (!is_wp_error($new_token)) {
                $args['token'] = $new_token;
                $resp = $api->search_transactions($args);
            }
        }

        if (!$resp['ok']) {
            return new WP_Error('vtb_search_failed', 'VietinBank search fail: ' . ($resp['error'] ?? 'unknown'));
        }

        $response_data = $resp['data'] ?? [];
        $list = self::extract_transactions($response_data);

        // Response thực tế có metadata ngay trong data; một số phiên bản API
        // lại bọc thêm một lớp data. Giữ cả hai để phân trang không bị hiểu
        // nhầm rằng chỉ có đúng số dòng của trang hiện tại.
        $pagination = isset($response_data['data']) && is_array($response_data['data'])
            ? $response_data['data']
            : $response_data;
        $total = isset($pagination['total'])
            ? intval($pagination['total'])
            : (isset($pagination['totalElements']) ? intval($pagination['totalElements']) : count($list));
        $current_page = isset($pagination['pageIndex']) ? max(0, intval($pagination['pageIndex'])) : $page;

        return [
            'rows'  => $list,
            'total' => $total,
            'page'  => $current_page,
            'size'  => $size,
        ];
    }

    /** dd/MM/yyyy → yyyyMMdd để so sánh (strtotime đọc dd/MM/yyyy thành MM/dd/yyyy nên không dùng được). */
    private static function date_key($dmy)
    {
        $p = explode('/', (string) $dmy);
        return count($p) === 3 ? $p[2] . $p[1] . $p[0] : '';
    }

    /**
     * Chuẩn hoá input ngày về dd/MM/yyyy (chuẩn VietinBank).
     */
    private static function normalize_date($raw)
    {
        $raw = trim((string) $raw);
        if ($raw === '') return '';
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $raw, $m)) {
            return checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? ($m[1] . '/' . $m[2] . '/' . $m[3]) : '';
        }
        if (preg_match('/^(\d{4})[-\/](\d{2})[-\/](\d{2})$/', $raw, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? ($m[3] . '/' . $m[2] . '/' . $m[1]) : '';
        }
        return '';
    }

    /**
     * Rút list GD từ response — thử key phổ biến ở mọi cấp (BFS), fallback recursive.
     * Logic đồng bộ với `TTCK_Admin_Page::extract_transaction_list()` để chịu
     * mọi biến thể key VietinBank (list, content, data, transactions, ...).
     */
    private static function extract_transactions($data)
    {
        if (!is_array($data)) return [];

        $preferred = ['list', 'content', 'data', 'transactions', 'paymentTransactions', 'items', 'records', 'rows', 'payment_transactions'];
        $signatures = ['tranTime', 'transactionNumber', 'reqCardName', 'virtualAccount', 'transactionDescription'];

        $queue = [$data];
        while ($queue) {
            $node = array_shift($queue);
            if (!is_array($node)) continue;
            foreach ($preferred as $k) {
                if (!empty($node[$k]) && is_array($node[$k]) && isset($node[$k][0]) && is_array($node[$k][0])) {
                    return $node[$k];
                }
            }
            foreach ($node as $v) {
                if (is_array($v) && !empty($v) && array_keys($v) !== range(0, count($v) - 1)) {
                    $queue[] = $v;
                }
            }
        }

        $found = null;
        self::find_recursive($data, $signatures, $found);
        return $found ?? [];
    }

    private static function find_recursive($node, array $signatures, &$out)
    {
        if ($out !== null || !is_array($node)) return;
        if (isset($node[0]) && is_array($node[0])) {
            foreach ($signatures as $sig) {
                if (array_key_exists($sig, $node[0])) {
                    $out = $node;
                    return;
                }
            }
            return;
        }
        foreach ($node as $v) {
            if ($out !== null) return;
            if (is_array($v)) {
                self::find_recursive($v, $signatures, $out);
            }
        }
    }
}

TGS_POS_VietinBank_Transactions::init();
