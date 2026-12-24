// [2026-11-25 Võ Hoàng] "Gửi lại" của màn "Kiểm tra gửi thuế": xem lại hai bill + khách xuất hoá đơn rồi gửi lại (như trang cũ) (đóng góp)
import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react'
import { Loader2, Search, Send } from 'lucide-react'
import { toast } from 'sonner'
import { formatVnd, taxBuyerRequirement, taxDigits, type BuyerField, type BuyerForm } from '@tgs/pos-core'
import { ApiError } from '@/api/client'
import type { EinvoiceStatusRow } from '@/api/backofficeWp'
import { customerOverrideOf, lookupTaxCode, type EinvoiceItem, type TaxLookup } from '@/api/einvoice'
import { einvoiceThaoTac, type ResendReview } from '@/api/einvoiceThaoTac'
import { useEinvoiceAction } from '@/api/hooks/einvoiceThaoTac'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { cn } from '@/lib/utils'
import { ErrorState, LoadingState } from '@/shared/ui/states'
import { buildBills, type BillLine } from './thaoTac'
import { useSubmitGuard } from '@/shared/ui/useSubmitGuard'

// Y luồng trang cũ (retryInvoice → applyReviewData → proceedItemReview → _saveItemReviewFlagsAndRetry → _doRetryInvoice):
//   1. Tải dòng hàng (…/review), điền sẵn khách của phiếu; phiếu đã có MST thì tra ngay để khoá Tên công ty / Địa chỉ.
//   2. Hai bill: bill gửi thuế (mọi dòng không phải mã Z) và bill Z (phiếu tách riêng + mã Z còn sót). Phân loại dòng cùng luật màn
//      bán (classifyReviewItem). Chỉ để XEM LẠI — chuyển dòng sang bill Z (tgs_pos_move_line_to_promo_bill) là ghi phiếu bán, shop
//      React bị hàng rào ghi đóng nên không làm ở đây.
//   3. Gửi: kiểm người mua (taxBuyerRequirement) → bill chính rỗng: báo đơn toàn mã Z, không gửi → còn mã Z chưa tách: chặn →
//      có hàng chính dưới 24 tháng: hỏi lần hai → lưu cờ dòng (…/danger-flags) → gửi lại (…/resend: excluded_item_ids +
//      customer_override). Có số rồi thì máy chủ chỉ gửi lại CQT (mode send_cqt_only).

const lineTotal = (l: EinvoiceItem) => Math.max(0, l.price * l.quantity - l.discount_amount)

export function ResendReviewDialog({ item, onClose, onDone }: { item: EinvoiceStatusRow; onClose: () => void; onDone: () => void }) {
  const saleLedgerId = Number(item.sale_ledger_id ?? 0)
  const [review, setReview] = useState<ResendReview | null>(null)
  const [loadError, setLoadError] = useState<unknown>(null)
  const [form, setForm] = useState<BuyerForm>({})
  const [lookup, setLookup] = useState<TaxLookup | null>(null)
  const [looking, setLooking] = useState(false)
  const [problem, setProblem] = useState<{ field: BuyerField; message: string }>({ field: '', message: '' })
  const [confirmStep, setConfirmStep] = useState(false)
  const inputs = useRef<Partial<Record<BuyerField, HTMLInputElement | null>>>({})
  const send = useEinvoiceAction(async (a: { excluded: number[]; flags: { item_id: number; danger_flag: 0 | 1 }[] }) => {
    // Như trang cũ: lưu cờ cho TẤT CẢ dòng trước, rồi gửi lại kèm danh sách dòng bị loại.
    if (a.flags.length) await einvoiceThaoTac.dangerFlags(saleLedgerId, a.flags)
    return einvoiceThaoTac.resend(saleLedgerId, customerOverrideOf(form), a.excluded)
  })
  // Khoá đồng bộ: Enter + bấm "Gửi lại" cùng lượt chỉ gửi một lần.
  const lock = useSubmitGuard()

  async function doLookup(code: string, force: boolean) {
    const digits = taxDigits(code)
    if (!digits || (!force && lookup?.queried === digits && !lookup.error)) return
    setLooking(true)
    try {
      const r = await lookupTaxCode(digits)
      setLookup(r)
      const info = r.found ? r.info : undefined
      if (info) {
        setForm((f) => ({ ...f, ...(info.company_name ? { companyName: info.company_name } : {}), ...(info.address ? { address: info.address } : {}) }))
      }
    } finally {
      setLooking(false)
    }
  }

  useEffect(() => {
    let alive = true
    einvoiceThaoTac.review(saleLedgerId).then(
      (r) => {
        if (!alive) return
        setReview(r)
        const c = r.customer ?? ({} as ResendReview['customer'])
        setForm({ taxCode: c.tax_code || '', name: c.name || '', companyName: c.company_name || '', address: c.address || '', phone: c.phone || '', email: c.email || '' })
        // Phiếu ĐÃ có MST: tra ngay để khoá Tên công ty / Địa chỉ theo Tổng cục Thuế (không chờ).
        if (String(c.tax_code || '').trim()) void doLookup(c.tax_code, true)
      },
      (e) => alive && setLoadError(e),
    )
    return () => {
      alive = false
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps -- tải một lần cho phiếu đang mở
  }, [saleLedgerId])

  const bills = useMemo(() => (review ? buildBills(review) : null), [review])
  const locked = { companyName: !!(lookup?.found && lookup.info?.company_name.trim()), address: !!(lookup?.found && lookup.info?.address.trim()) }
  const toSend = bills?.taxBill.filter((l) => !l.excluded) ?? []
  const unsplit = bills?.promoBill.filter((l) => !l.fromSplit) ?? []
  const unsplitLabel = unsplit.map((l) => (l.sku || l.name || '').trim()).filter(Boolean).slice(0, 3).join(', ')
  const hasUnder24 = !!review?.has_under24_main

  function set(k: keyof BuyerForm, v: string) {
    setForm((f) => ({ ...f, [k]: v }))
    if (problem.field === k) setProblem({ field: '', message: '' })
    if (k === 'taxCode' && taxDigits(v) !== lookup?.queried) setLookup(null)
  }

  async function submit(e?: FormEvent) {
    e?.preventDefault()
    if (!review || !bills || send.isPending || looking || lock.isPending()) return
    const req = taxBuyerRequirement(form)
    if (req.message) {
      setProblem(req)
      setConfirmStep(false)
      if (req.field) inputs.current[req.field]?.focus()
      return
    }
    setProblem({ field: '', message: '' })
    // Đơn TOÀN mã Z: không phải dữ liệu hỏng, chỉ là không thuộc diện gửi thuế.
    if (bills.taxBill.length === 0) {
      setConfirmStep(false)
      return setProblem({ field: '', message: 'Đơn này toàn hàng mã Z nên không phát hành hoá đơn thuế. Bill vẫn in bình thường cho khách.' })
    }
    if (unsplit.length) {
      setConfirmStep(false)
      toast.error('Đơn còn mã Z — không gửi thuế được.')
      return setProblem({
        field: '',
        message: `Phát hiện mã hàng đuôi Z còn nằm trong phiếu này${unsplitLabel ? ` (${unsplitLabel})` : ''}. Không gửi lên cơ quan thuế được — cần bộ phận cấu hình chính sách xử lý mã hàng trước.`,
      })
    }
    // Chỉ dừng hỏi lại ở đúng thứ đáng để ý: hàng dưới 24 tháng.
    if (hasUnder24 && !confirmStep) return setConfirmStep(true)
    await lock.run(async () => {
      try {
        const r = await send.mutateAsync({
          flags: bills.all.map((l) => ({ item_id: l.item_id, danger_flag: l.excluded ? 1 : 0 })),
          excluded: bills.all.filter((l) => l.excluded).map((l) => l.item_id),
        })
        toast.success(r.mode === 'send_cqt_only' ? 'Đã gửi lại CQT thành công (không tạo lại hóa đơn).' : r.message || 'Đã gửi lại thành công.')
        onDone()
      } catch (err) {
        const m = err instanceof ApiError ? err.message : 'Không thể gửi lại hóa đơn.'
        setConfirmStep(false)
        setProblem({ field: '', message: m })
        toast.error(m)
      }
    })
  }

  const field = (k: keyof BuyerForm, label: string, opts: { type?: string; readOnly?: boolean; onBlur?: () => void; className?: string } = {}) => {
    const err = problem.field === k
    return (
      <label className={cn('grid gap-1 text-sm', opts.className)}>
        <span className={cn('text-muted-foreground', err && 'text-destructive')}>{label}</span>
        <Input
          ref={(el) => {
            if (k === 'taxCode' || k === 'name' || k === 'address' || k === 'email') inputs.current[k] = el
          }}
          type={opts.type ?? 'text'}
          aria-label={label}
          aria-invalid={err || undefined}
          value={String(form[k] ?? '')}
          readOnly={opts.readOnly}
          className={cn(err && 'border-destructive ring-1 ring-destructive', opts.readOnly && 'bg-muted')}
          onChange={(e) => set(k, e.target.value)}
          onBlur={opts.onBlur}
        />
        {err && <span className="text-xs text-destructive" role="alert">{problem.message}</span>}
      </label>
    )
  }

  return (
    <Dialog open onOpenChange={(o) => !o && !send.isPending && onClose()}>
      <DialogContent restoreFocus className="sm:max-w-4xl">
        <form onSubmit={(e) => void submit(e)} className="grid gap-3">
          <DialogHeader>
            <DialogTitle>Kiểm tra hàng trước khi gửi lại · {item.local_ledger_code || '-'}</DialogTitle>
            <DialogDescription>Xem lại khách xuất hoá đơn và hai bill của đơn rồi gửi lại lên cơ quan thuế.</DialogDescription>
          </DialogHeader>
          {loadError ? (
            <ErrorState title="Không tải được danh sách sản phẩm" error={loadError} />
          ) : !review || !bills ? (
            <LoadingState>Đang tải danh sách sản phẩm…</LoadingState>
          ) : (
            <div className="grid max-h-[70vh] gap-4 overflow-y-auto md:grid-cols-2">
              <section aria-label="Khách xuất hoá đơn" className="grid content-start gap-3 sm:grid-cols-2">
                <div className="grid gap-1 sm:col-span-2">
                  <div className="flex items-end gap-2">
                    {field('taxCode', 'Mã số thuế', { onBlur: () => void doLookup(form.taxCode ?? '', false), className: 'flex-1' })}
                    <Button type="button" variant="outline" disabled={looking || !taxDigits(form.taxCode)} onClick={() => void doLookup(form.taxCode ?? '', true)}>
                      {looking ? <Loader2 className="animate-spin" /> : <Search />} Tra cứu
                    </Button>
                  </div>
                  {lookup?.error && <span className="text-xs text-destructive">{lookup.error}</span>}
                  {lookup?.found && !lookup.error && (
                    <span className="text-xs text-success">
                      {lookup.info?.company_name} · {lookup.fromCache ? 'đã lưu sẵn' : 'theo Tổng cục Thuế'}
                    </span>
                  )}
                  {lookup?.warning && <span className="text-xs text-warning">{lookup.warning}</span>}
                  {(locked.companyName || locked.address) && (
                    <span className="text-xs text-muted-foreground">Tên công ty &amp; Địa chỉ lấy theo mã số thuế, không sửa tay được. Sai thì gõ lại mã số thuế.</span>
                  )}
                </div>
                {field('name', 'Tên khách hàng')}
                {field('companyName', 'Tên công ty', { readOnly: locked.companyName })}
                {field('address', 'Địa chỉ', { readOnly: locked.address, className: 'sm:col-span-2' })}
                {field('phone', 'Số điện thoại', { type: 'tel' })}
                {field('email', 'Email', { type: 'email' })}
                {hasUnder24 && (
                  <div role="alert" className="rounded-md border border-destructive/50 bg-destructive/10 p-3 text-sm sm:col-span-2">
                    <p className="font-semibold text-destructive">Đơn hàng có sản phẩm chính dưới 24 tháng tuổi!</p>
                    <p className="text-xs">Cần kiểm tra kỹ các hàng trước khi gửi lại lên cục thuế.</p>
                    {(review.under24_main_skus ?? []).length > 0 && (
                      <div className="mt-1 flex flex-wrap gap-1">
                        {review.under24_main_skus.map((s) => (
                          <Badge key={s} variant="outline" className="font-mono">
                            {s}
                          </Badge>
                        ))}
                      </div>
                    )}
                  </div>
                )}
              </section>
              <section aria-label="Hai bill của đơn" className="grid content-start gap-3">
                <p className="text-xs text-muted-foreground">
                  Đơn này gồm <b>{bills.promoBill.length > 0 ? 2 : 1}</b> bill{bills.promoBill.length > 0 && ' — hàng mã Z nằm ở bill riêng'}.
                </p>
                <BillBox
                  title="Bill gửi cơ quan thuế"
                  code={review.sale_code}
                  count={toSend.length === bills.taxBill.length ? `${bills.taxBill.length} dòng` : `${toSend.length}/${bills.taxBill.length} dòng gửi`}
                  lines={bills.taxBill}
                  empty="Không có dòng nào phải gửi thuế — cả đơn nằm ở bill Z, xử lý nội bộ."
                />
                {bills.promoBill.length > 0 && (
                  <BillBox
                    promo
                    title="Bill khuyến mãi (mã Z) — KHÔNG gửi thuế"
                    code={review.promo_split?.sale_code || (toSend.length === 0 ? 'Đơn toàn hàng mã Z — không gửi thuế' : 'Chưa tách phiếu (đơn cũ)')}
                    count={`${bills.promoBill.length} dòng`}
                    lines={bills.promoBill}
                    note="Phiếu này vẫn in bill cho khách và vẫn nằm trong sổ, chỉ không kèm lên hoá đơn thuế. Cần khai lại lên hoá đơn thuế thì báo kế toán chỉnh sổ."
                  />
                )}
                {unsplit.length > 0 && toSend.length > 0 && (
                  <p className="rounded-md border border-destructive/50 bg-destructive/10 p-3 text-sm text-destructive">
                    Có mã hàng đuôi Z chưa được tách khỏi phiếu này ({unsplitLabel}) — không gửi lên cơ quan thuế được. Cần bộ phận cấu hình chính sách xử lý mã hàng rồi mới gửi lại.
                  </p>
                )}
                {(review.is_promo_split_sale || (toSend.length === 0 && bills.promoBill.length > 0)) && (
                  <p className="rounded-md border border-primary/40 bg-primary/5 p-3 text-sm">Đơn hàng mã Z — không cần qua thuế. Toàn bộ đơn là hàng mã Z nên không phát hành hoá đơn.</p>
                )}
              </section>
            </div>
          )}
          {problem.message && !problem.field && (
            <p role="alert" className="rounded-md bg-destructive/10 p-2 text-sm text-destructive">
              {problem.message}
            </p>
          )}
          {confirmStep && (
            <p role="alert" className="rounded-md bg-warning/15 p-2 text-sm text-warning">
              Đơn có sữa dưới 24 tháng ({(review?.under24_main_skus ?? []).join(', ')}). Kiểm lại dòng gửi thuế — bấm "Xác nhận gửi lại" để gửi.
            </p>
          )}
          <DialogFooter>
            <Button type="button" size="sm" variant="ghost" onClick={onClose} disabled={send.isPending}>
              Huỷ
            </Button>
            <Button type="submit" size="sm" disabled={!review || send.isPending || looking}>
              {send.isPending ? <Loader2 className="animate-spin" /> : <Send />}
              {send.isPending ? 'Đang gửi lại…' : confirmStep ? 'Xác nhận gửi lại' : 'Gửi lại'}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}

const LOCK_NOTE: Record<string, string> = {
  z: 'mã Z / quà sữa <24m — luôn nằm ngoài hoá đơn thuế',
  under24: 'quà đi kèm sữa dưới 24 tháng — không khai',
  under24_order_gift: 'quà-bill của đơn có hàng đặc biệt dưới 24 tháng — không đưa lên hoá đơn',
  paid: 'đã thu tiền — bắt buộc lên hoá đơn thuế',
}

function BillBox({ title, code, count, lines, empty, note, promo }: { title: string; code: string; count: string; lines: BillLine[]; empty?: string; note?: string; promo?: boolean }) {
  return (
    <div className={cn('overflow-hidden rounded-lg border', promo ? 'border-primary/40' : 'border-border')}>
      <div className={cn('flex items-center justify-between gap-2 border-b px-3 py-2', promo ? 'bg-primary/5' : 'bg-muted/50')}>
        <div className="min-w-0">
          <p className="text-sm font-semibold">{title}</p>
          <p className="truncate font-mono text-xs text-muted-foreground">{code}</p>
        </div>
        <Badge variant={promo ? 'outline' : 'secondary'}>{count}</Badge>
      </div>
      <ul className="divide-y text-sm">
        {lines.length === 0 && empty && <li className="px-3 py-3 text-center text-xs text-muted-foreground">{empty}</li>}
        {lines.map((l) => (
          <li key={`${promo ? 'z' : 't'}_${l.item_id}`} className="flex items-start gap-2 px-3 py-1.5" title={l.moved ? 'Đã chuyển xuống bill Z — muốn khai lên hoá đơn thuế, nhờ kế toán chỉnh sổ.' : LOCK_NOTE[l.lockReason] || ''}>
            <span className={cn('font-bold', l.excluded ? 'text-destructive' : 'text-primary')} aria-label={l.excluded ? 'Không gửi' : 'Gửi lên'}>
              {l.excluded ? '✗' : '✓'}
            </span>
            <span className="min-w-0 flex-1">
              <span className="block truncate">{l.name || `Item #${l.item_id}`}</span>
              <span className="block font-mono text-xs text-muted-foreground">
                {l.sku} · SL {l.quantity}
              </span>
            </span>
            {l.is_gift && <Badge variant="outline">TẶNG 0đ</Badge>}
            {promo && l.is_under24_promo_danger && <Badge variant="destructive">QUÀ SỮA &lt;24TH</Badge>}
            {promo && l.fromSplit === false && <Badge variant="outline">CHƯA TÁCH</Badge>}
            {promo && l.moved && <Badge variant="outline">NV CHUYỂN</Badge>}
            {!promo && <span className="shrink-0 text-xs">{formatVnd(lineTotal(l))}</span>}
          </li>
        ))}
      </ul>
      {note && <p className="border-t px-3 py-2 text-xs text-muted-foreground">{note}</p>}
    </div>
  )
}
