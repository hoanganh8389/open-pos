import { RECEIPT_CSS, renderReceiptHtml, type ReceiptModel } from '@/core/receipt'

// In bill qua khung ẩn (iframe) để trang in chỉ có bill, khổ 80mm như POS cũ.
// Bản Capacitor sau này in qua platform/Printer (ESC/POS Bluetooth), dùng cùng ReceiptModel.
//
// [2026-11-28 Võ Hoàng] Bill in ra khổ A4: `@page { size: 80mm auto }` không hợp lệ (CSS chỉ nhận 1–2 độ dài hoặc tên khổ)
// nên trình duyệt bỏ qua và dùng khổ mặc định của máy in (A4). Nay đo chiều cao thật của bill rồi đặt khổ đúng
// 80mm × <cao>mm; html / body bó 80mm, nội dung 72mm (vùng in thực của máy in nhiệt) như POS cũ (pos-receipt-template.js).

/** Khổ giấy bill (mm). */
export const RECEIPT_PAPER_MM = 80
/** 1px CSS = 25.4 / 96 mm. */
const PX_TO_MM = 25.4 / 96

/** Khổ trang in theo chiều cao bill đo được (px). Thêm 2mm để máy in không cắt dòng cuối. */
export function receiptPageCss(heightPx: number, paperMm = RECEIPT_PAPER_MM): string {
  const h = Math.max(40, Math.ceil(heightPx * PX_TO_MM) + 2)
  return `@page { size: ${paperMm}mm ${h}mm; margin: 0; }`
}

/** Toàn bộ HTML của trang in (chưa có khổ trang — gắn sau khi đo). */
export function receiptDocumentHtml(models: ReceiptModel[], paperMm = RECEIPT_PAPER_MM): string {
  return `<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>Bill</title>
<style>
* { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
html, body { margin: 0; padding: 0; background: white; width: ${paperMm}mm; max-width: ${paperMm}mm; }
body { padding: 2mm 0 4mm; }
.receipt-page { break-after: page; break-inside: avoid; }
.receipt-page:last-child { break-after: auto; }
${RECEIPT_CSS}
</style>
<style id="receipt-page-size">@page { size: ${paperMm}mm 200mm; margin: 0; }</style>
</head><body>${models.map((m) => `<div class="receipt-page">${renderReceiptHtml(m)}</div>`).join('')}</body></html>`
}

/**
 * Nhiều bill (bill chính + bill Z) thì in một lượt, mỗi bill một trang.
 * [2026-12-11 Võ Hoàng] Ớt Chuông — in tự động sau thanh toán: trả `true` ngay khi đã gọi được hộp in của trình duyệt (window.print()
 * không lỗi) — không chờ thu ngân bấm In / Huỷ, không chờ afterprint; `false` khi lỗi ngay (không dựng được khung in, print() ném lỗi).
 * Khung in ẩn được dọn khi afterprint, hoặc sau 60 giây. (Chrome: print() giữ trang tới khi hộp in đóng, nên kết quả về lúc hộp in đóng.) (đóng góp)
 */
export function printReceipt(model: ReceiptModel | ReceiptModel[]): Promise<boolean> {
  const models = Array.isArray(model) ? model : [model]
  return new Promise((resolve) => {
    let frame: HTMLIFrameElement | null = null
    let settled = false
    const finish = (ok: boolean) => {
      if (settled) return
      settled = true
      resolve(ok)
    }
    const fail = () => {
      frame?.remove()
      finish(false)
    }
    try {
      frame = document.createElement('iframe')
      frame.setAttribute('aria-hidden', 'true')
      frame.style.position = 'fixed'
      frame.style.right = '0'
      frame.style.bottom = '0'
      // Khung phải rộng đúng khổ giấy để đo chiều cao bill đúng như lúc in (khung rộng 0 thì chữ gãy từng ký tự).
      frame.style.width = `${RECEIPT_PAPER_MM}mm`
      frame.style.height = '0'
      frame.style.border = '0'
      frame.style.visibility = 'hidden'
      document.body.appendChild(frame)
      const doc = frame.contentDocument
      const win = frame.contentWindow
      if (!doc || !win) return fail()
      doc.open()
      doc.write(receiptDocumentHtml(models))
      doc.close()
      // [2026-12-10 Võ Hoàng] NT-BH-113: bill có logo → chờ ảnh tải xong (tối đa 3 giây) rồi mới đo chiều cao và in; ảnh lỗi thì ẩn.
      void waitImages(doc).then(() => measureAndPrint(doc, win))
    } catch {
      fail()
    }
    function measureAndPrint(doc: Document, win: Window) {
      try {
        // Mỗi bill một trang: lấy bill cao nhất làm khổ chung.
        const pages = Array.from(doc.querySelectorAll<HTMLElement>('.receipt-page'))
        const tallest = pages.length ? Math.max(...pages.map((p) => p.scrollHeight)) : doc.body.scrollHeight
        const sizeTag = doc.getElementById('receipt-page-size')
        // + lề trên / dưới của body (2mm + 4mm ≈ 23px).
        if (sizeTag) sizeTag.textContent = receiptPageCss(tallest + 23)
        const cleanup = () => frame?.remove()
        win.addEventListener('afterprint', cleanup, { once: true })
        // Một số trình duyệt không bắn afterprint (vd khi huỷ hộp in): dọn sau 60 giây.
        setTimeout(cleanup, 60_000)
        win.focus()
        win.print()
        finish(true)
      } catch {
        fail()
      }
    }
  })
}

/** Chờ mọi ảnh trong trang in tải xong (hoặc lỗi → ẩn), tối đa `ms`. */
export function waitImages(doc: Document, ms = 3000): Promise<void> {
  const imgs = Array.from(doc.images)
  const one = (img: HTMLImageElement) =>
    img.complete
      ? Promise.resolve()
      : new Promise<void>((done) => {
          img.addEventListener('load', () => done(), { once: true })
          img.addEventListener('error', () => { img.style.display = 'none'; done() }, { once: true })
        })
  return Promise.race([Promise.all(imgs.map(one)).then(() => undefined), new Promise<void>((done) => setTimeout(done, ms))])
}
