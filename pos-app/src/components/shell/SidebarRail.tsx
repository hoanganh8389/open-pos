import { NavLink } from 'react-router-dom';
import {
  ShoppingCart,
  LayoutDashboard,
  ReceiptText,
  Users,
  CalendarClock,
  Settings,
} from 'lucide-react';
import { cn } from '@/lib/utils';

type NavItem = {
  to: string;
  label: string;
  icon: typeof ShoppingCart;
  end?: boolean;
};

const NAV: readonly NavItem[] = [
  { to: '/', label: 'Bán hàng', icon: ShoppingCart, end: true },
  { to: '/dashboard', label: 'Dashboard', icon: LayoutDashboard },
  { to: '/orders', label: 'Đơn hàng', icon: ReceiptText },
  { to: '/customers', label: 'Khách hàng', icon: Users },
  { to: '/expiring', label: 'Sắp hết hạn', icon: CalendarClock },
  { to: '/settings', label: 'Cài đặt', icon: Settings },
];

export function SidebarRail() {
  return (
    <aside className="flex w-[88px] flex-col items-center gap-2 border-r border-border bg-card py-4">
      <div className="mb-2 flex h-12 w-12 items-center justify-center rounded-xl bg-primary text-primary-foreground font-bold">
        TGS
      </div>
      <nav className="flex flex-col gap-1.5">
        {NAV.map(({ to, label, icon: Icon, end }) => (
          <NavLink
            key={to}
            to={to}
            end={end}
            className={({ isActive }) =>
              cn(
                'flex w-[72px] flex-col items-center gap-1 rounded-lg px-2 py-2.5 text-[11px] font-medium transition-colors',
                isActive
                  ? 'bg-accent text-accent-foreground'
                  : 'text-muted-foreground hover:bg-muted hover:text-foreground',
              )
            }
          >
            <Icon className="h-5 w-5" />
            <span className="leading-tight text-center">{label}</span>
          </NavLink>
        ))}
      </nav>
    </aside>
  );
}
