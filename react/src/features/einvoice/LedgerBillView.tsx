// [2026-11-25 Võ Hoàng] Xem lại bill / phiếu hoàn ngay trong chi tiết chứng từ của màn "Kiểm tra gửi thuế" (như trang cũ) (đóng góp)
import { formatVnd } from '@tgs/pos-core'
import type { LedgerBill, ReturnBill } from '@/api/einvoiceThaoTac'
import { useLedgerBill } from '@/api/hooks/einvoiceThaoTac'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { DataTable } from '@/shared/ui/page'
import { ErrorState, LoadingState } from '@/shared/ui/states'
import { billPromoNote } from './thaoTac'

// Trang cũ (openLedgerDetail): bấm dòng là tải chi tiết chứng từ — phiếu bán dựng bằng mẫu bill POS (tgs_pos_get_order_detail),
// phiếu hoàn dựng bảng sản phẩm hoàn (tgs_pos_get_return_detail). Ở đây hiện cùng dữ liệu bằng bảng của màn React.

const num = (v: unknown) => Number(v ?? 0) || 0
const text = (v: unknown) => String(v ?? '').trim()

function when(v: unknown): string {
  const raw = text(v)
  if (!raw) return '-'
  const d = new Date(raw.includes('T') ? raw : raw.replace(' ', 'T'))
  return Number.isNaN(d.getTime()) ? raw : d.toLocaleString('vi-VN')
}

export function LedgerBillView({ kind, ledgerId }: { kind: 'sale' | 'return'; ledgerId: number }) {
  const q = useLedgerBill(kind, ledgerId)
  if (!ledgerId) return <p className="text-sm text-destructive">{kind === 'return' ? 'Không xác định được phiếu hoàn.' : 'Không xác định được đơn bán.'}</p>
  if (q.error) return <ErrorState title="Không tải được chi tiết chứng từ" error={q.error} onRetry={() => void q.refetch()} />
  if (!q.data) return <LoadingState>Đang tải chi tiết…</LoadingState>
  return kind === 'sale' ? <SaleBill bill={q.data as LedgerBill} /> : <ReturnBillView bill={q.data as ReturnBill} />
}

function Field({ label, value }: { label: string; value: string }) {
  return (
    <div>
      <div className="text-xs text-muted-foreground">{label}</div>
      <div className="font-medium">{value || '-'}</div>
    </div>
  )
}

function SaleBill({ bill: b }: { bill: LedgerBill }) {
  const note = billPromoNote(b)
  const items = b.items ?? []
  return (
    <section aria-label="Bill phiếu bán" className="space-y-2 text-sm">
      {note && <p className="rounded-md border border-primary/30 bg-primary/5 px-3 py-2 text-xs">{note}</p>}
      <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
        <Field label="Mã phiếu" value={text(b.code)} />
        <Field label="Thời gian" value={when(b.created_at)} />
        <Field label="Khách hàng" value={text(b.customer_name) || 'Khách lẻ'} />
        <Field label="Thu ngân" value={text(b.cashier_name)} />
      </div>
      <DataTable>
        <TableHeader>
          <TableRow>
            <TableHead>Sản phẩm</TableHead>
            <TableHead className="text-right">SL</TableHead>
            <TableHead className="text-right">Đơn giá</TableHead>
            <TableHead className="text-right">Thành tiền</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {items.map((it, n) => {
            const qty = num(it.unit_quantity ?? it.qty)
            return (
              <TableRow key={n}>
                <TableCell>
                  <div>{text(it.name) || 'Sản phẩm'}</div>
                  <div className="font-mono text-xs text-muted-foreground">{text(it.sku)}</div>
                </TableCell>
                <TableCell className="text-right">{qty.toLocaleString('vi-VN')} {text(it.unit_name)}</TableCell>
                <TableCell className="text-right">{formatVnd(num(it.price))}</TableCell>
                <TableCell className="text-right">{formatVnd(num(it.display_line_total ?? num(it.price) * qty))}</TableCell>
              </TableRow>
            )
          })}
        </TableBody>
      </DataTable>
      <dl className="ml-auto grid max-w-xs grid-cols-[1fr_auto] gap-x-4 gap-y-0.5">
        {num(b.discount) > 0 && (
          <>
            <dt className="text-muted-foreground">Giảm giá</dt>
            <dd className="text-right">{formatVnd(num(b.discount))}</dd>
          </>
        )}
        <dt className="font-medium">Tổng tiền</dt>
        <dd className="text-right font-semibold">{formatVnd(num(b.total))}</dd>
        {text(b.payment_method_label) && (
          <>
            <dt className="text-muted-foreground">Thanh toán</dt>
            <dd className="text-right">{text(b.payment_method_label)}</dd>
          </>
        )}
      </dl>
    </section>
  )
}

function ReturnBillView({ bill }: { bill: ReturnBill }) {
  const h = (bill.header ?? {}) as Record<string, unknown>
  const items = (bill.items ?? []) as Record<string, unknown>[]
  return (
    <section aria-label="Chi tiết phiếu hoàn" className="space-y-2 text-sm">
      <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
        <Field label="Phiếu hoàn" value={text(h.code)} />
        <Field label="Thời gian" value={when(h.created_at)} />
        <Field label="Đơn bán gốc" value={text(h.sale_code)} />
        <Field label="Thu ngân" value={text(h.cashier_name)} />
        <Field label="Khách hàng" value={text(h.customer_name) || 'Khách lẻ'} />
        <Field label="SĐT" value={text(h.customer_phone)} />
      </div>
      <DataTable>
        <TableHeader>
          <TableRow>
            <TableHead>Sản phẩm hoàn</TableHead>
            <TableHead className="text-right">SL</TableHead>
            <TableHead className="text-right">Đơn giá</TableHead>
            <TableHead className="text-right">Thành tiền</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {items.length === 0 ? (
            <TableRow>
              <TableCell colSpan={4} className="text-center text-muted-foreground">Không có sản phẩm trong phiếu hoàn.</TableCell>
            </TableRow>
          ) : (
            items.map((it, n) => {
              const qty = num(it.display_quantity ?? it.unit_quantity ?? it.quantity)
              const price = num(it.display_unit_price_after_tax ?? it.unit_price_after_tax ?? it.price)
              return (
                <TableRow key={n}>
                  <TableCell>
                    <div>{text(it.product_name) || 'Sản phẩm'}</div>
                    <div className="font-mono text-xs text-muted-foreground">{text(it.product_sku) || '-'}</div>
                  </TableCell>
                  <TableCell className="text-right">{qty.toLocaleString('vi-VN')} {text(it.unit_name)}</TableCell>
                  <TableCell className="text-right">{formatVnd(price)}</TableCell>
                  <TableCell className="text-right">{formatVnd(num(it.line_total_after_tax ?? qty * price))}</TableCell>
                </TableRow>
              )
            })
          )}
        </TableBody>
      </DataTable>
      <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-0.5">
        <dt className="font-medium">Tổng tiền</dt>
        <dd className="text-right font-semibold">{formatVnd(num(h.total_amount))}</dd>
        <dt className="font-medium">Lý do</dt>
        <dd className="text-right">{text(h.reason) || '-'}</dd>
      </dl>
    </section>
  )
}
