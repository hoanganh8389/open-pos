import { z } from 'zod'

// G1 (KE-HOACH-DOC-LAP-KE-TOAN §5): luật dùng chung để kiểm dữ liệu kế toán gửi về máy bán. Chỉ là luật thuần (không gọi mạng,
// không đọc phiên): guard.ts ghép luật theo từng endpoint. Giá trị cụ thể không bao giờ đi vào báo lỗi (chỉ đường dẫn + tên luật).

/** Một vi phạm: đường dẫn trong dữ liệu (không chứa giá trị) + tên luật ổn định để test / nhật ký đọc được. */
export type Issue = { path: string; rule: string }

/** Trần tiền một con số (10 tỷ đồng): danh mục, đơn, ca đều nằm rất xa mức này. Quá trần = dữ liệu hỏng / độc. */
export const MAX_VND = 10_000_000_000
/** Thuế suất GTGT đầu ra được phép (kế toán: 6 loại cố định KCT / 0 / 5 / 8 / 10 / KKKN, migration 0169) — null = chưa khai. */
export const ALLOWED_TAX_RATES: ReadonlySet<number> = new Set([0, 5, 8, 10])
/** Số lẻ tối đa của số lượng / tỉ lệ ĐVT (máy bán chỉ bán theo ĐVT; bốn số lẻ là dư cho mọi tỉ lệ quy đổi). */
export const QTY_DECIMALS = 4
/** Mã phiếu: hợp đồng maxLength 12 (+ "Z" cho bill Z). */
export const MAX_CODE_LENGTH = 13

const finite = z.number().refine(Number.isFinite, 'finite')

/** Tiền VND: số nguyên, không âm, không quá trần. */
export const vnd = z.number().int().min(0).max(MAX_VND)

/** Số lượng có không quá `places` số lẻ (bỏ sai số dấu phẩy động bằng toPrecision 12 chữ số). Không phải làm tròn tiền. */
const decimalsOk = (n: number, places = QTY_DECIMALS) => Number.isInteger(Number((n * 10 ** places).toPrecision(12)))

/** Số lượng / tỉ lệ: hữu hạn, không quá 4 số lẻ. */
export const qty = finite.refine((n) => Math.abs(n) <= 1e9 && decimalsOk(n), 'quantity-precision')
export const positiveQty = qty.refine((n) => n > 0, 'positive')
/** Tồn: có thể âm (đơn mất mạng bán vượt), hữu hạn trong trần — không ép số lẻ (kế toán quy đổi ĐVT). */
export const stockQty = finite.refine((n) => Math.abs(n) <= 1e9, 'range')

/** Thuế suất: null (chưa khai) hoặc một trong 0 / 5 / 8 / 10. */
export const taxRate = z.number().nullable().refine((r) => r === null || ALLOWED_TAX_RATES.has(r), 'tax-rate-not-allowed')

export const nonEmpty = (max = 256) => z.string().trim().min(1).max(max)
/** Mã phiếu: 1–13 ký tự chữ / số / . _ - (không khoảng trắng, không ký tự điều khiển). */
export const docCode = z.string().regex(/^[A-Za-z0-9._-]{1,13}$/, 'code-format')
export const skuString = nonEmpty(64)

/** zod 4 → danh sách vi phạm, đường dẫn ghép bằng dấu chấm (items.12.price). */
export function zodIssues(error: z.ZodError, prefix = ''): Issue[] {
  return error.issues.slice(0, 20).map((i) => ({
    path: [prefix, ...i.path.map(String)].filter(Boolean).join('.') || '(root)',
    rule: i.code === 'custom' ? i.message : i.code,
  }))
}

// ---------------------------------------------------------------- Mã phiếu theo chi nhánh

/** Mã shop của kế toán (domain/codes.ts isShopCode): 1–5 chữ HOA / số. Chỉ chi nhánh dạng này mới có số bill "{shop}BT{5 số}". */
export const isShopCode = (s: string) => /^[A-Z0-9]{1,5}$/.test(s)

const lettersIndex = (s: string) => (/^[A-Z]{2}$/.test(s) ? (s.charCodeAt(0) - 65) * 26 + (s.charCodeAt(1) - 65) : -1)
const FIRST_SERIES = lettersIndex('BT')
const LAST_SERIES = 675
const SERIES_SIZE = 99_999

/** Port của kế toán domain/codes.ts shopSaleSeq: mã bán → số thứ tự liên tục; không đúng dãy của shop → null. */
export function shopSaleSeq(shop: string, code: string): number | null {
  const c = code.trim().toUpperCase()
  if (!c.startsWith(shop)) return null
  const m = /^([A-Z]{2})(\d+)$/.exec(c.slice(shop.length))
  if (!m) return null
  const idx = lettersIndex(m[1]!)
  const no = Number(m[2])
  if (idx < FIRST_SERIES || idx > LAST_SERIES || !(no > 0)) return null
  if (idx > FIRST_SERIES && idx < LAST_SERIES && no > SERIES_SIZE) return null
  return (idx - FIRST_SERIES) * SERIES_SIZE + no
}

/** Phiếu hoàn dạng shop: {shop}.B{số}. */
export function shopReturnSeq(shop: string, code: string): number | null {
  const c = code.trim().toUpperCase()
  if (!c.startsWith(shop + '.B')) return null
  const rest = c.slice(shop.length + 2)
  return /^\d+$/.test(rest) && Number(rest) > 0 ? Number(rest) : null
}

/**
 * Dải số phiếu: không trùng, tăng dần, đúng dãy của chi nhánh.
 * - Chi nhánh là mã shop (isShopCode): mọi mã phải thuộc dãy {shop}BT… (bán) / {shop}.B… (hoàn) và tăng nghiêm ngặt theo số thứ tự.
 * - Chi nhánh khác (dạng HD / TH theo tháng, hoặc mã chi nhánh không phải mã shop): cùng tiền tố thì phần số phải tăng.
 */
export function checkCodeRange(codes: readonly string[], branch: string | null, kind: 'sale' | 'return', at: string): Issue[] {
  const out: Issue[] = []
  const seen = new Set<string>()
  const shop = branch && isShopCode(branch) ? branch : null
  let lastSeq = -Infinity
  let lastPrefix: string | null = null
  let lastNo = -Infinity
  codes.forEach((code, i) => {
    const key = code.toUpperCase()
    if (seen.has(key)) out.push({ path: `${at}.${i}`, rule: 'duplicate-code' })
    seen.add(key)
    if (shop) {
      const seq = kind === 'sale' ? shopSaleSeq(shop, code) : shopReturnSeq(shop, code)
      if (seq === null) {
        out.push({ path: `${at}.${i}`, rule: 'code-foreign-branch' })
        return
      }
      if (seq <= lastSeq) out.push({ path: `${at}.${i}`, rule: 'code-not-monotonic' })
      lastSeq = seq
      return
    }
    const m = /^(.*?)(\d+)$/.exec(key)
    if (!m) return
    const no = Number(m[2])
    if (m[1] === lastPrefix && no <= lastNo) out.push({ path: `${at}.${i}`, rule: 'code-not-monotonic' })
    lastPrefix = m[1]!
    lastNo = no
  })
  return out
}

/** Một mã phiếu bán / bill Z đơn lẻ có thuộc chi nhánh không (bill Z = mã phiếu cha + "Z"). */
export function checkSingleCode(code: string, branch: string | null, kind: 'sale' | 'return', at: string): Issue[] {
  if (!branch || !isShopCode(branch)) return []
  const base = kind === 'sale' && /Z$/i.test(code) ? code.slice(0, -1) : code
  const seq = kind === 'sale' ? shopSaleSeq(branch, base) : shopReturnSeq(branch, base)
  return seq === null ? [{ path: at, rule: 'code-foreign-branch' }] : []
}

/** So mã chi nhánh không phân biệt hoa thường (bootSnapshot đã so như vậy). */
export const sameBranch = (a: unknown, b: string | null | undefined) =>
  typeof a === 'string' && !!b && a.trim().toUpperCase() === b.trim().toUpperCase()

/** SĐT về dạng 0xxxxxxxxx để so (bỏ khoảng trắng / dấu, +84 / 84 → 0). */
export function normalizePhone(p: unknown): string {
  const d = String(p ?? '').replace(/\D/g, '')
  return d.startsWith('84') && d.length >= 11 ? '0' + d.slice(2) : d
}
