import { RECEIPT_CSS, renderReceiptHtml, type ReceiptModel } from '@/core/receipt'

// In bill qua khung ẩn (iframe) để trang in chỉ có bill, khổ 80mm như POS cũ.
// Bản Capacitor sau này in qua platform/Printer (ESC/POS Bluetooth), dùng cùng ReceiptModel.

/** Nhiều bill (bill chính + bill Z) thì in một lượt, mỗi bill một trang. */
export function printReceipt(model: ReceiptModel | ReceiptModel[]): Promise<void> {
  const models = Array.isArray(model) ? model : [model]
  return new Promise((resolve) => {
    const frame = document.createElement('iframe')
    frame.setAttribute('aria-hidden', 'true')
    frame.style.position = 'fixed'
    frame.style.width = '0'
    frame.style.height = '0'
    frame.style.border = '0'
    document.body.appendChild(frame)
    const doc = frame.contentDocument!
    doc.open()
    doc.write(`<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>Bill</title>
<style>@page { size: 80mm auto; margin: 0; } html, body { margin: 0; padding: 0; background: white; } body { padding: 3mm 4mm; } ${RECEIPT_CSS}</style>
</head><body>${models.map(renderReceiptHtml).join('<div style="break-after: page"></div>')}</body></html>`)
    doc.close()
    const win = frame.contentWindow!
    const cleanup = () => {
      frame.remove()
      resolve()
    }
    win.addEventListener('afterprint', cleanup, { once: true })
    // Một số trình duyệt không bắn afterprint khi huỷ hộp in: dọn sau 60 giây.
    setTimeout(cleanup, 60_000)
    win.focus()
    win.print()
  })
}
