<?php
/**
 * DỮ LIỆU HTsoft cho POS — CHỈ ĐỌC. (Từ 20/10/2026 KHÔNG còn đẩy gì sang HTsoft: hoá đơn, VAT, DB VAT, phiếu thu, phiếu
 * hoàn, xuất điều chỉnh, chuyển kho, chuyển quỹ đều đã bỏ — chứng từ sang phần mềm kế toán mới qua tgs_accounting_bridge.)
 *
 * Còn lại:
 *  - ĐỌC giá / tên / thuế tra trực tiếp HTsoft tại quầy (htsoft_prices, htsoft_meta; tắt bằng "Nguồn dữ liệu module" →
 *    checkout_live_check = BTsoft) và danh sách lý do xuất (export_reasons).
 *  - Các hàm GOM DỮ LIỆU PHIẾU (khách, dòng hàng, phiếu thu, hình thức thanh toán…) dùng cho nút "Đẩy phiếu BT lên SO (API)"
 *    của plugin tgs_htsoft_api (gọi qua ReflectionMethod — giữ nguyên tên hàm) và on_htsoft_by_facts (phiếu cũ đã lên HTsoft).
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_HTsoft_Data
{
    public static function ready(): bool
    {
        return class_exists('TGS_HTsoft_Client')
            && class_exists('TGS_HTsoft_Config')
            && class_exists('TGS_HTsoft_Invoice')
            && class_exists('TGS_POS_HTsoft_Sale_Code');
    }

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

    private static function type_sale(): int
    {
        return defined('TGS_LEDGER_TYPE_SALE') ? (int) TGS_LEDGER_TYPE_SALE : 2;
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
}
