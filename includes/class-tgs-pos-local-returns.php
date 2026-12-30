<?php
// [2026-12-25 Võ Hoàng] G8 — hoàn / đổi hàng ghi GỐC ở WP cho shop nguồn `local` theo luật kế toán chép sang (chốt anh Hoàng 25/12 ý 3) (đóng góp)
/**
 * HOÀN / ĐỔI HÀNG GHI GỐC Ở WORDPRESS (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN G8; luật = TGS_POS_Return_Rules, bản chép computeReturn của module
 * pos kế toán, giỏ mẫu tra-mau.json giữ TS == PHP từng đồng).
 *
 * Cùng hợp đồng với module pos kế toán (máy bán chỉ đổi gốc API khi shop ở nguồn `local`):
 *   GET  /pos/orders/lookup?code=            đơn gốc WP theo mã phiếu (đơn của kế toán / shop khác → 404 POS_LOCAL_ORDER_NOT_FOUND: máy bán hỏi kế toán)
 *   GET  /pos/orders/:id/returnable          phần còn trả được, hạn trả, lý do chặn, yêu cầu trả quá hạn của đơn
 *   POST /pos/returns                        phiếu trả (hoàn tiền mặt / chuyển khoản)
 *   POST /pos/return-approvals               yêu cầu trả quá hạn — người có vai trò duyệt (Mạng → POS React) duyệt / từ chối ở trang
 *                                            "Duyệt trả / đổi" của shop; người gửi không tự duyệt
 *   POST /pos/exchanges                      đổi hàng: phiếu trả (đối trừ doi_tru) + đơn mới CÙNG giao dịch; đơn mới ≥ hàng trả, cùng khách
 *
 * Chỉ đơn ghi gốc ở WP của chính shop (bảng tgs_pos_local_orders). Đơn bán khi shop còn ở nguồn kế toán / đơn shop khác → 404
 * POS_LOCAL_ORDER_NOT_FOUND, máy bán gửi tiếp kế toán như cũ (kế toán sập thì màn đó báo lỗi như hôm nay).
 *
 * Ghi sổ như cầu nối ghi phiếu trả máy bán (TGS_Acc_Trade_Mapper::return_to_mirror): phiếu hoàn loại 11 gắn phiếu bán gốc, dòng loại 3
 * (tồn cộng lại; phân kho = kho KTL / KKM của dòng), phiếu chi loại 8 khi trả tiền khách (đổi hàng: không phiếu chi). CÙNG giao dịch: dòng
 * tgs_pos_local_returns (phản hồi để trả lại khi gửi trùng), yêu cầu duyệt → "đã dùng", hộp thư đi (pos.return / pos.exchange) cho G6, trả lượt
 * hạn mức khuyến mại khi đơn đã trả hết hàng mua (như kế toán NT-BH-025).
 * Mã phiếu: {chi nhánh}.BW{5 số} (bộ đếm WP, khác dãy {chi nhánh}.B của kế toán). Kế toán cấp số riêng khi nhận qua hộp thư (biên nhận giữ số đó).
 * P-0: không gọi kế toán, cầu nối hay tsm ở các đường này.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Local_Returns
{
    const TOPIC = 'pos.return';
    const TOPIC_EXCHANGE = 'pos.exchange';
    const OFFSET = 'doi_tru';
    const NOT_LOCAL = 'POS_LOCAL_ORDER_NOT_FOUND';
    const LOCK_WAIT = 5;
    const ID = '(?P<id>[A-Za-z0-9._:-]{1,64})';
    const STATUS_TEXT = ['pending' => 'chờ duyệt', 'approved' => 'đã duyệt', 'rejected' => 'bị từ chối', 'used' => 'đã lập phiếu trả'];
    const PAGE = 'tgs-pos-return-approvals';
    const DECIDE = 'tgs_pos_local_return_decide';

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
        add_action('admin_menu', [__CLASS__, 'admin_menu']);
        // [2026-12-31 Võ Hoàng] Trang đăng nhập /pos/ (main) chặn wp-admin với người không phải quản trị: người được giao duyệt trả / đổi
        // vẫn mở được đúng trang này (Hoàng chốt 31/12) (đóng góp)
        add_filter('tgs_pos_login_open_admin_pages', [__CLASS__, 'open_admin_page'], 10, 2);
        add_action('admin_post_' . self::DECIDE, [__CLASS__, 'handle_decide']); // không nopriv
    }

    public static function routes()
    {
        $ns = TGS_POS_Local_Api::NS;
        $perm = ['TGS_POS_Local_Api', 'can_sell'];
        register_rest_route($ns, '/pos/orders/lookup', ['methods' => 'GET', 'callback' => [__CLASS__, 'rest_lookup'], 'permission_callback' => $perm]);
        register_rest_route($ns, '/pos/orders/' . self::ID . '/returnable', ['methods' => 'GET', 'callback' => [__CLASS__, 'rest_returnable'], 'permission_callback' => $perm]);
        register_rest_route($ns, '/pos/returns', ['methods' => 'POST', 'callback' => [__CLASS__, 'rest_return'], 'permission_callback' => $perm]);
        register_rest_route($ns, '/pos/return-approvals', ['methods' => 'POST', 'callback' => [__CLASS__, 'rest_approval'], 'permission_callback' => $perm]);
        register_rest_route($ns, '/pos/exchanges', ['methods' => 'POST', 'callback' => [__CLASS__, 'rest_exchange'], 'permission_callback' => $perm]);
    }

    /* ------------------------------------------------------------------ */
    /* Đọc đơn gốc                                                         */
    /* ------------------------------------------------------------------ */

    /** Dòng tgs_pos_local_orders theo id hoặc mã phiếu (không phân biệt hoa thường) + đơn đã lưu; null = không phải đơn gốc WP của shop. */
    public static function order_row($id_or_code)
    {
        if (!TGS_POS_Local_Api::has_table('local_orders')) return null;
        global $wpdb;
        $t = TGS_POS_Local_Api::table('local_orders');
        $v = (string) $id_or_code;
        $row = $wpdb->get_row($wpdb->prepare("SELECT order_id, code, status, business_date, ledger_sale_id, user_id, response FROM {$t} WHERE order_id = %s", $v), ARRAY_A)
            ?: $wpdb->get_row($wpdb->prepare("SELECT order_id, code, status, business_date, ledger_sale_id, user_id, response FROM {$t} WHERE UPPER(code) = UPPER(%s) LIMIT 1", $v), ARRAY_A);
        if (!$row) return null;
        $res = json_decode((string) $row['response'], true);
        $order = is_array($res['order'] ?? null) ? $res['order'] : null;
        if (!$order) return null;
        $order['status'] = (string) $row['status']; // trạng thái hiện tại (QR xác nhận / huỷ sửa cột status)
        $row['order'] = $order;
        return $row;
    }

    /** Quà đổi điểm (giftKey lp:…) — như kế toán loyaltyGiftIndex. */
    private static function loyalty_gift(array $l)
    {
        return !empty($l['isGift']) && strpos((string) ($l['giftKey'] ?? ''), 'lp:') === 0;
    }

    /** Dòng bán của đơn (khuôn SoldLine của kế toán soldLinesOf) từ đơn đã lưu. */
    public static function sold_lines(array $order)
    {
        $out = [];
        // [2026-12-30 Võ Hoàng] G7 — như kế toán soldLinesOf: dòng bill Z (zBill.lines) vẫn là dòng của chứng từ bán, trả được như dòng quà (đóng góp)
        $z = [];
        foreach ((array) ($order['zBill']['lines'] ?? []) as $l) if (is_array($l)) $z[(string) ($l['lineId'] ?? '')] = true;
        foreach (array_merge((array) ($order['lines'] ?? []), (array) ($order['zBill']['lines'] ?? [])) as $l) {
            if (!is_array($l)) continue;
            $gift = !empty($l['isGift']) || isset($z[(string) ($l['lineId'] ?? '')]);
            $x = [
                'lineId' => (string) $l['lineId'], 'sku' => (string) $l['sku'], 'name' => (string) ($l['name'] ?? $l['sku']), 'unitName' => (string) ($l['unitName'] ?? ''),
                'unitRatio' => isset($l['unitRatio']) ? $l['unitRatio'] + 0 : 1, 'soldQty' => $l['unitQty'] + 0, 'net' => (int) ($l['amount'] ?? 0),
                'tax' => (int) ($l['taxAmount'] ?? 0), 'taxRate' => ($l['taxRate'] ?? 0) + 0, 'taxCode' => (string) ($l['taxCode'] ?? ''),
                'itemId' => isset($l['itemId']) && $l['itemId'] !== '' ? (string) $l['itemId'] : null, 'isGift' => $gift,
            ];
            if (isset($l['promotionId'])) $x['promotionId'] = (int) $l['promotionId'];
            if (!empty($l['isGift']) && !isset($l['promotionId']) && !empty($l['policyRef']['key']) && is_string($l['policyRef']['key'])) $x['policyKey'] = (string) $l['policyRef']['key'];
            if (self::loyalty_gift($l)) $x['loyaltyGift'] = true;
            if (TGS_POS_Order_Rules::is_manual_gift($l)) $x['manualGift'] = true;
            if (!empty($l['isGift']) && !empty($l['giftKey'])) $x['giftKey'] = (string) $l['giftKey'];
            $out[] = $x;
        }
        return $out;
    }

    /** Phần đã trả theo dòng (cộng các phiếu trả trước của đơn): lineId → {qty, refund, net}. */
    public static function done_of($order_id)
    {
        $out = [];
        if (!TGS_POS_Local_Api::has_table('local_returns')) return $out;
        global $wpdb;
        foreach ((array) $wpdb->get_col($wpdb->prepare('SELECT line_items FROM ' . TGS_POS_Local_Api::table('local_returns') . ' WHERE order_id = %s', (string) $order_id)) as $json) {
            foreach ((array) json_decode((string) $json, true) as $l) {
                $id = (string) ($l['lineId'] ?? '');
                if ($id === '') continue;
                $d = $out[$id] ?? ['qty' => 0, 'refund' => 0, 'net' => 0];
                $out[$id] = ['qty' => $d['qty'] + ($l['qty'] + 0), 'refund' => $d['refund'] + (int) $l['refund'], 'net' => $d['net'] + (int) $l['refundNet']];
            }
        }
        return $out;
    }

    /** Mã hàng chính của chương trình (policyMainSkus của kế toán); không thấy → null (mọi dòng không phải quà). */
    public static function policy_main_skus($contract, $params)
    {
        $p = json_decode((string) wp_json_encode($params), true);
        if (!is_array($p) || !is_string($contract)) return null;
        $strs = static function ($v) { return is_array($v) ? array_values(array_filter($v, static function ($s) { return is_string($s) && $s !== ''; })) : []; };
        if ($contract === 'sale.promo.buy_x_get_y@2') {
            $s = [];
            foreach ((array) ($p['buy']['items'] ?? []) as $x) if (is_array($x) && is_string($x['sku'] ?? null) && $x['sku'] !== '') $s[] = $x['sku'];
            $s = array_values(array_unique(array_merge($s, $strs($p['scope']['skus'] ?? null))));
            return $s ?: null;
        }
        if ($contract === 'sale.promo.order_gift@2') { $s = $strs($p['scope']['skus'] ?? null); return $s ?: null; }
        if (strpos($contract, 'sale.promo.buy_x_get_y@') === 0) return is_string($p['buy']['sku'] ?? null) && $p['buy']['sku'] !== '' ? [$p['buy']['sku']] : null;
        if (strpos($contract, 'sale.program.gift@') === 0) return is_string($p['sku'] ?? null) && $p['sku'] !== '' ? [$p['sku']] : null;
        if (strpos($contract, 'sale.promo.order_gift@') === 0) { $s = $strs($p['skus'] ?? null); return $s ?: null; }
        return null;
    }

    /** Hàng chính của các chương trình có quà trên đơn — bản chương trình đã kéo về (G7) còn hiệu lực tại ngày bán, đúng bản trên dòng nếu có. */
    public static function policy_skus(array $order, array $sold)
    {
        $keys = [];
        foreach ($sold as $l) if (!empty($l['isGift']) && empty($l['loyaltyGift']) && !isset($l['promotionId']) && !empty($l['policyKey'])) $keys[$l['policyKey']] = true;
        if (!$keys) return [];
        $want = [];
        foreach (array_merge((array) ($order['lines'] ?? []), (array) ($order['zBill']['lines'] ?? [])) as $l) if (is_array($l) && !empty($l['isGift']) && !empty($l['policyRef']['key']) && isset($l['policyRef']['version'])) $want[(string) $l['policyRef']['key']] = (int) $l['policyRef']['version']; // G7: + dòng bill Z
        $out = array_fill_keys(array_keys($keys), null);
        if (!class_exists('TGS_POS_Promo_Store') || !TGS_POS_Promo_Store::has_schema()) return $out;
        global $wpdb;
        $t = TGS_POS_Promo_Store::table('defs');
        $date = (string) ($order['businessDate'] ?? '');
        foreach (array_keys($keys) as $k) {
            $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT version, rule_contract, params FROM {$t} WHERE policy_key = %s AND (effective_from IS NULL OR effective_from <= %s)
                AND (effective_to IS NULL OR effective_to >= %s) ORDER BY version DESC", $k, $date, $date), ARRAY_A);
            $pick = null;
            foreach ($rows as $r) if (isset($want[$k]) && (int) $r['version'] === $want[$k]) $pick = $r;
            $pick = $pick ?: ($rows[0] ?? null);
            if ($pick) $out[$k] = self::policy_main_skus((string) $pick['rule_contract'], json_decode((string) $pick['params']));
        }
        return $out;
    }

    /**
     * Mã kho hàng lỗi (KTL) cầu nối đã kéo cho shop ('' = chưa có), chưa kiểm. Dùng để tính tồn nhiều kho (TGS_POS_Doc_Lap_Rest::warehouse_scope:
     * kho lỗi không bao giờ vào tồn bán).
     * [2026-12-26 Võ Hoàng] Nguồn duy nhất: kho KTL cầu nối kéo từ /m/pos/gift-warehouse (TGS_POS_Doc_Lap_Rest::pulled_bad_warehouse).
     * Bỏ đường returnBadWarehouses trong payload BH17 (cầu nối không giữ khoá này) và bộ lọc tạm tgs_pos_local_bad_warehouse (đóng góp)
     */
    public static function bad_warehouse_code($branch)
    {
        if (!class_exists('TGS_POS_Doc_Lap_Rest') || !method_exists('TGS_POS_Doc_Lap_Rest', 'pulled_bad_warehouse')) return '';
        return (string) (TGS_POS_Doc_Lap_Rest::pulled_bad_warehouse($branch)['code'] ?? '');
    }

    /**
     * Kho hàng lỗi (KTL) của shop: ['code' => mã] hoặc ['code' => null, 'issue' => lý do]. [2026-12-26 Võ Hoàng] Kiểm trước khi cho trả hàng lỗi:
     * kế toán báo khai sai (issue) → chặn kèm lý do của kế toán; mã phải là kho ĐANG DÙNG của shop (bảng phân kho chép từ kế toán) và khác kho
     * bán. Chưa kéo được → null (trả hàng lỗi bị chặn như trước, có câu báo) (đóng góp)
     */
    public static function bad_warehouse($branch)
    {
        $pulled = class_exists('TGS_POS_Doc_Lap_Rest') && method_exists('TGS_POS_Doc_Lap_Rest', 'pulled_bad_warehouse')
            ? TGS_POS_Doc_Lap_Rest::pulled_bad_warehouse($branch) : ['code' => null, 'issue' => null, 'pulled' => false];
        $code = (string) ($pulled['code'] ?? '');
        if ($code === '') return !empty($pulled['issue']) ? ['code' => null, 'issue' => (string) $pulled['issue']] : ['code' => null];
        $set = class_exists('TGS_POS_Doc_Lap_Rest') ? TGS_POS_Doc_Lap_Rest::sale_setting_bootstrap($branch) : [];
        if (strcasecmp($code, (string) ($set['warehouses']['sale'] ?? '')) === 0) return ['code' => null, 'issue' => 'kho ' . $code . ' là kho bán mặc định'];
        $zones = TGS_POS_Doc_Lap_Rest::active_zones();
        if (!isset($zones[strtoupper($code)])) return ['code' => null, 'issue' => 'kho ' . $code . ' không có trong danh mục kho đang dùng của cửa hàng'];
        return ['code' => $zones[strtoupper($code)]];
    }

    /** Đầu vào luật (ReturnRuleInput) cho một đơn gốc WP. */
    private static function rule_input(array $row, array $draft, array $opts)
    {
        $branch = TGS_POS_Local_Api::branch_code();
        $order = $row['order'];
        $set = class_exists('TGS_POS_Doc_Lap_Rest') ? TGS_POS_Doc_Lap_Rest::sale_setting_bootstrap($branch) : [];
        $sold = self::sold_lines($order);
        $bad = ['code' => null];
        foreach ((array) $draft['lines'] as $l) if (($l['condition'] ?? 'good') === 'bad') { $bad = self::bad_warehouse($branch); break; }
        return [
            'draft' => $draft,
            'order' => ['status' => (string) $order['status'], 'branchCode' => (string) ($order['branch']['code'] ?? $branch), 'businessDate' => (string) $row['business_date'],
                'buyerTaxCode' => trim((string) ($order['invoiceBuyer']['taxCode'] ?? '')), 'branchTaxCode' => ''],
            'lines' => $sold,
            'done' => self::done_of($row['order_id']),
            'branchCode' => $branch, 'branchTaxCode' => '',
            'today' => TGS_POS_Local_Api::today(),
            'days' => (int) ($set['returnPolicy']['days'] ?? 3),
            'approved' => !empty($opts['approved']),
            'paymentMethods' => class_exists('TGS_POS_Doc_Lap_Rest') ? TGS_POS_Doc_Lap_Rest::payment_methods() : [],
            'exchange' => !empty($opts['exchange']),
            'badWarehouse' => $bad['code'],
            'badWarehouseIssue' => $bad['issue'] ?? null,
            'giftWarehouse' => $set['warehouses']['gift'] ?? null,
            'giftIssue' => $set['warehouses']['giftIssue'] ?? null,
            'policySkus' => self::policy_skus($order, $sold),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Yêu cầu trả quá hạn                                                 */
    /* ------------------------------------------------------------------ */

    private static function approval_row($id, $lock = false)
    {
        if (!TGS_POS_Local_Api::has_table('return_approvals')) return null;
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . TGS_POS_Local_Api::table('return_approvals') . ' WHERE approval_id = %s' . ($lock ? ' FOR UPDATE' : ''), (string) $id), ARRAY_A) ?: null;
    }

    /** Yêu cầu → khuôn Approval của kế toán (toApproval). */
    public static function to_approval(array $r)
    {
        $snap = (array) json_decode((string) $r['snapshot'], true);
        $iso = static function ($v) { return $v ? TGS_POS_Local_Api::iso_utc((string) $v) : null; };
        return [
            'id' => (string) $r['approval_id'], 'orderId' => (string) $r['order_id'], 'orderCode' => (string) ($snap['orderCode'] ?? ''),
            'orderBranchCode' => (string) ($snap['orderBranchCode'] ?? ''), 'orderDate' => (string) ($snap['orderDate'] ?? ''),
            'kind' => 'late', 'crossShop' => false, 'late' => true, 'branchCode' => (string) ($snap['orderBranchCode'] ?? ''),
            'status' => (string) $r['status'], 'statusText' => self::STATUS_TEXT[(string) $r['status']] ?? (string) $r['status'],
            'customer' => $snap['customer'] ?? ['id' => '', 'name' => 'Khách lẻ', 'phone' => ''], 'lines' => $snap['lines'] ?? [],
            'refundMethod' => (string) $r['refund_method'], 'refundTotal' => (int) $r['refund_total'], 'reason' => (string) $r['reason'], 'note' => (string) ($r['note'] ?? ''),
            'deadline' => (string) ($r['deadline'] ?? ''), 'requestedBy' => 'user:' . (int) $r['requested_by'], 'requestedByName' => (string) $r['requested_name'],
            'requestedAt' => $iso($r['requested_at']), 'decidedBy' => (int) $r['decided_by'] ? 'user:' . (int) $r['decided_by'] : '', 'decidedByName' => (string) $r['decided_name'],
            'decidedAt' => $iso($r['decided_at']), 'decisionNote' => (string) $r['decision_note'], 'rejectReason' => (string) $r['reject_reason'],
            'returnId' => (string) $r['return_id'] !== '' ? (string) $r['return_id'] : null, 'usedAt' => $iso($r['used_at']),
        ];
    }

    public static function approvals_of($order_id)
    {
        if (!TGS_POS_Local_Api::has_table('return_approvals')) return [];
        global $wpdb;
        $rows = (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . TGS_POS_Local_Api::table('return_approvals') . ' WHERE order_id = %s ORDER BY requested_at DESC, approval_id DESC LIMIT 20', (string) $order_id), ARRAY_A);
        return array_map([__CLASS__, 'to_approval'], $rows);
    }

    /**
     * Duyệt / từ chối (người có vai trò duyệt ở shop, không phải người gửi; chỉ yêu cầu đang chờ). Như kế toán decideApproval.
     * @return array|WP_Error Approval
     */
    public static function decide($id, $decision, $text, $user_id)
    {
        global $wpdb;
        $user_id = (int) $user_id;
        if (!class_exists('TGS_POS_Local_Return_Approvers') || !TGS_POS_Local_Return_Approvers::allowed($user_id)) {
            return new WP_Error('tgs_pos_return_approve_forbidden', 'Bạn chưa được giao duyệt trả / đổi ở cửa hàng này (quản trị mạng gán vai trò ở Mạng → POS React).', ['status' => 403]);
        }
        if (!in_array($decision, ['approve', 'reject'], true)) return new WP_Error('tgs_pos_return_approve_invalid', 'Thao tác không hợp lệ.', ['status' => 400]);
        $note = trim(sanitize_text_field((string) $text));
        if ($decision === 'reject' && $note === '') return new WP_Error('tgs_pos_return_reject_reason', 'Nhập lý do từ chối.', ['status' => 422]);
        $wpdb->query('START TRANSACTION');
        $r = self::approval_row($id, true);
        if (!$r) { $wpdb->query('ROLLBACK'); return new WP_Error('NOT_FOUND', 'Không có yêu cầu trả quá hạn ' . $id . '.', ['status' => 404]); }
        if ((int) $r['requested_by'] === $user_id) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('tgs_pos_return_approve_self', 'Người gửi yêu cầu trả quá hạn không tự ' . ($decision === 'approve' ? 'duyệt' : 'từ chối') . ' — nhờ người được giao duyệt khác.', ['status' => 403]);
        }
        if ($r['status'] !== 'pending') {
            $wpdb->query('ROLLBACK');
            $snap = (array) json_decode((string) $r['snapshot'], true);
            return new WP_Error('POS_RETURN_APPROVAL_STATE', 'Yêu cầu trả quá hạn đơn ' . ($snap['orderCode'] ?? '') . ' đang ở trạng thái "' . (self::STATUS_TEXT[$r['status']] ?? $r['status']) . '" — chỉ duyệt / từ chối yêu cầu chờ duyệt.', ['status' => 409]);
        }
        $u = get_userdata($user_id);
        $ok = $wpdb->update(TGS_POS_Local_Api::table('return_approvals'), [
            'status' => $decision === 'approve' ? 'approved' : 'rejected', 'decided_by' => $user_id, 'decided_name' => $u ? (string) $u->display_name : '',
            'decided_at' => gmdate('Y-m-d H:i:s'), 'decision_note' => $decision === 'approve' ? mb_substr($note, 0, 500) : '', 'reject_reason' => $decision === 'reject' ? mb_substr($note, 0, 500) : '',
        ], ['approval_id' => (string) $id]);
        if ($ok === false) { $wpdb->query('ROLLBACK'); return new WP_Error('POS_LOCAL_DB', 'Không ghi được: ' . $wpdb->last_error, ['status' => 500]); }
        $wpdb->query('COMMIT');
        do_action('tgs_pos_local_return_decided', (string) $id, $decision, $user_id);
        return self::to_approval(self::approval_row($id));
    }

    /* ------------------------------------------------------------------ */
    /* Kiểm thân                                                           */
    /* ------------------------------------------------------------------ */

    /** Nháp phiếu trả / yêu cầu (returnDraftSchema / approvalRequestSchema của kế toán): mảng đã chuẩn hoá hoặc [mã, câu, field]. */
    public static function clean_draft($b, $with_approval = true)
    {
        if (!is_array($b)) return [null, 'Thân không phải JSON.', 'body'];
        $id = trim((string) ($b['id'] ?? ''));
        if (strlen($id) < 8 || strlen($id) > 64 || !preg_match('/^[A-Za-z0-9._:-]+$/', $id)) return [null, 'Thiếu id phiếu (8–64 ký tự).', 'id'];
        $order = trim((string) ($b['orderId'] ?? ''));
        if ($order === '' || strlen($order) > 64) return [null, 'Thiếu id đơn gốc.', 'orderId'];
        if (!is_array($b['lines'] ?? null) || !$b['lines'] || count($b['lines']) > 500) return [null, 'Chưa chọn hàng trả.', 'lines'];
        $lines = [];
        foreach ($b['lines'] as $l) {
            if (!is_array($l) || !is_string($l['lineId'] ?? null) || $l['lineId'] === '' || strlen($l['lineId']) > 64) return [null, 'Dòng trả thiếu lineId.', 'lines'];
            if (!is_int($l['qty'] ?? null) && !is_float($l['qty'] ?? null) || !($l['qty'] > 0) || !is_finite((float) $l['qty'])) return [null, 'Số lượng trả phải lớn hơn 0', 'lines'];
            $x = ['lineId' => $l['lineId'], 'qty' => $l['qty'] + 0];
            if (isset($l['condition'])) {
                if (!in_array($l['condition'], ['good', 'bad'], true)) return [null, 'Tình trạng hàng trả: good (nguyên vẹn) hoặc bad (lỗi / hết hạn)', 'lines'];
                $x['condition'] = $l['condition'];
            }
            $lines[] = $x;
        }
        $method = trim((string) ($b['refundMethod'] ?? ''));
        if ($method === '' || strlen($method) > 32) return [null, 'Thiếu hình thức hoàn.', 'refundMethod'];
        $reason = trim((string) ($b['reason'] ?? ''));
        if ($reason === '') return [null, 'Thiếu lý do trả hàng', 'reason'];
        if (mb_strlen($reason) > 500) return [null, 'Lý do tối đa 500 ký tự.', 'reason'];
        $out = ['id' => $id, 'orderId' => $order, 'lines' => $lines, 'refundMethod' => $method, 'reason' => sanitize_text_field($reason)];
        if (isset($b['note']) && is_string($b['note']) && trim($b['note']) !== '') {
            if (mb_strlen($b['note']) > 1000) return [null, 'Ghi chú tối đa 1000 ký tự.', 'note'];
            $out['note'] = sanitize_textarea_field($b['note']);
        }
        if ($with_approval && isset($b['approvalId']) && is_string($b['approvalId']) && trim($b['approvalId']) !== '') $out['approvalId'] = trim($b['approvalId']);
        return [$out, '', ''];
    }

    private static function problem_response(array $p)
    {
        $status = $p['kind'] === 'conflict' ? 409 : 422;
        $code = $p['kind'] === 'conflict' ? 'CONFLICT' : 'VALIDATION_ERROR';
        return TGS_POS_Local_Api::fail($code, $p['message'], $status, ['reason' => $p['reason']] + (is_array($p['details'] ?? null) ? $p['details'] : []));
    }

    private static function not_local($what)
    {
        return TGS_POS_Local_Api::fail(self::NOT_LOCAL, 'Đơn ' . $what . ' không phải đơn ghi ở website của cửa hàng này — tra ở kế toán.', 404, ['reason' => self::NOT_LOCAL]);
    }

    private static function lock($name)
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $name, self::LOCK_WAIT)) === 1;
    }

    private static function unlock($name)
    {
        global $wpdb;
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
    }

    /* ------------------------------------------------------------------ */
    /* REST đọc                                                            */
    /* ------------------------------------------------------------------ */

    /** @param WP_REST_Request $req */
    public static function rest_lookup($req)
    {
        $code = trim((string) $req->get_param('code'));
        if ($code === '' || strlen($code) > 64) return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Thiếu mã đơn.', 400, ['field' => 'code']);
        $row = self::order_row($code);
        if (!$row) return self::not_local($code);
        return TGS_POS_Local_Api::ok($row['order']);
    }

    /** @param WP_REST_Request $req */
    public static function rest_returnable($req)
    {
        $row = self::order_row((string) $req['id']);
        if (!$row) return self::not_local((string) $req['id']);
        $in = self::rule_input($row, ['id' => 'x', 'lines' => [], 'refundMethod' => '', 'reason' => ''], []);
        $order = $row['order'];
        $blockers = [];
        if ($order['status'] !== 'completed') $blockers[] = ['code' => 'NOT_COMPLETED', 'message' => 'Đơn chưa hoàn tất / đã huỷ: không trả hàng'];
        $tax = $in['order']['buyerTaxCode'];
        if ($tax !== '') $blockers[] = ['code' => 'TAX_INVOICE', 'message' => 'Đơn đã xuất hoá đơn cho MST ' . $tax . ' — máy bán không trả / đổi; kế toán lập phiếu trả BH11 kèm hoá đơn điều chỉnh'];
        $bad = self::bad_warehouse($in['branchCode']);
        return TGS_POS_Local_Api::ok([
            'order' => $order,
            'lines' => TGS_POS_Return_Rules::returnable($in['lines'], $in['done']),
            'warnings' => [],
            'deadline' => TGS_POS_Return_Rules::deadline_of($in['order']['businessDate'], $in['days']),
            'late' => TGS_POS_Return_Rules::days_between($in['order']['businessDate'], $in['today']) > $in['days'],
            'delivery' => null,
            'blockers' => $blockers,
            'promoSkus' => new stdClass(),
            'taxInvoice' => $tax !== '' ? ['taxCode' => $tax] : null,
            'badWarehouse' => $bad['code'],
            'days' => $in['days'],
            'orderBranchCode' => $in['order']['branchCode'],
            'approvals' => self::approvals_of($row['order_id']),
            'crossShop' => null,
            'source' => 'wp-local', // máy bán: yêu cầu duyệt ở trang "Duyệt trả / đổi" của shop, không phải kế toán trưởng
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Yêu cầu trả quá hạn (máy bán gửi)                                   */
    /* ------------------------------------------------------------------ */

    /** @param WP_REST_Request $req */
    public static function rest_approval($req)
    {
        [$d, $msg, $field] = self::clean_draft(TGS_POS_Local_Api::body($req), false);
        if (!$d) return TGS_POS_Local_Api::fail('VALIDATION_ERROR', $msg, 400, ['field' => $field]);
        TGS_POS_Local_Api::ensure_schema();
        $row = self::order_row($d['orderId']);
        if (!$row) return self::not_local($d['orderId']);
        $lock = 'tgs_pos_ret_' . get_current_blog_id() . '_' . md5($row['order_id']);
        if (!self::lock($lock)) return TGS_POS_Local_Api::fail('IN_PROGRESS', 'Đơn đang có phiếu trả / yêu cầu khác — thử lại sau giây lát.', 409);
        try {
            global $wpdb;
            $hash = hash('sha256', (string) wp_json_encode($d));
            $old = self::approval_row($d['id']);
            if ($old) {
                if ($old['request_hash'] !== $hash) return TGS_POS_Local_Api::fail('CONFLICT', 'Yêu cầu ' . $d['id'] . ' đã nhận với nội dung khác — lập yêu cầu mới', 409, ['reason' => 'POS_RETURN_ID_REUSED', 'approvalId' => $d['id']]);
                return TGS_POS_Local_Api::ok(self::to_approval($old), 200, ['Idempotent-Replayed' => 'true']);
            }
            $in = self::rule_input($row, $d, ['approved' => true, 'exchange' => TGS_POS_Return_Rules::is_offset($d['refundMethod'])]);
            $res = TGS_POS_Return_Rules::check($in);
            if (isset($res['problem'])) return self::problem_response($res['problem']);
            if (!$res['late']) {
                return TGS_POS_Local_Api::fail('CONFLICT', 'Đơn ' . $row['code'] . ' còn trong hạn trả (hạn cuối ' . $res['deadline'] . ') — lập phiếu trả luôn, không cần duyệt', 409,
                    ['reason' => 'POS_RETURN_APPROVAL_STATE', 'status' => 'not_late', 'deadline' => $res['deadline']]);
            }
            $t = TGS_POS_Local_Api::table('return_approvals');
            $open = $wpdb->get_row($wpdb->prepare("SELECT approval_id, status FROM {$t} WHERE order_id = %s AND status IN ('pending', 'approved') LIMIT 1", $row['order_id']), ARRAY_A);
            if ($open) {
                return TGS_POS_Local_Api::fail('CONFLICT', 'Đơn ' . $row['code'] . ' đã có yêu cầu trả quá hạn ' . self::STATUS_TEXT[$open['status']] . ' — ' . ($open['status'] === 'approved' ? 'lập phiếu trả theo yêu cầu đó' : 'chờ người được giao duyệt'), 409,
                    ['reason' => 'POS_RETURN_APPROVAL_STATE', 'status' => $open['status'], 'approvalId' => $open['approval_id']]);
            }
            $u = wp_get_current_user();
            $snapshot = [
                'orderCode' => $row['code'], 'orderBranchCode' => $in['order']['branchCode'], 'orderDate' => $in['order']['businessDate'],
                'customer' => $row['order']['customer'] ?? ['id' => '', 'name' => 'Khách lẻ', 'phone' => ''],
                'lines' => array_map(static function ($l) { return ['lineId' => $l['lineId'], 'sku' => $l['sku'], 'name' => $l['name'], 'unitName' => $l['unitName'], 'qty' => $l['qty'], 'condition' => $l['condition'], 'refund' => $l['refund']]; }, $res['lines']),
            ];
            $ok = $wpdb->insert($t, [
                'approval_id' => $d['id'], 'request_hash' => $hash, 'order_id' => $row['order_id'], 'status' => 'pending',
                'line_items' => (string) wp_json_encode(array_map(static function ($l) { return ['lineId' => $l['lineId'], 'qty' => $l['qty'], 'condition' => $l['condition'] ?? 'good']; }, $d['lines'])),
                'refund_method' => $d['refundMethod'], 'refund_total' => (int) $res['refundTotal'], 'reason' => $d['reason'], 'note' => $d['note'] ?? null,
                'deadline' => $res['deadline'], 'snapshot' => (string) wp_json_encode($snapshot), 'requested_by' => (int) $u->ID, 'requested_name' => (string) $u->display_name,
                'requested_at' => gmdate('Y-m-d H:i:s'),
            ]);
            if (!$ok) return TGS_POS_Local_Api::fail('POS_LOCAL_DB', 'Không ghi được yêu cầu: ' . $wpdb->last_error, 500);
            do_action('tgs_pos_local_return_requested', $d['id'], $row['order_id']);
            return TGS_POS_Local_Api::ok(self::to_approval(self::approval_row($d['id'])), 201);
        } finally {
            self::unlock($lock);
        }
    }

    /* ------------------------------------------------------------------ */
    /* Phiếu trả                                                           */
    /* ------------------------------------------------------------------ */

    /**
     * Kiểm một phiếu trả (gọi khi đã khoá đơn): luật + yêu cầu duyệt (quá hạn) + kho quà. @return array{ok:true,...}|WP_REST_Response lỗi
     */
    public static function prepare(array $d, array $row, $exchange)
    {
        $in = self::rule_input($row, $d, ['approved' => !empty($d['approvalId']), 'exchange' => $exchange]);
        $res = TGS_POS_Return_Rules::check($in);
        if (isset($res['problem'])) return self::problem_response($res['problem']);
        // Kho quà KKM khai sai → như kế toán POS_GIFT_WAREHOUSE (quà không lặng lẽ về kho bán).
        foreach ($res['lines'] as $l) {
            if ($l['condition'] === 'good' && !empty($l['isGift']) && !empty($in['giftIssue'])) {
                return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Kho quà của cửa hàng ' . $in['branchCode'] . ' không dùng được: ' . $in['giftIssue'] . ' — kế toán chọn lại kho khuyến mại (KKM) ở Cài đặt bán hàng (BH17)', 422,
                    ['reason' => 'POS_GIFT_WAREHOUSE', 'branchCode' => $in['branchCode']]);
            }
        }
        $approval = null;
        if ($res['late']) {
            $a = self::approval_row((string) ($d['approvalId'] ?? ''));
            if (!$a) return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Không có yêu cầu trả ' . ($d['approvalId'] ?? '') . ' — gửi yêu cầu, chờ duyệt rồi lập phiếu', 422, ['reason' => 'POS_RETURN_EXPIRED', 'approvalId' => $d['approvalId'] ?? '']);
            $snap = (array) json_decode((string) $a['snapshot'], true);
            if ($a['status'] !== 'approved') {
                $why = $a['status'] === 'rejected' ? 'bị từ chối' . ($a['reject_reason'] !== '' ? ': ' . $a['reject_reason'] : '') : ($a['status'] === 'pending' ? 'chưa được duyệt — chờ người được giao duyệt' : 'đã dùng cho phiếu trả khác');
                return TGS_POS_Local_Api::fail('CONFLICT', 'Yêu cầu trả quá hạn đơn ' . ($snap['orderCode'] ?? '') . ' ' . $why, 409,
                    ['reason' => 'POS_RETURN_APPROVAL_STATE', 'status' => $a['status'], 'approvalId' => $a['approval_id']] + ($a['reject_reason'] !== '' ? ['rejectReason' => $a['reject_reason']] : []));
            }
            $approved_lines = (array) json_decode((string) $a['line_items'], true);
            $diff = $a['order_id'] !== $row['order_id'] ? 'khác đơn' : (!TGS_POS_Return_Rules::same_approved_lines($approved_lines, $d['lines']) ? 'khác dòng hàng / số lượng / tình trạng' : '');
            if ($diff !== '') {
                return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Phiếu trả ' . $diff . ' so với yêu cầu trả quá hạn đã duyệt — lập phiếu đúng nội dung đã duyệt hoặc gửi yêu cầu mới', 422,
                    ['reason' => 'POS_RETURN_APPROVAL_MISMATCH', 'approvalId' => $a['approval_id'], 'approved' => $approved_lines]);
            }
            $approval = $a;
        }
        return ['ok' => true, 'in' => $in, 'res' => $res, 'approval' => $approval];
    }

    /** Mã phiếu trả WP: {chi nhánh}.BW{5 số}, bộ đếm riêng (bảng tgs_pos_counters, loại return) — giao dịch ngắn riêng. */
    public static function issue_code($branch)
    {
        global $wpdb;
        $t = TGS_POS_Local_Api::table('counters');
        $wpdb->query('START TRANSACTION');
        $now = gmdate('Y-m-d H:i:s');
        $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$t} (kind, period, last_no, updated_at) VALUES ('return', 'all', 0, %s)", $now));
        $last = (int) $wpdb->get_var("SELECT last_no FROM {$t} WHERE kind = 'return' AND period = 'all' FOR UPDATE");
        $prefix = strtoupper((string) $branch) . '.BW';
        $rt = TGS_POS_Local_Api::table('local_returns');
        // Không cấp lại số đã có (bộ đếm bị xoá tay): sàn = số lớn nhất đã dùng.
        $max = (string) $wpdb->get_var($wpdb->prepare("SELECT MAX(code) FROM {$rt} WHERE code LIKE %s", $wpdb->esc_like($prefix) . '%'));
        $no = max($last, $max !== '' ? (int) substr($max, strlen($prefix)) : 0) + 1;
        $wpdb->update($t, ['last_no' => $no, 'updated_at' => $now], ['kind' => 'return', 'period' => 'all']);
        $wpdb->query('COMMIT');
        return $prefix . str_pad((string) $no, 5, '0', STR_PAD_LEFT);
    }

    /** Dòng xuất của đơn gốc ở sổ (để lấy mặt hàng, giá chưa thuế, thuế suất như cầu nối pos_return): [ {sku, gift, row} ]. */
    private static function export_items($order_id)
    {
        global $wpdb;
        $state = $wpdb->prefix . 'tgs_pos_mirror';
        $out = [];
        foreach (['export', 'zexport'] as $role) {
            $lid = (int) $wpdb->get_var($wpdb->prepare("SELECT ledger_id FROM {$state} WHERE pg_id = %s AND role = %s", (string) $order_id, $role));
            if ($lid <= 0) continue;
            foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}local_ledger_item WHERE local_ledger_id = %d AND (is_deleted = 0 OR is_deleted IS NULL) ORDER BY local_ledger_item_id", $lid), ARRAY_A) as $r) {
                $m = json_decode((string) ($r['local_ledger_item_meta'] ?? ''), true);
                $out[] = ['sku' => (string) $r['local_product_sku'], 'gift' => !empty($m['is_gift']) || (int) ($r['local_ledger_item_gift_type'] ?? 0) === 1, 'row' => $r];
            }
        }
        return $out;
    }

    /**
     * Thân bản sao phiếu trả (entity local_return): hoàn loại 11 gắn phiếu bán gốc, dòng loại 3, phiếu chi loại 8 khi trả tiền khách.
     * @return array|WP_Error
     */
    public static function ledger_doc(array $row, array $res, array $d, $code, $exchange, array $method)
    {
        $user_id = (int) get_current_user_id();
        $now = current_time('mysql');
        $src = self::export_items($row['order_id']);
        $items = [];
        $discount_total = 0.0;
        foreach ($res['lines'] as $l) {
            $pick = null;
            foreach ($src as $k => $s) {
                if ($s['sku'] === $l['sku'] && $s['gift'] === !empty($l['isGift'])) { $pick = $s['row']; break; }
            }
            if (!$pick) foreach ($src as $s) if ($s['sku'] === $l['sku']) { $pick = $s['row']; break; }
            if (!$pick) return new WP_Error('POS_RETURN_NO_LINE', 'Mã ' . $l['sku'] . ' không có ở phiếu xuất của đơn gốc trong sổ — cần đối chiếu.', ['status' => 409]);
            $ratio = max(1.0, (float) $l['unitRatio']);
            $qty = (float) $l['qty'] * $ratio;
            $gift = !empty($l['isGift']);
            $price = (float) $pick['price'];
            $before = $gift ? 0.0 : (float) $l['refundNet'];
            $disc = $gift ? round($price * $qty, 2) : max(0.0, round($price * $qty - $before, 2));
            $discount_total += $disc;
            $tax = (float) $pick['local_ledger_item_tax_percent'];
            $meta = [
                'sku' => (string) $l['sku'], 'is_gift' => $gift, 'unit' => (string) $l['unitName'], 'unit_price_effective' => $price, 'subtotal_no_vat' => round($price * $qty, 2),
                'discount_type' => $gift ? 'percent' : 'vnd_line', 'discount_value' => $gift ? 100 : $disc, 'discount_amount' => $disc, 'tax_percent' => $tax,
                'is_kct' => (int) $pick['local_ledger_item_is_kct'], 'tax_amount' => $gift ? 0.0 : (float) $l['refundTax'], 'unit_quantity' => (float) $l['qty'], 'unit_ratio' => $ratio,
                'unit_name' => (string) $l['unitName'], 'gift_scope' => $gift ? 'order' : '', 'source' => 'pos_local', 'return_condition' => $l['condition'],
                'source_line_id' => (string) $l['lineId'], 'refund' => (int) $l['refund'],
            ];
            $items[] = [
                'ledger_role' => 'return', 'local_product_name_id' => (int) $pick['local_product_name_id'], 'global_product_name_id' => (int) $pick['global_product_name_id'],
                'local_product_sku' => (string) $l['sku'], 'quantity' => $qty, 'price' => $price, 'local_ledger_item_unit_quantity' => (float) $l['qty'],
                'local_ledger_item_unit_ratio' => $ratio, 'local_ledger_item_unit_name' => (string) $l['unitName'], 'local_ledger_item_discount_amount' => $disc,
                'local_ledger_item_tax_percent' => $tax, 'local_ledger_item_is_kct' => (int) $pick['local_ledger_item_is_kct'], 'local_ledger_item_tax_amount' => $gift ? 0.0 : (float) $l['refundTax'],
                'local_ledger_item_price_after_discount' => $qty > 0 ? round($before / $qty, 4) : 0.0, 'local_ledger_item_is_under24_promo_danger' => 0, 'local_ledger_item_note' => '',
                'local_ledger_item_meta' => wp_json_encode($meta, JSON_UNESCAPED_UNICODE), 'local_ledger_item_type' => '3', 'local_ledger_item_gift_type' => $gift ? 1 : 0,
                'local_ledger_item_warehouse_zone' => !empty($l['warehouseCode']) ? (string) $l['warehouseCode'] : null,
                'is_tracking' => (int) ($pick['is_tracking'] ?? 1), 'user_id' => $user_id, 'is_deleted' => 0,
            ];
        }
        $order = $row['order'];
        $customer = (array) ($order['customer'] ?? []);
        $sale_code = (string) $row['code'];
        $reason = (string) $d['reason'];
        $total = (int) $res['refundTotal'];
        $common = ['local_ledger_status' => 4, 'local_ledger_approver_status' => 1, 'local_ledger_approver_id' => $user_id, 'user_id' => $user_id, 'created_at' => $now];
        $paid = !$exchange && $total > 0;
        $ledger = [$common + [
            'role' => 'return', 'local_ledger_type' => 11, 'local_ledger_code' => $code,
            'local_ledger_title' => 'Phiếu hoàn hàng ' . $code . ' (từ đơn bán ' . $sale_code . ($exchange ? ', đổi hàng' : '') . ')',
            'local_ledger_note' => $reason, 'local_ledger_discount' => floor($discount_total), 'local_ledger_total_amount' => $total, 'local_ledger_source' => 1,
            'parent_ledger_id' => (int) $row['ledger_sale_id'],
            'local_ledger_person_meta' => ['source' => 1, 'source_id' => (string) ($customer['id'] ?? ''), 'name' => (string) ($customer['name'] ?? '') ?: 'Khách lẻ',
                'phone' => (string) ($customer['phone'] ?? ''), 'address' => '', 'email' => '', 'extra' => []],
            'local_ledger_software_source' => ['pos'],
            'meta' => ['source_sale_ledger_id' => (int) $row['ledger_sale_id'], 'source_sale_code' => $sale_code, 'return_reason' => $reason, 'created_via' => 'pos_local',
                'refund_status' => $paid ? 'paid' : ($exchange ? 'exchange' : 'owed'), 'refund_method' => (string) $d['refundMethod']],
        ]];
        if ($paid) {
            $pc = 'PC' . substr(TGS_POS_Order_Mapper::receipt_code($d['id'], 'pc0'), 3);
            $ledger[] = $common + [
                'role' => 'payment_1', 'local_ledger_type' => 8, 'local_ledger_code' => $pc,
                'local_ledger_title' => 'Phiếu chi ' . $pc . ' (Hoàn tiền từ ' . $code . ')', 'local_ledger_note' => 'Hoàn tiền đơn ' . $sale_code . ' — ' . $reason,
                'local_ledger_total_amount' => $total, 'parent_role' => 'return', 'item_ids_from' => 'return',
                'meta' => ['receipt_method' => ($method['kind'] ?? 'cash') === 'cash' ? 'cash' : 'bank_transfer', 'receipt_method_source' => (string) $d['refundMethod'],
                    'payment_method_label' => (string) ($method['name'] ?? ''), 'return_code' => $code, 'source_sale_code' => $sale_code, 'source_sale_ledger_id' => (int) $row['ledger_sale_id'], 'created_via' => 'pos_local'],
            ];
        }
        return [
            'blog_id' => get_current_blog_id(), 'entity' => 'local_return', 'id' => $d['id'], 'version' => 1, 'deleted' => false,
            'rows' => ['ledger' => $ledger, 'items' => $items, 'person' => TGS_POS_Order_Mapper::person_row($customer, $user_id)],
        ];
    }

    /** Ảnh chụp phiếu trả (khuôn snapshot của kế toán createReturn). */
    public static function snapshot(array $row, array $res, array $d, $code, $today, $approval, $exchange_order_id = '')
    {
        $u = wp_get_current_user();
        $branch = TGS_POS_Local_Api::branch_code();
        $out = [
            'id' => $d['id'], 'code' => $code, 'orderId' => $row['order_id'], 'orderCode' => $row['code'], 'createdAt' => TGS_POS_Local_Api::iso_utc(gmdate('Y-m-d H:i:s')),
            'businessDate' => $today, 'customer' => $row['order']['customer'] ?? ['id' => '', 'name' => 'Khách lẻ', 'phone' => ''],
            'lines' => array_map(static function ($l) {
                return ['lineId' => $l['lineId'], 'sku' => $l['sku'], 'name' => $l['name'], 'unitName' => $l['unitName'], 'unitRatio' => $l['unitRatio'], 'qty' => $l['qty'],
                    'isGift' => (bool) $l['isGift'], 'refund' => $l['refund'], 'condition' => $l['condition']] + (!empty($l['warehouseCode']) ? ['warehouseCode' => $l['warehouseCode']] : []);
            }, $res['lines']),
            'refundTotal' => (int) $res['refundTotal'], 'refundMethod' => $d['refundMethod'], 'reason' => $d['reason'],
            'flags' => ['promoReview' => false, 'loyaltyReview' => false], 'warnings' => [],
            'branch' => ['code' => $branch, 'name' => (string) get_bloginfo('name'), 'taxCode' => ''],
            'cashier' => (string) $u->display_name, 'cashierId' => 'user:' . (int) $u->ID, 'source' => 'wp-local',
        ];
        if (!empty($d['note'])) $out['note'] = $d['note'];
        if ($approval) {
            $out['approval'] = ['id' => $approval['approval_id'], 'by' => (string) $approval['decided_name'], 'at' => $approval['decided_at'] ? TGS_POS_Local_Api::iso_utc($approval['decided_at']) : null,
                'note' => (string) $approval['decision_note'], 'requestedBy' => (string) $approval['requested_name']];
        }
        if ($exchange_order_id !== '') $out['exchangeOrderId'] = $exchange_order_id;
        return $out;
    }

    /** Thân gửi kế toán qua hộp thư (POST /pos/returns của kế toán): nháp như máy bán gửi, KHÔNG kèm approvalId của WP (cầu nối xin duyệt ở kế toán). */
    public static function core_draft(array $d, $order_id = '')
    {
        $out = $d;
        unset($out['approvalId']);
        // Máy có thể gửi số đơn thay id → kế toán nhận id đơn gốc (số đơn chỉ duy nhất trong một chi nhánh).
        if ((string) $order_id !== '') $out['orderId'] = (string) $order_id;
        $out['branchCode'] = TGS_POS_Local_Api::branch_code();
        return $out;
    }

    /**
     * Ghi các dòng đi kèm phiếu trả (GỌI TRONG GIAO DỊCH GHI SỔ): tgs_pos_local_returns, yêu cầu → đã dùng, hộp thư đi (trừ đổi hàng — dòng
     * pos.exchange do đơn mới ghi), trả lượt hạn mức khuyến mại khi đơn gốc đã trả hết hàng mua.
     * @return true|WP_Error
     */
    public static function write_rows(array $p, array $result, $exchange_order_id = '')
    {
        global $wpdb;
        $now = gmdate('Y-m-d H:i:s');
        $ok = $wpdb->insert(TGS_POS_Local_Api::table('local_returns'), [
            'return_id' => $p['d']['id'], 'request_hash' => $p['hash'], 'code' => $p['code'], 'order_id' => $p['row']['order_id'], 'exchange_order_id' => (string) $exchange_order_id,
            'approval_id' => $p['approval'] ? (string) $p['approval']['approval_id'] : '', 'user_id' => get_current_user_id(), 'shift_id' => $p['shift_id'],
            'business_date' => $p['today'], 'refund_method' => $p['d']['refundMethod'], 'refund_total' => (int) $p['res']['refundTotal'],
            'refund_cash' => $exchange_order_id === '' && ($p['method']['kind'] ?? '') === 'cash' ? (int) $p['res']['refundTotal'] : 0,
            'line_items' => (string) wp_json_encode(array_map(static function ($l) { return ['lineId' => $l['lineId'], 'qty' => $l['qty'], 'refund' => $l['refund'], 'refundNet' => $l['refundNet'], 'sku' => $l['sku']]; }, $p['res']['lines'])),
            'ledger_return_id' => (int) ($result['ledger_ids']['return'] ?? 0), 'response' => (string) wp_json_encode($p['response']), 'created_at' => $now,
        ]);
        if (!$ok) return new WP_Error('POS_LOCAL_RETURN_DB', 'Không ghi được phiếu trả: ' . $wpdb->last_error, ['status' => 500]);
        if ($p['approval']) {
            $n = $wpdb->query($wpdb->prepare('UPDATE ' . TGS_POS_Local_Api::table('return_approvals') . " SET status = 'used', return_id = %s, used_at = %s WHERE approval_id = %s AND status = 'approved'",
                $p['d']['id'], $now, $p['approval']['approval_id']));
            if ($n !== 1) return new WP_Error('POS_RETURN_APPROVAL_STATE', 'Yêu cầu trả quá hạn ' . $p['approval']['approval_id'] . ' vừa được dùng cho phiếu khác', ['status' => 409]);
        }
        if ($exchange_order_id === '') {
            $ok = $wpdb->insert(TGS_POS_Local_Api::table('outbox'), [
                'topic' => self::TOPIC, 'ref_id' => $p['d']['id'], 'ref_code' => $p['code'],
                'payload' => (string) wp_json_encode(['returnId' => $p['d']['id'], 'orderId' => $p['row']['order_id'], 'draft' => self::core_draft($p['d'], $p['row']['order_id']), 'return' => $p['response'],
                    'late' => (bool) $p['res']['late'], 'localApproval' => $p['approval'] ? self::to_approval($p['approval']) : null, 'userId' => get_current_user_id(), 'ledgerIds' => $result['ledger_ids']]),
                'status' => 'pending', 'attempts' => 0, 'next_at' => $now, 'created_at' => $now,
            ]);
            if (!$ok) return new WP_Error('POS_OUTBOX_DB', 'Không ghi được hộp thư đi: ' . $wpdb->last_error, ['status' => 500]);
        }
        // Như kế toán NT-BH-025: đơn gốc đã trả hết hàng mua → trả lượt hạn mức khuyến mại của đơn.
        $done = self::done_of($p['row']['order_id']);
        $left = TGS_POS_Return_Rules::returnable(self::sold_lines($p['row']['order']), $done);
        $full = true;
        foreach ($left as $l) if (empty($l['isGift']) && $l['returnableQty'] > 0) { $full = false; break; }
        if ($full && class_exists('TGS_POS_Promo_Store') && TGS_POS_Promo_Store::has_schema()) TGS_POS_Promo_Store::release('pos:' . $p['row']['order_id']);
        return true;
    }

    /** Ca hiện tại (hoặc ngày) + hình thức hoàn theo danh mục. */
    private static function shift_id($today)
    {
        $shift = class_exists('TGS_POS_Local_Shift') ? TGS_POS_Local_Shift::current() : null;
        return $shift ? (string) $shift['shift_id'] : 'ngay-' . $today;
    }

    private static function method_of($code)
    {
        foreach ((class_exists('TGS_POS_Doc_Lap_Rest') ? TGS_POS_Doc_Lap_Rest::payment_methods() : []) as $m) if ((string) $m['code'] === (string) $code) return $m;
        return ['code' => (string) $code, 'name' => (string) $code, 'kind' => TGS_POS_Return_Rules::is_offset($code) ? 'offset' : 'cash'];
    }

    /** Phản hồi đã lưu của phiếu trả (gửi trùng). */
    private static function replay_return($id, $hash)
    {
        if (!TGS_POS_Local_Api::has_table('local_returns')) return null;
        global $wpdb;
        $r = $wpdb->get_row($wpdb->prepare('SELECT request_hash, response, exchange_order_id FROM ' . TGS_POS_Local_Api::table('local_returns') . ' WHERE return_id = %s', (string) $id), ARRAY_A);
        if (!$r) return null;
        if ($r['request_hash'] !== $hash) return TGS_POS_Local_Api::fail('CONFLICT', 'Phiếu trả ' . $id . ' đã nhận với nội dung khác — lập phiếu mới', 409, ['reason' => 'POS_RETURN_ID_REUSED', 'returnId' => $id]);
        return $r;
    }

    /** @param WP_REST_Request $req */
    public static function rest_return($req)
    {
        [$d, $msg, $field] = self::clean_draft(TGS_POS_Local_Api::body($req));
        if (!$d) return TGS_POS_Local_Api::fail('VALIDATION_ERROR', $msg, 400, ['field' => $field]);
        TGS_POS_Local_Api::ensure_schema();
        $row = self::order_row($d['orderId']);
        if (!$row) return self::not_local($d['orderId']);
        $hash = hash('sha256', (string) wp_json_encode($d));
        $lock = 'tgs_pos_ret_' . get_current_blog_id() . '_' . md5($row['order_id']);
        if (!self::lock($lock)) return TGS_POS_Local_Api::fail('IN_PROGRESS', 'Đơn đang có phiếu trả khác — thử lại sau giây lát.', 409);
        try {
            $old = self::replay_return($d['id'], $hash);
            if ($old instanceof WP_REST_Response) return $old;
            if ($old) {
                if ($old['exchange_order_id'] !== '') return TGS_POS_Local_Api::fail('CONFLICT', 'Phiếu ' . $d['id'] . ' là phiếu trả của đổi hàng.', 409, ['reason' => 'POS_RETURN_ID_REUSED']);
                return TGS_POS_Local_Api::ok(json_decode((string) $old['response'], true), 200, ['Idempotent-Replayed' => 'true']);
            }
            $p = self::prepare($d, $row, false);
            if ($p instanceof WP_REST_Response) return $p;
            $method = self::method_of($d['refundMethod']);
            $today = TGS_POS_Local_Api::today();
            $code = self::issue_code(TGS_POS_Local_Api::branch_code());
            $doc = self::ledger_doc($row, $p['res'], $d, $code, false, $method);
            if (is_wp_error($doc)) return TGS_POS_Local_Api::fail($doc->get_error_code(), $doc->get_error_message(), (int) ($doc->get_error_data()['status'] ?? 409));
            $snap = self::snapshot($row, $p['res'], $d, $code, $today, $p['approval']);
            $pack = ['d' => $d, 'row' => $row, 'res' => $p['res'], 'approval' => $p['approval'], 'code' => $code, 'hash' => $hash, 'today' => $today,
                'shift_id' => self::shift_id($today), 'method' => $method, 'response' => $snap];
            $doc['on_write'] = static function ($result) use ($pack) { return self::write_rows($pack, $result); };
            $r = TGS_POS_Ledger_Mirror::apply($doc);
            if (is_wp_error($r)) {
                $data = $r->get_error_data();
                return TGS_POS_Local_Api::fail($r->get_error_code(), $r->get_error_message(), is_array($data) && isset($data['status']) ? (int) $data['status'] : 500);
            }
            if (!empty($r['skipped'])) return TGS_POS_Local_Api::fail('POS_RETURN_CONFLICT', 'Id phiếu trả đã có chứng từ khác ở sổ — cần đối chiếu.', 409);
            do_action('tgs_pos_local_return_created', $snap, $r['ledger_ids']);
            return TGS_POS_Local_Api::ok($snap, 201);
        } finally {
            self::unlock($lock);
        }
    }

    /* ------------------------------------------------------------------ */
    /* Đổi hàng                                                            */
    /* ------------------------------------------------------------------ */

    /** @param WP_REST_Request $req */
    public static function rest_exchange($req)
    {
        $b = TGS_POS_Local_Api::body($req);
        if (!$b) return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Thân không phải JSON.', 400);
        [$d, $msg, $field] = self::clean_draft($b['return'] ?? null);
        if (!$d) return TGS_POS_Local_Api::fail('VALIDATION_ERROR', $msg, 400, ['field' => 'return.' . $field]);
        $draft = is_array($b['order'] ?? null) ? $b['order'] : null;
        if (!$draft || !preg_match('/^[0-9a-f-]{8,64}$/i', (string) ($draft['id'] ?? ''))) return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Thiếu đơn mới của đổi hàng.', 400, ['field' => 'order']);
        TGS_POS_Local_Api::ensure_schema();
        $row = self::order_row($d['orderId']);
        if (!$row) return self::not_local($d['orderId']);
        // Kế toán: đơn có MST chặn trước mọi kiểm khác; khách đơn mới = khách đơn gốc (đối trừ cùng đối tượng công nợ).
        $tax = trim((string) ($row['order']['invoiceBuyer']['taxCode'] ?? ''));
        if ($tax !== '') return TGS_POS_Local_Api::fail('CONFLICT', 'Đơn đã xuất hoá đơn cho MST ' . $tax . ' — máy bán không trả / đổi; kế toán lập phiếu trả BH11 kèm hoá đơn điều chỉnh', 409, ['reason' => 'POS_RETURN_TAX_INVOICE', 'taxCode' => $tax]);
        $orig = (string) ($row['order']['customer']['id'] ?? '');
        $c = (array) ($draft['customer'] ?? []);
        $new = !empty($c['partnerId']) ? (string) $c['partnerId'] : (!empty($c['phone']) ? (class_exists('TGS_POS_Doc_Lap_Rest') ? TGS_POS_Doc_Lap_Rest::normalize_phone((string) $c['phone']) : preg_replace('/\D+/', '', (string) $c['phone'])) : '');
        if ($orig !== $new) return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Đổi hàng: khách của đơn mới phải là khách của đơn gốc', 422, ['reason' => 'POS_EXCHANGE_CUSTOMER', 'expected' => $orig !== '' ? $orig : 'khách lẻ']);
        $hash = hash('sha256', (string) wp_json_encode($d));
        $lock = 'tgs_pos_ret_' . get_current_blog_id() . '_' . md5($row['order_id']);
        if (!self::lock($lock)) return TGS_POS_Local_Api::fail('IN_PROGRESS', 'Đơn đang có phiếu trả khác — thử lại sau giây lát.', 409);
        try {
            $old = self::replay_return($d['id'], $hash);
            if ($old instanceof WP_REST_Response) return $old;
            if ($old) {
                if ($old['exchange_order_id'] !== (string) $draft['id']) return TGS_POS_Local_Api::fail('CONFLICT', 'Phiếu trả ' . $d['id'] . ' đã dùng cho việc khác.', 409, ['reason' => 'POS_RETURN_ID_REUSED']);
                $o = self::order_row((string) $draft['id']);
                $order_res = $o ? json_decode((string) $o['response'], true) : null;
                return TGS_POS_Local_Api::ok(['return' => json_decode((string) $old['response'], true), 'order' => $order_res], 200, ['Idempotent-Replayed' => 'true']);
            }
            $p = self::prepare($d, $row, true);
            if ($p instanceof WP_REST_Response) return $p;
            $today = TGS_POS_Local_Api::today();
            $code = self::issue_code(TGS_POS_Local_Api::branch_code());
            $method = self::method_of($d['refundMethod']);
            $doc = self::ledger_doc($row, $p['res'], $d, $code, true, $method);
            if (is_wp_error($doc)) return TGS_POS_Local_Api::fail($doc->get_error_code(), $doc->get_error_message(), (int) ($doc->get_error_data()['status'] ?? 409));
            $snap = self::snapshot($row, $p['res'], $d, $code, $today, $p['approval'], (string) $draft['id']);
            $pack = ['d' => $d, 'row' => $row, 'res' => $p['res'], 'approval' => $p['approval'], 'code' => $code, 'hash' => $hash, 'today' => $today,
                'shift_id' => self::shift_id($today), 'method' => $method, 'response' => $snap];
            $exchange = [
                'credit' => (int) $p['res']['refundTotal'],
                'offset' => self::OFFSET,
                'returnId' => $d['id'],
                'return' => self::core_draft($d, $row['order_id']),
                'snapshot' => $snap,
                'late' => (bool) $p['res']['late'],
                'localApproval' => $p['approval'] ? self::to_approval($p['approval']) : null,
                'write' => static function ($result) use ($doc, $pack, $draft) {
                    $r = TGS_POS_Ledger_Mirror::apply_nested($doc);
                    if (is_wp_error($r)) return $r;
                    return self::write_rows($pack, $r, (string) $draft['id']);
                },
            ];
            return TGS_POS_Local_Orders::create_exchange($draft, TGS_POS_Local_Api::device_id($req, $draft), substr(trim((string) $req->get_header('idempotency_key')), 0, 100), $exchange);
        } finally {
            self::unlock($lock);
        }
    }

    /* ------------------------------------------------------------------ */
    /* Trang duyệt ở shop                                                  */
    /* ------------------------------------------------------------------ */

    /** Mở trang "Duyệt trả / đổi" cho người được duyệt ở shop nguồn local (cùng điều kiện hiện menu). */
    public static function open_admin_page($pages, $user_id)
    {
        $pages = (array) $pages;
        if (TGS_POS_Local_Api::is_local() && class_exists('TGS_POS_Local_Return_Approvers') && TGS_POS_Local_Return_Approvers::allowed((int) $user_id)) {
            $pages[] = self::PAGE;
        }
        return $pages;
    }

    public static function admin_menu()
    {
        if (!TGS_POS_Local_Api::is_local() || !class_exists('TGS_POS_Local_Return_Approvers') || !TGS_POS_Local_Return_Approvers::allowed(get_current_user_id())) return;
        add_menu_page('Duyệt trả / đổi', 'Duyệt trả / đổi', 'read', self::PAGE, [__CLASS__, 'render_page'], 'dashicons-yes-alt', 58);
    }

    /** Trang "Duyệt trả / đổi" (shop nguồn local): yêu cầu chờ duyệt + gần đây; duyệt / từ chối kèm lý do. */
    public static function render_page()
    {
        if (!class_exists('TGS_POS_Local_Return_Approvers') || !TGS_POS_Local_Return_Approvers::allowed(get_current_user_id())) {
            echo '<div class="wrap"><p>Bạn chưa được giao duyệt trả / đổi ở cửa hàng này.</p></div>';
            return;
        }
        $items = [];
        if (TGS_POS_Local_Api::has_table('return_approvals')) {
            global $wpdb;
            $items = array_map([__CLASS__, 'to_approval'], (array) $wpdb->get_results('SELECT * FROM ' . TGS_POS_Local_Api::table('return_approvals') . " ORDER BY (status = 'pending') DESC, requested_at DESC LIMIT 50", ARRAY_A));
        }
        $msg = isset($_GET['tgs_done']) ? sanitize_key(wp_unslash($_GET['tgs_done'])) : '';
        $err = isset($_GET['tgs_err']) ? sanitize_text_field(wp_unslash($_GET['tgs_err'])) : '';
        $me = (int) get_current_user_id();
        ?>
<div class="wrap">
<h1>Duyệt trả / đổi quá hạn (cửa hàng bán độc lập)</h1>
<p>Yêu cầu trả quá hạn thu ngân gửi từ máy bán khi cửa hàng ghi đơn ở website. Duyệt xong thu ngân lập phiếu đúng các dòng đã duyệt, một lần.
   Người gửi không tự duyệt yêu cầu của mình. Khi gửi bù sang kế toán, phiếu trả quá hạn còn chờ kế toán duyệt lại theo luật kế toán.</p>
<?php if ($msg === 'approve' || $msg === 'reject') : ?><div class="notice notice-success"><p><?php echo $msg === 'approve' ? 'Đã duyệt.' : 'Đã từ chối.'; ?></p></div><?php endif; ?>
<?php if ($err !== '') : ?><div class="notice notice-error"><p><?php echo esc_html($err); ?></p></div><?php endif; ?>
<table class="widefat striped">
<thead><tr><th>Đơn</th><th>Khách</th><th>Hàng trả</th><th>Tiền hoàn</th><th>Lý do</th><th>Người gửi</th><th>Trạng thái</th><th></th></tr></thead>
<tbody>
<?php if (!$items) : ?><tr><td colspan="8">Chưa có yêu cầu nào.</td></tr><?php endif; ?>
<?php foreach ($items as $a) : ?>
<tr>
  <td><?php echo esc_html($a['orderCode'] . ' (' . $a['orderDate'] . ', hạn ' . $a['deadline'] . ')'); ?></td>
  <td><?php echo esc_html((string) ($a['customer']['name'] ?? '')); ?></td>
  <td><?php echo esc_html(implode('; ', array_map(static function ($l) { return $l['name'] . ' × ' . $l['qty'] . ' ' . $l['unitName'] . ($l['condition'] === 'bad' ? ' (lỗi)' : ''); }, (array) $a['lines']))); ?></td>
  <td><?php echo esc_html(number_format((float) $a['refundTotal'], 0, ',', '.')); ?></td>
  <td><?php echo esc_html($a['reason']); ?></td>
  <td><?php echo esc_html($a['requestedByName']); ?></td>
  <td><?php echo esc_html($a['statusText'] . ($a['rejectReason'] !== '' ? ': ' . $a['rejectReason'] : '') . ($a['decidedByName'] !== '' ? ' — ' . $a['decidedByName'] : '')); ?></td>
  <td>
  <?php if ($a['status'] === 'pending' && $a['requestedBy'] !== 'user:' . $me) : ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:flex;gap:4px">
      <input type="hidden" name="action" value="<?php echo esc_attr(self::DECIDE); ?>">
      <input type="hidden" name="id" value="<?php echo esc_attr($a['id']); ?>">
      <?php wp_nonce_field(self::DECIDE . '_' . $a['id']); ?>
      <input type="text" name="note" placeholder="Ghi chú / lý do từ chối" maxlength="500">
      <button class="button button-primary" name="decision" value="approve">Duyệt</button>
      <button class="button" name="decision" value="reject">Từ chối</button>
    </form>
  <?php elseif ($a['status'] === 'pending') : ?>
    <em>Yêu cầu của bạn — nhờ người khác duyệt</em>
  <?php endif; ?>
  </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
        <?php
    }

    /** admin-post: duyệt / từ chối một yêu cầu (nonce theo yêu cầu). */
    public static function handle_decide()
    {
        if (!is_user_logged_in()) wp_die('Chưa đăng nhập.', 403);
        $id = isset($_POST['id']) ? sanitize_text_field(wp_unslash($_POST['id'])) : '';
        check_admin_referer(self::DECIDE . '_' . $id);
        $decision = isset($_POST['decision']) ? sanitize_key(wp_unslash($_POST['decision'])) : '';
        $note = isset($_POST['note']) ? sanitize_text_field(wp_unslash($_POST['note'])) : '';
        $r = self::decide($id, $decision, $note, get_current_user_id());
        if (is_wp_error($r) && (int) ($r->get_error_data()['status'] ?? 0) === 403 && $r->get_error_code() === 'tgs_pos_return_approve_forbidden') wp_die(esc_html($r->get_error_message()), 403);
        $args = is_wp_error($r) ? ['tgs_err' => rawurlencode($r->get_error_message())] : ['tgs_done' => $decision];
        wp_safe_redirect(add_query_arg($args, admin_url('admin.php?page=' . self::PAGE)));
        exit;
    }
}

TGS_POS_Local_Returns::init();
