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
    const normalized =
      typeof dateStr === "string" ? dateStr.replace(" ", "T") : dateStr;
    const date = new Date(normalized);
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

  escapeHtml: function (value) {
    return String(value ?? "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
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
      // Items có chiết khấu riêng (HTSoft) không gộp với nhau
      const discountVal = item?.htsoft_discount ?? item?.discount_after_tax ?? item?.discount ?? 0;
      const baseKey = String(
        item?.tgsProductId ||
          item?.tgs_product_id ||
          item?.productId ||
          item?.product_id ||
          item?.barcode_main ||
          item?.barcodeMain ||
          item?.name ||
          index,
      );
      const groupKey = Number(discountVal) > 0
        ? `${baseKey}_ck${discountVal}`
        : baseKey;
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
      customer_cash_given = 0,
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
      const price = Number(item.price || 0); // đơn giá sau thuế (price_with_tax)
      const discountPct = Number(item.htsoft_discount ?? item.discount_after_tax ?? item.discount ?? 0);
      const itemTotal = discountPct > 0
        ? Math.round(qty * price * (1 - discountPct / 100))
        : qty * price;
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

<<<<<<< HEAD
        itemsHtml += `
            <div class="text-xs">
              <div class="font-medium uppercase">${item.name || ""}</div>
              <div class="flex justify-between text-gray-600">
                <span>${item.sku || item.product_sku || "—"}</span>
                ${tax > 0 ? `<span>VAT ${tax}%</span>` : "<span></span>"}
              </div>
              <div class="flex">
                <span class="w-1/3">×${qty}</span>
                <span class="w-1/3 text-center">${this.formatNumber(priceBeforeTax)}</span>
                <span class="w-1/3 text-right font-medium">${this.formatNumber(itemTotal)}</span>
              </div>
              ${lotDetailsHtml ? `<div class="mt-1 pl-2 border-l border-gray-300">${lotDetailsHtml}</div>` : ""}
            </div>
          `;
=======
      itemsHtml += `
                <div class="text-xs">
                    <div class="font-medium uppercase">${item.name || ""}</div>
                    <div class="flex justify-between text-gray-600">
                        <span>${item.barcode_main || item.barcodeMain || "—"}</span>
                    </div>
                    <div class="flex">
                        <span class="w-1/3">${qty}</span>
                        <div class="w-1/3 text-center">
                            <div>${this.formatNumber(price)}</div>
                            ${Number(item.tax || 0) > 0 ? `<div class="text-gray-500">VAT ${item.tax}%</div>` : ""}
                        </div>
                        <span class="w-1/3 text-right font-medium">${this.formatNumber(itemTotal)}</span>
                    </div>
                    ${discountPct > 0 ? `<div class="flex justify-end text-gray-500">CK ${discountPct}% (−${this.formatNumber(Math.round(qty * price * discountPct / 100))})</div>` : ""}
                    ${lotDetailsHtml ? `<div class="mt-1 pl-2 border-l border-gray-300">${lotDetailsHtml}</div>` : ""}
                </div>
            `;
>>>>>>> 2e76d0151281b8e6832b9f5085ebdca8633c5bde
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
                                    <span>${gift.productName || gift.product_name || ""} ×${gift.quantity || 1}</span>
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
    // Ưu tiên computedTotal (tính từ các dòng SP có áp CK) hơn giá trị DB
    // vì các đơn cũ có thể lưu total chưa áp CK
    const finalTotal = computedTotal > 0 ? computedTotal : Number(total || 0);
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
    const cashReceiptLine = paymentLines.find(
      (line) => String(line?.method || "").toLowerCase() === "cash",
    );
    const customerCashGiven = Number(
      customer_cash_given || cashReceiptLine?.amount || 0,
    );

    return `
            <div id="receipt-content" class="p-6 text-sm">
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
                    <div class="flex">
                        <span class="w-1/3">Mã hàng</span>
                    </div>
                    <div class="flex">
                        <span class="w-1/3">Số lượng</span>
                        <span class="w-1/3 text-center">Đơn giá sau thuế</span>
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

                <!-- 8. Total + Cash breakdown -->
                <div class="flex justify-between text-sm font-bold mb-1">
                    <span>Tổng thanh toán:</span>
                    <span>${this.formatNumber(finalTotal)}</span>
                </div>

                ${
                  payment_method === "cash"
                  ? `
                <div>
                  <div class="flex justify-between text-xs mb-1">
                    <span>Khách thanh toán:</span>
                    <span>${this.formatNumber(customerCashGiven)}</span>
                  </div>
                  <div class="flex justify-between text-xs mb-1">
                    <span>Tiền trả lại khách:</span>
                    <span class="font-medium">${this.formatNumber(Math.max(customerCashGiven - finalTotal, 0))}</span>
                  </div>
                  <div class="flex justify-between text-xs mb-1">
                    <span>Chưa thanh toán:</span>
                    <span class="font-medium">${this.formatNumber(Math.max(finalTotal - customerCashGiven, 0))}</span>
                  </div>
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
                <div class="text-xs text-center font-bold mb-2 font-mono">
                  GIÁ TRÊN ĐÃ BAO GỒM THUẾ GTGT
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
                <div class="text-xs text-center mb-3 leading-tight font-mono">
                    VUI LÒNG GIỮ LẠI PHIẾU ĐỂ CÓ THỂ ĐỔI, TRẢ HÀNG TRONG THỜI HẠN QUY ĐỊNH ĐƯỢC NIÊM YẾT TẠI QUẦY DỊCH VỤ KHÁCH HÀNG
                </div>

                <hr class="border-dashed border-gray-400 my-2">

                <!-- 13. Thank You -->
                <div class="text-center text-sm font-bold font-mono">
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
            * {
                box-sizing: border-box;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            @page {
                size: 80mm auto;
                margin: 0;
            }

            html,
            body {
                margin: 0 !important;
                padding: 0 !important;
                width: 80mm !important;
                max-width: 80mm !important;
                background: #fff !important;
            }

            body {
                color: #111827;
                font-size: 12px;
                font-family: "Courier New", "Liberation Mono", monospace;
                overflow: visible !important;
            }

            body > * {
                width: 100%;
            }

            .receipt-print-root,
            #receipt-content {
                width: 80mm !important;
                max-width: 80mm !important;
                margin: 0 auto !important;
                padding: 10px 8px !important;
                background: #fff !important;
                line-height: 1.35;
                overflow: visible !important;
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }

            p,
            h1,
            h2,
            h3,
            h4,
            h5,
            h6 {
                margin: 0;
            }

            .font-mono {
                font-family: "Courier New", "Liberation Mono", monospace !important;
            }

            .p-2 { padding: 8px !important; }
            .p-4 { padding: 16px !important; }
            .p-6 { padding: 24px !important; }
            .text-xs { font-size: 10px !important; }
            .text-sm { font-size: 12px !important; }
            .text-base { font-size: 14px !important; }
            .text-lg { font-size: 16px !important; }
            .text-xl { font-size: 18px !important; }

            .text-center { text-align: center !important; }
            .text-right { text-align: right !important; }
            .text-left { text-align: left !important; }
            .font-bold { font-weight: 700 !important; }
            .font-medium { font-weight: 500 !important; }
            .uppercase { text-transform: uppercase !important; }
            .leading-tight { line-height: 1.25 !important; }

            .text-gray-600,
            .text-gray-500,
            .text-gray-400,
            .text-orange-700,
            .text-orange-600,
            .text-yellow-700,
            .text-yellow-600,
            .text-emerald-700,
            .text-emerald-600,
            .text-cyan-700,
            .text-cyan-600 {
                color: #111827 !important;
            }

            .mb-0 { margin-bottom: 0 !important; }
            .mb-1 { margin-bottom: 4px !important; }
            .mb-2 { margin-bottom: 8px !important; }
            .mb-3 { margin-bottom: 12px !important; }
            .my-1 { margin-top: 4px !important; margin-bottom: 4px !important; }
            .my-2 { margin-top: 8px !important; margin-bottom: 8px !important; }
            .mt-1 { margin-top: 4px !important; }
            .ml-1 { margin-left: 4px !important; }
            .ml-4 { margin-left: 16px !important; }
            .pl-2 { padding-left: 8px !important; }

            .flex {
                display: flex !important;
                width: 100%;
            }
            .items-center { align-items: center !important; }
            .justify-start { justify-content: flex-start !important; }
            .justify-between { justify-content: space-between !important; }
            .gap-2 { gap: 8px !important; }
            .gap-3 { gap: 12px !important; }
            .w-1\\/3 {
                width: 33.333333% !important;
                flex: 0 0 33.333333% !important;
                display: inline-block;
            }

            .space-y-2 > * + * { margin-top: 8px !important; }

            hr {
                border: none;
                border-top: 1px dashed #9ca3af;
                margin: 8px 0;
            }
            hr.border-double {
                border-top-style: solid;
            }

            .border {
                border: 1px dashed #9ca3af !important;
            }
            .border-l {
                border-left: 1px solid #9ca3af !important;
            }
            .border-dashed,
            .border-double,
            .border-orange-400,
            .border-yellow-400,
            .border-emerald-400,
            .border-cyan-400,
            .border-gray-300,
            .border-gray-400,
            .border-gray-600 {
                border-color: #9ca3af !important;
            }

            .rounded {
                border-radius: 6px !important;
            }

            .bg-orange-50,
            .bg-yellow-50,
            .bg-emerald-50,
            .bg-cyan-50 {
                background: #fff !important;
            }

            img {
                display: block;
                margin: 0 auto;
                width: auto;
                max-width: 104px;
                max-height: 48px;
                height: auto;
                object-fit: contain;
                page-break-inside: avoid;
                break-inside: avoid;
            }
            .h-12 { height: 48px !important; }
            .mx-auto { margin-left: auto !important; margin-right: auto !important; }

            @media print {
                html,
                body {
                    width: 80mm !important;
                    max-width: 80mm !important;
                }

                .receipt-print-root,
                #receipt-content {
                    min-height: auto !important;
                }
            }
        `;
  },

  openPrintWindow: function (title = "Hóa đơn") {
    const printWindow = window.open("", "_blank", "width=420,height=900");
    if (!printWindow) {
      return null;
    }

    const safeTitle = this.escapeHtml(title);
    printWindow.document.open();
    printWindow.document.write(`
            <!DOCTYPE html>
            <html>
            <head>
                <meta charset="utf-8">
                <meta name="viewport" content="width=device-width, initial-scale=1.0">
                <title>${safeTitle}</title>
            </head>
            <body style="font-family: Arial, sans-serif; padding: 16px;">Đang chuẩn bị hóa đơn...</body>
            </html>
        `);
    printWindow.document.close();

    return printWindow;
  },

  renderPrintWindow: function (printWindow, content, options = {}) {
    if (!printWindow || printWindow.closed) {
      return;
    }

    const safeTitle = this.escapeHtml(options.title || "Hóa đơn");
    printWindow.document.open();
    printWindow.document.write(`
            <!DOCTYPE html>
            <html>
            <head>
                <meta charset="utf-8">
                <meta name="viewport" content="width=device-width, initial-scale=1.0">
                <title>${safeTitle}</title>
                <style>
                    ${this.getPrintStyles()}
                </style>
            </head>
            <body>
                <div class="receipt-print-root">${content}</div>
            </body>
            </html>
        `);
    printWindow.document.close();
  },

  waitForPrintWindowReady: function (printWindow) {
    return new Promise((resolve) => {
      if (!printWindow || printWindow.closed) {
        resolve();
        return;
      }

      const settle = () => {
        if (typeof printWindow.requestAnimationFrame === "function") {
          printWindow.requestAnimationFrame(() => {
            printWindow.requestAnimationFrame(resolve);
          });
          return;
        }

        setTimeout(resolve, 120);
      };

      const onReady = () => {
        const images = Array.from(printWindow.document.images || []);

        if (!images.length) {
          settle();
          return;
        }

        let remaining = images.length;
        let finished = false;

        const finish = () => {
          if (finished) {
            return;
          }

          finished = true;
          settle();
        };

        const timeoutId = setTimeout(finish, 1800);
        const markDone = () => {
          remaining -= 1;
          if (remaining <= 0) {
            clearTimeout(timeoutId);
            finish();
          }
        };

        images.forEach((image) => {
          image.setAttribute("loading", "eager");
          image.setAttribute("decoding", "sync");

          if (image.complete) {
            markDone();
            return;
          }

          image.addEventListener("load", markDone, { once: true });
          image.addEventListener("error", markDone, { once: true });
        });
      };

      if (printWindow.document.readyState === "complete") {
        onReady();
        return;
      }

      printWindow.addEventListener("load", onReady, { once: true });
    });
  },

  printHtmlContent: async function (content, options = {}) {
    const printWindow = options.printWindow || this.openPrintWindow(options.title);
    if (!printWindow) {
      return false;
    }

    this.renderPrintWindow(printWindow, content, options);
    await this.waitForPrintWindowReady(printWindow);

    if (options.closeAfterPrint !== false) {
      printWindow.onafterprint = function () {
        if (!printWindow.closed) {
          printWindow.close();
        }
      };
    }

    if (typeof printWindow.focus === "function") {
      printWindow.focus();
    }

    printWindow.print();
    return true;
  },
};
