<?php
/**
 * Phiếu hoàn của máy bán React → hàng chờ điều chỉnh hoá đơn Viettel.
 *
 * POS cũ: phiếu hoàn ghi xong thì bắn `tgs_pos_return_committed`, plugin Viettel
 * nghe hook đó để lập hàng chờ điều chỉnh giảm cho hoá đơn của đơn bán gốc.
 * POS React: phiếu hoàn ghi ở open-ketoan rồi được chép về sổ WP qua
 * TGS_POS_Ledger_Mirror — đường này KHÔNG đi qua dịch vụ hoàn cũ nên hook trên
 * không bắn, đơn đã xuất hoá đơn mà trả hàng thì thuế không được điều chỉnh.
 *
 * Ở đây nghe `tgs_pos_ledger_mirrored` và gọi THẲNG bộ xử lý điều chỉnh của plugin
 * Viettel. Không bắn lại cả hook `tgs_pos_return_committed`: hook đó còn có
 * TGS_POS_Return_Payment nghe để lập phiếu chi hoàn tiền — với React, phiếu chi đã
 * có ở open-ketoan, bắn lại sẽ chi tiền hai lần.
 *
 * Phiếu hoàn React hiện về WP qua cầu nối open-ketoan-bridge (sự kiện
 * pos.return.recorded → TGS_Acc_Ledger_Mirror), cầu nối bắn `tgs_acc_ledger_mirrored`
 * (đang ở đúng site, sau COMMIT) chứ không bắn `tgs_pos_ledger_mirrored` — nên nghe cả
 * hai. Mỗi phiếu hoàn chỉ đi một đường; bộ xử lý Viettel tự chống trùng theo phiếu hoàn.
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Mirror_Tax_Adjust
{
    public static function init()
    {
        add_action('tgs_pos_ledger_mirrored', [__CLASS__, 'on_mirrored'], 10, 3);
        // Cầu nối: ($entity, $ledger_ids, $pg_id, $blog_id) — site đã được chuyển sẵn.
        add_action('tgs_acc_ledger_mirrored', [__CLASS__, 'on_mirrored'], 10, 3);
    }

    /**
     * @param string $entity     loại chứng từ vừa chép (order, return, …)
     * @param array  $ledger_ids {role: local_ledger_id}
     * @param string $pg_id      id chứng từ ở open-ketoan
     * @return array|null kết quả bộ xử lý (để test đọc), null nếu không làm gì
     */
    public static function on_mirrored($entity, $ledger_ids, $pg_id = '')
    {
        if ($entity !== 'return') {
            return null;
        }
        $return_id = (int) ($ledger_ids['return'] ?? 0);
        if ($return_id <= 0) {
            return null;
        }
        if (!class_exists('TGS_Viettel_Invoice_Return_Adjustment')
            || !method_exists('TGS_Viettel_Invoice_Return_Adjustment', 'instance')) {
            return null;
        }
        $service = TGS_Viettel_Invoice_Return_Adjustment::instance();
        if (!$service || !method_exists($service, 'handle_return_committed')) {
            return null;
        }

        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_parent_id, user_id, is_deleted FROM {$wpdb->prefix}local_ledger WHERE local_ledger_id = %d",
            $return_id
        ), ARRAY_A);
        // Phiếu hoàn bị huỷ ở open-ketoan (bản chép deleted) thì không lập điều chỉnh.
        if (!$row || (int) $row['is_deleted'] === 1) {
            return null;
        }
        $sale_id = (int) $row['local_ledger_parent_id'];
        if ($sale_id <= 0) {
            return null;
        }

        $result = ['success' => true, 'return_ledger_id' => $return_id, 'message' => ''];
        $args = ['sale_ledger_id' => $sale_id, 'operator_id' => (int) $row['user_id'], 'source' => 'react_mirror', 'pg_id' => (string) $pg_id];
        try {
            $service->handle_return_committed($result, $args);
        } catch (Throwable $e) {
            // Bản chép sổ đã COMMIT; lỗi thuế không được làm hỏng đồng bộ — màn Gửi thuế có nút thử lại.
            error_log('[tgs_pos] điều chỉnh hoá đơn cho phiếu hoàn ' . $return_id . ' lỗi: ' . $e->getMessage());
            return null;
        }
        return $result;
    }
}

TGS_POS_Mirror_Tax_Adjust::init();
