import React, { useState, useEffect } from 'react';
import { useUIStore } from '../../store/useUIStore';
import { useCartStore } from '../../store/useCartStore';

const QUICK_AMOUNTS = [
  50000, 100000, 200000,
  500000, 1000000, 2000000
];

export default function CheckoutModal() {
  const { isCheckoutModalOpen, closeCheckoutModal, openReceiptModal } = useUIStore();
  const { totals, clearCart, cartItems, selectedCustomer } = useCartStore();
  
  const [amountGivenStr, setAmountGivenStr] = useState('');

  // Auto-fill exact amount when modal opens
  useEffect(() => {
    if (isCheckoutModalOpen) {
      setAmountGivenStr(totals.grandTotal.toString());
    }
  }, [isCheckoutModalOpen, totals.grandTotal]);

  if (!isCheckoutModalOpen) return null;

  // Parse current amount string to number safely
  const rawNumber = amountGivenStr.replace(/\D/g, '');
  const amountGiven = rawNumber ? parseInt(rawNumber, 10) : 0;
  
  const change = amountGiven - totals.grandTotal;
  const changeToReturn = change > 0 ? change : 0;

  const handleAmountChange = (e) => {
    const val = e.target.value.replace(/\D/g, '');
    setAmountGivenStr(val);
  };

  const handleQuickAmount = (amount) => {
    setAmountGivenStr(amount.toString());
  };

  const handleExactAmount = () => {
    setAmountGivenStr(totals.grandTotal.toString());
  };

  const formatCurrency = (num) => {
    return num.toLocaleString('vi-VN');
  };

  const handleCheckout = () => {
    if (amountGiven < totals.grandTotal) {
      alert('Số tiền khách đưa chưa đủ!');
      return;
    }
    
    const now = new Date();
    const dateString = `${now.getDate().toString().padStart(2, '0')}/${(now.getMonth() + 1).toString().padStart(2, '0')}/${now.getFullYear()} ${now.getHours().toString().padStart(2, '0')}:${now.getMinutes().toString().padStart(2, '0')}`;
    const orderId = `HD${Math.floor(Math.random() * 100000)}_${Math.random().toString(36).substring(2, 7).toUpperCase()}`;

    const newOrder = {
      id: orderId,
      customerId: selectedCustomer ? selectedCustomer.id : 1,
      date: dateString,
      total: totals.grandTotal,
      staffName: "thegioisua",
      branch: "Trang quản trị POS",
      note: "POS Checkout",
      amountGiven: amountGiven,
      changeToReturn: changeToReturn,
      totalDiscount: totals.discount,
      items: cartItems.map(item => ({
        sku: item.sku,
        name: item.name,
        quantity: item.quantity,
        price: item.retailPrice,
        tax: item.taxRate || 8,
        discount: 0,
        returnedQuantity: 0
      }))
    };

    // Save to mockOrders so it appears in Purchase History!
    if (selectedCustomer && selectedCustomer.id !== 1 && cartItems.length > 0) {
      // Dynamic import to avoid circular dependency issues at the top level
      import('../../data/mockOrders').then(({ mockOrders }) => {
        mockOrders.unshift(newOrder); // Add to beginning of history
      });
    }

    // Simulate successful transaction
    clearCart();
    closeCheckoutModal();
    openReceiptModal(newOrder);
  };

  return (
    <div className="fixed inset-0 z-[1160] flex items-center justify-center p-4">
      {/* Backdrop */}
      <div 
        className="fixed inset-0 bg-slate-900/40 backdrop-blur-sm transition-opacity"
        onClick={closeCheckoutModal}
      />
      
      {/* Modal Dialog */}
      <div className="relative w-full max-w-[480px] bg-white rounded-xl shadow-2xl flex flex-col animate-in fade-in zoom-in-95 duration-200">
        
        {/* Header */}
        <div className="p-6 pb-2">
          <h2 className="text-[22px] font-bold text-slate-800">Khách đưa tiền mặt</h2>
          <p className="text-slate-600 text-[15px] mt-1">
            Tổng cần thanh toán <span className="font-bold text-blue-700">{formatCurrency(totals.grandTotal)}</span>
          </p>
        </div>

        {/* Body */}
        <div className="p-6 pt-4 flex flex-col gap-5">
          
          <div>
            <label className="block text-sm text-slate-500 mb-1.5">Số tiền khách đưa</label>
            <input 
              type="text" 
              className="w-full h-12 px-4 text-right text-lg font-bold text-slate-800 border border-slate-300 rounded-lg focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500"
              value={amountGivenStr ? formatCurrency(amountGiven) : ''}
              onChange={handleAmountChange}
              autoFocus
            />
          </div>

          {/* Quick Amounts Grid */}
          <div className="grid grid-cols-3 gap-3">
            {QUICK_AMOUNTS.map((amt) => (
              <button
                key={amt}
                type="button"
                onClick={() => handleQuickAmount(amt)}
                className="h-12 bg-white border border-slate-200 text-slate-700 text-[15px] font-semibold rounded-lg hover:bg-slate-50 hover:border-slate-300 transition-colors shadow-sm"
              >
                {formatCurrency(amt)}
              </button>
            ))}
          </div>

          <button
            type="button"
            onClick={handleExactAmount}
            className="w-full h-12 border border-blue-200 text-blue-700 bg-blue-50 text-[15px] font-bold rounded-lg hover:bg-blue-100 hover:border-blue-300 transition-colors shadow-sm mt-1"
          >
            Đúng tiền ({formatCurrency(totals.grandTotal)})
          </button>

          {/* Summary Box */}
          <div className="border border-[#10b981] rounded-lg p-5 bg-white mt-1 shadow-sm">
            <div className="flex justify-between items-center mb-3">
              <span className="text-slate-500 text-[15px]">Tổng thanh toán</span>
              <span className="font-bold text-slate-800 text-[16px]">{formatCurrency(totals.grandTotal)}</span>
            </div>
            <div className="flex justify-between items-center mb-3">
              <span className="text-slate-500 text-[15px]">Khách thanh toán</span>
              <span className="font-bold text-blue-700 text-[16px]">{formatCurrency(amountGiven)}</span>
            </div>
            <div className="flex justify-between items-center pt-1 border-t border-slate-100">
              <span className="text-emerald-600 font-bold text-[15px] uppercase mt-2">Tiền trả lại</span>
              <span className="font-bold text-emerald-600 text-[22px] mt-2">{formatCurrency(changeToReturn)}</span>
            </div>
          </div>
        </div>

        {/* Footer */}
        <div className="p-4 border-t border-slate-100 flex justify-between gap-3 bg-slate-50/50 rounded-b-xl">
          <button 
            onClick={closeCheckoutModal}
            className="flex-1 h-12 bg-white border border-slate-300 text-slate-700 text-[16px] font-semibold rounded-lg hover:bg-slate-50 transition-colors shadow-sm"
          >
            Hủy
          </button>
          <button 
            onClick={handleCheckout}
            className="flex-1 h-12 bg-blue-700 text-white text-[16px] font-bold rounded-lg hover:bg-blue-800 transition-colors shadow-md shadow-blue-700/20"
          >
            Xác nhận & Thanh toán
          </button>
        </div>

      </div>
    </div>
  );
}
