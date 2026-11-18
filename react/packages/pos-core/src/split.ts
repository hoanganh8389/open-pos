import { formatVnd, type Vnd } from './money'

// Thanh toán nhiều hình thức. Port luật POS cũ (tgs_pos/assets/js/pos-split-payment.js):
// - bày sẵn MỌI hình thức, mỗi cái một dòng, tick vào là dùng (không thêm / xoá / chọn trùng);
// - mở ra thì cả tổng đơn nằm ở DÒNG CÂN BẰNG; tick / gõ dòng khác thì phần chênh tự dồn về dòng cân bằng
//   (không sửa dòng đang gõ; dòng cân bằng chưa tick thì để lệch và báo, không tự bật hình thức người dùng không chọn);
// - voucher có mệnh giá: bội số mệnh giá, tick vào thì điền số tờ tối đa còn vừa;
// - tổng các dòng = tổng đơn đúng từng đồng: chia tiền không có tiền thối.
// Server (module pos) kiểm lại bằng chính validateSplitParts.

export type SplitMethodKind = 'cash' | 'qr' | 'transfer' | 'card' | 'voucher' | 'credit' | 'offset'
export type SplitMethod = { code: string; name: string; kind: SplitMethodKind; denomination?: Vnd }
export type SplitRow = { method: string; amount: Vnd; active: boolean }
export type SplitPart = { method: string; amount: Vnd; voucherCount?: number }

/** Hình thức nhận dồn phần chênh: QR → quẹt thẻ → tiền mặt (như POS cũ: getSplitBalanceMethod). */
export function balanceMethod(methods: readonly SplitMethod[]): string | null {
  return (methods.find((m) => m.kind === 'qr') ?? methods.find((m) => m.kind === 'card') ?? methods.find((m) => m.kind === 'cash'))?.code ?? null
}

/** Mở hộp: mỗi hình thức một dòng, cả tổng đơn ở dòng cân bằng. */
export function initialSplit(methods: readonly SplitMethod[], total: Vnd): SplitRow[] {
  const balance = balanceMethod(methods)
  return methods.map((m) => ({ method: m.code, amount: m.code === balance ? total : 0, active: m.code === balance }))
}

const sumActive = (rows: readonly SplitRow[], except = -1) =>
  rows.reduce((sum, r, i) => (i === except || !r.active ? sum : sum + Math.max(0, r.amount)), 0)

/** Còn thiếu so với tổng (âm = đang thừa), không tính dòng `except`. */
export function unassigned(rows: readonly SplitRow[], total: Vnd, except = -1): Vnd {
  return total - sumActive(rows, except)
}

function denomOf(methods: readonly SplitMethod[], code: string): number {
  return methods.find((m) => m.code === code)?.denomination ?? 0
}

function rebalance(rows: SplitRow[], methods: readonly SplitMethod[], total: Vnd, except: number): SplitRow[] {
  const code = balanceMethod(methods)
  const i = rows.findIndex((r) => r.method === code)
  if (i < 0 || i === except || !rows[i]!.active) return rows
  return rows.map((r, k) => (k === i ? { ...r, amount: Math.max(0, unassigned(rows, total, i)) } : r))
}

/** Tick / bỏ tick một dòng. Tick: điền phần còn thiếu (voucher: số tờ tối đa còn vừa). Bỏ tick: về 0. */
export function toggleSplitRow(rows: readonly SplitRow[], index: number, methods: readonly SplitMethod[], total: Vnd): SplitRow[] {
  const row = rows[index]
  if (!row) return [...rows]
  let amount = 0
  if (!row.active) {
    const missing = Math.max(0, unassigned(rows, total, index))
    const denom = denomOf(methods, row.method)
    amount = denom > 0 ? Math.floor(missing / denom) * denom : missing
  }
  const next = rows.map((r, i) => (i === index ? { ...r, active: !r.active, amount } : r))
  return rebalance(next, methods, total, index)
}

/** Gõ số tiền cho một dòng: kẹp trong [0, tổng], có tiền là đang dùng; dồn chênh về dòng cân bằng. */
export function setSplitAmount(rows: readonly SplitRow[], index: number, value: Vnd, methods: readonly SplitMethod[], total: Vnd): SplitRow[] {
  if (!rows[index]) return [...rows]
  const amount = Math.min(Math.max(0, Math.round(value)), total)
  const next = rows.map((r, i) => (i === index ? { ...r, amount, active: amount > 0 ? true : r.active } : r))
  return rebalance(next, methods, total, index)
}

/** Lỗi của riêng một dòng đang dùng; null = ổn. */
export function splitRowError(row: SplitRow, methods: readonly SplitMethod[]): string | null {
  if (!row.active) return null
  const denom = denomOf(methods, row.method)
  if (denom > 0) {
    if (row.amount <= 0) return `Cần ít nhất 1 tờ ${formatVnd(denom)}đ`
    if (row.amount % denom !== 0) return `Phải là bội số của ${formatVnd(denom)}đ — gần nhất: ${formatVnd(Math.floor(row.amount / denom) * denom)}đ`
    return null
  }
  return row.amount <= 0 ? 'Chưa nhập số tiền' : null
}

/** Câu chặn chung; null = cho chốt đơn. */
export function splitError(rows: readonly SplitRow[], methods: readonly SplitMethod[], total: Vnd): string | null {
  if (!rows.some((r) => r.active)) return 'Chọn ít nhất một hình thức thanh toán.'
  for (const r of rows) {
    const e = splitRowError(r, methods)
    if (e) return `${methods.find((m) => m.code === r.method)?.name ?? r.method}: ${e}`
  }
  const remaining = unassigned(rows, total)
  if (remaining > 0) return `Còn thiếu ${formatVnd(remaining)}đ so với tổng đơn.`
  if (remaining < 0) return `Đang thừa ${formatVnd(-remaining)}đ so với tổng đơn.`
  return null
}

/** Các phần gửi lên server: chỉ dòng đang dùng, có tiền; voucher có mệnh giá kèm số tờ. */
export function splitParts(rows: readonly SplitRow[], methods: readonly SplitMethod[]): SplitPart[] {
  return rows
    .filter((r) => r.active && r.amount > 0)
    .map((r) => {
      const denom = denomOf(methods, r.method)
      return denom > 0 ? { method: r.method, amount: r.amount, voucherCount: r.amount / denom } : { method: r.method, amount: r.amount }
    })
}

/** Kiểm phía server: hình thức có thật, không trùng, đúng mệnh giá / số tờ, tổng khớp đúng tổng đơn. */
export function validateSplitParts(parts: readonly SplitPart[], methods: readonly SplitMethod[], total: Vnd): string | null {
  if (parts.length === 0) return 'Chọn ít nhất một hình thức thanh toán.'
  const seen = new Set<string>()
  for (const p of parts) {
    const m = methods.find((x) => x.code === p.method)
    if (!m) return `Hình thức "${p.method}" không có ở chi nhánh này.`
    if (seen.has(p.method)) return `Hình thức "${m.name}" bị chọn hai lần.`
    seen.add(p.method)
    if (!Number.isInteger(p.amount) || p.amount <= 0) return `${m.name}: số tiền phải lớn hơn 0.`
    const e = splitRowError({ method: p.method, amount: p.amount, active: true }, methods)
    if (e) return `${m.name}: ${e}`
    if (m.denomination && p.voucherCount !== p.amount / m.denomination) return `${m.name}: số tờ không khớp số tiền.`
  }
  if (parts.filter((p) => methods.find((m) => m.code === p.method)?.kind === 'qr').length > 1) return 'Chỉ được một phần QR chuyển khoản.'
  const sum = parts.reduce((s, p) => s + p.amount, 0)
  if (sum !== total) return sum < total ? `Còn thiếu ${formatVnd(total - sum)}đ so với tổng đơn.` : `Đang thừa ${formatVnd(sum - total)}đ so với tổng đơn.`
  return null
}
