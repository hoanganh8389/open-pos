import { useEffect, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Loader2, ReceiptText } from 'lucide-react'
import { toast } from 'sonner'
import { formatVnd, uuidv7 } from '@tgs/pos-core'
import { api, ApiError } from '@/api/client'
import { customerOverrideOf, einvoice, validTaxCode, type EinvoiceIssueResult, type EinvoiceReview, type EinvoiceSale } from '@/api/einvoice'
import type { InvoiceBuyer, Order } from '@/api/types'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { ConfirmDialog } from '@/shared/overlay/ConfirmDialog'

// Hoá đơn điện tử của một đơn (C5; docs 10 Q3 = A sửa lại): phát hành bằng tay từ POS, qua plugin tgs-viettel-invoice.
// 1. Tra phiếu bán bản sao ở WP (đơn vừa bán thì đợi bản sao ghi xong).
// 2. Đọc dòng hàng / quà / cờ dưới 24 tháng như màn review của POS cũ.
// 3. Thu ngân sửa người mua (MST, tên công ty, địa chỉ, email), bỏ tick quà KM dưới 24 tháng không gửi thuế.
// 4. Lưu người mua vào đơn PG (đi theo bản sao), rồi gọi plugin phát hành + gửi CQT. Hàng chính dưới 24 tháng → hỏi
//    xác nhận. Lần trước dở dang → chỉ "Gửi lại" (plugin không phát hành trùng).

type Props = { order: Order | null; onClose: () => void }

export function EinvoiceDialog({ order, onClose }: Props) {
  return (
    <Dialog open={order !== null} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-2xl">{order && <Panel key={order.id} order={order} onClose={onClose} />}</DialogContent>
    </Dialog>
  )
}

const MAX_WAIT = 5

function Panel({ order: initial, onClose }: { order: Order; onClose: () => void }) {
  const qc = useQueryClient()
  const [order, setOrder] = useState(initial)
  const [sale, setSale] = useState<EinvoiceSale | null>(null)
  const [review, setReview] = useState<EinvoiceReview | null>(null)
  const [loadError, setLoadError] = useState<string | null>(null)
  const [tries, setTries] = useState(0)
  const [buyer, setBuyer] = useState<InvoiceBuyer>(initial.invoiceBuyer ?? {})
  const [excluded, setExcluded] = useState<Set<string>>(new Set(initial.invoiceBuyer?.excludedSkus ?? []))
  const [busy, setBusy] = useState(false)
  const [result, setResult] = useState<EinvoiceIssueResult | null>(null)
  const [askUnder24, setAskUnder24] = useState<string[] | null>(null)

  // Bước 1–2: phiếu bán bản sao + dữ liệu review. Bản sao chưa có thì hỏi lại 2 giây một lần, tối đa MAX_WAIT lần.
  useEffect(() => {
    let alive = true
    let timer: ReturnType<typeof setTimeout> | undefined
    ;(async () => {
      try {
        const s = await einvoice.sale(order.id)
        if (!alive) return
        setSale(s)
        if (!s.mirrored || !s.saleLedgerId) {
          if (tries < MAX_WAIT) timer = setTimeout(() => alive && setTries((t) => t + 1), 2000)
          return
        }
        const r = await einvoice.review(s.saleLedgerId)
        if (!alive) return
        setReview(r)
        const c = r.customer
        setBuyer((b) => ({
          name: b.name ?? (c.name && c.name !== 'Khách lẻ' ? c.name : ''),
          companyName: b.companyName ?? c.company_name,
          taxCode: b.taxCode ?? c.tax_code,
          address: b.address ?? c.address,
          phone: b.phone ?? c.phone,
          email: b.email ?? c.email,
          ...(b.excludedSkus ? { excludedSkus: b.excludedSkus } : {}),
        }))
        setExcluded((ex) => new Set([...ex, ...r.gift_items.filter((g) => g.is_under24_promo_danger).map((g) => g.sku)]))
      } catch (e) {
        if (alive) setLoadError(e instanceof ApiError ? e.message : 'Không đọc được đơn')
      }
    })()
    return () => {
      alive = false
      if (timer) clearTimeout(timer)
    }
  }, [order.id, tries])

  const taxOk = validTaxCode(buyer.taxCode ?? '')
  const field = (k: keyof InvoiceBuyer, label: string, type = 'text') => (
    <label className="grid gap-1 text-sm">
      <span className="text-muted-foreground">{label}</span>
      <Input type={type} value={String(buyer[k] ?? '')} aria-label={label} onChange={(e) => setBuyer((b) => ({ ...b, [k]: e.target.value }))} />
    </label>
  )

  async function issue(forceUnder24: boolean) {
    if (!sale?.saleLedgerId || !review) return
    setBusy(true)
    setResult(null)
    try {
      // Người mua + dòng không gửi thuế lưu ở đơn PG trước (Q3), rồi mới phát hành.
      const payload: InvoiceBuyer = { ...buyer, excludedSkus: [...excluded], ...(forceUnder24 ? { under24Confirmed: true } : {}) }
      const saved = await api.post<Order>(`/pos/orders/${order.id}/invoice-buyer`, payload, { idempotencyKey: uuidv7() })
      setOrder(saved.data)
      const excludedIds = review.gift_items.filter((g) => excluded.has(g.sku)).map((g) => g.item_id)
      const r = await einvoice.issue({ saleLedgerId: sale.saleLedgerId, customer: customerOverrideOf(buyer), excludedItemIds: excludedIds, forceUnder24 })
      if (!r.ok && r.needConfirm) {
        setAskUnder24(r.under24Skus ?? [])
        return
      }
      setResult(r)
      if (r.ok) void qc.invalidateQueries({ queryKey: ['orders'] })
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : 'Không phát hành được')
    } finally {
      setBusy(false)
    }
  }

  async function retry() {
    if (!sale?.saleLedgerId) return
    setBusy(true)
    try {
      setResult(await einvoice.retry(sale.saleLedgerId, customerOverrideOf(buyer)))
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : 'Không gửi lại được')
    } finally {
      setBusy(false)
    }
  }

  const waiting = sale && !sale.mirrored
  const done = result?.ok
  return (
    <>
      <DialogHeader>
        <DialogTitle className="flex items-center gap-2">
          <ReceiptText className="size-5" /> Hoá đơn điện tử — đơn {order.code}
        </DialogTitle>
        <DialogDescription>Phát hành qua plugin hoá đơn Viettel ở WP, gửi cơ quan thuế ngay. Phát hành trong ngày bán.</DialogDescription>
      </DialogHeader>

      {loadError ? (
        <p role="alert" className="rounded-md bg-destructive/10 p-3 text-sm text-destructive">
          {loadError}
        </p>
      ) : waiting ? (
        <div className="space-y-2 text-sm">
          <p className="flex items-center gap-2">
            {tries < MAX_WAIT && <Loader2 className="size-4 animate-spin" />} Đơn đang được đồng bộ sang WP…
          </p>
          {tries >= MAX_WAIT && (
            <Button variant="outline" onClick={() => setTries(0)}>
              Thử lại
            </Button>
          )}
        </div>
      ) : !review ? (
        <p className="flex items-center gap-2 text-sm text-muted-foreground">
          <Loader2 className="size-4 animate-spin" /> Đang đọc đơn…
        </p>
      ) : review.nothing_to_send ? (
        <p className="rounded-md bg-muted p-3 text-sm">Đơn không có dòng nào phải gửi thuế (toàn bộ ở bill Z, xử lý nội bộ).</p>
      ) : (
        <div className="space-y-4">
          <section className="grid gap-3 sm:grid-cols-2">
            {field('name', 'Người mua')}
            {field('companyName', 'Tên công ty')}
            <div>
              {field('taxCode', 'Mã số thuế')}
              {!taxOk && <p className="text-xs text-destructive">MST phải 10 số, hoặc 10 số + 3 số chi nhánh.</p>}
            </div>
            {field('email', 'Email nhận hoá đơn', 'email')}
            <div className="sm:col-span-2">{field('address', 'Địa chỉ')}</div>
          </section>
          <section>
            <h3 className="mb-1 text-sm font-medium">Hàng lên hoá đơn ({review.main_items.length} dòng)</h3>
            <ul className="max-h-40 overflow-auto rounded-md border text-sm">
              {review.main_items.map((it) => (
                <li key={it.item_id} className="flex justify-between gap-2 border-b px-3 py-1 last:border-0">
                  <span>
                    {it.name} × {it.quantity}
                    {review.under24_main_skus.includes(it.sku) && <span className="ml-2 text-xs text-destructive">dưới 24 tháng</span>}
                    {it.is_no_tax && <span className="ml-2 text-xs text-muted-foreground">mã không gửi thuế, không lên hoá đơn</span>}
                  </span>
                  <span>{formatVnd(it.price * it.quantity - it.discount_amount)}</span>
                </li>
              ))}
            </ul>
          </section>
          {review.gift_items.length > 0 && (
            <section>
              <h3 className="mb-1 text-sm font-medium">Quà tặng</h3>
              <ul className="space-y-1 text-sm">
                {review.gift_items.map((g) => (
                  <li key={g.item_id}>
                    <label className="flex items-center gap-2">
                      <input
                        type="checkbox"
                        checked={g.is_no_tax || excluded.has(g.sku)}
                        disabled={g.is_no_tax}
                        onChange={(e) =>
                          setExcluded((s) => {
                            const n = new Set(s)
                            if (e.target.checked) n.add(g.sku)
                            else n.delete(g.sku)
                            return n
                          })
                        }
                      />
                      {g.name} × {g.quantity} — {g.is_no_tax ? 'mã không gửi thuế' : 'không gửi thuế (KM sữa dưới 24 tháng)'}
                    </label>
                  </li>
                ))}
              </ul>
            </section>
          )}
          {result && (
            <p role="status" className={result.ok ? 'rounded-md bg-success/10 p-3 text-sm' : 'rounded-md bg-destructive/10 p-3 text-sm text-destructive'} data-testid="einvoice-result">
              {result.message}
              {result.ok && result.invoiceNo ? ` Số hoá đơn: ${result.invoiceNo}.` : ''}
            </p>
          )}
        </div>
      )}

      <DialogFooter className="gap-2">
        <Button variant="outline" onClick={onClose}>
          Đóng
        </Button>
        {review && !review.nothing_to_send && !done && (
          result && !result.ok && (result.requiresRetry || result.step === 'send_cqt' || result.step === 'issue') ? (
            <Button disabled={busy} onClick={() => void retry()}>
              {busy ? 'Đang gửi…' : 'Gửi lại'}
            </Button>
          ) : (
            <Button disabled={busy || !taxOk} onClick={() => void issue(false)}>
              {busy ? 'Đang phát hành…' : 'Phát hành hoá đơn'}
            </Button>
          )
        )}
      </DialogFooter>

      <ConfirmDialog
        open={askUnder24 !== null}
        onOpenChange={(o) => !o && setAskUnder24(null)}
        title="Hàng chính dưới 24 tháng tuổi"
        description={`Đơn có sản phẩm chính dưới 24 tháng (${(askUnder24 ?? []).join(', ')}). Xác nhận vẫn phát hành hoá đơn?`}
        confirmLabel="Vẫn phát hành"
        onConfirm={() => {
          setAskUnder24(null)
          void issue(true)
        }}
      />
    </>
  )
}
