<?php
/**
 * POS Return History Page
 */
if (!defined('ABSPATH')) {
    exit;
}

$nonce = wp_create_nonce('tmd_pos_nonce');
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Return History', 'return_history');
?>

<div class="pos-page-shell">
    <?php tgs_pos_render_page_topbar('Lịch sử hoàn hàng'); ?>

    <?php
    tgs_pos_render_date_filter_card([
        'start_id' => 'return-start-date',
        'end_id' => 'return-end-date',
        'apply_id' => 'return-apply-date',
        'reset_id' => 'return-reset-date',
        'extra_html' => '<div class="mt-3 flex items-center justify-between gap-3">'
            . '<p id="return-range-label" class="text-sm text-gray-500">Đang hiển thị dữ liệu hôm nay.</p>'
            . '<div id="return-loading-chip" class="hidden items-center gap-2 text-sm text-gray-500 shrink-0">'
            . '<div class="spinner"></div>'
            . '<span>Đang tải dữ liệu...</span>'
            . '</div>'
            . '</div>',
    ]);
    ?>

    <section class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-5">
        <div class="return-metric-card">
            <span class="return-metric-card__label">Phiếu hoàn</span>
            <strong id="return-summary-count" class="return-metric-card__value">0</strong>
            <span class="return-metric-card__hint">Số phiếu hoàn trong khoảng chọn</span>
        </div>
        <div class="return-metric-card return-metric-card--accent">
            <span class="return-metric-card__label">Tổng tiền hoàn</span>
            <strong id="return-summary-amount" class="return-metric-card__value">0đ</strong>
            <span class="return-metric-card__hint">Tổng giá trị đã hoàn</span>
        </div>
        <div class="return-metric-card return-metric-card--soft">
            <span class="return-metric-card__label">Khách hoàn</span>
            <strong id="return-summary-customers" class="return-metric-card__value">0</strong>
            <span class="return-metric-card__hint">Số khách có phát sinh hoàn hàng</span>
        </div>
    </section>

    <section class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 bg-[linear-gradient(135deg,#f8fafc_0%,#ffffff_60%,#fef3f2_100%)]">
            <div class="flex flex-col gap-2 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <h2 class="text-lg font-semibold text-slate-900 mb-1">Danh sách phiếu hoàn</h2>
                    <p class="text-sm text-slate-500 mb-0">Chọn một dòng để mở bảng chi tiết trượt từ bên phải.</p>
                </div>
            </div>
        </div>

        <div class="overflow-x-auto pos-table-scroll-frame">
            <table class="min-w-full text-sm" id="return-history-table">
                <thead>
                    <tr class="border-b border-slate-200 text-left">
                        <th class="py-3 px-3">Mã hoàn</th>
                        <th class="py-3 px-3">Đơn gốc</th>
                        <th class="py-3 px-3">Khách hàng</th>
                        <th class="py-3 px-3">Thu ngân</th>
                        <th class="py-3 px-3 text-right">SL dòng</th>
                        <th class="py-3 px-3 text-right">Tiền hoàn</th>
                        <th class="py-3 px-3">Ngày hoàn</th>
                        <th class="py-3 px-3">Lý do</th>
                    </tr>
                    <tr class="border-b border-slate-200 bg-slate-50/70">
                        <th class="py-2 px-3"><input type="text" data-col-filter="code" class="return-column-filter" placeholder="Lọc mã hoàn"></th>
                        <th class="py-2 px-3"><input type="text" data-col-filter="sale_code" class="return-column-filter" placeholder="Lọc đơn gốc"></th>
                        <th class="py-2 px-3"><input type="text" data-col-filter="customer" class="return-column-filter" placeholder="Lọc khách hàng"></th>
                        <th class="py-2 px-3"><input type="text" data-col-filter="cashier" class="return-column-filter" placeholder="Lọc thu ngân"></th>
                        <th class="py-2 px-3"><input type="text" data-col-filter="items" class="return-column-filter" placeholder="Lọc SL dòng"></th>
                        <th class="py-2 px-3"><input type="text" data-col-filter="total" class="return-column-filter" placeholder="Lọc tiền hoàn"></th>
                        <th class="py-2 px-3"><input type="text" data-col-filter="created" class="return-column-filter" placeholder="Lọc ngày hoàn"></th>
                        <th class="py-2 px-3"><input type="text" data-col-filter="reason" class="return-column-filter" placeholder="Lọc lý do"></th>
                    </tr>
                </thead>
                <tbody id="return-list-body">
                    <tr id="return-list-empty">
                        <td colspan="8" class="text-center text-slate-400 py-10">Chưa có phiếu hoàn hàng.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</div>

<div id="return-detail-overlay" class="return-drawer-overlay hidden"></div>
<aside id="return-detail-drawer" class="return-drawer" aria-hidden="true">
    <div class="return-drawer__shell">
        <div class="return-drawer__header">
            <div>
                <p class="return-drawer__eyebrow">Chi tiết phiếu hoàn</p>
                <h3 id="return-detail-title" class="return-drawer__title">Chưa chọn phiếu</h3>
                <p id="return-detail-subtitle" class="return-drawer__subtitle">Chọn một dòng ở bảng để xem chi tiết.</p>
            </div>
            <button type="button" class="return-drawer__close" id="return-detail-close" aria-label="Đóng panel">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" />
                </svg>
            </button>
        </div>

        <div class="return-drawer__body">
            <div id="return-detail-loading" class="return-drawer__loading hidden">
                <div class="spinner"></div>
                <span>Đang tải chi tiết phiếu hoàn...</span>
            </div>

            <div id="return-detail-empty" class="return-drawer__empty">
                <div class="return-drawer__empty-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 14.25 4.5 9.75m0 0L9 5.25m-4.5 4.5H16.5a3 3 0 0 1 0 6H12" />
                    </svg>
                </div>
                <h4>Chưa có dữ liệu chi tiết</h4>
                <p>Nhấn vào một phiếu hoàn trong bảng để xem hàng hoàn, lý do và số tiền hoàn.</p>
            </div>

            <div id="return-detail-main" class="hidden">
                <div class="return-drawer__hero">
                    <div class="return-drawer__hero-main">
                        <p class="return-drawer__hero-label">Tổng tiền hoàn</p>
                        <p id="ret-d-total" class="return-drawer__hero-value">0đ</p>
                        <div class="return-drawer__hero-tags">
                            <span id="ret-d-count" class="return-drawer__hero-tag return-drawer__hero-tag--strong">0 dòng</span>
                            <span id="ret-d-items-summary" class="return-drawer__hero-tag">0 sản phẩm</span>
                        </div>
                    </div>
                    <div class="return-drawer__hero-meta">
                        <span id="ret-d-created">-</span>
                        <span id="ret-d-code">-</span>
                    </div>
                </div>

                <div class="return-detail-grid return-detail-grid--primary">
                    <article class="return-detail-card return-detail-card--primary">
                        <p class="return-detail-card__label">Đơn gốc</p>
                        <p id="ret-d-sale" class="return-detail-card__value">-</p>
                    </article>
                    <article class="return-detail-card return-detail-card--primary">
                        <p class="return-detail-card__label">Khách hàng</p>
                        <p id="ret-d-customer" class="return-detail-card__value">-</p>
                    </article>
                </div>

                <section class="return-detail-block">
                    <div class="return-detail-block__head">
                        <h4>Danh sách hàng hoàn</h4>
                        <span class="return-detail-block__badge return-detail-block__badge--accent">Thông tin chính</span>
                    </div>
                    <div id="return-detail-items" class="return-item-stack"></div>
                </section>

                <section class="return-detail-block">
                    <div class="return-detail-block__head">
                        <h4>Thông tin bổ sung</h4>
                    </div>
                    <div class="return-detail-grid return-detail-grid--secondary">
                        <article class="return-detail-card return-detail-card--muted">
                            <p class="return-detail-card__label">Thu ngân</p>
                            <p id="ret-d-cashier" class="return-detail-card__value">-</p>
                        </article>
                        <article class="return-detail-card return-detail-card--muted">
                            <p class="return-detail-card__label">Mã phiếu</p>
                            <p id="ret-d-code-secondary" class="return-detail-card__value">-</p>
                        </article>
                    </div>
                </section>

                <section class="return-detail-block">
                    <div class="return-detail-block__head">
                        <h4>Ghi chú hoàn hàng</h4>
                        <span class="return-detail-block__badge">Thông tin phụ</span>
                    </div>
                    <div id="ret-d-reason" class="return-detail-reason">-</div>
                </section>
            </div>
        </div>
    </div>
</aside>

<div class="mobile-menu-overlay" id="mobile-menu-overlay" onclick="closeMobileMenu()"></div>

<style>
    .spinner {
        width: 18px;
        height: 18px;
        border: 2px solid #e2e8f0;
        border-top-color: var(--pos-accent);
        border-radius: 9999px;
        animation: return-spin 0.6s linear infinite;
    }

    @keyframes return-spin {
        to {
            transform: rotate(360deg);
        }
    }

    .pos-table-scroll-frame {
        max-height: min(68vh, 760px);
        overflow: auto;
    }

    .pos-table-scroll-frame thead tr:first-child th {
        position: sticky;
        top: 0;
        z-index: 30;
        background: #fff;
    }

    .pos-table-scroll-frame thead tr:nth-child(2) th {
        position: sticky;
        top: 47px;
        z-index: 29;
        background: rgba(248, 250, 252, 0.96);
        backdrop-filter: blur(10px);
    }

    #return-history-table th,
    #return-history-table td {
        color: #475569;
    }

    .return-column-filter {
        width: 100%;
        border: 1px solid #e2e8f0;
        border-radius: 0.8rem;
        padding: 0.55rem 0.7rem;
        font-size: 12px;
        font-weight: 600;
        color: #475569;
        background: #fff;
        outline: none;
        transition: border-color 0.18s ease, box-shadow 0.18s ease, background 0.18s ease;
    }

    .return-column-filter:focus {
        border-color: var(--pos-accent);
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--pos-accent) 18%, transparent);
    }

    .return-metric-card {
        display: flex;
        flex-direction: column;
        gap: 0.3rem;
        min-height: 6rem;
        padding: 0.95rem 1rem;
        border-radius: 1.4rem;
        border: 1px solid rgba(148, 163, 184, 0.18);
        background: linear-gradient(160deg, #ffffff 0%, #f8fafc 100%);
        box-shadow: 0 14px 24px rgba(15, 23, 42, 0.05);
    }

    .return-metric-card--accent {
        background: linear-gradient(145deg, color-mix(in srgb, var(--pos-accent) 14%, white) 0%, #ffffff 55%, #fff7ed 100%);
        border-color: color-mix(in srgb, var(--pos-accent) 18%, rgba(148, 163, 184, 0.18));
    }

    .return-metric-card--soft {
        background: linear-gradient(160deg, #ffffff 0%, #fef2f2 100%);
    }

    .return-metric-card__label {
        font-size: 0.74rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: #64748b;
    }

    .return-metric-card__value {
        font-size: clamp(1.2rem, 1.9vw, 2rem);
        line-height: 1.05;
        color: #0f172a;
    }

    .return-metric-card__hint {
        margin-top: auto;
        font-size: 0.77rem;
        color: #64748b;
    }

    .return-row {
        transition: background 0.18s ease, transform 0.18s ease;
    }

    .return-row:hover {
        background: #f8fafc;
    }

    .return-row__code {
        display: inline-flex;
        align-items: center;
        gap: 0.55rem;
        font-weight: 700;
        color: #0f172a;
    }

    .return-row__dot {
        width: 0.45rem;
        height: 0.45rem;
        border-radius: 9999px;
        background: #fb7185;
    }

    .return-row__amount {
        font-weight: 800;
        color: #be123c;
    }

    .return-row__reason {
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
        max-width: 18rem;
        line-height: 1.35;
    }

    .return-drawer-overlay {
        position: fixed;
        inset: 0;
        z-index: 60;
        background: rgba(15, 23, 42, 0.36);
        opacity: 0;
        pointer-events: none;
        transition: opacity 0.24s ease;
    }

    .return-drawer-overlay.is-open {
        opacity: 1;
        pointer-events: auto;
    }

    .return-drawer {
        position: fixed;
        top: 0;
        right: 0;
        z-index: 70;
        width: min(100%, 36rem);
        height: 100vh;
        transform: translateX(100%);
        transition: transform 0.28s ease;
        pointer-events: none;
    }

    .return-drawer.is-open {
        transform: translateX(0);
        pointer-events: auto;
    }

    .return-drawer__shell {
        height: 100%;
        display: flex;
        flex-direction: column;
        background: #f8fafc;
        border-left: 1px solid rgba(226, 232, 240, 0.9);
        box-shadow: -20px 0 50px rgba(15, 23, 42, 0.16);
    }

    .return-drawer__header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 1rem;
        padding: 1.15rem 1.15rem 1rem;
        border-bottom: 1px solid rgba(226, 232, 240, 0.9);
        background: rgba(248, 250, 252, 0.92);
        backdrop-filter: blur(12px);
    }

    .return-drawer__eyebrow {
        margin: 0 0 0.25rem;
        font-size: 0.72rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.09em;
        color: #94a3b8;
    }

    .return-drawer__title {
        margin: 0;
        font-size: 1.15rem;
        line-height: 1.2;
        font-weight: 800;
        color: #0f172a;
    }

    .return-drawer__subtitle {
        margin: 0.35rem 0 0;
        font-size: 0.86rem;
        color: #64748b;
    }

    .return-drawer__close {
        width: 2.7rem;
        height: 2.7rem;
        border-radius: 9999px;
        border: 1px solid rgba(226, 232, 240, 0.95);
        background: #fff;
        color: #475569;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: background 0.18s ease, color 0.18s ease, transform 0.18s ease;
    }

    .return-drawer__close:hover {
        background: #f8fafc;
        color: #0f172a;
        transform: rotate(90deg);
    }

    .return-drawer__body {
        flex: 1;
        overflow-y: auto;
        padding: 1rem 1rem 1.3rem;
    }

    .return-drawer__loading,
    .return-drawer__empty {
        min-height: 16rem;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 0.85rem;
        text-align: center;
        color: #64748b;
    }

    .return-drawer__loading.hidden,
    .return-drawer__empty.hidden,
    #return-detail-main.hidden {
        display: none !important;
    }

    .return-drawer__empty-icon {
        width: 4rem;
        height: 4rem;
        border-radius: 1.3rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: linear-gradient(145deg, #fff1f2 0%, #ffffff 100%);
        color: #e11d48;
        box-shadow: inset 0 0 0 1px rgba(251, 113, 133, 0.18);
    }

    .return-drawer__hero {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 1rem;
        border-radius: 1.2rem;
        padding: 1rem 1.05rem;
        margin-bottom: 1rem;
        background: #fff;
        color: #0f172a;
        border: 1px solid rgba(226, 232, 240, 0.95);
        box-shadow: 0 10px 24px rgba(15, 23, 42, 0.05);
    }

    .return-drawer__hero-main {
        min-width: 0;
        flex: 1;
    }

    .return-drawer__hero-label {
        margin: 0 0 0.35rem;
        font-size: 0.76rem;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: #94a3b8;
    }

    .return-drawer__hero-value {
        margin: 0;
        font-size: clamp(1.45rem, 2vw, 2.2rem);
        font-weight: 900;
        line-height: 1.05;
        color: #be123c;
    }

    .return-drawer__hero-tags {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
        margin-top: 0.8rem;
    }

    .return-drawer__hero-tag {
        display: inline-flex;
        align-items: center;
        border-radius: 9999px;
        background: #f8fafc;
        border: 1px solid rgba(226, 232, 240, 0.95);
        padding: 0.38rem 0.7rem;
        font-size: 0.76rem;
        font-weight: 700;
        color: #334155;
    }

    .return-drawer__hero-tag--strong {
        background: #fee2e2;
        border-color: #fecaca;
        color: #be123c;
    }

    .return-drawer__hero-meta {
        display: flex;
        flex-direction: column;
        align-items: flex-end;
        gap: 0.45rem;
        font-size: 0.82rem;
        color: #64748b;
        text-align: right;
    }

    .return-detail-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.8rem;
        margin-bottom: 1rem;
    }

    .return-detail-grid--primary {
        margin-bottom: 1rem;
    }

    .return-detail-grid--secondary {
        margin-bottom: 0;
    }

    .return-detail-card,
    .return-detail-block {
        border-radius: 1rem;
        border: 1px solid rgba(226, 232, 240, 0.95);
        background: #fff;
        box-shadow: none;
    }

    .return-detail-card {
        padding: 0.95rem 1rem;
    }

    .return-detail-card--primary {
        background: #fff;
    }

    .return-detail-card--muted {
        background: #f8fafc;
    }

    .return-detail-card__label {
        margin: 0 0 0.32rem;
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: #94a3b8;
        font-weight: 800;
    }

    .return-detail-card__value {
        margin: 0;
        font-size: 0.95rem;
        line-height: 1.45;
        color: #0f172a;
        font-weight: 700;
        word-break: break-word;
    }

    .return-detail-block {
        padding: 1rem;
        margin-bottom: 1rem;
    }

    .return-detail-block__head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        margin-bottom: 0.9rem;
    }

    .return-detail-block__head h4 {
        margin: 0;
        font-size: 0.98rem;
        font-weight: 800;
        color: #0f172a;
    }

    .return-detail-block__badge {
        display: inline-flex;
        align-items: center;
        border-radius: 9999px;
        background: #f8fafc;
        color: #475569;
        padding: 0.38rem 0.65rem;
        font-size: 0.72rem;
        font-weight: 700;
    }

    .return-detail-block__badge--accent {
        background: #f1f5f9;
        color: #475569;
    }

    .return-detail-reason {
        border-radius: 1rem;
        background: #fff7ed;
        color: #7c2d12;
        padding: 0.85rem 0.95rem;
        line-height: 1.55;
        font-size: 0.9rem;
        min-height: 3.6rem;
        white-space: pre-wrap;
    }

    .return-item-stack {
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
    }

    .return-item {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        gap: 0.9rem;
        border-radius: 1.2rem;
        background: #fff;
        border: 1px solid rgba(226, 232, 240, 0.95);
        padding: 0.9rem;
        box-shadow: none;
    }

    .return-item__name {
        margin: 0 0 0.3rem;
        font-size: 1rem;
        font-weight: 800;
        color: #0f172a;
    }

    .return-item__sku {
        margin: 0 0 0.55rem;
        font-size: 0.78rem;
        color: #64748b;
        font-weight: 600;
    }

    .return-item__meta {
        display: flex;
        flex-wrap: wrap;
        gap: 0.45rem;
        align-items: center;
    }

    .return-item__chip {
        display: inline-flex;
        align-items: center;
        border-radius: 9999px;
        background: #fff;
        border: 1px solid rgba(226, 232, 240, 0.95);
        color: #475569;
        padding: 0.36rem 0.65rem;
        font-size: 0.74rem;
        font-weight: 700;
    }

    .return-item__qty {
        display: inline-flex;
        align-items: baseline;
        gap: 0.35rem;
        margin: 0 0 0.7rem;
        line-height: 1;
    }

    .return-item__qty-label {
        font-size: 0.72rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: #94a3b8;
    }

    .return-item__qty-value {
        font-size: 1.55rem;
        font-weight: 900;
        color: #be123c;
    }

    .return-item__amount {
        display: flex;
        flex-direction: column;
        justify-content: center;
        align-items: flex-end;
        gap: 0.2rem;
        min-width: 6.7rem;
    }

    .return-item__amount-label {
        font-size: 0.72rem;
        color: #94a3b8;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.06em;
    }

    .return-item__amount-value {
        font-size: 1.08rem;
        font-weight: 900;
        color: #be123c;
    }

    .mobile-menu-overlay {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(0, 0, 0, 0.5);
        z-index: 40;
    }

    .mobile-menu-overlay.active {
        display: block;
    }

    body.return-drawer-open {
        overflow: hidden;
    }

    @media (max-width: 1024px) {
        .sidebar-panel {
            position: fixed !important;
            left: 0;
            top: 0;
            height: 100vh;
            transform: translateX(-100%);
            transition: transform 0.3s ease;
            z-index: 50;
        }

        .sidebar-panel.open {
            transform: translateX(0);
        }

        #mobile-menu-toggle {
            display: flex !important;
        }
    }

    @media (min-width: 1025px) {
        #mobile-menu-toggle {
            display: none !important;
        }
    }

    @media (max-width: 767px) {
        .return-detail-grid {
            grid-template-columns: 1fr;
        }

        .return-drawer__hero {
            flex-direction: column;
        }

        .return-drawer__hero-meta {
            align-items: flex-start;
            text-align: left;
        }

        .return-item {
            grid-template-columns: 1fr;
        }

        .return-item__amount {
            align-items: flex-start;
        }

        .return-drawer {
            width: 100%;
        }

        .pos-table-scroll-frame thead tr:nth-child(2) th {
            top: 45px;
        }
    }
</style>

<script>
    const returnHistoryNonce = '<?php echo esc_js($nonce); ?>';
    const returnHistoryAjaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';

    let returnRows = [];
    let filteredReturnRows = [];
    let returnDrawerDetailCache = {};
    let currentReturnDetailId = 0;
    let isReturnListLoading = false;

    const returnColumnFilters = {
        code: '',
        sale_code: '',
        customer: '',
        cashier: '',
        items: '',
        total: '',
        created: '',
        reason: '',
    };

    function returnEsc(value) {
        return String(value || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function returnFormatNumber(value) {
        return Number(value || 0).toLocaleString('vi-VN');
    }

    function returnFormatMoney(value) {
        return returnFormatNumber(value) + 'đ';
    }

    function returnFormatMoney(value) {
        return Math.round(Number(value || 0)).toLocaleString('vi-VN') + 'đ';
    }

    function returnFormatDateTime(value) {
        const raw = String(value || '').trim();
        if (!raw) return '';
        const date = new Date(raw.replace(' ', 'T'));
        if (Number.isNaN(date.getTime())) return raw;
        const d = String(date.getDate()).padStart(2, '0');
        const m = String(date.getMonth() + 1).padStart(2, '0');
        const y = date.getFullYear();
        const h = String(date.getHours()).padStart(2, '0');
        const min = String(date.getMinutes()).padStart(2, '0');
        return d + '/' + m + '/' + y + ' ' + h + ':' + min;
    }

    function returnGetTodayIso() {
        const now = new Date();
        const y = now.getFullYear();
        const m = String(now.getMonth() + 1).padStart(2, '0');
        const d = String(now.getDate()).padStart(2, '0');
        return y + '-' + m + '-' + d;
    }

    function returnNormalizeText(value) {
        return String(value || '').toLowerCase().trim();
    }

    function returnGetRange() {
        const startInput = document.getElementById('return-start-date');
        const endInput = document.getElementById('return-end-date');
        const startDate = String(startInput?.value || '').trim();
        const endDate = String(endInput?.value || '').trim();
        if (!/^\d{4}-\d{2}-\d{2}$/.test(startDate) || !/^\d{4}-\d{2}-\d{2}$/.test(endDate)) {
            return null;
        }

        return startDate <= endDate
            ? { start: startDate, end: endDate }
            : { start: endDate, end: startDate };
    }

    function returnUpdateRangeLabel() {
        const el = document.getElementById('return-range-label');
        if (!el) return;

        const range = returnGetRange();
        if (!range) {
            el.textContent = 'Đang hiển thị toàn bộ dữ liệu hiện có.';
            return;
        }

        const [startY, startM, startD] = range.start.split('-');
        const [endY, endM, endD] = range.end.split('-');
        if (range.start === range.end) {
            el.textContent = 'Đang hiển thị dữ liệu ngày ' + startD + '/' + startM + '/' + startY + '.';
            return;
        }

        el.textContent = 'Đang hiển thị dữ liệu từ ' + startD + '/' + startM + '/' + startY + ' đến ' + endD + '/' + endM + '/' + endY + '.';
    }

    function returnGetColumnValue(row, key) {
        if (key === 'code') return row.code || '';
        if (key === 'sale_code') return row.sale_code || '';
        if (key === 'customer') return row.customer_name || 'Khách lẻ';
        if (key === 'cashier') return row.cashier_name || '';
        if (key === 'items') return String(row.item_count || 0);
        if (key === 'total') return returnFormatMoney(row.total_amount || 0);
        if (key === 'created') return returnFormatDateTime(row.created_at);
        if (key === 'reason') return row.reason || '';
        return '';
    }

    function returnApplyFilters() {
        const range = returnGetRange();

        filteredReturnRows = returnRows.filter(function (row) {
            const matchesDate = !range
                ? true
                : (function () {
                    const createdDate = String(row.created_at || '').slice(0, 10);
                    return createdDate >= range.start && createdDate <= range.end;
                })();

            if (!matchesDate) {
                return false;
            }

            return Object.keys(returnColumnFilters).every(function (key) {
                const keyword = returnNormalizeText(returnColumnFilters[key]);
                if (!keyword) return true;
                return returnNormalizeText(returnGetColumnValue(row, key)).includes(keyword);
            });
        });
    }

    function returnUpdateSummary() {
        const countEl = document.getElementById('return-summary-count');
        const amountEl = document.getElementById('return-summary-amount');
        const customerEl = document.getElementById('return-summary-customers');

        if (countEl) {
            countEl.textContent = returnFormatNumber(filteredReturnRows.length);
        }

        const totalAmount = filteredReturnRows.reduce(function (sum, row) {
            return sum + Number(row.total_amount || 0);
        }, 0);

        if (amountEl) {
            amountEl.textContent = returnFormatMoney(totalAmount);
        }

        const customerCount = new Set(
            filteredReturnRows
                .map(function (row) {
                    return returnNormalizeText((row.customer_name || 'Khách lẻ') + '|' + (row.customer_phone || ''));
                })
                .filter(Boolean)
        ).size;

        if (customerEl) {
            customerEl.textContent = returnFormatNumber(customerCount);
        }
    }

    function returnRenderRows() {
        const tbody = document.getElementById('return-list-body');
        if (!tbody) return;

        if (isReturnListLoading) {
            tbody.innerHTML = ''
                + '<tr id="return-loading-row">'
                + '  <td colspan="8" class="py-10">'
                + '    <div class="flex items-center justify-center gap-2 text-slate-500 text-sm">'
                + '      <div class="spinner"></div>'
                + '      <span>Đang tải lịch sử hoàn hàng...</span>'
                + '    </div>'
                + '  </td>'
                + '</tr>';
            return;
        }

        if (!filteredReturnRows.length) {
            tbody.innerHTML = '<tr id="return-list-empty"><td colspan="8" class="text-center text-slate-400 py-10">Không có phiếu hoàn nào trong khoảng đang lọc.</td></tr>';
            return;
        }

        tbody.innerHTML = filteredReturnRows.map(function (row) {
            return ''
                + '<tr class="return-row border-b border-slate-100 cursor-pointer" data-rid="' + Number(row.id || 0) + '">'
                + '  <td class="py-3 px-3">'
                + '    <div class="return-row__code"><span class="return-row__dot"></span><span>' + returnEsc(row.code || '') + '</span></div>'
                + '  </td>'
                + '  <td class="py-3 px-3 font-medium text-slate-700">' + returnEsc(row.sale_code || '-') + '</td>'
                + '  <td class="py-3 px-3">'
                + '    <div class="font-semibold text-slate-800">' + returnEsc(row.customer_name || 'Khách lẻ') + '</div>'
                + (row.customer_phone ? '<div class="text-xs text-slate-500 mt-1">' + returnEsc(row.customer_phone) + '</div>' : '')
                + '  </td>'
                + '  <td class="py-3 px-3">' + returnEsc(row.cashier_name || '-') + '</td>'
                + '  <td class="py-3 px-3 text-right font-semibold">' + returnFormatNumber(row.item_count || 0) + '</td>'
                + '  <td class="py-3 px-3 text-right"><span class="return-row__amount">' + returnFormatMoney(row.total_amount || 0) + '</span></td>'
                + '  <td class="py-3 px-3">' + returnEsc(returnFormatDateTime(row.created_at)) + '</td>'
                + '  <td class="py-3 px-3"><div class="return-row__reason" title="' + returnEsc(row.reason || '-') + '">' + returnEsc(row.reason || '-') + '</div></td>'
                + '</tr>';
        }).join('');
    }

    function returnSetLoading(isLoading) {
        isReturnListLoading = !!isLoading;
        const chip = document.getElementById('return-loading-chip');
        if (chip) {
            chip.classList.toggle('hidden', !isReturnListLoading);
            chip.classList.toggle('flex', isReturnListLoading);
        }
        returnRenderRows();
    }

    async function loadReturnList() {
        returnSetLoading(true);
        try {
            const fd = new FormData();
            fd.append('action', 'tgs_pos_list_return_orders');
            fd.append('nonce', returnHistoryNonce);

            const response = await fetch(returnHistoryAjaxUrl, {
                method: 'POST',
                body: fd,
                credentials: 'same-origin',
            });
            const json = await response.json();
            returnRows = json && json.success && Array.isArray(json.data?.items) ? json.data.items : [];
            returnApplyFilters();
            returnUpdateSummary();
            returnUpdateRangeLabel();
        } catch (error) {
            returnRows = [];
            filteredReturnRows = [];
            returnUpdateSummary();
        } finally {
            returnSetLoading(false);
            returnRenderRows();
        }
    }

    function returnOpenDrawer() {
        const overlay = document.getElementById('return-detail-overlay');
        const drawer = document.getElementById('return-detail-drawer');
        if (!overlay || !drawer) return;

        overlay.classList.remove('hidden');
        requestAnimationFrame(function () {
            overlay.classList.add('is-open');
            drawer.classList.add('is-open');
            drawer.setAttribute('aria-hidden', 'false');
            document.body.classList.add('return-drawer-open');
        });
    }

    function returnCloseDrawer() {
        const overlay = document.getElementById('return-detail-overlay');
        const drawer = document.getElementById('return-detail-drawer');
        if (!overlay || !drawer) return;

        overlay.classList.remove('is-open');
        drawer.classList.remove('is-open');
        drawer.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('return-drawer-open');

        setTimeout(function () {
            if (!overlay.classList.contains('is-open')) {
                overlay.classList.add('hidden');
            }
        }, 280);
    }

    function returnSetDrawerState(options) {
        const loadingEl = document.getElementById('return-detail-loading');
        const emptyEl = document.getElementById('return-detail-empty');
        const mainEl = document.getElementById('return-detail-main');

        if (loadingEl) loadingEl.classList.toggle('hidden', !options.loading);
        if (emptyEl) emptyEl.classList.toggle('hidden', !options.empty);
        if (mainEl) mainEl.classList.toggle('hidden', !options.main);
    }

    function returnRenderDetail(payload) {
        const header = payload?.header || {};
        const items = Array.isArray(payload?.items) ? payload.items : [];
        const customerText = (header.customer_name || 'Khách lẻ') + (header.customer_phone ? ' • ' + header.customer_phone : '');

        document.getElementById('return-detail-title').textContent = header.code || 'Phiếu hoàn';
        document.getElementById('return-detail-subtitle').textContent = 'Liên kết đơn gốc ' + (header.sale_code || '-') + ' • ID ' + (header.id || '-');
        document.getElementById('ret-d-total').textContent = returnFormatMoney(header.total_amount || 0);
        document.getElementById('ret-d-created').textContent = returnFormatDateTime(header.created_at);
        document.getElementById('ret-d-count').textContent = returnFormatNumber(header.item_count || items.length) + ' dòng';
        document.getElementById('ret-d-sale').textContent = header.sale_code || '-';
        document.getElementById('ret-d-customer').textContent = customerText;
        document.getElementById('ret-d-cashier').textContent = header.cashier_name || '-';
        document.getElementById('ret-d-code').textContent = header.code || '-';
        document.getElementById('ret-d-code-secondary').textContent = header.code || '-';
        document.getElementById('ret-d-reason').textContent = header.reason || 'Không có ghi chú.';
        document.getElementById('ret-d-items-summary').textContent = returnFormatNumber(items.length) + ' sản phẩm';

        const itemsContainer = document.getElementById('return-detail-items');
        if (itemsContainer) {
            itemsContainer.innerHTML = items.length
                ? items.map(function (item) {
                    const lineTotal = Number(item.quantity || 0) * Number(item.price || 0);
                    return ''
                        + '<article class="return-item">'
                        + '  <div>'
                        + '    <p class="return-item__name">' + returnEsc(item.product_name || 'Sản phẩm') + '</p>'
                        + '    <p class="return-item__sku">SKU: ' + returnEsc(item.product_sku || '-') + '</p>'
                        + '    <div class="return-item__qty">'
                        + '      <span class="return-item__qty-label">SL hoàn</span>'
                        + '      <span class="return-item__qty-value">' + returnFormatNumber(item.quantity || 0) + '</span>'
                        + '    </div>'
                        + '    <div class="return-item__meta">'
                        + '      <span class="return-item__chip">Đơn giá: ' + returnFormatMoney(item.price || 0) + '</span>'
                        + (Number(item.is_tracking || 0) === 1 ? '<span class="return-item__chip">Có tracking</span>' : '<span class="return-item__chip">Không tracking</span>')
                        + '    </div>'
                        + '  </div>'
                        + '  <div class="return-item__amount">'
                        + '    <span class="return-item__amount-label">Thành tiền</span>'
                        + '    <span class="return-item__amount-value">' + returnFormatMoney(lineTotal) + '</span>'
                        + '  </div>'
                        + '</article>';
                }).join('')
                : '<div class="text-center text-slate-400 py-8">Không có dòng sản phẩm trong phiếu hoàn này.</div>';
        }

        returnSetDrawerState({ loading: false, empty: false, main: true });
    }

    async function openReturnDetail(returnId) {
        const normalizedId = Number(returnId || 0);
        if (normalizedId <= 0) return;

        returnOpenDrawer();
        returnSetDrawerState({ loading: true, empty: false, main: false });

        if (returnDrawerDetailCache[normalizedId]) {
            returnRenderDetail(returnDrawerDetailCache[normalizedId]);
            return;
        }

        try {
            const fd = new FormData();
            fd.append('action', 'tgs_pos_get_return_detail');
            fd.append('nonce', returnHistoryNonce);
            fd.append('return_id', String(normalizedId));

            const response = await fetch(returnHistoryAjaxUrl, {
                method: 'POST',
                body: fd,
                credentials: 'same-origin',
            });
            const json = await response.json();

            if (!json.success || !json.data) {
                throw new Error(json?.data?.message || 'Không tải được chi tiết phiếu hoàn.');
            }

            returnDrawerDetailCache[normalizedId] = json.data;
            returnRenderDetail(json.data);
        } catch (error) {
            document.getElementById('return-detail-title').textContent = 'Không tải được dữ liệu';
            document.getElementById('return-detail-subtitle').textContent = error.message || 'Đã xảy ra lỗi khi tải chi tiết.';
            returnSetDrawerState({ loading: false, empty: true, main: false });
        }
    }

    function bindReturnEvents() {
        document.querySelectorAll('.return-column-filter').forEach(function (input) {
            input.addEventListener('input', function (event) {
                const key = event.target.getAttribute('data-col-filter');
                if (!key || !(key in returnColumnFilters)) return;
                returnColumnFilters[key] = event.target.value || '';
                returnApplyFilters();
                returnUpdateSummary();
                returnRenderRows();
            });
        });

        const applyButton = document.getElementById('return-apply-date');
        if (applyButton) {
            applyButton.addEventListener('click', function () {
                returnApplyFilters();
                returnUpdateSummary();
                returnUpdateRangeLabel();
                returnRenderRows();
            });
        }

        const resetButton = document.getElementById('return-reset-date');
        if (resetButton) {
            resetButton.addEventListener('click', function () {
                const today = window.posGetTodayIso ? window.posGetTodayIso() : returnGetTodayIso();
                if (window.posSetDateInputValue) {
                    window.posSetDateInputValue('return-start-date', today);
                    window.posSetDateInputValue('return-end-date', today);
                } else {
                    const startInput = document.getElementById('return-start-date');
                    const endInput = document.getElementById('return-end-date');
                    if (startInput) startInput.value = today;
                    if (endInput) endInput.value = today;
                }
                if (window.posRefreshTodayButtons) window.posRefreshTodayButtons();
                returnApplyFilters();
                returnUpdateSummary();
                returnUpdateRangeLabel();
                returnRenderRows();
            });
        }

        const listBody = document.getElementById('return-list-body');
        if (listBody) {
            listBody.addEventListener('click', function (event) {
                const row = event.target.closest('tr[data-rid]');
                if (!row) return;
                event.preventDefault();
                openReturnDetail(Number(row.getAttribute('data-rid') || 0));
            });
        }

        const overlay = document.getElementById('return-detail-overlay');
        if (overlay) {
            overlay.addEventListener('click', returnCloseDrawer);
        }

        const closeButton = document.getElementById('return-detail-close');
        if (closeButton) {
            closeButton.addEventListener('click', returnCloseDrawer);
        }

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                returnCloseDrawer();
            }
        });
    }

    function toggleMobileMenu() {
        const sidebar = document.querySelector('.sidebar-panel');
        const overlay = document.getElementById('mobile-menu-overlay');
        if (!sidebar || !overlay) return;
        sidebar.classList.toggle('open');
        overlay.classList.toggle('active');
    }

    function closeMobileMenu() {
        const sidebar = document.querySelector('.sidebar-panel');
        const overlay = document.getElementById('mobile-menu-overlay');
        if (!sidebar || !overlay) return;
        sidebar.classList.remove('open');
        overlay.classList.remove('active');
    }

    (function seedReturnDateInputs() {
        const today = window.posGetTodayIso ? window.posGetTodayIso() : returnGetTodayIso();
        const startInput = document.getElementById('return-start-date');
        const endInput = document.getElementById('return-end-date');
        if (startInput && !startInput.value) {
            if (window.posSetDateInputValue) {
                window.posSetDateInputValue(startInput, today);
            } else {
                startInput.value = today;
            }
        }
        if (endInput && !endInput.value) {
            if (window.posSetDateInputValue) {
                window.posSetDateInputValue(endInput, today);
            } else {
                endInput.value = today;
            }
        }
        if (window.posRefreshTodayButtons) window.posRefreshTodayButtons();
        returnUpdateRangeLabel();
    })();

    document.addEventListener('DOMContentLoaded', function () {
        bindReturnEvents();
        loadReturnList();
    });
</script>

<?php tgs_pos_layout_footer(); ?>
