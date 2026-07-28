import React from 'react';
import { NavLink } from 'react-router-dom';
import { 
  ShoppingBag, 
  BarChart2, 
  BookOpen, 
  Receipt, 
  Users, 
  RotateCcw, 
  CalendarRange, 
  ArrowRightLeft, 
  Layers, 
  PackageOpen, 
  Shield, 
  Send, 
  Settings, 
  LogOut
} from 'lucide-react';

const compactMenuOptions = [
  { key: 'dashboard', label: 'Tổng quan', url: '/dashboard', icon: BarChart2 },
  { key: 'training', label: 'Đào tạo', url: '/training', icon: BookOpen },
  { key: 'orders', label: 'Đơn hàng', url: '/orders', icon: Receipt },
  { key: 'customers', label: 'Khách hàng', url: '/customers', icon: Users },
  { key: 'return_history', label: 'Hoàn hàng', url: '/return-history', icon: RotateCcw },
  { key: 'expiring', label: 'Tồn kho', url: '/expiring', icon: CalendarRange },
  { key: 'internal_transfers', label: 'Phiếu nội bộ', url: '/internal-transfers', icon: ArrowRightLeft },
  { key: 'transfer_request', label: 'Đề nghị điều chuyển', url: '/transfer-request', icon: ArrowRightLeft },
  { key: 'stock_max_existing', label: 'Đăng ký max hàng có sẵn', url: '/stock-max-existing', icon: Layers },
  { key: 'stock_max_new', label: 'Đăng ký max hàng mới', url: '/stock-max-new', icon: PackageOpen },
  { key: 'selling_policies', label: 'Chính sách bán hàng', url: '/selling-policies', icon: Shield },
  { key: 'viettel_tax', label: 'Gửi thuế', url: '/viettel-tax', icon: Send },
  { key: 'settings', label: 'Cài đặt', url: '/settings', icon: Settings },
];

export default function TopMenu() {
  return (
    <div className="pos-compact-menu">
      {compactMenuOptions.map((item) => {
        const IconComponent = item.icon;
        return (
          <NavLink
            key={item.key}
            to={item.url}
            className={({ isActive }) => `pos-compact-menu__btn ${isActive ? 'is-active' : ''}`}
          >
            <IconComponent className="pos-compact-menu__icon" />
            <span>{item.label}</span>
          </NavLink>
        );
      })}
      
      <button className="pos-compact-menu__btn pos-compact-menu__btn--muted" onClick={() => console.log('Logout')}>
        <LogOut className="pos-compact-menu__icon" />
        <span>Đăng xuất</span>
      </button>
    </div>
  );
}
