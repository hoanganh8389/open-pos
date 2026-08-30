<?php

/**
 * PWA cho màn bán hàng TGS POS.
 *
 * Mục tiêu: các chị thêm được "ứng dụng" vào màn hình chính điện thoại — icon
 * riêng, mở toàn màn hình, không thanh địa chỉ — mà KHÔNG cần cài file .apk /
 * .ipa. Mỗi shop một link nên chỉ cần "Thêm vào màn hình chính" ngay tại trang
 * shop mình là icon tự ghim đúng link đó.
 *
 * Cách phục vụ:
 *   <home_url>/?tgs_pos_pwa=manifest  -> application/manifest+json (theo từng site)
 *   <home_url>/?tgs_pos_pwa=sw        -> service worker (text/javascript)
 *
 * KHÔNG dùng add_rewrite_rule (tránh flush rewrite trên 650 site). Chỉ bắt
 * query ?tgs_pos_pwa ở template_redirect, tự in header rồi exit.
 *
 * Service worker cố tình KHÔNG cache HTML/AJAX — app luôn tải bản mới nhất từ
 * server, SW chỉ tăng tốc file tĩnh và hiện thông báo khi mất mạng. Nhờ vậy
 * không bao giờ có chuyện "app kẹt bản cũ trong cache" ở 650 site. Muốn ép cập
 * nhật SW: tăng self::SW_VER.
 */

defined('ABSPATH') || exit;

class TGS_POS_PWA
{
    /** Tăng số này khi cần ép mọi máy nạp lại service worker. */
    const SW_VER = '1';

    const THEME_COLOR = '#0096be';
    const BG_COLOR = '#0f172a';

    public static function register()
    {
        add_action('template_redirect', array(__CLASS__, 'maybe_serve'), 0);
    }

    /* ------------------------------------------------------------------ */
    /* Phục vụ manifest / service worker                                  */
    /* ------------------------------------------------------------------ */

    public static function maybe_serve()
    {
        if (!isset($_GET['tgs_pos_pwa'])) {
            return;
        }

        $what = sanitize_key(wp_unslash($_GET['tgs_pos_pwa']));

        if ($what === 'manifest') {
            self::serve_manifest();
        } elseif ($what === 'sw') {
            self::serve_service_worker();
        } elseif ($what === 'sites') {
            self::serve_sites_directory();
        } else {
            status_header(404);
        }
        exit;
    }

    /**
     * Danh bạ cửa hàng cho app Android: mọi site có mã website (wp_blogs.tgs_site_code).
     * App gọi 1 lần ở màn hình đầu để nhân viên gõ tên/mã shop mà chọn, khỏi phải
     * biết link. Kết quả cache 1 giờ (transient) vì 650 lần đọc blogname khá nặng.
     *
     *   <bất kỳ site nào>/?tgs_pos_pwa=sites[&key=...]
     *
     * Bảo vệ tuỳ chọn: đặt hằng TGS_POS_PWA_SITES_KEY trong wp-config.php để bắt
     * buộc query ?key= trùng khớp. Không đặt thì endpoint mở (chỉ lộ tên + link
     * shop, vốn nhân viên đã biết).
     */
    protected static function serve_sites_directory()
    {
        status_header(200);
        header('Content-Type: application/json; charset=utf-8');
        header('Access-Control-Allow-Origin: *');

        if (defined('TGS_POS_PWA_SITES_KEY') && TGS_POS_PWA_SITES_KEY !== '') {
            $given = isset($_GET['key']) ? (string) wp_unslash($_GET['key']) : '';
            if (!hash_equals((string) TGS_POS_PWA_SITES_KEY, $given)) {
                status_header(403);
                echo wp_json_encode(array('error' => 'forbidden'));
                return;
            }
        }

        if (!is_multisite()) {
            // Cài 1 site: trả về chính nó cho app đỡ phải rẽ nhánh.
            header('Cache-Control: public, max-age=3600');
            echo wp_json_encode(array(
                'generated_at' => gmdate('c'),
                'count'        => 1,
                'shops'        => array(array(
                    'code' => '',
                    'name' => wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
                    'url'  => home_url('/pos/'),
                )),
            ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            return;
        }

        $cache_key = 'tgs_pos_pwa_sites_v1';
        $payload = get_site_transient($cache_key);

        if (!is_array($payload)) {
            $payload = self::build_sites_directory();
            set_site_transient($cache_key, $payload, HOUR_IN_SECONDS);
        }

        header('Cache-Control: public, max-age=1800');
        echo wp_json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    protected static function build_sites_directory()
    {
        global $wpdb;

        $shops = array();

        $has_col = $wpdb->get_var(
            $wpdb->prepare("SHOW COLUMNS FROM `{$wpdb->blogs}` LIKE %s", 'tgs_site_code')
        );

        if ($has_col) {
            $rows = $wpdb->get_results(
                "SELECT blog_id, tgs_site_code
                   FROM `{$wpdb->blogs}`
                  WHERE tgs_site_code IS NOT NULL AND tgs_site_code <> ''
                    AND archived = '0' AND deleted = '0' AND spam = '0'
               ORDER BY tgs_site_code + 0, tgs_site_code"
            );

            foreach ((array) $rows as $row) {
                $blog_id = (int) $row->blog_id;
                $name = get_blog_option($blog_id, 'blogname', '');
                $shops[] = array(
                    'code' => (string) $row->tgs_site_code,
                    'name' => wp_specialchars_decode((string) $name, ENT_QUOTES),
                    'url'  => get_home_url($blog_id, '/pos/'),
                );
            }
        }

        return array(
            'generated_at' => gmdate('c'),
            'count'        => count($shops),
            'shops'        => $shops,
        );
    }

    protected static function serve_manifest()
    {
        $name = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        if ($name === '') {
            $name = 'TGS POS';
        }

        $manifest = array(
            'id'               => home_url('/pos'),
            'name'             => $name . ' — Bán hàng',
            'short_name'       => self::clip($name, 18),
            'description'      => 'Màn hình bán hàng ' . $name,
            'lang'             => 'vi',
            'dir'              => 'ltr',
            'start_url'        => home_url('/pos/?src=pwa'),
            'scope'            => self::site_path(),
            'display'          => 'standalone',
            'display_override' => array('standalone', 'minimal-ui'),
            'orientation'      => 'portrait',
            'background_color' => self::BG_COLOR,
            'theme_color'      => self::THEME_COLOR,
            // Mở lại app đã có sẵn thay vì bật cửa sổ mới.
            'launch_handler'   => array('client_mode' => 'focus-existing'),
            // Link tới màn bán hàng (bấm từ Zalo, shortcut, email…) mở thẳng
            // bằng app đã cài, không mở tab trình duyệt.
            'handle_links'     => 'preferred',
            'icons'            => array(
                array(
                    'src'     => self::asset('icon-192.png'),
                    'sizes'   => '192x192',
                    'type'    => 'image/png',
                    'purpose' => 'any',
                ),
                array(
                    'src'     => self::asset('icon-512.png'),
                    'sizes'   => '512x512',
                    'type'    => 'image/png',
                    'purpose' => 'any',
                ),
                array(
                    'src'     => self::asset('icon-maskable.png'),
                    'sizes'   => '512x512',
                    'type'    => 'image/png',
                    'purpose' => 'maskable',
                ),
            ),
        );

        status_header(200);
        header('Content-Type: application/manifest+json; charset=utf-8');
        // Revalidate mỗi lần: shop đổi tên thì icon/label cập nhật theo, mà
        // request rất nhẹ (một mảng, không truy vấn DB).
        header('Cache-Control: no-cache');
        echo wp_json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    protected static function serve_service_worker()
    {
        $version = 'tgs-pos-' . self::SW_VER . '-' . (defined('TMDPOS_PLUGIN_VERSION') ? TMDPOS_PLUGIN_VERSION : '0');
        $assets_marker = '/plugins/tgs_pos/assets/';
        $offline_html = '<!doctype html><html lang="vi"><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Mất mạng</title>'
            . '<body style="font-family:system-ui,sans-serif;background:' . self::BG_COLOR . ';color:#fff;'
            . 'display:flex;min-height:100vh;margin:0;align-items:center;justify-content:center;text-align:center;padding:24px">'
            . '<div><div style="font-size:48px">📶</div><h2>Mất kết nối mạng</h2>'
            . '<p style="opacity:.8">Kiểm tra 3G/4G hoặc wifi rồi mở lại ứng dụng bán hàng.</p>'
            . '<button onclick="location.reload()" style="margin-top:8px;padding:10px 20px;border:0;border-radius:8px;'
            . 'background:' . self::THEME_COLOR . ';color:#fff;font-size:15px">Thử lại</button></div></body></html>';

        status_header(200);
        header('Content-Type: text/javascript; charset=utf-8');
        header('Service-Worker-Allowed: ' . self::site_path());
        header('Cache-Control: no-cache, no-store, must-revalidate');

        $v = wp_json_encode($version);
        $marker = wp_json_encode($assets_marker);
        $offline = wp_json_encode($offline_html);

        echo <<<JS
/* TGS POS service worker — sinh động theo từng site. Không sửa tay ở đây;
   nội dung do class-tgs-pos-pwa.php in ra. */
'use strict';
var CACHE = {$v};
var ASSET_MARKER = {$marker};
var OFFLINE_HTML = {$offline};

self.addEventListener('install', function (event) {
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

self.addEventListener('message', function (event) {
  if (event.data === 'tgs-pos-sw-skip-waiting') self.skipWaiting();
});

self.addEventListener('fetch', function (event) {
  var req = event.request;
  if (req.method !== 'GET') return;

  var url;
  try { url = new URL(req.url); } catch (e) { return; }
  if (url.origin !== self.location.origin) return;

  // Điều hướng trang (mở app) -> LUÔN đi mạng để lấy bản mới nhất.
  // Mất mạng thì hiện trang thông báo, KHÔNG trả HTML cũ trong cache.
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

  // File tĩnh của plugin POS -> cache-first (URL đã có ?ver= nên an toàn).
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

  // Mọi thứ còn lại (AJAX, ảnh sản phẩm, API...) -> để trình duyệt tự lo.
});
JS;
    }

    /* ------------------------------------------------------------------ */
    /* Thẻ <head> — gọi từ template pos-layout-tailwind.php               */
    /* ------------------------------------------------------------------ */

    public static function print_head_tags()
    {
        $manifest_url = esc_url(home_url('/?tgs_pos_pwa=manifest'));
        $sw_url       = esc_url(home_url('/?tgs_pos_pwa=sw'));
        $scope        = esc_js(self::site_path());
        $apple_icon   = esc_url(self::asset('icon-apple.png'));
        $theme        = esc_attr(self::THEME_COLOR);

        echo "\n    <!-- TGS POS PWA -->\n";
        echo '    <link rel="manifest" href="' . $manifest_url . '">' . "\n";
        echo '    <meta name="theme-color" content="' . $theme . '">' . "\n";
        echo '    <meta name="mobile-web-app-capable" content="yes">' . "\n";
        echo '    <link rel="apple-touch-icon" href="' . $apple_icon . '">' . "\n";
        echo '    <script>' . "\n";
        echo '    if ("serviceWorker" in navigator) {' . "\n";
        echo '        window.addEventListener("load", function () {' . "\n";
        echo '            navigator.serviceWorker.register("' . esc_js($sw_url) . '", { scope: "' . $scope . '" })' . "\n";
        echo '                .then(function (reg) { reg.update(); })' . "\n";
        echo '                .catch(function () {});' . "\n";
        echo '        });' . "\n";
        echo '    }' . "\n";
        echo '    </script>' . "\n";

        self::print_back_guard();
        self::print_install_ui();
    }

    /**
     * Lời mời "Cài ứng dụng" nổi ở góc màn bán hàng.
     *
     *  - PC (Chrome/Edge) + Android/Chrome: bắt beforeinstallprompt -> bấm nút
     *    là gọi thẳng hộp thoại cài đặt của trình duyệt. Cài xong (PC) hiện nhắc
     *    "chuột phải ở Taskbar -> Ghim".
     *  - iPhone/Safari: không có API cài -> bấm nút mở hướng dẫn Chia sẻ ->
     *    Thêm vào MH chính. PC không bắt được sự kiện thì cũng mở hướng dẫn.
     *  - Bấm × : ẩn đến hết phiên trình duyệt (lần vào sau lại mời tiếp).
     *  - Đã cài thật (standalone / appinstalled): thôi hẳn, không mời nữa.
     */
    protected static function print_install_ui()
    {
        echo <<<'JS'
    <script>
    (function () {
        function standalone() {
            try {
                return (window.matchMedia &&
                    window.matchMedia('(display-mode: standalone)').matches) ||
                    window.navigator.standalone === true;
            } catch (e) { return false; }
        }
        if (standalone()) return;

        var SESSION_KEY = 'tgs_pwa_install_hidden';

        var ua = navigator.userAgent || '';
        var isIOS = /iphone|ipad|ipod/i.test(ua) ||
            (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        var isSafari = /safari/i.test(ua) && !/crios|fxios|edgios|edga|opr\//i.test(ua);
        var isDesktop = !isIOS && !/android|mobile/i.test(ua);

        // Điện thoại: cho bấm × ẩn đến hết phiên. PC: không lưu cờ nào cả — cứ
        // CHƯA cài là hiện (dựa vào beforeinstallprompt, sự kiện này chỉ bắn khi
        // app chưa được cài; gỡ app xong vào lại là nó bắn tiếp -> nút quay lại).
        if (!isDesktop) {
            try { if (sessionStorage.getItem(SESSION_KEY) === '1') return; } catch (e) {}
        }

        var deferredPrompt = null;
        var btn = null;
        var bipFired = false;
        var installedThisSession = false;

        function removeButton() {
            if (btn) { btn.remove(); btn = null; }
        }
        function hideForSession() {
            try { sessionStorage.setItem(SESSION_KEY, '1'); } catch (e) {}
            removeButton();
        }

        function makeButton() {
            if (btn) return btn;
            var label = isDesktop ? 'Cài phần mềm bán hàng lên máy' : 'Cài ứng dụng';
            btn = document.createElement('div');
            btn.id = 'tgs-pwa-install';
            btn.style.cssText = 'position:fixed;right:16px;bottom:' + (isDesktop ? '16px' : '84px') +
                ';z-index:2147483000;display:flex;align-items:center;gap:8px;background:#0096be;' +
                'color:#fff;padding:11px 14px;border-radius:26px;font-size:14px;font-weight:600;' +
                'box-shadow:0 6px 18px rgba(0,0,0,.28);cursor:pointer;max-width:86vw;' +
                'font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif';
            btn.innerHTML =
                '<span style="font-size:18px;line-height:1">' + (isDesktop ? '💻' : '📲') + '</span>' +
                '<span>' + label + '</span>' +
                (isDesktop ? '' :
                    '<span data-x title="Để sau" style="margin-left:4px;opacity:.85;font-size:18px;' +
                    'line-height:1;padding:0 2px">×</span>');
            (document.body || document.documentElement).appendChild(btn);
            btn.addEventListener('click', function (e) {
                if (e.target && e.target.hasAttribute('data-x')) { hideForSession(); return; }
                onClick();
            });
            return btn;
        }

        function onClick() {
            if (deferredPrompt) {
                deferredPrompt.prompt();
                deferredPrompt.userChoice.then(function (res) {
                    deferredPrompt = null;
                    if (res && res.outcome === 'accepted') {
                        removeButton();
                    } else if (!isDesktop) {
                        hideForSession();
                    }
                    // PC từ chối: giữ nút, lần sau bấm lại được.
                });
            } else if (isIOS) {
                showHelp('ios');
            } else if (isDesktop) {
                showHelp('desktop');
            }
        }

        function showHelp(kind) {
            var inner = kind === 'openapp'
                ? '<div style="font-weight:700;font-size:16px;margin-bottom:10px">Mở bằng ứng dụng đã cài</div>' +
                  '<div>Cách 1: bấm nút <b>Mở trong ứng dụng</b> ở <b>thanh địa chỉ</b> của trình duyệt.</div>' +
                  '<div style="margin-top:8px">Cách 2: mở bằng <b>icon trên Taskbar / Start Menu</b> ' +
                  '(gõ "Bán hàng" ở ô tìm kiếm Windows).</div>' +
                  '<div style="margin-top:8px;color:#6b7280">Trang web không tự bật app hộ được — ' +
                  'nên dùng icon cho nhanh, hoặc đặt app tự khởi động khi bật máy.</div>'
                : kind === 'ios'
                ? '<div style="font-weight:700;font-size:16px;margin-bottom:10px">Cài lên màn hình chính (iPhone)</div>' +
                  '<div>1. Mở bằng <b>Safari</b> (không phải Zalo/Chrome).</div>' +
                  '<div>2. Bấm nút <b>Chia sẻ</b> ↑ ở thanh dưới.</div>' +
                  '<div>3. Chọn <b>Thêm vào Màn hình chính</b> → <b>Thêm</b>.</div>'
                : '<div style="font-weight:700;font-size:16px;margin-bottom:10px">Cài lên máy tính</div>' +
                  '<div>Nhìn lên <b>thanh địa chỉ</b>, bấm biểu tượng <b>Cài đặt</b> ' +
                  '(hình màn hình có mũi tên ⤓ / dấu ⊕) ở cuối ô địa chỉ → <b>Cài đặt</b>.</div>' +
                  '<div style="margin-top:8px">Hoặc menu <b>⋮</b> → <b>Cài ứng dụng này…</b></div>' +
                  '<div style="margin-top:8px;color:#6b7280">Cài xong: chuột phải biểu tượng dưới ' +
                  '<b>thanh Taskbar</b> → <b>Ghim vào Taskbar</b>.</div>';
            var wrap = document.createElement('div');
            wrap.style.cssText = 'position:fixed;inset:0;z-index:2147483600;background:rgba(0,0,0,.5);' +
                'display:flex;align-items:center;justify-content:center;padding:16px;' +
                'font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif';
            wrap.innerHTML = '<div style="background:#fff;color:#111827;width:100%;max-width:460px;' +
                'border-radius:16px;padding:22px;font-size:15px;line-height:1.6">' + inner +
                '<button type="button" style="margin-top:16px;width:100%;padding:11px;border:0;' +
                'border-radius:10px;background:#0096be;color:#fff;font-size:15px;font-weight:600">Đã hiểu</button></div>';
            wrap.addEventListener('click', function (e) {
                if (e.target === wrap || e.target.tagName === 'BUTTON') wrap.remove();
            });
            (document.body || document.documentElement).appendChild(wrap);
        }

        function pinToast() {
            if (!isDesktop) return;
            var t = document.createElement('div');
            t.style.cssText = 'position:fixed;left:50%;bottom:24px;transform:translateX(-50%);' +
                'background:#111827;color:#fff;padding:12px 18px;border-radius:12px;font-size:14px;' +
                'max-width:90vw;z-index:2147483600;box-shadow:0 8px 24px rgba(0,0,0,.3);' +
                'font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif';
            t.textContent = 'Đã cài xong! Chuột phải biểu tượng dưới thanh Taskbar → "Ghim vào Taskbar".';
            (document.body || document.documentElement).appendChild(t);
            setTimeout(function () { t.style.transition = 'opacity .4s'; t.style.opacity = '0'; }, 6000);
            setTimeout(function () { t.remove(); }, 6600);
        }

        function onReady(fn) {
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', fn);
            } else {
                fn();
            }
        }

        // CHƯA cài + cài được -> Chrome/Edge bắn beforeinstallprompt. Bắt được
        // là hiện nút. (Gỡ app xong vào lại -> nó bắn tiếp -> nút quay lại.)
        window.addEventListener('beforeinstallprompt', function (e) {
            e.preventDefault();
            deferredPrompt = e;
            bipFired = true;
            if (!installedThisSession) onReady(makeButton);
        });

        window.addEventListener('appinstalled', function () {
            installedThisSession = true;
            removeButton();
            pinToast();
        });

        // iOS Safari: không có beforeinstallprompt -> luôn hiện nút hướng dẫn
        // (đã loại trường hợp đang chạy dạng app ở đầu hàm).
        if (isIOS && isSafari) {
            onReady(makeButton);
            return;
        }

        if (!isDesktop) return;

        // Đã cài + đang mở bằng TAB trình duyệt -> nhắc mở bằng app cho gọn.
        function openInAppHint() {
            try { if (sessionStorage.getItem('tgs_pwa_openhint') === '1') return; } catch (e) {}
            var h = document.createElement('div');
            h.style.cssText = 'position:fixed;right:16px;bottom:16px;z-index:2147483000;' +
                'display:flex;align-items:center;gap:8px;background:#111827;color:#fff;' +
                'padding:11px 14px;border-radius:26px;font-size:14px;font-weight:600;cursor:pointer;' +
                'box-shadow:0 6px 18px rgba(0,0,0,.28);max-width:86vw;' +
                'font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif';
            h.innerHTML = '<span style="font-size:16px">▶</span><span>Mở bằng ứng dụng đã cài</span>' +
                '<span data-x style="margin-left:4px;opacity:.85;font-size:18px;line-height:1;padding:0 2px">×</span>';
            h.addEventListener('click', function (e) {
                try { sessionStorage.setItem('tgs_pwa_openhint', '1'); } catch (err) {}
                h.remove();
                if (e.target && e.target.hasAttribute('data-x')) return;
                showHelp('openapp');
            });
            (document.body || document.documentElement).appendChild(h);
        }

        // PC: chỉ hiện nút CÀI khi chắc chắn CHƯA cài. Không tra được thì thôi,
        // KHÔNG hiện (tránh làm phiền máy đã cài — lỗi bạn gặp).
        function decideDesktop() {
            if (bipFired || installedThisSession || btn) return;
            if (!navigator.getInstalledRelatedApps) return;
            navigator.getInstalledRelatedApps().then(function (apps) {
                if (bipFired || installedThisSession) return;
                if (apps && apps.length) {
                    onReady(openInAppHint);
                } else {
                    onReady(makeButton);
                }
            }).catch(function () {});
        }
        setTimeout(decideDesktop, 3000);
    })();
    </script>
JS;
        echo "\n";
    }

    /**
     * "Đệm" cho nút Lùi của điện thoại khi chạy dạng app đã cài (standalone).
     *
     * Mặc định: PWA hết lịch sử trang -> nút lùi đóng luôn app, mở lại phải vào
     * từ đầu. Ở đây:
     *   - Nút lùi lần 1 khi đang mở modal/offcanvas  -> đóng modal đó.
     *   - Nút lùi khi không có gì mở                  -> hiện "Bấm lùi lần nữa
     *     để thoát", chỉ lần bấm thứ 2 trong 2 giây mới thật sự thoát.
     * Chạy trong trình duyệt thường (tab) thì KHÔNG can thiệp gì.
     */
    protected static function print_back_guard()
    {
        echo <<<'JS'
    <script>
    (function () {
        var standalone = false;
        try {
            standalone = (window.matchMedia &&
                window.matchMedia('(display-mode: standalone)').matches) ||
                window.navigator.standalone === true;
        } catch (e) {}
        if (!standalone) return;

        var lastHintAt = 0;

        function pushGuard() {
            try { history.pushState({ tgsBackGuard: 1 }, ''); } catch (e) {}
        }

        function toast(msg) {
            var t = document.getElementById('tgs-back-toast');
            if (!t) {
                t = document.createElement('div');
                t.id = 'tgs-back-toast';
                t.style.cssText = 'position:fixed;left:50%;bottom:30px;transform:translateX(-50%);' +
                    'background:rgba(17,24,39,.92);color:#fff;padding:10px 18px;border-radius:22px;' +
                    'font-size:14px;z-index:2147483647;pointer-events:none;transition:opacity .3s;';
                (document.body || document.documentElement).appendChild(t);
            }
            t.textContent = msg;
            t.style.opacity = '1';
            clearTimeout(t._hideTimer);
            t._hideTimer = setTimeout(function () { t.style.opacity = '0'; }, 1600);
        }

        function closeTopLayer() {
            var el = document.querySelector('.modal.show, .offcanvas.show');
            if (!el) return false;
            try {
                if (window.bootstrap) {
                    var inst = null;
                    if (el.classList.contains('offcanvas') && bootstrap.Offcanvas) {
                        inst = bootstrap.Offcanvas.getInstance(el);
                    } else if (bootstrap.Modal) {
                        inst = bootstrap.Modal.getInstance(el);
                    }
                    if (inst) { inst.hide(); return true; }
                }
                el.classList.remove('show');
                el.style.display = 'none';
            } catch (e) {}
            return true;
        }

        var allowExit = false;

        function onPop() {
            // Nút lùi đóng modal/offcanvas đang mở trước tiên.
            if (closeTopLayer()) { pushGuard(); return; }

            if (allowExit) {
                // Đã cho phép thoát -> KHÔNG nạp lại đệm, để nút lùi đi tiếp.
                return;
            }

            var now = Date.now();
            if (now - lastHintAt < 2000) {
                // Bấm lùi lần 2 trong 2 giây -> cho thoát.
                allowExit = true;
                try { history.back(); } catch (e) {}
                return;
            }
            lastHintAt = now;
            pushGuard();
            toast('Bấm lùi lần nữa để thoát');
        }

        function arm() {
            pushGuard();
            window.addEventListener('popstate', onPop);
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', arm);
        } else {
            arm();
        }
    })();
    </script>
JS;
        echo "\n";
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                            */
    /* ------------------------------------------------------------------ */

    protected static function asset($file)
    {
        $file = ltrim($file, '/');
        $url  = TMDPOS_PLUGIN_URL . 'assets/pwa/' . $file;
        // Gắn ?v=mtime để thay file logo là icon tự cập nhật, không kẹt cache
        // trình duyệt hay service worker (SW cache-first cho /assets/).
        $path = TMDPOS_PLUGIN_PATH . 'assets/pwa/' . $file;
        if (is_file($path)) {
            $url .= '?v=' . filemtime($path);
        }
        return $url;
    }

    /** Đường dẫn gốc của site hiện tại: '/' hoặc '/shopX/' với multisite thư mục. */
    protected static function site_path()
    {
        $path = wp_parse_url(home_url('/'), PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return '/';
        }
        return trailingslashit($path);
    }

    protected static function clip($text, $len)
    {
        $text = trim(wp_strip_all_tags((string) $text));
        if (function_exists('mb_substr')) {
            return mb_substr($text, 0, $len);
        }
        return substr($text, 0, $len);
    }
}
