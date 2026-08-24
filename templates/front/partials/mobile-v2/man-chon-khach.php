<?php
/**
 * MÀN 1d — CHỌN KHÁCH HÀNG.
 *
 * Gõ tên hoặc SĐT → chọn → về giỏ ngay. Không có nút "xác nhận" thứ hai: chọn
 * một người trong danh sách đã là hành động dứt khoát rồi, thêm một nút nữa
 * chỉ là thêm một lần bấm cho mỗi đơn.
 *
 * Dùng lại nguyên bộ của màn PC: searchCustomer(), customerResults,
 * selectCustomer(), selectGuestCustomer(), openCustomerModalFromSearch().
 * Hộp tạo khách mới là hộp thoại có sẵn ở gốc trang — không dựng bản thứ hai,
 * vì bản thứ hai sẽ thiếu mất mấy ràng buộc mà bản kia đã có.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>
<?php
tgs_mv2_head('Chọn khách hàng', [
    'act'    => '+ Tạo mới',
    'act_do' => 'openCustomerModalFromSearch()',
]);
?>

<div class="m-body">

    <div class="m-search">
        <?php echo tgs_mv2_icon('search', 'm-search__icon'); ?>
        <input type="text" class="m-search__input" placeholder="Tên hoặc số điện thoại"
            x-model="customerSearch" x-ref="customerSearchInput"
            autocomplete="off" inputmode="text"
            x-on:input.debounce.300ms="searchCustomer()"
            x-on:keydown.enter.prevent="handleCustomerSearchEnter()">
        <div x-show="isSearchingCustomer" x-cloak class="m-fresh__spin"
            style="color:var(--m-primary)"></div>
        <button type="button" class="m-search__clear"
            x-show="customerSearch.length > 0 && !isSearchingCustomer" x-cloak
            x-on:click="clearCustomerSearch()" title="Xóa tìm kiếm">&times;</button>
    </div>

    <div style="height:14px"></div>

    <div class="m-label" style="margin:0 2px 7px"
        x-text="customerSearch.length >= 2 ? 'Kết quả' : 'Gần đây'"></div>

    <div class="m-card" style="overflow:hidden;padding:0">

        <?php
        /*
         * KHÁCH LẺ luôn đứng đầu danh sách.
         *
         * Đó là lựa chọn hay dùng nhất trong ngày, và nó cũng là cách "bỏ chọn
         * khách" — không có dòng này thì chọn nhầm một người rồi không biết
         * đường quay về bán không lưu thông tin.
         */
        ?>
        <div class="m-cust" :class="isGuestCustomer(selectedCustomer) ? 'is-picked' : ''"
            x-on:click="mobilePickGuest()">
            <span class="m-cust__ava">K</span>
            <span class="m-cust__body">
                <span class="m-cust__name">Khách lẻ</span>
                <span class="m-cust__meta">Không lưu thông tin</span>
            </span>
            <span class="m-cust__pick"><?php echo tgs_mv2_icon('check'); ?></span>
        </div>

        <template x-for="customer in customerResults" :key="customer.id">
            <div class="m-cust"
                :class="(!isGuestCustomer(selectedCustomer) && selectedCustomer?.id === customer.id) ? 'is-picked' : ''"
                x-on:click="mobilePickCustomer(customer)">
                <span class="m-cust__ava" x-text="mobileInitials(customer.name)"></span>
                <span class="m-cust__body">
                    <span class="m-cust__name" x-text="customer.name || 'Khách hàng'"></span>
                    <span class="m-cust__meta" x-text="mobileCustomerMeta(customer)"></span>
                </span>
                <span class="m-cust__pick"><?php echo tgs_mv2_icon('check'); ?></span>
            </div>
        </template>
    </div>

    <div class="m-empty" x-show="!isSearchingCustomer && customerResults.length === 0 && customerSearch.length >= 2"
        x-cloak>
        <div class="m-empty__art"><?php echo tgs_mv2_icon('user'); ?></div>
        <div class="m-empty__title">Chưa có khách này</div>
        <div class="m-empty__desc">Tạo hồ sơ mới, hoặc bán cho khách lẻ.</div>
        <button type="button" class="m-btn m-btn--primary" x-on:click="openCustomerModalFromSearch()">
            + Tạo khách mới
        </button>
    </div>

    <div class="m-muted" style="margin-top:14px;text-align:center"
        x-show="customerSearch.length > 0 && customerSearch.length < 2" x-cloak>
        Gõ thêm ít nhất 2 ký tự để tìm.
    </div>

</div>

<?php
/*
 * ĐÁY MÀN CHỈ CÓ "XONG".
 *
 * Chọn khách đã tự về giỏ rồi, nên nút này chỉ dùng cho trường hợp mở màn ra
 * xem mà không đổi gì. Đặt nút "Chọn khách" ở đây thì thành hai đường làm cùng
 * một việc, và người dùng sẽ thắc mắc bấm cái nào mới ăn.
 */
?>
<div class="m-foot">
    <button type="button" class="m-btn m-btn--outline" x-on:click="mobileBack()">
        Xong
    </button>
</div>
