// [2026-11-28 10:45 AM Võ Hoàng] NT-BH-055: câu lỗi FORBIDDEN lấy câu máy chủ khi có (đóng góp)
import { describe, expect, it } from 'vitest'
import { messageFor } from './vi'

describe('messageFor', () => {
  it('FORBIDDEN có câu máy chủ → hiện câu máy chủ (nói rõ chi nhánh được xem)', () => {
    const s = 'Tài khoản này chỉ xem được số của chi nhánh CN03 — không xem được CN01.'
    expect(messageFor('FORBIDDEN', s)).toBe(s)
  })
  it('FORBIDDEN không có câu / câu tiếng Anh chung → câu chung tiếng Việt', () => {
    expect(messageFor('FORBIDDEN')).toBe('Bạn không có quyền thực hiện thao tác này.')
    expect(messageFor('FORBIDDEN', 'Forbidden')).toBe('Bạn không có quyền thực hiện thao tác này.')
  })
  it('mã khác giữ câu cố định của máy bán', () => {
    expect(messageFor('OUT_OF_STOCK', 'x')).toBe('Không đủ tồn cho một số mặt hàng.')
    expect(messageFor('LA_LUNG', 'Câu máy chủ')).toBe('Câu máy chủ')
  })
})
