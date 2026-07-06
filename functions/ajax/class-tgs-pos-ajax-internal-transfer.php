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

        $types = self::get_types();
        $ledger_table = $wpdb->prefix . 'local_ledger';
        $item_table = $wpdb->prefix . 'local_ledger_item';
        $transfer_table = $wpdb->prefix . 'transfer_ledger';

        $where = [
            '(c.is_deleted = 0 OR c.is_deleted IS NULL)',
            '(p.is_deleted = 0 OR p.is_deleted IS NULL)',
            '(t.is_deleted = 0 OR t.is_deleted IS NULL)',
            't.transfer_type = %d',
            '((c.local_ledger_type = %d AND p.local_ledger_type = %d AND t.source_blog_id = %d AND p.local_ledger_id = t.source_ledger_id) OR (c.local_ledger_type = %d AND p.local_ledger_type = %d AND t.destination_blog_id = %d AND p.local_ledger_id = t.destination_ledger_id))',
        ];
        $params = [
            $types['transfer_internal'],
            $types['sale'],
            $types['transfer_export'],
            $blog_id,
            $types['purchase'],
            $types['transfer_import'],
            $blog_id,
        ];

        if ($direction === 'incoming') {
            $where[] = 'c.local_ledger_type = %d';
            $params[] = $types['purchase'];
        } elseif ($direction === 'outgoing') {
            $where[] = 'c.local_ledger_type = %d';
            $params[] = $types['sale'];
        }

        if ($status !== '' && is_numeric($status)) {
            $where[] = 'p.local_ledger_approver_status = %d';
            $params[] = (int) $status;
        }

        if ($search !== '') {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $where[] = '(c.local_ledger_code LIKE %s OR c.local_ledger_code_source LIKE %s OR c.local_ledger_note LIKE %s OR p.local_ledger_code LIKE %s OR p.local_ledger_code_source LIKE %s OR p.local_ledger_note LIKE %s)';
            array_push($params, $like, $like, $like, $like, $like, $like);
        }

        $sql = "
            SELECT
                c.local_ledger_id,
                c.local_ledger_parent_id,
                c.local_ledger_code,
                c.local_ledger_code_source,
                c.local_ledger_type,
                c.local_ledger_ticket_date,
                c.local_ledger_note,
                c.local_ledger_total_amount,
                c.local_ledger_approver_status AS child_approver_status,
                c.local_ledger_approver_id AS child_approver_id,
                c.created_at,
                c.updated_at,
                p.local_ledger_id AS parent_ledger_id,
                p.local_ledger_code AS parent_ledger_code,
                p.local_ledger_code_source AS parent_ledger_code_source,
                p.local_ledger_type AS parent_ledger_type,
                p.local_ledger_ticket_date AS parent_ticket_date,
                p.local_ledger_note AS parent_note,
                p.local_ledger_approver_status AS parent_approver_status,
                p.local_ledger_approver_id AS parent_approver_id,
                p.local_ledger_total_amount AS parent_total_amount,
                t.transfer_ledger_id,
                t.source_blog_id,
                t.destination_blog_id,
                t.transfer_status,
                t.accepted_at,
                t.transfer_note,
                (
                    SELECT COUNT(*)
                    FROM {$item_table} li
                    WHERE li.local_ledger_id = c.local_ledger_id
                      AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                ) AS total_items,
                (
                    SELECT COALESCE(SUM(li.quantity), 0)
                    FROM {$item_table} li
                    WHERE li.local_ledger_id = c.local_ledger_id
                      AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                ) AS total_quantity
            FROM {$ledger_table} c
            INNER JOIN {$ledger_table} p
                ON p.local_ledger_id = c.local_ledger_parent_id
            INNER JOIN {$transfer_table} t
                ON ((p.local_ledger_type = {$types['transfer_export']} AND p.local_ledger_id = t.source_ledger_id)
                OR (p.local_ledger_type = {$types['transfer_import']} AND p.local_ledger_id = t.destination_ledger_id))
            WHERE " . implode(' AND ', $where) . "
            ORDER BY COALESCE(c.local_ledger_ticket_date, DATE(c.created_at)) DESC, c.local_ledger_id DESC
            LIMIT %d
        ";
        $params[] = $limit;

        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A);
        $blog_names = self::get_blog_names_from_rows($rows ?: []);

        $items = array_map(static function ($row) use ($blog_id, $blog_names, $types) {
            $is_outgoing = (int) ($row['local_ledger_type'] ?? 0) === $types['sale'];
            $partner_id = $is_outgoing ? (int) ($row['destination_blog_id'] ?? 0) : (int) ($row['source_blog_id'] ?? 0);
            $approver_status = (int) ($row['parent_approver_status'] ?? 0);
            $can_approve = !$is_outgoing
                && (int) ($row['parent_ledger_type'] ?? 0) === $types['transfer_import']
                && $approver_status === $types['pending_status'];

            return [
                'ledger_id' => (int) ($row['local_ledger_id'] ?? 0),
                'parent_ledger_id' => (int) ($row['parent_ledger_id'] ?? 0),
                'code' => (string) ($row['local_ledger_code'] ?? ''),
                'code_source' => (string) ($row['local_ledger_code_source'] ?? ''),
                'parent_code' => (string) ($row['parent_ledger_code'] ?? ''),
                'parent_code_source' => (string) ($row['parent_ledger_code_source'] ?? ''),
                'direction' => $is_outgoing ? 'outgoing' : 'incoming',
                'direction_label' => $is_outgoing ? 'Chuyển đi' : 'Nhận về',
                'partner_blog_id' => $partner_id,
                'partner_blog_name' => $blog_names[$partner_id] ?? ('Shop #' . $partner_id),
                'source_blog_id' => (int) ($row['source_blog_id'] ?? 0),
                'destination_blog_id' => (int) ($row['destination_blog_id'] ?? 0),
                'ticket_date' => (string) ($row['local_ledger_ticket_date'] ?? ''),
                'parent_ticket_date' => (string) ($row['parent_ticket_date'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'note' => (string) (($row['local_ledger_note'] ?? '') !== '' ? $row['local_ledger_note'] : (($row['parent_note'] ?? '') !== '' ? $row['parent_note'] : ($row['transfer_note'] ?? ''))),
                'approver_status' => $approver_status,
                'child_approver_status' => (int) ($row['child_approver_status'] ?? 0),
                'transfer_status' => (int) ($row['transfer_status'] ?? 0),
                'accepted_at' => (string) ($row['accepted_at'] ?? ''),
                'total_items' => (int) ($row['total_items'] ?? 0),
                'total_quantity' => (float) ($row['total_quantity'] ?? 0),
                'total_amount' => (float) ($row['local_ledger_total_amount'] ?? 0),
                'parent_total_amount' => (float) ($row['parent_total_amount'] ?? 0),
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

        $child_ledger_id = max(0, (int) ($_POST['ledger_id'] ?? 0));
        if ($child_ledger_id <= 0) {
            wp_send_json_error(['message' => 'Phiếu không hợp lệ.']);
        }

        $ticket = self::find_ticket($child_ledger_id, true);
        if (!$ticket) {
            wp_send_json_error(['message' => 'Bạn không thể duyệt phiếu này.'], 403);
        }

        if (!class_exists('TGS_Shop_Ajax_Ticket')) {
            wp_send_json_error(['message' => 'Thiếu handler duyệt phiếu từ plugin kho.'], 500);
        }

        $_POST['ledger_id'] = (int) ($ticket['parent_ledger_id'] ?? 0);
        $_POST['note'] = sanitize_textarea_field(wp_unslash($_POST['note'] ?? ''));
        $_POST['nonce'] = wp_create_nonce('tgs_ticket_nonce');
        $_REQUEST['nonce'] = $_POST['nonce'];

        TGS_Shop_Ajax_Ticket::approve();
    }

    public static function reject_ticket()
    {
        self::verify_nonce();

        $child_ledger_id = max(0, (int) ($_POST['ledger_id'] ?? 0));
        if ($child_ledger_id <= 0) {
            wp_send_json_error(['message' => 'Phiếu không hợp lệ.']);
        }

        $ticket = self::find_ticket($child_ledger_id, true);
        if (!$ticket) {
            wp_send_json_error(['message' => 'Bạn không thể từ chối phiếu này.'], 403);
        }

        if (!class_exists('TGS_Shop_Ajax_Ticket')) {
            wp_send_json_error(['message' => 'Thiếu handler từ chối phiếu từ plugin kho.'], 500);
        }

        $_POST['ledger_id'] = (int) ($ticket['parent_ledger_id'] ?? 0);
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
        $types = self::get_types();

        $sql = "
            SELECT
                c.*,
                p.local_ledger_id AS parent_ledger_id,
                p.local_ledger_code AS parent_ledger_code,
                p.local_ledger_code_source AS parent_ledger_code_source,
                p.local_ledger_type AS parent_ledger_type,
                p.local_ledger_note AS parent_note,
                p.local_ledger_ticket_date AS parent_ticket_date,
                p.local_ledger_approver_status AS parent_approver_status,
                p.local_ledger_approver_id AS parent_approver_id,
                p.local_ledger_total_amount AS parent_total_amount,
                t.transfer_ledger_id,
                t.source_blog_id,
                t.destination_blog_id,
                t.transfer_status,
                t.transfer_type,
                t.accepted_at,
                t.transfer_note
            FROM {$wpdb->prefix}local_ledger c
            INNER JOIN {$wpdb->prefix}local_ledger p
                ON p.local_ledger_id = c.local_ledger_parent_id
            INNER JOIN {$wpdb->prefix}transfer_ledger t
                ON ((p.local_ledger_type = %d AND p.local_ledger_id = t.source_ledger_id)
                OR (p.local_ledger_type = %d AND p.local_ledger_id = t.destination_ledger_id))
            WHERE c.local_ledger_id = %d
              AND (c.is_deleted = 0 OR c.is_deleted IS NULL)
              AND (p.is_deleted = 0 OR p.is_deleted IS NULL)
              AND (t.is_deleted = 0 OR t.is_deleted IS NULL)
              AND t.transfer_type = %d
              AND ((c.local_ledger_type = %d AND p.local_ledger_type = %d AND t.source_blog_id = %d) OR (c.local_ledger_type = %d AND p.local_ledger_type = %d AND t.destination_blog_id = %d))
            LIMIT 1
        ";

        $row = $wpdb->get_row($wpdb->prepare(
            $sql,
            $types['transfer_export'],
            $types['transfer_import'],
            $ledger_id,
            $types['transfer_internal'],
            $types['sale'],
            $types['transfer_export'],
            $blog_id,
            $types['purchase'],
            $types['transfer_import'],
            $blog_id
        ), ARRAY_A);

        if (!$row) {
            return null;
        }

        $is_incoming = (int) ($row['local_ledger_type'] ?? 0) === $types['purchase'];
        if ($must_be_destination_pending) {
            if (
                !$is_incoming
                || (int) ($row['destination_blog_id'] ?? 0) !== $blog_id
                || (int) ($row['parent_ledger_type'] ?? 0) !== $types['transfer_import']
                || (int) ($row['parent_approver_status'] ?? -1) !== $types['pending_status']
            ) {
                return null;
            }
        }

        $blog_names = self::get_blog_names_from_rows([$row]);
        $partner_id = $is_incoming ? (int) ($row['source_blog_id'] ?? 0) : (int) ($row['destination_blog_id'] ?? 0);

        return [
            'ledger_id' => (int) ($row['local_ledger_id'] ?? 0),
            'parent_ledger_id' => (int) ($row['parent_ledger_id'] ?? 0),
            'code' => (string) ($row['local_ledger_code'] ?? ''),
            'code_source' => (string) ($row['local_ledger_code_source'] ?? ''),
            'parent_code' => (string) ($row['parent_ledger_code'] ?? ''),
            'parent_code_source' => (string) ($row['parent_ledger_code_source'] ?? ''),
            'ledger_type' => (int) ($row['local_ledger_type'] ?? 0),
            'parent_ledger_type' => (int) ($row['parent_ledger_type'] ?? 0),
            'direction' => $is_incoming ? 'incoming' : 'outgoing',
            'direction_label' => $is_incoming ? 'Nhận về' : 'Chuyển đi',
            'partner_blog_id' => $partner_id,
            'partner_blog_name' => $blog_names[$partner_id] ?? ('Shop #' . $partner_id),
            'source_blog_id' => (int) ($row['source_blog_id'] ?? 0),
            'destination_blog_id' => (int) ($row['destination_blog_id'] ?? 0),
            'approver_status' => (int) ($row['parent_approver_status'] ?? 0),
            'child_approver_status' => (int) ($row['local_ledger_approver_status'] ?? 0),
            'transfer_status' => (int) ($row['transfer_status'] ?? 0),
            'accepted_at' => (string) ($row['accepted_at'] ?? ''),
            'ticket_date' => (string) ($row['local_ledger_ticket_date'] ?? ''),
            'parent_ticket_date' => (string) ($row['parent_ticket_date'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'note' => (string) (($row['local_ledger_note'] ?? '') !== '' ? $row['local_ledger_note'] : (($row['parent_note'] ?? '') !== '' ? $row['parent_note'] : ($row['transfer_note'] ?? ''))),
            'total_amount' => (float) ($row['local_ledger_total_amount'] ?? 0),
            'parent_total_amount' => (float) ($row['parent_total_amount'] ?? 0),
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

    private static function get_types()
    {
        return [
            'purchase' => defined('TGS_LEDGER_TYPE_PURCHASE') ? TGS_LEDGER_TYPE_PURCHASE : 1,
            'sale' => defined('TGS_LEDGER_TYPE_SALE') ? TGS_LEDGER_TYPE_SALE : 2,
            'transfer_export' => defined('TGS_LEDGER_TYPE_TRANSFER_EXPORT') ? TGS_LEDGER_TYPE_TRANSFER_EXPORT : 12,
            'transfer_import' => defined('TGS_LEDGER_TYPE_TRANSFER_IMPORT') ? TGS_LEDGER_TYPE_TRANSFER_IMPORT : 13,
            'transfer_internal' => defined('TGS_TRANSFER_TYPE_INTERNAL') ? TGS_TRANSFER_TYPE_INTERNAL : 1,
            'pending_status' => defined('TGS_APPROVER_STATUS_PENDING') ? TGS_APPROVER_STATUS_PENDING : 0,
        ];
    }
}

TGS_POS_Ajax_Internal_Transfer::init();
