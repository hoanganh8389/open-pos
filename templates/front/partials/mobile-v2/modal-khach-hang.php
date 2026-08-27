<?php
/** Modal tạo khách hàng dành riêng cho mobile v2. */
defined('ABSPATH') || exit;
?>
<div class="m-sheet" x-show="showCustomerModal" x-cloak x-transition.opacity>
    <button type="button" class="m-sheet__backdrop" aria-label="Đóng" x-on:click="closeCustomerModal()"></button>

    <section class="m-sheet__panel m-customer-sheet" role="dialog" aria-modal="true" aria-label="Khách hàng"
        x-on:click.stop>
        <header class="m-sheet__head">
            <div>
                <div class="m-sheet__title" x-text="isEditingCustomer ? 'Cập nhật khách hàng' : 'Khách hàng mới'"></div>
                <div class="m-sheet__sub"
                    x-text="isEditingCustomer ? 'Sửa thông tin khách đã chọn' : 'Lưu thông tin để áp dụng ưu đãi và tích điểm'">
                </div>
            </div>
            <button type="button" class="m-sheet__close" aria-label="Đóng" x-on:click="closeCustomerModal()">
                <?php echo tgs_mv2_icon('close'); ?>
            </button>
        </header>

        <div class="m-sheet__body">
            <div class="m-field">
                <label class="m-field__label">Số điện thoại <span class="m-required">*</span></label>
                <input type="tel" inputmode="tel" class="m-field__input" x-ref="customerPhoneInput"
                    x-model="newCustomer.phone" :disabled="isEditingCustomer"
                    x-on:input.debounce.500ms="validateCustomerPhone()" placeholder="Nhập số điện thoại khách">
                <div class="m-field__hint" x-show="isValidatingPhone" x-cloak>Đang kiểm tra số điện thoại…</div>
                <div class="m-field__error" x-show="customerPhoneError" x-cloak x-text="customerPhoneError"></div>
            </div>

            <div class="m-field">
                <label class="m-field__label">Tên khách hàng <span class="m-required">*</span></label>
                <input type="text" class="m-field__input" x-ref="customerNameInput" x-model="newCustomer.name"
                    autocomplete="name" placeholder="Nhập tên khách hàng">
            </div>

            <div class="m-field">
                <label class="m-field__label">Ngày sinh của bé <span class="m-field__optional">(không bắt
                        buộc)</span></label>
                <div class="m-date-field">
                    <input type="text" inputmode="numeric" maxlength="10" class="m-field__input"
                        placeholder="dd/mm/yyyy" x-model="newCustomer.baby_birthdate"
                        x-on:input="newCustomer.baby_birthdate = maskBabyBirthdateInput($event.target.value)">
                    <button type="button" class="m-date-field__pick" x-on:click="openBabyBirthdatePicker()"
                        aria-label="Chọn ngày">
                        <?php echo tgs_mv2_icon('chevdown'); ?>
                    </button>
                    <input type="date" x-ref="babyBirthdatePicker" :max="new Date().toISOString().split('T')[0]"
                        x-on:change="onBabyBirthdatePickerChange($event)" class="m-date-field__native" tabindex="-1">
                </div>
                <div class="m-field__error" x-show="babyBirthdateError" x-cloak x-text="babyBirthdateError"></div>
            </div>

            <div class="m-existing-customer" x-show="existingCustomerMatch && !isEditingCustomer" x-cloak>
                <div>
                    <strong>Số điện thoại này đã có hồ sơ</strong>
                    <span
                        x-text="(existingCustomerMatch?.name || 'Khách hàng') + ' · ' + (existingCustomerMatch?.phone || '')"></span>
                </div>
                <div class="m-existing-customer__actions">
                    <button type="button" class="m-btn m-btn--outline"
                        x-on:click="selectExistingCustomerMatch()">Chọn</button>
                    <button type="button" class="m-btn m-btn--outline"
                        x-on:click="editExistingCustomerMatch()">Sửa</button>
                </div>
            </div>

            <details class="m-sheet__details">
                <summary>Thông tin thêm</summary>
                <div class="m-field"><label class="m-field__label">Địa chỉ</label><input type="text"
                        class="m-field__input" x-model="newCustomer.address"></div>
                <div class="m-field"><label class="m-field__label">Email</label><input type="email"
                        class="m-field__input" x-model="newCustomer.email"></div>
                <div class="m-field"><label class="m-field__label">Mã số thuế</label><input type="text"
                        class="m-field__input" x-model="newCustomer.tax_code"></div>
                <div class="m-field"><label class="m-field__label">Ghi chú</label><textarea class="m-field__input"
                        x-model="newCustomer.note"></textarea></div>
            </details>
        </div>

        <footer class="m-sheet__foot m-btn-row">
            <button type="button" class="m-btn m-btn--outline" x-on:click="closeCustomerModal()"
                x-text="isEditingCustomer ? 'Đóng' : 'Khách lẻ'"></button>
            <button type="button" class="m-btn m-btn--primary" x-on:click="saveCustomer()"
                :disabled="customerPhoneError || isValidatingPhone || (!!existingCustomerMatch && !isEditingCustomer) || !newCustomer.phone || !newCustomer.name"
                x-text="isEditingCustomer ? 'Lưu cập nhật' : 'Lưu và chọn'"></button>
        </footer>
    </section>
</div>