/**
 * Thông báo NỀN phiếu chuyển kho — chạy trên MỌI trang POS (kể cả màn bán hàng).
 *
 * Cứ ~60s gọi endpoint `tgs_pos_transfer_check` (server tự đồng bộ, throttle 60s). Có phiếu
 * mới về / vừa sửa -> HIỆN TOAST NHỎ GÓC TRÊN (không chặn thao tác) + lưu vào NHẬT KÝ. Một
 * nút CHUÔNG góc trên có badge số cập nhật chưa xem; bấm mở danh sách các cập nhật gần đây.
 * Thay cho modal toàn màn cũ (che màn, phiền khi kế toán tạo/sửa nhiều).
 *
 * Chỉ chạy khi shop được BẬT ở trang cấu hình (Quản trị -> Quét chuyển kho HTsoft).
 * wp_localize_script ép chuỗi nên enabled là "0"/"1" -> dùng parseInt.
 */
(function () {
    var cfg = window.TgsPosTransferNotify || {};
    if (!cfg.ajaxUrl || !cfg.nonce) {
        return;
    }
    if (!parseInt(cfg.enabled, 10)) {
        return;
    }

    var POLL_MS = 60000;
    var LS_KEY = 'tgs_ttn_log';
    var MAX = 30;
    var log = load();
    var unseen = 0;
    var els = {};
    var hideTimer = null;

    function load() {
        try {
            var r = JSON.parse(localStorage.getItem(LS_KEY) || '[]');
            return Array.isArray(r) ? r.slice(0, MAX) : [];
        } catch (e) { return []; }
    }
    function save() {
        try { localStorage.setItem(LS_KEY, JSON.stringify(log.slice(0, MAX))); } catch (e) {}
    }
    function pad(n) { return n < 10 ? '0' + n : '' + n; }
    function fmtTime(ts) {
        var d = new Date(ts);
        return pad(d.getHours()) + ':' + pad(d.getMinutes()) + ' ' + pad(d.getDate()) + '/' + pad(d.getMonth() + 1);
    }
    function msgOf(e) {
        var parts = [];
        if (e.c) { parts.push(e.c + ' phiếu mới về'); }
        if (e.u) { parts.push(e.u + ' phiếu vừa sửa'); }
        return parts.join(' · ') || 'Cập nhật chuyển kho';
    }
    function esc(s) {
        return String(s).replace(/[&<>"]/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
        });
    }

    function build() {
        if (els.bell) { return; }

        var style = document.createElement('style');
        style.textContent =
            '#tgs-ttn-bell{position:fixed;top:66px;right:16px;z-index:99998;width:42px;height:42px;border-radius:50%;border:0;' +
            'background:#2563eb;color:#fff;font-size:20px;cursor:pointer;box-shadow:0 4px 14px rgba(37,99,235,.35);display:flex;align-items:center;justify-content:center}' +
            '#tgs-ttn-bell:hover{background:#1d4ed8}' +
            '#tgs-ttn-bell .badge{position:absolute;top:-4px;right:-4px;min-width:18px;height:18px;padding:0 4px;border-radius:9px;background:#dc2626;color:#fff;' +
            'font-size:11px;font-weight:700;line-height:18px;text-align:center;box-shadow:0 0 0 2px #fff}' +
            '#tgs-ttn-panel{position:fixed;top:114px;right:16px;z-index:99999;width:340px;max-width:calc(100vw - 32px);background:#fff;border:1px solid #e2e8f0;' +
            'border-radius:12px;box-shadow:0 12px 34px rgba(15,23,42,.2);overflow:hidden;font-family:inherit}' +
            '#tgs-ttn-panel .hd{display:flex;align-items:center;justify-content:space-between;padding:11px 14px;border-bottom:1px solid #eef2f7;font-weight:700;color:#172033;font-size:14px}' +
            '#tgs-ttn-panel .hd .cl{border:0;background:transparent;font-size:16px;cursor:pointer;color:#94a3b8;line-height:1}' +
            '#tgs-ttn-panel .ls{max-height:min(60vh,420px);overflow-y:auto}' +
            '#tgs-ttn-panel .it{padding:10px 14px;border-bottom:1px solid #f5f7fa}' +
            '#tgs-ttn-panel .it .m{font-size:13.5px;color:#172033;font-weight:600}' +
            '#tgs-ttn-panel .it .t{font-size:12px;color:#94a3b8;margin-top:2px}' +
            '#tgs-ttn-panel .empty{padding:22px 14px;text-align:center;color:#94a3b8;font-size:13px}' +
            '#tgs-ttn-panel .ft{padding:9px 14px;border-top:1px solid #eef2f7;font-size:12px;color:#64748b;text-align:center}' +
            '#tgs-ttn-toast{position:fixed;top:66px;right:70px;z-index:99999;max-width:340px;display:flex;gap:10px;align-items:flex-start;' +
            'background:#fff;border:1px solid #dbe3ef;border-left:4px solid #2563eb;border-radius:10px;padding:11px 14px;box-shadow:0 8px 24px rgba(15,23,42,.16);' +
            'cursor:pointer;font-family:inherit;transform:translateY(-8px);opacity:0;transition:transform .18s,opacity .18s}' +
            '#tgs-ttn-toast.in{transform:translateY(0);opacity:1}' +
            '#tgs-ttn-toast .ic{font-size:20px;line-height:1.1}' +
            '#tgs-ttn-toast .ti{font-size:13.5px;font-weight:700;color:#172033}' +
            '#tgs-ttn-toast .ms{font-size:12.5px;color:#475569;margin-top:2px}' +
            '@media(max-width:640px){#tgs-ttn-toast{right:16px;top:114px}}';
        document.head.appendChild(style);

        var bell = document.createElement('button');
        bell.id = 'tgs-ttn-bell';
        bell.type = 'button';
        bell.title = 'Cập nhật chuyển kho gần đây';
        bell.innerHTML = '<span>🔄</span><span class="badge" hidden></span>';
        document.body.appendChild(bell);
        bell.addEventListener('click', function () { togglePanel(); });
        els.bell = bell;
        els.badge = bell.querySelector('.badge');

        var panel = document.createElement('div');
        panel.id = 'tgs-ttn-panel';
        panel.hidden = true;
        panel.innerHTML =
            '<div class="hd">Cập nhật chuyển kho gần đây<button class="cl" type="button" aria-label="Đóng">✕</button></div>' +
            '<div class="ls"></div>' +
            '<div class="ft">Vào <b>Kho &amp; Phiếu → Phiếu nội bộ</b> để xem &amp; duyệt.</div>';
        document.body.appendChild(panel);
        panel.querySelector('.cl').addEventListener('click', function () { panel.hidden = true; });
        els.panel = panel;
        els.list = panel.querySelector('.ls');

        var toast = document.createElement('div');
        toast.id = 'tgs-ttn-toast';
        toast.hidden = true;
        document.body.appendChild(toast);
        toast.addEventListener('click', function () { hideToast(); togglePanel(true); });
        els.toast = toast;

        document.addEventListener('mousedown', function (e) {
            if (!els.panel || els.panel.hidden) { return; }
            if (!els.panel.contains(e.target) && e.target !== els.bell && !els.bell.contains(e.target)) {
                els.panel.hidden = true;
            }
        });

        renderList();
        updateBadge();
    }

    function updateBadge() {
        if (!els.badge) { return; }
        if (unseen > 0) {
            els.badge.textContent = unseen > 99 ? '99+' : String(unseen);
            els.badge.hidden = false;
        } else {
            els.badge.hidden = true;
        }
    }
    function renderList() {
        if (!els.list) { return; }
        if (!log.length) {
            els.list.innerHTML = '<div class="empty">Chưa có cập nhật nào.</div>';
            return;
        }
        els.list.innerHTML = log.slice(0, MAX).map(function (e) {
            return '<div class="it"><div class="m">' + esc(msgOf(e)) + '</div><div class="t">' + fmtTime(e.t) + '</div></div>';
        }).join('');
    }
    function togglePanel(forceOpen) {
        build();
        var open = forceOpen === true ? true : els.panel.hidden;
        els.panel.hidden = !open;
        if (open) { unseen = 0; updateBadge(); }
    }
    function hideToast() {
        if (els.toast) { els.toast.classList.remove('in'); els.toast.hidden = true; }
        if (hideTimer) { clearTimeout(hideTimer); hideTimer = null; }
    }
    function showToast(e) {
        build();
        els.toast.innerHTML =
            '<div class="ic">🔄</div>' +
            '<div class="tx"><div class="ti">Có cập nhật chuyển kho</div>' +
            '<div class="ms">' + esc('Vừa đồng bộ từ HTsoft: ' + msgOf(e) + '.') + '</div></div>';
        els.toast.hidden = false;
        // reflow để transition chạy
        void els.toast.offsetWidth;
        els.toast.classList.add('in');
        if (hideTimer) { clearTimeout(hideTimer); }
        hideTimer = setTimeout(hideToast, 8000);
    }

    function onUpdate(c, u) {
        var e = { t: Date.now(), c: c, u: u };
        log.unshift(e);
        log = log.slice(0, MAX);
        save();
        unseen++;
        build();
        renderList();
        updateBadge();
        showToast(e);
    }

    function poll() {
        var body = new FormData();
        body.append('action', 'tgs_pos_transfer_check');
        body.append('nonce', cfg.nonce);
        fetch(cfg.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (j && j.success && j.data) {
                    var c = j.data.created || 0;
                    var u = j.data.updated || 0;
                    if (c + u > 0) { onUpdate(c, u); }
                }
            })
            .catch(function () { /* im lặng — không làm phiền ca bán */ });
    }

    // Hiện chuông ngay (kèm nhật ký cũ), rồi poll lần đầu sau 5s và mỗi 60s.
    build();
    setTimeout(poll, 5000);
    setInterval(poll, POLL_MS);
})();
