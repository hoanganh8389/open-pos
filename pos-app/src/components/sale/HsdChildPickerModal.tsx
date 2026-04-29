import { useEffect, useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Products } from '@/api';
import type { ProductLite, HsdChild } from '@/api/products';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogBody, DialogFooter } from '@/components/ui/dialog';
import { Loader2, Calendar, AlertTriangle, Minus, Plus, Package } from 'lucide-react';
import { formatVND } from '@/lib/format';
import { useCartStore } from '@/stores/cart-store';
import { cn } from '@/lib/utils';

interface HsdChildPickerModalProps {
  product: ProductLite | null;
  onClose: () => void;
}

/**
 * For non-tracking products that have HSD child SKUs (different exp dates).
 * User picks qty per HSD child; each becomes a cart line tagged with parent.
 */
export function HsdChildPickerModal({ product, onClose }: HsdChildPickerModalProps) {
  const open = product !== null;
  const addHsdChild = useCartStore((s) => s.addHsdChild);
  const qtyInCartForChild = useCartStore((s) => s.qtyInCartForChild);

  /** childId → qty selected in this dialog */
  const [selection, setSelection] = useState<Record<number, number>>({});

  useEffect(() => {
    setSelection({});
  }, [product?.tgs_product_id]);

  const children = useQuery({
    queryKey: ['hsd-children', product?.tgs_product_id],
    queryFn: () => Products.getHsdChildren(product!.tgs_product_id),
    enabled: open,
  });

  const totalQty = useMemo(
    () => Object.values(selection).reduce((s, n) => s + (n || 0), 0),
    [selection],
  );
  const totalAmount = useMemo(() => {
    if (!children.data) return 0;
    return children.data.reduce((sum, c) => sum + c.price * (selection[c.id] ?? 0), 0);
  }, [children.data, selection]);

  function getMax(child: HsdChild): number {
    const inCart = qtyInCartForChild(child.tgs_product_id);
    return Math.max(0, child.stock_qty - inCart);
  }

  function bump(child: HsdChild, delta: number) {
    setSelection((s) => {
      const cur = s[child.id] ?? 0;
      const max = getMax(child);
      const next = Math.max(0, Math.min(max, cur + delta));
      const out = { ...s };
      if (next === 0) delete out[child.id];
      else out[child.id] = next;
      return out;
    });
  }

  function setQ(child: HsdChild, q: number) {
    setSelection((s) => {
      const max = getMax(child);
      const v = Math.max(0, Math.min(max, q));
      const out = { ...s };
      if (v === 0) delete out[child.id];
      else out[child.id] = v;
      return out;
    });
  }

  function handleClose() {
    setSelection({});
    onClose();
  }

  function handleConfirm() {
    if (!product || !children.data) return;
    for (const child of children.data) {
      const qty = selection[child.id] ?? 0;
      if (qty <= 0) continue;
      addHsdChild(child, { qty, parent: product });
    }
    handleClose();
  }

  return (
    <Dialog open={open} onOpenChange={(o) => !o && handleClose()}>
      <DialogContent size="lg">
        <DialogHeader>
          <DialogTitle>Chọn theo hạn sử dụng</DialogTitle>
          {product && (
            <p className="mt-1 text-sm text-muted-foreground">
              {product.name} · {formatVND(product.price)}
              {product.stock_qty > 0 && (
                <span className="ml-2 text-xs">· Tổng tồn {product.stock_qty}</span>
              )}
            </p>
          )}
        </DialogHeader>

        <DialogBody className="space-y-2">
          {children.isLoading && (
            <div className="flex h-32 items-center justify-center text-sm text-muted-foreground">
              <Loader2 className="mr-2 h-4 w-4 animate-spin" /> Đang tải HSD…
            </div>
          )}

          {children.isError && (
            <div className="flex items-start gap-2 rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive">
              <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
              {(children.error as { message?: string })?.message ?? 'Không tải được danh sách HSD'}
            </div>
          )}

          {children.data && children.data.length === 0 && (
            <div className="rounded-md border bg-muted/40 p-4 text-center text-sm text-muted-foreground">
              Sản phẩm chưa có HSD nào trong kho.
            </div>
          )}

          {children.data && children.data.length > 0 && (
            <ul className="space-y-2">
              {children.data.map((child) => (
                <HsdRow
                  key={child.id}
                  child={child}
                  qty={selection[child.id] ?? 0}
                  inCart={qtyInCartForChild(child.tgs_product_id)}
                  onBump={(d) => bump(child, d)}
                  onSet={(q) => setQ(child, q)}
                />
              ))}
            </ul>
          )}
        </DialogBody>

        <DialogFooter>
          <div className="mr-auto text-sm">
            <span className="text-muted-foreground">Đã chọn: </span>
            <span className="font-semibold tabular-nums">{totalQty}</span>
            {totalQty > 0 && (
              <span className="ml-3 font-semibold text-primary">{formatVND(totalAmount)}</span>
            )}
          </div>
          <button
            type="button"
            onClick={handleClose}
            className="rounded-md border bg-background px-4 py-2 text-sm font-medium hover:bg-accent"
          >
            Hủy
          </button>
          <button
            type="button"
            onClick={handleConfirm}
            disabled={totalQty === 0 || children.isLoading}
            className={cn(
              'rounded-md bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground hover:bg-primary/90',
              'disabled:cursor-not-allowed disabled:opacity-50',
            )}
          >
            Thêm vào đơn
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function HsdRow({
  child,
  qty,
  inCart,
  onBump,
  onSet,
}: {
  child: HsdChild;
  qty: number;
  inCart: number;
  onBump: (delta: number) => void;
  onSet: (qty: number) => void;
}) {
  const days = child.days_remaining;
  const expClass =
    days === null || days === undefined
      ? 'text-muted-foreground'
      : days < 0
        ? 'text-destructive'
        : days < 30
          ? 'text-orange-600'
          : 'text-emerald-600';
  const max = Math.max(0, child.stock_qty - inCart);
  const selected = qty > 0;
  const exhausted = max === 0;

  return (
    <li
      className={cn(
        'flex items-center justify-between gap-3 rounded-lg border p-3 transition',
        selected ? 'border-primary bg-primary/5' : 'border-border',
        exhausted && 'opacity-60',
      )}
    >
      <div className="flex flex-1 flex-col gap-1">
        <div className="flex items-center gap-2 text-sm font-medium">
          <Package className="h-3.5 w-3.5 text-muted-foreground" />
          {child.hsd_display || child.hsd || 'Không HSD'}
          <span className="rounded bg-muted px-1.5 py-0.5 font-mono text-[10px] text-muted-foreground">
            {child.sku}
          </span>
        </div>
        <div className="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-muted-foreground">
          {child.hsd && (
            <span className="inline-flex items-center gap-1">
              <Calendar className="h-3 w-3" />
              <span className={cn('font-medium', expClass)}>{child.hsd_display || child.hsd}</span>
              {days !== null && days !== undefined && (
                <span className={cn(expClass)}>
                  ({days >= 0 ? `còn ${days}d` : `quá ${Math.abs(days)}d`})
                </span>
              )}
            </span>
          )}
          <span>
            Tồn: <span className="font-medium text-foreground">{child.stock_qty}</span>
            {inCart > 0 && (
              <span className="ml-1 text-amber-600">(đã trong giỏ {inCart})</span>
            )}
          </span>
        </div>
      </div>
      <div className="flex items-center gap-1 rounded-md border bg-background">
        <button
          type="button"
          onClick={() => onBump(-1)}
          disabled={qty === 0}
          className="flex h-8 w-8 items-center justify-center text-muted-foreground hover:bg-accent disabled:opacity-30"
          aria-label="Giảm"
        >
          <Minus className="h-3.5 w-3.5" />
        </button>
        <input
          type="number"
          min={0}
          max={max}
          value={qty}
          onChange={(e) => onSet(Number(e.target.value) || 0)}
          className={cn(
            'h-8 w-14 bg-transparent text-center text-sm tabular-nums outline-none',
            selected ? 'font-semibold text-primary' : 'text-muted-foreground',
          )}
        />
        <button
          type="button"
          onClick={() => onBump(1)}
          disabled={qty >= max}
          className="flex h-8 w-8 items-center justify-center text-muted-foreground hover:bg-accent disabled:opacity-30"
          aria-label="Tăng"
        >
          <Plus className="h-3.5 w-3.5" />
        </button>
      </div>
    </li>
  );
}
