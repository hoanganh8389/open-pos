// [2026-11-25 Võ Hoàng] API phiếu chuyển kho KHO01 của kế toán — máy bán chuyển hàng từ kho bán sang kho quà (KKM) khi quà báo HẾT TỒN (đóng góp)
import { uuidv7 } from '@tgs/pos-core'
import { ApiError, CORE_BASE, request } from './client'

// Đường Core (apps/api/src/phan-he/kho/phieu-chuyen-kho.ts), khuôn { ok, data }; quyền kho:chuyen-kho-lap do vé đăng nhập POS mang
// (TGS_POS_React_Shell::GIFT_TRANSFER_PERMS). Cùng chi nhánh: lập là xuất + nhận luôn (status 'received') — tồn kho quà tăng ngay.
// Không đổi tài khoản 156 (kho bán và kho quà cùng đầu tài khoản), không đụng đơn bán.

export type GiftTransferLine = { lineKey: string; sku: string; name: string; unit?: string; qty: number }

/** Thân POST /kho/transfers (transferInputSchema của Core). `mode: 'ship'` = lưu là xuất (không để nháp). */
export type GiftTransferInput = {
  docDate: string
  fromBranchCode: string
  fromWarehouse: string
  toBranchCode: string
  toWarehouse: string
  note: string
  mode: 'ship'
  lines: GiftTransferLine[]
}

export type TransferDoc = {
  id: string
  docNo: string
  docDate: string
  fromBranchCode: string
  fromWarehouse: string
  toBranchCode: string
  toWarehouse: string
  status: 'draft' | 'shipped' | 'received' | 'rejected' | 'cancelled'
  note: string
  lines: GiftTransferLine[]
}

export const khoTransfer = {
  create: async (body: GiftTransferInput) =>
    (await request<TransferDoc>('/kho/transfers', { base: CORE_BASE, method: 'POST', body, idempotencyKey: uuidv7() })).data,
}

/** Câu lỗi hiện cho thu ngân: nguyên văn câu của kế toán (kèm từng ý lỗi nếu có). */
export function transferErrorText(e: unknown): string {
  if (e instanceof ApiError) {
    const head = e.code === 'NETWORK_ERROR' ? e.message : e.serverMessage || e.message
    const items = Array.isArray(e.details) ? e.details.filter((x): x is string => typeof x === 'string') : []
    return items.length ? `${head}: ${items.join('; ')}` : head
  }
  return e instanceof Error && e.message ? e.message : 'Có lỗi xảy ra.'
}
