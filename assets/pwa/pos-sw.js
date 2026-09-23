/*
 * TGS POS — Service Worker (FILE TĨNH, web server phục vụ thẳng, 0 PHP).
 *
 * Cố tình nhẹ:
 *   - Điều hướng (mở trang): LUÔN đi mạng -> app luôn bản mới nhất. Mất mạng thì
 *     hiện trang thông báo, KHÔNG trả HTML cũ trong cache.
 *   - File tĩnh trong /wp-content/plugins/tgs_pos/assets/ : cache-first (URL đã
 *     có ?ver= nên an toàn).
 *   - Mọi thứ khác (AJAX, ảnh sản phẩm, API...) : để trình duyệt tự lo.
 *
 * Muốn ép mọi máy nạp lại SW: đổi số trong CACHE bên dưới.
 */
'use strict';

var CACHE = 'tgs-pos-static-2';
var ASSET_MARKER = '/wp-content/plugins/tgs_pos/assets/';
var OFFLINE_HTML =
  '<!doctype html><html lang="vi"><meta charset="utf-8">' +
  '<meta name="viewport" content="width=device-width,initial-scale=1">' +
  '<title>Mất mạng</title>' +
  '<body style="font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;' +
  'background:#0f172a;color:#fff;display:flex;min-height:100vh;margin:0;' +
  'align-items:center;justify-content:center;text-align:center;padding:24px">' +
  '<div><div style="font-size:48px">📶</div><h2>Mất kết nối mạng</h2>' +
  '<p style="opacity:.8">Kiểm tra 3G/4G hoặc wifi rồi mở lại ứng dụng bán hàng.</p>' +
  '<button onclick="location.reload()" style="margin-top:8px;padding:10px 20px;border:0;' +
  'border-radius:8px;background:#0096be;color:#fff;font-size:15px">Thử lại</button></div></body></html>';

self.addEventListener('install', function () {
  self.skipWaiting();
});

self.addEventListener('activate', function (event) {
  event.waitUntil((async function () {
    var keys = await caches.keys();
    await Promise.all(keys.map(function (k) {
      return k === CACHE ? null : caches.delete(k);
    }));
    await self.clients.claim();
  })());
});

self.addEventListener('fetch', function (event) {
  var req = event.request;
  if (req.method !== 'GET') return;

  var url;
  try { url = new URL(req.url); } catch (e) { return; }
  if (url.origin !== self.location.origin) return;

  if (req.mode === 'navigate') {
    event.respondWith((async function () {
      try {
        return await fetch(req);
      } catch (err) {
        return new Response(OFFLINE_HTML, {
          status: 503,
          headers: { 'Content-Type': 'text/html; charset=utf-8' }
        });
      }
    })());
    return;
  }

  if (url.pathname.indexOf(ASSET_MARKER) !== -1) {
    event.respondWith((async function () {
      var cache = await caches.open(CACHE);
      var hit = await cache.match(req);
      if (hit) return hit;
      try {
        var res = await fetch(req);
        if (res && res.status === 200 && res.type === 'basic') {
          cache.put(req, res.clone());
        }
        return res;
      } catch (err) {
        return hit || Response.error();
      }
    })());
  }
});
