import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { HandCoins, Printer, QrCode, Undo2 } from 'lucide-react'
import { toast } from 'sonner'
import { formatQty, formatVnd, uuidv7 } from '@tgs/pos-core'
import { ApiError, request } from '@/api/client'
import { useBootstrap, useFeatures } from '@/api/hooks'
import { useOrder } from '@/api/hooks/backoffice'
import type { Order, OrderLine } from '@/api/types'
import { ORDERS_ARE_FAKE } from '@/app/env'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { buildReceipt, buildZReceipt, orderNote } from '@/core/receipt'
import { useReceiptStore } from '@/features/receipt/receiptStore'
import { ConfirmDialog } from '@/shared/overlay/ConfirmDialog'
import { shortTime } from '@/shared/ui/time'
import { STATUS_LABEL } from './status'
import { cn } from '@/lib/utils'
import { methodLabel, orderActions, paidAmount } from './orderRows'
import { printReceipt } from '@/features/receipt/printReceipt'
import { fetchBillQr } from '@/features/receipt/useBillQr'
import { ReturnDialog } from '@/features/returns/ReturnDialog'
import { QrDialog } from '@/features/checkout/QrDialog'
import { EinvoiceDialog } from '@/features/einvoice/EinvoiceDialog'
import { SaleTaxButtons } from '@/features/einvoice/TaxButtons'
import { CollectOrderDebtDialog } from './CollectOrderDebtDialog'
import { debtCustomerId, orderDebtRemaining } from './orderDebt'

// Chi tiết đơn (POS cũ: get_order_detail): dòng hàng kèm tiền giảm từng CTKM, bill Z, thanh toán; in lại; hoàn hàng;
// chuyển dòng 0đ sang bill Z (một chiều, như POS cũ).
// [2026-12-07 05:30 PM Võ Hoàng] Phiếu kế toán lập (`preset`, nguồn "Kế toán"): chỉ xem dòng, tiền, đã thu — không in lại, hoá đơn, hoàn,
// sang bill Z; trả hàng làm ở kế toán (BH11) (đóng góp)

export function OrderDetailDialog({ orderId, preset, onClose }: { orderId: string | null; preset?: Order; onClose: () => void }) {
  const order = useOrder(preset ? undefined : (orderId ?? undefined))
  const boot = useBootstrap()
  const features = useFeatures()
  const { invoiceHold } = features
  const queryClient = useQueryClient()
  const [returning, setReturning] = useState<string | null>(null)
  const [moving, setMoving] = useState<OrderLine | null>(null)
  const [qrOpen, setQrOpen] = useState(false)
  const [einvoiceOpen, setEinvoiceOpen] = useState(false)
  const [collecting, setCollecting] = useState(false)
  // NT-BH-034: Viettel từ chối người mua / MST → mở lại màn hoá đơn kèm câu báo để sửa rồi gửi tiếp.
  const [einvoiceMsg, setEinvoiceMsg] = useState<string | undefined>(undefined)
  const o = preset ?? order.data
  const can = o ? orderActions(o) : null
  const promoName = (id: number) => o?.promotions.find((p) => p.promotionId === id)?.name ?? `CTKM ${id}`
  // NT-BH-031: tên kênh lúc bán (đơn cũ vẫn hiện tên khi kênh đã ngừng — kênh ngừng không còn ở bootstrap).
  const sourceName = (o: { saleSource?: string; saleSourceName?: string }) => o.saleSourceName ?? boot.data?.saleSources.find((s) => s.code === o.saleSource)?.name ?? boot.data?.saleSources[0]?.name ?? ''
  const methodName = (code: string) => methodLabel(code, boot.data?.paymentMethods ?? [])
  const receiptShop = useReceiptStore()

  async function print() {
    if (!o || !boot.data || !receiptShop) return
    // NT-BH-113: cửa hàng trên bill như lúc bán (tên + SĐT shop, logo + website BH17); không in QR hoá đơn.
    // [2026-12-24 04:40 PM Võ Hoàng] NGHIEM-THU — NT-BH-137: in lại đơn ship ghi nợ — QR theo số còn nợ mới nhất của đơn (đóng góp)
    const billQr = await fetchBillQr(o, features, ORDERS_ARE_FAKE)
    const ctx = { store: receiptShop, cashier: boot.data.user.name, test: ORDERS_ARE_FAKE, methodName, billQr }
    const z = buildZReceipt(o, ctx)
    void printReceipt(z ? [buildReceipt(o, ctx), z] : buildReceipt(o, ctx))
  }

  async function moveToZ(line: OrderLine) {
    try {
      const { data } = await request<Order>(`/pos/orders/${o!.id}/lines/${line.lineId}/move-to-z`, { method: 'POST', idempotencyKey: uuidv7() })
      queryClient.setQueryData(['orders', 'detail', data.id], data)
      void queryClient.invalidateQueries({ queryKey: ['orders'] })
      toast.success(`Đã chuyển ${line.name} sang bill ${data.zBill?.code}`)
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : 'Không chuyển được dòng.')
    }
  }

  const lineRows = (lines: OrderLine[], z: boolean) =>
    lines.map((l) => (
      <TableRow key={l.lineId}>
        <TableCell className="whitespace-normal">
          {l.isGift && (
            <Badge variant="secondary" className="mr-1">
              Quà
            </Badge>
          )}
          {l.name}
          <div className="text-xs text-muted-foreground">
            {l.sku} · {l.unitName}
          </div>
          {l.promotions.map((p) => (
            <div key={p.promotionId} className="text-xs text-success">
              {promoName(p.promotionId)}: −{formatVnd(p.amount)}
            </div>
          ))}
        </TableCell>
        <TableCell className="text-right">{formatQty(l.unitQty)}</TableCell>
        <TableCell className="text-right">{formatVnd(l.unitPrice)}</TableCell>
        <TableCell className="text-right">{formatVnd(l.unitPrice * l.unitQty - l.amount - l.taxAmount)}</TableCell>
        <TableCell className="text-right">{formatVnd(l.amount + l.taxAmount)}</TableCell>
        <TableCell className="w-28 text-right">
          {!z && can?.moveToZ && l.amount + l.taxAmount === 0 && (
            <Button size="xs" variant="ghost" onClick={() => setMoving(l)}>
              Sang bill Z
            </Button>
          )}
        </TableCell>
      </TableRow>
    ))

  return (
    <>
      <Dialog open={orderId !== null && returning === null} onOpenChange={(v) => !v && onClose()}>
        <DialogContent className="sm:max-w-4xl">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2">
              Đơn {o?.code} {o && <Badge variant={o.status === 'completed' ? 'outline' : 'secondary'}>{STATUS_LABEL[o.status]}</Badge>}
            </DialogTitle>
            <DialogDescription>
              {o
                ? `${shortTime(o.createdAt)} · ${o.customer.id || o.customer.phone ? `${o.customer.name || o.customer.phone} · ${o.customer.phone}` : 'Khách lẻ'} · Nguồn: ${sourceName(o)}`
                : 'Đang tải…'}
            </DialogDescription>
          </DialogHeader>
          {o && (
            <div className="max-h-[60vh] space-y-3 overflow-auto">
              {orderNote(o) && (
                <p className="rounded-md border bg-muted/40 px-3 py-2 text-sm">
                  <span className="font-medium">Ghi chú hoá đơn:</span> {orderNote(o)}
                </p>
              )}
              <Table className="text-dense">
                <TableHeader>
                  <TableRow>
                    <TableHead>Hàng</TableHead>
                    <TableHead className="text-right">SL</TableHead>
                    <TableHead className="text-right">Đơn giá</TableHead>
                    <TableHead className="text-right">Giảm</TableHead>
                    <TableHead className="text-right">Thành tiền</TableHead>
                    <TableHead />
                  </TableRow>
                </TableHeader>
                <TableBody>{lineRows(o.lines, false)}</TableBody>
              </Table>
              {o.zBill && (
                <section aria-label="Bill Z">
                  <h3 className="text-sm font-medium">
                    Bill Z {o.zBill.code} <span className="text-muted-foreground">— hàng tặng, không khai thuế</span>
                  </h3>
                  <Table className="text-dense">
                    <TableBody>{lineRows(o.zBill.lines, true)}</TableBody>
                  </Table>
                </section>
              )}
              <div className="grid gap-3 text-sm sm:grid-cols-2">
                <dl className="space-y-1">
                  {o.promotions.map((p) => (
                    <div key={p.promotionId} className="flex justify-between gap-2">
                      <dt className="truncate" title={p.name}>
                        {p.code} {p.viaCoupon && <Badge variant="outline">mã</Badge>}
                      </dt>
                      <dd>
                        {p.discount > 0 && `−${formatVnd(p.discount)}`}
                        {p.giftQty > 0 && ` · ${p.giftQty} quà`}
                      </dd>
                    </div>
                  ))}
                </dl>
                <dl className="space-y-1">
                  <div className="flex justify-between">
                    <dt>Tiền hàng / thuế</dt>
                    <dd>
                      {formatVnd(o.subtotal)} / {formatVnd(o.taxTotal)}
                    </dd>
                  </div>
                  <div className="flex justify-between font-semibold">
                    <dt>Tổng</dt>
                    <dd>{formatVnd(o.total)}</dd>
                  </div>
                  {(o.payment.mode === 'split' ? o.payment.parts : [{ method: o.payment.mode, amount: o.total - (o.debt?.amount ?? 0) }]).map((p) => (
                    <div key={p.method} className="flex justify-between text-muted-foreground">
                      <dt>{methodName(p.method)}</dt>
                      <dd>{formatVnd(p.amount)}</dd>
                    </div>
                  ))}
                  {/* [2026-12-10 Võ Hoàng] NT-BH-108: đơn ghi nợ — nợ lúc bán, đã thu nợ, còn nợ (máy chủ tính) */}
                  {o.debt && o.debt.amount > 0 && (
                    <>
                      <div className="flex justify-between text-muted-foreground">
                        <dt>Ghi nợ</dt>
                        <dd>{formatVnd(o.debt.amount)}</dd>
                      </div>
                      {!!o.debt.collected && (
                        <div className="flex justify-between text-muted-foreground">
                          <dt>Đã thu nợ</dt>
                          <dd>{formatVnd(o.debt.collected)}</dd>
                        </div>
                      )}
                      <div className={cn('flex justify-between font-medium', (o.debt.remaining ?? o.debt.amount) > 0 && 'text-destructive')}>
                        <dt>Còn nợ</dt>
                        <dd>{formatVnd(o.debt.remaining ?? o.debt.amount)}</dd>
                      </div>
                    </>
                  )}
                  {can?.viewOnly && (
                    <div className="flex justify-between font-medium">
                      <dt>Đã thu</dt>
                      <dd>{formatVnd(paidAmount(o, boot.data?.paymentMethods ?? []))}</dd>
                    </div>
                  )}
                  {!!o.returnedAmount && (
                    <div className="flex justify-between text-destructive">
                      <dt>Đã hoàn</dt>
                      <dd>−{formatVnd(o.returnedAmount)}</dd>
                    </div>
                  )}
                </dl>
              </div>
            </div>
          )}
          {can?.viewOnly && (
            <p className="text-sm text-muted-foreground">
              Phiếu bán kế toán lập — chỉ xem ở quầy, không tính vào ca / két / báo cáo máy bán. Trả hàng, sửa, huỷ làm ở phần mềm kế toán (BH10 / BH11).
            </p>
          )}
          <DialogFooter className="flex-wrap gap-2">
            {can?.viewOnly ? null : (
              <>
                <Button variant="outline" disabled={!o} onClick={() => void print()}>
                  <Printer /> In lại
                </Button>
                {can?.qr && o?.qr && (
                  <Button variant="outline" onClick={() => setQrOpen(true)}>
                    <QrCode /> Mở QR
                  </Button>
                )}
                {/* [2026-11-27 05:30 PM Võ Hoàng] Đã lên thuế → dấu "Đã lên thuế · số" + PDF; chưa → gửi / gửi lại (đóng góp) */}
                {/* [2026-12-11 Võ Hoàng] NGHIEM-THU — NT-BH-118: kế toán phát hành hoá đơn (BH17) → không nút gửi thuế (đóng góp) */}
                {invoiceHold ? null : o ? (
                  <SaleTaxButtons orderId={o.id} enabled={o.status === 'completed'} onSend={() => setEinvoiceOpen(true)} />
                ) : (
                  <Button variant="outline" disabled>
                    Hoá đơn điện tử
                  </Button>
                )}
                <Button variant="outline" disabled={!can?.returnOrder} onClick={() => o && setReturning(o.id)}>
                  <Undo2 /> Hoàn hàng
                </Button>
                {/* [2026-12-11 Võ Hoàng] NGHIEM-THU — NT-BH-119: đơn còn nợ → thu nợ riêng đơn này (đóng góp) */}
                {o && o.status === 'completed' && orderDebtRemaining(o) > 0 && debtCustomerId(o) && (
                  <Button variant="outline" onClick={() => setCollecting(true)}>
                    <HandCoins /> Thu nợ đơn này
                  </Button>
                )}
              </>
            )}
            <Button onClick={onClose}>Đóng</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
      <ReturnDialog orderId={returning} onClose={() => setReturning(null)} />
      {collecting && o && <CollectOrderDebtDialog order={o} onClose={() => setCollecting(false)} />}
      <EinvoiceDialog
        order={einvoiceOpen && o && !invoiceHold ? o : null}
        {...(einvoiceMsg ? { message: einvoiceMsg } : {})}
        onBuyerError={(fixed, m) => {
          // Đơn kèm người mua vừa gõ (sendInBackground): form mở lại còn nguyên để sửa, không phải gõ lại từ đầu.
          queryClient.setQueryData(['orders', 'detail', fixed.id], fixed)
          setEinvoiceMsg(m)
          setEinvoiceOpen(true)
        }}
        onClose={() => {
          setEinvoiceOpen(false)
          setEinvoiceMsg(undefined)
          void queryClient.invalidateQueries({ queryKey: ['orders', 'detail', o?.id] })
          void queryClient.invalidateQueries({ queryKey: ['einvoiceSale', o?.id] })
        }}
      />
      <QrDialog
        order={qrOpen && o ? o : null}
        onPaid={(paid) => {
          setQrOpen(false)
          queryClient.setQueryData(['orders', 'detail', paid.id], paid)
          toast.success(`Đơn ${paid.code} đã nhận tiền`)
        }}
        onCancelled={(c) => {
          setQrOpen(false)
          queryClient.setQueryData(['orders', 'detail', c.id], c)
        }}
        onClose={() => setQrOpen(false)}
      />
      <ConfirmDialog
        open={moving !== null}
        title="Bỏ gửi thuế sản phẩm này?"
        description={`${moving?.name ?? ''} sẽ chuyển sang bill Z để xử lý nội bộ. Không chuyển ngược lại được ở quầy.`}
        confirmLabel="Chuyển sang bill Z"
        onOpenChange={(v) => !v && setMoving(null)}
        onConfirm={() => {
          const l = moving
          setMoving(null)
          if (l) void moveToZ(l)
        }}
      />
    </>
  )
}
