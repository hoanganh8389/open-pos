import { describe, expect, it } from 'vitest'
import type { ReceiptModel } from '@/features/receipt/receipt'
import { receiptDocumentHtml, receiptPageCss } from './printReceipt'

const model: ReceiptModel = {
  store: { name: 'Shop 2', lines: ['Địa chỉ'] },
  title: 'HOÁ ĐƠN BÁN HÀNG',
  meta: [{ label: 'Số', value: 'CN02BT10001' }],
  items: [{ name: 'Sữa', sku: 'SP1', unit: 'Hộp', qty: '2', price: '100.000', discount: '', total: '200.000' }],
  summary: [{ label: 'Tổng', value: '200.000' }],
  payment: [{ label: 'Tiền mặt', value: '200.000' }],
  loyalty: [],
  footer: [['Cảm ơn quý khách']],
}

describe('printReceipt — khổ bill 80mm như POS cũ', () => {
  it('khổ trang là 2 độ dài hợp lệ (80mm × chiều cao bill), không phải "80mm auto" (trình duyệt bỏ qua → A4)', () => {
    const css = receiptPageCss(378) // 378px ≈ 100mm
    expect(css).toMatch(/size: 80mm \d+mm;/)
    expect(css).not.toContain('auto')
    expect(Number(/80mm (\d+)mm/.exec(css)![1])).toBeGreaterThanOrEqual(100)
  })

  it('bill ngắn vẫn có chiều cao tối thiểu', () => {
    expect(receiptPageCss(0)).toContain('80mm 40mm')
  })

  it('trang in bó 80mm, mỗi bill một trang', () => {
    const html = receiptDocumentHtml([model, model])
    expect(html).toContain('width: 80mm')
    expect(html.match(/class="receipt-page"/g)).toHaveLength(2)
    expect(html).toContain('CN02BT10001')
  })
})
