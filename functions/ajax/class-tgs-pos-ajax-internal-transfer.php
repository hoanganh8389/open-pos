<?php

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Ajax_Internal_Transfer
{
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_internal_transfer_list', [__CLASS__, 'list_tickets']);
        add_action('wp_ajax_tgs_pos_internal_transfer_detail', [__CLASS__, 'ticket_detail']);
        add_action('wp_ajax_tgs_pos_internal_transfer_approve', [__CLASS__, 'approve_ticket']);
        add_action('wp_ajax_tgs_pos_internal_transfer_reject', [__CLASS__, 'reject_ticket']);
    }

    public static function list_tickets()
    {
        self::verify_nonce();

        global $wpdb;

        $blog_id = get_current_blog_id();
        $status = sanitize_text_field(wp_unslash($_POST['status'] ?? ''));
        $direction = sanitize_text_field(wp_unslash($_POST['direction'] ?? 'all'));
        $search = sanitize_text_field(wp_unslash($_POST['search'] ?? ''));
        $limit = max(1, min(100, (int) ($_POST['limit'] ?? 50)));

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $transfer_table = $wpdb->prefix . 'transfer_ledger';

        $where = [
            '(l.is_deleted = 0 OR l.is_deleted IS NULL)',
            '(t.is_deleted = 0 OR t.is_deleted IS NULL)',
            't.transfer_type = %d',
            '((l.local_ledger_type = %d AND t.source_blog_id = %d AND l.local_ledger_id = t.source_ledger_id) OR (l.local_ledger_type = %d AND t.destination_blog_id = %d AND l.local_ledger_id = t.destination_ledger_id))',
        ];
        $params = [
            defined('TGS_TRANSFER_TYPE_INTERNAL') ? TGS_TRANSFER_TYPE_INTERNAL : 1,
            defined('TGS_LEDGER_TYPE_TRANSFER_EXPORT') ? TGS_LEDGER_TYPE_TRANSFER_EXPORT : 12,
            $blog_id,
            defined('TGS_LEDGER_TYPE_TRANSFER_IMPORT') ? TGS_LEDGER_TYPE_TRANSFER_IMPORT : 13,
            $blog_id,
        ];

        if ($direction === 'incoming') {
            $where[] = 'l.local_ledger_type = %d';
            $params[] = defined('TGS_LEDGER_TYPE_TRANSFER_IMPORT') ? TGS_LEDGER_TYPE_TRANSFER_IMPORT : 13;
        } elseif ($direction === 'outgoing') {
            $where[] = 'l.local_ledger_type = %d';
            $params[] = defined('TGS_LEDGER_TYPE_TRANSFER_EXPORT') ? TGS_LEDGER_TYPE_TRANSFER_EXPORT : 12;
        }

        if ($status !== '' && is_numeric($status)) {
            $where[] = 'l.local_ledger_approver_status = %d';
            $params[] = (int) $status;
        }

        if ($search !== '') {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $where[] = '(l.local_ledger_code LIKE %s OR l.local_ledger_code_source LIKE %s OR l.local_ledger_note LIKE %s)';
            array_push($params, $like, $like, $like);
        }

        $sql = "
            SELECT
                l.local_ledger_id,
                l.local_ledger_code,
                l.local_ledger_code_source,
                l.local_ledger_type,
                l.local_ledger_ticket_date,
                l.local_ledger_note,
                l.local_ledger_total_amount,
                l.local_ledger_approver_status,
                l.local_ledger_approver_id,
                l.created_at,
                l.updated_at,
                t.transfer_ledger_id,
                t.source_blog_id,
                t.destination_blog_id,
                t.transfer_status,
                t.accepted_at,
                t.transfer_note,
                (
                    SELECT COUNT(*)
                    FROM {$wpdb->prefix}local_ledger_item li
                    WHERE li.local_ledger_id = l.local_ledger_id
                      AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                ) AS total_items,
                (
                    SELECT COALESCE(SUM(li.quantity), 0)
                    FROM {$wpdb->prefix}local_ledger_item li
                    WHERE li.local_ledger_id = l.local_ledger_id
                      AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                ) AS total_quantity
            FROM {$ledger_table} l
            INNER JOIN {$transfer_table} t
                ON ((l.local_ledger_type = " . (defined('TGS_LEDGER_TYPE_TRANSFER_EXPORT') ? TGS_LEDGER_TYPE_TRANSFER_EXPORT : 12) . " AND l.local_ledger_id = t.source_ledger_id)
                OR (l.local_ledger_type = " . (defined('TGS_LEDGER_TYPE_TRANSFER_IMPORT') ? TGS_LEDGER_TYPE_TRANSFER_IMPORT : 13) . " AND l.local_ledger_id = t.destination_ledger_id))
            WHERE " . implode(' AND ', $where) . "
            ORDER BY COALESCE(l.local_ledger_ticket_date, DATE(l.created_at)) DESC, l.local_ledger_id DESC
            LIMIT %d
        ";
        $params[] = $limit;

        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A);
        $blog_names = self::get_blog_names_from_rows($rows ?: []);

        $items = array_map(static function ($row) use ($blog_id, $blog_names) {
            $ledger_type_export = defined('TGS_LEDGER_TYPE_TRANSFER_EXPORT') ? TGS_LEDGER_TYPE_TRANSFER_EXPORT : 12;
            $is_outgoing = (int) ($row['local_ledger_type'] ?? 0) === $ledger_type_export;
            $partner_id = $is_outgoing ? (int) ($row['destination_blog_id'] ?? 0) : (int) ($row['source_blog_id'] ?? 0);
            $approver_status = (int) ($row['local_ledger_approver_status'] ?? 0);
            $can_approve = !$is_outgoing && $approver_status === (defined('TGS_APPROVER_STATUS_PENDING') ? TGS_APPROVER_STATUS_PENDING : 0);

            return [
                'ledger_id' => (int) ($row['local_ledger_id'] ?? 0),
                'code' => (string) ($row['local_ledger_code'] ?? ''),
                'code_source' => (string) ($row['local_ledger_code_source'] ?? ''),
                'direction' => $is_outgoing ? 'outgoing' : 'incoming',
                'direction_label' => $is_outgoing ? 'Chuyển đi' : 'Nhận về',
                'partner_blog_id' => $partner_id,
                'partner_blog_name' => $blog_names[$partner_id] ?? ('Shop #' . $partner_id),
                'source_blog_id' => (int) ($row['source_blog_id'] ?? 0),
                'destination_blog_id' => (int) ($row['destination_blog_id'] ?? 0),
                'ticket_date' => (string) ($row['local_ledger_ticket_date'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'note' => (string) (($row['local_ledger_note'] ?? '') !== '' ? $row['local_ledger_note'] : ($row['transfer_note'] ?? '')),
                'approver_status' => $approver_status,
                'transfer_status' => (int) ($row['transfer_status'] ?? 0),
                'accepted_at' => (string) ($row['accepted_at'] ?? ''),
                'total_items' => (int) ($row['total_items'] ?? 0),
                'total_quantity' => (float) ($row['total_quantity'] ?? 0),
                'total_amount' => (float) ($row['local_ledger_total_amount'] ?? 0),
                'can_approve' => $can_approve,
                'can_reject' => $can_approve,
                'is_current_blog_destination' => !$is_outgoing && (int) ($row['destination_blog_id'] ?? 0) === $blog_id,
            ];
        }, $rows ?: []);

        wp_send_json_success(['items' => $items]);
    }

    public static function ticket_detail()
    {
        self::verify_nonce();

        global $wpdb;

        $ledger_id = max(0, (int) ($_POST['ledger_id'] ?? 0));
        if ($ledger_id <= 0) {
            wp_send_json_error(['message' => 'Phiếu không hợp lệ.']);
        }

        $ticket = self::find_ticket($ledger_id);
        if (!$ticket) {
            wp_send_json_error(['message' => 'Không tìm thấy phiếu nội bộ phù hợp.'], 404);
        }

        $item_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT *
             FROM {$wpdb->prefix}local_ledger_item
             WHERE local_ledger_id = %d
               AND (is_deleted = 0 OR is_deleted IS NULL)
             ORDER BY local_ledger_item_id ASC",
            $ledger_id
        ), ARRAY_A);

        $items = [];
        foreach ($item_rows ?: [] as $row) {
            $product_id = (int) (($row['global_product_name_id'] ?? 0) ?: ($row['local_product_name_id'] ?? 0));
            $product = $product_id > 0 && class_exists('TGS_POS_Global_Products')
                ? TGS_POS_Global_Products::get_product($product_id, 'id', get_current_blog_id())
                : null;

            $items[] = [
                'item_id' => (int) ($row['local_ledger_item_id'] ?? 0),
                'product_id' => $product_id,
                'sku' => (string) (($row['local_product_sku'] ?? '') !== '' ? $row['local_product_sku'] : ($product['sku'] ?? '')),
                'name' => (string) (($product['name'] ?? '') !== '' ? $product['name'] : (($row['local_product_sku'] ?? '') !== '' ? $row['local_product_sku'] : 'Sản phẩm')),
                'unit_name' => (string) (($row['local_ledger_item_unit_name'] ?? '') !== '' ? $row['local_ledger_item_unit_name'] : ($product['unit'] ?? '')),
                'quantity' => (float) ($row['quantity'] ?? 0),
                'price' => (float) ($row['price'] ?? 0),
                'note' => (string) ($row['local_ledger_item_note'] ?? ''),
                'warehouse_zone' => (string) ($row['local_ledger_item_warehouse_zone'] ?? ''),
                'lot_code' => (string) ($row['lot_code'] ?? ''),
                'exp_date' => (string) ($row['exp_date'] ?? ''),
                'is_tracking' => (int) ($row['is_tracking'] ?? 0),
            ];
        }

        wp_send_json_success([
            'ticket' => $ticket,
            'items' => $items,
        ]);
    }

    public static function approve_ticket()
    {
        self::verify_nonce();

        $ledger_id = max(0, (int) ($_POST['ledger_id'] ?? 0));
        if ($ledger_id <= 0) {
            wp_send_json_error(['message' => 'Phiếu không hợp lệ.']);
        }

        $ticket = self::find_ticket($ledger_id, true);
        if (!$ticket) {
            wp_send_json_error(['message' => 'Bạn không thể duyệt phiếu này.'], 403);
        }

        if (!class_exists('TGS_Shop_Ajax_Ticket')) {
            wp_send_json_error(['message' => 'Thiếu handler duyệt phiếu từ plugin kho.'], 500);
        }

        $_POST['ledger_id'] = $ledger_id;
        $_POST['note'] = sanitize_textarea_field(wp_unslash($_POST['note'] ?? ''));
        $_POST['nonce'] = wp_create_nonce('tgs_ticket_nonce');
        $_REQUEST['nonce'] = $_POST['nonce'];

        TGS_Shop_Ajax_Ticket::approve();
    }

    public static function reject_ticket()
    {
        self::verify_nonce();

        $ledger_id = max(0, (int) ($_POST['ledger_id'] ?? 0));
        if ($ledger_id <= 0) {
            wp_send_json_error(['message' => 'Phiếu không hợp lệ.']);
        }

        $ticket = self::find_ticket($ledger_id, true);
        if (!$ticket) {
            wp_send_json_error(['message' => 'Bạn không thể từ chối phiếu này.'], 403);
        }

        if (!class_exists('TGS_Shop_Ajax_Ticket')) {
            wp_send_json_error(['message' => 'Thiếu handler từ chối phiếu từ plugin kho.'], 500);
        }

        $_POST['ledger_id'] = $ledger_id;
        $_POST['reason'] = sanitize_textarea_field(wp_unslash($_POST['reason'] ?? ''));
        $_POST['nonce'] = wp_create_nonce('tgs_ticket_nonce');
        $_REQUEST['nonce'] = $_POST['nonce'];

        TGS_Shop_Ajax_Ticket::reject();
    }

    private static function verify_nonce()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');
    }

    private static function find_ticket($ledger_id, $must_be_destination_pending = false)
    {
        global $wpdb;

        $blog_id = get_current_blog_id();
        $ledger_type_export = defined('TGS_LEDGER_TYPE_TRANSFER_EXPORT') ? TGS_LEDGER_TYPE_TRANSFER_EXPORT : 12;
        $ledger_type_import = defined('TGS_LEDGER_TYPE_TRANSFER_IMPORT') ? TGS_LEDGER_TYPE_TRANSFER_IMPORT : 13;
        $transfer_type_internal = defined('TGS_TRANSFER_TYPE_INTERNAL') ? TGS_TRANSFER_TYPE_INTERNAL : 1;

        $sql = "
            SELECT l.*, t.transfer_ledger_id, t.source_blog_id, t.destination_blog_id, t.transfer_status, t.transfer_type, t.accepted_at, t.transfer_note
            FROM {$wpdb->prefix}local_ledger l
            INNER JOIN {$wpdb->prefix}transfer_ledger t
                ON ((l.local_ledger_type = %d AND l.local_ledger_id = t.source_ledger_id)
                OR (l.local_ledger_type = %d AND l.local_ledger_id = t.destination_ledger_id))
            WHERE l.local_ledger_id = %d
              AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
              AND (t.is_deleted = 0 OR t.is_deleted IS NULL)
              AND t.transfer_type = %d
              AND ((l.local_ledger_type = %d AND t.source_blog_id = %d) OR (l.local_ledger_type = %d AND t.destination_blog_id = %d))
            LIMIT 1
        ";

        $row = $wpdb->get_row($wpdb->prepare(
            $sql,
            $ledger_type_export,
            $ledger_type_import,
            $ledger_id,
            $transfer_type_internal,
            $ledger_type_export,
            $blog_id,
            $ledger_type_import,
            $blog_id
        ), ARRAY_A);

        if (!$row) {
            return null;
        }

        $is_incoming = (int) ($row['local_ledger_type'] ?? 0) === $ledger_type_import;
        if ($must_be_destination_pending) {
            $pending = defined('TGS_APPROVER_STATUS_PENDING') ? TGS_APPROVER_STATUS_PENDING : 0;
            if (!$is_incoming || (int) ($row['destination_blog_id'] ?? 0) !== $blog_id || (int) ($row['local_ledger_approver_status'] ?? -1) !== $pending) {
                return null;
            }
        }

        $blog_names = self::get_blog_names_from_rows([$row]);
        $partner_id = $is_incoming ? (int) ($row['source_blog_id'] ?? 0) : (int) ($row['destination_blog_id'] ?? 0);

        return [
            'ledger_id' => (int) ($row['local_ledger_id'] ?? 0),
            'code' => (string) ($row['local_ledger_code'] ?? ''),
            'code_source' => (string) ($row['local_ledger_code_source'] ?? ''),
            'ledger_type' => (int) ($row['local_ledger_type'] ?? 0),
            'direction' => $is_incoming ? 'incoming' : 'outgoing',
            'direction_label' => $is_incoming ? 'Nhận về' : 'Chuyển đi',
            'partner_blog_id' => $partner_id,
            'partner_blog_name' => $blog_names[$partner_id] ?? ('Shop #' . $partner_id),
            'source_blog_id' => (int) ($row['source_blog_id'] ?? 0),
            'destination_blog_id' => (int) ($row['destination_blog_id'] ?? 0),
            'approver_status' => (int) ($row['local_ledger_approver_status'] ?? 0),
            'transfer_status' => (int) ($row['transfer_status'] ?? 0),
            'accepted_at' => (string) ($row['accepted_at'] ?? ''),
            'ticket_date' => (string) ($row['local_ledger_ticket_date'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'note' => (string) (($row['local_ledger_note'] ?? '') !== '' ? $row['local_ledger_note'] : ($row['transfer_note'] ?? '')),
            'total_amount' => (float) ($row['local_ledger_total_amount'] ?? 0),
            'can_approve' => $is_incoming && (int) ($row['destination_blog_id'] ?? 0) === $blog_id,
        ];
    }

    private static function get_blog_names_from_rows(array $rows)
    {
        $ids = [];
        foreach ($rows as $row) {
            $ids[] = (int) ($row['source_blog_id'] ?? 0);
            $ids[] = (int) ($row['destination_blog_id'] ?? 0);
        }

        $ids = array_values(array_unique(array_filter($ids)));
        $names = [];
        foreach ($ids as $id) {
            $detail = function_exists('get_blog_details') ? get_blog_details($id) : null;
            $names[$id] = $detail && !empty($detail->blogname) ? $detail->blogname : ('Shop #' . $id);
        }

        return $names;
    }
}

TGS_POS_Ajax_Internal_Transfer::init();
