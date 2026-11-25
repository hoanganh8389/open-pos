// [2026-11-25 Võ Hoàng] Giả REST WP của hai màn quỹ: Quản lý quỹ (sổ quỹ két), Phiếu chuyển tiền (đóng góp)
import { HttpResponse, http } from 'msw'
import { wpRestUrl } from '@/api/wpRest'
import { localBusinessDate } from '@/features/checkout/checkout'
import type { CashFundEntry, CashFundState, CashTransferForm, CashTransferRow } from '@/features/quy/api'

// 🧪 Máy thật: tgs_pos REST tgs-pos/v1 (TGS_POS_Quy_Rest — lõi TGS_POS_Cash_Fund_Service / TGS_POS_Cash_Transfer_Service của AJAX cũ).
// Khuôn REST của WP: thành công trả thẳng đối tượng; lỗi { code, message, data: { status } }. Chạy WP thật thì để `wpBackoffice` trong
// VITE_API_REAL. Bản giả giữ đúng luật kiểm của máy chủ (tiền > 0, chia hết 1.000, ngày không ở tương lai; chi nhánh gửi ≠ nhận…).

const wpError = (status: number, code: string, message: string) => HttpResponse.json({ code, message, data: { status } }, { status })

const ENTRY_TYPES: CashFundState['entry_types'] = {
  company_float: { label: 'Công ty cấp quỹ', direction: 1, hint: 'Tiền mặt công ty giao cho shop giữ để thối khách.' },
  opening_cash: { label: 'Tiền bán hàng còn tồn trong két', direction: 1, hint: 'Tiền bán các NGÀY TRƯỚC chưa nộp, đang nằm trong két. Đừng nhập doanh thu hôm nay — hệ thống tự cộng.' },
  other_in: { label: 'Thu khác', direction: 1, hint: 'Khoản tiền mặt khác đưa vào két.' },
  bank_deposit: { label: 'Nộp ngân hàng', direction: 2, hint: 'Chỉ nhập tay khi KHÔNG tạo phiếu Chuyển quỹ. Có phiếu rồi thì hệ thống đã tự trừ.' },
  other_out: { label: 'Chi khác', direction: 2, hint: 'Khoản tiền mặt lấy ra khỏi két vì việc khác.' },
}

const addDays = (ymd: string, n: number) => {
  const d = new Date(`${ymd}T00:00:00`)
  d.setDate(d.getDate() + n)
  return localBusinessDate(d)
}

type Db = { entries: CashFundEntry[]; seq: number; openDate: string; alertAmount: number; alertDays: number; transfers: CashTransferRow[]; ctSeq: number }
let db: Db

export function resetWpQuyMock() {
  const today = localBusinessDate()
  db = {
    seq: 3,
    openDate: addDays(today, -20),
    alertAmount: 20_000_000,
    alertDays: 3,
    entries: [
      { entry_id: 1, entry_code: 'QUY20261101-0001', entry_type: 'company_float', type_label: 'Công ty cấp quỹ', direction: 1, amount: 2_000_000, entry_date: addDays(today, -2), note: 'Chị Hoa giao quỹ đầu tháng', ref_code: '', user_name: 'Thu ngân 1', created_at: '', is_auto: 0 },
      { entry_id: 2, entry_code: 'QUY20261101-0002', entry_type: 'other_out', type_label: 'Chi khác', direction: 2, amount: 150_000, entry_date: today, note: 'Mua túi nilon', ref_code: '', user_name: 'Thu ngân 1', created_at: '', is_auto: 0 },
    ],
    ctSeq: 12,
    transfers: [
      {
        ct_id: '11', ct_code: '26002BT7A1F2', from_label: 'CN 26002 Thế Giới Sữa (giả)', to_label: 'Văn phòng công ty', from_bank_label: '', to_bank_label: 'ICB01 - VietinBank',
        amount: '3500000.00', amount_fmt: '3.500.000đ', status: '0', status_label: 'Chờ kế toán xác nhận', status_class: 'bg-amber-100 text-amber-800', transfer_date: today,
        shift_code: 'Sáng', reason_code: 'CPCT', recv_reason_code: 'TPCT', description: '26002 Thế Giới Sữa nộp tiền doanh số', nv_name: 'Thu ngân 1', can_edit: true,
      },
      {
        ct_id: '10', ct_code: '26002BT55C0D1', from_label: 'CN 26002 Thế Giới Sữa (giả)', to_label: 'Văn phòng công ty', from_bank_label: '', to_bank_label: 'ICB01 - VietinBank',
        amount: '4200000.00', amount_fmt: '4.200.000đ', status: '0', status_label: 'Kế toán đã xác nhận', status_class: 'bg-emerald-100 text-emerald-800', transfer_date: addDays(today, -1),
        shift_code: 'Chiều', reason_code: 'CPCT', recv_reason_code: 'TPCT', description: '', nv_name: 'Thu ngân 2', can_edit: false, approved_by: 'Kế toán A', approved_date: `${addDays(today, -1)} 17:30`,
      },
    ],
  }
}
resetWpQuyMock()

function fundState(from: string, to: string, shop = 'Thế Giới Sữa (giả)'): CashFundState {
  const today = localBusinessDate()
  if (!/^\d{4}-\d{2}-\d{2}$/.test(to) || to > today) to = today
  if (!/^\d{4}-\d{2}-\d{2}$/.test(from)) from = addDays(to, -29)
  if (from > to) from = to
  const live = db.entries
  const sale = (d: string) => (d >= db.openDate ? 250_000 : 0)
  // Sổ theo ngày: doanh thu giả mỗi ngày từ ngày mở sổ + bút toán tay; ngày không phát sinh bỏ qua.
  let balance = live.filter((e) => e.entry_date < from).reduce((s, e) => s + (e.direction === 2 ? -e.amount : e.amount), 0)
  for (let d = db.openDate; d < from; d = addDays(d, 1)) balance += sale(d)
  const openingBalance = balance
  const book: CashFundState['book'] = []
  for (let d = from; d <= to; d = addDays(d, 1)) {
    const day = live.filter((e) => e.entry_date === d)
    const mi = day.filter((e) => e.direction === 1).reduce((s, e) => s + e.amount, 0)
    const mo = day.filter((e) => e.direction === 2 && e.entry_type !== 'bank_deposit').reduce((s, e) => s + e.amount, 0)
    const dep = day.filter((e) => e.entry_type === 'bank_deposit').reduce((s, e) => s + e.amount, 0)
    const cs = sale(d)
    if (cs + mi + mo + dep === 0) continue
    const opening = balance
    balance = opening + cs + mi - mo - dep
    book.push({ date: d, opening, cash_sale: cs, manual_in: mi, cash_refund: 0, deposit: dep, manual_out: mo, closing: balance })
  }
  let total = live.reduce((s, e) => s + (e.direction === 2 ? -e.amount : e.amount), 0)
  for (let d = db.openDate; d <= today; d = addDays(d, 1)) total += sale(d)
  const inRange = live.filter((e) => e.entry_date >= from && e.entry_date <= to)
  const tooMuch = total >= db.alertAmount
  return {
    from, to, today, open_date: db.openDate, balance: total,
    status: tooMuch
      ? { code: 'too_much', label: 'Giữ nhiều tiền mặt — nên nộp ngân hàng', note: `Trong két đang trên ${db.alertAmount.toLocaleString('vi-VN')}đ. Gom lại và tạo phiếu chuyển quỹ cho an toàn.`, tone: 'warning' }
      : { code: 'good', label: 'Quỹ đang ở trạng thái tốt', note: 'Số dư khớp sổ và tiền mặt không bị dồn quá lâu trong két.', tone: 'good' },
    settings: { alert_amount: db.alertAmount, alert_days: db.alertDays },
    entry_types: ENTRY_TYPES,
    summary: {
      cash_sale_today: sale(today),
      cash_sale_range: book.reduce((s, r) => s + r.cash_sale, 0),
      refund_range: 0,
      deposit_range: book.reduce((s, r) => s + r.deposit, 0),
      manual_in: inRange.filter((e) => e.direction === 1).reduce((s, e) => s + e.amount, 0),
      manual_out: inRange.filter((e) => e.direction === 2 && e.entry_type !== 'bank_deposit').reduce((s, e) => s + e.amount, 0),
      company_float: inRange.filter((e) => e.entry_type === 'company_float').reduce((s, e) => s + e.amount, 0),
    },
    book: book.reverse(),
    entries: [...inRange].reverse(),
    entries_before: live.filter((e) => e.entry_date < from).reverse(),
    opening_balance: openingBalance,
    before_open: from < db.openDate ? 1 : 0,
    vouchers: [],
    shop_name: shop,
  }
}

type Body = Record<string, unknown>
const str = (v: unknown) => (v === undefined || v === null ? '' : String(v))

function transferForm(editId: number): CashTransferForm {
  const today = localBusinessDate()
  const row = db.transfers.find((t) => Number(t.ct_id) === editId && t.can_edit)
  const form: CashTransferForm['form'] = {
    from_srid: '26002', from_code: '26002', from_bank_code: '', recv_bank_code: '', reason_code: 'CPCT', recv_reason_code: 'TPCT',
    shift: 'Sáng', date: today, description: `26002 Thế Giới Sữa nộp tiền doanh số ngày ${today.split('-').reverse().join('/')}`, code_preview: `26002BT${String(db.ctSeq).padStart(5, '0')}`,
  }
  if (row) Object.assign(form, { to_code: 'VP', recv_bank_code: 'ICB01', amount: Number(row.amount), shift: row.shift_code ?? '', description: row.description ?? '', code_preview: row.ct_code })
  return {
    branches: [{ code: '26002', srid: '26002', name: 'Thế Giới Sữa' }, { code: 'VP', srid: 'VP', name: 'Văn phòng công ty' }, { code: '26003', srid: '26003', name: 'Thế Giới Sữa 3' }],
    banks: [{ code: 'ICB01', id: 'ICB01', name: 'VietinBank' }, { code: 'VCB01', id: 'VCB01', name: 'Vietcombank' }],
    reasons_chi: [{ code: 'CPCT', name: 'Phiếu Chi chuyển tiền' }],
    reasons_thu: [{ code: 'TPCT', name: 'Phiếu Thu chuyển tiền' }],
    shifts: ['Sáng', 'Chiều'],
    accounting_ready: true,
    form,
    edit_ct_id: row ? editId : 0,
    edit_denied: editId > 0 && !row,
  }
}

/** Như TGS_POS_Cash_Transfer_Service::normalize (phần kiểm không cần danh mục thật). */
function transferProblem(b: Body): string {
  const amount = Number(b.amount) || 0
  if (amount <= 0) return 'Số tiền phải lớn hơn 0.'
  const from = str(b.from_srid || b.from_code).trim()
  const to = str(b.to_srid || b.to_code).trim()
  if (!from || !to) return 'Chưa chọn chi nhánh gửi/nhận.'
  if (from.toUpperCase() === to.toUpperCase()) return 'Chi nhánh gửi và nhận đang trùng nhau.'
  const codes = transferForm(0).branches.map((x) => x.code)
  if (!codes.includes(from) || !codes.includes(to)) return `Chi nhánh ${codes.includes(from) ? to : from} không có trong danh mục chi nhánh của phần mềm kế toán.`
  return ''
}

export const wpQuyHandlers = [
  http.get(wpRestUrl('/cash-fund'), ({ request }) => {
    const u = new URL(request.url)
    return HttpResponse.json(fundState(u.searchParams.get('from') ?? '', u.searchParams.get('to') ?? ''))
  }),
  http.post(wpRestUrl('/cash-fund/entries'), async ({ request }) => {
    const b = (await request.json()) as Body
    const type = str(b.entry_type)
    const t = ENTRY_TYPES[type]
    if (!t) return wpError(422, 'invalid_type', 'Loại bút toán không hợp lệ.')
    const amount = Math.round(Number(str(b.amount).replace(/[^0-9.]/g, '')) || 0)
    if (amount <= 0) return wpError(422, 'invalid_amount', 'Số tiền phải lớn hơn 0.')
    if (amount % 1000 !== 0) return wpError(422, 'invalid_step', `Tiền mặt phải chia hết cho 1.000 (không còn tờ nhỏ hơn). Kiểm tra lại số ${amount.toLocaleString('vi-VN')}đ.`)
    const today = localBusinessDate()
    const date = /^\d{4}-\d{2}-\d{2}$/.test(str(b.entry_date)) ? str(b.entry_date) : today
    if (date > today) return wpError(422, 'future_date', 'Không ghi sổ cho ngày ở tương lai.')
    const entry: CashFundEntry = {
      entry_id: ++db.seq, entry_code: `QUY${today.replace(/-/g, '')}-${String(db.seq).padStart(4, '0')}`, entry_type: type, type_label: t.label, direction: t.direction,
      amount, entry_date: date, note: str(b.note), ref_code: '', user_name: 'Thu ngân 1', created_at: '', is_auto: 0,
    }
    db.entries.push(entry)
    return HttpResponse.json({ entry, state: fundState(str(b.from), str(b.to)) })
  }),
  http.delete(wpRestUrl('/cash-fund/entries/:id'), ({ request, params }) => {
    const id = Number(params.id)
    const i = db.entries.findIndex((e) => e.entry_id === id)
    if (i < 0) return wpError(422, 'delete_failed', 'Bút toán không tồn tại hoặc đã được xoá.')
    db.entries.splice(i, 1)
    const u = new URL(request.url)
    return HttpResponse.json({ state: fundState(u.searchParams.get('from') ?? '', u.searchParams.get('to') ?? '') })
  }),
  http.post(wpRestUrl('/cash-fund/settings'), async ({ request }) => {
    const b = (await request.json()) as Body
    const od = str(b.open_date)
    if (od) {
      if (!/^\d{4}-\d{2}-\d{2}$/.test(od)) return wpError(422, 'invalid_date', 'Ngày mở sổ không hợp lệ.')
      if (od > localBusinessDate()) return wpError(422, 'future_date', 'Ngày mở sổ không được ở tương lai.')
      db.openDate = od
    }
    const amt = Number(str(b.alert_amount).replace(/[^0-9.]/g, '')) || 0
    const days = Math.floor(Number(b.alert_days) || 0)
    if (amt > 0) db.alertAmount = amt
    if (days > 0) db.alertDays = Math.min(60, days)
    return HttpResponse.json({ state: fundState(str(b.from), str(b.to)) })
  }),

  http.get(wpRestUrl('/cash-transfers'), () =>
    HttpResponse.json({ rows: db.transfers, total: db.transfers.length, branch_code: '26002', accounting_ready: true }),
  ),
  http.get(wpRestUrl('/cash-transfers/form'), ({ request }) => {
    const id = Number(new URL(request.url).searchParams.get('edit_ct_id')) || 0
    return HttpResponse.json(transferForm(id))
  }),
  http.post(wpRestUrl('/cash-transfers'), async ({ request }) => {
    const b = (await request.json()) as Body
    const bad = transferProblem(b)
    if (bad) return wpError(400, 'save_failed', bad)
    const id = db.ctSeq++
    const code = `26002BT${String(id).padStart(5, '0')}`
    const branches = transferForm(0).branches
    const name = (c: string) => branches.find((x) => x.code === c)?.name ?? c
    const amount = Number(b.amount)
    db.transfers.unshift({
      ct_id: String(id), ct_code: code, from_label: name(str(b.from_srid)), to_label: name(str(b.to_srid)), from_bank_label: str(b.from_bank_id), to_bank_label: str(b.to_bank_id),
      amount: String(amount), amount_fmt: `${amount.toLocaleString('vi-VN')}đ`, status: '0', status_label: 'Chờ kế toán xác nhận', transfer_date: localBusinessDate(),
      shift_code: str(b.shift), reason_code: str(b.reason_code), recv_reason_code: str(b.recv_reason_code), description: str(b.description), nv_name: 'Thu ngân 1', can_edit: true,
    })
    return HttpResponse.json({ ok: true, ct_id: id, code, message: `Đã lưu phiếu ${code} (Chờ kế toán xác nhận).` })
  }),
  http.post(wpRestUrl('/cash-transfers/:id'), async ({ request, params }) => {
    const id = Number(params.id)
    const row = db.transfers.find((t) => Number(t.ct_id) === id && t.can_edit)
    if (!row) return wpError(400, 'update_failed', 'Chỉ sửa được phiếu lập hôm nay, đang chờ và kế toán chưa xác nhận nhận tiền.')
    const b = (await request.json()) as Body
    const bad = transferProblem(b)
    if (bad) return wpError(400, 'update_failed', bad)
    const amount = Number(b.amount)
    Object.assign(row, { amount: String(amount), amount_fmt: `${amount.toLocaleString('vi-VN')}đ`, description: str(b.description), shift_code: str(b.shift) })
    return HttpResponse.json({ ok: true, ct_id: id, message: `Đã cập nhật phiếu ${row.ct_code}.` })
  }),
]
