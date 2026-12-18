// [2026-12-08 09:40 PM Võ Hoàng] NGHIEM-THU — NT-BH-106: tồn các cửa hàng cùng chi nhánh / vùng (BH17 bật "Xem tồn cửa hàng cùng chi nhánh / vùng") (đóng góp)
import { useQuery } from '@tanstack/react-query'
import { BOOT } from '@/infrastructure/posBoot'
import { useSession } from '@/api/session'
import { api } from './client'

// GET /pos/stock/others?skus=&branch= (module pos của kế toán, action pos.stock.others): các cửa hàng cùng cấp cha với cửa hàng của máy,
// trừ chính nó; chỉ số lượng (ĐVT nhỏ nhất, kho bán mặc định của từng cửa hàng). Tính năng tắt → máy chủ trả 403.

export type StockOthers = { region: string | null; shops: { branch: string; branchName: string; stock: { sku: string; available: number }[] }[] }

export function useStockOthers(sku: string | null) {
  return useQuery({
    queryKey: ['stock-others', sku],
    enabled: !!sku,
    staleTime: 30_000,
    queryFn: ({ signal }) => {
      const branch = useSession.getState().branchCode ?? BOOT?.branchCode ?? undefined
      return api.get<StockOthers>('/pos/stock/others', { skus: sku ?? '', branch }, signal)
    },
  })
}
