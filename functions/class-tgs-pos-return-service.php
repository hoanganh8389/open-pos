<?php

/**
 * TGS API Return — Nghiệp vụ hoàn bán hàng POS
 *
 * Cung cấp 2 hook:
 *   tgs_pos_prepare_return_order   – Lấy danh sách item còn được hoàn trên một đơn bán.
 *   tgs_pos_commit_return_order    – Ghi phiếu hoàn vào ledger; tồn kho được tính lại từ ledger theo SKU.
 *
 * Quy tắc:
 *   - Tracking:     re-activate lot (local_product_lot_is_active → 1).
 *   - Non-tracking: không cập nhật cột quantity local; API tồn lấy từ local_ledger_item.
 *   - Không cho hoàn vượt số lượng đã bán minus số lượng đã hoàn trước.
 *   - Toàn bộ commit chạy trong transaction; lỗi bất kỳ sẽ rollback sạch.
 *
 * @package tgs_pos
 * @subpackage Functions/API
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Return_Service
{
    private static $ledger_item_column_cache = [];

    /**
     * Đăng ký hooks – gọi 1 lần khi plugin khởi động.
     */
    public static function register_hooks()
    {
        if (class_exists('TGS_API_Return')) {
            remove_action('tgs_pos_prepare_return_order', ['TGS_API_Return', 'prepare'], 10);
            remove_action('tgs_pos_commit_return_order', ['TGS_API_Return', 'commit'], 10);
        }

        if (!has_action('tgs_pos_prepare_return_order', [__CLASS__, 'prepare'])) {
            add_action('tgs_pos_prepare_return_order', [__CLASS__, 'prepare'], 10, 2);
        }

        if (!has_action('tgs_pos_commit_return_order', [__CLASS__, 'commit'])) {
            add_action('tgs_pos_commit_return_order',  [__CLASS__, 'commit'],  10, 2);
        }
    }

    private static function table_name($constant_name, $fallback)
    {
        return defined($constant_name) ? constant($constant_name) : $fallback;
    }

    private static function ledger_type_sale()
    {
        return defined('TGS_LEDGER_TYPE_SALE') ? (int) TGS_LEDGER_TYPE_SALE : 2;
    }

    /**
     * Mã hàng khuyến mãi (đuôi Z) — không bao giờ lên hoá đơn thuế.
     *
     * Đọc quy ước từ TGS_POS_Order_Handler để cả dự án chỉ có MỘT định nghĩa;
     * lớp đó chưa nạp thì rơi về mặc định đuôi 'Z'.
     */
    private static function is_promo_split_sku($sku)
    {
        $sku = trim((string) $sku);
        if ($sku === '') {
            return false;
        }

        if (class_exists('TGS_POS_Order_Handler')
            && method_exists('TGS_POS_Order_Handler', 'is_promo_split_sku')) {
            return (bool) TGS_POS_Order_Handler::is_promo_split_sku($sku);
        }

        return strtoupper(substr($sku, -1)) === 'Z';
    }

    private static function ledger_type_customer_return()
    {
        return defined('TGS_LEDGER_TYPE_CUSTOMER_RETURN') ? (int) TGS_LEDGER_TYPE_CUSTOMER_RETURN : 11;
    }

    private static function ledger_type_return_item()
    {
        return defined('TGS_LEDGER_TYPE_RETURN') ? (int) TGS_LEDGER_TYPE_RETURN : 3;
    }

    private static function ledger_type_payment()
    {
        return defined('TGS_LEDGER_TYPE_PAYMENT') ? (int) TGS_LEDGER_TYPE_PAYMENT : 8;
    }

    private static function ledger_source_pos()
    {
        return defined('TGS_LEDGER_SOURCE_POS') ? (int) TGS_LEDGER_SOURCE_POS : 1;
    }

    private static function ledger_status_completed()
    {
        return defined('TGS_LEDGER_STATUS_COMPLETED') ? (int) TGS_LEDGER_STATUS_COMPLETED : 4;
    }

    private static function ledger_status_pending()
    {
        return defined('TGS_LEDGER_STATUS_PENDING') ? (int) TGS_LEDGER_STATUS_PENDING : 1;
    }

    private static function approver_status_approved()
    {
        return defined('TGS_APPROVER_STATUS_APPROVED') ? (int) TGS_APPROVER_STATUS_APPROVED : 1;
    }

    private static function approver_status_pending()
    {
        return defined('TGS_APPROVER_STATUS_PENDING') ? (int) TGS_APPROVER_STATUS_PENDING : 0;
    }

    /**
     * Mã phiếu hoàn dạng tuần tự: {mã shop}.A{số} — 02011.A00107, tối đa 12 ký
     * tự để còn đồng bộ ngược về phần mềm cũ. Hoàn của bill tách khuyến mãi
     * (mã gốc đuôi Z) thì mã hoàn là {mã shop}.Z{số}Z.
     *
     * Dạng cũ PHH-{8 số} chỉ còn là đường lui khi lớp cấp mã chưa nạp.
     */
    private static function generate_return_code($source_sale_code = '')
    {
        if (class_exists('TGS_POS_Sale_Code')) {
            $code = trim((string) TGS_POS_Sale_Code::generate_return_code($source_sale_code));
            if ($code !== '') {
                return $code;
            }
        }

        return self::generate_ticket_code('PHH');
    }

    private static function generate_ticket_code($prefix)
    {
        if (function_exists('tgs_shop_generate_ticket_code')) {
            return tgs_shop_generate_ticket_code($prefix);
        }

        $prefix = strtoupper(trim((string) $prefix));
        $random = str_pad((string) wp_rand(0, 99999999), 8, '0', STR_PAD_LEFT);

        return $prefix . '-' . $random;
    }

    private static function has_ledger_item_column($column_name)
    {
        global $wpdb;

        $column_name = trim((string) $column_name);
        if ($column_name === '') {
            return false;
        }

        if (array_key_exists($column_name, self::$ledger_item_column_cache)) {
            return self::$ledger_item_column_cache[$column_name];
        }

        $ledger_item_table = self::table_name('TGS_TABLE_LOCAL_LEDGER_ITEM', $wpdb->prefix . 'local_ledger_item');
        $exists = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM {$ledger_item_table} LIKE %s",
            $column_name
        )) === $column_name;

        self::$ledger_item_column_cache[$column_name] = $exists;

        return $exists;
    }

    private static function resolve_source_sale_item_meta($row)
    {
        if (!is_object($row)) {
            return [];
        }

        if (empty($row->local_ledger_item_meta)) {
            return [];
        }

        $decoded = json_decode((string) $row->local_ledger_item_meta, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Bảo đảm mọi phép tính hoàn dùng cùng mô hình tiền với bán hàng/báo cáo.
     */
    private static function ensure_money_model()
    {
        if (!class_exists('TGS_POS_Money')) {
            $money_file = __DIR__ . '/class-tgs-pos-money.php';
            if (is_readable($money_file)) {
                require_once $money_file;
            }
        }

        return class_exists('TGS_POS_Money');
    }

    private static function resolve_source_sale_item_unit_return_price($row, array $item_meta = [])
    {
        $qty = floatval($row->quantity ?? 0);
        if ($qty <= 0) {
            return 0.0;
        }

        if (self::ensure_money_model()) {
            $line = TGS_POS_Money::from_item($row);

            /*
             * ─── TIỀN HOÀN PHẢI BẰNG ĐÚNG TIỀN LÚC BÁN ──────────────────────
             *
             * POS chốt tiền của dòng lúc bán theo đúng công thức:
             *     thành tiền = làm_tròn(tiền hàng sau CK + TIỀN THUẾ ĐÃ LƯU)
             *
             * Bản cũ ở đây lấy `thanh_tien` — tức TÍNH LẠI thuế từ thuế suất.
             * Hai cách chênh 1đ mỗi khi chiết khấu có phần lẻ: hàng 450.000 giảm
             * còn 430.000 thì màn hoàn hiện 429.999, trả thiếu khách 1đ và sổ
             * quỹ lệch. Neo vào tiền thuế đã lưu là ra đúng số khách đã trả.
             *
             * Làm tròn CẢ DÒNG trước rồi mới chia cho số lượng — đúng nguyên
             * tắc "làm tròn từng dòng rồi mới cộng"; chia trước thì phần lẻ lại
             * chui vào đơn giá.
             */
            $stored_tax = floatval($row->local_ledger_item_tax_amount ?? 0);
            $line_total = $stored_tax > 0
                ? TGS_POS_Money::lam_tron_dong(floatval($line['tien_hang_sau_ck'] ?? 0) + $stored_tax)
                : TGS_POS_Money::lam_tron_dong(floatval($line['thanh_tien'] ?? 0));

            return max(0.0, $line_total / $qty);
        }

        // Chỉ dùng khi file mô hình tiền bị thiếu: ưu tiên snapshot giá hiển thị cũ.
        $unit_price_after_tax = floatval($item_meta['unit_price_after_tax'] ?? $item_meta['price_after_tax'] ?? 0);
        if ($unit_price_after_tax > 0) {
            return $unit_price_after_tax;
        }

        $discount = max(0.0, floatval($row->local_ledger_item_discount_amount ?? 0));
        $tax_pct = max(0.0, floatval($row->local_ledger_item_tax_percent ?? 0));
        $after_discount = max(0.0, ($qty * floatval($row->price ?? 0)) - $discount);

        return ($after_discount * (1 + $tax_pct / 100)) / $qty;
    }

    // =========================================================================
    // PREPARE
    // =========================================================================

    /**
     * Lấy thông tin item còn được hoàn của một đơn bán gốc.
     *
     * Input:  $sale_ledger_id  – local_ledger_id của phiếu bán (HD...).
     * Output: &$result sẽ được populate với:
     *   [
     *     'sale_ledger_id'   => int,
     *     'sale_code'        => string,
     *     'customer_id'      => int,
     *     'items'            => [
     *       [
     *         'source_item_id'          => int,   // local_ledger_item_id gốc
     *         'local_product_name_id'   => int,
     *         'product_name'            => string,
     *         'product_sku'             => string,
     *         'price'                   => float,
     *         'sold_qty'                => float,
     *         'returned_qty'            => float,
     *         'remaining_qty'           => float,
     *         'is_tracking'             => int,   // 1 = tracking lot, 0 = non-tracking
     *         'list_product_lots'       => array, // lot IDs đã xuất gốc (tracking only)
     *         'exp_date'                => string|null,
     *       ],
     *       ...
     *     ],
     *   ]
     *   hoặc WP_Error nếu thất bại.
     *
     * @param int   $sale_ledger_id
     * @param mixed &$result
     */
    public static function prepare($sale_ledger_id, &$result)
    {
        global $wpdb;

        $sale_ledger_id = intval($sale_ledger_id);
        if ($sale_ledger_id <= 0) {
            $result = new WP_Error('invalid_sale_id', 'sale_ledger_id không hợp lệ.');
            return;
        }

        $ledger_table      = $wpdb->prefix . 'local_ledger';
        $ledger_item_table = self::table_name('TGS_TABLE_LOCAL_LEDGER_ITEM', $wpdb->prefix . 'local_ledger_item');
        $product_table     = self::table_name('TGS_TABLE_GLOBAL_PRODUCT_NAME', $wpdb->base_prefix . 'global_product_name');

        // 1. Lấy thông tin phiếu bán gốc
        $sale = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_id, local_ledger_code, local_ledger_person_id
               FROM {$ledger_table}
              WHERE local_ledger_id = %d
                AND (is_deleted = 0 OR is_deleted IS NULL)",
            $sale_ledger_id
        ));

        if (!$sale) {
            $result = new WP_Error('sale_not_found', 'Không tìm thấy phiếu bán #' . $sale_ledger_id . '.');
            return;
        }

        // 2. Tìm phiếu xuất (PX) là con của phiếu bán
        $export_ledger = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_id
               FROM {$ledger_table}
              WHERE local_ledger_parent_id = %d
                AND local_ledger_type = %d
                AND (is_deleted = 0 OR is_deleted IS NULL)
              ORDER BY local_ledger_id ASC
              LIMIT 1",
            $sale_ledger_id,
            self::ledger_type_sale()
        ));

        if (!$export_ledger) {
            $result = new WP_Error('export_ledger_not_found', 'Không tìm thấy phiếu xuất của đơn bán #' . $sale_ledger_id . '.');
            return;
        }

        $export_ledger_id = intval($export_ledger->local_ledger_id);

        // 3. Lấy tất cả items từ phiếu xuất
        $unit_quantity_select = self::has_ledger_item_column('local_ledger_item_unit_quantity')
            ? 'li.local_ledger_item_unit_quantity'
            : 'NULL';
        $unit_ratio_select = self::has_ledger_item_column('local_ledger_item_unit_ratio')
            ? 'li.local_ledger_item_unit_ratio'
            : 'NULL';
        $unit_name_select = self::has_ledger_item_column('local_ledger_item_unit_name')
            ? 'li.local_ledger_item_unit_name'
            : 'NULL';
        /*
         * Cờ "dòng này KHÔNG lên hoá đơn thuế" đã chốt lúc bán. Phiếu hoàn phải
         * biết để không đòi làm hoá đơn điều chỉnh cho một dòng chưa từng được
         * khai — gửi lên là Viettel báo lỗi ngay.
         */
        $tax_excluded_select = self::has_ledger_item_column('local_ledger_item_is_under24_promo_danger')
            ? 'li.local_ledger_item_is_under24_promo_danger'
            : '0';

        $sale_items = $wpdb->get_results($wpdb->prepare(
            "SELECT
                li.local_ledger_item_id,
                li.local_product_name_id,
                li.quantity,
                li.price,
                li.local_ledger_item_discount_amount,
                li.local_ledger_item_price_after_discount,
                li.local_ledger_item_tax_percent,
                li.local_ledger_item_is_kct,
                li.local_ledger_item_tax_amount,
                {$unit_quantity_select} AS local_ledger_item_unit_quantity,
                {$unit_ratio_select} AS local_ledger_item_unit_ratio,
                {$unit_name_select} AS local_ledger_item_unit_name,
                {$tax_excluded_select} AS local_ledger_item_is_under24_promo_danger,
                li.list_product_lots,
                li.exp_date,
                li.is_tracking,
                li.local_ledger_item_gift_type,
                li.local_ledger_item_meta,
                pn.global_product_name AS local_product_name,
                pn.global_product_sku AS local_product_sku
             FROM {$ledger_item_table} li
             LEFT JOIN {$product_table} pn
                    ON pn.global_product_name_id = li.global_product_name_id
                    OR pn.global_product_name_id = li.local_product_name_id
                    OR pn.global_product_sku = li.local_product_sku
            WHERE li.local_ledger_id = %d
              AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
            ORDER BY li.local_ledger_item_id ASC",
            $export_ledger_id
        ));

        if (empty($sale_items)) {
            $result = new WP_Error('no_items', 'Đơn bán #' . $sale_ledger_id . ' không có dòng hàng nào.');
            return;
        }

        // 4. Tính đã-hoàn cho mỗi source item: quét các phiếu hoàn con → items → meta
        $returned_qty_map = self::get_already_returned_qty($sale_ledger_id, $ledger_table, $ledger_item_table);

        // 4b. Collect tất cả lot_id từ các items để tra cứu barcode 1 lần
        $all_lot_ids = [];
        foreach ($sale_items as $row) {
            if (!empty($row->list_product_lots)) {
                $decoded = json_decode($row->list_product_lots, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $lid) {
                        $all_lot_ids[] = intval($lid);
                    }
                }
            }
        }
        $lot_info_map = []; // global_product_lot_id → {barcode, lot_code}
        if (!empty($all_lot_ids)) {
            $all_lot_ids = array_unique($all_lot_ids);
            $ph = implode(',', array_fill(0, count($all_lot_ids), '%d'));
            $lot_table = self::table_name('TGS_TABLE_GLOBAL_PRODUCT_LOTS', $wpdb->base_prefix . 'global_product_lots');
            $lot_rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT global_product_lot_id, global_product_lot_barcode, lot_code
                       FROM {$lot_table}
                      WHERE global_product_lot_id IN ($ph)",
                    ...$all_lot_ids
                )
            );
            foreach ($lot_rows as $lr) {
                $lot_info_map[intval($lr->global_product_lot_id)] = [
                    'id'      => intval($lr->global_product_lot_id),
                    'barcode' => (string) ($lr->global_product_lot_barcode ?? ''),
                    'lot_code' => (string) ($lr->lot_code ?? ''),
                ];
            }
        }

        // 5. Build kết quả
        $items_out = [];
        foreach ($sale_items as $row) {
            $item_id       = intval($row->local_ledger_item_id);
            $sold_qty      = floatval($row->quantity);
            $returned_qty  = floatval($returned_qty_map[$item_id] ?? 0);
            $remaining_qty = max(0.0, $sold_qty - $returned_qty);

            $lot_ids = [];
            if (!empty($row->list_product_lots)) {
                $decoded = json_decode($row->list_product_lots, true);
                if (is_array($decoded)) {
                    // Trả về object {id, barcode, lot_code} thay vì chỉ id
                    foreach ($decoded as $lid) {
                        $lid = intval($lid);
                        $lot_ids[] = $lot_info_map[$lid] ?? ['id' => $lid, 'barcode' => '', 'lot_code' => ''];
                    }
                }
            }

            $item_meta = self::resolve_source_sale_item_meta($row);
            $unit_price = self::resolve_source_sale_item_unit_return_price($row, $item_meta);
            $unit_ratio = max(1.0, floatval($row->local_ledger_item_unit_ratio ?? ($item_meta['unit_ratio'] ?? 1)));
            $unit_name = trim((string) ($row->local_ledger_item_unit_name ?? ($item_meta['unit_name'] ?? $item_meta['unit'] ?? '')));
            $sold_unit_qty = floatval($row->local_ledger_item_unit_quantity ?? 0);
            if ($sold_unit_qty <= 0) {
                $sold_unit_qty = $unit_ratio > 0 ? $sold_qty / $unit_ratio : $sold_qty;
            }
            $returned_unit_qty = $unit_ratio > 0 ? $returned_qty / $unit_ratio : $returned_qty;
            $remaining_unit_qty = max(0.0, $sold_unit_qty - $returned_unit_qty);

            /*
             * ─── SỐ LIỆU ĐỂ MODAL HOÀN VẼ LẠI GIỐNG PHIẾU BÁN ───────────────
             *
             * Hoàn hàng là trả lại đúng thứ đã bán, nên nhân viên phải nhìn
             * thấy y hệt các con số lúc bán: đơn giá theo ĐVT bán, chiết khấu
             * đã áp, rồi mới điền số lượng hoàn. Chỉ SL hoàn là sửa được, mọi
             * con số còn lại đi theo phiếu bán đã lưu.
             *
             * `list_unit_price_by_sale_unit` là đơn giá NIÊM YẾT (trước CK, đã
             * gồm thuế) của trọn 1 ĐVT bán — tức cột "Đơn giá" của phiếu bán.
             * `unit_price_by_sale_unit` là số thực trả sau CK, dùng để tính
             * tiền hoàn.
             */
            $line_discount = max(0.0, floatval($row->local_ledger_item_discount_amount ?? 0));
            $line_tax_pct  = max(0.0, floatval($row->local_ledger_item_tax_percent ?? 0));
            $list_price_by_sale_unit = floatval($row->price ?? 0) * (1 + $line_tax_pct / 100) * $unit_ratio;
            $gross_after_tax = $list_price_by_sale_unit * $sold_unit_qty;
            $discount_percent = $gross_after_tax > 0
                ? round(($line_discount * (1 + $line_tax_pct / 100)) / $gross_after_tax * 100, 2)
                : 0.0;

            $items_out[] = [
                'source_item_id'        => $item_id,
                'local_product_name_id' => intval($row->local_product_name_id),
                'product_name'          => (string) ($row->local_product_name ?? ''),
                'product_sku'           => (string) ($row->local_product_sku ?? ''),
                'price'                 => $unit_price,
                'unit_price'            => $unit_price,
                // Tiền hoàn cho 1 ĐVT bán = LÀM TRÒN ĐỒNG ở mức ĐVT bán (khớp THÀNH TIỀN
                // lúc bán = dg_sale). Trước đây để lẻ ($unit_price × ratio) nên hoàn ra
                // 250.001 thay vì 250.000 (giá gồm thuế không chia chẵn cho 1+thuế%).
                'unit_price_by_sale_unit' => round($unit_price * $unit_ratio),
                'list_unit_price_by_sale_unit' => $list_price_by_sale_unit,
                'discount_amount'       => $line_discount,
                'discount_percent'      => $discount_percent,
                'tax_percent'           => $line_tax_pct,
                'sold_qty'              => $sold_qty,
                'returned_qty'          => $returned_qty,
                'remaining_qty'         => $remaining_qty,
                'unit_quantity'         => $sold_unit_qty,
                'unit_ratio'            => $unit_ratio,
                'unit_name'             => $unit_name,
                'sold_unit_qty'         => $sold_unit_qty,
                'returned_unit_qty'     => $returned_unit_qty,
                'remaining_unit_qty'    => $remaining_unit_qty,
                /*
                 * ─── DÒNG NÀY CÓ ĐI KÈM HOÁ ĐƠN ĐIỀU CHỈNH KHÔNG ────────────
                 *
                 * Hai loại KHÔNG bao giờ đi kèm: mã đuôi Z, và dòng đã bị bỏ
                 * tích lúc bán (quà của sữa dưới 24 tháng, hàng 0đ nội bộ…).
                 * Chúng chưa từng có mặt trên hoá đơn gốc, nên xin điều chỉnh
                 * giảm cho chúng là Viettel từ chối ngay.
                 *
                 * Hàng vẫn hoàn bình thường vào kho và vẫn trả tiền cho khách —
                 * chỉ riêng phần thuế là xử lý nội bộ, không gửi lên.
                 */
                'tax_excluded'          => (intval($row->local_ledger_item_is_under24_promo_danger ?? 0) === 1)
                    || self::is_promo_split_sku((string) ($row->local_product_sku ?? '')),
                'is_tracking'           => intval($row->is_tracking ?? 1),
                'list_product_lots'     => $lot_ids,
                'exp_date'              => $row->exp_date ?: null,
                'is_gift'               => intval($row->local_ledger_item_gift_type ?? 0),
            ];
        }

        $result = [
            'sale_ledger_id'   => $sale_ledger_id,
            'export_ledger_id' => $export_ledger_id,
            'sale_code'        => (string) $sale->local_ledger_code,
            'customer_id'      => intval($sale->local_ledger_person_id),
            'items'            => $items_out,
        ];
    }

    /**
     * Tính tổng số lượng đã hoàn cho từng source_ledger_item_id.
     * Key = original local_ledger_item_id, Value = tổng qty đã hoàn.
     *
     * @param int    $sale_ledger_id
     * @param string $ledger_table
     * @param string $ledger_item_table
     * @return array
     */
    private static function get_already_returned_qty($sale_ledger_id, $ledger_table, $ledger_item_table)
    {
        global $wpdb;

        // Lấy tất cả phiếu hoàn con của sale này (loại CUSTOMER_RETURN = 11)
        $return_type = self::ledger_type_customer_return();
        $return_ledgers = $wpdb->get_results($wpdb->prepare(
            "SELECT local_ledger_id
               FROM {$ledger_table}
              WHERE local_ledger_parent_id = %d
                AND local_ledger_type = %d
                AND (is_deleted = 0 OR is_deleted IS NULL)",
            $sale_ledger_id,
            $return_type
        ));

        if (empty($return_ledgers)) {
            return [];
        }

        $return_ledger_ids = array_map(fn($r) => intval($r->local_ledger_id), $return_ledgers);
        $placeholders      = implode(',', array_fill(0, count($return_ledger_ids), '%d'));

        $return_items = $wpdb->get_results($wpdb->prepare(
            "SELECT local_ledger_item_id, quantity, local_ledger_item_meta
               FROM {$ledger_item_table}
              WHERE local_ledger_id IN ($placeholders)
                AND (is_deleted = 0 OR is_deleted IS NULL)",
            ...$return_ledger_ids
        ));

        $map = [];
        foreach ($return_items as $ri) {
            $meta = @json_decode($ri->local_ledger_item_meta, true);
            $src  = intval($meta['source_ledger_item_id'] ?? 0);
            if ($src <= 0) {
                continue;
            }
            $map[$src] = ($map[$src] ?? 0.0) + floatval($ri->quantity);
        }

        return $map;
    }

    // =========================================================================
    // COMMIT
    // =========================================================================

    /**
     * Ghi phiếu hoàn vào DB, cộng lại tồn kho.
     *
     * $args = [
     *   'sale_ledger_id'   => int,     // local_ledger_id của đơn bán gốc (HD...)
     *   'export_ledger_id' => int,     // local_ledger_id của phiếu xuất gốc (PX...)
     *   'return_items'     => [        // Danh sách dòng hoàn
     *     [
     *       'source_item_id'        => int,    // local_ledger_item_id gốc
     *       'local_product_name_id' => int,
     *       'return_qty'            => float,  // Số lượng hoàn (> 0)
     *       'price'                 => float,  // Chỉ để tương thích client cũ; server không tin giá này
     *       'is_tracking'           => int,    // 1 = tracking, 0 = non-tracking
     *       'lot_ids_to_return'     => array,  // global_product_lot_id[] (tracking only)
     *       'exp_date'              => string|null,
     *     ],
     *     ...
     *   ],
     *   'reason'          => string,   // Lý do hoàn
     *   'operator_id'     => int,      // WP user ID người thao tác
     *   'idempotency_key' => string,   // Dùng để chặn double-submit
     * ]
     *
     * &$result sẽ chứa thông tin phiếu hoàn nếu thành công, WP_Error nếu lỗi.
     *
     * @param array $args
     * @param mixed &$result
     */
    public static function commit($args, &$result)
    {
        global $wpdb;

        // Dòng hoàn cũng ghi vào local_ledger_item — đảm bảo đủ cột trước khi ghi.
        if (class_exists('TGS_POS_Index_Helper')) {
            TGS_POS_Index_Helper::ensure_ledger_item_columns();
        }

        // ── Validate args ──
        $sale_ledger_id   = intval($args['sale_ledger_id']   ?? 0);
        $export_ledger_id = intval($args['export_ledger_id'] ?? 0);
        $return_items     = is_array($args['return_items'] ?? null) ? $args['return_items'] : [];
        $reason           = sanitize_textarea_field($args['reason']          ?? '');
        $operator_id      = intval($args['operator_id']      ?? get_current_user_id());
        $idempotency_key  = sanitize_text_field($args['idempotency_key']     ?? '');
        $payment_method   = sanitize_text_field($args['payment_method']      ?? 'cash');
        $auto_complete    = !empty($args['auto_complete']); // true = hoàn thành luôn (POS), false = cần duyệt thủ công

        if ($sale_ledger_id <= 0) {
            $result = new WP_Error('invalid_sale_id', 'sale_ledger_id không hợp lệ.');
            return;
        }
        if (empty($return_items)) {
            $result = new WP_Error('empty_items', 'Không có dòng hàng nào được chọn để hoàn.');
            return;
        }

        // ── Idempotency check ──
        if ($idempotency_key !== '') {
            $existing = self::find_return_by_idempotency($sale_ledger_id, $idempotency_key);
            if ($existing) {
                // Phiếu hoàn ĐÃ tạo trước đó (double-submit / poll QR gọi lại / đẩy lại sau
                // khi phiếu bán lỗi). Trả LẠI ĐỦ return_code + total_return_amount như lần tạo
                // thật, nếu không commit_pending_exchange_return tưởng "Không tạo được phiếu hoàn".
                $ex = $wpdb->get_row($wpdb->prepare(
                    "SELECT local_ledger_code, local_ledger_total_amount
                       FROM {$wpdb->prefix}local_ledger WHERE local_ledger_id = %d",
                    $existing
                ));
                $result = [
                    'return_ledger_id'    => $existing,
                    'return_code'         => (string) ($ex->local_ledger_code ?? ''),
                    'total_return_amount' => round((float) ($ex->local_ledger_total_amount ?? 0), 0),
                    'idempotent_replay'   => true,
                    'message'             => 'Phiếu hoàn đã được tạo trước đó (idempotent replay).',
                ];
                try {
                    do_action_ref_array('tgs_pos_return_committed', [&$result, $args]);
                } catch (Throwable $tax_error) {
                    $result['tax_adjustment'] = [
                        'status' => 'error',
                        'message' => 'Phiếu hoàn đã tồn tại nhưng chưa đồng bộ được trạng thái điều chỉnh thuế.',
                    ];
                }
                return;
            }
        }

        $ledger_table      = $wpdb->prefix . 'local_ledger';
        $ledger_meta_table = self::table_name('TGS_TABLE_LOCAL_LEDGER_META', $wpdb->prefix . 'local_ledger_meta');
        $ledger_item_table = self::table_name('TGS_TABLE_LOCAL_LEDGER_ITEM', $wpdb->prefix . 'local_ledger_item');

        // ── Lấy thông tin phiếu bán gốc ──
        $sale = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_id, local_ledger_code, local_ledger_person_id
               FROM {$ledger_table}
              WHERE local_ledger_id = %d
                AND (is_deleted = 0 OR is_deleted IS NULL)",
            $sale_ledger_id
        ));

        if (!$sale) {
            $result = new WP_Error('sale_not_found', 'Không tìm thấy phiếu bán #' . $sale_ledger_id . '.');
            return;
        }

        $sale_code   = (string) $sale->local_ledger_code;
        $customer_id = intval($sale->local_ledger_person_id);

        // ── Nếu export_ledger_id chưa được truyền, tự tra cứu ──
        if ($export_ledger_id <= 0) {
            $el = $wpdb->get_row($wpdb->prepare(
                "SELECT local_ledger_id FROM {$ledger_table}
                  WHERE local_ledger_parent_id = %d
                    AND local_ledger_type = %d
                    AND (is_deleted = 0 OR is_deleted IS NULL)
                  ORDER BY local_ledger_id ASC LIMIT 1",
                $sale_ledger_id,
                self::ledger_type_sale()
            ));
            if (!$el) {
                $result = new WP_Error('export_ledger_not_found', 'Không tìm thấy phiếu xuất của đơn bán này.');
                return;
            }
            $export_ledger_id = intval($el->local_ledger_id);
        }

        // ── Tính đã-hoàn hiện tại để validate ──
        $already_returned = self::get_already_returned_qty($sale_ledger_id, $ledger_table, $ledger_item_table);

        // ── Lấy thông tin items gốc để validate và lấy is_tracking ──
        $source_item_ids  = array_map(fn($i) => intval($i['source_item_id'] ?? 0), $return_items);
        $source_item_ids  = array_filter($source_item_ids, fn($id) => $id > 0);
        if (empty($source_item_ids)) {
            $result = new WP_Error('no_valid_source_items', 'Không có source_item_id hợp lệ.');
            return;
        }

        $id_placeholders = implode(',', array_fill(0, count($source_item_ids), '%d'));
        $original_items_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT local_ledger_item_id, local_product_name_id, local_product_sku, global_product_name_id, quantity, price, is_tracking, list_product_lots,
               local_ledger_item_discount_amount,
               local_ledger_item_price_after_discount,
               local_ledger_item_tax_percent,
               local_ledger_item_is_kct,
               local_ledger_item_tax_amount,
               local_ledger_item_unit_name,
               local_ledger_item_unit_ratio,
               local_ledger_item_meta
               FROM {$ledger_item_table}
              WHERE local_ledger_item_id IN ($id_placeholders)
                AND local_ledger_id = %d
                AND (is_deleted = 0 OR is_deleted IS NULL)",
            ...[...$source_item_ids, $export_ledger_id]
        ));

        $original_map = [];
        foreach ($original_items_rows as $r) {
            $original_map[intval($r->local_ledger_item_id)] = $r;
        }

        // ── Validate từng dòng hoàn ──
        $seen_source_ids = [];
        foreach ($return_items as $ri) {
            $src_id     = intval($ri['source_item_id'] ?? 0);
            $return_qty = floatval($ri['return_qty'] ?? 0);

            if ($return_qty <= 0) {
                $result = new WP_Error('invalid_qty', "Số lượng hoàn phải > 0 (item #{$src_id}).");
                return;
            }

            if (isset($seen_source_ids[$src_id])) {
                $result = new WP_Error('duplicate_source_item', "Dòng hàng #{$src_id} bị gửi trùng trong yêu cầu hoàn.");
                return;
            }
            $seen_source_ids[$src_id] = true;

            $orig = $original_map[$src_id] ?? null;
            if (!$orig) {
                $result = new WP_Error('item_not_found', "Không tìm thấy dòng hàng #{$src_id} trong phiếu xuất.");
                return;
            }

            $sold_qty      = floatval($orig->quantity);
            $returned_so_far = floatval($already_returned[$src_id] ?? 0);
            $remaining     = $sold_qty - $returned_so_far;

            if ($return_qty > $remaining + 0.001) {
                $result = new WP_Error(
                    'over_return',
                    "Dòng hàng #{$src_id}: số lượng hoàn ({$return_qty}) vượt quá số còn được hoàn ({$remaining})."
                );
                return;
            }
        }

        if (!self::ensure_money_model()) {
            $result = new WP_Error('money_model_missing', 'Không tải được mô hình tính tiền chuẩn TGS_POS_Money.');
            return;
        }

        /*
         * Chốt toàn bộ tiền từ dòng bán gốc TRƯỚC transaction. Không dùng price
         * do trình duyệt gửi lên: request có thể cũ hoặc bị sửa thủ công.
         *
         * Dòng hoàn vẫn tuân thủ đúng 5 cột gốc:
         * quantity · price trước CK/trước thuế · CK cả dòng · thuế suất · tiền thuế.
         */
        $return_money_map = [];
        $total_return_amount = 0.0;
        foreach ($return_items as $ri) {
            $src_id = intval($ri['source_item_id'] ?? 0);
            $return_qty = floatval($ri['return_qty'] ?? 0);
            $orig = $original_map[$src_id];
            $source_qty = floatval($orig->quantity ?? 0);
            $ratio = $source_qty > 0 ? min(1.0, $return_qty / $source_qty) : 0.0;
            $return_discount = max(0.0, floatval($orig->local_ledger_item_discount_amount ?? 0) * $ratio);
            $line = TGS_POS_Money::line(
                $return_qty,
                floatval($orig->price ?? 0),
                $return_discount,
                floatval($orig->local_ledger_item_tax_percent ?? 0)
            );

            /*
             * ─── TIỀN HOÀN NEO VÀO TIỀN THUẾ ĐÃ LƯU CỦA DÒNG BÁN ────────────
             *
             * Lúc bán, POS chốt tiền dòng theo:
             *     thành tiền = làm_tròn( tiền hàng sau CK + TIỀN THUẾ ĐÃ LƯU )
             *
             * Nếu ở đây tính lại thuế từ thuế suất (TGS_POS_Money::refund →
             * `thanh_tien`) thì hai cách chênh 1đ mỗi khi chiết khấu có phần lẻ:
             * hàng 450.000 giảm còn 430.000, màn hoàn hiện 430.000 mà phiếu lưu
             * 429.999 — trả thiếu khách 1đ và sổ quỹ lệch. Đã xảy ra thật.
             *
             * Đúng theo mo-hinh-tien-va-bang-local-ledger-item.md, mục 4.4:
             * "Tiền hoàn của một dòng … đều suy từ tiền thuế đã lưu của dòng bán
             * gốc rồi nhân theo tỉ lệ hoàn — hoàn hết thì ra đúng con số của hoá
             * đơn gốc."
             *
             * Bản hiển thị (resolve_source_sale_item_unit_return_price) đã neo
             * đúng như vậy từ trước; chỗ LƯU này thì chưa — nên nhìn một số mà
             * lưu một số khác.
             */
            $stored_tax = max(0.0, floatval($orig->local_ledger_item_tax_amount ?? 0));
            $src_line = TGS_POS_Money::from_item($orig);
            $sale_line_total = $stored_tax > 0
                ? TGS_POS_Money::lam_tron_dong(floatval($src_line['tien_hang_sau_ck'] ?? 0) + $stored_tax)
                : TGS_POS_Money::lam_tron_dong(floatval($src_line['thanh_tien'] ?? 0));

            /*
             * ─── HOÀN LÀM NHIỀU ĐỢT VẪN PHẢI CỘNG ĐÚNG TIỀN BÁN ─────────────
             *
             * Không tính riêng đợt này rồi làm tròn, mà lấy HIỆU của hai mốc
             * luỹ kế: tiền hoàn tính tới hết đợt này, trừ đi tiền đã hoàn.
             *
             * Làm tròn riêng từng đợt thì phần lẻ rơi mất: đơn 1.330.000 hoàn
             * ba lần mỗi lần 1 cái → 443.333 × 3 = 1.329.999, thiếu khách 1đ so
             * với hoàn một lần. Lấy hiệu luỹ kế thì đợt cuối tự gánh phần lẻ và
             * tổng luôn khớp đúng tiền đã bán.
             */
            $prev_qty = min($source_qty, max(0.0, floatval($already_returned[$src_id] ?? 0)));
            $next_qty = min($source_qty, $prev_qty + $return_qty);

            $refunded_before = $source_qty > 0
                ? TGS_POS_Money::lam_tron_dong($sale_line_total * ($prev_qty / $source_qty))
                : 0.0;
            $refunded_after = $source_qty > 0
                ? TGS_POS_Money::lam_tron_dong($sale_line_total * ($next_qty / $source_qty))
                : 0.0;

            $refund_total = max(0.0, $refunded_after - $refunded_before);

            // Thuế của dòng hoàn cũng chia theo tỉ lệ từ thuế ĐÃ LƯU, không
            // tính lại — dòng hoá đơn điều chỉnh giảm phải khớp hoá đơn gốc.
            $refund_tax = $stored_tax > 0
                ? $stored_tax * $ratio
                : max(0.0, floatval($line['thue'] ?? 0));

            $return_money_map[$src_id] = [
                'price' => floatval($orig->price ?? 0),
                'discount_amount' => $return_discount,
                'tax_percent' => floatval($orig->local_ledger_item_tax_percent ?? 0),
                // Hoá đơn điều chỉnh giảm phải kê khai GIỐNG hoá đơn gốc —
                // gốc là KCT thì dòng hoàn cũng phải là KCT, không phải 0%.
                'is_kct' => (int) ($orig->local_ledger_item_is_kct ?? 0) === 1 ? 1 : 0,
                'tax_amount' => $refund_tax,
                'price_after_discount' => max(0.0, floatval($line['don_gia_gui_thue'] ?? 0)),
                'unit_price_after_tax' => $return_qty > 0 ? $refund_total / $return_qty : 0.0,
                'total' => $refund_total,
            ];

            /*
             * Tiền hoàn phải TRÒN ĐỒNG THEO TỪNG DÒNG rồi mới cộng — đúng quy
             * tắc ở mo-hinh-tien-va-bang-local-ledger-item.md, mục 2. Cộng thô
             * rồi để nguyên thì phiếu chi ghi 45.999,5926đ, quầy trả tay tròn
             * số nên quỹ không bao giờ khớp.
             */
            $total_return_amount += $refund_total;
        }

        // ═════════════════════════════════════════════════════════════════════
        // BẮT ĐẦU TRANSACTION
        // ═════════════════════════════════════════════════════════════════════
        $wpdb->query('START TRANSACTION');

        try {
            $now         = current_time('mysql');
            $return_code = self::generate_return_code($sale_code); // Phiếu Hoàn Hàng

            // ── Tạo meta phiếu hoàn ──
            $meta_payload = [
                'source_sale_ledger_id' => $sale_ledger_id,
                'source_export_ledger_id' => $export_ledger_id,
                'source_sale_code'      => $sale_code,
                'return_reason'         => $reason,
                'idempotency_key'       => $idempotency_key,
                'created_via'           => 'pos_return',
            ];

            $meta_id_result = $wpdb->insert($ledger_meta_table, [
                'local_ledger_meta_value' => json_encode($meta_payload, JSON_UNESCAPED_UNICODE),
                'user_id'                 => $operator_id,
                'is_deleted'              => 0,
                'created_at'              => $now,
                'updated_at'              => $now,
            ]);

            if (!$meta_id_result) {
                throw new Exception('Không thể tạo meta phiếu hoàn.');
            }
            $meta_id = $wpdb->insert_id;

            // ── Tạo phiếu hoàn (header) — tổng đã được tính từ dòng bán gốc ──
            $return_ledger_data = [
                'local_ledger_code'         => $return_code,
                'local_ledger_title'        => 'Phiếu hoàn hàng ' . $return_code . ' (từ đơn bán ' . $sale_code . ')',
                'local_ledger_type'         => self::ledger_type_customer_return(),
                'local_ledger_note'         => $reason,
                'local_ledger_total_amount' => $total_return_amount,
                'local_ledger_person_id'    => $customer_id,
                'local_ledger_parent_id'    => $sale_ledger_id,
                'local_ledger_source'       => self::ledger_source_pos(),
                'local_ledger_meta_id'      => $meta_id,
                'local_ledger_status'        => $auto_complete
                    ? self::ledger_status_completed()
                    : self::ledger_status_pending(),
                'local_ledger_approver_status' => $auto_complete
                    ? self::approver_status_approved()
                    : self::approver_status_pending(),
                'local_ledger_approver_id'   => $auto_complete ? $operator_id : null,
                'user_id'                    => $operator_id,
                'is_deleted'                 => 0,
                'created_at'                 => $now,
                'updated_at'                 => $now,
            ];

            $return_ledger_insert = $wpdb->insert($ledger_table, $return_ledger_data);
            if (!$return_ledger_insert) {
                throw new Exception('Không thể tạo phiếu hoàn trong local_ledger.');
            }
            $return_ledger_id = $wpdb->insert_id;

            // ── Tạo từng dòng local_ledger_item. Tồn kho được API tính lại từ ledger. ──
            $created_item_ids = [];

            foreach ($return_items as $ri) {
                $src_id      = intval($ri['source_item_id']        ?? 0);
                $product_id  = intval($ri['local_product_name_id'] ?? $original_map[$src_id]->local_product_name_id ?? 0);
                $return_qty  = floatval($ri['return_qty']          ?? 0);
                $is_tracking = intval($ri['is_tracking']           ?? $original_map[$src_id]->is_tracking ?? 1);
                $lot_ids     = is_array($ri['lot_ids_to_return']   ?? null) ? array_map('intval', $ri['lot_ids_to_return']) : [];
                $exp_date    = !empty($ri['exp_date'])             ? sanitize_text_field($ri['exp_date']) : null;
                $orig_sku   = $original_map[$src_id]->local_product_sku ?? '';
                $orig_global_pid = intval($original_map[$src_id]->global_product_name_id ?? 0);
                $source_item_meta = self::resolve_source_sale_item_meta($original_map[$src_id] ?? null);
                $money = $return_money_map[$src_id];
                $source_price = $money['price'];
                $return_discount = $money['discount_amount'];
                $return_line_tax = $money['tax_amount'];
                $source_unit_price_after_discount = $money['price_after_discount'];
                $unit_price_after_tax = $money['unit_price_after_tax'];

                /*
                 * Chép ĐƠN VỊ BÁN từ dòng gốc sang dòng hoàn.
                 *
                 * Trước đây không chép: bán 1 Vỉ_4 rồi hoàn thì dòng hoàn chỉ
                 * còn "3" trơ trọi, báo cáo bỏ trống cột ĐVT và SL ĐVMR — nhìn
                 * không biết hoàn theo đơn vị gì.
                 *
                 * SL theo ĐVMR có thể ra số lẻ khi hoàn một phần (hoàn 3 hộp
                 * của vỉ 4 thì bằng 0,75 vỉ). Đó là sự thật của nghiệp vụ, ghi
                 * đúng còn hơn bỏ trống.
                 */
                $source_unit_name  = (string) ($original_map[$src_id]->local_ledger_item_unit_name ?? '');
                $source_unit_ratio = max(1.0, (float) ($original_map[$src_id]->local_ledger_item_unit_ratio ?? 1));

                // Meta đảm bảo truy vết về dòng gốc
                $item_meta = [
                    'source_ledger_item_id'  => $src_id,
                    'source_export_ledger_id' => $export_ledger_id,
                    'source_sale_code'        => $sale_code,
                    'return_reason'           => $reason,
                    'return_type'             => 'pos_return',
                    'operator_id'             => $operator_id,
                    'unit_price_after_tax'    => $unit_price_after_tax,
                    'price_after_tax'         => $unit_price_after_tax,
                    'source_unit_price_after_discount' => $source_unit_price_after_discount,
                    'source_unit_tax'         => $return_qty > 0 ? $return_line_tax / $return_qty : 0,
                    'source_discount_type'    => $source_item_meta['discount_type'] ?? '',
                    'source_discount_value'   => floatval($source_item_meta['discount_value'] ?? 0),
                    'source_discount_amount'  => floatval($source_item_meta['discount_amount'] ?? 0),
                ];

                $item_insert_data = [
                    'local_ledger_id'         => $return_ledger_id,
                    'local_product_name_id'   => $product_id,
                    'global_product_name_id'  => $orig_global_pid,
                    'local_product_sku'       => $orig_sku,
                    'quantity'                => $return_qty,
                    // Giá gốc trước CK, trước thuế của 1 ĐVCB — giống dòng bán.
                    'price'                   => $source_price,
                    // Chiết khấu trước thuế của phần số lượng được hoàn (cả dòng).
                    'local_ledger_item_discount_amount' => $return_discount,
                    'local_ledger_item_tax_percent'     => $money['tax_percent'],
                    'local_ledger_item_is_kct'          => (int) ($money['is_kct'] ?? 0),
                    'local_ledger_item_tax_amount'      => $return_line_tax,
                    'local_ledger_item_unit_name'       => $source_unit_name,
                    'local_ledger_item_unit_ratio'      => $source_unit_ratio,
                    'local_ledger_item_unit_quantity'   => $return_qty / $source_unit_ratio,
                    'local_ledger_item_note'  => $reason,
                    'local_ledger_item_meta'  => json_encode($item_meta, JSON_UNESCAPED_UNICODE),
                    'local_ledger_item_type'  => self::ledger_type_return_item(),
                    'list_product_lots'       => !empty($lot_ids) ? json_encode($lot_ids, JSON_UNESCAPED_UNICODE) : null,
                    'exp_date'                => $exp_date,
                    'is_tracking'             => $is_tracking,
                    'user_id'                 => $operator_id,
                    'is_deleted'              => 0,
                    'created_at'              => $now,
                    'updated_at'              => $now,
                ];

                /*
                 * Vẫn ghi price_after_discount vì màn lịch sử đơn và hoá đơn điện tử
                 * còn đọc cột này. Các cột discount / discount_type /
                 * tax_amount_before_discount / discount_after_tax /
                 * discount_amount_after_tax đã NGỪNG ghi: suy ra được hoặc luôn rỗng.
                 */
                if (self::has_ledger_item_column('local_ledger_item_price_after_discount')) {
                    $item_insert_data['local_ledger_item_price_after_discount'] = $source_unit_price_after_discount;
                }

                $item_insert = $wpdb->insert($ledger_item_table, $item_insert_data);
                if (!$item_insert) {
                    throw new Exception("Không thể tạo dòng hoàn cho sản phẩm #{$product_id}.");
                }
                $created_item_ids[] = $wpdb->insert_id;

                // ── Tracking cần mở lại lot; non-tracking không cập nhật quantity local. ──
                if ($is_tracking === 1 && !empty($lot_ids)) {
                    self::reactivate_lots($lot_ids);
                }
            }

            // Cập nhật local_ledger_item_id (JSON) vào phiếu hoàn
            $wpdb->update(
                $ledger_table,
                ['local_ledger_item_id' => json_encode($created_item_ids, JSON_UNESCAPED_UNICODE)],
                ['local_ledger_id' => $return_ledger_id]
            );

            // ── Tạo phiếu chi (PC) để trừ tiền ra, gắn vào PHH ──
            // MẶC ĐỊNH KHÔNG tạo: kế toán muốn hoàn hàng KHÔNG chi tiền mặt trả khách ->
            // hệ thống ghi "còn nợ khách" (khớp HTsoft: không phiếu chi/MUAPTT; phần đổi trả
            // đã đối trừ ở đơn bán mới). CASE MỞ: filter trả true để chi tiền thật cho khách.
            $create_payment_out = (bool) apply_filters('tgs_pos_return_create_payment_out', false, $return_ledger_id, $return_code);
            if ($create_payment_out && $total_return_amount > 0) {
                $pc_code = self::generate_ticket_code('PC');
                $pc_meta_data = [
                    'receipt_method'         => $payment_method,
                    'return_code'            => $return_code,
                    'source_sale_code'       => $sale_code,
                    'source_sale_ledger_id'  => $sale_ledger_id,
                    'created_via'            => 'pos_return',
                ];
                $pc_meta_id_result = $wpdb->insert($ledger_meta_table, [
                    'local_ledger_meta_value' => json_encode($pc_meta_data, JSON_UNESCAPED_UNICODE),
                    'user_id'                 => $operator_id,
                    'is_deleted'              => 0,
                    'created_at'              => $now,
                    'updated_at'              => $now,
                ]);
                $pc_meta_id = $pc_meta_id_result ? $wpdb->insert_id : null;

                $pc_data = [
                    'local_ledger_code'         => $pc_code,
                    'local_ledger_title'        => 'Phiếu chi ' . $pc_code . ' (Hoàn tiền từ ' . $return_code . ')',
                    'local_ledger_type'         => self::ledger_type_payment(),
                    'local_ledger_note'         => 'Hoàn tiền đơn ' . $sale_code . ' — ' . $reason,
                    // Mang danh sách dòng hàng của phiếu hoàn (giống phiếu thu mang list dòng
                    // của phiếu bán — xem TGS_POS_Order_Handler). Trước để trống -> cột NULL.
                    'local_ledger_item_id'      => json_encode($created_item_ids, JSON_UNESCAPED_UNICODE),
                    'local_ledger_total_amount' => $total_return_amount,
                    'local_ledger_person_id'    => $customer_id,
                    'local_ledger_parent_id'      => $return_ledger_id,
                    'local_ledger_source'         => self::ledger_source_pos(),
                    'local_ledger_status'         => $auto_complete
                        ? self::ledger_status_completed()
                        : self::ledger_status_pending(),
                    'local_ledger_approver_status' => $auto_complete
                        ? self::approver_status_approved()
                        : self::approver_status_pending(),
                    'local_ledger_approver_id'    => $auto_complete ? $operator_id : null,
                    'user_id'                     => $operator_id,
                    'is_deleted'                  => 0,
                    'created_at'                  => $now,
                    'updated_at'                  => $now,
                ];
                if ($pc_meta_id) {
                    $pc_data['local_ledger_meta_id'] = $pc_meta_id;
                }
                $pc_insert = $wpdb->insert($ledger_table, $pc_data);
                if (!$pc_insert) {
                    throw new Exception('Không thể tạo phiếu chi hoàn tiền.');
                }
            }

            $wpdb->query('COMMIT');

            $result = [
                'return_ledger_id'   => $return_ledger_id,
                'return_code'        => $return_code,
                'sale_code'          => $sale_code,
                'total_return_amount' => $total_return_amount,
                'created_item_ids'   => $created_item_ids,
                'message'            => 'Phiếu hoàn ' . $return_code . ' đã được tạo thành công.',
            ];
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            $result = new WP_Error('commit_failed', $e->getMessage());
        }

        /*
         * Chỉ phát sự kiện sau khi transaction kho/tiền đã COMMIT. Plugin hóa
         * đơn có thể tạo outbox và gọi API, nhưng lỗi thuế không được rollback
         * một nghiệp vụ hoàn đã ghi sổ thành công.
         */
        if (is_array($result)) {
            try {
                do_action_ref_array('tgs_pos_return_committed', [&$result, $args]);
            } catch (Throwable $tax_error) {
                $result['tax_adjustment'] = [
                    'status' => 'error',
                    'message' => 'Hoàn kho/tiền đã xong nhưng chưa tạo được yêu cầu điều chỉnh thuế.',
                ];
                $result['message'] .= ' Hoàn kho/tiền đã xong nhưng chưa tạo được yêu cầu điều chỉnh thuế.';
            }
        }
    }

    // =========================================================================
    // STOCK HELPERS
    // =========================================================================

    /**
     * Re-activate các lot tracking: set local_product_lot_is_active = 1.
     * Chỉ re-activate những lot nào đang ở trạng thái inactive (0) hoặc pending (2).
     *
     * @param int[] $lot_ids  Mảng global_product_lot_id
     */
    private static function reactivate_lots(array $lot_ids)
    {
        global $wpdb;

        if (empty($lot_ids)) {
            return;
        }

        $lot_ids     = array_map('intval', $lot_ids);
        $placeholders = implode(',', array_fill(0, count($lot_ids), '%d'));
        $global_lots = self::table_name('TGS_TABLE_GLOBAL_PRODUCT_LOTS', $wpdb->base_prefix . 'global_product_lots');

        // Chỉ re-activate nếu chưa bị xóa và đang là inactive(0)/pending(2).
        // Không đụng vào các lot đã active (1) hoặc bị xóa.
        $wpdb->query($wpdb->prepare(
            "UPDATE {$global_lots}
                SET local_product_lot_is_active = 1,
                    updated_at = %s
              WHERE global_product_lot_id IN ($placeholders)
                AND local_product_lot_is_active IN (0, 2)
                AND (is_deleted = 0 OR is_deleted IS NULL)",
            ...[current_time('mysql'), ...$lot_ids]
        ));
    }

    // =========================================================================
    // IDEMPOTENCY HELPER
    // =========================================================================

    /**
     * Tìm return_ledger_id đã tạo trước đó với cùng idempotency_key.
     * Tìm trong local_ledger_meta của các phiếu hoàn con của sale_ledger_id.
     *
     * @param int    $sale_ledger_id
     * @param string $idempotency_key
     * @return int|null return_ledger_id nếu tìm thấy, null nếu không
     */
    private static function find_return_by_idempotency($sale_ledger_id, $idempotency_key)
    {
        global $wpdb;

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table   = self::table_name('TGS_TABLE_LOCAL_LEDGER_META', $wpdb->prefix . 'local_ledger_meta');

        $return_type = self::ledger_type_customer_return();
        $return_ledgers = $wpdb->get_results($wpdb->prepare(
            "SELECT l.local_ledger_id, l.local_ledger_meta_id
               FROM {$ledger_table} l
              WHERE l.local_ledger_parent_id = %d
                AND l.local_ledger_type = %d
                AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
              ORDER BY l.local_ledger_id ASC",
            $sale_ledger_id,
            $return_type
        ));

        foreach ($return_ledgers as $rl) {
            if (empty($rl->local_ledger_meta_id)) {
                continue;
            }
            $meta_raw = $wpdb->get_var($wpdb->prepare(
                "SELECT local_ledger_meta_value FROM {$meta_table}
                  WHERE local_ledger_meta_id = %d",
                intval($rl->local_ledger_meta_id)
            ));
            if (!$meta_raw) {
                continue;
            }
            $meta = @json_decode($meta_raw, true);
            if (isset($meta['idempotency_key']) && $meta['idempotency_key'] === $idempotency_key) {
                return intval($rl->local_ledger_id);
            }
        }

        return null;
    }
}

// Đăng ký hooks ngay khi file được include.
add_action('init', ['TGS_POS_Return_Service', 'register_hooks'], 999);
