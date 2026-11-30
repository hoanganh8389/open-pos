import { NavLink } from 'react-router-dom'
import { cn } from '@/lib/utils'

// Menu các màn React. Thứ tự theo menu POS cũ (bán hàng trước, rồi tra cứu, cuối là chốt ca).

const ITEMS = [
  { to: '/', label: 'Bán hàng', end: true },
  { to: '/orders', label: 'Đơn hàng' },
  { to: '/deliveries', label: 'Đơn giao' }, // [2026-11-30 09:55 AM Võ Hoàng] NT-BH-073
  { to: '/returns', label: 'Hoàn hàng' },
  { to: '/customers', label: 'Khách hàng' },
  { to: '/customer-lookup', label: 'Tra cứu khách' },
  { to: '/overview', label: 'Tổng quan' },
  { to: '/payments', label: 'Giao dịch thanh toán' },
  { to: '/einvoice-status', label: 'Kiểm tra gửi thuế' },
  { to: '/qr-config', label: 'Cấu hình QR' },
  { to: '/shift', label: 'Chốt ca' },
]

export function AppNav() {
  return (
    <nav aria-label="Menu POS" className="flex shrink-0 gap-1 overflow-x-auto border-b bg-card px-3 py-1">
      {ITEMS.map((i) => (
        <NavLink
          key={i.to}
          to={i.to}
          end={'end' in i ? i.end : false}
          className={({ isActive }) =>
            cn('rounded-md px-3 py-1 text-sm whitespace-nowrap hover:bg-accent', isActive && 'bg-primary text-primary-foreground hover:bg-primary')
          }
        >
          {i.label}
        </NavLink>
      ))}
    </nav>
  )
}
