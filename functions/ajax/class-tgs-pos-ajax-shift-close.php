<?php
/**
 * CHỐT CA CUỐI NGÀY — "Cố chốt vì không gửi thuế được".
 *
 * Nút Chốt ca (assets/js/pos-shift-close.js) kiểm tra danh sách gửi thuế hôm nay (phiếu bán +
 * điều chỉnh hoàn hàng). Còn chứng từ chưa gửi / gửi lỗi thì CHẶN; nhân viên chỉ chốt được khi
 * tích "Cố chốt…" và gõ "ok" → gọi AJAX này để ghi nhật ký. Business chỉ phát
 * do_action('tgs_pos_shift_close_forced', $ctx); plugin tgs_audit_log ghi log + bắn Zalo.
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Ajax_Shift_Close
{
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_shift_close_forced', [__CLASS__, 'forced']);
    }

    public static function forced()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Phiên đăng nhập đã hết.'], 403);
        }
        if (strtolower(trim((string) wp_unslash($_POST['confirm'] ?? ''))) !== 'ok') {
            wp_send_json_error(['message' => 'Chưa xác nhận "ok".'], 400);
        }

        $codes = json_decode((string) wp_unslash($_POST['codes'] ?? '[]'), true);
        $list  = [];
        foreach ((array) $codes as $c) {
            $code = sanitize_text_field((string) ($c['code'] ?? ''));
            if ($code === '') {
                continue;
            }
            $list[] = ['code' => $code, 'type' => sanitize_text_field((string) ($c['type'] ?? ''))];
            if (count($list) >= 50) {
                break;
            }
        }

        $u = wp_get_current_user();
        do_action('tgs_pos_shift_close_forced', [
            'blog_id'     => get_current_blog_id(),
            'unsent'      => max(0, (int) ($_POST['unsent'] ?? 0)),
            'failed'      => max(0, (int) ($_POST['failed'] ?? 0)),
            'check_error' => sanitize_text_field((string) wp_unslash($_POST['check_error'] ?? '')),
            'codes'       => $list,
            'user_name'   => (string) ($u->display_name ?: $u->user_login),
            'at'          => current_time('mysql'),
        ]);

        wp_send_json_success(['logged' => true]);
    }
}

TGS_POS_Ajax_Shift_Close::init();
