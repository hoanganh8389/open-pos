<?php
/**
 * Modal khai báo QR + phiếu bán hàng trên giao diện POS.
 *
 * In ở wp_footer bởi TGS_POS_QR_Frontend. Mở bằng hai cách: menu Thiết lập →
 * Cấu hình QR, hoặc tự bật mỗi lần vào trang bán hàng khi shop chưa nộp đủ.
 *
 * Bố cục cố định 3 tầng: đầu - phần cuộn - chân. Chỉ phần giữa cuộn, nên hai
 * nút ở chân LUÔN nhìn thấy, kể cả khi các chị để màn hình 125% hay dùng laptop
 * màn thấp.
 *
 * Biến có sẵn từ nơi gọi: $config, $banks, $can_edit, $has_qr, $has_bill,
 * $missing, $locked
 *
 * $locked = chưa gửi đủ: bỏ nút đóng, bỏ nút "Để sau", nền không bấm ra được.
 */

if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="tgs-qrm" id="tgsQrModal" hidden aria-hidden="true" role="dialog" aria-modal="true"
     aria-labelledby="tgsQrModalTitle">
    <div class="tgs-qrm__backdrop"<?php echo $locked ? '' : ' data-qrm-close'; ?>></div>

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
                <h2 id="tgsQrModalTitle">Gửi ảnh mã QR và phiếu bán hàng</h2>
                <p class="tgs-qrm__shop"><?php echo esc_html(get_bloginfo('name')); ?></p>
            </div>
            <?php if (!$locked) : ?>
                <button type="button" class="tgs-qrm__close" data-qrm-close aria-label="Đóng">&times;</button>
            <?php endif; ?>
        </div>

        <?php if (!$can_edit) : ?>

            <!--
                Nhánh này gần như không bao giờ chạy: modal chỉ in ra khi đã
                đăng nhập. Giữ lại để phòng trường hợp phiên hết hạn giữa chừng,
                hoặc ai đó siết lại bằng filter tgs_pos_qr_can_submit.
            -->
            <div class="tgs-qrm__scroll">
                <div class="tgs-qrm__denied">
                    Phiên đăng nhập đã hết hạn. Vui lòng <strong>tải lại trang</strong> rồi gửi lại.
                </div>
            </div>

            <div class="tgs-qrm__foot">
                <button type="button" class="tgs-qrm__btn tgs-qrm__btn--ghost" data-qrm-close>Đóng</button>
            </div>

        <?php else : ?>

        <form class="tgs-qrm__form" id="tgsQrmForm" enctype="multipart/form-data">

            <!-- Tầng 2: phần cuộn -->
            <div class="tgs-qrm__scroll">

                <!-- Lời nhắc: nói thẳng đang thiếu đúng những gì -->
                <div class="tgs-qrm__alert" id="tgsQrmAlert" <?php echo empty($missing) ? 'hidden' : ''; ?>>
                    <strong>Sắp triển khai phần mềm mới</strong>
                    <p>Đề nghị cửa hàng gửi <strong>ảnh mã QR</strong> đang dán tại quầy và <strong>ảnh một phiếu bán hàng</strong> của cửa hàng.</p>

                    <?php if (!empty($missing)) : ?>
                        <p class="tgs-qrm__missing">
                            Còn thiếu:
                            <?php foreach ($missing as $label) : ?>
                                <span class="tgs-qrm__missing-tag"><?php echo esc_html($label); ?></span>
                            <?php endforeach; ?>
                        </p>
                    <?php endif; ?>

                    <p class="tgs-qrm__alert-warn">Chụp thật nét, đọc được chữ. Gửi nhầm QR cá nhân hoặc QR cửa hàng khác sẽ làm tiền khách chuyển vào sai tài khoản.</p>
                </div>

                <!-- Xác nhận đã nộp đủ -->
                <div class="tgs-qrm__done" id="tgsQrmDone" <?php echo empty($missing) ? '' : 'hidden'; ?>>
                    <span class="tgs-qrm__done-tick" aria-hidden="true">&#10003;</span>
                    <div class="tgs-qrm__done-text">
                        <strong>Cửa hàng đã gửi đủ thông tin</strong>
                        <p id="tgsQrmDoneMeta">
                            <?php
                            if ($config['submitter_name'] !== '' || $config['submitted_by_name'] !== '') {
                                $who = $config['submitter_name'] !== '' ? $config['submitter_name'] : $config['submitted_by_name'];
                                echo 'Người gửi: ' . esc_html($who);
                                if ($config['submitted_at'] !== '') {
                                    echo ' &middot; ' . esc_html(mysql2date('H:i d/m/Y', $config['submitted_at']));
                                }
                            }
                            ?>
                        </p>
                    </div>
                </div>

                <!-- ============ Việc chính: HAI tấm ảnh ============ -->
                <div class="tgs-qrm__uploads">

                    <!-- Ảnh QR -->
                    <div class="tgs-qrm__upload <?php echo $has_qr ? 'is-done' : ''; ?>" id="tgsQrmBoxQr">
                        <div class="tgs-qrm__upload-head">
                            <span class="tgs-qrm__upload-title">1. Ảnh mã QR <span class="tgs-qrm__req">*</span></span>
                            <span class="tgs-qrm__upload-state" data-role="state"><?php echo $has_qr ? 'Đã có' : 'Chưa có'; ?></span>
                        </div>

                        <div class="tgs-qrm__preview" id="tgsQrmPreview">
                            <?php if ($has_qr) : ?>
                                <img src="<?php echo esc_url($config['qr_image_url']); ?>" alt="Mã QR cửa hàng">
                            <?php else : ?>
                                <div class="tgs-qrm__ph">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                              d="M4.75 4.75h5v5h-5v-5Zm9.5 0h5v5h-5v-5Zm-9.5 9.5h5v5h-5v-5Zm9.5 1.5h1.5m3 0h-1.5m-3 3.5h5" />
                                    </svg>
                                    <span>Mã QR khách quét</span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <label class="tgs-qrm__file" for="tgsQrmImage">
                            <?php echo $has_qr ? 'Chọn ảnh khác' : 'Chọn ảnh mã QR'; ?>
                        </label>
                        <input type="file" id="tgsQrmImage" name="qr_image" class="tgs-qrm__fileinput"
                               accept="image/png, image/jpeg, image/webp, image/gif">
                        <p class="tgs-qrm__filename" data-role="filename" hidden></p>
                    </div>

                    <!-- Ảnh phiếu bán hàng -->
                    <div class="tgs-qrm__upload <?php echo $has_bill ? 'is-done' : ''; ?>" id="tgsQrmBoxBill">
                        <div class="tgs-qrm__upload-head">
                            <span class="tgs-qrm__upload-title">2. Ảnh phiếu bán hàng <span class="tgs-qrm__req">*</span></span>
                            <span class="tgs-qrm__upload-state" data-role="state"><?php echo $has_bill ? 'Đã có' : 'Chưa có'; ?></span>
                        </div>

                        <div class="tgs-qrm__preview" id="tgsQrmPreviewBill">
                            <?php if ($has_bill) : ?>
                                <img src="<?php echo esc_url($config['bill_image_url']); ?>" alt="Phiếu bán hàng">
                            <?php else : ?>
                                <div class="tgs-qrm__ph">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                              d="M7 4.75h10a1 1 0 0 1 1 1v12.5l-2-1.25-2 1.25-2-1.25-2 1.25-2-1.25-2 1.25V5.75a1 1 0 0 1 1-1Zm2.25 4h5.5m-5.5 3h5.5" />
                                    </svg>
                                    <span>Phiếu bán hàng</span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <label class="tgs-qrm__file" for="tgsQrmBillImage">
                            <?php echo $has_bill ? 'Chọn ảnh khác' : 'Chọn ảnh phiếu'; ?>
                        </label>
                        <input type="file" id="tgsQrmBillImage" name="bill_image" class="tgs-qrm__fileinput"
                               accept="image/png, image/jpeg, image/webp, image/gif">
                        <p class="tgs-qrm__filename" data-role="filename" hidden></p>
                    </div>
                </div>

                <p class="tgs-qrm__hint tgs-qrm__hint--center">
                    <strong>Chụp thật nét</strong> — phần đầu phiếu phải đọc rõ được
                    <strong>tên cửa hàng, địa chỉ và số điện thoại</strong>. Nhận JPG, PNG, WEBP, GIF, tối đa 8MB mỗi ảnh.
                </p>

                <!-- ============ Người điền ============ -->
                <div class="tgs-qrm__block">
                    <div class="tgs-qrm__block-title">3. Người điền phiếu <span class="tgs-qrm__req">*</span></div>

                    <div class="tgs-qrm__fields">
                        <div class="tgs-qrm__field">
                            <label for="tgsQrmSubName">Họ và tên</label>
                            <input type="text" id="tgsQrmSubName" name="submitter_name" class="tgs-qrm__input"
                                   autocomplete="off" value="<?php echo esc_attr($config['submitter_name']); ?>"
                                   placeholder="VD: Nguyễn Thị Hoa">
                        </div>

                        <div class="tgs-qrm__field">
                            <label for="tgsQrmPhone">Số điện thoại / Zalo</label>
                            <input type="text" id="tgsQrmPhone" name="contact_phone" class="tgs-qrm__input"
                                   inputmode="tel" autocomplete="off"
                                   value="<?php echo esc_attr($config['contact_phone']); ?>"
                                   placeholder="Để triển khai gọi lại khi cần">
                        </div>

                        <div class="tgs-qrm__field tgs-qrm__field--wide">
                            <label for="tgsQrmRole">Chức vụ tại cửa hàng</label>
                            <input type="text" id="tgsQrmRole" name="submitter_role" class="tgs-qrm__input"
                                   autocomplete="off" list="tgsQrmRoleList"
                                   value="<?php echo esc_attr($config['submitter_role']); ?>"
                                   placeholder="VD: Cửa hàng trưởng">
                            <datalist id="tgsQrmRoleList">
                                <option value="Cửa hàng trưởng"></option>
                                <option value="Quản lý cửa hàng"></option>
                                <option value="Nhân viên bán hàng"></option>
                                <option value="Thu ngân"></option>
                                <option value="Chủ cửa hàng"></option>
                            </datalist>
                        </div>
                    </div>
                </div>

                <!-- ============ Phần phụ, gấp lại ============ -->
                <details class="tgs-qrm__more">
                    <summary>
                        Thông tin trên phiếu &amp; tài khoản ngân hàng
                        <span class="tgs-qrm__optional">không bắt buộc</span>
                    </summary>

                    <div class="tgs-qrm__more-body">
                        <p class="tgs-qrm__more-hint">
                            Biết thì điền giúp cho nhanh, không biết cứ để trống — bộ phận triển khai tự đọc từ ảnh.
                        </p>

                        <div class="tgs-qrm__fields">
                            <div class="tgs-qrm__field tgs-qrm__field--wide">
                                <label for="tgsQrmBillName">Tên cửa hàng in trên phiếu</label>
                                <input type="text" id="tgsQrmBillName" name="bill_shop_name" class="tgs-qrm__input"
                                       autocomplete="off" value="<?php echo esc_attr($config['bill_shop_name']); ?>"
                                       placeholder="VD: THẾ GIỚI SỮA TỨ TRƯNG">
                            </div>

                            <div class="tgs-qrm__field tgs-qrm__field--wide">
                                <label for="tgsQrmBillAddr">Địa chỉ in trên phiếu</label>
                                <input type="text" id="tgsQrmBillAddr" name="bill_address" class="tgs-qrm__input"
                                       autocomplete="off" value="<?php echo esc_attr($config['bill_address']); ?>"
                                       placeholder="VD: Thôn Văn Trưng, huyện Vĩnh Tường, tỉnh Phú Thọ">
                            </div>

                            <div class="tgs-qrm__field">
                                <label for="tgsQrmBillPhone">SĐT in trên phiếu</label>
                                <input type="text" id="tgsQrmBillPhone" name="bill_phone" class="tgs-qrm__input"
                                       inputmode="tel" autocomplete="off"
                                       value="<?php echo esc_attr($config['bill_phone']); ?>"
                                       placeholder="VD: 0868934199">
                            </div>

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
                                       autocomplete="off" value="<?php echo esc_attr($config['account_holder']); ?>"
                                       placeholder="VD: NGUYEN VAN A">
                            </div>

                        </div>
                    </div>
                </details>

                <!--
                    Ghi chú để HẲN RA NGOÀI, không gấp vào khối phụ: đây là chỗ
                    duy nhất shop nói được ý của mình. Nhét vào trong khối gấp
                    thì gần như không ai mở ra, coi như mất kênh góp ý.
                -->
                <div class="tgs-qrm__block">
                    <div class="tgs-qrm__block-title">
                        4. Ghi chú / mong muốn của cửa hàng
                        <span class="tgs-qrm__optional">không bắt buộc</span>
                    </div>
                    <textarea id="tgsQrmNote" name="shop_note" rows="3" class="tgs-qrm__input"
                              placeholder="Cửa hàng có góp ý, thắc mắc hay mong muốn gì về phần mềm mới thì viết ở đây..."><?php echo esc_textarea($config['shop_note']); ?></textarea>
                </div>

                <!-- ============ Bước cam kết ============ -->
                <label class="tgs-qrm__confirm" for="tgsQrmConfirm">
                    <input type="checkbox" id="tgsQrmConfirm" name="confirm" value="1">
                    <span>
                        Tôi xác nhận các thông tin và hình ảnh trên là <strong>đúng của cửa hàng</strong>,
                        mã QR gửi lên đúng là mã khách đang quét tại quầy.
                    </span>
                </label>

                <div class="tgs-qrm__msg" id="tgsQrmMsg" hidden></div>
            </div>

            <!-- Tầng 3: chân, không cuộn -->
            <div class="tgs-qrm__foot">
                <?php if (!$locked) : ?>
                    <button type="button" class="tgs-qrm__btn tgs-qrm__btn--ghost" data-qrm-close>Để sau</button>
                <?php endif; ?>
                <button type="submit" class="tgs-qrm__btn tgs-qrm__btn--primary" id="tgsQrmSubmit">
                    <?php echo empty($missing) ? 'Gửi lại' : 'Gửi thông tin'; ?>
                </button>
            </div>
        </form>

        <?php endif; ?>
    </div>
</div>
