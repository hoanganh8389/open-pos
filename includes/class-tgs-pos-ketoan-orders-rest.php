<?php
// [2026-12-07 05:30 PM Võ Hoàng] NGHIEM-THU — phiếu bán kế toán lập (BH10 Bán lẻ, đã duyệt) hiện ở màn Đơn hàng của máy bán (đóng góp)
/**
 * PHIẾU BÁN KẾ TOÁN LẬP TRÊN MÀN ĐƠN HÀNG CỦA MÁY BÁN (chốt 07/12/2026).
 *
 *   GET /wp-json/tgs-pos/v1/ketoan-orders?from=&to=   Phiếu BH10 Bán lẻ đã duyệt của shop này, theo ngày phiếu (tối đa 92 ngày)
 *
 * Đường dữ liệu (một chiều open-pos ← tsm ← cầu nối ← open-ketoan, không gọi lên lớp trên):
 *   kế toán duyệt phiếu → sự kiện `phieu-ban.doc.recorded` → app Core tgs-wp → cầu nối (open-ketoan-bridge, TGS_Acc_Ketoan_Events)
 *   ghi BẢN SAO vào local_ledger của site có mã chi nhánh trùng (loại 10, nguồn phần mềm ["ketoan"], khoá pg:<id phiếu>);
 *   bỏ duyệt (`phieu-ban.doc.cancelled`) → bản sao xoá mềm; sửa + duyệt lại → ghi đè cùng bản sao. Lớp này CHỈ ĐỌC bản sao đó.
 *
 * Luật hiện:
 *   - chỉ phiếu bán (loại 10) của kế toán (nguồn ["ketoan"], khoá pg:), đã duyệt, chưa xoá — nháp không có bản sao;
 *   - Bán buôn (meta sale_type = wholesale, NT-BH-079) không hiện; phiếu trả BH11 (loại 11) không hiện;
 *   - chi nhánh = site đang mở (cầu nối đã ghi đúng site của chi nhánh).
 * Chỉ để xem: không vào ca, sổ ca, két, báo cáo POS (các số đó tính ở module pos của kế toán, không đọc bảng này); máy bán không cộng
 * vào chân bảng Đơn hàng; không sửa / hoàn / in lại / huỷ ở quầy (trả hàng làm ở kế toán BH11).
 *
 * Đường lùi: không có bảng local_ledger (tsm / cầu nối chưa từng chạy), không có bản sao → trả [] (màn Đơn hàng không có dòng
 * "Kế toán", không lỗi). Không gọi lớp / hàm của tsm hay cầu nối; tên bảng danh mục qua tgs_catalog_table() khi có (D002-7).
 * Không đụng tệp đường bán D002-6 (I-0).
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Ketoan_Orders_Rest
{
    const NS = 'tgs-pos/v1';
    /** Mã nguồn bán của dòng kế toán trên máy bán (ô lọc Nguồn bán) và tên hiện. */
    const SOURCE = 'ke-toan';
    const SOURCE_NAME = 'Kế toán';
    const MAX_DAYS = 92;
    const MAX_ROWS = 2000;

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        $date = ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field', 'validate_callback' => [__CLASS__, 'valid_date']];
        register_rest_route(self::NS, '/ketoan-orders', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_orders'],
            'permission_callback' => [__CLASS__, 'can_use'],
            'args' => ['from' => $date, 'to' => $date],
        ]);
    }

    /** Như các REST màn sau bán khác: đã đăng nhập + được dùng máy bán ở site này (thiếu lớp quyền thì quyền read). */
    public static function can_use()
    {
        if (!is_user_logged_in()) return new WP_Error('rest_forbidden', 'Chưa đăng nhập.', ['status' => 401]);
        if (class_exists('TGS_POS_Rest_Guard') && ($denied = TGS_POS_Rest_Guard::site_denied())) return $denied;
        $ok = class_exists('TGS_POS_Permission') ? TGS_POS_Permission::current_user_can_use_pos() : current_user_can('read');
        if (!$ok) return new WP_Error('rest_forbidden', 'Tài khoản không được dùng máy bán ở cửa hàng này.', ['status' => 403]);
        return true;
    }

    public static function valid_date($value)
    {
        return $value === '' || $value === null || (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value);
    }

    /** @param WP_REST_Request $request */
    public static function list_orders($request)
    {
        $today = current_time('Y-m-d');
        $from = (string) ($request->get_param('from') ?: $today);
        $to = (string) ($request->get_param('to') ?: $from);
        if ($to < $from) return new WP_Error('tgs_pos_bad_range', 'Ngày đến trước ngày từ.', ['status' => 422]);
        if ((strtotime($to) - strtotime($from)) / 86400 > self::MAX_DAYS) {
            return new WP_Error('tgs_pos_bad_range', 'Khoảng ngày tối đa ' . self::MAX_DAYS . ' ngày.', ['status' => 422]);
        }
        return rest_ensure_response(self::orders($from, $to));
    }

    /** Phiếu kế toán của site đang mở trong khoảng ngày, mới nhất trước — khuôn WpKetoanOrder (openapi/pos.yaml). */
    public static function orders($from, $to)
    {
        global $wpdb;
        $ledger_t = $wpdb->prefix . 'local_ledger';
        $meta_t = $wpdb->prefix . 'local_ledger_meta';
        if (!self::table_exists($ledger_t)) return [];
        $has_meta = self::table_exists($meta_t);
        $end = gmdate('Y-m-d', strtotime($to . ' +1 day'));
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT l.local_ledger_id, l.local_ledger_code, l.local_ledger_type, l.local_ledger_total_amount, l.local_ledger_item_id,
                    l.local_ledger_person_meta, l.local_ledger_software_source, l.local_ledger_source_id, l.local_ledger_approver_status,
                    l.is_deleted, l.created_at, l.local_ledger_note, " . ($has_meta ? 'm.local_ledger_meta_value' : 'NULL') . " AS meta_value
             FROM {$ledger_t} l " . ($has_meta ? "LEFT JOIN {$meta_t} m ON m.local_ledger_meta_id = l.local_ledger_meta_id" : '') . "
             WHERE l.local_ledger_type = 10 AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
               AND l.local_ledger_software_source LIKE %s AND l.created_at >= %s AND l.created_at < %s
             ORDER BY l.created_at DESC, l.local_ledger_id DESC LIMIT %d",
            '%' . $wpdb->esc_like('"ketoan"') . '%', $from . ' 00:00:00', $end . ' 00:00:00', self::MAX_ROWS
        ), ARRAY_A);
        $picked = [];
        $item_ids = [];
        foreach ($rows as $r) {
            $meta = self::json((string) ($r['meta_value'] ?? ''));
            if (!self::listed($r, $meta)) continue;
            $ids = array_map('intval', self::json((string) ($r['local_ledger_item_id'] ?? '')));
            $picked[] = [$r, $meta, $ids];
            foreach ($ids as $id) $item_ids[$id] = true;
        }
        $items = self::items(array_keys($item_ids));
        $out = [];
        foreach ($picked as [$r, $meta, $ids]) {
            $lines = [];
            foreach ($ids as $id) if (isset($items[$id])) $lines[] = $items[$id];
            $out[] = self::to_order($r, $meta, $lines);
        }
        return $out;
    }

    /**
     * Luật hiện (hàm thuần): phiếu bán loại 10, chưa xoá, đã duyệt, nguồn phần mềm "ketoan" với khoá pg:<id phiếu kế toán>,
     * không phải Bán buôn. Đơn máy bán (nguồn ["pos"]), phiếu trả (loại 11), bản sao đã bỏ duyệt (xoá mềm) đều loại.
     * @param array $ledger dòng local_ledger (mảng cột)
     * @param array $meta   local_ledger_meta_value đã giải JSON
     */
    public static function listed(array $ledger, array $meta)
    {
        if ((int) ($ledger['local_ledger_type'] ?? 0) !== 10) return false;
        if ((int) ($ledger['is_deleted'] ?? 0) !== 0) return false;
        if ((int) ($ledger['local_ledger_approver_status'] ?? 0) !== 1) return false;
        $src = $ledger['local_ledger_software_source'] ?? [];
        $src = is_array($src) ? $src : self::json((string) $src);
        if (!in_array('ketoan', $src, true)) return false;
        if (strpos((string) ($ledger['local_ledger_source_id'] ?? ''), 'pg:') !== 0) return false;
        if (($meta['sale_type'] ?? '') === 'wholesale') return false;
        return true;
    }

    /**
     * Bản sao → một dòng đơn cho máy bán (hàm thuần). Dòng hàng: SL / ĐVT bán, giá gồm thuế một ĐVT, tiền chưa thuế sau giảm, thuế;
     * thanh toán = các phiếu thu của bản sao (meta payment_receipts), đã thu = tổng các phần (không vượt tổng phiếu).
     * @param array $lines dòng đã đọc bằng items() (khuôn dòng đơn)
     */
    public static function to_order(array $ledger, array $meta, array $lines)
    {
        $doc_id = substr((string) $ledger['local_ledger_source_id'], 3);
        $person = $ledger['local_ledger_person_meta'] ?? [];
        $person = is_array($person) ? $person : self::json((string) $person);
        $phone = preg_replace('/\D+/', '', (string) ($person['phone'] ?? ''));
        $name = trim((string) ($person['name'] ?? ''));
        $total = (int) round((float) ($ledger['local_ledger_total_amount'] ?? 0));
        $payments = [];
        foreach ((array) ($meta['payment_receipts'] ?? []) as $p) {
            $amount = (int) round((float) ($p['amount'] ?? 0));
            if (!is_array($p) || $amount <= 0) continue;
            $payments[] = ['method' => (string) ($p['method'] ?? 'cash'), 'label' => (string) ($p['label'] ?? ''), 'amount' => $amount];
        }
        $paid = min($total, array_sum(array_column($payments, 'amount')));
        $created = (string) ($ledger['created_at'] ?? '');
        return [
            'id' => 'kt:' . $doc_id,
            'docId' => $doc_id,
            'code' => (string) ($ledger['local_ledger_code'] ?? ''),
            'businessDate' => substr($created, 0, 10),
            'createdAt' => self::iso($created),
            'customer' => ['name' => $name !== '' && $name !== 'Khách lẻ' ? $name : ($phone !== '' ? $phone : 'Khách lẻ'), 'phone' => $phone],
            'lines' => $lines,
            'subtotal' => array_sum(array_column($lines, 'amount')),
            'taxTotal' => array_sum(array_column($lines, 'taxAmount')),
            'total' => $total,
            'paid' => $paid,
            'payments' => $payments,
            'note' => (string) ($ledger['local_ledger_note'] ?? ''),
            'source' => self::SOURCE,
            'sourceName' => self::SOURCE_NAME,
        ];
    }

    /** Một dòng local_ledger_item (mảng cột + tên hàng) → dòng đơn (hàm thuần). */
    public static function to_line(array $it, $name)
    {
        $ratio = max(1.0, (float) ($it['local_ledger_item_unit_ratio'] ?? 1));
        $qty = (float) ($it['quantity'] ?? 0);
        $unit_qty = (float) ($it['local_ledger_item_unit_quantity'] ?? 0) ?: $qty / $ratio;
        $price = (float) ($it['price'] ?? 0);
        $tax_pct = (float) ($it['local_ledger_item_tax_percent'] ?? 0);
        $gift = (int) ($it['local_ledger_item_gift_type'] ?? 0) === 1;
        $amount = $gift ? 0 : (int) round($price * $qty - (float) ($it['local_ledger_item_discount_amount'] ?? 0));
        $tax = $gift ? 0 : (int) round((float) ($it['local_ledger_item_tax_amount'] ?? 0));
        $unit_price = (int) round($price * $ratio * (1 + $tax_pct / 100));
        return [
            'lineId' => 'kt' . (int) ($it['local_ledger_item_id'] ?? 0),
            'productId' => (string) (int) ($it['global_product_name_id'] ?? 0),
            'sku' => (string) ($it['local_product_sku'] ?? ''),
            'name' => (string) $name !== '' ? (string) $name : (string) ($it['local_product_sku'] ?? ''),
            'unitName' => (string) ($it['local_ledger_item_unit_name'] ?? ''),
            'unitQty' => $unit_qty,
            'unitRatio' => $ratio,
            'unitPrice' => $unit_price,
            'taxRate' => $tax_pct,
            'amount' => $amount,
            'taxAmount' => $tax,
            'isGift' => $gift,
        ];
    }

    /** Dòng hàng theo id (một câu), kèm tên hàng từ bảng danh mục của blog. */
    private static function items(array $ids)
    {
        global $wpdb;
        $ids = array_values(array_filter(array_map('intval', $ids)));
        $item_t = $wpdb->prefix . 'local_ledger_item';
        if (!$ids || !self::table_exists($item_t)) return [];
        $ph = implode(',', array_fill(0, count($ids), '%d'));
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT local_ledger_item_id, global_product_name_id, local_product_sku, quantity, price, local_ledger_item_unit_quantity,
                    local_ledger_item_unit_ratio, local_ledger_item_unit_name, local_ledger_item_discount_amount, local_ledger_item_tax_percent,
                    local_ledger_item_tax_amount, local_ledger_item_gift_type
             FROM {$item_t} WHERE local_ledger_item_id IN ({$ph}) AND (is_deleted = 0 OR is_deleted IS NULL)", $ids
        ), ARRAY_A);
        $names = self::names(array_map(static function ($r) { return (int) $r['global_product_name_id']; }, $rows));
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['local_ledger_item_id']] = self::to_line($r, $names[(int) $r['global_product_name_id']] ?? '');
        }
        return $out;
    }

    private static function names(array $ids)
    {
        global $wpdb;
        $ids = array_values(array_unique(array_filter($ids)));
        $t = function_exists('tgs_catalog_table') ? (string) tgs_catalog_table('product') : $wpdb->base_prefix . 'global_product_name';
        if (!$ids || $t === '' || !self::table_exists($t)) return [];
        $ph = implode(',', array_fill(0, count($ids), '%d'));
        $out = [];
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT global_product_name_id, global_product_name FROM {$t} WHERE global_product_name_id IN ({$ph})", $ids), ARRAY_A) as $r) {
            $out[(int) $r['global_product_name_id']] = (string) $r['global_product_name'];
        }
        return $out;
    }

    private static function table_exists($t)
    {
        global $wpdb;
        return (string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($t))) === $t;
    }

    private static function json($s)
    {
        $v = $s === '' ? null : json_decode($s, true);
        return is_array($v) ? $v : [];
    }

    /** Giờ địa phương của site (cột created_at) → ISO 8601 có múi giờ. */
    private static function iso($local)
    {
        if ($local === '') return '';
        try {
            return (new DateTimeImmutable($local, wp_timezone()))->format('c');
        } catch (Exception $e) {
            return $local;
        }
    }
}

TGS_POS_Ketoan_Orders_Rest::init();
