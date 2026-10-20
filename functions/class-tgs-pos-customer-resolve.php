<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * TÌM / TẠO khách hàng POS theo SĐT (local_ledger_person).
 *
 *  - Mỗi khi chọn/khớp 1 khách → đảm bảo có wp_user (tạo/link theo SĐT).
 *  - Tạo mới: ghi local + wp_user, kèm thông tin phụ (MST, ngày sinh bé, ghi chú).
 *
 * Hàm tái dùng: resolve($phone), create($phone,$info). AJAX: tgs_pos_customer_resolve / _create.
 */
class TGS_POS_Customer_Resolve
{
    const PERSON_TYPE = 2; // = TGS_PERSON_TYPE_CUSTOMER

    public static function init()
    {
        add_action('wp_ajax_tgs_pos_customer_resolve', [__CLASS__, 'ajax_resolve']);
        add_action('wp_ajax_tgs_pos_customer_create', [__CLASS__, 'ajax_create']);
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

    /**
     * Ghi 1 khách vào local: đã có → chỉ điền các ô đang TRỐNG; chưa có → thêm mới. Rồi đảm bảo wp_user.
     * $c = ['ten','di_dong','dia_chi','email']. Trả row local (object).
     */
    private static function save_local(array $c, ?object $local): ?object
    {
        global $wpdb;
        $t = self::person_table();
        $now = current_time('mysql');
        $phone = (string) ($c['di_dong'] ?? '');

        if ($local) {
            $update = ['updated_at' => $now];
            if (trim((string) $local->local_ledger_person_name) === '' && ($c['ten'] ?? '') !== '') {
                $update['local_ledger_person_name'] = (string) $c['ten'];
            }
            if (trim((string) $local->local_ledger_person_address) === '' && ($c['dia_chi'] ?? '') !== '') {
                $update['local_ledger_person_address'] = (string) $c['dia_chi'];
            }
            if (trim((string) $local->local_ledger_person_email) === '' && ($c['email'] ?? '') !== '') {
                $update['local_ledger_person_email'] = (string) $c['email'];
            }
            if (count($update) > 1) {
                $wpdb->update($t, $update, ['local_ledger_person_id' => (int) $local->local_ledger_person_id]);
            }
            $pid = (int) $local->local_ledger_person_id;
        } else {
            $name = trim((string) ($c['ten'] ?? '')) ?: $phone;
            $wpdb->insert($t, [
                'local_ledger_person_code'    => '',
                'local_ledger_person_name'    => $name,
                'local_ledger_person_type'    => self::PERSON_TYPE,
                'local_ledger_person_email'   => (string) ($c['email'] ?? ''),
                'local_ledger_person_phone'   => $phone,
                'local_ledger_person_address' => (string) ($c['dia_chi'] ?? ''),
                'local_ledger_person_status'  => 1,
                'local_ledger_person_meta'    => wp_json_encode(['fullname' => $name, 'role' => 'customer'], JSON_UNESCAPED_UNICODE),
                'is_deleted'                  => 0,
                'user_id'                     => (int) get_current_user_id(),
                'created_at'                  => $now,
                'updated_at'                  => $now,
            ]);
            $pid = (int) $wpdb->insert_id;
        }
        if ($pid <= 0) {
            return null;
        }

        self::ensure_wp_user($pid, $phone);
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$t}` WHERE local_ledger_person_id=%d", $pid));
    }

    /** Tạo/link wp_user theo SĐT. Trả user_wp_id. */
    private static function ensure_wp_user(int $person_id, string $phone): int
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
        return $uid;
    }

    private static function format(object $p): array
    {
        return [
            'found'       => true,
            'id'          => 'tgs_' . $p->local_ledger_person_id,
            'tgs_person_id' => (int) $p->local_ledger_person_id,
            'code'        => (string) ($p->local_ledger_person_code ?? ''),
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
     *  ['found'=>true, ...customer...]  nếu có
     *  ['found'=>false, 'phone'=>...]   nếu chưa có (frontend hiện "Tạo khách").
     */
    public static function resolve(string $phone): array
    {
        $phone = self::clean_phone($phone);
        if ($phone === '') {
            return ['found' => false, 'phone' => ''];
        }
        $local = self::find_local_by_phone($phone);
        if (!$local) {
            return ['found' => false, 'phone' => $phone];
        }
        self::ensure_wp_user((int) $local->local_ledger_person_id, $phone);
        $p = self::find_local_by_phone($phone);
        return self::format($p ?: $local);
    }

    /**
     * Tạo khách MỚI (hoặc bổ sung khách đã có cùng SĐT) → ghi local + wp_user.
     * $info = ['ten','dia_chi','email','ngay_sinh','ghi_chu','tax_code','baby_birthdate']
     */
    public static function create(string $phone, array $info): array
    {
        $phone = self::clean_phone($phone);
        if ($phone === '') {
            return ['ok' => false, 'error' => 'Thiếu SĐT'];
        }
        $local = self::find_local_by_phone($phone);
        $p = self::save_local([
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
        return ['ok' => true, 'created' => !$local, 'existing' => (bool) $local] + self::format($p);
    }

    /** Lưu các trường phụ (MST, ngày sinh bé, ghi chú). */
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
        $phone = sanitize_text_field($_POST['phone'] ?? '');
        wp_send_json_success(self::resolve($phone));
    }

    public static function ajax_create()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');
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

TGS_POS_Customer_Resolve::init();
