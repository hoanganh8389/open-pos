import { describe, expect, it } from 'vitest'
import { REACT_ROUTE_BY_HASH, tabTarget } from './pageTabs'

// [2026-11-25 Võ Hoàng] Ba trang cũ đã có màn React: giao dịch thanh toán (tab ghim), kiểm tra gửi thuế, cấu hình QR (#tgs-qr-config).

const O = 'http://shop.local'

describe('trang cũ → màn React (giao dịch, gửi thuế, cấu hình QR)', () => {
  it('slug trang cũ mở thẳng màn React', () => {
    // ot-chuong: bỏ màn "Quản lý giao dịch thanh toán" — trang cũ không còn mở màn React
    expect(tabTarget('/pos-vietinbank-transactions/', O)).not.toEqual({ route: 'payments' })
    expect(tabTarget('http://shop.local/pos-viettel-tax', O)).toEqual({ route: 'einvoice-status' })
  })

  it('mục menu #tgs-qr-config (modal màn cũ) → màn React cấu hình QR', () => {
    expect(tabTarget('#tgs-qr-config', O)).toBeNull()
    expect(REACT_ROUTE_BY_HASH['#tgs-qr-config']).toBe('qr-config')
  })
})
