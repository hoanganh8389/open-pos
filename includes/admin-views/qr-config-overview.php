<?php
/**
 * Trang tổng hợp QR + phiếu bán hàng toàn hệ thống (Network Admin / site gốc).
 *
 * Nhìn một phát biết: shop nào đã gửi đủ, shop nào còn thiếu ảnh QR hay thiếu
 * ảnh phiếu, ai gửi - chức vụ gì - số điện thoại nào, và quản trị đã đồng ý hay
 * bắt gửi lại.
 *
 * Cố tình render THẲNG toàn bộ 650 dòng ra HTML rồi lọc bằng JS, không phân
 * trang: người dùng trang này luôn muốn "lọc ra nhóm còn thiếu rồi xuất Excel đi
 * đòi", phân trang chỉ tổ cắt vụn danh sách đó. Ảnh để lazy-load nên trình duyệt
 * chỉ tải ảnh của những dòng đang nhìn thấy.
 */

if (!defined('ABSPATH')) {
    exit;
}

$shops = TGS_POS_QR_Config::get_all_shops_with_qr();

$total        = count($shops);
$full         = 0;   // đủ cả 2 ảnh
$missing_qr   = 0;   // thiếu ảnh QR
$missing_bill = 0;   // thiếu ảnh phiếu
$none         = 0;   // chưa gửi gì
$approved     = 0;

foreach ($shops as $shop) {
    if (!$shop['has_data']) {
        $none++;
        continue;
    }

    if (!$shop['has_qr']) {
        $missing_qr++;
    }

    if (!$shop['has_bill']) {
        $missing_bill++;
    }

    if ($shop['has_qr'] && $shop['has_bill']) {
        $full++;
    }

    if ($shop['admin_status'] === TGS_POS_QR_Config::STATUS_APPROVED) {
        $approved++;
    }
}

$percent = $total > 0 ? round($full / $total * 100) : 0;
?>

<div class="wrap tgs-qro-wrap">

    <div class="tgs-qro-head">
        <div>
            <h1>
                <span class="dashicons dashicons-camera-alt"></span>
                QR &amp; phiếu bán hàng của các shop
            </h1>
            <p class="tgs-qro-sub">
                Shop tự gửi trong giao diện POS (<strong>Thiết lập → Cấu hình QR</strong>).
                Trang này tổng hợp lại để duyệt và lấy dữ liệu đấu nối VietQR.
            </p>
        </div>

        <div class="tgs-qro-head-actions">
            <button type="button" class="button" id="tgsQroRescan"
                    title="Đọc lại cấu hình đã lưu ở từng website để dựng lại bảng tổng hợp">
                <span class="dashicons dashicons-update"></span> Quét lại toàn hệ thống
            </button>
            <button type="button" class="button button-primary" id="tgsQroExport"
                    title="Xuất file Excel danh sách, có tô màu theo trạng thái">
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
        <button type="button" class="tgs-qro-stat is-full" data-filter="full">
            <span class="tgs-qro-stat-num"><?php echo intval($full); ?></span>
            <span class="tgs-qro-stat-label">Đã gửi đủ 2 ảnh</span>
        </button>
        <button type="button" class="tgs-qro-stat is-noqr" data-filter="no_qr">
            <span class="tgs-qro-stat-num"><?php echo intval($missing_qr); ?></span>
            <span class="tgs-qro-stat-label">Thiếu ảnh QR</span>
        </button>
        <button type="button" class="tgs-qro-stat is-nobill" data-filter="no_bill">
            <span class="tgs-qro-stat-num"><?php echo intval($missing_bill); ?></span>
            <span class="tgs-qro-stat-label">Thiếu ảnh phiếu</span>
        </button>
        <button type="button" class="tgs-qro-stat is-missing" data-filter="missing">
            <span class="tgs-qro-stat-num"><?php echo intval($none); ?></span>
            <span class="tgs-qro-stat-label">Chưa gửi gì</span>
        </button>
        <button type="button" class="tgs-qro-stat is-approved" data-filter="approved">
            <span class="tgs-qro-stat-num"><?php echo intval($approved); ?></span>
            <span class="tgs-qro-stat-label">Đã đồng ý</span>
        </button>
    </div>

    <div class="tgs-qro-progress">
        <div class="tgs-qro-progress-track">
            <div class="tgs-qro-progress-fill" style="width: <?php echo intval($percent); ?>%"></div>
        </div>
        <span><strong><?php echo intval($percent); ?>%</strong> shop đã gửi đủ (<?php echo intval($full); ?>/<?php echo intval($total); ?>)</span>
    </div>

    <div class="tgs-qro-toolbar">
        <input type="search" id="tgsQroSearch" class="tgs-qro-search"
               placeholder="Tìm theo mã shop, tên shop, số tài khoản, người gửi, SĐT...">
        <span class="tgs-qro-count" id="tgsQroCount"><?php echo intval($total); ?> shop</span>
    </div>

    <?php if ($total === 0) : ?>
        <div class="tgs-qro-empty">
            <span class="dashicons dashicons-info"></span>
            <p>Chưa tìm thấy shop nào có mã website. Kiểm tra lại cột <code>tgs_site_code</code> trong bảng blogs.</p>
        </div>
    <?php else : ?>

    <div class="tgs-qro-tablewrap">
    <table class="widefat striped tgs-qro-table" id="tgsQroTable">
        <thead>
            <tr>
                <th class="col-code">Mã shop</th>
                <th class="col-img">Ảnh QR</th>
                <th class="col-img">Ảnh phiếu</th>
                <th class="col-bill">Thông tin trên phiếu</th>
                <th class="col-bank">Ngân hàng / Số TK</th>
                <th class="col-who">Người gửi</th>
                <th class="col-status">Trạng thái</th>
                <th class="col-note">Ghi chú</th>
                <th class="col-act">Duyệt</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($shops as $shop) :

            // Nhóm lọc của dòng này - dùng chung cho các nút thẻ số liệu bên trên
            $groups = array();

            if (!$shop['has_data']) {
                $groups[] = 'missing';
            } else {
                if (!$shop['has_qr'])   { $groups[] = 'no_qr'; }
                if (!$shop['has_bill']) { $groups[] = 'no_bill'; }
                if ($shop['has_qr'] && $shop['has_bill']) { $groups[] = 'full'; }

                if ($shop['admin_status'] === TGS_POS_QR_Config::STATUS_APPROVED) {
                    $groups[] = 'approved';
                } elseif ($shop['admin_status'] === TGS_POS_QR_Config::STATUS_REJECTED) {
                    $groups[] = 'rejected';
                }
            }

            // Chuỗi để ô tìm kiếm quét qua - gộp sẵn ở PHP cho JS khỏi phải dò DOM
            $haystack = implode(' ', array(
                $shop['site_code'],
                $shop['site_name'],
                $shop['account_number'],
                $shop['account_holder'],
                $shop['bank_name'],
                $shop['submitter_name'],
                $shop['submitter_role'],
                $shop['contact_phone'],
                $shop['bill_shop_name'],
                $shop['bill_phone'],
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
                    <a href="<?php echo esc_url($shop['site_url']); ?>pos/" target="_blank" rel="noopener"
                       class="tgs-qro-link" title="Mở giao diện POS của shop này">
                        Mở POS shop <span class="dashicons dashicons-external"></span>
                    </a>
                </td>

                <?php
                // Hai ô ảnh dựng giống hệt nhau nên đi qua một vòng lặp nhỏ
                $images = array(
                    array($shop['qr_image_url'],   'Ảnh QR',    'QR ' . $shop['site_code']),
                    array($shop['bill_image_url'], 'Ảnh phiếu', 'Phiếu ' . $shop['site_code']),
                );

                foreach ($images as $img) :
                ?>
                    <td class="col-img">
                        <?php if ($img[0] !== '') : ?>
                            <img src="<?php echo esc_url($img[0]); ?>"
                                 alt="<?php echo esc_attr($img[2]); ?>"
                                 loading="lazy"
                                 class="tgs-qro-thumb"
                                 data-full="<?php echo esc_url($img[0]); ?>"
                                 data-caption="<?php echo esc_attr($img[1] . ' - ' . $shop['site_code'] . ' ' . $shop['site_name']); ?>">
                        <?php else : ?>
                            <span class="tgs-qro-noqr">Chưa có</span>
                        <?php endif; ?>
                    </td>
                <?php endforeach; ?>

                <td class="col-bill">
                    <?php if ($shop['bill_shop_name'] !== '') : ?>
                        <span class="tgs-qro-billname"><?php echo esc_html($shop['bill_shop_name']); ?></span>
                    <?php endif; ?>
                    <?php if ($shop['bill_address'] !== '') : ?>
                        <span class="tgs-qro-billaddr"><?php echo esc_html($shop['bill_address']); ?></span>
                    <?php endif; ?>
                    <?php if ($shop['bill_phone'] !== '') : ?>
                        <span class="tgs-qro-acc" title="Bấm để sao chép"
                              data-copy="<?php echo esc_attr($shop['bill_phone']); ?>">
                            <?php echo esc_html($shop['bill_phone']); ?>
                        </span>
                    <?php endif; ?>
                    <?php if ($shop['bill_shop_name'] === '' && $shop['bill_address'] === '' && $shop['bill_phone'] === '') : ?>
                        <span class="tgs-qro-muted">Đọc từ ảnh phiếu</span>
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
                    <?php if ($shop['submitter_name'] !== '') : ?>
                        <strong><?php echo esc_html($shop['submitter_name']); ?></strong>
                        <?php if ($shop['submitter_role'] !== '') : ?>
                            <span class="tgs-qro-role"><?php echo esc_html($shop['submitter_role']); ?></span>
                        <?php endif; ?>
                        <?php if ($shop['contact_phone'] !== '') : ?>
                            <span class="tgs-qro-acc" title="Bấm để sao chép"
                                  data-copy="<?php echo esc_attr($shop['contact_phone']); ?>">
                                <?php echo esc_html($shop['contact_phone']); ?>
                            </span>
                        <?php endif; ?>
                        <?php if ($shop['submitted_at'] !== '') : ?>
                            <span class="tgs-qro-time"><?php echo esc_html(mysql2date('H:i d/m/Y', $shop['submitted_at'])); ?></span>
                        <?php endif; ?>
                        <?php if ($shop['confirmed_at'] !== '') : ?>
                            <span class="tgs-qro-confirmed" title="Shop đã tích ô cam kết thông tin là đúng">
                                <span class="dashicons dashicons-yes"></span>Đã cam kết
                            </span>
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
                    } elseif (!$shop['has_qr'] || !$shop['has_bill']) {
                        $badge = array('partial', !$shop['has_qr'] ? 'Thiếu ảnh QR' : 'Thiếu ảnh phiếu');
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

                    <span class="tgs-qro-time" data-role="reviewed">
                        <?php
                        if ($shop['reviewed_by_name'] !== '') {
                            echo esc_html($shop['reviewed_by_name']);
                            echo $shop['reviewed_at'] !== '' ? ' · ' . esc_html(mysql2date('H:i d/m/Y', $shop['reviewed_at'])) : '';
                        }
                        ?>
                    </span>
                </td>

                <td class="col-note">
                    <?php if ($shop['shop_note'] !== '') : ?>
                        <!-- Bấm vào mở popup đọc trọn ghi chú: cột hẹp nên ghi chú
                             dài luôn bị cắt, mà đây lại là kênh góp ý của shop -->
                        <button type="button" class="tgs-qro-shopnote" data-role="shop-note"
                                data-note="<?php echo esc_attr($shop['shop_note']); ?>"
                                data-shop="<?php echo esc_attr($shop['site_code'] . ' - ' . $shop['site_name']); ?>"
                                title="Bấm để đọc trọn ghi chú của shop">
                            <span class="dashicons dashicons-store"></span>
                            <span class="tgs-qro-shopnote-text"><?php echo esc_html($shop['shop_note']); ?></span>
                        </button>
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
                                title="Ảnh mờ / sai thông tin, bắt shop gửi lại">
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
    </div>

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

<!-- Xem ảnh to - quản trị phải soi được ảnh có nét không -->
<div class="tgs-qro-lightbox" id="tgsQroLightbox" hidden>
    <button type="button" class="tgs-qro-lightbox-close" aria-label="Đóng">&times;</button>
    <figure>
        <img src="" alt="" id="tgsQroLightboxImg">
        <figcaption id="tgsQroLightboxCap"></figcaption>
    </figure>
</div>

<!-- Đọc trọn ghi chú của shop -->
<div class="tgs-qro-notebox" id="tgsQroNoteBox" hidden>
    <div class="tgs-qro-notebox-panel">
        <div class="tgs-qro-notebox-head">
            <span class="dashicons dashicons-store"></span>
            <div>
                <strong>Ghi chú / mong muốn của cửa hàng</strong>
                <span id="tgsQroNoteShop"></span>
            </div>
            <button type="button" class="tgs-qro-notebox-close" aria-label="Đóng">&times;</button>
        </div>
        <div class="tgs-qro-notebox-body" id="tgsQroNoteText"></div>
    </div>
</div>
