<?php
/**
 * ĐVT THEO BẢNG GỐC cho dòng giỏ trước khi ghi phiếu: đưa unit_name về đúng tên ĐVT của Bảng gốc quy đổi
 * (tgs_htsoft_stock_converter, qua cache global.pricing) — giỏ có lúc lùi về ĐVT sản phẩm global ("túi") trong khi
 * Bảng gốc là "Túi". Chỉ đọc dữ liệu local, không gọi phần mềm nào khác.
 * (Tách từ cổng đối chiếu giá HTsoft trước khi ra đơn — cổng đó đã bỏ cùng việc đẩy hoá đơn sang HTsoft, 20/10/2026.)
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Unit_Normalizer
{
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
     * trước khi ghi phiếu. Không đụng dòng không khớp được.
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
}
