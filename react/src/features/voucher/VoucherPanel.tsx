import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Ticket } from 'lucide-react'
import { formatVnd } from '@tgs/pos-core'
import { api } from '@/api/client'
import { Button } from '@/components/ui/button'
import { isLocked, type InvoiceTab } from '@/features/cart/cartLogic'
import { useCart } from '@/features/cart/store'
import { voucherFace, voucherLabel, type ShopVoucher, type ShopVoucherResult } from './shopVoucher'

// Voucher TGS / hãng của khách (kế toán NT-BH-026): nhập mã hoặc chọn trong danh sách voucher còn hạn của khách. Voucher gắn SĐT khách
// nên chỉ hiện khi đã chọn khách. Máy chủ kiểm lại khi nhận đơn.
// NT-BH-050: voucher % hiện "Giảm 10%, tối đa 50.000đ"; mã lô không gắn SĐT nhập ở ô mã (vẫn cần chọn khách — đếm giới hạn mỗi khách).

const fetchVouchers = (q: { phone?: string; customer?: string; code?: string; skus: string; total: number }) =>
  api.get<ShopVoucher[]>('/pos/vouchers/customer', { ...q })

export function VoucherPanel({ tab, applied }: { tab: InvoiceTab; applied: ShopVoucherResult }) {
  const [code, setCode] = useState('')
  const [checking, setChecking] = useState(false)
  const [note, setNote] = useState<string | null>(null)
  const setShopVouchers = useCart((s) => s.setShopVouchers)
  const c = tab.customer
  const skus = [...new Set(tab.lines.map((l) => l.product.sku))].join(',')
  const total = applied.priced.totals.total + applied.priced.lines.reduce((t, l) => t + (l.voucherDiscount ?? 0), 0)
  const who = { ...(c?.phone ? { phone: c.phone } : {}), ...(c?.id ? { customer: c.id } : {}) }
  const list = useQuery({
    queryKey: ['shop-vouchers', c?.id ?? '', c?.phone ?? '', skus],
    queryFn: () => fetchVouchers({ ...who, skus, total }),
    enabled: !!c && tab.lines.length > 0,
    staleTime: 30_000,
  })
  if (!c) return null
  const locked = isLocked(tab)
  const chosen = tab.shopVouchers ?? []
  const has = (v: ShopVoucher) => chosen.some((x) => x.code === v.code)
  const toggle = (v: ShopVoucher) => setShopVouchers(tab.id, has(v) ? chosen.filter((x) => x.code !== v.code) : [...chosen, v])

  async function addCode() {
    const want = code.trim().toUpperCase()
    if (!want || chosen.some((x) => x.code === want)) return
    setChecking(true)
    setNote(null)
    try {
      const [v] = await fetchVouchers({ ...who, code: want, skus, total })
      if (!v) setNote(`Không có voucher ${want}`)
      else if (!v.usable) setNote(v.message ?? `Voucher ${want} không dùng được cho đơn này`)
      else { setShopVouchers(tab.id, [...chosen, v]); setCode('') }
    } catch (e) {
      setNote(e instanceof Error ? e.message : 'Không kiểm được voucher (mất mạng?)')
    } finally {
      setChecking(false)
    }
  }

  const available = (list.data ?? []).filter((v) => !has(v))
  return (
    <section aria-label="Voucher" className="space-y-1 rounded-lg border bg-card p-3 text-sm">
      <h2 className="flex items-center gap-2 font-semibold"><Ticket className="size-4" /> Voucher của khách</h2>
      <div className="flex gap-2">
        <input className="pos-compact-input flex-1 rounded-md border px-2 py-1" aria-label="Mã voucher" placeholder="Nhập mã voucher" value={code} readOnly={locked}
          onChange={(e) => setCode(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') void addCode() }} />
        <Button size="sm" variant="outline" disabled={locked || checking || !code.trim()} onClick={() => void addCode()}>Dùng</Button>
      </div>
      {note && <p className="text-destructive">{note}</p>}
      {chosen.map((v) => {
        const use = applied.uses.find((u) => u.code === v.code)
        const err = applied.errors[v.code]
        return (
          <div key={v.code} className="flex items-center gap-2 rounded-md border border-primary/50 bg-primary/5 px-2 py-1">
            <span className="flex-1">
              {use ? voucherLabel(use) : `Voucher ${v.code} (${v.campaignName})`}
              {use && voucherFace(v, applied.priced.lines) > use.amount && v.discountType !== 'percent' && <span className="text-muted-foreground"> · phần dư {formatVnd(v.faceValue - use.amount)} mất</span>}
              {err && <span className="block text-destructive">{err}</span>}
            </span>
            <Button size="xs" variant="outline" disabled={locked} aria-label={`Bỏ voucher ${v.code}`} onClick={() => toggle(v)}>Bỏ</Button>
          </div>
        )
      })}
      {available.map((v) => (
        <div key={v.code} className="flex items-center gap-2 rounded-md border px-2 py-1">
          <span className="flex-1 truncate">
            <span className="font-mono">{v.code}</span> · {v.campaignName} · {v.valueLabel ?? formatVnd(v.faceValue)} · {v.issuer === 'brand' ? 'hãng' : 'TGS'}
            {v.expiresOn && <span className="text-muted-foreground"> · HSD {v.expiresOn}</span>}
            {!v.usable && <span className="block text-muted-foreground">{v.message}</span>}
          </span>
          <Button size="xs" variant="outline" disabled={locked || !v.usable} aria-label={`Dùng voucher ${v.code}`} onClick={() => toggle(v)}>Dùng</Button>
        </div>
      ))}
      {list.isFetching && <p className="text-muted-foreground">Đang tải voucher của khách…</p>}
    </section>
  )
}
