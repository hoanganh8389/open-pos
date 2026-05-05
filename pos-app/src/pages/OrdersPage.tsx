import { useState } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { Loader2, Search, X, ChevronLeft, ChevronRight, Printer, Receipt, Gift, Tag } from 'lucide-react';
import { Orders } from '@/api';
import type { ListOrdersInput, OrderRow } from '@/api/orders';
import { formatVND, formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';
import { OrderDetailModal } from '@/components/orders/OrderDetailModal';

type DateFilter = NonNullable<ListOrdersInput['date_filter']>;
type AmountFilter = NonNullable<ListOrdersInput['amount_filter']>;
type PaymentFilter = NonNullable<ListOrdersInput['payment_filter']>;
type PromotionFilter = NonNullable<ListOrdersInput['promotion_filter']>;
type CustomerFilter = NonNullable<ListOrdersInput['customer_filter']>;

const DATE_CHIPS: { value: DateFilter; label: string }[] = [
  { value: 'all', label: 'Tất cả' },
  { value: 'today', label: 'Hôm nay' },
  { value: 'yesterday', label: 'Hôm qua' },
  { value: '7days', label: '7 ngày' },
  { value: 'month', label: 'Tháng này' },
];

const AMOUNT_OPTIONS: { value: AmountFilter; label: string }[] = [
  { value: 'all', label: 'Mọi giá trị' },
  { value: 'under_200', label: '< 200K' },
  { value: '200_500', label: '200K – 500K' },
  { value: '500_1000', label: '500K – 1M' },
  { value: 'above_1000', label: '> 1M' },
];

const PAYMENT_OPTIONS: { value: PaymentFilter; label: string }[] = [
  { value: 'all', label: 'Mọi PTTT' },
  { value: 'cash', label: 'Tiền mặt' },
  { value: 'transfer', label: 'Chuyển khoản' },
  { value: 'qr', label: 'QR' },
  { value: 'card', label: 'Thẻ' },
  { value: 'split', label: 'Hỗn hợp' },
];

const PROMOTION_OPTIONS: { value: PromotionFilter; label: string }[] = [
  { value: 'all', label: 'Mọi KM' },
  { value: 'with_promo', label: 'Có khuyến mãi' },
  { value: 'without_promo', label: 'Không KM' },
  { value: 'with_points', label: 'Có dùng điểm' },
  { value: 'with_gifts', label: 'Có quà tặng' },
];

const CUSTOMER_OPTIONS: { value: CustomerFilter; label: string }[] = [
  { value: 'all', label: 'Mọi khách' },
  { value: '__guest__', label: 'Khách lẻ' },
  { value: '__member__', label: 'Thành viên' },
];

const PER_PAGE = 20;

const titleCase = (s: string) =>
  String(s ?? '').toLowerCase().replace(/(?:^|\s)\S/g, (m) => m.toUpperCase());

export function OrdersPage() {
  const [search, setSearch] = useState('');
  const [dateFilter, setDateFilter] = useState<DateFilter>('today');
  const [amountFilter, setAmountFilter] = useState<AmountFilter>('all');
  const [paymentFilter, setPaymentFilter] = useState<PaymentFilter>('all');
  const [promotionFilter, setPromotionFilter] = useState<PromotionFilter>('all');
  const [customerFilter, setCustomerFilter] = useState<CustomerFilter>('all');
  const [page, setPage] = useState(1);
  const [openOrderId, setOpenOrderId] = useState<number | null>(null);

  const params: ListOrdersInput = {
    page,
    per_page: PER_PAGE,
    search: search.trim(),
    date_filter: dateFilter,
    amount_filter: amountFilter,
    payment_filter: paymentFilter,
    promotion_filter: promotionFilter,
    customer_filter: customerFilter,
    sort: 'newest',
  };

  const q = useQuery({
    queryKey: ['orders', 'list', params],
    queryFn: () => Orders.listOrders(params),
    placeholderData: keepPreviousData,
    staleTime: 15_000,
  });

  const items = q.data?.items ?? [];
  const summary = q.data?.summary;
  const pagination = q.data?.pagination;
  const isFetching = q.isFetching;

  const reset = () => {
    setSearch('');
    setDateFilter('today');
    setAmountFilter('all');
    setPaymentFilter('all');
    setPromotionFilter('all');
    setCustomerFilter('all');
    setPage(1);
  };

  return (
    <div className="flex h-full flex-col gap-4 overflow-hidden p-5">
      <div>
        <h1 className="text-xl font-semibold tracking-tight">Lịch sử đơn hàng</h1>
        <p className="text-sm text-muted-foreground">
          Quản lý, lọc và tra cứu đơn POS đã tạo.
        </p>
      </div>

      {/* Summary cards */}
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <SummaryCard label="Số đơn" value={formatNumber(summary?.total_orders ?? 0)} loading={q.isLoading} />
        <SummaryCard label="Doanh thu" value={formatVND(summary?.total_revenue ?? 0)} loading={q.isLoading} />
        <SummaryCard label="TB / đơn" value={formatVND(summary?.average_order_value ?? 0)} loading={q.isLoading} />
        <SummaryCard label="Chưa in" value={formatNumber(summary?.unprinted_orders ?? 0)} loading={q.isLoading} />
      </div>

      {/* Filters */}
      <div className="flex flex-col gap-3 rounded-lg border bg-card p-3">
        <div className="flex flex-wrap items-center gap-2">
          <div className="relative min-w-[260px] flex-1">
            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
            <input
              type="search"
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
                setPage(1);
              }}
              placeholder="Tìm mã đơn, lô, khách, SĐT, thu ngân, KM…"
              className="h-9 w-full rounded-md border border-input bg-background pl-9 pr-9 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
            />
            {search && (
              <button
                type="button"
                onClick={() => setSearch('')}
                className="absolute right-2 top-1/2 -translate-y-1/2 rounded p-1 text-muted-foreground hover:bg-accent"
                aria-label="Xóa"
              >
                <X className="h-4 w-4" />
              </button>
            )}
          </div>
          <FilterSelect
            value={amountFilter}
            onChange={(v) => {
              setAmountFilter(v);
              setPage(1);
            }}
            options={AMOUNT_OPTIONS}
            prefix="Giá trị"
          />
          <FilterSelect
            value={paymentFilter}
            onChange={(v) => {
              setPaymentFilter(v);
              setPage(1);
            }}
            options={PAYMENT_OPTIONS}
            prefix="PTTT"
          />
          <FilterSelect
            value={promotionFilter}
            onChange={(v) => {
              setPromotionFilter(v);
              setPage(1);
            }}
            options={PROMOTION_OPTIONS}
            prefix="KM"
          />
          <FilterSelect
            value={customerFilter}
            onChange={(v) => {
              setCustomerFilter(v);
              setPage(1);
            }}
            options={CUSTOMER_OPTIONS}
            prefix="Khách"
          />
          <button
            type="button"
            onClick={reset}
            className="h-9 rounded-md border border-input bg-background px-3 text-sm font-medium text-muted-foreground hover:bg-accent"
          >
            Xóa lọc
          </button>
        </div>
        <div className="flex flex-wrap gap-2">
          {DATE_CHIPS.map((c) => {
            const active = dateFilter === c.value;
            return (
              <button
                key={c.value}
                type="button"
                onClick={() => {
                  setDateFilter(c.value);
                  setPage(1);
                }}
                className={cn(
                  'rounded-full px-3 py-1 text-xs font-medium transition',
                  active
                    ? 'bg-primary text-primary-foreground'
                    : 'bg-muted text-muted-foreground hover:bg-accent hover:text-foreground',
                )}
              >
                {c.label}
              </button>
            );
          })}
        </div>
      </div>

      {/* Table */}
      <div className="relative flex-1 overflow-hidden rounded-lg border bg-card">
        <div className="h-full overflow-auto">
          <table className="w-full text-sm">
            <thead className="sticky top-0 z-10 bg-card text-xs uppercase tracking-wider text-muted-foreground shadow-[0_1px_0_0_hsl(var(--border))]">
              <tr>
                <th className="px-3 py-2 text-left font-medium">Mã đơn</th>
                <th className="px-3 py-2 text-left font-medium">Thời gian</th>
                <th className="px-3 py-2 text-left font-medium">Khách</th>
                <th className="px-3 py-2 text-right font-medium">SL</th>
                <th className="px-3 py-2 text-right font-medium">Tổng</th>
                <th className="px-3 py-2 text-left font-medium">TT</th>
                <th className="px-3 py-2 text-left font-medium">Thu ngân</th>
                <th className="px-3 py-2 text-center font-medium">In</th>
                <th className="px-3 py-2 text-left font-medium">KM</th>
              </tr>
            </thead>
            <tbody>
              {q.isLoading && (
                <tr>
                  <td colSpan={9} className="px-3 py-12 text-center text-muted-foreground">
                    <Loader2 className="mx-auto mb-2 h-5 w-5 animate-spin" />
                    Đang tải…
                  </td>
                </tr>
              )}
              {q.isError && (
                <tr>
                  <td colSpan={9} className="px-3 py-8 text-center text-destructive">
                    {(q.error as { message?: string })?.message ?? 'Lỗi tải đơn'}
                  </td>
                </tr>
              )}
              {!q.isLoading && items.length === 0 && (
                <tr>
                  <td colSpan={9} className="px-3 py-12 text-center text-muted-foreground">
                    <Receipt className="mx-auto mb-2 h-6 w-6 opacity-40" />
                    Không có đơn nào.
                  </td>
                </tr>
              )}
              {items.map((o) => (
                <OrderRowItem key={o.id} order={o} onClick={() => setOpenOrderId(o.id)} />
              ))}
            </tbody>
          </table>
        </div>

        {/* Loading overlay while refetching with existing data */}
        {isFetching && !q.isLoading && (
          <>
            <div className="pointer-events-none absolute inset-0 z-20 bg-foreground/10" />
            <div className="pointer-events-none absolute inset-0 z-30 flex items-start justify-center pt-6">
              <div className="pointer-events-auto inline-flex items-center gap-2.5 rounded-full border bg-background/95 px-5 py-2.5 text-sm font-semibold text-foreground shadow-lg backdrop-blur">
                <Loader2 className="h-5 w-5 animate-spin text-primary" />
                Đang lọc…
              </div>
            </div>
          </>
        )}
      </div>

      {/* Pagination */}
      {pagination && pagination.total_pages > 1 && (
        <div className="flex items-center justify-between text-sm">
          <span className="text-muted-foreground">
            Trang {pagination.page}/{pagination.total_pages} • {formatNumber(pagination.total_items)} đơn
          </span>
          <div className="flex gap-1">
            <button
              type="button"
              disabled={page <= 1}
              onClick={() => setPage((p) => Math.max(1, p - 1))}
              className="flex h-8 items-center gap-1 rounded-md border border-input bg-background px-3 text-sm disabled:opacity-40"
            >
              <ChevronLeft className="h-4 w-4" /> Trước
            </button>
            <button
              type="button"
              disabled={page >= pagination.total_pages}
              onClick={() => setPage((p) => p + 1)}
              className="flex h-8 items-center gap-1 rounded-md border border-input bg-background px-3 text-sm disabled:opacity-40"
            >
              Sau <ChevronRight className="h-4 w-4" />
            </button>
          </div>
        </div>
      )}

      <OrderDetailModal orderId={openOrderId} onClose={() => setOpenOrderId(null)} />
    </div>
  );
}

function FilterSelect<T extends string>({
  value,
  onChange,
  options,
  prefix,
}: {
  value: T;
  onChange: (v: T) => void;
  options: { value: T; label: string }[];
  prefix?: string;
}) {
  return (
    <select
      value={value}
      onChange={(e) => onChange(e.target.value as T)}
      className="h-9 rounded-md border border-input bg-background px-2 text-sm"
    >
      {options.map((o) => (
        <option key={o.value} value={o.value}>
          {prefix ? `${prefix}: ${o.label}` : o.label}
        </option>
      ))}
    </select>
  );
}

function SummaryCard({ label, value, loading }: { label: string; value: string; loading?: boolean }) {
  return (
    <div className="rounded-lg border bg-card p-3">
      <div className="text-xs uppercase tracking-wider text-muted-foreground">{label}</div>
      <div className="mt-1 text-lg font-semibold tabular-nums">
        {loading ? <span className="text-muted-foreground">…</span> : value}
      </div>
    </div>
  );
}

function OrderRowItem({ order, onClick }: { order: OrderRow; onClick: () => void }) {
  const created = formatDateTime(order.created_at);
  return (
    <tr
      className="cursor-pointer border-t hover:bg-accent/40"
      onClick={onClick}
    >
      <td className="px-3 py-2 font-mono text-xs">{order.code}</td>
      <td className="whitespace-nowrap px-3 py-2 text-xs text-muted-foreground">{created}</td>
      <td className="px-3 py-2">
        <div className="font-medium">{order.customer_name || 'Khách lẻ'}</div>
        {order.customer_phone && (
          <div className="text-xs text-muted-foreground">{order.customer_phone}</div>
        )}
      </td>
      <td className="px-3 py-2 text-right tabular-nums">{order.item_count}</td>
      <td className="px-3 py-2 text-right font-semibold tabular-nums">{formatVND(order.total)}</td>
      <td className="px-3 py-2">
        <span className="rounded bg-muted px-1.5 py-0.5 text-xs">
          {titleCase(order.payment_method_label || order.payment_method)}
        </span>
      </td>
      <td className="px-3 py-2 text-xs text-muted-foreground">{order.cashier_name || '—'}</td>
      <td className="px-3 py-2 text-center">
        {order.printed ? (
          <Printer className="mx-auto h-4 w-4 text-emerald-600" />
        ) : (
          <span className="text-xs text-amber-600">Chưa</span>
        )}
      </td>
      <td className="px-3 py-2">
        <div className="flex items-center gap-1.5 text-xs">
          {order.has_promotions ? (
            <span className="inline-flex items-center gap-1 rounded bg-violet-100 px-1.5 py-0.5 text-violet-700">
              <Tag className="h-3 w-3" />
              {order.promotions_count}
            </span>
          ) : null}
          {order.has_gifts ? (
            <span className="inline-flex items-center gap-1 rounded bg-pink-100 px-1.5 py-0.5 text-pink-700">
              <Gift className="h-3 w-3" />
              {order.gift_count}
            </span>
          ) : null}
        </div>
      </td>
    </tr>
  );
}

function formatDateTime(s: string): string {
  if (!s) return '';
  const d = new Date(s.replace(' ', 'T'));
  if (Number.isNaN(d.getTime())) return s;
  return d.toLocaleString('vi-VN', {
    day: '2-digit',
    month: '2-digit',
    year: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
  });
}
