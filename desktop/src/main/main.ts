// [2027-01-02 Võ Hoàng] G11 — vỏ Electron: tiến trình chính chạy server tại máy, cửa sổ mở bản React hiện có trỏ về máy (đóng góp)
/**
 * VỎ APP MÁY TÍNH (Electron, Q9 chốt 02/01/2027). Tiến trình chính:
 *  1. mở CSDL SQLite ở thư mục dữ liệu của người dùng (userData/pos-data);
 *  2. chạy POS Local API trên 127.0.0.1 (server/app.ts) + vòng đồng bộ WP khi có khai WP (biến môi trường TGS_WP_*);
 *  3. mở cửa sổ tới http://127.0.0.1:<cổng>/pos/ — bản React hybrid có sẵn (react/dist), không sửa mã React.
 * Cửa sổ không bật nodeIntegration, có contextIsolation + sandbox; chỉ cho điều hướng trong gốc của máy.
 * [2027-01-02 Võ Hoàng] G11 bước 2: token thiết bị niêm phong bằng safeStorage (DPAPI); cửa sổ mở '/' — server đưa về trang ghép máy / mở
 * khoá PIN / máy bán tuỳ trạng thái.
 * Chưa làm (README): tự cập nhật, in ra máy in thật.
 */
import { app, BrowserWindow, safeStorage, shell } from 'electron'
import { writeFileSync } from 'node:fs'
import { join } from 'node:path'
import { configFromEnv, startRuntime, type Runtime } from '../server/runtime'
import { cipherBox, plainBox } from '../server/secrets'

let runtime: Runtime | null = null

function resource(...p: string[]): string {
  // Bản đóng gói: resources/<...>; chạy từ mã nguồn: desktop/build/..
  return app.isPackaged ? join(process.resourcesPath, ...p) : join(__dirname, '..', ...p)
}

async function boot(): Promise<void> {
  const cfg = configFromEnv({
    dataDir: join(app.getPath('userData'), 'pos-data'),
    reactDist: app.isPackaged ? resource('react-dist') : join(__dirname, '..', '..', 'react', 'dist'),
    seedCatalog: app.isPackaged ? resource('catalog-mau.json') : join(__dirname, 'catalog-mau.json'),
    // safeStorage chỉ dùng được sau app ready; máy không có kho khoá (Linux thiếu libsecret) → hộp thường, ghi cảnh báo.
    box: (await safeStorage.isAsyncEncryptionAvailable())
      ? cipherBox('safe', (s) => safeStorage.encryptStringAsync(s), async (b) => (await safeStorage.decryptStringAsync(b)).result)
      : (console.warn('safeStorage không dùng được: token lưu không mã hoá'), plainBox),
  })
  runtime = await startRuntime(cfg)
  const origin = runtime.server.origin
  const win = new BrowserWindow({
    width: 1366,
    height: 860,
    title: 'TGS POS',
    autoHideMenuBar: true,
    webPreferences: { contextIsolation: true, sandbox: true, nodeIntegration: false },
  })
  win.webContents.setWindowOpenHandler(({ url }) => {
    if (url.startsWith(origin)) return { action: 'allow' }
    if (/^https?:\/\//.test(url)) void shell.openExternal(url)
    return { action: 'deny' }
  })
  win.webContents.on('will-navigate', (e, url) => {
    if (!url.startsWith(origin)) e.preventDefault()
  })
  await win.loadURL(`${origin}/`)
  if (process.env.TGS_DESKTOP_SMOKE) {
    // Kiểm khói: chờ React dựng xong màn rồi ghi kết quả, thoát.
    setTimeout(async () => {
      const html = String(await win.webContents.executeJavaScript('document.getElementById("root")?.innerHTML?.length ?? 0'))
      const title = String(await win.webContents.executeJavaScript('document.title'))
      const text = String(await win.webContents.executeJavaScript('document.body.innerText.slice(0, 300)'))
      const shot = process.env.TGS_DESKTOP_SMOKE_SHOT
      if (shot) writeFileSync(shot, (await win.webContents.capturePage()).toPNG())
      const sqlite = (runtime!.db.prepare('SELECT sqlite_version() AS v').get() as { v: string }).v
      console.log(JSON.stringify({ smoke: true, rootHtmlLength: Number(html), title, origin, url: win.webContents.getURL(), text, electron: process.versions.electron, sqlite }))
      app.quit()
    }, Number(process.env.TGS_DESKTOP_SMOKE) || 8000)
  }
}

app.whenReady().then(boot).catch((e: unknown) => {
  console.error(e)
  app.exit(1)
})

app.on('window-all-closed', () => {
  void (runtime?.stop() ?? Promise.resolve()).finally(() => app.quit())
})
