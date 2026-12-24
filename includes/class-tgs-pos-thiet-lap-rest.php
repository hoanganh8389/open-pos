<?php
// [2026-11-25 Võ Hoàng] REST cho 3 màn React nhóm "Thiết lập": Đăng ký max hàng có sẵn, Đăng ký max hàng mới, Sắp xếp kệ kiểm kho (đóng góp)
/**
 * REST `tgs-pos/v1` cho các màn Thiết lập mở từ menu đầu máy bán React. Không viết lại cách ghi: mọi endpoint ghi đều chạy CHÍNH
 * handler AJAX cũ qua TGS_POS_Ajax_Bridge (giữ kiểm nonce, kiểm quyền xem màn `stock-max-registration` của TGS_Permission, kiểm dữ
 * liệu, giao dịch START/COMMIT, ghi log phiếu) — nên phiếu và cấu hình ghi ra y hệt trang cũ.
 *
 * Bối cảnh (đọc thẳng hàm mà template cũ gọi khi vẽ trang):
 *   GET  /stock-max/context                       TGS_POS_Stock_Max_Helper::is_warehouse_blog / current_blog_name
 *
 * Đăng ký max hàng có sẵn (pos-stock-max-existing.php, AJAX tgs_pos_smr_existing_*):
 *   GET  /stock-max/existing?status=&search=      ← tgs_pos_smr_existing_list_requests (mode kho / shop theo loại site, như trang cũ)
 *   GET  /stock-max/existing/products?search=&all= ← tgs_pos_smr_existing_products
 *   POST /stock-max/sell-speed { skus }            ← tgs_pos_smr_sell_speed           (POST vì "toàn bộ sản phẩm" là ~19.500 mã)
 *   GET  /stock-max/sell-speed/detail?sku=         ← tgs_pos_smr_sell_speed_detail
 *   POST /stock-max/existing { request_title, note, items } ← tgs_pos_smr_existing_create_request
 *   GET  /stock-max/existing/{id}                  ← tgs_pos_smr_existing_get_request
 *   POST /stock-max/existing/{id}/save             ← tgs_pos_smr_existing_save_request             (shop sửa phiếu chờ duyệt)
 *   POST /stock-max/existing/{id}/review           ← tgs_pos_smr_existing_save_warehouse_review    (kho: max chốt + ghi chú)
 *   POST /stock-max/existing/{id}/status { status }← tgs_pos_smr_existing_update_status            (approved / cancelled)
 *   POST /stock-max/existing/{id}/apply            ← tgs_pos_smr_existing_apply_request            (ghi wp_global_sku_stock_config)
 *
 * Đăng ký max hàng mới (pos-stock-max-new.php, AJAX tgs_pos_smr_*):
 *   GET  /stock-max/new?status=&search=            ← tgs_pos_smr_list_requests
 *   GET  /stock-max/new/shops                      ← tgs_pos_smr_payload_shops
 *   GET  /stock-max/new/global-products?keyword=   ← tgs_pos_smr_search_global_products
 *   POST /stock-max/new { request_title, note, products, shop_ids } ← tgs_pos_smr_create_request
 *   GET  /stock-max/new/{id}                       ← tgs_pos_smr_get_request
 *   POST /stock-max/new/{id}/cell                  ← tgs_pos_smr_save_cell
 *   POST /stock-max/new/{id}/item-sku              ← tgs_pos_smr_save_item_sku
 *   POST /stock-max/new/{id}/item-name             ← tgs_pos_smr_save_item_name
 *   DELETE /stock-max/new/{id}/items/{itemId}      ← tgs_pos_smr_delete_item
 *   POST /stock-max/new/{id}/status { status }     ← tgs_pos_smr_update_status
 *   POST /stock-max/new/{id}/apply                 ← tgs_pos_smr_apply_request                     (ghi wp_global_sku_stock_config)
 *
 * Sắp xếp kệ kiểm kho (pos-shelf-layout.php, AJAX tgs_pos_shelf_layout_*; danh mục + tồn lấy ở GET /stock-report có sẵn):
 *   GET  /shelf-layout                             ← tgs_pos_shelf_layout_get
 *   POST /shelf-layout { shelves }                 ← tgs_pos_shelf_layout_save    (mảng rỗng = xoá cấu hình, như trang cũ)
 *   GET  /shelf-layout/sources                     ← tgs_pos_shelf_layout_sources
 *   GET  /shelf-layout/from/{blogId}               ← tgs_pos_shelf_layout_from
 *
 * Không có chứng từ kế toán: phiếu đăng ký max nằm ở bảng wp_global_stock_max_*, áp dụng thì ghi wp_global_sku_stock_config (max tồn
 * của shop); kệ là option của shop. Không đẩy gì sang kế toán, không đổi nguồn dữ liệu (không dùng /stock/max-requests của kế toán).
 * Quyền: đã đăng nhập + được dùng máy bán ở cửa hàng này (TGS_POS_Permission), như các REST tgs-pos/v1 khác; phần còn lại handler cũ
 * tự kiểm. Thiếu cầu / lớp → 503, không lỗi PHP. AJAX cũ giữ nguyên.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Thiet_Lap_Rest
{
    const NS = 'tgs-pos/v1';
    /** Handler AJAX của các trang này kiểm nonce tmd_pos_nonce. */
    const NONCE = 'tmd_pos_nonce';

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        $perm = [__CLASS__, 'can_use'];
        $text = ['type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field'];
        $any = ['type' => 'string', 'default' => ''];
        $id = '(?P<id>\d{1,12})';
        $route = static function ($path, $method, $callback, $args = []) use ($perm) {
            register_rest_route(self::NS, $path, [
                'methods' => $method,
                'callback' => [__CLASS__, $callback],
                'permission_callback' => $perm,
                'args' => $args,
            ]);
        };

        $route('/stock-max/context', 'GET', 'smr_context');

        // ── Hàng có sẵn ──
        register_rest_route(self::NS, '/stock-max/existing', [
            ['methods' => 'GET', 'callback' => [__CLASS__, 'ex_list'], 'permission_callback' => $perm, 'args' => ['status' => $text, 'search' => $text]],
            [
                'methods' => 'POST',
                'callback' => [__CLASS__, 'ex_create'],
                'permission_callback' => $perm,
                'args' => ['request_title' => $any, 'note' => $any, 'items' => ['type' => 'array', 'default' => [], 'items' => ['type' => 'object']]],
            ],
        ]);
        $route('/stock-max/existing/products', 'GET', 'ex_products', ['search' => $text, 'all' => ['type' => 'boolean', 'default' => false]]);
        $route('/stock-max/sell-speed', 'POST', 'sell_speed', ['skus' => ['type' => 'array', 'default' => [], 'items' => ['type' => 'string']]]);
        $route('/stock-max/sell-speed/detail', 'GET', 'sell_speed_detail', ['sku' => $any]);
        $route("/stock-max/existing/{$id}", 'GET', 'ex_get');
        $route("/stock-max/existing/{$id}/save", 'POST', 'ex_save', [
            'request_title' => $any, 'note' => $any, 'items' => ['type' => 'array', 'default' => [], 'items' => ['type' => 'object']],
        ]);
        $route("/stock-max/existing/{$id}/review", 'POST', 'ex_review', [
            'warehouse_note' => $any, 'items' => ['type' => 'array', 'default' => [], 'items' => ['type' => 'object']],
        ]);
        $route("/stock-max/existing/{$id}/status", 'POST', 'ex_status', ['status' => $any]);
        $route("/stock-max/existing/{$id}/apply", 'POST', 'ex_apply');

        // ── Hàng mới ──
        register_rest_route(self::NS, '/stock-max/new', [
            ['methods' => 'GET', 'callback' => [__CLASS__, 'nw_list'], 'permission_callback' => $perm, 'args' => ['status' => $text, 'search' => $text]],
            [
                'methods' => 'POST',
                'callback' => [__CLASS__, 'nw_create'],
                'permission_callback' => $perm,
                'args' => [
                    'request_title' => $any,
                    'note' => $any,
                    'products' => ['type' => 'array', 'default' => [], 'items' => ['type' => 'object']],
                    'shop_ids' => ['type' => 'array', 'default' => [], 'items' => ['type' => 'integer']],
                ],
            ],
        ]);
        $route('/stock-max/new/shops', 'GET', 'nw_shops');
        $route('/stock-max/new/global-products', 'GET', 'nw_global_products', ['keyword' => $any]);
        $route("/stock-max/new/{$id}", 'GET', 'nw_get');
        $route("/stock-max/new/{$id}/cell", 'POST', 'nw_cell', [
            'request_item_id' => ['type' => 'integer', 'required' => true],
            'request_shop_id' => ['type' => 'integer', 'required' => true],
            'max_qty' => $any,
            'note' => $any,
            'source' => ['type' => 'string', 'default' => 'shop'],
        ]);
        $route("/stock-max/new/{$id}/item-sku", 'POST', 'nw_item_sku', ['request_item_id' => ['type' => 'integer', 'required' => true], 'product_sku' => $any]);
        $route("/stock-max/new/{$id}/item-name", 'POST', 'nw_item_name', ['request_item_id' => ['type' => 'integer', 'required' => true], 'product_name' => $any]);
        $route("/stock-max/new/{$id}/items/(?P<itemId>\d{1,12})", 'DELETE', 'nw_delete_item');
        $route("/stock-max/new/{$id}/status", 'POST', 'nw_status', ['status' => $any]);
        $route("/stock-max/new/{$id}/apply", 'POST', 'nw_apply');

        // ── Kệ kiểm kho ──
        register_rest_route(self::NS, '/shelf-layout', [
            ['methods' => 'GET', 'callback' => [__CLASS__, 'shelf_get'], 'permission_callback' => $perm],
            [
                'methods' => 'POST',
                'callback' => [__CLASS__, 'shelf_save'],
                'permission_callback' => $perm,
                'args' => ['shelves' => ['type' => 'array', 'default' => [], 'items' => ['type' => 'object']]],
            ],
        ]);
        $route('/shelf-layout/sources', 'GET', 'shelf_sources');
        $route('/shelf-layout/from/(?P<blogId>\d{1,12})', 'GET', 'shelf_from');
    }

    /** Đã đăng nhập + được dùng máy bán ở cửa hàng này (thiếu lớp quyền thì đã đăng nhập là đủ, như handler AJAX cũ). */
    public static function can_use()
    {
        if (!is_user_logged_in()) {
            return new WP_Error('rest_forbidden', 'Chưa đăng nhập.', ['status' => 401]);
        }
        if (class_exists('TGS_POS_Rest_Guard') && ($denied = TGS_POS_Rest_Guard::site_denied())) {
            return $denied;
        }
        if (class_exists('TGS_POS_Permission') && !TGS_POS_Permission::current_user_can_use_pos()) {
            return new WP_Error('rest_forbidden', 'Tài khoản không được dùng máy bán ở cửa hàng này.', ['status' => 403]);
        }
        return true;
    }

    private static function err($status, $code, $message)
    {
        return new WP_Error($code, $message, ['status' => $status]);
    }

    /** Kho / shop: cùng phép tính template cũ dùng để vẽ nút (data-is-warehouse) và chọn mode danh sách. */
    private static function is_warehouse()
    {
        return class_exists('TGS_POS_Stock_Max_Helper') && TGS_POS_Stock_Max_Helper::is_warehouse_blog(get_current_blog_id());
    }

    /* ------------------------------------------------------------------ */
    /* Đăng ký max — bối cảnh                                              */
    /* ------------------------------------------------------------------ */

    public static function smr_context($r)
    {
        if (!class_exists('TGS_POS_Stock_Max_Helper')) {
            return self::err(503, 'not_ready', 'Chưa nạp chức năng đăng ký max của POS.');
        }
        $blog_id = get_current_blog_id();
        return rest_ensure_response([
            'blog_id' => $blog_id,
            'blog_name' => TGS_POS_Stock_Max_Helper::current_blog_name(),
            'is_warehouse' => self::is_warehouse(),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Đăng ký max hàng có sẵn                                             */
    /* ------------------------------------------------------------------ */

    public static function ex_list($r)
    {
        return self::bridge('tgs_pos_smr_existing_list_requests', [
            'mode' => self::is_warehouse() ? 'warehouse' : 'shop',
            'status' => (string) $r->get_param('status'),
            'search' => (string) $r->get_param('search'),
        ]);
    }

    public static function ex_products($r)
    {
        return self::bridge('tgs_pos_smr_existing_products', [
            'all' => $r->get_param('all') ? '1' : '0',
            'search' => (string) $r->get_param('search'),
        ]);
    }

    public static function sell_speed($r)
    {
        $skus = array_values(array_filter(array_map('strval', (array) $r->get_param('skus')), 'strlen'));
        return self::bridge('tgs_pos_smr_sell_speed', ['skus_json' => wp_json_encode($skus)]);
    }

    public static function sell_speed_detail($r)
    {
        return self::bridge('tgs_pos_smr_sell_speed_detail', ['product_sku' => (string) $r->get_param('sku')]);
    }

    public static function ex_create($r)
    {
        return self::bridge('tgs_pos_smr_existing_create_request', [
            'request_title' => (string) $r->get_param('request_title'),
            'note' => (string) $r->get_param('note'),
            'items_json' => wp_json_encode(self::rows($r->get_param('items'))),
        ]);
    }

    public static function ex_get($r)
    {
        return self::bridge('tgs_pos_smr_existing_get_request', ['request_id' => (string) (int) $r['id']]);
    }

    public static function ex_save($r)
    {
        return self::bridge('tgs_pos_smr_existing_save_request', [
            'request_id' => (string) (int) $r['id'],
            'request_title' => (string) $r->get_param('request_title'),
            'note' => (string) $r->get_param('note'),
            'items_json' => wp_json_encode(self::rows($r->get_param('items'))),
        ]);
    }

    public static function ex_review($r)
    {
        return self::bridge('tgs_pos_smr_existing_save_warehouse_review', [
            'request_id' => (string) (int) $r['id'],
            'warehouse_note' => (string) $r->get_param('warehouse_note'),
            'items_json' => wp_json_encode(self::rows($r->get_param('items'))),
        ]);
    }

    public static function ex_status($r)
    {
        return self::bridge('tgs_pos_smr_existing_update_status', [
            'request_id' => (string) (int) $r['id'],
            'status' => (string) $r->get_param('status'),
        ]);
    }

    public static function ex_apply($r)
    {
        return self::bridge('tgs_pos_smr_existing_apply_request', ['request_id' => (string) (int) $r['id']]);
    }

    /* ------------------------------------------------------------------ */
    /* Đăng ký max hàng mới                                                */
    /* ------------------------------------------------------------------ */

    public static function nw_list($r)
    {
        return self::bridge('tgs_pos_smr_list_requests', [
            'mode' => self::is_warehouse() ? 'warehouse' : 'shop',
            'status' => (string) $r->get_param('status'),
            'search' => (string) $r->get_param('search'),
        ]);
    }

    public static function nw_shops($r)
    {
        return self::bridge('tgs_pos_smr_payload_shops', []);
    }

    public static function nw_global_products($r)
    {
        return self::bridge('tgs_pos_smr_search_global_products', ['keyword' => (string) $r->get_param('keyword')]);
    }

    public static function nw_create($r)
    {
        return self::bridge('tgs_pos_smr_create_request', [
            'request_title' => (string) $r->get_param('request_title'),
            'note' => (string) $r->get_param('note'),
            'products_json' => wp_json_encode(self::rows($r->get_param('products'))),
            'shop_ids_json' => wp_json_encode(array_values(array_map('intval', (array) $r->get_param('shop_ids')))),
            'include_demo' => '0',
            'demo_count' => '0',
        ]);
    }

    public static function nw_get($r)
    {
        return self::bridge('tgs_pos_smr_get_request', ['request_id' => (string) (int) $r['id']]);
    }

    public static function nw_cell($r)
    {
        return self::bridge('tgs_pos_smr_save_cell', [
            'request_id' => (string) (int) $r['id'],
            'request_item_id' => (string) (int) $r->get_param('request_item_id'),
            'request_shop_id' => (string) (int) $r->get_param('request_shop_id'),
            'max_qty' => (string) $r->get_param('max_qty'),
            'note' => (string) $r->get_param('note'),
            'source' => (string) $r->get_param('source'),
        ]);
    }

    public static function nw_item_sku($r)
    {
        return self::bridge('tgs_pos_smr_save_item_sku', [
            'request_id' => (string) (int) $r['id'],
            'request_item_id' => (string) (int) $r->get_param('request_item_id'),
            'product_sku' => (string) $r->get_param('product_sku'),
        ]);
    }

    public static function nw_item_name($r)
    {
        return self::bridge('tgs_pos_smr_save_item_name', [
            'request_id' => (string) (int) $r['id'],
            'request_item_id' => (string) (int) $r->get_param('request_item_id'),
            'product_name' => (string) $r->get_param('product_name'),
        ]);
    }

    public static function nw_delete_item($r)
    {
        return self::bridge('tgs_pos_smr_delete_item', [
            'request_id' => (string) (int) $r['id'],
            'request_item_id' => (string) (int) $r['itemId'],
        ]);
    }

    public static function nw_status($r)
    {
        return self::bridge('tgs_pos_smr_update_status', [
            'request_id' => (string) (int) $r['id'],
            'status' => (string) $r->get_param('status'),
        ]);
    }

    public static function nw_apply($r)
    {
        return self::bridge('tgs_pos_smr_apply_request', ['request_id' => (string) (int) $r['id']]);
    }

    /* ------------------------------------------------------------------ */
    /* Sắp xếp kệ kiểm kho                                                 */
    /* ------------------------------------------------------------------ */

    public static function shelf_get($r)
    {
        return self::bridge('tgs_pos_shelf_layout_get', []);
    }

    /** Trang cũ gửi `shelves` là chuỗi JSON [{name, skus}]; handler tự chuẩn hoá (tên ≤ 60, bỏ mã trùng, bỏ kệ rỗng). */
    public static function shelf_save($r)
    {
        $shelves = [];
        foreach ((array) $r->get_param('shelves') as $sh) {
            if (!is_array($sh)) {
                continue;
            }
            $shelves[] = [
                'name' => (string) ($sh['name'] ?? ''),
                'skus' => array_values(array_map('strval', array_filter((array) ($sh['skus'] ?? []), 'is_scalar'))),
            ];
        }
        return self::bridge('tgs_pos_shelf_layout_save', ['shelves' => wp_json_encode($shelves)]);
    }

    public static function shelf_sources($r)
    {
        return self::bridge('tgs_pos_shelf_layout_sources', []);
    }

    public static function shelf_from($r)
    {
        return self::bridge('tgs_pos_shelf_layout_from', ['blog_id' => (string) (int) $r['blogId']]);
    }

    /* ------------------------------------------------------------------ */

    /** Mảng dòng (mỗi dòng là object) — bỏ phần tử không phải mảng, giữ nguyên khoá để handler cũ tự kiểm. */
    private static function rows($rows)
    {
        $out = [];
        foreach ((array) $rows as $row) {
            if (is_array($row)) {
                $out[] = $row;
            }
        }
        return $out;
    }

    private static function bridge($action, array $fields)
    {
        if (!class_exists('TGS_POS_Ajax_Bridge')) {
            return self::err(503, 'not_ready', 'Chưa nạp cầu gọi chức năng cũ của POS.');
        }
        try {
            return TGS_POS_Ajax_Bridge::to_rest(TGS_POS_Ajax_Bridge::call($action, $fields, self::NONCE), 'thiet_lap_failed');
        } catch (Throwable $e) {
            // Handler cũ hỏng giữa chừng (vd gọi hàm không còn — trang cũ cũng hỏng ở đúng chỗ này): trả lỗi REST thay vì lỗi PHP.
            return self::err(500, 'legacy_error', 'Chức năng cũ báo lỗi: ' . $e->getMessage());
        }
    }
}

TGS_POS_Thiet_Lap_Rest::init();
