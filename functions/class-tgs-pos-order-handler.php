<?php

/**
 * TGS POS Order Handler
 * Xử lý tạo đơn hàng POS độc lập, không phụ thuộc tgs_shop_management
 *
 * Logic migrate từ TGS_API_Sales::create_sale()
 *
 * @package tgs_pos
 * @subpackage Functions
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Order_Handler
{
    /*
     * ═══════════════════════════════════════════════════════════════════════
     * TÁCH PHIẾU HÀNG MÃ Z
     * ═══════════════════════════════════════════════════════════════════════
     *
     * Công ty đặt SKU đuôi "Z" cho những mặt hàng KHÔNG được kèm lên hoá đơn
     * thuế (sữa dưới 24 tháng và nhóm hàng bị cấm tặng kèm). Trước đây tất cả
     * nằm chung một phiếu rồi tới bước gửi thuế mới lọc ra — nhân viên vẫn bỏ
     * tick được, và phiếu bán trong sổ vẫn lẫn hai loại hàng.
     *
     * Nay TÁCH NGAY LÚC THANH TOÁN thành hai phiếu bán độc lập:
     *
     *   • Phiếu cha  <mã>   — hàng chính, là phiếu đi lên cơ quan thuế
     *   • Phiếu con  <mã>Z  — toàn hàng mã Z, KHÔNG gửi thuế (xem filter
     *                          `tgs_pos_send_promo_split_to_tax`)
     *
     * Phiếu con là một phiếu bán đầy đủ: local_ledger + meta + items + phiếu
     * xuất riêng, tự duyệt, `local_ledger_parent_id` trỏ về phiếu cha và ghi
     * chú nêu rõ mã phiếu gốc. Nhờ vậy hoàn hàng, tra cứu, in bill đều làm
     * việc trên một phiếu bán bình thường.
     */

    /** Dòng hàng thuộc phiếu tách khi SKU kết thúc bằng chữ Z */
    public static function is_promo_split_sku($sku)
    {
        $sku = strtoupper(trim((string) $sku));
        $is_promo = $sku !== '' && substr($sku, -1) === 'Z';

        /* Site nào có quy ước khác thì đổi ở đây, không phải sửa luồng bán */
        return (bool) apply_filters('tgs_pos_is_promo_split_sku', $is_promo, $sku);
    }

    /** Hậu tố mã phiếu tách — giữ nguyên cách phần mềm cũ đặt tên */
    public static function promo_split_code_suffix()
    {
        return (string) apply_filters('tgs_pos_promo_split_code_suffix', 'Z');
    }

    /**
     * Chia payload dòng hàng thành hai phiếu (bill chính + bill Z).
     *
     * Dòng vào nhóm PROMO (bill Z) khi một trong hai:
     *   • SKU đuôi Z — luật cũ.
     *   • QUÀ 0đ của sữa dưới 24 tháng — luật thuế không cho khuyến mãi nhóm
     *     này nên quà phải nằm ở phiếu tách riêng, KHÔNG kèm lên hoá đơn thuế.
     *     Trước đây để ở bill chính rồi "gạch ngang" ở màn gửi thuế; nay tách
     *     thẳng sang bill Z ngay lúc chốt đơn (giống hệt mã Z).
     *
     * @param array $products_data
     * @param array $under24_ctx  Kết quả under24_gift_context(); rỗng = bỏ qua luật quà sữa <24m.
     * @return array ['main' => array, 'promo' => array]
     */
    private static function split_products_by_promo_sku(array $products_data, array $under24_ctx = [])
    {
        $main = [];
        $promo = [];

        foreach ($products_data as $product) {
            if (!is_array($product)) {
                continue;
            }

            if (self::is_promo_split_sku($product['sku'] ?? '')) {
                $promo[] = $product;
                continue;
            }

            if (self::line_is_under24_danger_gift($product, $under24_ctx)) {
                // Ghim cờ để phiếu xuất của bill Z và màn review gắn đúng nhãn
                // "QUÀ SỮA <24TH" cho dòng này, kể cả khi mã của chính nó không
                // thuộc danh mục sữa <24m (bị flag qua hàng chính của đơn).
                $product['is_under24_promo_danger'] = 1;
                $promo[] = $product;
                continue;
            }

            $main[] = $product;
        }

        return ['main' => $main, 'promo' => $promo];
    }

    /**
     * Ngữ cảnh "sữa dưới 24 tháng" dùng khi tách phiếu.
     *
     *   lookup                 => [sku => true] các mã thuộc danh mục sữa < 24 tháng
     *   under24_product_lookup => [product_id => true] các hàng chính dưới 24 tháng
     *
     * Cùng nguồn dữ liệu với create_export_ledger() (cột
     * local_ledger_item_is_under24_promo_danger).
     */
    private static function under24_gift_context(array $products_data)
    {
        $lookup = [];
        if (class_exists('TGS_POS_Global_Products')
            && method_exists('TGS_POS_Global_Products', 'find_under24_skus')) {
            $all_skus = [];
            foreach ($products_data as $product) {
                if (!is_array($product)) {
                    continue;
                }
                $sku = trim((string) ($product['sku'] ?? ''));
                if ($sku !== '') {
                    $all_skus[] = $sku;
                }
            }

            $lookup = TGS_POS_Global_Products::find_under24_skus($all_skus);
        }

        $under24_product_lookup = [];
        foreach ($products_data as $product) {
            if (!is_array($product) || !empty($product['is_gift'])) {
                continue;
            }

            $sku = trim((string) ($product['sku'] ?? ''));
            $product_id = intval($product['tgs_product_id'] ?? $product['product_id'] ?? 0);
            if ($product_id > 0 && $sku !== '' && isset($lookup[$sku])) {
                $under24_product_lookup[$product_id] = true;
            }
        }

        return [
            'lookup' => $lookup,
            'under24_product_lookup' => $under24_product_lookup,
        ];
    }

    /**
     * Dòng này có phải QUÀ 0đ bị luật sữa dưới 24 tháng loại khỏi hoá đơn thuế
     * không — tức phải chuyển sang bill Z.
     *
     * Khớp đúng điều kiện đặt cột local_ledger_item_is_under24_promo_danger ở
     * create_export_ledger(): chỉ quà line có parent đã xác định là hàng chính
     * dưới 24 tháng mới được tách. Quà cấp bill không bao giờ bị suy diễn theo
     * việc trong đơn có một hàng dưới 24 tháng.
     */
    private static function line_is_under24_danger_gift(array $product, array $under24_ctx)
    {
        if (empty($product['is_gift'])) {
            return false;
        }

        // Chỉ tách dòng 0đ — y như luật mã Z. Quà có thu tiền (bất thường) giữ
        // nguyên trên bill chính, vẫn bị loại khỏi hoá đơn thuế bằng cờ.
        if (floatval($product['price'] ?? 0) > 0) {
            return false;
        }

        $gift_scope = strtolower(trim((string) ($product['gift_scope'] ?? $product['giftScope'] ?? '')));
        $parent_resolution = strtolower(trim((string) (
            $product['gift_parent_resolution'] ?? $product['parentResolution'] ?? ''
        )));

        // Quà chờ kế toán duyệt / quà theo giá trị đơn: không có parent line.
        if ($gift_scope === 'order') {
            return false;
        }

        $lookup = isset($under24_ctx['lookup']) && is_array($under24_ctx['lookup'])
            ? $under24_ctx['lookup']
            : [];
        $under24_product_lookup = isset($under24_ctx['under24_product_lookup'])
            && is_array($under24_ctx['under24_product_lookup'])
            ? $under24_ctx['under24_product_lookup']
            : [];

        $parent_sku = trim((string) (
            $product['gift_parent_sku'] ?? $product['parentSku'] ?? $product['buySku'] ?? $product['buy_sku'] ?? ''
        ));
        $parent_product_id = intval(
            $product['gift_parent_product_id'] ?? $product['parentProductId'] ?? $product['buy_product_id'] ?? 0
        );
        $resolved_parent = in_array($parent_resolution, [
            'source_cart_key',
            'parent_product_id',
            'buy_sku',
        ], true);

        // Với payload cũ, chưa có resolution nhưng đã có cart key/parent ID thì
        // vẫn có thể xác định parent chắc chắn.
        if ($parent_resolution === '' && (
            !empty($product['gift_parent_cart_key']) || $parent_product_id > 0
        )) {
            $resolved_parent = true;
        }

        if ($gift_scope === 'line' && $resolved_parent) {
            return ($parent_sku !== '' && isset($lookup[$parent_sku]))
                || ($parent_product_id > 0 && isset($under24_product_lookup[$parent_product_id]));
        }

        // Dữ liệu cũ không có contract: chỉ giữ fallback theo chính SKU quà,
        // không dùng cờ hàng dưới 24 tháng của toàn đơn.
        if ($gift_scope === '' || $gift_scope === 'legacy') {
            $is_manual_gift_pending = !empty($product['is_manual_gift_pending']);
            $sku = trim((string) ($product['sku'] ?? ''));
            return !$is_manual_gift_pending && $sku !== '' && isset($lookup[$sku]);
        }

        return false;
    }

    /**
     * Tiền của một nhóm dòng hàng — cùng quy tắc với cổng tính tổng ở
     * TGS_POS_Ajax_Order: qua TGS_POS_Money và LÀM TRÒN TỪNG DÒNG rồi mới cộng.
     *
     * Dùng để trừ ra khỏi tổng đơn: hai phiếu tách cộng lại luôn bằng đúng số
     * khách đã trả, không đẻ thêm chênh lệch nào.
     */
    private static function sum_products_amount(array $products_data)
    {
        if (!class_exists('TGS_POS_Money')) {
            return 0.0;
        }

        $total = 0.0;
        foreach ($products_data as $product) {
            if (!is_array($product) || !empty($product['is_gift'])) {
                continue;
            }

            $quantity = floatval($product['quantity'] ?? 0);
            $price = max(0.0, floatval($product['price'] ?? 0));
            if ($quantity <= 0) {
                continue;
            }

            $discount = min(
                max(0.0, floatval($product['discount_amount'] ?? 0)),
                $price * $quantity
            );
            $tax_percent = max(0.0, min(100.0, floatval($product['tax_percent'] ?? 0)));
            $line = TGS_POS_Money::line($quantity, $price, $discount, $tax_percent);
            $tax_amount = array_key_exists('tax_amount', $product)
                ? max(0.0, floatval($product['tax_amount']))
                : $line['thue'];

            $total += TGS_POS_Money::lam_tron_dong($line['tien_hang_sau_ck'] + $tax_amount);
        }

        return $total;
    }

    /**
     * Tạo đơn hàng POS
     *
     * @param array $args Các tham số đơn hàng
     * @return array|WP_Error
     */
    /**
     * ═══════════════════════════════════════════════════════════════════════
     * CHỐT TỒN LẦN CUỐI + KHOÁ THEO SHOP (chặn xuất âm)
     * ═══════════════════════════════════════════════════════════════════════
     *
     * Bước kiểm tồn ở trình duyệt chỉ là báo sớm: nó chạy TRƯỚC khi chọn quà
     * khuyến mãi, và không biết tab/máy khác vừa bán cùng mã. Vụ Phố Lu: bán 8
     * vỉ (32 hộp) + tặng 2 hộp CÙNG MÃ 211132001 — mỗi dòng tự so với tồn thì
     * đều "đủ", cộng lại mới vượt → xuất âm, HTsoft chặn.
     *
     * Ở đây: GET_LOCK theo shop (đơn thứ 2 cùng lúc phải chờ đơn 1 ghi xong) →
     * CỘNG DỒN số lượng (đơn vị nhỏ nhất, đúng số sẽ trừ vào local_ledger_item)
     * theo MÃ HÀNG của MỌI dòng (bán + quà) → so với tồn BTsoft
     * (TGS_POS_Realtime_Inventory, công thức ledger chuẩn) → thiếu thì CHẶN, báo
     * rõ từng mã. Nhả khoá sau khi COMMIT/ROLLBACK xong.
     *
     * Lối thoát khẩn cấp: filter 'tgs_pos_enforce_stock_on_create' trả false.
     */
    /**
     * TỔNG TIỀN TỐI THIỂU của PHIẾU BÁN (không tính bill Z — bill Z là phiếu con 0đ tạo riêng).
     * Đơn 0đ / vài trăm đồng lên thuế rất rắc rối → không cho ra đơn dưới mức này. 0 = tắt.
     */
    public static function min_sale_total()
    {
        return max(0, (int) apply_filters('tgs_pos_min_sale_total', 1000));
    }

    public static function create_order($args)
    {
        global $wpdb;
        $min_total = self::min_sale_total();
        if ($min_total > 0 && round((float) ($args['total'] ?? 0)) < $min_total) {
            return new WP_Error(
                'sale_total_too_low',
                'Không ra được đơn: tổng thanh toán phải từ ' . number_format($min_total, 0, ',', '.') . 'đ trở lên. '
                . 'Đơn chỉ có hàng tặng / hàng 0đ thì thêm ít nhất một món có tiền (vd kẹo cao su) rồi thanh toán lại.'
            );
        }
        if (!apply_filters('tgs_pos_enforce_stock_on_create', true, $args)) {
            return self::create_order_unlocked($args);
        }
        $lock = 'tgs_pos_stock_' . get_current_blog_id();
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 15)', $lock)) !== 1) {
            return new WP_Error('stock_lock_busy', 'Máy khác đang chốt đơn cùng lúc — bấm thanh toán lại sau vài giây.');
        }
        try {
            $short = self::stock_shortages((array) ($args['products_data'] ?? []));
            if (!empty($short)) {
                $parts = array_map(static function ($s) {
                    return $s['sku'] . ' (' . $s['name'] . '): cần ' . self::fmt_qty($s['need']) . ', tồn còn ' . self::fmt_qty($s['stock']);
                }, $short);
                return new WP_Error(
                    'insufficient_stock',
                    'Không đủ tồn — ' . implode('; ', $parts) . '. Tồn tính theo đơn vị nhỏ nhất, gồm cả hàng tặng cùng mã. Giảm số lượng / bỏ quà rồi thanh toán lại.',
                    ['shortages' => $short]
                );
            }
            return self::create_order_unlocked($args);
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    private static function fmt_qty($n)
    {
        $n = (float) $n;
        return (abs($n - round($n)) < 0.0005) ? number_format($n, 0, ',', '.') : rtrim(rtrim(number_format($n, 3, ',', '.'), '0'), ',');
    }

    /**
     * Mã hàng thiếu tồn khi cộng dồn mọi dòng của đơn. [] = đủ.
     * @return array<int, array{sku:string,name:string,need:float,stock:float}>
     */
    public static function stock_shortages(array $products_data)
    {
        global $wpdb;
        if (!class_exists('TGS_POS_Realtime_Inventory') || !method_exists('TGS_POS_Realtime_Inventory', 'get_inventory_for_skus')) {
            return [];
        }
        $need = [];
        $ids_without_sku = [];
        foreach ($products_data as $i => $p) {
            if (!is_array($p)) {
                continue;
            }
            $qty = (float) ($p['quantity'] ?? 0);
            if ($qty <= 0) {
                continue;
            }
            $sku = trim((string) ($p['sku'] ?? ''));
            if ($sku === '') {
                $pid = (int) ($p['tgs_product_id'] ?? $p['product_id'] ?? 0);
                if ($pid > 0) {
                    $ids_without_sku[$pid] = ($ids_without_sku[$pid] ?? 0) + $qty;
                }
                continue;
            }
            $need[$sku] = ($need[$sku] ?? 0) + $qty;
        }
        if ($ids_without_sku) {
            $g = $wpdb->base_prefix . 'global_product_name';
            $ph = implode(',', array_fill(0, count($ids_without_sku), '%d'));
            foreach ((array) $wpdb->get_results($wpdb->prepare(
                "SELECT global_product_name_id AS id, global_product_sku AS sku FROM {$g} WHERE global_product_name_id IN ($ph)",
                array_keys($ids_without_sku)
            ), ARRAY_A) as $r) {
                $s = trim((string) $r['sku']);
                if ($s !== '') {
                    $need[$s] = ($need[$s] ?? 0) + $ids_without_sku[(int) $r['id']];
                }
            }
        }
        if (!$need) {
            return [];
        }
        // Tồn BTsoft ĐÚNG công thức màn Báo cáo tồn kho (một nguồn sự thật).
        $sku_list = array_map('strval', array_keys($need));
        if (class_exists('TGS_POS_Stock_Report_Service') && method_exists('TGS_POS_Stock_Report_Service', 'local_qty_for_skus')) {
            $stock_map = TGS_POS_Stock_Report_Service::local_qty_for_skus($sku_list);
        } else {
            $stock_map = [];
            foreach (TGS_POS_Realtime_Inventory::get_inventory_for_skus($sku_list) as $s => $v) {
                $stock_map[(string) $s] = (float) ($v['qty'] ?? 0);
            }
        }
        $out = [];
        foreach ($need as $sku => $qty) {
            $sku = (string) $sku;
            $stock = (float) ($stock_map[$sku] ?? 0);
            if ($qty > $stock + 0.0005) {
                $name = (string) $wpdb->get_var($wpdb->prepare(
                    "SELECT global_product_name FROM {$wpdb->base_prefix}global_product_name WHERE global_product_sku=%s LIMIT 1",
                    $sku
                ));
                $out[] = ['sku' => $sku, 'name' => $name !== '' ? $name : $sku, 'need' => $qty, 'stock' => $stock];
            }
        }
        return $out;
    }

    private static function create_order_unlocked($args)
    {
        global $wpdb;

        /*
         * Chắc chắn bảng phiếu đã có đủ cột trước khi ghi — shop mới hoặc shop
         * chưa mở trang POS lần nào vẫn phải bán được. Sau lần đầu hàm này gần như
         * không tốn gì (biến static + option autoload).
         */
        if (class_exists('TGS_POS_Index_Helper')) {
            TGS_POS_Index_Helper::ensure_ledger_item_columns();
        }

        // Extract args
        $sale_code = sanitize_text_field($args['sale_code'] ?? '');
        $receipt_no = sanitize_text_field($args['receipt_no'] ?? '');
        $order_note = sanitize_textarea_field($args['order_note'] ?? '');
        $customer_id = intval($args['customer_id'] ?? 0);
        $customer_name = sanitize_text_field($args['customer_name'] ?? 'Khách lẻ');
        $customer_phone = self::clean_phone(sanitize_text_field($args['customer_phone'] ?? ''));
        $customer_email = sanitize_email($args['customer_email'] ?? '');
        $customer_address = sanitize_text_field($args['customer_address'] ?? '');
        $customer_tax_code = sanitize_text_field($args['customer_tax_code'] ?? '');
        $tgs_person_id = intval($args['tgs_person_id'] ?? 0);
        $products_data = $args['products_data'] ?? [];
        $total = floatval($args['total'] ?? 0);
        $discount = floatval($args['discount'] ?? 0);
        $applied_promotions = $args['applied_promotions'] ?? [];
        $payment_plan = $args['payment_plan'] ?? [];
        $customer_cash_given = floatval($args['customer_cash_given'] ?? 0);
        $cash_received = floatval($args['cash'] ?? 0);
        $change_amount = floatval($args['change'] ?? 0);
        $customer_cash_change = floatval($args['customer_cash_change'] ?? 0);
        $delivery_method = sanitize_text_field($args['delivery_method'] ?? 'Tại chỗ');
        // Nguồn bán — ghi vào cột JSON local_ledger_advance_meta ở STEP 8c
        $sale_source = class_exists('TGS_POS_Sale_Source')
            ? TGS_POS_Sale_Source::sanitize($args['sale_source'] ?? '')
            : sanitize_text_field((string) ($args['sale_source'] ?? ''));
        // Lý do xuất — ghi vào cột JSON local_ledger_advance_meta ở STEP 8c, cùng lúc với nguồn bán
        $export_reason = class_exists('TGS_POS_Export_Reason')
            ? TGS_POS_Export_Reason::sanitize($args['export_reason'] ?? '')
            : sanitize_text_field((string) ($args['export_reason'] ?? ''));
        $checkout_token = sanitize_text_field($args['checkout_token'] ?? '');
        $source_type = intval($args['source_type'] ?? 1); // 1 = POS
        $employee_id = get_current_user_id();

        if (empty($products_data)) {
            return new WP_Error('empty_products', 'Không có sản phẩm trong đơn hàng');
        }

        /*
         * TÁCH PHIẾU: chia dòng hàng trước khi ghi bất cứ thứ gì.
         *
         * ── LUẬT: MÃ Z + QUÀ SỮA <24TH KHÔNG BAO GIỜ NẰM Ở BILL CHÍNH ───────
         *
         * Có dòng mã Z 0đ là tách, KHÔNG cần biết bill chính còn dòng nào hay
         * không. QUÀ 0đ của sữa dưới 24 tháng (đơn có hàng chính < 24m, hoặc
         * chính món quà là mã < 24m) cũng tách sang bill Z NGAY LÚC CHỐT ĐƠN —
         * trước đây để ở bill chính rồi "gạch ngang" ở màn gửi thuế, nay không
         * làm thế nữa. Xem line_is_under24_danger_gift().
         *
         * Đơn TOÀN mã Z / quà tách (bán bù quà hỏng, đổi quà…) vẫn đẻ ra bill
         * chính RỖNG — cố ý:
         *
         *   • Kế toán mở sổ vẫn thấy một lần bán đầy đủ, không có đơn "mất tích".
         *   • Bill Z luôn có phiếu cha để hoàn hàng, tra cứu, đối chiếu.
         *   • Bên thuế nhìn bill chính thấy 0 dòng thì bỏ qua, không báo lỗi —
         *     xem docs/bill-z-va-hang-tang.md, Luật 3.
         *
         * CHỈ MỘT trường hợp không tách: có dòng mã Z THU TIỀN. Phiếu thu và
         * payment plan đã dựng theo tổng đơn ở bước trước, tách tiền sang phiếu
         * khác là phiếu thu không còn khớp phiếu bán. Hàng mã Z ngoài quầy luôn
         * 0đ nên đây là chuyện bất thường; giữ nguyên một phiếu vẫn đúng tiền,
         * và dòng đó vẫn bị loại khỏi hoá đơn thuế bằng cờ như trước.
         */
        $under24_ctx = self::under24_gift_context($products_data);
        $split_products = self::split_products_by_promo_sku($products_data, $under24_ctx);
        $promo_products = $split_products['promo'];
        $main_products = $split_products['main'];
        $promo_total = self::sum_products_amount($promo_products);
        $should_split = !empty($promo_products) && $promo_total <= 0;

        if (!$should_split) {
            $main_products = $products_data;
            $promo_products = [];
            $promo_total = 0.0;
        }

        // Start transaction
        $wpdb->query('START TRANSACTION');

        try {
            $now = current_time('mysql');

            // STEP 1: Tạo/tìm khách hàng
            $customer_result = self::handle_customer($tgs_person_id, $customer_name, $customer_phone, $customer_email, $customer_address, $customer_tax_code, $employee_id, $source_type);
            if (is_wp_error($customer_result)) {
                throw new Exception($customer_result->get_error_message());
            }
            $customer_id = $customer_result['customer_id'];

            /*
             * ─── CHỐT MÃ PHIẾU BÁN: KHÔNG ĐƯỢC TRÙNG SỔ ────────────────────
             *
             * Nhiều tab POS cùng hiển thị một số phiếu (peek), và mã còn có thể
             * đã bị phần mềm cũ chiếm. Đây là điểm chốt DUY NHẤT tạo phiếu bán:
             * nếu $sale_code đã tồn tại trong local_ledger thì BỎ, xin mã sạch
             * kế tiếp từ bộ đếm dạng mới. $order_reassigned_code_from giữ mã cũ
             * để trả về JS cảnh báo nhân viên.
             */
            $order_reassigned_code_from = null;

            /*
             * BƯỚC CUỐI — chốt số phiếu NGAY TẠI ĐÂY, với mọi hình thức thanh toán
             * (09/10/2026). Mã mang tới chỉ là mã dự kiến đã hiện trên tab / in
             * trong nội dung QR; số thật = số tới lượt lúc đơn ghi vào sổ, nên dãy
             * mã liền mạch và đơn hỏng / QR bỏ ngang không tốn số nào.
             * Xem TGS_POS_Sale_Code::final_sale_code().
             */
            if ($sale_code !== '' && class_exists('TGS_POS_Sale_Code')
                && method_exists('TGS_POS_Sale_Code', 'final_sale_code')) {
                $final_code = strtoupper(trim((string) TGS_POS_Sale_Code::final_sale_code($sale_code)));
                if ($final_code !== '' && $final_code !== strtoupper((string) $sale_code)) {
                    $order_reassigned_code_from = $sale_code;
                    $sale_code = $final_code;
                }
            }

            if ($sale_code !== '' && class_exists('TGS_POS_Sale_Code')) {
                $guard = 0;
                while ($guard++ < 20) {
                    // Chỉ so với PHIẾU BÁN (loại 10) — phiếu thu trùng mã không tính
                    $dup = (int) $wpdb->get_var($wpdb->prepare(
                        "SELECT COUNT(*) FROM {$wpdb->prefix}local_ledger WHERE local_ledger_code = %s AND local_ledger_type = 10",
                        $sale_code
                    ));
                    if ($dup === 0) {
                        break;
                    }
                    $fresh = strtoupper(trim((string) TGS_POS_Sale_Code::generate()));
                    if ($fresh === '' || $fresh === strtoupper((string) $sale_code)) {
                        break;
                    }
                    if ($order_reassigned_code_from === null) {
                        $order_reassigned_code_from = $sale_code;
                    }
                    $sale_code = $fresh;
                }
            }

            // STEP 2: Tạo phiếu bán hàng (SALE_ORDER)
            $sale_ledger_id = self::create_sale_ledger($sale_code, $order_note, $delivery_method, $customer_id, $total, $discount, $applied_promotions, $payment_plan, $source_type, $employee_id, $now, $checkout_token);
            if (!$sale_ledger_id) {
                throw new Exception('Không thể tạo phiếu bán hàng');
            }

            // STEP 3: Tạo phiếu thu (RECEIPT)
            $receipt_ids = self::create_receipts($sale_code, $sale_ledger_id, $customer_id, $total, $payment_plan, $employee_id, $now);
            if (empty($receipt_ids)) {
                throw new Exception('Không thể tạo phiếu thu');
            }

            // STEP 4: Tạo phiếu xuất kho (SALE) + items
            $export_result = self::create_export_ledger($sale_code, $sale_ledger_id, $customer_id, $main_products, $total, $discount, $applied_promotions, $employee_id, $now);
            if (is_wp_error($export_result)) {
                throw new Exception($export_result->get_error_message());
            }
            $export_ledger_id = $export_result['ledger_id'];
            $export_item_ids = $export_result['item_ids'];

            // STEP 5: Cập nhật local_ledger_item_id cho sale và receipts
            $items_json = json_encode($export_item_ids, JSON_UNESCAPED_UNICODE);
            self::update_ledger_items($sale_ledger_id, $receipt_ids, $items_json);

            // STEP 6: Lưu applied_policies vào sale ledger
            if (!empty($applied_promotions)) {
                self::save_applied_promotions($sale_ledger_id, $applied_promotions);
            }

            // STEP 7: Đánh dấu đơn hàng đã đóng
            self::close_sale_order($sale_ledger_id, $employee_id, $now, $customer_cash_given, $delivery_method, $payment_plan, $checkout_token);

            // STEP 8: Auto-approve tất cả phiếu (POS)
            self::auto_approve_pos_order($sale_ledger_id, $export_ledger_id, $receipt_ids, $employee_id, $now);

            // STEP 8b: Chụp lại đúng ba con số màn thu tiền đã hiện cho khách
            self::save_payment_snapshot($sale_ledger_id, [
                'total_amount' => $total,
                'customer_paid' => $customer_cash_given,
                'cash_received' => $cash_received,
                // Ưu tiên số nhân viên chốt; chưa có thì mới dùng số máy tính ra
                'change_amount' => $customer_cash_change > 0 ? $customer_cash_change : $change_amount,
                'payment_plan' => $payment_plan,
                'now' => $now,
            ]);

            /*
             * STEP 8c: Nguồn bán vào cột JSON local_ledger_advance_meta.
             *
             * Cột đó đang chứa nhiều khoá của nhiều luồng (pos_payment,
             * doc_files…) nên phải GỘP, không ghi đè cả cột — xem
             * TGS_POS_Sale_Source::save_to_ledger().
             */
            if (class_exists('TGS_POS_Sale_Source')) {
                TGS_POS_Sale_Source::save_to_ledger($sale_ledger_id, $sale_source);
            }
            if (class_exists('TGS_POS_Export_Reason')) {
                TGS_POS_Export_Reason::save_to_ledger($sale_ledger_id, $export_reason);
            }

            // STEP 9: Phiếu tách hàng mã Z — một phiếu bán đầy đủ, con của phiếu trên
            $promo_split = null;
            if ($should_split) {
                $promo_split = self::create_promo_split_order([
                    'parent_sale_ledger_id' => $sale_ledger_id,
                    'parent_sale_code' => $sale_code,
                    'customer_id' => $customer_id,
                    'products_data' => $promo_products,
                    'total' => $promo_total,
                    'delivery_method' => $delivery_method,
                    // Phiếu tách mã Z là cùng một lần bán — cùng nguồn với phiếu cha
                    'sale_source' => $sale_source,
                    'export_reason' => $export_reason,
                    'source_type' => $source_type,
                    'employee_id' => $employee_id,
                    'now' => $now,
                ]);

                if (is_wp_error($promo_split)) {
                    /*
                     * Tách hụt là phải huỷ cả đơn. Để phiếu cha đi tiếp mà thiếu
                     * dòng hàng mã Z thì kho không trừ, quà đã đưa cho khách mà
                     * sổ không ghi — sai tồn lẫn sai chứng từ.
                     */
                    throw new Exception($promo_split->get_error_message());
                }
            }

            /*
             * ─── HTsoft LÀ GỐC: ĐẨY NGAY, ĐẨY LỖI THÌ GIỮ LOCAL (mã BT) ────────
             *
             * Site BẬT đẩy -> đẩy hoá đơn lên HTsoft NGAY trong transaction này, TRƯỚC COMMIT:
             *   • HTsoft NHẬN  -> push_order reconcile local_ledger_code = mã HTsoft (đè
             *     placeholder BT) NGAY trong txn -> COMMIT: local khớp HTsoft, mã CNTES...
             *   • HTsoft LỖI (hết tồn / kết nối / đổi trả mà hết tồn) -> KHÔNG rollback:
             *     GIỮ đơn ở LOCAL với MÃ BT (y như tắt đẩy), KHÔNG lên HTsoft, đẩy lại sau.
             *     reconcile không chạy nên mã giữ nguyên BT. Cờ 'htsoft_push_pending' để FE
             *     báo nhẹ "đã lưu local, chưa đẩy". Phiếu HOÀN của đổi trả cũng đang là BT và
             *     ĐƯỢC HOÃN đẩy (xem on_return_committed) nên cũng KHÔNG lên HTsoft. => bán +
             *     hoàn đều local BT, HTsoft trống, đẩy lại sau là đủ.
             *
             * Site TẮT đẩy -> BỎ QUA khối này: lưu local (mã BT) như thường.
             */
            $htsoft_push_pending = false; // true = đã lưu local (mã BT) nhưng đẩy HTsoft lỗi
            $htsoft_push_error   = '';
            if (
                !empty($args['htsoft_push_inline'])         // tiền mặt/CK thủ công + đổi trả (tiền chưa bắt điện tử)
                && class_exists('TGS_POS_HTsoft_Invoice_Push')
                && TGS_POS_HTsoft_Invoice_Push::ready()       // thiếu connector -> coi như TẮT đẩy (BT im lặng)
                && TGS_POS_HTsoft_Invoice_Push::push_enabled()
            ) {
                $push = TGS_POS_HTsoft_Invoice_Push::push_order($sale_ledger_id);
                if (!empty($push['so_phieu'])) {
                    // Hoá đơn CHÍNH đã lên HTsoft -> dùng mã HTsoft (đã reconcile) làm mã chuẩn.
                    // Kể cả ok=false (chỉ phần phụ/bill Z lỗi) vẫn giữ đơn — phần phụ đẩy lại sau.
                    $sale_code = (string) $push['so_phieu'];
                } elseif (empty($push['ok'])) {
                    // CHƯA gì lên HTsoft (hết tồn/kết nối) -> GIỮ LOCAL mã BT, đẩy lại sau.
                    $htsoft_push_pending = true;
                    $htsoft_push_error   = (string) ($push['error'] ?? '');
                }
            }

            // Commit transaction
            $wpdb->query('COMMIT');

            // Prepare data for sync hook
            $order_data = [
                'order_id' => $sale_ledger_id,
                'sale_code' => $sale_code,
                'customer_id' => $customer_id,
                'total' => $total,
                'discount' => $discount,
                'source_type' => $source_type,
                'employee_id' => $employee_id,
                'export_ledger_id' => $export_ledger_id,
                'receipt_ids' => $receipt_ids,
                'promo_split' => $promo_split,
            ];

            $metas = [
                'applied_promotions' => $applied_promotions,
                'payment_plan' => $payment_plan,
                'created_at' => $now,
            ];

            /*
             * Sự kiện đồng bộ chỉ bắn MỘT lần cho cả đơn (kèm thông tin phiếu
             * tách trong $order_data). Bắn hai lần là bên nhận tạo hai đơn.
             */
            do_action('tgs_after_order_create', $sale_ledger_id, $order_data, $products_data, $metas);

            /*
             * Sự kiện "bán xong" cho các plugin ngoài (Zalo ZNS, tích điểm…).
             *
             * Luồng bán POS được tách ra khỏi TGS_API_Sales::create_sale()
             * nhưng `tgs_sale_completed` không đi theo, nên đơn bán tại quầy
             * không đẩy được tin nào vào hàng đợi Zalo — chỉ đơn tạo qua REST
             * mới có. Bắn tại đây, sau COMMIT, đúng chỗ luồng cũ vẫn bắn.
             */
            self::fire_sale_completed($sale_ledger_id, [
                'sale_code'        => $sale_code,
                'export_ledger_id' => $export_ledger_id,
                'receipt_ids'      => $receipt_ids,
                'customer_id'      => $customer_id,
                'customer_name'    => $customer_name,
                'customer_phone'   => $customer_phone,
                'customer_email'   => $customer_email,
                'products_data'    => $products_data,
                'total'            => $total,
                'discount'         => $discount,
                'source_type'      => $source_type,
                'employee_id'      => $employee_id,
                'order_note'       => $order_note,
                'now'              => $now,
            ]);

            /*
             * ĐẨY LỖI (site đang bật đẩy) mà đã lưu local (mã BT): ghi chú "chưa đẩy HTsoft"
             * vào các phiếu + bắn Zalo cảnh báo (mã đơn/hoàn ở shop nào, mấy phiếu thu chưa
             * đẩy). Chỉ chạy khi $htsoft_push_pending (site TẮT đẩy -> BT bình thường, không
             * cảnh báo). Best-effort, không làm hỏng đơn đã lưu.
             */
            if ($htsoft_push_pending && class_exists('TGS_POS_HTsoft_Invoice_Push')) {
                TGS_POS_HTsoft_Invoice_Push::warn_local_not_pushed($sale_ledger_id, $htsoft_push_error);
            }

            return [
                'success' => true,
                'order_id' => $sale_ledger_id,
                'sale_code' => $sale_code,
                'code_reassigned' => $order_reassigned_code_from,
                'receipt_ids' => $receipt_ids,
                'export_ledger_id' => $export_ledger_id,
                'promo_split' => $promo_split,
                // Đã lưu local (mã BT) nhưng đẩy HTsoft chưa được (hết tồn/kết nối) -> FE báo nhẹ,
                // KHÔNG chặn; đẩy lại sau. Rỗng/false = đẩy OK hoặc site tắt đẩy.
                'htsoft_push_pending' => $htsoft_push_pending,
                'htsoft_push_error'   => $htsoft_push_error,
            ];

        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('order_creation_failed', $e->getMessage());
        }
    }

    /**
     * Bắn `tgs_sale_completed` — hợp đồng dữ liệu chung cho plugin bên ngoài.
     *
     * Bộ khoá giữ NGUYÊN như TGS_API_Sales::create_sale() bắn ra, để bên nhận
     * (tgs-zalo-notification) không phải biết đơn tới từ POS hay từ REST.
     *
     * Sự kiện này chỉ để thông báo: một listener lỗi thì kệ nó, tuyệt đối
     * không được làm hỏng đơn đã commit.
     *
     * @param array $args sale_code · export_ledger_id · receipt_ids ·
     *                    customer_id · products_data · total · discount ·
     *                    source_type · employee_id · order_note · now
     */
    private static function fire_sale_completed($sale_ledger_id, array $args)
    {
        global $wpdb;

        try {
            $person_table = $wpdb->prefix . 'local_ledger_person';
            $customer = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$person_table} WHERE local_ledger_person_id = %d",
                intval($args['customer_id'] ?? 0)
            ));

            /*
             * SĐT ưu tiên số nhân viên vừa nhập ở màn bán, hồ sơ khách chỉ là
             * số dự phòng — khách cũ tra ra theo tgs_person_id có thể là hồ sơ
             * cũ chưa có SĐT, mà tin ZNS thì phải gửi theo số của lần bán này.
             * KHÔNG có số nào thì bên nhận tự bỏ qua (xem TGS_Zalo_Hooks).
             */
            $person_name  = ($args['customer_name'] ?? '') ?: ($customer->local_ledger_person_name ?? '');
            $person_phone = ($args['customer_phone'] ?? '') ?: ($customer->local_ledger_person_phone ?? '');
            $person_email = ($args['customer_email'] ?? '') ?: ($customer->local_ledger_person_email ?? '');
            $person_address = ($args['customer_address'] ?? '') ?: ($customer->local_ledger_person_address ?? '');
            $person_tax_code = ($args['customer_tax_code'] ?? '') ?: ($customer->local_ledger_person_tax_code ?? '');
            $person_baby_birthdate = (string) ($customer->local_ledger_person_baby_birthdate ?? '');
            $person_note = (string) ($customer->local_ledger_person_note ?? '');
            $customer_code = $customer->local_ledger_person_code ?? '';
            $customer_wp_user_id = intval($customer->user_wp_id ?? 0);

            // Khách đã có tài khoản nhưng chưa gán mã thì lấy user_login làm mã
            if ($customer_code === '' && $customer_wp_user_id > 0) {
                $wp_user = get_user_by('id', $customer_wp_user_id);
                if ($wp_user && !empty($wp_user->user_login)) {
                    $customer_code = $wp_user->user_login;
                }
            }

            /*
             * VẪN CHƯA CÓ MÃ THÌ LẤY SĐT LÀM MÃ — không được để rỗng.
             *
             * Zalo ZNS từ chối NGUYÊN GÓI tin nếu có bất kỳ tham số nào là chuỗi
             * rỗng, báo về đúng một câu "Template data không hợp lệ" chứ không
             * nói tham số nào. Khách vãng lai ở shop phần lớn chưa có mã khách
             * và chưa có tài khoản, nên nhánh này mới là nhánh chạy thường
             * xuyên nhất — cứ để rỗng là cả cửa hàng không gửi được tin nào.
             *
             * Lấy SĐT vì đó là thứ khách tự nhận ra được, hơn là điền "N/A".
             */
            if ($customer_code === '' && $person_phone !== '') {
                $customer_code = preg_replace('/\D+/', '', (string) $person_phone);
            }

            $now = $args['now'] ?? current_time('mysql');
            $shop_name = get_bloginfo('name');
            $shop_address = get_option('tgs_shop_address', $shop_name);
            $order_date_display = wp_date('H:i:s d/m/Y', strtotime($now));
            $sale_code = (string) ($args['sale_code'] ?? '');
            $total_amount = floatval($args['total'] ?? 0);
            $price = intval(round($total_amount));
            $earned_points = max(0, (int) floor($price / 1000));
            $products = is_array($args['products_data'] ?? null) ? $args['products_data'] : [];

            do_action('tgs_sale_completed', [
                'sale_ledger_id'      => $sale_ledger_id,
                'sale_code'           => $sale_code,
                'order_code'          => $sale_code,
                'export_ledger_id'    => $args['export_ledger_id'] ?? 0,
                'receipt_ids'         => $args['receipt_ids'] ?? [],
                'total_items'         => count($products),
                'total_amount'        => $total_amount,
                'price'               => $price,
                'point'               => $earned_points,
                'earned_points'       => $earned_points,
                'total_point'         => 0,
                'total_points'        => 0,
                'person_name'         => $person_name,
                'person_phone'        => $person_phone,
                'person_email'        => $person_email,
                'person_address'      => $person_address,
                'person_tax_code'     => $person_tax_code,
                'person_baby_birthdate' => $person_baby_birthdate,
                'person_note'         => $person_note,
                'customer_id'         => $args['customer_id'] ?? 0,
                'customer_code'       => $customer_code,
                'customer_wp_user_id' => $customer_wp_user_id,
                'employee_id'         => $args['employee_id'] ?? 0,
                'source_type'         => $args['source_type'] ?? 1,
                'source_id'           => 0,
                'blog_id'             => get_current_blog_id(),
                'products'            => $products,
                'discount'            => floatval($args['discount'] ?? 0),
                'order_date'          => $order_date_display,
                'order_date_display'  => $order_date_display,
                'sale_date'           => $order_date_display,
                'shop_name'           => $shop_name,
                'shop_address'        => $shop_address,
                'sale_note'           => $args['order_note'] ?? '',
                'note'                => 'Tích điểm thành công tại cửa hàng ' . $shop_address,
            ]);
        } catch (Exception $e) {
            error_log('[TGS POS] tgs_sale_completed listener lỗi: ' . $e->getMessage());
        }
    }

    /**
     * Chụp lại phần thanh toán của đơn vào `local_ledger_advance_meta` (JSON).
     *
     * ── VÌ SAO PHẢI LƯU ─────────────────────────────────────────────────────
     *
     * Ba con số màn thu tiền hiện cho khách — TỔNG THANH TOÁN, KHÁCH THANH TOÁN,
     * TIỀN TRẢ LẠI KHÁCH — trước đây không lưu ở đâu cả: mở lại bill là dựng
     * ngược từ tổng đơn và cờ hình thức thanh toán. Dựng ngược thì có ngày ra
     * số khác với tờ bill khách đang cầm (giá đổi, khuyến mãi tính lại, làm
     * tròn khác đi…). Lưu nguyên trạng thì in lại bao giờ cũng đúng bản gốc.
     *
     * Dùng cột JSON `local_ledger_advance_meta` chứ không thêm cột mới, và
     * GỘP với dữ liệu sẵn có trong cột đó (doc_files, doc_snapshot… của luồng
     * nhập hàng) để không ghi đè của nhau.
     *
     * @param array $args total_amount · customer_paid · cash_received ·
     *                    change_amount · payment_plan · now
     */
    private static function save_payment_snapshot($sale_ledger_id, array $args)
    {
        global $wpdb;

        $sale_ledger_id = intval($sale_ledger_id);
        if ($sale_ledger_id <= 0) {
            return;
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';

        // Site chưa chạy migration thì bỏ qua, tuyệt đối không làm hỏng đơn
        $has_column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM {$ledger_table} LIKE %s",
            'local_ledger_advance_meta'
        ));
        if (!$has_column) {
            return;
        }

        $payment_plan = is_array($args['payment_plan'] ?? null) ? $args['payment_plan'] : [];
        $total_amount = TGS_POS_Money::lam_tron_dong($args['total_amount'] ?? 0);
        $cash_received = TGS_POS_Money::lam_tron_dong($args['cash_received'] ?? 0);
        $customer_paid = TGS_POS_Money::lam_tron_dong($args['customer_paid'] ?? 0);

        /*
         * "Khách thanh toán" là số khách ĐƯA. Màn thu tiền có thể để trống
         * (bấm "Đúng tiền") — khi đó số đưa chính là số phải thu.
         */
        if ($customer_paid <= 0) {
            $customer_paid = $cash_received > 0 ? $cash_received : $total_amount;
        }

        /*
         * Tiền thối PHẢI bằng đúng "khách đưa − phải thu". Trình duyệt có gửi
         * kèm số của nó, nhưng số đó tính theo tổng bên máy bán; tổng chuẩn là
         * tổng máy chủ dựng lại từ các dòng hàng. Lệch nhau thì tin máy chủ —
         * ba số lưu vào sổ luôn tự cộng trừ khớp, không bao giờ đẻ ra lẻ 1đ.
         */
        /*
         * Tiền trả lại LẤY ĐÚNG SỐ NHÂN VIÊN CHỐT, không suy ra từ hiệu số.
         *
         * Hoá đơn 345.222, khách đưa 346.000, nhân viên không thối gì cả →
         * trả lại = 0 và két thực nhận 346.000. Nếu suy ra hiệu số thì thành
         * "thối 778đ" — sai cả thực tế lẫn sổ quỹ.
         *
         * Chỉ chặn trường hợp vô lý: thối nhiều hơn số khách đưa.
         */
        $change_amount = min(
            TGS_POS_Money::lam_tron_dong($args['change_amount'] ?? 0),
            $customer_paid
        );
        $change_amount = max(0, $change_amount);

        // Tiền thật vào két của đơn này — nguồn cho phiếu thu ở bước sau (mảng B)
        $actual_received = max(0, $customer_paid - $change_amount);

        $snapshot_note = '';
        if ($actual_received < $total_amount) {
            $snapshot_note = sprintf(
                'Thu thiếu %s so với hoá đơn.',
                number_format($total_amount - $actual_received, 0, ',', '.')
            );
        } elseif ($actual_received > $total_amount) {
            /*
             * Ghi rõ khoản thu dôi: đây là tiền công ty thực nhận nhiều hơn hoá
             * đơn (khách không lấy tiền lẻ, hoặc bo thêm). KHÔNG gọi là "làm
             * tròn" — công ty không có chính sách làm tròn hoá đơn, hoá đơn vẫn
             * nguyên số lẻ; chỗ chênh phải nêu đúng tên để còn đối chiếu quỹ.
             */
            $snapshot_note = sprintf(
                'Thu dôi %s so với hoá đơn.',
                number_format($actual_received - $total_amount, 0, ',', '.')
            );
        }

        $snapshot = [
            'total_amount' => $total_amount,
            'customer_paid' => $customer_paid,
            'change_amount' => $change_amount,
            'actual_received' => $actual_received,
            'balance_diff' => $actual_received - $total_amount,
            'payment_method' => sanitize_text_field((string) ($payment_plan['payment_method'] ?? 'cash')),
            'payment_method_label' => sanitize_text_field((string) ($payment_plan['payment_method_label'] ?? '')),
            'is_split_payment' => !empty($payment_plan['is_split_payment']) ? 1 : 0,
            'receipts' => array_values(is_array($payment_plan['initial_receipts'] ?? null) ? $payment_plan['initial_receipts'] : []),
            'pending_receipts' => array_values(is_array($payment_plan['pending_payment_receipts'] ?? null) ? $payment_plan['pending_payment_receipts'] : []),
            'captured_at' => sanitize_text_field((string) ($args['now'] ?? current_time('mysql'))),
        ];

        // Chỉ ghi khi thật sự có lệch, để sau này còn lần ra được nguyên nhân
        if ($snapshot_note !== '') {
            $snapshot['note'] = $snapshot_note;
        }

        $existing_raw = $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_advance_meta FROM {$ledger_table} WHERE local_ledger_id = %d",
            $sale_ledger_id
        ));
        $existing = json_decode((string) $existing_raw, true);
        $existing = is_array($existing) ? $existing : [];
        $existing['pos_payment'] = $snapshot;

        $wpdb->update(
            $ledger_table,
            ['local_ledger_advance_meta' => wp_json_encode($existing, JSON_UNESCAPED_UNICODE)],
            ['local_ledger_id' => $sale_ledger_id]
        );
    }

    /**
     * Tạo PHIẾU TÁCH hàng mã Z — một phiếu bán đầy đủ, con của phiếu chính.
     *
     * Gồm: local_ledger (bán) + local_ledger_meta + local_ledger_item + phiếu
     * xuất riêng, tất cả tự duyệt. KHÔNG tạo phiếu thu khi tổng bằng 0 — sổ quỹ
     * không cần dòng 0đ.
     *
     * Chạy TRONG transaction của create_order(): lỗi thì ném ra ngoài để rollback
     * cả đơn, không bao giờ để tồn tại phiếu cha mà thiếu phiếu con.
     *
     * @return array|WP_Error
     */
    private static function create_promo_split_order(array $args)
    {
        global $wpdb;

        $parent_sale_ledger_id = intval($args['parent_sale_ledger_id'] ?? 0);
        $parent_sale_code = sanitize_text_field($args['parent_sale_code'] ?? '');
        $customer_id = intval($args['customer_id'] ?? 0);
        $products_data = is_array($args['products_data'] ?? null) ? $args['products_data'] : [];
        $total = max(0.0, floatval($args['total'] ?? 0));
        $delivery_method = sanitize_text_field($args['delivery_method'] ?? 'Tại chỗ');
        $source_type = intval($args['source_type'] ?? 1);
        $employee_id = intval($args['employee_id'] ?? 0);
        $now = sanitize_text_field($args['now'] ?? current_time('mysql'));

        if ($parent_sale_ledger_id <= 0 || $parent_sale_code === '' || empty($products_data)) {
            return new WP_Error('promo_split_invalid', 'Thiếu dữ liệu để tạo phiếu tách hàng khuyến mãi');
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';

        /*
         * Mã bill Z = mã phiếu cha + "Z" (26001AA20505 → 26001AA20505Z).
         * Xem TGS_POS_Sale_Code::to_split_code().
         */
        $promo_code = class_exists('TGS_POS_Sale_Code')
            ? TGS_POS_Sale_Code::to_split_code($parent_sale_code)
            : $parent_sale_code . self::promo_split_code_suffix();

        /*
         * Trùng mã bill Z là dữ liệu hỏng, nên chặn ngay thay vì đẻ ra phiếu
         * thứ hai cùng mã.
         */
        $existing = intval($wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_id FROM {$ledger_table} WHERE local_ledger_code = %s AND local_ledger_type = 10 LIMIT 1",
            $promo_code
        )));
        if ($existing > 0) {
            return new WP_Error(
                'promo_split_duplicate',
                'Mã phiếu tách ' . $promo_code . ' đã tồn tại'
            );
        }

        $promo_ledger_id = self::create_sale_ledger(
            $promo_code,
            '',
            $delivery_method,
            $customer_id,
            $total,
            0,
            [],
            [],
            $source_type,
            $employee_id,
            $now,
            '',
            [
                'parent_ledger_id' => $parent_sale_ledger_id,
                // Ghi rõ phiếu gốc ngay trong ghi chú — người xem sổ không phải
                // đi tra parent_id mới biết phiếu này từ đâu ra.
                'note_prefix' => 'Phiếu tách hàng khuyến mãi (mã Z). Phiếu gốc: ' . $parent_sale_code,
                'title' => 'Phiếu bán hàng khuyến mãi ' . $promo_code,
            ]
        );

        if (!$promo_ledger_id) {
            return new WP_Error('promo_split_failed', 'Không thể tạo phiếu tách hàng khuyến mãi');
        }

        /*
         * Đánh dấu hàng tặng cho mọi dòng của phiếu tách. Chỉ làm khi dòng đó
         * thật sự 0đ — không bao giờ tự biến một dòng có tiền thành quà (xem
         * nhánh $should_split ở create_order).
         */
        $promo_products = array_map(static function ($product) {
            if (is_array($product)) {
                $product['is_gift'] = 1;
            }
            return $product;
        }, $products_data);

        $export_result = self::create_export_ledger(
            $promo_code,
            $promo_ledger_id,
            $customer_id,
            $promo_products,
            $total,
            0,
            [],
            $employee_id,
            $now
        );
        if (is_wp_error($export_result)) {
            return $export_result;
        }

        $receipt_ids = [];
        if ($total > 0) {
            $receipt_ids = self::create_receipts(
                $promo_code,
                $promo_ledger_id,
                $customer_id,
                $total,
                [],
                $employee_id,
                $now
            );
        }

        self::update_ledger_items(
            $promo_ledger_id,
            $receipt_ids,
            json_encode($export_result['item_ids'], JSON_UNESCAPED_UNICODE)
        );
        self::close_sale_order($promo_ledger_id, $employee_id, $now, 0, $delivery_method, [], '');
        self::auto_approve_pos_order($promo_ledger_id, $export_result['ledger_id'], $receipt_ids, $employee_id, $now);

        // Phiếu tách mang cùng nguồn bán với phiếu cha: lọc theo nguồn mà phiếu
        // con trống thì cộng ra thiếu hàng đã giao.
        if (class_exists('TGS_POS_Sale_Source')) {
            TGS_POS_Sale_Source::save_to_ledger(
                $promo_ledger_id,
                $args['sale_source'] ?? ''
            );
        }
        if (class_exists('TGS_POS_Export_Reason')) {
            TGS_POS_Export_Reason::save_to_ledger(
                $promo_ledger_id,
                $args['export_reason'] ?? ''
            );
        }

        return [
            'order_id' => $promo_ledger_id,
            'sale_code' => $promo_code,
            'parent_order_id' => $parent_sale_ledger_id,
            'parent_sale_code' => $parent_sale_code,
            'export_ledger_id' => $export_result['ledger_id'],
            'receipt_ids' => $receipt_ids,
            'total' => $total,
            'item_count' => count($export_result['item_ids']),
        ];
    }

    /**
     * Tạo/tìm khách hàng
     */
    /**
     * LÀM SẠCH SĐT: chỉ giữ chữ số ("'0367386350", "0367 386 350", "0367.386.350" → "0367386350");
     * dạng +84 / 84xxxxxxxxx (11 số) → 0xxxxxxxxx. Ký tự lạ lọt vào SĐT làm gửi thuế / tra khách HTsoft lỗi.
     */
    public static function clean_phone($phone)
    {
        $d = preg_replace('/\D+/', '', (string) $phone);
        if (strlen($d) === 11 && strpos($d, '84') === 0) {
            $d = '0' . substr($d, 2);
        }
        return $d;
    }

    private static function handle_customer($tgs_person_id, $name, $phone, $email, $address, $tax_code, $employee_id, $source_type)
    {
        global $wpdb;
        $person_table = $wpdb->prefix . 'local_ledger_person';
        $customer_type = 2; // TGS_PERSON_TYPE_CUSTOMER
        $has_tax_code_column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM `$person_table` LIKE %s",
            'local_ledger_person_tax_code'
        )) === 'local_ledger_person_tax_code';

        $update_existing = static function ($customer) use ($email, $address, $tax_code, $has_tax_code_column, $person_table) {
            global $wpdb;
            $data = ['updated_at' => current_time('mysql')];
            // Hồ sơ khách lỡ lưu SĐT có ký tự lạ → sửa về số sạch (mã KH trùng SĐT bẩn cũng sửa theo).
            $raw_phone = (string) ($customer->local_ledger_person_phone ?? '');
            $clean     = self::clean_phone($raw_phone);
            if ($clean !== '' && $clean !== $raw_phone) {
                $data['local_ledger_person_phone'] = $clean;
                if ((string) ($customer->local_ledger_person_code ?? '') === $raw_phone) {
                    $data['local_ledger_person_code'] = $clean;
                }
            }
            if ($email !== '') {
                $data['local_ledger_person_email'] = $email;
            }
            if ($address !== '') {
                $data['local_ledger_person_address'] = $address;
            }
            if ($has_tax_code_column && $tax_code !== '') {
                $data['local_ledger_person_tax_code'] = $tax_code;
            }
            if (count($data) > 1) {
                $wpdb->update($person_table, $data, [
                    'local_ledger_person_id' => (int) $customer->local_ledger_person_id,
                ]);
            }
            return ['customer_id' => (int) $customer->local_ledger_person_id];
        };

        // Check table exists
        if ($wpdb->get_var("SHOW TABLES LIKE '$person_table'") !== $person_table) {
            return new WP_Error('table_missing', 'Bảng local_ledger_person không tồn tại');
        }

        $customer_id = 0;

        // Tìm khách hàng theo tgs_person_id
        if ($tgs_person_id > 0) {
            $customer = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $person_table
                 WHERE local_ledger_person_id = %d
                   AND local_ledger_person_type = %d
                   AND (is_deleted = 0 OR is_deleted IS NULL)",
                $tgs_person_id,
                $customer_type
            ));

            if ($customer) {
                return $update_existing($customer);
            }
        }

        // Tìm theo phone
        if (!empty($phone)) {
            $customer = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $person_table
                 WHERE (local_ledger_person_phone = %s
                        OR REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(local_ledger_person_phone, CHAR(39), ''), ' ', ''), '.', ''), '-', ''), CHAR(96), '') = %s)
                   AND local_ledger_person_type = %d
                   AND (is_deleted = 0 OR is_deleted IS NULL)
                 ORDER BY (local_ledger_person_phone = %s) DESC, local_ledger_person_id ASC
                 LIMIT 1",
                $phone,
                $phone,
                $customer_type,
                $phone
            ));

            if ($customer) {
                return $update_existing($customer);
            }
        }

        // Guest singleton - khách lẻ không có phone
        if (empty($phone) && (empty($name) || $name === 'Khách lẻ')) {
            $guest = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $person_table
                 WHERE local_ledger_person_code = %s
                   AND local_ledger_person_type = %d
                   AND (is_deleted = 0 OR is_deleted IS NULL)
                 LIMIT 1",
                'CUS-GUEST',
                $customer_type
            ));

            if ($guest) {
                return ['customer_id' => $guest->local_ledger_person_id];
            }

            // Tạo guest singleton
            $now = current_time('mysql');
            $wpdb->insert($person_table, [
                'local_ledger_person_code' => 'CUS-GUEST',
                'local_ledger_person_name' => 'Khách lẻ',
                'local_ledger_person_phone' => '',
                'local_ledger_person_type' => $customer_type,
                'local_ledger_person_status' => 1,
                'user_id' => $employee_id,
                'is_deleted' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return ['customer_id' => $wpdb->insert_id];
        }

        // Tạo khách hàng mới
        $now = current_time('mysql');
        $customer_code = $phone ?: ('CUS-' . str_pad(mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT));

        $customer_data = [
            'local_ledger_person_code' => $customer_code,
            'local_ledger_person_name' => $name,
            'local_ledger_person_phone' => $phone,
            'local_ledger_person_email' => $email,
            'local_ledger_person_address' => $address,
            'local_ledger_person_type' => $customer_type,
            'local_ledger_person_status' => 1,
            'user_id' => $employee_id,
            'is_deleted' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        if ($has_tax_code_column) {
            $customer_data['local_ledger_person_tax_code'] = $tax_code ?: null;
        }
        $wpdb->insert($person_table, $customer_data);

        $customer_id = $wpdb->insert_id;
        if (!$customer_id) {
            return new WP_Error('customer_create_failed', 'Không thể tạo khách hàng');
        }

        return ['customer_id' => $customer_id];
    }

    /**
     * Tạo phiếu bán hàng (local_ledger - type SALE_ORDER)
     */
    private static function create_sale_ledger($sale_code, $order_note, $delivery_method, $customer_id, $total, $discount, $applied_promotions, $payment_plan, $source_type, $employee_id, $now, $checkout_token = '', $options = [])
    {
        global $wpdb;
        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';

        $promo_note = '';
        if (!empty($applied_promotions)) {
            $promo_names = array_map(function ($p) {
                return $p['name'] ?? '';
            }, $applied_promotions);
            $promo_note = ' | KM: ' . implode(', ', array_filter($promo_names));
        }
        $normalized_order_note = trim((string) $order_note);
        $options = is_array($options) ? $options : [];
        $note_prefix = trim((string) ($options['note_prefix'] ?? ''));
        $parent_ledger_id = intval($options['parent_ledger_id'] ?? 0);

        /*
         * local_ledger_note = ĐÚNG chữ NVBH gõ, không bọc "Đơn POS <mã>" /
         * "| Ghi chú:" nữa — mã phiếu đã có ở local_ledger_code, bọc thêm chỉ
         * khiến mọi chỗ hiển thị / sửa phải parse. Rỗng ⇒ để trống.
         *
         * Phiếu tách mã Z vẫn giữ dòng mô tả "Phiếu tách... Phiếu gốc: ..." làm
         * phần đầu (thông tin thật, nhìn sổ là biết), nối ghi chú NVBH sau đó.
         */
        $ledger_note = $normalized_order_note;
        if ($note_prefix !== '') {
            $ledger_note = $normalized_order_note !== ''
                ? $note_prefix . ' | ' . $normalized_order_note
                : $note_prefix;
        }

        // Lấy thông tin khách hàng để tạo person_meta
        $person_table = $wpdb->prefix . 'local_ledger_person';
        $customer = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$person_table} WHERE local_ledger_person_id = %d LIMIT 1",
            $customer_id
        ));

        // Tạo person_meta giống API cũ
        $person_meta = json_encode([
            'source' => $source_type,
            'source_id' => '', // sẽ cập nhật sau nếu có receipt_no
            'name' => $customer->local_ledger_person_name ?? 'Khách lẻ',
            'phone' => $customer->local_ledger_person_phone ?? '',
            'address' => $customer->local_ledger_person_address ?? '',
            'email' => $customer->local_ledger_person_email ?? '',
            'extra' => [],
        ], JSON_UNESCAPED_UNICODE);

        // Tạo SALE meta (theo chuẩn API cũ)
        $payment_plan = is_array($payment_plan) ? $payment_plan : [];
        $initial_receipts = is_array($payment_plan['initial_receipts'] ?? null) ? $payment_plan['initial_receipts'] : [];
        $pending_receipts = is_array($payment_plan['pending_payment_receipts'] ?? null) ? $payment_plan['pending_payment_receipts'] : [];
        $has_pending_receipts = !empty($pending_receipts);
        $payment_method = sanitize_text_field((string) ($payment_plan['payment_method'] ?? 'cash'));
        $payment_method_label = sanitize_text_field((string) ($payment_plan['payment_method_label'] ?? 'Tiền mặt'));

        $sale_meta_data = [
            'is_closed' => true,
            'closed_reason' => 'Đơn POS đã hoàn thành',
            'closed_at' => $now,
            'created_via' => 'pos',
            'delivery_method' => sanitize_text_field($delivery_method ?: 'Tại chỗ'),
            'payment_method' => $payment_method,
            'payment_method_label' => $payment_method_label,
            'payment_receipts' => array_values($initial_receipts),
            'pending_payment_receipts' => array_values($pending_receipts),
            'is_split_payment' => !empty($payment_plan['is_split_payment']) ? 1 : 0,
            'payment_sync_status' => $has_pending_receipts ? 'pending' : 'completed',
        ];
        // BÁN NỢ (Ghi thu sau): đánh dấu để KHÔNG sinh phiếu thu (kể cả khi đẩy HTsoft
        // — payments_of() đọc cờ này để bỏ fallback tiền mặt). Thu tiền sau qua Lịch sử.
        if (!empty($payment_plan['credit_sale'])) {
            $sale_meta_data['credit_sale'] = 1;
        }
        if ($checkout_token !== '') {
            $sale_meta_data['checkout_token'] = $checkout_token;
        }

        $wpdb->insert($meta_table, [
            'local_ledger_meta_value' => json_encode($sale_meta_data, JSON_UNESCAPED_UNICODE),
            'user_id' => $employee_id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $sale_meta_id = $wpdb->insert_id;

        $ledger_row = [
            'local_ledger_code' => $sale_code,
            'local_ledger_title' => trim((string) ($options['title'] ?? '')) !== ''
                ? (string) $options['title']
                : 'Phiếu bán hàng ' . $sale_code . $promo_note,
            'local_ledger_type' => 10, // TGS_LEDGER_TYPE_SALE_ORDER = 10
            'local_ledger_note' => $ledger_note,
            'local_ledger_discount' => $discount,
            'local_ledger_total_amount' => $total,
            'local_ledger_person_id' => $customer_id,
            'local_ledger_source' => $source_type,
            'local_ledger_source_id' => null, // Sẽ cập nhật sau nếu có receipt_no
            'local_ledger_person_meta' => $person_meta,
            'local_ledger_software_source' => json_encode(['pos']), // JSON array format
            'local_ledger_meta_id' => $sale_meta_id,
            'local_ledger_status' => 0, // pending
            'user_id' => $employee_id,
            'is_deleted' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        // Phiếu tách trỏ về phiếu bán gốc — mọi màn hoàn hàng/tra cứu dựa vào đây
        if ($parent_ledger_id > 0) {
            $ledger_row['local_ledger_parent_id'] = $parent_ledger_id;
        }

        $wpdb->insert($ledger_table, $ledger_row);
        $sale_ledger_id = $wpdb->insert_id;

        /*
         * Lưu OK: đẩy bộ đếm số phiếu bán lên số vừa dùng, để tab/lần bán sau
         * gợi ý đúng số kế tiếp. Chỉ phiếu bán thường mới tiêu số của bộ đếm;
         * bill Z dùng lại số cha.
         */
        if ($parent_ledger_id <= 0 && class_exists('TGS_POS_Sale_Code')) {
            $own_seq = TGS_POS_Sale_Code::own_series_seq($sale_code);
            if ($own_seq > 0) {
                TGS_POS_Sale_Code::mark_used($own_seq);
            }
        }

        return $sale_ledger_id;
    }

    /**
     * Tạo phiếu thu (local_ledger - type RECEIPT)
     */
    private static function create_receipts($sale_code, $sale_ledger_id, $customer_id, $total, $payment_plan, $employee_id, $now)
    {
        global $wpdb;
        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';
        $receipt_ids = [];

        $initial_receipts = $payment_plan['initial_receipts'] ?? [];

        if (empty($initial_receipts)) {
            // Tạo phiếu thu mặc định
            $receipt_code = self::generate_ticket_code('PT');
            $receipt_method = 'cash';

            // Tạo RECEIPT meta (theo chuẩn API cũ)
            $receipt_meta_data = [
                'receipt_method' => $receipt_method,
                'sale_code' => $sale_code,
                'payment_method_label' => 'Tiền mặt',
            ];

            $wpdb->insert($meta_table, [
                'local_ledger_meta_value' => json_encode($receipt_meta_data, JSON_UNESCAPED_UNICODE),
                'user_id' => $employee_id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $receipt_meta_id = $wpdb->insert_id;

            $wpdb->insert($ledger_table, [
                'local_ledger_code' => $receipt_code,
                'local_ledger_title' => 'Phiếu thu ' . $receipt_code . ' (Thu tiền từ ' . $sale_code . ')',
                'local_ledger_type' => 7, // TGS_LEDGER_TYPE_RECEIPT = 7
                'local_ledger_note' => 'Phiếu thu mặc định',
                'local_ledger_total_amount' => 0,
                'local_ledger_person_id' => $customer_id,
                'local_ledger_parent_id' => $sale_ledger_id,
                'local_ledger_meta_id' => $receipt_meta_id,
                'local_ledger_status' => 0,
                'user_id' => $employee_id,
                'is_deleted' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $receipt_ids[] = $wpdb->insert_id;
        } else {
            // Tạo phiếu thu từ payment_plan
            foreach ($initial_receipts as $receipt_data) {
                $receipt_amount = floatval($receipt_data['amount'] ?? 0);
                $receipt_method = sanitize_text_field($receipt_data['method'] ?? 'cash');
                $stored_receipt_method = self::map_payment_method($receipt_method);
                $receipt_note = sanitize_text_field($receipt_data['note'] ?? '');
                $receipt_label = sanitize_text_field($receipt_data['label'] ?? '');

                if ($receipt_amount <= 0) {
                    continue;
                }

                // Tạo RECEIPT meta (theo chuẩn API cũ)
                /*
                 * GIỮ CẢ HAI: khoá đã gộp VÀ hình thức gốc.
                 *
                 * receipt_method là khoá đã gộp để mọi báo cáo cũ đọc được
                 * ('voucher' cho cả ba loại voucher, 'bank_transfer' cho mọi
                 * cổng quét mã). Gộp xong thì không tách lại được nữa — mà màn
                 * thống kê lại cần biết trong 64.555đ voucher có bao nhiêu là
                 * voucher 20K, bao nhiêu là 37K.
                 *
                 * Nên ghi thêm hình thức gốc. Phiếu cũ không có khoá này thì
                 * chỗ đọc rơi về receipt_method như trước.
                 */
                $receipt_meta_data = [
                    'receipt_method' => $stored_receipt_method,
                    'receipt_method_source' => $receipt_method,
                    'sale_code' => $sale_code,
                ];
                // Cổng QR động (ttck_up_*) lưu THỐNG NHẤT "QR VTB CT" — không lưu tên cổng ("QR Đi Bidb").
                if (strpos($receipt_method, 'ttck_up_') === 0) {
                    $receipt_label = 'QR VTB CT' . (mb_stripos($receipt_label, 'đối trừ') !== false ? ' (đối trừ)' : '');
                }
                if ($receipt_label !== '') {
                    $receipt_meta_data['payment_method_label'] = $receipt_label;
                }

                $wpdb->insert($meta_table, [
                    'local_ledger_meta_value' => json_encode($receipt_meta_data, JSON_UNESCAPED_UNICODE),
                    'user_id' => $employee_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $receipt_meta_id = $wpdb->insert_id;

                $receipt_code = self::generate_ticket_code('PT');
                $wpdb->insert($ledger_table, [
                    'local_ledger_code' => $receipt_code,
                    'local_ledger_title' => 'Phiếu thu ' . $receipt_code . ' (Thu tiền từ ' . $sale_code . ')',
                    'local_ledger_type' => 7, // TGS_LEDGER_TYPE_RECEIPT = 7
                    'local_ledger_note' => $receipt_note,
                    'local_ledger_total_amount' => $receipt_amount,
                    'local_ledger_person_id' => $customer_id,
                    'local_ledger_parent_id' => $sale_ledger_id,
                    'local_ledger_meta_id' => $receipt_meta_id,
                    'local_ledger_status' => 0,
                    'user_id' => $employee_id,
                    'is_deleted' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $receipt_ids[] = $wpdb->insert_id;
            }
        }

        return $receipt_ids;
    }

    /**
     * Tạo phiếu xuất kho + items
     */
    private static function create_export_ledger($sale_code, $sale_ledger_id, $customer_id, $products_data, $total, $discount, $applied_promotions, $employee_id, $now)
    {
        global $wpdb;
        $ledger_table = $wpdb->prefix . 'local_ledger';
        $item_table = $wpdb->prefix . 'local_ledger_item';

        $export_code = self::generate_ticket_code('PX');

        // Tạo phiếu xuất
        $wpdb->insert($ledger_table, [
            'local_ledger_code' => $export_code,
            'local_ledger_title' => 'Phiếu xuất hàng ' . $export_code . ' (từ bán hàng ' . $sale_code . ')',
            'local_ledger_type' => 2, // TGS_LEDGER_TYPE_SALE
            'local_ledger_note' => 'Phiếu xuất tự động từ phiếu bán hàng ' . $sale_code,
            'local_ledger_discount' => $discount,
            'local_ledger_total_amount' => $total,
            'local_ledger_person_id' => $customer_id,
            'local_ledger_parent_id' => $sale_ledger_id,
            'local_ledger_status' => 0,
            'user_id' => $employee_id,
            'is_deleted' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $export_ledger_id = $wpdb->insert_id;
        if (!$export_ledger_id) {
            return new WP_Error('export_create_failed', 'Không thể tạo phiếu xuất');
        }

        /*
         * ─── ĐÁNH DẤU QUÀ CỦA SỮA DƯỚI 24 THÁNG NGAY LÚC CHỐT ĐƠN ───────────
         *
         * Luật thuế không cho khuyến mãi nhóm sữa dưới 24 tháng, nên quà đi kèm
         * nhóm này KHÔNG được khai. Trước đây việc loại bỏ chỉ xảy ra ở màn
         * review lúc bán — mở lại đơn để gửi lại (cron, trang quản trị, màn Gửi
         * thuế) thì không ai loại nữa và quà lọt lên cơ quan thuế.
         *
         * Chốt ngay tại đây, ghi thẳng vào cột is_under24_promo_danger: từ đó
         * về sau mọi màn đều đọc ra CÙNG MỘT câu trả lời, không phụ thuộc nhân
         * viên có bấm gì hay không.
         *
         * Nhận diện: dòng QUÀ, và (đơn có hàng chính thuộc nhóm dưới 24 tháng
         * HOẶC chính món quà là mã dưới 24 tháng).
         */
        $under24_lookup = [];
        if (class_exists('TGS_POS_Global_Products')
            && method_exists('TGS_POS_Global_Products', 'find_under24_skus')) {
            $all_skus = [];
            foreach ($products_data as $u24_product) {
                $u24_sku = trim((string) ($u24_product['sku'] ?? ''));
                if ($u24_sku !== '') {
                    $all_skus[] = $u24_sku;
                }
            }
            $under24_lookup = TGS_POS_Global_Products::find_under24_skus($all_skus);

        }
        $under24_product_lookup = [];
        foreach ($products_data as $u24_product) {
            if (!empty($u24_product['is_gift'])) {
                continue;
            }
            $u24_sku = trim((string) ($u24_product['sku'] ?? ''));
            $u24_product_id = intval($u24_product['tgs_product_id'] ?? $u24_product['product_id'] ?? 0);
            if ($u24_product_id > 0 && $u24_sku !== '' && isset($under24_lookup[$u24_sku])) {
                $under24_product_lookup[$u24_product_id] = true;
            }
        }

        // Tạo items
        $item_ids = [];
        foreach ($products_data as $product) {
            $product_id = intval($product['tgs_product_id'] ?? $product['product_id'] ?? 0);
            $quantity = floatval($product['quantity'] ?? 0);
            $price = floatval($product['price'] ?? 0);
            $sku = sanitize_text_field($product['sku'] ?? '');
            $unit = sanitize_text_field($product['unit'] ?? '');
            $lot_barcodes = $product['lot_barcodes'] ?? [];
            $is_gift = !empty($product['is_gift']);
            $gift_scope_raw = strtolower(trim((string) ($product['gift_scope'] ?? '')));
            $gift_parent_sku = sanitize_text_field((string) ($product['gift_parent_sku'] ?? ''));
            $gift_parent_product_id = intval($product['gift_parent_product_id'] ?? 0);
            $gift_parent_cart_key = sanitize_text_field((string) ($product['gift_parent_cart_key'] ?? ''));
            $gift_parent_resolution = sanitize_key((string) ($product['gift_parent_resolution'] ?? ''));
            $gift_scope = $gift_scope_raw === 'line'
                ? 'line'
                : ($gift_scope_raw === 'order' ? 'order' : 'legacy');
            $has_resolved_parent = in_array($gift_parent_resolution, [
                'source_cart_key',
                'parent_product_id',
                'buy_sku',
            ], true) || ($gift_parent_resolution === '' && $gift_parent_cart_key !== '');
            $gift_parent_is_under24 = $is_gift
                && $gift_scope === 'line'
                && $has_resolved_parent
                && (($gift_parent_sku !== '' && isset($under24_lookup[$gift_parent_sku]))
                    || ($gift_parent_product_id > 0 && isset($under24_product_lookup[$gift_parent_product_id])));
            $legacy_gift_is_under24 = $is_gift
                && $gift_scope === 'legacy'
                && $sku !== ''
                && isset($under24_lookup[$sku]);
            /*
             * Quà "chờ kế toán duyệt" (pos-gift-approval.js) KHÔNG có khái
             * niệm "dòng cha" — nhân viên chọn một mã bất kỳ làm quà, không
             * gắn với việc đang mua đúng sản phẩm nào. Quà cấp đơn hàng
             * không suy diễn theo hàng chính; chỉ quà có parent line dưới 24m
             * mới bị đánh dấu tự động.
             */
            $is_manual_gift_pending = !empty($product['is_manual_gift_pending']);

            if ($product_id <= 0 || $quantity <= 0) {
                continue;
            }

            // Query trực tiếp từ GLOBAL table (100% độc lập, không dùng tgs_shop_management)
            $product_table = 'wp_global_product_name';
            $product_obj = $wpdb->get_row($wpdb->prepare(
                "SELECT global_product_name_id,
                        global_product_sku,
                        global_product_unit,
                        global_product_is_tracking,
                        global_product_tax,
                        global_product_is_kct
                 FROM {$product_table}
                 WHERE global_product_name_id = %d
                 LIMIT 1",
                $product_id
            ));

            if (!$product_obj) {
                continue; // Skip product không tìm thấy
            }

            // Xử lý discount cho gift
            $discount_type = sanitize_text_field($product['discount_type'] ?? 'percent');
            $discount_value = floatval($product['discount_value'] ?? 0);
            $discount_amount = floatval($product['discount_amount'] ?? 0);

            if ($is_gift) {
                $discount_type = 'percent';
                $discount_value = 100;
                $discount_amount = $price * $quantity;
            } elseif ($discount_value > 0 && $discount_amount <= 0) {
                /*
                 * Client không gửi sẵn tiền chiết khấu thì quy đổi ở đây, và
                 * quy đổi bằng TGS_POS_Money để mọi plugin hiểu `vnd` /
                 * `vnd_line` giống nhau.
                 *
                 * Bản cũ gộp chung: kiểu nào không phải `percent` cũng nhân số
                 * lượng — nên `vnd_line` (giảm giá trọn gói cả dòng) bị nhân
                 * thêm lần nữa. Chưa nổ vì POS luôn gửi kèm discount_amount,
                 * nhưng là cái bẫy nằm sẵn.
                 */
                $discount_amount = TGS_POS_Money::discount_to_amount(
                    $quantity,
                    $price,
                    $discount_value,
                    $discount_type
                );
            }

            // Tính giá sau discount
            $subtotal_no_vat = $price * $quantity;

            // Tính đơn giá 1 sp sau khuyến mãi (cho hóa đơn thuế)
            $price_after_discount = $price;
            if (array_key_exists('price_after_discount', $product)) {
                $price_after_discount = max(0.0, floatval($product['price_after_discount']));
            } elseif ($discount_value > 0) {
                if ($discount_type === 'percent') {
                    $price_after_discount = max(0.0, $price * (1 - $discount_value / 100));
                } else {
                    $price_after_discount = max(0.0, $price - $discount_value);
                }
            }

            /*
             * ─── THUẾ SUẤT: CHỈ CATALOG, KHÔNG ĐOÁN ─────────────────────────
             *
             * `global_product_tax` là nguồn duy nhất. Chưa khai thì DỪNG cả
             * phiếu, không rơi về 8% và cũng không nhận thuế suất do trình
             * duyệt gửi lên: đơn ra rồi mà thuế đoán sai thì số đã đi vào phiếu
             * bán, vào báo cáo và vào hoá đơn điện tử — không sửa lại được.
             *
             * Số 0 vẫn là thuế suất hợp lệ (hàng miễn thuế), khác "chưa khai".
             */
            $catalog_tax = $product_obj->global_product_tax ?? null;
            if ($catalog_tax === null || $catalog_tax === '') {
                return new WP_Error(
                    'missing_product_tax',
                    sprintf(
                        'Mã hàng %s chưa khai thuế suất (global_product_tax). '
                            . 'Khai thuế suất cho mã này rồi mới ra đơn được.',
                        (string) ($product_obj->global_product_sku ?: $product_id)
                    )
                );
            }

            $tax_percent = max(0.0, min(100.0, floatval($catalog_tax)));

            /*
             * ─── KCT: KHÔNG CHẮU THUẾ, KHÁC HẪN MỨC 0% ────────────────────────
             *
             * Hàng KCT cũng lưu tax = 0, nên nếu chỉ chép mỗi `tax_percent` sang
             * dòng phiếu thì hoá đơn điện tử kê khai nhầm thành "thuế suất 0%".
             * Phải khoá luôn cờ này vào dòng, giống như khoá thuế suất.
             *
             * Xem tgs_shop_management/docs/quan-ly-thue-suat.md
             */
            $is_kct = (int) ($product_obj->global_product_is_kct ?? 0) === 1 ? 1 : 0;
            if ($is_kct) {
                $tax_percent = 0.0;
            }

            /*
             * Công thức tiền của dòng lấy từ TGS_POS_Money — một nơi duy nhất,
             * để POS và báo cáo không bao giờ ra hai con số khác nhau.
             */
            $line_money = TGS_POS_Money::line($quantity, $price, $discount_amount, $tax_percent);

            $payload_tax = $product['tax_percent'] ?? null;
            $payload_has_tax = $payload_tax !== null && $payload_tax !== '';
            $payload_tax_matches = $payload_has_tax
                && abs(floatval($payload_tax) - $tax_percent) < 0.00001;

            // Trình duyệt gửi thuế suất khác catalog (giá/thuế vừa đổi giữa chừng)
            // thì bỏ luôn tiền thuế đi kèm, tính lại theo thuế suất của catalog.
            $tax_amount = array_key_exists('tax_amount', $product) && $payload_tax_matches
                ? max(0.0, floatval($product['tax_amount']))
                : max(0.0, $line_money['thue']);

            /*
             * Ba biến discount_after_tax / discount_amount_after_tax /
             * tax_amount_before_discount đã BỎ.
             *
             * Chúng chỉ để ghi vào ba cột nay đã ngừng dùng — cả ba đều suy ra
             * được từ 5 cột gốc, và trong 361 dòng dữ liệu thật chưa cột nào
             * từng có giá trị. Giữ lại chỉ tạo cảm giác dữ liệu có mà thực ra
             * luôn rỗng.
             */

            // Xử lý lots
            $lot_ids = [];
            if (!empty($lot_barcodes)) {
                $lot_ids = self::resolve_lot_ids($lot_barcodes);
            }

            // Xử lý unit conversion (mặc định 1:1 nếu không có)
            $unit_quantity = floatval($product['unit_quantity'] ?? $quantity);
            $unit_ratio = floatval($product['unit_ratio'] ?? 1);
            if ($unit_ratio > 0 && $unit_ratio < 1) {
                $unit_ratio = 1 / $unit_ratio;
                if ($unit_quantity <= 0) {
                    $unit_quantity = $unit_ratio > 0 ? ($quantity / $unit_ratio) : $quantity;
                }
            }
            if ($unit_ratio <= 0) {
                $unit_ratio = 1;
            }
            $unit_name = sanitize_text_field($product['unit_name'] ?? $unit);

            /*
             * Dòng quà tặng KM do luồng khuyến mãi đẩy vào, không kèm đơn vị
             * tính — nên trước đây 8/8 dòng tặng vào DB với ĐVT rỗng, báo cáo
             * bỏ trống cột đó. Lấy đơn vị của chính sản phẩm để bù vào.
             */
            if ($unit_name === '') {
                // Số lượng dòng tặng theo đơn vị nhỏ nhất → ĐVT tỉ lệ 1 của Bảng gốc
                $unit_name = sanitize_text_field((string) ($product_obj->global_product_unit ?? ''));
                if (class_exists('TGS_POS_Price_List') && method_exists('TGS_POS_Price_List', 'base_unit_for_sku')) {
                    $unit_name = sanitize_text_field(TGS_POS_Price_List::base_unit_for_sku(
                        (string) ($product_obj->global_product_sku ?? ''),
                        $unit_name
                    ));
                }
            }

            $total_weight_kg = floatval($product['total_weight_kg'] ?? 0);

            // Tạo item_meta để lưu thông tin bổ sung
            $item_meta = [
                'sku' => $sku,
                'is_gift' => $is_gift,
                'unit' => $unit,
                'unit_price_effective' => $price,
                'subtotal_no_vat' => $subtotal_no_vat,
                'discount_type' => $discount_type,
                'discount_value' => $discount_value,
                'discount_amount' => $discount_amount,
                'tax_percent' => $tax_percent,
                'is_kct' => $is_kct,
                'tax_amount' => $tax_amount,
                'unit_quantity' => $unit_quantity,
                'unit_ratio' => $unit_ratio,
                'unit_name' => $unit_name,
                'total_weight_kg' => $total_weight_kg,
                'gift_scope' => $gift_scope,
                'gift_parent_cart_key' => $gift_parent_cart_key,
                'gift_parent_product_id' => $gift_parent_product_id,
                'gift_parent_sku' => $gift_parent_sku,
                'gift_parent_resolution' => $gift_parent_resolution !== ''
                    ? $gift_parent_resolution
                    : ($gift_scope === 'order' ? 'order' : ($gift_parent_cart_key ? 'source_cart_key' : 'legacy_fallback')),
                'promotion_id' => sanitize_text_field((string) ($product['promotion_id'] ?? '')),
                'promotion_type' => sanitize_key((string) ($product['promotion_type'] ?? '')),
            ];
            if (!empty($product['promotion_discount_meta']) && is_array($product['promotion_discount_meta'])) {
                $item_meta['promotion_discount_meta'] = $product['promotion_discount_meta'];
            }
            $item_meta = apply_filters('tgs_pos_order_item_extra_meta', $item_meta, $product);
            if (!is_array($item_meta)) {
                $item_meta = [];
            }

            // Fallback SKU: ưu tiên từ input, nếu không có thì lấy từ product object
            $final_sku = !empty($sku) ? $sku : ($product_obj->global_product_sku ?? null);

            $wpdb->insert($item_table, [
                'local_ledger_id' => $export_ledger_id,
                'local_product_name_id' => $product_id,
                'global_product_name_id' => $product_obj->global_product_name_id ?? null,
                'local_product_sku' => $final_sku,
                'quantity' => $quantity,
                'price' => $price,
                'local_ledger_item_unit_quantity' => $unit_quantity,
                'local_ledger_item_unit_ratio' => $unit_ratio,
                'local_ledger_item_unit_name' => $unit_name,
                'local_ledger_item_total_weight_kg' => $total_weight_kg > 0 ? $total_weight_kg : null,
                /*
                 * ─── TIỀN: chỉ ghi 5 cột gốc ────────────────────────────────
                 *
                 * price · discount_amount · tax_percent · tax_amount (+ quantity)
                 * là toàn bộ dữ liệu tiền cần lưu. Mọi con số khác — đơn giá sau
                 * CK, thành tiền, tiền trước thuế — đều SUY RA được, nên lưu
                 * thêm là tự tạo cơ hội cho hai chỗ lệch nhau.
                 *
                 * Xem tgs_shop_management/docs/mo-hinh-tien-va-bang-local-ledger-item.md
                 * và lớp TGS_POS_Money.
                 *
                 * ⚠️ discount_amount PHẢI là tiền của CẢ DÒNG, trước thuế.
                 * Đây là chỗ từng ghi lẫn lộn giữa cả dòng và một đơn vị, làm
                 * báo cáo doanh thu sai ngẫu nhiên mà không có dấu hiệu gì.
                 */
                'local_ledger_item_discount_amount' => $discount_amount,
                'local_ledger_item_tax_percent' => $tax_percent,
                // Cặp đi cùng nhau: tax_percent = 0 + is_kct = 1 ⇒ không chịu thuế
                'local_ledger_item_is_kct' => $is_kct,
                'local_ledger_item_tax_amount' => $tax_amount,

                /*
                 * Giữ price_after_discount vì hoá đơn điện tử và màn lịch sử đơn
                 * đang đọc. Là cột SẼ BỎ — khi hai chỗ đó chuyển sang TGS_POS_Money
                 * thì xoá dòng này.
                 *
                 * Năm cột đã NGỪNG ghi ở đây (discount_type, discount,
                 * discount_after_tax, discount_amount_after_tax,
                 * tax_amount_before_discount): rỗng hoặc suy ra được.
                 */
                'local_ledger_item_price_after_discount' => $price_after_discount,
                /*
                 * Trình duyệt gửi cờ gì thì tôn trọng, NHƯNG quà của sữa dưới
                 * 24 tháng thì luôn bị đánh dấu — đây là luật thuế, không phải
                 * lựa chọn ngoài quầy.
                 *
                 * "Quà của sữa dưới 24 tháng" = quà đi kèm một hàng ĐANG MUA
                 * thuộc nhóm đó. Chỉ dùng parent SKU của quà line; quà
                 * cấp đơn hàng không bị đánh dấu chỉ vì trong đơn có sữa <24m.
                 */
                'local_ledger_item_is_under24_promo_danger' => ($gift_parent_is_under24 || $legacy_gift_is_under24)
                    ? 1
                    : intval($product['is_under24_promo_danger'] ?? 0),
                'local_ledger_item_note' => sanitize_textarea_field($product['note'] ?? ''),
                'local_ledger_item_meta' => json_encode($item_meta, JSON_UNESCAPED_UNICODE),
                'local_ledger_item_type' => 2, // Type SALE (xuất)
                'local_ledger_item_gift_type' => $is_gift ? 1 : 0,
                'list_product_lots' => !empty($lot_ids) ? json_encode($lot_ids) : null,
                'is_tracking' => intval($product_obj->global_product_is_tracking ?? 1),
                'exp_date' => !empty($product['exp_date']) ? sanitize_text_field($product['exp_date']) : null,
                'lot_code' => !empty($product['lot_code']) ? sanitize_text_field($product['lot_code']) : null,
                'supplier_id' => !empty($product['supplier_id']) ? intval($product['supplier_id']) : null,
                'batch_id' => !empty($product['batch_id']) ? intval($product['batch_id']) : null,
                'local_ledger_item_doc_quantity' => isset($product['doc_quantity']) && floatval($product['doc_quantity']) > 0
                    ? floatval($product['doc_quantity'])
                    : null,
                'local_ledger_item_software_source' => !empty($product['software_source']) ? sanitize_text_field($product['software_source']) : null,
                'local_ledger_item_warehouse_zone' => !empty($product['warehouse_zone']) ? sanitize_text_field($product['warehouse_zone']) : null,
                'user_id' => $employee_id,
                'is_deleted' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $item_ids[] = $wpdb->insert_id;
        }

        // Cập nhật local_ledger_item_id cho phiếu xuất (giống API cũ)
        $items_json = json_encode($item_ids, JSON_UNESCAPED_UNICODE);
        $wpdb->update($ledger_table, ['local_ledger_item_id' => $items_json], ['local_ledger_id' => $export_ledger_id]);

        return [
            'ledger_id' => $export_ledger_id,
            'item_ids' => $item_ids,
        ];
    }

    /**
     * Resolve lot IDs từ barcodes
     */
    private static function resolve_lot_ids($lot_barcodes)
    {
        global $wpdb;
        $lot_table = 'wp_global_product_lots';
        $lot_ids = [];

        foreach ($lot_barcodes as $barcode) {
            $lot = $wpdb->get_row($wpdb->prepare(
                "SELECT global_product_lot_id FROM $lot_table
                 WHERE global_product_lot_barcode = %s
                   AND (deleted_at IS NULL OR deleted_at = '0000-00-00 00:00:00')
                 LIMIT 1",
                $barcode
            ));

            if ($lot) {
                $lot_ids[] = $lot->global_product_lot_id;
            }
        }

        return $lot_ids;
    }

    /**
     * Cập nhật local_ledger_item_id cho sale và receipts
     */
    private static function update_ledger_items($sale_ledger_id, $receipt_ids, $items_json)
    {
        global $wpdb;
        $ledger_table = $wpdb->prefix . 'local_ledger';

        $wpdb->update($ledger_table, ['local_ledger_item_id' => $items_json], ['local_ledger_id' => $sale_ledger_id]);

        foreach ($receipt_ids as $receipt_id) {
            $wpdb->update($ledger_table, ['local_ledger_item_id' => $items_json], ['local_ledger_id' => $receipt_id]);
        }
    }

    /**
     * Lưu applied_policies
     */
    private static function save_applied_promotions($sale_ledger_id, $applied_promotions)
    {
        global $wpdb;
        $ledger_table = $wpdb->prefix . 'local_ledger';

        $policy_ids = array_values(array_filter(array_map(
            fn($p) => intval($p['id'] ?? 0),
            $applied_promotions
        )));

        if (!empty($policy_ids)) {
            $wpdb->update($ledger_table, [
                'local_ledger_applied_policies' => json_encode($policy_ids, JSON_UNESCAPED_UNICODE),
                'local_ledger_applied_policies_meta' => json_encode($applied_promotions, JSON_UNESCAPED_UNICODE),
            ], ['local_ledger_id' => $sale_ledger_id]);
        }
    }

    /**
     * Đánh dấu đơn hàng đã đóng
     */
    private static function close_sale_order($sale_ledger_id, $employee_id, $now, $customer_cash_given = 0, $delivery_method = 'Tại chỗ', $payment_plan = [], $checkout_token = '')
    {
        global $wpdb;
        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';

        $payment_plan = is_array($payment_plan) ? $payment_plan : [];
        $initial_receipts = is_array($payment_plan['initial_receipts'] ?? null) ? $payment_plan['initial_receipts'] : [];
        $pending_receipts = is_array($payment_plan['pending_payment_receipts'] ?? null) ? $payment_plan['pending_payment_receipts'] : [];

        $sale_meta_data = [
            'is_closed' => true,
            'closed_reason' => 'Đã tạo phiếu thu',
            'closed_at' => $now,
            'created_via' => 'pos',
            'customer_cash_given' => floatval($customer_cash_given),
            'delivery_method' => sanitize_text_field($delivery_method ?: 'Tại chỗ'),
            'payment_method' => sanitize_text_field((string) ($payment_plan['payment_method'] ?? 'cash')),
            'payment_method_label' => sanitize_text_field((string) ($payment_plan['payment_method_label'] ?? 'Tiền mặt')),
            'payment_receipts' => array_values($initial_receipts),
            'pending_payment_receipts' => array_values($pending_receipts),
            'is_split_payment' => !empty($payment_plan['is_split_payment']) ? 1 : 0,
            'payment_sync_status' => !empty($pending_receipts) ? 'pending' : 'completed',
        ];
        if ($checkout_token !== '') {
            $sale_meta_data['checkout_token'] = $checkout_token;
        }

        $existing_meta_id = intval($wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_meta_id FROM $ledger_table WHERE local_ledger_id = %d",
            $sale_ledger_id
        )));
        if ($existing_meta_id > 0) {
            $existing_meta_raw = $wpdb->get_var($wpdb->prepare(
                "SELECT local_ledger_meta_value FROM $meta_table WHERE local_ledger_meta_id = %d",
                $existing_meta_id
            ));
            $existing_meta = json_decode((string) $existing_meta_raw, true);
            if (is_array($existing_meta)) {
                $sale_meta_data = array_merge($existing_meta, $sale_meta_data);
            }
        }

        $wpdb->insert($meta_table, [
            'local_ledger_meta_value' => json_encode($sale_meta_data, JSON_UNESCAPED_UNICODE),
            'user_id' => $employee_id,
            'is_deleted' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $meta_id = $wpdb->insert_id;
        if ($meta_id) {
            $wpdb->update($ledger_table, ['local_ledger_meta_id' => $meta_id], ['local_ledger_id' => $sale_ledger_id]);
        }
    }

    /**
     * Auto-approve tất cả phiếu POS
     */
    private static function auto_approve_pos_order($sale_ledger_id, $export_ledger_id, $receipt_ids, $employee_id, $now)
    {
        global $wpdb;
        $ledger_table = $wpdb->prefix . 'local_ledger';

        // Approve phiếu bán hàng
        $wpdb->update($ledger_table, [
            'local_ledger_approver_status' => 1, // APPROVED
            'local_ledger_status' => 4,
            'local_ledger_approver_id' => $employee_id,
            'updated_at' => $now,
        ], ['local_ledger_id' => $sale_ledger_id]);

        // Approve phiếu xuất
        $wpdb->update($ledger_table, [
            'local_ledger_approver_status' => 1,
            'local_ledger_status' => 4,
            'local_ledger_approver_id' => $employee_id,
            'updated_at' => $now,
        ], ['local_ledger_id' => $export_ledger_id]);

        // Approve phiếu thu
        foreach ($receipt_ids as $receipt_id) {
            $wpdb->update($ledger_table, [
                'local_ledger_approver_status' => 1,
                'local_ledger_status' => 4,
                'local_ledger_approver_id' => $employee_id,
                'updated_at' => $now,
            ], ['local_ledger_id' => $receipt_id]);
        }

        // Cập nhật global lots status
        self::approve_global_lots($export_ledger_id);
    }

    /**
     * Cập nhật global lots thành INACTIVE
     */
    private static function approve_global_lots($export_ledger_id)
    {
        global $wpdb;
        $item_table = $wpdb->prefix . 'local_ledger_item';
        $lot_table = 'wp_global_product_lots';

        // Lấy tất cả lot_ids từ export items
        $items = $wpdb->get_results($wpdb->prepare(
            "SELECT list_product_lots FROM $item_table
             WHERE local_ledger_id = %d AND is_deleted = 0",
            $export_ledger_id
        ));

        $all_lot_ids = [];
        foreach ($items as $item) {
            $lot_ids = json_decode($item->list_product_lots ?? '[]', true);
            if (is_array($lot_ids)) {
                $all_lot_ids = array_merge($all_lot_ids, $lot_ids);
            }
        }

        if (empty($all_lot_ids)) {
            return;
        }

        // Cập nhật global lots status = 0 (INACTIVE)
        $lot_placeholders = implode(',', array_fill(0, count($all_lot_ids), '%d'));
        $wpdb->query($wpdb->prepare(
            "UPDATE $lot_table SET global_product_lot_status = 0 WHERE global_product_lot_id IN ($lot_placeholders)",
            ...$all_lot_ids
        ));
    }

    /**
     * Generate ticket code
     */
    /**
     * Sinh mã chứng từ theo đúng quy ước của POS, cho luồng ngoài gọi vào
     * (vd thu thêm tiền của khách ở màn Đơn hàng) — để mã phiếu thu bổ sung
     * cùng dạng với phiếu thu lúc bán, không đẻ ra quy ước thứ hai.
     */
    public static function generate_public_ticket_code($prefix)
    {
        return self::generate_ticket_code($prefix);
    }

    private static function generate_ticket_code($prefix)
    {
        global $wpdb;

        /*
         * PHIẾU THU / PHIẾU CHI đi theo quy ước mã chung của hệ thống:
         * {mã shop}T{số} và {mã shop}C{số}, gói trong 12 ký tự để còn đồng bộ
         * ngược về phần mềm cũ. Xem TGS_POS_Sale_Code.
         *
         * Các loại còn lại (phiếu xuất PX…) vẫn giữ dạng cũ theo ngày ở dưới —
         * đổi cả nhóm đó là việc riêng, chưa ai yêu cầu.
         */
        if (class_exists('TGS_POS_Sale_Code')) {
            $prefix_upper = strtoupper(trim((string) $prefix));

            if ($prefix_upper === 'PT') {
                $code = trim((string) TGS_POS_Sale_Code::generate_receipt_code());
                if ($code !== '') {
                    return $code;
                }
            }

            if ($prefix_upper === 'PC') {
                $code = trim((string) TGS_POS_Sale_Code::generate_payment_code());
                if ($code !== '') {
                    return $code;
                }
            }
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $blog_id = get_current_blog_id();
        $date = date('ymd');

        // Get max sequence today
        $like_pattern = $prefix . $date . '%';
        $max_code = $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_code FROM $ledger_table
             WHERE local_ledger_code LIKE %s
             ORDER BY local_ledger_code DESC LIMIT 1",
            $like_pattern
        ));

        if ($max_code) {
            $seq = intval(substr($max_code, -4)) + 1;
        } else {
            $seq = 1;
        }

        return $prefix . $date . '_' . $blog_id . '_' . str_pad($seq, 4, '0', STR_PAD_LEFT);
    }

    private static function map_payment_method($pos_method)
    {
        $pos_method = sanitize_text_field((string) $pos_method);

        /*
         * Khoá ghi xuống phiếu thu lấy từ danh mục chung — thêm hình thức mới
         * chỉ phải khai một chỗ. Xem class-tgs-pos-payment-method.php.
         */
        if (class_exists('TGS_POS_Payment_Method')) {
            return TGS_POS_Payment_Method::receipt_code($pos_method);
        }

        if (strpos($pos_method, 'ttck_up_') === 0) {
            return 'bank_transfer';
        }
        if (strpos($pos_method, 'voucher') === 0) {
            return 'voucher';
        }

        $mapping = [
            'cash' => 'cash',
            'transfer' => 'bank_transfer',
            'bank_transfer' => 'bank_transfer',
            'card' => 'card',
        ];

        return $mapping[$pos_method] ?? 'cash';
    }
}
