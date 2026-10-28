import React, { useState, useEffect } from 'react';
import TopMenu from '../components/TopMenu';
import AdminPageModal from '../components/modals/AdminPageModal';
import ProductSearchDropdown from '../components/dropdowns/ProductSearchDropdown';
import CustomerSearchDropdown from '../components/dropdowns/CustomerSearchDropdown';
import BarcodeScannerModal from '../components/modals/BarcodeScannerModal';
import PromotionModal from '../components/modals/PromotionModal';
import CheckoutModal from '../components/modals/CheckoutModal';
import ReceiptModal from '../components/modals/ReceiptModal';
import ReturnExchangeModal from '../components/modals/ReturnExchangeModal';
import PurchaseHistoryModal from '../components/modals/PurchaseHistoryModal';
import CreateCustomerModal from '../components/modals/CreateCustomerModal';
import { useCartStore } from '../store/useCartStore';
import { useUIStore } from '../store/useUIStore';
import { Search, Trash2, Loader2, ScanLine, X, ShoppingCart } from 'lucide-react';
import { evaluatePromotions } from '../utils/promotions';

export default function POS() {
  const [currentDate, setCurrentDate] = useState('');
  const [workShift, setWorkShift] = useState('Sáng');
  const [receiptNumber, setReceiptNumber] = useState('');
  const [searchKeyword, setSearchKeyword] = useState('');
  const [customerKeyword, setCustomerKeyword] = useState('');
  const [isSearchingCustomer, setIsSearchingCustomer] = useState(false);
  const { 
    cartItems, totals, selectedCustomer, updateQuantity, removeFromCart, appliedPromotions, clearCart,
    tabs, activeTabId, addTab, switchTab, removeTab, updateItemNote
  } = useCartStore();

  const { openBarcodeScanner, openPromotionModal, openCheckoutModal, openReturnExchangeModal, openHistoryModal } = useUIStore();
  
  const eligiblePromotions = evaluatePromotions(cartItems);

  const [receiptNumbers, setReceiptNumbers] = useState({});

  useEffect(() => {
    const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    let randomPart = '';
    for (let i = 0; i < 5; i++) {
      randomPart += chars.charAt(Math.floor(Math.random() * chars.length));
    }
    
    setReceiptNumbers(prev => {
      if (!prev[activeTabId]) {
        return { ...prev, [activeTabId]: `HD1_${randomPart}` };
      }
      return prev;
    });
  }, [activeTabId]);

  useEffect(() => {
    const updateTime = () => {
      const now = new Date();
      const formatted = now.toLocaleString('en-GB', {
        day: '2-digit', month: '2-digit', year: 'numeric',
        hour: '2-digit', minute: '2-digit'
      }).replace(',', '');
      setCurrentDate(formatted);
      
      const hour = now.getHours();
      setWorkShift(hour < 12 ? 'Sáng' : hour < 18 ? 'Chiều' : 'Tối');
    };
    
    updateTime();
    const timer = setInterval(updateTime, 60000);
    return () => clearInterval(timer);
  }, []);

  return (
    <div id="pos-tailwind-app" className="hide-print flex h-screen antialiased text-blue-gray-800">
      <div className="pos-compact-shell flex-1 min-w-0 h-full">
        <div className="pos-compact-shell__grid">
          
          {/* HEADER SECTION */}
          <section className="pos-compact-panel pos-compact-panel--header">
            <div className="pos-compact-header-main">
              {/* TOP MENU */}
              <TopMenu />
              
              {/* DIVIDER */}
              <hr className="border-t border-slate-200 my-2 w-full" />

              {/* TOOLBAR */}
              <div className="pos-compact-toolbar">
                <div className="pos-compact-field pos-compact-field--search">
                  <label className="pos-compact-field__label">TÌM SẢN PHẨM</label>
                  <div className="pos-compact-searchbox relative">
                    <input 
                      type="text" 
                      className="pos-compact-searchbox__input pr-16"
                      placeholder="SKU / barcode / tên sản phẩm" 
                      value={searchKeyword}
                      onChange={(e) => setSearchKeyword(e.target.value)}
                    />
                    <div className="absolute right-1 top-1/2 -translate-y-1/2 flex items-center gap-1">
                      <button 
                        type="button" 
                        className="p-1.5 text-gray-500 hover:bg-gray-100 rounded-sm" 
                        onClick={() => document.querySelector('.pos-compact-searchbox__input').focus()}
                      >
                        <Search size={16} />
                      </button>
                      <button 
                        className="p-1.5 text-blue-600 hover:bg-blue-50 rounded-sm"
                        title="Quét barcode"
                        onClick={openBarcodeScanner}
                      >
                        <ScanLine size={16} />
                      </button>
                    </div>
                    <ProductSearchDropdown keyword={searchKeyword} setKeyword={setSearchKeyword} />
                  </div>
                </div>

                <div className="pos-compact-meta-grid">
                  <div className="pos-compact-field">
                    <label className="pos-compact-field__label">SỐ PHIẾU XUẤT</label>
                    <input type="text" className="pos-compact-input" value={receiptNumbers[activeTabId] || ''} readOnly />
                  </div>
                  <div className="pos-compact-field">
                    <label className="pos-compact-field__label">NGÀY XUẤT</label>
                    <input type="text" className="pos-compact-input" value={currentDate} readOnly />
                  </div>
                  <div className="pos-compact-field">
                    <label className="pos-compact-field__label">CA LÀM VIỆC</label>
                    <input type="text" className="pos-compact-input" value={workShift} readOnly />
                  </div>
                  <div className="pos-compact-field">
                    <label className="pos-compact-field__label">HÌNH THỨC THANH TOÁN</label>
                    <select className="pos-compact-input">
                      <option>Tiền mặt</option>
                      <option>Chuyển khoản</option>
                    </select>
                  </div>
                  <div className="pos-compact-field">
                    <label className="pos-compact-field__label">HÌNH THỨC GIAO HÀNG</label>
                    <select className="pos-compact-input">
                      <option value="Tại chỗ">Tại chỗ</option>
                      <option value="Giao nội bộ">Giao nội bộ</option>
                      <option value="Giao đối tác">Giao đối tác</option>
                      <option value="Khách tự lấy">Khách tự lấy</option>
                    </select>
                  </div>
                </div>
              </div>
            </div>
          </section>

          {/* TABLE SECTION */}
          <section className="pos-compact-panel pos-compact-panel--table">
            <div className="pos-compact-tabs">
              <div className="pos-compact-tabs__list flex gap-1">
                {tabs.map((tabId, index) => (
                  <div key={tabId} className={`pos-compact-tab flex items-center gap-2 ${activeTabId === tabId ? 'is-active bg-blue-600 text-white' : 'bg-slate-200 hover:bg-slate-300'}`}>
                    <button type="button" onClick={() => switchTab(tabId)}>
                      <span>Hóa đơn {index + 1}</span>
                    </button>
                    {tabs.length > 1 && (
                      <button 
                        type="button" 
                        onClick={(e) => { e.stopPropagation(); removeTab(tabId); }}
                        className={`rounded-full p-0.5 ${activeTabId === tabId ? 'hover:bg-blue-700' : 'hover:bg-slate-400 text-slate-500 hover:text-slate-700'}`}
                        title="Xóa hóa đơn"
                      >
                        <X size={14} />
                      </button>
                    )}
                  </div>
                ))}
                <button type="button" className="pos-compact-tab pos-compact-tab--add bg-white border border-slate-300 hover:bg-slate-50 text-slate-600 font-bold px-3 ml-1" onClick={addTab}>+</button>
              </div>
              <div className="pos-compact-tabs__actions">
                <button type="button" className="pos-compact-menu__btn pos-compact-menu__btn--danger" onClick={clearCart}>Xóa giỏ</button>
              </div>
            </div>

            <div className="pos-compact-table-wrap">
              <table className="pos-compact-table">
                <thead>
                  <tr>
                    <th className="w-[60px]">STT</th>
                    <th>Mã hàng</th>
                    <th className="w-[22.5%]">Tên hàng</th>
                    <th>SL</th>
                    <th>ĐVT</th>
                    <th>Đơn giá</th>
                    <th>SL tồn</th>
                    <th>Thuế(%)</th>
                    <th>CK(%)</th>
                    <th>CK(VNĐ)</th>
                    <th>Thành tiền</th>
                    <th>HSD</th>
                    <th>Ghi chú</th>
                  </tr>
                </thead>
                <tbody>
                  {cartItems.length > 0 ? (
                    cartItems.map((item, index) => (
                      <tr key={item.sku} className="pos-compact-table__row text-[14px] hover:bg-slate-50 transition-colors">
                        <td className="text-center font-medium text-slate-500 border-b border-[#e2e8f0] py-3">{index + 1}</td>
                        <td className="text-left font-semibold text-slate-700 border-b border-[#e2e8f0] py-3">{item.sku}</td>
                        <td className="text-left border-b border-[#e2e8f0] py-3">{item.name}</td>
                        <td className="text-center border-b border-[#e2e8f0] py-3">
                          <div className="flex items-center justify-center border border-slate-300 rounded-sm w-[80px] mx-auto overflow-hidden bg-white">
                            <button 
                              type="button" 
                              className="w-8 h-8 flex items-center justify-center bg-slate-100 hover:bg-slate-200 text-slate-600 border-r border-slate-300 font-semibold"
                              onClick={() => updateQuantity(item.sku, Math.max(1, item.quantity - 1))}
                            >−</button>
                            <span className="flex-1 text-center font-semibold text-slate-800 text-[14px]">{item.quantity}</span>
                            <button 
                              type="button" 
                              className="w-8 h-8 flex items-center justify-center bg-slate-100 hover:bg-slate-200 text-slate-600 border-l border-slate-300 font-semibold"
                              onClick={() => updateQuantity(item.sku, item.quantity + 1)}
                            >+</button>
                          </div>
                        </td>
                        <td className="text-center border-b border-[#e2e8f0] py-3">{item.unitName}</td>
                        <td className="text-right border-b border-[#e2e8f0] py-3">{item.retailPrice.toLocaleString('vi-VN')}</td>
                        <td className={`text-center font-semibold border-b border-[#e2e8f0] py-3 ${(!item.stock || item.stock <= 0) ? 'text-red-500' : 'text-slate-600'}`}>{item.stock || 0}</td>
                        <td className="text-center border-b border-[#e2e8f0] py-3">{item.tax || 0}</td>
                        <td className="text-center border-b border-[#e2e8f0] py-3">{item.discountPercent || 0}</td>
                        <td className="text-center border-b border-[#e2e8f0] py-3">{item.discountAmount || 0}</td>
                        <td className="text-right font-bold text-cyan-700 border-b border-[#e2e8f0] py-3">{(item.retailPrice * item.quantity).toLocaleString('vi-VN')}</td>
                        <td className="text-center border-b border-[#e2e8f0] py-3">—</td>
                        <td className="text-left border-b border-[#e2e8f0] py-3">
                        <div className="flex items-center justify-between gap-2">
                          <input 
                            type="text" 
                            className="w-full bg-transparent border-none p-0 focus:outline-hidden focus:ring-0 text-[13px] text-slate-600 placeholder:text-slate-400"
                            placeholder="Ghi chú..." 
                            value={item.note || ''}
                            onChange={(e) => updateItemNote(item.sku, e.target.value)}
                          />
                          <button onClick={() => removeFromCart(item.sku)} className="w-7 h-7 shrink-0 rounded-full flex items-center justify-center bg-red-100 text-red-600 hover:bg-red-200 transition-colors" title="Xóa dòng">
                            <span className="text-xl leading-none font-bold block mt-[-2px]">×</span>
                          </button>
                        </div>
                      </td>
                      </tr>
                    ))
                  ) : (
                    <tr className="pos-compact-table__empty-row">
                      <td colSpan="13" className="pos-compact-table__empty p-0 border-none bg-transparent h-[45vh]">
                        <div className="flex flex-col items-center justify-center h-full w-full opacity-30 select-none">
                          <ShoppingCart size={84} className="text-slate-400 mb-4" strokeWidth={1.5} />
                          <h3 className="text-2xl font-bold text-slate-500 mb-1">Chưa có sản phẩm</h3>
                          <p className="text-sm text-slate-400">Vui lòng quét mã vạch hoặc tìm kiếm sản phẩm để thêm vào đơn hàng</p>
                        </div>
                      </td>
                    </tr>
                  )}
                  {cartItems.length > 0 && (
                    <tr className="h-full">
                      <td colSpan="13" className="p-0 pointer-events-none" style={{ background: 'transparent', border: 'none' }}></td>
                    </tr>
                  )}
                </tbody>
                <tfoot className="sticky bottom-0 z-10 bg-slate-50 border-t-2 border-slate-200 shadow-[0_-2px_4px_rgba(0,0,0,0.02)]">
                  <tr>
                    <td colSpan="2" className="text-center font-semibold py-3 border-b border-[#e2e8f0]">Tổng hợp</td>
                    <td className="text-left py-3 border-b border-[#e2e8f0]">
                      <span className="font-semibold text-slate-600">Mã hàng: </span>
                      <span className="font-bold text-slate-800">{cartItems.length}</span>
                    </td>
                    <td className="text-center py-3 border-b border-[#e2e8f0]"><span className="font-bold text-slate-800 text-[15px]">{cartItems.reduce((acc, item) => acc + item.quantity, 0)}</span></td>
                    <td className="border-b border-[#e2e8f0]"></td>
                    <td className="border-b border-[#e2e8f0]"></td>
                    <td className="border-b border-[#e2e8f0]"></td>
                    <td className="border-b border-[#e2e8f0]"></td>
                    <td className="border-b border-[#e2e8f0]"></td>
                    <td className="border-b border-[#e2e8f0]"></td>
                    <td className="font-bold text-cyan-700 text-right py-3 border-b border-[#e2e8f0] text-[15px]">{totals.subTotal.toLocaleString('vi-VN')}</td>
                    <td className="border-b border-[#e2e8f0]"></td>
                    <td className="border-b border-[#e2e8f0]"></td>
                  </tr>
                </tfoot>
              </table>
            </div>
          </section>

          {/* FOOTER SECTION */}
          <section className="pos-compact-panel pos-compact-panel--footer">
            <div className="pos-compact-customer">
              <div className="pos-compact-customer__grid">
                
                <div className="pos-compact-customer__main">
                  <div className="pos-compact-field customer-search-container">
                    <label className="pos-compact-field__label">Khách hàng</label>
                    <div className="pos-compact-customer-search relative">
                      <span className="pos-compact-customer-search__icon">
                        <svg xmlns="http://www.w3.org/2000/svg" className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                          <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                        </svg>
                      </span>
                      <input 
                        type="text" 
                        className="pos-compact-input pos-compact-customer-search__input text-[16px] font-medium py-2.5" 
                        placeholder="Gõ tên hoặc SĐT khách hàng..." 
                        value={customerKeyword}
                        onChange={(e) => {
                          setCustomerKeyword(e.target.value);
                          if (e.target.value.length >= 2) {
                            setIsSearchingCustomer(true);
                            setTimeout(() => setIsSearchingCustomer(false), 400); // Simulate network latency
                          } else {
                            setIsSearchingCustomer(false);
                          }
                        }}
                      />
                      {isSearchingCustomer && (
                        <div className="pos-compact-customer-search__loading absolute right-2 top-1/2 -translate-y-1/2">
                          <Loader2 className="animate-spin text-blue-500" size={16} />
                        </div>
                      )}
                      <CustomerSearchDropdown keyword={customerKeyword} setKeyword={setCustomerKeyword} isLoading={isSearchingCustomer} />
                    </div>
                  </div>
                  
                  <div className="bg-white p-1.5 rounded-lg flex items-center gap-2 border border-slate-200">
                    <button 
                      type="button" 
                      className="flex-1 text-center py-2 rounded-md bg-blue-600 shadow-md shadow-blue-600/20 text-white text-sm font-semibold border border-blue-600 transition-transform active:scale-95"
                      onClick={() => alert('Tính năng Khách hôm nay đang được cập nhật')}
                    >
                      Khách hôm nay
                    </button>
                    
                    {selectedCustomer && selectedCustomer.id !== 1 ? (
                      <>
                        <button 
                          type="button" 
                          className="flex-1 text-center py-2 rounded-md bg-indigo-600 shadow-md shadow-indigo-600/20 text-white text-sm font-semibold border border-indigo-600 hover:bg-indigo-700 transition-all active:scale-95"
                          onClick={openHistoryModal}
                        >
                          Xem lịch sử
                        </button>
                        <button 
                          type="button" 
                          className="flex-1 text-center py-2 rounded-md bg-rose-600 shadow-md shadow-rose-600/20 text-white text-sm font-semibold border border-rose-600 hover:bg-rose-700 transition-all active:scale-95"
                          onClick={openReturnExchangeModal}
                        >
                          Hoàn hàng
                        </button>
                      </>
                    ) : (
                      <>
                        <div className="flex-1 text-center py-2 rounded-md bg-slate-50 text-slate-400 text-sm font-semibold cursor-not-allowed border border-slate-200">
                          Xem lịch sử
                        </div>
                        <div className="flex-1 text-center py-2 rounded-md bg-slate-50 text-slate-400 text-sm font-semibold cursor-not-allowed border border-slate-200">
                          Hoàn hàng
                        </div>
                      </>
                    )}
                  </div>
                </div>

                <div className="pos-compact-customer__details">
                  <div className="pos-compact-field">
                    <label className="pos-compact-field__label">Tên KH</label>
                    <input type="text" className="pos-compact-input" value={selectedCustomer?.name || ''} readOnly />
                  </div>
                  <div className="pos-compact-field">
                    <label className="pos-compact-field__label">Địa chỉ</label>
                    <input type="text" className="pos-compact-input" value={selectedCustomer?.address || ''} readOnly />
                  </div>
                  <div className="pos-compact-field">
                    <label className="pos-compact-field__label">MST</label>
                    <input type="text" className="pos-compact-input" value={selectedCustomer?.mst || ''} readOnly />
                  </div>
                  <div className="pos-compact-field">
                    <label className="pos-compact-field__label">Email</label>
                    <input type="text" className="pos-compact-input" value={selectedCustomer?.email || ''} readOnly />
                  </div>
                </div>

                {/* Staff block moved to summary */}

              </div>
            </div>

            <div className="pos-compact-summary border-l border-slate-200 pl-2.5">
              <div className="pos-compact-field">
                <div className="inline-flex w-fit items-center gap-2 mb-2 text-slate-700 bg-slate-50 px-3 py-2 rounded-md border border-slate-200 shadow-xs">
                  <svg xmlns="http://www.w3.org/2000/svg" className="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                  </svg>
                  <span className="text-[13px] font-medium leading-none">
                    Nhân viên: <strong className="text-blue-700 font-bold ml-1">thegioisua</strong>
                  </span>
                </div>
                <label className="pos-compact-field__label">Ghi chú tổng</label>
                <textarea className="pos-compact-textarea" rows="4" placeholder="Ghi chú hóa đơn..."></textarea>
              </div>

              <div className="pos-compact-summary__totals">
                <div className="pos-compact-summary__line flex justify-between text-[#334155] text-base">
                  <span>Tiền hàng</span>
                  <strong>{totals.subTotal.toLocaleString('vi-VN')}</strong>
                </div>
                <div className="pos-compact-summary__line flex justify-between text-[#334155] text-base mt-1.5">
                  <span>Chiết khấu</span>
                  <strong>{totals.discount.toLocaleString('vi-VN')}</strong>
                </div>
                <div className="pos-compact-summary__line pos-compact-summary__line--grand bg-linear-to-r from-blue-600 to-indigo-600 text-white rounded-lg px-4 py-2.5 mt-2 shadow-[0_4px_12px_rgba(37,99,235,0.25)] flex justify-between items-center font-medium border border-blue-500">
                  <span>Thành tiền</span>
                  <strong className="text-xl tracking-tight">{totals.grandTotal.toLocaleString('vi-VN')}</strong>
                </div>
                <button 
                  type="button" 
                  className={`pos-compact-menu__btn pos-compact-menu__btn--light relative w-full mt-2.5 min-h-[38px] flex items-center justify-center bg-white border border-slate-200 rounded-lg font-medium transition-colors shadow-xs ${eligiblePromotions.length > 0 ? 'text-blue-600 border-blue-300 bg-blue-50 hover:bg-blue-100' : 'text-slate-700 hover:bg-slate-50'}`}
                  onClick={openPromotionModal}
                >
                  <span>Khuyến mãi</span>
                  <span className="absolute -top-2 -right-2 bg-[#ef4444] text-white text-[11px] font-bold h-[18px] min-w-[18px] flex items-center justify-center rounded-full shadow-xs leading-none border-[1.5px] border-white">
                    {appliedPromotions.length > 0 ? appliedPromotions.length : eligiblePromotions.length}
                  </span>
                </button>
                <button 
                  type="button" 
                  className={`pos-compact-submit relative w-full mt-2.5 border border-[#059669] rounded-lg bg-[#10b981] text-white text-[16px] font-bold min-h-[46px] flex items-center justify-center shadow-[0_4px_12px_rgba(16,185,129,0.25)] transition-all duration-200 ${cartItems.length === 0 ? 'opacity-50 cursor-not-allowed grayscale' : 'hover:bg-[#059669] hover:shadow-[0_6px_16px_rgba(16,185,129,0.3)] hover:-translate-y-px active:scale-[0.98]'}`}
                  disabled={cartItems.length === 0}
                  onClick={openCheckoutModal}
                >
                  <span>Thanh toán</span>
                </button>
              </div>
            </div>
          </section>

        </div>
      </div>

      {/* Modals */}
      <BarcodeScannerModal />
      <PromotionModal />
      <CheckoutModal />
      <ReceiptModal />
      <ReturnExchangeModal />
      <PurchaseHistoryModal />
      <CreateCustomerModal />
      <AdminPageModal />
    </div>
  );
}
