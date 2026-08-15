<?php
/**
 * Modal khai báo QR trên giao diện POS.
 *
 * In ở wp_footer bởi TGS_POS_QR_Frontend. Mở bằng hai cách: menu Thiết lập →
 * Cấu hình QR, hoặc tự bật khi shop chưa gửi ảnh QR.
 *
 * Bố cục cố định 3 tầng: đầu - phần cuộn - chân. Chỉ phần giữa cuộn, nên hai
 * nút ở chân LUÔN nhìn thấy, kể cả khi các chị để màn hình 125% hay dùng laptop
 * màn thấp.
 *
 * Biến có sẵn từ nơi gọi: $config, $banks, $can_edit, $has_qr
 */

if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="tgs-qrm" id="tgsQrModal" hidden aria-hidden="true" role="dialog" aria-modal="true"
     aria-labelledby="tgsQrModalTitle">
    <div class="tgs-qrm__backdrop" data-qrm-close></div>

    <div class="tgs-qrm__panel" role="document">

        <!-- Tầng 1: đầu, không cuộn -->
        <div class="tgs-qrm__head">
            <div class="tgs-qrm__head-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round"
                          d="M4.75 4.75h4.5v4.5h-4.5v-4.5Zm10 0h4.5v4.5h-4.5v-4.5Zm-10 10h4.5v4.5h-4.5v-4.5Zm10 1.5h1.5m-1.5 3h4.5m-1.5-4.5h1.5" />
                </svg>
            </div>
            <div class="tgs-qrm__head-text">
                <h2 id="tgsQrModalTitle">Gửi ảnh mã QR của cửa hàng</h2>
                <p class="tgs-qrm__shop"><?php echo esc_html(get_bloginfo('name')); ?></p>
            </div>
            <button type="button" class="tgs-qrm__close" data-qrm-close aria-label="Đóng">&times;</button>
        </div>

        <?php if (!$can_edit) : ?>

            <div class="tgs-qrm__scroll">
                <div class="tgs-qrm__denied">
                    Tài khoản của bạn chỉ xem được thông tin này. Vui lòng nhờ <strong>quản lý cửa hàng</strong>
                    đăng nhập để tải ảnh QR lên.
                </div>
            </div>

            <div class="tgs-qrm__foot">
                <button type="button" class="tgs-qrm__btn tgs-qrm__btn--ghost" data-qrm-close>Đóng</button>
            </div>

        <?php else : ?>

        <form class="tgs-qrm__form" id="tgsQrmForm" enctype="multipart/form-data">

            <!-- Tầng 2: phần cuộn -->
            <div class="tgs-qrm__scroll">

                <!-- Lời nhắc, chỉ khi chưa gửi ảnh -->
                <div class="tgs-qrm__alert" id="tgsQrmAlert" <?php echo $has_qr ? 'hidden' : ''; ?>>
                    <strong>Sắp triển khai phần mềm mới</strong>
                    <p>Đề nghị cửa hàng tải lên ảnh mã QR <strong>đang dán tại quầy cho khách quét</strong>.</p>
                    <p class="tgs-qrm__alert-warn">Gửi nhầm QR cá nhân hoặc QR cửa hàng khác sẽ làm tiền khách chuyển vào sai tài khoản.</p>
                </div>

                <!-- Xác nhận đã gửi -->
                <div class="tgs-qrm__done" id="tgsQrmDone" <?php echo $has_qr ? '' : 'hidden'; ?>>
                    <span class="tgs-qrm__done-tick" aria-hidden="true">&#10003;</span>
                    <div class="tgs-qrm__done-text">
                        <strong>Cửa hàng đã gửi ảnh QR</strong>
                        <p id="tgsQrmDoneMeta">
                            <?php
                            if ($config['submitted_by_name'] !== '') {
                                echo 'Người gửi: ' . esc_html($config['submitted_by_name']);
                                if ($config['submitted_at'] !== '') {
                                    echo ' &middot; ' . esc_html(mysql2date('H:i d/m/Y', $config['submitted_at']));
                                }
                            }
                            ?>
                        </p>
                    </div>
                </div>

                <!-- Việc chính: ảnh QR -->
                <div class="tgs-qrm__main">
                    <div class="tgs-qrm__preview" id="tgsQrmPreview">
                        <?php if ($has_qr) : ?>
                            <img src="<?php echo esc_url($config['qr_image_url']); ?>" alt="Mã QR cửa hàng">
                        <?php else : ?>
                            <div class="tgs-qrm__ph">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                          d="M4 16.5V18a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-1.5M12 15V4m0 0L8 8m4-4 4 4" />
                                </svg>
                                <span>Chưa có ảnh QR</span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="tgs-qrm__main-side">
                        <label class="tgs-qrm__file" for="tgsQrmImage">
                            <?php echo $has_qr ? 'Chọn ảnh khác' : 'Chọn ảnh mã QR'; ?>
                        </label>
                        <input type="file" id="tgsQrmImage" name="qr_image"
                               accept="image/png, image/jpeg, image/webp, image/gif">

                        <p class="tgs-qrm__hint">
                            Chụp rõ toàn bộ ô vuông QR, không mờ, không khuất góc. Tối đa 8MB.
                        </p>
                        <p class="tgs-qrm__filename" id="tgsQrmFileName" hidden></p>
                    </div>
                </div>

                <!-- Phần phụ: gấp lại cho gọn, shop nào biết thì mở ra điền -->
                <details class="tgs-qrm__more">
                    <summary>
                        Thông tin tài khoản ngân hàng
                        <span class="tgs-qrm__optional">không bắt buộc</span>
                    </summary>

                    <div class="tgs-qrm__more-body">
                        <p class="tgs-qrm__more-hint">
                            Không biết thì cứ để trống, bộ phận triển khai tự đọc từ ảnh QR.
                        </p>

                        <div class="tgs-qrm__fields">
                            <div class="tgs-qrm__field">
                                <label for="tgsQrmBank">Ngân hàng</label>
                                <select id="tgsQrmBank" name="bank_pick" class="tgs-qrm__input">
                                    <option value="">-- Chọn ngân hàng --</option>
                                    <?php foreach ($banks as $bank) : ?>
                                        <option value="<?php echo esc_attr($bank['bin']); ?>"
                                            <?php selected($config['bank_bin'], $bank['bin']); ?>>
                                            <?php echo esc_html($bank['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="tgs-qrm__field">
                                <label for="tgsQrmAcc">Số tài khoản</label>
                                <input type="text" id="tgsQrmAcc" name="account_number" class="tgs-qrm__input"
                                       inputmode="numeric" autocomplete="off"
                                       value="<?php echo esc_attr($config['account_number']); ?>"
                                       placeholder="Dãy số trên app ngân hàng">
                            </div>

                            <div class="tgs-qrm__field">
                                <label for="tgsQrmHolder">Tên chủ tài khoản</label>
                                <input type="text" id="tgsQrmHolder" name="account_holder" class="tgs-qrm__input"
                                       autocomplete="off"
                                       value="<?php echo esc_attr($config['account_holder']); ?>"
                                       placeholder="VD: NGUYEN VAN A">
                            </div>

                            <div class="tgs-qrm__field">
                                <label for="tgsQrmPhone">SĐT / Zalo người gửi</label>
                                <input type="text" id="tgsQrmPhone" name="contact_phone" class="tgs-qrm__input"
                                       autocomplete="off"
                                       value="<?php echo esc_attr($config['contact_phone']); ?>"
                                       placeholder="Để triển khai gọi lại khi cần">
                            </div>

                            <div class="tgs-qrm__field tgs-qrm__field--wide">
                                <label for="tgsQrmNote">Ghi chú</label>
                                <textarea id="tgsQrmNote" name="shop_note" rows="2" class="tgs-qrm__input"
                                          placeholder="VD: QR đứng tên chủ nhà..."><?php echo esc_textarea($config['shop_note']); ?></textarea>
                            </div>
                        </div>
                    </div>
                </details>

                <div class="tgs-qrm__msg" id="tgsQrmMsg" hidden></div>
            </div>

            <!-- Tầng 3: chân, không cuộn -->
            <div class="tgs-qrm__foot">
                <button type="button" class="tgs-qrm__btn tgs-qrm__btn--ghost" data-qrm-close>Để sau</button>
                <button type="submit" class="tgs-qrm__btn tgs-qrm__btn--primary" id="tgsQrmSubmit">
                    <?php echo $has_qr ? 'Gửi lại' : 'Gửi ảnh QR'; ?>
                </button>
            </div>
        </form>

        <?php endif; ?>
    </div>
</div>
