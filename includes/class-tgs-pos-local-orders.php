<?php
// [2026-12-24 Võ Hoàng] G5 — WP ghi GỐC đơn bán cho shop nguồn `local`: kiểm luật, giữ tồn, số phiếu, sổ + hộp thư đi một giao dịch (đóng góp)
/**
 * ĐƠN BÁN GHI GỐC Ở WORDPRESS (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN §4.3–4.4, ADR G0: POS là nơi gốc của chứng từ bán; kế toán nhận qua hộp
 * thư đi — G6 — và chỉ trả biên nhận).
 *
 *   POST /wp-json/tgs-pos/v1/pos/orders   OrderDraft (cùng hợp đồng POST /pos/orders của kế toán)
 *       → 201 { ok, data: { order, nextReservedCodes, einvoiceReview } }; gửi lại cùng id đơn → 200 + Idempotent-Replayed: true (đúng phản hồi cũ)
 *
 * Chỉ khi shop ở nguồn `local` (TGS_POS_Local_Api::can_sell; mặc định ketoan → 409). Các bước:
 *  1. Khoá theo id đơn (GET_LOCK) + bảng tgs_pos_local_orders: gửi trùng / gửi song song không ghi hai đơn.
 *  2. Ca: bắt buộc mở ca (cài đặt BH17 requireOpenShift) mà chưa có ca WP → 409 SHIFT_NOT_OPEN.
 *  3. Luật: TGS_POS_Order_Rules::check (bản PHP của pos-core orderRules.ts, giỏ mẫu TS == PHP) trên danh mục / giá / thuế / ĐVT của shop
 *     (TGS_POS_Doc_Lap_Rest::catalog_items). Trước G8: CHỈ tiền mặt (chốt 24/12 ý 3); voucher / đổi điểm chặn (ý 8); giảm tay / quà tay chặn
 *     tới khi có quyền ở WP (bộ lọc tgs_pos_local_allow_manual, mặc định tắt). Lỗi → 422 mã luật đầu tiên + details.issues.
 *  4. Tồn: khoá từng mã (GET_LOCK theo thứ tự mã) rồi so tồn sổ (TGS_POS_Doc_Lap_Rest::stock_rows) — thiếu → 409 OUT_OF_STOCK
 *     (POS React chặn bán quá tồn, chốt 25/11).
 *  5. Số phiếu: số máy gửi (claim: đúng máy, còn hạn, chưa dùng) hoặc cấp ngay một số (issue_one) — không chặn bán vì số.
 *  6. Sổ: TGS_POS_Order_Mapper::to_mirror (entity local_order) → TGS_POS_Ledger_Mirror::apply; CÙNG giao dịch ghi dòng tgs_pos_local_orders
 *     (phản hồi để trả lại khi gửi trùng) và dòng hộp thư đi (topic pos.order) cho G6. Một bước lỗi → huỷ cả.
 *  P-0: không gọi kế toán, cầu nối hay tsm ở đường này; lớp nào thiếu thì dùng bản dự phòng của POS.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Local_Orders
{
    const TOPIC = 'pos.order';
    const LOCK_WAIT = 5;

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        register_rest_route(TGS_POS_Local_Api::NS, '/pos/orders', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'rest_create'],
            'permission_callback' => ['TGS_POS_Local_Api', 'can_sell'],
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Hàm thuần                                                          */
    /* ------------------------------------------------------------------ */

    /** Product (khuôn danh mục G3) → RuleItem của luật kiểm đơn. */
    public static function rule_item(array $p)
    {
        $units = [];
        foreach ((array) ($p['units'] ?? []) as $u) {
            $units[] = ['unit' => (string) $u['unit'], 'ratio' => (float) $u['ratio'], 'price' => $u['price'] === null ? null : (int) $u['price']];
        }
        if (!$units && (string) ($p['unitName'] ?? '') !== '') {
            $units[] = ['unit' => (string) $p['unitName'], 'ratio' => 1.0, 'price' => (int) ($p['price'] ?? 0) > 0 ? (int) $p['price'] : null];
        }
        return ['sku' => (string) $p['sku'], 'taxRate' => $p['taxRate'] ?? null, 'sellable' => true, 'units' => $units];
    }

    /** Phần OrderDraft luật đọc. */
    public static function rule_draft(array $d)
    {
        $out = [
            'lines' => array_values(array_filter((array) ($d['lines'] ?? []), 'is_array')),
            'payment' => is_array($d['payment'] ?? null) ? $d['payment'] : ['mode' => ''],
            'clientTotal' => $d['clientTotal'] ?? null,
        ];
        foreach (['reservedCode', 'shipCollect', 'loyalty'] as $k) {
            if (isset($d[$k])) $out[$k] = $d[$k];
        }
        return $out;
    }

    /** Khách trên đơn (OrderCustomer) từ khách của OrderDraft. */
    public static function customer(array $c)
    {
        $extra = [];
        foreach (['email', 'address', 'companyName', 'taxCode'] as $k) {
            if (isset($c[$k]) && is_scalar($c[$k]) && trim((string) $c[$k]) !== '') $extra[$k] = sanitize_text_field((string) $c[$k]);
        }
        if (!empty($c['phone'])) {
            $phone = class_exists('TGS_POS_Doc_Lap_Rest') ? TGS_POS_Doc_Lap_Rest::normalize_phone((string) $c['phone']) : preg_replace('/\D+/', '', (string) $c['phone']);
            return ['id' => $phone, 'name' => sanitize_text_field((string) ($c['name'] ?? '')), 'phone' => $phone] + $extra;
        }
        if (!empty($c['partnerId'])) {
            return ['id' => sanitize_text_field((string) $c['partnerId']), 'name' => '', 'phone' => ''] + $extra;
        }
        return ['id' => '', 'name' => 'Khách lẻ', 'phone' => ''];
    }

    /** Số lượng theo đơn vị nhỏ nhất của từng mã (dòng bán + quà). @return array<string, float> */
    public static function base_qty(array $draft_lines, array $rule_lines)
    {
        $ratio = [];
        foreach ($rule_lines as $l) $ratio[(string) $l['lineId']] = (float) $l['unitRatio'];
        $out = [];
        foreach ($draft_lines as $l) {
            $sku = (string) ($l['sku'] ?? '');
            $out[$sku] = ($out[$sku] ?? 0) + (float) $l['unitQty'] * ($ratio[(string) ($l['lineId'] ?? '')] ?? 1.0);
        }
        ksort($out, SORT_STRING);
        return $out;
    }

    /**
     * Đơn hoàn tất (khuôn Order) từ bản nháp + kết quả luật + danh mục.
     * @param array $draft OrderDraft
     * @param array $res   kết quả TGS_POS_Order_Rules::check
     * @param array $products sku → Product
     * @param array $meta  code, shiftId, createdAt, cashier, cashierId, branch, saleSourceName
     */
    public static function build_order(array $draft, array $res, array $products, array $meta)
    {
        $by_id = [];
        foreach ($res['lines'] as $l) $by_id[(string) $l['lineId']] = $l;
        $lines = [];
        foreach ($draft['lines'] as $d) {
            $r = $by_id[(string) $d['lineId']];
            $p = $products[(string) $d['sku']] ?? [];
            $promo = isset($d['promoDiscount']) && !isset($d['manualDiscount']) ? (int) $r['discount'] : 0;
            $line = [
                'lineId' => (string) $d['lineId'],
                'productId' => (string) ($d['productId'] ?? ($p['id'] ?? $d['sku'])),
                'sku' => (string) $d['sku'],
                'name' => (string) ($p['name'] ?? $d['sku']),
                'unitName' => (string) $d['unitName'],
                'unitQty' => $d['unitQty'] + 0,
                'unitRatio' => $r['unitRatio'] + 0,
                'clientUnitPrice' => (int) $d['clientUnitPrice'],
                'unitPrice' => (int) $r['unitPrice'],
                'taxRate' => $r['taxRate'] + 0,
                'amount' => (int) $r['net'],
                'taxAmount' => (int) $r['tax'],
                'promoDiscount' => $promo,
                'promotions' => $promo > 0 && !empty($d['promotionId']) ? [['promotionId' => (int) $d['promotionId'], 'amount' => $promo]] : [],
                'itemId' => $p['itemId'] ?? null,
                'sendTax' => (bool) ($p['sendTax'] ?? true),
            ];
            foreach (['isGift', 'giftKey', 'promotionId', 'policyRef', 'manualDiscount', 'manualReason', 'note', 'warehouseCode'] as $k) {
                if (isset($d[$k])) $line[$k] = $d[$k];
            }
            $lines[] = $line;
        }
        $order = [
            'id' => (string) $draft['id'],
            'code' => (string) $meta['code'],
            'status' => 'completed',
            'businessDate' => (string) $draft['businessDate'],
            'createdAt' => (string) $meta['createdAt'],
            'customer' => self::customer((array) ($draft['customer'] ?? [])),
            'lines' => $lines,
            'subtotal' => (int) $res['subtotal'],
            'taxTotal' => (int) $res['taxTotal'],
            'total' => (int) $res['total'],
            'payment' => ['mode' => 'cash', 'cashGiven' => (int) $draft['payment']['cashGiven'], 'change' => (int) $res['change']],
            'flags' => ['oversold' => false, 'promoMismatch' => false],
            'promotions' => [],
            'mirror' => ['status' => 'done'],
            'shiftId' => (string) $meta['shiftId'],
            'cashier' => (string) $meta['cashier'],
            'cashierId' => (string) $meta['cashierId'],
            'branch' => $meta['branch'],
            'saleSourceName' => (string) $meta['saleSourceName'],
        ];
        if (!empty($draft['saleSource'])) $order['saleSource'] = sanitize_text_field((string) $draft['saleSource']);
        if (isset($draft['note']) && is_scalar($draft['note']) && trim((string) $draft['note']) !== '') $order['note'] = sanitize_textarea_field((string) $draft['note']);
        if (!empty($draft['policyRefs']) && is_array($draft['policyRefs'])) $order['policyRefs'] = array_values($draft['policyRefs']);
        if (!empty($draft['einvoiceDraft']) && is_array($draft['einvoiceDraft'])) $order['invoiceBuyer'] = array_map('sanitize_text_field', array_filter($draft['einvoiceDraft'], 'is_scalar'));
        return $order;
    }

    /* ------------------------------------------------------------------ */
    /* REST                                                               */
    /* ------------------------------------------------------------------ */

    /** @param WP_REST_Request $req */
    public static function rest_create($req)
    {
        $draft = TGS_POS_Local_Api::body($req);
        if (!$draft) return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Thân đơn không phải JSON.', 400);
        $id = (string) ($draft['id'] ?? '');
        if (!preg_match('/^[0-9a-f-]{8,64}$/i', $id)) return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Thiếu id đơn (UUID).', 400, ['field' => 'id']);
        $date = TGS_POS_Local_Api::date_or_empty($draft['businessDate'] ?? '');
        if ($date === '') return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Ngày bán không hợp lệ.', 400, ['field' => 'businessDate']);
        if (!isset($draft['lines']) || !is_array($draft['lines']) || !isset($draft['payment']) || !is_array($draft['payment'])) {
            return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Thiếu dòng hàng / thanh toán.', 400);
        }
        foreach ($draft['lines'] as $l) {
            if (!is_array($l) || !is_string($l['lineId'] ?? null) || !is_string($l['sku'] ?? null) || !is_string($l['unitName'] ?? null)) {
                return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Dòng hàng thiếu lineId / sku / unitName.', 400, ['field' => 'lines']);
            }
        }
        $device = TGS_POS_Local_Api::device_id($req, $draft);
        $key = substr(trim((string) $req->get_header('idempotency_key')), 0, 100);
        TGS_POS_Local_Api::ensure_schema();

        global $wpdb;
        $lock = 'tgs_pos_order_' . get_current_blog_id() . '_' . md5($id);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock, self::LOCK_WAIT)) !== 1) {
            return TGS_POS_Local_Api::fail('IN_PROGRESS', 'Đơn đang được ghi ở yêu cầu khác — thử lại sau giây lát.', 409);
        }
        try {
            return self::create_locked($draft, $id, $date, $device, $key);
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    private static function replay($id)
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT response FROM ' . TGS_POS_Local_Api::table('local_orders') . ' WHERE order_id = %s', $id), ARRAY_A);
        if (!$row) return null;
        $data = json_decode((string) $row['response'], true);
        return TGS_POS_Local_Api::ok(is_array($data) ? $data : [], 200, ['Idempotent-Replayed' => 'true']);
    }

    private static function create_locked(array $draft, $id, $date, $device, $key)
    {
        global $wpdb;
        $again = self::replay($id);
        if ($again) return $again;

        $branch = TGS_POS_Local_Api::branch_code();
        if ($branch === '') return TGS_POS_Local_Api::fail('POS-WP-BRANCH_MISSING', 'Cửa hàng chưa có mã chi nhánh.', 503);

        // Ca.
        $require = false;
        if (class_exists('TGS_POS_Doc_Lap_Rest')) {
            $set = TGS_POS_Doc_Lap_Rest::sale_setting_bootstrap($branch);
            $require = !empty($set['requireOpenShift']);
        }
        $shift = TGS_POS_Local_Shift::current();
        if (!$shift && $require) return TGS_POS_Local_Api::fail('SHIFT_NOT_OPEN', 'Chưa mở ca — mở ca rồi bán.', 409);
        $shift_id = $shift ? (string) $shift['shift_id'] : 'ngay-' . $date;

        // Luật.
        $skus = array_values(array_unique(array_map(static function ($l) { return (string) $l['sku']; }, $draft['lines'])));
        $items = class_exists('TGS_POS_Doc_Lap_Rest') ? TGS_POS_Doc_Lap_Rest::catalog_items(null, $skus) : [];
        if (is_wp_error($items)) return TGS_POS_Local_Api::fail($items->get_error_code(), $items->get_error_message(), 503);
        $products = [];
        $catalog = [];
        foreach ($items as $p) {
            $products[(string) $p['sku']] = $p;
            $catalog[(string) $p['sku']] = self::rule_item($p);
        }
        $cash = TGS_POS_Local_Shift::cash_method();
        $ctx = [
            'catalog' => $catalog,
            'allowManual' => (bool) apply_filters('tgs_pos_local_allow_manual', false, get_current_user_id()),
            'cashMethods' => [$cash['code']],
            'minTotal' => 0,
        ];
        $res = TGS_POS_Order_Rules::check(self::rule_draft($draft), $ctx);
        if (!$res['ok']) {
            // Khuôn lỗi của module pos kế toán: details { reason: POS_<mã>, items } — máy bán đổi về mã <mã>, details = items (client.ts toApiErrorBody).
            $first = $res['issues'][0];
            $items = [];
            foreach ($res['issues'] as $i) {
                if ($i['code'] === $first['code'] && isset($i['sku'])) $items[] = ['sku' => (string) $i['sku'], 'lineId' => (string) ($i['lineId'] ?? '')];
            }
            return TGS_POS_Local_Api::fail((string) $first['code'], self::rule_message((string) $first['code'], $first['sku'] ?? ''), 422, ['reason' => 'POS_' . $first['code'], 'items' => $items, 'issues' => $res['issues']]);
        }

        // Kênh bán (NT-BH-031): mã lạ / đã ngừng → 400 như kế toán; không gửi = kênh đầu danh sách (Gần shop).
        $source = isset($draft['saleSource']) ? (string) $draft['saleSource'] : '';
        $source_name = null;
        foreach (TGS_POS_Doc_Lap_Rest::sale_sources() as $s) {
            if ($source === '' ? $source_name === null : $s['code'] === $source) $source_name = (string) $s['name'];
        }
        if ($source_name === null) {
            if ($source !== '') return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Kênh bán không có hoặc đã ngừng dùng.', 400, ['reason' => 'POS_SALE_SOURCE']);
            $source_name = '';
        }

        // Tồn: khoá từng mã theo thứ tự (hai đơn cùng mã không cùng thấy "còn đủ").
        $need = self::base_qty($draft['lines'], $res['lines']);
        $held = [];
        try {
            foreach (array_keys($need) as $sku) {
                $name = 'tgs_pos_stock_' . get_current_blog_id() . '_' . md5($sku);
                if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $name, self::LOCK_WAIT)) !== 1) {
                    return TGS_POS_Local_Api::fail('IN_PROGRESS', 'Đang có đơn khác giữ mã ' . $sku . ' — thử lại.', 409);
                }
                $held[] = $name;
            }
            $short = [];
            foreach (TGS_POS_Doc_Lap_Rest::stock_rows(array_keys($need), (int) get_current_blog_id()) as $s) {
                $q = $need[(string) $s['sku']] ?? 0;
                if ($q > (float) $s['available'] + 0.0000001) $short[] = ['sku' => (string) $s['sku'], 'need' => $q, 'have' => $s['available']];
            }
            if ($short) {
                // Như kế toán NT-BH-021 (POS_STOCK_SHORT, items { sku, need, have }): máy bán ghép tên hàng, số cần / tồn.
                return TGS_POS_Local_Api::fail('OUT_OF_STOCK', 'Không đủ tồn: ' . implode(', ', array_column($short, 'sku')) . '.', 409, ['reason' => 'POS_STOCK_SHORT', 'items' => $short]);
            }
            return self::write($draft, $id, $date, $device, $key, $res, $products, $shift_id, $branch, $cash, $source_name);
        } finally {
            foreach ($held as $name) $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
        }
    }

    private static function write(array $draft, $id, $date, $device, $key, array $res, array $products, $shift_id, $branch, array $cash, $source_name)
    {
        global $wpdb;
        // Số phiếu (giao dịch ngắn riêng: số đã ghi cho đơn thì lần gửi lại dùng đúng số đó).
        $code = TGS_POS_Local_Sequence::code_of_order($id);
        if ($code === null) {
            $wpdb->query('START TRANSACTION');
            $claim = TGS_POS_Local_Sequence::claim((string) ($draft['reservedCode'] ?? ''), $device, $id);
            $code = $claim['ok'] ? strtoupper(trim((string) $draft['reservedCode'])) : TGS_POS_Local_Sequence::issue_one($id, $device, $date);
            if (is_wp_error($code)) {
                $wpdb->query('ROLLBACK');
                $d = $code->get_error_data();
                return TGS_POS_Local_Api::fail($code->get_error_code(), $code->get_error_message(), is_array($d) && isset($d['status']) ? (int) $d['status'] : 500);
            }
            $wpdb->query('COMMIT');
            TGS_POS_Local_Sequence::after_commit($code);
        }

        $u = wp_get_current_user();
        $now = gmdate('Y-m-d H:i:s');
        $order = self::build_order($draft, $res, $products, [
            'code' => $code,
            'shiftId' => $shift_id,
            'createdAt' => TGS_POS_Local_Api::iso_utc($now),
            'cashier' => (string) $u->display_name,
            'cashierId' => 'user:' . (int) $u->ID,
            'branch' => ['code' => $branch, 'name' => (string) get_bloginfo('name'), 'taxCode' => ''],
            'saleSourceName' => $source_name,
        ]);
        $next = array_values(array_diff(TGS_POS_Local_Sequence::unused_for_device($device), [$code]));
        $response = ['order' => $order, 'nextReservedCodes' => $next, 'einvoiceReview' => ['required' => false, 'lines' => [], 'warnings' => []]];

        $doc = TGS_POS_Order_Mapper::to_mirror($order, [
            'blog_id' => get_current_blog_id(),
            'user_id' => (int) $u->ID,
            'sale_source_name' => $source_name,
            'payment_names' => ['cash' => $cash['name'], $cash['code'] => $cash['name']],
            'entity' => 'local_order',
            'version' => 1,
        ]);
        if (is_wp_error($doc)) {
            $d = $doc->get_error_data();
            return TGS_POS_Local_Api::fail($doc->get_error_code(), $doc->get_error_message(), is_array($d) && isset($d['status']) ? (int) $d['status'] : 422);
        }
        // Gửi kế toán ở G6: thân như máy gửi kế toán khi offline (offlineCreatedAt), mang số WP đã cấp.
        $outbound = $draft;
        $outbound['reservedCode'] = $code;
        $outbound['branchCode'] = $branch;
        $outbound['shiftId'] = $shift_id;
        $outbound['offlineCreatedAt'] = $order['createdAt'];
        // Số do WP cấp (ADR G0): kế toán giữ đúng số này khi nháp mang codeSource "wp" (open-ketoan NT-BH-140).
        $outbound['codeSource'] = 'wp';
        $hash = hash('sha256', (string) wp_json_encode($draft));
        $doc['on_write'] = static function ($result) use ($wpdb, $id, $key, $hash, $code, $device, $shift_id, $date, $order, $response, $outbound, $now) {
            $sale_id = (int) ($result['ledger_ids']['sale'] ?? 0);
            $ok = $wpdb->insert(TGS_POS_Local_Api::table('local_orders'), [
                'order_id' => $id, 'idem_key' => $key, 'request_hash' => $hash, 'code' => $code, 'device_id' => $device,
                'user_id' => get_current_user_id(), 'shift_id' => $shift_id, 'business_date' => $date, 'total' => (int) $order['total'],
                'cash_in' => (int) $order['total'], 'ledger_sale_id' => $sale_id, 'response' => (string) wp_json_encode($response), 'created_at' => $now,
            ]);
            if (!$ok) return new WP_Error('POS_LOCAL_ORDER_DB', 'Không ghi được đơn: ' . $wpdb->last_error, ['status' => 500]);
            $ok = $wpdb->insert(TGS_POS_Local_Api::table('outbox'), [
                'topic' => self::TOPIC, 'ref_id' => $id, 'ref_code' => $code,
                'payload' => (string) wp_json_encode(['draft' => $outbound, 'order' => $order, 'ledgerIds' => $result['ledger_ids']]),
                'status' => 'pending', 'attempts' => 0, 'next_at' => $now, 'created_at' => $now,
            ]);
            if (!$ok) return new WP_Error('POS_OUTBOX_DB', 'Không ghi được hộp thư đi: ' . $wpdb->last_error, ['status' => 500]);
            return true;
        };
        $r = TGS_POS_Ledger_Mirror::apply($doc);
        if (is_wp_error($r)) {
            $d = $r->get_error_data();
            return TGS_POS_Local_Api::fail($r->get_error_code(), $r->get_error_message(), is_array($d) && isset($d['status']) ? (int) $d['status'] : 500);
        }
        if (!empty($r['skipped'])) {
            // Khoá pg:<id> đã có chứng từ (vd đơn dự phòng cùng id) mà chưa có dòng đơn gốc: không ghi đè, báo để đối chiếu.
            return TGS_POS_Local_Api::fail('POS_ORDER_CONFLICT', 'Id đơn đã có chứng từ khác ở sổ — cần đối chiếu.', 409);
        }
        do_action('tgs_pos_local_order_created', $order, $r['ledger_ids']);
        return TGS_POS_Local_Api::ok($response, 201);
    }

    /** Câu báo thu ngân theo mã luật. */
    public static function rule_message($code, $sku = '')
    {
        $m = [
            'EMPTY_ORDER' => 'Đơn chưa có hàng.',
            'QTY_INVALID' => 'Số lượng không hợp lệ',
            'NOT_SELLABLE' => 'Mã không bán được ở cửa hàng',
            'TAX_NOT_DECLARED' => 'Mã chưa khai thuế suất',
            'UNIT_UNKNOWN' => 'Đơn vị tính không có trong danh mục',
            'NO_PRICE' => 'Mã chưa có giá bán',
            'PRICE_CHANGED' => 'Giá đã đổi — tải lại danh mục',
            'GIFT_WITHOUT_POLICY' => 'Quà không thuộc chương trình',
            'MANUAL_DISCOUNT' => 'Chưa có quyền giảm tay / quà tay ở chế độ bán độc lập',
            'MANUAL_REASON_REQUIRED' => 'Giảm tay / quà tay cần lý do',
            'DISCOUNT_INVALID' => 'Tiền giảm không hợp lệ',
            'PROMO_QTY_INVALID' => 'Số lượng khuyến mãi không hợp lệ',
            'TOTAL_MISMATCH' => 'Tổng tiền máy tính khác tổng cửa hàng tính lại — tải lại danh mục.',
            'BELOW_MIN_TOTAL' => 'Đơn dưới giá trị tối thiểu.',
            'PAYMENT_METHOD_NOT_ALLOWED' => 'Chế độ bán độc lập hiện chỉ nhận tiền mặt.',
            'CASH_INSUFFICIENT' => 'Tiền khách đưa chưa đủ.',
            'PAYMENT_MISMATCH' => 'Các phần thanh toán không khớp tổng đơn.',
            'DEBT_NOT_ALLOWED' => 'Không bán nợ.',
            'VOUCHER_NOT_AVAILABLE' => 'Voucher / đổi điểm tạm chưa dùng được ở chế độ bán độc lập.',
            'SHIP_COLLECT_NOT_ALLOWED' => 'Chưa thu hộ tiền ship ở chế độ bán độc lập.',
            'CODE_FROM_KETOAN' => 'Số phiếu của phần mềm kế toán không dùng ở đây.',
        ];
        $text = $m[$code] ?? 'Đơn không hợp lệ.';
        return $sku !== '' && substr($text, -1) !== '.' ? $text . ': ' . $sku . '.' : (substr($text, -1) === '.' ? $text : $text . '.');
    }
}

TGS_POS_Local_Orders::init();
