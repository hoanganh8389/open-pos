<?php
/**
 * FAKE TỒN KHO — CÔNG CỤ CHO NGƯỜI TEST.
 *
 * ── VÌ SAO CÓ ───────────────────────────────────────────────────────────────
 *
 * Đội test cần hàng trong kho để thử bán, thử khuyến mãi, thử hoàn. Nhưng shop
 * test toàn mã tồn 0 hoặc âm, muốn thử một luồng phải đi tạo phiếu nhập tay
 * từng mã — mất cả buổi và chẳng liên quan gì tới thứ đang cần test.
 *
 * Nút này tạo MỘT PHIẾU NHẬP ĐIỀU CHỈNH kéo tồn của loạt mã lên một con số
 * (mặc định 100). Nhấn mạnh: đây KHÔNG phải sửa thẳng vào cột tồn — tồn của
 * POS luôn tính từ sổ `local_ledger_item`, nên muốn tăng tồn thì chỉ có một
 * đường duy nhất là ghi thêm một phiếu nhập, y như nghiệp vụ thật. Nhờ vậy dữ
 * liệu vẫn nhất quán: xem sổ kho thấy đúng phiếu đó, muốn bỏ thì xoá phiếu.
 *
 * ── AN TOÀN ─────────────────────────────────────────────────────────────────
 *
 * Ghi thêm tồn ảo vào một shop đang bán thật là làm hỏng số liệu kho. Nên:
 *   • Phải nhập đúng mật khẩu mới tạo được (xem PASSWORD bên dưới).
 *   • Phiếu ghi rõ tiêu đề "FAKE TỒN (TEST)" và note, nhìn sổ là biết ngay
 *     phiếu nào do công cụ này sinh ra.
 *   • Chỉ NÂNG tồn lên mức đích, không bao giờ hạ xuống — không xoá dữ liệu.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TGS_POS_Global_Products')) {
    $pos_global_products_file = dirname(__DIR__) . '/class-tgs-pos-global-products.php';
    if (file_exists($pos_global_products_file)) {
        require_once $pos_global_products_file;
    }
}

class TGS_POS_Ajax_Fake_Stock
{
    /**
     * Mật khẩu mở khoá nút tạo.
     *
     * Cố ý để ngay trong mã nguồn: đây là chốt chặn chống bấm nhầm cho người
     * test, không phải cơ chế bảo mật. Ai đọc được mã nguồn thì cũng đã sửa
     * được DB rồi.
     */
    const PASSWORD = 'Tgs@123';

    /** Tồn mục tiêu mặc định khi không truyền gì */
    const DEFAULT_TARGET = 100;

    public static function init()
    {
        add_action('wp_ajax_tgs_pos_fake_stock_products', [__CLASS__, 'products']);
        add_action('wp_ajax_tgs_pos_fake_stock_search', [__CLASS__, 'search']);
        add_action('wp_ajax_tgs_pos_fake_stock_create', [__CLASS__, 'create']);
    }

    private static function guard()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');
    }

    private static function ledger_item_table()
    {
        global $wpdb;
        return defined('TGS_TABLE_LOCAL_LEDGER_ITEM')
            ? TGS_TABLE_LOCAL_LEDGER_ITEM
            : $wpdb->prefix . 'local_ledger_item';
    }

    private static function ledger_table()
    {
        global $wpdb;
        return defined('TGS_TABLE_LOCAL_LEDGER')
            ? TGS_TABLE_LOCAL_LEDGER
            : $wpdb->prefix . 'local_ledger';
    }

    /**
     * Danh sách mã hàng shop này ĐÃ TỪNG giao dịch, kèm tồn hiện tại.
     *
     * Lấy từ chính `local_ledger_item` vì đó đúng là "hàng của shop này": mã
     * nào từng nhập/bán ở đây thì mới có ý nghĩa để fake tồn. Danh mục global
     * có hàng chục nghìn mã, đổ hết ra thì không ai chọn nổi.
     */
    public static function products()
    {
        self::guard();

        global $wpdb;
        $item_table = self::ledger_item_table();

        $skus = $wpdb->get_col(
            "SELECT DISTINCT local_product_sku
               FROM {$item_table}
              WHERE local_product_sku IS NOT NULL
                AND TRIM(local_product_sku) <> ''
                AND (is_deleted = 0 OR is_deleted IS NULL)
              ORDER BY local_product_sku ASC
              LIMIT 500"
        );
        $skus = array_values(array_filter(array_map('trim', (array) $skus)));

        wp_send_json_success([
            'items' => self::describe_skus($skus),
            'target_default' => self::DEFAULT_TARGET,
        ]);
    }

    /**
     * Tìm mã hàng ngoài danh sách sẵn có.
     *
     * Danh sách mặc định chỉ gồm hàng shop đã từng giao dịch. Muốn test một mã
     * hoàn toàn mới — hàng sắp về, hàng vừa khai danh mục — thì phải tra được
     * trong danh mục chung, nên dùng luôn ô tìm y như lúc bán.
     */
    public static function search()
    {
        self::guard();

        $keyword = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
        if (trim($keyword) === '' || !class_exists('TGS_POS_Global_Products')) {
            wp_send_json_success(['items' => []]);
        }

        $products = TGS_POS_Global_Products::search_products($keyword, 30, [
            'parent_only' => true,
            'blog_id' => get_current_blog_id(),
        ]);

        $skus = [];
        foreach ($products as $product) {
            $sku = trim((string) ($product['global_product_sku'] ?? ''));
            if ($sku !== '') {
                $skus[] = $sku;
            }
        }

        wp_send_json_success(['items' => self::describe_skus($skus)]);
    }

    /** Ghép tên + ĐVT + tồn hiện tại cho danh sách SKU */
    private static function describe_skus(array $skus)
    {
        $skus = array_values(array_unique(array_filter(array_map('trim', $skus))));
        if (empty($skus) || !class_exists('TGS_POS_Global_Products')) {
            return [];
        }

        $products = TGS_POS_Global_Products::get_products_by_skus($skus, get_current_blog_id());

        $out = [];
        foreach ($skus as $sku) {
            $product = $products[$sku] ?? null;
            if (!$product) {
                continue; // mã không còn trong danh mục thì bỏ, fake vào cũng vô nghĩa
            }

            $out[] = [
                'sku'   => $sku,
                'name'  => (string) ($product['global_product_name'] ?? ''),
                'unit'  => (string) ($product['global_product_unit'] ?? ''),
                'stock' => (float) ($product['actual_stock'] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * Tạo phiếu nhập điều chỉnh kéo tồn lên mức đích.
     */
    public static function create()
    {
        self::guard();

        $password = (string) ($_POST['password'] ?? '');
        if (!hash_equals(self::PASSWORD, $password)) {
            wp_send_json_error(['message' => 'Mật khẩu không đúng.'], 403);
        }

        $skus = json_decode(wp_unslash((string) ($_POST['skus'] ?? '[]')), true);
        $skus = is_array($skus) ? array_values(array_unique(array_filter(array_map('trim', $skus)))) : [];
        if (empty($skus)) {
            wp_send_json_error(['message' => 'Chưa chọn mã hàng nào để fake tồn.']);
        }

        $target = (float) ($_POST['target'] ?? self::DEFAULT_TARGET);
        if ($target <= 0) {
            $target = self::DEFAULT_TARGET;
        }

        $rows = self::describe_skus($skus);
        if (empty($rows)) {
            wp_send_json_error(['message' => 'Không tìm thấy mã hàng nào hợp lệ trong danh mục.']);
        }

        /*
         * CHỈ NÂNG LÊN, không hạ xuống. Mã đang tồn 150 mà đích là 100 thì bỏ
         * qua — công cụ này để có hàng mà test, không phải để chỉnh kho.
         */
        $need = [];
        foreach ($rows as $row) {
            $missing = $target - (float) $row['stock'];
            if ($missing > 0) {
                $row['add'] = $missing;
                $need[] = $row;
            }
        }

        if (empty($need)) {
            wp_send_json_success([
                'created' => 0,
                'message' => 'Mọi mã đã chọn đều có tồn từ ' . (int) $target . ' trở lên, không cần fake thêm.',
            ]);
        }

        $result = self::write_ledger($need, $target);
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }

        wp_send_json_success([
            'created'     => count($need),
            'ledger_code' => $result['ledger_code'],
            'message'     => 'Đã tạo phiếu ' . $result['ledger_code'] . ' — nâng tồn ' . count($need)
                . ' mã hàng lên ' . (int) $target . '.',
        ]);
    }

    /** Ghi phiếu nhập + các dòng hàng, đúng cách nghiệp vụ thật vẫn ghi */
    private static function write_ledger(array $rows, $target)
    {
        global $wpdb;

        $now = current_time('mysql');
        $operator_id = get_current_user_id();
        $code = 'FAKE-' . current_time('Ymd-His') . '-' . wp_rand(100, 999);

        $note = 'FAKE TỒN (TEST) — nâng tồn lên ' . (int) $target . ' cho ' . count($rows) . ' mã hàng.';

        $ok = $wpdb->insert(self::ledger_table(), [
            'local_ledger_code' => $code,
            'local_ledger_title' => 'FAKE TỒN (TEST) ' . $code,
            'local_ledger_type' => defined('TGS_LEDGER_TYPE_PURCHASE') ? (int) TGS_LEDGER_TYPE_PURCHASE : 1,
            'local_ledger_note' => $note,
            'local_ledger_total_amount' => 0,
            'local_ledger_person_id' => 0,
            'local_ledger_status' => 1,
            /*
             * PHẢI là 1. Tồn kho realtime (TGS_POS_Realtime_Inventory) chỉ cộng
             * các phiếu có local_ledger_approver_status = 1; để 0 thì phiếu vẫn
             * nằm trong sổ nhưng tồn không nhúc nhích, và người test sẽ tưởng
             * công cụ hỏng.
             */
            'local_ledger_approver_status' => 1,
            'local_ledger_approver_id' => $operator_id,
            'user_id' => $operator_id,
            'is_deleted' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if (!$ok) {
            return new WP_Error('fake_ledger_failed', 'Không tạo được phiếu nhập fake.');
        }

        $ledger_id = (int) $wpdb->insert_id;
        $item_table = self::ledger_item_table();
        $item_ids = [];

        foreach ($rows as $row) {
            $product = TGS_POS_Global_Products::get_product($row['sku'], 'sku', get_current_blog_id());
            $product_id = (int) ($product['global_product_name_id'] ?? 0);
            if ($product_id <= 0) {
                continue;
            }

            $inserted = $wpdb->insert($item_table, [
                'local_ledger_id' => $ledger_id,
                'local_product_name_id' => $product_id,
                'global_product_name_id' => $product_id,
                'local_product_sku' => $row['sku'],
                'quantity' => $row['add'],
                'price' => 0,
                'local_ledger_item_unit_quantity' => $row['add'],
                'local_ledger_item_unit_ratio' => 1,
                'local_ledger_item_unit_name' => $row['unit'],
                'local_ledger_item_note' => 'Fake tồn cho test',
                'local_ledger_item_meta' => wp_json_encode([
                    'sku' => $row['sku'],
                    'created_via' => 'pos_fake_stock',
                    'stock_before' => $row['stock'],
                    'target' => $target,
                ], JSON_UNESCAPED_UNICODE),
                // type 1 = NHẬP: đây là chiều duy nhất làm tồn tăng lên
                'local_ledger_item_type' => defined('TGS_LEDGER_TYPE_PURCHASE') ? (int) TGS_LEDGER_TYPE_PURCHASE : 1,
                'local_ledger_item_gift_type' => 0,
                'is_tracking' => 0,
                'user_id' => $operator_id,
                'is_deleted' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($inserted) {
                $item_ids[] = (int) $wpdb->insert_id;
            }
        }

        if (empty($item_ids)) {
            return new WP_Error('fake_items_failed', 'Không ghi được dòng hàng nào cho phiếu fake.');
        }

        return ['ledger_id' => $ledger_id, 'ledger_code' => $code];
    }
}

TGS_POS_Ajax_Fake_Stock::init();
