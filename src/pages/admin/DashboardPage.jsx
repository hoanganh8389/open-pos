import React, { useState, useRef } from 'react';
import { Download, Printer, Share2, MoreHorizontal, ArrowRight, TrendingUp, TrendingDown, Clock, Search, ExternalLink } from 'lucide-react';
import { useToast } from '../../components/Toast';
import { exportTableToExcel } from '../../utils/export';

export default function DashboardPage() {
  const toast = useToast();
  const todayStr = new Date().toISOString().split('T')[0];
  const todayFormatted = new Date().toLocaleDateString('vi-VN', {day:'2-digit', month:'2-digit', year:'numeric'});
  const [activeProductTab, setActiveProductTab] = useState('all'); // 'all' | 'sold' | 'gift'
  const dateFromRef = useRef(null);
  const dateToRef = useRef(null);

  const handleExportExcel = () => {
    if(exportTableToExcel('dashboard-products-table', 'ThongKeSanPham')) {
      toast('Xuất file Excel thành công!', 'success');
    } else {
      toast('Không có dữ liệu để xuất!', 'error');
    }
  };

  const handleFilterByDate = () => {
    const from = dateFromRef.current?.value || todayStr;
    const to = dateToRef.current?.value || todayStr;
    if (from > to) {
      toast('Ngày bắt đầu không được lớn hơn ngày kết thúc!', 'error');
      return;
    }
    toast('Đã áp dụng bộ lọc theo ngày!', 'success');
  };

  const handleToday = () => {
    if (dateFromRef.current) dateFromRef.current.value = todayStr;
    if (dateToRef.current) dateToRef.current.value = todayStr;
    toast('Đã đặt lại về ngày hôm nay!', 'info');
  };

  const handlePeakHours = () => {
    toast('Tính năng "Giờ đông khách" đang được phát triển!', 'info');
  };

  const productTabLabels = { all: 'Tất cả', sold: 'Hàng bán', gift: 'Hàng tặng' };

  return (
    <div className="min-h-full bg-[#f0f0f1] p-5 font-sans">
      <div className="flex flex-col gap-5">
        {/* Main Card */}
        <div className="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
          
          {/* Header */}
          <div className="flex items-center justify-between px-6 py-4 border-b border-slate-100">
            <h2 className="text-[20px] font-semibold text-[#1e40af] m-0">Thống kê bán hàng</h2>
            <button 
              onClick={handleExportExcel}
              className="px-4 py-1.5 bg-[#2563eb] text-white text-[13px] font-medium rounded-sm hover:bg-[#1d4ed8] transition-colors"
            >
              Xuất Excel
            </button>
          </div>

          <div className="p-6">
            {/* Date Filter Row */}
            <div className="flex items-end gap-3 mb-2">
              <div className="flex-1">
                <label className="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-2">Từ ngày</label>
                <div className="relative">
                  <input ref={dateFromRef} type="date" defaultValue={todayStr} max={todayStr} className="w-full h-10 px-3 border border-slate-200 rounded-sm focus:border-[#2563eb] focus:outline-hidden text-sm text-slate-700" />
                </div>
              </div>
              <div className="flex-1">
                <label className="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-2">Đến ngày</label>
                <div className="relative">
                  <input ref={dateToRef} type="date" defaultValue={todayStr} max={todayStr} className="w-full h-10 px-3 border border-slate-200 rounded-sm focus:border-[#2563eb] focus:outline-hidden text-sm text-slate-700" />
                </div>
              </div>
              <button onClick={handleFilterByDate} className="flex-[1.5] h-10 bg-[#2563eb] text-white text-[13px] font-medium rounded-sm hover:bg-[#1d4ed8] transition-colors">
                Lọc theo ngày
              </button>
              <button onClick={handleToday} className="flex-1 h-10 bg-white border border-slate-200 text-slate-600 text-sm font-medium rounded-sm hover:bg-slate-50 transition-colors">Hôm nay</button>
            </div>
            <div className="flex justify-between items-center text-[12px] text-slate-500 mb-6">
              <span className="italic">Đang hiển thị dữ liệu ngày {todayFormatted}.</span>
            </div>

            {/* Stats Grid */}
            <div className="grid grid-cols-5 gap-4">
              {[
                { title: 'TIỀN MẶT', value: '0 đ', sub: 'Doanh thu thanh toán bằng tiền mặt' },
                { title: 'CHUYỂN KHOẢN', value: '0 đ', sub: 'Doanh thu thanh toán qua chuyển khoản' },
                { title: 'SỐ ĐƠN', value: '0', sub: 'Tổng số đơn POS' },
                { title: 'ĐƠN HOÀN', value: '0', sub: 'Tổng số phiếu hoàn hàng' },
                { title: 'ĐƠN CÓ KHUYẾN MÃI', value: '0', sub: 'Số đơn có áp dụng ưu đãi' },
              ].map((stat, i) => (
                <div key={i} className="border border-slate-100 rounded-lg p-4 shadow-[0_2px_10px_-4px_rgba(0,0,0,0.05)] bg-white flex flex-col justify-center min-h-[110px]">
                  <div className="text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">{stat.title}</div>
                  <div className="text-[26px] font-light text-slate-800 mb-1">{stat.value}</div>
                  <div className="text-[11px] text-slate-400 leading-tight">{stat.sub}</div>
                </div>
              ))}
            </div>
          </div>
        </div>

        {/* Product Stats Card */}
        <div className="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden mb-10">
          <div className="p-6">
            <h2 className="text-[16px] font-bold text-slate-700 m-0">Thống kê sản phẩm</h2>
            <p className="text-[13px] text-slate-500 mt-1 mb-5">Theo dõi toàn bộ hàng bán và hàng tặng trong khoảng thời gian đã chọn.</p>
            
            <div className="flex gap-1 mb-5 bg-slate-50 rounded-lg p-1 w-fit border border-slate-100">
              {['all', 'sold', 'gift'].map(tab => (
                <button
                  key={tab}
                  onClick={() => { setActiveProductTab(tab); toast(`Đang xem: ${productTabLabels[tab]}`, 'info'); }}
                  className={`px-5 py-1.5 text-[13px] font-medium rounded-md transition-colors ${
                    activeProductTab === tab
                      ? 'bg-white border border-slate-200 text-[#2563eb] shadow-xs'
                      : 'text-slate-600 hover:bg-slate-100'
                  }`}
                >
                  {productTabLabels[tab]}
                </button>
              ))}
            </div>

            <div className="overflow-x-auto">
              <table id="dashboard-products-table" className="w-full text-left border-collapse">
                <thead>
                  <tr>
                    <th className="pb-2 px-2 text-[12px] font-bold text-slate-600 w-12 border-b-2 border-slate-100">#</th>
                    <th className="pb-2 px-2 text-[12px] font-bold text-slate-600 border-b-2 border-slate-100">Sản phẩm</th>
                    <th className="pb-2 px-2 text-[12px] font-bold text-slate-600 border-b-2 border-slate-100">SKU</th>
                    <th className="pb-2 px-2 text-[12px] font-bold text-slate-600 text-right border-b-2 border-slate-100">Tồn đầu</th>
                    <th className="pb-2 px-2 text-[12px] font-bold text-slate-600 text-right border-b-2 border-slate-100">Số lượng</th>
                    <th className="pb-2 px-2 text-[12px] font-bold text-slate-600 text-right border-b-2 border-slate-100">Doanh thu</th>
                    <th className="pb-2 px-2 text-[12px] font-bold text-slate-600 text-right border-b-2 border-slate-100">Tồn cuối</th>
                  </tr>
                  <tr>
                    <td className="p-2 border-b border-slate-100"><input type="text" placeholder="Lọc #" className="w-full px-2 py-1.5 border border-slate-200 rounded-sm text-[11px] outline-hidden focus:border-[#2563eb]" /></td>
                    <td className="p-2 border-b border-slate-100"><input type="text" placeholder="Lọc sản phẩm" className="w-full px-2 py-1.5 border border-slate-200 rounded-sm text-[11px] outline-hidden focus:border-[#2563eb]" /></td>
                    <td className="p-2 border-b border-slate-100"><input type="text" placeholder="Lọc SKU" className="w-full px-2 py-1.5 border border-slate-200 rounded-sm text-[11px] outline-hidden focus:border-[#2563eb]" /></td>
                    <td className="p-2 border-b border-slate-100"><input type="text" placeholder="Lọc tồn đầu" className="w-full px-2 py-1.5 border border-slate-200 rounded-sm text-[11px] outline-hidden focus:border-[#2563eb]" /></td>
                    <td className="p-2 border-b border-slate-100"><input type="text" placeholder="Lọc số lượng" className="w-full px-2 py-1.5 border border-slate-200 rounded-sm text-[11px] outline-hidden focus:border-[#2563eb]" /></td>
                    <td className="p-2 border-b border-slate-100"><input type="text" placeholder="Lọc doanh thu" className="w-full px-2 py-1.5 border border-slate-200 rounded-sm text-[11px] outline-hidden focus:border-[#2563eb]" /></td>
                    <td className="p-2 border-b border-slate-100"><input type="text" placeholder="Lọc tồn cuối" className="w-full px-2 py-1.5 border border-slate-200 rounded-sm text-[11px] outline-hidden focus:border-[#2563eb]" /></td>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td colSpan="7" className="py-12 text-center text-[13px] text-slate-500">
                      {activeProductTab === 'all' && 'Chưa có dữ liệu sản phẩm trong khoảng thời gian đã chọn.'}
                      {activeProductTab === 'sold' && 'Chưa có dữ liệu hàng bán trong khoảng thời gian đã chọn.'}
                      {activeProductTab === 'gift' && 'Chưa có dữ liệu hàng tặng trong khoảng thời gian đã chọn.'}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
        
        {/* Floating Action Button */}
        <div className="fixed bottom-6 right-6 z-50">
          <button onClick={handlePeakHours} className="px-6 py-2.5 bg-[#2563eb] text-white text-[13px] font-medium rounded-full shadow-lg hover:bg-[#1d4ed8] hover:shadow-xl transition-all">
            Giờ đông khách
          </button>
        </div>

      </div>
    </div>
  );
}
