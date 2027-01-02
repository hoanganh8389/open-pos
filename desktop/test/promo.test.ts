// [2027-01-02 Võ Hoàng] G11 — kiểm lại KM ở máy (promoCheck.ts) ra cùng kết luận với TGS_POS_Promo_Check của WP trên giỏ mẫu BH18 (đóng góp)
import { execFileSync } from 'node:child_process'
import { mkdtempSync, readFileSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'
import type { LocalPolicyDef } from '@tgs/pos-core'
import { checkPromo, type PromoCtx } from '../src/server/promoCheck'

// Giỏ mẫu KM (tests/golden-carts/km-mau.json, ~1.000 giỏ BH18: evaluatePolicies TS == PHP). Từ mỗi giỏ dựng đơn máy bán sẽ gửi (quà / tiền
// giảm đúng như Core tính) và ba bản sửa: tặng thừa 1 quà, giảm thừa 1 đồng, bản chương trình cũ. Máy (TS) và WP (PHP) phải cùng kết luận
// (đạt hay mã lỗi) ở MỌI ca. PHP chạy bằng php CLI (PHP_BIN hoặc php trên PATH — cổng của repo cũng cần php).
type KmCart = { id: string; defs: LocalPolicyDef[]; availability: Record<string, { skip?: string }>; request: Record<string, any>; expected: Record<string, any> }
const root = fileURLToPath(new URL('../..', import.meta.url))
const km = JSON.parse(readFileSync(join(root, 'tests/golden-carts/km-mau.json'), 'utf8')) as { carts: KmCart[] }

type Case = { id: string; draft: Record<string, any>; ratio: Record<string, number>; defs: LocalPolicyDef[]; ctx: PromoCtx }

function casesOf(c: KmCart): Case[] {
  const e = c.expected
  const req = c.request
  const lines: Record<string, any>[] = (req.lines as any[]).map((l) => ({ lineId: l.lineKey, sku: l.sku, unitName: 'C', unitQty: l.qty, clientUnitPrice: l.price ?? 0 }))
  const disc = new Map<string, { amount: number; ref: any }>()
  for (const d of e.discounts as any[]) {
    const cur = disc.get(d.lineKey)
    disc.set(d.lineKey, { amount: (cur?.amount ?? 0) + d.amount, ref: cur?.ref ?? d.policyRef })
  }
  for (const l of lines) {
    const d = disc.get(l.lineId)
    if (d) Object.assign(l, { promoDiscount: Math.round(d.amount), policyRef: d.ref })
  }
  ;(e.gifts as any[]).forEach((g, i) => lines.push({ lineId: `g${i}`, sku: g.sku, unitName: 'C', unitQty: g.qty, clientUnitPrice: 0, isGift: true, giftKey: `${g.policyRef.key}|${g.sku}`, policyRef: g.policyRef }))
  const customer: Record<string, string> = { phone: '0912345678', name: 'Khách', ...(req.customer?.birthday ? { birthday: req.customer.birthday } : {}), ...(req.customer?.memberLevel ? { memberLevel: req.customer.memberLevel } : {}) }
  const base = { lines, customer, policyRefs: (e.policyRefs as any[]).map((p) => ({ key: p.key, version: p.version, hash: p.hash })) }
  const ratio = Object.fromEntries(lines.map((l) => [l.lineId, 1]))
  const ctx: PromoCtx = { branch: req.branchCode ?? '', docDate: req.docDate, channel: req.channel ?? '', channelKind: req.channelKind ?? '', at: req.at ?? { time: '10:00', weekday: 3 }, availability: c.availability ?? {} }
  const out: Case[] = [{ id: `${c.id} | đúng`, draft: base, ratio, defs: c.defs, ctx }]
  const clone = () => JSON.parse(JSON.stringify(base)) as typeof base
  const gi = lines.findIndex((l) => l.isGift)
  if (gi >= 0) {
    const d = clone()
    d.lines[gi]!.unitQty += 1
    out.push({ id: `${c.id} | thừa quà`, draft: d, ratio, defs: c.defs, ctx })
  }
  const di = lines.findIndex((l) => l.promoDiscount > 0)
  if (di >= 0) {
    const d = clone()
    d.lines[di]!.promoDiscount += 1
    out.push({ id: `${c.id} | thừa giảm`, draft: d, ratio, defs: c.defs, ctx })
  }
  if (base.policyRefs.length && (gi >= 0 || di >= 0)) {
    const d = clone()
    d.policyRefs[0]!.hash = 'bản-cũ'
    out.push({ id: `${c.id} | bản cũ`, draft: d, ratio, defs: c.defs, ctx })
  }
  return out
}

const PHP_RUNNER = `<?php
define('ABSPATH', $argv[1] . '/');
require $argv[1] . '/includes/promo-core/class-tgs-pos-promo-js.php';
require $argv[1] . '/includes/promo-core/class-tgs-pos-promo-core.php';
require $argv[1] . '/includes/promo-core/class-tgs-pos-promo-check.php';
$cases = json_decode(file_get_contents($argv[2]), true);
$out = [];
foreach ($cases as $c) {
  $defs = array_map(static function ($d) { $o = json_decode(json_encode($d)); $a = (array) $o; return $a; }, $c['defs']);
  $ctx = $c['ctx'];
  $r = TGS_POS_Promo_Check::check($c['draft'], $c['ratio'], $defs, ['branch' => $ctx['branch'], 'docDate' => $ctx['docDate'], 'channel' => $ctx['channel'], 'channelKind' => $ctx['channelKind'], 'at' => $ctx['at'], 'availability' => $ctx['availability']]);
  $out[] = $r === null ? null : $r['code'];
}
echo json_encode($out);
`

function php(): string | null {
  const bin = process.env.PHP_BIN ?? 'php'
  try {
    execFileSync(bin, ['-v'], { stdio: 'ignore' })
    return bin
  } catch {
    return null
  }
}

const cases = km.carts.flatMap(casesOf).filter((c) => c.draft.lines.some((l: any) => l.isGift || l.promoDiscount > 0))
const bin = php()

describe('kiểm lại khuyến mại: máy (TS) == WP (PHP)', () => {
  it('đủ ca có quà / giảm, có cả ca đạt và ca bị chặn', () => {
    expect(cases.length).toBeGreaterThan(600)
    const ts = cases.map((c) => checkPromo(c.draft, c.ratio, c.defs, c.ctx)?.code ?? null)
    expect(ts.filter((x) => x === null).length).toBeGreaterThan(200)
    for (const code of ['PROMO_INVALID', 'PROMO_CHANGED']) expect(ts).toContain(code)
  })

  it.skipIf(!bin)('mọi ca: cùng kết luận với TGS_POS_Promo_Check (php CLI)', () => {
    const dir = mkdtempSync(join(tmpdir(), 'g11-km-'))
    writeFileSync(join(dir, 'run.php'), PHP_RUNNER)
    writeFileSync(join(dir, 'cases.json'), JSON.stringify(cases.map(({ draft, ratio, defs, ctx }) => ({ draft, ratio, defs, ctx }))))
    const phpOut = JSON.parse(execFileSync(bin!, ['-n', '-d', 'memory_limit=1G', join(dir, 'run.php'), root.replace(/[\\/]$/, ''), join(dir, 'cases.json')], { encoding: 'utf8', maxBuffer: 64 << 20 })) as (string | null)[]
    expect(phpOut).toHaveLength(cases.length)
    const bad = cases.flatMap((c, i) => {
      const t = checkPromo(c.draft, c.ratio, c.defs, c.ctx)?.code ?? null
      return t === phpOut[i] ? [] : [`${c.id}: máy ${t}, WP ${phpOut[i]}`]
    })
    expect(bad).toEqual([])
  }, 120_000)
})
