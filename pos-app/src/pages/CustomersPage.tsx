import { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
  Search,
  X,
  Loader2,
  Phone,
  Mail,
  MapPin,
  Award,
  ShoppingBag,
  Pencil,
  Save,
} from 'lucide-react';
import { toast } from 'sonner';
import { Customers } from '@/api';
import type { Customer } from '@/api/customers';
import { formatVND, formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';
import { OrderDetailModal } from '@/components/orders/OrderDetailModal';

export function CustomersPage() {
  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [selected, setSelected] = useState<Customer | null>(null);
  const [editing, setEditing] = useState(false);
  const [openOrderId, setOpenOrderId] = useState<number | null>(null);

  useEffect(() => {
    const t = setTimeout(() => setDebounced(search.trim()), 300);
    return () => clearTimeout(t);
  }, [search]);

  // Khi search rỗng → list toàn bộ KH (sort theo số đơn DESC)
  // Khi search >= 3 ký tự → search theo query
  // Khi search 1–2 ký tự → giữ list cũ (không gọi API)
  const isAll = debounced.length === 0;
  const isSearching = debounced.length >= 3;
  const enabled = isAll || isSearching;

  const listQ = useQuery({
    queryKey: ['customers', isAll ? 'all' : 'search', isAll ? '' : debounced],
    queryFn: () =>
      isAll ? Customers.searchCustomer('', true) : Customers.searchCustomer(debounced),
    enabled,
    staleTime: 30_000,
    placeholderData: (prev) => prev,
  });

  const customers = listQ.data ?? [];

  // Auto-select first when results come in (only if nothing selected)
  useEffect(() => {
    if (customers.length > 0 && !selected) {
      setSelected(customers[0] ?? null);
    }
  }, [customers, selected]);

  return (
    <div className="flex h-full flex-col gap-4 overflow-hidden p-5">
      <div>
        <h1 className="text-xl font-semibold tracking-tight">Khách hàng</h1>
        <p className="text-sm text-muted-foreground">
          Danh sách thành viên — sắp xếp theo số đơn nhiều nhất. Gõ ≥ 3 ký tự để tìm kiếm.
        </p>
      </div>

      <div className="grid flex-1 grid-cols-1 gap-4 overflow-hidden lg:grid-cols-[360px_1fr]">
        {/* Left: list */}
        <div className="flex flex-col gap-3 overflow-hidden rounded-lg border bg-card p-3">
          <div className="relative">
            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
            <input
              autoFocus
              type="search"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Tên hoặc SĐT (≥ 3 ký tự)…"
              className="h-10 w-full rounded-md border border-input bg-background pl-9 pr-9 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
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

          <div className="flex-1 overflow-auto">
            {!enabled && (
              <div className="py-12 text-center text-xs text-muted-foreground">
                Nhập ≥ 3 ký tự để tìm kiếm.
              </div>
            )}
            {enabled && listQ.isLoading && (
              <div className="flex items-center justify-center py-12 text-sm text-muted-foreground">
                <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                {isAll ? 'Đang tải danh sách…' : 'Đang tìm…'}
              </div>
            )}
            {enabled && !listQ.isLoading && customers.length === 0 && (
              <div className="py-12 text-center text-sm text-muted-foreground">
                {isAll ? 'Chưa có khách hàng nào.' : 'Không tìm thấy khách hàng.'}
              </div>
            )}
            <ul className="space-y-1.5">
              {customers.map((c) => {
                const active = selected?.tgs_person_id === c.tgs_person_id;
                return (
                  <li key={c.id}>
                    <button
                      type="button"
                      onClick={() => {
                        setSelected(c);
                        setEditing(false);
                      }}
                      className={cn(
                        'flex w-full items-start gap-2.5 rounded-md border p-2.5 text-left transition',
                        active
                          ? 'border-primary bg-primary/5'
                          : 'border-transparent hover:bg-accent',
                      )}
                    >
                      <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-bold uppercase">
                        {(c.name || '?').slice(0, 2)}
                      </div>
                      <div className="min-w-0 flex-1">
                        <div className="truncate text-sm font-medium">{c.name || 'Khách'}</div>
                        <div className="text-xs text-muted-foreground">{c.phone}</div>
                      </div>
                      <div className="text-right">
                        <div className="inline-flex items-center gap-1 rounded bg-amber-100 px-1.5 py-0.5 text-[11px] font-semibold text-amber-700">
                          <Award className="h-3 w-3" />
                          {formatNumber(c.loyalty_points)}
                        </div>
                        <div className="mt-0.5 text-[11px] text-muted-foreground">
                          {formatNumber(c.order_count)} đơn
                        </div>
                      </div>
                    </button>
                  </li>
                );
              })}
            </ul>
          </div>
        </div>

        {/* Right: detail */}
        <div className="overflow-auto rounded-lg border bg-card p-4">
          {selected ? (
            <CustomerDetail
              customer={selected}
              editing={editing}
              onEditStart={() => setEditing(true)}
              onEditCancel={() => setEditing(false)}
              onSaved={(updated) => {
                setSelected({ ...selected, ...updated });
                setEditing(false);
              }}
              onOpenOrder={(id) => setOpenOrderId(id)}
            />
          ) : (
            <div className="flex h-full items-center justify-center text-sm text-muted-foreground">
              Chọn một khách hàng từ danh sách bên trái để xem chi tiết.
            </div>
          )}
        </div>
      </div>

      <OrderDetailModal orderId={openOrderId} onClose={() => setOpenOrderId(null)} />
    </div>
  );
}

interface DetailProps {
  customer: Customer;
  editing: boolean;
  onEditStart: () => void;
  onEditCancel: () => void;
  onSaved: (updated: Partial<Customer>) => void;
  onOpenOrder: (id: number) => void;
}

function CustomerDetail({
  customer,
  editing,
  onEditStart,
  onEditCancel,
  onSaved,
  onOpenOrder,
}: DetailProps) {
  const ordersQ = useQuery({
    queryKey: ['customer', customer.tgs_person_id, 'orders'],
    queryFn: () => Customers.getCustomerOrders(customer.tgs_person_id),
    enabled: customer.tgs_person_id > 0,
    staleTime: 30_000,
  });

  return (
    <div className="space-y-5">
      {/* Header */}
      <div className="flex items-start gap-4">
        <div className="flex h-14 w-14 items-center justify-center rounded-full bg-primary/10 text-base font-bold text-primary">
          {(customer.name || '?').slice(0, 2).toUpperCase()}
        </div>
        <div className="min-w-0 flex-1">
          <div className="flex items-center gap-2">
            <h2 className="text-lg font-semibold tracking-tight">{customer.name || 'Khách'}</h2>
            {customer.is_tgs_customer && (
              <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">
                Thành viên
              </span>
            )}
          </div>
          <div className="mt-0.5 text-sm text-muted-foreground">
            {customer.phone || 'Chưa có SĐT'}
          </div>
        </div>
        {!editing && (
          <button
            type="button"
            onClick={onEditStart}
            className="inline-flex h-9 items-center gap-1.5 rounded-md border border-input bg-background px-3 text-sm font-medium hover:bg-accent"
          >
            <Pencil className="h-3.5 w-3.5" />
            Sửa
          </button>
        )}
      </div>

      {/* Stats */}
      <div className="grid gap-3 sm:grid-cols-2">
        <Stat
          icon={<Award className="h-4 w-4 text-amber-600" />}
          label="Điểm tích luỹ"
          value={formatNumber(customer.loyalty_points)}
        />
        <Stat
          icon={<ShoppingBag className="h-4 w-4 text-emerald-600" />}
          label="Số đơn POS"
          value={formatNumber(customer.order_count)}
        />
      </div>

      {/* Info / edit */}
      {editing ? (
        <CustomerEditForm customer={customer} onCancel={onEditCancel} onSaved={onSaved} />
      ) : (
        <div className="grid gap-3 rounded-lg border bg-muted/30 p-4 sm:grid-cols-2">
          <InfoRow icon={<Phone className="h-3.5 w-3.5" />} label="Điện thoại" value={customer.phone} />
          <InfoRow icon={<Mail className="h-3.5 w-3.5" />} label="Email" value={customer.email} />
          <InfoRow
            icon={<MapPin className="h-3.5 w-3.5" />}
            label="Địa chỉ"
            value={customer.address}
            className="sm:col-span-2"
          />
        </div>
      )}

      {/* Orders */}
      <section>
        <h3 className="mb-2 text-sm font-semibold uppercase tracking-wider text-muted-foreground">
          Đơn POS gần đây
        </h3>
        {ordersQ.isLoading && (
          <div className="flex items-center gap-2 py-4 text-sm text-muted-foreground">
            <Loader2 className="h-4 w-4 animate-spin" /> Đang tải đơn…
          </div>
        )}
        {ordersQ.isError && (
          <div className="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive">
            Không tải được lịch sử đơn.
          </div>
        )}
        {ordersQ.data && ordersQ.data.data.length === 0 && (
          <div className="rounded-md border bg-background p-4 text-center text-sm text-muted-foreground">
            Chưa có đơn POS nào.
          </div>
        )}
        {ordersQ.data && ordersQ.data.data.length > 0 && (
          <div className="overflow-hidden rounded-md border">
            <table className="w-full text-sm">
              <thead className="bg-muted text-xs uppercase tracking-wider text-muted-foreground">
                <tr>
                  <th className="px-3 py-2 text-left font-medium">Mã đơn</th>
                  <th className="px-3 py-2 text-left font-medium">Thời gian</th>
                  <th className="px-3 py-2 text-right font-medium">Tổng</th>
                  <th className="px-3 py-2 text-center font-medium">In</th>
                </tr>
              </thead>
              <tbody>
                {ordersQ.data.data.map((o) => (
                  <tr
                    key={o.id}
                    onClick={() => onOpenOrder(o.id)}
                    className="cursor-pointer border-t hover:bg-accent/40"
                  >
                    <td className="px-3 py-2 font-mono text-xs">{o.code}</td>
                    <td className="px-3 py-2 text-xs text-muted-foreground">
                      {formatDateTime(o.created_at)}
                    </td>
                    <td className="px-3 py-2 text-right font-semibold tabular-nums">
                      {formatVND(o.total)}
                    </td>
                    <td className="px-3 py-2 text-center">
                      {o.printed ? (
                        <span className="text-xs text-emerald-600">✓</span>
                      ) : (
                        <span className="text-xs text-amber-600">Chưa</span>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </div>
  );
}

function CustomerEditForm({
  customer,
  onCancel,
  onSaved,
}: {
  customer: Customer;
  onCancel: () => void;
  onSaved: (updated: Partial<Customer>) => void;
}) {
  const qc = useQueryClient();
  const [name, setName] = useState(customer.name);
  const [phone, setPhone] = useState(customer.phone);
  const [email, setEmail] = useState(customer.email);
  const [address, setAddress] = useState(customer.address);

  const saveMu = useMutation({
    mutationFn: () =>
      Customers.saveCustomer({
        phone,
        name,
        email,
        address,
        customerId: customer.tgs_person_id,
      }),
    onSuccess: (res) => {
      toast.success(res.message || 'Đã lưu khách hàng');
      onSaved({ name: res.name, phone: res.phone, email: res.email, address: res.address });
      qc.invalidateQueries({ queryKey: ['customers', 'search'] });
    },
    onError: (e: { message?: string }) => {
      toast.error(e?.message ?? 'Lỗi lưu khách hàng');
    },
  });

  return (
    <form
      onSubmit={(e) => {
        e.preventDefault();
        saveMu.mutate();
      }}
      className="space-y-3 rounded-lg border bg-muted/30 p-4"
    >
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="Tên *">
          <input
            value={name}
            onChange={(e) => setName(e.target.value)}
            required
            className="h-9 w-full rounded-md border border-input bg-background px-2 text-sm"
          />
        </Field>
        <Field label="Điện thoại *">
          <input
            value={phone}
            onChange={(e) => setPhone(e.target.value)}
            required
            className="h-9 w-full rounded-md border border-input bg-background px-2 text-sm"
          />
        </Field>
        <Field label="Email">
          <input
            type="email"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            className="h-9 w-full rounded-md border border-input bg-background px-2 text-sm"
          />
        </Field>
        <Field label="Địa chỉ" className="sm:col-span-2">
          <input
            value={address}
            onChange={(e) => setAddress(e.target.value)}
            className="h-9 w-full rounded-md border border-input bg-background px-2 text-sm"
          />
        </Field>
      </div>
      <div className="flex items-center justify-end gap-2">
        <button
          type="button"
          onClick={onCancel}
          className="h-9 rounded-md border border-input bg-background px-3 text-sm font-medium hover:bg-accent"
        >
          Huỷ
        </button>
        <button
          type="submit"
          disabled={saveMu.isPending}
          className="inline-flex h-9 items-center gap-1.5 rounded-md bg-primary px-4 text-sm font-semibold text-primary-foreground hover:bg-primary/90 disabled:opacity-50"
        >
          {saveMu.isPending ? (
            <Loader2 className="h-4 w-4 animate-spin" />
          ) : (
            <Save className="h-4 w-4" />
          )}
          Lưu
        </button>
      </div>
    </form>
  );
}

function Stat({ icon, label, value }: { icon: React.ReactNode; label: string; value: string }) {
  return (
    <div className="flex items-center gap-3 rounded-lg border bg-background p-3">
      <div className="flex h-9 w-9 items-center justify-center rounded-md bg-muted">{icon}</div>
      <div>
        <div className="text-xs text-muted-foreground">{label}</div>
        <div className="text-base font-semibold tabular-nums">{value}</div>
      </div>
    </div>
  );
}

function InfoRow({
  icon,
  label,
  value,
  className,
}: {
  icon: React.ReactNode;
  label: string;
  value?: string;
  className?: string;
}) {
  return (
    <div className={className}>
      <div className="flex items-center gap-1.5 text-xs uppercase tracking-wider text-muted-foreground">
        {icon}
        {label}
      </div>
      <div className="mt-0.5 text-sm font-medium">{value || '—'}</div>
    </div>
  );
}

function Field({
  label,
  children,
  className,
}: {
  label: string;
  children: React.ReactNode;
  className?: string;
}) {
  return (
    <label className={cn('block', className)}>
      <span className="mb-1 block text-xs font-medium text-muted-foreground">{label}</span>
      {children}
    </label>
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
