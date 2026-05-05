import { useEffect, useMemo, useRef, useState } from 'react';
import { useQuery, keepPreviousData } from '@tanstack/react-query';
import { toast } from 'sonner';
import { Products } from '@/api';
import type { ProductLite, ProductFilter } from '@/api/products';
import { Loader2, Package } from 'lucide-react';
import { formatVND } from '@/lib/format';
import { useCartStore } from '@/stores/cart-store';
import { useSaleUiStore } from '@/stores/sale-ui-store';
import { cn } from '@/lib/utils';
import { LotPickerModal } from './LotPickerModal';
import { HsdChildPickerModal } from './HsdChildPickerModal';

const FILTER_TABS: { value: ProductFilter; label: string }[] = [
  { value: 'strategic', label: 'Sản phẩm chiến lược' },
  { value: 'under_24m', label: 'Sản phẩm 0-24 tháng' },
  { value: 'all', label: 'Tất cả sản phẩm' },
  { value: 'best_selling', label: 'Sản phẩm bán chạy' },
];

interface ProductGridProps {
  categoryPath: string;
}

export function ProductGrid({ categoryPath }: ProductGridProps) {
  const rawQuery = useSaleUiStore((s) => s.searchQuery);
  const setRawQuery = useSaleUiStore((s) => s.setSearchQuery);
  const filter = useSaleUiStore((s) => s.filter);
  const setFilter = useSaleUiStore((s) => s.setFilter);
  const query = useDebounced(rawQuery.trim(), 300);
  const isSearching = query.length >= 2;

  const list = useQuery({
    queryKey: isSearching
      ? ['products', 'search', query]
      : ['products', 'cat', categoryPath || 'all', filter],
    queryFn: () =>
      isSearching
        ? Products.searchProducts(query)
        : Products.getProductsByCategory({ categoryPath, filter }),
    placeholderData: keepPreviousData,
    staleTime: 30_000,
  });

  const addProduct = useCartStore((s) => s.addProduct);
  const addLotBarcodeResult = useCartStore((s) => s.addLotBarcodeResult);
  const [pickingLot, setPickingLot] = useState<ProductLite | null>(null);
  const [pickingHsd, setPickingHsd] = useState<ProductLite | null>(null);

  /**
   * Auto-detect mã định danh (lot barcode / HSD-child SKU): when the debounced
   * query is >= 4 chars, try `tgs_pos_search_by_lot_barcode` first. On success,
   * add directly to cart and clear the input. On miss, leave the regular search
   * to populate the grid.
   */
  const lastTriedRef = useRef<string>('');
  useEffect(() => {
    if (!query || query.length < 4) return;
    if (lastTriedRef.current === query) return;
    lastTriedRef.current = query;

    let cancelled = false;
    Products.searchByLotBarcode(query)
      .then((r) => {
        if (cancelled) return;
        const { kind, duplicate } = addLotBarcodeResult(r);
        if (duplicate) {
          toast.warning(`Mã "${query}" đã có trong giỏ`);
        } else {
          const label =
            kind === 'tracking'
              ? `Đã thêm mã định danh: ${r.product_name}`
              : kind === 'hsd-child'
                ? `Đã thêm: ${r.product_name} (HSD ${r.hsd_display || r.hsd || '—'})`
                : `Đã thêm: ${r.product_name}`;
          toast.success(label);
        }
        setRawQuery('');
        lastTriedRef.current = '';
      })
      .catch(() => {
        // Not a lot barcode → fall back to normal product search (already running).
      });
  }, [query, addLotBarcodeResult]);

  // Sort: in-stock first, out-of-stock after; preserve original order within each group
  const sortedList = useMemo(() => {
    if (!list.data) return undefined;
    const inStock: ProductLite[] = [];
    const outOfStock: ProductLite[] = [];
    for (const p of list.data) {
      if (p.stock_qty > 0) inStock.push(p);
      else outOfStock.push(p);
    }
    return [...inStock, ...outOfStock];
  }, [list.data]);

  function handleClick(p: ProductLite) {
    if (p.is_tracking) {
      setPickingLot(p);
    } else if (p.has_children_hsd) {
      setPickingHsd(p);
    } else {
      addProduct(p);
    }
  }

  return (
    <div className="flex h-full flex-col">
      <div className="flex items-center gap-2 border-b bg-card px-4 py-2.5">
        {!isSearching ? (
          <div className="flex flex-1 flex-wrap items-center gap-2">
            {FILTER_TABS.map((t) => {
              const active = filter === t.value;
              return (
                <button
                  key={t.value}
                  type="button"
                  onClick={() => setFilter(t.value)}
                  className={cn(
                    'rounded-md border px-3 py-1.5 text-sm font-medium transition',
                    active
                      ? 'border-primary bg-primary text-primary-foreground shadow-sm'
                      : 'border-input bg-background text-foreground hover:bg-accent',
                  )}
                >
                  {t.label}
                </button>
              );
            })}
          </div>
        ) : (
          <div className="flex-1 text-sm text-muted-foreground">
            Kết quả cho: <span className="font-medium text-foreground">“{query}”</span>
          </div>
        )}
        <span className="text-xs text-muted-foreground">
          {list.data ? `${list.data.length} sản phẩm` : ''}
        </span>
      </div>

      <div className="flex-1 overflow-y-auto p-3">
        {list.isLoading && (
          <div className="flex h-40 items-center justify-center text-sm text-muted-foreground">
            <Loader2 className="mr-2 h-4 w-4 animate-spin" /> Đang tải…
          </div>
        )}
        {list.isError && (
          <div className="rounded border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive">
            {(list.error as { message?: string })?.message ?? 'Lỗi tải sản phẩm'}
          </div>
        )}
        {list.data && list.data.length === 0 && !list.isLoading && (
          <div className="flex h-40 flex-col items-center justify-center gap-2 text-sm text-muted-foreground">
            <Package className="h-8 w-8 opacity-40" />
            {isSearching ? `Không tìm thấy "${query}"` : 'Danh mục trống'}
          </div>
        )}
        {sortedList && sortedList.length > 0 && (
          <div className="grid grid-cols-[repeat(auto-fill,minmax(160px,1fr))] gap-3">
            {sortedList.map((p) => (
              <ProductCard key={p.tgs_product_id} product={p} onAdd={() => handleClick(p)} />
            ))}
          </div>
        )}
      </div>
      <LotPickerModal product={pickingLot} onClose={() => setPickingLot(null)} />
      <HsdChildPickerModal product={pickingHsd} onClose={() => setPickingHsd(null)} />
    </div>
  );
}

function ProductCard({ product, onAdd }: { product: ProductLite; onAdd: () => void }) {
  const out = product.stock_qty <= 0;
  return (
    <button
      type="button"
      onClick={onAdd}
      disabled={out}
      className={cn(
        'group flex flex-col overflow-hidden rounded-lg border bg-card text-left shadow-sm transition',
        'hover:border-primary/40 hover:shadow-md',
        'disabled:cursor-not-allowed disabled:opacity-50',
      )}
    >
      <div className="relative aspect-square w-full bg-muted">
        {product.image ? (
          <img
            src={product.image}
            alt={product.name}
            loading="lazy"
            className="h-full w-full object-cover transition group-hover:scale-105"
          />
        ) : (
          <div className="flex h-full w-full items-center justify-center text-muted-foreground">
            <Package className="h-8 w-8 opacity-40" />
          </div>
        )}
        <span
          className={cn(
            'absolute left-1.5 top-1.5 rounded px-1.5 py-0.5 text-[10px] font-medium',
            product.is_tracking
              ? 'bg-background/90 text-foreground'
              : 'bg-emerald-100/90 text-emerald-700',
          )}
        >
          Tồn: {product.stock_qty}
        </span>
        {out && (
          <span className="absolute right-1.5 top-1.5 rounded bg-destructive px-1.5 py-0.5 text-[10px] font-medium text-destructive-foreground">
            Hết
          </span>
        )}
      </div>
      <div className="flex flex-1 flex-col gap-1 p-2">
        <div className="line-clamp-2 text-xs font-medium leading-snug">{product.name}</div>
        <div className="mt-auto text-sm font-semibold text-primary">{formatVND(product.price)}</div>
      </div>
    </button>
  );
}

function useDebounced<T>(value: T, delay: number): T {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const t = setTimeout(() => setDebounced(value), delay);
    return () => clearTimeout(t);
  }, [value, delay]);
  return debounced;
}
