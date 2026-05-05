import { Bell, User, Search, X } from 'lucide-react';
import { useLocation } from 'react-router-dom';
import { useSaleUiStore } from '@/stores/sale-ui-store';

export function TopBar() {
  const location = useLocation();
  const isSalePage = location.pathname === '/';
  const searchQuery = useSaleUiStore((s) => s.searchQuery);
  const setSearchQuery = useSaleUiStore((s) => s.setSearchQuery);

  return (
    <header className="flex h-14 items-center gap-3 border-b border-border bg-card px-5">
      {isSalePage && (
        <div className="relative w-full max-w-xl">
          <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
          <input
            type="search"
            value={searchQuery}
            onChange={(e) => setSearchQuery(e.target.value)}
            placeholder="Tìm theo tên, SKU, barcode, mã định danh…"
            className="h-9 w-full rounded-md border border-input bg-background pl-9 pr-9 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
          />
          {searchQuery && (
            <button
              type="button"
              onClick={() => setSearchQuery('')}
              className="absolute right-2 top-1/2 -translate-y-1/2 rounded p-1 text-muted-foreground hover:bg-accent"
              aria-label="Xóa"
            >
              <X className="h-4 w-4" />
            </button>
          )}
        </div>
      )}
      <div className="ml-auto flex items-center gap-3">
        <button
          type="button"
          className="rounded-lg p-2 text-muted-foreground hover:bg-muted hover:text-foreground"
          aria-label="Thông báo"
        >
          <Bell className="h-5 w-5" />
        </button>
        <button
          type="button"
          className="flex items-center gap-2 rounded-lg px-2.5 py-1.5 text-sm font-medium hover:bg-muted"
        >
          <div className="flex h-7 w-7 items-center justify-center rounded-full bg-primary/10 text-primary">
            <User className="h-4 w-4" />
          </div>
        </button>
      </div>
    </header>
  );
}
