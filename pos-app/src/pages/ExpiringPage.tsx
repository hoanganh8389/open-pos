import { useEffect, useMemo, useState } from 'react';
import { useQuery, keepPreviousData } from '@tanstack/react-query';
import {
  AlertTriangle,
  CalendarClock,
  CheckCircle2,
  Loader2,
  PackageX,
  RefreshCw,
  Search,
  X,
} from 'lucide-react';
import { Products } from '@/api';
import type {
  ExpiringBucket,
  ExpiringLevel,
  ExpiringLot,
} from '@/api/products';
import { cn } from '@/lib/utils';
import { formatNumber } from '@/lib/format';

const BUCKETS: { value: ExpiringBucket; label: string; tone: string }[] = [
  { value: 'all', label: 'Tất cả', tone: 'bg-muted text-foreground' },
  { value: 'expired', label: 'Đã hết hạn', tone: 'bg-rose-100 text-rose-700' },
  { value: 'critical', label: 'Cấp bách (≤7 ngày)', tone: 'bg-orange-100 text-orange-700' },
  { value: 'warning', label: 'Cảnh báo (8–30 ngày)', tone: 'bg-amber-100 text-amber-700' },
];

const LEVEL_META: Record<ExpiringLevel, { label: string; pill: string; icon: React.ReactNode }> = {
  expired: {
    label: 'Đã hết hạn',
    pill: 'bg-rose-100 text-rose-700 border-rose-200',
    icon: <PackageX className="h-3.5 w-3.5" />,
  },
  critical: {
    label: 'Cấp bách',
    pill: 'bg-orange-100 text-orange-700 border-orange-200',
    icon: <AlertTriangle className="h-3.5 w-3.5" />,
  },
  warning: {
    label: 'Cảnh báo',
    pill: 'bg-amber-100 text-amber-700 border-amber-200',
    icon: <CalendarClock className="h-3.5 w-3.5" />,
  },
  safe: {
    label: 'Còn hạn',
    pill: 'bg-emerald-100 text-emerald-700 border-emerald-200',
    icon: <CheckCircle2 className="h-3.5 w-3.5" />,
  },
};

export function ExpiringPage() {
  const [bucket, setBucket] = useState<ExpiringBucket>('all');
  const [days, setDays] = useState<number>(30);
  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');

  useEffect(() => {
    const t = setTimeout(() => setDebounced(search.trim()), 300);
    return () => clearTimeout(t);
  }, [search]);

  const q = useQuery({
    queryKey: ['expiring-lots', bucket, days, debounced],
    queryFn: () => Products.getExpiringLots({ bucket, days, search: debounced, limit: 300 }),
    placeholderData: keepPreviousData,
    staleTime: 30_000,
  });

  const items = q.data?.items ?? [];
  const stats = q.data?.stats ?? { expired: 0, critical: 0, warning: 0, safe: 0 };

  const sortedItems = useMemo(
    () =>
      [...items].sort((a, b) => {
        const av = a.days_remaining ?? 99999;
        const bv = b.days_remaining ?? 99999;
        return av - bv;
      }),
    [items],
  );

  return (
    <div className="flex h-full flex-col gap-4 overflow-hidden p-5">
      {/* Header */}
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-xl font-semibold tracking-tight">Hàng sắp hết hạn</h1>
          <p className="text-sm text-muted-foreground">
            Quản lý các lô sản phẩm theo hạn sử dụng — ưu tiên xử lý hàng cấp bách.
          </p>
        </div>
        <button
          type="button"
          onClick={() => q.refetch()}
          disabled={q.isFetching}
          className="inline-flex h-9 items-center gap-1.5 rounded-md border border-input bg-background px-3 text-sm font-medium hover:bg-accent disabled:opacity-50"
        >
          <RefreshCw className={cn('h-4 w-4', q.isFetching && 'animate-spin')} />
          Làm mới
        </button>
      </div>

      {/* Stat strip */}
      <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
        <StatCard
          tone="rose"
          icon={<PackageX className="h-5 w-5" />}
          label="Đã hết hạn"
          value={stats.expired}
        />
        <StatCard
          tone="orange"
          icon={<AlertTriangle className="h-5 w-5" />}
          label="Cấp bách (≤7 ngày)"
          value={stats.critical}
        />
        <StatCard
          tone="amber"
          icon={<CalendarClock className="h-5 w-5" />}
          label="Cảnh báo (8–30 ngày)"
          value={stats.warning}
        />
        <StatCard
          tone="emerald"
          icon={<CheckCircle2 className="h-5 w-5" />}
          label="Còn hạn"
          value={stats.safe}
        />
      </div>

      {/* Controls */}
      <div className="flex flex-wrap items-center gap-3 rounded-lg border bg-card p-3">
        <div className="flex flex-wrap items-center gap-1.5">
          {BUCKETS.map((b) => (
            <button
              key={b.value}
              type="button"
              onClick={() => setBucket(b.value)}
              className={cn(
                'rounded-full px-3 py-1.5 text-xs font-medium transition',
                bucket === b.value
                  ? 'bg-primary text-primary-foreground'
                  : 'bg-muted text-muted-foreground hover:bg-accent',
              )}
            >
              {b.label}
            </button>
          ))}
        </div>

        {bucket === 'all' && (
          <label className="ml-2 flex items-center gap-2 text-xs text-muted-foreground">
            Trong vòng
            <select
              value={days}
              onChange={(e) => setDays(Number(e.target.value))}
              className="h-8 rounded-md border border-input bg-background px-2 text-xs"
            >
              <option value={7}>7 ngày</option>
              <option value={14}>14 ngày</option>
              <option value={30}>30 ngày</option>
              <option value={60}>60 ngày</option>
              <option value={90}>90 ngày</option>
              <option value={180}>180 ngày</option>
            </select>
          </label>
        )}

        <div className="relative ml-auto">
          <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
          <input
            type="search"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Tìm tên / SKU / barcode lô…"
            className="h-9 w-64 rounded-md border border-input bg-background pl-9 pr-9 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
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
      </div>

      {/* Table */}
      <div className="relative flex-1 overflow-hidden rounded-lg border bg-card">
        {q.isFetching && !q.isLoading && (
          <div className="pointer-events-none absolute inset-0 z-20 bg-foreground/10" />
        )}
        {q.isFetching && !q.isLoading && (
          <div className="absolute left-1/2 top-6 z-30 -translate-x-1/2 rounded-full bg-background px-5 py-2.5 text-sm font-semibold shadow-lg">
            <span className="inline-flex items-center gap-2">
              <Loader2 className="h-5 w-5 animate-spin text-primary" />
              Đang tải…
            </span>
          </div>
        )}

        <div className="h-full overflow-auto">
          {q.isLoading ? (
            <div className="flex h-40 items-center justify-center text-sm text-muted-foreground">
              <Loader2 className="mr-2 h-4 w-4 animate-spin" /> Đang tải dữ liệu…
            </div>
          ) : sortedItems.length === 0 ? (
            <div className="flex h-40 flex-col items-center justify-center gap-2 text-sm text-muted-foreground">
              <CheckCircle2 className="h-10 w-10 text-emerald-500" />
              Không có lô nào khớp bộ lọc.
            </div>
          ) : (
            <table className="w-full text-sm">
              <thead className="sticky top-0 z-10 bg-card text-xs uppercase tracking-wider text-muted-foreground shadow-sm">
                <tr>
                  <th className="px-3 py-2.5 text-left font-medium">Sản phẩm</th>
                  <th className="px-3 py-2.5 text-left font-medium">Lô / Barcode</th>
                  <th className="px-3 py-2.5 text-left font-medium">NSX</th>
                  <th className="px-3 py-2.5 text-left font-medium">HSD</th>
                  <th className="px-3 py-2.5 text-right font-medium">Còn lại</th>
                  <th className="px-3 py-2.5 text-center font-medium">Mức độ</th>
                </tr>
              </thead>
              <tbody>
                {sortedItems.map((it) => (
                  <ExpiringRow key={it.lot_id} lot={it} />
                ))}
              </tbody>
            </table>
          )}
        </div>
      </div>

      <div className="text-right text-xs text-muted-foreground">
        Tổng: <span className="font-semibold text-foreground">{formatNumber(sortedItems.length)}</span> lô
      </div>
    </div>
  );
}

function ExpiringRow({ lot }: { lot: ExpiringLot }) {
  const meta = LEVEL_META[lot.level];
  const days = lot.days_remaining;

  return (
    <tr className="border-t hover:bg-accent/30">
      <td className="px-3 py-2.5">
        <div className="flex items-center gap-2.5">
          {lot.thumbnail ? (
            // eslint-disable-next-line @next/next/no-img-element
            <img
              src={lot.thumbnail}
              alt=""
              className="h-9 w-9 shrink-0 rounded border bg-muted object-cover"
              loading="lazy"
            />
          ) : (
            <div className="h-9 w-9 shrink-0 rounded border bg-muted" />
          )}
          <div className="min-w-0">
            <div className="truncate font-medium">{lot.product_name}</div>
            <div className="text-xs text-muted-foreground">
              {lot.product_sku || lot.barcode_main || '—'}
            </div>
          </div>
        </div>
      </td>
      <td className="px-3 py-2.5">
        <div className="font-mono text-xs">{lot.lot_code || '—'}</div>
        {lot.barcode && (
          <div className="font-mono text-[11px] text-muted-foreground">{lot.barcode}</div>
        )}
      </td>
      <td className="px-3 py-2.5 text-xs text-muted-foreground">{lot.mfg_date || '—'}</td>
      <td className="px-3 py-2.5 text-xs">
        <span
          className={cn(
            'font-semibold',
            lot.level === 'expired' && 'text-rose-600',
            lot.level === 'critical' && 'text-orange-600',
            lot.level === 'warning' && 'text-amber-700',
          )}
        >
          {lot.exp_date || '—'}
        </span>
      </td>
      <td className="px-3 py-2.5 text-right tabular-nums">
        {days === null || days === undefined ? (
          '—'
        ) : days < 0 ? (
          <span className="font-semibold text-rose-600">Quá {Math.abs(days)} ngày</span>
        ) : (
          <span
            className={cn(
              'font-semibold',
              days <= 7 && 'text-orange-600',
              days > 7 && days <= 30 && 'text-amber-700',
              days > 30 && 'text-emerald-700',
            )}
          >
            {days} ngày
          </span>
        )}
      </td>
      <td className="px-3 py-2.5 text-center">
        <span
          className={cn(
            'inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] font-semibold',
            meta.pill,
          )}
        >
          {meta.icon}
          {meta.label}
        </span>
      </td>
    </tr>
  );
}

function StatCard({
  tone,
  icon,
  label,
  value,
}: {
  tone: 'rose' | 'orange' | 'amber' | 'emerald';
  icon: React.ReactNode;
  label: string;
  value: number;
}) {
  const toneMap: Record<string, string> = {
    rose: 'bg-rose-50 text-rose-700 border-rose-200',
    orange: 'bg-orange-50 text-orange-700 border-orange-200',
    amber: 'bg-amber-50 text-amber-700 border-amber-200',
    emerald: 'bg-emerald-50 text-emerald-700 border-emerald-200',
  };
  return (
    <div className={cn('flex items-center gap-3 rounded-lg border p-3.5', toneMap[tone])}>
      <div className="flex h-10 w-10 items-center justify-center rounded-md bg-white/60">
        {icon}
      </div>
      <div className="min-w-0">
        <div className="text-xs font-medium opacity-80">{label}</div>
        <div className="text-2xl font-semibold tabular-nums">{formatNumber(value)}</div>
      </div>
    </div>
  );
}
