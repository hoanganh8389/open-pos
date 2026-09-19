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
        grid-template-columns: 280px minmax(0, 1fr);
    }
}

.lookup-head {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    gap: 12px;
    margin-bottom: 6px;
    padding: 10px 12px;
    border: 1px solid #cbd5e1;
    border-radius: 12px;
    background: #fff;
}

.lookup-head__title {
    margin: 0;
    font-size: 20px;
    font-weight: 700;
    color: #0f172a;
}

.lookup-head__search {
    display: flex;
    min-width: 0;
    gap: 8px;
}

.lookup-head__search .pos-filter-input {
    width: 360px;
}

/* Màn mới mở cần hướng mắt vào đúng ô tra cứu, không cho bấm nhầm nút khác. */
.pos-customer-lookup {
    position: relative;
}

.lookup-onboarding-overlay {
    position: fixed;
    z-index: 20;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 24px;
    background: rgba(71, 85, 105, .76);
    backdrop-filter: blur(2px);
    cursor: not-allowed;
}

.lookup-onboarding-overlay span {
    display: grid;
    gap: 4px;
    max-width: 420px;
    border: 1px solid rgba(255, 255, 255, .55);
    border-radius: 14px;
    background: rgba(248, 250, 252, .96);
    padding: 16px 20px;
    color: #334155;
    font-size: 13px;
    line-height: 1.45;
    text-align: center;
    box-shadow: 0 12px 30px rgba(15, 23, 42, .2);
}

.lookup-onboarding-overlay span small {
    color: #64748b;
    font-size: 12px;
}

.lookup-onboarding-overlay span strong {
    color: #0f172a;
    font-size: 15px;
    font-weight: 700;
}

.pos-customer-lookup.is-onboarding #lookup-input {
    position: relative;
    z-index: 30;
    border-color: #2563eb;
    outline: 3px solid rgba(37, 99, 235, .2);
    box-shadow: 0 0 0 5px rgba(37, 99, 235, .08), 0 8px 20px rgba(37, 99, 235, .16);
}

.pos-customer-lookup.is-onboarding #lookup-btn {
    position: relative;
    z-index: 30;
}

.pos-customer-lookup.is-onboarding .lookup-onboarding-overlay {
    pointer-events: auto;
}

.lookup-hint {
    margin: 0 2px 8px;
    font-size: 12px;
    color: #94a3b8;
}

.lookup-hint b {
    color: #64748b;
}

.lookup-profile {
    display: grid;
    grid-template-columns: minmax(190px, .8fr) minmax(300px, 1.35fr) minmax(280px, 1.1fr);
    align-items: center;
    gap: 14px;
    padding: 12px 14px;
}

.lookup-profile__main {
    min-width: 0;
}

.lookup-profile__main .lookup-profile__sell {
    align-self: flex-start;
    margin-top: 10px;
}

.lookup-profile__id {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}

.lookup-profile__name {
    margin: 0;
    font-size: 19px;
    font-weight: 700;
    color: #0f172a;
}

.lookup-profile__phone {
    border-radius: 999px;
    background: #eff6ff;
    padding: 3px 9px;
    color: #1d4ed8;
    font-size: 13px;
    font-weight: 700;
}

.lookup-profile__fields,
.lookup-profile__stats {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 6px 12px;
}

.lookup-profile__fields {
    padding: 8px 10px;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    background: #f8fafc;
}

.lookup-profile__field,
.lookup-profile__stat {
    min-width: 0;
}

.lookup-profile__field-label,
.lookup-profile__stat-label {
    display: block;
    margin-bottom: 1px;
    font-size: 11px;
    color: #64748b;
}

.lookup-profile__field-value {
    display: block;
    overflow: hidden;
    color: #1e293b;
    font-size: 12px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.lookup-profile__stats {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    padding-left: 14px;
    border-left: 1px solid #e2e8f0;
}

.lookup-profile__stat-value {
    display: block;
    color: #0f172a;
    font-size: 15px;
    font-weight: 700;
}

.lookup-profile__stat-value.is-money {
    color: #047857;
}

.lookup-profile__sell {
    white-space: nowrap;
    min-height: 42px;
    min-width: 180px;
    padding: 10px 24px !important;
    font-size: 14px !important;
    font-weight: 700 !important;
    box-shadow: none !important;
}

.lookup-shops-list {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.lookup-shop-card,
#lookup-all-shops {
    display: flex;
    width: 100%;
    align-items: stretch;
    justify-content: space-between;
    gap: 8px;
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    background: #fff;
    padding: 9px 10px;
    text-align: left;
    transition: border-color .15s ease, background-color .15s ease, transform .15s ease;
}

.lookup-shop-card {
    flex-direction: column;
    cursor: pointer;
}

#lookup-all-shops {
    flex-direction: column;
}

.lookup-shop-card:hover,
#lookup-all-shops:hover {
    border-color: #60a5fa;
    background: #eff6ff;
    transform: translateY(-1px);
}

.lookup-shop-card.is-selected,
#lookup-all-shops.is-selected {
    border-color: #2563eb;
    background: #eff6ff;
    box-shadow: 0 0 0 2px #bfdbfe;
}

.lookup-shop-card__name {
    min-width: 0;
    color: #1e293b;
    font-size: 13px;
    font-weight: 700;
    line-height: 1.35;
}

.lookup-shop-card__meta {
    display: flex;
    width: 100%;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    color: #64748b;
    font-size: 12px;
}

.lookup-shop-card__money {
    color: #047857;
    font-weight: 700;
}

.lookup-detail-modal {
    position: fixed;
    z-index: 80;
    inset: 0;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 18px;
    background: rgba(15, 23, 42, .5);
}

.lookup-detail-modal.is-open {
    display: flex;
}

.lookup-detail-modal__panel {
    display: flex;
    width: min(980px, 100%);
    max-height: min(720px, 92vh);
    flex-direction: column;
    overflow: hidden;
    border: 1px solid #cbd5e1;
    border-radius: 14px;
    background: #fff;
    box-shadow: 0 24px 60px rgba(15, 23, 42, .25);
}

.lookup-detail-modal__header,
.lookup-detail-modal__footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 10px 14px;
}

.lookup-detail-modal__header {
    border-bottom: 1px solid #e2e8f0;
    background: #f8fafc;
}

.lookup-detail-modal__body {
    min-height: 0;
    overflow: auto;
    padding: 12px 14px;
}

@media (min-width: 1024px) {
    .lookup-grid>.pos-page-card {
        display: flex;
        min-height: 0;
        max-height: min(560px, calc(100vh - 330px));
        flex-direction: column;
        overflow: hidden;
    }

    .lookup-shops-list,
    .lookup-grid .pos-smart-grid-wrap {
        min-height: 0;
        overflow: auto;
    }

    .lookup-shops-list,
    .lookup-grid .pos-smart-grid-wrap {
        flex: 1;
    }
}

.lookup-detail-modal__close {
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    background: #fff;
    padding: 5px 10px;
    color: #475569;
}

.lookup-detail-modal__close:hover {
    border-color: #2563eb;
    color: #2563eb;
}

@media (max-width: 1100px) {

    .lookup-head,
    .lookup-profile {
        grid-template-columns: 1fr;
    }

    .lookup-head__search .pos-filter-input {
        width: auto;
        flex: 1;
    }

    .lookup-profile__stats {
        padding-left: 0;
        border-left: 0;
    }

    .lookup-profile__sell {
        justify-self: start;
    }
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

<main id="pos-customer-lookup" class="pos-page-shell pos-customer-lookup is-onboarding flex-1 overflow-y-auto p-2 md:p-3">
    <div id="lookup-onboarding-overlay" class="lookup-onboarding-overlay" aria-hidden="true">
        <span><strong>Bắt đầu tra cứu</strong>
            <small>Nhập số điện thoại hoặc tên khách, sau đó nhấn Enter để xem lịch sử mua hàng.</small>
        </span>
    </div>

    <!--
        ĐẦU TRANG GỘP MỘT HÀNG.

        Bản đầu xếp dọc: tiêu đề + mô tả, ô tìm, chú thích luật tìm, thẻ khách,
        chip khách — hết nửa màn hình mới tới bảng, mà bảng mới là thứ người ta
        vào đây để xem. Nay tiêu đề và ô tìm nằm cùng hàng, chú thích thu thành
        một dòng nhỏ ngay dưới ô nhập.
    -->
    <div class="pos-page-topbar lookup-head">
        <div class="pos-page-title-wrap"><h1 class="pos-page-title lookup-head__title">Tra cứu lịch sử toàn quốc</h1></div>

        <div class="pos-page-topbar-actions lookup-head__search">
            <input id="lookup-input" type="search" class="pos-filter-input"
                placeholder="Số điện thoại hoặc tên khách — VD: 9255 · nguyen van thuy" autocomplete="off" autofocus>
            <button id="lookup-btn" type="button" class="pos-btn pos-btn-primary inline-flex items-center justify-center gap-2">
                <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="7"></circle>
                    <path d="m20 20-4-4"></path>
                </svg>
                <span>Tra cứu</span>
            </button>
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
                <button id="lookup-sell-next" type="button" class="lookup-profile__sell pos-btn pos-btn-primary">
                    Bán tiếp
                </button>
            </div>

            <div class="lookup-profile__fields">
                <div class="lookup-profile__field">
                    <span class="lookup-profile__field-label">Địa chỉ</span>
                    <span id="lookup-address" class="lookup-profile__field-value">-</span>
                </div>
                <div class="lookup-profile__field">
                    <span class="lookup-profile__field-label">Email</span>
                    <span id="lookup-email" class="lookup-profile__field-value">-</span>
                </div>
                <div class="lookup-profile__field">
                    <span class="lookup-profile__field-label">Mã số thuế</span>
                    <span id="lookup-tax-code" class="lookup-profile__field-value">-</span>
                </div>
                <div class="lookup-profile__field">
                    <span class="lookup-profile__field-label">Ngày sinh của bé</span>
                    <span id="lookup-baby-birthdate" class="lookup-profile__field-value">-</span>
                </div>
            </div>

            <div class="lookup-profile__stats">
                <div class="lookup-profile__stat">
                    <span class="lookup-profile__stat-label">Số shop</span>
                    <span id="lookup-shop-count" class="lookup-profile__stat-value">0</span>
                </div>
                <div class="lookup-profile__stat">
                    <span class="lookup-profile__stat-label">Số đơn</span>
                    <span id="lookup-order-count" class="lookup-profile__stat-value">0</span>
                </div>
                <div class="lookup-profile__stat">
                    <span class="lookup-profile__stat-label">Tổng tiền</span>
                    <span id="lookup-total-spent" class="lookup-profile__stat-value is-money">0đ</span>
                </div>
                <div class="lookup-profile__stat">
                    <span class="lookup-profile__stat-label">Mua gần nhất</span>
                    <span id="lookup-last-purchased" class="lookup-profile__field-value">-</span>
                </div>
            </div>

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
                </div>
                <button id="lookup-all-shops" type="button" class="is-selected mb-2">
                    <span class="lookup-shop-card__name">Tất cả shop</span>
                    <span id="lookup-all-shops-count" class="lookup-shop-card__meta"></span>
                </button>
                <div id="lookup-shops-list" class="lookup-shops-list"></div>
            </section>

            <!-- VÙNG 3 — ĐƠN NÀO; chi tiết đơn mở trong modal -->
            <section class="pos-page-card">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <h2 id="lookup-orders-title" class="m-0 text-base font-bold text-slate-900">Đơn của khách</h2>
                    <span class="text-xs text-slate-500">Bấm vào dòng để xem chi tiết</span>
                </div>
                <div class="pos-smart-grid-wrap">
                    <table id="lookup-orders-table" class="pos-smart-grid" data-smart-grid-stt="false"
                        data-pos-excel-tools="off">
                        <thead>
                            <tr>
                                <th data-label="Shop" style="width:150px">Shop</th>
                                <th data-label="Số phiếu" style="width:150px">Số phiếu</th>
                                <th data-label="Ngày" data-type="date" style="width:135px">Ngày</th>
                                <th data-label="Số món" data-type="number" style="width:80px">Số món</th>
                                <th data-label="Thành tiền" data-type="money" style="width:120px">Thành tiền</th>
                            </tr>
                        </thead>
                        <tbody id="lookup-orders-body"></tbody>
                    </table>
                </div>
            </section>
        </div>

        <div id="lookup-detail-modal" class="lookup-detail-modal hidden" role="dialog" aria-modal="true"
            aria-labelledby="lookup-detail-title">
            <div class="lookup-detail-modal__panel">
                <div class="lookup-detail-modal__header">
                    <h2 id="lookup-detail-title" class="m-0 text-base font-bold text-slate-900">Chi tiết đơn</h2>
                    <button id="lookup-detail-close" type="button" class="lookup-detail-modal__close">Đóng</button>
                </div>
                <div class="lookup-detail-modal__body">
                    <div id="lookup-snapshot-warn"
                        class="mb-2 hidden rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-700">
                        Không đọc được đơn gốc ở shop nguồn — đang hiện bản chụp lúc bán.
                    </div>
                    <div class="pos-smart-grid-wrap">
                        <table id="lookup-items-table" class="pos-smart-grid" data-smart-grid-stt="false"
                            data-pos-excel-tools="off">
                            <thead>
                                <tr>
                                    <th data-label="Mã hàng" style="width:140px">Mã hàng</th>
                                    <th data-label="Tên hàng">Tên hàng</th>
                                    <th data-label="SL" data-type="number" style="width:70px">SL</th>
                                    <th data-label="ĐVT CB" style="width:80px">ĐVT CB</th>
                                    <th data-label="Thành tiền" data-type="money" style="width:120px">Thành tiền</th>
                                </tr>
                            </thead>
                            <tbody id="lookup-items-body"></tbody>
                        </table>
                    </div>
                </div>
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
<script
    src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-customer-lookup.js'); ?>?ver=<?php echo (int) filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-customer-lookup.js'); ?>">
</script>

<?php tgs_pos_layout_footer(); ?>
