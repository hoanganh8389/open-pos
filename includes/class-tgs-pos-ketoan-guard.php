<?php
/**
 * KHOÁ ĐƯỜNG KẾ TOÁN GHI NGƯỢC VÀO SỔ POS (G2 — KE-HOACH-DOC-LAP-KE-TOAN §5, rủi ro "kế toán bị chiếm quyền").
 *
 * Bảng trạng thái bản sao {prefix}tgs_pos_mirror (pg_id, role → ledger_id, entity, version) cho biết AI lập chứng từ:
 *   - nhóm `pos`    : order, return, payment, cash_entry, stock_doc, fallback_order, local_order (máy bán lập);
 *   - nhóm `ketoan` : manual_sale, manual_return (phiếu BH10 / BH11 kế toán lập, cầu nối ghi), ketoan_transfer (phiếu chuyển kho KHO01 nội
 *                     bộ chi nhánh kế toán lập — cầu nối ghi đúng kho ở shop local nhiều kho, 26/12/2026).
 *
 * Luật chống chéo nguồn chạy ở MỌI shop — quyết định của anh Hoàng 23/12/2026.
 * Luật (gọi từ TGS_POS_Ketoan_Events, TGS_POS_Ledger_Mirror và cầu nối):
 *   cross-source        sự kiện / bản sao nhóm này nhắm khoá pg:<id> đang thuộc nhóm kia → từ chối (CẢ HAI chế độ).
 *   cancel-pos-doc      shop `local`: kế toán huỷ / xoá chứng từ POS → từ chối, ghi biên nhận "cancel_refused".
 *   content-mismatch    shop `local`: kế toán gửi đơn khác mã / tổng tiền / dòng hàng POS đã ghi → biên nhận + cảnh báo, sổ không đổi.
 *   unknown-pos-doc     shop `local`: kế toán gửi đơn POS website chưa có → "chờ xem", không ghi.
 *   mirror-local-source shop `local`: kế toán gọi REST ledger-mirror → không ghi.
 *   einvoice-pos-doc    shop `local`: kế toán yêu cầu phát hành hoá đơn cho đơn POS → từ chối (hoá đơn đơn POS phát hành từ POS;
 *                       hàng chờ hoá đơn lúc mất mạng là việc G9c), chốt anh Hoàng 23/12/2026.
 *
 * Biên nhận: bảng {prefix}tgs_pos_ketoan_receipt — một dòng / chứng từ POS: docKey kế toán, số bản kế toán, trạng thái
 * (recorded | cancel_refused | mirror_refused), mã sự kiện, các TRƯỜNG lệch (không giá trị), lúc nhận. KHÔNG đụng local_ledger*.
 *
 * Nhật ký cảnh báo: site option `tgs_pos_ketoan_guard_log` (200 dòng gần nhất) + error_log + action `tgs_pos_ketoan_guard_warn`.
 * Chỉ ghi mã chứng từ, id, luật, tên trường — KHÔNG ghi số tiền / số lượng / tên khách.
 */
// [2026-12-23 Nguyễn Văn Thủy] G2 — khoá đường kế toán ghi ngược vào sổ POS: biên nhận + cảnh báo, chống chéo nguồn (đóng góp)

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Ketoan_Guard
{
    // [2026-12-24 Võ Hoàng] G5 — local_order: đơn ghi gốc ở WP của shop nguồn local (đóng góp)
    const POS_ENTITIES = ['order', 'return', 'payment', 'cash_entry', 'stock_doc', 'fallback_order', 'local_order', 'local_return']; // G8: local_return = phiếu trả / đổi gốc WP
    const KETOAN_ENTITIES = ['manual_sale', 'manual_return', 'ketoan_transfer']; // [2026-12-26 Võ Hoàng] + chuyển kho KHO01 nội bộ chi nhánh (đóng góp)

    const R_CROSS = 'cross-source';
    const R_CANCEL_POS = 'cancel-pos-doc';
    const R_MISMATCH = 'content-mismatch';
    const R_UNKNOWN = 'unknown-pos-doc';
    const R_LOCAL_MIRROR = 'mirror-local-source';
    const R_EINVOICE = 'einvoice-pos-doc';

    const LOG = 'tgs_pos_ketoan_guard_log';
    const LOG_KEEP = 200;

    /** 'pos' | 'ketoan' | '' (lạ). */
    public static function group($entity)
    {
        if (in_array((string) $entity, self::POS_ENTITIES, true)) return 'pos';
        if (in_array((string) $entity, self::KETOAN_ENTITIES, true)) return 'ketoan';
        return '';
    }

    /** entity đang giữ khoá pg:<id> ở shop ('' = chưa có bản sao). */
    public static function owner($blog_id, $pg_id)
    {
        global $wpdb;
        $t = $wpdb->get_blog_prefix((int) $blog_id) . 'tgs_pos_mirror';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) return '';
        return (string) $wpdb->get_var($wpdb->prepare("SELECT entity FROM {$t} WHERE pg_id = %s ORDER BY role LIMIT 1", (string) $pg_id));
    }

    /**
     * Ghi cảnh báo: chỉ mã / id / luật / tên trường. $ref = mã chứng từ (số đơn, số phiếu) — không phải giá trị nhạy cảm.
     */
    public static function warn($blog_id, $rule, $ref, $pg_id, array $fields = [], $event_id = '')
    {
        $row = [
            'at' => current_time('mysql'), 'blog' => (int) $blog_id, 'rule' => (string) $rule,
            'ref' => substr((string) $ref, 0, 64), 'pg' => substr((string) $pg_id, 0, 64),
            'fields' => array_values(array_map('strval', $fields)), 'event' => substr((string) $event_id, 0, 64),
        ];
        $log = get_site_option(self::LOG, []);
        $log = is_array($log) ? $log : [];
        array_unshift($log, $row);
        update_site_option(self::LOG, array_slice($log, 0, self::LOG_KEEP));
        error_log(sprintf('[tgs_pos_ketoan_guard] %s shop %d %s pg:%s%s', $row['rule'], $row['blog'], $row['ref'], $row['pg'], $fields ? ' trường: ' . implode(',', $row['fields']) : ''));
        do_action('tgs_pos_ketoan_guard_warn', $row);
    }

    public static function log()
    {
        $log = get_site_option(self::LOG, []);
        return is_array($log) ? $log : [];
    }

    /* ---------------- Biên nhận ---------------- */

    private static function receipt_table($blog_id)
    {
        global $wpdb;
        return $wpdb->get_blog_prefix((int) $blog_id) . 'tgs_pos_ketoan_receipt';
    }

    private static function ensure_receipt($blog_id)
    {
        global $wpdb;
        static $done = [];
        $t = self::receipt_table($blog_id);
        if (isset($done[$t])) return $t;
        $wpdb->query("CREATE TABLE IF NOT EXISTS {$t} (
            pg_id varchar(64) NOT NULL,
            doc_key varchar(128) NOT NULL DEFAULT '',
            ketoan_version int unsigned NOT NULL DEFAULT 0,
            status varchar(20) NOT NULL,
            event_id varchar(64) NOT NULL DEFAULT '',
            mismatch varchar(255) NOT NULL DEFAULT '',
            received_at datetime NOT NULL,
            PRIMARY KEY (pg_id)
        ) {$wpdb->get_charset_collate()}");
        $done[$t] = true;
        return $t;
    }

    /**
     * Cập nhật biên nhận (chỉ tiến số bản: bản cũ đến sau không hạ trạng thái). Không đụng local_ledger*.
     * @param array $r doc_key, version, status, event_id, mismatch (string[])
     */
    public static function receipt($blog_id, $pg_id, array $r)
    {
        global $wpdb;
        $t = self::ensure_receipt($blog_id);
        $version = max(0, (int) ($r['version'] ?? 0));
        $cur = $wpdb->get_row($wpdb->prepare("SELECT ketoan_version FROM {$t} WHERE pg_id = %s", (string) $pg_id));
        if ($cur && (int) $cur->ketoan_version > $version) return false;
        return (bool) $wpdb->replace($t, [
            'pg_id' => substr((string) $pg_id, 0, 64), 'doc_key' => substr((string) ($r['doc_key'] ?? ''), 0, 128), 'ketoan_version' => $version,
            'status' => substr((string) ($r['status'] ?? 'recorded'), 0, 20), 'event_id' => substr((string) ($r['event_id'] ?? ''), 0, 64),
            'mismatch' => substr(implode(',', (array) ($r['mismatch'] ?? [])), 0, 255), 'received_at' => current_time('mysql'),
        ]);
    }

    public static function get_receipt($blog_id, $pg_id)
    {
        global $wpdb;
        $t = self::receipt_table($blog_id);
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) return null;
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE pg_id = %s", (string) $pg_id), ARRAY_A);
    }

    /* ---------------- So nội dung ---------------- */

    /**
     * Trường khác nhau giữa đơn kế toán gửi (khuôn Order) và phiếu POS đã ghi ở website: code, total, lines (mã + số lượng ĐV nhỏ nhất
     * của dòng thường), zlines (bill Z), deleted (POS đã xoá mà kế toán gửi như còn). Không trả giá trị.
     * @return string[]
     */
    public static function diff_order($blog_id, $pg_id, array $order)
    {
        global $wpdb;
        $p = $wpdb->get_blog_prefix((int) $blog_id);
        $state = $p . 'tgs_pos_mirror';
        $ids = [];
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT role, ledger_id FROM {$state} WHERE pg_id = %s", (string) $pg_id)) as $r) {
            $ids[(string) $r->role] = (int) $r->ledger_id;
        }
        $fields = [];
        $sale = !empty($ids['sale']) ? $wpdb->get_row($wpdb->prepare("SELECT local_ledger_code, local_ledger_total_amount, is_deleted FROM {$p}local_ledger WHERE local_ledger_id = %d", $ids['sale'])) : null;
        if (!$sale) return ['sale'];
        if ((string) $sale->local_ledger_code !== (string) ($order['code'] ?? '')) $fields[] = 'code';
        if (abs((float) $sale->local_ledger_total_amount - round((float) ($order['total'] ?? 0))) > 0.5) $fields[] = 'total';
        if ((int) $sale->is_deleted) $fields[] = 'deleted';
        $want = function (array $lines) {
            $m = [];
            foreach ($lines as $l) {
                if (!is_array($l)) continue;
                $sku = (string) ($l['sku'] ?? '');
                $m[$sku] = round(($m[$sku] ?? 0) + (float) ($l['unitQty'] ?? 0) * max(1.0, (float) ($l['unitRatio'] ?? 1)), 4);
            }
            ksort($m);
            return $m;
        };
        $have = function ($ledger_id) use ($wpdb, $p) {
            $m = [];
            if ($ledger_id <= 0) return $m;
            foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT local_product_sku, quantity FROM {$p}local_ledger_item WHERE local_ledger_id = %d AND (is_deleted = 0 OR is_deleted IS NULL)", $ledger_id)) as $r) {
                $sku = (string) $r->local_product_sku;
                $m[$sku] = round(($m[$sku] ?? 0) + (float) $r->quantity, 4);
            }
            ksort($m);
            return $m;
        };
        if ($want((array) ($order['lines'] ?? [])) != $have($ids['export'] ?? 0)) $fields[] = 'lines';
        if ($want((array) ($order['zBill']['lines'] ?? [])) != $have($ids['zexport'] ?? 0)) $fields[] = 'zlines';
        return $fields;
    }
}
