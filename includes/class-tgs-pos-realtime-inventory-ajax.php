<?php
/**
 * TGS POS Realtime Inventory AJAX Handler
 *
 * AJAX endpoints để frontend lấy tồn kho realtime
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/class-tgs-pos-realtime-inventory.php';

class TGS_POS_Realtime_Inventory_Ajax {

    public static function init() {
        add_action('wp_ajax_tgs_pos_get_realtime_inventory', [__CLASS__, 'get_realtime_inventory']);
        add_action('wp_ajax_tgs_pos_get_sku_stock', [__CLASS__, 'get_sku_stock']);
        add_action('wp_ajax_tgs_pos_get_stock_for_skus', [__CLASS__, 'get_stock_for_skus']);
        add_action('wp_ajax_tgs_pos_get_snapshot_info', [__CLASS__, 'get_snapshot_info']);
    }

    /**
     * Lấy TỒN + GIÁ + ĐVT realtime cho một danh sách SKU đang hiển thị.
     * - Tồn: từ TGS_POS_Realtime_Inventory (tính từ ledger).
     * - Giá/ĐVT: từ bảng quy đổi HTSoft (ưu tiên ĐVT lớn ratio>1 nhỏ nhất, có giá).
     * Chỉ query cho ~50-100 SKU đang hiển thị nên nhẹ.
     */
    public static function get_stock_for_skus() {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $raw = isset($_POST['skus']) ? wp_unslash($_POST['skus']) : '[]';
        $skus = json_decode($raw, true);
        if (!is_array($skus) || empty($skus)) {
            wp_send_json_success(['inventory' => (object) []]);
        }

        // Giới hạn số lượng để tránh payload quá lớn
        $skus = array_slice(array_values(array_unique(array_filter(array_map('sanitize_text_field', $skus)))), 0, 100);
        if (empty($skus)) {
            wp_send_json_success(['inventory' => (object) []]);
        }

        $blog_id = get_current_blog_id();

        // skip_stock=1: bước kiểm giỏ lúc bấm THANH TOÁN — KHÔNG tính tồn (kể cả truy vấn tồn HTsoft),
        // vì create_order đã CHỐT TỒN LẦN CUỐI dưới khoá (TGS_POS_Order_Handler::stock_shortages).
        // Vẫn trả thuế / giá / ĐVT / cờ cấm bán như thường.
        $skip_stock = isset($_POST['skip_stock']) && (int) $_POST['skip_stock'] === 1;

        // 1) Tồn realtime — CHỈ query cho các SKU này (nhẹ, không tính cả 20k kho)
        $inv = $skip_stock ? [] : TGS_POS_Realtime_Inventory::get_inventory_for_skus($skus, $blog_id);

        // 1b) NGUỒN TỒN theo cấu hình module 'inventory_by_item' (Nguồn dữ liệu module):
        //     shop BẬT ĐẨY -> đè qty bằng TỒN HTsoft (gốc); lỗi/tắt đẩy/chế độ local -> giữ tồn local.
        if (!$skip_stock && class_exists('TGS_POS_HTsoft_Invoice_Push')) {
            $ht = TGS_POS_HTsoft_Invoice_Push::stock_via_registry($skus);
            if (is_array($ht)) {
                foreach ($ht as $sku => $ton) {
                    if (!isset($inv[$sku]) || !is_array($inv[$sku])) {
                        $inv[$sku] = [];
                    }
                    $inv[$sku]['qty'] = (float) $ton;
                }
            }
        }

        // 2) Giá + ĐVT từ bảng quy đổi (chỉ cho các SKU này)
        $price_map = self::get_price_unit_map($skus);

        // 3) Thuế suất theo catalog — để giỏ hàng luôn cầm số mới nhất: quản trị
        //    vừa khai thuế cho mã đang nằm trong giỏ thì lần kiểm tra trước khi
        //    thanh toán tự mở khoá, không bắt thu ngân xoá dòng thêm lại.
        $tax_map = self::get_tax_map($skus);

        // 4) GĐ2 — overlay GIÁ HTsoft cho DÒNG ĐANG HIỆN khi tìm kiếm (live=1).
        //    KHÔNG lấy TÊN/THUẾ ở đây: đã cache sẵn lúc vào trang (GĐ3 warm) + kiểm lại lúc
        //    chốt thanh toán → search chỉ cần TỒN realtime + GIÁ (nhẹ, đỡ 1 truy vấn HTsoft).
        //    Chỉ ĐỌC HTsoft (không writeback). Lỗi/tắt đẩy → giữ giá local (tham khảo).
        $ht_price = null;
        $live = isset($_POST['live']) && (int) $_POST['live'] === 1;
        if ($live && class_exists('TGS_POS_HTsoft_Invoice_Push')
            && method_exists('TGS_POS_HTsoft_Invoice_Push', 'htsoft_prices')) {
            $ht_price = TGS_POS_HTsoft_Invoice_Push::htsoft_prices($skus);
        }

        // 5) Loại mặt hàng HTsoft (MHTID=5 = cấm bán) — bước kiểm giỏ trước thanh toán tự loại dòng.
        $htsoft_flags = class_exists('TGS_POS_Material_Policy')
            ? TGS_POS_Material_Policy::htsoft_flags_for_skus($skus)
            : [];

        $result = [];
        foreach ($skus as $sku) {
            $row = $skip_stock
                ? ['stock_skipped' => 1]
                : ['qty' => isset($inv[$sku]) ? round($inv[$sku]['qty'], 2) : 0];
            if (isset($htsoft_flags[$sku])) {
                $row['htsoft_type'] = $htsoft_flags[$sku]['type'];
            }
            if (array_key_exists($sku, $tax_map)) {
                $row['tax'] = $tax_map[$sku] === null ? 0 : $tax_map[$sku];
                $row['tax_missing'] = $tax_map[$sku] === null ? 1 : 0;
            }
            if (isset($price_map[$sku])) {
                $row['large_unit'] = $price_map[$sku]['large_unit'];
                $row['large_unit_price'] = $price_map[$sku]['large_unit_price'];
                $row['large_unit_ratio'] = $price_map[$sku]['large_unit_ratio'];
                $row['price'] = $price_map[$sku]['price'];
            }

            // Overlay HTsoft (tham khảo): CHỈ giá ĐVT bán đang hiện (tên/thuế đã cache lúc load).
            if (is_array($ht_price) && !empty($row['large_unit'])
                && isset($ht_price[$sku]) && is_array($ht_price[$sku])
                && array_key_exists($row['large_unit'], $ht_price[$sku])
                && $ht_price[$sku][$row['large_unit']] !== null) {
                $row['large_unit_price'] = (float) $ht_price[$sku][$row['large_unit']];
                $row['price_source'] = 'htsoft';
            }

            $result[$sku] = $row;
        }

        wp_send_json_success(['inventory' => $result]);
    }

    /**
     * Thuế suất của từng SKU theo danh mục sản phẩm.
     *
     * NULL trong mảng trả về nghĩa là CHƯA KHAI — khác hẳn thuế suất 0% (hàng
     * miễn thuế). POS chặn ra đơn với mã chưa khai, xem TGS_POS_Ajax_Order.
     *
     * @return array [sku => float|null]
     */
    private static function get_tax_map(array $skus) {
        global $wpdb;

        if (empty($skus)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($skus), '%s'));
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT global_product_sku, global_product_tax
                 FROM wp_global_product_name
                 WHERE global_product_sku IN ({$placeholders})",
                ...array_values($skus)
            ),
            ARRAY_A
        );

        $map = [];
        foreach ((array) $rows as $row) {
            $raw = $row['global_product_tax'] ?? null;
            $map[(string) $row['global_product_sku']] = ($raw === null || $raw === '')
                ? null
                : max(0.0, min(100.0, (float) $raw));
        }

        return $map;
    }

    /**
     * Lấy giá + ĐVT từ bảng quy đổi HTSoft cho danh sách SKU.
     * Ưu tiên ĐVT lớn (ratio>1) nhỏ nhất có giá; nếu không có thì ĐVT cơ bản (ratio=1) có giá.
     * @return array [sku => ['large_unit','large_unit_price','large_unit_ratio','price']]
     */
    private static function get_price_unit_map(array $skus) {
        // Giá lấy theo BẢNG GIÁ của website + ĐVT bán chính (is_default_unit).
        // SKU không được khai trong bảng giá ⇒ không trả giá (POS để trống),
        // không rơi về giá bảng sản phẩm global.
        if (!class_exists('TGS_POS_Price_List')) {
            return [];
        }

        $pricing = TGS_POS_Price_List::pricing_for_skus($skus);

        $map = [];
        foreach ($pricing as $sku => $p) {
            if (empty($p['has_price']) && $p['sale_unit'] === null) {
                continue;
            }
            $map[$sku] = [
                'large_unit'       => (string) ($p['sale_unit'] ?? ''),
                'large_unit_price' => $p['sale_unit_price'] !== null ? (float) $p['sale_unit_price'] : 0.0,
                'large_unit_ratio' => (float) ($p['sale_unit_ratio'] ?? 0),
                // price = giá 1 ĐVT nhỏ nhất theo bảng giá
                'price'            => (float) $p['price'],
            ];
        }

        return $map;
    }

    /**
     * Lấy tồn kho realtime toàn bộ SKU
     * Response được cache 30s ở client để giảm tải server
     */
    public static function get_realtime_inventory() {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $blog_id = get_current_blog_id();
        $inventory = TGS_POS_Realtime_Inventory::get_all_inventory($blog_id);

        // Chuyển sang format dễ sử dụng cho JavaScript
        $result = [];
        foreach ($inventory as $sku => $data) {
            $result[$sku] = [
                'qty' => round($data['qty'], 2),
                'value' => round($data['value'], 2),
                'avg_cost' => round($data['avg_cost'], 2),
            ];
        }

        wp_send_json_success([
            'inventory' => $result,
            'total_skus' => count($result),
            'timestamp' => time(),
        ]);
    }

    /**
     * Lấy tồn kho của 1 SKU cụ thể (nhanh hơn)
     */
    public static function get_sku_stock() {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $sku = sanitize_text_field($_POST['sku'] ?? '');
        if ($sku === '') {
            wp_send_json_error(['message' => 'SKU không được để trống']);
        }

        $blog_id = get_current_blog_id();
        $stock = TGS_POS_Realtime_Inventory::get_sku_inventory($sku, $blog_id);

        wp_send_json_success([
            'sku' => $sku,
            'qty' => round($stock['qty'], 2),
            'value' => round($stock['value'], 2),
            'avg_cost' => round($stock['avg_cost'], 2),
            'timestamp' => time(),
        ]);
    }

    /**
     * Lấy thông tin về snapshot gần nhất
     */
    public static function get_snapshot_info() {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $blog_id = get_current_blog_id();
        $metadata = TGS_POS_Realtime_Inventory::get_snapshot_metadata($blog_id);

        if (!$metadata) {
            wp_send_json_error(['message' => 'Chưa có dữ liệu rollup']);
        }

        wp_send_json_success([
            'snapshot_date' => $metadata['rollup_date'],
            'total_skus' => $metadata['total_skus'],
            'rollup_version' => $metadata['rollup_version'],
            'is_fresh' => (strtotime($metadata['rollup_date']) >= strtotime('-1 day')),
        ]);
    }
}

// Register AJAX handlers
TGS_POS_Realtime_Inventory_Ajax::init();
