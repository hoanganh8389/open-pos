// [2026-11-27 04:30 PM Võ Hoàng] Nút "Hoá đơn điều chỉnh" của phiếu hoàn: tìm đúng dòng điều chỉnh trong danh sách gửi thuế (đóng góp)
import { afterEach, describe, expect, it, vi } from 'vitest'
import { backofficeWp } from '@/api/backofficeWp'
import { findAdjustmentRow } from './ReturnDetailDialog'

afterEach(() => vi.restoreAllMocks())

describe('findAdjustmentRow', () => {
  it('lấy dòng Điều chỉnh giảm cùng mã phiếu hoàn, bỏ qua phiếu bán trùng mã đơn', async () => {
    const spy = vi.spyOn(backofficeWp, 'einvoiceStatuses').mockResolvedValue({
      items: [
        { row_key: 'sale:607', document_type: 'sale', invoice_state: 'unsent', local_ledger_code: 'CN02BT10077' },
        { row_key: 'return_adjustment:2', document_type: 'return_adjustment', invoice_state: 'blocked', local_ledger_code: 'CN02.B00012', queue_id: 2 },
        { row_key: 'return_adjustment:3', document_type: 'return_adjustment', invoice_state: 'blocked', local_ledger_code: 'CN02.B00013', queue_id: 3 },
      ],
    } as never)
    const row = await findAdjustmentRow('CN02.B00013', '2026-11-27T07:44:00Z')
    expect(row?.queue_id).toBe(3)
    const q = spy.mock.calls[0]![0]
    expect(q.from <= '2026-11-27').toBe(true)
    expect(q.from >= '2026-11-26').toBe(true)
  })

  it('chưa có phiếu điều chỉnh thì trả null', async () => {
    vi.spyOn(backofficeWp, 'einvoiceStatuses').mockResolvedValue({ items: [] } as never)
    expect(await findAdjustmentRow('CN02.B00099', 'không phải ngày')).toBeNull()
  })
})
