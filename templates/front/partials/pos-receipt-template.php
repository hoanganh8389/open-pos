<?php

/**
 * POS Receipt Template - Reusable receipt layout
 * Used by: pos-layout-tailwind.php (Receipt Modal) and pos-orders.php (Order Detail)
 *
 * This template uses Alpine.js bindings for dynamic data
 *
 * LƯU Ý KHI SỬA: bố cục ở đây phải khớp với window.TGSReceiptTemplate.generate()
 * trong assets/js/pos-receipt-template.js — đó là bill in lại từ trang Đơn hàng.
 * Sửa một bên mà quên bên kia thì hai đường in ra hai kiểu khác nhau.
 *
 * Toàn bộ định dạng nằm ở getSkinStyles() của module đó (các class r-*), dùng
 * chung cho cả xem trên màn hình lẫn in ra giấy nên không được đặt class lạ.
 */
if (!defined('ABSPATH')) {
    exit;
}
?>

<div id="receipt-content">
    <!-- receipt-logo: hiện trên màn hình, ẩn khi in. Máy in nhiệt chỉ có chấm
         đen/trắng nên ảnh logo ra một mảng xám nhòe, không đọc được. -->
    <div class="receipt-logo">
        <img :src="storeLogo || '<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/logo.webp'); ?>'" alt="Logo"
            onerror="this.style.display='none'" />
    </div>

    <div class="r-store" x-text="storeName"></div>

    <!-- Liên hệ riêng của shop, lấy từ Cài đặt POS. Shop chưa cấu hình thì lùi
         về số tổng đài chung (defaultHotline trong pos-receipt-template.js). -->
    <div class="r-store-line">
        <span
            x-text="hasDisplayValue(storePhone) ? storePhone : (window.TGSReceiptTemplate?.defaultHotline || '')"></span>
        |
        <span
            x-text="hasDisplayValue(storeWebsite) ? storeWebsite : (window.TGSReceiptTemplate?.defaultWebsite || '')"></span>
    </div>

    <div class="r-store-line" x-show="hasDisplayValue(storeAddress)" x-text="storeAddress"></div>

    <div class="r-store-line" x-show="hasDisplayValue(storeHours)">
        Giờ mở cửa: <span x-text="storeHours"></span>
    </div>

    <div class="r-title">PHIẾU BÁN HÀNG / INVOICE</div>

    <!-- Thông tin đơn: nhãn trái, dấu hai chấm thẳng hàng, giá trị căn trái -->
    <div class="r-meta">
        <span class="r-meta-label">Số hóa đơn</span>
        <span class="r-meta-value" x-text="receiptNo"></span>
    </div>
    <div class="r-meta">
        <span class="r-meta-label">Ngày giờ</span>
        <span class="r-meta-value" x-text="receiptDate"></span>
    </div>
    <div class="r-meta" x-show="hasDisplayValue(cashierName)">
        <span class="r-meta-label">NV bán hàng</span>
        <span class="r-meta-value" x-text="cashierName"></span>
    </div>
    <div class="r-meta" x-show="getCustomerName() || getCustomerPhone()">
        <span class="r-meta-label">Khách hàng</span>
        <span class="r-meta-value" x-text="getCustomerName() || 'Khách lẻ'"></span>
    </div>
    <div class="r-meta" x-show="getCustomerPhone()">
        <span class="r-meta-label">Số điện thoại</span>
        <span class="r-meta-value" x-text="getMaskedCustomerPhone()"></span>
    </div>

    <div class="r-div"></div>

    <!-- Bill trên 8 mặt hàng thì bật kiểu "dài" (r-items--long): có vạch ngăn
         mảnh giữa các dòng và khoảng cách dọc siết lại cho đỡ tốn giấy.
         Từ 8 mặt hàng trở xuống giữ nguyên giao diện hiện tại. -->
    <table class="r-items" :class="getDisplayReceiptItems().length > 8 ? 'r-items--long' : ''">
        <thead>
            <tr>
                <th class="r-col-name">Tên hàng</th>
                <th class="r-col-qty">SL</th>
                <th class="r-col-price">Đơn giá</th>
                <th class="r-col-ck">CK</th>
                <th class="r-col-total">Thành tiền</th>
            </tr>
        </thead>
        <tbody>
            <template
                x-for="item in getDisplayReceiptItems()"
                :key="item.displayKey || item.cartKey || ((item.productId || item.product_id || 'item') + '_' + (item.barcodeMain || item.barcode_main || ''))">
                <tr>
                    <td class="r-col-name">
                        <div class="r-name" x-text="item.name"></div>
                        <div class="r-sub" x-text="getReceiptItemSubline(item)"></div>

                        <template x-if="item.isTracking && item.lotDetails && item.lotDetails.length > 0">
                            <div>
                                <template x-for="(lot, idx) in item.lotDetails" :key="lot.barcode + '_' + idx">
                                    <div class="r-lot">
                                        <span x-text="lot.barcode"></span>
                                        <span x-show="lot.lot_code && lot.lot_code !== lot.barcode"> - Lô: <span
                                                x-text="lot.lot_code"></span></span>
                                        <span x-show="hasDisplayValue(lot.exp_date)"> - HSD: <span
                                                x-text="lot.exp_date"></span></span>
                                    </div>
                                </template>
                            </div>
                        </template>

                        <template
                            x-if="item.isTracking && (!item.lotDetails || item.lotDetails.length === 0) && item.lotBarcodes && item.lotBarcodes.length > 0">
                            <div>
                                <template x-for="(code, idx) in item.lotBarcodes" :key="code + '_' + idx">
                                    <div class="r-lot" x-text="code"></div>
                                </template>
                            </div>
                        </template>
                    </td>
                    <td class="r-col-qty" x-text="formatNumber(getReceiptDisplayQty(item))"></td>
                    <td class="r-col-price" x-text="formatNumber(getReceiptDisplayUnitPrice(item))"></td>
                    <td class="r-col-ck" x-text="formatNumber(getReceiptItemDiscountAmount(item))"></td>
                    <td class="r-col-total" x-text="formatNumber(getReceiptDisplayLineTotal(item))"></td>
                </tr>
            </template>
        </tbody>
    </table>

    <template x-if="getReceiptGiftProducts() && getReceiptGiftProducts().length > 0">
        <div class="r-block">
            <div class="r-block-title">Quà tặng kèm</div>
            <template x-for="gift in getReceiptGiftProducts()" :key="gift.productId + '_' + gift.promoId">
                <div>
                    <div class="r-row">
                        <span x-text="gift.productName + ' ×' + gift.quantity"></span>
                        <span>Tặng</span>
                    </div>

                    <template x-if="gift.isTracking && gift.lotDetails && gift.lotDetails.length > 0">
                        <div>
                            <template
                                x-for="(lot, idx) in gift.lotDetails"
                                :key="(lot.barcode || lot.lot_code || idx) + '_gift_' + idx">
                                <div class="r-lot">
                                    <span x-text="lot.barcode || lot.lot_code"></span>
                                    <span x-show="lot.lot_code && lot.barcode && lot.lot_code !== lot.barcode"> - Lô:
                                        <span x-text="lot.lot_code"></span></span>
                                    <span x-show="hasDisplayValue(lot.exp_date)"> - HSD: <span
                                            x-text="lot.exp_date"></span></span>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>
            </template>
        </div>
    </template>

    <div class="r-div"></div>

    <!-- Tổng kết. Tiền hàng GỐC rồi trừ tổng giảm giá ra tiền phải thu; cột
         Giảm từng dòng đã nằm trong con số "Tổng giảm giá" nên không khoản nào
         bị trừ hai lần. -->
    <div class="r-row">
        <span>Số lượng mặt hàng</span>
        <span x-text="formatNumber(getReceiptTotalItemCount())"></span>
    </div>
    <div class="r-row">
        <span>Tổng tiền hàng</span>
        <span x-text="formatNumber(getReceiptGrossTotal())"></span>
    </div>
    <div class="r-row" x-show="getReceiptDiscountShown() > 0">
        <span>Tổng giảm giá</span>
        <span>-<span x-text="formatNumber(getReceiptDiscountShown())"></span></span>
    </div>
    <div class="r-row" x-show="getReceiptVatBreakdown().amount > 0">
        <span>Trong đó thuế GTGT<span x-text="getReceiptVatBreakdown().label"></span></span>
        <span x-text="formatNumber(getReceiptVatBreakdown().amount)"></span>
    </div>

    <!-- Điểm nhấn duy nhất của cả tờ bill -->
    <div class="r-grand">
        <div class="r-row">
            <span>TỔNG THANH TOÁN</span>
            <span x-text="formatNumber(getReceiptTotalWithTax())"></span>
        </div>
    </div>

    <template x-for="line in getReceiptPaymentLines()" :key="line.label">
        <div class="r-row">
            <span x-text="line.label"></span>
            <span x-text="formatNumber(line.amount)"></span>
        </div>
    </template>

    <!-- Chỉ đơn tiền mặt mới có "khách đưa" và "thối lại". -->
    <template x-if="isReceiptCashPayment()">
        <div>
            <div class="r-row">
                <span>Khách thanh toán</span>
                <span x-text="formatNumber(getReceiptCustomerPaidAmount())"></span>
            </div>
            <div class="r-row">
                <span>Tiền trả lại khách</span>
                <span x-text="formatNumber(getReceiptChangeAmount())"></span>
            </div>
        </div>
    </template>

    <div class="r-row" x-show="getReceiptRemainingAmount() > 0">
        <span>Chưa thanh toán</span>
        <span x-text="formatNumber(getReceiptRemainingAmount())"></span>
    </div>

    <div class="r-row" x-show="getReceiptPointsUsed() > 0">
        <span>Điểm đã dùng</span>
        <span>-<span x-text="formatNumber(getReceiptPointsUsed())"></span> điểm</span>
    </div>

    <!-- Các khối điểm thưởng đang tạm ẩn. Công tắc nằm ở showLoyaltySections
         trong assets/js/pos-receipt-template.js — đổi một chỗ đó là cả bill in
         lúc bán lẫn bill in lại đều hiện/ẩn theo. -->
    <template
        x-if="window.TGSReceiptTemplate?.showLoyaltySections && getReceiptSelectedRewards() && getReceiptSelectedRewards().length > 0">
        <div class="r-block">
            <div class="r-block-title">Quà/Voucher đã đổi điểm</div>
            <template x-for="reward in getReceiptSelectedRewards()" :key="reward.index || reward.reward_code">
                <div class="r-row">
                    <span>
                        <span x-text="reward.product_name || reward.name || 'Quà đổi điểm'"></span>
                        <span x-show="reward.reward_type === 'voucher'">(Voucher)</span>
                    </span>
                    <span><span x-text="formatNumber(reward.points || 0)"></span> điểm</span>
                </div>
            </template>
        </div>
    </template>

    <template
        x-if="window.TGSReceiptTemplate?.showLoyaltySections && getReceiptIssuedVouchers() && getReceiptIssuedVouchers().length > 0">
        <div class="r-block">
            <div class="r-block-title">Voucher đã phát</div>
            <template x-for="voucher in getReceiptIssuedVouchers()" :key="voucher.code">
                <div class="r-row">
                    <span x-text="voucher.reward_name || 'Voucher đổi điểm'"></span>
                    <span x-text="voucher.code"></span>
                </div>
            </template>
        </div>
    </template>

    <div class="r-div"></div>

    <!-- Chân bill: câu chữ do shop cung cấp, cố định nguyên văn.
         Số hotline và địa chỉ web ở đây gõ cứng theo đúng cách shop muốn hiển
         thị, không lấy từ cấu hình. Sửa thì nhớ sửa cả generate() bên
         assets/js/pos-receipt-template.js cho khớp. -->
    <div class="r-foot">
        <div class="r-foot-group">
            <div>Giá trên đã bao gồm thuế GTGT</div>
            <div>Phiếu bán hàng có giá trị xuất hóa đơn trong ngày.</div>
        </div>

        <div class="r-foot-group">
            <div>Quý khách vui lòng không đổi / trả.</div>
            <div class="r-thanks">Cảm ơn Quý khách và Hẹn gặp lại!</div>
        </div>

        <div class="r-foot-group">
            <div>Hotline: <span x-text="window.TGSReceiptTemplate?.defaultHotline"></span></div>
            <div>Đặt hàng trực tuyến: <span x-text="window.TGSReceiptTemplate?.defaultWebsite"></span></div>
        </div>
    </div>
</div>
