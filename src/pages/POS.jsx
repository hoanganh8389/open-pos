import React, { useState, useEffect } from 'react';
import TopMenu from '../components/TopMenu';
import { Search } from 'lucide-react';

export default function POS() {
  const [currentDate, setCurrentDate] = useState('');

  useEffect(() => {
    const updateTime = () => {
      const now = new Date();
      const formatted = now.toLocaleString('en-GB', {
        timeZone: 'Asia/Ho_Chi_Minh',
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
      }).replace(',', '');
      setCurrentDate(formatted);
    };
    updateTime();
    const interval = setInterval(updateTime, 60000);
    return () => clearInterval(interval);
  }, []);

  return (
    <div id="pos-tailwind-app" className="hide-print flex h-screen antialiased text-blue-gray-800">
      <div className="pos-compact-shell flex-1 min-w-0 h-full">
        <div className="pos-compact-shell__grid">
          
          {/* HEADER SECTION */}
          <section className="pos-compact-panel pos-compact-panel--header">
            <div className="pos-compact-brand">
              <div className="pos-compact-brand__logo-wrap">
                <img src="/images/logo.webp" alt="Logo" className="pos-compact-brand__logo" />
              </div>
              <h1 className="pos-compact-brand__title">Trang quản trị POS</h1>
            </div>

            <div className="pos-compact-header-main">
              {/* TOP MENU */}
              <TopMenu />

              {/* TOOLBAR */}
              <div className="pos-compact-toolbar">
                <div className="pos-compact-field pos-compact-field--search">
                  <label className="pos-compact-field__label">TÌM SẢN PHẨM</label>
                  <div className="pos-compact-searchbox">
                    <input 
                      type="text" 
                      className="pos-compact-searchbox__input"
                      placeholder="SKU / barcode / tên sản phẩm" 
                    />
                    <button className="pos-compact-searchbox__icon">
                      <Search size={16} />
                    </button>
                  </div>
                </div>

                <div className="pos-compact-meta-grid">
                  <div className="pos-compact-field">
                    <label className="pos-compact-field__label">SỐ PHIẾU XUẤT</label>
                    <input type="text" className="pos-compact-input" value="HD1_YH3VI" readOnly />
                  </div>
                  <div className="pos-compact-field">
                    <label className="pos-compact-field__label">NGÀY XUẤT</label>
                    <input type="text" className="pos-compact-input" value={currentDate} readOnly />
                  </div>
                  <div className="pos-compact-field">
                    <label className="pos-compact-field__label">CA LÀM VIỆC</label>
                    <input type="text" className="pos-compact-input" value="Chiều" readOnly />
                  </div>
                  <div className="pos-compact-field">
                    <label className="pos-compact-field__label">HÌNH THỨC TT</label>
                    <select className="pos-compact-input">
                      <option>Tiền mặt</option>
                      <option>Chuyển khoản</option>
                    </select>
                  </div>
                  <div className="pos-compact-field">
                    <label className="pos-compact-field__label">HÌNH THỨC GH</label>
                    <select className="pos-compact-input">
                      <option>Tại chỗ</option>
                      <option>Giao hàng</option>
                    </select>
                  </div>
                </div>
              </div>
            </div>
          </section>

          {/* TABLE SECTION */}
          <section className="pos-compact-panel pos-compact-panel--table">
            <div className="pos-compact-tabs">
              <div className="pos-compact-tabs__list">
                <button type="button" className="pos-compact-tab is-active">
                  <span>Hóa đơn 1</span>
                </button>
                <button type="button" className="pos-compact-tab pos-compact-tab--add">+</button>
              </div>
              <div className="pos-compact-tabs__actions">
                <button type="button" className="pos-compact-menu__btn pos-compact-menu__btn--danger">Xóa giỏ</button>
              </div>
            </div>

            <div className="pos-compact-table-wrap">
              <table className="pos-compact-table">
                <thead>
                  <tr>
                    <th>STT</th>
                    <th>Mã hàng</th>
                    <th>Tên hàng</th>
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
                  <tr className="pos-compact-table__empty-row">
                    <td colSpan="13" className="pos-compact-table__empty">Chưa có sản phẩm trong hóa đơn.</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div className="pos-compact-table-footer-wrap">
              <table className="pos-compact-table pos-compact-table--footer">
                <tbody>
                  <tr>
                    <td className="text-left font-semibold">Tổng hợp</td>
                    <td></td>
                    <td className="text-left">
                      <span className="font-semibold">Mã hàng: </span>
                      <span>0</span>
                    </td>
                    <td><span className="font-semibold">0</span></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td className="font-semibold">0</td>
                    <td></td>
                    <td></td>
                  </tr>
                </tbody>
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
                    <div className="pos-compact-customer-search">
                      <span className="pos-compact-customer-search__icon">
                        <svg xmlns="http://www.w3.org/2000/svg" className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                          <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                        </svg>
                      </span>
                      <input 
                        type="text" 
                        className="pos-compact-input pos-compact-customer-search__input" 
                        placeholder="Gõ tên hoặc SĐT khách hàng..." 
                      />
                    </div>
                  </div>
                  
                  <div className="pos-compact-customer__actions pos-compact-customer__actions--inline">
                    <button type="button" className="pos-compact-menu__btn pos-compact-customer-action w-full">
                      Khách mua hôm nay
                    </button>
                    <button type="button" className="pos-compact-menu__btn pos-compact-customer-action opacity-60 cursor-not-allowed bg-slate-200 text-slate-500 border-slate-300 hover:bg-slate-200">
                      Chọn khách để xem
                    </button>
                    <button type="button" className="pos-compact-menu__btn pos-compact-customer-action pos-compact-customer-action--muted opacity-60 cursor-not-allowed bg-slate-200 text-slate-500 border-slate-300 hover:bg-slate-200">
                      Chọn khách để hoàn
                    </button>
                  </div>
                </div>

                <div className="pos-compact-customer__details">
                  <div className="pos-compact-field">
                    <label className="pos-compact-field__label">Tên KH</label>
                    <input type="text" className="pos-compact-input" value="Khách lẻ" readOnly />
                  </div>
                  <div className="pos-compact-field">
                    <label className="pos-compact-field__label">Địa chỉ</label>
                    <input type="text" className="pos-compact-input" value="" readOnly />
                  </div>
                  <div className="pos-compact-field">
                    <label className="pos-compact-field__label">MST</label>
                    <input type="text" className="pos-compact-input" value="" readOnly />
                  </div>
                  <div className="pos-compact-field">
                    <label className="pos-compact-field__label">Email</label>
                    <input type="text" className="pos-compact-input" value="" readOnly />
                  </div>
                </div>

                <div className="pos-compact-customer__staff">
                  <div className="pos-compact-staff-card">
                    <div className="pos-compact-staff-card__icon" aria-hidden="true">
                      <svg xmlns="http://www.w3.org/2000/svg" className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="1.8" d="M12 12a4 4 0 100-8 4 4 0 000 8zm-7 8a7 7 0 1114 0H5z" />
                      </svg>
                    </div>
                    <div>
                      <div className="pos-compact-staff-card__eyebrow">Nhân viên phụ trách</div>
                      <div className="pos-compact-staff-card__name">thegioisua</div>
                    </div>
                  </div>
                </div>

              </div>
            </div>

            <div className="pos-compact-summary">
              <div className="pos-compact-field">
                <label className="pos-compact-field__label">Ghi chú tổng</label>
                <textarea className="pos-compact-textarea" rows="4" placeholder="Ghi chú hóa đơn..."></textarea>
              </div>

              <div className="pos-compact-summary__totals">
                <div className="pos-compact-summary__line">
                  <span>Tiền hàng</span>
                  <strong>0</strong>
                </div>
                <div className="pos-compact-summary__line">
                  <span>Chiết khấu</span>
                  <strong>0</strong>
                </div>
                <div className="pos-compact-summary__line pos-compact-summary__line--grand">
                  <span>Thành tiền</span>
                  <strong>0</strong>
                </div>
                <button type="button" className="pos-compact-menu__btn pos-compact-menu__btn--light">
                  <span>Khuyến mãi</span>
                </button>
                <button type="button" className="pos-compact-submit">
                  <span>Thanh toán</span>
                </button>
              </div>
            </div>
          </section>

        </div>
      </div>
    </div>
  );
}
