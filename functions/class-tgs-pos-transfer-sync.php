<?php
/**
 * ĐỒNG BỘ PHIẾU CHUYỂN KHO NỘI BỘ TỪ HTsoft → BTsoft (per-shop materialize).
 *
 * HTsoft là GỐC. Mỗi shop POS tự poll HTsoft (transfersForShop) và materialize phần
 * của CHÍNH mình, KHÔNG ghi cross-blog lúc sync (HTsoft là bus đồng bộ):
 *   - shop = ĐẦU XUẤT (SRXUATID): tạo BNB(12)+con SALE(2) và AUTO DUYỆT (HTsoft đã trừ tồn nguồn).
 *   - shop = ĐẦU NHẬP (SRNHAPID): tạo MNB(13)+con PURCHASE(1) CHỜ DUYỆT → "hàng đi đường";
 *     shop bấm Duyệt (TGS_POS_Internal_Transfer_Service::approve) → cộng tồn + đẩy APPROVED về HTsoft.
 *
 * Idempotent theo (local_ledger_code_source = PCKCODE, local_ledger_type). Chỉ phiếu HTsoft
 * có NGAY >= mốc bật tính năng (option per-site, mặc định = ngày bật). Chạy lại KHÔNG nhân đôi.
 *
 * Tồn kho POS = Σ local_ledger_item của phiếu ĐÃ DUYỆT (item_type 1 cộng / 2 trừ), JOIN theo
 * local_product_sku = global_product_sku (xem class-tgs-pos-ajax-product.php). Phiếu CHỜ DUYỆT
 * không tính vào tồn nhưng tính "hàng đi đường" (in_transit). Vì thế MNB tạo ở trạng thái chờ.
 *
 * Xem tài liệu: docs/DONG_BO_CHUYEN_KHO_NOI_BO_HTSOFT.md
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Transfer_Sync
{
    /** Option per-site: mốc ngày (Y-m-d) bắt đầu đồng bộ. Bỏ qua phiếu HTsoft cũ hơn mốc. */
    const OPT_SINCE = 'tgs_pos_transfer_sync_since';

    /** Cửa sổ poll (ngày) — khớp htsoft_transfers_poll. */
    const POLL_DAYS = 7;

    /** Option per-blog: mốc THAY ĐỔI (HTsoft LASTCHANGE = MAX(UPDATEDDATE, SUBMITEDDATE, APPROVEDDATE,
     *  NgayChayHachToan)) LỚN NHẤT đã xử lý — chỉ kéo phiếu thay đổi sau mốc. Đổi tên key (trước là
     *  mốc UPDATEDDATE — HTsoft KHÔNG cập nhật cột này khi kế toán sửa/duyệt) → lần đầu quét lại
     *  toàn cửa sổ, tự vá các phiếu đã lệch. */
    const OPT_SEEN = 'tgs_pos_transfer_seen_lastchange';

    /** Lưới an toàn: cứ chừng này giây quét lại TOÀN cửa sổ POLL_DAYS (bỏ qua mốc) — bắt cả thay đổi
     *  không chạm cột ngày nào (sửa dòng trực tiếp, lệch giờ…). reconcile idempotent nên vô hại. */
    const FULL_RESCAN_SEC = 1800;

    /** Vùng đệm (giây): khi lọc theo mốc thì LÙI lại chừng này để tự-lành (idempotent nên quét lại vô hại,
     *  phòng lệch giờ web↔SQL hoặc phiếu sát mốc). 900s = 15 phút. */
    const SEEN_OVERLAP_SEC = 900;

    /* ---- Cầu tới hằng/loại của service nội bộ (giữ 1 nguồn sự thật) ---- */
    private static function svc()
    {
        return 'TGS_POS_Internal_Transfer_Service';
    }
    private static function type_export()   { return (int) call_user_func([self::svc(), 'type_export']); }
    private static function type_import()   { return (int) call_user_func([self::svc(), 'type_import']); }
    private static function type_sale()     { return (int) call_user_func([self::svc(), 'type_sale']); }
    private static function type_purchase() { return (int) call_user_func([self::svc(), 'type_purchase']); }

    /**
     * Mốc ngày đồng bộ (Y-m-d) — CHẶN phiếu HTsoft có NGAY (ngày chứng từ) < mốc.
     * MẶC ĐỊNH RỖNG: dựa vào cửa sổ poll 7 ngày để loại phiếu cũ (phiếu Excel nhập tay
     * hàng tháng nằm ngoài cửa sổ → tự loại), KHÔNG chặn thêm phiếu 1-2 ngày gần đây.
     * Admin muốn chặt hơn: đặt option `tgs_pos_transfer_sync_since` (Y-m-d) hoặc filter cùng tên.
     */
    public static function cutoff_date()
    {
        $v = (string) apply_filters('tgs_pos_transfer_sync_since', get_option(self::OPT_SINCE, ''));
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
    }

    /** Giãn cách tối thiểu giữa 2 lần auto-sync (giây). */
    const AUTO_THROTTLE_SEC = 60;

    /**
     * Auto-sync khi mở màn "Phiếu nội bộ" — throttle theo transient để không đập HTsoft
     * mỗi lần lọc/refresh. Trả SỐ phiếu vừa tạo (để client toast báo), null nếu bị throttle.
     */
    public static function maybe_auto_sync()
    {
        $key = 'tgs_pos_transfer_autosync_' . get_current_blog_id();
        if (get_transient($key)) {
            return null; // vừa chạy < throttle → bỏ qua
        }
        set_transient($key, 1, self::AUTO_THROTTLE_SEC);
        try {
            $r = self::sync_current_shop(false);
            $s = is_array($r) ? ($r['summary'] ?? []) : [];
            return ['created' => (int) ($s['created'] ?? 0), 'updated' => (int) ($s['updated'] ?? 0)];
        } catch (\Throwable $e) {
            error_log('[TGS POS] auto transfer sync loi: ' . $e->getMessage());
            return ['created' => 0, 'updated' => 0];
        }
    }

    /** srid chi nhánh của shop hiện tại (theo blog). '' nếu chưa cấu hình. */
    private static function branch_srid()
    {
        if (!class_exists('TGS_POS_HTsoft_Sale_Code')) {
            return '';
        }
        $b = TGS_POS_HTsoft_Sale_Code::branch();
        return trim((string) ($b['srid'] ?? ''));
    }

    /**
     * Cột transfer_ledger.partner_srid đã có chưa. TỰ THÊM nếu thiếu (self-heal) — bảng
     * transfer_ledger là PER-BLOG (không đụng bảng global) nên ALTER an toàn, không chờ
     * admin_init chạy migration. Guard SHOW COLUMNS → idempotent. Cache/request.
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
     * Sau khi cột partner_srid vừa được thêm: XÓA mốc watermark 1 LẦN để lần sync kế tiếp quét
     * lại toàn cửa sổ POLL_DAYS → materialize re-touch phiếu cũ → backfill_partner_blog điền
     * partner_srid (hiện tên "Nơi đối ứng" cho phiếu cũ). Guard bằng option để chỉ chạy 1 lần.
     */
    private static function maybe_reset_seen_for_srid_backfill()
    {
        if (!self::has_partner_srid_col()) {
            return; // cột chưa có → chờ migration, chưa cần reset
        }
        $flag = 'tgs_pos_transfer_srid_reset_v1';
        if (get_option($flag)) {
            return;
        }
        delete_option(self::OPT_SEEN); // ép quét full cửa sổ ở lần sync này
        update_option($flag, current_time('mysql'), false);
    }

    /** Chuẩn hóa srid/mã chi nhánh để so khớp: chữ hoa + bỏ số 0 ở đầu ("02001" == "2001"). */
    private static function norm_srid($srid)
    {
        $s = strtoupper(trim((string) $srid));
        // Bỏ 0 đầu nếu là mã toàn số (02001 -> 2001); giữ nguyên nếu có chữ.
        if ($s !== '' && ctype_digit($s)) {
            $s = ltrim($s, '0');
            if ($s === '') { $s = '0'; }
        }
        return $s;
    }

    /**
     * Tìm blog_id của chi nhánh theo srid HTsoft (để điền "Nơi đối ứng").
     *
     * 1) Ưu tiên network option `tgs_multisite_hierarchy_data` (sites[blog].htsoft_srid).
     * 2) Fallback bảng `wp_blogs.tgs_site_code` — đúng như user chỉ: mã chi nhánh <-> blog_id.
     * Cả hai đều khớp theo dạng chuẩn hóa (bỏ 0 đầu) để tránh lệch "02001" vs "2001".
     * Kết quả cache theo srid chuẩn hóa cho cả request. 0 nếu không thấy.
     */
    private static function blog_for_srid($srid)
    {
        $srid = trim((string) $srid);
        if ($srid === '') {
            return 0;
        }

        static $map = null; // norm_srid => blog_id
        if ($map === null) {
            $map = [];

            // (1) hierarchy option
            $key = defined('TGS_HIERARCHY_OPTION_KEY') ? TGS_HIERARCHY_OPTION_KEY : 'tgs_multisite_hierarchy_data';
            $raw = get_site_option($key, '');
            if ($raw) {
                $data  = is_array($raw) ? $raw : json_decode((string) $raw, true);
                $sites = (is_array($data) && !empty($data['sites'])) ? $data['sites'] : [];
                foreach ($sites as $bid => $info) {
                    $ns = self::norm_srid($info['htsoft_srid'] ?? '');
                    if ($ns !== '' && !isset($map[$ns])) {
                        $map[$ns] = (int) $bid;
                    }
                }
            }

            // (2) wp_blogs.tgs_site_code (không đè cái đã có ở bước 1)
            global $wpdb;
            $table = $wpdb->base_prefix . 'blogs';
            $has_col = $wpdb->get_var("SHOW COLUMNS FROM {$table} LIKE 'tgs_site_code'");
            if ($has_col) {
                $rows = $wpdb->get_results(
                    "SELECT blog_id, tgs_site_code FROM {$table} WHERE tgs_site_code IS NOT NULL AND tgs_site_code <> ''",
                    ARRAY_A
                ) ?: [];
                foreach ($rows as $r) {
                    $ns = self::norm_srid($r['tgs_site_code'] ?? '');
                    if ($ns !== '' && !isset($map[$ns])) {
                        $map[$ns] = (int) $r['blog_id'];
                    }
                }
            }
        }

        return $map[self::norm_srid($srid)] ?? 0;
    }

    /** Vá blog "Nơi đối ứng" cho phiếu ĐÃ tạo trước còn để trống (0). */
    private static function backfill_partner_blog(array $phieu, $direction, $ledger_id)
    {
        global $wpdb;
        $T = $wpdb->prefix . 'transfer_ledger';
        $blog_id = get_current_blog_id();
        $now = current_time('mysql');
        $partner_srid = trim((string) ($direction === 'in' ? ($phieu['SRXUATID'] ?? '') : ($phieu['SRNHAPID'] ?? '')));
        $has_srid_col = self::has_partner_srid_col(); // cột có thể chưa có (migration chưa áp)
        if ($direction === 'in') {
            $partner = self::blog_for_srid($phieu['SRXUATID'] ?? '');
            // Vá SRID đối ứng cho phiếu cũ còn trống (để hiện tên qua htsoft_chinhanh).
            if ($has_srid_col && $partner_srid !== '') {
                $wpdb->query($wpdb->prepare(
                    "UPDATE {$T} SET partner_srid=%s, updated_at=%s
                      WHERE destination_blog_id=%d AND destination_ledger_id=%d
                        AND (partner_srid IS NULL OR partner_srid='')",
                    $partner_srid, $now, $blog_id, (int) $ledger_id));
            }
            if ($partner <= 0) { return; }
            $wpdb->query($wpdb->prepare(
                "UPDATE {$T} SET source_blog_id=%d, updated_at=%s
                  WHERE destination_blog_id=%d AND destination_ledger_id=%d
                    AND (source_blog_id IS NULL OR source_blog_id=0)",
                $partner, $now, $blog_id, (int) $ledger_id));
        } else {
            $partner = self::blog_for_srid($phieu['SRNHAPID'] ?? '');
            if ($has_srid_col && $partner_srid !== '') {
                $wpdb->query($wpdb->prepare(
                    "UPDATE {$T} SET partner_srid=%s, updated_at=%s
                      WHERE source_blog_id=%d AND source_ledger_id=%d
                        AND (partner_srid IS NULL OR partner_srid='')",
                    $partner_srid, $now, $blog_id, (int) $ledger_id));
            }
            if ($partner <= 0) { return; }
            $wpdb->query($wpdb->prepare(
                "UPDATE {$T} SET destination_blog_id=%d, updated_at=%s
                  WHERE source_blog_id=%d AND source_ledger_id=%d
                    AND (destination_blog_id IS NULL OR destination_blog_id=0)",
                $partner, $now, $blog_id, (int) $ledger_id));
        }
    }

    /**
     * Đồng bộ cho shop HIỆN TẠI. $dry=true → chỉ TÍNH sẽ làm gì, KHÔNG ghi.
     * @return array ['ok'=>bool,'source'=>'htsoft|local','cutoff'=>..,'results'=>[..],'summary'=>[..]]
     */
    public static function sync_current_shop($dry = false, $full = false)
    {
        if ($dry) {
            return self::sync_current_shop_inner(true, $full);
        }
        // Khóa theo shop: quét nền 60s + mở màn "Phiếu nội bộ" có thể chạy CÙNG LÚC → cùng 1 thay đổi
        // bị xử lý + ghi nhật ký 2 lần. Lượt đến sau bỏ qua (lượt đang chạy đã làm hết việc).
        global $wpdb;
        $lock = 'tgs_transfer_sync_' . get_current_blog_id();
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== 1) {
            return ['ok' => true, 'source' => 'htsoft', 'results' => [], 'summary' => ['polled' => 0, 'busy' => 1]];
        }
        try {
            return self::sync_current_shop_inner(false, $full);
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    private static function sync_current_shop_inner($dry, $full)
    {
        $srid = self::branch_srid();
        if ($srid === '') {
            return ['ok' => false, 'source' => 'local', 'error' => 'Shop chưa cấu hình chi nhánh HTsoft.', 'results' => []];
        }
        if (!class_exists('TGS_POS_HTsoft_Invoice_Push')
            || !method_exists('TGS_POS_HTsoft_Invoice_Push', 'htsoft_transfers_poll')) {
            return ['ok' => false, 'source' => 'local', 'error' => 'Chưa sẵn sàng đọc HTsoft.', 'results' => []];
        }

        // Cột partner_srid vừa được thêm → 1 LẦN xóa mốc watermark để quét lại toàn cửa sổ,
        // materialize re-touch phiếu cũ → backfill_partner_blog điền partner_srid (hiện tên đối ứng).
        self::maybe_reset_seen_for_srid_backfill();

        // Watermark: chỉ kéo phiếu có UPDATEDDATE > mốc đã xử lý, LÙI lại 1 vùng đệm để tự-lành
        // (idempotent nên quét lại vài phiếu gần đây vô hại). Mốc rỗng (lần đầu) → null = quét full
        // cửa sổ POLL_DAYS để nạp ban đầu. KHÔNG cắt tải khi dry-run (preview cần thấy toàn cảnh).
        $seen  = (string) get_option(self::OPT_SEEN, '');
        $since = null;
        // Quét TOÀN cửa sổ khi: bấm tay ($full) hoặc đã quá FULL_RESCAN_SEC kể từ lần quét toàn bộ trước.
        $rescan_key = 'tgs_pos_transfer_full_rescan_' . get_current_blog_id();
        if (!$dry && !$full && !get_transient($rescan_key)) {
            $full = true;
        }
        if (!$dry && $full) {
            set_transient($rescan_key, 1, self::FULL_RESCAN_SEC);
        }
        if (!$dry && !$full && $seen !== '') {
            $ts = strtotime(substr($seen, 0, 19)); // cắt mili-giây (.mmm) để strtotime parse chắc
            if ($ts) { $since = date('Y-m-d H:i:s', $ts - self::SEEN_OVERLAP_SEC); }
        }

        $rows = TGS_POS_HTsoft_Invoice_Push::htsoft_transfers_poll($since, self::POLL_DAYS);
        if (!is_array($rows)) {
            // tắt đọc / thiếu connector → không có gì để đồng bộ (không lỗi)
            return ['ok' => true, 'source' => 'local', 'results' => [], 'summary' => ['polled' => 0]];
        }

        $cutoff  = self::cutoff_date();
        $results = [];
        $created = 0; $exists = 0; $skipped = 0; $updated = 0;

        $tally = static function ($r) use (&$created, &$exists, &$updated) {
            $a = $r['action'] ?? '';
            if ($a === 'created' || $a === 'would_create')      { $created++; }
            elseif ($a === 'updated' || $a === 'would_update')  { $updated++; }
            elseif ($a === 'exists')                            { $exists++; }
        };

        foreach ($rows as $row) {
            $pckcode = trim((string) ($row['PCKCODE'] ?? ''));
            $ngay    = substr((string) ($row['NGAY'] ?? ''), 0, 10);
            if ($pckcode === '') { continue; }
            if ($cutoff !== '' && $ngay !== '' && $ngay < $cutoff) { $skipped++; continue; }

            $is_dest = strcasecmp(trim((string) ($row['SRNHAPID'] ?? '')), $srid) === 0;
            $is_src  = strcasecmp(trim((string) ($row['SRXUATID'] ?? '')), $srid) === 0;

            if ($is_dest) { $r = self::materialize_side($row, 'in', $dry);  $results[] = $r; $tally($r); if (!$dry) { self::log_sync_result($row, 'in', $r); } }
            if ($is_src)  { $r = self::materialize_side($row, 'out', $dry); $results[] = $r; $tally($r); if (!$dry) { self::log_sync_result($row, 'out', $r); } }
        }

        // ─── GỠ PHIẾU BỊ XÓA/HỦY trên HTsoft (poll không thấy row đã mất) → đảo tồn về đúng.
        $voided = 0;
        foreach (self::reconcile_deleted($dry) as $vr) {
            $results[] = $vr;
            if (in_array($vr['action'] ?? '', ['voided', 'would_void'], true)) { $voided++; }
        }

        // Đẩy mốc = UPDATEDDATE LỚN NHẤT vừa kéo (poll đã lọc sẵn theo srid + sắp xếp UPDATEDDATE tăng).
        // Nhờ vùng đệm SEEN_OVERLAP_SEC nên phiếu lỡ lỗi vẫn được quét lại ~15' tới → tự-lành, không cần
        // checkpoint phức tạp. Không đẩy mốc khi dry-run.
        if (!$dry) {
            $max_upd = '';
            foreach ($rows as $row) {
                $u = (string) ($row['LASTCHANGE'] ?? ($row['UPDATEDDATE'] ?? ''));
                if ($u !== '' && $u > $max_upd) { $max_upd = $u; }
            }
            if ($max_upd !== '' && $max_upd > $seen) {
                update_option(self::OPT_SEEN, $max_upd, false);
            }
        }

        return [
            'ok'      => true,
            'source'  => 'htsoft',
            'dry'     => (bool) $dry,
            'cutoff'  => $cutoff,
            'results' => $results,
            'summary' => ['polled' => count($rows), 'created' => $created, 'updated' => $updated, 'exists' => $exists, 'skipped_old' => $skipped, 'voided' => $voided],
        ];
    }

    /**
     * Materialize MỘT phía của 1 phiếu HTsoft cho shop hiện tại.
     * $direction: 'in' (shop nhận → MNB chờ duyệt) | 'out' (shop xuất → BNB auto-duyệt).
     */
    private static function materialize_side(array $phieu, $direction, $dry)
    {
        global $wpdb;

        $pckcode = trim((string) ($phieu['PCKCODE'] ?? ''));
        $type    = ($direction === 'in') ? self::type_import() : self::type_export();
        $ledger  = $wpdb->prefix . 'local_ledger';

        // Idempotent: đã có phiếu cho PCKCODE + loại này?
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_id, COALESCE(local_ledger_approver_status,0) AS approver
               FROM {$ledger}
              WHERE local_ledger_code_source = %s AND local_ledger_type = %d
                AND (is_deleted = 0 OR is_deleted IS NULL)
              ORDER BY local_ledger_id DESC LIMIT 1",
            $pckcode,
            $type
        ), ARRAY_A);
        if ($existing) {
            $existing_id = (int) $existing['local_ledger_id'];
            $restored = false;
            if (!$dry) {
                // Tự VÁ "Nơi đối ứng" cho phiếu đã tạo trước đây còn bỏ trống blog (0).
                self::backfill_partner_blog($phieu, $direction, $existing_id);
                // Phiếu do HỆ THỐNG tự hủy (tưởng bị xóa trên HTsoft) mà nay HTsoft VẪN CÒN phiếu này
                // cho shop → khôi phục về đúng trạng thái HTsoft (shop tự hủy thì không đụng).
                if (self::restore_sync_voided($phieu, $direction, $existing_id)) {
                    $restored = true;
                    $existing['approver'] = (string) (int) $wpdb->get_var($wpdb->prepare(
                        "SELECT COALESCE(local_ledger_approver_status,0) FROM {$ledger} WHERE local_ledger_id=%d", $existing_id));
                }
            } elseif (self::restore_sync_voided($phieu, $direction, $existing_id, true)) {
                $restored = true; // xem trước: báo có phiếu sẽ khôi phục để nút "Đồng bộ HTsoft" chạy thật
            }
            // CÂN MỌI TRƯỜNG HỢP: LUÔN đồng bộ lại dòng hàng theo HTsoft (reconcile idempotent,
            // không lệch thì trả 0). Kể cả BTsoft ĐÃ DUYỆT mà kế toán HTsoft sửa/xóa sau đó →
            // vẫn điều chỉnh tồn về đúng HTsoft + GHI CHÚ "đã sửa sau duyệt" vào phiếu.
            $bt_pending    = ((int) $existing['approver'] === 0);
            $post_approval = !$bt_pending; // BTsoft đã duyệt rồi mới có thay đổi
            $diff = [];
            $changed = self::reconcile_items($phieu, $existing_id, $direction, $dry, $post_approval, $diff);
            $date_diff = self::reconcile_ticket_date($phieu, $existing_id, $dry);
            if ($date_diff) {
                $changed++;
                $diff[] = $date_diff;
            }
            if ($restored) {
                $changed++;
                $diff[] = ['k' => 'restore', 'from' => 'Đã hủy (hệ thống hủy nhầm)', 'to' => 'Khôi phục theo HTsoft'];
            }

            // KHOẢNG HỞ đã đóng: phiếu về BTsoft ở trạng thái CHỜ, rồi kế toán DUYỆT bên
            // HTsoft SAU đó → poll tự LẬT BTsoft sang ĐÃ DUYỆT (cả cha+con) cho tồn 2 bên
            // khớp. Chỉ chiều NHẬN (đầu xuất vốn luôn auto-duyệt lúc tạo).
            $htsoft_approved = ((int) ($phieu['APPROVED'] ?? 0) === 1);
            if ($direction === 'in' && $bt_pending && $htsoft_approved) {
                if (!$dry) {
                    self::approve_from_htsoft($existing_id);
                }
                return ['pckcode' => $pckcode, 'direction' => $direction,
                        'action' => $dry ? 'would_approve' : 'approved_synced',
                        'ledger_id' => $existing_id, 'changed' => $changed, 'diff' => $diff];
            }

            if ($changed > 0) {
                return ['pckcode' => $pckcode, 'direction' => $direction,
                        'action' => $dry ? 'would_update' : 'updated', 'ledger_id' => $existing_id,
                        'changed' => $changed, 'post_approval' => $post_approval, 'diff' => $diff];
            }
            return ['pckcode' => $pckcode, 'direction' => $direction, 'action' => 'exists', 'ledger_id' => $existing_id];
        }

        $lines = is_array($phieu['lines'] ?? null) ? $phieu['lines'] : [];
        $item_type = ($direction === 'in') ? self::type_purchase() : self::type_sale();
        $items = self::build_items($lines, $item_type);
        if (empty($items)) {
            return ['pckcode' => $pckcode, 'direction' => $direction, 'action' => 'no_items'];
        }
        $total = 0.0;
        foreach ($items as $it) { $total += (float) $it['quantity'] * (float) $it['price']; }

        // Đầu XUẤT luôn auto-duyệt (HTsoft đã trừ tồn nguồn). Đầu NHẬP: nếu HTsoft ĐÃ duyệt
        // thì tạo ĐÃ DUYỆT (tồn vào luôn, không "đi đường"); chưa duyệt thì CHỜ DUYỆT.
        $htsoft_approved = ((int) ($phieu['APPROVED'] ?? 0) === 1);
        $approved = ($direction === 'out') ? true : $htsoft_approved;

        if ($dry) {
            return [
                'pckcode' => $pckcode, 'direction' => $direction, 'action' => 'would_create',
                'type' => $type, 'items' => count($items), 'total' => $total,
                'approved' => $approved,
                'skus' => array_map(static function ($i) { return $i['local_product_sku'] . ':' . $i['quantity']; }, $items),
            ];
        }

        return self::insert_transfer($phieu, $direction, $items, $total, $type, $approved);
    }

    /**
     * G3 — đồng bộ lại DÒNG HÀNG của phiếu đã tồn tại theo HTsoft (kế toán sửa khi chờ duyệt).
     * So theo SKU: thêm dòng mới, XOÁ (soft) dòng bị bỏ, SỬA SL/giá nếu lệch. Cập nhật JSON + tổng.
     * $dry=true → chỉ ĐẾM số thay đổi, không ghi. Trả về số dòng thay đổi.
     */
    /** Dấu cảnh báo code TỰ gắn vào ghi chú khi kế toán sửa sau duyệt (không phải nội dung kế toán). */
    const NOTE_POST_APPROVAL = '⚠ [Kế toán HTsoft đã SỬA phiếu SAU khi shop duyệt — đã đồng bộ lại & điều chỉnh tồn]';

    /** Ghi chú gốc (bỏ các dấu do code tự gắn: cảnh báo sửa-sau-duyệt + dấu "tự duyệt theo HTsoft"). */
    private static function strip_note_markers($note)
    {
        $note = str_replace(self::NOTE_POST_APPROVAL, '', (string) $note);
        $note = preg_replace('/\s*✓ \[Kế toán DUYỆT bên HTsoft[^\]]*\]/u', '', $note);
        return trim((string) $note);
    }

    /**
     * G3 — đồng bộ lại DÒNG HÀNG + GHI CHÚ của phiếu đã tồn tại theo HTsoft.
     * So theo SKU: thêm dòng mới, XOÁ (soft) dòng bị bỏ, SỬA SL/giá/ghi chú dòng nếu lệch.
     * $diff (by-ref) nhận CHI TIẾT từng thay đổi (trước → sau) để ghi nhật ký.
     * $dry=true → chỉ ĐẾM, không ghi. Trả về số thay đổi.
     */
    private static function reconcile_items(array $phieu, $parent_id, $direction, $dry, $post_approval = false, &$diff = null)
    {
        global $wpdb;
        $diff = [];
        $L = $wpdb->prefix . 'local_ledger';
        $I = $wpdb->prefix . 'local_ledger_item';
        $child_type = ($direction === 'in') ? self::type_purchase() : self::type_sale();

        $child_id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_id FROM {$L} WHERE local_ledger_parent_id=%d AND local_ledger_type=%d
               AND (is_deleted=0 OR is_deleted IS NULL) ORDER BY local_ledger_id DESC LIMIT 1",
            $parent_id, $child_type));
        if ($child_id <= 0) {
            return 0;
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT local_ledger_item_id, local_product_sku, quantity, price, local_ledger_item_note,
                    local_ledger_item_product_name_cache AS name
               FROM {$I}
              WHERE local_ledger_id=%d AND (is_deleted=0 OR is_deleted IS NULL)", $child_id), ARRAY_A);
        $existing = [];
        foreach ($rows as $r) { $existing[(string) $r['local_product_sku']] = $r; }

        $lines = is_array($phieu['lines'] ?? null) ? $phieu['lines'] : [];
        $desired = [];
        foreach (self::build_items($lines, $child_type) as $it) { $desired[(string) $it['local_product_sku']] = $it; }

        $now = current_time('mysql');
        $q3 = static function ($v) { return round((float) $v, 3); };

        // ---- Dòng hàng ----
        $item_changes = 0;
        foreach ($desired as $sku => $it) {
            $sku  = (string) $sku; // mã toàn số: key mảng PHP bị ép int
            $name = (string) ($it['local_ledger_item_product_name_cache'] ?? '');
            if (isset($existing[$sku])) {
                $ex = $existing[$sku];
                // Cột DB là decimal(15,3): so ở ĐỘ CHÍNH XÁC 3 SỐ LẺ để reconcile HỘI TỤ (DONGIA HTsoft
                // là giá quy đổi lẻ vô hạn; so mịn hơn độ lưu thì poll nào cũng thấy "lệch").
                $qty_diff   = abs($q3($ex['quantity']) - $q3($it['quantity'])) > 0.0005;
                $price_diff = abs($q3($ex['price']) - $q3($it['price'])) > 0.0005;
                $old_ln = trim((string) ($ex['local_ledger_item_note'] ?? ''));
                $new_ln = trim((string) ($it['local_ledger_item_note'] ?? ''));
                $note_diff  = $old_ln !== $new_ln;
                if ($qty_diff || $price_diff || $note_diff) {
                    $item_changes++;
                    if ($qty_diff)   { $diff[] = ['k' => 'qty', 'sku' => $sku, 'name' => $name, 'from' => $q3($ex['quantity']), 'to' => $q3($it['quantity'])]; }
                    if ($price_diff) { $diff[] = ['k' => 'price', 'sku' => $sku, 'name' => $name, 'from' => $q3($ex['price']), 'to' => $q3($it['price'])]; }
                    if ($note_diff)  { $diff[] = ['k' => 'line_note', 'sku' => $sku, 'name' => $name, 'from' => $old_ln, 'to' => $new_ln]; }
                    if (!$dry) {
                        $wpdb->update($I, [
                            'quantity' => $it['quantity'], 'price' => $it['price'],
                            'local_ledger_item_unit_quantity' => $it['quantity'],
                            'local_ledger_item_note' => (string) ($it['local_ledger_item_note'] ?? ''),
                            'updated_at' => $now,
                        ], ['local_ledger_item_id' => (int) $ex['local_ledger_item_id']]);
                    }
                }
                unset($existing[$sku]);
            } else {
                $item_changes++;
                $diff[] = ['k' => 'add', 'sku' => $sku, 'name' => $name, 'to' => $q3($it['quantity']), 'price' => $q3($it['price'])];
                if (!$dry) {
                    $row = $it; $row['local_ledger_id'] = $child_id;
                    $wpdb->insert($I, $row);
                }
            }
        }
        foreach ($existing as $sku => $ex) { // còn lại = HTsoft đã bỏ → xoá mềm
            $item_changes++;
            $diff[] = ['k' => 'remove', 'sku' => (string) $sku, 'name' => (string) ($ex['name'] ?? ''), 'from' => $q3($ex['quantity'])];
            if (!$dry) {
                $wpdb->update($I, ['is_deleted' => 1, 'updated_at' => $now], ['local_ledger_item_id' => (int) $ex['local_ledger_item_id']]);
            }
        }

        // ---- Ghi chú phiếu (DIENGIAI) ----
        // So NỘI DUNG kế toán (bỏ các dấu code tự gắn) → không báo "vừa sửa" giả do chính dấu cảnh báo.
        $cur_note = (string) $wpdb->get_var($wpdb->prepare("SELECT local_ledger_note FROM {$L} WHERE local_ledger_id=%d", $parent_id));
        $base_cur = self::strip_note_markers($cur_note);
        $base_new = trim(self::compose_note($phieu, trim((string) ($phieu['PCKCODE'] ?? ''))));
        $note_changed = ($base_cur !== $base_new);
        if ($note_changed) {
            $diff[] = ['k' => 'note', 'from' => $base_cur, 'to' => $base_new];
        }

        $changed = $item_changes + ($note_changed ? 1 : 0);
        if ($changed > 0 && !$dry) {
            // Giữ dấu "tự duyệt" nếu có; gắn cảnh báo khi kế toán sửa SAU khi shop đã duyệt.
            $final = $base_new;
            if (preg_match('/✓ \[Kế toán DUYỆT bên HTsoft[^\]]*\]/u', $cur_note, $mm)) {
                $final .= ' ' . $mm[0];
            }
            if ($post_approval) {
                $final .= ' ' . self::NOTE_POST_APPROVAL;
            }
            $wpdb->update($L, ['local_ledger_note' => trim($final), 'updated_at' => $now], ['local_ledger_id' => $parent_id]);
        }

        if ($item_changes > 0 && !$dry) {
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT local_ledger_item_id FROM {$I} WHERE local_ledger_id=%d AND (is_deleted=0 OR is_deleted IS NULL)", $child_id));
            $ij = wp_json_encode(array_map('intval', $ids));
            $total = 0.0;
            foreach ($desired as $it) { $total += (float) $it['quantity'] * (float) $it['price']; }
            $wpdb->update($L, ['local_ledger_item_id' => $ij, 'local_ledger_total_amount' => $total, 'updated_at' => $now], ['local_ledger_id' => $child_id]);
            $wpdb->update($L, ['local_ledger_item_id' => $ij, 'local_ledger_total_amount' => $total, 'updated_at' => $now], ['local_ledger_id' => $parent_id]);
        }
        return $changed;
    }

    /**
     * Kế toán đổi NGÀY CHỨNG TỪ (NGAY) trên HTsoft → cập nhật local_ledger_ticket_date của cha + con
     * (báo cáo/thẻ kho theo đúng ngày). Trả mục diff nếu đổi, null nếu khớp.
     */
    private static function reconcile_ticket_date(array $phieu, $parent_id, $dry)
    {
        global $wpdb;
        $L = $wpdb->prefix . 'local_ledger';
        $ngay = substr((string) ($phieu['NGAY'] ?? ''), 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ngay)) {
            return null;
        }
        $cur = substr((string) $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_ticket_date FROM {$L} WHERE local_ledger_id=%d", $parent_id)), 0, 10);
        if ($cur === $ngay) {
            return null;
        }
        if (!$dry) {
            $now = current_time('mysql');
            $wpdb->query($wpdb->prepare(
                "UPDATE {$L} SET local_ledger_ticket_date=%s, updated_at=%s
                  WHERE (local_ledger_id=%d OR local_ledger_parent_id=%d) AND (is_deleted=0 OR is_deleted IS NULL)",
                $ngay, $now, $parent_id, $parent_id));
        }
        return ['k' => 'date', 'from' => $cur, 'to' => $ngay];
    }

    /**
     * Tự DUYỆT phiếu NHẬN (cha MNB + con nhập) theo HTsoft — dùng khi kế toán duyệt bên
     * HTsoft SAU khi phiếu đã về BTsoft ở trạng thái chờ. Chỉ LẬT CỜ trạng thái (giống hệt
     * lúc materialize mới với $approved=true); tồn POS tính theo Σ dòng đã duyệt nên vào ngay.
     * Ghi 1 ghi chú "tự duyệt theo HTsoft" (chạy 1 lần vì sau đó không còn ở trạng thái chờ).
     */
    private static function approve_from_htsoft($parent_id)
    {
        global $wpdb;
        $L   = $wpdb->prefix . 'local_ledger';
        $now = current_time('mysql');

        $approver = (int) constant(self::svc() . '::APPROVER_APPROVED');
        $pstatus  = (int) constant(self::svc() . '::LEDGER_STATUS_PARENT_APPROVED');
        $cstatus  = (int) constant(self::svc() . '::LEDGER_STATUS_CHILD_APPROVED');

        // Con nhập kho tự động của phiếu này.
        $child_id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_id FROM {$L} WHERE local_ledger_parent_id=%d AND local_ledger_type=%d
               AND (is_deleted=0 OR is_deleted IS NULL) ORDER BY local_ledger_id DESC LIMIT 1",
            $parent_id, self::type_purchase()));

        // Cha: lật duyệt + gắn ghi chú (nối vào ghi chú sẵn có, không đè).
        $cur_note = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_note FROM {$L} WHERE local_ledger_id=%d", $parent_id));
        $stamp = ' ✓ [Kế toán DUYỆT bên HTsoft — BTsoft tự duyệt theo lúc ' . date('d/m/Y H:i') . ']';
        $new_note = strpos($cur_note, 'BTsoft tự duyệt theo') === false ? trim($cur_note . $stamp) : $cur_note;

        $wpdb->update($L, [
            'local_ledger_approver_status' => $approver,
            'local_ledger_status'          => $pstatus,
            'local_ledger_note'            => $new_note,
            'updated_at'                   => $now,
        ], ['local_ledger_id' => $parent_id]);

        if ($child_id > 0) {
            $wpdb->update($L, [
                'local_ledger_approver_status' => $approver,
                'local_ledger_status'          => $cstatus,
                'updated_at'                   => $now,
            ], ['local_ledger_id' => $child_id]);
        }

        // transfer_ledger (chỉ để wp-admin/plugin cũ đọc) → ACCEPTED.
        $accepted = (int) constant(self::svc() . '::TRANSFER_ACCEPTED');
        $wpdb->update($wpdb->prefix . 'transfer_ledger',
            ['transfer_status' => $accepted, 'accepted_at' => $now, 'updated_at' => $now],
            ['destination_ledger_id' => $parent_id]);
    }

    /** Kênh nhật ký JSONL của phần chuyển kho. */
    const LOG_CHANNEL = 'transfer';

    /** Tên "Nơi đối ứng" thân thiện cho log (theo srid đối ứng của phiếu). */
    private static function partner_name_for_log(array $phieu, $direction)
    {
        $srid = trim((string) ($direction === 'in' ? ($phieu['SRXUATID'] ?? '') : ($phieu['SRNHAPID'] ?? '')));
        $blog = self::blog_for_srid($srid);
        if ($blog > 0 && method_exists(self::svc(), 'get_sites_info')) {
            $info = call_user_func([self::svc(), 'get_sites_info'], [$blog]);
            if (!empty($info[$blog]['name'])) {
                return (string) $info[$blog]['name'];
            }
        }
        // Đối ứng không phải shop WP → tên chi nhánh HTsoft đã đồng bộ (htsoft_chinhanh).
        if ($srid !== '' && class_exists('TGS_DM_Site')) {
            $label = TGS_DM_Site::branch_label($srid);
            if ($label !== '' && $label !== $srid) {
                return $label;
            }
        }
        return $srid !== '' ? ('Chi nhánh ' . $srid) : 'Chưa xác định';
    }

    /**
     * Ghi 1 dòng nhật ký JSONL cho kết quả materialize (chỉ khi CÓ thay đổi thật:
     * kéo mới / kế toán sửa / tự duyệt theo HTsoft). Bỏ qua 'exists', 'no_items', lỗi.
     */
    private static function log_sync_result(array $phieu, $direction, $r)
    {
        if (!class_exists('TGS_POS_Jsonl_Log') || !is_array($r)) {
            return;
        }
        $action = (string) ($r['action'] ?? '');

        if ($action === 'created') {
            $event = 'created';
        } elseif ($action === 'updated') {
            $event = !empty($r['post_approval']) ? 'edited_after_approve' : 'edited';
        } elseif ($action === 'approved_synced') {
            $event = 'approved_synced';
        } else {
            return; // exists / no_items / error → không ghi
        }

        $entry = [
            'event'     => $event,
            'actor'     => 'htsoft', // do phía HTsoft tác động, BTsoft đồng bộ theo
            'pckcode'   => (string) ($phieu['PCKCODE'] ?? ($r['pckcode'] ?? '')),
            'direction' => $direction, // in|out
            'partner'   => self::partner_name_for_log($phieu, $direction),
            'changed'   => (int) ($r['changed'] ?? 0),
            'ledger_id' => (int) ($r['ledger_id'] ?? 0),
            // DẤU VẾT HTsoft — trả lời "ai sửa/duyệt, lúc nào" khi kế toán hỏi vì sao thay đổi.
            'ht'        => self::htsoft_trace($phieu),
        ];
        // CHI TIẾT thay đổi (trước → sau) từng dòng/ghi chú/ngày.
        if (!empty($r['diff']) && is_array($r['diff'])) {
            $entry['diff'] = array_slice($r['diff'], 0, 300);
        }
        // Phiếu mới kéo về: lưu danh sách dòng hàng lúc nhận (để so về sau).
        if ($event === 'created') {
            $items = [];
            foreach ((array) ($phieu['lines'] ?? []) as $l) {
                $sku = trim((string) ($l['MHCODE'] ?? ''));
                if ($sku === '') { continue; }
                $items[] = ['sku' => $sku, 'name' => (string) ($l['MHTEN'] ?? ''), 'qty' => round((float) ($l['SOLUONG'] ?? 0), 3)];
            }
            $entry['items'] = array_slice($items, 0, 300);
            $entry['items_total'] = count($items);
        }
        TGS_POS_Jsonl_Log::write(self::LOG_CHANNEL, $entry);
    }

    /** Mốc thời gian + người thao tác phía HTsoft của 1 phiếu (chỉ các trường có giá trị). */
    private static function htsoft_trace(array $phieu)
    {
        $pick = static function ($v) { $v = trim((string) $v); return $v === '' ? null : substr($v, 0, 19); };
        $t = [
            'ngay'         => $pick($phieu['NGAY'] ?? ''),
            'lastchange'   => $pick($phieu['LASTCHANGE'] ?? ''),
            'submited'     => $pick($phieu['SUBMITEDDATE'] ?? ''),
            'submited_by'  => trim((string) ($phieu['SUBMITEDBY'] ?? '')),
            'approved'     => (int) ($phieu['APPROVED'] ?? 0),
            'approved_at'  => $pick($phieu['APPROVEDDATE'] ?? ''),
            'approved_by'  => trim((string) ($phieu['APPROVEDBY'] ?? '')),
            'updated'      => $pick($phieu['UPDATEDDATE'] ?? ''),
        ];
        return array_filter($t, static function ($v) { return $v !== null && $v !== ''; });
    }

    /**
     * PHÁT HIỆN PHIẾU BỊ XÓA/HỦY trên HTsoft. Poll thường chỉ kéo phiếu UPDATEDDATE > mốc, KHÔNG
     * thấy phiếu ĐÃ BỊ GỠ khỏi HTsoft (row biến mất) → phiếu local (đã tạo/đã duyệt) treo lại gây
     * lệch tồn. Ở đây liệt kê mã phiếu CÒN tồn tại (2 chiều, cửa sổ POLL_DAYS), đối chiếu với phiếu
     * chuyển-kho LOCAL (kéo từ HTsoft) còn active: mã local KHÔNG còn trên HTsoft → GỠ MỀM (đảo tồn)
     * + ghi chú. TUYỆT ĐỐI không gỡ khi query lỗi/tắt đọc (null) — tránh gỡ oan hàng loạt.
     */
    private static function reconcile_deleted($dry)
    {
        global $wpdb;
        if (!class_exists('TGS_POS_HTsoft_Invoice_Push')
            || !method_exists('TGS_POS_HTsoft_Invoice_Push', 'htsoft_existing_transfer_codes')) {
            return [];
        }

        $L = $wpdb->prefix . 'local_ledger';
        $cutoff = self::cutoff_date();
        $since  = ($cutoff !== '') ? $cutoff . ' 00:00:00' : '1900-01-01 00:00:00';

        // Ứng viên = phiếu chuyển kho kéo từ HTsoft còn hiệu lực, có ngày chứng từ HOẶC ngày tạo
        // bên mình trong cửa sổ POLL_DAYS. Không kết luận theo cửa sổ NGAY nữa mà HỎI THẲNG HTsoft
        // theo MÃ phiếu → kế toán đổi ngày chứng từ cũng không bị hủy oan.
        $window_start = date('Y-m-d', current_time('timestamp') - self::POLL_DAYS * DAY_IN_SECONDS);

        // Bỏ qua phiếu ĐÃ HỦY (approver=REJECTED) — vì giờ hủy bằng cách ĐỔI TRẠNG THÁI
        // (không is_deleted) nên phải loại để không hủy lại mỗi vòng poll.
        $rejected = (int) constant(self::svc() . '::APPROVER_REJECTED');
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT local_ledger_id, local_ledger_code_source
               FROM {$L}
              WHERE local_ledger_type IN (%d,%d)
                AND local_ledger_code_source IS NOT NULL AND local_ledger_code_source <> ''
                AND (is_deleted = 0 OR is_deleted IS NULL)
                AND COALESCE(local_ledger_approver_status,0) <> %d
                AND created_at >= %s
                AND (local_ledger_ticket_date >= %s OR created_at >= %s)",
            self::type_import(), self::type_export(), $rejected, $since, $window_start, $window_start . ' 00:00:00'
        ), ARRAY_A);
        if (empty($rows)) {
            return [];
        }

        $codes = array_map(static function ($r) { return trim((string) $r['local_ledger_code_source']); }, $rows);
        $alive = TGS_POS_HTsoft_Invoice_Push::htsoft_existing_transfer_codes($codes);
        if (!is_array($alive)) {
            return []; // null = lỗi/tắt đọc → KHÔNG gỡ (an toàn)
        }

        $results = [];
        foreach ((array) $rows as $r) {
            $code = trim((string) $r['local_ledger_code_source']);
            if ($code === '') {
                continue;
            }
            if (isset($alive[$code])) {
                if (!$dry) { self::missing_mark($code, false); } // còn trên HTsoft → bỏ nghi vấn
                continue;
            }
            // CHỐNG HỦY NHẦM: lúc kế toán đang LƯU SỬA phiếu, truy vấn có thể đọc trượt (thấy thiếu
            // trong chốc lát). Lần đầu thấy thiếu chỉ GHI NHẬN; chỉ hủy khi lần quét sau (≥ 2 phút)
            // VẪN thiếu.
            if (!$dry) {
                $first = self::missing_mark($code, true);
                if (time() - $first < (int) apply_filters('tgs_pos_transfer_void_confirm_sec', 120)) {
                    continue;
                }
            }
            // Mã phiếu KHÔNG còn trên HTsoft, HOẶC kế toán sửa phiếu sang chi nhánh khác
            // (mã còn nhưng không còn của shop này) → gỡ theo.
            $results[] = self::void_deleted_transfer((int) $r['local_ledger_id'], $code, $dry);
        }
        return $results;
    }

    /** Dấu ghi chú của phiếu do HỆ THỐNG tự hủy (để phân biệt với shop tự hủy). */
    const NOTE_SYNC_VOIDED = 'BTsoft tự chuyển HỦY';

    /**
     * Phiếu HỆ THỐNG tự hủy (ghi chú mang NOTE_SYNC_VOIDED) mà HTsoft vẫn còn phiếu này cho shop
     * → khôi phục cha + con về trạng thái THEO HTsoft: chiều xuất = đã duyệt; chiều nhận = HTsoft
     * đã duyệt ? đã duyệt : chờ duyệt. Trả ghi chú gốc (DIENGIAI). Trả true nếu đã khôi phục.
     */
    private static function restore_sync_voided(array $phieu, $direction, $parent_id, $check_only = false)
    {
        global $wpdb;
        $L = $wpdb->prefix . 'local_ledger';
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT COALESCE(local_ledger_approver_status,0) AS ap, local_ledger_note AS note FROM {$L} WHERE local_ledger_id=%d",
            $parent_id), ARRAY_A);
        $rejected = (int) constant(self::svc() . '::APPROVER_REJECTED');
        if (!$row || (int) $row['ap'] !== $rejected) {
            return false;
        }
        // Do HỆ THỐNG hủy? Ghi chú còn dấu, HOẶC (ghi chú đã bị đồng bộ đè) nhật ký cho thấy lần hủy
        // gần nhất là 'voided' (hệ thống) chứ không phải 'shop_rejected' (shop bấm hủy).
        if (mb_strpos((string) $row['note'], self::NOTE_SYNC_VOIDED) === false && !self::last_void_by_sync($parent_id)) {
            return false;
        }
        if ($check_only) {
            return true; // xem trước: chỉ báo là SẼ khôi phục, không ghi gì
        }
        $approved = ($direction === 'out') || ((int) ($phieu['APPROVED'] ?? 0) === 1);
        $ap  = (int) constant(self::svc() . ($approved ? '::APPROVER_APPROVED' : '::APPROVER_PENDING'));
        $pst = (int) constant(self::svc() . ($approved ? '::LEDGER_STATUS_PARENT_APPROVED' : '::LEDGER_STATUS_PENDING'));
        $cst = (int) constant(self::svc() . ($approved ? '::LEDGER_STATUS_CHILD_APPROVED' : '::LEDGER_STATUS_PENDING'));
        $now = current_time('mysql');
        $note = trim(self::compose_note($phieu, trim((string) ($phieu['PCKCODE'] ?? ''))));

        $wpdb->update($L, [
            'local_ledger_approver_status' => $ap,
            'local_ledger_status'          => $pst,
            'local_ledger_note'            => $note,
            'updated_at'                   => $now,
        ], ['local_ledger_id' => (int) $parent_id]);
        foreach ((array) $wpdb->get_col($wpdb->prepare(
            "SELECT local_ledger_id FROM {$L} WHERE local_ledger_parent_id=%d AND (is_deleted=0 OR is_deleted IS NULL)",
            $parent_id)) as $cid) {
            $wpdb->update($L, [
                'local_ledger_approver_status' => $ap,
                'local_ledger_status'          => $cst,
                'local_ledger_note'            => $note,
                'updated_at'                   => $now,
            ], ['local_ledger_id' => (int) $cid]);
        }
        $tst = (int) constant(self::svc() . ($approved && $direction === 'in' ? '::TRANSFER_ACCEPTED' : '::TRANSFER_PENDING'));
        $wpdb->update($wpdb->prefix . 'transfer_ledger', ['transfer_status' => $tst, 'updated_at' => $now],
            ['destination_ledger_id' => (int) $parent_id]);
        $wpdb->update($wpdb->prefix . 'transfer_ledger', ['transfer_status' => $tst, 'updated_at' => $now],
            ['source_ledger_id' => (int) $parent_id]);

        self::missing_mark((string) ($phieu['PCKCODE'] ?? ''), false);
        if (class_exists('TGS_POS_Jsonl_Log')) {
            TGS_POS_Jsonl_Log::write(self::LOG_CHANNEL, [
                'event'     => 'restored_sync',
                'actor'     => 'htsoft',
                'pckcode'   => (string) ($phieu['PCKCODE'] ?? ''),
                'direction' => $direction,
                'ledger_id' => (int) $parent_id,
                'reason'    => 'Phiếu VẪN CÒN trên HTsoft — khôi phục phiếu hệ thống đã tự hủy nhầm về '
                    . ($approved ? 'ĐÃ DUYỆT' : 'CHỜ DUYỆT') . ' theo HTsoft',
                'ht'        => self::htsoft_trace($phieu),
            ]);
        }
        return true;
    }

    /**
     * Theo nhật ký chuyển kho (mới nhất trước): sự kiện hủy/khôi phục GẦN NHẤT của phiếu cha này có phải
     * 'voided' (HỆ THỐNG tự hủy) không. Shop bấm hủy ('shop_rejected') hoặc không thấy nhật ký → false.
     */
    private static function last_void_by_sync($parent_id)
    {
        if (!class_exists('TGS_POS_Jsonl_Log')) {
            return false;
        }
        // Đọc nhật ký MỘT lần mỗi lượt quét (mỗi request), gom sẵn: ledger_id → sự kiện hủy/khôi phục gần nhất.
        static $last = null;
        if ($last === null) {
            $last = [];
            foreach ((array) TGS_POS_Jsonl_Log::read(self::LOG_CHANNEL, 5000) as $e) { // mới nhất trước
                $ev = (string) ($e['event'] ?? '');
                $id = (int) ($e['ledger_id'] ?? 0);
                if ($id > 0 && !isset($last[$id]) && in_array($ev, ['voided', 'shop_rejected', 'shop_restored', 'restored_sync'], true)) {
                    $last[$id] = $ev;
                }
            }
        }
        return ($last[(int) $parent_id] ?? '') === 'voided';
    }

    /**
     * Nhớ các mã phiếu "không thấy trên HTsoft" + thời điểm thấy thiếu LẦN ĐẦU (option của shop).
     * $missing=true: ghi nhận (giữ mốc cũ nếu đã có); false: xóa khỏi danh sách nghi. Trả mốc lần đầu.
     */
    private static function missing_mark($code, $missing)
    {
        $code = trim((string) $code);
        if ($code === '') {
            return 0;
        }
        $map = get_option('tgs_pos_transfer_missing', []);
        $map = is_array($map) ? $map : [];
        $first = (int) ($map[$code] ?? 0);
        if ($missing) {
            if ($first <= 0) {
                $first = time();
                $map[$code] = $first;
                update_option('tgs_pos_transfer_missing', $map, false);
            }
        } elseif (isset($map[$code])) {
            unset($map[$code]);
            update_option('tgs_pos_transfer_missing', $map, false);
        }
        return $first;
    }

    /**
     * HỦY phiếu chuyển kho (cha + con) đã bị XÓA/HỦY trên HTsoft → ĐỔI TRẠNG THÁI sang HỦY
     * (approver=REJECTED), KHÔNG xóa mềm, GIỮ item. Tồn = Σ item của phiếu ĐÃ DUYỆT nên khi
     * cha+con thành HỦY (không còn 'đã duyệt') thì tồn tự đảo về đúng, phiếu vẫn hiển thị "Đã hủy".
     */
    private static function void_deleted_transfer($parent_id, $code, $dry)
    {
        global $wpdb;
        $L = $wpdb->prefix . 'local_ledger';
        if ($dry) {
            return ['pckcode' => $code, 'action' => 'would_void', 'ledger_id' => (int) $parent_id];
        }
        $now  = current_time('mysql');
        $note = '⚠ Phiếu bị XÓA/HỦY hoặc bị SỬA SANG CHI NHÁNH KHÁC trên HTsoft — BTsoft tự chuyển HỦY (đảo tồn) lúc ' . $now;

        $rejected = (int) constant(self::svc() . '::APPROVER_REJECTED');
        $rstatus  = (int) constant(self::svc() . '::LEDGER_STATUS_REJECTED');

        // Cha + tất cả con → trạng thái HỦY (giữ item để còn tra cứu; item không tính vào tồn
        // vì phiếu không còn 'đã duyệt').
        $children = (array) $wpdb->get_col($wpdb->prepare(
            "SELECT local_ledger_id FROM {$L} WHERE local_ledger_parent_id=%d AND (is_deleted=0 OR is_deleted IS NULL)",
            $parent_id));
        foreach ($children as $cid) {
            $wpdb->update($L, [
                'local_ledger_approver_status' => $rejected,
                'local_ledger_status'          => $rstatus,
                'local_ledger_note'            => $note,
                'updated_at'                   => $now,
            ], ['local_ledger_id' => (int) $cid]);
        }
        $wpdb->update($L, [
            'local_ledger_approver_status' => $rejected,
            'local_ledger_status'          => $rstatus,
            'local_ledger_note'            => $note,
            'updated_at'                   => $now,
        ], ['local_ledger_id' => (int) $parent_id]);

        // transfer_ledger (wp-admin/plugin cũ đọc) → REJECTED.
        $trej = (int) constant(self::svc() . '::TRANSFER_REJECTED');
        $wpdb->update($wpdb->prefix . 'transfer_ledger',
            ['transfer_status' => $trej, 'updated_at' => $now],
            ['destination_ledger_id' => (int) $parent_id]);
        $wpdb->update($wpdb->prefix . 'transfer_ledger',
            ['transfer_status' => $trej, 'updated_at' => $now],
            ['source_ledger_id' => (int) $parent_id]);

        if (class_exists('TGS_POS_Jsonl_Log')) {
            // Hàng bị ĐẢO tồn do hủy (để tra khi hỏi "sao tồn thay đổi").
            $items = [];
            if (!empty($children)) {
                $ph = implode(',', array_fill(0, count($children), '%d'));
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT local_product_sku AS sku, local_ledger_item_product_name_cache AS name, quantity AS qty
                       FROM {$wpdb->prefix}local_ledger_item
                      WHERE local_ledger_id IN ($ph) AND (is_deleted=0 OR is_deleted IS NULL)",
                    array_map('intval', $children)), ARRAY_A) ?: [];
                foreach ($rows as $it) {
                    $items[] = ['sku' => (string) $it['sku'], 'name' => (string) $it['name'], 'qty' => round((float) $it['qty'], 3)];
                }
            }
            TGS_POS_Jsonl_Log::write(self::LOG_CHANNEL, [
                'event'     => 'voided',
                'actor'     => 'htsoft',
                'pckcode'   => (string) $code,
                'ledger_id' => (int) $parent_id,
                'reason'    => 'Mã phiếu không còn tồn tại trên HTsoft (kế toán đã xóa/hủy) — đã kiểm tra trực tiếp theo mã',
                'items'     => array_slice($items, 0, 300),
                'items_total' => count($items),
            ]);
        }

        return ['pckcode' => $code, 'action' => 'voided', 'ledger_id' => (int) $parent_id];
    }

    /**
     * Ghi chú phiếu = DIENGIAI thật của HTsoft (kế toán nhập). Rỗng → chuỗi mặc định.
     * Dùng CHUNG cho lúc tạo (insert_transfer) và lúc so-để-đồng-bộ (reconcile_items) nên
     * luôn khớp → không báo "vừa sửa" giả.
     */
    private static function compose_note(array $phieu, $pckcode)
    {
        $dg = trim((string) ($phieu['DIENGIAI'] ?? ''));
        return $dg !== '' ? $dg : ('Đồng bộ từ HTsoft (phiếu chuyển kho ' . $pckcode . ').');
    }

    /** Dựng dòng hàng từ lines HTsoft. SOLUONG của HTsoft đã là số lượng ĐVT gốc (base). */
    private static function build_items(array $lines, $item_type)
    {
        global $wpdb;
        $now  = current_time('mysql');
        $skus = [];
        foreach ($lines as $l) {
            $sku = trim((string) ($l['MHCODE'] ?? ''));
            if ($sku !== '') { $skus[$sku] = true; }
        }
        $skus = array_keys($skus);

        // Thuế/KCT từ HTsoft (gốc). Lỗi/tắt đọc → mặc định 0 (không chặn tạo phiếu).
        $meta = [];
        if (!empty($skus) && class_exists('TGS_POS_HTsoft_Invoice_Push')
            && method_exists('TGS_POS_HTsoft_Invoice_Push', 'htsoft_meta')) {
            $m = TGS_POS_HTsoft_Invoice_Push::htsoft_meta($skus);
            if (is_array($m)) { $meta = $m; }
        }

        // LINK tới bảng SP GLOBAL (wp_global_product_name, base_prefix) theo SKU →
        // điền global_product_name_id + local_product_name_id (để tồn/báo cáo join đúng SP).
        $pnid = [];
        if (!empty($skus)) {
            $gtable = $wpdb->base_prefix . 'global_product_name';
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $gtable)) === $gtable) {
                $ph  = implode(',', array_fill(0, count($skus), '%s'));
                $res = $wpdb->get_results($wpdb->prepare(
                    "SELECT global_product_name_id, global_product_sku FROM {$gtable} WHERE global_product_sku IN ($ph)",
                    $skus
                ), ARRAY_A);
                foreach ((array) $res as $r) {
                    $pnid[(string) $r['global_product_sku']] = (int) $r['global_product_name_id'];
                }
            }
        }

        $rows = [];
        foreach ($lines as $l) {
            $sku = trim((string) ($l['MHCODE'] ?? ''));
            $qty = (float) ($l['SOLUONG'] ?? 0);
            if ($sku === '' || $qty <= 0) { continue; }
            $price = (float) ($l['DONGIA'] ?? 0);
            $mrow  = $meta[$sku] ?? [];
            $rows[] = [
                'local_ledger_item_type'               => (int) $item_type,
                'local_product_sku'                    => $sku,
                'local_product_name_id'                => $pnid[$sku] ?? null,
                'global_product_name_id'               => $pnid[$sku] ?? null,
                'local_ledger_item_product_name_cache' => (string) ($mrow['name'] ?? ($l['MHTEN'] ?? '')),
                'quantity'                             => $qty,
                'local_ledger_item_unit_quantity'      => $qty,
                'local_ledger_item_unit_ratio'         => 1,
                'local_ledger_item_unit_name'          => (string) ($l['UNITTEN'] ?? ''),
                'price'                                => $price,
                'local_ledger_item_note'               => trim((string) ($l['GHICHU'] ?? '')),
                'local_ledger_item_tax_percent'        => (float) ($mrow['tax'] ?? 0),
                'local_ledger_item_is_kct'             => !empty($mrow['is_kct']) ? 1 : 0,
                'is_tracking'                          => 1,
                'is_deleted'                           => 0,
                'created_at'                           => $now,
                'updated_at'                           => $now,
            ];
        }
        return $rows;
    }

    /** Ghi phiếu CHA + CON + dòng hàng + 1 dòng transfer_ledger cho CHÍNH shop. 1 transaction. */
    private static function insert_transfer(array $phieu, $direction, array $items, $total, $type, $approved)
    {
        global $wpdb;

        $pckcode   = trim((string) ($phieu['PCKCODE'] ?? ''));
        $pckid     = trim((string) ($phieu['PCKID'] ?? '')); // guid — cần để đẩy DUYỆT về HTsoft
        $ngay      = substr((string) ($phieu['NGAY'] ?? ''), 0, 10);
        $ticket_dt = ($ngay !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $ngay)) ? $ngay : current_time('Y-m-d');
        $now       = current_time('mysql');
        $blog_id   = get_current_blog_id();

        $ledger_table   = $wpdb->prefix . 'local_ledger';
        $item_table     = $wpdb->prefix . 'local_ledger_item';
        $transfer_table = $wpdb->prefix . 'transfer_ledger';

        $suffix = date('ymd', strtotime($ticket_dt)) . '-' . strtoupper(substr(uniqid(), -4));
        if ($direction === 'in') {
            $parent_code = 'MNB-' . $suffix; $child_code = 'AMN-' . $suffix;
            $parent_title = 'Phiếu nhận nội bộ (HTsoft ' . $pckcode . ')';
            $child_title  = 'Nhập kho tự động từ ' . $parent_code;
        } else {
            $parent_code = 'BNB-' . $suffix; $child_code = 'ABN-' . $suffix;
            $parent_title = 'Phiếu xuất nội bộ (HTsoft ' . $pckcode . ')';
            $child_title  = 'Xuất kho tự động từ ' . $parent_code;
        }
        // ĐÃ DUYỆT (đầu xuất luôn; đầu nhận khi HTsoft đã duyệt) → tồn vào/ra ngay.
        // CHỜ DUYỆT (đầu nhận, HTsoft chưa duyệt) → "hàng đi đường", shop bấm Duyệt sau.
        if ($approved) {
            $approver = (int) constant(self::svc() . '::APPROVER_APPROVED');
            $pstatus  = (int) constant(self::svc() . '::LEDGER_STATUS_PARENT_APPROVED');
            $cstatus  = (int) constant(self::svc() . '::LEDGER_STATUS_CHILD_APPROVED');
        } else {
            $approver = (int) constant(self::svc() . '::APPROVER_PENDING');
            $pstatus  = (int) constant(self::svc() . '::LEDGER_STATUS_PENDING');
            $cstatus  = (int) constant(self::svc() . '::LEDGER_STATUS_PENDING');
        }

        $wpdb->query('START TRANSACTION');
        try {
            // Phiếu CHA
            $ok = $wpdb->insert($ledger_table, [
                'local_ledger_code'            => $parent_code,
                'local_ledger_code_source'     => $pckcode,
                'local_ledger_ticket_date'     => $ticket_dt,
                'local_ledger_title'           => $parent_title,
                'local_ledger_type'            => (int) $type,
                'local_ledger_note'            => self::compose_note($phieu, $pckcode),
                'local_ledger_total_amount'    => (float) $total,
                'local_ledger_status'          => $pstatus,
                'local_ledger_approver_status' => $approver,
                'local_ledger_source_id'       => $pckid, // PCKID (guid) — để đẩy DUYỆT về HTsoft
                'user_id'                      => 0,
                'is_deleted'                   => 0,
                'created_at'                   => $now,
                'updated_at'                   => $now,
            ]);
            if ($ok === false) { throw new Exception('insert parent'); }
            $parent_id = (int) $wpdb->insert_id;

            // Phiếu CON (xuất/nhập kho thực sự — chuyển tồn)
            $ok = $wpdb->insert($ledger_table, [
                'local_ledger_code'            => $child_code,
                'local_ledger_code_source'     => $pckcode,
                'local_ledger_ticket_date'     => $ticket_dt,
                'local_ledger_title'           => $child_title,
                'local_ledger_type'            => ($direction === 'in') ? self::type_purchase() : self::type_sale(),
                'local_ledger_note'            => 'Đồng bộ từ HTsoft: ' . $parent_code,
                'local_ledger_total_amount'    => (float) $total,
                'local_ledger_parent_id'       => $parent_id,
                'local_ledger_status'          => $cstatus,
                'local_ledger_approver_status' => $approver,
                'user_id'                      => 0,
                'is_deleted'                   => 0,
                'created_at'                   => $now,
                'updated_at'                   => $now,
            ]);
            if ($ok === false) { throw new Exception('insert child'); }
            $child_id = (int) $wpdb->insert_id;

            // Dòng hàng vào phiếu CON
            $item_ids = [];
            foreach ($items as $row) {
                $row['local_ledger_id'] = $child_id;
                if ($wpdb->insert($item_table, $row) === false) { throw new Exception('insert item'); }
                $item_ids[] = (int) $wpdb->insert_id;
            }
            $items_json = wp_json_encode($item_ids);
            $wpdb->update($ledger_table, ['local_ledger_item_id' => $items_json], ['local_ledger_id' => $parent_id]);
            $wpdb->update($ledger_table, ['local_ledger_item_id' => $items_json], ['local_ledger_id' => $child_id]);

            // transfer_ledger — 1 dòng cho CHÍNH shop (để POS get_list hiển thị).
            // Trạng thái POS lấy từ approver_status của phiếu; transfer_status chỉ để wp-admin/plugin cũ đọc.
            $tstatus = $approved
                ? (int) constant(self::svc() . '::TRANSFER_ACCEPTED')
                : (int) constant(self::svc() . '::TRANSFER_PENDING');
            $t = [
                'transfer_type'    => (int) constant(self::svc() . '::TRANSFER_TYPE_INTERNAL'),
                'created_at'       => $now,
                'created_by_user_id' => 0,
                'transfer_note'    => 'HTsoft ' . $pckcode,
                'updated_at'       => $now,
                'is_deleted'       => 0,
            ];
            // Lưu SRID chi nhánh ĐỐI ỨNG (để hiển thị tên qua bảng htsoft_chinhanh khi đối ứng
            // KHÔNG phải shop WordPress — kho tổng/CN khác, blog=0). Chỉ ghi khi cột đã tồn tại
            // (migration có thể chưa áp trên site này) — tránh lỗi SQL làm hỏng cả việc tạo phiếu.
            if (self::has_partner_srid_col()) {
                $t['partner_srid'] = trim((string) ($direction === 'in'
                    ? ($phieu['SRXUATID'] ?? '')
                    : ($phieu['SRNHAPID'] ?? '')));
            }
            if ($direction === 'in') {
                // Đầu XUẤT (nơi đối ứng) = chi nhánh SRXUATID → blog tương ứng (0 nếu ngoài hệ, vd kho tổng).
                $t['source_blog_id']             = self::blog_for_srid($phieu['SRXUATID'] ?? '');
                $t['source_ledger_id']           = 0;
                $t['destination_blog_id']        = $blog_id;
                $t['destination_ledger_id']      = $parent_id;
                $t['destination_ledger_item_id'] = $items_json;
                $t['transfer_status']            = $tstatus;
            } else {
                // Đầu NHẬP (nơi đối ứng) = chi nhánh SRNHAPID → blog tương ứng.
                $t['source_blog_id']         = $blog_id;
                $t['source_ledger_id']       = $parent_id;
                $t['source_ledger_item_id']  = $items_json;
                $t['destination_blog_id']    = self::blog_for_srid($phieu['SRNHAPID'] ?? '');
                $t['transfer_status']        = $tstatus;
            }
            if ($wpdb->insert($transfer_table, $t) === false) { throw new Exception('insert transfer_ledger'); }

            $wpdb->query('COMMIT');
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            error_log('[TGS POS] transfer_sync insert loi (' . $pckcode . '/' . $direction . '): ' . $e->getMessage());
            return ['pckcode' => $pckcode, 'direction' => $direction, 'action' => 'error'];
        }

        return [
            'pckcode'   => $pckcode,
            'direction' => $direction,
            'action'    => 'created',
            'code'      => $parent_code,
            'ledger_id' => $parent_id,
            'items'     => count($item_ids),
            'approved'  => ($direction === 'out'),
        ];
    }
}
