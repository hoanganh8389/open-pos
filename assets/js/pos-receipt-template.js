/**
 * POS Receipt HTML Generator
 * Shared receipt template for pos-layout-tailwind.php and pos-orders.php
 * 
 * Usage: 
 *   const html = window.TGSReceiptTemplate.generate(orderData, storeConfig);
 */

window.TGSReceiptTemplate = {
    /**
     * Format number to Vietnamese locale
     */
    formatNumber: function(num) {
        return Number(num || 0).toLocaleString('vi-VN');
    },

    /**
     * Generate receipt HTML
     * @param {Object} order - Order data
     * @param {Object} store - Store configuration
     * @returns {string} HTML string
     */
    generate: function(order, store) {
        const {
            code = '',
            created_at = '',
            customer_name = 'Khách lẻ',
            customer_phone = '',
            items = [],
            total = 0,
            payment_method = 'cash',
            cashier_name = '',
            change_amount = 0
        } = order;

        const {
            name: storeName = '',
            phone: storePhone = '',
            website: storeWebsite = '',
            hours: storeHours = '',
            logo: storeLogo = ''
        } = store || {};

        // Generate items HTML
        let itemsHtml = '';
        let totalQty = 0;
        let totalAmount = 0; // Tổng tiền (price đã bao gồm VAT)
        
        items.forEach(item => {
            const qty = item.qty || 0;
            const price = item.price || 0; // Giá sau thuế
            const priceBeforeTax = item.price_before_tax || item.priceBeforeTax || price; // Giá trước thuế
            const tax = item.tax || 0;
            const itemTotal = qty * price; // Thành tiền = qty × price (đã bao gồm thuế)
            totalQty += qty;
            totalAmount += itemTotal;

            // Lot details
            let lotDetailsHtml = '';
            if (item.lot_details && item.lot_details.length > 0) {
                item.lot_details.forEach(lot => {
                    lotDetailsHtml += `<div class="text-xs text-gray-500 font-mono">${lot.barcode || ''}${lot.exp_date ? ' - HSD: ' + lot.exp_date : ''}</div>`;
                });
            } else if (item.lot_barcodes && item.lot_barcodes.length > 0) {
                item.lot_barcodes.forEach(code => {
                    lotDetailsHtml += `<div class="text-xs text-gray-500 font-mono">${code}</div>`;
                });
            }

            itemsHtml += `
                <div class="text-xs">
                    <div class="font-medium uppercase">${item.name || ''}</div>
                    <div class="flex justify-between text-gray-600">
                        <span>${item.barcode_main || item.barcodeMain || '—'}</span>
                        ${tax > 0 ? `<span>VAT ${tax}%</span>` : '<span></span>'}
                    </div>
                    <div class="flex">
                        <span class="w-1/3">${qty}</span>
                        <span class="w-1/3 text-center">${this.formatNumber(priceBeforeTax)}</span>
                        <span class="w-1/3 text-right font-medium">${this.formatNumber(itemTotal)}</span>
                    </div>
                    ${lotDetailsHtml ? `<div class="mt-1 pl-2 border-l border-gray-300">${lotDetailsHtml}</div>` : ''}
                </div>
            `;
        });

        // Dùng totalAmount được tính từ items (đã bao gồm thuế)
        const finalTotal = totalAmount > 0 ? totalAmount : total;

        // Payment method text
        const paymentMethodText = {
            'cash': 'Tiền mặt',
            'transfer': 'Chuyển khoản',
            'qr': 'QR Code'
        }[payment_method] || 'Tiền mặt';

        return `
            <div class="p-4 text-sm font-mono">
                <!-- 1. Logo -->
                ${storeLogo ? `
                <div class="text-center mb-2">
                    <img src="${storeLogo}" alt="Logo" class="mx-auto h-12 mb-2" onerror="this.style.display='none'" />
                </div>
                ` : ''}

                <!-- 2. Store Name -->
                ${storeName ? `
                <div class="text-center">
                    <h2 class="text-xl font-bold uppercase mb-0">${storeName}</h2>
                </div>
                ` : ''}

                <!-- 3. Phone & Website -->
                ${(storePhone || storeWebsite) ? `
                <div class="text-center text-xs mb-1">
                    <p class="mb-1">
                        ${storePhone || ''}${storePhone && storeWebsite ? ' - ' : ''}${storeWebsite || ''}
                    </p>
                </div>
                ` : ''}

                <!-- 4. Opening Hours -->
                ${storeHours ? `
                <div class="text-center text-xs mb-3">
                    <p>Giờ mở cửa: ${storeHours}</p>
                </div>
                ` : ''}

                <hr class="border-dashed border-gray-400 my-2">

                <!-- Customer Information -->
                ${(customer_name && customer_name !== 'Khách lẻ') || customer_phone ? `
                <div class="text-xs mb-2">
                    ${customer_name && customer_name !== 'Khách lẻ' ? `
                    <div class="flex justify-between">
                        <span class="font-bold">Khách hàng:</span>
                        <span>${customer_name}</span>
                    </div>
                    ` : ''}
                    ${customer_phone ? `
                    <div class="flex justify-between">
                        <span class="font-bold">SĐT:</span>
                        <span>${customer_phone}</span>
                    </div>
                    ` : ''}
                </div>
                <hr class="border-dashed border-gray-400 my-2">
                ` : ''}

                <!-- 5. Product List Header -->
                <div class="text-xs mb-1">
                    <div class="flex">
                        <span class="w-1/3">Sản phẩm</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="w-1/3">Mã hàng</span>
                        <span class="w-1/3 text-right">VAT</span>
                    </div>
                    <div class="flex">
                        <span class="w-1/3">Số lượng</span>
                        <span class="w-1/3 text-center">Đơn giá</span>
                        <span class="w-1/3 text-right">Thành tiền</span>
                    </div>
                </div>

                <hr class="border-double border-gray-600 my-1">

                <!-- Products -->
                <div class="space-y-2 mb-2">
                    ${itemsHtml}
                </div>

                <hr class="border-dashed border-gray-400 my-2">

                <!-- 6. Total Items Count -->
                <div class="flex justify-between text-xs mb-1">
                    <span class="font-bold">Số lượng mặt hàng:</span>
                    <span class="font-bold">${totalQty}</span>
                </div>

                <!-- 7. Payment Method -->
                <div class="text-xs mb-1">
                    <div class="font-bold">Phương thức thanh toán:</div>
                    <div class="flex justify-between">
                        <span>${paymentMethodText}</span>
                        <span>${this.formatNumber(finalTotal)}</span>
                    </div>
                </div>

                <hr class="border-dashed border-gray-400 my-2">

                <!-- 8. Total -->
                <div class="flex justify-between text-sm font-bold mb-1">
                    <span>Tổng thanh toán:</span>
                    <span>${this.formatNumber(finalTotal)}</span>
                </div>

                <!-- Change (if cash payment) -->
                ${payment_method === 'cash' && change_amount > 0 ? `
                <div class="flex justify-between text-xs mb-1">
                    <span>Tiền thối lại:</span>
                    <span>${this.formatNumber(change_amount)}</span>
                </div>
                ` : ''}

                <hr class="border-dashed border-gray-400 my-2">

                <!-- 9. VAT Note -->
                <div class="text-xs text-center font-bold mb-2">
                    Giá trên đã bao gồm thuế GTGT
                </div>

                <hr class="border-dashed border-gray-400 my-2">

                <!-- 10. Cashier Name -->
                ${cashier_name ? `
                <div class="text-xs mb-1">
                    <span class="font-bold">Thu ngân:</span> <span>${cashier_name}</span>
                </div>
                ` : ''}

                <!-- 11. Receipt No + DateTime -->
                <div class="text-xs mb-2">
                    <span class="font-bold">Số HĐ:</span> <span>${code}</span>
                    <span class="ml-4" style="float: right;">${created_at}</span>
                </div>

                <hr class="border-dashed border-gray-400 my-2">

                <!-- 12. Return Policy -->
                <div class="text-xs text-center mb-3 leading-tight">
                    VUI LÒNG GIỮ LẠI PHIẾU ĐỂ CÓ THỂ ĐỔI, TRẢ HÀNG TRONG THỜI HẠN QUY ĐỊNH ĐƯỢC NIÊM YẾT TẠI QUẦY DỊCH VỤ KHÁCH HÀNG
                </div>

                <hr class="border-dashed border-gray-400 my-2">

                <!-- 13. Thank You -->
                <div class="text-center text-sm font-bold">
                    Cảm ơn Quý Khách!
                </div>
            </div>
        `;
    },

    /**
     * Get print CSS styles
     */
    getPrintStyles: function() {
        return `
            * { margin: 0; padding: 0; box-sizing: border-box; }
            body { 
                padding: 15px; 
                font-size: 12px;
                max-width: 80mm;
                margin: 0 auto;
            }
            .p-4 { padding: 16px; }
            .text-sm { font-size: 11px; }
            
            /* Text alignment & styling */
            .text-center { text-align: center; }
            .text-right { text-align: right; }
            .text-left { text-align: left; }
            .font-bold { font-weight: bold; }
            .font-medium { font-weight: 500; }
            .text-base { font-size: 14px; }
            .text-xs { font-size: 10px; }
            .text-gray-600, .text-gray-500 { color: #666; }
            .text-gray-400 { color: #999; }
            .uppercase { text-transform: uppercase; }
            
            /* Spacing */
            .mb-0 { margin-bottom: 0; }
            .mb-1 { margin-bottom: 4px; }
            .mb-2 { margin-bottom: 8px; }
            .mb-3 { margin-bottom: 12px; }
            .my-1 { margin-top: 4px; margin-bottom: 4px; }
            .my-2 { margin-top: 8px; margin-bottom: 8px; }
            .mt-1 { margin-top: 4px; }
            .ml-1 { margin-left: 4px; }
            .ml-4 { margin-left: 16px; }
            .pl-2 { padding-left: 8px; }
            
            /* Flexbox - CRITICAL for layout */
            .flex { 
                display: flex !important; 
                width: 100%;
            }
            .justify-between { 
                justify-content: space-between !important; 
            }
            .w-1\\/3 { 
                width: 33.333% !important; 
                flex: 0 0 33.333%;
                display: inline-block;
            }
            
            /* Space between items */
            .space-y-2 > * + * { margin-top: 8px; }
            
            // /* Borders */
            // hr { border: none; border-top: 1px dashed #ccc; margin: 8px 0; }
            // hr.border-double { border-top: 3px double #333; }
            // hr.border-dashed { border-style: dashed; }
            // hr.border-gray-400 { border-color: #999; }
            // hr.border-gray-600 { border-color: #666; }
            // .border-l { border-left: 1px solid #ddd; }
            // .border-gray-300 { border-color: #ccc; }
            
            /* Images */
            img { max-width: 100px; height: auto; display: block; margin: 0 auto; }
            .h-12 { height: 48px; }
            .mx-auto { margin-left: auto; margin-right: auto; }
            
            /* Typography */
            .leading-tight { line-height: 1.25; }
            
            @media print {
                body { padding: 0; }
                .flex { display: flex !important; }
                .w-1\\/3 { width: 33.333% !important; }
            }
        `;
    }
};
