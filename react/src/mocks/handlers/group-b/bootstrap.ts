import { isActive } from '../../scenarios'
import { http } from 'msw'
import { CORE_VERSION } from '@tgs/pos-core'
import type { Bootstrap, SequenceReservation } from '@/api/types'
import { MIN_TOTAL, PAYMENT_METHODS, SALE_SOURCES, db, issueSaleCodes, raiseCodeCounters, BRANCH_TAX_CODE, RETURN_POLICY } from '../../db'
import { FAKE_PROMOTIONS_VERSION } from '../../fakePromotions'
import { FAKE_LOYALTY } from '../../fakeLoyalty'
import { deviceIdOf, fail, guard, ok, url } from '../../respond'
import { CORRUPT_CATALOG_VERSION } from '../group-a/catalog'

// 🧪 FAKE nhóm B (docs 06 §2.1). Danh sách HTTT / lý do / nguồn bán là giá trị mẫu;
// bản thật lấy từ danh mục kế toán (`payment_methods`, `posting_reasons`).

const RESERVE_COUNT = 20

/** Máy còn số chưa dùng thì trả lại dải đó; tải lại trang không được tiêu thêm số (docs 05 §5). */
function reservedFor(deviceId: string): string[] {
  const unused = [...(db.issuedCodes.get(deviceId) ?? [])]
  return unused.length > 0 ? unused : issueSaleCodes(deviceId, RESERVE_COUNT)
}

export const bootstrapHandlers = [
  http.get(url('/pos/bootstrap'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    // NT-BH-027: số cuối website (trang vỏ WP) — nâng bộ đếm giả trước khi cấp dải cho máy.
    const q = new URL(request.url).searchParams
    raiseCodeCounters(q.get('lastSale'), q.get('lastReturn'))
    return ok<Bootstrap>({
      branch: { ...db.session.branch, taxCode: BRANCH_TAX_CODE },
      returnPolicy: RETURN_POLICY,
      user: db.session.user,
      menu: ['sale', 'orders', 'customers', 'reports'],
      paymentMethods: PAYMENT_METHODS,
      exportReasons: [{ code: 'XBA', name: 'Xuất bán' }],
      saleSources: SALE_SOURCES,
      minTotal: MIN_TOTAL,
      openShift: db.shift ? { id: db.shift.id, openedAt: db.shift.openedAt } : null,
      reservedCodes: { sale: reservedFor(deviceIdOf(request)) },
      coreVersion: CORE_VERSION,
      catalogVersion: isActive('corrupt_catalog') ? CORRUPT_CATALOG_VERSION : 'fake-1',
      promotionsVersion: FAKE_PROMOTIONS_VERSION,
      loyaltyVersion: FAKE_LOYALTY.version,
      giftTaxMode: db.giftTaxMode,
      // [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: quyền tặng quà / giảm ngoài CTKM của người đăng nhập (đóng góp).
      manualPromo: db.manualPromo && !isActive('no_manual_promo'),
      // NT-DM-033: công tắc Bán số lượng lẻ (máy giả: các công tắc khác tắt như kế toán mặc định)
      features: { customerEdit: false, stockOthers: false, sellOnCredit: false, onlineOrders: false, invoiceHold: false, shipCollect: false, decimalQty: db.decimalQty },
      // NT-BH-027 / 028: máy giả chưa khai kho quà; số bill dạng shop (mặc định từ 18/11/2026).
      warehouses: { sale: 'KHO01', gift: null, giftIssue: null },
      codeFormat: 'shop',
    })
  }),

  http.post(url('/pos/sequences/reserve'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const body = (await request.json().catch(() => null)) as { kind?: string; count?: number; lastSale?: number; lastReturn?: number } | null
    if (body?.kind !== 'sale' || !body.count || body.count < 1 || body.count > 100) {
      return fail('VALIDATION_ERROR', body, 'Fake chỉ cấp số phiếu bán, 1-100 số mỗi lần')
    }
    raiseCodeCounters(body.lastSale, body.lastReturn)
    return ok<SequenceReservation>({
      kind: 'sale',
      codes: issueSaleCodes(deviceIdOf(request), body.count),
      expiresAt: new Date(Date.now() + 24 * 3600 * 1000).toISOString(),
    })
  }),
]
