<?php
/*
 * Chạy CHÍNH engine điểm PHP (tgs_loyalty_points: class-loyalty-db.php + class-loyalty-engine.php, nạp nguyên file)
 * trên dữ liệu mẫu của gen-cases.mjs. Chỉ giả $wpdb và vài hàm WP.
 *   php -d extension=mbstring run-php.php > php-results.json
 */
define('ABSPATH', __DIR__ . '/');
$GLOBALS['__d'] = json_decode(file_get_contents(__DIR__ . '/cases.json'), true);
$GLOBALS['__c'] = null;
$plugins = realpath(__DIR__ . '/../../..');

const CUSTOMER_PERSON_ID = 555;
const CUSTOMER_WP_USER = 777;

class WP_Error { public $m; function __construct($c, $m) { $this->m = $m; } function get_error_message() { return $this->m; } }
function is_wp_error($x) { return $x instanceof WP_Error; }
function sanitize_key($k) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $k)); }
function sanitize_text_field($s) { return trim(preg_replace('/[\r\n\t ]+/', ' ', strip_tags((string) $s))); }
function sanitize_hex_color($c) { return preg_match('|^#([A-Fa-f0-9]{3}){1,2}$|', (string) $c) ? $c : ''; }
function wp_parse_args($a, $d = []) { return array_merge($d, is_array($a) ? $a : []); }
function get_current_blog_id() { return intval($GLOBALS['__c']['storeId'] ?? 1); }
function current_time($t) { return $t === 'timestamp' ? $GLOBALS['__d']['nowWall'] : gmdate('Y-m-d H:i:s', $GLOBALS['__d']['nowWall']); }
function get_the_title($id) { return ''; }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function get_userdata($id) { return (object) ['display_name' => 'Khách', 'user_email' => '']; }
function get_user_meta($uid, $key, $single = true) { return $key === 'loyalty_tier' ? (string) ($GLOBALS['__c']['tierKey'] ?? '') : ''; }
function get_option($name, $default = false) {
    if ($name === 'tgs_loyalty_tiers') {
        $out = [];
        foreach ($GLOBALS['__d']['tiers'] as $t) $out[$t['key']] = ['name' => $t['name'], 'min_points' => $t['minPoints'], 'color' => $t['color'], 'multiplier' => $t['multiplier']];
        return $out;
    }
    if ($name === 'tgs_loyalty_settings') {
        return ['enable_tier_multiplier' => !empty($GLOBALS['__c']['enableTierMultiplier']) ? 1 : 0, 'min_redeem_points' => 0];
    }
    return $default;
}

class FakeWpdb
{
    public $prefix = 'wp_2_';
    public $base_prefix = 'wp_';
    public function prepare($q, ...$args)
    {
        if (count($args) === 1 && is_array($args[0])) $args = $args[0];
        $i = 0;
        return preg_replace_callback('/%[sdf]/', function ($m) use (&$i, $args) {
            $v = $args[$i++] ?? '';
            return $m[0] === '%d' ? (string) intval($v) : ($m[0] === '%f' ? (string) floatval($v) : "'" . addslashes((string) $v) . "'");
        }, $q);
    }
    public function get_var($q)
    {
        if (stripos($q, 'SHOW TABLES') !== false) return strpos($q, 'local_ledger_person') !== false ? 'wp_2_local_ledger_person' : null;
        if (strpos($q, 'user_wp_id') !== false) return CUSTOMER_WP_USER;
        if (strpos($q, 'wp_wallet') !== false) return 1;
        return null;
    }
    public function get_row($q)
    {
        if (strpos($q, 'wp_wallet') !== false) return (object) ['id' => 1, 'user_id' => CUSTOMER_WP_USER, 'balance' => $GLOBALS['__c']['points'], 'total_earned' => 0];
        return null;
    }
    public function get_results($q, $o = null)
    {
        if (strpos($q, 'global_loyalty_policy') === false) return [];
        $auto = strpos($q, 'auto_apply = 1') !== false;
        $types = preg_match('/loyalty_policy_type IN \(([^)]*)\)/', $q, $m) ? array_map('intval', explode(',', $m[1])) : [];
        $now = time();
        $rows = [];
        foreach ($GLOBALS['__d']['policies'] as $p) {
            if (!empty($p['isDeleted']) || intval($p['status']) !== 1) continue;
            if (!($p['startDate'] == 0 || $p['startDate'] <= $now) || !($p['endDate'] == 0 || $p['endDate'] >= $now)) continue;
            if ($auto && empty($p['autoApply'])) continue;
            if ($types && !in_array(intval($p['type']), $types, true)) continue;
            $rows[] = (object) [
                'loyalty_policy_id' => $p['id'], 'loyalty_policy_code' => $p['code'], 'loyalty_policy_title' => $p['title'],
                'loyalty_policy_type' => $p['type'], 'loyalty_policy_priority' => $p['priority'],
                'apply_to_blog_ids' => json_encode($p['applyToBlogIds']), 'loyalty_rules' => json_encode($p['rules']),
            ];
        }
        usort($rows, function ($a, $b) {
            return $a->loyalty_policy_priority !== $b->loyalty_policy_priority ? $a->loyalty_policy_priority <=> $b->loyalty_policy_priority : $b->loyalty_policy_id <=> $a->loyalty_policy_id;
        });
        return $rows;
    }
}
$GLOBALS['wpdb'] = new FakeWpdb();

require $plugins . '/tgs_loyalty_points/includes/class-loyalty-db.php';
require $plugins . '/tgs_loyalty_points/includes/class-loyalty-engine.php';

$out = [];
foreach ($GLOBALS['__d']['cases'] as $case) {
    $GLOBALS['__c'] = $case;
    $has = $case['tierKey'] !== null;
    $earn = TGS_Loyalty_Engine::calculate_earn_points([
        'store_id' => $case['storeId'],
        'order_total' => $case['orderTotal'],
        'wp_user_id' => $has ? CUSTOMER_WP_USER : 0,
        'cart_items' => $case['items'],
    ]);
    $row = ['id' => $case['id'], 'earn' => $earn];
    if ($has) {
        $r = TGS_Loyalty_Engine::get_rewards_for_customer(CUSTOMER_PERSON_ID, ['store_id' => $case['storeId'], 'order_total' => $case['orderTotal']]);
        $row['rewards'] = $r['available_rewards'];
        $row['tierKey'] = $r['customer']['tier_key'];
    }
    $out[] = $row;
}
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
