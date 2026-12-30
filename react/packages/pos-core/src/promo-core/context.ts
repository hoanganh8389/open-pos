// [2026-12-30 Võ Hoàng] G7 — điền nhóm / nhãn và dự phân lô cho dòng giỏ như Core (policy-service withClasses / withLots), từ dữ liệu website đã kéo (đóng góp)
/**
 * Bản chép hàm của Core: bizcity-open-ketoan apps/api/src/modules/system/rule-contracts/policy-service.ts (withClasses, withLots @ 6d487c523).
 * Core đọc CSDL; ở đây nhận dữ liệu cầu nối đã kéo về bảng mạng WP (open-ketoan NT-BH-151):
 *   - nhóm / nhãn: GET /api/v1/item-classes/group (mã → mã cha), GET /api/v1/products (mã hàng → nhóm, nhãn);
 *   - lô: GET /api/v1/m/pos/promo/quota?lots=1 — lô còn tồn ở kho mặc định của chi nhánh, xếp mã → hạn sớm trước → không hạn cuối → số lô.
 * Khác Core đã biết (NT-BH-151): cùng hạn thì theo số lô (Core theo ngày nhập); tồn lô là số lúc kéo, không lọc theo ngày chứng từ.
 * Bản PHP cùng luật: TGS_POS_Promo_Core::class_chain / class_lookup / fill_classes / fill_lots. Cổng TS == PHP: tests/golden-carts/km-ngu-canh.json.
 */
import type { LocalEvalLine } from './evaluate'

/** Nhóm + nhãn đã biết của một mã (g: nhóm của mặt hàng kèm mọi nhóm cha). */
export type ClassInfo = { g: string[]; b: string | null }
export type ClassLookup = Record<string, ClassInfo>
export type LotRow = { sku: string; lotNo: string; expDate: string | null; qty: number }

/** Nhóm của mặt hàng kèm mọi nhóm cha — dừng khi gặp lại nhóm đã đi (vòng lặp) hoặc đủ 20 cấp (như chain của Core). */
export function classChain(group: string | null | undefined, parent: Record<string, string | null | undefined>): string[] {
  const out: string[] = []
  let c: string | null = group ?? null
  while (c && !out.includes(c) && out.length < 20) {
    out.push(c)
    c = Object.prototype.hasOwnProperty.call(parent, c) ? (parent[c] ?? null) : null
  }
  return out
}

/** Bảng tra mã → { nhóm (kèm cha), nhãn } từ nhóm / nhãn từng mã và cây nhóm. */
export function classLookup(groupOf: Record<string, string | null>, brandOf: Record<string, string | null>, parent: Record<string, string | null>): ClassLookup {
  const out: ClassLookup = {}
  for (const sku of [...new Set([...Object.keys(groupOf), ...Object.keys(brandOf)])].sort()) {
    out[sku] = { g: classChain(groupOf[sku] ?? null, parent), b: brandOf[sku] ?? null }
  }
  return out
}

/** withClasses của Core: dòng đã có nhóm / nhãn giữ nguyên; mã không có ở danh mục → [] / null (đã biết là không thuộc nhóm nào). */
export function fillClasses(lines: LocalEvalLine[], lookup: ClassLookup): LocalEvalLine[] {
  const has = (s: string) => Object.prototype.hasOwnProperty.call(lookup, s)
  return lines.map((l) => ({
    ...l,
    groupCodes: l.groupCodes ?? (has(l.sku) ? lookup[l.sku]!.g : []),
    brandCode: l.brandCode !== undefined ? l.brandCode : (has(l.sku) ? lookup[l.sku]!.b : null),
  }))
}

const r4 = (n: number) => Math.round(n * 10_000) / 10_000

/**
 * withLots của Core: dự phân lô cho dòng giỏ theo thứ tự lô đã xếp; nhiều dòng cùng mã lấy nối tiếp; phần thiếu tồn lô = lô trống
 * { lotNo: '', expDate: null } (không khớp lọc lô nào). Dòng đã có lô giữ nguyên. Không có chi nhánh → không điền.
 */
export function fillLots(lines: LocalEvalLine[], branchCode: string | undefined, pool: LotRow[]): LocalEvalLine[] {
  if (!branchCode) return lines
  const by = new Map<string, { lotNo: string; expDate: string | null; avail: number }[]>()
  for (const p of pool) {
    const list = by.get(p.sku) ?? []
    list.push({ lotNo: p.lotNo, expDate: p.expDate, avail: Number(p.qty) })
    by.set(p.sku, list)
  }
  return lines.map((l) => {
    if (l.lots) return l
    const lots: { lotNo: string; expDate: string | null; qty: number }[] = []
    let left = l.qty
    for (const a of by.get(l.sku) ?? []) {
      if (left <= 0) break
      const take = r4(Math.min(left, a.avail))
      if (take <= 0) continue
      lots.push({ lotNo: a.lotNo, expDate: a.expDate, qty: take })
      a.avail = r4(a.avail - take); left = r4(left - take)
    }
    if (left > 0) lots.push({ lotNo: '', expDate: null, qty: left })
    return { ...l, lots }
  })
}
