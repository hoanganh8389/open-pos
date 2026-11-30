// [2026-11-30 09:55 AM Võ Hoàng] NGHIEM-THU — NT-BH-073: test đơn giao trả trước trên máy bán (đóng góp)
import { describe, expect, it } from 'vitest'
import type { Bootstrap } from '@/api/types'
import { activeTab, addProduct, initialCart, setDelivery, type CartProduct } from '@/features/cart/cartLogic'
import { buildDraft } from '@/features/checkout/checkout'
import { bootDelivery, cleanDelivery, deliveryProblem, stepBlock, withDelivery, type TabDelivery } from './delivery'

const NOW = Date.UTC(2026, 10, 30, 2, 0, 0)
const sua: CartProduct = { id: '1', sku: 'SUA400', name: 'Sữa bột 400g', unitName: 'Hộp', price: 324000, taxRate: 8, units: [{ unit: 'Hộp', ratio: 1, price: 324000, isDefault: true }] }
const boot = { feeSku: 'PHISHIP', feeName: 'Phí ship thu khách', feeUnit: 'Lần', staleDays: 5 }
const giao: TabDelivery = { receiver: 'Chị Lan', phone: '0901234567', address: '12 Lý Thường Kiệt, Hà Nội', fee: 30000 }
const ctx = { shiftId: 'ca-1', promotionsVersion: 'v1', minTotal: 0, businessDate: '2026-11-30', delivery: boot }

describe('NT-BH-073 — đơn giao trả trước (máy bán)', () => {
  it('bootstrap cũ không có delivery → chỉ giao phí ship 0, N = 5', () => {
    expect(bootDelivery(undefined)).toEqual({ feeSku: null, feeName: 'Phí ship', feeUnit: 'Lần', staleDays: 5 })
    expect(bootDelivery({ delivery: boot } as unknown as Bootstrap)).toEqual(boot)
  })

  it('kiểm thông tin giao: thiếu người nhận, SĐT sai, thiếu địa chỉ, phí > 0 khi kế toán chưa khai mã', () => {
    expect(deliveryProblem(giao, boot)).toBeNull()
    expect(deliveryProblem({ ...giao, receiver: ' ' }, boot)).toMatch(/người nhận/)
    expect(deliveryProblem({ ...giao, phone: '12345' }, boot)).toMatch(/SĐT/)
    expect(deliveryProblem({ ...giao, address: '' }, boot)).toMatch(/địa chỉ/)
    expect(deliveryProblem(giao, { ...boot, feeSku: null })).toMatch(/chưa khai mã dịch vụ phí ship/)
    expect(deliveryProblem({ ...giao, fee: 0 }, { ...boot, feeSku: null })).toBeNull()
    expect(cleanDelivery({ ...giao, phone: '090 123.4567', carrier: ' ghn ', note: ' ' })).toEqual({ ...giao, carrier: 'GHN' })
  })

  it('dựng đơn: SUA400 × 2 + phí ship 30.000 → dòng PHISHIP 1 Lần 30.000, tổng 678.000, kèm delivery', () => {
    let s = addProduct(initialCart(NOW), sua, NOW, 2)
    s = setDelivery(s, activeTab(s).id, giao, NOW)
    const d = buildDraft(activeTab(s), ctx, { mode: 'cash', cashGiven: 700000 }) as unknown as { lines: Record<string, unknown>[]; clientTotal: number; delivery: TabDelivery }
    expect(d.lines).toHaveLength(2)
    expect(d.lines[1]).toEqual({ lineId: 'ship', productId: 'PHISHIP', sku: 'PHISHIP', unitName: 'Lần', unitQty: 1, clientUnitPrice: 30000 })
    expect(d.clientTotal).toBe(678000)
    expect(d.delivery).toEqual(giao)
    // Phí 0: không dòng phí ship, tổng giữ nguyên.
    const z = withDelivery(buildDraft(activeTab(addProduct(initialCart(NOW), sua, NOW, 2)), ctx, { mode: 'qr' }), { ...giao, fee: 0 }, boot) as unknown as { lines: unknown[]; clientTotal: number }
    expect(z.lines).toHaveLength(1)
    expect(z.clientTotal).toBe(648000)
    // Bỏ giao: đơn thường.
    s = setDelivery(s, activeTab(s).id, undefined, NOW)
    expect('delivery' in buildDraft(activeTab(s), ctx, { mode: 'cash', cashGiven: 700000 })).toBe(false)
  })

  it('bước trạng thái trên màn Đơn giao: QR chưa nhận tiền chưa giao; thiếu hãng / lý do; sai bước', () => {
    const row = { status: 'waiting' as const, orderStatus: 'completed' }
    expect(stepBlock(row, 'shipping', { carrier: 'GHN', note: '' })).toBeNull()
    expect(stepBlock(row, 'shipping', { carrier: '', note: '' })).toMatch(/hãng/)
    expect(stepBlock({ ...row, orderStatus: 'awaiting_payment' }, 'shipping', { carrier: 'GHN', note: '' })).toMatch(/chưa thu đủ tiền/)
    expect(stepBlock(row, 'delivered', { carrier: '', note: '' })).toMatch(/Không chuyển được/)
    expect(stepBlock(row, 'failed', { carrier: '', note: '' })).toMatch(/lý do/)
    expect(stepBlock({ status: 'shipping', orderStatus: 'completed' }, 'delivered', { carrier: '', note: '' })).toBeNull()
  })
})
