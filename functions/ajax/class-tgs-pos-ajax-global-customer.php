<?php

/**
 * TGS POS AJAX — TRA KHÁCH XUYÊN SHOP.
 *
 * ── CHỖ NÀY GIẢI QUYẾT CÁI GÌ ───────────────────────────────────────────────
 * Ô tìm khách ở quầy chỉ tra trong hồ sơ của CHÍNH shop đang đứng
 * (wp_<n>_local_ledger_person). Khách quen của shop bên cạnh gõ số vào là ra
 * "Không tìm thấy khách phù hợp" — nhân viên tạo hồ sơ mới, và mọi thứ hệ
 * thống đã biết về khách đó (mua gì, bao lâu một lần, sữa của bé mấy tháng)
 * coi như không tồn tại.
 *
 * Ba endpoint dưới đây là đường đi khi tìm trong shop KHÔNG RA:
 *
 *   1. lookup       — SĐT này từng mua ở những shop nào? (1 câu SELECT)
 *   2. shop_orders  — ở shop đó khách mua những đơn nào? (đọc bản chụp)
 *   3. order_detail — mở hẳn một đơn, số gốc từ chính shop đã bán
 *
 * Toàn bộ phần đọc nằm ở TGS_Global_Customer_History (plugin
 * tgs_shop_management) — nơi sở hữu bảng wp_global_customer_purchase. Ở đây
 * chỉ là cửa AJAX cho màn bán hàng.
 *
 * Sau khi xem xong, nút "Bán tiếp" KHÔNG gọi endpoint riêng: nó dùng lại
 * `tgs_pos_save_customer` sẵn có để tạo hồ sơ khách tại shop này — đúng một
 * đường tạo khách, không đẻ thêm đường thứ hai lệch luật với đường cũ.
 *
 * Xem tgs_shop_management/docs/lich-su-mua-hang-toan-he-thong.md
 *
 * @package tgs_pos
 * @subpackage Functions\AJAX
 * @since 2026-08-25
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Ajax_Global_Customer
{
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_global_customer_lookup', [__CLASS__, 'lookup']);
        add_action('wp_ajax_tgs_pos_global_customer_shop_orders', [__CLASS__, 'shop_orders']);
        add_action('wp_ajax_tgs_pos_global_customer_order_detail', [__CLASS__, 'order_detail']);
    }

    /**
     * Cổng vào chung: nonce + đăng nhập + tính năng có sẵn không.
     *
     * Trả về thông báo nói rõ THIẾU GÌ thay vì "có lỗi xảy ra" — shop chưa nâng
     * cấp plugin tgs_shop_management là trường hợp có thật khi triển khai dần
     * qua 650 site, nhân viên cần biết để báo đúng chỗ.
     */
    private static function guard()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Phiên đăng nhập đã hết hạn.']);
        }

        if (!class_exists('TGS_Global_Customer_History')) {
            wp_send_json_error([
                'message' => 'Shop chưa bật sổ mua hàng toàn hệ thống (cần cập nhật plugin TGS Shop Management).',
                'code' => 'feature_missing',
            ]);
        }

        if (!TGS_Global_Customer_History::table_exists()) {
            wp_send_json_error([
                'message' => 'Chưa có bảng wp_global_customer_purchase — cần kích hoạt lại plugin TGS Shop Management để sinh bảng.',
                'code' => 'table_missing',
            ]);
        }
    }

    /**
     * "Khách này từng mua ở shop nào?"
     *
     * Cố tình LOẠI shop đang đứng ra khỏi kết quả: nhân viên hỏi câu này đúng
     * lúc tìm trong shop mình không ra, nên kể lại chính shop mình chỉ gây rối.
     */
    public static function lookup()
    {
        self::guard();

        $phone = sanitize_text_field($_POST['phone'] ?? '');
        $normalized = TGS_Global_Customer_History::normalize_phone($phone);

        if (strlen($normalized) < 9) {
            wp_send_json_success([
                'found' => false,
                'phone' => $normalized,
                'shops' => [],
                'totals' => ['shop_count' => 0, 'order_count' => 0, 'total_spent' => 0],
                'message' => 'Cần số điện thoại đầy đủ để tra cứu.',
            ]);
        }

        $result = TGS_Global_Customer_History::lookup_by_phone($normalized, [
            'exclude_blog_id' => get_current_blog_id(),
        ]);

        wp_send_json_success($result);
    }

    /**
     * Danh sách đơn của khách tại MỘT shop.
     *
     * Đọc từ bảng tra cứu, không switch_to_blog — mở danh sách là việc làm liên
     * tục khi nhân viên bấm qua lại giữa các shop.
     */
    public static function shop_orders()
    {
        self::guard();

        $phone = sanitize_text_field($_POST['phone'] ?? '');
        $blog_id = intval($_POST['blog_id'] ?? 0);
        $limit = intval($_POST['limit'] ?? 50);

        if ($blog_id <= 0) {
            wp_send_json_error(['message' => 'Thiếu mã shop.']);
        }

        $orders = TGS_Global_Customer_History::get_shop_orders($phone, $blog_id, ['limit' => $limit]);

        wp_send_json_success([
            'blog_id' => $blog_id,
            'shop_name' => TGS_Global_Customer_History::shop_name($blog_id),
            'orders' => $orders,
        ]);
    }

    /**
     * Chi tiết một đơn — số GỐC đọc từ chính shop đã bán (switch_to_blog).
     *
     * Chỉ chạy khi nhân viên bấm mở đúng một đơn, nên chi phí switch_to_blog
     * là chấp nhận được; bản chụp ở bảng tra cứu đủ cho danh sách nhưng không
     * đủ cho lô/HSD/chiết khấu từng dòng.
     */
    public static function order_detail()
    {
        self::guard();

        $blog_id = intval($_POST['blog_id'] ?? 0);
        $ledger_id = intval($_POST['local_ledger_id'] ?? 0);

        if ($blog_id <= 0 || $ledger_id <= 0) {
            wp_send_json_error(['message' => 'Thiếu thông tin đơn cần mở.']);
        }

        $detail = TGS_Global_Customer_History::get_order_detail($blog_id, $ledger_id);

        if (!$detail) {
            wp_send_json_error(['message' => 'Không đọc được đơn này ở shop nguồn.']);
        }

        wp_send_json_success($detail);
    }
}

TGS_POS_Ajax_Global_Customer::init();
