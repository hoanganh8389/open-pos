<?php
/**
 * Class TGS_POS_Recon_Adjustment
 *
 * Tạo phiếu cân hàng (điều chỉnh tồn) đưa tồn hệ thống về đúng tồn phần mềm cũ.
 *
 * Bản này nằm HẲN trong tgs_pos và chỉ đụng vào bảng local_ledger* của chính
 * site đang chạy, để luồng chặn bán hàng không phụ thuộc plugin đối chiếu.
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Recon_Adjustment
{
    /** Loại phiếu "điều chỉnh sản phẩm" theo chuẩn hệ thống TGS. */
    const LEDGER_TYPE_ADJUSTMENT = 21;
    const APPROVER_STATUS_APPROVED = 1;
    const LEDGER_STATUS_APPROVED = 2;

    /**
     * Tạo phiếu điều chỉnh đã duyệt sẵn cho các dòng đang lệch.
     *
     * @param array  $lines Mỗi phần tử: sku, name, excel_qty, system_qty, note
     * @param string $note  Ghi chú phiếu
     * @return array ['ledger_id' => int, 'code' => string, 'line_count' => int]
     * @throws Exception
     */
    public static function create(array $lines, $note = '')
    {
        global $wpdb;

        if (empty($lines)) {
            throw new Exception('Không có dòng nào cần cân hàng.');
        }

        $prefix = $wpdb->prefix;
        $ledger_tbl = $prefix . 'local_ledger';
        $item_tbl   = $prefix . 'local_ledger_item';
        $meta_tbl   = $prefix . 'local_ledger_meta';

        $now = current_time('mysql');
        $user_id = get_current_user_id() ?: 0;
        $code = self::generate_code();

        $wpdb->query('START TRANSACTION');

        try {
            $wpdb->insert($meta_tbl, array(
                'local_ledger_meta_value' => wp_json_encode(array(
                    'adjustment_source' => 'pos_recon_gate',
                    'edit_type'         => 'inventory',
                    'is_manual'         => 0,
                    'is_auto_approved'  => 1,
                    'fields_changed'    => array(),
                    'lines'             => array(),
                ), JSON_UNESCAPED_UNICODE),
                'user_id'    => $user_id,
                'is_deleted' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ));

            $meta_id = (int) $wpdb->insert_id;
            if ($meta_id <= 0) {
                throw new Exception('Không tạo được metadata phiếu cân hàng.');
            }

            $wpdb->insert($ledger_tbl, array(
                'local_ledger_code'            => $code,
                'local_ledger_title'           => 'Phiếu cân hàng đối chiếu ' . $code,
                'local_ledger_type'            => self::LEDGER_TYPE_ADJUSTMENT,
                'local_ledger_note'            => $note !== '' ? $note : 'Cân hàng theo đối chiếu phần mềm cũ',
                'local_ledger_total_amount'    => 0,
                'local_ledger_meta_id'         => $meta_id,
                'local_ledger_status'          => self::LEDGER_STATUS_APPROVED,
                'local_ledger_approver_status' => self::APPROVER_STATUS_APPROVED,
                'local_ledger_approver_id'     => $user_id,
                'user_id'                      => $user_id,
                'is_deleted'                   => 0,
                'created_at'                   => $now,
                'updated_at'                   => $now,
            ));

            $ledger_id = (int) $wpdb->insert_id;
            if ($ledger_id <= 0) {
                throw new Exception('Không tạo được phiếu cân hàng.');
            }

            $item_ids = array();
            $line_logs = array();
            $total_impact = 0.0;

            foreach ($lines as $line) {
                $sku = trim((string) $line['sku']);
                $system_qty = floatval($line['system_qty']);
                $excel_qty  = floatval($line['excel_qty']);

                // quantity của phiếu điều chỉnh = tồn mới - tồn cũ, cộng vào sổ
                // là ra đúng tồn phần mềm cũ.
                $adjustment_qty = $excel_qty - $system_qty;
                if (abs($adjustment_qty) < 0.01) {
                    continue;
                }

                $product = self::find_product($sku);
                if (!$product) {
                    continue;
                }

                $reason = isset($line['note']) && trim($line['note']) !== ''
                    ? trim($line['note'])
                    : 'Không có giải trình — shop nhận trách nhiệm về chênh lệch';

                $item_meta = array(
                    'adjustment_type' => 'inventory',
                    'old_value'       => $system_qty,
                    'new_value'       => $excel_qty,
                    'diff_value'      => $system_qty - $excel_qty,
                    'line_reason'     => $reason,
                    'fields_changed'  => array(
                        'quantity' => array('old' => $system_qty, 'new' => $excel_qty),
                    ),
                );

                $wpdb->insert($item_tbl, array(
                    'local_ledger_id'         => $ledger_id,
                    'local_product_name_id'   => (int) $product['local_id'],
                    'global_product_name_id'  => (int) $product['global_id'],
                    'quantity'                => $adjustment_qty,
                    'price'                   => (float) $product['price'],
                    'local_ledger_item_note'  => $reason,
                    'local_ledger_item_meta'  => wp_json_encode($item_meta, JSON_UNESCAPED_UNICODE),
                    'local_ledger_item_type'  => self::LEDGER_TYPE_ADJUSTMENT,
                    'is_tracking'             => (int) $product['is_tracking'],
                    'local_product_sku'       => $sku,
                    'user_id'                 => $user_id,
                    'is_deleted'              => 0,
                    'created_at'              => $now,
                    'updated_at'              => $now,
                ));

                $item_id = (int) $wpdb->insert_id;
                if ($item_id <= 0) {
                    throw new Exception("Không lưu được dòng cân hàng cho mã {$sku}");
                }

                $item_ids[] = $item_id;
                $line_logs[] = array(
                    'sku'                 => $sku,
                    'product_name'        => $product['name'],
                    'old_value'           => $system_qty,
                    'new_value'           => $excel_qty,
                    'adjustment_quantity' => $adjustment_qty,
                    'reason'              => $reason,
                );

                $total_impact += abs($adjustment_qty * (float) $product['price']);
            }

            if (empty($item_ids)) {
                throw new Exception('Không có dòng hợp lệ để cân hàng (có thể tồn đã khớp lại).');
            }

            $wpdb->update($meta_tbl, array(
                'local_ledger_meta_value' => wp_json_encode(array(
                    'adjustment_source' => 'pos_recon_gate',
                    'edit_type'         => 'inventory',
                    'is_manual'         => 0,
                    'is_auto_approved'  => 1,
                    'line_count'        => count($line_logs),
                    'fields_changed'    => array(
                        'line_count' => array('old' => 0, 'new' => count($line_logs)),
                    ),
                    'lines'             => $line_logs,
                ), JSON_UNESCAPED_UNICODE),
                'updated_at' => $now,
            ), array('local_ledger_meta_id' => $meta_id));

            $wpdb->update($ledger_tbl, array(
                'local_ledger_item_id'      => wp_json_encode($item_ids, JSON_UNESCAPED_UNICODE),
                'local_ledger_total_amount' => $total_impact,
                'updated_at'                => $now,
            ), array('local_ledger_id' => $ledger_id));

            $wpdb->query('COMMIT');

            return array(
                'ledger_id'  => $ledger_id,
                'code'       => $code,
                'line_count' => count($line_logs),
            );

        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            throw $e;
        }
    }

    /**
     * Lấy thông tin sản phẩm để dựng dòng phiếu.
     * Ưu tiên bản ghi local của site; không có thì dùng catalog global.
     */
    private static function find_product($sku)
    {
        global $wpdb;

        $local = $wpdb->get_row($wpdb->prepare(
            "SELECT local_product_name_id, global_product_name_id, local_product_name,
                    local_product_price_after_tax, local_product_is_tracking
             FROM {$wpdb->prefix}local_product_name
             WHERE local_product_sku = %s
             LIMIT 1",
            $sku
        ), ARRAY_A);

        if ($local) {
            return array(
                'local_id'    => $local['local_product_name_id'],
                'global_id'   => $local['global_product_name_id'],
                'name'        => $local['local_product_name'],
                'price'       => $local['local_product_price_after_tax'],
                'is_tracking' => $local['local_product_is_tracking'],
            );
        }

        $global = $wpdb->get_row($wpdb->prepare(
            "SELECT global_product_name_id, global_product_name
             FROM {$wpdb->base_prefix}global_product_name
             WHERE global_product_sku = %s
             LIMIT 1",
            $sku
        ), ARRAY_A);

        if (!$global) {
            return null;
        }

        return array(
            'local_id'    => $global['global_product_name_id'],
            'global_id'   => $global['global_product_name_id'],
            'name'        => $global['global_product_name'],
            'price'       => 0,
            'is_tracking' => 0,
        );
    }

    private static function generate_code()
    {
        if (function_exists('tgs_shop_generate_ticket_code')) {
            return tgs_shop_generate_ticket_code('DC');
        }

        return 'DC-CAN-' . date('Ymd') . '-' . str_pad((string) mt_rand(0, 9999), 4, '0', STR_PAD_LEFT);
    }
}
