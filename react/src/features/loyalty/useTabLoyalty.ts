import { useMemo } from 'react'
import { calculateEarnPoints, rewardsForCustomer, type EarnResult, type LoyaltyReward } from '@tgs/pos-core'
import { useCustomerLoyalty, useLoyaltyProgram } from '@/api/hooks'
import { useBootstrap } from '@/application/useBootstrap'
import type { CustomerLoyalty, LoyaltyProgramDto } from '@/api/types'
import type { InvoiceTab } from '@/features/cart/cartLogic'
import type { PricedTab } from '@/features/promotions/pricing'
import { promoNow } from '@/features/promotions/promoLookups'

// Điểm thành viên của hoá đơn đang mở: điểm của khách (sổ điểm ở kế toán), xem trước điểm sẽ tích (cùng engine
// server dùng), danh mục quà / voucher đổi được và phần đã chọn. Chỉ khách đã có hồ sơ (có id).

export type TabLoyalty = {
  program: LoyaltyProgramDto | undefined
  account: CustomerLoyalty | undefined
  /** Điểm sẽ tích với hoá đơn hiện tại (server tính lại khi chốt đơn). */
  earn: EarnResult | null
  rewards: LoyaltyReward[]
  /** Quà / voucher đã chọn còn hợp lệ, theo thứ tự chọn. */
  selected: LoyaltyReward[]
  selectedPoints: number
  /** Điểm còn dùng được sau phần đã chọn. */
  remaining: number
  loading: boolean
}

/** Giờ shop dạng "đồng hồ treo tường" (RewardContext.now). */
const wallClock = (d = new Date()) => Math.floor((d.getTime() - d.getTimezoneOffset() * 60000) / 1000)

export function useTabLoyalty(tab: InvoiceTab, priced: PricedTab): TabLoyalty {
  const boot = useBootstrap()
  const program = useLoyaltyProgram(boot.data?.loyaltyVersion)
  const customerId = tab.customer?.id
  const account = useCustomerLoyalty(customerId)

  return useMemo(() => {
    const p = program.data
    const a = customerId ? account.data : undefined
    const total = priced.totals.total
    const items = priced.lines.filter((l) => !l.gift).map((l) => ({ sku: l.sku, qty: l.qty * l.unitRatio }))
    // [2026-12-14 02:10 PM Võ Hoàng] Điểm dự kiến cả khi chưa có khách (khách lẻ / khách mới chưa mã / chưa tải được điểm khách): tính theo hạng
    // mặc định (tierKey rỗng → hạng thấp nhất) để thu ngân thấy và mời khách cho SĐT; điểm chỉ cộng khi đơn gắn khách có mã (đóng góp)
    const earnFor = (tierKey: string) => (p?.settings.enablePosEarn ? calculateEarnPoints(p, { storeId: 2, now: promoNow().unix, orderTotal: total, tierKey, items }) : null)
    if (!p || !a) {
      const loading = !!customerId && (program.isPending || account.isPending)
      return { program: p, account: a, earn: p && !loading ? earnFor('') : null, rewards: [], selected: [], selectedPoints: 0, remaining: 0, loading }
    }
    const earn = earnFor(a.tierKey)
    const rewards = p.settings.enablePosRedeem ? rewardsForCustomer(p, { storeId: 2, now: wallClock(), orderTotal: total, tierKey: a.tierKey, points: a.available }) : []
    const selected = (tab.loyaltyRedeem ?? []).map((i) => rewards.find((r) => r.index === i)).filter((r): r is LoyaltyReward => !!r)
    const selectedPoints = selected.reduce((t, r) => t + r.points, 0)
    return { program: p, account: a, earn, rewards, selected, selectedPoints, remaining: a.available - selectedPoints, loading: false }
  }, [program.data, program.isPending, account.data, account.isPending, customerId, priced, tab.loyaltyRedeem])
}
