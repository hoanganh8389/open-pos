import { useState } from 'react'
import { Gift, Star, Ticket } from 'lucide-react'
import { formatVnd } from '@tgs/pos-core'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { isLocked, type InvoiceTab } from '@/features/cart/cartLogic'
import { useCart } from '@/features/cart/store'
import { addCouponCode } from '@/features/promotions/coupons'
import { cn } from '@/lib/utils'
import type { TabLoyalty } from './useTabLoyalty'
import { formatPoints } from './formatPoints'

// Điểm thành viên trên màn bán hàng: số dư + hạng + điểm sắp hết hạn, điểm đơn này sẽ tích, nút Đổi điểm (POS cũ có hộp
// đổi điểm nhưng không có nút mở). Chỉ hiện khi khách đã có hồ sơ.

const pts = formatPoints // số dư điểm: cùng cách hiện với khối Khách hàng ở màn bán

export function LoyaltyPanel({ tab, loyalty }: { tab: InvoiceTab; loyalty: TabLoyalty }) {
  const [open, setOpen] = useState(false)
  const setRedeem = useCart((s) => s.setLoyaltyRedeem)
  const setPromotions = useCart((s) => s.setPromotions)
  const locked = isLocked(tab)
  const a = loyalty.account
  const label = loyalty.program?.settings.pointLabel ?? 'điểm'
  if (loyalty.loading) return <p className="text-sm text-muted-foreground">Đang tải điểm thành viên…</p>
  // Chưa có khách có mã (khách lẻ / khách mới chưa tạo mã) hoặc chưa tải được điểm của khách: vẫn báo điểm dự kiến của đơn (hạng mặc định).
  if (!tab.customer?.id || !a) {
    if (!loyalty.earn || loyalty.earn.totalPoints <= 0) return null
    return (
      <section aria-label="Điểm thành viên" className="space-y-1 rounded-lg border bg-card p-3 text-sm">
        <h2 className="flex items-center gap-2 font-semibold">
          <Star className="size-4" /> Điểm thành viên
        </h2>
        <p className="text-success">
          Đơn này dự kiến tích +{pts(loyalty.earn.totalPoints)} {label}
        </p>
        <p className="text-muted-foreground">
          {!tab.customer
            ? 'Chưa chọn khách — chọn khách hàng (SĐT) để được cộng điểm và đổi quà.'
            : !tab.customer.id
              ? 'Khách chưa có mã — bấm "Thêm khách" để tạo khách thì đơn mới được cộng điểm.'
              : 'Chưa tải được điểm của khách — số dư, hạng và quà đổi điểm chưa hiện; thử chọn lại khách.'}
        </p>
      </section>
    )
  }

  function toggle(index: string) {
    const cur = tab.loyaltyRedeem ?? []
    setRedeem(tab.id, cur.includes(index) ? cur.filter((x) => x !== index) : [...cur, index])
  }

  return (
    <section aria-label="Điểm thành viên" className="space-y-1 rounded-lg border bg-card p-3 text-sm">
      <h2 className="flex items-center gap-2 font-semibold">
        <Star className="size-4" /> Điểm thành viên <Badge variant="secondary">{a.tierName}</Badge>
        {/* [2026-12-14 03:20 PM Võ Hoàng] nút Đổi điểm lên cùng dòng tiêu đề, bên phải — khung thấp hơn một dòng (đóng góp) */}
        {loyalty.rewards.length > 0 && (
          <Button size="sm" variant="outline" className="ml-auto font-normal" disabled={locked} onClick={() => setOpen(true)}>
            <Gift /> Đổi điểm ({loyalty.rewards.filter((r) => r.points <= a.available).length} quà đủ điểm)
          </Button>
        )}
      </h2>
      <p>
        Có <span className="font-semibold">{pts(a.available)}</span> {label}
        {a.nextTierName && <span className="text-muted-foreground"> · còn {pts(a.pointsToNext)} lên {a.nextTierName}</span>}
      </p>
      {a.expiringSoon && (
        <p className="text-warning">
          {pts(a.expiringSoon.points)} {label} hết hạn ngày {new Date(a.expiringSoon.at).toLocaleDateString('vi-VN')}
        </p>
      )}
      {loyalty.earn && loyalty.earn.totalPoints > 0 && (
        <p className="text-success">
          Đơn này tích +{pts(loyalty.earn.totalPoints)} {label}
          {loyalty.earn.multiplier > 1 && ` (×${loyalty.earn.multiplier} hạng ${a.tierName})`}
        </p>
      )}
      {loyalty.selected.length > 0 && (
        <p>
          Đổi: {loyalty.selected.map((r) => r.productName).join(', ')} (−{pts(loyalty.selectedPoints)} {label})
        </p>
      )}
      {/* Voucher đổi điểm của khách còn dùng được: bấm Dùng = áp như mã giảm giá (khung Khuyến mãi hiện tiền giảm). */}
      {(a.vouchers ?? []).map((v) => {
        const inUse = (tab.promo?.coupons ?? []).includes(v.code)
        return (
          <div key={v.code} className="flex items-center gap-2 rounded-md border px-2 py-1">
            <Ticket className="size-4 shrink-0 text-primary" />
            <span className="flex-1 truncate">
              <span className="font-mono">{v.code}</span> · {v.name}
              {v.minOrderAmount > 0 && <span className="text-muted-foreground"> · đơn từ {formatVnd(v.minOrderAmount)}</span>}
            </span>
            <Button size="xs" variant="outline" disabled={locked || inUse} aria-label={`Dùng voucher ${v.code}`} onClick={() => addCouponCode(tab, v.code, v, setPromotions)}>
              {inUse ? 'Đang dùng' : 'Dùng'}
            </Button>
          </div>
        )
      })}

      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent className="sm:max-w-lg">
          <DialogHeader>
            <DialogTitle>Đổi điểm</DialogTitle>
            <DialogDescription>
              {tab.customer.name} có {pts(a.available)} {label} · còn lại sau khi đổi: {pts(loyalty.remaining)}
            </DialogDescription>
          </DialogHeader>
          <ul className="flex max-h-96 flex-col gap-1.5 overflow-auto">
            {loyalty.rewards.map((r) => {
              const on = (tab.loyaltyRedeem ?? []).includes(r.index)
              const can = on || r.points <= loyalty.remaining
              return (
                <li key={r.index}>
                  <label className={cn('flex cursor-pointer items-center gap-3 rounded-md border p-2', on && 'border-primary/50 bg-primary/5', !can && 'cursor-not-allowed opacity-60')}>
                    <input type="checkbox" className="size-4 accent-primary" checked={on} disabled={!can} onChange={() => toggle(r.index)} aria-label={r.productName} />
                    {r.rewardType === 'voucher' ? <Ticket className="size-4 text-primary" /> : <Gift className="size-4 text-primary" />}
                    <span className="flex-1">
                      <span className="font-medium">{r.productName}</span>
                      {r.rewardType === 'product' && r.quantity > 1 && ` × ${r.quantity}`}
                      {r.voucher && (
                        <span className="block text-muted-foreground">
                          Giảm {r.voucher.discountType === 'percent' ? `${r.voucher.discountValue}%` : `${formatVnd(r.voucher.discountValue)}đ`}
                          {r.voucher.expiresInDays ? ` · dùng trong ${r.voucher.expiresInDays} ngày` : ''}
                        </span>
                      )}
                    </span>
                    <span className="font-semibold">
                      {pts(r.points)} {label}
                    </span>
                  </label>
                </li>
              )
            })}
          </ul>
          <DialogFooter>
            <Button onClick={() => setOpen(false)}>Xong</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </section>
  )
}
