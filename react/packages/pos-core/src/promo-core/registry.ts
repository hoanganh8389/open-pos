// [2026-12-25 Võ Hoàng] G7 — sổ khuôn luật bán hàng (tách khỏi index để evaluate không nạp vòng) (đóng góp)
import { saleBuyXGetY } from './sale-promo-buy-x-get-y'
import { saleProgramDiscount, saleProgramGift } from './sale-program'
import { SALE_PROMO_CONTRACTS } from './sale-promo'
import { SALE_PROMO_V2_CONTRACTS } from './sale-promo-v2'
import type { AnyRuleContract } from './types'

/** Cùng thứ tự với RULE_CONTRACTS của Core (bỏ purchase.* và approval.levels). */
export const SALE_RULE_CONTRACTS: readonly AnyRuleContract[] = [saleBuyXGetY, saleProgramGift, saleProgramDiscount, ...SALE_PROMO_CONTRACTS, ...SALE_PROMO_V2_CONTRACTS]

const byId = new Map(SALE_RULE_CONTRACTS.map((c) => [c.id, c]))
export const getSaleRuleContract = (id: string): AnyRuleContract | undefined => byId.get(id)

