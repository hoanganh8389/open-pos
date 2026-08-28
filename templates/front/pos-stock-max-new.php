<?php
if (!defined('ABSPATH')) {
    exit;
}

$nonce = wp_create_nonce('tmd_pos_nonce');
$current_blog_id = get_current_blog_id();
$is_warehouse = TGS_POS_Stock_Max_Helper::is_warehouse_blog($current_blog_id);
$current_name = TGS_POS_Stock_Max_Helper::current_blog_name();
$import_template_url = wp_nonce_url(
    admin_url('admin-post.php?action=tgs_pos_smr_download_import_template'),
    'tgs_pos_smr_import_template'
);

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Stock Max New', 'stock_max_new');
?>

<main class="pos-page-shell pos-stock-max-page flex-1 overflow-y-auto p-2 md:p-3">
    <div class="pos-module-app pos-stock-max-new-app" id="pos-stock-max-new-app" data-is-warehouse="<?php echo esc_attr($is_warehouse ? '1' : '0'); ?>">

        <!-- Header -->
        <div class="pos-page-topbar flex items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <div>
                    <h1 class="pos-page-title mb-0">Đăng ký tồn max cho sản phẩm mới</h1>
                    <div class="text-xs text-gray-500"><?php echo esc_html($current_name); ?> · Blog ID <?php echo esc_html((string) $current_blog_id); ?></div>
                </div>
            </div>
            <div class="pos-page-topbar-actions flex gap-2">
                <?php if ($is_warehouse): ?>
                    <button type="button" class="pos-btn pos-btn-primary" data-stock-max-tab-target="create">
                        <i class="bx bx-plus-circle"></i> Tạo phiếu
                    </button>
                <?php endif; ?>
                <button type="button" class="pos-btn pos-btn-secondary" id="smrReloadAll">
                    <i class="bx bx-refresh"></i> Tải lại
                </button>
            </div>
        </div>

        <!-- Tabs -->
        <div class="pos-tabs">
            <button type="button" class="pos-tab active" data-stock-max-tab="requests">
                <i class="bx bx-list-ul"></i> Danh sách phiếu
            </button>
            <?php if ($is_warehouse): ?>
                <button type="button" class="pos-tab" data-stock-max-tab="create">
                    <i class="bx bx-plus-circle"></i> Tạo phiếu đăng ký
                </button>
            <?php endif; ?>
            <button type="button" class="pos-tab hidden" data-stock-max-tab="review" id="smrReviewTab">
                <i class="bx bx-table"></i> Rà soát phiếu
            </button>
        </div>

    <section class="pos-panel pos-page-card active" data-stock-max-panel="requests">
        <div class="pos-section-head">
            <div>
                <h5>Phiếu đăng ký</h5>
                <p><?php echo $is_warehouse ? 'Kho xem toàn bộ phiếu đã tạo cho shop con.' : 'Shop chỉ thấy phiếu được kho giao cho site hiện tại.'; ?></p>
            </div>
            <div class="pos-filter-panel pos-filter-row">
                <input type="search" class="pos-filter-input" id="smrRequestSearch" placeholder="Tìm mã phiếu, tiêu đề...">
                <select class="pos-filter-input" id="smrRequestStatus">
                    <option value="">Tất cả trạng thái</option>
                    <option value="open">Đang đăng ký</option>
                    <option value="approved">Đã duyệt</option>
                    <option value="cancelled">Đã hủy</option>
                    <option value="applied">Đã áp dụng</option>
                </select>
            </div>
        </div>
        <div class="pos-record-list" id="smrRequestList"></div>
    </section>

    <?php if ($is_warehouse): ?>
        <section class="pos-panel pos-page-card" data-stock-max-panel="create">
            <div class="pos-section-head">
                <div>
                    <h5>Tạo phiếu đăng ký</h5>
                    <p>Tìm sản phẩm global hoặc nhập sản phẩm mới, sau đó chọn shop con theo phân cấp multisite.</p>
                </div>
            </div>

            <div class="pos-form-grid">
                <div>
                    <label class="pos-filter-label-text">Tiêu đề phiếu</label>
                    <input type="text" class="pos-control" id="smrRequestTitle" placeholder="VD: Đăng ký max hàng Meiji tháng này">
                </div>
                <div>
                    <label class="pos-filter-label-text">Ghi chú</label>
                    <input type="text" class="pos-control" id="smrRequestNote" placeholder="Nội dung shop cần lưu ý">
                </div>
            </div>

            <div class="pos-stock-max-create-columns">
                <div class="pos-stock-max-create-products">
                    <div class="pos-stock-max-subhead">
                        <strong>Sản phẩm trong phiếu</strong>
                        <div class="pos-stock-max-subhead-actions">
                            <button type="button" class="pos-btn pos-btn-sm pos-btn-secondary" id="smrOpenExcelImportBtn">
                                <i class="bx bx-import"></i> Nhập Excel
                            </button>
                            <button type="button" class="pos-btn pos-btn-sm pos-btn-secondary" id="smrCancelProductBtn">
                                <i class="bx bx-refresh"></i> Nhập sản phẩm mới
                            </button>
                        </div>
                    </div>

                    <div class="pos-stock-max-product-form" id="smrProductForm">
                        <input type="hidden" id="smrProductGlobalId">
                        <input type="hidden" id="smrProductSku">

                        <div class="pos-stock-max-global-lookup">
                            <label class="pos-filter-label-text" for="smrGlobalSearchInput">Tìm sản phẩm global</label>
                            <div class="pos-stock-max-global-searchbox">
                                <i class="bx bx-search"></i>
                                <input type="search" class="pos-control" id="smrGlobalSearchInput" placeholder="Gõ SKU, tên hàng hoặc barcode">
                            </div>
                            <div class="pos-stock-max-global-results hidden" id="smrGlobalResults"></div>
                            <div class="pos-stock-max-global-selected" id="smrGlobalSelected">
                                Sản phẩm mới chưa có SKU. Nếu cần SKU, hãy liên hệ quản trị admin để tạo sản phẩm global trước.
                            </div>
                        </div>

                        <div class="pos-stock-max-product-editor">
                            <div class="pos-stock-max-image-panel">
                                <label class="pos-filter-label-text">Ảnh sản phẩm *</label>
                                <div class="pos-stock-max-image-preview is-empty" id="smrProductImagePreview">
                                    <img src="" alt="" class="hidden" id="smrProductImage">
                                    <div class="pos-stock-max-image-placeholder" id="smrProductImagePlaceholder">
                                        <i class="bx bx-image-add"></i>
                                        <span>Chọn ảnh hoặc dán URL</span>
                                    </div>
                                </div>
                                <div class="pos-stock-max-image-actions">
                                    <button type="button" class="pos-btn pos-btn-secondary" id="smrPickImageBtn">
                                        <i class="bx bx-upload"></i> Chọn / upload ảnh
                                    </button>
                                    <button type="button" class="pos-btn pos-btn-secondary" id="smrClearImageBtn">
                                        <i class="bx bx-x"></i> Xóa ảnh
                                    </button>
                                </div>
                                <input type="url" class="pos-control" id="smrProductThumb" placeholder="Hoặc dán URL ảnh">
                            </div>

                            <div class="pos-stock-max-product-fields">
                                <div>
                                    <label class="pos-filter-label-text">Tên hàng</label>
                                    <textarea class="pos-control" id="smrProductName" rows="3"></textarea>
                                </div>
                                <div class="pos-form-grid">
                                    <div>
                                        <label class="pos-filter-label-text">Giá đề xuất</label>
                                        <input type="number" class="pos-control" id="smrProductPrice" min="0" step="1">
                                    </div>
                                    <div>
                                        <label class="pos-filter-label-text">Barcode NCC</label>
                                        <input type="text" class="pos-control" id="smrProductBarcode">
                                    </div>
                                </div>
                                <div>
                                    <label class="pos-filter-label-text">Mô tả</label>
                                    <input type="text" class="pos-control" id="smrProductDesc">
                                </div>
                                <div class="pos-form-actions">
                                    <button type="button" class="pos-btn pos-btn-primary" id="smrSaveProductBtn">
                                        <i class="bx bx-plus"></i> Thêm vào phiếu
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="pos-stock-max-picker pos-stock-max-selected-products" id="smrProductPicker"></div>
                </div>

                <div>
                    <div class="pos-stock-max-subhead">
                        <strong>Chọn shop</strong>
                        <label class="pos-checkline">
                            <input type="checkbox" id="smrSelectAllShops"> Chọn tất cả
                        </label>
                    </div>
                    <div class="pos-stock-max-shop-tools">
                        <div class="pos-stock-max-shop-search">
                            <i class="bx bx-search"></i>
                            <input type="search" class="pos-control" id="smrShopSearchInput" placeholder="Tìm tên shop, website hoặc mã shop">
                        </div>
                        <small id="smrShopSearchCount" class="pos-text-muted"></small>
                    </div>
                    <div class="pos-stock-max-picker" id="smrShopPicker"></div>
                    <label class="pos-checkline mt-3 pos-stock-max-demo-disabled" hidden>
                        <input type="checkbox" id="smrIncludeDemo" disabled>
                        Thêm shop demo cho đủ dữ liệu thuyết trình
                    </label>
                    <div class="pos-stock-max-demo-line pos-stock-max-demo-disabled" hidden>
                        <span>Số shop demo</span>
                        <input type="number" class="pos-control" id="smrDemoCount" min="0" max="150" value="0" disabled>
                    </div>
                </div>
            </div>

            <div class="pos-form-actions">
                <button type="button" class="pos-btn pos-btn-primary" id="smrCreateRequestBtn">
                    <i class="bx bx-check-circle"></i> Tạo phiếu
                </button>
            </div>
        </section>
    <?php endif; ?>

    <section class="pos-panel pos-page-card" data-stock-max-panel="review">
        <div class="pos-stock-max-review-head">
            <div>
                <h5 id="smrReviewTitle">Rà soát phiếu</h5>
                <p id="smrReviewMeta"></p>
            </div>
            <div class="pos-actions">
                <a href="#" class="pos-btn pos-btn-secondary hidden" id="smrExportBtn">
                    <i class="bx bx-download"></i> Xuất Excel
                </a>
                <?php if ($is_warehouse): ?>
                    <button type="button" class="pos-btn pos-btn-primary" id="smrApproveBtn">Duyệt</button>
                    <button type="button" class="pos-btn pos-btn-primary" id="smrApplyBtn">Áp dụng max</button>
                    <button type="button" class="pos-btn pos-btn-danger" id="smrCancelRequestBtn">Hủy</button>
                <?php endif; ?>
            </div>
        </div>
        <div class="pos-stock-max-matrix-wrap" id="smrMatrixWrap"></div>
        <div class="pos-stock-max-log" id="smrLog"></div>
    </section>
    <div class="pos-toast" id="smrToast"></div>
</div>
</main>

<?php if ($is_warehouse): ?>
    <div class="pos-modal hidden" id="smrExcelModal" aria-hidden="true">
        <div class="pos-modal-backdrop" data-smr-excel-close></div>
        <div class="pos-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="smrExcelModalTitle">
            <div class="pos-modal-head">
                <div>
                    <h5 id="smrExcelModalTitle">Nhập sản phẩm từ Excel</h5>
                    <p>File .xlsx gồm 4 cột, ảnh đặt trực tiếp trong cột Hình ảnh.</p>
                </div>
                <button type="button" class="pos-btn pos-btn-sm pos-btn-secondary" data-smr-excel-close>
                    <i class="bx bx-x"></i>
                </button>
            </div>

            <div class="pos-stock-max-excel-format">
                <table data-smart-grid-filters="false" data-smart-grid-sort="false" data-pos-excel-tools="off">
                    <thead>
                        <tr>
                            <th>Mã BARCODE</th>
                            <th>Tên hàng</th>
                            <th>Hình ảnh</th>
                            <th>Giá bán lẻ đề xuất</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Không bắt buộc</td>
                            <td>Bắt buộc</td>
                            <td>Bắt buộc</td>
                            <td>Bắt buộc, có thể bằng 0</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="pos-stock-max-excel-upload">
                <div class="pos-stock-max-excel-upload-head">
                    <label class="pos-filter-label-text" for="smrExcelFile">Chọn file Excel</label>
                    <a class="pos-btn pos-btn-sm pos-btn-secondary" href="<?php echo esc_url($import_template_url); ?>">
                        <i class="bx bx-download"></i> Tải mẫu Excel
                    </a>
                </div>
                <div class="pos-stock-max-excel-upload-line">
                    <input type="file" class="pos-control" id="smrExcelFile" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet">
                    <button type="button" class="pos-btn pos-btn-primary" id="smrExcelCheckBtn">
                        <i class="bx bx-check-shield"></i> Kiểm tra dữ liệu
                    </button>
                </div>
                <div class="pos-stock-max-import-status" id="smrExcelStatus"></div>
            </div>

            <div class="pos-stock-max-excel-preview" id="smrExcelPreview"></div>

            <div class="pos-modal-actions">
                <button type="button" class="pos-btn pos-btn-secondary" data-smr-excel-close>Đóng</button>
                <button type="button" class="pos-btn pos-btn-primary" id="smrExcelImportBtn" disabled>
                    <i class="bx bx-plus"></i> Import vào phiếu
                </button>
            </div>
        </div>
    </div>
<?php endif; ?>

<script>
const smrNonce = '<?php echo esc_js($nonce); ?>';
const smrAjaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
</script>

<?php tgs_pos_layout_footer(); ?>
