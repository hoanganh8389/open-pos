import { describe, expect, it } from 'vitest'
import { giftLineId } from './pricing'
import { coreGiftKey } from './corePromotions'

// Thử thật shop2 24/11: chương trình KM-THU-QUA-CN02 → mã dòng quà 67 ký tự, máy chủ từ chối cả đơn ("lineId: tối đa 64 ký tự").
describe('giftLineId', () => {
  const tab = '01a20e52-dc46-7899-bd3c-345091729e8d'

  it('mã ngắn giữ nguyên như cũ', () => {
    expect(giftLineId(tab, coreGiftKey('KM-THU-QUA', '100021001'))).toBe(`${tab}:core:KM-THU-QUA:100021001`)
    expect(giftLineId(tab, 'lp:0')).toBe(`${tab}:lp:0`)
  })

  it('mã chương trình dài: không quá 64 ký tự, cố định, khác nhau theo suất quà', () => {
    const a = giftLineId(tab, coreGiftKey('KM-THU-QUA-CN02', '100021001'))
    const b = giftLineId(tab, coreGiftKey('KM-THU-QUA-CN02', '100021002'))
    expect(a.length).toBeLessThanOrEqual(64)
    expect(a.startsWith(`${tab}:g:`)).toBe(true)
    expect(giftLineId(tab, coreGiftKey('KM-THU-QUA-CN02', '100021001'))).toBe(a)
    expect(b).not.toBe(a)
    expect(giftLineId(tab, coreGiftKey('CHUONG-TRINH-KHUYEN-MAI-TET-2027-MUA-3-TANG-1', '100021001')).length).toBeLessThanOrEqual(64)
  })
})
