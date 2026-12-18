import { NavLink } from 'react-router-dom'
import { useFeatures } from '@/application/useBootstrap'
import { cn } from '@/lib/utils'

// Menu các màn React. Thứ tự theo menu POS cũ (bán hàng trước, rồi tra cứu, cuối là chốt ca).

const ITEMS = [
  { to: '/', label: 'Bán hàng', end: true },
  { to: '/orders', label: 'Đơn hàng' },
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
  // [2026-12-11 Võ Hoàng] NGHIEM-THU — NT-BH-118: kế toán phát hành hoá đơn (công tắc BH17) → bỏ mục "Kiểm tra gửi thuế" (đóng góp)
  const { invoiceHold } = useFeatures()
  const items = invoiceHold ? ITEMS.filter((i) => i.to !== '/einvoice-status') : ITEMS
  return (
    <nav aria-label="Menu POS" className="flex shrink-0 gap-1 overflow-x-auto border-b bg-card px-3 py-1">
      {items.map((i) => (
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
