<?php
/**
 * CỔNG HTsoft TRƯỚC KHI RA ĐƠN — máy chủ tự đối chiếu với HTsoft thật.
 *
 * ── VẤN ĐỀ ──────────────────────────────────────────────────────────────────
 * HTsoft là gốc giá / thuế / tên / ĐVT. POS bán theo dữ liệu đã đồng bộ về
 * (catalog, bảng giá, cache) — mà đồng bộ CHƯA CHẮC đã mới nhất. Trình duyệt
 * có bước chốt cuối (ensureCartReady + live=1) nhưng:
 *   - lỗi mạng ở bước đó thì trình duyệt cho đi tiếp ("Vẫn cho tiếp tục");
 *   - HTsoft lỗi ở get_converter_configs thì lặng lẽ giữ giá local;
 *   - tab mở lâu / máy khác vừa đổi giá.
 * Khi đó phiếu đẩy sang HTsoft mang giá/thuế cũ.
 *
 * ── LUẬT (chốt 29/09/2026) ─────────────────────────────────────────────────
 * Site BẬT đẩy HTsoft → trước khi tạo bất kỳ phiếu nào, hỏi HTsoft:
 *   - thuế suất / KCT của mã (MATHANG)          khác catalog  → CHẶN
 *   - ĐVT đang bán có trên HTsoft không        không có      → CHẶN
 *   - giá GỐC theo ĐVT bán (gồm thuế, TRƯỚC CK) khác HTsoft   → CHẶN
 *   - tên khác                                  → chỉ ghi ngược catalog, không chặn
 * Chặn = báo rõ từng dòng; POS tự nạp lại giá HTsoft vào giỏ, thu ngân xác nhận
 * với khách rồi thanh toán lại. Không bao giờ ra đơn khác số khách đã thấy.
 * Dòng quà / giá 0 không so. Chiết khấu, khuyến mãi là của mình — không so.
 * HTsoft KHÔNG trả lời (mạng, chậm, lỗi) → VẪN BÁN (lưu local mã BT, đẩy lại sau).
 * Site TẮT đẩy → không kiểm (shop không lấy HTsoft làm gốc).
 *
 * Tên/thuế HTsoft luôn được ghi ngược về catalog (TGS_POS_Ajax_HTSoft::apply_meta_writeback)
 * — lần thanh toán lại dùng đúng thuế HTsoft.
 *
 * ── CHẾ ĐỘ (network option tgs_pos_htsoft_price_guard_mode) ─────────────────
 *   block  (mặc định) lệch → chặn
 *   log    lệch → ghi nhật ký JSONL kênh 'htsoft_price_guard', VẪN BÁN
 *          (dùng lúc mới triển khai: xem shop nào cấu hình bảng giá lệch HTsoft)
 *   off    không kiểm
 * Đổi tức thì, không cần deploy: update_site_option('tgs_pos_htsoft_price_guard_mode', 'log').
 * Rà trước khi bật: php wp-content/plugins/tgs_pos/tools/audit-htsoft-gia.php
 *
 * Giá theo luật hàng chính / hàng thường: TGS_POS_Price_List::resolve_unit_prices()
 * — dùng chung cho cả bảng giá POS lẫn giá HTsoft (TGS_HTsoft_Invoice::priceByKho).
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_HTsoft_Price_Guard
{
    const ERROR_CODE = 'htsoft_price_mismatch';
    const OPTION_MODE = 'tgs_pos_htsoft_price_guard_mode';
    const LOG_CHANNEL = 'htsoft_price_guard';

    /** Chênh ≤ 1đ hoặc ≤ 0,05% (làm tròn giá trước thuế ↔ gồm thuế) coi như khớp. */
    const TOLERANCE_VND = 1.0;
    const TOLERANCE_RATIO = 0.0005;

    /** block | log | off */
    public static function mode()
    {
        $m = (string) get_site_option(self::OPTION_MODE, 'block');

        return in_array($m, ['block', 'log', 'off'], true) ? $m : 'block';
    }

    public static function enabled()
    {
        return self::mode() !== 'off'
            && class_exists('TGS_POS_HTsoft_Invoice_Push')
            && TGS_POS_HTsoft_Invoice_Push::ready()
            && TGS_POS_HTsoft_Invoice_Push::push_enabled()
            && (bool) apply_filters('tgs_pos_htsoft_price_guard_enabled', true);
    }

    /**
     * @param array $products_data dòng hàng POS gửi lên (sku, price = giá TRƯỚC thuế / ĐVT nhỏ nhất,
     *                             unit_name, unit_ratio, is_gift…)
     * @return true|WP_Error
     */
    public static function check(array $products_data)
    {
        if (!self::enabled()) {
            return true;
        }

        $lines = self::lines($products_data);
        if (!$lines) {
            return true;
        }
        $skus = array_values(array_unique(array_column($lines, 'sku')));

        $prices = TGS_POS_HTsoft_Invoice_Push::htsoft_prices($skus);
        $meta   = TGS_POS_HTsoft_Invoice_Push::htsoft_meta($skus);
        if (!is_array($prices) || !is_array($meta)) {
            // HTsoft không trả lời → vẫn bán (quyết định 29/09/2026). Đẩy lại sau sẽ gặp HTsoft.
            error_log('[TGS POS] Cổng giá HTsoft: không hỏi được HTsoft — cho bán, đơn giữ local nếu đẩy lỗi.');
            return true;
        }

        if (!$prices) {
            // HTsoft trả lời nhưng KHÔNG có giá nào: kho của shop không có trên HTsoft / kho
            // chưa gán bảng giá. Đó là lỗi cấu hình, không phải lệch giá → không đối chiếu
            // được → vẫn bán (đẩy phiếu sẽ báo lỗi kho, đơn giữ local mã BT như hiện nay).
            self::log([], 'kho_khong_co_gia');
            return true;
        }

        $catalog = self::catalog($skus);

        // HTsoft là gốc: ghi ngược tên/thuế về catalog trước (lần thanh toán lại dùng đúng).
        if ($meta && class_exists('TGS_POS_Ajax_HTSoft') && method_exists('TGS_POS_Ajax_HTSoft', 'apply_meta_writeback')) {
            TGS_POS_Ajax_HTSoft::apply_meta_writeback($meta);
        }

        $mismatches = self::compare($lines, $prices, $meta, $catalog);
        if (!$mismatches) {
            return true;
        }

        self::log($mismatches);
        if (self::mode() === 'log') {
            return true; // chế độ quan sát: ghi nhật ký, vẫn bán
        }

        return new WP_Error(self::ERROR_CODE, self::message($mismatches), ['mismatches' => $mismatches]);
    }

    /**
     * Các dòng cần đối chiếu — bỏ quà, dòng giá 0, dòng thiếu mã.
     *
     * @return array<int,array{sku:string,unit:string,ratio:float,price:float}>
     */
    public static function lines(array $products_data)
    {
        $out = [];
        foreach ($products_data as $p) {
            if (!is_array($p) || !empty($p['is_gift'])) {
                continue;
            }
            $sku   = trim((string) ($p['sku'] ?? ''));
            $price = (float) ($p['price'] ?? 0);
            if ($sku === '' || $price <= 0) {
                continue;
            }
            $ratio = (float) ($p['unit_ratio'] ?? 1);
            if ($ratio > 0 && $ratio < 1) {
                $ratio = 1 / $ratio; // cùng cách chuẩn hoá với TGS_POS_Order_Handler
            }
            if ($ratio <= 0) {
                $ratio = 1;
            }
            $out[] = [
                'sku'   => $sku,
                'unit'  => trim((string) ($p['unit_name'] ?? ($p['unit'] ?? ''))),
                'ratio' => $ratio,
                'price' => $price,
            ];
        }

        return $out;
    }

    /**
     * SO SÁNH — hàm thuần (không DB, không HTsoft) để test được.
     *
     * @param array $lines   từ lines()
     * @param array $prices  [sku => [unit => ?giá gồm thuế]] — HTsoft (priceByKho)
     * @param array $meta    [sku => ['name','tax','is_kct']] — HTsoft (metaByCodes)
     * @param array $catalog [sku => ['name','tax','is_kct']] — catalog local sẽ dùng để ra đơn
     * @return array<int,array{sku:string,name:string,unit:string,type:string,local:mixed,htsoft:mixed}>
     */
    public static function compare(array $lines, array $prices, array $meta, array $catalog)
    {
        $out      = [];
        $seen     = [];
        $sku_seen = []; // thuế / mã thiếu là theo MÃ — báo một lần dù giỏ có nhiều ĐVT
        foreach ($lines as $l) {
            $sku  = $l['sku'];
            $unit = $l['unit'];
            $key  = $sku . '|' . $unit;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $name = (string) ($meta[$sku]['name'] ?? ($catalog[$sku]['name'] ?? $sku));
            $add  = function ($type, $local, $htsoft) use (&$out, $sku, $name, $unit) {
                $out[] = ['sku' => $sku, 'name' => $name, 'unit' => $unit, 'type' => $type, 'local' => $local, 'htsoft' => $htsoft];
            };

            $first_of_sku    = !isset($sku_seen[$sku]);
            $sku_seen[$sku] = true;

            if (!isset($meta[$sku])) {
                if ($first_of_sku) {
                    $add('missing', null, null);
                }
                continue;
            }

            $ht_kct  = (int) ($meta[$sku]['is_kct'] ?? 0) === 1;
            $ht_tax  = $ht_kct ? 0.0 : (float) ($meta[$sku]['tax'] ?? 0);
            $loc_kct = (int) ($catalog[$sku]['is_kct'] ?? 0) === 1;
            $loc_tax = $loc_kct ? 0.0 : (float) ($catalog[$sku]['tax'] ?? 0);
            if ($first_of_sku && ($ht_kct !== $loc_kct || abs($ht_tax - $loc_tax) >= 0.001)) {
                $add('tax', $loc_kct ? 'KCT' : $loc_tax, $ht_kct ? 'KCT' : $ht_tax);
            }

            if (!isset($prices[$sku]) || !array_key_exists($unit, $prices[$sku])) {
                $add('unit', $unit, null);
                continue;
            }

            $ht_price = $prices[$sku][$unit];
            // Giá thu ngân đang bán theo ĐVT bán, gồm thuế (cùng công thức build_lines khi đẩy phiếu).
            $local_price = round($l['price'] * $l['ratio'] * (1 + $loc_tax / 100));
            if ($ht_price === null || $ht_price <= 0) {
                $add('price', $local_price, null);
                continue;
            }
            $tol = max(self::TOLERANCE_VND, (float) $ht_price * self::TOLERANCE_RATIO);
            if (abs($local_price - (float) $ht_price) > $tol) {
                $add('price', $local_price, (float) $ht_price);
            }
        }

        return $out;
    }

    public static function message(array $mismatches)
    {
        $fmt = function ($n) {
            return number_format((float) $n, 0, ',', '.');
        };
        $parts = [];
        foreach (array_slice($mismatches, 0, 6) as $m) {
            $label = $m['name'] . ($m['unit'] !== '' ? ' (' . $m['unit'] . ')' : '');
            switch ($m['type']) {
                case 'price':
                    $parts[] = $m['htsoft'] === null
                        ? "{$label}: HTsoft chưa có giá cho ĐVT này"
                        : "{$label}: giá {$fmt($m['local'])} → HTsoft {$fmt($m['htsoft'])}";
                    break;
                case 'tax':
                    $l = is_string($m['local']) ? $m['local'] : $m['local'] . '%';
                    $h = is_string($m['htsoft']) ? $m['htsoft'] : $m['htsoft'] . '%';
                    $parts[] = "{$label}: thuế {$l} → HTsoft {$h}";
                    break;
                case 'unit':
                    $parts[] = "{$label}: HTsoft không có ĐVT này";
                    break;
                default:
                    $parts[] = "{$label}: không tìm thấy mã trên HTsoft";
            }
        }
        $more = count($mismatches) > 6 ? ' … và ' . (count($mismatches) - 6) . ' dòng khác' : '';

        return 'Giá/thuế trên HTsoft khác giỏ hàng — POS đã nạp lại theo HTsoft, kiểm tra lại với khách rồi bấm Thanh toán: '
            . implode('; ', $parts) . $more . '.';
    }

    /** Nhật ký lệch (mọi chế độ) — kế toán/quản trị xem shop nào hay lệch HTsoft. */
    private static function log(array $mismatches, $reason = 'lech')
    {
        if (!class_exists('TGS_POS_Jsonl_Log')) {
            return;
        }
        TGS_POS_Jsonl_Log::write(self::LOG_CHANNEL, [
            'reason'     => $reason, // lech | kho_khong_co_gia
            'mode'       => self::mode(),
            'blocked'    => $reason === 'lech' && self::mode() === 'block',
            'kho'        => class_exists('TGS_POS_Site_Reader') ? TGS_POS_Site_Reader::code() : '',
            'user_id'    => get_current_user_id(),
            'mismatches' => $mismatches,
        ]);
    }

    /** Tên/thuế catalog local (thứ sẽ ghi vào đơn nếu cho qua). */
    private static function catalog(array $skus)
    {
        global $wpdb;

        $table = defined('TGS_TABLE_GLOBAL_PRODUCT_NAME')
            ? TGS_TABLE_GLOBAL_PRODUCT_NAME
            : $wpdb->base_prefix . 'global_product_name';
        if (!$skus || !TGS_POS_Cache::table_exists($table)) {
            return [];
        }
        $kct = TGS_POS_Cache::column_exists($table, 'global_product_is_kct') ? 'global_product_is_kct' : '0';
        $ph  = implode(',', array_fill(0, count($skus), '%s'));
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared — đọc TƯƠI, không cache: đây là cổng ra đơn.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT global_product_sku AS sku, global_product_name AS name, global_product_tax AS tax, {$kct} AS is_kct
               FROM {$table} WHERE global_product_sku IN ({$ph}) AND (is_deleted = 0 OR is_deleted IS NULL)",
            ...$skus
        ), ARRAY_A) ?: [];

        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r['sku']] = ['name' => (string) $r['name'], 'tax' => (float) $r['tax'], 'is_kct' => (int) $r['is_kct']];
        }

        return $out;
    }
}
