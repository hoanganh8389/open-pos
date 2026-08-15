<?php
/**
 * Trang "Cấu hình QR" của từng shop (nằm trong menu POS của chính site đó).
 *
 * Shop chọn ảnh QR động, nhập số tài khoản rồi bấm Lưu. Sau này đổi QR thì cũng
 * vào đúng trang này sửa lại - không có luồng "gửi lại" riêng.
 *
 * Người dùng đích là nhân viên cửa hàng, nên trang cố tình chỉ có 1 cột, chữ to,
 * và nói rõ đang thiếu gì thay vì bày ra một rừng ô trống.
 */

if (!defined('ABSPATH')) {
    exit;
}

$config    = TGS_POS_QR_Config::get_shop_config();
$notice    = TGS_POS_QR_Config::pull_notice();
$banks     = TGS_POS_QR_Config::banks();
$site_name = get_bloginfo('name');

$has_qr   = $config['qr_image_url'] !== '';
$has_bill = $config['bill_image_url'] !== '';

// Còn thiếu gì thì nói thẳng ra, thay vì để nhân viên tự dò xem ô nào trống
$missing = TGS_POS_QR_Config::missing_items();
$is_done = empty($missing);

// Mã shop để nhân viên đọc cho bộ phận triển khai khi gọi điện hỏi
$site_code = '';
if (TGS_POS_QR_Config::site_code_column_exists()) {
    global $wpdb;
    $site_code = (string) $wpdb->get_var($wpdb->prepare(
        "SELECT tgs_site_code FROM {$wpdb->blogs} WHERE blog_id = %d",
        get_current_blog_id()
    ));
}
?>

<div class="wrap tgs-qr-wrap">

    <h1 class="tgs-qr-title">
        <span class="dashicons dashicons-camera-alt"></span>
        Cấu hình QR &amp; phiếu bán hàng
    </h1>

    <p class="tgs-qr-sub">
        Cửa hàng: <strong><?php echo esc_html($site_name); ?></strong>
        <?php if ($site_code !== '') : ?>
            <span class="tgs-qr-code-chip">Mã shop: <?php echo esc_html($site_code); ?></span>
        <?php endif; ?>
    </p>

    <?php if ($notice) : ?>
        <div class="tgs-qr-notice is-<?php echo esc_attr($notice['type']); ?>">
            <span class="dashicons dashicons-<?php echo $notice['type'] === 'success' ? 'yes-alt' : 'warning'; ?>"></span>
            <span><?php echo esc_html($notice['message']); ?></span>
        </div>
    <?php endif; ?>

    <!-- Trạng thái: nhân viên nhìn phát biết mình đã làm xong chưa -->
    <div class="tgs-qr-status <?php echo $is_done ? 'is-done' : 'is-todo'; ?>">
        <span class="dashicons dashicons-<?php echo $is_done ? 'yes-alt' : 'info'; ?>"></span>
        <div>
            <?php if ($is_done) : ?>
                <strong>Cửa hàng đã gửi đủ thông tin</strong>
                <p>
                    Người gửi gần nhất:
                    <strong><?php echo esc_html($config['submitter_name'] !== '' ? $config['submitter_name'] : '—'); ?></strong>
                    <?php if ($config['submitter_role'] !== '') : ?>
                        (<?php echo esc_html($config['submitter_role']); ?>)
                    <?php endif; ?>
                    <?php if ($config['submitted_at'] !== '') : ?>
                        lúc <strong><?php echo esc_html(mysql2date('H:i - d/m/Y', $config['submitted_at'])); ?></strong>
                    <?php endif; ?>
                    <?php if (intval($config['submit_count']) > 1) : ?>
                        (đã cập nhật <?php echo intval($config['submit_count']); ?> lần)
                    <?php endif; ?>
                </p>
                <p class="tgs-qr-status-hint">Cần đổi ảnh khác thì chọn ảnh mới rồi bấm Lưu lại, thông tin cũ sẽ được thay thế.</p>
            <?php else : ?>
                <strong>Cửa hàng chưa gửi đủ</strong>
                <p>
                    Còn thiếu:
                    <?php foreach ($missing as $label) : ?>
                        <span class="tgs-qr-missing-tag"><?php echo esc_html($label); ?></span>
                    <?php endforeach; ?>
                </p>
            <?php endif; ?>
        </div>
    </div>

    <form method="post"
          action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
          enctype="multipart/form-data"
          class="tgs-qr-form"
          id="tgsQrForm">

        <input type="hidden" name="action" value="tgs_pos_qr_save">
        <?php wp_nonce_field(TGS_POS_QR_Config::NONCE_SAVE); ?>

        <div class="tgs-qr-grid">

            <!-- ================= Cột ảnh QR ================= -->
            <div class="tgs-qr-card">
                <h2><span class="dashicons dashicons-format-image"></span> Ảnh mã QR <span class="tgs-qr-req">*</span></h2>

                <div class="tgs-qr-preview" id="tgsQrPreview">
                    <?php if ($has_qr) : ?>
                        <img src="<?php echo esc_url($config['qr_image_url']); ?>" alt="Mã QR cửa hàng">
                    <?php else : ?>
                        <div class="tgs-qr-placeholder">
                            <span class="dashicons dashicons-camera-alt"></span>
                            <p>Chưa có ảnh QR</p>
                        </div>
                    <?php endif; ?>
                </div>

                <label class="tgs-qr-file-label" for="tgsQrImage">
                    <span class="dashicons dashicons-upload"></span>
                    <?php echo $has_qr ? 'Chọn ảnh khác để thay thế' : 'Chọn ảnh QR từ máy / điện thoại'; ?>
                </label>
                <input type="file"
                       name="qr_image"
                       id="tgsQrImage"
                       accept="image/png, image/jpeg, image/webp, image/gif">

                <p class="tgs-qr-hint">
                    Nhận ảnh JPG, PNG, WEBP, GIF - tối đa 8MB.
                    Chụp sao cho <strong>thấy rõ toàn bộ ô vuông QR</strong>, không bị mờ hoặc khuất góc.
                    Phải đúng mã QR đang dán tại quầy cho khách quét.
                </p>

                <hr style="margin:18px 0;">

                <h2><span class="dashicons dashicons-media-document"></span> Ảnh phiếu bán hàng <span class="tgs-qr-req">*</span></h2>

                <div class="tgs-qr-preview" id="tgsBillPreview">
                    <?php if ($has_bill) : ?>
                        <img src="<?php echo esc_url($config['bill_image_url']); ?>" alt="Phiếu bán hàng">
                    <?php else : ?>
                        <div class="tgs-qr-placeholder">
                            <span class="dashicons dashicons-media-document"></span>
                            <p>Chưa có ảnh phiếu</p>
                        </div>
                    <?php endif; ?>
                </div>

                <label class="tgs-qr-file-label" for="tgsBillImage">
                    <span class="dashicons dashicons-upload"></span>
                    <?php echo $has_bill ? 'Chọn ảnh khác để thay thế' : 'Chọn ảnh phiếu bán hàng'; ?>
                </label>
                <input type="file"
                       name="bill_image"
                       id="tgsBillImage"
                       accept="image/png, image/jpeg, image/webp, image/gif">

                <p class="tgs-qr-hint">
                    Chụp <strong>thật nét phần đầu phiếu</strong> - phải đọc rõ được
                    <strong>tên cửa hàng, địa chỉ và số điện thoại</strong>.
                </p>
            </div>

            <!-- ================= Cột thông tin ================= -->
            <div class="tgs-qr-card">
                <h2><span class="dashicons dashicons-admin-users"></span> Người điền phiếu <span class="tgs-qr-req">*</span></h2>

                <div class="tgs-qr-field">
                    <label for="tgsQrSubName">Họ và tên</label>
                    <input type="text"
                           name="submitter_name"
                           id="tgsQrSubName"
                           autocomplete="off"
                           value="<?php echo esc_attr($config['submitter_name']); ?>"
                           placeholder="VD: Nguyễn Thị Hoa">
                </div>

                <div class="tgs-qr-field">
                    <label for="tgsQrPhone">Số điện thoại / Zalo</label>
                    <input type="text"
                           name="contact_phone"
                           id="tgsQrPhone"
                           autocomplete="off"
                           value="<?php echo esc_attr($config['contact_phone']); ?>"
                           placeholder="Để bộ phận triển khai gọi lại khi cần">
                </div>

                <div class="tgs-qr-field">
                    <label for="tgsQrRole">Chức vụ tại cửa hàng</label>
                    <input type="text"
                           name="submitter_role"
                           id="tgsQrRole"
                           autocomplete="off"
                           list="tgsQrRoleList"
                           value="<?php echo esc_attr($config['submitter_role']); ?>"
                           placeholder="VD: Cửa hàng trưởng">
                    <datalist id="tgsQrRoleList">
                        <option value="Cửa hàng trưởng"></option>
                        <option value="Quản lý cửa hàng"></option>
                        <option value="Nhân viên bán hàng"></option>
                        <option value="Thu ngân"></option>
                        <option value="Chủ cửa hàng"></option>
                    </datalist>
                </div>

                <hr style="margin:18px 0;">

                <h2>
                    <span class="dashicons dashicons-media-document"></span> Thông tin in trên phiếu
                    <span class="tgs-qr-optional">không bắt buộc</span>
                </h2>

                <div class="tgs-qr-field">
                    <label for="tgsQrBillName">Tên cửa hàng in trên phiếu</label>
                    <input type="text"
                           name="bill_shop_name"
                           id="tgsQrBillName"
                           autocomplete="off"
                           value="<?php echo esc_attr($config['bill_shop_name']); ?>"
                           placeholder="VD: THẾ GIỚI SỮA TỨ TRƯNG">
                </div>

                <div class="tgs-qr-field">
                    <label for="tgsQrBillAddr">Địa chỉ in trên phiếu</label>
                    <input type="text"
                           name="bill_address"
                           id="tgsQrBillAddr"
                           autocomplete="off"
                           value="<?php echo esc_attr($config['bill_address']); ?>"
                           placeholder="VD: Thôn Văn Trưng, huyện Vĩnh Tường, tỉnh Phú Thọ">
                </div>

                <div class="tgs-qr-field">
                    <label for="tgsQrBillPhone">SĐT in trên phiếu</label>
                    <input type="text"
                           name="bill_phone"
                           id="tgsQrBillPhone"
                           autocomplete="off"
                           value="<?php echo esc_attr($config['bill_phone']); ?>"
                           placeholder="VD: 0868934199">
                </div>

                <hr style="margin:18px 0;">

                <h2>
                    <span class="dashicons dashicons-bank"></span> Tài khoản ngân hàng
                    <span class="tgs-qr-optional">không bắt buộc</span>
                </h2>
                <p class="tgs-qr-hint" style="margin-top:-6px;margin-bottom:4px;">
                    Không biết thì cứ để trống, bộ phận triển khai tự đọc từ ảnh QR.
                </p>

                <div class="tgs-qr-field">
                    <label for="tgsQrBank">Ngân hàng</label>
                    <select name="bank_pick" id="tgsQrBank">
                        <option value="">-- Chọn ngân hàng --</option>
                        <?php foreach ($banks as $bank) : ?>
                            <option value="<?php echo esc_attr($bank['bin']); ?>"
                                <?php selected($config['bank_bin'], $bank['bin']); ?>>
                                <?php echo esc_html($bank['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="tgs-qr-field">
                    <label for="tgsQrAccount">Số tài khoản</label>
                    <input type="text"
                           name="account_number"
                           id="tgsQrAccount"
                           inputmode="numeric"
                           autocomplete="off"
                           value="<?php echo esc_attr($config['account_number']); ?>"
                           placeholder="Nhập đúng dãy số trên app ngân hàng">
                </div>

                <div class="tgs-qr-field">
                    <label for="tgsQrHolder">Tên chủ tài khoản</label>
                    <input type="text"
                           name="account_holder"
                           id="tgsQrHolder"
                           autocomplete="off"
                           value="<?php echo esc_attr($config['account_holder']); ?>"
                           placeholder="VD: NGUYEN VAN A">
                    <span class="tgs-qr-hint">Ghi đúng như trên app ngân hàng (không dấu, viết hoa).</span>
                </div>

                <div class="tgs-qr-field">
                    <label for="tgsQrNote">Ghi chú / mong muốn thêm</label>
                    <textarea name="shop_note"
                              id="tgsQrNote"
                              rows="3"
                              placeholder="Cửa hàng có góp ý hay mong muốn gì thì viết ở đây..."><?php echo esc_textarea($config['shop_note']); ?></textarea>
                </div>
            </div>
        </div>

        <!-- Bước cam kết - phải tick thì máy chủ mới nhận -->
        <label class="tgs-qr-confirm" for="tgsQrConfirm">
            <input type="checkbox" name="confirm" id="tgsQrConfirm" value="1">
            <span>
                Tôi xác nhận các thông tin và hình ảnh trên là <strong>đúng của cửa hàng</strong>,
                mã QR gửi lên đúng là mã khách đang quét tại quầy.
            </span>
        </label>

        <div class="tgs-qr-actions">
            <button type="submit" class="button button-primary button-hero" id="tgsQrSubmit">
                <span class="dashicons dashicons-saved"></span>
                Lưu lại
            </button>
            <span class="tgs-qr-actions-hint">
                Bắt buộc: <strong>ảnh mã QR</strong>, <strong>ảnh phiếu bán hàng</strong> và
                <strong>thông tin người điền</strong>. Các ô còn lại để trống cũng lưu được.
            </span>
        </div>
    </form>
</div>
