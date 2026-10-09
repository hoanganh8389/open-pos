<?php

/**
 * Đầu vào AJAX cho màn hình "Phiếu nội bộ" của POS.
 *
 * Lớp này chỉ lo nonce + làm sạch tham số rồi giao cho
 * TGS_POS_Internal_Transfer_Service. Toàn bộ nghiệp vụ nằm ở service.
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Ajax_Internal_Transfer
{
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_internal_transfer_list', [__CLASS__, 'list_tickets']);
        add_action('wp_ajax_tgs_pos_internal_transfer_report', [__CLASS__, 'report']);
        add_action('wp_ajax_tgs_pos_internal_transfer_detail', [__CLASS__, 'ticket_detail']);
        add_action('wp_ajax_tgs_pos_internal_transfer_approve', [__CLASS__, 'approve_ticket']);
        add_action('wp_ajax_tgs_pos_internal_transfer_reject', [__CLASS__, 'reject_ticket']);
        add_action('wp_ajax_tgs_pos_internal_transfer_restore', [__CLASS__, 'restore_ticket']);
        add_action('wp_ajax_tgs_pos_internal_transfer_unapprove', [__CLASS__, 'unapprove_ticket']);
        add_action('wp_ajax_tgs_pos_internal_transfer_repush_htsoft', [__CLASS__, 'repush_htsoft_ticket']);
        add_action('wp_ajax_tgs_pos_internal_transfer_save_notes', [__CLASS__, 'save_notes']);
        // Đồng bộ phiếu chuyển kho từ HTsoft (materialize per-shop). dry=1 → chỉ xem trước.
        add_action('wp_ajax_tgs_pos_internal_transfer_sync', [__CLASS__, 'sync_from_htsoft']);
        // Poll NỀN toàn POS (mọi trang, kể cả bán hàng): tự đồng bộ (throttle 60s) → báo phiếu mới.
        add_action('wp_ajax_tgs_pos_transfer_check', [__CLASS__, 'transfer_check']);
        // Nhật ký thay đổi chuyển kho (JSONL) — hiển thị thân thiện, giữ tối đa 10 ngày.
        add_action('wp_ajax_tgs_pos_transfer_log', [__CLASS__, 'transfer_log']);
    }

    /**
     * Trả NHẬT KÝ THAY ĐỔI chuyển kho đã ĐỊNH DẠNG thân thiện (mới nhất trước).
     * Đọc từ JSONL per-website (không bảng DB), tối đa 10 ngày.
     */
    public static function transfer_log()
    {
        self::guard();

        if (!class_exists('TGS_POS_Jsonl_Log')) {
            wp_send_json_success(['rows' => [], 'retention_days' => 10]);
        }

        $limit   = min(500, max(20, (int) ($_POST['limit'] ?? 300)));
        $entries = TGS_POS_Jsonl_Log::read('transfer', $limit);

        $rows = [];
        foreach ($entries as $e) {
            $rows[] = self::describe_log($e);
        }

        wp_send_json_success([
            'rows'           => $rows,
            'count'          => count($rows),
            'retention_days' => defined('TGS_POS_Jsonl_Log::RETENTION_DAYS') ? TGS_POS_Jsonl_Log::RETENTION_DAYS : 10,
        ]);
    }

    /** Biến 1 bản ghi JSONL thô thành dòng hiển thị thân thiện cho người xem. */
    private static function describe_log(array $e)
    {
        $event = (string) ($e['event'] ?? '');
        $dir   = (string) ($e['direction'] ?? '');
        $dir_label = $dir === 'in' ? 'Nhận về' : ($dir === 'out' ? 'Xuất đi' : '');

        // icon + màu (tone) + tiêu đề theo loại sự kiện.
        $map = [
            'created'              => ['📥', 'blue',  'Kéo về phiếu chuyển kho mới từ HTsoft'],
            'edited'              => ['✏️', 'amber', 'Kế toán HTsoft sửa phiếu (lúc chờ duyệt) — đã đồng bộ'],
            'edited_after_approve' => ['⚠️', 'red',   'Kế toán HTsoft SỬA phiếu SAU khi shop đã duyệt — đã đồng bộ & điều chỉnh tồn'],
            'approved_synced'      => ['✅', 'green', 'Kế toán DUYỆT bên HTsoft — BTsoft tự duyệt theo (cả phiếu cha + con)'],
            'voided'               => ['🗑️', 'red',   'Phiếu bị XÓA/HỦY trên HTsoft — BTsoft tự chuyển HỦY (cả cha + con, đảo tồn)'],
            'shop_approved'        => ['✅', 'green', 'Shop duyệt phiếu trên BTsoft (đẩy duyệt lên HTsoft)'],
            'shop_rejected'        => ['⛔', 'red',   'Shop hủy phiếu trên BTsoft (cả cha + con)'],
            'shop_restored'        => ['♻️', 'green', 'Shop KHÔI PHỤC phiếu đã hủy về ĐÃ DUYỆT (cả cha + con, cập nhật lại tồn)'],
            'restored_sync'        => ['♻️', 'green', 'Phiếu VẪN CÒN trên HTsoft — tự KHÔI PHỤC phiếu hệ thống đã hủy nhầm (theo trạng thái HTsoft)'],
            'shop_unapproved'      => ['↩️', 'amber', 'Shop đưa phiếu đã duyệt về CHỜ DUYỆT (mật khẩu) — hàng tạm ra khỏi tồn'],
            'shop_approve_blocked' => ['⛔', 'red', 'HTsoft KHÔNG cho duyệt → BTsoft cũng không duyệt (giữ khớp tồn)'],
            'shop_repushed'        => ['⤴️', 'green', 'Shop ĐẨY LẠI duyệt lên HTsoft — thành công'],
            'shop_repush_failed'   => ['⚠️', 'red', 'Shop đẩy lại duyệt lên HTsoft — HTsoft vẫn từ chối'],
        ];
        $m = $map[$event] ?? ['•', 'gray', $event !== '' ? $event : 'Thay đổi'];

        // Thời gian: tương đối (vd "5 phút trước") + tuyệt đối.
        $u = (int) ($e['u'] ?? 0);
        $now = (int) current_time('timestamp');
        if ($u > 0 && $u <= $now) {
            $rel = human_time_diff($u, $now) . ' trước';
        } else {
            $rel = (string) ($e['at'] ?? '');
        }

        // Chi tiết phụ (ghi chú/lý do/số dòng thay đổi + người thao tác).
        $detail = [];
        $diff = (isset($e['diff']) && is_array($e['diff'])) ? $e['diff'] : [];
        if ($diff) {
            // Tóm tắt theo LOẠI thay đổi (chi tiết trước → sau xem ở nút "Chi tiết").
            $cnt = [];
            foreach ($diff as $d) { $k = (string) ($d['k'] ?? ''); $cnt[$k] = ($cnt[$k] ?? 0) + 1; }
            $labels = ['qty' => 'Đổi SL %d dòng', 'add' => 'Thêm %d dòng', 'remove' => 'Bỏ %d dòng',
                       'price' => 'Đổi giá %d dòng', 'line_note' => 'Đổi ghi chú %d dòng',
                       'note' => 'Đổi ghi chú phiếu', 'date' => 'Đổi ngày chứng từ', 'restore' => 'Khôi phục phiếu hủy nhầm'];
            foreach ($labels as $k => $fmt) {
                if (!empty($cnt[$k])) { $detail[] = sprintf($fmt, $cnt[$k]); }
            }
        } elseif (!empty($e['changed'])) {
            $detail[] = (int) $e['changed'] . ' thay đổi dòng/ghi chú';
        }
        if (!empty($e['items_total'])) {
            $detail[] = (int) $e['items_total'] . ' dòng hàng';
        }
        if (!empty($e['was_approved'])) {
            $detail[] = 'Hủy phiếu ĐÃ DUYỆT — đã đảo tồn kho';
        }
        if (!empty($e['htsoft_error'])) {
            $detail[] = 'Lỗi HTsoft: ' . (string) $e['htsoft_error'];
        }
        if (!empty($e['reason'])) {
            $detail[] = 'Lý do: ' . (string) $e['reason'];
        }
        if (!empty($e['note'])) {
            $detail[] = 'Ghi chú: ' . (string) $e['note'];
        }
        if (!empty($e['by'])) {
            $detail[] = 'Người thao tác: ' . (string) $e['by'];
        }

        return [
            'icon'        => $m[0],
            'tone'        => $m[1],
            'title'       => $m[2],
            'actor'       => (string) ($e['actor'] ?? ''),
            'actor_label' => (($e['actor'] ?? '') === 'shop') ? 'Shop (BTsoft)' : 'HTsoft',
            'pckcode'     => (string) ($e['pckcode'] ?? ''),
            'code'        => (string) ($e['code'] ?? ''),
            'partner'     => (string) ($e['partner'] ?? ''),
            'direction'   => $dir,
            'direction_label' => $dir_label,
            'when'        => $rel,
            'when_full'   => (string) ($e['at'] ?? ''),
            'detail'      => implode(' · ', $detail),
            // Dữ liệu cho nút "Chi tiết": thay đổi trước → sau, dòng hàng, dấu vết HTsoft, bản ghi gốc.
            'diff'        => $diff,
            'items'       => (isset($e['items']) && is_array($e['items'])) ? $e['items'] : [],
            'items_total' => (int) ($e['items_total'] ?? 0),
            'ht'          => (isset($e['ht']) && is_array($e['ht'])) ? $e['ht'] : [],
            'ledger_id'   => (int) ($e['ledger_id'] ?? 0),
            'raw'         => $e,
        ];
    }

    /**
     * Poll nền: chạy auto-sync (đã throttle 60s) rồi trả số phiếu vừa tạo/sửa để
     * client hiện modal cảnh báo — dùng trên MỌI trang POS, không chỉ màn "Phiếu nội bộ".
     */
    public static function transfer_check()
    {
        self::guard();
        // KIỂM SOÁT PER-SHOP: chỉ QUERY HTsoft khi shop này được BẬT ở trang cấu hình
        // (Quản trị → Quét chuyển kho HTsoft). Mặc định TẮT -> trả 0/0, KHÔNG chạm HTsoft.
        if (class_exists('TGS_POS_Transfer_Poll') && !TGS_POS_Transfer_Poll::is_enabled()) {
            wp_send_json_success(['created' => 0, 'updated' => 0, 'skipped' => 'disabled']);
        }
        $auto = class_exists('TGS_POS_Transfer_Sync') ? TGS_POS_Transfer_Sync::maybe_auto_sync() : null;
        wp_send_json_success([
            'created' => is_array($auto) ? (int) ($auto['created'] ?? 0) : 0,
            'updated' => is_array($auto) ? (int) ($auto['updated'] ?? 0) : 0,
        ]);
    }

    /**
     * Kéo phiếu chuyển kho từ HTsoft về cho shop hiện tại (đầu xuất auto-duyệt,
     * đầu nhập chờ duyệt). $_POST['dry']=1 → chỉ TÍNH sẽ tạo gì, KHÔNG ghi.
     */
    public static function sync_from_htsoft()
    {
        self::guard();

        if (!class_exists('TGS_POS_Transfer_Sync')) {
            wp_send_json_error(['message' => 'Thiếu module đồng bộ chuyển kho.'], 500);
        }
        $dry    = !empty($_POST['dry']);
        // Bấm tay "Đồng bộ HTsoft" → quét lại TOÀN cửa sổ 7 ngày (không chỉ phần sau mốc).
        $result = TGS_POS_Transfer_Sync::sync_current_shop($dry, true);
        wp_send_json_success($result);
    }

    public static function list_tickets()
    {
        self::guard();

        // Tự đồng bộ phiếu chuyển kho mới từ HTsoft (throttle 60s, chỉ sau khi đã bấm đồng bộ tay 1 lần).
        $auto_synced = null;
        if (class_exists('TGS_POS_Transfer_Sync')) {
            $auto_synced = TGS_POS_Transfer_Sync::maybe_auto_sync();
        }

        $result = TGS_POS_Internal_Transfer_Service::get_list([
            'direction' => sanitize_key(wp_unslash($_POST['direction'] ?? 'all')),
            'status'    => sanitize_key(wp_unslash($_POST['status'] ?? 'all')),
            'search'    => sanitize_text_field(wp_unslash($_POST['search'] ?? '')),
            'date_from' => sanitize_text_field(wp_unslash($_POST['date_from'] ?? '')),
            'date_to'   => sanitize_text_field(wp_unslash($_POST['date_to'] ?? '')),
            'page'      => (int) ($_POST['page'] ?? 1),
            'per_page'  => (int) ($_POST['per_page'] ?? 0),
        ]);

        if (is_array($auto_synced) && ((int) ($auto_synced['created'] ?? 0) + (int) ($auto_synced['updated'] ?? 0)) > 0) {
            $result['auto_sync'] = $auto_synced; // {created, updated} → client hiện modal toàn trang
        }

        wp_send_json_success($result);
    }

    /** Báo cáo dòng hàng chỉ đọc dữ liệu BTSoft đã materialize tại POS. */
    public static function report()
    {
        self::guard();
        $result = TGS_POS_Internal_Transfer_Service::get_report([
            'direction' => sanitize_key(wp_unslash($_POST['direction'] ?? 'all')),
            'status' => sanitize_key(wp_unslash($_POST['status'] ?? 'all')),
            'search' => sanitize_text_field(wp_unslash($_POST['search'] ?? '')),
            'date_from' => sanitize_text_field(wp_unslash($_POST['date_from'] ?? '')),
            'date_to' => sanitize_text_field(wp_unslash($_POST['date_to'] ?? '')),
            'page' => (int) ($_POST['page'] ?? 1),
            'per_page' => (int) ($_POST['per_page'] ?? 50),
        ]);
        self::reply($result);
    }

    public static function ticket_detail()
    {
        self::guard();

        $result = TGS_POS_Internal_Transfer_Service::get_detail((int) ($_POST['ledger_id'] ?? 0));
        self::reply($result);
    }

    public static function approve_ticket()
    {
        self::guard();

        $result = TGS_POS_Internal_Transfer_Service::approve(
            (int) ($_POST['ledger_id'] ?? 0),
            sanitize_textarea_field(wp_unslash($_POST['note'] ?? ''))
        );
        self::reply($result);
    }

    public static function reject_ticket()
    {
        self::guard();

        // Cổng MẬT KHẨU: hủy phiếu (kể cả đang chờ duyệt HAY đã duyệt) phải nhập đúng
        // mật khẩu Thuy!@# — tránh lỡ tay đảo tồn kho.
        $password = (string) wp_unslash($_POST['password'] ?? '');
        if ($password !== 'Thuy!@#') {
            wp_send_json_error(['message' => 'Sai mật khẩu hủy phiếu. Nhập đúng mật khẩu để hủy.'], 403);
        }

        $reason = sanitize_textarea_field(wp_unslash($_POST['reason'] ?? ''));
        if ($reason === '') {
            $reason = 'Hủy phiếu (xác nhận bằng mật khẩu)';
        }

        $result = TGS_POS_Internal_Transfer_Service::reject(
            (int) ($_POST['ledger_id'] ?? 0),
            $reason
        );
        self::reply($result);
    }

    public static function restore_ticket()
    {
        self::guard();

        // Cổng MẬT KHẨU: khôi phục = đổi cha+con về ĐÃ DUYỆT (đảo tồn) → phải nhập đúng Thuy!@#.
        $password = (string) wp_unslash($_POST['password'] ?? '');
        if ($password !== 'Thuy!@#') {
            wp_send_json_error(['message' => 'Sai mật khẩu khôi phục. Nhập đúng mật khẩu để khôi phục phiếu.'], 403);
        }

        $result = TGS_POS_Internal_Transfer_Service::restore((int) ($_POST['ledger_id'] ?? 0));
        self::reply($result);
    }

    public static function unapprove_ticket()
    {
        self::guard();

        // Cổng MẬT KHẨU: quay phiếu đã duyệt về chờ duyệt (đảo tồn) → phải nhập đúng Thuy!@#.
        $password = (string) wp_unslash($_POST['password'] ?? '');
        if ($password !== 'Thuy!@#') {
            wp_send_json_error(['message' => 'Sai mật khẩu. Nhập đúng mật khẩu để quay lại chờ duyệt.'], 403);
        }

        $result = TGS_POS_Internal_Transfer_Service::unapprove((int) ($_POST['ledger_id'] ?? 0));
        self::reply($result);
    }

    public static function repush_htsoft_ticket()
    {
        self::guard();

        $result = TGS_POS_Internal_Transfer_Service::repush_htsoft_approve((int) ($_POST['ledger_id'] ?? 0));
        self::reply($result);
    }

    public static function save_notes()
    {
        self::guard();

        $ledger_id = (int) ($_POST['ledger_id'] ?? 0);

        $note = null;
        if (isset($_POST['note'])) {
            $note = sanitize_textarea_field(wp_unslash($_POST['note']));
        }

        // item_notes gửi lên dạng JSON {item_id: "ghi chú"}.
        $item_notes = [];
        if (!empty($_POST['item_notes'])) {
            $decoded = json_decode(wp_unslash($_POST['item_notes']), true);
            if (is_array($decoded)) {
                foreach ($decoded as $item_id => $value) {
                    $item_notes[(int) $item_id] = sanitize_textarea_field((string) $value);
                }
            }
        }

        $result = TGS_POS_Internal_Transfer_Service::save_notes($ledger_id, $note, $item_notes);
        self::reply($result);
    }

    private static function guard()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Phiên đăng nhập đã hết hạn. Đăng nhập lại giúp em.'], 401);
        }

        if (!class_exists('TGS_POS_Internal_Transfer_Service')) {
            wp_send_json_error(['message' => 'Thiếu module phiếu nội bộ của POS.'], 500);
        }
    }

    /** Đổi kết quả service (mảng | WP_Error) thành phản hồi JSON. */
    private static function reply($result)
    {
        if (is_wp_error($result)) {
            $data   = $result->get_error_data();
            $status = is_array($data) && !empty($data['status']) ? (int) $data['status'] : 400;
            wp_send_json_error(['message' => $result->get_error_message()], $status);
        }

        wp_send_json_success($result);
    }
}

TGS_POS_Ajax_Internal_Transfer::init();
