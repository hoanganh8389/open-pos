/**
 * POS Receipt HTML Generator
 * Shared receipt template for pos-layout-tailwind.php and pos-orders.php
 *
 * Usage:
 *   const html = window.TGSReceiptTemplate.generate(orderData, storeConfig);
 *
 * ⚠ BA NƠI DÙNG CHUNG FILE NÀY — sửa là cả ba đổi theo:
 *   1. Bill in lúc bán           (pos-layout-tailwind.php)
 *   2. Bill in lại               (màn Đơn hàng)
 *   3. TRANG TRA CỨU CÔNG KHAI   (plugin tra-cuu-hoa-don-dien-tu)
 *
 * Nơi thứ ba là trang khách tự mở từ tin Zalo. Sửa bill xong nhớ mở
 * /tra-cuu-hoa-don-dien-tu xem lại — đó là tờ bill khách đối chiếu với tờ giấy
 * đang cầm trong tay. Chi tiết:
 * wp-content/plugins/tra-cuu-hoa-don-dien-tu/docs/bill-va-tra-cuu.md
 */

/*
 * Địa chỉ file phông Manrope đặt tại máy chủ mình (assets/css/pos-font-manrope.css),
 * suy ra từ chính địa chỉ file này. Khung in dùng nó thay cho phông tải từ Google:
 * trang POS đã nạp sẵn nên trình duyệt lấy từ bộ nhớ đệm, không chờ mạng.
 */
var TGS_POS_FONT_CSS_URL = (function () {
  try {
    var src = (document.currentScript && document.currentScript.src) || "";
    var i = src.indexOf("/assets/js/pos-receipt-template.js");
    return i > 0 ? src.slice(0, i) + "/assets/css/pos-font-manrope.css?v=20" : "";
  } catch (e) {
    return "";
  }
})();

window.TGSReceiptTemplate = {
  /** Thẻ <link> nạp phông bill (rỗng nếu không xác định được địa chỉ → dùng phông máy). */
  fontCssUrl: TGS_POS_FONT_CSS_URL,
  getFontLinkTag: function () {
    return this.fontCssUrl
      ? '<link rel="stylesheet" href="' + this.fontCssUrl + '">'
      : "";
  },

  /**
   * CÔNG TẮC: in hay không in các khối điểm thưởng trên bill.
   *   false = ẩn "Điểm tích lũy", "Điểm còn lại sau đơn",
   *           "Quà/Voucher đã đổi điểm", "Voucher đã phát".
   *   true  = hiện lại.
   *
   * Đang tạm ẩn theo yêu cầu (01/08/2026). Một cờ này điều khiển CẢ hai bill:
   * bill in lúc bán (partials/pos-receipt-template.php đọc qua window) và bill
   * in lại ở trang Đơn hàng. Đổi đúng dòng dưới là xong, không phải sửa 2 nơi.
   *
   * Dòng "Điểm đã dùng" KHÔNG nằm trong nhóm này — vẫn in bình thường, vì đó
   * là khoản khách đã trừ vào đơn, cần thể hiện trên chứng từ.
   */
  showLoyaltySections: false,

  /**
   * Số tổng đài và địa chỉ web dùng chung cả hệ thống.
   *
   * - Đầu bill in liên hệ RIÊNG của từng shop (lấy từ Cài đặt POS). Shop nào
   *   chưa cấu hình thì lùi về hai giá trị này.
   * - Chân bill luôn in hai giá trị này, vì đó là đầu mối chung.
   *
   * Đổi số tổng đài thì sửa đúng ở đây, cả hai đường in đổi theo.
   */
  defaultHotline: "1900 636605",
  defaultWebsite: "thegioisua.com",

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

  /**
   * Nhãn hình thức thanh toán in trên bill.
   * Viết hoa chữ đầu, KHÔNG viết hoa toàn bộ — để đồng bộ với các dòng còn lại
   * ("Khách thanh toán", "Tiền trả lại khách"). Nhãn của cổng thanh toán thì
   * giữ nguyên như đã cấu hình (vd "Quét Mã Vietinbank").
   */
  getPaymentMethodText: function (method, label) {
    if (label) return String(label);

    const methodMap = {
      cash: "Tiền mặt",
      transfer: "QR VTB CT",
      bank_transfer: "QR VTB CT",
      card: "Thẻ",
      qr: "QR Code",
      split: "Hỗn hợp",
      // Voucher giấy — xem includes/class-tgs-pos-payment-method.php
      voucher: "Voucher",
      voucher_20k: "Voucher 20K - TGS Dokma",
      voucher_37k: "Voucher 37K - TGS Dokma",
    };

    return methodMap[method] || String(method || "Tiền mặt");
  },

  groupItemsByProduct: function (items) {
    const groupedItems = [];
    const groupMap = new Map();

    (Array.isArray(items) ? items : []).forEach((item, index) => {
      // Định danh mặt hàng.
      const identityKey = String(
        item?.tgsProductId ||
          item?.tgs_product_id ||
          item?.productId ||
          item?.product_id ||
          item?.barcode_main ||
          item?.barcodeMain ||
          item?.sku ||
          item?.product_sku ||
          item?.unit_name ||
          item?.selectedSaleUnit ||
          item?.unit ||
          item?.name ||
          index,
      );
      // Cùng mã hàng nhưng KHÁC đơn vị / KHÁC đơn giá thì là DÒNG RIÊNG, không
      // gộp. Kế toán ở bc-tk (Quản lý phiếu xuất bán VAT) hay tách một dòng
      // thành "N sp có giá" + "1 sp 0đ khuyến mãi" trên cùng bill — hai dòng
      // đó cùng mã hàng, nếu chỉ khoá theo mã thì dòng 0đ bị nuốt, bill in
      // lại thiếu hàng và lệch tổng tiền.
      const unitKey = String(
        item?.unit_name || item?.selectedSaleUnit || item?.unit || "",
      );
      const priceKey = String(
        Number(
          item?.display_price_after_tax ??
            item?.unit_price_after_tax ??
            item?.price ??
            0,
        ) || 0,
      );
      const groupKey = `${identityKey}__u:${unitKey}__p:${priceKey}`;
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
      const effectiveLotDetails =
        itemLotDetails.length > 0
          ? itemLotDetails.map((lot) => ({ ...lot }))
          : itemLotBarcodes.map((barcode) => ({ barcode }));

      if (!groupMap.has(groupKey)) {
        groupMap.set(groupKey, {
          ...item,
          displayKey: `display_${groupKey}`,
          qty: Number(
            item?.qty || item?.quantity || itemLotBarcodes.length || 0,
          ),
          lot_barcodes: [...itemLotBarcodes],
          lot_details: effectiveLotDetails,
          sourceItems: [item],
        });
        groupedItems.push(groupMap.get(groupKey));
        return;
      }

      const groupedItem = groupMap.get(groupKey);
      groupedItem.qty += Number(
        item?.qty || item?.quantity || itemLotBarcodes.length || 0,
      );
      // Gộp hai dòng THẬT SỰ trùng (cùng mã + cùng ĐVT + cùng đơn giá) thì
      // phải cộng dồn cả SL theo ĐVT lẫn tiền của dòng — nếu không, phần hiển
      // thị (getReceiptItemQty ưu tiên unit_quantity, tiền lấy display_*) chỉ
      // giữ số của dòng đầu, dòng sau coi như biến mất khỏi bill.
      groupedItem.unit_quantity =
        Number(groupedItem.unit_quantity || 0) + Number(item?.unit_quantity || 0);
      groupedItem.display_line_total =
        Number(groupedItem.display_line_total || 0) +
        Number(item?.display_line_total || 0);
      groupedItem.display_gross_line_total =
        Number(groupedItem.display_gross_line_total || 0) +
        Number(item?.display_gross_line_total || 0);
      groupedItem.display_discount_amount =
        Number(groupedItem.display_discount_amount || 0) +
        Number(item?.display_discount_amount || 0);
      groupedItem.lot_barcodes =
        groupedItem.lot_barcodes.concat(itemLotBarcodes);
      groupedItem.lot_details =
        groupedItem.lot_details.concat(effectiveLotDetails);
      groupedItem.sourceItems.push(item);
    });

    return groupedItems;
  },

  getReceiptItemUnitRatio: function (item) {
    const ratio = Number(item?.unit_ratio ?? item?.selectedSaleUnitRatio ?? 1);
    return Number.isFinite(ratio) && ratio > 0 ? ratio : 1;
  },

  getReceiptItemQty: function (item) {
    const explicitQty = Number(item?.unit_quantity);
    if (Number.isFinite(explicitQty) && explicitQty > 0) {
      return explicitQty;
    }

    const baseQty = Number(
      item?.qty ||
        item?.quantity ||
        item?.lot_barcodes?.length ||
        item?.lotBarcodes?.length ||
        0,
    );
    const ratio = this.getReceiptItemUnitRatio(item);

    if (!(baseQty > 0)) {
      return 0;
    }

    if (ratio <= 1) {
      return baseQty;
    }

    return baseQty / ratio;
  },

  getReceiptItemUnitName: function (item) {
    return String(
      item?.unit_name || item?.selectedSaleUnit || item?.unit || "",
    ).trim();
  },

  getReceiptItemPriceAfterTax: function (item) {
    const explicitPrice = Number(
      item?.display_price_after_tax ??
        item?.unit_price_after_tax ??
        item?.sale_price_after_tax ??
        0,
    );
    if (Number.isFinite(explicitPrice) && explicitPrice > 0) {
      return explicitPrice;
    }

    const ratio = this.getReceiptItemUnitRatio(item);
    const basePrice = Number(item?.price || 0);
    return Number.isFinite(basePrice) && basePrice > 0
      ? Math.round(basePrice * ratio)
      : 0;
  },

  generateLotDetailsHtml: function (lotDetails, lotBarcodes) {
    const details = Array.isArray(lotDetails) ? lotDetails : [];
    const barcodes = Array.isArray(lotBarcodes) ? lotBarcodes : [];

    if (details.length > 0) {
      return `
        <div>
          ${details
            .map((lot) => {
              const barcodeText = lot?.barcode || lot?.lot_code || "";
              const lotCodeText =
                this.hasDisplayValue(lot?.lot_code) &&
                this.hasDisplayValue(lot?.barcode) &&
                lot.lot_code !== lot.barcode
                  ? ` - Lô: ${lot.lot_code}`
                  : "";
              const lotExpDateText = this.hasDisplayValue(lot?.exp_date)
                ? ` - HSD: ${lot.exp_date}`
                : "";
              return `<div class="r-lot">${barcodeText}${lotCodeText}${lotExpDateText}</div>`;
            })
            .join("")}
        </div>
      `;
    }

    if (barcodes.length > 0) {
      return `
        <div>
          ${barcodes
            .map((barcode) => `<div class="r-lot">${barcode}</div>`)
            .join("")}
        </div>
      `;
    }

    return "";
  },

  generate: function (order, store) {
    const {
      code = "",
      created_at = "",
      customer_name = "Khách lẻ",
      customer_phone = "",
      // Có mã số thuế ⇒ không phải khách lẻ, dù tên là gì (tgs-retail-buyer.js)
      customer_tax_code = "",
      items = [],
      total = 0,
      payment_method = "cash",
      payment_method_label = "",
      payment_receipts = [],
      cashier_name = "",
      customer_cash_given = 0,
      gift_products = [],
      discount = 0,
      points_used = 0,
      loyalty_points_earned = 0,
      selected_rewards = [],
      issued_vouchers = [],
      loyalty_points_after = 0,
      // Ảnh chụp thanh toán lúc bán — xem TGS_POS_Order_Handler::save_payment_snapshot()
      payment_snapshot = null,
    } = order;

    const {
      name: storeName = "",
      phone: storePhone = "",
      website: storeWebsite = "",
      address: storeAddress = "",
      hours: storeHours = "",
      logo: storeLogo = "",
      defaultLogo = "",
    } = store || {};

    const receiptDate = this.formatDateTime(created_at);
    const normalizedStoreLogo = storeLogo || defaultLogo || "";
    const maskedCustomerPhone = this.maskPhone(customer_phone);

    let totalQty = 0;
    let subtotalAmount = 0;
    let grossAmount = 0;
    let taxAmount = 0;
    const taxRates = new Set();

    // Danh sách hàng, cột: Tên hàng | SL | Đơn giá | CK | Thành tiền.
    const groupedItems = this.groupItemsByProduct(items);

    const itemsHtml = groupedItems
      .map((item) => {
        const qty = Number(this.getReceiptItemQty(item) || 0);
        const price = Number(this.getReceiptItemPriceAfterTax(item) || 0);
        const tax = Number(item.tax || 0);
        const discountPercent = Number(item.htsoft_discount || 0);

        // Ưu tiên con số máy chủ đọc thẳng từ phiếu đã lưu — bill in lại thì
        // dữ liệu trong DB mới là bản gốc, không nên tính lại trên trình duyệt.
        // Chỉ tự tính khi thiếu (đơn cũ, hoặc nguồn khác không có các trường
        // display_*).
        const serverGross = Number(item.display_gross_line_total || 0);
        const serverDiscount = Number(item.display_discount_amount || 0);
        const serverNet = Number(item.display_line_total || 0);

        const grossTotal =
          serverGross > 0 ? serverGross : Math.round(qty * price);
        const discountAmount =
          serverGross > 0
            ? Math.max(0, serverDiscount)
            : item.htsoft_discount != null && discountPercent > 0
              ? Math.round(qty * price * (discountPercent / 100))
              : 0;
        const itemTotal =
          serverNet > 0 ? serverNet : Math.max(0, grossTotal - discountAmount);

        totalQty += qty;
        subtotalAmount += itemTotal;
        grossAmount += grossTotal;

        // Giá đã bao gồm VAT nên phần thuế được bóc ngược ra từ thành tiền,
        // không cộng thêm vào tổng.
        if (tax > 0) {
          taxRates.add(tax);
          taxAmount += itemTotal - Math.round(itemTotal / (1 + tax / 100));
        }

        const lotDetailsHtml = this.generateLotDetailsHtml(
          item.lot_details || item.lotDetails,
          item.lot_barcodes || item.lotBarcodes,
        );

        const itemCode = item.sku || item.product_sku || "—";

        return `
          <tr>
            <td class="r-col-name">
              <div class="r-name">${item.name || ""}</div>
              <div class="r-sub">${itemCode}</div>
              ${lotDetailsHtml}
            </td>
            <td class="r-col-qty">${this.formatNumber(qty)}</td>
            <td class="r-col-price">${this.formatNumber(price)}</td>
            <td class="r-col-ck">${discountAmount > 0 ? this.formatNumber(discountAmount) : "0"}</td>
            <td class="r-col-total">${this.formatNumber(itemTotal)}</td>
          </tr>
        `;
      })
      .join("");

    const taxRateLabel = taxRates.size === 1 ? ` (${[...taxRates][0]}%)` : "";

    const normalizedGiftProducts = Array.isArray(gift_products)
      ? gift_products.filter(
          (gift) => !!gift && Number(gift?.quantity || gift?.qty || 0) > 0,
        )
      : [];

    // Quà tặng in THÀNH DÒNG trong bảng hàng, giá 0, không tách khối riêng.
    //
    // Trước đây có một khối "Quà tặng kèm" riêng bên dưới. Nhưng bill in lúc
    // bán lấy hàng từ giỏ — mà quà đã nằm sẵn trong giỏ dưới dạng dòng giá 0 —
    // nên cùng một món quà hiện HAI lần và bị đếm hai lần vào "Số lượng mặt
    // hàng". Gộp về một dòng thì cả hai đường in ra giống nhau và hết đếm trùng.
    const giftRowsHtml = normalizedGiftProducts
      .map((gift) => {
        const giftQty = Number(gift?.quantity || gift?.qty || 0);
        totalQty += giftQty;

        const lotDetailsHtml = this.generateLotDetailsHtml(
          gift.lotDetails || gift.lot_details,
          [],
        );

        return `
          <tr>
            <td class="r-col-name">
              <div class="r-name">${gift.productName || gift.product_name || ""}</div>
              <div class="r-sub">${gift.sku || gift.product_sku || gift.productSku || "—"}</div>
              ${lotDetailsHtml}
            </td>
            <td class="r-col-qty">${this.formatNumber(giftQty)}</td>
            <td class="r-col-price">0</td>
            <td class="r-col-ck">0</td>
            <td class="r-col-total">0</td>
          </tr>
        `;
      })
      .join("");

    // Bill trên 8 dòng hàng (tính cả quà tặng) thì bật kiểu "dài": có vạch ngăn
    // mảnh giữa các dòng và khoảng cách dọc siết lại. Từ 8 trở xuống giữ nguyên.
    const itemsTableClass =
      groupedItems.length + normalizedGiftProducts.length > 8
        ? "r-items r-items--long"
        : "r-items";

    const redeemedRewards = Array.isArray(selected_rewards)
      ? selected_rewards.filter((reward) => !!reward)
      : [];
    const redeemedRewardsHtml =
      this.showLoyaltySections && redeemedRewards.length > 0
        ? `
          <div class="r-block">
            <div class="r-block-title">Quà/Voucher đã đổi điểm</div>
            ${redeemedRewards
              .map(
                (reward) => `
                  <div class="r-row">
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
      this.showLoyaltySections &&
      Array.isArray(issued_vouchers) &&
      issued_vouchers.length > 0
        ? `
          <div class="r-block">
            <div class="r-block-title">Voucher đã phát</div>
            ${issued_vouchers
              .map(
                (voucher) => `
                  <div class="r-row">
                    <span>${voucher.reward_name || "Voucher đổi điểm"}</span>
                    <span class="r-bold">${voucher.code || ""}</span>
                  </div>
                `,
              )
              .join("")}
          </div>
        `
        : "";

    const computedTotal = Math.max(0, subtotalAmount - Number(discount || 0));
    const finalTotal = Number(total || 0) > 0 ? Number(total) : computedTotal;

    // Thuế bóc từ tiền hàng, nhưng phải quy về số tiền khách thực trả: có
    // giảm giá toàn đơn thì phần thuế tương ứng cũng giảm theo.
    if (taxAmount > 0 && subtotalAmount > 0 && finalTotal !== subtotalAmount) {
      taxAmount = Math.round((taxAmount * finalTotal) / subtotalAmount);
    }
    /*
     * CHỈ IN DÒNG CÓ TIỀN.
     *
     * Màn đa hình thức nay bày sẵn mọi hình thức, dòng nào không dùng thì để 0.
     * In cả mấy dòng 0đ ra bill thì khách cầm tờ giấy ghi "Tiền mặt 0 / Thẻ 0 /
     * Voucher 37K 0" — dài thêm mà không nói gì, lại làm người đọc phải dò xem
     * rốt cuộc trả bằng cách nào.
     */
    const paymentRows = (Array.isArray(payment_receipts) ? payment_receipts : []).filter(
      (line) => Number(line?.amount || 0) > 0,
    );

    const paymentLines =
      paymentRows.length > 0
        ? paymentRows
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
    const fallbackPaid = paymentLines.reduce(
      (sum, line) => sum + Number(line?.amount || 0),
      0,
    );
    // Chỉ đơn có thu tiền mặt mới in "Khách thanh toán / Tiền trả lại khách".
    // Đơn chuyển khoản, quét mã thì khách trả đúng số tiền — bill 141.000 mà
    // ghi "khách thanh toán 500.000, trả lại 359.000" là vô nghĩa.
    const isCashPayment = paymentLines.length === 1 && paymentLines.some((line) => {
      const method = String(line?.method || "").toLowerCase();
      const label = String(line?.label || "").toUpperCase();
      return method === "cash" || label.includes("TIỀN MẶT");
    });

    const hasNonCashLine = paymentLines.some((line) => {
      const method = String(line?.method || "").toLowerCase();
      return method && method !== "cash";
    });
    /*
     * ─── ƯU TIÊN SỐ ĐÃ LƯU LÚC BÁN ──────────────────────────────────────
     *
     * Ba dòng cuối bill (tổng phải thu / khách đưa / tiền thối) được chụp lại
     * ngay lúc thu tiền và lưu ở local_ledger_advance_meta.pos_payment. In lại
     * thì đọc thẳng số đó, không dựng ngược từ tổng đơn nữa: giá đổi hay khuyến
     * mãi tính lại cũng không làm bản in lại khác tờ bill khách đang cầm.
     *
     * Đơn cũ chưa có snapshot thì vẫn dựng như trước.
     */
    const snapshotPaid = Number(payment_snapshot?.customer_paid || 0);
    const snapshotChange = Number(payment_snapshot?.change_amount || 0);
    const hasPaymentSnapshot = snapshotPaid > 0;

    const customerPaidAmount = hasPaymentSnapshot
      ? snapshotPaid
      : fallbackPaid > 0 && (paymentLines.length > 1 || hasNonCashLine)
        ? fallbackPaid
        : Number(customer_cash_given || 0) > 0
          ? Number(customer_cash_given || 0)
          : fallbackPaid > 0
            ? fallbackPaid
            : finalTotal;
    const changeToCustomer = hasPaymentSnapshot
      ? Math.max(0, snapshotChange)
      : Math.max(customerPaidAmount - finalTotal, 0);
    const remainingUnpaid = isCashPayment
      ? Math.max(finalTotal - customerPaidAmount, 0)
      : 0;

    // Tiền hàng gốc trừ đi tiền phải thu = tổng giảm giá. Dựng ngược như vậy
    // thì ba dòng trên bill luôn cộng trừ khớp nhau, kể cả khi khoản giảm nằm
    // rải ở từng dòng (cột CK) lẫn giảm theo cả đơn.
    const grossSubtotal = grossAmount > 0 ? grossAmount : subtotalAmount;
    const discountShown = Math.max(0, grossSubtotal - finalTotal);

    const metaRows = [
      { label: "Số hóa đơn", value: code },
      { label: "Ngày giờ", value: receiptDate },
      { label: "NV bán hàng", value: cashier_name },
      {
        /*
         * Khách lẻ thì bill ghi ĐÚNG như hoá đơn gửi cơ quan thuế:
         * "Bán cho người tiêu dùng". "Khách lẻ" chỉ là tên nội bộ của
         * phần mềm — xem tgs-retail-buyer.js.
         *
         * Không nạp được file luật thì giữ nguyên tên đang có, không tự
         * bịa nhãn — thà thiếu còn hơn ghi sai lên giấy tờ.
         */
        label: "Khách hàng",
        value:
          typeof window !== "undefined" && window.tgsIsRetailBuyer
            ? window.tgsBuyerDisplayName(customer_name, customer_tax_code)
            : customer_name && customer_name !== "Khách lẻ"
              ? customer_name
              : customer_phone
                ? "Khách lẻ"
                : "",
      },
      { label: "Số điện thoại", value: maskedCustomerPhone },
    ]
      .filter((row) => this.hasDisplayValue(row.value))
      .map(
        (row) =>
          `<div class="r-meta"><span class="r-meta-label">${row.label}</span><span class="r-meta-value">${row.value}</span></div>`,
      )
      .join("");

    return `
      <div id="receipt-content">
        ${normalizedStoreLogo ? `<div class="receipt-logo"><img src="${normalizedStoreLogo}" alt="Logo" onerror="this.style.display='none'" /></div>` : ""}
        ${storeName ? `<div class="r-store">${storeName}</div>` : ""}
        <div class="r-store-line">${this.hasDisplayValue(storePhone) ? storePhone : this.defaultHotline}  |  ${this.hasDisplayValue(storeWebsite) ? storeWebsite : this.defaultWebsite}</div>
        ${this.hasDisplayValue(storeAddress) ? `<div class="r-store-line">${storeAddress}</div>` : ""}
        ${this.hasDisplayValue(storeHours) ? `<div class="r-store-line">Giờ mở cửa: ${storeHours}</div>` : ""}

        <div class="r-title">PHIẾU BÁN HÀNG <br><span style="font-style: italic; font-weight: 400;">(INVOICE)</span></div>

        ${metaRows}

        <div class="r-div"></div>

        <table class="${itemsTableClass}">
          <thead>
            <tr>
              <th class="r-col-name">Tên hàng</th>
              <th class="r-col-qty">SL</th>
              <th class="r-col-price">Đơn giá</th>
              <th class="r-col-ck">CK</th>
              <th class="r-col-total">Thành tiền</th>
            </tr>
          </thead>
          <tbody>${itemsHtml}${giftRowsHtml}</tbody>
        </table>

        <div class="r-div"></div>

        <div class="r-row"><span>Số lượng mặt hàng</span><span>${this.formatNumber(totalQty)}</span></div>
        <div class="r-row"><span>Tổng tiền hàng</span><span>${this.formatNumber(grossSubtotal)}</span></div>
        ${discountShown > 0 ? `<div class="r-row"><span>Tổng giảm giá</span><span>-${this.formatNumber(discountShown)}</span></div>` : ""}
       

        <div class="r-grand">
          <div class="r-row"><span>TỔNG THANH TOÁN</span><span>${this.formatNumber(finalTotal)}</span></div>
        </div>

        ${paymentLines
          .map(
            (line) =>
              `<div class="r-row"><span>${this.getPaymentMethodText(line.method, line.label)}</span><span>${this.formatNumber(line.amount || 0)}</span></div>`,
          )
          .join("")}
        ${
          isCashPayment
            ? `
          <div class="r-row"><span>Khách thanh toán</span><span>${this.formatNumber(customerPaidAmount)}</span></div>
          <div class="r-row"><span>Tiền trả lại khách</span><span>${this.formatNumber(changeToCustomer)}</span></div>
        `
            : ""
        }
        ${remainingUnpaid > 0 ? `<div class="r-row"><span>Chưa thanh toán</span><span>${this.formatNumber(remainingUnpaid)}</span></div>` : ""}
        ${Number(points_used || 0) > 0 ? `<div class="r-row"><span>Điểm đã dùng</span><span>-${this.formatNumber(points_used)} điểm</span></div>` : ""}
        ${this.showLoyaltySections && Number(loyalty_points_earned || 0) > 0 ? `<div class="r-row"><span>Điểm tích lũy</span><span>+${this.formatNumber(loyalty_points_earned)} điểm</span></div>` : ""}
        ${this.showLoyaltySections && Number(loyalty_points_after || 0) > 0 ? `<div class="r-row"><span>Điểm còn lại sau đơn</span><span>${this.formatNumber(loyalty_points_after)} điểm</span></div>` : ""}

        ${redeemedRewardsHtml}
        ${issuedVouchersHtml}

        <div class="r-div"></div>

        <!-- Chân bill: SĐT hotline và web đặt hàng lấy từ Cài đặt POS (storePhone/
             storeWebsite); shop chưa cấu hình thì lùi về defaultHotline/defaultWebsite. -->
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
            <div>Hotline: ${this.hasDisplayValue(storePhone) ? storePhone : this.defaultHotline}</div>
            <div>Đặt hàng trực tuyến: ${this.hasDisplayValue(storeWebsite) ? storeWebsite : this.defaultWebsite}</div>
          </div>
        </div>
      </div>
    `;
  },

  /**
   * "Da" của bill: typography, bảng hàng, khối tổng kết.
   * Dùng chung cho CẢ xem trên màn hình lẫn in ra giấy, để bản xem trước
   * không bao giờ khác bản in. Mọi rule đều bọc trong #receipt-content nên
   * không đụng gì tới giao diện POS xung quanh.
   */
  /**
   * "Da" của bill: typography, lưới cột, khoảng cách.
   * Dùng chung cho CẢ xem trên màn hình lẫn in ra giấy, để bản xem trước không
   * bao giờ khác bản in. Mọi rule bọc trong #receipt-content nên không đụng
   * tới giao diện POS xung quanh.
   */
  getSkinStyles: function () {
    return `
            /* =================================================================
               BILL 80mm — TỐI GIẢN

               Nguyên tắc: ít đường kẻ, nhiều khoảng trắng, số tiền căn phải
               tuyệt đối, và CHỈ MỘT điểm nhấn duy nhất là dòng tổng thanh toán.

               ĐỔI NHANH SAU KHI IN THỬ (3 dòng --receipt-* ngay dưới):
                 - In ra NHẠT quá   -> --receipt-weight: 700
                 - In ra NHÒE, dính -> giảm --receipt-size
                 - Muốn font khác   -> --receipt-font

               Lưu ý về máy in nhiệt: đầu in tạo chữ bằng cách ĐỐT giấy, chỉ có
               đen hoặc trắng, không có mức xám. Nên bill không dùng màu xám để
               phân cấp (sẽ ra lưới chấm mờ) mà phân cấp bằng cỡ chữ và khoảng
               cách. Cũng vì vậy KHÔNG dùng thanh nền đen chữ trắng cho dòng
               tổng tiền: vùng cháy loang ra nuốt mất nét chữ, con số quan
               trọng nhất lại thành khó đọc nhất, lại tốn nhiệt và mòn đầu in.
               Điểm nhấn được tạo bằng hai đường kẻ đậm + cỡ chữ lớn.
               ================================================================= */
            #receipt-content {
                --receipt-font: "Manrope", sans-serif;
                --receipt-weight: 400;
                --receipt-size: 12.5px;
                --receipt-line: 1px dashed #000;

                font-family: var(--receipt-font);
                font-size: var(--receipt-size);
                font-weight: var(--receipt-weight);
                line-height: 1.35;
                color: #000;
                background: #fff;
                word-break: break-word;
                padding: 14px;
                /* Bề ngang bó đúng khổ giấy 80mm (302px ở 96dpi) để chỗ gãy
                   dòng trên màn hình y hệt trên giấy. Khi in thì
                   getPrintStyles() ghi đè thành 72mm (vùng in thực).

                   zoom PHÓNG TO cả tờ chứ không nới rộng: nới rộng thì tên
                   hàng dài sẽ nằm gọn một dòng trên màn hình nhưng ra giấy lại
                   gãy làm ba — xem một đằng in một nẻo. Phóng to thì mọi tỉ lệ
                   giữ nguyên, chỉ là nhìn rõ hơn. */
                max-width: 302px;
                margin: 0 auto;
                zoom: 1.25;
            }

            #receipt-content * {
                box-sizing: border-box;
            }

            /* ---------- Nguyên tố dùng lại ---------- */

            #receipt-content .r-center { text-align: center; }
            #receipt-content .r-bold { font-weight: 700; }

            /* Đường phân cách: mảnh, đứt nét. Không dùng border dày. */
            #receipt-content .r-div {
                border-top: var(--receipt-line);
                margin: 3mm 0;
            }

            /* Dòng nhãn - giá trị: nhãn trái, số căn phải tuyệt đối. */
            #receipt-content .r-row {
                display: flex;
                justify-content: space-between;
                align-items: baseline;
                gap: 8px;
            }

            #receipt-content .r-row + .r-row {
                margin-top: 1mm;
            }

            /* Khối thông tin đơn: nhãn cột trái, dấu hai chấm thẳng hàng, giá
               trị căn TRÁI. Mấy giá trị này là chữ (mã đơn, ngày giờ, tên
               người) dài ngắn khác nhau — căn phải thì đầu dòng so le, nhìn
               rối. Chỉ TIỀN mới căn phải. */
            #receipt-content .r-meta {
                display: flex;
                gap: 6px;
            }

            #receipt-content .r-meta + .r-meta {
                margin-top: 1mm;
            }

            /* flex + space-between đẩy dấu hai chấm ra mép phải của cột nhãn,
               nhờ vậy chúng thẳng một hàng dọc. Để ::after chạy sát sau chữ
               thì mỗi dòng một vị trí, nhìn so le. */
            #receipt-content .r-meta-label {
                width: 34%;
                flex: none;
                display: flex;
                justify-content: space-between;
            }

            #receipt-content .r-meta-label::after {
                content: ":";
                padding-left: 4px;
            }

            #receipt-content .r-meta-value {
                flex: 1;
                font-weight: 700;
            }

            #receipt-content .r-row > span:last-child {
                text-align: right;
                white-space: nowrap;
                font-weight: 700;
            }

            /* ---------- Đầu bill ---------- */

            #receipt-content .r-store {
                text-align: center;
                font-size: 19px;
                font-weight: 700;
                letter-spacing: 0.01em;
                line-height: 1.2;
                margin-bottom: 1.5mm;
            }

            #receipt-content .r-store-line {
                text-align: center;
                font-size: 11px;
                line-height: 1.35;
            }

            #receipt-content .r-title {
                text-align: center;
                font-size: 15px;
                font-weight: 700;
                letter-spacing: 0.04em;
                margin: 3.5mm 0 3mm;
            }

            /* ---------- Bảng hàng: không viền, chỉ một kẻ dưới tiêu đề ---------- */

            #receipt-content .r-items {
                width: 100%;
                border-collapse: collapse;
                table-layout: fixed;
            }

            /* 10px + letter-spacing nhỏ để CẢ HÀNG TIÊU ĐỀ nằm gọn một dòng.
               "THÀNH TIỀN" mà phải xuống dòng là hàng tiêu đề trông so le ngay. */
            #receipt-content .r-items th {
                font-size: 10px;
                font-weight: 700;
                letter-spacing: 0.02em;
                text-transform: uppercase;
                white-space: nowrap;
                padding-bottom: 1.5mm;
                /* Kẻ đứt nét cho đồng bộ với các đường phân cách khác trên
                   bill — nét liền đậm hơn hẳn, nhìn nặng. */
                border-bottom: var(--receipt-line);
                vertical-align: bottom;
            }

            /* Bill ngắn thì lấy khoảng trắng làm ranh giới giữa các mặt hàng,
               không cần vạch kẻ. */
            #receipt-content .r-items td {
                padding-top: 3mm;
                vertical-align: top;
            }

            #receipt-content .r-items tbody tr:first-child td {
                padding-top: 2mm;
            }

            /* Tên hàng ưu tiên chiều rộng; các cột số căn phải và không xuống
               dòng — "20.000" mà gãy thành "20.00 / 0" là khách đọc ra số khác. */
            /* BA CỘT TIỀN RỘNG BẰNG NHAU. Các số tiền dài gần bằng nhau, cột
               lệch nhau là khoảng cách giữa chúng so le, nhìn rối. Bằng nhau
               thì thành một lưới đều. */
            /* Cột tên hàng nới ra để dòng mã hàng "100861007 • VAT 8%" nằm gọn
               MỘT dòng — bill 50 món tiết kiệm được 50 dòng giấy. */
            #receipt-content .r-col-name { width: 36%; text-align: left; }
            #receipt-content .r-col-qty { width: 7%; text-align: center; }
            #receipt-content .r-col-price { width: 21%; text-align: right; }
            /* CK căn giữa, không căn phải. "CK" chỉ 2 ký tự — căn phải là nó
               nằm sát mép, dính vào "THÀNH TIỀN" bên cạnh trong khi phía
               "ĐƠN GIÁ" hở một khoảng rộng, nhìn ra lệch cột.
               Giá trị cột này phần lớn là 0 hoặc số ngắn nên căn giữa vẫn đều;
               hai cột tiền chính (Đơn giá, Thành tiền) vẫn căn phải tuyệt đối. */
            #receipt-content .r-col-ck { width: 14%; text-align: center; }
            #receipt-content .r-col-total { width: 22%; text-align: right; }

            /* Nới khoảng cách giữa các cột cho thoáng, không để tiêu đề dính nhau. */
            #receipt-content .r-items th,
            #receipt-content .r-items td {
                padding-left: 4px;
            }

            /* nowrap CHỈ cho ô dữ liệu — số tiền gãy dòng là đọc ra số khác.
               Ô tiêu đề phải được xuống dòng, nếu không "THÀNH TIỀN" tràn ra
               lấn sang cột CK, đúng cái làm hàng tiêu đề nhìn dính và lệch. */
            #receipt-content .r-items td.r-col-qty,
            #receipt-content .r-items td.r-col-price,
            #receipt-content .r-items td.r-col-ck,
            #receipt-content .r-items td.r-col-total {
                white-space: nowrap;
                font-size: 11.5px;
            }

            /* Mã hàng / lô nhỏ hơn tên hàng một bậc: vừa tạo phân cấp, vừa đủ
               hẹp để "100861007 • VAT 8%" nằm gọn một dòng. */
            #receipt-content .r-sub,
            #receipt-content .r-lot {
                font-size: 10px;
                font-weight: 400;
                line-height: 1.3;
            }

            /* Tên hàng in đậm để dò nhanh khi bill dài.
               KHÔNG thụt đầu dòng treo: từng thử cho các dòng gãy lùi vào 7px,
               nhưng dòng mã hàng ngay dưới vẫn ở mép nên mép trái thành zíc
               zắc 0 -> 7 -> 7 -> 0, nhìn ra lệch. Để tất cả thẳng một đường
               thì khối tên hàng có mép trái sạch; phân biệt mặt hàng mới đã có
               chữ đậm, và vạch ngăn khi bill dài. */
            #receipt-content .r-name {
                font-size: 11px;
                font-weight: 700;
                line-height: 1.3;
            }

            /* ---- Hóa đơn dài (trên 8 mặt hàng) ----
               Chỉ khi đó mới kẻ vạch ngăn giữa các dòng: bill ít hàng thì
               khoảng trắng là đủ, thêm vạch chỉ làm rối. Đồng thời siết
               khoảng cách dọc lại vì đã có vạch làm ranh giới — đỡ tốn giấy
               khi khách mua 30-50 món. */
            #receipt-content .r-items--long tbody td {
                padding-top: 1.5mm;
                padding-bottom: 1.5mm;
            }

            #receipt-content .r-items--long tbody tr + tr td {
                border-top: 1px dashed #000;
            }

            /* ---------- Tổng thanh toán: điểm nhấn duy nhất ---------- */

            #receipt-content .r-grand {
                border-top: 2px solid #000;
                border-bottom: 2px solid #000;
                padding: 2.5mm 0;
                margin: 3mm 0;
            }

            #receipt-content .r-grand .r-row > span:first-child {
                font-size: 14px;
                font-weight: 700;
                letter-spacing: 0.03em;
            }

            #receipt-content .r-grand .r-row > span:last-child {
                font-size: 19px;
                font-weight: 700;
            }

            /* ---------- Chân bill ---------- */

            #receipt-content .r-foot {
                text-align: center;
                font-size: 10.5px;
                line-height: 1.4;
                font-style: italic;
            }

            /* Chân bill chia thành từng cụm, cách nhau một khoảng trắng —
               dễ đọc hơn là 6 dòng chữ nhỏ dính liền nhau. */
            #receipt-content .r-foot-group + .r-foot-group {
                margin-top: 2.5mm;
            }

            #receipt-content .r-foot-code {
                font-size: 11px;
                font-weight: 700;
                letter-spacing: 0.08em;
                margin-top: 2.5mm;
            }

            // #receipt-content .r-thanks {
            //     font-size: 12.5px;
            //     font-weight: 700;
            // }

            /* ---------- Khối phụ (quà tặng, voucher) ---------- */

            #receipt-content .r-block {
                margin-top: 3mm;
            }

            #receipt-content .r-block-title {
                font-weight: 700;
                margin-bottom: 1mm;
            }

            /* ---------- Logo ---------- */

            #receipt-content .receipt-logo {
                text-align: center;
                margin-bottom: 2.5mm;
            }

            #receipt-content .receipt-logo img {
                display: block;
                margin: 0 auto;
                max-width: 104px;
                max-height: 44px;
                height: auto;
                object-fit: contain;
            }

            /* =================================================================
               TIẾT KIỆM GIẤY (03/10/2026) — các rule dưới đây GHI ĐÈ phần trên.
               Muốn quay về bill cũ: xoá nguyên khối này.

               Bill cũ tốn giấy nhất ở bảng hàng: cột tên chỉ rộng 36% nên tên
               hàng gãy 3 dòng + 1 dòng mã = 4 dòng mỗi món. Giờ mỗi món còn
               2 dòng:
                   dòng 1: TÊN HÀNG (chạy hết bề ngang bill)
                   dòng 2: mã hàng | SL | đơn giá | CK | thành tiền
               Làm bằng CSS grid ngay trên <tr>, KHÔNG đổi HTML — nên bill lúc
               bán, bill in lại và trang tra cứu đều đổi theo cùng lúc.
               ================================================================= */
            #receipt-content {
                --receipt-size: 11.5px;
                line-height: 1.25;
            }
            #receipt-content .r-div { margin: 1.5mm 0; }
            #receipt-content .r-row + .r-row,
            #receipt-content .r-meta + .r-meta { margin-top: 0.4mm; }
            #receipt-content .r-store { font-size: 17px; margin-bottom: 0.5mm; }
            #receipt-content .r-store-line { font-size: 10.5px; line-height: 1.25; }
            #receipt-content .r-title { font-size: 14px; margin: 2mm 0 1.5mm; }

            #receipt-content .r-items,
            #receipt-content .r-items thead,
            #receipt-content .r-items tbody {
                display: block;
                width: 100%;
            }
            #receipt-content .r-items tr {
                display: grid;
                grid-template-columns: 36% 7% 21% 14% 22%;
            }
            #receipt-content .r-items th,
            #receipt-content .r-items td {
                display: block;
                width: auto;
                min-width: 0;
            }
            #receipt-content .r-items th { padding-bottom: 1mm; }
            #receipt-content .r-items td,
            #receipt-content .r-items tbody tr:first-child td,
            #receipt-content .r-items--long tbody td {
                padding-top: 0;
                padding-bottom: 0;
            }
            /* Khoảng cách giữa các món đặt ở <tr> (ô tên đã "tan" vào lưới). */
            #receipt-content .r-items tbody tr { padding-top: 1.3mm; }
            #receipt-content .r-items td.r-col-name { display: contents; }
            #receipt-content .r-items td.r-col-name > * { grid-column: 1 / -1; }
            #receipt-content .r-items td.r-col-name > .r-name { grid-row: 1; }
            #receipt-content .r-items td.r-col-name > .r-sub {
                grid-column: 1;
                grid-row: 2;
                align-self: center;
            }
            #receipt-content .r-items td.r-col-qty { grid-column: 2; grid-row: 2; }
            #receipt-content .r-items td.r-col-price { grid-column: 3; grid-row: 2; }
            #receipt-content .r-items td.r-col-ck { grid-column: 4; grid-row: 2; }
            #receipt-content .r-items td.r-col-total { grid-column: 5; grid-row: 2; }
            /* Bill dài: vạch ngăn nằm ở <tr>, không ở từng ô. */
            #receipt-content .r-items--long tbody tr + tr td { border-top: 0; }
            #receipt-content .r-items--long tbody tr { padding-top: 0.8mm; padding-bottom: 0.8mm; }
            #receipt-content .r-items--long tbody tr + tr { border-top: 1px dashed #000; }

            #receipt-content .r-grand { padding: 1.5mm 0; margin: 1.5mm 0; }
            #receipt-content .r-grand .r-row > span:first-child { font-size: 13px; }
            #receipt-content .r-grand .r-row > span:last-child { font-size: 17px; }
            #receipt-content .r-foot { font-size: 10px; line-height: 1.3; }
            #receipt-content .r-foot-group + .r-foot-group { margin-top: 1mm; }
            #receipt-content .r-foot-code { margin-top: 1mm; }
            #receipt-content .r-block { margin-top: 1.5mm; }
        `;
  },

  getPrintStyles: function () {
    return `
            ${this.getSkinStyles()}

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

            body > * {
                width: 100%;
            }

            .receipt-print-root {
                width: 80mm !important;
                max-width: 80mm !important;
            }

            /* Giấy 80mm nhưng vùng in thực của hầu hết máy chỉ 72mm. Để nội
               dung đúng 72mm và căn giữa thì không máy nào cắt mất mép chữ. */
            #receipt-content {
                width: 72mm !important;
                max-width: 72mm !important;
                margin: 0 auto !important;
                padding: 2mm 0 4mm !important;
                /* Tắt phóng to của bản xem trên màn hình — ra giấy phải đúng
                   kích thước thật, không nhân thêm hệ số nào. */
                zoom: 1 !important;
                overflow: visible !important;
                page-break-inside: avoid !important;
                break-inside: avoid !important;
                -webkit-font-smoothing: none;
                text-rendering: geometricPrecision;
            }

            /* Logo in nhiệt ra một mảng chấm xám nhòe, không đọc được thương
               hiệu mà còn tốn ~15mm giấy. Bill giấy dùng tên cửa hàng chữ to
               thay cho logo; logo vẫn hiện bình thường trên màn hình.
               Muốn in cả logo: xóa khối này. */
            #receipt-content .receipt-logo {
                display: none !important;
            }

            /* Không để bảng hàng bị ngắt giữa chừng khi cuộn giấy sang trang. */
            #receipt-content tr {
                page-break-inside: avoid;
                break-inside: avoid;
            }

            @media print {
                html,
                body {
                    width: 80mm !important;
                    max-width: 80mm !important;
                }

                #receipt-content {
                    min-height: auto !important;
                }
            }
        `;
  },

  /**
   * Nạp "da" bill vào trang đang mở, để modal xem hóa đơn trên POS và trang
   * Đơn hàng hiển thị đúng như lúc in. Chỉ nạp một lần cho mỗi trang.
   */
  ensureScreenStyles: function () {
    if (typeof document === "undefined") return;
    if (document.getElementById("tgs-receipt-skin")) return;

    const style = document.createElement("style");
    style.id = "tgs-receipt-skin";
    style.textContent = this.getSkinStyles();
    document.head.appendChild(style);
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
                ${this.getFontLinkTag()}
            </head>
            <body style="font-family: Manrope, sans-serif; padding: 16px;">Đang chuẩn bị hóa đơn...</body>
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
                ${this.getFontLinkTag()}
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

  waitForPrintCompletion: function (printWindow, timeoutMs = 15000) {
    return new Promise((resolve) => {
      if (!printWindow || printWindow.closed) {
        resolve();
        return;
      }

      let finished = false;
      let timeoutId = null;

      const finish = () => {
        if (finished) {
          return;
        }

        finished = true;
        if (timeoutId) {
          clearTimeout(timeoutId);
        }
        resolve();
      };

      timeoutId = setTimeout(finish, timeoutMs);

      if (typeof printWindow.addEventListener === "function") {
        printWindow.addEventListener("afterprint", finish, { once: true });
      } else {
        printWindow.onafterprint = finish;
      }

      // Một số trình duyệt không bắn afterprint ổn định; khi hộp thoại in đóng,
      // focus thường quay lại cửa sổ POS.
      if (
        typeof window !== "undefined" &&
        typeof window.addEventListener === "function"
      ) {
        const onFocus = () => {
          window.removeEventListener("focus", onFocus);
          setTimeout(finish, 120);
        };
        window.addEventListener("focus", onFocus, { once: true });
      }
    });
  },

  /**
   * IN NGAY TRONG CỬA SỔ POS bằng một khung ẩn — KHÔNG mở cửa sổ riêng.
   *
   * Cửa sổ in riêng (cách cũ) hay nằm khuất sau màn bán hàng / dưới thanh
   * taskbar khi POS chạy dạng ứng dụng cài đặt: nhân viên không thấy hộp thoại
   * in, màn hình cứ quay "Đang xử lý". Khung ẩn thì hộp thoại in luôn hiện đè
   * lên chính màn POS, trình duyệt nào cũng vậy, và không bị chặn popup.
   *
   * Không chờ phông chữ từ mạng quá READY_MS: mạng shop yếu vẫn in được ngay
   * (chữ dùng phông dự phòng của máy).
   */
  printHtmlInFrame: function (content, options = {}) {
    const READY_MS = 1500;
    const doneMs = Number(options.printCompletionTimeoutMs || 60000);

    // Dọn khung của lần in trước (lần trước có thể kết thúc vì hết giờ chờ).
    document.querySelectorAll("iframe.tgs-print-frame").forEach((old) => {
      old.remove();
    });

    return new Promise((resolve) => {
      const frame = document.createElement("iframe");
      frame.className = "tgs-print-frame";
      frame.setAttribute("aria-hidden", "true");
      frame.setAttribute("tabindex", "-1");
      // Không dùng display:none — Firefox không in được khung bị ẩn kiểu đó.
      frame.style.cssText =
        "position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden;";
      // Máy đang phóng cỡ chữ POS (zoom trên <html>): khử lại để bill in đúng cỡ.
      try {
        const pageZoom = parseFloat(
          window.getComputedStyle(document.documentElement).zoom,
        );
        if (pageZoom && pageZoom !== 1) {
          frame.style.zoom = String(1 / pageZoom);
        }
      } catch (e) {
        /* không có zoom thì thôi */
      }
      document.body.appendChild(frame);

      const win = frame.contentWindow;
      if (!win) {
        frame.remove();
        resolve(false);
        return;
      }

      this.renderPrintWindow(win, content, options);

      const tReady = performance.now();
      const ready = Promise.race([
        this.waitForPrintFrameReady(win),
        new Promise((r) => setTimeout(r, READY_MS)),
      ]);

      ready.then(() => {
        let finished = false;
        let timeoutId = null;
        const finish = (removeFrame) => {
          if (finished) return;
          finished = true;
          if (timeoutId) clearTimeout(timeoutId);
          // Hết giờ chờ mà hộp thoại in còn mở thì GIỮ khung (gỡ là huỷ lệnh in);
          // lần in sau sẽ dọn.
          if (removeFrame) setTimeout(() => frame.remove(), 800);
          resolve(true);
        };

        timeoutId = setTimeout(() => finish(false), doneMs);
        // Đăng ký trước print(): in thẳng (kiosk) có thể bắn afterprint ngay.
        win.addEventListener("afterprint", () => finish(true), { once: true });

        try {
          if (typeof options.onBeforePrint === "function") {
            options.onBeforePrint(Math.round(performance.now() - tReady));
          }
          win.focus();
          win.print();
        } catch (error) {
          console.error("[POS] Không gọi được lệnh in:", error);
          if (timeoutId) clearTimeout(timeoutId);
          finished = true;
          frame.remove();
          resolve(false);
        }
      });
    });
  },

  /**
   * Khung in ẩn đã sẵn sàng: trang nạp xong, ảnh (logo) xong, phông chữ xong.
   *
   * KHÔNG dùng requestAnimationFrame như waitForPrintWindowReady: khung ẩn
   * không được trình duyệt vẽ nên rAF không chạy — lần in nào cũng sẽ ngồi chờ
   * hết giờ giới hạn.
   */
  waitForPrintFrameReady: async function (win) {
    const doc = win.document;
    if (doc.readyState !== "complete") {
      await new Promise((r) => win.addEventListener("load", r, { once: true }));
    }
    await Promise.all(
      Array.from(doc.images || []).map((img) =>
        img.complete
          ? null
          : new Promise((r) => {
            img.addEventListener("load", r, { once: true });
            img.addEventListener("error", r, { once: true });
          }),
      ),
    );
    // Phông đặt tại máy chủ mình, trang POS đã nạp sẵn → lấy từ bộ nhớ đệm.
    // Gọi nạp chủ động (chữ thường + chữ có dấu tiếng Việt) để bill không ra
    // bằng phông dự phòng.
    if (doc.fonts && typeof doc.fonts.load === "function") {
      try {
        await Promise.all([
          doc.fonts.load('400 12px "Manrope"', "aạ"),
          doc.fonts.load('700 12px "Manrope"', "aạ"),
        ]);
      } catch (e) {
        /* thiếu phông thì in bằng phông máy */
      }
    }
  },

  printHtmlContent: async function (content, options = {}) {
    // Mặc định in trong khung ẩn. Chỉ còn dùng cửa sổ riêng khi nơi gọi tự
    // đưa sẵn cửa sổ (mã cũ).
    if (!options.printWindow) {
      return this.printHtmlInFrame(content, options);
    }

    const printWindow = options.printWindow;
    if (!printWindow) {
      return false;
    }

    this.renderPrintWindow(printWindow, content, options);
    await this.waitForPrintWindowReady(printWindow);

    if (options.closeAfterPrint !== false || typeof options.onAfterPrint === "function") {
      printWindow.addEventListener("afterprint", function () {
        if (!printWindow.closed) {
          printWindow.close();
        }
        if (typeof options.onAfterPrint === "function") {
          options.onAfterPrint();
        }
      }, { once: true });
    }

    if (typeof printWindow.focus === "function") {
      printWindow.focus();
    }

    // Register before print(): synchronous/kiosk printing can fire afterprint
    // before print() returns.
    const completion = options.waitForPrintCompletion
      ? this.waitForPrintCompletion(
        printWindow,
        Number(options.printCompletionTimeoutMs || 15000),
      )
      : null;
    printWindow.print();
    if (completion) await completion;

    return true;
  },
};

// Bill xem trên màn hình và bill in ra giấy dùng chung một bộ style, nạp ngay
// khi script chạy để modal hóa đơn không bị "trần" mất định dạng.
if (typeof document !== "undefined") {
  if (document.readyState === "loading") {
    document.addEventListener(
      "DOMContentLoaded",
      () => window.TGSReceiptTemplate.ensureScreenStyles(),
      { once: true },
    );
  } else {
    window.TGSReceiptTemplate.ensureScreenStyles();
  }
}
