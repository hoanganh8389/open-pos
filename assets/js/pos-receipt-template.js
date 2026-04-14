/**
 * POS Receipt HTML Generator
 * Shared receipt template for pos-layout-tailwind.php and pos-orders.php
 *
 * Usage:
 *   const html = window.TGSReceiptTemplate.generate(orderData, storeConfig);
 */

window.TGSReceiptTemplate = {
  hasDisplayValue: function (value) {
    const normalized = String(value ?? "")
      .replace(/\u00A0/g, " ")
      .trim();

    return (
      normalized !== "" &&
      normalized !== "-" &&
      normalized !== "–" &&
      normalized !== "—"
    );
  },

  /**
   * Format number to Vietnamese locale
   */
  formatNumber: function (num) {
    return Number(num || 0).toLocaleString("vi-VN");
  },

  formatDateTime: function (dateStr) {
    if (!dateStr) return "";
    const date = new Date(dateStr);
    if (Number.isNaN(date.getTime())) return dateStr;

    const d = String(date.getDate()).padStart(2, "0");
    const m = String(date.getMonth() + 1).padStart(2, "0");
    const y = date.getFullYear();
    const h = String(date.getHours()).padStart(2, "0");
    const min = String(date.getMinutes()).padStart(2, "0");
    const sec = String(date.getSeconds()).padStart(2, "0");

    return `${d}/${m}/${y} ${h}:${min}:${sec}`;
  },

  maskPhone: function (phone) {
    const normalized = String(phone ?? "").trim();

    if (!normalized) return "";
    if (normalized.length <= 4) return normalized;

    return `${"*".repeat(normalized.length - 4)}${normalized.slice(-4)}`;
  },

  getPaymentMethodText: function (method, label) {
    if (label) return String(label).toUpperCase();

    const methodMap = {
      cash: "TIỀN MẶT",
      transfer: "CHUYỂN KHOẢN",
      bank_transfer: "CHUYỂN KHOẢN",
      card: "THẺ",
      qr: "QR CODE",
    };

    return methodMap[method] || String(method || "cash").toUpperCase();
  },

  getPromotionDiscount: function (promo) {
    return Number(
      promo?.calculated_result?.discount_amount || promo?.discount_amount || 0,
    );
  },

  getPromotionPointsEarned: function (promo) {
    return Number(
      promo?.points_earned || promo?.calculated_result?.points_earned || 0,
    );
  },

  getPromotionLabel: function (promo) {
    const discount = this.getPromotionDiscount(promo);
    const pointsEarned = this.getPromotionPointsEarned(promo);
    const giftQuantity = Number(
      promo?.calculated_result?.gift_quantity || promo?.gift_quantity || 0,
    );
    const pointsUsed = Number(
      promo?.calculated_result?.points_used || promo?.points_used || 0,
    );

    if (discount > 0) {
      return `-${this.formatNumber(discount)}`;
    }

    if (giftQuantity > 0) {
      return `Tặng ${giftQuantity}`;
    }

    if (pointsUsed > 0) {
      return `-${this.formatNumber(pointsUsed)} điểm`;
    }

    if (pointsEarned > 0) {
      return `+${this.formatNumber(pointsEarned)} điểm`;
    }

    if (promo?.appliedViaCoupon) {
      return "Mã KM";
    }

    return "Đã áp dụng";
  },

  groupItemsByProduct: function (items) {
    const groupedItems = [];
    const groupMap = new Map();

    (Array.isArray(items) ? items : []).forEach((item, index) => {
      const groupKey = String(
        item?.tgsProductId ||
          item?.tgs_product_id ||
          item?.productId ||
          item?.product_id ||
          item?.barcode_main ||
          item?.barcodeMain ||
          item?.name ||
          index,
      );
      const itemLotBarcodes = Array.isArray(item?.lot_barcodes)
        ? item.lot_barcodes
        : Array.isArray(item?.lotBarcodes)
          ? item.lotBarcodes
          : [];
      const itemLotDetails = Array.isArray(item?.lot_details)
        ? item.lot_details
        : Array.isArray(item?.lotDetails)
          ? item.lotDetails
          : [];
      const effectiveLotDetails = itemLotDetails.length > 0
        ? itemLotDetails.map((lot) => ({ ...lot }))
        : itemLotBarcodes.map((barcode) => ({ barcode }));

      if (!groupMap.has(groupKey)) {
        groupMap.set(groupKey, {
          ...item,
          displayKey: `display_${groupKey}`,
          qty: Number(item?.qty || item?.quantity || itemLotBarcodes.length || 0),
          lot_barcodes: [...itemLotBarcodes],
          lot_details: effectiveLotDetails,
          sourceItems: [item],
        });
        groupedItems.push(groupMap.get(groupKey));
        return;
      }

      const groupedItem = groupMap.get(groupKey);
      groupedItem.qty += Number(item?.qty || item?.quantity || itemLotBarcodes.length || 0);
      groupedItem.lot_barcodes = groupedItem.lot_barcodes.concat(itemLotBarcodes);
      groupedItem.lot_details = groupedItem.lot_details.concat(effectiveLotDetails);
      groupedItem.sourceItems.push(item);
    });

    return groupedItems;
  },

  /**
   * Generate receipt HTML
   * @param {Object} order - Order data
   * @param {Object} store - Store configuration
   * @returns {string} HTML string
   */
  generate: function (order, store) {
    const {
      code = "",
      created_at = "",
      customer_name = "Khách lẻ",
      customer_phone = "",
      user_login = "",
      items = [],
      total = 0,
      payment_method = "cash",
      payment_method_label = "",
      payment_receipts = [],
      cashier_name = "",
      change_amount = 0,
      gift_products = [],
      applied_promotions = [],
      discount = 0,
      points_used = 0,
      loyalty_points_earned = 0,
      selected_rewards = [],
      issued_vouchers = [],
      loyalty_points_after = 0,
    } = order;

    const {
      name: storeName = "",
      phone: storePhone = "",
      website: storeWebsite = "",
      hours: storeHours = "",
      logo: storeLogo = "",
      defaultLogo = "",
    } = store || {};

    const receiptDate = this.formatDateTime(created_at);
    const normalizedStoreLogo = storeLogo || defaultLogo || "";
    const maskedCustomerPhone = this.maskPhone(customer_phone);

    let itemsHtml = "";
    let totalQty = 0;
    let subtotalAmount = 0;
    const groupedItems = this.groupItemsByProduct(items);

    groupedItems.forEach((item) => {
      const qty = Number(
        item.qty ||
          item.quantity ||
          item.lot_barcodes?.length ||
          item.lotBarcodes?.length ||
          0,
      );
      const price = Number(item.price || 0);
      const priceBeforeTax = Number(
        item.price_before_tax || item.priceBeforeTax || price,
      );
      const tax = Number(item.tax || 0);
      const itemTotal = qty * price;
      totalQty += qty;
      subtotalAmount += itemTotal;

      let lotDetailsHtml = "";
      if (item.lot_details && item.lot_details.length > 0) {
        item.lot_details.forEach((lot) => {
          const barcodeText = lot.barcode || lot.lot_code || "";
          const lotCodeText =
            this.hasDisplayValue(lot.lot_code) &&
            this.hasDisplayValue(lot.barcode) &&
            lot.lot_code !== lot.barcode
              ? ` - Lô: ${lot.lot_code}`
            : "";
          const lotExpDateText = this.hasDisplayValue(lot.exp_date)
            ? ` - HSD: ${lot.exp_date}`
            : "";
          lotDetailsHtml += `<div class="text-xs text-gray-500 font-mono">${barcodeText}${lotCodeText}${lotExpDateText}</div>`;
        });
      } else if (item.lot_barcodes && item.lot_barcodes.length > 0) {
        item.lot_barcodes.forEach((code) => {
          lotDetailsHtml += `<div class="text-xs text-gray-500 font-mono">${code}</div>`;
        });
      }

      itemsHtml += `
                <div class="text-xs">
                    <div class="font-medium uppercase">${item.name || ""}</div>
                    <div class="flex justify-between text-gray-600">
                        <span>${item.barcode_main || item.barcodeMain || "—"}</span>
                        ${tax > 0 ? `<span>VAT ${tax}%</span>` : "<span></span>"}
                    </div>
                    <div class="flex">
                        <span class="w-1/3">${qty}</span>
                        <span class="w-1/3 text-center">${this.formatNumber(priceBeforeTax)}</span>
                        <span class="w-1/3 text-right font-medium">${this.formatNumber(itemTotal)}</span>
                    </div>
                    ${lotDetailsHtml ? `<div class="mt-1 pl-2 border-l border-gray-300">${lotDetailsHtml}</div>` : ""}
                </div>
            `;
    });

    let giftProductsHtml = "";
    if (gift_products && gift_products.length > 0) {
      giftProductsHtml = `
                <div class="text-xs mb-2">
                    <div class="font-bold mb-1">Quà tặng kèm:</div>
                    ${gift_products
                      .map((gift) => {
                        const lotDetails =
                          gift.lotDetails || gift.lot_details || [];
                        const lotDetailsHtml =
                          Array.isArray(lotDetails) && lotDetails.length > 0
                            ? `<div class="mt-1 pl-2 border-l border-purple-300">
                                ${lotDetails
                                  .map((lot) => {
                                    const barcode =
                                      typeof lot === "object"
                                        ? lot.barcode || ""
                                        : lot || "";
                                    const lotCode =
                                      typeof lot === "object" &&
                                      this.hasDisplayValue(lot.lot_code)
                                        ? String(lot.lot_code)
                                        : "";
                                    const expDate =
                                      typeof lot === "object"
                                        ? lot.exp_date
                                        : null;
                                    const showLotCode =
                                      lotCode && lotCode !== barcode;

                                    return `
                                    <div class="text-xs text-gray-500 font-mono">
                                        ${barcode || lotCode}${showLotCode ? " - Lô: " + lotCode : ""}${this.hasDisplayValue(expDate) ? " - HSD: " + expDate : ""}
                                    </div>
                                `;
                                  })
                                  .join("")}
                            </div>`
                            : "";

                        return `
                            <div>
                                <div class="flex justify-between">
                                    <span>${gift.productName || gift.product_name || ""} x${gift.quantity || 1}</span>
                                    <span>Tặng</span>
                                </div>
                                ${lotDetailsHtml}
                            </div>
                        `;
                      })
                      .join("")}
                </div>
            `;
    }

    const displayPromotions = (applied_promotions || []).filter(
      (promo) => !!(promo?.name || promo?.id),
    );

    const promotionHtml =
      displayPromotions.length > 0
        ? `
                <div class="text-xs mb-2">
                    <div class="font-bold mb-1">Khuyến mãi đã áp dụng:</div>
                    ${displayPromotions
                      .map(
                        (promo) => {
                          const promoDiscount = this.getPromotionDiscount(promo);
                          const discountDisplay = promoDiscount > 0
                            ? `<span class="font-medium">-${this.formatNumber(promoDiscount)}</span>`
                            : `<span>${this.getPromotionLabel(promo)}</span>`;
                          return `
                        <div class="flex justify-between">
                            <span>${promo.name || ""}</span>
                            ${discountDisplay}
                        </div>
                    `;
                        },
                      )
                      .join("")}
                </div>
            `
        : "";

    const redeemedRewards = Array.isArray(selected_rewards)
      ? selected_rewards.filter((reward) => !!reward)
      : [];

    const redeemedRewardsHtml =
      redeemedRewards.length > 0
        ? `
                <div class="text-xs mb-2">
                    <div class="font-bold mb-1">Quà/Voucher đã đổi điểm:</div>
                    ${redeemedRewards
                      .map(
                        (reward) => `
                        <div class="flex justify-between gap-2">
                            <span>${reward.product_name || reward.name || "Quà đổi điểm"}${reward.reward_type === "voucher" ? " (Voucher)" : ""}</span>
                            <span>${this.formatNumber(reward.points || 0)} điểm</span>
                        </div>
                    `,
                      )
                      .join("")}
                </div>
            `
        : "";

    const issuedVouchersHtml =
      Array.isArray(issued_vouchers) && issued_vouchers.length > 0
        ? `
                <div class="text-xs mb-2 p-2 border border-dashed border-cyan-400 bg-cyan-50 rounded">
                    <div class="font-bold text-cyan-700 mb-1">Voucher đã phát:</div>
                    ${issued_vouchers
                      .map(
                        (voucher) => `
                        <div class="flex justify-between gap-2">
                            <span>${voucher.reward_name || "Voucher đổi điểm"}</span>
                            <span class="font-bold">${voucher.code || ""}</span>
                        </div>
                    `,
                      )
                      .join("")}
                </div>
            `
        : "";

    const computedTotal = Math.max(0, subtotalAmount - Number(discount || 0));
    const finalTotal = Number(total || 0) > 0 ? Number(total) : computedTotal;
    const paymentLines =
      Array.isArray(payment_receipts) && payment_receipts.length > 0
        ? payment_receipts
        : [
            {
              method: payment_method,
              label: this.getPaymentMethodText(
                payment_method,
                payment_method_label,
              ),
              amount: finalTotal,
            },
          ];

    return `
            <div id="receipt-content" class="p-4 text-sm font-mono">
                <!-- 1. Logo -->
                ${
                  normalizedStoreLogo
                    ? `
                <div class="text-center mb-2">
                    <img src="${normalizedStoreLogo}" alt="Logo" class="mx-auto h-12 mb-2" style="object-fit: contain" onerror="this.style.display='none'" />
                </div>
                `
                    : ""
                }

                <!-- 2. Store Name -->
                ${
                  storeName
                    ? `
                <div class="text-center">
                    <h2 class="text-xl font-bold uppercase mb-0">${storeName}</h2>
                </div>
                `
                    : ""
                }

                <!-- 3. Phone & Website -->
                ${
                  this.hasDisplayValue(storePhone) ||
                  this.hasDisplayValue(storeWebsite)
                    ? `
                <div class="text-center text-xs mb-1">
                    <p class="mb-1">
                        ${this.hasDisplayValue(storePhone) ? storePhone : ""}${this.hasDisplayValue(storePhone) && this.hasDisplayValue(storeWebsite) ? " - " : ""}${this.hasDisplayValue(storeWebsite) ? storeWebsite : ""}
                    </p>
                </div>
                `
                    : ""
                }

                <!-- 4. Opening Hours -->
                ${
                  this.hasDisplayValue(storeHours)
                    ? `
                <div class="text-center text-xs mb-3">
                    <p>Giờ mở cửa: ${storeHours}</p>
                </div>
                `
                    : ""
                }

                <hr class="border-dashed border-gray-400 my-2">

                <!-- Customer Information -->
                ${
                  (customer_name && customer_name !== "Khách lẻ") ||
                  customer_phone ||
                  user_login
                    ? `
                <div class="text-xs mb-2">
                    ${
                      customer_name && customer_name !== "Khách lẻ"
                        ? `
                    <div class="flex justify-start gap-2">
                        <span class="font-bold">Khách hàng:</span>
                        <span>${customer_name}</span>
                    </div>
                    `
                        : ""
                    }
                    ${
                      customer_phone
                        ? `
                    <div class="flex justify-start gap-2">
                        <span class="font-bold">SĐT:</span>
                        <span>${maskedCustomerPhone}</span>
                    </div>
                    `
                        : ""
                    }
                    ${
                      user_login
                        ? `
                    <div class="flex justify-start gap-2">
                        <span class="font-bold">Mã KH:</span>
                        <span>${user_login}</span>
                    </div>
                    `
                        : ""
                    }
                </div>
                <hr class="border-dashed border-gray-400 my-2">
                `
                    : ""
                }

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

                ${giftProductsHtml ? `<hr class="border-dashed border-gray-400 my-2">${giftProductsHtml}` : ""}

                <hr class="border-dashed border-gray-400 my-2">

                <!-- 6. Total Items Count -->
                <div class="flex justify-between text-xs mb-1">
                    <span class="font-bold">Số lượng mặt hàng:</span>
                    <span class="font-bold">${totalQty}</span>
                </div>

                ${
                  Number(discount || 0) > 0
                    ? `
                <!-- Subtotal before discount -->
                <div class="flex justify-between text-xs mb-1">
                    <span class="font-bold">Tạm tính:</span>
                    <span class="font-bold">${this.formatNumber(subtotalAmount)}</span>
                </div>

                <hr class="border-dashed border-gray-400 my-2">
                `
                    : ""
                }

                ${promotionHtml}

                ${
                  Number(discount || 0) > 0
                    ? `
                <div class="flex justify-between text-xs mb-1">
                    <span class="font-bold">Tổng giảm giá:</span>
                    <span class="font-bold">-${this.formatNumber(discount)}</span>
                </div>
                `
                    : ""
                }

                <!-- 7. Payment Method -->
                <div class="text-xs mb-1">
                    <div class="font-bold">Phương thức thanh toán:</div>
                    ${paymentLines
                      .map(
                        (line) => `
                        <div class="flex justify-between">
                            <span>${this.getPaymentMethodText(line.method, line.label)}</span>
                            <span>${this.formatNumber(line.amount || 0)}</span>
                        </div>
                    `,
                      )
                      .join("")}
                </div>

                ${
                  Number(points_used || 0) > 0
                    ? `
                <div class="text-xs mb-2 p-2 border border-dashed border-orange-400 bg-orange-50 rounded">
                    <div class="flex justify-between items-center">
                        <span class="font-bold text-orange-700">Điểm đã dùng:</span>
                        <span class="font-bold text-orange-600">-${this.formatNumber(points_used)} điểm</span>
                    </div>
                </div>
                `
                    : ""
                }

                ${redeemedRewardsHtml}

                ${issuedVouchersHtml}

                <hr class="border-dashed border-gray-400 my-2">

                <!-- 8. Total -->
                <div class="flex justify-between text-sm font-bold mb-1">
                    <span>Tổng thanh toán:</span>
                    <span>${this.formatNumber(finalTotal)}</span>
                </div>

                <!-- Change (if cash payment) -->
                ${
                  (payment_method === "cash" || payment_method === "card") &&
                  change_amount > 0
                    ? `
                <div class="flex justify-between text-xs mb-1">
                    <span>Tiền thối lại:</span>
                    <span>${this.formatNumber(change_amount)}</span>
                </div>
                `
                    : ""
                }

                ${
                  Number(loyalty_points_earned || 0) > 0
                    ? `
                <div class="text-xs mb-2 p-2 border border-dashed border-yellow-400 bg-yellow-50 rounded">
                    <div class="flex justify-between items-center">
                        <span class="font-bold text-yellow-700">Điểm tích lũy:</span>
                        <span class="font-bold text-yellow-600">+${this.formatNumber(loyalty_points_earned)} điểm</span>
                    </div>
                </div>
                `
                    : ""
                }

                ${
                  Number(loyalty_points_after || 0) > 0
                    ? `
                <div class="text-xs mb-2 p-2 border border-dashed border-emerald-400 bg-emerald-50 rounded">
                  <div class="flex justify-between items-center">
                    <span class="font-bold text-emerald-700">Điểm còn lại sau đơn:</span>
                    <span class="font-bold text-emerald-600">${this.formatNumber(loyalty_points_after)} điểm</span>
                  </div>
                </div>
                `
                    : ""
                }

                <hr class="border-dashed border-gray-400 my-2">

                <!-- 9. VAT Note -->
                <div class="text-xs text-center font-bold mb-2">
                    Giá trên đã bao gồm thuế GTGT
                </div>

                <hr class="border-dashed border-gray-400 my-2">

                <!-- 10. Cashier Name -->
                ${
                  cashier_name
                    ? `
                <div class="text-xs mb-1">
                    <span class="font-bold">Thu ngân:</span> <span>${cashier_name}</span>
                </div>
                `
                    : ""
                }

                <!-- 11. Receipt No + DateTime -->
                <div class="text-xs mb-2">
                    <span class="font-bold">Số HĐ:</span> <span>${code}</span>
                    <span class="ml-4" style="float: right;">${receiptDate}</span>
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
  getPrintStyles: function () {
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

            /* Borders */
            hr { border: none; border-top: 1px dashed #ccc; margin: 8px 0; }
            .border-l { border-left: 1px solid #ddd; }
            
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
  },
};
