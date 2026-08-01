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

    <div class="r-center r-small" x-show="hasDisplayValue(storePhone) || hasDisplayValue(storeWebsite)">
        <span x-show="hasDisplayValue(storePhone)" x-text="storePhone"></span>
        <span x-show="hasDisplayValue(storePhone) && hasDisplayValue(storeWebsite)"> - </span>
        <span x-show="hasDisplayValue(storeWebsite)" x-text="storeWebsite"></span>
    </div>

    <div class="r-center r-small" x-show="hasDisplayValue(storeAddress)" x-text="storeAddress"></div>

    <div class="r-center r-small" x-show="hasDisplayValue(storeHours)">
        Giờ mở cửa: <span x-text="storeHours"></span>
    </div>

    <div class="r-title">PHIẾU BÁN HÀNG / INVOICE</div>
    <div class="r-center r-small r-mb">
        Số: <span x-text="receiptNo"></span> - Ngày: <span x-text="receiptDate"></span>
    </div>

    <div class="r-meta">
        <div class="r-row" x-show="hasDisplayValue(cashierName)">
            <span>NVBH: <span x-text="cashierName"></span></span>
        </div>
        <div class="r-row" x-show="getCustomerName() || getCustomerPhone()">
            <span>KH: <span x-text="getCustomerName() || 'Khách lẻ'"></span></span>
            <span x-show="getCustomerPhone()">SĐT: <span x-text="getMaskedCustomerPhone()"></span></span>
        </div>
    </div>

    <table class="r-table">
        <thead>
            <tr>
                <th class="r-col-name">Tên/ Mã hàng</th>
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

    <!-- Quà tặng kèm. Trước đây khối này bị chặn cứng bằng "false &&" nên bill
         in lúc bán không hiện quà, trong khi bill in lại ở trang Đơn hàng vẫn
         hiện -> cùng một đơn ra hai kiểu bill. Đã mở lại cho khớp. -->
    <template x-if="getReceiptGiftProducts() && getReceiptGiftProducts().length > 0">
        <div class="r-box">
            <div class="r-box-title">Quà tặng kèm:</div>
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

    <div class="r-box">
        <div class="r-row">
            <span>Số lượng mặt hàng:</span>
            <span x-text="formatNumber(getReceiptTotalItemCount())"></span>
        </div>
        <!-- Tiền hàng GỐC (trước giảm giá), rồi trừ tổng giảm giá ra tiền phải
             thu. Cột CK từng dòng cộng lại nằm trong con số "Tổng giảm giá"
             này, nên không có khoản nào bị trừ hai lần. -->
        <div class="r-row">
            <span>Tổng tiền hàng:</span>
            <span x-text="formatNumber(getReceiptGrossTotal())"></span>
        </div>
        <div class="r-row" x-show="getReceiptDiscountShown() > 0">
            <span>Tổng giảm giá:</span>
            <span>-<span x-text="formatNumber(getReceiptDiscountShown())"></span></span>
        </div>
        <div class="r-row" x-show="getReceiptVatBreakdown().amount > 0">
            <span>Trong đó thuế GTGT<span x-text="getReceiptVatBreakdown().label"></span>:</span>
            <span x-text="formatNumber(getReceiptVatBreakdown().amount)"></span>
        </div>

        <div class="r-sep"></div>

        <div class="r-row r-grand">
            <span>TỔNG THANH TOÁN:</span>
            <span x-text="formatNumber(getReceiptTotalWithTax())"></span>
        </div>

        <template x-for="line in getReceiptPaymentLines()" :key="line.label">
            <div class="r-row">
                <span x-text="line.label + ':'"></span>
                <span x-text="formatNumber(line.amount)"></span>
            </div>
        </template>

        <!-- Chỉ đơn tiền mặt mới có "khách đưa" và "thối lại". -->
        <template x-if="isReceiptCashPayment()">
            <div>
                <div class="r-row">
                    <span>Khách thanh toán:</span>
                    <span x-text="formatNumber(getReceiptCustomerPaidAmount())"></span>
                </div>
                <div class="r-row">
                    <span>Tiền trả lại khách:</span>
                    <span x-text="formatNumber(getReceiptChangeAmount())"></span>
                </div>
            </div>
        </template>

        <div class="r-row" x-show="getReceiptRemainingAmount() > 0">
            <span>Chưa thanh toán:</span>
            <span x-text="formatNumber(getReceiptRemainingAmount())"></span>
        </div>

        <template x-if="getReceiptPointsUsed() > 0">
            <div class="r-note">
                <div class="r-row">
                    <span>Điểm đã dùng:</span>
                    <span>-<span x-text="formatNumber(getReceiptPointsUsed())"></span> điểm</span>
                </div>
            </div>
        </template>
    </div>

    <!-- Các khối điểm thưởng đang tạm ẩn. Công tắc nằm ở showLoyaltySections
         trong assets/js/pos-receipt-template.js — đổi một chỗ đó là cả bill in
         lúc bán lẫn bill in lại đều hiện/ẩn theo. -->
    <template
        x-if="window.TGSReceiptTemplate?.showLoyaltySections && getReceiptSelectedRewards() && getReceiptSelectedRewards().length > 0">
        <div class="r-box">
            <div class="r-box-title">Quà/Voucher đã đổi điểm:</div>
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
        <div class="r-box">
            <div class="r-box-title">Voucher đã phát:</div>
            <template x-for="voucher in getReceiptIssuedVouchers()" :key="voucher.code">
                <div class="r-row">
                    <span x-text="voucher.reward_name || 'Voucher đổi điểm'"></span>
                    <span class="r-bold" x-text="voucher.code"></span>
                </div>
            </template>
        </div>
    </template>

    <div class="r-center r-small r-mt">GIÁ TRÊN ĐÃ BAO GỒM THUẾ GTGT</div>
    <div class="r-center r-small r-tight">
        VUI LÒNG GIỮ LẠI PHIẾU ĐỂ CÓ THỂ ĐỔI, TRẢ HÀNG TRONG THỜI HẠN QUY ĐỊNH ĐƯỢC NIÊM YẾT TẠI QUẦY DỊCH VỤ KHÁCH HÀNG
    </div>

    <div class="r-dash"></div>

    <div class="r-center r-thanks">Cảm ơn Quý Khách!</div>
</div>
