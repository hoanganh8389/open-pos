// Canary tests: every gate must pass on a clean fixture and fail on a planted violation.
// Run: node --test scripts/gates/gates.test.mjs   (PHP from PHP_BIN or PATH)
import assert from 'node:assert/strict'
import { spawnSync } from 'node:child_process'
import { mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { dirname, join } from 'node:path'
import { after, describe, test } from 'node:test'
import { fileURLToPath } from 'node:url'
import { deflateRawSync } from 'node:zlib'
import { applyBaseline, createContext, PLUGIN_ROOT } from './lib.mjs'
import { gate4, gate7, rule6Php, rule7 } from './php-gates.mjs'
import { gate1, gate11, gate5, readZip, rule11, scanSecrets } from './repo-gates.mjs'
import { runGates } from './run-gates.mjs'
import { gate2, rule1, rule10, rule2, rule3, rule4, rule5, rule8, rule9 } from './ts-gates.mjs'

const php = process.env.PHP_BIN ?? 'php'
const roots = []
after(() => roots.forEach(r => rmSync(r, { recursive: true, force: true })))

function fixture(files, extra = {}) {
  const root = mkdtempSync(join(tmpdir(), 'gate-canary-'))
  roots.push(root)
  for (const [rel, text] of Object.entries(files)) {
    mkdirSync(dirname(join(root, rel)), { recursive: true })
    writeFileSync(join(root, rel), text)
  }
  return createContext(root, { files: Object.keys(files), php, ...extra })
}
const keys = res => res.findings.map(f => f.key)
const has = (res, prefix) => res.findings.some(f => f.key.startsWith(prefix))

const PKG = JSON.stringify({ dependencies: { react: '1', 'radix-ui': '1' } })

describe('RULE-1 canonical business rules', () => {
  test('clean module passes, redefinition and inline VAT fail', () => {
    const clean = rule1.run(fixture({ 'react/src/features/cart/a.ts': "import { toVnd } from '@tgs/pos-core'\nexport const x = toVnd(1)\n" }))
    assert.deepEqual(keys(clean).filter(k => !k.startsWith('dual-no-parity:')), [])
    const bad = rule1.run(fixture({ 'react/src/features/cart/a.ts': 'export function toVnd(v: number) { return Math.round(v) }\nexport const net = (g: number, rate: number) => g / (1 + rate / 100)\n' }))
    assert.ok(has(bad, 'duplicate:VND rounding'))
    assert.ok(has(bad, 'inline-vat:'))
    assert.ok(has(bad, 'math-round:'))
  })
})

describe('RULE-2 canonical API client', () => {
  test('fetch inside the canonical client passes, elsewhere fails', () => {
    assert.equal(rule2.run(fixture({ 'react/src/api/client.ts': 'export const f = () => fetch("/x")\n' })).findings.length, 0)
    const bad = rule2.run(fixture({ 'react/src/features/a/b.ts': 'export const f = () => fetch("/x")\nexport const g = () => new XMLHttpRequest()\n' }))
    assert.equal(bad.findings[0].count, 2)
    assert.ok(has(bad, 'bypass:react/src/features/a/b.ts'))
  })
})

describe('RULE-3 shared components', () => {
  test('local confirm() is fine; window.confirm, raw table and a second Button fail', () => {
    assert.equal(rule3.run(fixture({ 'react/src/features/a/A.tsx': 'function confirm() {}\nexport const A = () => { confirm(); return null }\n' })).findings.length, 0)
    const bad = rule3.run(fixture({ 'react/src/features/a/A.tsx': 'export function Button() { window.confirm("x"); return <table /> }\n' }))
    assert.ok(has(bad, 'native-dialog:'))
    assert.ok(has(bad, 'raw-table:'))
    assert.ok(has(bad, 'primitive:'))
  })
})

describe('RULE-4 private imports', () => {
  test('public imports pass; mocks, deep package paths and foreign legacy internals fail', () => {
    assert.equal(rule4.run(fixture({ 'react/src/features/a/x.ts': "import { toVnd } from '@tgs/pos-core'\nimport { q } from '@/shared/ui/q'\nexport const y = [toVnd, q]\n" })).findings.length, 0)
    const bad = rule4.run(fixture({ 'react/src/features/a/x.ts': "import { db } from '@/mocks/db'\nimport z from 'zod/lib/internal'\nimport { t } from '@/features/b/legacy/tabs'\nexport const y = [db, z, t]\n" }))
    assert.ok(has(bad, 'non-production:'))
    assert.ok(has(bad, 'deep-package:'))
    assert.ok(has(bad, 'cross-feature-legacy:'))
  })

  // [2026-12-23] RULE-4-F1: import mock duyệt kiểu clean-dist chỉ có hiệu lực khi bản dựng cho vỏ WP không còn MSW.
  const CFG = JSON.stringify({ approvedPrivateImports: { 'react/src/main.tsx|@/mocks/browser': { requires: 'clean-dist', reason: 'mock only' } } })
  const MAIN = "if (import.meta.env.VITE_API_MODE !== 'hybrid') { await import('@/mocks/browser') }\nexport {}\n"
  test('clean-dist approval holds while react/dist has no MSW', () => {
    const ok = rule4.run(fixture({ 'react/scripts/gates/config.json': CFG, 'react/src/main.tsx': MAIN, 'react/dist/assets/index-a.js': 'fetch("/api/v1/m/pos/customers/check")', 'react/dist/index.html': '<div id="root"></div>' }))
    assert.deepEqual(keys(ok), [])
    assert.equal(ok.stats.mockLeaksInBuild, 0)
  })
  test('MSW code or mockServiceWorker.js in react/dist voids the approval and fails', () => {
    const code = rule4.run(fixture({ 'react/scripts/gates/config.json': CFG, 'react/src/main.tsx': MAIN, 'react/dist/assets/browser-a.js': 'const w=setupWorker(...h);w.start({serviceWorker:{url:"/pos/mockServiceWorker.js"}})' }))
    assert.ok(has(code, 'mock-in-dist:dist:react/dist/assets/browser-a.js'))
    assert.ok(has(code, 'non-production:react/src/main.tsx|@/mocks/browser'))
    const worker = rule4.run(fixture({ 'react/scripts/gates/config.json': CFG, 'react/src/main.tsx': MAIN, 'react/dist/mockServiceWorker.js': '/* Mock Service Worker */' }))
    assert.ok(has(worker, 'mock-in-dist:dist:react/dist/mockServiceWorker.js'))
    assert.ok(has(worker, 'non-production:react/src/main.tsx|@/mocks/browser'))
  })
})

describe('RULE-5 UI frameworks', () => {
  test('one library per category passes, two component libraries fail', () => {
    assert.equal(rule5.run(fixture({ 'react/package.json': PKG })).findings.length, 0)
    const bad = rule5.run(fixture({ 'react/package.json': JSON.stringify({ dependencies: { react: '1', 'radix-ui': '1', '@mui/material': '1' } }), 'assets/js/alpine.min.js': '' }))
    assert.ok(has(bad, 'duplicate-category:component library'))
    assert.ok(has(bad, 'legacy-framework:Alpine.js'))
  })
})

describe('RULE-6 circular dependencies', () => {
  test('PHP include cycle is detected', () => {
    const ctx = fixture({ 'bizgpt-pos.php': "<?php\ndefined('ABSPATH') || exit;\nrequire_once __DIR__ . '/includes/a.php';\n", 'includes/a.php': "<?php\ndefined('ABSPATH') || exit;\nrequire_once TMDPOS_PLUGIN_PATH . 'includes/b.php';\n", 'includes/b.php': "<?php\ndefined('ABSPATH') || exit;\nrequire_once __DIR__ . '/a.php';\n" })
    const res = rule6Php.run(ctx)
    assert.equal(res.stats.phpCycles, 1)
    assert.match(res.findings[0].message, /includes\/a\.php -> includes\/b\.php -> includes\/a\.php/)
  })
  test('TS graph of src + packages flags a cycle through dynamic import and opaque import()', () => {
    const res = rule6Php.run(fixture({
      'react/src/a.ts': "import { b } from './b'\nexport const a = () => b\n",
      'react/src/b.ts': "export const b = () => import('@/a')\nexport const c = (m: string) => import(m)\n",
      'react/packages/pos-core/src/index.ts': "export const ok = 1\n",
    }))
    assert.equal(res.stats.tsCycles, 1)
    assert.equal(res.stats.dynamicImports, 2)
    assert.ok(has(res, 'opaque-dynamic-import:react/src/b.ts'))
    const clean = rule6Php.run(fixture({ 'react/src/a.ts': "import { ok } from '@tgs/pos-core'\nexport const a = () => import('./b').then(() => ok)\n", 'react/src/b.ts': 'export const b = 1\n', 'react/packages/pos-core/src/index.ts': 'export const ok = 1\n' }))
    assert.deepEqual(keys(clean), [])
  })
  test('check-architecture.mjs fails on a cycle that goes through a dynamic import', () => {
    const ctx = fixture({
      'tsconfig.json': JSON.stringify({ compilerOptions: { module: 'ESNext', moduleResolution: 'bundler', paths: { '@/*': ['./src/*'] } }, include: ['src'] }),
      'src/a.ts': "import { b } from './b'\nexport const a = () => b\n",
      'src/b.ts': "export const b = () => import('./a')\n",
      'openapi/pos.yaml': 'paths:\n  /x:\n    get: {}\n',
      'scripts/api-routes.txt': 'GET /x\n',
    })
    const script = fileURLToPath(new URL('../check-architecture.mjs', import.meta.url))
    const run = spawnSync(process.execPath, [script], { cwd: ctx.root, encoding: 'utf8' })
    assert.notEqual(run.status, 0)
    assert.match(run.stdout + run.stderr, /1 cycle paths|Circular module dependency/)
  })
})

describe('RULE-7 obsolete PHP paths', () => {
  const base = { 'bizgpt-pos.php': "<?php\ndefined('ABSPATH') || exit;\nrequire_once TMDPOS_PLUGIN_PATH . 'includes/a.php';\n", 'includes/a.php': "<?php\ndefined('ABSPATH') || exit;\n" }
  test('reachable or KEEP passes', () => {
    const res = rule7.run(fixture({ ...base, 'includes/kept.php': "<?php\ndefined('ABSPATH') || exit;\n", 'docs/view-framework/MIGRATION.md': '| includes/kept.php | KEEP | admin view | - |\n' }))
    assert.deepEqual(keys(res), [])
  })
  test('orphan file and missing include fail', () => {
    const res = rule7.run(fixture({ ...base, 'includes/orphan.php': "<?php\ndefined('ABSPATH') || exit;\n", 'includes/b.php': "<?php\ndefined('ABSPATH') || exit;\ninclude TMDPOS_PLUGIN_PATH . 'includes/gone.php';\n" }))
    assert.ok(keys(res).includes('unreachable:includes/orphan.php'))
    assert.ok(keys(res).includes('unreachable:includes/b.php'))
    assert.ok(has(res, 'missing-include:includes/b.php'))
  })
})

describe('RULE-8 handwritten JS', () => {
  test('JS in TS source and dist files outside the manifest fail', () => {
    const ok = rule8.run(fixture({ 'react/dist/.vite/manifest.json': JSON.stringify({ 'index.html': { file: 'assets/i.js' } }), 'react/dist/assets/i.js': '', 'react/dist/index.html': '' }))
    assert.deepEqual(keys(ok), [])
    const bad = rule8.run(fixture({ 'react/src/old.js': '', 'react/dist/.vite/manifest.json': '{}', 'react/dist/assets/stale.js': '', 'assets/js/x.js': 'function legacy() {}' }))
    assert.ok(keys(bad).includes('js-in-ts-source:react/src/old.js'))
    assert.ok(keys(bad).includes('dist-not-generated:react/dist/assets/stale.js'))
    assert.ok(keys(bad).includes('unclassified-js:assets/js/x.js'))
  })
})

describe('RULE-9 privileged access', () => {
  test('user-scoped REST passes; webhook routes and bearer literals fail', () => {
    assert.equal(rule9.run(fixture({ 'react/src/api/x.ts': "export const u = '/wp-json/tgs-pos/v1/orders'\n" })).findings.length, 0)
    const bad = rule9.run(fixture({ 'react/src/api/x.ts': "export const u = '/wp-json/tgs-pos/v1/ledger-mirror'\nexport const h = 'Bearer abcdefghijklmnopqrstuvwxyz012345'\n" }))
    assert.ok(has(bad, 'privileged:server-webhook'))
    assert.ok(has(bad, 'credential:'))
  })
})

describe('RULE-10 / GATE-2 financial mutations', () => {
  const api = { 'react/src/api/orders.ts': "export function createOrder(b: unknown) { return api.post('/pos/orders', b) }\nexport function payOrder(b: unknown, k: string) { return api.post('/pos/payments', b, { idempotencyKey: k }) }\n" }
  test('untested mutation fails; a test that imports and calls it maps it', () => {
    const bad = rule10.run(fixture(api))
    assert.equal(bad.stats.unmapped, 2)
    const collect = {}
    const ok = rule10.run(fixture({ ...api, 'react/src/api/orders.test.ts': "import { createOrder, payOrder } from './orders'\ncreateOrder({}); payOrder({}, 'k')\n" }), { collect })
    assert.equal(ok.stats.unmapped, 0)
    assert.deepEqual(collect.rule10Map[0].tests, ['react/src/api/orders.test.ts'])
  })
  test('document-creating POST without an idempotency key is reported', () => {
    const res = gate2.run(fixture(api))
    assert.deepEqual(keys(res), ['no-idempotency:react/src/api/orders.ts:createOrder'])
  })
})

describe('RULE-11 / GATE-6 CI parity', () => {
  const ps1 = 'Invoke-Gate { npm.cmd run check }\nInvoke-Gate { node scripts/x.mjs $phpCommand }\n'
  test('every CI step reproducible locally passes; an extra CI step fails', () => {
    assert.equal(rule11.run(fixture({ '.github/workflows/ci.yml': 'jobs:\n  check:\n    steps:\n      - run: npm run check\n      - run: node scripts/x.mjs\n', 'tools/Invoke-PosLocalChecks.ps1': ps1 })).findings.length, 0)
    const bad = rule11.run(fixture({ '.github/workflows/ci.yml': 'jobs:\n  check:\n    steps:\n      - run: npm run check\n      - run: npm run lint:all\n', 'tools/Invoke-PosLocalChecks.ps1': ps1 }))
    assert.deepEqual(keys(bad), ['ci-step-not-local:npm run lint:all'])
  })
})

describe('GATE-1 known regressions', () => {
  test('P0 row needs an existing reproduction test', () => {
    const doc = '| Mã | Thao tác | Thông báo | Test |\n|---|---|---|---|\n| PAY | API, P0 | x | src/api/pay.test.ts |\n'
    assert.equal(gate1.run(fixture({ 'docs/view-framework/REGRESSIONS.md': doc, 'react/src/api/pay.test.ts': '' })).findings.length, 0)
    assert.deepEqual(keys(gate1.run(fixture({ 'docs/view-framework/REGRESSIONS.md': doc }))), ['p0-without-test:PAY'])
  })
})

describe('GATE-4 authorization', () => {
  const head = "<?php\ndefined('ABSPATH') || exit;\nclass R {\n"
  test('route with a capability check and AJAX with nonce + capability pass', () => {
    const ctx = fixture({ 'includes/r.php': head + "  public static function routes() { register_rest_route('x/v1', '/a', ['methods' => 'POST', 'callback' => [__CLASS__, 'a'], 'permission_callback' => [__CLASS__, 'can']]); add_action('wp_ajax_x_save', [__CLASS__, 'save']); }\n  public static function can() { return current_user_can('read'); }\n  public static function save() { check_ajax_referer('n'); if (!current_user_can('edit_posts')) wp_die(); }\n}\n" })
    assert.deepEqual(keys(gate4.run(ctx)), [])
  })
  test('public route, missing permission, AJAX without nonce, nopriv and unguarded file fail', () => {
    const ctx = fixture({
      'includes/r.php': head + "  public static function routes() { register_rest_route('x/v1', '/open', ['methods' => 'GET', 'callback' => 'f', 'permission_callback' => '__return_true']); register_rest_route('x/v1', '/none', ['methods' => 'GET', 'callback' => 'f']); add_action('wp_ajax_nopriv_x_save', [__CLASS__, 'save']); }\n  public static function save() { update_option('a', 1); }\n}\n",
      'tests/run.php': "<?php\necho 'runs over HTTP';\n",
    })
    const k = keys(gate4.run(ctx))
    assert.ok(k.includes("rest-public:includes/r.php|'x/v1''/open'"))
    assert.ok(k.includes("rest-no-permission:includes/r.php|'x/v1''/none'"))
    assert.ok(k.includes('ajax-nopriv:x_save'))
    assert.ok(k.includes('ajax-no-nonce:x_save'))
    assert.ok(k.includes('ajax-no-capability:x_save'))
    assert.ok(k.includes('unguarded:tests/run.php'))
  })
  test('central admin_init AJAX guard covers capability except its open list; without the guard the finding returns', () => {
    const handlers = "  public static function routes() { add_action('wp_ajax_x_save', [__CLASS__, 'save']); add_action('wp_ajax_x_ping', [__CLASS__, 'ping']); }\n  public static function save() { check_ajax_referer('n'); update_option('a', 1); }\n  public static function ping() { check_ajax_referer('n'); }\n}\n"
    const guard = "<?php\ndefined('ABSPATH') || exit;\nfinal class G {\n  const AJAX_OPEN = ['x_ping'];\n  public static function init() { add_action('admin_init', [__CLASS__, 'gate'], 0); }\n  public static function gate() { if (!wp_doing_ajax()) return; if (!self::ok()) wp_send_json([], 403); }\n  private static function ok() { return is_super_admin(); }\n}\n"
    const k = keys(gate4.run(fixture({ 'includes/r.php': head + handlers, 'includes/g.php': guard })))
    assert.ok(!k.includes('ajax-no-capability:x_save'))
    assert.ok(k.includes('ajax-no-capability:x_ping'))
    const noCap = guard.replace('return is_super_admin();', 'return true;')
    assert.ok(keys(gate4.run(fixture({ 'includes/r.php': head + handlers, 'includes/g.php': noCap }))).includes('ajax-no-capability:x_save'))
    assert.ok(keys(gate4.run(fixture({ 'includes/r.php': head + handlers }))).includes('ajax-no-capability:x_save'))
  })
})

describe('GATE-5 secrets', () => {
  test('placeholders pass; keys in files and in the release ZIP fail', () => {
    assert.deepEqual(scanSecrets('a.ts', "const password = 'changeme'\nconst token = process.env.TOKEN\n"), [])
    const aws = 'AKIA' + 'ABCDEFGHIJKLMNOP'
    assert.equal(gate5.run(fixture({ 'a.ts': 'x' })).findings.length, 0)
    const zipPath = join(mkdtempSync(join(tmpdir(), 'gate-zip-')), 'r.zip')
    roots.push(dirname(zipPath))
    writeFileSync(zipPath, makeZip({ 'tgs_pos/key.txt': '-----BEGIN RSA ' + 'PRIVATE KEY-----\nabc' }))
    const res = gate5.run(fixture({ 'a.ts': `const k = '${aws}'`, 'wp-config.php': '' }, { zip: zipPath }))
    assert.ok(keys(res).includes('aws-access-key:tracked:a.ts'))
    assert.ok(keys(res).includes('secret-file:tracked:wp-config.php'))
    assert.ok(keys(res).includes('private-key:zip:key.txt'))
  })
  test('ZIP reader inflates deflated entries', () => {
    const entries = readZip(makeZip({ 'a/b.txt': 'hello hello hello' }))
    assert.equal(entries[0].read().toString(), 'hello hello hello')
  })
})

describe('GATE-7 WordPress surface', () => {
  test('removing a registered hook fails against the snapshot', () => {
    const plugin = "<?php\ndefined('ABSPATH') || exit;\nadd_shortcode('pos_x', 'f');\nadd_action('wp_ajax_x', 'f');\nregister_activation_hook(__FILE__, 'act');\n"
    const ctx = fixture({ 'bizgpt-pos.php': plugin })
    assert.equal(gate7.run(ctx, { updateSnapshot: true }).findings.length, 0)
    writeFileSync(ctx.abs('bizgpt-pos.php'), "<?php\ndefined('ABSPATH') || exit;\nadd_action('wp_ajax_x', 'f');\n")
    const res = gate7.run(createContext(ctx.root, { files: ctx.files, php }))
    assert.deepEqual(keys(res).sort(), ["removed:activation:'act'", 'removed:shortcode:pos_x'])
  })
})

describe('GATE-11 reproducible evidence', () => {
  test('VERIFIED row needs a full commit SHA', () => {
    const row = sha => `| GATE-9 | 9 | Build | P0 | ? | 1 | 1 | VERIFIED | x | y | ${sha} | z | w |\n`
    assert.equal(gate11.run(fixture({ 'docs/view-framework/ACCEPTANCE-CHECKLIST.md': row('a'.repeat(40)) })).findings.length, 0)
    assert.deepEqual(keys(gate11.run(fixture({ 'docs/view-framework/ACCEPTANCE-CHECKLIST.md': row('abc') }))), ['verified-sha:GATE-9'])
  })
})

describe('baseline ratchet', () => {
  const f = (key, count = 1) => ({ key, count, message: 'm' })
  const baseline = { entries: { 'RULE-2': { 'bypass:a': { finding: 'RULE-2-F1', max: 2 }, 'bypass:gone': { finding: 'RULE-2-F1' } } } }
  test('accepts known, rejects growth and new keys, reports stale entries', () => {
    const r = applyBaseline('RULE-2', [f('bypass:a', 2), f('bypass:b')], baseline)
    assert.deepEqual(r.accepted.map(a => a.key), ['bypass:a'])
    assert.deepEqual(r.violations.map(v => v.key), ['bypass:b'])
    assert.deepEqual(r.stale, ['bypass:gone'])
    assert.equal(applyBaseline('RULE-2', [f('bypass:a', 3)], baseline).violations.length, 1)
  })
})

describe('real repository', () => {
  test('all static gates pass against baseline.json', () => {
    const results = runGates(createContext(PLUGIN_ROOT, { php }))
    const failing = results.filter(r => !r.ok).map(r => r.id + ': ' + [...r.violations.map(v => v.key), ...r.stale, r.error ?? ''].join(', '))
    assert.deepEqual(failing, [])
  })
})

function makeZip(files) {
  const locals = [], centrals = []
  let offset = 0
  for (const [name, text] of Object.entries(files)) {
    const data = deflateRawSync(Buffer.from(text))
    const n = Buffer.from(name)
    const local = Buffer.alloc(30)
    local.writeUInt32LE(0x04034b50, 0); local.writeUInt16LE(8, 8); local.writeUInt32LE(data.length, 18); local.writeUInt32LE(text.length, 22); local.writeUInt16LE(n.length, 26)
    const central = Buffer.alloc(46)
    central.writeUInt32LE(0x02014b50, 0); central.writeUInt16LE(8, 10); central.writeUInt32LE(data.length, 20); central.writeUInt32LE(text.length, 24); central.writeUInt16LE(n.length, 28); central.writeUInt32LE(offset, 42)
    locals.push(local, n, data)
    centrals.push(central, n)
    offset += 30 + n.length + data.length
  }
  const dir = Buffer.concat(centrals)
  const end = Buffer.alloc(22)
  end.writeUInt32LE(0x06054b50, 0); end.writeUInt16LE(Object.keys(files).length, 8); end.writeUInt16LE(Object.keys(files).length, 10); end.writeUInt32LE(dir.length, 12); end.writeUInt32LE(offset, 16)
  return Buffer.concat([...locals, dir, end])
}
