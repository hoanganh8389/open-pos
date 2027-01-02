// [2027-01-02 Võ Hoàng] G11 — kịch bản tự động: server máy → mở ca → mất mạng bán 3 đơn tiền mặt → chốt ca → có mạng đẩy hộp thư đi lên WP tạm → WP nhận đủ, không trùng (đóng góp)
/**
 * Chạy trên WordPress TẠM (multisite, site 2 = shop thử, CSDL riêng đã chạy sẵn). KHÔNG chạy với site thật.
 *
 *   SCENARIO_WP_ROOT=D:/wptmp-g11  (thư mục chứa wp/ — kịch bản ghi router.php + setup-g11.php vào đây)
 *   SCENARIO_PHP=<php.exe>  SCENARIO_PHP_INI=<php.ini>  SCENARIO_MYSQL=<mariadb.exe>  SCENARIO_DB_PORT=34011
 *   [SCENARIO_DB_NAME=phase_test] [SCENARIO_DB_PREFIX=audit_2_] [SCENARIO_WP_PORT=18911] [SCENARIO_OFFLINE_WAIT_S=160]
 *   node scripts/scenario.mjs
 *
 * Mật khẩu thu ngân thử sinh ngẫu nhiên mỗi lần, chỉ đi qua biến môi trường của tiến trình con, không in ra.
 * SCENARIO_OFFLINE_WAIT_S (mặc định 160): chờ sau lần cuối máy gọi WP rồi mới bán — WP chỉ coi đơn là "bán lúc mất mạng" khi máy không gọi
 * WP trong ±2 phút quanh giờ bán (TGS_POS_Local_Heartbeat::SKEW, đếm theo ô 30 giây → cần > 150 giây). Đặt 0 để chạy nhanh (WP kiểm chặt
 * như đơn có mạng, đơn đúng vẫn nhận).
 */
import { execFileSync, spawn } from 'node:child_process'
import { randomBytes, randomUUID } from 'node:crypto'
import { existsSync, mkdtempSync, readdirSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { dirname, join } from 'node:path'
import { DatabaseSync } from 'node:sqlite'
import { fileURLToPath } from 'node:url'

const here = dirname(fileURLToPath(import.meta.url))
const desktop = join(here, '..')
const env = process.env
const WP_ROOT = env.SCENARIO_WP_ROOT
if (!WP_ROOT || !existsSync(join(WP_ROOT, 'wp', 'wp-config.php'))) {
  console.error('Cần SCENARIO_WP_ROOT trỏ tới WP tạm (có wp/wp-config.php).')
  process.exit(2)
}
const PHP = env.SCENARIO_PHP ?? 'php'
const PHP_ARGS = env.SCENARIO_PHP_INI ? ['-c', env.SCENARIO_PHP_INI] : []
const MYSQL = env.SCENARIO_MYSQL ?? 'mariadb'
const DB_PORT = env.SCENARIO_DB_PORT ?? '3306'
const DB_NAME = env.SCENARIO_DB_NAME ?? 'phase_test'
const PFX = env.SCENARIO_DB_PREFIX ?? 'audit_2_'
const WP_PORT = Number(env.SCENARIO_WP_PORT ?? 18911)
const WAIT_S = Number(env.SCENARIO_OFFLINE_WAIT_S ?? 160)
const PLUGIN = join(WP_ROOT, 'wp', 'wp-content', 'plugins', 'tgs_pos')
const PASS = randomBytes(18).toString('base64url')

const ROUTER = `<?php
// php -S cho WP multisite thư mục con (localhost/shop2/) trên 127.0.0.1:<cổng> — chỉ WP tạm của kịch bản G11.
$_SERVER['HTTP_HOST'] = 'localhost';
$root = __DIR__ . '/wp';
$uri = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$rel = null;
if (preg_match('#^/([_0-9a-zA-Z-]+/)?(wp-(content|admin|includes)/.*)$#', $uri, $m)) $rel = $m[2];
elseif (preg_match('#^/([_0-9a-zA-Z-]+/)?([^/]+\\.php)$#', $uri, $m)) $rel = $m[2];
if ($rel !== null && is_dir("$root/$rel") && is_file("$root/$rel/index.php")) $rel = rtrim($rel, '/') . '/index.php';
$script = ($rel !== null && is_file("$root/$rel")) ? "$root/$rel" : "$root/index.php";
if (substr($script, -4) !== '.php') { header('Content-Type: application/octet-stream'); readfile($script); return true; }
$_SERVER['SCRIPT_FILENAME'] = $script;
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/' . ltrim(substr($script, strlen($root)), '/');
chdir(dirname($script));
require $script;
`
const SETUP = `<?php
// Dữ liệu kịch bản G11 trên WP TẠM: thu ngân g11_thu (mật khẩu từ G11_PASS), mặt hàng G5T (SP1 108.000 / SP2 22.000, tồn 30 / 5), shop 2 nguồn local.
require getenv('G11_PLUGIN') . '/tests/g5-test-lib.php';
$pass = (string) getenv('G11_PASS');
if (strlen($pass) < 12) { fwrite(STDERR, "thiếu G11_PASS\\n"); exit(2); }
$id = g5_user('g11_thu', [2 => 'tmd_pos_user']);
wp_set_password($pass, $id);
switch_to_blog(2);
// Dọn đơn của lần chạy trước (sổ khoá pg:<id đơn>) trước khi g5_cleanup_shop bỏ bảng đơn — để tồn hàng thử về lại 30 / 5.
global $wpdb;
$lo = TGS_POS_Local_Api::table('local_orders');
if (TGS_POS_Local_Api::has_table('local_orders')) {
  remove_filter('query', ['TGS_POS_Write_Fence', 'on_query'], 5);
  foreach ((array) $wpdb->get_col("SELECT order_id FROM {$lo}") as $oid) {
    $ids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare("SELECT local_ledger_id FROM {$wpdb->prefix}local_ledger WHERE local_ledger_source_id LIKE %s", 'pg:' . $wpdb->esc_like($oid) . '%')));
    if ($ids) { $in = implode(',', $ids); $wpdb->query("DELETE FROM {$wpdb->prefix}local_ledger_item WHERE local_ledger_id IN ({$in})"); $wpdb->query("DELETE FROM {$wpdb->prefix}local_ledger WHERE local_ledger_id IN ({$in})"); }
    if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}tgs_pos_mirror'")) $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}tgs_pos_mirror WHERE pg_id = %s", $oid));
  }
}
// Đơn sót của lần chạy cũ (không còn ở bảng đơn): bỏ mọi phiếu pg:* có hàng thử G5T — chỉ trên WP tạm.
$left = array_map('intval', (array) $wpdb->get_col("SELECT DISTINCT l.local_ledger_id FROM {$wpdb->prefix}local_ledger l JOIN {$wpdb->prefix}local_ledger_item i ON i.local_ledger_id = l.local_ledger_id WHERE l.local_ledger_source_id LIKE 'pg:%' AND i.local_product_sku LIKE 'G5T-%'"));
if ($left) { remove_filter('query', ['TGS_POS_Write_Fence', 'on_query'], 5); $in = implode(',', $left); $wpdb->query("DELETE FROM {$wpdb->prefix}local_ledger_item WHERE local_ledger_id IN ({$in})"); $wpdb->query("DELETE FROM {$wpdb->prefix}local_ledger WHERE local_ledger_id IN ({$in})"); }
g5_cleanup_shop();
g5_seed_shop(2);
g5_mode(2, 'local');
TGS_POS_Local_Api::ensure_schema();
echo json_encode(['ok' => true, 'branch' => TGS_POS_Local_Api::branch_code(), 'local' => TGS_POS_Local_Api::is_local()]), "\\n";
`

const children = []
const log = (...a) => console.log('•', ...a)
const sleep = (ms) => new Promise((r) => setTimeout(r, ms))
function check(name, ok, extra = '') {
  console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${ok ? '' : ` ${typeof extra === 'string' ? extra : JSON.stringify(extra)}`}`)
  if (!ok) results.fail++
  else results.pass++
}
const results = { pass: 0, fail: 0 }

function sql(q) {
  const out = execFileSync(MYSQL, ['-h127.0.0.1', `-P${DB_PORT}`, '-uroot', '-N', '-B', DB_NAME, '-e', q], { encoding: 'utf8' })
  const body = out.replace(/\r?\n$/, '')
  return body ? body.split(/\r?\n/).map((l) => l.split('\t')) : []
}

function startWp() {
  const p = spawn(PHP, [...PHP_ARGS, '-S', `127.0.0.1:${WP_PORT}`, '-t', join(WP_ROOT, 'wp'), join(WP_ROOT, 'router.php')], { stdio: 'ignore', env: { ...env, PHPRC: WP_ROOT } })
  children.push(p)
  return p
}
async function waitHttp(url, okFn = (s) => s > 0, tries = 60) {
  for (let i = 0; i < tries; i++) {
    try {
      const r = await fetch(url)
      if (okFn(r.status)) return r.status
    } catch { /* chưa lên */ }
    await sleep(500)
  }
  throw new Error(`Không thấy ${url}`)
}
function stop(p) {
  if (p && p.exitCode === null) p.kill()
}

async function main() {
  writeFileSync(join(WP_ROOT, 'router.php'), ROUTER)
  writeFileSync(join(WP_ROOT, 'setup-g11.php'), SETUP)
  const setup = execFileSync(PHP, [...PHP_ARGS, join(WP_ROOT, 'setup-g11.php')], { encoding: 'utf8', env: { ...env, PHPRC: WP_ROOT, POS_SECURITY_DISPOSABLE: '1', WP_HOST: 'localhost', G11_PLUGIN: PLUGIN, G11_PASS: PASS } })
  const s = JSON.parse(setup.trim().split(/\r?\n/).pop())
  check('WP tạm: shop 2 ở nguồn local, có mã chi nhánh', s.ok && s.local && !!s.branch, s)
  const BR = s.branch

  let wp = startWp()
  await waitHttp(`http://127.0.0.1:${WP_PORT}/shop2/wp-login.php`)
  log('WP tạm chạy', `pid=${wp.pid}`, `cổng ${WP_PORT}`)

  // 1. Khởi động server máy (có khai WP): kéo dữ liệu chủ + xin dải số.
  const data = mkdtempSync(join(tmpdir(), 'g11-may-'))
  const srv = spawn(process.execPath, [join(desktop, 'build', 'server-cli.cjs')], {
    env: { ...env, TGS_DESKTOP_DATA: data, TGS_DESKTOP_PORT: '0', TGS_SYNC_MS: '0', TGS_WP_SITE: `http://127.0.0.1:${WP_PORT}/shop2/`, TGS_WP_USER: 'g11_thu', TGS_WP_PASSWORD: PASS },
    stdio: ['ignore', 'pipe', 'inherit'],
  })
  children.push(srv)
  const ready = await new Promise((resolve, reject) => {
    let buf = ''
    srv.stdout.on('data', (c) => {
      buf += c
      const line = buf.split('\n').find((l) => l.startsWith('{'))
      if (line) resolve(JSON.parse(line))
    })
    srv.once('exit', (code) => reject(new Error(`server máy thoát ${code}`)))
  })
  const O = ready.origin
  log('server máy', O, `pid=${ready.pid}`, `mã máy ${ready.deviceId}`)
  const H = { 'Content-Type': 'application/json', 'X-Branch': BR, 'X-Device-Id': 'REACT-1' }
  const api = async (method, path, body) => {
    const r = await fetch(`${O}/wp-json/tgs-pos/v1${path}`, { method, headers: H, body: body === undefined ? undefined : JSON.stringify(body) })
    return { status: r.status, body: await r.json() }
  }
  const status = async () => (await (await fetch(`${O}/desktop/status`)).json()).data
  const sync = async () => (await (await fetch(`${O}/desktop/sync`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' })).json()).data

  let st = await status()
  check('máy đã kéo dữ liệu chủ từ WP (đúng chi nhánh) và có dải số WP cấp', st.online && st.branch === BR && st.codesLeft >= 200, st)
  const boot = await api('GET', '/pos/bootstrap')
  check('bootstrap máy: chi nhánh WP, số của máy', boot.status === 200 && boot.body.data.branch.code === BR && boot.body.data.reservedCodes.sale.length >= 200)
  const snap = await api('GET', '/pos/catalog/snapshot')
  check('danh mục máy có mặt hàng thử của WP', snap.body.data.items.some((p) => p.sku === 'G5T-SP1') && snap.body.data.items.some((p) => p.sku === 'G5T-SP2'))

  // 2. Mất mạng: tắt WP.
  stop(wp)
  await sleep(800)
  const down = await sync()
  st = await status()
  check('tắt WP → máy biết mất mạng', st.online === false, { down, st })
  if (WAIT_S > 0) {
    log(`chờ ${WAIT_S} giây (ngoài khung ±2 phút của nhịp kết nối WP)…`)
    await sleep(WAIT_S * 1000)
  }

  // 3. Mở ca, bán 3 đơn tiền mặt bằng số máy đã giữ (như React lấy số từ kho số).
  const open = await api('POST', '/pos/shifts/open', { openingCash: 500000 })
  check('mở ca ở máy khi mất mạng', open.status === 201, open.body)
  const pool = [...boot.body.data.reservedCodes.sale]
  const today = new Date(Date.now() + 7 * 3600_000).toISOString().slice(0, 10)
  const carts = [
    [{ sku: 'G5T-SP1', unitName: 'Hộp', unitQty: 1, clientUnitPrice: 108000 }],
    [{ sku: 'G5T-SP2', unitName: 'Gói', unitQty: 2, clientUnitPrice: 22000 }],
    [{ sku: 'G5T-SP1', unitName: 'Hộp', unitQty: 1, clientUnitPrice: 108000 }, { sku: 'G5T-SP2', unitName: 'Gói', unitQty: 1, clientUnitPrice: 22000 }],
  ]
  const sold = []
  for (const lines of carts) {
    const total = lines.reduce((a, l) => a + l.unitQty * l.clientUnitPrice, 0)
    const draft = {
      id: randomUUID(), businessDate: today, shiftId: open.body.data.id, exportReasonCode: 'XBA', customer: { retail: true },
      lines: lines.map((l, i) => ({ lineId: `l${i + 1}`, productId: l.sku, ...l })), promotionSelections: [],
      payment: { mode: 'cash', cashGiven: Math.ceil(total / 50000) * 50000 }, clientTotal: total, coreVersion: '', promotionsVersion: '', reservedCode: pool.shift(),
    }
    const r = await api('POST', '/pos/orders', draft)
    check(`bán đơn ${sold.length + 1} (${total}đ) khi mất mạng → 201, số ${draft.reservedCode}`, r.status === 201 && r.body.data.order.code === draft.reservedCode, r.body)
    sold.push({ id: draft.id, code: r.body.data?.order?.code, total })
  }
  check('3 số khác nhau', new Set(sold.map((x) => x.code)).size === 3)
  const prints = readdirSync(join(data, 'prints')).filter((f) => f.endsWith('.bin'))
  check('in thử: 3 tệp ESC/POS', sold.every((x) => prints.includes(`${x.code}.bin`)), prints)

  // 4. Chốt ca.
  const cur = await api('GET', '/pos/shifts/current')
  const expected = 500000 + sold.reduce((a, x) => a + x.total, 0)
  check('ca: 3 đơn, tiền mặt phải có đúng', cur.body.data.orderCount === 3 && cur.body.data.expectedCash === expected, cur.body.data)
  const close = await api('POST', '/pos/shifts/close', { shiftId: open.body.data.id, countedCash: expected })
  check('chốt ca ở máy, lệch 0', close.status === 200 && close.body.data.difference === 0, close.body)
  st = await status()
  check('hộp thư đi: 3 đơn chờ gửi', st.outbox.pending === 3, st.outbox)

  // 5. Có mạng lại: bật WP, đồng bộ.
  wp = startWp()
  await waitHttp(`http://127.0.0.1:${WP_PORT}/shop2/wp-login.php`)
  log('WP bật lại', `pid=${wp.pid}`)
  const up = await sync()
  st = await status()
  check('đẩy hộp thư đi: gửi đủ 3, không còn chờ, không bị từ chối', up.push?.sent === 3 && st.outbox.sent === 3 && st.outbox.pending === 0 && st.outbox.rejected === 0, { up, st })
  const again = await sync()
  check('đồng bộ lần nữa không gửi thêm', again.push?.sent === 0, again)

  // 6. Gửi lại một đơn đã gửi (như máy tắt đột ngột trước khi kịp ghi "đã gửi"): WP trả bản cũ, không ghi thêm.
  const db = new DatabaseSync(join(data, 'pos.sqlite'))
  db.prepare("UPDATE outbox SET status = 'pending', next_at = '2000-01-01T00:00:00Z' WHERE ref_id = ?").run(sold[0].id)
  db.close()
  const replay = await sync()
  check('gửi lại đơn đã có ở WP → WP trả phản hồi cũ, máy ghi đã gửi', replay.push?.sent === 1, replay)

  // 7. Kiểm ở WP (CSDL tạm).
  const rows = sql(`SELECT order_id, code, device_id, review, IFNULL(offline_at, '') FROM ${PFX}tgs_pos_local_orders WHERE order_id IN (${sold.map((x) => `'${x.id}'`).join(',')})`)
  check('WP có đúng 3 đơn của máy', rows.length === 3, rows)
  check('WP giữ đúng số máy đã in trên bill, không trùng', rows.every((r) => sold.find((x) => x.id === r[0])?.code === r[1]) && new Set(rows.map((r) => r[1])).size === 3, rows)
  check('WP ghi đơn theo mã máy của app', rows.every((r) => r[2] === ready.deviceId), rows)
  const dup = sql(`SELECT code, COUNT(*) FROM ${PFX}tgs_pos_local_orders GROUP BY code HAVING COUNT(*) > 1`)
  check('WP: không số nào bị ghi hai lần', dup.length === 0, dup)
  const led = sql(`SELECT COUNT(*) FROM ${PFX}local_ledger WHERE local_ledger_type = 10 AND local_ledger_code IN (${sold.map((x) => `'${x.code}'`).join(',')}) AND is_deleted = 0`)
  check('WP: 3 phiếu bán (10) ở sổ', Number(led[0]?.[0]) === 3, led)
  const box = sql(`SELECT COUNT(*) FROM ${PFX}tgs_pos_outbox WHERE topic = 'pos.order' AND ref_id IN (${sold.map((x) => `'${x.id}'`).join(',')})`)
  check('WP: 3 dòng hộp thư đi sang kế toán (G6)', Number(box[0]?.[0]) === 3, box)
  const flags = sql(`SELECT order_id, reason, outcome FROM ${PFX}tgs_pos_offline_flags WHERE order_id IN (${sold.map((x) => `'${x.id}'`).join(',')})`)
  if (WAIT_S >= 155) check('WP coi là đơn bán lúc mất mạng (offline_at có, duyệt posted)', rows.every((r) => r[4] !== '' && r[3] === 'posted') && flags.length === 0, { rows, flags })
  console.log(JSON.stringify({ summary: true, device: ready.deviceId, branch: BR, orders: sold, wpRows: rows }))
  stop(srv)
  stop(wp)
}

main().catch((e) => {
  console.error(e)
  results.fail++
}).finally(async () => {
  for (const c of children) stop(c)
  await sleep(300)
  console.log(`\n${results.pass} passed, ${results.fail} failed`)
  process.exit(results.fail ? 1 : 0)
})
