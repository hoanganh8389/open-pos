<?php
/**
 * Đơn POS React (khuôn `Order` của tgs_pos_react/openapi/pos.yaml) → thân bản sao local_ledger, đúng hình dạng POS cũ
 * ghi (docs/ke-hoach-react-api/20-hop-dong-ban-sao-local-ledger.md; việc #26).
 *
 * Dùng cho:
 * - chế độ dự phòng (D4, docs 16 §3.4): API kế toán chết, máy bán gửi đơn về WP → class-tgs-pos-fallback.php dựng hàng
 *   bằng hàm này rồi ghi qua TGS_POS_Ledger_Mirror::apply (cùng khoá pg:<uuid>, cùng hàng rào);
 * - làm MẪU cho `modules/pos/mirror/` bên tgs-ketoan (cùng đầu vào → cùng hàng).
 *
 * Không tái tạo được (docs 20 §5): id tự tăng, thời gian, meta #A bỏ lại, vị trí chữ trong mã phiếu thu (ở đây sinh
 * cố định theo id đơn để gửi lại không đổi mã), kết quả điểm. JSON so theo nội dung.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Order_Mapper
{
    /**
     * @param array $order Order (JSON đã giải mã)
     * @param array $ctx   blog_id, user_id (thu ngân WP), sale_source_name, payment_names [code => tên], version, entity, allow_awaiting (G8 shop local)
     * @return array|WP_Error thân một chứng từ cho TGS_POS_Ledger_Mirror::apply
     */
    public static function to_mirror(array $order, array $ctx)
    {
        global $wpdb;
        $id = (string) ($order['id'] ?? '');
        $code = (string) ($order['code'] ?? '');
        if ($id === '' || $code === '' || empty($order['lines']) && empty($order['zBill']['lines'])) {
            return new WP_Error('tgs_map_invalid', 'Đơn thiếu id / mã / dòng hàng', ['status' => 422]);
        }
        // [2026-12-25 Võ Hoàng] G8 — đơn QR chờ tiền của shop local (ctx allow_awaiting) được ghi sổ để giữ tồn; đơn huỷ của shop local ghi để xoá phiếu; đơn kế toán vẫn chỉ ghi khi hoàn tất (đóng góp)
        $st = (string) ($order['status'] ?? '');
        if ($st !== 'completed' && !(in_array($st, ['awaiting_payment', 'cancelled'], true) && !empty($ctx['allow_awaiting']))) {
            return new WP_Error('tgs_map_not_completed', 'Chỉ ghi đơn đã hoàn tất (đơn chờ QR chưa ghi)', ['status' => 409]);
        }
        $blog_id = (int) ($ctx['blog_id'] ?? get_current_blog_id());
        $user_id = (int) ($ctx['user_id'] ?? get_current_user_id());
        $now = current_time('mysql');
        // [2026-11-18 Võ Hoàng] NGHIEM-THU — NT-BH-027: nâng bộ đếm 'bt' của website lên ≥ số của đơn React (đóng góp)
        // Shop tắt React quay về POS cũ thì số kế tiếp vẫn sau số React đã phát — không cấp trùng mã. Chỉ nâng, không hạ; mã khác dãy bỏ qua.
        if (class_exists('TGS_POS_Sale_Code') && method_exists('TGS_POS_Sale_Code', 'raise_bt_from_code')) {
            TGS_POS_Sale_Code::raise_bt_from_code($code);
        }

        // [2026-12-12 Võ Hoàng] F2 — khớp mặt hàng theo item_id (định danh bất biến, STD-DATA-6), không có mới theo mã như cũ (đóng góp)
        // Đổi mã hàng ở kế toán sau khi bán thì bản sao vẫn trỏ đúng mặt hàng; đơn / shop chưa có item_id chạy y như trước.
        $all_lines = array_merge($order['lines'] ?? [], $order['zBill']['lines'] ?? []);
        $catalog = self::catalog($all_lines);
        $missing = [];
        foreach ($all_lines as $l) {
            if (!self::cat_of($l, $catalog)) $missing[] = (string) $l['sku'];
        }
        if ($missing) {
            // Như tiền kiểm L3 (IN-ITEM-*): mã lạ không tự tạo mặt hàng, trả lỗi để còn sửa.
            return new WP_Error('tgs_map_unknown_sku', 'Mã hàng không có trong danh mục WP: ' . implode(', ', array_unique($missing)), ['status' => 422, 'skus' => array_values(array_unique($missing))]);
        }

        $receipts = self::receipts($order, $ctx);
        $promo_discount = 0;
        foreach ($order['lines'] ?? [] as $l) {
            foreach ((array) ($l['promotions'] ?? []) as $p) $promo_discount += (float) ($p['amount'] ?? 0);
        }
        $sale_meta = self::sale_meta($order, $receipts, $now);
        $advance = [
            'pos_payment' => self::pos_payment($order, $receipts, $now),
            // [18/11/2026 Võ Hoàng] NGHIEM-THU — NT-BH-031: ghi TÊN kênh như POS cũ — ưu tiên tên kênh kế toán lưu trên đơn (saleSourceName),
            // vì sự kiện pos.order.recorded chỉ chuyển mã kênh (saleSource) vào sale_source_name (đóng góp)
            'pos_sale_source' => self::sale_source_name($order, $ctx),
            'export_reason' => ['code' => 'XBA', 'label' => class_exists('TGS_POS_Export_Reason') ? TGS_POS_Export_Reason::label_for_code('XBA') : 'Xuất bán tại Cửa hàng'],
        ];
        $title_promos = array_filter(array_map(static function ($p) { return (string) ($p['name'] ?? ''); }, (array) ($order['promotions'] ?? [])));
        $customer = (array) ($order['customer'] ?? []);
        $common = [
            'local_ledger_status' => 4,
            'local_ledger_approver_status' => 1,
            'local_ledger_approver_id' => $user_id,
            'user_id' => $user_id,
            'created_at' => self::local_time($order['createdAt'] ?? null, $now),
        ];

        $ledger = [];
        $ledger[] = $common + [
            'role' => 'sale',
            'local_ledger_type' => 10,
            'local_ledger_code' => $code,
            'local_ledger_title' => 'Phiếu bán hàng ' . $code . ($title_promos ? ' | KM: ' . implode(', ', $title_promos) : ''),
            'local_ledger_note' => (string) ($order['note'] ?? ''),
            'local_ledger_discount' => floor($promo_discount),
            'local_ledger_total_amount' => round((float) $order['total']),
            'local_ledger_source' => 1,
            'local_ledger_person_meta' => [
                'source' => 1, 'source_id' => '', 'name' => (string) ($customer['name'] ?? 'Khách lẻ') ?: 'Khách lẻ',
                'phone' => (string) ($customer['phone'] ?? ''), 'address' => '', 'email' => '', 'extra' => [],
            ],
            'local_ledger_software_source' => ['pos'],
            'local_ledger_applied_policies' => array_values(array_unique(array_map(static function ($p) { return (int) $p['promotionId']; }, (array) ($order['promotions'] ?? [])))),
            'local_ledger_applied_policies_meta' => array_values((array) ($order['promotions'] ?? [])),
            'local_ledger_advance_meta' => $advance,
            'item_ids_from' => 'export',
            'meta' => $sale_meta,
        ];
        foreach ($receipts as $i => $r) {
            $ledger[] = $common + [
                'role' => 'receipt_' . ($i + 1),
                'local_ledger_type' => 7,
                'local_ledger_code' => self::receipt_code($id, $i),
                'local_ledger_title' => 'Phiếu thu ' . self::receipt_code($id, $i) . ' (Thu tiền từ ' . $code . ')',
                'local_ledger_note' => $r['placeholder'] ? 'Phiếu thu mặc định' : '',
                'local_ledger_total_amount' => $r['amount'],
                'parent_role' => 'sale',
                'item_ids_from' => 'export',
                'meta' => array_filter([
                    'receipt_method' => $r['receipt_method'],
                    'receipt_method_source' => $r['method'],
                    'sale_code' => $code,
                    'payment_method_label' => $r['label'],
                ], static function ($v) { return $v !== ''; }),
            ];
        }
        $px = self::export_code($id, 'export', $order['businessDate'] ?? '', $blog_id);
        $ledger[] = $common + [
            'role' => 'export',
            'local_ledger_type' => 2,
            'local_ledger_code' => $px,
            'local_ledger_title' => 'Phiếu xuất hàng ' . $px . ' (từ bán hàng ' . $code . ')',
            'local_ledger_note' => 'Phiếu xuất tự động từ phiếu bán hàng ' . $code,
            'local_ledger_discount' => floor($promo_discount),
            // POS cũ: tổng CẢ đơn kể cả phần đã tách bill Z (order-handler :573).
            'local_ledger_total_amount' => round((float) $order['total']),
            'parent_role' => 'sale',
        ];
        $items = [];
        // [2026-12-26 Võ Hoàng] Nhiều kho (chốt 26/12): đơn kế toán chép về (ctx sale_warehouse) — dòng bán không mang kho ghi kho bán của
        // chi nhánh, như kế toán trừ kho bán; dòng quà giữ kho máy gửi (KKM). Không có ctx → như cũ (đóng góp)
        $sale_wh = trim((string) ($ctx['sale_warehouse'] ?? ''));
        foreach ($order['lines'] ?? [] as $l) {
            if ($sale_wh !== '' && empty($l['isGift']) && empty($l['warehouseCode'])) $l['warehouseCode'] = $sale_wh;
            $items[] = self::item($l, 'export', self::cat_of($l, $catalog), $user_id);
        }

        if (!empty($order['zBill']['lines'])) {
            $zcode = (string) ($order['zBill']['code'] ?? $code . 'Z');
            $zmeta = $sale_meta;
            $zmeta['payment_receipts'] = [];
            $zmeta['payment_method'] = 'cash';
            $zmeta['payment_method_label'] = 'Tiền mặt';
            $zmeta['is_split_payment'] = 0;
            $zmeta['customer_cash_given'] = 0.0;
            $ledger[] = $common + [
                'role' => 'zsale',
                'local_ledger_type' => 10,
                'local_ledger_code' => $zcode,
                'local_ledger_title' => 'Phiếu bán hàng khuyến mãi ' . $zcode,
                'local_ledger_note' => 'Phiếu tách hàng khuyến mãi (mã Z). Phiếu gốc: ' . $code,
                'local_ledger_discount' => 0,
                'local_ledger_total_amount' => 0,
                'local_ledger_source' => 1,
                'local_ledger_software_source' => ['pos'],
                'local_ledger_advance_meta' => ['pos_sale_source' => $advance['pos_sale_source'], 'export_reason' => $advance['export_reason']],
                'parent_role' => 'sale',
                'item_ids_from' => 'zexport',
                'meta' => $zmeta,
            ];
            $zpx = self::export_code($id, 'zexport', $order['businessDate'] ?? '', $blog_id, 1);
            $ledger[] = $common + [
                'role' => 'zexport',
                'local_ledger_type' => 2,
                'local_ledger_code' => $zpx,
                'local_ledger_title' => 'Phiếu xuất hàng ' . $zpx . ' (từ bán hàng ' . $zcode . ')',
                'local_ledger_note' => 'Phiếu xuất tự động từ phiếu bán hàng ' . $zcode,
                'local_ledger_discount' => 0,
                'local_ledger_total_amount' => 0,
                'parent_role' => 'zsale',
            ];
            foreach ($order['zBill']['lines'] as $l) $items[] = self::item($l + ['isGift' => true], 'zexport', self::cat_of($l, $catalog), $user_id);
        }

        $person = self::person_row($customer, $user_id);

        return [
            'blog_id' => $blog_id,
            'entity' => (string) ($ctx['entity'] ?? 'order'),
            'id' => $id,
            'version' => (int) ($ctx['version'] ?? 1),
            'deleted' => false,
            'rows' => ['ledger' => $ledger, 'items' => $items, 'person' => $person],
        ];
    }

    // [2026-11-21 Võ Hoàng] NT-BH-035 §3.6 — tách dòng khách để "Thêm khách" trên máy bán ghi đúng như khách kèm đơn (đóng góp)
    /**
     * Dòng khách (local_ledger_person) của bản sao: mã = SĐT, loại 2, đang dùng; không có SĐT → khách lẻ (CUS-GUEST).
     * Dùng chung cho khách kèm đơn và khách tạo trên máy bán không cần đơn (class-tgs-pos-customer-gateway.php).
     */
    public static function person_row(array $customer, $user_id)
    {
        $phone = preg_replace('/\D+/', '', (string) ($customer['phone'] ?? ''));
        return $phone !== ''
            ? ['local_ledger_person_phone' => $phone, 'local_ledger_person_code' => $phone, 'local_ledger_person_name' => (string) ($customer['name'] ?? ''),
               'local_ledger_person_type' => 2, 'local_ledger_person_status' => 1, 'user_id' => $user_id, 'is_deleted' => 0]
            : ['guest' => true, 'user_id' => $user_id];
    }

    /** Một dòng hàng (docs 20 §2.6). Giá lưu chưa thuế, chưa giảm, theo ĐVT gốc. */
    private static function item(array $l, $role, $cat, $user_id)
    {
        $ratio = max(1.0, (float) ($l['unitRatio'] ?? 1));
        $qty_base = (float) $l['unitQty'] * $ratio;
        $tax = (float) ($cat->global_product_is_kct ?? 0) ? 0.0 : (float) ($l['taxRate'] ?? 0);
        $gift = !empty($l['isGift']);
        $price = $qty_base > 0 ? round((float) $l['unitPrice'] / (1 + $tax / 100) / $ratio, 4) : 0.0;
        $amount = (float) ($l['amount'] ?? 0);
        $discount = $gift ? round($price * $qty_base, 2) : max(0.0, round($price * $qty_base - $amount, 2));
        $after = $qty_base > 0 ? round($amount / $qty_base, 4) : 0.0;
        $promo = (array) ($l['promotions'] ?? []);
        $meta = [
            'sku' => (string) $l['sku'],
            'is_gift' => $gift,
            'unit' => (string) ($l['unitName'] ?? ''),
            'unit_price_effective' => $price,
            'subtotal_no_vat' => round($price * $qty_base, 2),
            'discount_type' => $gift ? 'percent' : 'vnd_line',
            'discount_value' => $gift ? 100 : $discount,
            'discount_amount' => $discount,
            'tax_percent' => $tax,
            'is_kct' => (int) ($cat->global_product_is_kct ?? 0),
            'tax_amount' => (float) ($l['taxAmount'] ?? 0),
            'unit_quantity' => (float) $l['unitQty'],
            'unit_ratio' => $ratio,
            'unit_name' => (string) ($l['unitName'] ?? ''),
            'total_weight_kg' => null,
            'gift_scope' => $gift ? 'order' : '',
            'gift_parent_cart_key' => '',
            'gift_parent_product_id' => 0,
            'gift_parent_sku' => '',
            'gift_parent_resolution' => $gift ? 'order' : '',
            'promotion_id' => isset($l['promotionId']) ? (int) $l['promotionId'] : ($promo ? (int) $promo[0]['promotionId'] : null),
            'promotion_type' => null,
        ];
        if (!empty($l['policyRef'])) $meta['policy_ref'] = $l['policyRef'];
        // [2026-12-05 08:40 AM Võ Hoàng] Ô "Gửi lên thuế" CHỤP LÚC BÁN (OrderLine.sendTax của Core) — hoá đơn đọc ô này trước, không
        // đọc danh mục hiện tại (lỗi 7, kiểm 04/12). Đơn cũ không có thì để trống: plugin hoá đơn mới đọc danh mục (đóng góp)
        if (array_key_exists('sendTax', $l) && $l['sendTax'] !== null) $meta['send_tax'] = !empty($l['sendTax']) ? 1 : 0;
        return [
            'ledger_role' => $role,
            'local_product_name_id' => (int) $cat->global_product_name_id,
            'global_product_name_id' => (int) $cat->global_product_name_id,
            'local_product_sku' => (string) $l['sku'],
            'quantity' => $qty_base,
            'price' => $price,
            'local_ledger_item_unit_quantity' => (float) $l['unitQty'],
            'local_ledger_item_unit_ratio' => $ratio,
            'local_ledger_item_unit_name' => (string) ($l['unitName'] ?? ''),
            'local_ledger_item_discount_amount' => $discount,
            'local_ledger_item_tax_percent' => $tax,
            'local_ledger_item_is_kct' => (int) ($cat->global_product_is_kct ?? 0),
            'local_ledger_item_tax_amount' => (float) ($l['taxAmount'] ?? 0),
            'local_ledger_item_price_after_discount' => $after,
            'local_ledger_item_is_under24_promo_danger' => 0,
            'local_ledger_item_note' => (string) ($l['note'] ?? ''),
            'local_ledger_item_meta' => wp_json_encode($meta, JSON_UNESCAPED_UNICODE),
            'local_ledger_item_type' => '2',
            'local_ledger_item_gift_type' => $gift ? 1 : 0,
            // [2026-11-18 Võ Hoàng] NGHIEM-THU — NT-BH-028: phân kho của dòng theo đơn React (quà ở kho khuyến mại KKM); mã kho kế toán = mã phân kho
            // website (tgs_accounting_bridge đồng bộ local_warehouse_zone từ kho kế toán). Không có → null như cũ (đóng góp)
            'local_ledger_item_warehouse_zone' => !empty($l['warehouseCode']) ? sanitize_text_field((string) $l['warehouseCode']) : null,
            'is_tracking' => (int) ($cat->global_product_is_tracking ?? 1),
            'user_id' => $user_id,
            'is_deleted' => 0,
        ];
    }

    /** Phiếu thu theo hình thức (docs 20 §2.4); đơn ghi nợ → một phiếu thu 0đ "mặc định". */
    private static function receipts(array $order, array $ctx)
    {
        $p = (array) ($order['payment'] ?? []);
        $mode = (string) ($p['mode'] ?? 'cash');
        $parts = [];
        // [2027-01-02 Võ Hoàng] G10: voucher hãng (order.voucherUses kind payment, kế toán đã trừ) = phiếu thu theo hình thức của đợt phát;
        // khách trả phần còn lại (như kế toán planPayments: payments = voucher hãng + phần khách trả) (đóng góp)
        $brand_parts = [];
        $brand = 0.0;
        foreach ((array) ($order['voucherUses'] ?? []) as $u) {
            if (!is_array($u) || ($u['kind'] ?? '') !== 'payment' || (string) ($u['methodCode'] ?? '') === '' || (float) ($u['amount'] ?? 0) <= 0) continue;
            $brand_parts[] = ['method' => (string) $u['methodCode'], 'amount' => (float) $u['amount']];
            $brand += (float) $u['amount'];
        }
        if ($mode === 'split') {
            foreach ((array) ($p['parts'] ?? []) as $x) $parts[] = ['method' => (string) $x['method'], 'amount' => (float) $x['amount']];
        } elseif ($mode !== 'credit') {
            // [2026-12-25 Võ Hoàng] G8: phần ghi nợ (order.debt.amount, như kế toán) không có phiếu thu — còn là công nợ khách (đóng góp)
            $parts[] = ['method' => $mode, 'amount' => (float) $order['total'] - (float) ($order['debt']['amount'] ?? 0) - $brand];
        }
        $parts = array_merge($parts, $brand_parts);
        // [2026-12-25 Võ Hoàng] G8: đơn chờ trả tiền QR (đơn gốc WP của shop local) — phần QR chưa về không ghi phiếu thu; xác nhận đã nhận
        // tiền thì đơn ghi lại (phiên bản sau) có phiếu thu QR. Như kế toán NT-BH-057: thu tiền QR ghi lúc xác nhận (đóng góp)
        if (($order['status'] ?? '') === 'awaiting_payment') {
            $qr = [];
            foreach ((array) ($order['qr']['parts'] ?? []) as $x) $qr[(string) ($x['methodCode'] ?? '')] = true;
            $parts = array_values(array_filter($parts, static function ($x) use ($qr, $mode) { return $mode !== 'qr' && !isset($qr[$x['method']]); }));
        }
        $parts = array_values(array_filter($parts, static function ($x) { return $x['amount'] > 0; }));
        if (!$parts) return [['method' => 'cash', 'amount' => 0.0, 'receipt_method' => 'cash', 'label' => 'Tiền mặt', 'placeholder' => true]];
        $names = (array) ($ctx['payment_names'] ?? []);
        $out = [];
        foreach ($parts as $x) {
            $m = $x['method'];
            $label = (string) ($names[$m] ?? '');
            if ($m === 'qr') $label = 'QR VTB CT';
            $out[] = ['method' => $m, 'amount' => $x['amount'], 'receipt_method' => self::receipt_method($m), 'label' => $label, 'placeholder' => false];
        }
        return $out;
    }

    private static function receipt_method($m)
    {
        if ($m === 'doi_tru') return 'doi_tru';
        if (in_array($m, ['qr', 'transfer', 'bank_transfer'], true) || strpos($m, 'ttck_up_') === 0) return 'bank_transfer';
        if ($m === 'card') return 'card';
        if (strpos($m, 'voucher') === 0) return 'voucher';
        if (class_exists('TGS_POS_Payment_Method')) return (string) TGS_POS_Payment_Method::receipt_code($m);
        return 'cash';
    }

    private static function sale_meta(array $order, array $receipts, $now)
    {
        $p = (array) ($order['payment'] ?? []);
        $split = ($p['mode'] ?? '') === 'split';
        $rows = array_map(static function ($r) { return ['method' => $r['method'], 'amount' => $r['amount'], 'label' => $r['label']]; }, array_filter($receipts, static function ($r) { return !$r['placeholder']; }));
        $meta = [
            'is_closed' => true,
            'closed_reason' => 'Đã tạo phiếu thu',
            'closed_at' => $now,
            'created_via' => 'pos',
            'delivery_method' => 'Tại chỗ',
            'payment_method' => $split ? 'split' : (string) ($p['mode'] ?? 'cash'),
            'payment_method_label' => $split ? 'Hỗn hợp' : (string) ($rows[0]['label'] ?? 'Tiền mặt'),
            'payment_receipts' => array_values($rows),
            'pending_payment_receipts' => [],
            'is_split_payment' => $split ? 1 : 0,
            'payment_sync_status' => ($order['status'] ?? '') === 'awaiting_payment' ? 'pending' : 'completed',
        ];
        if (($p['mode'] ?? '') === 'credit') $meta['credit_sale'] = 1;
        $meta['checkout_token'] = (string) $order['id'];
        $meta['customer_cash_given'] = (float) ($p['cashGiven'] ?? 0);
        if (!empty($order['policyRefs'])) $meta['policy_refs'] = $order['policyRefs'];
        if (!empty($order['invoiceBuyer'])) {
            $meta['invoice_buyer'] = $order['invoiceBuyer'];
            $tax_buyer = self::tax_invoice_buyer((array) $order['invoiceBuyer']);
            if ($tax_buyer) $meta['tax_invoice_buyer'] = $tax_buyer;
        }
        return $meta;
    }

    /**
     * [19/11/2026 Võ Hoàng] NT-BH-034 (thử thật): người mua đã chốt chép thêm sang khoá `tax_invoice_buyer` (customer_*) —
     * đúng khoá plugin hoá đơn Viettel đọc lại (TGS_Viettel_Invoice_Flow_Service::saved_invoice_buyer) khi điền sẵn màn review,
     * gửi lại bằng cron / nút gửi lại ở trang quản trị. Ở shop React plugin KHÔNG tự lưu được: hàng rào ghi chặn câu UPDATE
     * local_ledger trỏ sang dòng meta mới, và bản sao đơn ghi đè cả meta mỗi lần đơn đổi phiên bản.
     */
    private static function tax_invoice_buyer(array $b)
    {
        $map = ['name' => 'customer_name', 'companyName' => 'customer_company_name', 'taxCode' => 'customer_tax_code', 'address' => 'customer_address', 'phone' => 'customer_phone', 'email' => 'customer_email'];
        $out = [];
        foreach ($map as $from => $to) {
            $v = isset($b[$from]) && is_scalar($b[$from]) ? trim((string) $b[$from]) : '';
            if ($v !== '') $out[$to] = $v;
        }
        return $out;
    }

    private static function pos_payment(array $order, array $receipts, $now)
    {
        $p = (array) ($order['payment'] ?? []);
        $total = round((float) $order['total']);
        $paid = ($p['mode'] ?? '') === 'cash' ? round((float) ($p['cashGiven'] ?? 0)) : $total;
        if ($paid <= 0) $paid = $total;
        $change = max(0, min(round((float) ($p['change'] ?? 0)), $paid));
        $rows = array_values(array_map(static function ($r) { return ['method' => $r['method'], 'amount' => $r['amount'], 'label' => $r['label']]; }, array_filter($receipts, static function ($r) { return !$r['placeholder']; })));
        return [
            'total_amount' => (float) $total,
            'customer_paid' => (float) $paid,
            'change_amount' => (float) $change,
            'actual_received' => (float) max(0, $paid - $change),
            'balance_diff' => (float) (max(0, $paid - $change) - $total),
            'payment_method' => ($p['mode'] ?? '') === 'split' ? 'split' : (string) ($p['mode'] ?? 'cash'),
            'payment_method_label' => ($p['mode'] ?? '') === 'split' ? 'Hỗn hợp' : (string) ($rows[0]['label'] ?? ''),
            'is_split_payment' => ($p['mode'] ?? '') === 'split' ? 1 : 0,
            'receipts' => $rows,
            'pending_receipts' => [],
            'captured_at' => $now,
        ];
    }

    /**
     * Danh mục WP cho các dòng đơn (local_product_name_id = global_product_name_id như POS cũ).
     * Trả ['item' => item_id → dòng, 'sku' => mã → dòng]. Tra item_id chỉ khi website đã có cột (migration 2026_11_09_000100
     * của tgs_shop_management); một item_id nhiều dòng (mã con HSD…) thì lấy mã gốc (không có mã cha), id nhỏ nhất.
     */
    private static function catalog(array $lines)
    {
        global $wpdb;
        $out = ['item' => [], 'sku' => []];
        $skus = array_values(array_unique(array_filter(array_map(static function ($l) { return (string) ($l['sku'] ?? ''); }, $lines))));
        $ids = array_values(array_unique(array_filter(array_map(static function ($l) { return (string) ($l['itemId'] ?? ''); }, $lines))));
        // [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] SW1-10 — D002-7: chỉ đổi tên bảng qua tgs_catalog_table() (cờ global = bảng mạng như cũ; chủ chốt 23/11 sửa đường thanh toán).
        $t = defined('TGS_TABLE_GLOBAL_PRODUCT_NAME') ? tgs_catalog_table('product') : tgs_catalog_table('product');
        $has_item = $ids && self::has_item_id_column($t);
        $cols = 'global_product_name_id, global_product_sku, global_product_is_tracking, global_product_is_kct' . ($has_item ? ', global_product_item_id' : '');
        if ($skus) {
            $ph = implode(',', array_fill(0, count($skus), '%s'));
            foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT {$cols} FROM {$t} WHERE global_product_sku IN ({$ph})", $skus)) as $r) {
                $out['sku'][(string) $r->global_product_sku] = $r;
            }
        }
        if ($has_item) {
            $ph = implode(',', array_fill(0, count($ids), '%s'));
            $order_by = self::has_column($t, 'global_product_parent_sku')
                ? "(global_product_parent_sku IS NULL OR global_product_parent_sku = '') DESC, global_product_name_id"
                : 'global_product_name_id';
            foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT {$cols} FROM {$t} WHERE global_product_item_id IN ({$ph}) ORDER BY {$order_by}", $ids)) as $r) {
                $k = (string) $r->global_product_item_id;
                if (!isset($out['item'][$k])) $out['item'][$k] = $r;
            }
        }
        return $out;
    }

    /** Dòng danh mục của một dòng đơn: theo item_id trước (mã cùng item_id thì giữ đúng dòng mã), không có thì theo mã. */
    private static function cat_of(array $l, array $catalog)
    {
        $sku = (string) ($l['sku'] ?? '');
        $id = (string) ($l['itemId'] ?? '');
        $by_sku = $catalog['sku'][$sku] ?? null;
        if ($id !== '') {
            if ($by_sku && (string) ($by_sku->global_product_item_id ?? '') === $id) return $by_sku;
            if (isset($catalog['item'][$id])) return $catalog['item'][$id];
        }
        return $by_sku;
    }

    private static function has_item_id_column($t)
    {
        return self::has_column($t, 'global_product_item_id');
    }

    private static function has_column($t, $col)
    {
        static $seen = [];
        $k = $t . '.' . $col;
        if (!isset($seen[$k])) {
            global $wpdb;
            $seen[$k] = !empty($wpdb->get_results($wpdb->prepare("SHOW COLUMNS FROM `{$t}` LIKE %s", $col)));
        }
        return $seen[$k];
    }

    /** Mã phiếu thu cố định theo id đơn (BTT + 8 số, chèn một chữ — 12 ký tự như POS cũ): gửi lại không đổi mã. */
    public static function receipt_code($order_id, $i)
    {
        $letters = 'ADEFGHJKLMNPQRSUVWXY';
        $h = sprintf('%u', crc32($order_id . '#' . $i));
        $digits = str_pad(substr($h, -8), 8, '0', STR_PAD_LEFT);
        $letter = $letters[intval($h) % strlen($letters)];
        $pos = intval(substr($h, 0, 1)) % 8;
        return 'BTT' . substr($digits, 0, $pos) . $letter . substr($digits, $pos);
    }

    /** PX{yymmdd}_{blog}_{seq4}: gửi lại giữ mã đã cấp (đọc qua bảng trạng thái bản sao), lần đầu lấy số kế tiếp trong ngày. */
    private static function export_code($order_id, $role, $business_date, $blog_id, $offset = 0)
    {
        global $wpdb;
        $state = $wpdb->prefix . 'tgs_pos_mirror';
        $ledger_t = $wpdb->prefix . 'local_ledger';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $state)) === $state) {
            $known = $wpdb->get_var($wpdb->prepare("SELECT l.local_ledger_code FROM {$state} s JOIN {$ledger_t} l ON l.local_ledger_id = s.ledger_id WHERE s.pg_id = %s AND s.role = %s", $order_id, $role));
            if ($known) return (string) $known;
        }
        $ymd = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $business_date) ? substr(str_replace('-', '', $business_date), 2) : current_time('ymd');
        $prefix = 'PX' . $ymd . '_' . $blog_id . '_';
        $last = (string) $wpdb->get_var($wpdb->prepare("SELECT MAX(local_ledger_code) FROM {$ledger_t} WHERE local_ledger_type = 2 AND local_ledger_code LIKE %s", $wpdb->esc_like($prefix) . '%'));
        $seq = $last !== '' ? intval(substr($last, strlen($prefix))) : 0;
        return $prefix . str_pad((string) ($seq + 1 + $offset), 4, '0', STR_PAD_LEFT);
    }

    private static function local_time($iso, $fallback)
    {
        $ts = is_string($iso) ? strtotime($iso) : false;
        return $ts ? get_date_from_gmt(gmdate('Y-m-d H:i:s', $ts)) : $fallback;
    }

    /**
     * Tên kênh bán ghi vào ô nguồn bán (meta pos_sale_source) như POS cũ (NT-BH-031). Thứ tự: tên kênh trên đơn của kế toán
     * (saleSourceName) → tên máy gửi kèm (context.saleSourceName, đơn dự phòng) → mặc định "Gần shop". Không ghi mã kênh (GAN_SHOP, ZALO…).
     */
    private static function sale_source_name(array $order, array $ctx): string
    {
        $name = trim((string) ($order['saleSourceName'] ?? ''));
        if ($name === '') {
            $ctx_name = trim((string) ($ctx['sale_source_name'] ?? ''));
            // Sự kiện cũ chuyển mã kênh vào đây: mã dạng GAN_SHOP / tai_quay không phải tên — bỏ, dùng mặc định.
            if ($ctx_name !== '' && !preg_match('/^[A-Z0-9_]+$/', $ctx_name) && $ctx_name !== 'tai_quay') $name = $ctx_name;
        }
        return $name !== '' ? $name : 'Gần shop';
    }
}
