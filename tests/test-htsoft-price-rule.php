<?php
/**
 * Bước chốt cuối lấy giá THẬT từ HTsoft (tgs_htsoft_connector: TGS_HTsoft_Invoice::priceByKho)
 * phải ra CÙNG LUẬT với bảng giá POS (TGS_POS_Price_List::resolve_unit_prices).
 * Dùng client HTsoft GIẢ (không cần SQL Server, không cần WordPress).
 *
 *   php wp-content/plugins/tgs_pos/tests/test-htsoft-price-rule.php
 */

if (PHP_SAPI !== 'cli') {
    exit;
}
define('ABSPATH', __DIR__ . '/');
$plugins = dirname(__DIR__, 2);
require $plugins . '/tgs_pos/functions/class-tgs-pos-price-list.php';
require $plugins . '/tgs_htsoft_connector/includes/class-tgs-htsoft-client.php';
require $plugins . '/tgs_htsoft_connector/includes/class-tgs-htsoft-invoice.php';

/** Client giả: kho KHO01 → bảng giá 12, bảng giá công ty = 21. */
class Fake_HTsoft_Client extends TGS_HTsoft_Client
{
    public $kho_pg = 12; // bảng giá của kho
    public $comp_pg = 21; // bảng giá công ty (null = không tìm thấy)
    public $rows = [];   // PriceGroupDetail (giá)
    public $units = [];  // MATHANGUNITGRID (đủ ĐVT)

    public function __construct()
    {
    }

    public function queryOne(string $sql, array $params = []): ?array
    {
        if (stripos($sql, 'FROM KHO') !== false) {
            return ['PRICEGROUPID' => $this->kho_pg];
        }
        if (stripos($sql, 'FROM PriceGroup') !== false) {
            return $this->comp_pg === null ? null : ['ID' => $this->comp_pg];
        }
        return null;
    }

    public function queryAll(string $sql, array $params = []): array
    {
        return stripos($sql, 'PriceGroupDetail') !== false ? $this->rows : $this->units;
    }
}

$row = function ($sku, $unit, $pg, $price, $rate, $main) {
    return ['MHCODE' => $sku, 'UNITTEN' => $unit, 'PRICEGROUPID' => $pg, 'GIABANLE' => $price, 'URATE' => $rate, 'MAINITEM' => $main];
};

$client = new Fake_HTsoft_Client();
$client->rows = [
    // HÀNG CHÍNH A: công ty chỉ khai Lốc_4 = 32.000; kho khai Hộp = 7.500
    $row('A', 'Hộp', 12, 7500, 1, 1),
    $row('A', 'Lốc_4', 21, 32000, 4, 1),
    // HÀNG CHÍNH B: công ty KHÔNG có giá nào; kho có Hộp = 9.000
    $row('B', 'Hộp', 12, 9000, 1, 1),
    // HÀNG THƯỜNG C: kho chỉ khai Lốc_4 = 30.000; công ty Hộp = 8.000
    $row('C', 'Lốc_4', 12, 30000, 4, 0),
    $row('C', 'Hộp', 21, 8000, 1, 0),
    // HÀNG THƯỜNG D: kho không có; công ty Hộp = 8.000, Lốc_4 (dòng giá 0)
    $row('D', 'Hộp', 21, 8000, 1, 0),
    $row('D', 'Lốc_4', 21, 0, 4, 0),
];

// Đủ ĐVT trên HTsoft — A có thêm Thùng_24 CHƯA khai giá ở bảng nào.
$unit = function ($sku, $u, $rate, $main) {
    return ['MHCODE' => $sku, 'UNITTEN' => $u, 'URATE' => $rate, 'MAINITEM' => $main];
};
$client->units = [
    $unit('A', 'Hộp', 1, 1), $unit('A', 'Lốc_4', 4, 1), $unit('A', 'Thùng_24', 24, 1),
    $unit('B', 'Hộp', 1, 1),
    $unit('C', 'Hộp', 1, 0), $unit('C', 'Lốc_4', 4, 0),
    $unit('D', 'Hộp', 1, 0), $unit('D', 'Lốc_4', 4, 0),
];

$svc = new TGS_HTsoft_Invoice($client);
$got = $svc->priceByKho('KHO01', ['A', 'B', 'C', 'D']);

$failed = 0;
$check = function ($name, $got, $want) use (&$failed) {
    $ok = $got === $want;
    echo ($ok ? '  PASS ' : '  FAIL ') . $name . ($ok ? '' : "\n       muốn " . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n       được " . json_encode($got, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) {
        $failed++;
    }
};

$check('Hàng chính A: Hộp = 32.000/4 = 8.000 (công ty), KHÔNG lấy 7.500 của kho; Thùng_24 chưa khai → quy đổi 192.000', $got['A'] ?? null, ['Hộp' => 8000.0, 'Lốc_4' => 32000.0, 'Thùng_24' => 192000.0]);
$check('Hàng chính B: công ty không có giá → null, KHÔNG lấy 9.000 của kho', $got['B'] ?? null, ['Hộp' => null]);
$check('Hàng thường C: Hộp = 30.000/4 = 7.500 (quy đổi KHO trước), không lấy 8.000 công ty', $got['C'] ?? null, ['Hộp' => 7500.0, 'Lốc_4' => 30000.0]);
$check('Hàng thường D: kho không có → công ty Hộp 8.000, Lốc_4 quy đổi 32.000 (dòng công ty khai 0)', $got['D'] ?? null, ['Hộp' => 8000.0, 'Lốc_4' => 32000.0]);

// ── Kho áp CHÍNH bảng giá công ty (vd Kho Trụ sở, PriceGroup 18 = BG cty TGS) ──
$c2 = new Fake_HTsoft_Client();
$c2->kho_pg  = 18;
$c2->comp_pg = 18;
$c2->rows  = [$row('M', 'Bộ', 18, 179000, 1, 1), $row('N', 'Hộp', 18, 9000, 1, 0)];
$c2->units = [$unit('M', 'Bộ', 1, 1), $unit('N', 'Hộp', 1, 0), $unit('N', 'Lốc_4', 4, 0)];
$g2 = (new TGS_HTsoft_Invoice($c2))->priceByKho('HOTGS', ['M', 'N']);
$check('Kho dùng CHÍNH bảng giá công ty: hàng chính M vẫn có giá 179.000 (không ra null)', $g2['M'] ?? null, ['Bộ' => 179000.0]);
$check('Kho dùng CHÍNH bảng giá công ty: hàng thường N Hộp 9.000, Lốc_4 quy đổi 36.000', $g2['N'] ?? null, ['Hộp' => 9000.0, 'Lốc_4' => 36000.0]);

// ── Không tìm thấy bảng giá công ty → hàng chính lấy giá kho (không có gì để ưu tiên) ──
$c3 = new Fake_HTsoft_Client();
$c3->comp_pg = null;
$c3->rows  = [$row('M', 'Bộ', 12, 150000, 1, 1)];
$c3->units = [$unit('M', 'Bộ', 1, 1)];
$g3 = (new TGS_HTsoft_Invoice($c3))->priceByKho('KHO01', ['M']);
$check('Không có bảng giá công ty: hàng chính lấy giá kho 150.000', $g3['M'] ?? null, ['Bộ' => 150000.0]);

echo $failed ? "\nCÓ LỖI ({$failed})\n" : "\nTẤT CẢ PASS\n";
exit($failed ? 1 : 0);
