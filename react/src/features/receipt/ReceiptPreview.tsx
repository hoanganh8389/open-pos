import { RECEIPT_CSS, renderReceiptHtml, type ReceiptModel } from '@/features/receipt/receipt'

// Xem trước bill: cùng HTML + CSS với bản in (features/receipt/receipt.ts), nên xem thấy gì thì in ra đúng như vậy.
// Nội dung đã được thoát ký tự trong renderReceiptHtml.

export function ReceiptPreview({ model }: { model: ReceiptModel }) {
  return (
    <div className="max-h-96 overflow-auto rounded-md border bg-background p-3 text-foreground" data-testid="receipt-preview">
      <style>{RECEIPT_CSS}</style>
      <div dangerouslySetInnerHTML={{ __html: renderReceiptHtml(model) }} />
    </div>
  )
}
