<?php

/**
 * POS Receipt Template - Reusable receipt layout
 * Used by: pos-layout-tailwind.php (Receipt Modal) and pos-orders.php (Order Detail)
 * 
 * This template uses Alpine.js bindings for dynamic data
 */
if (!defined('ABSPATH'))
    exit;
?>

<!--
  Compliance toggle (KHÔNG nằm trong #receipt-content nên KHÔNG được in).
  Chỉ hiện khi đơn có SP < 24 tháng và có khuyến mãi.
  Cho phép nhân viên chủ động bật bản nội bộ để xem chi tiết CTKM/quà tặng.
-->
<template x-if="shouldUseReceiptComplianceMode()">
    <div class="sticky top-0 z-20 px-4 py-2 border-b-2 shadow-sm"
         :class="showInternalReceipt
            ? 'bg-red-600 border-red-700'
            : 'bg-emerald-600 border-emerald-700'">
        <label class="flex items-center gap-2 cursor-pointer">
            <input type="checkbox" x-model="showInternalReceipt"
                class="h-5 w-5 cursor-pointer accent-white" />
            <span class="text-sm font-bold uppercase tracking-wide"
                  x-text="showInternalReceipt
                    ? 'Tích để ẩn chi tiết khuyến mãi/quà tặng'
                    : 'Tích để hiển thị chi tiết khuyến mãi/quà tặng'">
            </span>
        </label>
    </div>
</template>

<div id="receipt-content" class="p-6 text-sm">

    <!-- Cảnh báo bản nội bộ — IN ra cùng bill khi nhân viên đã chọn xem bản đầy đủ -->
    <template x-if="showInternalReceipt && shouldUseReceiptComplianceMode()">
        <div class="mb-3 px-2 py-1.5 border border-red-500 bg-red-50 text-red-700 text-xs font-bold flex items-center gap-1.5 rounded">
            <!-- Icon cảnh báo nhỏ -->
            <!-- <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"
                class="w-4 h-4 shrink-0" aria-hidden="true">
                <path fill-rule="evenodd"
                    d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 6a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 6zm0 8a1 1 0 100-2 1 1 0 000 2z"
                    clip-rule="evenodd" />
            </svg> -->
            <span>Hiển thị chi tiết khuyến mãi/quà tặng.</span>
        </div>
    </template>

    <!-- 1. Logo -->
    <div class="text-center mb-2">
        <img :src="storeLogo || '<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/logo.webp'); ?>'" alt="Logo"
            class="mx-auto h-12 mb-2" onerror="this.style.display='none'" style="object-fit: contain" />
    </div>

    <!-- 2. Store Name -->
    <div class="text-center">
        <h2 class="text-xl font-bold uppercase mb-0" x-text="storeName"></h2>
    </div>

    <!-- 3. Phone & Website -->
    <div class="text-center text-xs mb-1" x-show="hasDisplayValue(storePhone) || hasDisplayValue(storeWebsite)">
        <p class="mb-1">
            <span x-show="hasDisplayValue(storePhone)" x-text="storePhone"></span>
            <span x-show="hasDisplayValue(storePhone) && hasDisplayValue(storeWebsite)"> - </span>
            <span x-show="hasDisplayValue(storeWebsite)" x-text="storeWebsite"></span>
        </p>
    </div>

    <!-- 4. Opening Hours -->
    <div class="text-center text-xs mb-3" x-show="hasDisplayValue(storeHours)">
        <p>Giờ mở cửa: <span x-text="storeHours"></span></p>
    </div>

    <hr class="border-dashed border-gray-400 my-2">

    <!-- Customer Information -->
    <div x-show="getCustomerName() || getCustomerPhone() || getCustomerCode()" class="text-xs mb-2">
        <div x-show="getCustomerName()" class="flex justify-start gap-2">
            <span class="font-bold">Khách hàng:</span>
            <span x-text="getCustomerName()"></span>
        </div>
        <div x-show="getCustomerPhone()" class="flex justify-start gap-2">
            <span class="font-bold">SĐT:</span>
            <span x-text="getMaskedCustomerPhone()"></span>
        </div>
        <div x-show="getCustomerCode()" class="flex justify-start gap-2">
            <span class="font-bold">Mã KH:</span>
            <span x-text="getCustomerCode()"></span>
        </div>
    </div>

    <hr x-show="getCustomerName() || getCustomerPhone() || getCustomerCode()"
        class="border-dashed border-gray-400 my-2">

    <!-- 5. Product List Header -->
    <div class="text-xs mb-1">
        <div class="flex ">
            <span class="w-1/3">Sản phẩm</span>
        </div>
        <div class="flex justify-between">
            <span class="w-1/3">Mã hàng</span>
            <span class="w-1/3 text-right">VAT</span>
        </div>
        <div class="flex ">
            <span class="w-1/3">Số lượng</span>
            <span class="w-1/3 text-center">Đơn giá</span>
            <span class="w-1/3 text-right">Thành tiền</span>
        </div>
    </div>

    <hr class="border-double border-gray-600 my-1">

    <!-- Products -->
    <div class="space-y-2 mb-2">
        <template x-for="item in getDisplayReceiptItems()" :key="item.displayKey || item.cartKey || ((item.productId || item.product_id || 'item') + '_' + (item.barcodeMain || item.barcode_main || ''))">
            <div class="text-xs">
                <!-- Row 1: Product Name -->
                <div class="font-medium uppercase" x-text="item.name"></div>

                <!-- Row 2: Barcode + VAT -->
                <div class="flex justify-between text-gray-600">
                    <span x-text="item.barcodeMain || '—'"></span>
                    <span x-show="item.tax > 0">VAT <span x-text="item.tax"></span>%</span>
                    <span x-show="!item.tax || item.tax == 0"></span>
                </div>

                <!-- Row 3: Qty, Unit Price (before tax), Total (after tax) -->
                <div class="flex">
                    <span class="w-1/3" x-text="'×' + item.qty"></span>
                    <span class="w-1/3 text-center" x-text="formatNumber(item.priceBeforeTax || item.price)"></span>
                    <span class="w-1/3 text-right font-medium" x-text="formatNumber(item.qty * item.price)"></span>
                </div>
                <!-- Lot Details for Tracking Products -->
                <template x-if="item.isTracking && item.lotDetails && item.lotDetails.length > 0">
                    <div class="mt-1 pl-2 border-l border-gray-300">
                        <template x-for="(lot, idx) in item.lotDetails" :key="lot.barcode + '_' + idx">
                            <div class="text-xs text-gray-500">
                                <span x-text="lot.barcode"></span>
                                <span x-show="lot.lot_code && lot.lot_code !== lot.barcode" class="ml-1">- Lô: <span x-text="lot.lot_code"></span></span>
                                <span x-show="hasDisplayValue(lot.exp_date)" class="ml-1">- HSD: <span
                                        x-text="lot.exp_date"></span></span>
                            </div>
                        </template>
                    </div>
                </template>
                <!-- Fallback: show lotBarcodes if lotDetails not available -->
                <template
                    x-if="item.isTracking && (!item.lotDetails || item.lotDetails.length === 0) && item.lotBarcodes && item.lotBarcodes.length > 0">
                    <div class="mt-1 pl-2 border-l border-gray-300">
                        <template x-for="(code, idx) in item.lotBarcodes" :key="code + '_' + idx">
                            <div class="text-xs text-gray-500" x-text="code"></div>
                        </template>
                    </div>
                </template>
            </div>
        </template>
    </div>

    <hr class="border-dashed border-gray-400 my-2">

    <!-- Gift Products -->
    <template x-if="getReceiptGiftProducts() && getReceiptGiftProducts().length > 0">
        <div class="text-xs mb-2">
            <div class="font-bold mb-1">Quà tặng kèm:</div>
            <template x-for="gift in getReceiptGiftProducts()" :key="gift.productId + '_' + gift.promoId">
                <div>
                    <div class="flex justify-between">
                        <span x-text="gift.productName + ' ×' + gift.quantity"></span>
                        <span class="">Tặng</span>
                    </div>
                    <!-- Lot Details for Tracking Gift Products -->
                    <template x-if="gift.isTracking && gift.lotDetails && gift.lotDetails.length > 0">
                        <div class="mt-1 pl-2 border-l border-purple-300">
                            <template x-for="(lot, idx) in gift.lotDetails"
                                :key="(lot.barcode || lot.lot_code || idx) + '_gift_' + idx">
                                <div class="text-xs text-gray-500">
                                    <span x-text="lot.barcode || lot.lot_code"></span>
                                    <span x-show="lot.lot_code && lot.barcode && lot.lot_code !== lot.barcode" class="ml-1">- Lô: <span x-text="lot.lot_code"></span></span>
                                    <span x-show="hasDisplayValue(lot.exp_date)" class="ml-1">- HSD: <span
                                            x-text="lot.exp_date"></span></span>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>
            </template>
        </div>
    </template>

    <hr class="border-dashed border-gray-400 my-2">

    <!-- 6. Total Items Count -->
    <div class="flex justify-between text-xs mb-1">
        <span class="font-bold">Số lượng mặt hàng:</span>
        <span class="font-bold" x-text="getReceiptTotalItemCount()"></span>
    </div>

    <!-- Subtotal before discount -->
    <div x-show="getReceiptDiscount() > 0" class="flex justify-between text-xs mb-1">
        <span class="font-bold">Tạm tính:</span>
        <span class="font-bold" x-text="formatNumber(getReceiptTotalPrice())"></span>
    </div>

    <hr x-show="getReceiptDiscount() > 0" class="border-dashed border-gray-400 my-2">

    <!-- Applied Promotions -->
    <template
        x-if="getReceiptPromotions() && getReceiptPromotions().filter(p => p.type !== 'loyalty_points').length > 0">
        <div class="text-xs mb-2">
            <div class="font-bold mb-1">Khuyến mãi đã áp dụng:</div>
            <template
                x-for="promo in getReceiptPromotions().filter(p => p.type !== 'loyalty_points')"
                :key="promo.id">
                <div class="flex justify-between">
                    <span x-text="promo.name"></span>
                    <span x-show="(promo.calculated_result?.discount_amount || promo.discount_amount || 0) > 0" class="font-medium">-<span
                            x-text="formatNumber(promo.calculated_result?.discount_amount || promo.discount_amount || 0)"></span></span>
                    <span x-show="!((promo.calculated_result?.discount_amount || promo.discount_amount || 0) > 0)">Đã áp dụng</span>
                </div>
            </template>
        </div>
    </template>

    <!-- Discount Summary -->
    <div x-show="getReceiptDiscount() > 0" class="flex justify-between text-xs mb-1">
        <span class="font-bold">Tổng giảm giá:</span>
        <span class="font-bold">-<span x-text="formatNumber(getReceiptDiscount())"></span></span>
    </div>

    <!-- 7. Payment Method -->
    <div class="text-xs mb-1">
        <div class="font-bold">Phương thức thanh toán:</div>
        <template x-for="line in getReceiptPaymentLines()" :key="line.label">
            <div class="flex justify-between">
                <span x-text="line.label"></span>
                <span x-text="formatNumber(line.amount)"></span>
            </div>
        </template>
    </div>

    <!-- Points Used (Điểm đã dùng đổi quà) -->
    <template x-if="getReceiptPointsUsed() > 0">
        <div class="text-xs mb-2 p-2 border border-dashed border-orange-400 bg-orange-50 rounded">
            <div class="flex justify-between items-center">
                <span class="font-bold text-orange-700">Điểm đã dùng:</span>
                <span class="font-bold text-orange-600">-<span x-text="formatNumber(getReceiptPointsUsed())"></span>
                    điểm</span>
            </div>
        </div>
    </template>

    <template x-if="getReceiptSelectedRewards() && getReceiptSelectedRewards().length > 0">
        <div class="text-xs mb-2">
            <div class="font-bold mb-1">Quà/Voucher đã đổi điểm:</div>
            <template x-for="reward in getReceiptSelectedRewards()" :key="reward.index || reward.reward_code">
                <div class="flex justify-between gap-2">
                    <span>
                        <span x-text="reward.product_name || reward.name || 'Quà đổi điểm'"></span>
                        <span x-show="reward.reward_type === 'voucher'">(Voucher)</span>
                    </span>
                    <span><span x-text="formatNumber(reward.points || 0)"></span> điểm</span>
                </div>
            </template>
        </div>
    </template>

    <template x-if="getReceiptIssuedVouchers() && getReceiptIssuedVouchers().length > 0">
        <div class="text-xs mb-2 p-2 border border-dashed border-cyan-400 bg-cyan-50 rounded">
            <div class="font-bold text-cyan-700 mb-1">Voucher đã phát:</div>
            <template x-for="voucher in getReceiptIssuedVouchers()" :key="voucher.code">
                <div class="flex justify-between gap-2">
                    <span x-text="voucher.reward_name || 'Voucher đổi điểm'"></span>
                    <span class="font-bold" x-text="voucher.code"></span>
                </div>
            </template>
        </div>
    </template>

    <hr class="border-dashed border-gray-400 my-2">

    <!-- 8. Total -->
    <div class="flex justify-between text-sm font-bold mb-1">
        <span>Tổng thanh toán:</span>
        <span x-text="formatNumber(getReceiptTotalWithTax())"></span>
    </div>

    <!-- Change (if cash payment) -->
    <div x-show="paymentMethod === 'cash'" class="flex justify-between text-xs mb-1">
        <span>Tiền thối lại:</span>
        <span x-text="formatNumber(getReceiptChange() > 0 ? getReceiptChange() : 0)"></span>
    </div>

    <!-- Loyalty Points Earned -->
    <template x-if="getReceiptLoyaltyPoints() > 0">
        <div class="text-xs mb-2 p-2 border border-dashed border-yellow-400 bg-yellow-50 rounded">
            <div class="flex justify-between items-center">
                <span class="font-bold text-yellow-700">Điểm tích lũy:</span>
                <span class="font-bold text-yellow-600">+<span x-text="formatNumber(getReceiptLoyaltyPoints())"></span>
                    điểm</span>
            </div>
        </div>
    </template>

    <template x-if="getReceiptLoyaltyPointsAfter() > 0">
        <div class="text-xs mb-2 p-2 border border-dashed border-emerald-400 bg-emerald-50 rounded">
            <div class="flex justify-between items-center">
                <span class="font-bold text-emerald-700">Điểm còn lại sau đơn:</span>
                <span class="font-bold text-emerald-600"><span x-text="formatNumber(getReceiptLoyaltyPointsAfter())"></span>
                    điểm</span>
            </div>
        </div>
    </template>

    <hr class="border-dashed border-gray-400 my-2">

    <!-- 9. VAT Note -->
    <div class="text-xs text-center font-bold mb-2 font-mono">
        GIÁ TRÊN ĐÃ BAO GỒM THUẾ GTGT
    </div>

    <hr class="border-dashed border-gray-400 my-2">

    <!-- 10. Cashier Name -->
    <div class="text-xs mb-1">
        <span class="font-bold">Thu ngân:</span> <span x-text="cashierName"></span>
    </div>

    <!-- 11. Receipt No + DateTime -->
    <div class="text-xs mb-2">
        <span class="font-bold">Số HĐ:</span> <span x-text="receiptNo"></span>
        <span class="ml-4" style="float: right;" x-text="receiptDate"></span>
    </div>

    <hr class="border-dashed border-gray-400 my-2">

    <!-- 12. Return Policy -->
    <div class="text-xs text-center mb-3 leading-tight font-mono">
        VUI LÒNG GIỮ LẠI PHIẾU ĐỂ CÓ THỂ ĐỔI, TRẢ HÀNG TRONG THỜI HẠN QUY ĐỊNH ĐƯỢC NIÊM YẾT TẠI QUẦY DỊCH
        VỤ KHÁCH HÀNG
    </div>

    <hr class="border-dashed border-gray-400 my-2">

    <!-- 13. Thank You -->
    <div class="text-center text-sm font-bold font-mono">
        Cảm ơn Quý Khách!
    </div>

    <!-- 14. QR Code -->
    <!-- <div class="text-center mb-3" x-show="receiptNo">
        <img :src="'https://api.qrserver.com/v1/create-qr-code/?size=100x100&data=' + encodeURIComponent(receiptNo)"
            alt="QR Code" class="mx-auto w-20 h-20" />
        <p class="text-xs text-gray-500 mt-1">Quét mã để tra cứu</p>
    </div> -->
</div>