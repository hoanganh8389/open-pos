<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * RESOLVE + ĐỒNG BỘ khách hàng giữa POS (local_ledger_person) và HTsoft (gốc).
 *
 * Nguyên tắc (theo yêu cầu):
 *  - HTsoft là GỐC cho: SĐT + Mã KH (KHCODE) + KHID. Mã đổi -> cập nhật local + wp_user.
 *  - Tên / địa chỉ / email / ngày sinh bé / ghi chú: ĐỘC LẬP bên mình (được sửa tự do).
 *    Chỉ KÉO từ HTsoft khi local đang TRỐNG; KHÔNG ghi đè, KHÔNG đẩy ngược lên HTsoft.
 *  - Mỗi khi chọn/khớp 1 khách -> đảm bảo có wp_user (tạo/link theo SĐT), lưu mã vào usermeta.
 *  - Tìm SĐT: local trống + HTsoft có (kể cả khác chi nhánh) -> kéo về local + wp_user.
 *  - Cả 2 trống -> tạo ở HTsoft TRƯỚC (theo chi nhánh shop), nhận KHCODE/KHID -> ghi local + wp_user.
 *
 * Hàm chuẩn, tái dùng: resolve($phone), create($phone,$info). AJAX: tgs_pos_customer_resolve / _create.
 */
class TGS_POS_HTsoft_Customer_Sync
{
    const PERSON_TYPE = 2; // = TGS_PERSON_TYPE_CUSTOMER

    public static function init()
    {
        add_action('wp_ajax_tgs_pos_customer_resolve', [__CLASS__, 'ajax_resolve']);
        add_action('wp_ajax_tgs_pos_customer_create', [__CLASS__, 'ajax_create']);
    }

    /* ------------------------------------------------------------------ deps */

    /** Connector (cổng HTsoft) đã sẵn sàng chưa. */
    public static function htsoft_ready(): bool
    {
        return class_exists('TGS_HTsoft_Client')
            && class_exists('TGS_HTsoft_Config')
            && class_exists('TGS_HTsoft_Customer');
    }

    private static function customer_gateway(): ?TGS_HTsoft_Customer
    {
        if (!self::htsoft_ready()) {
            return null;
        }
        return new TGS_HTsoft_Customer(new TGS_HTsoft_Client(TGS_HTsoft_Config::db()));
    }

    /** Ngữ cảnh chi nhánh của SITE (srid + prefix mã) để TẠO khách đúng chi nhánh. */
    private static function branch_context(): array
    {
        global $wpdb;
        $srid = class_exists('TGS_DM_Site') ? (TGS_DM_Site::htsoft_srid() ?: '') : '';
        $prefix = '';
        if ($srid !== '') {
            $t = $wpdb->base_prefix . 'htsoft_chinhanh'; // global: chung toàn network
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t) {
                $ten = (string) $wpdb->get_var($wpdb->prepare("SELECT TEN FROM {$t} WHERE SRID=%s", $srid));
                if ($ten !== '') {
                    $prefix = strtoupper(mb_substr($ten, 0, 5));
                }
            }
        }
        return ['srid' => $srid, 'prefix' => $prefix, 'prefix_len' => 5];
    }

    /* ------------------------------------------------- HTsoft tắt / không tới được */

    /** Shop có được GHI khách lên HTsoft không (cùng công tắc "đẩy HTsoft" của shop). */
    private static function htsoft_write_on(): bool
    {
        return !class_exists('TGS_POS_HTsoft_Invoice_Push') || TGS_POS_HTsoft_Invoice_Push::push_enabled();
    }

    /**
     * HTsoft vừa KHÔNG TỚI ĐƯỢC (04/10/2026: máy chủ HTsoft chặn kết nối) → nghỉ hỏi 10 phút.
     * Không có cái này thì MỖI lần tìm/thêm khách đều ngồi chờ hết giờ kết nối (20 giây+),
     * quầy đứng hình. Hết 10 phút tự thử lại.
     */
    const DOWN_KEY = 'tgs_pos_htsoft_cus_down';

    /** true trong lúc ensure_htsoft_code() chạy: BỎ QUA cờ nghỉ hỏi + cấu hình "BTsoft" (đang chủ động đẩy lên HTsoft). */
    private static $force = false;

    private static function htsoft_down(): bool
    {
        if (self::$force) {
            return false;
        }
        // Trang "Nguồn dữ liệu module" chọn BTsoft cho mục khách hàng → coi như không hỏi HTsoft.
        if (class_exists('TGS_Data_Source') && TGS_Data_Source::mode('customer_lookup') === 'local') {
            return true;
        }
        return (bool) get_site_transient(self::DOWN_KEY);
    }

    private static function mark_htsoft_down(): void
    {
        set_site_transient(self::DOWN_KEY, 1, 10 * MINUTE_IN_SECONDS);
    }

    /* --------------------------------------------------------------- local IO */

    private static function person_table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'local_ledger_person';
    }

    /** SĐT sạch: chỉ chữ số, +84/84xxxxxxxxx → 0xxxxxxxxx (dùng chung với TGS_POS_Order_Handler::clean_phone). */
    public static function clean_phone($phone): string
    {
        if (class_exists('TGS_POS_Order_Handler') && method_exists('TGS_POS_Order_Handler', 'clean_phone')) {
            return (string) TGS_POS_Order_Handler::clean_phone($phone);
        }
        $d = preg_replace('/\D+/', '', (string) $phone);
        return (strlen($d) === 11 && strpos($d, '84') === 0) ? '0' . substr($d, 2) : $d;
    }

    private static function find_local_by_phone(string $phone): ?object
    {
        global $wpdb;
        if ($phone === '') {
            return null;
        }
        $t = self::person_table();
        // Khớp cả hồ sơ lỡ lưu SĐT có ký tự lạ ('0367…, 0367 386…), rồi sửa luôn hồ sơ về số sạch.
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM `{$t}` WHERE (local_ledger_person_phone=%s
                    OR REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(local_ledger_person_phone, CHAR(39), ''), ' ', ''), '.', ''), '-', ''), CHAR(96), '')=%s)
               AND local_ledger_person_type=%d
               AND (is_deleted=0 OR is_deleted IS NULL)
             ORDER BY (local_ledger_person_phone=%s) DESC, local_ledger_person_id DESC LIMIT 1",
            $phone,
            $phone,
            self::PERSON_TYPE,
            $phone
        )) ?: null;
        if ($row && (string) $row->local_ledger_person_phone !== $phone) {
            $set = ['local_ledger_person_phone' => $phone];
            if ((string) ($row->local_ledger_person_code ?? '') === (string) $row->local_ledger_person_phone) {
                $set['local_ledger_person_code'] = $phone;
            }
            $wpdb->update($t, $set, ['local_ledger_person_id' => (int) $row->local_ledger_person_id]);
            foreach ($set as $k => $v) {
                $row->$k = $v;
            }
        }
        return $row;
    }

    /** Đảm bảo bảng có cột htsoft_khid. */
    private static function ensure_khid_column(): void
    {
        global $wpdb;
        $t = self::person_table();
        $cols = $wpdb->get_col("SHOW COLUMNS FROM `{$t}`");
        if (!in_array('htsoft_khid', $cols, true)) {
            $wpdb->query("ALTER TABLE `{$t}` ADD COLUMN `htsoft_khid` VARCHAR(36) DEFAULT NULL");
        }
    }

    /* ------------------------------------------------------------- reconcile */

    /**
     * Đối chiếu 1 khách HTsoft vào local (insert/update), rồi đảm bảo wp_user.
     * $h = 1 item từ TGS_HTsoft_Customer::search (khid, ma, ten, di_dong, dia_chi, email...).
     * Trả về row local (object).
     */
    private static function upsert_from_htsoft(array $h, ?object $local): object
    {
        global $wpdb;
        self::ensure_khid_column();
        $t = self::person_table();
        $now = current_time('mysql');

        $khid  = (string) ($h['khid'] ?? '');
        $code  = (string) ($h['ma'] ?? '');
        $phone = (string) ($h['di_dong'] ?? '');

        if ($local) {
            // ĐÃ CÓ local: chỉ cập nhật SĐT-gốc = Mã KH + KHID (HTsoft là gốc). Tên/địa chỉ giữ.
            $update = ['updated_at' => $now];
            if ($code !== '' && (string) $local->local_ledger_person_code !== $code) {
                $update['local_ledger_person_code'] = $code;
            }
            if ($khid !== '' && (string) ($local->htsoft_khid ?? '') !== $khid) {
                $update['htsoft_khid'] = $khid;
            }
            // Kéo bổ sung CHỈ khi local đang trống (không ghi đè dữ liệu bên mình).
            if (trim((string) $local->local_ledger_person_name) === '' && ($h['ten'] ?? '') !== '') {
                $update['local_ledger_person_name'] = (string) $h['ten'];
            }
            if (trim((string) $local->local_ledger_person_address) === '' && ($h['dia_chi'] ?? '') !== '') {
                $update['local_ledger_person_address'] = (string) $h['dia_chi'];
            }
            if (trim((string) $local->local_ledger_person_email) === '' && ($h['email'] ?? '') !== '') {
                $update['local_ledger_person_email'] = (string) $h['email'];
            }
            if (count($update) > 1) {
                $wpdb->update($t, $update, ['local_ledger_person_id' => (int) $local->local_ledger_person_id]);
            }
            $pid = (int) $local->local_ledger_person_id;
        } else {
            // CHƯA CÓ: kéo về local từ HTsoft.
            $name = trim((string) ($h['ten'] ?? '')) ?: $phone;
            $wpdb->insert($t, [
                'local_ledger_person_code'    => $code,
                'local_ledger_person_name'    => $name,
                'local_ledger_person_type'    => self::PERSON_TYPE,
                'local_ledger_person_email'   => (string) ($h['email'] ?? ''),
                'local_ledger_person_phone'   => $phone,
                'local_ledger_person_address' => (string) ($h['dia_chi'] ?? ''),
                'local_ledger_person_status'  => 1,
                'local_ledger_person_meta'    => wp_json_encode(['fullname' => $name, 'role' => 'customer'], JSON_UNESCAPED_UNICODE),
                'htsoft_khid'                 => $khid,
                'is_deleted'                  => 0,
                'user_id'                     => (int) get_current_user_id(),
                'created_at'                  => $now,
                'updated_at'                  => $now,
            ]);
            $pid = (int) $wpdb->insert_id;
        }

        self::ensure_wp_user($pid, $phone, $code, $khid);
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$t}` WHERE local_ledger_person_id=%d", $pid));
    }

    /** Tạo/link wp_user theo SĐT, lưu mã + khid vào usermeta. Trả user_wp_id. */
    private static function ensure_wp_user(int $person_id, string $phone, string $code, string $khid): int
    {
        global $wpdb;
        if ($person_id <= 0 || $phone === '' || !class_exists('TGS_WP_User_Helper')) {
            return 0;
        }
        $t = self::person_table();
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$t}` WHERE local_ledger_person_id=%d", $person_id));
        if (!$row) {
            return 0;
        }
        $data = [
            'local_ledger_person_phone' => $phone,
            'local_ledger_person_name'  => (string) $row->local_ledger_person_name,
            'local_ledger_person_email' => (string) $row->local_ledger_person_email,
            'local_ledger_person_type'  => self::PERSON_TYPE,
        ];
        // Tắt mail khi tạo user (khỏi treo SMTP).
        add_filter('pre_wp_mail', '__return_false', 99);
        $uid = TGS_WP_User_Helper::handle_person_wp_user($person_id, $data, true);
        remove_filter('pre_wp_mail', '__return_false', 99);
        if (is_wp_error($uid) || (int) $uid <= 0) {
            return 0;
        }
        $uid = (int) $uid;
        $wpdb->update($t, ['user_wp_id' => $uid], ['local_ledger_person_id' => $person_id]);
        if ($code !== '') {
            update_user_meta($uid, 'htsoft_khcode', $code);
        }
        if ($khid !== '') {
            update_user_meta($uid, 'htsoft_khid', $khid);
        }
        return $uid;
    }

    private static function format(object $p): array
    {
        return [
            'found'       => true,
            'id'          => 'tgs_' . $p->local_ledger_person_id,
            'tgs_person_id' => (int) $p->local_ledger_person_id,
            'code'        => (string) ($p->local_ledger_person_code ?? ''),
            'htsoft_khid' => (string) ($p->htsoft_khid ?? ''),
            'name'        => (string) ($p->local_ledger_person_name ?? ''),
            'phone'       => (string) ($p->local_ledger_person_phone ?? ''),
            'email'       => (string) ($p->local_ledger_person_email ?? ''),
            'address'     => (string) ($p->local_ledger_person_address ?? ''),
            'tax_code'    => (string) ($p->local_ledger_person_tax_code ?? ''),
            'user_wp_id'  => (int) ($p->user_wp_id ?? 0),
        ];
    }

    /* ------------------------------------------------------------- public API */

    /**
     * Resolve 1 SĐT. Trả:
     *  ['found'=>true, ...customer...]  nếu có (local hoặc kéo từ HTsoft)
     *  ['found'=>false, 'phone'=>...]   nếu cả 2 đều không có (frontend hiện "Tạo khách").
     */
    public static function resolve(string $phone): array
    {
        $phone = self::clean_phone($phone);
        if ($phone === '') {
            return ['found' => false, 'phone' => ''];
        }
        $local = self::find_local_by_phone($phone);

        // Hỏi HTsoft (gốc). Nếu connector chưa sẵn -> dùng local thôi.
        // $search_ok = tra XONG và chắc chắn (không phải lỗi cổng); dùng để phân biệt
        // "HTsoft không có SĐT này" với "không hỏi được HTsoft".
        $h = null;
        $search_ok = false;
        $gw = self::htsoft_down() ? null : self::customer_gateway();
        if ($gw) {
            try {
                $res = $gw->search($phone);
            } catch (\Throwable $e) {
                $res = ['ok' => false];
            }
            if (empty($res['ok'])) {
                self::mark_htsoft_down();
            }
            if (!empty($res['ok'])) {
                $search_ok = true;
                if (!empty($res['items'])) {
                    // Ưu tiên item có DIDONG khớp chính xác.
                    foreach ($res['items'] as $item) {
                        if ((string) ($item['di_dong'] ?? '') === $phone) {
                            $h = $item;
                            break;
                        }
                    }
                    $h = $h ?: $res['items'][0];
                }
            }
        }

        if ($h) {
            $p = self::upsert_from_htsoft($h, $local);
            return self::format($p);
        }
        if ($local) {
            // Đã chọn khách CÓ bên mình nhưng HTsoft chưa có SĐT này. Nếu khách chưa
            // từng có mã HTsoft (code + khid đều trống) và vừa tra chắc chắn rỗng ->
            // ĐẨY LÊN HTsoft tạo mới (lấy tên/địa chỉ/email bên mình), nhận Mã KH, fill lại.
            $has_code = trim((string) $local->local_ledger_person_code) !== ''
                || trim((string) ($local->htsoft_khid ?? '')) !== '';
            if ($search_ok && !$has_code) {
                $created = self::create($phone, [
                    'ten'     => (string) $local->local_ledger_person_name,
                    'dia_chi' => (string) $local->local_ledger_person_address,
                    'email'   => (string) $local->local_ledger_person_email,
                ]);
                if (!empty($created['ok'])) {
                    return $created; // found=true + mã HTsoft mới
                }
            }
            // Cổng lỗi / đã có mã sẵn / tạo thất bại -> vẫn đảm bảo wp_user, trả local như cũ.
            self::ensure_wp_user((int) $local->local_ledger_person_id, $phone, (string) $local->local_ledger_person_code, (string) ($local->htsoft_khid ?? ''));
            $p = self::find_local_by_phone($phone);
            return self::format($p ?: $local);
        }
        return ['found' => false, 'phone' => $phone];
    }

    /**
     * Tạo khách MỚI: HTsoft trước (theo chi nhánh shop) -> ghi local + wp_user.
     * $info = ['ten','dia_chi','email','ngay_sinh','ghi_chu','tax_code','baby_birthdate']
     */
    public static function create(string $phone, array $info): array
    {
        $phone = self::clean_phone($phone);
        if ($phone === '') {
            return ['ok' => false, 'error' => 'Thiếu SĐT'];
        }
        // Shop TẮT đẩy HTsoft, hoặc HTsoft đang không tới được → lưu khách BÊN MÌNH để quầy
        // bán tiếp. Mã KH để trống: lần sau chọn khách này khi HTsoft thông, resolve() tự tạo
        // bên HTsoft và điền mã về (xem nhánh "$search_ok && !$has_code").
        $gw = (self::htsoft_write_on() && !self::htsoft_down()) ? self::customer_gateway() : null;
        if (!$gw) {
            return self::create_local_only($phone, $info);
        }
        $bc = self::branch_context();
        $payload = [
            'di_dong'         => $phone,
            'ten'             => (string) ($info['ten'] ?? ''),
            'dia_chi'         => (string) ($info['dia_chi'] ?? ''),
            'email'           => (string) ($info['email'] ?? ''),
            'ngay_sinh'       => (string) ($info['ngay_sinh'] ?? ''),
            'ghi_chu'         => (string) ($info['ghi_chu'] ?? ''),
            'srid'            => $bc['srid'],
            'code_prefix'     => $bc['prefix'],
            'code_prefix_len' => $bc['prefix_len'],
        ];
        try {
            $r = $gw->create($payload, false);
        } catch (\Throwable $e) {
            $r = ['ok' => false, 'error' => $e->getMessage()];
        }
        if (empty($r['ok'])) {
            // Không tạo được bên HTsoft → không chặn quầy: lưu bên mình, HTsoft bù sau.
            error_log('[TGS POS] Tao khach HTsoft that bai, luu local: ' . (string) ($r['error'] ?? ''));
            self::mark_htsoft_down();
            return self::create_local_only($phone, $info);
        }
        // HTsoft trả về -> ghi local + wp_user, kèm thông tin phụ chỉ lưu bên mình.
        $h = [
            'khid'    => $r['khid'] ?? '',
            'ma'      => $r['ma'] ?? '',
            'ten'     => $payload['ten'] ?: $phone,
            'di_dong' => $phone,
            'dia_chi' => $payload['dia_chi'],
            'email'   => $payload['email'],
        ];
        $p = self::upsert_from_htsoft($h, self::find_local_by_phone($phone));
        // Thông tin phụ HTsoft không cần (ngày sinh bé, MST, note) -> lưu riêng bên mình.
        self::save_local_extras((int) $p->local_ledger_person_id, $info);
        $p = self::find_local_by_phone($phone) ?: $p;
        return ['ok' => true, 'created' => true] + self::format($p);
    }

    /**
     * TRƯỚC KHI ĐẨY ĐƠN: bảo đảm khách của đơn có Mã KH HTsoft.
     *
     * Khách lưu "chỉ bên mình" (lúc HTsoft tắt / không tới được) có Mã KH TRỐNG. Đẩy đơn với mã
     * trống thì HTsoft ghi thành KHÁCH LẺ — mất khách. Hàm này tra HTsoft theo SĐT: có → lấy
     * mã về; chưa có → tạo bên HTsoft (theo chi nhánh shop) rồi điền mã về. Y như lúc thu ngân
     * chọn khách khi HTsoft đang thông.
     *
     * Trả ['action','name','phone','code_before','code']:
     *   guest      khách lẻ / không có SĐT — không làm gì
     *   had_code   đã có mã + KHID HTsoft từ trước
     *   synced     vừa lấy / tạo mã bên HTsoft
     *   unresolved chưa lấy được mã (HTsoft lỗi) — cổng đẩy sẽ tự tra theo SĐT khi đẩy
     */
    public static function ensure_htsoft_code(int $person_id): array
    {
        global $wpdb;
        $t = self::person_table();
        $p = $person_id > 0
            ? $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$t}` WHERE local_ledger_person_id=%d", $person_id))
            : null;
        if (!$p) {
            return ['action' => 'guest', 'name' => '', 'phone' => '', 'code_before' => '', 'code' => ''];
        }
        $phone = self::clean_phone((string) $p->local_ledger_person_phone);
        $code  = trim((string) $p->local_ledger_person_code);
        $out = [
            'action'      => 'guest',
            'name'        => (string) $p->local_ledger_person_name,
            'phone'       => $phone,
            'code_before' => $code,
            'code'        => $code,
        ];
        if ($phone === '' || strtoupper($code) === 'CUS-GUEST') {
            return $out;
        }
        if ($code !== '' && trim((string) ($p->htsoft_khid ?? '')) !== '') {
            $out['action'] = 'had_code';
            return $out;
        }

        self::$force = true;
        try {
            self::resolve($phone);
        } catch (\Throwable $e) {
            error_log('[TGS POS] ensure_htsoft_code loi: ' . $e->getMessage());
        } finally {
            self::$force = false;
        }
        $p2 = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$t}` WHERE local_ledger_person_id=%d", $person_id));
        $new_code = $p2 ? trim((string) $p2->local_ledger_person_code) : $code;
        $new_khid = $p2 ? trim((string) ($p2->htsoft_khid ?? '')) : '';
        $out['code']   = $new_code;
        $out['action'] = ($new_code !== '' && $new_khid !== '') ? 'synced' : 'unresolved';
        return $out;
    }

    /** Tạo khách CHỈ bên mình (chưa có mã HTsoft). Dùng khi HTsoft tắt / không tới được. */
    private static function create_local_only(string $phone, array $info): array
    {
        $local = self::find_local_by_phone($phone);
        $p = self::upsert_from_htsoft([
            'khid'    => '',
            'ma'      => '',
            'ten'     => trim((string) ($info['ten'] ?? '')) ?: $phone,
            'di_dong' => $phone,
            'dia_chi' => (string) ($info['dia_chi'] ?? ''),
            'email'   => (string) ($info['email'] ?? ''),
        ], $local);
        if (!$p) {
            return ['ok' => false, 'error' => 'Chưa lưu được khách hàng. Vui lòng thử lại.'];
        }
        self::save_local_extras((int) $p->local_ledger_person_id, $info);
        $p = self::find_local_by_phone($phone) ?: $p;
        return ['ok' => true, 'created' => !$local, 'existing' => (bool) $local, 'local_only' => true] + self::format($p);
    }

    /** Lưu các trường phụ chỉ có bên mình (không đẩy HTsoft). */
    private static function save_local_extras(int $person_id, array $info): void
    {
        global $wpdb;
        if ($person_id <= 0) {
            return;
        }
        $t = self::person_table();
        $cols = $wpdb->get_col("SHOW COLUMNS FROM `{$t}`");
        $set = [];
        if (in_array('local_ledger_person_tax_code', $cols, true) && ($info['tax_code'] ?? '') !== '') {
            $set['local_ledger_person_tax_code'] = (string) $info['tax_code'];
        }
        if (in_array('local_ledger_person_baby_birthdate', $cols, true) && ($info['baby_birthdate'] ?? '') !== '') {
            $set['local_ledger_person_baby_birthdate'] = (string) $info['baby_birthdate'];
        }
        if (in_array('local_ledger_person_note', $cols, true) && ($info['ghi_chu'] ?? '') !== '') {
            $set['local_ledger_person_note'] = (string) $info['ghi_chu'];
        }
        if ($set) {
            $wpdb->update($t, $set, ['local_ledger_person_id' => $person_id]);
        }
    }

    /* ------------------------------------------------------------------ ajax */

    public static function ajax_resolve()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');
        @set_time_limit(0);
        $phone = sanitize_text_field($_POST['phone'] ?? '');
        wp_send_json_success(self::resolve($phone));
    }

    public static function ajax_create()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');
        @set_time_limit(0);
        $phone = sanitize_text_field($_POST['phone'] ?? '');
        $info = [
            'ten'            => sanitize_text_field($_POST['name'] ?? ''),
            'dia_chi'        => sanitize_text_field($_POST['address'] ?? ''),
            'email'          => sanitize_email($_POST['email'] ?? ''),
            'ngay_sinh'      => sanitize_text_field($_POST['ngay_sinh'] ?? ''),
            'ghi_chu'        => sanitize_textarea_field($_POST['note'] ?? ''),
            'tax_code'       => sanitize_text_field($_POST['tax_code'] ?? ''),
            'baby_birthdate' => sanitize_text_field($_POST['baby_birthdate'] ?? ''),
        ];
        $r = self::create($phone, $info);
        if (empty($r['ok'])) {
            wp_send_json_error(['message' => $r['error'] ?? 'Tạo khách thất bại.']);
        }
        wp_send_json_success($r);
    }
}

// Initialize
TGS_POS_HTsoft_Customer_Sync::init();
