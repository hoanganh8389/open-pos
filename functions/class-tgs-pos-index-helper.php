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

        /**
         * Vá các cột của bảng phiếu theo shop, chạy ngay khi mở trang POS.
         *
         * VÌ SAO KHÔNG ĐỂ MIGRATION CỦA tgs_shop_management LÀM
         * ------------------------------------------------------------------
         * `local_ledger_item` là bảng RIÊNG của từng shop (có prefix theo blog).
         * Migration bên tgs_shop_management chỉ chạy khi huỷ kích hoạt rồi kích hoạt
         * lại plugin — với 650+ shop thì không làm nổi. Ở đây shop chỉ cần mở POS
         * là cột tự có.
         *
         * Bên tgs_shop_management vẫn giữ migration làm lưới đỡ — hai bên đều
         * kiểm tra trước khi thêm nên chạy cả hai cũng không sao.
         *
         * Giá phải trả: một lần đọc option (autoload) sau lần đầu.
         *
         * Xem tgs_shop_management/docs/quan-ly-thue-suat.md
         */
        public static function ensure_ledger_item_columns()
        {
            static $done = false;
            if ($done) {
                return;
            }
            $done = true;

            $option_key = 'tgs_pos_ledger_item_columns_v1';
            if (get_option($option_key)) {
                return;
            }

            global $wpdb;
            $table = $wpdb->prefix . 'local_ledger_item';

            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
                // Chưa có bảng thì chưa đánh dấu xong — để lần sau thử lại.
                return;
            }

            /*
             * local_ledger_item_is_kct — cờ KHÔNG CHỊU THUẾ khoá lúc bán.
             *
             * Hàng KCT cũng lưu tax_percent = 0, nên thiếu cờ này thì hoá đơn điện
             * tử kê khai nhầm thành "thuế suất 0%" — hai thứ khác nhau về thuế.
             */
            $columns = [
                'local_ledger_item_is_kct' =>
                    "ALTER TABLE `{$table}` ADD COLUMN `local_ledger_item_is_kct` TINYINT(1) NOT NULL DEFAULT 0"
                    . " COMMENT '1 = khong chiu thue (KCT), 0 = co chiu thue theo tax_percent'"
                    . " AFTER `local_ledger_item_tax_percent`",
            ];

            $all_ok = true;
            foreach ($columns as $column => $sql) {
                $exists = $wpdb->get_var($wpdb->prepare(
                    "SHOW COLUMNS FROM `{$table}` LIKE %s",
                    $column
                ));

                if ($exists === $column) {
                    continue;
                }

                if ($wpdb->query($sql) === false) {
                    $all_ok = false;
                }
            }

            // Chỉ ghi cờ “đã xong” khi thật sự xong, không thì lần sau vá tiếp.
            if ($all_ok) {
                update_option($option_key, '1', true);
            }
        }

        /**
         * Ensure dashboard/report indexes exist on per-site ledger tables.
         */
        public static function ensure_dashboard_indexes()
        {
            global $wpdb;

            $option_key = 'tgs_pos_dashboard_indexes_checked_v2';
            if (get_option($option_key)) {
                return;
            }

            $ledger_table = $wpdb->prefix . 'local_ledger';
            $item_table = $wpdb->prefix . 'local_ledger_item';
            $meta_table = $wpdb->prefix . 'local_ledger_meta';

            $plans = [];
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $ledger_table)) === $ledger_table) {
                $plans[$ledger_table] = [
                    'idx_tgs_pos_dashboard_type_source_date' => "CREATE INDEX idx_tgs_pos_dashboard_type_source_date ON {$ledger_table} (local_ledger_type, local_ledger_source, created_at, is_deleted)",
                    'idx_tgs_pos_dashboard_receipt_date_parent' => "CREATE INDEX idx_tgs_pos_dashboard_receipt_date_parent ON {$ledger_table} (local_ledger_type, created_at, local_ledger_parent_id, is_deleted)",
                    'idx_tgs_pos_dashboard_parent_type' => "CREATE INDEX idx_tgs_pos_dashboard_parent_type ON {$ledger_table} (local_ledger_parent_id, local_ledger_type, is_deleted)",
                    'idx_tgs_pos_dashboard_meta' => "CREATE INDEX idx_tgs_pos_dashboard_meta ON {$ledger_table} (local_ledger_meta_id)",
                ];
            }
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $item_table)) === $item_table) {
                $plans[$item_table] = [
                    'idx_tgs_pos_dashboard_item_ledger' => "CREATE INDEX idx_tgs_pos_dashboard_item_ledger ON {$item_table} (local_ledger_id, is_deleted)",
                    'idx_tgs_pos_dashboard_item_source' => "CREATE INDEX idx_tgs_pos_dashboard_item_source ON {$item_table} (local_ledger_item_id, is_deleted)",
                ];
            }
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $meta_table)) === $meta_table) {
                $plans[$meta_table] = [
                    'idx_tgs_pos_dashboard_meta_id' => "CREATE INDEX idx_tgs_pos_dashboard_meta_id ON {$meta_table} (local_ledger_meta_id)",
                ];
            }

            foreach ($plans as $table => $indexes) {
                $existing = $wpdb->get_results("SHOW INDEX FROM {$table}", ARRAY_A) ?: [];
                $existing_names = array_unique(array_map(static function ($row) {
                    return (string) ($row['Key_name'] ?? '');
                }, $existing));

                foreach ($indexes as $index_name => $sql) {
                    if (!in_array($index_name, $existing_names, true)) {
                        $wpdb->query($sql);
                    }
                }
            }

            update_option($option_key, time(), false);
        }
    }
}
