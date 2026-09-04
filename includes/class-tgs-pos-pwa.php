<?php

/**
 * PWA cho màn bán hàng TGS POS.
 *
 * Mục tiêu: nhân viên "Thêm vào màn hình chính" để có app riêng — icon, toàn
 * màn hình, không thanh địa chỉ — mà KHÔNG cần cài .apk / .ipa.
 *
 * ── QUAN TRỌNG: KHÔNG PHỤC VỤ QUA PHP ────────────────────────────────────────
 *
 * Bản trước phục vụ manifest + service worker qua endpoint động
 * (?tgs_pos_pwa=...). Mỗi lượt xem trang POS trình duyệt gọi thêm 2 request đó,
 * mỗi cái là một lần bootstrap WordPress đầy đủ. Ở quy mô 70+ shop × PC + điện
 * thoại lúc cao điểm -> gấp ~3 lần số request PHP -> RAM cạn -> swap -> cả server
 * ì -> dbDelta của plugin khác dồn thành bão metadata lock.
 *
 * NAY: manifest + service worker là FILE TĨNH trong assets/pwa/. Web server
 * phục vụ thẳng, 0 PHP, 0 bootstrap. Class này chỉ còn IN THẺ <head> (tĩnh) +
 * mấy đoạn JS phía client (nút cài, đệm nút lùi).
 *
 * File tĩnh:
 *   assets/pwa/manifest.webmanifest
 *   assets/pwa/pos-sw.js
 *   assets/pwa/.htaccess         (đặt header Service-Worker-Allowed: / cho Apache)
 */

defined('ABSPATH') || exit;

class TGS_POS_PWA
{
    const THEME_COLOR = '#0096be';
    const BG_COLOR = '#0f172a';

    /**
     * Giữ để bizgpt-pos.php gọi mà không lỗi. Không còn hook nào — mọi thứ tĩnh,
     * thẻ <head> do template gọi thẳng print_head_tags().
     */
    public static function register()
    {
    }

    /* ------------------------------------------------------------------ */
    /* Thẻ <head> — gọi từ template pos-layout-tailwind.php               */
    /* ------------------------------------------------------------------ */

    public static function print_head_tags()
    {
        // .json (không phải .webmanifest) để NGINX phục vụ đúng Content-Type
        // application/json sẵn — Chrome chấp nhận cho manifest.
        $manifest_url = esc_url(TMDPOS_PLUGIN_URL . 'assets/pwa/manifest.json');
        $sw_url       = esc_url(TMDPOS_PLUGIN_URL . 'assets/pwa/pos-sw.js');
        $apple_icon   = esc_url(self::asset('icon-apple.png'));
        $theme        = esc_attr(self::THEME_COLOR);

        echo "\n    <!-- TGS POS PWA (tĩnh — không đụng PHP) -->\n";
        echo '    <link rel="manifest" href="' . $manifest_url . '">' . "\n";
        echo '    <meta name="theme-color" content="' . $theme . '">' . "\n";
        echo '    <meta name="mobile-web-app-capable" content="yes">' . "\n";
        echo '    <link rel="apple-touch-icon" href="' . $apple_icon . '">' . "\n";
        echo '    <script>' . "\n";
        echo '    if ("serviceWorker" in navigator) {' . "\n";
        echo '        window.addEventListener("load", function () {' . "\n";
        // scope "/" cần header Service-Worker-Allowed: / (assets/pwa/.htaccess lo
        // cho Apache). Nếu web server không nhận header thì register bị từ chối,
        // .catch nuốt -> không có SW, manifest vẫn cho "Thêm vào MH chính".
        echo '            navigator.serviceWorker.register("' . esc_js($sw_url) . '", { scope: "/" })' . "\n";
        echo '                .catch(function () {' . "\n";
        echo '                    navigator.serviceWorker.register("' . esc_js($sw_url) . '").catch(function () {});' . "\n";
        echo '                });' . "\n";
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
                var mm = window.matchMedia;
                if (mm && (
                    mm('(display-mode: standalone)').matches ||
                    mm('(display-mode: minimal-ui)').matches ||
                    mm('(display-mode: fullscreen)').matches ||
                    mm('(display-mode: window-controls-overlay)').matches ||
                    mm('(display-mode: tabbed)').matches
                )) return true;
                return window.navigator.standalone === true ||
                    (document.referrer || '').indexOf('android-app://') === 0;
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
            btn = document.createElement('div');
            btn.id = 'tgs-pwa-install';

            if (isDesktop) {
                // PC: icon tròn nhỏ 40px, góc dưới-trái, NGAY CẠNH nút ⟳ tải lại
                // (nút đó ở left:14px). Không chữ, không che diện tích.
                btn.title = 'Cài phần mềm bán hàng lên máy';
                btn.style.cssText = 'position:fixed;left:62px;bottom:14px;z-index:2147483000;' +
                    'width:40px;height:40px;display:flex;align-items:center;justify-content:center;' +
                    'background:#0096be;color:#fff;border-radius:50%;font-size:20px;line-height:1;' +
                    'cursor:pointer;box-shadow:0 4px 14px rgba(0,0,0,.28);';
                btn.textContent = '💻';
            } else {
                // Điện thoại: giữ dạng viên thuốc có chữ + nút ×.
                btn.style.cssText = 'position:fixed;right:16px;bottom:84px;z-index:2147483000;' +
                    'display:flex;align-items:center;gap:8px;background:#0096be;color:#fff;' +
                    'padding:11px 14px;border-radius:26px;font-size:14px;font-weight:600;' +
                    'box-shadow:0 6px 18px rgba(0,0,0,.28);cursor:pointer;max-width:86vw;' +
                    'font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif';
                btn.innerHTML =
                    '<span style="font-size:18px;line-height:1">📲</span>' +
                    '<span>Cài ứng dụng</span>' +
                    '<span data-x title="Để sau" style="margin-left:4px;opacity:.85;font-size:18px;' +
                    'line-height:1;padding:0 2px">×</span>';
            }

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
        }
    })();
    </script>
JS;
        echo "\n";
    }

    /**
     * "Đệm" cho nút Lùi của điện thoại khi chạy dạng app đã cài (standalone).
     *
     *   - Nút lùi lần 1 khi đang mở modal/offcanvas  -> đóng modal đó.
     *   - Nút lùi khi không có gì mở                  -> "Bấm lùi lần nữa để
     *     thoát", chỉ lần bấm thứ 2 trong 2 giây mới thật sự thoát.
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
            if (closeTopLayer()) { pushGuard(); return; }

            if (allowExit) { return; }

            var now = Date.now();
            if (now - lastHintAt < 2000) {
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
        $path = TMDPOS_PLUGIN_PATH . 'assets/pwa/' . $file;
        if (is_file($path)) {
            $url .= '?v=' . filemtime($path);
        }
        return $url;
    }
}
