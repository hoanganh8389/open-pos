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

    public static function init()
    {
        add_action('wp_ajax_tgs_pos_push_htsoft_invoice', [__CLASS__, 'ajax_push']);
    }

    public static function ready(): bool
    {
        return class_exists('TGS_HTsoft_Client')
            && class_exists('TGS_HTsoft_Config')
            && class_exists('TGS_HTsoft_Invoice')
            && class_exists('TGS_POS_HTsoft_Sale_Code');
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

        $nvid = class_exists('TGS_Staff_Data')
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

            $consumer_total = round($price * $sl - $ck_pretax + $tax_amt); // tiền khách trả cả dòng
            $dg = round($price * (1 + $tax / 100));                        // giá bán cuối (gồm thuế)
            $ck = max(0.0, round($dg * $sl - $consumer_total));            // CK trên giá gồm thuế

            $lines[] = [
                'mhcode'     => $sku,
                'soluong'    => $sl,                                  // theo ĐƠN VỊ GỐC (nhỏ nhất)
                'giaban'     => $dg,                                  // giá gồm thuế / đơn vị gốc
                'chietkhau'  => $ck,
                'ghi_chu'    => mb_substr((string) ($it['note'] ?? ''), 0, 100), // GHICHU nvarchar(100)
                'unit_name'  => trim((string) ($it['unit_name'] ?? '')),         // ĐVT bán -> UNITID
                'qty_rate'   => (float) ($it['unit_ratio'] ?? 1),                // tỉ lệ quy đổi ĐVT bán -> gốc
                'soluong_ex' => (float) ($it['unit_qty'] ?? 0),                  // SL theo ĐVT bán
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

    /* --------------------------------------------------------------- push */

    /**
     * Đẩy 1 đơn (theo id phiếu bán = order_id) lên HTsoft. Idempotent.
     * Trả ['ok'=>bool, 'so_phieu'=>..., 'so_phieu_z'=>..., 'error'?=>...].
     */
    public static function push_order(int $sale_ledger_id): array
    {
        global $wpdb;
        if (!self::ready()) {
            return ['ok' => false, 'error' => 'Chưa bật cổng HTsoft (tgs_htsoft_connector).'];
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

        $base_payload = [
            'khach'    => ['ma' => $cust['code'], 'ten' => $cust['name'], 'di_dong' => $cust['phone']],
            'nvid'     => $branch['nvid'],
            'branch'   => $branch,
            'ldx_code' => $ldx_code,   // XBA/XBB… -> connector resolve LDXID
            'ca_ten'   => $ca_ten,     // Ca sáng/Ca chiều -> connector resolve CAID
            'kenh_ban' => $kenh_ban,   // Nguồn bán (Gần shop/Website…) -> BANHOADON.BDCODE
            'ngay_hd'  => $ngay_hd,    // ngày bán thật (không dùng now())
            'ghi_chu'  => mb_substr((string) $order->local_ledger_note, 0, 100), // DIENGIAI nvarchar(100)
        ];

        // ── PHIẾU CHÍNH ─────────────────────────────────────────────────────
        $main_code = (string) ($meta['bhdcode'] ?? '');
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
            $r = $svc->createRetail($payload, false, false);
            if (empty($r['ok'])) {
                self::save_meta($sale_ledger_id, ['status' => 'failed', 'error' => (string) ($r['error'] ?? ''),
                    'at' => current_time('mysql')]);
                return ['ok' => false, 'error' => 'Đẩy phiếu chính lỗi: ' . (string) ($r['error'] ?? '')];
            }
            $main_code = (string) $r['so_phieu'];
        }
        $result_meta = ['bhdcode' => $main_code, 'status' => 'ok', 'pushed_at' => current_time('mysql')];
        if (!empty($meta['bhdcode_z'])) {
            $result_meta['bhdcode_z'] = (string) $meta['bhdcode_z'];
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
                            'error' => 'Đẩy bill Z lỗi: ' . (string) ($rz['error'] ?? '')];
                    }
                    $result_meta['bhdcode_z'] = (string) $rz['so_phieu'];
                }
            }
        }

        self::save_meta($sale_ledger_id, $result_meta);
        return ['ok' => true, 'so_phieu' => $main_code, 'so_phieu_z' => (string) ($result_meta['bhdcode_z'] ?? '')];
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
