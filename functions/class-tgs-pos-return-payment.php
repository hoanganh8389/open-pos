<?php
/**
 * TRẢ LẠI TIỀN CHO KHÁCH của phiếu HOÀN HÀNG (không đổi trả) — mirror form HTsoft
 * "Trả tiền nhà cung cấp" (khách trả hàng được HTsoft coi như NCC).
 *
 * Luồng:
 *  - Báo cáo Tổng hợp bán hàng (loại Trả hàng): cột Còn nợ = Tổng hoàn − Đã chi (phiếu con
 *    loại 7/8) − Đã đối trừ (đổi trả). Còn nợ > 0 → nút "Trả lại tiền".
 *  - Modal: thông tin như HTsoft (khách, NV, lý do chi CNBL, ngân hàng rút — trống = tiền mặt,
 *    diễn giải, số phiếu kế tiếp do HTsoft cấp theo chi nhánh).
 *  - Lưu: HTsoft là GỐC → ghi MUAPTT+MUACTPTT (connector payReturn, tự trừ quỹ/ngân hàng + cộng
 *    đã-trả của phiếu hoàn) → OK mới tạo phiếu chi LOCAL (loại 8) là CON của phiếu hoàn, mã = mã
 *    HTsoft. Tắt đẩy / phiếu hoàn chưa lên HTsoft → chỉ tạo local với mã tạm "BT…" (độc lập được).
 *
 * Chống trả trùng: GET_LOCK theo phiếu hoàn + tính lại còn nợ ngay trước khi ghi.
 *
 * TỰ ĐỘNG (hoàn hàng KHÔNG đổi trả): ngay sau khi phiếu hoàn commit + đẩy HTsoft (hook
 * tgs_pos_return_committed priority 20), on_return_committed (priority 30) tự trả HẾT còn nợ:
 * HTsoft OK → phiếu chi local mang mã HTsoft (theo chi nhánh site đang kết nối); HTsoft lỗi →
 * VẪN tạo phiếu chi local mã BT, đánh dấu pending_htsoft. Khi phiếu hoàn được đẩy (lại) lên
 * HTsoft (hook tgs_pos_htsoft_return_pushed) → sync_pending đẩy nốt phiếu chi treo + ghi mã HTsoft.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Return_Payment
{
    const TYPE_RETURN  = 11;
    const TYPE_PAYMENT = 8;
    const APPROVED     = 1;
    const STATUS_DONE  = 4;
    const SOURCE_POS   = 1;

    public static function init()
    {
        add_action('wp_ajax_tgs_pos_return_payment_info', [__CLASS__, 'ajax_info']);
        add_action('wp_ajax_tgs_pos_return_payment_save', [__CLASS__, 'ajax_save']);
        // Sau HTsoft push phiếu hoàn (priority 20) → tự trả tiền khách.
        add_action('tgs_pos_return_committed', [__CLASS__, 'on_return_committed'], 30, 2);
        add_action('tgs_pos_htsoft_return_pushed', [__CLASS__, 'sync_pending'], 10, 2);
    }

    /* ----------------------------------------------------------------- dữ liệu */

    private static function T()
    {
        global $wpdb;
        return [
            'ledger' => $wpdb->prefix . 'local_ledger',
            'meta'   => $wpdb->prefix . 'local_ledger_meta',
            'person' => $wpdb->prefix . 'local_ledger_person',
        ];
    }

    /** Phiếu hoàn local (loại 11, đã duyệt, chưa xoá). null nếu không hợp lệ. */
    private static function return_row($return_id)
    {
        global $wpdb;
        $t = self::T();
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_id, local_ledger_code, local_ledger_total_amount, local_ledger_person_id,
                    local_ledger_item_id, local_ledger_parent_id, created_at
               FROM {$t['ledger']}
              WHERE local_ledger_id=%d AND local_ledger_type=%d AND local_ledger_approver_status=%d
                AND (is_deleted=0 OR is_deleted IS NULL)",
            (int) $return_id, self::TYPE_RETURN, self::APPROVED
        ), ARRAY_A);
        return $row ?: null;
    }

    /** Đã chi (phiếu con loại 7/8 đã duyệt) theo từng phiếu hoàn. */
    public static function paid_map(array $return_ids)
    {
        global $wpdb;
        $ids = array_values(array_filter(array_map('intval', $return_ids)));
        if (!$ids) {
            return [];
        }
        $t = self::T();
        $ph = implode(',', array_fill(0, count($ids), '%d'));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT local_ledger_parent_id AS pid, SUM(local_ledger_total_amount) AS paid
               FROM {$t['ledger']}
              WHERE local_ledger_parent_id IN ($ph) AND local_ledger_type IN (7,8)
                AND local_ledger_approver_status=%d AND (is_deleted=0 OR is_deleted IS NULL)
              GROUP BY local_ledger_parent_id",
            array_merge($ids, [self::APPROVED])
        ), ARRAY_A) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['pid']] = round((float) $r['paid']);
        }
        return $out;
    }

    /**
     * Đã ĐỐI TRỪ (đổi trả) theo từng phiếu hoàn: phiếu bán mới của đổi trả ghi các dòng
     * payment_receipts {offset_netting, offset_return_ledger_id, amount} (xem
     * TGS_POS_HTsoft_Invoice_Push::maybe_link_return_offset). Quét meta có 'offset_netting'.
     */
    public static function offset_map(array $return_ids, $since = '')
    {
        global $wpdb;
        $want = array_flip(array_values(array_filter(array_map('intval', $return_ids))));
        if (!$want) {
            return [];
        }
        $t = self::T();
        $since = $since !== '' ? $since : '1970-01-01 00:00:00';
        $rows = $wpdb->get_col($wpdb->prepare(
            "SELECT m.local_ledger_meta_value
               FROM {$t['ledger']} d
               JOIN {$t['meta']} m ON m.local_ledger_meta_id = d.local_ledger_meta_id
              WHERE d.local_ledger_type = 10 AND (d.is_deleted=0 OR d.is_deleted IS NULL)
                AND d.created_at >= %s AND m.local_ledger_meta_value LIKE %s",
            $since, '%offset_netting%'
        )) ?: [];
        $out = [];
        foreach ($rows as $raw) {
            $m = json_decode((string) $raw, true);
            foreach ((array) ($m['payment_receipts'] ?? []) as $rc) {
                if (empty($rc['offset_netting'])) {
                    continue;
                }
                $rid = (int) ($rc['offset_return_ledger_id'] ?? 0);
                if (isset($want[$rid])) {
                    $out[$rid] = ($out[$rid] ?? 0) + round((float) ($rc['amount'] ?? 0));
                }
            }
        }
        return $out;
    }

    /** Còn nợ khách (local) của 1 phiếu hoàn. */
    private static function local_balance(array $ret)
    {
        $id = (int) $ret['local_ledger_id'];
        $total = round((float) $ret['local_ledger_total_amount']);
        $paid = self::paid_map([$id])[$id] ?? 0;
        $offset = self::offset_map([$id], date('Y-m-d H:i:s', strtotime((string) $ret['created_at']) - DAY_IN_SECONDS))[$id] ?? 0;
        return ['total' => $total, 'paid' => $paid, 'offset' => $offset, 'con_no' => max(0, $total - $paid - $offset)];
    }

    private static function customer(array $ret)
    {
        global $wpdb;
        $t = self::T();
        $pid = (int) ($ret['local_ledger_person_id'] ?? 0);
        if ($pid <= 0 || $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t['person'])) !== $t['person']) {
            return ['code' => 'KL', 'name' => 'Khách lẻ'];
        }
        $p = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_person_code AS code, local_ledger_person_name AS name FROM {$t['person']} WHERE local_ledger_person_id=%d",
            $pid
        ), ARRAY_A);
        return ['code' => (string) ($p['code'] ?? 'KL'), 'name' => (string) ($p['name'] ?? 'Khách lẻ')];
    }

    private static function banks()
    {
        global $wpdb;
        $t = $wpdb->base_prefix . 'htsoft_nganhang';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return [];
        }
        return array_map(static function ($r) {
            return ['id' => (string) $r['ID'], 'code' => (string) $r['Code'], 'name' => (string) $r['Name'], 'acc' => (string) $r['AccNumber']];
        }, $wpdb->get_results("SELECT ID, Code, Name, AccNumber FROM {$t} ORDER BY Code", ARRAY_A) ?: []);
    }

    private static function default_shift()
    {
        return ((int) current_time('G')) < 13 ? 'Ca sáng' : 'Ca chiều';
    }

    /* -------------------------------------------------------------------- info */

    public static function info($return_id)
    {
        $ret = self::return_row($return_id);
        if (!$ret) {
            return new WP_Error('not_found', 'Không thấy phiếu hoàn hợp lệ.');
        }
        $bal = self::local_balance($ret);
        $bhtcode = class_exists('TGS_POS_HTsoft_Invoice_Push') && method_exists('TGS_POS_HTsoft_Invoice_Push', 'return_bhtcode')
            ? TGS_POS_HTsoft_Invoice_Push::return_bhtcode((int) $ret['local_ledger_id']) : '';
        $ht = ($bhtcode !== '') ? TGS_POS_HTsoft_Invoice_Push::htsoft_return_payment_info($bhtcode) : null;
        $push = class_exists('TGS_POS_HTsoft_Invoice_Push') && TGS_POS_HTsoft_Invoice_Push::push_enabled();
        $cust = self::customer($ret);
        $user = wp_get_current_user();

        $htOk = is_array($ht) && !empty($ht['ok']);
        // HTsoft là gốc: có số HTsoft thì còn nợ lấy theo HTsoft.
        $conNo = $htOk ? (float) $ht['bht']['con_no'] : $bal['con_no'];
        return [
            'return_id'   => (int) $ret['local_ledger_id'],
            'return_code' => (string) $ret['local_ledger_code'],
            'bhtcode'     => $bhtcode,
            'mode'        => ($htOk && $push) ? 'htsoft' : 'local',
            'mode_note'   => ($htOk && $push) ? 'Ghi thẳng phiếu chi lên HTsoft (mã HTsoft cấp).'
                : ($bhtcode === '' ? 'Phiếu hoàn chưa có trên HTsoft — chỉ lưu phiếu chi tại BTsoft (mã tạm BT).'
                    : (!$push ? 'Shop đang TẮT đẩy HTsoft — chỉ lưu phiếu chi tại BTsoft (mã tạm BT).'
                        : 'Không đọc được HTsoft — chỉ lưu phiếu chi tại BTsoft (mã tạm BT).')),
            'next_code'   => $htOk && !empty($ht['next_code']) ? (string) $ht['next_code'] : 'BT (tạm)',
            'kh_code'     => $htOk ? (string) $ht['bht']['kh_code'] : $cust['code'],
            'kh_ten'      => $htOk ? (string) $ht['bht']['kh_ten'] : $cust['name'],
            'nv_code'     => $htOk ? (string) $ht['nv']['code'] : (string) $user->user_login,
            'nv_ten'      => $htOk ? (string) $ht['nv']['ten'] : (string) $user->display_name,
            'shifts'      => $htOk && !empty($ht['shifts']) ? $ht['shifts'] : ['Ca sáng', 'Ca chiều'],
            'default_ca'  => self::default_shift(),
            'reasons'     => $htOk && !empty($ht['reasons']) ? $ht['reasons'] : [['code' => 'CNBL', 'ten' => 'Trả tiền hàng bán trả lại']],
            'banks'       => self::banks(),
            'dien_giai'   => 'Trả tiền nhà cung cấp PN: ' . ($bhtcode !== '' ? $bhtcode : (string) $ret['local_ledger_code']),
            'ngay_tt'     => current_time('Y-m-d'),
            'line'        => [
                'ngay_hd' => $htOk ? (string) $ht['bht']['ngay'] : (string) $ret['created_at'],
                'so_hd'   => $bhtcode !== '' ? $bhtcode : (string) $ret['local_ledger_code'],
                'ly_do'   => $htOk ? (string) $ht['bht']['ly_do_nhap'] : 'NTH1',
                'han_tt'  => $htOk ? (string) $ht['bht']['han_tt'] : (string) $ret['created_at'],
                'tien_te' => $htOk ? (string) $ht['bht']['tien_te'] : 'VND',
                'ti_gia'  => $htOk ? (float) $ht['bht']['ti_gia'] : 1,
                'tong_no' => $htOk ? (float) $ht['bht']['tong'] : $bal['total'],
                'da_tra'  => $htOk ? (float) $ht['bht']['da_tra'] : $bal['paid'],
                'doi_tru' => $htOk ? (float) $ht['bht']['doi_tru'] : $bal['offset'],
                'con_no'  => $conNo,
            ],
            'local'       => $bal,
        ];
    }

    /* -------------------------------------------------------------------- lưu */

    public static function pay($return_id, array $in)
    {
        global $wpdb;
        $return_id = (int) $return_id;
        $lock = 'tgs_ret_pay_' . get_current_blog_id() . '_' . $return_id;
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)) !== 1) {
            return new WP_Error('busy', 'Phiếu này đang được trả tiền ở máy khác, thử lại sau ít giây.');
        }
        try {
            $info = self::info($return_id);
            if (is_wp_error($info)) {
                return $info;
            }
            $amount = round((float) ($in['amount'] ?? 0));
            $conNo = round((float) $info['line']['con_no']);
            $pushOn = class_exists('TGS_POS_HTsoft_Invoice_Push') && TGS_POS_HTsoft_Invoice_Push::push_enabled();
            if ($info['bhtcode'] !== '' && $pushOn) {
                // HTsoft là gốc: phiếu hoàn đã có trên HTsoft thì PHẢI đọc được công nợ HTsoft mới cho trả tay
                // (trả mù dễ làm dư công nợ khách). Tự động vẫn được tạo BT treo — sync_pending sẽ tự chặn theo HTsoft.
                if ($info['mode'] !== 'htsoft' && empty($in['auto'])) {
                    return new WP_Error('htsoft_read', 'Không đọc được công nợ HTsoft của phiếu ' . $info['bhtcode'] . ' — thử lại sau, chưa trả.');
                }
                if ($info['mode'] === 'htsoft' && $conNo <= 0) {
                    return new WP_Error('htsoft_paid', 'HTsoft: phiếu hoàn ' . $info['bhtcode'] . ' đã HẾT công nợ — không trả nữa (tránh dư công nợ khách).');
                }
            }
            if ($amount <= 0) {
                return new WP_Error('amount', 'Số tiền trả phải lớn hơn 0.');
            }
            if ($amount > $conNo) {
                return new WP_Error('amount', 'Số tiền trả vượt số còn nợ (' . number_format($conNo, 0, ',', '.') . 'đ).');
            }
            $nhid = sanitize_text_field((string) ($in['nhid'] ?? ''));
            $ldc = sanitize_text_field((string) ($in['ldc_code'] ?? 'CNBL')) ?: 'CNBL';
            $ca = sanitize_text_field((string) ($in['ca_ten'] ?? '')) ?: self::default_shift();
            $dienGiai = sanitize_text_field((string) ($in['dien_giai'] ?? '')) ?: $info['dien_giai'];

            $code = '';
            $ht = null;
            $htErr = '';
            if ($info['mode'] === 'htsoft') {
                $ht = TGS_POS_HTsoft_Invoice_Push::htsoft_pay_return($return_id, [
                    'bhtcode' => $info['bhtcode'], 'amount' => $amount, 'nhid' => $nhid,
                    'ldc_code' => $ldc, 'dien_giai' => $dienGiai, 'ca_ten' => $ca,
                ]);
                if (is_array($ht) && empty($ht['ok'])) {
                    $htErr = (string) ($ht['error'] ?? 'lỗi không rõ');
                    if (empty($in['auto'])) {
                        // Bấm tay: HTsoft là gốc — HTsoft từ chối thì KHÔNG tạo phiếu local.
                        return new WP_Error('htsoft', 'HTsoft từ chối: ' . $htErr);
                    }
                    // TỰ ĐỘNG: vẫn chi tiền cho khách ở BTsoft (mã BT), treo chờ đẩy lại HTsoft.
                    $ht = null;
                }
                $code = is_array($ht) ? (string) ($ht['mpttcode'] ?? '') : '';
            }
            if ($code === '') {
                $code = function_exists('tgs_shop_generate_ticket_code') ? tgs_shop_generate_ticket_code('BT') : ('BT-' . wp_rand(10000000, 99999999));
            }

            $ret = self::return_row($return_id);
            $t = self::T();
            $now = current_time('mysql');
            $uid = get_current_user_id();
            $bank = null;
            foreach ($info['banks'] as $b) {
                if ($b['id'] === $nhid) { $bank = $b; break; }
            }
            $meta = [
                'created_via'     => 'pos_return_payment',
                'return_code'     => $info['return_code'],
                'bhtcode'         => $info['bhtcode'],
                'receipt_method'  => $bank ? 'bank' : 'cash',
                'bank'            => $bank,
                'ly_do_chi'       => $ldc,
                'ca'              => $ca,
                'auto'            => !empty($in['auto']),
                // Chưa có phiếu chi trên HTsoft → chờ đẩy lại (sync_pending) khi phiếu hoàn lên HTsoft.
                'pending_htsoft'  => !is_array($ht),
                'htsoft_error'    => $htErr !== '' ? $htErr : ($info['mode'] === 'htsoft' ? '' : (string) $info['mode_note']),
                'nhid'            => $nhid,
                'dien_giai'       => $dienGiai,
                'htsoft'          => is_array($ht) ? ['mpttcode' => (string) ($ht['mpttcode'] ?? ''), 'mpttid' => (string) ($ht['mpttid'] ?? ''),
                    'paid_by_cash' => (int) ($ht['paid_by_cash'] ?? 1), 'con_no_sau' => (float) ($ht['con_no_sau'] ?? 0), 'at' => $now] : null,
            ];
            $wpdb->insert($t['meta'], [
                'local_ledger_meta_value' => wp_json_encode($meta, JSON_UNESCAPED_UNICODE),
                'user_id' => $uid, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $meta_id = (int) $wpdb->insert_id;
            $ok = $wpdb->insert($t['ledger'], [
                'local_ledger_code'           => $code,
                'local_ledger_title'          => 'Phiếu chi ' . $code . ' (Trả tiền hàng bán trả lại ' . ($info['bhtcode'] ?: $info['return_code']) . ')',
                'local_ledger_type'           => self::TYPE_PAYMENT,
                'local_ledger_note'           => $dienGiai,
                'local_ledger_item_id'        => (string) ($ret['local_ledger_item_id'] ?? ''),
                'local_ledger_total_amount'   => $amount,
                'local_ledger_person_id'      => (int) ($ret['local_ledger_person_id'] ?? 0) ?: null,
                'local_ledger_parent_id'      => $return_id,
                'local_ledger_source'         => self::SOURCE_POS,
                'local_ledger_status'         => self::STATUS_DONE,
                'local_ledger_approver_status' => self::APPROVED,
                'local_ledger_approver_id'    => $uid,
                'local_ledger_meta_id'        => $meta_id ?: null,
                'local_ledger_code_source'    => is_array($ht) ? (string) ($ht['mpttcode'] ?? '') : '',
                'local_ledger_ticket_date'    => current_time('Y-m-d'),
                'user_id'                     => $uid,
                'is_deleted'                  => 0,
                'created_at'                  => $now,
                'updated_at'                  => $now,
            ]);
            if (!$ok) {
                // HTsoft đã ghi mà local lỗi → báo rõ để đối soát (không mất dấu phiếu HTsoft).
                error_log('[TGS POS] return payment local insert loi (return ' . $return_id . ', HTsoft ' . $code . '): ' . $wpdb->last_error);
                return new WP_Error('local', 'Đã ghi HTsoft (' . $code . ') nhưng lưu phiếu chi tại BTsoft lỗi — báo kỹ thuật đối soát.');
            }
            return [
                'code' => $code, 'amount' => $amount, 'htsoft' => is_array($ht),
                'con_no_sau' => max(0, $conNo - $amount),
                'htsoft_error' => $htErr,
                'message' => is_array($ht)
                    ? 'Đã trả ' . number_format($amount, 0, ',', '.') . 'đ — phiếu chi HTsoft ' . $code . '.'
                    : 'Đã trả ' . number_format($amount, 0, ',', '.') . 'đ — phiếu chi tạm ' . $code . ' (chưa lên HTsoft).',
            ];
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    /* ------------------------------------------------------------- tự động */

    /**
     * Hoàn hàng KHÔNG đổi trả vừa commit → tự trả HẾT còn nợ cho khách (lý do CNBL, tiền mặt).
     * Chạy SAU khi phiếu hoàn đã đẩy HTsoft (priority 30 > 20). Không bao giờ ném lỗi ra ngoài.
     * Tắt bằng filter 'tgs_pos_return_auto_refund' = false.
     */
    public static function on_return_committed($result, $args = [])
    {
        if (!is_array($result) || !empty($result['idempotent_replay'])) {
            return;
        }
        if (is_array($args) && !empty($args['is_exchange'])) {
            return; // đổi trả: đã đối trừ ở phiếu bán mới
        }
        $rid = (int) ($result['return_ledger_id'] ?? 0);
        if ($rid <= 0 || round((float) ($result['total_return_amount'] ?? 0)) <= 0) {
            return;
        }
        if (!apply_filters('tgs_pos_return_auto_refund', true, $rid, $result)) {
            return;
        }
        try {
            $info = self::info($rid);
            if (is_wp_error($info) || round((float) $info['line']['con_no']) <= 0) {
                return;
            }
            $r = self::pay($rid, [
                'amount'   => $info['line']['con_no'],
                'nhid'     => '',          // tiền mặt
                'ldc_code' => 'CNBL',
                'ca_ten'   => self::default_shift(),
                'auto'     => true,
            ]);
            if (is_wp_error($r)) {
                error_log('[TGS POS] Tu tra tien phieu hoan ' . $rid . ' loi: ' . $r->get_error_message());
            } elseif (empty($r['htsoft'])) {
                error_log('[TGS POS] Tu tra tien phieu hoan ' . $rid . ': phieu chi tam ' . $r['code'] . ' chua len HTsoft. ' . ($r['htsoft_error'] ?? ''));
            }
        } catch (\Throwable $e) {
            error_log('[TGS POS] Tu tra tien phieu hoan ' . $rid . ' exception: ' . $e->getMessage());
        }
    }

    /**
     * Phiếu hoàn đã có trên HTsoft → đẩy nốt các phiếu chi trả khách còn TREO (mã BT,
     * pending_htsoft) lên HTsoft rồi ghi mã HTsoft về local. Idempotent, best-effort.
     */
    public static function sync_pending($return_id, $bhtcode = '')
    {
        global $wpdb;
        $return_id = (int) $return_id;
        if ($return_id <= 0 || !class_exists('TGS_POS_HTsoft_Invoice_Push') || !TGS_POS_HTsoft_Invoice_Push::push_enabled()) {
            return;
        }
        $t = self::T();
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT l.local_ledger_id, l.local_ledger_code, l.local_ledger_title, l.local_ledger_total_amount,
                    m.local_ledger_meta_id, m.local_ledger_meta_value
               FROM {$t['ledger']} l JOIN {$t['meta']} m ON m.local_ledger_meta_id = l.local_ledger_meta_id
              WHERE l.local_ledger_parent_id=%d AND l.local_ledger_type=%d AND l.local_ledger_approver_status=%d
                AND (l.is_deleted=0 OR l.is_deleted IS NULL) AND m.local_ledger_meta_value LIKE %s
              ORDER BY l.local_ledger_id",
            $return_id, self::TYPE_PAYMENT, self::APPROVED, '%"pending_htsoft":true%'
        ), ARRAY_A) ?: [];
        if (!$rows) {
            return;
        }
        $bhtcode = (string) $bhtcode !== '' ? (string) $bhtcode : TGS_POS_HTsoft_Invoice_Push::return_bhtcode($return_id);
        if ($bhtcode === '') {
            return;
        }
        $lock = 'tgs_ret_pay_' . get_current_blog_id() . '_' . $return_id;
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)) !== 1) {
            return;
        }
        try {
            foreach ($rows as $row) {
                $meta = json_decode((string) $row['local_ledger_meta_value'], true) ?: [];
                $now = current_time('mysql');
                $save_meta = static function (array $m) use ($wpdb, $t, $row, $now) {
                    $wpdb->update($t['meta'], ['local_ledger_meta_value' => wp_json_encode($m, JSON_UNESCAPED_UNICODE), 'updated_at' => $now],
                        ['local_ledger_meta_id' => (int) $row['local_ledger_meta_id']]);
                };
                $ht_info = TGS_POS_HTsoft_Invoice_Push::htsoft_return_payment_info($bhtcode);
                if (!is_array($ht_info) || empty($ht_info['ok'])) {
                    break; // không đọc được HTsoft → để lần sau
                }
                $conNo = round((float) $ht_info['bht']['con_no']);
                $amount = min(round((float) $row['local_ledger_total_amount']), $conNo);
                if ($amount <= 0) {
                    // HTsoft đã hết nợ (vd kế toán tự trả bên HTsoft) → thôi treo, ghi chú lại.
                    $meta['pending_htsoft'] = false;
                    $meta['htsoft_error'] = 'HTsoft đã hết nợ phiếu hoàn — không đẩy phiếu chi.';
                    $save_meta($meta);
                    continue;
                }
                $ht = TGS_POS_HTsoft_Invoice_Push::htsoft_pay_return($return_id, [
                    'bhtcode' => $bhtcode, 'amount' => $amount, 'nhid' => (string) ($meta['nhid'] ?? ''),
                    'ldc_code' => (string) ($meta['ly_do_chi'] ?? 'CNBL'), 'ca_ten' => (string) ($meta['ca'] ?? self::default_shift()),
                    'dien_giai' => 'Trả tiền nhà cung cấp PN: ' . $bhtcode,
                ]);
                if (!is_array($ht) || empty($ht['ok']) || (string) ($ht['mpttcode'] ?? '') === '') {
                    $meta['htsoft_error'] = is_array($ht) ? (string) ($ht['error'] ?? 'lỗi không rõ') : 'Không ghi được HTsoft.';
                    $save_meta($meta);
                    error_log('[TGS POS] Day lai phieu chi tra khach ' . $row['local_ledger_code'] . ' loi: ' . $meta['htsoft_error']);
                    continue;
                }
                $code = (string) $ht['mpttcode'];
                $old = (string) $row['local_ledger_code'];
                $meta['pending_htsoft'] = false;
                $meta['htsoft_error'] = '';
                $meta['bhtcode'] = $bhtcode;
                $meta['htsoft'] = ['mpttcode' => $code, 'mpttid' => (string) ($ht['mpttid'] ?? ''),
                    'paid_by_cash' => (int) ($ht['paid_by_cash'] ?? 1), 'con_no_sau' => (float) ($ht['con_no_sau'] ?? 0),
                    'at' => $now, 'old_code' => $old];
                $save_meta($meta);
                $wpdb->update($t['ledger'], [
                    'local_ledger_code'        => $code,
                    'local_ledger_code_source' => $code,
                    'local_ledger_title'       => str_replace($old, $code, (string) $row['local_ledger_title']),
                    'updated_at'               => $now,
                ], ['local_ledger_id' => (int) $row['local_ledger_id']]);
            }
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    /* -------------------------------------------------------------------- ajax */

    private static function guard()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Phiên đăng nhập đã hết.'], 403);
        }
    }

    public static function ajax_info()
    {
        self::guard();
        $r = self::info((int) ($_POST['return_id'] ?? 0));
        if (is_wp_error($r)) {
            wp_send_json_error(['message' => $r->get_error_message()]);
        }
        wp_send_json_success($r);
    }

    public static function ajax_save()
    {
        self::guard();
        $r = self::pay((int) ($_POST['return_id'] ?? 0), [
            'amount'    => $_POST['amount'] ?? 0,
            'nhid'      => wp_unslash($_POST['nhid'] ?? ''),
            'ldc_code'  => wp_unslash($_POST['ldc_code'] ?? ''),
            'ca_ten'    => wp_unslash($_POST['ca_ten'] ?? ''),
            'dien_giai' => wp_unslash($_POST['dien_giai'] ?? ''),
        ]);
        if (is_wp_error($r)) {
            wp_send_json_error(['message' => $r->get_error_message()]);
        }
        wp_send_json_success($r);
    }
}

TGS_POS_Return_Payment::init();
