import { describe, expect, it } from 'vitest'
import { REACT_ROUTE_BY_HASH, SALES_TAB, addPinned, tabTarget } from './pageTabs'

// [2026-11-25 Võ Hoàng] Ba trang cũ đã có màn React: giao dịch thanh toán (tab ghim), kiểm tra gửi thuế, cấu hình QR (#tgs-qr-config).

const O = 'http://shop.local'

describe('trang cũ → màn React (giao dịch, gửi thuế, cấu hình QR)', () => {
  it('slug trang cũ mở thẳng màn React', () => {
    expect(tabTarget('/pos-vietinbank-transactions/', O)).toEqual({ route: 'payments' })
    expect(tabTarget('http://shop.local/pos-viettel-tax', O)).toEqual({ route: 'einvoice-status' })
  })

  it('tab ghim "Quản lý giao dịch thanh toán" là màn React, đứng đầu', () => {
    const t = tabTarget('/pos-vietinbank-transactions', O)!
    const s = addPinned({ tabs: [], active: SALES_TAB }, 'Quản lý giao dịch thanh toán', t)
    expect(s.tabs[0]).toMatchObject({ route: 'payments', pinned: true, key: 'react:payments' })
  })

  it('mục menu #tgs-qr-config (modal màn cũ) → màn React cấu hình QR', () => {
    expect(tabTarget('#tgs-qr-config', O)).toBeNull()
    expect(REACT_ROUTE_BY_HASH['#tgs-qr-config']).toBe('qr-config')
  })
})
