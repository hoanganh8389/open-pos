import React, { Suspense, lazy } from 'react';
import { useUIStore } from '../../store/useUIStore';
import { Loader2 } from 'lucide-react';

// Phase 1 - Core Pages
const DashboardPage = lazy(() => import('../../pages/admin/DashboardPage'));
const OrdersPage = lazy(() => import('../../pages/admin/OrdersPage'));
const CustomersPage = lazy(() => import('../../pages/admin/CustomersPage'));
const InventoryPage = lazy(() => import('../../pages/admin/InventoryPage'));

// Phase 2 - Structural Placeholders
const TrainingPage = lazy(() => import('../../pages/admin/TrainingPage'));
const ReturnsPage = lazy(() => import('../../pages/admin/ReturnsPage'));
const InternalTransfersPage = lazy(() => import('../../pages/admin/InternalTransfersPage'));
const TransferRequestsPage = lazy(() => import('../../pages/admin/TransferRequestsPage'));
const StockMaxExistingPage = lazy(() => import('../../pages/admin/StockMaxExistingPage'));
const StockMaxNewPage = lazy(() => import('../../pages/admin/StockMaxNewPage'));
const PoliciesPage = lazy(() => import('../../pages/admin/PoliciesPage'));
const TaxPage = lazy(() => import('../../pages/admin/TaxPage'));
const SettingsPage = lazy(() => import('../../pages/admin/SettingsPage'));

export default function AdminPageModal() {
  const { adminPageModal, closeAdminPageModal } = useUIStore();

  if (!adminPageModal.isOpen) return null;

  const renderContent = () => {
    switch (adminPageModal.activeKey) {
      case 'dashboard': return <DashboardPage />;
      case 'orders': return <OrdersPage />;
      case 'customers': return <CustomersPage />;
      case 'expiring': return <InventoryPage />;
      
      case 'training': return <TrainingPage />;
      case 'return_history': return <ReturnsPage />;
      case 'internal_transfers': return <InternalTransfersPage />;
      case 'transfer_request': return <TransferRequestsPage />;
      case 'stock_max_existing': return <StockMaxExistingPage />;
      case 'stock_max_new': return <StockMaxNewPage />;
      case 'selling_policies': return <PoliciesPage />;
      case 'viettel_tax': return <TaxPage />;
      case 'settings': return <SettingsPage />;
      
      default: return <div className="p-8 text-center text-slate-500">Trang chưa được cấu hình.</div>;
    }
  };

  return (
    <div id="pos-compact-page-modal" className="fixed inset-0 items-center justify-center p-3 pos-compact-page-modal flex z-[1200]">
      <div 
        className="fixed inset-0 bg-slate-900/40 backdrop-blur-sm"
        onClick={closeAdminPageModal}
      ></div>
      <div className="pos-compact-page-modal__dialog relative flex flex-col bg-slate-50 w-full h-full max-w-[1400px] rounded-xl shadow-2xl overflow-hidden">
        
        {/* Header */}
        <div className="flex items-center justify-between px-5 py-3 bg-white border-b border-slate-200 shrink-0">
          <div className="flex items-center gap-3">
            <h2 className="text-lg font-bold text-slate-800 m-0 leading-none">
              {adminPageModal.title}
            </h2>
          </div>
          <button 
            type="button" 
            className="h-8 px-4 text-sm font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors border border-transparent"
            onClick={closeAdminPageModal}
          >
            Đóng
          </button>
        </div>

        {/* Body */}
        <div className="flex-1 overflow-y-auto bg-[#f8fafc]">
          <Suspense fallback={
            <div className="flex flex-col items-center justify-center h-full text-slate-400 gap-3">
              <Loader2 className="w-8 h-8 animate-spin text-blue-500" />
              <span>Đang tải dữ liệu...</span>
            </div>
          }>
            {renderContent()}
          </Suspense>
        </div>

      </div>
    </div>
  );
}
