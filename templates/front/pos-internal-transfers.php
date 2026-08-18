<?php

/**
 * Màn hình "Phiếu nội bộ" của POS.
 *
 * Chỉ dựng khung; toàn bộ dữ liệu đổ vào bằng AJAX qua
 * assets/js/pos-internal-transfers.js. Nghiệp vụ nằm ở
 * TGS_POS_Internal_Transfer_Service — xem docs/phieu-noi-bo.md.
 *
 * ⚠ Cấu trúc DOM ở đây không tùy tiện đổi được.
 * assets/js/pos-ui-system.js tự "chuẩn hóa" mọi trang POS: nó tìm thẻ <h1>,
 * leo ngược lên tới con trực tiếp của khung trang rồi coi thẻ đó là THANH TIÊU
 * ĐỀ — mọi anh em còn lại của <h1> bị gom vào một div flex NGANG.
 * Vì vậy <h1> phải nằm trong .pit-head, và .pit-head phải là con trực tiếp của
 * khung trang. Bọc thêm một lớp div quanh tất cả là vỡ layout ngay.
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

<div class="pos-page-shell pit-page">

    <div class="pit-head">
        <h1 class="pit-title">Phiếu nội bộ</h1>
        <button type="button" id="pit-refresh" class="pos-btn pos-btn-secondary">Làm mới</button>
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

    <div class="pos-page-card pit-filters">
        <div class="pit-filter-grid">
            <div class="pit-field pit-search">
                <label for="pit-f-search">Tìm mã phiếu / chứng từ / ghi chú / tên, mã kho shop</label>
                <input type="search" id="pit-f-search" class="pos-control"
                    placeholder="Ví dụ: MNB-260814, vinh tuong, 2001">
            </div>

            <div class="pit-field">
                <label for="pit-f-direction">Hướng phiếu</label>
                <select id="pit-f-direction" class="pos-control">
                    <option value="all">Tất cả</option>
                    <option value="in">Hàng về shop</option>
                    <option value="out">Hàng xuất đi</option>
                </select>
            </div>

            <div class="pit-field">
                <label for="pit-f-status">Trạng thái duyệt</label>
                <select id="pit-f-status" class="pos-control">
                    <option value="all">Tất cả</option>
                    <option value="pending">Chờ duyệt</option>
                    <option value="approved">Đã duyệt</option>
                    <option value="rejected">Đã hủy</option>
                </select>
            </div>

            <!--
              Cố ý KHÔNG dùng type="date": khung POS tự bind flatpickr cho mọi
              input[type=date] với allowInput:false, nhân viên không gõ tay được.
              Ở đây tự bind flatpickr với allowInput:true — vừa bấm lịch chọn
              được, vừa gõ tay được. Định dạng lấy theo cài đặt của WordPress.

              Hai ô ngày đi liền nhau trên một hàng, chỉ một nhãn "Khoảng ngày"
              cho cả cụm. Từng ô đeo thêm nhãn con nữa thì thành hai tầng chữ
              chồng nhau — gợi ý dd/mm/yyyy trong ô là đủ hiểu.
            -->
            <div class="pit-field pit-field--range">
                <label for="pit-f-from">Khoảng ngày</label>
                <div class="pit-daterange">
                    <input type="text" id="pit-f-from" class="pit-date" autocomplete="off"
                        placeholder="dd/mm/yyyy">
                    <span class="pit-daterange__arrow">→</span>
                    <input type="text" id="pit-f-to" class="pit-date" autocomplete="off"
                        placeholder="dd/mm/yyyy">
                    <span class="pit-daterange__quick">
                        <button type="button" data-range="today" data-pos-ui-keep="1">Hôm nay</button>
                    </span>
                </div>
            </div>
        </div>

        <div class="pit-filter-actions">
            <span class="pit-loading" id="pit-loading" aria-live="polite">
                <span class="pit-spinner"></span>Đang lấy dữ liệu…
            </span>
            <button type="button" id="pit-f-clear" class="pos-btn pos-btn-secondary pos-btn-sm">Xóa bộ lọc</button>
        </div>
    </div>

    <section class="pos-page-card pit-table-card">
        <div class="overflow-x-auto pos-table-scroll-frame pit-table-wrap">
            <table id="pit-table" class="pos-table min-w-full text-sm" data-pos-smart-grid="off"
                data-smart-grid-filters="false" data-smart-grid-sort="false" data-pos-excel-tools="off">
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
                    <col style="width:215px">
                </colgroup>
                <thead>
                    <tr class="pos-table-head-row">
                        <th class="pos-table-th text-center">STT</th>
                        <th class="pos-table-th">Hướng</th>
                        <th class="pos-table-th">Mã phiếu</th>
                        <th class="pos-table-th">Nơi đối ứng</th>
                        <th class="pos-table-th">Ngày</th>
                        <th class="pos-table-th-right">Mặt hàng</th>
                        <th class="pos-table-th-right">Tổng SL</th>
                        <th class="pos-table-th">Chứng từ</th>
                        <th class="pos-table-th">Trạng thái</th>
                        <th class="pos-table-th">Ghi chú</th>
                        <th class="pos-table-th" data-grid-action="1">Thao tác</th>
                    </tr>
                </thead>
                <tbody id="pit-list">
                    <tr><td colspan="11" class="pit-table-empty">Đang tải phiếu…</td></tr>
                </tbody>
                <tfoot id="pit-table-foot">
                    <tr>
                        <td colspan="5" id="pit-foot-count">Tổng trang: 0 phiếu</td>
                        <td class="pit-num" id="pit-foot-lines">0</td>
                        <td class="pit-num" id="pit-foot-quantity">0</td>
                        <td colspan="4"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </section>

    <div class="pit-pager" id="pit-pager"></div>
</div>

<!-- Hộp thoại chi tiết phiếu -->
<div class="pit-modal" id="pit-modal" role="dialog" aria-modal="true" aria-labelledby="pit-m-title">
    <div class="pit-modal-backdrop" data-pit-close="1"></div>
    <div class="pit-modal-panel">
        <div class="pit-modal-head">
            <div>
                <h2 class="pit-modal-title" id="pit-m-title">Chi tiết phiếu</h2>
                <p class="pit-subtitle" id="pit-m-subtitle"></p>
            </div>
            <button type="button" class="pit-close" data-pit-close="1" aria-label="Đóng" data-pos-ui-keep="1">&times;</button>
        </div>

        <div class="pit-modal-body" id="pit-m-body"></div>

        <div class="pit-modal-foot">
            <span class="pit-modal-msg" id="pit-m-msg"></span>
            <div class="pit-modal-actions" id="pit-m-actions"></div>
        </div>
    </div>
</div>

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
        </div>
        <div class="pit-modal-foot">
            <button type="button" class="pos-btn pos-btn-secondary" data-pit-ask-close="1" data-pos-ui-keep="1">Quay lại</button>
            <button type="button" class="pos-btn pos-btn-primary" id="pit-ask-ok" data-pos-ui-keep="1">Xác nhận</button>
        </div>
    </div>
</div>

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
