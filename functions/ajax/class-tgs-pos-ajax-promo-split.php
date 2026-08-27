<?php

/**
 * HAI NÚT CHUYỂN DÒNG HÀNG GIỮA BILL CHÍNH VÀ BILL Z
 *
 * Màn *Kiểm tra hàng trước khi gửi thuế* gọi vào đây. Bấm xác nhận ở modal là
 * dữ liệu chuyển THẬT trong sổ, không phải đánh dấu tạm ở giao diện — nhờ vậy
 * mọi màn khác (in bill, hoàn hàng, gửi thuế) nhìn thấy cùng một sự thật.
 *
 * Luật nằm ở TGS_POS_Promo_Split_Service, đọc docs/bill-z-va-hang-tang.md.
 * Ở đây chỉ lo: kiểm nonce, kiểm quyền, gọi service, trả lời.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

class TGS_POS_Ajax_Promo_Split
{
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_move_line_to_promo_bill', [__CLASS__, 'move_to_promo']);
        add_action('wp_ajax_tgs_pos_move_line_to_main_bill', [__CLASS__, 'move_to_main']);
    }

    public static function move_to_promo()
    {
        self::handle('to_promo');
    }

    public static function move_to_main()
    {
        self::handle('to_main');
    }

    private static function handle($direction)
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Phiên đăng nhập đã hết, đăng nhập lại rồi thao tác.'], 403);
        }

        if (!class_exists('TGS_POS_Promo_Split_Service')) {
            wp_send_json_error(['message' => 'Chưa nạp được lớp xử lý tách bill.'], 500);
        }

        $sale_ledger_id = intval($_POST['sale_ledger_id'] ?? 0);
        $item_id = intval($_POST['item_id'] ?? 0);

        if ($sale_ledger_id <= 0 || $item_id <= 0) {
            wp_send_json_error(['message' => 'Thiếu mã đơn hoặc mã dòng hàng.']);
        }

        $result = $direction === 'to_promo'
            ? TGS_POS_Promo_Split_Service::move_item_to_promo($sale_ledger_id, $item_id)
            : TGS_POS_Promo_Split_Service::move_item_to_main($sale_ledger_id, $item_id);

        if (is_wp_error($result)) {
            wp_send_json_error([
                'message' => $result->get_error_message(),
                'code' => $result->get_error_code(),
            ]);
        }

        wp_send_json_success(array_merge($result, [
            'message' => $direction === 'to_promo'
                ? 'Đã chuyển dòng hàng sang bill Z để xử lý nội bộ.'
                : 'Đã đưa dòng hàng lên lại bill chính.',
        ]));
    }
}

TGS_POS_Ajax_Promo_Split::init();
