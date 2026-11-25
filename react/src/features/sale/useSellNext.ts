import { useCallback } from 'react'
import { toast } from 'sonner'
import { lookupCustomer } from '@/api/hooks/backoffice'
import { activeTab, isLocked } from '@/features/cart/cartLogic'
import { useCart } from '@/features/cart/store'
import { useBackToSale } from './header/openPage'
import { sellNext, type SellNextSource } from './sellNext'

/** Nút "Bán tiếp" ở màn Đơn hàng / Khách hàng: gắn khách vào hoá đơn đang mở, về tab Bán hàng (mở riêng trang thì về màn bán). */
export function useSellNext() {
  const backToSale = useBackToSale()
  return useCallback(
    async (src: SellNextSource) => {
      const r = await sellNext(src, {
        lookup: lookupCustomer,
        locked: () => isLocked(activeTab(useCart.getState())),
        setCustomer: (c) => useCart.getState().setCustomer(c),
        activateSales: backToSale,
      })
      toast[r.tone](r.message)
    },
    [backToSale],
  )
}
