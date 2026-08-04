import React from 'react';
import { useUIStore } from '../../store/useUIStore';

export default function ReceiptModal() {
  const { isReceiptModalOpen, closeReceiptModal, receiptData } = useUIStore();

  if (!isReceiptModalOpen || !receiptData) return null;

  const formatCurrency = (num) => {
    return num.toLocaleString('vi-VN');
  };

  const calculateSubtotal = () => {
    return receiptData.items.reduce((acc, item) => acc + (item.price * item.quantity), 0);
  };
  
  const subTotal = calculateSubtotal();
  const totalDiscount = receiptData.totalDiscount || 0;
  const grandTotal = receiptData.total || (subTotal - totalDiscount);
  const amountGiven = receiptData.amountGiven || grandTotal;
  const changeToReturn = receiptData.changeToReturn || 0;
  const totalItems = receiptData.items.reduce((acc, item) => acc + item.quantity, 0);

  return (
    <div className="fixed inset-0 z-[1200] flex items-center justify-center p-4">
      {/* Backdrop */}
      <div 
        className="fixed inset-0 bg-slate-900/40 backdrop-blur-sm transition-opacity"
        onClick={closeReceiptModal}
      />
      
      {/* Modal Dialog */}
      <div className="relative w-full max-w-[420px] bg-white rounded-2xl shadow-2xl flex flex-col max-h-[90vh] animate-in fade-in zoom-in-95 duration-200 overflow-hidden">
        
        {/* Receipt Content (Scrollable) */}
        <div className="flex-1 overflow-y-auto p-6 text-sm text-slate-800">
          
          {/* Header */}
          <div className="text-center mb-6">
            <img src="/images/logo.webp" alt="Logo" className="h-10 mx-auto mb-3" />
            <h2 className="text-lg font-bold mb-1">TRANG QUẢN TRỊ POS</h2>
            <p className="text-slate-600 mb-0.5">1900636605 - www.thegioisua.com</p>
            <p className="text-slate-600">Giờ mở cửa: 7h - 21h30</p>
          </div>

          <div className="border-t-[1.5px] border-dashed border-slate-300 my-4" />

          {/* Items Header */}
          <div className="grid grid-cols-[3fr_1.5fr_1.5fr] gap-2 text-slate-500 mb-2">
            <div>
              <p>Sản phẩm</p>
              <p>Mã hàng</p>
              <p>Số lượng</p>
            </div>
            <div className="text-right">Đơn giá sau thuế</div>
            <div className="text-right">Thành tiền</div>
          </div>

          {/* Items List */}
          <div className="flex flex-col gap-3">
            {receiptData.items.map((item, index) => (
              <div key={index} className="grid grid-cols-[3fr_1.5fr_1.5fr] gap-2 items-start">
                <div>
                  <p className="font-semibold">{item.name}</p>
                  <p className="text-slate-500">{item.sku}</p>
                  <p className="text-slate-600">x{item.quantity}</p>
                </div>
                <div className="text-right">
                  <p>{formatCurrency(item.price)}</p>
                  <p className="text-slate-400 text-[13px]">VAT {item.tax || 8}%</p>
                </div>
                <div className="text-right font-semibold">
                  {formatCurrency(item.price * item.quantity)}
                </div>
              </div>
            ))}
          </div>

          <div className="border-t-[1.5px] border-dashed border-slate-300 my-4" />

          {/* Subtotal */}
          <div className="flex justify-between font-semibold mb-1">
            <span>Số lượng mặt hàng:</span>
            <span>{totalItems}</span>
          </div>
          <div className="flex justify-between font-bold mb-1">
            <span>Tạm tính:</span>
            <span>{formatCurrency(subTotal)}</span>
          </div>

          <div className="border-t-[1.5px] border-dashed border-slate-300 my-4" />

          {/* Discount & Method */}
          <div className="flex justify-between font-bold mb-1">
            <span>Tổng giảm giá:</span>
            <span>{totalDiscount > 0 ? '-' : ''}{formatCurrency(totalDiscount)}</span>
          </div>
          <div className="flex justify-between mb-1 mt-3">
            <span className="font-bold">Phương thức thanh toán:</span>
            <span></span>
          </div>
          <div className="flex justify-between text-slate-600 uppercase">
            <span>Tiền mặt</span>
            <span>{formatCurrency(grandTotal)}</span>
          </div>

          <div className="border-t-[1.5px] border-dashed border-slate-300 my-4" />

          {/* Total & Change */}
          <div className="flex justify-between font-bold text-[15px] mb-2">
            <span>Tổng thanh toán:</span>
            <span>{formatCurrency(grandTotal)}</span>
          </div>
          <div className="flex justify-between mb-1 text-slate-600">
            <span>Khách thanh toán:</span>
            <span>{formatCurrency(amountGiven)}</span>
          </div>
          <div className="flex justify-between mb-1 text-slate-600">
            <span>Tiền trả lại khách:</span>
            <span>{formatCurrency(changeToReturn)}</span>
          </div>
          <div className="flex justify-between text-slate-600">
            <span>Chưa thanh toán:</span>
            <span>0</span>
          </div>

          <div className="border-t-[1.5px] border-dashed border-slate-300 my-4" />

          <div className="text-center font-bold">
            GIÁ TRÊN ĐÃ BAO GỒM THUẾ GTGT
          </div>

          <div className="border-t-[1.5px] border-dashed border-slate-300 my-4" />

          {/* Meta Info */}
          <div className="flex justify-between text-slate-600 mb-1">
            <span><span className="font-bold text-slate-800">Thu ngân:</span> {receiptData.staffName}</span>
            <span></span>
          </div>
          <div className="flex justify-between text-slate-600">
            <span><span className="font-bold text-slate-800">Số HĐ:</span> {receiptData.id}</span>
            <span>{receiptData.date}</span>
          </div>

          <div className="text-center text-slate-500 mt-6 text-[13px] uppercase">
            Vui lòng giữ lại phiếu để có thể đổi, trả hàng trong thời hạn quy định được niêm yết tại quầy dịch vụ khách hàng
          </div>

          <div className="text-center font-bold mt-4 mb-2">
            Cảm ơn Quý Khách!
          </div>
        </div>

        {/* Footer Actions */}
        <div className="p-4 border-t border-slate-100 flex justify-between gap-3 bg-slate-50/80">
          <button 
            className="flex-1 h-12 bg-black text-white text-[15px] font-semibold rounded-lg hover:bg-slate-800 transition-colors"
            onClick={() => window.print()}
          >
            In hóa đơn
          </button>
          <button 
            onClick={closeReceiptModal}
            className="flex-1 h-12 bg-[#f97316] text-white text-[15px] font-semibold rounded-lg hover:bg-[#ea580c] transition-colors"
          >
            Đã in xong
          </button>
          <button 
            onClick={closeReceiptModal}
            className="flex-1 h-12 bg-white border border-slate-300 text-slate-700 text-[15px] font-semibold rounded-lg hover:bg-slate-50 transition-colors"
          >
            Không in được
          </button>
        </div>

      </div>
    </div>
  );
}
