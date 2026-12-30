/*
 * [2026-12-26 Võ Hoàng] G9a — vỏ máy bán chạy được khi máy mất mạng (chỉ shop nguồn `local`; kế hoạch KE-HOACH-DOC-LAP-KE-TOAN G9a / T3) (đóng góp)
 *
 * Trang vỏ WP phục vụ tệp này ở /pos/offline-sw.js (phạm vi /pos/). React chỉ đăng ký khi BOOT.sourceMode = local và BOOT.offlineWorker có;
 * shop nguồn ketoan không đăng ký (và React gỡ nếu còn sót từ lúc shop ở local).
 *
 * - Mở trang /pos/…: hỏi mạng trước. Được trang máy bán của shop `local` → lưu một bản (đè bản cũ). Website trả trang khác (đăng nhập,
 *   shop đã về ketoan, 403…) → xoá bản lưu. Mất mạng → trả bản lưu (React tự dùng dữ liệu bán lưu máy, tối đa 7 ngày).
 * - Tệp tĩnh của plugin (JS / CSS / ảnh / phông dưới /wp-content/): bản dựng có băm tên → lấy bản lưu trước; tệp khác → mạng trước, mất
 *   mạng thì bản lưu. REST (/wp-json/), admin-ajax, kế toán: không đụng (đi thẳng mạng).
 * - Trang gửi 'precache' kèm danh sách tệp của bản dựng (BOOT.offlineAssets từ manifest Vite): tải sẵn mọi màn (kể cả màn chưa mở),
 *   bỏ tệp của bản dựng cũ.
 */
const SHELL = 'tgs-pos-offline-shell-v1'
const ASSETS = 'tgs-pos-offline-assets-v1'
const SHELL_KEY = 'pos-shell'
const LOCAL_MARK = '"sourceMode":"local"'

self.addEventListener('install', () => self.skipWaiting())

self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    const keep = new Set([SHELL, ASSETS])
    for (const name of await caches.keys()) if (name.startsWith('tgs-pos-offline-') && !keep.has(name)) await caches.delete(name)
    await self.clients.claim()
  })())
})

function shellKey() {
  return new URL(SHELL_KEY, self.registration.scope).href
}

async function navigate(request) {
  try {
    const res = await fetch(request)
    const cache = await caches.open(SHELL)
    if (res.ok && res.type === 'basic' && (res.headers.get('content-type') || '').includes('text/html')) {
      const html = await res.clone().text()
      if (html.includes(LOCAL_MARK)) await cache.put(shellKey(), new Response(html, { headers: { 'Content-Type': 'text/html; charset=utf-8' } }))
      else await cache.delete(shellKey())
    } else if (res.type === 'opaqueredirect' || (res.status >= 400 && res.status < 500)) {
      // Website trả lời (chuyển về đăng nhập, không có quyền…): không giữ vỏ cũ.
      await cache.delete(shellKey())
    }
    return res
  } catch (err) {
    const saved = await caches.match(shellKey(), { cacheName: SHELL })
    if (saved) return saved
    throw err
  }
}

function hashed(url) {
  return url.pathname.includes('/react/dist/assets/')
}

async function asset(request) {
  const url = new URL(request.url)
  const cache = await caches.open(ASSETS)
  if (hashed(url)) {
    const hit = await cache.match(request, { ignoreSearch: true })
    if (hit) return hit
  }
  try {
    const res = await fetch(request)
    if (res.ok && res.type === 'basic') await cache.put(request, res.clone())
    return res
  } catch (err) {
    const hit = await cache.match(request, { ignoreSearch: true })
    if (hit) return hit
    throw err
  }
}

self.addEventListener('fetch', (event) => {
  const request = event.request
  if (request.method !== 'GET') return
  const url = new URL(request.url)
  if (url.origin !== self.location.origin) return
  if (request.mode === 'navigate') {
    if (url.pathname.startsWith(new URL(self.registration.scope).pathname)) event.respondWith(navigate(request))
    return
  }
  if (url.pathname.includes('/wp-content/') && !url.pathname.endsWith('.php')) event.respondWith(asset(request))
})

self.addEventListener('message', (event) => {
  const data = event.data
  if (!data || data.type !== 'precache' || !Array.isArray(data.assets)) return
  event.waitUntil((async () => {
    const cache = await caches.open(ASSETS)
    const wanted = new Set(data.assets.filter((x) => typeof x === 'string').map((x) => new URL(x, self.location.origin).href))
    for (const req of await cache.keys()) {
      const url = new URL(req.url)
      if (hashed(url) && !wanted.has(url.origin + url.pathname)) await cache.delete(req)
    }
    for (const href of wanted) {
      if (await cache.match(href, { ignoreSearch: true })) continue
      try {
        const res = await fetch(href, { credentials: 'same-origin' })
        if (res.ok) await cache.put(href, res)
      } catch {
        // Mất mạng giữa chừng: lần mở trang sau tải tiếp.
      }
    }
  })())
})
