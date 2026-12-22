// [2026-11-28 Võ Hoàng] Sổ kho theo mặt hàng đọc sổ kho của kế toán (MH24) thay sổ kho website — một nơi sự thật (đóng góp)
import { CORE_BASE, KETOAN_MODULE, request } from './client'
import { useSession } from './session'
import type { LedgerReport, LedgerRow, Range } from './khoTonXuat'
import { khoLabel, mh24ByWarehouse } from './khoTheoKho'

// Shop chạy POS React: kho thật nằm ở kế toán (mua, chuyển kho, điều chỉnh, kiểm kê lập ở kế toán không còn đi qua sổ website),
// nên sổ kho website (local_ledger) thiếu / lệch. Màn đọc đúng báo cáo MH24 "Sổ kho theo mặt hàng" của kế toán:
//   GET {Core}/purchase/stock-ledger?from&to&branchCodes=<chi nhánh của shop>  (quyền mua-hang:so-kho-xem, vé POS mang)
// Chỉ SỐ LƯỢNG — không có giá vốn (giá vốn không hiện trên POS). Khoá trả về đổi sang khoá cũ của màn (snake_case) để giữ bảng, Excel.

/** Một dòng MH24 (apps/api/src/phan-he/mua-hang/bao-cao-kho.ts — stockLedgerBySku). */
export type Mh24Row = {
  sku: string
  name: string
  unit: string
  openQty: number
  inQty: number
  inReturnQty: number
  inTransferQty: number
  outTransferQty: number
  saleQty: number
  returnQty: number
  outAdjustQty: number
  adjustQty: number
  otherQty: number
  closeQty: number
}
export type Mh24Report = { from: string; to: string; rows: Mh24Row[] }

/** Dòng MH24 → dòng màn POS (cùng 11 cột số, cùng công thức tồn cuối). */
export function fromMh24(r: Mh24Row & { kho?: string }): LedgerRow {
  return {
    ...(r.kho ? { kho: r.kho } : {}),
    sku: r.sku,
    ten: r.name,
    dvt: r.unit,
    ton_dau: r.openQty,
    nhap: r.inQty,
    nhap_lai: r.inReturnQty,
    nhap_nb: r.inTransferQty,
    xuat_nb: r.outTransferQty,
    xuat_ban: r.saleQty,
    xuat_tra: r.returnQty,
    xuat_dc: r.outAdjustQty,
    dc_signed: r.adjustQty,
    khac: r.otherQty,
    ton_cuoi: r.closeQty,
  }
}

export function ledgerReportFromMh24(rep: Mh24Report, branchCode: string): LedgerReport {
  return { from: rep.from, to: rep.to, shop: branchCode, rows: rep.rows.map(fromMh24) }
}

/** Có đọc sổ kho kế toán được không: máy bán đang nối module pos của kế toán và đã biết chi nhánh của shop. */
export const ketoanLedgerReady = () => KETOAN_MODULE && !!useSession.getState().branchCode

export async function ketoanLedger(r: Range, signal?: AbortSignal): Promise<LedgerReport> {
  const branchCode = useSession.getState().branchCode ?? ''
  // [2026-12-17 Võ Hoàng] Tách theo kho (mỗi mã × kho một dòng); không đọc được danh sách kho → cả chi nhánh như trước (đóng góp)
  const byKho = await mh24ByWarehouse(r, signal)
  if (byKho) return { from: r.from, to: r.to, shop: branchCode, rows: byKho.rows.map((m) => ({ ...fromMh24(m), kho_ten: khoLabel(byKho.warehouses, m.kho) })), khos: byKho.warehouses }
  const res = await request<Mh24Report>('/purchase/stock-ledger', {
    base: CORE_BASE,
    signal,
    query: { from: r.from, to: r.to, branchCodes: branchCode },
  })
  return ledgerReportFromMh24(res.data, branchCode)
}
