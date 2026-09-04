<?php

/**
 * Chốt an toàn PHÍA SERVER cho quà tặng ngoài chờ kế toán duyệt.
 *
 * Phòng khi JS bị bỏ qua (DevTools, request tay): nếu bất kỳ dòng nào trong
 * đơn sắp lưu mang cờ `tgsPosGiftPending` mà cổng duyệt của đúng mã phiếu đó
 * CHƯA 'approved' thì chặn hẳn, không tạo đơn.
 *
 * Móc vào ĐÚNG filter mà tính năng "Khuyến mại thủ công" đang dùng
 * (features/manual-promotion-fallback/class-manual-promotion-fallback.php) —
 * không sửa class-tgs-pos-ajax-order.php. Validator của tính năng kia chỉ
 * chạy khi sản phẩm có khoá `manual_promotion` (đã đọc code xác nhận,
 * class-manual-promotion-fallback.php:131-147) nên hai tính năng không đụng
 * nhau dù cùng đứng trên một filter.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Gift_Order_Gate
{
    public static function init()
    {
        add_filter('tgs_pos_validate_order_products', [__CLASS__, 'validate'], 20, 2);
    }

    /**
     * @param array $products      Dòng đã chuẩn hoá, sắp ghi vào local_ledger_item
     * @param array $request_items Dòng thô client gửi lên (mang cờ tgsPosGiftPending)
     * @return array|WP_Error
     */
    public static function validate($products, $request_items = [])
    {
        if (!is_array($products) || !class_exists('TGS_POS_Accountant_Gate')) {
            return $products;
        }

        $has_pending_gift = false;
        foreach ((array) $request_items as $item) {
            if (is_array($item) && !empty($item['tgsPosGiftPending'])) {
                $has_pending_gift = true;
                break;
            }
        }
        if (!$has_pending_gift) {
            return $products;
        }

        $sale_code = sanitize_text_field((string) ($_POST['receipt_no'] ?? ''));
        if ($sale_code === '' || !TGS_POS_Accountant_Gate::is_approved($sale_code)) {
            return new WP_Error(
                'tgs_pos_gift_pending_approval',
                'Hoá đơn có quà tặng ngoài chưa được kế toán duyệt — không thể lên đơn. '
                    . 'Vào "Chốt gửi kế toán duyệt" và chờ duyệt trước khi Thanh toán.'
            );
        }

        return $products;
    }
}

TGS_POS_Gift_Order_Gate::init();
