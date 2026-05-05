import { useMemo, useState } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import {
  Loader2,
  TrendingUp,
  ShoppingBag,
  Package,
  Users,
  Clock,
  Tag,
  Printer,
  Hourglass,
  RefreshCw,
} from 'lucide-react';
import { Dashboard } from '@/api';
import type { DashboardPreset, DashboardStats } from '@/api/dashboard';
import { formatVND, formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';

const PRESETS: { value: DashboardPreset; label: string }[] = [
  { value: 'today', label: 'Hôm nay' },
  { value: 'yesterday', label: 'Hôm qua' },
  { value: '7days', label: '7 ngày' },
  { value: 'month', label: 'Tháng này' },
  { value: 'custom', label: 'Tuỳ chọn' },
];

export function DashboardPage() {
  const [preset, setPreset] = useState<DashboardPreset>('today');
  const [startDate, setStartDate] = useState('');
  const [endDate, setEndDate] = useState('');

  const params = useMemo(
    () => ({
      preset,
      ...(preset === 'custom' && startDate && endDate
        ? { start_date: startDate, end_date: endDate }
        : {}),
    }),
    [preset, startDate, endDate],
  );

  const q = useQuery({
    queryKey: ['dashboard', 'stats', params],
    queryFn: () => Dashboard.getStats(params),
    placeholderData: keepPreviousData,
    staleTime: 30_000,
    refetchInterval: 60_000,
  });

  const data = q.data;

  return (
    <div className="flex h-full flex-col gap-4 overflow-auto p-5">
      {/* Header */}
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-xl font-semibold tracking-tight">Dashboard</h1>
          <p className="text-sm text-muted-foreground">
            {data?.range_label ?? 'Đang tải dữ liệu…'}
          </p>
        </div>
        <button
          type="button"
          onClick={() => q.refetch()}
          disabled={q.isFetching}
          className="inline-flex h-9 items-center gap-2 rounded-md border border-input bg-background px-3 text-sm font-medium hover:bg-accent disabled:opacity-50"
        >
          <RefreshCw className={cn('h-4 w-4', q.isFetching && 'animate-spin')} />
          Làm mới
        </button>
      </div>

      {/* Preset chips */}
      <div className="flex flex-wrap items-center gap-2 rounded-lg border bg-card p-3">
        {PRESETS.map((p) => {
          const active = preset === p.value;
          return (
            <button
              key={p.value}
              type="button"
              onClick={() => setPreset(p.value)}
              className={cn(
                'rounded-full px-3 py-1 text-xs font-medium transition',
                active
                  ? 'bg-primary text-primary-foreground'
                  : 'bg-muted text-muted-foreground hover:bg-accent hover:text-foreground',
              )}
            >
              {p.label}
            </button>
          );
        })}
        {preset === 'custom' && (
          <div className="ml-2 flex items-center gap-2">
            <input
              type="date"
              value={startDate}
              onChange={(e) => setStartDate(e.target.value)}
              className="h-8 rounded-md border border-input bg-background px-2 text-sm"
            />
            <span className="text-xs text-muted-foreground">→</span>
            <input
              type="date"
              value={endDate}
              onChange={(e) => setEndDate(e.target.value)}
              className="h-8 rounded-md border border-input bg-background px-2 text-sm"
            />
          </div>
        )}
      </div>

      {q.isLoading && (
        <div className="flex flex-1 items-center justify-center text-sm text-muted-foreground">
          <Loader2 className="mr-2 h-5 w-5 animate-spin" /> Đang tải dữ liệu…
        </div>
      )}

      {q.isError && (
        <div className="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive">
          {(q.error as { message?: string })?.message ?? 'Lỗi tải dashboard'}
        </div>
      )}

      {data && (
        <>
          {/* Top KPIs */}
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <KpiCard
              icon={<TrendingUp className="h-4 w-4" />}
              label="Doanh thu"
              value={formatVND(data.summary.total_revenue)}
              tone="primary"
            />
            <KpiCard
              icon={<ShoppingBag className="h-4 w-4" />}
              label="Số đơn"
              value={formatNumber(data.summary.total_orders)}
              tone="emerald"
            />
            <KpiCard
              icon={<Package className="h-4 w-4" />}
              label="Sản phẩm bán"
              value={formatNumber(data.summary.total_items)}
              tone="amber"
            />
            <KpiCard
              icon={<TrendingUp className="h-4 w-4" />}
              label="TB / đơn"
              value={formatVND(data.summary.average_order_value)}
              tone="violet"
            />
          </div>

          {/* Secondary stats */}
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <MiniStat icon={<Users className="h-4 w-4" />} label="Thành viên" value={formatNumber(data.summary.member_orders)} />
            <MiniStat icon={<Users className="h-4 w-4 opacity-60" />} label="Khách lẻ" value={formatNumber(data.summary.guest_orders)} />
            <MiniStat icon={<Tag className="h-4 w-4 text-violet-600" />} label="Đơn có KM" value={formatNumber(data.summary.promo_orders)} />
            <MiniStat icon={<Printer className="h-4 w-4 text-amber-600" />} label="Chưa in" value={formatNumber(data.summary.unprinted_orders)} />
            <MiniStat icon={<Hourglass className="h-4 w-4 text-orange-500" />} label="Chờ xử lý" value={formatNumber(data.summary.pending_orders)} />
          </div>

          <div className="grid flex-1 gap-4 lg:grid-cols-3">
            {/* Hourly chart */}
            <section className="rounded-lg border bg-card p-4 lg:col-span-2">
              <div className="mb-3 flex items-center justify-between">
                <h2 className="text-sm font-semibold">Doanh thu theo giờ</h2>
                {data.peak_hour.hour !== null && data.peak_hour.orders > 0 && (
                  <span className="inline-flex items-center gap-1 text-xs text-muted-foreground">
                    <Clock className="h-3.5 w-3.5" />
                    Giờ cao điểm: <strong className="text-foreground">{data.peak_hour.hour_label}</strong>
                    {' · '}
                    {formatNumber(data.peak_hour.orders)} đơn
                  </span>
                )}
              </div>
              <HourlyChart data={data} />
            </section>

            {/* Top products */}
            <section className="rounded-lg border bg-card p-4">
              <h2 className="mb-3 text-sm font-semibold">Top sản phẩm bán chạy</h2>
              {data.top_products.length === 0 ? (
                <div className="py-8 text-center text-sm text-muted-foreground">
                  Chưa có dữ liệu.
                </div>
              ) : (
                <ol className="space-y-2">
                  {data.top_products.slice(0, 10).map((p, i) => (
                    <li
                      key={`${p.product_id}-${i}`}
                      className="flex items-center gap-3 rounded-md border bg-background p-2"
                    >
                      <span
                        className={cn(
                          'flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-bold',
                          i === 0 && 'bg-amber-100 text-amber-700',
                          i === 1 && 'bg-slate-200 text-slate-700',
                          i === 2 && 'bg-orange-100 text-orange-700',
                          i > 2 && 'bg-muted text-muted-foreground',
                        )}
                      >
                        {i + 1}
                      </span>
                      <div className="min-w-0 flex-1">
                        <div className="truncate text-sm font-medium" title={p.product_name}>
                          {p.product_name}
                        </div>
                        <div className="text-xs text-muted-foreground">
                          SL: <strong className="text-foreground">{formatNumber(p.qty_sold)}</strong>
                          {' · '}
                          {formatVND(p.revenue)}
                        </div>
                      </div>
                    </li>
                  ))}
                </ol>
              )}
            </section>
          </div>
        </>
      )}
    </div>
  );
}

function KpiCard({
  icon,
  label,
  value,
  tone,
}: {
  icon: React.ReactNode;
  label: string;
  value: string;
  tone: 'primary' | 'emerald' | 'amber' | 'violet';
}) {
  const toneCls = {
    primary: 'border-primary/30 bg-primary/5',
    emerald: 'border-emerald-200 bg-emerald-50',
    amber: 'border-amber-200 bg-amber-50',
    violet: 'border-violet-200 bg-violet-50',
  }[tone];
  const iconCls = {
    primary: 'bg-primary/15 text-primary',
    emerald: 'bg-emerald-100 text-emerald-700',
    amber: 'bg-amber-100 text-amber-700',
    violet: 'bg-violet-100 text-violet-700',
  }[tone];
  return (
    <div className={cn('rounded-lg border p-3', toneCls)}>
      <div className="flex items-center justify-between">
        <div className="text-xs uppercase tracking-wider text-muted-foreground">{label}</div>
        <div className={cn('flex h-7 w-7 items-center justify-center rounded-md', iconCls)}>
          {icon}
        </div>
      </div>
      <div className="mt-2 text-xl font-bold tabular-nums">{value}</div>
    </div>
  );
}

function MiniStat({ icon, label, value }: { icon: React.ReactNode; label: string; value: string }) {
  return (
    <div className="flex items-center gap-3 rounded-lg border bg-card p-3">
      <div className="flex h-9 w-9 items-center justify-center rounded-md bg-muted">{icon}</div>
      <div>
        <div className="text-xs text-muted-foreground">{label}</div>
        <div className="text-base font-semibold tabular-nums">{value}</div>
      </div>
    </div>
  );
}

function HourlyChart({ data }: { data: DashboardStats }) {
  const buckets = data.hourly_breakdown;
  const maxRevenue = Math.max(1, ...buckets.map((b) => b.revenue));
  const totalOrders = buckets.reduce((s, b) => s + b.orders, 0);

  if (totalOrders === 0) {
    return (
      <div className="py-12 text-center text-sm text-muted-foreground">
        Chưa có giao dịch trong khoảng này.
      </div>
    );
  }

  return (
    <div className="flex h-56 items-end gap-1">
      {buckets.map((b) => {
        const h = b.revenue > 0 ? Math.max(4, (b.revenue / maxRevenue) * 100) : 0;
        const isPeak =
          data.peak_hour.hour !== null && data.peak_hour.hour === b.hour && b.orders > 0;
        return (
          <div key={b.hour} className="group flex flex-1 flex-col items-center gap-1">
            <div className="relative flex w-full flex-1 items-end">
              <div
                className={cn(
                  'w-full rounded-t transition-all',
                  isPeak ? 'bg-primary' : 'bg-primary/40 group-hover:bg-primary/70',
                )}
                style={{ height: `${h}%` }}
                title={`${b.hour_label} • ${formatNumber(b.orders)} đơn • ${formatVND(b.revenue)}`}
              />
              {b.orders > 0 && (
                <div className="pointer-events-none absolute bottom-full left-1/2 mb-1 hidden -translate-x-1/2 whitespace-nowrap rounded bg-popover px-2 py-1 text-[10px] shadow group-hover:block">
                  {formatNumber(b.orders)} · {formatVND(b.revenue)}
                </div>
              )}
            </div>
            <div className="text-[9px] tabular-nums text-muted-foreground">
              {b.hour % 3 === 0 ? b.hour_label.replace(':00', 'h') : ''}
            </div>
          </div>
        );
      })}
    </div>
  );
}
