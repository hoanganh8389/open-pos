import { useEffect, useMemo, useRef, useState } from 'react';
import { Calendar, Hash, Minus, Plus, ShoppingCart, Trash2, User as UserIcon, X } from 'lucide-react';
import { formatVND } from '@/lib/format';
import { useCartStore } from '@/stores/cart-store';
import type { CartLine } from '@/stores/cart-store';
import { cn } from '@/lib/utils';
import { CustomerPickerModal } from './CustomerPickerModal';
import { CheckoutModal } from './CheckoutModal';

interface CartGroup {
  productId: number;
  name: string;
  image?: string;
  lines: CartLine[];
  qty: number;
  total: number;
}

export function CartPanel() {
  const lines = useCartStore((s) => s.lines);
  const inc = useCartStore((s) => s.inc);
  const dec = useCartStore((s) => s.dec);
  const remove = useCartStore((s) => s.remove);
  const clear = useCartStore((s) => s.clear);
  const customer = useCartStore((s) => s.customer);
  const subtotal = useCartStore((s) => s.subtotal());
  const totalQty = useCartStore((s) => s.totalQty());

  const [pickCustomer, setPickCustomer] = useState(false);
  const [checkout, setCheckout] = useState(false);
  const scrollerRef = useRef<HTMLDivElement>(null);

  /** Map vertical wheel → horizontal scroll over the cart list. */
  useEffect(() => {
    const el = scrollerRef.current;
    if (!el) return;
    const onWheel = (e: WheelEvent) => {
      // Only translate if the user is scrolling vertically and there's
      // horizontal overflow to consume.
      if (e.deltaY === 0) return;
      if (el.scrollWidth <= el.clientWidth) return;
      e.preventDefault();
      el.scrollLeft += e.deltaY;
    };
    el.addEventListener('wheel', onWheel, { passive: false });
    return () => el.removeEventListener('wheel', onWheel);
  }, []);

  /** Group lines by productId, preserving insertion order. */
  const groups = useMemo<CartGroup[]>(() => {
    const map = new Map<number, CartGroup>();
    for (const l of lines) {
      const key = l.parentProductId ?? l.productId;
      const existing = map.get(key);
      if (existing) {
        existing.lines.push(l);
        existing.qty += l.qty;
        existing.total += l.price * l.qty;
      } else {
        map.set(key, {
          productId: key,
          name: l.parentName ?? l.name,
          image: l.image,
          lines: [l],
          qty: l.qty,
          total: l.price * l.qty,
        });
      }
    }
    return Array.from(map.values());
  }, [lines]);

  return (
    <div className="flex h-full flex-row bg-card">
      {/* LEFT: customer + summary + checkout */}
      <div className="flex w-[280px] shrink-0 flex-col border-r bg-muted/20">
        <div className="flex items-center justify-between border-b px-4 py-3">
          <div className="flex items-center gap-2">
            <ShoppingCart className="h-5 w-5 text-primary" />
            <h2 className="text-base font-semibold">Đơn hàng</h2>
            {totalQty > 0 && (
              <span className="rounded-full bg-primary/10 px-2 py-0.5 text-xs font-medium text-primary">
                {totalQty}
              </span>
            )}
          </div>
          {lines.length > 0 && (
            <button
              type="button"
              onClick={clear}
              className="flex items-center gap-1 rounded-md px-1.5 py-1 text-xs text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
              title="Xóa toàn bộ"
            >
              <Trash2 className="h-3.5 w-3.5" />
            </button>
          )}
        </div>

        <button
          type="button"
          onClick={() => setPickCustomer(true)}
          className="flex items-center gap-3 border-b px-4 py-2.5 text-left transition hover:bg-accent/40"
        >
          <div
            className={cn(
              'flex h-9 w-9 shrink-0 items-center justify-center rounded-full',
              customer ? 'bg-primary/10 text-primary' : 'bg-muted text-muted-foreground',
            )}
          >
            <UserIcon className="h-4 w-4" />
          </div>
          <div className="min-w-0 flex-1">
            <div className="truncate text-sm font-medium">
              {customer ? customer.name : 'Khách lẻ'}
            </div>
            <div className="truncate text-xs text-muted-foreground">
              {customer ? customer.phone || 'Bấm để đổi' : 'Bấm để chọn'}
            </div>
          </div>
        </button>

        <div className="flex-1" />

        <div className="space-y-3 p-4">
          <div className="flex items-baseline justify-between">
            <span className="text-sm text-muted-foreground">Tạm tính</span>
            <span className="text-xl font-bold tabular-nums text-foreground">
              {formatVND(subtotal)}
            </span>
          </div>
          <button
            type="button"
            disabled={lines.length === 0}
            onClick={() => setCheckout(true)}
            className={cn(
              'h-12 w-full rounded-md bg-primary text-base font-semibold text-primary-foreground shadow-sm transition',
              'hover:bg-primary/90',
              'disabled:cursor-not-allowed disabled:opacity-50',
            )}
          >
            Thanh toán {totalQty > 0 ? `(${totalQty})` : ''}
          </button>
        </div>
      </div>

      {/* RIGHT: item list (scrolls horizontally; wheel→horizontal) */}
      <div
        ref={scrollerRef}
        className="min-w-0 flex-1 overflow-x-auto overflow-y-hidden"
      >
        {lines.length === 0 ? (
          <div className="flex h-full flex-col items-center justify-center gap-2 px-6 text-center text-sm text-muted-foreground">
            <ShoppingCart className="h-10 w-10 opacity-30" />
            <p>Chưa có sản phẩm nào</p>
            <p className="text-xs">Bấm vào sản phẩm bên trái để thêm vào đơn</p>
          </div>
        ) : (
          <ul className="flex h-full items-stretch gap-2 p-2">
            {groups.map((g) => (
              <li
                key={g.productId}
                className="flex h-full w-[260px] shrink-0 flex-col gap-1.5 rounded-lg border bg-background p-2 shadow-sm"
              >
                {/* Header: image + name + total */}
                <div className="flex items-start gap-2">
                  <div className="h-10 w-10 shrink-0 overflow-hidden rounded-md bg-muted">
                    {g.image ? (
                      <img src={g.image} alt={g.name} className="h-full w-full object-cover" />
                    ) : null}
                  </div>
                  <div className="min-w-0 flex-1">
                    <div className="line-clamp-2 text-sm font-medium leading-snug">
                      {g.name}
                    </div>
                    <div className="mt-0.5 flex items-baseline justify-between gap-1">
                      <span className="text-[10px] text-muted-foreground tabular-nums">
                        {g.qty} × {formatVND(g.lines[0]?.price ?? 0)}
                      </span>
                      <span className="text-sm font-semibold text-primary tabular-nums">
                        {formatVND(g.total)}
                      </span>
                    </div>
                  </div>
                </div>

                {/* Variant rows (vertical inside the card) */}
                <ul className="min-h-0 flex-1 space-y-1 overflow-y-auto">
                  {g.lines.map((l) => (
                    <li
                      key={l.lineId}
                      className="flex items-center justify-between gap-2 rounded-md bg-muted/40 px-1.5 py-1"
                    >
                      <div className="flex min-w-0 flex-1 flex-wrap items-center gap-x-1.5 gap-y-0.5 text-[10px] text-muted-foreground">
                        {l.lotBarcode && (
                          <span className="inline-flex items-center gap-0.5 truncate font-mono">
                            <Hash className="h-2.5 w-2.5 shrink-0" /> {l.lotBarcode}
                          </span>
                        )}
                        {l.isHsdChild && l.hsdDisplay && (
                          <span className="inline-flex items-center gap-0.5 rounded bg-cyan-100 px-1 py-0.5 font-medium text-cyan-700">
                            <Calendar className="h-2.5 w-2.5" /> {l.hsdDisplay}
                          </span>
                        )}
                        {l.expDate && !l.isHsdChild && (
                          <span className="inline-flex items-center gap-0.5">
                            <Calendar className="h-2.5 w-2.5" /> {l.expDate}
                          </span>
                        )}
                        {!l.lotBarcode && !l.isHsdChild && !l.expDate && (
                          <span>Mặc định</span>
                        )}
                      </div>
                      <div className="flex shrink-0 items-center gap-0.5">
                        {l.isTracking ? (
                          <span className="rounded border border-dashed bg-background px-1 py-0.5 text-[9px] text-muted-foreground">
                            SL 1
                          </span>
                        ) : (
                          <div className="flex items-center gap-0.5 rounded-md border bg-background">
                            <QtyBtn onClick={() => dec(l.lineId)}>
                              <Minus className="h-3 w-3" />
                            </QtyBtn>
                            <span className="min-w-[20px] text-center text-xs font-medium tabular-nums">
                              {l.qty}
                            </span>
                            <QtyBtn onClick={() => inc(l.lineId)}>
                              <Plus className="h-3 w-3" />
                            </QtyBtn>
                          </div>
                        )}
                        <button
                          type="button"
                          onClick={() => remove(l.lineId)}
                          className="rounded p-0.5 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                          aria-label="Xóa dòng"
                        >
                          <X className="h-3 w-3" />
                        </button>
                      </div>
                    </li>
                  ))}
                </ul>
              </li>
            ))}
          </ul>
        )}
      </div>

      <CustomerPickerModal open={pickCustomer} onClose={() => setPickCustomer(false)} />
      <CheckoutModal open={checkout} onClose={() => setCheckout(false)} />
    </div>
  );
}

function QtyBtn({ onClick, children }: { onClick: () => void; children: React.ReactNode }) {
  return (
    <button
      type="button"
      onClick={onClick}
      className="flex h-7 w-7 items-center justify-center text-muted-foreground hover:bg-accent hover:text-foreground"
    >
      {children}
    </button>
  );
}
