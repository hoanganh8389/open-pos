/**
 * TỰ TẢI LẠI TRANG POS định kỳ (mặc định 2 tiếng) — giải phóng bộ nhớ / bộ hẹn giờ / ajax treo
 * tích lũy khi mở trang quá lâu (máy, mạng yếu rất dễ chậm dần).
 *
 * - Luôn có BỘ ĐẾM nhỏ góc dưới: "Tải lại sau 1:59:12" (bấm vào = tải lại ngay). Mỗi lần tải lại
 *   trang bộ đếm tự bắt đầu lại từ đầu.
 * - Còn WARN_SEC giây -> hiện MODAL đếm ngược: [Tải lại ngay] / [Để sau 15 phút].
 * - Đang BÁN DỞ (giỏ có hàng / đang lưu đơn / vừa thao tác) -> KHÔNG hiện modal, chờ rảnh mới hỏi.
 * Cấu hình: TgsPosAutoReload.minutes (filter PHP tgs_pos_auto_reload_minutes), 0 = tắt.
 */
(function () {
    var cfg = window.TgsPosAutoReload || {};
    var minutes = parseFloat(cfg.minutes);
    if (!(minutes > 0)) { return; }
    // Báo cáo mở dạng TAB trong trang POS = iframe -> chỉ trang NGOÀI CÙNG đếm (tải lại trang
    // ngoài là iframe tải lại theo). Không thì mỗi tab báo cáo hiện thêm 1 bộ đếm.
    try { if (window.self !== window.top) { return; } } catch (e) { return; }
    if (window.__tgsPosAutoReload) { return; }
    window.__tgsPosAutoReload = true;

    // Chu kỳ ngắn (thử nghiệm) thì modal/rảnh co theo: tối đa 60 giây, không quá nửa chu kỳ.
    var WARN_SEC = Math.max(5, Math.min(60, Math.floor(minutes * 30)));  // hiện modal khi còn ≤60 giây
    var SNOOZE_MIN = 15;          // "Để sau" lùi 15 phút
    var IDLE_SEC = WARN_SEC;      // coi là rảnh khi không thao tác ngần ấy giây
    var deadline = Date.now() + minutes * 60000;
    var lastActive = Date.now();
    var modal = null, modalLeft = 0;

    ['mousedown', 'keydown', 'touchstart', 'wheel'].forEach(function (ev) {
        window.addEventListener(ev, function (e) {
            if (modal && modal.contains(e.target)) { return; }
            lastActive = Date.now();
        }, { passive: true, capture: true });
    });

    function app() {
        try {
            var root = document.querySelector('[x-data="initPosApp()"]');
            if (!root || typeof Alpine === 'undefined') { return null; }
            return typeof Alpine.$data === 'function' ? Alpine.$data(root) : (root.__x && root.__x.$data);
        } catch (e) { return null; }
    }

    /** Lý do CHƯA nên tải lại (chuỗi rỗng = rảnh). */
    function busyReason() {
        var a = app();
        if (a) {
            if (a.isSavingOrder) { return 'đang lưu đơn'; }
            var tabs = Array.isArray(a.orderTabs) ? a.orderTabs : [];
            for (var i = 0; i < tabs.length; i++) {
                if (Array.isArray(tabs[i].cart) && tabs[i].cart.length) { return 'giỏ hàng đang có hàng'; }
            }
        }
        if (Date.now() - lastActive < IDLE_SEC * 1000) { return 'đang thao tác'; }
        return '';
    }

    function fmt(sec) {
        sec = Math.max(0, Math.ceil(sec));
        var h = Math.floor(sec / 3600), m = Math.floor(sec % 3600 / 60), s = sec % 60;
        var mm = (h && m < 10 ? '0' : '') + m, ss = (s < 10 ? '0' : '') + s;
        return h ? h + ':' + mm + ':' + ss : mm + ':' + ss;
    }

    function reloadNow() {
        var a = app();
        if (a && a.isSavingOrder) { return; } // tuyệt đối không cắt ngang lúc đang lưu đơn
        window.location.reload();
    }

    // ---- Bộ đếm luôn hiện ----
    var badge = document.createElement('div');
    badge.title = 'Tải lại trang định kỳ giúp phần mềm nhẹ và nhanh hơn. Bấm để tải lại ngay.';
    badge.style.cssText = 'position:fixed;right:10px;bottom:4px;z-index:2147483000;background:rgba(15,23,42,.78);color:#fff;opacity:.9;' +
        'font:600 11px/1 system-ui,sans-serif;padding:5px 9px;border-radius:999px;cursor:pointer;user-select:none;' +
        'box-shadow:0 2px 8px rgba(0,0,0,.2)';
    badge.addEventListener('click', function () {
        var why = busyReason();
        if (why === 'giỏ hàng đang có hàng' && !window.confirm('Giỏ hàng đang có hàng (vẫn được giữ lại sau khi tải). Tải lại trang ngay?')) { return; }
        reloadNow();
    });

    function closeModal() { if (modal) { modal.remove(); modal = null; } }

    function openModal() {
        modalLeft = WARN_SEC;
        modal = document.createElement('div');
        modal.style.cssText = 'position:fixed;inset:0;z-index:2147483001;background:rgba(15,23,42,.45);display:flex;align-items:center;justify-content:center;padding:16px';
        modal.innerHTML =
            '<div style="background:#fff;border-radius:16px;max-width:420px;width:100%;padding:22px 22px 18px;box-shadow:0 20px 50px rgba(0,0,0,.3);font-family:system-ui,sans-serif;text-align:center">' +
            '<div style="font-size:34px;line-height:1">🔄</div>' +
            '<div style="font-size:18px;font-weight:700;margin:8px 0 6px;color:#0f172a">Làm mới trang bán hàng</div>' +
            '<div style="font-size:14px;color:#475569;line-height:1.5">Trang đã mở khá lâu. Thỉnh thoảng tải lại giúp phần mềm <b>nhẹ và nhanh hơn</b>, nhất là khi máy hoặc mạng chậm.</div>' +
            '<div data-ar-count style="font-size:40px;font-weight:800;color:#dc2626;margin:12px 0">' + WARN_SEC + '</div>' +
            '<div style="display:flex;gap:10px">' +
            '<button type="button" data-ar-later style="flex:1;padding:11px;border-radius:10px;border:1px solid #cbd5e1;background:#fff;font-weight:600;cursor:pointer">Để sau ' + SNOOZE_MIN + ' phút</button>' +
            '<button type="button" data-ar-now style="flex:1;padding:11px;border-radius:10px;border:0;background:#16a34a;color:#fff;font-weight:700;cursor:pointer">Tải lại ngay</button>' +
            '</div></div>';
        modal.querySelector('[data-ar-now]').addEventListener('click', reloadNow);
        modal.querySelector('[data-ar-later]').addEventListener('click', function () {
            deadline = Date.now() + SNOOZE_MIN * 60000;
            lastActive = Date.now();
            closeModal();
        });
        document.body.appendChild(modal);
    }

    function tick() {
        if (!badge.isConnected && document.body) { document.body.appendChild(badge); }
        var left = (deadline - Date.now()) / 1000;

        if (modal) {
            modalLeft -= 1;
            var c = modal.querySelector('[data-ar-count]');
            if (c) { c.textContent = Math.max(0, modalLeft); }
            badge.textContent = '⟳ Tải lại sau ' + fmt(modalLeft);
            if (modalLeft <= 0) { reloadNow(); }
            return;
        }

        if (left <= WARN_SEC) {
            var why = busyReason();
            if (why) {
                badge.textContent = '⟳ Chờ tải lại (' + why + ')';
                badge.style.background = 'rgba(180,83,9,.85)';
                return;
            }
            badge.style.background = 'rgba(15,23,42,.78)';
            openModal();
            return;
        }
        badge.style.background = 'rgba(15,23,42,.78)';
        badge.textContent = '⟳ Tải lại sau ' + fmt(left);
    }

    setInterval(tick, 1000);
    tick();
})();
