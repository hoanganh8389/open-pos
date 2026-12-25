<?php
// [2026-11-21 Võ Hoàng] NT-BH-035 §3.6 — thêm khách trên máy bán React không cần đơn, qua website + khoá API cầu nối (đóng góp)
/**
 * Thêm khách trên POS React không cần đơn bán (phiếu NT-BH-035 §3.6, Q4).
 *
 *   POST /wp-json/tgs-pos/v1/customers   { name, phone, address?, taxCode? }
 *   → 200 { customer: { id, name, phone, address, taxCode, email, orderCount, lastOrderAt }, existed, source, message, localSaved }
 *
 * Cookie đăng nhập + nonce REST (như fallback-orders, cổng QR). Máy bán không giữ khoá API: website gọi kế toán bằng khoá
 * của Cổng kế toán cho đúng blog (TGS_Acc_Api_Client::for_blog — khoá riêng / khoá cài đặt + X-OKT-Blog; cần catalog:read + catalog:write).
 *
 * 1. Kiểm: tên bắt buộc; SĐT dạng Việt Nam (10 số, bắt đầu 0; +84 / 84 tự đổi về 0); MST nếu có: 10, 12, 13 số hoặc 10-3.
 * 2. Trùng SĐT bên kế toán (mã = SĐT hoặc SĐT trùng) → KHÔNG tạo, trả khách đó (`existed = true`, `source = ketoan`).
 *    Đối tượng khớp đang khoá / không phải khách hàng → báo lỗi (máy bán không tìm được loại đó, không ghi đè).
 * 3. Chưa có bên kế toán mà website đã có khách SĐT này (local_ledger_person) → đẩy khách cũ của website sang kế toán
 *    (tên / địa chỉ / MST của khách cũ, ô trống lấy chữ vừa gõ), `existed = true`, `source = shop`.
 * 4. Khách mới: tạo bên kế toán (POST /api/v1/partners/upsert = core.partner.upsert, mã = SĐT như khách tạo kèm đơn),
 *    rồi ghi bản sao ở website đúng như khách kèm đơn (TGS_POS_Order_Mapper::person_row + TGS_POS_Ledger_Mirror::save_person).
 *
 * `customer.id` = mã đối tượng bên kế toán — máy bán chọn ngay vào đơn (customer_code của module pos).
 *
 * [2026-12-08 09:40 PM Võ Hoàng] NGHIEM-THU — NT-BH-106: sửa thông tin khách (đóng góp)
 *   PUT /wp-json/tgs-pos/v1/customers/<mã khách>   { name, address?, taxCode?, email? }
 *   → 200 { customer, message }
 *   Chỉ khi BH17 bên kế toán bật "Sửa thông tin khách tại máy bán" (khoá bizcity.pos.feature_customer_edit, đọc lại mỗi lần sửa).
 *   KHÔNG đổi SĐT (mã khách = SĐT, điểm tra theo SĐT). Ô để trống = giữ giá trị cũ (core.partner.upsert không xoá trường).
 *   Bản sao khách ở website (local_ledger_person cùng SĐT) cập nhật theo nếu có.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Customer_Gateway
{
    const NS = 'tgs-pos/v1';

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        register_rest_route(self::NS, '/customers', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create'],
            'permission_callback' => [__CLASS__, 'can_use'],
        ]);
        register_rest_route(self::NS, '/customers/(?P<code>[^/]{1,64})', [
            'methods' => 'PUT',
            'callback' => [__CLASS__, 'update'],
            'permission_callback' => [__CLASS__, 'can_use'],
        ]);
    }

    /** Như các endpoint máy bán React khác: đã đăng nhập (cookie + nonce wp_rest), được dùng POS, shop đã bật React. */
    public static function can_use()
    {
        if (!is_user_logged_in()) return new WP_Error('rest_forbidden', 'Chưa đăng nhập.', ['status' => 401]);
        if (class_exists('TGS_POS_Permission') && !TGS_POS_Permission::current_user_can_use_pos()) {
            return new WP_Error('rest_forbidden', 'Tài khoản không được dùng máy bán ở cửa hàng này.', ['status' => 403]);
        }
        // [2026-11-26 Võ Hoàng] Mọi shop đã chạy POS React (không còn cờ React / POS cũ) — không kiểm cờ nữa.
        return true;
    }

    /** G8: shop nguồn `local` (TGS_POS_Local_Api::is_local) và có lớp khách độc lập → đi đường WP trước. Shop `ketoan`: đường cũ. */
    private static function local()
    {
        return class_exists('TGS_POS_Local_Customers') && class_exists('TGS_POS_Local_Api') && TGS_POS_Local_Api::is_local();
    }

    /** SĐT về dạng 0xxxxxxxxx (bỏ ký tự khác số; +84 / 84 → 0). */
    public static function normalize_phone($raw)
    {
        $d = preg_replace('/\D+/', '', (string) $raw);
        if (strlen($d) === 11 && strpos($d, '84') === 0) $d = '0' . substr($d, 2);
        return $d;
    }

    /**
     * Kiểm đầu vào. @return array|WP_Error ['name', 'phone', 'address', 'taxCode']
     */
    public static function validate(array $in)
    {
        $name = trim(sanitize_text_field((string) ($in['name'] ?? '')));
        $phone = self::normalize_phone($in['phone'] ?? '');
        $address = trim(sanitize_text_field((string) ($in['address'] ?? '')));
        $tax = trim(sanitize_text_field((string) ($in['taxCode'] ?? '')));
        if ($name === '') return self::err(422, 'invalid', 'Thiếu tên khách', 'name');
        if (mb_strlen($name) > 200) return self::err(422, 'invalid', 'Tên khách dài quá 200 ký tự', 'name');
        if (!preg_match('/^0\d{9}$/', $phone)) return self::err(422, 'invalid', 'SĐT khách phải có 10 số, bắt đầu bằng 0 (dạng Việt Nam)', 'phone');
        if (mb_strlen($address) > 500) return self::err(422, 'invalid', 'Địa chỉ dài quá 500 ký tự', 'address');
        if ($tax !== '' && !preg_match('/^(\d{10}|\d{12}|\d{13}|\d{10}-\d{3})$/', $tax)) {
            return self::err(422, 'invalid', 'Mã số thuế phải có 10 số, 12 số nếu là căn cước công dân, hoặc 13 số nếu là chi nhánh', 'taxCode');
        }
        return ['name' => $name, 'phone' => $phone, 'address' => $address, 'taxCode' => $tax];
    }

    /** @param WP_REST_Request $r */
    public static function create($r)
    {
        // [2026-12-25 Võ Hoàng] G8: shop nguồn `local` tạo khách ở WP trước, gửi kế toán qua hộp thư đi (đóng góp)
        if (self::local()) return TGS_POS_Local_Customers::create($r);
        $body = json_decode((string) $r->get_body(), true);
        $in = self::validate(is_array($body) ? $body : (array) $r->get_params());
        if (is_wp_error($in)) return $in;
        $phone = $in['phone'];

        if (!class_exists('TGS_Acc_Api_Client') || !method_exists('TGS_Acc_Api_Client', 'find_partner_by_phone')) {
            return self::err(503, 'ketoan_not_ready', 'Chưa bật Cổng kế toán (plugin cầu nối phần mềm kế toán).');
        }
        $client = self::client();
        if (!$client->ready()) return self::err(503, 'ketoan_not_ready', 'Cửa hàng chưa nối phần mềm kế toán (Cổng kế toán: địa chỉ + khoá API).');

        // 1. Trùng SĐT bên kế toán → dùng khách cũ.
        $found = $client->find_partner_by_phone($phone);
        if (is_wp_error($found)) return self::upstream($found);
        if ($found) {
            if (!TGS_Acc_Api_Client::is_active_customer($found)) {
                return self::err(409, 'partner_unusable', sprintf('SĐT %s đã thuộc đối tượng %s (%s) bên kế toán nhưng đang khoá hoặc không phải khách hàng — nhờ kế toán mở lại, chưa tạo được.', $phone, (string) ($found['name'] ?? ''), (string) ($found['code'] ?? '')));
            }
            $c = self::from_partner($found, $phone);
            return rest_ensure_response(['customer' => $c, 'existed' => true, 'source' => 'ketoan', 'localSaved' => false,
                'message' => sprintf('Khách đã có: SĐT %s thuộc khách %s (%s) — không tạo mới, đã chọn khách này', $phone, $c['name'], $c['id'])]);
        }

        // 2. Website đã có khách SĐT này (khách cũ của cửa hàng) → đẩy khách đó sang kế toán.
        $local = self::local_person($phone);
        $existed = (bool) $local;
        $data = $local ? [
            'name' => (string) ($local['local_ledger_person_name'] ?? '') ?: $in['name'],
            'address' => (string) ($local['local_ledger_person_address'] ?? '') ?: $in['address'],
            'taxCode' => (string) ($local['local_ledger_person_tax_code'] ?? '') ?: $in['taxCode'],
            'email' => (string) ($local['local_ledger_person_email'] ?? ''),
        ] : ['name' => $in['name'], 'address' => $in['address'], 'taxCode' => $in['taxCode'], 'email' => ''];

        // 3. Tạo đối tượng khách bên kế toán, mã = SĐT (như khách tạo kèm đơn, NT-BH-019 / 029).
        $res = self::upsert_partner($client, ['code' => $phone, 'name' => $data['name'], 'kind' => 'customer', 'phone' => $phone,
            'address' => $data['address'], 'taxCode' => $data['taxCode'], 'email' => $data['email'],
            // Tên tài khoản website đang thao tác → bên kế toán ghi "Tạo bởi <tài khoản> · <khoá API>".
            'createdBy' => (string) (wp_get_current_user()->user_login ?? '')]);
        if (is_wp_error($res)) return self::upstream($res);
        $code = (string) ($res['code'] ?? $phone) ?: $phone;

        // 4. Bản sao ở website như khách kèm đơn (khách cũ của website giữ nguyên dòng đang có).
        $saved = $existed;
        if (!$existed && class_exists('TGS_POS_Order_Mapper') && class_exists('TGS_POS_Ledger_Mirror')) {
            $row = TGS_POS_Order_Mapper::person_row(['name' => $data['name'], 'phone' => $phone], get_current_user_id());
            if ($data['address'] !== '') $row['local_ledger_person_address'] = $data['address'];
            if ($data['taxCode'] !== '') $row['local_ledger_person_tax_code'] = $data['taxCode'];
            $id = TGS_POS_Ledger_Mirror::save_person($row);
            $saved = !is_wp_error($id);
            if (!$saved) error_log('[tgs_pos] NT-BH-035 thêm khách: ghi bản sao website lỗi — ' . $id->get_error_message());
        }

        $c = ['id' => $code, 'name' => $data['name'], 'phone' => $phone, 'address' => $data['address'], 'taxCode' => $data['taxCode'],
            'email' => $data['email'], 'orderCount' => 0, 'lastOrderAt' => null];
        $msg = $existed
            ? sprintf('Khách đã có ở cửa hàng: %s (%s) — đã đưa sang kế toán và chọn khách này', $c['name'], $phone)
            : sprintf('Đã thêm khách %s (%s)', $c['name'], $phone);
        return rest_ensure_response(['customer' => $c, 'existed' => $existed, 'source' => $existed ? 'shop' : 'new', 'localSaved' => $saved, 'message' => $msg]);
    }

    const FEATURE_EDIT = 'bizcity.pos.feature_customer_edit';

    /** NT-BH-106: kiểm form sửa khách. @return array|WP_Error ['name', 'address', 'taxCode', 'email'] */
    public static function validate_edit(array $in)
    {
        $name = trim(sanitize_text_field((string) ($in['name'] ?? '')));
        $address = trim(sanitize_text_field((string) ($in['address'] ?? '')));
        $tax = trim(sanitize_text_field((string) ($in['taxCode'] ?? '')));
        $email = trim(sanitize_email((string) ($in['email'] ?? '')));
        if ($name === '') return self::err(422, 'invalid', 'Thiếu tên khách', 'name');
        if (mb_strlen($name) > 200) return self::err(422, 'invalid', 'Tên khách dài quá 200 ký tự', 'name');
        if (mb_strlen($address) > 500) return self::err(422, 'invalid', 'Địa chỉ dài quá 500 ký tự', 'address');
        if ($tax !== '' && !preg_match('/^(\d{10}|\d{12}|\d{13}|\d{10}-\d{3})$/', $tax)) {
            return self::err(422, 'invalid', 'Mã số thuế phải có 10 số, 12 số nếu là căn cước công dân, hoặc 13 số nếu là chi nhánh', 'taxCode');
        }
        if (trim((string) ($in['email'] ?? '')) !== '' && !is_email($email)) return self::err(422, 'invalid', 'Email chưa đúng dạng', 'email');
        return ['name' => $name, 'address' => $address, 'taxCode' => $tax, 'email' => $email];
    }

    /** @param WP_REST_Request $r NT-BH-106: sửa thông tin khách (không đổi SĐT). */
    public static function update($r)
    {
        // [2026-12-25 Võ Hoàng] G8: shop nguồn `local` sửa khách ở WP trước (công tắc BH17 theo bản cầu nối đã kéo) (đóng góp)
        if (self::local()) return TGS_POS_Local_Customers::update($r);
        $code = trim(sanitize_text_field((string) $r->get_param('code')));
        $body = json_decode((string) $r->get_body(), true);
        $in = self::validate_edit(is_array($body) ? $body : (array) $r->get_params());
        if (is_wp_error($in)) return $in;
        if (!class_exists('TGS_Acc_Api_Client')) return self::err(503, 'ketoan_not_ready', 'Chưa bật Cổng kế toán (plugin cầu nối phần mềm kế toán).');
        $client = self::client();
        if (!$client->ready()) return self::err(503, 'ketoan_not_ready', 'Cửa hàng chưa nối phần mềm kế toán (Cổng kế toán: địa chỉ + khoá API).');

        // Công tắc ở BH17 bên kế toán — đọc lại mỗi lần (máy bán chỉ ẩn nút, website là chỗ chặn).
        $on = $client->get('/api/v1/settings/values/' . self::FEATURE_EDIT);
        if (is_wp_error($on)) return self::upstream($on);
        if (($on['data']['value'] ?? false) !== true) {
            return self::err(403, 'feature_off', 'Tính năng sửa thông tin khách tại máy bán đang tắt (BH17 Cài đặt bán hàng bên kế toán).');
        }

        // Khách phải có bên kế toán, đang dùng, là khách hàng.
        $list = $client->get('/api/v1/partners', ['search' => $code, 'page' => 1, 'pageSize' => 20]);
        if (is_wp_error($list)) return self::upstream($list);
        $found = null;
        foreach ((array) $list['data'] as $p) {
            $p = (array) $p;
            if ((string) ($p['code'] ?? '') === $code) { $found = $p; break; }
        }
        if (!$found) return self::err(404, 'not_found', sprintf('Không có khách mã %s bên kế toán.', $code));
        if (!TGS_Acc_Api_Client::is_active_customer($found)) {
            return self::err(409, 'partner_unusable', sprintf('Đối tượng %s đang khoá hoặc không phải khách hàng — nhờ kế toán sửa ở danh mục khách hàng.', $code));
        }

        // Không gửi phone: SĐT giữ nguyên. Ô trống core.partner.upsert giữ giá trị cũ.
        $res = self::upsert_partner($client, ['code' => $code, 'name' => $in['name'], 'kind' => in_array((string) ($found['kind'] ?? ''), ['customer', 'supplier', 'other'], true) ? (string) $found['kind'] : 'customer',
            'address' => $in['address'], 'taxCode' => $in['taxCode'], 'email' => $in['email']]);
        if (is_wp_error($res)) return self::upstream($res);

        // Bản sao ở website (cùng SĐT) theo tên / địa chỉ / MST / email mới.
        $tel = TGS_Acc_Api_Client::phone_digits(($found['mobile'] ?? '') ?: ($found['phone'] ?? '')) ?: $code;
        self::update_local_person($tel, $in);

        $c = self::from_partner(array_merge($found, array_filter(['name' => $in['name'], 'address' => $in['address'], 'taxCode' => $in['taxCode'], 'email' => $in['email']], 'strlen')), $tel);
        return rest_ensure_response(['customer' => $c, 'message' => sprintf('Đã sửa khách %s (%s)', $c['name'], $c['phone'])]);
    }

    /** NT-BH-106: cập nhật bản sao khách của website theo SĐT (bỏ qua khi chưa có bảng / chưa có dòng). */
    private static function update_local_person($phone, array $in)
    {
        global $wpdb;
        $t = $wpdb->prefix . 'local_ledger_person';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) return;
        $set = ['local_ledger_person_name' => $in['name']];
        if ($in['address'] !== '') $set['local_ledger_person_address'] = $in['address'];
        if ($in['taxCode'] !== '') $set['local_ledger_person_tax_code'] = $in['taxCode'];
        if ($in['email'] !== '') $set['local_ledger_person_email'] = $in['email'];
        $ok = $wpdb->update($t, $set, ['local_ledger_person_phone' => $phone]);
        if ($ok === false) error_log('[tgs_pos] NT-BH-106 sửa khách: cập nhật bản sao website lỗi — ' . $wpdb->last_error);
    }

    /** Client kế toán của blog đang mở (cổng mới: for_blog; cổng cũ không có thì client mặc định). */
    private static function client()
    {
        if (method_exists('TGS_Acc_Api_Client', 'for_blog')) {
            return TGS_Acc_Api_Client::for_blog(get_current_blog_id());
        }
        return new TGS_Acc_Api_Client();
    }

    /**
     * Tạo / cập nhật đối tượng (POST /api/v1/partners/upsert = core.partner.upsert) KÈM createdBy.
     * [2026-11-26 Võ Hoàng] upsert_partner() của Cổng kế toán mới (open-ketoan-bridge) không gửi createdBy (bản cổng cũ 25/11 có) —
     * không sửa cầu nối, website tự dựng đúng thân lệnh đó qua post_json để kế toán ghi "Tạo bởi <tài khoản website> · <khoá API>".
     * Thiếu post_json thì lùi về upsert_partner (mất createdBy nhưng vẫn tạo được khách).
     */
    public static function upsert_partner($client, array $p)
    {
        $body = ['code' => (string) ($p['code'] ?? ''), 'name' => (string) ($p['name'] ?? ''), 'kind' => (string) ($p['kind'] ?? 'customer')];
        foreach (['phone', 'address', 'taxCode', 'email', 'createdBy'] as $k) {
            $v = trim((string) ($p[$k] ?? ''));
            if ($v !== '') {
                $body[$k] = $k === 'createdBy' ? mb_substr($v, 0, 120) : $v;
            }
        }
        if (method_exists($client, 'post_json')) {
            return $client->post_json('/api/v1/partners/upsert', $body);
        }
        return $client->upsert_partner($p);
    }

    /** Khách của website theo SĐT (blog hiện tại, chưa xoá) — mọi loại khách (POS cũ ghi loại 0, bản sao ghi loại 2). */
    private static function local_person($phone)
    {
        global $wpdb;
        $t = $wpdb->prefix . 'local_ledger_person';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) return null;
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE local_ledger_person_phone = %s AND (is_deleted = 0 OR is_deleted IS NULL) ORDER BY local_ledger_person_id LIMIT 1", $phone), ARRAY_A);
        return $row ?: null;
    }

    /** Đối tượng kế toán → khách của máy bán (SĐT đọc mobile trước, rồi phone — như module pos). */
    private static function from_partner(array $p, $phone)
    {
        $tel = TGS_Acc_Api_Client::phone_digits(($p['mobile'] ?? '') ?: ($p['phone'] ?? ''));
        return ['id' => (string) ($p['code'] ?? $phone), 'name' => (string) ($p['name'] ?? ''), 'phone' => $tel !== '' ? $tel : $phone,
            'address' => (string) ($p['address'] ?? ''), 'taxCode' => (string) ($p['taxCode'] ?? ''), 'email' => (string) ($p['email'] ?? ''),
            'orderCount' => 0, 'lastOrderAt' => null];
    }

    /** Lỗi từ kế toán: giữ câu báo, đổi mã HTTP về 502 (lỗi phía sau website) trừ lỗi kiểm dữ liệu / quyền. */
    private static function upstream(WP_Error $e)
    {
        $data = $e->get_error_data();
        $status = is_array($data) && isset($data['status']) ? (int) $data['status'] : 0;
        $keep = in_array($status, [403, 409, 422], true);
        $msg = $status === 403
            ? 'Khoá API của Cổng kế toán chưa có quyền danh mục (catalog:read, catalog:write) — nhờ quản trị cấp quyền.'
            : 'Phần mềm kế toán báo: ' . $e->get_error_message();
        return self::err($keep ? $status : 502, 'ketoan_' . ($e->get_error_code() ?: 'error'), $msg);
    }

    private static function err($status, $code, $message, $field = null)
    {
        return new WP_Error($code, $message, ['status' => $status] + ($field ? ['details' => ['field' => $field]] : []));
    }
}

TGS_POS_Customer_Gateway::init();
