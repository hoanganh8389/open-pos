import { useEffect, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Customers } from '@/api';
import type { Customer } from '@/api/customers';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogBody } from '@/components/ui/dialog';
import { Loader2, Phone, Search, User as UserIcon, Star } from 'lucide-react';
import { useCartStore } from '@/stores/cart-store';
import { cn } from '@/lib/utils';

interface CustomerPickerModalProps {
  open: boolean;
  onClose: () => void;
}

export function CustomerPickerModal({ open, onClose }: CustomerPickerModalProps) {
  const setCustomer = useCartStore((s) => s.setCustomer);
  const currentId = useCartStore((s) => s.customer?.id);

  const [raw, setRaw] = useState('');
  const [debounced, setDebounced] = useState('');

  useEffect(() => {
    const t = setTimeout(() => setDebounced(raw.trim()), 250);
    return () => clearTimeout(t);
  }, [raw]);

  const list = useQuery({
    queryKey: ['customers', 'picker', debounced],
    queryFn: () => Customers.searchCustomer(debounced, debounced.length === 0),
    enabled: open,
  });

  function handlePick(c: Customer | null) {
    setCustomer(c);
    setRaw('');
    onClose();
  }

  return (
    <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
      <DialogContent size="lg">
        <DialogHeader>
          <DialogTitle>Chọn khách hàng</DialogTitle>
          <div className="relative mt-3">
            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
            <input
              type="search"
              autoFocus
              value={raw}
              onChange={(e) => setRaw(e.target.value)}
              placeholder="Tìm theo tên hoặc số điện thoại…"
              className="h-10 w-full rounded-md border border-input bg-background pl-9 pr-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
            />
          </div>
        </DialogHeader>

        <DialogBody className="p-0">
          <div className="divide-y">
            <button
              type="button"
              onClick={() => handlePick(null)}
              className={cn(
                'flex w-full items-center gap-3 px-5 py-3 text-left text-sm hover:bg-accent',
                !currentId && 'bg-accent/40',
              )}
            >
              <div className="flex h-9 w-9 items-center justify-center rounded-full bg-muted text-muted-foreground">
                <UserIcon className="h-4 w-4" />
              </div>
              <div>
                <div className="font-medium">Khách lẻ</div>
                <div className="text-xs text-muted-foreground">Không gắn khách hàng</div>
              </div>
            </button>

            {list.isLoading && (
              <div className="flex items-center justify-center py-8 text-sm text-muted-foreground">
                <Loader2 className="mr-2 h-4 w-4 animate-spin" /> Đang tải…
              </div>
            )}
            {list.isError && (
              <div className="px-5 py-4 text-sm text-destructive">
                {(list.error as { message?: string })?.message ?? 'Lỗi tải khách hàng'}
              </div>
            )}
            {list.data?.map((c) => (
              <button
                key={c.id}
                type="button"
                onClick={() => handlePick(c)}
                className={cn(
                  'flex w-full items-center gap-3 px-5 py-3 text-left text-sm hover:bg-accent',
                  currentId === c.id && 'bg-primary/5 ring-1 ring-inset ring-primary/20',
                )}
              >
                <div className="flex h-9 w-9 items-center justify-center rounded-full bg-primary/10 text-primary">
                  <UserIcon className="h-4 w-4" />
                </div>
                <div className="flex-1 min-w-0">
                  <div className="truncate font-medium">{c.name || '(Không tên)'}</div>
                  <div className="flex items-center gap-3 text-xs text-muted-foreground">
                    <span className="inline-flex items-center gap-1">
                      <Phone className="h-3 w-3" />
                      {c.phone || '—'}
                    </span>
                    {c.loyalty_points > 0 && (
                      <span className="inline-flex items-center gap-1 text-amber-600">
                        <Star className="h-3 w-3" />
                        {c.loyalty_points} điểm
                      </span>
                    )}
                    {c.order_count > 0 && <span>· {c.order_count} đơn</span>}
                  </div>
                </div>
              </button>
            ))}
            {list.data && list.data.length === 0 && !list.isLoading && (
              <div className="px-5 py-8 text-center text-sm text-muted-foreground">
                Không tìm thấy khách hàng
              </div>
            )}
          </div>
        </DialogBody>
      </DialogContent>
    </Dialog>
  );
}
