<?php
/**
 * Trang tổng hợp QR toàn hệ thống (Network Admin / site gốc).
 *
 * Nhìn một phát biết: shop nào đã gửi QR, shop nào chưa, ai gửi, gửi lúc nào,
 * và quản trị đã đồng ý hay bắt gửi lại.
 *
 * Cố tình render THẲNG toàn bộ 650 dòng ra HTML rồi lọc bằng JS, không phân
 * trang: người dùng trang này luôn muốn "lọc ra nhóm chưa gửi rồi xuất Excel đi
 * đòi", phân trang chỉ tổ cắt vụn danh sách đó. Ảnh QR để lazy-load nên trình
 * duyệt chỉ tải ảnh của những dòng đang nhìn thấy.
 */

if (!defined('ABSPATH')) {
    exit;
}

$shops = TGS_POS_QR_Config::get_all_shops_with_qr();

$total    = count($shops);
$sent     = 0;
$approved = 0;
$rejected = 0;

foreach ($shops as $shop) {
    if (!$shop['has_data']) {
        continue;
    }
    $sent++;
    if ($shop['admin_status'] === TGS_POS_QR_Config::STATUS_APPROVED) {
        $approved++;
    } elseif ($shop['admin_status'] === TGS_POS_QR_Config::STATUS_REJECTED) {
        $rejected++;
    }
}

$missing = $total - $sent;
$percent = $total > 0 ? round($sent / $total * 100) : 0;
?>

<div class="wrap tgs-qro-wrap">

    <div class="tgs-qro-head">
        <div>
            <h1>
                <span class="dashicons dashicons-camera-alt"></span>
                QR nhận tiền của các shop
            </h1>
            <p class="tgs-qro-sub">
                Shop tự cấu hình trong menu <strong>POS → Cấu hình QR</strong> tại website của shop.
                Trang này chỉ tổng hợp lại để duyệt và lấy dữ liệu đấu nối VietQR.
            </p>
        </div>

        <div class="tgs-qro-head-actions">
            <button type="button" class="button" id="tgsQroRescan"
                    title="Đọc lại cấu hình đã lưu ở từng website để dựng lại bảng tổng hợp">
                <span class="dashicons dashicons-update"></span> Quét lại toàn hệ thống
            </button>
            <button type="button" class="button button-primary" id="tgsQroExport"
                    title="Xuất file Excel danh sách QR, có tô màu theo trạng thái">
                <span class="dashicons dashicons-media-spreadsheet"></span> Xuất Excel
            </button>
        </div>
    </div>

    <div class="tgs-qro-rescan-bar" id="tgsQroRescanBar" hidden>
        <div class="tgs-qro-rescan-track"><div class="tgs-qro-rescan-fill" id="tgsQroRescanFill"></div></div>
        <span id="tgsQroRescanText">Đang quét...</span>
    </div>

    <!-- ============ Thẻ số liệu, bấm được để lọc luôn ============ -->
    <div class="tgs-qro-stats">
        <button type="button" class="tgs-qro-stat is-active" data-filter="all">
            <span class="tgs-qro-stat-num"><?php echo intval($total); ?></span>
            <span class="tgs-qro-stat-label">Tổng số shop</span>
        </button>
        <button type="button" class="tgs-qro-stat is-sent" data-filter="sent">
            <span class="tgs-qro-stat-num"><?php echo intval($sent); ?></span>
            <span class="tgs-qro-stat-label">Đã gửi QR</span>
        </button>
        <button type="button" class="tgs-qro-stat is-missing" data-filter="missing">
            <span class="tgs-qro-stat-num"><?php echo intval($missing); ?></span>
            <span class="tgs-qro-stat-label">Chưa gửi</span>
        </button>
        <button type="button" class="tgs-qro-stat is-approved" data-filter="approved">
            <span class="tgs-qro-stat-num"><?php echo intval($approved); ?></span>
            <span class="tgs-qro-stat-label">Đã đồng ý</span>
        </button>
        <button type="button" class="tgs-qro-stat is-rejected" data-filter="rejected">
            <span class="tgs-qro-stat-num"><?php echo intval($rejected); ?></span>
            <span class="tgs-qro-stat-label">Yêu cầu gửi lại</span>
        </button>
    </div>

    <div class="tgs-qro-progress">
        <div class="tgs-qro-progress-track">
            <div class="tgs-qro-progress-fill" style="width: <?php echo intval($percent); ?>%"></div>
        </div>
        <span><strong><?php echo intval($percent); ?>%</strong> shop đã gửi QR (<?php echo intval($sent); ?>/<?php echo intval($total); ?>)</span>
    </div>

    <div class="tgs-qro-toolbar">
        <input type="search" id="tgsQroSearch" class="tgs-qro-search"
               placeholder="Tìm theo mã shop, tên shop, số tài khoản, người gửi...">
        <span class="tgs-qro-count" id="tgsQroCount"><?php echo intval($total); ?> shop</span>
    </div>

    <?php if ($total === 0) : ?>
        <div class="tgs-qro-empty">
            <span class="dashicons dashicons-info"></span>
            <p>Chưa tìm thấy shop nào có mã website. Kiểm tra lại cột <code>tgs_site_code</code> trong bảng blogs.</p>
        </div>
    <?php else : ?>

    <table class="widefat striped tgs-qro-table" id="tgsQroTable">
        <thead>
            <tr>
                <th class="col-code">Mã shop</th>
                <th class="col-qr">QR</th>
                <th class="col-bank">Ngân hàng / Số TK</th>
                <th class="col-who">Người gửi</th>
                <th class="col-status">Trạng thái</th>
                <th class="col-note">Ghi chú</th>
                <th class="col-act">Duyệt</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($shops as $shop) :

            // Nhóm lọc của dòng này: dùng chung cho cả 5 nút thẻ số liệu bên trên
            $groups = array();
            if ($shop['has_data']) {
                $groups[] = 'sent';
                if ($shop['admin_status'] === TGS_POS_QR_Config::STATUS_APPROVED) {
                    $groups[] = 'approved';
                } elseif ($shop['admin_status'] === TGS_POS_QR_Config::STATUS_REJECTED) {
                    $groups[] = 'rejected';
                }
            } else {
                $groups[] = 'missing';
            }

            // Chuỗi để ô tìm kiếm quét qua - gộp sẵn ở PHP cho JS khỏi phải dò DOM.
            // mb_strtolower để tên shop tiếng Việt có dấu cũng tìm được; máy nào
            // thiếu mbstring thì lùi về strtolower, tệ nhất là kém khoan dung hoa/thường.
            $haystack = implode(' ', array(
                $shop['site_code'],
                $shop['site_name'],
                $shop['account_number'],
                $shop['account_holder'],
                $shop['bank_name'],
                $shop['submitted_by_name'],
            ));

            $haystack = function_exists('mb_strtolower')
                ? mb_strtolower($haystack, 'UTF-8')
                : strtolower($haystack);
        ?>
            <tr class="tgs-qro-row <?php echo $shop['has_data'] ? '' : 'is-missing'; ?>"
                data-blog="<?php echo intval($shop['blog_id']); ?>"
                data-groups="<?php echo esc_attr(implode(' ', $groups)); ?>"
                data-search="<?php echo esc_attr($haystack); ?>">

                <td class="col-code">
                    <strong class="tgs-qro-shopcode"><?php echo esc_html($shop['site_code']); ?></strong>
                    <span class="tgs-qro-shopname"><?php echo esc_html($shop['site_name']); ?></span>
                    <a href="<?php echo esc_url($shop['admin_url']); ?>" target="_blank" rel="noopener"
                       class="tgs-qro-link" title="Mở trang Cấu hình QR của shop này">
                        Mở trang shop <span class="dashicons dashicons-external"></span>
                    </a>
                </td>

                <td class="col-qr">
                    <?php if ($shop['qr_image_url'] !== '') : ?>
                        <img src="<?php echo esc_url($shop['qr_image_url']); ?>"
                             alt="QR <?php echo esc_attr($shop['site_code']); ?>"
                             loading="lazy"
                             class="tgs-qro-thumb"
                             data-full="<?php echo esc_url($shop['qr_image_url']); ?>"
                             data-caption="<?php echo esc_attr($shop['site_code'] . ' - ' . $shop['site_name']); ?>">
                    <?php else : ?>
                        <span class="tgs-qro-noqr">Chưa có ảnh</span>
                    <?php endif; ?>
                </td>

                <td class="col-bank">
                    <?php if ($shop['bank_name'] !== '') : ?>
                        <span class="tgs-qro-bank"><?php echo esc_html($shop['bank_name']); ?></span>
                    <?php endif; ?>

                    <?php if ($shop['account_number'] !== '') : ?>
                        <span class="tgs-qro-acc" title="Bấm để sao chép"
                              data-copy="<?php echo esc_attr($shop['account_number']); ?>">
                            <?php echo esc_html($shop['account_number']); ?>
                        </span>
                    <?php else : ?>
                        <span class="tgs-qro-muted">—</span>
                    <?php endif; ?>

                    <?php if ($shop['account_holder'] !== '') : ?>
                        <span class="tgs-qro-holder"><?php echo esc_html($shop['account_holder']); ?></span>
                    <?php endif; ?>

                    <?php if ($shop['bank_bin'] !== '') : ?>
                        <span class="tgs-qro-bin">BIN <?php echo esc_html($shop['bank_bin']); ?></span>
                    <?php endif; ?>
                </td>

                <td class="col-who">
                    <?php if ($shop['submitted_by_name'] !== '') : ?>
                        <strong><?php echo esc_html($shop['submitted_by_name']); ?></strong>
                        <?php if ($shop['submitted_at'] !== '') : ?>
                            <span class="tgs-qro-time"><?php echo esc_html(mysql2date('H:i d/m/Y', $shop['submitted_at'])); ?></span>
                        <?php endif; ?>
                        <?php if ($shop['contact_phone'] !== '') : ?>
                            <span class="tgs-qro-phone"><?php echo esc_html($shop['contact_phone']); ?></span>
                        <?php endif; ?>
                        <?php if ($shop['submit_count'] > 1) : ?>
                            <span class="tgs-qro-times">sửa <?php echo intval($shop['submit_count']); ?> lần</span>
                        <?php endif; ?>
                    <?php else : ?>
                        <span class="tgs-qro-muted">—</span>
                    <?php endif; ?>
                </td>

                <td class="col-status">
                    <?php
                    if (!$shop['has_data']) {
                        $badge = array('missing', 'Chưa gửi');
                    } elseif ($shop['admin_status'] === TGS_POS_QR_Config::STATUS_APPROVED) {
                        $badge = array('approved', 'Đã đồng ý');
                    } elseif ($shop['admin_status'] === TGS_POS_QR_Config::STATUS_REJECTED) {
                        $badge = array('rejected', 'Yêu cầu gửi lại');
                    } else {
                        $badge = array('pending', 'Chờ duyệt');
                    }
                    ?>
                    <span class="tgs-qro-badge is-<?php echo esc_attr($badge[0]); ?>" data-role="badge">
                        <?php echo esc_html($badge[1]); ?>
                    </span>

                    <?php if ($shop['reviewed_by_name'] !== '') : ?>
                        <span class="tgs-qro-time" data-role="reviewed">
                            <?php echo esc_html($shop['reviewed_by_name']); ?>
                            <?php echo $shop['reviewed_at'] !== '' ? ' · ' . esc_html(mysql2date('H:i d/m/Y', $shop['reviewed_at'])) : ''; ?>
                        </span>
                    <?php else : ?>
                        <span class="tgs-qro-time" data-role="reviewed"></span>
                    <?php endif; ?>
                </td>

                <td class="col-note">
                    <?php if ($shop['shop_note'] !== '') : ?>
                        <span class="tgs-qro-shopnote" title="Ghi chú của shop">
                            <span class="dashicons dashicons-store"></span><?php echo esc_html($shop['shop_note']); ?>
                        </span>
                    <?php endif; ?>

                    <textarea class="tgs-qro-adminnote"
                              rows="2"
                              data-role="admin-note"
                              placeholder="Ghi chú của quản trị..."
                              <?php disabled(!$shop['has_data']); ?>><?php echo esc_textarea($shop['admin_note']); ?></textarea>
                </td>

                <td class="col-act">
                    <?php if ($shop['has_data']) : ?>
                        <button type="button" class="button button-small tgs-qro-approve" data-status="approved"
                                title="Thông tin dùng được, chốt luôn">
                            <span class="dashicons dashicons-yes"></span> Đồng ý
                        </button>
                        <button type="button" class="button button-small tgs-qro-reject" data-status="rejected"
                                title="QR mờ / sai số tài khoản, bắt shop gửi lại">
                            <span class="dashicons dashicons-image-rotate"></span> Gửi lại
                        </button>
                    <?php else : ?>
                        <span class="tgs-qro-muted">Chờ shop gửi</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <div class="tgs-qro-noresult" id="tgsQroNoResult" hidden>
        <span class="dashicons dashicons-search"></span>
        <p>Không có shop nào khớp bộ lọc hiện tại.</p>
    </div>

    <?php endif; ?>

    <?php
    /*
     * Dữ liệu thô cho nút Xuất Excel.
     *
     * Nhúng thẳng vào trang thay vì gọi thêm một lượt AJAX: bảng ở trên vừa
     * dựng từ đúng mảng này rồi, gọi lại lần nữa chỉ tốn thêm một vòng truy vấn
     * mà vẫn ra y hệt. Dùng thẻ application/json nên trình duyệt không chạy nội
     * dung bên trong, và JSON_HEX_TAG chặn chuỗi đóng thẻ script lọt vào từ tên
     * shop hay ghi chú.
     */
    ?>
    <script type="application/json" id="tgsQroData">
        <?php echo wp_json_encode($shops, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>
    </script>
</div>

<!-- Xem ảnh QR to - quản trị phải soi được ô vuông QR có rõ không -->
<div class="tgs-qro-lightbox" id="tgsQroLightbox" hidden>
    <button type="button" class="tgs-qro-lightbox-close" aria-label="Đóng">&times;</button>
    <figure>
        <img src="" alt="" id="tgsQroLightboxImg">
        <figcaption id="tgsQroLightboxCap"></figcaption>
    </figure>
</div>
