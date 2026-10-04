<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TGS_POS_Global_Products')) {
    $pos_global_products_file = dirname(__DIR__) . '/class-tgs-pos-global-products.php';
    if (file_exists($pos_global_products_file)) {
        require_once $pos_global_products_file;
    }
}

class TGS_POS_Ajax_HTSoft
{
    public static function register()
    {
        add_action('wp_ajax_tgs_pos_htsoft_map_skus', [self::class, 'map_skus']);
        add_action('wp_ajax_tgs_pos_get_converter_configs', [self::class, 'get_converter_configs']);
        // Trang "Nguồn dữ liệu module": 2 công tắc cho các lượt HỎI HTsoft ngay tại quầy.
        add_action('tgs_register_data_sources', [self::class, 'register_data_sources']);
        add_action('wp_ajax_tgs_pos_htsoft_catalog_warm', [self::class, 'htsoft_catalog_warm']);
        add_action('wp_ajax_tgs_pos_htsoft_transfers_poll', [self::class, 'htsoft_transfers_poll']);
        add_action('wp_ajax_tgs_pos_htsoft_transfer_approve', [self::class, 'htsoft_transfer_approve']);
    }

    /**
     * DUYỆT 1 phiếu chuyển kho NHẬP về shop mình → GHI vào HTsoft (cộng tồn kho nhập).
     * $_POST: pckid (guid phiếu). GHI chỉ khi shop BẬT đẩy + phiếu đúng SRNHAPID của CN.
     * Không lộ chi tiết SQL khi lỗi (thông điệp đã được connector làm sạch).
     */
    public static function htsoft_transfer_approve()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');
        if (!is_user_logged_in() || !current_user_can('read')) {
            wp_send_json_error(['message' => 'Không có quyền duyệt phiếu.']);
        }
        $pckid = isset($_POST['pckid']) ? sanitize_text_field(wp_unslash($_POST['pckid'])) : '';
        if ($pckid === '') {
            wp_send_json_error(['message' => 'Thiếu mã phiếu chuyển kho.']);
        }

        if (!class_exists('TGS_POS_HTsoft_Invoice_Push')
            || !method_exists('TGS_POS_HTsoft_Invoice_Push', 'htsoft_transfer_approve')) {
            wp_send_json_error(['message' => 'Chức năng duyệt phiếu chưa sẵn sàng.']);
        }

        $res = TGS_POS_HTsoft_Invoice_Push::htsoft_transfer_approve($pckid);
        if ($res === null) {
            // Tắt đẩy / thiếu connector / thiếu chi nhánh → không ghi HTsoft.
            wp_send_json_error(['message' => 'Shop chưa bật đẩy HTsoft nên không duyệt được phiếu.']);
        }
        if (empty($res['ok'])) {
            wp_send_json_error(['message' => (string) ($res['error'] ?? 'Duyệt phiếu không thành công.')]);
        }
        wp_send_json_success([
            'pckcode' => (string) ($res['pckcode'] ?? ''),
            'already' => !empty($res['already']),
            'lines'   => (int) ($res['lines'] ?? 0),
            'message' => !empty($res['already']) ? 'Phiếu đã được duyệt trước đó.' : 'Đã duyệt phiếu và cộng tồn kho.',
        ]);
    }

    /**
     * POLL phiếu chuyển kho nội bộ liên quan chi nhánh của shop (chỉ ĐỌC HTsoft).
     * $_POST: since (mốc UPDATEDDATE lần trước, chuỗi 121), days (mặc định 7).
     * Trả transfers + last (mốc mới = max UPDATEDDATE) để lần sau poll tiếp.
     */
    public static function htsoft_transfers_poll()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Chưa đăng nhập.']);
        }
        $since = isset($_POST['since']) ? sanitize_text_field(wp_unslash($_POST['since'])) : '';
        $days  = isset($_POST['days']) ? max(1, min(90, (int) $_POST['days'])) : 7;

        if (!class_exists('TGS_POS_HTsoft_Invoice_Push')
            || !method_exists('TGS_POS_HTsoft_Invoice_Push', 'htsoft_transfers_poll')) {
            wp_send_json_success(['transfers' => [], 'source' => 'local', 'last' => $since, 'count' => 0]);
        }

        $rows = TGS_POS_HTsoft_Invoice_Push::htsoft_transfers_poll($since !== '' ? $since : null, $days);
        if (!is_array($rows)) {
            // tắt/thiếu connector/lỗi → không có gì mới, giữ mốc cũ
            wp_send_json_success(['transfers' => [], 'source' => 'local', 'last' => $since, 'count' => 0]);
        }

        $last = $since;
        foreach ($rows as $r) {
            $u = (string) ($r['UPDATEDDATE'] ?? '');
            if ($u !== '' && $u > $last) { $last = $u; }
        }
        wp_send_json_success([
            'transfers' => $rows,
            'source'    => 'htsoft',
            'last'      => $last,      // BTsoft lưu lại, gửi làm `since` lần poll sau
            'count'     => count($rows),
        ]);
    }

    /**
     * GĐ3 — Nạp catalog từ HTsoft cho các mã CÓ GIAO DỊCH ở shop này (local_ledger_item),
     * để cache client lúc vào POS: tên + giá (ĐVT bán) + thuế lấy từ HTsoft (chuẩn gốc),
     * đồng thời GHI NGƯỢC tên/thuế về bảng sản phẩm global. LỖI HTsoft / tắt đẩy → fallback local.
     * Chạy NGẦM sau khi trang đã hiện (không chặn load) + client tự throttle theo thời gian.
     */
    public static function htsoft_catalog_warm()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Chưa đăng nhập.']);
        }

        global $wpdb;
        $tbl = $wpdb->prefix . 'local_ledger_item';
        if (!TGS_POS_Cache::table_exists($tbl)) {
            wp_send_json_success(['items' => (object) [], 'source' => 'local', 'count' => 0]);
        }

        // Làm ấm mọi mã đã từng có giao dịch. Trạng thái duyệt và xóa mềm chỉ
        // ảnh hưởng phép tính tồn, không được làm sản phẩm biến mất khỏi tìm kiếm.
        $limit = (int) apply_filters('tgs_pos_htsoft_catalog_warm_limit', 3000);
        $skus = $wpdb->get_col(
            "SELECT DISTINCT local_product_sku FROM `{$tbl}`
             WHERE local_product_sku IS NOT NULL AND local_product_sku <> ''
             LIMIT " . $limit
        );
        $skus = array_values(array_filter(array_map('strval', (array) $skus)));
        if (empty($skus)) {
            wp_send_json_success(['items' => (object) [], 'source' => 'local', 'count' => 0]);
        }

        // Giá + ĐVT bán LOCAL (luôn có) — nền tảng fallback + biết ĐVT bán để lấy giá HTsoft.
        $pricing = class_exists('TGS_POS_Price_List')
            ? TGS_POS_Price_List::pricing_for_skus($skus)
            : [];

        // HTsoft: tên/thuế (metaByCodes) + giá (priceByKho) + TỒN (stock_via_registry) theo LÔ
        // (IN của SQL Server ≤ ~2100 tham số). Cache sẵn tồn để lúc tìm kiếm số đầu đã chuẩn HTsoft.
        $meta   = [];
        $htp    = [];
        $stock  = [];
        $source = 'local';
        if (class_exists('TGS_POS_HTsoft_Invoice_Push')) {
            $ok_meta = true;
            foreach (array_chunk($skus, 400) as $chunk) {
                $m = TGS_POS_HTsoft_Invoice_Push::htsoft_meta($chunk);
                if (!is_array($m)) { $ok_meta = false; break; } // lỗi/tắt đẩy → dừng, fallback local
                $meta += $m;
                $p = TGS_POS_HTsoft_Invoice_Push::htsoft_prices($chunk);
                if (is_array($p)) { $htp += $p; }
                $s = TGS_POS_HTsoft_Invoice_Push::stock_via_registry($chunk);
                if (is_array($s)) { $stock += $s; }
            }
            if ($ok_meta && $meta) {
                $source = 'htsoft';
                // Ghi ngược tên/thuế về global (converge dần). Theo lô để tránh câu quá to.
                foreach (array_chunk($meta, 500, true) as $mchunk) {
                    self::apply_meta_writeback($mchunk);
                }
            } else {
                $meta = []; // không đủ tin → fallback local hoàn toàn
            }
        }

        $items = [];
        foreach ($skus as $sku) {
            $p         = $pricing[$sku] ?? null;
            $sale_unit = $p['sale_unit'] ?? null;
            $price     = ($p && $p['sale_unit_price'] !== null) ? (float) $p['sale_unit_price'] : null;
            // Giá HTsoft cho ĐVT bán (nếu có) — không có thì giữ giá local.
            if ($sale_unit !== null && isset($htp[$sku][$sale_unit]) && $htp[$sku][$sale_unit] !== null) {
                $price = (float) $htp[$sku][$sale_unit];
            }
            $name = null; $tax = null; $is_kct = null;
            if (isset($meta[$sku])) {
                $name   = (string) $meta[$sku]['name'];
                $tax    = (float) $meta[$sku]['tax'];
                $is_kct = (int) $meta[$sku]['is_kct'];
            }
            $items[$sku] = [
                'name'      => $name,        // null → client giữ tên local
                'sale_unit' => $sale_unit,
                'price'     => $price,       // null → giữ giá local
                'tax'       => $tax,         // null → giữ thuế local
                'is_kct'    => $is_kct,
                'qty'       => array_key_exists($sku, $stock) ? (float) $stock[$sku] : null, // tồn HTsoft (null → giữ local)
            ];
        }

        wp_send_json_success([
            'items'  => $items ?: (object) [],
            'source' => $source,            // 'htsoft' = đã lấy gốc; 'local' = fallback
            'count'  => count($items),
            'ts'     => time(),
        ]);
    }

    public static function get_converter_configs()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Chưa đăng nhập.']);
        }

        $raw = isset($_POST['skus']) ? wp_unslash($_POST['skus']) : '[]';
        $skus = json_decode($raw, true);
        if (!is_array($skus) || empty($skus)) {
            wp_send_json_success(['configs' => (object) []]);
        }

        $skus = array_values(array_unique(array_filter(array_map('sanitize_text_field', $skus))));
        if (empty($skus)) {
            wp_send_json_success(['configs' => (object) []]);
        }

        // Cấu hình ĐVT + giá LẤY THEO BẢNG GIÁ website đang áp dụng.
        // Không có bảng giá / SKU không được khai ⇒ trả rỗng (POS để giá trống),
        // tuyệt đối không mượn giá của bảng sản phẩm global.
        if (!class_exists('TGS_POS_Price_List')) {
            wp_send_json_success(['configs' => (object) []]);
        }

        $raw_configs = TGS_POS_Price_List::configs_for_skus($skus);

        $configs = [];
        foreach ($raw_configs as $sku => $rows) {
            foreach ($rows as $row) {
                $configs[$sku][] = [
                    'unit'            => (string) $row['unit'],
                    'ratio'           => (float) $row['ratio'],
                    'unit_price'      => $row['unit_price'] !== null ? (float) $row['unit_price'] : null,
                    'unit_weight_kg'  => $row['unit_weight_kg'],
                    // ĐVT bán chính — POS chọn sẵn ĐVT này khi thêm vào giỏ
                    'is_default_unit' => (int) $row['is_default_unit'],
                ];
            }
        }

        // BƯỚC CHỐT CUỐI (live=1): giá + TÊN + THUẾ ĐỐI CHIẾU lấy từ HTsoft THẬT.
        // Kế toán sửa ở HTsoft → POS chốt đúng. LỖI HTsoft / tắt đẩy → giữ local.
        $price_source = 'local';
        $meta_source  = 'local';
        $meta_out     = (object) [];
        $live = isset($_POST['live']) && (int) $_POST['live'] === 1;

        // Chọn "BTsoft" ở trang Nguồn dữ liệu module → KHÔNG hỏi HTsoft lúc bấm Thanh toán
        // (HTsoft không tới được thì mỗi lượt hỏi treo ~20 giây, quầy đứng hình).
        if ($live && !self::source_uses_htsoft('checkout_live_check')) {
            $live = false;
        }

        if ($live && class_exists('TGS_POS_HTsoft_Invoice_Push')) {
            // Giá theo kho + fallback công ty. ĐVT nào HTsoft không có giá → giữ local.
            if ($configs && method_exists('TGS_POS_HTsoft_Invoice_Push', 'htsoft_prices')) {
                $htp = TGS_POS_HTsoft_Invoice_Push::htsoft_prices($skus);
                if (is_array($htp)) {
                    $price_source = 'htsoft';
                    foreach ($configs as $sku => &$rows) {
                        if (empty($htp[$sku]) || !is_array($htp[$sku])) {
                            continue;
                        }
                        foreach ($rows as &$row) {
                            $unit = (string) $row['unit'];
                            if (array_key_exists($unit, $htp[$sku])) {
                                $p = $htp[$sku][$unit];
                                $row['unit_price'] = ($p === null) ? null : (float) $p;
                            }
                        }
                        unset($row);
                    }
                    unset($rows);
                }
            }

            // Tên + thuế THẬT: trả về cho POS đối chiếu, đồng thời GHI NGƯỢC bảng sản phẩm
            // global khi lệch (để màn gửi thuế/hoá đơn lấy chuẩn).
            if (method_exists('TGS_POS_HTsoft_Invoice_Push', 'htsoft_meta')) {
                $meta = TGS_POS_HTsoft_Invoice_Push::htsoft_meta($skus);
                if (is_array($meta)) {
                    $meta_source = 'htsoft';
                    $meta_out = self::apply_meta_writeback($meta) ?: (object) [];
                }
            }
        }

        wp_send_json_success([
            'configs'         => $configs ?: (object) [],
            'meta'            => $meta_out,      // [sku => {name, tax, is_kct}] khi live+htsoft
            'price_list_id'   => TGS_POS_Price_List::current_id(),
            'price_list_name' => TGS_POS_Price_List::current_name(),
            'price_source'    => $price_source,  // 'htsoft' = đã đối chiếu giá thật; 'local' = bản mình
            'meta_source'     => $meta_source,
        ]);
    }

    public static function register_data_sources()
    {
        if (!class_exists('TGS_Data_Source')) {
            return;
        }
        TGS_Data_Source::register('checkout_live_check', [
            'group'   => 'POS · Bán hàng',
            'label'   => 'Giá · tên · thuế lấy trực tiếp từ HTsoft (POS: tìm hàng · thanh toán)',
            'task'    => 'BTsoft = dùng giá/tên/thuế đã đồng bộ sẵn, KHÔNG hỏi HTsoft lúc tìm hàng và lúc thanh toán (nhanh). HTsoft → lỗi thì BTsoft = hỏi HTsoft từng lượt, không được thì dùng bản BTsoft.',
            'default' => 'fallback',
            'modes'   => ['local', 'fallback'],
        ]);
        TGS_Data_Source::register('customer_lookup', [
            'group'   => 'POS · Bán hàng',
            'label'   => 'Tìm / thêm khách hàng theo SĐT (POS)',
            'task'    => 'BTsoft = chỉ tìm và lưu khách bên BTsoft. HTsoft → lỗi thì BTsoft = hỏi HTsoft để lấy / cấp Mã KH, không được thì lưu bên BTsoft.',
            'default' => 'fallback',
            'modes'   => ['local', 'fallback'],
        ]);
    }

    /** Module này có đang được cấu hình hỏi HTsoft không (chưa có trang cấu hình → có, như cũ). */
    public static function source_uses_htsoft(string $id): bool
    {
        return !class_exists('TGS_Data_Source') || TGS_Data_Source::mode($id) !== 'local';
    }

    /**
     * Ghi NGƯỢC tên/thuế HTsoft về bảng sản phẩm global khi lệch (HTsoft là gốc), và
     * trả lại meta để POS đối chiếu giỏ. Chỉ UPDATE khi thật sự khác (tránh ghi thừa).
     *
     * @param array $meta [sku => ['name','tax','is_kct']]
     * @return array [sku => ['name','tax','is_kct']]
     */
    public static function apply_meta_writeback(array $meta)
    {
        global $wpdb;
        if (empty($meta)) {
            return [];
        }
        $table = $wpdb->base_prefix . 'global_product_name';
        if (!TGS_POS_Cache::table_exists($table)) {
            return $meta; // không có bảng → chỉ trả meta cho POS
        }
        // Cột is_kct có thể chưa migrate ở shop cũ.
        static $has_kct = null;
        if ($has_kct === null) {
            $has_kct = TGS_POS_Cache::column_exists($table, 'global_product_is_kct');
        }
        // Cờ HÀNG CHÍNH quyết định giá công ty / chi nhánh — HTsoft là gốc, ghi ngược khi lệch.
        static $has_main = null;
        if ($has_main === null) {
            $has_main = TGS_POS_Cache::column_exists($table, 'global_product_is_main');
        }

        $skus = array_keys($meta);
        $ph   = implode(',', array_fill(0, count($skus), '%s'));
        $kct_sel = $has_kct ? ', global_product_is_kct' : ', 0 AS global_product_is_kct';
        $kct_sel .= $has_main ? ', global_product_is_main' : ', 0 AS global_product_is_main';
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT global_product_sku, global_product_name, global_product_tax {$kct_sel}
             FROM `{$table}` WHERE global_product_sku IN ({$ph})
               AND (is_deleted = 0 OR is_deleted IS NULL)",
            ...$skus
        ), ARRAY_A) ?: [];
        $local = [];
        foreach ($rows as $r) {
            $local[(string) $r['global_product_sku']] = $r;
        }

        $now = current_time('mysql');
        $out = [];
        foreach ($meta as $sku => $m) {
            // Cờ ĐÃ ĐỔI do SERVER tính (có cả HTsoft lẫn local) → POS cảnh báo chuẩn,
            // kể cả KCT ↔ 0% (cùng %) mà cảnh báo theo % ở client sẽ bỏ sót.
            $item = [
                'name'        => (string) $m['name'],
                'tax'         => (float) $m['tax'],
                'is_kct'      => (int) $m['is_kct'],
                'name_changed' => false,
                'tax_changed'  => false, // gồm cả đổi is_kct (KCT↔thuế) — 1 cờ "thuế đổi" cho gọn
                'main_changed' => false, // cờ hàng chính đổi → bảng giá áp đổi (công ty ↔ chi nhánh)
            ];
            $loc = $local[$sku] ?? null;
            if ($loc) {
                $upd = [];
                $hName = (string) $m['name'];
                if ($hName !== '' && $hName !== (string) $loc['global_product_name']) {
                    $upd['global_product_name'] = $hName;
                    $item['name_changed'] = true;
                }
                if (abs((float) $m['tax'] - (float) $loc['global_product_tax']) >= 0.001) {
                    $upd['global_product_tax'] = (float) $m['tax'];
                    $item['tax_changed'] = true;
                }
                if ($has_kct && (int) $m['is_kct'] !== (int) $loc['global_product_is_kct']) {
                    $upd['global_product_is_kct'] = (int) $m['is_kct'];
                    $item['tax_changed'] = true; // KCT đổi = thuế đổi (kể cả khi % giống nhau)
                }
                if ($has_main && array_key_exists('is_main', $m)
                    && (int) $m['is_main'] !== (int) $loc['global_product_is_main']) {
                    $upd['global_product_is_main'] = (int) $m['is_main'];
                    $item['main_changed'] = true;
                }
                if ($upd) {
                    $upd['updated_at'] = $now;
                    if ($wpdb->update($table, $upd, ['global_product_sku' => $sku])) {
                        $written = true;
                    }
                }
            }
            $out[$sku] = $item;
        }
        if (!empty($written)) {
            // Tên/thuế/hàng chính HTsoft vừa ghi ngược về bảng SP global → báo tầng cache
            // (tgs_cache: global.product, kéo theo gói giá global.pricing) + bỏ nhớ giá trong request.
            TGS_POS_Cache::table_changed('global_product_name');
            if (class_exists('TGS_POS_Price_List')) {
                TGS_POS_Price_List::flush_cache();
            }
        }
        return $out;
    }

    public static function map_skus()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Chưa đăng nhập.']);
        }

        if (!class_exists('TGS_POS_Global_Products') || !TGS_POS_Global_Products::ensure_source()) {
            wp_send_json_error(['message' => 'Nguồn sản phẩm global chưa sẵn sàng.']);
        }

        $items = self::extract_items_from_request();
        if (empty($items)) {
            wp_send_json_success(['results' => []]);
        }

        $blog_id = get_current_blog_id();
        $results = [];
        foreach ($items as $item) {
            $results[] = self::map_single_item($item, $blog_id);
        }

        wp_send_json_success(['results' => $results]);
    }

    private static function map_single_item(array $item, $blog_id)
    {
        $htsoft_sku = sanitize_text_field(trim((string) ($item['sku'] ?? '')));
        $ai_name = sanitize_text_field(trim((string) ($item['name'] ?? '')));
        $ai_index = (int) ($item['index'] ?? 0);

        $base_result = [
            'ai_index' => $ai_index,
            'ai_name' => $ai_name,
            'htsoft_sku' => $htsoft_sku,
            'mapped_sku' => $htsoft_sku,
            'product_id' => null,
            'product_name' => '',
            'unit' => '',
            'is_tracking' => 0,
            'stock_qty' => 0,
            'thumbnail' => '',
            'found' => false,
            'is_gift_type' => preg_match('/Z$/i', $htsoft_sku) ? 1 : 0,
            'suffix_stripped' => false,
            'ambiguous' => false,
            'candidates' => [],
            'is_fuzzy_warning' => false,
            'confidence' => 0,
            'match_type' => 'none',
            'note' => '',
        ];

        if ($htsoft_sku === '' && $ai_name === '') {
            $base_result['note'] = 'Dòng AI không có SKU/tên hợp lệ.';
            return $base_result;
        }

        if ($htsoft_sku !== '' && preg_match('/B$/i', $htsoft_sku)) {
            $base_sku = preg_replace('/B$/i', '', $htsoft_sku);
            $product = self::find_product_by_sku($base_sku, $blog_id);
            if ($product) {
                $base_result['suffix_stripped'] = true;
                $base_result['match_type'] = 'exact_sku_strip_b';
                $base_result['confidence'] = 1;
                $base_result['note'] = 'Đuôi B đã bỏ: ' . $htsoft_sku . ' -> ' . $base_sku;
                return self::fill_result($base_result, $product);
            }
        }

        $product = $htsoft_sku !== '' ? self::find_product_by_sku($htsoft_sku, $blog_id) : null;
        if (!$product && $ai_name !== '') {
            $product = self::find_product_by_name($ai_name, $blog_id);
        }

        if ($product) {
            $base_result['match_type'] = ((string) ($product['global_product_sku'] ?? '') === $htsoft_sku) ? 'exact_sku' : 'exact_name';
            $base_result['confidence'] = 1;
            return self::fill_result($base_result, $product);
        }

        $fuzzy = self::find_fuzzy_candidates($htsoft_sku, $ai_name, $blog_id, 0.70);
        if (!empty($fuzzy['best']) && empty($fuzzy['ambiguous'])) {
            $best = $fuzzy['best'];
            $base_result['match_type'] = $best['match_type'];
            $base_result['confidence'] = $best['confidence'];
            $base_result['is_fuzzy_warning'] = true;
            $base_result['note'] = sprintf(
                'Khớp gần đúng (%s %.1f%%). Vui lòng kiểm tra lại trước khi fill.',
                $best['match_type'] === 'fuzzy_name' ? 'theo tên' : 'theo SKU',
                $best['confidence'] * 100
            );
            return self::fill_result($base_result, $best['product']);
        }

        if (!empty($fuzzy['ambiguous'])) {
            $base_result['ambiguous'] = true;
            $base_result['is_fuzzy_warning'] = true;
            $base_result['match_type'] = 'ambiguous';
            foreach ($fuzzy['ambiguous'] as $candidate) {
                $payload = self::fill_result([
                    'htsoft_sku' => $htsoft_sku,
                    'mapped_sku' => '',
                    'product_id' => null,
                    'product_name' => '',
                    'unit' => '',
                    'is_tracking' => 0,
                    'stock_qty' => 0,
                    'thumbnail' => '',
                    'found' => false,
                    'is_gift_type' => $base_result['is_gift_type'],
                    'suffix_stripped' => false,
                    'note' => '',
                ], $candidate['product']);

                $base_result['candidates'][] = [
                    'product_id' => $payload['product_id'],
                    'mapped_sku' => $payload['mapped_sku'],
                    'product_name' => $payload['product_name'],
                    'unit' => $payload['unit'],
                    'is_tracking' => $payload['is_tracking'],
                    'stock_qty' => $payload['stock_qty'],
                    'thumbnail' => $payload['thumbnail'],
                    'db_price_after_tax' => $payload['db_price_after_tax'] ?? null,
                    'db_tax_percent' => $payload['db_tax_percent'] ?? null,
                    'confidence' => $candidate['confidence'],
                    'match_type' => $candidate['match_type'],
                ];
            }
            $base_result['note'] = 'Có nhiều kết quả gần đúng. Nhân viên cần chọn đúng sản phẩm.';
            return $base_result;
        }

        $top3 = self::find_top3_fuzzy_candidates($htsoft_sku, $ai_name, $blog_id);
        if (!empty($top3)) {
            $base_result['ambiguous'] = true;
            $base_result['is_fuzzy_warning'] = true;
            $base_result['match_type'] = 'top3_fuzzy';
            foreach ($top3 as $candidate) {
                $payload = self::fill_result([
                    'htsoft_sku' => $htsoft_sku,
                    'mapped_sku' => '',
                    'product_id' => null,
                    'product_name' => '',
                    'unit' => '',
                    'is_tracking' => 0,
                    'stock_qty' => 0,
                    'thumbnail' => '',
                    'found' => false,
                    'is_gift_type' => $base_result['is_gift_type'],
                    'suffix_stripped' => false,
                    'note' => '',
                ], $candidate['product']);

                $base_result['candidates'][] = [
                    'product_id' => $payload['product_id'],
                    'mapped_sku' => $payload['mapped_sku'],
                    'product_name' => $payload['product_name'],
                    'unit' => $payload['unit'],
                    'is_tracking' => $payload['is_tracking'],
                    'stock_qty' => $payload['stock_qty'],
                    'thumbnail' => $payload['thumbnail'],
                    'db_price_after_tax' => $payload['db_price_after_tax'] ?? null,
                    'db_tax_percent' => $payload['db_tax_percent'] ?? null,
                    'confidence' => $candidate['total_score'],
                    'match_type' => 'top3_fuzzy',
                ];
            }
            $base_result['note'] = 'Không có sản phẩm nào match >70%. Hiển thị 3 sản phẩm có điểm fuzzy cao nhất.';
            return $base_result;
        }

        $base_result['note'] = 'Không tìm thấy SKU/tên phù hợp, cần can thiệp thủ công.';
        return $base_result;
    }

    private static function fill_result(array $base, array $product)
    {
        $id = (int) ($product['global_product_name_id'] ?? 0);
        $sku = (string) ($product['global_product_sku'] ?? '');
        $base['product_id'] = $id;
        $base['mapped_sku'] = $sku;
        $base['product_name'] = (string) ($product['global_product_name'] ?? '');
        $base['unit'] = (string) ($product['global_product_unit'] ?? '');
        $base['is_tracking'] = (int) ($product['global_product_is_tracking'] ?? 0);
        $base['thumbnail'] = !empty($product['global_product_thumbnail'])
            ? (string) $product['global_product_thumbnail']
            : TGS_POS_Global_Products::default_image();
        $base['stock_qty'] = TGS_POS_Global_Products::get_current_stock($id, 'id', get_current_blog_id());
        // Giá tham chiếu lấy từ BẢNG GIÁ của website (ĐVT nhỏ nhất), không dùng
        // giá ở bảng sản phẩm global. Chưa khai trong bảng giá ⇒ null (để trống).
        $list_price = ($sku !== '' && class_exists('TGS_POS_Price_List'))
            ? TGS_POS_Price_List::pricing_for_sku($sku)
            : null;
        $base['db_price_after_tax'] = ($list_price && $list_price['has_price'])
            ? (float) $list_price['price']
            : null;
        /*
         * Thuế suất phải lấy theo từng mã hàng — KHÔNG mặc định 8%.
         * Trong bảng sản phẩm global hiện có cả nghìn mã thuế 0%, để 8% cứng là
         * thu dư thuế của khách và kê khai sai.
         */
        $base['db_tax_percent'] = isset($product['global_product_tax'])
            ? (float) $product['global_product_tax']
            : null;
        $base['found'] = true;

        return $base;
    }

    private static function find_product_by_sku($sku, $blog_id)
    {
        $sku = trim((string) $sku);
        return $sku === '' ? null : TGS_POS_Global_Products::get_product($sku, 'sku', $blog_id);
    }

    private static function find_product_by_name($name, $blog_id)
    {
        $name = trim((string) $name);
        return $name === '' ? null : TGS_POS_Global_Products::get_product($name, 'name', $blog_id);
    }

    private static function extract_items_from_request()
    {
        $items = [];

        $items_raw = isset($_POST['items']) ? wp_unslash($_POST['items']) : '';
        if ($items_raw !== '') {
            $decoded = json_decode($items_raw, true);
            if (is_array($decoded)) {
                foreach ($decoded as $idx => $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $sku = sanitize_text_field(trim((string) ($row['sku'] ?? '')));
                    $name = sanitize_text_field(trim((string) ($row['name'] ?? '')));
                    if ($sku === '' && $name === '') {
                        continue;
                    }
                    $items[] = [
                        'index' => isset($row['index']) ? (int) $row['index'] : (int) $idx,
                        'sku' => $sku,
                        'name' => $name,
                    ];
                }
            }
        }

        if (!empty($items)) {
            return $items;
        }

        $skus_raw = isset($_POST['skus']) ? wp_unslash($_POST['skus']) : '[]';
        $skus = json_decode($skus_raw, true);
        if (!is_array($skus)) {
            return [];
        }

        foreach (array_values(array_filter(array_map('sanitize_text_field', $skus))) as $idx => $sku) {
            $items[] = ['index' => $idx, 'sku' => $sku, 'name' => ''];
        }

        return $items;
    }

    private static function find_top3_fuzzy_candidates($htsoft_sku, $ai_name, $blog_id)
    {
        $candidates = self::load_candidate_products($htsoft_sku, $ai_name, $blog_id, 40);
        if (empty($candidates)) {
            return [];
        }

        $ai_name_norm = self::normalize_name($ai_name);
        $ai_sku_norm = self::normalize_sku($htsoft_sku);
        $scored = [];

        foreach ($candidates as $product) {
            $db_name = (string) ($product['global_product_name'] ?? '');
            $db_sku = (string) ($product['global_product_sku'] ?? '');
            $name_score = $ai_name_norm !== '' ? self::similarity_score($ai_name_norm, self::normalize_name($db_name)) : 0;
            $sku_score = $ai_sku_norm !== '' ? self::similarity_score($ai_sku_norm, self::normalize_sku($db_sku)) : 0;
            $scored[] = [
                'product' => $product,
                'name_score' => $name_score,
                'sku_score' => $sku_score,
                'total_score' => $name_score + $sku_score,
            ];
        }

        usort($scored, static function ($a, $b) {
            return (float) $b['total_score'] <=> (float) $a['total_score'];
        });

        return array_slice($scored, 0, 3);
    }

    private static function find_fuzzy_candidates($htsoft_sku, $ai_name, $blog_id, $threshold)
    {
        $candidates = self::load_candidate_products($htsoft_sku, $ai_name, $blog_id, 40);
        if (empty($candidates)) {
            return ['best' => null, 'ambiguous' => []];
        }

        $ai_name_norm = self::normalize_name($ai_name);
        $ai_sku_norm = self::normalize_sku($htsoft_sku);
        $scored = [];

        foreach ($candidates as $product) {
            $db_name = (string) ($product['global_product_name'] ?? '');
            $db_sku = (string) ($product['global_product_sku'] ?? '');
            $name_score = $ai_name_norm !== '' ? self::similarity_score($ai_name_norm, self::normalize_name($db_name)) : 0;
            $sku_score = $ai_sku_norm !== '' ? self::similarity_score($ai_sku_norm, self::normalize_sku($db_sku)) : 0;
            $confidence = max($name_score, $sku_score);
            if ($confidence < 0.70) {
                continue;
            }

            $scored[] = [
                'product' => $product,
                'confidence' => $confidence,
                'match_type' => $name_score >= $sku_score ? 'fuzzy_name' : 'fuzzy_sku',
            ];
        }

        if (empty($scored)) {
            return ['best' => null, 'ambiguous' => []];
        }

        usort($scored, static function ($a, $b) {
            return (float) $b['confidence'] <=> (float) $a['confidence'];
        });

        $best = $scored[0];
        if ($best['confidence'] < $threshold) {
            return ['best' => null, 'ambiguous' => []];
        }

        $ambiguous = [];
        foreach ($scored as $candidate) {
            if ($candidate['confidence'] < $threshold) {
                continue;
            }
            if (($best['confidence'] - $candidate['confidence']) <= 0.03) {
                $ambiguous[] = $candidate;
            }
            if (count($ambiguous) >= 3) {
                break;
            }
        }

        if (count($ambiguous) > 1) {
            return ['best' => null, 'ambiguous' => $ambiguous];
        }

        return ['best' => $best, 'ambiguous' => []];
    }

    private static function load_candidate_products($htsoft_sku, $ai_name, $blog_id, $limit = 40)
    {
        global $wpdb;

        $table = TGS_POS_Global_Products::product_table();
        if (!TGS_POS_Global_Products::table_exists($table)) {
            return [];
        }

        $where_parts = [];
        $where_params = [];
        $rank_parts = [];
        $rank_params = [];

        $sku_norm = self::normalize_sku($htsoft_sku);
        if ($sku_norm !== '') {
            $prefix = substr($sku_norm, 0, min(strlen($sku_norm), 5));
            if ($prefix !== '') {
                $prefix_like = $wpdb->esc_like($prefix) . '%';
                $where_parts[] = 'global_product_sku LIKE %s';
                $where_params[] = $prefix_like;
                $rank_parts[] = 'CASE WHEN global_product_sku LIKE %s THEN 3 ELSE 0 END';
                $rank_params[] = $prefix_like;
            }
        }

        $name_norm = self::normalize_name($ai_name);
        if ($name_norm !== '') {
            foreach (array_slice(self::extract_significant_tokens($name_norm), 0, 5) as $token) {
                $token_like = '%' . $wpdb->esc_like($token) . '%';
                $where_parts[] = 'LOWER(global_product_name) LIKE %s';
                $where_params[] = $token_like;
                $rank_parts[] = 'CASE WHEN LOWER(global_product_name) LIKE %s THEN 1 ELSE 0 END';
                $rank_params[] = $token_like;
            }
        }

        if (empty($where_parts)) {
            return [];
        }

        $rank_sql = !empty($rank_parts) ? implode(' + ', $rank_parts) : '0';
        $sql = "SELECT global_product_name_id, ({$rank_sql}) AS match_rank
                FROM {$table}
                WHERE (" . implode(' OR ', $where_parts) . ")
                  AND (is_deleted = 0 OR is_deleted IS NULL)
                  AND (global_product_parent_sku IS NULL OR global_product_parent_sku = '')
                ORDER BY match_rank DESC, global_product_name_id DESC
                LIMIT " . (int) $limit;

        $rows = $wpdb->get_results($wpdb->prepare($sql, ...array_merge($rank_params, $where_params)), ARRAY_A) ?: [];
        $ids = array_values(array_filter(array_map(static function ($row) {
            return (int) ($row['global_product_name_id'] ?? 0);
        }, $rows)));
        if (empty($ids)) {
            return [];
        }

        $result = TGS_POS_Global_Products::query_products([
            'ids' => $ids,
            'parent_only' => false,
            'per_page' => count($ids),
            'blog_id' => $blog_id,
        ]);

        $map = [];
        foreach ($result['items'] as $product) {
            $map[(int) ($product['global_product_name_id'] ?? 0)] = $product;
        }

        $products = [];
        foreach ($ids as $id) {
            if (isset($map[$id])) {
                $products[] = $map[$id];
            }
        }

        return $products;
    }

    private static function similarity_score($left, $right)
    {
        $left = trim((string) $left);
        $right = trim((string) $right);
        if ($left === '' || $right === '') {
            return 0;
        }
        if ($left === $right) {
            return 1;
        }

        $max_len = max(strlen($left), strlen($right));
        if ($max_len === 0) {
            return 0;
        }

        $lev_ratio = max(0, 1 - (levenshtein($left, $right) / $max_len));
        $left_tokens = self::extract_significant_tokens($left);
        $right_tokens = self::extract_significant_tokens($right);
        $token_score = self::token_overlap_score($left_tokens, $right_tokens);
        $length_gap = abs(strlen($left) - strlen($right));
        $length_score = max(0, 1 - ($length_gap / $max_len));
        $contain_bonus = (strpos($left, $right) !== false || strpos($right, $left) !== false) ? 0.05 : 0;

        return min(1, max(0, (0.50 * $lev_ratio) + (0.30 * $token_score) + (0.20 * $length_score) + $contain_bonus));
    }

    private static function token_overlap_score(array $left_tokens, array $right_tokens)
    {
        if (empty($left_tokens) || empty($right_tokens)) {
            return 0;
        }
        $left_unique = array_values(array_unique($left_tokens));
        $right_unique = array_values(array_unique($right_tokens));
        $union_count = count(array_unique(array_merge($left_unique, $right_unique)));
        return $union_count === 0 ? 0 : count(array_intersect($left_unique, $right_unique)) / $union_count;
    }

    private static function normalize_name($value)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        $value = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
        $value = self::strip_vietnamese_accents($value);
        $value = preg_replace('/[^a-z0-9\s]/u', ' ', $value);
        $value = preg_replace('/\s+/u', ' ', $value);
        return implode(' ', self::extract_significant_tokens(trim($value)));
    }

    private static function normalize_sku($value)
    {
        $value = strtoupper(trim((string) $value));
        $value = preg_replace('/[^A-Z0-9]/', '', $value);
        $value = preg_replace('/(?<=\d)[OD]|[OD](?=\d)/', '0', $value);
        $value = preg_replace('/(?<=\d)[IL]|[IL](?=\d)/', '1', $value);
        return $value;
    }

    private static function extract_significant_tokens($text)
    {
        $text = trim((string) $text);
        if ($text === '') {
            return [];
        }

        $noise = ['chai', 'hop', 'lo', 'lon', 'goi', 'bich', 'thung', 'cay', 'bo', 'vien', 'cai', 'vi', 'ml', 'l', 'g', 'gr', 'kg'];
        $tokens = preg_split('/\s+/u', $text) ?: [];
        $result = [];
        foreach ($tokens as $token) {
            $token = trim((string) $token);
            if ($token === '' || in_array($token, $noise, true)) {
                continue;
            }
            $result[] = $token;
        }
        return $result;
    }

    private static function strip_vietnamese_accents($value)
    {
        $map = [
            'a' => 'áàảãạăắằẳẵặâấầẩẫậ',
            'd' => 'đ',
            'e' => 'éèẻẽẹêếềểễệ',
            'i' => 'íìỉĩị',
            'o' => 'óòỏõọôốồổỗộơớờởỡợ',
            'u' => 'úùủũụưứừửữự',
            'y' => 'ýỳỷỹỵ',
        ];

        foreach ($map as $ascii => $chars) {
            $value = str_replace(preg_split('//u', $chars, -1, PREG_SPLIT_NO_EMPTY), $ascii, $value);
        }

        return $value;
    }
}
