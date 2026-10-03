<?php

/**
 * SẮP XẾP KỆ KIỂM KHO (Thiết lập → Sắp xếp kệ kiểm kho) — thứ tự mã + tên kệ riêng của shop.
 * Màn Kiểm hàng trên điện thoại xếp theo cấu hình này. Logic: assets/js/pos-shelf-layout.js,
 * máy chủ: functions/ajax/class-tgs-pos-ajax-shelf-layout.php.
 */
if (!defined('ABSPATH')) {
    exit;
}
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('Sắp xếp kệ kiểm kho', 'shelf_layout');
$shl_js = TMDPOS_PLUGIN_PATH . 'assets/js/pos-shelf-layout.js';
?>
<style>
    .shl-wrap { font-size: 14px; color: #0f172a; }
    .shl-card { background: #fff; border-radius: 14px; box-shadow: 0 1px 3px rgba(15,23,42,.08); padding: 16px 18px; margin-bottom: 14px; }
    .shl-head h1 { font-size: 20px; font-weight: 800; margin: 0 0 4px; }
    .shl-head p { margin: 0; color: #64748b; font-size: 13px; line-height: 1.5; }
    .shl-status { margin-top: 10px; font-size: 13px; padding: 8px 12px; border-radius: 10px; background: #f1f5f9; color: #334155; }
    .shl-status.is-on { background: #ecfdf5; color: #065f46; }
    .shl-status b.dirty { color: #b45309; }
    .shl-bar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 12px; }
    .shl-btn { padding: 8px 14px; border-radius: 10px; border: 1px solid #cbd5e1; background: #fff; font-size: 13px; font-weight: 600; cursor: pointer; color: #0f172a; }
    .shl-btn:hover { background: #f8fafc; }
    .shl-btn--pri { background: #2563eb; border-color: #2563eb; color: #fff; }
    .shl-btn--pri:hover { background: #1d4ed8; }
    .shl-btn--ok { background: #16a34a; border-color: #16a34a; color: #fff; }
    .shl-btn--ok:hover { background: #15803d; }
    .shl-btn--danger { color: #b91c1c; border-color: #fecaca; }
    .shl-btn:disabled { opacity: .5; cursor: not-allowed; }
    .shl-ref { display: inline-flex; gap: 6px; align-items: center; padding: 4px 6px 4px 10px; border: 1px dashed #cbd5e1; border-radius: 10px; }
    .shl-ref select { padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 13px; max-width: 320px; }
    .shl-search { padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 13px; min-width: 240px; }
    .shl-shelf { border: 1px solid #e2e8f0; border-radius: 12px; margin-bottom: 12px; background: #fff; }
    .shl-shelf__head { display: flex; gap: 8px; align-items: center; padding: 8px 10px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; border-radius: 12px 12px 0 0; }
    .shl-shelf__head input { flex: 1; min-width: 120px; max-width: 360px; font-weight: 700; font-size: 14px; padding: 6px 10px; border: 1px solid #cbd5e1; border-radius: 8px; }
    .shl-shelf__count { color: #64748b; font-size: 12px; white-space: nowrap; }
    .shl-shelf__tools { margin-left: auto; display: flex; gap: 4px; }
    .shl-ico { border: 1px solid #e2e8f0; background: #fff; border-radius: 8px; padding: 4px 8px; cursor: pointer; font-size: 12px; }
    .shl-ico:hover { background: #f1f5f9; }
    .shl-handle { cursor: grab; color: #94a3b8; user-select: none; padding: 0 4px; font-size: 16px; }
    .shl-list { list-style: none; margin: 0; padding: 4px 0; min-height: 34px; }
    .shl-list li { display: flex; align-items: center; gap: 8px; padding: 4px 10px; border-bottom: 1px solid #f1f5f9; font-size: 13px; }
    .shl-list li:last-child { border-bottom: 0; }
    .shl-list li.is-unknown .shl-name { color: #94a3b8; font-style: italic; }
    .shl-list li.is-hit { background: #fef9c3; }
    .shl-list li.sortable-ghost { background: #dbeafe; }
    .shl-stt { width: 42px; color: #94a3b8; text-align: right; font-variant-numeric: tabular-nums; }
    .shl-sku { width: 120px; font-weight: 600; font-variant-numeric: tabular-nums; }
    .shl-name { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .shl-qty { width: 70px; text-align: right; color: #475569; font-variant-numeric: tabular-nums; }
    .shl-row-tools { display: flex; gap: 4px; }
    .shl-row-tools select { font-size: 12px; padding: 2px 4px; border: 1px solid #e2e8f0; border-radius: 6px; max-width: 150px; }
    .shl-unplaced .shl-shelf__head { background: #fff7ed; }
    .shl-empty { text-align: center; color: #64748b; padding: 30px 10px; line-height: 1.7; }
    .shl-shelf.is-collapsed .shl-list { display: none; }
</style>

<div class="pos-page-shell flex-1 overflow-y-auto p-6 shl-wrap" id="shl-app">
    <div class="shl-card shl-head">
        <h1>Sắp xếp kệ kiểm kho</h1>
        <p>Xếp mã hàng theo đúng thứ tự kệ của shop mình. Màn <b>Kiểm hàng trên điện thoại</b> (Kiểm tổng, Kiểm đặc biệt hôm nay / hôm qua)
            sẽ hiện theo thứ tự này, chia theo tên kệ — đi một vòng là kiểm xong. Chưa cấu hình thì điện thoại xếp như cũ (theo nhóm hàng).</p>
        <div class="shl-status" id="shl-status">Đang tải…</div>

        <div class="shl-bar">
            <button type="button" class="shl-btn" id="shl-start">Bắt đầu từ thứ tự hiện tại</button>
            <button type="button" class="shl-btn" id="shl-template">⬇ Tải file mẫu Excel</button>
            <button type="button" class="shl-btn shl-btn--pri" id="shl-import">⬆ Nhập Excel</button>
            <input type="file" id="shl-file" accept=".xlsx,.xls,.csv" style="display:none">
            <span class="shl-ref" id="shl-ref" style="display:none">
                <span style="font-size:12px;color:#64748b">Tham khảo shop khác:</span>
                <select id="shl-ref-select"></select>
                <button type="button" class="shl-btn" id="shl-ref-load">Lấy mẫu</button>
            </span>
        </div>
        <div class="shl-bar">
            <button type="button" class="shl-btn" id="shl-add">+ Thêm kệ</button>
            <input type="search" class="shl-search" id="shl-search" placeholder="Tìm mã / tên trong danh sách…">
            <span style="flex:1"></span>
            <button type="button" class="shl-btn shl-btn--danger" id="shl-clear">Xoá cấu hình</button>
            <button type="button" class="shl-btn shl-btn--ok" id="shl-save">Lưu cấu hình</button>
        </div>
        <p style="margin-top:10px">File Excel: cột <b>Mã hàng</b> (bắt buộc), <b>Tên hàng</b> (để tham khảo), <b>Kệ</b> (không bắt buộc — ô trống lấy theo kệ dòng trên).
            Thứ tự dòng = thứ tự đi kiểm. Không có cột Kệ thì vào 1 kệ, sau đó bấm <b>✂</b> ở dòng bất kỳ để tách kệ từ dòng đó. Kéo <b>≡</b> để đổi chỗ (kéo được sang kệ khác).</p>
    </div>

    <div id="shl-shelves"></div>
</div>

<script src="https://cdn.jsdelivr.net/npm/xlsx-js-style@1.2.0/dist/xlsx.bundle.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<?php if (file_exists($shl_js)) : ?>
    <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-shelf-layout.js'); ?>?ver=<?php echo (int) filemtime($shl_js); ?>"></script>
<?php endif; ?>
<?php tgs_pos_layout_footer(); ?>
