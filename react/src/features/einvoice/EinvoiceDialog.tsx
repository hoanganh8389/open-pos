import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react'
import { Loader2, ReceiptText, Search } from 'lucide-react'
import { toast } from 'sonner'
import {
  LOCK_LABEL, RETAIL_BUYER_LABEL, classifyReviewItem, formatVnd, isPlaceholderBuyerName, previewBuyerName, taxBuyerRequirement, taxDigits,
  type BuyerField, type BuyerForm, type ItemClass,
} from '@tgs/pos-core'
import { ApiError } from '@/api/client'
import { customerOverrideOf, einvoice, einvoiceQueueOn, lookupTaxCode, notifySaleBillZalo, type EinvoiceItem, type EinvoiceReview, type EinvoiceSale, type TaxLookup } from '@/api/einvoice'
import type { InvoiceBuyer, Order } from '@/api/types'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { cn } from '@/lib/utils'
import { queueOnDevice } from './deviceQueue'
import { sendTaxInBackground } from './sendInBackground'

// Màn "Khách xuất hoá đơn" (NT-BH-034 — làm y POS cũ: openItemReviewModal / proceedItemReview / _sendTaxAndPrintBills).
// • Thanh toán xong ở shop có plugin Viettel: máy bán tự mở màn này (`onPrint` có), điền sẵn khách của đơn.
//   "Gửi thuế & in bill" (Enter): kiểm luật người mua → hàng chính dưới 24 tháng thì bấm lần hai → in bill NGAY, đóng màn,
//   phát hành chạy ngầm (sendInBackground: lưu người mua ở đơn PG, phát hành + gửi CQT, email PDF, Zalo).
// [2026-12-05 08:40 AM Võ Hoàng] Bỏ "Hủy gửi thuế" (chốt 01/12: phát hành ngay tại quầy, không hoãn). Sau thanh toán Esc / bấm ra
//   ngoài KHÔNG làm gì; để trống người mua thì Enter phát hành "Khách lẻ". Chỉ khi lỗi kỹ thuật (không đọc được đơn) mới có nút
//   "In bill & đóng" — đơn gửi lại ở màn Danh sách gửi hóa đơn thuế / Đơn hàng. Không báo Zalo "hoãn" (đóng góp)
// • Mở tay từ màn kết quả / Đơn hàng (không có `onPrint`): cùng màn, nút "Gửi thuế", Esc = đóng.
// • Viettel từ chối người mua / MST: `onBuyerError` mở lại màn với câu báo, sửa rồi gửi tiếp.
// Tra MST: nút "Tra cứu" + tự tra khi rời ô (đường tra + bộ nhớ đệm của website); tự điền, khoá Tên công ty / Địa chỉ.

type Props = {
  order: Order | null
  onClose: () => void
  /** Có = mở sau thanh toán: in bill trước khi gửi thuế (không có đường hoãn). */
  onPrint?: () => void
  /** Câu báo khi mở lại để sửa người mua (Viettel từ chối). */
  message?: string
  onBuyerError?: (order: Order, message: string) => void
}

export function EinvoiceDialog({ order, onClose, onPrint, message, onBuyerError }: Props) {
  // [2026-12-05 08:40 AM Võ Hoàng] Esc / bấm ra ngoài / nút X: mở tay = đóng; sau thanh toán = KHÔNG làm gì (không hoãn phát hành) (đóng góp)
  const afterPay = !!onPrint
  const keep = (e: Event) => {
    if (afterPay) e.preventDefault()
  }
  return (
    <Dialog open={order !== null} onOpenChange={(o) => !o && !afterPay && onClose()}>
      <DialogContent className="sm:max-w-3xl" showCloseButton={!afterPay} onEscapeKeyDown={keep} onInteractOutside={keep}>
        {order && <Panel key={order.id} order={order} onClose={onClose} onPrint={onPrint} message={message} onBuyerError={onBuyerError} />}
      </DialogContent>
    </Dialog>
  )
}

const MAX_WAIT = 5
type Line = EinvoiceItem & ItemClass
/** Tiền hàng chưa VAT sau chiết khấu của một dòng (giá review là giá chưa VAT). */
const lineNet = (l: Pick<EinvoiceItem, 'price' | 'quantity' | 'discount_amount'>) => Math.max(0, l.price * l.quantity - l.discount_amount)

function initialForm(o: Order): BuyerForm {
  const b = o.invoiceBuyer ?? {}
  const c = o.customer
  const name = b.name ?? (o.customer.id && !isPlaceholderBuyerName(c.name) ? c.name : '')
  return {
    taxCode: b.taxCode ?? c.taxCode ?? '',
    name,
    companyName: b.companyName ?? c.companyName ?? '',
    address: b.address ?? c.address ?? '',
    phone: b.phone ?? c.phone ?? '',
    email: b.email ?? c.email ?? '',
  }
}

function Panel({ order, onClose, onPrint, message, onBuyerError }: Required<Pick<Props, 'onClose'>> & Omit<Props, 'order' | 'onClose'> & { order: Order }) {
  const [sale, setSale] = useState<EinvoiceSale | null>(null)
  const [review, setReview] = useState<EinvoiceReview | null>(null)
  const [loadError, setLoadError] = useState<string | null>(null)
  const [loadOffline, setLoadOffline] = useState(false)
  const [tries, setTries] = useState(0)
  const [form, setForm] = useState<BuyerForm>(() => initialForm(order))
  const [lines, setLines] = useState<Line[]>([])
  const [lookup, setLookup] = useState<TaxLookup | null>(null)
  const [looking, setLooking] = useState(false)
  const [problem, setProblem] = useState<{ field: BuyerField; message: string }>({ field: '', message: message ?? '' })
  const [confirmStep, setConfirmStep] = useState(false)
  const inputs = useRef<Partial<Record<BuyerField, HTMLInputElement | null>>>({})
  const afterPay = !!onPrint

  // Phiếu bán bản sao ở WP + dữ liệu review. Bản sao chưa ghi xong thì hỏi lại 2 giây một lần, tối đa MAX_WAIT lần.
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
        setForm((f) => ({
          taxCode: f.taxCode || c.tax_code,
          name: f.name || (c.name && !isPlaceholderBuyerName(c.name) ? c.name : ''),
          companyName: f.companyName || c.company_name,
          address: f.address || c.address,
          phone: f.phone || c.phone,
          email: f.email || c.email,
        }))
        const ctx = { hasUnder24Main: r.has_under24_main, under24MainSkus: r.under24_main_skus, under24MainProductIds: r.under24_main_product_ids ?? [] }
        const saved = new Set(order.invoiceBuyer?.excludedSkus ?? [])
        const seen = new Set<number>()
        setLines([...r.main_items, ...r.gift_items].filter((it) => !seen.has(it.item_id) && seen.add(it.item_id)).map((it) => {
          const k = classifyReviewItem(it, ctx)
          // Dòng 0đ bật / tắt được: lần trước thu ngân đã bỏ thì giữ bỏ.
          return { ...it, ...k, excluded: k.excluded || (!k.lockedOff && !k.lockedOn && saved.has(it.sku)) }
        }))
      } catch (e) {
        if (!alive) return
        setLoadError(e instanceof ApiError ? e.message : 'Không đọc được đơn')
        setLoadOffline(e instanceof ApiError && e.status === 0)
      }
    })()
    return () => {
      alive = false
      if (timer) clearTimeout(timer)
    }
  }, [order.id, order.invoiceBuyer?.excludedSkus, tries])

  const locked = {
    companyName: !!(lookup?.found && lookup.info?.company_name.trim()),
    address: !!(lookup?.found && lookup.info?.address.trim()),
  }
  const toSend = lines.filter((l) => !l.excluded)
  // [2026-12-05 08:40 AM Võ Hoàng] Tổng hoá đơn = tiền hàng chưa VAT + thuế GTGT của dòng gửi = số khách trả (trước chỉ hiện tiền chưa VAT) (đóng góp)
  const netTotal = toSend.reduce((t, l) => t + lineNet(l), 0)
  const vatTotal = toSend.reduce((t, l) => t + Math.max(0, Number(l.tax_amount) || 0), 0)
  const sendTotal = netTotal + vatTotal
  const hasUnder24 = !!review?.has_under24_main

  function set(k: keyof BuyerForm, v: string) {
    setForm((f) => ({ ...f, [k]: v }))
    if (problem.field === k) setProblem({ field: '', message: '' })
    if (k === 'taxCode' && taxDigits(v) !== lookup?.queried) setLookup(null)
  }

  /** Tra MST: bấm nút = luôn tra lại; rời ô = chỉ khi mã đổi (giữ phần thu ngân vừa sửa tay). */
  async function doLookup(force: boolean) {
    const digits = taxDigits(form.taxCode)
    if (!digits || (!force && lookup?.queried === digits && !lookup.error)) return
    setLooking(true)
    try {
      const r = await lookupTaxCode(digits)
      setLookup(r)
      if (r.found && r.info) {
        const info = r.info
        setForm((f) => ({
          ...f,
          ...(info.company_name ? { companyName: info.company_name } : {}),
          ...(info.address ? { address: info.address } : {}),
          // Tra ra doanh nghiệp: dọn nhãn khách lẻ để thu ngân gõ thẳng tên người mua (không chép tên công ty sang).
          ...(isPlaceholderBuyerName(f.name) ? { name: '' } : {}),
        }))
      }
    } finally {
      setLooking(false)
    }
  }

  function printBill() {
    onPrint?.()
  }

  // [2026-12-05 08:40 AM Võ Hoàng] Lối ra duy nhất không phát hành ở luồng sau thanh toán: LỖI KỸ THUẬT (không đọc được đơn / bản sao
  // chưa về sau MAX_WAIT lần). In bill, đóng; đơn nằm ở màn Danh sách gửi hóa đơn thuế / Đơn hàng để gửi lại. Không báo Zalo (đóng góp)
  const techFail = !!loadError || (!!sale && !sale.mirrored && tries >= MAX_WAIT)
  function closeOnTechFail() {
    printBill()
    toast.warning(`Đơn ${order.code}: chưa phát hành được hoá đơn do lỗi kỹ thuật. Bill đã in — gửi lại ở màn Danh sách gửi hóa đơn thuế hoặc màn Đơn hàng.`)
    onClose()
  }

  // [2027-01-02 Võ Hoàng] G9c — hàng chờ hoá đơn khi mất mạng (chốt Q4): shop nguồn `local` bật hàng chờ, sau thanh toán máy KHÔNG tới
  //   được website (hoặc đơn chưa về website) → vẫn điền người mua, Enter in bill ngay; người mua xếp hàng chờ trên máy, có mạng lại gửi về
  //   website để tự phát hành trong ngày bán (dòng gửi thuế: website tính theo luật mặc định). Tắt hàng chờ → như cũ (nút lỗi kỹ thuật) (đóng góp)
  const offline = afterPay && !order.einvoiceHold && einvoiceQueueOn() && (loadOffline || (!!sale && !sale.mirrored && tries >= MAX_WAIT))
  function queueOffline() {
    const req = taxBuyerRequirement(form)
    if (req.field) {
      setProblem(req)
      inputs.current[req.field]?.focus()
      return
    }
    setProblem({ field: '', message: '' })
    printBill()
    queueOnDevice({ orderId: order.id, code: order.code, customer: customerOverrideOf(form), excludedSkus: order.invoiceBuyer?.excludedSkus ?? [] })
    toast.info(`Đơn ${order.code}: hoá đơn điện tử sẽ được phát hành sau (đang mất kết nối — máy tự gửi khi có mạng).`)
    onClose()
  }

  function send(e?: FormEvent) {
    e?.preventDefault()
    if (offline && !looking) return queueOffline()
    if (!review || !sale?.saleLedgerId || looking) return
    const req = taxBuyerRequirement(form)
    if (req.field) {
      setProblem(req)
      setConfirmStep(false)
      inputs.current[req.field]?.focus()
      return
    }
    setProblem({ field: '', message: '' })
    // Hàng chính dưới 24 tháng: Enter lần 1 hiện cảnh báo, lần 2 mới gửi.
    if (hasUnder24 && !confirmStep) {
      setConfirmStep(true)
      return
    }
    if (review.nothing_to_send || toSend.length === 0) {
      printBill()
      void notifySaleBillZalo(sale.saleLedgerId, 'no_tax')
      toast.info(review.nothing_to_send || lines.every((l) => l.is_no_tax)
        ? 'Đơn không còn dòng nào phải khai — toàn bộ nằm ở bill Z, xử lý nội bộ.'
        : 'Mọi dòng đều đã bỏ khai thuế — đơn này không phát hành hoá đơn, xử lý nội bộ.')
      onClose()
      return
    }
    const excluded = lines.filter((l) => l.excluded)
    const buyer: InvoiceBuyer = {
      ...Object.fromEntries(Object.entries(form).map(([k, v]) => [k, String(v ?? '').trim()]).filter(([, v]) => v)),
      excludedSkus: [...new Set(excluded.filter((l) => !l.is_no_tax).map((l) => l.sku))],
      ...(hasUnder24 ? { under24Confirmed: true } : {}),
      // [2026-12-16 03:25 PM Võ Hoàng] NGHIEM-THU — NT-BH-129: đơn chờ kế toán phát hành — mang mã dòng bỏ để BH27 phát hành đúng các dòng còn lại (đóng góp)
      ...(order.einvoiceHold && excluded.length ? { excludedItemIds: excluded.map((l) => l.item_id) } : {}),
    }
    // In bill NGAY, đóng màn; phát hành chạy ngầm (không await).
    printBill()
    void sendTaxInBackground({
      order, saleLedgerId: sale.saleLedgerId, buyer, customer: customerOverrideOf(form), excludedItemIds: excluded.map((l) => l.item_id),
      ...(onBuyerError ? { onBuyerError } : {}),
    })
    if (!order.einvoiceHold) toast.message(`Đơn ${order.code}: đang gửi thuế ngầm…`)
    onClose()
  }

  const field = (k: Exclude<keyof BuyerForm, 'phone'> | 'phone', label: string, opts: { type?: string; readOnly?: boolean; onBlur?: () => void; className?: string } = {}) => {
    const err = problem.field === k
    return (
      <label className={cn('grid gap-1 text-sm', opts.className)}>
        <span className={cn('text-muted-foreground', err && 'text-destructive')}>{label}</span>
        <Input
          ref={(el) => {
            if (k !== 'phone' && k !== 'companyName') inputs.current[k as BuyerField] = el
          }}
          type={opts.type ?? 'text'}
          value={String(form[k] ?? '')}
          aria-label={label}
          aria-invalid={err || undefined}
          readOnly={opts.readOnly}
          className={cn(err && 'border-destructive ring-1 ring-destructive', opts.readOnly && 'bg-muted')}
          onChange={(e) => set(k, e.target.value)}
          onBlur={opts.onBlur}
        />
        {err && <span className="text-xs text-destructive" role="alert">{problem.message}</span>}
      </label>
    )
  }

  const waiting = sale && !sale.mirrored
  const preview = useMemo(() => ({ name: previewBuyerName(form.name, form.taxCode) }), [form.name, form.taxCode])
  return (
    <form onSubmit={send}>
      <DialogHeader>
        <DialogTitle className="flex items-center gap-2">
          <ReceiptText className="size-5" /> Khách xuất hoá đơn — đơn {order.code}
        </DialogTitle>
        <DialogDescription>Gửi thuế qua plugin hoá đơn Viettel ở website. Bill in ngay, hoá đơn phát hành chạy ngầm.</DialogDescription>
      </DialogHeader>

      {problem.message && !problem.field && (
        <p role="alert" className="mb-2 rounded-md bg-destructive/10 p-2 text-sm text-destructive">{problem.message}</p>
      )}
      {offline ? (
        <div className="space-y-3">
          <p role="status" className="rounded-md bg-amber-500/15 p-3 text-sm text-amber-700">
            Đang mất kết nối tới website — hoá đơn điện tử sẽ được phát hành sau. Điền người mua (nếu khách lấy hoá đơn) rồi bấm In bill.
          </p>
          <section className="grid gap-3 sm:grid-cols-2">
            {field('taxCode', 'Mã số thuế / CCCD', { className: 'sm:col-span-2' })}
            {field('name', 'Tên khách hàng (người mua)')}
            {field('companyName', 'Tên công ty')}
            {field('address', 'Địa chỉ', { className: 'sm:col-span-2' })}
            {field('phone', 'Số điện thoại', { type: 'tel' })}
            {field('email', 'Email nhận hoá đơn', { type: 'email' })}
          </section>
        </div>
      ) : loadError ? (
        <p role="alert" className="rounded-md bg-destructive/10 p-3 text-sm text-destructive">{loadError}</p>
      ) : waiting ? (
        <div className="space-y-2 text-sm">
          <p className="flex items-center gap-2">{tries < MAX_WAIT && <Loader2 className="size-4 animate-spin" />} Đơn đang được đồng bộ sang website…</p>
          {tries >= MAX_WAIT && <Button type="button" variant="outline" onClick={() => setTries(0)}>Thử lại</Button>}
        </div>
      ) : !review ? (
        <p className="flex items-center gap-2 text-sm text-muted-foreground"><Loader2 className="size-4 animate-spin" /> Đang đọc đơn…</p>
      ) : (
        <div className="grid gap-4 md:grid-cols-[1fr_18rem]">
          <div className="space-y-3">
            <section className="grid gap-3 sm:grid-cols-2">
              <div className="grid gap-1 sm:col-span-2">
                <div className="flex items-end gap-2">
                  {field('taxCode', 'Mã số thuế / CCCD', { onBlur: () => void doLookup(false), className: 'flex-1' })}
                  <Button type="button" variant="outline" disabled={looking || !taxDigits(form.taxCode)} onClick={() => void doLookup(true)}>
                    {looking ? <Loader2 className="animate-spin" /> : <Search />} Tra cứu
                  </Button>
                </div>
                {lookup?.error && <span className="text-xs text-destructive">{lookup.error}</span>}
                {lookup?.warning && <span className="text-xs text-amber-600" role="status">{lookup.warning}</span>}
              </div>
              {field('name', 'Tên khách hàng (người mua)')}
              {field('companyName', 'Tên công ty', { readOnly: locked.companyName })}
              {field('address', 'Địa chỉ', { readOnly: locked.address, className: 'sm:col-span-2' })}
              {field('phone', 'Số điện thoại', { type: 'tel' })}
              {field('email', 'Email nhận hoá đơn', { type: 'email' })}
            </section>
            {review.nothing_to_send ? (
              <p className="rounded-md bg-muted p-3 text-sm">Đơn không có dòng nào phải gửi thuế (toàn bộ ở bill Z, xử lý nội bộ).</p>
            ) : (
              <section>
                <h3 className="mb-1 text-sm font-medium">Dòng gửi thuế ({toSend.length}/{lines.length})</h3>
                <ul className="max-h-48 overflow-auto rounded-md border text-sm">
                  {lines.map((l) => (
                    <li key={l.item_id} className="flex items-center justify-between gap-2 border-b px-3 py-1 last:border-0">
                      <label className="flex items-center gap-2">
                        <input
                          type="checkbox"
                          aria-label={`Gửi thuế ${l.sku}`}
                          checked={!l.excluded}
                          disabled={l.lockedOff || l.lockedOn}
                          onChange={(e) => setLines((ls) => ls.map((x) => (x.item_id === l.item_id ? { ...x, excluded: !e.target.checked } : x)))}
                        />
                        <span>
                          {l.name} × {l.quantity}
                          {review.under24_main_skus.includes(l.sku) && !l.is_gift && <span className="ml-2 text-xs text-destructive">dưới 24 tháng</span>}
                          {l.lockReason && l.lockReason !== 'paid' && <span className="ml-2 text-xs text-muted-foreground">{LOCK_LABEL[l.lockReason]}</span>}
                        </span>
                      </label>
                      <span>{formatVnd(lineNet(l))}</span>
                    </li>
                  ))}
                </ul>
              </section>
            )}
            {confirmStep && (
              <p role="alert" className="rounded-md bg-amber-500/15 p-2 text-sm text-amber-700">
                Đơn có sữa dưới 24 tháng ({review.under24_main_skus.join(', ')}). Kiểm lại dòng gửi thuế — bấm "Gửi thuế" lần nữa (Enter) để gửi.
              </p>
            )}
          </div>
          <aside aria-label="Bản xem trước hoá đơn" className="space-y-1 rounded-md border bg-muted/30 p-3 text-xs">
            <p className="font-medium">Bản xem trước</p>
            <p>Họ tên người mua: <b className={cn(preview.name.startsWith('⚠') && 'text-destructive')}>{preview.name}</b></p>
            {form.companyName?.trim() && <p>Tên đơn vị: {form.companyName}</p>}
            {form.taxCode?.trim() && <p>Mã số thuế: {form.taxCode}</p>}
            {form.address?.trim() && <p>Địa chỉ: {form.address}</p>}
            {form.phone?.trim() && <p>SĐT: {form.phone}</p>}
            {form.email?.trim() && <p>Email: {form.email}</p>}
            <ul className="mt-2 space-y-0.5 border-t pt-1">
              {toSend.map((l) => <li key={l.item_id} className="flex justify-between gap-2"><span className="truncate">{l.name} × {l.quantity}</span><span>{formatVnd(lineNet(l))}</span></li>)}
            </ul>
            <p className="flex justify-between border-t pt-1"><span>Tiền hàng chưa VAT</span><span>{formatVnd(netTotal)}</span></p>
            <p className="flex justify-between"><span>Thuế GTGT</span><span>{formatVnd(vatTotal)}</span></p>
            <p className="flex justify-between font-medium"><span>Tổng thanh toán (gồm VAT)</span><span data-testid="einvoice-total">{formatVnd(sendTotal)}</span></p>
            {!form.name?.trim() && !form.taxCode?.trim() && <p className="text-muted-foreground">Không có tên người mua → hoá đơn ghi "{RETAIL_BUYER_LABEL}".</p>}
          </aside>
        </div>
      )}

      <DialogFooter className="mt-3 gap-2">
        {!afterPay ? (
          <Button type="button" variant="outline" onClick={onClose}>Đóng</Button>
        ) : techFail && !offline ? (
          <Button type="button" variant="outline" onClick={closeOnTechFail}>In bill &amp; đóng (lỗi kỹ thuật)</Button>
        ) : null}
        <Button type="submit" disabled={offline ? looking : !review || !sale?.saleLedgerId || looking}>
          {/* NT-BH-129: thu ngân chỉ thấy "In bill" — phát hành ngay hay lưu cho kế toán chạy ngầm theo cài đặt shop */}
          {afterPay ? 'In bill (Enter)' : 'Gửi thuế'}
        </Button>
      </DialogFooter>
    </form>
  )
}
