<?php
/**
 * DỊCH VỤ CHUYỂN QUỸ (phiếu chuyển tiền mặt/ngân hàng giữa chi nhánh) — ĐỘC LẬP, KHÔNG dùng HTsoft.
 * Độc lập với hệ quỹ két cũ (global_money_voucher).
 *
 * Bảng: wp_global_cash_transfer (migration 2026_09_19_000500).
 * Danh mục lấy từ PHẦN MỀM KẾ TOÁN (Docker, qua Cổng kế toán — TGS_Acc_Api_Client của đúng blog):
 *   - chi nhánh  : GET /api/v1/branches       (mã chi nhánh = mã gửi sang kế toán, = wp_blogs.tgs_site_code của shop);
 *   - ngân hàng  : GET /api/v1/bank-accounts  (mã tài khoản ngân hàng → tài khoản 112 chi tiết bên kế toán);
 *   - lý do chi / thu: GET /api/v1/posting/reasons (kind payment / receipt).
 * Cột srid_from / srid_to, nhid_from / nhid_to (tên cũ từ thời HTsoft) nay lưu MÃ chi nhánh / mã ngân hàng của kế toán.
 *
 * Luồng: lập phiếu (Chờ kế toán xác nhận) → cầu nối gửi kế toán status "sent" (Nợ 11319 / Có tiền nơi chuyển) → KẾ TOÁN
 * xác nhận đã nhận tiền ở ACC14 (nhân viên cửa hàng không xác nhận) → màn danh sách đọc lại xác nhận, khoá sửa phiếu.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Cash_Transfer_Service
{
    const ST_PENDING = 0;
    const ST_APPROVED = 1; // phiếu cũ đã duyệt bên HTsoft (trước khi dùng độc lập)

    /** Mặc định form (user tự đổi sau) */
    const DEFAULT_BRANCH_CODE = '26000';
    const DEFAULT_REASON = 'CPCT';      // lý do chi — Phiếu Chi chuyển tiền
    const DEFAULT_RECV_REASON = 'TPCT'; // lý do thu — Phiếu Thu chuyển tiền

    /** Giữ danh mục kế toán trong bộ nhớ đệm (giây). */
    const CATALOG_TTL = 600;

    public static function table(): string
    {
        global $wpdb;
        return $wpdb->base_prefix . 'global_cash_transfer';
    }

    /** Mã chi nhánh của site hiện tại (wp_blogs.tgs_site_code = mã chi nhánh bên kế toán); null nếu chưa khai. */
    public static function current_branch_code(): ?string
    {
        global $wpdb;
        static $cache = [];
        $blog = (int) get_current_blog_id();
        if (!array_key_exists($blog, $cache)) {
            $code = null;
            if ($wpdb->get_var("SHOW COLUMNS FROM {$wpdb->blogs} LIKE 'tgs_site_code'")) {
                $code = trim((string) $wpdb->get_var($wpdb->prepare("SELECT tgs_site_code FROM {$wpdb->blogs} WHERE blog_id = %d", $blog)));
            }
            $cache[$blog] = $code !== null && $code !== '' ? $code : null;
        }
        return $cache[$blog];
    }

    /** @deprecated Tên cũ thời HTsoft (SRID) — nay là mã chi nhánh của site. */
    public static function current_srid(): ?string
    {
        return self::current_branch_code();
    }

    /**
     * Client kế toán của blog đang mở.
     * [2026-11-26 Võ Hoàng] Cổng kế toán mới nối mỗi blog một tenant (khoá riêng / khoá cài đặt + X-OKT-Blog) → for_blog(); cổng cũ
     * không có for_blog thì client mặc định như trước. null = chưa có cổng.
     */
    private static function client()
    {
        if (!class_exists('TGS_Acc_Api_Client')) {
            return null;
        }
        return method_exists('TGS_Acc_Api_Client', 'for_blog') ? TGS_Acc_Api_Client::for_blog(get_current_blog_id()) : new TGS_Acc_Api_Client();
    }

    /** Đã nối phần mềm kế toán (Cổng kế toán có địa chỉ + khoá API cho blog này). */
    public static function accounting_ready(): bool
    {
        $c = self::client();
        if ($c && method_exists($c, 'ready')) {
            return (bool) $c->ready();
        }
        return class_exists('TGS_Acc_Config') && TGS_Acc_Config::ready();
    }

    /**
     * Đọc một danh mục bên kế toán, giữ đệm CATALOG_TTL giây (lỗi thì không đệm, trả []).
     * [2026-11-26 Võ Hoàng] Khoá đệm theo kết nối của BLOG (identity(): URL + khoá + X-OKT-Blog — không lộ khoá), trước là
     * md5(URL) dùng chung mọi blog → shop này đọc nhầm chi nhánh / ngân hàng / lý do của tenant shop khác.
     */
    private static function erp_catalog(string $path): array
    {
        static $mem = [];
        $blog = (int) get_current_blog_id();
        if (isset($mem[$blog][$path])) {
            return $mem[$blog][$path];
        }
        if (!self::accounting_ready()) {
            return [];
        }
        $client = self::client();
        $conn = method_exists($client, 'identity') ? (string) $client->identity()
            : (class_exists('TGS_Acc_Config') ? (string) TGS_Acc_Config::url() : '') . '|blog:' . $blog;
        $key = 'tgs_pos_ct_erp_' . md5($conn . '|' . $path);
        $rows = get_site_transient($key);
        if (!is_array($rows)) {
            $res = $client->quick_get($path);
            if (is_wp_error($res)) {
                return [];
            }
            $rows = (array) $res['data'];
            set_site_transient($key, $rows, self::CATALOG_TTL);
        }
        return $mem[$blog][$path] = $rows;
    }

    /** Danh mục tài khoản ngân hàng bên kế toán (đang dùng). id = code (mã ngân hàng bên kế toán). */
    public static function banks(): array
    {
        $out = [];
        foreach (self::erp_catalog('/api/v1/bank-accounts') as $r) {
            if (empty($r['isActive'])) {
                continue;
            }
            $code = (string) $r['code'];
            $out[] = [
                'id' => $code,
                'code' => $code,
                'name' => trim((string) ($r['bankName'] ?? '')) ?: $code,
                'acc_number' => (string) ($r['accountNo'] ?? ''),
                'acc_owner' => (string) ($r['holder'] ?? ''),
            ];
        }
        usort($out, static function ($a, $b) { return strcmp($a['code'], $b['code']); });
        return $out;
    }

    /** Danh mục chi nhánh bên kế toán (đang dùng). srid = code (mã chi nhánh). */
    public static function branches(): array
    {
        $out = [];
        foreach (self::erp_catalog('/api/v1/branches') as $r) {
            if (isset($r['isActive']) && !$r['isActive']) {
                continue;
            }
            $code = (string) $r['code'];
            $out[] = [
                'srid' => $code,
                'code' => $code,
                'name' => trim((string) ($r['name'] ?? '')) ?: $code,
            ];
        }
        usort($out, static function ($a, $b) { return strcmp($a['code'], $b['code']); });
        return $out;
    }

    /** Danh mục LÝ DO bên kế toán: 'C' = lý do chi (payment), 'T' = lý do thu (receipt); rỗng → form dùng CPCT/TPCT. */
    public static function reasons(string $ldtid): array
    {
        $kind = $ldtid === 'T' ? 'receipt' : 'payment';
        $out = [];
        foreach (self::erp_catalog('/api/v1/posting/reasons') as $r) {
            if (($r['kind'] ?? '') === $kind && !empty($r['isActive'])) {
                $out[] = ['code' => (string) $r['code'], 'name' => (string) ($r['name'] ?? '')];
            }
        }
        usort($out, static function ($a, $b) { return strcmp($a['code'], $b['code']); });
        return $out;
    }

    /** Ca theo giờ: trước 12h = Sáng, còn lại Chiều (không có ca tối). */
    public static function shift_now(): string
    {
        return ((int) current_time('H') < 12) ? 'Sáng' : 'Chiều';
    }

    public static function status_label(int $status): string
    {
        return $status === self::ST_APPROVED ? 'Đã duyệt' : 'Chờ kế toán xác nhận';
    }

    public static function status_class(int $status): string
    {
        return $status === self::ST_APPROVED
            ? 'bg-emerald-100 text-emerald-800'
            : 'bg-amber-100 text-amber-800';
    }

    /**
     * Mã phiếu mới: <MÃ CHI NHÁNH SITE> + BT + NGẪU NHIÊN, tổng 12 ký tự (giữ định dạng cũ); site chưa có mã → "CT".
     */
    public static function next_code(): string
    {
        global $wpdb;
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) self::current_branch_code())) ?: 'CT';
        $prefix = substr($prefix, 0, 6);                 // chừa chỗ cho "BT" + ngẫu nhiên
        $randLen = max(4, 12 - strlen($prefix) - 2);     // "BT" = 2 ký tự
        $table = self::table();
        for ($i = 0; $i < 12; $i++) {
            $rand = strtoupper(substr(md5(uniqid('', true) . $i), 0, $randLen));
            $code = substr($prefix . 'BT' . $rand, 0, 12);
            $exists = $wpdb->get_var($wpdb->prepare("SELECT ct_id FROM {$table} WHERE ct_code=%s LIMIT 1", $code));
            if (!$exists) {
                return $code;
            }
        }
        return substr($prefix . 'BT' . strtoupper(substr(md5(uniqid('', true)), 0, 8)), 0, 12);
    }

    /**
     * Phiếu do cửa hàng đang mở lập. Chỉ nơi lập được sửa: shop gửi / nhận khác chỉ xem.
     * [2026-12-20 Johnny Chu - Chu Hoàng Anh] Bảng phiếu dùng chung cả mạng; trước đây chỉ cần biết ct_id là sửa được phiếu shop khác.
     */
    private static function issued_here(array $row): bool
    {
        return (int) ($row['issuer_blog_id'] ?? 0) === (int) get_current_blog_id();
    }

    /**
     * Danh sách phiếu của cửa hàng hiện tại: phiếu mình lập + phiếu có chi nhánh mình là bên gửi / nhận.
     * Site chưa có mã chi nhánh → chỉ phiếu mình lập (trước 20/12/2026 trả về phiếu của cả mạng).
     */
    public static function list_transfers(array $filters = [], int $limit = 200, int $offset = 0, &$total = null): array
    {
        global $wpdb;
        $table = self::table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            $total = 0;
            return [];
        }

        $code = self::current_branch_code();
        $where = ['is_deleted = 0'];
        $args = [(int) get_current_blog_id()];
        if ($code) {
            $where[] = '(issuer_blog_id = %d OR branch_from_code = %s OR branch_to_code = %s)';
            $args[] = $code;
            $args[] = $code;
        } else {
            $where[] = 'issuer_blog_id = %d';
        }
        $where_sql = implode(' AND ', $where);
        $sql = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY transfer_date DESC, ct_id DESC";
        $rows = $wpdb->get_results($wpdb->prepare($sql, $args), ARRAY_A) ?: [];

        $today = current_time('Y-m-d');
        $rows = array_map(static function ($r) use ($today) {
            $st = (int) ($r['status'] ?? 0);
            $r['status_label'] = self::status_label($st);
            $r['status_class'] = self::status_class($st);
            $r['from_label'] = trim((string) ($r['branch_from_name'] ?: $r['branch_from_code']));
            $r['to_label'] = trim((string) ($r['branch_to_name'] ?: $r['branch_to_code']));
            $r['from_bank_label'] = trim((string) ($r['nh_code_from'] ? ($r['nh_code_from'] . ' - ' . $r['nh_name_from']) : ''));
            $r['to_bank_label'] = trim((string) ($r['nh_code_to'] ? ($r['nh_code_to'] . ' - ' . $r['nh_name_to']) : ''));
            $r['amount_fmt'] = number_format((float) ($r['amount'] ?? 0), 0, ',', '.') . 'đ';
            $r['can_edit'] = self::issued_here($r)
                && $st === self::ST_PENDING
                && (int) ($r['approved'] ?? 0) === 0
                && (string) ($r['transfer_date'] ?? '') === $today;
            return $r;
        }, $rows);

        // Phiếu đang chờ: kế toán đã xác nhận nhận tiền bên phần mềm kế toán chưa (đã xác nhận → khoá sửa).
        $confirmed = self::accounting_confirmations(array_filter($rows, static function ($r) {
            return (int) ($r['status'] ?? 0) === self::ST_PENDING;
        }));
        foreach ($rows as &$r) {
            $c = $confirmed[(int) $r['ct_id']] ?? null;
            if ($c) {
                $r['status_label'] = 'Kế toán đã xác nhận';
                $r['status_class'] = self::status_class(self::ST_APPROVED);
                $r['can_edit'] = false;
                $r['approved_by'] = (string) ($c['confirmedBy'] ?? '');
                $at = strtotime((string) ($c['confirmedAt'] ?? ''));
                $r['approved_date'] = $at ? wp_date('Y-m-d H:i', $at) : '';
            }
        }
        unset($r);

        // Lọc phía PHP (như trang cũ) cho các ô "Lọc..." trên lưới
        $filters = array_filter($filters, static function ($v) {
            return trim((string) $v) !== '';
        });
        if ($filters) {
            $rows = array_values(array_filter($rows, static function ($row) use ($filters) {
                $map = [
                    'code' => $row['ct_code'] ?? '',
                    'from' => $row['from_label'] ?? '',
                    'to' => $row['to_label'] ?? '',
                    'status' => $row['status_label'] ?? '',
                    'date' => $row['transfer_date'] ?? '',
                ];
                foreach ($filters as $k => $needle) {
                    if (!isset($map[$k])) {
                        continue;
                    }
                    $hay = mb_strtolower(remove_accents((string) $map[$k]));
                    $nd = mb_strtolower(remove_accents((string) $needle));
                    if (mb_strpos($hay, $nd) === false) {
                        return false;
                    }
                }
                return true;
            }));
        }

        $total = count($rows);
        return array_slice($rows, max(0, $offset), max(1, $limit));
    }

    /**
     * Xác nhận nhận tiền của KẾ TOÁN (phần mềm kế toán, ACC14) cho các phiếu chuyển tiền: nhân viên cửa hàng không xác
     * nhận, kế toán đối chiếu quỹ / sao kê rồi xác nhận bên kế toán. Đọc qua Cổng kế toán (khoá chứng từ
     * btsoft:{blog lập}:cash_transfer:{ct_id}); chưa nối / kế toán không trả lời → coi như chưa xác nhận. Chỉ lấy xác
     * nhận còn khớp nội dung (valid).
     * @return array [ct_id => ['confirmedBy', 'confirmedAt', …]]
     */
    public static function accounting_confirmations(array $rows): array
    {
        if (!$rows || !self::accounting_ready()) {
            return [];
        }
        $keys = [];
        foreach ($rows as $r) {
            $keys['btsoft:' . (int) ($r['issuer_blog_id'] ?? 0) . ':cash_transfer:' . (int) $r['ct_id']] = (int) $r['ct_id'];
        }
        $res = self::client()->receipt_confirmations(array_keys($keys));
        if (is_wp_error($res)) {
            return [];
        }
        $out = [];
        foreach ($res as $key => $c) {
            if (isset($keys[$key]) && !empty($c['valid'])) {
                $out[$keys[$key]] = $c;
            }
        }
        return $out;
    }

    /** Chỉ phiếu do cửa hàng này lập hôm nay, đang chờ và kế toán chưa xác nhận nhận tiền mới được sửa. */
    public static function get_editable_transfer(int $ct_id): ?array
    {
        global $wpdb;
        $table = self::table();
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE ct_id = %d AND is_deleted = 0 LIMIT 1",
            $ct_id
        ), ARRAY_A);
        if (!$row || !self::issued_here($row)) {
            return null;
        }

        $is_editable = (int) ($row['status'] ?? 0) === self::ST_PENDING
            && (int) ($row['approved'] ?? 0) === 0
            && (string) ($row['transfer_date'] ?? '') === current_time('Y-m-d')
            && !self::accounting_confirmations([$row]); // kế toán đã xác nhận nhận tiền thì khoá sửa

        return $is_editable ? $row : null;
    }

    /** Bootstrap cho form tạo phiếu: mặc định + danh mục (từ phần mềm kế toán). */
    public static function bootstrap(): array
    {
        $branches = self::branches();
        $banks = self::banks();

        // Chi nhánh gửi mặc định = chi nhánh của site (tgs_site_code), không có thì 26000.
        $from = null;
        foreach ([self::current_branch_code(), self::DEFAULT_BRANCH_CODE] as $want) {
            foreach ($want ? $branches : [] as $b) {
                if (strcasecmp($b['code'], $want) === 0) {
                    $from = $b;
                    break 2;
                }
            }
        }

        $default_date = current_time('Y-m-d');
        $default_description = $from
            ? $from['code'] . ' ' . $from['name'] . ' nộp tiền doanh số ngày '
                . wp_date('d/m/Y', strtotime($default_date . ' 12:00:00'))
            : '';

        // Phiếu mới không tự chọn ngân hàng gửi/nhận; nhân viên chọn đúng
        // tài khoản thực tế hoặc để trống ngân hàng gửi khi rút tiền mặt.

        // Danh mục lý do (fallback tối thiểu nếu chưa nối kế toán để select vẫn có mặc định)
        $reasons_chi = self::reasons('C');
        if (!$reasons_chi) {
            $reasons_chi = [['code' => 'CPCT', 'name' => 'Phiếu Chi chuyển tiền']];
        }
        $reasons_thu = self::reasons('T');
        if (!$reasons_thu) {
            $reasons_thu = [['code' => 'TPCT', 'name' => 'Phiếu Thu chuyển tiền']];
        }

        return [
            'branches' => $branches,
            'banks' => $banks,
            'reasons_chi' => $reasons_chi,
            'reasons_thu' => $reasons_thu,
            'accounting_ready' => self::accounting_ready(),
            'defaults' => [
                'from_srid' => $from['code'] ?? '',
                'from_code' => $from['code'] ?? '',
                'from_bank_id' => '',
                'from_bank_code' => '',
                'recv_bank_id' => '',
                'recv_bank_code' => '',
                'reason_code' => self::DEFAULT_REASON,
                'recv_reason_code' => self::DEFAULT_RECV_REASON,
                'shift' => self::shift_now(),
                'date' => $default_date,
                'description' => $default_description,
                'code_preview' => self::next_code(),
            ],
            'shifts' => ['Sáng', 'Chiều'],
        ];
    }

    /**
     * Kiểm + chuẩn hoá dữ liệu form theo danh mục kế toán. $payload: from_srid / from_code, to_srid / to_code (mã chi
     * nhánh), from_bank_id / to_bank_id (mã ngân hàng), reason_code, recv_reason_code, amount, shift, description.
     * @return array|string mảng cột để ghi, hoặc thông báo lỗi
     */
    private static function normalize(array $payload)
    {
        $amount = (float) ($payload['amount'] ?? 0);
        if ($amount <= 0) {
            return 'Số tiền phải lớn hơn 0.';
        }
        $from_code = trim((string) (($payload['from_srid'] ?? '') ?: ($payload['from_code'] ?? '')));
        $to_code = trim((string) (($payload['to_srid'] ?? '') ?: ($payload['to_code'] ?? '')));
        if ($from_code === '' || $to_code === '') {
            return 'Chưa chọn chi nhánh gửi/nhận.';
        }
        if (strcasecmp($from_code, $to_code) === 0) {
            return 'Chi nhánh gửi và nhận đang trùng nhau.';
        }

        $branches = [];
        foreach (self::branches() as $b) {
            $branches[strtoupper($b['code'])] = $b;
        }
        $from_b = $branches[strtoupper($from_code)] ?? null;
        $to_b = $branches[strtoupper($to_code)] ?? null;
        if (!$from_b || !$to_b) {
            return self::accounting_ready()
                ? 'Chi nhánh ' . (!$from_b ? $from_code : $to_code) . ' không có trong danh mục chi nhánh của phần mềm kế toán.'
                : 'Chưa nối phần mềm kế toán (Cổng kế toán → Cài đặt) nên chưa có danh mục chi nhánh.';
        }

        $banks = [];
        foreach (self::banks() as $bk) {
            $banks[strtoupper($bk['code'])] = $bk;
        }
        $from_bank_code = trim((string) ($payload['from_bank_id'] ?? ''));
        $to_bank_code = trim((string) ($payload['to_bank_id'] ?? ''));
        $from_bank = $from_bank_code !== '' ? ($banks[strtoupper($from_bank_code)] ?? null) : null;
        $to_bank = $to_bank_code !== '' ? ($banks[strtoupper($to_bank_code)] ?? null) : null;
        if (($from_bank_code !== '' && !$from_bank) || ($to_bank_code !== '' && !$to_bank)) {
            return 'Ngân hàng ' . ($from_bank_code !== '' && !$from_bank ? $from_bank_code : $to_bank_code) . ' không có trong danh mục tài khoản ngân hàng của phần mềm kế toán.';
        }

        return [
            'srid_from' => $from_b['code'],
            'srid_to' => $to_b['code'],
            'branch_from_code' => $from_b['code'],
            'branch_from_name' => $from_b['name'],
            'branch_to_code' => $to_b['code'],
            'branch_to_name' => $to_b['name'],
            'nhid_from' => $from_bank['code'] ?? '',
            'nh_code_from' => $from_bank['code'] ?? '',
            'nh_name_from' => $from_bank['name'] ?? '',
            'nhid_to' => $to_bank['code'] ?? '',
            'nh_code_to' => $to_bank['code'] ?? '',
            'nh_name_to' => $to_bank['name'] ?? '',
            // Có ngân hàng rút / nộp thì không phải tiền mặt.
            'paid_by_cash' => $from_bank ? 0 : 1,
            'received_by_cash' => $to_bank ? 0 : 1,
            'reason_code' => sanitize_text_field((string) (($payload['reason_code'] ?? '') ?: self::DEFAULT_REASON)),
            'recv_reason_code' => sanitize_text_field((string) (($payload['recv_reason_code'] ?? '') ?: self::DEFAULT_RECV_REASON)),
            'amount' => $amount,
            // Phiếu chuyển tiền luôn lập theo ngày hiện tại; không nhận ngày do trình duyệt gửi lên.
            'transfer_date' => current_time('Y-m-d'),
            'shift_code' => sanitize_text_field((string) (($payload['shift'] ?? '') ?: self::shift_now())),
            'description' => sanitize_text_field((string) ($payload['description'] ?? '')),
        ];
    }

    /** Lưu phiếu chuyển tiền (Chờ kế toán xác nhận). Cầu nối kế toán gửi sang phần mềm kế toán. */
    public static function save_transfer(array $payload): array
    {
        global $wpdb;
        $data = self::normalize($payload);
        if (is_string($data)) {
            return ['ok' => false, 'message' => $data];
        }

        $now = current_time('mysql');
        $uid = (int) get_current_user_id() ?: null;
        $user = wp_get_current_user();
        $code = self::next_code();

        $row = array_merge($data, [
            'ct_code' => $code,
            'issuer_blog_id' => (int) get_current_blog_id(),
            'currency' => 'VND',
            'exchange_rate' => 1,
            'nv_name' => $user ? ($user->display_name ?: $user->user_login) : '',
            'status' => self::ST_PENDING,
            'approved' => 0,
            'push_status' => '',
            'created_by' => $uid,
            'created_at' => $now,
            'updated_at' => $now,
            'is_deleted' => 0,
        ]);

        if ($wpdb->insert(self::table(), $row) === false) {
            return ['ok' => false, 'message' => 'Lưu phiếu thất bại: ' . $wpdb->last_error];
        }
        $ct_id = (int) $wpdb->insert_id;

        return ['ok' => true, 'ct_id' => $ct_id, 'code' => $code, 'message' => 'Đã lưu phiếu ' . $code . ' (Chờ kế toán xác nhận).'];
    }

    /** Cập nhật phiếu còn được phép sửa; điều kiện luôn được kiểm lại ở server. */
    public static function update_transfer(int $ct_id, array $payload): array
    {
        global $wpdb;
        $current = self::get_editable_transfer($ct_id);
        if (!$current) {
            return ['ok' => false, 'message' => 'Chỉ sửa được phiếu do cửa hàng này lập hôm nay, đang chờ và kế toán chưa xác nhận nhận tiền.'];
        }
        $data = self::normalize($payload);
        if (is_string($data)) {
            return ['ok' => false, 'message' => $data];
        }
        $data['updated_at'] = current_time('mysql');

        if ($wpdb->update(self::table(), $data, ['ct_id' => $ct_id]) === false) {
            return ['ok' => false, 'message' => 'Cập nhật phiếu thất bại: ' . $wpdb->last_error];
        }
        return ['ok' => true, 'ct_id' => $ct_id, 'message' => 'Đã cập nhật phiếu ' . $current['ct_code'] . '.'];
    }
}
