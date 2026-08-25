<?php

/**
 * TGS POS AJAX — TRA KHÁCH XUYÊN SHOP.
 *
 * ── CHỖ NÀY GIẢI QUYẾT CÁI GÌ ───────────────────────────────────────────────
 * Ô tìm khách ở quầy chỉ tra trong hồ sơ của CHÍNH shop đang đứng
 * (wp_<n>_local_ledger_person). Khách quen của shop bên cạnh gõ số vào là ra
 * "Không tìm thấy khách phù hợp" — nhân viên tạo hồ sơ mới, và mọi thứ hệ
 * thống đã biết về khách đó (mua gì, bao lâu một lần, sữa của bé mấy tháng)
 * coi như không tồn tại.
 *
 * Bốn endpoint, theo đúng thứ tự người bán hỏi:
 *
 *   1. search_all   — TÌM KHÁCH: một lượt gọi, trả cả khách của shop lẫn khách
 *                     toàn hệ thống. Đây là endpoint màn bán hàng dùng.
 *   2. lookup       — chỉ phần toàn hệ thống (mở modal từ chỗ khác)
 *   3. shop_orders  — ở shop đó khách mua những đơn nào? (đọc bản chụp)
 *   4. order_detail — mở hẳn một đơn, số gốc từ chính shop đã bán
 *
 * TÌM TRONG SHOP VẪN ĐỨNG TRƯỚC. Kết quả của shop mình hiện lên đầu như cũ;
 * phần toàn hệ thống nằm dưới, luôn có mặt để nhân viên xem khi cần chứ không
 * chỉ bật lên lúc tìm trong shop không ra.
 *
 * Toàn bộ phần đọc toàn hệ thống nằm ở TGS_Global_Customer_History (plugin
 * tgs_shop_management) — nơi sở hữu wp_global_customer_purchase và
 * wp_global_customer_directory. Ở đây chỉ là cửa AJAX cho màn bán hàng.
 *
 * Sau khi xem xong, nút "Bán tiếp" KHÔNG gọi endpoint riêng: nó dùng lại
 * `tgs_pos_save_customer` sẵn có để tạo hồ sơ khách tại shop này — đúng một
 * đường tạo khách, không đẻ thêm đường thứ hai lệch luật với đường cũ.
 *
 * Xem tgs_shop_management/docs/lich-su-mua-hang-toan-he-thong.md
 *
 * @package tgs_pos
 * @subpackage Functions\AJAX
 * @since 2026-08-25
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Ajax_Global_Customer
{
    public static function init()
    {
        // Tìm khách: MỘT lượt gọi, trả cả khách của shop lẫn khách toàn hệ thống
        add_action('wp_ajax_tgs_pos_customer_search_all', [__CLASS__, 'search_all']);

        add_action('wp_ajax_tgs_pos_global_customer_lookup', [__CLASS__, 'lookup']);
        add_action('wp_ajax_tgs_pos_global_customer_shop_orders', [__CLASS__, 'shop_orders']);
        add_action('wp_ajax_tgs_pos_global_customer_order_detail', [__CLASS__, 'order_detail']);
    }

    /**
     * Cổng vào chung: nonce + đăng nhập + tính năng có sẵn không.
     *
     * Trả về thông báo nói rõ THIẾU GÌ thay vì "có lỗi xảy ra" — shop chưa nâng
     * cấp plugin tgs_shop_management là trường hợp có thật khi triển khai dần
     * qua 650 site, nhân viên cần biết để báo đúng chỗ.
     */
    private static function guard()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Phiên đăng nhập đã hết hạn.']);
        }

        if (!class_exists('TGS_Global_Customer_History')) {
            wp_send_json_error([
                'message' => 'Shop chưa bật sổ mua hàng toàn hệ thống (cần cập nhật plugin TGS Shop Management).',
                'code' => 'feature_missing',
            ]);
        }

        if (!TGS_Global_Customer_History::table_exists(TGS_Global_Customer_History::directory_table())) {
            wp_send_json_error([
                'message' => 'Chưa có bảng danh bạ khách toàn hệ thống — cần kích hoạt lại plugin TGS Shop Management để sinh bảng.',
                'code' => 'table_missing',
            ]);
        }
    }

    /**
     * TÌM KHÁCH — MỘT LƯỢT GỌI, TRẢ CẢ HAI NGUỒN.
     *
     * ── VÌ SAO GỘP ──────────────────────────────────────────────────────────
     * Trước đây mỗi lần gõ là HAI request: một tìm trong shop, một tra toàn hệ
     * thống. Hai lần đi về mạng cho một lần gõ phím, mà nhân viên gõ hàng trăm
     * lần một ca.
     *
     * Gộp lại còn một lượt, và hai câu query chạy cạnh nhau trong cùng request.
     *
     * ── VÌ SAO DANH BẠ ĐỨNG TRƯỚC ───────────────────────────────────────────
     * wp_global_customer_directory đã gộp sẵn CẢ đơn của shop mình lẫn shop
     * khác. Hỏi nó một câu là ra bức tranh đầy đủ; hỏi bảng khách của shop chỉ
     * ra được phần của shop.
     *
     * Nhưng bảng khách của shop vẫn phải tra, vì hai lý do:
     *   • Khách MỚI TẠO CHƯA MUA gì thì không có trong danh bạ.
     *   • Chọn khách vào hoá đơn cần `tgs_person_id` — thứ chỉ có ở bảng local.
     *
     * ── HỎNG THÌ VẪN PHẢI BÁN ĐƯỢC ──────────────────────────────────────────
     * Danh bạ hỏng/chưa có bảng → `global` về rỗng, `local` vẫn trả bình
     * thường. Màn bán hàng chạy y như trước khi có tính năng này.
     */
    public static function search_all()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Phiên đăng nhập đã hết hạn.']);
        }

        $query = sanitize_text_field($_POST['query'] ?? '');
        $query = trim($query);

        if ($query === '' || mb_strlen($query) < 2) {
            wp_send_json_success([
                'local' => [],
                'global' => self::empty_global($query),
            ]);
        }

        wp_send_json_success([
            'local' => self::search_local_customers($query),
            'global' => self::search_global_customers($query),
        ]);
    }

    private static function empty_global($query = '')
    {
        return [
            'found' => false,
            'query' => $query,
            'customers' => [],
            'totals' => [
                'customer_count' => 0,
                'shop_count' => 0,
                'order_count' => 0,
                'total_spent' => 0,
            ],
        ];
    }

    private static function search_global_customers($query)
    {
        if (!class_exists('TGS_Global_Customer_History')) {
            return self::empty_global($query);
        }

        return TGS_Global_Customer_History::search_customers($query, [
            'current_blog_id' => get_current_blog_id(),
            'limit' => 20,
        ]);
    }

    /**
     * Tìm khách trong shop — CÙNG KẾT QUẢ với `tgs_pos_search_customer`, nhưng
     * không có N+1.
     *
     * Bản cũ, với mỗi khách tìm được, chạy thêm: 1 `SHOW TABLES`, 1 `COUNT(*)`
     * trên local_ledger, và 1 lượt đọc ví điểm. 10 kết quả ⇒ khoảng 30 câu
     * query cho MỘT lần gõ phím. Đó mới là chỗ chậm, không phải bảng chung.
     *
     * Ở đây: 1 câu tìm khách, 1 câu đếm đơn cho cả danh sách, 1 câu đọc ví cho
     * cả danh sách. Ba câu, bất kể ra bao nhiêu kết quả.
     */
    private static function search_local_customers($query)
    {
        global $wpdb;

        $person_table = $wpdb->prefix . 'local_ledger_person';
        $users_table = $wpdb->base_prefix . 'users';

        static $person_columns = null;
        if ($person_columns === null) {
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $person_table)) !== $person_table) {
                return [];
            }
            // Một lượt đọc cấu trúc bảng thay cho ba câu SHOW COLUMNS riêng lẻ
            $person_columns = array_map(static function ($column) {
                return $column->Field;
            }, (array) $wpdb->get_results("SHOW COLUMNS FROM `{$person_table}`"));
        }

        if (empty($person_columns)) {
            return [];
        }

        $has_tax_code = in_array('local_ledger_person_tax_code', $person_columns, true);
        $has_baby = in_array('local_ledger_person_baby_birthdate', $person_columns, true);

        $customer_type = defined('TGS_PERSON_TYPE_CUSTOMER') ? TGS_PERSON_TYPE_CUSTOMER : 2;
        $like = '%' . $wpdb->esc_like($query) . '%';

        $select_extra = ($has_tax_code ? ', p.local_ledger_person_tax_code' : '')
            . ($has_baby ? ', p.local_ledger_person_baby_birthdate' : '');

        $persons = $wpdb->get_results($wpdb->prepare(
            "SELECT p.local_ledger_person_id, p.local_ledger_person_name, p.local_ledger_person_phone,
                    p.local_ledger_person_email, p.local_ledger_person_address, p.local_ledger_person_code,
                    p.user_wp_id, u.user_login{$select_extra}
             FROM `{$person_table}` p
             LEFT JOIN `{$users_table}` u ON p.user_wp_id = u.ID
             WHERE (p.is_deleted = 0 OR p.is_deleted IS NULL)
               AND p.local_ledger_person_type = %d
               AND (p.local_ledger_person_phone LIKE %s OR p.local_ledger_person_name LIKE %s)
             ORDER BY p.local_ledger_person_id DESC
             LIMIT 10",
            $customer_type,
            $like,
            $like
        ));

        if (empty($persons)) {
            return [];
        }

        $person_ids = [];
        $user_ids = [];
        foreach ($persons as $person) {
            $person_ids[] = intval($person->local_ledger_person_id);
            if (!empty($person->user_wp_id)) {
                $user_ids[] = intval($person->user_wp_id);
            }
        }

        $order_counts = self::count_orders_by_person($person_ids);
        $points = self::read_wallet_balances($user_ids);

        $results = [];
        foreach ($persons as $person) {
            $person_id = intval($person->local_ledger_person_id);
            $user_wp_id = intval($person->user_wp_id ?? 0);

            $results[] = [
                'id' => 'tgs_' . $person_id,
                'name' => $person->local_ledger_person_name ?: 'Khách hàng',
                'phone' => $person->local_ledger_person_phone ?? '',
                'address' => $person->local_ledger_person_address ?? '',
                'email' => $person->local_ledger_person_email ?? '',
                'tax_code' => $has_tax_code ? ($person->local_ledger_person_tax_code ?? '') : '',
                'baby_birthdate' => $has_baby ? ($person->local_ledger_person_baby_birthdate ?? '') : '',
                'is_tgs_customer' => true,
                'tgs_person_id' => $person_id,
                'user_wp_id' => $person->user_wp_id ?? null,
                'user_login' => $person->user_login ?? '',
                'loyalty_points' => $points[$user_wp_id] ?? 0,
                'order_count' => $order_counts[$person_id] ?? 0,
                'total_spent' => 0,
                'first_purchase_at' => '',
            ];
        }

        return $results;
    }

    /** Đếm đơn cho CẢ danh sách bằng một câu GROUP BY. */
    private static function count_orders_by_person(array $person_ids)
    {
        global $wpdb;

        $person_ids = array_values(array_filter(array_map('intval', $person_ids)));
        if (empty($person_ids)) {
            return [];
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $ledger_table)) !== $ledger_table) {
            return [];
        }

        $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
        $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;
        $ids_sql = implode(',', $person_ids);

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT local_ledger_person_id, COUNT(*) AS order_count
             FROM `{$ledger_table}`
             WHERE local_ledger_type = %d
               AND local_ledger_source = %d
               AND local_ledger_person_id IN ({$ids_sql})
             GROUP BY local_ledger_person_id",
            $type_sale_order,
            $source_pos
        ));

        $map = [];
        foreach ($rows as $row) {
            $map[intval($row->local_ledger_person_id)] = intval($row->order_count);
        }

        return $map;
    }

    /**
     * Đọc số dư ví cho CẢ danh sách bằng một câu query.
     *
     * TGS_Loyalty_DB::get_balance() đọc từng người một; gọi trong vòng lặp là
     * thêm một câu query cho mỗi kết quả. Ví là một bảng dùng chung
     * (base_prefix) nên đọc thẳng bằng IN (…) được.
     */
    private static function read_wallet_balances(array $user_ids)
    {
        global $wpdb;

        $user_ids = array_values(array_unique(array_filter(array_map('intval', $user_ids))));
        if (empty($user_ids)) {
            return [];
        }

        $wallet_table = $wpdb->base_prefix . 'wallet';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wallet_table)) !== $wallet_table) {
            return [];
        }

        $ids_sql = implode(',', $user_ids);
        $rows = $wpdb->get_results(
            "SELECT user_id, balance FROM `{$wallet_table}` WHERE user_id IN ({$ids_sql})"
        );

        $map = [];
        foreach ($rows as $row) {
            $map[intval($row->user_id)] = intval($row->balance);
        }

        return $map;
    }

    /**
     * "Số này là khách nào, từng mua ở đâu?" — tìm bằng vài số cuối hoặc cả số.
     *
     * KẾT QUẢ BAO GỒM CẢ SHOP ĐANG ĐỨNG.
     *
     * Bản đầu loại shop mình ra, vì lúc đó tính năng chỉ là đường chữa cháy khi
     * tìm trong shop không ra. Nay nó là màn "lịch sử mua toàn hệ thống" dùng bất
     * cứ lúc nào — giấu đi đúng shop mình thì bức tranh bị khuyết, nhìn vào
     * không biết là khách chưa mua ở đây hay hệ thống không kể.
     *
     * Shop đang đứng được đánh dấu `is_current_shop` để giao diện gọi tên.
     */
    public static function lookup()
    {
        self::guard();

        $query = trim(sanitize_text_field($_POST['phone'] ?? $_POST['query'] ?? ''));

        if (mb_strlen($query) < 2) {
            wp_send_json_success(self::empty_global($query));
        }

        wp_send_json_success(TGS_Global_Customer_History::search_customers($query, [
            'current_blog_id' => get_current_blog_id(),
            'limit' => intval($_POST['limit'] ?? 20),
        ]));
    }

    /**
     * Danh sách đơn của khách tại MỘT shop.
     *
     * Đọc từ bảng tra cứu, không switch_to_blog — mở danh sách là việc làm liên
     * tục khi nhân viên bấm qua lại giữa các shop.
     */
    public static function shop_orders()
    {
        self::guard();

        $phone = sanitize_text_field($_POST['phone'] ?? '');
        $blog_id = intval($_POST['blog_id'] ?? 0);
        $limit = intval($_POST['limit'] ?? 50);

        if ($phone === '') {
            wp_send_json_error(['message' => 'Thiếu số điện thoại khách.']);
        }

        // blog_id = 0 → TẤT CẢ SHOP, gộp một bảng sắp theo ngày
        $orders = TGS_Global_Customer_History::get_shop_orders($phone, $blog_id, ['limit' => $limit]);

        wp_send_json_success([
            'blog_id' => $blog_id,
            'shop_name' => $blog_id > 0
                ? TGS_Global_Customer_History::shop_name($blog_id)
                : 'Tất cả shop',
            'orders' => $orders,
        ]);
    }

    /**
     * Chi tiết một đơn — số GỐC đọc từ chính shop đã bán (switch_to_blog).
     *
     * Chỉ chạy khi nhân viên bấm mở đúng một đơn, nên chi phí switch_to_blog
     * là chấp nhận được; bản chụp ở bảng tra cứu đủ cho danh sách nhưng không
     * đủ cho lô/HSD/chiết khấu từng dòng.
     */
    public static function order_detail()
    {
        self::guard();

        $blog_id = intval($_POST['blog_id'] ?? 0);
        $ledger_id = intval($_POST['local_ledger_id'] ?? 0);

        if ($blog_id <= 0 || $ledger_id <= 0) {
            wp_send_json_error(['message' => 'Thiếu thông tin đơn cần mở.']);
        }

        $detail = TGS_Global_Customer_History::get_order_detail($blog_id, $ledger_id);

        if (!$detail) {
            wp_send_json_error(['message' => 'Không đọc được đơn này ở shop nguồn.']);
        }

        wp_send_json_success($detail);
    }
}

TGS_POS_Ajax_Global_Customer::init();
