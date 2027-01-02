// [2027-01-02 Võ Hoàng] G11 — CSDL tại máy: cùng hình dạng bảng với WP nguồn `local` (đóng góp)
// [2027-01-02 Võ Hoàng] G11 bước 2 — đổi node:sqlite sang better-sqlite3 (Hoàng chốt 02/01/2027 ý 4) (đóng góp)
/**
 * CSDL TẠI MÁY của app máy tính (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN §4.5: "SQLite với cùng hình dạng bảng sổ").
 *
 * Dùng better-sqlite3 13 (Hoàng chốt 02/01/2027 ý 4). Gói có sẵn bản dựng Node-API cho win32 / linux / darwin x64 + arm64: một tệp .node
 * chạy cả Node 24 (test, server-cli) lẫn Electron 45 — không phải dựng lại theo từng bản Electron (README "better-sqlite3").
 * Bảng theo đúng tên / cột của WP (includes/class-tgs-pos-local-api.php ensure_schema), bỏ tiền tố blog:
 *  - shifts, local_orders, outbox: y như WP (cùng cột, cùng khoá).
 *  - code_pool: dải số máy nhận từ WP (POST /pos/sequences/reserve) — mỗi số một dòng; `order_id` khác NULL = đã dùng.
 *  - idempotency: khoá Idempotency-Key của lệnh ghi khác đơn (mở / chốt ca, xin số).
 *  - local_ledger / local_ledger_item / local_ledger_meta: phần cột chính của sổ WP (phiếu bán 10, phiếu thu 7) — bản thử, chưa đủ cột.
 *  - settings / catalog_items / stock / promo_defs: dữ liệu chủ kéo từ WP (hoặc nạp từ tệp JSON mẫu).
 */
import Database from 'better-sqlite3'

export type Db = Database.Database

const SCHEMA = [
  `CREATE TABLE IF NOT EXISTS settings (key TEXT PRIMARY KEY, value TEXT NOT NULL)`,
  `CREATE TABLE IF NOT EXISTS catalog_items (sku TEXT PRIMARY KEY, name TEXT NOT NULL DEFAULT '', barcode TEXT NOT NULL DEFAULT '', json TEXT NOT NULL)`,
  `CREATE TABLE IF NOT EXISTS stock (sku TEXT NOT NULL, scope TEXT NOT NULL DEFAULT 'sale', available REAL NOT NULL DEFAULT 0, PRIMARY KEY (sku, scope))`,
  `CREATE TABLE IF NOT EXISTS promo_defs (policy_key TEXT NOT NULL, version INTEGER NOT NULL, json TEXT NOT NULL, PRIMARY KEY (policy_key, version))`,
  `CREATE TABLE IF NOT EXISTS code_pool (
    code TEXT PRIMARY KEY, source TEXT NOT NULL DEFAULT 'wp', issued_at TEXT NOT NULL, expires_at TEXT NOT NULL,
    order_id TEXT NULL, used_at TEXT NULL)`,
  `CREATE INDEX IF NOT EXISTS code_pool_free ON code_pool (order_id, expires_at)`,
  `CREATE TABLE IF NOT EXISTS shifts (
    shift_id TEXT PRIMARY KEY, status TEXT NOT NULL DEFAULT 'open', open_slot INTEGER NULL DEFAULT 1 UNIQUE,
    user_id TEXT NOT NULL DEFAULT '', cashier TEXT NOT NULL DEFAULT '', business_date TEXT NOT NULL, opened_at TEXT NOT NULL,
    opening_cash INTEGER NOT NULL DEFAULT 0, closed_at TEXT NULL, closed_by TEXT NOT NULL DEFAULT '', counted_cash INTEGER NULL,
    expected_cash INTEGER NULL, forced INTEGER NOT NULL DEFAULT 0, note TEXT NULL, report TEXT NULL)`,
  `CREATE TABLE IF NOT EXISTS local_orders (
    order_id TEXT PRIMARY KEY, idem_key TEXT NOT NULL DEFAULT '', request_hash TEXT NOT NULL DEFAULT '', code TEXT NOT NULL UNIQUE,
    device_id TEXT NOT NULL DEFAULT '', user_id TEXT NOT NULL DEFAULT '', shift_id TEXT NOT NULL DEFAULT '', business_date TEXT NOT NULL,
    total INTEGER NOT NULL DEFAULT 0, cash_in INTEGER NOT NULL DEFAULT 0, offset_in INTEGER NOT NULL DEFAULT 0,
    status TEXT NOT NULL DEFAULT 'completed', payments TEXT NULL, ledger_sale_id INTEGER NOT NULL DEFAULT 0, response TEXT NOT NULL,
    created_at TEXT NOT NULL, offline_at TEXT NULL, review TEXT NOT NULL DEFAULT '', remote_code TEXT NULL)`,
  `CREATE INDEX IF NOT EXISTS local_orders_shift ON local_orders (shift_id)`,
  `CREATE TABLE IF NOT EXISTS outbox (
    outbox_id INTEGER PRIMARY KEY AUTOINCREMENT, topic TEXT NOT NULL, ref_id TEXT NOT NULL, ref_code TEXT NOT NULL DEFAULT '',
    payload TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'pending', attempts INTEGER NOT NULL DEFAULT 0, waits INTEGER NOT NULL DEFAULT 0,
    next_at TEXT NOT NULL, last_error TEXT NULL, receipt TEXT NULL, created_at TEXT NOT NULL, sent_at TEXT NULL, UNIQUE (topic, ref_id))`,
  `CREATE INDEX IF NOT EXISTS outbox_status_next ON outbox (status, next_at)`,
  `CREATE TABLE IF NOT EXISTS idempotency (
    idem_key TEXT NOT NULL, route TEXT NOT NULL, request_hash TEXT NOT NULL, status INTEGER NOT NULL, response TEXT NOT NULL,
    created_at TEXT NOT NULL, PRIMARY KEY (route, idem_key))`,
  `CREATE TABLE IF NOT EXISTS local_ledger (
    local_ledger_id INTEGER PRIMARY KEY AUTOINCREMENT, local_ledger_type INTEGER NOT NULL, local_ledger_code TEXT NOT NULL,
    local_ledger_title TEXT NOT NULL DEFAULT '', local_ledger_note TEXT NOT NULL DEFAULT '', local_ledger_total_amount INTEGER NOT NULL DEFAULT 0,
    local_ledger_discount INTEGER NOT NULL DEFAULT 0, local_ledger_status INTEGER NOT NULL DEFAULT 4, local_ledger_source INTEGER NOT NULL DEFAULT 1,
    local_ledger_source_id TEXT NOT NULL DEFAULT '', local_ledger_parent_id INTEGER NULL, local_ledger_person_meta TEXT NULL,
    local_ledger_advance_meta TEXT NULL, local_ledger_date TEXT NOT NULL, created_at TEXT NOT NULL, is_deleted INTEGER NOT NULL DEFAULT 0,
    UNIQUE (local_ledger_type, local_ledger_code))`,
  `CREATE TABLE IF NOT EXISTS local_ledger_item (
    local_ledger_item_id INTEGER PRIMARY KEY AUTOINCREMENT, local_ledger_id INTEGER NOT NULL, local_ledger_item_sku TEXT NOT NULL,
    local_ledger_item_name TEXT NOT NULL DEFAULT '', local_ledger_item_quantity REAL NOT NULL, local_ledger_item_unit_quantity REAL NOT NULL,
    local_ledger_item_unit_ratio REAL NOT NULL DEFAULT 1, local_ledger_item_unit_name TEXT NOT NULL DEFAULT '', local_ledger_item_price INTEGER NOT NULL DEFAULT 0,
    local_ledger_item_discount_amount INTEGER NOT NULL DEFAULT 0, local_ledger_item_tax_percent REAL NOT NULL DEFAULT 0,
    local_ledger_item_tax_amount INTEGER NOT NULL DEFAULT 0, local_ledger_item_price_after_discount INTEGER NOT NULL DEFAULT 0,
    local_ledger_item_gift_type INTEGER NOT NULL DEFAULT 0, local_ledger_item_note TEXT NOT NULL DEFAULT '', local_ledger_item_meta TEXT NULL)`,
  `CREATE TABLE IF NOT EXISTS local_ledger_meta (
    local_ledger_meta_id INTEGER PRIMARY KEY AUTOINCREMENT, local_ledger_id INTEGER NOT NULL, local_ledger_meta_key TEXT NOT NULL,
    local_ledger_meta_value TEXT NULL)`,
]

/** Mở (hoặc tạo) CSDL; ':memory:' cho test. Bật WAL + khoá ngoại nhẹ. */
export function openDb(file: string): Db {
  const db = new Database(file)
  if (file !== ':memory:') db.pragma('journal_mode = WAL')
  db.pragma('busy_timeout = 5000')
  for (const q of SCHEMA) db.exec(q)
  return db
}

/** Chạy `fn` trong một giao dịch ghi (BEGIN IMMEDIATE): lỗi ném ra → huỷ cả. */
export function tx<T>(db: Db, fn: () => T): T {
  db.exec('BEGIN IMMEDIATE')
  try {
    const out = fn()
    db.exec('COMMIT')
    return out
  } catch (e) {
    db.exec('ROLLBACK')
    throw e
  }
}

export function getSetting<T>(db: Db, key: string, fallback: T): T {
  const row = db.prepare('SELECT value FROM settings WHERE key = ?').get(key) as { value: string } | undefined
  if (!row) return fallback
  try {
    return JSON.parse(row.value) as T
  } catch {
    return fallback
  }
}

export function setSetting(db: Db, key: string, value: unknown): void {
  db.prepare('INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value').run(key, JSON.stringify(value))
}

/** Giờ UTC dạng ISO không phần nghìn giây ('2026-12-24T04:51:11Z') — cùng khuôn iso_utc của WP. */
export function isoUtc(d: Date = new Date()): string {
  return d.toISOString().replace(/\.\d{3}Z$/, 'Z')
}
