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
 *     (TGS_POS_Doc_Lap_Rest::catalog_items). G8 (chốt 25/12 ý 2): tiền mặt, chia tiền TM / CK / thẻ / QR, trả hết bằng QR theo danh mục
 *     hình thức kéo từ kế toán; có phần QR → đơn chờ trả tiền (awaiting_payment, TGS_POS_Local_Qr xác nhận / huỷ); voucher / đổi điểm chặn (ý 8); giảm tay / quà tay
 *     chỉ vai trò được cấp ở Mạng → POS React (TGS_POS_Local_Manual, chốt 04/12: không trần, lý do gõ tự do ≤ 200 ký tự, hạ quà bắt lý do).
 *     Lỗi → 422 mã luật đầu tiên + details.issues.
 *  3b. Khuyến mại (G7): TGS_POS_Promo_Check tính lại bằng luật Core bản PHP trên chương trình đã kéo về bảng mạng — bản đổi → 422
 *     PROMO_CHANGED; quà / tiền giảm vượt → 422 PROMO_INVALID; thiếu trường khách bắt buộc → 422 PROMO_CUSTOMER_REQUIRED. Trừ hạn mức
 *     (TGS_POS_Promo_Store::consume) ở bước 6 CÙNG giao dịch; hết → 422 PROMO_QUOTA kèm phần còn lại, không ghi gì.
 *     [2026-12-30] Chương trình phạm vi nhóm / nhãn / lọc lô: luật điền dòng bằng nhóm / nhãn / lô cầu nối đã kéo (như withClasses / withLots
 *     của Core). Lượt theo khách (`@khach`): hỏi kế toán theo SĐT (bộ lọc tgs_pos_promo_customer_refresh) rồi đếm như checkCustomerQuota;
 *     hết lượt → 422 PROMO_QUOTA "Khách … đã dùng hết lượt khuyến mại".
 *  4. Tồn: khoá từng mã (GET_LOCK theo thứ tự mã) rồi so tồn sổ (TGS_POS_Doc_Lap_Rest::stock_rows) — thiếu → 409 OUT_OF_STOCK
 *     (POS React chặn bán quá tồn, chốt 25/11). Shop nhiều kho (chốt 26/12): so theo (kho, mã) — dòng bán / kho bán, dòng quà / kho quà KKM.
 *  5. Số phiếu: số máy gửi (claim: đúng máy, còn hạn, chưa dùng) hoặc cấp ngay một số (issue_one) — không chặn bán vì số.
 *  6. Sổ: TGS_POS_Order_Mapper::to_mirror (entity local_order) → TGS_POS_Ledger_Mirror::apply; CÙNG giao dịch ghi dòng tgs_pos_local_orders
 *     (phản hồi để trả lại khi gửi trùng) và dòng hộp thư đi (topic pos.order) cho G6. Một bước lỗi → huỷ cả.
 *  P-0: không gọi kế toán, cầu nối hay tsm ở đường này; lớp nào thiếu thì dùng bản dự phòng của POS.
 *  G9a (mất mạng ở máy, 26/12): đơn máy bán lúc mất mạng gửi bù mang `offlineCreatedAt` (giờ bán trên máy) — bill đã in, khách đã cầm hàng.
 *     Như kế toán NT-BH-077 (offline-review.ts): KHÔNG từ chối vì lệch giá / quyền giảm tay / khuyến mại / hạn mức / tồn; ghi theo đúng tiền đã
 *     thu (giá máy), lý do chuẩn UPPER_SNAKE + order.offlineReview { outcome posted | pending_approval, reasons, offlineCreatedAt }; dòng đơn
 *     ghi review để đối soát đêm báo `offline_review`. Lỗi khuôn / dữ liệu (thiếu mã, ĐVT lạ, thanh toán sai, voucher…) vẫn từ chối như cũ.
 *     Số in trên bill (dải của chính máy) giữ nguyên kể cả khi dải hết hạn sau giờ bán; không giữ được thì cấp số mới + lý do CODE_REISSUED.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Local_Orders
{
    const TOPIC = 'pos.order';
    const LOCK_WAIT = 5;
    /** G8: hạn giữ mã QR như kế toán QR_HOLD_MS (5 phút). */
    const QR_HOLD = 300;

    /** G8: khuôn payment của đơn theo nháp đã qua luật (tiền mặt: tiền khách đưa + thối; chia tiền: các phần; QR: trả hết bằng QR). */
    public static function payment_of(array $p, array $res)
    {
        $mode = (string) ($p['mode'] ?? 'cash');
        if ($mode === 'split') {
            return ['mode' => 'split', 'parts' => array_values(array_map(static function ($x) { return ['method' => (string) $x['method'], 'amount' => (int) $x['amount']]; }, (array) ($p['parts'] ?? []))), 'change' => 0]
                + (!empty($res['debt']) ? ['debt' => (int) $res['debt']] : []);
        }
        if ($mode === 'qr') return ['mode' => 'qr', 'change' => 0];
        return ['mode' => 'cash', 'cashGiven' => (int) ($p['cashGiven'] ?? 0), 'change' => (int) $res['change']] + (!empty($res['debt']) ? ['debt' => (int) $res['debt']] : []);
    }

    /**
     * G8: tiền đã thu NGAY theo hình thức (không gồm phần QR chưa về): [mã => tiền]. Tiền mặt (mode cash) ghi theo mã tiền mặt $cash_code.
     * Phần QR chỉ tính khi $qr_paid.
     */
    public static function received(array $order, $cash_code, $qr_paid = false)
    {
        $p = (array) ($order['payment'] ?? []);
        $qr = [];
        foreach ((array) ($order['qr']['parts'] ?? []) as $x) $qr[(string) $x['methodCode']] = true;
        $out = [];
        $mode = (string) ($p['mode'] ?? 'cash');
        // [2027-01-02 Võ Hoàng] G10: voucher hãng kế toán đã trừ là một phần thu theo hình thức của đợt phát (không phải tiền mặt) (đóng góp)
        $brand = class_exists('TGS_POS_Local_Voucher') ? TGS_POS_Local_Voucher::brand_parts($order) : [];
        foreach ($brand as $m => $a) $out[$m] = $a;
        if ($mode === 'cash') {
            $out[$cash_code] = ($out[$cash_code] ?? 0) + (int) $order['total'] - (int) ($order['debt']['amount'] ?? 0) - array_sum($brand); // G8: phần ghi nợ không thu
        } elseif ($mode === 'split') {
            foreach ((array) ($p['parts'] ?? []) as $x) {
                if (isset($qr[(string) $x['method']]) && !$qr_paid) continue;
                if (TGS_POS_Return_Rules::is_offset((string) $x['method'])) continue; // G8: phần đối trừ của đổi hàng không phải tiền thu
                $out[(string) $x['method']] = ($out[(string) $x['method']] ?? 0) + (int) $x['amount'];
            }
        } elseif ($mode === 'qr' && $qr_paid) {
            foreach ((array) ($order['qr']['parts'] ?? []) as $x) $out[(string) $x['methodCode']] = (int) $x['amount'];
        }
        return array_filter($out, static function ($v) { return $v > 0; });
    }

    /** G8: phần đối trừ (doi_tru) của đơn đổi hàng. */
    public static function offset_of(array $order)
    {
        $n = 0;
        if ((string) ($order['payment']['mode'] ?? '') !== 'split') return 0;
        foreach ((array) ($order['payment']['parts'] ?? []) as $x) if (TGS_POS_Return_Rules::is_offset((string) ($x['method'] ?? ''))) $n += (int) $x['amount'];
        return $n;
    }

    /** G8: tên hình thức theo mã (danh mục kéo từ kế toán) cho bản sao sổ. */
    public static function payment_names(array $cash)
    {
        $names = ['cash' => $cash['name'], $cash['code'] => $cash['name']];
        if (class_exists('TGS_POS_Doc_Lap_Rest')) {
            foreach ((array) TGS_POS_Doc_Lap_Rest::payment_methods() as $m) $names[(string) $m['code']] = (string) $m['name'];
        }
        return $names;
    }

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
        foreach (['reservedCode', 'shipCollect', 'loyalty', 'giftEntitlements'] as $k) {
            if (isset($d[$k])) $out[$k] = $d[$k];
        }
        return $out;
    }

    /**
     * G8: khách trên đơn đủ để ghi nợ (như kế toán resolveCustomer + NT-BH-108): SĐT + tên gõ trên đơn, hoặc khách chọn theo mã / SĐT ở sổ khách
     * của shop (local_ledger_person) có tên + SĐT. Khách lẻ → false.
     */
    public static function debtor_ready(array $c)
    {
        $norm = static function ($v) { return class_exists('TGS_POS_Doc_Lap_Rest') ? TGS_POS_Doc_Lap_Rest::normalize_phone((string) $v) : preg_replace('/\D+/', '', (string) $v); };
        if (!empty($c['phone'])) {
            $name = trim((string) ($c['name'] ?? ''));
            $phone = (string) $norm($c['phone']);
            if ($name === '' && $phone !== '') $name = (string) self::person_name($phone, '');
            return TGS_POS_Order_Rules::debtor_ready($name, $phone);
        }
        if (!empty($c['partnerId'])) {
            global $wpdb;
            $t = $wpdb->prefix . 'local_ledger_person';
            $id = (string) $c['partnerId'];
            $row = $wpdb->get_row($wpdb->prepare("SELECT local_ledger_person_name AS n, local_ledger_person_phone AS p FROM {$t} WHERE is_deleted = 0 AND (local_ledger_person_code = %s OR local_ledger_person_phone = %s) ORDER BY local_ledger_person_id DESC LIMIT 1", $id, $norm($id)), ARRAY_A);
            return $row ? TGS_POS_Order_Rules::debtor_ready((string) $row['n'], (string) $norm($row['p'])) : false;
        }
        return false;
    }

    private static function person_name($phone, $default)
    {
        global $wpdb;
        $v = $wpdb->get_var($wpdb->prepare("SELECT local_ledger_person_name FROM {$wpdb->prefix}local_ledger_person WHERE is_deleted = 0 AND local_ledger_person_phone = %s ORDER BY local_ledger_person_id DESC LIMIT 1", (string) $phone));
        return $v !== null ? (string) $v : $default;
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
     * [2026-12-26 Võ Hoàng] Nhiều kho (chốt 26/12): kho của từng dòng theo phạm vi kho của shop (TGS_POS_Doc_Lap_Rest::warehouse_scope).
     * Dòng quà → kho quà (không có kho quà → bỏ mã: trừ kho bán); dòng bán → chỉ giữ mã khi đúng kho bán (mã khác → bỏ: kho bán).
     * $wh null (shop một kho / chưa biết kho bán) → giữ nguyên dòng như cũ (đóng góp)
     */
    public static function place_lines(array $draft_lines, ?array $wh)
    {
        if (!$wh) return $draft_lines;
        foreach ($draft_lines as $i => $l) {
            if (!is_array($l)) continue;
            if (!empty($l['isGift']) && $wh['gift'] !== null) {
                $l['warehouseCode'] = $wh['gift'];
            } elseif (!empty($l['isGift']) || !isset($l['warehouseCode']) || strcasecmp(trim((string) $l['warehouseCode']), $wh['sale']) !== 0) {
                unset($l['warehouseCode']);
            }
            $draft_lines[$i] = $l;
        }
        return $draft_lines;
    }

    /**
     * [2026-12-26 Võ Hoàng] Số lượng cần theo (kho, mã): ['sale' => [mã => SL], 'gift' => [mã => SL]] — dòng quà vào phần gift khi shop có kho
     * quà riêng, còn lại vào sale. Shop một kho ($wh null) / chưa khai kho quà: mọi dòng vào sale = base_qty() như cũ (đóng góp)
     * @return array{sale: array<string, float>, gift: array<string, float>}
     */
    public static function base_qty_by_warehouse(array $draft_lines, array $rule_lines, ?array $wh)
    {
        $split = $wh && $wh['gift'] !== null;
        $sale = [];
        $gift = [];
        foreach ($draft_lines as $l) {
            if ($split && !empty($l['isGift'])) $gift[] = $l; else $sale[] = $l;
        }
        return ['sale' => $sale ? self::base_qty($sale, $rule_lines) : [], 'gift' => $gift ? self::base_qty($gift, $rule_lines) : []];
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
                // [2026-12-30 Võ Hoàng] G7 — như kế toán dongLenHoaDon: mặt hàng gửi thuế + khai thuế, dòng không bill Z, không bỏ tích Xuất VAT (đóng góp)
                'sendTax' => class_exists('TGS_POS_Bill_Z') ? TGS_POS_Bill_Z::line_send_tax(['sendTax' => (bool) ($p['sendTax'] ?? true)] + (array_key_exists('declareTax', $p) && $p['declareTax'] === false ? ['declareTax' => false] : []), $d)
                    : (bool) ($p['sendTax'] ?? true),
            ];
            foreach (['isGift', 'giftKey', 'promotionId', 'policyRef', 'manualDiscount', 'manualReason', 'note', 'warehouseCode', 'zBill', 'xuatVat'] as $k) {
                if (isset($d[$k])) $line[$k] = $d[$k];
            }
            $note = self::line_note($d);
            if ($note !== null) $line['note'] = $note;
            $lines[] = $line;
        }
        // [2026-12-30 Võ Hoàng] G7 — tách bill Z như kế toán splitBillZ: dòng không lên hoá đơn cộng lại 0đ → bill Z mã đơn + "Z" (đóng góp)
        $zlines = [];
        if (class_exists('TGS_POS_Bill_Z')) {
            $split = TGS_POS_Bill_Z::split($lines);
            $lines = $split['main'];
            $zlines = $split['z'];
        }
        // [2026-12-25 Võ Hoàng] G8: hình thức thu như máy gửi (tiền mặt / chia tiền / QR); có phần QR → đơn chờ trả tiền như kế toán (đóng góp)
        $qr_amount = (int) ($res['qrAmount'] ?? 0);
        $order = [
            'id' => (string) $draft['id'],
            'code' => (string) $meta['code'],
            'status' => $qr_amount > 0 ? 'awaiting_payment' : 'completed',
            'businessDate' => (string) $draft['businessDate'],
            'createdAt' => (string) $meta['createdAt'],
            'customer' => self::customer((array) ($draft['customer'] ?? [])),
            'lines' => $lines,
        ] + ($zlines ? ['zBill' => ['code' => (string) $meta['code'] . 'Z', 'lines' => $zlines]] : []) + [
            'subtotal' => (int) $res['subtotal'],
            'taxTotal' => (int) $res['taxTotal'],
            'total' => (int) $res['total'],
            'payment' => self::payment_of((array) $draft['payment'], $res),
            'flags' => ['oversold' => false, 'promoMismatch' => false],
            'promotions' => [],
            'mirror' => ['status' => 'done'],
            'shiftId' => (string) $meta['shiftId'],
            'cashier' => (string) $meta['cashier'],
            'cashierId' => (string) $meta['cashierId'],
            'branch' => $meta['branch'],
            'saleSourceName' => (string) $meta['saleSourceName'],
        ];
        if (!empty($res['debt'])) $order['debt'] = ['amount' => (int) $res['debt']]; // G8: ghi nợ (như kế toán order.ts: debt.amount)
        if ($qr_amount > 0) {
            $order['qr'] = ['amount' => $qr_amount, 'status' => 'waiting', 'expiresAt' => TGS_POS_Local_Api::iso_utc(gmdate('Y-m-d H:i:s', strtotime((string) $meta['createdAt']) + self::QR_HOLD)),
                'parts' => array_map(static function ($x) { return ['methodCode' => (string) $x['method'], 'amount' => (int) $x['amount']]; }, (array) $res['qrParts'])];
        }
        if (!empty($draft['saleSource'])) $order['saleSource'] = sanitize_text_field((string) $draft['saleSource']);
        if (isset($draft['note']) && is_scalar($draft['note']) && trim((string) $draft['note']) !== '') $order['note'] = sanitize_textarea_field((string) $draft['note']);
        if (!empty($draft['policyRefs']) && is_array($draft['policyRefs'])) $order['policyRefs'] = array_values($draft['policyRefs']);
        if (!empty($draft['einvoiceDraft']) && is_array($draft['einvoiceDraft'])) $order['invoiceBuyer'] = array_map('sanitize_text_field', array_filter($draft['einvoiceDraft'], 'is_scalar'));
        return $order;
    }

    /* ------------------------------------------------------------------ */
    /* REST                                                               */
    /* ------------------------------------------------------------------ */

    /** G8: mã hình thức của danh mục (kéo từ kế toán) theo loại. */
    public static function methods_of_kind(array $kinds)
    {
        $out = [];
        if (!class_exists('TGS_POS_Doc_Lap_Rest')) return $out;
        foreach ((array) TGS_POS_Doc_Lap_Rest::payment_methods() as $m) {
            if (in_array((string) ($m['kind'] ?? ''), $kinds, true)) $out[] = (string) $m['code'];
        }
        return $out;
    }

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
            self::$flag = null;
            $resp = self::create_locked($draft, $id, $date, $device, $key);
            // [2026-12-27 Võ Hoàng] G9a — dấu bán mất mạng không đạt điều kiện: đơn đã kiểm chặt như đơn có mạng; ghi lại kèm kết quả (đóng góp)
            if (self::$flag && class_exists('TGS_POS_Local_Heartbeat')) {
                $st = $resp instanceof WP_HTTP_Response ? (int) $resp->get_status() : 500;
                TGS_POS_Local_Heartbeat::flag($id, $device, self::$flag['at'], self::$flag['reason'], $st < 300 ? 'accepted' : 'rejected');
            }
            return $resp;
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    /**
     * [2026-12-25 Võ Hoàng] G8 — đơn mới của đổi hàng (TGS_POS_Local_Returns::rest_exchange): cùng đường ghi đơn, thêm phần đối trừ = tiền hàng
     * trả; phiếu trả ghi CÙNG giao dịch ($exchange['write']); hộp thư đi một dòng pos.exchange (thay pos.order). Phản hồi { return, order } (đóng góp)
     */
    public static function create_exchange(array $draft, $device, $key, array $exchange)
    {
        $id = (string) ($draft['id'] ?? '');
        $date = TGS_POS_Local_Api::date_or_empty($draft['businessDate'] ?? '');
        if ($date === '') return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Ngày bán không hợp lệ.', 400, ['field' => 'order.businessDate']);
        if (!isset($draft['lines']) || !is_array($draft['lines']) || !$draft['lines'] || !isset($draft['payment']) || !is_array($draft['payment'])) {
            return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Thiếu dòng hàng / thanh toán của đơn mới.', 400);
        }
        foreach ($draft['lines'] as $l) {
            if (!is_array($l) || !is_string($l['lineId'] ?? null) || !is_string($l['sku'] ?? null) || !is_string($l['unitName'] ?? null)) {
                return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Dòng hàng thiếu lineId / sku / unitName.', 400, ['field' => 'order.lines']);
            }
        }
        global $wpdb;
        $lock = 'tgs_pos_order_' . get_current_blog_id() . '_' . md5($id);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock, self::LOCK_WAIT)) !== 1) {
            return TGS_POS_Local_Api::fail('IN_PROGRESS', 'Đơn đang được ghi ở yêu cầu khác — thử lại sau giây lát.', 409);
        }
        try {
            if ($wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . TGS_POS_Local_Api::table('local_orders') . ' WHERE order_id = %s', $id))) {
                return TGS_POS_Local_Api::fail('CONFLICT', 'Id đơn mới đã dùng cho đơn khác — lập lại hoá đơn đổi hàng.', 409, ['reason' => 'POS_ORDER_ID_REUSED']);
            }
            return self::create_locked($draft, $id, $date, (string) $device, (string) $key, $exchange);
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    /** G9a: dấu bán mất mạng của đơn đang ghi bị bỏ (['at', 'reason']) — create() ghi offline_flags sau khi biết kết quả. */
    private static $flag = null;

    private static function replay($id)
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT response FROM ' . TGS_POS_Local_Api::table('local_orders') . ' WHERE order_id = %s', $id), ARRAY_A);
        if (!$row) return null;
        $data = json_decode((string) $row['response'], true);
        return TGS_POS_Local_Api::ok(is_array($data) ? $data : [], 200, ['Idempotent-Replayed' => 'true']);
    }

    private static function create_locked(array $draft, $id, $date, $device, $key, ?array $exchange = null)
    {
        global $wpdb;
        $again = $exchange ? null : self::replay($id);
        if ($again) return $again;
        // [2026-12-30] Nâng bảng khuyến mãi tại chỗ (thêm bảng hạn mức lượt) TRƯỚC giao dịch ghi đơn — dbDelta ngầm commit.
        if (class_exists('TGS_POS_Promo_Store') && TGS_POS_Promo_Store::has_schema()) TGS_POS_Promo_Store::ensure_schema();

        $branch = TGS_POS_Local_Api::branch_code();
        if ($branch === '') return TGS_POS_Local_Api::fail('POS-WP-BRANCH_MISSING', 'Cửa hàng chưa có mã chi nhánh.', 503);

        // Ca.
        $require = false;
        $set = [];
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
            // Chốt 24/12 ý 3: quyền giảm tay / quà tay theo vai trò WP (TGS_POS_Local_Manual, cùng nghĩa quyền manualPromo của kế toán).
            'allowManual' => class_exists('TGS_POS_Local_Manual')
                ? TGS_POS_Local_Manual::allowed(get_current_user_id(), !empty($set['manualPromo']))
                : (bool) apply_filters('tgs_pos_local_allow_manual', false, get_current_user_id()),
            'cashMethods' => [$cash['code']],
            // [2026-12-25 Võ Hoàng] G8 (chốt 25/12 ý 2): chuyển khoản / thẻ thu ngay + QR chờ tiền theo danh mục hình thức kéo từ kế toán (đóng góp)
            'payMethods' => array_merge(self::methods_of_kind(['transfer', 'card']), $exchange ? [(string) $exchange['offset']] : []), // G8: đổi hàng thêm phần đối trừ
            'qrMethods' => self::methods_of_kind(['qr']),
            'minTotal' => 0,
            // [2026-12-25 Võ Hoàng] G8 (chốt 25/12 ý 4): ghi nợ theo công tắc BH17 sellOnCredit đã kéo về; kế toán sập → bản kéo cuối; chưa kéo bao giờ = tắt (đóng góp)
            'allowDebt' => !empty($set['features']['sellOnCredit']),
        ];
        $rule_draft = self::rule_draft($draft);
        if (self::debtor_ready((array) ($draft['customer'] ?? []))) $rule_draft['debtorReady'] = true;
        $res = TGS_POS_Order_Rules::check($rule_draft, $ctx);
        // [2026-12-26 Võ Hoàng] G9a — đơn bán lúc máy mất mạng (offlineCreatedAt): lệch giá / quyền giảm tay → nhận, ghi lý do (đóng góp)
        $offline = $exchange ? '' : self::offline_at($draft);
        if (is_wp_error($offline)) return TGS_POS_Local_Api::fail('VALIDATION_ERROR', $offline->get_error_message(), 400, ['field' => 'offlineCreatedAt']);
        // [2026-12-27 Võ Hoàng] G9a — chỉ coi là bán lúc mất mạng khi máy thật sự không gọi được WP quanh giờ bán (TGS_POS_Local_Heartbeat);
        // không đạt → bỏ dấu, kiểm chặt như đơn có mạng (lệch giá / KM → 422 như cũ), ghi offline_flags (đóng góp)
        if ($offline !== '' && class_exists('TGS_POS_Local_Heartbeat')) {
            $why = TGS_POS_Local_Heartbeat::check($device, $offline);
            if ($why !== '') {
                self::$flag = ['at' => $offline, 'reason' => $why];
                $offline = '';
            }
        }
        // [2027-01-02 Võ Hoàng] G10 — đơn có voucher / đổi điểm: kế toán kiểm + trừ lúc bán (TGS_POS_Local_Voucher). Phần tiền do voucher /
        // điểm quyết định kế toán tính; mất mạng / đổi hàng / công tắc tắt → chặn như trước G10 (đóng góp)
        $g10 = class_exists('TGS_POS_Local_Voucher') && TGS_POS_Local_Voucher::need($draft, $date);
        if ($g10) {
            $V = 'TGS_POS_Local_Voucher';
            // Máy báo bán lúc mất mạng (offlineCreatedAt) — kể cả khi nhịp máy cho thấy máy có mạng — vẫn chặn (G9a: kế toán phải kiểm mã).
            $na = static function ($msg) { return TGS_POS_Local_Api::fail('VOUCHER_NOT_AVAILABLE', $msg, 422, ['reason' => 'POS_VOUCHER_NOT_AVAILABLE', 'items' => []]); };
            if ($offline !== '' || trim((string) ($draft['offlineCreatedAt'] ?? '')) !== '') return $na($V::MSG_OFFLINE);
            if ($exchange) return $na($V::MSG_EXCHANGE);
            if (!$V::enabled()) return $na($V::MSG_OFF);
            // Không có cầu nối / chưa nối kế toán / shop tạm dừng gửi: chặn ngay, không giữ số phiếu.
            if (!$V::ready()) return $na($V::MSG_DOWN);
            $res = $V::relax($res, $draft);
            if ($res['ok'] && ($why = $V::payment_block($draft, $res)) !== '') return TGS_POS_Local_Api::fail('VOUCHER_PAYMENT', $why, 422, ['reason' => 'POS_VOUCHER_PAYMENT']);
        }
        $review = [];
        if (!$res['ok'] && $offline !== '') {
            $again = self::offline_rules($rule_draft, $ctx, $res);
            $res = $again['res'];
            $review = $again['reasons'];
        }
        if (!$res['ok']) {
            // Khuôn lỗi của module pos kế toán: details { reason: POS_<mã>, items } — máy bán đổi về mã <mã>, details = items (client.ts toApiErrorBody).
            $first = $res['issues'][0];
            $items = [];
            foreach ($res['issues'] as $i) {
                if ($i['code'] === $first['code'] && isset($i['sku'])) $items[] = ['sku' => (string) $i['sku'], 'lineId' => (string) ($i['lineId'] ?? '')];
            }
            return TGS_POS_Local_Api::fail((string) $first['code'], self::rule_message((string) $first['code'], $first['sku'] ?? ''), 422, ['reason' => 'POS_' . $first['code'], 'items' => $items, 'issues' => $res['issues']]);
        }

        // [2026-12-25 Võ Hoàng] G8 — đổi hàng: đúng một phần đối trừ = tiền hàng trả (đơn mới ≥ hàng trả); phần chênh không dùng QR (như máy bán exchangePayment) (đóng góp)
        if ($exchange) {
            $offset = 0;
            $n = 0;
            if ((string) ($draft['payment']['mode'] ?? '') === 'split') {
                foreach ((array) ($draft['payment']['parts'] ?? []) as $x) if (is_array($x) && (string) ($x['method'] ?? '') === (string) $exchange['offset']) { $offset += (int) $x['amount']; $n++; }
            }
            if ((int) $res['total'] < (int) $exchange['credit']) {
                return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Đổi hàng phải bằng hoặc cao hơn giá trị hàng trả. Trường hợp đặc biệt: hoàn tiền rồi bán đơn mới.', 422, ['reason' => 'POS_EXCHANGE_LESS']);
            }
            if ($n !== 1 || $offset !== (int) $exchange['credit']) {
                return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Đổi hàng: phần đối trừ phải đúng bằng tiền hàng trả (' . (int) $exchange['credit'] . ').', 422, ['reason' => 'POS_EXCHANGE_OFFSET', 'credit' => (int) $exchange['credit']]);
            }
            if ((int) ($res['qrAmount'] ?? 0) > 0) {
                return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Đổi hàng: thanh toán phần chênh bằng tiền mặt hoặc nhiều hình thức (không dùng QR).', 422, ['reason' => 'POS_EXCHANGE_PAYMENT']);
            }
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

        // [2026-12-25 Võ Hoàng] G7 — khuyến mãi tại chỗ: WP tính lại bằng luật Core bản PHP trên chương trình đã kéo về (TGS_POS_Promo_Check) (đóng góp)
        $promo = self::promo_check($draft, $res, $branch, $date, $source, $offline);
        // G9a: đơn mất mạng mang khuyến mại bản cũ / tính lại khác → nhận, ghi lý do (khách đã nhận quà / giảm trên bill đã in).
        if ($promo && $offline !== '' && isset(self::OFFLINE_PROMO[$promo['code']])) {
            $review[] = self::why(self::OFFLINE_PROMO[$promo['code']], 'Khuyến mại máy tính lúc mất mạng khác website tính lại: ' . $promo['message'], $promo['details'] ?? null);
            $promo = null;
        }
        if ($promo) return TGS_POS_Local_Api::fail($promo['code'], $promo['message'], $promo['status'], $promo['details']);
        $over_quota = false;
        if (class_exists('TGS_POS_Promo_Store')) {
            // [2026-12-30 Võ Hoàng] G7 — hạn mức lượt theo shop như kế toán NT-BH-025 (checkQuota): chương trình hết lượt → 422 PROMO_QUOTA
            // items [{ key, quota, used }] (máy bán ghép câu hết lượt); đơn mất mạng gửi bù → nhận, ghi lý do, lượt vẫn trừ (đóng góp)
            $qshort = TGS_POS_Promo_Store::quota_shorts($branch, self::quota_keys($draft), 'pos:' . $id);
            if ($qshort && $offline !== '') {
                $review[] = self::why('PROMO_QUOTA', 'Hết lượt khuyến mại khi gửi bù: ' . TGS_POS_Promo_Store::quota_message($qshort, $branch), $qshort);
                $over_quota = true;
            } elseif ($qshort) {
                return TGS_POS_Local_Api::fail('PROMO_QUOTA', TGS_POS_Promo_Store::quota_message($qshort, $branch), 422, $qshort);
            }
            // [2026-12-30 Võ Hoàng] G7 — lượt theo khách (hạn mức `@khach`) như kế toán checkCustomerQuota: đơn có mã hạn mức theo khách → hỏi kế toán
            // số khách đã dùng (cầu nối, chờ ngắn; lỗi → đếm đơn WP), hết lượt → 422 PROMO_QUOTA câu như kế toán; đơn mất mạng gửi bù → nhận, ghi lý do (đóng góp)
            $phone = method_exists('TGS_POS_Promo_Store', 'customer_keys') ? self::customer_phone($draft) : '';
            $ckeys = $phone !== '' ? TGS_POS_Promo_Store::customer_keys(self::quota_keys($draft)) : [];
            if ($ckeys) {
                if ($offline === '') apply_filters('tgs_pos_promo_customer_refresh', null, $branch, $phone, $ckeys);
                $cshort = TGS_POS_Promo_Store::customer_shorts($phone, $ckeys, 'pos:' . $id);
                if ($cshort && $offline !== '') {
                    $review[] = self::why('PROMO_QUOTA', 'Khách hết lượt khuyến mại khi gửi bù: ' . TGS_POS_Promo_Store::customer_message($cshort), $cshort);
                    $over_quota = true;
                } elseif ($cshort) {
                    return TGS_POS_Local_Api::fail('PROMO_QUOTA', TGS_POS_Promo_Store::customer_message($cshort), 422, $cshort);
                }
            }
            $shorts = TGS_POS_Promo_Store::shorts_for($branch, self::promo_lines($draft, $res));
            // G9a: hết hạn mức khi gửi bù → vẫn trừ đúng số đã tặng / giảm (vượt mức, sổ hạn mức ghi 'over'), ghi lý do.
            if ($shorts && $offline !== '') {
                $review[] = self::why('PROMO_QUOTA', 'Vượt hạn mức khi gửi bù: ' . TGS_POS_Promo_Store::short_message($shorts, $branch), $shorts);
                $over_quota = true;
            } elseif ($shorts) {
                return TGS_POS_Local_Api::fail('PROMO_QUOTA', TGS_POS_Promo_Store::short_message($shorts, $branch), 422, $shorts);
            }
        }

        // [2026-12-30 Võ Hoàng] G7 — bill Z như kế toán: gắn quà Z theo chương trình (ô Xuất VAT BH18), dòng hàng bỏ tích không lên hoá đơn,
        // luật "bill Z chỉ quà 0đ" / "quà Z kèm hàng mua" (đơn mất mạng không chặn). Chỉ đổi phân bill — tiền, tồn không đổi (đóng góp)
        $bz = self::bill_z($draft, $res, $products, $branch, $date, $source, $offline);
        if (!$bz['ok']) {
            $p = $bz['problem'];
            return TGS_POS_Local_Api::fail((string) $p['code'], (string) $p['message'], 422, ['reason' => 'POS_' . $p['code'], 'items' => isset($p['lineId']) ? [['lineId' => (string) $p['lineId']]] : []]);
        }
        $draft['lines'] = $bz['lines'];

        // Tồn: khoá từng mã theo thứ tự (hai đơn cùng mã không cùng thấy "còn đủ").
        // [2026-12-26 Võ Hoàng] Nhiều kho: so tồn theo (kho, mã) — dòng bán với tồn kho bán, dòng quà với tồn kho quà KKM; kho lỗi KTL không
        // vào tồn bán. Dòng ghi sổ đúng kho đã so (place_lines). Shop một kho / nguồn chưa biết kho bán: như cũ (đóng góp)
        $wh = TGS_POS_Doc_Lap_Rest::warehouse_scope((int) get_current_blog_id());
        $draft['lines'] = self::place_lines($draft['lines'], $wh);
        $by_wh = self::base_qty_by_warehouse($draft['lines'], $res['lines'], $wh);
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
            foreach ($by_wh as $scope => $want) {
                if (!$want) continue;
                foreach (TGS_POS_Doc_Lap_Rest::stock_rows(array_keys($want), (int) get_current_blog_id(), $scope) as $s) {
                    $q = $want[(string) $s['sku']] ?? 0;
                    if ($q > (float) $s['available'] + 0.0000001) $short[] = ['sku' => (string) $s['sku'], 'need' => $q, 'have' => $s['available']];
                }
            }
            if ($short && $offline !== '') {
                // G9a: hàng đã giao lúc mất mạng → ghi sổ (tồn âm), cờ oversold, lý do STOCK_SHORT (như kế toán stockShortOffline).
                $review[] = self::why('STOCK_SHORT', 'Bán lúc mất mạng quá tồn: ' . implode(', ', array_column($short, 'sku')) . '.', $short);
            } elseif ($short) {
                // Như kế toán NT-BH-021 (POS_STOCK_SHORT, items { sku, need, have }): máy bán ghép tên hàng, số cần / tồn.
                return TGS_POS_Local_Api::fail('OUT_OF_STOCK', 'Không đủ tồn: ' . implode(', ', array_column($short, 'sku')) . '.', 409, ['reason' => 'POS_STOCK_SHORT', 'items' => $short]);
            }
            $off = $offline === '' ? [] : ['at' => $offline, 'reasons' => $review, 'oversold' => (bool) $short, 'overQuota' => $over_quota];
            return self::write($draft, $id, $date, $device, $key, $res, $products, $shift_id, $branch, $cash, $source_name, $exchange, $off, $g10);
        } finally {
            foreach ($held as $name) $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
        }
    }

    private static function write(array $draft, $id, $date, $device, $key, array $res, array $products, $shift_id, $branch, array $cash, $source_name, ?array $exchange = null, array $off = [], $g10 = false)
    {
        global $wpdb;
        $offline = (string) ($off['at'] ?? '');
        $review = (array) ($off['reasons'] ?? []);
        // Số phiếu (giao dịch ngắn riêng: số đã ghi cho đơn thì lần gửi lại dùng đúng số đó).
        $code = TGS_POS_Local_Sequence::code_of_order($id);
        $fresh = false; // G10: số máy vừa giữ cho đơn trong lần gọi này (kế toán từ chối hẳn → trả số lại cho máy)
        if ($code === null) {
            $wpdb->query('START TRANSACTION');
            // G9a: đơn mất mạng — số đã in trên bill thuộc dải của máy còn hạn LÚC BÁN thì giữ, kể cả dải hết hạn trước khi gửi bù.
            $sold = $offline === '' ? '' : gmdate('Y-m-d H:i:s', (int) strtotime($offline));
            $claim = TGS_POS_Local_Sequence::claim((string) ($draft['reservedCode'] ?? ''), $device, $id, $sold);
            $code = $claim['ok'] ? strtoupper(trim((string) $draft['reservedCode'])) : TGS_POS_Local_Sequence::issue_one($id, $device, $date);
            $fresh = $claim['ok'] && empty($claim['again']);
            if (!$claim['ok'] && $offline !== '' && trim((string) ($draft['reservedCode'] ?? '')) !== '' && !is_wp_error($code)) {
                $review[] = self::why('CODE_REISSUED', 'Số trên bill ' . strtoupper(trim((string) $draft['reservedCode'])) . ' không giữ được (' . (string) ($claim['reason'] ?? '') . '), website cấp số ' . $code . '.',
                    ['printed' => strtoupper(trim((string) $draft['reservedCode'])), 'code' => $code, 'why' => (string) ($claim['reason'] ?? '')]);
            }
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
        if ($offline !== '') {
            // G9a: biên nhận nghiệp vụ như kế toán (receiptOf): khớp → posted; lệch → pending_approval, đã ghi theo tiền đã thu.
            $promo_drift = (bool) array_intersect(array_column($review, 'reason'), ['PROMO_MISMATCH', 'PROMO_VERSION_STALE', 'PROMO_QUOTA']);
            $order['flags'] = ['oversold' => !empty($off['oversold']), 'promoMismatch' => $promo_drift];
            $order['offlineReview'] = ['outcome' => $review ? 'pending_approval' : 'posted', 'reasons' => array_values($review), 'offlineCreatedAt' => $offline];
        }
        // Gửi kế toán ở G6: thân như máy gửi kế toán khi offline (offlineCreatedAt), mang số WP đã cấp.
        $outbound = $draft;
        $outbound['reservedCode'] = $code;
        $outbound['branchCode'] = $branch;
        $outbound['shiftId'] = $shift_id;
        $outbound['offlineCreatedAt'] = $offline !== '' ? $offline : $order['createdAt']; // G9a: giờ bán trên máy
        // Số do WP cấp (ADR G0): kế toán giữ đúng số này khi nháp mang codeSource "wp" (open-ketoan NT-BH-140).
        $outbound['codeSource'] = 'wp';
        // [2027-01-02 Võ Hoàng] G10 — đơn voucher / đổi điểm: gửi NGAY kế toán (cùng thân + khoá hộp thư đi) để kế toán kiểm + trừ trong giao dịch
        // ghi đơn; nhận → ghi theo tiền kế toán tính, dòng hộp thư đã sent; từ chối / không trả lời → không ghi gì (số đã giữ cho id đơn) (đóng góp)
        $kt_receipt = null;
        if ($g10) {
            $kt = TGS_POS_Local_Voucher::send($outbound, (int) $u->ID);
            if (!$kt['ok'] && $kt['unreachable']) {
                return TGS_POS_Local_Api::fail('VOUCHER_NOT_AVAILABLE', TGS_POS_Local_Voucher::MSG_DOWN, 409, ['reason' => 'POS_VOUCHER_KETOAN_DOWN', 'ketoan' => $kt['code']]);
            }
            // Kế toán trả lời rõ là không nhận (4xx) → đơn không có ở kế toán: trả số vừa giữ lại cho máy (không tốn số). Không trả lời /
            // quá giờ → giữ số cho id đơn (kế toán có thể đã ghi; gửi lại cùng id dùng đúng số đó).
            if (!$kt['ok'] && $fresh) TGS_POS_Local_Sequence::release($code, $id);
            if (!$kt['ok'] && in_array($kt['status'], [401, 403], true)) {
                return TGS_POS_Local_Api::fail('VOUCHER_NOT_AVAILABLE', TGS_POS_Local_Voucher::MSG_FORBIDDEN, 409, ['reason' => 'POS_VOUCHER_FORBIDDEN']);
            }
            if (!$kt['ok']) {
                // Câu của kế toán (voucher đã dùng, hết hạn, không đủ điểm…); lý do VOUCHER_* / POS_* của kế toán giữ nguyên để máy bán báo đúng.
                $msg = TGS_POS_Local_Voucher::message($kt['message']);
                $det = is_array($kt['details']) ? $kt['details'] : [];
                if ($kt['reason'] !== '' && !isset($det['reason'])) $det['reason'] = $kt['reason'];
                return TGS_POS_Local_Api::fail('VOUCHER_REJECTED', 'Kế toán không nhận đơn: ' . ($msg !== '' ? $msg : $kt['code']), $kt['status'] === 409 ? 409 : 422, $det ?: null);
            }
            $order = TGS_POS_Local_Voucher::merge($order, $kt['order']);
            $kt_receipt = $kt['receipt'];
        }
        $next = array_values(array_diff(TGS_POS_Local_Sequence::unused_for_device($device), [$code]));
        $response = ['order' => $order, 'nextReservedCodes' => $next, 'einvoiceReview' => ['required' => false, 'lines' => [], 'warnings' => []]];

        $doc = TGS_POS_Order_Mapper::to_mirror($order, [
            'blog_id' => get_current_blog_id(),
            'user_id' => (int) $u->ID,
            'sale_source_name' => $source_name,
            'payment_names' => self::payment_names($cash),
            'entity' => 'local_order',
            'allow_awaiting' => true,
            'version' => 1,
        ]);
        if (is_wp_error($doc)) {
            $d = $doc->get_error_data();
            return TGS_POS_Local_Api::fail($doc->get_error_code(), $doc->get_error_message(), is_array($d) && isset($d['status']) ? (int) $d['status'] : 422);
        }
        $hash = hash('sha256', (string) wp_json_encode($draft));
        $received = self::received($order, $cash['code']);
        $promo_lines = self::promo_lines($draft, $res);
        $quota_keys = self::quota_keys($draft);
        $cust_phone = self::customer_phone($draft);
        // G8: đổi hàng — hộp thư một dòng pos.exchange (phiếu trả + đơn mới gửi kế toán cùng lúc qua POST /pos/exchanges).
        $topic = $exchange ? TGS_POS_Local_Returns::TOPIC_EXCHANGE : self::TOPIC;
        $box = ['draft' => $outbound, 'order' => $order];
        if ($exchange) {
            $box += ['exchangeId' => (string) $exchange['returnId'], 'returnId' => (string) $exchange['returnId'], 'return' => $exchange['return'], 'returnSnapshot' => $exchange['snapshot'],
                'late' => !empty($exchange['late']), 'localApproval' => $exchange['localApproval'], 'userId' => get_current_user_id()];
        }
        $offset_in = self::offset_of($order);
        $over_quota = !empty($off['overQuota']);
        $offline_row = $offline === '' ? [] : ['offline_at' => gmdate('Y-m-d H:i:s', (int) strtotime($offline)), 'review' => (string) $order['offlineReview']['outcome']];
        $doc['on_write'] = static function ($result) use ($wpdb, $id, $key, $hash, $code, $device, $shift_id, $date, $order, $response, $box, $topic, $now, $received, $cash, $promo_lines, $quota_keys, $branch, $exchange, $offset_in, $over_quota, $offline_row, $cust_phone, $kt_receipt) {
            $sale_id = (int) ($result['ledger_ids']['sale'] ?? 0);
            $ok = $wpdb->insert(TGS_POS_Local_Api::table('local_orders'), [
                'order_id' => $id, 'idem_key' => $key, 'request_hash' => $hash, 'code' => $code, 'device_id' => $device,
                'user_id' => get_current_user_id(), 'shift_id' => $shift_id, 'business_date' => $date, 'total' => (int) $order['total'],
                'cash_in' => (int) ($received[$cash['code']] ?? 0), 'offset_in' => $offset_in, 'status' => (string) $order['status'], 'payments' => (string) wp_json_encode($received),
                'ledger_sale_id' => $sale_id, 'response' => (string) wp_json_encode($response), 'created_at' => $now,
            ] + $offline_row);
            if (!$ok) return new WP_Error('POS_LOCAL_ORDER_DB', 'Không ghi được đơn: ' . $wpdb->last_error, ['status' => 500]);
            // G10: đơn đã tới kế toán lúc bán → dòng hộp thư ghi luôn `sent` + biên nhận (bộ gửi không gửi lần hai).
            $ok = $wpdb->insert(TGS_POS_Local_Api::table('outbox'), ($kt_receipt !== null
                ? ['status' => 'sent', 'attempts' => 1, 'sent_at' => $now, 'receipt' => (string) wp_json_encode($kt_receipt ?: new stdClass(), JSON_UNESCAPED_UNICODE)] : []) + [
                'topic' => $topic, 'ref_id' => $id, 'ref_code' => $code,
                'payload' => (string) wp_json_encode($box + ['ledgerIds' => $result['ledger_ids']]),
                'status' => 'pending', 'attempts' => 0, 'next_at' => $now, 'created_at' => $now,
            ]);
            if (!$ok) return new WP_Error('POS_OUTBOX_DB', 'Không ghi được hộp thư đi: ' . $wpdb->last_error, ['status' => 500]);
            // [2026-12-25 Võ Hoàng] G7 — trừ hạn mức số lượng / chương trình bán ở sổ mạng CÙNG giao dịch (khoá dòng mức tới khi chốt); thiếu → huỷ cả đơn (đóng góp)
            if (($promo_lines || $quota_keys) && class_exists('TGS_POS_Promo_Store')) {
                $use = TGS_POS_Promo_Store::consume($branch, $promo_lines, 'pos:' . $id, ['source' => 'pos', 'quotaKeys' => $quota_keys, 'customer' => $cust_phone] + ($over_quota ? ['force' => true] : []));
                if (!$use['ok'] && !empty($use['quota'])) return new WP_Error('PROMO_QUOTA', TGS_POS_Promo_Store::quota_message($use['quota'], $branch), ['status' => 422, 'details' => $use['quota']]);
                if (!$use['ok'] && !empty($use['customer'])) return new WP_Error('PROMO_QUOTA', TGS_POS_Promo_Store::customer_message($use['customer']), ['status' => 422, 'details' => $use['customer']]);
                if (!$use['ok']) return new WP_Error('PROMO_QUOTA', TGS_POS_Promo_Store::short_message($use['shorts'], $branch), ['status' => 422, 'details' => $use['shorts']]);
            }
            // G8: đổi hàng — phiếu trả ghi cùng giao dịch (sổ + dòng phiếu trả + yêu cầu đã dùng); lỗi → huỷ cả đơn mới.
            if ($exchange) {
                $w = ($exchange['write'])($result);
                if (is_wp_error($w)) return $w;
            }
            return true;
        };
        $r = TGS_POS_Ledger_Mirror::apply($doc);
        if (is_wp_error($r)) {
            $d = $r->get_error_data();
            return TGS_POS_Local_Api::fail($r->get_error_code(), $r->get_error_message(), is_array($d) && isset($d['status']) ? (int) $d['status'] : 500, is_array($d) && isset($d['details']) ? $d['details'] : null);
        }
        if (!empty($r['skipped'])) {
            // Khoá pg:<id> đã có chứng từ (vd đơn dự phòng cùng id) mà chưa có dòng đơn gốc: không ghi đè, báo để đối chiếu.
            return TGS_POS_Local_Api::fail('POS_ORDER_CONFLICT', 'Id đơn đã có chứng từ khác ở sổ — cần đối chiếu.', 409);
        }
        do_action('tgs_pos_local_order_created', $order, $r['ledger_ids']);
        if ($exchange) return TGS_POS_Local_Api::ok(['return' => $exchange['snapshot'], 'order' => $response], 201);
        return TGS_POS_Local_Api::ok($response, 201);
    }

    /**
     * G7: kiểm lại khuyến mại của đơn (chỉ khi đơn có dòng quà / dòng giảm theo chương trình). Bảng / lớp G7 chưa có → coi như không có
     * chương trình nào (đơn mang chương trình sẽ bị PROMO_CHANGED, đơn không khuyến mại đi như cũ).
     * @return array|null lỗi ['code', 'message', 'status', 'details'] hoặc null
     */
    public static function promo_check(array $draft, array $res, $branch, $date, $source, $offline = '')
    {
        if (!class_exists('TGS_POS_Promo_Check')) return null;
        $ratio = [];
        foreach ($res['lines'] as $l) $ratio[(string) $l['lineId']] = (float) $l['unitRatio'];
        $has = false;
        foreach ((array) $draft['lines'] as $l) {
            if (is_array($l) && (TGS_POS_Promo_Check::is_program_gift($l) || TGS_POS_Promo_Check::is_program_discount($l))) { $has = true; break; }
        }
        if (!$has) return null;
        $defs = class_exists('TGS_POS_Promo_Store') ? TGS_POS_Promo_Store::live_defs($date) : [];
        // Kênh như máy bán (promoChannel): kênh đã chọn, chưa chọn = kênh đầu danh sách; không có danh sách → 'pos'.
        $sources = class_exists('TGS_POS_Doc_Lap_Rest') ? TGS_POS_Doc_Lap_Rest::sale_sources() : [];
        $channel = $source !== '' ? $source : (string) ($sources[0]['code'] ?? '');
        $kind = '';
        foreach ($sources as $s) if ($s['code'] === $channel) $kind = (string) ($s['kind'] ?? '');
        try {
            return TGS_POS_Promo_Check::check($draft, $ratio, $defs, [
                'branch' => $branch, 'docDate' => $date, 'channel' => $channel, 'channelKind' => $kind,
                'at' => self::promo_at($offline),
                'availability' => class_exists('TGS_POS_Promo_Store') ? TGS_POS_Promo_Store::availability_for($branch, $defs) : [],
            ] + self::promo_context($branch, $defs, $draft));
        } catch (InvalidArgumentException $e) {
            return ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage(), 'status' => 400, 'details' => ['field' => 'businessDate']];
        }
    }

    // [2026-12-30 Võ Hoàng] G7 — nhóm / nhãn / lô cho luật Core khi kiểm đơn (cùng dữ liệu máy bán tải ở GET /pos/promotions) (đóng góp)
    /** with_classes / with_lots cho TGS_POS_Promo_Check từ dữ liệu cầu nối đã kéo (chưa có → [] — chương trình nhóm / nhãn / lô bỏ qua như cũ). */
    public static function promo_context($branch, array $defs, array $draft)
    {
        if (!class_exists('TGS_POS_Promo_Store') || !method_exists('TGS_POS_Promo_Store', 'context_for') || !$defs) return [];
        $skus = [];
        foreach ((array) ($draft['lines'] ?? []) as $l) if (is_array($l) && isset($l['sku'])) $skus[] = (string) $l['sku'];
        return TGS_POS_Promo_Store::context_opts($branch, TGS_POS_Promo_Store::context_for($branch, $defs, $skus));
    }

    /** [2026-12-30] SĐT khách của đơn cho lượt theo khách ('' = khách lẻ / không có SĐT — như kế toán, không xét). */
    public static function customer_phone(array $draft)
    {
        if (!class_exists('TGS_POS_Promo_Store') || !method_exists('TGS_POS_Promo_Store', 'phone_of')) return '';
        $c = self::customer((array) ($draft['customer'] ?? []));
        $p = TGS_POS_Promo_Store::phone_of($c['phone'] ?? '');
        return $p !== '' ? $p : TGS_POS_Promo_Store::phone_of(preg_match('/^\+?[0-9 .\-]+$/', (string) ($c['id'] ?? '')) ? $c['id'] : '');
    }

    /** [2026-12-30] Mã chương trình của mọi dòng mang policyRef (như promoKeys của kế toán) — đếm hạn mức lượt. */
    public static function quota_keys(array $draft)
    {
        $out = [];
        foreach ((array) ($draft['lines'] ?? []) as $l) {
            $k = is_array($l) ? ($l['policyRef']['key'] ?? null) : null;
            if (is_string($k) && $k !== '') $out[$k] = true;
        }
        $out = array_keys($out);
        sort($out, SORT_STRING);
        return $out;
    }

    /** Dòng đơn để trừ hạn mức (G7): dòng mang chương trình, kèm tỉ lệ ĐVT của luật. */
    public static function promo_lines(array $draft, array $res)
    {
        $ratio = [];
        foreach ($res['lines'] as $l) $ratio[(string) $l['lineId']] = (float) $l['unitRatio'];
        $out = [];
        foreach ((array) $draft['lines'] as $l) {
            if (!is_array($l) || empty($l['policyRef']['key'])) continue;
            if (class_exists('TGS_POS_Promo_Check') && !TGS_POS_Promo_Check::is_program_gift($l) && !TGS_POS_Promo_Check::is_program_discount($l)) continue;
            $out[] = ['lineId' => (string) $l['lineId'], 'sku' => (string) $l['sku'], 'isGift' => !empty($l['isGift']), 'unitQty' => (float) $l['unitQty'],
                'unitRatio' => $ratio[(string) $l['lineId']] ?? 1.0, 'promoDiscount' => (float) ($l['promoDiscount'] ?? 0),
                'policyRef' => ['key' => (string) $l['policyRef']['key']]] + (isset($l['promoQty']) ? ['promoQty' => (float) $l['promoQty']] : []);
        }
        return $out;
    }

    /**
     * [2026-12-30 Võ Hoàng] G7 — bước bill Z của đơn (TGS_POS_Bill_Z::apply, luật kế toán NT-BH-019 / 121 / 127). Quà Z = khoá Core tính lại
     * (TGS_POS_Promo_Check::z_gift_keys như checkGifts); ô Xuất VAT = tham số chương trình (bản hiệu lực ở ngày bán, như core.policy.list của
     * kế toán) cho các mã trên đơn (policyRefs + dòng); chế độ "bill Z nhận gì" = BH17 billZMode cầu nối kéo về (chưa kéo = gift_only).
     * @return array ['ok' => true, 'lines' => dòng nháp đã gắn zBill / xuatVat] | ['ok' => false, 'problem' => [code, lineId?, message]] (đóng góp)
     */
    public static function bill_z(array $draft, array $res, array $products, $branch, $date, $source, $offline = '')
    {
        if (!class_exists('TGS_POS_Bill_Z')) return ['ok' => true, 'lines' => $draft['lines']];
        $by = [];
        foreach ($res['lines'] as $l) $by[(string) $l['lineId']] = $l;
        $defs = class_exists('TGS_POS_Promo_Store') ? TGS_POS_Promo_Store::live_defs($date) : [];
        $z_keys = [];
        if (class_exists('TGS_POS_Promo_Check') && $defs) {
            try {
                $z_keys = TGS_POS_Promo_Check::z_gift_keys($draft, $defs, [
                    'branch' => $branch, 'docDate' => $date, 'channel' => $source !== '' ? $source : (class_exists('TGS_POS_Doc_Lap_Rest') ? (string) (TGS_POS_Doc_Lap_Rest::sale_sources()[0]['code'] ?? '') : ''),
                    'at' => self::promo_at($offline), 'availability' => class_exists('TGS_POS_Promo_Store') ? TGS_POS_Promo_Store::availability_for($branch, $defs) : [],
                ] + self::promo_context($branch, $defs, $draft));
            } catch (Throwable $e) {
                $z_keys = null;
            }
        }
        $order_keys = [];
        foreach ((array) ($draft['policyRefs'] ?? []) as $p) if (is_array($p) && is_string($p['key'] ?? null) && $p['key'] !== '') $order_keys[] = $p['key'];
        $keys = $order_keys;
        foreach ($draft['lines'] as $l) if (is_array($l) && is_string($l['policyRef']['key'] ?? null) && $l['policyRef']['key'] !== '') $keys[] = $l['policyRef']['key'];
        $keys = array_values(array_unique($keys));
        $policies = [];
        if ($keys && $defs) {
            foreach (TGS_POS_Promo_Core::list_policies($defs, ['at' => $date, 'domain' => 'sale']) as $it) {
                $it = TGS_POS_Promo_Core::to_array($it);
                if (in_array((string) $it['policyKey'], $keys, true)) $policies[(string) $it['policyKey']] = TGS_POS_Bill_Z::no_vat_of_params($it['params'] ?? null);
            }
        }
        $in = [];
        foreach ($draft['lines'] as $l) {
            $r = $by[(string) $l['lineId']];
            $p = $products[(string) $l['sku']] ?? [];
            $x = $l;
            unset($x['itemSendTax'], $x['itemDeclareTax'], $x['gross'], $x['net'], $x['tax']);
            $x['itemSendTax'] = (bool) ($p['sendTax'] ?? true);
            if (array_key_exists('declareTax', $p) && $p['declareTax'] === false) $x['itemDeclareTax'] = false;
            $x['gross'] = (int) $r['gross'];
            $x['net'] = (int) $r['net'];
            $x['tax'] = (int) $r['tax'];
            $in[] = $x;
        }
        $out = TGS_POS_Bill_Z::apply(['lines' => $in, 'zKeys' => $z_keys, 'policies' => $policies, 'orderKeys' => $order_keys,
            'billZMode' => TGS_POS_Bill_Z::mode(), 'offline' => $offline !== '']);
        if (!$out['ok']) return $out;
        // Chép cờ đã gắn về dòng nháp gốc (giữ nguyên mọi trường khác): zBill máy gửi giữ, xuatVat máy gửi bỏ (máy chủ quyết).
        $lines = [];
        foreach (array_values($draft['lines']) as $i => $l) {
            $t = $out['tagged'][$i];
            unset($l['xuatVat']);
            if (TGS_POS_Bill_Z::truthy($t['zBill'] ?? null) && !TGS_POS_Bill_Z::truthy($l['zBill'] ?? null)) $l['zBill'] = true;
            if (array_key_exists('xuatVat', $t) && $t['xuatVat'] === false) $l['xuatVat'] = false;
            $lines[] = $l;
        }
        return ['ok' => true, 'lines' => $lines];
    }

    /* ------------------------------------------------------------------ */
    /* G9a — đơn bán lúc máy mất mạng                                      */
    /* ------------------------------------------------------------------ */

    /** G9a: mã lỗi khuyến mại → lý do chờ duyệt của đơn mất mạng (cùng bộ mã kế toán OFFLINE_REASONS). */
    const OFFLINE_PROMO = ['PROMO_CHANGED' => 'PROMO_VERSION_STALE', 'PROMO_INVALID' => 'PROMO_MISMATCH', 'PROMO_CUSTOMER_REQUIRED' => 'PROMO_MISMATCH'];
    /** G9a: lỗi luật coi là "lệch lúc mất mạng" (bảng giá / quyền đổi sau giờ bán). Lỗi khác là lỗi dữ liệu → từ chối như cũ. */
    const OFFLINE_DRIFT = ['PRICE_CHANGED', 'NO_PRICE', 'TOTAL_MISMATCH', 'MANUAL_DISCOUNT'];
    /** G9a: lỗi thanh toán chỉ là HỆ QUẢ của giá lệch (tổng cửa hàng tính ≠ tổng máy thu) — chỉ xét khi có giá lệch; kiểm lại theo giá máy quyết định. */
    const OFFLINE_DRIFT_PAY = ['CASH_INSUFFICIENT', 'PAYMENT_MISMATCH', 'DEBT_MISMATCH'];
    /** G9a: giờ bán trên máy sớm hơn giờ máy chủ quá mức này (giây) mới coi là ở tương lai (lệch đồng hồ máy). */
    const OFFLINE_CLOCK_SKEW = 600;

    /** Một lý do chờ duyệt (khuôn kế toán OfflineReason: reason UPPER_SNAKE, message, items?). */
    public static function why($reason, $message, $items = null)
    {
        return $items === null ? ['reason' => (string) $reason, 'message' => (string) $message] : ['reason' => (string) $reason, 'message' => (string) $message, 'items' => $items];
    }

    /**
     * G9a: giờ bán lúc mất mạng của nháp (offlineCreatedAt, ISO 8601) chuẩn hoá UTC 'Y-m-d\TH:i:s\Z'; không có → ''; sai khuôn / ở tương lai → WP_Error.
     * @return string|WP_Error
     */
    public static function offline_at(array $draft, $now = null)
    {
        $v = $draft['offlineCreatedAt'] ?? null;
        if ($v === null || $v === '') return '';
        if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:?\d{2})$/', $v)) {
            return new WP_Error('VALIDATION_ERROR', 'Giờ bán lúc mất mạng (offlineCreatedAt) không đúng khuôn ISO 8601.');
        }
        $t = strtotime($v);
        if ($t === false) return new WP_Error('VALIDATION_ERROR', 'Giờ bán lúc mất mạng (offlineCreatedAt) không đọc được.');
        if ($t > ($now ?? time()) + self::OFFLINE_CLOCK_SKEW) return new WP_Error('VALIDATION_ERROR', 'Giờ bán lúc mất mạng ở tương lai — kiểm đồng hồ máy bán.');
        return gmdate('Y-m-d\TH:i:s\Z', $t);
    }

    /**
     * G9a: kiểm lại đơn mất mạng khi luật báo lệch. Chỉ khi MỌI lỗi thuộc OFFLINE_DRIFT: giá đổi / mã nay chưa có giá → tính theo giá máy đã
     * bán (bill đã in, tiền đã thu); quyền giảm tay / quà tay bị gỡ sau giờ bán → nhận. Kiểm lại bằng CÙNG luật; còn lỗi → trả kết quả cũ
     * (người gọi từ chối như đơn có mạng). Hàm thuần.
     * @return array{res:array, reasons:array}
     */
    public static function offline_rules(array $rule_draft, array $ctx, array $res)
    {
        $codes = array_values(array_unique(array_column($res['issues'], 'code')));
        $allowed = array_intersect($codes, ['PRICE_CHANGED', 'NO_PRICE']) ? array_merge(self::OFFLINE_DRIFT, self::OFFLINE_DRIFT_PAY) : self::OFFLINE_DRIFT;
        if (!$codes || array_diff($codes, $allowed)) return ['res' => $res, 'reasons' => []];
        $reasons = [];
        if (in_array('MANUAL_DISCOUNT', $codes, true)) {
            $ctx['allowManual'] = true;
            $skus = array_values(array_unique(array_filter(array_map(static function ($i) { return $i['code'] === 'MANUAL_DISCOUNT' ? (string) ($i['sku'] ?? '') : ''; }, $res['issues']))));
            $reasons[] = self::why('MANUAL_PROMO_NO_RIGHT', 'Người bán không còn quyền giảm tay / tặng quà ngoài CTKM khi gửi bù: ' . implode(', ', $skus) . '.', array_map(static function ($s) { return ['sku' => $s]; }, $skus));
        }
        $by_line = [];
        foreach ((array) ($rule_draft['lines'] ?? []) as $l) if (is_array($l)) $by_line[(string) ($l['lineId'] ?? '')] = $l;
        $price = [];
        foreach ($res['issues'] as $i) {
            if ($i['code'] !== 'PRICE_CHANGED' && $i['code'] !== 'NO_PRICE') continue;
            $l = $by_line[(string) ($i['lineId'] ?? '')] ?? null;
            $sku = (string) ($i['sku'] ?? '');
            $client = is_array($l) ? ($l['clientUnitPrice'] ?? null) : null;
            if (!is_array($l) || !isset($ctx['catalog'][$sku]) || !is_numeric($client) || $client <= 0) return ['res' => $res, 'reasons' => []];
            $want = TGS_POS_Order_Rules::unit_key((string) ($l['unitName'] ?? ''));
            foreach ($ctx['catalog'][$sku]['units'] as $k => $u) {
                if (TGS_POS_Order_Rules::unit_key((string) $u['unit']) !== $want) continue;
                $price[] = ['sku' => $sku, 'unit' => (string) $u['unit'], 'client' => (int) $client, 'shop' => $u['price'] === null ? null : (int) $u['price']];
                $ctx['catalog'][$sku]['units'][$k]['price'] = (int) $client;
            }
        }
        $again = TGS_POS_Order_Rules::check($rule_draft, $ctx);
        if (!$again['ok']) return ['res' => $res, 'reasons' => []];
        if ($price) {
            $reasons[] = self::why('PRICE_MISMATCH', 'Giá lúc bán mất mạng khác bảng giá cửa hàng: ' . implode('; ', array_map(static function ($p) {
                return $p['sku'] . ' (' . $p['unit'] . ') ' . $p['client'] . ' ≠ ' . ($p['shop'] === null ? 'chưa có giá' : $p['shop']);
            }, $price)) . '. Ghi theo giá đã bán.', $price);
        }
        return ['res' => $again, 'reasons' => $reasons];
    }

    /** G7 / G9a: giờ + thứ để tính lại khuyến mại — đơn mất mạng theo giờ bán trên máy (giờ site), đơn thường theo giờ nhận. */
    public static function promo_at($offline = '')
    {
        if ($offline === '' || ($t = strtotime($offline)) === false) return ['time' => current_time('H:i'), 'weekday' => (int) current_time('N')];
        $d = (new DateTimeImmutable('@' . $t))->setTimezone(wp_timezone());
        return ['time' => $d->format('H:i'), 'weekday' => (int) $d->format('N')];
    }

    /** Ghi chú dòng như kế toán lineNote (manual-promo.ts): máy gửi ghi chú riêng thì giữ; không thì "Quà ngoài CTKM: <lý do>" / "Giảm tay: <lý do>". */
    public static function line_note(array $l)
    {
        if (isset($l['note']) && is_scalar($l['note']) && (string) $l['note'] !== '') return (string) $l['note'];
        $r = TGS_POS_Order_Rules::reason_of($l['manualReason'] ?? null);
        if ($r === '') return null;
        if (TGS_POS_Order_Rules::is_manual_gift($l)) return 'Quà ngoài CTKM: ' . $r;
        if (TGS_POS_Order_Rules::is_manual_discount($l)) return 'Giảm tay: ' . $r;
        return null;
    }

    /** Câu báo thu ngân theo mã luật — một bảng với pos-core RULE_MESSAGES (TGS_POS_Order_Rules::MESSAGES). */
    public static function rule_message($code, $sku = '')
    {
        return TGS_POS_Order_Rules::message($code, $sku);
    }
}

TGS_POS_Local_Orders::init();
