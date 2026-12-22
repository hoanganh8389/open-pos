import { useState } from 'react'
import type { CoreApplied, CorePendingChoice } from './corePromotions'
import { fetchLoyaltyVoucher } from '@/api/hooks'
import type { LoyaltyVoucherDto } from '@/api/types'
import { Gift, Tag, X } from 'lucide-react'
import { toast } from 'sonner'
import { disabledReason, formatVnd, toggleRow, type PromoOutcome, type SelectionRow } from '@tgs/pos-core'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { isLocked, type InvoiceTab } from '@/features/cart/cartLogic'
import { useCart } from '@/features/cart/store'
import { addCouponCode } from './coupons'
import { khachBatBuocText } from './khachBatBuoc'
import { cn } from '@/lib/utils'

// Khung khuyến mãi của hoá đơn (thay modal khuyến mãi của POS cũ): mỗi dòng chọn một ô tick, khoá kèm lý do (hết quà /
// trùng sản phẩm với chương trình đã chọn), ô nhập mã. Tiền giảm và dòng quà hiện ngay trong giỏ.

const REASON = { out_of_stock: 'Quà đã hết tồn', conflict: 'Trùng sản phẩm với chương trình đã chọn' } as const

function rowDetail(r: SelectionRow): string {
  if (r.rowType === 'discount') {
    const price = r.promoPrice === '' ? '' : ` → ${formatVnd(r.promoPrice)}`
    return `${r.sku}${r.unitName ? ` · ${r.unitName}` : ''}: ${formatVnd(r.listPrice)}${price}`
  }
  if (r.rowType === 'lowest_gift_bundle') {
    const names = [...new Set(r.lowestGiftAllocations.map((a) => String(a.product_name ?? '')).filter(Boolean))].join(', ')
    return `Tặng ${r.giftQty} món rẻ nhất: ${names}`
  }
  return `Quà: ${r.productName} × ${r.giftQty}${r.unitName ? ` ${r.unitName}` : ''} · tồn ${r.displayStock}`
}

/** onOpenTable: mở hộp "Chọn quà tặng / giá khuyến mãi" (bảng đầy đủ như POS cũ); khung này giữ làm thông tin nhanh + ô nhập mã. */
export function PromotionPanel({ tab, outcome, loading, coreApplied, pendingChoices, onOpenTable }: { tab: InvoiceTab; outcome: PromoOutcome | null; loading: boolean; coreApplied?: CoreApplied[]; pendingChoices?: CorePendingChoice[]; onOpenTable?: () => void }) {
  const setPromotions = useCart((s) => s.setPromotions)
  const [code, setCode] = useState('')
  const locked = isLocked(tab)
  const promo = tab.promo ?? { selected: {}, coupons: [], cartSig: '' }

  if (tab.lines.length === 0) return null
  const rows = outcome?.rows ?? []
  const selected = outcome?.selected ?? {}

  function toggle(r: SelectionRow) {
    if (!outcome) return
    const res = toggleRow(r.rowKey, outcome.selected, outcome.rows)
    if (res.blocked) return void toast.warning(REASON[res.blocked])
    // Giữ nguyên cartSig: thu ngân vừa bỏ tick thì máy không tự tick lại (như POS cũ).
    setPromotions(tab.id, { ...promo, selected: { ...res.selected } })
  }

  // Như POS cũ: tra voucher đổi điểm trước, không có mới coi là mã của chương trình khuyến mãi.
  async function addCoupon() {
    const c = code.trim().toUpperCase()
    setCode('')
    if (!c || promo.coupons.includes(c)) return
    let voucher: LoyaltyVoucherDto | null = null
    try {
      voucher = await fetchLoyaltyVoucher(c)
    } catch {
      toast.warning('Không tra được voucher đổi điểm (mất mạng?) — áp như mã khuyến mãi')
    }
    addCouponCode(tab, c, voucher, setPromotions)
  }

  // NT-BH-049: chương trình quà lựa chọn — thu ngân chọn quà theo ý khách; đủ số món thì Core tính lại và thêm dòng quà.
  function chooseGift(pc: CorePendingChoice, sku: string) {
    const cur = promo.coreGiftChoice?.[pc.key] ?? []
    const next = cur.includes(sku) ? cur.filter((x) => x !== sku) : pc.choose === 1 ? [sku] : [...cur, sku].slice(-pc.choose)
    setPromotions(tab.id, { ...promo, coreGiftChoice: { ...(promo.coreGiftChoice ?? {}), [pc.key]: next } })
  }

  const removeCoupon = (c: string) =>
    setPromotions(tab.id, { ...promo, coupons: promo.coupons.filter((x) => x !== c), vouchers: (promo.vouchers ?? []).filter((v) => v.code !== c) })

  return (
    <section aria-label="Khuyến mãi" className="space-y-2 rounded-lg border bg-card p-3 text-sm">
      <h2 className="flex items-center gap-2 font-semibold">
        <Tag className="size-4" /> Khuyến mãi
        {rows.length > 0 && <Badge variant="secondary">{Object.keys(selected).length}/{rows.length}</Badge>}
        {onOpenTable && (
          <Button size="xs" variant="outline" className="ml-auto" title="Mở bảng chọn quà tặng / giá khuyến mãi" onClick={onOpenTable}>
            Khuyến mãi
          </Button>
        )}
      </h2>

      {(pendingChoices ?? []).map((pc) => {
        const cur = promo.coreGiftChoice?.[pc.key] ?? []
        return (
          <div key={pc.key} role="group" aria-label={`Chọn quà ${pc.key}`} className="space-y-1 rounded-md border border-amber-500/60 bg-amber-50 p-2 dark:bg-amber-950/30">
            <span className="flex items-center gap-1 font-medium">
              <Gift className="size-3.5 text-primary" /> {pc.key}: khách chọn {pc.choose} quà
            </span>
            {pc.problem && <span className="block text-destructive">{pc.problem}</span>}
            <div className="flex flex-wrap gap-1">
              {pc.options.map((o) => (
                <Button key={o.sku} size="xs" variant={cur.includes(o.sku) ? 'default' : 'outline'} disabled={locked} onClick={() => chooseGift(pc, o.sku)}>
                  {o.qty} × {o.sku}
                </Button>
              ))}
            </div>
          </div>
        )
      })}
      {loading ? (
        <p className="text-muted-foreground">Đang tải chương trình…</p>
      ) : coreApplied && coreApplied.length > 0 ? (
        // Máy nối kế toán: Core tính và tự áp (BH18 Chương trình khuyến mại) — liệt kê để thu ngân thấy vì sao giá giảm / có quà.
        <ul aria-label="Chương trình đang áp" className="max-h-60 space-y-1 overflow-auto">
          {coreApplied.map((a) => (
            <li key={a.key} className="rounded-md border border-primary/50 bg-primary/5 p-2">
              <span className="block font-medium">{a.key}</span>
              <span className="block text-muted-foreground">{a.explain}</span>
              {/* NT-BH-133: chương trình bắt buộc thông tin khách */}
              {a.requireCustomer?.length ? <span className="block text-amber-700">Bắt buộc thông tin khách: {khachBatBuocText(a.requireCustomer)}</span> : null}
            </li>
          ))}
        </ul>
      ) : rows.length === 0 ? (
        <p className="text-muted-foreground">Giỏ hiện chưa đủ điều kiện chương trình nào.</p>
      ) : (
        <ul className="max-h-60 space-y-1 overflow-auto">
          {rows.map((r) => {
            const reason = disabledReason(r.rowKey, selected, rows)
            const on = !!selected[r.rowKey]
            return (
              <li key={r.rowKey}>
                <label className={cn('flex cursor-pointer gap-2 rounded-md border p-2', on && 'border-primary/50 bg-primary/5', reason && 'cursor-not-allowed opacity-60')}>
                  <input type="checkbox" className="mt-0.5 size-4 accent-primary" checked={on} disabled={locked} onChange={() => toggle(r)} aria-label={`${r.promoName} — ${r.productName}`} />
                  <span className="min-w-0 flex-1">
                    <span className="flex items-center gap-1 font-medium">
                      {r.rowType !== 'discount' && <Gift className="size-3.5 shrink-0 text-primary" />}
                      {r.promoName}
                    </span>
                    <span className="block text-muted-foreground">{rowDetail(r)}</span>
                    {reason && !on && <span className="block text-destructive">{REASON[reason]}</span>}
                  </span>
                </label>
              </li>
            )
          })}
        </ul>
      )}

      <form
        className="flex gap-2"
        onSubmit={(e) => {
          e.preventDefault()
          void addCoupon()
        }}
      >
        <Input aria-label="Mã giảm giá" placeholder="Nhập mã giảm giá" value={code} disabled={locked} onChange={(e) => setCode(e.target.value)} className="h-8" />
        <Button type="submit" size="sm" variant="outline" disabled={locked || !code.trim()}>
          Áp mã
        </Button>
      </form>
      {promo.coupons.map((c) => {
        const err = outcome?.couponErrors[c]
        const applied = outcome?.applied.find((p) => p.viaCoupon && p.code === c)
        return (
          <div key={c} className={cn('flex items-center gap-2 rounded-md border px-2 py-1', err && 'border-destructive/50 text-destructive')}>
            <span className="font-mono">{c}</span>
            <span className="flex-1 truncate">{err ?? applied?.name ?? '…'}</span>
            <Button size="icon-xs" variant="ghost" aria-label={`Bỏ mã ${c}`} disabled={locked} onClick={() => removeCoupon(c)}>
              <X />
            </Button>
          </div>
        )
      })}
    </section>
  )
}
