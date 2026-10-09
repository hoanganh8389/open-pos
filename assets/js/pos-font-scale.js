/**
 * CỠ CHỮ & PHÔNG CHỮ POS — lưu THEO MÁY (localStorage), áp cho mọi trang POS.
 *
 * - Cỡ chữ = CSS zoom trên <html> của trang NGOÀI CÙNG (phóng to cả giao diện cùng tỉ lệ, như
 *   Ctrl+ của trình duyệt). Trang con trong iframe (tab báo cáo / modal) KHÔNG zoom lại: Chrome
 *   tự truyền zoom của trang cha vào iframe (tránh phóng 2 lần).
 * - CSS zoom làm đơn vị vh/vw bị nhân theo -> khung 100vh tràn màn hình. Bù lại bằng cách chia
 *   số vh/vw trong stylesheet + style inline cho hệ số zoom (giữ bản gốc để đổi cỡ trực tiếp).
 * - Phông chữ / chữ đậm áp ở MỌI trang (kể cả iframe), chừa các phông icon.
 * Đổi ở trang Cài đặt -> sự kiện 'storage' báo các trang khác áp ngay, không cần tải lại.
 */
(function () {
    if (window.tgsPosFont) { return; }
    // KHÔNG đặt tên bắt đầu 'tgs_pos_': nút debug "Reset POS Cache" (pos-debug-cache-reset.js) xóa mọi key
    // tiền tố đó và ở chế độ no-cache còn CHẶN ghi -> cài đặt cỡ chữ không lưu được.
    var KEY = 'tgsfont_pos_v1';
    var FONTS = {
        'default': { label: 'Mặc định', css: '' },
        'roboto': { label: 'Roboto', css: "'Roboto', Arial, sans-serif", g: 'Roboto:wght@400;500;700' },
        'bevn': { label: 'Be Vietnam Pro', css: "'Be Vietnam Pro', Arial, sans-serif", g: 'Be+Vietnam+Pro:wght@400;500;700' },
        'arial': { label: 'Arial', css: 'Arial, Helvetica, sans-serif' },
        'tahoma': { label: 'Tahoma', css: 'Tahoma, Verdana, sans-serif' }
    };
    var SCALES = [0.9, 1, 1.1, 1.25, 1.4];
    // Điện thoại / máy tính bảng (giao diện chạm riêng) KHÔNG áp cỡ chữ, phông, chữ đậm — chỉ máy tính.
    var UA = navigator.userAgent || '';
    var isMobile = /Android|iPhone|iPad|iPod|Mobile|Tablet|Silk|Kindle/i.test(UA) ||
        (/Macintosh/.test(UA) && navigator.maxTouchPoints > 1); // iPad đời mới báo là Mac
    var isTop = true;
    try { isTop = window.self === window.top; } catch (e) { isTop = false; }

    function get() {
        var s = { scale: 1, family: 'default', bold: false };
        try {
            var v = JSON.parse(localStorage.getItem(KEY) || localStorage.getItem('tgs_pos_font_v1') || '{}');
            if (SCALES.indexOf(+v.scale) >= 0) { s.scale = +v.scale; }
            if (FONTS[v.family]) { s.family = v.family; }
            s.bold = !!v.bold;
        } catch (e) { }
        return s;
    }

    // ---- Bù vh/vw khi zoom ----
    var zoom = 1;
    var ruleOrig = new WeakMap();
    var RX = /(-?\d*\.?\d+)(d|s|l)?(vh|vw|vmin|vmax)\b/g;
    function fix(v) { return v.replace(RX, function (m, n, p, u) { return +(n / zoom).toFixed(4) + (p || '') + u; }); }

    function patchRules(rules) {
        for (var i = 0; i < rules.length; i++) {
            var r = rules[i];
            if (r.cssRules && !r.style) { patchRules(r.cssRules); continue; }
            if (!r.style) { continue; }
            var orig = ruleOrig.get(r);
            if (!orig) {
                orig = null;
                for (var j = 0; j < r.style.length; j++) {
                    var p = r.style[j], val = r.style.getPropertyValue(p);
                    if (/v(h|w|min|max)\b/.test(val)) { (orig = orig || {})[p] = [val, r.style.getPropertyPriority(p)]; }
                }
                ruleOrig.set(r, orig || false);
            }
            if (orig) {
                for (var k in orig) { r.style.setProperty(k, zoom === 1 ? orig[k][0] : fix(orig[k][0]), orig[k][1]); }
            }
        }
    }
    function patchSheets() {
        for (var i = 0; i < document.styleSheets.length; i++) {
            var rules = null;
            try { rules = document.styleSheets[i].cssRules; } catch (e) { continue; } // khác domain (Google Fonts)
            if (rules) { patchRules(rules); }
        }
    }
    function patchInline(root) {
        var els = (root || document).querySelectorAll ? (root || document).querySelectorAll('[style*="vh"],[style*="vw"],[style*="vmin"],[style*="vmax"]') : [];
        for (var i = 0; i < els.length; i++) {
            var el = els[i];
            if (el.dataset.tgsVhOrig === undefined) {
                if (zoom === 1) { continue; }
                el.dataset.tgsVhOrig = el.getAttribute('style');
            }
            el.setAttribute('style', zoom === 1 ? el.dataset.tgsVhOrig : fix(el.dataset.tgsVhOrig));
        }
    }
    var observing = false;
    function observe() {
        if (observing || !window.MutationObserver) { return; }
        observing = true;
        var t = null;
        new MutationObserver(function (list) {
            if (zoom === 1) { return; }
            var sheet = false;
            list.forEach(function (m) {
                m.addedNodes.forEach(function (n) {
                    if (n.nodeType !== 1) { return; }
                    if (n.tagName === 'STYLE' || n.tagName === 'LINK') { sheet = true; return; }
                    if (n.getAttribute('style') && /v(h|w|min|max)/.test(n.getAttribute('style'))) { patchInline(n.parentNode); }
                    else if (n.querySelector) { patchInline(n); }
                });
            });
            if (sheet) { clearTimeout(t); t = setTimeout(patchSheets, 50); }
        }).observe(document.documentElement, { childList: true, subtree: true });
    }

    // ---- Áp dụng ----
    function apply(s) {
        if (isMobile) { return; }
        s = s || get();
        var html = document.documentElement;
        if (isTop) {
            zoom = s.scale;
            html.style.zoom = zoom === 1 ? '' : String(zoom);
            var run = function () { patchSheets(); patchInline(document); };
            if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', run); } else { run(); }
            window.addEventListener('load', run);
            if (zoom !== 1) { observe(); }
        }
        var f = FONTS[s.family];
        if (f.g && !document.getElementById('tgs-pos-font-' + s.family)) {
            var l = document.createElement('link');
            l.id = 'tgs-pos-font-' + s.family; l.rel = 'stylesheet';
            l.href = 'https://fonts.googleapis.com/css2?family=' + f.g + '&display=swap';
            document.head.appendChild(l);
        }
        var st = document.getElementById('tgs-pos-font-style');
        if (!st) { st = document.createElement('style'); st.id = 'tgs-pos-font-style'; document.head.appendChild(st); }
        var NOT = ':not(i):not([class*="icon"]):not([class*="dashicons"]):not([class*="material"]):not([class^="fa"]):not([class*=" fa"]):not([class*="bi-"])';
        var css = '';
        if (f.css) { css += 'body, body *' + NOT + ' { font-family: ' + f.css + ' !important; }\n'; }
        if (s.bold) { css += 'body { -webkit-text-stroke: 0.3px currentColor; }\n'; }
        st.textContent = css;
    }

    function set(patch) {
        var s = get();
        for (var k in patch) { s[k] = patch[k]; }
        try { localStorage.setItem(KEY, JSON.stringify(s)); } catch (e) { }
        apply(s);
        return s;
    }

    // Đã gỡ nút debug "Reset POS Cache": xóa cờ no-cache nó để lại ở máy từng bấm (cờ này làm xóa giỏ treo mỗi lần tải trang).
    try { localStorage.removeItem('tgs_pos_disable_cache_mode'); } catch (e) { }

    window.addEventListener('storage', function (e) { if (e.key === KEY) { apply(); } });
    window.tgsPosFont = { get: get, set: set, apply: apply, FONTS: FONTS, SCALES: SCALES, isMobile: isMobile };
    apply();
})();
