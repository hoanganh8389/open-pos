// [2026-12-10 Võ Hoàng] NGHIEM-THU — NT-BH-113: nguồn thông tin cửa hàng trên bill (đóng góp)
import { describe, expect, it } from 'vitest'
import { receiptStore } from './receiptStore'

const branch = { code: 'CN02', name: 'Chi nhánh 02', taxCode: '', address: '12 Lê Lợi' }

describe('cửa hàng trên bill (NT-BH-113)', () => {
  it('nối kế toán: logo + website từ BH17; tên + SĐT + giờ từ màn Cài đặt máy bán (bỏ logo / web của WP)', () => {
    const s = receiptStore({ branch, receipt: { logoUrl: 'https://cdn.x/logo.png', website: 'fb.com/otchuong' } },
      { storeName: 'Ớt Chuông Q1', storePhone: '0281234567', storeHours: '7h-22h', storeWebsite: 'www.cu.vn', storeLogo: '/cu.webp' })
    expect(s).toEqual({ name: 'Ớt Chuông Q1', address: '12 Lê Lợi', phone: '0281234567', website: 'fb.com/otchuong', hours: '7h-22h', logoUrl: 'https://cdn.x/logo.png' })
  })

  it('BH17 để trống → không in logo / website; shop chưa khai tên → tên chi nhánh, không SĐT', () => {
    expect(receiptStore({ branch, receipt: { logoUrl: '', website: '' } }, { storeName: '', storePhone: '' })).toEqual({ name: 'Chi nhánh 02', address: '12 Lê Lợi' })
  })

  it('không nối kế toán (không có receipt) → logo / website của màn Cài đặt máy bán', () => {
    expect(receiptStore({ branch }, { storeWebsite: 'shop.vn', storeLogo: '/logo.webp' })).toMatchObject({ website: 'shop.vn', logoUrl: '/logo.webp' })
  })
})
