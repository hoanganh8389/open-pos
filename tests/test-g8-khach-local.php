<?php
if (PHP_SAPI !== 'cli') exit;
// [2026-12-25 Võ Hoàng] G8 — kiểm khách ở shop nguồn `local`: tạo / sửa ở WP trước, hộp thư pos.customer, bản sửa sau thắng theo trường (đóng góp)
/**
 * Kiểm TGS_POS_Local_Customers trên WordPress multisite TẠM (site 2 = shop thử). SĐT thử 091200800x, dọn ở cuối.
 *
 *   POS_SECURITY_DISPOSABLE=1 php <WP>/wp-content/plugins/tgs_pos/tests/test-g8-khach-local.php
 *   G5_BRIDGE_OFF=1 / G5_TSM_OFF=1 → cầu nối / tsm TẮT (P-0: vẫn tạo, sửa, tra khách).
 *
 * Kiểm: hàm thuần (diff, gộp trường); shop ketoan đi đường cũ (không ghi sổ shop, không hộp thư); shop local tạo khách mới (mã = SĐT, sổ
 * shop, hộp thư pos.customer, nhật ký), trùng SĐT ở sổ shop → trả khách cũ không tạo dòng mới, khách cũ chưa từng gửi → xếp hộp thư;
 * trùng danh bạ mạng → lấy theo danh bạ; kiểm đầu vào; tra / kiểm khách (lookup, check) như kế toán; sửa: công tắc BH17 đã kéo (chưa kéo =
 * tắt), ô trống giữ cũ, gộp vào dòng chờ (base giữ bản đầu), dòng đã gửi → dòng mới SĐT#2; hàng rào ghi không chặn; biên nhận có xung
 * đột → nhật ký conflict, mã kế toán khác SĐT → đổi mã ở sổ shop; bộ lọc bản sao kế toán (trường WP còn chờ / sửa sau → giữ WP, còn lại
 * nhận kế toán, ô trống không xoá); hộp thư đọc lại thân sau khi nhận việc; chạy hộp thư với đường gửi giả → sent; quyền.
 */
require __DIR__ . '/g5-test-lib.php';

$SITE = (int) (getenv('POS_SITE') ?: 2);
if (!is_multisite() || !get_site($SITE) || !class_exists('TGS_POS_Local_Customers')) {
    fwrite(STDERR, "Cần multisite có site $SITE và lớp TGS_POS_Local_Customers.\n");
    exit(2);
}
$C = 'TGS_POS_Local_Customers';
$A = 'TGS_POS_Local_Api';
$O = 'TGS_POS_Local_Outbox';
echo 'cầu nối: ' . (class_exists('TGS_Acc_Source') ? 'bật' : 'tắt') . ' · tsm: ' . (class_exists('TGS_Shop_Management') || defined('TGS_SHOP_MANAGEMENT_VERSION') ? 'bật' : 'tắt') . "\n";

/* ---------------- hàm thuần ---------------- */
$d = $C::diff(['name' => 'An', 'address' => 'HN', 'taxCode' => '', 'email' => ''], ['name' => 'An B', 'address' => '', 'taxCode' => '0101234567', 'email' => '']);
check('diff: trường đổi + trường mới; ô trống = giữ cũ', $d === ['name' => ['old' => 'An', 'new' => 'An B'], 'taxCode' => ['old' => '', 'new' => '0101234567']], $d);
check('diff: không đổi → rỗng', $C::diff(['name' => 'An'], ['name' => ' An ']) === []);
$m = $C::merge_fields([], ['name' => ['old' => 'An', 'new' => 'B']], 'T1');
$m = $C::merge_fields($m, ['name' => ['old' => 'B', 'new' => 'C'], 'email' => ['old' => '', 'new' => 'a@b.vn']], 'T2');
check('gộp trường: giá trị + giờ bản mới, base giữ bản đầu', $m === ['name' => ['value' => 'C', 'base' => 'An', 'editedAt' => 'T2'], 'email' => ['value' => 'a@b.vn', 'base' => '', 'editedAt' => 'T2']], $m);

/* ---------------- dữ liệu ---------------- */
global $wpdb;
$staff = g5_user('g8_staff2', [$SITE => 'tmd_pos_user']);
$other = g5_user('g8_other3', [3 => 'tmd_pos_user']);
switch_to_blog($SITE);
$orig_mode = TGS_POS_Site::opt($SITE, 'tgs_pos_source_mode', null);
$P = $wpdb->prefix . 'local_ledger_person';
$PH = ['0912008001', '0912008002', '0912008003', '0912008004', '0912008005'];
$in = "'" . implode("','", $PH) . "'";
$dir = $wpdb->base_prefix . 'global_customer_directory';
$has_dir = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $dir)) === $dir;
$cleanup = static function () use ($wpdb, $P, $in, $dir, $has_dir, $C) {
    $fence = remove_filter('query', ['TGS_POS_Write_Fence', 'on_query'], 5);
    $wpdb->query("DELETE FROM {$P} WHERE local_ledger_person_phone IN ({$in})");
    if ($has_dir) $wpdb->query("DELETE FROM {$dir} WHERE customer_phone IN ({$in})");
    $wpdb->query('DROP TABLE IF EXISTS ' . $C::log_table());
    delete_option($C::SCHEMA_OPTION);
    if ($fence) add_filter('query', ['TGS_POS_Write_Fence', 'on_query'], 5);
};
$cleanup();
g5_cleanup_shop();
$T = $A::table('outbox');
$person = static function ($ph) use ($wpdb, $P) { return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$P} WHERE local_ledger_person_phone = %s AND is_deleted = 0", $ph), ARRAY_A); };
$box = static function ($ph) use ($wpdb, $T, $A) {
    if (!$A::has_table('outbox')) return [];
    return (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$T} WHERE topic = 'pos.customer' AND (ref_id = %s OR ref_id LIKE %s) ORDER BY outbox_id", $ph, $ph . '#%'), ARRAY_A);
};
$logs = static function ($ph) use ($C) { return $C::history($ph); };

/* ---------------- shop ketoan: đường cũ ---------------- */
g5_mode($SITE, null);
wp_set_current_user($staff);
[$st, $d] = g5_rest('POST', '/customers', ['name' => 'Khách ketoan', 'phone' => $PH[4]]);
check('shop ketoan: không đi đường WP (không ghi sổ shop, không hộp thư)', !$person($PH[4]) && !$box($PH[4]) && ($d['source'] ?? '') !== 'new', "$st " . wp_json_encode($d));

/* ---------------- shop local: tạo ---------------- */
g5_mode($SITE, 'local');
[$st, $d] = g5_rest('POST', '/customers', ['name' => 'Khách G8 Một', 'phone' => '+84 912 008 001', 'address' => '12 Láng Hạ']);
$p1 = $person($PH[0]);
$b1 = $box($PH[0]);
check('local tạo mới: 200, source new, mã = SĐT', $st === 200 && ($d['source'] ?? '') === 'new' && ($d['customer']['id'] ?? '') === $PH[0] && ($d['existed'] ?? null) === false, "$st " . wp_json_encode($d));
check('local tạo mới: sổ shop có khách (loại 2, mã = SĐT, địa chỉ)', $p1 && $p1['local_ledger_person_code'] === $PH[0] && (int) $p1['local_ledger_person_type'] === 2 && $p1['local_ledger_person_address'] === '12 Láng Hạ', $p1);
$pl = $b1 ? json_decode($b1[0]['payload'], true) : [];
check('local tạo mới: một dòng hộp thư pos.customer chờ gửi, ref = SĐT, thân mang trường + isNew + người tạo',
    count($b1) === 1 && $b1[0]['ref_id'] === $PH[0] && $b1[0]['status'] === 'pending' && ($pl['isNew'] ?? null) === true
    && ($pl['fields']['name']['value'] ?? '') === 'Khách G8 Một' && ($pl['fields']['address']['value'] ?? '') === '12 Láng Hạ' && ($pl['createdBy'] ?? '') === 'g8_staff2' && ($pl['phone'] ?? '') === $PH[0], $b1);
$lg = $logs($PH[0]);
check('local tạo mới: nhật ký 2 trường (nguồn wp, applied)', count($lg) === 2 && $lg[0]['source'] === 'wp' && $lg[0]['outcome'] === 'applied', $lg);
check('local tạo mới: đã hẹn lượt gửi hộp thư', (bool) wp_next_scheduled($O::HOOK));

[$st, $d] = g5_rest('POST', '/customers', ['name' => 'Tên khác', 'phone' => $PH[0]]);
check('trùng SĐT ở sổ shop → trả khách cũ (existed, source shop), không đổi tên, không thêm dòng hộp thư',
    $st === 200 && ($d['source'] ?? '') === 'shop' && ($d['existed'] ?? null) === true && ($d['customer']['name'] ?? '') === 'Khách G8 Một'
    && count($box($PH[0])) === 1 && (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$P} WHERE local_ledger_person_phone = %s", $PH[0])) === 1, "$st " . wp_json_encode($d));

// Khách cũ của shop (POS cũ, chưa từng gửi kế toán) → xếp hộp thư một lần.
TGS_POS_Ledger_Mirror::save_person(['local_ledger_person_phone' => $PH[1], 'local_ledger_person_code' => $PH[1], 'local_ledger_person_name' => 'Khách cũ', 'local_ledger_person_type' => 2, 'local_ledger_person_status' => 1, 'is_deleted' => 0]);
[$st, $d] = g5_rest('POST', '/customers', ['name' => 'Khách cũ X', 'phone' => $PH[1]]);
$b2 = $box($PH[1]);
check('khách cũ chưa gửi kế toán → existed + xếp một dòng hộp thư với dữ liệu sổ shop', $st === 200 && ($d['source'] ?? '') === 'shop' && count($b2) === 1
    && (json_decode($b2[0]['payload'], true)['fields']['name']['value'] ?? '') === 'Khách cũ', "$st " . wp_json_encode($b2));
g5_rest('POST', '/customers', ['name' => 'Khách cũ X', 'phone' => $PH[1]]);
check('tạo lại lần nữa → không thêm dòng hộp thư', count($box($PH[1])) === 1);

if ($has_dir) {
    $cols = (array) $wpdb->get_col("SHOW COLUMNS FROM {$dir}");
    $row = ['customer_phone' => $PH[2], 'customer_name' => 'Khách danh bạ', 'customer_address' => 'Đà Nẵng', 'customer_code' => $PH[2], 'is_deleted' => 0];
    foreach (['created_at', 'updated_at'] as $c) if (in_array($c, $cols, true)) $row[$c] = current_time('mysql');
    $wpdb->insert($dir, array_intersect_key($row, array_flip($cols)));
    [$st, $d] = g5_rest('POST', '/customers', ['name' => 'Tên gõ', 'phone' => $PH[2], 'taxCode' => '0101234567']);
    $p3 = $person($PH[2]);
    check('trùng danh bạ mạng → source directory, tên / địa chỉ theo danh bạ, ô danh bạ trống lấy chữ gõ (MST)', $st === 200 && ($d['source'] ?? '') === 'directory'
        && $p3 && $p3['local_ledger_person_name'] === 'Khách danh bạ' && $p3['local_ledger_person_address'] === 'Đà Nẵng' && $p3['local_ledger_person_tax_code'] === '0101234567' && count($box($PH[2])) === 1, "$st " . wp_json_encode($d));
} else {
    check('(không có bảng danh bạ mạng — bỏ ca danh bạ)', true);
}

[$st, $d] = g5_rest('POST', '/customers', ['name' => 'X', 'phone' => '12345']);
check('SĐT sai → 422, không ghi', $st === 422 && !$person('12345'), "$st");
[$st] = g5_rest('POST', '/customers', ['name' => '', 'phone' => $PH[3]]);
check('thiếu tên → 422, không ghi', $st === 422 && !$person($PH[3]));
[$st] = g5_rest('POST', '/customers', ['name' => 'X', 'phone' => $PH[3], 'taxCode' => '12']);
check('MST sai → 422', $st === 422 && !$person($PH[3]));

/* ---------------- tra / kiểm ---------------- */
[$st, $d] = g5_rest('GET', '/pos/customers/lookup', ['phone' => $PH[0]]);
check('lookup: thấy khách của shop', $st === 200 && ($d['data']['phone'] ?? '') === $PH[0] && ($d['data']['name'] ?? '') === 'Khách G8 Một', "$st " . wp_json_encode($d));
[$st, $d] = g5_rest('GET', '/pos/customers/lookup', ['phone' => $PH[3]]);
check('lookup: không có → 404 NOT_FOUND', $st === 404 && ($d['error']['code'] ?? $d['code'] ?? '') === 'NOT_FOUND', "$st " . wp_json_encode($d));
[$st, $d] = g5_rest('GET', '/pos/customers/lookup', []);
check('lookup: không SĐT → 200 null (như kế toán)', $st === 200 && array_key_exists('data', $d) && $d['data'] === null, "$st");
[$st, $d] = g5_rest('GET', '/pos/customers/check', ['phone' => $PH[0], 'name' => 'Ai đó']);
check('check: SĐT đã có → exists + khách cũ', $st === 200 && ($d['data']['status'] ?? '') === 'exists' && ($d['data']['customer']['name'] ?? '') === 'Khách G8 Một', "$st " . wp_json_encode($d));
[$st, $d] = g5_rest('GET', '/pos/customers/check', ['phone' => '0912 008 004', 'name' => 'Mới tinh']);
check('check: SĐT mới → new, mã = SĐT, không ghi gì', $st === 200 && ($d['data']['status'] ?? '') === 'new' && ($d['data']['customer']['id'] ?? '') === $PH[3] && !$person($PH[3]), "$st " . wp_json_encode($d));
[$st, $d] = g5_rest('GET', '/pos/customers/check', ['phone' => '123', 'name' => 'A']);
check('check: SĐT sai → 400 VALIDATION_ERROR POS_BAD_PHONE', $st === 400 && ($d['error']['details']['reason'] ?? '') === 'POS_BAD_PHONE', "$st " . wp_json_encode($d));
[$st, $d] = g5_rest('GET', '/pos/customers/check', ['phone' => $PH[3], 'name' => '']);
check('check: thiếu tên → 400 POS_MISSING_NAME', $st === 400 && ($d['error']['details']['reason'] ?? '') === 'POS_MISSING_NAME', "$st");

/* ---------------- sửa ---------------- */
$sst = $wpdb->base_prefix . 'tgs_acc_md_sale_setting';
$sst_bak = $sst . '_g8bak';
$had_sst = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $sst));
if ($had_sst) $wpdb->query("RENAME TABLE `{$sst}` TO `{$sst_bak}`");
[$st, $d] = g5_rest('PUT', '/customers/' . $PH[0], ['name' => 'Sửa khi chưa kéo']);
check('sửa: chưa từng kéo cài đặt BH17 → 403 feature_off (tắt), không đổi', $st === 403 && ($d['code'] ?? '') === 'feature_off' && $person($PH[0])['local_ledger_person_name'] === 'Khách G8 Một', "$st " . wp_json_encode($d));
$wpdb->query("CREATE TABLE `{$sst}` (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, source VARCHAR(16) NOT NULL DEFAULT 'ketoan', source_code VARCHAR(191) NOT NULL,
        version INT UNSIGNED NOT NULL DEFAULT 1, content_hash CHAR(64) NOT NULL DEFAULT '', tenant_ref VARCHAR(64) NOT NULL DEFAULT '',
        scope_type VARCHAR(8) NOT NULL DEFAULT '', branch_code VARCHAR(32) NOT NULL DEFAULT '', setting_group VARCHAR(32) NOT NULL DEFAULT '',
        return_days INT NULL, return_cross_shop TINYINT(1) NULL, features TEXT NULL, sale_warehouse VARCHAR(32) NULL, gift_warehouse VARCHAR(32) NULL,
        gift_issue VARCHAR(255) NULL, payload LONGTEXT NULL, is_deleted TINYINT(1) NOT NULL DEFAULT 0, deleted_at DATETIME NULL, created_at DATETIME NULL,
        updated_at DATETIME NULL, pulled_at DATETIME NULL, PRIMARY KEY (id), UNIQUE KEY source_code (source, source_code), KEY is_deleted (is_deleted)
    ) " . $wpdb->get_charset_collate());
$feat = ['customerEdit' => false, 'sellOnCredit' => false];
$wpdb->insert($sst, ['source_code' => 'G8TT|pos', 'tenant_ref' => 'G8TT', 'scope_type' => 'tenant', 'setting_group' => 'pos', 'features' => wp_json_encode($feat), 'payload' => wp_json_encode(['tenant' => 'G8TT', 'scope' => 'tenant', 'values' => []])]);
[$st, $d] = g5_rest('PUT', '/customers/' . $PH[0], ['name' => 'Sửa khi tắt']);
check('sửa: bản kéo về tắt customerEdit → 403 feature_off', $st === 403 && ($d['code'] ?? '') === 'feature_off', "$st");
$wpdb->update($sst, ['features' => wp_json_encode(['customerEdit' => true] + $feat)], ['source_code' => 'G8TT|pos']);
[$st, $d] = g5_rest('PUT', '/customers/' . $PH[0], ['name' => 'Khách G8 Một Sửa', 'address' => '', 'email' => 'mot@example.vn']);
$p1 = $person($PH[0]);
$b1 = $box($PH[0]);
$pl = json_decode($b1[0]['payload'] ?? '{}', true);
check('sửa (bật): 200, tên + email đổi, địa chỉ trống giữ cũ', $st === 200 && $p1['local_ledger_person_name'] === 'Khách G8 Một Sửa' && $p1['local_ledger_person_email'] === 'mot@example.vn' && $p1['local_ledger_person_address'] === '12 Láng Hạ'
    && ($d['changed'] ?? []) === ['name', 'email'], "$st " . wp_json_encode($d));
check('sửa khi dòng tạo còn chờ → gộp vào CÙNG dòng (vẫn 1 dòng), tên mới, base = "" (bản đầu khi tạo), email thêm',
    count($b1) === 1 && ($pl['fields']['name']['value'] ?? '') === 'Khách G8 Một Sửa' && ($pl['fields']['name']['base'] ?? null) === '' && ($pl['fields']['email']['value'] ?? '') === 'mot@example.vn'
    && ($pl['fields']['address']['value'] ?? '') === '12 Láng Hạ' && ($pl['isNew'] ?? null) === true && ($pl['name'] ?? '') === 'Khách G8 Một Sửa', $pl);
$lg = $logs($PH[0]);
check('sửa: nhật ký cũ → mới cho tên', $lg[0]['field'] !== '' && in_array(['name', 'Khách G8 Một', 'Khách G8 Một Sửa'], array_map(static function ($r) { return [$r['field'], $r['old_value'], $r['new_value']]; }, $lg), true), $lg);
[$st, $d] = g5_rest('PUT', '/customers/' . $PH[0], ['name' => 'Khách G8 Một Sửa']);
check('sửa không đổi gì → 200, changed rỗng, không thêm dòng', $st === 200 && ($d['changed'] ?? null) === [] && count($box($PH[0])) === 1, "$st");
[$st] = g5_rest('PUT', '/customers/' . $PH[3], ['name' => 'Không có']);
check('sửa khách không có ở shop → 404', $st === 404);
[$st] = g5_rest('PUT', '/customers/' . $PH[0], ['name' => '']);
check('sửa thiếu tên → 422', $st === 422);

// Dòng đã gửi → lần sửa sau thêm dòng SĐT#2, base = giá trị đã gửi.
$wpdb->update($T, ['status' => 'sent', 'sent_at' => gmdate('Y-m-d H:i:s')], ['outbox_id' => (int) $b1[0]['outbox_id']]);
[$st] = g5_rest('PUT', '/customers/' . $PH[0], ['name' => 'Khách G8 Một Lần 2']);
$b1 = $box($PH[0]);
$pl2 = json_decode($b1[1]['payload'] ?? '{}', true);
check('dòng trước đã gửi → dòng mới ref SĐT#2, chỉ trường đổi, base = bản trước, isNew false',
    $st === 200 && count($b1) === 2 && $b1[1]['ref_id'] === $PH[0] . '#2' && array_keys($pl2['fields'] ?? []) === ['name'] && ($pl2['fields']['name']['base'] ?? '') === 'Khách G8 Một Sửa' && ($pl2['isNew'] ?? null) === false, $b1);

/* ---------------- bộ lọc bản sao kế toán (bản sửa sau thắng) ---------------- */
$old = $person($PH[0]);
$row = ['local_ledger_person_phone' => $PH[0], 'local_ledger_person_name' => 'Tên kế toán', 'local_ledger_person_address' => '', 'local_ledger_person_email' => 'kt@example.vn'];
$out = apply_filters('tgs_acc_mirror_person_row', $row, $old, ['at' => current_time('mysql')]);
check('bộ lọc: tên còn chờ gửi (dòng #2) → giữ bản WP; địa chỉ trống không xoá; email (WP sửa TRƯỚC chứng từ, đã gửi) → nhận kế toán',
    !array_key_exists('local_ledger_person_name', $out) && !array_key_exists('local_ledger_person_address', $out) && ($out['local_ledger_person_email'] ?? '') === 'kt@example.vn', $out);
$lg = $logs($PH[0]);
check('bộ lọc: nhật ký kept_wp (tên) + applied nguồn ketoan (email)', (bool) array_filter($lg, static function ($r) { return $r['field'] === 'name' && $r['outcome'] === 'kept_wp'; })
    && (bool) array_filter($lg, static function ($r) { return $r['field'] === 'email' && $r['source'] === 'ketoan' && $r['outcome'] === 'applied'; }), $lg);
$out = apply_filters('tgs_acc_mirror_person_row', ['local_ledger_person_email' => 'cu@example.vn'], $old, ['at' => wp_date('Y-m-d H:i:s', time() - 7200)]);
check('bộ lọc: chứng từ kế toán CŨ hơn lần WP sửa email → giữ bản WP', !array_key_exists('local_ledger_person_email', $out), $out);
g5_mode($SITE, null);
$out = apply_filters('tgs_acc_mirror_person_row', $row, $old, ['at' => current_time('mysql')]);
check('bộ lọc: shop ketoan → không đụng (như cũ)', $out === $row, $out);
g5_mode($SITE, 'local');

/* ---------------- biên nhận ---------------- */
$C::on_sent((int) $b1[1]['outbox_id'], ['status' => 'updated', 'partnerCode' => 'KH000123', 'conflicts' => [['field' => 'name', 'ketoan' => 'Tên KT sửa', 'wp' => 'Khách G8 Một Lần 2']]]);
$lg = $logs($PH[0]);
$p1 = $person($PH[0]);
check('biên nhận: xung đột → nhật ký conflict (cũ = kế toán, mới = WP)', (bool) array_filter($lg, static function ($r) { return $r['outcome'] === 'conflict' && $r['old_value'] === 'Tên KT sửa' && $r['new_value'] === 'Khách G8 Một Lần 2'; }), $lg);
check('biên nhận: mã kế toán khác SĐT → mã khách ở sổ shop đổi theo (qua hàng rào ghi)', $p1['local_ledger_person_code'] === 'KH000123', $p1);
[$st, $d] = g5_rest('PUT', '/customers/KH000123', ['name' => 'Khách G8 Một Lần 3']);
check('sửa theo mã kế toán mới → tìm đúng khách', $st === 200 && $person($PH[0])['local_ledger_person_name'] === 'Khách G8 Một Lần 3', "$st " . wp_json_encode($d));
[$st, $d] = g5_rest('GET', '/pos/customers/lookup', ['phone' => $PH[0]]);
check('lookup sau gộp: id = mã kế toán', ($d['data']['id'] ?? '') === 'KH000123', wp_json_encode($d));

/* ---------------- chạy hộp thư (đường gửi giả) ---------------- */
$seen = [];
$tf = static function () use (&$seen, $wpdb, $T) {
    return static function ($topic, array $payload, array $row) use (&$seen, $wpdb, $T) {
        $seen[] = [$topic, $payload, $row['ref_id']];
        return ['ok' => true, 'receipt' => ['status' => 'created', 'partnerCode' => (string) $payload['phone'], 'conflicts' => []]];
    };
};
add_filter('tgs_pos_local_outbox_transport', $tf);
// Đọc lại thân sau khi nhận việc: sửa thân ngay trước lúc gửi (giả tiến trình khác gộp trường) → đường gửi thấy bản mới.
$hook = static function ($q) use ($wpdb, $T) {
    static $done = false;
    if (!$done && strpos($q, "SET status = 'sending'") !== false) {
        $done = true;
        $wpdb->query($wpdb->prepare("UPDATE {$T} SET payload = REPLACE(payload, 'Khách cũ', 'Khách cũ đã gộp') WHERE topic = 'pos.customer' AND ref_id = %s", '0912008002'));
    }
    return $q;
};
$wpdb->query($wpdb->prepare("UPDATE {$T} SET next_at = %s WHERE status = 'pending'", gmdate('Y-m-d H:i:s', time() - 1)));
add_filter('query', $hook);
$r = $O::run();
remove_filter('query', $hook);
remove_filter('tgs_pos_local_outbox_transport', $tf);
$cust = array_values(array_filter($seen, static function ($s) { return $s[0] === 'pos.customer'; }));
check('hộp thư: các dòng pos.customer chờ đều gửi (sent)', count($cust) >= 3 && (int) $wpdb->get_var("SELECT COUNT(*) FROM {$T} WHERE topic = 'pos.customer' AND status <> 'sent'") === 0, wp_json_encode($r));
$k = array_values(array_filter($cust, static function ($s) { return $s[2] === '0912008002'; }));
check('hộp thư đọc lại thân SAU khi nhận việc (bản gộp mới nhất được gửi)', $k && ($k[0][1]['fields']['name']['value'] ?? '') === 'Khách cũ đã gộp', $k);

/* ---------------- quyền ---------------- */
wp_set_current_user($other);
[$st] = g5_rest('POST', '/customers', ['name' => 'Lạ', 'phone' => $PH[3]]);
check('người không thuộc shop → bị chặn, không ghi', $st >= 401 && $st <= 403 && !$person($PH[3]), "$st");
[$st] = g5_rest('GET', '/pos/customers/lookup', ['phone' => $PH[0]]);
check('lookup: người không thuộc shop → bị chặn', $st >= 401 && $st <= 403, "$st");
wp_set_current_user(0);
[$st] = g5_rest('GET', '/pos/customers/check', ['phone' => $PH[0], 'name' => 'A']);
check('check: chưa đăng nhập → 401', $st === 401, "$st");

/* ---------------- dọn ---------------- */
$wpdb->query("DROP TABLE `{$sst}`");
if ($had_sst) $wpdb->query("RENAME TABLE `{$sst_bak}` TO `{$sst}`");
$cleanup();
g5_cleanup_shop();
if ($orig_mode === null) g5_mode($SITE, null); else g5_mode($SITE, $orig_mode);
restore_current_blog();
g5_done();
