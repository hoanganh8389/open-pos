import React, { useState, useMemo } from 'react';
import { useUIStore } from '../../store/useUIStore';
import { useCartStore } from '../../store/useCartStore';
import { mockOrders } from '../../data/mockOrders';
import { X } from 'lucide-react';
import { useToast } from '../Toast';

export default function ReturnExchangeModal() {
  const toast = useToast();
  const { isReturnExchangeModalOpen, closeReturnExchangeModal } = useUIStore();
  const { cartItems, totals, selectedCustomer } = useCartStore();

  const [isInvoiceSelectionOpen, setIsInvoiceSelectionOpen] = useState(false);
  const [selectedOrder, setSelectedOrder] = useState(null);
  const [returnQuantities, setReturnQuantities] = useState({});
  const [returnReason, setReturnReason] = useState('');

  const formatCurrency = (num) => num.toLocaleString('vi-VN');

  const customerOrders = useMemo(() => {
    if (!selectedCustomer || selectedCustomer.id === 1) return [];
    return mockOrders.filter(o => o.customerId === selectedCustomer.id);
  }, [selectedCustomer]);

  const handleSelectOrder = (order) => {
    setSelectedOrder(order);
    setIsInvoiceSelectionOpen(false);
    setReturnQuantities({});
  };

  const updateReturnQuantity = (sku, qty, maxQty) => {
    const validQty = Math.max(0, Math.min(qty, maxQty));
    setReturnQuantities(prev => ({
      ...prev,
      [sku]: validQty
    }));
  };

  const totalReturnAmount = useMemo(() => {
    if (!selectedOrder) return 0;
    return selectedOrder.items.reduce((sum, item) => {
      const qty = returnQuantities[item.sku] || 0;
      return sum + (qty * item.price);
    }, 0);
  }, [selectedOrder, returnQuantities]);

  const totalExchangeAmount = totals.grandTotal;
  const difference = totalExchangeAmount - totalReturnAmount;

  if (!isReturnExchangeModalOpen) return null;

  return (
    <div className="fixed inset-0 z-1160 flex items-center justify-center p-4">
      {/* Backdrop */}
      <div 
        className="fixed inset-0 bg-slate-900/40 backdrop-blur-xs transition-opacity"
        onClick={closeReturnExchangeModal}
      />
      
      {/* Modal Dialog */}
      <div className="relative w-full max-w-[1200px] h-[90vh] bg-white rounded-xl shadow-2xl flex flex-col animate-in fade-in zoom-in-95 duration-200 overflow-hidden">
        
        {/* Header */}
        <div className="flex justify-between items-start p-5 border-b border-slate-100">
          <div>
            <h2 className="text-xl font-bold text-slate-800">Hoàn hàng / đổi hàng</h2>
            <p className="text-sm text-slate-500 mt-1">Đơn hoàn tạo phiếu hoàn riêng, hàng đổi tạo thành đơn bán mới.</p>
          </div>
          <button onClick={closeReturnExchangeModal} className="text-slate-400 hover:text-red-500 hover:bg-red-50 p-2 rounded-lg transition-colors">
            <X size={20} />
          </button>
        </div>

        {/* Body */}
        <div className="flex-1 flex overflow-hidden">
          
          {/* Left Column: Tables */}
          <div className="flex-1 overflow-y-auto p-5 flex flex-col gap-6">
            
            {/* Section 1: Original Invoice & Returns */}
            <div className="border border-slate-200 rounded-lg overflow-hidden flex flex-col">
              <div className="p-4 border-b border-slate-200 bg-slate-50 flex justify-between items-center">
                <div>
                  <h3 className="font-semibold text-slate-700">1. Chọn đơn gốc và hàng hoàn</h3>
                  <p className="text-[13px] text-slate-500">Chỉ đơn còn trong hạn 3 ngày làm việc mới được chọn hoàn.</p>
                </div>
                <button 
                  onClick={() => setIsInvoiceSelectionOpen(true)}
                  className="bg-[#f59e0b] hover:bg-[#d97706] text-white px-4 py-2 text-sm font-medium rounded-sm shadow-xs transition-colors"
                >
                  Chọn đơn
                </button>
              </div>
              
              <div className="overflow-x-auto min-h-[150px]">
                <table className="w-full text-sm text-left">
                  <thead className="bg-[#eff6ff] text-slate-700 text-[13px] border-b border-slate-200">
                    <tr>
                      <th className="px-4 py-2 font-medium">Sản phẩm</th>
                      <th className="px-4 py-2 font-medium">SKU</th>
                      <th className="px-4 py-2 font-medium text-center">Đã bán</th>
                      <th className="px-4 py-2 font-medium text-center">Còn hoàn</th>
                      <th className="px-4 py-2 font-medium text-center">SL hoàn</th>
                      <th className="px-4 py-2 font-medium text-right">Đơn giá</th>
                      <th className="px-4 py-2 font-medium text-right">Tiền hoàn</th>
                    </tr>
                  </thead>
                  <tbody>
                    {!selectedOrder ? (
                      <tr>
                        <td colSpan="7" className="text-center py-8 text-slate-400">Chưa chọn đơn bán để hoàn</td>
                      </tr>
                    ) : (
                      selectedOrder.items.map(item => {
                        const maxReturn = item.quantity - item.returnedQuantity;
                        const returnQty = returnQuantities[item.sku] || 0;
                        return (
                          <tr key={item.sku} className="border-b border-slate-100 last:border-0 hover:bg-slate-50">
                            <td className="px-4 py-2">{item.name}</td>
                            <td className="px-4 py-2">{item.sku}</td>
                            <td className="px-4 py-2 text-center">{item.quantity}</td>
                            <td className="px-4 py-2 text-center">{maxReturn}</td>
                            <td className="px-4 py-2 text-center">
                              <input 
                                type="number" 
                                min="0" 
                                max={maxReturn}
                                value={returnQty}
                                onChange={(e) => updateReturnQuantity(item.sku, parseInt(e.target.value) || 0, maxReturn)}
                                className="w-16 border border-slate-300 rounded-sm px-2 py-1 text-center text-sm focus:outline-hidden focus:border-blue-500"
                              />
                            </td>
                            <td className="px-4 py-2 text-right">{formatCurrency(item.price)}</td>
                            <td className="px-4 py-2 text-right font-semibold text-slate-700">{formatCurrency(returnQty * item.price)}</td>
                          </tr>
                        );
                      })
                    )}
                  </tbody>
                  {selectedOrder && (
                    <tfoot className="bg-[#fef9c3] border-t border-[#fde047]">
                      <tr>
                        <td colSpan="4" className="px-4 py-2 font-bold text-slate-700">Tổng hoàn</td>
                        <td className="px-4 py-2 text-center font-bold text-slate-700">
                          {selectedOrder.items.reduce((s, i) => s + (returnQuantities[i.sku] || 0), 0)}
                        </td>
                        <td></td>
                        <td className="px-4 py-2 text-right font-bold text-slate-700">{formatCurrency(totalReturnAmount)}</td>
                      </tr>
                    </tfoot>
                  )}
                </table>
              </div>
            </div>

            {/* Section 2: Exchange Items */}
            <div className="border border-slate-200 rounded-lg overflow-hidden flex flex-col">
              <div className="p-4 border-b border-slate-200 bg-slate-50 flex justify-between items-center">
                <div>
                  <h3 className="font-semibold text-slate-700">2. Hàng đổi mới</h3>
                  <p className="text-[13px] text-slate-500">Bảng dưới dùng chính giỏ hàng hiện tại của tab POS đang mở.<br/>Muốn thêm hàng đổi, hãy đóng modal để chọn thêm sản phẩm vào giỏ hiện tại rồi mở lại</p>
                </div>
                <div className="text-sm text-slate-500 font-medium">
                  {cartItems.length} dòng trong giỏ
                </div>
              </div>
              
              <div className="overflow-x-auto min-h-[150px]">
                <table className="w-full text-sm text-left">
                  <thead className="bg-[#eff6ff] text-slate-700 text-[13px] border-b border-slate-200">
                    <tr>
                      <th className="px-4 py-2 font-medium">Sản phẩm</th>
                      <th className="px-4 py-2 font-medium">SKU</th>
                      <th className="px-4 py-2 font-medium text-center">SL</th>
                      <th className="px-4 py-2 font-medium text-right">Đơn giá</th>
                      <th className="px-4 py-2 font-medium text-right">Thành tiền</th>
                    </tr>
                  </thead>
                  <tbody>
                    {cartItems.length === 0 ? (
                      <tr>
                        <td colSpan="5" className="text-center py-8 text-slate-400">Giỏ hàng trống</td>
                      </tr>
                    ) : (
                      cartItems.map(item => (
                        <tr key={item.sku} className="border-b border-slate-100 last:border-0 hover:bg-slate-50">
                          <td className="px-4 py-2">{item.name}</td>
                          <td className="px-4 py-2">{item.sku}</td>
                          <td className="px-4 py-2 text-center">{item.quantity}</td>
                          <td className="px-4 py-2 text-right">{formatCurrency(item.retailPrice)}</td>
                          <td className="px-4 py-2 text-right font-semibold text-slate-700">{formatCurrency(item.quantity * item.retailPrice)}</td>
                        </tr>
                      ))
                    )}
                  </tbody>
                  {cartItems.length > 0 && (
                    <tfoot className="bg-[#fef9c3] border-t border-[#fde047]">
                      <tr>
                        <td colSpan="2" className="px-4 py-2 font-bold text-slate-700 text-center">Tổng đổi</td>
                        <td className="px-4 py-2 text-center font-bold text-slate-700">
                          {cartItems.reduce((s, i) => s + i.quantity, 0)}
                        </td>
                        <td></td>
                        <td className="px-4 py-2 text-right font-bold text-slate-700">{formatCurrency(totalExchangeAmount)}</td>
                      </tr>
                    </tfoot>
                  )}
                </table>
              </div>
            </div>

          </div>

          {/* Right Column: Summary Box */}
          <div className="w-[340px] bg-slate-50 border-l border-slate-200 p-5 flex flex-col gap-4">
            
            <div className="bg-white border border-slate-200 rounded-lg shadow-xs overflow-hidden">
              <div className="p-4 border-b border-slate-100">
                <h3 className="font-semibold text-slate-800 mb-3">Tổng hợp chênh lệch</h3>
                
                <div className="flex justify-between items-center mb-4">
                  <span className="text-slate-500 font-medium text-sm">TỔNG TIỀN HOÀN</span>
                  <span className="text-lg font-bold text-slate-800">{formatCurrency(totalReturnAmount)}đ</span>
                </div>
                
                <div className="flex justify-between items-center bg-[#eff6ff] p-2.5 rounded-md">
                  <span className="text-[#1e3a8a] font-medium text-sm">TỔNG TIỀN ĐỔI</span>
                  <span className="text-[#1d4ed8] font-bold text-lg">{formatCurrency(totalExchangeAmount)}đ</span>
                </div>
              </div>
              
              <div className="p-4 bg-slate-50 border-t border-slate-100">
                <span className="text-slate-500 text-[11px] uppercase font-bold tracking-wider mb-1 block">Chênh lệch</span>
                <div className="text-[17px] font-semibold flex flex-col text-slate-800">
                  {difference > 0 ? (
                    <span className="text-rose-600">Khách cần trả thêm <span className="text-xl font-bold ml-1">{formatCurrency(difference)}đ</span></span>
                  ) : difference < 0 ? (
                    <span className="text-emerald-600">Cửa hàng hoàn lại <span className="text-xl font-bold ml-1">{formatCurrency(Math.abs(difference))}đ</span></span>
                  ) : (
                    <span className="text-slate-600">Chênh lệch: <span className="text-xl font-bold ml-1">0đ</span></span>
                  )}
                </div>
              </div>
            </div>

            <div className="bg-white border border-slate-200 rounded-lg p-4 shadow-xs flex-1">
              <label className="block text-[13px] font-medium text-slate-700 mb-2">Lý do hoàn</label>
              <textarea 
                className="w-full h-[120px] border border-slate-300 rounded-md p-3 text-sm focus:outline-hidden focus:border-blue-500 resize-none"
                placeholder="Ví dụ: khách đổi size / đổi hương vị / hàng không phù hợp"
                value={returnReason}
                onChange={(e) => setReturnReason(e.target.value)}
              />
            </div>

            <div className="flex gap-3 pt-2">
              <button 
                onClick={closeReturnExchangeModal}
                className="flex-1 bg-white border border-slate-300 text-slate-700 font-medium py-3 rounded-sm hover:bg-slate-50 transition-colors"
              >
                Đóng
              </button>
              <button 
                onClick={() => {
                  if (!selectedOrder) {
                    toast('Vui lòng chọn hóa đơn gốc trước khi tạo phiếu!', 'error');
                    return;
                  }
                  toast('Đã tạo phiếu hoàn / đổi thành công!', 'success');
                  closeReturnExchangeModal();
                }}
                className="flex-2 bg-[#1d4ed8] hover:bg-[#1e40af] text-white font-bold py-3 rounded-sm shadow-xs transition-colors"
              >
                Tạo phiếu hoàn / đổi
              </button>
            </div>

          </div>
        </div>
      </div>

      {/* Nested Invoice Selection Modal */}
      {isInvoiceSelectionOpen && (
        <div className="fixed inset-0 z-1170 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
          <div className="w-full max-w-[900px] bg-white rounded-lg shadow-2xl flex flex-col">
            <div className="flex justify-between items-center p-4 border-b border-slate-100">
              <div>
                <h3 className="font-bold text-lg text-slate-800">Chọn đơn bán của khách</h3>
                <p className="text-sm text-slate-500">Chỉ đơn còn trong hạn mới được bấm chọn.</p>
              </div>
              <button onClick={() => setIsInvoiceSelectionOpen(false)} className="text-slate-400 hover:text-red-500 p-2">
                <X size={20} />
              </button>
            </div>
            
            <div className="p-4 bg-slate-50 min-h-[300px]">
              {customerOrders.length === 0 ? (
                <div className="text-center text-slate-400 py-20 bg-white border border-slate-200 rounded-lg">
                  Khách này chưa có đơn POS phù hợp.
                </div>
              ) : (
                <table className="w-full bg-white border border-slate-200 rounded-lg text-sm">
                  <thead className="bg-[#eff6ff] text-slate-600 border-b border-slate-200">
                    <tr>
                      <th className="py-3 px-4 text-left font-medium">Mã đơn</th>
                      <th className="py-3 px-4 text-left font-medium">Ngày bán</th>
                      <th className="py-3 px-4 text-right font-medium">Tổng đơn</th>
                      <th className="py-3 px-4 text-center font-medium">Chọn</th>
                    </tr>
                  </thead>
                  <tbody>
                    {customerOrders.map(order => (
                      <tr key={order.id} className="border-b border-slate-100 last:border-0 hover:bg-slate-50">
                        <td className="py-3 px-4 font-semibold text-blue-600">{order.id}</td>
                        <td className="py-3 px-4">{order.date}</td>
                        <td className="py-3 px-4 text-right font-semibold">{formatCurrency(order.total)}đ</td>
                        <td className="py-3 px-4 text-center">
                          <button 
                            onClick={() => handleSelectOrder(order)}
                            className="bg-white border border-blue-600 text-blue-600 hover:bg-blue-50 px-4 py-1.5 rounded-md text-xs font-bold uppercase transition-colors"
                          >
                            Chọn
                          </button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
