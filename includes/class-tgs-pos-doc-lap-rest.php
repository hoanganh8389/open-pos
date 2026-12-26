<?php
// [2026-12-23 Nguyễn Văn Thủy] G3 — API đọc ở WordPress cùng hợp đồng /pos/* của kế toán (bootstrap, danh mục, tìm hàng, tồn, tra khách) (đóng góp)
/**
 * G3 kế hoạch POS độc lập kế toán (docs/view-framework/KE-HOACH-DOC-LAP-KE-TOAN.md §5): API CHỈ ĐỌC ở WP, cùng đường dẫn và cùng khuôn
 * dữ liệu với module `pos` của kế toán (`…/api/v1/m/pos/*`, khuôn G1 react/src/api/inbound/schemas.ts) để sau này (G5) máy bán chỉ
 * đổi gốc API. CHƯA nối màn bán: React vẫn gọi kế toán như cũ. Không ghi gì (không bảng mới; chỉ ĐỌC một tuỳ chọn mạng / hằng — công tắc
 * hiện mã HTSoft cũ, xem show_legacy()).
 *
 *   GET /tgs-pos/v1/pos/bootstrap?branch=          khởi động màn bán (chi nhánh, người dùng, hình thức TT, kênh bán, phiên bản danh mục)
 *   GET /tgs-pos/v1/pos/catalog/snapshot?branch=   toàn bộ danh mục bán của shop: mặt hàng, ĐVT, giá theo bảng giá của shop, thuế, biến thể
 *   GET /tgs-pos/v1/pos/catalog/search?q=&branch=  tìm mặt hàng (mã, mã vạch, tên), tối đa 50
 *   GET /tgs-pos/v1/pos/stock?skus=a,b&branch=     tồn của CHÍNH shop theo mã (sổ local_ledger đã duyệt + chuyển kho mạng), tối đa 200 mã
 *   GET /tgs-pos/v1/pos/customers?q=               tra khách (SĐT / tên / mã), q rỗng = khách mua gần nhất, tối đa 20
 *
 * Nguồn: bảng mạng qua tgs_catalog_table() (tsm; tắt tsm thì bản dự phòng TGS_POS_Catalog_Table trả bảng mạng — P-0 ý 4), giá + ĐVT qua
 * TGS_POS_Price_List (cùng luật giá chi nhánh → công ty của POS), sổ của shop {prefix}local_ledger*, khách {prefix}local_ledger_person +
 * {base}global_customer_directory, hình thức TT / kênh bán / cài đặt bán hàng từ bảng G4b của cầu nối ({base}tgs_acc_md_*) nếu có — chỉ
 * đọc bảng, không gọi lớp nào của cầu nối. Mọi lời gọi lớp ngoài tệp này đều bọc class_exists / function_exists.
 *
 * Chốt anh Hoàng 23/12/2026 (G3):
 *  1. Hình thức TT: CHỜ bảng G4b tgs_acc_md_payment_method (mã = mã kế toán) → không có thì chỉ Tiền mặt. KHÔNG lùi về bảng cũ
 *     {base}global_payment_method (không có mã kế toán → đơn gửi về kế toán ở G5 không khớp). Bán độc lập chỉ có tiền mặt cho tới khi
 *     G4b kéo được bảng HTTT. Nguồn: header X-TGS-POS-Sources `payment=g4b|cash-only` + bootstrap.sources.payment.
 *  2. Danh mục chỉ gồm mã cầu nối đã kéo (global_product_status = '1' — cầu nối ghi '1' / '0', hàng HTSoft cũ ghi 'publish'); hiện lại mã
 *     cũ bằng hằng TGS_POS_DOC_LAP_SHOW_LEGACY hoặc tuỳ chọn MẠNG tgs_pos_doc_lap_show_legacy (chỉ quản trị mạng đổi được), mặc định ẩn.
 *  3. Mã con: như kế toán — bizcity-open-ketoan modules/pos/api/catalog.ts:33 chỉ lọc `is_active IS NOT FALSE AND no_sale IS NOT TRUE`,
 *     không lọc biến thể / mã cha (khung nhìn db/migrations/0246_khai_thue_mat_hang.sql:40, toProducts domain/catalog.ts:22 cũng không)
 *     → WP không lọc global_product_parent_sku / global_product_variant.
 *  4. returnPolicy / requireOpenShift / features / kho quà / manualPromo / receipt: bảng G4b tgs_acc_md_sale_setting (khuôn thật của
 *     cầu nối c3e3ddd: dòng `<tenant>|pos` + `<tenant>|gift:<chi nhánh>`), hạn trả qua TGS_Acc_Masterdata_Sync::return_policy() nếu có;
 *     không có → mặc định; nguồn ở sources.setting / returnPolicy / gift.
 *
 * Khuôn phản hồi giống kế toán: thành công { ok: true, data }; lỗi giữ khuôn WP { code, message, data } và thêm { ok: false, error: { code,
 * message } } (rest_post_dispatch, chỉ các route /tgs-pos/v1/pos/*). Quyền: như mọi REST tgs-pos/v1 — đã đăng nhập (cookie + X-WP-Nonce) +
 * TGS_POS_Permission::site_access_error() của shop đang mở (cổng chung TGS_POS_Rest_Guard chạy trước). Tham số `branch` khác mã chi
 * nhánh của shop đang mở → 403 POS-AUTH-FORBIDDEN_BRANCH (không có đường đọc shop khác).
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Doc_Lap_Rest
{
    const NS = 'tgs-pos/v1';
    const PREFIX = '/tgs-pos/v1/pos/';
    const SEARCH_LIMIT = 50;
    const CUSTOMER_LIMIT = 20;
    const STOCK_MAX_SKUS = 200;
    /** Thuế suất GTGT đầu ra hợp lệ (cùng tập G1 ALLOWED_TAX_RATES); ngoài tập → null (chưa khai). */
    const TAX_RATES = [0, 5, 8, 10];
    const ERR_BRANCH = 'POS-AUTH-FORBIDDEN_BRANCH';
    /** Công tắc hiện mã HTSoft cũ (không do cầu nối kéo) khi bán độc lập: hằng (wp-config) thắng tuỳ chọn mạng. Mặc định ẩn. */
    const OPT_SHOW_LEGACY = 'tgs_pos_doc_lap_show_legacy';
    const CONST_SHOW_LEGACY = 'TGS_POS_DOC_LAP_SHOW_LEGACY';

    /** @var array<string,array<string,bool>> cột có trong bảng (trong một yêu cầu) */
    private static $columns = [];
    /** @var string[] nguồn dự phòng đã dùng trong yêu cầu (đi ra header X-TGS-POS-Fallback) */
    private static $fallbacks = [];
    /** @var array<string,string> nguồn đã dùng (header X-TGS-POS-Sources, bootstrap.sources) */
    private static $sources = [];

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
        add_action('rest_api_init', [__CLASS__, 'hooks']);
    }

    /** Bộ lọc khuôn lỗi chỉ cần khi REST chạy (gắn ở rest_api_init). */
    public static function hooks()
    {
        if (!has_filter('rest_post_dispatch', [__CLASS__, 'envelope_error'])) {
            add_filter('rest_post_dispatch', [__CLASS__, 'envelope_error'], 20, 3);
        }
    }

    public static function routes()
    {
        $perm = [__CLASS__, 'can_use'];
        $branch = ['type' => 'string', 'default' => '', 'maxLength' => 32, 'sanitize_callback' => 'sanitize_text_field'];
        register_rest_route(self::NS, '/pos/bootstrap', [
            'methods' => 'GET', 'callback' => [__CLASS__, 'bootstrap'], 'permission_callback' => $perm,
            // lastSale / lastReturn: kế toán dùng để nâng bộ đếm số phiếu — WP chưa cấp số (G5), nhận để cùng hợp đồng rồi bỏ qua.
            'args' => ['branch' => $branch, 'lastSale' => ['type' => 'integer', 'minimum' => 1], 'lastReturn' => ['type' => 'integer', 'minimum' => 1]],
        ]);
        register_rest_route(self::NS, '/pos/catalog/snapshot', [
            'methods' => 'GET', 'callback' => [__CLASS__, 'catalog_snapshot'], 'permission_callback' => $perm,
            'args' => ['branch' => $branch],
        ]);
        register_rest_route(self::NS, '/pos/catalog/search', [
            'methods' => 'GET', 'callback' => [__CLASS__, 'catalog_search'], 'permission_callback' => $perm,
            'args' => ['q' => ['type' => 'string', 'default' => '', 'maxLength' => 100, 'sanitize_callback' => 'sanitize_text_field'], 'branch' => $branch],
        ]);
        register_rest_route(self::NS, '/pos/stock', [
            'methods' => 'GET', 'callback' => [__CLASS__, 'stock'], 'permission_callback' => $perm,
            'args' => [
                'skus' => ['type' => 'string', 'default' => '', 'maxLength' => 4000, 'sanitize_callback' => 'sanitize_text_field'],
                'branch' => $branch,
                'scope' => ['type' => 'string', 'default' => 'sale', 'enum' => ['sale', 'gift']],
            ],
        ]);
        register_rest_route(self::NS, '/pos/customers', [
            'methods' => 'GET', 'callback' => [__CLASS__, 'customers'], 'permission_callback' => $perm,
            'args' => [
                'q' => ['type' => 'string', 'default' => '', 'maxLength' => 100, 'sanitize_callback' => 'sanitize_text_field'],
                'scope' => ['type' => 'string', 'default' => 'branch', 'enum' => ['branch', 'all']],
            ],
        ]);
    }

    /** Đã đăng nhập + được dùng máy bán ở shop đang mở (cùng luật TGS_POS_Permission::site_access_error như mọi REST tgs-pos/v1). */
    public static function can_use()
    {
        if (!is_user_logged_in()) {
            return new WP_Error('rest_forbidden', 'Chưa đăng nhập.', ['status' => 401]);
        }
        if (class_exists('TGS_POS_Rest_Guard')) {
            $denied = TGS_POS_Rest_Guard::site_denied();
            return $denied ? $denied : true;
        }
        if (class_exists('TGS_POS_Permission') && method_exists('TGS_POS_Permission', 'site_access_error')) {
            $denied = TGS_POS_Permission::site_access_error();
            return $denied ? $denied : true;
        }
        return true;
    }

    /**
     * Lỗi của route /tgs-pos/v1/pos/* mang thêm khuôn kế toán { ok: false, error: { code, message } } (React client.ts parse đọc khuôn này);
     * giữ nguyên code / message / data của WP cho công cụ đang đọc khuôn WP (ma trận bảo mật).
     *
     * @param WP_HTTP_Response $response
     */
    public static function envelope_error($response, $server, $request)
    {
        if (!($response instanceof WP_HTTP_Response) || !is_object($request) || !method_exists($request, 'get_route')) {
            return $response;
        }
        if (strpos((string) $request->get_route(), self::PREFIX) !== 0 || $response->get_status() < 400) {
            return $response;
        }
        $data = $response->get_data();
        if (is_array($data) && isset($data['code']) && !isset($data['ok'])) {
            $data['ok'] = false;
            $data['error'] = ['code' => (string) $data['code'], 'message' => (string) ($data['message'] ?? '')];
            $response->set_data($data);
        }
        return $response;
    }

    /* ------------------------------------------------------------------ */
    /* Handler                                                             */
    /* ------------------------------------------------------------------ */

    /** @param WP_REST_Request $r */
    public static function bootstrap($r)
    {
        self::$fallbacks = [];
        self::$sources = [];
        self::$columns = [];
        $branch = self::branch_or_error($r);
        if (is_wp_error($branch)) {
            return $branch;
        }
        $u = wp_get_current_user();
        $day = current_time('Y-m-d');
        $set = self::sale_setting_bootstrap($branch);
        $data = [
            'branch' => ['code' => $branch, 'name' => (string) get_bloginfo('name'), 'taxCode' => '', 'address' => ''],
            'user' => ['id' => (string) get_current_user_id(), 'name' => $u ? (string) $u->display_name : '', 'roles' => []],
            'menu' => ['sale', 'orders', 'shift', 'overview'],
            'paymentMethods' => self::payment_methods(),
            'exportReasons' => [['code' => 'XBA', 'name' => 'Xuất bán']],
            'saleSources' => self::sale_sources(),
            'minTotal' => 0,
            // Hạn trả + trả khác shop: cài đặt BH17 kéo về bảng G4b; chưa có → mặc định thận trọng (3 ngày, chỉ trả tại shop bán).
            'returnPolicy' => $set['returnPolicy'],
            // Chưa có bảng ca ở WP (G5): như kế toán (bootstrap-get.ts) — không bắt buộc mở ca thì "ca theo ngày", bắt buộc thì null.
            'openShift' => $set['requireOpenShift'] ? null : ['id' => 'ngay-' . $day, 'openedAt' => $day . 'T00:00:00+07:00'],
            'requireOpenShift' => $set['requireOpenShift'],
            // WP chưa cấp số phiếu (G5): không giữ dải nào.
            'reservedCodes' => ['sale' => []],
            'coreVersion' => '',
            'catalogVersion' => self::catalog_version(),
            'promotionsVersion' => '',
            'warehouses' => $set['warehouses'],
            'codeFormat' => preg_match('/^[A-Z0-9]{1,5}$/', $branch) ? 'shop' : 'legacy',
            'manualPromo' => $set['manualPromo'],
            'features' => $set['features'],
            'receipt' => $set['receipt'],
        ];
        // [2026-12-24 Võ Hoàng] G5 — shop nguồn `local`: ca + số phiếu do WP giữ (TGS_POS_Local_Shift / TGS_POS_Local_Sequence) (đóng góp)
        if (class_exists('TGS_POS_Local_Api') && TGS_POS_Local_Api::is_local()) {
            $shift = class_exists('TGS_POS_Local_Shift') ? TGS_POS_Local_Shift::ref() : null;
            $data['openShift'] = $shift ?: ($set['requireOpenShift'] ? null : $data['openShift']);
            $device = TGS_POS_Local_Api::device_id($r);
            $data['reservedCodes'] = ['sale' => class_exists('TGS_POS_Local_Sequence') ? TGS_POS_Local_Sequence::unused_for_device($device) : []];
            self::$sources['source'] = 'wp-local';
            // Trước G8 chỉ tiền mặt (chốt 24/12 ý 3): máy bán chỉ thấy hình thức tiền mặt.
            $cash = array_values(array_filter($data['paymentMethods'], static function ($m) { return ($m['kind'] ?? '') === 'cash'; }));
            $data['paymentMethods'] = $cash ?: [['code' => 'TM', 'name' => 'Tiền mặt', 'kind' => 'cash', 'accountingCode' => 'TM']];
            // Chốt 24/12 ý 3: giảm tay / quà tay theo vai trò WP (TGS_POS_Local_Manual) — cùng luật máy chủ dùng khi ghi đơn.
            if (class_exists('TGS_POS_Local_Manual')) $data['manualPromo'] = TGS_POS_Local_Manual::allowed(get_current_user_id(), !empty($set['manualPromo']));
            // [2026-12-25 Võ Hoàng] G7 — khuyến mãi tại chỗ: phiên bản bộ chương trình BH18 đã kéo về bảng mạng (GET /pos/promotions) (đóng góp)
            if (class_exists('TGS_POS_Promo_Store')) {
                $data['promotionsVersion'] = TGS_POS_Promo_Store::version();
                self::$sources['promo'] = $data['promotionsVersion'] !== '' ? 'g7' : 'none';
            }
        }
        self::$sources['catalog'] = self::show_legacy() ? 'bridge+legacy' : 'bridge';
        $data['sources'] = self::$sources; // riêng WP (kế toán không có): nguồn từng phần — payment / channel / setting / catalog
        return self::ok($data);
    }

    /** @param WP_REST_Request $r */
    public static function catalog_snapshot($r)
    {
        self::$fallbacks = [];
        self::$sources = [];
        self::$columns = [];
        $branch = self::branch_or_error($r);
        if (is_wp_error($branch)) {
            return $branch;
        }
        $items = self::catalog_items(null);
        if (is_wp_error($items)) {
            return $items;
        }
        $version = self::catalog_version();
        return self::ok(['items' => $items, 'version' => $version, 'cursor' => $version]);
    }

    /** @param WP_REST_Request $r */
    public static function catalog_search($r)
    {
        self::$fallbacks = [];
        self::$sources = [];
        self::$columns = [];
        $branch = self::branch_or_error($r);
        if (is_wp_error($branch)) {
            return $branch;
        }
        $q = trim((string) $r->get_param('q'));
        if ($q === '') {
            return self::ok([]);
        }
        $items = self::catalog_items($q);
        return is_wp_error($items) ? $items : self::ok(array_slice($items, 0, self::SEARCH_LIMIT));
    }

    /** @param WP_REST_Request $r */
    public static function stock($r)
    {
        self::$fallbacks = [];
        self::$sources = [];
        self::$columns = [];
        $branch = self::branch_or_error($r);
        if (is_wp_error($branch)) {
            return $branch;
        }
        // [2026-12-26 Võ Hoàng] Nhiều kho (chốt 26/12): shop nguồn local nhiều kho → scope gift chỉ đếm kho quà KKM; chưa khai kho quà /
        // shop một kho → tồn quà = tồn kho bán như cũ (cờ stock-gift=sale, cùng nghĩa kế toán giftWarehouse null) (đóng góp)
        $scope = $r->get_param('scope') === 'gift' ? 'gift' : 'sale';
        $list = self::sku_list((string) $r->get_param('skus'));
        // [2026-12-26 Võ Hoàng] Nhiều kho — ghi đúng kho khi chuyển kho (chốt anh Hoàng 26/12): shop local nhiều kho → mời cầu nối kéo phiếu
        // chuyển kho NỘI BỘ chi nhánh vừa lập ở kế toán (hộp "Chuyển sang kho quà" của máy bán lập KHO01 thẳng ở kế toán, máy bán đọc lại tồn
        // ngay sau đó) vào sổ WP đúng kho xuất / kho nhập. Cầu nối tự giãn cách + ngắt khi kế toán không trả lời; không có cầu nối → không làm
        // gì (P-0). Shop một kho / ketoan: không mời (đóng góp)
        // [2026-12-26 Võ Hoàng] Mời kéo cả ở shop local MỘT kho (đề xuất được anh Hoàng cho làm 26/12): phiếu KHO01 giữa hai chi nhánh (cầu nối
        // #65) đổi tổng tồn của shop một kho — thu ngân thấy hàng chuyển đến / đi ngay lần đọc tồn, không chờ lịch mỗi giờ. Giới hạn ở cầu nối giữ
        // nguyên (chờ ≤ 3 giây, 15 giây / shop, nghỉ 2 phút khi kế toán lỗi). Shop ketoan / chưa có mã chi nhánh: không mời (đóng góp)
        if ($list && self::is_local_shop((int) get_current_blog_id())) {
            do_action('tgs_pos_local_pull_stock_docs', (int) get_current_blog_id(), (int) get_current_user_id());
        }
        return self::ok(self::stock_rows($list, (int) get_current_blog_id(), $scope));
    }

    /** @param WP_REST_Request $r */
    public static function customers($r)
    {
        self::$fallbacks = [];
        self::$sources = [];
        self::$columns = [];
        return self::ok(self::search_customers((string) $r->get_param('q'), (int) get_current_blog_id()));
    }

    /* ------------------------------------------------------------------ */
    /* Chi nhánh                                                           */
    /* ------------------------------------------------------------------ */

    /** Mã chi nhánh của shop đang mở — cùng cách vỏ /pos/ đưa cho React (TGS_POS_React_Shell::branch_code). */
    public static function branch_code()
    {
        if (class_exists('TGS_POS_React_Shell') && method_exists('TGS_POS_React_Shell', 'branch_code')) {
            $code = TGS_POS_React_Shell::branch_code();
            return $code ? (string) $code : '';
        }
        return trim((string) get_option('tgs_pos_branch_code', ''));
    }

    /** @return string|WP_Error mã chi nhánh; lỗi khi shop chưa có mã hoặc tham số branch là shop khác. */
    private static function branch_or_error($r)
    {
        $code = self::branch_code();
        if ($code === '') {
            return new WP_Error('POS-WP-BRANCH_MISSING', 'Cửa hàng chưa có mã chi nhánh.', ['status' => 503]);
        }
        $asked = trim((string) $r->get_param('branch'));
        if ($asked !== '' && strtoupper($asked) !== strtoupper($code)) {
            return new WP_Error(self::ERR_BRANCH, 'Không đọc được dữ liệu của chi nhánh khác.', ['status' => 403]);
        }
        return $code;
    }

    /* ------------------------------------------------------------------ */
    /* Danh mục                                                            */
    /* ------------------------------------------------------------------ */

    /** Bảng danh mục theo loại: tsm (tgs_catalog_table) → bản dự phòng của POS → bảng mạng. */
    public static function table($kind)
    {
        global $wpdb;
        if (function_exists('tgs_catalog_table')) {
            return (string) tgs_catalog_table($kind);
        }
        if (class_exists('TGS_POS_Catalog_Table')) {
            return TGS_POS_Catalog_Table::network($kind);
        }
        $map = ['product' => 'global_product_name', 'cat' => 'global_product_cat', 'unit' => 'global_htsoft_unit_base', 'price' => 'global_htsoft_stock_convert', 'price_list_blog' => 'global_htsoft_price_list_blog'];
        return $wpdb->base_prefix . $map[$kind];
    }

    private static function table_exists($table)
    {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
    }

    private static function has_column($table, $column)
    {
        global $wpdb;
        if (!isset(self::$columns[$table])) {
            self::$columns[$table] = [];
            foreach ((array) $wpdb->get_col("SHOW COLUMNS FROM `{$table}`") as $c) {
                self::$columns[$table][(string) $c] = true;
            }
        }
        return isset(self::$columns[$table][$column]);
    }

    /** Công tắc hiện mã HTSoft cũ: hằng TGS_POS_DOC_LAP_SHOW_LEGACY (wp-config) nếu có, không thì tuỳ chọn mạng; mặc định false (ẩn). */
    public static function show_legacy()
    {
        if (defined(self::CONST_SHOW_LEGACY)) {
            return (bool) constant(self::CONST_SHOW_LEGACY);
        }
        return function_exists('get_site_option') && (bool) get_site_option(self::OPT_SHOW_LEGACY, false);
    }

    /**
     * Điều kiện "mặt hàng bán được" — như kế toán (modules/pos/api/catalog.ts:33 `is_active IS NOT FALSE AND no_sale IS NOT TRUE`, không lọc
     * biến thể / mã cha) + chốt 23/12: chỉ mã cầu nối đã kéo (status '1'), trừ khi bật công tắc hiện mã HTSoft cũ.
     */
    private static function sellable_where($t)
    {
        $w = ["p.global_product_sku IS NOT NULL", "TRIM(p.global_product_sku) <> ''", '(p.is_deleted = 0 OR p.is_deleted IS NULL)'];
        if (self::has_column($t, 'deleted_at')) {
            $w[] = 'p.deleted_at IS NULL';
        }
        if (self::has_column($t, 'global_product_status')) {
            // Cầu nối ghi '1' (đang dùng) / '0' (kế toán ngừng dùng) — open-ketoan-bridge class-tgs-acc-catalog-sync.php product_row();
            // hàng HTSoft cũ mang 'publish'. Mặc định chỉ mã cầu nối đã kéo; bật công tắc thì hiện cả mã cũ (vẫn bỏ '0').
            $w[] = self::show_legacy() ? "COALESCE(p.global_product_status, '') <> '0'" : "p.global_product_status = '1'";
        }
        if (self::has_column($t, 'global_product_htsoft_type')) {
            $w[] = 'COALESCE(p.global_product_htsoft_type, 0) <> 5'; // 5 = chỉ nhập, không bán (noSale)
        }
        return implode(' AND ', $w);
    }

    /**
     * Mặt hàng theo khuôn Product của hợp đồng (cùng hàm toProducts của kế toán). $q = null → cả danh mục; chuỗi → tìm.
     *
     * @return array|WP_Error
     */
    // [2026-12-24 Võ Hoàng] G5 — $skus: chỉ các mã của một đơn (ghi đơn gốc ở WP kiểm giá / thuế / ĐVT theo đúng danh mục này) (đóng góp)
    public static function catalog_items($q, array $skus = null)
    {
        global $wpdb;
        self::$sources['catalog'] = self::show_legacy() ? 'bridge+legacy' : 'bridge';
        $t = self::table('product');
        if (!self::table_exists($t)) {
            return new WP_Error('POS-WP-CATALOG_MISSING', 'Chưa có bảng danh mục mặt hàng.', ['status' => 503]);
        }
        $opt = static function ($col, $alias) use ($t) {
            return self::has_column($t, $col) ? "p.{$col} AS {$alias}" : "NULL AS {$alias}";
        };
        $cat = self::table('cat');
        $join_cat = self::has_column($t, 'global_product_cat_id') && self::table_exists($cat);
        $select = implode(', ', [
            'p.global_product_name_id AS id_row', 'p.global_product_sku AS sku', 'p.global_product_name AS name',
            $opt('global_product_unit', 'unit'), $opt('global_product_barcode_main', 'barcode'), $opt('global_product_tax', 'tax'),
            $opt('global_product_is_kct', 'kct'), $opt('global_product_item_id', 'item_id'), $opt('global_product_parent_item_id', 'parent_item_id'),
            $opt('global_product_variant', 'variant'), $opt('global_product_send_tax', 'send_tax'),
            $join_cat ? "COALESCE(NULLIF(c.id_sync_api, ''), CAST(c.global_product_cat_id AS CHAR)) AS group_code" : "'' AS group_code",
        ]);
        $where = self::sellable_where($t);
        $params = [];
        $limit = '';
        if ($skus !== null) {
            $skus = array_values(array_unique(array_filter(array_map('strval', $skus), 'strlen')));
            if (!$skus) return [];
            $where .= ' AND p.global_product_sku IN (' . implode(',', array_fill(0, count($skus), '%s')) . ')';
            $params = $skus;
        }
        if ($q !== null) {
            $like = '%' . $wpdb->esc_like($q) . '%';
            $names = [];
            $words = [];
            foreach (array_filter(preg_split('/\s+/u', $q) ?: []) as $word) {
                $names[] = 'p.global_product_name LIKE %s';
                $words[] = '%' . $wpdb->esc_like($word) . '%';
            }
            $barcode = self::has_column($t, 'global_product_barcode_main') ? ' OR p.global_product_barcode_main LIKE %s' : '';
            $where .= ' AND (p.global_product_sku LIKE %s' . $barcode . ($names ? ' OR (' . implode(' AND ', $names) . ')' : '') . ')';
            $params = array_merge($params, $barcode ? [$like, $like] : [$like], $words);
            $limit = ' LIMIT ' . (self::SEARCH_LIMIT * 4);
        }
        $sql = "SELECT {$select} FROM `{$t}` p" . ($join_cat ? " LEFT JOIN `{$cat}` c ON c.global_product_cat_id = p.global_product_cat_id" : '')
            . " WHERE {$where} ORDER BY p.global_product_sku ASC, p.global_product_name_id DESC{$limit}";
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $rows = (array) $wpdb->get_results($params ? $wpdb->prepare($sql, ...$params) : $sql, ARRAY_A);

        // Một mã một dòng (G1 từ chối danh mục trùng mã): giữ dòng mới nhất của mã.
        $seen = [];
        $uniq = [];
        foreach ($rows as $row) {
            $key = strtoupper(trim((string) $row['sku']));
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $row['sku'] = trim((string) $row['sku']);
            $uniq[] = $row;
        }
        $skus = array_column($uniq, 'sku');
        $blog = (int) get_current_blog_id();
        $configs = [];
        $base_units = [];
        if ($skus && class_exists('TGS_POS_Price_List')) {
            $configs = (array) TGS_POS_Price_List::configs_for_skus($skus, $blog);
            if (method_exists('TGS_POS_Price_List', 'base_units_for_skus')) {
                $base_units = (array) TGS_POS_Price_List::base_units_for_skus($skus);
            }
        } elseif ($skus) {
            self::$fallbacks[] = 'price=none';
        }
        $out = [];
        foreach ($uniq as $row) {
            $out[] = self::to_product($row, (array) ($configs[$row['sku']] ?? []), $base_units[$row['sku']] ?? null);
        }
        return $out;
    }

    /**
     * Một dòng bảng mặt hàng + cấu hình ĐVT/giá của bảng giá shop → Product (hàm thuần; luật như toProducts của kế toán):
     * ĐVT sắp theo tỉ lệ; giá = giá ĐVT tỉ lệ 1 (không có thì 0); unitName = ĐVT nhỏ nhất của Bảng gốc → ĐVT của mặt hàng → ĐVT đầu.
     * Thuế: KCT → 0; thuế ngoài 0/5/8/10 hoặc trống → null (chưa khai — máy bán chặn TAX_NOT_DECLARED).
     */
    public static function to_product(array $row, array $configs, $base_unit = null)
    {
        $variant = trim((string) ($row['variant'] ?? '')) ?: 'normal';
        $send = !(isset($row['send_tax']) && $row['send_tax'] !== null && (int) $row['send_tax'] === 0) && $variant !== 'internal';
        $units = [];
        foreach ($configs as $c) {
            $unit = trim((string) ($c['unit'] ?? ''));
            if ($unit === '') {
                continue;
            }
            $price = $c['unit_price'] ?? null;
            $units[] = [
                'unit' => $unit,
                'ratio' => (float) ($c['ratio'] ?? 1) > 0 ? round((float) $c['ratio'], 6) : 1,
                'price' => $price === null || $price === '' ? null : self::vnd($price),
                'isDefault' => (int) ($c['is_default_unit'] ?? 0) === 1,
            ];
        }
        usort($units, static function ($a, $b) { return $a['ratio'] <=> $b['ratio']; });
        $base = null;
        foreach ($units as $u) {
            if (abs($u['ratio'] - 1) < 0.0000005) {
                $base = $u;
                break;
            }
        }
        $base = $base ?? ($units[0] ?? null);
        $unit_name = trim((string) ($base_unit ?? '')) ?: trim((string) ($row['unit'] ?? ''));
        if ($unit_name === '' && $base) {
            $unit_name = $base['unit'];
        }
        foreach ($units as &$u) {
            $u['ratio'] = self::num($u['ratio']);
        }
        unset($u);
        $item_id = trim((string) ($row['item_id'] ?? ''));
        $parent = trim((string) ($row['parent_item_id'] ?? ''));
        return [
            'id' => $item_id !== '' ? $item_id : (string) $row['sku'],
            'sku' => (string) $row['sku'],
            'name' => (string) ($row['name'] ?? ''),
            'unitName' => $unit_name,
            'price' => $base && abs((float) $base['ratio'] - 1) < 0.0000005 ? (int) ($base['price'] ?? 0) : 0,
            'taxRate' => self::tax_rate($row['tax'] ?? null, !empty($row['kct'])),
            'groupCode' => (string) ($row['group_code'] ?? ''),
            'barcode' => (string) ($row['barcode'] ?? ''),
            'itemId' => $item_id !== '' ? $item_id : null,
            'parentItemId' => $parent !== '' ? $parent : null,
            'variant' => substr($variant, 0, 32),
            'sendTax' => $send,
            // WP chưa có cột "Khai thuế" (kế toán DM10): coi như khai khi gửi thuế. Lệch có danh sách ở công cụ so (declareTax).
            'declareTax' => $send,
            'units' => $units,
        ];
    }

    /** Thuế suất: KCT → 0; số trong 0/5/8/10 → số nguyên; còn lại → null. */
    public static function tax_rate($tax, $kct = false)
    {
        if ($kct) {
            return 0;
        }
        if ($tax === null || $tax === '' || !is_numeric($tax)) {
            return null;
        }
        $f = (float) $tax;
        foreach (self::TAX_RATES as $rate) {
            if (abs($f - $rate) < 0.0005) {
                return $rate;
            }
        }
        return null;
    }

    /** Tiền VND nguyên đồng, không âm. */
    private static function vnd($v)
    {
        return max(0, (int) round((float) $v));
    }

    /** Số nguyên giữ kiểu int khi tròn (1.0 → 1) để JSON giống kế toán. */
    private static function num($f)
    {
        return abs($f - round($f)) < 0.0000005 ? (int) round($f) : $f;
    }

    /** Phiên bản danh mục: số mặt hàng bán được + lần sửa gần nhất (mặt hàng / Bảng gốc / ô giá / gán bảng giá). Đổi khi danh mục đổi. */
    public static function catalog_version()
    {
        global $wpdb;
        $t = self::table('product');
        if (!self::table_exists($t)) {
            return 'wp-0-0';
        }
        $n = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$t}` p WHERE " . self::sellable_where($t)); // phpcs:ignore
        $last = 0;
        foreach (['product', 'unit', 'price', 'price_list_blog'] as $kind) {
            $tb = $kind === 'product' ? $t : self::table($kind);
            if ($kind !== 'product' && !self::table_exists($tb)) {
                continue;
            }
            if (!self::has_column($tb, 'updated_at')) {
                continue;
            }
            $at = (string) $wpdb->get_var("SELECT MAX(updated_at) FROM `{$tb}`"); // phpcs:ignore
            $ts = $at !== '' ? (int) strtotime($at . ' UTC') : 0;
            $last = max($last, $ts);
        }
        return 'wp-' . $n . '-' . $last;
    }

    /* ------------------------------------------------------------------ */
    /* Tồn                                                                 */
    /* ------------------------------------------------------------------ */

    /** Danh sách mã từ tham số skus=a,b: bỏ khoảng trắng, bỏ trùng, tối đa 200 (như kế toán). */
    public static function sku_list($skus)
    {
        $out = [];
        foreach (array_slice(explode(',', $skus), 0, self::STOCK_MAX_SKUS) as $s) {
            $s = trim($s);
            if ($s !== '' && !in_array($s, $out, true)) {
                $out[] = $s;
            }
        }
        return $out;
    }

    /** [2026-12-26 Võ Hoàng] Shop nguồn local có mã chi nhánh (một kho hay nhiều kho) — điều kiện mời cầu nối kéo phiếu kho khi đọc tồn (đóng góp) */
    private static function is_local_shop($blog_id)
    {
        return class_exists('TGS_POS_Local_Api') && method_exists('TGS_POS_Local_Api', 'is_local') && TGS_POS_Local_Api::is_local((int) $blog_id) && self::branch_code() !== '';
    }

    /**
     * [2026-12-26 Võ Hoàng] NHIỀU KHO Ở SHOP NGUỒN LOCAL (chốt anh Hoàng 26/12/2026; kế hoạch KE-HOACH-DOC-LAP-KE-TOAN §Nhiều kho) (đóng góp)
     * Kế toán tính tồn theo từng kho: máy bán chỉ bán từ kho bán, quà lấy kho quà KKM, hàng lỗi vào kho KTL không bán được. WP ghi kho của
     * dòng ở local_ledger_item_warehouse_zone (mã kho kế toán). Hàm này cho biết shop có cần tách tồn theo kho không:
     *   null  → cộng cả shop NHƯ CŨ: shop nguồn ketoan (không đổi hành vi), chưa biết kho bán (chưa kéo cài đặt BH17 kho bán / kho quà),
     *           hoặc shop MỘT KHO: không có kho quà, không có kho lỗi, bảng phân kho (đã chép từ kế toán) không có kho đang dùng nào khác kho bán.
     *   mảng  → ['sale' => mã kho bán, 'gift' => mã kho quà | null, 'bad' => mã kho lỗi | null]: tồn bán = dòng không ghi kho hoặc ghi đúng
     *           kho bán; tồn quà = dòng ghi kho quà (gift null → tồn quà = tồn bán, như kế toán giftWarehouse null); kho lỗi / kho phụ không bán.
     * Chỉ đọc (cài đặt đã kéo + bảng phân kho của shop); không đổi nguồn / cờ dự phòng của yêu cầu đang chạy.
     *
     * @return array{sale: string, gift: string|null, bad: string|null}|null
     */
    public static function warehouse_scope($blog_id = null)
    {
        global $wpdb;
        $blog_id = (int) ($blog_id ?: get_current_blog_id());
        if ($blog_id !== (int) get_current_blog_id()) {
            return null; // cài đặt kho đọc theo mã chi nhánh của shop đang mở
        }
        if (!class_exists('TGS_POS_Local_Api') || !method_exists('TGS_POS_Local_Api', 'is_local') || !TGS_POS_Local_Api::is_local($blog_id)) {
            return null;
        }
        $branch = self::branch_code();
        if ($branch === '') {
            return null;
        }
        $keep = [self::$fallbacks, self::$sources];
        [$tenant, $gift] = self::sale_setting_rows($branch);
        $wh = self::settings_from_rows($tenant, $gift, $branch)['warehouses'];
        [self::$fallbacks, self::$sources] = $keep;
        $sale = trim((string) ($wh['sale'] ?? ''));
        if ($sale === '') {
            return null;
        }
        $g = is_string($wh['gift'] ?? null) && trim($wh['gift']) !== '' && strcasecmp(trim($wh['gift']), $sale) !== 0 ? trim($wh['gift']) : null;
        $bad = null;
        if (class_exists('TGS_POS_Local_Returns') && method_exists('TGS_POS_Local_Returns', 'bad_warehouse_code')) {
            $b = (string) TGS_POS_Local_Returns::bad_warehouse_code($branch);
            $bad = $b !== '' && strcasecmp($b, $sale) !== 0 ? $b : null;
        }
        // Kho khác của chi nhánh (kho phụ…): bảng phân kho của shop chỉ đáng tin khi đã chép từ kế toán (cầu nối TGS_Acc_Warehouse_Sync giữ
        // đúng mã kho kế toán) — dấu hiệu: có kho bán trong bảng. Bảng phân kho mẫu cũ (08CC, 08-KM… chưa chép) không tính.
        $others = 0;
        $has_sale = false;
        $zt = $wpdb->get_blog_prefix($blog_id) . 'local_warehouse_zone';
        if (self::table_exists($zt)) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            foreach ((array) $wpdb->get_col("SELECT zone_code FROM `{$zt}` WHERE is_deleted = 0 OR is_deleted IS NULL") as $z) {
                $z = trim((string) $z);
                if ($z === '') {
                    continue;
                }
                if (strcasecmp($z, $sale) === 0) {
                    $has_sale = true;
                } else {
                    $others++;
                }
            }
        }
        $others = $has_sale ? $others : 0;
        if ($g === null && $bad === null && $others === 0) {
            return null; // shop một kho: như cũ
        }
        return ['sale' => $sale, 'gift' => $g, 'bad' => $bad];
    }

    /**
     * [2026-12-26 Võ Hoàng] Kho hàng lỗi (KTL) của chi nhánh mà cầu nối đã kéo từ /m/pos/gift-warehouse (open-ketoan-bridge #62: cột
     * bad_warehouse / bad_issue của dòng `<tenant>|gift:<chi nhánh>`, payload.badWarehouse có mặt = đã kéo được trường này). Chỉ đọc bảng,
     * không gọi lớp cầu nối (P-0). Bảng / cột chưa có, hoặc kế toán chưa trả trường → pulled=false (đóng góp)
     *
     * @return array{code: string|null, issue: string|null, pulled: bool}
     */
    public static function pulled_bad_warehouse($branch)
    {
        global $wpdb;
        $none = ['code' => null, 'issue' => null, 'pulled' => false];
        $t = $wpdb->base_prefix . 'tgs_acc_md_sale_setting';
        if ((string) $branch === '' || !self::table_exists($t)) {
            return $none;
        }
        $cols = array_flip(array_map('strval', (array) $wpdb->get_col("SHOW COLUMNS FROM `{$t}`")));
        if (!isset($cols['bad_warehouse'], $cols['bad_issue'], $cols['payload'], $cols['source_code'])) {
            return $none;
        }
        $keep = [self::$fallbacks, self::$sources];
        [, $gift] = self::sale_setting_rows($branch);
        [self::$fallbacks, self::$sources] = $keep;
        if (!$gift || (string) ($gift['source_code'] ?? '') === '') {
            return $none;
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $r = $wpdb->get_row($wpdb->prepare("SELECT bad_warehouse, bad_issue, payload FROM `{$t}` WHERE source = 'ketoan' AND source_code = %s AND is_deleted = 0",
            (string) $gift['source_code']), ARRAY_A);
        $p = $r ? json_decode((string) $r['payload'], true) : null;
        if (!$r || !is_array($p) || !array_key_exists('badWarehouse', $p)) {
            return $none;
        }
        $code = is_string($r['bad_warehouse']) ? trim($r['bad_warehouse']) : '';
        $issue = is_string($r['bad_issue']) ? trim($r['bad_issue']) : '';
        return ['code' => $code !== '' ? $code : null, 'issue' => $issue !== '' ? $issue : null, 'pulled' => true];
    }

    /** Mã kho đang dùng của shop (bảng phân kho {prefix}local_warehouse_zone, cầu nối chép từ kế toán): mã viết hoa => mã. Bảng chưa có → []. */
    public static function active_zones($blog_id = null)
    {
        global $wpdb;
        $zt = $wpdb->get_blog_prefix((int) ($blog_id ?: get_current_blog_id())) . 'local_warehouse_zone';
        if (!self::table_exists($zt)) {
            return [];
        }
        $out = [];
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        foreach ((array) $wpdb->get_col("SELECT zone_code FROM `{$zt}` WHERE is_deleted = 0 OR is_deleted IS NULL") as $z) {
            $z = trim((string) $z);
            if ($z !== '') $out[strtoupper($z)] = $z;
        }
        return $out;
    }

    /**
     * [2026-12-26 Võ Hoàng] Mã kho bán của shop đang mở theo cài đặt BH17 đã kéo (dòng kho của chi nhánh); '' khi chưa kéo / chưa có mã chi
     * nhánh. Chỉ đọc, không đổi nguồn / cờ dự phòng của yêu cầu đang chạy. Dùng ghi kho bán lên dòng bán của đơn kế toán chép về (đóng góp)
     */
    public static function sale_warehouse()
    {
        $branch = self::branch_code();
        if ($branch === '') {
            return '';
        }
        $keep = [self::$fallbacks, self::$sources];
        [$tenant, $gift] = self::sale_setting_rows($branch);
        $wh = self::settings_from_rows($tenant, $gift, $branch)['warehouses'];
        [self::$fallbacks, self::$sources] = $keep;
        return trim((string) ($wh['sale'] ?? ''));
    }

    /**
     * Tồn của shop theo mã, ĐVT nhỏ nhất: phiếu local_ledger ĐÃ DUYỆT loại 1 (nhập) / 2 (xuất, trừ) / 3 (nhập trả) / 21 (điều chỉnh, theo dấu)
     * — cùng công thức TGS_POS_Realtime_Inventory — cộng chuyển kho mạng (TGS_Global_Transfer::net, nếu có). Không kẹp về 0 (kế toán trả tồn âm).
     * held = 0 (chưa giữ chỗ ở WP); total = available; z = 0 (WP chưa tách tồn không hoá đơn).
     * [2026-12-26 Võ Hoàng] $scope sale | gift. Shop nhiều kho (warehouse_scope khác null): sale chỉ đếm dòng không ghi kho / ghi kho bán
     * (+ chuyển kho mạng — phiếu chuyển giữa shop vào kho bán); gift chỉ đếm dòng ghi kho quà (chuyển kho mạng theo kho: transfer_net). Kho lỗi KTL, kho phụ
     * không bao giờ vào tồn bán. Shop một kho / nguồn ketoan / chưa biết kho bán: cộng cả shop như cũ, gift = sale (cờ stock-gift=sale) (đóng góp)
     */
    public static function stock_rows(array $skus, $blog_id, $scope = 'sale')
    {
        global $wpdb;
        $wh = self::warehouse_scope($blog_id);
        if ($scope === 'gift' && (!$wh || $wh['gift'] === null)) {
            self::$fallbacks[] = 'stock-gift=sale'; // chưa có kho quà riêng: tồn quà = tồn kho bán (như kế toán giftWarehouse null).
        }
        $zone_sql = '';
        $zone_args = [];
        if ($wh && $scope === 'gift' && $wh['gift'] !== null) {
            $zone_sql = ' AND li.local_ledger_item_warehouse_zone = %s';
            $zone_args = [$wh['gift']];
        } elseif ($wh) {
            $zone_sql = " AND (li.local_ledger_item_warehouse_zone IS NULL OR li.local_ledger_item_warehouse_zone = '' OR li.local_ledger_item_warehouse_zone = %s)";
            $zone_args = [$wh['sale']];
        }
        if (!$skus) {
            return [];
        }
        $qty = array_fill_keys($skus, 0.0);
        $prefix = $wpdb->get_blog_prefix($blog_id);
        $items = $prefix . 'local_ledger_item';
        $ledger = $prefix . 'local_ledger';
        if (self::table_exists($items) && self::table_exists($ledger)) {
            $ph = implode(',', array_fill(0, count($skus), '%s'));
            $sql = "SELECT li.local_product_sku AS sku,
                           SUM(CASE WHEN li.local_ledger_item_type = 1 THEN li.quantity
                                    WHEN li.local_ledger_item_type = 2 THEN -li.quantity
                                    WHEN li.local_ledger_item_type = 3 THEN li.quantity
                                    WHEN li.local_ledger_item_type = 21 THEN li.quantity
                                    ELSE 0 END) AS qty
                      FROM `{$items}` li
                      INNER JOIN `{$ledger}` l ON l.local_ledger_id = li.local_ledger_id
                     WHERE l.local_ledger_approver_status = 1
                       AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                       AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                       AND li.local_ledger_item_type IN (1, 2, 3, 21)
                       AND li.local_product_sku IN ({$ph}){$zone_sql}
                     GROUP BY li.local_product_sku";
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            foreach ((array) $wpdb->get_results($wpdb->prepare($sql, ...array_merge($skus, $zone_args)), ARRAY_A) as $row) {
                $sku = trim((string) $row['sku']);
                if (array_key_exists($sku, $qty)) {
                    $qty[$sku] += (float) $row['qty'];
                }
            }
        } else {
            self::$fallbacks[] = 'stock=no-ledger';
        }
        if (class_exists('TGS_Global_Transfer')) {
            foreach ((array) self::transfer_net($blog_id, $skus, $wh, $wh && $scope === 'gift' && $wh['gift'] !== null ? 'gift' : 'sale') as $sku => $n) {
                if (array_key_exists((string) $sku, $qty)) {
                    $qty[(string) $sku] += (float) $n;
                }
            }
        }
        $out = [];
        foreach ($skus as $sku) {
            $v = self::num(round($qty[$sku], 6));
            $out[] = ['sku' => $sku, 'available' => $v, 'held' => 0, 'total' => $v, 'z' => 0];
        }
        return $out;
    }

    /**
     * [2026-12-26 Võ Hoàng] Nhiều kho — chuyển kho mạng (TGS_Global_Transfer, một phiếu hai đầu, mỗi đầu ghi phân kho from_zone / to_zone) theo
     * ĐÚNG KHO như dòng sổ (chốt anh Hoàng 26/12: ghi đúng kho khi nhập và chuyển kho). Trước đây tồn bán cộng mọi lần chuyển của shop bất kể kho,
     * tồn quà bỏ hẳn chuyển kho → hàng chuyển vào KKM / kho phụ lại thành tồn bán, KKM không thấy hàng vào.
     *   $wh null (shop một kho / ketoan / chưa biết kho bán) → TGS_Global_Transfer::net cả shop như cũ;
     *   sale → lần chuyển ghi phân kho trống hoặc đúng kho bán (cùng luật dòng sổ); gift → lần chuyển ghi đúng kho quà;
     *   KTL / kho phụ → không vào tồn bán / quà.
     * tsm cũ không có movements_sql: sale như cũ (cả shop), gift không cộng chuyển kho (như trước PR này). @return array<string, float>
     */
    public static function transfer_net($blog_id, array $skus, ?array $wh, $scope = 'sale')
    {
        if (!$skus || !class_exists('TGS_Global_Transfer')) {
            return [];
        }
        if ($scope === 'gift' && (!$wh || $wh['gift'] === null)) {
            $scope = 'sale'; // chưa có kho quà riêng: quà = kho bán
        }
        if (!$wh) {
            return method_exists('TGS_Global_Transfer', 'net') ? (array) TGS_Global_Transfer::net($blog_id, $skus) : [];
        }
        if (!method_exists('TGS_Global_Transfer', 'movements_sql')) {
            return $scope === 'gift' || !method_exists('TGS_Global_Transfer', 'net') ? [] : (array) TGS_Global_Transfer::net($blog_id, $skus);
        }
        global $wpdb;
        $ph = implode(',', array_fill(0, count($skus), '%s'));
        $zone = $scope === 'gift' ? 'm.zone = %s' : "(m.zone IS NULL OR m.zone = '' OR m.zone = %s)";
        $sql = 'SELECT m.sku AS k, SUM(m.qty) AS q FROM (' . TGS_Global_Transfer::movements_sql($blog_id) . ") m WHERE m.sku IN ({$ph}) AND {$zone} GROUP BY m.sku";
        $out = [];
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        foreach ((array) $wpdb->get_results($wpdb->prepare($sql, ...array_merge($skus, [$scope === 'gift' ? $wh['gift'] : $wh['sale']])), ARRAY_A) as $r) {
            $out[(string) $r['k']] = (float) $r['q'];
        }
        return $out;
    }

    /* ------------------------------------------------------------------ */
    /* Khách                                                               */
    /* ------------------------------------------------------------------ */

    /** SĐT chuẩn hoá như kế toán normalizePhone: chỉ chữ số, 84xxxxxxxxx → 0xxxxxxxxx. */
    public static function normalize_phone($raw)
    {
        $d = preg_replace('/\D/', '', (string) $raw);
        return (strpos($d, '84') === 0 && strlen($d) === 11) ? '0' . substr($d, 2) : $d;
    }

    /**
     * Tra khách cùng luật kế toán searchCustomers: q rỗng → khách mua gần nhất ở shop; q gần như toàn số (≥ 3 số) → khớp một phần SĐT,
     * trùng đúng đứng đầu; còn lại → tên (đủ mọi từ) hoặc mã. Nguồn: khách của shop (local_ledger_person loại 2) trước, rồi danh bạ khách
     * mạng (global_customer_directory) cho SĐT chưa có. Số đơn / lần mua cuối đếm từ phiếu bán (loại 10) của shop.
     */
    public static function search_customers($q, $blog_id)
    {
        global $wpdb;
        $q = trim($q);
        $prefix = $wpdb->get_blog_prefix($blog_id);
        $person = $prefix . 'local_ledger_person';
        $ledger = $prefix . 'local_ledger';
        $dir = $wpdb->base_prefix . 'global_customer_directory';
        $has_person = self::table_exists($person);
        $has_ledger = self::table_exists($ledger);
        $digits = preg_replace('/\D/', '', $q);
        $rows = [];
        $base = "SELECT local_ledger_person_id AS pid, local_ledger_person_code AS code, local_ledger_person_name AS name, local_ledger_person_phone AS phone,
                        local_ledger_person_address AS address, local_ledger_person_tax_code AS tax, local_ledger_person_email AS email
                   FROM `{$person}`
                  WHERE local_ledger_person_type = 2 AND (is_deleted = 0 OR is_deleted IS NULL) AND COALESCE(local_ledger_person_status, 1) <> 0";
        if ($q === '') {
            if ($has_person && $has_ledger) {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $recent = (array) $wpdb->get_col("SELECT local_ledger_person_id FROM `{$ledger}` WHERE local_ledger_type = 10 AND local_ledger_person_id > 0
                    AND (is_deleted = 0 OR is_deleted IS NULL) GROUP BY local_ledger_person_id ORDER BY MAX(created_at) DESC LIMIT " . self::CUSTOMER_LIMIT);
                if ($recent) {
                    $ids = implode(',', array_map('intval', $recent));
                    $by = [];
                    foreach ((array) $wpdb->get_results("{$base} AND local_ledger_person_id IN ({$ids})", ARRAY_A) as $r) { // phpcs:ignore
                        $by[(int) $r['pid']] = $r;
                    }
                    foreach ($recent as $id) {
                        if (isset($by[(int) $id])) {
                            $rows[] = $by[(int) $id];
                        }
                    }
                }
            }
            return self::with_orders($rows, $ledger, $has_ledger);
        }
        $by_phone = strlen($digits) >= 3 && strlen($digits) >= strlen(preg_replace('/\s/', '', $q)) - 1;
        if ($has_person) {
            if ($by_phone) {
                $sql = $wpdb->prepare("{$base} AND REPLACE(REPLACE(REPLACE(local_ledger_person_phone, ' ', ''), '.', ''), '-', '') LIKE %s
                    ORDER BY (REPLACE(REPLACE(REPLACE(local_ledger_person_phone, ' ', ''), '.', ''), '-', '') = %s) DESC, local_ledger_person_name ASC LIMIT %d",
                    '%' . $wpdb->esc_like($digits) . '%', $digits, self::CUSTOMER_LIMIT);
            } else {
                $words = array_filter(preg_split('/\s+/u', $q) ?: []);
                $cond = implode(' AND ', array_fill(0, count($words), 'local_ledger_person_name LIKE %s'));
                $params = array_merge(['%' . $wpdb->esc_like($q) . '%'], array_map(static function ($w) use ($wpdb) { return '%' . $wpdb->esc_like($w) . '%'; }, $words), [self::CUSTOMER_LIMIT]);
                $sql = $wpdb->prepare("{$base} AND (local_ledger_person_code LIKE %s OR ({$cond})) ORDER BY local_ledger_person_name ASC LIMIT %d", ...$params);
            }
            $rows = (array) $wpdb->get_results($sql, ARRAY_A); // phpcs:ignore
        }
        // Danh bạ khách cả mạng: bù SĐT chưa có ở shop.
        if (count($rows) < self::CUSTOMER_LIMIT && self::table_exists($dir)) {
            $have = [];
            foreach ($rows as $r) {
                $have[self::normalize_phone($r['phone'])] = true;
            }
            $dbase = "SELECT 0 AS pid, customer_code AS code, customer_name AS name, customer_phone AS phone, customer_address AS address,
                             customer_tax_code AS tax, customer_email AS email, order_count AS dir_count, last_purchased_at AS dir_last
                        FROM `{$dir}` WHERE (is_deleted = 0 OR is_deleted IS NULL)";
            if ($by_phone) {
                $sql = $wpdb->prepare("{$dbase} AND customer_phone LIKE %s ORDER BY (customer_phone = %s) DESC, customer_name ASC LIMIT %d", '%' . $wpdb->esc_like($digits) . '%', $digits, self::CUSTOMER_LIMIT);
            } else {
                $words = array_filter(preg_split('/\s+/u', $q) ?: []);
                $cond = implode(' AND ', array_fill(0, count($words), 'customer_name LIKE %s'));
                $params = array_merge(['%' . $wpdb->esc_like($q) . '%'], array_map(static function ($w) use ($wpdb) { return '%' . $wpdb->esc_like($w) . '%'; }, $words), [self::CUSTOMER_LIMIT]);
                $sql = $wpdb->prepare("{$dbase} AND (customer_code LIKE %s OR ({$cond})) ORDER BY customer_name ASC LIMIT %d", ...$params);
            }
            foreach ((array) $wpdb->get_results($sql, ARRAY_A) as $r) { // phpcs:ignore
                $p = self::normalize_phone($r['phone']);
                if ($p === '' || isset($have[$p]) || count($rows) >= self::CUSTOMER_LIMIT) {
                    continue;
                }
                $have[$p] = true;
                $rows[] = $r;
            }
        }
        return self::with_orders($rows, $ledger, $has_ledger);
    }

    /** Dòng khách → khuôn Customer (id = mã khách, không có thì SĐT — mã khách của POS là SĐT, chốt Q7). */
    private static function with_orders(array $rows, $ledger, $has_ledger)
    {
        global $wpdb;
        $stats = [];
        $ids = array_values(array_filter(array_map(static function ($r) { return (int) $r['pid']; }, $rows)));
        if ($ids && $has_ledger) {
            $in = implode(',', $ids);
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            foreach ((array) $wpdb->get_results("SELECT local_ledger_person_id AS pid, COUNT(*) AS n, MAX(created_at) AS last FROM `{$ledger}`
                WHERE local_ledger_type = 10 AND (is_deleted = 0 OR is_deleted IS NULL) AND local_ledger_person_id IN ({$in}) GROUP BY local_ledger_person_id", ARRAY_A) as $s) {
                $stats[(int) $s['pid']] = $s;
            }
        }
        $out = [];
        foreach ($rows as $r) {
            $phone = self::normalize_phone($r['phone'] ?? '');
            $code = trim((string) ($r['code'] ?? ''));
            $s = $stats[(int) $r['pid']] ?? null;
            $last = $s ? $s['last'] : ($r['dir_last'] ?? null);
            $out[] = [
                'id' => $code !== '' ? $code : $phone,
                'name' => (string) ($r['name'] ?? ''),
                'phone' => $phone,
                'address' => (string) ($r['address'] ?? ''),
                'taxCode' => (string) ($r['tax'] ?? ''),
                'email' => (string) ($r['email'] ?? ''),
                'orderCount' => (int) ($s ? $s['n'] : ($r['dir_count'] ?? 0)),
                'lastOrderAt' => $last ? gmdate('c', (int) strtotime($last . ' ' . (function_exists('wp_timezone_string') ? wp_timezone_string() : 'UTC'))) : null,
            ];
        }
        return $out;
    }

    /* ------------------------------------------------------------------ */
    /* Hình thức TT, kênh bán                                              */
    /* ------------------------------------------------------------------ */

    /** Loại hình thức theo mã kế toán (kế toán domain/order.ts paymentKind). */
    public static function payment_kind($code)
    {
        $map = ['TM' => 'cash', 'CK' => 'transfer', 'QR' => 'qr', 'POS' => 'card', 'VOUCHER' => 'voucher', 'CONGNO' => 'credit', 'DOI_TRU' => 'offset'];
        return $map[strtoupper((string) $code)] ?? 'transfer';
    }

    /**
     * Hình thức TT (chốt 23/12): bảng G4b {base}tgs_acc_md_payment_method (cầu nối kéo từ kế toán, mã = mã kế toán) → chỉ Tiền mặt.
     * Không dùng bảng cũ global_payment_method (không có mã kế toán). Bỏ ghi nợ / đối trừ như kế toán bootstrap-get.ts (D-MP-7).
     */
    public static function payment_methods()
    {
        global $wpdb;
        $t = $wpdb->base_prefix . 'tgs_acc_md_payment_method';
        $out = [];
        if (self::table_exists($t)) {
            $active = self::has_column($t, 'is_active') ? ' AND is_active = 1' : '';
            $order = self::has_column($t, 'sort_order') ? 'COALESCE(sort_order, 999999), source_code' : 'source_code';
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            foreach ((array) $wpdb->get_results("SELECT source_code, name FROM `{$t}` WHERE is_deleted = 0{$active} ORDER BY {$order}", ARRAY_A) as $r) {
                $code = (string) $r['source_code'];
                $kind = self::payment_kind($code);
                if ($code === '' || $kind === 'credit' || $kind === 'offset' || isset($out[$code])) {
                    continue;
                }
                $out[$code] = ['code' => $code, 'name' => (string) ($r['name'] ?: $code), 'kind' => $kind, 'accountingCode' => $code];
            }
        }
        if ($out) {
            self::$sources['payment'] = 'g4b';
            return array_values($out);
        }
        self::$sources['payment'] = 'cash-only';
        self::$fallbacks[] = 'payment=cash-only';
        return [['code' => 'TM', 'name' => 'Tiền mặt', 'kind' => 'cash', 'accountingCode' => 'TM']];
    }

    /** Cột bắt buộc của bảng G4b {base}tgs_acc_md_sale_setting (open-ketoan-bridge c3e3ddd, class-tgs-acc-masterdata-sync.php KINDS['sale_setting'] + cột chung). */
    const SALE_SETTING_COLUMNS = ['source', 'source_code', 'version', 'tenant_ref', 'scope_type', 'branch_code', 'setting_group', 'return_days', 'return_cross_shop',
        'features', 'sale_warehouse', 'gift_warehouse', 'gift_issue', 'payload', 'is_deleted'];

    /**
     * Phần bootstrap lấy từ cài đặt bán hàng BH17 mà cầu nối G4b kéo về bảng {base}tgs_acc_md_sale_setting (docs/G4B-KEO-DINH-NGHIA-KM.md §3.5):
     *   dòng `<tenant>|pos`          scope_type tenant, setting_group pos  — return_days, return_cross_shop, features (JSON), payload.values = toàn bộ BH17
     *   dòng `<tenant>|gift:<chi nhánh>` scope_type branch, setting_group gift_warehouse — sale_warehouse, gift_warehouse, gift_issue
     * Chọn dòng kho quà theo mã chi nhánh của shop; dòng tenant là dòng cùng tenant_ref với dòng kho quà đó, không có dòng kho quà thì chỉ
     * nhận khi mạng có đúng MỘT tenant (nhiều tenant mà không biết shop thuộc tenant nào → không đoán, dùng mặc định). Bỏ dòng is_deleted.
     * Hạn trả + trả khác shop: ưu tiên hàm của cầu nối TGS_Acc_Masterdata_Sync::return_policy($branch, $tenant) nếu có; không có thì tính
     * từ payload.values theo cùng luật (bootstrap-get.ts:105-108). Bảng thiếu / sai cột → mặc định.
     */
    public static function sale_setting_bootstrap($branch)
    {
        [$tenant, $gift] = self::sale_setting_rows($branch);
        $helper = null;
        if ($tenant && class_exists('TGS_Acc_Masterdata_Sync') && method_exists('TGS_Acc_Masterdata_Sync', 'return_policy')) {
            $hp = TGS_Acc_Masterdata_Sync::return_policy($branch, (string) $tenant['tenant_ref']);
            $helper = is_array($hp) ? $hp : null;
        }
        $out = self::settings_from_rows($tenant, $gift, $branch, $helper);
        self::$sources['setting'] = $tenant ? 'g4b' : 'default';
        self::$sources['returnPolicy'] = $helper ? 'helper' : ($tenant ? 'table' : 'default');
        self::$sources['gift'] = $gift ? 'g4b' : 'default';
        if (!$tenant) {
            self::$fallbacks[] = 'setting=default';
        }
        return $out;
    }

    /**
     * Dòng tenant + dòng kho quà của shop (hoặc null). Chỉ đọc; bảng chưa có / thiếu cột → [null, null].
     *
     * @return array{0: array|null, 1: array|null}
     */
    public static function sale_setting_rows($branch)
    {
        global $wpdb;
        $t = $wpdb->base_prefix . 'tgs_acc_md_sale_setting';
        if (!self::table_exists($t)) {
            return [null, null];
        }
        foreach (self::SALE_SETTING_COLUMNS as $c) {
            if (!self::has_column($t, $c)) {
                self::$fallbacks[] = 'setting=bad-shape';
                return [null, null];
            }
        }
        $cols = 'source_code, version, tenant_ref, scope_type, branch_code, setting_group, return_days, return_cross_shop, features, sale_warehouse, gift_warehouse, gift_issue, payload';
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT {$cols} FROM `{$t}` WHERE is_deleted = 0 AND source = 'ketoan'
            AND ((scope_type = 'tenant' AND setting_group = 'pos') OR (scope_type = 'branch' AND setting_group = 'gift_warehouse' AND branch_code = %s))
            ORDER BY id", (string) $branch), ARRAY_A);
        return self::pick_sale_setting_rows($rows, $branch);
    }

    /** Hàm thuần của sale_setting_rows(): chọn dòng tenant của shop + dòng kho quà theo mã chi nhánh. */
    public static function pick_sale_setting_rows(array $rows, $branch)
    {
        $tenants = [];
        $gifts = [];
        foreach ($rows as $r) {
            if (!empty($r['is_deleted'])) {
                continue;
            }
            if (($r['scope_type'] ?? '') === 'tenant' && ($r['setting_group'] ?? '') === 'pos' && (string) ($r['tenant_ref'] ?? '') !== '') {
                $tenants[(string) $r['tenant_ref']] = $r;
            } elseif (($r['scope_type'] ?? '') === 'branch' && ($r['setting_group'] ?? '') === 'gift_warehouse' && (string) ($r['branch_code'] ?? '') === (string) $branch) {
                $gifts[] = $r;
            }
        }
        $gift = null;
        foreach ($gifts as $g) {
            if (isset($tenants[(string) $g['tenant_ref']])) {
                $gift = $g; // dòng kho quà có tenant đã kéo
                break;
            }
        }
        if (!$gift && count($gifts) === 1) {
            $gift = $gifts[0];
        }
        if ($gift) {
            return [$tenants[(string) $gift['tenant_ref']] ?? null, $gift];
        }
        return [count($tenants) === 1 ? reset($tenants) : null, null];
    }

    /**
     * Hàm thuần: dòng tenant / kho quà (+ kết quả return_policy của cầu nối nếu có) → phần bootstrap, cùng luật kế toán (settings.ts,
     * domain/returns.ts, bootstrap-get.ts:105-122). Không có dòng tenant → mặc định của kế toán (chốt 23/12): 3 ngày
     * (settings.ts:72), trả khác shop cùng MST — returnCrossShop mặc định true (settings.ts:77, áp ở :148) → acceptsOtherShop → same_tax_code
     * (bootstrap-get.ts:107, domain/returns.ts:221-222); không bắt buộc ca, tính năng tắt trừ giftZ. Kho quà / kho bán lấy từ dòng kho quà của chi nhánh (kế toán đã kiểm KKM / đang dùng, lỗi ở gift_issue).
     */
    public static function settings_from_rows($tenant, $gift, $branch, $helper = null)
    {
        $payload = $tenant ? json_decode((string) ($tenant['payload'] ?? ''), true) : null;
        $v = is_array($payload) && is_array($payload['values'] ?? null) ? $payload['values'] : [];
        $feat = $tenant ? json_decode((string) ($tenant['features'] ?? ''), true) : null;
        $feat = is_array($feat) ? $feat : [];
        if (is_array($helper) && isset($helper['days'], $helper['crossShop'])) {
            $policy = ['days' => (int) $helper['days'], 'crossShop' => $helper['crossShop'] === 'same_tax_code' ? 'same_tax_code' : 'same_shop'];
        } elseif ($tenant) {
            $days = is_numeric($tenant['return_days'] ?? null) ? (int) $tenant['return_days'] : (is_int($v['returnDays'] ?? null) ? $v['returnDays'] : 3);
            foreach (is_array($v['returnDaysByShop'] ?? null) ? $v['returnDaysByShop'] : [] as $x) {
                if (!is_string($x) || ($i = strpos($x, '=')) === false || $i === 0) {
                    continue;
                }
                $d = trim(substr($x, $i + 1));
                if (trim(substr($x, 0, $i)) === (string) $branch && preg_match('/^\d{1,2}$/', $d) && (int) $d <= 60) {
                    $days = (int) $d;
                }
            }
            // Giá trị lạ / thiếu → mặc định kế toán true (settings.ts:148).
            $on = $tenant['return_cross_shop'] !== null && $tenant['return_cross_shop'] !== '' ? (bool) (int) $tenant['return_cross_shop']
                : (is_bool($v['returnCrossShop'] ?? null) ? $v['returnCrossShop'] : true);
            $off = array_map('strval', is_array($v['returnCrossShopOffShops'] ?? null) ? $v['returnCrossShopOffShops'] : []);
            $policy = ['days' => max(0, min(60, $days)), 'crossShop' => $on && !in_array((string) $branch, $off, true) ? 'same_tax_code' : 'same_shop'];
        } else {
            $policy = ['days' => 3, 'crossShop' => 'same_tax_code']; // mặc định kế toán (chốt 23/12)
        }
        $f = static function ($k) use ($feat) { return ($feat[$k] ?? null) === true; };
        $logo = is_string($v['receiptLogoUrl'] ?? null) ? substr(trim($v['receiptLogoUrl']), 0, 500) : '';
        return [
            'returnPolicy' => $policy,
            'requireOpenShift' => ($v['requireOpenShift'] ?? null) === true,
            'warehouses' => [
                'sale' => $gift && is_string($gift['sale_warehouse'] ?? null) ? (string) $gift['sale_warehouse'] : '',
                'gift' => $gift && is_string($gift['gift_warehouse'] ?? null) && $gift['gift_warehouse'] !== '' ? (string) $gift['gift_warehouse'] : null,
                'giftIssue' => $gift && is_string($gift['gift_issue'] ?? null) && $gift['gift_issue'] !== '' ? (string) $gift['gift_issue'] : null,
            ],
            'manualPromo' => $f('manualPromoAll'),
            'features' => ['customerEdit' => $f('customerEdit'), 'stockOthers' => $f('stockOthers'), 'sellOnCredit' => $f('sellOnCredit'),
                'onlineOrders' => $f('onlineOrders'), 'invoiceHold' => $f('invoiceHold'), 'shipCollect' => $f('shipCollect'), 'giftZ' => true],
            'receipt' => ['logoUrl' => preg_match('#^(https?://|/)\S+$#i', $logo) ? $logo : '',
                'website' => is_string($v['receiptWebsite'] ?? null) ? mb_substr(trim($v['receiptWebsite']), 0, 200) : ''],
        ];
    }

    /** Kênh bán: bảng G4b {base}tgs_acc_md_channel (đang dùng, theo thứ tự) → danh sách nguồn bán của POS (TGS_POS_Sale_Source). */
    public static function sale_sources()
    {
        global $wpdb;
        $t = $wpdb->base_prefix . 'tgs_acc_md_channel';
        $out = [];
        if (self::table_exists($t)) {
            $active = self::has_column($t, 'is_active') ? ' AND is_active = 1' : '';
            $kind = self::has_column($t, 'channel_kind') ? 'channel_kind' : "''";
            $order = self::has_column($t, 'sort_order') ? 'sort_order, source_code' : 'source_code';
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            foreach ((array) $wpdb->get_results("SELECT source_code, name, {$kind} AS kind FROM `{$t}` WHERE is_deleted = 0{$active} ORDER BY {$order}", ARRAY_A) as $r) {
                if ((string) $r['source_code'] === '') {
                    continue;
                }
                $out[] = ['code' => (string) $r['source_code'], 'name' => (string) ($r['name'] ?: $r['source_code']), 'kind' => $r['kind'] === 'online' ? 'online' : 'offline'];
            }
        }
        self::$sources['channel'] = $out ? 'g4b' : 'pos-list';
        if (!$out) {
            self::$fallbacks[] = 'channel=pos-list';
            $list = class_exists('TGS_POS_Sale_Source') ? (array) TGS_POS_Sale_Source::options() : ['Gần shop'];
            foreach ($list as $name) {
                $out[] = ['code' => (string) $name, 'name' => (string) $name, 'kind' => 'offline'];
            }
        }
        return $out;
    }

    /* ------------------------------------------------------------------ */

    /** { ok: true, data } như kế toán; không đệm; header ghi nguồn và các dự phòng đã dùng (không chứa dữ liệu khách). */
    private static function ok($data)
    {
        $res = new WP_REST_Response(['ok' => true, 'data' => $data], 200);
        $res->header('Cache-Control', 'no-store');
        $res->header('X-TGS-POS-Source', 'wp');
        if (self::$fallbacks) {
            $res->header('X-TGS-POS-Fallback', implode(',', array_unique(self::$fallbacks)));
        }
        if (self::$sources) {
            $res->header('X-TGS-POS-Sources', implode(',', array_map(static function ($k, $v) { return $k . '=' . $v; }, array_keys(self::$sources), self::$sources)));
        }
        return $res;
    }
}

TGS_POS_Doc_Lap_Rest::init();
