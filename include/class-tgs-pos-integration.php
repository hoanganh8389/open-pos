<?php
/**
 * TGS Shop Management - POS Integration
 * 
 * Tích hợp plugin POS với hệ thống quản lý kho shop con
 * Hook vào tmd_pos_order_now để tự động tạo phiếu bán hàng trong TGS
 * 
 * @package tgs_pos
 * @subpackage Integration
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Integration
{
    /**
     * Initialize integration
     */
    public static function init()
    {
        // Hook vào sau khi POS order được tạo thành công
        add_action('woocommerce_new_order', [__CLASS__, 'create_tgs_sale_from_pos_order'], 20, 1);
        
        // Hoặc hook trực tiếp vào AJAX handler (nếu cần can thiệp sớm hơn)
        add_action('wp_ajax_tmd_pos_order_now', [__CLASS__, 'hook_after_pos_order'], 999);
        add_action('wp_ajax_nopriv_tmd_pos_order_now', [__CLASS__, 'hook_after_pos_order'], 999);
    }

    /**
     * Hook sau khi POS order được tạo
     * 
     * @param int $order_id WooCommerce Order ID
     */
    public static function create_tgs_sale_from_pos_order($order_id)
    {
        // Kiểm tra xem order có phải từ POS không
        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }

        // Kiểm tra order được tạo từ POS (có thể check meta hoặc created_via)
        $created_via = $order->get_created_via();
        if ($created_via !== 'programatically') {
            // Có thể là order từ web, không phải POS
            // Hoặc check meta khác để xác định
            return;
        }

        // Kiểm tra xem đã tạo TGS sale chưa (tránh duplicate)
        $tgs_sale_id = $order->get_meta('_tgs_sale_ledger_id');
        if (!empty($tgs_sale_id)) {
            return; // Đã tạo rồi
        }

        // Kiểm tra TGS Shop Management plugin có active không
        if (!class_exists('TGS_API_Sales')) {
            return;
        }

        try {
            // Lấy thông tin order
            $order_data = self::prepare_tgs_sale_data($order);
            
            if (empty($order_data)) {
                return;
            }

            // Gọi hook để tạo phiếu bán hàng
            $result = null;
            do_action_ref_array('tgs_shop_create_sale_from_pos', [&$order_data, &$result]);

            // Lưu TGS sale ID vào order meta
            if (!is_wp_error($result) && isset($result->data['sale_ledger_id'])) {
                $order->update_meta_data('_tgs_sale_ledger_id', $result->data['sale_ledger_id']);
                $order->update_meta_data('_tgs_sale_code', $result->data['sale_code']);
                $order->save();
            }
        } catch (Exception $e) {
            // Log error nhưng không chặn POS order
            error_log('TGS POS Integration Error: ' . $e->getMessage());
        }
    }

    /**
     * Hook trực tiếp sau khi POS order được tạo (alternative method)
     */
    public static function hook_after_pos_order()
    {
        // Lấy order ID từ response (nếu có)
        // Hoặc dùng filter để hook vào cuối hàm tmd_pos_order_now
    }

    /**
     * Chuẩn bị dữ liệu để tạo phiếu bán hàng TGS từ POS order
     * 
     * @param WC_Order $order WooCommerce Order object
     * @return array|null Dữ liệu để gửi vào API, hoặc null nếu không hợp lệ
     */
    private static function prepare_tgs_sale_data($order)
    {
        global $wpdb;

        // Lấy thông tin khách hàng
        $customer_id = $order->get_customer_id();
        $customer_name = $order->get_billing_first_name() . ' ' . $order->get_billing_last_name();
        $customer_phone = $order->get_billing_phone();
        $customer_email = $order->get_billing_email();
        $customer_address = $order->get_billing_address_1();

        // Nếu không có thông tin từ billing, lấy từ customer
        if (empty($customer_name) && $customer_id > 0) {
            $customer = new WP_User($customer_id);
            $customer_name = $customer->display_name;
        }

        // Lấy thông tin từ POS customer table (nếu có)
        $pos_customer = null;
        if ($customer_id > 0) {
            $pos_customer_table = $wpdb->prefix . 'tmd_pos_customers';
            $pos_customer = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $pos_customer_table WHERE customer_id = %d",
                $customer_id
            ));
            
            if ($pos_customer) {
                $customer_name = $pos_customer->customer_name ?? $customer_name;
                $customer_phone = $pos_customer->customer_phone ?? $customer_phone;
                $customer_email = $pos_customer->customer_email ?? $customer_email;
                $customer_address = $pos_customer->customer_address_1 ?? $customer_address;
            }
        }

        // Tạo mã phiếu bán hàng
        $sale_code = 'POS-' . $order->get_id() . '-' . date('YmdHis');

        // Lấy danh sách sản phẩm từ order
        $products = [];
        $total_amount = 0;

        foreach ($order->get_items() as $item_id => $item) {
            $woo_product_id = $item->get_product_id();
            $quantity = $item->get_quantity();
            $price = $item->get_total() / $quantity; // Giá đơn vị
            $line_total = $item->get_total();

            // Tìm TGS Product ID từ WooCommerce Product
            $tgs_product_id = self::get_tgs_product_id_from_woo($woo_product_id);
            
            if (!$tgs_product_id) {
                // Nếu không tìm thấy TGS product, skip hoặc log warning
                error_log("TGS POS Integration: Không tìm thấy TGS Product ID cho WooCommerce Product ID: $woo_product_id");
                continue;
            }

            // Kiểm tra sản phẩm có theo dõi lô không
            $is_tracking = self::is_product_tracking_lot($tgs_product_id);
            
            $product_data = [
                'product_id' => $tgs_product_id,
                'quantity' => $quantity,
                'price' => $price,
                'lot_barcodes' => [], // Sẽ được xử lý ở bước sau
            ];

            // Xử lý theo 2 trường hợp:
            // 1. Sản phẩm KHÔNG theo dõi lô: tự động lấy lô gần nhất
            // 2. Sản phẩm theo dõi lô: lấy từ order meta (đã được scan từ POS)
            if ($is_tracking) {
                // Lấy lot barcodes từ order item meta (nếu có)
                $lot_barcodes = $item->get_meta('_tgs_lot_barcodes');
                if (empty($lot_barcodes)) {
                    // Nếu không có, có thể lấy từ session hoặc order meta
                    $lot_barcodes = $order->get_meta('_tgs_lot_barcodes_' . $woo_product_id);
                }
                
                if (empty($lot_barcodes)) {
                    // Nếu vẫn không có, log warning và skip sản phẩm này
                    error_log("TGS POS Integration: Sản phẩm $tgs_product_id yêu cầu theo dõi lô nhưng không có lot barcode");
                    continue;
                }
                
                $product_data['lot_barcodes'] = is_array($lot_barcodes) ? $lot_barcodes : [$lot_barcodes];
            } else {
                // Sản phẩm không theo dõi lô: tự động lấy lô gần nhất
                $nearest_lot = self::get_nearest_lot($tgs_product_id, $quantity);
                if (empty($nearest_lot)) {
                    // Nếu không có lot nào, log warning và skip sản phẩm này
                    error_log("TGS POS Integration: Sản phẩm $tgs_product_id không có lot nào còn hàng");
                    continue;
                }
                $product_data['lot_barcodes'] = $nearest_lot;
            }

            $products[] = $product_data;
            $total_amount += $line_total;
        }

        if (empty($products)) {
            return null;
        }

        // Tính discount
        $discount = $order->get_total_discount();
        $subtotal = $order->get_subtotal();
        $final_total = $order->get_total();

        // Chuẩn bị dữ liệu payload
        $payload = [
            'sale_code' => $sale_code,
            'customer_id' => 0, // Sẽ được tìm/tạo trong API
            'person_name' => $customer_name,
            'person_phone' => $customer_phone,
            'person_email' => $customer_email,
            'person_address' => $customer_address,
            'source_type' => 1, // TGS_LEDGER_SOURCE_POS
            'source_id' => (string)$order->get_id(),
            'products' => $products,
            'total_amount' => $final_total,
            'discount' => $discount,
            'discount_type' => 'amount',
            'collect_payment_now' => true, // POS thường thu tiền ngay
            'payment_receipts' => [
                [
                    'amount' => $final_total,
                    'method' => self::get_payment_method($order),
                    'note' => 'Thanh toán từ POS - Order #' . $order->get_id(),
                ]
            ],
            'sale_note' => $order->get_customer_note() ?: 'Đơn hàng từ POS',
            'employee_id' => get_current_user_id(),
        ];

        return $payload;
    }

    /**
     * Lấy TGS Product ID từ WooCommerce Product ID
     * 
     * @param int $woo_product_id WooCommerce Product ID
     * @return int|null TGS Product ID hoặc null nếu không tìm thấy
     */
    private static function get_tgs_product_id_from_woo($woo_product_id)
    {
        global $wpdb;

        // Cách 1: Tìm từ meta _tgs_product_id trong WooCommerce product
        $tgs_product_id = get_post_meta($woo_product_id, '_tgs_product_id', true);
        if (!empty($tgs_product_id)) {
            return intval($tgs_product_id);
        }

        // Cách 2: Tìm từ bảng local_product_name qua meta JSON
        $table = $wpdb->prefix . 'local_product_name';
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") !== $table) {
            return null;
        }

        $result = $wpdb->get_var($wpdb->prepare(
            "SELECT local_product_name_id 
             FROM $table 
             WHERE local_product_meta LIKE %s 
             AND is_deleted = 0 
             LIMIT 1",
            '%"woo_product_id":' . $woo_product_id . '%'
        ));

        return $result ? intval($result) : null;
    }

    /**
     * Kiểm tra sản phẩm có theo dõi lô không
     * 
     * @param int $tgs_product_id TGS Product ID
     * @return bool
     */
    private static function is_product_tracking_lot($tgs_product_id)
    {
        global $wpdb;

        $table = $wpdb->prefix . 'local_product_name';
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") !== $table) {
            return false;
        }

        $is_tracking = $wpdb->get_var($wpdb->prepare(
            "SELECT local_product_is_tracking 
             FROM $table 
             WHERE local_product_name_id = %d 
             AND is_deleted = 0",
            $tgs_product_id
        ));

        return intval($is_tracking) === 1;
    }

    /**
     * Lấy lô gần nhất cho sản phẩm (sản phẩm không theo dõi lô)
     * 
     * @param int $tgs_product_id TGS Product ID
     * @param float $quantity Số lượng cần
     * @return array Danh sách lot barcodes
     */
    private static function get_nearest_lot($tgs_product_id, $quantity)
    {
        global $wpdb;

        $table = $wpdb->prefix . 'local_product_lot';
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") !== $table) {
            return [];
        }

        // Lấy các lot còn active, sắp xếp theo ngày sản xuất (mới nhất trước)
        $lots = $wpdb->get_results($wpdb->prepare(
            "SELECT local_product_lot_id, local_product_lot_barcode, exp_date, mfg_date
             FROM $table
             WHERE local_product_name_id = %d
             AND is_deleted = 0
             AND local_product_lot_is_active = 1
             ORDER BY mfg_date DESC, created_at DESC
             LIMIT %d",
            $tgs_product_id,
            intval($quantity)
        ));

        $lot_barcodes = [];
        foreach ($lots as $lot) {
            if (!empty($lot->local_product_lot_barcode)) {
                $lot_barcodes[] = $lot->local_product_lot_barcode;
            }
        }

        return $lot_barcodes;
    }

    /**
     * Lấy phương thức thanh toán từ order
     * 
     * @param WC_Order $order
     * @return string
     */
    private static function get_payment_method($order)
    {
        $payment_method = $order->get_payment_method();
        
        // Map payment methods
        $method_map = [
            'cod' => 'cash',
            'bacs' => 'bank_transfer',
            'cheque' => 'check',
            'paypal' => 'paypal',
        ];

        return $method_map[$payment_method] ?? 'cash';
    }
}

// Initialize integration nếu cả 2 plugin đều active
if (class_exists('TGS_API_Sales')) {
    TGS_POS_Integration::init();
}

