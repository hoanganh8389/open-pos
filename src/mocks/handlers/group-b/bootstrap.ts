import { http } from 'msw'
import { CORE_VERSION, uuidv7 } from '@tgs/pos-core'
import type { Bootstrap, SequenceReservation } from '@/api/types'
import { BRANCH, FAKE_USER, MIN_TOTAL, db, issueSaleCodes } from '../../db'
import { deviceIdOf, fail, guard, ok, url } from '../../respond'

// 🧪 FAKE nhóm B (docs 06 §2.1). Danh sách HTTT / lý do / nguồn bán là giá trị mẫu;
// bản thật lấy từ danh mục kế toán (`payment_methods`, `posting_reasons`).

const RESERVE_COUNT = 20
const shiftId = uuidv7()
const shiftOpenedAt = new Date().toISOString()

/** Máy còn số chưa dùng thì trả lại dải đó; tải lại trang không được tiêu thêm số (docs 05 §5). */
function reservedFor(deviceId: string): string[] {
  const unused = [...(db.issuedCodes.get(deviceId) ?? [])]
  return unused.length > 0 ? unused : issueSaleCodes(deviceId, RESERVE_COUNT)
}

export const bootstrapHandlers = [
  http.get(url('/pos/bootstrap'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    return ok<Bootstrap>({
      branch: { code: BRANCH.code, name: BRANCH.name },
      user: FAKE_USER,
      menu: ['sale', 'orders', 'customers', 'reports'],
      paymentMethods: [
        { code: 'cash', name: 'Tiền mặt' },
        { code: 'transfer', name: 'Chuyển khoản' },
        { code: 'qr', name: 'QR VietinBank' },
        { code: 'credit', name: 'Ghi (thu sau)' },
      ],
      exportReasons: [{ code: 'XBA', name: 'Xuất bán' }],
      saleSources: [
        { code: 'counter', name: 'Tại quầy' },
        { code: 'phone', name: 'Điện thoại' },
      ],
      minTotal: MIN_TOTAL,
      openShift: { id: shiftId, openedAt: shiftOpenedAt },
      reservedCodes: { sale: reservedFor(deviceIdOf(request)) },
      coreVersion: CORE_VERSION,
      catalogVersion: 'fake-1',
      promotionsVersion: 'fake-0',
    })
  }),

  http.post(url('/pos/sequences/reserve'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const body = (await request.json().catch(() => null)) as { kind?: string; count?: number } | null
    if (body?.kind !== 'sale' || !body.count || body.count < 1 || body.count > 100) {
      return fail('VALIDATION_ERROR', body, 'Fake chỉ cấp số phiếu bán, 1-100 số mỗi lần')
    }
    return ok<SequenceReservation>({
      kind: 'sale',
      codes: issueSaleCodes(deviceIdOf(request), body.count),
      expiresAt: new Date(Date.now() + 24 * 3600 * 1000).toISOString(),
    })
  }),
]
