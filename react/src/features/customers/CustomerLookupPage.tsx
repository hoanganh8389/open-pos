import { useMemo, useState, type FormEvent } from 'react'
import { ArrowRight, Search } from 'lucide-react'
import { formatVnd } from '@tgs/pos-core'
import { api } from '@/api/client'
import { useBootstrap } from '@/application/useBootstrap'
import { useAllCustomerOrders } from '@/api/hooks/backoffice'
import type { Customer } from '@/api/types'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { OrderDetailDialog } from '@/features/orders/OrderDetailDialog'
import { STATUS_LABEL } from '@/features/orders/status'
import { useSellNext } from '@/features/sale/useSellNext'
import { cn } from '@/lib/utils'
import { DataTable, Empty, EmptyRow, PageShell, Section } from '@/shared/ui/page'
import { ErrorState, LoadingState, PageState } from '@/shared/ui/states'
import { useSubmitGuard } from '@/shared/ui/useSubmitGuard'
import { dateTime } from '@/shared/ui/time'
import { ALL_SHOPS, itemCount, lookupStats, notFoundMessage, ordersOfShop, parseLookupQuery, shopOf, shopsOf, type HomeShop } from './lookup'

// Tra cứu lịch sử toàn quốc giống POS cũ (pos-customer-lookup.php): đầu trang (tiêu đề + dòng luật tìm), thanh lọc (ô tìm + Tra cứu
// + Xoá); thẻ khách (tên, SĐT, Bán tiếp | Địa chỉ, Email, MST, Ngày sinh | Số shop, Số đơn, Tổng tiền, Mua gần nhất);
// trúng nhiều khách thì hàng chip chọn khách; dưới là "Shop đã mua" (Tất cả shop + từng shop) và bảng "Đơn của khách"
// (Shop, Số phiếu, Ngày, Số món, Thành tiền), bấm dòng xem chi tiết đơn. Khách / đơn lấy ở module pos: đơn mọi chi nhánh.

// `error`: tra cứu hỏng — hiện câu lỗi của máy chủ (vd hết quyền / mất mạng) kèm nút Thử lại, không đổi thành câu "không thấy khách".
type Result = { customers: Customer[] } | { message: string } | { error: unknown }

export default function CustomerLookupPage() {
  const [text, setText] = useState('')
  const [result, setResult] = useState<Result | null>(null)
  const [picked, setPicked] = useState<string | null>(null)
  // Khoá tra cứu đồng bộ: Enter + bấm nút cùng lúc chỉ gửi một yêu cầu.
  const searching = useSubmitGuard()
  const busy = searching.busy

  async function search(e?: FormEvent) {
    e?.preventDefault()
    const q = parseLookupQuery(text)
    if (q.kind === 'invalid') return setResult({ message: q.message })
    await searching.run(async () => {
      try {
        const customers = await api.get<Customer[]>('/pos/customers', { q: q.q })
        setResult(customers.length ? { customers } : { message: notFoundMessage(q) })
        setPicked(customers[0]?.id ?? null)
      } catch (error) {
        setResult({ error })
        setPicked(null)
      }
    })
  }

  function reset() {
    setText('')
    setResult(null)
    setPicked(null)
  }

  const customers = result && 'customers' in result ? result.customers : []
  const customer = customers.find((c) => c.id === picked) ?? customers[0]

  return (
    <PageShell
      title="Tra cứu lịch sử toàn quốc"
      note={
        <>
          Số: gõ vài số cuối cũng được (khớp theo <b>đuôi số</b>) · Tên: gõ không dấu cũng ra, tối thiểu 3 ký tự (khớp theo <b>từ</b>)
        </>
      }
      filters={
        <form className="flex min-w-0 flex-wrap gap-2" onSubmit={(e) => void search(e)}>
          <Input
            type="search"
            aria-label="SĐT hoặc tên khách"
            className="w-80 max-w-full"
            placeholder="Số điện thoại hoặc tên khách — VD: 9255 · nguyen van thuy"
            autoComplete="off"
            autoFocus
            value={text}
            onChange={(e) => setText(e.target.value)}
          />
          <Button type="submit" disabled={busy}>
            <Search /> Tra cứu
          </Button>
          <Button type="button" variant="outline" onClick={reset}>
            Xoá
          </Button>
        </form>
      }
    >
      {busy && <LoadingState>Đang tra cứu…</LoadingState>}
      {!busy && result && 'error' in result && <ErrorState title="Không tra được, thử lại sau." error={result.error} onRetry={() => void search()} />}
      {result && 'message' in result && <Empty>{result.message}</Empty>}
      {customer && <CustomerHistory key={customer.id} customer={customer} others={customers} onPick={setPicked} />}
    </PageShell>
  )
}

function CustomerHistory({ customer, others, onPick }: { customer: Customer; others: Customer[]; onPick: (id: string) => void }) {
  const boot = useBootstrap()
  const orders = useAllCustomerOrders(customer.id)
  const sellNext = useSellNext()
  const [shop, setShop] = useState(ALL_SHOPS)
  const [open, setOpen] = useState<string | null>(null)
  const home: HomeShop = useMemo(() => ({ code: boot.data?.branch.code ?? '', name: boot.data?.branch.name ?? 'Shop này' }), [boot.data])
  const all = useMemo(() => orders.data?.items ?? [], [orders.data])
  const shops = useMemo(() => shopsOf(all, home), [all, home])
  const stats = useMemo(() => lookupStats(all, customer, home), [all, customer, home])
  const list = useMemo(() => ordersOfShop(all, shop, home), [all, shop, home])
  const shopName = shops.find((s) => s.code === shop)?.name

  return (
    <>
      <Section
        label={`Khách ${customer.name}`}
        className="grid gap-3 lg:grid-cols-[minmax(190px,0.8fr)_minmax(280px,1.3fr)_minmax(260px,1.1fr)] lg:items-center"
      >
        <div className="min-w-0">
          <div className="flex flex-wrap items-center gap-2">
            <h2 className="text-lg font-bold">{customer.name}</h2>
            <span className="rounded-full bg-primary/10 px-2 py-0.5 font-mono text-sm font-semibold text-primary">{customer.phone}</span>
          </div>
          {customer.phone && (
            <Button size="sm" className="mt-2" title="Chọn khách này rồi quay lại màn bán hàng" onClick={() => void sellNext(customer)}>
              <ArrowRight /> Bán tiếp
            </Button>
          )}
        </div>
        <dl className="grid grid-cols-2 gap-x-3 gap-y-1.5 rounded-md bg-muted/50 px-3 py-2 text-sm">
          <Field label="Địa chỉ" value={customer.address} />
          <Field label="Email" value={customer.email} />
          <Field label="Mã số thuế" value={customer.taxCode} />
          <Field label="Ngày sinh" value={customer.birthday ? dateOnly(customer.birthday) : ''} />
        </dl>
        <dl className="grid grid-cols-2 gap-x-3 gap-y-1.5 text-sm">
          <Field label="Số shop" value={stats.shopCount.toLocaleString('vi-VN')} strong />
          <Field label="Số đơn" value={stats.orderCount.toLocaleString('vi-VN')} strong />
          <Field label="Tổng tiền" value={formatVnd(stats.total)} strong />
          <Field label="Mua gần nhất" value={stats.lastAt ? dateTime(stats.lastAt) : ''} />
        </dl>
      </Section>

      {others.length > 1 && (
        <div className="flex flex-wrap items-center gap-1.5 text-sm" role="group" aria-label="Khách khớp">
          <span className="text-muted-foreground">Có {others.length} khách khớp:</span>
          {others.map((c) => (
            <Button
              key={c.id}
              size="xs"
              variant={c.id === customer.id ? 'default' : 'outline'}
              aria-pressed={c.id === customer.id}
              onClick={() => onPick(c.id)}
            >
              {c.name} · {c.phone}
            </Button>
          ))}
        </div>
      )}

      <div className="grid gap-3 lg:grid-cols-[280px_minmax(0,1fr)]">
        <Section title="Shop đã mua">
          <div className="flex flex-col gap-1.5">
            <ShopButton
              active={shop === ALL_SHOPS}
              name="Tất cả shop"
              meta={`${stats.orderCount} đơn · ${formatVnd(stats.total)}`}
              onClick={() => setShop(ALL_SHOPS)}
            />
            {shops.map((s) => (
              <ShopButton
                key={s.code}
                active={shop === s.code}
                name={s.name}
                meta={`${s.orders} đơn · ${formatVnd(s.total)} · ${dateTime(s.lastAt)}`}
                onClick={() => setShop(s.code)}
              />
            ))}
          </div>
        </Section>
        <Section
          label="Đơn của khách"
          title={shopName ? `Đơn của khách tại ${shopName}` : 'Đơn của khách'}
          actions={<span className="text-xs text-muted-foreground">Bấm vào dòng để xem chi tiết</span>}
        >
          {orders.data?.truncated && (
            <p className="text-sm text-destructive">
              Khách có {orders.data.meta?.total} đơn, mới tải {all.length}.
            </p>
          )}
          <PageState
            ready={!!orders.data}
            error={orders.error}
            errorTitle="Không tải được đơn của khách"
            onRetry={() => void orders.refetch()}
            empty={!all.length}
            emptyText="Chưa có đơn hàng nào."
          >
            <DataTable framed={false}>
              <TableHeader>
                <TableRow>
                  <TableHead>Shop</TableHead>
                  <TableHead>Số phiếu</TableHead>
                  <TableHead>Ngày</TableHead>
                  <TableHead className="text-right">Số món</TableHead>
                  <TableHead className="text-right">Thành tiền</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {list.length === 0 && <EmptyRow colSpan={5}>Chưa có đơn hàng nào ở shop này.</EmptyRow>}
                {list.map((o) => (
                  <TableRow key={o.id} className="cursor-pointer" onClick={() => setOpen(o.id)}>
                    <TableCell className="max-w-40 truncate">{shopOf(o, home).name}</TableCell>
                    <TableCell className="font-mono">
                      {o.code}
                      {o.zBill && <span className="ml-1 text-xs text-muted-foreground">+Z</span>}
                      {o.status !== 'completed' && <span className="ml-1 text-xs text-muted-foreground">({STATUS_LABEL[o.status]})</span>}
                    </TableCell>
                    <TableCell>{dateTime(o.createdAt)}</TableCell>
                    <TableCell className="text-right">{itemCount(o).toLocaleString('vi-VN')}</TableCell>
                    <TableCell className="text-right">{formatVnd(o.total)}</TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </DataTable>
          </PageState>
        </Section>
      </div>
      <OrderDetailDialog orderId={open} onClose={() => setOpen(null)} />
    </>
  )
}

const dateOnly = (iso: string) => {
  const [y, m, d] = iso.slice(0, 10).split('-')
  return d && m && y ? `${d}/${m}/${y}` : iso
}

function Field({ label, value, strong }: { label: string; value: string; strong?: boolean }) {
  return (
    <div className="min-w-0">
      <dt className="text-xs text-muted-foreground">{label}</dt>
      <dd className={cn('truncate', strong && 'text-base font-semibold')} title={value}>
        {value || '-'}
      </dd>
    </div>
  )
}

function ShopButton({ active, name, meta, onClick }: { active: boolean; name: string; meta: string; onClick: () => void }) {
  return (
    <Button
      variant="outline"
      aria-pressed={active}
      onClick={onClick}
      className={cn(
        'h-auto flex-col items-start gap-0 px-2.5 py-1.5 text-left whitespace-normal',
        active && 'border-primary bg-primary/10 hover:bg-primary/15',
      )}
    >
      <span className="font-medium">{name}</span>
      <span className="text-xs font-normal text-muted-foreground">{meta}</span>
    </Button>
  )
}
