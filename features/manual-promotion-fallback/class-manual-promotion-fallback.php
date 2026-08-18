<?php

defined('ABSPATH') || exit;

final class TGS_POS_Manual_Promotion_Fallback
{
    const OPTION_KEY = 'tgs_admin_feature_settings';
    const FEATURE_KEY = 'pos_manual_promotion_fallback';
    const SOURCE = 'pos_manual_fallback';
    const NETWORK_OPTION_KEY = 'tgs_pos_manual_promotion_network_override';
    const NETWORK_NONCE_ACTION = 'tgs_admin_settings_nonce';

    public static function init()
    {
        add_action('tgs_admin_settings_feature_sections', [__CLASS__, 'render_admin_setting']);
        add_action('tgs_pos_promotion_chip_actions', [__CLASS__, 'render_gift_button']);
        add_action('tgs_pos_compact_promotion_modal_extensions', [__CLASS__, 'render_modal_extension']);
        add_filter('tgs_pos_validate_order_products', [__CLASS__, 'validate_order_products'], 10, 2);
        add_filter('tgs_pos_order_item_extra_meta', [__CLASS__, 'append_order_item_meta'], 10, 2);
        add_action('wp_ajax_tgs_pos_manual_promotion_network_get', [__CLASS__, 'ajax_get_network_override']);
        add_action('wp_ajax_tgs_pos_manual_promotion_network_save', [__CLASS__, 'ajax_save_network_override']);
    }

    public static function is_enabled()
    {
        $network = self::get_network_override();
        if ($network['enabled']) {
            return $network['value'];
        }

        $settings = get_option(self::OPTION_KEY, []);
        return is_array($settings) && !empty($settings[self::FEATURE_KEY]);
    }

    /**
     * Cấu hình ghi đè toàn mạng (network). Khi 'enabled' = true, 'value' sẽ được
     * áp dụng cho TẤT CẢ website, bất kể cấu hình per-site trong self::OPTION_KEY.
     * Tắt 'enabled' đi thì cấu hình per-site của từng site được dùng lại nguyên vẹn,
     * vì thao tác này không hề ghi đè lên self::OPTION_KEY của từng site.
     *
     * @return array{enabled: bool, value: bool}
     */
    public static function get_network_override()
    {
        $default = ['enabled' => false, 'value' => true];

        if (!is_multisite()) {
            return $default;
        }

        $stored = get_site_option(self::NETWORK_OPTION_KEY, []);
        if (!is_array($stored)) {
            return $default;
        }

        return [
            'enabled' => !empty($stored['enabled']),
            'value' => !empty($stored['value']),
        ];
    }

    private static function check_network_admin_permission()
    {
        if (!is_multisite()) {
            wp_send_json_error(['message' => 'Chức năng này chỉ áp dụng cho WordPress multisite.'], 400);
        }

        if (!is_super_admin() && !current_user_can('manage_network_options')) {
            wp_send_json_error(['message' => 'Bạn không có quyền thao tác trên toàn bộ website.'], 403);
        }
    }

    public static function ajax_get_network_override()
    {
        check_ajax_referer(self::NETWORK_NONCE_ACTION, 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Bạn không có quyền truy cập.'], 403);
        }

        wp_send_json_success(self::get_network_override());
    }

    public static function ajax_save_network_override()
    {
        check_ajax_referer(self::NETWORK_NONCE_ACTION, 'nonce');
        self::check_network_admin_permission();

        $enabled = intval($_POST['override_enabled'] ?? 0) === 1;
        $value = intval($_POST['override_value'] ?? 1) === 1;

        update_site_option(self::NETWORK_OPTION_KEY, [
            'enabled' => $enabled,
            'value' => $value,
        ]);

        wp_send_json_success([
            'enabled' => $enabled,
            'value' => $value,
            'message' => !$enabled
                ? 'Đã TẮT ghi đè toàn site. Cấu hình riêng từng website được áp dụng trở lại.'
                : ($value
                    ? 'Đã BẬT ghi đè toàn site: cho phép khuyến mại thủ công ở mọi website.'
                    : 'Đã BẬT ghi đè toàn site: khoá khuyến mại thủ công ở mọi website.'),
        ]);
    }

    public static function render_admin_setting()
    {
        require __DIR__ . '/views/admin-setting.php';
    }

    public static function render_modal_extension()
    {
        if (!self::is_enabled()) {
            return;
        }

        require __DIR__ . '/views/promotion-modal-extension.php';
    }

    public static function render_gift_button()
    {
        if (!self::is_enabled()) {
            return;
        }

        require __DIR__ . '/views/gift-button.php';
    }

    public static function validate_order_products($products, $request_items = [])
    {
        if (!is_array($products)) {
            return new WP_Error('invalid_products', 'Danh sách sản phẩm không hợp lệ.');
        }

        $has_manual = false;
        foreach ($products as $product) {
            if (is_array($product) && !empty($product['manual_promotion'])) {
                $has_manual = true;
                break;
            }
        }

        if (!$has_manual) {
            return $products;
        }

        if (!self::is_enabled()) {
            return new WP_Error('manual_promotion_disabled', 'Khuyến mại thủ công đang bị tắt. Vui lòng tải lại POS.');
        }

        global $wpdb;
        $product_table = $wpdb->base_prefix . 'global_product_name';
        $operator_id = get_current_user_id();
        $created_at = current_time('mysql');
        $requested_quantity = [];
        $sale_items_by_cart_key = [];
        foreach ((array) $request_items as $request_item) {
            if (!is_array($request_item)) {
                continue;
            }
            $cart_key = sanitize_text_field($request_item['cartKey'] ?? '');
            $is_gift = !empty($request_item['gift_type'])
                || !empty($request_item['is_gift'])
                || !empty($request_item['manualPromotionGift'])
                || !empty($request_item['promotionGiftShadow']);
            if ($cart_key !== '' && !$is_gift) {
                $sale_items_by_cart_key[$cart_key] = $request_item;
            }
        }
        foreach ($products as $product) {
            if (!is_array($product)) {
                continue;
            }
            $id = intval($product['tgs_product_id'] ?? $product['product_id'] ?? 0);
            if ($id > 0) {
                $requested_quantity[$id] = floatval($requested_quantity[$id] ?? 0)
                    + max(0.0, floatval($product['quantity'] ?? 0));
            }
        }

        foreach ($products as $index => $product) {
            if (!is_array($product) || empty($product['manual_promotion'])) {
                continue;
            }

            $manual = is_array($product['manual_promotion']) ? $product['manual_promotion'] : [];
            $source = sanitize_key($manual['source'] ?? '');
            $kind = sanitize_key($manual['kind'] ?? '');
            $product_id = intval($product['tgs_product_id'] ?? $product['product_id'] ?? 0);
            $quantity = floatval($product['quantity'] ?? 0);

            if ($source !== self::SOURCE || !in_array($kind, ['gift', 'discount'], true)) {
                return new WP_Error('invalid_manual_promotion', 'Dữ liệu khuyến mại thủ công không hợp lệ.');
            }

            if ($product_id <= 0 || $quantity <= 0) {
                return new WP_Error('invalid_manual_product', 'Sản phẩm hoặc số lượng khuyến mại thủ công không hợp lệ.');
            }

            $catalog = $wpdb->get_row($wpdb->prepare(
                "SELECT global_product_name_id, global_product_sku, global_product_tax, global_product_is_tracking
                 FROM {$product_table}
                 WHERE global_product_name_id = %d
                 LIMIT 1",
                $product_id
            ), ARRAY_A);

            if (!$catalog) {
                return new WP_Error('manual_product_not_found', 'Không tìm thấy sản phẩm khuyến mại thủ công trong danh mục.');
            }

            if (class_exists('TGS_POS_Global_Products')) {
                $stock = TGS_POS_Global_Products::get_current_stock($product_id, 'id', get_current_blog_id());
                if ($stock !== null && floatval($requested_quantity[$product_id] ?? 0) > floatval($stock)) {
                    return new WP_Error(
                        'manual_gift_out_of_stock',
                        sprintf('Sản phẩm %s không đủ tồn để áp dụng khuyến mại thủ công.', $catalog['global_product_sku'])
                    );
                }
            }

            if ((int) ($catalog['global_product_is_tracking'] ?? 0) === 1) {
                $lots = is_array($product['lot_barcodes'] ?? null) ? array_filter($product['lot_barcodes']) : [];
                if (count($lots) < (int) ceil($quantity)) {
                    return new WP_Error(
                        'manual_gift_missing_lots',
                        sprintf('Quà thủ công %s chưa chọn đủ mã lô/HSD.', $catalog['global_product_sku'])
                    );
                }
            }

            $input_type = sanitize_key($manual['input_type'] ?? ($kind === 'gift' ? 'percent' : ''));
            $input_value = max(0.0, floatval($manual['input_value'] ?? ($kind === 'gift' ? 100 : 0)));
            $reason = sanitize_textarea_field($manual['reason'] ?? '');
            $price = max(0.0, floatval($product['price'] ?? 0));
            $tax_percent = max(0.0, min(100.0, floatval($catalog['global_product_tax'] ?? 0)));
            $unit_ratio = max(1.0, floatval($product['unit_ratio'] ?? 1));
            $parent_cart_key = '';
            $parent_product_id = 0;
            $parent_sku = '';
            $parent_name = '';

            if ($kind === 'gift') {
                $parent_cart_key = sanitize_text_field($manual['parent_cart_key'] ?? '');
                $parent_product_id = intval($manual['parent_product_id'] ?? 0);
                $parent_sku = sanitize_text_field($manual['parent_sku'] ?? '');
                $parent_name = sanitize_text_field($manual['parent_name'] ?? '');
                $parent_item = $sale_items_by_cart_key[$parent_cart_key] ?? null;
                $actual_parent_id = intval($parent_item['tgsProductId'] ?? $parent_item['productId'] ?? 0);
                $actual_parent_sku = sanitize_text_field($parent_item['sku'] ?? '');

                if (!$parent_item || $actual_parent_id <= 0) {
                    return new WP_Error(
                        'manual_gift_parent_missing',
                        sprintf('Quà thủ công %s chưa được gắn với một dòng hàng bán hợp lệ.', $catalog['global_product_sku'])
                    );
                }
                if (($parent_product_id > 0 && $parent_product_id !== $actual_parent_id)
                    || ($parent_sku !== '' && $actual_parent_sku !== '' && $parent_sku !== $actual_parent_sku)) {
                    return new WP_Error(
                        'manual_gift_parent_changed',
                        sprintf('Dòng hàng bán gắn với quà %s đã thay đổi. Vui lòng chọn lại quà.', $catalog['global_product_sku'])
                    );
                }

                $parent_product_id = $actual_parent_id;
                $parent_sku = $actual_parent_sku;
                $parent_name = sanitize_text_field($parent_item['name'] ?? $parent_name);
                $products[$index]['is_gift'] = 1;
                $products[$index]['gift_type'] = 1;
                $products[$index]['discount_type'] = 'percent';
                $products[$index]['discount_value'] = 100;
                $products[$index]['discount_amount'] = $price * $quantity;
                $input_type = 'percent';
                $input_value = 100;
            } else {
                if (!in_array($input_type, ['percent', 'vnd'], true)) {
                    return new WP_Error('invalid_manual_discount_type', 'Kiểu chiết khấu thủ công không hợp lệ.');
                }
                if ($input_type === 'percent' && $input_value > 100) {
                    return new WP_Error('invalid_manual_discount_percent', 'Chiết khấu phần trăm không được vượt quá 100%.');
                }

                // Số tiền nhân viên nhập trên POS là giá sau thuế/ĐVT; DB lưu tiền trước thuế cả dòng.
                $server_value = $input_type === 'vnd'
                    ? ($input_value / (1 + $tax_percent / 100)) / $unit_ratio
                    : $input_value;
                $discount_amount = TGS_POS_Money::discount_to_amount(
                    $quantity,
                    $price,
                    $server_value,
                    $input_type
                );
                $line = TGS_POS_Money::line($quantity, $price, $discount_amount, $tax_percent);

                $products[$index]['discount_type'] = $input_type;
                $products[$index]['discount_value'] = $input_type === 'vnd'
                    ? ($quantity > 0 ? $discount_amount / $quantity : 0)
                    : $input_value;
                $products[$index]['discount_amount'] = $discount_amount;
                $products[$index]['tax_percent'] = $tax_percent;
                $products[$index]['tax_amount'] = $line['thue'];
                $products[$index]['price_after_discount'] = $quantity > 0
                    ? $line['tien_hang_sau_ck'] / $quantity
                    : $price;
            }

            $products[$index]['sku'] = sanitize_text_field($catalog['global_product_sku'] ?? ($product['sku'] ?? ''));
            $products[$index]['manual_promotion'] = [
                'version' => 1,
                'source' => self::SOURCE,
                'kind' => $kind,
                'input_type' => $input_type,
                'input_value' => $input_value,
                'reason' => $reason,
                'operator_id' => $operator_id,
                'created_at' => $created_at,
            ];
            if ($kind === 'gift') {
                $products[$index]['manual_promotion']['parent_cart_key'] = $parent_cart_key;
                $products[$index]['manual_promotion']['parent_product_id'] = $parent_product_id;
                $products[$index]['manual_promotion']['parent_sku'] = $parent_sku;
                $products[$index]['manual_promotion']['parent_name'] = $parent_name;
            }
        }

        return $products;
    }

    public static function append_order_item_meta($item_meta, $product)
    {
        if (!is_array($item_meta)) {
            $item_meta = [];
        }
        if (!is_array($product) || empty($product['manual_promotion']) || !is_array($product['manual_promotion'])) {
            return $item_meta;
        }

        $manual = $product['manual_promotion'];
        if (($manual['source'] ?? '') !== self::SOURCE) {
            return $item_meta;
        }

        $manual['discount_amount'] = max(0.0, floatval($product['discount_amount'] ?? 0));
        $manual['quantity'] = max(0.0, floatval($product['quantity'] ?? 0));
        $manual['unit_name'] = sanitize_text_field($product['unit_name'] ?? $product['unit'] ?? '');
        $manual['unit_ratio'] = max(1.0, floatval($product['unit_ratio'] ?? 1));
        $manual['sku'] = sanitize_text_field($product['sku'] ?? '');
        $item_meta['manual_promotion'] = $manual;

        return $item_meta;
    }
}
