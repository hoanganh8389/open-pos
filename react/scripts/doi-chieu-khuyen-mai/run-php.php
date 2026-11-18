<?php
/*
 * Chạy CHÍNH engine khuyến mãi PHP (tgs_selling_policy/includes/class-selling-policy-engine.php) trên dữ liệu mẫu
 * của gen-cases.mjs. Không cần WordPress: chỉ giả phần đọc DB.
 * - Engine: nạp nguyên file.
 * - TGS_Selling_Policy_Price_Units: nạp nguyên file thật, CHỈ thay configs_for_skus (đọc bảng giá) bằng dữ liệu mẫu,
 *   để resolve_unit (luật chọn ĐVT) vẫn là code gốc.
 * - TGS_Selling_Policy_Global_Products, $wpdb, vài hàm WP: giả theo dữ liệu mẫu.
 *
 *   php -d extension=mbstring run-php.php > php-results.json
 */
define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A');

$GLOBALS['__data'] = json_decode(file_get_contents(__DIR__ . '/cases.json'), true);
$GLOBALS['__case'] = null;
$plugins = realpath(__DIR__ . '/../../..');

function sanitize_key($key) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $key)); }
function current_time($f) {
    $n = $GLOBALS['__data']['now'];
    if ($f === 'N') return (string) $n['weekday'];
    if ($f === 'H:i') return $n['time'];
    if ($f === 'mysql') return $n['date'] . ' ' . $n['time'] . ':00';
    return '';
}
function get_current_blog_id() { return intval($GLOBALS['__case']['storeId'] ?? 1); }
class WP_Error { public $code; public $message; function __construct($c, $m) { $this->code = $c; $this->message = $m; } }
function is_wp_error($x) { return $x instanceof WP_Error; }
function get_user_meta($uid, $key, $single = true) {
    foreach ($GLOBALS['__data']['customers'] as $c) {
        if (intval($c['id']) === intval($uid)) {
            if ($key === 'tgs_birthday') return $c['birthday'] ?? '';
            if ($key === 'loyalty_tier') return $c['memberLevel'] ?? '';
        }
    }
    return '';
}

/** Dòng wp_global_selling_policy từ chương trình mẫu. */
function policy_row(array $p) {
    return (object) [
        'selling_policy_id' => $p['id'],
        'selling_policy_title' => $p['title'],
        'selling_policy_code' => $p['code'],
        'selling_policy_type' => $p['type'],
        'selling_policy_priority' => $p['priority'],
        'selling_policy_status' => $p['status'],
        'is_deleted' => !empty($p['isDeleted']) ? 1 : 0,
        'auto_apply' => !empty($p['autoApply']) ? 1 : 0,
        'selling_policy_start_date' => $p['startDate'],
        'selling_policy_end_date' => $p['endDate'],
        'apply_to_blog_ids' => json_encode($p['applyToBlogIds']),
        'apply_to_batch_ids' => json_encode($p['applyToBatchIds']),
        'product_skus' => json_encode($p['productSkus']),
        'selling_rules' => json_encode($p['rules']),
        'selling_policy_meta' => json_encode($p['meta']),
    ];
}

function policy_live(array $p, $now) {
    return empty($p['isDeleted']) && intval($p['status']) === 1
        && ($p['startDate'] === null || $p['startDate'] <= $now)
        && ($p['endDate'] === null || $p['endDate'] >= $now);
}

class FakeWpdb
{
    public $prefix = 'wp_';
    public $base_prefix = 'wp_';

    public function prepare($q, ...$args)
    {
        if (count($args) === 1 && is_array($args[0])) $args = $args[0];
        $i = 0;
        return preg_replace_callback('/%[sdf]/', function ($m) use (&$i, $args) {
            $v = $args[$i++] ?? '';
            if ($m[0] === '%d') return (string) intval($v);
            if ($m[0] === '%f') return (string) floatval($v);
            return "'" . addslashes((string) $v) . "'";
        }, $q);
    }

    public function esc_like($s) { return addcslashes((string) $s, '_%\\'); }

    public function get_var($q)
    {
        if (stripos($q, 'SHOW TABLES') !== false && strpos($q, 'local_ledger_person') !== false) return 'wp_local_ledger_person';
        return null;
    }

    public function get_row($q)
    {
        if (strpos($q, 'local_ledger_person') !== false && preg_match('/local_ledger_person_id = (\d+)/', $q, $m)) {
            foreach ($GLOBALS['__data']['customers'] as $c) {
                if (intval($c['id']) === intval($m[1])) return (object) ['user_wp_id' => $c['id']];
            }
            return null;
        }
        if (strpos($q, 'wp_global_selling_policy') !== false && preg_match("/selling_policy_code = '([^']*)'/", $q, $m)) {
            foreach ($GLOBALS['__data']['policies'] as $p) {
                if ($p['code'] === stripslashes($m[1]) && policy_live($p, time())) return policy_row($p);
            }
            return null;
        }
        return null;
    }

    public function get_results($q, $output = null)
    {
        if (strpos($q, 'wp_global_selling_policy') !== false) {
            $exclude = [];
            if (preg_match('/selling_policy_type NOT IN \(([^)]*)\)/', $q, $m)) $exclude = array_map('intval', explode(',', $m[1]));
            $auto = strpos($q, 'auto_apply = 1') !== false;
            $rows = [];
            foreach ($GLOBALS['__data']['policies'] as $p) {
                if (!policy_live($p, time())) continue;
                if ($auto && empty($p['autoApply'])) continue;
                if (in_array(intval($p['type']), $exclude, true)) continue;
                $rows[] = policy_row($p);
            }
            return $rows;
        }
        if (strpos($q, 'global_product_lot_barcode') !== false && preg_match_all("/'([^']*)'/", $q, $m)) {
            $rows = [];
            foreach ($m[1] as $code) {
                if (isset($GLOBALS['__data']['lots'][$code])) {
                    $rows[] = (object) ['global_product_lot_barcode' => $code, 'batch_id' => $GLOBALS['__data']['lots'][$code]];
                }
            }
            return $rows;
        }
        return [];
    }

    public function get_col($q) { return []; }
}
$GLOBALS['wpdb'] = new FakeWpdb();

class TGS_Selling_Policy_Global_Products
{
    private static function find($pred)
    {
        foreach ($GLOBALS['__data']['products'] as $p) if ($pred($p)) return $p;
        return null;
    }
    public static function to_policy_row($p, $blog_id = null)
    {
        return (object) [
            'local_product_name_id' => $p['id'],
            'local_product_sku' => $p['sku'],
            'local_product_name' => $p['name'],
            'local_product_is_tracking' => $p['isTracking'] ? 1 : 0,
            'local_product_parent_sku' => $p['parentSku'],
        ];
    }
    public static function query_products(array $args = [])
    {
        $ids = array_map('intval', $args['ids'] ?? []);
        $items = [];
        foreach ($GLOBALS['__data']['products'] as $p) if (in_array(intval($p['id']), $ids, true)) $items[] = $p;
        return ['items' => $items];
    }
    public static function get_product_by_sku($sku, $blog_id = null)
    {
        $p = self::find(function ($x) use ($sku) { return $x['sku'] === $sku; });
        return $p ? self::to_policy_row($p) : null;
    }
    public static function get_stock_by_product_id($id, $blog_id = null)
    {
        $p = self::find(function ($x) use ($id) { return intval($x['id']) === intval($id); });
        return $p ? intval($p['stockQty']) : 0;
    }
}

function __fixture_configs(array $skus)
{
    $out = [];
    foreach ($skus as $sku) {
        $sku = trim((string) $sku);
        $rows = $GLOBALS['__data']['units'][$sku] ?? null;
        if ($rows === null) continue;
        $out[$sku] = array_map(function ($c) {
            return ['unit' => $c['unit'], 'ratio' => floatval($c['ratio']), 'is_default' => (bool) $c['isDefault'], 'unit_price' => $c['unitPrice'], 'has_price' => (bool) $c['hasPrice']];
        }, $rows);
    }
    return $out;
}

// Lớp ĐVT thật, thay riêng configs_for_skus.
$src = file_get_contents($plugins . '/tgs_selling_policy/includes/class-selling-policy-price-units.php');
$start = strpos($src, 'public static function configs_for_skus');
$open = strpos($src, '{', $start);
$depth = 0;
for ($i = $open; $i < strlen($src); $i++) {
    if ($src[$i] === '{') $depth++;
    if ($src[$i] === '}' && --$depth === 0) break;
}
$src = substr($src, 0, $start)
    . 'public static function configs_for_skus(array $skus, $blog_id = null): array { return __fixture_configs($skus); }'
    . substr($src, $i + 1);
eval('?>' . $src);

require $plugins . '/tgs_selling_policy/includes/class-selling-policy-engine.php';

function php_item(array $it)
{
    $row = [
        'cartKey' => $it['key'],
        'tgsProductId' => $it['productId'],
        'sku' => $it['sku'],
        'name' => $it['name'],
        'price' => $it['price'],
        'unit_quantity' => $it['saleQty'],
        'qty' => !empty($it['lotBarcodes']) ? count($it['lotBarcodes']) : $it['saleQty'] * $it['unitRatio'],
        'unit_ratio' => $it['unitRatio'],
        'unit_name' => $it['unitName'],
    ];
    if (!empty($it['lotBarcodes'])) {
        $row['lotBarcodes'] = $it['lotBarcodes'];
        $row['lotDetails'] = array_map(function ($d) { return ['barcode' => $d['barcode'], 'exp_date' => $d['expDate'] ?? '']; }, $it['lotDetails'] ?? []);
    }
    if (isset($it['hsd'])) $row['hsd'] = $it['hsd'];
    if (!empty($it['isGiftShadow'])) $row['promotionGiftShadow'] = true;
    return $row;
}

$out = [];
foreach ($GLOBALS['__data']['cases'] as $case) {
    $GLOBALS['__case'] = $case;
    $context = [
        'store_id' => $case['storeId'],
        'cart_total' => $case['cartTotal'],
        'customer_id' => $case['customer']['id'] ?? 0,
        'order_type' => $case['orderType'],
        'cart_items' => array_map('php_item', $case['items']),
    ];
    $row = ['id' => $case['id'], 'promotions' => TGS_Selling_Policy_Engine::get_applicable_promotions($context)];
    if (!empty($case['coupon'])) {
        $r = TGS_Selling_Policy_Engine::apply_coupon($case['coupon'], $context);
        $row['coupon'] = is_wp_error($r) ? ['error' => $r->message] : $r;
    }
    $out[] = $row;
}
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
