<?php
/**
 * Plugin Name: TGS - POS Bán hàng
 * Description: Update tính năng + UI Mobile
 * Version: Beta 1.0.5
 * Author: TGS Team
 * Author URI: http://bizgpt.vn/
 * Text Domain: tgs-pos
 * Domain Path: /languages/
 * Requires at least: 5.1
 * Requires PHP: 7.4
 * Wp tested up to: 6.4.1
 *
 */

// Exit if accessed directly
defined('ABSPATH') || exit;
global $wpdb;

if (!defined('TMDPOS_PLUGIN_PATH')) {
    define('TMDPOS_PLUGIN_PATH', plugin_dir_path(__FILE__));
}

if (!defined('TMDPOS_PLUGIN_URL')) {
    define('TMDPOS_PLUGIN_URL', plugin_dir_url(__FILE__));
}

if (!defined('TMDPOS_IMAGE_PATH')) {
    define('TMDPOS_IMAGE_PATH', TMDPOS_PLUGIN_URL . 'assets/images/');
}

if (!defined('TMDPOS_PLUGIN_VERSION')) {
    define('TMDPOS_PLUGIN_VERSION', '1.2.4');
}

if (!defined('TMDPOS_POS_TABLE')) {
    define('TMDPOS_POS_TABLE', $wpdb->prefix . 'tmd_pos');
}

// [2026-11-23 05:40 PM Johnny Chu - Chu Hoàng Anh] OKT-TOPO-4 — lớp bao kiểu cài (một site / multisite), nạp trước mọi lớp; mã chạy không gọi thẳng hàm multisite (tests/ms0-census-test.php).
require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-site.php';
// [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] SW1-8 — tgs_catalog_table dự phòng (tsm tắt → bảng mạng như cũ) + huỷ đệm theo tgs_catalog_changed.
require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-catalog-table.php';
// [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] P-0 ý 4 — tắt tsm thì POS vẫn bán: lớp tsm dùng trên đường bán có bản dự phòng (TGS_Item_Variant).
require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-tsm-fallback.php';

/*
 * Tính tiền dòng hàng — bản riêng của POS để plugin chạy độc lập, không phụ
 * thuộc tgs_shop_management. Nạp SỚM NHẤT vì gần như mọi luồng bán / trả / đổi
 * đều gọi tới. Phải giữ giống TGS_Money bên tgs_shop_management.
 */
require_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-money.php';

/*
 * Tầng cache: adapter sang plugin tgs_cache + các reader dữ liệu dùng chung.
 * Nạp sớm để mọi module gọi được. Không có tgs_cache vẫn chạy (lùi về nhớ trong request).
 * Xem includes/cache/bootstrap.php và tgs_cache/docs/README.md.
 */
require_once TMDPOS_PLUGIN_PATH . 'includes/cache/bootstrap.php';

/*
 * Tự vá dữ liệu cũ của từng site, mỗi site đúng một lần, ngay lần đầu có người
 * mở trang. Không phải chạy tay 650 shop.
 */
require_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-data-migration.php';
TGS_POS_Data_Migration::init();

// Nhật ký JSONL dùng chung (per-website, tự dọn 10 ngày) — nạp sớm để mọi module
// gọi được. Không cần bảng DB. Xem functions/class-tgs-pos-jsonl-log.php.
require_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-jsonl-log.php';

/*
 * Phiếu luân chuyển nội bộ (xuất 12 / nhận 13). Đọc và duyệt thẳng trên bảng
 * dữ liệu nên nạp ở đây, không đợi tgs_shop_management hay
 * tgs-transfer-management. Xem docs/phieu-noi-bo.md.
 */
require_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-internal-transfer-service.php';
// Chi nhánh HTsoft của site (đọc danh mục local) + dữ liệu HTsoft CHỈ ĐỌC (giá/tên/thuế tại quầy, gom phiếu cho nút SO).
// Không còn đẩy gì sang HTsoft (bỏ 20/10/2026).
require_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-htsoft-sale-code.php';
require_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-htsoft-data.php';
// ĐVT dòng giỏ theo Bảng gốc trước khi ghi phiếu.
require_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-unit-normalizer.php';
require_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-transfer-so-config.php';

if (!function_exists('tmdpos_run_installers')) {
    /**
     * Install POS pages on activation.
     * Tạo bảng POS Site Permissions để phân quyền theo site.
     */
    function tmdpos_run_installers()
    {
        // Chỉ chuẩn bị các trang POS cần thiết
        if (class_exists('Tmdpos_Init')) {
            $bootstrap = new Tmdpos_Init();
            if (method_exists($bootstrap, 'tmdpos_add_pos_screen')) {
                $bootstrap->tmdpos_add_pos_screen();
            }
        }

        // Tạo bảng POS Site Permissions
        if (class_exists('TGS_POS_Site_Permission')) {
            $perm = TGS_POS_Site_Permission::get_instance();
            if (method_exists($perm, 'create_table')) {
                $perm->create_table();
            }
        }
    }
}

// Ensure installers run when plugin is activated.
register_activation_hook(__FILE__, 'tmdpos_run_installers');

// Load POS plugin (không cần WooCommerce nữa)
include_once TMDPOS_PLUGIN_PATH . 'include/class-tmdpos-init.php';
if (class_exists('Tmdpos_Init') && empty($GLOBALS['tmdpos_init_instance'])) {
    $GLOBALS['tmdpos_init_instance'] = new Tmdpos_Init();
}

/*
 * Danh mục hình thức thanh toán — nạp SỚM vì quỹ tiền, thống kê, phiếu thu và
 * nhãn bill đều hỏi lại nó. Xem class-tgs-pos-payment-method.php.
 */
$payment_method_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-payment-method.php';
if (file_exists($payment_method_file)) {
    require_once $payment_method_file;
}

// Giao diện màn bán hàng — mỗi site tự chọn, lưu bằng option
$shop_theme_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-shop-theme.php';
if (file_exists($shop_theme_file)) {
    require_once $shop_theme_file;
    TGS_POS_Shop_Theme::register();

    // Trang xem shop nào đang dùng giao diện nào — chỉ nạp trong wp-admin,
    // màn bán hàng không cần biết gì về nó.
    $shop_theme_report_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-shop-theme-report.php';
    if (is_admin() && file_exists($shop_theme_report_file)) {
        require_once $shop_theme_report_file;
        TGS_POS_Shop_Theme_Report::register();
    }
}

/*
 * Luồng bán hàng màn chạm bản 2 — mặc định TẮT, bật theo từng site bằng option
 * tgs_pos_mobile_v2. Nạp SAU class giao diện vì nó khai thêm hai khoá vào bảng
 * giao diện (để `?shop_theme=dien_thoai_v2` xem thử được).
 *
 * Xem PLAN_MOBILE_POS_FLOW.md và includes/class-tgs-pos-mobile-v2.php.
 */
$mobile_v2_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-mobile-v2.php';
if (file_exists($mobile_v2_file)) {
    require_once $mobile_v2_file;
}

/*
 * Hộp hỏi shop thích bày màn bán hàng kiểu nào — hỏi đúng một lần, lưu vào
 * option của site. Nạp SAU class mobile-v2 vì nó ghi vào công tắc của class đó
 * (TGS_POS_Mobile_V2::OPTION_PC).
 *
 * Nạp ở CẢ hai phía: màn bán hàng cần để hỏi, wp-admin cần để báo cáo đọc được
 * câu trả lời.
 */
$pc_ux_choice_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-pc-ux-choice.php';
if (file_exists($pc_ux_choice_file)) {
    require_once $pc_ux_choice_file;
    TGS_POS_PC_UX_Choice::init();
}

// Mã phiếu bán theo cách đặt của phần mềm cũ: {mã shop}{AA}{5 số}
$sale_code_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-sale-code.php';
if (file_exists($sale_code_file)) {
    require_once $sale_code_file;
}

// Nguồn bán (thay ô "Hình thức GH" cũ) — danh sách dùng chung cho giao diện
// và cho phần kiểm tra ở server. Xem class-tgs-pos-sale-source.php.
$sale_source_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-sale-source.php';
if (file_exists($sale_source_file)) {
    require_once $sale_source_file;
}

// Lý do xuất — cùng lý do tồn tại với nguồn bán ở trên. Xem
// class-tgs-pos-export-reason.php.
$export_reason_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-export-reason.php';
if (file_exists($export_reason_file)) {
    require_once $export_reason_file;
}

// Load POS permission helper
$permission_helper_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-permission.php';
if (file_exists($permission_helper_file)) {
    require_once $permission_helper_file;
}

$viettel_invoice_bootstrap_file = WP_PLUGIN_DIR . '/tgs-viettel-invoice/tgs-viettel-invoice.php';
if (!class_exists('TGS_Viettel_Invoice_Plugin') && file_exists($viettel_invoice_bootstrap_file)) {
    require_once $viettel_invoice_bootstrap_file;
}

// Load POS Site Permission (phân quyền POS theo site)
$site_permission_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-site-permission.php';
if (file_exists($site_permission_file)) {
    require_once $site_permission_file;
}
// [2026-12-22] PH-7 / SEC-06: REST màn sau bán tôn trọng chế độ phân quyền POS của site.
if (file_exists(TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-rest-guard.php')) {
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-rest-guard.php';
    // [2026-12-22] SEC-01/02/03/07: cổng quyền chung cho mọi REST tgs-pos/v1 và AJAX của plugin.
    TGS_POS_Rest_Guard::init();
}
// [2027-01-02 Võ Hoàng] G11 bước 2: token thiết bị cho app máy tính (ghép máy bằng mã một lần, thu hồi được) — đăng nhập thay thu ngân chỉ ở route bán.
require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-device-token.php';

// Schema Guard: tự vá cột thiếu cho bảng theo-site khi NVBH mở POS
// (migration của tgs_shop_management chỉ chạy ở wp-admin của từng shop).
$schema_guard_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-schema-guard.php';
if (file_exists($schema_guard_file)) {
    require_once $schema_guard_file;
    TGS_POS_Schema_Guard::init();
}

// Load Recon Gate (chặn bán hàng khi shop chưa giải trình chênh lệch tồn kho)
$recon_gate_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-recon-gate.php';
if (file_exists($recon_gate_file)) {
    require_once $recon_gate_file;
    TGS_POS_Recon_Gate::init();
}

// Load QR Config (shop tự cấu hình QR nhận tiền + trang tổng hợp toàn hệ thống)
$qr_config_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-qr-config.php';
if (file_exists($qr_config_file)) {
    require_once $qr_config_file;
    TGS_POS_QR_Config::init();

    // Đầu giao diện POS: menu Thiết lập -> Cấu hình QR, và modal nhắc shop chưa khai báo
    $qr_frontend_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-qr-frontend.php';
    if (file_exists($qr_frontend_file)) {
        require_once $qr_frontend_file;
        TGS_POS_QR_Frontend::init();
    }
}

// Load Activity Logger (JSONL logging system)
$activity_logger_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-activity-logger.php';
if (file_exists($activity_logger_file)) {
    require_once $activity_logger_file;
}

// Load Activity Hook (hook vào các AJAX endpoints)
$activity_hook_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-activity-hook.php';
if (file_exists($activity_hook_file)) {
    require_once $activity_hook_file;
}

// Load Realtime Inventory (query tồn kho từ wp_global_daily_rollup)
$realtime_inventory_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-realtime-inventory.php';
if (file_exists($realtime_inventory_file)) {
    require_once $realtime_inventory_file;
}

// Load Realtime Inventory AJAX
$realtime_inventory_ajax_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-realtime-inventory-ajax.php';
if (file_exists($realtime_inventory_ajax_file)) {
    require_once $realtime_inventory_ajax_file;
}

// Load Index Helper (auto-create indexes nếu chưa có)
$index_helper_file = TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-index-helper.php';
if (file_exists($index_helper_file)) {
    require_once $index_helper_file;

    /*
     * ─── VÁ CỘT BẢNG PHIẾU NGAY KHI SHOP MỞ TRANG ───────────────────────────
     *
     * `local_ledger_item` là bảng RIÊNG của từng shop. Migration bên
     * tgs_shop_management chỉ chạy lúc kích hoạt plugin — không thể bắt 650+
     * shop huỷ kích hoạt rồi kích hoạt lại. Ở đây chỉ cần vào phần mềm là xong.
     *
     * Bám theo cách TGS_POS_Data_Migration đang làm: template_redirect cho
     * trang POS (chạy ở front-end), admin_init cho quản trị vào wp-admin.
     *
     * Sau lần đầu chỉ tốn một lần đọc option (autoload) rồi thoát.
     */
    $tgs_pos_ensure_ledger_columns = static function () {
        if (class_exists('TGS_POS_Index_Helper')) {
            TGS_POS_Index_Helper::ensure_ledger_item_columns();
        }
    };
    add_action('template_redirect', $tgs_pos_ensure_ledger_columns, 1);
    add_action('admin_init', $tgs_pos_ensure_ledger_columns, 1);
}

/*
 * PWA màn bán hàng — "Thêm vào màn hình chính" để có app riêng.
 * manifest + service worker là FILE TĨNH (assets/pwa/), web server phục vụ
 * thẳng, KHÔNG đụng PHP. Class chỉ in thẻ <head>. Xem class-tgs-pos-pwa.php.
 */
$pwa_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-pwa.php';
if (file_exists($pwa_file)) {
    require_once $pwa_file;
    TGS_POS_PWA::register();
}

/*
 * POS React — từ 26/11/2026 mọi shop: /pos/* trả vỏ React, màn bán PHP cũ không mở được nữa.
 * Xem docs/ke-hoach-react-api/04 §3.
 */
// [2026-11-25 Võ Hoàng] Mô hình thanh menu màn bán — partial POS cũ và máy bán React dùng chung.
require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-header-menu.php';
// [2026-12-24 02:44 PM Võ Hoàng] Góp ý 24/12: trang đăng nhập POS ở /pos/, đăng xuất về đó, nhân viên không phải quản trị không vào wp-admin (đóng góp)
require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-login.php';
$react_shell_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-react-shell.php';
if (file_exists($react_shell_file)) {
    require_once $react_shell_file;
    // [2026-11-26 Võ Hoàng] Bỏ màn "POS → Máy bán" (đổi React ↔ POS cũ, S002-14): anh Hoàng chốt chỉ còn React, không đổi qua lại.
    // Shop đã bật React: bản sao chứng từ từ PG (ledger-mirror) + hàng rào chặn ghi chứng từ bán ngoài bản sao.
    // Xem docs/ke-hoach-react-api/08 §3, §6.
    // [2026-12-23 Nguyễn Văn Thủy] G2 — công tắc nguồn chứng từ theo shop + khoá đường kế toán ghi ngược (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-source-mode.php';
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-ketoan-guard.php';
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-ledger-mirror.php';
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-mirror-tax-adjust.php'; // phiếu hoàn React → điều chỉnh hoá đơn Viettel
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-write-fence.php';
    // Cổng QR chuyển khoản cho POS React: tạo mã, kiểm ngân hàng (gom theo shop), báo module pos (docs 10 Q2).
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-qr-gateway.php';
    // Hoá đơn điện tử: tra đơn PG → phiếu bán bản sao để gọi AJAX của tgs-viettel-invoice (C5, Q3).
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-einvoice-gateway.php';
    // Chế độ dự phòng (D4): đơn → local_ledger theo docs 20 khi API kế toán chết.
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-order-mapper.php';
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-fallback.php';
    // [2026-12-24 Võ Hoàng] G5 — luật kiểm đơn (hàm thuần, bản PHP của pos-core orderRules.ts; bộ giỏ mẫu tests/golden-carts) (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-order-rules.php';
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-return-rules.php'; // G8: luật hoàn / đổi của kế toán (shop local)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-bill-z.php'; // [2026-12-30 Võ Hoàng] G7: luật bill Z của kế toán (shop local), bản PHP của pos-core billZ.ts (đóng góp)
    // [2026-12-24 Võ Hoàng] G5 — nền ghi gốc cho shop nguồn `local` (cổng quyền, bảng) + WP cấp số phiếu bán theo dải 200 số / máy (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-local-api.php';
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-local-sequence.php';
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-local-manual.php';
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-local-return-approvers.php'; // G8: người duyệt trả / đổi (shop local)
    // [2026-12-24 Võ Hoàng] G5 — ca bán + đơn bán ghi gốc ở WP cho shop nguồn `local` (sổ + hộp thư đi G6 một giao dịch) (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-local-shift.php';
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-local-orders.php';
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-local-heartbeat.php'; // G9a: nhịp kết nối máy, chặn lạm dụng dấu bán mất mạng
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-local-voucher.php'; // [2027-01-02 Võ Hoàng] G10: voucher / điểm ở shop local — kế toán kiểm + trừ lúc bán qua cầu nối (đóng góp)
    // [2026-12-25 Võ Hoàng] G8 — đơn QR chờ tiền của shop `local`: WP tự xác nhận khi khớp sao kê, xác nhận tay / huỷ / tạo mã mới (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-local-qr.php';
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-local-returns.php'; // G8: hoàn / đổi ghi gốc WP (shop local)
    // [2026-12-24 Võ Hoàng] G6 — hộp thư đi sang kế toán (đường gửi do cầu nối gắn) + đối soát hằng đêm của shop nguồn `local` (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-local-outbox.php';
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-local-reconcile.php';
    // [2026-12-25 Võ Hoàng] G7 — khuyến mãi tại chỗ: luật Core bản PHP + bảng mạng chương trình / hạn mức + API đọc cho máy bán, hàm ghi cho cầu nối (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/promo-core/class-tgs-pos-promo-rest.php';
    // [2026-12-24 Nguyễn Văn Thủy] G6b — vé quét BH10 (chỉ phieu-ban:read, gắn chi nhánh) của tài khoản kỹ thuật theo shop, quản trị mạng bật (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-sweep-ticket.php';
    // [2026-11-21 Võ Hoàng] NT-BH-035 §3.6 — thêm khách trên máy bán không cần đơn: website gọi kế toán qua cầu nối (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-customer-gateway.php';
    // [2026-12-25 Võ Hoàng] G8 — khách ở shop nguồn `local`: tạo / sửa ở WP trước, hộp thư đi pos.customer, nhật ký từng trường (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-local-customers.php';
    // [2026-11-25 Võ Hoàng] REST cho màn React thay trang phụ: Sổ CSKH, Nhật ký hoạt động, Cài đặt, Giao diện bán hàng, Đào tạo (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-backoffice-rest.php';
    // [2026-12-07 05:30 PM Võ Hoàng] Màn Đơn hàng: phiếu BH10 Bán lẻ kế toán lập (bản sao cầu nối ghi) — chỉ xem, không cộng (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-ketoan-orders-rest.php';
    // [2026-11-25 Võ Hoàng] Màn React thay trang cũ: giao dịch thanh toán, kiểm tra gửi thuế (+ hoá đơn Viettel qua REST), cấu hình QR (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-ajax-bridge.php';
    add_filter('rest_post_dispatch', ['TGS_POS_Ajax_Bridge', 'forward_request_id'], 10, 3);
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-payment-transactions-gateway.php';
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-einvoice-rest.php';
    // [2026-11-25 Võ Hoàng] Màn React "Kiểm tra gửi thuế": gửi lại, tra số, đền bù, HĐ thay thế, ngày HĐ, điều chỉnh hoàn, nhật ký CQT (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-einvoice-thao-tac-rest.php';
    // [2027-01-02 Võ Hoàng] G9c — hàng chờ hoá đơn khi mất mạng (shop nguồn local, công tắc theo shop, mặc định tắt) (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-einvoice-queue.php';
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-einvoice-queue-rest.php';
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-qr-config-gateway.php';
    // [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 7: đổi mật khẩu ngay trên POS — POST tgs-pos/v1/me/password (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-password-gateway.php';
    // [2026-11-25 Võ Hoàng] Màn React kho: phiếu chuyển kho, nhật ký, đề nghị chuyển kho, báo cáo chuyển kho nội bộ — REST chạy đúng AJAX cũ (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-kho-chuyen-rest.php';
    // [2026-11-25 Võ Hoàng] Màn React thay trang quỹ: Quản lý quỹ (sổ quỹ két), Phiếu chuyển tiền — REST gọi đúng lõi của AJAX cũ (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-quy-rest.php';
    // [2026-11-25 Võ Hoàng] Màn React kho: báo cáo tồn kho, sổ kho theo mặt hàng, thẻ kho chi tiết, phiếu xuất điều chỉnh (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-kho-ton-xuat-rest.php';
    // [2026-11-25 Võ Hoàng] Màn React Thiết lập: đăng ký max hàng có sẵn / hàng mới, sắp xếp kệ kiểm kho — REST chạy đúng handler AJAX cũ (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-thiet-lap-rest.php';
    // [2026-11-25 Võ Hoàng] Màn React tạo / sửa đề nghị chuyển kho — REST chạy đúng AJAX cũ tgs_pos_poa_* (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-de-nghi-rest.php';
    // [2026-12-23 Nguyễn Văn Thủy] G3 — API đọc ở WP cùng hợp đồng /pos/* của kế toán, chỉ đọc, chưa nối màn bán (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-doc-lap-rest.php';
    // [2026-11-26 Võ Hoàng] Đề nghị điều chuyển (POS React): tồn + chi nhánh nhận đọc từ kế toán (đóng góp)
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-de-nghi-ketoan.php';
    // Bản sao sổ từ kế toán: app Core tgs-wp gửi sự kiện máy bán (webhook ký HMAC) → local_ledger của shop (D17).
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-ketoan-events.php';
    // Khuyến mại (NT-BH-025): chuyển chương trình còn hiệu lực của tgs_selling_policy sang bản nháp khuyến mại kế toán —
    // chạy tay một lần: wp tgs-pos promo-migrate [--dry-run]
    require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-promo-migrate.php';
}

// Enqueue Realtime Inventory JS + Search Cache JS
add_action('admin_enqueue_scripts', function($hook) {
    // Chỉ load trên trang POS
    if (strpos($hook, 'tgs-pos') === false && !isset($_GET['tgs_pos_view'])) {
        return;
    }

    // Search Cache (load trước để realtime inventory có thể dùng)
    wp_enqueue_script(
        'tgs-pos-search-cache',
        TMDPOS_PLUGIN_URL . 'assets/js/tgs-pos-search-cache.js',
        ['jquery'],
        TMDPOS_PLUGIN_VERSION,
        true
    );

    // Realtime Inventory
    wp_enqueue_script(
        'tgs-pos-realtime-inventory',
        TMDPOS_PLUGIN_URL . 'assets/js/tgs-pos-realtime-inventory.js',
        ['jquery', 'tgs-pos-search-cache'],
        TMDPOS_PLUGIN_VERSION,
        true
    );

    wp_localize_script('tgs-pos-realtime-inventory', 'tgs_pos_inventory_config', [
        'ajaxurl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('tgs_pos_nonce'),
    ]);
});