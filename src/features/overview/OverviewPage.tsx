import { useState, type ReactNode } from 'react'
import { formatVnd } from '@tgs/pos-core'
import { useDashboard } from '@/api/hooks/backoffice'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { localBusinessDate } from '@/features/checkout/checkout'
import { DateRange, Empty, PageShell, Stat } from '@/shared/ui/page'

// Tổng quan bán hàng của chi nhánh (POS cũ pos-dashboard.php): doanh thu, khuyến mãi, hoàn; theo hình thức thanh toán,
// nguồn bán, CTKM (tiền giảm + số quà — đọc từ tiền giảm tách theo CTKM của từng dòng), mặt hàng, giờ.

function Block({ title, children }: { title: string; children: ReactNode }) {
  return (
    <section aria-label={title} className="rounded-lg border bg-card p-3">
      <h2 className="mb-2 text-sm font-medium text-muted-foreground">{title}</h2>
      {children}
    </section>
  )
}

/** Bảng hai cột tên / tiền, kèm thanh tỉ lệ để nhìn nhanh. */
function Bars({ rows }: { rows: { key: string; label: string; value: number; extra?: string }[] }) {
  const max = Math.max(1, ...rows.map((r) => r.value))
  if (!rows.length) return <p className="text-sm text-muted-foreground">Chưa có số liệu.</p>
  return (
    <ul className="space-y-1 text-sm">
      {rows.map((r) => (
        <li key={r.key}>
          <div className="flex justify-between gap-2">
            <span className="truncate" title={r.label}>
              {r.label}
            </span>
            <span className="whitespace-nowrap">
              {formatVnd(r.value)}
              {r.extra && <span className="text-muted-foreground"> · {r.extra}</span>}
            </span>
          </div>
          <div className="h-1.5 rounded bg-muted">
            <div className="h-1.5 rounded bg-primary" style={{ width: `${(r.value / max) * 100}%` }} />
          </div>
        </li>
      ))}
    </ul>
  )
}

export default function OverviewPage() {
  const today = localBusinessDate()
  const [range, setRange] = useState({ from: today, to: today })
  const d = useDashboard(range.from, range.to).data
  return (
    <PageShell title="Tổng quan" actions={<DateRange from={range.from} to={range.to} onChange={(from, to) => setRange({ from, to })} />}>
      {!d ? (
        <Empty>Đang tải…</Empty>
      ) : (
        <>
          <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
            <Stat label="Số đơn" value={d.orderCount} money={false} />
            <Stat label="Doanh thu" value={d.total} />
            <Stat label="Khuyến mãi" value={d.promoDiscount} />
            <Stat label="Thuế GTGT" value={d.taxTotal} />
            <Stat label={`Hoàn hàng (${d.returnCount} phiếu)`} value={d.returnTotal} tone={d.returnTotal ? 'bad' : undefined} />
            <Stat label="Thực thu" value={d.net} tone="good" />
          </div>
          <div className="grid gap-3 lg:grid-cols-3">
            <Block title="Theo hình thức thanh toán">
              <Bars rows={d.byPayment.map((x) => ({ key: x.method, label: x.name, value: x.amount }))} />
            </Block>
            <Block title="Theo nguồn bán">
              <Bars rows={d.bySaleSource.map((x) => ({ key: x.code, label: x.name, value: x.total, extra: `${x.orders} đơn` }))} />
            </Block>
            <Block title="Theo giờ">
              <Bars rows={d.byHour.map((x) => ({ key: String(x.hour), label: `${x.hour}h`, value: x.total, extra: `${x.orders} đơn` }))} />
            </Block>
          </div>
          <div className="grid gap-3 lg:grid-cols-2">
            <Block title="Chương trình khuyến mãi">
              {d.byPromotion.length ? (
                <Table className="text-dense">
                  <TableHeader>
                    <TableRow>
                      <TableHead>Chương trình</TableHead>
                      <TableHead className="text-right">Đơn</TableHead>
                      <TableHead className="text-right">Tiền giảm</TableHead>
                      <TableHead className="text-right">Quà</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {d.byPromotion.map((p) => (
                      <TableRow key={p.promotionId}>
                        <TableCell className="max-w-72 truncate" title={p.name}>
                          <span className="font-mono">{p.code}</span> {p.name}
                        </TableCell>
                        <TableCell className="text-right">{p.orders}</TableCell>
                        <TableCell className="text-right">{formatVnd(p.discount)}</TableCell>
                        <TableCell className="text-right">{p.giftQty || ''}</TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              ) : (
                <p className="text-sm text-muted-foreground">Chưa có đơn áp khuyến mãi.</p>
              )}
            </Block>
            <Block title="Mặt hàng bán chạy">
              <Bars rows={d.topProducts.map((x) => ({ key: x.sku, label: `${x.sku} ${x.name}`, value: x.total, extra: `${x.qty}` }))} />
            </Block>
          </div>
        </>
      )}
    </PageShell>
  )
}
