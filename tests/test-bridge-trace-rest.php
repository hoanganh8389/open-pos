<?php
/** Run from a disposable WordPress installation. The fixture handlers do not write data. */
if (PHP_SAPI !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$root = __DIR__;
while ($root !== dirname($root) && !is_file($root . '/wp-load.php')) $root = dirname($root);
if (!is_file($root . '/wp-load.php')) {
    fwrite(STDERR, "Run from a disposable WordPress installation.\n");
    exit(1);
}
ob_start();
require $root . '/wp-load.php';
ob_clean();

$server = rest_get_server();
$server->register_route('tgs-pos/v1', '/tgs-pos/v1/trace-fixture', [[
    'methods' => 'GET',
    'permission_callback' => '__return_true',
    'callback' => static function (WP_REST_Request $request) {
        return TGS_POS_Ajax_Bridge::to_rest(
            TGS_POS_Ajax_Bridge::call('tgs_pos_trace_fixture', ['fail' => $request['fail'] ?? ''], ''),
            'trace_fixture_failed'
        );
    },
]]);
add_action('wp_ajax_tgs_pos_trace_fixture', static function () {
    if ($_POST['fail'] === '1') wp_send_json_error(['message' => 'Fixture failure'], 409);
    wp_send_json_success(['ok' => true]);
});

function verify_trace($label, $ok) {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
}

function trace_fixture($server, $id, $fail = false, $route = '/tgs-pos/v1/trace-fixture') {
    $request = new WP_REST_Request('GET', $route);
    if ($id !== null) $request->set_header('X-Request-Id', $id);
    if ($fail) $request->set_query_params(['fail' => '1']);
    $response = rest_do_request($request);
    return apply_filters('rest_post_dispatch', $response, $server, $request);
}

function trace_header($response) {
    return array_change_key_case($response->get_headers())['x-request-id'] ?? null;
}

$id = 'checkout.wp:POS-27_1';
$success = trace_fixture($server, $id);
verify_trace('success keeps ID and response body', trace_header($success) === $id && $success->get_data() === ['ok' => true]);
$error = trace_fixture($server, $id, true);
verify_trace('bridge error keeps ID, status and error code', trace_header($error) === $id && $error->get_status() === 409 && $error->get_data()['code'] === 'trace_fixture_failed');
verify_trace('duplicate header values omitted', trace_header(trace_fixture($server, ['first', 'second'])) === null);
verify_trace('invalid characters omitted', trace_header(trace_fixture($server, 'trace invalid')) === null);
verify_trace('overlong ID omitted', trace_header(trace_fixture($server, str_repeat('a', 97))) === null);
verify_trace('missing ID omitted', trace_header(trace_fixture($server, null)) === null);
verify_trace('other namespaces untouched', trace_header(trace_fixture($server, $id, false, '/wp/v2/not-found')) === null);
$request = new WP_REST_Request('GET', '/tgs-pos/v1/trace-fixture');
$request->set_header('X-Request-Id', $id);
$existing = new WP_REST_Response([], 200, ['x-request-id' => 'upstream-id']);
verify_trace('existing response ID preserved', trace_header(apply_filters('rest_post_dispatch', $existing, $server, $request)) === 'upstream-id');
echo "8 PASS, 0 FAIL\n";
ob_end_flush();
