import { useQuery } from '@tanstack/react-query';
import { Loader2, Printer, X, Calendar, Hash, Tag, Gift, User } from 'lucide-react';
import { Orders } from '@/api';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogBody, DialogFooter } from '@/components/ui/dialog';
import { formatVND, formatNumber } from '@/lib/format';
import { printOrderDetail } from '@/components/sale/Receipt';
import { cn } from '@/lib/utils';

interface OrderDetailModalProps {
  orderId: number | null;
  onClose: () => void;
}

const fmtCase = (s: string) =>
  String(s ?? '').toLowerCase().replace(/(?:^|\s)\S/g, (m) => m.toUpperCase());

export function OrderDetailModal({ orderId, onClose }: OrderDetailModalProps) {
  const open = orderId !== null;

  const q = useQuery({
    queryKey: ['order-detail', orderId],
    queryFn: () => Orders.getOrderDetail(orderId!),
    enabled: open,
    staleTime: 60_000,
  });

  const detail = q.data;

  return (
    <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
      <DialogContent size="lg">
        <DialogHeader>
          <div className="flex items-center justify-between gap-3">
            <DialogTitle>
              Chi tiết đơn{' '}
              <span className="font-mono text-base text-primary">{detail?.code ?? ''}</span>
            </DialogTitle>
            <button
              type="button"
              onClick={onClose}
              className="rounded-md p-1 text-muted-foreground hover:bg-accent"
              aria-label="Đóng"
            >
              <X className="h-4 w-4" />
            </button>
          </div>
        </DialogHeader>

        <DialogBody className="space-y-4">
          {q.isLoading && (
            <div className="flex h-48 items-center justify-center text-sm text-muted-foreground">
              <Loader2 className="mr-2 h-5 w-5 animate-spin" /> Đang tải chi tiết…
            </div>
          )}

          {q.isError && (
            <div className="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive">
              {(q.error as { message?: string })?.message ?? 'Không tải được chi tiết đơn'}
            </div>
          )}

          {detail && (
            <>
              {/* Meta block */}
              <div className="grid gap-3 rounded-lg border bg-muted/30 p-3 text-sm sm:grid-cols-2">
                <Field
                  icon={<User className="h-3.5 w-3.5" />}
                  label="Khách"
                  value={detail.customer_name || 'Khách lẻ'}
                  sub={detail.customer_phone || undefined}
                />
                <Field
                  icon={<Calendar className="h-3.5 w-3.5" />}
                  label="Thời gian"
                  value={formatDateTime(detail.created_at)}
                  sub={detail.cashier_name ? `Thu ngân: ${detail.cashier_name}` : undefined}
                />
                <Field
                  icon={<Hash className="h-3.5 w-3.5" />}
                  label="Phương thức TT"
                  value={fmtCase(detail.payment_method_label || detail.payment_method)}
                />
                <Field
                  label="Tổng tiền"
                  value={
                    <span className="text-base font-semibold text-primary">
                      {formatVND(detail.total)}
                    </span>
                  }
                  sub={
                    detail.discount > 0
                      ? `Giảm: ${formatVND(detail.discount)}`
                      : undefined
                  }
                />
              </div>

              {/* Items */}
              <Section title="Sản phẩm">
                <div className="overflow-hidden rounded-md border">
                  <table className="w-full text-sm">
                    <thead className="bg-muted text-xs text-muted-foreground">
                      <tr>
                        <th className="px-2 py-1.5 text-left font-medium">Tên</th>
                        <th className="px-2 py-1.5 text-right font-medium">SL</th>
                        <th className="px-2 py-1.5 text-right font-medium">Đơn giá</th>
                        <th className="px-2 py-1.5 text-right font-medium">Thành tiền</th>
                      </tr>
                    </thead>
                    <tbody>
                      {detail.items.map((it, i) => (
                        <tr key={i} className="border-t align-top">
                          <td className="px-2 py-1.5">
                            <div className="font-medium">{it.name}</div>
                            {it.lot_details && it.lot_details.length > 0 && (
                              <div className="mt-1 space-y-0.5">
                                {it.lot_details.map((lot, j) => (
                                  <div
                                    key={j}
                                    className="font-mono text-[11px] text-muted-foreground"
                                  >
                                    # {lot.barcode}
                                    {lot.exp_date ? ` · HSD: ${lot.exp_date}` : ''}
                                  </div>
                                ))}
                              </div>
                            )}
                          </td>
                          <td className="px-2 py-1.5 text-right tabular-nums">
                            {formatNumber(it.qty)}
                          </td>
                          <td className="px-2 py-1.5 text-right tabular-nums">
                            {formatVND(it.price)}
                          </td>
                          <td className="px-2 py-1.5 text-right font-semibold tabular-nums">
                            {formatVND(it.price * it.qty)}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </Section>

              {/* Promotions */}
              {detail.applied_promotions.length > 0 && (
                <Section title="Khuyến mãi áp dụng">
                  <ul className="space-y-1 text-sm">
                    {(detail.applied_promotions as Array<{ name?: string }>).map((p, i) => (
                      <li key={i} className="flex items-center gap-2">
                        <Tag className="h-3.5 w-3.5 text-violet-600" />
                        <span>{p.name ?? `Khuyến mãi #${i + 1}`}</span>
                      </li>
                    ))}
                  </ul>
                </Section>
              )}

              {/* Gifts */}
              {detail.gift_products.length > 0 && (
                <Section title="Quà tặng">
                  <ul className="space-y-1 text-sm">
                    {detail.gift_products.map((g, i) => (
                      <li key={i} className="flex items-center gap-2">
                        <Gift className="h-3.5 w-3.5 text-pink-600" />
                        <span>{g.productName}</span>
                        <span className="text-xs text-muted-foreground">× {g.quantity}</span>
                      </li>
                    ))}
                  </ul>
                </Section>
              )}

              {/* Vouchers */}
              {detail.issued_vouchers.length > 0 && (
                <Section title="Voucher đã phát">
                  <ul className="space-y-1 text-sm">
                    {(detail.issued_vouchers as Array<{ reward_name?: string; code?: string }>).map(
                      (v, i) => (
                        <li key={i} className="flex items-center gap-2">
                          <span>{v.reward_name ?? 'Voucher'}</span>
                          <span className="rounded bg-muted px-1.5 py-0.5 font-mono text-[11px]">
                            {v.code ?? ''}
                          </span>
                        </li>
                      ),
                    )}
                  </ul>
                </Section>
              )}
            </>
          )}
        </DialogBody>

        <DialogFooter>
          <button
            type="button"
            onClick={onClose}
            className="rounded-md border bg-background px-4 py-2 text-sm font-medium hover:bg-accent"
          >
            Đóng
          </button>
          <button
            type="button"
            onClick={() => detail && printOrderDetail(detail)}
            disabled={!detail}
            className={cn(
              'inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground hover:bg-primary/90',
              'disabled:cursor-not-allowed disabled:opacity-50',
            )}
          >
            <Printer className="h-4 w-4" /> In hóa đơn
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function Field({
  icon,
  label,
  value,
  sub,
}: {
  icon?: React.ReactNode;
  label: string;
  value: React.ReactNode;
  sub?: string;
}) {
  return (
    <div>
      <div className="flex items-center gap-1.5 text-xs uppercase tracking-wider text-muted-foreground">
        {icon}
        {label}
      </div>
      <div className="mt-0.5 font-medium">{value}</div>
      {sub && <div className="text-xs text-muted-foreground">{sub}</div>}
    </div>
  );
}

function Section({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <div>
      <h3 className="mb-2 text-sm font-semibold uppercase tracking-wider text-muted-foreground">
        {title}
      </h3>
      {children}
    </div>
  );
}

function formatDateTime(s: string): string {
  if (!s) return '';
  const d = new Date(s.replace(' ', 'T'));
  if (Number.isNaN(d.getTime())) return s;
  return d.toLocaleString('vi-VN', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}
