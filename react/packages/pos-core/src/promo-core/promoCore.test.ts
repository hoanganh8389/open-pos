// @vitest-environment node
// [2026-12-25 Võ Hoàng] G7 — kiểm bản chép luật Core: vectors của Core, bộ tính tại chỗ, bộ sắp chữ, tệp ca đóng băng cho PHP (đóng góp)
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { SALE_RULE_CONTRACTS, evaluateLocalPolicies, jsLocaleCompare, type LocalPolicyDef } from './index'
import { CTX_COUNT, KM_COUNT, KM_FIXED, contextCarts, kmCarts, vectorFile, type CtxCart, type CtxFile, type KmFile, type VectorFile } from './golden'
import { classChain, fillClasses, fillLots } from './context'

const VEC = resolve(process.cwd(), '../tests/golden-carts/km-vectors.json')
const KM = resolve(process.cwd(), '../tests/golden-carts/km-mau.json')
const CTX = resolve(process.cwd(), '../tests/golden-carts/km-ngu-canh.json')

describe('promo-core — 12 khuôn Core', () => {
  it('đủ 12 khuôn miền sale, id không trùng', () => {
    const ids = SALE_RULE_CONTRACTS.map((c) => c.id)
    expect(ids).toEqual(['sale.promo.buy_x_get_y@1', 'sale.program.gift@1', 'sale.program.discount@1', 'sale.promo.tiered@1', 'sale.promo.order_discount@1',
      'sale.promo.order_gift@1', 'sale.promo.combo@1', 'sale.promo.cheapest_free@1', 'sale.promo.price_lines@2', 'sale.promo.buy_x_get_y@2', 'sale.promo.order_gift@2', 'sale.promo.pool_combo@2'])
  })
  for (const c of SALE_RULE_CONTRACTS) {
    describe(c.id, () => {
      for (const v of c.describe().vectors) {
        it(v.name, () => {
          // Như test vectors của Core (T031-RC-3): hàm thuần trên tham số của ca ra đúng đầu ra chuẩn.
          expect(c.evaluate(v.params, v.input)).toEqual(v.output)
          expect(c.params.safeParse(v.params).success).toBe(true)
        })
      }
    })
  }
})

describe('bộ sắp chữ (localeCompare viết tay cho PHP)', () => {
  it('khớp localeCompare trên 50.000 cặp mã / khoá dòng', () => {
    const alpha = 'aAbBkKzZ0159_-.: '
    let seed = 7
    const rnd = () => ((seed = (seed * 1103515245 + 12345) >>> 0) / 4294967296)
    const gen = () => { let s = ''; const n = 1 + Math.floor(rnd() * 6); for (let i = 0; i < n; i++) s += alpha[Math.floor(rnd() * alpha.length)]; return s }
    for (let k = 0; k < 50_000; k++) {
      const a = gen(); const b = gen()
      expect([a, b, jsLocaleCompare(a, b)]).toEqual([a, b, Math.sign(a.localeCompare(b))])
    }
  })
})

const def = (over: Partial<LocalPolicyDef>): LocalPolicyDef => ({
  policyKey: 'KM-A', policyId: 'ban-hang:KM-A', version: 1, ruleContract: 'sale.promo.buy_x_get_y@2', ownerModule: 'ban-hang', store: 'inline', scope: {},
  effectiveFrom: '2026-12-01', effectiveTo: null, contentHash: 'h1',
  params: { buy: { items: [{ sku: 'SUA400', qty: 2 }], mode: 'each' }, get: { options: [{ sku: 'BINH01', qty: 1 }], choose: 1 }, repeat: true }, ...over,
})

describe('evaluateLocalPolicies — như evaluatePolicies của Core', () => {
  it('mua 2 SUA400 tặng 1 BINH01: 4 hộp → 2 bình, policyRef + băm', () => {
    const r = evaluateLocalPolicies([def({})], { docDate: '2026-12-25', branchCode: 'CN01', lines: [{ lineKey: 'l1', sku: 'SUA400', qty: 4, price: 216_000 }] })
    expect(r.gifts).toEqual([{ sku: 'BINH01', qty: 2, isGift: true, policyRef: { key: 'KM-A', version: 1, line: 'gift' } }])
    expect(r.policyRefs).toEqual([{ key: 'KM-A', version: 1, hash: 'h1', policyId: 'ban-hang:KM-A' }])
  })
  it('bản phủ ngày: bản 2 từ 20/12 thay bản 1; trước 20/12 dùng bản 1', () => {
    const defs = [def({ effectiveTo: '2026-12-19' }), def({ version: 2, effectiveFrom: '2026-12-20', contentHash: 'h2', params: { ...(def({}).params as object), get: { options: [{ sku: 'BINH01', qty: 2 }], choose: 1 } } })]
    const line = [{ lineKey: 'l1', sku: 'SUA400', qty: 2, price: 1 }]
    expect(evaluateLocalPolicies(defs, { docDate: '2026-12-25', lines: line }).gifts[0]!.qty).toBe(2)
    expect(evaluateLocalPolicies(defs, { docDate: '2026-12-10', lines: line }).gifts[0]!.qty).toBe(1)
    expect(evaluateLocalPolicies(defs, { docDate: '2026-11-30', lines: line }).gifts).toEqual([])
  })
  it('hết hiệu lực / ngoài chi nhánh / bộ kiểm hạn mức bỏ qua kèm lý do', () => {
    const r = evaluateLocalPolicies([def({ scope: { branchCodes: ['CN02'] } }), def({ policyKey: 'KM-B', store: 'module' })], { docDate: '2026-12-25', branchCode: 'CN01', lines: [{ lineKey: 'l1', sku: 'SUA400', qty: 2 }] },
      { availability: (d) => (d.policyKey === 'KM-B' ? { skip: 'hết hạn mức' } : {}) })
    expect(r.skipped).toEqual([{ key: 'KM-A', version: 1, reason: 'ngoài phạm vi chi nhánh' }, { key: 'KM-B', version: 1, reason: 'hết hạn mức' }])
  })
  it('docDate sai khuôn → lỗi', () => {
    expect(() => evaluateLocalPolicies([], { docDate: '25/12/2026', lines: [] })).toThrow()
  })
})

// [2026-12-30 Võ Hoàng] G7 — điền nhóm / nhãn / lô như Core (đóng góp)
describe('điền ngữ cảnh như Core (withClasses / withLots)', () => {
  it('nhóm kèm mọi nhóm cha; vòng lặp / cha không có dừng; tối đa 20 cấp', () => {
    expect(classChain('SUA-BOT-1', { 'SUA-BOT-1': 'SUA-BOT', 'SUA-BOT': 'SUA', SUA: null })).toEqual(['SUA-BOT-1', 'SUA-BOT', 'SUA'])
    expect(classChain('V1', { V1: 'V2', V2: 'V1' })).toEqual(['V1', 'V2'])
    expect(classChain(null, {})).toEqual([])
    const deep: Record<string, string> = {}
    for (let i = 0; i < 30; i++) deep[`G${i}`] = `G${i + 1}`
    expect(classChain('G0', deep)).toHaveLength(20)
  })
  it('mã không có ở danh mục → [] / null; dòng đã có nhóm / nhãn giữ nguyên', () => {
    const out = fillClasses([{ lineKey: 'a', sku: 'X', qty: 1 }, { lineKey: 'b', sku: 'A', qty: 1, groupCodes: ['G'], brandCode: null }], { A: { g: ['H'], b: 'VNM' } })
    expect(out.map((l) => [l.groupCodes, l.brandCode])).toEqual([[[], null], [['G'], null]])
  })
  it('dự phân lô: hạn gần trước, hai dòng cùng mã lấy nối tiếp, thiếu tồn = lô trống, không chi nhánh → không điền', () => {
    const pool = [{ sku: 'A', lotNo: 'L1', expDate: '2026-12-05', qty: 2 }, { sku: 'A', lotNo: 'L2', expDate: '2027-01-01', qty: 1 }]
    const out = fillLots([{ lineKey: 'a', sku: 'A', qty: 1.5 }, { lineKey: 'b', sku: 'A', qty: 3 }], 'CN01', pool)
    expect(out.map((l) => l.lots)).toEqual([[{ lotNo: 'L1', expDate: '2026-12-05', qty: 1.5 }], [{ lotNo: 'L1', expDate: '2026-12-05', qty: 0.5 }, { lotNo: 'L2', expDate: '2027-01-01', qty: 1 }, { lotNo: '', expDate: null, qty: 1.5 }]])
    expect(fillLots([{ lineKey: 'a', sku: 'A', qty: 1 }], undefined, pool)[0]!.lots).toBeUndefined()
    expect(pool[0]!.qty).toBe(2)
  })
})

describe('tệp ca đóng băng cho PHP (cổng TS == PHP)', () => {
  if (process.env.UPDATE_GOLDEN === '1') {
    it('ghi lại km-vectors.json + km-mau.json', () => {
      mkdirSync(dirname(VEC), { recursive: true })
      writeFileSync(VEC, JSON.stringify(vectorFile()) + '\n')
      writeFileSync(KM, JSON.stringify(kmCarts()) + '\n')
      writeFileSync(CTX, JSON.stringify(contextCarts()) + '\n')
      expect(existsSync(VEC) && existsSync(KM) && existsSync(CTX)).toBe(true)
    })
    return
  }
  it(`km-ngu-canh.json: ${CTX_COUNT} giỏ điền nhóm / nhãn / lô như Core, phủ đủ nhánh`, () => {
    const file = JSON.parse(readFileSync(CTX, 'utf8')) as CtxFile
    expect(file).toEqual(JSON.parse(JSON.stringify(contextCarts())))
    let classed = 0, lotted = 0, applied = 0, noBranch = 0
    const ctxKeys = (c: CtxCart) => new Set(c.defs.filter((d) => /groupCodes|brandCodes|lotFilter/.test(JSON.stringify(d.params))).map((d) => d.policyKey))
    for (const c of file.carts) {
      if (c.filled.some((l) => (l.groupCodes ?? []).length > 0)) classed++
      if (c.filled.some((l) => (l.lots ?? []).some((x) => x.lotNo !== ''))) lotted++
      if (!c.request.branchCode) noBranch++
      const k = ctxKeys(c)
      applied += c.expected.applied.filter((a) => k.has(a.policyRef.key)).length
    }
    expect(classed).toBeGreaterThan(200)
    expect(lotted).toBeGreaterThan(150)
    expect(applied).toBeGreaterThan(80) // chương trình có phạm vi nhóm / nhãn hoặc lọc lô được áp
    expect(noBranch).toBeGreaterThan(10)
  })
  it('km-vectors.json đúng bộ sinh hiện tại (vectors Core + ca khuôn)', () => {
    const file = JSON.parse(readFileSync(VEC, 'utf8')) as VectorFile
    expect(file).toEqual(JSON.parse(JSON.stringify(vectorFile())))
    expect(file.vectors.length).toBeGreaterThan(80)
    expect(file.schema.filter((s) => !s.ok).length).toBeGreaterThan(200)
  })
  it(`km-mau.json: ${KM_COUNT} giỏ BH18, bộ tính hiện tại ra đúng kết quả đã đóng băng`, () => {
    const file = JSON.parse(readFileSync(KM, 'utf8')) as KmFile
    expect(file.carts).toHaveLength(KM_COUNT + KM_FIXED)
    const first = file.carts[0]!.expected
    expect(first.gifts).toEqual([{ sku: 'BINH01', qty: 1, isGift: true, policyRef: { key: 'KM-SUA400', version: 1, line: 'gift' } }])
    expect(file).toEqual(JSON.parse(JSON.stringify(kmCarts())))
    let gifts = 0, discounts = 0, skipped = 0, capped = 0, pending = 0
    for (const c of file.carts) {
      const got = evaluateLocalPolicies(c.defs, c.request, { availability: (d) => c.availability[d.policyKey] ?? {} })
      expect(JSON.parse(JSON.stringify(got))).toEqual(c.expected)
      gifts += c.expected.gifts.length; discounts += c.expected.discounts.length; skipped += c.expected.skipped.length
      capped += c.expected.capped?.length ?? 0; pending += c.expected.pendingChoices?.length ?? 0
    }
    // Bộ ca phải phủ đủ nhánh: quà, giảm, bỏ qua, kẹp trần NĐ81, chờ chọn quà.
    expect(gifts).toBeGreaterThan(200)
    expect(discounts).toBeGreaterThan(200)
    expect(skipped).toBeGreaterThan(500)
    expect(capped).toBeGreaterThan(10)
    expect(pending).toBeGreaterThan(10)
  })
})
