<?php
/**
 * CHỐNG RA TRÙNG ĐƠN — kiểm tra lúc bấm "Thanh toán" (bước "Đang kiểm tra tồn…").
 *
 * Sự cố 03/10: đang lên đơn thì phần mềm thoát ra (đơn ĐÃ được tạo), nhân viên vào lại lên đơn
 * lần nữa → 2 phiếu giống nhau. Ở đây trả về ĐƠN BÁN GẦN NHẤT của shop (đơn chính, không tính
 * phiếu tách "Z") trong khung giờ gần đây; nếu TỔNG THANH TOÁN bằng đúng số đang ra thì POS hiện
 * cảnh báo + danh sách hàng của đơn cũ để so, nhân viên phải trả lời phép tính mới ra đơn tiếp.
 * Chỉ ĐỌC, không chặn ở server (lỗi/không có dữ liệu thì POS cho đi tiếp như bình thường).
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Ajax_Dup_Sale_Guard
{
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_check_dup_sale', [__CLASS__, 'check']);
    }

    public static function check()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Phiên đăng nhập đã hết.'], 403);
        }
        global $wpdb;
        $amount = round((float) ($_POST['amount'] ?? 0));
        if ($amount <= 0) {
            wp_send_json_success(['dup' => false]);
        }
        // Khung giờ coi là "vừa ra" (phút) — trùng tiền với đơn cũ hơn thế thì là khách khác, không hỏi.
        $window = max(1, (int) apply_filters('tgs_pos_dup_sale_window_min', 60));
        $since  = date('Y-m-d H:i:s', current_time('timestamp') - $window * MINUTE_IN_SECONDS);
        $type   = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? (int) TGS_LEDGER_TYPE_SALE_ORDER : 10;
        $L      = $wpdb->prefix . 'local_ledger';

        $sale = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_id, local_ledger_code, local_ledger_total_amount, local_ledger_item_id,
                    local_ledger_person_id, user_id, created_at
               FROM {$L}
              WHERE local_ledger_type = %d
                AND (local_ledger_parent_id IS NULL OR local_ledger_parent_id = 0)
                AND (is_deleted = 0 OR is_deleted IS NULL)
              ORDER BY local_ledger_id DESC LIMIT 1",
            $type
        ), ARRAY_A);
        if (!$sale || (string) $sale['created_at'] < $since
            || round((float) $sale['local_ledger_total_amount']) !== $amount) {
            wp_send_json_success(['dup' => false]);
        }

        // Dòng hàng của đơn cũ (tên lấy theo mã nếu dòng chưa lưu tên).
        $items = [];
        $ids = array_values(array_filter(array_map('intval', (array) json_decode((string) $sale['local_ledger_item_id'], true))));
        if ($ids) {
            $ph = implode(',', array_fill(0, count($ids), '%d'));
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT local_product_sku AS sku, local_ledger_item_product_name_cache AS name, quantity,
                        local_ledger_item_unit_name AS unit, COALESCE(NULLIF(local_ledger_item_unit_ratio,0),1) AS ratio
                   FROM {$wpdb->prefix}local_ledger_item
                  WHERE local_ledger_item_id IN ($ph) AND (is_deleted = 0 OR is_deleted IS NULL)",
                $ids
            ), ARRAY_A) ?: [];
            $need = [];
            foreach ($rows as $r) {
                if (trim((string) $r['name']) === '') { $need[] = (string) $r['sku']; }
            }
            $names = [];
            $pt = $wpdb->base_prefix . 'global_product_name';
            if ($need && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $pt)) === $pt) {
                $ph2 = implode(',', array_fill(0, count($need), '%s'));
                foreach ((array) $wpdb->get_results($wpdb->prepare(
                    "SELECT global_product_sku AS sku, global_product_name AS name FROM {$pt} WHERE global_product_sku IN ($ph2)",
                    $need
                ), ARRAY_A) as $n) {
                    $names[(string) $n['sku']] = (string) $n['name'];
                }
            }
            foreach ($rows as $r) {
                $ratio = max(1.0, (float) $r['ratio']);
                $items[] = [
                    'sku'  => (string) $r['sku'],
                    'name' => trim((string) $r['name']) !== '' ? (string) $r['name'] : ($names[(string) $r['sku']] ?? ''),
                    'qty'  => round((float) $r['quantity'] / $ratio, 3),
                    'unit' => (string) $r['unit'],
                ];
            }
        }

        $cashier = '';
        if (!empty($sale['user_id'])) {
            $u = get_userdata((int) $sale['user_id']);
            $cashier = $u ? (string) ($u->display_name ?: $u->user_login) : '';
        }
        $customer = '';
        if (!empty($sale['local_ledger_person_id'])) {
            $customer = (string) $wpdb->get_var($wpdb->prepare(
                "SELECT local_ledger_person_name FROM {$wpdb->prefix}local_ledger_person WHERE local_ledger_person_id=%d",
                (int) $sale['local_ledger_person_id']
            ));
        }

        wp_send_json_success([
            'dup'         => true,
            'ledger_id'   => (int) $sale['local_ledger_id'],
            'code'        => (string) $sale['local_ledger_code'],
            'total'       => round((float) $sale['local_ledger_total_amount']),
            'created_at'  => (string) $sale['created_at'],
            'minutes_ago' => max(0, (int) floor((current_time('timestamp') - strtotime((string) $sale['created_at'])) / 60)),
            'cashier'     => $cashier,
            'customer'    => $customer,
            'items'       => array_slice($items, 0, 50),
        ]);
    }
}

TGS_POS_Ajax_Dup_Sale_Guard::init();
