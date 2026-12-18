<?php
// [2026-11-25 Võ Hoàng] Màn React thay trang cũ — cầu gọi AJAX cũ ngay trong yêu cầu REST (đóng góp)
/**
 * Cầu nối REST → AJAX cũ, chạy ngay trong cùng yêu cầu (không gọi HTTP vòng ra ngoài).
 *
 * Dùng cho các endpoint REST `tgs-pos/v1` mà dữ liệu chỉ lấy được qua AJAX của plugin khác (vd tgs-viettel-invoice:
 * danh sách gửi thuế, PDF, email, review / phát hành hoá đơn). Plugin đó không có hàm dịch vụ công khai, chỉ có handler AJAX
 * (`wp_send_json_*`). Không sửa plugin: ở đây đặt `$_POST` / `$_REQUEST` như trình duyệt gửi, tạo nonce đúng loại handler kiểm
 * (người dùng đã qua cookie + nonce `wp_rest` của REST), gọi `do_action('wp_ajax_<action>')`, rồi bắt câu trả lời JSON:
 *   - bật `wp_doing_ajax` trong lúc gọi để `wp_send_json` đi qua `wp_die` (không `die` thẳng);
 *   - `wp_die_ajax_handler` ném `TGS_POS_Ajax_Bridge_Done` (lớp Error — khối `catch (Exception)` trong handler không nuốt được)
 *     để dừng handler đúng chỗ AJAX cũ dừng; lấy mã HTTP qua filter `status_header`.
 * Handler giữ nguyên mọi kiểm tra của nó (nonce, quyền, khoá chống phát hành trùng...). Khoá MySQL handler đăng ký qua
 * `register_shutdown_function` vẫn nhả lúc hết yêu cầu như AJAX cũ.
 *
 * Kết quả: ['ok' => bool, 'status' => int, 'data' => mixed] hoặc WP_Error khi không có handler / trả lời không đọc được.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TGS_POS_Ajax_Bridge_Done')) {
    /** Tín hiệu "handler AJAX đã trả lời" (thay cho die). */
    final class TGS_POS_Ajax_Bridge_Done extends Error
    {
    }
}

final class TGS_POS_Ajax_Bridge
{
    /** Keep the request correlation ID when REST wraps the AJAX result. */
    public static function forward_request_id($response, $server, $request)
    {
        if (strpos($request->get_route(), '/tgs-pos/v1/') !== 0) {
            return $response;
        }
        $id = $request->get_header('X-Request-Id');
        if (is_string($id) && preg_match('/\A[A-Za-z0-9._:-]{1,96}\z/', $id)
            && !isset(array_change_key_case($response->get_headers())['x-request-id'])) {
            $response->header('X-Request-Id', $id);
        }
        return $response;
    }

    /** @var int|null Mã HTTP handler đặt qua status_header() lần gọi đang chạy. */
    private static $status = null;
    /** @var string|null Nội dung đã in lúc handler gọi wp_die lần đầu. */
    private static $captured = null;

    /**
     * @param string $action       Tên action AJAX (không có tiền tố wp_ajax_).
     * @param array  $fields       Trường form như trình duyệt gửi (giá trị chưa slash).
     * @param string $nonce_action Loại nonce handler kiểm (tmd_pos_nonce / tgs_pos_nonce...); '' = không gửi nonce.
     * @return array|WP_Error
     */
    public static function call($action, array $fields = [], $nonce_action = 'tgs_pos_nonce')
    {
        $action = sanitize_key($action);
        if ($action === '' || !has_action('wp_ajax_' . $action)) {
            return new WP_Error('ajax_unavailable', 'Chưa có chức năng này trên website (thiếu plugin hoặc plugin chưa bật).', ['status' => 503]);
        }

        $post = ['action' => $action, 'blog_id' => (string) get_current_blog_id()];
        if ($nonce_action !== '') {
            $post['nonce'] = wp_create_nonce($nonce_action);
        }
        foreach ($fields as $k => $v) {
            $post[(string) $k] = is_bool($v) ? ($v ? '1' : '') : (is_scalar($v) ? (string) $v : wp_json_encode($v));
        }

        $saved = [$_POST, $_REQUEST, $_SERVER['REQUEST_METHOD'] ?? null];
        $_POST = wp_slash($post);
        $_REQUEST = array_merge((array) $_REQUEST, $_POST);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        self::$status = null;
        self::$captured = null;

        $doing_ajax = '__return_true';
        $die_handler = static function () {
            return [__CLASS__, 'die_handler'];
        };
        $status_hook = static function ($header, $code) {
            if (self::$status === null) {
                self::$status = (int) $code;
            }
            return $header;
        };
        add_filter('wp_doing_ajax', $doing_ajax, 9999);
        add_filter('wp_die_ajax_handler', $die_handler, 9999);
        add_filter('status_header', $status_hook, 9999, 2);
        $level = ob_get_level();
        ob_start();
        $blog = get_current_blog_id();
        try {
            do_action('wp_ajax_' . $action);
            $out = (string) ob_get_contents();
        } catch (TGS_POS_Ajax_Bridge_Done $done) {
            $out = (string) self::$captured;
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            remove_filter('wp_doing_ajax', $doing_ajax, 9999);
            remove_filter('wp_die_ajax_handler', $die_handler, 9999);
            remove_filter('status_header', $status_hook, 9999);
            // Handler bỏ dở giữa switch_to_blog (multisite): trả về đúng blog của yêu cầu REST.
            if (class_exists('TGS_POS_Site') && TGS_POS_Site::is_ms()) {
                while (get_current_blog_id() !== $blog && !empty($GLOBALS['_wp_switched_stack'])) {
                    TGS_POS_Site::restore();
                }
            }
            [$_POST, $_REQUEST] = $saved;
            if ($saved[2] === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $saved[2];
            }
        }

        $json = json_decode(trim($out), true);
        if (!is_array($json) || !array_key_exists('success', $json)) {
            $text = trim(wp_strip_all_tags($out));
            return new WP_Error('ajax_bad_reply', 'Website trả lời không đọc được' . ($text !== '' ? ': ' . mb_substr($text, 0, 200) : '.'), ['status' => 502]);
        }
        return ['ok' => (bool) $json['success'], 'status' => (int) (self::$status ?? 200), 'data' => $json['data'] ?? null];
    }

    /** Thay _ajax_wp_die_handler: giữ phần đã in (JSON) rồi dừng handler. */
    public static function die_handler($message = '')
    {
        if (self::$captured === null) {
            $buffer = (string) ob_get_contents();
            // check_ajax_referer() thất bại gọi wp_die(-1): không in JSON.
            self::$captured = $buffer !== '' ? $buffer : (is_scalar($message) ? (string) $message : '');
        }
        throw new TGS_POS_Ajax_Bridge_Done('ajax_done');
    }

    /**
     * Đổi kết quả AJAX → phản hồi REST. Thành công: 200 + `data` y như AJAX. Thất bại: WP_Error mã `$code`, HTTP theo handler
     * (handler không đặt mã → 422), `data.details` = nguyên `data` của AJAX (message, step, need_confirm...).
     *
     * @param array|WP_Error $res
     */
    public static function to_rest($res, $code = 'ajax_failed')
    {
        if (is_wp_error($res)) {
            return $res;
        }
        if ($res['ok']) {
            return rest_ensure_response($res['data'] ?? (object) []);
        }
        $data = is_array($res['data']) ? $res['data'] : [];
        $status = $res['status'] >= 400 ? $res['status'] : 422;
        $message = (string) ($data['message'] ?? 'Thao tác không thành công.');
        return new WP_Error($code, $message, ['status' => $status, 'details' => (object) $data]);
    }
}
