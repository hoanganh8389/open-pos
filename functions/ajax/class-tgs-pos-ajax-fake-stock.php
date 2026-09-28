<?php
/**
 * ĐIỀU CHỈNH TỒN KHO (TEST) — CÔNG CỤ CHO NGƯỜI TEST.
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
 *   • Phiếu ghi rõ tiêu đề "Điều chỉnh tồn kho (test)" và note, nhìn sổ là
 *     biết ngay phiếu nào do công cụ này sinh ra.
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
     * nào từng nhập/bán ở đây thì mới có ý nghĩa để nâng tồn. Danh mục global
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
                continue; // mã không còn trong danh mục thì bỏ, nâng tồn cũng vô nghĩa
            }

            $out[] = [
                'sku'   => $sku,
                'name'  => (string) ($product['global_product_name'] ?? ''),
                'unit'  => class_exists('TGS_POS_Price_List') && method_exists('TGS_POS_Price_List', 'base_unit_for_sku')
                    ? TGS_POS_Price_List::base_unit_for_sku($sku, (string) ($product['global_product_unit'] ?? ''))
                    : (string) ($product['global_product_unit'] ?? ''),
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
            wp_send_json_error(['message' => 'Chưa chọn mã hàng nào để điều chỉnh tồn.']);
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
                'message' => 'Mọi mã đã chọn đều có tồn từ ' . (int) $target . ' trở lên, không cần điều chỉnh thêm.',
            ]);
        }

        $result = self::write_ledger($need, $target);
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }

        /*
         * Báo số dòng THỰC SỰ ghi được, không phải số mã đã chọn. Mã bị loại vì
         * không còn trong danh mục thì không có hàng nào vào kho — báo theo số
         * đã chọn là nói dối người test rồi họ đi tìm hàng không có.
         */
        $written = (int) ($result['written'] ?? 0);

        wp_send_json_success([
            'created'     => $written,
            'ledger_code' => $result['ledger_code'],
            'message'     => 'Đã tạo phiếu ' . $result['ledger_code'] . ' — nâng tồn ' . $written
                . ' mã hàng lên ' . (int) $target . '.',
        ]);
    }

    /** Lỗi MySQL gần nhất, để hiện thẳng cho người test thay vì bắt đi mò log */
    private static function db_error_hint()
    {
        global $wpdb;

        $error = trim((string) $wpdb->last_error);

        return $error === '' ? '' : ' (' . $error . ')';
    }

    /** Ghi phiếu nhập + các dòng hàng, đúng cách nghiệp vụ thật vẫn ghi */
    private static function write_ledger(array $rows, $target)
    {
        global $wpdb;

        $now = current_time('mysql');
        $operator_id = get_current_user_id();
        $code = 'DCTEST-' . current_time('Ymd-His') . '-' . wp_rand(100, 999);

        $note = 'ĐIỀU CHỈNH TỒN (TEST) — nâng tồn lên ' . (int) $target . ' cho ' . count($rows) . ' mã hàng.';

        $ok = $wpdb->insert(self::ledger_table(), [
            'local_ledger_code' => $code,
            'local_ledger_title' => 'Điều chỉnh tồn kho (test) ' . $code,
            'local_ledger_type' => defined('TGS_LEDGER_TYPE_PURCHASE') ? (int) TGS_LEDGER_TYPE_PURCHASE : 1,
            'local_ledger_note' => $note,
            'local_ledger_total_amount' => 0,
            /*
             * PHẢI là NULL, không được là 0. Bảng local_ledger có khoá ngoại
             * tgs_fk_ll_person trỏ sang local_ledger_person, mà không có ai mang
             * id 0 — ghi 0 là MySQL chặn thẳng. Phiếu này không có đối tác nào
             * cả nên để trống mới đúng nghĩa.
             */
            'local_ledger_person_id' => null,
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
            /*
             * Kèm luôn lỗi MySQL. Đây là công cụ nội bộ chạy trên nhiều shop có
             * lịch sử migration khác nhau — nuốt lỗi đi thì người test chỉ thấy
             * "không tạo được" và không ai lần ra được cột nào chặn.
             */
            return new WP_Error(
                'adjust_ledger_failed',
                'Không tạo được phiếu điều chỉnh tồn.' . self::db_error_hint()
            );
        }

        $ledger_id = (int) $wpdb->insert_id;
        $item_table = self::ledger_item_table();

        /*
         * Tra MỘT lần cho cả rổ. Gọi get_product() trong vòng lặp thì mỗi mã là
         * một lượt query sản phẩm + tồn + bảng giá — 476 mã là gần 1500 query,
         * đủ để chạm max_execution_time và chết giữa chừng khi phiếu đã tạo rồi.
         */
        $product_map = TGS_POS_Global_Products::get_products_by_skus(
            array_column($rows, 'sku'),
            get_current_blog_id()
        );

        $item_type = defined('TGS_LEDGER_TYPE_PURCHASE') ? (int) TGS_LEDGER_TYPE_PURCHASE : 1;
        $columns = [
            'local_ledger_id',
            'local_product_name_id',
            'global_product_name_id',
            'local_product_sku',
            'quantity',
            'price',
            'local_ledger_item_unit_quantity',
            'local_ledger_item_unit_ratio',
            'local_ledger_item_unit_name',
            'local_ledger_item_note',
            'local_ledger_item_meta',
            'local_ledger_item_type',
            'local_ledger_item_gift_type',
            'is_tracking',
            'user_id',
            'is_deleted',
            'created_at',
            'updated_at',
        ];
        $row_format = '(%d, %d, %d, %s, %f, %d, %f, %d, %s, %s, %s, %d, %d, %d, %d, %d, %s, %s)';

        $pending = [];
        $written = 0;

        /*
         * Gộp nhiều dòng vào một câu INSERT. Chọn 476 mã mà bắn 476 câu lệnh thì
         * riêng độ trễ mạng tới MySQL đã đủ chạm max_execution_time, và khi chết
         * giữa chừng thì phiếu đã nằm đó với nửa số hàng — tệ hơn là không tạo.
         */
        $flush = static function () use (&$pending, &$written, $wpdb, $item_table, $columns) {
            if (empty($pending)) {
                return;
            }

            $sql = 'INSERT INTO ' . $item_table . ' (' . implode(', ', $columns) . ') VALUES '
                . implode(', ', array_column($pending, 'sql'));
            $params = [];
            foreach ($pending as $entry) {
                $params = array_merge($params, $entry['values']);
            }

            $result = $wpdb->query($wpdb->prepare($sql, ...$params));
            if ($result) {
                $written += (int) $result;
            }

            $pending = [];
        };

        foreach ($rows as $row) {
            $product = $product_map[$row['sku']] ?? null;
            $product_id = (int) ($product['global_product_name_id'] ?? 0);
            if ($product_id <= 0) {
                continue;
            }

            $pending[] = [
                'sql' => $row_format,
                'values' => [
                    $ledger_id,
                    $product_id,
                    $product_id,
                    $row['sku'],
                    $row['add'],
                    0,
                    $row['add'],
                    1,
                    (string) $row['unit'],
                    'Điều chỉnh tồn (test)',
                    wp_json_encode([
                        'sku' => $row['sku'],
                        'created_via' => 'pos_fake_stock',
                        'stock_before' => $row['stock'],
                        'target' => $target,
                    ], JSON_UNESCAPED_UNICODE),
                    // type 1 = NHẬP: đây là chiều duy nhất làm tồn tăng lên
                    $item_type,
                    0,
                    0,
                    $operator_id,
                    0,
                    $now,
                    $now,
                ],
            ];

            if (count($pending) >= 100) {
                $flush();
            }
        }

        $flush();

        if ($written <= 0) {
            /*
             * Phiếu rỗng thì vô dụng mà vẫn nằm trong sổ kho gây nhiễu — dọn đi
             * luôn thay vì để lại rác cho người khác đi đoán.
             */
            $wpdb->delete(self::ledger_table(), ['local_ledger_id' => $ledger_id]);

            return new WP_Error(
                'adjust_items_failed',
                'Không ghi được dòng hàng nào cho phiếu điều chỉnh.' . self::db_error_hint()
            );
        }

        /*
         * local_ledger_item_id là danh sách JSON id các dòng hàng của phiếu —
         * mọi phiếu thật (bán, hoàn, chuyển kho, điều chỉnh xuất) đều ghi cột
         * này, các màn tra cứu đọc nó để dựng lại phiếu. Bỏ trống là phiếu nhìn
         * như không có hàng.
         *
         * Đọc ngược lại từ DB chứ không gom insert_id: câu INSERT gộp nhiều
         * VALUES chỉ trả về id ĐẦU TIÊN, suy ra các id sau bằng cách cộng dồn là
         * đặt cược vào việc auto_increment luôn liền mạch — không đúng khi có
         * phiên khác chen vào giữa.
         */
        $item_ids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
            "SELECT local_ledger_item_id FROM {$item_table}
              WHERE local_ledger_id = %d
              ORDER BY local_ledger_item_id ASC",
            $ledger_id
        )));

        $wpdb->update(
            self::ledger_table(),
            ['local_ledger_item_id' => wp_json_encode($item_ids, JSON_UNESCAPED_UNICODE)],
            ['local_ledger_id' => $ledger_id]
        );

        return [
            'ledger_id' => $ledger_id,
            'ledger_code' => $code,
            'written' => $written,
            'item_ids' => $item_ids,
        ];
    }
}

TGS_POS_Ajax_Fake_Stock::init();
