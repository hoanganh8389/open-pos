<?php
/**
 * KIỂM SOÁT QUÀ THEO MÃ (tgs_shop_management/docs/ma-hang-so-va-bien-the.md, mục "Quà phải là mã không gửi thuế").
 *
 * Luật: dòng quà (is_gift) chỉ được là mã KHÔNG gửi lên thuế (mã quà, Nội bộ…), vì tồn thuế chỉ đúng khi mỗi mã đi
 * trọn một đường. Tặng mã có gửi thuế (thường là mã chính, có hoá đơn đầu vào) làm lệch tồn thuế, giá vốn.
 * Hết quà thì lập phiếu chuyển đổi mã chính → mã quà (có duyệt, ngân sách), KHÔNG lấy thẳng mã chính.
 *
 * Hai chế độ (cả mạng, site option tgs_pos_gift_tax_mode; bật ở Cài đặt đặc biệt):
 *   warn  (mặc định) — vẫn ra đơn như cũ, báo nhân viên sau khi chốt, ghi vào phiếu bán để làm báo cáo.
 *   block            — chặn chốt đơn, nêu mã sai.
 *
 * Đơn bị cảnh báo lưu ở local_ledger.local_ledger_advance_meta → gift_tax_warnings (sku, tên, số lượng).
 * Báo cáo: SELECT … WHERE JSON_EXTRACT(local_ledger_advance_meta, '$.gift_tax_warnings') IS NOT NULL.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Gift_Tax_Guard
{
    const MODE_OPTION = 'tgs_pos_gift_tax_mode';
    const MODE_WARN   = 'warn';
    const MODE_BLOCK  = 'block';

    public static function mode()
    {
        return get_site_option(self::MODE_OPTION, self::MODE_WARN) === self::MODE_BLOCK ? self::MODE_BLOCK : self::MODE_WARN;
    }

    /**
     * Dòng quà dùng mã còn gửi lên thuế.
     * @return array<int, array{sku:string,name:string,qty:float}>
     */
    public static function offenders(array $products_data)
    {
        $gifts = array_filter($products_data, static function ($p) {
            return is_array($p) && !empty($p['is_gift']) && trim((string) ($p['sku'] ?? '')) !== '';
        });
        if (!$gifts) {
            return [];
        }
        TGS_Item_Variant::prime(array_column($gifts, 'sku'));
        $out = [];
        foreach ($gifts as $p) {
            $sku = trim((string) $p['sku']);
            if (!TGS_Item_Variant::sends_tax($sku)) {
                continue;
            }
            $key = $sku;
            if (!isset($out[$key])) {
                $out[$key] = ['sku' => $sku, 'name' => (string) ($p['name'] ?? $p['product_name'] ?? ''), 'qty' => 0.0];
            }
            $out[$key]['qty'] += (float) ($p['quantity'] ?? $p['qty'] ?? 0);
        }
        return array_values($out);
    }

    /** Câu báo cho nhân viên. */
    public static function message(array $offenders, $blocked)
    {
        $list = implode(', ', array_map(static function ($o) {
            return $o['sku'] . ($o['name'] !== '' ? ' (' . $o['name'] . ')' : '');
        }, $offenders));
        return ($blocked ? 'Không ra được đơn: ' : 'Lưu ý: ')
            . 'quà phải là mã quà không gửi thuế. Đang tặng mã có gửi thuế: ' . $list . '. '
            . 'Chọn mã quà của sản phẩm đó; hết quà thì nhờ quản lý lập phiếu chuyển đổi.';
    }

    /** Ghi cảnh báo vào phiếu bán để báo cáo shop nào hay tặng sai mã. Lỗi thì bỏ qua, không làm hỏng đơn. */
    public static function record($sale_ledger_id, array $offenders)
    {
        global $wpdb;
        $sale_ledger_id = (int) $sale_ledger_id;
        if ($sale_ledger_id <= 0 || !$offenders) {
            return;
        }
        $table = $wpdb->prefix . 'local_ledger';
        $raw = $wpdb->get_var($wpdb->prepare("SELECT local_ledger_advance_meta FROM {$table} WHERE local_ledger_id = %d", $sale_ledger_id));
        if ($wpdb->last_error) {
            return;
        }
        $meta = json_decode((string) $raw, true);
        $meta = is_array($meta) ? $meta : [];
        $meta['gift_tax_warnings'] = ['mode' => self::mode(), 'at' => current_time('mysql'), 'user_id' => get_current_user_id(), 'items' => $offenders];
        $wpdb->update($table, ['local_ledger_advance_meta' => wp_json_encode($meta, JSON_UNESCAPED_UNICODE)], ['local_ledger_id' => $sale_ledger_id]);
    }
}
