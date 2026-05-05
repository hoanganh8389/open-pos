import { useEffect, useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Products } from '@/api';
import type { ProductLite, ProductLot } from '@/api/products';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogBody, DialogFooter } from '@/components/ui/dialog';
import { Loader2, Calendar, Hash, AlertTriangle, Search, Check } from 'lucide-react';
import { formatVND } from '@/lib/format';
import { useCartStore } from '@/stores/cart-store';
import { cn } from '@/lib/utils';

interface LotPickerModalProps {
  product: ProductLite | null;
  onClose: () => void;
}

/**
 * Identifier picker for tracked products. Each lot_barcode is a UNIQUE physical
 * unit (serial-like) — qty is always 1. User toggles N units to add to cart;
 * each becomes its own cart line.
 */
export function LotPickerModal({ product, onClose }: LotPickerModalProps) {
  const open = product !== null;
  const addProduct = useCartStore((s) => s.addProduct);
  const cartLines = useCartStore((s) => s.lines);

  /** Set of lot barcodes currently selected in this dialog. */
  const [selected, setSelected] = useState<Set<string>>(new Set());
  const [search, setSearch] = useState('');

  useEffect(() => {
    setSelected(new Set());
    setSearch('');
  }, [product?.tgs_product_id]);

  const lots = useQuery({
    queryKey: ['product-lots', product?.tgs_product_id],
    queryFn: () =>
      Products.getProductLots({
        productId: product!.tgs_product_id,
        quantity: 1,
      }),
    enabled: open,
  });

  // Mã đã có trong giỏ → disable, không cho chọn lại
  const inCart = useMemo(() => {
    const set = new Set<string>();
    for (const l of cartLines) if (l.lotBarcode) set.add(l.lotBarcode);
    return set;
  }, [cartLines]);

  const visible = useMemo(() => {
    const all = lots.data?.lots ?? [];
    if (!search.trim()) return all;
    const q = search.trim().toLowerCase();
    return all.filter(
      (l) =>
        l.barcode.toLowerCase().includes(q) ||
        (l.lot_code && l.lot_code.toLowerCase().includes(q)),
    );
  }, [lots.data, search]);

  function toggle(barcode: string) {
    if (inCart.has(barcode)) return;
    setSelected((s) => {
      const next = new Set(s);
      if (next.has(barcode)) next.delete(barcode);
      else next.add(barcode);
      return next;
    });
  }

  function handleClose() {
    setSelected(new Set());
    setSearch('');
    onClose();
  }

  function handleConfirm() {
    if (!product || !lots.data?.lots) return;
    for (const lot of lots.data.lots) {
      if (!selected.has(lot.barcode)) continue;
      addProduct(product, {
        qty: 1,
        lotBarcode: lot.barcode,
        lotCode: lot.lot_code,
        expDate: lot.exp_date,
      });
    }
    handleClose();
  }

  const totalQty = selected.size;

  return (
    <Dialog open={open} onOpenChange={(o) => !o && handleClose()}>
      <DialogContent size="lg">
        <DialogHeader>
          <DialogTitle>Chọn mã định danh</DialogTitle>
          {product && (
            <p className="mt-1 text-sm text-muted-foreground">
              {product.name} · {formatVND(product.price)}
              {product.stock_qty > 0 && (
                <span className="ml-2 text-xs">· Còn {product.stock_qty} mã</span>
              )}
            </p>
          )}
          <div className="relative mt-3">
            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
            <input
              type="search"
              autoFocus
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Tìm mã định danh hoặc mã lô…"
              className="h-10 w-full rounded-md border border-input bg-background pl-9 pr-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
            />
          </div>
        </DialogHeader>

        <DialogBody className="space-y-2">
          {lots.isLoading && (
            <div className="flex h-32 items-center justify-center text-sm text-muted-foreground">
              <Loader2 className="mr-2 h-4 w-4 animate-spin" /> Đang tải…
            </div>
          )}

          {lots.isError && (
            <div className="flex items-start gap-2 rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive">
              <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
              {(lots.error as { message?: string })?.message ?? 'Không tải được danh sách'}
            </div>
          )}

          {lots.data && (lots.data.lots?.length ?? 0) === 0 && (
            <div className="rounded-md border bg-muted/40 p-4 text-center text-sm text-muted-foreground">
              Sản phẩm này chưa có mã nào trong kho.
            </div>
          )}

          {visible.length === 0 && (lots.data?.lots?.length ?? 0) > 0 && (
            <div className="py-4 text-center text-sm text-muted-foreground">
              Không khớp mã nào với "{search}"
            </div>
          )}

          {visible.length > 0 && (
            <ul className="space-y-1.5">
              {visible.map((lot) => (
                <LotRow
                  key={lot.barcode}
                  lot={lot}
                  selected={selected.has(lot.barcode)}
                  disabled={inCart.has(lot.barcode)}
                  onToggle={() => toggle(lot.barcode)}
                />
              ))}
            </ul>
          )}
        </DialogBody>

        <DialogFooter>
          <div className="mr-auto text-sm">
            <span className="text-muted-foreground">Đã chọn: </span>
            <span className="font-semibold tabular-nums">{totalQty}</span>
            {totalQty > 0 && product && (
              <span className="ml-3 font-semibold text-primary">
                {formatVND(product.price * totalQty)}
              </span>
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
            disabled={totalQty === 0 || lots.isLoading}
            className={cn(
              'rounded-md bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground hover:bg-primary/90',
              'disabled:cursor-not-allowed disabled:opacity-50',
            )}
          >
            Thêm {totalQty > 0 ? `(${totalQty})` : ''}
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function LotRow({
  lot,
  selected,
  disabled,
  onToggle,
}: {
  lot: ProductLot;
  selected: boolean;
  disabled: boolean;
  onToggle: () => void;
}) {
  const days = lot.days_remaining;
  const expClass =
    days === null || days === undefined
      ? 'text-muted-foreground'
      : days < 0
        ? 'text-destructive'
        : days < 30
          ? 'text-orange-600'
          : 'text-emerald-600';
  return (
    <li>
      <button
        type="button"
        onClick={onToggle}
        disabled={disabled}
        className={cn(
          'flex w-full items-center gap-3 rounded-lg border p-3 text-left transition',
          selected && 'border-primary bg-primary/5 ring-1 ring-primary',
          !selected && !disabled && 'hover:border-primary/40 hover:bg-accent/40',
          disabled && 'cursor-not-allowed opacity-50',
        )}
      >
        <span
          className={cn(
            'flex h-5 w-5 shrink-0 items-center justify-center rounded border-2 transition',
            selected
              ? 'border-primary bg-primary text-primary-foreground'
              : 'border-muted-foreground/30 bg-background',
          )}
        >
          {selected && <Check className="h-3 w-3" strokeWidth={3} />}
        </span>
        <div className="flex flex-1 flex-col gap-0.5">
          <div className="flex items-center gap-2 font-mono text-sm font-medium">
            <Hash className="h-3.5 w-3.5 text-muted-foreground" />
            {lot.barcode}
            {disabled && (
              <span className="rounded bg-muted px-1.5 py-0.5 text-[10px] font-sans text-muted-foreground">
                Đã trong giỏ
              </span>
            )}
          </div>
          <div className="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-muted-foreground">
            {lot.lot_code && (
              <span className="font-sans">Lô: <span className="font-medium">{lot.lot_code}</span></span>
            )}
            <span className="inline-flex items-center gap-1 font-sans">
              <Calendar className="h-3 w-3" />
              HSD:{' '}
              {lot.exp_date ? (
                <>
                  <span className={cn('font-medium', expClass)}>{lot.exp_date}</span>
                  {days !== null && days !== undefined && (
                    <span className={cn('ml-1', expClass)}>
                      ({days >= 0 ? `còn ${days}d` : `quá ${Math.abs(days)}d`})
                    </span>
                  )}
                </>
              ) : (
                <span className="font-medium">Không</span>
              )}
            </span>
            <span className="font-sans">
              NSX: <span className="font-medium">{lot.mfg_date || 'Không'}</span>
            </span>
          </div>
        </div>
      </button>
    </li>
  );
}
