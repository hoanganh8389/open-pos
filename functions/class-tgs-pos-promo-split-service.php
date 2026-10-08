<?php

/**
 * CHUYỂN DÒNG HÀNG QUA LẠI GIỮA BILL CHÍNH VÀ BILL Z
 * =============================================================================
 *
 * Đọc docs/bill-z-va-hang-tang.md trước. Tóm tắt ba luật mà file này canh giữ:
 *
 *   1. SKU đuôi Z không bao giờ được nằm ở bill chính — hệ thống tự tách xuống
 *      bill Z lúc thanh toán, và KHÔNG cho kéo ngược lên.
 *   2. Chỉ dòng 0đ mới được chuyển xuống bill Z. Dòng đã thu tiền mà chuyển đi
 *      thì phiếu thu một đằng phiếu bán một nẻo, và hoá đơn khai thiếu.
 *   3. Bill chính vẫn tồn tại kể cả khi không còn dòng nào.
 *
 * Giao diện có khoá nút hay không là chuyện của giao diện. Mọi luật đều chặn
 * lại ở đây, vì màn review gọi thẳng AJAX.
 *
 * ── DỮ LIỆU ĐỘNG TỚI ───────────────────────────────────────────────────────
 *
 * Mỗi phiếu bán có một phiếu xuất kho đi kèm; dòng hàng treo vào PHIẾU XUẤT
 * (`local_ledger_item.local_ledger_id`), còn danh sách id thì nằm ở cột JSON
 * `local_ledger_item_id` của cả phiếu bán, phiếu xuất và phiếu thu. Chuyển một
 * dòng phải sửa đủ cả bốn chỗ trong MỘT transaction, thiếu chỗ nào là sổ lệch.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

class TGS_POS_Promo_Split_Service
{
    const TYPE_SALE_ORDER = 10;   // phiếu bán
    const TYPE_EXPORT     = 2;    // phiếu xuất kho
    const TYPE_RECEIPT    = 7;    // phiếu thu

    /** Chuyển một dòng từ bill chính XUỐNG bill Z. */
    public static function move_item_to_promo($main_sale_ledger_id, $item_id, $user_id = 0)
    {
        return self::move($main_sale_ledger_id, $item_id, 'to_promo', $user_id);
    }

    /**
     * ĐƯA DÒNG TỪ BILL Z LÊN LẠI BILL CHÍNH — ĐÃ KHOÁ Ở POS.
     *
     * Hàng nằm ở bill Z là hệ thống (mã Z, quà sữa <24m) HOẶC nhân viên CỐ Ý
     * không đẩy lên hoá đơn thuế. Cho kéo ngược ngay tại quầy là mở đường lách:
     * bán xong dúi quà xuống bill Z cho nhẹ thuế, tới màn gửi thuế lại kéo lên.
     * Một chiều: bill chính → bill Z. Muốn khai lại một dòng thì KẾ TOÁN chỉnh
     * sổ, không làm ở POS.
     *
     * Giữ hàm private move() nguyên vẹn để công cụ kế toán sau này dùng lại.
     */
    public static function move_item_to_main($main_sale_ledger_id, $item_id, $user_id = 0)
    {
        return new WP_Error(
            'promo_split_to_main_disabled',
            'Dòng đã ở bill Z không tự đưa lại bill chính được. Muốn khai lên hoá đơn thuế, nhờ kế toán chỉnh sổ.'
        );
    }

    /**
     * @param int    $main_sale_ledger_id Luôn là id BILL CHÍNH, cả hai chiều.
     * @param int    $item_id             Dòng hàng cần chuyển.
     * @param string $direction           'to_promo' | 'to_main'
     * @return array|WP_Error
     */
    private static function move($main_sale_ledger_id, $item_id, $direction, $user_id = 0)
    {
        global $wpdb;

        $main_sale_ledger_id = intval($main_sale_ledger_id);
        $item_id = intval($item_id);
        $user_id = $user_id > 0 ? intval($user_id) : get_current_user_id();

        if ($main_sale_ledger_id <= 0 || $item_id <= 0) {
            return new WP_Error('promo_split_bad_args', 'Thiếu mã phiếu hoặc mã dòng hàng.');
        }

        $main = self::load_sale_ledger($main_sale_ledger_id);
        if (is_wp_error($main)) {
            return $main;
        }

        // Bấm nhầm vào bill Z: quy về bill chính rồi làm tiếp, đỡ bắt bẻ người dùng.
        if (!empty($main['parent_id']) && self::code_is_promo($main['code'])) {
            $main = self::load_sale_ledger(intval($main['parent_id']));
            if (is_wp_error($main)) {
                return $main;
            }
            $main_sale_ledger_id = intval($main['id']);
        }

        $locked = self::assert_not_invoiced($main_sale_ledger_id);
        if (is_wp_error($locked)) {
            return $locked;
        }

        $item = self::load_item($item_id);
        if (is_wp_error($item)) {
            return $item;
        }

        if ($direction === 'to_promo') {
            $guard = self::assert_movable_to_promo($main, $item);
            if (is_wp_error($guard)) {
                return $guard;
            }

            $promo = self::ensure_promo_ledger($main, $user_id);
            if (is_wp_error($promo)) {
                return $promo;
            }

            $source = $main;
            $target = $promo;
        } else {
            $promo = self::find_promo_ledger($main_sale_ledger_id);
            if (empty($promo)) {
                return new WP_Error('promo_split_no_promo', 'Đơn này chưa có bill Z.');
            }

            $guard = self::assert_movable_to_main($promo, $item);
            if (is_wp_error($guard)) {
                return $guard;
            }

            $source = $promo;
            $target = $main;
        }

        $wpdb->query('START TRANSACTION');

        try {
            self::detach_item($source, $item_id);
            self::attach_item($target, $item_id);

            // Dòng hàng treo vào PHIẾU XUẤT của phiếu đích, không phải phiếu bán.
            $wpdb->update(
                $wpdb->prefix . 'local_ledger_item',
                [
                    'local_ledger_id' => intval($target['export_id']),
                    'updated_at' => current_time('mysql'),
                ],
                ['local_ledger_item_id' => $item_id]
            );

            // Xuống bill Z thì dòng đó là hàng nội bộ — đánh dấu quà cho thống nhất
            // với các dòng hệ thống tự tách.
            if ($direction === 'to_promo') {
                self::mark_item_as_gift($item_id, true);
            }

            $wpdb->query('COMMIT');
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('promo_split_move_failed', $e->getMessage());
        }

        return [
            'moved_item_id' => $item_id,
            'direction' => $direction,
            'main_sale_ledger_id' => $main_sale_ledger_id,
            'promo_sale_ledger_id' => intval($direction === 'to_promo' ? $target['id'] : $source['id']),
            'promo_sale_code' => (string) ($direction === 'to_promo' ? $target['code'] : $source['code']),
        ];
    }

    // ─── LUẬT ──────────────────────────────────────────────────────────────

    /** Chỉ dòng 0đ mới được xuống bill Z, và phải đang nằm ở bill chính. */
    private static function assert_movable_to_promo(array $main, array $item)
    {
        if (!in_array(intval($item['id']), $main['item_ids'], true)) {
            return new WP_Error(
                'promo_split_item_not_in_main',
                'Dòng hàng này không nằm trong bill chính của đơn.'
            );
        }

        if (self::line_amount($item) > 0.00001) {
            return new WP_Error(
                'promo_split_item_has_money',
                'Dòng đã thu tiền của khách nên bắt buộc lên hoá đơn thuế, không chuyển sang bill Z được.'
            );
        }

        return true;
    }

    /** Hàng hệ thống tự tách (SKU đuôi Z) thì cấm cửa quay lại bill chính. */
    private static function assert_movable_to_main(array $promo, array $item)
    {
        if (!in_array(intval($item['id']), $promo['item_ids'], true)) {
            return new WP_Error(
                'promo_split_item_not_in_promo',
                'Dòng hàng này không nằm trong bill Z của đơn.'
            );
        }

        if (self::item_is_auto_split($item)) {
            return new WP_Error(
                'promo_split_item_locked',
                'Mã ' . $item['sku'] . ' là hàng mã Z — quà đi kèm sữa dưới 24 tháng, '
                    . 'luật thuế không cho khai. Dòng này phải ở bill Z, muốn đổi thì báo cấp trên.'
            );
        }

        return true;
    }

    /** Dòng có phải loại hệ thống tự tách không — quyết định bằng SKU đuôi Z. */
    public static function item_is_auto_split(array $item)
    {
        if (class_exists('TGS_POS_Order_Handler')) {
            return (bool) TGS_POS_Order_Handler::is_promo_split_sku($item['sku']);
        }

        $sku = strtoupper(trim((string) $item['sku']));

        return $sku !== '' && substr($sku, -1) === 'Z';
    }

    /**
     * Đơn đã phát hành hoá đơn rồi thì đóng băng.
     *
     * Chuyển dòng sau khi hoá đơn đã lên cơ quan thuế là hoá đơn một đằng, sổ
     * một nẻo — mà hoá đơn phát hành rồi thì không sửa được nữa.
     */
    private static function assert_not_invoiced($main_sale_ledger_id)
    {
        global $wpdb;

        if (!defined('TGS_TABLE_LOCAL_VIETTEL_INVOICE')) {
            return true;
        }

        $table = TGS_TABLE_LOCAL_VIETTEL_INVOICE;
        $exists = $wpdb->get_var("SHOW TABLES LIKE '" . esc_sql($table) . "'");
        if (!$exists) {
            return true;
        }

        $issued = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table}
              WHERE sale_ledger_id = %d
                AND (issue_status = 1 OR send_cqt_status = 1 OR invoice_state IN ('issued','done'))",
            intval($main_sale_ledger_id)
        ));

        if ($issued > 0) {
            return new WP_Error(
                'promo_split_already_invoiced',
                'Đơn này đã phát hành hoá đơn nên không đổi được dòng hàng nữa. '
                    . 'Cần sửa thì làm phiếu điều chỉnh.'
            );
        }

        return true;
    }

    // ─── BILL Z ────────────────────────────────────────────────────────────

    /** Bill Z của một đơn, hoặc [] nếu chưa có. */
    public static function find_promo_ledger($main_sale_ledger_id)
    {
        global $wpdb;

        $main = self::load_sale_ledger($main_sale_ledger_id);
        if (is_wp_error($main)) {
            return [];
        }

        /*
         * Tìm theo MỌI dạng mã bill Z có thể có của phiếu cha: dạng đang dùng
         * (cha + "Z") và dạng cũ {shop}Z{số}Z của đơn trước 09/10/2026 — không
         * thì tách lại ở màn Kiểm tra gửi thuế sẽ đẻ thêm bill Z thứ hai.
         */
        $candidates = (class_exists('TGS_POS_Sale_Code') && method_exists('TGS_POS_Sale_Code', 'split_code_candidates'))
            ? TGS_POS_Sale_Code::split_code_candidates($main['code'])
            : [self::promo_code_of($main['code'])];
        $candidates = array_values(array_filter($candidates));
        if (empty($candidates)) {
            return [];
        }
        $in = implode(',', array_fill(0, count($candidates), '%s'));
        $row_id = intval($wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_id FROM {$wpdb->prefix}local_ledger
              WHERE local_ledger_code IN ({$in}) AND local_ledger_type = %d
                AND (is_deleted = 0 OR is_deleted IS NULL)
              ORDER BY local_ledger_id ASC LIMIT 1",
            ...array_merge($candidates, [self::TYPE_SALE_ORDER])
        )));

        if ($row_id <= 0) {
            return [];
        }

        $promo = self::load_sale_ledger($row_id);

        return is_wp_error($promo) ? [] : $promo;
    }

    /**
     * Bill Z của đơn, tạo mới nếu chưa có.
     *
     * Đơn không có mã Z nào thì lúc thanh toán không sinh bill Z; nhân viên bấm
     * chuyển tay ở màn review mới cần tới. Dựng đủ phiếu bán + phiếu xuất, cùng
     * khách, cùng ngày, tổng 0đ — KHÔNG tạo phiếu thu vì sổ quỹ không cần dòng 0đ.
     */
    private static function ensure_promo_ledger(array $main, $user_id)
    {
        global $wpdb;

        $existing = self::find_promo_ledger(intval($main['id']));
        if (!empty($existing)) {
            return $existing;
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';
        $promo_code = self::promo_code_of($main['code']);
        $now = current_time('mysql');

        /*
         * Meta của phiếu bán — POS đọc cột này để biết đơn đã chốt, bán kiểu gì.
         * Thiếu meta thì phiếu vẫn nằm trong DB nhưng mấy màn danh sách/chi tiết
         * hiển thị thiếu thông tin.
         */
        $wpdb->insert($meta_table, [
            'local_ledger_meta_value' => wp_json_encode([
                'is_closed' => true,
                'closed_reason' => 'Phiếu tách hàng khuyến mãi (mã Z)',
                'closed_at' => $now,
                'created_via' => 'pos',
                'delivery_method' => 'Tại chỗ',
                'payment_method' => 'cash',
                'payment_method_label' => 'Tiền mặt',
                'payment_receipts' => [],
                'pending_payment_receipts' => [],
                'is_split_payment' => 0,
                'payment_sync_status' => 'completed',
                'promo_split_of' => $main['code'],
            ], JSON_UNESCAPED_UNICODE),
            'user_id' => $user_id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $meta_id = intval($wpdb->insert_id);

        $inserted = $wpdb->insert($ledger_table, [
            'local_ledger_code' => $promo_code,
            'local_ledger_title' => 'Phiếu bán hàng khuyến mãi ' . $promo_code,
            'local_ledger_type' => self::TYPE_SALE_ORDER,
            'local_ledger_note' => 'Phiếu tách hàng khuyến mãi (mã Z). Phiếu gốc: ' . $main['code'],
            'local_ledger_item_id' => wp_json_encode([]),
            'local_ledger_total_amount' => 0,
            'local_ledger_discount' => 0,
            'local_ledger_person_id' => intval($main['person_id']),
            'local_ledger_parent_id' => intval($main['id']),
            // Chép nguyên bộ nhận diện của bill chính — xem load_sale_ledger()
            'local_ledger_source' => $main['source'],
            'local_ledger_person_meta' => $main['person_meta'],
            'local_ledger_software_source' => $main['software_source'] !== null
                ? $main['software_source']
                : wp_json_encode(['pos']),
            'local_ledger_meta_id' => $meta_id > 0 ? $meta_id : null,
            'local_ledger_status' => self::sale_status_completed(),
            // ĐÃ DUYỆT: bill Z phải approved=1 + có approver_id như phiếu bán thường,
            // nếu không sẽ bị loại khỏi báo cáo VAT (bctk lọc approver_status=APPROVED).
            // Xem TGS_POS_Order_Handler::auto_approve_pos_order (auto-split cũng set vậy).
            'local_ledger_approver_status' => 1,
            'local_ledger_approver_id' => $user_id > 0 ? $user_id : intval($main['user_id']),
            'user_id' => $user_id > 0 ? $user_id : intval($main['user_id']),
            'is_deleted' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $promo_id = $inserted ? intval($wpdb->insert_id) : 0;
        if ($promo_id <= 0) {
            return new WP_Error('promo_split_create_failed', 'Không tạo được bill Z cho đơn này.');
        }

        $export_code = self::next_export_code();
        $wpdb->insert($ledger_table, [
            'local_ledger_code' => $export_code,
            'local_ledger_title' => 'Phiếu xuất hàng ' . $export_code . ' (từ bán hàng ' . $promo_code . ')',
            'local_ledger_type' => self::TYPE_EXPORT,
            'local_ledger_note' => 'Phiếu xuất tự động từ phiếu bán hàng ' . $promo_code,
            'local_ledger_item_id' => wp_json_encode([]),
            'local_ledger_total_amount' => 0,
            'local_ledger_discount' => 0,
            'local_ledger_person_id' => intval($main['person_id']),
            'local_ledger_parent_id' => $promo_id,
            'local_ledger_source' => $main['source'],
            'local_ledger_status' => self::sale_status_completed(),
            'local_ledger_approver_status' => 1, // ĐÃ DUYỆT (như phiếu xuất auto-split)
            'local_ledger_approver_id' => $user_id > 0 ? $user_id : intval($main['user_id']),
            'user_id' => $user_id,
            'is_deleted' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if (intval($wpdb->insert_id) <= 0) {
            return new WP_Error('promo_split_create_failed', 'Không tạo được phiếu xuất cho bill Z.');
        }

        $promo = self::load_sale_ledger($promo_id);

        return is_wp_error($promo) ? new WP_Error('promo_split_create_failed', 'Không đọc lại được bill Z vừa tạo.') : $promo;
    }

    // ─── ĐỌC / GHI DANH SÁCH DÒNG ──────────────────────────────────────────

    /** Đọc một phiếu bán kèm phiếu xuất, phiếu thu và danh sách dòng. */
    private static function load_sale_ledger($sale_ledger_id)
    {
        global $wpdb;

        $sale_ledger_id = intval($sale_ledger_id);
        $ledger_table = $wpdb->prefix . 'local_ledger';

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_id, local_ledger_code, local_ledger_item_id, local_ledger_person_id,
                    local_ledger_parent_id, local_ledger_type, local_ledger_source,
                    local_ledger_person_meta, local_ledger_software_source, user_id
               FROM {$ledger_table}
              WHERE local_ledger_id = %d AND (is_deleted = 0 OR is_deleted IS NULL)
              LIMIT 1",
            $sale_ledger_id
        ), ARRAY_A);

        if (empty($row)) {
            return new WP_Error('promo_split_ledger_missing', 'Không tìm thấy phiếu bán.');
        }

        if (intval($row['local_ledger_type']) !== self::TYPE_SALE_ORDER) {
            return new WP_Error('promo_split_not_sale', 'Phiếu này không phải phiếu bán hàng.');
        }

        $export_id = intval($wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_id FROM {$ledger_table}
              WHERE local_ledger_parent_id = %d AND local_ledger_type = %d
                AND (is_deleted = 0 OR is_deleted IS NULL)
              ORDER BY local_ledger_id ASC LIMIT 1",
            $sale_ledger_id,
            self::TYPE_EXPORT
        )));

        $receipt_ids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
            "SELECT local_ledger_id FROM {$ledger_table}
              WHERE local_ledger_parent_id = %d AND local_ledger_type = %d
                AND (is_deleted = 0 OR is_deleted IS NULL)",
            $sale_ledger_id,
            self::TYPE_RECEIPT
        )));

        return [
            'id' => $sale_ledger_id,
            'code' => (string) $row['local_ledger_code'],
            'person_id' => intval($row['local_ledger_person_id']),
            'parent_id' => intval($row['local_ledger_parent_id']),
            'export_id' => $export_id,
            'receipt_ids' => $receipt_ids,
            'item_ids' => self::decode_item_ids($row['local_ledger_item_id']),
            /*
             * Mấy cột nhận diện phiếu POS — bill Z tạo tay phải chép y hệt bill
             * chính, nếu không màn "Lịch sử đơn hàng" lọc theo nguồn bán sẽ
             * KHÔNG thấy nó, và nhân viên tưởng hàng biến mất.
             */
            'source' => $row['local_ledger_source'],
            'person_meta' => $row['local_ledger_person_meta'],
            'software_source' => $row['local_ledger_software_source'],
            'user_id' => intval($row['user_id']),
        ];
    }

    private static function load_item($item_id)
    {
        global $wpdb;

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_item_id, local_ledger_id, quantity, price,
                    local_ledger_item_price_after_discount, local_ledger_item_meta,
                    local_ledger_item_tax_amount
               FROM {$wpdb->prefix}local_ledger_item
              WHERE local_ledger_item_id = %d AND (is_deleted = 0 OR is_deleted IS NULL)
              LIMIT 1",
            intval($item_id)
        ), ARRAY_A);

        if (empty($row)) {
            return new WP_Error('promo_split_item_missing', 'Không tìm thấy dòng hàng.');
        }

        $meta = json_decode((string) $row['local_ledger_item_meta'], true);
        $meta = is_array($meta) ? $meta : [];

        return [
            'id' => intval($row['local_ledger_item_id']),
            'export_id' => intval($row['local_ledger_id']),
            'quantity' => floatval($row['quantity']),
            'price' => floatval($row['price']),
            'price_after_discount' => floatval($row['local_ledger_item_price_after_discount']),
            'tax_amount' => floatval($row['local_ledger_item_tax_amount']),
            'sku' => (string) ($meta['sku'] ?? ''),
            'is_gift' => !empty($meta['is_gift']),
            'meta' => $meta,
        ];
    }

    /**
     * Tiền THẬT SỰ của dòng — số khách phải trả cho dòng đó.
     *
     * Lấy đơn giá SAU chiết khấu nhân số lượng rồi cộng tiền thuế đã chốt lúc
     * bán, đúng cách POS chốt tiền. Dòng quà 100% giảm giá ra 0 ở đây, đó chính
     * là nhóm được phép chuyển xuống bill Z.
     */
    private static function line_amount(array $item)
    {
        $quantity = max(0.0, $item['quantity']);
        $price = max(0.0, $item['price_after_discount']);

        return ($quantity * $price) + max(0.0, $item['tax_amount']);
    }

    private static function detach_item(array $ledger, $item_id)
    {
        self::write_item_ids($ledger['id'], self::remove_id($ledger['item_ids'], $item_id));

        if ($ledger['export_id'] > 0) {
            self::write_item_ids($ledger['export_id'], self::remove_id(self::read_item_ids($ledger['export_id']), $item_id));
        }

        foreach ($ledger['receipt_ids'] as $receipt_id) {
            self::write_item_ids($receipt_id, self::remove_id(self::read_item_ids($receipt_id), $item_id));
        }
    }

    private static function attach_item(array $ledger, $item_id)
    {
        self::write_item_ids($ledger['id'], self::add_id($ledger['item_ids'], $item_id));

        if ($ledger['export_id'] > 0) {
            self::write_item_ids($ledger['export_id'], self::add_id(self::read_item_ids($ledger['export_id']), $item_id));
        }

        foreach ($ledger['receipt_ids'] as $receipt_id) {
            self::write_item_ids($receipt_id, self::add_id(self::read_item_ids($receipt_id), $item_id));
        }
    }

    private static function read_item_ids($ledger_id)
    {
        global $wpdb;

        $raw = $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_item_id FROM {$wpdb->prefix}local_ledger WHERE local_ledger_id = %d",
            intval($ledger_id)
        ));

        return self::decode_item_ids($raw);
    }

    private static function write_item_ids($ledger_id, array $item_ids)
    {
        global $wpdb;

        $wpdb->update(
            $wpdb->prefix . 'local_ledger',
            [
                'local_ledger_item_id' => wp_json_encode(array_values($item_ids), JSON_UNESCAPED_UNICODE),
                'updated_at' => current_time('mysql'),
            ],
            ['local_ledger_id' => intval($ledger_id)]
        );
    }

    private static function decode_item_ids($raw)
    {
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
        if (!is_array($decoded)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $decoded))));
    }

    private static function remove_id(array $ids, $item_id)
    {
        $item_id = intval($item_id);

        return array_values(array_filter($ids, static function ($id) use ($item_id) {
            return intval($id) !== $item_id;
        }));
    }

    private static function add_id(array $ids, $item_id)
    {
        $item_id = intval($item_id);
        $ids = array_map('intval', $ids);

        if (!in_array($item_id, $ids, true)) {
            $ids[] = $item_id;
        }

        return array_values($ids);
    }

    private static function mark_item_as_gift($item_id, $is_gift)
    {
        global $wpdb;

        $item = self::load_item($item_id);
        if (is_wp_error($item)) {
            return;
        }

        $meta = $item['meta'];
        $meta['is_gift'] = (bool) $is_gift;

        $wpdb->update(
            $wpdb->prefix . 'local_ledger_item',
            [
                'local_ledger_item_meta' => wp_json_encode($meta, JSON_UNESCAPED_UNICODE),
                'updated_at' => current_time('mysql'),
            ],
            ['local_ledger_item_id' => intval($item_id)]
        );
    }

    // ─── LẶT VẶT ───────────────────────────────────────────────────────────

    private static function promo_suffix()
    {
        return class_exists('TGS_POS_Order_Handler')
            ? (string) TGS_POS_Order_Handler::promo_split_code_suffix()
            : 'Z';
    }

    /** Mã bill Z = mã phiếu cha + "Z". */
    private static function promo_code_of($parent_code)
    {
        return class_exists('TGS_POS_Sale_Code')
            ? TGS_POS_Sale_Code::to_split_code($parent_code)
            : strtoupper(trim((string) $parent_code)) . self::promo_suffix();
    }

    private static function code_is_promo($code)
    {
        if (class_exists('TGS_POS_Sale_Code')) {
            return TGS_POS_Sale_Code::code_ends_with_split_suffix($code);
        }

        $code = strtoupper(trim((string) $code));
        $suffix = strtoupper(self::promo_suffix());

        return $suffix !== '' && $code !== '' && substr($code, -strlen($suffix)) === $suffix;
    }

    private static function sale_status_completed()
    {
        return defined('TGS_LEDGER_STATUS_COMPLETED') ? intval(TGS_LEDGER_STATUS_COMPLETED) : 1;
    }

    private static function next_export_code()
    {
        // Ưu tiên đúng bộ đặt mã của POS để phiếu xuất của bill Z trông giống
        // hệt phiếu xuất sinh lúc thanh toán, không đẻ ra dạng mã thứ hai.
        if (method_exists('TGS_POS_Order_Handler', 'generate_public_ticket_code')) {
            $code = trim((string) TGS_POS_Order_Handler::generate_public_ticket_code('PX'));
            if ($code !== '') {
                return $code;
            }
        }

        if (function_exists('tgs_shop_generate_ticket_code')) {
            return (string) tgs_shop_generate_ticket_code('PX');
        }

        return 'PX' . date('ymd') . '_' . get_current_blog_id() . '_' . wp_rand(1000, 9999);
    }
}
