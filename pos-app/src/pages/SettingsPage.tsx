import { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
  Building2,
  CreditCard,
  Globe,
  Image as ImageIcon,
  Layers,
  Loader2,
  Palette,
  Phone,
  Save,
  Search,
} from 'lucide-react';
import { toast } from 'sonner';
import { Products, Settings as SettingsApi } from '@/api';
import type { CategoryNode } from '@/api/products';
import type { Settings } from '@/api/settings';
import { cn } from '@/lib/utils';

const PRESET_COLORS = [
  '#2B5BA8',
  '#0EA5E9',
  '#10B981',
  '#F59E0B',
  '#EF4444',
  '#8B5CF6',
  '#EC4899',
  '#0F172A',
];

export function SettingsPage() {
  const qc = useQueryClient();

  const settingsQ = useQuery({
    queryKey: ['settings'],
    queryFn: SettingsApi.getSettings,
    staleTime: 60_000,
  });

  const gatewaysQ = useQuery({
    queryKey: ['settings', 'payment-gateways'],
    queryFn: SettingsApi.getPaymentGateways,
    staleTime: 5 * 60_000,
  });

  const categoriesQ = useQuery({
    queryKey: ['settings', 'categories'],
    queryFn: Products.getCategories,
    staleTime: 5 * 60_000,
  });

  const [form, setForm] = useState<Settings | null>(null);

  useEffect(() => {
    if (settingsQ.data && !form) setForm(settingsQ.data);
  }, [settingsQ.data, form]);

  const saveMu = useMutation({
    mutationFn: (input: Settings) =>
      SettingsApi.saveSettings({
        store_phone: input.store_phone,
        store_website: input.store_website,
        store_hours: input.store_hours,
        store_logo: input.store_logo,
        theme_color: input.theme_color,
        bank_id: input.bank_id,
        bank_account_no: input.bank_account_no,
        bank_account_name: input.bank_account_name,
        selected_categories: input.selected_categories,
      }),
    onSuccess: (res) => {
      toast.success(res.message || 'Đã lưu cấu hình');
      qc.invalidateQueries({ queryKey: ['settings'] });
    },
    onError: (e: { message?: string }) => {
      toast.error(e?.message ?? 'Lỗi lưu cấu hình');
    },
  });

  if (settingsQ.isLoading || !form) {
    return (
      <div className="flex h-full items-center justify-center">
        <Loader2 className="mr-2 h-5 w-5 animate-spin text-primary" />
        <span className="text-sm text-muted-foreground">Đang tải cấu hình…</span>
      </div>
    );
  }
  if (settingsQ.isError) {
    return (
      <div className="p-6 text-sm text-destructive">Không tải được cấu hình.</div>
    );
  }

  const canManage = form.can_manage;
  const update = (patch: Partial<Settings>) => setForm((f) => (f ? { ...f, ...patch } : f));

  return (
    <div className="flex h-full flex-col gap-4 overflow-auto p-5">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-xl font-semibold tracking-tight">Cài đặt POS</h1>
          <p className="text-sm text-muted-foreground">
            Cấu hình hiển thị, màu sắc, danh mục và phương thức thanh toán cho POS.
          </p>
        </div>
        <button
          type="button"
          disabled={!canManage || saveMu.isPending}
          onClick={() => saveMu.mutate(form)}
          className="inline-flex h-10 items-center gap-2 rounded-md bg-primary px-5 text-sm font-semibold text-primary-foreground hover:bg-primary/90 disabled:opacity-50"
        >
          {saveMu.isPending ? (
            <Loader2 className="h-4 w-4 animate-spin" />
          ) : (
            <Save className="h-4 w-4" />
          )}
          Lưu cấu hình
        </button>
      </div>

      {!canManage && (
        <div className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-xs text-amber-800">
          Bạn không có quyền chỉnh sửa cấu hình. Liên hệ quản trị viên.
        </div>
      )}

      <div className="grid gap-4 lg:grid-cols-2">
        {/* Cửa hàng */}
        <Section icon={<Building2 className="h-4 w-4" />} title="Thông tin cửa hàng">
          <Field label="Số điện thoại" icon={<Phone className="h-3.5 w-3.5" />}>
            <input
              value={form.store_phone}
              onChange={(e) => update({ store_phone: e.target.value })}
              disabled={!canManage}
              className="h-9 w-full rounded-md border border-input bg-background px-2 text-sm"
            />
          </Field>
          <Field label="Website" icon={<Globe className="h-3.5 w-3.5" />}>
            <input
              value={form.store_website}
              onChange={(e) => update({ store_website: e.target.value })}
              disabled={!canManage}
              placeholder="thegioisua.vn"
              className="h-9 w-full rounded-md border border-input bg-background px-2 text-sm"
            />
          </Field>
          <Field label="Giờ mở cửa">
            <input
              value={form.store_hours}
              onChange={(e) => update({ store_hours: e.target.value })}
              disabled={!canManage}
              placeholder="07:00 – 22:00"
              className="h-9 w-full rounded-md border border-input bg-background px-2 text-sm"
            />
          </Field>
          <Field label="Logo URL" icon={<ImageIcon className="h-3.5 w-3.5" />}>
            <div className="flex items-center gap-2">
              <input
                type="url"
                value={form.store_logo}
                onChange={(e) => update({ store_logo: e.target.value })}
                disabled={!canManage}
                placeholder="https://…/logo.png"
                className="h-9 flex-1 rounded-md border border-input bg-background px-2 text-sm"
              />
              {form.store_logo && (
                /* eslint-disable-next-line @next/next/no-img-element */
                <img
                  src={form.store_logo}
                  alt="logo"
                  className="h-9 w-9 rounded border bg-white object-contain"
                />
              )}
            </div>
          </Field>
        </Section>

        {/* Theme */}
        <Section icon={<Palette className="h-4 w-4" />} title="Màu chủ đạo">
          <div className="space-y-3">
            <div className="flex items-center gap-3">
              <input
                type="color"
                value={form.theme_color}
                onChange={(e) => update({ theme_color: e.target.value })}
                disabled={!canManage}
                className="h-10 w-14 cursor-pointer rounded border bg-background"
              />
              <input
                type="text"
                value={form.theme_color}
                onChange={(e) => update({ theme_color: e.target.value })}
                disabled={!canManage}
                className="h-10 w-32 rounded-md border border-input bg-background px-2 font-mono text-sm uppercase"
              />
              <div
                className="ml-auto flex h-10 items-center rounded-md px-4 text-sm font-semibold text-white shadow"
                style={{ backgroundColor: form.theme_color }}
              >
                Xem trước
              </div>
            </div>
            <div className="flex flex-wrap gap-2">
              {PRESET_COLORS.map((c) => (
                <button
                  key={c}
                  type="button"
                  disabled={!canManage}
                  onClick={() => update({ theme_color: c })}
                  className={cn(
                    'h-8 w-8 rounded-full border-2 transition',
                    form.theme_color.toLowerCase() === c.toLowerCase()
                      ? 'border-foreground scale-110'
                      : 'border-transparent hover:scale-105',
                  )}
                  style={{ backgroundColor: c }}
                  aria-label={c}
                />
              ))}
            </div>
          </div>
        </Section>

        {/* Bank */}
        <Section icon={<CreditCard className="h-4 w-4" />} title="Tài khoản ngân hàng (in QR)">
          <Field label="Ngân hàng">
            <select
              value={form.bank_id}
              onChange={(e) => update({ bank_id: e.target.value })}
              disabled={!canManage}
              className="h-9 w-full rounded-md border border-input bg-background px-2 text-sm"
            >
              <option value="">— Chọn ngân hàng —</option>
              {(gatewaysQ.data ?? []).map((g) => (
                <option key={g.id} value={g.bank_id}>
                  {g.name} ({g.bank_id.toUpperCase()})
                </option>
              ))}
            </select>
            {gatewaysQ.isLoading && (
              <div className="mt-1 text-[11px] text-muted-foreground">Đang tải gateways…</div>
            )}
            {!gatewaysQ.isLoading && (gatewaysQ.data?.length ?? 0) === 0 && (
              <div className="mt-1 text-[11px] text-muted-foreground">
                Chưa có gateway TTCK nào được kích hoạt.
              </div>
            )}
          </Field>
          <Field label="Số tài khoản">
            <input
              value={form.bank_account_no}
              onChange={(e) => update({ bank_account_no: e.target.value })}
              disabled={!canManage}
              className="h-9 w-full rounded-md border border-input bg-background px-2 text-sm"
            />
          </Field>
          <Field label="Tên chủ tài khoản">
            <input
              value={form.bank_account_name}
              onChange={(e) => update({ bank_account_name: e.target.value })}
              disabled={!canManage}
              className="h-9 w-full rounded-md border border-input bg-background px-2 text-sm uppercase"
            />
          </Field>
        </Section>

        {/* Categories */}
        <Section icon={<Layers className="h-4 w-4" />} title="Danh mục hiển thị trên POS">
          <CategoryPicker
            tree={categoriesQ.data ?? []}
            loading={categoriesQ.isLoading}
            value={form.selected_categories}
            onChange={(next) => update({ selected_categories: next })}
            disabled={!canManage}
          />
        </Section>
      </div>

      {/* Sticky save bottom */}
      <div className="sticky bottom-0 -mx-5 -mb-5 mt-2 border-t bg-card/95 px-5 py-3 backdrop-blur">
        <div className="flex items-center justify-end gap-2">
          <button
            type="button"
            onClick={() => settingsQ.data && setForm(settingsQ.data)}
            disabled={saveMu.isPending}
            className="h-9 rounded-md border border-input bg-background px-3 text-sm font-medium hover:bg-accent"
          >
            Đặt lại
          </button>
          <button
            type="button"
            disabled={!canManage || saveMu.isPending}
            onClick={() => saveMu.mutate(form)}
            className="inline-flex h-9 items-center gap-2 rounded-md bg-primary px-5 text-sm font-semibold text-primary-foreground hover:bg-primary/90 disabled:opacity-50"
          >
            {saveMu.isPending ? (
              <Loader2 className="h-4 w-4 animate-spin" />
            ) : (
              <Save className="h-4 w-4" />
            )}
            Lưu
          </button>
        </div>
      </div>
    </div>
  );
}

function Section({
  icon,
  title,
  children,
}: {
  icon: React.ReactNode;
  title: string;
  children: React.ReactNode;
}) {
  return (
    <section className="rounded-lg border bg-card p-4">
      <div className="mb-3 flex items-center gap-2 text-sm font-semibold uppercase tracking-wider text-muted-foreground">
        {icon}
        {title}
      </div>
      <div className="space-y-3">{children}</div>
    </section>
  );
}

function Field({
  label,
  icon,
  children,
}: {
  label: string;
  icon?: React.ReactNode;
  children: React.ReactNode;
}) {
  return (
    <label className="block">
      <span className="mb-1 flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
        {icon}
        {label}
      </span>
      {children}
    </label>
  );
}

function CategoryPicker({
  tree,
  loading,
  value,
  onChange,
  disabled,
}: {
  tree: CategoryNode[];
  loading: boolean;
  value: string[];
  onChange: (next: string[]) => void;
  disabled?: boolean;
}) {
  const [filter, setFilter] = useState('');

  const flat = useMemo(() => flattenTree(tree), [tree]);
  const filtered = useMemo(() => {
    const q = filter.trim().toLowerCase();
    if (!q) return flat;
    return flat.filter((n) => n.path.toLowerCase().includes(q));
  }, [flat, filter]);

  const set = new Set(value);
  const toggle = (path: string) => {
    if (disabled) return;
    const next = new Set(set);
    if (next.has(path)) next.delete(path);
    else next.add(path);
    onChange(Array.from(next));
  };

  return (
    <div className="space-y-2">
      <div className="relative">
        <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
        <input
          type="search"
          value={filter}
          onChange={(e) => setFilter(e.target.value)}
          placeholder="Lọc danh mục…"
          className="h-9 w-full rounded-md border border-input bg-background pl-9 pr-3 text-sm"
        />
      </div>

      <div className="text-xs text-muted-foreground">
        Đã chọn: <span className="font-semibold text-foreground">{value.length}</span> danh mục
      </div>

      <div className="max-h-72 overflow-auto rounded-md border bg-background">
        {loading ? (
          <div className="flex items-center justify-center py-8 text-sm text-muted-foreground">
            <Loader2 className="mr-2 h-4 w-4 animate-spin" /> Đang tải danh mục…
          </div>
        ) : filtered.length === 0 ? (
          <div className="py-6 text-center text-sm text-muted-foreground">
            Không có danh mục khớp.
          </div>
        ) : (
          <ul className="divide-y">
            {filtered.map((n) => {
              const checked = set.has(n.path);
              return (
                <li key={n.id}>
                  <label
                    className={cn(
                      'flex cursor-pointer items-center gap-2 px-3 py-2 text-sm hover:bg-accent/50',
                      disabled && 'cursor-not-allowed opacity-60',
                    )}
                    style={{ paddingLeft: 12 + n.depth * 16 }}
                  >
                    <input
                      type="checkbox"
                      checked={checked}
                      disabled={disabled}
                      onChange={() => toggle(n.path)}
                      className="h-4 w-4"
                    />
                    <span className="font-medium">{n.name || n.code || `#${n.id}`}</span>
                    <span className="text-xs text-muted-foreground">
                      {n.product_count > 0 && `· ${n.product_count} SP`}
                    </span>
                  </label>
                </li>
              );
            })}
          </ul>
        )}
      </div>
    </div>
  );
}

interface FlatNode {
  id: number;
  name?: string;
  code: string;
  path: string;
  depth: number;
  product_count: number;
}

function flattenTree(nodes: CategoryNode[], depth = 0, out: FlatNode[] = []): FlatNode[] {
  for (const n of nodes) {
    out.push({
      id: n.id,
      name: n.name,
      code: n.code,
      path: n.path,
      depth,
      product_count: n.product_count,
    });
    if (n.children?.length) flattenTree(n.children, depth + 1, out);
  }
  return out;
}
