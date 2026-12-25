<?php
// [2026-12-25 Võ Hoàng] G8 — khách ở shop nguồn `local`: tạo / sửa ở WP trước (mã = SĐT), gửi kế toán qua hộp thư đi, nhật ký từng trường (đóng góp)
/**
 * KHÁCH Ở SHOP NGUỒN `local` (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN G8, chốt Q7 + chốt anh Hoàng 25/12 ý 1).
 *
 * Shop `ketoan` (mặc định): KHÔNG đổi gì — POST / PUT /tgs-pos/v1/customers vẫn đi kế toán trước (TGS_POS_Customer_Gateway, NT-BH-035 / 106).
 * Shop `local`: TGS_POS_Customer_Gateway chuyển sang lớp này, kế toán sập vẫn tạo / sửa được khách:
 *
 *  - TẠO (POST /tgs-pos/v1/customers { name, phone, address?, taxCode? }): kiểm như cổng cũ (TGS_POS_Customer_Gateway::validate). Khoá theo
 *    SĐT (GET_LOCK). Đã có ở sổ khách của shop (local_ledger_person cùng SĐT, chưa xoá) → KHÔNG tạo, trả khách đó (existed, source `shop`); khách
 *    đó chưa từng có dòng hộp thư → xếp một dòng đẩy khách cũ sang kế toán (như cổng cũ bước 3). Có ở danh bạ khách mạng
 *    (global_customer_directory) → ghi sổ shop theo danh bạ, ô trống lấy chữ vừa gõ (source `directory`). Còn lại → khách mới (source `new`).
 *    Mã khách = SĐT (chốt Q7).
 *  - SỬA (PUT /tgs-pos/v1/customers/<mã>): công tắc BH17 "Sửa thông tin khách tại máy bán" đọc ở bản cầu nối đã kéo về
 *    (TGS_POS_Doc_Lap_Rest::sale_setting_bootstrap → features.customerEdit; chưa từng kéo = tắt) — như cổng cũ đọc ở kế toán. Không đổi SĐT.
 *    Ô trống = giữ giá trị cũ (như core.partner.upsert).
 *  - Mỗi trường đổi ghi NHẬT KÝ ({prefix}tgs_pos_customer_log: SĐT, trường, cũ → mới, nguồn wp | ketoan, người, lúc, kết quả). Dòng hộp thư
 *    (topic `pos.customer`, ref_id = SĐT, lần sau `SĐT#n`) mang CHỈ các trường đổi: { value, base (giá trị trước khi sửa), editedAt }. Dòng còn
 *    chờ thì gộp (giá trị mới nhất, base giữ bản đầu). Cầu nối (open-ketoan-bridge, TGS_Acc_Pos_Local) gửi POST /api/v1/partners/upsert bằng
 *    khoá cổng kế toán của blog (catalog:write — kênh NT-BH-035 đang dùng, không mở rộng), GỘP THEO SĐT (đối tượng kế toán có SĐT đó thì dùng mã
 *    của nó), chỉ gửi trường đổi → trường khác của kế toán giữ nguyên.
 *  - Bản sửa sau thắng theo TỪNG TRƯỜNG:
 *      · chiều WP → kế toán: trường WP sửa được gửi; kế toán đang có giá trị khác cả base lẫn giá trị mới (hai bên cùng sửa một trường khi
 *        kế toán sập — kế toán không trả giờ sửa) → vẫn gửi bản WP (bản sửa mới nhất bên gửi biết) và biên nhận ghi `conflicts`; lớp này ghi
 *        nhật ký kết quả `conflict` (cũ = giá trị kế toán) để người xem.
 *      · chiều kế toán → WP (bản sao phiếu BH10 của cầu nối ghi khách theo SĐT): bộ lọc `tgs_acc_mirror_person_row` — trường WP sửa SAU giờ
 *        chứng từ kế toán, hoặc còn nằm chờ trong hộp thư, giữ bản WP (nhật ký `kept_wp`); còn lại nhận bản kế toán (nhật ký nguồn ketoan).
 *  - Biên nhận kế toán báo mã đối tượng khác SĐT (kế toán đã có đối tượng mang SĐT đó) → mã khách ở sổ shop đổi theo mã kế toán.
 *
 *   GET /tgs-pos/v1/pos/customers/lookup?phone=   một khách theo SĐT (sổ shop rồi danh bạ mạng), 404 không có — như kế toán customers/lookup.
 *   GET /tgs-pos/v1/pos/customers/check?phone=&name=   kiểm khách mới (NT-BH-029) — như kế toán customers/check, không ghi.
 *
 * P-0: không gọi kế toán, cầu nối hay tsm (danh bạ mạng chỉ đọc nếu có bảng). Tắt kế toán / cầu nối / tsm → vẫn tạo, sửa, tra khách.
 * I-0 (ngoại lệ G5–G10): chỉ chạy ở shop `local`; shop về `ketoan` là đi đường cũ ngay, dòng hộp thư đã ghi vẫn gửi.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Local_Customers
{
    const TOPIC = 'pos.customer';
    const FIELDS = ['name', 'address', 'taxCode', 'email'];
    const COLUMN = ['name' => 'local_ledger_person_name', 'address' => 'local_ledger_person_address', 'taxCode' => 'local_ledger_person_tax_code', 'email' => 'local_ledger_person_email'];
    const SCHEMA_VERSION = '2026-12-25.1';
    const SCHEMA_OPTION = 'tgs_pos_g8_customer_schema';
    const LOCK_WAIT = 5;

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
        add_action('tgs_pos_local_outbox_sent', [__CLASS__, 'on_sent'], 10, 2);
        add_filter('tgs_acc_mirror_person_row', [__CLASS__, 'mirror_person_row'], 10, 3);
    }

    public static function routes()
    {
        // Cùng cổng quyền với GET /pos/customers (TGS_POS_Doc_Lap_Rest::can_use: đăng nhập + được dùng máy bán ở shop đang mở).
        register_rest_route(TGS_POS_Local_Api::NS, '/pos/customers/lookup', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'rest_lookup'],
            'permission_callback' => ['TGS_POS_Doc_Lap_Rest', 'can_use'],
        ]);
        register_rest_route(TGS_POS_Local_Api::NS, '/pos/customers/check', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'rest_check'],
            'permission_callback' => ['TGS_POS_Doc_Lap_Rest', 'can_use'],
        ]);
    }

    /** Bảng nhật ký khách (mỗi blog). Ngoài giao dịch, một lần theo phiên bản. */
    public static function ensure_schema()
    {
        if (get_option(self::SCHEMA_OPTION) === self::SCHEMA_VERSION) return;
        global $wpdb;
        $c = $wpdb->get_charset_collate();
        $t = self::log_table();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta("CREATE TABLE {$t} (
            log_id bigint unsigned NOT NULL AUTO_INCREMENT,
            phone varchar(20) NOT NULL,
            field varchar(16) NOT NULL,
            old_value text NULL,
            new_value text NULL,
            source varchar(8) NOT NULL DEFAULT 'wp',
            outcome varchar(16) NOT NULL DEFAULT 'applied',
            user_id bigint unsigned NOT NULL DEFAULT 0,
            note varchar(255) NOT NULL DEFAULT '',
            at datetime NOT NULL,
            PRIMARY KEY  (log_id),
            KEY phone_field (phone, field, at)
        ) {$c};");
        update_option(self::SCHEMA_OPTION, self::SCHEMA_VERSION, true);
    }

    public static function log_table()
    {
        global $wpdb;
        return $wpdb->prefix . 'tgs_pos_customer_log';
    }

    /* ------------------------------------------------------------------ */
    /* Hàm thuần                                                          */
    /* ------------------------------------------------------------------ */

    /**
     * Các trường đổi giữa bản cũ và bản gửi lên (ô trống = giữ cũ, như core.partner.upsert). @return array<string, array{old:string, new:string}>
     */
    public static function diff(array $old, array $in)
    {
        $out = [];
        foreach (self::FIELDS as $f) {
            $new = trim((string) ($in[$f] ?? ''));
            $was = trim((string) ($old[$f] ?? ''));
            if ($new !== '' && $new !== $was) $out[$f] = ['old' => $was, 'new' => $new];
        }
        return $out;
    }

    /**
     * Gộp trường đổi vào thân dòng hộp thư còn chờ: giá trị + giờ sửa lấy bản mới, base giữ bản đầu (giá trị kế toán đã biết lúc WP bắt đầu sửa).
     * @param array $fields  thân cũ payload.fields
     * @param array $changes  trường → {old, new}
     */
    public static function merge_fields(array $fields, array $changes, $at)
    {
        foreach ($changes as $f => $c) {
            $base = isset($fields[$f]) && is_array($fields[$f]) && array_key_exists('base', $fields[$f]) ? $fields[$f]['base'] : $c['old'];
            $fields[$f] = ['value' => (string) $c['new'], 'base' => $base, 'editedAt' => (string) $at];
        }
        return $fields;
    }

    /** Dòng local_ledger_person → khuôn Customer của máy bán (id = mã khách, không có thì SĐT). */
    public static function to_customer(array $r, array $stats = [])
    {
        $phone = TGS_POS_Customer_Gateway::normalize_phone($r['local_ledger_person_phone'] ?? ($r['phone'] ?? ''));
        $code = trim((string) ($r['local_ledger_person_code'] ?? ($r['code'] ?? '')));
        return [
            'id' => $code !== '' ? $code : $phone,
            'name' => (string) ($r['local_ledger_person_name'] ?? ($r['name'] ?? '')),
            'phone' => $phone,
            'address' => (string) ($r['local_ledger_person_address'] ?? ($r['address'] ?? '')),
            'taxCode' => (string) ($r['local_ledger_person_tax_code'] ?? ($r['taxCode'] ?? '')),
            'email' => (string) ($r['local_ledger_person_email'] ?? ($r['email'] ?? '')),
            'orderCount' => (int) ($stats['n'] ?? 0),
            'lastOrderAt' => $stats['last'] ?? null,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Tạo / sửa (gọi từ TGS_POS_Customer_Gateway khi shop `local`)        */
    /* ------------------------------------------------------------------ */

    /** @param WP_REST_Request $r */
    public static function create($r)
    {
        $body = json_decode((string) $r->get_body(), true);
        $in = TGS_POS_Customer_Gateway::validate(is_array($body) ? $body : (array) $r->get_params());
        if (is_wp_error($in)) return $in;
        $phone = $in['phone'];
        self::ensure_schema();
        TGS_POS_Local_Api::ensure_schema();
        return self::locked($phone, static function () use ($in, $phone) {
            global $wpdb;
            $local = self::person($phone);
            if ($local) {
                // Khách cũ của shop: không ghi đè; chưa từng xếp hộp thư thì đưa sang kế toán (như cổng cũ bước 3).
                $queued = self::has_outbox($phone) ? true : self::enqueue($phone, self::all_fields(self::fields_of($local)), true, self::fields_of($local)['name']);
                if (is_wp_error($queued)) return $queued;
                $c = self::to_customer($local);
                return rest_ensure_response(['customer' => $c, 'existed' => true, 'source' => 'shop', 'localSaved' => true, 'queued' => true,
                    'message' => sprintf('Khách đã có ở cửa hàng: %s (%s) — không tạo mới, đã chọn khách này', $c['name'], $phone)]);
            }
            $dir = self::directory($phone);
            $data = $dir ? [
                'name' => self::dir_val($dir, 'customer_name') ?: $in['name'],
                'address' => self::dir_val($dir, 'customer_address') ?: $in['address'],
                'taxCode' => self::dir_val($dir, 'customer_tax_code') ?: $in['taxCode'],
                'email' => self::dir_val($dir, 'customer_email'),
            ] : ['name' => $in['name'], 'address' => $in['address'], 'taxCode' => $in['taxCode'], 'email' => ''];

            $wpdb->query('START TRANSACTION');
            $row = ['local_ledger_person_phone' => $phone, 'local_ledger_person_code' => $phone, 'local_ledger_person_name' => $data['name'],
                'local_ledger_person_type' => 2, 'local_ledger_person_status' => 1, 'user_id' => get_current_user_id(), 'is_deleted' => 0];
            foreach (['address', 'taxCode', 'email'] as $f) {
                if ($data[$f] !== '') $row[self::COLUMN[$f]] = $data[$f];
            }
            $id = TGS_POS_Ledger_Mirror::save_person($row);
            if (is_wp_error($id)) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('POS_CUSTOMER_DB', 'Không ghi được khách: ' . $id->get_error_message(), ['status' => 500]);
            }
            $changes = self::all_fields($data);
            $now = gmdate('Y-m-d H:i:s');
            foreach ($changes as $f => $c) self::log($phone, $f, '', $c['new'], 'wp', 'applied', $dir ? 'tạo từ danh bạ mạng' : 'tạo mới', $now);
            $q = self::enqueue($phone, $changes, true, $data['name']);
            if (is_wp_error($q)) {
                $wpdb->query('ROLLBACK');
                return $q;
            }
            $wpdb->query('COMMIT');
            TGS_POS_Local_Outbox::soon();
            $c = ['id' => $phone, 'name' => $data['name'], 'phone' => $phone, 'address' => $data['address'], 'taxCode' => $data['taxCode'],
                'email' => $data['email'], 'orderCount' => 0, 'lastOrderAt' => null];
            $msg = $dir ? sprintf('Khách đã có trong danh bạ: %s (%s) — đã thêm vào cửa hàng và chọn khách này', $c['name'], $phone)
                : sprintf('Đã thêm khách %s (%s)', $c['name'], $phone);
            return rest_ensure_response(['customer' => $c, 'existed' => (bool) $dir, 'source' => $dir ? 'directory' : 'new', 'localSaved' => true, 'queued' => true, 'message' => $msg]);
        });
    }

    /** @param WP_REST_Request $r */
    public static function update($r)
    {
        $code = trim(sanitize_text_field((string) $r->get_param('code')));
        $body = json_decode((string) $r->get_body(), true);
        $in = TGS_POS_Customer_Gateway::validate_edit(is_array($body) ? $body : (array) $r->get_params());
        if (is_wp_error($in)) return $in;
        // Công tắc BH17 theo bản cầu nối đã kéo về (kế toán sập: bản kéo gần nhất; chưa từng kéo: tắt).
        $set = class_exists('TGS_POS_Doc_Lap_Rest') ? TGS_POS_Doc_Lap_Rest::sale_setting_bootstrap(TGS_POS_Local_Api::branch_code()) : [];
        if (empty($set['features']['customerEdit'])) {
            return new WP_Error('feature_off', 'Tính năng sửa thông tin khách tại máy bán đang tắt (BH17 Cài đặt bán hàng bên kế toán).', ['status' => 403]);
        }
        self::ensure_schema();
        TGS_POS_Local_Api::ensure_schema();
        $found = self::person_by_code($code);
        if (!$found) return new WP_Error('not_found', sprintf('Không có khách mã %s ở cửa hàng.', $code), ['status' => 404]);
        $phone = TGS_POS_Customer_Gateway::normalize_phone($found['local_ledger_person_phone']);
        return self::locked($phone, static function () use ($phone, $in) {
            global $wpdb;
            $cur = self::person($phone);
            if (!$cur) return new WP_Error('not_found', 'Khách vừa bị xoá ở cửa hàng.', ['status' => 404]);
            $changes = self::diff(self::fields_of($cur), $in);
            if ($changes) {
                $wpdb->query('START TRANSACTION');
                // Qua đường ghi bản sao (hàng rào ghi TGS_POS_Write_Fence chặn mọi câu ghi local_ledger_person khác).
                $set = ['local_ledger_person_phone' => $phone];
                foreach ($changes as $f => $c) $set[self::COLUMN[$f]] = $c['new'];
                $id = TGS_POS_Ledger_Mirror::save_person($set);
                if (is_wp_error($id)) {
                    $wpdb->query('ROLLBACK');
                    return new WP_Error('POS_CUSTOMER_DB', 'Không sửa được khách: ' . $id->get_error_message(), ['status' => 500]);
                }
                $now = gmdate('Y-m-d H:i:s');
                foreach ($changes as $f => $c) self::log($phone, $f, $c['old'], $c['new'], 'wp', 'applied', 'sửa tại máy bán', $now);
                $q = self::enqueue($phone, $changes, false, isset($changes['name']) ? $changes['name']['new'] : self::fields_of($cur)['name']);
                if (is_wp_error($q)) {
                    $wpdb->query('ROLLBACK');
                    return $q;
                }
                $wpdb->query('COMMIT');
                TGS_POS_Local_Outbox::soon();
                $cur = self::person($phone);
            }
            $c = self::to_customer($cur);
            return rest_ensure_response(['customer' => $c, 'changed' => array_keys($changes), 'queued' => (bool) $changes,
                'message' => sprintf('Đã sửa khách %s (%s)', $c['name'], $c['phone'])]);
        });
    }

    /** Một khách theo đúng SĐT ở sổ shop rồi danh bạ mạng (khuôn Customer của TGS_POS_Doc_Lap_Rest::search_customers); null = không có. */
    public static function find_customer($phone)
    {
        if (!preg_match('/^0\d{9}$/', $phone) || !class_exists('TGS_POS_Doc_Lap_Rest')) return null;
        foreach (TGS_POS_Doc_Lap_Rest::search_customers($phone, (int) get_current_blog_id()) as $c) {
            if (TGS_POS_Customer_Gateway::normalize_phone($c['phone'] ?? '') === $phone) return $c;
        }
        return null;
    }

    /** GET /pos/customers/lookup?phone= — như kế toán pos.customer.lookup: không gửi SĐT → null; không thấy → 404. */
    public static function rest_lookup($r)
    {
        $raw = trim((string) $r->get_param('phone'));
        if ($raw === '') return TGS_POS_Local_Api::ok(null);
        $phone = TGS_POS_Customer_Gateway::normalize_phone($raw);
        $c = self::find_customer($phone);
        return $c ? TGS_POS_Local_Api::ok($c) : TGS_POS_Local_Api::fail('NOT_FOUND', 'Không tìm thấy khách có SĐT ' . $phone . '.', 404);
    }

    /**
     * GET /pos/customers/check?phone=&name= — như kế toán pos.customer.check (NT-BH-029): SĐT dạng Việt Nam + tên bắt buộc; SĐT đã có (sổ shop
     * hoặc danh bạ mạng) → `exists`; mới → `new` (mã = SĐT), khách vào sổ cùng đơn đầu tiên. Không ghi gì.
     */
    public static function rest_check($r)
    {
        $raw = trim((string) $r->get_param('phone'));
        if ($raw === '') return TGS_POS_Local_Api::ok(null);
        $phone = TGS_POS_Customer_Gateway::normalize_phone($raw);
        $name = trim(sanitize_text_field((string) $r->get_param('name')));
        if (!preg_match('/^0\d{9}$/', $phone)) return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'SĐT khách phải có 10 số, bắt đầu bằng 0 (dạng Việt Nam)', 400, ['reason' => 'POS_BAD_PHONE', 'field' => 'phone']);
        if ($name === '') return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Thiếu tên khách', 400, ['reason' => 'POS_MISSING_NAME', 'field' => 'name']);
        $old = self::find_customer($phone);
        if ($old) {
            return TGS_POS_Local_Api::ok(['status' => 'exists', 'customer' => $old, 'message' => sprintf('SĐT %s đã thuộc khách %s (%s) — không tạo mới, mở khách này', $phone, $old['name'], $old['id'])]);
        }
        return TGS_POS_Local_Api::ok(['status' => 'new', 'customer' => ['id' => $phone, 'name' => mb_substr($name, 0, 200), 'phone' => $phone, 'address' => '', 'taxCode' => '', 'email' => '', 'orderCount' => 0, 'lastOrderAt' => null],
            'message' => sprintf('Khách mới %s (%s) — chọn vào đơn; vào sổ khách cùng đơn đầu tiên', $name, $phone)]);
    }

    /* ------------------------------------------------------------------ */
    /* Hộp thư đi                                                          */
    /* ------------------------------------------------------------------ */

    /**
     * Xếp / gộp dòng hộp thư pos.customer của một SĐT (GỌI TRONG GIAO DỊCH). Dòng còn `pending` thì gộp trường; không có dòng chờ thì thêm
     * dòng mới (ref_id = SĐT, lần sau SĐT#2, #3 …). @return true|WP_Error
     */
    public static function enqueue($phone, array $changes, $is_new, $name)
    {
        global $wpdb;
        $t = TGS_POS_Local_Api::table('outbox');
        $now = gmdate('Y-m-d H:i:s');
        $at = gmdate('Y-m-d\TH:i:s\Z');
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT outbox_id, ref_id, status, payload FROM {$t} WHERE topic = %s AND (ref_id = %s OR ref_id LIKE %s) ORDER BY outbox_id DESC FOR UPDATE",
            self::TOPIC, $phone, $wpdb->esc_like($phone) . '#%'
        ), ARRAY_A);
        $pending = null;
        foreach ($rows as $row) {
            if ($row['status'] === 'pending') { $pending = $row; break; }
        }
        $user = wp_get_current_user();
        if ($pending) {
            $p = json_decode((string) $pending['payload'], true);
            $p = is_array($p) ? $p : [];
            $p['fields'] = self::merge_fields(is_array($p['fields'] ?? null) ? $p['fields'] : [], $changes, $at);
            $p['isNew'] = !empty($p['isNew']) || $is_new;
            $p['updatedAt'] = $at;
            if ((string) $name !== '') $p['name'] = (string) $name;
            $ok = $wpdb->update($t, ['payload' => (string) wp_json_encode($p, JSON_UNESCAPED_UNICODE), 'next_at' => $now], ['outbox_id' => (int) $pending['outbox_id']]);
        } else {
            $payload = [
                'phone' => $phone, 'code' => $phone, 'kind' => 'customer', 'isNew' => (bool) $is_new,
                'fields' => self::merge_fields([], $changes, $at),
                'name' => (string) $name,
                'createdBy' => mb_substr((string) ($user->user_login ?? ''), 0, 120), 'branchCode' => TGS_POS_Local_Api::branch_code(), 'updatedAt' => $at,
            ];
            $ref = $rows ? $phone . '#' . (count($rows) + 1) : $phone;
            $ok = $wpdb->insert($t, ['topic' => self::TOPIC, 'ref_id' => $ref, 'ref_code' => $phone, 'payload' => (string) wp_json_encode($payload, JSON_UNESCAPED_UNICODE),
                'status' => 'pending', 'attempts' => 0, 'next_at' => $now, 'created_at' => $now]);
        }
        if ($ok === false) return new WP_Error('POS_OUTBOX_DB', 'Không ghi được hộp thư đi: ' . $wpdb->last_error, ['status' => 500]);
        return true;
    }

    /** Đã có dòng hộp thư khách cho SĐT này (bất kỳ trạng thái). */
    public static function has_outbox($phone)
    {
        global $wpdb;
        if (!TGS_POS_Local_Api::has_table('outbox')) return false;
        return (bool) $wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . TGS_POS_Local_Api::table('outbox') . ' WHERE topic = %s AND (ref_id = %s OR ref_id LIKE %s) LIMIT 1',
            self::TOPIC, $phone, $wpdb->esc_like($phone) . '#%'));
    }

    /** Trường của SĐT đang nằm chờ trong hộp thư (chưa tới kế toán). @return array<string, string> trường → editedAt */
    public static function pending_fields($phone)
    {
        global $wpdb;
        if (!TGS_POS_Local_Api::has_table('outbox')) return [];
        $out = [];
        foreach ((array) $wpdb->get_col($wpdb->prepare('SELECT payload FROM ' . TGS_POS_Local_Api::table('outbox') . " WHERE topic = %s AND (ref_id = %s OR ref_id LIKE %s) AND status IN ('pending', 'sending')",
            self::TOPIC, $phone, $wpdb->esc_like($phone) . '#%')) as $json) {
            $p = json_decode((string) $json, true);
            foreach ((array) ($p['fields'] ?? []) as $f => $v) $out[$f] = (string) ($v['editedAt'] ?? '');
        }
        return $out;
    }

    /**
     * Biên nhận kế toán của dòng pos.customer: ghi nhật ký trường xung đột; mã kế toán khác SĐT (gộp theo SĐT vào đối tượng có sẵn) → mã khách ở
     * sổ shop đổi theo.
     */
    public static function on_sent($outbox_id, $receipt)
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT topic, ref_id, payload FROM ' . TGS_POS_Local_Api::table('outbox') . ' WHERE outbox_id = %d', (int) $outbox_id), ARRAY_A);
        if (!$row || $row['topic'] !== self::TOPIC || !is_array($receipt)) return;
        self::ensure_schema();
        $p = json_decode((string) $row['payload'], true);
        $phone = (string) ($p['phone'] ?? preg_replace('/#\d+$/', '', (string) $row['ref_id']));
        $now = gmdate('Y-m-d H:i:s');
        foreach ((array) ($receipt['conflicts'] ?? []) as $c) {
            if (!is_array($c) || !in_array($c['field'] ?? '', self::FIELDS, true)) continue;
            self::log($phone, (string) $c['field'], (string) ($c['ketoan'] ?? ''), (string) ($c['wp'] ?? ''), 'ketoan', 'conflict', 'kế toán cũng đã sửa trường này — đã ghi bản WP (sửa sau)', $now);
        }
        $code = trim((string) ($receipt['partnerCode'] ?? ''));
        $cur = $code !== '' && $code !== $phone ? self::person($phone) : null;
        if ($cur && (string) ($cur['local_ledger_person_code'] ?? '') !== $code && preg_match('/^[A-Za-z0-9._:-]{1,64}$/', $code)) {
            $id = class_exists('TGS_POS_Ledger_Mirror') ? TGS_POS_Ledger_Mirror::save_person(['local_ledger_person_phone' => $phone, 'local_ledger_person_code' => $code]) : 0;
            if (!$id || is_wp_error($id)) return;
            self::log($phone, 'code', $phone, $code, 'ketoan', 'applied', 'gộp theo SĐT vào đối tượng kế toán có sẵn', $now);
        }
    }

    /**
     * Bộ lọc của cầu nối (bản sao phiếu kế toán ghi khách theo SĐT): bỏ các trường WP sửa SAU giờ chứng từ hoặc còn chờ gửi (bản WP thắng),
     * ghi nhật ký. Chỉ shop `local`.
     * @param array $row  cột local_ledger_person cầu nối định ghi
     * @param array $old  dòng đang có ở sổ shop (rỗng = khách mới)
     * @param array $ctx  { at?: giờ chứng từ (Y-m-d H:i:s, giờ site) }
     */
    public static function mirror_person_row($row, $old = [], $ctx = [])
    {
        if (!is_array($row) || !is_array($old) || !$old || !TGS_POS_Local_Api::is_local()) return $row;
        $phone = TGS_POS_Customer_Gateway::normalize_phone($old['local_ledger_person_phone'] ?? '');
        if ($phone === '') return $row;
        global $wpdb;
        // Chạy TRONG giao dịch ghi bản sao của cầu nối: không dbDelta ở đây (DDL tự chốt giao dịch). Chưa có bảng nhật ký = chưa ai sửa ở WP.
        $lt = self::log_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $lt)) !== $lt) return $row;
        $doc_at = isset($ctx['at']) && is_string($ctx['at']) && strtotime($ctx['at']) ? get_gmt_from_date($ctx['at']) : gmdate('Y-m-d H:i:s');
        $pending = self::pending_fields($phone);
        $now = gmdate('Y-m-d H:i:s');
        foreach (self::COLUMN as $f => $col) {
            if (!array_key_exists($col, $row)) continue;
            $new = trim((string) $row[$col]);
            $was = trim((string) ($old[$col] ?? ''));
            if ($new === $was) continue;
            $last = (string) $wpdb->get_var($wpdb->prepare('SELECT MAX(at) FROM ' . self::log_table() . " WHERE phone = %s AND field = %s AND source = 'wp' AND outcome = 'applied'", $phone, $f));
            if (isset($pending[$f]) || ($last !== '' && $last > $doc_at)) {
                unset($row[$col]);
                self::log($phone, $f, $was, $new, 'ketoan', 'kept_wp', 'bản WP sửa sau chứng từ kế toán — giữ bản WP', $now);
            } elseif ($new === '') {
                unset($row[$col]); // ô trống không xoá giá trị cũ
            } else {
                self::log($phone, $f, $was, $new, 'ketoan', 'applied', 'theo chứng từ kế toán', $now);
            }
        }
        return $row;
    }

    /* ------------------------------------------------------------------ */
    /* Đọc / ghi phụ                                                       */
    /* ------------------------------------------------------------------ */

    private static function locked($phone, callable $fn)
    {
        global $wpdb;
        $lock = 'tgs_pos_cust_' . get_current_blog_id() . '_' . $phone;
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock, self::LOCK_WAIT)) !== 1) {
            return new WP_Error('IN_PROGRESS', 'Khách này đang được ghi ở yêu cầu khác — thử lại sau giây lát.', ['status' => 409]);
        }
        try {
            return $fn();
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    /** Khách của sổ shop theo SĐT (mọi loại khách, chưa xoá). */
    public static function person($phone)
    {
        global $wpdb;
        $t = $wpdb->prefix . 'local_ledger_person';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) return null;
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE local_ledger_person_phone = %s AND (is_deleted = 0 OR is_deleted IS NULL) ORDER BY local_ledger_person_id LIMIT 1", $phone), ARRAY_A);
        return $row ?: null;
    }

    /** Khách theo mã (mã = SĐT ở POS; mã kế toán khác SĐT sau khi gộp) hoặc SĐT. */
    public static function person_by_code($code)
    {
        global $wpdb;
        $t = $wpdb->prefix . 'local_ledger_person';
        if ($code === '' || $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) return null;
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE local_ledger_person_code = %s AND (is_deleted = 0 OR is_deleted IS NULL) AND local_ledger_person_phone <> '' ORDER BY local_ledger_person_id LIMIT 1", $code), ARRAY_A);
        if ($row) return $row;
        $phone = TGS_POS_Customer_Gateway::normalize_phone($code);
        return preg_match('/^0\d{9}$/', $phone) ? self::person($phone) : null;
    }

    /** Danh bạ khách mạng theo SĐT (bảng của tsm; chưa có bảng → null). */
    private static function directory($phone)
    {
        global $wpdb;
        $t = $wpdb->base_prefix . 'global_customer_directory';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) return null;
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE customer_phone = %s AND (is_deleted = 0 OR is_deleted IS NULL) LIMIT 1", $phone), ARRAY_A);
        return $row ?: null;
    }

    /** Ô của danh bạ mạng (bảng tsm có ô mặc định chữ 'NULL' → coi là trống). */
    private static function dir_val(array $dir, $col)
    {
        $v = trim((string) ($dir[$col] ?? ''));
        return strcasecmp($v, 'NULL') === 0 ? '' : $v;
    }

    private static function fields_of(array $person)
    {
        $out = [];
        foreach (self::COLUMN as $f => $col) $out[$f] = trim((string) ($person[$col] ?? ''));
        return $out;
    }

    /** Mọi trường có giá trị → thay đổi từ rỗng (khách mới / đẩy khách cũ). */
    private static function all_fields(array $data)
    {
        $out = [];
        foreach (self::FIELDS as $f) {
            $v = trim((string) ($data[$f] ?? ''));
            if ($v !== '') $out[$f] = ['old' => '', 'new' => $v];
        }
        return $out;
    }

    private static function log($phone, $field, $old, $new, $source, $outcome, $note, $at)
    {
        global $wpdb;
        $wpdb->insert(self::log_table(), ['phone' => (string) $phone, 'field' => (string) $field, 'old_value' => (string) $old, 'new_value' => (string) $new,
            'source' => (string) $source, 'outcome' => (string) $outcome, 'user_id' => get_current_user_id(), 'note' => mb_substr((string) $note, 0, 255), 'at' => (string) $at]);
    }

    /** Nhật ký một SĐT (mới trước) — màn xem / bài kiểm. */
    public static function history($phone, $limit = 100)
    {
        global $wpdb;
        self::ensure_schema();
        return (array) $wpdb->get_results($wpdb->prepare('SELECT phone, field, old_value, new_value, source, outcome, user_id, note, at FROM ' . self::log_table() . ' WHERE phone = %s ORDER BY log_id DESC LIMIT %d', $phone, (int) $limit), ARRAY_A);
    }
}

TGS_POS_Local_Customers::init();
