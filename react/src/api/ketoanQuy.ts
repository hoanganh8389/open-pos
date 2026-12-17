// [2026-11-28 Võ Hoàng] NT-BH-054: quỹ két và phiếu chuyển tiền của máy bán đọc / ghi ở kế toán (thay sổ quỹ / bảng chuyển tiền website) (đóng góp)
import { uuidv7 } from '@tgs/pos-core'
import { CORE_BASE, KETOAN_MODULE, request } from '@/api/client'
import { useSession } from '@/api/session'
import { localBusinessDate } from '@/core/businessDate'
import type {
  CashFundBookRow, CashFundEntry, CashFundState, CashFundVoucher, CashTransferForm, CashTransferInput, CashTransferList, CashTransferRow,
  CashTransferSaveResult, FundRange,
} from './cashFund'
import { fmtMoney } from '@/core/cashFundFormat'

// Shop nối kế toán (module pos):
//   - Quỹ két: GET {Core}/cash-fund?branchCode&from&to (sổ cái TK 111 của chi nhánh, NT-BH-054) — chỉ xem; thu / chi tiền mặt khác
//     lập phiếu thu / chi ở kế toán (máy bán không lập), nên màn ẩn Ghi sổ / Xoá / Cài đặt.
//   - Phiếu chuyển tiền: chứng từ `cash_transfer` của kế toán (quyền quy:chuyen-tien-xem / -lap trên vé máy bán) — POST {Core}/documents
//     trạng thái "đã gửi" (phía chuyển ghi sổ ngay), kế toán xác nhận đã nhận tiền ở kế toán. Sửa = gửi bản mới cùng mã khi chưa xác nhận.
// Kết quả đổi sang khuôn cũ của màn (CashFundState, CashTransferRow…) để giữ giao diện, Excel.

export const quyReady = () => KETOAN_MODULE && !!useSession.getState().branchCode
const branch = () => useSession.getState().branchCode ?? ''
const core = { base: CORE_BASE }

const shiftDay = (ymd: string, days: number) => {
  const d = new Date(`${ymd}T00:00:00Z`)
  d.setUTCDate(d.getUTCDate() + days)
  return d.toISOString().slice(0, 10)
}

type KBook = { date: string; opening: number; cashSale: number; cashRefund: number; transferOut: number; transferIn: number; otherIn: number; otherOut: number; closing: number }
type KEntry = { id: string; docType: string; typeLabel: string; docNo: string; docDate: string; thu: number; chi: number; description: string; counterparty: string }
type KFund = { branchCode: string; from: string; to: string; opening: number; balance: number; book: KBook[]; entries: KEntry[] }

/** Sổ quỹ két từ kế toán → khuôn CashFundState của màn (khoảng rỗng = 30 ngày tới hôm nay như trang cũ). */
export async function ketoanCashFund(r: FundRange, signal?: AbortSignal): Promise<CashFundState> {
  const today = localBusinessDate()
  const to = r.to || today
  const from = r.from || shiftDay(to, -29)
  const k = (await request<KFund>('/cash-fund', { ...core, query: { branchCode: branch(), from, to }, signal })).data
  const book: CashFundBookRow[] = k.book
    .filter((b) => b.cashSale || b.cashRefund || b.transferOut || b.transferIn || b.otherIn || b.otherOut)
    .map((b) => ({
      date: b.date, opening: b.opening, cash_sale: b.cashSale, manual_in: b.otherIn + b.transferIn, cash_refund: b.cashRefund,
      deposit: b.transferOut, manual_out: b.otherOut, closing: b.closing,
    }))
    .reverse()
  const transfers = k.entries.filter((e) => e.docType === 'cash_transfer')
  const others = k.entries.filter((e) => e.docType !== 'cash_transfer')
  const entries: CashFundEntry[] = others.map((e, i) => ({
    entry_id: i + 1, entry_code: e.docNo, entry_type: e.docType, type_label: e.typeLabel, direction: e.chi > 0 ? 2 : 1,
    amount: e.chi > 0 ? e.chi : e.thu, entry_date: e.docDate, note: [e.counterparty, e.description].filter(Boolean).join(' — '), user_name: '',
  }))
  const vouchers: CashFundVoucher[] = transfers.map((e, i) => ({
    voucher_id: i + 1, code: e.docNo, amount: e.chi || e.thu, date: e.docDate, status: e.chi > 0 ? 1 : 2, note: e.description,
  }))
  const sum = (f: (b: KBook) => number) => k.book.reduce((s, b) => s + f(b), 0)
  const negative = k.balance < 0
  return {
    from, to, today, open_date: from, balance: k.balance,
    status: {
      code: negative ? 'negative' : 'ok', label: negative ? 'Quỹ âm — kiểm tra lại' : 'Theo sổ kế toán', tone: negative ? 'danger' : 'good',
      note: negative ? `Sổ kế toán ghi tiền mặt âm ${fmtMoney(-k.balance)}đ: thiếu phiếu thu / tồn đầu kỳ, báo kế toán.` : 'Số tiền mặt lấy từ sổ cái kế toán (TK 111 của cửa hàng).',
    },
    settings: { alert_amount: 0, alert_days: 0 },
    entry_types: {},
    summary: {
      cash_sale_today: k.book.find((b) => b.date === today)?.cashSale ?? 0, cash_sale_range: sum((b) => b.cashSale),
      refund_range: sum((b) => b.cashRefund), deposit_range: sum((b) => b.transferOut), manual_in: sum((b) => b.otherIn + b.transferIn),
      manual_out: sum((b) => b.otherOut), company_float: 0,
    },
    book, entries, entries_before: [], opening_balance: k.opening, before_open: 0, vouchers, shop_name: useSession.getState().branches.find((b) => b.code === branch())?.name ?? branch(),
  } as CashFundState
}

// ── Phiếu chuyển tiền ─────────────────────────────────────────────────────────────────────────────────────────────────────

type KBranch = { code: string; name: string; isActive?: boolean }
type KBank = { code: string; bankName: string; accountNo: string; holder?: string; branchCode?: string | null; isActive?: boolean }
type KReason = { code: string; name: string; kind?: string; isActive?: boolean }
type KDocRow = { id: string; docNo: string; docDate: string; total: number; status: string; branchCode: string; description: string }
type KCashTransfer = {
  id: string; docKey: string; version: number; docNo: string; docDate: string; status: string;
  payload: {
    branchCode: string; toBranchCode: string; fromMethodCode?: string; toMethodCode?: string; fromBankCode?: string; toBankCode?: string; reasonCode?: string;
    toReasonCode?: string; description?: string; status?: string; totals?: { total: number }; employee?: { code: string; name: string }
  }
  receiptConfirmation: { confirmedBy: string; confirmedAt: string; valid: boolean } | null
}

const SHIFTS = ['Ca 1', 'Ca 2']

async function catalogs(signal?: AbortSignal) {
  const [b, k, r] = await Promise.all([
    request<KBranch[]>('/branches', { ...core, signal }),
    request<KBank[]>('/bank-accounts', { ...core, signal }),
    request<KReason[]>('/posting/reasons', { ...core, signal }),
  ])
  const branches = b.data.filter((x) => x.isActive !== false).map((x) => ({ code: x.code, srid: x.code, name: x.name }))
  const banks = k.data.filter((x) => x.isActive !== false).map((x) => ({ code: x.code, id: x.code, name: `${x.bankName} ${x.accountNo}`.trim() }))
  const reasons = r.data.filter((x) => x.isActive !== false)
  return {
    branches, banks,
    reasons_chi: reasons.filter((x) => x.kind === 'payment').map((x) => ({ code: x.code, name: x.name })),
    reasons_thu: reasons.filter((x) => x.kind === 'receipt').map((x) => ({ code: x.code, name: x.name })),
  }
}

async function detail(id: string, signal?: AbortSignal) {
  const d = (await request<KCashTransfer>(`/documents/${encodeURIComponent(id)}`, { ...core, signal })).data
  return { ...d, docDate: String(d.docDate).slice(0, 10) }
}

const label = (code: string | undefined, list: { code: string; name: string }[]) => {
  if (!code) return ''
  const x = list.find((i) => i.code === code)
  return x ? `${x.code} — ${x.name}` : code
}

/** Danh sách: phiếu chuyển tiền của chi nhánh shop (100 phiếu mới nhất), kèm trạng thái kế toán xác nhận. */
export async function ketoanTransfers(signal?: AbortSignal): Promise<CashTransferList> {
  const [list, cat] = await Promise.all([
    request<KDocRow[]>('/documents', { ...core, query: { docType: 'cash_transfer', branchCodes: branch(), page: 1, pageSize: 100 }, signal }),
    catalogs(signal),
  ])
  const today = localBusinessDate()
  const docs = await Promise.all(list.data.filter((d) => d.status !== 'cancelled').map((d) => detail(d.id, signal)))
  const rows: CashTransferRow[] = docs.map((d) => {
    const p = d.payload
    const done = !!d.receiptConfirmation?.valid
    return {
      ct_id: d.id, ct_code: d.docNo, from_label: label(p.branchCode, cat.branches), to_label: label(p.toBranchCode, cat.branches),
      from_bank_label: p.fromBankCode ? label(p.fromBankCode, cat.banks) : 'Tiền mặt két', to_bank_label: p.toBankCode ? label(p.toBankCode, cat.banks) : 'Tiền mặt',
      amount: p.totals?.total ?? 0, amount_fmt: fmtMoney(p.totals?.total ?? 0), status_label: done ? 'Kế toán đã xác nhận' : 'Chờ kế toán xác nhận',
      transfer_date: d.docDate, reason_code: p.reasonCode ?? null, recv_reason_code: p.toReasonCode ?? null, description: p.description ?? null,
      nv_name: p.employee?.name ?? null, can_edit: !done && d.docDate === today,
      ...(done ? { approved_by: d.receiptConfirmation!.confirmedBy, approved_date: d.receiptConfirmation!.confirmedAt.slice(0, 10) } : {}),
    }
  })
  return { rows, total: rows.length, branch_code: branch(), accounting_ready: true } as CashTransferList
}

/** Form tạo / sửa: danh mục chi nhánh / ngân hàng / lý do của kế toán; ngày luôn hôm nay; sửa thì điền theo phiếu. */
export async function ketoanTransferForm(editId: number | string, signal?: AbortSignal): Promise<CashTransferForm> {
  const cat = await catalogs(signal)
  const today = localBusinessDate()
  const hour = new Date().getHours()
  const base = {
    from_srid: branch(), from_code: branch(), reason_code: '', recv_reason_code: '', shift: SHIFTS[hour < 14 ? 0 : 1]!, date: today,
    description: '', code_preview: 'Tự cấp khi lưu',
  }
  if (!editId) return { ...cat, shifts: SHIFTS, accounting_ready: true, form: base, edit_ct_id: 0, edit_denied: false } as CashTransferForm
  const d = await detail(String(editId), signal)
  const p = d.payload
  const denied = !!d.receiptConfirmation?.valid || d.docDate !== today
  return {
    ...cat, shifts: SHIFTS, accounting_ready: true, edit_ct_id: editId as unknown as number, edit_denied: denied,
    form: {
      ...base, from_code: p.branchCode, from_srid: p.branchCode, from_bank_code: p.fromBankCode ?? '', to_code: p.toBranchCode, recv_bank_code: p.toBankCode ?? '',
      amount: p.totals?.total ?? 0, reason_code: p.reasonCode ?? '', recv_reason_code: p.toReasonCode ?? '', date: d.docDate, description: p.description ?? '',
      code_preview: d.docNo,
    },
  } as CashTransferForm
}

/** Lưu: chứng từ cash_transfer trạng thái "đã gửi". Sửa = cùng docKey, version + 1 (kế toán chưa xác nhận). */
export async function ketoanSaveTransfer(input: CashTransferInput, editId: number | string = 0): Promise<CashTransferSaveResult> {
  const prev = editId ? await detail(String(editId)) : null
  const date = input.transfer_date || localBusinessDate()
  const stamp = date.replace(/-/g, '').slice(2) + new Date().toTimeString().slice(0, 8).replace(/:/g, '')
  const from = input.from_code || branch()
  const doc = {
    docType: 'cash_transfer',
    docKey: prev?.docKey ?? `pos-ct:${from}:${uuidv7()}`,
    version: prev ? prev.version + 1 : 1,
    docNo: prev?.docNo ?? `CT${from}${stamp}`,
    docDate: date,
    branchCode: from,
    toBranchCode: input.to_code ?? '',
    fromMethodCode: input.from_bank_id ? 'CK' : 'TM',
    toMethodCode: input.to_bank_id ? 'CK' : 'TM',
    ...(input.from_bank_id ? { fromBankCode: input.from_bank_id } : {}),
    ...(input.to_bank_id ? { toBankCode: input.to_bank_id } : {}),
    ...(input.reason_code ? { reasonCode: input.reason_code } : {}),
    ...(input.recv_reason_code ? { toReasonCode: input.recv_reason_code } : {}),
    description: [input.description?.trim(), input.shift ? `(${input.shift})` : ''].filter(Boolean).join(' '),
    status: 'sent',
    sourceSystem: 'pos',
    totals: { total: Number(input.amount) || 0 },
  }
  const res = (await request<{ docKey: string; status: string; error?: { message: string } }>('/documents', {
    ...core, method: 'POST', body: doc, idempotencyKey: uuidv7(),
  })).data
  if (res.status === 'error') throw new Error(res.error?.message || 'Kế toán không nhận phiếu chuyển tiền.')
  return { ok: true, ct_id: (prev?.id ?? 0) as unknown as number, code: doc.docNo, message: `Đã lưu phiếu ${doc.docNo} — chờ kế toán xác nhận đã nhận tiền.` }
}
