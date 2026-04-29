import { Bell, User } from 'lucide-react';

export function TopBar() {
  return (
    <header className="flex h-14 items-center justify-end gap-3 border-b border-border bg-card px-5">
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
    </header>
  );
}
