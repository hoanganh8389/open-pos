// [2027-01-02 Võ Hoàng] G11 — dựng máy: CSDL, dữ liệu mẫu, server 127.0.0.1, vòng đồng bộ WP — dùng chung cho Electron và chạy không giao diện (đóng góp)
// [2027-01-02 Võ Hoàng] G11 bước 2 — WP từ liên kết đã ghép (token thiết bị), bỏ mật khẩu thu ngân trong biến môi trường; ghép không giao diện bằng TGS_PAIR_CODE (đóng góp)
import { randomBytes } from 'node:crypto'
import { existsSync, mkdirSync, readFileSync } from 'node:fs'
import { hostname } from 'node:os'
import { join } from 'node:path'
import { printOptions, startLocalServer, type LocalServer } from './app'
import { type Db, getSetting, openDb, setSetting } from './db'
import { clientFromLink, loadLink, pairAndSave } from './device'
import { allProducts, seedFromCatalogFile, setShopSettings, type Product } from './master'
import { FilePrinter, PRINT_ENCODINGS, type PrintEncoding } from './printer'
import { plainBox, type SecretBox } from './secrets'
import type { WpClient } from './wp'

export type RuntimeConfig = {
  dataDir: string
  port?: number
  reactDist?: string
  /** Tệp danh mục mẫu nạp khi máy chưa có danh mục và chưa kéo được từ WP. */
  seedCatalog?: string
  /** Ghép không giao diện lúc khởi động (máy chưa ghép / đã bị thu hồi): địa chỉ shop + mã ghép do quản trị cấp. */
  pair?: { siteUrl: string; code: string; deviceName?: string } | null
  deviceId?: string
  /** Chu kỳ đồng bộ (ms); 0 = không tự chạy. */
  syncEveryMs?: number
  /** Hộp niêm phong token (Electron: safeStorage). Mặc định plainBox. */
  box?: SecretBox
  /** Cách in khi máy chưa cài (TGS_PRINT_ENCODING). */
  printEncoding?: PrintEncoding
}

export type Runtime = { db: Db; server: LocalServer; wp: () => WpClient | null; deviceId: string; stop: () => Promise<void> }

/** Cấu hình từ biến môi trường. Không có mật khẩu / token nào trong biến môi trường: máy dùng token đã ghép (lưu niêm phong trong CSDL). */
export function configFromEnv(defaults: Partial<RuntimeConfig> = {}): RuntimeConfig {
  const e = process.env
  const pair = e.TGS_WP_SITE && e.TGS_PAIR_CODE ? { siteUrl: e.TGS_WP_SITE, code: e.TGS_PAIR_CODE, deviceName: e.TGS_DEVICE_NAME } : null
  const enc = e.TGS_PRINT_ENCODING as PrintEncoding | undefined
  return {
    dataDir: e.TGS_DESKTOP_DATA ?? defaults.dataDir ?? join(process.cwd(), 'data'),
    port: e.TGS_DESKTOP_PORT !== undefined ? Number(e.TGS_DESKTOP_PORT) : defaults.port ?? 17611,
    reactDist: e.TGS_REACT_DIST ?? defaults.reactDist,
    seedCatalog: e.TGS_SEED_CATALOG ?? defaults.seedCatalog,
    pair: pair ?? defaults.pair ?? null,
    deviceId: e.TGS_DEVICE_ID ?? defaults.deviceId,
    syncEveryMs: e.TGS_SYNC_MS !== undefined ? Number(e.TGS_SYNC_MS) : defaults.syncEveryMs ?? 15_000,
    box: defaults.box,
    printEncoding: enc && PRINT_ENCODINGS.includes(enc) ? enc : defaults.printEncoding,
  }
}

export async function startRuntime(cfg: RuntimeConfig): Promise<Runtime> {
  mkdirSync(cfg.dataDir, { recursive: true })
  const db = openDb(join(cfg.dataDir, 'pos.sqlite'))
  const box = cfg.box ?? plainBox
  // Mã máy: cố định theo CSDL (WP cấp dải số theo mã này, token gắn mã này).
  let deviceId = cfg.deviceId ?? getSetting<string>(db, 'deviceId', '')
  if (!deviceId) deviceId = `MAY-${randomBytes(4).toString('hex').toUpperCase()}`
  setSetting(db, 'deviceId', deviceId)
  if (cfg.printEncoding && !getSetting<{ encoding?: string }>(db, 'printer', {}).encoding) setSetting(db, 'printer', { encoding: cfg.printEncoding })

  let wp = await clientFromLink(db, box, deviceId)
  if (cfg.pair && (!loadLink(db) || !wp || wp.revoked)) {
    wp = (await pairAndSave(db, box, cfg.pair.siteUrl, cfg.pair.code, deviceId, cfg.pair.deviceName ?? hostname())).wp
  }
  const server = await startLocalServer({
    db, reactDist: cfg.reactDist, wp, box, deviceId, port: cfg.port, host: '127.0.0.1',
    printer: new FilePrinter(join(cfg.dataDir, 'prints'), () => printOptions(db)),
  })

  if (wp && !wp.revoked) await server.syncOnce({ pull: true })
  if (!allProducts(db).length && cfg.seedCatalog && existsSync(cfg.seedCatalog)) {
    seedFromCatalogFile(db, JSON.parse(readFileSync(cfg.seedCatalog, 'utf8')) as { items: Product[]; version?: string })
    if (!wp) setShopSettings(db, { requireOpenShift: true })
  }
  let timer: NodeJS.Timeout | null = null
  let busy = false
  if (cfg.syncEveryMs) {
    timer = setInterval(() => {
      if (busy || !server.wp()) return
      busy = true
      server.syncOnce().finally(() => {
        busy = false
      })
    }, cfg.syncEveryMs)
  }
  return {
    db,
    server,
    wp: server.wp,
    deviceId,
    stop: async () => {
      if (timer) clearInterval(timer)
      await server.close()
      db.close()
    },
  }
}
