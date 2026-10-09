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
 *
 * ── ĐVT: NGUỒN LÀ BẢNG GỐC (chốt 01/10/2026) ────────────────────────────────
 * ĐVT hợp lệ = ĐVT khai ở Bảng gốc quy đổi (global_htsoft_unit_base, màn
 * tgs_htsoft_stock_converter — đồng bộ từ HTsoft), đọc qua cache global.pricing
 * (TGS_POS_Price_List::pricing_for_skus). KHÔNG dùng global_product_unit của bảng
 * sản phẩm BTsoft (khai lộn xộn, chưa dùng). normalize_units() đưa tên ĐVT giỏ gửi
 * lên về đúng tên Bảng gốc ("túi" → "Túi") trước khi cổng chạy và trước khi ghi
 * phiếu — để phiếu, đẩy HTsoft và cổng cùng một tên. Mã có Bảng gốc: ĐVT không có
 * trong Bảng gốc → CHẶN; có trong Bảng gốc thì không đòi HTsoft trùng tên từng chữ,
 * HTsoft có ĐVT đó (không phân biệt hoa/thường) thì vẫn so giá. Mã chưa có Bảng gốc
 * → giữ cách cũ (so với danh sách ĐVT HTsoft).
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

        $mismatches = self::compare($lines, $prices, $meta, $catalog, self::base_units($skus));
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
     * ĐVT của các mã theo BẢNG GỐC (global_htsoft_unit_base) — đọc thẳng Bảng gốc,
     * KHÔNG qua bảng giá shop (shop chưa khai giá mã đó vẫn biết ĐVT). Cache nhóm
     * global.price (Redis) — làm mới khi bảng unit_base đổi (tgs_htsoft_stock_converter).
     *
     * @return array [sku => [unit => ratio]] — mã chưa có Bảng gốc: không có key
     */
    public static function base_units(array $skus)
    {
        if (!$skus || !class_exists('TGS_POS_Price_List') || !class_exists('TGS_POS_Cache')) {
            return [];
        }
        $key_of = [];
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku !== '') {
                $key_of['ub1:' . $sku] = $sku;
            }
        }
        if (!$key_of) {
            return [];
        }

        $loaded = TGS_POS_Cache::remember_many('global.price', array_keys($key_of), function (array $keys) use ($key_of) {
            $skus = [];
            foreach ($keys as $k) {
                $skus[] = $key_of[$k];
            }
            $structure = TGS_POS_Price_List::structure_for_skus($skus);
            $out = [];
            foreach ($keys as $k) {
                $units = [];
                foreach ((array) ($structure[$key_of[$k]] ?? []) as $row) {
                    $unit = trim((string) ($row['unit'] ?? ''));
                    if ($unit !== '' && !isset($units[$unit])) {
                        $units[$unit] = (float) ($row['ratio'] ?? 1);
                    }
                }
                if ($units) {
                    $out[$k] = $units;
                }
            }
            return $out;
        });
        if (!is_array($loaded)) {
            return []; // tầng cache lỗi → coi như chưa có Bảng gốc (giữ cách kiểm cũ)
        }

        $out = [];
        foreach ($key_of as $k => $sku) {
            if (!empty($loaded[$k]) && is_array($loaded[$k])) {
                $out[$sku] = $loaded[$k];
            }
        }

        return $out;
    }

    /**
     * Đưa unit_name các dòng giỏ về đúng tên ĐVT của Bảng gốc. Gọi ở save_order
     * TRƯỚC cổng và trước khi ghi phiếu (phiếu + đẩy HTsoft dùng tên này).
     * Không đụng dòng không khớp được — để cổng báo.
     */
    public static function normalize_units(array $products_data)
    {
        $skus = [];
        foreach ($products_data as $p) {
            if (is_array($p) && trim((string) ($p['sku'] ?? '')) !== '') {
                $skus[] = trim((string) $p['sku']);
            }
        }
        $base = self::base_units(array_values(array_unique($skus)));
        if (!$base) {
            return $products_data;
        }
        foreach ($products_data as $i => $p) {
            if (!is_array($p)) {
                continue;
            }
            $sku = trim((string) ($p['sku'] ?? ''));
            if ($sku === '' || empty($base[$sku])) {
                continue;
            }
            $unit  = trim((string) ($p['unit_name'] ?? ($p['unit'] ?? '')));
            $canon = self::canonical_unit($base[$sku], $unit, (float) ($p['unit_ratio'] ?? 1));
            if ($canon !== null && $canon !== $unit) {
                $products_data[$i]['unit_name'] = $canon;
            }
        }

        return $products_data;
    }

    /**
     * Tên ĐVT chuẩn trong Bảng gốc của một mã: trùng tên → trùng tên bỏ hoa/thường,
     * dấu cách → không trùng tên thì theo tỉ lệ (chỉ khi đúng MỘT ĐVT có tỉ lệ đó —
     * giỏ lùi về ĐVT sản phẩm global nhưng tỉ lệ vẫn đúng). Không khớp → null.
     *
     * @param array $units [unit => ratio] của mã
     */
    public static function canonical_unit(array $units, $unit, $ratio = 1.0)
    {
        $unit = trim((string) $unit);
        if ($unit !== '' && isset($units[$unit])) {
            return $unit;
        }
        $key = self::unit_key($unit);
        if ($key !== '') {
            foreach ($units as $u => $r) {
                if (self::unit_key($u) === $key) {
                    return (string) $u;
                }
            }
        }
        $ratio = (float) $ratio;
        if ($ratio > 0 && $ratio < 1) {
            $ratio = 1 / $ratio;
        }
        if ($ratio <= 0) {
            $ratio = 1.0;
        }
        $hits = [];
        foreach ($units as $u => $r) {
            if (abs((float) $r - $ratio) < 0.0005) {
                $hits[] = (string) $u;
            }
        }

        return count($hits) === 1 ? $hits[0] : null;
    }

    /** Khoá so ĐVT: bỏ hoa/thường, dấu cách thừa, chuẩn Unicode NFC. */
    private static function unit_key($unit)
    {
        $u = trim((string) $unit);
        if ($u !== '' && class_exists('Normalizer')) {
            $n = Normalizer::normalize($u, Normalizer::FORM_C);
            if (is_string($n)) {
                $u = $n;
            }
        }
        $u = preg_replace('/\s+/u', ' ', $u);

        return function_exists('mb_strtolower') ? mb_strtolower($u, 'UTF-8') : strtolower($u);
    }

    /**
     * SO SÁNH — hàm thuần (không DB, không HTsoft) để test được.
     *
     * @param array $lines   từ lines()
     * @param array $prices  [sku => [unit => ?giá gồm thuế]] — HTsoft (priceByKho)
     * @param array $meta    [sku => ['name','tax','is_kct']] — HTsoft (metaByCodes)
     * @param array $catalog [sku => ['name','tax','is_kct']] — catalog local sẽ dùng để ra đơn
     * @param array $base    [sku => [unit => ratio]] — Bảng gốc (base_units); mã có ở đây thì
     *                       ĐVT kiểm theo Bảng gốc, không đòi HTsoft trùng tên
     * @return array<int,array{sku:string,name:string,unit:string,type:string,local:mixed,htsoft:mixed}>
     */
    public static function compare(array $lines, array $prices, array $meta, array $catalog, array $base = [])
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

            $ht_unit = $unit;
            if (!empty($base[$sku])) {
                // Mã có Bảng gốc: ĐVT phải có trong Bảng gốc (nguồn chuẩn), không xét
                // global_product_unit. HTsoft chỉ dùng để so giá khi có cùng ĐVT.
                if (self::canonical_unit($base[$sku], $unit, $l['ratio']) === null) {
                    $add('base_unit', $unit, null);
                    continue;
                }
                $ht_unit = isset($prices[$sku]) ? self::canonical_unit(
                    array_fill_keys(array_keys($prices[$sku]), 0.0), $unit, -1
                ) : null;
                if ($ht_unit === null) {
                    continue; // HTsoft không có ĐVT cùng tên → Bảng gốc đã xác nhận, không chặn
                }
            } elseif (!isset($prices[$sku]) || !array_key_exists($unit, $prices[$sku])) {
                $add('unit', $unit, null);
                continue;
            }

            $ht_price = $prices[$sku][$ht_unit];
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
                case 'base_unit':
                    $parts[] = "{$label}: Bảng gốc quy đổi không có ĐVT này";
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
