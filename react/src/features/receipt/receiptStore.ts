// [2026-12-10 Võ Hoàng] NGHIEM-THU — NT-BH-113: thông tin cửa hàng in trên bill (đóng góp)
// - Tên shop + SĐT (+ giờ mở cửa): mỗi shop tự khai ở màn Cài đặt của máy bán (option website của shop). Trống tên → tên chi nhánh.
// - Logo + website / Facebook: chung cả công ty, khai ở BH17 kế toán (bootstrap `receipt`). Máy bán không nối kế toán (không có
//   `receipt`) → dùng logo / website của màn Cài đặt máy bán.
import type { Bootstrap, StoreSettings } from '@/api/types'
import { useBootstrap } from '@/api/hooks'
import { useStoreSettings } from '@/api/hooks/wpPages'
import type { ReceiptStore } from '@/core/receipt'

export function receiptStore(boot: Pick<Bootstrap, 'branch' | 'receipt'>, shop?: Partial<StoreSettings>): ReceiptStore {
  const t = (v: string | undefined) => v?.trim() ?? ''
  const logoUrl = boot.receipt ? t(boot.receipt.logoUrl) : t(shop?.storeLogo)
  const website = boot.receipt ? t(boot.receipt.website) : t(shop?.storeWebsite)
  const phone = t(shop?.storePhone)
  const hours = t(shop?.storeHours)
  return {
    name: t(shop?.storeName) || boot.branch.name,
    ...(boot.branch.address ? { address: boot.branch.address } : {}),
    ...(phone ? { phone } : {}),
    ...(website ? { website } : {}),
    ...(hours ? { hours } : {}),
    ...(logoUrl ? { logoUrl } : {}),
  }
}

/** Cửa hàng trên bill của máy đang bán; null khi bootstrap chưa có. */
export function useReceiptStore(): ReceiptStore | null {
  const boot = useBootstrap().data
  const shop = useStoreSettings().data
  return boot ? receiptStore(boot, shop) : null
}
