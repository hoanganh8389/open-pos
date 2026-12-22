<?php
/**
 * THẺ NHÂN VIÊN Ở THANH MENU — đổi mật khẩu, đăng xuất.
 *
 * Tách ra một file vì hai chỗ cùng dùng: thanh menu của màn máy bàn, và thanh
 * menu trong "Chế độ bán hàng có hình ảnh". Để hai bản chép tay thì sớm muộn
 * một bên đổi, một bên quên.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>
                            <div class="pos-compact-menu__group pos-compact-menu__group--account"
                                data-compact-menu-group="account">
                                <button type="button"
                                    class="pos-compact-menu__btn pos-compact-menu__group-toggle pos-compact-account"
                                    aria-expanded="false" aria-haspopup="true"
                                    title="Tài khoản: chốt ca cuối ngày, đổi mật khẩu, đăng xuất">
                                    <span class="pos-compact-account__avatar" aria-hidden="true">
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                            stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                                d="M12 12a4 4 0 100-8 4 4 0 000 8zm-7 8a7 7 0 1114 0H5z" />
                                        </svg>
                                    </span>
                                    <span class="pos-compact-account__text">
                                        <span class="pos-compact-account__eyebrow">Nhân viên phụ trách</span>
                                        <span class="pos-compact-account__name" x-text="cashierName"></span>
                                    </span>
                                </button>
                                <div class="pos-compact-menu__group-items">
                                    <?php
                                    /*
                                     * CHỐT CA CUỐI NGÀY — xuất Excel tồn kho cuối ca (có màu), tên file
                                     * <ngày>_<tháng>_<mã shop>_<tên shop>_Bao_cao_ton_kho.xlsx.
                                     * Tệp JS chốt ca cũ đã gỡ 22/12/2026 (không còn loader từ 8c358923);
                                     * máy bán React mở màn Chốt ca (route shift). Partial này không còn được nạp.
                                     */
                                    ?>
                                    <button type="button"
                                        class="pos-compact-menu__btn pos-compact-menu__btn--child pos-shift-close"
                                        onclick="window.TGSShiftClose && window.TGSShiftClose.run(this)"
                                        title="Chốt ca cuối ngày: tải tồn kho mới nhất và xuất Excel (STT, Mã hàng, ĐVT nhỏ nhất, Số lượng)">
                                        <svg class="pos-compact-menu__icon" xmlns="http://www.w3.org/2000/svg"
                                            fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                                d="M9 12l2 2 4-4M7 3h10a2 2 0 012 2v14a2 2 0 01-2 2H7a2 2 0 01-2-2V5a2 2 0 012-2z" />
                                        </svg>
                                        <span class="pos-shift-close__label">Chốt ca cuối ngày</span>
                                    </button>
                                    <style>
                                        .pos-compact-menu__btn.pos-shift-close {
                                            border-color: #F59E0B !important; background: #FFF7E6 !important;
                                            color: #9A3412 !important; font-weight: 700;
                                        }
                                        .pos-compact-menu__btn.pos-shift-close:hover { background: #FFEDD5 !important; }
                                        .pos-compact-menu__btn.pos-shift-close:disabled { opacity: .65; cursor: wait; }
                                    </style>
                                    <button type="button" class="pos-compact-menu__btn pos-compact-menu__btn--child"
                                        x-on:click="TGSChangePassword.open()">
                                        <svg class="pos-compact-menu__icon" xmlns="http://www.w3.org/2000/svg"
                                            fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                                d="M16.5 10.5V7.75a4.5 4.5 0 10-9 0v2.75M6.25 10.5h11.5v8.75H6.25z" />
                                        </svg>
                                        <span>Đổi mật khẩu</span>
                                    </button>
                                    <a href="<?php echo esc_url(wp_logout_url(home_url('pos'))); ?>"
                                        class="pos-compact-menu__btn pos-compact-menu__btn--child pos-compact-account__logout">
                                        <svg class="pos-compact-menu__icon" xmlns="http://www.w3.org/2000/svg"
                                            fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                                d="M10.75 7.25V6.5a1.75 1.75 0 0 1 1.75-1.75h4.75A1.75 1.75 0 0 1 19 6.5v11a1.75 1.75 0 0 1-1.75 1.75H12.5a1.75 1.75 0 0 1-1.75-1.75v-.75M14 12H5.75m0 0 2.75-2.75M5.75 12l2.75 2.75" />
                                        </svg>
                                        <span>Đăng xuất</span>
                                    </a>
                                </div>
                            </div>
