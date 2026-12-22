// [2026-12-14 Võ Hoàng] NGHIEM-THU — NT-BH-113 trên main: cửa hàng in trên bill (đóng góp)
// - Tên + địa chỉ: chi nhánh (như cũ).
// - Logo + website / Facebook chung cả công ty khai ở BH17 kế toán (bootstrap `receipt`): CHỈ dùng khi đã điền. Trống (mặc định,
//   TGS) → bill như cũ: không logo, hotline / website mặc định, QR xem hoá đơn (NT-BH-078) giữ nguyên.
import type { Bootstrap } from '@/api/types'
import type { ReceiptStore } from '@/features/receipt/receipt'

export function receiptStore(boot: Pick<Bootstrap, 'branch' | 'receipt'>): ReceiptStore {
  const logoUrl = boot.receipt?.logoUrl?.trim() ?? ''
  const website = boot.receipt?.website?.trim() ?? ''
  return {
    name: boot.branch.name,
    ...(boot.branch.address ? { address: boot.branch.address } : {}),
    ...(website ? { website } : {}),
    ...(logoUrl ? { logoUrl } : {}),
  }
}
