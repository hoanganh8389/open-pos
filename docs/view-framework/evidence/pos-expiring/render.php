<?php
// Render templates/front/pos-expiring.php with WordPress stubs (characterization only, no WP).
$plugin = rtrim($argv[1], '/\\') . '/';
define('ABSPATH', __DIR__);
define('TMDPOS_PLUGIN_PATH', $plugin);
define('TMDPOS_PLUGIN_URL', 'http://legacy.test/plugin/');
function is_user_logged_in() { return true; }
function wp_redirect($u) { echo "REDIRECT $u"; }
function home_url($p = '') { return 'http://legacy.test/' . ltrim($p, '/'); }
function admin_url($p = '') { return 'http://legacy.test/wp-admin/' . $p; }
function wp_create_nonce($a) { return 'nonce-' . $a; }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function esc_url($s) { return (string) $s; }
function esc_js($s) { return addslashes((string) $s); }
function wp_json_encode($v) { return json_encode($v); }
function language_attributes() { echo 'lang="vi"'; }
function bloginfo($k) { echo $k === 'charset' ? 'UTF-8' : 'Shop'; }
function wp_enqueue_style() {}
function wp_enqueue_script() {}
function wp_head() { echo '<script src="http://legacy.test/wp-includes/js/jquery/jquery.min.js"></script>' . "\n"; }
function wp_footer() {}
function get_current_blog_id() { return 2; }
function get_option($k, $d = false) { return $d; }
function apply_filters($h, $v) { return $v; }
function sanitize_hex_color($c) { return $c; }
function wp_get_current_user() { return (object) ['display_name' => 'Thu ngân', 'user_login' => 'thungan']; }
require $plugin . 'templates/front/pos-expiring.php';
