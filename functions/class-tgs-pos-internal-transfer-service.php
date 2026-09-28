<?php

/**
 * Dịch vụ "Phiếu nội bộ" cho POS.
 *
 * Đứng độc lập: chỉ đọc/ghi thẳng vào bảng dữ liệu, không gọi sang class của
 * tgs_shop_management hay tgs-transfer-management. Plugin nào tắt thì màn hình
 * POS vẫn xem được phiếu và vẫn duyệt / hủy được.
 *
 * Xem thêm: docs/phieu-noi-bo.md
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Internal_Transfer_Service
{
    /* ---------------------------------------------------------------------
     * Hằng số. Ưu tiên hằng của tgs_shop_management nếu có (để không lệch khi
     * bên đó đổi), còn không thì dùng giá trị gốc đang chạy production.
     * ------------------------------------------------------------------- */

    public static function c($name, $fallback)
    {
        return defined($name) ? constant($name) : $fallback;
    }

    /** Phiếu nhập kho tự động (con của phiếu nhận nội bộ) */
    public static function type_purchase()
    {
        return (int) self::c('TGS_LEDGER_TYPE_PURCHASE', 1);
    }

    /** Phiếu xuất kho tự động (con của phiếu xuất nội bộ) */
    public static function type_sale()
    {
        return (int) self::c('TGS_LEDGER_TYPE_SALE', 2);
    }

    /** Phiếu XUẤT nội bộ — shop gửi hàng đi */
    public static function type_export()
    {
        return (int) self::c('TGS_LEDGER_TYPE_TRANSFER_EXPORT', 12);
    }

    /** Phiếu NHẬN nội bộ — hàng về shop */
    public static function type_import()
    {
        return (int) self::c('TGS_LEDGER_TYPE_TRANSFER_IMPORT', 13);
    }

    const APPROVER_PENDING  = 0;
    const APPROVER_APPROVED = 1;
    const APPROVER_REJECTED = 2;

    // local_ledger_status: phiếu cha dùng 4, phiếu con dùng 2 — giữ đúng như
    // luồng wp-admin đang ghi để hai bên đọc ra cùng một kết quả.
    const LEDGER_STATUS_PARENT_APPROVED = 4;
    const LEDGER_STATUS_CHILD_APPROVED  = 2;
    const LEDGER_STATUS_REJECTED        = 3;
    const LEDGER_STATUS_PENDING         = 1;

    /*
     * transfer_ledger.transfer_status — màn hình POS KHÔNG đọc cột này (dữ liệu
     * đã qua quá nhiều nhánh code, không đáng tin); mọi trạng thái hiển thị đều
     * lấy từ local_ledger_approver_status. Vẫn GHI để wp-admin và các plugin cũ
     * đọc ra đúng.
     */
    const TRANSFER_PENDING  = 0;
    const TRANSFER_ACCEPTED = 1;
    const TRANSFER_REJECTED = 2;

    const TRANSFER_TYPE_INTERNAL = 1;

    const LOT_ACTIVE         = 1;  // trong kho
    const LOT_PENDING        = 2;  // đang trên đường
    const LOT_DAMAGED        = 3;  // hỏng / hủy
    const LOT_PENDING_RETURN = 5;  // chờ trả lại nơi xuất

    const DEFAULT_PER_PAGE = 20;
    const MAX_PER_PAGE     = 100;

    /* =====================================================================
     * DANH SÁCH
     * ================================================================== */

    /**
     * Danh sách phiếu nội bộ của shop hiện tại, có phân trang.
     *
     * Lấy bảng transfer_ledger làm bảng gốc chứ không quét local_ledger theo
     * local_ledger_type: transfer_ledger nhỏ và đã có index sẵn cho
     * source_blog_id / destination_blog_id, còn local_ledger của một shop bán
     * lẻ có thể vài chục nghìn dòng và KHÔNG có index trên local_ledger_type.
     *
     * @param array $args direction|status|search|date_from|date_to|page|per_page
     * @return array
     */
    public static function get_list(array $args = [])
    {
        global $wpdb;

        $blog_id  = get_current_blog_id();
        $ledger   = $wpdb->prefix . 'local_ledger';
        $transfer = $wpdb->prefix . 'transfer_ledger';

        $direction = in_array(($args['direction'] ?? 'all'), ['in', 'out'], true) ? $args['direction'] : 'all';
        $status    = (string) ($args['status'] ?? 'all');
        $search    = trim((string) ($args['search'] ?? ''));
        $date_from = self::sanitize_date($args['date_from'] ?? '');
        $date_to   = self::sanitize_date($args['date_to'] ?? '');
        $page      = max(1, (int) ($args['page'] ?? 1));
        $per_page  = (int) ($args['per_page'] ?? self::DEFAULT_PER_PAGE);
        $per_page  = max(5, min(self::MAX_PER_PAGE, $per_page));

        $type_export = self::type_export();
        $type_import = self::type_import();

        /*
         * l = phiếu nội bộ của CHÍNH shop này:
         *   - hướng xuất  : t.source_ledger_id      (t.source_blog_id      = mình)
         *   - hướng nhận  : t.destination_ledger_id (t.destination_blog_id = mình)
         * Cả hai đều join vào local_ledger bằng khóa chính nên rất nhẹ.
         */
        $join_on = "(
            (t.source_blog_id = %d AND l.local_ledger_id = t.source_ledger_id AND l.local_ledger_type = %d)
            OR
            (t.destination_blog_id = %d AND l.local_ledger_id = t.destination_ledger_id AND l.local_ledger_type = %d)
        )";
        $join_params = [$blog_id, $type_export, $blog_id, $type_import];

        $where  = [
            '(t.is_deleted = 0 OR t.is_deleted IS NULL)',
            't.transfer_type = %d',
            '(t.source_blog_id = %d OR t.destination_blog_id = %d)',
            '(l.is_deleted = 0 OR l.is_deleted IS NULL)',
        ];
        $params = [self::TRANSFER_TYPE_INTERNAL, $blog_id, $blog_id];

        if ($direction === 'in') {
            $where[]  = 'l.local_ledger_type = %d';
            $params[] = $type_import;
        } elseif ($direction === 'out') {
            $where[]  = 'l.local_ledger_type = %d';
            $params[] = $type_export;
        }

        if ($status === 'pending' || $status === 'approved' || $status === 'rejected') {
            $map = [
                'pending'  => self::APPROVER_PENDING,
                'approved' => self::APPROVER_APPROVED,
                'rejected' => self::APPROVER_REJECTED,
            ];
            $where[]  = 'COALESCE(l.local_ledger_approver_status, 0) = %d';
            $params[] = $map[$status];
        }

        if ($date_from !== '') {
            $where[]  = 'COALESCE(l.local_ledger_ticket_date, DATE(l.created_at)) >= %s';
            $params[] = $date_from;
        }
        if ($date_to !== '') {
            $where[]  = 'COALESCE(l.local_ledger_ticket_date, DATE(l.created_at)) <= %s';
            $params[] = $date_to;
        }

        if ($search !== '') {
            $like   = '%' . $wpdb->esc_like($search) . '%';
            $clause = 'l.local_ledger_code LIKE %s OR l.local_ledger_code_source LIKE %s'
                . ' OR l.local_ledger_note LIKE %s OR l.local_ledger_title LIKE %s';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;

            /*
             * Tên kho/shop không nằm trong bảng của site này (mỗi blog giữ tên
             * riêng trong options của nó), nên không LIKE thẳng trong SQL được.
             * Cách làm: đối chiếu từ khóa với tên các đơn vị ĐÃ TỪNG luân chuyển
             * với shop này — danh sách đó chỉ vài đơn vị — rồi lọc theo blog id.
             */
            $blog_ids = self::find_partner_blog_ids_by_name($search, $blog_id);
            if (!empty($blog_ids)) {
                $in = implode(',', array_map('intval', $blog_ids));
                $clause .= " OR t.source_blog_id IN ({$in}) OR t.destination_blog_id IN ({$in})";
            }

            $where[] = '(' . $clause . ')';
        }

        $where_sql = implode(' AND ', $where);
        $from_sql  = "FROM {$transfer} t INNER JOIN {$ledger} l ON {$join_on} WHERE {$where_sql}";
        $from_args = array_merge($join_params, $params);

        $total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) {$from_sql}", ...$from_args));

        $pages  = $total > 0 ? (int) ceil($total / $per_page) : 1;
        $page   = min($page, max(1, $pages));
        $offset = ($page - 1) * $per_page;

        // Cột partner_srid có thể chưa tồn tại (migration chưa áp trên site này) → tránh lỗi SQL.
        $psrid_sel = self::has_partner_srid_col() ? 't.partner_srid' : "NULL AS partner_srid";

        $select = "SELECT
                l.local_ledger_id,
                l.local_ledger_code,
                l.local_ledger_code_source,
                l.local_ledger_type,
                l.local_ledger_title,
                l.local_ledger_note,
                l.local_ledger_ticket_date,
                l.local_ledger_total_amount,
                l.local_ledger_item_id,
                COALESCE(l.local_ledger_approver_status, 0) AS approver_status,
                l.local_ledger_status,
                l.created_at,
                l.updated_at,
                t.transfer_ledger_id,
                t.source_blog_id,
                t.destination_blog_id,
                {$psrid_sel}
            {$from_sql}
            ORDER BY COALESCE(l.local_ledger_ticket_date, DATE(l.created_at)) DESC, l.local_ledger_id DESC
            LIMIT %d OFFSET %d";

        $rows = $wpdb->get_results(
            $wpdb->prepare($select, ...array_merge($from_args, [$per_page, $offset])),
            ARRAY_A
        ) ?: [];

        $items = self::decorate_rows($rows);

        return [
            'items' => $items,
            'pagination' => [
                'page'     => $page,
                'per_page' => $per_page,
                'total'    => $total,
                'pages'    => max(1, $pages),
                'from'     => $total > 0 ? $offset + 1 : 0,
                'to'       => min($offset + $per_page, $total),
            ],
            'summary' => self::get_summary($blog_id),
        ];
    }

    /**
     * Báo cáo dòng hàng chuyển kho nội bộ.
     *
     * Nguồn dữ liệu chỉ là các bảng BTSoft: transfer_ledger, local_ledger,
     * local_ledger_item và wp_global_product_name. Không gọi API hay đọc bảng
     * nghiệp vụ của HTSoft.
     */
    public static function get_report(array $args = [])
    {
        global $wpdb;

        $blog_id = (int) get_current_blog_id();
        $ledger = $wpdb->prefix . 'local_ledger';
        $transfer = $wpdb->prefix . 'transfer_ledger';
        $direction = in_array(($args['direction'] ?? 'all'), ['in', 'out'], true) ? $args['direction'] : 'all';
        $status = (string) ($args['status'] ?? 'all');
        $search = trim((string) ($args['search'] ?? ''));
        $date_from = self::sanitize_date($args['date_from'] ?? '');
        $date_to = self::sanitize_date($args['date_to'] ?? '');
        $page = max(1, (int) ($args['page'] ?? 1));
        $per_page = min(self::MAX_PER_PAGE, max(5, (int) ($args['per_page'] ?? 50)));
        $type_export = self::type_export();
        $type_import = self::type_import();

        // Báo cáo truy vấn trực tiếp dữ liệu đã lưu local. Riêng tên nơi đối
        // ứng dùng cùng mapping partner_srid như màn "Phiếu chuyển kho".
        $join_on = "((t.source_blog_id = %d AND l.local_ledger_id = t.source_ledger_id AND l.local_ledger_type = %d)
            OR (t.destination_blog_id = %d AND l.local_ledger_id = t.destination_ledger_id AND l.local_ledger_type = %d))";
        $join_args = [$blog_id, $type_export, $blog_id, $type_import];
        $where = [
            't.transfer_type = %d',
            '(t.is_deleted = 0 OR t.is_deleted IS NULL)',
            '(t.source_blog_id = %d OR t.destination_blog_id = %d)',
            '(l.is_deleted = 0 OR l.is_deleted IS NULL)',
        ];
        $where_args = [self::TRANSFER_TYPE_INTERNAL, $blog_id, $blog_id];
        if ($direction === 'in') {
            $where[] = 'l.local_ledger_type = %d';
            $where_args[] = $type_import;
        } elseif ($direction === 'out') {
            $where[] = 'l.local_ledger_type = %d';
            $where_args[] = $type_export;
        }
        if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $map = ['pending' => self::APPROVER_PENDING, 'approved' => self::APPROVER_APPROVED, 'rejected' => self::APPROVER_REJECTED];
            $where[] = 'COALESCE(l.local_ledger_approver_status, 0) = %d';
            $where_args[] = $map[$status];
        }
        if ($date_from !== '') {
            $where[] = 'COALESCE(l.local_ledger_ticket_date, DATE(l.created_at)) >= %s';
            $where_args[] = $date_from;
        }
        if ($date_to !== '') {
            $where[] = 'COALESCE(l.local_ledger_ticket_date, DATE(l.created_at)) <= %s';
            $where_args[] = $date_to;
        }
        if ($search !== '') {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $where[] = '(l.local_ledger_code LIKE %s OR l.local_ledger_code_source LIKE %s OR l.local_ledger_note LIKE %s OR l.local_ledger_title LIKE %s)';
            array_push($where_args, $like, $like, $like, $like);
        }

        $from_sql = "FROM {$transfer} t INNER JOIN {$ledger} l ON {$join_on} WHERE " . implode(' AND ', $where);
        $query_args = array_merge($join_args, $where_args);
        $total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) {$from_sql}", ...$query_args));
        $pages = max(1, (int) ceil($total / $per_page));
        $page = min($page, $pages);
        $offset = ($page - 1) * $per_page;
        $partner_srid_select = self::has_partner_srid_col() ? 't.partner_srid' : 'NULL AS partner_srid';
        $ticket_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT l.local_ledger_id, l.local_ledger_code, l.local_ledger_code_source, l.local_ledger_note,
                    l.local_ledger_ticket_date, l.local_ledger_item_id,
                    COALESCE(l.local_ledger_approver_status, 0) AS approver_status,
                    l.local_ledger_type, l.created_at,
                    t.source_blog_id, t.destination_blog_id, {$partner_srid_select}
             {$from_sql}
             ORDER BY COALESCE(l.local_ledger_ticket_date, DATE(l.created_at)) DESC, l.local_ledger_id DESC
             LIMIT %d OFFSET %d",
            ...array_merge($query_args, [$per_page, $offset])
        ), ARRAY_A) ?: [];
        if (empty($ticket_rows)) {
            return ['rows' => [], 'totals' => ['lines' => 0, 'quantity' => 0.0, 'amount' => 0.0], 'pagination' => ['page' => $page, 'per_page' => $per_page, 'total' => $total, 'pages' => $pages, 'from' => 0, 'to' => 0]];
        }

        $item_ids_by_ledger = [];
        $all_item_ids = [];
        $partner_ids = [];
        $partner_srids = [];
        foreach ($ticket_rows as $ledger_row) {
            $ledger_id = (int) ($ledger_row['local_ledger_id'] ?? 0);
            $item_ids_by_ledger[$ledger_id] = self::decode_item_ids($ledger_row['local_ledger_item_id'] ?? '');
            foreach ($item_ids_by_ledger[$ledger_id] as $item_id) {
                $all_item_ids[(int) $item_id] = true;
            }
            $is_out = (int) ($ledger_row['local_ledger_type'] ?? 0) === $type_export;
            $partner_ids[] = $is_out ? (int) ($ledger_row['destination_blog_id'] ?? 0) : (int) ($ledger_row['source_blog_id'] ?? 0);
            $partner_srid = trim((string) ($ledger_row['partner_srid'] ?? ''));
            if ($partner_srid !== '') {
                $partner_srids[$partner_srid] = true;
            }
        }
        if (empty($all_item_ids)) {
            return ['rows' => [], 'totals' => ['lines' => 0, 'quantity' => 0.0, 'amount' => 0.0], 'pagination' => ['page' => $page, 'per_page' => $per_page, 'total' => $total, 'pages' => $pages, 'from' => $offset + 1, 'to' => min($offset + $per_page, $total)]];
        }

        $item_in = implode(',', array_map('intval', array_keys($all_item_ids)));
        $item_rows = $wpdb->get_results(
            "SELECT local_ledger_item_id, local_product_sku, local_product_name_id,
                    global_product_name_id, local_ledger_item_product_name_cache,
                    local_ledger_item_unit_name, quantity, price,
                    local_ledger_item_note, lot_code, exp_date
             FROM {$wpdb->prefix}local_ledger_item
             WHERE local_ledger_item_id IN ({$item_in})
               AND (is_deleted = 0 OR is_deleted IS NULL)",
            ARRAY_A
        ) ?: [];
        $item_map = [];
        foreach ($item_rows as $item_row) {
            $item_map[(int) $item_row['local_ledger_item_id']] = $item_row;
        }
        $product_names = self::get_product_names($item_rows);
        $sites = self::get_sites_info(array_values(array_unique(array_filter($partner_ids))));
        $branch_names = self::branch_names_by_srid(array_keys($partner_srids));

        $rows = [];
        $total_quantity = 0.0;
        $total_amount = 0.0;
        foreach ($ticket_rows as $ticket) {
            $is_out = (int) ($ticket['local_ledger_type'] ?? 0) === $type_export;
            $partner_id = $is_out ? (int) ($ticket['destination_blog_id'] ?? 0) : (int) ($ticket['source_blog_id'] ?? 0);
            $partner = self::partner_display_name(
                $sites,
                $partner_id,
                (string) ($ticket['partner_srid'] ?? ''),
                $branch_names
            );
            $state = self::resolve_state((int) ($ticket['approver_status'] ?? 0), null);
            foreach ((array) ($item_ids_by_ledger[(int) ($ticket['local_ledger_id'] ?? 0)] ?? []) as $item_id) {
                $item = $item_map[(int) $item_id] ?? null;
                if (!$item) {
                    continue;
                }
                $product_id = (int) (($item['global_product_name_id'] ?? 0) ?: ($item['local_product_name_id'] ?? 0));
                $sku = trim((string) ($item['local_product_sku'] ?? ''));
                $product = $product_names[$product_id] ?? ($sku !== '' ? ($product_names['sku:' . $sku] ?? []) : []);
                $name = trim((string) ($item['local_ledger_item_product_name_cache'] ?? ''));
                if ($name === '') {
                    $name = (string) ($product['name'] ?? $sku);
                }
                $unit = trim((string) ($item['local_ledger_item_unit_name'] ?? ''));
                if ($unit === '') {
                    $unit = (string) ($product['unit'] ?? '');
                }
                $quantity = (float) ($item['quantity'] ?? 0);
                $price = (float) ($item['price'] ?? 0);
                $amount = $quantity * $price;
                $total_quantity += $quantity;
                $total_amount += $amount;
                $rows[] = [
                    'ticket_date' => self::format_report_date($ticket['local_ledger_ticket_date'] ?? '', $ticket['created_at'] ?? ''),
                    'code' => (string) ($ticket['local_ledger_code'] ?? ''),
                    'direction' => $is_out ? 'out' : 'in',
                    'direction_label' => $is_out ? 'Xuất kho' : 'Nhập kho',
                    'partner' => $partner,
                    'state' => (string) ($state['key'] ?? ''),
                    'state_label' => (string) ($state['label'] ?? ''),
                    'sku' => $sku !== '' ? $sku : (string) ($product['sku'] ?? ''),
                    'name' => $name,
                    'unit' => $unit,
                    'quantity' => $quantity,
                    'price' => $price,
                    'amount' => $amount,
                    'document_code' => (string) ($ticket['local_ledger_code_source'] ?? ''),
                    'lot_code' => (string) ($item['lot_code'] ?? ''),
                    'exp_date' => self::format_report_date($item['exp_date'] ?? ''),
                    'ticket_note' => (string) ($ticket['local_ledger_note'] ?? ''),
                    'item_note' => (string) ($item['local_ledger_item_note'] ?? ''),
                ];
            }
        }

        return [
            'rows' => $rows,
            'totals' => ['lines' => count($rows), 'quantity' => $total_quantity, 'amount' => $total_amount],
            'pagination' => ['page' => $page, 'per_page' => $per_page, 'total' => $total, 'pages' => $pages, 'from' => $offset + 1, 'to' => min($offset + $per_page, $total)],
        ];
    }

    /**
     * Đếm nhanh cho mấy ô tổng hợp trên đầu trang.
     * Chỉ đếm, không kéo dữ liệu — chạy trên index của transfer_ledger.
     */
    private static function get_summary($blog_id)
    {
        global $wpdb;

        $ledger   = $wpdb->prefix . 'local_ledger';
        $transfer = $wpdb->prefix . 'transfer_ledger';

        $type_export = self::type_export();
        $type_import = self::type_import();

        $sql = "SELECT
                    l.local_ledger_type AS ledger_type,
                    COUNT(*) AS total,
                    SUM(CASE WHEN COALESCE(l.local_ledger_approver_status, 0) = %d THEN 1 ELSE 0 END) AS pending
                FROM {$transfer} t
                INNER JOIN {$ledger} l ON (
                    (t.source_blog_id = %d AND l.local_ledger_id = t.source_ledger_id AND l.local_ledger_type = %d)
                    OR
                    (t.destination_blog_id = %d AND l.local_ledger_id = t.destination_ledger_id AND l.local_ledger_type = %d)
                )
                WHERE t.transfer_type = %d
                  AND (t.is_deleted = 0 OR t.is_deleted IS NULL)
                  AND (t.source_blog_id = %d OR t.destination_blog_id = %d)
                  AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                GROUP BY l.local_ledger_type";

        $rows = $wpdb->get_results($wpdb->prepare(
            $sql,
            self::APPROVER_PENDING,
            $blog_id,
            $type_export,
            $blog_id,
            $type_import,
            self::TRANSFER_TYPE_INTERNAL,
            $blog_id,
            $blog_id
        ), ARRAY_A) ?: [];

        $summary = [
            'in_total'    => 0,
            'in_pending'  => 0,
            'out_total'   => 0,
            'out_pending' => 0,
        ];

        foreach ($rows as $row) {
            $prefix = (int) $row['ledger_type'] === $type_import ? 'in' : 'out';
            $summary[$prefix . '_total']   = (int) $row['total'];
            $summary[$prefix . '_pending'] = (int) $row['pending'];
        }

        return $summary;
    }

    /**
     * Bồi thêm cho từng dòng: phiếu con, số dòng hàng, tổng số lượng, tên & vai
     * trò của nơi đối ứng, nhãn trạng thái đã dịch sẵn sang tiếng Việt.
     *
     * Cố ý gom lại thành 2 truy vấn cho cả trang (phiếu con + item) thay vì
     * truy vấn trong vòng lặp: một phiếu có thể vài trăm mã hàng.
     */
    private static function decorate_rows(array $rows)
    {
        if (empty($rows)) {
            return [];
        }

        global $wpdb;

        $ledger_ids = array_map(static function ($row) {
            return (int) $row['local_ledger_id'];
        }, $rows);

        // --- Phiếu con (nhập/xuất tự động) của cả trang: 1 truy vấn ---
        $children = [];
        $ids_sql  = implode(',', array_map('intval', $ledger_ids));
        $child_rows = $wpdb->get_results(
            "SELECT local_ledger_id, local_ledger_parent_id, local_ledger_code, local_ledger_type,
                    COALESCE(local_ledger_approver_status, 0) AS approver_status
             FROM {$wpdb->prefix}local_ledger
             WHERE local_ledger_parent_id IN ({$ids_sql})
               AND local_ledger_type IN (" . self::type_purchase() . ", " . self::type_sale() . ")
               AND (is_deleted = 0 OR is_deleted IS NULL)",
            ARRAY_A
        ) ?: [];
        foreach ($child_rows as $child) {
            $children[(int) $child['local_ledger_parent_id']] = $child;
        }

        // --- Số dòng + tổng SL: 1 truy vấn theo khóa chính của bảng item ---
        $item_map = [];  // ledger_id => [item_id, ...]
        $all_item_ids = [];
        foreach ($rows as $row) {
            $ids = self::decode_item_ids($row['local_ledger_item_id'] ?? '');
            $item_map[(int) $row['local_ledger_id']] = $ids;
            foreach ($ids as $id) {
                $all_item_ids[$id] = true;
            }
        }

        $qty_by_item = [];
        if (!empty($all_item_ids)) {
            $in = implode(',', array_map('intval', array_keys($all_item_ids)));
            $qty_rows = $wpdb->get_results(
                "SELECT local_ledger_item_id, quantity
                 FROM {$wpdb->prefix}local_ledger_item
                 WHERE local_ledger_item_id IN ({$in})
                   AND (is_deleted = 0 OR is_deleted IS NULL)",
                ARRAY_A
            ) ?: [];
            foreach ($qty_rows as $qty_row) {
                $qty_by_item[(int) $qty_row['local_ledger_item_id']] = (float) $qty_row['quantity'];
            }
        }

        // --- Tên + vai trò của nơi đối ứng ---
        $partner_ids  = [];
        $partner_srids = [];
        foreach ($rows as $row) {
            $is_out = (int) $row['local_ledger_type'] === self::type_export();
            $partner_ids[] = $is_out ? (int) $row['destination_blog_id'] : (int) $row['source_blog_id'];
            $srid = trim((string) ($row['partner_srid'] ?? ''));
            if ($srid !== '') { $partner_srids[$srid] = true; }
        }
        $sites = self::get_sites_info(array_unique(array_filter($partner_ids)));
        // Đối ứng KHÔNG phải shop WordPress (kho tổng/CN khác) → lấy tên từ bảng htsoft_chinhanh
        // đã đồng bộ, theo SRID. Batch 1 truy vấn cho cả trang.
        $branch_names = self::branch_names_by_srid(array_keys($partner_srids));

        $items = [];
        foreach ($rows as $row) {
            $ledger_id = (int) $row['local_ledger_id'];
            $is_out    = (int) $row['local_ledger_type'] === self::type_export();
            $partner   = $is_out ? (int) $row['destination_blog_id'] : (int) $row['source_blog_id'];

            $child          = $children[$ledger_id] ?? null;
            $child_approver = $child !== null ? (int) $child['approver_status'] : null;
            $approver       = (int) $row['approver_status'];

            $line_ids = $item_map[$ledger_id] ?? [];
            $total_qty = 0.0;
            $line_count = 0;
            foreach ($line_ids as $line_id) {
                if (isset($qty_by_item[$line_id])) {
                    $total_qty += $qty_by_item[$line_id];
                    $line_count++;
                }
            }

            $state = self::resolve_state($approver, $child_approver);

            $items[] = [
                'ledger_id'        => $ledger_id,
                'code'             => (string) $row['local_ledger_code'],
                'code_source'      => (string) ($row['local_ledger_code_source'] ?? ''),
                'direction'        => $is_out ? 'out' : 'in',
                'direction_label'  => $is_out ? 'Xuất đi' : 'Nhận về',
                'flow'             => self::flow_label($is_out ? 'out' : 'in', $sites[$partner] ?? null),
                'partner_blog_id'  => $partner,
                'partner_name'     => self::partner_display_name($sites, $partner, (string) ($row['partner_srid'] ?? ''), $branch_names),
                'partner_code'     => $sites[$partner]['code'] ?? '',
                'partner_role'     => $sites[$partner]['role_label'] ?? '',
                'ticket_date'      => self::format_date($row['local_ledger_ticket_date'] ?? '', $row['created_at'] ?? ''),
                'note'             => (string) ($row['local_ledger_note'] ?? ''),
                'total_amount'     => (float) $row['local_ledger_total_amount'],
                'line_count'       => $line_count,
                'total_quantity'   => $total_qty,
                'approver_status'  => $approver,
                'child_ledger_id'  => $child ? (int) $child['local_ledger_id'] : 0,
                'child_code'       => $child ? (string) $child['local_ledger_code'] : '',
                'child_approver_status' => $child_approver,
                'state'            => $state['key'],
                'state_label'      => $state['label'],
                'state_tone'       => $state['tone'],
                'state_hint'       => $state['hint'],
                'can_approve'      => in_array($state['key'], ['pending', 'half'], true),
                // Hủy phiếu (cổng mật khẩu) LUÔN dùng được, trừ khi đã hủy sẵn — kể cả đã duyệt.
                'can_reject'       => $state['key'] !== 'rejected',
                'can_edit_note'    => $state['key'] !== 'rejected',
                'action_label'     => self::action_label($is_out ? 'out' : 'in', $state['key']),
            ];
        }

        return $items;
    }

    /**
     * Gộp trạng thái phiếu cha + phiếu con thành MỘT trạng thái để nhân viên
     * shop chỉ phải hiểu một thứ.
     *
     * Nhớ là phiếu nội bộ luôn đi kèm một phiếu nhập/xuất kho tự động; duyệt
     * thiếu phiếu con thì tồn kho không nhúc nhích. Trạng thái "half" chính là
     * để lộ ra đúng ca đó (thường do phiếu cũ duyệt bằng luồng wp-admin).
     */
    private static function resolve_state($approver, $child_approver)
    {
        if ($approver === self::APPROVER_REJECTED) {
            return [
                'key'   => 'rejected',
                'label' => 'Đã hủy',
                'tone'  => 'danger',
                'hint'  => 'Phiếu đã bị hủy, hàng không tính vào tồn kho.',
            ];
        }

        if ($approver === self::APPROVER_PENDING) {
            return [
                'key'   => 'pending',
                'label' => 'Chờ duyệt',
                'tone'  => 'warning',
                'hint'  => 'Phiếu chưa duyệt nên hàng chưa vào/ra tồn kho.',
            ];
        }

        if ($child_approver === self::APPROVER_REJECTED) {
            return [
                'key'   => 'conflict',
                'label' => 'Lệch phiếu kho',
                'tone'  => 'danger',
                'hint'  => 'Phiếu nội bộ đã duyệt nhưng phiếu kho đi kèm bị hủy. Báo quản lý kiểm tra.',
            ];
        }

        if ($child_approver === self::APPROVER_APPROVED) {
            return [
                'key'   => 'approved',
                'label' => 'Đã duyệt',
                'tone'  => 'success',
                'hint'  => 'Đã duyệt xong, tồn kho đã được cập nhật.',
            ];
        }

        if ($child_approver === null) {
            /*
             * Phiếu không có phiếu nhập/xuất kho tự động đi kèm. Không có gì để
             * duyệt tiếp nên coi như xong, nhưng vẫn phải báo ra vì đây là dữ
             * liệu bất thường — bình thường phiếu 12/13 nào cũng có phiếu con.
             */
            return [
                'key'   => 'approved_nochild',
                'label' => 'Đã duyệt',
                'tone'  => 'warning',
                'hint'  => 'Đã duyệt, nhưng phiếu này không có phiếu nhập/xuất kho tự động đi kèm. Nếu tồn kho không khớp, báo quản lý kiểm tra.',
            ];
        }

        // Có phiếu con nhưng chưa duyệt.
        return [
            'key'   => 'half',
            'label' => 'Duyệt chưa xong',
            'tone'  => 'warning',
            'hint'  => 'Phiếu nội bộ đã duyệt nhưng phiếu kho đi kèm chưa duyệt nên tồn kho chưa đổi. Bấm "Duyệt nốt" để hoàn tất.',
        ];
    }

    /**
     * Ngày hiển thị, theo đúng định dạng ngày cài trong WordPress
     * (Cài đặt → Chung), thay vì tự chế d/m/Y trong JavaScript.
     */
    private static function format_date($date, $fallback = '')
    {
        $raw = trim((string) $date);
        if ($raw === '' || $raw === '0000-00-00') {
            $raw = trim((string) $fallback);
        }
        if ($raw === '') {
            return '';
        }

        $timestamp = strtotime($raw);
        if (!$timestamp) {
            return '';
        }

        return date_i18n(get_option('date_format', 'd/m/Y'), $timestamp);
    }

    /** Định dạng cố định cho bảng báo cáo POS, không phụ thuộc cấu hình date_format của WP. */
    private static function format_report_date($date, $fallback = '')
    {
        $raw = trim((string) $date);
        if ($raw === '' || $raw === '0000-00-00') {
            $raw = trim((string) $fallback);
        }
        $timestamp = $raw !== '' ? strtotime($raw) : false;
        return $timestamp ? wp_date('d/m/Y', $timestamp) : '';
    }

    private static function action_label($direction, $state)
    {
        if ($state === 'half') {
            return 'Duyệt nốt phiếu kho';
        }
        if ($state !== 'pending') {
            return '';
        }

        return $direction === 'in' ? 'Duyệt nhận hàng' : 'Duyệt xuất hàng';
    }

    /* =====================================================================
     * NƠI ĐỐI ỨNG — đọc từ cấu hình phân cấp multisite
     * ================================================================== */

    /**
     * Tên + vai trò (kho / shop / chi nhánh / tổng) của các blog.
     *
     * Đọc thẳng site option JSON của tgs-multisite-hierarchy chứ không gọi
     * class của plugin đó, để màn hình này không chết khi plugin bị tắt.
     */
    public static function get_sites_info(array $blog_ids)
    {
        global $wpdb;

        $blog_ids = array_values(array_unique(array_filter(array_map('intval', $blog_ids))));
        if (empty($blog_ids)) {
            return [];
        }

        $hierarchy = self::hierarchy_data();
        $me        = get_current_blog_id();
        $my_parent = isset($hierarchy['hierarchy'][$me]) ? (int) $hierarchy['hierarchy'][$me] : 0;

        // Mã đơn vị (2001, 2002…) nằm ở wp_blogs.tgs_site_code — lấy một lượt
        // cho cả danh sách. Cột có thể chưa tồn tại ở bản cài cũ nên bọc guard.
        $codes = self::get_site_codes($blog_ids);

        $out = [];
        foreach ($blog_ids as $blog_id) {
            $info = $hierarchy['sites'][$blog_id] ?? [];
            $name = isset($info['name']) && $info['name'] !== '' ? (string) $info['name'] : '';

            if ($name === '' && function_exists('get_blog_details')) {
                $details = get_blog_details($blog_id);
                $name = $details && !empty($details->blogname) ? $details->blogname : '';
            }

            $type = isset($info['type']) ? (string) $info['type'] : '';

            $out[$blog_id] = [
                'blog_id'    => $blog_id,
                'name'       => $name !== '' ? $name : ('Đơn vị #' . $blog_id),
                'code'       => $codes[$blog_id] ?? '',
                'type'       => $type,
                'role_label' => self::role_label($type),
                'is_parent'  => $my_parent > 0 && $my_parent === $blog_id,
            ];
        }

        return $out;
    }

    /**
     * Mã shop/kho theo blog_id, đọc từ wp_blogs.tgs_site_code.
     *
     * @return array [blog_id => 'mã']
     */
    private static function get_site_codes(array $blog_ids)
    {
        global $wpdb;

        static $has_column = null;
        $table = $wpdb->base_prefix . 'blogs';

        if ($has_column === null) {
            $has_column = (bool) $wpdb->get_var(
                "SHOW COLUMNS FROM {$table} LIKE 'tgs_site_code'"
            );
        }

        if (!$has_column || empty($blog_ids)) {
            return [];
        }

        $in   = implode(',', array_map('intval', $blog_ids));
        $rows = $wpdb->get_results(
            "SELECT blog_id, tgs_site_code FROM {$table} WHERE blog_id IN ({$in})",
            ARRAY_A
        ) ?: [];

        $codes = [];
        foreach ($rows as $row) {
            $code = trim((string) ($row['tgs_site_code'] ?? ''));
            if ($code !== '') {
                $codes[(int) $row['blog_id']] = $code;
            }
        }

        return $codes;
    }

    /**
     * Cột transfer_ledger.partner_srid đã có chưa. TỰ THÊM nếu thiếu (self-heal) — bảng per-blog,
     * ALTER an toàn, không chờ admin_init. Guard SHOW COLUMNS → idempotent. Cache/request.
     */
    private static function has_partner_srid_col()
    {
        global $wpdb;
        static $has = null;
        if ($has === null) {
            $t = $wpdb->prefix . 'transfer_ledger';
            $has = (bool) $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM `{$t}` LIKE %s", 'partner_srid'));
            if (!$has) {
                $wpdb->query("ALTER TABLE `{$t}` ADD COLUMN `partner_srid` VARCHAR(64) DEFAULT NULL AFTER `destination_ledger_meta_id`");
                $has = (bool) $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM `{$t}` LIKE %s", 'partner_srid'));
            }
        }
        return $has;
    }

    /**
     * Tên chi nhánh theo SRID, lấy từ bảng mirror `htsoft_chinhanh` đã đồng bộ (global,
     * base_prefix). Dùng cho "Nơi đối ứng" khi đối ứng KHÔNG phải shop WordPress. Batch 1 truy vấn.
     *
     * @param string[] $srids
     * @return array [srid => "TEN — CompanyName"]
     */
    private static function branch_names_by_srid(array $srids)
    {
        global $wpdb;

        $srids = array_values(array_unique(array_filter(array_map('strval', $srids))));
        if (empty($srids)) {
            return [];
        }

        $table = $wpdb->base_prefix . 'htsoft_chinhanh';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return [];
        }

        $ph   = implode(',', array_fill(0, count($srids), '%s'));
        $rows = $wpdb->get_results(
            $wpdb->prepare("SELECT SRID, TEN, CompanyName FROM {$table} WHERE SRID IN ({$ph})", ...$srids),
            ARRAY_A
        ) ?: [];

        $out = [];
        foreach ($rows as $r) {
            $ten = trim((string) ($r['TEN'] ?? ''));
            $com = trim((string) ($r['CompanyName'] ?? ''));
            $label = $com !== '' && $ten !== '' ? ($ten . ' — ' . $com) : ($com !== '' ? $com : $ten);
            if ($label !== '') {
                $out[(string) $r['SRID']] = $label;
            }
        }

        return $out;
    }

    /**
     * Tên "Nơi đối ứng" ưu tiên: (1) shop WordPress (blog) → tên site; (2) SRID → tên chi nhánh
     * HTsoft đã đồng bộ; (3) 'Chưa xác định'.
     */
    private static function partner_display_name(array $sites, $partner, $srid, array $branch_names)
    {
        $partner = (int) $partner;
        $srid    = trim((string) $srid);

        if ($partner > 0 && isset($sites[$partner]['name'])) {
            $name = (string) $sites[$partner]['name'];
            if ($name !== '' && strpos($name, 'Đơn vị #') !== 0) {
                return $name; // tên shop WordPress thật
            }
        }
        if ($srid !== '' && isset($branch_names[$srid])) {
            return $branch_names[$srid]; // tên chi nhánh HTsoft (kho tổng/CN khác)
        }
        if ($partner > 0) {
            return 'Đơn vị #' . $partner;
        }
        return 'Chưa xác định';
    }

    /**
     * Blog id của các đơn vị đã từng luân chuyển với shop này mà tên khớp từ khóa.
     *
     * So khớp bỏ dấu để nhân viên gõ "vinh tuong" vẫn ra "Vĩnh Tường" — không
     * ai gõ dấu khi đang vội.
     *
     * @return int[]
     */
    private static function find_partner_blog_ids_by_name($keyword, $blog_id)
    {
        global $wpdb;

        $needle = self::normalize_for_search($keyword);
        if ($needle === '') {
            return [];
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT source_blog_id, destination_blog_id
             FROM {$wpdb->prefix}transfer_ledger
             WHERE transfer_type = %d
               AND (is_deleted = 0 OR is_deleted IS NULL)
               AND (source_blog_id = %d OR destination_blog_id = %d)",
            self::TRANSFER_TYPE_INTERNAL,
            $blog_id,
            $blog_id
        ), ARRAY_A) ?: [];

        $candidates = [];
        foreach ($rows as $row) {
            foreach ([(int) $row['source_blog_id'], (int) $row['destination_blog_id']] as $id) {
                if ($id > 0 && $id !== (int) $blog_id) {
                    $candidates[$id] = true;
                }
            }
        }

        if (empty($candidates)) {
            return [];
        }

        $matched = [];
        foreach (self::get_sites_info(array_keys($candidates)) as $id => $site) {
            // Khớp cả tên, mã đơn vị (2001…) và vai trò (kho / cửa hàng).
            $haystack = self::normalize_for_search(
                $site['name'] . ' ' . $site['code'] . ' ' . $site['role_label']
            );
            if ($haystack !== '' && strpos($haystack, $needle) !== false) {
                $matched[] = (int) $id;
            }
        }

        return $matched;
    }

    /** Chữ thường, bỏ dấu, gộp khoảng trắng — dùng để so tên đơn vị. */
    private static function normalize_for_search($value)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        $value = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
        if (function_exists('remove_accents')) {
            $value = remove_accents($value);
        }

        return preg_replace('/\s+/', ' ', $value);
    }

    private static function hierarchy_data()
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        $key = defined('TGS_HIERARCHY_OPTION_KEY') ? TGS_HIERARCHY_OPTION_KEY : 'tgs_multisite_hierarchy_data';
        $raw = function_exists('get_site_option') ? get_site_option($key, '{}') : '{}';

        // Option này lưu chuỗi JSON, nhưng có bản cũ lưu mảng đã unserialize.
        $data = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (!is_array($data)) {
            $data = [];
        }

        $cache = [
            'hierarchy' => isset($data['hierarchy']) && is_array($data['hierarchy']) ? $data['hierarchy'] : [],
            'sites'     => isset($data['sites']) && is_array($data['sites']) ? $data['sites'] : [],
        ];

        return $cache;
    }

    private static function role_label($type)
    {
        switch ($type) {
            case 'warehouse':
                return 'Kho';
            case 'shop':
                return 'Cửa hàng';
            case 'branch':
                return 'Chi nhánh';
            case 'headquarters':
                return 'Tổng công ty';
            default:
                return '';
        }
    }

    /**
     * Câu mô tả luồng hàng — thứ nhân viên shop đọc đầu tiên.
     * Ví dụ: "Kho gửi hàng về shop", "Trả hàng về kho", "Chuyển sang shop khác".
     */
    private static function flow_label($direction, $partner)
    {
        $type = $partner['type'] ?? '';

        if ($direction === 'in') {
            switch ($type) {
                case 'warehouse':
                    return 'Kho gửi hàng về';
                case 'shop':
                    return 'Shop khác gửi hàng về';
                case 'branch':
                case 'headquarters':
                    return 'Cấp trên gửi hàng về';
                default:
                    return 'Hàng gửi về shop';
            }
        }

        switch ($type) {
            case 'warehouse':
                return 'Trả hàng về kho';
            case 'shop':
                return 'Chuyển hàng sang shop khác';
            case 'branch':
            case 'headquarters':
                return 'Trả hàng lên cấp trên';
            default:
                return 'Xuất hàng đi';
        }
    }

    /* =====================================================================
     * CHI TIẾT PHIẾU
     * ================================================================== */

    /**
     * Chi tiết một phiếu: phần đầu phiếu + toàn bộ dòng hàng.
     *
     * Tên hàng lấy một lượt từ wp_global_product_name cho cả phiếu. Trước đây
     * mỗi dòng gọi một hàm tra sản phẩm riêng — phiếu 300 mã là 300 truy vấn.
     *
     * @return array|WP_Error
     */
    public static function get_detail($ledger_id)
    {
        global $wpdb;

        $ctx = self::load_context($ledger_id);
        if (is_wp_error($ctx)) {
            return $ctx;
        }

        $item_ids = self::resolve_item_ids($ctx);
        $items    = [];

        if (!empty($item_ids)) {
            $in = implode(',', array_map('intval', $item_ids));
            $rows = $wpdb->get_results(
                "SELECT local_ledger_item_id, local_ledger_id, local_product_sku, local_product_name_id,
                        global_product_name_id, local_ledger_item_product_name_cache,
                        local_ledger_item_unit_name, local_ledger_item_unit_quantity,
                        quantity, price, local_ledger_item_note, local_ledger_item_warehouse_zone,
                        lot_code, exp_date, list_product_lots, is_tracking, local_ledger_item_gift_type
                 FROM {$wpdb->prefix}local_ledger_item
                 WHERE local_ledger_item_id IN ({$in})
                   AND (is_deleted = 0 OR is_deleted IS NULL)
                 ORDER BY local_ledger_item_id ASC",
                ARRAY_A
            ) ?: [];

            $names = self::get_product_names($rows);

            foreach ($rows as $row) {
                $product_id = (int) (($row['global_product_name_id'] ?? 0) ?: ($row['local_product_name_id'] ?? 0));
                $sku  = (string) ($row['local_product_sku'] ?? '');
                $meta = $names[$product_id] ?? ($sku !== '' ? ($names['sku:' . $sku] ?? []) : []);

                $name = (string) ($row['local_ledger_item_product_name_cache'] ?? '');
                if ($name === '') {
                    $name = (string) ($meta['name'] ?? '');
                }
                if ($name === '') {
                    $name = $sku !== '' ? $sku : 'Sản phẩm #' . $product_id;
                }

                $unit = (string) ($row['local_ledger_item_unit_name'] ?? '');
                if ($unit === '') {
                    $unit = (string) ($meta['unit'] ?? '');
                }

                $lots = self::decode_item_ids($row['list_product_lots'] ?? '');

                $items[] = [
                    'item_id'        => (int) $row['local_ledger_item_id'],
                    'sku'            => $sku !== '' ? $sku : (string) ($meta['sku'] ?? ''),
                    'name'           => $name,
                    'unit'           => $unit,
                    'quantity'       => (float) $row['quantity'],
                    'price'          => (float) $row['price'],
                    'amount'         => (float) $row['quantity'] * (float) $row['price'],
                    'note'           => (string) ($row['local_ledger_item_note'] ?? ''),
                    'warehouse_zone' => (string) ($row['local_ledger_item_warehouse_zone'] ?? ''),
                    'lot_code'       => (string) ($row['lot_code'] ?? ''),
                    'exp_date'       => self::format_date($row['exp_date'] ?? ''),
                    'lot_count'      => count($lots),
                    'is_tracking'    => (int) ($row['is_tracking'] ?? 0) === 1,
                    'is_gift'        => (int) ($row['local_ledger_item_gift_type'] ?? 0) === 1,
                ];
            }
        }

        return [
            'ticket' => self::build_ticket_header($ctx, count($items), $items),
            'items'  => $items,
        ];
    }

    /**
     * Tên/ĐVT sản phẩm cho cả phiếu trong một truy vấn.
     * Tra theo global_product_name_id, thiếu thì tra vét theo SKU.
     */
    private static function get_product_names(array $rows)
    {
        global $wpdb;

        $table = 'wp_global_product_name'; // bảng dùng chung toàn hệ thống, không theo prefix site
        $ids   = [];
        $skus  = [];

        foreach ($rows as $row) {
            $id = (int) (($row['global_product_name_id'] ?? 0) ?: ($row['local_product_name_id'] ?? 0));
            if ($id > 0) {
                $ids[$id] = true;
            } elseif (!empty($row['local_product_sku'])) {
                $skus[(string) $row['local_product_sku']] = true;
            }
        }

        $out = [];

        if (!empty($ids)) {
            $in = implode(',', array_map('intval', array_keys($ids)));
            $found = $wpdb->get_results(
                "SELECT global_product_name_id, global_product_name, global_product_sku, global_product_unit
                 FROM {$table}
                 WHERE global_product_name_id IN ({$in}) AND deleted_at IS NULL",
                ARRAY_A
            ) ?: [];
            foreach ($found as $product) {
                $out[(int) $product['global_product_name_id']] = [
                    'name' => (string) $product['global_product_name'],
                    'sku'  => (string) $product['global_product_sku'],
                    'unit' => class_exists('TGS_POS_Price_List') && method_exists('TGS_POS_Price_List', 'base_unit_for_sku')
                        ? TGS_POS_Price_List::base_unit_for_sku($product['global_product_sku'], (string) $product['global_product_unit'])
                        : (string) $product['global_product_unit'],
                ];
            }
        }

        if (!empty($skus)) {
            $placeholders = implode(',', array_fill(0, count($skus), '%s'));
            $found = $wpdb->get_results($wpdb->prepare(
                "SELECT global_product_name, global_product_sku, global_product_unit
                 FROM {$table}
                 WHERE global_product_sku IN ({$placeholders}) AND deleted_at IS NULL",
                ...array_keys($skus)
            ), ARRAY_A) ?: [];
            foreach ($found as $product) {
                $out['sku:' . $product['global_product_sku']] = [
                    'name' => (string) $product['global_product_name'],
                    'sku'  => (string) $product['global_product_sku'],
                    'unit' => class_exists('TGS_POS_Price_List') && method_exists('TGS_POS_Price_List', 'base_unit_for_sku')
                        ? TGS_POS_Price_List::base_unit_for_sku($product['global_product_sku'], (string) $product['global_product_unit'])
                        : (string) $product['global_product_unit'],
                ];
            }
        }

        return $out;
    }

    private static function build_ticket_header(array $ctx, $line_count, array $items = [])
    {
        $parent  = $ctx['parent'];
        $child   = $ctx['child'];
        $partner = $ctx['partner_blog_id'];
        $sites   = self::get_sites_info([$partner]);
        $psrid   = trim((string) ($ctx['transfer']['partner_srid'] ?? ''));
        $branch_names = self::branch_names_by_srid($psrid !== '' ? [$psrid] : []);

        $approver       = (int) ($parent['local_ledger_approver_status'] ?? 0);
        $child_approver = $child !== null ? (int) ($child['local_ledger_approver_status'] ?? 0) : null;
        $state          = self::resolve_state($approver, $child_approver);

        $total_qty = 0.0;
        foreach ($items as $item) {
            $total_qty += (float) $item['quantity'];
        }

        return [
            'ledger_id'       => (int) $parent['local_ledger_id'],
            'code'            => (string) $parent['local_ledger_code'],
            'code_source'     => (string) ($parent['local_ledger_code_source'] ?? ''),
            'title'           => (string) ($parent['local_ledger_title'] ?? ''),
            'direction'       => $ctx['direction'],
            'direction_label' => $ctx['direction'] === 'in' ? 'Nhận về' : 'Xuất đi',
            'flow'            => self::flow_label($ctx['direction'], $sites[$partner] ?? null),
            'partner_blog_id' => $partner,
            'partner_name'    => self::partner_display_name($sites, $partner, $psrid, $branch_names),
            'partner_code'    => $sites[$partner]['code'] ?? '',
            'partner_role'    => $sites[$partner]['role_label'] ?? '',
            'ticket_date'     => self::format_date($parent['local_ledger_ticket_date'] ?? '', $parent['created_at'] ?? ''),
            'note'            => (string) ($parent['local_ledger_note'] ?? ''),
            'total_amount'    => (float) ($parent['local_ledger_total_amount'] ?? 0),
            'line_count'      => (int) $line_count,
            'total_quantity'  => $total_qty,
            'approver_status' => $approver,
            'child_ledger_id' => $child ? (int) $child['local_ledger_id'] : 0,
            'child_code'      => $child ? (string) $child['local_ledger_code'] : '',
            'child_approver_status' => $child_approver,
            'state'           => $state['key'],
            'state_label'     => $state['label'],
            'state_tone'      => $state['tone'],
            'state_hint'      => $state['hint'],
            'can_approve'     => in_array($state['key'], ['pending', 'half'], true),
            // Hủy phiếu (cổng mật khẩu) LUÔN dùng được, trừ khi đã hủy sẵn — kể cả đã duyệt.
            'can_reject'      => $state['key'] !== 'rejected',
            // Khôi phục (cổng mật khẩu) CHỈ hiện khi phiếu đang bị hủy — đưa cha+con về đã duyệt.
            'can_restore'     => $state['key'] === 'rejected',
            // Quay lại CHỜ DUYỆT (cổng mật khẩu) — chỉ phiếu NHẬN đã duyệt, để chữa lệch với HTsoft.
            'can_unapprove'   => $ctx['direction'] === 'in' && in_array($state['key'], ['approved', 'approved_nochild', 'half'], true),
            // Đẩy lại DUYỆT lên HTsoft — phiếu nhận đồng bộ từ HTsoft (có PCKID) mà BTsoft đã duyệt.
            'can_repush_htsoft' => $ctx['direction'] === 'in'
                && in_array($state['key'], ['approved', 'approved_nochild'], true)
                && trim((string) ($parent['local_ledger_source_id'] ?? '')) !== '',
            'can_edit_note'   => $state['key'] !== 'rejected',
            'action_label'    => self::action_label($ctx['direction'], $state['key']),
        ];
    }

    /* =====================================================================
     * DUYỆT PHIẾU
     * ================================================================== */

    /**
     * Duyệt phiếu nội bộ + phiếu nhập/xuất kho tự động đi kèm trong một lần.
     *
     * Duyệt phiếu cha một mình thì tồn kho không đổi, nên ở shop hai bước này
     * luôn đi với nhau — nhân viên chỉ bấm một nút.
     *
     * @return array|WP_Error
     */
    public static function approve($ledger_id, $note = '')
    {
        global $wpdb;

        $ctx = self::load_context($ledger_id);
        if (is_wp_error($ctx)) {
            return $ctx;
        }

        $parent    = $ctx['parent'];
        $child     = $ctx['child'];
        $direction = $ctx['direction'];
        $approver  = (int) ($parent['local_ledger_approver_status'] ?? 0);
        $child_approver = $child !== null ? (int) ($child['local_ledger_approver_status'] ?? 0) : null;

        if ($approver === self::APPROVER_REJECTED) {
            return new WP_Error('tgs_pos_it_rejected', 'Phiếu này đã bị hủy, không duyệt lại được.');
        }
        // Không có phiếu con thì duyệt xong phiếu cha là hết việc — đừng để
        // nút "Duyệt nốt" bấm mãi không dứt.
        if ($approver === self::APPROVER_APPROVED
            && ($child === null || $child_approver === self::APPROVER_APPROVED)) {
            return new WP_Error('tgs_pos_it_done', 'Phiếu này đã được duyệt trước đó.');
        }
        if ($child_approver === self::APPROVER_REJECTED) {
            return new WP_Error(
                'tgs_pos_it_conflict',
                'Phiếu kho đi kèm (' . ($child['local_ledger_code'] ?? '') . ') đã bị hủy. Báo quản lý kiểm tra trước khi duyệt.'
            );
        }

        /*
         * HTsoft là chuẩn: phiếu nhận đồng bộ từ HTsoft (PCKID ở local_ledger_source_id) + shop BẬT đẩy
         * → DUYỆT BÊN HTSOFT TRƯỚC. HTsoft từ chối (vd ngày chứng từ tương lai, lệch SL...) thì BTsoft
         * cũng KHÔNG duyệt — tránh lệch tồn. Tắt đẩy (null) → chỉ duyệt cục bộ như cũ.
         */
        $htsoft_push = null;
        if ($direction === 'in') {
            $pckid = trim((string) ($parent['local_ledger_source_id'] ?? ''));
            if ($pckid !== '' && class_exists('TGS_POS_HTsoft_Invoice_Push')
                && method_exists('TGS_POS_HTsoft_Invoice_Push', 'htsoft_transfer_approve')) {
                $htsoft_push = TGS_POS_HTsoft_Invoice_Push::htsoft_transfer_approve($pckid);
                if (is_array($htsoft_push) && empty($htsoft_push['ok'])) {
                    $err = (string) ($htsoft_push['error'] ?? 'lỗi không xác định');
                    self::jsonl_log($ctx, 'shop_approve_blocked', ['htsoft_error' => $err]);
                    return new WP_Error('tgs_pos_it_htsoft_reject', 'HTsoft không cho duyệt phiếu này: ' . $err
                        . ' BTsoft chưa duyệt (giữ khớp tồn với HTsoft).');
                }
            }
        }

        $items   = self::load_items_for_write($ctx);
        $user_id = get_current_user_id();
        $now     = current_time('mysql');
        $blog_id = get_current_blog_id();

        $wpdb->query('START TRANSACTION');

        try {
            $lot_ids = self::collect_lot_ids($items);

            if ($direction === 'out') {
                // Hàng rời kho shop, đang trên đường tới nơi nhận.
                foreach ($lot_ids as $lot_id) {
                    $wpdb->update(
                        self::lots_table(),
                        [
                            'source_blog_id' => $blog_id,
                            'to_blog_id'     => (int) $ctx['partner_blog_id'],
                            'local_product_lot_is_active' => self::LOT_PENDING,
                            'local_exported_date' => time(),
                            'updated_at' => $now,
                        ],
                        ['global_product_lot_id' => $lot_id]
                    );
                }
            } else {
                // Hàng đã về tới shop: lô nào đánh dấu lỗi thì vào kho dạng hỏng.
                foreach ($lot_ids as $lot_id) {
                    $condition = $wpdb->get_var($wpdb->prepare(
                        "SELECT global_product_lot_condition FROM " . self::lots_table() . "
                         WHERE global_product_lot_id = %d",
                        $lot_id
                    ));

                    $wpdb->update(
                        self::lots_table(),
                        [
                            'local_product_lot_is_active' => ((int) $condition === 3) ? self::LOT_DAMAGED : self::LOT_ACTIVE,
                            'local_imported_date' => time(),
                            'updated_at' => $now,
                        ],
                        ['global_product_lot_id' => $lot_id]
                    );
                }
            }

            if ($approver !== self::APPROVER_APPROVED) {
                self::update_ledger((int) $parent['local_ledger_id'], [
                    'local_ledger_approver_status' => self::APPROVER_APPROVED,
                    'local_ledger_status'          => self::LEDGER_STATUS_PARENT_APPROVED,
                    'local_ledger_approver_id'     => $user_id,
                    'updated_at'                   => $now,
                ]);
            }

            if ($child !== null && $child_approver !== self::APPROVER_APPROVED) {
                self::update_ledger((int) $child['local_ledger_id'], [
                    'local_ledger_approver_status' => self::APPROVER_APPROVED,
                    'local_ledger_status'          => self::LEDGER_STATUS_CHILD_APPROVED,
                    'local_ledger_approver_id'     => $user_id,
                    'updated_at'                   => $now,
                ]);
            }

            /*
             * transfer_ledger chỉ còn được GHI để wp-admin và các plugin cũ đọc
             * ra đúng — màn hình POS không đọc cột nào của bảng này nữa, mọi
             * trạng thái đều lấy từ local_ledger_approver_status.
             *
             * Duyệt nhận ở shop = nhận đủ, nên luôn ghi ACCEPTED. Không đi dò
             * xem có nhận thiếu không: shop không có nghiệp vụ nhận lẻ, mà việc
             * dò phải switch_to_blog sang nơi xuất, tốn thêm truy vấn cho một
             * con số không ai dùng.
             */
            $transfer_status = $direction === 'in'
                ? self::TRANSFER_ACCEPTED
                : self::TRANSFER_PENDING; // xuất xong vẫn chờ nơi nhận xác nhận

            $transfer_update = ['transfer_status' => $transfer_status, 'updated_at' => $now];
            if ($direction === 'in') {
                $transfer_update['accepted_at'] = $now;
                $transfer_update['accepted_by_user_id'] = $user_id;
            }
            if ($note !== '') {
                $transfer_update['transfer_note'] = trim(
                    (string) ($ctx['transfer']['transfer_note'] ?? '')
                    . "\n[" . ($direction === 'in' ? 'Duyệt nhận' : 'Duyệt xuất') . ' ' . date('d/m/Y H:i') . '] ' . $note
                );
            }

            $wpdb->update(
                $wpdb->prefix . 'transfer_ledger',
                $transfer_update,
                ['transfer_ledger_id' => (int) $ctx['transfer']['transfer_ledger_id']]
            );

            $wpdb->query('COMMIT');
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('tgs_pos_it_failed', $e->getMessage());
        }

        /*
         * Phần dưới đây chạm sang blog khác nên phải nằm ngoài transaction:
         * MySQL transaction chỉ bao được kết nối hiện tại. Hỏng ở đây cũng
         * không được lật lại việc duyệt — hàng đã ra/vào kho rồi.
         */
        $message = $direction === 'in'
            ? 'Đã duyệt nhận hàng. Hàng đã vào tồn kho của shop.'
            : 'Đã duyệt xuất hàng. Hàng đã trừ khỏi tồn kho của shop.';
        $warnings = [];

        if ($direction === 'in') {
            self::sync_transfer_status_to_partner($ctx, $transfer_status, $user_id, $now);

            // Duyệt HTsoft đã chạy TRƯỚC (đầu hàm); tới đây nghĩa là HTsoft OK hoặc shop tắt đẩy.
            if (is_array($htsoft_push)) {
                $message .= !empty($htsoft_push['already']) ? ' (HTsoft đã duyệt sẵn.)' : ' Đã đồng bộ duyệt lên HTsoft.';
            }
        } else {
            $created = self::ensure_destination_receipt($ctx);
            if (is_wp_error($created)) {
                $warnings[] = 'Chưa tạo được phiếu nhận bên nơi nhận: ' . $created->get_error_message()
                    . ' Nơi nhận vào màn "Chờ nhận nội bộ" tạo giúp.';
            } elseif (!empty($created['created'])) {
                $message .= ' Đã tạo phiếu nhận ' . $created['code'] . ' chờ nơi nhận duyệt.';
            }
        }

        self::log($ctx, 'approve', $note, [
            'child_ledger_id' => $child ? (int) $child['local_ledger_id'] : 0,
        ]);
        self::jsonl_log($ctx, 'shop_approved', $note !== '' ? ['note' => $note] : []);

        return [
            'message'  => $message,
            'warnings' => $warnings,
        ];
    }

    /**
     * Hủy phiếu (từ chối duyệt). Phiếu kho đi kèm bị hủy theo.
     *
     * @return array|WP_Error
     */
    public static function reject($ledger_id, $reason)
    {
        global $wpdb;

        $reason = trim((string) $reason);
        if ($reason === '') {
            return new WP_Error('tgs_pos_it_reason', 'Nhập lý do hủy phiếu trước đã.');
        }

        $ctx = self::load_context($ledger_id);
        if (is_wp_error($ctx)) {
            return $ctx;
        }

        $parent   = $ctx['parent'];
        $child    = $ctx['child'];
        $approver = (int) ($parent['local_ledger_approver_status'] ?? 0);

        if ($approver === self::APPROVER_REJECTED) {
            return new WP_Error('tgs_pos_it_rejected', 'Phiếu này đã bị hủy trước đó.');
        }
        // CHO PHÉP hủy cả phiếu ĐÃ DUYỆT (yêu cầu nghiệp vụ + đã có cổng mật khẩu ở AJAX).
        // Tồn = Σ item của phiếu ĐÃ DUYỆT; khi cha+con thành HỦY thì item không còn tính → tồn tự đảo.
        $was_approved = ($approver === self::APPROVER_APPROVED);

        $items   = self::load_items_for_write($ctx);
        $user_id = get_current_user_id();
        $now     = current_time('mysql');

        $wpdb->query('START TRANSACTION');

        try {
            $lot_ids = self::collect_lot_ids($items);

            /*
             * Hủy phiếu xuất  → lô nằm lại kho shop (ACTIVE).
             * Hủy phiếu nhận  → lô đứng ở trạng thái chờ trả về nơi xuất, KHÔNG
             *                   đưa vào tồn shop vì shop không nhận hàng.
             */
            $lot_status = $ctx['direction'] === 'out' ? self::LOT_ACTIVE : self::LOT_PENDING_RETURN;
            foreach ($lot_ids as $lot_id) {
                $wpdb->update(
                    self::lots_table(),
                    ['local_product_lot_is_active' => $lot_status, 'updated_at' => $now],
                    ['global_product_lot_id' => $lot_id]
                );
            }

            self::update_ledger((int) $parent['local_ledger_id'], [
                'local_ledger_approver_status' => self::APPROVER_REJECTED,
                'local_ledger_status'          => self::LEDGER_STATUS_REJECTED,
                'local_ledger_approver_id'     => $user_id,
                'updated_at'                   => $now,
            ]);

            if ($child !== null) {
                self::update_ledger((int) $child['local_ledger_id'], [
                    'local_ledger_approver_status' => self::APPROVER_REJECTED,
                    'local_ledger_status'          => self::LEDGER_STATUS_REJECTED,
                    'local_ledger_approver_id'     => $user_id,
                    'updated_at'                   => $now,
                ]);
            }

            $wpdb->update(
                $wpdb->prefix . 'transfer_ledger',
                [
                    'transfer_status' => self::TRANSFER_REJECTED,
                    'transfer_note'   => trim(
                        (string) ($ctx['transfer']['transfer_note'] ?? '')
                        . "\n[Hủy phiếu " . date('d/m/Y H:i') . '] ' . $reason
                    ),
                    'updated_at' => $now,
                ],
                ['transfer_ledger_id' => (int) $ctx['transfer']['transfer_ledger_id']]
            );

            $wpdb->query('COMMIT');
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('tgs_pos_it_failed', $e->getMessage());
        }

        self::sync_transfer_status_to_partner($ctx, self::TRANSFER_REJECTED, 0, $now);
        self::log($ctx, 'reject', $reason, []);
        self::jsonl_log($ctx, 'shop_rejected', array_filter([
            'reason'        => $reason,
            'was_approved'  => $was_approved ? 1 : 0,
        ]));

        $msg = $ctx['direction'] === 'in'
            ? 'Đã hủy phiếu nhận (cả phiếu cha + con).'
            : 'Đã hủy phiếu xuất (cả phiếu cha + con).';
        if ($was_approved) {
            $msg .= ' Phiếu đã duyệt trước đó — tồn kho đã được đảo về đúng.';
        }

        return [
            'message'  => $msg,
            'warnings' => [],
        ];
    }

    /**
     * KHÔI PHỤC phiếu ĐÃ HỦY → đổi CẢ cha + con về ĐÃ DUYỆT (đảo tồn về đúng). Dùng cho phiếu
     * bị hủy oan (vd auto-void nhầm khi phiếu HTsoft nằm ngoài cửa sổ quét). Cổng mật khẩu ở AJAX.
     * Đảo lô về đúng trạng thái đã-duyệt (mirror approve): xuất→đang đi đường; nhận→vào kho.
     * Phiếu đồng bộ từ HTsoft không dùng lô nên vòng lặp lô là no-op; tồn tính Σ item ĐÃ DUYỆT.
     */
    public static function restore($ledger_id)
    {
        global $wpdb;

        $ctx = self::load_context($ledger_id);
        if (is_wp_error($ctx)) {
            return $ctx;
        }

        $parent    = $ctx['parent'];
        $child     = $ctx['child'];
        $direction = $ctx['direction'];
        $approver  = (int) ($parent['local_ledger_approver_status'] ?? 0);

        if ($approver !== self::APPROVER_REJECTED) {
            return new WP_Error('tgs_pos_it_not_rejected', 'Phiếu này chưa bị hủy nên không cần khôi phục.');
        }

        $items   = self::load_items_for_write($ctx);
        $user_id = get_current_user_id();
        $now     = current_time('mysql');
        $blog_id = get_current_blog_id();
        $rnote   = '✓ Đã khôi phục về ĐÃ DUYỆT lúc ' . $now;

        $wpdb->query('START TRANSACTION');
        try {
            $lot_ids = self::collect_lot_ids($items);
            if ($direction === 'out') {
                // Hàng rời kho shop, đang trên đường tới nơi nhận.
                foreach ($lot_ids as $lot_id) {
                    $wpdb->update(self::lots_table(), [
                        'source_blog_id'              => $blog_id,
                        'to_blog_id'                  => (int) $ctx['partner_blog_id'],
                        'local_product_lot_is_active' => self::LOT_PENDING,
                        'local_exported_date'         => time(),
                        'updated_at'                  => $now,
                    ], ['global_product_lot_id' => $lot_id]);
                }
            } else {
                // Hàng về tới shop: lô lỗi vào kho dạng hỏng, còn lại vào tồn.
                foreach ($lot_ids as $lot_id) {
                    $condition = $wpdb->get_var($wpdb->prepare(
                        "SELECT global_product_lot_condition FROM " . self::lots_table() . " WHERE global_product_lot_id = %d",
                        $lot_id
                    ));
                    $wpdb->update(self::lots_table(), [
                        'local_product_lot_is_active' => ((int) $condition === 3) ? self::LOT_DAMAGED : self::LOT_ACTIVE,
                        'local_imported_date'         => time(),
                        'updated_at'                  => $now,
                    ], ['global_product_lot_id' => $lot_id]);
                }
            }

            self::update_ledger((int) $parent['local_ledger_id'], [
                'local_ledger_approver_status' => self::APPROVER_APPROVED,
                'local_ledger_status'          => self::LEDGER_STATUS_PARENT_APPROVED,
                'local_ledger_approver_id'     => $user_id,
                'local_ledger_note'            => $rnote,
                'updated_at'                   => $now,
            ]);
            if ($child !== null) {
                self::update_ledger((int) $child['local_ledger_id'], [
                    'local_ledger_approver_status' => self::APPROVER_APPROVED,
                    'local_ledger_status'          => self::LEDGER_STATUS_CHILD_APPROVED,
                    'local_ledger_approver_id'     => $user_id,
                    'local_ledger_note'            => $rnote,
                    'updated_at'                   => $now,
                ]);
            }

            $wpdb->update(
                $wpdb->prefix . 'transfer_ledger',
                [
                    'transfer_status' => self::TRANSFER_ACCEPTED,
                    'transfer_note'   => trim(
                        (string) ($ctx['transfer']['transfer_note'] ?? '')
                        . "\n[Khôi phục " . date('d/m/Y H:i') . ']'
                    ),
                    'updated_at' => $now,
                ],
                ['transfer_ledger_id' => (int) $ctx['transfer']['transfer_ledger_id']]
            );

            $wpdb->query('COMMIT');
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('tgs_pos_it_failed', $e->getMessage());
        }

        self::sync_transfer_status_to_partner($ctx, self::TRANSFER_ACCEPTED, $user_id, $now);
        self::log($ctx, 'restore', 'Khôi phục phiếu đã hủy', []);
        self::jsonl_log($ctx, 'shop_restored', []);

        return [
            'message'  => 'Đã khôi phục phiếu — cả phiếu cha + con về ĐÃ DUYỆT, tồn kho cập nhật lại.',
            'warnings' => [],
        ];
    }

    /**
     * Đưa phiếu NHẬN đã duyệt về CHỜ DUYỆT (cha + con) — chữa lỗi BTsoft duyệt mà HTsoft chưa duyệt.
     * Hàng ra khỏi tồn (lô về "đang trên đường"). Nếu HTsoft đã duyệt thật, lần quét sau tự duyệt lại.
     */
    public static function unapprove($ledger_id)
    {
        global $wpdb;

        $ctx = self::load_context($ledger_id);
        if (is_wp_error($ctx)) {
            return $ctx;
        }
        if ($ctx['direction'] !== 'in') {
            return new WP_Error('tgs_pos_it_unapprove_dir', 'Chỉ phiếu NHẬN hàng mới quay lại chờ duyệt được.');
        }

        $parent = $ctx['parent'];
        $child  = $ctx['child'];
        if ((int) ($parent['local_ledger_approver_status'] ?? 0) !== self::APPROVER_APPROVED
            && ($child === null || (int) ($child['local_ledger_approver_status'] ?? 0) !== self::APPROVER_APPROVED)) {
            return new WP_Error('tgs_pos_it_not_approved', 'Phiếu này chưa duyệt nên không cần quay lại.');
        }

        $items = self::load_items_for_write($ctx);
        $now   = current_time('mysql');

        $wpdb->query('START TRANSACTION');
        try {
            foreach (self::collect_lot_ids($items) as $lot_id) {
                $wpdb->update(self::lots_table(), [
                    'local_product_lot_is_active' => self::LOT_PENDING,
                    'updated_at'                  => $now,
                ], ['global_product_lot_id' => $lot_id]);
            }

            self::update_ledger((int) $parent['local_ledger_id'], [
                'local_ledger_approver_status' => self::APPROVER_PENDING,
                'local_ledger_status'          => self::LEDGER_STATUS_PENDING,
                'updated_at'                   => $now,
            ]);
            if ($child !== null) {
                self::update_ledger((int) $child['local_ledger_id'], [
                    'local_ledger_approver_status' => self::APPROVER_PENDING,
                    'local_ledger_status'          => self::LEDGER_STATUS_PENDING,
                    'updated_at'                   => $now,
                ]);
            }

            $wpdb->update(
                $wpdb->prefix . 'transfer_ledger',
                [
                    'transfer_status' => self::TRANSFER_PENDING,
                    'transfer_note'   => trim(
                        (string) ($ctx['transfer']['transfer_note'] ?? '')
                        . "\n[Quay lại chờ duyệt " . date('d/m/Y H:i') . ']'
                    ),
                    'updated_at' => $now,
                ],
                ['transfer_ledger_id' => (int) $ctx['transfer']['transfer_ledger_id']]
            );

            $wpdb->query('COMMIT');
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('tgs_pos_it_failed', $e->getMessage());
        }

        $user_id = get_current_user_id();
        self::sync_transfer_status_to_partner($ctx, self::TRANSFER_PENDING, $user_id, $now);
        self::log($ctx, 'unapprove', 'Quay lại chờ duyệt', []);
        self::jsonl_log($ctx, 'shop_unapproved', []);

        return [
            'message'  => 'Đã đưa phiếu về CHỜ DUYỆT — hàng tạm ra khỏi tồn kho shop.',
            'warnings' => [],
        ];
    }

    /**
     * Đẩy lại DUYỆT lên HTsoft cho phiếu NHẬN mà BTsoft đã duyệt nhưng HTsoft chưa (lỗi lúc duyệt).
     * Không đổi gì bên BTsoft; HTsoft đã duyệt sẵn → báo "đã duyệt sẵn".
     */
    public static function repush_htsoft_approve($ledger_id)
    {
        $ctx = self::load_context($ledger_id);
        if (is_wp_error($ctx)) {
            return $ctx;
        }
        $parent = $ctx['parent'];
        if ($ctx['direction'] !== 'in' || (int) ($parent['local_ledger_approver_status'] ?? 0) !== self::APPROVER_APPROVED) {
            return new WP_Error('tgs_pos_it_repush_state', 'Chỉ đẩy lại được phiếu NHẬN đã duyệt ở BTsoft.');
        }
        $pckid = trim((string) ($parent['local_ledger_source_id'] ?? ''));
        if ($pckid === '' || !class_exists('TGS_POS_HTsoft_Invoice_Push')
            || !method_exists('TGS_POS_HTsoft_Invoice_Push', 'htsoft_transfer_approve')) {
            return new WP_Error('tgs_pos_it_repush_nopck', 'Phiếu này không đồng bộ từ HTsoft nên không có gì để đẩy.');
        }

        $push = TGS_POS_HTsoft_Invoice_Push::htsoft_transfer_approve($pckid);
        if ($push === null) {
            return new WP_Error('tgs_pos_it_repush_off', 'Shop đang TẮT đẩy HTsoft — bật đẩy rồi thử lại.');
        }
        if (empty($push['ok'])) {
            $err = (string) ($push['error'] ?? 'lỗi không xác định');
            self::jsonl_log($ctx, 'shop_repush_failed', ['htsoft_error' => $err]);
            return new WP_Error('tgs_pos_it_repush_fail', 'HTsoft vẫn chưa cho duyệt: ' . $err);
        }

        self::jsonl_log($ctx, 'shop_repushed', !empty($push['already']) ? ['note' => 'HTsoft đã duyệt sẵn'] : []);
        return [
            'message'  => !empty($push['already']) ? 'HTsoft đã duyệt sẵn — 2 bên đã khớp.' : 'Đã đẩy duyệt lên HTsoft thành công.',
            'warnings' => [],
        ];
    }

    /* =====================================================================
     * GHI CHÚ
     * ================================================================== */

    /**
     * Lưu ghi chú chung của phiếu và/hoặc ghi chú từng dòng hàng.
     *
     * @param array $item_notes [item_id => note]
     * @return array|WP_Error
     */
    public static function save_notes($ledger_id, $note = null, array $item_notes = [])
    {
        global $wpdb;

        $ctx = self::load_context($ledger_id);
        if (is_wp_error($ctx)) {
            return $ctx;
        }

        if ((int) ($ctx['parent']['local_ledger_approver_status'] ?? 0) === self::APPROVER_REJECTED) {
            return new WP_Error('tgs_pos_it_rejected', 'Phiếu đã hủy nên không sửa ghi chú được.');
        }

        $now     = current_time('mysql');
        $changed = 0;

        if ($note !== null) {
            self::update_ledger((int) $ctx['parent']['local_ledger_id'], [
                'local_ledger_note' => (string) $note,
                'updated_at'        => $now,
            ]);
            $changed++;
        }

        if (!empty($item_notes)) {
            // Chỉ cho sửa dòng thuộc đúng phiếu này.
            $allowed = array_flip(self::resolve_item_ids($ctx));

            foreach ($item_notes as $item_id => $item_note) {
                $item_id = (int) $item_id;
                if ($item_id <= 0 || !isset($allowed[$item_id])) {
                    continue;
                }

                $wpdb->update(
                    $wpdb->prefix . 'local_ledger_item',
                    ['local_ledger_item_note' => (string) $item_note, 'updated_at' => $now],
                    ['local_ledger_item_id' => $item_id]
                );
                $changed++;
            }
        }

        return ['message' => $changed > 0 ? 'Đã lưu ghi chú.' : 'Không có gì thay đổi.'];
    }

    /* =====================================================================
     * HỖ TRỢ
     * ================================================================== */

    /**
     * Nạp phiếu cha (12/13) + phiếu con + dòng transfer, đồng thời kiểm tra
     * phiếu có đúng là của shop đang đăng nhập không.
     *
     * @return array|WP_Error
     */
    private static function load_context($ledger_id)
    {
        global $wpdb;

        $ledger_id = (int) $ledger_id;
        if ($ledger_id <= 0) {
            return new WP_Error('tgs_pos_it_bad_id', 'Phiếu không hợp lệ.');
        }

        $blog_id = get_current_blog_id();
        $table   = $wpdb->prefix . 'local_ledger';

        $parent = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table}
             WHERE local_ledger_id = %d
               AND local_ledger_type IN (%d, %d)
               AND (is_deleted = 0 OR is_deleted IS NULL)",
            $ledger_id,
            self::type_export(),
            self::type_import()
        ), ARRAY_A);

        if (!$parent) {
            return new WP_Error('tgs_pos_it_not_found', 'Không tìm thấy phiếu nội bộ này.', ['status' => 404]);
        }

        $direction = (int) $parent['local_ledger_type'] === self::type_export() ? 'out' : 'in';

        $transfer_table = $wpdb->prefix . 'transfer_ledger';
        if ($direction === 'out') {
            $transfer = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$transfer_table}
                 WHERE source_ledger_id = %d AND source_blog_id = %d AND transfer_type = %d
                   AND (is_deleted = 0 OR is_deleted IS NULL)
                 ORDER BY transfer_ledger_id DESC LIMIT 1",
                $ledger_id,
                $blog_id,
                self::TRANSFER_TYPE_INTERNAL
            ), ARRAY_A);
        } else {
            $transfer = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$transfer_table}
                 WHERE destination_ledger_id = %d AND destination_blog_id = %d AND transfer_type = %d
                   AND (is_deleted = 0 OR is_deleted IS NULL)
                 ORDER BY transfer_ledger_id DESC LIMIT 1",
                $ledger_id,
                $blog_id,
                self::TRANSFER_TYPE_INTERNAL
            ), ARRAY_A);
        }

        if (!$transfer) {
            return new WP_Error('tgs_pos_it_no_transfer', 'Phiếu này không thuộc shop hiện tại.', ['status' => 403]);
        }

        $child_type = $direction === 'out' ? self::type_sale() : self::type_purchase();
        $child = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table}
             WHERE local_ledger_parent_id = %d AND local_ledger_type = %d
               AND (is_deleted = 0 OR is_deleted IS NULL)
             ORDER BY local_ledger_id DESC LIMIT 1",
            $ledger_id,
            $child_type
        ), ARRAY_A);

        return [
            'parent'    => $parent,
            'child'     => $child ?: null,
            'transfer'  => $transfer,
            'direction' => $direction,
            'partner_blog_id' => $direction === 'out'
                ? (int) $transfer['destination_blog_id']
                : (int) $transfer['source_blog_id'],
        ];
    }

    /**
     * ID các dòng hàng của phiếu.
     *
     * Cột local_ledger_item_id trên local_ledger là mảng JSON id dòng hàng —
     * phiếu cha và phiếu con tự động trỏ tới cùng một danh sách. Dùng nó thay
     * vì lọc theo local_ledger_id để chạy trên khóa chính của bảng item.
     */
    private static function resolve_item_ids(array $ctx)
    {
        $ids = self::decode_item_ids($ctx['parent']['local_ledger_item_id'] ?? '');
        if (!empty($ids)) {
            return $ids;
        }

        // Phiếu cũ chưa kịp ghi JSON: lấy tạm từ phiếu con.
        if (!empty($ctx['child'])) {
            $ids = self::decode_item_ids($ctx['child']['local_ledger_item_id'] ?? '');
            if (!empty($ids)) {
                return $ids;
            }

            global $wpdb;
            $rows = $wpdb->get_col($wpdb->prepare(
                "SELECT local_ledger_item_id FROM {$wpdb->prefix}local_ledger_item
                 WHERE local_ledger_id = %d AND (is_deleted = 0 OR is_deleted IS NULL)",
                (int) $ctx['child']['local_ledger_id']
            ));
            return array_map('intval', $rows ?: []);
        }

        return [];
    }

    /** Dòng hàng kèm thông tin lô, dùng cho duyệt/hủy. */
    private static function load_items_for_write(array $ctx)
    {
        global $wpdb;

        $ids = self::resolve_item_ids($ctx);
        if (empty($ids)) {
            return [];
        }

        $in = implode(',', array_map('intval', $ids));

        return $wpdb->get_results(
            "SELECT local_ledger_item_id, quantity, list_product_lots, is_tracking, local_product_name_id
             FROM {$wpdb->prefix}local_ledger_item
             WHERE local_ledger_item_id IN ({$in})
               AND (is_deleted = 0 OR is_deleted IS NULL)",
            ARRAY_A
        ) ?: [];
    }

    private static function collect_lot_ids(array $items)
    {
        $lots = [];
        foreach ($items as $item) {
            foreach (self::decode_item_ids($item['list_product_lots'] ?? '') as $lot_id) {
                $lots[$lot_id] = true;
            }
        }

        return array_keys($lots);
    }

    /**
     * Mỗi shop giữ một dòng transfer_ledger riêng cho cùng một lần chuyển hàng;
     * hai bên nối nhau bằng cặp (source_blog_id, source_ledger_id).
     */
    private static function sync_transfer_status_to_partner(array $ctx, $status, $user_id, $now)
    {
        global $wpdb;

        $source_blog_id   = (int) ($ctx['transfer']['source_blog_id'] ?? 0);
        $source_ledger_id = (int) ($ctx['transfer']['source_ledger_id'] ?? 0);
        $dest_blog_id     = (int) ($ctx['transfer']['destination_blog_id'] ?? 0);
        $me               = get_current_blog_id();

        $other = $ctx['direction'] === 'in' ? $source_blog_id : $dest_blog_id;
        if ($other <= 0 || $other === $me || $source_ledger_id <= 0) {
            return;
        }

        switch_to_blog($other);

        $data = ['transfer_status' => (int) $status, 'updated_at' => $now];
        if ((int) $status === self::TRANSFER_ACCEPTED) {
            $data['accepted_at'] = $now;
            if ($user_id > 0) {
                $data['accepted_by_user_id'] = (int) $user_id;
            }
        }

        $wpdb->update(
            $wpdb->prefix . 'transfer_ledger',
            $data,
            [
                'source_blog_id'   => $source_blog_id,
                'source_ledger_id' => $source_ledger_id,
                'transfer_type'    => self::TRANSFER_TYPE_INTERNAL,
            ]
        );

        restore_current_blog();
    }

    /* =====================================================================
     * TỰ SINH PHIẾU NHẬN BÊN NƠI NHẬN (khi shop duyệt phiếu XUẤT)
     * ================================================================== */

    /**
     * Nơi nhận cần có phiếu nhận nội bộ (13) + phiếu nhập kho (1) thì mới bấm
     * duyệt nhận được. Nơi xuất duyệt xong là sinh luôn, nhận đủ đúng số lượng
     * đã xuất — shop không có nhu cầu xuất thiếu/xuất lẻ.
     *
     * Chạy sau COMMIT và không ném lỗi ra ngoài: hàng đã trừ kho bên mình rồi,
     * hỏng bước này thì nơi nhận vẫn vào màn "Chờ nhận nội bộ" tạo tay được.
     *
     * @return array|WP_Error
     */
    private static function ensure_destination_receipt(array $ctx)
    {
        global $wpdb;

        $dest_blog_id     = (int) ($ctx['transfer']['destination_blog_id'] ?? 0);
        $source_blog_id   = get_current_blog_id();
        $source_ledger_id = (int) $ctx['parent']['local_ledger_id'];

        if ($dest_blog_id <= 0 || $dest_blog_id === $source_blog_id) {
            return new WP_Error('tgs_pos_it_no_dest', 'Không xác định được nơi nhận.');
        }

        // Dữ liệu nguồn phải gom TRƯỚC khi đổi blog.
        $source_items = self::load_source_items_for_copy($ctx);
        if (empty($source_items)) {
            return new WP_Error('tgs_pos_it_no_items', 'Phiếu không có dòng hàng nào.');
        }

        $source_code = (string) $ctx['parent']['local_ledger_code'];
        $software_source = $ctx['parent']['local_ledger_software_source'] ?? null;
        $total_amount = (float) ($ctx['parent']['local_ledger_total_amount'] ?? 0);

        $result = null;
        switch_to_blog($dest_blog_id);

        try {
            $transfer_table = $wpdb->prefix . 'transfer_ledger';
            $ledger_table   = $wpdb->prefix . 'local_ledger';
            $item_table     = $wpdb->prefix . 'local_ledger_item';

            $dest_transfer = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$transfer_table}
                 WHERE source_blog_id = %d AND source_ledger_id = %d AND transfer_type = %d
                 ORDER BY transfer_ledger_id DESC LIMIT 1",
                $source_blog_id,
                $source_ledger_id,
                self::TRANSFER_TYPE_INTERNAL
            ), ARRAY_A);

            if (!$dest_transfer) {
                throw new Exception('Không tìm thấy bản ghi luân chuyển ở nơi nhận.');
            }

            if (!empty($dest_transfer['destination_ledger_id'])) {
                // Nơi nhận đã có phiếu rồi (duyệt lại, hoặc bên đó vừa tạo tay).
                $result = [
                    'created'   => false,
                    'code'      => '',
                    'ledger_id' => (int) $dest_transfer['destination_ledger_id'],
                ];
                restore_current_blog();

                return $result;
            }

            $now         = current_time('mysql');
            $suffix      = date('ymd') . '-' . strtoupper(substr(uniqid(), -4));
            $parent_code = 'MNB-' . $suffix;
            $child_code  = 'AMN-' . $suffix;

            $wpdb->query('START TRANSACTION');

            $wpdb->insert($ledger_table, [
                'local_ledger_code'  => $parent_code,
                'local_ledger_title' => 'Thông tin phiếu nhận nội bộ ' . $parent_code,
                'local_ledger_type'  => self::type_import(),
                'local_ledger_note'  => "Tự động tạo khi nơi xuất duyệt phiếu xuất kho.\n[Từ phiếu xuất: {$source_code}]",
                'local_ledger_total_amount'    => $total_amount,
                'local_ledger_status'          => self::LEDGER_STATUS_PENDING,
                'local_ledger_approver_status' => self::APPROVER_PENDING,
                'local_ledger_software_source' => $software_source,
                'user_id'    => 0, // hệ thống, không mượn danh người bấm duyệt bên nơi xuất
                'is_deleted' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $parent_id = (int) $wpdb->insert_id;
            if ($parent_id <= 0) {
                throw new Exception('Không tạo được phiếu nhận nội bộ.');
            }

            $wpdb->insert($ledger_table, [
                'local_ledger_code'  => $child_code,
                'local_ledger_title' => 'Nhập tự động từ ' . $parent_code,
                'local_ledger_type'  => self::type_purchase(),
                'local_ledger_note'  => 'Nhập tự động từ phiếu: ' . $parent_code,
                'local_ledger_total_amount'    => $total_amount,
                'local_ledger_parent_id'       => $parent_id,
                'local_ledger_status'          => self::LEDGER_STATUS_PENDING,
                'local_ledger_approver_status' => self::APPROVER_PENDING,
                'local_ledger_software_source' => $software_source,
                'user_id'    => 0,
                'is_deleted' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $child_id = (int) $wpdb->insert_id;
            if ($child_id <= 0) {
                throw new Exception('Không tạo được phiếu nhập kho tự động.');
            }

            $new_item_ids = [];
            foreach ($source_items as $item) {
                $row = $item;
                unset($row['local_ledger_item_id']);
                $row['local_ledger_id'] = $child_id;

                /*
                 * ĐỔI CHIỀU DÒNG HÀNG — KHÔNG ĐƯỢC CHÉP NGUYÊN.
                 *
                 * Tồn kho của shop tính bằng chính cột này: item_type = 1 thì
                 * CỘNG, = 2 thì TRỪ (xem truy vấn actual_stock ở
                 * class-tgs-pos-ajax-product.php). Dòng bên nơi xuất mang
                 * item_type = 2; chép y nguyên sang phiếu nhận thì nơi nhận
                 * duyệt xong bị TRỪ tồn thay vì cộng — hàng về mà kho lại hụt
                 * đúng hai lần số lượng.
                 *
                 * Phiếu bên này là phiếu NHẬP, nên dòng hàng của nó phải là
                 * dòng nhập, khớp với local_ledger_type của phiếu con.
                 */
                $row['local_ledger_item_type'] = self::type_purchase();

                $row['is_deleted']      = 0;
                $row['created_at']      = $now;
                $row['updated_at']      = $now;

                $wpdb->insert($item_table, $row);
                $new_id = (int) $wpdb->insert_id;
                if ($new_id <= 0) {
                    throw new Exception('Không sao chép được dòng hàng sang phiếu nhận.');
                }
                $new_item_ids[] = $new_id;
            }

            $items_json = wp_json_encode($new_item_ids);

            $wpdb->update($ledger_table, ['local_ledger_item_id' => $items_json], ['local_ledger_id' => $parent_id]);
            $wpdb->update($ledger_table, ['local_ledger_item_id' => $items_json], ['local_ledger_id' => $child_id]);

            $wpdb->update($transfer_table, [
                'destination_ledger_id'      => $parent_id,
                'destination_ledger_item_id' => $items_json,
                'updated_at'                 => $now,
            ], ['transfer_ledger_id' => (int) $dest_transfer['transfer_ledger_id']]);

            $wpdb->query('COMMIT');

            $result = ['created' => true, 'code' => $parent_code, 'ledger_id' => $parent_id, 'items' => $items_json];
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            $result = new WP_Error('tgs_pos_it_dest_failed', $e->getMessage());
        }

        restore_current_blog();

        // Nơi xuất cũng phải biết phiếu bên kia là phiếu nào.
        if (!is_wp_error($result) && !empty($result['created'])) {
            $wpdb->update(
                $wpdb->prefix . 'transfer_ledger',
                [
                    'destination_ledger_id'      => (int) $result['ledger_id'],
                    'destination_ledger_item_id' => $result['items'],
                    'updated_at'                 => current_time('mysql'),
                ],
                ['transfer_ledger_id' => (int) $ctx['transfer']['transfer_ledger_id']]
            );
        }

        return $result;
    }

    /**
     * Bản sao dòng hàng để dựng phiếu nhận bên nơi nhận.
     *
     * Chỉ chép các cột mô tả hàng hóa. Cố tình bỏ batch_id / pp_item_id /
     * selling_policy_id: chúng trỏ tới bản ghi cục bộ của shop này, mang sang
     * blog khác là trỏ nhầm hàng.
     */
    private static function load_source_items_for_copy(array $ctx)
    {
        global $wpdb;

        $ids = self::resolve_item_ids($ctx);
        if (empty($ids)) {
            return [];
        }

        $columns = [
            'local_ledger_item_note',
            'local_ledger_item_type',
            'local_product_name_id',
            'global_product_name_id',
            'local_ledger_item_product_name_cache',
            'local_ledger_item_barcode_cache',
            'local_product_sku',
            'quantity',
            'price',
            'local_ledger_item_unit_quantity',
            'local_ledger_item_unit_ratio',
            'local_ledger_item_unit_name',
            'local_ledger_item_total_weight_kg',
            'local_ledger_item_discount',
            'local_ledger_item_discount_type',
            'local_ledger_item_discount_amount',
            'local_ledger_item_tax_percent',
            'local_ledger_item_tax_amount',
            'local_ledger_item_gift_type',
            'local_ledger_item_doc_quantity',
            'local_ledger_item_software_source',
            'local_ledger_item_warehouse_zone',
            'list_product_lots',
            'lot_code',
            'exp_date',
            'is_tracking',
            'supplier_id',
        ];

        $in     = implode(',', array_map('intval', $ids));
        $select = implode(', ', $columns);

        return $wpdb->get_results(
            "SELECT local_ledger_item_id, {$select}
             FROM {$wpdb->prefix}local_ledger_item
             WHERE local_ledger_item_id IN ({$in})
               AND (is_deleted = 0 OR is_deleted IS NULL)
             ORDER BY local_ledger_item_id ASC",
            ARRAY_A
        ) ?: [];
    }

    /* =====================================================================
     * TIỆN ÍCH NHỎ
     * ================================================================== */

    private static function update_ledger($ledger_id, array $data)
    {
        global $wpdb;

        return $wpdb->update($wpdb->prefix . 'local_ledger', $data, ['local_ledger_id' => (int) $ledger_id]);
    }

    private static function lots_table()
    {
        // Bảng lô dùng chung toàn hệ thống, luôn là wp_ chứ không theo prefix site.
        return defined('TGS_TABLE_GLOBAL_PRODUCT_LOTS') ? TGS_TABLE_GLOBAL_PRODUCT_LOTS : 'wp_global_product_lots';
    }

    /** Đọc cột JSON dạng mảng id, trả về mảng số nguyên đã lọc trùng. */
    private static function decode_item_ids($raw)
    {
        if (is_array($raw)) {
            $list = $raw;
        } else {
            $raw = trim((string) $raw);
            if ($raw === '' || $raw === 'null') {
                return [];
            }
            $list = json_decode($raw, true);
        }

        if (!is_array($list)) {
            return [];
        }

        $ids = [];
        foreach ($list as $value) {
            $id = (int) $value;
            if ($id > 0) {
                $ids[$id] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * Nhận cả Y-m-d (giao diện gửi lên) lẫn d/m/Y (người dùng gõ tay), trả về
     * Y-m-d. Ngày không có thật (31/02) coi như không lọc.
     */
    private static function sanitize_date($value)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            list(, $y, $mo, $d) = $m;
        } elseif (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $value, $m)) {
            list(, $d, $mo, $y) = $m;
        } else {
            return '';
        }

        return checkdate((int) $mo, (int) $d, (int) $y)
            ? sprintf('%04d-%02d-%02d', $y, $mo, $d)
            : '';
    }

    /**
     * Ghi nhật ký thao tác. Dùng logger của POS nếu có, không thì thôi —
     * thiếu log không được phép làm hỏng việc duyệt phiếu.
     */
    private static function log(array $ctx, $action, $note, array $extra)
    {
        if (!class_exists('TGS_POS_Activity_Logger')) {
            return;
        }

        $payload = array_merge($extra, [
            'ledger_id'   => (int) $ctx['parent']['local_ledger_id'],
            'ledger_code' => (string) $ctx['parent']['local_ledger_code'],
            'direction'   => $ctx['direction'],
            'partner_blog_id' => (int) $ctx['partner_blog_id'],
            'note'        => (string) $note,
        ]);

        try {
            TGS_POS_Activity_Logger::instance()->log('internal_transfer_' . $action, $payload);
        } catch (Exception $e) {
            // bỏ qua
        }
    }

    /**
     * Ghi nhật ký JSONL (kênh 'transfer') cho HÀNH ĐỘNG CỦA SHOP — để màn "Nhật ký thay đổi"
     * hiển thị đủ cả 2 phía (HTsoft đồng bộ + shop duyệt/hủy). Không tạo bảng DB.
     */
    private static function jsonl_log(array $ctx, $event, array $extra = [])
    {
        if (!class_exists('TGS_POS_Jsonl_Log')) {
            return;
        }
        $partner = '';
        $pblog = (int) ($ctx['partner_blog_id'] ?? 0);
        if ($pblog > 0) {
            $info = self::get_sites_info([$pblog]);
            $partner = (string) ($info[$pblog]['name'] ?? '');
        }
        TGS_POS_Jsonl_Log::write('transfer', array_merge([
            'event'     => $event,
            'actor'     => 'shop', // do nhân viên shop thao tác trên BTsoft
            'pckcode'   => (string) ($ctx['parent']['local_ledger_code_source'] ?? ''),
            'code'      => (string) ($ctx['parent']['local_ledger_code'] ?? ''),
            'direction' => (string) ($ctx['direction'] ?? ''),
            'partner'   => $partner !== '' ? $partner : 'Chưa xác định',
            'by'        => (string) (wp_get_current_user()->display_name ?? ''),
        ], $extra));
    }
}
