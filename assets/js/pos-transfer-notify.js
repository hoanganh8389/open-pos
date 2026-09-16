/**
 * Thông báo NỀN phiếu chuyển kho — chạy trên MỌI trang POS (kể cả màn bán hàng).
 *
 * Cứ ~60s gọi endpoint `tgs_pos_transfer_check` (server tự đồng bộ, throttle 60s). Nếu có
 * phiếu mới về / vừa được kế toán sửa → hiện MODAL TOÀN TRANG cảnh báo (chỉ báo, dữ liệu đã
 * tự cập nhật). Nhân viên đang bán hàng vẫn biết có hàng chuyển kho về mà không phải mở màn.
 *
 * Throttle 60s ở server đảm bảo nhiều tab mở cùng lúc chỉ 1 tab nhận số phiếu (không nhân đôi).
 */
(function () {
    var cfg = window.TgsPosTransferNotify || {};
    if (!cfg.ajaxUrl || !cfg.nonce) {
        return;
    }
    // Chỉ quét khi shop này được BẬT ở trang cấu hình (Quản trị → Quét chuyển kho HTsoft).
    // Mặc định TẮT -> KHÔNG poll. LƯU Ý: wp_localize_script ÉP giá trị về CHUỖI, nên enabled
    // là "0"/"1" (chuỗi). Dùng parseInt: "0"/undefined -> 0 (tắt), "1" -> 1 (bật). KHÔNG dùng
    // !cfg.enabled vì "0" là chuỗi khác rỗng -> truthy -> lọt gate.
    if (!parseInt(cfg.enabled, 10)) {
        return;
    }
    var POLL_MS = 60000;
    var modal = null;

    function build() {
        if (modal) {
            return modal;
        }
        var style = document.createElement('style');
        style.textContent =
            '#tgs-ttn{position:fixed;inset:0;z-index:100000;display:none;align-items:center;justify-content:center;padding:16px}' +
            '#tgs-ttn.open{display:flex}' +
            '#tgs-ttn .ttn-bd{position:absolute;inset:0;background:rgba(23,32,51,.5)}' +
            '#tgs-ttn .ttn-pn{position:relative;background:#fff;border-radius:14px;max-width:440px;width:100%;padding:28px 26px 22px;text-align:center;box-shadow:0 14px 44px rgba(0,0,0,.28);font-family:inherit}' +
            '#tgs-ttn .ttn-ic{font-size:46px;line-height:1;margin-bottom:8px}' +
            '#tgs-ttn .ttn-tt{font-size:19px;font-weight:700;margin:4px 0 10px;color:#172033}' +
            '#tgs-ttn .ttn-ms{font-size:16px;font-weight:600;margin:0 0 10px;color:#172033}' +
            '#tgs-ttn .ttn-nt{font-size:13px;color:#555;margin:0 0 18px}' +
            '#tgs-ttn .ttn-ok{min-width:150px;padding:10px 18px;border:0;border-radius:8px;background:#2563eb;color:#fff;font-size:15px;font-weight:600;cursor:pointer}' +
            '#tgs-ttn .ttn-ok:hover{background:#1d4ed8}';
        document.head.appendChild(style);

        modal = document.createElement('div');
        modal.id = 'tgs-ttn';
        modal.setAttribute('role', 'alertdialog');
        modal.innerHTML =
            '<div class="ttn-bd"></div>' +
            '<div class="ttn-pn">' +
            '<div class="ttn-ic">🔄</div>' +
            '<h2 class="ttn-tt">Có phiếu chuyển kho mới</h2>' +
            '<p class="ttn-ms"></p>' +
            '<p class="ttn-nt">Hàng chuyển kho vừa cập nhật. Vào <b>Kho &amp; Phiếu → Phiếu nội bộ</b> để xem và duyệt.</p>' +
            '<button type="button" class="ttn-ok">Đã hiểu</button>' +
            '</div>';
        document.body.appendChild(modal);

        function close() { modal.classList.remove('open'); }
        modal.querySelector('.ttn-ok').addEventListener('click', close);
        modal.querySelector('.ttn-bd').addEventListener('click', close);
        return modal;
    }

    function show(created, updated) {
        var m = build();
        var parts = [];
        if (created) { parts.push(created + ' phiếu mới về'); }
        if (updated) { parts.push(updated + ' phiếu vừa được sửa'); }
        m.querySelector('.ttn-ms').textContent = 'Vừa đồng bộ từ HTsoft: ' + parts.join(' · ') + '.';
        m.classList.add('open');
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
                    if (c + u > 0) { show(c, u); }
                }
            })
            .catch(function () { /* im lặng — không làm phiền ca bán */ });
    }

    // Lần đầu sau 5s (đợi trang ổn định), rồi mỗi 60s.
    setTimeout(poll, 5000);
    setInterval(poll, POLL_MS);
})();
