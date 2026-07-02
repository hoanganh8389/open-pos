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
     * @param array $order_data Order data summary (có export_ledger_id, receipt_ids)
     * @param array $items Order items (products_data)
     * @param array $metas Order meta data
     */
    public static function log_order_create($ledger_id, $order_data, $items, $metas)
    {
        if (!class_exists('TGS_POS_Event_Logger')) {
            return;
        }

        global $wpdb;
        $ledger_table = $wpdb->prefix . 'local_ledger';
        $item_table = $wpdb->prefix . 'local_ledger_item';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';

        // Extract IDs from hook params
        $export_ledger_id = $order_data['export_ledger_id'] ?? 0;
        $receipt_ids = $order_data['receipt_ids'] ?? array();

        // 1. Query SALE_ORDER ledger (type 10)
        $sale_ledger = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$ledger_table} WHERE local_ledger_id = %d LIMIT 1",
            $ledger_id
        ), ARRAY_A);

        if (!$sale_ledger) {
            return;
        }

        // 2. Query EXPORT ledger (type 2) using export_ledger_id from hook
        $export_ledger = null;
        if ($export_ledger_id) {
            $export_ledger = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$ledger_table} WHERE local_ledger_id = %d",
                $export_ledger_id
            ), ARRAY_A);
        }

        // 3. Query RECEIPT ledgers using receipt_ids from hook
        $receipt_ledgers = array();
        if (!empty($receipt_ids) && is_array($receipt_ids)) {
            $placeholders = implode(',', array_fill(0, count($receipt_ids), '%d'));
            $query = $wpdb->prepare(
                "SELECT * FROM {$ledger_table} WHERE local_ledger_id IN ({$placeholders})",
                ...$receipt_ids
            );
            $receipt_ledgers = $wpdb->get_results($query, ARRAY_A);
        }

        // 4. Query items from EXPORT ledger
        $export_items = array();
        if ($export_ledger) {
            $export_items = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$item_table}
                 WHERE local_ledger_id = %d
                   AND (is_deleted = 0 OR is_deleted IS NULL)",
                $export_ledger['local_ledger_id']
            ), ARRAY_A);
        }

        // 5. Query meta for SALE_ORDER
        $sale_meta = array();
        if (!empty($sale_ledger['local_ledger_meta_id'])) {
            $meta_value = $wpdb->get_var($wpdb->prepare(
                "SELECT local_ledger_meta_value FROM {$meta_table}
                 WHERE local_ledger_meta_id = %d
                   AND (is_deleted = 0 OR is_deleted IS NULL)",
                $sale_ledger['local_ledger_meta_id']
            ));
            if ($meta_value) {
                $sale_meta = json_decode($meta_value, true) ?: array();
            }
        }

        // 6. Query meta for each RECEIPT
        foreach ($receipt_ledgers as &$receipt) {
            if (!empty($receipt['local_ledger_meta_id'])) {
                $meta_value = $wpdb->get_var($wpdb->prepare(
                    "SELECT local_ledger_meta_value FROM {$meta_table}
                     WHERE local_ledger_meta_id = %d
                       AND (is_deleted = 0 OR is_deleted IS NULL)",
                    $receipt['local_ledger_meta_id']
                ));
                if ($meta_value) {
                    $receipt['meta'] = json_decode($meta_value, true) ?: array();
                }
            }
        }

        // Log all 3 ledgers as 1 transaction
        $full_payload = array(
            'sale_ledger' => $sale_ledger,
            'sale_meta' => $sale_meta,
            'export_ledger' => $export_ledger,
            'export_items' => $export_items,
            'receipt_ledgers' => $receipt_ledgers,
        );

        TGS_POS_Event_Logger::log_order_transaction($full_payload);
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

// Initialize - DEPRECATED: Listener đã chuyển sang tgs-pos-sync plugin
// TGS_POS_Sync_Integration::init();
