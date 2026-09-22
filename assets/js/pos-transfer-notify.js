/**
 * Đồng bộ NỀN phiếu chuyển kho — chạy trên MỌI trang POS (kể cả màn bán hàng).
 *
 * Cứ ~60s gọi endpoint `tgs_pos_transfer_check` (server tự đồng bộ, throttle 60s) để dữ liệu
 * (phiếu + tồn) luôn tươi và mọi thay đổi từ HTsoft được GHI vào NHẬT KÝ (JSONL 10 ngày).
 *
 * KHÔNG còn UI nổi (chuông/panel/toast) — theo yêu cầu: xem lịch sử ở nút "📓 Nhật ký thay
 * đổi" trong màn Chuyển kho. Ở đây chỉ POLL IM LẶNG, không làm phiền ca bán.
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

    function poll() {
        var body = new FormData();
        body.append('action', 'tgs_pos_transfer_check');
        body.append('nonce', cfg.nonce);
        fetch(cfg.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' })
            .catch(function () { /* im lặng — không làm phiền ca bán */ });
    }

    // Poll lần đầu sau 5s rồi mỗi 60s. Server tự đồng bộ + ghi nhật ký; client không hiển thị gì.
    setTimeout(poll, 5000);
    setInterval(poll, POLL_MS);
})();
