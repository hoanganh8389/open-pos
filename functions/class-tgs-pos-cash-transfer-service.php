<?php
/**
 * DỊCH VỤ CHUYỂN QUỸ (phiếu chuyển tiền mặt/ngân hàng giữa chi nhánh) — đồng bộ 2 chiều
 * với HTsoft CHUYENTIENSHOWROOM. ĐỘC LẬP với hệ quỹ két cũ (global_money_voucher).
 *
 * Bảng: wp_global_cash_transfer (migration 2026_09_19_000500). Danh mục lấy từ bản đồng bộ
 * HTsoft: ngân hàng {base}htsoft_nganhang, chi nhánh {base}htsoft_chinhanh, site→SRID qua
 * TGS_DM_Site::htsoft_srid().
 *
 * Đợt 1 (bản này): resync ĐỌC từ HTsoft + danh sách + mặc định form + lưu local (chưa đẩy).
 * Đợt 2: đẩy sp_InsertChuyenTienShowRoom khi tạo + công tắc + nút "Đẩy lại".
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Cash_Transfer_Service
{
    const ST_PENDING = 0;
    const ST_APPROVED = 1;

    /** Mặc định form (user tự đổi sau) */
    const DEFAULT_BRANCH_CODE = '26000';
    const DEFAULT_BANK_CODE = 'NHLCI02';
    const DEFAULT_REASON = 'CPCT';      // lý do chi (LDID) — 1111-Phiếu Chi chuyển tiền (chuẩn HTsoft cho chuyển quỹ)
    const DEFAULT_RECV_REASON = 'TPCT'; // lý do thu (LDTID) — 1111-Phiếu Thu chuyển tiền

    public static function table(): string
    {
        global $wpdb;
        return $wpdb->base_prefix . 'global_cash_transfer';
    }

    public static function t_bank(): string
    {
        global $wpdb;
        return $wpdb->base_prefix . 'htsoft_nganhang';
    }

    public static function t_branch(): string
    {
        global $wpdb;
        return $wpdb->base_prefix . 'htsoft_chinhanh';
    }

    /** SRID chi nhánh của site hiện tại (null nếu chưa nối). */
    public static function current_srid(): ?string
    {
        if (class_exists('TGS_DM_Site') && method_exists('TGS_DM_Site', 'htsoft_srid')) {
            $srid = TGS_DM_Site::htsoft_srid(get_current_blog_id());
            return $srid ? trim($srid) : null;
        }
        return null;
    }

    /** Danh mục ngân hàng đã đồng bộ (id/code/name/số TK). */
    public static function banks(): array
    {
        global $wpdb;
        $t = self::t_bank();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return [];
        }
        $rows = $wpdb->get_results("SELECT ID, Code, Name, AccNumber, AccOwner, Account FROM {$t} ORDER BY Code ASC", ARRAY_A) ?: [];
        return array_map(static function ($r) {
            return [
                'id' => (string) $r['ID'],
                'code' => (string) $r['Code'],
                'name' => (string) $r['Name'],
                'acc_number' => (string) ($r['AccNumber'] ?? ''),
                'acc_owner' => (string) ($r['AccOwner'] ?? ''),
            ];
        }, $rows);
    }

    /** Danh mục chi nhánh đã đồng bộ (srid/code/tên). */
    public static function branches(): array
    {
        global $wpdb;
        $t = self::t_branch();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return [];
        }
        // SHOWROOM/htsoft_chinhanh: TEN = mã chi nhánh (26000/CNTEST…), CompanyName = tên công ty.
        $rows = $wpdb->get_results("SELECT SRID, TEN, CompanyName FROM {$t} ORDER BY TEN ASC", ARRAY_A) ?: [];
        return array_map(static function ($r) {
            $code = (string) $r['TEN'];
            $name = trim((string) ($r['CompanyName'] ?? ''));
            return [
                'srid' => (string) $r['SRID'],
                'code' => $code,
                'name' => $name !== '' ? $name : $code,
            ];
        }, $rows);
    }

    /**
     * Danh mục LÝ DO từ HTsoft theo loại: LDTID='C' (lý do CHI), 'T' (lý do THU).
     * Đọc live qua connector; connector tắt → mảng rỗng (form dùng fallback CPQL/TPCT).
     */
    public static function reasons(string $ldtid): array
    {
        $client = self::client();
        if (!$client) {
            return [];
        }
        try {
            $rows = $client->queryAll(
                "SELECT CODE, TEN FROM LYDO WHERE LDTID=? AND STATUS=1 ORDER BY CODE",
                [$ldtid]
            );
        } catch (\Throwable $e) {
            return [];
        }
        return array_map(static function ($r) {
            return ['code' => (string) $r['CODE'], 'name' => trim((string) ($r['TEN'] ?? ''))];
        }, $rows);
    }

    /** Ca theo giờ: trước 12h = Sáng, còn lại Chiều (không có ca tối). */
    public static function shift_now(): string
    {
        return ((int) current_time('H') < 12) ? 'Sáng' : 'Chiều';
    }

    public static function status_label(int $status): string
    {
        return $status === self::ST_APPROVED ? 'Đã duyệt' : 'Chờ duyệt';
    }

    public static function status_class(int $status): string
    {
        return $status === self::ST_APPROVED
            ? 'bg-emerald-100 text-emerald-800'
            : 'bg-amber-100 text-amber-800';
    }

    /**
     * Mã phiếu mới: <MÃ SHOP> + BT + NGẪU NHIÊN, TỔNG ≤ 12 KÝ TỰ.
     * QUAN TRỌNG: HTsoft CẮT CTSRCode còn 12 ký tự — nếu để phần ngẫu nhiên ở vị trí >12
     * (vd thêm ngày) thì bị cắt mất -> mọi phiếu ra cùng mã -> TRÙNG. Vì vậy phần ngẫu
     * nhiên phải nằm trong 12 ký tự đầu. Mã shop = code_prefix chi nhánh, không có -> "CNTES".
     */
    public static function next_code(): string
    {
        global $wpdb;
        $prefix = 'CNTES';
        if (class_exists('TGS_HTsoft_Branch')) {
            $b = TGS_HTsoft_Branch::current();
            if (!empty($b['code_prefix'])) {
                $prefix = strtoupper((string) $b['code_prefix']);
            }
        }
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

    private static function client()
    {
        if (!class_exists('TGS_HTsoft_Client') || !class_exists('TGS_HTsoft_Config')) {
            return null;
        }
        try {
            return new TGS_HTsoft_Client(TGS_HTsoft_Config::db());
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * ĐỒNG BỘ NGƯỢC từ HTsoft: đọc mọi phiếu chuyển tiền LIÊN QUAN chi nhánh hiện tại
     * (cả chiều gửi + nhận) → upsert vào bảng local theo CTSRCode → cập nhật trạng thái duyệt.
     * Trả ['ok'=>bool, 'synced'=>int, 'message'=>string].
     */
    public static function resync(int $limit = 500): array
    {
        $srid = self::current_srid();
        if (!$srid) {
            return ['ok' => false, 'synced' => 0, 'message' => 'Site chưa nối chi nhánh HTsoft (SRID).'];
        }
        $client = self::client();
        if (!$client) {
            return ['ok' => false, 'synced' => 0, 'message' => 'Chưa bật connector HTsoft.'];
        }

        try {
            $rows = $client->loadCashTransfersBySrid($srid, $limit);
        } catch (\Throwable $e) {
            return ['ok' => false, 'synced' => 0, 'message' => 'Lỗi đọc HTsoft: ' . $e->getMessage()];
        }

        global $wpdb;
        $table = self::table();
        $now = current_time('mysql');
        $blog = (int) get_current_blog_id();
        $n = 0;

        foreach ($rows as $r) {
            $code = trim((string) ($r['CTSRCode'] ?? ''));
            if ($code === '') {
                continue;
            }
            $approved = (int) ($r['Approved'] ?? 0) === 1 ? 1 : 0;
            $data = [
                'htsoft_ctsrid'    => (string) ($r['CTSRID'] ?? ''),
                'htsoft_code'      => $code,
                'srid_from'        => (string) ($r['SRIDFrom'] ?? ''),
                'srid_to'          => (string) ($r['SRIDTo'] ?? ''),
                'branch_from_code' => (string) ($r['BranchFromCode'] ?? ''),
                'branch_from_name' => (string) ($r['BranchFromName'] ?? ''),
                'branch_to_code'   => (string) ($r['BranchToCode'] ?? ''),
                'branch_to_name'   => (string) ($r['BranchToName'] ?? ''),
                'nhid_from'        => (string) ($r['NHID'] ?? ''),
                'nh_code_from'     => (string) ($r['NHCodeFrom'] ?? ''),
                'nh_name_from'     => (string) ($r['NHNameFrom'] ?? ''),
                'nhid_to'          => (string) ($r['NHIDTo'] ?? ''),
                'nh_code_to'       => (string) ($r['NHCodeTo'] ?? ''),
                'nh_name_to'       => (string) ($r['NHNameTo'] ?? ''),
                'paid_by_cash'     => (int) ($r['PaidByCash'] ?? 0) ? 1 : 0,
                'received_by_cash' => (int) ($r['ReceivedByCash'] ?? 0) ? 1 : 0,
                'reason_code'      => (string) ($r['ReasonCode'] ?? ''),
                'recv_reason_code' => (string) ($r['RecvReasonCode'] ?? ''),
                'amount'           => (float) ($r['TongTien'] ?? 0),
                'transfer_date'    => self::date_only((string) ($r['Ngay'] ?? '')),
                'nv_name'          => (string) ($r['NVTen'] ?? ''),
                'description'      => (string) ($r['DienGiai'] ?? ''),
                'status'           => $approved ? self::ST_APPROVED : self::ST_PENDING,
                'approved'         => $approved,
                'approved_by'      => (string) ($r['ApprovedBy'] ?? ''),
                'approved_date'    => self::date_time((string) ($r['ApprovedDate'] ?? '')),
                'message'          => (string) ($r['Message'] ?? ''),
                'htsoft_synced_at' => $now,
                'push_status'      => 'ok',
                'updated_at'       => $now,
            ];

            $existing_id = $wpdb->get_var($wpdb->prepare(
                "SELECT ct_id FROM {$table} WHERE htsoft_code = %s OR ct_code = %s LIMIT 1",
                $code,
                $code
            ));

            if ($existing_id) {
                $wpdb->update($table, $data, ['ct_id' => (int) $existing_id]);
            } else {
                $data['ct_code'] = $code;
                $data['issuer_blog_id'] = $blog;
                $data['created_at'] = $now;
                $data['is_deleted'] = 0;
                $wpdb->insert($table, $data);
            }
            $n++;
        }

        return ['ok' => true, 'synced' => $n, 'message' => 'Đã đồng bộ ' . $n . ' phiếu.'];
    }

    private static function date_only(string $s): ?string
    {
        $s = trim($s);
        if ($s === '') {
            return null;
        }
        return substr($s, 0, 10);
    }

    private static function date_time(string $s): ?string
    {
        $s = trim($s);
        if ($s === '') {
            return null;
        }
        return substr($s, 0, 19);
    }

    /** Danh sách phiếu LIÊN QUAN chi nhánh hiện tại (gửi hoặc nhận). */
    public static function list_transfers(array $filters = [], int $limit = 200, int $offset = 0, &$total = null): array
    {
        global $wpdb;
        $table = self::table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            $total = 0;
            return [];
        }

        $srid = self::current_srid();
        $where = ['is_deleted = 0'];
        $args = [];
        if ($srid) {
            $where[] = '(srid_from = %s OR srid_to = %s)';
            $args[] = $srid;
            $args[] = $srid;
        }
        $where_sql = implode(' AND ', $where);
        $sql = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY transfer_date DESC, ct_id DESC";
        $rows = $wpdb->get_results($args ? $wpdb->prepare($sql, $args) : $sql, ARRAY_A) ?: [];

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
            $r['can_edit'] = $st === self::ST_PENDING
                && (int) ($r['approved'] ?? 0) === 0
                && (string) ($r['transfer_date'] ?? '') === $today;
            return $r;
        }, $rows);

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

    /** Chỉ phiếu hôm nay và chờ duyệt mới được sửa. */
    public static function get_editable_transfer(int $ct_id): ?array
    {
        global $wpdb;
        $table = self::table();
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE ct_id = %d AND is_deleted = 0 LIMIT 1",
            $ct_id
        ), ARRAY_A);
        if (!$row) {
            return null;
        }

        $is_editable = (int) ($row['status'] ?? 0) === self::ST_PENDING
            && (int) ($row['approved'] ?? 0) === 0
            && (string) ($row['transfer_date'] ?? '') === current_time('Y-m-d');

        return $is_editable ? $row : null;
    }

    /** Bootstrap cho form tạo phiếu: mặc định + danh mục. */
    public static function bootstrap(): array
    {
        $branches = self::branches();
        $banks = self::banks();

        // Chi nhánh gửi mặc định = chi nhánh của site (nếu nối), else fill tạm 26000
        $my_srid = self::current_srid();
        $from_srid = '';
        $from_code = '';
        $from_name = '';
        if ($my_srid) {
            foreach ($branches as $b) {
                if (strcasecmp($b['srid'], $my_srid) === 0) {
                    $from_srid = $b['srid'];
                    $from_code = $b['code'];
                    $from_name = $b['name'];
                    break;
                }
            }
        }
        if ($from_srid === '') {
            foreach ($branches as $b) {
                if (strcasecmp($b['code'], self::DEFAULT_BRANCH_CODE) === 0) {
                    $from_srid = $b['srid'];
                    $from_code = $b['code'];
                    $from_name = $b['name'];
                    break;
                }
            }
        }

        $default_date = current_time('Y-m-d');
        $default_description = $from_code !== ''
            ? $from_code . '-' . $from_name . '-Nộp tiền doanh số ngày '
                . wp_date('d/m/Y', strtotime($default_date . ' 12:00:00'))
            : '';

        // NH GỬI để TRỐNG; NH NHẬN mặc định NHLCI02.
        $recv_bank_id = '';
        foreach ($banks as $bk) {
            if (strcasecmp($bk['code'], self::DEFAULT_BANK_CODE) === 0) {
                $recv_bank_id = $bk['id'];
                break;
            }
        }

        // Danh mục lý do (fallback tối thiểu nếu connector tắt để select vẫn có mặc định)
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
            'defaults' => [
                'from_srid' => $from_srid,
                'from_code' => $from_code,
                'from_bank_id' => '',
                'from_bank_code' => '',
                'recv_bank_id' => $recv_bank_id,
                'recv_bank_code' => self::DEFAULT_BANK_CODE,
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
     * Lưu phiếu chuyển quỹ (Đợt 1: chỉ local, trạng thái Chờ duyệt). Đợt 2 sẽ đẩy HTsoft.
     * $payload: from_srid, from_code, to_srid, to_code, from_bank_id, to_bank_id,
     *           reason_code, recv_reason_code, amount, transfer_date, shift, description.
     */
    public static function save_transfer(array $payload): array
    {
        global $wpdb;
        $table = self::table();

        $amount = (float) ($payload['amount'] ?? 0);
        if ($amount <= 0) {
            return ['ok' => false, 'message' => 'Số tiền phải lớn hơn 0.'];
        }
        $from_srid = trim((string) ($payload['from_srid'] ?? ''));
        $to_srid = trim((string) ($payload['to_srid'] ?? ''));
        if ($from_srid === '' || $to_srid === '') {
            return ['ok' => false, 'message' => 'Chưa chọn chi nhánh gửi/nhận.'];
        }
        if (strcasecmp($from_srid, $to_srid) === 0) {
            return ['ok' => false, 'message' => 'Chi nhánh gửi và nhận đang trùng nhau.'];
        }

        $banks = [];
        foreach (self::banks() as $bk) {
            $banks[$bk['id']] = $bk;
        }
        $from_bank = $banks[(string) ($payload['from_bank_id'] ?? '')] ?? null;
        $to_bank = $banks[(string) ($payload['to_bank_id'] ?? '')] ?? null;

        $branches = [];
        foreach (self::branches() as $b) {
            $branches[strtoupper($b['srid'])] = $b;
        }
        $from_b = $branches[strtoupper($from_srid)] ?? null;
        $to_b = $branches[strtoupper($to_srid)] ?? null;

        $now = current_time('mysql');
        $uid = (int) get_current_user_id() ?: null;
        $user = wp_get_current_user();
        $code = self::next_code();

        $row = [
            'ct_code' => $code,
            'issuer_blog_id' => (int) get_current_blog_id(),
            'srid_from' => $from_srid,
            'srid_to' => $to_srid,
            'branch_from_code' => $from_b['code'] ?? (string) ($payload['from_code'] ?? ''),
            'branch_from_name' => $from_b['name'] ?? '',
            'branch_to_code' => $to_b['code'] ?? (string) ($payload['to_code'] ?? ''),
            'branch_to_name' => $to_b['name'] ?? '',
            'nhid_from' => $from_bank['id'] ?? '',
            'nh_code_from' => $from_bank['code'] ?? '',
            'nh_name_from' => $from_bank['name'] ?? '',
            'nhid_to' => $to_bank['id'] ?? '',
            'nh_code_to' => $to_bank['code'] ?? '',
            'nh_name_to' => $to_bank['name'] ?? '',
            'paid_by_cash' => 1,
            'received_by_cash' => 0,
            'reason_code' => sanitize_text_field((string) ($payload['reason_code'] ?? self::DEFAULT_REASON)),
            'recv_reason_code' => sanitize_text_field((string) ($payload['recv_reason_code'] ?? self::DEFAULT_RECV_REASON)),
            'amount' => $amount,
            'currency' => 'VND',
            'exchange_rate' => 1,
            // Phiếu chuyển tiền luôn lập theo ngày hiện tại; không nhận ngày do trình duyệt gửi lên.
            'transfer_date' => current_time('Y-m-d'),
            'shift_code' => sanitize_text_field((string) ($payload['shift'] ?? self::shift_now())),
            'nv_name' => $user ? ($user->display_name ?: $user->user_login) : '',
            'description' => sanitize_text_field((string) ($payload['description'] ?? '')),
            'status' => self::ST_PENDING,
            'approved' => 0,
            'push_status' => 'pending',
            'created_by' => $uid,
            'created_at' => $now,
            'updated_at' => $now,
            'is_deleted' => 0,
        ];

        if ($wpdb->insert($table, $row) === false) {
            return ['ok' => false, 'message' => 'Lưu phiếu thất bại: ' . $wpdb->last_error];
        }
        $ct_id = (int) $wpdb->insert_id;

        $msg = 'Đã lưu phiếu ' . $code . ' (Chờ duyệt).';

        // Công tắc BẬT → đẩy HTsoft ngay (Chờ duyệt). Mã BT giữ nguyên = CTSRCode bên HTsoft.
        if (class_exists('TGS_POS_HTsoft_Invoice_Push')
            && TGS_POS_HTsoft_Invoice_Push::cashtransfer_push_enabled()) {
            $pr = self::push_to_htsoft($ct_id);
            $msg = $pr['message'];
        }

        return ['ok' => true, 'ct_id' => $ct_id, 'code' => $code, 'message' => $msg];
    }

    /** Cập nhật phiếu còn được phép sửa; điều kiện luôn được kiểm lại ở server. */
    public static function update_transfer(int $ct_id, array $payload): array
    {
        global $wpdb;
        $current = self::get_editable_transfer($ct_id);
        if (!$current) {
            return ['ok' => false, 'message' => 'Chỉ sửa được phiếu lập hôm nay, đang chờ duyệt và chưa đẩy HTSoft.'];
        }

        $amount = (float) ($payload['amount'] ?? 0);
        $from_srid = trim((string) ($payload['from_srid'] ?? ''));
        $to_srid = trim((string) ($payload['to_srid'] ?? ''));
        if ($amount <= 0) {
            return ['ok' => false, 'message' => 'Số tiền phải lớn hơn 0.'];
        }
        if ($from_srid === '' || $to_srid === '' || strcasecmp($from_srid, $to_srid) === 0) {
            return ['ok' => false, 'message' => 'Chi nhánh gửi/nhận không hợp lệ.'];
        }

        $banks = [];
        foreach (self::banks() as $bk) {
            $banks[$bk['id']] = $bk;
        }
        $from_bank = $banks[(string) ($payload['from_bank_id'] ?? '')] ?? null;
        $to_bank = $banks[(string) ($payload['to_bank_id'] ?? '')] ?? null;

        $branches = [];
        foreach (self::branches() as $branch) {
            $branches[strtoupper($branch['srid'])] = $branch;
        }
        $from_branch = $branches[strtoupper($from_srid)] ?? null;
        $to_branch = $branches[strtoupper($to_srid)] ?? null;

        $data = [
            'srid_from' => $from_srid,
            'srid_to' => $to_srid,
            'branch_from_code' => $from_branch['code'] ?? (string) ($payload['from_code'] ?? ''),
            'branch_from_name' => $from_branch['name'] ?? '',
            'branch_to_code' => $to_branch['code'] ?? (string) ($payload['to_code'] ?? ''),
            'branch_to_name' => $to_branch['name'] ?? '',
            'nhid_from' => $from_bank['id'] ?? '',
            'nh_code_from' => $from_bank['code'] ?? '',
            'nh_name_from' => $from_bank['name'] ?? '',
            'nhid_to' => $to_bank['id'] ?? '',
            'nh_code_to' => $to_bank['code'] ?? '',
            'nh_name_to' => $to_bank['name'] ?? '',
            'reason_code' => sanitize_text_field((string) ($payload['reason_code'] ?? self::DEFAULT_REASON)),
            'recv_reason_code' => sanitize_text_field((string) ($payload['recv_reason_code'] ?? self::DEFAULT_RECV_REASON)),
            'amount' => $amount,
            'transfer_date' => current_time('Y-m-d'),
            'shift_code' => sanitize_text_field((string) ($payload['shift'] ?? self::shift_now())),
            'description' => sanitize_text_field((string) ($payload['description'] ?? '')),
            'updated_at' => current_time('mysql'),
        ];

        /*
         * Phiếu đã có trên HTSoft phải cập nhật NGAY phiếu đó theo CTSRID,
         * rồi mới ghi local. Nếu HTSoft báo đã duyệt/lỗi thì local giữ nguyên.
         */
        if ((string) ($current['push_status'] ?? '') === 'ok') {
            $ctsrid = trim((string) ($current['htsoft_ctsrid'] ?? ''));
            if ($ctsrid === '' || !class_exists('TGS_HTsoft_Client')
                || !class_exists('TGS_HTsoft_Config') || !class_exists('TGS_HTsoft_Invoice')) {
                return ['ok' => false, 'message' => 'Không thể đồng bộ sửa phiếu sang HTSoft.'];
            }
            try {
                $svc = new TGS_HTsoft_Invoice(new TGS_HTsoft_Client(TGS_HTsoft_Config::db()));
                $remote = $svc->updateCashTransfer([
                    'ctsrid' => $ctsrid,
                    'srid_from' => $from_srid,
                    'srid_to' => $to_srid,
                    'amount' => $amount,
                    'reason_code' => $data['reason_code'],
                    'recv_reason_code' => $data['recv_reason_code'],
                    'shift' => $data['shift_code'],
                    'transfer_date' => $data['transfer_date'],
                    'nhid_from' => $data['nhid_from'],
                    'nhid_to' => $data['nhid_to'],
                    'description' => $data['description'],
                    'nv_name' => $current['nv_name'] ?? '',
                ]);
            } catch (\Throwable $e) {
                $remote = ['ok' => false, 'error' => $e->getMessage()];
            }
            if (empty($remote['ok'])) {
                return ['ok' => false, 'message' => 'Không cập nhật được phiếu HTSoft: ' . ($remote['error'] ?? '')];
            }
            $data['htsoft_synced_at'] = current_time('mysql');
        }

        if ($wpdb->update(self::table(), $data, ['ct_id' => $ct_id]) === false) {
            return ['ok' => false, 'message' => 'Cập nhật phiếu thất bại: ' . $wpdb->last_error];
        }
        return ['ok' => true, 'ct_id' => $ct_id, 'message' => 'Đã cập nhật phiếu ' . $current['ct_code'] . '.'];
    }

    /**
     * ĐẨY 1 phiếu (ct_id) sang HTsoft (sp_InsertChuyenTienShowRoom, Chờ duyệt). Mã BT giữ nguyên.
     * OK → push_status='ok' + htsoft_ctsrid/htsoft_code/synced_at; lỗi → 'error' + push_error (giữ BT).
     */
    public static function push_to_htsoft(int $ct_id): array
    {
        global $wpdb;
        $table = self::table();
        $r = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE ct_id=%d", $ct_id), ARRAY_A);
        if (!$r) {
            return ['ok' => false, 'message' => 'Không tìm thấy phiếu.'];
        }
        if (!class_exists('TGS_HTsoft_Client') || !class_exists('TGS_HTsoft_Config') || !class_exists('TGS_HTsoft_Invoice')) {
            return ['ok' => false, 'message' => 'Chưa bật connector HTsoft.'];
        }

        try {
            $svc = new TGS_HTsoft_Invoice(new TGS_HTsoft_Client(TGS_HTsoft_Config::db()));
            $res = $svc->createCashTransfer([
                'srid_from'        => $r['srid_from'],
                'srid_to'          => $r['srid_to'],
                'amount'           => (float) $r['amount'],
                'code'             => $r['ct_code'],
                'reason_code'      => $r['reason_code'],
                'recv_reason_code' => $r['recv_reason_code'],
                'shift'            => $r['shift_code'],
                'transfer_date'    => $r['transfer_date'],
                'nhid_from'        => $r['nhid_from'],
                'nhid_to'          => $r['nhid_to'],
                'description'      => $r['description'],
                'nv_name'          => $r['nv_name'],
            ], false);
        } catch (\Throwable $e) {
            $res = ['ok' => false, 'error' => $e->getMessage()];
        }

        $now = current_time('mysql');
        if (empty($res['ok'])) {
            $wpdb->update($table, [
                'push_status' => 'error',
                'push_error'  => mb_substr((string) ($res['error'] ?? 'Đẩy thất bại'), 0, 500),
                'updated_at'  => $now,
            ], ['ct_id' => $ct_id]);
            return ['ok' => false, 'message' => 'Lưu OK nhưng ĐẨY HTsoft lỗi: ' . ($res['error'] ?? '') . ' (giữ mã ' . $r['ct_code'] . ', bấm "Đẩy lại" sau).'];
        }

        // HTsoft cấp mã native (vd CNTES6091901) -> ĐÈ mã local = mã HTsoft (gốc thống nhất bên nó).
        $htCode = (string) ($res['code'] ?? $r['ct_code']);
        $wpdb->update($table, [
            'ct_code'          => $htCode,
            'htsoft_ctsrid'    => (string) ($res['ctsrid'] ?? ''),
            'htsoft_code'      => $htCode,
            'htsoft_synced_at' => $now,
            'push_status'      => 'ok',
            'push_error'       => null,
            'updated_at'       => $now,
        ], ['ct_id' => $ct_id]);

        return ['ok' => true, 'message' => 'Đã lưu + đẩy HTsoft phiếu ' . $htCode . ' (Chờ duyệt).'];
    }
}
