import React from 'react';
import { useUIStore } from '../store/useUIStore';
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
  { key: 'dashboard', label: 'Tổng quan', icon: BarChart2 },
  { key: 'training', label: 'Đào tạo', icon: BookOpen },
  { key: 'orders', label: 'Đơn hàng', icon: Receipt },
  { key: 'customers', label: 'Khách hàng', icon: Users },
  { key: 'return_history', label: 'Hoàn hàng', icon: RotateCcw },
  { key: 'expiring', label: 'Tồn kho', icon: CalendarRange },
  { key: 'internal_transfers', label: 'Phiếu nội bộ', icon: ArrowRightLeft },
  { key: 'transfer_request', label: 'Đề nghị điều chuyển', icon: ArrowRightLeft },
  { key: 'stock_max_existing', label: 'Đăng ký max hàng có sẵn', icon: Layers },
  { key: 'stock_max_new', label: 'Đăng ký max hàng mới', icon: PackageOpen },
  { key: 'selling_policies', label: 'Chính sách bán hàng', icon: Shield },
  { key: 'viettel_tax', label: 'Gửi thuế', icon: Send },
  { key: 'settings', label: 'Cài đặt', icon: Settings },
];

export default function TopMenu() {
  const { adminPageModal, openAdminPageModal } = useUIStore();

  return (
    <div className="pos-compact-menu">
      {compactMenuOptions.map((item) => {
        const IconComponent = item.icon;
        const isActive = adminPageModal.activeKey === item.key;
        return (
          <button
            key={item.key}
            type="button"
            onClick={() => openAdminPageModal(item.key, item.label)}
            className={`pos-compact-menu__btn ${isActive ? 'is-active' : ''}`}
          >
            <IconComponent className="pos-compact-menu__icon" />
            <span>{item.label}</span>
          </button>
        );
      })}
      
      <button type="button" className="pos-compact-menu__btn pos-compact-menu__btn--muted" onClick={() => console.log('Logout')}>
        <LogOut className="pos-compact-menu__icon" />
        <span>Đăng xuất</span>
      </button>
    </div>
  );
}
