<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TGS_POS_Index_Helper')) {
    /**
     * Auto-create indexes for wp_global_product_name if missing
     * Đảm bảo search luôn nhanh ngay cả khi migration chưa chạy
     */
    final class TGS_POS_Index_Helper
    {
        private static $checked = false;

        /**
         * Ensure search indexes exist on wp_global_product_name
         */
        public static function ensure_search_indexes()
        {
            // Chỉ check 1 lần trong 1 request
            if (self::$checked) {
                return;
            }
            self::$checked = true;

            global $wpdb;
            $table = 'wp_global_product_name';

            // Check if table exists
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
                return;
            }

            // Get existing indexes
            $existing_indexes = $wpdb->get_results("SHOW INDEX FROM {$table}", ARRAY_A);
            $index_names = array_column($existing_indexes, 'Key_name');

            // Define required indexes
            $required_indexes = [
                'idx_sku_barcode_search' => "CREATE INDEX idx_sku_barcode_search ON {$table} (global_product_sku(100), global_product_barcode_main(100))",
                'idx_name_search' => "CREATE INDEX idx_name_search ON {$table} (global_product_name(255))",
                'idx_name_fulltext' => "CREATE FULLTEXT INDEX idx_name_fulltext ON {$table} (global_product_name)",
            ];

            // Create missing indexes
            foreach ($required_indexes as $index_name => $sql) {
                if (!in_array($index_name, $index_names, true)) {
                    // Try to create index
                    $result = $wpdb->query($sql);

                    // If FULLTEXT fails, try regular index
                    if ($result === false && $index_name === 'idx_name_fulltext') {
                        // FULLTEXT already covered by idx_name_search, skip
                        continue;
                    }
                }
            }
        }
    }
}
