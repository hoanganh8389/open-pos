import React, { useState, useMemo } from 'react';
import { useUIStore } from '../../store/useUIStore';
import { useCartStore } from '../../store/useCartStore';
import { mockOrders } from '../../data/mockOrders';
import { X } from 'lucide-react';

export default function PurchaseHistoryModal() {
  const { isHistoryModalOpen, closeHistoryModal } = useUIStore();
  const { selectedCustomer } = useCartStore();
  
  const [selectedOrder, setSelectedOrder] = useState(null);

  const formatCurrency = (num) => num.toLocaleString('vi-VN');

  // Filter orders for the current customer
  const customerOrders = useMemo(() => {
    if (!selectedCustomer || selectedCustomer.id === 1) return [];
    return mockOrders.filter(o => o.customerId === selectedCustomer.id);
  }, [selectedCustomer]);

  // Calculate totals for the summary row
  const totalAmount = useMemo(() => {
    return customerOrders.reduce((sum, order) => sum + order.total, 0);
  }, [customerOrders]);

  if (!isHistoryModalOpen) return null;

  const handleClose = () => {
    setSelectedOrder(null);
    closeHistoryModal();
  };

  return (
    <div className="fixed inset-0 z-[1160] flex items-center justify-center p-4">
      {/* Backdrop */}
      <div 
        className="fixed inset-0 bg-slate-900/40 backdrop-blur-sm transition-opacity"
        onClick={handleClose}
      />
      
      {/* Modal Dialog */}
      <div className="relative w-full max-w-[1200px] h-[90vh] bg-white rounded-xl shadow-2xl flex flex-col animate-in fade-in zoom-in-95 duration-200 overflow-hidden">
        
        {/* Header */}
        <div className="flex justify-between items-start p-5 border-b border-slate-100">
          <div>
            <h2 className="text-[20px] font-bold text-slate-800">Lịch sử khách mua</h2>
            <p className="text-sm text-slate-500 mt-1">Bấm 1 lần vào một phiếu ở bảng trên để nạp chi tiết sản phẩm và quà tặng xuống bảng dưới.</p>
          </div>
          <button onClick={handleClose} className="text-slate-400 hover:text-red-500 p-2 rounded-lg transition-colors">
            <X size={20} />
          </button>
        </div>

        {/* Body Container */}
        <div className="flex-1 flex flex-col p-5 gap-6 bg-slate-50 overflow-y-auto">
          
          {/* Top Section: Orders List */}
          <div className="bg-white border border-slate-200 rounded-lg overflow-hidden shadow-sm flex flex-col min-h-[250px]">
            <div className="px-4 py-2 bg-white text-[13px] font-semibold text-slate-700 border-b border-slate-200">
              Số lần mua hàng
            </div>
            
            <div className="overflow-x-auto">
              <table className="w-full text-sm text-left">
                <thead className="bg-[#eff6ff] text-slate-700 text-[13px] border-b border-slate-200">
                  <tr>
                    <th className="px-4 py-3 font-medium w-16 text-center">STT</th>
                    <th className="px-4 py-3 font-medium">Số phiếu</th>
                    <th className="px-4 py-3 font-medium">Ngày hóa đơn</th>
                    <th className="px-4 py-3 font-medium">Mã KH</th>
                    <th className="px-4 py-3 font-medium">Khách hàng</th>
                    <th className="px-4 py-3 font-medium">Nhân viên</th>
                    <th className="px-4 py-3 font-medium">Diễn giải</th>
                    <th className="px-4 py-3 font-medium text-right">Tổng tiền</th>
                    <th className="px-4 py-3 font-medium">Chi nhánh</th>
                  </tr>
                </thead>
                <tbody>
                  {customerOrders.length === 0 ? (
                    <tr>
                      <td colSpan="9" className="text-center py-10 text-slate-400">Khách hàng chưa có lịch sử mua hàng.</td>
                    </tr>
                  ) : (
                    customerOrders.map((order, index) => {
                      const isSelected = selectedOrder && selectedOrder.id === order.id;
                      return (
                        <tr 
                          key={order.id} 
                          onClick={() => setSelectedOrder(order)}
                          className={`cursor-pointer border-b border-slate-100 last:border-0 transition-colors
                            ${isSelected ? 'bg-blue-50' : 'hover:bg-slate-50'}`}
                        >
                          <td className="px-4 py-2.5 text-center text-slate-500">{index + 1}</td>
                          <td className="px-4 py-2.5 font-semibold text-blue-600">{order.id}</td>
                          <td className="px-4 py-2.5 text-slate-600">{order.date}</td>
                          <td className="px-4 py-2.5 text-slate-600">KH_{order.customerId.toString().padStart(4, '0')}</td>
                          <td className="px-4 py-2.5 text-slate-700 font-medium">{selectedCustomer.name}</td>
                          <td className="px-4 py-2.5 text-slate-600">{order.staffName || '---'}</td>
                          <td className="px-4 py-2.5 text-slate-500">{order.note || ''}</td>
                          <td className="px-4 py-2.5 text-right font-semibold text-slate-800">{formatCurrency(order.total)}</td>
                          <td className="px-4 py-2.5 text-slate-600">{order.branch || '---'}</td>
                        </tr>
                      );
                    })
                  )}
                </tbody>
                {customerOrders.length > 0 && (
                  <tfoot className="bg-[#fef9c3] border-t border-[#fde047]">
                    <tr>
                      <td colSpan="7" className="px-4 py-2.5 text-center font-bold text-slate-700">Tổng hợp</td>
                      <td className="px-4 py-2.5 text-right font-bold text-slate-800">{formatCurrency(totalAmount)}</td>
                      <td className="px-4 py-2.5 font-bold text-slate-700">{customerOrders.length} phiếu</td>
                    </tr>
                  </tfoot>
                )}
              </table>
            </div>
          </div>

          {/* Bottom Section: Order Details */}
          <div className="bg-white border border-slate-200 rounded-lg overflow-hidden shadow-sm flex flex-col flex-1 min-h-[250px]">
            <div className="flex justify-between items-center px-4 py-2 bg-white border-b border-slate-200">
              <span className="text-[13px] font-semibold text-slate-700">Chi tiết từng lần mua hàng</span>
              <span className="text-[13px] text-slate-500">{!selectedOrder ? 'Chưa chọn phiếu' : selectedOrder.id}</span>
            </div>
            
            <div className="flex-1 flex flex-col">
              {!selectedOrder ? (
                <div className="flex-1 flex items-center justify-center text-slate-400 text-sm py-10">
                  Bấm 1 lần vào một phiếu ở bảng trên để xem chi tiết
                </div>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full text-sm text-left">
                    <thead className="bg-slate-50 text-slate-600 border-b border-slate-200">
                      <tr>
                        <th className="px-4 py-3 font-medium w-16 text-center">STT</th>
                        <th className="px-4 py-3 font-medium">Sản phẩm</th>
                        <th className="px-4 py-3 font-medium">SKU</th>
                        <th className="px-4 py-3 font-medium text-center">SL</th>
                        <th className="px-4 py-3 font-medium text-right">Đơn giá</th>
                        <th className="px-4 py-3 font-medium text-right">Thành tiền</th>
                      </tr>
                    </thead>
                    <tbody>
                      {selectedOrder.items.map((item, index) => (
                        <tr key={item.sku} className="border-b border-slate-100 last:border-0 hover:bg-slate-50">
                          <td className="px-4 py-3 text-center text-slate-500">{index + 1}</td>
                          <td className="px-4 py-3 font-medium text-slate-800">{item.name}</td>
                          <td className="px-4 py-3 text-slate-500">{item.sku}</td>
                          <td className="px-4 py-3 text-center font-medium">{item.quantity}</td>
                          <td className="px-4 py-3 text-right">{formatCurrency(item.price)}</td>
                          <td className="px-4 py-3 text-right font-semibold text-slate-800">{formatCurrency(item.quantity * item.price)}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </div>
          </div>
          
        </div>
      </div>
    </div>
  );
}
