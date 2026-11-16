import { useCallback } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { lookupCustomer } from '@/api/hooks/backoffice'
import { activeTab, isLocked } from '@/features/cart/cartLogic'
import { useCart } from '@/features/cart/store'
import { SALES_TAB, pageTabs } from './legacy/pageTabs'
import { sellNext, type SellNextSource } from './sellNext'

/** Nút "Bán tiếp" ở màn Đơn hàng / Khách hàng: gắn khách vào hoá đơn đang mở, về tab Bán hàng (mở riêng trang thì về màn bán). */
export function useSellNext() {
  const navigate = useNavigate()
  const { pathname } = useLocation()
  return useCallback(
    async (src: SellNextSource) => {
      const r = await sellNext(src, {
        lookup: lookupCustomer,
        locked: () => isLocked(activeTab(useCart.getState())),
        setCustomer: (c) => useCart.getState().setCustomer(c),
        activateSales: () => pageTabs.activate(SALES_TAB),
      })
      toast[r.tone](r.message)
      if (r.ok && pathname !== '/') void navigate('/')
    },
    [navigate, pathname],
  )
}
