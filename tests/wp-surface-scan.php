<?php
/**
 * Static inventory of the plugin's PHP surface for the conformance gates (react/scripts/gates).
 * Reads files with token_get_all only: nothing is executed or loaded.
 *
 *   php -n tests/wp-surface-scan.php <plugin-root> <file> [<file> ...]
 *   php -n tests/wp-surface-scan.php <plugin-root> @list.txt
 *
 * Prints JSON: for each file the direct-access guard, include edges, WordPress registrations
 * (hooks, shortcodes, cron, menus, REST, activation) and, per function, the functions it calls.
 */
if (PHP_SAPI !== 'cli') {
    exit;
}

$root = rtrim(str_replace('\\', '/', (string) ($argv[1] ?? '')), '/');
$files = array_slice($argv, 2);
if ($root === '' || !$files) {
    fwrite(STDERR, "Usage: php tests/wp-surface-scan.php <plugin-root> <file>...\n");
    exit(2);
}
if (!function_exists('token_get_all')) {
    fwrite(STDERR, "tokenizer extension missing\n");
    exit(3);
}
if (count($files) === 1 && $files[0][0] === '@') {
    $files = array_values(array_filter(array_map('trim', file(substr($files[0], 1)))));
}

const TRACKED_CALLS = [
    'add_action', 'add_filter', 'add_shortcode', 'register_activation_hook', 'register_deactivation_hook',
    'register_uninstall_hook', 'wp_schedule_event', 'wp_schedule_single_event', 'add_menu_page', 'add_submenu_page',
    'add_options_page', 'add_management_page', 'add_dashboard_page', 'add_users_page', 'register_rest_route',
    'add_rewrite_rule', 'register_post_type', 'register_taxonomy', 'add_role', 'add_cap',
];

function tgs_tokens($code)
{
    $out = [];
    foreach (token_get_all($code) as $t) {
        if (is_array($t)) {
            if (in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) continue;
            $out[] = [$t[0], $t[1], $t[2]];
        } else {
            $out[] = [$t, $t, null];
        }
    }
    $line = 1;
    foreach ($out as &$t) {
        if ($t[2] === null) $t[2] = $line; else $line = $t[2];
    }
    return $out;
}

function tgs_text(array $tokens)
{
    $s = '';
    foreach ($tokens as $t) $s .= ($s !== '' && preg_match('/\w$/', $s) && preg_match('/^\w/', $t[1]) ? ' ' : '') . $t[1];
    return $s;
}

/** Index of the token that closes the bracket opened at $i. */
function tgs_close(array $tk, $i)
{
    $depth = 0;
    for ($n = count($tk); $i < $n; $i++) {
        $v = $tk[$i][1];
        if ($v === '(' || $v === '[' || $v === '{' || $tk[$i][0] === T_CURLY_OPEN || $tk[$i][0] === T_DOLLAR_OPEN_CURLY_BRACES) $depth++;
        elseif ($v === ')' || $v === ']' || $v === '}') {
            $depth--;
            if ($depth === 0) return $i;
        }
    }
    return $n - 1;
}

/** End of the statement starting at $i (the ';' or the closing brace of a block statement). */
function tgs_statement_end(array $tk, $i)
{
    $n = count($tk);
    for ($j = $i; $j < $n; $j++) {
        $v = $tk[$j][1];
        if ($v === ';') return $j;
        if ($v === '(' || $v === '[') { $j = tgs_close($tk, $j); continue; }
        if ($v === '{') {
            $j = tgs_close($tk, $j);
            // if / elseif / else chains continue after the block
            $next = $tk[$j + 1][0] ?? null;
            if ($next === T_ELSE || $next === T_ELSEIF) continue;
            return $j;
        }
    }
    return $n - 1;
}

function tgs_literal($tok)
{
    if ($tok[0] !== T_CONSTANT_ENCAPSED_STRING) return null;
    return stripcslashes(substr($tok[1], 1, -1));
}

function tgs_args(array $tk, $open)
{
    $close = tgs_close($tk, $open);
    $args = [];
    $cur = [];
    for ($j = $open + 1; $j < $close; $j++) {
        $v = $tk[$j][1];
        if ($v === '(' || $v === '[' || $v === '{') {
            $end = tgs_close($tk, $j);
            for (; $j <= $end; $j++) $cur[] = $tk[$j];
            $j--;
            continue;
        }
        if ($v === ',') { $args[] = $cur; $cur = []; continue; }
        $cur[] = $tk[$j];
    }
    if ($cur) $args[] = $cur;
    return [array_map(function ($a) {
        return ['text' => tgs_text($a), 'literal' => count($a) === 1 ? tgs_literal($a[0]) : null];
    }, $args), $close];
}

function tgs_normalize($path)
{
    $parts = [];
    foreach (explode('/', str_replace('\\', '/', $path)) as $p) {
        if ($p === '' || $p === '.') continue;
        if ($p === '..') array_pop($parts); else $parts[] = $p;
    }
    return implode('/', $parts);
}

/** Resolve an include expression to a plugin-relative path, 'wp-core', or null. */
function tgs_resolve(array $expr, $dir, array $tk, $before, $depth = 0)
{
    $s = '';
    $n = count($expr);
    for ($i = 0; $i < $n; $i++) {
        $t = $expr[$i];
        $v = $t[1];
        if ($v === '(' || $v === ')' || $v === '.') continue;
        if ($t[0] === T_CONSTANT_ENCAPSED_STRING) { $s .= tgs_literal($t); continue; }
        if ($t[0] === T_DIR) { $s .= '/' . $dir; continue; }
        if ($t[0] === T_STRING && in_array($v, ['TMDPOS_PLUGIN_PATH', 'TGS_POS_PLUGIN_DIR', 'TGS_POS_PATH'], true)) { $s .= '/'; continue; }
        if ($t[0] === T_STRING && $v === 'ABSPATH') return 'wp-core';
        if ($t[0] === T_STRING && $v === 'WP_PLUGIN_DIR') { $s .= '/@plugins'; continue; }
        if ($t[0] === T_STRING && in_array($v, ['dirname', 'plugin_dir_path'], true) && ($expr[$i + 1][1] ?? '') === '(') {
            $close = tgs_close($expr, $i + 1);
            $inner = array_slice($expr, $i + 2, $close - $i - 2);
            $levels = 1;
            $base = null;
            foreach ($inner as $x) {
                if ($x[0] === T_DIR) $base = $v === 'dirname' ? $dir : $dir . '/';
                if ($x[0] === T_FILE) $base = $dir . '/';
                if ($x[0] === T_LNUMBER) $levels = (int) $x[1];
            }
            if ($base === null) return null;
            if ($v === 'dirname') {
                $b = $dir;
                if ($inner[0][0] === T_FILE) $levels--;
                for ($k = 0; $k < $levels; $k++) $b = dirname($b) === '.' ? '' : dirname($b);
                $s .= '/' . $b;
            } else {
                $s .= '/' . $dir . '/';
            }
            $i = $close;
            continue;
        }
        if ($t[0] === T_VARIABLE && $depth < 3) {
            // last simple assignment "$var = <expr>;" before the include
            for ($k = $before - 1; $k >= 0; $k--) {
                if ($tk[$k][0] === T_VARIABLE && $tk[$k][1] === $v && ($tk[$k + 1][1] ?? '') === '=') {
                    $end = tgs_statement_end($tk, $k);
                    $r = tgs_resolve(array_slice($tk, $k + 2, $end - $k - 2), $dir, $tk, $k, $depth + 1);
                    if ($r === null || $r === 'wp-core' || strpos($r, 'external:') === 0) return $r;
                    $s .= $r;
                    continue 2;
                }
            }
            return null;
        }
        return null;
    }
    if ($s === '') return null;
    if ($depth > 0) return $s;
    $path = tgs_normalize($s);
    if (strpos($path, '@plugins/tgs_pos/') === 0) return substr($path, strlen('@plugins/tgs_pos/'));
    if (strpos($path, '@plugins/') === 0) return 'external:' . substr($path, strlen('@plugins/'));
    return $path;
}

function tgs_guard(array $tk)
{
    $n = count($tk);
    $i = 0;
    $hasCode = false;
    while ($i < $n) {
        $t = $tk[$i];
        if (in_array($t[0], [T_OPEN_TAG, T_CLOSE_TAG, T_INLINE_HTML], true) || $t[1] === ';') {
            if ($t[0] === T_INLINE_HTML && trim($t[1]) !== '' && !preg_match('/^<!--.*-->$/s', trim($t[1]))) return ['state' => 'unguarded', 'line' => $t[2]];
            $i++;
            continue;
        }
        if (in_array($t[0], [T_DECLARE, T_NAMESPACE, T_USE], true)) { $i = tgs_statement_end($tk, $i) + 1; continue; }
        $end = tgs_statement_end($tk, $i);
        $stmt = array_slice($tk, $i, $end - $i + 1);
        $text = tgs_text($stmt);
        $declaration = in_array($t[0], [T_CLASS, T_INTERFACE, T_TRAIT, T_FINAL, T_ABSTRACT, T_FUNCTION], true)
            || (defined('T_ENUM') && $t[0] === T_ENUM) || (defined('T_READONLY') && $t[0] === T_READONLY);
        if (!$hasCode && preg_match("/defined\(['\"](ABSPATH|WPINC|WP_UNINSTALL_PLUGIN)['\"]\)/", $text) && preg_match('/\b(exit|die|return)\b/', $text)) {
            return ['state' => 'guarded', 'line' => $t[2]];
        }
        if (!$hasCode && preg_match('/PHP_SAPI|php_sapi_name\(\)/', $text) && preg_match('/\b(exit|die|return)\b/', $text)) {
            return ['state' => 'guarded', 'line' => $t[2]];
        }
        if ($declaration) { $i = $end + 1; $hasCode = true; continue; }
        return ['state' => 'unguarded', 'line' => $t[2]];
    }
    return ['state' => $hasCode ? 'declarations-only' : 'no-code', 'line' => 0];
}

$result = [];
foreach ($files as $rel) {
    $rel = str_replace('\\', '/', $rel);
    $code = @file_get_contents($root . '/' . $rel);
    if ($code === false) { $result[$rel] = ['error' => 'unreadable']; continue; }
    $tk = tgs_tokens($code);
    $dir = dirname($rel) === '.' ? '' : dirname($rel);
    $entry = ['guard' => tgs_guard($tk), 'includes' => [], 'calls' => [], 'functions' => []];
    $n = count($tk);
    $class = null;
    $classDepth = -1;
    $fn = null;
    $fnDepth = -1;
    $depth = 0;
    $pendingClass = false;
    $pendingFn = null;
    for ($i = 0; $i < $n; $i++) {
        $t = $tk[$i];
        $v = $t[1];
        if ($t[0] === T_CLASS || $t[0] === T_TRAIT || $t[0] === T_INTERFACE) {
            $prev = $tk[$i - 1][0] ?? null;
            if ($prev !== T_DOUBLE_COLON && $prev !== T_NEW && ($tk[$i + 1][0] ?? null) === T_STRING) { $class = $tk[$i + 1][1]; $pendingClass = true; }
        }
        if ($t[0] === T_FUNCTION && ($tk[$i + 1][0] ?? null) === T_STRING) {
            $pendingFn = ($class ? $class . '::' : '') . $tk[$i + 1][1];
            $entry['functions'][$pendingFn] = ['line' => $t[2], 'calls' => []];
        }
        if ($v === '{' || $t[0] === T_CURLY_OPEN || $t[0] === T_DOLLAR_OPEN_CURLY_BRACES) {
            $depth++;
            if ($pendingClass) { $classDepth = $depth; $pendingClass = false; }
            if ($pendingFn !== null) { $fn = $pendingFn; $fnDepth = $depth; $pendingFn = null; }
            continue;
        }
        if ($v === ';' && $pendingFn !== null) { $pendingFn = null; continue; }
        if ($v === '}') {
            if ($depth === $fnDepth) { $fn = null; $fnDepth = -1; }
            if ($depth === $classDepth) { $class = null; $classDepth = -1; }
            $depth--;
            continue;
        }
        if (in_array($t[0], [T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE], true)) {
            $end = $i + 1;
            for ($pd = 0; $end < $n; $end++) {
                $x = $tk[$end][1];
                if ($x === '(') $pd++;
                if ($x === ')') { if ($pd === 0) break; $pd--; }
                if (($x === ';' || $x === ',') && $pd === 0) break;
                if ($tk[$end][0] === T_CLOSE_TAG) break;
            }
            $expr = array_slice($tk, $i + 1, $end - $i - 1);
            $entry['includes'][] = ['line' => $t[2], 'kind' => strtolower($v), 'expr' => tgs_text($expr), 'resolved' => tgs_resolve($expr, $dir, $tk, $i), 'in' => $fn];
            continue;
        }
        if ($t[0] === T_STRING && ($tk[$i + 1][1] ?? '') === '(') {
            $prev = $tk[$i - 1][0] ?? null;
            if ($prev === T_FUNCTION || $prev === T_NEW || $prev === T_OBJECT_OPERATOR || (defined('T_NULLSAFE_OBJECT_OPERATOR') && $prev === T_NULLSAFE_OBJECT_OPERATOR)) continue;
            if ($prev === T_DOUBLE_COLON) {
                $owner = $tk[$i - 2][1] ?? '';
                if ($fn !== null) $entry['functions'][$fn]['calls'][] = $owner . '::' . $v;
                continue;
            }
            $name = strtolower(ltrim($v, '\\'));
            if ($fn !== null) $entry['functions'][$fn]['calls'][] = $name;
            if (in_array($name, TRACKED_CALLS, true)) {
                [$args] = tgs_args($tk, $i + 1);
                $entry['calls'][] = ['fn' => $name, 'line' => $t[2], 'args' => $args, 'class' => $class, 'in' => $fn];
            }
        }
        if ($t[0] === T_VARIABLE && $v === '$this' && ($tk[$i + 1][0] ?? null) === T_OBJECT_OPERATOR && ($tk[$i + 3][1] ?? '') === '(' && $fn !== null) {
            $entry['functions'][$fn]['calls'][] = 'self::' . $tk[$i + 2][1];
        }
    }
    foreach ($entry['functions'] as &$f) $f['calls'] = array_values(array_unique($f['calls']));
    unset($f);
    $result[$rel] = $entry;
}
echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
