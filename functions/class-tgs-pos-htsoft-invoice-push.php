<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * ĐẨY HÓA ĐƠN BÁN LẺ THẬT vào HTsoft khi thanh toán (đúng chi nhánh của SITE).
 *
 * Luồng: nhân viên bấm Thanh toán -> local commit xong (đã tách bill Z nếu cần) ->
 * frontend gọi AJAX này TRƯỚC màn review thuế -> đẩy đơn lên HTsoft.
 *  - Đúng chi nhánh site đang kết nối (srid/prefix/kho/nvid).
 *  - Số phiếu = mã local (đã lấy từ HTsoft lúc mở tab); lúc đẩy check lại HTsoft,
 *    trùng thì tự lấy số kế tiếp (xem TGS_HTsoft_Invoice::createRetail).
 *  - Đơn tách Z -> đẩy 2 phiếu: chính + phụ (mã chính + 'Z').
 *  - Payment tạm full tiền mặt (connector dựng phiếu thu tiền mặt).
 *  - Đơn giá = GIÁ BÁN CUỐI cho người dùng (THUE=0).
 *  - Idempotent theo đơn: đã đẩy rồi thì không tạo trùng; đẩy dở (chính xong, Z lỗi)
 *    thì lần sau chỉ đẩy nốt phần Z.
 *  - Lỗi -> trả ok=false; frontend CHẶN + cho đẩy lại.
 *
 * Gửi thuế ở HTsoft là bước sau (ngoài phạm vi).
 */
class TGS_POS_HTsoft_Invoice_Push
{
    /** Khoá trong cột JSON local_ledger_advance_meta của phiếu bán. */
    const META_KEY = 'htsoft';

    /**
     * CÔNG TẮC TỔNG theo SITE — option lưu ở blog hiện tại (multisite).
     * '1' = cho đẩy; khác (kể cả chưa set) = TẮT. MẶC ĐỊNH TẮT toàn bộ.
     * Bật/tắt ở trang "Cấu hình đẩy HTsoft" (plugin tgs_htsoft_danhmuc) ->
     * update_blog_option($blog_id, self::OPT_PUSH_ENABLED, '1'|'0').
     */
    const OPT_PUSH_ENABLED = 'tgs_htsoft_push_enabled';

    public static function init()
    {
        add_action('wp_ajax_tgs_pos_push_htsoft_invoice', [__CLASS__, 'ajax_push']);
        // Kế toán sửa dòng ở Quản lý VAT (plugin tgs-bc-tk) -> sửa NGƯỢC vào HTsoft.
        // Hook chạy TRONG switch_to_blog(shop) nên branch_context() đúng site.
        add_action('tgs_bctk_vat_lines_saved', [__CLASS__, 'on_bctk_lines_saved']);
        // Hàng bán trả lại (hoàn) -> đẩy phiếu hoàn + phiếu chi (MUAPTT) vào HTsoft.
        // Bắn sau khi phiếu hoàn đã COMMIT (chuẩn cả hoàn thuần lẫn phần hoàn của đổi-trả).
        add_action('tgs_pos_return_committed', [__CLASS__, 'on_return_committed'], 20, 2);
    }

    public static function ready(): bool
    {
        return class_exists('TGS_HTsoft_Client')
            && class_exists('TGS_HTsoft_Config')
            && class_exists('TGS_HTsoft_Invoice')
            && class_exists('TGS_POS_HTsoft_Sale_Code');
    }

    /**
     * SITE này có được ĐẨY dữ liệu lên HTsoft không? MẶC ĐỊNH TẮT.
     * Tắt -> mọi entry point đẩy chỉ NO-OP (trả 'skipped', không lỗi) nên chỉ kéo
     * dữ liệu HTsoft về, KHÔNG bao giờ ghi ngược (tránh trùng phiếu với phần mềm cũ
     * đang chạy thật). Không phụ thuộc site đã gán chi nhánh/kho hay chưa.
     * Cho phép ép qua filter khi cần test cục bộ.
     */
    public static function push_enabled(): bool
    {
        $on = (string) get_option(self::OPT_PUSH_ENABLED, '') === '1';
        return (bool) apply_filters('tgs_htsoft_push_enabled', $on, get_current_blog_id());
    }

    /** Option BẬT đẩy DUYỆT CHUYỂN KHO về HTsoft — TÁCH RIÊNG khỏi công tắc đẩy hoá đơn bán. */
    const OPT_TRANSFER_PUSH_ENABLED = 'tgs_htsoft_transfer_push_enabled';

    /**
     * Shop có được ĐẨY DUYỆT CHUYỂN KHO về HTsoft không? Tách khỏi đẩy hoá đơn bán:
     * shop bán bằng phần mềm cũ (tắt đẩy bán) vẫn có thể duyệt chuyển kho đẩy về HTsoft.
     * BẬT khi: option chuyển kho = '1', HOẶC đang bật đẩy bán (tương thích — bật bán là bật cả).
     * Duyệt chuyển kho = hoàn tất phiếu do HTsoft tự tạo, KHÔNG sinh hoá đơn bán trùng.
     */
    public static function transfer_push_enabled(): bool
    {
        $on = (string) get_option(self::OPT_TRANSFER_PUSH_ENABLED, '') === '1';
        $on = $on || self::push_enabled();
        return (bool) apply_filters('tgs_htsoft_transfer_push_enabled', $on, get_current_blog_id());
    }

    /** Option BẬT đẩy XUẤT ĐIỀU CHỈNH về HTsoft — TÁCH RIÊNG khỏi công tắc đẩy hoá đơn bán. */
    const OPT_ADJUSTMENT_PUSH_ENABLED = 'tgs_htsoft_adjustment_push_enabled';

    /**
     * Shop có được ĐẨY XUẤT ĐIỀU CHỈNH (vật tư → DIEUCHINH, hàng hóa → hóa đơn 0đ) về HTsoft không?
     * Công tắc RIÊNG (option chuyển kho khác, đẩy bán khác). BẬT khi: option xuất điều chỉnh='1',
     * HOẶC đang bật đẩy bán (tương thích). Có thể ép qua filter.
     */
    public static function adjustment_push_enabled(): bool
    {
        $on = (string) get_option(self::OPT_ADJUSTMENT_PUSH_ENABLED, '') === '1';
        $on = $on || self::push_enabled();
        return (bool) apply_filters('tgs_htsoft_adjustment_push_enabled', $on, get_current_blog_id());
    }

    const OPT_VAT_PUSH_ENABLED = 'tgs_htsoft_vat_push_enabled';

    /**
     * Shop có được ĐẨY THÔNG TIN VAT (eVAT đã phát hành) sang hóa đơn HTsoft không?
     * Công tắc RIÊNG, ĐỘC LẬP (mặc định OFF) — KHÔNG tự bật theo đẩy bán (VAT nhạy cảm, bật riêng).
     */
    public static function vat_push_enabled(): bool
    {
        $on = (string) get_option(self::OPT_VAT_PUSH_ENABLED, '') === '1';
        return (bool) apply_filters('tgs_htsoft_vat_push_enabled', $on, get_current_blog_id());
    }

    /** Option công tắc RIÊNG cho đẩy PHIẾU CHUYỂN QUỸ (CHUYENTIENSHOWROOM). Đồng bộ TGS_DM_Admin. */
    const OPT_CASHTRANSFER_PUSH_ENABLED = 'tgs_htsoft_cashtransfer_push_enabled';

    /**
     * Shop có được ĐẨY phiếu CHUYỂN QUỸ sang HTsoft không? Công tắc RIÊNG (mặc định OFF).
     * Bật khi shop này thật sự muốn ghi phiếu chuyển tiền vào HTsoft (tránh trùng với phần mềm cũ).
     */
    public static function cashtransfer_push_enabled(): bool
    {
        $on = (string) get_option(self::OPT_CASHTRANSFER_PUSH_ENABLED, '') === '1';
        return (bool) apply_filters('tgs_htsoft_cashtransfer_push_enabled', $on, get_current_blog_id());
    }

    /** Kết quả NO-OP chuẩn khi site đang TẮT đẩy (ok=true để không chặn luồng bán). */
    private static function push_off_result(): array
    {
        return ['ok' => true, 'skipped' => 'push_disabled', 'so_phieu' => '', 'so_phieu_z' => ''];
    }

    /**
     * GATE KHÓA SỔ (per-website): phiếu tạo TRƯỚC-hoặc-BẰNG mốc khóa sổ -> ĐÓNG BĂNG,
     * KHÔNG cho đẩy/sửa HTsoft/VAT nữa (đang chốt dữ liệu cũ để đồng bộ). Đọc created_at
     * của phiếu theo id rồi hỏi TGS_Book_Close. Trả '' nếu ĐƯỢC PHÉP; trả LỜI NHẮN sạch
     * (không lộ SQL) nếu bị khóa. Class chưa nạp / không rõ giờ tạo -> cho qua ('').
     * Phiếu tạo SAU mốc (đơn mới) -> luôn '' -> bán/đẩy bình thường.
     */
    private static function book_close_block(int $ledger_id): string
    {
        if (!class_exists('TGS_Book_Close') || $ledger_id <= 0) {
            return '';
        }
        global $wpdb;
        $lt = $wpdb->prefix . 'local_ledger';
        $created = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT created_at FROM `{$lt}` WHERE local_ledger_id=%d",
            $ledger_id
        ));
        return TGS_Book_Close::is_locked($created) ? TGS_Book_Close::locked_message() : '';
    }

    /**
     * KHÓA serialize theo CHI NHÁNH khi cấp số phiếu HTsoft (MySQL GET_LOCK — cùng MySQL
     * cho cả network nên chặn được mọi site/user đẩy vào cùng chi nhánh). Vì BHDCODE không
     * có unique index, HTsoft chỉ IF EXISTS trong sproc (không atomic) -> 2 người đẩy đồng
     * thời có thể lọt cùng số. Khóa này đảm bảo TUYỆT ĐỐI 1 người cấp số 1 lúc.
     * Trả tên khóa (để RELEASE) nếu lấy được, '' nếu timeout/lỗi (vẫn cho đẩy — retry
     * chống-trùng ở createRetail đỡ nốt).
     */
    private static function acquire_branch_lock(string $prefix): string
    {
        global $wpdb;
        $prefix = preg_replace('/[^A-Za-z0-9_]/', '', $prefix);
        if ($prefix === '') {
            return '';
        }
        $key = 'tgs_htsoft_push_' . $prefix;
        $got = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 15)', $key)); // chờ tối đa 15s
        return ((string) $got === '1') ? $key : '';
    }

    /** Nhả khóa chi nhánh (an toàn khi $key rỗng). */
    private static function release_branch_lock(string $key): void
    {
        if ($key === '') {
            return;
        }
        global $wpdb;
        $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $key));
    }

    /**
     * Chuyển lỗi HTsoft thô -> câu tiếng Việt RÕ RÀNG cho nhân viên (để đối soát/biết cách xử lý).
     * N101/N103 (sp_InsertBANCTHOADON) = HẾT/THIẾU TỒN KHO; 100 = trùng số phiếu; 999 = nghiệp vụ.
     */
    private static function friendly_push_error(string $err): string
    {
        $err = trim($err);
        // Lỗi THÔ (kèm chi tiết SQL Server/ODBC...) chỉ ghi LOG SERVER cho IT — TUYỆT ĐỐI
        // KHÔNG trả ra màn hình (bảo mật: nhân viên/khách không thấy DB, driver, mã lỗi SQL).
        if ($err !== '') {
            error_log('[TGS POS] Day hoa don loi (raw, chi log): ' . $err);
        }

        // Hết/thiếu tồn kho ('N101,<mã hàng>,<kho>' / 'N103,...') — chỉ nêu mã hàng + kho (dữ
        // liệu nghiệp vụ, không phải chi tiết DB) để nhân viên biết xử lý.
        if (preg_match('/N10[13]\s*,\s*([^,]+)\s*,\s*([^,\]\s]+)/i', $err, $m)) {
            return 'Mặt hàng ' . trim($m[1]) . ' đang hết/thiếu tồn kho (kho ' . trim($m[2])
                . '). Vui lòng kiểm tra tồn rồi bấm Đẩy lại.';
        }
        // Trùng số phiếu.
        if (preg_match('/đã tồn tại|100-\s*Số phiếu/iu', $err)) {
            return 'Số phiếu bị trùng, hệ thống đang cấp lại số. Vui lòng bấm Đẩy lại.';
        }
        // Lỗi nghiệp vụ '999-<mô tả tiếng Việt>' (sai giá, không được bán, số lượng lẻ...):
        // chỉ lấy PHẦN MÔ TẢ, bỏ mọi tiền tố kỹ thuật ([Microsoft][ODBC...][SQL Server], mã 999-).
        if (preg_match('/999-\s*([^\[\]]+)/su', $err, $m)) {
            $msg = trim($m[1]);
            if ($msg !== '') {
                return $msg;
            }
        }
        // Mọi lỗi khác (kết nối, ODBC, SQL Server, timeout...) -> câu CHUNG CHUNG, không lộ gì.
        return 'Chưa gửi được hoá đơn. Vui lòng kiểm tra kết nối rồi bấm Đẩy lại.';
    }

    /* --------------------------------------------------------------- branch */

    /** Override chi nhánh cho connector: srid + prefix + kho (tgs_site_code) + nvid. */
    private static function branch_context(): array
    {
        global $wpdb;
        $b = TGS_POS_HTsoft_Sale_Code::branch(); // srid, prefix, prefix_len, ten

        $kho = '';
        $t = $wpdb->base_prefix . 'blogs';
        if ($wpdb->get_var("SHOW COLUMNS FROM {$t} LIKE 'tgs_site_code'")) {
            $kho = (string) $wpdb->get_var($wpdb->prepare(
                "SELECT tgs_site_code FROM {$t} WHERE blog_id=%d",
                get_current_blog_id()
            ));
        }

        // method_exists (không chỉ class_exists) để an toàn khi thiếu plugin
        // tgs-multisite-hierarchy hoặc bản cũ chưa có method này -> nvid rỗng.
        $nvid = method_exists('TGS_Staff_Data', 'get_htsoft_nvid')
            ? (string) TGS_Staff_Data::get_htsoft_nvid(get_current_user_id())
            : '';

        return [
            'srid'            => (string) $b['srid'],
            'code_prefix'     => (string) $b['prefix'],
            'code_prefix_len' => (int) $b['prefix_len'],
            'kho_code'        => trim($kho),
            'nvid'            => trim($nvid), // rỗng -> connector dùng NV mặc định chi nhánh
        ];
    }

    /* ------------------------------------------- trả tiền phiếu hàng bán trả lại */

    /**
     * Mã mang DẠNG do BTsoft cấp: BT… (trước 09/10/2026), {shop}BT{số}[Z] (và các dải sau BU…ZZ),
     * {shop}.B{số}. Từ 09/10/2026 HTsoft GHI ĐÚNG mã của BTsoft nên phiếu mang mã
     * này VẪN CÓ THỂ đã lên HTsoft — muốn biết chắc phải hỏi ledger_on_htsoft().
     */
    public static function code_looks_local(string $code): bool
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return false;
        }

        return strpos($code, 'BT') === 0
            // {shop} + cặp chữ thuộc dải của chế độ 'bt' (BT…ZZ, xem SALE_SERIES_SIZE) + số [+Z]
            || (bool) preg_match('/^[A-Z0-9]+(?:B[T-Z]|[C-Z][A-Z])\d+Z?$/', $code)
            || (bool) preg_match('/^[A-Z0-9]+\.B\d+$/', $code);
    }

    /**
     * PHIẾU ĐÃ LÊN HTsoft CHƯA — quyết định từ dữ kiện có sẵn, KHÔNG truy vấn.
     *
     * Trước 09/10/2026: "mã không bắt đầu bằng BT = đã lên" (HTsoft cấp mã đè
     * lên). Nay BTsoft cấp mã và HTsoft ghi đúng mã đó, nên nhìn mã không còn
     * biết được. Nguồn sự thật là META ĐẨY (advance_meta.htsoft.bhdcode/bhtcode,
     * ghi khi đẩy thành công):
     *
     *   1. Có meta đẩy                                        → RỒI.
     *   2. Mã dạng BTsoft (code_looks_local)                  → CHƯA.
     *   3. Mã {shop}AA… / {shop}.A… thuộc dãy của shop đang ở chế độ 'htsoft'
     *      và số LỚN HƠN số kế thừa (tức do BTsoft cấp)        → CHƯA.
     *   4. Còn lại (mã của phần mềm cũ / HTsoft cấp ngày trước) → RỒI.
     *
     * @param bool $has_push_meta đã có mã đẩy trong meta chưa
     */
    public static function on_htsoft_by_facts(string $code, bool $has_push_meta, $blog_id = null): bool
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return false;
        }
        if ($has_push_meta) {
            return true;
        }
        if (self::code_looks_local($code)) {
            return false;
        }
        if (class_exists('TGS_POS_Sale_Code') && method_exists('TGS_POS_Sale_Code', 'mode')
            && TGS_POS_Sale_Code::mode($blog_id) === TGS_POS_Sale_Code::MODE_HTSOFT) {
            $parent_code = substr($code, -1) === 'Z' ? substr($code, 0, -1) : $code; // bill Z xét theo mã cha
            $sale_seq = TGS_POS_Sale_Code::own_series_seq($parent_code, $blog_id);
            if ($sale_seq > 0 && $sale_seq > TGS_POS_Sale_Code::inherited_start($blog_id)) {
                return false;
            }
            $return_seq = TGS_POS_Sale_Code::own_return_seq($code, $blog_id);
            if ($return_seq > 0 && $return_seq > TGS_POS_Sale_Code::inherited_return_start($blog_id)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Phiếu (bán / hoàn / bill Z) ĐÃ CÓ TRÊN HTsoft CHƯA — đọc sổ của blog đang đứng.
     * Bill Z xét theo phiếu cha (meta đẩy nằm ở phiếu cha).
     */
    public static function ledger_on_htsoft(int $ledger_id, ?string $code = null): bool
    {
        global $wpdb;
        $L = $wpdb->prefix . 'local_ledger';
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_code, local_ledger_parent_id, local_ledger_type FROM `{$L}` WHERE local_ledger_id=%d",
            $ledger_id
        ), ARRAY_A);
        if ($code === null) {
            $code = $row ? (string) $row['local_ledger_code'] : '';
        }
        $code = strtoupper(trim((string) $code));
        if ($code === '') {
            return false;
        }

        $meta = self::get_meta($ledger_id);
        $has_meta = trim((string) ($meta['bhdcode'] ?? '')) !== '' || trim((string) ($meta['bhtcode'] ?? '')) !== '';

        if (!$has_meta && $row && (int) $row['local_ledger_type'] === 10
            && (int) $row['local_ledger_parent_id'] > 0 && substr($code, -1) === 'Z') {
            return self::ledger_on_htsoft((int) $row['local_ledger_parent_id']);
        }

        return self::on_htsoft_by_facts($code, $has_meta);
    }

    /** Mã HTsoft (BHTCODE) của 1 phiếu hoàn local: meta htsoft.bhtcode, hoặc mã local đã đổi sang mã HTsoft. */
    public static function return_bhtcode(int $return_ledger_id): string
    {
        $meta = self::get_meta($return_ledger_id);
        $code = trim((string) ($meta['bhtcode'] ?? ''));
        if ($code !== '') {
            return $code;
        }
        global $wpdb;
        $local = trim((string) $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_code FROM `{$wpdb->prefix}local_ledger` WHERE local_ledger_id=%d",
            $return_ledger_id
        )));
        return ($local !== '' && self::ledger_on_htsoft($return_ledger_id, $local)) ? $local : '';
    }

    /** Thông tin modal trả tiền từ HTsoft (CHỈ ĐỌC). null khi thiếu connector/lỗi. */
    public static function htsoft_return_payment_info(string $bhtcode): ?array
    {
        if (!self::ready() || $bhtcode === '') {
            return null;
        }
        $svc = self::htsoft_service();
        if (!$svc || !method_exists($svc, 'returnPaymentInfo')) {
            return null;
        }
        try {
            return $svc->returnPaymentInfo($bhtcode, self::branch_context());
        } catch (\Throwable $e) {
            error_log('[TGS POS] htsoft_return_payment_info loi: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * GHI phiếu trả tiền (MUAPTT+MUACTPTT) lên HTsoft. Gate: BẬT ĐẨY + chưa khóa sổ.
     * null = không ghi HTsoft (tắt đẩy/thiếu connector) → caller làm phiếu local mã BT.
     */
    public static function htsoft_pay_return(int $return_ledger_id, array $payload): ?array
    {
        if (!self::ready() || !self::push_enabled()) {
            return null;
        }
        if ($blk = self::book_close_block($return_ledger_id)) {
            return ['ok' => false, 'error' => $blk];
        }
        $svc = self::htsoft_service();
        if (!$svc || !method_exists($svc, 'payReturn')) {
            return null;
        }
        $branch = self::branch_context();
        $payload['branch'] = $branch;
        if (empty($payload['nvid']) && !empty($branch['nvid'])) {
            $payload['nvid'] = $branch['nvid'];
        }
        try {
            $r = $svc->payReturn($payload, false);
        } catch (\Throwable $e) {
            error_log('[TGS POS] htsoft_pay_return loi: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Lỗi kết nối HTsoft khi ghi phiếu chi.'];
        }
        return is_array($r) ? $r : ['ok' => false, 'error' => 'HTsoft không phản hồi.'];
    }

    /* ----------------------------------------------------------------- local */

    private static function type_sale(): int
    {
        return defined('TGS_LEDGER_TYPE_SALE') ? (int) TGS_LEDGER_TYPE_SALE : 2;
    }

    private static function type_sale_order(): int
    {
        return defined('TGS_LEDGER_TYPE_SALE_ORDER') ? (int) TGS_LEDGER_TYPE_SALE_ORDER : 10;
    }

    /** Khách của đơn: mã KH (KHCODE) + tên + SĐT. Guest (không mã) -> khách lẻ. */
    private static function customer_of($person_id): array
    {
        global $wpdb;
        $person_id = (int) $person_id;
        $code = '';
        $name = '';
        $phone = '';
        if ($person_id > 0) {
            $t = $wpdb->prefix . 'local_ledger_person';
            $p = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$t}` WHERE local_ledger_person_id=%d", $person_id));
            if ($p) {
                $code = trim((string) $p->local_ledger_person_code);
                $name = trim((string) $p->local_ledger_person_name);
                $phone = trim((string) $p->local_ledger_person_phone);
            }
        }
        // Khách lẻ bên mình: code rỗng hoặc placeholder 'CUS-GUEST' (xem
        // TGS_POS_Order_Handler::handle_customer). -> gửi rỗng, connector dùng 'KL'
        // (Bán cho người tiêu dùng), KHÔNG tra mã CUS-GUEST bên HTsoft.
        if ($code === '' || strtoupper($code) === 'CUS-GUEST') {
            return ['code' => '', 'name' => 'Bán cho người tiêu dùng', 'phone' => ''];
        }
        // Cắt phòng tràn cột: OWNER nvarchar(50), OWNERPHONE nvarchar(15).
        return ['code' => $code, 'name' => mb_substr($name, 0, 50), 'phone' => mb_substr($phone, 0, 15)];
    }

    /** Ngân hàng mặc định cho hình thức chuyển khoản/QR (POS đơn giản hóa) -> NHID. */
    private static function default_bank_nhid()
    {
        global $wpdb;
        $t = $wpdb->base_prefix . 'htsoft_nganhang'; // global: chung toàn network
        if ($wpdb->get_var("SHOW TABLES LIKE '{$t}'") !== $t) {
            return null;
        }
        $code = (string) apply_filters('tgs_pos_htsoft_default_bank_code', 'NHCT07');
        $id = $wpdb->get_var($wpdb->prepare("SELECT ID FROM `{$t}` WHERE Code=%s", $code));
        return $id ?: null;
    }

    /**
     * NGÂN HÀNG (NHID) cho phiếu thu của 1 hình thức đồng bộ (httt_*): danh mục có NHID thì dùng;
     * không có thì tra theo TÊN hình thức (filter 'tgs_pos_htsoft_httt_bank_codes') — "Chuyển khoản"
     * = khách chuyển thẳng về TK CÔNG TY (sàn TMĐT) → NHCT09; còn lại → NH mặc định (NHCT07).
     */
    private static function httt_nhid(array $h, $default)
    {
        if (trim((string) ($h['nhid'] ?? '')) !== '') {
            return (string) $h['nhid'];
        }
        $map = (array) apply_filters('tgs_pos_htsoft_httt_bank_codes', ['Chuyển khoản' => 'NHCT09']);
        $code = '';
        foreach ($map as $ten => $c) {
            if (mb_strtolower(trim((string) $ten)) === mb_strtolower(trim((string) ($h['ten'] ?? '')))) {
                $code = (string) $c;
                break;
            }
        }
        if ($code !== '') {
            global $wpdb;
            $t = $wpdb->base_prefix . 'htsoft_nganhang';
            if ($wpdb->get_var("SHOW TABLES LIKE '{$t}'") === $t) {
                $id = $wpdb->get_var($wpdb->prepare("SELECT ID FROM `{$t}` WHERE Code=%s", $code));
                if ($id) {
                    return (string) $id;
                }
            }
        }
        return $default;
    }

    /**
     * Payments của đơn cho connector: đọc payment_receipts trong meta đơn ([{method,amount,label}]),
     * map ngầm sang HTsoft: tiền mặt -> nhid null (PaidByCash); còn lại -> ngân hàng mặc định (NHCT07).
     * Đa HTTT (split) -> nhiều dòng -> nhiều phiếu thu.
     */
    private static function payments_of($order): array
    {
        global $wpdb;
        $receipts = [];
        $mid = (int) ($order->local_ledger_meta_id ?? 0);
        if ($mid > 0) {
            $mv = $wpdb->get_var($wpdb->prepare(
                "SELECT local_ledger_meta_value FROM {$wpdb->prefix}local_ledger_meta WHERE local_ledger_meta_id=%d",
                $mid
            ));
            $m = json_decode((string) $mv, true);
            if (is_array($m)) {
                // BÁN NỢ (Ghi thu sau): KHÔNG sinh phiếu thu nào — trả rỗng, KHÔNG rơi
                // vào fallback tiền mặt bên dưới. Thu tiền sau qua Lịch sử thanh toán.
                if (!empty($m['credit_sale'])) {
                    return [];
                }
                if (!empty($m['payment_receipts']) && is_array($m['payment_receipts'])) {
                    $receipts = $m['payment_receipts'];
                }
            }
        }
        if (empty($receipts)) {
            $receipts = [['method' => 'cash', 'amount' => (float) $order->local_ledger_total_amount, 'label' => 'Tiền mặt']];
        }

        $bank    = self::default_bank_nhid();
        $httt_cash = self::httt_by_name('Tiền mặt');       // [HTTTID, HTTTTEN]
        $httt_bank = self::httt_by_name('QR VTB CT');

        // DIENGIAI (cột "Ghi chú phiếu thu" ở HTsoft): connector DỰNG LẠI = "Thu tiền bán hàng cho
        // phiếu <mã phiếu bán>" (khớp native HTsoft, cả bán lẫn khách trả thêm khi đổi trả — vì đều
        // gắn với phiếu bán đó). Giá trị dưới đây chỉ là FALLBACK nếu thiếu mã phiếu. (Đối trừ không đẩy.)
        $is_exchange = false;
        foreach ($receipts as $r) {
            if (!empty($r['offset_netting'])) { $is_exchange = true; break; }
        }
        $diengiai = $is_exchange
            ? (string) apply_filters('tgs_pos_htsoft_exchange_receipt_diengiai', 'Thanh toán thêm khi đổi trả', $order)
            : (string) apply_filters('tgs_pos_htsoft_sale_receipt_diengiai', 'Thanh toán ngay', $order);

        $payments = [];
        foreach ($receipts as $r) {
            // DÒNG ĐỐI TRỪ (=đúng tiền hoàn của phiếu hoàn kèm theo) KHÔNG phải tiền thật
            // -> mặc định KHÔNG đẩy phiếu thu này lên HTsoft (đối trừ ở sổ công nợ; phiếu bán
            // giữ "khách còn nợ", phiếu hoàn giữ "mình nợ khách"). Tiền khách TRẢ THÊM vẫn đẩy.
            // CASE MỞ: filter trả true để đẩy cả dòng đối trừ (khôi phục hành vi cũ).
            if (!empty($r['offset_netting'])
                && !apply_filters('tgs_pos_htsoft_push_offset_receipt', false, $order)) {
                continue;
            }
            $amt = round((float) ($r['amount'] ?? 0));
            if ($amt <= 0) {
                continue;
            }
            $raw    = trim((string) ($r['method'] ?? ''));
            $method = strtolower($raw);
            $label  = (string) ($r['label'] ?? '');

            // Hình thức đồng bộ chọn từ Đa HTTT: method = 'httt_<HTTTID>' -> dùng đúng HTTT đó.
            if (stripos($raw, 'httt_') === 0) {
                $h = self::httt_by_id(substr($raw, 5));
                if (!empty($h['id'])) {
                    $payments[] = [
                        'htttid'       => $h['id'],
                        'htttten'      => $h['ten'] !== '' ? $h['ten'] : $label,
                        'nhid'         => self::httt_nhid($h, $bank),
                        'paid_by_cash' => 0,
                        'amount'       => $amt,
                        'ghi_chu'      => $diengiai, // "Thanh toán ngay" (bán) / trống (đổi trả)
                    ];
                    continue;
                }
            }

            // VOUCHER: map sang đúng HTTT voucher của HTsoft (KHÔNG để rơi vào "Chuyển
            // khoản"). Khách chọn voucher thì HTsoft phải ghi voucher. CASE MỞ: filter đổi map.
            if (stripos($raw, 'voucher') === 0) {
                $vmap = (array) apply_filters('tgs_pos_htsoft_voucher_httt', [
                    'voucher_20k' => 'Voucher 20K - TGS Dokma Eco',
                    'voucher_37k' => 'Voucher 37K - TGS Dokma Premium',
                    'voucher'     => 'VOUCHER',
                ]);
                $vname = $vmap[$method] ?? ($vmap['voucher'] ?? 'VOUCHER');
                $hv = self::httt_by_name($vname);
                if (!empty($hv['id'])) {
                    $payments[] = [
                        'htttid'       => $hv['id'],
                        'htttten'      => $hv['ten'],
                        'nhid'         => null,  // voucher không qua ngân hàng
                        'paid_by_cash' => 0,
                        'amount'       => $amt,
                        'ghi_chu'      => $diengiai,
                    ];
                    continue;
                }
            }

            $is_cash = $method === 'cash'
                || mb_stripos($label, 'tiền mặt') !== false
                || mb_stripos($label, 'tien mat') !== false;
            $httt = $is_cash ? $httt_cash : $httt_bank;
            $payments[] = [
                'htttid'       => $httt['id'] ?? '',
                'htttten'      => $httt['ten'] ?? ($is_cash ? 'Tiền mặt' : 'QR VTB CT'),
                'nhid'         => $is_cash ? null : $bank,
                'paid_by_cash' => $is_cash ? 1 : 0,
                'amount'       => $amt,
                'ghi_chu'      => $diengiai, // "Thanh toán ngay" (bán) / trống (đổi trả)
            ];
        }
        return $payments;
    }

    /**
     * Tên HTTT HTsoft của MỘT phiếu thu local — đúng phép quy đổi payments_of() dùng khi đẩy đơn:
     * 'httt_<ID>' → HTTT đó; voucher → HTTT voucher; tiền mặt → "Tiền mặt"; còn lại → "QR VTB CT".
     */
    private static function httt_name_of_receipt(string $raw, string $label): string
    {
        $method = strtolower($raw);
        if (stripos($raw, 'httt_') === 0) {
            $h = self::httt_by_id(substr($raw, 5));
            if (!empty($h['id'])) {
                return $h['ten'] !== '' ? (string) $h['ten'] : $label;
            }
        }
        if (stripos($raw, 'voucher') === 0) {
            $vmap = (array) apply_filters('tgs_pos_htsoft_voucher_httt', [
                'voucher_20k' => 'Voucher 20K - TGS Dokma Eco',
                'voucher_37k' => 'Voucher 37K - TGS Dokma Premium',
                'voucher'     => 'VOUCHER',
            ]);
            $hv = self::httt_by_name((string) ($vmap[$method] ?? ($vmap['voucher'] ?? 'VOUCHER')));
            if (!empty($hv['id'])) {
                return (string) $hv['ten'];
            }
        }
        $is_cash = $method === 'cash'
            || mb_stripos($label, 'tiền mặt') !== false
            || mb_stripos($label, 'tien mat') !== false;
        $h = self::httt_by_name($is_cash ? 'Tiền mặt' : 'QR VTB CT');
        return (string) ($h['ten'] ?? ($is_cash ? 'Tiền mặt' : 'QR VTB CT'));
    }

    /**
     * NHÃN HTTT ĐẠI DIỆN của đơn, tính từ các phiếu thu LOCAL đang có, theo ĐÚNG tên mà mình
     * truyền sang HTsoft (cùng danh mục htsoft_hinhthuctt, cùng luật representative_httt():
     * một loại → loại đó, nhiều loại → "Đa HTTT"). Chỉ đọc bảng local — chạy được cả khi HTsoft
     * mất kết nối. Dùng để báo cáo hiện đúng nhãn sau "Sửa hình thức" khi chưa đẩy được HTsoft.
     *
     * Trả '' khi: đơn chưa có phiếu thu, hoặc đơn ĐỔI TRẢ có đối trừ (nhãn "Đối trừ công nợ"/
     * "Đa HTTT" của loại này phải đọc phiếu thu thật bên HTsoft — không đoán ở đây).
     */
    public static function httt_label_from_local_receipts(int $order_id): string
    {
        global $wpdb;
        $lt = $wpdb->prefix . 'local_ledger';
        $mt = $wpdb->prefix . 'local_ledger_meta';
        $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$lt}` WHERE local_ledger_id=%d", $order_id));
        if (!$order || self::has_offset_netting($order)) {
            return '';
        }
        $type_receipt = defined('TGS_LEDGER_TYPE_RECEIPT') ? TGS_LEDGER_TYPE_RECEIPT : 7;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT m.local_ledger_meta_value
               FROM `{$lt}` r LEFT JOIN `{$mt}` m ON m.local_ledger_meta_id = r.local_ledger_meta_id
              WHERE r.local_ledger_type=%d AND r.local_ledger_parent_id=%d
                AND (r.is_deleted = 0 OR r.is_deleted IS NULL) AND r.local_ledger_total_amount > 0
              ORDER BY r.local_ledger_id ASC",
            $type_receipt,
            $order_id
        ), ARRAY_A);

        $names = [];
        foreach ((array) $rows as $row) {
            $rm = json_decode((string) ($row['local_ledger_meta_value'] ?? ''), true);
            $rm = is_array($rm) ? $rm : [];
            // receipt_method_source = khoá chi tiết (httt_<ID>, voucher_20k, cổng QR…); receipt_method = khoá gộp.
            $raw = trim((string) ($rm['receipt_method_source'] ?? $rm['receipt_method'] ?? $rm['payment_method'] ?? ''));
            if ($raw === '') {
                continue;
            }
            $name = trim(self::httt_name_of_receipt($raw, (string) ($rm['payment_method_label'] ?? '')));
            if ($name !== '') {
                $names[$name] = true;
            }
        }
        if (empty($names)) {
            return '';
        }
        if (count($names) > 1) {
            $da = self::httt_by_name('Đa HTTT');
            return (string) ($da['ten'] ?? 'Đa HTTT');
        }
        return (string) array_key_first($names);
    }

    /** Tên HTTT "QR VTB CT" (theo danh mục HTsoft đồng bộ). */
    private static function qr_httt_name(): string
    {
        $h = self::httt_by_name('QR VTB CT');
        return trim((string) ($h['ten'] ?? '')) !== '' ? (string) $h['ten'] : 'QR VTB CT';
    }

    /** Tên HTTT tiền vào TÀI KHOẢN NGÂN HÀNG cần đối chiếu: QR VTB CT + Chuyển khoản (TK công ty). */
    private static function bank_httt_names(): array
    {
        return array_values(array_unique(array_merge(
            [self::qr_httt_name()],
            (array) apply_filters('tgs_pos_htsoft_exchange_bank_httt_names', ['Chuyển khoản'])
        )));
    }

    /**
     * NHÃN HTTT header cho PHIẾU BÁN ĐỔI TRẢ (có đối trừ): có ÍT NHẤT 1 khoản tiền vào tài khoản
     * ngân hàng ("QR VTB CT" hoặc "Chuyển khoản") -> "Đa HTTT"; còn lại (tiền mặt/voucher/POS…,
     * hoặc đối trừ về 0 không trả thêm) -> "Đối trừ công nợ". $payment_lists = các mảng payments đã map.
     */
    private static function exchange_httt_name(array ...$payment_lists): string
    {
        $bank_names = array_map('mb_strtolower', self::bank_httt_names());
        foreach ($payment_lists as $list) {
            foreach ($list as $p) {
                if (in_array(mb_strtolower(trim((string) ($p['htttten'] ?? ''))), $bank_names, true)) {
                    return (string) apply_filters('tgs_pos_htsoft_offset_multi_httt_name', 'Đa HTTT');
                }
            }
        }
        return (string) apply_filters('tgs_pos_htsoft_offset_httt_name', 'Đối trừ công nợ');
    }

    /** Đơn BÁN NỢ (Ghi thu sau)? = meta local_ledger có cờ credit_sale. */
    private static function is_credit_sale($order): bool
    {
        global $wpdb;
        $mid = (int) ($order->local_ledger_meta_id ?? 0);
        if ($mid <= 0) {
            return false;
        }
        $mv = $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_meta_value FROM {$wpdb->prefix}local_ledger_meta WHERE local_ledger_meta_id=%d",
            $mid
        ));
        $m = json_decode((string) $mv, true);
        return is_array($m) && !empty($m['credit_sale']);
    }

    /** Đơn có phần ĐỐI TRỪ (đổi trả)? = payment_receipts có dòng offset_netting. */
    private static function has_offset_netting($order): bool
    {
        global $wpdb;
        $mid = (int) ($order->local_ledger_meta_id ?? 0);
        if ($mid <= 0) {
            return false;
        }
        $mv = $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_meta_value FROM {$wpdb->prefix}local_ledger_meta WHERE local_ledger_meta_id=%d",
            $mid
        ));
        $m = json_decode((string) $mv, true);
        if (!is_array($m) || empty($m['payment_receipts']) || !is_array($m['payment_receipts'])) {
            return false;
        }
        foreach ($m['payment_receipts'] as $r) {
            if (!empty($r['offset_netting'])) {
                return true;
            }
        }
        return false;
    }

    /**
     * HTTT ĐẠI DIỆN cho hóa đơn (header BANHOADON): nếu các phiếu thu cùng 1 loại -> loại đó;
     * nhiều loại khác nhau -> "Đa HTTT". Rỗng -> Tiền mặt. Trả ['id','ten'].
     */
    private static function representative_httt(array $payments): array
    {
        $ids = [];
        $last = null;
        foreach ($payments as $p) {
            $id = trim((string) ($p['htttid'] ?? ''));
            if ($id === '') {
                continue;
            }
            $ids[$id] = true;
            $last = ['id' => $id, 'ten' => (string) ($p['htttten'] ?? '')];
        }
        if (count($ids) > 1) {
            $da = self::httt_by_name('Đa HTTT');
            return ['id' => $da['id'] ?? '', 'ten' => $da['ten'] ?? 'Đa HTTT'];
        }
        if ($last) {
            return $last;
        }
        $cash = self::httt_by_name('Tiền mặt');
        return ['id' => $cash['id'] ?? '', 'ten' => $cash['ten'] ?? 'Tiền mặt'];
    }

    /** Resolve 1 hình thức thanh toán theo HTTTID từ danh mục đã sync -> [id, ten, nhid]. */
    private static function httt_by_id(string $id): array
    {
        global $wpdb;
        $id = trim($id);
        $t = $wpdb->base_prefix . 'htsoft_hinhthuctt'; // global: chung toàn network
        if ($id === '' || $wpdb->get_var("SHOW TABLES LIKE '{$t}'") !== $t) {
            return [];
        }
        $row = $wpdb->get_row($wpdb->prepare("SELECT HTTTID, HTTTTEN, NHID FROM `{$t}` WHERE HTTTID=%s LIMIT 1", $id), ARRAY_A);
        return $row
            ? ['id' => (string) $row['HTTTID'], 'ten' => (string) $row['HTTTTEN'], 'nhid' => (string) ($row['NHID'] ?? '')]
            : [];
    }

    /** Resolve 1 hình thức thanh toán theo TÊN từ danh mục đã sync -> [id, ten]. */
    private static function httt_by_name(string $ten): array
    {
        global $wpdb;
        $t = $wpdb->base_prefix . 'htsoft_hinhthuctt'; // global: chung toàn network
        if ($wpdb->get_var("SHOW TABLES LIKE '{$t}'") !== $t) {
            return [];
        }
        $row = $wpdb->get_row($wpdb->prepare("SELECT HTTTID, HTTTTEN FROM `{$t}` WHERE HTTTTEN=%s LIMIT 1", $ten), ARRAY_A);
        return $row ? ['id' => (string) $row['HTTTID'], 'ten' => (string) $row['HTTTTEN']] : [];
    }

    /**
     * Dòng hàng của một phiếu xuất local -> lines cho connector.
     *
     * Cột `price` bên mình là giá TRƯỚC thuế. HTsoft nhận THUE=0 nên `giaban` phải
     * là GIÁ BÁN CUỐI cho người dùng (ĐÃ GỒM THUẾ). Quy đổi giữ đúng tổng tiền khách
     * trả cho cả dòng:
     *   tiền khách trả (gồm thuế) = price*sl - CK_trước_thuế + tiền_thuế
     *   giaban (gồm thuế, /1 đơn vị) = round(price * (1 + thuế%/100))
     *   chietkhau (trên giá gồm thuế) = giaban*sl - tiền khách trả
     * -> tt = sl*giaban - chietkhau = đúng tiền khách trả (khớp bill).
     */
    private static function build_lines(int $export_ledger_id): array
    {
        global $wpdb;
        $t = $wpdb->prefix . 'local_ledger_item';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT local_product_sku, quantity, price,
                    local_ledger_item_tax_percent    AS tax,
                    local_ledger_item_discount_amount AS ck_pretax,
                    local_ledger_item_tax_amount      AS tax_amt,
                    local_ledger_item_note            AS note,
                    local_ledger_item_unit_name       AS unit_name,
                    local_ledger_item_unit_ratio      AS unit_ratio,
                    local_ledger_item_unit_quantity   AS unit_qty
               FROM `{$t}` WHERE local_ledger_id=%d",
            $export_ledger_id
        ), ARRAY_A);

        $lines = [];
        foreach ((array) $rows as $it) {
            $sku = trim((string) ($it['local_product_sku'] ?? ''));
            $sl  = (float) ($it['quantity'] ?? 0);
            if ($sku === '' || $sl <= 0) {
                continue;
            }
            $price     = (float) ($it['price'] ?? 0);         // đơn giá TRƯỚC thuế
            $tax       = (float) ($it['tax'] ?? 0);           // thuế suất %
            $ck_pretax = (float) ($it['ck_pretax'] ?? 0);     // CK cả dòng, trước thuế
            $tax_amt   = (float) ($it['tax_amt'] ?? 0);       // tiền thuế cả dòng (sau CK)

            $rate = (float) ($it['unit_ratio'] ?? 1);
            if ($rate <= 0) {
                $rate = 1.0;
            }

            $consumer_total = round($price * $sl - $ck_pretax + $tax_amt); // tiền khách trả cả dòng

            /*
             * ─── GIÁ BÁN CUỐI LÀM TRÒN Ở ĐƠN VỊ BÁN, KHÔNG Ở ĐƠN VỊ GỐC ─────────
             *
             * Trước đây làm tròn giá gồm thuế theo ĐVT GỐC (hộp) rồi để connector
             * nhân ngược lên ĐVT bán (× tỉ lệ). Khi 1 Lốc = N hộp mà giá/hộp lẻ,
             * cú làm tròn ở hộp bị khuếch đại ra Lốc:
             *   round(4012.346 × 1.08) × 6 = 4333 × 6 = 25.998  (lệch −2/Lốc → −24 cả dòng)
             * trong khi khách mua theo Lốc @ 26.000. HTsoft native cũng lưu giá
             * theo ĐVT bán (26.000/Lốc), giá/hộp để full precision cho tồn.
             *
             * Nay LÀM TRÒN Ở ĐVT BÁN: round(4012.346 × 6 × 1.08) = 26.000, rồi suy
             * ngược giá/hộp = 26.000/6 (full precision). Khớp giỏ + HTsoft, hết lẻ.
             */
            $dg_sale = round($price * $rate * (1 + $tax / 100)); // giá gồm thuế / ĐVT BÁN (vd 26.000)
            $dg      = $rate != 0 ? ($dg_sale / $rate) : $dg_sale; // giá gồm thuế / ĐVT GỐC (full precision)
            $sale_qty = $rate != 0 ? ($sl / $rate) : $sl;         // SL theo ĐVT bán (vd 12)
            $ck = max(0.0, round($dg_sale * $sale_qty - $consumer_total)); // CK (VND) ở mức ĐVT bán

            $lines[] = [
                'mhcode'      => $sku,
                'soluong'     => $sl,                                 // theo ĐƠN VỊ GỐC (nhỏ nhất)
                'giaban'      => $dg,                                 // giá gồm thuế / ĐVT gốc (full precision)
                'giaban_sale' => $dg_sale,                            // giá gồm thuế / ĐVT bán (ĐÃ tròn) -> DONGIASALE
                'chietkhau'   => $ck,
                'ghi_chu'     => mb_substr((string) ($it['note'] ?? ''), 0, 100), // GHICHU nvarchar(100)
                'unit_name'   => trim((string) ($it['unit_name'] ?? '')),         // ĐVT bán -> UNITID
                'qty_rate'    => $rate,                                            // tỉ lệ quy đổi ĐVT bán -> gốc
                'soluong_ex'  => (float) ($it['unit_qty'] ?? 0),                  // SL theo ĐVT bán
            ];
        }
        return $lines;
    }

    /** Phiếu xuất (type SALE) con của một phiếu bán. */
    private static function export_ledger_of(int $sale_ledger_id): int
    {
        global $wpdb;
        $t = $wpdb->prefix . 'local_ledger';
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_id FROM `{$t}`
              WHERE local_ledger_parent_id=%d AND local_ledger_type=%d
                AND (is_deleted=0 OR is_deleted IS NULL)
              ORDER BY local_ledger_id LIMIT 1",
            $sale_ledger_id,
            self::type_sale()
        ));
    }

    /* ------------------------------------------------------------------ meta */

    private static function get_meta(int $sale_ledger_id): array
    {
        global $wpdb;
        $t = $wpdb->prefix . 'local_ledger';
        if (!$wpdb->get_var("SHOW COLUMNS FROM `{$t}` LIKE 'local_ledger_advance_meta'")) {
            return [];
        }
        $raw = $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_advance_meta FROM `{$t}` WHERE local_ledger_id=%d",
            $sale_ledger_id
        ));
        $meta = json_decode((string) $raw, true);
        return (is_array($meta) && isset($meta[self::META_KEY]) && is_array($meta[self::META_KEY]))
            ? $meta[self::META_KEY] : [];
    }

    private static function save_meta(int $sale_ledger_id, array $data): void
    {
        global $wpdb;
        $t = $wpdb->prefix . 'local_ledger';
        if (!$wpdb->get_var("SHOW COLUMNS FROM `{$t}` LIKE 'local_ledger_advance_meta'")) {
            return;
        }
        $raw = $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_advance_meta FROM `{$t}` WHERE local_ledger_id=%d",
            $sale_ledger_id
        ));
        $meta = json_decode((string) $raw, true);
        $meta = is_array($meta) ? $meta : [];
        $meta[self::META_KEY] = $data;
        $wpdb->update(
            $t,
            ['local_ledger_advance_meta' => wp_json_encode($meta, JSON_UNESCAPED_UNICODE)],
            ['local_ledger_id' => $sale_ledger_id]
        );
    }

    /**
     * Lưu NHÃN HTTT header mà HTsoft đang hiển thị cho hóa đơn (Đa HTTT / Đối trừ công nợ /
     * hình thức cụ thể) vào SALE meta (local_ledger_meta) field 'payment_method_label_htsoft'.
     * Báo cáo sẽ ƯU TIÊN nhãn này (đã đẩy -> HTsoft là gốc). KHÔNG đụng payment_method_label
     * gốc (trang Đơn hàng vẫn dùng). Đơn chưa đẩy -> không có field này -> báo cáo dùng nhãn local.
     */
    private static function store_invoice_httt_label(int $order_id, string $label): void
    {
        global $wpdb;
        $label = trim($label);
        if ($order_id <= 0 || $label === '') {
            return;
        }
        $lt  = $wpdb->prefix . 'local_ledger';
        $mid = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_meta_id FROM `{$lt}` WHERE local_ledger_id=%d",
            $order_id
        ));
        if ($mid <= 0) {
            return;
        }
        $mt = $wpdb->prefix . 'local_ledger_meta';
        $m  = json_decode((string) $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_meta_value FROM `{$mt}` WHERE local_ledger_meta_id=%d",
            $mid
        )), true);
        $m = is_array($m) ? $m : [];
        if (($m['payment_method_label_htsoft'] ?? '') === $label) {
            return; // không đổi -> khỏi ghi
        }
        $m['payment_method_label_htsoft'] = $label;
        $wpdb->update($mt, ['local_ledger_meta_value' => wp_json_encode($m, JSON_UNESCAPED_UNICODE)], ['local_ledger_meta_id' => $mid]);
    }

    /* --------------------------------------------------------------- push */

    /**
     * Đẩy 1 đơn (theo id phiếu bán = order_id) lên HTsoft. Idempotent.
     * Trả ['ok'=>bool, 'so_phieu'=>..., 'so_phieu_z'=>..., 'error'?=>...].
     */
    public static function push_order(int $sale_ledger_id): array
    {
        global $wpdb;
        if (!self::push_enabled()) {
            return self::push_off_result(); // site đang TẮT đẩy -> chỉ bán local
        }
        if (!self::ready()) {
            return ['ok' => false, 'error' => 'Chưa bật cổng HTsoft (tgs_htsoft_connector).'];
        }
        $sale_ledger_id = (int) $sale_ledger_id;
        if ($sale_ledger_id <= 0) {
            return ['ok' => false, 'error' => 'Thiếu mã đơn.'];
        }
        if ($blk = self::book_close_block($sale_ledger_id)) {
            return ['ok' => false, 'error' => $blk, 'book_closed' => true];
        }

        $lt = $wpdb->prefix . 'local_ledger';
        $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$lt}` WHERE local_ledger_id=%d", $sale_ledger_id));
        if (!$order) {
            return ['ok' => false, 'error' => 'Không tìm thấy đơn.'];
        }

        $meta = self::get_meta($sale_ledger_id);
        // Đã đẩy trọn vẹn -> trả luôn (không tạo trùng).
        if (!empty($meta['bhdcode']) && ($meta['status'] ?? '') === 'ok') {
            return ['ok' => true, 'so_phieu' => (string) $meta['bhdcode'],
                'so_phieu_z' => (string) ($meta['bhdcode_z'] ?? ''), 'already' => true];
        }

        $branch = self::branch_context();
        if ($branch['srid'] === '' || $branch['code_prefix'] === '') {
            return ['ok' => false, 'error' => 'Site chưa gán chi nhánh HTsoft (Cấu trúc Multisite → Chỉnh sửa Site).'];
        }
        if ($branch['kho_code'] === '') {
            return ['ok' => false, 'error' => 'Site chưa gán kho (tgs_site_code). Đồng bộ Phân kho trước.'];
        }

        $cust = self::customer_of($order->local_ledger_person_id);
        $svc = new TGS_HTsoft_Invoice(new TGS_HTsoft_Client(TGS_HTsoft_Config::db()));

        // Lý do xuất + Ca + ngày: lấy từ lựa chọn UI đã lưu trên đơn (advance_meta),
        // ca suy từ giờ bán (khớp cách POS hiển thị: <12h = Ca sáng, còn lại Ca chiều).
        $adv = (string) ($order->local_ledger_advance_meta ?? '');
        $ldx_code = class_exists('TGS_POS_Export_Reason')
            ? (string) TGS_POS_Export_Reason::read_from_meta($adv) : '';
        $kenh_ban = class_exists('TGS_POS_Sale_Source')
            ? (string) TGS_POS_Sale_Source::read_from_meta($adv) : '';
        $ngay_hd = (string) ($order->created_at ?? '') ?: current_time('mysql');
        $hour = (int) date('G', strtotime($ngay_hd) ?: time());
        $ca_ten = $hour < 12 ? 'Ca sáng' : 'Ca chiều';

        // Phiếu thu theo hình thức (Đa HTTT -> nhiều) + HTTT ĐẠI DIỆN cho HÓA ĐƠN:
        // 1 loại -> loại đó; nhiều loại khác nhau -> "Đa HTTT". (Phiếu thu vẫn lưu chuẩn từng loại.)
        $payments = self::payments_of($order);
        $inv_httt = self::representative_httt($payments);

        // Đơn ĐỔI TRẢ (có đối trừ) -> HTTT đại diện của HÓA ĐƠN phụ thuộc khách CÓ trả thêm hay không:
        //  - CÓ trả thêm ($payments != rỗng, vd QR VTB CT): hóa đơn được thanh toán bằng NHIỀU hình thức
        //    (ĐỐI TRỪ phần hoàn + hình thức khách trả thêm) -> "Đa HTTT". Kế toán yêu cầu: phiếu bán bị
        //    đối trừ mà khách trả thêm bằng QR PHẢI là "Đa HTTT" mới đối chiếu QR được.
        //  - KHÔNG trả thêm (đối trừ phủ HẾT, $payments rỗng): -> "Đối trừ công nợ".
        // (Các phiếu thu bổ sung vẫn giữ HTTT thật của chúng — $payments không đổi.) CASE MỞ: filter đổi tên.
        // 28/09/2026: CHỈ "Đa HTTT" khi khách trả thêm có ÍT NHẤT 1 khoản QR VTB CT; còn lại "Đối trừ công nợ".
        if (self::has_offset_netting($order)) {
            $offset_httt_name = self::exchange_httt_name($payments);
            $htt_dt = self::httt_by_name($offset_httt_name);
            if (!empty($htt_dt['id'])) {
                $inv_httt = ['id' => $htt_dt['id'], 'ten' => $htt_dt['ten']];
            }
        }

        // BÁN NỢ (Ghi thu sau): hóa đơn KHÔNG phiếu thu -> header BANHOADON = "Công nợ"
        // (còn nợ toàn bộ). Thu tiền sau qua Lịch sử thanh toán sẽ sinh phiếu thu + re-đẩy.
        $is_credit = self::is_credit_sale($order);
        if ($is_credit) {
            $cn = self::httt_by_name((string) apply_filters('tgs_pos_htsoft_credit_httt_name', 'Công nợ'));
            if (!empty($cn['id'])) {
                $inv_httt = ['id' => $cn['id'], 'ten' => $cn['ten']];
            }
        }

        $base_payload = [
            'khach'    => ['ma' => $cust['code'], 'ten' => $cust['name'], 'di_dong' => $cust['phone']],
            'nvid'     => $branch['nvid'],
            'branch'   => $branch,
            'ldx_code' => $ldx_code,   // XBA/XBB… -> connector resolve LDXID
            'ca_ten'   => $ca_ten,     // Ca sáng/Ca chiều -> connector resolve CAID
            'kenh_ban' => $kenh_ban,   // Nguồn bán (Gần shop/Website…) -> BANHOADON.BDCODE
            'invoice_httt_id'  => $inv_httt['id'],  // HTTT đại diện -> header BANHOADON.HTTTID/HTTTTEN
            'invoice_httt_ten' => $inv_httt['ten'],
            'payments' => $payments,   // phiếu thu theo hình thức (Đa HTTT -> nhiều)
            // Đơn ĐỔI TRẢ: cho phép hóa đơn KHÔNG phiếu thu khi khách trả thêm 0đ (payments
            // rỗng vì dòng đối trừ đã bị bỏ). Giữ CÒN NỢ = tổng -> để BANHOANTRADOITRU đối trừ.
            // Không có cờ này -> connector auto tạo phiếu thu tiền mặt -> hết nợ -> KHÔNG đối trừ được.
            'allow_no_receipt' => self::has_offset_netting($order) || $is_credit,
            'ngay_hd'  => $ngay_hd,    // ngày bán thật (không dùng now())
            'ghi_chu'  => mb_substr((string) $order->local_ledger_note, 0, 100), // DIENGIAI nvarchar(100)
        ];

        // ── PHIẾU CHÍNH ─────────────────────────────────────────────────────
        $main_code = (string) ($meta['bhdcode'] ?? '');
        $main_bhdid = (string) ($meta['bhdid'] ?? '');
        $main_receipts = is_array($meta['receipts'] ?? null) ? $meta['receipts'] : [];
        if ($main_code === '') {
            $main_export = self::export_ledger_of($sale_ledger_id);
            if ($main_export <= 0) {
                return ['ok' => false, 'error' => 'Không tìm thấy phiếu xuất của đơn.'];
            }
            $main_lines = self::build_lines($main_export);
            if (empty($main_lines)) {
                return ['ok' => false, 'error' => 'Đơn không có dòng hàng hợp lệ để đẩy.'];
            }
            $payload = $base_payload;
            $payload['lines'] = $main_lines;
            /*
             * KHÔNG ép mã local làm số phiếu: prefix local (tgs_site_code, có thể 6
             * ký tự như "CNTEST") lệch với prefix HTsoft (LEFT(TEN,5) = "CNTES"),
             * mã local dài hơn -> tràn cột phiếu thu. Để HTsoft TỰ CẤP số kế tiếp
             * (getNextBhdCode: đúng format 12 ký tự + chống trùng sẵn). Lưu mã HTsoft
             * cấp vào meta để đối chiếu.
             */
            // KHÓA theo CHI NHÁNH khi cấp số phiếu: BHDCODE không có unique index (HTsoft
            // chỉ IF EXISTS trong sproc, không atomic) -> 2 người đẩy cùng lúc có thể trùng.
            // GET_LOCK (network-wide, mọi site/user cùng MySQL) serialize -> tuyệt đối không trùng.
            /*
             * BTsoft LÀ NƠI CẤP MÃ PHIẾU (09/10/2026, xem docs/ma-phieu-hai-che-do.md):
             * HTsoft không tự cấp số nữa — gửi mã phiếu bán của mình ({shop}AA… hoặc
             * {shop}BT…) làm số phiếu để HTsoft ghi ĐÚNG mã đó. Connector chỉ tự lấy
             * số khác khi mã đã tồn tại bên HTsoft (khi đó mã local được ghi đè theo
             * ở reconcile_local_codes để hai bên vẫn khớp).
             *
             * Chỉ gửi mã thuộc dãy của shop và dài tối đa 12 ký tự (cột số phiếu /
             * phiếu thu HTsoft); mã cũ kiểu BTAA… hay mã quá dài thì để HTsoft cấp.
             */
            if (class_exists('TGS_POS_Sale_Code') && method_exists('TGS_POS_Sale_Code', 'own_series_seq')) {
                $own_code = strtoupper(trim((string) $order->local_ledger_code));
                if (TGS_POS_Sale_Code::own_series_seq($own_code) > 0 && strlen($own_code) <= 12) {
                    $payload['so_phieu'] = $own_code;
                }
            }
            $lock = self::acquire_branch_lock((string) $branch['code_prefix']);
            try {
                $r = $svc->createRetail($payload, false, false);
            } finally {
                self::release_branch_lock($lock);
            }
            if (empty($r['ok'])) {
                $raw = (string) ($r['error'] ?? '');
                self::save_meta($sale_ledger_id, ['status' => 'failed', 'error' => $raw,
                    'at' => current_time('mysql')]);
                // Trả câu lỗi RÕ RÀNG (hết tồn / trùng số / kết nối...) cho nhân viên đối soát.
                return ['ok' => false, 'error' => self::friendly_push_error($raw), 'raw' => $raw];
            }
            $main_code = (string) $r['so_phieu'];
            $main_bhdid = (string) ($r['bhdid'] ?? '');
            $main_receipts = is_array($r['receipts'] ?? null) ? $r['receipts'] : [];

            /*
             * ── CHỐT CHỐNG TRÙNG NGAY LẬP TỨC ──────────────────────────────
             * Phiếu chính (kèm phiếu thu) đã nằm trên HTsoft — mà HTsoft xóa
             * không được. Lưu mã vào meta NGAY, trước khi làm bill Z / đối
             * chiếu mã. Nếu các bước sau lỗi và nhân viên bấm "Đẩy lại", lần
             * sau đọc thấy meta['bhdcode'] -> KHÔNG tạo lại phiếu chính (chỉ
             * làm nốt phần còn thiếu). status='partial' để luồng vẫn chạy tiếp.
             */
            self::save_meta($sale_ledger_id, [
                'bhdcode'   => $main_code,
                'bhdid'     => $main_bhdid,
                'status'    => 'partial',
                'receipts'  => $main_receipts,
                'pushed_at' => current_time('mysql'),
            ]);
        }
        $result_meta = ['bhdcode' => $main_code, 'bhdid' => $main_bhdid,
            'status' => 'ok', 'pushed_at' => current_time('mysql')];
        if (!empty($main_receipts)) {
            $result_meta['receipts'] = $main_receipts; // phiếu thu HTsoft đã tạo (mã + hình thức + số tiền)
        }
        if (!empty($meta['bhdcode_z'])) {
            $result_meta['bhdcode_z'] = (string) $meta['bhdcode_z'];
            $result_meta['bhdid_z'] = (string) ($meta['bhdid_z'] ?? '');
        }

        // ── PHIẾU PHỤ Z (nếu đơn có tách) ──────────────────────────────────
        if (empty($result_meta['bhdcode_z'])) {
            $child_sale = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT local_ledger_id FROM `{$lt}`
                  WHERE local_ledger_parent_id=%d AND local_ledger_type=%d
                    AND (is_deleted=0 OR is_deleted IS NULL)
                  ORDER BY local_ledger_id LIMIT 1",
                $sale_ledger_id,
                self::type_sale_order()
            ));
            if ($child_sale > 0) {
                $child_export = self::export_ledger_of($child_sale);
                $child_lines = $child_export > 0 ? self::build_lines($child_export) : [];
                if (!empty($child_lines)) {
                    $payloadZ = $base_payload;
                    $payloadZ['lines'] = $child_lines;
                    $payloadZ['so_phieu'] = $main_code; // phụ = mã chính + 'Z'
                    $rz = $svc->createRetail($payloadZ, false, true);
                    if (empty($rz['ok'])) {
                        // Chính đã tạo, phụ lỗi -> lưu 'partial', lần đẩy lại chỉ làm nốt Z.
                        $result_meta['status'] = 'partial';
                        $result_meta['error_z'] = (string) ($rz['error'] ?? '');
                        self::save_meta($sale_ledger_id, $result_meta);
                        return ['ok' => false, 'so_phieu' => $main_code,
                            'error' => self::friendly_push_error((string) ($rz['error'] ?? '')),
                            'raw'   => (string) ($rz['error'] ?? '')];
                    }
                    $result_meta['bhdcode_z'] = (string) $rz['so_phieu'];
                    $result_meta['bhdid_z'] = (string) ($rz['bhdid'] ?? '');
                }
            }
        }

        // Đồng bộ mã local về CHUẨN HTsoft: phiếu bán = mã hóa đơn, phiếu thu = mã BPTTCODE HTsoft.
        // Chỉ là cosmetic (khớp mã) — LỖI Ở ĐÂY KHÔNG được làm đơn trả ok=false rồi
        // bắt đẩy lại (phiếu đã nằm trên HTsoft, đẩy lại = duplicate). Nuốt lỗi.
        try {
            self::reconcile_local_codes(
                $sale_ledger_id,
                $main_code,
                (string) ($result_meta['bhdcode_z'] ?? ''), // mã Z do HTsoft trả về
                $result_meta['receipts'] ?? []
            );
        } catch (\Throwable $e) {
            // bỏ qua: mã local lệch có thể sửa sau, không đáng tạo phiếu trùng.
        }

        self::save_meta($sale_ledger_id, $result_meta);
        // Nhãn HTTT header HTsoft (Đa HTTT / Đối trừ công nợ / hình thức cụ thể) -> lưu cho báo cáo.
        self::store_invoice_httt_label($sale_ledger_id, (string) ($inv_httt['ten'] ?? ''));

        // ── ĐỔI TRẢ: đối trừ phiếu hoàn ↔ phiếu bán mới trên HTsoft ────────────
        // Đơn này là "hoàn kết hợp đổi trả" -> link BANHOANTRADOITRU để phiếu bán mới
        // hết nợ và phiếu hoàn tất toán (thay cho phiếu chi). Chạy Ở ĐÂY vì lúc này cả
        // phiếu hoàn (đẩy trước, ở return_committed) lẫn phiếu bán đều đã lên HTsoft.
        // Best-effort: lỗi CHỈ log, KHÔNG làm đơn trả ok=false (phiếu đã trên HTsoft).
        try {
            self::maybe_link_return_offset($sale_ledger_id, $main_code, $svc);
        } catch (\Throwable $e) {
            error_log('[TGS POS] Doi tru phieu hoan loi (sale ' . $sale_ledger_id . '): ' . $e->getMessage());
        }

        return ['ok' => true, 'sale_code' => $main_code, 'so_phieu' => $main_code,
            'so_phieu_z' => (string) ($result_meta['bhdcode_z'] ?? '')];
    }

    /**
     * Site ĐANG bật đẩy nhưng ĐẨY LỖI mà vẫn lưu local (mã BT): (1) ghi chú
     * "[Chưa đẩy HTsoft]" vào phiếu BÁN + các phiếu THU con + phiếu HOÀN (đổi trả);
     * (2) bắn Zalo cảnh báo qua tgs_audit_log (mã đơn/hoàn ở shop nào + mấy phiếu thu
     * local chưa đẩy). CHỈ gọi khi push_enabled — site TẮT đẩy thì BT là bình thường,
     * KHÔNG cảnh báo. Best-effort: lỗi ở đây chỉ log, không làm hỏng đơn đã lưu.
     */
    public static function warn_local_not_pushed(int $sale_ledger_id, string $error = ''): void
    {
        global $wpdb;
        try {
            $sale_ledger_id = (int) $sale_ledger_id;
            if ($sale_ledger_id <= 0) {
                return;
            }
            $lt = $wpdb->prefix . 'local_ledger';

            $sale_code = (string) $wpdb->get_var($wpdb->prepare(
                "SELECT local_ledger_code FROM `{$lt}` WHERE local_ledger_id=%d",
                $sale_ledger_id
            ));

            // (1) Ghi chú "chưa đẩy" cho phiếu bán + phiếu thu con + phiếu hoàn (đổi trả).
            self::append_not_pushed_note($sale_ledger_id);

            $receipt_type = defined('TGS_LEDGER_TYPE_RECEIPT') ? TGS_LEDGER_TYPE_RECEIPT : 7;
            $receipt_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT local_ledger_id FROM `{$lt}`
                  WHERE local_ledger_parent_id=%d AND local_ledger_type=%d
                    AND (is_deleted=0 OR is_deleted IS NULL)",
                $sale_ledger_id,
                $receipt_type
            ));
            foreach ($receipt_ids as $rid) {
                self::append_not_pushed_note((int) $rid);
            }
            $receipt_count = count($receipt_ids);

            $return_id = self::offset_return_id_of($sale_ledger_id);
            $return_code = '';
            if ($return_id > 0) {
                self::append_not_pushed_note($return_id);
                $return_code = (string) $wpdb->get_var($wpdb->prepare(
                    "SELECT local_ledger_code FROM `{$lt}` WHERE local_ledger_id=%d",
                    $return_id
                ));
            }

            // (2) Bắn Zalo qua tgs_audit_log (severity 'sensitive' -> enqueue nếu action bật).
            if (!class_exists('TGS_Audit_Log')) {
                return;
            }
            $branch  = self::branch_context();
            $blog_id = (int) get_current_blog_id();
            $shop    = trim((string) ($branch['kho_code'] ?? ''));
            $name    = (string) get_bloginfo('name');
            $shop_label = ($shop !== '' ? $shop : ('#' . $blog_id)) . ($name !== '' ? " ({$name})" : '');
            $when = date_i18n('H:i d/m/Y');
            $err  = trim($error);

            $rows = [
                '⚠️ KHÔNG ĐẨY ĐƯỢC HTSOFT (đã lưu local, mã BT)',
                'Shop ' . $shop_label . ' — ' . $when,
                'Phiếu bán: ' . ($sale_code !== '' ? $sale_code : ('#' . $sale_ledger_id)),
            ];
            if ($return_code !== '') {
                $rows[] = 'Phiếu hoàn (đổi trả): ' . $return_code;
            }
            $rows[] = 'Số phiếu thu local chưa đẩy: ' . $receipt_count;
            if ($err !== '') {
                $rows[] = 'Lý do: ' . $err;
            }
            $rows[] = 'Đẩy lại HTsoft sau khi xử lý.';
            $text = implode("\n", $rows);

            TGS_Audit_Log::record([
                'channel'   => 'htsoft_push',
                'action'    => 'push_failed',
                'severity'  => 'sensitive',
                'site'      => ['blog_id' => $blog_id, 'code' => $shop, 'name' => $name],
                'target'    => ['type' => 'sale', 'id' => $sale_ledger_id, 'code' => $sale_code,
                    'return_code' => $return_code, 'receipts' => $receipt_count],
                'summary'   => 'Không đẩy được phiếu bán ' . $sale_code . ' lên HTsoft; đã lưu local (mã BT).',
                'zalo_text' => $text,
            ]);
        } catch (\Throwable $e) {
            error_log('[TGS POS] warn_local_not_pushed loi (sale ' . $sale_ledger_id . '): ' . $e->getMessage());
        }
    }

    /** Thêm dấu "[Chưa đẩy HTsoft]" vào local_ledger_note (không lặp). */
    private static function append_not_pushed_note(int $ledger_id): void
    {
        global $wpdb;
        $ledger_id = (int) $ledger_id;
        if ($ledger_id <= 0) {
            return;
        }
        $lt = $wpdb->prefix . 'local_ledger';
        $marker = '[Chưa đẩy HTsoft]';
        $note = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_note FROM `{$lt}` WHERE local_ledger_id=%d",
            $ledger_id
        ));
        if (mb_strpos($note, $marker) !== false) {
            return; // đã có
        }
        $new = $note === '' ? $marker : trim($note . ' ' . $marker);
        $wpdb->update($lt, ['local_ledger_note' => $new], ['local_ledger_id' => $ledger_id]);
    }

    /** return_ledger_id của phiếu hoàn ĐỐI TRỪ gắn với đơn bán (từ meta payment_receipts). 0 nếu không. */
    private static function offset_return_id_of(int $sale_ledger_id): int
    {
        global $wpdb;
        $lt = $wpdb->prefix . 'local_ledger';
        $mt = $wpdb->prefix . 'local_ledger_meta';
        $mid = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_meta_id FROM `{$lt}` WHERE local_ledger_id=%d",
            $sale_ledger_id
        ));
        if ($mid <= 0) {
            return 0;
        }
        $mv = $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_meta_value FROM `{$mt}` WHERE local_ledger_meta_id=%d",
            $mid
        ));
        $m = json_decode((string) $mv, true);
        $receipts = (is_array($m) && !empty($m['payment_receipts']) && is_array($m['payment_receipts']))
            ? $m['payment_receipts'] : [];
        foreach ($receipts as $r) {
            if (!empty($r['offset_netting']) && (int) ($r['offset_return_ledger_id'] ?? 0) > 0) {
                return (int) $r['offset_return_ledger_id'];
            }
        }
        return 0;
    }

    /**
     * Đẩy GHI CHÚ đã sửa của phiếu bán lên HTsoft (BANHOADON.DIENGIAI). Gọi khi kế toán/nhân
     * viên sửa ghi chú đơn. CHỈ diễn giải — không đụng dòng hàng/hạch toán. Đơn CHƯA lên HTsoft
     * (mã BT, chưa có bhdcode) -> bỏ qua (ghi chú sẽ theo lên khi đẩy đơn sau), KHÔNG lỗi.
     * Site TẮT đẩy -> no-op. Best-effort.
     */
    /**
     * TỒN từ HTsoft cho các MÃ HÀNG của SHOP hiện tại (kho = tgs_site_code / branch_context).
     * Trả [mhcode => (float) tồn], hoặc NULL nếu KHÔNG lấy được (thiếu connector / chưa gán kho /
     * lỗi kết nối) — caller dùng NULL để FALLBACK sang local. Chỉ đọc (NOLOCK), an toàn cho DB HTsoft.
     */
    public static function htsoft_stock(array $codes): ?array
    {
        // Chỉ shop ĐANG BẬT ĐẨY mới lấy tồn HTsoft (HTsoft là gốc của shop đó). Site tắt đẩy /
        // thiếu connector -> NULL để caller fallback tồn local.
        if (!self::ready() || !self::push_enabled()) {
            return null;
        }
        $codes = array_values(array_filter(array_map(static function ($c) {
            return trim((string) $c);
        }, $codes), 'strlen'));
        if (!$codes) {
            return [];
        }
        $branch = self::branch_context();
        $kho = trim((string) ($branch['kho_code'] ?? ''));
        if ($kho === '') {
            return null; // site chưa gán kho (tgs_site_code) -> fallback local
        }

        /*
         * CACHE TTL NGẮN per-(kho, mã hàng) qua object cache. Giảm số round-trip sang HTsoft
         * từ xa khi search-as-you-type / kiểm tra tồn / modal KM đọc cùng mã liên tục. AN TOÀN:
         * số chốt thật vẫn do HTsoft enforce lúc đẩy phiếu (sp_InsertBANCTHOADON), cache lệch
         * vài giây không ảnh hưởng. TTL chỉnh qua filter 'tgs_htsoft_stock_cache_ttl' (0 = tắt cache).
         * Object cache: production có Redis/Memcached -> cache liên request; localhost không có
         * -> chỉ dedupe trong 1 request (vẫn lợi khi 1 lần đọc nhiều mã).
         */
        $ttl   = (int) apply_filters('tgs_htsoft_stock_cache_ttl', 8);
        $group = 'tgs_htsoft_stock';
        $out   = [];
        $miss  = [];
        foreach ($codes as $c) {
            $hit = ($ttl > 0) ? wp_cache_get($kho . ':' . $c, $group) : false;
            if ($hit !== false && is_numeric($hit)) {
                $out[$c] = (float) $hit;
            } else {
                $miss[] = $c;
            }
        }
        if (!$miss) {
            return $out;
        }

        try {
            $svc = self::htsoft_service();
            if (!$svc) { return null; }
            $fresh = $svc->stockByKho($kho, $miss);
        } catch (\Throwable $e) {
            error_log('[TGS POS] htsoft_stock loi (kho ' . $kho . '): ' . $e->getMessage());
            return null; // lỗi -> fallback local (toàn bộ, cho nhất quán)
        }
        foreach ($miss as $c) {
            $ton = (float) ($fresh[$c] ?? 0);
            $out[$c] = $ton;
            if ($ttl > 0) {
                wp_cache_set($kho . ':' . $c, $ton, $group, $ttl);
            }
        }
        return $out;
    }

    /**
     * DÙNG CHUNG 1 kết nối HTsoft cho cả request (tồn + giá + tên/thuế lúc tìm kiếm
     * bắn 3 truy vấn liên tiếp — nếu mỗi cái mở kết nối SQL Server mới thì rất chậm).
     * Trả TGS_HTsoft_Invoice | null (không kết nối được).
     */
    private static $ht_service = null;
    private static $ht_service_tried = false;
    private static function htsoft_service()
    {
        if (self::$ht_service_tried) {
            return self::$ht_service;
        }
        self::$ht_service_tried = true;
        if (!class_exists('TGS_HTsoft_Invoice') || !class_exists('TGS_HTsoft_Client') || !class_exists('TGS_HTsoft_Config')) {
            return self::$ht_service = null;
        }
        try {
            self::$ht_service = new TGS_HTsoft_Invoice(new TGS_HTsoft_Client(TGS_HTsoft_Config::db()));
        } catch (\Throwable $e) {
            error_log('[TGS POS] htsoft_service loi: ' . $e->getMessage());
            self::$ht_service = null;
        }
        return self::$ht_service;
    }

    /**
     * GIÁ BÁN LẺ THẬT từ HTsoft cho POS (đối chiếu giá). ĐỌC là read-only nên KHÔNG cần
     * BẬT ĐẨY — chỉ cần có connector (ready()). Trả [sku => [unit => price]];
     * NULL khi không có connector / thiếu kho / LỖI → caller giữ giá local (fallback).
     */
    public static function htsoft_prices(array $codes): ?array
    {
        if (!self::ready() || !self::live_read_on()) {
            return null;
        }
        $codes = array_values(array_filter(array_map(static function ($c) {
            return trim((string) $c);
        }, $codes), 'strlen'));
        if (!$codes) {
            return [];
        }
        $branch = self::branch_context();
        $kho = trim((string) ($branch['kho_code'] ?? ''));
        if ($kho === '') {
            return null; // site chưa gán kho -> fallback giá local
        }
        try {
            $svc = self::htsoft_service();
            if (!$svc) { return null; }
            return $svc->priceByKho($kho, $codes);
        } catch (\Throwable $e) {
            error_log('[TGS POS] htsoft_prices loi (kho ' . $kho . '): ' . $e->getMessage());
            return null; // lỗi -> giá local
        }
    }

    /**
     * CHUYỂN KHO NỘI BỘ — POLL phiếu liên quan chi nhánh của shop (chỉ ĐỌC).
     * Kéo phiếu có UPDATEDDATE > $since (mốc lần trước) trong $days ngày. NULL khi
     * thiếu connector/CN. Caller (BTsoft) lưu mốc = max(UPDATEDDATE) cho lần sau.
     *
     * @return array|null [ [header + 'lines'=>[...] ], ... ]
     */
    public static function htsoft_transfers_poll(?string $since, int $days = 7): ?array
    {
        if (!self::ready()) {
            return null;
        }
        $branch = self::branch_context();
        $srid = trim((string) ($branch['srid'] ?? ''));
        if ($srid === '') {
            return null; // site chưa gán chi nhánh
        }
        try {
            $client = new TGS_HTsoft_Client(TGS_HTsoft_Config::db());
            return $client->transfersForShop($srid, $since, max(1, (int) $days));
        } catch (\Throwable $e) {
            error_log('[TGS POS] htsoft_transfers_poll loi: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * MÃ (PCKCODE) các phiếu chuyển kho CÒN tồn tại của shop (2 chiều) trong $days ngày —
     * để phát hiện phiếu ĐÃ BỊ XÓA/HỦY trên HTsoft. NULL khi thiếu connector/CN/lỗi (caller
     * KHÔNG được gỡ phiếu local khi null → tránh gỡ oan do rớt kết nối).
     */
    /**
     * Mã nào trong $codes CÒN tồn tại trên HTsoft (hỏi theo MÃ, không theo ngày).
     * NULL khi thiếu connector/lỗi → caller KHÔNG được gỡ phiếu local.
     */
    public static function htsoft_existing_transfer_codes(array $codes): ?array
    {
        if (!self::ready()) {
            return null;
        }
        try {
            $client = new TGS_HTsoft_Client(TGS_HTsoft_Config::db());
            if (!method_exists($client, 'existingTransferCodes')) {
                return null; // connector cũ chưa deploy → không gỡ (an toàn)
            }
            // Theo MÃ + CHI NHÁNH shop: phiếu bị kế toán sửa sang chi nhánh khác cũng coi là không còn.
            $srid = trim((string) (self::branch_context()['srid'] ?? ''));
            return $client->existingTransferCodes($codes, $srid);
        } catch (\Throwable $e) {
            error_log('[TGS POS] htsoft_existing_transfer_codes loi: ' . $e->getMessage());
            return null;
        }
    }

    public static function htsoft_transfer_codes(int $days = 7): ?array
    {
        if (!self::ready()) {
            return null;
        }
        $branch = self::branch_context();
        $srid = trim((string) ($branch['srid'] ?? ''));
        if ($srid === '') {
            return null;
        }
        try {
            $client = new TGS_HTsoft_Client(TGS_HTsoft_Config::db());
            return $client->transferCodesForShop($srid, max(1, (int) $days));
        } catch (\Throwable $e) {
            error_log('[TGS POS] htsoft_transfer_codes loi: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * DUYỆT 1 phiếu chuyển kho NHẬP về shop mình → GHI vào HTsoft (cộng tồn). Gate BẬT ĐẨY
     * (ghi HTsoft) + phải là phiếu SRNHAPID = CN của shop. NULL khi tắt đẩy/thiếu connector/CN.
     */
    public static function htsoft_transfer_approve(string $pckid, ?string $ldnid = null): ?array
    {
        if (!self::ready() || !self::transfer_push_enabled()) {
            return null; // ghi HTsoft chỉ khi shop BẬT đẩy CHUYỂN KHO (công tắc riêng)
        }
        $branch = self::branch_context();
        $srid = trim((string) ($branch['srid'] ?? ''));
        if ($srid === '') {
            return null;
        }
        try {
            $client = new TGS_HTsoft_Client(TGS_HTsoft_Config::db());
            return $client->approveTransfer(trim($pckid), $srid, 'CNTT-001', $ldnid);
        } catch (\Throwable $e) {
            error_log('[TGS POS] htsoft_transfer_approve loi: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Lỗi kết nối HTsoft khi duyệt.'];
        }
    }

    /**
     * ĐẨY 1 phiếu XUẤT ĐIỀU CHỈNH của POS lên HTsoft. ROUTE theo loại mặt hàng:
     *  - Vật tư/tài sản (MHTID=5|BIT1=1) → DIEUCHINH (createAdjustment, trừ tồn).
     *  - Hàng hóa (sữa…)               → hóa đơn 0đ + lý do (createRetail, allow_no_receipt).
     * NON-ATOMIC: phiếu local ĐÃ trừ tồn rồi; đây chỉ best-effort đẩy. Nhánh nào OK → lưu mã HTsoft;
     * nhánh nào lỗi → giữ nguyên (mã BT) + ghi chú để kế toán đối chiếu sau. Gate công tắc RIÊNG.
     * Trả ['ok'=>bool,'codes'=>['dc'=>..,'bhd'=>..],'errors'=>[..]] | null (tắt đẩy/thiếu CN).
     */
    public static function push_adjustment(int $ledger_id, string $reason_code = ''): ?array
    {
        if (!self::ready() || !self::adjustment_push_enabled()) {
            return null;
        }
        $branch = self::branch_context();
        if (trim((string) ($branch['srid'] ?? '')) === '' || trim((string) ($branch['kho_code'] ?? '')) === '') {
            return ['ok' => false, 'error' => 'Site chưa gán chi nhánh/kho HTsoft.'];
        }

        global $wpdb;
        $L = $wpdb->prefix . 'local_ledger';
        $I = $wpdb->prefix . 'local_ledger_item';
        $led = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$L} WHERE local_ledger_id=%d", $ledger_id), ARRAY_A);
        if (!$led) {
            return ['ok' => false, 'error' => 'Không thấy phiếu xuất điều chỉnh.'];
        }
        if ($blk = self::book_close_block((int) $ledger_id)) {
            return ['ok' => false, 'error' => $blk, 'book_closed' => true];
        }
        $items = $wpdb->get_results($wpdb->prepare(
            "SELECT local_product_sku sku, quantity, local_ledger_item_unit_name unit,
                    local_ledger_item_unit_ratio ratio, price
               FROM {$I} WHERE local_ledger_id=%d AND (is_deleted=0 OR is_deleted IS NULL)",
            $ledger_id
        ), ARRAY_A);
        if (!$items) {
            return ['ok' => false, 'error' => 'Phiếu không có dòng hàng.'];
        }

        // Mã lý do (LYDO CODE của HTsoft) — truyền từ create; rỗng thì connector dùng lý do mặc định.
        $reason = trim($reason_code);
        $ngay = (string) ($led['created_at'] ?? '') ?: current_time('mysql');
        $note = mb_substr((string) ($led['local_ledger_note'] ?? ''), 0, 600);

        try {
            $svc = self::htsoft_service();
            if (!$svc) {
                return ['ok' => false, 'error' => 'Không kết nối được HTsoft.'];
            }
            $skus = array_values(array_unique(array_map(static function ($i) { return (string) $i['sku']; }, $items)));
            $cls = $svc->classifyItems($skus); // [sku => true(vật tư/tài sản)]

            $vt = []; $hh = [];
            foreach ($items as $it) {
                $sku = (string) $it['sku'];
                if ($sku === '' || (float) $it['quantity'] <= 0) { continue; }
                $line = [
                    'mhcode'    => $sku,
                    'soluong'   => (float) $it['quantity'],
                    'giaban'    => (float) $it['price'],
                    'unit_name' => (string) $it['unit'],
                    'qty_rate'  => (float) ($it['ratio'] ?: 1),
                ];
                if (!empty($cls[$sku])) { $vt[] = $line; } else { $hh[] = $line; }
            }

            $codes = []; $errs = [];
            $base = ['branch' => $branch, 'ldx_code' => $reason, 'nvid' => $branch['nvid'], 'ngay_hd' => $ngay, 'ghi_chu' => $note];

            // Vật tư/tài sản → DIEUCHINH
            if ($vt) {
                $r = $svc->createAdjustment(array_merge($base, ['lines' => $vt]), false);
                if (!empty($r['ok'])) { $codes['dc'] = (string) $r['so_phieu']; }
                else { $errs[] = 'Vật tư: ' . self::friendly_adjustment_error((string) ($r['error'] ?? 'lỗi')); }
            }
            // Hàng hóa → hóa đơn 0đ + lý do
            if ($hh) {
                $r = $svc->createRetail(array_merge($base, [
                    'khach' => ['ma' => '', 'ten' => '', 'di_dong' => ''],
                    'ca_ten' => 'Ca sáng', 'allow_no_receipt' => true, 'lines' => $hh,
                ]), false, false);
                if (!empty($r['ok'])) { $codes['bhd'] = (string) $r['so_phieu']; }
                else { $errs[] = 'Hàng hóa: ' . self::friendly_adjustment_error((string) ($r['error'] ?? 'lỗi')); }
            }

            self::reconcile_adjustment($ledger_id, $codes, $errs);
            return ['ok' => empty($errs), 'codes' => $codes, 'errors' => $errs];
        } catch (\Throwable $e) {
            error_log('[TGS POS] push_adjustment loi: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Lỗi kết nối HTsoft khi đẩy xuất điều chỉnh.'];
        }
    }

    /**
     * DANH SÁCH LÝ DO XUẤT (LYDO LDTID='X') LIVE từ HTsoft cho dropdown xuất điều chỉnh. ĐỌC read-only
     * (chỉ cần connector). Cache 1h (transient per-site). Trả [['code','label','id'], ...] hoặc [].
     */
    public static function export_reasons(): array
    {
        if (!self::ready()) {
            return [];
        }
        $key = 'tgs_pos_export_reasons_' . get_current_blog_id();
        $c = get_transient($key);
        // CHỈ tin cache khi CÓ dữ liệu — không cache rỗng (1 lần lỗi tạm sẽ "khoá" dropdown về
        // fallback suốt 1h). Rỗng/lỗi → thử lại lần sau.
        if (is_array($c) && !empty($c)) {
            return $c;
        }
        try {
            $svc = self::htsoft_service();
            $out = ($svc && method_exists($svc, 'exportReasons')) ? $svc->exportReasons() : [];
            $out = is_array($out) ? $out : [];
            if (!empty($out)) {
                set_transient($key, $out, HOUR_IN_SECONDS);
            }
            return $out;
        } catch (\Throwable $e) {
            error_log('[TGS POS] export_reasons loi: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * MÃ PHIẾU XUẤT ĐIỀU CHỈNH KẾ TIẾP từ HTsoft (sp_GetMaxCode2 FLAG=31) → 'DCCNTES60902'.
     * Cho modal "màn thêm" preview đúng như HTsoft cấp. ĐỌC read-only nhưng CHỈ preview khi
     * ĐANG BẬT ĐẨY (tắt đẩy thì phiếu không lên HTsoft → không mượn mã HTsoft, dùng mã local).
     * Trả '' khi không sẵn sàng → caller tự fallback mã local.
     */
    public static function preview_adjustment_code(): string
    {
        if (!self::ready() || !self::adjustment_push_enabled()) {
            return '';
        }
        $branch = self::branch_context();
        if (trim((string) ($branch['code_prefix'] ?? '')) === '') {
            return '';
        }
        try {
            $svc = self::htsoft_service();
            if (!$svc || !method_exists($svc, 'nextAdjustmentCode')) {
                return '';
            }
            return trim((string) $svc->nextAdjustmentCode($branch)); // DC + chi nhánh + STT
        } catch (\Throwable $e) {
            error_log('[TGS POS] preview_adjustment_code loi: ' . $e->getMessage());
            return '';
        }
    }

    /** Lưu mã HTsoft (DCCODE/BHDCODE) vào phiếu; lỗi nhánh nào → ghi chú để đối chiếu. Local KHÔNG rollback. */
    private static function reconcile_adjustment(int $ledger_id, array $codes, array $errs): void
    {
        global $wpdb;
        $L = $wpdb->prefix . 'local_ledger';
        $codeStr = trim(implode('; ', array_filter(array_values($codes))));
        $data = ['updated_at' => current_time('mysql')];
        if ($codeStr !== '') {
            $data['local_ledger_code_source'] = mb_substr($codeStr, 0, 100); // mã chứng từ HTsoft
        }
        if ($errs) {
            $old = (string) $wpdb->get_var($wpdb->prepare("SELECT local_ledger_note FROM {$L} WHERE local_ledger_id=%d", $ledger_id));
            $data['local_ledger_note'] = mb_substr($old . "\n[Chưa đẩy hết HTsoft: " . implode(' | ', $errs) . "]", 0, 5000);
        }

        // HTsoft là gốc: đẩy TRỌN VẸN (không lỗi) → mã hiển thị = mã HTsoft (DCCNTES60902), thay mã
        // placeholder local ở CẢ sổ kho lẫn phiếu PO. Đẩy lỗi/một phần → giữ placeholder để phân biệt.
        $primary = '';
        if (isset($codes['dc']) && trim((string) $codes['dc']) !== '') {
            $primary = trim((string) $codes['dc']);           // vật tư → DIEUCHINH (DCCODE)
        } elseif (count($codes) === 1) {
            $primary = trim((string) reset($codes));          // chỉ 1 nhánh → dùng luôn
        }
        $oldCode = '';
        if ($primary !== '' && empty($errs)) {
            $oldCode = (string) $wpdb->get_var($wpdb->prepare("SELECT local_ledger_code FROM {$L} WHERE local_ledger_id=%d", $ledger_id));
            $data['local_ledger_code'] = $primary;
        }

        $wpdb->update($L, $data, ['local_ledger_id' => $ledger_id]);

        // Đồng bộ mã HTsoft sang bảng phiếu PO (cột "Mã phiếu" ở danh sách xuất điều chỉnh).
        if ($primary !== '' && $oldCode !== '' && $oldCode !== $primary) {
            $po = $wpdb->base_prefix . 'global_po_adjustment';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $po)) === $po) {
                $wpdb->update(
                    $po,
                    ['po_code' => mb_substr($primary, 0, 190), 'updated_at' => current_time('mysql')],
                    ['po_code' => $oldCode]
                );
            }
        }
    }

    /** Thông điệp lỗi đẩy xuất điều chỉnh SẠCH (không lộ SQL). */
    private static function friendly_adjustment_error(string $err): string
    {
        if (mb_stripos($err, 'vật tư') !== false || mb_stripos($err, 'vat tu') !== false) {
            return 'mặt hàng không phải vật tư/tài sản.';
        }
        if (mb_stripos($err, 'chưa có trong kho') !== false || strpos($err, 'N101') !== false || strpos($err, 'N103') !== false) {
            return 'thiếu/hết tồn kho ở HTsoft.';
        }
        error_log('[TGS POS] adjustment push raw err: ' . $err);
        return 'HTsoft từ chối, xem lại sau.';
    }

    /**
     * ĐẨY THÔNG TIN VAT (eVAT đã phát hành ở BTsoft) sang hóa đơn HTsoft ĐÃ ĐẨY → đơn "gắn" với hóa đơn VAT.
     * Nguồn: {prefix}local_viettel_invoice (state='done') + local_ledger. Ghi thẳng bảng VAT bên HTsoft
     * (connector updateInvoiceVat — KHÔNG đụng hóa đơn/tồn, idempotent). Best-effort, KHÔNG chặn luồng bán.
     * BỎ QUA (trả skipped): tắt đẩy VAT, chưa phát hành eVAT, đơn chưa đẩy HTsoft (mã BT), bill Z.
     * Trả ['ok'=>bool, 'so_hd'?, 'skipped'?, 'error'?] hoặc null (không đủ điều kiện — im lặng).
     */
    public static function push_invoice_vat(int $sale_ledger_id): ?array
    {
        if (!self::ready() || !self::vat_push_enabled()) {
            return null;
        }
        global $wpdb;
        $L = $wpdb->prefix . 'local_ledger';
        $vi = $wpdb->prefix . 'local_viettel_invoice';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $vi)) !== $vi) {
            return null;
        }

        // 1) Hóa đơn Viettel mới nhất của đơn — phải ĐÃ phát hành ('done').
        $v = $wpdb->get_row($wpdb->prepare(
            "SELECT invoice_state, invoice_series, template_code, viettel_invoice_no, issue_transaction_uuid,
                    total_before_tax, total_tax_amount, issue_sent_at, issue_response_payload, issue_request_payload
               FROM {$vi} WHERE sale_ledger_id=%d ORDER BY local_viettel_invoice_id DESC LIMIT 1",
            $sale_ledger_id
        ), ARRAY_A);
        if (!$v) {
            return null;
        }
        if (($v['invoice_state'] ?? '') !== 'done') {
            return ['ok' => false, 'skipped' => 'chưa phát hành eVAT'];
        }

        // 2) Mã HTsoft của đơn (đã reconcile đè từ BT sang mã HTsoft khi đẩy bán OK).
        $sale = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_code, local_ledger_parent_id FROM {$L} WHERE local_ledger_id=%d",
            $sale_ledger_id
        ), ARRAY_A);
        if (!$sale) {
            return ['ok' => false, 'error' => 'Không thấy đơn.'];
        }
        $bhdcode = trim((string) $sale['local_ledger_code']);
        if ($bhdcode === '' || !self::ledger_on_htsoft($sale_ledger_id, $bhdcode)) {
            return ['ok' => false, 'skipped' => 'đơn chưa đẩy HTsoft'];
        }
        if (self::is_bill_z($sale_ledger_id, $bhdcode)) {
            return ['ok' => false, 'skipped' => 'bill Z (nội bộ, không khai thuế)'];
        }
        if ($blk = self::book_close_block($sale_ledger_id)) {
            return ['ok' => false, 'error' => $blk, 'book_closed' => true];
        }

        // 3) Số hóa đơn + thuế (SoHD = seri + số; tỷ lệ = thuế/trước-thuế).
        $series = trim((string) $v['invoice_series']);
        $no = trim((string) $v['viettel_invoice_no']);
        if ($no === '') {
            $no = self::parse_invoice_no((string) ($v['issue_response_payload'] ?? ''));
        }
        if ($no === '') {
            return ['ok' => false, 'skipped' => 'chưa có số hóa đơn'];
        }
        $so_hd = ($series !== '' && stripos($no, $series) !== 0) ? ($series . $no) : $no;
        $pretax = (float) $v['total_before_tax'];
        $thue = (float) $v['total_tax_amount'];
        $tile = $pretax > 0 ? round($thue / $pretax * 100, 2) : 0;
        $ngay = (string) $v['issue_sent_at'] ?: current_time('mysql');

        // 3b) Dòng hàng (sku + tỉ lệ thuế) để connector dựng VATCT chi tiết bên HTsoft — vì BANCTHOADON
        //     của mình để THUE=0, phải suy pre-tax theo tỉ lệ per-dòng. KCT/KKKNT (tỉ lệ âm) coi như 0%.
        //     TRUYỀN LUÔN TIỀN THUẾ eVAT THẬT per-dòng (từ payload đã phát hành, itemInfo[].taxAmount) →
        //     connector dùng thẳng để VATCT KHỚP TUYỆT ĐỐI eVAT (vd 7.407, không tự tính bottom-up ra 7.408).
        //     Hàng đợi theo sku (đúng thứ tự dòng) để khớp cả phiếu trùng sku.
        $evat_tax_q = []; // sku => [taxAmount, ...] theo itemInfo eVAT
        $reqp = json_decode((string) ($v['issue_request_payload'] ?? ''), true);
        // Payload eVAT có thể lồng itemInfo dưới nhiều tầng tuỳ nơi lưu → dò rộng.
        $item_info = null;
        if (is_array($reqp)) {
            foreach ([['itemInfo'], ['invoiceData', 'itemInfo'], ['data', 'itemInfo'], ['payload', 'itemInfo']] as $path) {
                $ref = $reqp;
                foreach ($path as $k) { $ref = is_array($ref) && isset($ref[$k]) ? $ref[$k] : null; }
                if (is_array($ref) && !empty($ref)) { $item_info = $ref; break; }
            }
        }
        if (is_array($item_info)) {
            foreach ($item_info as $eln) {
                if (!is_array($eln)) { continue; }
                $code = trim((string) ($eln['itemCode'] ?? ($eln['code'] ?? '')));
                if ($code === '') { continue; }
                // taxAmount có thể là số hoặc chuỗi; ép float.
                $evat_tax_q[$code][] = (float) ($eln['taxAmount'] ?? ($eln['taxamount'] ?? 0));
            }
        }
        // Chẩn đoán: giữ snapshot số eVAT parse được + top-level keys của payload (soi khi vẫn lệch).
        $push_evat_dbg = [
            'parsed'       => $evat_tax_q,
            'payload_keys' => is_array($reqp) ? array_keys($reqp) : [],
            'has_iteminfo' => is_array($item_info),
        ];
        $vat_lines = [];
        $discount_total = 0.0;
        // Item KHÔNG nằm ở ledger bán ($sale_ledger_id) mà ở LEDGER XUẤT (con, type SALE) — giống
        // build_lines. Query nhầm ledger bán → 0 dòng → lines_in=0 → thuế không truyền được. Lấy đúng
        // ledger xuất; nếu không có (đơn không tách cha/con) thì fallback về ledger bán.
        $item_ledger = self::export_ledger_of($sale_ledger_id);
        if ($item_ledger <= 0) { $item_ledger = $sale_ledger_id; }
        $item_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT local_product_sku AS sku, local_ledger_item_tax_percent AS rate,
                    local_ledger_item_discount_amount AS ck, quantity AS qty,
                    COALESCE(price,0) AS gia, COALESCE(local_ledger_item_tax_amount,0) AS tax_amt,
                    COALESCE(local_ledger_item_unit_ratio,1) AS ratio
               FROM {$wpdb->prefix}local_ledger_item
              WHERE local_ledger_id=%d AND (is_deleted=0 OR is_deleted IS NULL)",
            $item_ledger
        ), ARRAY_A);
        $tax_src = 'none';
        foreach ((array) $item_rows as $ir) {
            $sku = trim((string) ($ir['sku'] ?? ''));
            if ($sku === '') { continue; }
            $rate = max(0.0, (float) ($ir['rate'] ?? 0));
            $line = ['sku' => $sku, 'rate' => $rate];
            $tax_val = null;
            // TỰ TÍNH TIỀN THUẾ eVAT per-dòng bằng api_line_amounts từ DỮ LIỆU LOCAL hiện tại — khớp
            // eVAT thật kể cả HÓA ĐƠN THAY THẾ (payload lưu là của HĐ gốc, thuế cũ) hay đơn cũ. KHÔNG
            // phụ thuộc issue_request_payload. Fallback: payload → (connector tự tính) khi tắt viettel.
            if ($rate > 0 && class_exists('TGS_Viettel_Invoice_Flow_Service')
                && method_exists('TGS_Viettel_Invoice_Flow_Service', 'api_line_amounts')) {
                $qty = (float) ($ir['qty'] ?? 0);
                $gia = (float) ($ir['gia'] ?? 0);
                $ck  = (float) ($ir['ck'] ?? 0);
                $ratio = max(1.0, (float) ($ir['ratio'] ?? 1));
                $stored_tax = (float) ($ir['tax_amt'] ?? 0);
                // Gross = số khách trả (sale_line_total, làm tròn ĐVT bán) — GIỐNG lúc phát hành eVAT.
                $with_tax = method_exists('TGS_Viettel_Invoice_Flow_Service', 'sale_line_total')
                    ? (int) round((float) TGS_Viettel_Invoice_Flow_Service::sale_line_total($qty, $gia, $ck, $stored_tax, $rate, $ratio))
                    : (int) round(($qty * $gia - $ck) * (1 + $rate / 100));
                $m  = class_exists('TGS_POS_Money') ? TGS_POS_Money::line($qty, $gia, $ck, $rate) : null;
                $dg = ($m && isset($m['don_gia_gui_thue'])) ? (float) $m['don_gia_gui_thue'] : ($qty != 0 ? ($qty * $gia - $ck) / $qty : $gia);
                $al = TGS_Viettel_Invoice_Flow_Service::api_line_amounts($qty, $dg, $with_tax, $rate);
                $tax_val = (float) ($al['tax_amount'] ?? 0);
                $tax_src = 'api_line_amounts';
            } elseif (!empty($evat_tax_q[$sku])) {
                $tax_val = (float) array_shift($evat_tax_q[$sku]);
                $tax_src = 'payload';
            }
            if ($tax_val !== null) { $line['tax'] = $tax_val; }
            $vat_lines[] = $line;
            $discount_total += (float) ($ir['ck'] ?? 0);
        }
        $push_evat_dbg['tax_src'] = $tax_src;

        // 4) Đẩy sang HTsoft (ghi thẳng bảng VAT).
        try {
            $svc = self::htsoft_service();
            if (!$svc || !method_exists($svc, 'updateInvoiceVat')) {
                return ['ok' => false, 'error' => 'Không kết nối được HTsoft.'];
            }
            $r = $svc->updateInvoiceVat([
                'bhdcode'   => $bhdcode,
                'so_hd'     => $so_hd,
                'mau_hd'    => trim((string) $v['template_code']),
                'seri'      => $series,
                'ngay_hd'   => substr($ngay, 0, 19),
                'tile_thue' => $tile,
                'thue'      => $thue,
                'buyer'     => self::parse_buyer_info((string) ($v['issue_request_payload'] ?? '')),
                // Trạng thái eVAT "có chữ ký số": đã phát hành (state=done) + có số HĐ -> STATUS=1
                // bên HTsoft. TransactionID = uuid Viettel; ReservationCode = mã phiếu (giống HTsoft native).
                'signed'           => true,
                'transaction_uuid' => trim((string) ($v['issue_transaction_uuid'] ?? '')),
                'reservation_code' => $bhdcode,
                // VATCT (chi tiết) + header đầy đủ.
                'lines'          => $vat_lines,
                'total_with_tax' => $pretax + $thue,
                'discount'       => $discount_total,
            ], false);
            if (!empty($r['ok'])) {
                self::record_vat_push_status($sale_ledger_id, ['state' => 'done', 'so_hd' => $so_hd, 'kind' => 'sale']);
                self::log_vat_bracket_debug($bhdcode, $so_hd, $r['vat_debug'] ?? []);
                return ['ok' => true, 'so_hd' => $so_hd, 'vat_debug' => $r['vat_debug'] ?? [], 'push_evat_dbg' => $push_evat_dbg];
            }
            $e = self::friendly_vat_error((string) ($r['error'] ?? 'lỗi'));
            self::record_vat_push_status($sale_ledger_id, ['state' => 'error', 'error' => $e, 'kind' => 'sale']);
            self::note_vat_error($sale_ledger_id, $e);
            return ['ok' => false, 'error' => $e];
        } catch (\Throwable $ex) {
            error_log('[TGS POS] push_invoice_vat loi: ' . $ex->getMessage());
            return ['ok' => false, 'error' => 'Lỗi kết nối HTsoft khi đẩy VAT.'];
        }
    }

    /**
     * Log gọn 1 dòng/phiếu: breakdown VATCT theo TỪNG MỨC THUẾ khi đẩy VAT sang HTsoft — để soi lúc
     * đẩy hàng loạt. Bật bằng WP_DEBUG hoặc define('TGS_VAT_DEBUG', true). Tắt → 0 chi phí.
     * Dòng: [TGS_VAT_DBG] <bhdcode> HD=<so_hd> | r5: pretax/thue | r8: ... | r10: ... | rate_src={...}
     */
    private static function log_vat_bracket_debug(string $bhdcode, string $so_hd, array $dbg): void
    {
        if (!((defined('WP_DEBUG') && WP_DEBUG) || (defined('TGS_VAT_DEBUG') && TGS_VAT_DEBUG)) || empty($dbg)) {
            return;
        }
        $agg = []; $srcSet = [];
        foreach ($dbg as $d) {
            $r = (string) ($d['rate'] ?? 0);
            $agg[$r]['pretax'] = ($agg[$r]['pretax'] ?? 0) + (float) ($d['pretax'] ?? 0);
            $agg[$r]['thue']   = ($agg[$r]['thue'] ?? 0) + (float) ($d['thue'] ?? 0);
            $srcSet[(string) ($d['rate_src'] ?? '')] = true;
        }
        ksort($agg, SORT_NUMERIC);
        $parts = [];
        foreach ($agg as $r => $a) {
            $parts[] = sprintf('r%s: %s/%s', $r, number_format($a['pretax'], 0, '.', ''), number_format($a['thue'], 0, '.', ''));
        }
        error_log(sprintf('[TGS_VAT_DBG] %s HD=%s | %s | rate_src={%s}',
            $bhdcode, $so_hd, implode(' | ', $parts), implode(',', array_keys($srcSet))));
    }

    /** Bill Z (phiếu nội bộ) = có phiếu cha là phiếu bán (type 10) và mã = mã_cha + 'Z'. */
    private static function is_bill_z(int $sale_ledger_id, string $code): bool
    {
        global $wpdb;
        $L = $wpdb->prefix . 'local_ledger';
        $pid = (int) $wpdb->get_var($wpdb->prepare("SELECT local_ledger_parent_id FROM {$L} WHERE local_ledger_id=%d", $sale_ledger_id));
        if ($pid <= 0) {
            return false;
        }
        $parent = $wpdb->get_row($wpdb->prepare("SELECT local_ledger_code, local_ledger_type FROM {$L} WHERE local_ledger_id=%d", $pid), ARRAY_A);
        if (!$parent) {
            return false;
        }
        return (int) $parent['local_ledger_type'] === 10
            && strcasecmp($code, trim((string) $parent['local_ledger_code']) . 'Z') === 0;
    }

    /** Fallback: bóc invoiceNo từ payload phản hồi Viettel khi cột viettel_invoice_no rỗng. */
    private static function parse_invoice_no(string $payload): string
    {
        if ($payload === '') {
            return '';
        }
        $j = json_decode($payload, true);
        if (is_array($j)) {
            foreach (['invoiceNo', 'result.invoiceNo', 'data.invoiceNo'] as $path) {
                $cur = $j;
                foreach (explode('.', $path) as $k) {
                    $cur = is_array($cur) && isset($cur[$k]) ? $cur[$k] : null;
                }
                if (is_scalar($cur) && trim((string) $cur) !== '') {
                    return trim((string) $cur);
                }
            }
        }
        if (preg_match('/"invoiceNo"\s*:\s*"?([^",}]+)"?/', $payload, $m)) {
            return trim($m[1]);
        }
        return '';
    }

    /**
     * Bóc THÔNG TIN BÊN MUA từ payload eVAT (buyerInfo) — MST/tên cty/địa chỉ/SĐT/email đúng như đã gửi CQT.
     * Trả ['name','legal_name','tax_code','address','phone','email']. Rỗng khi không có.
     */
    private static function parse_buyer_info(string $payload): array
    {
        $empty = ['name' => '', 'legal_name' => '', 'tax_code' => '', 'address' => '', 'phone' => '', 'email' => ''];
        if ($payload === '') {
            return $empty;
        }
        $j = json_decode($payload, true);
        $bi = is_array($j) ? ($j['buyerInfo'] ?? null) : null;
        if (!is_array($bi)) {
            return $empty;
        }
        return [
            'name'       => trim((string) ($bi['buyerName'] ?? '')),
            'legal_name' => trim((string) ($bi['buyerLegalName'] ?? '')),
            'tax_code'   => trim((string) ($bi['buyerTaxCode'] ?? '')),
            'address'    => trim((string) ($bi['buyerAddressLine'] ?? '')),
            'phone'      => trim((string) ($bi['buyerPhoneNumber'] ?? '')),
            'email'      => trim((string) ($bi['buyerEmail'] ?? '')),
        ];
    }

    /** Thông điệp lỗi đẩy VAT SẠCH (không lộ SQL). */
    private static function friendly_vat_error(string $err): string
    {
        if (mb_stripos($err, 'không thấy hóa đơn') !== false) {
            return 'chưa thấy hóa đơn trên HTsoft (đơn chưa đẩy?).';
        }
        error_log('[TGS POS] push_invoice_vat raw err: ' . $err);
        return 'HTsoft từ chối ghi VAT, xem lại sau.';
    }

    /** Ghi chú lỗi đẩy VAT vào đơn để đối chiếu (best-effort). */
    private static function note_vat_error(int $sale_ledger_id, string $msg): void
    {
        global $wpdb;
        $L = $wpdb->prefix . 'local_ledger';
        $old = (string) $wpdb->get_var($wpdb->prepare("SELECT local_ledger_note FROM {$L} WHERE local_ledger_id=%d", $sale_ledger_id));
        $wpdb->update($L, [
            'local_ledger_note' => mb_substr($old . "\n[Đẩy VAT HTsoft lỗi: " . $msg . ']', 0, 5000),
            'updated_at' => current_time('mysql'),
        ], ['local_ledger_id' => $sale_ledger_id]);
    }

    /**
     * GHI TRẠNG THÁI ĐẨY VAT vào phiếu (advance_meta.htsoft_vat) để Báo cáo VAT (tgs-bc-tk) hiện badge.
     * $status = ['state'=>'done'|'error', 'so_hd'?, 'error'?]. KHÔNG đổi schema (dùng cột JSON sẵn có).
     */
    private static function record_vat_push_status(int $ledger_id, array $status): void
    {
        global $wpdb;
        $L = $wpdb->prefix . 'local_ledger';
        $raw = (string) $wpdb->get_var($wpdb->prepare("SELECT local_ledger_advance_meta FROM {$L} WHERE local_ledger_id=%d", $ledger_id));
        $meta = json_decode($raw, true);
        if (!is_array($meta)) {
            $meta = [];
        }
        $meta['htsoft_vat'] = array_merge($status, ['at' => current_time('mysql')]);
        $wpdb->update($L, [
            'local_ledger_advance_meta' => wp_json_encode($meta, JSON_UNESCAPED_UNICODE),
            'updated_at' => current_time('mysql'),
        ], ['local_ledger_id' => $ledger_id]);
    }

    /**
     * ĐẨY VAT ĐIỀU CHỈNH GIẢM (eVAT hoàn hàng đã phát hành ở BTsoft) sang phiếu HÀNG BÁN TRẢ LẠI trên HTsoft.
     * Áp cho CẢ hoàn không đổi trả LẪN hoàn kết hợp đổi trả (đều sinh phiếu điều chỉnh giảm). Nguồn:
     * bảng global `wp_tgs_viettel_invoice_return_adjustments`. Ghi thẳng dòng VAT DocType=4 (BANHOANTRA).
     * Best-effort, gate + bỏ qua giống bán. Trả ['ok','so_hd'?,'skipped'?,'error'?] | null.
     */
    public static function push_return_vat(int $return_ledger_id): ?array
    {
        if (!self::ready() || !self::vat_push_enabled()) {
            return null;
        }
        global $wpdb;
        $L = $wpdb->prefix . 'local_ledger';
        $ra = $wpdb->base_prefix . 'tgs_viettel_invoice_return_adjustments';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $ra)) !== $ra) {
            return null;
        }

        // 1) Bản ghi điều chỉnh giảm của phiếu hoàn — phải ĐÃ phát hành (có số HĐ điều chỉnh).
        $r = $wpdb->get_row($wpdb->prepare(
            "SELECT adjustment_invoice_no, request_payload, response_payload, status
               FROM {$ra} WHERE return_ledger_id=%d ORDER BY id DESC LIMIT 1",
            $return_ledger_id
        ), ARRAY_A);
        if (!$r) {
            return null;
        }
        $no = trim((string) $r['adjustment_invoice_no']);
        if ($no === '') {
            $no = self::parse_invoice_no((string) ($r['response_payload'] ?? ''));
        }
        if ($no === '') {
            return ['ok' => false, 'skipped' => 'chưa phát hành eVAT điều chỉnh giảm'];
        }

        // 2) Mã HTsoft của phiếu hoàn (đã reconcile khi đẩy hoàn OK). 'BT.' = chưa đẩy → bỏ qua.
        $ret = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_code FROM {$L} WHERE local_ledger_id=%d",
            $return_ledger_id
        ), ARRAY_A);
        if (!$ret) {
            return ['ok' => false, 'error' => 'Không thấy phiếu hoàn.'];
        }
        $bhtcode = trim((string) $ret['local_ledger_code']);
        if ($bhtcode === '' || !self::ledger_on_htsoft($return_ledger_id, $bhtcode)) {
            return ['ok' => false, 'skipped' => 'phiếu hoàn chưa đẩy HTsoft'];
        }
        if ($blk = self::book_close_block($return_ledger_id)) {
            return ['ok' => false, 'error' => $blk, 'book_closed' => true];
        }

        // 3) Series/mẫu/thuế từ payload điều chỉnh giảm (số đã gửi CQT — bất biến).
        $pay = json_decode((string) $r['request_payload'], true);
        $gi = is_array($pay) ? ($pay['generalInvoiceInfo'] ?? []) : [];
        $sm = is_array($pay) ? ($pay['summarizeInfo'] ?? []) : [];
        $series = trim((string) ($gi['invoiceSeries'] ?? ''));
        $mau = trim((string) ($gi['templateCode'] ?? ''));
        $thue = (float) ($sm['totalTaxAmount'] ?? 0);
        $pretax = (float) ($sm['totalAmountWithoutTax'] ?? 0);
        $tile = $pretax > 0 ? round($thue / $pretax * 100, 2) : 0;
        $so_hd = ($series !== '' && stripos($no, $series) !== 0) ? ($series . $no) : $no;
        $ngay = (string) $wpdb->get_var($wpdb->prepare("SELECT created_at FROM {$L} WHERE local_ledger_id=%d", $return_ledger_id)) ?: current_time('mysql');

        // 3b) Dòng hàng cho connector dựng VATCT (BANCTHOANTRA) — TRUYỀN TIỀN THUẾ eVAT THẬT per-dòng
        //     để VATCT + kê khai KHỚP TUYỆT ĐỐI hóa đơn điều chỉnh giảm đã phát hành (không tự tính lệch 1đ).
        //     NGUỒN CHUẨN = itemInfo của payload eVAT (itemCode=sku, taxAmount=tiền thuế) — không phụ thuộc
        //     ledger local (tránh bẫy query nhầm ledger như bên bán). Rate lấy từ item local nếu có, không thì 0
        //     (connector tự lấy rate theo MATHANG.THUE).
        $rate_by_sku = [];
        $item_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT local_product_sku AS sku, local_ledger_item_tax_percent AS rate,
                    local_ledger_item_discount_amount AS ck
               FROM {$wpdb->prefix}local_ledger_item
              WHERE local_ledger_id=%d AND (is_deleted=0 OR is_deleted IS NULL)",
            $return_ledger_id
        ), ARRAY_A);
        $discount_total = 0.0;
        foreach ((array) $item_rows as $ir) {
            $sku = trim((string) ($ir['sku'] ?? ''));
            if ($sku !== '') { $rate_by_sku[$sku] = max(0.0, (float) ($ir['rate'] ?? 0)); }
            $discount_total += (float) ($ir['ck'] ?? 0);
        }
        // Dò itemInfo trong payload eVAT (chấp nhiều tầng lồng như bên bán).
        $ret_item_info = null;
        if (is_array($pay)) {
            foreach ([['itemInfo'], ['invoiceData', 'itemInfo'], ['data', 'itemInfo']] as $path) {
                $ref = $pay;
                foreach ($path as $k) { $ref = is_array($ref) && isset($ref[$k]) ? $ref[$k] : null; }
                if (is_array($ref) && !empty($ref)) { $ret_item_info = $ref; break; }
            }
        }
        $vat_lines = [];
        if (is_array($ret_item_info)) {
            foreach ($ret_item_info as $eln) {
                if (!is_array($eln)) { continue; }
                $sku = trim((string) ($eln['itemCode'] ?? ($eln['code'] ?? '')));
                if ($sku === '') { continue; }
                $vat_lines[] = [
                    'sku'  => $sku,
                    'rate' => $rate_by_sku[$sku] ?? 0.0,
                    'tax'  => (float) ($eln['taxAmount'] ?? ($eln['taxamount'] ?? 0)),
                ];
            }
        }
        // Payload không có itemInfo → fallback về item local (đường cũ, thuế tự tính).
        if (empty($vat_lines)) {
            foreach ((array) $item_rows as $ir) {
                $sku = trim((string) ($ir['sku'] ?? ''));
                if ($sku === '') { continue; }
                $vat_lines[] = ['sku' => $sku, 'rate' => max(0.0, (float) ($ir['rate'] ?? 0))];
            }
        }
        // Chẩn đoán (giống bên bán) để soi khi cần.
        $push_evat_dbg = [
            'parsed_from' => is_array($ret_item_info) ? 'payload.itemInfo' : 'local_items(fallback)',
            'lines_built' => count($vat_lines),
        ];

        // 4) Đẩy VAT DocType=4 vào BANHOANTRA.
        try {
            $svc = self::htsoft_service();
            if (!$svc || !method_exists($svc, 'updateReturnVat')) {
                return ['ok' => false, 'error' => 'Không kết nối được HTsoft.'];
            }
            $res = $svc->updateReturnVat([
                'bhtcode'   => $bhtcode,
                'so_hd'     => $so_hd,
                'mau_hd'    => $mau,
                'seri'      => $series,
                'ngay_hd'   => substr($ngay, 0, 19),
                'tile_thue' => $tile,
                'thue'      => $thue,
                'buyer'     => self::parse_buyer_info((string) ($r['request_payload'] ?? '')),
                // Trạng thái eVAT điều chỉnh giảm đã phát hành -> STATUS=1 "có chữ ký số".
                'signed'           => true,
                'transaction_uuid' => trim((string) ($gi['transactionUuid'] ?? '')),
                'reservation_code' => $bhtcode,
                // VATCT (chi tiết BANCTHOANTRA) + header đầy đủ.
                'lines'          => $vat_lines,
                'total_with_tax' => $pretax + $thue,
                'discount'       => $discount_total,
            ], false);
            if (!empty($res['ok'])) {
                self::record_vat_push_status($return_ledger_id, ['state' => 'done', 'so_hd' => $so_hd, 'kind' => 'return']);
                return ['ok' => true, 'so_hd' => $so_hd, 'vat_debug' => $res['vat_debug'] ?? [], 'push_evat_dbg' => $push_evat_dbg];
            }
            $e = self::friendly_vat_error((string) ($res['error'] ?? 'lỗi'));
            self::record_vat_push_status($return_ledger_id, ['state' => 'error', 'error' => $e, 'kind' => 'return']);
            self::note_vat_error($return_ledger_id, $e);
            return ['ok' => false, 'error' => $e];
        } catch (\Throwable $ex) {
            error_log('[TGS POS] push_return_vat loi: ' . $ex->getMessage());
            return ['ok' => false, 'error' => 'Lỗi kết nối HTsoft khi đẩy VAT hoàn.'];
        }
    }

    /**
     * CLONE trọn phiếu (bán DocType=3 / hoàn DocType=4) TỪ DB vận hành (ops) SANG DB VAT kê khai
     * (btvietnamvat...). Dùng cho các phiếu ETL bên VAT-DB BỎ SÓT (vd 16/09 lúc còn thiếu VATCT).
     * Copy BANHOADON/BANCTHOADON(+VAT+VATCT) nguyên văn — KHÔNG phiếu thu, KHÔNG tồn. Idempotent.
     * Gate: cấu hình db_vat + đơn đã đẩy ops (mã HTsoft, không 'BT') + KHÓA SỔ. $kind='sale'|'return'.
     * Trả ['ok'=>bool,'lines','vatct','has_vat','dry_run'?] | ['ok'=>false,'error'|'skipped'|'book_closed'].
     * NULL khi thiếu connector.
     */
    public static function clone_invoice_to_vat(int $ledger_id, string $kind = 'sale', bool $dry_run = false): ?array
    {
        if (!class_exists('TGS_HTsoft_Config') || !class_exists('TGS_HTsoft_Client')) {
            return null;
        }
        if (!TGS_HTsoft_Config::has_vat_db()) {
            return ['ok' => false, 'skipped' => 'chưa cấu hình DB VAT (db_vat)'];
        }
        global $wpdb;
        $L = $wpdb->prefix . 'local_ledger';
        $row = $wpdb->get_row($wpdb->prepare("SELECT local_ledger_code FROM {$L} WHERE local_ledger_id=%d", $ledger_id), ARRAY_A);
        if (!$row) {
            return ['ok' => false, 'error' => 'Không thấy phiếu.'];
        }
        $code = trim((string) $row['local_ledger_code']);
        if ($code === '' || !self::ledger_on_htsoft($ledger_id, $code)) {
            return ['ok' => false, 'skipped' => 'phiếu chưa đẩy HTsoft (ops)'];
        }
        if ($blk = self::book_close_block($ledger_id)) {
            return ['ok' => false, 'error' => $blk, 'book_closed' => true];
        }
        $docType = ($kind === 'return') ? 4 : 3;
        try {
            $ops = new TGS_HTsoft_Client(TGS_HTsoft_Config::db());
            $vat = new TGS_HTsoft_Client(TGS_HTsoft_Config::db_vat());
            return $vat->cloneInvoiceFrom($ops, $code, $dry_run, $docType);
        } catch (\Throwable $e) {
            error_log('[TGS POS] clone_invoice_to_vat loi: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Lỗi kết nối/ghi DB VAT.'];
        }
    }

    /**
     * TÊN + THUẾ THẬT từ HTsoft cho POS (đối chiếu tên/thuế → chuẩn hoá đơn). ĐỌC read-only
     * nên KHÔNG cần BẬT ĐẨY — chỉ cần connector (ready()).
     * Trả [sku => ['name','tax','is_kct']]; NULL khi không có connector / LỖI → giữ local.
     */
    /**
     * Có được HỎI THẲNG HTsoft giá/tên/thuế ngay tại quầy không (tìm hàng, làm ấm danh mục,
     * chốt lúc thanh toán)? Trang "Nguồn dữ liệu module" → mục 'checkout_live_check' chọn
     * BTsoft thì KHÔNG hỏi: mọi nơi gọi nhận null và dùng bản BTsoft đã đồng bộ.
     * Dùng khi HTsoft không tới được — mỗi lượt hỏi sẽ treo ~20 giây.
     */
    public static function live_read_on(): bool
    {
        return !class_exists('TGS_Data_Source') || TGS_Data_Source::mode('checkout_live_check') !== 'local';
    }

    public static function htsoft_meta(array $codes): ?array
    {
        if (!self::ready() || !self::live_read_on()) {
            return null;
        }
        $codes = array_values(array_filter(array_map(static function ($c) {
            return trim((string) $c);
        }, $codes), 'strlen'));
        if (!$codes) {
            return [];
        }
        try {
            $svc = self::htsoft_service();
            if (!$svc) { return null; }
            return $svc->metaByCodes($codes);
        } catch (\Throwable $e) {
            error_log('[TGS POS] htsoft_meta loi: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * TỒN qua REGISTRY 'inventory_by_item' (local/htsoft/fallback). Điểm gọi DUY NHẤT cho
     * mọi nơi cần phủ tồn HTsoft (màn tìm hàng, refresh barcode…). Trả [mhcode => (float) tồn]
     * khi chế độ dùng HTsoft và lấy được; NULL khi chế độ 'local' / không lấy được -> caller giữ local.
     */
    public static function stock_via_registry(array $codes): ?array
    {
        if (!class_exists('TGS_Data_Source')) {
            return null; // chưa có registry -> local
        }
        try {
            $r = TGS_Data_Source::run(
                'inventory_by_item',
                function () use ($codes) {
                    $s = self::htsoft_stock($codes);
                    if ($s === null) {
                        throw new \RuntimeException('HTsoft stock unavailable');
                    }
                    return $s;
                },
                function () {
                    return null; // local -> caller giữ tồn local
                }
            );
        } catch (\Throwable $e) {
            return null; // lỗi bất kỳ -> local
        }
        return is_array($r) ? $r : null;
    }

    public static function push_invoice_note(int $sale_ledger_id): array
    {
        // Tắt đẩy HOẶC thiếu connector -> no-op (ghi chú chỉ lưu local, không cảnh báo).
        if (!self::push_enabled() || !self::ready()) {
            return self::push_off_result();
        }
        global $wpdb;
        $sale_ledger_id = (int) $sale_ledger_id;
        if ($sale_ledger_id <= 0) {
            return ['ok' => false, 'error' => 'Thiếu mã đơn.'];
        }
        $lt = $wpdb->prefix . 'local_ledger';
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_note FROM `{$lt}` WHERE local_ledger_id=%d",
            $sale_ledger_id
        ));
        if (!$order) {
            return ['ok' => false, 'error' => 'Không tìm thấy đơn.'];
        }
        if ($blk = self::book_close_block($sale_ledger_id)) {
            return ['ok' => false, 'error' => $blk, 'book_closed' => true];
        }
        $meta = self::get_meta($sale_ledger_id);
        $bhdcode = (string) ($meta['bhdcode'] ?? '');
        if ($bhdcode === '') {
            return ['ok' => true, 'skipped' => 'not_pushed']; // đơn mã BT chưa lên HTsoft
        }

        // Bỏ dấu "[Chưa đẩy HTsoft]" khỏi nội dung đẩy lên (đơn đã lên HTsoft thì marker vô nghĩa).
        $note = trim(str_replace('[Chưa đẩy HTsoft]', '', (string) $order->local_ledger_note));
        $note = mb_substr($note, 0, 100); // DIENGIAI nvarchar(100)

        $svc = new TGS_HTsoft_Invoice(new TGS_HTsoft_Client(TGS_HTsoft_Config::db()));
        $r = $svc->updateNote($bhdcode, $note);
        if (empty($r['ok'])) {
            return ['ok' => false, 'error' => self::friendly_push_error((string) ($r['error'] ?? '')),
                'raw' => (string) ($r['error'] ?? '')];
        }
        return ['ok' => true, 'so_phieu' => $bhdcode];
    }

    /** Nhãn HTTT cho phép chỉnh tay (kế toán chỉnh header hóa đơn cho chuẩn). */
    const HTTT_LABELS_ALLOWED = ['Đối trừ công nợ', 'Đa HTTT', 'Tiền mặt', 'QR VTB CT', 'Chuyển khoản'];

    /**
     * ĐỔI NHÃN HTTT header hóa đơn bán (BANHOADON.HTTTID/HTTTTEN) trên HTsoft theo hình thức CHỈ ĐỊNH,
     * và lưu lại nhãn báo cáo local. Dùng cho nút "Đổi label" bên bc-tk (chỉnh phiếu cũ cho chuẩn).
     * Chỉ đụng cột header HTTT (không đổi phiếu thu/tổng/dòng). Gate tắt-đẩy + khóa sổ + đơn phải ĐÃ đẩy.
     */
    public static function push_invoice_httt(int $sale_ledger_id, string $httt_name): array
    {
        if (!self::push_enabled() || !self::ready()) {
            return self::push_off_result();
        }
        $sale_ledger_id = (int) $sale_ledger_id;
        $httt_name = trim($httt_name);
        if ($sale_ledger_id <= 0 || $httt_name === '') {
            return ['ok' => false, 'error' => 'Thiếu mã đơn / hình thức.'];
        }
        if (!in_array($httt_name, self::HTTT_LABELS_ALLOWED, true)) {
            return ['ok' => false, 'error' => 'Hình thức không hợp lệ.'];
        }
        if ($blk = self::book_close_block($sale_ledger_id)) {
            return ['ok' => false, 'error' => $blk, 'book_closed' => true];
        }
        $meta = self::get_meta($sale_ledger_id);
        $bhdcode = (string) ($meta['bhdcode'] ?? '');
        if ($bhdcode === '') {
            return ['ok' => false, 'error' => 'Đơn chưa đẩy HTsoft (mã BT) — không đổi label được.'];
        }
        $svc = new TGS_HTsoft_Invoice(new TGS_HTsoft_Client(TGS_HTsoft_Config::db()));
        $r = $svc->setInvoiceHttt($bhdcode, $httt_name);
        if (empty($r['ok'])) {
            return ['ok' => false, 'error' => self::friendly_push_error((string) ($r['error'] ?? '')),
                'raw' => (string) ($r['error'] ?? '')];
        }
        // Cập nhật nhãn báo cáo local (ưu tiên nhãn HTsoft) để màn báo cáo hiện đúng ngay.
        self::store_invoice_httt_label($sale_ledger_id, $httt_name);
        return ['ok' => true, 'so_phieu' => $bhdcode, 'httt' => $httt_name];
    }

    /**
     * Nếu phiếu bán này là ĐỔI TRẢ (có dòng payment_receipts đánh dấu offset_netting +
     * offset_return_ledger_id) -> đẩy ĐỐI TRỪ (BANHOANTRADOITRU) giữa phiếu hoàn đó và
     * phiếu bán mới lên HTsoft. Idempotent (đã đối trừ -> connector cap nợ về 0 -> bỏ qua;
     * meta 'offset_linked' chặn gọi lại). Không phải đổi trả -> return im. Best-effort.
     * CASE MỞ: filter 'tgs_pos_htsoft_link_return_offset' trả false để tắt.
     */
    private static function maybe_link_return_offset(int $sale_ledger_id, string $bhdcode, $svc): void
    {
        if (!apply_filters('tgs_pos_htsoft_link_return_offset', true, $sale_ledger_id)) {
            return;
        }
        if ($bhdcode === '') {
            return;
        }
        $meta = self::get_meta($sale_ledger_id);
        if (!empty($meta['offset_linked'])) {
            return; // đã đối trừ rồi
        }

        // Tìm dòng đối trừ trong payment_receipts của đơn (return_ledger_id + số tiền).
        global $wpdb;
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_meta_id FROM `{$wpdb->prefix}local_ledger` WHERE local_ledger_id=%d",
            $sale_ledger_id
        ));
        $mid = (int) ($order->local_ledger_meta_id ?? 0);
        if ($mid <= 0) {
            return;
        }
        $mv = $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_meta_value FROM {$wpdb->prefix}local_ledger_meta WHERE local_ledger_meta_id=%d",
            $mid
        ));
        $m = json_decode((string) $mv, true);
        $receipts = (is_array($m) && !empty($m['payment_receipts']) && is_array($m['payment_receipts']))
            ? $m['payment_receipts'] : [];

        $return_id = 0;
        $doitru = 0.0;
        foreach ($receipts as $r) {
            if (!empty($r['offset_netting'])) {
                $return_id = (int) ($r['offset_return_ledger_id'] ?? 0);
                $doitru   += round((float) ($r['amount'] ?? 0)); // gộp phòng nhiều dòng đối trừ
            }
        }
        if ($return_id <= 0 || $doitru <= 0) {
            return; // không phải đơn đổi trả
        }

        // Phiếu hoàn của ĐỔI TRẢ được HOÃN đẩy (xem on_return_committed): đẩy Ở ĐÂY —
        // tức là SAU khi phiếu BÁN mới đã tạo trên HTsoft (createRetail ok ở push_order).
        // Vậy phiếu bán lỗi (hết tồn) thì hàm này KHÔNG chạy tới -> phiếu hoàn không lên
        // HTsoft (không mồ côi). Chưa có bhtcode -> đẩy phiếu hoàn (HTTT "Đối trừ công nợ").
        $rmeta = self::get_meta($return_id);
        $bhtcode = (string) ($rmeta['bhtcode'] ?? '');
        if ($bhtcode === '') {
            $rp = self::push_return($return_id, true); // is_exchange = true
            if (empty($rp['ok'])) {
                error_log('[TGS POS] Doi tru: day phieu hoan (return ' . $return_id . ') that bai -> bo qua doi tru sale ' . $sale_ledger_id . ': ' . (string) ($rp['error'] ?? ''));
                return;
            }
            $rmeta = self::get_meta($return_id);
            $bhtcode = (string) ($rmeta['bhtcode'] ?? ($rp['bhtcode'] ?? ''));
            if ($bhtcode === '') {
                return;
            }
        }

        $r = $svc->linkReturnOffset(['bhdcode' => $bhdcode, 'bhtcode' => $bhtcode, 'doitru' => $doitru], false);
        if (empty($r['ok'])) {
            error_log('[TGS POS] Doi tru phieu hoan that bai (sale ' . $sale_ledger_id . ', ' . $bhdcode . ' <-> ' . $bhtcode . '): ' . (string) ($r['error'] ?? ''));
            return;
        }
        // save_meta GHI ĐÈ nguyên block htsoft -> merge vào $meta hiện có, đừng mất bhdcode.
        $meta['offset_linked'] = [
            'bhtcode' => $bhtcode,
            'bhtdtid' => (string) ($r['bhtdtid'] ?? ''),
            'doitru'  => (float) ($r['doitru'] ?? $doitru),
            'skipped' => (string) ($r['skipped'] ?? ''),
            'at'      => current_time('mysql'),
        ];
        self::save_meta($sale_ledger_id, $meta);
    }

    /* ---------------------------------------------------------------- sửa phiếu */

    /**
     * Bridge: kế toán bấm Lưu sửa dòng ở Quản lý VAT (tgs-bc-tk do_action
     * 'tgs_bctk_vat_lines_saved') -> đẩy SỬA vào HTsoft. Lỗi CHỈ log, KHÔNG chặn (đơn
     * đã lưu local xong; HTsoft lệch thì sửa lại sau — không nuốt/không bắt kế toán dừng).
     */
    public static function on_bctk_lines_saved($info): void
    {
        if (!is_array($info)) {
            return;
        }
        $sale_id = (int) ($info['sale_id'] ?? 0);
        if ($sale_id <= 0 || !self::ready()) {
            return; // cổng HTsoft chưa bật -> bỏ qua
        }
        try {
            $r = self::edit_order_lines($sale_id);
            if (empty($r['ok'])) {
                error_log('[TGS POS] Sua phieu HTsoft loi (sale ' . $sale_id . '): ' . (string) ($r['error'] ?? ''));
            }
        } catch (\Throwable $e) {
            error_log('[TGS POS] Sua phieu HTsoft exception (sale ' . $sale_id . '): ' . $e->getMessage());
        }
    }

    /**
     * SỬA dòng hàng của 1 đơn ĐÃ ĐẨY vào HTsoft: dựng lại lines từ local hiện tại ->
     * updateRetail (thay dòng + tổng, giữ tồn đúng, không đụng phiếu thu). KHÔNG tạo mới.
     * Bill Z: meta nằm ở phiếu cha (bhdcode_z/bhdid_z). Idempotent-an toàn: chỉ sửa.
     */
    public static function edit_order_lines(int $sale_ledger_id): array
    {
        global $wpdb;
        if (!self::push_enabled()) {
            return self::push_off_result();
        }
        if (!self::ready()) {
            return ['ok' => false, 'error' => 'Chưa bật cổng HTsoft.'];
        }
        $sale_ledger_id = (int) $sale_ledger_id;
        if ($sale_ledger_id <= 0) {
            return ['ok' => false, 'error' => 'Thiếu mã đơn.'];
        }
        $lt = $wpdb->prefix . 'local_ledger';
        $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$lt}` WHERE local_ledger_id=%d", $sale_ledger_id));
        if (!$order) {
            return ['ok' => false, 'error' => 'Không tìm thấy đơn.'];
        }
        if ($blk = self::book_close_block($sale_ledger_id)) {
            return ['ok' => false, 'error' => $blk, 'book_closed' => true];
        }

        // Mã + id phiếu HTsoft: phiếu chính lấy ở meta của chính đơn; bill Z lấy ở phiếu cha.
        $meta = self::get_meta($sale_ledger_id);
        $bhdcode = (string) ($meta['bhdcode'] ?? '');
        $bhdid   = (string) ($meta['bhdid'] ?? '');
        if ($bhdcode === '') {
            $pid = (int) ($order->local_ledger_parent_id ?? 0);
            if ($pid > 0) {
                $pmeta = self::get_meta($pid);
                $bhdcode = (string) ($pmeta['bhdcode_z'] ?? '');
                $bhdid   = (string) ($pmeta['bhdid_z'] ?? '');
            }
        }
        if ($bhdcode === '') {
            return ['ok' => false, 'error' => 'Đơn chưa đẩy HTsoft — không có phiếu để sửa.'];
        }

        $branch = self::branch_context();
        if ($branch['srid'] === '' || $branch['code_prefix'] === '') {
            return ['ok' => false, 'error' => 'Site chưa gán chi nhánh HTsoft.'];
        }
        if ($branch['kho_code'] === '') {
            return ['ok' => false, 'error' => 'Site chưa gán kho (tgs_site_code).'];
        }

        $export = self::export_ledger_of($sale_ledger_id);
        if ($export <= 0) {
            return ['ok' => false, 'error' => 'Không tìm thấy phiếu xuất của đơn.'];
        }
        $lines = self::build_lines($export);
        if (empty($lines)) {
            return ['ok' => false, 'error' => 'Đơn không có dòng hàng hợp lệ để sửa.'];
        }

        $cust = self::customer_of($order->local_ledger_person_id);
        $svc = new TGS_HTsoft_Invoice(new TGS_HTsoft_Client(TGS_HTsoft_Config::db()));
        $payload = [
            'khach'    => ['ma' => $cust['code'], 'ten' => $cust['name'], 'di_dong' => $cust['phone']],
            'branch'   => $branch,
            'lines'    => $lines,
            'so_phieu' => $bhdcode, // BHDCODE cần sửa
            'bhdid'    => $bhdid,   // đối chiếu id (rỗng -> updateRetail tự lookup theo BHDCODE)
        ];
        $r = $svc->updateRetail($payload, false);
        if (empty($r['ok'])) {
            return ['ok' => false, 'error' => self::friendly_push_error((string) ($r['error'] ?? '')),
                'raw' => (string) ($r['error'] ?? ''), 'so_phieu' => $bhdcode];
        }

        // Dấu vết đã sửa (không bắt buộc, chỉ để soi).
        $meta['last_edit_at'] = current_time('mysql');
        self::save_meta($sale_ledger_id, $meta);

        return ['ok' => true, 'so_phieu' => $bhdcode, 'so_dong' => (int) ($r['so_dong'] ?? 0)];
    }

    /* ------------------------------------------------------- chuyển bill Z (POS) */

    /**
     * POS chuyển 1 dòng (0đ) sang bill Z ở màn review (sau khi đã đẩy) -> đồng bộ HTsoft:
     *   - Phiếu CHÍNH: bớt dòng đó -> edit_order_lines (tổng không đổi vì dòng 0đ).
     *   - Bill Z: đã có trên HTsoft -> edit_order_lines(phiếu Z); CHƯA có -> tạo mới (mã chính+'Z').
     * Lỗi -> trả ok=false (frontend chỉ cảnh báo, KHÔNG chặn: dòng đã chuyển local rồi).
     */
    public static function sync_bill_z_after_move(int $main_sale_ledger_id, int $promo_child_id): array
    {
        if (!self::push_enabled()) {
            return self::push_off_result();
        }
        if (!self::ready()) {
            return ['ok' => false, 'error' => 'Chưa bật cổng HTsoft.'];
        }
        $main_sale_ledger_id = (int) $main_sale_ledger_id;
        $promo_child_id = (int) $promo_child_id;
        if ($main_sale_ledger_id <= 0) {
            return ['ok' => false, 'error' => 'Thiếu mã đơn.'];
        }

        if ($blk = self::book_close_block($main_sale_ledger_id)) {
            return ['ok' => false, 'error' => $blk, 'book_closed' => true];
        }

        // Đơn chưa đẩy HTsoft thì thôi (chưa có phiếu để sửa) — không phải lỗi.
        $meta = self::get_meta($main_sale_ledger_id);
        if (empty($meta['bhdcode'])) {
            return ['ok' => true, 'skipped' => 'Đơn chưa đẩy HTsoft.'];
        }

        // 1) Sửa phiếu chính (bớt dòng vừa chuyển).
        $rMain = self::edit_order_lines($main_sale_ledger_id);
        if (empty($rMain['ok'])) {
            return ['ok' => false, 'error' => self::friendly_push_error((string) ($rMain['error'] ?? '')),
                'raw' => (string) ($rMain['error'] ?? '')];
        }

        // 2) Bill Z: có mã Z -> sửa; chưa có -> tạo.
        if (!empty($meta['bhdcode_z'])) {
            if ($promo_child_id > 0) {
                $rz = self::edit_order_lines($promo_child_id);
                if (empty($rz['ok'])) {
                    return ['ok' => false, 'error' => self::friendly_push_error((string) ($rz['error'] ?? '')),
                        'raw' => (string) ($rz['error'] ?? '')];
                }
            }
            return ['ok' => true, 'bhdcode' => (string) $meta['bhdcode'], 'bhdcode_z' => (string) $meta['bhdcode_z']];
        }

        $rz = self::create_z_invoice($main_sale_ledger_id, $promo_child_id);
        if (empty($rz['ok'])) {
            return ['ok' => false, 'error' => self::friendly_push_error((string) ($rz['error'] ?? '')),
                'raw' => (string) ($rz['error'] ?? '')];
        }
        return ['ok' => true, 'bhdcode' => (string) $meta['bhdcode'], 'bhdcode_z' => (string) ($rz['bhdcode_z'] ?? '')];
    }

    /**
     * Tạo phiếu Z trên HTsoft (mã chính + 'Z') từ các dòng của bill Z local. Lưu
     * bhdcode_z/bhdid_z vào meta phiếu CHÍNH + reconcile mã local. Idempotent: đã có -> bỏ qua.
     */
    public static function create_z_invoice(int $main_sale_ledger_id, int $promo_child_id): array
    {
        global $wpdb;
        if (!self::push_enabled()) {
            return self::push_off_result();
        }
        $meta = self::get_meta($main_sale_ledger_id);
        $main_code = (string) ($meta['bhdcode'] ?? '');
        if ($main_code === '') {
            return ['ok' => false, 'error' => 'Phiếu chính chưa đẩy HTsoft.'];
        }
        if (!empty($meta['bhdcode_z'])) {
            return ['ok' => true, 'bhdcode_z' => (string) $meta['bhdcode_z'], 'already' => true];
        }
        if ($blk = self::book_close_block($main_sale_ledger_id)) {
            return ['ok' => false, 'error' => $blk, 'book_closed' => true];
        }

        $branch = self::branch_context();
        if ($branch['srid'] === '' || $branch['code_prefix'] === '' || $branch['kho_code'] === '') {
            return ['ok' => false, 'error' => 'Site chưa gán đủ chi nhánh/kho HTsoft.'];
        }

        $lt = $wpdb->prefix . 'local_ledger';
        $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$lt}` WHERE local_ledger_id=%d", $main_sale_ledger_id));
        if (!$order) {
            return ['ok' => false, 'error' => 'Không tìm thấy đơn.'];
        }

        // Bill Z child: dùng id truyền vào, hoặc tự tìm.
        $promo_child_id = (int) $promo_child_id;
        if ($promo_child_id <= 0) {
            $promo_child_id = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT local_ledger_id FROM `{$lt}`
                  WHERE local_ledger_parent_id=%d AND local_ledger_type=%d
                    AND (is_deleted=0 OR is_deleted IS NULL) ORDER BY local_ledger_id LIMIT 1",
                $main_sale_ledger_id,
                self::type_sale_order()
            ));
        }
        if ($promo_child_id <= 0) {
            return ['ok' => true, 'skipped' => 'Đơn chưa có bill Z.'];
        }
        $export = self::export_ledger_of($promo_child_id);
        $lines = $export > 0 ? self::build_lines($export) : [];
        if (empty($lines)) {
            return ['ok' => true, 'skipped' => 'Bill Z chưa có dòng hợp lệ.'];
        }

        $cust = self::customer_of($order->local_ledger_person_id);
        $adv = (string) ($order->local_ledger_advance_meta ?? '');
        $ldx_code = class_exists('TGS_POS_Export_Reason') ? (string) TGS_POS_Export_Reason::read_from_meta($adv) : '';
        $kenh_ban = class_exists('TGS_POS_Sale_Source') ? (string) TGS_POS_Sale_Source::read_from_meta($adv) : '';
        $ngay_hd = (string) ($order->created_at ?? '') ?: current_time('mysql');
        $hour = (int) date('G', strtotime($ngay_hd) ?: time());
        $ca_ten = $hour < 12 ? 'Ca sáng' : 'Ca chiều';

        $svc = new TGS_HTsoft_Invoice(new TGS_HTsoft_Client(TGS_HTsoft_Config::db()));
        $payloadZ = [
            'khach'    => ['ma' => $cust['code'], 'ten' => $cust['name'], 'di_dong' => $cust['phone']],
            'nvid'     => $branch['nvid'],
            'branch'   => $branch,
            'ldx_code' => $ldx_code,
            'ca_ten'   => $ca_ten,
            'kenh_ban' => $kenh_ban,
            'ngay_hd'  => $ngay_hd,
            'ghi_chu'  => mb_substr((string) $order->local_ledger_note, 0, 100),
            'lines'    => $lines,
            'so_phieu' => $main_code, // phụ = mã chính + 'Z' (connector tự nối)
        ];
        $r = $svc->createRetail($payloadZ, false, true); // isSub = true (không phiếu thu)
        if (empty($r['ok'])) {
            return ['ok' => false, 'error' => self::friendly_push_error((string) ($r['error'] ?? '')),
                'raw' => (string) ($r['error'] ?? '')];
        }

        // Lưu mã Z HTsoft trả về vào meta phiếu CHÍNH + reconcile mã local Z.
        $meta['bhdcode_z'] = (string) $r['so_phieu'];
        $meta['bhdid_z']   = (string) ($r['bhdid'] ?? '');
        self::save_meta($main_sale_ledger_id, $meta);
        try {
            self::reconcile_local_codes(
                $main_sale_ledger_id,
                $main_code,
                (string) $meta['bhdcode_z'],
                is_array($meta['receipts'] ?? null) ? $meta['receipts'] : []
            );
        } catch (\Throwable $e) {
            // mã local Z lệch chỉ là cosmetic — không làm hỏng việc tạo Z.
        }
        return ['ok' => true, 'bhdcode_z' => (string) $meta['bhdcode_z']];
    }

    /* ---------------------------------------------------- thu thêm tiền khách */

    /**
     * Đẩy phiếu thu THU THÊM (đơn còn nợ) vào hóa đơn HTsoft đã có: BANPTT + BANCTPTT,
     * mã BPTTCODE HTsoft cấp. $new_receipts = [{local_receipt_id, method, amount, label}].
     * Đơn chưa đẩy HTsoft -> bỏ qua (không lỗi). Lỗi -> trả ok=false (frontend cảnh báo, không chặn).
     */
    public static function push_extra_receipts(int $order_id, array $new_receipts): array
    {
        global $wpdb;
        if (!self::push_enabled()) {
            return self::push_off_result();
        }
        if (!self::ready()) {
            return ['ok' => false, 'error' => 'Chưa bật cổng HTsoft.'];
        }
        $order_id = (int) $order_id;
        if ($order_id <= 0 || empty($new_receipts)) {
            return ['ok' => true, 'skipped' => true];
        }
        $meta = self::get_meta($order_id);
        $bhdcode = (string) ($meta['bhdcode'] ?? '');
        if ($bhdcode === '') {
            return ['ok' => true, 'skipped' => 'Đơn chưa đẩy HTsoft.'];
        }
        if ($blk = self::book_close_block($order_id)) {
            return ['ok' => false, 'error' => $blk, 'book_closed' => true];
        }
        $branch = self::branch_context();
        if ($branch['srid'] === '' || $branch['code_prefix'] === '') {
            return ['ok' => false, 'error' => 'Site chưa gán chi nhánh HTsoft.'];
        }

        $note = 'Thu thêm khách';
        $mp = self::map_new_receipts($new_receipts, $note);
        $mapped = $mp['mapped'];
        $ids    = $mp['ids'];
        if (empty($mapped)) {
            return ['ok' => true, 'skipped' => true];
        }

        $hour = (int) date('G');
        $svc = new TGS_HTsoft_Invoice(new TGS_HTsoft_Client(TGS_HTsoft_Config::db()));
        $payload = [
            'branch'   => $branch,
            'nvid'     => $branch['nvid'],
            'so_phieu' => $bhdcode,
            'ca_ten'   => $hour < 12 ? 'Ca sáng' : 'Ca chiều',
            'receipts' => $mapped,
        ];
        $r = $svc->addReceipts($payload, false);
        if (empty($r['ok'])) {
            return ['ok' => false, 'error' => self::friendly_push_error((string) ($r['error'] ?? '')),
                'raw' => (string) ($r['error'] ?? '')];
        }

        // Reconcile mã phiếu thu local -> BPTTCODE HTsoft (theo thứ tự).
        $out = is_array($r['receipts'] ?? null) ? $r['receipts'] : [];
        $lt = $wpdb->prefix . 'local_ledger';
        foreach ($ids as $i => $rid) {
            if ($rid <= 0 || empty($out[$i]['bpttcode'])) {
                continue;
            }
            $code = (string) $out[$i]['bpttcode'];
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT local_ledger_code, local_ledger_title FROM `{$lt}` WHERE local_ledger_id=%d",
                $rid
            ));
            if ($row) {
                $old = trim((string) $row->local_ledger_code);
                $wpdb->update($lt, [
                    'local_ledger_code'  => $code,
                    'local_ledger_title' => self::swap_codes((string) $row->local_ledger_title, [$old => $code]),
                    // Ghi chú local khớp ghi chú đã đẩy HTsoft (HTsoft là gốc, mình nhận lại).
                    'local_ledger_note'  => $note,
                ], ['local_ledger_id' => $rid]);
            }
        }

        // Sau khi THU THÊM -> đồng bộ lại HTTT đại diện header hóa đơn (Đa HTTT nếu nhiều
        // hình thức). Đơn ĐỔI TRẢ -> theo luật QR (exchange_httt_name). Best-effort, không chặn.
        try {
            $sr = self::sync_header_httt($svc, $order_id, $bhdcode, $mapped);
            $eff = (string) ($sr['httt'] ?? $sr['kept'] ?? $sr['unchanged'] ?? '');
            if ($eff !== '') {
                self::store_invoice_httt_label($order_id, $eff);
            }
        } catch (\Throwable $e) {
            error_log('[TGS POS] Dong bo HTTT header loi (order ' . $order_id . '): ' . $e->getMessage());
        }
        return ['ok' => true, 'receipts' => $out];
    }

    /**
     * Đồng bộ HTTT header sau khi thêm/sửa phiếu thu. Đơn ĐỔI TRẢ: đặt đúng nhãn theo luật QR
     * (payments của đơn + phiếu thu mới); đơn thường: syncInvoiceHttt như cũ.
     */
    private static function sync_header_httt($svc, int $order_id, string $bhdcode, array $new_mapped): array
    {
        global $wpdb;
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM `{$wpdb->prefix}local_ledger` WHERE local_ledger_id=%d", $order_id));
        if ($order && self::has_offset_netting($order)) {
            // Chuẩn nhất: đọc phiếu thu THẬT trên HTsoft (đã gồm phiếu thu thêm / đã thay HTTT).
            if (method_exists($svc, 'exchangeInvoiceHttt')) {
                return $svc->exchangeInvoiceHttt($bhdcode, self::bank_httt_names());
            }
            if (method_exists($svc, 'setInvoiceHttt')) { // connector cũ: suy từ dữ liệu local
                return $svc->setInvoiceHttt($bhdcode, self::exchange_httt_name(self::payments_of($order), $new_mapped));
            }
        }
        return $svc->syncInvoiceHttt($bhdcode);
    }

    /** Map [{method,amount,label,local_receipt_id}] -> phiếu thu HTsoft (htttid/nhid/paid_by_cash) + ids local. */
    private static function map_new_receipts(array $new_receipts, string $ghi_chu): array
    {
        $bank      = self::default_bank_nhid();
        $httt_cash = self::httt_by_name('Tiền mặt');
        $httt_bank = self::httt_by_name('QR VTB CT');
        $mapped = [];
        $ids = [];
        foreach ($new_receipts as $nr) {
            $amt = round((float) ($nr['amount'] ?? 0));
            if ($amt <= 0) {
                continue;
            }
            $raw    = trim((string) ($nr['method'] ?? ''));
            $method = strtolower($raw);
            $label  = (string) ($nr['label'] ?? '');
            $rid    = (int) ($nr['local_receipt_id'] ?? 0);

            if (stripos($raw, 'httt_') === 0) {
                $h = self::httt_by_id(substr($raw, 5));
                if (!empty($h['id'])) {
                    $mapped[] = [
                        'htttid' => $h['id'], 'htttten' => $h['ten'] !== '' ? $h['ten'] : $label,
                        'nhid' => self::httt_nhid($h, $bank), 'paid_by_cash' => 0,
                        'amount' => $amt, 'ghi_chu' => $ghi_chu,
                    ];
                    $ids[] = $rid;
                    continue;
                }
            }
            $is_cash = $method === 'cash' || mb_stripos($label, 'tiền mặt') !== false;
            $httt = $is_cash ? $httt_cash : $httt_bank;
            $mapped[] = [
                'htttid' => $httt['id'] ?? '', 'htttten' => $httt['ten'] ?? ($is_cash ? 'Tiền mặt' : 'QR VTB CT'),
                'nhid' => $is_cash ? null : $bank, 'paid_by_cash' => $is_cash ? 1 : 0,
                'amount' => $amt, 'ghi_chu' => $ghi_chu,
            ];
            $ids[] = $rid;
        }
        return ['mapped' => $mapped, 'ids' => $ids];
    }

    /**
     * THAY phiếu thu trên HTsoft khi ĐỔI hình thức / TÁCH nhiều HTTT: xóa BANPTT cũ
     * ($old_bpttcodes) + tạo bộ mới (giữ tổng). $new_receipts = [{local_receipt_id, method, amount, label}].
     * Reconcile mã phiếu thu local -> BPTTCODE mới. Đơn/phiếu chưa đẩy HTsoft -> bỏ qua (không lỗi).
     */
    public static function push_receipt_replace(int $order_id, array $old_bpttcodes, array $new_receipts): array
    {
        global $wpdb;
        if (!self::push_enabled()) {
            return self::push_off_result();
        }
        if (!self::ready()) {
            return ['ok' => false, 'error' => 'Chưa bật cổng HTsoft.'];
        }
        $order_id = (int) $order_id;
        if ($order_id <= 0 || empty($new_receipts)) {
            return ['ok' => true, 'skipped' => true];
        }
        $meta = self::get_meta($order_id);
        $bhdcode = (string) ($meta['bhdcode'] ?? '');
        if ($bhdcode === '') {
            return ['ok' => true, 'skipped' => 'Đơn chưa đẩy HTsoft.'];
        }
        if ($blk = self::book_close_block($order_id)) {
            return ['ok' => false, 'error' => $blk, 'book_closed' => true];
        }
        $branch = self::branch_context();
        if ($branch['srid'] === '' || $branch['code_prefix'] === '') {
            return ['ok' => false, 'error' => 'Site chưa gán chi nhánh HTsoft.'];
        }

        // Chỉ xóa mã HTsoft thật (bỏ mã local 'PT…' của phiếu chưa từng đẩy).
        $oldCodes = [];
        foreach ((array) $old_bpttcodes as $c) {
            $c = trim((string) $c);
            if ($c !== '' && stripos($c, 'PT') !== 0) {
                $oldCodes[] = $c;
            }
        }

        $client = new TGS_HTsoft_Client(TGS_HTsoft_Config::db());
        $svc    = new TGS_HTsoft_Invoice($client);

        // GHI CHÚ phiếu thu để kế toán ĐỐI SOÁT: "Thay đổi hình thức thanh toán từ X qua Y".
        // X = HTTT phiếu thu CŨ (đọc từ HTsoft theo mã), Y = hình thức MỚI (bỏ hậu tố "(đối trừ)").
        $oldNames = [];
        if (!empty($oldCodes)) {
            $ph = implode(',', array_fill(0, count($oldCodes), '?'));
            foreach ($client->queryAll("SELECT DISTINCT HTTTTEN FROM BANPTT WHERE BPTTCODE IN ($ph)", $oldCodes) as $rw) {
                $n = trim((string) ($rw['HTTTTEN'] ?? ''));
                if ($n !== '') {
                    $oldNames[$n] = true;
                }
            }
        }
        $newNames = [];
        foreach ($new_receipts as $nr) {
            $l = trim(preg_replace('/\s*\(đối trừ\)\s*$/u', '', (string) ($nr['label'] ?? '')));
            if ($l !== '') {
                $newNames[$l] = true;
            }
        }
        $note = 'Thay đổi hình thức thanh toán'
            . (!empty($oldNames) ? ' từ ' . implode(' + ', array_keys($oldNames)) : '')
            . (!empty($newNames) ? ' qua ' . implode(' + ', array_keys($newNames)) : '');

        $mp = self::map_new_receipts($new_receipts, $note);
        $mapped = $mp['mapped'];
        $ids    = $mp['ids'];
        if (empty($mapped)) {
            return ['ok' => true, 'skipped' => true];
        }

        $hour = (int) date('G');
        $payload = [
            'branch'         => $branch,
            'nvid'           => $branch['nvid'],
            'so_phieu'       => $bhdcode,
            'ca_ten'         => $hour < 12 ? 'Ca sáng' : 'Ca chiều',
            'old_bpttcodes'  => $oldCodes,
            'receipts'       => $mapped,
        ];
        $r = $svc->replaceReceipts($payload, false);
        if (empty($r['ok'])) {
            return ['ok' => false, 'error' => self::friendly_push_error((string) ($r['error'] ?? '')),
                'raw' => (string) ($r['error'] ?? '')];
        }

        // Reconcile mã phiếu thu local -> BPTTCODE mới (theo thứ tự).
        $out = is_array($r['receipts'] ?? null) ? $r['receipts'] : [];
        $lt = $wpdb->prefix . 'local_ledger';
        foreach ($ids as $i => $rid) {
            if ($rid <= 0 || empty($out[$i]['bpttcode'])) {
                continue;
            }
            $code = (string) $out[$i]['bpttcode'];
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT local_ledger_code, local_ledger_title FROM `{$lt}` WHERE local_ledger_id=%d",
                $rid
            ));
            if ($row) {
                $old = trim((string) $row->local_ledger_code);
                $wpdb->update($lt, [
                    'local_ledger_code'  => $code,
                    'local_ledger_title' => self::swap_codes((string) $row->local_ledger_title, [$old => $code]),
                    // Ghi chú local khớp ghi chú đã đẩy HTsoft (HTsoft là gốc, mình nhận lại).
                    'local_ledger_note'  => $note,
                ], ['local_ledger_id' => $rid]);
            }
        }

        // Sau khi SỬA/TÁCH hình thức phiếu thu -> đồng bộ lại HTTT đại diện header hóa đơn
        // (Đa HTTT nếu nhiều hình thức; 1 -> hình thức đó; giữ "Đối trừ công nợ"). Best-effort.
        try {
            $svc2 = new TGS_HTsoft_Invoice(new TGS_HTsoft_Client(TGS_HTsoft_Config::db()));
            $sr2  = self::sync_header_httt($svc2, $order_id, $bhdcode, $mapped ?? []);
            $eff2 = (string) ($sr2['httt'] ?? $sr2['kept'] ?? $sr2['unchanged'] ?? '');
            if ($eff2 !== '') {
                self::store_invoice_httt_label($order_id, $eff2);
            }
        } catch (\Throwable $e) {
            error_log('[TGS POS] Dong bo HTTT header loi (order ' . $order_id . '): ' . $e->getMessage());
        }
        return ['ok' => true, 'receipts' => $out];
    }

    /* ------------------------------------------------------- hàng bán trả lại */

    /**
     * Bridge: phiếu hoàn đã COMMIT (hook 'tgs_pos_return_committed') -> đẩy phiếu hoàn +
     * phiếu chi vào HTsoft. Chạy trong ngữ cảnh site shop. Lỗi CHỈ log, KHÔNG chặn
     * (hoàn kho/tiền local đã xong; HTsoft lệch thì đẩy lại sau).
     */
    public static function on_return_committed($result, $args = []): void
    {
        if (!is_array($result)) {
            return;
        }
        $rid = (int) ($result['return_ledger_id'] ?? 0);
        if ($rid <= 0 || !self::ready()) {
            return;
        }
        // Hoàn KÈM ĐỔI TRẢ (đối trừ) -> đánh dấu để phiếu hoàn dùng HTTT "Đối trừ công nợ".
        $is_exchange = is_array($args) && !empty($args['is_exchange']);

        /*
         * QUEUE THAY THẾ cho HOÀN THUẦN: khi bật 'tgs_agent_return_auto', phiếu hoàn
         * thuần được tgs_htsoft_agent enqueue job create_return (AddIn tạo trên HTsoft).
         * Bỏ qua đường trực tiếp ở đây để KHÔNG đẩy trùng. Hoàn KÈM ĐỔI TRẢ vẫn đi
         * đường này (phải đẩy sau phiếu bán mới + link đối trừ — không tách ra queue).
         */
        if (!$is_exchange && (int) get_option('tgs_agent_return_auto') === 1) {
            return;
        }

        /*
         * ĐỔI TRẢ: BÌNH THƯỜNG hoãn đẩy phiếu hoàn — KHÔNG đẩy ở đây. Đợi phiếu BÁN mới
         * lên HTsoft TRƯỚC (push_order -> maybe_link_return_offset mới đẩy phiếu hoàn rồi
         * đối trừ). Lý do: nếu phiếu bán lỗi (hết tồn) thì phiếu hoàn KHÔNG bao giờ lên
         * HTsoft -> không mồ côi. (Hoàn THUẦN — không đổi trả — vẫn đẩy ngay như cũ.)
         *
         * NGOẠI LỆ — HOÀN 0đ (vd chỉ trả túi PP 0đ): dòng đối trừ (receipt offset_netting,
         * mang offset_return_ledger_id) CHỈ được tạo khi refund_total>0 (class-tgs-pos-ajax
         * -order.php). Hoàn 0đ -> KHÔNG có receipt đó -> maybe_link_return_offset KHÔNG tìm
         * thấy phiếu hoàn -> phiếu hoàn BỊ BỎ RƠI, không bao giờ lên HTsoft. Mà hoàn 0đ thì
         * KHÔNG có gì để đối trừ, cũng không phụ thuộc phiếu bán -> ĐẨY NGAY tại đây.
         */
        if ($is_exchange && self::return_total($rid) > 0) {
            return;
        }

        try {
            // 0đ đổi trả rơi xuống đây: giữ $is_exchange để phiếu hoàn dùng HTTT "Đối trừ công nợ".
            $r = self::push_return($rid, $is_exchange);
            if (empty($r['ok'])) {
                error_log('[TGS POS] Day phieu hoan HTsoft loi (return ' . $rid . '): ' . (string) ($r['error'] ?? ''));
            }
        } catch (\Throwable $e) {
            error_log('[TGS POS] Day phieu hoan HTsoft exception (return ' . $rid . '): ' . $e->getMessage());
        }
    }

    /**
     * Tổng tiền (gồm thuế) của 1 phiếu hoàn = Σ(price*sl − CK_trước_thuế + tiền_thuế).
     * Dùng để phân biệt hoàn 0đ (đẩy ngay) với hoàn có tiền (hoãn, đợi đối trừ phiếu bán).
     */
    private static function return_total(int $return_ledger_id): float
    {
        global $wpdb;
        $t = $wpdb->prefix . 'local_ledger_item';
        $sum = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(price*quantity
                    - COALESCE(local_ledger_item_discount_amount,0)
                    + COALESCE(local_ledger_item_tax_amount,0)),0)
               FROM `{$t}` WHERE local_ledger_id=%d",
            $return_ledger_id
        ));
        return (float) $sum;
    }

    /**
     * ĐỐI TRỪ LẠI phiếu hoàn ↔ phiếu bán mới trên HTsoft (dùng khi ĐẨY LẠI phiếu hoàn bỏ rơi mà
     * phiếu bán đối trừ đã lên HTsoft từ trước). Tìm phiếu BÁN có dòng offset_netting trỏ về phiếu
     * hoàn này rồi gọi maybe_link_return_offset (idempotent — đã đối trừ / hoàn 0đ / bán chưa đẩy →
     * no-op an toàn). Best-effort: chỉ đối trừ, không tạo/sửa hoá đơn. Trả ['ok','skipped'?,'error'?].
     */
    public static function relink_return_offset(int $return_ledger_id): array
    {
        if (!self::ready() || !self::push_enabled()) {
            return ['ok' => true, 'skipped' => 'push_off'];
        }
        global $wpdb;
        $lt = $wpdb->prefix . 'local_ledger';
        $mt = $wpdb->prefix . 'local_ledger_meta';
        // Phiếu BÁN nào đối trừ với phiếu hoàn này? Lọc thô bằng LIKE rồi VERIFY chính xác qua JSON
        // (LIKE theo id có thể khớp nhầm 12↔123 nên phải decode kiểm lại).
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT l.local_ledger_id AS sid, m.local_ledger_meta_value AS mv
               FROM `{$lt}` l JOIN `{$mt}` m ON m.local_ledger_meta_id=l.local_ledger_meta_id
              WHERE m.local_ledger_meta_value LIKE %s
              ORDER BY l.local_ledger_id DESC LIMIT 50",
            '%offset_return_ledger_id%'
        ));
        $sale_id = 0;
        foreach ((array) $rows as $row) {
            $m = json_decode((string) $row->mv, true);
            $rcs = (is_array($m) && !empty($m['payment_receipts']) && is_array($m['payment_receipts']))
                ? $m['payment_receipts'] : [];
            foreach ($rcs as $rc) {
                if (!empty($rc['offset_netting']) && (int) ($rc['offset_return_ledger_id'] ?? 0) === $return_ledger_id) {
                    $sale_id = (int) $row->sid;
                    break 2;
                }
            }
        }
        if ($sale_id <= 0) {
            return ['ok' => true, 'skipped' => 'no_offset_sale']; // hoàn thuần / hoàn 0đ không có đối trừ
        }
        $smeta = self::get_meta($sale_id);
        $bhdcode = (string) ($smeta['bhdcode'] ?? '');
        if ($bhdcode === '') {
            return ['ok' => true, 'skipped' => 'sale_not_pushed', 'sale_id' => $sale_id];
        }
        $svc = self::htsoft_service();
        if (!$svc) {
            return ['ok' => false, 'error' => 'no_connector'];
        }
        try {
            self::maybe_link_return_offset($sale_id, $bhdcode, $svc); // idempotent
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        return ['ok' => true, 'sale_id' => $sale_id];
    }

    /**
     * Đẩy 1 phiếu hoàn (type 11) vào HTsoft: createReturn (BANHOANTRA + BANCTHOANTRA).
     * MẶC ĐỊNH KHÔNG sinh phiếu chi (MUAPTT) — kế toán muốn hoàn hàng không hoàn tiền,
     * để HTsoft giữ "mình còn nợ khách" (đối trừ ở sổ). Bật lại phiếu chi qua filter
     * 'tgs_pos_htsoft_return_refund' (trả mảng refund). Hoàn theo phiếu bán gốc (nếu cha
     * đã đẩy -> bhdcode_goc) hoặc hoàn tự do. Lưu bhtcode/bhtid(/mpttcode) vào meta +
     * reconcile mã local. Idempotent.
     */
    public static function push_return(int $return_ledger_id, bool $is_exchange = false): array
    {
        global $wpdb;
        if (!self::push_enabled()) {
            return self::push_off_result();
        }
        if (!self::ready()) {
            return ['ok' => false, 'error' => 'Chưa bật cổng HTsoft.'];
        }
        $return_ledger_id = (int) $return_ledger_id;
        if ($return_ledger_id <= 0) {
            return ['ok' => false, 'error' => 'Thiếu mã phiếu hoàn.'];
        }
        $lt = $wpdb->prefix . 'local_ledger';
        $ret = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$lt}` WHERE local_ledger_id=%d", $return_ledger_id));
        if (!$ret) {
            return ['ok' => false, 'error' => 'Không tìm thấy phiếu hoàn.'];
        }
        if ($blk = self::book_close_block($return_ledger_id)) {
            return ['ok' => false, 'error' => $blk, 'book_closed' => true];
        }

        $meta = self::get_meta($return_ledger_id);
        if (!empty($meta['bhtcode']) && ($meta['status'] ?? '') === 'ok') {
            // Đẩy lại phiếu hoàn đã có trên HTsoft → vẫn cho đẩy nốt phiếu chi trả khách còn treo (mã BT).
            do_action('tgs_pos_htsoft_return_pushed', $return_ledger_id, (string) $meta['bhtcode']);
            return ['ok' => true, 'bhtcode' => (string) $meta['bhtcode'],
                'mpttcode' => (string) ($meta['mpttcode'] ?? ''), 'already' => true];
        }

        $branch = self::branch_context();
        if ($branch['srid'] === '' || $branch['code_prefix'] === '') {
            return ['ok' => false, 'error' => 'Site chưa gán chi nhánh HTsoft.'];
        }
        if ($branch['kho_code'] === '') {
            return ['ok' => false, 'error' => 'Site chưa gán kho (tgs_site_code).'];
        }

        // Dòng hoàn nằm ngay trên phiếu hoàn (local_ledger_item.local_ledger_id = return_id).
        $lines = self::build_lines($return_ledger_id);
        if (empty($lines)) {
            return ['ok' => false, 'error' => 'Phiếu hoàn không có dòng hàng hợp lệ.'];
        }

        // Mã hóa đơn bán GỐC (nếu phiếu bán cha đã đẩy HTsoft) -> hoàn theo phiếu; không -> hoàn tự do.
        $bhdcode_goc = '';
        $src = (int) ($ret->local_ledger_parent_id ?? 0);
        if ($src > 0) {
            $smeta = self::get_meta($src);
            $bhdcode_goc = (string) ($smeta['bhdcode'] ?? '');
        }

        $cust = self::customer_of($ret->local_ledger_person_id);
        $ngay = (string) ($ret->created_at ?? '') ?: current_time('mysql');
        $hour = (int) date('G', strtotime($ngay) ?: time());
        $ca_ten = $hour < 12 ? 'Ca sáng' : 'Ca chiều';

        // LÝ DO NHẬP LẠI (LDNID): mặc định 'NTH1' ("Nhập trả hàng bán") — khớp phiếu hoàn
        // HTsoft tạo tay. Đè được qua filter nếu chi nhánh dùng mã khác.
        $ldn_code = (string) apply_filters('tgs_pos_htsoft_return_reason_code', 'NTH1');

        // HÌNH THỨC TT của phiếu hoàn (header): hoàn KÈM ĐỔI TRẢ -> "Đối trừ công nợ"
        // (sẽ đối trừ với phiếu bán mới); hoàn THUẦN -> "Công nợ" (mình còn nợ khách, để
        // mở). KHÔNG để "Tiền mặt" vì không hề chi tiền mặt. CASE MỞ: filter đổi tên.
        $ret_httt_name = (string) apply_filters(
            'tgs_pos_htsoft_return_httt_name',
            $is_exchange ? 'Đối trừ công nợ' : 'Công nợ',
            $return_ledger_id,
            $is_exchange
        );
        $ret_httt = self::httt_by_name($ret_httt_name);

        $svc = new TGS_HTsoft_Invoice(new TGS_HTsoft_Client(TGS_HTsoft_Config::db()));
        $payload = [
            'khach'       => ['ma' => $cust['code'], 'ten' => $cust['name'], 'di_dong' => $cust['phone']],
            'nvid'        => $branch['nvid'],
            'branch'      => $branch,
            'lines'       => $lines,
            'bhdcode_goc' => $bhdcode_goc, // '' -> hoàn tự do
            'invoice_httt_id'  => (string) ($ret_httt['id'] ?? ''),  // -> BANHOANTRA.HTTTID
            'invoice_httt_ten' => (string) ($ret_httt['ten'] ?? $ret_httt_name),
            'ldn_code'    => $ldn_code,    // -> LDNID (lý do nhập lại)
            'ca_ten'      => $ca_ten,
            'ngay_hd'     => $ngay,
            'ghi_chu'     => mb_substr((string) $ret->local_ledger_note, 0, 100),
            // Kế toán yêu cầu: HOÀN HÀNG KHÔNG SINH PHIẾU CHI (không hoàn tiền mặt cho khách)
            // -> HTsoft giữ "mình còn nợ khách", đối trừ với phiếu bán mới ở sổ công nợ.
            // false = không tạo phiếu chi. CASE MỞ: filter trả về mảng refund
            // (vd ['paid_by_cash'=>1]) để bật lại việc chi tiền = tổng hoàn.
            'refund'      => apply_filters('tgs_pos_htsoft_return_refund', false, $return_ledger_id, $ret),
        ];
        // BTsoft cấp mã phiếu hoàn ({shop}.A… / {shop}.B…) → gửi làm số phiếu để HTsoft ghi đúng mã đó.
        if (class_exists('TGS_POS_Sale_Code') && method_exists('TGS_POS_Sale_Code', 'own_return_seq')) {
            $own_return_code = strtoupper(trim((string) $ret->local_ledger_code));
            if (TGS_POS_Sale_Code::own_return_seq($own_return_code) > 0 && strlen($own_return_code) <= 12) {
                $payload['so_phieu'] = $own_return_code;
            }
        }
        $r = $svc->createReturn($payload, false);
        if (empty($r['ok'])) {
            self::save_meta($return_ledger_id, ['status' => 'failed', 'error' => (string) ($r['error'] ?? ''),
                'at' => current_time('mysql')]);
            return ['ok' => false, 'error' => self::friendly_push_error((string) ($r['error'] ?? '')),
                'raw' => (string) ($r['error'] ?? '')];
        }

        $mptt = is_array($r['phieu_chi'] ?? null) ? $r['phieu_chi'] : [];
        $result_meta = [
            'bhtcode'   => (string) $r['so_phieu'],
            'bhtid'     => (string) ($r['bhtid'] ?? ''),
            'bhdid_goc' => (string) ($r['bhdid_goc'] ?? ''),
            'mpttcode'  => (string) ($mptt['mpttcode'] ?? ''),
            'mpttid'    => (string) ($mptt['mpttid'] ?? ''),
            'status'    => 'ok',
            'pushed_at' => current_time('mysql'),
        ];
        self::save_meta($return_ledger_id, $result_meta);

        try {
            self::reconcile_return_codes($return_ledger_id, (string) $r['so_phieu'], (string) ($mptt['mpttcode'] ?? ''));
        } catch (\Throwable $e) {
            // mã local lệch chỉ cosmetic — không đáng làm hỏng việc đã đẩy.
        }

        // Phiếu hoàn vừa lên HTsoft → đẩy nốt phiếu chi trả khách còn treo (mã BT) nếu có.
        do_action('tgs_pos_htsoft_return_pushed', $return_ledger_id, (string) $r['so_phieu']);

        return ['ok' => true, 'bhtcode' => (string) $r['so_phieu'], 'mpttcode' => (string) ($mptt['mpttcode'] ?? '')];
    }

    /**
     * Ghi mã HTsoft vào local cho phiếu hoàn: phiếu hoàn (type 11) = BHTCODE, phiếu chi
     * con (type 8) = MPTTCODE. Cả mã lẫn tiêu đề (tái dùng swap_codes). Idempotent.
     */
    private static function reconcile_return_codes(int $return_ledger_id, string $bhtcode, string $mpttcode): void
    {
        global $wpdb;
        if ($bhtcode === '') {
            return;
        }
        if (class_exists('TGS_POS_Sale_Code') && method_exists('TGS_POS_Sale_Code', 'sync_from_external_code')) {
            TGS_POS_Sale_Code::sync_from_external_code($bhtcode);
        }
        $lt = $wpdb->prefix . 'local_ledger';
        $map = [];

        $ret = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_code, local_ledger_title FROM `{$lt}` WHERE local_ledger_id=%d",
            $return_ledger_id
        ));
        if ($ret) {
            $old = trim((string) $ret->local_ledger_code);
            if ($old !== '' && $old !== $bhtcode) {
                $map[$old] = $bhtcode;
            }
            $wpdb->update($lt, [
                'local_ledger_code'  => $bhtcode,
                'local_ledger_title' => self::swap_codes((string) $ret->local_ledger_title, [$old => $bhtcode]),
            ], ['local_ledger_id' => $return_ledger_id]);
        }

        if ($mpttcode !== '') {
            $type_pay = defined('TGS_LEDGER_TYPE_PAYMENT') ? (int) TGS_LEDGER_TYPE_PAYMENT : 8;
            $pc = $wpdb->get_row($wpdb->prepare(
                "SELECT local_ledger_id, local_ledger_code, local_ledger_title FROM `{$lt}`
                   WHERE local_ledger_parent_id=%d AND local_ledger_type=%d
                     AND (is_deleted=0 OR is_deleted IS NULL) ORDER BY local_ledger_id LIMIT 1",
                $return_ledger_id,
                $type_pay
            ));
            if ($pc) {
                $old_pc = trim((string) $pc->local_ledger_code);
                $pcmap = $map;
                if ($old_pc !== '' && $old_pc !== $mpttcode) {
                    $pcmap[$old_pc] = $mpttcode;
                }
                $wpdb->update($lt, [
                    'local_ledger_code'  => $mpttcode,
                    'local_ledger_title' => self::swap_codes((string) $pc->local_ledger_title, $pcmap),
                ], ['local_ledger_id' => (int) $pc->local_ledger_id]);
            }
        }
    }

    /**
     * Ghi mã CHUẨN của HTsoft vào local (HTsoft là gốc), CẢ mã LẪN tiêu đề:
     *   - Phiếu bán chính  : local_ledger_code = mã hóa đơn (BHDCODE) HTsoft trả về.
     *   - Phiếu bán phụ (Z): local_ledger_code = mã hóa đơn phụ (BHDCODE_Z) HTsoft trả về.
     *   - Phiếu thu        : local_ledger_code = mã phiếu thu HTsoft (BPTTCODE) theo thứ tự.
     *   - Phiếu xuất (PX)  : GIỮ mã xuất nội bộ, chỉ đổi THAM CHIẾU mã bán trong tiêu đề.
     * Tiêu đề dựng lúc tạo có nhúng mã local cũ -> thay hết sang mã HTsoft cho khớp.
     * Idempotent: đẩy lại chỉ ghi lại đúng mã đó (mã đã đúng thì thay = no-op).
     */
    private static function reconcile_local_codes(int $sale_ledger_id, string $main_code, string $z_code, array $receipts): void
    {
        global $wpdb;
        if ($main_code === '') {
            return;
        }
        // Mã HTsoft cấp về cùng dãy với bộ đếm của shop → đẩy bộ đếm lên theo (không cấp trùng sau đó).
        if (class_exists('TGS_POS_Sale_Code') && method_exists('TGS_POS_Sale_Code', 'sync_from_external_code')) {
            TGS_POS_Sale_Code::sync_from_external_code($main_code);
        }
        $lt = $wpdb->prefix . 'local_ledger';
        $type_so   = self::type_sale_order();
        $type_sale = self::type_sale();
        $type_rcpt = defined('TGS_LEDGER_TYPE_RECEIPT') ? (int) TGS_LEDGER_TYPE_RECEIPT : 7;

        // Bản đồ THAY THẾ mã local cũ -> mã HTsoft, dùng chung để sửa tiêu đề mọi phiếu con.
        $map = [];

        // 1) Phiếu bán CHÍNH: mã + tiêu đề.
        $main = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_code, local_ledger_title FROM `{$lt}` WHERE local_ledger_id=%d",
            $sale_ledger_id
        ));
        if ($main) {
            $old_main = trim((string) $main->local_ledger_code);
            if ($old_main !== '' && $old_main !== $main_code) {
                $map[$old_main] = $main_code;
            }
            $wpdb->update($lt, [
                'local_ledger_code'  => $main_code,
                'local_ledger_title' => self::swap_codes((string) $main->local_ledger_title, [$old_main => $main_code]),
            ], ['local_ledger_id' => $sale_ledger_id]);
        }

        // 2) Phiếu bán PHỤ (bill Z): mã = mã chính + 'Z'.
        $z = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_id, local_ledger_code, local_ledger_title FROM `{$lt}`
               WHERE local_ledger_parent_id=%d AND local_ledger_type=%d
                 AND (is_deleted=0 OR is_deleted IS NULL) ORDER BY local_ledger_id LIMIT 1",
            $sale_ledger_id,
            $type_so
        ));
        $z_id = 0;
        // Mã Z LẤY TỪ HTsoft trả về (bhdcode_z). Không có (đơn không tách / chưa đẩy Z)
        // thì KHÔNG tự chế mã — để nguyên, tôn trọng "HTsoft là gốc".
        if ($z && $z_code !== '') {
            $z_id  = (int) $z->local_ledger_id;
            $old_z = trim((string) $z->local_ledger_code);
            if ($old_z !== '' && $old_z !== $z_code) {
                $map[$old_z] = $z_code;
            }
            $wpdb->update($lt, [
                'local_ledger_code'  => $z_code,
                'local_ledger_title' => self::swap_codes((string) $z->local_ledger_title, $map),
            ], ['local_ledger_id' => $z_id]);
        } elseif ($z) {
            $z_id = (int) $z->local_ledger_id; // vẫn cần để sửa tham chiếu tiêu đề phiếu xuất (nếu có map)
        }

        // 3) Phiếu thu: gán BPTTCODE HTsoft theo thứ tự.
        // QUAN TRỌNG: dòng ĐỐI TRỪ (offset_netting) KHÔNG có phiếu thu trên HTsoft
        // (nó là BANHOANTRADOITRU), nên phải BỎ QUA khi gán mã — nếu gán mù theo vị trí,
        // dòng đối trừ chiếm mất mã của phiếu thu THẬT rồi lệch toàn bộ. Căn theo thứ tự
        // payment_receipts trong meta (đồng bộ với receipt rows type 7 vì cả hai dựng từ
        // initial_receipts; cùng bỏ dòng tiền <=0).
        $codes = [];
        foreach ($receipts as $rc) {
            $c = trim((string) ($rc['bpttcode'] ?? ''));
            if ($c !== '') {
                $codes[] = $c;
            }
        }

        // Cờ "là dòng đối trừ" theo đúng thứ tự receipt rows (bỏ dòng tiền <=0).
        $offset_flags = [];
        $ord = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_meta_id FROM `{$lt}` WHERE local_ledger_id=%d",
            $sale_ledger_id
        ));
        $omid = (int) ($ord->local_ledger_meta_id ?? 0);
        if ($omid > 0) {
            $ov = $wpdb->get_var($wpdb->prepare(
                "SELECT local_ledger_meta_value FROM {$wpdb->prefix}local_ledger_meta WHERE local_ledger_meta_id=%d",
                $omid
            ));
            $om = json_decode((string) $ov, true);
            if (is_array($om) && !empty($om['payment_receipts']) && is_array($om['payment_receipts'])) {
                foreach ($om['payment_receipts'] as $pr) {
                    if (round((float) ($pr['amount'] ?? 0)) <= 0) {
                        continue; // receipt row cũng bỏ dòng <=0 -> giữ đồng bộ chỉ số
                    }
                    $offset_flags[] = !empty($pr['offset_netting']);
                }
            }
        }

        // LUÔN duyệt receipt rows (kể cả khi KHÔNG có phiếu thu thật — đổi trả 0đ):
        //   • dòng ĐỐI TRỪ -> relabel "Đối trừ công nợ" + XÓA mã (không giả làm phiếu thu),
        //   • phiếu thu THẬT -> gán BPTTCODE HTsoft theo thứ tự.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT local_ledger_id, local_ledger_code, local_ledger_title FROM `{$lt}`
               WHERE local_ledger_parent_id=%d AND local_ledger_type=%d
                 AND (is_deleted=0 OR is_deleted IS NULL) ORDER BY local_ledger_id",
            $sale_ledger_id,
            $type_rcpt
        ));
        $ci = 0; // con trỏ vào $codes (mã phiếu thu HTsoft THẬT)
        foreach ((array) $rows as $i => $row) {
            if (!empty($offset_flags[$i])) {
                $wpdb->update($lt, [
                    'local_ledger_code'  => '',
                    'local_ledger_title' => 'Đối trừ công nợ (' . $main_code . ')',
                ], ['local_ledger_id' => (int) $row->local_ledger_id]);
                continue;
            }
            if (!isset($codes[$ci])) {
                continue; // không còn mã HTsoft cho dòng này -> giữ nguyên
            }
            $old_r = trim((string) $row->local_ledger_code);
            $rmap  = $map;
            if ($old_r !== '' && $old_r !== $codes[$ci]) {
                $rmap[$old_r] = $codes[$ci];
            }
            $wpdb->update($lt, [
                'local_ledger_code'  => $codes[$ci],
                'local_ledger_title' => self::swap_codes((string) $row->local_ledger_title, $rmap),
            ], ['local_ledger_id' => (int) $row->local_ledger_id]);
            $ci++;
        }

        // 4) Phiếu xuất (PX...): GIỮ mã xuất nội bộ, chỉ đổi tham chiếu mã bán trong tiêu đề.
        if (!empty($map)) {
            $parents = [$sale_ledger_id];
            if ($z_id > 0) {
                $parents[] = $z_id;
            }
            $in = implode(',', array_fill(0, count($parents), '%d'));
            $args = array_merge($parents, [$type_sale]);
            $exs = $wpdb->get_results($wpdb->prepare(
                "SELECT local_ledger_id, local_ledger_title FROM `{$lt}`
                   WHERE local_ledger_parent_id IN ($in) AND local_ledger_type=%d",
                ...$args
            ));
            foreach ((array) $exs as $ex) {
                $new_title = self::swap_codes((string) $ex->local_ledger_title, $map);
                if ($new_title !== (string) $ex->local_ledger_title) {
                    $wpdb->update($lt, ['local_ledger_title' => $new_title], ['local_ledger_id' => (int) $ex->local_ledger_id]);
                }
            }
        }
    }

    /** Thay các mã cũ -> mới trong 1 chuỗi (tiêu đề). Mã dài thay trước để tránh khớp chồng. */
    private static function swap_codes(string $text, array $map): string
    {
        $pairs = [];
        foreach ($map as $old => $new) {
            $old = (string) $old;
            if ($old !== '' && $old !== (string) $new) {
                $pairs[$old] = (string) $new;
            }
        }
        if (empty($pairs)) {
            return $text;
        }
        uksort($pairs, static function ($a, $b) {
            return strlen((string) $b) - strlen((string) $a);
        });
        return str_replace(array_keys($pairs), array_values($pairs), $text);
    }

    /* ------------------------------------------------------------------ ajax */

    public static function ajax_push()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');
        @set_time_limit(0);
        $order_id = (int) ($_POST['order_id'] ?? 0);
        if ($order_id <= 0) {
            wp_send_json_error(['message' => 'Thiếu order_id.']);
        }
        $r = self::push_order($order_id);
        if (empty($r['ok'])) {
            wp_send_json_error(['message' => $r['error'] ?? 'Đẩy hóa đơn HTsoft thất bại.',
                'so_phieu' => $r['so_phieu'] ?? '']);
        }
        wp_send_json_success($r);
    }
}

TGS_POS_HTsoft_Invoice_Push::init();
