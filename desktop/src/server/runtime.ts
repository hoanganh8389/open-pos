// [2027-01-02 Võ Hoàng] G11 — dựng máy: CSDL, dữ liệu mẫu, server 127.0.0.1, vòng đồng bộ WP — dùng chung cho Electron và chạy không giao diện (đóng góp)
import { randomBytes } from 'node:crypto'
import { existsSync, mkdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import { startLocalServer, type LocalServer } from './app'
import { type Db, getSetting, openDb, setSetting } from './db'
import { allProducts, seedFromCatalogFile, setShopSettings, type Product } from './master'
import { FilePrinter } from './printer'
import { WpClient } from './wp'

export type RuntimeConfig = {
  dataDir: string
  port?: number
  reactDist?: string
  /** Tệp danh mục mẫu nạp khi máy chưa có danh mục và chưa kéo được từ WP. */
  seedCatalog?: string
  wp?: { siteUrl: string; user: string; password: string } | null
  deviceId?: string
  /** Chu kỳ đồng bộ (ms); 0 = không tự chạy. */
  syncEveryMs?: number
}

export type Runtime = { db: Db; server: LocalServer; wp: WpClient | null; deviceId: string; stop: () => Promise<void> }

/** Cấu hình từ biến môi trường (không ghi mật khẩu vào tệp nào của repo). */
export function configFromEnv(defaults: Partial<RuntimeConfig> = {}): RuntimeConfig {
  const e = process.env
  const wp = e.TGS_WP_SITE && e.TGS_WP_USER && e.TGS_WP_PASSWORD ? { siteUrl: e.TGS_WP_SITE, user: e.TGS_WP_USER, password: e.TGS_WP_PASSWORD } : null
  return {
    dataDir: e.TGS_DESKTOP_DATA ?? defaults.dataDir ?? join(process.cwd(), 'data'),
    port: e.TGS_DESKTOP_PORT !== undefined ? Number(e.TGS_DESKTOP_PORT) : defaults.port ?? 17611,
    reactDist: e.TGS_REACT_DIST ?? defaults.reactDist,
    seedCatalog: e.TGS_SEED_CATALOG ?? defaults.seedCatalog,
    wp: wp ?? defaults.wp ?? null,
    deviceId: e.TGS_DEVICE_ID ?? defaults.deviceId,
    syncEveryMs: e.TGS_SYNC_MS !== undefined ? Number(e.TGS_SYNC_MS) : defaults.syncEveryMs ?? 15_000,
  }
}

export async function startRuntime(cfg: RuntimeConfig): Promise<Runtime> {
  mkdirSync(cfg.dataDir, { recursive: true })
  const db = openDb(join(cfg.dataDir, 'pos.sqlite'))
  // Mã máy: cố định theo CSDL (WP cấp dải số theo mã này).
  let deviceId = cfg.deviceId ?? getSetting<string>(db, 'deviceId', '')
  if (!deviceId) deviceId = `MAY-${randomBytes(4).toString('hex').toUpperCase()}`
  setSetting(db, 'deviceId', deviceId)

  const wp = cfg.wp ? new WpClient({ ...cfg.wp, deviceId }) : null
  const server = await startLocalServer({ db, reactDist: cfg.reactDist, wp, printer: new FilePrinter(join(cfg.dataDir, 'prints')), port: cfg.port, host: '127.0.0.1' })

  if (wp) await server.syncOnce({ pull: true })
  if (!allProducts(db).length && cfg.seedCatalog && existsSync(cfg.seedCatalog)) {
    seedFromCatalogFile(db, JSON.parse(readFileSync(cfg.seedCatalog, 'utf8')) as { items: Product[]; version?: string })
    if (!wp) setShopSettings(db, { requireOpenShift: true })
  }
  let timer: NodeJS.Timeout | null = null
  let busy = false
  if (wp && cfg.syncEveryMs) {
    timer = setInterval(() => {
      if (busy) return
      busy = true
      server.syncOnce().finally(() => {
        busy = false
      })
    }, cfg.syncEveryMs)
  }
  return {
    db,
    server,
    wp,
    deviceId,
    stop: async () => {
      if (timer) clearInterval(timer)
      await server.close()
      db.close()
    },
  }
}
