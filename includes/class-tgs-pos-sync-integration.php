<?php
/**
 * TGS POS Sync Integration
 * Hook vào tgs-pos-sync để push orders lên Hub
 *
 * @package tgs_pos
 * @subpackage Includes
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Sync_Integration
{
    /**
     * Initialize hooks
     */
    public static function init()
    {
        // Hook vào tgs-pos-sync
        add_action('tgs_after_order_create', [__CLASS__, 'log_order_create'], 10, 4);
        add_action('tgs_after_order_update', [__CLASS__, 'log_order_update'], 10, 4);
        add_action('tgs_after_order_cancel', [__CLASS__, 'log_order_cancel'], 10, 1);
    }

    /**
     * Log order creation event
     *
     * @param int $ledger_id Sale ledger ID (SALE_ORDER type 10)
     * @param array $order_data Order data summary (có export_ledger_id)
     * @param array $items Order items (products_data)
     * @param array $metas Order meta data
     */
    public static function log_order_create($ledger_id, $order_data, $items, $metas)
    {
        if (!class_exists('TGS_POS_Event_Logger')) {
            return; // Plugin chưa active
        }

        global $wpdb;

        // Query bản ghi LEDGER đầy đủ 100% từ database (SALE_ORDER - type 10)
        $ledger_table = $wpdb->prefix . 'local_ledger';
        $ledger_full = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$ledger_table} WHERE local_ledger_id = %d LIMIT 1",
            $ledger_id
        ), ARRAY_A);

        if (!$ledger_full) {
            return; // Không tìm thấy ledger
        }

        // Query tất cả ITEMS đầy đủ 100% từ phiếu XUẤT KHO (SALE - type 2)
        // Phiếu xuất có parent_id = sale_order_id
        $item_table = $wpdb->prefix . 'local_ledger_item';
        $export_ledger = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_id FROM {$ledger_table}
             WHERE local_ledger_parent_id = %d
               AND local_ledger_type = 2
               AND (is_deleted = 0 OR is_deleted IS NULL)
             LIMIT 1",
            $ledger_id
        ), ARRAY_A);

        $items_full = [];
        if ($export_ledger) {
            $items_full = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$item_table}
                 WHERE local_ledger_id = %d
                   AND (is_deleted = 0 OR is_deleted IS NULL)",
                $export_ledger['local_ledger_id']
            ), ARRAY_A);
        }

        // Query META đầy đủ từ bảng meta (1-1 relationship via local_ledger_meta_id)
        $metas_full = array();
        if (!empty($ledger_full['local_ledger_meta_id'])) {
            $meta_table = $wpdb->prefix . 'local_ledger_meta';
            $meta_value = $wpdb->get_var($wpdb->prepare(
                "SELECT local_ledger_meta_value FROM {$meta_table}
                 WHERE local_ledger_meta_id = %d
                   AND (is_deleted = 0 OR is_deleted IS NULL)",
                $ledger_full['local_ledger_meta_id']
            ));

            if ($meta_value) {
                $metas_full = json_decode($meta_value, true) ?: array();
            }
        }

        // Log với dữ liệu đầy đủ 100%
        TGS_POS_Event_Logger::log_order_transaction($ledger_full, $items_full, $metas_full);
    }

    /**
     * Log order update event
     *
     * @param int $ledger_id Sale ledger ID
     * @param array $order_data Order data
     * @param array $items Order items
     * @param array $metas Order meta data
     */
    public static function log_order_update($ledger_id, $order_data, $items, $metas)
    {
        if (!class_exists('TGS_POS_Event_Logger')) {
            return;
        }

        TGS_POS_Event_Logger::log_order_transaction($order_data, $items, $metas, 'UPDATE');
    }

    /**
     * Log order cancel event
     *
     * @param int $ledger_id Sale ledger ID
     */
    public static function log_order_cancel($ledger_id)
    {
        if (!class_exists('TGS_POS_Event_Logger')) {
            return;
        }

        // Soft delete
        global $wpdb;
        $ledger_table = $wpdb->prefix . 'local_ledger';
        $wpdb->update(
            $ledger_table,
            ['deleted_at' => current_time('mysql', true)],
            ['local_ledger_id' => $ledger_id]
        );

        TGS_POS_Event_Logger::log_single_event(
            'wp_local_ledger',
            'DELETE',
            ['ledger_id' => $ledger_id]
        );
    }
}

// Initialize
TGS_POS_Sync_Integration::init();
