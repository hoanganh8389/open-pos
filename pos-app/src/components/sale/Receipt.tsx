import type { CartLine } from '@/stores/cart-store';
import type { Customer } from '@/api/customers';
import type { OrderDetail, SaveOrderResult } from '@/api/orders';
import { getBootConfig } from '@/lib/ajax';

/* ----------------------------------------------------------------------------
 * Receipt — rendered to a printable HTML document.
 * Visual style: monospace, dashed/solid black borders, clear sections.
 * Used by CheckoutModal SuccessView (print after save_order).
 * ------------------------------------------------------------------------- */

export interface ReceiptInput {
  result: SaveOrderResult;
  lines: CartLine[];
  customer: Customer | null;
  total: number;
  cashGiven?: number;
  change?: number;
  receiptNo: string;
  paymentMethod: string;
  paymentMethodLabel?: string;
}

const fmt = (n: number) => Number(n || 0).toLocaleString('vi-VN');

function maskPhone(phone: string): string {
  const s = String(phone ?? '').trim();
  if (!s) return '';
  if (s.length <= 4) return s;
  return '*'.repeat(s.length - 4) + s.slice(-4);
}

function nowVN(): string {
  const d = new Date();
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
}

interface GroupedLine {
  productId: number;
  parentName: string;
  variants: CartLine[];
  qty: number;
  amount: number;
}

function groupByProduct(lines: CartLine[]): GroupedLine[] {
  const map = new Map<number, GroupedLine>();
  for (const l of lines) {
    const key = l.parentProductId ?? l.productId;
    let g = map.get(key);
    if (!g) {
      g = {
        productId: key,
        parentName: l.parentName ?? l.name,
        variants: [],
        qty: 0,
        amount: 0,
      };
      map.set(key, g);
    }
    g.variants.push(l);
    g.qty += l.qty;
    g.amount += l.qty * l.price;
  }
  return Array.from(map.values());
}

function buildReceiptHtml(input: ReceiptInput): string {
  const { store } = getBootConfig();
  const cashier = getBootConfig().currentUser?.name ?? '';
  const groups = groupByProduct(input.lines);
  const totalQty = input.lines.reduce((s, l) => s + l.qty, 0);

  const customerName = input.customer?.name ?? '';
  const customerPhone = input.customer?.phone ?? '';

  const paymentReceipts = (input.result.payment_receipts ?? []) as Array<{
    label?: string;
    method?: string;
    amount?: number | string;
  }>;
  const paymentLines =
    paymentReceipts.length > 0
      ? paymentReceipts.map((p) => ({
          label: String(p.label ?? p.method ?? '').toUpperCase() || 'TIỀN MẶT',
          amount: Number(p.amount ?? 0),
        }))
      : [
          {
            label: (input.paymentMethodLabel || input.paymentMethod || 'cash').toUpperCase(),
            amount: input.total,
          },
        ];

  const itemsHtml = groups
    .map((g) => {
      // Sub-group variants by (productId | price) so identical SKU/giá gộp lại
      type Sub = {
        key: string;
        productId: number;
        price: number;
        qty: number;
        isTracking: boolean;
        variants: CartLine[];
      };
      const subMap = new Map<string, Sub>();
      for (const v of g.variants) {
        const key = `${v.productId}|${v.price}`;
        let s = subMap.get(key);
        if (!s) {
          s = {
            key,
            productId: v.productId,
            price: v.price,
            qty: 0,
            isTracking: !!v.isTracking,
            variants: [],
          };
          subMap.set(key, s);
        }
        s.qty += v.qty;
        s.isTracking = s.isTracking || !!v.isTracking;
        s.variants.push(v);
      }

      const isMeaningfulHsd = (s?: string) => {
        const t = String(s ?? '').trim();
        return !!t && t !== '—' && t.toLowerCase() !== 'null';
      };

      const subRows = Array.from(subMap.values())
        .map((s) => {
          const lineTotal = s.qty * s.price;
          const detail = s.isTracking
            ? s.variants
                .map((v) => {
                  const code = v.lotBarcode ?? v.lotCode ?? '';
                  const hsd = isMeaningfulHsd(v.expDate) ? ' · HSD: ' + escapeHtml(v.expDate!) : '';
                  return code ? `<div class="lot">${escapeHtml(code)}${hsd}</div>` : '';
                })
                .filter(Boolean)
                .join('')
            : '';
          return `
            <tr class="variant">
              <td class="qty">${s.qty}</td>
              <td class="price">${fmt(s.price)}</td>
              <td class="amount">${fmt(lineTotal)}</td>
            </tr>
            ${detail ? `<tr><td colspan="3" class="lot-row">${detail}</td></tr>` : ''}`;
        })
        .join('');

      return `
        <tr class="product">
          <td colspan="3"><div class="pname">${escapeHtml(g.parentName)}</div></td>
        </tr>
        ${subRows}
        <tr class="ptotal"><td colspan="2">SL ${g.qty}</td><td class="amount">${fmt(g.amount)}</td></tr>
      `;
    })
    .join('');

  const promotions = (input.result.applied_promotions ?? []) as Array<{
    name?: string;
    type?: string;
    calculated_result?: { discount_amount?: number };
    discount_amount?: number;
  }>;
  const visiblePromos = promotions.filter((p) => p.type !== 'loyalty_points');

  const promotionsHtml = visiblePromos.length
    ? `
      <div class="section">
        <div class="section-title">KHUYẾN MÃI</div>
        ${visiblePromos
          .map((p) => {
            const d = Number(p.calculated_result?.discount_amount ?? p.discount_amount ?? 0);
            return `<div class="row"><span>${escapeHtml(p.name ?? '')}</span><span>${
              d > 0 ? '-' + fmt(d) : 'Đã áp dụng'
            }</span></div>`;
          })
          .join('')}
      </div>
    `
    : '';

  const issuedVouchers = (input.result.issued_vouchers ?? []) as Array<{
    reward_name?: string;
    code?: string;
  }>;
  const vouchersHtml = issuedVouchers.length
    ? `
      <div class="section">
        <div class="section-title">VOUCHER ĐÃ PHÁT</div>
        ${issuedVouchers
          .map(
            (v) =>
              `<div class="row"><span>${escapeHtml(v.reward_name ?? 'Voucher')}</span><span class="bold">${escapeHtml(v.code ?? '')}</span></div>`,
          )
          .join('')}
      </div>
    `
    : '';

  return `<!doctype html>
<html lang="vi"><head>
<meta charset="utf-8">
<title>${escapeHtml(input.receiptNo)}</title>
<style>
  @page { size: 80mm auto; margin: 4mm; }
  * { box-sizing: border-box; }
  body {
    font-family: 'Consolas', 'Courier New', monospace;
    color: #000;
    background: #fff;
    margin: 0;
    padding: 8px;
    font-size: 12px;
    line-height: 1.35;
  }
  .receipt {
    max-width: 320px;
    margin: 0 auto;
    padding: 10px;
  }
  .header { text-align: center; margin-bottom: 6px; }
  .header img { max-height: 40px; margin-bottom: 4px; }
  .store-name { font-size: 15px; font-weight: 700; text-transform: uppercase; }
  .store-meta { font-size: 11px; }
  .section {
    border: 1px solid #000;
    padding: 6px 8px;
    margin-top: 6px;
  }
  .section-title {
    font-weight: 700;
    text-transform: uppercase;
    font-size: 11px;
    border-bottom: 1px dashed #000;
    margin: -6px -8px 6px -8px;
    padding: 4px 8px;
    background: #f3f3f3;
  }
  .row { display: flex; justify-content: space-between; gap: 8px; }
  .row + .row { margin-top: 2px; }
  .bold { font-weight: 700; }
  .right { text-align: right; }
  table.items { width: 100%; border-collapse: collapse; }
  table.items td { padding: 1px 0; vertical-align: top; }
  tr.product td { padding-top: 4px; border-top: 1px dashed #000; }
  tr.product:first-child td { border-top: 0; padding-top: 0; }
  .pname { font-weight: 700; text-transform: uppercase; }
  tr.variant .qty { width: 30px; }
  tr.variant .price { text-align: right; width: 80px; padding-right: 8px; }
  tr.variant .amount { text-align: right; font-weight: 600; }
  tr.ptotal td { padding-top: 2px; font-size: 11px; color: #333; }
  tr.ptotal .amount { text-align: right; font-weight: 700; color: #000; }
  .lot-row { padding-bottom: 2px !important; }
  .lot { font-size: 10.5px; color: #555; padding-left: 8px; border-left: 2px solid #ccc; }
  .totals { border: 2px solid #000; padding: 6px 8px; margin-top: 6px; }
  .totals .grand { font-size: 15px; font-weight: 800; }
  .footer { text-align: center; margin-top: 8px; font-size: 10.5px; }
  .vat-note { text-align: center; font-weight: 700; margin-top: 6px; font-size: 10.5px; }
  .meta-block { font-size: 11px; margin-top: 6px; }
  .meta-block .row { gap: 4px; }
  @media print {
    body { padding: 0; }
    .no-print { display: none !important; }
  }
  .actions { text-align: center; margin: 12px 0 4px; }
  .actions button {
    padding: 8px 16px; font-size: 13px; cursor: pointer;
    background: #059669; color: #fff; border: 0; border-radius: 4px; margin: 0 4px;
  }
  .actions button.secondary { background: #444; }
</style>
</head>
<body>
  <div class="actions no-print">
    <button onclick="window.print()">In hóa đơn</button>
    <button class="secondary" onclick="window.close()">Đóng</button>
  </div>
  <div class="receipt">
    <div class="header">
      ${store?.logo ? `<img src="${escapeAttr(store.logo)}" alt="" onerror="this.style.display='none'">` : ''}
      ${store?.name ? `<div class="store-name">${escapeHtml(store.name)}</div>` : ''}
      ${
        store?.phone || store?.website
          ? `<div class="store-meta">${escapeHtml(store?.phone ?? '')}${
              store?.phone && store?.website ? ' - ' : ''
            }${escapeHtml(store?.website ?? '')}</div>`
          : ''
      }
      ${store?.hours ? `<div class="store-meta">Giờ mở cửa: ${escapeHtml(store.hours)}</div>` : ''}
      ${store?.address ? `<div class="store-meta">${escapeHtml(store.address)}</div>` : ''}
    </div>

    ${
      customerName || customerPhone
        ? `<div class="section">
            <div class="section-title">KHÁCH HÀNG</div>
            ${customerName ? `<div class="row"><span>Tên</span><span>${escapeHtml(customerName)}</span></div>` : ''}
            ${customerPhone ? `<div class="row"><span>SĐT</span><span>${escapeHtml(maskPhone(customerPhone))}</span></div>` : ''}
          </div>`
        : ''
    }

    <div class="section">
      <div class="section-title">SẢN PHẨM</div>
      <table class="items">
        <tbody>${itemsHtml}</tbody>
      </table>
    </div>

    ${promotionsHtml}
    ${vouchersHtml}

    <div class="totals">
      <div class="row"><span>Số mặt hàng</span><span class="bold">${totalQty}</span></div>
      <div class="row"><span>Tạm tính</span><span>${fmt(input.lines.reduce((s, l) => s + l.qty * l.price, 0))}</span></div>
      <div class="row grand"><span>TỔNG THANH TOÁN</span><span>${fmt(input.total)}</span></div>
    </div>

    <div class="section">
      <div class="section-title">THANH TOÁN</div>
      ${paymentLines
        .map(
          (p) =>
            `<div class="row"><span>${escapeHtml(p.label)}</span><span>${fmt(p.amount)}</span></div>`,
        )
        .join('')}
      ${
        input.paymentMethod === 'cash' && typeof input.cashGiven === 'number'
          ? `<div class="row"><span>Khách đưa</span><span>${fmt(input.cashGiven)}</span></div>
             <div class="row"><span>Tiền thừa</span><span class="bold">${fmt(input.change ?? 0)}</span></div>`
          : ''
      }
    </div>

    <div class="vat-note">GIÁ ĐÃ BAO GỒM THUẾ GTGT</div>

    <div class="meta-block">
      <div class="row"><span>Thu ngân</span><span>${escapeHtml(cashier)}</span></div>
      ${
        input.receiptNo && input.receiptNo !== input.result.sale_code
          ? `<div class="row"><span>Số HĐ</span><span class="bold">${escapeHtml(input.receiptNo)}</span></div>`
          : ''
      }
      <div class="row"><span>Mã đơn</span><span class="bold">${escapeHtml(input.result.sale_code)}</span></div>
      <div class="row"><span>Thời gian</span><span>${escapeHtml(nowVN())}</span></div>
    </div>

    <div class="footer">
      Vui lòng giữ lại phiếu để có thể đổi/trả hàng trong thời hạn quy định tại quầy dịch vụ khách hàng.
      <br><br>
      <strong>CẢM ƠN QUÝ KHÁCH!</strong>
    </div>
  </div>
  <script>
    // Auto-trigger print after the document loads (one-shot).
    window.addEventListener('load', function () {
      setTimeout(function () { try { window.print(); } catch (e) {} }, 250);
    });
  </script>
</body></html>`;
}

function escapeHtml(s: string | undefined): string {
  return String(s ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function escapeAttr(s: string): string {
  return escapeHtml(s);
}

/** Open a new window/tab and stream receipt HTML for printing. */
export function printReceipt(input: ReceiptInput): void {
  const html = buildReceiptHtml(input);
  openReceiptWindow(html);
}

function openReceiptWindow(html: string): void {
  const win = window.open('', '_blank', 'width=420,height=720');
  if (!win) {
    // Popup blocked — fall back to inline iframe (still triggers print).
    const iframe = document.createElement('iframe');
    iframe.style.position = 'fixed';
    iframe.style.right = '0';
    iframe.style.bottom = '0';
    iframe.style.width = '0';
    iframe.style.height = '0';
    iframe.style.border = '0';
    document.body.appendChild(iframe);
    const doc = iframe.contentWindow?.document;
    if (doc) {
      doc.open();
      doc.write(html);
      doc.close();
    }
    setTimeout(() => {
      try {
        iframe.contentWindow?.focus();
        iframe.contentWindow?.print();
      } catch {
        /* ignore */
      }
      setTimeout(() => iframe.remove(), 1000);
    }, 400);
    return;
  }
  win.document.open();
  win.document.write(html);
  win.document.close();
  win.focus();
}

/* ----------------------------------------------------------------------------
 * Adapt OrderDetail (from get_order_detail) → ReceiptInput shape so we can
 * reuse buildReceiptHtml. Each item with multiple lot_details becomes N
 * tracking lines (qty=1 each) for the same SKU.
 * ------------------------------------------------------------------------- */

export function orderDetailToReceiptInput(detail: OrderDetail): ReceiptInput {
  const lines: CartLine[] = [];
  detail.items.forEach((item, idx) => {
    const baseProductId = idx + 1; // synthetic id (no real product id in detail)
    const tracking = (item.lot_details ?? []).filter((l) => !!l.barcode);
    if (tracking.length > 0) {
      // One line per identifier (qty 1)
      tracking.forEach((lot, k) => {
        lines.push({
          productId: baseProductId * 1000 + k,
          name: item.name,
          parentName: item.name,
          parentProductId: baseProductId,
          qty: 1,
          price: item.price,
          isTracking: true,
          lotBarcode: lot.barcode,
          lotCode: lot.lot_code || undefined,
          expDate: lot.exp_date || undefined,
          image: '',
        } as CartLine);
      });
      // If qty > tracking count, fill remainder as plain
      const remainder = item.qty - tracking.length;
      if (remainder > 0) {
        lines.push({
          productId: baseProductId,
          name: item.name,
          parentName: item.name,
          qty: remainder,
          price: item.price,
          isTracking: false,
          image: '',
        } as CartLine);
      }
    } else {
      lines.push({
        productId: baseProductId,
        name: item.name,
        parentName: item.name,
        qty: item.qty,
        price: item.price,
        isTracking: false,
        image: '',
      } as CartLine);
    }
  });

  const customer: Customer | null =
    detail.customer_name && detail.customer_name !== 'Khách lẻ'
      ? ({
          id: '0',
          name: detail.customer_name,
          address: '',
          phone: detail.customer_phone,
          email: '',
          baby_birthdate: '',
          is_tgs_customer: false,
          tgs_person_id: 0,
          user_login: detail.user_login,
          loyalty_points: 0,
          order_count: 0,
        } as Customer)
      : null;

  // Synthesize a SaveOrderResult-like object (only fields read by Receipt).
  const result = {
    sale_code: detail.code,
    payment_method: detail.payment_method,
    payment_method_label: detail.payment_method_label,
    payment_receipts: detail.payment_receipts,
    applied_promotions: detail.applied_promotions,
    issued_vouchers: detail.issued_vouchers,
    points_earned: detail.loyalty_points_earned,
    points_used: detail.points_used,
    loyalty_points_after: detail.loyalty_points_after,
  } as unknown as SaveOrderResult;

  return {
    result,
    lines,
    customer,
    total: detail.total,
    receiptNo: detail.code,
    paymentMethod: detail.payment_method,
    paymentMethodLabel: detail.payment_method_label,
  };
}

/** Build receipt HTML for in-page preview (no auto-print). */
export function buildReceiptPreviewHtml(input: ReceiptInput): string {
  return buildReceiptHtml(input).replace(
    /<script>[\s\S]*?<\/script>/,
    '',
  );
}

/** Print an existing order (from list/detail). */
export function printOrderDetail(detail: OrderDetail): void {
  printReceipt(orderDetailToReceiptInput(detail));
}
