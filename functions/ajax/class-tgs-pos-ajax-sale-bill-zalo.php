<?php

/**
 * GỬI BILL BÁN HÀNG VÀO NHÓM ZALO — sau màn "Kiểm tra hàng trước khi gửi thuế".
 *
 * Màn review có hai lối ra, lối nào cũng gọi vào đây đúng một lần:
 *
 * [2026-12-05 08:40 AM Võ Hoàng] Bỏ 'deferred' (hoãn gửi thuế): chốt 01/12 hoá đơn phát hành ngay tại quầy, không hoãn (đóng góp)
 *   no_tax    — đơn không còn dòng nào phải khai (toàn bill Z / bỏ tích hết)
 *   sent      — đã bấm gửi thuế; thành công hay lỗi thì ĐỌC LẠI TỪ SỔ, không
 *               tin trình duyệt
 *   no_review — shop không tích hợp hoá đơn Viettel nên không có màn review
 *
 * ── MÃ PHIẾU LẤY TỪ SỔ, KHÔNG LẤY TỪ TRÌNH DUYỆT ──────────────────────────
 * Shop đang đẩy HTsoft thì mã local được đổi thành SỐ PHIẾU HTsoft sau khi
 * đẩy. Trình duyệt chỉ gửi lên local_ledger_id; mã in trong tin Zalo là
 * local_ledger_code đọc lại NGAY LÚC GỬI — tức đúng mã trên bill thực tế.
 *
 * ── KHÔNG TỰ GỬI ZALO Ở ĐÂY ─────────────────────────────────────────────
 * tgs_pos chỉ gom dữ liệu bill rồi phát do_action('tgs_pos_sale_bill_finalized').
 * Cấu hình shop nào gửi nhóm nào + dựng tin + gọi Smax nằm ở plugin
 * tgs_audit_log. Không có plugin đó (hoặc shop chưa bật) = không làm gì cả,
 * kể cả không đọc bill — filter 'tgs_pos_sale_bill_zalo_wanted' trả false.
 *
 * Số liệu tiền dùng CHUNG get_order_receipt_data() với bill giấy và trang tra
 * cứu — không có phép tính tiền nào ở file này.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Ajax_Sale_Bill_Zalo
{
    const NONCE = 'tmd_pos_nonce';

    /** Trạng thái thuế client được phép báo lên */
    const STATES = ['no_tax', 'sent', 'no_review'];

    public static function init()
    {
        add_action('wp_ajax_tgs_pos_sale_bill_zalo_notify', [__CLASS__, 'notify']);
    }

    public static function notify()
    {
        check_ajax_referer(self::NONCE, 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Bạn cần đăng nhập.']);
        }

        $blog_id = get_current_blog_id();

        // Shop chưa bật gửi bill (hoặc không có plugin cấu hình) → dừng sớm,
        // không tốn một câu truy vấn nào.
        if (!apply_filters('tgs_pos_sale_bill_zalo_wanted', false, $blog_id)) {
            wp_send_json_success(['queued' => false, 'reason' => 'disabled']);
        }

        $ledger_id = (int) ($_POST['sale_ledger_id'] ?? 0);
        $state = sanitize_key((string) wp_unslash($_POST['tax_state'] ?? ''));
        if ($ledger_id <= 0 || !in_array($state, self::STATES, true)) {
            wp_send_json_error(['message' => 'Thiếu mã phiếu hoặc trạng thái.']);
        }

        if (!class_exists('TGS_POS_Ajax_Order') || !method_exists('TGS_POS_Ajax_Order', 'get_order_receipt_data')) {
            wp_send_json_error(['message' => 'Thiếu hàm dựng bill.']);
        }

        $main_id = self::resolve_main_bill_id($ledger_id);

        // Một phiếu + một trạng thái thuế chỉ gửi một lần. Hoãn rồi sau đó bấm
        // gửi thuế từ nút trên bill thì trạng thái đổi → được gửi tin cập nhật.
        $dedupe_key = 'tgs_pos_sbz_' . $main_id . '_' . $state;
        if (get_transient($dedupe_key)) {
            wp_send_json_success(['queued' => false, 'reason' => 'duplicate']);
        }

        $main = TGS_POS_Ajax_Order::get_order_receipt_data($main_id);
        if (is_wp_error($main)) {
            wp_send_json_error(['message' => $main->get_error_message()]);
        }

        $promo = null;
        $promo_link = $main['promo_split'] ?? null;
        if (is_array($promo_link) && !empty($promo_link['order_id'])) {
            $p = TGS_POS_Ajax_Order::get_order_receipt_data((int) $promo_link['order_id']);
            if (!is_wp_error($p)) {
                $promo = $p;
            }
        }

        set_transient($dedupe_key, 1, 2 * DAY_IN_SECONDS);

        $ctx = [
            'blog_id'       => $blog_id,
            'event'         => 'pos_sale_bill',
            'main'          => $main,
            'promo'         => $promo,
            'under24_main'  => self::under24_lines($main),
            'promo_reasons' => $promo ? self::promo_line_reasons($promo) : [],
            'tax'           => self::tax_status($main_id, $state, $main),
            'lookup_url'    => self::lookup_url($blog_id, (string) ($main['code'] ?? '')),
            'actor_name'    => (string) (wp_get_current_user()->display_name ?? ''),
            'cashier_label' => self::cashier_label($main_id),
        ];

        do_action('tgs_pos_sale_bill_finalized', $ctx);

        wp_send_json_success(['queued' => true, 'code' => (string) ($main['code'] ?? '')]);
    }

    /**
     * Client đưa lên id bill Z (hiếm) thì leo lên phiếu cha — tin Zalo luôn
     * lấy bill chính làm gốc, bill Z đi kèm bên dưới.
     */
    private static function resolve_main_bill_id($ledger_id)
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_parent_id, local_ledger_code
             FROM {$wpdb->prefix}local_ledger WHERE local_ledger_id = %d",
            $ledger_id
        ), ARRAY_A);

        $parent = (int) ($row['local_ledger_parent_id'] ?? 0);
        $code = (string) ($row['local_ledger_code'] ?? '');
        if ($parent > 0 && preg_match('/Z$/i', $code)) {
            return $parent;
        }
        return (int) $ledger_id;
    }

    /** Mọi dòng của một bill (hàng thường + quà 0đ) dạng [sku, name] */
    private static function bill_skus(array $bill)
    {
        $out = [];
        foreach ((array) ($bill['items'] ?? []) as $it) {
            $out[] = ['sku' => trim((string) ($it['sku'] ?? '')), 'name' => (string) ($it['name'] ?? '')];
        }
        foreach ((array) ($bill['gift_products'] ?? []) as $g) {
            $out[] = [
                'sku'  => trim((string) ($g['sku'] ?? $g['product_sku'] ?? '')),
                'name' => (string) ($g['productName'] ?? $g['product_name'] ?? ''),
            ];
        }
        return $out;
    }

    /**
     * Hàng CHÍNH (có thu tiền) thuộc nhóm sữa dưới 24 tháng — cùng nguồn với
     * màn review (TGS_POS_Global_Products::find_under24_skus).
     */
    private static function under24_lines(array $main)
    {
        if (!class_exists('TGS_POS_Global_Products') || !method_exists('TGS_POS_Global_Products', 'find_under24_skus')) {
            return [];
        }
        $skus = [];
        $names = [];
        foreach ((array) ($main['items'] ?? []) as $it) {
            $sku = trim((string) ($it['sku'] ?? ''));
            if ($sku !== '') {
                $skus[] = $sku;
                $names[$sku] = (string) ($it['name'] ?? '');
            }
        }
        $hit = TGS_POS_Global_Products::find_under24_skus($skus);
        $out = [];
        foreach (array_keys((array) $hit) as $sku) {
            $out[] = ['sku' => (string) $sku, 'name' => $names[$sku] ?? ''];
        }
        return $out;
    }

    /**
     * Vì sao từng dòng nằm ở bill Z: 'z' (mã đuôi Z) | 'under24' (quà của sữa
     * dưới 24 tháng) | 'moved' (nhân viên chuyển tay dòng 0đ).
     * Khoá theo SKU — đủ để gắn nhãn trong tin nhắn.
     */
    private static function promo_line_reasons(array $promo)
    {
        global $wpdb;
        $items_ledger = (int) ($promo['sale_ledger_id'] ?? 0);
        $danger = [];

        $table = $wpdb->prefix . 'local_ledger_item';
        $has_col = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM `{$table}` LIKE %s",
            'local_ledger_item_is_under24_promo_danger'
        )) === 'local_ledger_item_is_under24_promo_danger';

        if ($items_ledger > 0 && $has_col) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT local_product_sku, local_ledger_item_is_under24_promo_danger AS d
                 FROM `{$table}`
                 WHERE local_ledger_id = %d AND (is_deleted = 0 OR is_deleted IS NULL)",
                $items_ledger
            ), ARRAY_A);
            foreach ((array) $rows as $r) {
                if ((int) $r['d'] === 1) {
                    $danger[trim((string) $r['local_product_sku'])] = true;
                }
            }
        }

        $out = [];
        foreach (self::bill_skus($promo) as $line) {
            $sku = $line['sku'];
            if ($sku === '') {
                continue;
            }
            if (!TGS_Item_Variant::sends_tax($sku)) {
                $out[$sku] = 'z';
            } elseif (isset($danger[$sku])) {
                $out[$sku] = 'under24';
            } else {
                $out[$sku] = 'moved';
            }
        }
        return $out;
    }

    /**
     * Trạng thái hoá đơn thuế của bill chính.
     *
     * 'sent' → đọc bản ghi mới nhất ở local_viettel_invoice, cùng chuẩn với màn
     * Danh sách gửi thuế: phát hành xong = CÓ SỐ HOÁ ĐƠN và CQT không báo hỏng.
     */
    private static function tax_status($main_id, $state, array $main)
    {
        $out = ['state' => $state, 'invoice_no' => '', 'error' => ''];

        $has_tax_lines = !empty($main['items']);
        if ($state === 'no_tax' || !$has_tax_lines) {
            $out['state'] = 'no_tax';
            return $out;
        }
        if ($state !== 'sent') {
            return $out;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'local_viettel_invoice';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            $out['state'] = 'failed';
            $out['error'] = 'Không tìm thấy sổ hoá đơn Viettel của shop.';
            return $out;
        }

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT invoice_state, send_cqt_status, viettel_invoice_no, error_message
             FROM `{$table}` WHERE sale_ledger_id = %d
             ORDER BY local_viettel_invoice_id DESC LIMIT 1",
            $main_id
        ), ARRAY_A);

        if (!$row) {
            $out['state'] = 'failed';
            $out['error'] = sanitize_text_field((string) wp_unslash($_POST['client_error'] ?? ''))
                ?: 'Chưa có bản ghi phát hành hoá đơn.';
            return $out;
        }

        $inv_state = (string) ($row['invoice_state'] ?? '');
        $inv_no = trim((string) ($row['viettel_invoice_no'] ?? ''));
        $out['invoice_no'] = $inv_no;

        if ($inv_state === 'done' && $inv_no !== '' && (int) $row['send_cqt_status'] !== 2) {
            $out['state'] = 'success';
        } elseif (in_array($inv_state, ['pending', 'issued'], true) && $inv_no !== '') {
            $out['state'] = 'pending';
        } else {
            $out['state'] = 'failed';
            $out['error'] = trim((string) ($row['error_message'] ?? ''))
                ?: sanitize_text_field((string) wp_unslash($_POST['client_error'] ?? ''))
                ?: 'Viettel chưa cấp số hoá đơn.';
        }
        return $out;
    }

    /**
     * Dòng "NV bán hàng" giống bill: nhân viên HTsoft đã móc với user bán
     * (TÊN (MÃ)), chưa móc thì tên user — cùng luật $tgs_cashier_label ở
     * templates/front/pos-layout-tailwind.php.
     */
    private static function cashier_label($ledger_id)
    {
        global $wpdb;
        $uid = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT user_id FROM {$wpdb->prefix}local_ledger WHERE local_ledger_id = %d",
            $ledger_id
        ));
        return self::cashier_label_for_user($uid > 0 ? $uid : get_current_user_id());
    }

    /** Nhãn NV của một user — dùng chung cho các sự kiện khác (vd bấm "Đã thanh toán" QR) */
    public static function cashier_label_for_user($uid)
    {
        global $wpdb;
        $uid = (int) $uid;
        $user = get_userdata($uid);
        $label = $user ? (string) ($user->display_name ?: $user->user_login) : '';

        if (class_exists('TGS_Staff_Data') && method_exists('TGS_Staff_Data', 'get_htsoft_nvid')) {
            $nvid = (string) TGS_Staff_Data::get_htsoft_nvid($uid);
            $t = $wpdb->base_prefix . 'htsoft_nhanvien';
            if ($nvid !== '' && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t) {
                $nv = $wpdb->get_row($wpdb->prepare("SELECT NVCODE, NVTEN FROM {$t} WHERE NVID = %s", $nvid), ARRAY_A);
                if ($nv && trim((string) $nv['NVTEN']) !== '') {
                    $label = trim((string) $nv['NVTEN'])
                        . (trim((string) $nv['NVCODE']) !== '' ? ' (' . trim((string) $nv['NVCODE']) . ')' : '');
                }
            }
        }
        return $label;
    }

    /** Cùng dạng link nút "TRA CỨU HÓA ĐƠN" của Zalo ZNS (tgs-zalo-notification) */
    private static function lookup_url($blog_id, $code)
    {
        if ($code === '') {
            return '';
        }
        return add_query_arg([
            'order_code' => $code,
            'blog_id'    => (int) $blog_id,
        ], home_url('/tra-cuu-hoa-don-dien-tu/'));
    }
}

TGS_POS_Ajax_Sale_Bill_Zalo::init();
