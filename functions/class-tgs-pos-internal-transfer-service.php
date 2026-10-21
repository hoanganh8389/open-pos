<?php

/**
 * Dịch vụ "Phiếu nội bộ" (chuyển kho) cho POS — đọc / ghi PHIẾU CHUYỂN KHO GLOBAL (wp_global_transfer).
 *
 * Một lần chuyển kho = MỘT phiếu cho cả hai đầu (không còn phiếu cha 12/13 + phiếu con nhập/xuất, không còn
 * transfer_ledger từng website). Bên ĐI duyệt xuất → tồn bên đi trừ; bên ĐẾN duyệt nhận → tồn bên đến cộng.
 * Mọi thao tác đi qua TGS_Global_Transfer (tgs_shop_management) để tồn hai bên luôn tự đúng.
 *
 * "Đề nghị điều chuyển" (pos-transfer-request) là màn KHÁC: chỉ là đơn đề nghị, không đụng tồn.
 *
 * Khoá 'ledger_id' trong dữ liệu trả về = transfer_id (giữ tên khoá cũ để giao diện POS không phải đổi).
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Internal_Transfer_Service
{
    const DEFAULT_PER_PAGE = 20;
    const MAX_PER_PAGE     = 100;

    /* =====================================================================
     * NỀN
     * ================================================================== */

    private static function ready()
    {
        if (!class_exists('TGS_Global_Transfer') || !TGS_Global_Transfer::ready()) {
            return new WP_Error('tgs_pos_it_unavailable', 'Chưa có bảng chuyển kho global — cập nhật plugin TGS Shop Management.', ['status' => 500]);
        }
        return true;
    }

    /**
     * Điều kiện "phiếu của shop này" + lọc trạng thái theo phía.
     * Bên đến chỉ thấy phiếu bên đi đã duyệt xuất.
     *
     * @return array [sql, args]
     */
    private static function scope_sql($blog_id, $direction, $status)
    {
        $out = 't.from_blog_id = %d';
        $in  = '(t.to_blog_id = %d AND t.export_status = 1)';
        $st_out = '';
        $st_in  = '';
        if ($status === 'pending') {
            $st_out = ' AND t.export_status = 0';
            $st_in  = ' AND t.import_status = 0';
        } elseif ($status === 'approved') {
            $st_out = ' AND t.export_status = 1 AND t.import_status <> 2';
            $st_in  = ' AND t.import_status = 1';
        } elseif ($status === 'rejected') {
            $st_out = ' AND t.import_status = 2';
            $st_in  = ' AND t.import_status = 2';
        }
        if ($direction === 'out') {
            return ["({$out}{$st_out})", [$blog_id]];
        }
        if ($direction === 'in') {
            return ["({$in}{$st_in})", [$blog_id]];
        }
        return ["(({$out}{$st_out}) OR ({$in}{$st_in}))", [$blog_id, $blog_id]];
    }

    /** where + args chung cho danh sách / báo cáo. */
    private static function build_where(array $args, $blog_id)
    {
        global $wpdb;
        $direction = in_array(($args['direction'] ?? 'all'), ['in', 'out'], true) ? $args['direction'] : 'all';
        $status    = (string) ($args['status'] ?? 'all');
        list($scope, $params) = self::scope_sql($blog_id, $direction, $status);
        $where = ['t.is_deleted = 0', $scope];

        $date_from = self::sanitize_date($args['date_from'] ?? '');
        $date_to   = self::sanitize_date($args['date_to'] ?? '');
        if ($date_from !== '') {
            $where[]  = 't.doc_date >= %s';
            $params[] = $date_from;
        }
        if ($date_to !== '') {
            $where[]  = 't.doc_date <= %s';
            $params[] = $date_to;
        }

        $search = trim((string) ($args['search'] ?? ''));
        if ($search !== '') {
            $like   = '%' . $wpdb->esc_like($search) . '%';
            $clause = 't.transfer_code LIKE %s OR t.source_ref LIKE %s OR t.note LIKE %s OR t.from_zone LIKE %s OR t.to_zone LIKE %s';
            array_push($params, $like, $like, $like, $like, $like);
            $blog_ids = self::find_blog_ids_by_name($search);
            if ($blog_ids) {
                $in = implode(',', array_map('intval', $blog_ids));
                $clause .= " OR t.from_blog_id IN ({$in}) OR t.to_blog_id IN ({$in})";
            }
            $where[] = '(' . $clause . ')';
        }

        return [implode(' AND ', $where), $params];
    }

    /* =====================================================================
     * DANH SÁCH
     * ================================================================== */

    /**
     * @param array $args direction|status|search|date_from|date_to|page|per_page
     */
    public static function get_list(array $args = [])
    {
        global $wpdb;

        $ok = self::ready();
        if (is_wp_error($ok)) {
            return ['items' => [], 'pagination' => self::pagination(1, self::DEFAULT_PER_PAGE, 0), 'summary' => self::empty_summary()];
        }

        $blog_id  = get_current_blog_id();
        $T        = TGS_Global_Transfer::table();
        $page     = max(1, (int) ($args['page'] ?? 1));
        $per_page = max(5, min(self::MAX_PER_PAGE, (int) ($args['per_page'] ?? self::DEFAULT_PER_PAGE) ?: self::DEFAULT_PER_PAGE));

        list($where, $params) = self::build_where($args, $blog_id);

        $total  = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$T} t WHERE {$where}", ...$params));
        $pages  = $total > 0 ? (int) ceil($total / $per_page) : 1;
        $page   = min($page, max(1, $pages));
        $offset = ($page - 1) * $per_page;

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT t.* FROM {$T} t WHERE {$where} ORDER BY t.doc_date DESC, t.transfer_id DESC LIMIT %d OFFSET %d",
            ...array_merge($params, [$per_page, $offset])
        ), ARRAY_A) ?: [];

        $line_counts = self::line_counts(array_column($rows, 'transfer_id'));
        $sites = self::get_sites_info(self::partner_ids($rows, $blog_id));

        $items = [];
        foreach ($rows as $row) {
            $items[] = self::header($row, $sites, $line_counts[(int) $row['transfer_id']] ?? 0);
        }

        return [
            'items'      => $items,
            'pagination' => self::pagination($page, $per_page, $total),
            'summary'    => self::get_summary($blog_id),
        ];
    }

    private static function pagination($page, $per_page, $total)
    {
        $pages  = $total > 0 ? (int) ceil($total / $per_page) : 1;
        $offset = ($page - 1) * $per_page;
        return [
            'page'     => $page,
            'per_page' => $per_page,
            'total'    => $total,
            'pages'    => max(1, $pages),
            'from'     => $total > 0 ? $offset + 1 : 0,
            'to'       => min($offset + $per_page, $total),
        ];
    }

    private static function empty_summary()
    {
        return ['in_total' => 0, 'in_pending' => 0, 'out_total' => 0, 'out_pending' => 0];
    }

    /** Đếm cho mấy ô tổng hợp đầu trang. */
    private static function get_summary($blog_id)
    {
        global $wpdb;
        $T = TGS_Global_Transfer::table();
        $r = $wpdb->get_row($wpdb->prepare(
            "SELECT
                SUM(t.from_blog_id = %d) AS out_total,
                SUM(t.from_blog_id = %d AND t.export_status = 0) AS out_pending,
                SUM(t.to_blog_id = %d AND t.export_status = 1) AS in_total,
                SUM(t.to_blog_id = %d AND t.export_status = 1 AND t.import_status = 0) AS in_pending
             FROM {$T} t
             WHERE t.is_deleted = 0 AND (t.from_blog_id = %d OR t.to_blog_id = %d)",
            $blog_id, $blog_id, $blog_id, $blog_id, $blog_id, $blog_id
        ), ARRAY_A) ?: [];
        $out = self::empty_summary();
        foreach ($out as $k => $v) {
            $out[$k] = (int) ($r[$k] ?? 0);
        }
        return $out;
    }

    /** [transfer_id => [lines, qty]] */
    private static function line_counts(array $ids)
    {
        global $wpdb;
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        $I = TGS_Global_Transfer::item_table();
        $rows = $wpdb->get_results(
            "SELECT transfer_id, COUNT(*) AS n FROM {$I} WHERE is_deleted = 0 AND transfer_id IN (" . implode(',', $ids) . ") GROUP BY transfer_id",
            ARRAY_A
        ) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['transfer_id']] = (int) $r['n'];
        }
        return $out;
    }

    private static function partner_ids(array $rows, $blog_id)
    {
        $ids = [];
        foreach ($rows as $r) {
            $ids[] = (int) $r['from_blog_id'] === (int) $blog_id ? (int) $r['to_blog_id'] : (int) $r['from_blog_id'];
        }
        return array_values(array_unique(array_filter($ids)));
    }

    /* =====================================================================
     * TRẠNG THÁI THEO PHÍA
     * ================================================================== */

    /** 'out' khi shop đang xem là bên đi, 'in' khi là bên đến (phiếu cùng website: coi là bên đi). */
    private static function side(array $t, $blog_id = null)
    {
        $blog_id = $blog_id === null ? get_current_blog_id() : (int) $blog_id;
        return (int) $t['from_blog_id'] === $blog_id ? 'out' : 'in';
    }

    private static function resolve_state(array $t, $side)
    {
        $exp = (int) $t['export_status'];
        $imp = (int) $t['import_status'];

        if ($side === 'out') {
            if ($exp === 0) {
                return ['key' => 'pending', 'label' => 'Chờ duyệt xuất', 'tone' => 'warning', 'hint' => 'Phiếu chưa duyệt xuất nên hàng chưa ra khỏi tồn kho.'];
            }
            if ($imp === 2) {
                return ['key' => 'rejected', 'label' => 'Bên nhận từ chối', 'tone' => 'danger', 'hint' => 'Bên nhận từ chối nên hàng được tính lại vào tồn kho bên xuất.' . (!empty($t['reject_reason']) ? ' Lý do: ' . $t['reject_reason'] : '')];
            }
            if ($imp === 1) {
                return ['key' => 'approved', 'label' => 'Đã giao xong', 'tone' => 'success', 'hint' => 'Đã xuất và bên nhận đã nhận hàng.'];
            }
            return ['key' => 'approved', 'label' => 'Đã xuất · chờ nhận', 'tone' => 'info', 'hint' => 'Đã trừ tồn kho bên xuất; bên nhận chưa duyệt nhận (hàng đang đi đường).'];
        }

        if ($imp === 2) {
            return ['key' => 'rejected', 'label' => 'Đã từ chối', 'tone' => 'danger', 'hint' => 'Đã từ chối nhận, hàng không vào tồn kho shop.' . (!empty($t['reject_reason']) ? ' Lý do: ' . $t['reject_reason'] : '')];
        }
        if ($imp === 1) {
            return ['key' => 'approved', 'label' => 'Đã nhận', 'tone' => 'success', 'hint' => 'Đã nhận, tồn kho shop đã cộng.'];
        }
        return ['key' => 'pending', 'label' => 'Chờ nhận', 'tone' => 'warning', 'hint' => 'Bên xuất đã gửi; shop chưa duyệt nhận nên hàng chưa vào tồn kho.'];
    }

    private static function header(array $t, array $sites, $line_count, $total_qty = null)
    {
        $side    = self::side($t);
        $partner = $side === 'out' ? (int) $t['to_blog_id'] : (int) $t['from_blog_id'];
        $state   = self::resolve_state($t, $side);
        $exp     = (int) $t['export_status'];
        $imp     = (int) $t['import_status'];
        $my_zone = $side === 'out' ? (string) $t['from_zone'] : (string) $t['to_zone'];
        $p_zone  = $side === 'out' ? (string) $t['to_zone'] : (string) $t['from_zone'];
        $p_name  = $partner > 0
            ? ($sites[$partner]['name'] ?? ('Đơn vị #' . $partner))
            : TGS_Global_Transfer::blog_name(0, (string) ($side === 'out' ? $t['to_branch_code'] : $t['from_branch_code']));

        return [
            'ledger_id'       => (int) $t['transfer_id'],
            'code'            => (string) $t['transfer_code'],
            'code_source'     => (string) ($t['source_ref'] ?? ''),
            'title'           => (string) ($t['note'] ?? ''),
            'direction'       => $side,
            'direction_label' => $side === 'in' ? 'Nhận về' : 'Xuất đi',
            'flow'            => self::flow_label($side, $sites[$partner] ?? null),
            'partner_blog_id' => $partner,
            'partner_name'    => $p_name . ($p_zone !== '' ? ' · ' . $p_zone : ''),
            'partner_code'    => $sites[$partner]['code'] ?? '',
            'partner_role'    => $sites[$partner]['role_label'] ?? '',
            'my_zone'         => $my_zone,
            'ticket_date'     => self::format_date($t['doc_date'] ?? '', $t['created_at'] ?? ''),
            'note'            => (string) ($t['note'] ?? ''),
            'total_amount'    => (float) ($t['total_amount'] ?? 0),
            'line_count'      => (int) $line_count,
            'total_quantity'  => $total_qty === null ? (float) ($t['total_qty'] ?? 0) : (float) $total_qty,
            'export_status'   => $exp,
            'import_status'   => $imp,
            'state'           => $state['key'],
            'state_label'     => $state['label'],
            'state_tone'      => $state['tone'],
            'state_hint'      => $state['hint'],
            'can_approve'     => $state['key'] === 'pending',
            // Hủy (cổng mật khẩu): bên đi xoá phiếu khi bên nhận chưa nhận; bên đến từ chối nhận.
            'can_reject'      => $side === 'out' ? $imp !== 1 : $imp !== 2,
            // Khôi phục: phiếu nhận đã từ chối → nhận lại.
            'can_restore'     => $side === 'in' && $imp === 2,
            // Quay lại chờ duyệt: bên đi bỏ duyệt xuất (khi chưa nhận); bên đến bỏ duyệt nhận.
            'can_unapprove'   => $side === 'out' ? ($exp === 1 && $imp === 0) : $imp === 1,
            'can_edit_note'   => true,
            'action_label'    => $state['key'] === 'pending' ? ($side === 'in' ? 'Duyệt nhận hàng' : 'Duyệt xuất hàng') : '',
        ];
    }

    /* =====================================================================
     * BÁO CÁO DÒNG HÀNG
     * ================================================================== */

    public static function get_report(array $args = [])
    {
        global $wpdb;

        $empty = ['rows' => [], 'totals' => ['lines' => 0, 'quantity' => 0.0, 'amount' => 0.0], 'pagination' => self::pagination(1, 50, 0)];
        if (is_wp_error(self::ready())) {
            return $empty;
        }

        $blog_id  = (int) get_current_blog_id();
        $T        = TGS_Global_Transfer::table();
        $I        = TGS_Global_Transfer::item_table();
        $page     = max(1, (int) ($args['page'] ?? 1));
        $per_page = min(self::MAX_PER_PAGE, max(5, (int) ($args['per_page'] ?? 50)));

        list($where, $params) = self::build_where($args, $blog_id);

        $total  = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$T} t WHERE {$where}", ...$params));
        $pages  = max(1, (int) ceil($total / $per_page));
        $page   = min($page, $pages);
        $offset = ($page - 1) * $per_page;

        $tickets = $wpdb->get_results($wpdb->prepare(
            "SELECT t.* FROM {$T} t WHERE {$where} ORDER BY t.doc_date DESC, t.transfer_id DESC LIMIT %d OFFSET %d",
            ...array_merge($params, [$per_page, $offset])
        ), ARRAY_A) ?: [];
        if (!$tickets) {
            $empty['pagination'] = self::pagination($page, $per_page, $total);
            return $empty;
        }

        $ids = implode(',', array_map('intval', array_column($tickets, 'transfer_id')));
        $items_by = [];
        foreach ($wpdb->get_results("SELECT * FROM {$I} WHERE is_deleted = 0 AND transfer_id IN ({$ids}) ORDER BY line_no, item_id", ARRAY_A) ?: [] as $it) {
            $items_by[(int) $it['transfer_id']][] = $it;
        }
        $sites = self::get_sites_info(self::partner_ids($tickets, $blog_id));

        $rows = [];
        $total_quantity = 0.0;
        $total_amount = 0.0;
        foreach ($tickets as $t) {
            $h = self::header($t, $sites, 0);
            foreach ($items_by[(int) $t['transfer_id']] ?? [] as $it) {
                $qty    = (float) $it['quantity'];
                $amount = (float) $it['amount'];
                $total_quantity += $qty;
                $total_amount += $amount;
                $rows[] = [
                    'ticket_date'     => self::format_report_date($t['doc_date'] ?? '', $t['created_at'] ?? ''),
                    'code'            => (string) $t['transfer_code'],
                    'direction'       => $h['direction'],
                    'direction_label' => $h['direction'] === 'out' ? 'Xuất kho' : 'Nhập kho',
                    'partner'         => $h['partner_name'],
                    'state'           => $h['state'],
                    'state_label'     => $h['state_label'],
                    'sku'             => (string) $it['sku'],
                    'name'            => (string) $it['product_name'],
                    'unit'            => (string) $it['unit_name'],
                    'quantity'        => $qty,
                    'price'           => (float) $it['price'],
                    'amount'          => $amount,
                    'document_code'   => (string) ($t['source_ref'] ?? ''),
                    'lot_code'        => (string) ($it['lot_code'] ?? ''),
                    'exp_date'        => self::format_report_date($it['exp_date'] ?? ''),
                    'ticket_note'     => (string) ($t['note'] ?? ''),
                    'item_note'       => (string) ($it['note'] ?? ''),
                ];
            }
        }

        return [
            'rows'       => $rows,
            'totals'     => ['lines' => count($rows), 'quantity' => $total_quantity, 'amount' => $total_amount],
            'pagination' => self::pagination($page, $per_page, $total),
        ];
    }

    /* =====================================================================
     * CHI TIẾT
     * ================================================================== */

    /** @return array|WP_Error */
    public static function get_detail($ledger_id)
    {
        $t = self::load($ledger_id);
        if (is_wp_error($t)) {
            return $t;
        }

        $items = [];
        $qty   = 0.0;
        foreach ((array) $t['items'] as $it) {
            $lots = json_decode((string) ($it['lot_ids'] ?? ''), true);
            $qty += (float) $it['quantity'];
            $items[] = [
                'item_id'        => (int) $it['item_id'],
                'sku'            => (string) $it['sku'],
                'name'           => (string) $it['product_name'],
                'unit'           => (string) $it['unit_name'],
                'quantity'       => (float) $it['quantity'],
                'received_qty'   => $it['received_qty'] === null ? null : (float) $it['received_qty'],
                'price'          => (float) $it['price'],
                'amount'         => (float) $it['amount'],
                'note'           => (string) ($it['note'] ?? ''),
                'warehouse_zone' => self::side($t) === 'out' ? (string) $t['from_zone'] : (string) $t['to_zone'],
                'lot_code'       => (string) ($it['lot_code'] ?? ''),
                'exp_date'       => self::format_date($it['exp_date'] ?? ''),
                'lot_count'      => is_array($lots) ? count($lots) : 0,
                'is_tracking'    => (int) ($it['is_tracking'] ?? 0) === 1,
                'is_gift'        => (int) ($it['is_gift'] ?? 0) === 1,
            ];
        }

        $sites = self::get_sites_info([self::side($t) === 'out' ? (int) $t['to_blog_id'] : (int) $t['from_blog_id']]);

        return [
            'ticket' => self::header($t, $sites, count($items), $qty),
            'items'  => $items,
        ];
    }

    /* =====================================================================
     * THAO TÁC — mọi thay đổi tồn đi qua TGS_Global_Transfer
     * ================================================================== */

    /** Duyệt: bên đi = duyệt xuất (trừ tồn), bên đến = duyệt nhận (cộng tồn). */
    public static function approve($ledger_id, $note = '')
    {
        $t = self::load($ledger_id);
        if (is_wp_error($t)) {
            return $t;
        }
        $side = self::side($t);

        if ($side === 'out') {
            if ((int) $t['export_status'] === 1) {
                return new WP_Error('tgs_pos_it_state', 'Phiếu đã duyệt xuất rồi.');
            }
            $res = TGS_Global_Transfer::approve_export((int) $t['transfer_id']);
            $msg = 'Đã duyệt xuất — tồn kho shop đã trừ, bên nhận thấy phiếu chờ nhận.';
        } else {
            if ((int) $t['import_status'] === 1) {
                return new WP_Error('tgs_pos_it_state', 'Phiếu đã nhận rồi.');
            }
            $res = TGS_Global_Transfer::approve_import((int) $t['transfer_id']);
            $msg = 'Đã duyệt nhận — tồn kho shop đã cộng.';
        }
        if (is_wp_error($res)) {
            return $res;
        }

        self::log($t, 'approve', $note);
        self::jsonl_log($t, 'shop_approved', $note !== '' ? ['note' => $note] : []);
        return ['message' => $msg, 'warnings' => []];
    }

    /** Hủy (cổng mật khẩu ở AJAX): bên đi xoá mềm phiếu (tồn trả lại); bên đến từ chối nhận. */
    public static function reject($ledger_id, $reason)
    {
        $t = self::load($ledger_id);
        if (is_wp_error($t)) {
            return $t;
        }
        $id = (int) $t['transfer_id'];

        if (self::side($t) === 'out') {
            if ((int) $t['import_status'] === 1) {
                return new WP_Error('tgs_pos_it_state', 'Bên nhận đã nhận hàng — bên nhận phải quay lại chờ duyệt trước khi hủy phiếu.');
            }
            $res = TGS_Global_Transfer::delete($id);
            $msg = 'Đã hủy phiếu chuyển kho' . ((int) $t['export_status'] === 1 ? ' — tồn kho đã trả lại shop.' : '.');
        } else {
            if ((int) $t['import_status'] === 1) {
                $back = TGS_Global_Transfer::unapprove_import($id);
                if (is_wp_error($back)) {
                    return $back;
                }
            }
            $res = TGS_Global_Transfer::reject_import($id, $reason);
            $msg = 'Đã từ chối nhận — hàng không tính vào tồn kho shop, bên xuất được trả lại tồn.';
        }
        if (is_wp_error($res)) {
            return $res;
        }

        self::log($t, 'reject', $reason);
        self::jsonl_log($t, 'shop_rejected', ['reason' => $reason]);
        return ['message' => $msg, 'warnings' => []];
    }

    /** Khôi phục phiếu NHẬN đã từ chối → nhận lại (cộng tồn). */
    public static function restore($ledger_id)
    {
        $t = self::load($ledger_id);
        if (is_wp_error($t)) {
            return $t;
        }
        if (self::side($t) !== 'in' || (int) $t['import_status'] !== 2) {
            return new WP_Error('tgs_pos_it_state', 'Chỉ khôi phục được phiếu nhận đã từ chối.');
        }
        $res = TGS_Global_Transfer::approve_import((int) $t['transfer_id']);
        if (is_wp_error($res)) {
            return $res;
        }
        self::log($t, 'restore', 'Khôi phục phiếu đã từ chối');
        self::jsonl_log($t, 'shop_restored');
        return ['message' => 'Đã khôi phục — phiếu về ĐÃ NHẬN, tồn kho shop đã cộng.', 'warnings' => []];
    }

    /** Quay lại chờ duyệt: bên đi bỏ duyệt xuất (khi chưa nhận), bên đến bỏ duyệt nhận. */
    public static function unapprove($ledger_id)
    {
        $t = self::load($ledger_id);
        if (is_wp_error($t)) {
            return $t;
        }
        if (self::side($t) === 'out') {
            $res = TGS_Global_Transfer::unapprove_export((int) $t['transfer_id']);
            $msg = 'Đã đưa phiếu về CHỜ DUYỆT XUẤT — hàng trả lại tồn kho shop.';
        } else {
            $res = TGS_Global_Transfer::unapprove_import((int) $t['transfer_id']);
            $msg = 'Đã đưa phiếu về CHỜ NHẬN — hàng tạm ra khỏi tồn kho shop.';
        }
        if (is_wp_error($res)) {
            return $res;
        }
        self::log($t, 'unapprove', 'Quay lại chờ duyệt');
        self::jsonl_log($t, 'shop_unapproved');
        return ['message' => $msg, 'warnings' => []];
    }

    /**
     * Ghi chú phiếu và/hoặc từng dòng (không đụng tồn).
     * @param array $item_notes [item_id => note]
     */
    public static function save_notes($ledger_id, $note = null, array $item_notes = [])
    {
        global $wpdb;

        $t = self::load($ledger_id);
        if (is_wp_error($t)) {
            return $t;
        }
        $changed = 0;
        $now = current_time('mysql');

        if ($note !== null) {
            $wpdb->update(TGS_Global_Transfer::table(), ['note' => (string) $note, 'updated_at' => $now, 'updated_by' => get_current_user_id()], ['transfer_id' => (int) $t['transfer_id']]);
            $changed++;
        }
        foreach ($item_notes as $item_id => $item_note) {
            $n = $wpdb->update(
                TGS_Global_Transfer::item_table(),
                ['note' => mb_substr((string) $item_note, 0, 500), 'updated_at' => $now],
                ['item_id' => (int) $item_id, 'transfer_id' => (int) $t['transfer_id'], 'is_deleted' => 0]
            );
            $changed += (int) $n;
        }

        return ['message' => $changed > 0 ? 'Đã lưu ghi chú.' : 'Không có gì thay đổi.'];
    }

    /* =====================================================================
     * HỖ TRỢ
     * ================================================================== */

    /** Nạp phiếu + kiểm phiếu thuộc shop đang đăng nhập. @return array|WP_Error */
    private static function load($ledger_id)
    {
        $ok = self::ready();
        if (is_wp_error($ok)) {
            return $ok;
        }
        $t = TGS_Global_Transfer::get((int) $ledger_id);
        if (!$t || (int) $t['is_deleted'] === 1) {
            return new WP_Error('tgs_pos_it_404', 'Không tìm thấy phiếu chuyển kho.', ['status' => 404]);
        }
        $me = get_current_blog_id();
        $mine = (int) $t['from_blog_id'] === $me || ((int) $t['to_blog_id'] === $me && (int) $t['export_status'] === 1);
        if (!$mine) {
            return new WP_Error('tgs_pos_it_forbidden', 'Phiếu này không thuộc shop đang đăng nhập.', ['status' => 403]);
        }
        return $t;
    }

    /** Website có tên khớp từ khoá (để tìm theo tên nơi đối ứng). */
    private static function find_blog_ids_by_name($keyword)
    {
        $needle = self::normalize_for_search($keyword);
        if ($needle === '') {
            return [];
        }
        $out = [];
        foreach (get_sites(['number' => 0, 'deleted' => 0, 'fields' => 'ids']) as $id) {
            if (strpos(self::normalize_for_search((string) get_blog_option((int) $id, 'blogname')), $needle) !== false) {
                $out[] = (int) $id;
            }
        }
        return $out;
    }

    private static function normalize_for_search($value)
    {
        $value = function_exists('remove_accents') ? remove_accents((string) $value) : (string) $value;
        return trim(mb_strtolower($value));
    }

    /**
     * Tên + vai trò (kho / shop / chi nhánh / tổng) + mã kho của các blog.
     * Đọc thẳng site option của tgs-multisite-hierarchy để màn hình không chết khi plugin đó tắt.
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

        $codes = [];
        if ($wpdb->get_var("SHOW COLUMNS FROM {$wpdb->blogs} LIKE 'tgs_site_code'")) {
            $rows = $wpdb->get_results("SELECT blog_id, tgs_site_code FROM {$wpdb->blogs} WHERE blog_id IN (" . implode(',', $blog_ids) . ")", ARRAY_A) ?: [];
            foreach ($rows as $row) {
                $codes[(int) $row['blog_id']] = trim((string) $row['tgs_site_code']);
            }
        }

        $out = [];
        foreach ($blog_ids as $blog_id) {
            $info = $hierarchy['sites'][$blog_id] ?? [];
            $name = isset($info['name']) && $info['name'] !== '' ? (string) $info['name'] : (string) get_blog_option($blog_id, 'blogname');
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

    private static function hierarchy_data()
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $key  = defined('TGS_HIERARCHY_OPTION_KEY') ? TGS_HIERARCHY_OPTION_KEY : 'tgs_multisite_hierarchy_data';
        $raw  = get_site_option($key, '{}');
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

    /** Câu mô tả luồng hàng — thứ nhân viên shop đọc đầu tiên. */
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

    /** Ngày theo định dạng WordPress (Cài đặt → Chung). */
    private static function format_date($date, $fallback = '')
    {
        $raw = trim((string) $date);
        if ($raw === '' || $raw === '0000-00-00') {
            $raw = trim((string) $fallback);
        }
        $timestamp = $raw !== '' ? strtotime($raw) : false;
        return $timestamp ? date_i18n(get_option('date_format', 'd/m/Y'), $timestamp) : '';
    }

    /** Định dạng cố định cho bảng báo cáo POS. */
    private static function format_report_date($date, $fallback = '')
    {
        $raw = trim((string) $date);
        if ($raw === '' || $raw === '0000-00-00') {
            $raw = trim((string) $fallback);
        }
        $timestamp = $raw !== '' ? strtotime($raw) : false;
        return $timestamp ? wp_date('d/m/Y', $timestamp) : '';
    }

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
        return checkdate((int) $mo, (int) $d, (int) $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : '';
    }

    /** Nhật ký thao tác (logger POS nếu có — thiếu log không được làm hỏng việc duyệt). */
    private static function log(array $t, $action, $note)
    {
        if (!class_exists('TGS_POS_Activity_Logger')) {
            return;
        }
        try {
            TGS_POS_Activity_Logger::instance()->log('internal_transfer_' . $action, [
                'transfer_id'   => (int) $t['transfer_id'],
                'transfer_code' => (string) $t['transfer_code'],
                'direction'     => self::side($t),
                'note'          => (string) $note,
            ]);
        } catch (Exception $e) {
            // bỏ qua
        }
    }

    /** Nhật ký JSONL kênh 'transfer' cho màn "Nhật ký chuyển kho". */
    private static function jsonl_log(array $t, $event, array $extra = [])
    {
        if (!class_exists('TGS_POS_Jsonl_Log')) {
            return;
        }
        $side    = self::side($t);
        $partner = (int) ($side === 'out' ? $t['to_blog_id'] : $t['from_blog_id']);
        $info    = self::get_sites_info([$partner]);
        TGS_POS_Jsonl_Log::write('transfer', array_merge([
            'event'     => $event,
            'actor'     => 'shop',
            'pckcode'   => (string) ($t['source_ref'] ?? ''),
            'code'      => (string) $t['transfer_code'],
            'direction' => $side,
            'partner'   => (string) ($info[$partner]['name'] ?? 'Chưa xác định'),
            'by'        => (string) (wp_get_current_user()->display_name ?? ''),
        ], $extra));
    }
}
