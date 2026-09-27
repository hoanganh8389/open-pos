<?php

/**
 * Màn hình "Phiếu nội bộ" của POS.
 *
 * Chỉ dựng khung; toàn bộ dữ liệu đổ vào bằng AJAX qua
 * assets/js/pos-internal-transfers.js. Nghiệp vụ nằm ở
 * TGS_POS_Internal_Transfer_Service — xem docs/phieu-noi-bo.md.
 *
 * Header, card và filter khai báo class POS rõ ràng; hệ thống không còn đoán
 * cấu trúc từ thẻ <h1>. Class pit-* chỉ dành cho phần nghiệp vụ đặc thù.
 *
 * Nút và thẻ dùng class pos-btn / pos-page-card / pos-control của hệ thống để
 * trông giống hệt các trang POS khác; chỉ những gì hệ thống chưa có mới đặt
 * class riêng tiền tố pit-.
 */

if (!defined('ABSPATH')) {
    exit;
}

$nonce = wp_create_nonce('tmd_pos_nonce');

$css_path = TMDPOS_PLUGIN_PATH . 'assets/css/pos-internal-transfers.css';
$js_path  = TMDPOS_PLUGIN_PATH . 'assets/js/pos-internal-transfers.js';

wp_enqueue_style(
    'tgs-pos-internal-transfers',
    TMDPOS_PLUGIN_URL . 'assets/css/pos-internal-transfers.css',
    [],
    file_exists($css_path) ? filemtime($css_path) : null
);
wp_enqueue_script(
    'tgs-pos-internal-transfers',
    TMDPOS_PLUGIN_URL . 'assets/js/pos-internal-transfers.js',
    [],
    file_exists($js_path) ? filemtime($js_path) : null,
    true
);

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('Phiếu nội bộ', 'internal_transfers');
?>

<main id="pos-internal-transfers" class="pos-page-shell pit-page pos-report-compact">
  <div class="pos-report-workspace" id="pit-list-view">
    <aside class="pos-page-card pit-filters pos-filter-panel">
      <div class="pos-report-sidebar-title">
        <span>Phiếu nội bộ</span>
        <button type="button" data-report-sidebar-toggle aria-label="Thu gọn tiêu chí" title="Thu gọn tiêu chí">‹</button>
      </div>
    <div class="pit-stats" aria-label="Lọc nhanh phiếu nội bộ">
        <button type="button" class="pit-stat" data-dir="in" data-status="all" data-pos-ui-keep="1">
            <span class="pit-stat-body">
                <span class="pit-stat-label">Hàng về shop</span>
                <span class="pit-stat-value" id="pit-stat-in-value">–</span>
            </span>
        </button>

        <button type="button" class="pit-stat" data-dir="out" data-status="all" data-pos-ui-keep="1">
            <span class="pit-stat-body">
                <span class="pit-stat-label">Hàng xuất đi</span>
                <span class="pit-stat-value" id="pit-stat-out-value">–</span>
            </span>
        </button>

        <button type="button" class="pit-stat" data-dir="all" data-status="pending" data-pos-ui-keep="1">
            <span class="pit-stat-body">
                <span class="pit-stat-label">Chờ duyệt</span>
                <span class="pit-stat-value" id="pit-stat-todo-value">–</span>
            </span>
        </button>
    </div>

        <div class="pos-filter-grid pit-filter-single-row">
            <!--
              Cố ý KHÔNG dùng type="date": khung POS tự bind flatpickr cho mọi
              input[type=date] với allowInput:false, nhân viên không gõ tay được.
              Ở đây tự bind flatpickr với allowInput:true — vừa bấm lịch chọn
              được, vừa gõ tay được. Định dạng lấy theo cài đặt của WordPress.

              Vẫn dùng class pos-filter-input để giữ cùng chuẩn chiều cao, viền
              và font với các bộ lọc POS khác.
            -->
            <label class="pos-filter-label" for="pit-f-from">
                <span class="pos-filter-label-text">Từ ngày</span>
                <input type="text" id="pit-f-from" class="pos-filter-input pit-date" autocomplete="off"
                    placeholder="dd/mm/yyyy">
            </label>

            <label class="pos-filter-label" for="pit-f-to">
                <span class="pos-filter-label-text">Đến ngày</span>
                <input type="text" id="pit-f-to" class="pos-filter-input pit-date" autocomplete="off"
                    placeholder="dd/mm/yyyy">
            </label>

            <button type="button" id="pit-f-apply" class="pos-btn pos-btn-primary">Lọc theo ngày</button>
            <button type="button" data-range="today" class="pos-btn pos-btn-secondary pos-today-btn" data-pos-ui-keep="1">
                <span class="pos-today-btn__label">Hôm nay</span>
                <span class="pos-today-btn__state">• Đã chọn</span>
            </button>
        </div>
        <div class="pos-report-sidebar-actions">
            <button type="button" id="pit-sync" class="pos-btn pos-btn-primary">Đồng bộ HTsoft</button>
            <button type="button" id="pit-refresh" class="pos-btn pos-btn-secondary">Làm mới</button>
            <button type="button" id="pit-log-open" class="pos-btn pos-btn-secondary" title="Xem nhật ký đồng bộ &amp; thay đổi (10 ngày gần nhất)">📓 Nhật ký thay đổi</button>
        </div>
    </aside>

    <div class="pos-operation-main">
    <section class="pos-page-card pit-table-card pos-report-table-card">
        <div class="overflow-x-auto pos-table-scroll-frame pit-table-wrap">
            <table id="pit-table" class="pos-table min-w-full text-sm pos-smart-grid" data-pos-smart-grid="1"
                data-smart-grid-stt="false" data-grid-schema="internal-transfers-compact-1" data-pos-excel-tools="off">
                <colgroup>
                    <col style="width:48px">
                    <col style="width:105px">
                    <col style="width:145px">
                    <col style="width:190px">
                    <col style="width:105px">
                    <col style="width:90px">
                    <col style="width:90px">
                    <col style="width:145px">
                    <col style="width:115px">
                    <col style="width:160px">
                </colgroup>
                <thead>
                    <tr class="pos-table-head-row">
                        <th class="pos-table-th text-center" data-type="number" data-grid-width="48">STT</th>
                        <th class="pos-table-th" data-grid-width="105">Hướng</th>
                        <th class="pos-table-th" data-grid-width="145">Mã phiếu</th>
                        <th class="pos-table-th" data-grid-width="190" data-grid-grow="1">Nơi đối ứng</th>
                        <th class="pos-table-th" data-type="date" data-grid-width="105">Ngày</th>
                        <th class="pos-table-th-right" data-type="number" data-grid-width="90">Mặt hàng</th>
                        <th class="pos-table-th-right" data-type="number" data-grid-width="90">Tổng SL</th>
                        <th class="pos-table-th" data-grid-width="145">Chứng từ</th>
                        <th class="pos-table-th" data-grid-width="115">Trạng thái</th>
                        <th class="pos-table-th" data-grid-width="160">Ghi chú</th>
                    </tr>
                </thead>
                <tbody id="pit-list">
                    <tr><td colspan="10" class="pit-table-empty">Đang tải phiếu…</td></tr>
                </tbody>
                <tfoot id="pit-table-foot">
                    <tr>
                        <td colspan="5" id="pit-foot-count">Tổng trang: 0 phiếu</td>
                        <td class="pit-num" id="pit-foot-lines">0</td>
                        <td class="pit-num" id="pit-foot-quantity">0</td>
                        <td colspan="3"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </section>

    <div class="pit-pager" id="pit-pager"></div>
    </div>
  </div>

  <!-- Màn chi tiết thay cho modal: dùng trọn vùng làm việc như các trang detail khác. -->
  <section class="pos-page-card pit-detail-view" id="pit-detail-view" aria-labelledby="pit-m-title" hidden>
      <div class="pit-detail-head">
          <button type="button" class="pos-btn pos-btn-secondary pit-detail-back" data-pit-close="1" data-pos-ui-keep="1">← Danh sách phiếu</button>
          <div class="pit-detail-heading">
              <h2 class="pit-modal-title" id="pit-m-title">Chi tiết phiếu</h2>
              <p class="pit-subtitle" id="pit-m-subtitle"></p>
          </div>
          <div class="pit-detail-actions" id="pit-m-actions"></div>
      </div>

      <div class="pit-detail-body" id="pit-m-body"></div>

      <div class="pit-detail-foot">
          <span class="pit-modal-msg" id="pit-m-msg"></span>
      </div>
  </section>
</main>

<!--
  Hộp thoại xác nhận riêng. Không dùng confirm()/prompt() của trình duyệt:
  trang chạy trong iframe "Tiện ích" nên popup hệ thống hiện đè giữa màn hình,
  trông lạc lõng và không đọc được đang thao tác trên phiếu nào.
-->
<div class="pit-modal pit-ask" id="pit-ask" role="dialog" aria-modal="true" aria-labelledby="pit-ask-title">
    <div class="pit-modal-backdrop" data-pit-ask-close="1"></div>
    <div class="pit-modal-panel pit-ask-panel">
        <div class="pit-ask-body">
            <h2 class="pit-modal-title" id="pit-ask-title">Xác nhận</h2>
            <p class="pit-ask-message" id="pit-ask-message"></p>

            <div class="pit-ask-field" id="pit-ask-field" style="display:none">
                <label for="pit-ask-input" id="pit-ask-label">Lý do</label>
                <textarea id="pit-ask-input" class="pos-control" rows="3"></textarea>
                <span class="pit-ask-error" id="pit-ask-error"></span>
            </div>

            <div class="pit-ask-field" id="pit-ask-pass-field" style="display:none">
                <label for="pit-ask-pass" id="pit-ask-pass-label">Mật khẩu</label>
                <input type="password" id="pit-ask-pass" class="pos-control" autocomplete="off" inputmode="text">
                <span class="pit-ask-error" id="pit-ask-pass-error"></span>
            </div>
        </div>
        <div class="pit-modal-foot">
            <button type="button" class="pos-btn pos-btn-secondary" data-pit-ask-close="1" data-pos-ui-keep="1">Quay lại</button>
            <button type="button" class="pos-btn pos-btn-primary" id="pit-ask-ok" data-pos-ui-keep="1">Xác nhận</button>
        </div>
    </div>
</div>

<!--
  Modal TOÀN TRANG báo phiếu chuyển kho vừa đồng bộ từ HTsoft. Chỉ để BÁO — dữ liệu
  (phiếu + tồn) đã tự cập nhật nền. Nhân viên đọc rồi bấm "Đã hiểu".
-->
<div class="pit-modal pit-sync-modal" id="pit-sync-modal" role="alertdialog" aria-modal="true" aria-labelledby="pit-sync-modal-title">
    <div class="pit-modal-backdrop" data-pit-sync-close="1"></div>
    <div class="pit-modal-panel pit-sync-panel">
        <div class="pit-sync-icon" aria-hidden="true">🔄</div>
        <h2 class="pit-modal-title" id="pit-sync-modal-title">Có phiếu chuyển kho mới</h2>
        <p class="pit-sync-message" id="pit-sync-modal-message"></p>
        <p class="pit-sync-note">Danh sách đã tự động cập nhật. Xem tab <b>“Chờ duyệt”</b> nếu có hàng cần nhận và bấm <b>Duyệt</b>.</p>
        <div class="pit-modal-foot pit-sync-foot">
            <button type="button" class="pos-btn pos-btn-primary" id="pit-sync-ok" data-pit-sync-close="1" data-pos-ui-keep="1">Đã hiểu</button>
        </div>
    </div>
</div>

<!--
  NHẬT KÝ THAY ĐỔI (JSONL, 10 ngày). Hiển thị thân thiện: ai (HTsoft/Shop) đã kéo/sửa/
  duyệt/gỡ phiếu nào, lúc nào. Giúp nhiều người tra cứu nguyên nhân lệch tồn.
-->
<div class="pit-modal pit-log-modal" id="pit-log-modal" role="dialog" aria-modal="true" aria-labelledby="pit-log-title">
    <div class="pit-modal-backdrop" data-pit-log-close="1"></div>
    <div class="pit-modal-panel pit-log-panel">
        <div class="pit-modal-head">
            <div>
                <h2 class="pit-modal-title" id="pit-log-title">📓 Nhật ký thay đổi chuyển kho</h2>
                <p class="pit-subtitle">Ghi lại việc đồng bộ &amp; can thiệp từ HTsoft và thao tác của shop. Tự lưu tối đa <b>10 ngày</b> gần nhất.</p>
            </div>
            <button type="button" class="pit-close" data-pit-log-close="1" aria-label="Đóng" data-pos-ui-keep="1">&times;</button>
        </div>
        <div class="pit-log-toolbar">
            <div class="pit-log-filters" id="pit-log-filters">
                <button type="button" class="pit-log-chip is-active" data-log-filter="all">Tất cả</button>
                <button type="button" class="pit-log-chip" data-log-filter="htsoft">Từ HTsoft</button>
                <button type="button" class="pit-log-chip" data-log-filter="shop">Từ Shop</button>
                <button type="button" class="pit-log-chip" data-log-filter="alert">Cần chú ý</button>
            </div>
            <button type="button" class="pos-btn pos-btn-secondary" id="pit-log-reload" data-pos-ui-keep="1">↻ Tải lại</button>
        </div>
        <div class="pit-modal-body pit-log-body" id="pit-log-body">
            <div class="pit-log-empty">Đang tải nhật ký…</div>
        </div>
    </div>
</div>

<style>
    .pit-sync-panel { max-width: 460px; text-align: center; padding: 28px 26px 22px; }
    .pit-sync-icon { font-size: 46px; line-height: 1; margin-bottom: 8px; }
    .pit-sync-message { font-size: 16px; font-weight: 600; margin: 6px 0 10px; }
    .pit-sync-note { font-size: 13px; color: #555; margin: 0 0 18px; }
    .pit-sync-foot { justify-content: center; }
    .pit-sync-foot .pos-btn { min-width: 140px; }

    /* --- Nhật ký thay đổi --- */
    .pit-log-panel { max-width: 1080px; width: 96vw; display: flex; flex-direction: column; max-height: 90vh; }
    .pit-log-toolbar { display: flex; align-items: center; justify-content: space-between; gap: 10px;
        padding: 10px 18px; border-bottom: 1px solid #eee; flex-wrap: wrap; }
    .pit-log-filters { display: flex; gap: 6px; flex-wrap: wrap; }
    .pit-log-chip { border: 1px solid #d6dae0; background: #fff; color: #444; border-radius: 999px;
        padding: 5px 13px; font-size: 13px; cursor: pointer; transition: all .12s; }
    .pit-log-chip:hover { border-color: #9aa4b0; }
    .pit-log-chip.is-active { background: #2563eb; border-color: #2563eb; color: #fff; }
    .pit-log-body { overflow-y: auto; padding: 8px 14px 16px; }
    .pit-log-empty { text-align: center; color: #888; padding: 34px 12px; font-size: 14px; }
    .pit-log-item { display: flex; gap: 12px; padding: 12px 8px; border-bottom: 1px solid #f0f1f3; }
    .pit-log-item:last-child { border-bottom: 0; }
    .pit-log-ico { font-size: 22px; line-height: 1.2; flex: 0 0 26px; text-align: center; }
    .pit-log-main { flex: 1 1 auto; min-width: 0; }
    .pit-log-ttl { font-size: 14px; font-weight: 600; color: #1f2937; margin: 0 0 3px; }
    .pit-log-meta { font-size: 12.5px; color: #555; display: flex; flex-wrap: wrap; gap: 4px 12px; }
    .pit-log-meta b { color: #111; font-weight: 600; }
    .pit-log-detail { font-size: 12.5px; color: #6b7280; margin-top: 3px; }
    .pit-log-when { flex: 0 0 auto; font-size: 12px; color: #94a3b8; white-space: nowrap; text-align: right; }
    .pit-log-badge { display: inline-block; font-size: 11px; font-weight: 600; border-radius: 6px;
        padding: 1px 7px; margin-left: 6px; }
    .pit-log-badge.htsoft { background: #fef3c7; color: #92400e; }
    .pit-log-badge.shop { background: #dbeafe; color: #1e40af; }
    .pit-log-item.tone-red   { background: #fef2f2; border-radius: 8px; }
    .pit-log-item.tone-green .pit-log-ttl { color: #166534; }
    .pit-log-item.tone-red   .pit-log-ttl { color: #b91c1c; }
    .pit-log-item.tone-amber .pit-log-ttl { color: #92400e; }
    .pit-log-dir { display: inline-block; font-size: 11px; border: 1px solid #cbd5e1; border-radius: 6px;
        padding: 0 6px; color: #475569; }
    /* Chi tiết 1 dòng nhật ký: thay đổi trước → sau, dòng hàng, dấu vết HTsoft */
    .pit-log-more { margin-top: 6px; font-size: 12px; font-weight: 600; color: #1d4ed8; background: #eff6ff;
        border: 1px solid #bfdbfe; border-radius: 6px; padding: 2px 9px; cursor: pointer; }
    .pit-log-more:hover { background: #dbeafe; }
    .pit-log-x { margin-top: 8px; background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; padding: 10px; }
    .pit-log-x h5 { font-size: 12.5px; font-weight: 700; color: #374151; margin: 8px 0 4px; }
    .pit-log-x h5:first-child { margin-top: 0; }
    .pit-log-x table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
    .pit-log-x th, .pit-log-x td { border-bottom: 1px solid #f1f5f9; padding: 4px 6px; text-align: left; vertical-align: top; }
    .pit-log-x th { color: #64748b; font-weight: 600; background: #f8fafc; }
    .pit-log-x td.num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .pit-log-x .k-add { color: #15803d; font-weight: 600; }
    .pit-log-x .k-remove { color: #b91c1c; font-weight: 600; }
    .pit-log-x .k-change { color: #b45309; font-weight: 600; }
    .pit-log-x .old { color: #94a3b8; text-decoration: line-through; }
    .pit-log-x .new { color: #111827; font-weight: 600; }
    .pit-log-x .trace { display: grid; grid-template-columns: max-content 1fr; gap: 2px 12px; font-size: 12.5px; }
    .pit-log-x .trace span:nth-child(odd) { color: #64748b; }
    .pit-log-x pre { font-size: 11px; background: #f8fafc; border-radius: 6px; padding: 8px; max-height: 220px;
        overflow: auto; white-space: pre-wrap; word-break: break-all; margin: 4px 0 0; }
    .pit-log-x .copy { font-size: 11px; margin-left: 6px; color: #2563eb; cursor: pointer; background: none; border: 0; }
</style>

<div class="pit-toast" id="pit-toast" role="status" aria-live="polite"></div>

<script>
    window.posInternalTransferConfig = {
        ajaxUrl: <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,
        nonce: <?php echo wp_json_encode($nonce); ?>,
        // Định dạng ngày lấy từ Cài đặt → Chung của WordPress, không tự chế.
        dateFormat: <?php echo wp_json_encode(get_option('date_format', 'd/m/Y')); ?>
    };
</script>

<?php tgs_pos_layout_footer(); ?>
