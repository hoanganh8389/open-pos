<?php
/**
 * Hàng rào ghi cho shop đã bật POS React (docs/ke-hoach-react-api/08 §6; việc D2).
 *
 * Với shop `tgs_pos_engine = react`, chứng từ bán nằm ở PG; local_ledger* chỉ là bản sao do endpoint ledger-mirror
 * ghi. Mọi đường ghi khác vào phiếu bán / hoàn / thu / chi (10, 11, 7, 8), phiếu xuất / nhập lại có cha là phiếu bán
 * / hoàn (2, 3), dòng hàng của các phiếu đó và khách (local_ledger_person) đều bị chặn — trừ khi đang ghi bản sao.
 * Phiếu kho (nhập mua, chuyển kho, điều chỉnh…) vẫn cho ghi: tgs_shop_management còn giữ kho ([W]).
 *
 * Bị chặn: câu SQL bị thay bằng chuỗi rỗng (wpdb trả false), ghi log `tgs_pos_write_fence` (option, 50 dòng gần nhất
 * + error_log). Câu không đọc được loại phiếu (SQL lạ, câu kiểm chạy lỗi) thì cho qua và ghi log "unknown" để rà.
 *
 * [2026-12-20 Johnny Chu - Chu Hoàng Anh] Đọc đúng UPDATE … JOIN và UPDATE không WHERE; hỏi thẳng CSDL "có dòng nào thuộc phiếu bán
 * không" thay vì xem 500 dòng đầu. Trước đây bước 2 của TGS_POS_Data_Migration lọt hàng rào và sửa giá / thuế trên bản sao phiếu bán.
 *
 * Kèm: chặn tăng số phiếu cũ (option tgs_pos_sale_seq* / tgs_pos_return_seq*), đóng các AJAX ghi của POS cũ
 * (trả moved_to_api). Script nhập / quay lui đặt TGS_POS_FENCE_BYPASS = true để đi qua.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Write_Fence
{
    const SALE_TYPES = [10, 11, 7, 8];
    const CHILD_TYPES = [2, 3];
    const LOG_OPTION = 'tgs_pos_write_fence';

    /** AJAX ghi chứng từ bán / thu / hoàn / khách / quỹ của POS cũ. AJAX phiếu kho không nằm ở đây. */
    const AJAX_ACTIONS = [
        'save_order', 'add_order_payment', 'add_order_payment_multi', 'create_order_payment_qr', 'regenerate_payment_qr',
        'commit_return_order', 'save_return', 'update_return', 'return_payment_save', 'exchange_commit',
        'update_order_note', 'mark_order_printed', 'move_line_to_main_bill', 'move_line_to_promo_bill',
        'split_receipt_method', 'update_receipt_method', 'shift_close_forced', 'gift_submit_for_approval',
        'customer_create', 'save_customer', 'cash_fund_add_entry', 'cash_fund_delete_entry',
    ];

    private static $checking = false;

    public static function init()
    {
        // Trước bridge kế toán (9999): câu bị chặn thì bridge không thấy.
        add_filter('query', [__CLASS__, 'on_query'], 5);
        add_filter('pre_update_option', [__CLASS__, 'guard_sequence'], 10, 3);
        add_action('admin_init', [__CLASS__, 'close_ajax'], 0);
    }

    public static function active()
    {
        if (defined('TGS_POS_FENCE_BYPASS') && TGS_POS_FENCE_BYPASS) return false;
        if (class_exists('TGS_POS_Ledger_Mirror') && TGS_POS_Ledger_Mirror::is_mirroring()) return false;
        // 14/11: bản sao do cầu nối kế toán ghi (phiếu kế toán lập — TGS_Acc_Ledger_Mirror, NT-BH-017) cũng là bản sao hợp lệ.
        if (class_exists('TGS_Acc_Ledger_Mirror') && TGS_Acc_Ledger_Mirror::is_mirroring()) return false;
        return class_exists('TGS_POS_React_Shell') && TGS_POS_React_Shell::is_react();
    }

    public static function on_query($q)
    {
        if (self::$checking || stripos($q, 'local_ledger') === false) return $q;
        if (!preg_match('/^\s*(INSERT\s+(?:IGNORE\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+`?([A-Za-z0-9_]+)`?/i', $q, $m)) return $q;
        global $wpdb;
        $table = $m[2];
        $base = $wpdb->prefix . 'local_ledger';
        if (!in_array($table, [$base, $base . '_item', $base . '_person'], true) || !self::active()) return $q;

        self::$checking = true;
        try {
            $verdict = self::decide(strtoupper(strtok(trim($m[1]), " \t\n")), $table, $q);
        } finally {
            self::$checking = false;
        }
        if ($verdict === 'unknown') self::log('unknown', $q);
        if ($verdict !== 'block') return $q;
        self::log('blocked', $q);
        return '';
    }

    /** Ô của dòng hàng chỉ để rà thuế — sửa được cả ở shop POS React (không phải dữ liệu chứng từ bán). */
    const ITEM_REVIEW_COLUMNS = ['local_ledger_item_is_under24_promo_danger'];

    /** Tên các cột ở vế SET của câu UPDATE (null nếu không đọc được). */
    public static function set_columns($q)
    {
        if (!preg_match('/\sSET\s(.+?)\sWHERE\s/is', $q, $m)) return null;
        $parts = self::split_values($m[1]);
        if ($parts === null) return null;
        $cols = [];
        foreach ($parts as $part) {
            if (!preg_match('/^\s*`?([A-Za-z0-9_]+)`?\s*=/', $part, $c)) return null;
            $cols[] = $c[1];
        }
        return $cols ?: null;
    }

    /** 'block' | 'allow' | 'unknown' */
    private static function decide($verb, $table, $q)
    {
        global $wpdb;
        $base = $wpdb->prefix . 'local_ledger';
        if ($table === $base . '_person') return 'block';

        if ($table === $base) {
            if ($verb === 'INSERT' || $verb === 'REPLACE') {
                $vals = self::insert_values($q);
                if (!$vals || !isset($vals['local_ledger_type'])) return 'unknown';
                return self::is_sales_ledger((int) $vals['local_ledger_type'], (int) ($vals['local_ledger_parent_id'] ?? 0)) ? 'block' : 'allow';
            }
            return self::decide_by_rows($q);
        }

        // [2026-11-25 Võ Hoàng] Ô đánh dấu rà thuế (không phải số liệu chứng từ) trên dòng hàng: plugin Viettel bật / tắt "cờ dòng"
        // (hàng < 24 tháng nguy hiểm) ở màn Gửi thuế — cho qua khi câu UPDATE CHỈ đổi các ô này. Mọi ô khác vẫn theo luật chặn.
        if ($verb === 'UPDATE' && $table === $base . '_item') {
            $set = self::set_columns($q);
            if ($set && !array_diff($set, self::ITEM_REVIEW_COLUMNS)) return 'allow';
        }

        // Dòng hàng: theo phiếu chứa nó.
        if ($verb !== 'INSERT' && $verb !== 'REPLACE') return self::decide_by_rows($q);
        $vals = self::insert_values($q);
        if (!$vals || !isset($vals['local_ledger_id'])) return 'unknown';
        $id = (int) $vals['local_ledger_id'];
        if (!$id) return 'allow';
        $r = $wpdb->get_row("SELECT local_ledger_type, local_ledger_parent_id FROM `{$base}` WHERE local_ledger_id = {$id}");
        if ($wpdb->last_error) return 'unknown';
        return $r && self::is_sales_ledger((int) $r->local_ledger_type, (int) $r->local_ledger_parent_id) ? 'block' : 'allow';
    }

    /** UPDATE / DELETE: có dòng nào câu này chạm tới mà thuộc phiếu bán không. */
    private static function decide_by_rows($q)
    {
        global $wpdb;
        $base = $wpdb->prefix . 'local_ledger';
        $t = self::target_rows($q);
        if ($t === null) return 'unknown';
        $sale = implode(',', self::SALE_TYPES);
        $child = implode(',', self::CHILD_TYPES);
        $hit = $wpdb->get_var(
            "SELECT 1 FROM `{$base}` fence_l LEFT JOIN `{$base}` fence_p ON fence_p.local_ledger_id = fence_l.local_ledger_parent_id
              WHERE fence_l.local_ledger_id IN (SELECT {$t['alias']}.local_ledger_id FROM {$t['from']} WHERE {$t['where']})
                AND (fence_l.local_ledger_type IN ({$sale}) OR (fence_l.local_ledger_type IN ({$child}) AND fence_p.local_ledger_type IN (10, 11)))
              LIMIT 1"
        );
        if ($wpdb->last_error) return 'unknown';
        return $hit ? 'block' : 'allow';
    }

    /**
     * Phần "FROM … WHERE …" của câu UPDATE / DELETE, kể cả UPDATE có JOIN; không có WHERE = mọi dòng. Từ khoá chỉ tính ở lớp ngoài
     * cùng: chữ trong chuỗi, trong dấu ` và trong ngoặc (bảng con) được che đi trước khi tìm. ORDER BY / LIMIT bỏ qua (xét rộng hơn).
     * @return array{alias: string, from: string, where: string}|null
     */
    public static function target_rows($q)
    {
        $q = rtrim((string) $q, "; \t\r\n");
        $mask = self::mask_nested($q);
        if ($mask === null) return null;
        if (preg_match('/^\s*UPDATE\s/i', $mask, $m)) {
            $start = strlen($m[0]);
            if (!preg_match('/\sSET\s/i', $mask, $s, PREG_OFFSET_CAPTURE, $start - 1)) return null;
            $end = $s[0][1];
            $tail = $end + strlen($s[0][0]);
        } elseif (preg_match('/^\s*DELETE\s+FROM\s/i', $mask, $m)) {
            $start = strlen($m[0]);
            $end = preg_match('/\s(?:WHERE|ORDER\s+BY|LIMIT)\s/i', $mask, $s, PREG_OFFSET_CAPTURE, $start) ? $s[0][1] : strlen($q);
            $tail = $end;
        } else {
            return null;
        }
        $from = trim(substr($q, $start, $end - $start));
        // Bảng đầu tiên và bí danh của nó.
        if (!preg_match('/^(`?[A-Za-z0-9_]+`?)(?:\s+(?:AS\s+)?(?!(?:JOIN|INNER|LEFT|RIGHT|CROSS|NATURAL|STRAIGHT_JOIN|USE|FORCE|IGNORE|PARTITION|ON|USING)\b)(`?[A-Za-z0-9_]+`?))?/i', $from, $t)) return null;
        $where = '1 = 1';
        if (preg_match('/\sWHERE\s/i', $mask, $w, PREG_OFFSET_CAPTURE, max(0, $tail - 1))) {
            $at = $w[0][1] + strlen($w[0][0]);
            $stop = preg_match('/\s(?:ORDER\s+BY|LIMIT)\s/i', $mask, $o, PREG_OFFSET_CAPTURE, $at) ? $o[0][1] : strlen($q);
            $where = '(' . substr($q, $at, $stop - $at) . ')';
        }
        return ['alias' => $t[2] ?? $t[1], 'from' => $from, 'where' => $where];
    }

    /** Che chuỗi, tên trong dấu ` và nội dung trong ngoặc bằng '_' (giữ nguyên độ dài). Ngoặc / nháy không khép → null. */
    private static function mask_nested($q)
    {
        $depth = 0;
        $quote = '';
        $len = strlen($q);
        $out = $q;
        for ($i = 0; $i < $len; $i++) {
            $ch = $q[$i];
            if ($quote !== '') {
                $out[$i] = '_';
                if ($ch === '\\' && $quote !== '`' && $i + 1 < $len) { $out[++$i] = '_'; continue; }
                if ($ch === $quote) $quote = ''; // nháy đôi '' trong chuỗi: khép rồi mở lại ngay, kết quả như nhau
                continue;
            }
            if ($ch === "'" || $ch === '"' || $ch === '`') { $quote = $ch; $out[$i] = '_'; continue; }
            if ($ch === '(') { $depth++; $out[$i] = '_'; continue; }
            if ($ch === ')') { if (--$depth < 0) return null; $out[$i] = '_'; continue; }
            if ($depth > 0) $out[$i] = '_';
        }
        return $quote === '' && $depth === 0 ? $out : null;
    }

    private static function is_sales_ledger($type, $parent_id)
    {
        if (in_array($type, self::SALE_TYPES, true)) return true;
        if (!in_array($type, self::CHILD_TYPES, true) || $parent_id <= 0) return false;
        global $wpdb;
        $parent = (int) $wpdb->get_var($wpdb->prepare("SELECT local_ledger_type FROM {$wpdb->prefix}local_ledger WHERE local_ledger_id = %d", $parent_id));
        return in_array($parent, [10, 11], true);
    }

    /** Cột → giá trị của câu INSERT dạng wpdb (`INSERT INTO t (`a`,`b`) VALUES (…)`), một dòng. null nếu không đọc được. */
    public static function insert_values($q)
    {
        if (!preg_match('/\(\s*([^)]*?)\s*\)\s*VALUES\s*\((.*)\)\s*;?\s*$/is', $q, $m)) return null;
        $cols = array_map(function ($c) { return trim($c, " `\t\n"); }, explode(',', $m[1]));
        $vals = self::split_values($m[2]);
        if ($vals === null || count($vals) !== count($cols)) return null;
        return array_combine($cols, $vals);
    }

    /** Tách danh sách giá trị SQL (chuỗi trong nháy đơn có thể chứa dấu phẩy / nháy thoát). */
    private static function split_values($s)
    {
        $out = [];
        $cur = '';
        $quoted = false;
        $len = strlen($s);
        for ($i = 0; $i < $len; $i++) {
            $ch = $s[$i];
            if ($quoted) {
                if ($ch === '\\' && $i + 1 < $len) { $cur .= $s[++$i]; continue; }
                if ($ch === "'") {
                    if ($i + 1 < $len && $s[$i + 1] === "'") { $cur .= "'"; $i++; continue; }
                    $quoted = false;
                    continue;
                }
                $cur .= $ch;
                continue;
            }
            if ($ch === "'") { $quoted = true; continue; }
            if ($ch === ',') { $out[] = trim($cur); $cur = ''; continue; }
            if ($ch === '(' || $ch === ')') return null; // nhiều dòng / biểu thức: không đoán
            $cur .= $ch;
        }
        if ($quoted) return null;
        $out[] = trim($cur);
        return $out;
    }

    /** Số phiếu do PG cấp: POS cũ không được tăng dãy số của shop đã chuyển. */
    public static function guard_sequence($value, $option, $old)
    {
        if (preg_match('/^tgs_pos_(sale|return)_seq/', (string) $option) && self::active()) {
            self::log('blocked', "update_option {$option}");
            return $old;
        }
        return $value;
    }

    public static function close_ajax()
    {
        if (!wp_doing_ajax() || !self::active()) return;
        $action = isset($_REQUEST['action']) ? (string) $_REQUEST['action'] : '';
        if (strpos($action, 'tgs_pos_') !== 0 || !in_array(substr($action, 8), self::AJAX_ACTIONS, true)) return;
        self::log('blocked', 'ajax ' . $action);
        wp_send_json([
            'success' => false,
            'code' => 'moved_to_api',
            'data' => ['message' => 'Shop đã chuyển sang POS mới. Thao tác này làm trên màn POS mới (/pos/).'],
        ], 409);
    }

    private static function log($kind, $what)
    {
        $entry = ['at' => current_time('mysql'), 'kind' => $kind, 'user' => get_current_user_id(), 'sql' => substr((string) $what, 0, 300)];
        error_log('tgs_pos_write_fence ' . wp_json_encode($entry, JSON_UNESCAPED_UNICODE));
        self::$checking = true;
        try {
            $list = get_option(self::LOG_OPTION, []);
            $list = is_array($list) ? $list : [];
            array_unshift($list, $entry);
            update_option(self::LOG_OPTION, array_slice($list, 0, 50), false);
        } finally {
            self::$checking = false;
        }
    }
}

TGS_POS_Write_Fence::init();
