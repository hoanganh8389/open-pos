<?php
if (PHP_SAPI !== 'cli') exit;
// [2026-12-25 Võ Hoàng] G8 — kiểm hoàn / đổi hàng ghi gốc WP ở shop nguồn `local` theo luật kế toán chép sang (chốt anh Hoàng 25/12 ý 3) (đóng góp)
/**
 * Kiểm TGS_POS_Local_Returns trên WordPress multisite TẠM (site 2). Dữ liệu thử G5T / a5e…, dọn ở cuối.
 *
 *   POS_SECURITY_DISPOSABLE=1 php <WP>/wp-content/plugins/tgs_pos/tests/test-g8-hoan-doi-local.php
 *   G5_BRIDGE_OFF=1 / G5_TSM_OFF=1 → cầu nối / tsm TẮT.
 *
 * Kiểm: tra đơn theo mã (đơn không phải gốc WP → 404 để máy bán hỏi kế toán); còn trả được; phiếu trả tiền mặt (sổ loại 11 / dòng loại 3 /
 * phiếu chi loại 8, tồn cộng lại, hộp thư pos.return, ca trừ tiền mặt hoàn); gửi trùng; trả quá số; hàng lỗi → kho KTL; trả quá hạn →
 * yêu cầu → người được giao duyệt (không phải người gửi) → phiếu đúng nội dung đã duyệt, một lần; từ chối kèm lý do; đổi hàng (phiếu trả
 * đối trừ + đơn mới cùng giao dịch, hộp thư một dòng pos.exchange, đơn mới ≥ hàng trả, cùng khách); shop nguồn kế toán → 409.
 */
require __DIR__ . '/g5-test-lib.php';

$SITE = (int) (getenv('POS_SITE') ?: 2);
if (!is_multisite() || !get_site($SITE) || !class_exists('TGS_POS_Local_Returns')) {
    fwrite(STDERR, "Cần multisite có site $SITE và tgs_pos có G8 hoàn / đổi.\n");
    exit(2);
}
global $wpdb;
$staff = g5_user('g8r_staff2', [$SITE => 'tmd_pos_user']);
$boss = g5_user('g8r_boss2', [$SITE => 'editor']);
$boss2 = g5_user('g8r_boss3', [$SITE => 'editor']);
switch_to_blog($SITE);
$orig_mode = TGS_POS_Site::opt($SITE, 'tgs_pos_source_mode', null);
$orig_bt = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt'));
$orig_apr = get_site_option(TGS_POS_Local_Return_Approvers::OPTION, null);
$pm = $wpdb->base_prefix . 'tgs_acc_md_payment_method';
$sst = $wpdb->base_prefix . 'tgs_acc_md_sale_setting';
$had_pm = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $pm));
$had_sst = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $sst));
if ($had_pm) $wpdb->query("RENAME TABLE `{$pm}` TO `{$pm}_g8bak`");
if ($had_sst) $wpdb->query("RENAME TABLE `{$sst}` TO `{$sst}_g8bak`");
$wpdb->query("CREATE TABLE `{$pm}` (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, source_code VARCHAR(64) NOT NULL, name VARCHAR(191) NOT NULL DEFAULT '', is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NULL, is_deleted TINYINT(1) NOT NULL DEFAULT 0, PRIMARY KEY (id)) " . $wpdb->get_charset_collate());
foreach (['TM' => 'Tiền mặt', 'CK' => 'Chuyển khoản'] as $c => $n) $wpdb->insert($pm, ['source_code' => $c, 'name' => $n]);
$wpdb->query("CREATE TABLE `{$sst}` (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, source VARCHAR(16) NOT NULL DEFAULT 'ketoan', source_code VARCHAR(191) NOT NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1, content_hash CHAR(64) NOT NULL DEFAULT '', tenant_ref VARCHAR(64) NOT NULL DEFAULT '', scope_type VARCHAR(8) NOT NULL DEFAULT '',
    branch_code VARCHAR(32) NOT NULL DEFAULT '', setting_group VARCHAR(32) NOT NULL DEFAULT '', return_days INT NULL, return_cross_shop TINYINT(1) NULL, features TEXT NULL,
    sale_warehouse VARCHAR(32) NULL, gift_warehouse VARCHAR(32) NULL, gift_issue VARCHAR(255) NULL, bad_warehouse VARCHAR(32) NULL, bad_issue VARCHAR(255) NULL, payload LONGTEXT NULL, is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    deleted_at DATETIME NULL, created_at DATETIME NULL, updated_at DATETIME NULL, pulled_at DATETIME NULL, PRIMARY KEY (id), UNIQUE KEY source_code (source, source_code)) " . $wpdb->get_charset_collate());
// [2026-12-26 Võ Hoàng] Kho hàng lỗi KTL lấy từ kho cầu nối kéo ở /m/pos/gift-warehouse (cột bad_warehouse, open-ketoan-bridge #62) và phải là kho
// đang dùng của shop → bảng phân kho thử có kho bán KBG8 + KTLG8 (đổi tên bảng thật tạm rồi trả) (đóng góp)
$zt = $wpdb->prefix . 'local_warehouse_zone';
$had_zt = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $zt));
if ($had_zt) $wpdb->query("RENAME TABLE `{$zt}` TO `{$zt}_g8bak`");
$wpdb->query("CREATE TABLE `{$zt}` (id BIGINT NOT NULL AUTO_INCREMENT, zone_code VARCHAR(50) NOT NULL, zone_name VARCHAR(255) NULL, sort_order INT DEFAULT 0, is_deleted TINYINT DEFAULT 0,
    created_at DATETIME NULL, updated_at DATETIME NULL, deleted_at DATETIME NULL, user_id BIGINT NULL, PRIMARY KEY (id), UNIQUE KEY uq_zone_code (zone_code)) " . $wpdb->get_charset_collate());
foreach (['KBG8', 'KTLG8'] as $z) $wpdb->insert($zt, ['zone_code' => $z, 'zone_name' => 'Kho ' . $z, 'is_deleted' => 0]);
wp_clear_scheduled_hook(TGS_POS_Local_Outbox::HOOK);
g5_cleanup_shop();
check('có bảng giá mặc định', g5_seed_shop($SITE) > 0);
g5_mode($SITE, 'local');
$BR = TGS_POS_Local_Api::branch_code();
$wpdb->insert($sst, ['source_code' => 'G8RT|pos', 'tenant_ref' => 'G8RT', 'scope_type' => 'tenant', 'setting_group' => 'pos', 'return_days' => 3, 'return_cross_shop' => 1,
    'features' => wp_json_encode(['sellOnCredit' => false]), 'payload' => wp_json_encode(['values' => ['returnDays' => 3]])]);
$wpdb->insert($sst, ['source_code' => 'G8RT|gift:' . $BR, 'tenant_ref' => 'G8RT', 'scope_type' => 'branch', 'branch_code' => $BR, 'setting_group' => 'gift_warehouse',
    'sale_warehouse' => 'KBG8', 'gift_warehouse' => null, 'bad_warehouse' => 'KTLG8', 'payload' => wp_json_encode(['branch' => $BR, 'saleWarehouse' => 'KBG8', 'giftWarehouse' => null, 'badWarehouse' => 'KTLG8', 'badIssue' => null])]);
delete_site_option(TGS_POS_Local_Return_Approvers::OPTION);
wp_set_current_user($staff);
$O = TGS_POS_Local_Api::table('local_orders');
$R = TGS_POS_Local_Api::table('local_returns');
$T = TGS_POS_Local_Api::table('outbox');
$id = static function ($n) { return sprintf('a5e%05d-0000-4000-8000-000000000000', $n); };
$sell = static function ($n, array $over = []) use ($id) {
    [$st, $d] = g5_rest('POST', '/pos/orders', g5_draft($n, $over), ['X-Device-Id' => 'MAY-1', 'Idempotency-Key' => 'k-' . $n]);
    return $st === 201 ? $d['data']['order'] : ['_err' => [$st, $d]];
};
$ret = static function (array $body) { return g5_rest('POST', '/pos/returns', $body, ['X-Device-Id' => 'MAY-1', 'Idempotency-Key' => 'r-' . $body['id']]); };
$draft = static function ($rid, $oid, array $lines, $method = 'TM', array $over = []) use ($id) {
    return array_merge(['id' => $id($rid), 'orderId' => $oid, 'lines' => $lines, 'refundMethod' => $method, 'reason' => 'Khách đổi ý'], $over);
};
$stock = static function ($sku) use ($SITE) { foreach (TGS_POS_Doc_Lap_Rest::stock_rows([$sku], $SITE) as $s) return (float) $s['available']; return 0.0; };
$ledger = static function ($pg, $type) use ($wpdb) {
    return (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}local_ledger WHERE local_ledger_source_id = %s AND local_ledger_type = %d AND is_deleted = 0", 'pg:' . $pg, $type), ARRAY_A);
};
$items = static function ($lid) use ($wpdb) {
    return (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}local_ledger_item WHERE local_ledger_id = %d", (int) $lid), ARRAY_A);
};
$box = static function ($topic, $ref) use ($wpdb, $T) { return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$T} WHERE topic = %s AND ref_id = %s", $topic, $ref), ARRAY_A); };

try {
    /* ---------------- tra đơn, còn trả được ---------------- */
    $o1 = $sell(920);
    check('bán đơn gốc WP (2 SP1 + 1 SP2 = 238.000, tiền mặt)', !isset($o1['_err']) && $o1['total'] === 238000, $o1);
    [$st, $d] = g5_rest('GET', '/pos/orders/lookup', ['code' => strtolower((string) $o1['code'])]);
    check('tra đơn theo mã (không phân biệt hoa thường) → đơn gốc WP', $st === 200 && ($d['data']['id'] ?? '') === $id(920), "$st " . wp_json_encode($d));
    [$st, $d] = g5_rest('GET', '/pos/orders/lookup', ['code' => 'KHONG-CO-1']);
    check('mã không phải đơn gốc WP → 404 POS_LOCAL_ORDER_NOT_FOUND (máy bán hỏi kế toán)', $st === 404 && ($d['code'] ?? '') === 'POS_LOCAL_ORDER_NOT_FOUND', "$st " . wp_json_encode($d));
    [$st, $d] = g5_rest('GET', '/pos/orders/' . $id(920) . '/returnable');
    $rl = $d['data'] ?? [];
    check('còn trả được: 2 dòng, SL 2 / 1, trong hạn 3 ngày, kho hàng lỗi KTLG8, chưa có yêu cầu', $st === 200 && count($rl['lines'] ?? []) === 2 && ($rl['lines'][0]['returnableQty'] ?? 0) === 2
        && ($rl['lines'][1]['returnableQty'] ?? 0) === 1 && ($rl['late'] ?? true) === false && ($rl['days'] ?? 0) === 3 && ($rl['badWarehouse'] ?? '') === 'KTLG8' && ($rl['approvals'] ?? null) === [] && ($rl['blockers'] ?? null) === [],
        "$st " . wp_json_encode($rl));
    [$st, $d] = g5_rest('GET', '/pos/orders/a5e99999-0000-4000-8000-000000000000/returnable');
    check('còn trả được của đơn không có ở WP → 404 POS_LOCAL_ORDER_NOT_FOUND', $st === 404 && ($d['code'] ?? '') === 'POS_LOCAL_ORDER_NOT_FOUND', "$st");

    /* ---------------- phiếu trả tiền mặt ---------------- */
    $s1 = $stock('G5T-SP1');
    [$st, $d] = $ret($draft(930, $id(920), [['lineId' => 'l1', 'qty' => 1]]));
    $r1 = $d['data'] ?? [];
    check('trả 1 SP1 tiền mặt → 201, hoàn 108.000 (tỉ lệ tiền khách trả), mã {CN}.BW00001', $st === 201 && ($r1['refundTotal'] ?? 0) === 108000 && ($r1['code'] ?? '') === strtoupper($BR) . '.BW00001'
        && ($r1['lines'][0]['condition'] ?? '') === 'good', "$st " . wp_json_encode($d));
    $L11 = $ledger($id(930), 11);
    $I = $L11 ? $items($L11[0]['local_ledger_id']) : [];
    $L8 = $ledger($id(930), 8);
    $sale_id = (int) $wpdb->get_var($wpdb->prepare("SELECT ledger_sale_id FROM {$O} WHERE order_id = %s", $id(920)));
    check('sổ: phiếu hoàn loại 11 gắn phiếu bán gốc, 108.000; dòng loại 3 SL 1; phiếu chi loại 8 108.000', count($L11) === 1 && (int) $L11[0]['local_ledger_parent_id'] === $sale_id && (float) $L11[0]['local_ledger_total_amount'] === 108000.0
        && count($I) === 1 && (string) $I[0]['local_ledger_item_type'] === '3' && (float) $I[0]['quantity'] === 1.0 && count($L8) === 1 && (float) $L8[0]['local_ledger_total_amount'] === 108000.0, [$L11, $I, $L8]);
    check('dòng hoàn gắn dòng gốc (source_ledger_item_id) + thuế tách như kế toán (100.000 + 8.000)', $I && !empty(json_decode($I[0]['local_ledger_item_meta'], true)['source_ledger_item_id'])
        && (float) $I[0]['local_ledger_item_tax_amount'] === 8000.0, $I[0]['local_ledger_item_meta'] ?? '');
    check('tồn SP1 cộng lại 1', abs($stock('G5T-SP1') - $s1 - 1) < 1e-9, [$s1, $stock('G5T-SP1')]);
    $b = $box('pos.return', $id(930));
    $bp = $b ? json_decode($b['payload'], true) : [];
    check('hộp thư pos.return: nháp cho kế toán (kèm chi nhánh, không approvalId), trong hạn', $b && $b['status'] === 'pending' && ($bp['draft']['orderId'] ?? '') === $id(920) && ($bp['draft']['branchCode'] ?? '') === $BR
        && !isset($bp['draft']['approvalId']) && ($bp['late'] ?? true) === false, $bp);
    $rr = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$R} WHERE return_id = %s", $id(930)), ARRAY_A);
    check('dòng phiếu trả: tiền mặt hoàn 108.000, ca của đơn', $rr && (int) $rr['refund_cash'] === 108000 && $rr['shift_id'] === (string) $o1['shiftId'], $rr);
    [$st, $d, $h] = $ret($draft(930, $id(920), [['lineId' => 'l1', 'qty' => 1]]));
    check('gửi trùng cùng id cùng nội dung → 200 phản hồi cũ (Idempotent-Replayed), không thêm phiếu', $st === 200 && ($d['data']['code'] ?? '') === ($r1['code'] ?? '-') && ($h['Idempotent-Replayed'] ?? '') === 'true'
        && (int) $wpdb->get_var("SELECT COUNT(*) FROM {$R}") === 1, "$st");
    [$st, $d] = $ret($draft(930, $id(920), [['lineId' => 'l1', 'qty' => 0.5]]));
    check('cùng id khác nội dung → 409 POS_RETURN_ID_REUSED', $st === 409 && ($d['error']['details']['reason'] ?? '') === 'POS_RETURN_ID_REUSED', "$st " . wp_json_encode($d));
    [$st, $d] = $ret($draft(931, $id(920), [['lineId' => 'l1', 'qty' => 2]]));
    check('trả quá phần còn lại (còn 1) → 422 POS_RETURN_QTY', $st === 422 && ($d['error']['details']['reason'] ?? '') === 'POS_RETURN_QTY' && ($d['error']['details']['returnableQty'] ?? 0) === 1, "$st " . wp_json_encode($d));
    [$st, $d] = $ret($draft(931, $id(920), [['lineId' => 'l2', 'qty' => 1]], 'THE'));
    check('hoàn bằng hình thức không phải tiền mặt / chuyển khoản → 422 POS_REFUND_METHOD', $st === 422 && ($d['error']['details']['reason'] ?? '') === 'POS_REFUND_METHOD', "$st");
    [$st, $d] = $ret($draft(931, $id(920), [['lineId' => 'l2', 'qty' => 1, 'condition' => 'bad']], 'CK'));
    $I2 = ($l = $ledger($id(931), 11)) ? $items($l[0]['local_ledger_id']) : [];
    check('hàng lỗi SP2 hoàn chuyển khoản → 201, dòng về kho KTLG8; không tính tiền mặt hoàn', $st === 201 && ($d['data']['lines'][0]['warehouseCode'] ?? '') === 'KTLG8'
        && ($I2[0]['local_ledger_item_warehouse_zone'] ?? '') === 'KTLG8' && (int) $wpdb->get_var($wpdb->prepare("SELECT refund_cash FROM {$R} WHERE return_id = %s", $id(931))) === 0, "$st " . wp_json_encode($d));
    [$st, $d] = g5_rest('GET', '/pos/orders/' . $id(920) . '/returnable');
    check('còn trả được sau hai phiếu: SP1 còn 1, SP2 hết', ($d['data']['lines'][0]['returnableQty'] ?? -1) === 1 && ($d['data']['lines'][1]['returnableQty'] ?? -1) === 0, wp_json_encode($d['data']['lines'] ?? []));
    $sum = TGS_POS_Local_Shift::summary(['shift_id' => (string) $o1['shiftId'], 'opened_at' => gmdate('Y-m-d H:i:s'), 'cashier' => 'x', 'opening_cash' => 0]);
    check('ca: 2 phiếu trả, tiền mặt hoàn 108.000, tiền mặt phải có = 238.000 − 108.000', $sum['returnCount'] === 2 && $sum['cashRefunds'] === 108000 && $sum['expectedCash'] === 130000, $sum);

    /* ---------------- quá hạn: yêu cầu → duyệt ---------------- */
    $o2 = $sell(921);
    $old = gmdate('Y-m-d', strtotime(TGS_POS_Local_Api::today() . ' -10 days'));
    $wpdb->update($O, ['business_date' => $old], ['order_id' => $id(921)]);
    [$st, $d] = $ret($draft(932, $id(921), [['lineId' => 'l2', 'qty' => 1]]));
    check('đơn quá hạn (10 ngày > 3) → 422 POS_RETURN_EXPIRED, hạn cuối', $st === 422 && ($d['error']['details']['reason'] ?? '') === 'POS_RETURN_EXPIRED' && !empty($d['error']['details']['deadline']), "$st " . wp_json_encode($d));
    $areq = ['id' => $id(940), 'orderId' => $id(921), 'lines' => [['lineId' => 'l2', 'qty' => 1]], 'refundMethod' => 'TM', 'reason' => 'Hàng hỏng bao bì'];
    [$st, $d] = g5_rest('POST', '/pos/return-approvals', $areq);
    check('gửi yêu cầu trả quá hạn → 201 chờ duyệt, tiền hoàn 22.000', $st === 201 && ($d['data']['status'] ?? '') === 'pending' && ($d['data']['refundTotal'] ?? 0) === 22000 && ($d['data']['kind'] ?? '') === 'late', "$st " . wp_json_encode($d));
    [$st, $d] = g5_rest('POST', '/pos/return-approvals', $areq);
    check('gửi lại cùng yêu cầu → 200 yêu cầu cũ', $st === 200 && ($d['data']['id'] ?? '') === $id(940), "$st");
    [$st, $d] = g5_rest('POST', '/pos/return-approvals', ['id' => $id(941)] + $areq);
    check('yêu cầu thứ hai khi còn yêu cầu mở → 409 POS_RETURN_APPROVAL_STATE', $st === 409 && ($d['error']['details']['reason'] ?? '') === 'POS_RETURN_APPROVAL_STATE' && ($d['error']['details']['approvalId'] ?? '') === $id(940), "$st " . wp_json_encode($d));
    [$st, $d] = g5_rest('POST', '/pos/return-approvals', ['id' => $id(942), 'orderId' => $id(920), 'lines' => [['lineId' => 'l1', 'qty' => 1]], 'refundMethod' => 'TM', 'reason' => 'x']);
    check('đơn còn trong hạn → 409 not_late (lập phiếu luôn)', $st === 409 && ($d['error']['details']['status'] ?? '') === 'not_late', "$st " . wp_json_encode($d));
    [$st, $d] = $ret($draft(932, $id(921), [['lineId' => 'l2', 'qty' => 1]], 'TM', ['approvalId' => $id(940)]));
    check('lập phiếu khi yêu cầu chưa duyệt → 409 POS_RETURN_APPROVAL_STATE pending', $st === 409 && ($d['error']['details']['status'] ?? '') === 'pending', "$st " . wp_json_encode($d));
    $x = TGS_POS_Local_Returns::decide($id(940), 'approve', '', $boss);
    check('chưa gán vai trò duyệt → không ai duyệt được (kể cả editor)', is_wp_error($x) && $x->get_error_code() === 'tgs_pos_return_approve_forbidden', is_wp_error($x) ? $x->get_error_code() : $x);
    update_site_option(TGS_POS_Local_Return_Approvers::OPTION, ['editor']);
    $x = TGS_POS_Local_Returns::decide($id(940), 'approve', '', $staff);
    check('thu ngân (không có vai trò duyệt) → không duyệt được', is_wp_error($x) && $x->get_error_code() === 'tgs_pos_return_approve_forbidden');
    $x = TGS_POS_Local_Returns::decide($id(940), 'reject', '  ', $boss);
    check('từ chối thiếu lý do → lỗi', is_wp_error($x) && $x->get_error_code() === 'tgs_pos_return_reject_reason');
    $x = TGS_POS_Local_Returns::decide($id(940), 'approve', 'Đồng ý', $boss);
    check('người được giao duyệt → đã duyệt, tên người duyệt + ghi chú', !is_wp_error($x) && $x['status'] === 'approved' && $x['decisionNote'] === 'Đồng ý' && $x['decidedByName'] !== '', is_wp_error($x) ? $x->get_error_message() : $x);
    $x = TGS_POS_Local_Returns::decide($id(940), 'reject', 'đổi ý', $boss2);
    check('duyệt lại yêu cầu đã duyệt → POS_RETURN_APPROVAL_STATE', is_wp_error($x) && $x->get_error_code() === 'POS_RETURN_APPROVAL_STATE');
    [$st, $d] = $ret($draft(932, $id(921), [['lineId' => 'l2', 'qty' => 1], ['lineId' => 'l1', 'qty' => 1]], 'TM', ['approvalId' => $id(940)]));
    check('phiếu khác dòng so với yêu cầu đã duyệt → 422 POS_RETURN_APPROVAL_MISMATCH', $st === 422 && ($d['error']['details']['reason'] ?? '') === 'POS_RETURN_APPROVAL_MISMATCH', "$st " . wp_json_encode($d));
    [$st, $d] = $ret($draft(933, $id(921), [['lineId' => 'l2', 'qty' => 1]], 'TM', ['approvalId' => $id(940)]));
    check('phiếu đúng yêu cầu đã duyệt → 201, kèm người duyệt', $st === 201 && ($d['data']['approval']['id'] ?? '') === $id(940) && ($d['data']['approval']['note'] ?? '') === 'Đồng ý', "$st " . wp_json_encode($d));
    $b = $box('pos.return', $id(933));
    $bp = $b ? json_decode($b['payload'], true) : [];
    check('yêu cầu thành "đã dùng"; hộp thư: quá hạn, kèm yêu cầu WP, nháp KHÔNG kèm approvalId WP', ($wpdb->get_var($wpdb->prepare('SELECT status FROM ' . TGS_POS_Local_Api::table('return_approvals') . ' WHERE approval_id = %s', $id(940))) === 'used')
        && ($bp['late'] ?? false) === true && ($bp['localApproval']['id'] ?? '') === $id(940) && !isset($bp['draft']['approvalId']), $bp);
    [$st, $d] = g5_rest('POST', '/pos/return-approvals', ['id' => $id(943), 'orderId' => $id(921), 'lines' => [['lineId' => 'l1', 'qty' => 1]], 'refundMethod' => 'TM', 'reason' => 'Lần hai']);
    $x = TGS_POS_Local_Returns::decide($id(943), 'approve', '', $staff);
    check('người gửi không tự duyệt (dù sau này có vai trò) — thu ngân không vai trò bị chặn trước', is_wp_error($x));
    wp_set_current_user($boss);
    [$st2, $d2] = g5_rest('POST', '/pos/return-approvals', ['id' => $id(944), 'orderId' => $id(921), 'lines' => [['lineId' => 'l1', 'qty' => 2]], 'refundMethod' => 'TM', 'reason' => 'x']);
    wp_set_current_user($staff);
    $x = TGS_POS_Local_Returns::decide($id(943), 'reject', 'Không đủ chứng từ', $boss);
    check('từ chối kèm lý do', !is_wp_error($x) && $x['status'] === 'rejected' && $x['rejectReason'] === 'Không đủ chứng từ', is_wp_error($x) ? $x->get_error_message() : $x);
    [$st, $d] = g5_rest('GET', '/pos/orders/' . $id(921) . '/returnable');
    check('còn trả được: quá hạn, yêu cầu mới nhất bị từ chối kèm lý do', ($d['data']['late'] ?? false) === true && ($d['data']['approvals'][0]['status'] ?? '') === 'rejected'
        && ($d['data']['approvals'][0]['rejectReason'] ?? '') === 'Không đủ chứng từ', wp_json_encode($d['data']['approvals'] ?? []));
    [$st2, $d2] = g5_rest('POST', '/pos/return-approvals', ['id' => $id(945), 'orderId' => $id(921), 'lines' => [['lineId' => 'l1', 'qty' => 1]], 'refundMethod' => 'TM', 'reason' => 'Lần ba'], [], true);
    wp_set_current_user($boss);
    [$st3, $d3] = g5_rest('POST', '/pos/return-approvals', ['id' => $id(946), 'orderId' => $id(921), 'lines' => [['lineId' => 'l1', 'qty' => 1]], 'refundMethod' => 'TM', 'reason' => 'x']);
    wp_set_current_user($staff);
    $x = TGS_POS_Local_Returns::decide($id(945), 'approve', '', $boss2);
    check('duyệt bởi người được giao khác (boss2) → được', !is_wp_error($x) && $x['status'] === 'approved', is_wp_error($x) ? $x->get_error_message() : $x);
    // Người gửi là người có vai trò duyệt: không tự duyệt được.
    $wpdb->update(TGS_POS_Local_Api::table('return_approvals'), ['status' => 'rejected'], ['approval_id' => $id(945)]);
    wp_set_current_user($boss);
    [$st, $d] = g5_rest('POST', '/pos/return-approvals', ['id' => $id(947), 'orderId' => $id(921), 'lines' => [['lineId' => 'l1', 'qty' => 1]], 'refundMethod' => 'TM', 'reason' => 'Boss gửi']);
    wp_set_current_user($staff);
    $x = TGS_POS_Local_Returns::decide($id(947), 'approve', '', $boss);
    check('người có vai trò duyệt tự gửi → không tự duyệt được (tgs_pos_return_approve_self)', $st === 201 && is_wp_error($x) && $x->get_error_code() === 'tgs_pos_return_approve_self', "$st " . (is_wp_error($x) ? $x->get_error_code() : ''));

    /* ---------------- đổi hàng ---------------- */
    $o3 = $sell(922);
    $s1 = $stock('G5T-SP1');
    $s2 = $stock('G5T-SP2');
    $newd = static function ($n, array $payment, array $lines = null, array $customer = ['retail' => true]) use ($id) {
        $lines = $lines ?: [['lineId' => 'n1', 'productId' => 'G5T-SP1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => 1, 'clientUnitPrice' => 108000]];
        $total = 0;
        foreach ($lines as $l) $total += $l['unitQty'] * $l['clientUnitPrice'];
        return g5_draft($n, ['customer' => $customer, 'payment' => $payment, 'lines' => $lines, 'clientTotal' => $total]);
    };
    $xch = static function ($rid, $n, array $payment, array $lines = null, array $customer = ['retail' => true], $method = 'doi_tru') use ($id, $draft, $newd) {
        return g5_rest('POST', '/pos/exchanges', ['id' => $id($rid), 'return' => $draft($rid, $id(922), [['lineId' => 'l2', 'qty' => 1]], $method), 'order' => $newd($n, $payment, $lines, $customer)], ['X-Device-Id' => 'MAY-1', 'Idempotency-Key' => 'x-' . $rid]);
    };
    [$st, $d] = $xch(950, 960, ['mode' => 'split', 'parts' => [['method' => 'doi_tru', 'amount' => 22000], ['method' => 'TM', 'amount' => 0]]], [['lineId' => 'n1', 'productId' => 'G5T-SP2', 'sku' => 'G5T-SP2', 'unitName' => 'Gói', 'unitQty' => 1, 'clientUnitPrice' => 22000]], ['phone' => '0912000999', 'name' => 'Khác']);
    check('đổi hàng: khách đơn mới khác khách đơn gốc → 422 POS_EXCHANGE_CUSTOMER', $st === 422 && ($d['error']['details']['reason'] ?? '') === 'POS_EXCHANGE_CUSTOMER', "$st " . wp_json_encode($d));
    [$st, $d] = $xch(950, 960, ['mode' => 'split', 'parts' => [['method' => 'doi_tru', 'amount' => 22000], ['method' => 'TM', 'amount' => 86000]]], null, ['retail' => true], 'TM');
    check('đổi hàng: phiếu trả không đối trừ (TM) → 422 POS_REFUND_METHOD', $st === 422 && ($d['error']['details']['reason'] ?? '') === 'POS_REFUND_METHOD', "$st " . wp_json_encode($d));
    [$st, $d] = $xch(950, 960, ['mode' => 'split', 'parts' => [['method' => 'doi_tru', 'amount' => 20000], ['method' => 'TM', 'amount' => 88000]]]);
    check('đổi hàng: phần đối trừ khác tiền hàng trả → 422 POS_EXCHANGE_OFFSET, không ghi gì', $st === 422 && ($d['error']['details']['reason'] ?? '') === 'POS_EXCHANGE_OFFSET'
        && !$wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$R} WHERE return_id = %s", $id(950))) && !$wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$O} WHERE order_id = %s", $id(960))), "$st " . wp_json_encode($d));
    [$st, $d] = $xch(950, 960, ['mode' => 'split', 'parts' => [['method' => 'doi_tru', 'amount' => 22000]]], [['lineId' => 'n1', 'productId' => 'G5T-SP2', 'sku' => 'G5T-SP2', 'unitName' => 'Gói', 'unitQty' => 1, 'clientUnitPrice' => 22000]]);
    check('đổi hàng ngang giá (đơn mới = hàng trả) → 201', $st === 201, "$st " . wp_json_encode($d));
    [$st, $d] = g5_rest('POST', '/pos/exchanges', ['id' => $id(951), 'return' => $draft(951, $id(922), [['lineId' => 'l1', 'qty' => 2]], 'doi_tru'),
        'order' => $newd(961, ['mode' => 'split', 'parts' => [['method' => 'doi_tru', 'amount' => 216000]]], [['lineId' => 'n1', 'productId' => 'G5T-SP2', 'sku' => 'G5T-SP2', 'unitName' => 'Gói', 'unitQty' => 1, 'clientUnitPrice' => 22000]])]);
    check('đổi hàng: đơn mới thấp hơn hàng trả → 422 (POS_EXCHANGE_LESS hoặc lệch tiền), không ghi', $st === 422 && !$wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$R} WHERE return_id = %s", $id(951))), "$st " . wp_json_encode($d));
    $o3b = $sell(923);
    $s1 = $stock('G5T-SP1');
    $s2 = $stock('G5T-SP2');
    $ex = ['id' => $id(952), 'return' => array_merge($draft(952, $id(923), [['lineId' => 'l2', 'qty' => 1]], 'doi_tru')),
        'order' => $newd(962, ['mode' => 'split', 'parts' => [['method' => 'doi_tru', 'amount' => 22000], ['method' => 'TM', 'amount' => 86000]]])];
    [$st, $d] = g5_rest('POST', '/pos/exchanges', $ex, ['X-Device-Id' => 'MAY-1', 'Idempotency-Key' => 'x-952']);
    $xr = $d['data']['return'] ?? [];
    $xo = $d['data']['order']['order'] ?? [];
    check('đổi SP2 (22.000) lấy SP1 (108.000), khách trả thêm 86.000 → 201 { return, order }', $st === 201 && ($xr['refundTotal'] ?? 0) === 22000 && ($xr['exchangeOrderId'] ?? '') === $id(962)
        && ($xo['status'] ?? '') === 'completed' && ($xo['total'] ?? 0) === 108000, "$st " . wp_json_encode($d));
    $orow = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$O} WHERE order_id = %s", $id(962)), ARRAY_A);
    check('đơn mới: tiền mặt 86.000, đối trừ 22.000 (không phải tiền thu)', $orow && (int) $orow['cash_in'] === 86000 && (int) $orow['offset_in'] === 22000 && json_decode($orow['payments'], true) === ['TM' => 86000], $orow);
    check('hộp thư: MỘT dòng pos.exchange (đơn mới + phiếu trả), không pos.order / pos.return riêng', ($bx = $box('pos.exchange', $id(962))) && !$box('pos.order', $id(962)) && !$box('pos.return', $id(952))
        && (json_decode($bx['payload'], true)['return']['id'] ?? '') === $id(952) && (json_decode($bx['payload'], true)['draft']['id'] ?? '') === $id(962), $bx ?? null);
    $L8x = $ledger($id(952), 8);
    check('sổ: phiếu hoàn loại 11 của đổi hàng, không phiếu chi; tồn SP2 +1, SP1 −1', count($ledger($id(952), 11)) === 1 && !$L8x && abs($stock('G5T-SP2') - $s2 - 1) < 1e-9 && abs($s1 - $stock('G5T-SP1') - 1) < 1e-9,
        [$L8x, $s1, $stock('G5T-SP1'), $s2, $stock('G5T-SP2')]);
    [$st, $d, $h] = g5_rest('POST', '/pos/exchanges', $ex, ['X-Device-Id' => 'MAY-1', 'Idempotency-Key' => 'x-952']);
    check('gửi lại đổi hàng → 200 phản hồi cũ, không ghi thêm', $st === 200 && ($d['data']['return']['code'] ?? '') === ($xr['code'] ?? '-') && ($d['data']['order']['order']['id'] ?? '') === $id(962)
        && (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$T} WHERE topic = 'pos.exchange' AND ref_id = %s", $id(962))) === 1, "$st");
    $sum = TGS_POS_Local_Shift::summary(['shift_id' => (string) $o1['shiftId'], 'opened_at' => gmdate('Y-m-d H:i:s'), 'cashier' => 'x', 'opening_cash' => 0]);
    check('ca: phần đối trừ không thành nợ (debtSales 0), phiếu trả của đổi hàng không trừ tiền mặt', $sum['debtSales'] === 0 && $sum['cashRefunds'] === 108000 + 22000, $sum);
    $rec = TGS_POS_Local_Reconcile::check(TGS_POS_Local_Api::today());
    $miss = array_column((array) ($rec['issues']['missing_outbox'] ?? []), 'orderId');
    check('đối soát: đơn mới của đổi hàng không bị báo thiếu hộp thư', !in_array($id(962), $miss, true), $miss);

    /* ---------------- shop nguồn kế toán ---------------- */
    g5_mode($SITE, 'ketoan');
    [$st, $d] = $ret($draft(934, $id(920), [['lineId' => 'l1', 'qty' => 1]]));
    check('shop nguồn kế toán → 409 POS_SOURCE_KETOAN (không ghi gốc WP)', $st === 409 && ($d['code'] ?? '') === 'POS_SOURCE_KETOAN', "$st " . wp_json_encode($d));
    g5_mode($SITE, 'local');
    [$st] = g5_rest('POST', '/pos/returns', $draft(935, $id(920), [['lineId' => 'l1', 'qty' => 1]]), [], false);
    check('thiếu nonce → 403', $st === 403, "$st");
} finally {
    g5_cleanup_shop();
    $wpdb->query("DROP TABLE IF EXISTS `{$pm}`");
    $wpdb->query("DROP TABLE IF EXISTS `{$sst}`");
    if ($had_pm) $wpdb->query("RENAME TABLE `{$pm}_g8bak` TO `{$pm}`");
    if ($had_sst) $wpdb->query("RENAME TABLE `{$sst}_g8bak` TO `{$sst}`");
    $wpdb->query("DROP TABLE IF EXISTS `{$zt}`");
    if ($had_zt) $wpdb->query("RENAME TABLE `{$zt}_g8bak` TO `{$zt}`");
    if ($orig_bt === null) $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt'));
    else { $wpdb->update($wpdb->options, ['option_value' => $orig_bt], ['option_name' => 'tgs_pos_sale_seq_bt']); wp_cache_delete('tgs_pos_sale_seq_bt', 'options'); }
    if ($orig_apr === null) delete_site_option(TGS_POS_Local_Return_Approvers::OPTION); else update_site_option(TGS_POS_Local_Return_Approvers::OPTION, $orig_apr);
    wp_clear_scheduled_hook(TGS_POS_Local_Outbox::HOOK);
    if ($orig_mode === null) g5_mode($SITE, null); else g5_mode($SITE, $orig_mode);
    restore_current_blog();
}
g5_done();
