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
  LogOut,
  X
} from 'lucide-react';

const sidebarGroups = [
  {
    section: 'Bán hàng',
    items: [
      { key: 'pos', label: 'Bán hàng', url: '/', icon: ShoppingBag },
      { key: 'dashboard', label: 'Tổng quan', url: '/dashboard', icon: BarChart2 },
      { key: 'training', label: 'Đào tạo', url: '/training', icon: BookOpen },
      { key: 'orders', label: 'Đơn hàng', url: '/orders', icon: Receipt },
      { key: 'customers', label: 'Khách hàng', url: '/customers', icon: Users },
      { key: 'return_history', label: 'Hoàn hàng', url: '/return-history', icon: RotateCcw },
    ],
  },
  {
    section: 'Kho vận',
    items: [
      { key: 'expiring', label: 'Tồn kho', url: '/expiring', icon: CalendarRange },
      { key: 'internal_transfers', label: 'Phiếu nội bộ', url: '/internal-transfers', icon: ArrowRightLeft },
      { key: 'transfer_request', label: 'Đề nghị điều chuyển', url: '/transfer-request', icon: ArrowRightLeft },
    ],
  },
  {
    section: 'Vận hành',
    items: [
      { key: 'stock_max_existing', label: 'Đăng ký max hàng có sẵn', url: '/stock-max-existing', icon: Layers },
      { key: 'stock_max_new', label: 'Đăng ký max hàng mới', url: '/stock-max-new', icon: PackageOpen },
      { key: 'selling_policies', label: 'Chính sách bán hàng', url: '/selling-policies', icon: Shield },
      { key: 'viettel_tax', label: 'Gửi thuế', url: '/viettel-tax', icon: Send },
      { key: 'settings', label: 'Cài đặt', url: '/settings', icon: Settings },
    ],
  },
];

export default function Sidebar({ isOpen, onClose }) {
  return (
    <>
      <style>{`
        .sidebar-panel {
            width: 264px;
            min-width: 264px;
            background: #ffffff;
            color: #111827;
            border-right: 1px solid #e5e7eb;
            position: relative;
            z-index: 50;
        }

        .sidebar-panel a {
            text-decoration: none;
        }

        .sidebar-logo {
            height: 44px;
        }

        .sidebar-menu-link {
            display: flex;
            align-items: center;
            justify-content: flex-start;
            gap: 12px;
            padding: 10px 12px;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 600;
            color: #111827;
            transition: background-color 0.18s ease, color 0.18s ease, transform 0.18s ease, box-shadow 0.18s ease;
        }

        .sidebar-menu-link:hover {
            background: #f9fafb;
            color: #0f172a;
            transform: translateX(2px);
        }

        .sidebar-menu-link.active {
            background: color-mix(in srgb, var(--pos-accent, #2B5BA8) 10%, white);
            color: #0f172a;
            box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--pos-accent, #2B5BA8) 32%, #dbeafe);
        }

        .sidebar-section-title {
            margin: 0 0 8px;
            font-size: 11px;
            font-weight: 700;
            line-height: 1;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: #6b7280;
        }

        .sidebar-menu-icon {
            width: 18px;
            height: 18px;
            flex: 0 0 18px;
            color: #4b5563;
        }

        .sidebar-menu-link.active .sidebar-menu-icon {
            color: var(--pos-accent, #2B5BA8);
        }

        .sidebar-menu-text {
            flex: 1 1 auto;
            min-width: 0;
        }

        .sidebar-mobile-close {
            display: none;
        }

        @media (max-width: 1024px) {
            .sidebar-panel {
                position: fixed;
                inset: 0 auto 0 0;
                height: 100vh;
                transform: translateX(-100%);
                transition: transform 0.25s ease;
            }

            .sidebar-panel.open {
                transform: translateX(0);
            }

            .sidebar-mobile-close {
                display: inline-flex;
            }
        }
      `}</style>
      <aside className={`sidebar-panel flex h-screen flex-col overflow-hidden shadow-2xl ${isOpen ? 'open lg:translate-x-0' : 'lg:translate-x-0'}`}>
        <div className="flex items-center justify-center border-b border-gray-200 px-5 py-4">
          <NavLink to="/" className="min-w-0 gap-3 flex">
            {/* Using a placeholder for now, ideally pass storeLogo as prop */}
            <div className="sidebar-logo flex items-center justify-center bg-gray-200 rounded-sm text-xs px-2">LOGO</div>
            <div className="min-w-0">
              <div className="truncate text-sm text-center font-semibold text-gray-900">Thế Giới Sữa</div>
              <div className="truncate text-xs text-gray-500">1900 636 605</div>
            </div>
          </NavLink>
          <button
            type="button"
            className="sidebar-mobile-close h-9 w-9 items-center justify-center rounded-xl border border-gray-200 text-gray-500 hover:bg-gray-50 lg:hidden"
            onClick={onClose}
            aria-label="Đóng menu"
          >
            <X size={18} />
          </button>
        </div>

        <div className="flex-1 overflow-y-auto px-4 py-4" style={{ padding: '16px!important' }}>
          {sidebarGroups.map((group) => (
            <div key={group.section} className="mb-5">
              <p className="sidebar-section-title">{group.section}</p>
              <div className="space-y-1">
                {group.items.map((item) => {
                  const IconComponent = item.icon;
                  return (
                    <NavLink
                      key={item.key}
                      to={item.url}
                      className={({ isActive }) => `sidebar-menu-link ${isActive ? 'active' : ''}`}
                    >
                      <IconComponent className="sidebar-menu-icon" />
                      <span className="sidebar-menu-text">{item.label}</span>
                      {/* Active indicator dot can be handled by CSS or conditional rendering if needed */}
                    </NavLink>
                  );
                })}
              </div>
            </div>
          ))}
        </div>

        <div className="border-t border-gray-200 px-4 py-4">
          <a className="sidebar-menu-link cursor-pointer" onClick={() => console.log('Logout')}>
            <LogOut className="sidebar-menu-icon" />
            <span className="sidebar-menu-text">Đăng xuất</span>
          </a>
        </div>
      </aside>
    </>
  );
}
