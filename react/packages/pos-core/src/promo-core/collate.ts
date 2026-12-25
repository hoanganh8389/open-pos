// [2026-12-25 Võ Hoàng] G7 — bản viết tay của String.prototype.localeCompare cho chữ ASCII, để bản PHP sắp thứ tự y như Core (đóng góp)
/**
 * Luật Core sắp bằng `localeCompare` (mã chương trình, khoá dòng, mã cửa hàng). PHP không có bộ sắp ICU nên bản PHP
 * (TGS_POS_Promo_Js::locale_compare) dùng đúng thuật toán dưới đây; tệp này giữ bản TS để test so với `localeCompare` thật
 * (promo-core/collate.test.ts — nhiều chục nghìn cặp) và sinh bảng thứ tự cho PHP.
 *
 * Bộ sắp gốc ICU (root, không bỏ dấu câu) với chữ ASCII in được:
 *   - mức 1: so dãy hạng ký tự (chữ hoa / thường cùng hạng) — dấu cách < dấu câu / ký hiệu (thứ tự ORDER) < chữ số < chữ cái;
 *   - bằng nhau ở mức 1: so mức 3 — chữ thường trước chữ hoa, theo vị trí;
 *   - còn bằng: 0. Ký tự ngoài ASCII in được: so theo mã (chỉ để tất định — luật không gặp).
 */
export const ORDER = " _-,;:!?.'\"()[]{}@*/\\&#%`^+<=>|~$0123456789abcdefghijklmnopqrstuvwxyz"

const RANK = new Map<string, number>([...ORDER].map((c, i) => [c, i + 1]))

function rankOf(c: string): number {
  const r = RANK.get(c.toLowerCase())
  return r ?? 1000 + c.codePointAt(0)!
}

/** Khoá so mức 1 của một chuỗi (cho test). */
export const collationKey = (s: string): number[] => [...s].map(rankOf)

export function jsLocaleCompare(a: string, b: string): number {
  const ca = [...a]
  const cb = [...b]
  const n = Math.min(ca.length, cb.length)
  for (let i = 0; i < n; i++) {
    const d = rankOf(ca[i]!) - rankOf(cb[i]!)
    if (d) return d < 0 ? -1 : 1
  }
  if (ca.length !== cb.length) return ca.length < cb.length ? -1 : 1
  for (let i = 0; i < n; i++) {
    const la = ca[i] !== ca[i]!.toLowerCase()
    const lb = cb[i] !== cb[i]!.toLowerCase()
    if (la !== lb) return la ? 1 : -1
  }
  return 0
}
