import React, { useMemo } from 'react';
import { useUIStore } from '../../store/useUIStore';
import { useCartStore } from '../../store/useCartStore';
import { evaluatePromotions } from '../../utils/promotions';

const PromotionModal = () => {
  const { isPromotionModalOpen, closePromotionModal } = useUIStore();
  const { cartItems, appliedPromotions, togglePromotion } = useCartStore();

  const eligiblePromotions = useMemo(() => {
    return evaluatePromotions(cartItems);
  }, [cartItems]);

  if (!isPromotionModalOpen) return null;

  return (
    <div className="fixed inset-0 z-1160 flex items-center justify-center p-4">
      {/* Backdrop */}
      <div 
        className="fixed inset-0 bg-slate-900/40 backdrop-blur-xs transition-opacity"
        onClick={closePromotionModal}
      />
      
      {/* Modal Dialog */}
      <div className="relative w-full max-w-[1000px] bg-white rounded-xl shadow-2xl flex flex-col max-h-[90vh] animate-in fade-in zoom-in-95 duration-200">
        
        {/* Header */}
        <div className="flex items-start justify-between p-5 border-b border-slate-100">
          <div>
            <h2 className="text-xl font-semibold text-slate-800">Khuyến mãi</h2>
            <p className="text-sm text-slate-500 mt-1">Chọn quà tặng / giá khuyến mãi trước khi thanh toán</p>
          </div>
          <button 
            onClick={closePromotionModal}
            className="text-slate-400 hover:text-red-500 hover:bg-red-50 rounded-lg p-2 transition-colors"
          >
            <svg xmlns="http://www.w3.org/2000/svg" className="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
              <path fillRule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clipRule="evenodd" />
            </svg>
          </button>
        </div>

        {/* Stats / Tabs */}
        <div className="px-5 py-3 flex gap-2 border-b border-slate-100 bg-slate-50/50">
          <div className="px-3 py-1 bg-white border border-slate-200 rounded-full text-sm font-medium text-slate-700 shadow-xs">
            {eligiblePromotions.length} dòng khuyến mãi
          </div>
          <div className="px-3 py-1 bg-white border border-slate-200 rounded-full text-sm font-medium text-slate-700 shadow-xs">
            {appliedPromotions.length} đã chọn
          </div>
        </div>

        {/* Body / Table */}
        <div className="flex-1 overflow-auto p-5">
          <table className="w-full text-sm text-left border-collapse">
            <thead className="text-xs text-slate-700 uppercase bg-slate-50 sticky top-0 z-10">
              <tr>
                <th className="px-4 py-3 font-semibold rounded-tl-lg">Chọn</th>
                <th className="px-4 py-3 font-semibold">Mã hàng</th>
                <th className="px-4 py-3 font-semibold">Tên hàng</th>
                <th className="px-4 py-3 font-semibold text-center">ĐVT</th>
                <th className="px-4 py-3 font-semibold text-right">SL tặng</th>
                <th className="px-4 py-3 font-semibold text-right">SL tồn</th>
                <th className="px-4 py-3 font-semibold text-right">Giá bán lẻ</th>
                <th className="px-4 py-3 font-semibold text-right">Giá KM</th>
                <th className="px-4 py-3 font-semibold text-center rounded-tr-lg">Đã chọn</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {eligiblePromotions.length === 0 ? (
                <tr>
                  <td colSpan="9" className="px-4 py-12 text-center text-slate-500">
                    Không có khuyến mãi nào phù hợp với đơn hàng hiện tại.
                  </td>
                </tr>
              ) : (
                eligiblePromotions.map((promo, idx) => {
                  const isSelected = appliedPromotions.some(p => p.id === promo.id);
                  return (
                    <tr 
                      key={promo.id} 
                      className={`hover:bg-blue-50/50 transition-colors cursor-pointer ${isSelected ? 'bg-blue-50' : ''}`}
                      onClick={() => togglePromotion(promo)}
                    >
                      <td className="px-4 py-3 text-center" onClick={(e) => e.stopPropagation()}>
                        <div className="flex items-center justify-center">
                          <input 
                            type="checkbox" 
                            className="w-4 h-4 text-blue-600 bg-gray-100 border-gray-300 rounded-sm focus:ring-blue-500 cursor-pointer"
                            checked={isSelected}
                            onChange={() => togglePromotion(promo)}
                          />
                        </div>
                      </td>
                      <td className="px-4 py-3 font-medium text-slate-700">
                        {promo.sku}
                      </td>
                      <td className="px-4 py-3 text-slate-600">
                        {promo.type === 'buy_x_get_y' ? `(Z) ${promo.name} - Quà tặng từ: ${promo.policyTitle}` : `${promo.name} (${promo.policyCode || promo.policyTitle})`}
                      </td>
                      <td className="px-4 py-3 text-center text-slate-500">
                        {promo.unit || 'Cái'}
                      </td>
                      <td className="px-4 py-3 text-right font-medium text-slate-700">
                        {promo.giftQty > 0 ? promo.giftQty : '-'}
                      </td>
                      <td className="px-4 py-3 text-right text-slate-500">
                        {promo.stock}
                      </td>
                      <td className="px-4 py-3 text-right text-slate-500">
                        {promo.retailPrice > 0 ? promo.retailPrice.toLocaleString('vi-VN') : '-'}
                      </td>
                      <td className="px-4 py-3 text-right font-medium text-red-600">
                        {promo.discountPrice >= 0 && promo.type !== 'buy_x_get_y' ? promo.discountPrice.toLocaleString('vi-VN') : '-'}
                      </td>
                      <td className="px-4 py-3 text-center">
                        <div className="flex items-center justify-center">
                          <input 
                            type="checkbox" 
                            className="w-4 h-4 text-blue-600 bg-gray-100 border-gray-300 rounded-sm focus:ring-blue-500 cursor-pointer"
                            checked={isSelected}
                            onChange={() => togglePromotion(promo)}
                            onClick={(e) => e.stopPropagation()}
                          />
                        </div>
                      </td>
                    </tr>
                  );
                })
              )}
            </tbody>
          </table>
        </div>

        {/* Footer */}
        <div className="p-4 border-t border-slate-100 bg-slate-50 flex justify-end rounded-b-xl">
          <button
            onClick={closePromotionModal}
            className="px-6 py-2 bg-linear-to-b from-[#2b5ba8] to-[#1d4f91] text-white text-sm font-semibold rounded-md shadow-xs hover:brightness-110 active:scale-95 transition-all"
          >
            Đóng
          </button>
        </div>
      </div>
    </div>
  );
};

export default PromotionModal;
