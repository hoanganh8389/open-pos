<?php
/**
 * TRA CỨU LỊCH SỬ TOÀN QUỐC — trang tiện ích.
 *
 * ── VÌ SAO LÀ MỘT TRANG, KHÔNG PHẢI MODAL TỰ DỰNG ───────────────────────────
 * Bản đầu dựng riêng một modal trong pos-layout-tailwind.php: markup riêng, CSS
 * riêng, phải chép lại phần nhìn của smart-grid vì màn bán hàng không nạp
 * pos-ui-system.css. Hai bản của cùng một thứ là hai lần sửa mỗi khi nghiệp vụ
 * đổi — và chắc chắn có lần quên một bản.
 *
 * Là trang tiện ích thì:
 *   • Dùng nguyên `body.pos-ui-v2` → smart-grid đầy đủ, không chép CSS
 *   • Vào được từ menu Báo cáo, mở được trong iframe từ màn bán hàng
 *   • Ghi log tự động — mọi đường mở đều qua openModal(), xem pos-layout-tailwind
 *   • Mở tab riêng, gửi link cho nhau được
 *
 * ── BỐN VÙNG, THEO ĐÚNG THỨ TỰ NGƯỜI HỎI ────────────────────────────────────
 *   gõ SĐT/tên → KHÁCH NÀO → MUA Ở SHOP NÀO → ĐƠN NÀO → ĐƠN GỒM GÌ
 *
 * ── "BÁN TIẾP" KHI ĐANG Ở TRONG IFRAME ──────────────────────────────────────
 * Không thò tay vào window.parent. Bắn postMessage `tgs_pos_sell_next` — đúng
 * cửa mà trang Đơn hàng đang dùng, POS bên ngoài đã có sẵn người nghe.
 *
 * Xem tgs_shop_management/docs/lich-su-mua-hang-toan-he-thong.md
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('Tra cứu lịch sử toàn quốc', 'customer_lookup');
?>
<style>
/*
 * Bố cục riêng của trang. Không dùng class arbitrary kiểu
 * lg:grid-cols-[320px_minmax(0,1fr)] — bộ Tailwind của POS là bản build TĨNH,
 * class không nằm sẵn trong file thì trên màn hình đơn giản là không có tác dụng.
 */
.lookup-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 12px;
}

@media (min-width: 1024px) {
    .lookup-grid {
        /* Rail shop cố định, vùng đơn ăn hết phần còn lại */
        grid-template-columns: 320px minmax(0, 1fr);
    }
}

/* Bảng trong trang này thấp hơn mặc định — có ba bảng xếp dọc trên một màn */
.pos-customer-lookup .pos-smart-grid-wrap.is-compact {
    max-height: 300px;
}

/* ── Đầu trang: tiêu đề + ô tìm trên một hàng ─────────────────────────── */
.lookup-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px 16px;
}

.lookup-head__title {
    margin: 0;
    flex-shrink: 0;
    font-size: 18px;
    font-weight: 700;
    color: #0f172a;
}

.lookup-head__search {
    display: flex;
    flex: 1;
    min-width: 320px;
    gap: 8px;
}

.lookup-head__search .pos-filter-input {
    flex: 1;
    min-width: 0;
}

.lookup-hint {
    margin: 4px 2px 0;
    font-size: 11px;
    color: #94a3b8;
}

.lookup-hint b {
    color: #64748b;
}

/* ── Thẻ khách đang xem ───────────────────────────────────────────────── */
.lookup-profile {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.lookup-profile__main {
    min-width: 0;
}

.lookup-profile__id {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}

.lookup-profile__name {
    margin: 0;
    font-size: 17px;
    font-weight: 700;
    color: #0f172a;
}

.lookup-profile__phone {
    border-radius: 999px;
    background: #eff6ff;
    padding: 1px 9px;
    color: #1d4ed8;
    font-size: 13px;
    font-weight: 700;
}

.lookup-profile__summary {
    margin: 2px 0 0;
    font-size: 13px;
    color: #475569;
}

.lookup-profile__contact {
    margin: 1px 0 0;
    font-size: 11px;
    color: #94a3b8;
}

/* ── Chip chọn khách — chỉ hiện khi trúng nhiều người ─────────────────── */
.lookup-people {
    display: none;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px 10px;
    margin-top: 8px;
    padding: 0 2px;
}

.lookup-people.is-visible {
    display: flex;
}

.lookup-people__label {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    color: #94a3b8;
}

.lookup-people__list {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}
</style>

<main class="pos-customer-lookup flex-1 overflow-y-auto p-2 md:p-3">

    <!--
        ĐẦU TRANG GỘP MỘT HÀNG.

        Bản đầu xếp dọc: tiêu đề + mô tả, ô tìm, chú thích luật tìm, thẻ khách,
        chip khách — hết nửa màn hình mới tới bảng, mà bảng mới là thứ người ta
        vào đây để xem. Nay tiêu đề và ô tìm nằm cùng hàng, chú thích thu thành
        một dòng nhỏ ngay dưới ô nhập.
    -->
    <div class="lookup-head">
        <h1 class="lookup-head__title">Tra cứu lịch sử toàn quốc</h1>

        <div class="lookup-head__search">
            <input id="lookup-input" type="search" class="pos-filter-input"
                placeholder="Số điện thoại hoặc tên khách — VD: 9255 · nguyen van thuy" autocomplete="off" autofocus>
            <button id="lookup-btn" type="button" class="pos-btn pos-btn-primary">Tra cứu</button>
            <button id="lookup-reset" type="button" class="pos-btn pos-btn-secondary">Xoá</button>
        </div>
    </div>

    <!--
        Hai đánh đổi này người dùng KHÔNG tự đoán được, mà không biết thì tưởng
        hệ thống thiếu dữ liệu. Để một dòng nhỏ, không chiếm chỗ.
    -->
    <p class="lookup-hint">
        Số: gõ vài số cuối cũng được (khớp theo <b>đuôi số</b>) ·
        Tên: gõ không dấu cũng ra, tối thiểu 3 ký tự (khớp theo <b>từ</b>)
    </p>

    <div id="lookup-message" class="mt-2 hidden rounded-xl border px-4 py-3 text-sm"></div>

    <div id="lookup-result" class="mt-2 hidden">

        <!--
            KHÁCH ĐANG XEM + CHIP CHỌN KHÁCH — gộp một khối.

            Trước là hai thẻ riêng chồng nhau. Chip chỉ có nghĩa khi trúng nhiều
            người, mà lúc trúng một người thì cả hàng đó biến mất.
        -->
        <section class="pos-page-card lookup-profile">
            <div class="lookup-profile__main">
                <div class="lookup-profile__id">
                    <h2 id="lookup-name" class="lookup-profile__name"></h2>
                    <span id="lookup-phone" class="lookup-profile__phone"></span>
                </div>
                <p id="lookup-summary" class="lookup-profile__summary"></p>
                <p id="lookup-contact" class="lookup-profile__contact"></p>
            </div>
            <button id="lookup-sell-next" type="button" class="pos-btn pos-btn-primary">
                Bán tiếp cho khách này
            </button>
        </section>

        <div id="lookup-people" class="lookup-people">
            <span id="lookup-customer-count" class="lookup-people__label"></span>
            <div id="lookup-customers" class="lookup-people__list"></div>
        </div>

        <div class="lookup-grid mt-3">

            <!-- VÙNG 2 — MUA Ở SHOP NÀO -->
            <section class="pos-page-card">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <h2 class="m-0 text-base font-bold text-slate-900">Shop đã mua</h2>
                    <span class="pos-table-tools" data-table-id="lookup-shops-table"></span>
                </div>
                <button id="lookup-all-shops" type="button"
                    class="mb-2 flex w-full items-center justify-between rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-sm font-bold text-blue-700 hover:bg-blue-100">
                    <span>Tất cả shop</span>
                    <span id="lookup-all-shops-count" class="text-xs font-semibold opacity-80"></span>
                </button>
                <div class="pos-smart-grid-wrap is-compact">
                    <table id="lookup-shops-table" class="pos-smart-grid" data-smart-grid-stt="false">
                        <thead>
                            <tr>
                                <th data-label="Shop">Shop</th>
                                <th data-label="Đơn" data-type="number" style="width:64px">Đơn</th>
                                <th data-label="Tiền" data-type="money" style="width:110px">Tiền</th>
                            </tr>
                        </thead>
                        <tbody id="lookup-shops-body"></tbody>
                    </table>
                </div>
            </section>

            <!-- VÙNG 3 + 4 — ĐƠN NÀO, ĐƠN GỒM GÌ -->
            <div class="flex min-w-0 flex-col gap-3">
                <section class="pos-page-card">
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <h2 id="lookup-orders-title" class="m-0 text-base font-bold text-slate-900">Đơn của khách</h2>
                        <span class="pos-table-tools" data-table-id="lookup-orders-table"></span>
                    </div>
                    <div class="pos-smart-grid-wrap">
                        <table id="lookup-orders-table" class="pos-smart-grid" data-smart-grid-stt="false">
                            <thead>
                                <tr>
                                    <th data-label="Shop" style="width:150px">Shop</th>
                                    <th data-label="Số phiếu" style="width:150px">Số phiếu</th>
                                    <th data-label="Ngày" data-type="date" style="width:135px">Ngày</th>
                                    <th data-label="SL MH" data-type="number" style="width:70px">SL MH</th>
                                    <th data-label="Mã hàng đã mua">Mã hàng đã mua</th>
                                    <th data-label="Thành tiền" data-type="money" style="width:120px">Thành tiền</th>
                                </tr>
                            </thead>
                            <tbody id="lookup-orders-body"></tbody>
                        </table>
                    </div>
                </section>

                <section class="pos-page-card">
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <h2 id="lookup-detail-title" class="m-0 text-base font-bold text-slate-900">Chi tiết đơn</h2>
                        <span class="pos-table-tools" data-table-id="lookup-items-table"></span>
                    </div>
                    <div id="lookup-snapshot-warn"
                        class="mb-2 hidden rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-700">
                        Không đọc được đơn gốc ở shop nguồn — đang hiện bản chụp lúc bán.
                    </div>
                    <div class="pos-smart-grid-wrap is-compact">
                        <table id="lookup-items-table" class="pos-smart-grid" data-smart-grid-stt="false">
                            <thead>
                                <tr>
                                    <th data-label="Mã hàng" style="width:140px">Mã hàng</th>
                                    <th data-label="Tên hàng">Tên hàng</th>
                                    <th data-label="SL" data-type="number" style="width:70px">SL</th>
                                    <th data-label="ĐVT" style="width:80px">ĐVT</th>
                                    <th data-label="Thành tiền" data-type="money" style="width:120px">Thành tiền</th>
                                </tr>
                            </thead>
                            <tbody id="lookup-items-body"></tbody>
                        </table>
                    </div>
                </section>
            </div>
        </div>
    </div>
</main>

<script>
window.posCustomerLookupConfig = {
    ajaxUrl: <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,
    nonce: <?php echo wp_json_encode(wp_create_nonce('tmd_pos_nonce')); ?>,
    initialQuery: <?php echo wp_json_encode(sanitize_text_field(wp_unslash($_GET['q'] ?? ''))); ?>
};
</script>
<script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-customer-lookup.js'); ?>?ver=<?php echo (int) filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-customer-lookup.js'); ?>"></script>

<?php tgs_pos_layout_footer(); ?>
