// [2026-11-25 Võ Hoàng] Hàm thuần của hộp "Chuyển sang kho quà": kiểm số lượng, dựng thân phiếu chuyển kho KHO01 (đóng góp)
import type { GiftTransferInput } from '@/api/khoTransfer'

export const GIFT_TRANSFER_NOTE = 'Chuyển hàng sang kho quà từ máy bán'

export type GiftTransferTarget = { sku: string; name: string; unitName: string; missing: number }

export type GiftTransferPlace = { branchCode: string; saleWarehouse: string; giftWarehouse: string }

/** Kiểm số lượng nhập: > 0, không quá tồn kho bán (nếu biết). Trả câu lỗi hoặc null. */
export function giftTransferQtyError(raw: string, saleStock: number | undefined): string | null {
  const qty = Number(raw.replace(',', '.'))
  if (!raw.trim() || !Number.isFinite(qty) || qty <= 0) return 'Số lượng phải lớn hơn 0.'
  if (saleStock !== undefined && qty > saleStock) return `Kho bán chỉ còn ${saleStock.toLocaleString('vi-VN')} — không chuyển quá số tồn.`
  return null
}

/** Thân POST /kho/transfers: cùng chi nhánh, kho bán → kho quà, lưu là xuất (cùng chi nhánh nên nhận luôn). */
export function giftTransferBody(t: Pick<GiftTransferTarget, 'sku' | 'name' | 'unitName'>, place: GiftTransferPlace, qty: number, note: string, docDate: string): GiftTransferInput {
  return {
    docDate,
    fromBranchCode: place.branchCode,
    fromWarehouse: place.saleWarehouse,
    toBranchCode: place.branchCode,
    toWarehouse: place.giftWarehouse,
    note: note.trim() || GIFT_TRANSFER_NOTE,
    mode: 'ship',
    lines: [{ lineKey: '1', sku: t.sku, name: t.name, ...(t.unitName ? { unit: t.unitName } : {}), qty }],
  }
}
