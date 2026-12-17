// [2026-11-25 Võ Hoàng] API WP của hai màn quỹ: Quản lý quỹ (sổ quỹ két), Phiếu chuyển tiền (đóng góp)
import type { components } from '@/api/schema'
import { wpRest } from '@/api/wpRest'
// [2026-11-28 Võ Hoàng] NT-BH-054: nối kế toán thì quỹ két / phiếu chuyển tiền đọc / ghi ở kế toán (ketoanQuy); chưa nối vẫn gọi website (đóng góp)
import { ketoanCashFund, ketoanSaveTransfer, ketoanTransferForm, ketoanTransfers, quyReady } from './ketoanQuy'

// REST tgs_pos (TGS_POS_Quy_Rest, namespace tgs-pos/v1) — gọi đúng lõi của AJAX cũ (TGS_POS_Cash_Fund_Service,
// TGS_POS_Cash_Transfer_Service), kiểu sinh từ openapi/pos.yaml (`npm run gen:api`). Màn hình gọi qua hook ở api/hooks/wpQuy.ts.

type S = components['schemas']
export type CashFundState = S['WpCashFundState']
export type CashFundEntry = S['WpCashFundEntry']
export type CashFundBookRow = S['WpCashFundBookRow']
export type CashFundVoucher = S['WpCashFundVoucher']
export type CashFundEntryInput = S['WpCashFundEntryInput']
export type CashFundSettingsInput = S['WpCashFundSettingsInput']
export type CashFundStateResult = S['WpCashFundStateResult']
export type CashFundEntryResult = S['WpCashFundEntryResult']
export type CashTransferRow = S['WpCashTransferRow']
export type CashTransferList = S['WpCashTransferList']
export type CashTransferForm = S['WpCashTransferForm']
export type CashTransferBranch = S['WpCashTransferBranch']
export type CashTransferBank = S['WpCashTransferBank']
export type CashTransferInput = S['WpCashTransferInput']
export type CashTransferSaveResult = S['WpCashTransferSaveResult']

export type FundRange = { from: string; to: string }

export const quyApi = {
  cashFund: (r: FundRange, signal?: AbortSignal) => (quyReady() ? ketoanCashFund(r, signal) : wpRest<CashFundState>('/cash-fund', { query: r, signal })),
  addEntry: (input: CashFundEntryInput) => wpRest<CashFundEntryResult>('/cash-fund/entries', { method: 'POST', body: input }),
  deleteEntry: (id: number, r: FundRange) => wpRest<CashFundStateResult>(`/cash-fund/entries/${id}`, { method: 'DELETE', query: r }),
  saveSettings: (input: CashFundSettingsInput) => wpRest<CashFundStateResult>('/cash-fund/settings', { method: 'POST', body: input }),

  transfers: (signal?: AbortSignal) => (quyReady() ? ketoanTransfers(signal) : wpRest<CashTransferList>('/cash-transfers', { signal })),
  transferForm: (editId: number | string, signal?: AbortSignal) =>
    quyReady()
      ? ketoanTransferForm(editId, signal)
      : wpRest<CashTransferForm>('/cash-transfers/form', { query: { edit_ct_id: editId || undefined }, signal }),
  saveTransfer: (input: CashTransferInput, editId: number | string = 0) =>
    quyReady()
      ? ketoanSaveTransfer(input, editId)
      : wpRest<CashTransferSaveResult>(editId ? `/cash-transfers/${editId}` : '/cash-transfers', { method: 'POST', body: input }),
}
