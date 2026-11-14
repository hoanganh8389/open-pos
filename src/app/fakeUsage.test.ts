import { describe, expect, it } from 'vitest'
import { fakeLabel, fakeUsed, markFake, resetFakeUsage } from './fakeUsage'

describe('fakeUsage — dải vàng nói đúng phần còn giả (bản hybrid)', () => {
  it('tên phần theo đường dẫn', () => {
    expect(fakeLabel('GET', 'http://shop2.local/api/v1/m/pos/loyalty/program')).toBe('tích điểm, voucher')
    expect(fakeLabel('GET', '/api/v1/m/pos/customers/c1/loyalty')).toBe('tích điểm, voucher')
    expect(fakeLabel('POST', '/api/v1/m/pos/customers')).toBe('tạo khách mới')
    expect(fakeLabel('GET', '/api/v1/m/pos/customers')).toBe('/api/v1/m/pos/customers')
    expect(fakeLabel('POST', '/api/v1/m/pos/orders/o1/lines/l1/move-to-z')).toBe('chuyển dòng sang bill Z')
    expect(fakeLabel('POST', 'http://shop2.local/wp-json/tgs-pos/v1/qr/o1/confirm')).toBe('QR chuyển khoản')
    expect(fakeLabel('POST', '/wp-admin/admin-ajax.php')).toBe('hoá đơn điện tử')
  })

  it('ghi mỗi phần một lần, theo thứ tự gặp', () => {
    resetFakeUsage()
    markFake('POST', '/api/v1/m/pos/customers')
    markFake('POST', '/api/v1/m/pos/customers')
    markFake('GET', '/api/v1/m/pos/loyalty/program')
    markFake('GET', '/api/v1/m/pos/customers/c1/loyalty')
    expect(fakeUsed()).toEqual(['tạo khách mới', 'tích điểm, voucher'])
  })
})
