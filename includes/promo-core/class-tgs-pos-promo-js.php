<?php
// [2026-12-25 Võ Hoàng] G7 — phép tính kiểu JS cho bản PHP của luật khuyến mãi Core (Math.round, `${n}`, toLocaleString vi-VN, localeCompare, Date.parse) (đóng góp)
/**
 * Luật khuyến mãi Core (react/packages/pos-core/src/promo-core — bản chép Core bizcity-open-ketoan rule-contracts @ 87b8bc1b2) viết bằng TS.
 * Bản PHP (TGS_POS_Promo_Core) phải ra ĐÚNG từng đồng, từng chữ như TS, nên mọi phép mà PHP làm khác JS đi qua lớp này:
 *   - round: Math.round của JS (nửa lên, -2.5 → -2) — KHÔNG dùng round() của PHP;
 *   - str:   `${n}` của JS (3.0 → "3", 0.1 + 0.2 → "0.30000000000000004");
 *   - vnd:   n.toLocaleString('vi-VN') (dấu chấm nghìn, dấu phẩy thập phân, tối đa 3 chữ số lẻ);
 *   - locale_compare: String.prototype.localeCompare (bộ sắp ICU gốc, chữ ASCII) — thuật toán y promo-core/collate.ts;
 *   - date_ms: Date.parse('YYYY-MM-DDT00:00:00Z') (ngày 29–31 tràn sang tháng sau như V8; sai khuôn → null = NaN);
 *   - trim / upper: String.prototype.trim / toUpperCase (chữ ASCII).
 * Chạy được dưới `php -n` (không cần mbstring / intl).
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Promo_Js
{
    const ORDER = " _-,;:!?.'\"()[]{}@*/\\&#%`^+<=>|~$0123456789abcdefghijklmnopqrstuvwxyz";
    const WS = '[\t\n\x0B\f\r \x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]';

    /** @var array<string,int>|null */
    private static $rank = null;

    /** Số theo nghĩa JS (typeof === 'number'). */
    public static function num($v)
    {
        return is_int($v) || is_float($v);
    }

    /** Number.isFinite. */
    public static function finite($v)
    {
        return self::num($v) && is_finite((float) $v);
    }

    /** Giá trị "truthy" của JS (mảng / đối tượng luôn đúng). */
    public static function truthy($v)
    {
        if ($v === null || $v === false || $v === '') return false;
        if (is_int($v)) return $v !== 0;
        if (is_float($v)) return !($v == 0.0 || is_nan($v));
        return true;
    }

    /** Array.prototype.includes (SameValueZero: 3 và 3.0 bằng nhau, '3' khác 3). */
    public static function includes($list, $v)
    {
        if (!is_array($list)) return false;
        foreach ($list as $x) {
            if (self::num($x) && self::num($v)) {
                if ($x == $v) return true;
            } elseif ($x === $v) {
                return true;
            }
        }
        return false;
    }

    /** Math.round. */
    public static function round($x)
    {
        $f = floor($x);
        return ($x - $f >= 0.5) ? $f + 1 : $f;
    }

    /** Math.round(n × 10000) / 10000 — làm tròn số lượng 4 chữ số. */
    public static function r4($n)
    {
        return self::round($n * 10000) / 10000;
    }

    /** Math.floor. */
    public static function floor($x)
    {
        return floor($x);
    }

    /** Math.min(...list) — rỗng = Infinity. */
    public static function min_of(array $list)
    {
        $m = INF;
        foreach ($list as $x) {
            if (is_float($x) && is_nan($x)) return NAN;
            if ($x < $m) $m = $x;
        }
        return $m;
    }

    /** `${n}` của JS. */
    public static function str($n)
    {
        if (is_string($n)) return $n;
        if (is_bool($n)) return $n ? 'true' : 'false';
        if ($n === null) return 'null';
        if (is_int($n)) return (string) $n;
        $f = (float) $n;
        if (is_nan($f)) return 'NaN';
        if (is_infinite($f)) return $f > 0 ? 'Infinity' : '-Infinity';
        if ($f == 0.0) return '0';
        $abs = abs($f);
        if ($f == floor($f) && $abs < 1e21) return sprintf('%.0f', $f);
        $s = '';
        for ($p = 1; $p <= 17; $p++) {
            $s = sprintf('%.' . $p . 'g', $f);
            if ((float) $s === $f) break;
        }
        if (strpos($s, 'e') === false && strpos($s, 'E') === false) return $s;
        // Dạng mũ: JS chỉ dùng khi |n| < 1e-6 hoặc ≥ 1e21; còn lại viết thường.
        list($mant, $exp) = explode('e', strtolower($s));
        $exp = (int) $exp;
        $neg = $mant[0] === '-';
        if ($neg) $mant = substr($mant, 1);
        $digits = str_replace('.', '', $mant);
        if ($abs >= 1e-6 && $abs < 1e21) {
            $point = 1 + $exp;
            if ($point <= 0) $out = '0.' . str_repeat('0', -$point) . $digits;
            elseif ($point >= strlen($digits)) $out = $digits . str_repeat('0', $point - strlen($digits));
            else $out = substr($digits, 0, $point) . '.' . substr($digits, $point);
            return ($neg ? '-' : '') . $out;
        }
        $m = strlen($digits) > 1 ? $digits[0] . '.' . substr($digits, 1) : $digits;
        return ($neg ? '-' : '') . $m . 'e' . ($exp < 0 ? '-' : '+') . abs($exp);
    }

    /** n.toLocaleString('vi-VN'): 1234567.8915 → "1.234.567,892". */
    public static function vnd($n)
    {
        $f = (float) $n;
        if (is_nan($f)) return 'NaN';
        if (is_infinite($f)) return $f > 0 ? '∞' : '-∞';
        $neg = $f < 0;
        $s = number_format(abs($f), 3, ',', '.');
        $s = rtrim(rtrim($s, '0'), ',');
        if ($s === '0') $neg = false;
        return ($neg ? '-' : '') . $s;
    }

    /** String.prototype.trim. */
    public static function trim($s)
    {
        $s = (string) $s;
        $t = preg_replace('/^' . self::WS . '+|' . self::WS . '+$/u', '', $s);
        return $t === null ? trim($s) : $t;
    }

    /** toUpperCase cho chữ ASCII. */
    public static function upper($s)
    {
        return strtr((string) $s, 'abcdefghijklmnopqrstuvwxyz', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ');
    }

    /** String.length (đơn vị UTF-16). */
    public static function length($s)
    {
        $s = (string) $s;
        $cp = preg_match_all('/./su', $s);
        if ($cp === false) return strlen($s);
        $astral = preg_match_all('/[\x{10000}-\x{10FFFF}]/u', $s);
        return $cp + (int) $astral;
    }

    /** String.prototype.slice (theo byte — chỉ dùng cho chuỗi ngày / giờ ASCII). */
    public static function slice($s, $start, $end = null)
    {
        $s = (string) $s;
        $len = strlen($s);
        $a = $start < 0 ? max($len + $start, 0) : min($start, $len);
        $b = $end === null ? $len : ($end < 0 ? max($len + $end, 0) : min($end, $len));
        return $b > $a ? substr($s, $a, $b - $a) : '';
    }

    /** So chuỗi theo mã ký tự (toán tử < của JS trên chuỗi ASCII). */
    public static function cmp($a, $b)
    {
        $c = strcmp((string) $a, (string) $b);
        return $c < 0 ? -1 : ($c > 0 ? 1 : 0);
    }

    private static function chars($s)
    {
        $out = preg_split('//u', (string) $s, -1, PREG_SPLIT_NO_EMPTY);
        return $out === false ? str_split((string) $s) : $out;
    }

    private static function code_point($c)
    {
        $b = array_values(unpack('C*', $c));
        $n = count($b);
        if ($n === 1) return $b[0];
        if ($n === 2) return (($b[0] & 0x1F) << 6) | ($b[1] & 0x3F);
        if ($n === 3) return (($b[0] & 0x0F) << 12) | (($b[1] & 0x3F) << 6) | ($b[2] & 0x3F);
        return (($b[0] & 0x07) << 18) | (($b[1] & 0x3F) << 12) | (($b[2] & 0x3F) << 6) | ($b[3] & 0x3F);
    }

    private static function rank_of($c)
    {
        if (self::$rank === null) {
            self::$rank = [];
            $o = self::ORDER;
            for ($i = 0, $n = strlen($o); $i < $n; $i++) self::$rank[$o[$i]] = $i + 1;
        }
        $l = strlen($c) === 1 ? strtolower($c) : $c;
        return self::$rank[$l] ?? 1000 + self::code_point($c);
    }

    private static function is_upper($c)
    {
        return strlen($c) === 1 && $c >= 'A' && $c <= 'Z';
    }

    /** String.prototype.localeCompare (dấu −1 / 0 / 1) — y promo-core/collate.ts. */
    public static function locale_compare($a, $b)
    {
        $ca = self::chars($a);
        $cb = self::chars($b);
        $n = min(count($ca), count($cb));
        for ($i = 0; $i < $n; $i++) {
            $d = self::rank_of($ca[$i]) - self::rank_of($cb[$i]);
            if ($d) return $d < 0 ? -1 : 1;
        }
        if (count($ca) !== count($cb)) return count($ca) < count($cb) ? -1 : 1;
        for ($i = 0; $i < $n; $i++) {
            $la = self::is_upper($ca[$i]);
            $lb = self::is_upper($cb[$i]);
            if ($la !== $lb) return $la ? 1 : -1;
        }
        return 0;
    }

    /** Date.parse(`${d}T00:00:00Z`) — mili giây, hoặc null (NaN). Ngày 29–31 vượt tháng thì tràn sang tháng sau như V8. */
    public static function date_ms($d)
    {
        if (!is_string($d) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})\z/', $d, $m)) return null;
        $y = (int) $m[1];
        $mo = (int) $m[2];
        $da = (int) $m[3];
        if ($mo < 1 || $mo > 12 || $da < 1 || $da > 31) return null;
        // Số ngày từ 1970-01-01 (lịch Gregory đón trước), không phụ thuộc gmmktime.
        $days = self::days_from_civil($y, $mo, 1) + ($da - 1);
        return $days * 86400000;
    }

    private static function days_from_civil($y, $m, $d)
    {
        $y -= $m <= 2 ? 1 : 0;
        $era = intdiv($y >= 0 ? $y : $y - 399, 400);
        $yoe = $y - $era * 400;
        $doy = intdiv(153 * ($m + ($m > 2 ? -3 : 9)) + 2, 5) + $d - 1;
        $doe = $yoe * 365 + intdiv($yoe, 4) - intdiv($yoe, 100) + $doy;
        return $era * 146097 + $doe - 719468;
    }

    /** new Date(ms).getUTCDay() (0 = Chủ nhật). */
    public static function utc_day($ms)
    {
        $days = (int) floor($ms / 86400000);
        return (($days + 4) % 7 + 7) % 7;
    }
}
